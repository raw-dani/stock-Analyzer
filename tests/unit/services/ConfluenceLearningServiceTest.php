<?php

declare(strict_types=1);

namespace tests\unit\services;

use app\models\ScBacktestTrial;
use app\models\ScLearningProfile;
use app\models\Stock;
use app\services\ConfluenceBacktestService;
use app\services\ConfluenceLearningService;
use app\services\MultiIndicatorStrategyService;
use Codeception\Test\Unit;
use Yii;

/**
 * Unit & integration test untuk Strategy Confluence Adaptive Learning & TP Calibration Engine.
 *
 * @group sc-learning
 */
final class ConfluenceLearningServiceTest extends Unit
{
    private ConfluenceLearningService $learner;

    protected function _before(): void
    {
        $this->learner = new ConfluenceLearningService();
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
        $stock = Stock::findOne(['symbol' => 'NVDA']) ?? Stock::find()->where(['active' => true])->one();
        $this->assertNotNull($stock, 'Stock fixture must exist');

        $tx = Yii::$app->db->beginTransaction();
        try {
            ScLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $res = $this->learner->optimizeForStock($stock, MultiIndicatorStrategyService::TIMEFRAME_1D, [
                'mode' => ConfluenceLearningService::MODE_QUICK,
            ]);
            $this->assertTrue($res['success']);
            $this->assertGreaterThan(40, $res['tested_count']);
            $this->assertNotNull($res['best_profile']);
            $this->assertSame(1, (int) $res['best_profile']->is_best);
            $this->assertNotEmpty($res['leaderboard']);
            $this->assertNotEmpty($res['by_score']);
            $this->assertNotEmpty($res['by_tp_model']);

            $configMap = $this->learner->getLearnedConfigMap(MultiIndicatorStrategyService::TIMEFRAME_1D);
            $tpMap = $this->learner->getLearnedTpOverrideMap(MultiIndicatorStrategyService::TIMEFRAME_1D);
            $this->assertArrayHasKey((int) $stock->id, $configMap);
            $this->assertArrayHasKey((int) $stock->id, $tpMap);
            $this->assertSame((string) $res['best_profile']->tp_model, $tpMap[(int) $stock->id]['tp_model']);

            $btSvc = new ConfluenceBacktestService();
            $btCheck = $btSvc->runStockBacktest($stock, [
                'timeframe'    => MultiIndicatorStrategyService::TIMEFRAME_1D,
                'minScore'     => (int) $res['best_profile']->min_score,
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

    public function testLiveConfluenceTpCalibrationWithEmpiricalMfe(): void
    {
        $service = new MultiIndicatorStrategyService();
        $stock = new Stock([
            'id'       => 9999,
            'symbol'   => 'TESTSC',
            'name'     => 'Test Confluence',
            'exchange' => 'NASDAQ',
            'sector'   => 'Technology',
            'active'   => true,
        ]);

        $candles = [];
        for ($i = 0; $i < 60; $i++) {
            $c = $i < 40 ? (100.0 + ($i * 0.4)) : (116.0 - (($i - 40) * 0.45));
            $candles[] = [
                'open'   => $c - 0.2,
                'high'   => $c + 0.5,
                'low'    => $i === 59 ? ($c - 1.5) : ($c - 0.4),
                'close'  => $c,
                'volume' => $i === 59 ? 250000 : 120000,
                'date'   => date('Y-m-d', strtotime("-70 days +{$i} days")),
            ];
        }

        $tpMeta = [
            'mfe_p35'         => 5.5,
            'mfe_p60'         => 11.0,
            'mfe_p80'         => 16.5,
            'certainty_score' => 80.0,
        ];

        $analysis = $service->analyzeFromCandles($stock, $candles, $candles, [
            'timeframe' => MultiIndicatorStrategyService::TIMEFRAME_1D,
            'tpModel'   => 'atr_smart',
            'tpMeta'    => $tpMeta,
        ]);

        $this->assertNotNull($analysis);
        $this->assertTrue($analysis['tp_calibrated']);
        $this->assertStringContainsString('Empiris MFE', $analysis['tp_source']);
        $this->assertGreaterThan($analysis['target_1'], $analysis['target_2']);
        $this->assertGreaterThan($analysis['target_2'], $analysis['target_3']);
    }

    public function testAutoProvisionsMissingTablesGracefully(): void
    {
        $origDb = Yii::$app->db;
        $memDb = new \yii\db\Connection(['dsn' => 'sqlite::memory:']);
        $memDb->open();

        try {
            $this->assertNull($memDb->getTableSchema(ScLearningProfile::tableName(), true));
            $this->assertNull($memDb->getTableSchema(ScBacktestTrial::tableName(), true));

            Yii::$app->set('db', $memDb);
            $this->assertSame([], $this->learner->getLearnedProfileMap(MultiIndicatorStrategyService::TIMEFRAME_1D));
            $this->assertSame([], $this->learner->getLearnedConfigMap(MultiIndicatorStrategyService::TIMEFRAME_1D));
            $this->assertNull($this->learner->getBestSetup(1, MultiIndicatorStrategyService::TIMEFRAME_1D));
            $this->assertSame([], $this->learner->getLeaderboard(1, MultiIndicatorStrategyService::TIMEFRAME_1D));

            $this->assertNotNull($memDb->getTableSchema(ScLearningProfile::tableName(), true));
            $this->assertNotNull($memDb->getTableSchema(ScBacktestTrial::tableName(), true));
        } finally {
            Yii::$app->set('db', $origDb);
            $memDb->close();
        }
    }
}
