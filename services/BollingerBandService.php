<?php

declare(strict_types=1);

namespace app\services;

use app\models\DailyPrice;
use app\models\IntradayPrice;
use app\models\Stock;
use Yii;

/**
 * Service Analisis & Scanner Bollinger Bands Strategy.
 *
 * Mengidentifikasi posisi BELI dan JUAL yang presisi melalui:
 * - ⚡ Shakeout Low (Liquidity sweep di bawah Lower Band / Support yang ditarik balik cepat)
 * - Lower Band Bounce (Reversal pantulan dari batas oversold Lower Band)
 * - Bollinger Band Squeeze Breakout (Ledakan volatilitas setelah konsolidasi bandwidth sempit)
 * - Walking the Upper Band (Tren kenaikan sangat kuat / Momentum continuation)
 * - Upper Band Rejection / Overbought Climax (Titik Jual / Take Profit optimal)
 * - Middle Band Breakdown (SMA 20 breakdown / Cut Loss & Exit)
 *
 * Dilengkapi kalkulasi harga Entry, Stop Loss, Target Profit (TP1 & TP2), serta Risk/Reward Ratio.
 */
final class BollingerBandService
{
    public const TIMEFRAME_1D = 24;
    public const TIMEFRAME_4H = 4;
    public const TIMEFRAME_2H = 2;
    public const TIMEFRAME_1H = 1;

    // 3 Strategi Utama yang Dipisahkan Secara Eksplisit
    public const STRATEGY_MEAN_REVERSION     = 'MEAN_REVERSION';     // Strategi A: Buy the Dip (Lower Band Reclaim)
    public const STRATEGY_TREND_CONTINUATION = 'TREND_CONTINUATION'; // Strategi B: Buy the Trend (Middle Pullback / Upper Walking)
    public const STRATEGY_SQUEEZE_BREAKOUT   = 'SQUEEZE_BREAKOUT';   // Strategi C: Volatility Expansion (Squeeze Breakout)
    public const STRATEGY_LIQUIDITY_SWEEP    = 'LIQUIDITY_SWEEP';    // Fitur Prioritas: Shakeout Low Reversal

    // Sinyal Utama
    public const SIGNAL_SHAKEOUT_BUY     = 'SHAKEOUT_BUY';
    public const SIGNAL_LOWER_BOUNCE     = 'LOWER_BOUNCE';
    public const SIGNAL_TREND_BUY        = 'TREND_BUY';
    public const SIGNAL_SQUEEZE_BREAKOUT = 'SQUEEZE_BREAKOUT';
    public const SIGNAL_WALKING_UPPER    = 'WALKING_UPPER';
    public const SIGNAL_UPPER_REVERSAL   = 'UPPER_REVERSAL';
    public const SIGNAL_MIDDLE_BREAKDOWN = 'MIDDLE_BREAKDOWN';
    public const SIGNAL_LOWER_BREAKDOWN  = 'LOWER_BREAKDOWN';
    public const SIGNAL_NEUTRAL          = 'NEUTRAL';

    // Aksi Trading
    public const ACTION_BUY         = 'BUY';
    public const ACTION_STRONG_BUY  = 'STRONG_BUY';
    public const ACTION_SELL        = 'SELL';
    public const ACTION_TAKE_PROFIT = 'TAKE_PROFIT';
    public const ACTION_HOLD        = 'HOLD';
    public const ACTION_WATCH       = 'WATCH';

    private ?LiquiditySweepService $sweepService = null;

    public function __construct(?LiquiditySweepService $sweepService = null)
    {
        $this->sweepService = $sweepService ?? new LiquiditySweepService();
    }

    /**
     * Timeframes yang didukung.
     */
    public static function getTimeframes(): array
    {
        return [
            self::TIMEFRAME_1D => 'Daily (1 Hari)',
            self::TIMEFRAME_4H => '4 Jam (4H)',
            self::TIMEFRAME_2H => '2 Jam (2H)',
            self::TIMEFRAME_1H => '1 Jam (1H)',
        ];
    }

    public static function getTimeframeLabel(int $timeframe): string
    {
        return self::getTimeframes()[$timeframe] ?? ($timeframe === self::TIMEFRAME_1D ? 'Daily (1D)' : "{$timeframe}H");
    }

    /**
     * Daftar preset strategi untuk filter.
     */
    public static function getStrategyPresets(): array
    {
        return [
            'all' => 'Semua Saham & Kondisi',
            'buy_all' => 'Semua Sinyal Beli (Buy Signals)',
            'shakeout_low' => '⚡ Shakeout Low (Liquidity Sweep Engine)',
            'confirmed_sweep' => '🔥 Confirmed Sweep (Skor ≥ 70)',
            'quick_3pct' => '⚡ Quick +3% Rebound Candidate',
            'mean_reversion' => 'Strategi A: Mean Reversion (Buy the Dip)',
            'trend_continuation' => 'Strategi B: Trend Continuation (Buy the Trend)',
            'squeeze_breakout' => 'Strategi C: Bollinger Squeeze Breakout',
            'fib_pocket' => '🎯 Fib Golden Zone (50% - 61.8%)',
            'walking_upper' => 'Walking Upper Band (Trend Run)',
            'sell_all' => 'Sinyal Jual / Take Profit',
            'upper_reversal' => 'Upper Band Reversal (Take Profit Climax)',
            'middle_breakdown' => 'Breakdown Middle Band (Exit / Cut Loss)',
        ];
    }

    /**
     * Scan seluruh saham aktif berdasarkan strategi Bollinger Bands.
     *
     * @param array $options Filter options
     * @return array<int, array<string, mixed>>
     */
    public function scanAll(array $options = []): array
    {
        @ini_set('max_execution_time', '300');
        @set_time_limit(300);
        $strategy = $options['strategy'] ?? 'all';
        $minRr = (float) ($options['minRr'] ?? 0.0);
        $minConf = (int) ($options['minConf'] ?? 0);
        $exchange = $options['exchange'] ?? null;
        $sector = $options['sector'] ?? null;
        $symbolSearch = $options['symbol'] ?? null;
        $timeframe = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $period = max(5, min(50, (int) ($options['period'] ?? 20)));
        $multiplier = max(1.0, min(3.5, round((float) ($options['multiplier'] ?? 2.0), 2)));
        $lookback = (int) ($options['lookback'] ?? 80);
        $learnedOverrides = is_array($options['learnedOverrides'] ?? null) ? $options['learnedOverrides'] : [];

        $stockQuery = Stock::find()->where(['active' => true]);
        if (!empty($exchange)) {
            $stockQuery->andWhere(['exchange' => $exchange]);
        }
        if (!empty($sector)) {
            $stockQuery->andWhere(['sector' => $sector]);
        }
        if (!empty($symbolSearch)) {
            $stockQuery->andWhere(['like', 'symbol', $symbolSearch]);
        }

        /** @var Stock[] $stocks */
        $stocks = $stockQuery->orderBy(['symbol' => SORT_ASC])->all();
        $results = [];

        foreach ($stocks as $stock) {
            $sid = (int) $stock->id;
            $override = $learnedOverrides[$sid] ?? null;
            $stockPeriod = is_array($override) ? (int) ($override['bb_period'] ?? $period) : $period;
            $stockMult = is_array($override) ? (float) ($override['bb_multiplier'] ?? $multiplier) : $multiplier;
            $stockTpModel = is_array($override) ? ($override['tp_model'] ?? null) : null;
            $stockTpMeta = is_array($override) && is_array($override['tp_meta'] ?? null) ? $override['tp_meta'] : [];

            $analysis = $this->analyzeStock($sid, [
                'stock'              => $stock,
                'timeframe'          => $timeframe,
                'period'             => $stockPeriod,
                'multiplier'         => $stockMult,
                'lookback'           => $lookback,
                'tpModel'            => $stockTpModel,
                'learnedTpMeta'      => $stockTpMeta,
                'usedLearned'        => $override !== null,
                'includeChartSeries' => (bool) ($options['includeChartSeries'] ?? false),
            ]);

            if ($analysis === null) {
                continue;
            }

            // Filter berdasarkan strategi
            if (!$this->matchesStrategyFilter($analysis, $strategy)) {
                continue;
            }

            // Filter minimum Risk to Reward
            if ($minRr > 0.0 && ($analysis['rr_ratio'] ?? 0.0) < $minRr) {
                continue;
            }

            // Filter minimum Confidence
            if ($minConf > 0 && ($analysis['confidence_score'] ?? 0) < $minConf) {
                continue;
            }

            $results[] = $analysis;
        }

        return $results;
    }

    /**
     * Muat candle teragregasi session-aware & bebas noise untuk analisis maupun backtesting.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: bool}
     */
    public function getAnalysisCandles(int $stockId, int $timeframe = self::TIMEFRAME_1D, int $lookback = 300, int $minRequired = 32): array
    {
        return $this->loadCandles($stockId, $timeframe, $lookback, $minRequired);
    }

    /**
     * Analisis mendalam Bollinger Bands untuk 1 saham.
     *
     * @param int $stockId
     * @param array $options
     * @return array<string, mixed>|null
     */
    public function analyzeStock(int $stockId, array $options = []): ?array
    {
        $timeframe = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $period = max(5, min(50, (int) ($options['period'] ?? 20)));
        $multiplier = max(1.0, min(3.5, round((float) ($options['multiplier'] ?? 2.0), 2)));
        $lookback = (int) ($options['lookback'] ?? 80);
        $tpModel = isset($options['tpModel']) && $options['tpModel'] !== '' ? (string) $options['tpModel'] : null;
        $learnedTpMeta = is_array($options['learnedTpMeta'] ?? null) ? $options['learnedTpMeta'] : [];
        $usedLearned = !empty($options['usedLearned']);
        $includeChartSeries = (bool) ($options['includeChartSeries'] ?? true);

        $stock = ($options['stock'] ?? null) instanceof Stock ? $options['stock'] : Stock::findOne($stockId);
        if ($stock === null) {
            return null;
        }

        $minCandles = max($period + 25, 45);
        [$candles, $isFallback] = $this->loadCandles($stockId, $timeframe, $lookback + max($period, 50), $minCandles);

        if (count($candles) < $period + 5) {
            return null;
        }

        $closes = array_map(fn($c) => (float) $c['close'], $candles);
        $volumes = array_map(fn($c) => (int) $c['volume'], $candles);

        // Hitung Bollinger Bands & Moving Average Trend Context (EMA20 / SMA50)
        $bb = $this->calculateBollingerBands($closes, $period, $multiplier);
        $ema20Series = $this->calculateEma($closes, 20);
        $ma50Series = $this->calculateSma($closes, 50);

        $n = count($candles);
        $idx = $n - 1;

        $currCandle = $candles[$idx];
        $prevCandle = $candles[$idx - 1];

        $currClose = (float) $currCandle['close'];
        $currOpen  = (float) $currCandle['open'];
        $currHigh  = (float) $currCandle['high'];
        $currLow   = (float) $currCandle['low'];
        $currVol   = (int) $currCandle['volume'];

        $prevClose = (float) $prevCandle['close'];

        $currMiddle = $bb['middle'][$idx] ?? null;
        $currUpper  = $bb['upper'][$idx] ?? null;
        $currLower  = $bb['lower'][$idx] ?? null;
        $currBw     = $bb['bandwidth'][$idx] ?? null;
        $currPctB   = $bb['percent_b'][$idx] ?? null;

        $prevMiddle = $bb['middle'][$idx - 1] ?? null;
        $prevUpper  = $bb['upper'][$idx - 1] ?? null;
        $prevLower  = $bb['lower'][$idx - 1] ?? null;
        $prevPctB   = $bb['percent_b'][$idx - 1] ?? null;
        $prevBw     = $bb['bandwidth'][$idx - 1] ?? null;

        if ($currMiddle === null || $currUpper === null || $currLower === null) {
            return null;
        }

        $currEma20 = $ema20Series[$idx] ?? null;
        $currMa50  = $ma50Series[$idx] ?? null;
        $isAboveEma20 = ($currEma20 !== null) ? ($currClose >= $currEma20) : ($currClose >= $currMiddle);
        $isAboveMa50  = ($currMa50 !== null) ? ($currClose >= $currMa50) : ($currClose >= $currMiddle);

        if ($isAboveEma20 && $isAboveMa50) {
            $trendBias = 'STRONG_BULLISH';
        } elseif ($isAboveMa50 || $isAboveEma20) {
            $trendBias = 'BULLISH';
        } elseif (!$isAboveEma20 && !$isAboveMa50) {
            $trendBias = 'BEARISH';
        } else {
            $trendBias = 'NEUTRAL';
        }

        // Hitung RVOL (Relative Volume terhadap SMA 20 Volume sebelum bar terkini)
        $volSlice = array_slice($volumes, max(0, $idx - 20), 20);
        $avgVol20 = count($volSlice) > 0 ? max(1.0, array_sum($volSlice) / count($volSlice)) : 1.0;
        $rvol = round($currVol / $avgVol20, 2);

        // Hitung RSI 14
        $rsiSeries = $this->calculateRsi($closes, 14);
        $currRsi = $rsiSeries[$idx] ?? 50.0;

        // Hitung ATR 14
        $atr = $this->calculateAtr($candles, 14);

        // Fibonacci Retracement & Golden Pocket (45 candle terakhir)
        $fib = $this->calculateFibContext($candles, $currClose);

        // Deteksi Pola Candlestick sederhana (Hammer, Engulfing, Shooting Star, Doji)
        $candlePattern = $this->detectCandlePattern($currCandle, $prevCandle);

        // Deteksi apakah sedang dalam kondisi Squeeze
        $isSqueeze = ($currBw !== null && $currBw <= 8.0);

        // Jalankan Dedicated Liquidity Sweep Engine
        $sweepAnalysis = $this->sweepService->analyzeCandles($candles, (float) $currLower);

        // Tentukan Sinyal & Rencana Trading dengan 3 Strategi Terpisah + Liquidity Sweep Engine
        $signalData = $this->evaluateSignal(
            $currCandle,
            $prevCandle,
            $currUpper,
            $currMiddle,
            $currLower,
            $currPctB,
            $currBw,
            $prevUpper,
            $prevMiddle,
            $prevLower,
            $prevPctB,
            $prevBw,
            $rvol,
            $currRsi,
            $candlePattern,
            $atr,
            $closes,
            $sweepAnalysis
        );

        $action = $signalData['action'];
        $signal = $signalData['signal'];
        $isShakeoutLow = $signalData['is_shakeout_low'] ?? false;
        $shakeoutUndercutPct = $signalData['shakeout_undercut_pct'] ?? 0.0;

        // Kalkulasi Rencana Trading: Entry, Stop Loss, Target TP1, TP2 & TP3 (terkalibrasi Learning + MFE)
        $plan = $this->calculateTradePlan(
            $currClose,
            $currLow,
            $currHigh,
            $currMiddle,
            $currUpper,
            $currLower,
            $atr,
            $action,
            $signal,
            $isShakeoutLow,
            $tpModel,
            $learnedTpMeta
        );

        // Skor Kepercayaan (Confidence 0-99%) selaras RSI & SynthesisService
        $confidence = $this->calculateConfidence(
            $action,
            $signal,
            $rvol,
            $isAboveEma20,
            $isAboveMa50,
            $candlePattern['signal'] ?? 'NEUTRAL',
            (int) ($sweepAnalysis['score'] ?? 0),
            $currRsi,
            $fib['is_golden_pocket'],
            (float) $plan['rr_ratio']
        );

        // Quick +3% Intraday Rebound Candidate (seperti fitur RSI Quick +3%)
        $quickData = $this->evaluateQuickRebound(
            $currClose,
            $currUpper,
            $currMiddle,
            $action,
            $signal,
            $rvol,
            $currRsi,
            $candlePattern['signal'] ?? 'NEUTRAL',
            $isShakeoutLow,
            $isAboveEma20,
            $fib['is_golden_pocket']
        );

        // Rekomendasi "Kapan Beli & Kapan Jual" eksplisit
        $timingAdvice = $this->buildTimingAdvice(
            $action,
            $signal,
            $plan,
            $currClose,
            $currMiddle,
            $currUpper,
            $currLower,
            $currPctB,
            $currBw,
            $isShakeoutLow,
            $shakeoutUndercutPct,
            $rvol,
            $currRsi,
            $candlePattern
        );

        // Checklist 6-Point Validasi
        $checklist = $this->buildChecklist(
            $currClose,
            $currUpper,
            $currMiddle,
            $currLower,
            $currPctB,
            $rvol,
            $currRsi,
            $isShakeoutLow,
            $plan['rr_ratio']
        );

        // Siapkan array data historis untuk chart ECharts (hanya bila diperlukan oleh halaman detail)
        if ($includeChartSeries) {
            $displayCandles = array_slice($candles, -$lookback);
            $displayDates = array_column($displayCandles, 'date');
            $displayUpper = array_slice($bb['upper'], -$lookback);
            $displayMiddle = array_slice($bb['middle'], -$lookback);
            $displayLower = array_slice($bb['lower'], -$lookback);
            $displayBw = array_slice($bb['bandwidth'], -$lookback);
            $displayPctB = array_slice($bb['percent_b'], -$lookback);
            $displayRsi = array_slice($rsiSeries, -$lookback);
            $displayEma20 = array_slice($ema20Series, -$lookback);
            $displayMa50 = array_slice($ma50Series, -$lookback);
        } else {
            $displayCandles = [];
            $displayDates = [];
            $displayUpper = [];
            $displayMiddle = [];
            $displayLower = [];
            $displayBw = [];
            $displayPctB = [];
            $displayRsi = [];
            $displayEma20 = [];
            $displayMa50 = [];
        }

        $priceChangePct = $prevClose > 0 ? round((($currClose - $prevClose) / $prevClose) * 100, 2) : 0.0;

        return [
            'stock_id' => $stock->id,
            'symbol' => $stock->symbol,
            'name' => $stock->name,
            'exchange' => $stock->exchange,
            'sector' => $stock->sector,
            'date' => $currCandle['date'],
            'timeframe' => $timeframe,
            'period' => $period,
            'multiplier' => $multiplier,
            'used_learned' => $usedLearned,
            'price' => $currClose,
            'price_change_pct' => $priceChangePct,
            'upper_band' => round($currUpper, 2),
            'middle_band' => round($currMiddle, 2),
            'lower_band' => round($currLower, 2),
            'bandwidth' => round($currBw ?? 0.0, 2),
            'percent_b' => round($currPctB ?? 0.0, 2),
            'is_squeeze' => $isSqueeze,
            'rvol' => $rvol,
            'volume' => $currVol,
            'avg_volume' => (int) round($avgVol20),
            'rsi' => round($currRsi, 1),
            'atr' => round($atr, 2),
            'candle_pattern' => $candlePattern['name'] ?? null,
            'candle_signal' => $candlePattern['signal'] ?? 'NEUTRAL',

            // Multi-Strategy Trend & Fibonacci Enhancements (RSI-Parity)
            'ema20' => $currEma20 !== null ? round($currEma20, 2) : null,
            'ma50' => $currMa50 !== null ? round($currMa50, 2) : null,
            'is_above_ema20' => $isAboveEma20,
            'is_above_ma50' => $isAboveMa50,
            'trend_bias' => $trendBias,
            'swing_high' => $fib['swing_high'],
            'swing_low' => $fib['swing_low'],
            'fib382' => $fib['fib382'],
            'fib50' => $fib['fib50'],
            'fib618' => $fib['fib618'],
            'is_golden_pocket' => $fib['is_golden_pocket'],
            'is_quick_rebound' => $quickData['is_quick_rebound'],
            'quick_rebound_score' => $quickData['quick_rebound_score'],
            'quick_target_price' => $quickData['quick_target_price'],
            'quick_tight_sl' => $quickData['quick_tight_sl'],

            // Sinyal, Shakeout & Strategi
            'signal' => $signal,
            'action' => $action,
            'confidence' => $confidence,
            'confidence_score' => $confidence,
            'strategy_type' => $signalData['strategy_type'] ?? self::STRATEGY_MEAN_REVERSION,
            'is_shakeout_low' => $isShakeoutLow,
            'shakeout_undercut_pct' => $shakeoutUndercutPct,
            'sweep_score' => $sweepAnalysis['score'] ?? 0,
            'sweep_status' => $sweepAnalysis['status'] ?? 'NONE',
            'sweep_status_label' => $sweepAnalysis['statusLabel'] ?? 'Tidak Ada Sweep',
            'sweep_badge' => $sweepAnalysis['statusBadge'] ?? null,
            'sweep_analysis' => $sweepAnalysis,
            'strategy_name' => $signalData['strategy_name'],
            'strategy_badge' => $signalData['strategy_badge'],
            'description' => $signalData['description'],

            // Rencana Trading
            'entry_price' => $plan['entry_price'],
            'entry_range' => $plan['entry_range'],
            'stop_loss' => $plan['stop_loss'],
            'stop_loss_pct' => $plan['stop_loss_pct'],
            'target_1' => $plan['target_1'],
            'target_1_pct' => $plan['target_1_pct'],
            'target_2' => $plan['target_2'],
            'target_2_pct' => $plan['target_2_pct'],
            'target_3' => $plan['target_3'],
            'target_3_pct' => $plan['target_3_pct'],
            'tp_model' => $plan['tp_model'],
            'tp_calibrated' => $plan['tp_calibrated'],
            'tp_source' => $plan['tp_source'],
            'rr_ratio' => $plan['rr_ratio'],

            // Timing Kapan Beli & Kapan Jual
            'timing' => $timingAdvice,
            'checklist' => $checklist,

            // Data untuk ECharts
            'candles' => $displayCandles,
            'dates' => $displayDates,
            'upper_series' => $displayUpper,
            'middle_series' => $displayMiddle,
            'lower_series' => $displayLower,
            'bw_series' => $displayBw,
            'pct_b_series' => $displayPctB,
            'rsi_series' => $displayRsi,
            'ema20_series' => $displayEma20,
            'ma50_series' => $displayMa50,
            'is_fallback' => $isFallback,
        ];
    }

    /**
     * Evaluasi sinyal Bollinger Bands dengan memisahkan 3 Strategi Utama:
     * - Strategi A: Mean Reversion (Buy the Dip)
     * - Strategi B: Trend Continuation (Buy the Trend)
     * - Strategi C: Bollinger Squeeze Breakout (Volatility Expansion)
     * Ditambah Fitur Prioritas: Shakeout Low (Liquidity Sweep Engine) & Hard Gate Breakdown.
     */
    private function evaluateSignal(
        array $currCandle,
        array $prevCandle,
        float $upper,
        float $middle,
        float $lower,
        ?float $pctB,
        ?float $bw,
        float $prevUpper,
        float $prevMiddle,
        float $prevLower,
        ?float $prevPctB,
        ?float $prevBw,
        float $rvol,
        float $rsi,
        array $candlePattern,
        float $atr,
        array $closes = [],
        array $sweepAnalysis = []
    ): array {
        $currClose = (float) $currCandle['close'];
        $currOpen  = (float) $currCandle['open'];
        $currHigh  = (float) $currCandle['high'];
        $currLow   = (float) $currCandle['low'];

        $prevClose = (float) $prevCandle['close'];
        $prevOpen  = (float) $prevCandle['open'];
        $prevLow   = (float) $prevCandle['low'];

        // Cek Slope SMA 20 (Middle Band) & Trend Structure
        $smaSlope = $middle - $prevMiddle;
        $isSmaUp = $smaSlope > 0.0001;

        // Cek EMA 20 vs EMA 50 jika closes tersedia
        $isEmaBullish = false;
        if (count($closes) >= 50) {
            $ema20 = $this->calculateEma($closes, 20);
            $ema50 = $this->calculateEma($closes, 50);
            $currEma20 = end($ema20);
            $currEma50 = end($ema50);
            $isEmaBullish = ($currEma20 !== false && $currEma50 !== false && $currEma20 > $currEma50);
        }

        // =============================================================
        // HARD GATE: Breakdown Support / Lower Band Tanpa Reclaim
        // =============================================================
        $sweepStatus = $sweepAnalysis['status'] ?? LiquiditySweepService::STATUS_NONE;
        $sweepScore = (int) ($sweepAnalysis['score'] ?? 0);
        $isConfirmedSweep = in_array($sweepStatus, [
            LiquiditySweepService::STATUS_CONFIRMED_SWEEP,
            LiquiditySweepService::STATUS_HIGH_QUALITY_SWEEP,
        ], true);

        // Jika breakdown terdeteksi oleh sweep engine atau close di bawah lower band tanpa reclaim
        if ($sweepStatus === LiquiditySweepService::STATUS_BREAKDOWN || ($currClose < $lower && $currClose <= $currOpen && !$isConfirmedSweep)) {
            return [
                'strategy_type' => self::STRATEGY_MEAN_REVERSION,
                'signal' => self::SIGNAL_LOWER_BREAKDOWN,
                'action' => self::ACTION_SELL,
                'is_shakeout_low' => false,
                'shakeout_undercut_pct' => 0.0,
                'strategy_name' => 'Breakdown Support / Lower Band (Bearish Dump)',
                'strategy_badge' => 'dark',
                'description' => "Harga breakdown menembus support/Lower Band tanpa reclaim ($currClose < $lower). " .
                    ($sweepAnalysis['hardGateReason'] ?? "Tekanan jual kuat mendominasi, dilarang buy the dip sebelum reclaim terkonfirmasi."),
            ];
        }

        // Jika Low menembus support tapi close masih di bawah support (Pending Reclaim)
        if ($sweepStatus === LiquiditySweepService::STATUS_PENDING_RECLAIM) {
            return [
                'strategy_type' => self::STRATEGY_LIQUIDITY_SWEEP,
                'signal' => self::SIGNAL_NEUTRAL,
                'action' => self::ACTION_WATCH,
                'is_shakeout_low' => false,
                'shakeout_undercut_pct' => (float) ($sweepAnalysis['penetrationPct'] ?? 0.0),
                'strategy_name' => 'Pending Reclaim (Menunggu Konfirmasi Sweep)',
                'strategy_badge' => 'secondary',
                'description' => "Harga sempat menusuk support reference ({$sweepAnalysis['referenceType']}) namun candle penutupan belum berhasil reclaim di atas support. Tunggu candle hijau reclaim sebelum entry.",
            ];
        }

        // =============================================================
        // FITUR PRIORITAS TERTINGGI: SHAKEOUT LOW (Liquidity Sweep Engine)
        // =============================================================
        if ($isConfirmedSweep || ($sweepScore >= 70 && !empty($sweepAnalysis['isSweep']))) {
            $refType = $sweepAnalysis['referenceType'] ?? 'Support Zone';
            $penPct = $sweepAnalysis['penetrationPct'] ?? 0.0;
            return [
                'strategy_type' => self::STRATEGY_LIQUIDITY_SWEEP,
                'signal' => self::SIGNAL_SHAKEOUT_BUY,
                'action' => self::ACTION_STRONG_BUY,
                'is_shakeout_low' => true,
                'shakeout_undercut_pct' => $penPct,
                'strategy_name' => "⚡ Shakeout Low ({$sweepAnalysis['statusLabel']})",
                'strategy_badge' => 'warning text-dark',
                'description' => "Terjadi liquidity sweep berkualitas tinggi (Skor: {$sweepScore}/100) pada {$refType}. " .
                    "Harga sempat menusuk {$penPct}% lalu di-reclaim cepat (Lower Wick: " . round(($sweepAnalysis['lowerWickRatio'] ?? 0) * 100, 1) . "%). " .
                    "Penyerapan volume terkonfirmasi (RVOL {$rvol}x). Peluang entry terbaik dengan risiko terukur.",
            ];
        }

        // =============================================================
        // STRATEGI C: BOLLINGER SQUEEZE BREAKOUT (Volatility Expansion)
        // =============================================================
        // Kriteria:
        // 1. Bandwidth rendah (<= 9.0%)
        // 2. Volume mulai meningkat (RVOL >= 1.2x)
        // 3. Close breakout menembus Upper Band atau Middle Band dengan candle hijau
        // =============================================================
        $wasSqueezed = ($prevBw !== null && $prevBw <= 9.0) || ($bw !== null && $bw <= 9.0);
        $crossedAboveUpper = ($prevClose <= $prevUpper && $currClose > $upper);
        $crossedAboveMiddle = ($prevClose <= $prevMiddle && $currClose > $middle);

        if ($wasSqueezed && $crossedAboveUpper && $currClose > $currOpen && $rvol >= 1.2 && $rsi >= 50.0) {
            return [
                'strategy_type' => self::STRATEGY_SQUEEZE_BREAKOUT,
                'signal' => self::SIGNAL_SQUEEZE_BREAKOUT,
                'action' => self::ACTION_STRONG_BUY,
                'is_shakeout_low' => false,
                'shakeout_undercut_pct' => 0.0,
                'strategy_name' => 'Strategi C: Squeeze Breakout Upper Band',
                'strategy_badge' => 'primary',
                'description' => "Harga meledak breakout keluar dari fase konsolidasi sempit (BandWidth " . round($bw ?? 0, 1) . "%). " .
                    "Close menembus Upper Band ($currClose > $upper) dengan konfirmasi volume (RVOL {$rvol}x) dan RSI bullish ($rsi). Fase awal ekspansi tren impulsif.",
            ];
        }

        if ($wasSqueezed && $crossedAboveMiddle && $currClose > $currOpen && $rvol >= 1.15) {
            return [
                'strategy_type' => self::STRATEGY_SQUEEZE_BREAKOUT,
                'signal' => self::SIGNAL_SQUEEZE_BREAKOUT,
                'action' => self::ACTION_BUY,
                'is_shakeout_low' => false,
                'shakeout_undercut_pct' => 0.0,
                'strategy_name' => 'Strategi C: Squeeze Early Breakout (Cross Middle)',
                'strategy_badge' => 'primary',
                'description' => "Breakout awal fase squeeze: harga menembus Middle Band (SMA 20) dari dasar konsolidasi sempit (BW " . round($bw ?? 0, 1) . "%). RVOL {$rvol}x mengonfirmasi akumulasi baru.",
            ];
        }

        // =============================================================
        // STRATEGI B: TREND CONTINUATION STRATEGY (Buy the Trend)
        // =============================================================
        // Kriteria:
        // - Close di atas Middle Band ($currClose > $middle)
        // - SMA 20 memiliki slope positif ($isSmaUp)
        // - EMA 20 > EMA 50 ($isEmaBullish) atau RSI > 50
        // - Bandwidth mulai meningkat
        // - Entry terbaik: Pullback menuju Middle Band / area EMA 20 dengan candle bullish
        // =============================================================
        $isPullbackToMiddle = ($currLow <= $middle * 1.015 && $currClose >= $middle);
        $isBullishCandle = ($currClose > $currOpen) || (($candlePattern['signal'] ?? '') === 'BULLISH');

        if ($currClose >= $middle && $isSmaUp && $rsi >= 50.0 && $rsi <= 68.0 && $isPullbackToMiddle && $isBullishCandle) {
            return [
                'strategy_type' => self::STRATEGY_TREND_CONTINUATION,
                'signal' => self::SIGNAL_TREND_BUY,
                'action' => self::ACTION_BUY,
                'is_shakeout_low' => false,
                'shakeout_undercut_pct' => 0.0,
                'strategy_name' => 'Strategi B: Trend Pullback to Middle Band',
                'strategy_badge' => 'success',
                'description' => "Saham dalam uptrend kuat (SMA 20 slope naik, RSI " . round($rsi, 1) . " > 50). " .
                    "Terjadi pullback teratur ke garis Middle Band ($middle) lalu memantul dengan candle konfirmasi bullish. Entry momentum tren berisiko rendah.",
            ];
        }

        // Walking the Upper Band: Trend run sangat kuat
        if ($currClose >= $upper * 0.985 && $currClose > $currOpen && $rsi >= 58.0 && $rsi <= 75.0 && $isSmaUp) {
            return [
                'strategy_type' => self::STRATEGY_TREND_CONTINUATION,
                'signal' => self::SIGNAL_WALKING_UPPER,
                'action' => self::ACTION_HOLD,
                'is_shakeout_low' => false,
                'shakeout_undercut_pct' => 0.0,
                'strategy_name' => 'Strategi B: Walking the Upper Band',
                'strategy_badge' => 'info text-dark',
                'description' => "Harga merambat di sepanjang batas Upper Band dalam tren naik impulsif. Jangan terburu-buru SELL saat menyentuh Upper Band—ini tanda kekuatan tren. Pertahankan (Hold) dengan trailing stop di Middle Band.",
            ];
        }

        // =============================================================
        // STRATEGI A: MEAN REVERSION STRATEGY (Buy the Dip)
        // =============================================================
        // Kriteria BUY:
        // 1. Harga menyentuh atau menembus Lower Band (%B <= 0.20 atau Low <= Lower Band).
        // 2. Harga kembali close di atas Lower Band ($currClose >= $lower).
        // 3. RSI mulai naik atau oversold reversal (RSI <= 48).
        // 4. Volume selling mulai melemah atau ada absorption candle.
        // 5. Tidak sedang berada dalam strong downtrend (hindari falling knife).
        // 6. Ada konfirmasi bullish candle.
        // Target: TP1 Middle Band, TP2 Upper Band.
        // =============================================================
        $touchedLower = ($currLow <= $lower * 1.015);
        $reclaimedLower = ($currClose >= $lower);
        $isNotStrongDowntrend = ($currClose >= $lower * 0.98); // Tidak crash ekstrem di luar band

        if ($touchedLower && $reclaimedLower && $isBullishCandle && $rsi <= 48.0 && $isNotStrongDowntrend) {
            return [
                'strategy_type' => self::STRATEGY_MEAN_REVERSION,
                'signal' => self::SIGNAL_LOWER_BOUNCE,
                'action' => self::ACTION_BUY,
                'is_shakeout_low' => false,
                'shakeout_undercut_pct' => 0.0,
                'strategy_name' => 'Strategi A: Mean Reversion (Buy the Dip)',
                'strategy_badge' => 'success',
                'description' => "Harga menyentuh batas Lower Band oversold ($lower, RSI " . round($rsi, 1) . ") lalu berhasil reclaim ditutup di atas Lower Band ($currClose) dengan candle bullish. " .
                    "Target TP1 di Middle Band ($middle) dan TP2 di Upper Band ($upper).",
            ];
        }

        // =============================================================
        // EXIT & TAKE PROFIT CONDITIONS
        // =============================================================
        // Upper Band Rejection / Overbought Climax
        $upperRejection = ($currHigh >= $upper && $currClose < $upper);
        $isBearishCandle = ($currClose < $currOpen) || (($candlePattern['signal'] ?? '') === 'BEARISH');

        if (($upperRejection || ($pctB !== null && $pctB >= 0.98)) && ($isBearishCandle || $rsi >= 70.0)) {
            return [
                'strategy_type' => self::STRATEGY_TREND_CONTINUATION,
                'signal' => self::SIGNAL_UPPER_REVERSAL,
                'action' => self::ACTION_TAKE_PROFIT,
                'is_shakeout_low' => false,
                'shakeout_undercut_pct' => 0.0,
                'strategy_name' => 'Upper Band Rejection (Take Profit Climax)',
                'strategy_badge' => 'danger',
                'description' => "Harga mengalami penolakan tajam di Upper Band dalam kondisi jenuh beli (Overbought, RSI " . round($rsi, 1) . "). Ambil keuntungan bertahap (Partial Take Profit) 50%-70% posisi.",
            ];
        }

        // Middle Band Breakdown (Loss of Trend Support)
        if ($prevClose >= $prevMiddle && $currClose < $middle * 0.995) {
            return [
                'strategy_type' => self::STRATEGY_TREND_CONTINUATION,
                'signal' => self::SIGNAL_MIDDLE_BREAKDOWN,
                'action' => self::ACTION_SELL,
                'is_shakeout_low' => false,
                'shakeout_undercut_pct' => 0.0,
                'strategy_name' => 'Middle Band Breakdown (Trailing Stop / Exit)',
                'strategy_badge' => 'danger',
                'description' => "Harga kehilangan support tren dan jebol di bawah Middle Band (SMA 20). Eksekusi exit penuh atau trailing stop untuk melindungi modal.",
            ];
        }

        // Kondisi Konsolidasi / Netral
        return [
            'strategy_type' => self::STRATEGY_MEAN_REVERSION,
            'signal' => self::SIGNAL_NEUTRAL,
            'action' => self::ACTION_WATCH,
            'is_shakeout_low' => false,
            'shakeout_undercut_pct' => 0.0,
            'strategy_name' => 'Konsolidasi Dalam Band',
            'strategy_badge' => 'secondary',
            'description' => "Harga bergerak wajar di dalam Bollinger Bands (%B " . round($pctB ?? 0.5, 2) . "). Tunggu setup pengujian Lower Band (Mean Reversion), pullback SMA 20 (Trend Buy), atau Squeeze Breakout.",
        ];
    }

    /**
     * Hitung level Fibonacci Retracement & Golden Pocket 50% - 61.8% dalam 45 candle terakhir.
     *
     * @return array{swing_high: float, swing_low: float, fib382: float, fib50: float, fib618: float, is_golden_pocket: bool}
     */
    private function calculateFibContext(array $candles, float $close): array
    {
        $slice = array_slice($candles, -45);
        $swingHigh = $close;
        $swingLow = $close;
        foreach ($slice as $c) {
            $swingHigh = max($swingHigh, (float) $c['high']);
            $swingLow  = min($swingLow, (float) $c['low']);
        }
        $diff = max(0.01, $swingHigh - $swingLow);
        $fib382 = round($swingHigh - (0.382 * $diff), 2);
        $fib50  = round($swingHigh - (0.500 * $diff), 2);
        $fib618 = round($swingHigh - (0.618 * $diff), 2);
        $isGoldenPocket = ($close <= ($fib382 * 1.01) && $close >= ($fib618 * 0.985));

        return [
            'swing_high'       => round($swingHigh, 2),
            'swing_low'        => round($swingLow, 2),
            'fib382'           => $fib382,
            'fib50'            => $fib50,
            'fib618'           => $fib618,
            'is_golden_pocket' => $isGoldenPocket,
        ];
    }

    /**
     * Hitung Skor Kepercayaan Sinyal (0-99%) selaras dengan RSI & StockStrategySynthesisService.
     */
    private function calculateConfidence(
        string $action,
        string $signal,
        float $rvol,
        bool $isAboveEma20,
        bool $isAboveMa50,
        string $candleSignal,
        int $sweepScore,
        float $rsi,
        bool $isGoldenPocket,
        float $rrRatio
    ): int {
        $score = match ($action) {
            self::ACTION_STRONG_BUY => 72,
            self::ACTION_BUY        => 64,
            self::ACTION_HOLD       => 56,
            self::ACTION_TAKE_PROFIT, self::ACTION_SELL => 32,
            default                 => 48,
        };

        if ($signal === self::SIGNAL_SHAKEOUT_BUY) {
            $score += ($sweepScore >= 75 ? 10 : 6);
        } elseif ($signal === self::SIGNAL_SQUEEZE_BREAKOUT) {
            $score += 7;
        }

        if ($isAboveMa50) {
            $score += 6;
        } elseif ($isAboveEma20) {
            $score += 3;
        }

        if ($rvol >= 1.5) {
            $score += 6;
        } elseif ($rvol >= 1.1) {
            $score += 3;
        }

        if ($candleSignal === 'BULLISH' && in_array($action, [self::ACTION_BUY, self::ACTION_STRONG_BUY, self::ACTION_HOLD], true)) {
            $score += 5;
        } elseif ($candleSignal === 'BEARISH' && in_array($action, [self::ACTION_SELL, self::ACTION_TAKE_PROFIT], true)) {
            $score -= 6;
        }

        if ($isGoldenPocket && in_array($action, [self::ACTION_BUY, self::ACTION_STRONG_BUY], true)) {
            $score += 5;
        }
        if ($rrRatio >= 2.0) {
            $score += 5;
        } elseif ($rrRatio >= 1.5) {
            $score += 3;
        }
        if ($rsi >= 30.0 && $rsi <= 62.0 && in_array($action, [self::ACTION_BUY, self::ACTION_STRONG_BUY], true)) {
            $score += 3;
        }

        return max(15, min(99, $score));
    }

    /**
     * Identifikasi kandidat Quick +3% Intraday Rebound dengan ruang kenaikan memadai ke Middle/Upper Band.
     *
     * @return array{is_quick_rebound: bool, quick_rebound_score: int, quick_target_price: float|null, quick_tight_sl: float|null}
     */
    private function evaluateQuickRebound(
        float $close,
        float $upper,
        float $middle,
        string $action,
        string $signal,
        float $rvol,
        float $rsi,
        string $candleSignal,
        bool $isShakeoutLow,
        bool $isAboveEma20,
        bool $isGoldenPocket
    ): array {
        $targetRef = ($close < $middle * 0.985) ? $middle : $upper;
        $roomPct = $close > 0.0 ? (($targetRef - $close) / $close) * 100.0 : 0.0;

        $isCandidateAction = in_array($action, [self::ACTION_BUY, self::ACTION_STRONG_BUY], true)
            || ($isShakeoutLow || $signal === self::SIGNAL_LOWER_BOUNCE || $signal === self::SIGNAL_SQUEEZE_BREAKOUT);

        if (!$isCandidateAction || $roomPct < 2.2) {
            return [
                'is_quick_rebound'    => false,
                'quick_rebound_score' => 0,
                'quick_target_price'  => null,
                'quick_tight_sl'      => null,
            ];
        }

        $quickScore = 58;
        if ($roomPct >= 3.2) $quickScore += 14;
        if ($rvol >= 1.2) $quickScore += 8;
        if ($candleSignal === 'BULLISH') $quickScore += 8;
        if ($isShakeoutLow) $quickScore += 8;
        if ($isAboveEma20 || $isGoldenPocket || $rsi <= 42.0) $quickScore += 4;
        $quickScore = min(99, $quickScore);

        return [
            'is_quick_rebound'    => ($quickScore >= 72),
            'quick_rebound_score' => $quickScore,
            'quick_target_price'  => round($close * 1.03, 2),
            'quick_tight_sl'      => round($close * 0.988, 2),
        ];
    }

    /**
     * Hitung Trade Plan: Titik Entry, Stop Loss, TP1, TP2, TP3 (terkalibrasi Learning + MFE), & Risk/Reward.
     */
    private function calculateTradePlan(
        float $close,
        float $low,
        float $high,
        float $middle,
        float $upper,
        float $lower,
        float $atr,
        string $action,
        string $signal,
        bool $isShakeoutLow,
        ?string $tpModel = null,
        array $learnedTpMeta = []
    ): array {
        $entryPrice = $close;
        $bufferAtr = max($atr * 0.5, $close * 0.01);
        $tpCalibrated = false;
        $tpSource = 'Standar Bollinger Band / R-Ratio';
        $usedTpModel = $tpModel;

        if ($action === self::ACTION_SELL || $action === self::ACTION_TAKE_PROFIT) {
            // Untuk sinyal Sell / Take Profit
            $stopLoss = round($middle * 0.98, 2);
            $target1 = round($upper, 2);
            $target2 = round($upper * 1.05, 2);
            $target3 = round($upper * 1.09, 2);
            $entryRange = '$' . number_format($close, 2);
            $slPct = round(abs(($close - $stopLoss) / max(0.01, $close)) * 100, 2);
            $tp1Pct = round(abs(($target1 - $close) / max(0.01, $close)) * 100, 2);
            $tp2Pct = round(abs(($target2 - $close) / max(0.01, $close)) * 100, 2);
            $tp3Pct = round(abs(($target3 - $close) / max(0.01, $close)) * 100, 2);
            $rrRatio = 1.0;
            $tpSource = 'Level Exit / Take Profit Band';
        } else {
            // Stop loss di bawah wick/low terbaru atau Lower Band
            if ($isShakeoutLow) {
                $stopLoss = round($low * 0.992, 2);
            } elseif (in_array($action, [self::ACTION_BUY, self::ACTION_STRONG_BUY], true)) {
                $stopLoss = round(min($low * 0.985, $lower - ($bufferAtr * 0.8)), 2);
            } else {
                $stopLoss = round(min($middle * 0.98, $lower), 2);
            }

            if ($stopLoss >= $entryPrice * 0.992) {
                $stopLoss = round($entryPrice - max($atr * 1.2, $entryPrice * 0.025), 2);
            }
            $risk = max($entryPrice - $stopLoss, 0.01);

            if ($tpModel !== null || !empty($learnedTpMeta)) {
                $cal = BacktestMetricsHelper::calibrateLiveTpLevels($entryPrice, $stopLoss, $atr, $tpModel ?? 'balanced', $learnedTpMeta);
                $target1 = $cal['tp1'];
                $target2 = $cal['tp2'];
                $target3 = $cal['tp3'];
                $tp1Pct = $cal['tp1_pct'];
                $tp2Pct = $cal['tp2_pct'];
                $tp3Pct = $cal['tp3_pct'];
                $tpCalibrated = $cal['tp_calibrated'];
                $tpSource = $cal['tp_source'];
                $usedTpModel = $tpModel ?? 'balanced';
            } else {
                // Target Profit 1: Middle Band (Mean Reversion) atau Upper Band (Squeeze/Trend)
                if ($signal === self::SIGNAL_SQUEEZE_BREAKOUT || $close >= $middle) {
                    $target1 = round($upper, 2);
                    $target2 = round($upper + ($upper - $middle), 2);
                } else {
                    $target1 = round($middle, 2);
                    $target2 = round($upper, 2);
                }

                if ($target1 <= $entryPrice) {
                    $target1 = round($entryPrice + ($risk * 1.5), 2);
                }
                if ($target2 <= $target1) {
                    $target2 = round($target1 + $risk, 2);
                }
                $target3 = round(max($target2 * 1.025, $target2 + ($risk * 1.2)), 2);

                $tp1Pct = round((($target1 - $entryPrice) / $entryPrice) * 100, 2);
                $tp2Pct = round((($target2 - $entryPrice) / $entryPrice) * 100, 2);
                $tp3Pct = round((($target3 - $entryPrice) / $entryPrice) * 100, 2);
            }

            $reward = max($target1 - $entryPrice, 0.01);
            $rrRatio = round($reward / $risk, 2);

            $entryMin = round(min($close, $close * 0.995), 2);
            $entryMax = round(max($close, $close * 1.008), 2);
            $entryRange = '$' . number_format($entryMin, 2) . ' - $' . number_format($entryMax, 2);
            $slPct = round((($entryPrice - $stopLoss) / $entryPrice) * 100, 2);
        }

        return [
            'entry_price'   => $entryPrice,
            'entry_range'   => $entryRange,
            'stop_loss'     => $stopLoss,
            'stop_loss_pct' => $slPct,
            'target_1'      => $target1,
            'target_1_pct'  => $tp1Pct,
            'target_2'      => $target2,
            'target_2_pct'  => $tp2Pct,
            'target_3'      => $target3,
            'target_3_pct'  => $tp3Pct,
            'tp_model'      => $usedTpModel,
            'tp_calibrated' => $tpCalibrated,
            'tp_source'     => $tpSource,
            'rr_ratio'      => $rrRatio,
        ];
    }

    /**
     * Membangun panduan waktu beli dan waktu jual yang sangat jelas bagi pengguna.
     */
    private function buildTimingAdvice(
        string $action,
        string $signal,
        array $plan,
        float $close,
        float $middle,
        float $upper,
        float $lower,
        ?float $pctB,
        ?float $bw,
        bool $isShakeoutLow,
        float $shakeoutUndercutPct,
        float $rvol,
        float $rsi,
        array $candlePattern
    ): array {
        $buyTiming = [];
        $sellTiming = [];

        // KAPAN WAKTU BELI YANG TEPAT?
        if ($isShakeoutLow) {
            $buyTiming = [
                'status' => 'WAKTU BELI TERBAIK (SEKARANG)',
                'badge' => 'success',
                'summary' => "Pola Shakeout Low (Liquidity Sweep) terkonfirmasi.",
                'trigger' => "Harga baru saja menusuk ke bawah Lower Band ({$shakeoutUndercutPct}%) untuk menjebak seller, lalu langsung ditarik rebound dan ditutup di dalam band.",
                'ideal_price' => $plan['entry_range'],
                'execution' => "Beli sekarang atau antre pada pullback kecil di sekitar harga penutupan. Pasang Stop Loss ketat di $" . number_format($plan['stop_loss'], 2) . ".",
            ];
        } elseif ($signal === self::SIGNAL_SQUEEZE_BREAKOUT) {
            $buyTiming = [
                'status' => 'WAKTU BELI BREAKOUT (MOMENTUM)',
                'badge' => 'primary',
                'summary' => "Breakout ledakan volatilitas setelah fase Squeeze.",
                'trigger' => "Bandwidth Bollinger menyempit ke " . round($bw ?? 0, 1) . "% lalu ditembus ke atas dengan RVOL {$rvol}x.",
                'ideal_price' => $plan['entry_range'],
                'execution' => "Masuk posisi saat breakout terkonfirmasi. Ikuti pergerakan hingga menguji batas Upper Band.",
            ];
        } elseif ($signal === self::SIGNAL_TREND_BUY) {
            $buyTiming = [
                'status' => 'WAKTU BELI PULLBACK (IKUTI TREN)',
                'badge' => 'success',
                'summary' => "Pullback sehat menuju Middle Band pada tren naik.",
                'trigger' => "Harga memantul di atas Middle Band (SMA menanjak) dengan candle konfirmasi bullish dan RSI " . round($rsi, 1) . ".",
                'ideal_price' => $plan['entry_range'],
                'execution' => "Masuk bertahap di sekitar area pullback Middle Band dengan Stop Loss terukur.",
            ];
        } elseif ($signal === self::SIGNAL_LOWER_BOUNCE) {
            $buyTiming = [
                'status' => 'WAKTU BELI REVERSAL (BUY ON SUPPORT)',
                'badge' => 'info text-dark',
                'summary' => "Pantulan dari area Lower Band (Oversold).",
                'trigger' => "Harga menyentuh batas bawah Bollinger Band dan membentuk candle reversal dengan RSI sehat (" . round($rsi, 1) . ").",
                'ideal_price' => $plan['entry_range'],
                'execution' => "Lakukan pembelian bertahap di area Lower Band. Target awal mengacu pada TP1 terkalibrasi.",
            ];
        } else {
            $buyTiming = [
                'status' => 'TIDAK DISARANKAN BELI SAAT INI',
                'badge' => 'secondary',
                'summary' => "Harga berada di tengah band atau sudah mendekati area jenuh beli.",
                'trigger' => "Tunggu harga menguji Lower Band (di $" . number_format($lower, 2) . ") atau terjadi Squeeze Breakout baru.",
                'ideal_price' => "Tunggu area Lower Band ($" . number_format($lower, 2) . ")",
                'execution' => "Disiplin bersabar, masukkan saham ke dalam watchlist.",
            ];
        }

        // KAPAN WAKTU JUAL YANG TEPAT?
        if ($action === self::ACTION_TAKE_PROFIT || $signal === self::SIGNAL_UPPER_REVERSAL) {
            $sellTiming = [
                'status' => 'WAKTU JUAL TEPAT (TAKE PROFIT SEKARANG)',
                'badge' => 'danger',
                'summary' => "Harga berada di batas atas Upper Band dengan indikasi penolakan / jenuh beli.",
                'trigger' => "Harga menyentuh Upper Band ($" . number_format($upper, 2) . ") dengan %B " . round($pctB ?? 1.0, 2) . " dan RSI " . round($rsi, 1) . " (Overbought).",
                'ideal_price' => "$" . number_format($close, 2) . " - $" . number_format($upper, 2),
                'execution' => "Lakukan Take Profit / jual 50%-70% porsi untuk mengunci keuntungan. Amankan modal dari potensi pembalikan ke Middle Band.",
            ];
        } elseif ($action === self::ACTION_SELL || $signal === self::SIGNAL_MIDDLE_BREAKDOWN) {
            $sellTiming = [
                'status' => 'WAKTU JUAL / CUT LOSS (EXIT POSISI)',
                'badge' => 'danger',
                'summary' => "Support Middle Band telah tertembus ke bawah.",
                'trigger' => "Harga ditutup di bawah Middle Band ($" . number_format($middle, 2) . "). Struktur tren jangka pendek berubah menjadi bearish.",
                'ideal_price' => "Exit di harga pasar saat ini ($" . number_format($close, 2) . ")",
                'execution' => "Tutup seluruh posisi atau eksekusi Cut Loss untuk menghindari penurunan lebih dalam menuju Lower Band.",
            ];
        } else {
            $sellTiming = [
                'status' => 'PANDUAN WAKTU JUAL (TARGET BERTAHAP)',
                'badge' => 'warning text-dark',
                'summary' => "Pasang target jual bertingkat ({$plan['tp_source']}):",
                'trigger' => "1. Target TP1 di $" . number_format($plan['target_1'], 2) . " (+" . $plan['target_1_pct'] . "%): Kunci 40%-50% profit lalu geser SL ke Break Even.\n" .
                             "2. Target TP2 di $" . number_format($plan['target_2'], 2) . " (+" . $plan['target_2_pct'] . "%): Amankan 30% porsi runner.\n" .
                             "3. Target TP3 di $" . number_format($plan['target_3'], 2) . " (+" . $plan['target_3_pct'] . "%): Biarkan sisa posisi mengikuti tren.\n" .
                             "4. Cut Loss wajib jika harga jebol di bawah $" . number_format($plan['stop_loss'], 2) . " (-" . $plan['stop_loss_pct'] . "%).",
                'ideal_price' => "TP1: $" . number_format($plan['target_1'], 2) . " | TP2: $" . number_format($plan['target_2'], 2) . " | TP3: $" . number_format($plan['target_3'], 2),
                'execution' => "Pasang Good-Till-Cancel (GTC) sell limit bertingkat di TP1/TP2/TP3 dan aktifkan Trailing Stop BEP setelah TP1 tercapai.",
            ];
        }

        return [
            'buy' => $buyTiming,
            'sell' => $sellTiming,
        ];
    }

    /**
     * Checklist 6-Point Validasi Bollinger Bands.
     */
    private function buildChecklist(
        float $close,
        float $upper,
        float $middle,
        float $lower,
        ?float $pctB,
        float $rvol,
        float $rsi,
        bool $isShakeoutLow,
        float $rr
    ): array {
        return [
            [
                'title' => '⚡ Deteksi Shakeout Low / Support Reversal',
                'desc' => $isShakeoutLow ? 'Terjadi liquidity sweep dan snap-back instan di atas Lower Band.' : 'Harga berada di area pantulan support yang valid.',
                'pass' => $isShakeoutLow || ($close >= $lower && ($pctB ?? 0.5) <= 0.4),
            ],
            [
                'title' => 'Posisi Harga Terhadap Bands (%B)',
                'desc' => 'Harga tidak berada di zona ekstrem Overbought (%B < 0.85).',
                'pass' => ($pctB !== null && $pctB <= 0.85),
            ],
            [
                'title' => 'Momentum RSI Sehat (30 - 65)',
                'desc' => "RSI berada di zona aman (" . round($rsi, 1) . "), memiliki ruang kenaikan yang cukup.",
                'pass' => ($rsi >= 30.0 && $rsi <= 65.0),
            ],
            [
                'title' => 'Aktivitas Volume (RVOL ≥ 1.0x)',
                'desc' => "Aktivitas transaksi memadai ({$rvol}x volume rata-rata).",
                'pass' => $rvol >= 1.0,
            ],
            [
                'title' => 'Risk to Reward Sehat (R:R ≥ 1.5)',
                'desc' => "Rasio potensi keuntungan terhadap risiko mencapai {$rr}:1.",
                'pass' => $rr >= 1.5,
            ],
            [
                'title' => 'Ruang Kenaikan ke Middle/Upper Band',
                'desc' => 'Terdapat jarak keuntungan yang memadai menuju target resistance band terdekat.',
                'pass' => ($upper - $close) > ($close * 0.02),
            ],
        ];
    }

    /**
     * Hitung Bollinger Bands (SMA, Upper Band, Lower Band, BandWidth, %B).
     *
     * @param float[] $closes
     * @return array{middle: (float|null)[], upper: (float|null)[], lower: (float|null)[], bandwidth: (float|null)[], percent_b: (float|null)[]}
     */
    public function calculateBollingerBands(array $closes, int $period = 20, float $multiplier = 2.0): array
    {
        $count = count($closes);
        $middle = array_fill(0, $count, null);
        $upper  = array_fill(0, $count, null);
        $lower  = array_fill(0, $count, null);
        $bandwidth = array_fill(0, $count, null);
        $percentB  = array_fill(0, $count, null);

        if ($count < $period) {
            return [
                'middle' => $middle,
                'upper' => $upper,
                'lower' => $lower,
                'bandwidth' => $bandwidth,
                'percent_b' => $percentB,
            ];
        }

        for ($i = $period - 1; $i < $count; $i++) {
            $slice = array_slice($closes, $i - $period + 1, $period);
            $mean = array_sum($slice) / $period;

            // Standar Deviasi
            $variance = 0.0;
            foreach ($slice as $val) {
                $variance += ($val - $mean) ** 2;
            }
            $stdDev = sqrt($variance / $period);

            $u = $mean + ($multiplier * $stdDev);
            $l = $mean - ($multiplier * $stdDev);

            $middle[$i] = $mean;
            $upper[$i]  = $u;
            $lower[$i]  = $l;

            // BandWidth = ((Upper - Lower) / Middle) * 100
            if ($mean > 0) {
                $bandwidth[$i] = (($u - $l) / $mean) * 100;
            }

            // %B = (Close - Lower) / (Upper - Lower)
            $bandDiff = $u - $l;
            if ($bandDiff > 0) {
                $percentB[$i] = ($closes[$i] - $l) / $bandDiff;
            } else {
                $percentB[$i] = 0.5;
            }
        }

        return [
            'middle' => $middle,
            'upper' => $upper,
            'lower' => $lower,
            'bandwidth' => $bandwidth,
            'percent_b' => $percentB,
        ];
    }

    /**
     * Hitung RSI 14-period.
     *
     * @param float[] $closes
     * @return (float|null)[]
     */
    public function calculateRsi(array $closes, int $period = 14): array
    {
        $count = count($closes);
        $rsi = array_fill(0, $count, null);
        if ($count <= $period) {
            return $rsi;
        }

        $gains = [];
        $losses = [];
        for ($i = 1; $i <= $period; $i++) {
            $diff = $closes[$i] - $closes[$i - 1];
            $gains[] = max($diff, 0.0);
            $losses[] = max(-$diff, 0.0);
        }

        $avgGain = array_sum($gains) / $period;
        $avgLoss = array_sum($losses) / $period;

        $rs = $avgLoss > 0 ? ($avgGain / $avgLoss) : 100.0;
        $rsi[$period] = 100.0 - (100.0 / (1.0 + $rs));

        for ($i = $period + 1; $i < $count; $i++) {
            $diff = $closes[$i] - $closes[$i - 1];
            $currentGain = max($diff, 0.0);
            $currentLoss = max(-$diff, 0.0);

            $avgGain = (($avgGain * ($period - 1)) + $currentGain) / $period;
            $avgLoss = (($avgLoss * ($period - 1)) + $currentLoss) / $period;

            if ($avgLoss == 0.0) {
                $rsi[$i] = 100.0;
            } else {
                $rs = $avgGain / $avgLoss;
                $rsi[$i] = 100.0 - (100.0 / (1.0 + $rs));
            }
        }

        return $rsi;
    }

    /**
     * Hitung Average True Range (ATR).
     */
    public function calculateAtr(array $candles, int $period = 14): float
    {
        $n = count($candles);
        if ($n < 2) {
            return 0.0;
        }

        $trValues = [];
        for ($i = 1; $i < $n; $i++) {
            $high = (float) $candles[$i]['high'];
            $low = (float) $candles[$i]['low'];
            $prevClose = (float) $candles[$i - 1]['close'];

            $tr = max($high - $low, abs($high - $prevClose), abs($low - $prevClose));
            $trValues[] = $tr;
        }

        $slice = array_slice($trValues, -$period);
        return count($slice) > 0 ? (array_sum($slice) / count($slice)) : 0.0;
    }

    /**
     * Deteksi pola candlestick sederhana.
     */
    private function detectCandlePattern(array $curr, array $prev): array
    {
        $open  = (float) $curr['open'];
        $close = (float) $curr['close'];
        $high  = (float) $curr['high'];
        $low   = (float) $curr['low'];

        $prevOpen  = (float) $prev['open'];
        $prevClose = (float) $prev['close'];

        $range = max($high - $low, 0.0001);
        $body  = abs($close - $open);
        $upperWick = $high - max($open, $close);
        $lowerWick = min($open, $close) - $low;

        // Hammer / Pin Bar
        if ($lowerWick >= $body * 2.0 && $upperWick <= $body * 0.5 && $range > 0) {
            return ['name' => 'Hammer (Pin Bar)', 'signal' => 'BULLISH'];
        }

        // Bullish Engulfing
        if ($close > $open && $prevClose < $prevOpen && $close >= $prevOpen && $open <= $prevClose) {
            return ['name' => 'Bullish Engulfing', 'signal' => 'BULLISH'];
        }

        // Shooting Star
        if ($upperWick >= $body * 2.0 && $lowerWick <= $body * 0.5 && $range > 0) {
            return ['name' => 'Shooting Star', 'signal' => 'BEARISH'];
        }

        // Bearish Engulfing
        if ($close < $open && $prevClose > $prevOpen && $open >= $prevClose && $close <= $prevOpen) {
            return ['name' => 'Bearish Engulfing', 'signal' => 'BEARISH'];
        }

        // Doji
        if ($body <= $range * 0.1) {
            return ['name' => 'Doji', 'signal' => 'NEUTRAL'];
        }

        return ['name' => null, 'signal' => 'NEUTRAL'];
    }

    /**
     * Hitung Simple Moving Average (SMA).
     *
     * @param float[] $values
     * @param int $period
     * @return (float|null)[]
     */
    public function calculateSma(array $values, int $period): array
    {
        $n = count($values);
        $sma = array_fill(0, $n, null);
        if ($n < $period || $period < 1) {
            return $sma;
        }

        $sum = array_sum(array_slice($values, 0, $period));
        $sma[$period - 1] = $sum / $period;

        for ($i = $period; $i < $n; $i++) {
            $sum += $values[$i] - $values[$i - $period];
            $sma[$i] = $sum / $period;
        }

        return $sma;
    }

    /**
     * Hitung Exponential Moving Average (EMA).
     *
     * @param float[] $values
     * @param int $period
     * @return float[]
     */
    public function calculateEma(array $values, int $period): array
    {
        $count = count($values);
        if ($count < $period) {
            return [];
        }

        $multiplier = 2.0 / ($period + 1.0);
        $ema = [];

        // SMA awal sebagai seed
        $initialSlice = array_slice($values, 0, $period);
        $currentEma = array_sum($initialSlice) / $period;
        $ema[$period - 1] = $currentEma;

        for ($i = $period; $i < $count; $i++) {
            $currentEma = (($values[$i] - $currentEma) * $multiplier) + $currentEma;
            $ema[$i] = $currentEma;
        }

        return $ema;
    }

    /**
     * Cocokkan hasil analisis dengan filter strategi.
     */
    private function matchesStrategyFilter(array $analysis, string $strategy): bool
    {
        return match ($strategy) {
            'buy_all' => in_array($analysis['action'], [self::ACTION_BUY, self::ACTION_STRONG_BUY], true),
            'shakeout_low' => !empty($analysis['is_shakeout_low']) || $analysis['signal'] === self::SIGNAL_SHAKEOUT_BUY,
            'confirmed_sweep' => ($analysis['sweep_score'] ?? 0) >= 70,
            'quick_3pct' => !empty($analysis['is_quick_rebound']),
            'fib_pocket' => !empty($analysis['is_golden_pocket']),
            'high_conf' => ($analysis['confidence_score'] ?? 0) >= 75,
            'mean_reversion' => ($analysis['strategy_type'] ?? '') === self::STRATEGY_MEAN_REVERSION,
            'trend_continuation' => ($analysis['strategy_type'] ?? '') === self::STRATEGY_TREND_CONTINUATION,
            'squeeze_breakout' => ($analysis['strategy_type'] ?? '') === self::STRATEGY_SQUEEZE_BREAKOUT || $analysis['signal'] === self::SIGNAL_SQUEEZE_BREAKOUT,
            'walking_upper' => $analysis['signal'] === self::SIGNAL_WALKING_UPPER,
            'sell_all' => in_array($analysis['action'], [self::ACTION_SELL, self::ACTION_TAKE_PROFIT], true),
            'upper_reversal' => $analysis['signal'] === self::SIGNAL_UPPER_REVERSAL,
            'middle_breakdown' => $analysis['signal'] === self::SIGNAL_MIDDLE_BREAKDOWN,
            default => true,
        };
    }

    /**
     * Load candle data dari database secara session-aware dan bebas tick noise.
     *
     * @return array{0: array, 1: bool} [candles, isFallback]
     */
    private function loadCandles(int $stockId, int $timeframe, int $lookback, int $minRequired = 32): array
    {
        if ($timeframe === self::TIMEFRAME_1D) {
            $prices = DailyPrice::find()
                ->select(['open', 'high', 'low', 'close', 'volume', 'date'])
                ->where(['stock_id' => $stockId])
                ->orderBy(['date' => SORT_DESC])
                ->limit(max($lookback, 300))
                ->asArray()
                ->all();

            $out = [];
            foreach (array_reverse($prices) as $p) {
                $out[] = [
                    'open'   => (float) $p['open'],
                    'high'   => (float) $p['high'],
                    'low'    => (float) $p['low'],
                    'close'  => (float) $p['close'],
                    'volume' => (int) $p['volume'],
                    'date'   => $p['date'],
                ];
            }
            return [array_slice($out, -$lookback), false];
        }

        try {
            $multiplier = ($timeframe === self::TIMEFRAME_4H) ? 4 : (($timeframe === self::TIMEFRAME_2H) ? 2 : 1);
            $limit1H = max($lookback * max(4, $multiplier + 1), 1000);
            $rows = IntradayPrice::find()
                ->where(['stock_id' => $stockId, 'timeframe' => IntradayPrice::TF_1H])
                ->orderBy(['datetime' => SORT_DESC])
                ->limit($limit1H)
                ->asArray()
                ->all();

            if (count($rows) >= 20) {
                $cleaned = [];
                foreach (array_reverse($rows) as $b) {
                    $dt = (string) ($b['datetime'] ?? '');
                    $sec = (int) substr($dt, 17, 2);
                    $min = (int) substr($dt, 14, 2);
                    $vol = (int) ($b['volume'] ?? 0);
                    $isFlat = ((float) $b['open'] === (float) $b['close'] && (float) $b['high'] === (float) $b['low']);
                    if ($vol === 0 && $isFlat && ($sec !== 0 || !in_array($min, [0, 30], true))) {
                        continue;
                    }
                    $cleaned[] = [
                        'open'   => (float) $b['open'],
                        'high'   => (float) $b['high'],
                        'low'    => (float) $b['low'],
                        'close'  => (float) $b['close'],
                        'volume' => $vol,
                        'date'   => $dt,
                    ];
                }

                $candles = $this->aggregateSessionCandles($cleaned, $timeframe);
                if (count($candles) >= $minRequired) {
                    return [array_slice($candles, -$lookback), false];
                }
            }
        } catch (\Throwable $e) {
            Yii::warning("Intraday data fallback for BollingerBand stock {$stockId}: {$e->getMessage()}", __METHOD__);
        }

        [$daily, ] = $this->loadCandles($stockId, self::TIMEFRAME_1D, $lookback, $minRequired);
        return [$daily, true];
    }

    /**
     * Agregasi candle intraday berbasis batas hari/sesi bursa AS agar bar lintas hari tidak tercampur.
     *
     * @param array<int, array<string, mixed>> $bars
     * @return array<int, array<string, mixed>>
     */
    public function aggregateSessionCandles(array $bars, int $timeframe): array
    {
        if (empty($bars)) {
            return [];
        }

        $buckets = [];
        foreach ($bars as $b) {
            $dt = (string) ($b['date'] ?? $b['datetime'] ?? '');
            $date = substr($dt, 0, 10);
            $hour = (int) substr($dt, 11, 2);
            $min  = (int) substr($dt, 14, 2);
            $totalMinutes = $hour * 60 + $min;

            if ($timeframe === self::TIMEFRAME_1H) {
                $key = substr($dt, 0, 13) . ':00:00';
            } elseif ($timeframe === self::TIMEFRAME_2H) {
                if ($totalMinutes < 11 * 60 + 30) {
                    $slot = '11:30:00';
                } elseif ($totalMinutes < 13 * 60 + 30) {
                    $slot = '13:30:00';
                } elseif ($totalMinutes < 15 * 60 + 30) {
                    $slot = '15:30:00';
                } else {
                    $slot = '16:00:00';
                }
                $key = "{$date} {$slot}";
            } elseif ($timeframe === self::TIMEFRAME_4H) {
                $slot = ($totalMinutes < 13 * 60 + 30) ? '13:30:00' : '16:00:00';
                $key = "{$date} {$slot}";
            } else {
                $key = $dt;
            }

            $buckets[$key][] = $b;
        }

        $out = [];
        foreach ($buckets as $dt => $chunk) {
            $c = $this->makeCandle($chunk);
            $c['date'] = $dt;
            $out[] = $c;
        }

        return $out;
    }

    private function makeCandle(array $chunk): array
    {
        return [
            'open'   => (float) $chunk[0]['open'],
            'high'   => (float) max(array_column($chunk, 'high')),
            'low'    => (float) min(array_column($chunk, 'low')),
            'close'  => (float) end($chunk)['close'],
            'volume' => (int) array_sum(array_column($chunk, 'volume')),
            'date'   => (string) (end($chunk)['date'] ?? ''),
        ];
    }
}
