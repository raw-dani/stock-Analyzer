<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\BpBacktestTrial;
use app\models\DailyPrice;
use app\models\IntradayPrice;
use app\models\Stock;
use app\services\BacktestMetricsHelper;
use app\services\BullishPatternBacktestService;
use app\services\BullishPatternLearningService;
use app\services\BullishPatternService;
use app\services\ScannerCacheService;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * Controller untuk Scanner & Detail Pola Bullish Continuation & Breakout:
 * Cup and Handle, Bullish Rectangle, Bullish Pennant, Bullish Flag, dan Ascending Triangle.
 * Terintegrasi dengan Adaptive Learning, Walk-Forward Backtesting, Learning TP, dan Kalibrasi MFE.
 */
final class BullishPatternController extends Controller
{
    private const SCAN_CACHE_TTL = 900;
    private const SORTS = ['confidence', 'target', 'rr', 'distance', 'rvol', 'symbol'];

    public function actionIndex(): string
    {
        $params = $this->resolveParams();
        $useLearned = (bool) Yii::$app->request->get('useLearned', false);
        $learner = new BullishPatternLearningService();
        $learnedMap = $learner->getLearnedProfileMap($params['timeframe']);
        $configOverrides = $useLearned ? $learner->getLearnedConfigMap($params['timeframe']) : [];
        $tpOverrides = $useLearned ? $learner->getLearnedTpOverrideMap($params['timeframe']) : [];

        Yii::info("Bullish Patterns Scan: timeframe={$params['timeframe']}, patternType={$params['patternType']}, useLearned=" . ($useLearned ? '1' : '0'), 'app\controllers\bullishpattern');
        [$results, $fromCache] = $this->cachedScan($params, $useLearned, $configOverrides, $tpOverrides);
        $results = $this->sortResults($results, $params['sort']);

        $cupCount = count(array_filter($results, fn($r) => ($r['pattern_type'] ?? '') === BullishPatternService::PATTERN_CUP_AND_HANDLE));
        $rectCount = count(array_filter($results, fn($r) => ($r['pattern_type'] ?? '') === BullishPatternService::PATTERN_BULLISH_RECTANGLE));
        $pennantCount = count(array_filter($results, fn($r) => ($r['pattern_type'] ?? '') === BullishPatternService::PATTERN_BULLISH_PENNANT));
        $flagCount = count(array_filter($results, fn($r) => ($r['pattern_type'] ?? '') === BullishPatternService::PATTERN_BULLISH_FLAG));
        $triangleCount = count(array_filter($results, fn($r) => ($r['pattern_type'] ?? '') === BullishPatternService::PATTERN_ASCENDING_TRIANGLE));

        $breakoutCount = count(array_filter($results, fn($r) => !empty($r['breakout'])));
        $shakeoutCount = count(array_filter($results, fn($r) => !empty($r['is_shakeout_low']) || ($r['trade_status'] ?? '') === BullishPatternService::STATUS_SHAKEOUT_LOW));
        $buyZoneCount = count(array_filter($results, fn($r) => in_array($r['trade_status'] ?? '', [
            BullishPatternService::STATUS_BUY_ZONE,
            BullishPatternService::STATUS_RETEST,
            BullishPatternService::STATUS_SHAKEOUT_LOW,
            BullishPatternService::STATUS_CONSOLIDATION_BOUNCE,
        ], true)));
        $bullTrapCount = count(array_filter($results, fn($r) => !empty($r['bull_trap_detected'])));
        $highRrCount = count(array_filter($results, fn($r) => ((float)($r['best_rr'] ?? 0)) >= 2.0));

        return $this->render('index', array_merge($params, [
            'results'              => $results,
            'fromCache'            => $fromCache,
            'timeframes'           => BullishPatternService::getTimeframes(),
            'patternTypes'         => BullishPatternService::getPatternTypes(),
            'statusOptions'        => BullishPatternService::getStatusOptions(),
            'falseBreakoutFilters' => BullishPatternService::getFalseBreakoutFilters(),
            'filterParams'         => $this->filterParams($params, $useLearned),
            'stats'                => $this->scanStats(),
            'lookbackDays'         => $params['lookback'],
            'cupCount'             => $cupCount,
            'rectCount'            => $rectCount,
            'pennantCount'         => $pennantCount,
            'flagCount'            => $flagCount,
            'triangleCount'        => $triangleCount,
            'breakoutCount'        => $breakoutCount,
            'shakeoutCount'        => $shakeoutCount,
            'buyZoneCount'         => $buyZoneCount,
            'bullTrapCount'        => $bullTrapCount,
            'highRrCount'          => $highRrCount,
            'useLearned'           => $useLearned,
            'learnedMap'           => $learnedMap,
        ]));
    }

    public function actionDetail(string $symbol): string
    {
        $req = Yii::$app->request;
        $params = $this->resolveParams();
        $stock = Stock::find()->where(['symbol' => $symbol])->one();
        if ($stock === null) {
            throw new NotFoundHttpException("Stock {$symbol} tidak ditemukan.");
        }

        $timeframes = BullishPatternService::getTimeframes();
        $learner = new BullishPatternLearningService();
        $runLearn = (bool) $req->get('learn', false);
        $learnMode = (string) $req->get('learnMode', BullishPatternLearningService::MODE_QUICK);
        $btLookback = (int) $req->get('btLookback', 300);
        $btFee = (float) $req->get('btFee', 0.30);
        $btSlippage = (float) $req->get('btSlippage', 0.10);
        $is2h = ($params['timeframe'] === BullishPatternService::TIMEFRAME_2H);
        $btMinRr = (float) $req->get('btMinRr', $is2h ? 1.50 : 1.20);
        $btMaxZone = (float) $req->get('btMaxZone', $is2h ? 2.0 : 3.0);

        $learningResult = null;
        if ($runLearn) {
            $learningResult = $learner->optimizeForStock($stock, $params['timeframe'], [
                'mode'            => $learnMode,
                'lookbackCandles' => $btLookback,
                'patternType'     => $params['patternType'],
                'feePct'          => $btFee,
                'slippagePct'     => $btSlippage,
                'minRr'           => $btMinRr,
                'maxBreakoutZone' => $btMaxZone,
                'source'          => BpBacktestTrial::SOURCE_LEARNING,
            ]);
            if (!empty($learningResult['success']) && !empty($learningResult['best_profile'])) {
                $bp = $learningResult['best_profile'];
                $badge = BullishPatternService::getPatternBadge((string) $bp->pattern_type);
                $patLabel = $bp->pattern_type === BullishPatternService::PATTERN_ALL ? 'Semua Pola' : $badge['label'];
                Yii::$app->session->setFlash(
                    'success',
                    sprintf(
                        'Learning selesai (%d pengujian dalam %.0f ms)! Setup terbaik %s (%s): Fokus %s, Mode %s, TP %s — Net %+.2f%% (Kepastian %.1f%%).',
                        $learningResult['tested_count'],
                        $learningResult['elapsed_ms'],
                        $stock->symbol,
                        $timeframes[$params['timeframe']] ?? "{$params['timeframe']}H",
                        $patLabel,
                        strtoupper($bp->entry_mode),
                        BullishPatternBacktestService::getTpLabel((string) $bp->tp_model),
                        $bp->combined_net_return,
                        $bp->certainty_score
                    )
                );
            } elseif (!empty($learningResult['message'])) {
                Yii::$app->session->setFlash('warning', $learningResult['message']);
            }
        }

        $bestLearned = $learner->getBestSetup((int) $stock->id, $params['timeframe'], $params['patternType']);
        $useDefaultParam = (bool) $req->get('useDefault', false);
        $explicitPat = $req->get('patternType');
        $explicitBtMode = $req->get('btMode');
        $explicitBtTp = $req->get('btTpModel');
        $autoAppliedLearned = false;

        // Terapkan setup terpelajari otomatis bila user tidak mengunci manual (atau tepat setelah Auto-Learning)
        if ($bestLearned !== null && !$useDefaultParam && ($runLearn || ($explicitPat === null && $explicitBtMode === null && $explicitBtTp === null))) {
            $params['patternType'] = (string) $bestLearned->pattern_type;
            $btPatternType = (string) $bestLearned->pattern_type;
            $btMode = (string) $bestLearned->entry_mode;
            $btTpModel = (string) $bestLearned->tp_model;
            $btTrendFilter = (bool) $bestLearned->trend_filter;
            $btVolumeFilter = (bool) $bestLearned->volume_filter;
            $btTrailingSl = (bool) $bestLearned->trailing_sl;
            $autoAppliedLearned = true;
        } else {
            $btPatternType = (string) $req->get('btPatternType', $params['patternType']);
            $btMode = (string) $req->get('btMode', BullishPatternBacktestService::MODE_BREAKOUT);
            $defaultTpModel = ($is2h && in_array('atr_dynamic', BullishPatternBacktestService::getTpModelNames(), true))
                ? 'atr_dynamic'
                : BullishPatternBacktestService::TP_MODEL_MEASURED;
            $btTpModel = (string) $req->get('btTpModel', $defaultTpModel);
            $btTrendFilter = (bool) $req->get('btTrendFilter', 1);
            $btVolumeFilter = (bool) $req->get('btVolumeFilter', 1);
            $btTrailingSl = (bool) $req->get('btTrailingSl', 1);
        }

        // --- Backtesting Engine Execution (sebelum live detect agar MFE siap mengkalibrasi TP) ---
        $runBacktest = (bool) $req->get('backtest', false) || ($runLearn && !empty($learningResult['success']));
        $backtestResult = null;
        $recordedProfile = null;

        if ($runBacktest) {
            $btService = new BullishPatternBacktestService();
            $backtestResult = $btService->runStockBacktest($stock, [
                'timeframe'       => $params['timeframe'],
                'lookbackCandles' => $btLookback,
                'patternType'     => $btPatternType,
                'feePct'          => $btFee,
                'slippagePct'     => $btSlippage,
                'entryMode'       => $btMode,
                'tpModel'         => $btTpModel,
                'trendFilter'     => $btTrendFilter,
                'volumeFilter'    => $btVolumeFilter,
                'trailingSl'      => $btTrailingSl,
                'minRr'           => $btMinRr,
                'maxBreakoutZone' => $btMaxZone,
            ]);

            if (!$runLearn && !empty($backtestResult['success'])) {
                $recordedProfile = $learner->recordBacktestResult(
                    $stock,
                    $backtestResult,
                    BpBacktestTrial::SOURCE_MANUAL,
                    true
                );
                $bestLearned = $learner->getBestSetup((int) $stock->id, $params['timeframe'], $params['patternType']);
            } elseif ($runLearn && $bestLearned !== null) {
                $recordedProfile = $bestLearned;
            }
        }

        // Kalibrasi TP live Trading Plan dari memori Learning / hasil backtesting aktual
        $liveTpMeta = [];
        if ($bestLearned !== null && ($autoAppliedLearned || $bestLearned->tp_model === $btTpModel)) {
            $liveTpMeta = BacktestMetricsHelper::extractTpMeta($bestLearned);
        }
        if ((empty($liveTpMeta['mfe_p35']) || empty($liveTpMeta['mfe_p60']))
            && !empty($backtestResult['success'])
            && !empty($backtestResult['combined'])
        ) {
            $liveTpMeta = $backtestResult['combined'];
        }
        $liveTpModel = ($autoAppliedLearned || $runBacktest || ($bestLearned !== null && $bestLearned->tp_model === $btTpModel))
            ? $btTpModel
            : null;

        $service = new BullishPatternService();
        $pattern = null;
        $candles = [];
        try {
            $pattern = $service->detectPattern(
                $stock->id,
                $params['timeframe'],
                $params['lookback'],
                $params['patternType'],
                $liveTpModel,
                $liveTpMeta
            );
            [$candles] = $service->getAnalysisCandles($stock->id, $params['timeframe'], $params['lookback']);
        } catch (\InvalidArgumentException $e) {
            Yii::$app->session->setFlash('warning', $e->getMessage());
        }

        $leaderboard = $learner->getLeaderboard((int) $stock->id, $params['timeframe'], 15, BullishPatternService::PATTERN_ALL);
        $byPattern = $learner->getBestByPatternType((int) $stock->id, $params['timeframe']);
        $byTpModel = $learner->getBestByTpModel((int) $stock->id, $params['timeframe'], BullishPatternService::PATTERN_ALL);
        $crossTfSummary = $learner->getCrossTimeframeSummary((int) $stock->id, BullishPatternService::PATTERN_ALL);

        return $this->render('detail', array_merge($params, [
            'stock'                => $stock,
            'pattern'              => $pattern,
            'candles'              => $candles,
            'timeframes'           => $timeframes,
            'patternTypes'         => BullishPatternService::getPatternTypes(),
            'statusOptions'        => BullishPatternService::getStatusOptions(),
            'falseBreakoutFilters' => BullishPatternService::getFalseBreakoutFilters(),
            'filterParams'         => $this->filterParams($params),
            'stats'                => $this->scanStats(),
            'lookbackDays'         => $params['lookback'],
            'runBacktest'          => $runBacktest,
            'backtestResult'       => $backtestResult,
            'btLookback'           => $btLookback,
            'btPatternType'        => $btPatternType,
            'btFee'                => $btFee,
            'btSlippage'           => $btSlippage,
            'btMode'               => $btMode,
            'btTpModel'            => $btTpModel,
            'btTrendFilter'        => $btTrendFilter,
            'btVolumeFilter'       => $btVolumeFilter,
            'btTrailingSl'         => $btTrailingSl,
            'btMinRr'              => $btMinRr,
            'btMaxZone'            => $btMaxZone,
            'runLearn'             => $runLearn,
            'learnMode'            => $learnMode,
            'learningResult'       => $learningResult,
            'bestLearned'          => $bestLearned,
            'autoAppliedLearned'   => $autoAppliedLearned,
            'recordedProfile'      => $recordedProfile,
            'leaderboard'          => $leaderboard,
            'byPattern'            => $byPattern,
            'byTpModel'            => $byTpModel,
            'crossTfSummary'       => $crossTfSummary,
        ]));
    }

    private function resolveParams(): array
    {
        $req = Yii::$app->request;
        $tf = BullishPatternService::normalizeTimeframe((int) $req->get('timeframe', BullishPatternService::DEFAULT_TIMEFRAME));
        if (!array_key_exists($tf, BullishPatternService::getTimeframes())) {
            $tf = BullishPatternService::DEFAULT_TIMEFRAME;
        }
        $lookback = (int) $req->get('lookback', $req->get('lookbackDays', BullishPatternService::DEFAULT_LOOKBACK));
        $patternType = (string) $req->get('patternType', BullishPatternService::PATTERN_ALL);
        if (!array_key_exists($patternType, BullishPatternService::getPatternTypes())) {
            $patternType = BullishPatternService::PATTERN_ALL;
        }
        $statusFilter = (string) $req->get('statusFilter', 'all');
        $minRr = (float) $req->get('minRr', 0.0);
        $breakoutOnly = (bool) $req->get('breakoutOnly', false);
        $volOnly = (bool) $req->get('volOnly', false);
        $falseBreakoutFilter = (string) $req->get('falseBreakoutFilter', BullishPatternService::RISK_ALL);
        $minConf = (int) $req->get('minConfidence', 0);
        $sort = (string) $req->get('sort', 'confidence');
        if (!in_array($sort, self::SORTS, true)) {
            $sort = 'confidence';
        }

        return [
            'timeframe' => $tf,
            'lookback' => max(15, min(500, $lookback)),
            'patternType' => $patternType,
            'statusFilter' => $statusFilter,
            'minRr' => max(0.0, $minRr),
            'breakoutOnly' => $breakoutOnly,
            'volOnly' => $volOnly,
            'falseBreakoutFilter' => $falseBreakoutFilter,
            'minConfidence' => max(0, min(100, $minConf)),
            'sort' => $sort,
        ];
    }

    private function filterParams(array $p, bool $useLearned = false): array
    {
        return [
            'timeframe' => $p['timeframe'],
            'lookback' => $p['lookback'],
            'patternType' => $p['patternType'] !== BullishPatternService::PATTERN_ALL ? $p['patternType'] : null,
            'statusFilter' => $p['statusFilter'] !== 'all' ? $p['statusFilter'] : null,
            'minRr' => $p['minRr'] > 0 ? $p['minRr'] : null,
            'breakoutOnly' => $p['breakoutOnly'] ? '1' : null,
            'volOnly' => $p['volOnly'] ? '1' : null,
            'falseBreakoutFilter' => $p['falseBreakoutFilter'] !== BullishPatternService::RISK_ALL ? $p['falseBreakoutFilter'] : null,
            'minConfidence' => $p['minConfidence'] ?: null,
            'useLearned' => $useLearned ? '1' : null,
        ];
    }

    private function cachedScan(array $p, bool $useLearned = false, array $configOverrides = [], array $tpOverrides = []): array
    {
        $learnedHash = $useLearned ? md5(json_encode([$configOverrides, $tpOverrides])) : '0';
        $args = [
            $p['timeframe'],
            $p['lookback'],
            $p['patternType'],
            $p['statusFilter'],
            $p['minRr'],
            $p['breakoutOnly'],
            $p['volOnly'],
            $p['falseBreakoutFilter'],
            $p['minConfidence'],
            $learnedHash,
        ];
        $key = ScannerCacheService::buildCacheKey('bullish_pattern', $args, (int) $p['timeframe']);
        $cached = Yii::$app->cache->get($key);
        if (is_array($cached)) {
            return [$cached, true];
        }

        $service = new BullishPatternService();
        try {
            $results = $service->scanAll(
                $p['timeframe'],
                $p['lookback'],
                $p['patternType'],
                $p['statusFilter'],
                $p['minRr'],
                $p['breakoutOnly'],
                $p['volOnly'],
                $p['falseBreakoutFilter'],
                $p['minConfidence'],
                $configOverrides,
                $tpOverrides
            );
        } catch (\InvalidArgumentException $e) {
            Yii::$app->session->setFlash('warning', $e->getMessage());
            $results = [];
        }

        Yii::$app->cache->set($key, $results, ScannerCacheService::DEFAULT_TTL);
        return [$results, false];
    }

    private function sortResults(array $results, string $sort): array
    {
        switch ($sort) {
            case 'rr':
                usort($results, fn ($a, $b) => ((float) ($b['best_rr'] ?? 0)) <=> ((float) ($a['best_rr'] ?? 0)));
                break;
            case 'distance':
                usort($results, fn ($a, $b) => abs((float) ($a['distance_resistance_pct'] ?? 999)) <=> abs((float) ($b['distance_resistance_pct'] ?? 999)));
                break;
            case 'rvol':
                usort($results, fn ($a, $b) => ((float) ($b['rvol'] ?? 0)) <=> ((float) ($a['rvol'] ?? 0)));
                break;
            case 'target':
                usort($results, fn ($a, $b) => (($b['target_price'] - $b['current_price']) / max($b['current_price'], 0.0001)) <=> (($a['target_price'] - $a['current_price']) / max($a['current_price'], 0.0001)));
                break;
            case 'symbol':
                usort($results, fn ($a, $b) => strcmp($a['symbol'], $b['symbol']));
                break;
            default:
                usort($results, fn ($a, $b) => $b['confidence'] <=> $a['confidence']);
        }
        return $results;
    }

    private function scanStats(): array
    {
        $key = 'bullish-pattern:stats';
        $cached = Yii::$app->cache->get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $stats = [
            'stockCount' => (int) Stock::find()->where(['active' => true])->count(),
            'priceCount' => (int) DailyPrice::find()->count(),
            'intradayCount' => (int) IntradayPrice::find()->count(),
            'dailyMax' => DailyPrice::find()->max('date'),
            'intradayMax' => IntradayPrice::find()->max('datetime'),
        ];
        Yii::$app->cache->set($key, $stats, self::SCAN_CACHE_TTL);
        return $stats;
    }
}
