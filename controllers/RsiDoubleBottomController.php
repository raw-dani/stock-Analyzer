<?php

declare(strict_types=1);

namespace app\controllers;

use app\services\RsiDoubleBottomService;
use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * Scanner RSI Strategy & Momentum Signal — TF 1D, 4H, 2H, 1H.
 * Memberikan rekomendasi Waktu Beli (Entry) dan Waktu Jual (Exit/Take Profit) yang tepat.
 */
final class RsiDoubleBottomController extends Controller
{
    /**
     * Halaman index — tampilkan hasil scan RSI Strategy.
     */
    public function actionIndex(
        ?int $timeframe = null,
        ?int $lookback = null,
        ?float $tolerance = null,
        ?int $rsiPeriod = null,
        ?float $maxRsi = null,
        ?string $statusFilter = 'all',
        ?int $minConf = 0,
        ?string $sortBy = 'confidence',
        ?int $minSeparation = null,
        ?int $maxSeparation = null,
        ?float $necklineMin = null
    ): string {
        $defaults = Yii::$app->params['rsiDefaults'] ?? [];
        $timeframe = $timeframe ?? self::TIMEFRAME_1D;

        $timeframes = self::getTimeframes();
        if (!isset($timeframes[$timeframe])) {
            $timeframe = self::TIMEFRAME_1D;
        }

        // Optimasi parameter default berbasis Timeframe (khususnya 2H swing precision)
        $defaultLookback = $timeframe === self::TIMEFRAME_2H ? 168 : ($defaults['lookback'] ?? 150);
        $defaultMinSep   = $timeframe === self::TIMEFRAME_2H ? 4 : ($timeframe === self::TIMEFRAME_4H ? 3 : ($timeframe === self::TIMEFRAME_1H ? 6 : ($defaults['minSeparation'] ?? 5)));
        $defaultMaxSep   = $timeframe === self::TIMEFRAME_2H ? 24 : ($timeframe === self::TIMEFRAME_4H ? 18 : ($timeframe === self::TIMEFRAME_1H ? 36 : ($defaults['maxSeparation'] ?? 30)));
        $defaultTol      = $timeframe === self::TIMEFRAME_2H ? 2.5 : ($defaults['tolerance'] ?? 3.0);
        $defaultNeckline = $timeframe === self::TIMEFRAME_2H ? 2.5 : ($defaults['necklineMin'] ?? 2.0);

        $lookback        = $lookback        ?? $defaultLookback;
        $tolerance       = $tolerance       ?? $defaultTol;
        $rsiPeriod       = $rsiPeriod       ?? ($defaults['rsiPeriod']       ?? 14);
        $maxRsi          = $maxRsi          ?? ($defaults['maxRsiForBottom'] ?? 40.0);
        $minSeparation   = $minSeparation   ?? (int) Yii::$app->request->get('minSeparation', $defaultMinSep);
        $maxSeparation   = $maxSeparation   ?? (int) Yii::$app->request->get('maxSeparation', $defaultMaxSep);
        $necklineMin     = $necklineMin     ?? (float) Yii::$app->request->get('necklineMin', $defaultNeckline);

        $logCat = $defaults['logCategory'] ?? 'app\services\rsidoublebottom';
        $useLearned = (bool) Yii::$app->request->get('useLearned', false);
        $learner = new \app\services\RsiLearningService();
        $learnedMap = $learner->getLearnedProfileMap($timeframe);
        $periodOverrides = $useLearned ? $learner->getLearnedPeriodMap($timeframe) : [];
        $tpOverrides = $useLearned ? $learner->getLearnedTpOverrideMap($timeframe) : [];

        Yii::info("RSI Strategy Scan: timeframe={$timeframe} lookback={$lookback} tolerance={$tolerance} period={$rsiPeriod} maxRsi={$maxRsi} useLearned=" . ($useLearned ? '1' : '0'), $logCat);

        $cache = Yii::$app->cache;
        $learnedHash = $useLearned ? md5(json_encode([$periodOverrides, $tpOverrides])) : '0';
        $args = [$timeframe, $lookback, $tolerance, $rsiPeriod, $maxRsi, $minSeparation, $maxSeparation, $necklineMin, $learnedHash];
        $cacheKey = \app\services\ScannerCacheService::buildCacheKey('rsi_scan', $args, $timeframe);
        $results = $cache ? $cache->get($cacheKey) : false;
        $fromCache = ($results !== false);

        if ($results === false) {
            $service = new RsiDoubleBottomService();
            try {
                $results = $service->scanAll($timeframe, $lookback, $tolerance, $rsiPeriod, $maxRsi, $minSeparation, $maxSeparation, $necklineMin, $periodOverrides, $tpOverrides);
            } catch (\InvalidArgumentException $e) {
                Yii::warning("RSI Strategy Scan: {$e->getMessage()}", $logCat);
                $lookback = $defaultLookback;
                $tolerance = $defaultTol;
                $rsiPeriod = $defaults['rsiPeriod'] ?? 14;
                $maxRsi = $defaults['maxRsiForBottom'] ?? 40.0;
                $minSeparation = $defaultMinSep;
                $maxSeparation = $defaultMaxSep;
                $necklineMin = $defaultNeckline;
                $results = $service->scanAll($timeframe, $lookback, $tolerance, $rsiPeriod, $maxRsi, $minSeparation, $maxSeparation, $necklineMin, $periodOverrides, $tpOverrides);
            }
            if ($cache) {
                $cache->set($cacheKey, $results, \app\services\ScannerCacheService::DEFAULT_TTL);
            }
        }

        $allResults = $results;

        // Enhanced Status / Signal Filter
        if ($statusFilter === 'buy') {
            $results = array_filter($results, fn ($r) => in_array($r['action'] ?? '', ['BUY_NOW', 'BUY_PULLBACK', 'MOMENTUM_BUY'], true));
        } elseif ($statusFilter === 'sell') {
            $results = array_filter($results, fn ($r) => in_array($r['action'] ?? '', ['SELL_NOW', 'TAKE_PROFIT'], true));
        } elseif ($statusFilter === 'bull_div') {
            $results = array_filter($results, fn ($r) => !empty($r['divergence']));
        } elseif ($statusFilter === 'bear_div') {
            $results = array_filter($results, fn ($r) => !empty($r['bearish_divergence']));
        } elseif ($statusFilter === 'oversold') {
            $results = array_filter($results, fn ($r) => ($r['current_rsi'] ?? 50) <= 35);
        } elseif ($statusFilter === 'overbought') {
            $results = array_filter($results, fn ($r) => ($r['current_rsi'] ?? 50) >= 65);
        } elseif ($statusFilter === 'volume_surge') {
            $results = array_filter($results, fn ($r) => !empty($r['volume_spike']));
        } elseif ($statusFilter === 'candle_reversal') {
            $results = array_filter($results, fn ($r) => !empty($r['candle_pattern']));
        } elseif ($statusFilter === 'fib_pocket') {
            $results = array_filter($results, fn ($r) => !empty($r['is_golden_pocket']));
        } elseif ($statusFilter === 'breakout') {
            $results = array_filter($results, fn ($r) => !empty($r['breakout']));
        } elseif ($statusFilter === 'shakeout') {
            $results = array_filter($results, fn ($r) => !empty($r['is_shakeout_low']) || ($r['signal_type'] ?? '') === 'BUY_SHAKEOUT_LOW');
        } elseif ($statusFilter === 'quick_3pct') {
            // Fitur Khusus 1H: Filter Quick Rebound (+3% Cepat)
            $results = array_filter($results, fn ($r) => !empty($r['is_quick_rebound']));
        } elseif ($statusFilter === 'high_conf') {
            $results = array_filter($results, fn ($r) => ($r['confidence'] ?? 0) >= 75);
        }

        if ($minConf > 0) {
            $results = array_filter($results, fn ($r) => ($r['confidence'] ?? 0) >= $minConf);
        }

        // Sorting
        if ($sortBy === 'quick_score') {
            usort($results, fn ($a, $b) => ($b['quick_rebound_score'] ?? 0) <=> ($a['quick_rebound_score'] ?? 0));
        } elseif ($sortBy === 'rr') {
            usort($results, fn ($a, $b) => ($b['risk_reward'] ?? 0) <=> ($a['risk_reward'] ?? 0));
        } elseif ($sortBy === 'upside') {
            usort($results, fn ($a, $b) => ($b['potential_upside'] ?? 0) <=> ($a['potential_upside'] ?? 0));
        } elseif ($sortBy === 'current_rsi') {
            usort($results, fn ($a, $b) => ($a['current_rsi'] ?? 0) <=> ($b['current_rsi'] ?? 0));
        } elseif ($sortBy === 'rsi_high') {
            usort($results, fn ($a, $b) => ($b['current_rsi'] ?? 0) <=> ($a['current_rsi'] ?? 0));
        } else {
            usort($results, fn ($a, $b) => ($b['confidence'] ?? 0) <=> ($a['confidence'] ?? 0));
        }

        Yii::info("RSI Strategy Scan: found " . count($results) . " items", $logCat);

        return $this->render('index', [
            'results'        => $results,
            'allResults'     => $allResults,
            'timeframe'      => $timeframe,
            'lookback'       => $lookback,
            'tolerance'      => $tolerance,
            'rsiPeriod'      => $rsiPeriod,
            'maxRsi'         => $maxRsi,
            'statusFilter'   => $statusFilter,
            'minConf'        => $minConf,
            'sortBy'         => $sortBy,
            'minSeparation'  => $minSeparation,
            'maxSeparation'  => $maxSeparation,
            'necklineMin'    => $necklineMin,
            'timeframes'     => $timeframes,
            'fromCache'      => $fromCache,
            'useLearned'     => $useLearned,
            'learnedMap'     => $learnedMap,
        ]);
    }

    /**
     * Halaman detail satu simbol — analisis teknikal RSI, divergensi, backtest, dan RSI Learning Optimizer.
     */
    public function actionDetail(string $symbol): string
    {
        $req = Yii::$app->request;
        $defaults = Yii::$app->params['rsiDefaults'] ?? [];
        $timeframe = (int) $req->get('timeframe', self::TIMEFRAME_1D);

        $timeframes = self::getTimeframes();
        if (!isset($timeframes[$timeframe])) {
            $timeframe = self::TIMEFRAME_1D;
        }

        // Optimasi parameter default berbasis Timeframe
        $defaultLookback = $timeframe === self::TIMEFRAME_2H ? 168 : ($defaults['lookback'] ?? 150);
        $defaultMinSep   = $timeframe === self::TIMEFRAME_2H ? 4 : ($timeframe === self::TIMEFRAME_4H ? 3 : ($timeframe === self::TIMEFRAME_1H ? 6 : ($defaults['minSeparation'] ?? 5)));
        $defaultMaxSep   = $timeframe === self::TIMEFRAME_2H ? 24 : ($timeframe === self::TIMEFRAME_4H ? 18 : ($timeframe === self::TIMEFRAME_1H ? 36 : ($defaults['maxSeparation'] ?? 30)));
        $defaultTol      = $timeframe === self::TIMEFRAME_2H ? 2.5 : ($defaults['tolerance'] ?? 3.0);
        $defaultNeckline = $timeframe === self::TIMEFRAME_2H ? 2.5 : ($defaults['necklineMin'] ?? 2.0);

        $stock = \app\models\Stock::find()->where(['symbol' => $symbol])->one();
        if ($stock === null) {
            throw new NotFoundHttpException("Stock {$symbol} not found.");
        }

        $learner = new \app\services\RsiLearningService();
        $runLearn = (bool) $req->get('learn', false);
        $learnMode = (string) $req->get('learnMode', \app\services\RsiLearningService::MODE_QUICK);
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
                'source'          => \app\models\RsiBacktestTrial::SOURCE_LEARNING,
            ]);
            if (!empty($learningResult['success']) && !empty($learningResult['best_profile'])) {
                $bp = $learningResult['best_profile'];
                Yii::$app->session->setFlash(
                    'success',
                    sprintf(
                        'Learning selesai (%d pengujian dalam %.0f ms)! Setup terbaik %s (%s): RSI(%d), TP %s, Trend Guard %s, Bullish Bar %s — Net %+.2f%% (Kepastian %.1f%%).',
                        $learningResult['tested_count'],
                        $learningResult['elapsed_ms'],
                        $stock->symbol,
                        $timeframes[$timeframe] ?? "{$timeframe}H",
                        $bp->rsi_period,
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
        $useDefaultParam = (bool) $req->get('useDefault', false);
        $explicitPeriod = $req->get('rsiPeriod');
        $autoAppliedLearned = false;

        // Terapkan setup terpelajari otomatis jika user tidak mengunci rsiPeriod secara manual (atau tepat setelah Auto-Learning)
        if ($bestLearned !== null && !$useDefaultParam && ($runLearn || $explicitPeriod === null || $explicitPeriod === '')) {
            $rsiPeriod = (int) $bestLearned->rsi_period;
            $btTpModel = (string) $bestLearned->tp_model;
            $btTrendFilter = (bool) $bestLearned->trend_filter;
            $btCandleConfirm = (bool) $bestLearned->candle_confirm;
            $autoAppliedLearned = true;
        } else {
            $rsiPeriod = (int) ($explicitPeriod ?: ($defaults['rsiPeriod'] ?? 14));
            $btTpModel = (string) $req->get('btTpModel', $timeframe === self::TIMEFRAME_1D ? 'standard' : 'adaptive');
            $btTrendFilter = (bool) $req->get('btTrendFilter', 1);
            $btCandleConfirm = (bool) $req->get('btCandleConfirm', 1);
        }

        $lookback      = (int) $req->get('lookback', $defaultLookback);
        $tolerance     = (float) $req->get('tolerance', $defaultTol);
        $maxRsi        = (float) $req->get('maxRsi', $defaults['maxRsiForBottom'] ?? 40.0);
        $statusFilter  = (string) $req->get('statusFilter', 'all');
        $sortBy        = (string) $req->get('sortBy', 'confidence');
        $minSeparation = (int) $req->get('minSeparation', $defaultMinSep);
        $maxSeparation = (int) $req->get('maxSeparation', $defaultMaxSep);
        $necklineMin   = (float) $req->get('necklineMin', $defaultNeckline);

        // Jalankan backtest terlebih dahulu agar kalibrasi TP berbasis MFE learning & backtest selalu mutakhir
        $runBacktest = (bool) $req->get('backtest', false) || ($runLearn && !empty($learningResult['success']));
        $backtestResult = null;
        $recordedProfile = null;
        if ($runBacktest) {
            $backtestService = new \app\services\RsiBacktestService();
            $backtestResult = $backtestService->runStockBacktest($stock, [
                'timeframe'          => $timeframe,
                'rsiPeriod'          => $rsiPeriod,
                'lookbackCandles'    => $btLookback,
                'feePct'             => $btFeePct,
                'slippagePct'        => $btSlippage,
                'trendFilter'        => $btTrendFilter,
                'candleConfirmation' => $btCandleConfirm,
                'tpModel'            => $btTpModel,
            ]);

            // Setiap backtest manual ikut melatih & memperbarui memori setup per saham+timeframe
            if (!$runLearn && !empty($backtestResult['success'])) {
                $recordedProfile = $learner->recordBacktestResult(
                    $stock,
                    $backtestResult,
                    \app\models\RsiBacktestTrial::SOURCE_MANUAL,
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

        $service = new RsiDoubleBottomService();
        try {
            $pattern = $service->detectPattern($stock->id, $timeframe, $lookback, $tolerance, $rsiPeriod, $maxRsi, $minSeparation, $maxSeparation, $necklineMin, true, $liveTpModel, $liveTpMeta);
        } catch (\InvalidArgumentException $e) {
            Yii::warning("RSI detail {$symbol}: {$e->getMessage()}", $defaults['logCategory'] ?? 'app\services\rsidoublebottom');
            $timeframe = self::TIMEFRAME_1D;
            $lookback = $defaultLookback;
            $tolerance = $defaultTol;
            $rsiPeriod = $defaults['rsiPeriod'] ?? 14;
            $maxRsi = $defaults['maxRsiForBottom'] ?? 40.0;
            $minSeparation = $defaultMinSep;
            $maxSeparation = $defaultMaxSep;
            $necklineMin = $defaultNeckline;
            $pattern = $service->detectPattern($stock->id, $timeframe, $lookback, $tolerance, $rsiPeriod, $maxRsi, $minSeparation, $maxSeparation, $necklineMin, true, $liveTpModel, $liveTpMeta);
        }

        $leaderboard = $learner->getLeaderboard((int) $stock->id, $timeframe, 15);
        $byPeriod = $learner->getBestByPeriod((int) $stock->id, $timeframe);
        $crossTfSummary = $learner->getCrossTimeframeSummary((int) $stock->id);

        return $this->render('detail', [
            'stock'              => $stock,
            'pattern'            => $pattern,
            'timeframe'          => $timeframe,
            'lookback'           => $lookback,
            'tolerance'          => $tolerance,
            'rsiPeriod'          => $rsiPeriod,
            'maxRsi'             => $maxRsi,
            'statusFilter'       => $statusFilter,
            'sortBy'             => $sortBy,
            'minSeparation'      => $minSeparation,
            'maxSeparation'      => $maxSeparation,
            'necklineMin'        => $necklineMin,
            'timeframes'         => $timeframes,
            'runBacktest'        => $runBacktest,
            'backtestResult'     => $backtestResult,
            'btLookback'         => $btLookback,
            'btTpModel'          => $btTpModel,
            'btTrendFilter'      => $btTrendFilter,
            'btCandleConfirm'    => $btCandleConfirm,
            'runLearn'           => $runLearn,
            'learnMode'          => $learnMode,
            'learningResult'     => $learningResult,
            'bestLearned'        => $bestLearned,
            'autoAppliedLearned' => $autoAppliedLearned,
            'recordedProfile'    => $recordedProfile,
            'leaderboard'        => $leaderboard,
            'byPeriod'           => $byPeriod,
            'crossTfSummary'     => $crossTfSummary,
        ]);
    }

    public const TIMEFRAME_1H = RsiDoubleBottomService::TIMEFRAME_1H;
    public const TIMEFRAME_2H = RsiDoubleBottomService::TIMEFRAME_2H;
    public const TIMEFRAME_4H = RsiDoubleBottomService::TIMEFRAME_4H;
    public const TIMEFRAME_1D = RsiDoubleBottomService::TIMEFRAME_1D;

    public static function getTimeframes(): array
    {
        return RsiDoubleBottomService::getTimeframes();
    }
}
