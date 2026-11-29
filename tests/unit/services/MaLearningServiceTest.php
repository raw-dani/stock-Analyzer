<?php

declare(strict_types=1);

namespace tests\unit\services;

use app\models\MaBacktestTrial;
use app\models\MaLearningProfile;
use app\models\Stock;
use app\services\MaBacktestService;
use app\services\MaLearningService;
use app\services\MovingAverageService;
use Codeception\Test\Unit;
use Yii;

/**
 * Unit & integration test untuk Moving Average Backtesting & Setup Learning Engine.
 *
 * @group ma-learning
 */
final class MaLearningServiceTest extends Unit
{
    private MaLearningService $learner;

    protected function _before(): void
    {
        $this->learner = new MaLearningService();
    }

    public function testBacktestRunsWalkForwardWithoutLookahead(): void
    {
        $stock = Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $bt = (new MaBacktestService())->runStockBacktest($stock, [
            'timeframe'       => 24,
            'maType'          => 'ema',
            'fastPeriod'      => 8,
            'slowPeriod'      => 21,
            'lookbackCandles' => 300,
            'trendFilter'     => true,
            'confirmFilter'   => true,
            'tpModel'         => 'standard',
        ]);

        $this->assertTrue($bt['success']);
        $this->assertSame('ema', $bt['params']['maType']);
        $this->assertSame(8, $bt['params']['fastPeriod']);
        $this->assertSame(21, $bt['params']['slowPeriod']);
        $this->assertGreaterThan(0, $bt['combined']['total_signals']);
        $this->assertArrayHasKey('ret_3d', $bt['combined']);
        $this->assertArrayHasKey('ret_20d', $bt['combined']);
        $this->assertNotEmpty($bt['recentTrades']);
    }

    public function testRecordTrialBuildsCertaintyAndCrossTimeframeProfiles(): void
    {
        $stock = Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $tx = Yii::$app->db->beginTransaction();
        try {
            MaLearningProfile::deleteAll(['stock_id' => $stock->id]);
            MaBacktestTrial::deleteAll(['stock_id' => $stock->id]);

            $btService = new MaBacktestService();
            $bt150 = $btService->runStockBacktest($stock, [
                'timeframe'       => 24,
                'maType'          => 'sma',
                'fastPeriod'      => 10,
                'slowPeriod'      => 30,
                'lookbackCandles' => 150,
            ]);
            $this->assertTrue($bt150['success']);
            $p1 = $this->learner->recordBacktestResult($stock, $bt150, MaBacktestTrial::SOURCE_MANUAL);
            $this->assertNotNull($p1);
            $cert1 = (float) $p1->certainty_score;

            $bt300 = $btService->runStockBacktest($stock, [
                'timeframe'       => 24,
                'maType'          => 'sma',
                'fastPeriod'      => 10,
                'slowPeriod'      => 30,
                'lookbackCandles' => 300,
            ]);
            $p2 = $this->learner->recordBacktestResult($stock, $bt300, MaBacktestTrial::SOURCE_MANUAL);
            $this->assertNotNull($p2);
            $this->assertSame(2, (int) $p2->backtest_count);
            $this->assertSame(2, (int) $p2->unique_lookbacks);
            $this->assertGreaterThanOrEqual($cert1, (float) $p2->certainty_score);

            // Timeframe berbeda menyimpan profil optimal independen
            $bt1h = $btService->runStockBacktest($stock, [
                'timeframe'       => 1,
                'maType'          => 'ema',
                'fastPeriod'      => 8,
                'slowPeriod'      => 21,
                'lookbackCandles' => 300,
            ]);
            $this->assertTrue($bt1h['success']);
            $this->learner->recordBacktestResult($stock, $bt1h, MaBacktestTrial::SOURCE_MANUAL);

            $crossTf = $this->learner->getCrossTimeframeSummary((int) $stock->id);
            $this->assertSame('10_30', $crossTf[24]->getPairKey());
            $this->assertSame('8_21', $crossTf[1]->getPairKey());
            $this->assertSame('ema', $crossTf[1]->ma_type);
        } finally {
            $tx->rollBack();
        }
    }

    public function testOptimizeForStockFindsBestAndIntegratesWithScanner(): void
    {
        $stock = Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $tx = Yii::$app->db->beginTransaction();
        try {
            MaLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $res1d = $this->learner->optimizeForStock($stock, 24, ['mode' => MaLearningService::MODE_QUICK]);
            $this->assertTrue($res1d['success']);
            $this->assertGreaterThan(30, $res1d['tested_count']);
            $this->assertNotNull($res1d['best_profile']);
            $this->assertSame(1, (int) $res1d['best_profile']->is_best);
            $this->assertNotEmpty($res1d['leaderboard']);
            $this->assertNotEmpty($res1d['by_setup']);

            $overrides = $this->learner->getLearnedOverrideMap(24);
            $this->assertArrayHasKey((int) $stock->id, $overrides);

            $scan = (new MovingAverageService())->scanAll([
                'symbol'           => 'AMZN',
                'timeframe'        => 24,
                'learnedOverrides' => $overrides,
            ]);
            $this->assertCount(1, $scan);
            $this->assertTrue($scan[0]['used_learned_setup']);
            $this->assertSame((int) $res1d['best_profile']->fast_period, (int) $scan[0]['fast_period']);
            $this->assertSame((int) $res1d['best_profile']->slow_period, (int) $scan[0]['slow_period']);
            $this->assertSame(strtoupper((string) $res1d['best_profile']->ma_type), (string) $scan[0]['ma_type']);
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
            $this->assertNull($memDb->getTableSchema(MaLearningProfile::tableName(), true));
            $this->assertNull($memDb->getTableSchema(MaBacktestTrial::tableName(), true));

            Yii::$app->set('db', $memDb);

            $this->assertSame([], $this->learner->getLearnedProfileMap(24));
            $this->assertSame([], $this->learner->getLearnedOverrideMap(24));
            $this->assertNull($this->learner->getBestSetup(1, 24));
            $this->assertSame([], $this->learner->getLeaderboard(1, 24));

            $this->assertNotNull($memDb->getTableSchema(MaLearningProfile::tableName(), true));
            $this->assertNotNull($memDb->getTableSchema(MaBacktestTrial::tableName(), true));

            $brokenDb = new \yii\db\Connection(['dsn' => 'sqlite:/__nonexistent_ma_test_dir__/missing.db']);
            Yii::$app->set('db', $brokenDb);
            $this->assertFalse($this->learner->ensureTablesReady());
            $this->assertSame([], $this->learner->getLearnedProfileMap(24));
            $this->assertNull($this->learner->getBestSetup(1, 24));
        } finally {
            Yii::$app->set('db', $origDb);
            $memDb->close();
        }
    }

    public function testEvaluateForwardOutcomeWaitsPast20BarsUntilMinimalTp1OrSl(): void
    {
        // 50 candle: entry di index 5 ($100), SL $94, TP1 $106, TP2 $112.
        // Harga datar di $100-$103 dari bar 6..39 (melewati bar ke-20!), lalu hit TP1 di bar 40.
        $candles = [];
        for ($i = 0; $i < 50; $i++) {
            $high = ($i === 40) ? 106.5 : 103.0;
            $candles[] = [
                'date'   => sprintf('2026-01-%02d', ($i % 28) + 1),
                'open'   => 100.0,
                'high'   => $high,
                'low'    => 99.0,
                'close'  => 101.0,
                'volume' => 100000,
            ];
        }

        $signal = [
            'entry_price' => 100.0,
            'stop_loss'   => 94.0,
            'target_tp1'  => 106.0,
            'target_tp2'  => 112.0,
        ];

        $out = \app\services\BacktestMetricsHelper::evaluateForwardOutcome($candles, 5, $signal, 0.40);
        $this->assertTrue($out['hit_tp1']);
        $this->assertFalse($out['is_open']);
        $this->assertNotSame('TIME_EXIT', $out['exit_reason']);
        $this->assertGreaterThan(20, $out['holding_bars']);
        $this->assertGreaterThan(0.0, $out['trade_net_ret']);

        // Sinyal kedua di bar 45 yang belum hit SL ataupun TP1 sampai bar terakhir (bar 49) -> OPEN_POSITION
        $openOut = \app\services\BacktestMetricsHelper::evaluateForwardOutcome($candles, 45, $signal, 0.40);
        $this->assertTrue($openOut['is_open']);
        $this->assertSame('OPEN_POSITION', $openOut['exit_reason']);

        // compileStats hanya menghitung trade yang sudah tuntas (bukan OPEN_POSITION)
        $stats = \app\services\BacktestMetricsHelper::compileStats([$out, $openOut]);
        $this->assertSame(1, $stats['total_signals']);
        $this->assertSame(1, $stats['open_signals']);
        $this->assertSame(100.0, $stats['tp1_hit_rate']);
    }
}
