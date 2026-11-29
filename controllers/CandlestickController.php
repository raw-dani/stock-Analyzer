<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\CandleBacktestTrial;
use app\models\CandleLearningProfile;
use app\models\Stock;
use app\services\BacktestMetricsHelper;
use app\services\CandlestickBacktestService;
use app\services\CandlestickLearningService;
use app\services\CandlestickService;
use app\services\ScannerCacheService;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Controller untuk Scanner, Walk-Forward Backtesting, & Adaptive Learning Pola Candlestick + Volume.
 */
final class CandlestickController extends Controller
{
    private CandlestickService $service;

    public function __construct($id, $module, ?CandlestickService $service = null, $config = [])
    {
        $this->service = $service ?? new CandlestickService();
        parent::__construct($id, $module, $config);
    }

    /**
     * Halaman Utama: Scanner Pola Candlestick & Konfirmasi Volume.
     */
    public function actionIndex(): string
    {
        $params    = $this->resolveParams();
        $timeframe = (int) $params['timeframe'];

        $learner          = new CandlestickLearningService(null, $this->service);
        $learnedMap       = $learner->getLearnedProfileMap($timeframe);
        $learnedOverrides = !empty($params['useLearned']) ? $learner->getLearnedOverrideMap($timeframe) : [];

        $cacheArgs = array_merge($params, [
            'learnedHash' => !empty($params['useLearned']) ? md5((string) json_encode($learnedOverrides)) : '0',
        ]);
        $cache    = Yii::$app->cache;
        $cacheKey = ScannerCacheService::buildCacheKey('candle_scan', $cacheArgs, $timeframe);

        $cachedData = $cache !== null ? $cache->get($cacheKey) : false;
        $fromCache  = false;
        if ($cachedData !== false && is_array($cachedData)) {
            $results   = $cachedData['results'];
            $symbols   = $cachedData['symbols'];
            $tvSymbols = $cachedData['tvSymbols'];
            $stats     = $cachedData['stats'];
            $fromCache = true;
        } else {
            $rawResults = $this->service->scanAll(array_merge($params, [
                'learnedOverrides' => $learnedOverrides,
            ]));
            $results = $this->sortResults($rawResults, $params['sort']);

            $symbols   = [];
            $tvSymbols = [];
            $stats     = [
                'total'             => count($results),
                'buyCount'          => 0,
                'surgeCount'        => 0,
                'supportiveCount'   => 0,
                'hammerCount'       => 0,
                'shakeoutCount'     => 0,
                'engulfingCount'    => 0,
                'marubozuCount'     => 0,
                'dojiCount'         => 0,
                'sellCount'         => 0,
                'quickReboundCount' => 0,
            ];

            foreach ($results as $r) {
                $sym         = $r['symbol'];
                $symbols[]   = $sym;
                $exch        = !empty($r['exchange']) ? $r['exchange'] . ':' : '';
                $tvSymbols[] = $exch . $sym;

                if (in_array($r['action'], [CandlestickService::ACTION_BUY, CandlestickService::ACTION_STRONG_BUY], true)) {
                    $stats['buyCount']++;
                }
                if ($r['volume_status'] === CandlestickService::VOL_SURGE) {
                    $stats['surgeCount']++;
                }
                if (!empty($r['volume_supports_bullish'])) {
                    $stats['supportiveCount']++;
                }
                if (!empty($r['is_quick_rebound'])) {
                    $stats['quickReboundCount']++;
                }
                if ($r['pattern_code'] === CandlestickService::PATTERN_SHAKEOUT_LOW) {
                    $stats['shakeoutCount']++;
                }
                if (in_array($r['pattern_code'], [CandlestickService::PATTERN_HAMMER, CandlestickService::PATTERN_INVERTED_HAMMER], true)) {
                    $stats['hammerCount']++;
                }
                if (in_array($r['pattern_code'], [CandlestickService::PATTERN_BULLISH_ENGULFING, CandlestickService::PATTERN_BEARISH_ENGULFING], true)) {
                    $stats['engulfingCount']++;
                }
                if (in_array($r['pattern_code'], [CandlestickService::PATTERN_BULLISH_MARUBOZU, CandlestickService::PATTERN_BEARISH_MARUBOZU], true)) {
                    $stats['marubozuCount']++;
                }
                if ($r['pattern_code'] === CandlestickService::PATTERN_DOJI) {
                    $stats['dojiCount']++;
                }
                if (in_array($r['action'], [CandlestickService::ACTION_SELL, CandlestickService::ACTION_STRONG_SELL], true)) {
                    $stats['sellCount']++;
                }
            }

            $symbols   = array_values(array_unique($symbols));
            $tvSymbols = array_values(array_unique($tvSymbols));

            if ($cache !== null) {
                $cache->set($cacheKey, [
                    'results'   => $results,
                    'symbols'   => $symbols,
                    'tvSymbols' => $tvSymbols,
                    'stats'     => $stats,
                ], ScannerCacheService::DEFAULT_TTL);
            }
        }

        $sectors = Stock::find()
            ->select('sector')
            ->distinct()
            ->where(['and', ['active' => true], ['not', ['sector' => null]], ['!=', 'sector', '']])
            ->orderBy('sector')
            ->column();

        return $this->render('index', [
            'results'    => $results,
            'params'     => $params,
            'stats'      => $stats,
            'fromCache'  => $fromCache,
            'useLearned' => (bool) $params['useLearned'],
            'learnedMap' => $learnedMap,
            'symbols'    => array_values(array_unique($symbols)),
            'tvSymbols'  => array_values(array_unique($tvSymbols)),
            'timeframes' => CandlestickService::getTimeframes(),
            'patterns'   => CandlestickService::getPatterns(),
            'sectors'    => $sectors,
        ]);
    }

    /**
     * Halaman Detail: Rencana Trading Terkalibrasi, Backtesting Walk-Forward & Adaptive Learning Candlestick.
     */
    public function actionDetail(string $symbol): Response|string
    {
        $stock = Stock::find()->where(['symbol' => strtoupper(trim($symbol)), 'active' => true])->one();
        if ($stock === null) {
            throw new NotFoundHttpException("Saham dengan simbol {$symbol} tidak ditemukan.");
        }

        $req        = Yii::$app->request;
        $params     = $this->resolveParams();
        $timeframe  = (int) $params['timeframe'];
        $timeframes = CandlestickService::getTimeframes();

        $learner    = new CandlestickLearningService(null, $this->service);
        $runLearn   = (bool) $req->get('learn', false) || (bool) $req->get('optimize', false);
        $learnMode  = (string) $req->get('learnMode', CandlestickLearningService::MODE_QUICK);
        $btLookback = (int) $req->get('btLookback', 300);
        $btFeePct   = (float) $req->get('btFee', 0.30);
        $btSlippage = (float) $req->get('btSlippage', 0.10);

        $learningResult = null;
        if ($runLearn) {
            $learningResult = $learner->optimizeForStock($stock, $timeframe, [
                'mode'            => $learnMode,
                'lookbackCandles' => $btLookback,
                'feePct'          => $btFeePct,
                'slippagePct'     => $btSlippage,
                'source'          => CandleBacktestTrial::SOURCE_LEARNING,
            ]);
            if (!empty($learningResult['success']) && !empty($learningResult['best_profile'])) {
                $bp = $learningResult['best_profile'];
                Yii::$app->session->setFlash(
                    'success',
                    sprintf(
                        'Candlestick Learning selesai (%d pengujian dalam %.0f ms)! Setup terbaik %s (%s): %s, TP %s, Trend MA50 %s, Vol Confirm %s — Net %+.2f%% (Kepastian %.1f%%).',
                        $learningResult['tested_count'],
                        $learningResult['elapsed_ms'],
                        $stock->symbol,
                        $timeframes[$timeframe] ?? "{$timeframe}H",
                        $bp->getSetupLabel(),
                        ucfirst((string) $bp->tp_model),
                        $bp->trend_filter ? 'ON' : 'OFF',
                        $bp->vol_confirm ? 'ON' : 'OFF',
                        $bp->combined_net_return,
                        $bp->certainty_score
                    )
                );
            } elseif (!empty($learningResult['message'])) {
                Yii::$app->session->setFlash('warning', $learningResult['message']);
            }
        }

        $bestLearned        = $learner->getBestSetup((int) $stock->id, $timeframe);
        $useDefault         = (bool) $req->get('useDefault', false);
        $explicitSetup      = $req->get('patternGroup') !== null || $req->get('btMinScore') !== null || $req->get('btTpModel') !== null;
        $autoAppliedLearned = false;

        if ($bestLearned !== null && !$useDefault && ($runLearn || !$explicitSetup)) {
            $patternGroup       = (string) $bestLearned->pattern_group;
            $btMinScore         = (int) $bestLearned->min_score;
            $btTpModel          = (string) $bestLearned->tp_model;
            $btTrendFilter      = (bool) $bestLearned->trend_filter;
            $btVolConfirm       = (bool) $bestLearned->vol_confirm;
            $autoAppliedLearned = true;
        } else {
            $patternGroup = (string) $req->get('patternGroup', CandleLearningProfile::GROUP_ALL_BULL);
            if (!array_key_exists($patternGroup, CandleLearningProfile::getPatternGroupLabels())) {
                $patternGroup = CandleLearningProfile::GROUP_ALL_BULL;
            }
            $btMinScore    = max(40, min(95, (int) $req->get('btMinScore', 65)));
            $btTpModel     = (string) $req->get('btTpModel', 'balanced');
            $btTrendFilter = (bool) $req->get('btTrendFilter', 1);
            $btVolConfirm  = (bool) $req->get('btVolConfirm', 1);
        }

        $runBacktest     = (bool) $req->get('backtest', false) || ($runLearn && !empty($learningResult['success']));
        $backtestResult  = null;
        $recordedProfile = null;

        if ($runBacktest) {
            $backtestService = new CandlestickBacktestService($this->service);
            $backtestResult  = $backtestService->runStockBacktest($stock, [
                'timeframe'       => $timeframe,
                'patternGroup'    => $patternGroup,
                'minScore'        => $btMinScore,
                'lookbackCandles' => $btLookback,
                'feePct'          => $btFeePct,
                'slippagePct'     => $btSlippage,
                'trendFilter'     => $btTrendFilter,
                'volConfirm'      => $btVolConfirm,
                'tpModel'         => $btTpModel,
            ]);

            if (!$runLearn && !empty($backtestResult['success'])) {
                $recordedProfile = $learner->recordBacktestResult(
                    $stock,
                    $backtestResult,
                    CandleBacktestTrial::SOURCE_MANUAL,
                    true
                );
                $bestLearned = $learner->getBestSetup((int) $stock->id, $timeframe);
            } elseif ($runLearn && $bestLearned !== null) {
                $recordedProfile = $bestLearned;
            }
        }

        // Kalibrasi Live TP1/TP2/TP3 dari memori Adaptive Learning & distribusi MFE empiris
        $liveTpMeta = [];
        if ($bestLearned !== null && ($autoAppliedLearned || $bestLearned->tp_model === $btTpModel)) {
            $liveTpMeta = BacktestMetricsHelper::extractTpMeta($bestLearned);
        }
        if (
            (empty($liveTpMeta['mfe_p35']) || empty($liveTpMeta['mfe_p60']))
            && !empty($backtestResult['success'])
            && !empty($backtestResult['combined'])
        ) {
            $liveTpMeta = $backtestResult['combined'];
        }

        $analyzeOpts = [
            'timeframe'       => $timeframe,
            'lookback'        => (int) $req->get('lookback', 60),
            'allow_neutral'   => true,
            'patternGroup'    => $patternGroup,
            'learnedMinScore' => $autoAppliedLearned ? $btMinScore : null,
            'usedLearned'     => $autoAppliedLearned,
        ];
        if ($autoAppliedLearned || $runBacktest || ($bestLearned !== null && $bestLearned->tp_model === $btTpModel)) {
            $analyzeOpts['tpModel']       = $btTpModel;
            $analyzeOpts['learnedTpMeta'] = $liveTpMeta;
        }

        $analysis = $this->service->analyzeStock((int) $stock->id, $analyzeOpts);

        if ($analysis === null) {
            Yii::$app->session->setFlash('warning', "Data harga historis untuk {$symbol} belum mencukupi untuk analisa candlestick.");
            return $this->redirect(['index', 'timeframe' => $timeframe]);
        }

        $leaderboard    = $learner->getLeaderboard((int) $stock->id, $timeframe, 15);
        $bySetup        = $learner->getBestBySetupConfig((int) $stock->id, $timeframe);
        $crossTfSummary = $learner->getCrossTimeframeSummary((int) $stock->id);

        return $this->render('detail', [
            'stock'              => $stock,
            'analysis'           => $analysis,
            'params'             => $params,
            'timeframes'         => $timeframes,
            'patterns'           => CandlestickService::getPatterns(),
            'runBacktest'        => $runBacktest,
            'backtestResult'     => $backtestResult,
            'learningResult'     => $learningResult,
            'patternGroup'       => $patternGroup,
            'btMinScore'         => $btMinScore,
            'btLookback'         => $btLookback,
            'btTpModel'          => $btTpModel,
            'btTrendFilter'      => $btTrendFilter,
            'btVolConfirm'       => $btVolConfirm,
            'runLearn'           => $runLearn,
            'learnMode'          => $learnMode,
            'bestLearned'        => $bestLearned,
            'autoAppliedLearned' => $autoAppliedLearned,
            'recordedProfile'    => $recordedProfile,
            'leaderboard'        => $leaderboard,
            'bySetup'            => $bySetup,
            'crossTfSummary'     => $crossTfSummary,
        ]);
    }

    /**
     * Ekspor hasil scanner candlestick ke format CSV (termasuk TP3 & Kalibrasi TP).
     */
    public function actionExport(): Response
    {
        $params           = $this->resolveParams();
        $timeframe        = (int) $params['timeframe'];
        $learner          = new CandlestickLearningService(null, $this->service);
        $learnedOverrides = !empty($params['useLearned']) ? $learner->getLearnedOverrideMap($timeframe) : [];

        $results = $this->service->scanAll(array_merge($params, [
            'learnedOverrides' => $learnedOverrides,
        ]));
        $results = $this->sortResults($results, $params['sort']);

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, [
            'Simbol',
            'Nama Perusahaan',
            'Sektor',
            'Exchange',
            'Pola Candlestick',
            'Setup Terpelajari',
            'Sinyal/Aksi',
            'Harga Terakhir',
            'Chg %',
            'RVOL',
            'Status Volume',
            'Mendukung Kenaikan?',
            'Entry Price',
            'Stop Loss',
            'SL %',
            'TP1',
            'TP1 %',
            'TP2',
            'TP2 %',
            'TP3',
            'TP3 %',
            'Kalibrasi TP',
            'R:R Ratio',
            'Skor Keyakinan',
            'Waktu Rekomendasi',
        ]);

        foreach ($results as $r) {
            fputcsv($handle, [
                $r['symbol'],
                (string) ($r['name'] ?? ''),
                (string) ($r['sector'] ?? ''),
                (string) ($r['exchange'] ?? ''),
                (string) ($r['pattern_name'] ?? ''),
                !empty($r['used_learned']) ? sprintf('Learned (%s, S>=%d)', $r['pattern_group'] ?? 'all_bull', (int) ($r['learned_min_score'] ?? 65)) : 'Default',
                (string) ($r['action'] ?? ''),
                round((float) ($r['last_price'] ?? 0), 2),
                round((float) ($r['price_change_pct'] ?? 0), 2),
                round((float) ($r['rvol'] ?? 0), 2),
                (string) ($r['volume_strength_label'] ?? ''),
                !empty($r['volume_supports_bullish']) ? 'YA' : 'TIDAK',
                round((float) ($r['entry_price'] ?? 0), 2),
                round((float) ($r['stop_loss'] ?? 0), 2),
                round((float) ($r['stop_loss_pct'] ?? 0), 2),
                round((float) ($r['target_1'] ?? 0), 2),
                round((float) ($r['target_1_pct'] ?? 0), 2),
                round((float) ($r['target_2'] ?? 0), 2),
                round((float) ($r['target_2_pct'] ?? 0), 2),
                round((float) ($r['target_3'] ?? 0), 2),
                round((float) ($r['target_3_pct'] ?? 0), 2),
                (string) ($r['tp_source'] ?? 'Candlestick ATR/Risk'),
                round((float) ($r['rr_ratio'] ?? 0), 2),
                (int) ($r['confidence_score'] ?? 0),
                (string) ($r['timing_advice'] ?? ''),
            ]);
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        $filename = 'candlestick_scan_' . date('Ymd_His') . '.csv';
        return Yii::$app->response->sendContentAsFile($csv, $filename, ['mimeType' => 'text/csv']);
    }

    /**
     * Parsing dan sanitasi parameter query filter.
     *
     * @return array<string, mixed>
     */
    private function resolveParams(): array
    {
        $request = Yii::$app->request;

        $timeframe = (int) $request->get('timeframe', CandlestickService::TIMEFRAME_1D);
        if (!array_key_exists($timeframe, CandlestickService::getTimeframes())) {
            $timeframe = CandlestickService::TIMEFRAME_1D;
        }

        $preset             = trim((string) $request->get('preset', ''));
        $pattern            = trim((string) $request->get('pattern', 'all'));
        $volumeFilter       = trim((string) $request->get('volume_filter', 'all'));
        $action             = trim((string) $request->get('action', 'all'));
        $confirmationFilter = trim((string) $request->get('confirmation_status', 'all'));
        $minScore           = (int) $request->get('min_score', 0);
        $quickOnly          = (bool) $request->get('quick_only', false);

        if ($preset === 'shakeout_low') {
            $pattern = CandlestickService::PATTERN_SHAKEOUT_LOW;
            $action  = 'buy_only';
        } elseif ($preset === 'buy_hammer') {
            $pattern = CandlestickService::PATTERN_HAMMER;
            $action  = 'buy_only';
        } elseif ($preset === 'buy_engulfing') {
            $pattern = CandlestickService::PATTERN_BULLISH_ENGULFING;
            $action  = 'buy_only';
        } elseif ($preset === 'momentum_marubozu') {
            $pattern = CandlestickService::PATTERN_BULLISH_MARUBOZU;
            $action  = 'buy_only';
        } elseif ($preset === 'volume_surge') {
            $volumeFilter = 'surge_only';
            $action       = 'buy_only';
        } elseif ($preset === 'supportive_vol') {
            $volumeFilter = 'supportive_only';
        } elseif ($preset === 'confirmed_buys') {
            $action             = 'buy_only';
            $confirmationFilter = 'confirmed_only';
        } elseif ($preset === 'excellent_setups') {
            $action   = 'buy_only';
            $minScore = 75;
        } elseif ($preset === 'quick_3pct') {
            $action    = 'buy_only';
            $quickOnly = true;
        } elseif ($preset === 'doji_watch') {
            $pattern = CandlestickService::PATTERN_DOJI;
        } elseif ($preset === 'sell_alerts') {
            $action = 'sell_only';
        }

        return [
            'timeframe'           => $timeframe,
            'preset'              => $preset,
            'pattern'             => $pattern,
            'volume_filter'       => $volumeFilter,
            'action'              => $action,
            'confirmation_status' => $confirmationFilter,
            'min_score'           => $minScore,
            'quick_only'          => $quickOnly,
            'symbol'              => trim((string) $request->get('symbol', '')),
            'sector'              => trim((string) $request->get('sector', '')),
            'exchange'            => trim((string) $request->get('exchange', '')),
            'sort'                => trim((string) $request->get('sort', 'confidence_desc')),
            'useLearned'          => (bool) $request->get('useLearned', false),
        ];
    }

    /**
     * Pengurutan hasil scan secara fleksibel.
     *
     * @param array<int, array<string, mixed>> $results
     * @param string $sort
     * @return array<int, array<string, mixed>>
     */
    private function sortResults(array $results, string $sort): array
    {
        usort($results, function ($a, $b) use ($sort) {
            return match ($sort) {
                'quick_score' => ($b['quick_rebound_score'] ?? 0) <=> ($a['quick_rebound_score'] ?? 0),
                'rvol_desc'   => $b['rvol'] <=> $a['rvol'],
                'change_desc' => $b['price_change_pct'] <=> $a['price_change_pct'],
                'change_asc'  => $a['price_change_pct'] <=> $b['price_change_pct'],
                'rr_desc'     => $b['rr_ratio'] <=> $a['rr_ratio'],
                'symbol_asc'  => strcmp($a['symbol'], $b['symbol']),
                default       => $b['confidence_score'] <=> $a['confidence_score'],
            };
        });

        return $results;
    }
}
