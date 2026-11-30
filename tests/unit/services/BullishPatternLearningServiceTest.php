<?php

declare(strict_types=1);

namespace tests\unit\services;

use app\models\BpBacktestTrial;
use app\models\BpLearningProfile;
use app\models\Stock;
use app\services\BullishPatternBacktestService;
use app\services\BullishPatternLearningService;
use app\services\BullishPatternService;
use Codeception\Test\Unit;
use Yii;

/**
 * Unit & integration test untuk Bullish Pattern Adaptive Learning & TP Calibration Engine.
 *
 * @group bp-learning
 */
final class BullishPatternLearningServiceTest extends Unit
{
    private BullishPatternLearningService $learner;

    protected function _before(): void
    {
        $this->learner = new BullishPatternLearningService();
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
            BpLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $res = $this->learner->optimizeForStock($stock, BullishPatternService::TIMEFRAME_1D, [
                'mode' => BullishPatternLearningService::MODE_QUICK,
            ]);
            $this->assertTrue($res['success']);
            $this->assertGreaterThan(40, $res['tested_count']);
            $this->assertNotNull($res['best_profile']);
            $this->assertSame(1, (int) $res['best_profile']->is_best);
            $this->assertNotEmpty($res['leaderboard']);
            $this->assertNotEmpty($res['by_pattern']);
            $this->assertNotEmpty($res['by_tp_model']);

            $configMap = $this->learner->getLearnedConfigMap(BullishPatternService::TIMEFRAME_1D);
            $tpMap = $this->learner->getLearnedTpOverrideMap(BullishPatternService::TIMEFRAME_1D);
            $this->assertArrayHasKey((int) $stock->id, $configMap);
            $this->assertArrayHasKey((int) $stock->id, $tpMap);
            $this->assertSame((string) $res['best_profile']->tp_model, $tpMap[(int) $stock->id]['tp_model']);

            $btSvc = new BullishPatternBacktestService();
            $btCheck = $btSvc->runStockBacktest($stock, [
                'timeframe'    => BullishPatternService::TIMEFRAME_1D,
                'patternType'  => (string) $res['best_profile']->pattern_type,
                'entryMode'    => (string) $res['best_profile']->entry_mode,
                'tpModel'      => (string) $res['best_profile']->tp_model,
                'trendFilter'  => (bool) $res['best_profile']->trend_filter,
                'volumeFilter' => (bool) $res['best_profile']->volume_filter,
                'trailingSl'   => (bool) $res['best_profile']->trailing_sl,
            ]);
            $this->assertTrue($btCheck['success']);
        } finally {
            $tx->rollBack();
        }
    }

    public function testLivePatternTpCalibrationWithEmpiricalMfe(): void
    {
        $service = new BullishPatternService();
        $candles = [];
        // Sintetis tiang reli kuat (+18%) diikuti konsolidasi Flag dan breakout resistance
        for ($i = 0; $i < 32; $i++) {
            if ($i < 16) {
                $c = 30.0 + ($i * 0.2);
            } elseif ($i <= 21) {
                $c = 33.0 + (($i - 16) * 2.2); // Reli tajam ke ~44.0
            } elseif ($i < 31) {
                $c = 44.0 - (($i - 21) * 0.15); // Konsolidasi datar/sedikit menurun
            } else {
                $c = 45.2; // Breakout resistance
            }
            $candles[] = [
                'open'   => $c - 0.25,
                'high'   => ($i === 21) ? 44.5 : ($c + 0.35),
                'low'    => ($i === 16) ? 32.5 : ($c - 0.35),
                'close'  => $c,
                'volume' => ($i === 31) ? 260000 : (($i >= 22 && $i <= 30) ? 70000 : 120000),
                'date'   => date('Y-m-d', strtotime("-40 days +{$i} days")),
            ];
        }

        $tpMeta = [
            'mfe_p35'         => 6.0,
            'mfe_p60'         => 11.5,
            'mfe_p80'         => 16.0,
            'certainty_score' => 75.0,
        ];

        $pat = $service->detectPatternFromCandles($candles, [
            'patternType' => BullishPatternService::PATTERN_ALL,
            'tpModel'     => 'atr_smart',
            'tpMeta'      => $tpMeta,
        ]);

        $this->assertNotNull($pat);
        $this->assertTrue($pat['tp_calibrated']);
        $this->assertStringContainsString('Empiris MFE', $pat['tp_source']);
        $this->assertGreaterThan($pat['tp1_price'], $pat['tp2_price']);
        $this->assertGreaterThan($pat['tp2_price'], $pat['tp3_price']);
    }

    public function testAutoProvisionsMissingTablesGracefully(): void
    {
        $origDb = Yii::$app->db;
        $memDb = new \yii\db\Connection(['dsn' => 'sqlite::memory:']);
        $memDb->open();

        try {
            $this->assertNull($memDb->getTableSchema(BpLearningProfile::tableName(), true));
            $this->assertNull($memDb->getTableSchema(BpBacktestTrial::tableName(), true));

            Yii::$app->set('db', $memDb);
            $this->assertSame([], $this->learner->getLearnedProfileMap(0));
            $this->assertSame([], $this->learner->getLearnedConfigMap(0));
            $this->assertNull($this->learner->getBestSetup(1, 0));
            $this->assertSame([], $this->learner->getLeaderboard(1, 0));

            $this->assertNotNull($memDb->getTableSchema(BpLearningProfile::tableName(), true));
            $this->assertNotNull($memDb->getTableSchema(BpBacktestTrial::tableName(), true));
        } finally {
            Yii::$app->set('db', $origDb);
            $memDb->close();
        }
    }
}
