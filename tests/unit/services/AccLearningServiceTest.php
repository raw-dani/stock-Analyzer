<?php

declare(strict_types=1);

namespace tests\unit\services;

use app\models\AccBacktestTrial;
use app\models\AccLearningProfile;
use app\models\Stock;
use app\services\AccLearningService;
use app\services\AccumulationBacktestService;
use app\services\BacktestMetricsHelper;
use Codeception\Test\Unit;
use Yii;

/**
 * Unit & integration test untuk Scanner Accumulation Backtesting, Adaptive Learning, TP Calibration & RSI-parity features.
 *
 * @group acc-learning
 */
final class AccLearningServiceTest extends Unit
{
    private AccLearningService $learner;

    protected function _before(): void
    {
        $this->learner = new AccLearningService();
    }

    public function testBacktestRunsWalkForwardAndComputesEmpiricalMfe(): void
    {
        $stock = Stock::findOne(['symbol' => 'NVDA']) ?? Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $btService = new AccumulationBacktestService();
        $bt = $btService->runStockBacktest($stock, [
            'timeframe'       => 24,
            'rvolThreshold'   => 1.2,
            'cmfThreshold'    => 0.0,
            'persistenceDays' => 1,
            'lookbackCandles' => 300,
            'trendFilter'     => false,
            'tpModel'         => 'balanced',
        ]);

        $this->assertTrue($bt['success']);
        $this->assertSame(1.2, (float) $bt['params']['rvolThreshold']);
        $this->assertSame(0.0, (float) $bt['params']['cmfThreshold']);
        $this->assertSame(1, (int) $bt['params']['persistenceDays']);
        $this->assertSame('Acc(R>=1.2x, CMF>=0.00, 1d)', $bt['params']['setupLabel']);
        $this->assertGreaterThan(0, $bt['params']['evalBarsCount']);
        $this->assertNotEmpty($bt['params']['lastBarDate']);
        $this->assertGreaterThan(0, $bt['combined']['total_signals']);
        $this->assertArrayHasKey('ret_3d', $bt['combined']);
        $this->assertArrayHasKey('ret_20d', $bt['combined']);
        $this->assertArrayHasKey('mfe_p35', $bt['combined']);
        $this->assertArrayHasKey('mfe_p60', $bt['combined']);
        $this->assertArrayHasKey('mfe_p80', $bt['combined']);
        $this->assertNotEmpty($bt['recentTrades']);

        // Kompatibilitas runBacktest portofolio + TP1 hit rate & MFE
        $portBt = $btService->runBacktest([
            'symbol'          => $stock->symbol,
            'rvolThreshold'   => 1.2,
            'cmfThreshold'    => 0.0,
            'persistenceDays' => 1,
            'trendFilter'     => false,
        ]);
        $this->assertGreaterThan(0, $portBt['combined']['totalSignals']);
        $this->assertArrayHasKey('tp1_hit_rate', $portBt['combined']);
        $this->assertArrayHasKey('mfe_p60', $portBt['combined']);
    }

    public function testRecordTrialBuildsCertaintyAndCrossTimeframeProfiles(): void
    {
        $stock = Stock::findOne(['symbol' => 'NVDA']) ?? Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);
        $this->assertTrue($this->learner->ensureTablesReady());

        $tx = Yii::$app->db->beginTransaction();
        try {
            AccBacktestTrial::deleteAll(['stock_id' => $stock->id]);
            AccLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $btService = new AccumulationBacktestService();
            $bt1 = $btService->runStockBacktest($stock, [
                'timeframe'       => 24,
                'rvolThreshold'   => 1.2,
                'cmfThreshold'    => 0.02,
                'persistenceDays' => 1,
                'lookbackCandles' => 150,
                'trendFilter'     => false,
                'tpModel'         => 'balanced',
            ]);
            $this->assertTrue($bt1['success']);

            $p1 = $this->learner->recordBacktestResult($stock, $bt1, AccBacktestTrial::SOURCE_MANUAL, true);
            $this->assertNotNull($p1);
            $c1 = (float) $p1->certainty_score;

            // Pengujian lanjutan horizon 300 bar menaikkan kepastian kumulatif
            $bt2 = $btService->runStockBacktest($stock, [
                'timeframe'       => 24,
                'rvolThreshold'   => 1.2,
                'cmfThreshold'    => 0.02,
                'persistenceDays' => 1,
                'lookbackCandles' => 300,
                'trendFilter'     => false,
                'tpModel'         => 'balanced',
            ]);
            $p2 = $this->learner->recordBacktestResult($stock, $bt2, AccBacktestTrial::SOURCE_LEARNING, true);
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
            AccBacktestTrial::deleteAll(['stock_id' => $stock->id]);
            AccLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $res = $this->learner->optimizeForStock($stock, 24, [
                'mode' => AccLearningService::MODE_QUICK,
            ]);
            $this->assertTrue($res['success']);
            $this->assertGreaterThanOrEqual(40, $res['tested_count']);

            $best = $res['best_profile'];
            $this->assertNotNull($best);
            $this->assertSame(1, (int) $best->is_best);

            $overrideMap = $this->learner->getLearnedOverrideMap(24);
            $this->assertArrayHasKey((int) $stock->id, $overrideMap);
            $ov = $overrideMap[(int) $stock->id];
            $this->assertEqualsWithDelta((float) $best->rvol_thresh, $ov['rvol_thresh'], 0.001);
            $this->assertEqualsWithDelta((float) $best->cmf_thresh, $ov['cmf_thresh'], 0.001);
            $this->assertSame((int) $best->persistence_days, $ov['persistence_days']);
            $this->assertSame((string) $best->tp_model, $ov['tp_model']);

            $plan = (new AccumulationBacktestService())->analyzeStockLivePlan($stock, 24, [
                'tpModel'       => $ov['tp_model'],
                'learnedTpMeta' => $ov['tp_meta'],
            ]);

            $this->assertNotNull($plan);
            $this->assertNotEmpty($plan['tp_source']);
            $this->assertGreaterThan($plan['stop_loss'], $plan['entry_price']);
            $this->assertGreaterThan($plan['entry_price'], $plan['target_1']);
            $this->assertGreaterThan($plan['target_1'], $plan['target_2']);
            $this->assertGreaterThan($plan['target_2'], $plan['target_3']);
            if (!empty($ov['tp_meta']['mfe_p35']) && !empty($ov['tp_meta']['mfe_p60'])) {
                $this->assertTrue($plan['tp_calibrated']);
                $this->assertStringContainsString('Empiris MFE', $plan['tp_source']);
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
            $this->assertNull($memDb->getTableSchema(AccLearningProfile::tableName(), true));
            $this->assertNull($memDb->getTableSchema(AccBacktestTrial::tableName(), true));

            Yii::$app->set('db', $memDb);

            $this->assertSame([], $this->learner->getLearnedProfileMap(24));
            $this->assertSame([], $this->learner->getLearnedOverrideMap(24));
            $this->assertNull($this->learner->getBestSetup(1, 24));
            $this->assertSame([], $this->learner->getLeaderboard(1, 24));

            $this->assertNotNull($memDb->getTableSchema(AccLearningProfile::tableName(), true));
            $this->assertNotNull($memDb->getTableSchema(AccBacktestTrial::tableName(), true));

            $brokenDb = new \yii\db\Connection(['dsn' => 'sqlite:/__nonexistent_acc_test_dir__/missing.db']);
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

        $agg2h = AccumulationBacktestService::aggregateSessionCandles($bars, 2);
        $this->assertCount(3, $agg2h);
        $this->assertStringStartsWith('2026-10-01', $agg2h[0]['date']);
        $this->assertStringStartsWith('2026-10-01', $agg2h[1]['date']);
        $this->assertStringStartsWith('2026-10-02', $agg2h[2]['date']);

        $agg4h = AccumulationBacktestService::aggregateSessionCandles($bars, 4);
        $this->assertCount(2, $agg4h);
        $this->assertStringStartsWith('2026-10-01', $agg4h[0]['date']);
        $this->assertStringStartsWith('2026-10-02', $agg4h[1]['date']);

        $stock = Stock::findOne(['symbol' => 'NVDA']) ?? Stock::findOne(['symbol' => 'AMZN']);
        $this->assertNotNull($stock);

        $plan = (new AccumulationBacktestService())->analyzeStockLivePlan($stock, AccumulationBacktestService::TIMEFRAME_1D);
        $this->assertNotNull($plan);
        $this->assertArrayHasKey('ema20', $plan);
        $this->assertArrayHasKey('ma50', $plan);
        $this->assertArrayHasKey('atr', $plan);
        $this->assertArrayHasKey('atr_pct', $plan);
        $this->assertArrayHasKey('is_quick_rebound', $plan);
        $this->assertArrayHasKey('quick_rebound_score', $plan);
        $this->assertArrayHasKey('checklist', $plan);
        $this->assertCount(6, $plan['checklist']);
        $this->assertArrayHasKey('target_1', $plan);
        $this->assertArrayHasKey('target_2', $plan);
        $this->assertArrayHasKey('target_3', $plan);
    }
}
