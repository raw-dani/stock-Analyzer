<?php

declare(strict_types=1);

namespace tests\unit\services;

use app\models\CandleBacktestTrial;
use app\models\CandleLearningProfile;
use app\models\Stock;
use app\services\BacktestMetricsHelper;
use app\services\CandlestickBacktestService;
use app\services\CandlestickLearningService;
use app\services\CandlestickService;
use Codeception\Test\Unit;
use Yii;

/**
 * Unit & integration test untuk Candlestick Backtesting, Adaptive Learning, TP Calibration & RSI-parity features.
 *
 * @group candle-learning
 */
final class CandlestickLearningServiceTest extends Unit
{
    private CandlestickLearningService $learner;

    protected function _before(): void
    {
        $this->learner = new CandlestickLearningService();
    }

    public function testBacktestRunsWalkForwardAndComputesEmpiricalMfe(): void
    {
        $stock = Stock::findOne(['symbol' => 'AMZN']) ?? Stock::findOne(['symbol' => 'NVDA']);
        $this->assertNotNull($stock);

        $bt = (new CandlestickBacktestService())->runStockBacktest($stock, [
            'timeframe'       => 24,
            'patternGroup'    => CandleLearningProfile::GROUP_ALL_BULL,
            'minScore'        => 55,
            'lookbackCandles' => 300,
            'trendFilter'     => false,
            'volConfirm'      => false,
            'tpModel'         => 'balanced',
        ]);

        $this->assertTrue($bt['success']);
        $this->assertSame(CandleLearningProfile::GROUP_ALL_BULL, $bt['params']['patternGroup']);
        $this->assertSame(55, $bt['params']['minScore']);
        $this->assertSame('Candle(All Bullish, S>=55)', $bt['params']['setupLabel']);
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
        $stock = Stock::findOne(['symbol' => 'AMZN']) ?? Stock::findOne(['symbol' => 'NVDA']);
        $this->assertNotNull($stock);
        $this->assertTrue($this->learner->ensureTablesReady());

        $tx = Yii::$app->db->beginTransaction();
        try {
            CandleBacktestTrial::deleteAll(['stock_id' => $stock->id]);
            CandleLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $btService = new CandlestickBacktestService();
            $bt1 = $btService->runStockBacktest($stock, [
                'timeframe'       => 24,
                'patternGroup'    => CandleLearningProfile::GROUP_ALL_BULL,
                'minScore'        => 55,
                'lookbackCandles' => 150,
                'trendFilter'     => false,
                'volConfirm'      => false,
                'tpModel'         => 'balanced',
            ]);
            $this->assertTrue($bt1['success']);

            $p1 = $this->learner->recordBacktestResult($stock, $bt1, CandleBacktestTrial::SOURCE_MANUAL, true);
            $this->assertNotNull($p1);
            $c1 = (float) $p1->certainty_score;

            // Pengujian lanjutan horizon 300 bar menaikkan kepastian kumulatif
            $bt2 = $btService->runStockBacktest($stock, [
                'timeframe'       => 24,
                'patternGroup'    => CandleLearningProfile::GROUP_ALL_BULL,
                'minScore'        => 55,
                'lookbackCandles' => 300,
                'trendFilter'     => false,
                'volConfirm'      => false,
                'tpModel'         => 'balanced',
            ]);
            $p2 = $this->learner->recordBacktestResult($stock, $bt2, CandleBacktestTrial::SOURCE_LEARNING, true);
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
        $stock = Stock::findOne(['symbol' => 'AMZN']) ?? Stock::findOne(['symbol' => 'NVDA']);
        $this->assertNotNull($stock);
        $this->assertTrue($this->learner->ensureTablesReady());

        $tx = Yii::$app->db->beginTransaction();
        try {
            CandleBacktestTrial::deleteAll(['stock_id' => $stock->id]);
            CandleLearningProfile::deleteAll(['stock_id' => $stock->id]);

            $res = $this->learner->optimizeForStock($stock, 24, [
                'mode' => CandlestickLearningService::MODE_QUICK,
            ]);
            $this->assertTrue($res['success']);
            $this->assertGreaterThanOrEqual(40, $res['tested_count']);

            $best = $res['best_profile'];
            $this->assertNotNull($best);
            $this->assertSame(1, (int) $best->is_best);

            $overrideMap = $this->learner->getLearnedOverrideMap(24);
            $this->assertArrayHasKey((int) $stock->id, $overrideMap);
            $ov = $overrideMap[(int) $stock->id];
            $this->assertSame((string) $best->pattern_group, $ov['pattern_group']);
            $this->assertSame((int) $best->min_score, $ov['min_score']);
            $this->assertSame((string) $best->tp_model, $ov['tp_model']);

            $candleService = new CandlestickService();
            $analysis = $candleService->analyzeStock((int) $stock->id, [
                'timeframe'       => 24,
                'lookback'        => 60,
                'allow_neutral'   => true,
                'patternGroup'    => $ov['pattern_group'],
                'learnedMinScore' => $ov['min_score'],
                'tpModel'         => $ov['tp_model'],
                'learnedTpMeta'   => $ov['tp_meta'],
                'usedLearned'     => true,
            ]);

            $this->assertNotNull($analysis);
            $this->assertTrue($analysis['used_learned']);
            $this->assertNotEmpty($analysis['tp_source']);
            $this->assertNotNull($analysis['target_3']);
            if (in_array($analysis['action'], [CandlestickService::ACTION_BUY, CandlestickService::ACTION_STRONG_BUY, CandlestickService::ACTION_WATCH], true)
                && !str_contains((string) $analysis['pattern_code'], 'BEARISH')
                && $analysis['pattern_code'] !== CandlestickService::PATTERN_SHOOTING_STAR
                && $analysis['pattern_code'] !== CandlestickService::PATTERN_EVENING_STAR
            ) {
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
            $this->assertNull($memDb->getTableSchema(CandleLearningProfile::tableName(), true));
            $this->assertNull($memDb->getTableSchema(CandleBacktestTrial::tableName(), true));

            Yii::$app->set('db', $memDb);

            $this->assertSame([], $this->learner->getLearnedProfileMap(24));
            $this->assertSame([], $this->learner->getLearnedOverrideMap(24));
            $this->assertNull($this->learner->getBestSetup(1, 24));
            $this->assertSame([], $this->learner->getLeaderboard(1, 24));

            $this->assertNotNull($memDb->getTableSchema(CandleLearningProfile::tableName(), true));
            $this->assertNotNull($memDb->getTableSchema(CandleBacktestTrial::tableName(), true));

            $brokenDb = new \yii\db\Connection(['dsn' => 'sqlite:/__nonexistent_candle_test_dir__/missing.db']);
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

        $agg2h = CandlestickService::aggregateSessionCandles($bars, 2);
        $this->assertCount(3, $agg2h);
        $this->assertStringStartsWith('2026-10-01', $agg2h[0]['date']);
        $this->assertStringStartsWith('2026-10-01', $agg2h[1]['date']);
        $this->assertStringStartsWith('2026-10-02', $agg2h[2]['date']);

        $agg4h = CandlestickService::aggregateSessionCandles($bars, 4);
        $this->assertCount(2, $agg4h);
        $this->assertStringStartsWith('2026-10-01', $agg4h[0]['date']);
        $this->assertStringStartsWith('2026-10-02', $agg4h[1]['date']);

        $stock = Stock::findOne(['symbol' => 'AMZN']) ?? Stock::findOne(['symbol' => 'NVDA']);
        $this->assertNotNull($stock);

        $analysis = (new CandlestickService())->analyzeStock((int) $stock->id, [
            'timeframe'     => CandlestickService::TIMEFRAME_1D,
            'lookback'      => 60,
            'allow_neutral' => true,
        ]);
        $this->assertNotNull($analysis);
        $this->assertArrayHasKey('ema20', $analysis);
        $this->assertArrayHasKey('ma50', $analysis);
        $this->assertArrayHasKey('atr', $analysis);
        $this->assertArrayHasKey('atr_pct', $analysis);
        $this->assertArrayHasKey('is_quick_rebound', $analysis);
        $this->assertArrayHasKey('quick_rebound_score', $analysis);
        $this->assertArrayHasKey('checklist', $analysis);
        $this->assertCount(6, $analysis['checklist']);
        $this->assertArrayHasKey('target_1', $analysis);
        $this->assertArrayHasKey('target_2', $analysis);
        $this->assertArrayHasKey('target_3', $analysis);
    }
}
