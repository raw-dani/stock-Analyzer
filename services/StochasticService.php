<?php

declare(strict_types=1);

namespace app\services;

use app\models\DailyPrice;
use app\models\IntradayPrice;
use app\models\Stock;
use Yii;

/**
 * Service Analisis & Scanner Stochastic Oscillator Strategy.
 *
 * Mengidentifikasi momentum, titik jenuh jual/beli, dan pembalikan arah melalui:
 * - 🚀 Bullish Golden Cross in Oversold (%K memotong ke atas %D di area < 20)
 * - 🎯 Regular Bullish Divergence (Pembalikan arah harga naik yang kuat)
 * - 📈 Hidden Bullish Divergence (Konfirmasi kelanjutan tren naik / Buy on Dip)
 * - 🌊 Oversold Reversal (%K keluar dari area jenuh jual menuju ke atas level 20)
 * - ⚡ Bullish 50-Level Cross (Konfirmasi momentum ekspansi bullish)
 * - ⚠️ Bearish Death Cross in Overbought (%K memotong ke bawah %D di area > 80)
 * - 🔻 Regular Bearish Divergence (Peringatan pembalikan arah turun / Take Profit)
 * - 🔥 Overbought Exhaustion (Keluar dari area jenuh beli ke bawah level 80)
 *
 * Dilengkapi kalkulasi harga Entry, Stop Loss, Target Profit (TP1 & TP2), serta Risk/Reward Ratio.
 */
final class StochasticService
{
    public const TIMEFRAME_1D = 24;
    public const TIMEFRAME_4H = 4;
    public const TIMEFRAME_2H = 2;
    public const TIMEFRAME_1H = 1;

    // Sinyal Utama
    public const SIGNAL_SHAKEOUT_LOW           = 'SHAKEOUT_LOW';
    public const SIGNAL_GOLDEN_CROSS_OVERSOLD  = 'GOLDEN_CROSS_OVERSOLD';
    public const SIGNAL_BULLISH_DIVERGENCE     = 'BULLISH_DIVERGENCE';
    public const SIGNAL_HIDDEN_BULLISH_DIV     = 'HIDDEN_BULLISH_DIV';
    public const SIGNAL_OVERSOLD_BOUNCE        = 'OVERSOLD_BOUNCE';
    public const SIGNAL_BULLISH_50_CROSS       = 'BULLISH_50_CROSS';
    public const SIGNAL_DEATH_CROSS_OVERBOUGHT = 'DEATH_CROSS_OVERBOUGHT';
    public const SIGNAL_BEARISH_DIVERGENCE     = 'BEARISH_DIVERGENCE';
    public const SIGNAL_OVERBOUGHT_REVERSAL    = 'OVERBOUGHT_REVERSAL';
    public const SIGNAL_NEUTRAL                = 'NEUTRAL';

    // Aksi Trading
    public const ACTION_STRONG_BUY  = 'STRONG_BUY';
    public const ACTION_BUY         = 'BUY';
    public const ACTION_TAKE_PROFIT = 'TAKE_PROFIT';
    public const ACTION_SELL        = 'SELL';
    public const ACTION_WATCH       = 'WATCH';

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
     * Daftar preset strategi untuk filter scanner.
     */
    public static function getStrategyPresets(): array
    {
        return [
            'all' => 'Semua Saham & Kondisi',
            'quick_3pct' => '⚡ Quick +3% Rebound (Intraday)',
            'buy_all' => 'Semua Sinyal Beli (Buy Signals)',
            'shakeout_low' => '🛡️ Shakeout Low (False Breakdown & Reclaim)',
            'golden_cross_oversold' => '🚀 Golden Cross di Oversold (< 20)',
            'bullish_divergence' => '🎯 Regular Bullish Divergence',
            'hidden_bullish' => '📈 Hidden Bullish Divergence (Buy on Dip)',
            'fib_pocket' => '🎯 Fib Golden Zone (50% - 61.8%)',
            'oversold_zone' => '🌊 Berada di Area Oversold (%K < 20)',
            'bullish_50_cross' => '⚡ Cross Level 50 ke Atas',
            'sell_all' => 'Semua Sinyal Jual / Take Profit',
            'death_cross_overbought' => '⚠️ Death Cross di Overbought (> 80)',
            'bearish_divergence' => '🔻 Regular Bearish Divergence',
            'overbought_zone' => '🔥 Berada di Area Overbought (%K > 80)',
        ];
    }

    /**
     * Scan seluruh saham aktif berdasarkan parameter Stochastic Oscillator.
     *
     * @param array $options Filter options
     * @return array<int, array<string, mixed>>
     */
    public function scanAll(array $options = []): array
    {
        @ini_set('memory_limit', '512M');
        @ini_set('max_execution_time', '300');
        @set_time_limit(300);
        $strategy     = $options['strategy'] ?? 'all';
        $minRr        = (float) ($options['minRr'] ?? 0.0);
        $minConf      = (int) ($options['minConf'] ?? 0);
        $exchange     = $options['exchange'] ?? null;
        $sector       = $options['sector'] ?? null;
        $symbolSearch = $options['symbol'] ?? null;
        $timeframe    = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $periodK      = max(3, min(50, (int) ($options['periodK'] ?? 14)));
        $smoothK      = max(1, min(15, (int) ($options['smoothK'] ?? 3)));
        $periodD      = max(1, min(15, (int) ($options['periodD'] ?? 3)));
        $lookback     = (int) ($options['lookback'] ?? 80);
        $learnedOverrides = is_array($options['learnedOverrides'] ?? null) ? $options['learnedOverrides'] : [];

        // Smart Version Caching
        $cache = Yii::$app->cache;
        $dataVersion = ScannerCacheService::getDataVersion($timeframe);
        $cacheKey = 'stochastic_scan_' . md5(json_encode([
            'ver' => $dataVersion,
            'strategy' => $strategy,
            'minRr' => $minRr,
            'minConf' => $minConf,
            'exchange' => $exchange,
            'sector' => $sector,
            'symbol' => $symbolSearch,
            'tf' => $timeframe,
            'k' => $periodK,
            'sk' => $smoothK,
            'd' => $periodD,
            'lb' => $lookback,
            'learned' => empty($learnedOverrides) ? '0' : md5(json_encode($learnedOverrides)),
        ]));

        if ($cache && !isset($options['nocache'])) {
            $cached = $cache->get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $stockQuery = Stock::find()->where(['active' => true]);
        if (!empty($exchange)) {
            $stockQuery->andWhere(['exchange' => $exchange]);
        }
        if (!empty($sector) && $sector !== 'all') {
            $stockQuery->andWhere(['sector' => $sector]);
        }
        if (!empty($symbolSearch)) {
            $stockQuery->andWhere(['like', 'symbol', strtoupper(trim($symbolSearch))]);
        }

        $stocks = $stockQuery->orderBy(['symbol' => SORT_ASC])->all();
        $results = [];

        foreach ($stocks as $stock) {
            $sid = (int) $stock->id;
            $ov = $learnedOverrides[$sid] ?? null;

            $analysis = $this->analyzeStock($sid, [
                'timeframe'     => $timeframe,
                'periodK'       => is_array($ov) ? (int) ($ov['period_k'] ?? $periodK) : $periodK,
                'smoothK'       => is_array($ov) ? (int) ($ov['smooth_k'] ?? $smoothK) : $smoothK,
                'periodD'       => is_array($ov) ? (int) ($ov['period_d'] ?? $periodD) : $periodD,
                'tpModel'       => is_array($ov) ? ($ov['tp_model'] ?? null) : null,
                'learnedTpMeta' => is_array($ov) && is_array($ov['tp_meta'] ?? null) ? $ov['tp_meta'] : [],
                'usedLearned'   => $ov !== null,
                'lookback'      => $lookback,
            ]);

            if ($analysis === null) {
                continue;
            }

            // Filter strategi
            if (!$this->matchesStrategyFilter($analysis, $strategy)) {
                continue;
            }

            // Filter Risk / Reward
            if ($minRr > 0.0 && ($analysis['risk_reward_ratio'] ?? 0.0) < $minRr) {
                continue;
            }

            // Filter Confidence
            if ($minConf > 0 && ($analysis['confidence_score'] ?? 0) < $minConf) {
                continue;
            }

            $results[] = $analysis;
        }

        // Sorting default: Sinyal Beli terbaik di atas, lalu berdasarkan Win-Rate Score & RR
        usort($results, function ($a, $b) {
            $actionRank = [
                self::ACTION_STRONG_BUY => 5,
                self::ACTION_BUY => 4,
                self::ACTION_WATCH => 3,
                self::ACTION_TAKE_PROFIT => 2,
                self::ACTION_SELL => 1,
            ];
            $rA = $actionRank[$a['action']] ?? 0;
            $rB = $actionRank[$b['action']] ?? 0;
            if ($rA !== $rB) {
                return $rB <=> $rA;
            }
            $scoreA = $a['confidence_score'] ?? 0;
            $scoreB = $b['confidence_score'] ?? 0;
            if ($scoreA !== $scoreB) {
                return $scoreB <=> $scoreA;
            }
            return ($b['risk_reward_ratio'] ?? 0) <=> ($a['risk_reward_ratio'] ?? 0);
        });

        if ($cache) {
            $cache->set($cacheKey, $results, 600); // 10 menit
        }

        return $results;
    }

    /**
     * Muat candle teragregasi session-aware & bebas noise untuk analisis dan backtest.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: bool}
     */
    public function getAnalysisCandles(int $stockId, int $timeframe = self::TIMEFRAME_1D, int $lookback = 300, int $minRequired = 30): array
    {
        return $this->loadCandles($stockId, $timeframe, $lookback, $minRequired);
    }

    /**
     * Analisis Stochastic komprehensif untuk satu saham.
     *
     * @param int $stockId
     * @param array $options
     * @return array<string, mixed>|null
     */
    public function analyzeStock(int $stockId, array $options = []): ?array
    {
        $timeframe   = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $periodK     = max(3, min(50, (int) ($options['periodK'] ?? 14)));
        $smoothK     = max(1, min(15, (int) ($options['smoothK'] ?? 3)));
        $periodD     = max(1, min(15, (int) ($options['periodD'] ?? 3)));
        $lookback    = (int) ($options['lookback'] ?? 80);
        $usedLearned = !empty($options['usedLearned']);

        $stock = Stock::findOne($stockId);
        if ($stock === null) {
            return null;
        }

        $minCandles = max($periodK + $smoothK + $periodD + 10, 45);
        [$candles, $isFallback] = $this->loadCandles($stockId, $timeframe, $lookback + max($periodK, 50), $minCandles);

        if (count($candles) < ($periodK + $smoothK + $periodD + 5)) {
            return null;
        }

        $highs   = array_map(fn($c) => (float) $c['high'], $candles);
        $lows    = array_map(fn($c) => (float) $c['low'], $candles);
        $closes  = array_map(fn($c) => (float) $c['close'], $candles);
        $volumes = array_map(fn($c) => (int) $c['volume'], $candles);
        $dates   = array_map(fn($c) => (string) $c['date'], $candles);

        // Hitung seri Stochastic (%K dan %D) + Konteks Tren (EMA20 / SMA50)
        $stoch = $this->calculateStochastic($highs, $lows, $closes, $periodK, $smoothK, $periodD);
        $kSeries = $stoch['k'];
        $dSeries = $stoch['d'];
        $ema20Series = $this->calculateEma($closes, 20);
        $ma50Series  = $this->calculateSma($closes, 50);

        $n = count($candles);
        $idx = $n - 1;

        $currCandle = $candles[$idx];
        $prevCandle = $candles[$idx - 1];

        $currClose = (float) $currCandle['close'];
        $currHigh  = (float) $currCandle['high'];
        $currLow   = (float) $currCandle['low'];
        $currOpen  = (float) $currCandle['open'];
        $currVol   = (int) $currCandle['volume'];

        $currK = $kSeries[$idx];
        $currD = $dSeries[$idx];
        $prevK = $kSeries[$idx - 1];
        $prevD = $dSeries[$idx - 1];

        if ($currK === null || $currD === null || $prevK === null || $prevD === null) {
            return null;
        }

        $currEma20 = $ema20Series[$idx] ?? null;
        $currMa50  = $ma50Series[$idx] ?? null;
        $isAboveEma20 = ($currEma20 !== null) ? ($currClose >= $currEma20) : true;
        $isAboveMa50  = ($currMa50 !== null) ? ($currClose >= $currMa50) : true;
        if ($isAboveEma20 && $isAboveMa50) {
            $trendBias = 'STRONG_BULLISH';
        } elseif ($isAboveMa50 || $isAboveEma20) {
            $trendBias = 'BULLISH';
        } elseif (!$isAboveEma20 && !$isAboveMa50) {
            $trendBias = 'BEARISH';
        } else {
            $trendBias = 'NEUTRAL';
        }

        // Relative Volume (RVOL 20)
        $volSlice = array_slice($volumes, max(0, $idx - 20), 20);
        $avgVol20 = count($volSlice) > 0 ? max(1.0, array_sum($volSlice) / count($volSlice)) : 1.0;
        $rvol = round($currVol / $avgVol20, 2);

        // ATR 14 + Candlestick Reversal + Fibonacci Golden Zone
        $atr = $this->calculateAtr($candles, 14);
        $candlePattern = $this->detectCandlePattern($currCandle, $prevCandle);
        $fib = $this->calculateFibContext($candles, $currClose);

        // Quick Rebound (+3% Target Cepat)
        $isIntraday = ($timeframe <= self::TIMEFRAME_4H);
        $atrPct = $currClose > 0 ? round(($atr / $currClose) * 100, 2) : 0.0;
        $quickTargetPrice = round($currClose * 1.03, 2);
        $quickTightSl = round($currClose * 0.988, 2);

        // Swing high resistance 20 bar terakhir
        $highSlice20 = array_map(fn ($c) => (float) $c['high'], array_slice($candles, -20));
        $swingHigh20 = !empty($highSlice20) ? max($highSlice20) : $currClose * 1.05;
        $roomToResistancePct = $currClose > 0 ? round((($swingHigh20 - $currClose) / $currClose) * 100, 2) : 0.0;

        // Deteksi Divergence & Shakeout Low
        $divergence = $this->detectDivergence($closes, $kSeries, 30);
        $shakeoutData = $this->detectShakeoutLow($candles, $kSeries, $dSeries, 30);

        // Evaluasi Sinyal & Rencana Trading
        $signalData = $this->evaluateSignal(
            $currK,
            $currD,
            $prevK,
            $prevD,
            $divergence,
            $shakeoutData,
            $rvol,
            $currClose,
            $currOpen
        );

        $tpModel = isset($options['tpModel']) && $options['tpModel'] !== '' ? (string) $options['tpModel'] : null;
        $learnedTpMeta = is_array($options['learnedTpMeta'] ?? null) ? $options['learnedTpMeta'] : [];
        $tradePlan = $this->calculateTradePlan(
            $currClose,
            $currLow,
            $currHigh,
            $atr,
            $signalData['action'],
            $signalData['signal'],
            $shakeoutData,
            $tpModel,
            $learnedTpMeta
        );

        // Bonus confidence untuk konfirmasi Trend EMA20/MA50, Candlestick, & Fib Golden Zone
        $confScore = (int) $signalData['confidence_score'];
        if ($isAboveMa50) $confScore += 4;
        if ($candlePattern['signal'] === 'BULLISH' && in_array($signalData['action'], [self::ACTION_BUY, self::ACTION_STRONG_BUY], true)) $confScore += 4;
        if ($fib['is_golden_pocket'] && in_array($signalData['action'], [self::ACTION_BUY, self::ACTION_STRONG_BUY], true)) $confScore += 4;
        $confScore = max(15, min(99, $confScore));

        // Evaluasi Quick Rebound (+3%) untuk Intraday (1H/2H/4H)
        $isQuickBullish = in_array($signalData['action'], [self::ACTION_STRONG_BUY, self::ACTION_BUY], true)
            || !empty($shakeoutData['detected'])
            || $divergence['type'] === 'BULLISH_REGULAR'
            || ($currK <= 30.0 && $currK > $prevK);

        $isQuickRebound = false;
        $quickReboundScore = 0;
        if ($isIntraday && $isQuickBullish) {
            $score = 60;
            if ($roomToResistancePct >= 3.0) $score += 15;
            if ($rvol >= 1.2) $score += 10;
            if ($currClose >= $currOpen || $candlePattern['signal'] === 'BULLISH') $score += 10;
            if (!empty($shakeoutData['detected']) || $divergence['type'] === 'BULLISH_REGULAR' || $fib['is_golden_pocket']) $score += 10;
            $quickReboundScore = min(99, $score);

            if ($quickReboundScore >= 75 && $roomToResistancePct >= 2.5) {
                $isQuickRebound = true;
            }
        }

        // Checklist 6-Point Validasi (RSI-Parity)
        $checklist = $this->buildChecklist(
            $currK,
            $currD,
            $prevK,
            $isAboveEma20,
            $isAboveMa50,
            $candlePattern['signal'],
            $fib['is_golden_pocket'],
            $rvol,
            (float) $tradePlan['risk_reward_ratio'],
            $divergence,
            $shakeoutData
        );

        // Potong array seri untuk chart sesuai lookback
        $chartCandles = array_slice($candles, -$lookback);
        $chartDates   = array_slice($dates, -$lookback);
        $chartK       = array_slice($kSeries, -$lookback);
        $chartD       = array_slice($dSeries, -$lookback);

        return [
            'stock_id' => $stock->id,
            'symbol' => $stock->symbol,
            'name' => $stock->name,
            'exchange' => $stock->exchange,
            'sector' => $stock->sector,
            'timeframe' => $timeframe,
            'period_k' => $periodK,
            'smooth_k' => $smoothK,
            'period_d' => $periodD,
            'used_learned' => $usedLearned,
            'is_fallback_tf' => $isFallback,
            'current_price' => $currClose,
            'change_pct' => $prevCandle['close'] > 0 ? round((($currClose - (float)$prevCandle['close']) / (float)$prevCandle['close']) * 100, 2) : 0.0,
            'volume' => $currVol,
            'rvol' => $rvol,
            'curr_k' => round($currK, 2),
            'curr_d' => round($currD, 2),
            'prev_k' => round($prevK, 2),
            'prev_d' => round($prevD, 2),
            'is_oversold' => $currK < 20.0,
            'is_overbought' => $currK > 80.0,
            'zone' => $currK < 20.0 ? 'OVERSOLD' : ($currK > 80.0 ? 'OVERBOUGHT' : 'NEUTRAL'),

            // Trend EMA20/MA50, Candlestick & Fibonacci Confluence (RSI-Parity)
            'ema20' => $currEma20 !== null ? round($currEma20, 2) : null,
            'ma50' => $currMa50 !== null ? round($currMa50, 2) : null,
            'is_above_ema20' => $isAboveEma20,
            'is_above_ma50' => $isAboveMa50,
            'trend_bias' => $trendBias,
            'candle_pattern' => $candlePattern['name'],
            'candle_signal' => $candlePattern['signal'],
            'swing_high' => $fib['swing_high'],
            'swing_low' => $fib['swing_low'],
            'fib382' => $fib['fib382'],
            'fib50' => $fib['fib50'],
            'fib618' => $fib['fib618'],
            'is_golden_pocket' => $fib['is_golden_pocket'],
            'checklist' => $checklist,

            'divergence' => $divergence,
            'shakeout_low' => $shakeoutData,
            'signal' => $signalData['signal'],
            'action' => $signalData['action'],
            'strategy_name' => $signalData['strategy_name'],
            'strategy_badge' => $signalData['strategy_badge'],
            'description' => $signalData['description'],
            'confidence_score' => $confScore,
            'entry_price' => $tradePlan['entry'],
            'stop_loss' => $tradePlan['stop_loss'],
            'stop_loss_pct' => $tradePlan['stop_loss_pct'],
            'target_profit_1' => $tradePlan['tp1'],
            'target_profit_1_pct' => $tradePlan['tp1_pct'],
            'target_profit_2' => $tradePlan['tp2'],
            'target_profit_2_pct' => $tradePlan['tp2_pct'],
            'target_profit_3' => $tradePlan['tp3'] ?? null,
            'target_profit_3_pct' => $tradePlan['tp3_pct'] ?? null,
            'tp_model' => $tradePlan['tp_model'] ?? null,
            'tp_calibrated' => $tradePlan['tp_calibrated'] ?? false,
            'tp_source' => $tradePlan['tp_source'] ?? null,
            'risk_reward_ratio' => $tradePlan['risk_reward_ratio'],
            'candles' => $chartCandles,
            'dates' => $chartDates,
            'k_series' => $chartK,
            'd_series' => $chartD,

            // Fitur Intraday Quick Rebound (+3% Cepat)
            'is_quick_rebound' => $isQuickRebound,
            'quick_rebound_score' => $quickReboundScore,
            'quick_target_price' => $quickTargetPrice,
            'quick_tight_sl' => $quickTightSl,
            'room_to_resistance_pct' => $roomToResistancePct,
            'atr_pct' => $atrPct,
        ];
    }

    /**
     * Hitung seri Stochastic Oscillator (%K & %D).
     *
     * @param float[] $highs
     * @param float[] $lows
     * @param float[] $closes
     * @param int $periodK
     * @param int $smoothK
     * @param int $periodD
     * @return array{k: (float|null)[], d: (float|null)[]}
     */
    public function calculateStochastic(
        array $highs,
        array $lows,
        array $closes,
        int $periodK = 14,
        int $smoothK = 3,
        int $periodD = 3
    ): array {
        $n = count($closes);
        $fastK = array_fill(0, $n, null);
        $slowK = array_fill(0, $n, null);
        $slowD = array_fill(0, $n, null);

        if ($n < $periodK) {
            return ['k' => $slowK, 'd' => $slowD];
        }

        // 1. Hitung Fast %K = (Close - Lowest Low) / (Highest High - Lowest Low) * 100
        for ($i = $periodK - 1; $i < $n; $i++) {
            $sliceHighs = array_slice($highs, $i - $periodK + 1, $periodK);
            $sliceLows  = array_slice($lows, $i - $periodK + 1, $periodK);

            $hh = max($sliceHighs);
            $ll = min($sliceLows);
            $range = $hh - $ll;

            if ($range > 0.0) {
                $fastK[$i] = (($closes[$i] - $ll) / $range) * 100.0;
            } else {
                $fastK[$i] = 50.0;
            }
        }

        // 2. Hitung Slow %K = SMA dari Fast %K dengan periode smoothK
        for ($i = $periodK - 1 + $smoothK - 1; $i < $n; $i++) {
            $sum = 0.0;
            $valid = true;
            for ($j = 0; $j < $smoothK; $j++) {
                $val = $fastK[$i - $j];
                if ($val === null) {
                    $valid = false;
                    break;
                }
                $sum += $val;
            }
            if ($valid) {
                $slowK[$i] = round($sum / $smoothK, 2);
            }
        }

        // 3. Hitung Slow %D = SMA dari Slow %K dengan periode periodD
        for ($i = $periodK - 1 + $smoothK - 1 + $periodD - 1; $i < $n; $i++) {
            $sum = 0.0;
            $valid = true;
            for ($j = 0; $j < $periodD; $j++) {
                $val = $slowK[$i - $j];
                if ($val === null) {
                    $valid = false;
                    break;
                }
                $sum += $val;
            }
            if ($valid) {
                $slowD[$i] = round($sum / $periodD, 2);
            }
        }

        return ['k' => $slowK, 'd' => $slowD];
    }

    /**
     * Deteksi Regular & Hidden Divergence antara Harga dan Stochastic.
     *
     * @param float[] $closes
     * @param (float|null)[] $kSeries
     * @param int $lookback
     * @return array{type: string|null, name: string|null, quality: string|null}
     */
    public function detectDivergence(array $closes, array $kSeries, int $lookback = 30): array
    {
        $n = count($closes);
        if ($n < 25) {
            return ['type' => null, 'name' => null, 'quality' => null];
        }

        $currClose = $closes[$n - 1];
        $currK     = $kSeries[$n - 1];

        if ($currK === null) {
            return ['type' => null, 'name' => null, 'quality' => null];
        }

        // Cari swing low & swing high terdekat di lookback
        $searchLen = min($lookback, $n - 5);
        $minPriceIdx = null;
        $minPriceVal = PHP_FLOAT_MAX;
        $minKVal = PHP_FLOAT_MAX;

        for ($i = $n - $searchLen; $i < $n - 3; $i++) {
            if ($closes[$i] < $minPriceVal) {
                $minPriceVal = $closes[$i];
                $minPriceIdx = $i;
            }
        }

        if ($minPriceIdx !== null && isset($kSeries[$minPriceIdx]) && $kSeries[$minPriceIdx] !== null) {
            $prevK = $kSeries[$minPriceIdx];

            // 1. Regular Bullish Divergence: Harga buat Lower Low, tapi %K buat Higher Low di zona Oversold
            if ($currClose <= $minPriceVal * 1.01 && $currK >= $prevK + 5.0 && $prevK <= 30.0) {
                return [
                    'type' => 'BULLISH_REGULAR',
                    'name' => '🎯 Regular Bullish Divergence',
                    'quality' => 'HIGH',
                ];
            }

            // 2. Hidden Bullish Divergence: Harga buat Higher Low, tapi %K buat Lower Low (Uptrend continuation)
            if ($currClose > $minPriceVal * 1.02 && $currK < $prevK - 3.0 && $currK <= 45.0) {
                return [
                    'type' => 'BULLISH_HIDDEN',
                    'name' => '📈 Hidden Bullish Divergence',
                    'quality' => 'MEDIUM',
                ];
            }
        }

        // Cari swing high untuk Bearish Divergence
        $maxPriceVal = -PHP_FLOAT_MAX;
        $maxPriceIdx = null;
        for ($i = $n - $searchLen; $i < $n - 3; $i++) {
            if ($closes[$i] > $maxPriceVal) {
                $maxPriceVal = $closes[$i];
                $maxPriceIdx = $i;
            }
        }

        if ($maxPriceIdx !== null && isset($kSeries[$maxPriceIdx]) && $kSeries[$maxPriceIdx] !== null) {
            $prevHighK = $kSeries[$maxPriceIdx];

            // Regular Bearish Divergence: Harga buat Higher High, tapi %K buat Lower High di area Overbought
            if ($currClose >= $maxPriceVal * 0.99 && $currK <= $prevHighK - 5.0 && $prevHighK >= 70.0) {
                return [
                    'type' => 'BEARISH_REGULAR',
                    'name' => '🔻 Regular Bearish Divergence',
                    'quality' => 'HIGH',
                ];
            }
        }

        return ['type' => null, 'name' => null, 'quality' => null];
    }

    /**
     * Deteksi Pola Shakeout Low (Spring / False Breakdown & Reclaim).
     *
     * Karakteristik Wyckoff Spring / Shakeout Low:
     * 1. Terbentuk swing low support pada 6 - 32 candle sebelumnya ($supportLow).
     * 2. Pada candle terkini atau candle sebelumnya, harga mengalami downthrust menembus low support
     *    (terjadi liquidity sweep untuk memicu stop-loss ritel).
     * 3. Terjadi penolakan keras (reclaim): Harga ditutup kembali di atas support atau membentuk
     *    candle hammer/pin bar dengan lower wick panjang (>= 40% range candle).
     * 4. Konfirmasi Stochastic: Osilator berada di area jenuh jual (%K <= 35) dan mulai melengkung
     *    naik (%K > %D atau %K > prev %K) yang mengindikasikan akumulasi institusional / smart money.
     *
     * @param array<int, array<string, mixed>> $candles
     * @param (float|null)[] $kSeries
     * @param (float|null)[] $dSeries
     * @param int $lookback
     * @return array<string, mixed>
     */
    public function detectShakeoutLow(
        array $candles,
        array $kSeries,
        array $dSeries,
        int $lookback = 30
    ): array {
        $n = count($candles);
        if ($n < 20) {
            return ['detected' => false];
        }

        $idx = $n - 1;
        $currCandle = $candles[$idx];
        $prevCandle = $candles[$idx - 1];

        $currClose = (float) $currCandle['close'];
        $currLow   = (float) $currCandle['low'];
        $currHigh  = (float) $currCandle['high'];
        $currOpen  = (float) $currCandle['open'];
        $currRange = max(0.0001, $currHigh - $currLow);

        // Cari swing low support dalam 6 s/d 32 bar sebelum bar pengujian
        $searchStart = max(0, $n - min($lookback + 5, 35));
        $searchEnd   = $n - 3;
        if ($searchEnd <= $searchStart) {
            return ['detected' => false];
        }

        $minSupportLow = PHP_FLOAT_MAX;
        $minSupportIdx = null;

        for ($i = $searchStart; $i <= $searchEnd; $i++) {
            $lowVal = (float) $candles[$i]['low'];
            if ($lowVal < $minSupportLow) {
                $minSupportLow = $lowVal;
                $minSupportIdx = $i;
            }
        }

        if ($minSupportIdx === null || $minSupportLow <= 0) {
            return ['detected' => false];
        }

        $currK = $kSeries[$idx] ?? null;
        $currD = $dSeries[$idx] ?? null;
        $prevK = $kSeries[$idx - 1] ?? null;

        if ($currK === null || $currD === null) {
            return ['detected' => false];
        }

        // Skenario 1: Bar terkini (curr) melakukan sweep low dan reclaim
        $isSweepCurr = ($currLow < $minSupportLow);
        $isReclaimCurr = ($currClose >= $minSupportLow * 0.996);
        $lowerWickCurr = ($currClose >= $currOpen) ? ($currOpen - $currLow) : ($currClose - $currLow);
        $isHammerCurr = ($lowerWickCurr / $currRange >= 0.40);

        // Skenario 2: Bar kemarin (prev) yang melakukan sweep, dan bar terkini reclaim di atas support
        $prevLow = (float) $prevCandle['low'];
        $prevClose = (float) $prevCandle['close'];
        $isSweepPrev = ($prevLow < $minSupportLow);
        $isReclaimAfterPrev = ($currClose >= $minSupportLow && $currClose > $prevLow);

        $isShakeout = false;
        $shakeoutLow = $currLow;
        $shakeoutBar = 'CURRENT';

        if ($isSweepCurr && ($isReclaimCurr || $isHammerCurr)) {
            $isShakeout = true;
            $shakeoutLow = $currLow;
            $shakeoutBar = 'CURRENT';
        } elseif ($isSweepPrev && $isReclaimAfterPrev) {
            $isShakeout = true;
            $shakeoutLow = $prevLow;
            $shakeoutBar = 'PREVIOUS';
        }

        if (!$isShakeout) {
            return ['detected' => false];
        }

        // Konfirmasi Stochastic: Harus berada di zona jenuh jual (%K <= 35) atau baru keluar dari oversold
        $stochOversoldOrHook = ($currK <= 35.0 || ($prevK !== null && $prevK <= 25.0));
        if (!$stochOversoldOrHook) {
            return ['detected' => false];
        }

        $sweepPct = round((($minSupportLow - $shakeoutLow) / $minSupportLow) * 100, 2);

        return [
            'detected' => true,
            'support_level' => round($minSupportLow, 2),
            'shakeout_low' => round($shakeoutLow, 2),
            'reclaim_price' => round($currClose, 2),
            'sweep_pct' => $sweepPct,
            'shakeout_bar' => $shakeoutBar,
            'curr_k' => round($currK, 1),
            'curr_d' => round($currD, 1),
            'is_golden_cross' => ($currK > $currD),
        ];
    }

    /**
     * Evaluasi sinyal trading Stochastic.
     */
    private function evaluateSignal(
        float $currK,
        float $currD,
        float $prevK,
        float $prevD,
        array $divergence,
        array $shakeoutData,
        float $rvol,
        float $currClose,
        float $currOpen
    ): array {
        $isCrossUp   = ($prevK <= $prevD && $currK > $currD);
        $isCrossDown = ($prevK >= $prevD && $currK < $currD);
        $isBullishCandle = ($currClose >= $currOpen);

        // 1. SHAKEOUT LOW REVERSAL (SPRING / FALSE BREAKDOWN RECLAIM)
        if (!empty($shakeoutData['detected'])) {
            $isGc = ($currK > $currD);
            $isDiv = ($divergence['type'] === 'BULLISH_REGULAR');
            $conf = $isDiv ? 94 : ($isGc ? 92 : 87);
            $strategyName = $isDiv ? '🛡️ Shakeout Low + Bullish Divergence' : ($isGc ? '🛡️ Shakeout Low + Golden Cross' : '🛡️ Shakeout Low (Spring Reclaim)');
            $badge = $isGc ? 'success' : 'warning text-dark border border-warning';
            $barDesc = ($shakeoutData['shakeout_bar'] === 'CURRENT') ? 'pada candle saat ini' : 'pada candle sebelumnya';
            return [
                'signal' => self::SIGNAL_SHAKEOUT_LOW,
                'action' => self::ACTION_STRONG_BUY,
                'strategy_name' => $strategyName,
                'strategy_badge' => $badge,
                'confidence_score' => $conf,
                'description' => "Pola Shakeout Low (Wyckoff Spring) {$barDesc}: Harga menembus support $" . number_format($shakeoutData['support_level'], 2) . " ke titik terendah $" . number_format($shakeoutData['shakeout_low'], 2) . " (-{$shakeoutData['sweep_pct']}%) untuk memicu stop-loss ritel, namun langsung di-reclaim kembali ke $" . number_format($shakeoutData['reclaim_price'], 2) . " dengan osilator Stochastic di zona oversold (%K " . round($currK, 1) . "). Jebakan bear trap klasik dengan potensi pantulan sangat kuat.",
            ];
        }

        // 2. REGULAR BULLISH DIVERGENCE (Highest Quality Reversal)
        if ($divergence['type'] === 'BULLISH_REGULAR') {
            return [
                'signal' => self::SIGNAL_BULLISH_DIVERGENCE,
                'action' => self::ACTION_STRONG_BUY,
                'strategy_name' => 'Regular Bullish Divergence',
                'strategy_badge' => 'success',
                'confidence_score' => 88,
                'description' => "Harga membentuk Lower Low sementara Stochastic membentuk Higher Low di area jenuh jual (%K " . round($currK, 1) . "). Mengindikasikan penyerapan akumulasi cerdas dan peluang reversal sangat tinggi.",
            ];
        }

        // 2. BULLISH GOLDEN CROSS IN OVERSOLD (< 20 atau < 25)
        if ($isCrossUp && ($currK <= 25.0 || $prevK <= 20.0)) {
            $conf = ($rvol >= 1.2) ? 85 : 78;
            return [
                'signal' => self::SIGNAL_GOLDEN_CROSS_OVERSOLD,
                'action' => self::ACTION_STRONG_BUY,
                'strategy_name' => 'Golden Cross in Oversold (< 20)',
                'strategy_badge' => 'success',
                'confidence_score' => $conf,
                'description' => "Garis %K (" . round($currK, 1) . ") memotong ke atas garis %D (" . round($currD, 1) . ") tepat di zona Oversold jenuh jual. Sinyal beli konfirmasi pantulan reversal utama.",
            ];
        }

        // 3. HIDDEN BULLISH DIVERGENCE (Trend Continuation)
        if ($divergence['type'] === 'BULLISH_HIDDEN' && $isCrossUp) {
            return [
                'signal' => self::SIGNAL_HIDDEN_BULLISH_DIV,
                'action' => self::ACTION_BUY,
                'strategy_name' => 'Hidden Bullish Divergence (Buy on Dip)',
                'strategy_badge' => 'success',
                'confidence_score' => 80,
                'description' => "Harga menjaga Higher Low saat osilator Stochastic mengalami *reset* ke bawah. Menandakan koreksi sehat dalam tren naik (*Buy on Dip* optimal).",
            ];
        }

        // 4. OVERSOLD REVERSAL (Keluar dari zona < 20)
        if ($prevK <= 20.0 && $currK > 20.0 && $currK > $currD) {
            return [
                'signal' => self::SIGNAL_OVERSOLD_BOUNCE,
                'action' => self::ACTION_BUY,
                'strategy_name' => 'Oversold Recovery (Cross > 20)',
                'strategy_badge' => 'primary',
                'confidence_score' => 74,
                'description' => "Stochastic berhasil menembus keluar dari zona jenuh jual ke level " . round($currK, 1) . " dengan momentum beli yang menguat.",
            ];
        }

        // 5. BULLISH 50-CROSSOVER (Momentum Expansion)
        if ($prevK < 50.0 && $currK >= 50.0 && $currK > $currD && $isBullishCandle) {
            return [
                'signal' => self::SIGNAL_BULLISH_50_CROSS,
                'action' => self::ACTION_BUY,
                'strategy_name' => 'Midline 50 Breakout (Momentum)',
                'strategy_badge' => 'info text-dark',
                'confidence_score' => 70,
                'description' => "Stochastic melintasi level 50 dari bawah dengan dominasi pembeli. Mengonfirmasi kelanjutan fase bullish aktif.",
            ];
        }

        // 6. REGULAR BEARISH DIVERGENCE (Distribution Warning)
        if ($divergence['type'] === 'BEARISH_REGULAR') {
            return [
                'signal' => self::SIGNAL_BEARISH_DIVERGENCE,
                'action' => self::ACTION_TAKE_PROFIT,
                'strategy_name' => 'Regular Bearish Divergence',
                'strategy_badge' => 'danger',
                'confidence_score' => 84,
                'description' => "Harga mencetak Higher High namun Stochastic melemah membentuk Lower High di area jenuh beli (%K " . round($currK, 1) . "). Sinyal divergensi distribusi, amankan profit (*Take Profit*).",
            ];
        }

        // 7. BEARISH DEATH CROSS IN OVERBOUGHT (> 80 atau > 75)
        if ($isCrossDown && ($currK >= 75.0 || $prevK >= 80.0)) {
            return [
                'signal' => self::SIGNAL_DEATH_CROSS_OVERBOUGHT,
                'action' => self::ACTION_SELL,
                'strategy_name' => 'Death Cross in Overbought (> 80)',
                'strategy_badge' => 'danger',
                'confidence_score' => 82,
                'description' => "Garis %K (" . round($currK, 1) . ") menukik memotong ke bawah %D di zona Overbought jenuh beli. Tekanan jual mendominasi, disarankan keluar posisi atau pasang trailing stop ketat.",
            ];
        }

        // 8. OVERBOUGHT REVERSAL (Jatuh ke bawah level 80)
        if ($prevK >= 80.0 && $currK < 80.0 && $currK < $currD) {
            return [
                'signal' => self::SIGNAL_OVERBOUGHT_REVERSAL,
                'action' => self::ACTION_TAKE_PROFIT,
                'strategy_name' => 'Overbought Reversal (Drop < 80)',
                'strategy_badge' => 'warning text-dark',
                'confidence_score' => 75,
                'description' => "Stochastic kehilangan tenaga di puncak dan menembus kembali ke bawah level 80. Mengindikasikan awal fase koreksi harga.",
            ];
        }

        // 9. ZONA OVERSOLD SEDANG BERLANGSUNG
        if ($currK < 20.0) {
            return [
                'signal' => self::SIGNAL_NEUTRAL,
                'action' => self::ACTION_WATCH,
                'strategy_name' => 'Area Jenuh Jual (%K < 20)',
                'strategy_badge' => 'secondary',
                'confidence_score' => 60,
                'description' => "Harga berada di dalam zona jenuh jual ekstrim (%K " . round($currK, 1) . "). Tunggu konfirmasi Golden Cross sebelum entry beli.",
            ];
        }

        // 10. ZONA OVERBOUGHT SEDANG BERLANGSUNG
        if ($currK > 80.0) {
            return [
                'signal' => self::SIGNAL_NEUTRAL,
                'action' => self::ACTION_WATCH,
                'strategy_name' => 'Area Jenuh Beli (%K > 80)',
                'strategy_badge' => 'secondary',
                'confidence_score' => 60,
                'description' => "Harga berada di dalam zona jenuh beli tinggi (%K " . round($currK, 1) . "). Hindari *FOMO buy*, siapkan exit jika terjadi Death Cross.",
            ];
        }

        // 11. KONDISI NETRAL
        return [
            'signal' => self::SIGNAL_NEUTRAL,
            'action' => self::ACTION_WATCH,
            'strategy_name' => 'Konsolidasi Netral (20 - 80)',
            'strategy_badge' => 'secondary',
            'confidence_score' => 50,
            'description' => "Stochastic berada di rentang tengah yang wajar (%K " . round($currK, 1) . ", %D " . round($currD, 1) . "). Tidak ada anomali atau sinyal ekstrim saat ini.",
        ];
    }

    /**
     * Hitung Trade Plan: Titik Entry, Stop Loss, Target Profit 1, Target Profit 2, & RR Ratio.
     */
    private function calculateTradePlan(
        float $close,
        float $low,
        float $high,
        float $atr,
        string $action,
        string $signal,
        array $shakeoutData = [],
        ?string $tpModel = null,
        array $learnedTpMeta = []
    ): array {
        $entryPrice = $close;
        $bufferAtr = max($atr * 0.7, $close * 0.012);
        $tpCalibrated = false;
        $tpSource = null;
        $tp3 = null;
        $tp3Pct = null;

        if ($signal === self::SIGNAL_SHAKEOUT_LOW && !empty($shakeoutData['detected']) && !empty($shakeoutData['shakeout_low'])) {
            // Stop loss tepat di bawah jarum sweep low shakeout dengan buffer tipis 0.8%
            $stopLoss = round(max(0.01, $shakeoutData['shakeout_low'] * 0.992), 2);
            $risk = max(0.01, $entryPrice - $stopLoss);
            $stopLossPct = round(($risk / $entryPrice) * 100, 2);

            if ($tpModel !== null || !empty($learnedTpMeta)) {
                $cal = BacktestMetricsHelper::calibrateLiveTpLevels($entryPrice, $stopLoss, $atr, $tpModel ?? 'balanced', $learnedTpMeta);
                $tp1 = $cal['tp1'];
                $tp1Pct = $cal['tp1_pct'];
                $tp2 = $cal['tp2'];
                $tp2Pct = $cal['tp2_pct'];
                $tp3 = $cal['tp3'];
                $tp3Pct = $cal['tp3_pct'];
                $tpCalibrated = $cal['tp_calibrated'];
                $tpSource = $cal['tp_source'];
            } else {
                $tp1 = round($entryPrice + ($risk * 2.0), 2);
                $tp1Pct = round((($tp1 - $entryPrice) / $entryPrice) * 100, 2);
                $tp2 = round($entryPrice + ($risk * 3.5), 2);
                $tp2Pct = round((($tp2 - $entryPrice) / $entryPrice) * 100, 2);
                $tp3 = round($entryPrice + ($risk * 5.0), 2);
                $tp3Pct = round((($tp3 - $entryPrice) / $entryPrice) * 100, 2);
                $tpSource = 'Static Shakeout RR';
            }

            $rr = round(($tp1 - $entryPrice) / $risk, 2);
        } elseif ($action === self::ACTION_STRONG_BUY || $action === self::ACTION_BUY) {
            // Stop loss di bawah low terkini dengan buffer ATR
            $stopLoss = round(max(0.01, $low - $bufferAtr), 2);
            $risk = max(0.01, $entryPrice - $stopLoss);
            $stopLossPct = round(($risk / $entryPrice) * 100, 2);

            if ($tpModel !== null || !empty($learnedTpMeta)) {
                $cal = BacktestMetricsHelper::calibrateLiveTpLevels($entryPrice, $stopLoss, $atr, $tpModel ?? 'balanced', $learnedTpMeta);
                $tp1 = $cal['tp1'];
                $tp1Pct = $cal['tp1_pct'];
                $tp2 = $cal['tp2'];
                $tp2Pct = $cal['tp2_pct'];
                $tp3 = $cal['tp3'];
                $tp3Pct = $cal['tp3_pct'];
                $tpCalibrated = $cal['tp_calibrated'];
                $tpSource = $cal['tp_source'];
            } else {
                $tp1 = round($entryPrice + ($risk * 1.6), 2);
                $tp1Pct = round((($tp1 - $entryPrice) / $entryPrice) * 100, 2);
                $tp2 = round($entryPrice + ($risk * 2.8), 2);
                $tp2Pct = round((($tp2 - $entryPrice) / $entryPrice) * 100, 2);
                $tp3 = round($entryPrice + ($risk * 4.2), 2);
                $tp3Pct = round((($tp3 - $entryPrice) / $entryPrice) * 100, 2);
                $tpSource = 'Static ATR/RR';
            }

            $rr = round(($tp1 - $entryPrice) / $risk, 2);
        } else {
            // Untuk sinyal Sell / Take profit / Watch
            $stopLoss = round($low * 0.98, 2);
            $stopLossPct = 2.0;
            if ($tpModel !== null || !empty($learnedTpMeta)) {
                $cal = BacktestMetricsHelper::calibrateLiveTpLevels($entryPrice, $stopLoss, $atr, $tpModel ?? 'balanced', $learnedTpMeta);
                $tp1 = $cal['tp1'];
                $tp1Pct = $cal['tp1_pct'];
                $tp2 = $cal['tp2'];
                $tp2Pct = $cal['tp2_pct'];
                $tp3 = $cal['tp3'];
                $tp3Pct = $cal['tp3_pct'];
                $tpCalibrated = $cal['tp_calibrated'];
                $tpSource = $cal['tp_source'];
                $rr = round(($tp1 - $entryPrice) / max(0.01, $entryPrice - $stopLoss), 2);
            } else {
                $tp1 = round($entryPrice * 1.03, 2);
                $tp1Pct = 3.0;
                $tp2 = round($entryPrice * 1.06, 2);
                $tp2Pct = 6.0;
                $tp3 = round($entryPrice * 1.09, 2);
                $tp3Pct = 9.0;
                $tpSource = 'Static Watch';
                $rr = 1.5;
            }
        }

        return [
            'entry' => $entryPrice,
            'stop_loss' => $stopLoss,
            'stop_loss_pct' => $stopLossPct,
            'tp1' => $tp1,
            'tp1_pct' => $tp1Pct,
            'tp2' => $tp2,
            'tp2_pct' => $tp2Pct,
            'tp3' => $tp3,
            'tp3_pct' => $tp3Pct,
            'tp_model' => $tpModel,
            'tp_calibrated' => $tpCalibrated,
            'tp_source' => $tpSource,
            'risk_reward_ratio' => $rr,
        ];
    }

    /**
     * Cocokkan hasil analisis dengan filter strategi.
     */
    private function matchesStrategyFilter(array $analysis, string $strategy): bool
    {
        return match ($strategy) {
            'quick_3pct' => !empty($analysis['is_quick_rebound']),
            'buy_all' => in_array($analysis['action'], [self::ACTION_BUY, self::ACTION_STRONG_BUY], true),
            'shakeout_low' => ($analysis['signal'] === self::SIGNAL_SHAKEOUT_LOW || (!empty($analysis['shakeout_low']['detected']))),
            'golden_cross_oversold' => $analysis['signal'] === self::SIGNAL_GOLDEN_CROSS_OVERSOLD,
            'bullish_divergence' => $analysis['signal'] === self::SIGNAL_BULLISH_DIVERGENCE,
            'hidden_bullish' => $analysis['signal'] === self::SIGNAL_HIDDEN_BULLISH_DIV,
            'oversold_zone' => !empty($analysis['is_oversold']),
            'bullish_50_cross' => $analysis['signal'] === self::SIGNAL_BULLISH_50_CROSS,
            'fib_pocket' => !empty($analysis['is_golden_pocket']) && in_array($analysis['action'], [self::ACTION_BUY, self::ACTION_STRONG_BUY, self::ACTION_WATCH], true),
            'high_conf' => (int) ($analysis['confidence_score'] ?? 0) >= 80,
            'sell_all' => in_array($analysis['action'], [self::ACTION_SELL, self::ACTION_TAKE_PROFIT], true),
            'death_cross_overbought' => $analysis['signal'] === self::SIGNAL_DEATH_CROSS_OVERBOUGHT,
            'bearish_divergence' => $analysis['signal'] === self::SIGNAL_BEARISH_DIVERGENCE,
            'overbought_zone' => !empty($analysis['is_overbought']),
            default => true,
        };
    }

    /**
     * Hitung Simple Moving Average (SMA) dalam O(N).
     *
     * @param float[] $values
     * @return array<int, float|null>
     */
    private function calculateSma(array $values, int $period): array
    {
        $n = count($values);
        $out = array_fill(0, $n, null);
        if ($period <= 0 || $n < $period) {
            return $out;
        }
        $sum = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $sum += (float) $values[$i];
            if ($i >= $period) {
                $sum -= (float) $values[$i - $period];
            }
            if ($i >= $period - 1) {
                $out[$i] = $sum / $period;
            }
        }
        return $out;
    }

    /**
     * Hitung Exponential Moving Average (EMA) dalam O(N).
     *
     * @param float[] $values
     * @return array<int, float|null>
     */
    private function calculateEma(array $values, int $period): array
    {
        $n = count($values);
        $out = array_fill(0, $n, null);
        if ($period <= 0 || $n < $period) {
            return $out;
        }
        $seed = array_sum(array_slice($values, 0, $period)) / $period;
        $out[$period - 1] = $seed;
        $k = 2.0 / ($period + 1);
        $prev = $seed;
        for ($i = $period; $i < $n; $i++) {
            $prev = (((float) $values[$i] - $prev) * $k) + $prev;
            $out[$i] = $prev;
        }
        return $out;
    }

    /**
     * Hitung level Fibonacci Retracement & deteksi Golden Pocket (50% - 61.8%).
     */
    private function calculateFibContext(array $candles, float $currClose): array
    {
        $slice = array_slice($candles, -60);
        if (empty($slice)) {
            return [
                'swing_high' => 0.0,
                'swing_low' => 0.0,
                'fib382' => 0.0,
                'fib50' => 0.0,
                'fib618' => 0.0,
                'is_golden_pocket' => false,
            ];
        }
        $highs = array_map(fn ($c) => (float) $c['high'], $slice);
        $lows  = array_map(fn ($c) => (float) $c['low'], $slice);
        $swingHigh = max($highs);
        $swingLow  = min($lows);
        $range = max(0.0, $swingHigh - $swingLow);

        $fib382 = round($swingHigh - ($range * 0.382), 2);
        $fib50  = round($swingHigh - ($range * 0.500), 2);
        $fib618 = round($swingHigh - ($range * 0.618), 2);
        $isGoldenPocket = $range > 0.0
            && $currClose >= ($fib618 * 0.992)
            && $currClose <= ($fib50 * 1.008);

        return [
            'swing_high' => round($swingHigh, 2),
            'swing_low' => round($swingLow, 2),
            'fib382' => $fib382,
            'fib50' => $fib50,
            'fib618' => $fib618,
            'is_golden_pocket' => $isGoldenPocket,
        ];
    }

    /**
     * Deteksi pola candlestick pembalikan arah pada bar terbaru.
     *
     * @return array{name: string, signal: string}
     */
    private function detectCandlePattern(array $curr, array $prev): array
    {
        $o = (float) $curr['open'];
        $h = (float) $curr['high'];
        $l = (float) $curr['low'];
        $c = (float) $curr['close'];
        $po = (float) $prev['open'];
        $pc = (float) $prev['close'];

        $body = abs($c - $o);
        $range = max(0.0001, $h - $l);
        $lowerWick = min($o, $c) - $l;
        $upperWick = $h - max($o, $c);
        $isBull = $c > $o;
        $isBear = $c < $o;

        if ($isBull && $pc < $po && $c >= $po && $o <= $pc && $body > abs($pc - $po) * 0.9) {
            return ['name' => 'Bullish Engulfing', 'signal' => 'BULLISH'];
        }
        if ($lowerWick >= max($body * 2.0, $range * 0.55) && $upperWick <= $range * 0.25) {
            return ['name' => $isBull ? 'Bullish Hammer' : 'Hammer Reversal', 'signal' => 'BULLISH'];
        }
        if ($isBull && ($body / $range) >= 0.65) {
            return ['name' => 'Bullish Momentum Bar', 'signal' => 'BULLISH'];
        }
        if ($isBear && $pc > $po && $c <= $po && $o >= $pc && $body > abs($pc - $po) * 0.9) {
            return ['name' => 'Bearish Engulfing', 'signal' => 'BEARISH'];
        }
        if ($upperWick >= max($body * 2.0, $range * 0.55) && $lowerWick <= $range * 0.25) {
            return ['name' => 'Shooting Star', 'signal' => 'BEARISH'];
        }
        if ($body / $range <= 0.12) {
            return ['name' => 'Doji Indecision', 'signal' => 'NEUTRAL'];
        }

        return [
            'name' => $isBull ? 'Green Candle' : ($isBear ? 'Red Candle' : 'Flat Bar'),
            'signal' => 'NEUTRAL',
        ];
    }

    /**
     * 6-Point Checklist Validasi Multi-Sinyal (RSI-Parity).
     *
     * @return array<int, array{label: string, pass: bool, detail: string}>
     */
    private function buildChecklist(
        float $currK,
        float $currD,
        float $prevK,
        bool $isAboveEma20,
        bool $isAboveMa50,
        string $candleSignal,
        bool $isGoldenPocket,
        float $rvol,
        float $rr,
        array $divergence,
        array $shakeoutData
    ): array {
        $stochPass = ($currK <= 35.0) || ($currK > $currD && $currK > $prevK && $currK < 75.0);
        $trendPass = $isAboveMa50 || $isAboveEma20;
        $patternPass = ($candleSignal === 'BULLISH')
            || (($divergence['type'] ?? '') === 'BULLISH_REGULAR')
            || !empty($shakeoutData['detected']);
        $volPass = $rvol >= 1.1;
        $rrPass = $rr >= 1.5;

        return [
            [
                'label' => 'Stochastic Zona & Momentum',
                'pass' => $stochPass,
                'detail' => sprintf('%%K %.1f / %%D %.1f', $currK, $currD),
            ],
            [
                'label' => 'Konteks Tren (EMA20 / MA50)',
                'pass' => $trendPass,
                'detail' => ($isAboveEma20 && $isAboveMa50)
                    ? 'Harga di atas EMA20 & MA50'
                    : ($trendPass ? 'Di atas salah satu MA utama' : 'Harga masih di bawah EMA20 & MA50'),
            ],
            [
                'label' => 'Reversal / Divergence / Shakeout',
                'pass' => $patternPass,
                'detail' => !empty($shakeoutData['detected'])
                    ? 'Shakeout sweep terdeteksi'
                    : ((($divergence['type'] ?? '') === 'BULLISH_REGULAR') ? 'Bullish Divergence aktif' : ($candleSignal === 'BULLISH' ? 'Candlestick reversal bullish' : 'Belum ada pola pembalikan kuat')),
            ],
            [
                'label' => 'Fibonacci Golden Pocket (50%-61.8%)',
                'pass' => $isGoldenPocket,
                'detail' => $isGoldenPocket ? 'Harga berada di area Golden Zone' : 'Di luar zona retracement 50%-61.8%',
            ],
            [
                'label' => 'Konfirmasi Volume (RVOL >= 1.1x)',
                'pass' => $volPass,
                'detail' => sprintf('RVOL %.2fx rata-rata 20 bar', $rvol),
            ],
            [
                'label' => 'Rasio Risk / Reward >= 1 : 1.5',
                'pass' => $rrPass,
                'detail' => sprintf('R:R 1 : %.2f', $rr),
            ],
        ];
    }

    /**
     * Hitung Average True Range (ATR).
     */
    private function calculateAtr(array $candles, int $period = 14): float
    {
        $n = count($candles);
        if ($n < 2) {
            return 0.0;
        }

        $trValues = [];
        for ($i = 1; $i < $n; $i++) {
            $h = (float) $candles[$i]['high'];
            $l = (float) $candles[$i]['low'];
            $prevC = (float) $candles[$i - 1]['close'];

            $tr = max($h - $l, abs($h - $prevC), abs($l - $prevC));
            $trValues[] = $tr;
        }

        $slice = array_slice($trValues, -$period);
        return count($slice) > 0 ? (array_sum($slice) / count($slice)) : 0.0;
    }

    /**
     * Load candle data dari database.
     * @return array{0: array, 1: bool} [candles, isFallback]
     */
    private function loadCandles(int $stockId, int $timeframe, int $lookback, int $minRequired = 30): array
    {
        if ($timeframe === self::TIMEFRAME_1D) {
            $prices = DailyPrice::find()
                ->where(['stock_id' => $stockId])
                ->orderBy(['date' => SORT_DESC])
                ->limit(max($lookback, 180))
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
            return [$out, false];
        }

        try {
            $per = match ($timeframe) {
                self::TIMEFRAME_4H => 4,
                self::TIMEFRAME_2H => 2,
                default => 1,
            };
            $fetchLimit = max($lookback * ($per + 1), 240);
            $rows = IntradayPrice::find()
                ->where(['stock_id' => $stockId, 'timeframe' => IntradayPrice::TF_1H])
                ->orderBy(['datetime' => SORT_DESC])
                ->limit($fetchLimit)
                ->asArray()
                ->all();

            if (count($rows) >= 20) {
                $base = [];
                $seenDates = [];
                foreach (array_reverse($rows) as $p) {
                    $dt = (string) ($p['datetime'] ?? '');
                    if ($dt === '' || isset($seenDates[$dt])) {
                        continue;
                    }
                    $o = (float) $p['open'];
                    $h = (float) $p['high'];
                    $l = (float) $p['low'];
                    $c = (float) $p['close'];
                    $v = (int) $p['volume'];
                    if ($o <= 0.0 || $h <= 0.0 || $l <= 0.0 || $c <= 0.0) {
                        continue;
                    }
                    // Saring tick datar tanpa volume dari feed setelah jam bursa
                    if ($o === $h && $h === $l && $l === $c && $v <= 0) {
                        continue;
                    }
                    $seenDates[$dt] = true;
                    $base[] = [
                        'open' => $o,
                        'high' => $h,
                        'low' => $l,
                        'close' => $c,
                        'volume' => $v,
                        'date' => $dt,
                    ];
                }
                $candles = self::aggregateSessionCandles($base, $per);
                if (count($candles) >= $minRequired) {
                    return [array_slice($candles, -$lookback), false];
                }
            }
        } catch (\Throwable $e) {
            // fallback to daily
        }

        [$daily, ] = $this->loadCandles($stockId, self::TIMEFRAME_1D, $lookback, $minRequired);
        return [$daily, true];
    }

    /**
     * Agregasi candle intraday berbasis batas sesi harian (mencegah penggabungan lintas hari).
     *
     * @param array<int, array<string, mixed>> $base
     * @return array<int, array<string, mixed>>
     */
    public static function aggregateSessionCandles(array $base, int $per): array
    {
        if ($per <= 1 || empty($base)) {
            return $base;
        }

        $byDay = [];
        foreach ($base as $row) {
            $dayKey = substr((string) ($row['date'] ?? ''), 0, 10);
            $byDay[$dayKey][] = $row;
        }

        $out = [];
        foreach ($byDay as $dayRows) {
            $chunks = array_chunk($dayRows, $per);
            foreach ($chunks as $chunk) {
                $first = $chunk[0];
                $last = end($chunk);
                $high = -PHP_FLOAT_MAX;
                $low = PHP_FLOAT_MAX;
                $vol = 0;
                foreach ($chunk as $b) {
                    $high = max($high, (float) $b['high']);
                    $low = min($low, (float) $b['low']);
                    $vol += (int) $b['volume'];
                }
                $out[] = [
                    'open' => (float) $first['open'],
                    'high' => $high,
                    'low' => $low,
                    'close' => (float) $last['close'],
                    'volume' => $vol,
                    'date' => (string) $last['date'],
                ];
            }
        }

        return $out;
    }
}
