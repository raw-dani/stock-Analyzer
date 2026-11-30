<?php

declare(strict_types=1);

namespace app\controllers;

use app\services\DoubleBottomService;
use Yii;
use yii\web\Controller;

/**
 * Double Bottom Pattern Scanner - deteksi pola double bottom pada berbagai timeframe.
 * Perbaikan: default terpusat (DoubleBottomService::DEFAULT_*), validasi semua
 * parameter, cache hasil scan 15 menit, filter breakoutOnly/minConfidence,
 * sorting server-side, statistik coverage dihitung di controller (sekali).
 */
final class DoubleBottomController extends Controller
{
    private const SCAN_CACHE_TTL = 900;
    private const SORTS = ['confidence', 'trade_score', 'pattern_score', 'target', 'rr', 'distance', 'rvol', 'symbol', 'low1_date'];

    public function actionIndex(): string
    {
        $params = $this->resolveParams();
        $useLearned = (bool) Yii::$app->request->get('useLearned', false);
        $learner = new \app\services\DoubleBottomLearningService();
        $learnedMap = $learner->getLearnedProfileMap($params['timeframe']);
        $configOverrides = $useLearned ? $learner->getLearnedConfigMap($params['timeframe']) : [];
        $tpOverrides = $useLearned ? $learner->getLearnedTpOverrideMap($params['timeframe']) : [];

        Yii::info("Double Bottom Scan: timeframe={$params['timeframe']}, lookback={$params['lookback']}, tolerance={$params['tolerance']}, useLearned=" . ($useLearned ? '1' : '0'), 'app\services\doublebottom');
        [$results, $fromCache] = $this->cachedScan($params, $useLearned, $configOverrides, $tpOverrides);
        $results = $this->sortResults($results, $params['sort']);
        Yii::info('Double Bottom Scan: found ' . count($results) . ' patterns', 'app\services\doublebottom');
        return $this->render('index', array_merge($params, [
            'results' => $results,
            'fromCache' => $fromCache,
            'timeframes' => DoubleBottomService::getTimeframes(),
            'filterParams' => $this->filterParams($params, $useLearned),
            'stats' => $this->scanStats(),
            'lookbackDays' => $params['lookback'],
            'useLearned' => $useLearned,
            'learnedMap' => $learnedMap,
        ]));
    }

    public function actionDetail(string $symbol): string
    {
        $req = Yii::$app->request;
        $params = $this->resolveParams();
        $stock = \app\models\Stock::find()->where(['symbol' => $symbol])->one();
        if ($stock === null) {
            throw new \yii\web\NotFoundHttpException("Stock {$symbol} not found.");
        }

        $timeframes = DoubleBottomService::getTimeframes();
        $learner = new \app\services\DoubleBottomLearningService();
        $runLearn = (bool) $req->get('learn', false);
        $learnMode = (string) $req->get('learnMode', \app\services\DoubleBottomLearningService::MODE_QUICK);
        $btLookback = (int) $req->get('btLookback', 300);
        $btFee = (float) $req->get('btFee', 0.30);
        $btSlippage = (float) $req->get('btSlippage', 0.10);
        $btMinRr = (float) $req->get('btMinRr', 1.20);
        $btMaxZone = (float) $req->get('btMaxZone', 3.5);

        $learningResult = null;
        if ($runLearn) {
            $learningResult = $learner->optimizeForStock($stock, $params['timeframe'], [
                'mode'             => $learnMode,
                'lookbackCandles'  => $btLookback,
                'feePct'           => $btFee,
                'slippagePct'      => $btSlippage,
                'minSeparation'    => $params['minSeparation'],
                'maxSeparation'    => $params['maxSeparation'],
                'necklineMinDepth' => $params['necklineMinDepth'],
                'minRr'            => $btMinRr,
                'maxBreakoutZone'  => $btMaxZone,
                'source'           => \app\models\DbBacktestTrial::SOURCE_LEARNING,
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
                        \app\services\DoubleBottomBacktestService::getTpLabel((string) $bp->tp_model),
                        $bp->combined_net_return,
                        $bp->certainty_score
                    )
                );
            } elseif (!empty($learningResult['message'])) {
                Yii::$app->session->setFlash('warning', $learningResult['message']);
            }
        }

        $bestLearned = $learner->getBestSetup((int) $stock->id, $params['timeframe']);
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
            $btMode = (string) $req->get('btMode', \app\services\DoubleBottomBacktestService::MODE_BREAKOUT);
            $btTpModel = (string) $req->get('btTpModel', \app\services\DoubleBottomBacktestService::TP_MODEL_MEASURED);
            $btTrendFilter = (bool) $req->get('btTrendFilter', 1);
            $btVolumeFilter = (bool) $req->get('btVolumeFilter', 1);
            $btTrailingSl = (bool) $req->get('btTrailingSl', 1);
        }

        // --- Backtesting Engine Execution (jalankan terlebih dulu untuk kalibrasi TP MFE live) ---
        $runBacktest = (bool) $req->get('backtest', false) || ($runLearn && !empty($learningResult['success']));
        $backtestResult = null;
        $recordedProfile = null;

        if ($runBacktest) {
            $btService = new \app\services\DoubleBottomBacktestService();
            $backtestResult = $btService->runStockBacktest($stock, [
                'timeframe'        => $params['timeframe'],
                'lookbackCandles'  => $btLookback,
                'tolerancePercent' => $btTolerance,
                'minSeparation'    => $params['minSeparation'],
                'maxSeparation'    => $params['maxSeparation'],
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
                    \app\models\DbBacktestTrial::SOURCE_MANUAL,
                    true
                );
                $bestLearned = $learner->getBestSetup((int) $stock->id, $params['timeframe']);
            } elseif ($runLearn && $bestLearned !== null) {
                $recordedProfile = $bestLearned;
            }
        }

        // Kalibrasi TP live Trading Plan dari memori Learning / hasil backtesting aktual
        $liveTpMeta = [];
        if ($bestLearned !== null && ($autoAppliedLearned || $bestLearned->tp_model === $btTpModel)) {
            $liveTpMeta = \app\services\BacktestMetricsHelper::extractTpMeta($bestLearned);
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

        $service = new DoubleBottomService();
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
                $liveTpModel,
                $liveTpMeta
            );
            [$candles] = $service->getAnalysisCandles($stock->id, $params['timeframe'], $params['lookback']);
        } catch (\InvalidArgumentException $e) {
            Yii::$app->session->setFlash('warning', $e->getMessage());
        }

        $leaderboard = $learner->getLeaderboard((int) $stock->id, $params['timeframe'], 15);
        $byTolerance = $learner->getBestByTolerance((int) $stock->id, $params['timeframe']);
        $byTpModel = $learner->getBestByTpModel((int) $stock->id, $params['timeframe']);
        $crossTfSummary = $learner->getCrossTimeframeSummary((int) $stock->id);

        return $this->render('detail', array_merge($params, [
            'stock'              => $stock,
            'pattern'            => $pattern,
            'candles'            => $candles,
            'timeframes'         => $timeframes,
            'filterParams'       => $this->filterParams($params),
            'lookbackDays'       => $params['lookback'],
            'runBacktest'        => $runBacktest,
            'backtestResult'     => $backtestResult,
            'btLookback'         => $btLookback,
            'btTolerance'        => $btTolerance,
            'btFee'              => $btFee,
            'btSlippage'         => $btSlippage,
            'btMode'             => $btMode,
            'btTpModel'          => $btTpModel,
            'btTrendFilter'      => $btTrendFilter,
            'btVolumeFilter'     => $btVolumeFilter,
            'btTrailingSl'       => $btTrailingSl,
            'btMinRr'            => $btMinRr,
            'btMaxZone'          => $btMaxZone,
            'runLearn'           => $runLearn,
            'learnMode'          => $learnMode,
            'learningResult'     => $learningResult,
            'bestLearned'        => $bestLearned,
            'autoAppliedLearned' => $autoAppliedLearned,
            'recordedProfile'    => $recordedProfile,
            'leaderboard'        => $leaderboard,
            'byTolerance'        => $byTolerance,
            'byTpModel'          => $byTpModel,
            'crossTfSummary'     => $crossTfSummary,
        ]));
    }

    private function resolveParams(): array
    {
        $req = Yii::$app->request;
        $flashed = false;
        $flash = function (string $msg) use (&$flashed): void {
            if (!$flashed) { Yii::$app->session->setFlash('warning', $msg); $flashed = true; }
        };
        $timeframe = (int) $req->get('timeframe', DoubleBottomService::DEFAULT_TIMEFRAME);
        if (!isset(DoubleBottomService::getTimeframes()[$timeframe])) {
            $flash("Timeframe tidak valid - memakai default '" . DoubleBottomService::getTimeframeLabel(DoubleBottomService::DEFAULT_TIMEFRAME) . "'.");
            $timeframe = DoubleBottomService::DEFAULT_TIMEFRAME;
        }
        $lookback = (int) $req->get('lookback', DoubleBottomService::DEFAULT_LOOKBACK);
        if ($lookback < 5 || $lookback > 500) {
            $flash('Lookback di luar 5-500 candle - memakai default ' . DoubleBottomService::DEFAULT_LOOKBACK . '.');
            $lookback = DoubleBottomService::DEFAULT_LOOKBACK;
        }
        $tolerancePercent = (float) $req->get('tolerance', DoubleBottomService::DEFAULT_TOLERANCE * 100);
        if (!is_finite($tolerancePercent) || $tolerancePercent < 0.1 || $tolerancePercent > 20) {
            $flash('Tolerance di luar 0.1-20% - memakai default ' . (DoubleBottomService::DEFAULT_TOLERANCE * 100) . '%.');
            $tolerancePercent = DoubleBottomService::DEFAULT_TOLERANCE * 100;
        }
        $tolerance = $tolerancePercent / 100;
        $minSeparation = (int) $req->get('minSeparation', DoubleBottomService::DEFAULT_MIN_SEPARATION);
        if ($minSeparation < 2) {
            $flash('Separasi minimum minimal 2 candle - memakai default ' . DoubleBottomService::DEFAULT_MIN_SEPARATION . '.');
            $minSeparation = DoubleBottomService::DEFAULT_MIN_SEPARATION;
        }
        $maxSepRaw = $req->get('maxSeparation', '');
        $maxSeparation = ($maxSepRaw === '' || $maxSepRaw === null) ? (int) floor($lookback / 2) : (int) $maxSepRaw;
        if ($maxSeparation < $minSeparation) {
            $flash('Separasi maksimum < minimum - memakai otomatis (lookback/2).');
            $maxSeparation = (int) floor($lookback / 2);
        }
        $neckRaw = $req->get('necklineMinDepth', '');
        $necklineMinDepth = ($neckRaw === '' || $neckRaw === null) ? DoubleBottomService::NECKLINE_MIN_DEPTH : ((float) $neckRaw / 100);
        if (!is_finite($necklineMinDepth) || $necklineMinDepth < 0 || $necklineMinDepth > 0.5) {
            $flash('Neckline min depth di luar 0-50% - memakai default 1.5%.');
            $necklineMinDepth = DoubleBottomService::NECKLINE_MIN_DEPTH;
        }
        $minConfidence = (int) $req->get('minConfidence', 0);
        if ($minConfidence < 0 || $minConfidence > 100) {
            $flash('Confidence minimum di luar 0-100 - memakai 0.');
            $minConfidence = 0;
        }
        $breakoutOnly = (bool) $req->get('breakoutOnly', false);
        
        $statusFilter = (string) $req->get('statusFilter', 'all');
        if (!in_array($statusFilter, ['all', 'buy_zone', 'retest', 'breakout', 'early_setup', 'approaching'], true)) {
            $statusFilter = 'all';
        }
        $minRr = (float) $req->get('minRr', 0);
        if ($minRr < 0 || $minRr > 10) { $minRr = 0.0; }
        $volOnly = (bool) $req->get('volOnly', false);

        $sort = (string) $req->get('sort', 'confidence');
        if (!in_array($sort, self::SORTS, true)) { $sort = 'confidence'; }
        return compact('timeframe', 'lookback', 'tolerance', 'tolerancePercent', 'minSeparation', 'maxSeparation', 'necklineMinDepth', 'breakoutOnly', 'minConfidence', 'statusFilter', 'minRr', 'volOnly', 'sort');
    }

    private function filterParams(array $p, bool $useLearned = false): array
    {
        return [
            'timeframe' => $p['timeframe'], 'lookback' => $p['lookback'],
            'tolerance' => round($p['tolerancePercent'], 1),
            'minSeparation' => $p['minSeparation'], 'maxSeparation' => $p['maxSeparation'],
            'necklineMinDepth' => round($p['necklineMinDepth'] * 100, 1),
            'breakoutOnly' => $p['breakoutOnly'] ? 1 : 0,
            'minConfidence' => $p['minConfidence'],
            'statusFilter' => $p['statusFilter'],
            'minRr' => $p['minRr'],
            'volOnly' => $p['volOnly'] ? 1 : 0,
            'sort' => $p['sort'],
            'useLearned' => $useLearned ? 1 : 0,
        ];
    }

    private function cachedScan(array $p, bool $useLearned = false, array $configOverrides = [], array $tpOverrides = []): array
    {
        $learnedHash = $useLearned ? md5(json_encode([$configOverrides, $tpOverrides])) : '0';
        $args = [$p['timeframe'], $p['lookback'], $p['tolerance'], $p['minSeparation'], $p['maxSeparation'], $p['breakoutOnly'], $p['minConfidence'], $p['necklineMinDepth'], $p['statusFilter'], $p['minRr'], $p['volOnly'], $learnedHash];
        $key = \app\services\ScannerCacheService::buildCacheKey('double_bottom', $args, (int) $p['timeframe']);
        $cached = Yii::$app->cache->get($key);
        if (is_array($cached)) { return [$cached, true]; }
        $service = new DoubleBottomService();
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
                $configOverrides,
                $tpOverrides
            );
        } catch (\InvalidArgumentException $e) {
            Yii::$app->session->setFlash('warning', $e->getMessage());
            $results = [];
        }
        Yii::$app->cache->set($key, $results, \app\services\ScannerCacheService::DEFAULT_TTL);
        return [$results, false];
    }

    private function sortResults(array $results, string $sort): array
    {
        switch ($sort) {
            case 'trade_score':
                usort($results, fn ($a, $b) => ($b['trade_score'] ?? 0) <=> ($a['trade_score'] ?? 0));
                break;
            case 'pattern_score':
                usort($results, fn ($a, $b) => ($b['pattern_score'] ?? 0) <=> ($a['pattern_score'] ?? 0));
                break;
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
        $key = 'double-bottom:stats';
        $cached = Yii::$app->cache->get($key);
        if (is_array($cached)) { return $cached; }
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
