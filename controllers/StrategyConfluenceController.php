<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\DailyPrice;
use app\models\IntradayPrice;
use app\models\ScBacktestTrial;
use app\models\Stock;
use app\services\BacktestMetricsHelper;
use app\services\ConfluenceBacktestService;
use app\services\ConfluenceLearningService;
use app\services\MultiIndicatorStrategyService;
use app\services\ScannerCacheService;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Controller untuk Scanner & Analisis Confluence Multi-Indikator & Multi-Timeframe:
 * - Support & Resistance / Moving Average (SMA & EMA)
 * - RSI (Relative Strength Index) Wilder 14
 * - MACD (12, 26, 9)
 * - Fibonacci Retracement (Golden Pocket 61.8% - 78.6%)
 * - Multi-Timeframe Trend vs Entry Precision (1D / 4H / 2H / 1H)
 * - Terintegrasi dengan Adaptive Learning, Walk-Forward Backtesting, Learning TP, dan Kalibrasi MFE.
 */
final class StrategyConfluenceController extends Controller
{
    private MultiIndicatorStrategyService $service;

    public function __construct($id, $module, ?MultiIndicatorStrategyService $service = null, $config = [])
    {
        $this->service = $service ?? new MultiIndicatorStrategyService();
        parent::__construct($id, $module, $config);
    }

    /**
     * Halaman Scanner Confluence Multi-Indikator.
     */
    public function actionIndex(): string
    {
        $params = $this->resolveParams();
        $useLearned = (bool) Yii::$app->request->get('useLearned', false);
        $learner = new ConfluenceLearningService();
        $learnedMap = $learner->getLearnedProfileMap($params['timeframe']);
        $configOverrides = $useLearned ? $learner->getLearnedConfigMap($params['timeframe']) : [];
        $tpOverrides = $useLearned ? $learner->getLearnedTpOverrideMap($params['timeframe']) : [];

        $cache = Yii::$app->cache;
        $cacheParams = array_merge($params, [
            'useLearned'  => $useLearned ? 1 : 0,
            'learnedHash' => md5((string) json_encode([$configOverrides, $tpOverrides])),
        ]);
        $cacheKey = ScannerCacheService::buildCacheKey('confluence_scan', $cacheParams, (int) $params['timeframe']);

        $cachedData = $cache !== null ? $cache->get($cacheKey) : false;
        $fromCache = false;

        if ($cachedData !== false && is_array($cachedData)) {
            $results = $cachedData['results'];
            $symbols = $cachedData['symbols'];
            $tvSymbols = $cachedData['tvSymbols'];
            $stats = $cachedData['stats'];
            $fromCache = true;
        } else {
            $rawResults = $this->service->scanAll(array_merge($params, [
                'configOverrides' => $configOverrides,
                'tpOverrides'     => $tpOverrides,
            ]));
            $results = $this->sortResults($rawResults, $params['sort']);

            $symbols = [];
            $tvSymbols = [];
            $stats = [
                'total'             => count($results),
                'aPlusCount'        => 0,
                'strongBuyCount'    => 0,
                'buyCount'          => 0,
                'goldenPocketCount' => 0,
                'shakeoutCount'     => 0,
                'macdCrossCount'    => 0,
                'oversoldCount'     => 0,
            ];

            foreach ($results as $r) {
                $sym = $r['symbol'];
                $symbols[] = $sym;
                $exch = !empty($r['exchange']) ? $r['exchange'] . ':' : '';
                $tvSymbols[] = $exch . $sym;

                if (!empty($r['is_a_plus_setup'])) {
                    $stats['aPlusCount']++;
                }
                if ($r['action'] === MultiIndicatorStrategyService::ACTION_STRONG_BUY) {
                    $stats['strongBuyCount']++;
                }
                if ($r['action'] === MultiIndicatorStrategyService::ACTION_BUY) {
                    $stats['buyCount']++;
                }
                if (!empty($r['is_shakeout_low'])) {
                    $stats['shakeoutCount']++;
                }
                if (!empty($r['in_golden_pocket'])) {
                    $stats['goldenPocketCount']++;
                }
                if (($r['macd_cross'] ?? '') === 'BULLISH_CROSS') {
                    $stats['macdCrossCount']++;
                }
                if (($r['rsi_status'] ?? '') === 'OVERSOLD') {
                    $stats['oversoldCount']++;
                }
            }

            $symbols = array_values(array_unique($symbols));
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
            'symbols'    => $symbols,
            'tvSymbols'  => $tvSymbols,
            'timeframes' => MultiIndicatorStrategyService::getTimeframes(),
            'presets'    => MultiIndicatorStrategyService::getStrategyPresets(),
            'useLearned' => $useLearned,
            'learnedMap' => $learnedMap,
        ]);
    }

    /**
     * Halaman Detail: Multi-Panel Charts, Auto-Learning Setup Terbaik, Walk-Forward Backtest & Trading Plan Presisi.
     */
    public function actionDetail(string $symbol): Response|string
    {
        $req = Yii::$app->request;
        $stock = Stock::find()->where(['symbol' => strtoupper(trim($symbol))])->one();
        if ($stock === null) {
            throw new NotFoundHttpException("Saham dengan simbol {$symbol} tidak ditemukan.");
        }

        $params = $this->resolveParams();
        $timeframes = MultiIndicatorStrategyService::getTimeframes();
        $learner = new ConfluenceLearningService();

        $runLearn = (bool) $req->get('learn', false);
        $learnMode = (string) $req->get('learnMode', ConfluenceLearningService::MODE_QUICK);
        $btLookback = max(60, (int) $req->get('btLookback', 300));
        $btFee = (float) $req->get('btFee', 0.30);
        $btSlippage = (float) $req->get('btSlippage', 0.10);
        $btMinRr = (float) $req->get('btMinRr', 1.20);

        $learningResult = null;
        if ($runLearn) {
            $learningResult = $learner->optimizeForStock($stock, $params['timeframe'], [
                'mode'            => $learnMode,
                'lookbackCandles' => $btLookback,
                'feePct'          => $btFee,
                'slippagePct'     => $btSlippage,
                'minRr'           => $btMinRr,
                'source'          => ScBacktestTrial::SOURCE_LEARNING,
            ]);
            if (!empty($learningResult['success']) && !empty($learningResult['best_profile'])) {
                $bp = $learningResult['best_profile'];
                Yii::$app->session->setFlash(
                    'success',
                    sprintf(
                        'Learning selesai (%d pengujian dalam %.0f ms)! Setup terbaik %s (%s): Skor ≥%d, Mode %s, TP %s — Net %+.2f%% (Kepastian %.1f%%).',
                        $learningResult['tested_count'],
                        $learningResult['elapsed_ms'],
                        $stock->symbol,
                        $timeframes[$params['timeframe']] ?? "{$params['timeframe']}H",
                        (int) $bp->min_score,
                        strtoupper((string) $bp->entry_mode),
                        ConfluenceBacktestService::getTpLabel((string) $bp->tp_model),
                        (float) $bp->combined_net_return,
                        (float) $bp->certainty_score
                    )
                );
            } elseif (!empty($learningResult['message'])) {
                Yii::$app->session->setFlash('warning', $learningResult['message']);
            }
        }

        $bestLearned = $learner->getBestSetup((int) $stock->id, $params['timeframe']);
        $useDefaultParam = (bool) $req->get('useDefault', false);
        $explicitBtScore = $req->get('btMinScore');
        $explicitBtMode = $req->get('btMode');
        $explicitBtTp = $req->get('btTpModel');
        $autoAppliedLearned = false;

        if ($bestLearned !== null && !$useDefaultParam && ($runLearn || ($explicitBtScore === null && $explicitBtMode === null && $explicitBtTp === null))) {
            $btMinScore = (int) $bestLearned->min_score;
            $btMode = (string) $bestLearned->entry_mode;
            $btTpModel = (string) $bestLearned->tp_model;
            $btTrendFilter = (bool) $bestLearned->trend_filter;
            $btVolumeFilter = (bool) $bestLearned->volume_filter;
            $btTrailingSl = (bool) $bestLearned->trailing_sl;
            $autoAppliedLearned = true;
        } else {
            $btMinScore = max(40, min(95, (int) ($explicitBtScore ?? ($params['minScore'] > 0 ? $params['minScore'] : 60))));
            $btMode = (string) ($explicitBtMode ?? ConfluenceBacktestService::MODE_STRONG_BUY);
            $btTpModel = (string) ($explicitBtTp ?? ConfluenceBacktestService::TP_MODEL_MEASURED);
            $btTrendFilter = (bool) $req->get('btTrendFilter', 1);
            $btVolumeFilter = (bool) $req->get('btVolumeFilter', 1);
            $btTrailingSl = (bool) $req->get('btTrailingSl', 1);
        }

        // --- Backtesting Engine Execution (sebelum live analysis agar MFE siap mengkalibrasi TP) ---
        $runBacktest = (bool) $req->get('backtest', false) || ($runLearn && !empty($learningResult['success']));
        $backtestResult = null;
        $recordedProfile = null;

        if ($runBacktest) {
            $btService = new ConfluenceBacktestService();
            $backtestResult = $btService->runStockBacktest($stock, [
                'timeframe'       => $params['timeframe'],
                'lookbackCandles' => $btLookback,
                'minScore'        => $btMinScore,
                'feePct'          => $btFee,
                'slippagePct'     => $btSlippage,
                'entryMode'       => $btMode,
                'tpModel'         => $btTpModel,
                'trendFilter'     => $btTrendFilter,
                'volumeFilter'    => $btVolumeFilter,
                'trailingSl'      => $btTrailingSl,
                'minRr'           => $btMinRr,
            ]);

            if (!$runLearn && !empty($backtestResult['success'])) {
                $recordedProfile = $learner->recordBacktestResult(
                    $stock,
                    $backtestResult,
                    ScBacktestTrial::SOURCE_MANUAL,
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
            $liveTpMeta = BacktestMetricsHelper::extractTpMeta($bestLearned);
        }
        if (
            (empty($liveTpMeta['mfe_p35']) || empty($liveTpMeta['mfe_p60']))
            && !empty($backtestResult['success'])
            && !empty($backtestResult['combined'])
        ) {
            $liveTpMeta = $backtestResult['combined'];
        }
        $liveTpModel = ($autoAppliedLearned || $runBacktest || ($bestLearned !== null && $bestLearned->tp_model === $btTpModel))
            ? $btTpModel
            : null;

        $learnedCfgPayload = $bestLearned !== null ? [
            'min_score'     => (int) $bestLearned->min_score,
            'entry_mode'    => (string) $bestLearned->entry_mode,
            'trend_filter'  => (int) $bestLearned->trend_filter,
            'volume_filter' => (int) $bestLearned->volume_filter,
            'trailing_sl'   => (int) $bestLearned->trailing_sl,
        ] : null;

        $analysis = $this->service->analyzeStock((int) $stock->id, [
            'timeframe'         => $params['timeframe'],
            'lookback'          => 120,
            'tpModel'           => $liveTpModel,
            'tpMeta'            => $liveTpMeta,
            'learnedConfig'     => $learnedCfgPayload,
            'usedLearnedConfig' => $autoAppliedLearned || ($liveTpModel !== null),
        ]);

        if ($analysis === null) {
            Yii::$app->session->setFlash('warning', "Data harga historis untuk {$symbol} belum mencukupi untuk analisis Confluence Multi-Indikator.");
            return $this->redirect(['index']);
        }

        $leaderboard = $learner->getLeaderboard((int) $stock->id, $params['timeframe'], 15);
        $byScore = $learner->getBestByScore((int) $stock->id, $params['timeframe']);
        $byTpModel = $learner->getBestByTpModel((int) $stock->id, $params['timeframe']);
        $crossTfSummary = $learner->getCrossTimeframeSummary((int) $stock->id);

        return $this->render('detail', [
            'stock'              => $stock,
            'analysis'           => $analysis,
            'params'             => $params,
            'timeframes'         => $timeframes,
            'dbStats'            => $this->dbStats(),
            'runBacktest'        => $runBacktest,
            'backtestResult'     => $backtestResult,
            'btLookback'         => $btLookback,
            'btMinScore'         => $btMinScore,
            'btFee'              => $btFee,
            'btSlippage'         => $btSlippage,
            'btMode'             => $btMode,
            'btTpModel'          => $btTpModel,
            'btTrendFilter'      => $btTrendFilter,
            'btVolumeFilter'     => $btVolumeFilter,
            'btTrailingSl'       => $btTrailingSl,
            'btMinRr'            => $btMinRr,
            'tpModels'           => ConfluenceBacktestService::getTpModels(),
            'entryModes'         => ConfluenceBacktestService::getEntryModes(),
            'runLearn'           => $runLearn,
            'learnMode'          => $learnMode,
            'learningResult'     => $learningResult,
            'bestLearned'        => $bestLearned,
            'recordedProfile'    => $recordedProfile,
            'autoAppliedLearned' => $autoAppliedLearned,
            'useDefaultParam'    => $useDefaultParam,
            'leaderboard'        => $leaderboard,
            'byScore'            => $byScore,
            'byTpModel'          => $byTpModel,
            'crossTfSummary'     => $crossTfSummary,
        ]);
    }

    /**
     * Ekspor hasil scanner ke file CSV.
     */
    public function actionExport(): Response
    {
        $params = $this->resolveParams();
        $useLearned = (bool) Yii::$app->request->get('useLearned', false);
        $learner = new ConfluenceLearningService();
        $configOverrides = $useLearned ? $learner->getLearnedConfigMap($params['timeframe']) : [];
        $tpOverrides = $useLearned ? $learner->getLearnedTpOverrideMap($params['timeframe']) : [];

        $results = $this->service->scanAll(array_merge($params, [
            'configOverrides' => $configOverrides,
            'tpOverrides'     => $tpOverrides,
        ]));
        $results = $this->sortResults($results, $params['sort']);

        $filename = 'multi_indicator_confluence_signals_' . date('Ymd_His') . '.csv';
        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, [
            'Simbol',
            'Nama Perusahaan',
            'Bursa',
            'Sektor',
            'Harga Saat Ini',
            'Skor Konfluensi (0-100)',
            'Sinyal Rekomendasi',
            'Aksi',
            'Tren TF Harian',
            'RSI (14)',
            'MACD Line',
            'MACD Signal',
            'Status MACD',
            'Retracement Fib (%)',
            'Support Dinamis',
            'Resistance Dinamis',
            'Area Beli Presisi (Entry)',
            'Titik Stop Loss',
            'Risiko Cut Loss (%)',
            'Target Profit 1 (TP1)',
            'Potensi Gain TP1 (%)',
            'Target Profit 2 (TP2)',
            'Potensi Gain TP2 (%)',
            'Target Profit 3 (TP3)',
            'Potensi Gain TP3 (%)',
            'Sumber Kalibrasi TP',
            'Risk/Reward Ratio',
            'RVOL',
        ]);

        foreach ($results as $r) {
            fputcsv($handle, [
                $r['symbol'],
                $r['name'] ?? '',
                $r['exchange'] ?? '',
                $r['sector'] ?? '',
                $r['current_price'],
                $r['confluence_score'] . '/100',
                $r['signal_title'],
                $r['action'],
                $r['higher_tf_trend'],
                $r['rsi'],
                $r['macd'],
                $r['macd_signal'],
                $r['macd_cross'],
                $r['retrace_pct'] . '%',
                $r['support'],
                $r['resistance'],
                $r['entry_range'],
                $r['stop_loss'],
                $r['stop_loss_pct'] . '%',
                $r['target_1'],
                '+' . $r['target_1_pct'] . '%',
                $r['target_2'],
                '+' . $r['target_2_pct'] . '%',
                $r['target_3'] ?? '',
                '+' . ($r['target_3_pct'] ?? 0) . '%',
                $r['tp_source'] ?? '',
                $r['rr_ratio'] . 'x',
                $r['rvol'] . 'x',
            ]);
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return Yii::$app->response->sendContentAsFile($content, $filename, [
            'mimeType' => 'text/csv',
            'inline' => false,
        ]);
    }

    /**
     * Resolusi parameter filter request GET.
     */
    private function resolveParams(): array
    {
        $req = Yii::$app->request;
        return [
            'strategy'  => (string) $req->get('strategy', 'all'),
            'timeframe' => MultiIndicatorStrategyService::normalizeTimeframe((int) $req->get('timeframe', MultiIndicatorStrategyService::TIMEFRAME_1D)),
            'minScore'  => (int) $req->get('minScore', 0),
            'minRr'     => (float) $req->get('minRr', 0.0),
            'exchange'  => (string) $req->get('exchange', ''),
            'sector'    => (string) $req->get('sector', ''),
            'symbol'    => strtoupper((string) $req->get('symbol', '')),
            'sort'      => (string) $req->get('sort', 'score'),
        ];
    }

    /**
     * Statistik ringkas ketersediaan data DB untuk tampilan header.
     *
     * @return array<string, mixed>
     */
    private function dbStats(): array
    {
        try {
            return [
                'daily_count'        => (int) DailyPrice::find()->count(),
                'intraday_count'     => (int) IntradayPrice::find()->count(),
                'last_daily_date'    => DailyPrice::find()->max('date'),
                'last_intraday_date' => IntradayPrice::find()->max('datetime'),
            ];
        } catch (\Throwable $e) {
            return [
                'daily_count'        => 0,
                'intraday_count'     => 0,
                'last_daily_date'    => null,
                'last_intraday_date' => null,
            ];
        }
    }

    /**
     * Urutkan hasil scanner.
     */
    private function sortResults(array $results, string $sort): array
    {
        usort($results, function ($a, $b) use ($sort) {
            return match ($sort) {
                'gain' => ($b['target_1_pct'] <=> $a['target_1_pct']),
                'rr' => ($b['rr_ratio'] <=> $a['rr_ratio']),
                'rsi' => ($a['rsi'] <=> $b['rsi']),
                'rvol' => ($b['rvol'] <=> $a['rvol']),
                'symbol' => ($a['symbol'] <=> $b['symbol']),
                'price' => ($b['current_price'] <=> $a['current_price']),
                default => ($b['confluence_score'] <=> $a['confluence_score']),
            };
        });
        return $results;
    }
}
