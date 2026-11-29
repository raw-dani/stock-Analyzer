<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\Stock;
use app\services\MovingAverageService;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Controller untuk Scanner & Sinyal Posisi Beli/Jual Moving Average.
 */
final class MovingAverageController extends Controller
{
    private MovingAverageService $service;

    public function __construct($id, $module, ?MovingAverageService $service = null, $config = [])
    {
        $this->service = $service ?? new MovingAverageService();
        parent::__construct($id, $module, $config);
    }

    /**
     * Halaman Utama: Scanner Moving Average & Sinyal Beli/Jual.
     */
    public function actionIndex(): string
    {
        $params = $this->resolveParams();
        $learner = new \app\services\MaLearningService();
        $learnedMap = $learner->getLearnedProfileMap($params['timeframe']);
        $learnedOverrides = !empty($params['useLearned'])
            ? $learner->getLearnedOverrideMap($params['timeframe'])
            : [];

        $cache = Yii::$app->cache;
        $cacheParams = $params;
        $cacheParams['learnedHash'] = !empty($params['useLearned']) ? md5((string) json_encode($learnedOverrides)) : '0';
        $cacheKey = \app\services\ScannerCacheService::buildCacheKey('ma_scan', $cacheParams, (int) $params['timeframe']);

        $cachedData = $cache !== null ? $cache->get($cacheKey) : false;
        $fromCache = false;

        if ($cachedData !== false && is_array($cachedData)) {
            $results = $cachedData['results'];
            $symbols = $cachedData['symbols'];
            $tvSymbols = $cachedData['tvSymbols'];
            $stats = $cachedData['stats'];
            $fromCache = true;
        } else {
            $scanOptions = $params;
            $scanOptions['learnedOverrides'] = $learnedOverrides;
            $rawResults = $this->service->scanAll($scanOptions);
            $results = $this->sortResults($rawResults, $params['sort']);

            $symbols = [];
            $tvSymbols = [];
            $stats = [
                'total' => count($results),
                'buyCount' => 0,
                'pullbackCount' => 0,
                'candleBounceCount' => 0,
                'volumeSurgeCount' => 0,
                'shakeoutCount' => 0,
                'sellCount' => 0,
            ];

            foreach ($results as $r) {
                $sym = $r['symbol'];
                $symbols[] = $sym;
                $exch = !empty($r['exchange']) ? $r['exchange'] . ':' : '';
                $tvSymbols[] = $exch . $sym;

                if ($r['action'] === 'BUY') {
                    $stats['buyCount']++;
                }
                if ($r['signal'] === MovingAverageService::SIGNAL_PULLBACK_BUY) {
                    $stats['pullbackCount']++;
                }
                if (!empty($r['is_shakeout_low']) || ($r['signal'] ?? '') === MovingAverageService::SIGNAL_SHAKEOUT_BUY) {
                    $stats['shakeoutCount']++;
                }
                if (!empty($r['candle_pattern']) && ($r['candle_signal'] ?? '') === 'BULLISH') {
                    $stats['candleBounceCount']++;
                }
                if (($r['rvol'] ?? 0) >= 1.5) {
                    $stats['volumeSurgeCount']++;
                }
                if ($r['action'] === 'SELL' || $r['action'] === 'TAKE_PROFIT') {
                    $stats['sellCount']++;
                }
            }

            $symbols = array_values(array_unique($symbols));
            $tvSymbols = array_values(array_unique($tvSymbols));

            if ($cache !== null) {
                $cache->set($cacheKey, [
                    'results' => $results,
                    'symbols' => $symbols,
                    'tvSymbols' => $tvSymbols,
                    'stats' => $stats,
                ], \app\services\ScannerCacheService::DEFAULT_TTL);
            }
        }

        return $this->render('index', [
            'results' => $results,
            'params' => $params,
            'stats' => $stats,
            'fromCache' => $fromCache,
            'symbols' => $symbols,
            'tvSymbols' => $tvSymbols,
            'maPairs' => MovingAverageService::getMaPairs(),
            'timeframes' => MovingAverageService::getTimeframes(),
            'learnedMap' => $learnedMap,
        ]);
    }

    /**
     * Halaman Detail: Rencana Trading Presisi, Chart Candlestick MA, Backtesting & Adaptive Learning.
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
        $timeframes = MovingAverageService::getTimeframes();

        $learner = new \app\services\MaLearningService();
        $runLearn = (bool) $req->get('learn', false);
        $learnMode = (string) $req->get('learnMode', \app\services\MaLearningService::MODE_QUICK);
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
                'source'          => \app\models\MaBacktestTrial::SOURCE_LEARNING,
            ]);
            if (!empty($learningResult['success']) && !empty($learningResult['best_profile'])) {
                $bp = $learningResult['best_profile'];
                Yii::$app->session->setFlash(
                    'success',
                    sprintf(
                        'MA Learning selesai (%d pengujian dalam %.0f ms)! Setup terbaik %s (%s): %s, TP %s, Trend Guard %s, Confirm %s — Net %+.2f%% (Kepastian %.1f%%).',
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
        $useDefaultParam = (bool) $req->get('useDefault', false);
        $explicitPair = $req->get('maPair');
        $explicitType = $req->get('maType');
        $hasExplicitSetup = ($explicitPair !== null && $explicitPair !== '') || ($explicitType !== null && $explicitType !== '');
        $autoAppliedLearned = false;

        if ($bestLearned !== null && !$useDefaultParam && ($runLearn || !$hasExplicitSetup || !empty($params['useLearned']))) {
            $params['maType'] = (string) $bestLearned->ma_type;
            $params['maPair'] = $bestLearned->getPairKey();
            $btTpModel = (string) $bestLearned->tp_model;
            $btTrendFilter = (bool) $bestLearned->trend_filter;
            $btConfirmFilter = (bool) $bestLearned->confirm_filter;
            $autoAppliedLearned = true;
        } else {
            $btTpModel = (string) $req->get('btTpModel', $timeframe === MovingAverageService::TIMEFRAME_1D ? 'standard' : 'adaptive');
            $btTrendFilter = (bool) $req->get('btTrendFilter', 1);
            $btConfirmFilter = (bool) $req->get('btConfirmFilter', 1);
        }

        [$fastPeriod, $slowPeriod] = $this->service->parsePeriods($params['maPair']);
        $maPairs = MovingAverageService::getMaPairs();
        if (!isset($maPairs[$params['maPair']])) {
            $maPairs[$params['maPair']] = "MA{$fastPeriod} / MA{$slowPeriod} (Optimal Learning)";
        }

        $runBacktest = (bool) $req->get('backtest', false) || ($runLearn && !empty($learningResult['success']));
        $backtestResult = null;
        $recordedProfile = null;
        if ($runBacktest) {
            $backtestService = new \app\services\MaBacktestService();
            $backtestResult = $backtestService->runStockBacktest($stock, [
                'timeframe'       => $timeframe,
                'maType'          => $params['maType'],
                'fastPeriod'      => $fastPeriod,
                'slowPeriod'      => $slowPeriod,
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
                    \app\models\MaBacktestTrial::SOURCE_MANUAL,
                    true
                );
                $bestLearned = $learner->getBestSetup((int) $stock->id, $timeframe);
            } elseif ($runLearn && $bestLearned !== null) {
                $recordedProfile = $bestLearned;
            }
        }

        // Kalibrasi TP live Trading Plan dari memori Learning / hasil backtesting aktual
        $liveTpMeta = [];
        if ($bestLearned !== null && ($autoAppliedLearned || $bestLearned->tp_model === $btTpModel)) {
            $liveTpMeta = \app\services\BacktestMetricsHelper::extractTpMeta($bestLearned);
        } elseif (!empty($backtestResult['success']) && !empty($backtestResult['combined'])) {
            $liveTpMeta = $backtestResult['combined'];
        }

        $analysis = $this->service->analyzeStock((int) $stock->id, [
            'timeframe'     => $timeframe,
            'fastPeriod'    => $fastPeriod,
            'slowPeriod'    => $slowPeriod,
            'maType'        => $params['maType'],
            'tpModel'       => $btTpModel,
            'learnedTpMeta' => $liveTpMeta,
            'lookback'      => 150,
        ]);

        if ($analysis === null) {
            Yii::$app->session->setFlash('warning', "Data harga historis untuk {$symbol} belum mencukupi untuk kalkulasi Moving Average.");
            return $this->redirect(['index']);
        }

        $leaderboard = $learner->getLeaderboard((int) $stock->id, $timeframe, 15);
        $bySetup = $learner->getBestBySetupPair((int) $stock->id, $timeframe);
        $crossTfSummary = $learner->getCrossTimeframeSummary((int) $stock->id);

        return $this->render('detail', [
            'stock'              => $stock,
            'analysis'           => $analysis,
            'params'             => $params,
            'maPairs'            => $maPairs,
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
     * Ekspor hasil scanner ke file CSV.
     */
    public function actionExport(): Response
    {
        $params = $this->resolveParams();
        $learner = new \app\services\MaLearningService();
        $scanOptions = $params;
        $scanOptions['learnedOverrides'] = !empty($params['useLearned'])
            ? $learner->getLearnedOverrideMap($params['timeframe'])
            : [];
        $results = $this->service->scanAll($scanOptions);
        $results = $this->sortResults($results, $params['sort']);

        $filename = 'moving_average_signals_' . date('Ymd_His') . '.csv';
        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, [
            'Simbol',
            'Nama Perusahaan',
            'Bursa',
            'Sektor',
            'Harga Saat Ini',
            'Sinyal',
            'Rekomendasi Aksi',
            'Setup Strategi',
            'Posisi Beli (Entry)',
            'Titik Stop Loss',
            'Risiko Cut Loss (%)',
            'Target Profit 1 (TP1)',
            'Potensi Gain TP1 (%)',
            'Target Profit 2 (TP2)',
            'Potensi Gain TP2 (%)',
            'Risk/Reward Ratio',
            'Fast MA',
            'Slow MA',
            'RVOL',
            'Status Tren',
        ]);

        foreach ($results as $r) {
            fputcsv($handle, [
                $r['symbol'],
                $r['name'] ?? '',
                $r['exchange'] ?? '',
                $r['sector'] ?? '',
                $r['current_price'],
                $r['signal'],
                $r['action'],
                $r['strategy_name'],
                $r['entry_price'],
                $r['stop_loss'],
                $r['stop_loss_pct'] . '%',
                $r['target_1'],
                '+' . $r['target_1_pct'] . '%',
                $r['target_2'],
                '+' . $r['target_2_pct'] . '%',
                $r['rr_ratio'] . 'x',
                $r['fast_ma'],
                $r['slow_ma'],
                $r['rvol'] . 'x',
                $r['trend_status'],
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

    private function resolveParams(): array
    {
        $req = Yii::$app->request;
        return [
            'maPair'     => (string) $req->get('maPair', MovingAverageService::PAIR_20_50),
            'maType'     => strtolower((string) $req->get('maType', 'sma')),
            'strategy'   => (string) $req->get('strategy', 'all'),
            'minRr'      => (float) $req->get('minRr', 0.0),
            'exchange'   => (string) $req->get('exchange', ''),
            'sector'     => (string) $req->get('sector', ''),
            'symbol'     => strtoupper((string) $req->get('symbol', '')),
            'timeframe'  => (int) $req->get('timeframe', MovingAverageService::TIMEFRAME_1D),
            'sort'       => (string) $req->get('sort', 'rr'),
            'useLearned' => (bool) $req->get('useLearned', false),
        ];
    }

    /**
     * Urutkan hasil scanner.
     */
    private function sortResults(array $results, string $sort): array
    {
        usort($results, function ($a, $b) use ($sort) {
            return match ($sort) {
                'gain' => ($b['target_1_pct'] <=> $a['target_1_pct']),
                'rvol' => ($b['rvol'] <=> $a['rvol']),
                'symbol' => ($a['symbol'] <=> $b['symbol']),
                'price' => ($b['current_price'] <=> $a['current_price']),
                default => ($b['rr_ratio'] <=> $a['rr_ratio']),
            };
        });
        return $results;
    }
}
