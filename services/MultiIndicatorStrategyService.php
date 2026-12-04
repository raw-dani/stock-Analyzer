<?php

declare(strict_types=1);

namespace app\services;

use app\models\DailyPrice;
use app\models\IntradayPrice;
use app\models\Stock;
use Yii;

/**
 * Service Analisis Teknikal Multi-Indikator & Multi-Timeframe.
 *
 * Mengintegrasikan:
 * 1. Support & Resistance / Moving Average (SMA 20, 50, 200 & EMA 20, 50)
 * 2. RSI (Relative Strength Index) Wilder 14 - deteksi oversold (<30) & momentum
 * 3. MACD (12, 26, 9) - Crossover garis MACD & Signal line, histogram momentum
 * 4. Fibonacci Retracement - Golden Pocket (50% - 61.8%) & level penting
 * 5. Multi-Timeframe Analysis - Timeframe Utama (1D/Weekly) untuk arah tren + Timeframe Entry (1H/4H/2H) untuk timing presisi
 */
final class MultiIndicatorStrategyService
{
    public const TIMEFRAME_1D = 24;
    public const TIMEFRAME_4H = 4;
    public const TIMEFRAME_2H = 2;
    public const TIMEFRAME_1H = 1;

    public const ACTION_STRONG_BUY = 'STRONG_BUY';
    public const ACTION_BUY        = 'BUY';
    public const ACTION_HOLD       = 'HOLD';
    public const ACTION_WAIT       = 'WAIT';
    public const ACTION_SELL       = 'SELL';

    /**
     * Normalisasi kode timeframe (termasuk fallback 0 -> TIMEFRAME_1D).
     */
    public static function normalizeTimeframe(int $timeframe): int
    {
        return $timeframe === 0 ? self::TIMEFRAME_1D : $timeframe;
    }

    /**
     * Timeframe yang didukung untuk scanner.
     */
    public static function getTimeframes(): array
    {
        return [
            self::TIMEFRAME_1D => 'Daily (1D - Tren Utama)',
            self::TIMEFRAME_4H => '4 Jam (4H - Swing Entry)',
            self::TIMEFRAME_2H => '2 Jam (2H - Momentum Entry)',
            self::TIMEFRAME_1H => '1 Jam (1H - Presisi Timing)',
        ];
    }

    /**
     * Filter Preset Strategi Gabungan.
     */
    public static function getStrategyPresets(): array
    {
        return [
            'all' => 'Semua Sinyal Gabungan',
            'golden_pocket_a_plus' => '🏆 A+ Golden Pocket Confluence (Fib 0.618-0.786 + EMA50 + Pin Bar)',
            'confluence_buy' => '💎 High Confluence Buy (Skor ≥ 75)',
            'shakeout_low' => '⚡ Shakeout Low (Support Sweep Reversal)',
            'golden_fib_rsi' => '🎯 Golden Pocket (61.8% - 78.6%) + RSI Support',
            'macd_bullish_cross' => '🚀 MACD Bullish Cross + MA Support',
            'oversold_bounce' => '⚡ RSI Oversold (< 35) Reversal',
            'breakout_confluence' => '📈 MA & Fibonacci Breakout + Momentum',
            'sell_signals' => '🛑 Sinyal Jual / Overbought / Breakdown',
        ];
    }

    /**
     * Scan seluruh saham aktif dengan analisis gabungan multi-indikator.
     *
     * @param array $options
     * @return array<int, array<string, mixed>>
     */
    public function scanAll(array $options = []): array
    {
        @ini_set('max_execution_time', '300');
        @set_time_limit(300);
        $timeframe = self::normalizeTimeframe((int) ($options['timeframe'] ?? self::TIMEFRAME_1D));
        $preset = (string) ($options['strategy'] ?? 'all');
        $minScore = (int) ($options['minScore'] ?? 0);
        $minRr = (float) ($options['minRr'] ?? 0.0);
        $exchange = (string) ($options['exchange'] ?? '');
        $sector = (string) ($options['sector'] ?? '');
        $symbolSearch = strtoupper((string) ($options['symbol'] ?? ''));
        $configOverrides = (array) ($options['configOverrides'] ?? []);
        $tpOverrides = (array) ($options['tpOverrides'] ?? []);

        $stockQuery = Stock::find()->where(['active' => true]);
        if ($exchange !== '') {
            $stockQuery->andWhere(['exchange' => $exchange]);
        }
        if ($sector !== '') {
            $stockQuery->andWhere(['sector' => $sector]);
        }
        if ($symbolSearch !== '') {
            $stockQuery->andWhere(['like', 'symbol', $symbolSearch]);
        }

        $stocks = $stockQuery->all();
        $results = [];

        foreach ($stocks as $stock) {
            $stockId = (int) $stock->id;
            $cfgOvr = $configOverrides[$stockId] ?? null;
            $tpOvr = $tpOverrides[$stockId] ?? null;

            $analysis = $this->analyzeStock($stockId, [
                'timeframe' => $timeframe,
                'tpModel' => $tpOvr['tp_model'] ?? null,
                'tpMeta' => $tpOvr['tp_meta'] ?? [],
                'learnedConfig' => $cfgOvr,
                'usedLearnedConfig' => ($cfgOvr !== null || $tpOvr !== null),
                'includeChartSeries' => (bool) ($options['includeChartSeries'] ?? false),
            ]);

            if ($analysis === null) {
                continue;
            }

            // Filter skor minimal (gunakan override terpelajari bila user tidak memaksa minScore global)
            $effectiveMinScore = $minScore > 0
                ? $minScore
                : 0;
            if ($effectiveMinScore > 0 && ($analysis['confluence_score'] ?? 0) < $effectiveMinScore) {
                continue;
            }

            // Filter Min R:R
            if ($minRr > 0.0 && ($analysis['rr_ratio'] ?? 0.0) < $minRr) {
                continue;
            }

            // Filter preset strategi
            if (!$this->matchesPreset($analysis, $preset)) {
                continue;
            }

            $results[] = $analysis;
        }

        return $results;
    }

    /**
     * Ambil array candle terurut kronologis untuk analisis atau backtest.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAnalysisCandles(int $stockId, int $timeframe = self::TIMEFRAME_1D, int $lookback = 120): array
    {
        return $this->loadCandles($stockId, self::normalizeTimeframe($timeframe), $lookback);
    }

    /**
     * Precompute seluruh seri indikator kasual (tanpa lookahead) untuk akselerasi backtesting bar-by-bar.
     *
     * @param array<int, array<string, mixed>> $entryCandles
     * @param array<int, array<string, mixed>> $dailyCandles
     * @return array<string, mixed>
     */
    public function precomputeSeries(array $entryCandles, array $dailyCandles = []): array
    {
        $closes = array_map(fn($c) => (float) $c['close'], $entryCandles);
        $highs = array_map(fn($c) => (float) $c['high'], $entryCandles);
        $lows = array_map(fn($c) => (float) $c['low'], $entryCandles);
        $opens = array_map(fn($c) => (float) $c['open'], $entryCandles);
        $volumes = array_map(fn($c) => (int) $c['volume'], $entryCandles);
        $dates = array_column($entryCandles, 'date');
        $macdData = $this->calculateMacd($closes, 12, 26, 9);

        $dailyCloses = array_map(fn($c) => (float) $c['close'], $dailyCandles);
        $dailySma50 = !empty($dailyCloses) ? $this->sma($dailyCloses, 50) : [];
        $dailyDates = array_map(fn($c) => substr((string) ($c['date'] ?? ''), 0, 10), $dailyCandles);

        return [
            'closes' => $closes,
            'highs' => $highs,
            'lows' => $lows,
            'opens' => $opens,
            'volumes' => $volumes,
            'dates' => $dates,
            'sma20' => $this->sma($closes, 20),
            'sma50' => $this->sma($closes, 50),
            'sma200' => $this->sma($closes, 200),
            'ema20' => $this->ema($closes, 20),
            'ema50' => $this->ema($closes, 50),
            'rsi' => RsiService::calculate($closes, 14),
            'macd' => $macdData['macd'],
            'macd_signal' => $macdData['signal'],
            'macd_hist' => $macdData['histogram'],
            'atr' => $this->calculateAtrSeries($entryCandles, 14),
            'daily_closes' => $dailyCloses,
            'daily_sma50' => $dailySma50,
            'daily_dates' => $dailyDates,
        ];
    }

    /**
     * Hitung ATR(14) seri per bar secara kausal.
     *
     * @param array<int, array<string, mixed>> $candles
     * @return float[]
     */
    public function calculateAtrSeries(array $candles, int $period = 14): array
    {
        $n = count($candles);
        $out = array_fill(0, $n, 0.0);
        if ($n === 0) {
            return $out;
        }
        $trs = [max(0.0, (float) $candles[0]['high'] - (float) $candles[0]['low'])];
        for ($i = 1; $i < $n; $i++) {
            $h = (float) $candles[$i]['high'];
            $l = (float) $candles[$i]['low'];
            $pc = (float) $candles[$i - 1]['close'];
            $trs[] = max($h - $l, abs($h - $pc), abs($l - $pc));
        }

        $rolling = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $rolling += $trs[$i];
            if ($i >= $period) {
                $rolling -= $trs[$i - $period];
                $out[$i] = $rolling / $period;
            } else {
                $out[$i] = $rolling / ($i + 1);
            }
        }
        return $out;
    }

    /**
     * Hitung ATR(14) titik terakhir pada array candle.
     */
    public function calculateAtr(array $candles, int $period = 14): float
    {
        if (empty($candles)) {
            return 0.0;
        }
        $series = $this->calculateAtrSeries($candles, $period);
        return (float) end($series);
    }

    /**
     * Analisis komprehensif untuk satu saham:
     * - Multi-Timeframe (Daily Tren Utama + Selected Timeframe Entry)
     * - Support/Resistance & MA (SMA 20/50/200, EMA 20/50)
     * - RSI 14
     * - MACD (12, 26, 9)
     * - Fibonacci Retracement (0%, 23.6%, 38.2%, 50%, 61.8%, 78.6%, 100%) & Extension
     * - Kalkulasi Trading Plan Presisi + Kalibrasi MFE Backtest (Target 1, Target 2, Target 3)
     *
     * @param int $stockId
     * @param array $options
     * @return array<string, mixed>|null
     */
    public function analyzeStock(int $stockId, array $options = []): ?array
    {
        $stock = Stock::findOne($stockId);
        if ($stock === null) {
            return null;
        }

        $timeframe = self::normalizeTimeframe((int) ($options['timeframe'] ?? self::TIMEFRAME_1D));
        $lookback = (int) ($options['lookback'] ?? 120);

        // 1. Ambil candle untuk timeframe aktif (timing entry)
        $entryCandles = $this->loadCandles($stockId, $timeframe, $lookback);
        if (count($entryCandles) < 40) {
            return null;
        }

        // 2. Ambil candle timeframe harian/Daily untuk konfirmasi tren besar (hindari query ganda jika TF sudah 1D)
        $dailyCandles = ($timeframe === self::TIMEFRAME_1D)
            ? $entryCandles
            : $this->loadCandles($stockId, self::TIMEFRAME_1D, 120);

        return $this->analyzeFromCandles($stock, $entryCandles, $dailyCandles, array_merge($options, [
            'timeframe' => $timeframe,
        ]));
    }

    /**
     * Analisis inti langsung dari array candle yang diberikan (digunakan oleh live analysis dan backtesting anti-lookahead).
     *
     * @param Stock $stock
     * @param array<int, array<string, mixed>> $entryCandles
     * @param array<int, array<string, mixed>> $dailyCandles
     * @param array<string, mixed> $options
     * @return array<string, mixed>|null
     */
    public function analyzeFromCandles(Stock $stock, array $entryCandles, array $dailyCandles = [], array $options = []): ?array
    {
        $count = count($entryCandles);
        if ($count < 40) {
            return null;
        }

        $timeframe = self::normalizeTimeframe((int) ($options['timeframe'] ?? self::TIMEFRAME_1D));
        $currIdx = isset($options['idx']) ? (int) $options['idx'] : ($count - 1);
        if ($currIdx < 39 || $currIdx >= $count) {
            return null;
        }
        $prevIdx = $currIdx - 1;
        $includeChartSeries = (bool) ($options['includeChartSeries'] ?? true);

        $pre = isset($options['precomputed']) && is_array($options['precomputed']) ? $options['precomputed'] : null;

        if ($pre !== null) {
            $closes = $pre['closes'];
            $highs = $pre['highs'];
            $lows = $pre['lows'];
            $volumes = $pre['volumes'];
            $dates = $pre['dates'];
            $sma20Series = $pre['sma20'];
            $sma50Series = $pre['sma50'];
            $sma200Series = $pre['sma200'];
            $ema20Series = $pre['ema20'];
            $ema50Series = $pre['ema50'];
            $rsiSeries = $pre['rsi'];
            $macdSeries = $pre['macd'];
            $macdSignalSeries = $pre['macd_signal'];
            $macdHistSeries = $pre['macd_hist'];
            $atrSeries = $pre['atr'];
        } else {
            $closes = array_map(fn($c) => (float) $c['close'], $entryCandles);
            $highs = array_map(fn($c) => (float) $c['high'], $entryCandles);
            $lows = array_map(fn($c) => (float) $c['low'], $entryCandles);
            $volumes = array_map(fn($c) => (int) $c['volume'], $entryCandles);
            $dates = array_column($entryCandles, 'date');

            $sma20Series = $this->sma($closes, 20);
            $sma50Series = $this->sma($closes, 50);
            $sma200Series = $this->sma($closes, 200);
            $ema20Series = $this->ema($closes, 20);
            $ema50Series = $this->ema($closes, 50);
            $rsiSeries = RsiService::calculate($closes, 14);
            $macdData = $this->calculateMacd($closes, 12, 26, 9);
            $macdSeries = $macdData['macd'];
            $macdSignalSeries = $macdData['signal'];
            $macdHistSeries = $macdData['histogram'];
            $atrSeries = $this->calculateAtrSeries($entryCandles, 14);
        }

        $currClose = $closes[$currIdx];
        $prevClose = $closes[$prevIdx];
        $currHigh = $highs[$currIdx];
        $currLow = $lows[$currIdx];
        $currVol = $volumes[$currIdx];

        // Rata-rata volume 20 candle kausal hingga currIdx & RVOL
        $volStart = max(0, $currIdx - 19);
        $volLen = $currIdx - $volStart + 1;
        $volSlice = array_slice($volumes, $volStart, $volLen);
        $avgVol = $volLen > 0 ? (array_sum($volSlice) / $volLen) : 1.0;
        $rvol = $avgVol > 0 ? round($currVol / $avgVol, 2) : 1.0;

        // ==========================================
        // 1. INDIKATOR: MOVING AVERAGE (SMA & EMA) & S/R
        // ==========================================
        $currSma20 = $sma20Series[$currIdx];
        $currSma50 = $sma50Series[$currIdx];
        $currSma200 = $sma200Series[$currIdx];
        $currEma20 = $ema20Series[$currIdx];
        $currEma50 = $ema50Series[$currIdx];

        // Support & Resistance dinamis berbasis MA dan pivot lokal 30 bar terakhir (kausal)
        $srStart = max(0, $currIdx - 29);
        $srLen = $currIdx - $srStart + 1;
        $recentLows = array_slice($lows, $srStart, $srLen);
        $recentHighs = array_slice($highs, $srStart, $srLen);
        $staticSupport = !empty($recentLows) ? min($recentLows) : $currLow;
        $staticResistance = !empty($recentHighs) ? max($recentHighs) : $currHigh;

        $potentialSupports = array_filter([$currEma20, $currSma50, $currSma200, $staticSupport], fn($v) => $v !== null && $v <= $currClose);
        $nearestSupport = !empty($potentialSupports) ? max($potentialSupports) : $currLow * 0.98;

        $potentialResistances = array_filter([$currEma20, $currSma50, $currSma200, $staticResistance], fn($v) => $v !== null && $v > $currClose);
        $nearestResistance = !empty($potentialResistances) ? min($potentialResistances) : $currHigh * 1.05;

        $maBullish = ($currEma20 !== null && $currSma50 !== null && $currEma20 > $currSma50);
        $priceAboveMa = ($currEma20 !== null && $currClose >= $currEma20 * 0.99);

        // ==========================================
        // 2. INDIKATOR: RSI (RELATIVE STRENGTH INDEX 14)
        // ==========================================
        $currRsi = $rsiSeries[$currIdx] ?? 50.0;
        $prevRsi = $rsiSeries[$prevIdx] ?? 50.0;
        $rsiSlope = $currRsi - $prevRsi;

        $isRsiOversold = ($currRsi <= 35.0);
        $isRsiExtremeOversold = ($currRsi <= 30.0);
        $isRsiBullishZone = ($currRsi >= 45.0 && $currRsi <= 65.0);
        $isRsiOverbought = ($currRsi >= 70.0);

        // ==========================================
        // 3. INDIKATOR: MACD (12, 26, 9)
        // ==========================================
        $currMacd = $macdSeries[$currIdx] ?? 0.0;
        $currMacdSignal = $macdSignalSeries[$currIdx] ?? 0.0;
        $currMacdHist = $macdHistSeries[$currIdx] ?? 0.0;
        $prevMacd = $macdSeries[$prevIdx] ?? 0.0;
        $prevMacdSignal = $macdSignalSeries[$prevIdx] ?? 0.0;
        $prevMacdHist = $macdHistSeries[$prevIdx] ?? 0.0;

        $isMacdBullishCross = ($prevMacd <= $prevMacdSignal && $currMacd > $currMacdSignal);
        $isMacdBearishCross = ($prevMacd >= $prevMacdSignal && $currMacd < $currMacdSignal);
        $isMacdHistogramExpanding = ($currMacdHist > $prevMacdHist && $currMacdHist > 0);
        $isMacdPositive = ($currMacd > 0.0);

        // ==========================================
        // 4. INDIKATOR: FIBONACCI RETRACEMENT & GOLDEN POCKET (kausal hingga currIdx)
        // ==========================================
        $fibStart = max(0, $currIdx - 49);
        $fibSlice = array_slice($entryCandles, $fibStart, $currIdx - $fibStart + 1);
        $fibData = $this->calculateFibonacciLevels($fibSlice, 50);
        $swingHigh = $fibData['swing_high'];
        $swingLow = $fibData['swing_low'];
        $retracePct = $fibData['retrace_pct'];
        $fibLevels = $fibData['levels'];

        // Golden Pocket menurut panduan A+ setup adalah rasio 0.618 - 0.786 (61.8% - 78.6%)
        $isInGoldenPocket = ($retracePct >= 60.0 && $retracePct <= 79.5);
        $isNearGoldenPocket = ($retracePct >= 50.0 && $retracePct < 60.0);
        $isPullback382 = ($retracePct >= 35.0 && $retracePct < 50.0);
        $isDeepDiscount = ($retracePct > 79.5 && $retracePct <= 88.6);

        // ==========================================
        // 4b. DETEKSI CANDLESTICK TRIGGER: BULLISH PIN BAR / HAMMER
        // (Sinyal pembalikan presisi di Confluence Zone sesuai gambar)
        // ==========================================
        $currOpen = (float) $entryCandles[$currIdx]['open'];
        $candleRange = max(0.001, $currHigh - $currLow);
        $candleBody = abs($currClose - $currOpen);
        $lowerWick = min($currClose, $currOpen) - $currLow;
        $upperWick = $currHigh - max($currClose, $currOpen);

        $lowerWickPct = ($lowerWick / $candleRange) * 100;
        $bodyPct = ($candleBody / $candleRange) * 100;

        // Kriteria Bullish Pin Bar: Lower wick minimal 50% dari total candle, body kecil di bagian atas (<= 35%), close dekat high
        $isBullishPinBar = ($lowerWickPct >= 48.0 && $bodyPct <= 38.0 && ($currClose >= $currLow + ($candleRange * 0.55)));

        // Periksa candle sebelumnya (prev candle) juga untuk pin bar / rejection
        $prevOpen = (float) $entryCandles[$prevIdx]['open'];
        $prevHigh = (float) $entryCandles[$prevIdx]['high'];
        $prevLow = (float) $entryCandles[$prevIdx]['low'];
        $prevCandleRange = max(0.001, $prevHigh - $prevLow);
        $prevLowerWick = min($prevClose, $prevOpen) - $prevLow;
        $isPrevBullishPinBar = (($prevLowerWick / $prevCandleRange) >= 0.48 && (abs($prevClose - $prevOpen) / $prevCandleRange) <= 0.38);

        $hasPinBarSignal = $isBullishPinBar || $isPrevBullishPinBar;

        // ==========================================
        // 4c. CEK 3-WAY CONFLUENCE ZONE (EMA 50 + Horizontal Support + Fib Golden Pocket)
        // ==========================================
        $fib618Price = $fibLevels['618'] ?? 0;
        $fib786Price = $fibLevels['786'] ?? 0;
        $inFibPocketZone = ($currLow <= max($fib618Price, $fib786Price) * 1.02 && $currHigh >= min($fib618Price, $fib786Price) * 0.98);

        // Kedekatan harga / support dengan EMA50 (toleransi 3%)
        $nearEma50 = ($currEma50 !== null && abs($currClose - $currEma50) / $currClose <= 0.035);
        $nearHorizSupport = (abs($currClose - $staticSupport) / $currClose <= 0.035);

        // ==========================================
        // 5. MULTI-TIMEFRAME CONFLUENCE (TREN BESAR vs ENTRY - anti-lookahead)
        // ==========================================
        $dailyCurrClose = $currClose;
        $dailyCurrMa50 = null;
        if ($pre !== null && !empty($pre['daily_dates'])) {
            $barDateKey = substr((string) ($dates[$currIdx] ?? ''), 0, 10);
            $dailyDates = $pre['daily_dates'];
            $dIdx = -1;
            $lo = 0;
            $hi = count($dailyDates) - 1;
            while ($lo <= $hi) {
                $mid = intdiv($lo + $hi, 2);
                if ($dailyDates[$mid] <= $barDateKey) {
                    $dIdx = $mid;
                    $lo = $mid + 1;
                } else {
                    $hi = $mid - 1;
                }
            }
            if ($dIdx >= 0) {
                $dailyCurrClose = $pre['daily_closes'][$dIdx] ?? $currClose;
                $dailyCurrMa50 = $pre['daily_sma50'][$dIdx] ?? null;
            }
        } elseif (!empty($dailyCandles)) {
            $dailyCloses = array_map(fn($c) => (float) $c['close'], $dailyCandles);
            $dailySma50 = $this->sma($dailyCloses, 50);
            $dailyCount = count($dailyCloses);
            $dailyCurrClose = $dailyCloses[$dailyCount - 1] ?? $currClose;
            $dailyCurrMa50 = $dailySma50[$dailyCount - 1] ?? null;
        }

        $higherTfTrend = 'SIDEWAYS';
        if ($dailyCurrMa50 !== null) {
            if ($dailyCurrClose > $dailyCurrMa50 * 1.01) {
                $higherTfTrend = 'BULLISH';
            } elseif ($dailyCurrClose < $dailyCurrMa50 * 0.99) {
                $higherTfTrend = 'BEARISH';
            }
        }

        // ==========================================
        // 6. DETEKSI SHAKEOUT LOW & CEK 3-WAY CONFLUENCE SETUP
        // ==========================================
        $isShakeoutLow = false;
        $shakeoutUndercutPct = 0.0;
        if ($currLow < $nearestSupport && $currClose >= $nearestSupport) {
            $shakeoutUndercutPct = round((($nearestSupport - $currLow) / max(0.01, $nearestSupport)) * 100, 2);
            if ($shakeoutUndercutPct >= 0.2 && $shakeoutUndercutPct <= 5.0) {
                $isShakeoutLow = true;
            }
        }

        // A+ Setup Confluence: Berada di Golden Pocket + Dekat EMA50 / Support + Adanya Pin Bar Rejection / Shakeout
        $isAPlusGoldenPocketSetup = ($isInGoldenPocket && ($nearEma50 || $currClose >= ($currEma50 ?? 0) * 0.97) && ($hasPinBarSignal || $isShakeoutLow));

        // ==========================================
        // 7. SKOR KONFLUENSI (CONFLUENCE SCORING 0 - 100)
        // ==========================================
        $score = 0;
        $signalsList = [];

        // Kriteria 1: Multi-Timeframe Higher Trend (Bobot 20)
        if ($higherTfTrend === 'BULLISH') {
            $score += 20;
            $signalsList[] = 'Tren Harian (Higher TF) Bullish di atas MA50';
        }

        // Kriteria 2: Support / Moving Average (Bobot 20)

        if ($isShakeoutLow) {
            $score += 25; // Shakeout Low adalah sinyal konfluensi pembalikan sangat kuat
            $signalsList[] = "⚡ Shakeout Low Terdeteksi (Sweep {$shakeoutUndercutPct}% di bawah Support lalu Rebound)";
        } elseif ($currClose >= $nearestSupport * 0.99 && $currClose <= $nearestSupport * 1.03) {
            $score += 20;
            $signalsList[] = 'Harga bertengger tepat di Dynamic Support MA';
        } elseif ($maBullish && $priceAboveMa) {
            $score += 15;
            $signalsList[] = 'Struktur Moving Average Bullish (EMA20 > SMA50)';
        }

        // Kriteria 3: RSI Momentum & Oversold (Bobot 20)
        if ($isRsiExtremeOversold) {
            $score += 20;
            $signalsList[] = "RSI Oversold Ekstrem ({$currRsi} < 30) - Potensi Pantulan";
        } elseif ($isRsiOversold) {
            $score += 18;
            $signalsList[] = "RSI Jenuh Jual ({$currRsi} <= 35)";
        } elseif ($rsiSlope > 0 && $currRsi >= 40 && $currRsi <= 60) {
            $score += 15;
            $signalsList[] = "RSI Momentum Reversal naik ({$currRsi})";
        }

        // Kriteria 4: MACD Signal (Bobot 20)
        if ($isMacdBullishCross) {
            $score += 20;
            $signalsList[] = 'MACD Bullish Crossover terkonfirmasi (Golden Cross)';
        } elseif ($isMacdHistogramExpanding) {
            $score += 15;
            $signalsList[] = 'Histogram MACD positif dan mengembang';
        } elseif ($currMacdHist > $prevMacdHist && $prevMacdHist < 0) {
            $score += 12;
            $signalsList[] = 'Momentum pelemahan MACD berbalik arah positif';
        }

        // Kriteria 5: Fibonacci Golden Pocket (Bobot 20)
        if ($isAPlusGoldenPocketSetup) {
            $score += 30; // Skor premium untuk Setup A+ Golden Pocket Confluence
            $signalsList[] = "🏆 A+ Setup: Golden Pocket (61.8%-78.6%) + Support/EMA50 + Pin Bar Rejection";
        } elseif ($isInGoldenPocket) {
            $score += 20;
            $signalsList[] = "Area Beli Emas Fibonacci 61.8% - 78.6% Golden Pocket ({$retracePct}%)";
        } elseif ($isNearGoldenPocket || $isPullback382) {
            $score += 14;
            $signalsList[] = "Koreksi Sehat Fibonacci Retracement ({$retracePct}%)";
        }

        // Kriteria 6: Konfirmasi Candlestick Rejection (Bullish Pin Bar / Hammer)
        if ($hasPinBarSignal) {
            $score = min(100, $score + 10);
            $signalsList[] = "🕯️ Bullish Pin Bar / Hammer Rejection Terkonfirmasi";
        }

        // Bonus Volume (RVOL >= 1.2x)
        if ($rvol >= 1.2) {
            $score = min(100, $score + 5);
            $signalsList[] = "Konfirmasi Volume Mantap ({$rvol}x)";
        }

        // ==========================================
        // 7. PENETAPAN AKSI & SINYAL REKOMENDASI
        // ==========================================
        $action = self::ACTION_WAIT;
        $signalTitle = 'Wait & Observe';
        $badgeColor = 'secondary';

        if ($isAPlusGoldenPocketSetup && $score >= 70) {
            $action = self::ACTION_STRONG_BUY;
            $signalTitle = 'A+ Golden Pocket Confluence';
            $badgeColor = 'success';
        } elseif ($score >= 75) {
            $action = self::ACTION_STRONG_BUY;
            $signalTitle = 'Strong Confluence Buy';
            $badgeColor = 'success';
        } elseif ($score >= 60) {
            $action = self::ACTION_BUY;
            $signalTitle = 'Confluence Buy';
            $badgeColor = 'primary';
        } elseif ($isRsiOverbought || $isMacdBearishCross) {
            $action = self::ACTION_SELL;
            $signalTitle = 'Take Profit / Overbought';
            $badgeColor = 'danger';
        } elseif ($higherTfTrend === 'BULLISH' && $priceAboveMa) {
            $action = self::ACTION_HOLD;
            $signalTitle = 'Trend Following (Hold)';
            $badgeColor = 'info text-white';
        }

        // ==========================================
        // 8. KALKULASI TRADING PLAN PRESISI (ENTRY, SL, TP1, TP2, TP3, R:R + KALIBRASI MFE)
        // ==========================================
        $currAtr = (float) ($atrSeries[$currIdx] ?? 0.0);
        if ($currAtr <= 0.0) {
            $currAtr = max($currClose * 0.02, 0.01);
        }

        $entryPrice = $currClose;
        // Entry zone presisi: Antara close Pin Bar dan low rejection candle
        $entryLow = round(min($currClose, $nearestSupport * 0.995, $currLow), 2);
        $entryHigh = round(max($currClose, $nearestSupport * 1.01), 2);
        $entryRange = '$' . number_format($entryLow, 2) . ' - $' . number_format($entryHigh, 2);

        // Stop Loss Presisi: Di bawah wick rejection / Golden Pocket / Support
        $slLow = min($currLow, (float) $entryCandles[$prevIdx]['low']);
        $slReference = min($nearestSupport, $slLow, $fibLevels['786'] ?? $currLow);
        $stopLoss = round($slReference * 0.985, 2); // 1.5% di bawah batas bawah konfluensi
        if ($stopLoss >= $entryPrice) {
            $stopLoss = round($entryPrice * 0.965, 2); // Default max 3.5% risk
        }

        $risk = max(0.01, $entryPrice - $stopLoss);
        $stopLossPct = round(($risk / max(0.01, $entryPrice)) * 100, 2);

        // Base Model 'measured': Swing High + Ekstensi Fibonacci
        $baseTp1 = round(max($entryPrice + ($risk * 1.8), $swingHigh), 2);
        $fibExt1272 = round($swingLow + (($swingHigh - $swingLow) * 1.272), 2);
        $fibExt1618 = round($swingLow + (($swingHigh - $swingLow) * 1.618), 2);
        $baseTp2 = round(max($entryPrice + ($risk * 3.0), $fibExt1272, $fibExt1618), 2);
        $baseTp3 = round(max($baseTp2 + max($risk * 1.2, $currAtr * 1.5), $entryPrice + ($risk * 4.2)), 2);

        $tpModel = !empty($options['tpModel']) ? (string) $options['tpModel'] : 'measured';
        $tpMeta = isset($options['tpMeta']) && is_array($options['tpMeta']) ? $options['tpMeta'] : [];
        $tpCalibrated = false;
        $tpSource = 'Model Fibonacci / Swing (1.8R–4.2R)';

        if ($tpModel !== 'measured') {
            $cal = BacktestMetricsHelper::calibrateLiveTpLevels($entryPrice, $stopLoss, $currAtr, $tpModel, $tpMeta);
            $target1 = (float) $cal['tp1'];
            $target2 = (float) $cal['tp2'];
            $target3 = (float) $cal['tp3'];
            $tpCalibrated = (bool) $cal['tp_calibrated'];
            $tpSource = (string) $cal['tp_source'];
        } elseif (
            $entryPrice > 0.0
            && !empty($tpMeta['mfe_p35']) && (float) $tpMeta['mfe_p35'] > 0.0
            && !empty($tpMeta['mfe_p60']) && (float) $tpMeta['mfe_p60'] > 0.0
        ) {
            $mfe35 = (float) $tpMeta['mfe_p35'];
            $mfe60 = (float) $tpMeta['mfe_p60'];
            $mfe80 = (float) ($tpMeta['mfe_p80'] ?? 0.0);
            $certainty = (float) ($tpMeta['certainty_score'] ?? 0.0);
            $weight = $certainty > 0.0 ? min(0.65, max(0.25, ($certainty / 100.0) * 0.70)) : 0.45;

            $empTp1 = $entryPrice * (1.0 + ($mfe35 / 100.0));
            $empTp2 = $entryPrice * (1.0 + ($mfe60 / 100.0));
            $empTp3 = $entryPrice * (1.0 + (($mfe80 > 0.0 ? $mfe80 : $mfe60 * 1.35) / 100.0));

            $target1 = round(max($entryPrice + ($risk * 0.65), ((1.0 - $weight) * $baseTp1) + ($weight * $empTp1)), 2);
            $target2 = round(max($target1 + ($risk * 0.45), $target1 * 1.01, ((1.0 - $weight) * $baseTp2) + ($weight * $empTp2)), 2);
            $target3 = round(max($target2 + ($risk * 0.55), $target2 * 1.012, ((1.0 - $weight) * $baseTp3) + ($weight * $empTp3)), 2);
            $tpCalibrated = true;
            $tpSource = 'Fibonacci / Swing + Empiris MFE Backtest';
        } else {
            $target1 = $baseTp1;
            $target2 = $baseTp2;
            $target3 = $baseTp3;
        }

        $safeEntry = max(0.01, $entryPrice);
        $target1Pct = round((($target1 - $entryPrice) / $safeEntry) * 100, 2);
        $target2Pct = round((($target2 - $entryPrice) / $safeEntry) * 100, 2);
        $target3Pct = round((($target3 - $entryPrice) / $safeEntry) * 100, 2);

        $rrRatio = round(($target1 - $entryPrice) / $risk, 1);
        $rrTp2 = round(($target2 - $entryPrice) / $risk, 1);

        // Evaluasi guard filter (digunakan oleh backtest & scanner mode terpelajari)
        $trendFilterPass = ($higherTfTrend === 'BULLISH' || ($higherTfTrend !== 'BEARISH' && $priceAboveMa));
        $volumeFilterPass = ($rvol >= 1.0 || $hasPinBarSignal || $isShakeoutLow);

        $learnedCfg = isset($options['learnedConfig']) && is_array($options['learnedConfig']) ? $options['learnedConfig'] : null;
        $learnedMatch = null;
        if ($learnedCfg !== null) {
            $reqMin = (int) ($learnedCfg['min_score'] ?? 60);
            $reqMode = (string) ($learnedCfg['entry_mode'] ?? 'strong_buy');
            $reqTrend = !empty($learnedCfg['trend_filter']);
            $reqVol = !empty($learnedCfg['volume_filter']);
            $modeOk = match ($reqMode) {
                'strong_buy' => ($score >= max($reqMin, 75) || ($isAPlusGoldenPocketSetup && $score >= $reqMin)),
                'a_plus' => ($isAPlusGoldenPocketSetup || $isShakeoutLow || ($isInGoldenPocket && $hasPinBarSignal)) && $score >= $reqMin,
                default => ($score >= $reqMin && in_array($action, [self::ACTION_STRONG_BUY, self::ACTION_BUY], true)),
            };
            $learnedMatch = $modeOk && (!$reqTrend || $trendFilterPass) && (!$reqVol || $volumeFilterPass);
        }

        return [
            'stock_id' => $stock->id,
            'symbol' => $stock->symbol,
            'name' => $stock->name,
            'exchange' => $stock->exchange,
            'sector' => $stock->sector,
            'current_price' => $currClose,
            'date' => $dates[$currIdx],
            'timeframe' => $timeframe,
            // Skor & Sinyal
            'confluence_score' => $score,
            'action' => $action,
            'signal_title' => $signalTitle,
            'badge_color' => $badgeColor,
            'signals_list' => $signalsList,
            // Multi-Timeframe
            'higher_tf_trend' => $higherTfTrend,
            'is_shakeout_low' => $isShakeoutLow,
            'shakeout_undercut_pct' => $shakeoutUndercutPct,
            'trend_filter_pass' => $trendFilterPass,
            'volume_filter_pass' => $volumeFilterPass,
            // Indikator 1: MA & S/R
            'sma_20' => $currSma20 !== null ? round($currSma20, 2) : null,
            'sma_50' => $currSma50 !== null ? round($currSma50, 2) : null,
            'sma_200' => $currSma200 !== null ? round($currSma200, 2) : null,
            'ema_20' => $currEma20 !== null ? round($currEma20, 2) : null,
            'ema_50' => $currEma50 !== null ? round($currEma50, 2) : null,
            'support' => round($nearestSupport, 2),
            'resistance' => round($nearestResistance, 2),
            // Indikator 2: RSI
            'rsi' => round($currRsi, 1),
            'rsi_status' => $currRsi <= 30 ? 'OVERSOLD' : ($currRsi >= 70 ? 'OVERBOUGHT' : 'NEUTRAL'),
            // Indikator 3: MACD
            'macd' => round($currMacd, 3),
            'macd_signal' => round($currMacdSignal, 3),
            'macd_hist' => round($currMacdHist, 3),
            'macd_cross' => $isMacdBullishCross ? 'BULLISH_CROSS' : ($isMacdBearishCross ? 'BEARISH_CROSS' : 'NONE'),
            // Indikator 4: Fibonacci
            'swing_high' => round($swingHigh, 2),
            'swing_low' => round($swingLow, 2),
            'retrace_pct' => $retracePct,
            'fib_levels' => $fibLevels,
            // Sinyal A+ Setup & Candlestick
            'is_a_plus_setup' => $isAPlusGoldenPocketSetup,
            'has_pinbar_signal' => $hasPinBarSignal,
            'is_bullish_pinbar' => $isBullishPinBar,
            'in_golden_pocket' => $isInGoldenPocket,
            'is_near_golden_pocket' => $isNearGoldenPocket,
            // Volume & Volatilitas
            'rvol' => $rvol,
            'atr' => round($currAtr, 4),
            // Trading Plan Presisi
            'entry_price' => $entryPrice,
            'entry_range' => $entryRange,
            'stop_loss' => $stopLoss,
            'stop_loss_pct' => $stopLossPct,
            'target_1' => $target1,
            'target_1_pct' => $target1Pct,
            'target_2' => $target2,
            'target_2_pct' => $target2Pct,
            'target_3' => $target3,
            'target_3_pct' => $target3Pct,
            'rr_ratio' => $rrRatio,
            'rr_tp2' => $rrTp2,
            'tp_model' => $tpModel,
            'tp_calibrated' => $tpCalibrated,
            'tp_source' => $tpSource,
            'used_learned_config' => !empty($options['usedLearnedConfig']),
            'learned_match' => $learnedMatch,
            // Candle Data untuk Chart
            'candles' => $includeChartSeries ? $entryCandles : [],
            'dates' => $includeChartSeries ? $dates : [],
            'sma20_series' => $includeChartSeries ? $sma20Series : [],
            'sma50_series' => $includeChartSeries ? $sma50Series : [],
            'ema20_series' => $includeChartSeries ? $ema20Series : [],
            'rsi_series' => $includeChartSeries ? $rsiSeries : [],
            'macd_series' => $includeChartSeries ? $macdSeries : [],
            'macd_signal_series' => $includeChartSeries ? $macdSignalSeries : [],
            'macd_hist_series' => $includeChartSeries ? $macdHistSeries : [],
        ];
    }

    /**
     * Filter apakah hasil analisis cocok dengan preset yang dipilih.
     */
    private function matchesPreset(array $analysis, string $preset): bool
    {
        return match ($preset) {
            'golden_pocket_a_plus' => !empty($analysis['is_a_plus_setup']),
            'confluence_buy' => ($analysis['confluence_score'] >= 75),
            'shakeout_low' => !empty($analysis['is_shakeout_low']),
            'golden_fib_rsi' => ($analysis['in_golden_pocket'] && $analysis['rsi'] <= 55),
            'macd_bullish_cross' => ($analysis['macd_cross'] === 'BULLISH_CROSS'),
            'oversold_bounce' => ($analysis['rsi'] <= 35),
            'breakout_confluence' => ($analysis['confluence_score'] >= 60 && $analysis['rvol'] >= 1.2),
            'sell_signals' => in_array($analysis['action'], [self::ACTION_SELL], true),
            default => true,
        };
    }

    /**
     * Hitung level Fibonacci Retracement & Extension dari swing high dan swing low.
     */
    private function calculateFibonacciLevels(array $candles, int $lookback = 50): array
    {
        $slice = array_slice($candles, -$lookback);
        $highs = array_map(fn($c) => (float) $c['high'], $slice);
        $lows = array_map(fn($c) => (float) $c['low'], $slice);
        $lastClose = (float) $slice[count($slice) - 1]['close'];

        $maxHigh = max($highs);
        $minLow = min($lows);
        $diff = max(0.01, $maxHigh - $minLow);

        $retracePct = round((($maxHigh - $lastClose) / $diff) * 100, 1);

        $levels = [
            '0'    => round($maxHigh, 2),
            '236'  => round($maxHigh - ($diff * 0.236), 2),
            '382'  => round($maxHigh - ($diff * 0.382), 2),
            '500'  => round($maxHigh - ($diff * 0.500), 2),
            '618'  => round($maxHigh - ($diff * 0.618), 2),
            '786'  => round($maxHigh - ($diff * 0.786), 2),
            '1000' => round($minLow, 2),
            '1272' => round($minLow + ($diff * 1.272), 2),
            '1618' => round($minLow + ($diff * 1.618), 2),
        ];

        return [
            'swing_high' => $maxHigh,
            'swing_low' => $minLow,
            'retrace_pct' => $retracePct,
            'levels' => $levels,
        ];
    }

    /**
     * Hitung MACD (Moving Average Convergence Divergence).
     * Default: Fast=12, Slow=26, Signal=9.
     */
    public function calculateMacd(array $closes, int $fast = 12, int $slow = 26, int $signal = 9): array
    {
        $fastEma = $this->ema($closes, $fast);
        $slowEma = $this->ema($closes, $slow);
        $n = count($closes);

        $macdLine = [];
        $macdValuesForSignal = [];

        for ($i = 0; $i < $n; $i++) {
            if ($fastEma[$i] !== null && $slowEma[$i] !== null) {
                $diff = $fastEma[$i] - $slowEma[$i];
                $macdLine[$i] = $diff;
                $macdValuesForSignal[] = $diff;
            } else {
                $macdLine[$i] = null;
            }
        }

        // Signal line adalah EMA dari garis MACD
        $signalEma = $this->emaDense($macdValuesForSignal, $signal);

        $signalLine = array_fill(0, $n, null);
        $histogram = array_fill(0, $n, null);

        $signalOffset = $n - count($signalEma);
        for ($i = 0; $i < count($signalEma); $i++) {
            $idx = $signalOffset + $i;
            $sigVal = $signalEma[$i];
            $signalLine[$idx] = $sigVal;

            if ($sigVal !== null && $macdLine[$idx] !== null) {
                $histogram[$idx] = round($macdLine[$idx] - $sigVal, 4);
            }
        }

        return [
            'macd' => $macdLine,
            'signal' => $signalLine,
            'histogram' => $histogram,
        ];
    }

    /**
     * Hitung Exponential Moving Average (EMA).
     */
    public function ema(array $values, int $period): array
    {
        $n = count($values);
        $result = array_fill(0, $n, null);
        if ($n < $period || $period <= 0) {
            return $result;
        }

        $multiplier = 2.0 / ($period + 1.0);
        $initialSlice = array_slice($values, 0, $period);
        $sma = array_sum($initialSlice) / $period;
        $result[$period - 1] = $sma;

        $prevEma = $sma;
        for ($i = $period; $i < $n; $i++) {
            $currVal = (float) $values[$i];
            $currentEma = (($currVal - $prevEma) * $multiplier) + $prevEma;
            $result[$i] = $currentEma;
            $prevEma = $currentEma;
        }

        return $result;
    }

    /**
     * EMA helper untuk array yang sudah padat (tanpa leading null).
     */
    private function emaDense(array $values, int $period): array
    {
        $n = count($values);
        $result = array_fill(0, $n, null);
        if ($n < $period || $period <= 0) {
            return $result;
        }

        $multiplier = 2.0 / ($period + 1.0);
        $initialSlice = array_slice($values, 0, $period);
        $sma = array_sum($initialSlice) / $period;
        $result[$period - 1] = $sma;

        $prevEma = $sma;
        for ($i = $period; $i < $n; $i++) {
            $currVal = (float) $values[$i];
            $currentEma = (($currVal - $prevEma) * $multiplier) + $prevEma;
            $result[$i] = $currentEma;
            $prevEma = $currentEma;
        }

        return $result;
    }

    /**
     * Hitung Simple Moving Average (SMA).
     */
    public function sma(array $values, int $period): array
    {
        $result = [];
        $window = [];
        foreach ($values as $v) {
            $window[] = (float) $v;
            if (count($window) > $period) {
                array_shift($window);
            }
            $result[] = count($window) < $period ? null : (array_sum($window) / count($window));
        }
        return $result;
    }

    /**
     * Muat candle data dengan fallback otomatis jika data intraday belum cukup.
     */
    private function loadCandles(int $stockId, int $timeframe, int $lookback): array
    {
        if ($timeframe === self::TIMEFRAME_1D) {
            $prices = DailyPrice::find()
                ->select(['open', 'high', 'low', 'close', 'volume', 'date'])
                ->where(['stock_id' => $stockId])
                ->orderBy(['date' => SORT_DESC])
                ->limit($lookback)
                ->asArray()
                ->all();

            $out = [];
            foreach (array_reverse($prices) as $p) {
                $out[] = [
                    'open' => (float) $p['open'],
                    'high' => (float) $p['high'],
                    'low' => (float) $p['low'],
                    'close' => (float) $p['close'],
                    'volume' => (int) $p['volume'],
                    'date' => $p['date'],
                ];
            }
            return $out;
        }

        // Intraday logic dengan validasi kecukupan bar hasil agregasi
        try {
            $rows = IntradayPrice::find()
                ->select(['open', 'high', 'low', 'close', 'volume', 'datetime'])
                ->where(['stock_id' => $stockId])
                ->orderBy(['datetime' => SORT_DESC])
                ->limit(max($lookback * 4, 120))
                ->asArray()
                ->all();

            if (count($rows) >= 20) {
                $base = [];
                foreach (array_reverse($rows) as $p) {
                    $base[] = [
                        'open' => (float) $p['open'],
                        'high' => (float) $p['high'],
                        'low' => (float) $p['low'],
                        'close' => (float) $p['close'],
                        'volume' => (int) $p['volume'],
                        'date' => $p['datetime'],
                    ];
                }
                $per = match ($timeframe) {
                    self::TIMEFRAME_4H => 4,
                    self::TIMEFRAME_2H => 2,
                    default => 1,
                };
                $candles = $this->aggregate($base, $per);
                if (count($candles) >= 50) {
                    return array_slice($candles, -$lookback);
                }
            }
        } catch (\Throwable $e) {
            // fallback
        }

        return $this->loadCandles($stockId, self::TIMEFRAME_1D, $lookback);
    }

    /**
     * Agregasi lilin 1H -> 2H/4H.
     */
    private function aggregate(array $base, int $per): array
    {
        if ($per <= 1) {
            return $base;
        }
        $out = [];
        $n = count($base);
        for ($i = 0; $i < $n; $i += $per) {
            $chunk = array_slice($base, $i, $per);
            if (empty($chunk)) {
                continue;
            }
            $open = $chunk[0]['open'];
            $close = $chunk[count($chunk) - 1]['close'];
            $high = max(array_column($chunk, 'high'));
            $low = min(array_column($chunk, 'low'));
            $vol = array_sum(array_column($chunk, 'volume'));
            $date = $chunk[count($chunk) - 1]['date'];
            $out[] = [
                'open' => (float) $open,
                'high' => (float) $high,
                'low' => (float) $low,
                'close' => (float) $close,
                'volume' => (int) $vol,
                'date' => $date,
            ];
        }
        return $out;
    }
}
