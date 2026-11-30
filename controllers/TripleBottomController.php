<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\TbBacktestTrial;
use app\services\BacktestMetricsHelper;
use app\services\ScannerCacheService;
use app\services\TripleBottomBacktestService;
use app\services\TripleBottomLearningService;
use app\services\TripleBottomService;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * Controller untuk Scanner & Detail Pola Triple Bottom / Inverted H&S / Shakeout Low
 * Terintegrasi dengan Adaptive Learning, Walk-Forward Backtesting, Learning TP, dan Kalibrasi MFE.
 */
final class TripleBottomController extends Controller
{
    private const SCAN_CACHE_TTL = 900;
    private const SORTS = ['confidence', 'target', 'rr', 'distance', 'rvol', 'symbol', 'low1_date'];

    public function actionIndex(): string
    {
        $params = $this->resolveParams();
        $useLearned = (bool) Yii::$app->request->get('useLearned', false);
        $learner = new TripleBottomLearningService();
        $learnedMap = $learner->getLearnedProfileMap($params['timeframe'], $params['patternType']);
        $configOverrides = $useLearned ? $learner->getLearnedConfigMap($params['timeframe'], $params['patternType']) : [];
        $tpOverrides = $useLearned ? $learner->getLearnedTpOverrideMap($params['timeframe'], $params['patternType']) : [];

        Yii::info("Triple Bottom & IHS Scan: timeframe={$params['timeframe']}, lookback={$params['lookback']}, patternType={$params['patternType']}, useLearned=" . ($useLearned ? '1' : '0'), 'app\controllers\triplebottom');
        [$results, $fromCache] = $this->cachedScan($params, $useLearned, $configOverrides, $tpOverrides);
        $results = $this->sortResults($results, $params['sort']);

        $tbCount = count(array_filter($results, fn($r) => ($r['pattern_type'] ?? '') === TripleBottomService::PATTERN_TRIPLE_BOTTOM));
        $ihsCount = count(array_filter($results, fn($r) => ($r['pattern_type'] ?? '') === TripleBottomService::PATTERN_INVERSE_HS));
        $shakeoutCount = count(array_filter($results, fn($r) => ($r['pattern_type'] ?? '') === TripleBottomService::PATTERN_SHAKEOUT_LOW || !empty($r['is_shakeout_low'])));
        $bullTrapCount = count(array_filter($results, fn($r) => !empty($r['bull_trap_detected'])));
        $safeBreakoutCount = count(array_filter($results, fn($r) => ($r['false_breakout_risk'] ?? '') === TripleBottomService::RISK_LOW && !empty($r['breakout'])));

        return $this->render('index', array_merge($params, [
            'results'              => $results,
            'fromCache'            => $fromCache,
            'timeframes'           => TripleBottomService::getTimeframes(),
            'patternTypes'         => TripleBottomService::getPatternTypes(),
            'falseBreakoutFilters' => TripleBottomService::getFalseBreakoutFilters(),
            'filterParams'         => $this->filterParams($params, $useLearned),
            'stats'                => $this->scanStats(),
            'lookbackDays'         => $params['lookback'],
            'tbCount'              => $tbCount,
            'ihsCount'             => $ihsCount,
            'shakeoutCount'        => $shakeoutCount,
            'bullTrapCount'        => $bullTrapCount,
            'safeBreakoutCount'    => $safeBreakoutCount,
            'useLearned'           => $useLearned,
            'learnedMap'           => $learnedMap,
        ]));
    }

    public function actionDetail(string $symbol): string
    {
        $req = Yii::$app->request;
        $params = $this->resolveParams();
        $stock = \app\models\Stock::find()->where(['symbol' => $symbol])->one();
        if ($stock === null) {
            throw new NotFoundHttpException("Stock {$symbol} tidak ditemukan.");
        }

        $timeframes = TripleBottomService::getTimeframes();
        $learner = new TripleBottomLearningService();
        $runLearn = (bool) $req->get('learn', false);
        $learnMode = (string) $req->get('learnMode', TripleBottomLearningService::MODE_QUICK);
        $btLookback = (int) $req->get('btLookback', 300);
        $btFee = (float) $req->get('btFee', 0.30);
        $btSlippage = (float) $req->get('btSlippage', 0.10);
        $btMinRr = (float) $req->get('btMinRr', 1.20);
        $btMaxZone = (float) $req->get('btMaxZone', 3.0);

        $learningResult = null;
        if ($runLearn) {
            $learningResult = $learner->optimizeForStock($stock, $params['timeframe'], [
                'mode'             => $learnMode,
                'lookbackCandles'  => $btLookback,
                'patternType'      => $params['patternType'],
                'feePct'           => $btFee,
                'slippagePct'      => $btSlippage,
                'minSeparation'    => $params['minSeparation'],
                'maxSeparation'    => $params['maxSeparation'] ?? 45,
                'necklineMinDepth' => $params['necklineMinDepth'],
                'minRr'            => $btMinRr,
                'maxBreakoutZone'  => $btMaxZone,
                'source'           => TbBacktestTrial::SOURCE_LEARNING,
            ]);
            if (!empty($learningResult['success']) && !empty($learningResult['best_profile'])) {
                $bp = $learningResult['best_profile'];
                Yii::$app->session->setFlash(
                    'success',
                    sprintf(
                        'Learning selesai (%d pengujian dalam %.0f ms)! Setup terbaik %s (%s): Tol %.1f%%, Mode %s, TP %s — Net %+.2f%% (Kepastian %.1f%%).',
                        $learningResult['tested_count'],
                        $learningResult['elapsed_ms'],
                        $stock->symbol,
                        $timeframes[$params['timeframe']] ?? "{$params['timeframe']}H",
                        (float) $bp->tolerance_pct,
                        strtoupper($bp->entry_mode),
                        TripleBottomBacktestService::getTpLabel((string) $bp->tp_model),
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
        $explicitTol = $req->get('tolerance');
        $explicitBtMode = $req->get('btMode');
        $explicitBtTp = $req->get('btTpModel');
        $autoAppliedLearned = false;

        // Terapkan setup terpelajari otomatis bila user tidak mengunci manual (atau tepat setelah Auto-Learning)
        if ($bestLearned !== null && !$useDefaultParam && ($runLearn || ($explicitTol === null && $explicitBtMode === null && $explicitBtTp === null))) {
            $params['tolerancePercent'] = (float) $bestLearned->tolerance_pct;
            $params['tolerance'] = $params['tolerancePercent'] / 100.0;
            $btTolerance = (float) $bestLearned->tolerance_pct;
            $btMode = (string) $bestLearned->entry_mode;
            $btTpModel = (string) $bestLearned->tp_model;
            $btTrendFilter = (bool) $bestLearned->trend_filter;
            $btVolumeFilter = (bool) $bestLearned->volume_filter;
            $btTrailingSl = (bool) $bestLearned->trailing_sl;
            $autoAppliedLearned = true;
        } else {
            $btTolerance = (float) $req->get('btTolerance', round($params['tolerancePercent'], 1));
            $btMode = (string) $req->get('btMode', TripleBottomBacktestService::MODE_BREAKOUT);
            $btTpModel = (string) $req->get('btTpModel', TripleBottomBacktestService::TP_MODEL_MEASURED);
            $btTrendFilter = (bool) $req->get('btTrendFilter', 1);
            $btVolumeFilter = (bool) $req->get('btVolumeFilter', 1);
            $btTrailingSl = (bool) $req->get('btTrailingSl', 1);
        }

        // --- Backtesting Engine Execution (jalankan terlebih dulu untuk kalibrasi TP MFE live) ---
        $runBacktest = (bool) $req->get('backtest', false) || ($runLearn && !empty($learningResult['success']));
        $backtestResult = null;
        $recordedProfile = null;

        if ($runBacktest) {
            $btService = new TripleBottomBacktestService();
            $backtestResult = $btService->runStockBacktest($stock, [
                'timeframe'        => $params['timeframe'],
                'lookbackCandles'  => $btLookback,
                'patternType'      => $params['patternType'],
                'tolerancePercent' => $btTolerance,
                'minSeparation'    => $params['minSeparation'],
                'maxSeparation'    => $params['maxSeparation'] ?? 45,
                'necklineMinDepth' => $params['necklineMinDepth'],
                'feePct'           => $btFee,
                'slippagePct'      => $btSlippage,
                'entryMode'        => $btMode,
                'tpModel'          => $btTpModel,
                'trendFilter'      => $btTrendFilter,
                'volumeFilter'     => $btVolumeFilter,
                'trailingSl'       => $btTrailingSl,
                'minRr'            => $btMinRr,
                'maxBreakoutZone'  => $btMaxZone,
            ]);

            if (!$runLearn && !empty($backtestResult['success'])) {
                $recordedProfile = $learner->recordBacktestResult(
                    $stock,
                    $backtestResult,
                    TbBacktestTrial::SOURCE_MANUAL,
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

        $service = new TripleBottomService();
        $pattern = null;
        $candles = [];
        try {
            $pattern = $service->detectPattern(
                $stock->id,
                $params['timeframe'],
                $params['lookback'],
                $params['tolerance'],
                $params['minSeparation'],
                $params['maxSeparation'],
                $params['necklineMinDepth'],
                $params['patternType'],
                $liveTpModel,
                $liveTpMeta
            );
            [$candles] = $service->getAnalysisCandles($stock->id, $params['timeframe'], $params['lookback']);
        } catch (\InvalidArgumentException $e) {
            Yii::$app->session->setFlash('warning', $e->getMessage());
        }

        $leaderboard = $learner->getLeaderboard((int) $stock->id, $params['timeframe'], 15, $params['patternType']);
        $byTolerance = $learner->getBestByTolerance((int) $stock->id, $params['timeframe'], $params['patternType']);
        $byTpModel = $learner->getBestByTpModel((int) $stock->id, $params['timeframe'], $params['patternType']);
        $crossTfSummary = $learner->getCrossTimeframeSummary((int) $stock->id, $params['patternType']);

        return $this->render('detail', array_merge($params, [
            'stock'                => $stock,
            'pattern'              => $pattern,
            'candles'              => $candles,
            'timeframes'           => $timeframes,
            'patternTypes'         => TripleBottomService::getPatternTypes(),
            'falseBreakoutFilters' => TripleBottomService::getFalseBreakoutFilters(),
            'filterParams'         => $this->filterParams($params),
            'stats'                => $this->scanStats(),
            'lookbackDays'         => $params['lookback'],
            'runBacktest'          => $runBacktest,
            'backtestResult'       => $backtestResult,
            'btLookback'           => $btLookback,
            'btTolerance'          => $btTolerance,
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
            'byTolerance'          => $byTolerance,
            'byTpModel'            => $byTpModel,
            'crossTfSummary'       => $crossTfSummary,
        ]));
    }

    private function resolveParams(): array
    {
        $req = Yii::$app->request;
        $tf = TripleBottomService::normalizeTimeframe((int) $req->get('timeframe', TripleBottomService::DEFAULT_TIMEFRAME));
        if (!array_key_exists($tf, TripleBottomService::getTimeframes())) {
            $tf = TripleBottomService::DEFAULT_TIMEFRAME;
        }
        $lookback = (int) $req->get('lookback', $req->get('lookbackDays', TripleBottomService::DEFAULT_LOOKBACK));
        $tol = $req->get('tolerance');
        $tol = $tol !== null ? ((float) $tol > 1.0 ? (float) $tol / 100 : (float) $tol) : TripleBottomService::DEFAULT_TOLERANCE;
        $minSep = (int) $req->get('minSeparation', TripleBottomService::DEFAULT_MIN_SEPARATION);
        $maxSep = $req->get('maxSeparation') !== null && $req->get('maxSeparation') !== '' ? (int) $req->get('maxSeparation') : null;
        $nmd = $req->get('necklineMinDepth');
        $nmd = $nmd !== null ? ((float) $nmd > 1.0 ? (float) $nmd / 100 : (float) $nmd) : TripleBottomService::NECKLINE_MIN_DEPTH;
        $breakoutOnly = (bool) $req->get('breakoutOnly', false);
        $minConf = (int) $req->get('minConfidence', 0);
        $statusFilter = (string) $req->get('statusFilter', 'all');
        $minRr = (float) $req->get('minRr', 0.0);
        $volOnly = (bool) $req->get('volOnly', false);
        $patternType = (string) $req->get('patternType', TripleBottomService::PATTERN_ALL);
        $falseBreakoutFilter = (string) $req->get('falseBreakoutFilter', TripleBottomService::RISK_ALL);
        $sort = (string) $req->get('sort', 'confidence');
        if (!in_array($sort, self::SORTS, true)) {
            $sort = 'confidence';
        }

        return [
            'timeframe' => $tf,
            'lookback' => max(15, min(500, $lookback)),
            'tolerance' => max(0.001, min(0.20, $tol)),
            'tolerancePercent' => round(max(0.001, min(0.20, $tol)) * 100, 1),
            'minSeparation' => max(2, $minSep),
            'maxSeparation' => $maxSep,
            'necklineMinDepth' => max(0.0, min(0.50, $nmd)),
            'breakoutOnly' => $breakoutOnly,
            'minConfidence' => max(0, min(100, $minConf)),
            'statusFilter' => $statusFilter,
            'minRr' => max(0.0, $minRr),
            'volOnly' => $volOnly,
            'patternType' => $patternType,
            'falseBreakoutFilter' => $falseBreakoutFilter,
            'sort' => $sort,
        ];
    }

    private function filterParams(array $p, bool $useLearned = false): array
    {
        return [
            'timeframe' => $p['timeframe'],
            'lookback' => $p['lookback'],
            'tolerance' => $p['tolerancePercent'],
            'minSeparation' => $p['minSeparation'],
            'maxSeparation' => $p['maxSeparation'],
            'necklineMinDepth' => round($p['necklineMinDepth'] * 100, 1),
            'breakoutOnly' => $p['breakoutOnly'] ? '1' : null,
            'minConfidence' => $p['minConfidence'] ?: null,
            'statusFilter' => $p['statusFilter'] !== 'all' ? $p['statusFilter'] : null,
            'minRr' => $p['minRr'] > 0 ? $p['minRr'] : null,
            'volOnly' => $p['volOnly'] ? '1' : null,
            'patternType' => $p['patternType'] !== TripleBottomService::PATTERN_ALL ? $p['patternType'] : null,
            'falseBreakoutFilter' => $p['falseBreakoutFilter'] !== TripleBottomService::RISK_ALL ? $p['falseBreakoutFilter'] : null,
            'useLearned' => $useLearned ? '1' : null,
        ];
    }

    private function cachedScan(array $p, bool $useLearned = false, array $configOverrides = [], array $tpOverrides = []): array
    {
        $learnedHash = $useLearned ? md5(json_encode([$configOverrides, $tpOverrides])) : '0';
        $args = [
            $p['timeframe'],
            $p['lookback'],
            $p['tolerance'],
            $p['minSeparation'],
            $p['maxSeparation'],
            $p['breakoutOnly'],
            $p['minConfidence'],
            $p['necklineMinDepth'],
            $p['statusFilter'],
            $p['minRr'],
            $p['volOnly'],
            $p['patternType'],
            $p['falseBreakoutFilter'],
            $learnedHash,
        ];
        $key = ScannerCacheService::buildCacheKey('triple_bottom', $args, (int) $p['timeframe']);
        $cached = Yii::$app->cache->get($key);
        if (is_array($cached)) {
            return [$cached, true];
        }
        $service = new TripleBottomService();
        try {
            $results = $service->scanAll(
                $p['timeframe'],
                $p['lookback'],
                $p['tolerance'],
                $p['minSeparation'],
                $p['maxSeparation'],
                $p['breakoutOnly'],
                $p['minConfidence'],
                $p['necklineMinDepth'],
                $p['statusFilter'],
                $p['minRr'],
                $p['volOnly'],
                $p['patternType'],
                $p['falseBreakoutFilter'],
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
                usort($results, fn ($a, $b) => abs((float) ($a['distance_neckline_pct'] ?? 999)) <=> abs((float) ($b['distance_neckline_pct'] ?? 999)));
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
            case 'low1_date':
                usort($results, fn ($a, $b) => strcmp($b['low1_date'] ?? '', $a['low1_date'] ?? ''));
                break;
            default:
                usort($results, fn ($a, $b) => $b['confidence'] <=> $a['confidence']);
        }
        return $results;
    }

    private function scanStats(): array
    {
        $key = 'triple-bottom:stats';
        $cached = Yii::$app->cache->get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $stats = [
            'stockCount' => (int) \app\models\Stock::find()->where(['active' => true])->count(),
            'priceCount' => (int) \app\models\DailyPrice::find()->count(),
            'intradayCount' => (int) \app\models\IntradayPrice::find()->count(),
            'dailyMax' => \app\models\DailyPrice::find()->max('date'),
            'intradayMax' => \app\models\IntradayPrice::find()->max('datetime'),
            'intradaySyms' => (int) \app\models\IntradayPrice::find()->select('stock_id')->distinct()->count(),
        ];
        Yii::$app->cache->set($key, $stats, self::SCAN_CACHE_TTL);
        return $stats;
    }
}
