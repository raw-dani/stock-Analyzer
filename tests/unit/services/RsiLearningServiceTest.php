<?php

declare(strict_types=1);

namespace tests\unit\services;

use app\models\RsiBacktestTrial;
use app\models\RsiLearningProfile;
use app\models\Stock;
use app\services\RsiBacktestService;
use app\services\RsiLearningService;
use Codeception\Test\Unit;
use Yii;

/**
 * Unit & integration test untuk RSI Setup Learning Engine.
 *
 * @group rsi-learning
 */
final class RsiLearningServiceTest extends Unit
{
    private RsiLearningService $learner;

    protected function _before(): void
    {
        $this->learner = new RsiLearningService();
    }

    public function testCertaintyScoreIncreasesWithRepeatedValidationsAndMultiHorizon(): void
    {
        $singleRun = $this->learner->calculateCertaintyScore([
            'total_trades'     => 10,
            'oos_trades'       => 3,
            'is_win_rate'      => 60.0,
            'oos_win_rate'     => 60.0,
            'combined_pf'      => 2.0,
            'oos_pf'           => 2.0,
            'combined_net'     => 10.0,
            'oos_net'          => 4.0,
            'backtest_count'   => 1,
            'unique_snapshots' => 1,
            'unique_lookbacks' => 1,
        ]);

        $multiRun = $this->learner->calculateCertaintyScore([
            'total_trades'     => 22,
            'oos_trades'       => 7,
            'is_win_rate'      => 62.0,
            'oos_win_rate'     => 63.0,
            'combined_pf'      => 2.1,
            'oos_pf'           => 2.0,
            'combined_net'     => 18.0,
            'oos_net'          => 7.0,
            'backtest_count'   => 5,
            'unique_snapshots' => 3,
            'unique_lookbacks' => 3,
        ]);

        $this->assertGreaterThan($singleRun, $multiRun);
        $this->assertLessThanOrEqual(100.0, $multiRun);
    }

    public function testCompositeScorePrefersAdequateSampleProfitableSetupOverOneTradeFluke(): void
    {
        $oneTradeFluke = $this->learner->calculateCompositeScore([
            'total_trades'    => 1,
            'oos_trades'      => 1,
            'combined_wr'     => 100.0,
            'oos_wr'          => 100.0,
            'combined_pf'     => 99.9,
            'oos_pf'          => 99.9,
            'combined_net'    => 2.0,
            'oos_net'         => 2.0,
            'avg_oos_net'     => 2.0,
            'certainty_score' => 30.0,
        ]);

        $provenSetup = $this->learner->calculateCompositeScore([
            'total_trades'    => 15,
            'oos_trades'      => 5,
            'combined_wr'     => 66.7,
            'oos_wr'          => 60.0,
            'combined_pf'     => 2.8,
            'oos_pf'          => 2.4,
            'combined_net'    => 22.0,
            'oos_net'         => 8.0,
            'avg_oos_net'     => 7.5,
            'certainty_score' => 78.0,
        ]);

        $this->assertGreaterThan($oneTradeFluke, $provenSetup);
    }

    public function testRecordTrialBuildsCumulativeCertaintyAndPreservesDeeperLookbackOnSameDate(): void
    {
        $stock = Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock, 'AMZN stock fixture must exist in DB');

        $tx = Yii::$app->db->beginTransaction();
        try {
            // Bersihkan profil khusus test di dalam transaksi (di-rollback akhir test)
            RsiLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $bt300 = [
                'success' => true,
                'params' => [
                    'timeframe'          => 24,
                    'rsiPeriod'          => 11,
                    'lookbackCandles'    => 300,
                    'totalBarsLoaded'    => 300,
                    'lastBarDate'        => '2026-11-26',
                    'trendFilter'        => true,
                    'candleConfirmation' => true,
                    'tpModel'            => 'adaptive',
                ],
                'train' => ['win_rate' => 60.0],
                'test'  => ['win_rate' => 66.7, 'profit_factor' => 2.4, 'total_net_return' => 9.5, 'total_signals' => 6],
                'combined' => ['win_rate' => 62.5, 'profit_factor' => 2.3, 'total_net_return' => 24.5, 'total_signals' => 16],
            ];

            $p1 = $this->learner->recordBacktestResult($stock, $bt300, RsiBacktestTrial::SOURCE_MANUAL);
            $this->assertNotNull($p1);
            $this->assertSame(1, (int) $p1->backtest_count);
            $this->assertSame(1, (int) $p1->unique_snapshots);
            $this->assertSame(1, (int) $p1->unique_lookbacks);
            $c1 = (float) $p1->certainty_score;

            // Uji pada lookback lebih pendek (150) di tanggal sama -> backtest_count & unique_lookbacks naik,
            // namun metrik headline 300 bar (+24.5%, 16 trade) TIDAK tertimpa oleh horizon 150 bar.
            $bt150SameDate = $bt300;
            $bt150SameDate['params']['lookbackCandles'] = 150;
            $bt150SameDate['params']['totalBarsLoaded'] = 150;
            $bt150SameDate['combined'] = ['win_rate' => 55.0, 'profit_factor' => 1.5, 'total_net_return' => 8.0, 'total_signals' => 7];

            $p2 = $this->learner->recordBacktestResult($stock, $bt150SameDate, RsiBacktestTrial::SOURCE_MANUAL);
            $this->assertSame(2, (int) $p2->backtest_count);
            $this->assertSame(2, (int) $p2->unique_lookbacks);
            $this->assertEqualsWithDelta(24.5, (float) $p2->combined_net_return, 0.01);
            $this->assertGreaterThan($c1, (float) $p2->certainty_score);

            // Uji lagi di tanggal baru (snapshot baru) -> unique_snapshots & certainty naik lagi
            $btNextDay = $bt300;
            $btNextDay['params']['lastBarDate'] = '2026-11-27';
            $btNextDay['combined']['total_net_return'] = 26.0;
            $p3 = $this->learner->recordBacktestResult($stock, $btNextDay, RsiBacktestTrial::SOURCE_MANUAL);
            $this->assertSame(3, (int) $p3->backtest_count);
            $this->assertSame(2, (int) $p3->unique_snapshots);
            $this->assertEqualsWithDelta(26.0, (float) $p3->combined_net_return, 0.01);
            $this->assertGreaterThan((float) $p2->certainty_score, (float) $p3->certainty_score);

            // Simpan setup terpisah untuk TF 1H (period 9) -> harus independen per TF
            $bt1h = $bt300;
            $bt1h['params']['timeframe'] = 1;
            $bt1h['params']['rsiPeriod'] = 9;
            $bt1h['params']['lastBarDate'] = '2026-11-27 15:00:00';
            $this->learner->recordBacktestResult($stock, $bt1h, RsiBacktestTrial::SOURCE_MANUAL);

            $best1d = $this->learner->getBestSetup((int) $stock->id, 24);
            $best1h = $this->learner->getBestSetup((int) $stock->id, 1);
            $this->assertNotNull($best1d);
            $this->assertNotNull($best1h);
            $this->assertSame(11, (int) $best1d->rsi_period);
            $this->assertSame(9, (int) $best1h->rsi_period);

            $crossTf = $this->learner->getCrossTimeframeSummary((int) $stock->id);
            $this->assertSame(11, (int) $crossTf[24]->rsi_period);
            $this->assertSame(9, (int) $crossTf[1]->rsi_period);
        } finally {
            $tx->rollBack();
        }
    }

    public function testOptimizeForStockFindsBestPerTimeframe(): void
    {
        $stock = Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $tx = Yii::$app->db->beginTransaction();
        try {
            RsiLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $res1d = $this->learner->optimizeForStock($stock, 24, ['mode' => RsiLearningService::MODE_QUICK]);
            $this->assertTrue($res1d['success']);
            $this->assertGreaterThan(20, $res1d['tested_count']);
            $this->assertNotNull($res1d['best_profile']);
            $this->assertSame(1, (int) $res1d['best_profile']->is_best);
            $this->assertNotEmpty($res1d['leaderboard']);
            $this->assertNotEmpty($res1d['by_period']);

            $res2h = $this->learner->optimizeForStock($stock, 2, ['mode' => RsiLearningService::MODE_QUICK]);
            $this->assertTrue($res2h['success']);
            $this->assertNotNull($res2h['best_profile']);
            $this->assertSame(2, (int) $res2h['best_profile']->timeframe);

            $btService = new RsiBacktestService();
            $btCheck = $btService->runStockBacktest($stock, [
                'timeframe'          => 24,
                'rsiPeriod'          => (int) $res1d['best_profile']->rsi_period,
                'tpModel'            => (string) $res1d['best_profile']->tp_model,
                'trendFilter'        => (bool) $res1d['best_profile']->trend_filter,
                'candleConfirmation' => (bool) $res1d['best_profile']->candle_confirm,
            ]);
            $this->assertTrue($btCheck['success']);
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
            $this->assertNull($memDb->getTableSchema(RsiLearningProfile::tableName(), true));
            $this->assertNull($memDb->getTableSchema(RsiBacktestTrial::tableName(), true));

            Yii::$app->set('db', $memDb);

            $map = $this->learner->getLearnedProfileMap(24);
            $this->assertSame([], $map);
            $this->assertSame([], $this->learner->getLearnedPeriodMap(24));
            $this->assertNull($this->learner->getBestSetup(1, 24));
            $this->assertSame([], $this->learner->getLeaderboard(1, 24));

            $this->assertNotNull($memDb->getTableSchema(RsiLearningProfile::tableName(), true));
            $this->assertNotNull($memDb->getTableSchema(RsiBacktestTrial::tableName(), true));

            // Jika DB tidak tersedia sama sekali, layanan tetap gagal-aman tanpa exception #42S02
            $brokenDb = new \yii\db\Connection(['dsn' => 'sqlite:/__nonexistent_rsi_test_dir__/missing.db']);
            Yii::$app->set('db', $brokenDb);
            $this->assertFalse($this->learner->ensureTablesReady());
            $this->assertSame([], $this->learner->getLearnedProfileMap(24));
            $this->assertNull($this->learner->getBestSetup(1, 24));
        } finally {
            Yii::$app->set('db', $origDb);
            $memDb->close();
        }
    }

    public function testLearnedTpOverridesAndLiveDetectionCalibration(): void
    {
        $stock = \app\models\Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $tpMeta = [
            'mfe_p35'         => 4.2,
            'mfe_p60'         => 8.8,
            'mfe_p80'         => 13.6,
            'certainty_score' => 76.0,
        ];

        $rsiService = new \app\services\RsiDoubleBottomService();
        $pattern = $rsiService->detectPattern(
            (int) $stock->id,
            24,
            150,
            3.0,
            14,
            40.0,
            5,
            30,
            2.0,
            false,
            'atr_smart',
            $tpMeta
        );
        $this->assertNotNull($pattern);
        $this->assertTrue($pattern['tp_calibrated']);
        $this->assertStringContainsString('Empiris MFE', $pattern['tp_source']);
        $this->assertGreaterThan($pattern['tp1_price'], $pattern['tp2_price']);
        $this->assertGreaterThan($pattern['tp2_price'], $pattern['tp3_price']);

        $stochService = new \app\services\StochasticService();
        $stoch = $stochService->analyzeStock((int) $stock->id, [
            'timeframe'     => 24,
            'tpModel'       => 'balanced',
            'learnedTpMeta' => $tpMeta,
        ]);
        $this->assertNotNull($stoch);
        $this->assertTrue($stoch['tp_calibrated']);
        $this->assertStringContainsString('Empiris MFE', $stoch['tp_source']);
        $this->assertGreaterThan($stoch['target_profit_1'], $stoch['target_profit_2']);
        $this->assertGreaterThan($stoch['target_profit_2'], $stoch['target_profit_3']);

        $tx = Yii::$app->db->beginTransaction();
        try {
            RsiLearningProfile::deleteAll(['stock_id' => $stock->id]);
            $res = $this->learner->optimizeForStock($stock, 24, ['mode' => RsiLearningService::MODE_QUICK]);
            $this->assertTrue($res['success']);
            $tpMap = $this->learner->getLearnedTpOverrideMap(24);
            $this->assertArrayHasKey((int) $stock->id, $tpMap);
            $this->assertSame((string) $res['best_profile']->tp_model, $tpMap[(int) $stock->id]['tp_model']);
            $this->assertArrayHasKey('mfe_p35', $tpMap[(int) $stock->id]['tp_meta']);
        } finally {
            $tx->rollBack();
        }
    }
}
