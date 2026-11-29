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

    public function testTpLearningCalibratesAtrSmartAndPenalizesHangingPositions(): void
    {
        // Entry $100, SL lebar $93.50 (-6.5% risk), ATR harian hanya $2.00 (2% volatilitas)
        $tightTp = \app\services\BacktestMetricsHelper::calculateTpLevels(100.0, 93.5, 2.0, 'tight');
        $smartTp = \app\services\BacktestMetricsHelper::calculateTpLevels(100.0, 93.5, 2.0, 'atr_smart');
        $stdTp   = \app\services\BacktestMetricsHelper::calculateTpLevels(100.0, 93.5, 2.0, 'standard');

        // Tight & ATR-Smart memberi TP1 jauh lebih realistis dibanding 1.8R (+11.7%)
        $this->assertLessThan($stdTp['tp1'], $tightTp['tp1']);
        $this->assertLessThan($stdTp['tp1'], $smartTp['tp1']);
        $this->assertLessThan(6.0, $smartTp['tp1_pct']);

        // Setup dengan banyak posisi menggantung (open_ratio 50%) harus kalah skor vs setup rapi (0% open)
        $cleanSetupScore = \app\services\BacktestMetricsHelper::calculateCompositeScore([
            'total_trades'     => 14,
            'oos_trades'       => 5,
            'open_signals'     => 0,
            'open_ratio'       => 0.0,
            'avg_holding_bars' => 11.0,
            'tp1_hit_rate'     => 64.0,
            'combined_wr'      => 64.0,
            'oos_wr'           => 60.0,
            'combined_pf'      => 1.8,
            'oos_pf'           => 1.6,
            'combined_net'     => 15.0,
            'oos_net'          => 6.0,
            'avg_oos_net'      => 6.0,
            'certainty_score'  => 78.0,
        ]);

        $hangingSetupScore = \app\services\BacktestMetricsHelper::calculateCompositeScore([
            'total_trades'     => 14,
            'oos_trades'       => 5,
            'open_signals'     => 14,
            'open_ratio'       => 50.0,
            'avg_holding_bars' => 42.0,
            'tp1_hit_rate'     => 50.0,
            'combined_wr'      => 64.0,
            'oos_wr'           => 60.0,
            'combined_pf'      => 1.8,
            'oos_pf'           => 1.6,
            'combined_net'     => 15.0,
            'oos_net'          => 6.0,
            'avg_oos_net'      => 6.0,
            'certainty_score'  => 78.0,
        ]);

        $this->assertGreaterThan($hangingSetupScore + 25.0, $cleanSetupScore);

        // Pastikan optimasi MA membandingkan berbagai model TP dan menyimpan tp_stats di tested_meta
        $stock = Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $tx = Yii::$app->db->beginTransaction();
        try {
            MaLearningProfile::deleteAll(['stock_id' => $stock->id]);
            $res = $this->learner->optimizeForStock($stock, 24, ['mode' => MaLearningService::MODE_QUICK]);
            $this->assertTrue($res['success']);
            $best = $res['best_profile'];
            $this->assertNotNull($best);
            $meta = \app\services\BacktestMetricsHelper::extractTpMeta($best);
            $this->assertGreaterThan(0.0, $meta['avg_tp1_pct']);
            $this->assertGreaterThan(0.0, $meta['avg_holding_bars']);
            $this->assertArrayHasKey('mfe_p35', $meta);
            $this->assertArrayHasKey('mfe_p60', $meta);
            $this->assertArrayHasKey('mfe_p80', $meta);
        } finally {
            $tx->rollBack();
        }
    }

    public function testEmpiricalMfeCalibrationForLiveTpLevels(): void
    {
        $closedSignals = [
            ['is_open' => false, 'is_winner' => true, 'hit_tp1' => true, 'hit_tp2' => false, 'hit_sl' => false, 'trade_net_ret' => 3.0, 'mfe_pct' => 4.0, 'mae_pct' => -1.1, 'holding_bars' => 5],
            ['is_open' => false, 'is_winner' => true, 'hit_tp1' => true, 'hit_tp2' => true, 'hit_sl' => false, 'trade_net_ret' => 8.0, 'mfe_pct' => 9.5, 'mae_pct' => -1.5, 'holding_bars' => 10],
            ['is_open' => false, 'is_winner' => true, 'hit_tp1' => true, 'hit_tp2' => true, 'hit_sl' => false, 'trade_net_ret' => 12.0, 'mfe_pct' => 14.0, 'mae_pct' => -0.8, 'holding_bars' => 14],
            ['is_open' => false, 'is_winner' => false, 'hit_tp1' => false, 'hit_tp2' => false, 'hit_sl' => true, 'trade_net_ret' => -3.5, 'mfe_pct' => 1.2, 'mae_pct' => -3.5, 'holding_bars' => 4],
        ];
        $stats = \app\services\BacktestMetricsHelper::compileStats($closedSignals);

        $this->assertGreaterThan(0.0, $stats['mfe_p35']);
        $this->assertGreaterThanOrEqual($stats['mfe_p35'], $stats['mfe_p60']);
        $this->assertGreaterThanOrEqual($stats['mfe_p60'], $stats['mfe_p80']);

        $uncalibrated = \app\services\BacktestMetricsHelper::calibrateLiveTpLevels(100.0, 95.0, 2.5, 'atr_smart', []);
        $this->assertFalse($uncalibrated['tp_calibrated']);

        $calibrated = \app\services\BacktestMetricsHelper::calibrateLiveTpLevels(100.0, 95.0, 2.5, 'atr_smart', [
            'mfe_p35'         => 4.2,
            'mfe_p60'         => 9.8,
            'mfe_p80'         => 14.5,
            'certainty_score' => 82.0,
        ]);
        $this->assertTrue($calibrated['tp_calibrated']);
        $this->assertStringContainsString('Empiris MFE', $calibrated['tp_source']);
        $this->assertGreaterThan(100.0, $calibrated['tp1']);
        $this->assertGreaterThan($calibrated['tp1'], $calibrated['tp2']);
        $this->assertGreaterThan($calibrated['tp2'], $calibrated['tp3']);
        $this->assertNotEquals($uncalibrated['tp2'], $calibrated['tp2']);

        $stock = Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $maService = new \app\services\MovingAverageService();
        $analysis = $maService->analyzeStock((int) $stock->id, [
            'timeframe'     => 24,
            'tpModel'       => 'atr_smart',
            'learnedTpMeta' => [
                'mfe_p35'         => 4.5,
                'mfe_p60'         => 9.2,
                'mfe_p80'         => 14.0,
                'certainty_score' => 75.0,
            ],
        ]);
        $this->assertNotNull($analysis);
        $this->assertTrue($analysis['tp_calibrated']);
        $this->assertStringContainsString('Empiris MFE', $analysis['tp_source']);
        $this->assertGreaterThan($analysis['target_1'], $analysis['target_2']);
        $this->assertGreaterThan($analysis['target_2'], $analysis['target_3']);

        // Pastikan profil lama (mis. hasil deep run 500 bar tanpa tp_stats MFE) tetap ter-backfill MFE saat quick run 300 bar
        $legacyProfile = new MaLearningProfile([
            'stock_id'           => (int) $stock->id,
            'symbol'             => $stock->symbol,
            'timeframe'          => 24,
            'fast_period'        => 8,
            'slow_period'        => 21,
            'ma_type'            => 'SMA',
            'tp_model'           => 'balanced',
            'trend_filter'       => 1,
            'confirm_filter'     => 1,
            'backtest_count'     => 3,
            'last_bar_date'      => '2026-10-15',
            'last_lookback_bars' => 500,
            'tested_meta'        => json_encode(['dates' => ['2026-10-15'], 'lookbacks' => [300, 500]]),
        ]);
        \app\services\BacktestMetricsHelper::applyBacktestToProfile($legacyProfile, [
            'last_bar_date'   => '2026-10-15',
            'lookback_candles'=> 300,
            'in_sample'       => ['win_rate' => 60.0],
            'out_of_sample'   => ['total_signals' => 4, 'win_rate' => 55.0, 'profit_factor' => 1.5, 'total_net_return' => 6.0],
            'combined'        => ['total_signals' => 12, 'win_rate' => 58.0, 'profit_factor' => 1.7, 'total_net_return' => 14.0, 'open_signals' => 1, 'open_ratio' => 7.7, 'avg_holding_bars' => 12.0, 'avg_tp1_pct' => 5.1, 'avg_tp2_pct' => 9.8, 'tp1_hit_rate' => 66.7, 'mfe_p35' => 5.4, 'mfe_p60' => 9.9, 'mfe_p80' => 13.7],
        ], 'learning', time());
        $backfilled = \app\services\BacktestMetricsHelper::extractTpMeta($legacyProfile);
        $this->assertSame(500, (int) $legacyProfile->last_lookback_bars);
        $this->assertSame(5.4, $backfilled['mfe_p35']);
        $this->assertSame(9.9, $backfilled['mfe_p60']);
        $this->assertSame(13.7, $backfilled['mfe_p80']);
    }
}
