<?php

declare(strict_types=1);

namespace tests\unit\services;

use app\models\BbBacktestTrial;
use app\models\BbLearningProfile;
use app\models\Stock;
use app\services\BacktestMetricsHelper;
use app\services\BbBacktestService;
use app\services\BbLearningService;
use app\services\BollingerBandService;
use Codeception\Test\Unit;
use Yii;

/**
 * Unit & integration test untuk Bollinger Bands Backtesting, Setup Learning, TP Calibration & RSI-parity features.
 *
 * @group bb-learning
 */
final class BbLearningServiceTest extends Unit
{
    private BbLearningService $learner;

    protected function _before(): void
    {
        $this->learner = new BbLearningService();
    }

    public function testBacktestRunsWalkForwardAndComputesEmpiricalMfe(): void
    {
        $stock = Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $bt = (new BbBacktestService())->runStockBacktest($stock, [
            'timeframe'       => 24,
            'bbPeriod'        => 20,
            'bbMultiplier'    => 2.0,
            'lookbackCandles' => 300,
            'trendFilter'     => true,
            'confirmFilter'   => true,
            'tpModel'         => 'balanced',
        ]);

        $this->assertTrue($bt['success']);
        $this->assertSame(20, $bt['params']['bbPeriod']);
        $this->assertSame(2.0, $bt['params']['bbMultiplier']);
        $this->assertGreaterThan(0, $bt['combined']['total_signals']);
        $this->assertArrayHasKey('ret_3d', $bt['combined']);
        $this->assertArrayHasKey('ret_20d', $bt['combined']);
        $this->assertArrayHasKey('mfe_p35', $bt['combined']);
        $this->assertArrayHasKey('mfe_p60', $bt['combined']);
        $this->assertArrayHasKey('mfe_p80', $bt['combined']);
        $this->assertNotEmpty($bt['recentTrades']);
    }

    public function testRecordTrialBuildsCertaintyAndCrossTimeframeProfiles(): void
    {
        $stock = Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $tx = Yii::$app->db->beginTransaction();
        try {
            BbBacktestTrial::deleteAll(['stock_id' => $stock->id]);
            BbLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $btService = new BbBacktestService();
            $bt1 = $btService->runStockBacktest($stock, [
                'timeframe'       => 24,
                'bbPeriod'        => 20,
                'bbMultiplier'    => 2.0,
                'lookbackCandles' => 150,
                'tpModel'         => 'balanced',
            ]);
            $this->assertTrue($bt1['success']);

            $p1 = $this->learner->recordBacktestResult($stock, $bt1, BbBacktestTrial::SOURCE_MANUAL, true);
            $this->assertNotNull($p1);
            $c1 = (float) $p1->certainty_score;

            // Simulasikan uji lanjutan pada horizon 300 bar untuk menaikkan kepastian
            $bt2 = $btService->runStockBacktest($stock, [
                'timeframe'       => 24,
                'bbPeriod'        => 20,
                'bbMultiplier'    => 2.0,
                'lookbackCandles' => 300,
                'tpModel'         => 'balanced',
            ]);
            $p2 = $this->learner->recordBacktestResult($stock, $bt2, BbBacktestTrial::SOURCE_LEARNING, true);
            $this->assertNotNull($p2);
            $this->assertSame(2, (int) $p2->backtest_count);
            $this->assertGreaterThanOrEqual($c1, (float) $p2->certainty_score);

            $tpMeta = BacktestMetricsHelper::extractTpMeta($p2);
            $this->assertArrayHasKey('mfe_p35', $tpMeta);
            $this->assertGreaterThan(0.0, $tpMeta['certainty_score']);
        } finally {
            $tx->rollBack();
        }
    }

    public function testOptimizeForStockFindsBestAndCalibratesLiveTpLevels(): void
    {
        $stock = Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $tx = Yii::$app->db->beginTransaction();
        try {
            BbBacktestTrial::deleteAll(['stock_id' => $stock->id]);
            BbLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $res = $this->learner->optimizeForStock($stock, 24, [
                'mode' => BbLearningService::MODE_QUICK,
            ]);
            $this->assertTrue($res['success']);
            $this->assertGreaterThan(20, $res['tested_count']);

            $best = $res['best_profile'];
            $this->assertNotNull($best);
            $this->assertSame(1, (int) $best->is_best);

            $overrideMap = $this->learner->getLearnedOverrideMap(24);
            $this->assertArrayHasKey((int) $stock->id, $overrideMap);
            $ov = $overrideMap[(int) $stock->id];
            $this->assertSame((int) $best->bb_period, $ov['bb_period']);
            $this->assertSame((float) $best->bb_multiplier, $ov['bb_multiplier']);
            $this->assertSame((string) $best->tp_model, $ov['tp_model']);

            $bbService = new BollingerBandService();
            $analysis = $bbService->analyzeStock((int) $stock->id, [
                'timeframe'     => 24,
                'period'        => $ov['bb_period'],
                'multiplier'    => $ov['bb_multiplier'],
                'tpModel'       => $ov['tp_model'],
                'learnedTpMeta' => $ov['tp_meta'],
                'usedLearned'   => true,
            ]);

            $this->assertNotNull($analysis);
            $this->assertTrue($analysis['used_learned']);
            $this->assertNotEmpty($analysis['tp_source']);
            $this->assertNotNull($analysis['target_3']);
            $this->assertGreaterThan($analysis['target_1'], $analysis['target_2']);
            $this->assertGreaterThan($analysis['target_2'], $analysis['target_3']);
            if ($ov['tp_meta']['mfe_p35'] > 0 && $ov['tp_meta']['mfe_p60'] > 0) {
                $this->assertTrue($analysis['tp_calibrated']);
                $this->assertStringContainsString('Empiris MFE', $analysis['tp_source']);
            }
        } finally {
            $tx->rollBack();
        }
    }

    public function testAutoProvisionsMissingTablesAndHandlesUnavailableDbGracefully(): void
    {
        $origDb = Yii::$app->db;
        $memDb = new \yii\db\Connection(['dsn' => 'sqlite::memory:']);
        $memDb->open();

        try {
            $this->assertNull($memDb->getTableSchema(BbLearningProfile::tableName(), true));
            $this->assertNull($memDb->getTableSchema(BbBacktestTrial::tableName(), true));

            Yii::$app->set('db', $memDb);

            $this->assertSame([], $this->learner->getLearnedProfileMap(24));
            $this->assertSame([], $this->learner->getLearnedOverrideMap(24));
            $this->assertNull($this->learner->getBestSetup(1, 24));
            $this->assertSame([], $this->learner->getLeaderboard(1, 24));

            $this->assertNotNull($memDb->getTableSchema(BbLearningProfile::tableName(), true));
            $this->assertNotNull($memDb->getTableSchema(BbBacktestTrial::tableName(), true));

            $brokenDb = new \yii\db\Connection(['dsn' => 'sqlite:/__nonexistent_bb_test_dir__/missing.db']);
            Yii::$app->set('db', $brokenDb);
            $this->assertFalse($this->learner->ensureTablesReady());
            $this->assertSame([], $this->learner->getLearnedProfileMap(24));
            $this->assertNull($this->learner->getBestSetup(1, 24));
        } finally {
            Yii::$app->set('db', $origDb);
            $memDb->close();
        }
    }

    public function testSessionAwareIntradayAggregationAndRsiParityEnhancements(): void
    {
        $bbService = new BollingerBandService();
        $bars = [
            ['open' => 100, 'high' => 102, 'low' => 99, 'close' => 101, 'volume' => 1000, 'date' => '2026-10-01 09:30:00'],
            ['open' => 101, 'high' => 103, 'low' => 100, 'close' => 102, 'volume' => 1100, 'date' => '2026-10-01 10:30:00'],
            ['open' => 102, 'high' => 104, 'low' => 101, 'close' => 103, 'volume' => 1200, 'date' => '2026-10-01 15:30:00'],
            ['open' => 110, 'high' => 112, 'low' => 109, 'close' => 111, 'volume' => 1500, 'date' => '2026-10-02 09:30:00'],
        ];

        $agg4h = $bbService->aggregateSessionCandles($bars, BollingerBandService::TIMEFRAME_4H);
        $this->assertCount(3, $agg4h);
        $this->assertStringStartsWith('2026-10-01', $agg4h[0]['date']);
        $this->assertStringStartsWith('2026-10-01', $agg4h[1]['date']);
        $this->assertStringStartsWith('2026-10-02', $agg4h[2]['date']);

        $stock = Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $analysis = $bbService->analyzeStock((int) $stock->id, ['timeframe' => 24]);
        $this->assertNotNull($analysis);
        $this->assertArrayHasKey('confidence_score', $analysis);
        $this->assertArrayHasKey('ema20', $analysis);
        $this->assertArrayHasKey('ma50', $analysis);
        $this->assertArrayHasKey('fib50', $analysis);
        $this->assertArrayHasKey('fib618', $analysis);
        $this->assertArrayHasKey('is_quick_rebound', $analysis);
        $this->assertArrayHasKey('target_3', $analysis);
    }
}
