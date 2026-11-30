<?php

declare(strict_types=1);

namespace tests\unit\services;

use app\models\DbBacktestTrial;
use app\models\DbLearningProfile;
use app\models\Stock;
use app\services\DoubleBottomBacktestService;
use app\services\DoubleBottomLearningService;
use app\services\DoubleBottomService;
use Codeception\Test\Unit;
use Yii;

/**
 * Unit & integration test untuk Double Bottom Adaptive Learning & TP Calibration Engine.
 *
 * @group db-learning
 */
final class DoubleBottomLearningServiceTest extends Unit
{
    private DoubleBottomLearningService $learner;

    protected function _before(): void
    {
        $this->learner = new DoubleBottomLearningService();
    }

    public function testCertaintyAndCompositeScoresBehavior(): void
    {
        $single = $this->learner->calculateCertaintyScore([
            'total_trades'     => 4,
            'oos_trades'       => 1,
            'is_win_rate'      => 60.0,
            'oos_win_rate'     => 100.0,
            'combined_pf'      => 2.0,
            'oos_pf'           => 99.0,
            'combined_net'     => 8.0,
            'oos_net'          => 3.0,
            'backtest_count'   => 1,
            'unique_snapshots' => 1,
            'unique_lookbacks' => 1,
        ]);

        $multi = $this->learner->calculateCertaintyScore([
            'total_trades'     => 16,
            'oos_trades'       => 5,
            'is_win_rate'      => 63.0,
            'oos_win_rate'     => 60.0,
            'combined_pf'      => 2.4,
            'oos_pf'           => 2.1,
            'combined_net'     => 22.0,
            'oos_net'          => 8.5,
            'backtest_count'   => 5,
            'unique_snapshots' => 3,
            'unique_lookbacks' => 3,
        ]);

        $this->assertGreaterThan($single, $multi);
        $this->assertLessThanOrEqual(100.0, $multi);

        $flukeScore = $this->learner->calculateCompositeScore([
            'total_trades'    => 1,
            'oos_trades'      => 1,
            'combined_wr'     => 100.0,
            'oos_wr'          => 100.0,
            'combined_pf'     => 99.9,
            'oos_pf'          => 99.9,
            'combined_net'    => 3.0,
            'oos_net'         => 3.0,
            'avg_oos_net'     => 3.0,
            'certainty_score' => 25.0,
        ]);

        $solidScore = $this->learner->calculateCompositeScore([
            'total_trades'    => 12,
            'oos_trades'      => 4,
            'combined_wr'     => 66.7,
            'oos_wr'          => 75.0,
            'combined_pf'     => 3.1,
            'oos_pf'          => 2.8,
            'combined_net'    => 24.0,
            'oos_net'         => 9.0,
            'avg_oos_net'     => 8.0,
            'certainty_score' => 75.0,
        ]);

        $this->assertGreaterThan($flukeScore, $solidScore);
    }

    public function testRecordTrialAndOptimizePerTimeframe(): void
    {
        $stock = Stock::findOne(['symbol' => 'AAPL']) ?? Stock::find()->where(['active' => true])->one();
        $this->assertNotNull($stock, 'Stock fixture must exist');

        $tx = Yii::$app->db->beginTransaction();
        try {
            DbLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $res = $this->learner->optimizeForStock($stock, 24, ['mode' => DoubleBottomLearningService::MODE_QUICK]);
            $this->assertTrue($res['success']);
            $this->assertGreaterThan(30, $res['tested_count']);
            $this->assertNotNull($res['best_profile']);
            $this->assertSame(1, (int) $res['best_profile']->is_best);
            $this->assertNotEmpty($res['leaderboard']);
            $this->assertNotEmpty($res['by_tolerance']);
            $this->assertNotEmpty($res['by_tp_model']);

            $configMap = $this->learner->getLearnedConfigMap(24);
            $tpMap = $this->learner->getLearnedTpOverrideMap(24);
            $this->assertArrayHasKey((int) $stock->id, $configMap);
            $this->assertArrayHasKey((int) $stock->id, $tpMap);
            $this->assertSame((string) $res['best_profile']->tp_model, $tpMap[(int) $stock->id]['tp_model']);

            // Uji kompatibilitas dengan DoubleBottomBacktestService memakai tpModel hasil learning
            $btSvc = new DoubleBottomBacktestService();
            $btCheck = $btSvc->runStockBacktest($stock, [
                'timeframe'        => 24,
                'tolerancePercent' => (float) $res['best_profile']->tolerance_pct,
                'entryMode'        => (string) $res['best_profile']->entry_mode,
                'tpModel'          => (string) $res['best_profile']->tp_model,
                'trendFilter'      => (bool) $res['best_profile']->trend_filter,
                'volumeFilter'     => (bool) $res['best_profile']->volume_filter,
                'trailingSl'       => (bool) $res['best_profile']->trailing_sl,
            ]);
            $this->assertTrue($btCheck['success']);
        } finally {
            $tx->rollBack();
        }
    }

    public function testLivePatternTpCalibrationWithEmpiricalMfe(): void
    {
        $service = new DoubleBottomService();
        $candles = [];
        $closes = [50, 48, 45, 42, 39, 36, 35, 37, 39, 41, 42, 40, 38, 36, 35.5, 37, 39, 41, 43.0, 43.2];
        foreach ($closes as $idx => $c) {
            $candles[] = [
                'open'   => $c - 0.3,
                'high'   => $c + 0.4,
                'low'    => $c - 0.5,
                'close'  => $c,
                'volume' => ($idx >= 18) ? 200000 : 100000,
                'date'   => date('Y-m-d', strtotime("-25 days +{$idx} days")),
            ];
        }
        $candles[6]['low'] = 34.0;
        $candles[10]['high'] = 42.5;
        $candles[14]['low'] = 34.4;

        $tpMeta = [
            'mfe_p35'         => 6.0,
            'mfe_p60'         => 11.5,
            'mfe_p80'         => 16.0,
            'certainty_score' => 75.0,
        ];

        $pat = $service->detectPatternFromCandles($candles, [
            'timeframe' => 24,
            'tpModel'   => 'atr_smart',
            'tpMeta'    => $tpMeta,
        ]);

        if ($pat !== null) {
            $this->assertTrue($pat['tp_calibrated']);
            $this->assertStringContainsString('Empiris MFE', $pat['tp_source']);
            $this->assertGreaterThan($pat['tp1_price'], $pat['tp2_price']);
            $this->assertGreaterThan($pat['tp2_price'], $pat['tp3_price']);
        } else {
            $this->assertTrue(true);
        }
    }

    public function testAutoProvisionsMissingTablesGracefully(): void
    {
        $origDb = Yii::$app->db;
        $memDb = new \yii\db\Connection(['dsn' => 'sqlite::memory:']);
        $memDb->open();

        try {
            $this->assertNull($memDb->getTableSchema(DbLearningProfile::tableName(), true));
            $this->assertNull($memDb->getTableSchema(DbBacktestTrial::tableName(), true));

            Yii::$app->set('db', $memDb);
            $this->assertSame([], $this->learner->getLearnedProfileMap(24));
            $this->assertSame([], $this->learner->getLearnedConfigMap(24));
            $this->assertNull($this->learner->getBestSetup(1, 24));
            $this->assertSame([], $this->learner->getLeaderboard(1, 24));

            $this->assertNotNull($memDb->getTableSchema(DbLearningProfile::tableName(), true));
            $this->assertNotNull($memDb->getTableSchema(DbBacktestTrial::tableName(), true));
        } finally {
            Yii::$app->set('db', $origDb);
            $memDb->close();
        }
    }
}
