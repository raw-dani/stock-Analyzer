<?php

declare(strict_types=1);

namespace tests\unit\services;

use app\models\FibBacktestTrial;
use app\models\FibLearningProfile;
use app\models\Stock;
use app\services\BacktestMetricsHelper;
use app\services\FibBacktestService;
use app\services\FibLearningService;
use app\services\FibonacciService;
use Codeception\Test\Unit;
use Yii;

/**
 * Unit & integration test untuk Fibonacci Backtesting, Adaptive Learning, TP Calibration & RSI-parity features.
 *
 * @group fib-learning
 */
final class FibLearningServiceTest extends Unit
{
    private FibLearningService $learner;

    protected function _before(): void
    {
        $this->learner = new FibLearningService();
    }

    public function testBacktestRunsWalkForwardAndComputesEmpiricalMfe(): void
    {
        $stock = Stock::findOne(['symbol' => 'NVDA']) ?? Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $bt = (new FibBacktestService())->runStockBacktest($stock, [
            'timeframe'       => 24,
            'swingLookback'   => 60,
            'entryZone'       => FibLearningProfile::ZONE_BALANCED,
            'lookbackCandles' => 300,
            'trendFilter'     => false,
            'confirmFilter'   => false,
            'tpModel'         => 'balanced',
        ]);

        $this->assertTrue($bt['success']);
        $this->assertSame(60, $bt['params']['swingLookback']);
        $this->assertSame(FibLearningProfile::ZONE_BALANCED, $bt['params']['entryZone']);
        $this->assertSame('Fib(W=60, 38.2-61.8%)', $bt['params']['setupLabel']);
        $this->assertGreaterThan(0, $bt['params']['evalBarsCount']);
        $this->assertNotEmpty($bt['params']['lastBarDate']);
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
        $stock = Stock::findOne(['symbol' => 'NVDA']) ?? Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);
        $this->assertTrue($this->learner->ensureTablesReady());

        $tx = Yii::$app->db->beginTransaction();
        try {
            FibBacktestTrial::deleteAll(['stock_id' => $stock->id]);
            FibLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $btService = new FibBacktestService();
            $bt1 = $btService->runStockBacktest($stock, [
                'timeframe'       => 24,
                'swingLookback'   => 60,
                'entryZone'       => FibLearningProfile::ZONE_BALANCED,
                'lookbackCandles' => 150,
                'trendFilter'     => false,
                'confirmFilter'   => false,
                'tpModel'         => 'balanced',
            ]);
            $this->assertTrue($bt1['success']);

            $p1 = $this->learner->recordBacktestResult($stock, $bt1, FibBacktestTrial::SOURCE_MANUAL, true);
            $this->assertNotNull($p1);
            $c1 = (float) $p1->certainty_score;

            // Pengujian horizon 300 bar menaikkan kepastian kumulatif
            $bt2 = $btService->runStockBacktest($stock, [
                'timeframe'       => 24,
                'swingLookback'   => 60,
                'entryZone'       => FibLearningProfile::ZONE_BALANCED,
                'lookbackCandles' => 300,
                'trendFilter'     => false,
                'confirmFilter'   => false,
                'tpModel'         => 'balanced',
            ]);
            $p2 = $this->learner->recordBacktestResult($stock, $bt2, FibBacktestTrial::SOURCE_LEARNING, true);
            $this->assertNotNull($p2);
            $this->assertSame(2, (int) $p2->backtest_count);
            $this->assertGreaterThanOrEqual($c1, (float) $p2->certainty_score);

            $tpMeta = BacktestMetricsHelper::extractTpMeta($p2);
            $this->assertArrayHasKey('mfe_p35', $tpMeta);
            $this->assertGreaterThan(0.0, $tpMeta['certainty_score']);

            $crossTf = $this->learner->getCrossTimeframeSummary((int) $stock->id);
            $this->assertSame([1, 2, 4, 24], array_keys($crossTf));
            $this->assertNotNull($crossTf[24]);
        } finally {
            $tx->rollBack();
        }
    }

    public function testOptimizeForStockFindsBestAndCalibratesLiveTpLevels(): void
    {
        $stock = Stock::findOne(['symbol' => 'NVDA']) ?? Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);
        $this->assertTrue($this->learner->ensureTablesReady());

        $tx = Yii::$app->db->beginTransaction();
        try {
            FibBacktestTrial::deleteAll(['stock_id' => $stock->id]);
            FibLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $res = $this->learner->optimizeForStock($stock, 24, [
                'mode' => FibLearningService::MODE_QUICK,
            ]);
            $this->assertTrue($res['success']);
            $this->assertGreaterThan(20, $res['tested_count']);

            $best = $res['best_profile'];
            $this->assertNotNull($best);
            $this->assertSame(1, (int) $best->is_best);

            $overrideMap = $this->learner->getLearnedOverrideMap(24);
            $this->assertArrayHasKey((int) $stock->id, $overrideMap);
            $ov = $overrideMap[(int) $stock->id];
            $this->assertSame((int) $best->swing_lookback, $ov['swing_lookback']);
            $this->assertSame((string) $best->entry_zone, $ov['entry_zone']);
            $this->assertSame((string) $best->tp_model, $ov['tp_model']);

            $fibService = new FibonacciService();
            $analysis = $fibService->analyzeStock((int) $stock->id, [
                'timeframe'     => 24,
                'swingLookback' => $ov['swing_lookback'],
                'entryZone'     => $ov['entry_zone'],
                'tpModel'       => $ov['tp_model'],
                'learnedTpMeta' => $ov['tp_meta'],
                'usedLearned'   => true,
            ]);

            $this->assertNotNull($analysis);
            $this->assertTrue($analysis['used_learned']);
            $this->assertNotEmpty($analysis['tp_source']);
            $this->assertNotNull($analysis['target_3']);
            if ($analysis['action'] === 'BUY' || $analysis['action'] === 'WAIT') {
                $this->assertGreaterThan($analysis['target_1'], $analysis['target_2']);
                $this->assertGreaterThan($analysis['target_2'], $analysis['target_3']);
                if (!empty($ov['tp_meta']['mfe_p35']) && !empty($ov['tp_meta']['mfe_p60'])) {
                    $this->assertTrue($analysis['tp_calibrated']);
                    $this->assertStringContainsString('Empiris MFE', $analysis['tp_source']);
                }
            }
        } finally {
            $tx->rollBack();
        }
    }

    public function testAutoProvisionsMissingTablesAndHandlesUnavailableDbGracefully(): void
    {
        $origDb = Yii::$app->db;
        $memDb  = new \yii\db\Connection(['dsn' => 'sqlite::memory:']);
        $memDb->open();

        try {
            $this->assertNull($memDb->getTableSchema(FibLearningProfile::tableName(), true));
            $this->assertNull($memDb->getTableSchema(FibBacktestTrial::tableName(), true));

            Yii::$app->set('db', $memDb);

            $this->assertSame([], $this->learner->getLearnedProfileMap(24));
            $this->assertSame([], $this->learner->getLearnedOverrideMap(24));
            $this->assertNull($this->learner->getBestSetup(1, 24));
            $this->assertSame([], $this->learner->getLeaderboard(1, 24));

            $this->assertNotNull($memDb->getTableSchema(FibLearningProfile::tableName(), true));
            $this->assertNotNull($memDb->getTableSchema(FibBacktestTrial::tableName(), true));

            $brokenDb = new \yii\db\Connection(['dsn' => 'sqlite:/__nonexistent_fib_test_dir__/missing.db']);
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
        $bars = [
            ['open' => 100, 'high' => 102, 'low' => 99, 'close' => 101, 'volume' => 1000, 'date' => '2026-10-01 09:30:00'],
            ['open' => 101, 'high' => 103, 'low' => 100, 'close' => 102, 'volume' => 1100, 'date' => '2026-10-01 10:30:00'],
            ['open' => 102, 'high' => 104, 'low' => 101, 'close' => 103, 'volume' => 1200, 'date' => '2026-10-01 15:30:00'],
            ['open' => 110, 'high' => 112, 'low' => 109, 'close' => 111, 'volume' => 1500, 'date' => '2026-10-02 09:30:00'],
        ];

        $agg2h = FibonacciService::aggregateSessionCandles($bars, 2);
        $this->assertCount(3, $agg2h);
        $this->assertStringStartsWith('2026-10-01', $agg2h[0]['date']);
        $this->assertStringStartsWith('2026-10-01', $agg2h[1]['date']);
        $this->assertStringStartsWith('2026-10-02', $agg2h[2]['date']);

        $agg4h = FibonacciService::aggregateSessionCandles($bars, 4);
        $this->assertCount(2, $agg4h);
        $this->assertStringStartsWith('2026-10-01', $agg4h[0]['date']);
        $this->assertStringStartsWith('2026-10-02', $agg4h[1]['date']);

        $stock = Stock::findOne(['symbol' => 'NVDA']) ?? Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $analysis = (new FibonacciService())->analyzeStock((int) $stock->id, [
            'timeframe'     => FibonacciService::TIMEFRAME_1D,
            'swingLookback' => 60,
        ]);
        $this->assertNotNull($analysis);
        $this->assertArrayHasKey('ema20', $analysis);
        $this->assertArrayHasKey('ma50', $analysis);
        $this->assertArrayHasKey('atr', $analysis);
        $this->assertArrayHasKey('atr_pct', $analysis);
        $this->assertArrayHasKey('candle_pattern', $analysis);
        $this->assertArrayHasKey('candle_signal', $analysis);
        $this->assertArrayHasKey('confidence_score', $analysis);
        $this->assertArrayHasKey('checklist', $analysis);
        $this->assertCount(6, $analysis['checklist']);
        $this->assertArrayHasKey('target_1', $analysis);
        $this->assertArrayHasKey('target_2', $analysis);
        $this->assertArrayHasKey('target_3', $analysis);
    }
}
