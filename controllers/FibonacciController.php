<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\FibBacktestTrial;
use app\models\FibLearningProfile;
use app\models\Stock;
use app\services\BacktestMetricsHelper;
use app\services\FibBacktestService;
use app\services\FibLearningService;
use app\services\FibonacciService;
use app\services\ScannerCacheService;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Controller untuk Scanner, Walk-Forward Backtesting, & Adaptive Learning Fibonacci Retracement & Extension.
 */
final class FibonacciController extends Controller
{
    private FibonacciService $service;

    public function __construct($id, $module, ?FibonacciService $service = null, $config = [])
    {
        $this->service = $service ?? new FibonacciService();
        parent::__construct($id, $module, $config);
    }

    /**
     * Halaman Utama: Scanner Fibonacci Retracement & Extension.
     */
    public function actionIndex(): string
    {
        $params    = $this->resolveParams();
        $timeframe = (int) $params['timeframe'];

        $learner          = new FibLearningService(null, $this->service);
        $learnedMap       = $learner->getLearnedProfileMap($timeframe);
        $learnedOverrides = !empty($params['useLearned']) ? $learner->getLearnedOverrideMap($timeframe) : [];

        $cacheArgs = array_merge($params, [
            'learnedHash' => !empty($params['useLearned']) ? md5((string) json_encode($learnedOverrides)) : '0',
        ]);
        $cache    = Yii::$app->cache;
        $cacheKey = ScannerCacheService::buildCacheKey('fib_scan', $cacheArgs, $timeframe);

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
                'total'              => count($results),
                'goldenPocketCount'  => 0,
                'shakeoutCount'      => 0,
                'quickReboundCount'  => 0,
                'buyCount'           => 0,
                'targetReachedCount' => 0,
                'breakdownCount'     => 0,
            ];

            foreach ($results as $r) {
                $sym         = $r['symbol'];
                $symbols[]   = $sym;
                $exch        = !empty($r['exchange']) ? $r['exchange'] . ':' : '';
                $tvSymbols[] = $exch . $sym;

                if ($r['signal'] === FibonacciService::SIGNAL_GOLDEN_POCKET) {
                    $stats['goldenPocketCount']++;
                }
                if (!empty($r['is_shakeout_low']) || ($r['signal'] ?? '') === FibonacciService::SIGNAL_SHAKEOUT_LOW) {
                    $stats['shakeoutCount']++;
                }
                if (!empty($r['is_quick_rebound'])) {
                    $stats['quickReboundCount']++;
                }
                if ($r['action'] === 'BUY') {
                    $stats['buyCount']++;
                }
                if ($r['signal'] === FibonacciService::SIGNAL_TARGET_REACHED) {
                    $stats['targetReachedCount']++;
                }
                if ($r['signal'] === FibonacciService::SIGNAL_FIB_BREAKDOWN) {
                    $stats['breakdownCount']++;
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

        return $this->render('index', [
            'results'    => $results,
            'params'     => $params,
            'stats'      => $stats,
            'fromCache'  => $fromCache,
            'useLearned' => (bool) $params['useLearned'],
            'learnedMap' => $learnedMap,
            'symbols'    => $symbols,
            'tvSymbols'  => $tvSymbols,
            'timeframes' => FibonacciService::getTimeframes(),
            'presets'    => FibonacciService::getStrategyPresets(),
        ]);
    }

    /**
     * Halaman Detail: Rencana Trading Terkalibrasi, Walk-Forward Backtest & Adaptive Learning Fibonacci.
     */
    public function actionDetail(string $symbol): string
    {
        $stock = Stock::find()->where(['symbol' => strtoupper(trim($symbol)), 'active' => true])->one();
        if ($stock === null) {
            throw new NotFoundHttpException("Saham dengan simbol {$symbol} tidak ditemukan.");
        }

        $req        = Yii::$app->request;
        $timeframes = FibonacciService::getTimeframes();
        $timeframe  = (int) $req->get('timeframe', FibonacciService::TIMEFRAME_1D);
        if (!isset($timeframes[$timeframe])) {
            $timeframe = FibonacciService::TIMEFRAME_1D;
        }

        $learner    = new FibLearningService(null, $this->service);
        $runLearn   = (bool) $req->get('learn', false) || (bool) $req->get('optimize', false);
        $learnMode  = (string) $req->get('learnMode', FibLearningService::MODE_QUICK);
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
                'source'          => FibBacktestTrial::SOURCE_LEARNING,
            ]);
            if (!empty($learningResult['success']) && !empty($learningResult['best_profile'])) {
                $bp = $learningResult['best_profile'];
                Yii::$app->session->setFlash(
                    'success',
                    sprintf(
                        'Fibonacci Learning selesai (%d pengujian dalam %.0f ms)! Setup terbaik %s (%s): %s, TP %s, Trend MA50 %s, Bullish Confirm %s — Net %+.2f%% (Kepastian %.1f%%).',
                        $learningResult['tested_count'],
                        $learningResult['elapsed_ms'],
                        $stock->symbol,
                        $timeframes[$timeframe] ?? "{$timeframe}H",
                        $bp->getSetupLabel(),
                        ucfirst((string) $bp->tp_model),
                        $bp->trend_filter ? 'ON' : 'OFF',
                        $bp->confirm_filter ? 'ON' : 'OFF',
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
        $explicitSetup      = $req->get('swingLookback') !== null || $req->get('entryZone') !== null || $req->get('btTpModel') !== null;
        $autoAppliedLearned = false;

        if ($bestLearned !== null && !$useDefault && ($runLearn || !$explicitSetup)) {
            $swingLookback      = (int) $bestLearned->swing_lookback;
            $entryZone          = (string) $bestLearned->entry_zone;
            $btTpModel          = (string) $bestLearned->tp_model;
            $btTrendFilter      = (bool) $bestLearned->trend_filter;
            $btConfirmFilter    = (bool) $bestLearned->confirm_filter;
            $autoAppliedLearned = true;
        } else {
            $swingLookback   = max(20, min(180, (int) $req->get('swingLookback', FibonacciService::DEFAULT_LOOKBACK)));
            $entryZone       = (string) $req->get('entryZone', FibLearningProfile::ZONE_GOLDEN);
            if (!array_key_exists($entryZone, FibLearningProfile::getEntryZoneLabels())) {
                $entryZone = FibLearningProfile::ZONE_GOLDEN;
            }
            $btTpModel       = (string) $req->get('btTpModel', 'balanced');
            $btTrendFilter   = (bool) $req->get('btTrendFilter', 1);
            $btConfirmFilter = (bool) $req->get('btConfirmFilter', 1);
        }

        $params = [
            'timeframe'     => $timeframe,
            'swingLookback' => $swingLookback,
            'entryZone'     => $entryZone,
            'lookback'      => (int) $req->get('lookback', 100),
        ];

        $runBacktest     = (bool) $req->get('backtest', false) || ($runLearn && !empty($learningResult['success']));
        $backtestResult  = null;
        $recordedProfile = null;

        if ($runBacktest) {
            $backtestService = new FibBacktestService($this->service);
            $backtestResult  = $backtestService->runStockBacktest($stock, [
                'timeframe'       => $timeframe,
                'swingLookback'   => $swingLookback,
                'entryZone'       => $entryZone,
                'lookbackCandles' => $btLookback,
                'feePct'          => $btFeePct,
                'slippagePct'     => $btSlippage,
                'trendFilter'     => $btTrendFilter,
                'confirmFilter'   => $btConfirmFilter,
                'tpModel'         => $btTpModel,
            ]);

            if (!$runLearn && !empty($backtestResult['success'])) {
                $recordedProfile = $learner->recordBacktestResult(
                    $stock,
                    $backtestResult,
                    FibBacktestTrial::SOURCE_MANUAL,
                    true
                );
                $bestLearned = $learner->getBestSetup((int) $stock->id, $timeframe);
            } elseif ($runLearn && $bestLearned !== null) {
                $recordedProfile = $bestLearned;
            }
        }

        // Kalibrasi Live TP1/TP2/TP3 dari profil terbaik & distribusi MFE empiris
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
            'timeframe'     => $timeframe,
            'swingLookback' => $swingLookback,
            'entryZone'     => $entryZone,
            'chartLookback' => $params['lookback'],
            'usedLearned'   => $autoAppliedLearned,
        ];
        if ($autoAppliedLearned || $runBacktest || ($bestLearned !== null && $bestLearned->tp_model === $btTpModel)) {
            $analyzeOpts['tpModel']       = $btTpModel;
            $analyzeOpts['learnedTpMeta'] = $liveTpMeta;
        }

        $analysis = $this->service->analyzeStock((int) $stock->id, $analyzeOpts);
        if ($analysis === null) {
            Yii::$app->session->setFlash('warning', "Data harga historis untuk {$symbol} belum mencukupi untuk kalkulasi level Fibonacci.");
            return $this->redirect(['index']);
        }

        $leaderboard    = $learner->getLeaderboard((int) $stock->id, $timeframe, 15);
        $bySetup        = $learner->getBestBySetupConfig((int) $stock->id, $timeframe);
        $crossTfSummary = $learner->getCrossTimeframeSummary((int) $stock->id);

        return $this->render('detail', [
            'stock'              => $stock,
            'analysis'           => $analysis,
            'params'             => $params,
            'timeframes'         => $timeframes,
            'runBacktest'        => $runBacktest,
            'backtestResult'     => $backtestResult,
            'learningResult'     => $learningResult,
            'btLookback'         => $btLookback,
            'btTpModel'          => $btTpModel,
            'btTrendFilter'      => $btTrendFilter,
            'btConfirmFilter'    => $btConfirmFilter,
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
     * Ekspor hasil scanner ke file CSV (termasuk konfigurasi Swing & Kalibrasi TP).
     */
    public function actionExport(): Response
    {
        $params           = $this->resolveParams();
        $timeframe        = (int) $params['timeframe'];
        $learner          = new FibLearningService(null, $this->service);
        $learnedOverrides = !empty($params['useLearned']) ? $learner->getLearnedOverrideMap($timeframe) : [];

        $results = $this->service->scanAll(array_merge($params, [
            'learnedOverrides' => $learnedOverrides,
        ]));
        $results = $this->sortResults($results, $params['sort']);

        $filename = 'fibonacci_trade_signals_' . date('Ymd_His') . '.csv';
        $handle   = fopen('php://temp', 'r+');

        fputcsv($handle, [
            'Simbol',
            'Nama Perusahaan',
            'Bursa',
            'Sektor',
            'Setup Window',
            'Confidence Score',
            'Harga Saat Ini',
            'Sinyal Fibonacci',
            'Aksi Rekomendasi',
            'Setup Strategi',
            'Rekomendasi Timing',
            'Swing High (0.0%)',
            'Swing Low (100.0%)',
            'Retracement (%)',
            'Area Beli (Entry Range)',
            'Titik Stop Loss',
            'Risiko Cut Loss (%)',
            'Target Profit 1 (TP1)',
            'Potensi Gain TP1 (%)',
            'Target Profit 2 (TP2)',
            'Potensi Gain TP2 (%)',
            'Target Profit 3 (TP3)',
            'Potensi Gain TP3 (%)',
            'Kalibrasi TP',
            'Risk/Reward Ratio',
            'RVOL',
            'Tanggal Analisis',
        ]);

        foreach ($results as $r) {
            fputcsv($handle, [
                $r['symbol'],
                $r['name'] ?? '',
                $r['exchange'] ?? '',
                $r['sector'] ?? '',
                sprintf('W=%d (%s)%s', (int) ($r['swing_lookback'] ?? 60), $r['entry_zone'] ?? 'golden', !empty($r['used_learned']) ? ' [Learned]' : ''),
                ($r['confidence_score'] ?? 0) . '%',
                $r['current_price'],
                $r['signal'],
                $r['action'],
                $r['strategy_name'],
                $r['timing_recommendation'],
                $r['swing_high'],
                $r['swing_low'],
                $r['retrace_pct'] . '%',
                $r['entry_range'],
                $r['stop_loss'],
                $r['stop_loss_pct'] . '%',
                $r['target_1'],
                '+' . $r['target_1_pct'] . '%',
                $r['target_2'],
                '+' . $r['target_2_pct'] . '%',
                $r['target_3'],
                '+' . $r['target_3_pct'] . '%',
                $r['tp_source'] ?? 'Fibonacci Extension',
                $r['rr_ratio'] . 'x',
                $r['rvol'] . 'x',
                $r['date'] ?? '',
            ]);
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return Yii::$app->response->sendContentAsFile($content, $filename, [
            'mimeType' => 'text/csv',
            'inline'   => false,
        ]);
    }

    private function resolveParams(): array
    {
        $req       = Yii::$app->request;
        $timeframe = (int) $req->get('timeframe', FibonacciService::TIMEFRAME_1D);
        if (!isset(FibonacciService::getTimeframes()[$timeframe])) {
            $timeframe = FibonacciService::TIMEFRAME_1D;
        }

        return [
            'strategy'      => (string) $req->get('strategy', 'all'),
            'minRr'         => (float) $req->get('minRr', 0.0),
            'minConf'       => (int) $req->get('minConf', 0),
            'exchange'      => (string) $req->get('exchange', ''),
            'sector'        => (string) $req->get('sector', ''),
            'symbol'        => strtoupper(trim((string) $req->get('symbol', ''))),
            'timeframe'     => $timeframe,
            'swingLookback' => max(20, min(180, (int) $req->get('swingLookback', FibonacciService::DEFAULT_LOOKBACK))),
            'sort'          => (string) $req->get('sort', 'rr'),
            'useLearned'    => (bool) $req->get('useLearned', false),
        ];
    }

    /**
     * Urutkan hasil scanner Fibonacci.
     */
    private function sortResults(array $results, string $sort): array
    {
        usort($results, function ($a, $b) use ($sort) {
            return match ($sort) {
                'confidence'  => ($b['confidence_score'] ?? 0) <=> ($a['confidence_score'] ?? 0),
                'quick_score' => ($b['quick_rebound_score'] ?? 0) <=> ($a['quick_rebound_score'] ?? 0),
                'gain'        => ($b['target_1_pct'] <=> $a['target_1_pct']),
                'retrace'     => ($b['retrace_pct'] <=> $a['retrace_pct']),
                'rvol'        => ($b['rvol'] <=> $a['rvol']),
                'symbol'      => strcmp($a['symbol'], $b['symbol']),
                'price'       => ($b['current_price'] <=> $a['current_price']),
                default       => ($b['rr_ratio'] <=> $a['rr_ratio']),
            };
        });
        return $results;
    }
}
