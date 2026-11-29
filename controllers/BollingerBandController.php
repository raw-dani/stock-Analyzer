<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\Stock;
use app\services\BollingerBandService;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Controller untuk Scanner, Backtesting, & Adaptive Learning Strategi Bollinger Bands.
 */
final class BollingerBandController extends Controller
{
    private BollingerBandService $service;

    public function __construct($id, $module, ?BollingerBandService $service = null, $config = [])
    {
        $this->service = $service ?? new BollingerBandService();
        parent::__construct($id, $module, $config);
    }

    /**
     * Halaman Utama: Scanner Bollinger Bands, KPI Presets, Learned Switch, & Tabel Sinyal.
     */
    public function actionIndex(): string
    {
        $params = $this->resolveParams();
        $learner = new \app\services\BbLearningService();
        $learnedMap = $learner->getLearnedProfileMap($params['timeframe']);
        $learnedOverrides = !empty($params['useLearned'])
            ? $learner->getLearnedOverrideMap($params['timeframe'])
            : [];

        $cache = Yii::$app->cache;
        $cacheArgs = array_merge($params, [
            'learnedHash' => !empty($params['useLearned']) ? md5(json_encode($learnedOverrides)) : '0',
        ]);
        $cacheKey = \app\services\ScannerCacheService::buildCacheKey('bb_scan', $cacheArgs, (int) $params['timeframe']);

        $cachedData = $cache !== null ? $cache->get($cacheKey) : false;
        $fromCache = false;

        if ($cachedData !== false && is_array($cachedData)) {
            $results = $cachedData['results'];
            $symbols = $cachedData['symbols'];
            $tvSymbols = $cachedData['tvSymbols'];
            $stats = $cachedData['stats'];
            $fromCache = true;
        } else {
            $scanOptions = array_merge($params, ['learnedOverrides' => $learnedOverrides]);
            $rawResults = $this->service->scanAll($scanOptions);
            $results = $this->sortResults($rawResults, $params['sort']);

            $symbols = [];
            $tvSymbols = [];
            $stats = [
                'total'                  => count($results),
                'buyCount'               => 0,
                'shakeoutCount'          => 0,
                'quick3PctCount'         => 0,
                'fibPocketCount'         => 0,
                'meanReversionCount'     => 0,
                'trendContinuationCount' => 0,
                'squeezeCount'           => 0,
                'sellCount'              => 0,
            ];

            foreach ($results as $r) {
                $sym = $r['symbol'];
                $symbols[] = $sym;
                $exch = !empty($r['exchange']) ? $r['exchange'] . ':' : '';
                $tvSymbols[] = $exch . $sym;

                if (in_array($r['action'], [BollingerBandService::ACTION_BUY, BollingerBandService::ACTION_STRONG_BUY], true)) {
                    $stats['buyCount']++;
                }
                if (!empty($r['is_shakeout_low']) || ($r['signal'] ?? '') === BollingerBandService::SIGNAL_SHAKEOUT_BUY || ($r['sweep_score'] ?? 0) >= 70) {
                    $stats['shakeoutCount']++;
                }
                if (!empty($r['is_quick_rebound'])) {
                    $stats['quick3PctCount']++;
                }
                if (!empty($r['is_golden_pocket'])) {
                    $stats['fibPocketCount']++;
                }
                if (($r['strategy_type'] ?? '') === BollingerBandService::STRATEGY_MEAN_REVERSION || ($r['signal'] ?? '') === BollingerBandService::SIGNAL_LOWER_BOUNCE) {
                    $stats['meanReversionCount']++;
                }
                if (($r['strategy_type'] ?? '') === BollingerBandService::STRATEGY_TREND_CONTINUATION || ($r['signal'] ?? '') === BollingerBandService::SIGNAL_TREND_BUY || ($r['signal'] ?? '') === BollingerBandService::SIGNAL_WALKING_UPPER) {
                    $stats['trendContinuationCount']++;
                }
                if (($r['strategy_type'] ?? '') === BollingerBandService::STRATEGY_SQUEEZE_BREAKOUT || ($r['signal'] ?? '') === BollingerBandService::SIGNAL_SQUEEZE_BREAKOUT || !empty($r['is_squeeze'])) {
                    $stats['squeezeCount']++;
                }
                if (in_array($r['action'], [BollingerBandService::ACTION_SELL, BollingerBandService::ACTION_TAKE_PROFIT], true)) {
                    $stats['sellCount']++;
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
                ], \app\services\ScannerCacheService::DEFAULT_TTL);
            }
        }

        return $this->render('index', [
            'results'    => $results,
            'params'     => $params,
            'stats'      => $stats,
            'fromCache'  => $fromCache,
            'useLearned' => !empty($params['useLearned']),
            'learnedMap' => $learnedMap,
            'symbols'    => $symbols,
            'tvSymbols'  => $tvSymbols,
            'timeframes' => BollingerBandService::getTimeframes(),
            'presets'    => BollingerBandService::getStrategyPresets(),
        ]);
    }

    /**
     * Halaman Detail: Trading Plan Terkalibrasi, Backtesting Walk-Forward, Adaptive Learning, & Kalkulator Posisi.
     */
    public function actionDetail(string $symbol): Response|string
    {
        $stock = Stock::find()->where(['symbol' => strtoupper(trim($symbol)), 'active' => true])->one();
        if ($stock === null) {
            throw new NotFoundHttpException("Saham dengan simbol {$symbol} tidak ditemukan.");
        }

        $req = Yii::$app->request;
        $params = $this->resolveParams();
        $timeframe = (int) $params['timeframe'];
        $timeframes = BollingerBandService::getTimeframes();

        $learner = new \app\services\BbLearningService();
        $runLearn = (bool) $req->get('learn', false);
        $learnMode = (string) $req->get('learnMode', \app\services\BbLearningService::MODE_QUICK);
        $btLookback = (int) $req->get('btLookback', 300);
        $btFeePct = (float) $req->get('btFee', 0.30);
        $btSlippage = (float) $req->get('btSlippage', 0.10);

        $learningResult = null;
        if ($runLearn) {
            $learningResult = $learner->optimizeForStock($stock, $timeframe, [
                'mode'            => $learnMode,
                'lookbackCandles' => $btLookback,
                'feePct'          => $btFeePct,
                'slippagePct'     => $btSlippage,
                'source'          => \app\models\BbBacktestTrial::SOURCE_LEARNING,
            ]);
            if (!empty($learningResult['success']) && !empty($learningResult['best_profile'])) {
                $bp = $learningResult['best_profile'];
                Yii::$app->session->setFlash(
                    'success',
                    sprintf(
                        'BB Learning selesai (%d pengujian dalam %.0f ms)! Setup terbaik %s (%s): %s, TP %s, Trend Guard %s, Konfirmasi %s — Net %+.2f%% (Kepastian %.1f%%).',
                        $learningResult['tested_count'],
                        $learningResult['elapsed_ms'],
                        $stock->symbol,
                        $timeframes[$timeframe] ?? "{$timeframe}H",
                        $bp->getSetupLabel(),
                        ucfirst($bp->tp_model),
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

        $bestLearned = $learner->getBestSetup((int) $stock->id, $timeframe);
        $useDefault = (bool) $req->get('useDefault', false);
        $explicitSetup = $req->get('period') !== null || $req->get('multiplier') !== null;
        $autoAppliedLearned = false;

        // Terapkan otomatis setup BB terbaik terpelajari bila user tidak mengunci Period/Multiplier secara manual
        if ($bestLearned !== null && !$useDefault && ($runLearn || !$explicitSetup)) {
            $params['period']     = (int) $bestLearned->bb_period;
            $params['multiplier'] = (float) $bestLearned->bb_multiplier;
            $btTpModel            = (string) $bestLearned->tp_model;
            $btTrendFilter        = (bool) $bestLearned->trend_filter;
            $btConfirmFilter      = (bool) $bestLearned->confirm_filter;
            $autoAppliedLearned   = true;
        } else {
            $btTpModel       = (string) $req->get('btTpModel', $timeframe === BollingerBandService::TIMEFRAME_1D ? 'standard' : 'adaptive');
            $btTrendFilter   = (bool) $req->get('btTrendFilter', 1);
            $btConfirmFilter = (bool) $req->get('btConfirmFilter', 1);
        }

        // Jalankan backtest terlebih dahulu agar kalibrasi TP MFE live selalu mutakhir
        $runBacktest = (bool) $req->get('backtest', false) || ($runLearn && !empty($learningResult['success']));
        $backtestResult = null;
        $recordedProfile = null;

        if ($runBacktest) {
            $btService = new \app\services\BbBacktestService();
            $backtestResult = $btService->runStockBacktest($stock, [
                'timeframe'       => $timeframe,
                'bbPeriod'        => $params['period'],
                'bbMultiplier'    => $params['multiplier'],
                'lookbackCandles' => $btLookback,
                'feePct'          => $btFeePct,
                'slippagePct'     => $btSlippage,
                'trendFilter'     => $btTrendFilter,
                'confirmFilter'   => $btConfirmFilter,
                'tpModel'         => $btTpModel,
            ]);

            // Setiap backtest manual ikut melatih & menaikkan kepastian profil saham+timeframe
            if (!$runLearn && !empty($backtestResult['success'])) {
                $recordedProfile = $learner->recordBacktestResult(
                    $stock,
                    $backtestResult,
                    \app\models\BbBacktestTrial::SOURCE_MANUAL,
                    true
                );
                $bestLearned = $learner->getBestSetup((int) $stock->id, $timeframe);
            } elseif ($runLearn && $bestLearned !== null) {
                $recordedProfile = $bestLearned;
            }
        }

        // Kalibrasi TP live Trading Plan dari memori Learning / hasil backtest aktual
        $liveTpMeta = [];
        if ($bestLearned !== null && ($autoAppliedLearned || $bestLearned->tp_model === $btTpModel)) {
            $liveTpMeta = \app\services\BacktestMetricsHelper::extractTpMeta($bestLearned);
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

        $analysis = $this->service->analyzeStock((int) $stock->id, [
            'timeframe'     => $timeframe,
            'period'        => $params['period'],
            'multiplier'    => $params['multiplier'],
            'lookback'      => $params['lookback'],
            'tpModel'       => $liveTpModel,
            'learnedTpMeta' => $liveTpMeta,
            'usedLearned'   => $autoAppliedLearned,
        ]);

        if ($analysis === null) {
            Yii::$app->session->setFlash('warning', "Data harga untuk {$symbol} belum mencukupi untuk analisis Bollinger Bands.");
            return $this->redirect(['index']);
        }

        $leaderboard = $learner->getLeaderboard((int) $stock->id, $timeframe, 15);
        $bySetup = $learner->getBestBySetupConfig((int) $stock->id, $timeframe);
        $crossTfSummary = $learner->getCrossTimeframeSummary((int) $stock->id);

        return $this->render('detail', [
            'stock'              => $stock,
            'analysis'           => $analysis,
            'params'             => $params,
            'timeframes'         => $timeframes,
            'runBacktest'        => $runBacktest,
            'backtestResult'     => $backtestResult,
            'btLookback'         => $btLookback,
            'btTpModel'          => $btTpModel,
            'btTrendFilter'      => $btTrendFilter,
            'btConfirmFilter'    => $btConfirmFilter,
            'runLearn'           => $runLearn,
            'learnMode'          => $learnMode,
            'learningResult'     => $learningResult,
            'bestLearned'        => $bestLearned,
            'autoAppliedLearned' => $autoAppliedLearned,
            'recordedProfile'    => $recordedProfile,
            'leaderboard'        => $leaderboard,
            'bySetup'            => $bySetup,
            'crossTfSummary'     => $crossTfSummary,
        ]);
    }

    /**
     * Export hasil scanner ke CSV.
     */
    public function actionExport(): Response
    {
        $params = $this->resolveParams();
        $learner = new \app\services\BbLearningService();
        $scanOptions = $params;
        $scanOptions['learnedOverrides'] = !empty($params['useLearned'])
            ? $learner->getLearnedOverrideMap($params['timeframe'])
            : [];
        $results = $this->service->scanAll($scanOptions);
        $results = $this->sortResults($results, $params['sort']);

        $filename = 'bollinger_bands_scan_' . date('Ymd_His') . '.csv';
        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, [
            'Simbol',
            'Nama Perusahaan',
            'Bursa',
            'Sektor',
            'Harga Saat Ini',
            'BB Config',
            'Sinyal',
            'Aksi Rekomendasi',
            'Confidence Score',
            'Shakeout Low',
            'Setup Strategi',
            'Upper Band',
            'Middle Band',
            'Lower Band',
            '%B',
            'BandWidth (%)',
            'Posisi Beli (Entry)',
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
            'RSI 14',
        ]);

        foreach ($results as $r) {
            fputcsv($handle, [
                $r['symbol'],
                $r['name'] ?? '',
                $r['exchange'] ?? '',
                $r['sector'] ?? '',
                $r['price'],
                sprintf('BB(%d, %.1f)', (int) ($r['period'] ?? 20), (float) ($r['multiplier'] ?? 2.0)),
                $r['signal'],
                $r['action'],
                ($r['confidence_score'] ?? 50) . '%',
                !empty($r['is_shakeout_low']) ? 'YA (' . ($r['shakeout_undercut_pct'] ?? 0) . '%)' : 'TIDAK',
                $r['strategy_name'],
                $r['upper_band'],
                $r['middle_band'],
                $r['lower_band'],
                $r['percent_b'],
                $r['bandwidth'] . '%',
                $r['entry_price'],
                $r['stop_loss'],
                $r['stop_loss_pct'] . '%',
                $r['target_1'],
                '+' . $r['target_1_pct'] . '%',
                $r['target_2'],
                '+' . $r['target_2_pct'] . '%',
                $r['target_3'] ?? '',
                '+' . ($r['target_3_pct'] ?? 0) . '%',
                $r['tp_source'] ?? 'Standar BB',
                $r['rr_ratio'] . 'x',
                $r['rvol'] . 'x',
                $r['rsi'],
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
        $req = Yii::$app->request;
        $timeframe = (int) $req->get('timeframe', BollingerBandService::TIMEFRAME_1D);
        if (!isset(BollingerBandService::getTimeframes()[$timeframe])) {
            $timeframe = BollingerBandService::TIMEFRAME_1D;
        }

        return [
            'strategy'   => (string) $req->get('strategy', 'all'),
            'minRr'      => (float) $req->get('minRr', 0.0),
            'minConf'    => (int) $req->get('minConf', 0),
            'exchange'   => (string) $req->get('exchange', ''),
            'sector'     => (string) $req->get('sector', ''),
            'symbol'     => strtoupper(trim((string) $req->get('symbol', ''))),
            'timeframe'  => $timeframe,
            'period'     => max(5, min(50, (int) $req->get('period', 20))),
            'multiplier' => max(1.0, min(3.5, round((float) $req->get('multiplier', 2.0), 2))),
            'lookback'   => max(30, min(400, (int) $req->get('lookback', 80))),
            'useLearned' => (bool) $req->get('useLearned', false),
            'sort'       => (string) $req->get('sort', 'rr'),
        ];
    }

    /**
     * Urutkan hasil scanner.
     */
    private function sortResults(array $results, string $sort): array
    {
        usort($results, function ($a, $b) use ($sort) {
            return match ($sort) {
                'confidence'  => (($b['confidence_score'] ?? 0) <=> ($a['confidence_score'] ?? 0)),
                'quick_score' => (($b['quick_rebound_score'] ?? 0) <=> ($a['quick_rebound_score'] ?? 0)),
                'gain'        => ($b['target_1_pct'] <=> $a['target_1_pct']),
                'rvol'        => ($b['rvol'] <=> $a['rvol']),
                'symbol'      => ($a['symbol'] <=> $b['symbol']),
                'price'       => ($b['price'] <=> $a['price']),
                'bandwidth'   => ($a['bandwidth'] <=> $b['bandwidth']),
                default       => ($b['rr_ratio'] <=> $a['rr_ratio']),
            };
        });
        return $results;
    }
}
