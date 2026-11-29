<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\Stock;
use app\services\StochasticService;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Controller untuk Scanner, Walk-Forward Backtesting, & Adaptive Learning Stochastic Oscillator.
 */
final class StochasticController extends Controller
{
    private StochasticService $stochasticService;

    public function __construct($id, $module, ?StochasticService $stochasticService = null, $config = [])
    {
        $this->stochasticService = $stochasticService ?? new StochasticService();
        parent::__construct($id, $module, $config);
    }

    /**
     * Halaman Scanner Utama Stochastic Oscillator.
     */
    public function actionIndex(): string
    {
        $request = Yii::$app->request;
        $timeframe = (int) $request->get('timeframe', StochasticService::TIMEFRAME_1D);
        if (!isset(StochasticService::getTimeframes()[$timeframe])) {
            $timeframe = StochasticService::TIMEFRAME_1D;
        }

        $params = [
            'strategy'   => (string) $request->get('strategy', 'all'),
            'timeframe'  => $timeframe,
            'minRr'      => (float) $request->get('minRr', 0.0),
            'minConf'    => (int) $request->get('minConf', 0),
            'exchange'   => (string) $request->get('exchange', ''),
            'sector'     => (string) $request->get('sector', 'all'),
            'symbol'     => strtoupper(trim((string) $request->get('symbol', ''))),
            'sort'       => (string) $request->get('sort', 'confidence_desc'),
            'periodK'    => max(3, min(50, (int) $request->get('periodK', 14))),
            'smoothK'    => max(1, min(15, (int) $request->get('smoothK', 3))),
            'periodD'    => max(1, min(15, (int) $request->get('periodD', 3))),
            'lookback'   => max(30, min(400, (int) $request->get('lookback', 80))),
            'useLearned' => (bool) $request->get('useLearned', false),
        ];

        $learner = new \app\services\StochLearningService();
        $learnedMap = $learner->getLearnedProfileMap($timeframe);
        $learnedOverrides = $params['useLearned']
            ? $learner->getLearnedOverrideMap($timeframe)
            : [];

        $cacheArgs = array_merge($params, [
            'learnedHash' => $params['useLearned'] ? md5(json_encode($learnedOverrides)) : '0',
        ]);
        $cacheKey = \app\services\ScannerCacheService::buildCacheKey('stochastic', $cacheArgs, $timeframe);
        $cached = Yii::$app->cache ? Yii::$app->cache->get($cacheKey) : false;
        $fromCache = is_array($cached);

        if ($fromCache) {
            $results = $cached;
        } else {
            $scanOpts = array_merge($params, ['learnedOverrides' => $learnedOverrides]);
            $results = $this->stochasticService->scanAll($scanOpts);
            if (Yii::$app->cache) {
                Yii::$app->cache->set($cacheKey, $results, \app\services\ScannerCacheService::DEFAULT_TTL);
            }
        }

        // Sorting
        $sort = $params['sort'];
        usort($results, function ($a, $b) use ($sort) {
            return match ($sort) {
                'quick_score' => ($b['quick_rebound_score'] ?? 0) <=> ($a['quick_rebound_score'] ?? 0),
                'rr_desc'     => ($b['risk_reward_ratio'] ?? 0) <=> ($a['risk_reward_ratio'] ?? 0),
                'k_asc'       => ($a['curr_k'] ?? 0) <=> ($b['curr_k'] ?? 0),
                'k_desc'      => ($b['curr_k'] ?? 0) <=> ($a['curr_k'] ?? 0),
                'price_desc'  => ($b['current_price'] ?? 0) <=> ($a['current_price'] ?? 0),
                'price_asc'   => ($a['current_price'] ?? 0) <=> ($b['current_price'] ?? 0),
                'change_desc' => ($b['change_pct'] ?? 0) <=> ($a['change_pct'] ?? 0),
                'symbol_asc'  => strcmp($a['symbol'], $b['symbol']),
                default       => ($b['confidence_score'] ?? 0) <=> ($a['confidence_score'] ?? 0),
            };
        });

        // Hitung statistik ringkasan
        $stats = [
            'total_scanned'         => count($results),
            'quick_3pct_count'      => 0,
            'fib_pocket_count'      => 0,
            'shakeout_low_count'    => 0,
            'golden_cross_oversold' => 0,
            'bullish_divergence'    => 0,
            'total_buy'             => 0,
            'total_sell'            => 0,
            'oversold_count'        => 0,
            'overbought_count'      => 0,
        ];

        foreach ($results as $r) {
            if (!empty($r['is_quick_rebound'])) {
                $stats['quick_3pct_count']++;
            }
            if (!empty($r['is_golden_pocket'])) {
                $stats['fib_pocket_count']++;
            }
            if (in_array($r['action'], [StochasticService::ACTION_STRONG_BUY, StochasticService::ACTION_BUY], true)) {
                $stats['total_buy']++;
            }
            if (in_array($r['action'], [StochasticService::ACTION_SELL, StochasticService::ACTION_TAKE_PROFIT], true)) {
                $stats['total_sell']++;
            }
            if ($r['signal'] === StochasticService::SIGNAL_SHAKEOUT_LOW || (!empty($r['shakeout_low']['detected']))) {
                $stats['shakeout_low_count']++;
            }
            if ($r['signal'] === StochasticService::SIGNAL_GOLDEN_CROSS_OVERSOLD) {
                $stats['golden_cross_oversold']++;
            }
            if ($r['signal'] === StochasticService::SIGNAL_BULLISH_DIVERGENCE || $r['signal'] === StochasticService::SIGNAL_HIDDEN_BULLISH_DIV) {
                $stats['bullish_divergence']++;
            }
            if (!empty($r['is_oversold'])) {
                $stats['oversold_count']++;
            }
            if (!empty($r['is_overbought'])) {
                $stats['overbought_count']++;
            }
        }

        // Ambil daftar sektor unik
        $sectors = Stock::find()
            ->select('sector')
            ->where(['active' => true])
            ->andWhere(['not', ['sector' => null]])
            ->andWhere(['!=', 'sector', ''])
            ->distinct()
            ->column();
        sort($sectors);

        $symbols = [];
        $tvSymbols = [];
        foreach ($results as $r) {
            $sym = $r['symbol'];
            $symbols[] = $sym;
            $exch = !empty($r['exchange']) ? $r['exchange'] . ':' : '';
            $tvSymbols[] = $exch . $sym;
        }

        return $this->render('index', [
            'results'    => $results,
            'params'     => $params,
            'stats'      => $stats,
            'sectors'    => $sectors,
            'symbols'    => $symbols,
            'tvSymbols'  => $tvSymbols,
            'fromCache'  => $fromCache,
            'useLearned' => $params['useLearned'],
            'learnedMap' => $learnedMap,
            'timeframes' => StochasticService::getTimeframes(),
            'presets'    => StochasticService::getStrategyPresets(),
        ]);
    }

    /**
     * Ekspor hasil scanner Stochastic Oscillator ke format file CSV.
     */
    public function actionExport(): Response
    {
        $request = Yii::$app->request;
        $timeframe = (int) $request->get('timeframe', StochasticService::TIMEFRAME_1D);
        $useLearned = (bool) $request->get('useLearned', false);

        $learner = new \app\services\StochLearningService();
        $learnedOverrides = $useLearned ? $learner->getLearnedOverrideMap($timeframe) : [];

        $params = [
            'strategy'         => $request->get('strategy', 'all'),
            'timeframe'        => $timeframe,
            'minRr'            => (float) $request->get('minRr', 0.0),
            'minConf'          => (int) $request->get('minConf', 0),
            'exchange'         => $request->get('exchange', ''),
            'sector'           => $request->get('sector', 'all'),
            'symbol'           => $request->get('symbol', ''),
            'sort'             => $request->get('sort', 'confidence_desc'),
            'periodK'          => (int) $request->get('periodK', 14),
            'smoothK'          => (int) $request->get('smoothK', 3),
            'periodD'          => (int) $request->get('periodD', 3),
            'lookback'         => (int) $request->get('lookback', 80),
            'learnedOverrides' => $learnedOverrides,
        ];

        $results = $this->stochasticService->scanAll($params);
        $filename = 'stochastic_scanner_' . date('Ymd_His') . '.csv';

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, [
            'Symbol',
            'Name',
            'Sector',
            'Stoch Config',
            'Price',
            'Change %',
            '%K',
            '%D',
            'Zone',
            'Signal',
            'Strategy',
            'Confidence Score',
            'Entry Price',
            'Stop Loss',
            'Stop Loss %',
            'TP 1',
            'TP 1 %',
            'TP 2',
            'TP 2 %',
            'TP 3',
            'TP 3 %',
            'Kalibrasi TP',
            'R:R Ratio',
            'Action',
        ]);

        foreach ($results as $r) {
            fputcsv($handle, [
                $r['symbol'],
                $r['name'],
                $r['sector'] ?? '',
                sprintf('Stoch(%d,%d,%d)', (int) ($r['period_k'] ?? 14), (int) ($r['smooth_k'] ?? 3), (int) ($r['period_d'] ?? 3)),
                $r['current_price'],
                $r['change_pct'] . '%',
                $r['curr_k'],
                $r['curr_d'],
                $r['zone'],
                $r['signal'],
                $r['strategy_name'],
                $r['confidence_score'] . '%',
                $r['entry_price'],
                $r['stop_loss'],
                $r['stop_loss_pct'] . '%',
                $r['target_profit_1'],
                '+' . $r['target_profit_1_pct'] . '%',
                $r['target_profit_2'],
                '+' . $r['target_profit_2_pct'] . '%',
                $r['target_profit_3'] ?? '',
                '+' . ($r['target_profit_3_pct'] ?? 0) . '%',
                $r['tp_source'] ?? 'Standar Stochastic',
                '1:' . $r['risk_reward_ratio'],
                $r['action'],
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

    /**
     * Halaman Detail, Trading Plan Terkalibrasi, Backtesting & Adaptive Learning Stochastic Oscillator.
     */
    public function actionDetail(?string $symbol = null): string
    {
        $symbol = $symbol ?? Yii::$app->request->get('symbol');
        if (empty($symbol)) {
            throw new NotFoundHttpException("Parameter symbol saham diperlukan.");
        }
        $symbol = strtoupper(trim((string) $symbol));
        $stock = Stock::findOne(['symbol' => $symbol]);
        if ($stock === null) {
            throw new NotFoundHttpException("Saham {$symbol} tidak ditemukan di database.");
        }

        $request = Yii::$app->request;
        $timeframes = StochasticService::getTimeframes();
        $timeframe = (int) $request->get('timeframe', StochasticService::TIMEFRAME_1D);
        if (!isset($timeframes[$timeframe])) {
            $timeframe = StochasticService::TIMEFRAME_1D;
        }

        $learner = new \app\services\StochLearningService();
        $runLearn = (bool) $request->get('learn', false) || (bool) $request->get('optimize', false);
        $learnMode = (string) $request->get('learnMode', \app\services\StochLearningService::MODE_QUICK);
        $btLookback = (int) $request->get('btLookback', 300);
        $btFeePct = (float) $request->get('btFee', 0.30);
        $btSlippage = (float) $request->get('btSlippage', 0.10);

        $learningResult = null;
        if ($runLearn) {
            $learningResult = $learner->optimizeForStock($stock, $timeframe, [
                'mode'            => $learnMode,
                'lookbackCandles' => $btLookback,
                'feePct'          => $btFeePct,
                'slippagePct'     => $btSlippage,
                'source'          => \app\models\StochBacktestTrial::SOURCE_LEARNING,
            ]);
            if (!empty($learningResult['success']) && !empty($learningResult['best_profile'])) {
                $bp = $learningResult['best_profile'];
                Yii::$app->session->setFlash(
                    'success',
                    sprintf(
                        'Stochastic Learning selesai (%d pengujian dalam %.0f ms)! Setup terbaik %s (%s): %s, TP %s, Trend Guard %s, Bullish Bar %s — Net %+.2f%% (Kepastian %.1f%%).',
                        $learningResult['tested_count'],
                        $learningResult['elapsed_ms'],
                        $stock->symbol,
                        $timeframes[$timeframe] ?? "{$timeframe}H",
                        $bp->getSetupLabel(),
                        ucfirst($bp->tp_model),
                        $bp->trend_filter ? 'ON' : 'OFF',
                        $bp->candle_confirm ? 'ON' : 'OFF',
                        $bp->combined_net_return,
                        $bp->certainty_score
                    )
                );
            } elseif (!empty($learningResult['message'])) {
                Yii::$app->session->setFlash('warning', $learningResult['message']);
            }
        }

        $bestLearned = $learner->getBestSetup((int) $stock->id, $timeframe);
        $useDefault = (bool) $request->get('useDefault', false);
        $explicitSetup = $request->get('periodK') !== null || $request->get('smoothK') !== null || $request->get('periodD') !== null;
        $autoAppliedLearned = false;

        if ($bestLearned !== null && !$useDefault && ($runLearn || !$explicitSetup)) {
            $params = [
                'timeframe' => $timeframe,
                'periodK'   => (int) $bestLearned->period_k,
                'smoothK'   => (int) $bestLearned->smooth_k,
                'periodD'   => (int) $bestLearned->period_d,
                'lookback'  => (int) $request->get('lookback', 80),
            ];
            $btTpModel       = (string) $bestLearned->tp_model;
            $btTrendFilter   = (bool) $bestLearned->trend_filter;
            $btCandleConfirm = (bool) $bestLearned->candle_confirm;
            $autoAppliedLearned = true;
        } else {
            $params = [
                'timeframe' => $timeframe,
                'periodK'   => max(3, min(50, (int) $request->get('periodK', 14))),
                'smoothK'   => max(1, min(15, (int) $request->get('smoothK', 3))),
                'periodD'   => max(1, min(15, (int) $request->get('periodD', 3))),
                'lookback'  => (int) $request->get('lookback', 80),
            ];
            $btTpModel       = (string) $request->get('btTpModel', $timeframe === StochasticService::TIMEFRAME_1D ? 'standard' : 'adaptive');
            $btTrendFilter   = (bool) $request->get('btTrendFilter', 1);
            $btCandleConfirm = (bool) $request->get('btCandleConfirm', 1);
        }

        $runBacktest = (bool) $request->get('backtest', false) || ($runLearn && !empty($learningResult['success']));
        $backtestResult = null;
        $recordedProfile = null;

        if ($runBacktest) {
            $backtestService = new \app\services\StochasticBacktestService();
            $backtestResult = $backtestService->runStockBacktest($stock, [
                'timeframe'          => $timeframe,
                'periodK'            => $params['periodK'],
                'smoothK'            => $params['smoothK'],
                'periodD'            => $params['periodD'],
                'lookbackCandles'    => $btLookback,
                'feePct'             => $btFeePct,
                'slippagePct'        => $btSlippage,
                'trendFilter'        => $btTrendFilter,
                'candleConfirmation' => $btCandleConfirm,
                'tpModel'            => $btTpModel,
            ]);

            if (!$runLearn && !empty($backtestResult['success'])) {
                $recordedProfile = $learner->recordBacktestResult(
                    $stock,
                    $backtestResult,
                    \app\models\StochBacktestTrial::SOURCE_MANUAL,
                    true
                );
                $bestLearned = $learner->getBestSetup((int) $stock->id, $timeframe);
            } elseif ($runLearn && $bestLearned !== null) {
                $recordedProfile = $bestLearned;
            }
        }

        // Kalibrasi TP1 / TP2 / TP3 live dari memori Learning / hasil backtesting aktual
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

        $analyzeOpts = $params;
        $analyzeOpts['usedLearned'] = $autoAppliedLearned;
        if ($autoAppliedLearned || $runBacktest || ($bestLearned !== null && $bestLearned->tp_model === $btTpModel)) {
            $analyzeOpts['tpModel'] = $btTpModel;
            $analyzeOpts['learnedTpMeta'] = $liveTpMeta;
        }

        $analysis = $this->stochasticService->analyzeStock((int) $stock->id, $analyzeOpts);
        if ($analysis === null) {
            throw new NotFoundHttpException("Data historis tidak mencukupi untuk menganalisis {$symbol}.");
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
            'learningResult'     => $learningResult,
            'btLookback'         => $btLookback,
            'btTpModel'          => $btTpModel,
            'btTrendFilter'      => $btTrendFilter,
            'btCandleConfirm'    => $btCandleConfirm,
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
}
