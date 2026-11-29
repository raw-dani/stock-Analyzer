<?php

declare(strict_types=1);

namespace app\services;

use app\models\DailyPrice;
use app\models\IntradayPrice;
use app\models\Stock;

/**
 * Service Analisis & Scanner Fibonacci Retracement & Extension.
 *
 * Fitur lengkap (RSI-parity):
 * - Swing High & Swing Low Detection dengan window adaptif (`swingLookback`)
 * - Level Retracement (23.6%, 38.2%, 50.0%, 61.8% Golden Pocket, 78.6%) & Extension (127.2%, 161.8%, 200%, 261.8%)
 * - Shakeout Low / Bear Trap di bawah 61.8% + Deteksi Candlestick Reversal + Tren EMA20/MA50 + Confidence Score
 * - Kalibrasi Live TP1/TP2/TP3 dari model TP optimal & kuantil MFE empiris Adaptive Learning
 * - Agregasi candle intraday session-aware (anti cross-day & bebas tick noise datar)
 */
final class FibonacciService
{
    public const TIMEFRAME_1D = 24;
    public const TIMEFRAME_4H = 4;
    public const TIMEFRAME_2H = 2;
    public const TIMEFRAME_1H = 1;

    public const SIGNAL_GOLDEN_POCKET  = 'GOLDEN_POCKET';
    public const SIGNAL_SHAKEOUT_LOW   = 'SHAKEOUT_LOW';
    public const SIGNAL_PULLBACK_382   = 'PULLBACK_382';
    public const SIGNAL_DEEP_DISCOUNT  = 'DEEP_DISCOUNT';
    public const SIGNAL_BREAKOUT_HIGH  = 'BREAKOUT_HIGH';
    public const SIGNAL_TARGET_REACHED = 'TARGET_REACHED';
    public const SIGNAL_FIB_BREAKDOWN  = 'FIB_BREAKDOWN';
    public const SIGNAL_NEUTRAL        = 'NEUTRAL';

    public const DEFAULT_LOOKBACK = 60;

    /**
     * Daftar timeframe yang didukung.
     *
     * @return array<int, string>
     */
    public static function getTimeframes(): array
    {
        return [
            self::TIMEFRAME_1D => '1D (Harian)',
            self::TIMEFRAME_4H => '4H (4 Jam)',
            self::TIMEFRAME_2H => '2H (2 Jam)',
            self::TIMEFRAME_1H => '1H (1 Jam)',
        ];
    }

    public static function getTimeframeLabel(int $tf): string
    {
        return match ($tf) {
            self::TIMEFRAME_1H => '1H',
            self::TIMEFRAME_2H => '2H',
            self::TIMEFRAME_4H => '4H',
            default => '1D',
        };
    }

    /**
     * Daftar preset strategi scanner Fibonacci.
     *
     * @return array<string, string>
     */
    public static function getStrategyPresets(): array
    {
        return [
            'all'            => 'Semua Sinyal',
            'buy_all'        => 'Semua Posisi Beli',
            'golden_pocket'  => 'Golden Pocket (50%-61.8%)',
            'shakeout_low'   => 'Shakeout Low Sweep',
            'pullback_382'   => 'Pullback 38.2% Dip',
            'breakout_high'  => 'Breakout Swing High',
            'quick_3pct'     => 'Quick Rebound +3%',
            'high_conf'      => 'Confidence Tinggi (>=80%)',
            'sell_all'       => 'Semua Alert Jual / TP',
            'target_reached' => 'Ekstensi 1.272 / 1.618 Tercapai',
            'breakdown'      => 'Breakdown Support 78.6%',
        ];
    }

    /**
     * Scan seluruh saham aktif untuk setup trading Fibonacci.
     *
     * @param array<string, mixed> $options
     * @return array<int, array<string, mixed>>
     */
    public function scanAll(array $options = []): array
    {
        @ini_set('max_execution_time', '300');
        @set_time_limit(300);

        $timeframe        = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $strategy         = (string) ($options['strategy'] ?? 'all');
        $minRr            = (float) ($options['minRr'] ?? 0.0);
        $minConf          = (int) ($options['minConf'] ?? 0);
        $exchange         = (string) ($options['exchange'] ?? '');
        $sector           = (string) ($options['sector'] ?? '');
        $symbolSearch     = strtoupper(trim((string) ($options['symbol'] ?? '')));
        $swingLookback    = (int) ($options['swingLookback'] ?? ($options['lookback'] ?? self::DEFAULT_LOOKBACK));
        $learnedOverrides = is_array($options['learnedOverrides'] ?? null) ? $options['learnedOverrides'] : [];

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
            $sid = (int) $stock->id;
            $ov = $learnedOverrides[$sid] ?? null;

            $analysis = $this->analyzeStock($sid, [
                'timeframe'     => $timeframe,
                'swingLookback' => is_array($ov) ? (int) ($ov['swing_lookback'] ?? $swingLookback) : $swingLookback,
                'entryZone'     => is_array($ov) ? (string) ($ov['entry_zone'] ?? 'golden') : 'golden',
                'tpModel'       => is_array($ov) ? ($ov['tp_model'] ?? null) : null,
                'learnedTpMeta' => is_array($ov) && is_array($ov['tp_meta'] ?? null) ? $ov['tp_meta'] : [],
                'usedLearned'   => $ov !== null,
                'chartLookback' => 100,
            ]);

            if ($analysis === null) {
                continue;
            }

            if (!$this->matchesStrategy($analysis, $strategy)) {
                continue;
            }

            if ($minRr > 0.0 && ($analysis['rr_ratio'] ?? 0.0) < $minRr) {
                continue;
            }

            if ($minConf > 0 && ($analysis['confidence_score'] ?? 0) < $minConf) {
                continue;
            }

            $results[] = $analysis;
        }

        return $results;
    }

    /**
     * Muat candle teragregasi session-aware untuk analisis dan backtest.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: bool} [candles, isFallback]
     */
    public function getAnalysisCandles(
        int $stockId,
        int $timeframe = self::TIMEFRAME_1D,
        int $lookback = 300,
        int $minRequired = 30
    ): array {
        return $this->loadCandles($stockId, $timeframe, $lookback, $minRequired);
    }

    /**
     * Analisis mendalam Fibonacci untuk satu saham.
     *
     * @param int $stockId
     * @param array<string, mixed> $options
     * @return array<string, mixed>|null
     */
    public function analyzeStock(int $stockId, array $options = []): ?array
    {
        $stock = Stock::findOne($stockId);
        if ($stock === null) {
            return null;
        }

        $timeframe     = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $swingLookback = max(20, min(180, (int) ($options['swingLookback'] ?? ($options['lookback'] ?? self::DEFAULT_LOOKBACK))));
        $chartLookback = max(40, min(300, (int) ($options['chartLookback'] ?? 100)));
        $entryZone     = (string) ($options['entryZone'] ?? 'golden');
        $usedLearned   = !empty($options['usedLearned']);
        $tpModel       = isset($options['tpModel']) && $options['tpModel'] !== '' ? (string) $options['tpModel'] : null;
        $learnedTpMeta = is_array($options['learnedTpMeta'] ?? null) ? $options['learnedTpMeta'] : [];

        $fetchLookback = max($chartLookback + 60, $swingLookback + 60, 120);
        [$allCandles, $isFallback] = $this->loadCandles($stockId, $timeframe, $fetchLookback, 20);
        $count = count($allCandles);
        if ($count < 15) {
            return null;
        }

        $closes  = array_map(fn ($c) => (float) $c['close'], $allCandles);
        $volumes = array_map(fn ($c) => (int) $c['volume'], $allCandles);
        $dates   = array_map(fn ($c) => (string) $c['date'], $allCandles);

        $ema20Series = self::calculateEma($closes, 20);
        $ma50Series  = self::calculateSma($closes, 50);

        $currIdx    = $count - 1;
        $currCandle = $allCandles[$currIdx];
        $prevCandle = $allCandles[$currIdx - 1];

        $currOpen  = (float) $currCandle['open'];
        $currClose = (float) $currCandle['close'];
        $currLow   = (float) $currCandle['low'];
        $currHigh  = (float) $currCandle['high'];
        $currVol   = (int) $currCandle['volume'];
        $prevClose = (float) $prevCandle['close'];
        $changePct = $prevClose > 0.0 ? round((($currClose - $prevClose) / $prevClose) * 100, 2) : 0.0;

        // RVOL 20 bar
        $recentVols = array_slice($volumes, max(0, $currIdx - 20), 20);
        $avgVol     = count($recentVols) > 0 ? (array_sum($recentVols) / count($recentVols)) : 1.0;
        $rvol       = $avgVol > 0.0 ? round($currVol / $avgVol, 2) : 1.0;

        // Konteks Tren EMA20 / MA50, ATR 14, Candlestick Reversal
        $currEma20    = $ema20Series[$currIdx] ?? null;
        $currMa50     = $ma50Series[$currIdx] ?? null;
        $isAboveEma20 = ($currEma20 !== null) ? ($currClose >= $currEma20) : true;
        $isAboveMa50  = ($currMa50 !== null) ? ($currClose >= $currMa50) : true;
        if ($isAboveEma20 && $isAboveMa50) {
            $trendBias = 'STRONG_BULLISH';
        } elseif ($isAboveEma20 || $isAboveMa50) {
            $trendBias = 'BULLISH';
        } else {
            $trendBias = 'BEARISH';
        }

        $atr           = self::calculateAtr($allCandles, 14);
        $atrPct        = $currClose > 0.0 ? round(($atr / $currClose) * 100, 2) : 0.0;
        $candlePattern = self::detectCandlePattern($currCandle, $prevCandle);

        // Deteksi Swing High & Swing Low pada jendela $swingLookback terkini
        $swingWindow = array_slice($allCandles, -$swingLookback);
        $swing       = self::findSwingPoints($swingWindow, $swingLookback);
        if ($swing === null) {
            return null;
        }

        $swingHigh     = $swing['high'];
        $swingLow      = $swing['low'];
        $swingHighDate = $swing['high_date'];
        $swingLowDate  = $swing['low_date'];
        $isUptrendWave = $swing['is_uptrend'];
        $range         = max(0.01, $swingHigh - $swingLow);

        $fibLevels = self::computeFibLevels($swingHigh, $swingLow);

        $currentRetraceRatio = ($swingHigh - $currClose) / $range;
        $currentRetracePct   = round($currentRetraceRatio * 100, 1);

        // Evaluasi Setup Fibonacci & Kalibrasi Trade Levels
        $setup  = $this->evaluateFibonacciSetup($currClose, $currLow, $currHigh, $fibLevels, $currentRetraceRatio, $isUptrendWave, $rvol, $prevCandle);
        $levels = $this->calculateTradeLevels($currClose, $currLow, $atr, $fibLevels, $setup['action'], $setup['signal'], $tpModel, $learnedTpMeta);

        // Confidence Score (15-99)
        $confScore = $this->calculateConfidenceScore($setup, $isUptrendWave, $isAboveEma20, $isAboveMa50, $candlePattern['signal'], $rvol, (float) $levels['rr_ratio']);

        // Quick Rebound +3% untuk Intraday & Short-Term Bounce
        $isIntraday            = ($timeframe <= self::TIMEFRAME_4H);
        $roomToResistancePct   = $currClose > 0.0 ? round((($swingHigh - $currClose) / $currClose) * 100, 2) : 0.0;
        $quickTargetPrice      = round($currClose * 1.03, 2);
        $quickTightSl          = round($currClose * 0.988, 2);
        $isQuickRebound        = false;
        $quickReboundScore     = 0;
        if ($setup['action'] === 'BUY' && $roomToResistancePct >= 2.5) {
            $qs = 60;
            if ($roomToResistancePct >= 4.0) {
                $qs += 12;
            }
            if (!empty($setup['is_shakeout_low']) || $setup['signal'] === self::SIGNAL_GOLDEN_POCKET) {
                $qs += 12;
            }
            if ($candlePattern['signal'] === 'BULLISH' || $currClose >= $currOpen) {
                $qs += 8;
            }
            if ($rvol >= 1.2) {
                $qs += 8;
            }
            $quickReboundScore = min(99, $qs);
            if (($isIntraday && $quickReboundScore >= 75) || $quickReboundScore >= 84) {
                $isQuickRebound = true;
            }
        }

        // Checklist 6 Kriteria Validitas Fibonacci (RSI-Parity)
        $checklist = $this->buildChecklist(
            $currClose,
            $fibLevels,
            $currentRetraceRatio,
            $rvol,
            (float) $levels['rr_ratio'],
            $isUptrendWave,
            $isAboveEma20,
            $isAboveMa50,
            $candlePattern['signal']
        );

        $chartCandles = array_slice($allCandles, -$chartLookback);
        $chartDates   = array_slice($dates, -$chartLookback);

        return [
            'stock_id'                => $stockId,
            'symbol'                  => $stock->symbol,
            'name'                    => $stock->name,
            'exchange'                => $stock->exchange,
            'sector'                  => $stock->sector,
            'current_price'           => $currClose,
            'change_pct'              => $changePct,
            'volume'                  => $currVol,
            'date'                    => $dates[$currIdx],
            'timeframe'               => $timeframe,
            'is_fallback_tf'          => $isFallback,
            'swing_lookback'          => $swingLookback,
            'entry_zone'              => $entryZone,
            'used_learned'            => $usedLearned,
            'rvol'                    => $rvol,
            'atr'                     => round($atr, 2),
            'atr_pct'                 => $atrPct,
            'ema20'                   => $currEma20 !== null ? round($currEma20, 2) : null,
            'ma50'                    => $currMa50 !== null ? round($currMa50, 2) : null,
            'is_above_ema20'          => $isAboveEma20,
            'is_above_ma50'           => $isAboveMa50,
            'trend_bias'              => $trendBias,
            'candle_pattern'          => $candlePattern['name'],
            'candle_signal'           => $candlePattern['signal'],
            'swing_high'              => $swingHigh,
            'swing_low'               => $swingLow,
            'swing_high_date'         => $swingHighDate,
            'swing_low_date'          => $swingLowDate,
            'is_uptrend_wave'         => $isUptrendWave,
            'range'                   => round($range, 2),
            'retrace_ratio'           => $currentRetraceRatio,
            'retrace_pct'             => $currentRetracePct,
            'is_shakeout_low'         => $setup['is_shakeout_low'] ?? false,
            'shakeout_undercut_pct'   => $setup['shakeout_undercut_pct'] ?? 0.0,
            'signal'                  => $setup['signal'],
            'action'                  => $setup['action'],
            'strategy_name'           => $setup['strategy_name'],
            'strategy_badge'          => $setup['strategy_badge'],
            'timing_recommendation'   => $setup['timing_recommendation'],
            'description'             => $setup['description'],
            'confidence_score'        => $confScore,
            'is_quick_rebound'        => $isQuickRebound,
            'quick_rebound_score'     => $quickReboundScore,
            'quick_target_price'      => $quickTargetPrice,
            'quick_tight_sl'          => $quickTightSl,
            'room_to_resistance_pct'  => $roomToResistancePct,
            'entry_price'             => $levels['entry_price'],
            'entry_range'             => $levels['entry_range'],
            'stop_loss'               => $levels['stop_loss'],
            'stop_loss_pct'           => $levels['stop_loss_pct'],
            'target_1'                => $levels['target_1'],
            'target_1_pct'            => $levels['target_1_pct'],
            'target_2'                => $levels['target_2'],
            'target_2_pct'            => $levels['target_2_pct'],
            'target_3'                => $levels['target_3'],
            'target_3_pct'            => $levels['target_3_pct'],
            'tp_model'                => $levels['tp_model'],
            'tp_calibrated'           => $levels['tp_calibrated'],
            'tp_source'               => $levels['tp_source'],
            'rr_ratio'                => $levels['rr_ratio'],
            'fib_levels'              => $fibLevels,
            'checklist'               => $checklist,
            'candles'                 => $chartCandles,
            'dates'                   => $chartDates,
        ];
    }

    /**
     * Hitung seluruh rasio Retracement & Extension dari Swing High dan Swing Low.
     *
     * @return array<string, float>
     */
    public static function computeFibLevels(float $swingHigh, float $swingLow): array
    {
        $range = max(0.01, $swingHigh - $swingLow);
        return [
            'fib_0'    => round($swingHigh, 2),
            'fib_236'  => round($swingHigh - ($range * 0.236), 2),
            'fib_382'  => round($swingHigh - ($range * 0.382), 2),
            'fib_500'  => round($swingHigh - ($range * 0.500), 2),
            'fib_618'  => round($swingHigh - ($range * 0.618), 2),
            'fib_786'  => round($swingHigh - ($range * 0.786), 2),
            'fib_1000' => round($swingLow, 2),
            'fib_1272' => round($swingHigh + ($range * 0.272), 2),
            'fib_1618' => round($swingHigh + ($range * 0.618), 2),
            'fib_2000' => round($swingHigh + ($range * 1.000), 2),
            'fib_2618' => round($swingHigh + ($range * 1.618), 2),
        ];
    }

    /**
     * Deteksi Swing High dan Swing Low pada jendela candle.
     * Digunakan bersama oleh live analysis maupun Walk-Forward Backtest.
     *
     * @return array<string, mixed>|null
     */
    public static function findSwingPoints(array $candles, int $windowBars = 60): ?array
    {
        $slice = array_slice($candles, -$windowBars);
        $count = count($slice);
        if ($count < 10) {
            return null;
        }

        $pivotsHigh = [];
        $pivotsLow  = [];

        for ($i = 2; $i < $count - 2; $i++) {
            $h = (float) $slice[$i]['high'];
            $l = (float) $slice[$i]['low'];

            if (
                $h > (float) $slice[$i - 1]['high'] &&
                $h > (float) $slice[$i - 2]['high'] &&
                $h >= (float) $slice[$i + 1]['high'] &&
                $h >= (float) $slice[$i + 2]['high']
            ) {
                $pivotsHigh[] = ['idx' => $i, 'high' => $h, 'date' => (string) $slice[$i]['date']];
            }

            if (
                $l < (float) $slice[$i - 1]['low'] &&
                $l < (float) $slice[$i - 2]['low'] &&
                $l <= (float) $slice[$i + 1]['low'] &&
                $l <= (float) $slice[$i + 2]['low']
            ) {
                $pivotsLow[] = ['idx' => $i, 'low' => $l, 'date' => (string) $slice[$i]['date']];
            }
        }

        if (!empty($pivotsHigh) && !empty($pivotsLow)) {
            $latestHigh = end($pivotsHigh);
            $latestLow  = end($pivotsLow);

            if ($latestHigh['high'] > $latestLow['low'] && (($latestHigh['high'] - $latestLow['low']) / max(0.01, $latestLow['low'])) >= 0.02) {
                return [
                    'high'       => round($latestHigh['high'], 2),
                    'high_idx'   => $latestHigh['idx'],
                    'high_date'  => $latestHigh['date'],
                    'low'        => round($latestLow['low'], 2),
                    'low_idx'    => $latestLow['idx'],
                    'low_date'   => $latestLow['date'],
                    'is_uptrend' => ($latestLow['idx'] < $latestHigh['idx']),
                ];
            }
        }

        $maxHigh     = -INF;
        $maxHighIdx  = -1;
        $maxHighDate = '';
        $minLow      = INF;
        $minLowIdx   = -1;
        $minLowDate  = '';

        foreach ($slice as $i => $c) {
            if ((float) $c['high'] > $maxHigh) {
                $maxHigh     = (float) $c['high'];
                $maxHighIdx  = $i;
                $maxHighDate = (string) $c['date'];
            }
            if ((float) $c['low'] < $minLow) {
                $minLow     = (float) $c['low'];
                $minLowIdx  = $i;
                $minLowDate = (string) $c['date'];
            }
        }

        if ($maxHigh <= $minLow || $maxHighIdx === $minLowIdx) {
            return null;
        }

        return [
            'high'       => round($maxHigh, 2),
            'high_idx'   => $maxHighIdx,
            'high_date'  => $maxHighDate,
            'low'        => round($minLow, 2),
            'low_idx'    => $minLowIdx,
            'low_date'   => $minLowDate,
            'is_uptrend' => ($minLowIdx < $maxHighIdx),
        ];
    }

    /**
     * Evaluasi Setup Fibonacci dan penentuan timing beli/jual dengan konfirmasi pantulan.
     *
     * @return array<string, mixed>
     */
    public function evaluateFibonacciSetup(
        float $close,
        float $low,
        float $high,
        array $fib,
        float $retraceRatio,
        bool $isUptrend,
        float $rvol,
        ?array $prevCandle = null
    ): array {
        $isGreenCandle = ($prevCandle !== null && $close >= (float) $prevCandle['close']);

        if ($close >= $fib['fib_1618'] * 0.98) {
            return [
                'signal'                => self::SIGNAL_TARGET_REACHED,
                'action'                => 'TAKE_PROFIT',
                'strategy_name'         => '1.618 Golden Extension Target',
                'strategy_badge'        => 'warning text-dark',
                'timing_recommendation' => 'WAKTU JUAL TERBAIK (Amankan Keuntungan Penuh)',
                'description'           => 'Harga telah mencapai target ekstensi emas 161.8%. Amankan keuntungan modal bertahap karena potensi jenuh beli (climax).',
            ];
        }

        if ($close >= $fib['fib_1272'] * 0.98 && $close < $fib['fib_1618']) {
            return [
                'signal'                => self::SIGNAL_TARGET_REACHED,
                'action'                => 'TAKE_PROFIT',
                'strategy_name'         => '1.272 Extension Target',
                'strategy_badge'        => 'warning text-dark',
                'timing_recommendation' => 'WAKTU JUAL BERTAHAP (Realisasi Sebagian)',
                'description'           => 'Harga mencapai target ekspansi awal 127.2%. Amankan 50% profit dan pasang trailing stop.',
            ];
        }

        if ($close > $fib['fib_0'] && $close < $fib['fib_1272'] * 0.98) {
            return [
                'signal'                => self::SIGNAL_BREAKOUT_HIGH,
                'action'                => 'BUY',
                'strategy_name'         => 'Breakout Swing High (0.0% Level)',
                'strategy_badge'        => 'info',
                'timing_recommendation' => 'WAKTU BELI MOMENTUM (Menuju Ekstensi)',
                'description'           => 'Harga berhasil menembus puncak resisten Swing High. Potensi akselerasi menuju target ekspansi 1.272 dan 1.618.',
            ];
        }

        if ($close < $fib['fib_786'] * 0.99) {
            return [
                'signal'                => self::SIGNAL_FIB_BREAKDOWN,
                'action'                => 'SELL',
                'strategy_name'         => 'Fibonacci Support Breakdown',
                'strategy_badge'        => 'danger',
                'timing_recommendation' => 'WAKTU JUAL / CUT LOSS (Proteksi Modal)',
                'description'           => 'Harga gagal bertahan di atas rasio pertahanan terakhir 78.6%. Struktur gelombang naik tidak valid, segera amankan modal.',
            ];
        }

        $fib618 = (float) $fib['fib_618'];
        $isShakeoutLow = false;
        $undercutPct = 0.0;
        if ($fib618 > 0.0 && $low < $fib618 && $close >= $fib618) {
            $undercutPct = round((($fib618 - $low) / $fib618) * 100, 2);
            if ($undercutPct >= 0.2 && $undercutPct <= 4.5) {
                $isShakeoutLow = true;
            }
        }

        if ($isShakeoutLow) {
            return [
                'signal'                => self::SIGNAL_SHAKEOUT_LOW,
                'action'                => 'BUY',
                'is_shakeout_low'       => true,
                'shakeout_undercut_pct' => $undercutPct,
                'strategy_name'         => '⚡ Shakeout Low (Golden Pocket Sweep)',
                'strategy_badge'        => 'warning text-dark',
                'timing_recommendation' => 'WAKTU BELI SHAKEOUT (Bear Trap Terkonfirmasi)',
                'description'           => "Harga sempat menembus level rasio emas 61.8% sebesar {$undercutPct}% intraday, namun buyer langsung menarik harga kembali di atas level 61.8%. Indikasi kuat liquidity grab & pembalikan arah naik.",
            ];
        }

        $inGoldenPocket = ($close <= $fib['fib_500'] * 1.015 && $close >= $fib['fib_618'] * 0.985);
        if ($inGoldenPocket) {
            $isConfirmedRebound = ($isGreenCandle || $close >= $fib['fib_618']);
            return [
                'signal'                => self::SIGNAL_GOLDEN_POCKET,
                'action'                => 'BUY',
                'strategy_name'         => $isConfirmedRebound ? '⭐ Golden Pocket Rebound (Terkonfirmasi)' : '⭐ Golden Pocket (Area Uji Pantulan)',
                'strategy_badge'        => 'success',
                'timing_recommendation' => $isConfirmedRebound ? 'WAKTU BELI TERBAIK (Konfirmasi Rebound Valid)' : 'WAKTU BELI BERTAHAP (Uji Support 61.8%)',
                'description'           => 'Harga menguji zona emas Fibonacci 50% - 61.8%. Rasio Risk to Reward maksimal dengan level pertahanan terukur di bawah 78.6%.',
            ];
        }

        $near382 = ($fib['fib_382'] > 0 && abs($close - $fib['fib_382']) / $fib['fib_382'] <= 0.02);
        if ($near382 && $close >= $fib['fib_500']) {
            return [
                'signal'                => self::SIGNAL_PULLBACK_382,
                'action'                => 'BUY',
                'strategy_name'         => 'Pullback 38.2% (Strong Momentum Dip)',
                'strategy_badge'        => 'primary',
                'timing_recommendation' => 'WAKTU BELI SWING (Tren Kuat)',
                'description'           => 'Koreksi dangkal di rasio 38.2%. Menandakan minat beli pasar sangat dominan, cocok untuk swing continuation.',
            ];
        }

        $near786 = ($fib['fib_786'] > 0 && abs($close - $fib['fib_786']) / $fib['fib_786'] <= 0.02);
        if ($near786 && $close >= $fib['fib_1000']) {
            return [
                'signal'                => self::SIGNAL_DEEP_DISCOUNT,
                'action'                => 'BUY',
                'strategy_name'         => 'Deep Discount (78.6% Retest)',
                'strategy_badge'        => 'secondary',
                'timing_recommendation' => 'WAKTU BELI VALUE (Harga Diskon)',
                'description'           => 'Harga berada di level diskon dalam 78.6%. Cocok untuk akumulasi bertahap dengan stop loss ketat di bawah Swing Low.',
            ];
        }

        return [
            'signal'                => self::SIGNAL_NEUTRAL,
            'action'                => 'WAIT',
            'strategy_name'         => 'Sedang Menuju Level Fib',
            'strategy_badge'        => 'light text-dark',
            'timing_recommendation' => 'TUNGGU KONFIRMASI (Wait & See)',
            'description'           => 'Harga berada di antara level-level kunci. Tunggu harga mendekati Golden Pocket atau mengonfirmasi pantulan.',
        ];
    }

    /**
     * Hitung level presisi Entry, Stop Loss, TP1, TP2, TP3 & kalibrasi MFE empiris bila tersedia.
     */
    private function calculateTradeLevels(
        float $close,
        float $low,
        float $atr,
        array $fib,
        string $action,
        string $signal,
        ?string $tpModel = null,
        array $learnedTpMeta = []
    ): array {
        $safeClose = max(0.01, $close);

        if ($action === 'SELL' || $action === 'TAKE_PROFIT') {
            return [
                'entry_price'   => $close,
                'entry_range'   => '$' . number_format($close, 2),
                'stop_loss'     => round($close * 1.025, 2),
                'stop_loss_pct' => 2.5,
                'target_1'      => round($fib['fib_618'], 2),
                'target_1_pct'  => round(abs(($fib['fib_618'] - $close) / $safeClose) * 100, 1),
                'target_2'      => round($fib['fib_786'], 2),
                'target_2_pct'  => round(abs(($fib['fib_786'] - $close) / $safeClose) * 100, 1),
                'target_3'      => round($fib['fib_1000'], 2),
                'target_3_pct'  => round(abs(($fib['fib_1000'] - $close) / $safeClose) * 100, 1),
                'tp_model'      => $tpModel,
                'tp_calibrated' => false,
                'tp_source'     => 'Proteksi Profit / Retest Support Fib',
                'rr_ratio'      => 0.0,
            ];
        }

        $entry      = $close;
        $entryLow   = round(min($close, $fib['fib_618'] * 0.995), 2);
        $entryHigh  = round(max($close, $fib['fib_500'] * 1.01), 2);
        $entryRange = '$' . number_format($entryLow, 2) . ' - $' . number_format($entryHigh, 2);

        $slRef    = ($signal === self::SIGNAL_DEEP_DISCOUNT) ? $fib['fib_1000'] : $fib['fib_786'];
        $stopLoss = round($slRef * 0.985, 2);
        if ($stopLoss >= $entry) {
            $stopLoss = round($entry * 0.97, 2);
        }

        $risk        = max(0.01, $entry - $stopLoss);
        $stopLossPct = round(($risk / $safeClose) * 100, 1);

        if ($tpModel !== null || !empty($learnedTpMeta)) {
            $cal = BacktestMetricsHelper::calibrateLiveTpLevels($entry, $stopLoss, $atr, $tpModel ?? 'balanced', $learnedTpMeta);
            return [
                'entry_price'   => $entry,
                'entry_range'   => $entryRange,
                'stop_loss'     => $stopLoss,
                'stop_loss_pct' => $stopLossPct,
                'target_1'      => $cal['tp1'],
                'target_1_pct'  => $cal['tp1_pct'],
                'target_2'      => $cal['tp2'],
                'target_2_pct'  => $cal['tp2_pct'],
                'target_3'      => $cal['tp3'],
                'target_3_pct'  => $cal['tp3_pct'],
                'tp_model'      => $tpModel ?? 'balanced',
                'tp_calibrated' => $cal['tp_calibrated'],
                'tp_source'     => $cal['tp_source'],
                'rr_ratio'      => round(($cal['tp1'] - $entry) / $risk, 2),
            ];
        }

        $target1    = round(max($fib['fib_0'], $entry * 1.04), 2);
        $target1Pct = round((($target1 - $entry) / $safeClose) * 100, 1);

        $target2    = round(max($fib['fib_1272'], $entry * 1.09), 2);
        $target2Pct = round((($target2 - $entry) / $safeClose) * 100, 1);

        $target3    = round(max($fib['fib_1618'], $entry * 1.15), 2);
        $target3Pct = round((($target3 - $entry) / $safeClose) * 100, 1);

        return [
            'entry_price'   => $entry,
            'entry_range'   => $entryRange,
            'stop_loss'     => $stopLoss,
            'stop_loss_pct' => $stopLossPct,
            'target_1'      => $target1,
            'target_1_pct'  => $target1Pct,
            'target_2'      => $target2,
            'target_2_pct'  => $target2Pct,
            'target_3'      => $target3,
            'target_3_pct'  => $target3Pct,
            'tp_model'      => null,
            'tp_calibrated' => false,
            'tp_source'     => 'Fibonacci Extension (0% / 1.272 / 1.618)',
            'rr_ratio'      => round(($target1 - $entry) / $risk, 1),
        ];
    }

    private function calculateConfidenceScore(
        array $setup,
        bool $isUptrendWave,
        bool $isAboveEma20,
        bool $isAboveMa50,
        string $candleSignal,
        float $rvol,
        float $rr
    ): int {
        $score = match ($setup['signal']) {
            self::SIGNAL_SHAKEOUT_LOW   => 80,
            self::SIGNAL_GOLDEN_POCKET  => 76,
            self::SIGNAL_PULLBACK_382   => 70,
            self::SIGNAL_BREAKOUT_HIGH  => 68,
            self::SIGNAL_DEEP_DISCOUNT  => 62,
            self::SIGNAL_TARGET_REACHED => 72,
            self::SIGNAL_FIB_BREAKDOWN  => 70,
            default                     => 45,
        };

        if ($isUptrendWave) {
            $score += 5;
        }
        if ($isAboveMa50) {
            $score += 5;
        } elseif ($isAboveEma20) {
            $score += 2;
        }
        if ($candleSignal === 'BULLISH' && ($setup['action'] ?? '') === 'BUY') {
            $score += 5;
        }
        if ($rvol >= 1.3) {
            $score += 4;
        }
        if ($rr >= 2.0) {
            $score += 4;
        }

        return max(15, min(99, $score));
    }

    /**
     * Checklist 6 Kriteria Validasi Fibonacci (RSI-Parity).
     *
     * @return array<int, array{title: string, desc: string, pass: bool}>
     */
    private function buildChecklist(
        float $close,
        array $fib,
        float $ratio,
        float $rvol,
        float $rr,
        bool $isUptrend,
        bool $isAboveEma20,
        bool $isAboveMa50,
        string $candleSignal
    ): array {
        return [
            [
                'title' => 'Struktur Gelombang Bullish',
                'desc'  => 'Swing Low terjadi sebelum Swing High (tren gelombang impulsif naik).',
                'pass'  => $isUptrend,
            ],
            [
                'title' => 'Area Retracement Bernilai Tinggi (38.2% - 61.8%)',
                'desc'  => 'Harga terkoreksi sehat di zona emas Fibonacci Golden Pocket.',
                'pass'  => ($ratio >= 0.35 && $ratio <= 0.68),
            ],
            [
                'title' => 'Konfluensi Tren EMA20 / MA50',
                'desc'  => ($isAboveEma20 && $isAboveMa50)
                    ? 'Harga bertahan di atas EMA20 & MA50 (tren utama kuat).'
                    : (($isAboveEma20 || $isAboveMa50) ? 'Harga di atas salah satu rata-rata utama.' : 'Harga masih di bawah EMA20 & MA50.'),
                'pass'  => ($isAboveEma20 || $isAboveMa50),
            ],
            [
                'title' => 'Di Atas Level Batas Stop Loss (78.6%)',
                'desc'  => 'Harga bertahan di atas level pertahanan terakhir sebelum struktur patah.',
                'pass'  => ($close >= $fib['fib_786']),
            ],
            [
                'title' => 'Konfirmasi Candlestick & Volume Transaksi',
                'desc'  => sprintf('Sinyal candle %s • RVOL %.2fx rata-rata 20 bar.', $candleSignal, $rvol),
                'pass'  => ($candleSignal === 'BULLISH' || $rvol >= 1.1),
            ],
            [
                'title' => 'Risk to Reward Menjanjikan (>= 1.5x)',
                'desc'  => sprintf('Potensi gain ke target (%sx) jauh lebih besar dari risiko cut loss.', $rr),
                'pass'  => ($rr >= 1.5),
            ],
        ];
    }

    private function matchesStrategy(array $analysis, string $strategy): bool
    {
        return match ($strategy) {
            '', 'all'       => true,
            'buy_all'       => ($analysis['action'] ?? '') === 'BUY',
            'golden_pocket' => ($analysis['signal'] ?? '') === self::SIGNAL_GOLDEN_POCKET,
            'shakeout_low'  => !empty($analysis['is_shakeout_low']) || ($analysis['signal'] ?? '') === self::SIGNAL_SHAKEOUT_LOW,
            'pullback_382'  => ($analysis['signal'] ?? '') === self::SIGNAL_PULLBACK_382,
            'breakout_high' => ($analysis['signal'] ?? '') === self::SIGNAL_BREAKOUT_HIGH,
            'quick_3pct'    => !empty($analysis['is_quick_rebound']),
            'high_conf'     => (int) ($analysis['confidence_score'] ?? 0) >= 80,
            'sell_all'      => in_array($analysis['action'] ?? '', ['SELL', 'TAKE_PROFIT'], true),
            'target_reached' => ($analysis['signal'] ?? '') === self::SIGNAL_TARGET_REACHED,
            'breakdown'     => ($analysis['signal'] ?? '') === self::SIGNAL_FIB_BREAKDOWN,
            default         => true,
        };
    }

    /**
     * Hitung Simple Moving Average (SMA) dalam O(N).
     *
     * @param float[] $values
     * @return array<int, float|null>
     */
    public static function calculateSma(array $values, int $period): array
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
    public static function calculateEma(array $values, int $period): array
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

    public static function calculateAtr(array $candles, int $period = 14): float
    {
        $n = count($candles);
        if ($n < 2) {
            return 0.0;
        }
        $trValues = [];
        for ($i = 1; $i < $n; $i++) {
            $h     = (float) $candles[$i]['high'];
            $l     = (float) $candles[$i]['low'];
            $prevC = (float) $candles[$i - 1]['close'];
            $trValues[] = max($h - $l, abs($h - $prevC), abs($l - $prevC));
        }
        $slice = array_slice($trValues, -$period);
        return count($slice) > 0 ? (array_sum($slice) / count($slice)) : 0.0;
    }

    /**
     * Deteksi pola candlestick pembalikan arah.
     *
     * @return array{name: string, signal: string}
     */
    public static function detectCandlePattern(array $curr, array $prev): array
    {
        $o  = (float) $curr['open'];
        $h  = (float) $curr['high'];
        $l  = (float) $curr['low'];
        $c  = (float) $curr['close'];
        $po = (float) $prev['open'];
        $pc = (float) $prev['close'];

        $body      = abs($c - $o);
        $range     = max(0.0001, $h - $l);
        $lowerWick = min($o, $c) - $l;
        $upperWick = $h - max($o, $c);
        $isBull    = $c > $o;
        $isBear    = $c < $o;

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
            'name'   => $isBull ? 'Green Candle' : ($isBear ? 'Red Candle' : 'Flat Bar'),
            'signal' => 'NEUTRAL',
        ];
    }

    /**
     * Load candle data dengan dukungan 1D, 4H, 2H, 1H (session-aware + bebas flat tick noise).
     *
     * @return array{0: array<int, array<string, mixed>>, 1: bool}
     */
    private function loadCandles(int $stockId, int $timeframe, int $lookback, int $minRequired = 20): array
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
                    'open'   => (float) $p['open'],
                    'high'   => (float) $p['high'],
                    'low'    => (float) $p['low'],
                    'close'  => (float) $p['close'],
                    'volume' => (int) $p['volume'],
                    'date'   => (string) $p['date'],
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
                    if ($o === $h && $h === $l && $l === $c && $v <= 0) {
                        continue;
                    }
                    $seenDates[$dt] = true;
                    $base[] = [
                        'open'   => $o,
                        'high'   => $h,
                        'low'    => $l,
                        'close'  => $c,
                        'volume' => $v,
                        'date'   => $dt,
                    ];
                }
                $candles = self::aggregateSessionCandles($base, $per);
                if (count($candles) >= $minRequired) {
                    return [array_slice($candles, -$lookback), false];
                }
            }
        } catch (\Throwable $e) {
            // fallback ke Daily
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
                    'open'   => (float) $first['open'],
                    'high'   => $high,
                    'low'    => $low,
                    'close'  => (float) $last['close'],
                    'volume' => $vol,
                    'date'   => (string) $last['date'],
                ];
            }
        }

        return $out;
    }
}
