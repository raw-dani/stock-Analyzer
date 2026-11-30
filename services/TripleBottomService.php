<?php

declare(strict_types=1);

namespace app\services;

use app\models\DailyPrice;
use app\models\IntradayPrice;
use app\models\Stock;

/**
 * Service untuk deteksi pola Triple Bottom (3 lembah / W-W / reverse head-and-shoulders variant)
 * dan kalkulasi waktu/titik terbaik untuk Beli (Buy) dan Jual (Sell / Take Profit / Cut Loss).
 */
final class TripleBottomService
{
    public const TIMEFRAME_1D = 0;
    public const TIMEFRAME_4H = 4;
    public const TIMEFRAME_2H = 2;
    public const TIMEFRAME_1H = 1;

    public const DEFAULT_TIMEFRAME = self::TIMEFRAME_1D;
    public const DEFAULT_LOOKBACK = 120;
    public const DEFAULT_TOLERANCE = 0.03; // 3% variasi antara 3 lembah
    public const DEFAULT_MIN_SEPARATION = 5; // minimal jarak bar antara low
    public const NECKLINE_MIN_DEPTH = 0.03; // minimal kedalaman neckline (3% di atas rata-rata bottom)
    public const STOP_LOSS_BUFFER = 0.02; // buffer 2% di bawah level support
    private const MIN_INTRADAY_BARS = 30;

    // Pattern Types
    public const PATTERN_ALL = 'ALL';
    public const PATTERN_TRIPLE_BOTTOM = 'TRIPLE_BOTTOM';
    public const PATTERN_INVERSE_HS = 'INVERSE_HEAD_AND_SHOULDERS';
    public const PATTERN_SHAKEOUT_LOW = 'SHAKEOUT_LOW';

    // False Breakout Risk Levels
    public const RISK_ALL = 'ALL';
    public const RISK_LOW = 'LOW';
    public const RISK_MEDIUM = 'MEDIUM';
    public const RISK_HIGH = 'HIGH';
    public const RISK_BULL_TRAP = 'BULL_TRAP';

    /**
     * Normalisasi kode timeframe (terima 24 sebagai alias Daily = TIMEFRAME_1D / 0).
     */
    public static function normalizeTimeframe(int $timeframe): int
    {
        return $timeframe === 24 ? self::TIMEFRAME_1D : $timeframe;
    }

    /**
     * Scan seluruh saham aktif untuk mendeteksi pola Triple Bottom dan Inverted Head & Shoulders.
     * Mendukung pemanggilan positional maupun array options serta configOverrides & tpOverrides hasil learning.
     */
    public function scanAll(
        int|array $timeframe = self::DEFAULT_TIMEFRAME,
        ?int $lookback = null,
        ?float $tolerance = null,
        int $minSeparation = self::DEFAULT_MIN_SEPARATION,
        ?int $maxSeparation = null,
        bool $breakoutOnly = false,
        int $minConfidence = 0,
        ?float $necklineMinDepth = null,
        ?string $statusFilter = null,
        ?float $minRr = null,
        bool $volOnly = false,
        ?string $patternType = null,
        ?string $falseBreakoutRisk = null,
        array $configOverrides = [],
        array $tpOverrides = []
    ): array {
        @ini_set('max_execution_time', '300');
        @set_time_limit(300);
        $singleSymbol = null;
        if (is_array($timeframe)) {
            $opts = $timeframe;
            $timeframe = (int) ($opts['timeframe'] ?? self::DEFAULT_TIMEFRAME);
            $lookback = isset($opts['lookback']) ? (int) $opts['lookback'] : $lookback;
            $tolerance = isset($opts['tolerance']) ? (float) $opts['tolerance'] : $tolerance;
            $minSeparation = isset($opts['minSeparation']) ? (int) $opts['minSeparation'] : $minSeparation;
            $maxSeparation = isset($opts['maxSeparation']) ? (int) $opts['maxSeparation'] : $maxSeparation;
            $breakoutOnly = isset($opts['breakoutOnly']) ? (bool) $opts['breakoutOnly'] : $breakoutOnly;
            $minConfidence = isset($opts['minConfidence']) ? (int) $opts['minConfidence'] : $minConfidence;
            $necklineMinDepth = isset($opts['necklineMinDepth']) ? (float) $opts['necklineMinDepth'] : $necklineMinDepth;
            $statusFilter = isset($opts['statusFilter']) ? (string) $opts['statusFilter'] : $statusFilter;
            $minRr = isset($opts['minRr']) ? (float) $opts['minRr'] : $minRr;
            $volOnly = isset($opts['volOnly']) ? (bool) $opts['volOnly'] : $volOnly;
            $patternType = isset($opts['patternType']) ? (string) $opts['patternType'] : $patternType;
            $falseBreakoutRisk = isset($opts['falseBreakoutRisk']) ? (string) $opts['falseBreakoutRisk'] : $falseBreakoutRisk;
            $configOverrides = is_array($opts['configOverrides'] ?? null) ? $opts['configOverrides'] : $configOverrides;
            $tpOverrides = is_array($opts['tpOverrides'] ?? null) ? $opts['tpOverrides'] : $tpOverrides;
            $singleSymbol = $opts['symbol'] ?? null;
        }

        $timeframe = self::normalizeTimeframe($timeframe);
        $lookback ??= self::DEFAULT_LOOKBACK;
        $tolerance ??= self::DEFAULT_TOLERANCE;
        $necklineMinDepth ??= self::NECKLINE_MIN_DEPTH;
        $patternType ??= self::PATTERN_ALL;
        $falseBreakoutRisk ??= self::RISK_ALL;

        $this->validateOptions($timeframe, $lookback, $tolerance, $minSeparation, $maxSeparation, $necklineMinDepth);
        $maxSeparation ??= (int) floor($lookback / 2);

        $results = [];
        $query = Stock::find()->where(['active' => true]);
        if ($singleSymbol !== null && $singleSymbol !== '') {
            $query->andWhere(['symbol' => $singleSymbol]);
        }
        $stocks = $query->all();

        \Yii::info("Bottom Patterns Scan started: " . count($stocks) . " stocks, timeframe={$timeframe}, lookback={$lookback}, patternType={$patternType}", 'app\services\triplebottom');

        foreach ($stocks as $stock) {
            $cfgOv = $configOverrides[(int) $stock->id] ?? [];
            $stockTol = isset($cfgOv['tolerance']) ? (float) $cfgOv['tolerance'] : $tolerance;
            $stockTol = max(0.001, min(0.20, $stockTol));

            $tpConf = $tpOverrides[(int) $stock->id] ?? [];
            $stockTpModel = $tpConf['tp_model'] ?? null;
            $stockTpMeta = is_array($tpConf['tp_meta'] ?? null) ? $tpConf['tp_meta'] : [];

            $pattern = $this->detectPattern(
                $stock->id,
                $timeframe,
                $lookback,
                $stockTol,
                $minSeparation,
                $maxSeparation,
                $necklineMinDepth,
                $patternType,
                $stockTpModel,
                $stockTpMeta
            );
            if ($pattern === null) {
                continue;
            }
            if ($patternType !== self::PATTERN_ALL && ($pattern['pattern_type'] ?? '') !== $patternType) {
                continue;
            }
            if ($falseBreakoutRisk !== self::RISK_ALL) {
                if ($falseBreakoutRisk === self::RISK_BULL_TRAP) {
                    if (empty($pattern['bull_trap_detected'])) {
                        continue;
                    }
                } elseif (($pattern['false_breakout_risk'] ?? '') !== $falseBreakoutRisk) {
                    continue;
                }
            }
            if ($breakoutOnly && !$pattern['breakout']) {
                continue;
            }
            if ($pattern['confidence'] < $minConfidence) {
                continue;
            }
            if ($statusFilter !== null && $statusFilter !== '' && $statusFilter !== 'all') {
                if ($statusFilter === 'buy_zone' && ($pattern['trade_status'] ?? '') !== 'buy_zone') {
                    continue;
                }
                if ($statusFilter === 'retest' && ($pattern['trade_status'] ?? '') !== 'retest') {
                    continue;
                }
                if ($statusFilter === 'bottom3_bounce' && ($pattern['trade_status'] ?? '') !== 'bottom3_bounce') {
                    continue;
                }
                if ($statusFilter === 'approaching' && ($pattern['trade_status'] ?? '') !== 'approaching') {
                    continue;
                }
                if ($statusFilter === 'breakout' && !$pattern['breakout']) {
                    continue;
                }
            }
            if ($minRr !== null && $minRr > 0) {
                $candRr = (float) ($pattern['best_rr'] ?? ($pattern['risk_reward'] ?? 0));
                if ($candRr < $minRr) {
                    continue;
                }
            }
            if ($volOnly && empty($pattern['volume_confirmed']) && empty($pattern['volume_dry_up'])) {
                continue;
            }

            $pattern['symbol'] = $stock->symbol;
            $pattern['stock_name'] = $stock->name;
            $pattern['sector'] = $stock->sector;
            $pattern['used_learned_config'] = isset($configOverrides[(int) $stock->id]);
            $results[] = $pattern;
        }

        usort($results, fn ($a, $b) => $b['confidence'] <=> $a['confidence']);
        return $results;
    }

    /**
     * Deteksi pola Triple Bottom atau Inverted Head & Shoulders pada satu saham
     */
    public function detectPattern(
        int $stockId,
        int $timeframe = self::DEFAULT_TIMEFRAME,
        ?int $lookback = null,
        ?float $tolerance = null,
        int $minSeparation = self::DEFAULT_MIN_SEPARATION,
        ?int $maxSeparation = null,
        ?float $necklineMinDepth = null,
        ?string $patternType = null,
        ?string $tpModel = null,
        array $tpMeta = []
    ): ?array {
        $timeframe = self::normalizeTimeframe($timeframe);
        $lookback ??= self::DEFAULT_LOOKBACK;
        $tolerance ??= self::DEFAULT_TOLERANCE;
        $necklineMinDepth ??= self::NECKLINE_MIN_DEPTH;
        $patternType ??= self::PATTERN_ALL;
        $this->validateOptions($timeframe, $lookback, $tolerance, $minSeparation, $maxSeparation, $necklineMinDepth);
        $maxSeparation ??= (int) floor($lookback / 2);

        [$candles, $approximated] = $this->loadCandles($stockId, $timeframe, $lookback);
        if (count($candles) < 15) {
            return null;
        }

        $evalOptions = [];
        if ($tpModel !== null || !empty($tpMeta)) {
            $evalOptions['tpModel'] = $tpModel;
            $evalOptions['tpMeta'] = $tpMeta;
        }

        $pattern = $this->findTripleBottom(
            $candles,
            $tolerance,
            $minSeparation,
            $maxSeparation,
            $necklineMinDepth,
            $patternType,
            $evalOptions
        );

        if ($pattern !== null) {
            $pattern['stock_id'] = $stockId;
            $pattern['timeframe'] = $timeframe;
            $pattern['approximated'] = $approximated;
            $pattern['data_source'] = ($timeframe !== self::TIMEFRAME_1D && $approximated) ? 'daily_fallback' : ($timeframe === self::TIMEFRAME_1D ? 'daily' : 'intraday');
        }

        return $pattern;
    }

    /**
     * Deteksi pola Triple Bottom / IHS langsung dari array candle historis.
     * Dipakai bersama oleh Backtest Engine agar aturan geometri & kalibrasi TP identik.
     */
    public function detectPatternFromCandles(array $candles, array $options = []): ?array
    {
        $tolerance = (float) ($options['tolerance'] ?? self::DEFAULT_TOLERANCE);
        $minSeparation = (int) ($options['minSeparation'] ?? self::DEFAULT_MIN_SEPARATION);
        $maxSeparation = (int) ($options['maxSeparation'] ?? max($minSeparation, (int) floor(count($candles) / 2)));
        $necklineMinDepth = (float) ($options['necklineMinDepth'] ?? self::NECKLINE_MIN_DEPTH);
        $patternType = (string) ($options['patternType'] ?? self::PATTERN_ALL);

        return $this->findTripleBottom(
            $candles,
            $tolerance,
            $minSeparation,
            $maxSeparation,
            $necklineMinDepth,
            $patternType,
            $options
        );
    }

    /**
     * Mengambil candles untuk keperluan visualisasi chart
     * @return array{0: array, 1: bool}
     */
    public function getAnalysisCandles(int $stockId, int $timeframe = self::DEFAULT_TIMEFRAME, ?int $lookback = null): array
    {
        $timeframe = self::normalizeTimeframe($timeframe);
        $lookback ??= self::DEFAULT_LOOKBACK;
        return $this->loadCandles($stockId, $timeframe, $lookback);
    }

    /**
     * Algoritma deteksi 3 Lembah: Triple Bottom & Inverted Head and Shoulders (Bahu-Kepala-Bahu Terbalik)
     * Meliputi penanganan risiko False Breakout (Bull Trap), multi-target TP, Stop Loss adaptif, dan kalibrasi MFE.
     */
    private function findTripleBottom(
        array $candles,
        float $tolerance,
        int $minSeparation,
        int $maxSeparation,
        float $necklineMinDepth = self::NECKLINE_MIN_DEPTH,
        ?string $requestedPatternType = null,
        array $evalOptions = []
    ): ?array {
        $count = count($candles);
        if ($count < 15) {
            return null;
        }

        $requestedPatternType ??= self::PATTERN_ALL;
        $maxBreakoutAge = (int) ($evalOptions['maxBreakoutAge'] ?? 0);
        $maxBreakoutZone = (float) ($evalOptions['maxBreakoutZone'] ?? 3.0);
        $atr = $this->calculateAtr($candles, 14);
        if ($atr <= 0) {
            $atr = max(0.01, (float) end($candles)['close'] * 0.02);
        }

        // Cari semua titik lembah lokal (local minima) dengan filter pivot (window 1 bar kiri & kanan)
        $lows = [];
        for ($i = 1; $i < $count - 1; $i++) {
            if ($candles[$i]['low'] <= $candles[$i - 1]['low'] && $candles[$i]['low'] <= $candles[$i + 1]['low']) {
                $lows[] = [
                    'index' => $i,
                    'price' => (float) $candles[$i]['low'],
                    'date' => $candles[$i]['date'],
                ];
            }
        }

        // Jaga performa O(N^3) bila terlalu banyak micro-pivot dalam rentang backtest panjang
        if (count($lows) > 26) {
            $filtered = [];
            foreach ($lows as $lp) {
                $pIdx = $lp['index'];
                $l2 = ($pIdx >= 2) ? (float) $candles[$pIdx - 2]['low'] : INF;
                $r2 = ($pIdx <= $count - 3) ? (float) $candles[$pIdx + 2]['low'] : INF;
                if ($lp['price'] <= $l2 || $lp['price'] <= $r2) {
                    $filtered[] = $lp;
                }
            }
            if (count($filtered) >= 3) {
                $lows = count($filtered) > 26 ? array_slice($filtered, -26) : $filtered;
            } else {
                $lows = array_slice($lows, -26);
            }
        }

        $best = null;
        $lc = count($lows);
        if ($lc < 3) {
            return null;
        }

        // Precompute invariants sekali saja sebelum triplet loop untuk performa Backtest / Auto-Learning
        $vols = array_column($candles, 'volume');
        $avgVol = count($vols) > 0 ? (array_sum($vols) / count($vols)) : 1.0;
        $lastCandle = $candles[$count - 1];
        $currentVol = (int) ($lastCandle['volume'] ?? 0);
        $currentClose = (float) $lastCandle['close'];
        $isBullLast = $currentClose >= (float) $lastCandle['open'];
        $rvol = $avgVol > 0 ? round($currentVol / $avgVol, 2) : 1.0;

        // Suffix minimum closeStrictly after index x: O(N)
        $suffixMinClose = [];
        $runMin = INF;
        for ($x = $count - 1; $x >= 0; $x--) {
            $suffixMinClose[$x] = $runMin;
            $cVal = (float) $candles[$x]['close'];
            if ($cVal < $runMin) {
                $runMin = $cVal;
            }
        }

        // Precompute segPeak[$a][$b] (max high antara pivot $a dan pivot $b)
        $segPeak = [];
        for ($a = 0; $a < $lc - 1; $a++) {
            $startP = $lows[$a]['index'];
            $b = $a + 1;
            $curMax = 0.0;
            $curDate = '';
            $endLimit = min($count - 1, $startP + $maxSeparation);
            for ($p = $startP; $p <= $endLimit && $b < $lc; $p++) {
                $h = (float) $candles[$p]['high'];
                if ($h > $curMax) {
                    $curMax = $h;
                    $curDate = (string) $candles[$p]['date'];
                }
                while ($b < $lc && $p === $lows[$b]['index']) {
                    $segPeak[$a][$b] = [$curMax, $curDate];
                    $b++;
                }
            }
        }

        // Cari kombinasi triplet: Low 1, Low 2, Low 3
        for ($i = 0; $i < $lc - 2; $i++) {
            for ($j = $i + 1; $j < $lc - 1; $j++) {
                $low1 = $lows[$i];
                $low2 = $lows[$j];
                $sep12 = $low2['index'] - $low1['index'];
                if ($sep12 < $minSeparation || $sep12 > $maxSeparation) {
                    continue;
                }

                for ($k = $j + 1; $k < $lc; $k++) {
                    $low3 = $lows[$k];
                    $sep23 = $low3['index'] - $low2['index'];
                    if ($sep23 < $minSeparation || $sep23 > $maxSeparation) {
                        continue;
                    }

                    $avgLow = ($low1['price'] + $low2['price'] + $low3['price']) / 3;
                    if ($avgLow <= 0) {
                        continue;
                    }

                    // 1. Evaluasi Pola Triple Bottom (3 Lembah Horizontal Setara)
                    $diff1 = abs($low1['price'] - $avgLow) / $avgLow;
                    $diff2 = abs($low2['price'] - $avgLow) / $avgLow;
                    $diff3 = abs($low3['price'] - $avgLow) / $avgLow;
                    $maxDiff = max($diff1, $diff2, $diff3);
                    $isTripleBottom = ($maxDiff <= $tolerance);

                    // 1b. Evaluasi Pola Shakeout Low (Liquidity sweep: Low 3 atau Low 2 undercut support Low 1, lalu cepat rebound)
                    $shakeoutTolerance = max($tolerance * 1.5, 0.05); // undercut terukur hingga 5-6%
                    $isL3Shakeout = ($low3['price'] < $low1['price']) &&
                        (($low1['price'] - $low3['price']) / max($low1['price'], 0.01) <= $shakeoutTolerance) &&
                        (abs($low1['price'] - $low2['price']) / max($low1['price'], 0.01) <= $tolerance * 1.25);
                    $isL2Shakeout = ($low2['price'] < $low1['price']) &&
                        (($low1['price'] - $low2['price']) / max($low1['price'], 0.01) <= $shakeoutTolerance) &&
                        (abs($low1['price'] - $low3['price']) / max($low1['price'], 0.01) <= $tolerance * 1.25);
                    $isShakeoutLow = ($isL3Shakeout || $isL2Shakeout);

                    // 2. Evaluasi Pola Inverted Head and Shoulders (Bahu Kiri, Kepala Lebih Rendah, Bahu Kanan)
                    $headDropLeft = ($low1['price'] - $low2['price']) / max($low1['price'], 0.01);
                    $headDropRight = ($low3['price'] - $low2['price']) / max($low3['price'], 0.01);
                    $avgShoulder = ($low1['price'] + $low3['price']) / 2;
                    $shoulderDiff = abs($low1['price'] - $low3['price']) / max($avgShoulder, 0.01);
                    $shoulderTolerance = max($tolerance * 2.0, 0.08); // Toleransi simetri bahu 6-8%

                    $isInverseHs = (
                        $low2['price'] < $low1['price'] &&
                        $low2['price'] < $low3['price'] &&
                        $headDropLeft >= 0.025 &&
                        $headDropRight >= 0.025 &&
                        $headDropLeft <= 0.40 &&
                        $headDropRight <= 0.40 &&
                        $shoulderDiff <= $shoulderTolerance
                    );

                    // Filter berdasarkan tipe pola yang diminta
                    if ($requestedPatternType === self::PATTERN_TRIPLE_BOTTOM && !$isTripleBottom) {
                        continue;
                    }
                    if ($requestedPatternType === self::PATTERN_INVERSE_HS && !$isInverseHs) {
                        continue;
                    }
                    if ($requestedPatternType === self::PATTERN_SHAKEOUT_LOW && !$isShakeoutLow) {
                        continue;
                    }
                    if (!$isTripleBottom && !$isInverseHs && !$isShakeoutLow) {
                        continue;
                    }

                    // Klasifikasikan tipe pola yang terdeteksi
                    if ($requestedPatternType === self::PATTERN_SHAKEOUT_LOW && $isShakeoutLow) {
                        $patternType = self::PATTERN_SHAKEOUT_LOW;
                    } elseif ($isInverseHs && !$isTripleBottom && !$isShakeoutLow) {
                        $patternType = self::PATTERN_INVERSE_HS;
                    } elseif ($isInverseHs && $headDropLeft >= 0.035 && $headDropRight >= 0.035) {
                        $patternType = self::PATTERN_INVERSE_HS;
                    } elseif ($isShakeoutLow && ($isL3Shakeout || $low3['price'] < $low1['price'] * 0.99)) {
                        $patternType = self::PATTERN_SHAKEOUT_LOW;
                    } elseif ($isTripleBottom) {
                        $patternType = self::PATTERN_TRIPLE_BOTTOM;
                    } elseif ($isShakeoutLow) {
                        $patternType = self::PATTERN_SHAKEOUT_LOW;
                    } else {
                        $patternType = self::PATTERN_INVERSE_HS;
                    }

                    // Ambil 2 puncak perantara (Peak 1 antara L1 & L2, Peak 2 antara L2 & L3) dari tabel O(1)
                    [$peak1, $peak1Date] = $segPeak[$i][$j] ?? [0.0, ''];
                    [$peak2, $peak2Date] = $segPeak[$j][$k] ?? [0.0, ''];

                    if ($peak1 <= 0 || $peak2 <= 0) {
                        continue;
                    }

                    // Neckline dihitung sebagai level tertinggi / rata-rata kedua peak
                    $neckline = max($peak1, $peak2);
                    $necklineAvg = ($peak1 + $peak2) / 2;

                    // Validasi kedalaman pola: Neckline harus cukup tinggi di atas support bottom
                    $supportBaseline = ($patternType === self::PATTERN_INVERSE_HS) ? $low2['price'] : $avgLow;
                    $depth = ($neckline - $supportBaseline) / max($supportBaseline, 0.01);
                    if ($depth < $necklineMinDepth) {
                        continue;
                    }

                    // Pastikan harga setelah Low 3 tidak jebol di bawah support dasar (O(1) lookup)
                    $minSupport = min($low1['price'], $low2['price'], $low3['price']);
                    $invalSupport = ($patternType === self::PATTERN_INVERSE_HS)
                        ? $low2['price'] * (1 - self::STOP_LOSS_BUFFER)
                        : $minSupport * (1 - self::STOP_LOSS_BUFFER);

                    if (($suffixMinClose[$low3['index']] ?? INF) < $invalSupport) {
                        continue;
                    }

                    $breakout = $currentClose > $neckline;

                    // Measured Move Height & Target Take Profit (TP)
                    // Pada Inverse H&S: tinggi diukur dari Neckline ke Head ($low2)
                    // Pada Triple Bottom: tinggi diukur dari Neckline ke rata-rata bottom
                    $patternHeight = ($patternType === self::PATTERN_INVERSE_HS) ? ($neckline - $low2['price']) : ($neckline - $avgLow);
                    $targetPrice = round($neckline + $patternHeight, 2); // 100% Measured move
                    $tp1 = round($neckline + ($patternHeight * 0.5), 2); // 50% Measured move
                    $tp2 = $targetPrice;
                    $tp3 = round($neckline + ($patternHeight * 1.618), 2); // Fib extension 161.8%

                    // Level Stop Loss (SL)
                    $stopLossTight = round($neckline * 0.98, 2); // 2% di bawah neckline (breakout buyers)
                    $stopLossHead = round($low2['price'] * (1 - self::STOP_LOSS_BUFFER), 2);
                    $stopLossRightShoulder = round($low3['price'] * (1 - self::STOP_LOSS_BUFFER), 2);
                    $stopLossSwing = ($patternType === self::PATTERN_INVERSE_HS)
                        ? $stopLossRightShoulder
                        : round($minSupport * (1 - self::STOP_LOSS_BUFFER), 2);

                    // Jarak harga saat ini ke Neckline (%)
                    $distanceToNeckline = round(($currentClose - $neckline) / max($neckline, 0.0001) * 100, 2);

                    // Analisa Volume
                    $low1Vol = (int) ($candles[$low1['index']]['volume'] ?? 0);
                    $low2Vol = (int) ($candles[$low2['index']]['volume'] ?? 0);
                    $low3Vol = (int) ($candles[$low3['index']]['volume'] ?? 0);

                    // Pola bottom ideal: Volume mengering di Low 2 / Low 3 (penjual habis)
                    $volDryUp = ($low3Vol < $low1Vol * 0.85) || ($low2Vol < $low1Vol * 0.9);

                    $firstBreakoutIdx = null;
                    for ($post = $low3['index'] + 1; $post < $count; $post++) {
                        if ((float) $candles[$post]['close'] > $neckline) {
                            $firstBreakoutIdx = $post;
                            break;
                        }
                    }
                    $breakoutAge = ($firstBreakoutIdx !== null) ? ($count - 1 - $firstBreakoutIdx) : 0;
                    $boVol = ($firstBreakoutIdx !== null) ? (int) ($candles[$firstBreakoutIdx]['volume'] ?? $currentVol) : $currentVol;
                    $breakoutRvol = $avgVol > 0 ? round($boVol / $avgVol, 2) : $rvol;
                    $volConfirmed = ($breakout && ($rvol >= 1.3 || $breakoutRvol >= 1.3)) || $volDryUp;

                    $isRetestPullback = ($firstBreakoutIdx !== null && $firstBreakoutIdx < $count - 1)
                        && ($distanceToNeckline >= -1.5 && $distanceToNeckline <= 1.8)
                        && $currentClose >= $stopLossTight
                        && $isBullLast;

                    if ($maxBreakoutAge > 0 && $breakout && !$isRetestPullback && $breakoutAge > $maxBreakoutAge) {
                        continue;
                    }

                    // Evaluasi Sinyal Trading & Waktu Terbaik (Execution Directives)
                    if ($isRetestPullback) {
                        $tradeStatus = 'retest';
                        $tradeAction = 'STRONG BUY (Pullback / Retest Neckline)';
                        $actionDesc = 'Titik entri probabilitas tertinggi! Harga retest ke neckline dan memantul kembali.';
                    } elseif ($breakout) {
                        if ($distanceToNeckline >= 0 && $distanceToNeckline <= $maxBreakoutZone) {
                            $tradeStatus = 'buy_zone';
                            $tradeAction = 'BUY (Golden Breakout Zone)';
                            $actionDesc = 'Waktu ideal membeli! Harga baru saja breakout neckline dengan jarak aman (0 - ' . number_format($maxBreakoutZone, 1) . '%).';
                        } elseif ($distanceToNeckline > $maxBreakoutZone && $distanceToNeckline <= 6.0) {
                            $tradeStatus = 'extended';
                            $tradeAction = 'HOLD / MODERATE (Sudah Naik +' . number_format($maxBreakoutZone, 1) . '-6%)';
                            $actionDesc = 'Harga sudah bergerak cukup jauh dari breakout. Hindari FOMO, beli bertahap atau tunggu retest.';
                        } else {
                            $tradeStatus = 'overextended';
                            $tradeAction = 'WAIT PULLBACK (>6% Extended)';
                            $actionDesc = 'JANGAN BELI SEKARANG! Rasio risiko tidak sehat. Tunggu harga pullback ke neckline atau amankan TP.';
                        }
                    } else {
                        // Belum breakout
                        $distFromSupport = ($currentClose - $minSupport) / max($minSupport, 0.0001) * 100;
                        if ($distanceToNeckline >= -3.5) {
                            $tradeStatus = 'approaching';
                            $tradeAction = 'PRE-BREAKOUT WATCH';
                            $actionDesc = 'Harga mendekati garis Neckline resistance. Pasang Buy Stop Order tepat di atas neckline.';
                        } elseif ($distFromSupport <= 4.0 && $low3['index'] >= $count - 10) {
                            $tradeStatus = 'bottom3_bounce';
                            $tradeAction = 'AGGRESSIVE BUY (Bottom 3 Bounce)';
                            $actionDesc = 'Peluang beli dini di lembah ke-3 dengan Stop Loss sangat rapat di bawah bottom.';
                        } else {
                            $tradeStatus = 'forming';
                            $tradeAction = 'FORMING (Menunggu Konfirmasi)';
                            $actionDesc = 'Pola sedang berkembang. Tunggu pantulan solid atau penembusan neckline.';
                        }
                    }

                    // Evaluasi False Breakout Risk (Bull Trap Engine)
                    $falseBreakout = $this->evaluateFalseBreakoutRisk(
                        $candles,
                        $low3['index'],
                        $neckline,
                        $currentClose,
                        $breakout,
                        $rvol,
                        $distanceToNeckline,
                        $stopLossTight,
                        $maxBreakoutAge === 0
                    );

                    // Hitung skor confidence pola
                    $confidence = $this->calculateConfidence(
                        $patternType,
                        $low1,
                        $low2,
                        $low3,
                        $peak1,
                        $peak2,
                        $neckline,
                        $currentClose,
                        $breakout,
                        $maxDiff,
                        $headDropLeft,
                        $headDropRight,
                        $shoulderDiff,
                        $candles,
                        $falseBreakout['risk_level'],
                        $avgVol,
                        $currentVol
                    );

                    // Kalkulasi Risk / Reward Ratio (R:R) & SL Retest
                    $stopLossRetest = round(min($neckline * 0.985, (float) $lastCandle['low'] - ($atr * 0.35)), 2);
                    if ($stopLossRetest <= 0 || $stopLossRetest >= $currentClose) {
                        $stopLossRetest = $stopLossTight;
                    }
                    $activeSl = match (true) {
                        in_array($tradeStatus, ['bottom3_bounce', 'forming', 'approaching'], true) => $stopLossSwing,
                        $tradeStatus === 'retest' => $stopLossRetest,
                        default => $stopLossTight,
                    };
                    $risk = max($currentClose - $activeSl, 0.01);
                    $reward = max($targetPrice - $currentClose, 0.0);
                    $rrRatio = round($reward / $risk, 2);

                    $tightRisk = max($currentClose - $stopLossTight, 0.01);
                    $rrTight = round(max($tp2 - $currentClose, 0.0) / $tightRisk, 2);

                    $swingRisk = max($currentClose - $stopLossSwing, 0.01);
                    $rrSwing = round(max($tp2 - $currentClose, 0.0) / $swingRisk, 2);

                    $patternName = match ($patternType) {
                        self::PATTERN_INVERSE_HS => 'Inverted Head & Shoulders',
                        self::PATTERN_SHAKEOUT_LOW => 'Triple Bottom (Shakeout Low)',
                        default => 'Triple Bottom',
                    };

                    $candidate = [
                        'pattern_type' => $patternType,
                        'pattern_name' => $patternName,
                        'is_shakeout_low' => $isShakeoutLow,
                        'shakeout_low_type' => $isL3Shakeout ? 'L3_undercut' : ($isL2Shakeout ? 'L2_undercut' : null),
                        'low1_price' => $low1['price'],
                        'low1_date' => $low1['date'],
                        'low1_index' => $low1['index'],
                        'low2_price' => $low2['price'],
                        'low2_date' => $low2['date'],
                        'low2_index' => $low2['index'],
                        'low3_price' => $low3['price'],
                        'low3_date' => $low3['date'],
                        'low3_index' => $low3['index'],
                        'trough1_price' => $low1['price'], // alias untuk PortfolioAveragingService
                        'left_shoulder_price' => $low1['price'],
                        'head_price' => $low2['price'],
                        'right_shoulder_price' => $low3['price'],
                        'head_drop_left_pct' => round($headDropLeft * 100, 1),
                        'head_drop_right_pct' => round($headDropRight * 100, 1),
                        'shoulder_diff_pct' => round($shoulderDiff * 100, 1),
                        'peak1_price' => $peak1,
                        'peak1_date' => $peak1Date,
                        'peak2_price' => $peak2,
                        'peak2_date' => $peak2Date,
                        'avg_bottom' => round($avgLow, 2),
                        'min_support' => round($minSupport, 2),
                        'neckline' => round($neckline, 2),
                        'neckline_avg' => round($necklineAvg, 2),
                        'current_price' => round($currentClose, 2),
                        'atr' => round($atr, 3),
                        'breakout' => $breakout,
                        'breakout_age_bars' => $breakoutAge,
                        'breakout_rvol' => $breakoutRvol,
                        'confidence' => $confidence,
                        'target_price' => $targetPrice,
                        'tp1_price' => $tp1,
                        'tp2_price' => $tp2,
                        'tp3_price' => $tp3,
                        'stop_loss' => $stopLossSwing,
                        'stop_loss_tight' => $stopLossTight,
                        'stop_loss_retest' => $stopLossRetest,
                        'stop_loss_swing' => $stopLossSwing,
                        'stop_loss_head' => $stopLossHead,
                        'stop_loss_right_shoulder' => ($patternType === self::PATTERN_INVERSE_HS ? $stopLossRightShoulder : null),
                        'risk_reward' => $rrRatio,
                        'rr_tight' => $rrTight,
                        'rr_swing' => $rrSwing,
                        'best_rr' => max($rrTight, $rrRatio),
                        'distance_neckline_pct' => $distanceToNeckline,
                        'pattern_height' => round($patternHeight, 2),
                        'pattern_height_pct' => round(($patternHeight / max($supportBaseline, 0.01)) * 100, 2),
                        'entry_zone_min' => round($neckline, 2),
                        'entry_zone_max' => round($neckline * (1 + ($maxBreakoutZone / 100)), 2),
                        'trade_status' => $tradeStatus,
                        'trade_action' => $tradeAction,
                        'action_description' => $actionDesc,
                        'rvol' => $rvol,
                        'volume_dry_up' => $volDryUp,
                        'volume_confirmed' => $volConfirmed,
                        'total_span' => $low3['index'] - $low1['index'],
                        'span_12' => $sep12,
                        'span_23' => $sep23,
                        // False Breakout Risk Engine data:
                        'false_breakout_risk' => $falseBreakout['risk_level'],
                        'false_breakout_score' => $falseBreakout['risk_score'],
                        'bull_trap_detected' => $falseBreakout['bull_trap'],
                        'penetration_reversal' => $falseBreakout['penetration_reversal'],
                        'rejection_wick' => $falseBreakout['rejection_wick'],
                        'upper_wick_pct' => $falseBreakout['upper_wick_pct'],
                        'low_volume_breakout' => $falseBreakout['low_volume_breakout'],
                        'is_overextended' => $falseBreakout['overextended'],
                        'false_breakout_reasons' => $falseBreakout['risk_reasons'],
                        'mitigation_strategies' => $falseBreakout['mitigation_strategies'],
                    ];

                    if ($best === null || $candidate['confidence'] > $best['confidence']) {
                        $best = $candidate;
                    }
                }
            }
        }

        if ($best === null) {
            return null;
        }

        // Kalibrasi Live TP1/TP2/TP3 berdasarkan TP Model terpelajari & Empiris MFE Backtest (bila tersedia)
        $usedTpModel = $evalOptions['tpModel'] ?? null;
        $tpMeta = is_array($evalOptions['tpMeta'] ?? null) ? $evalOptions['tpMeta'] : [];
        $best['tolerance_pct'] = round($tolerance * 100, 1);
        $best['tp_model'] = $usedTpModel ?: 'measured';
        $best['tp_calibrated'] = false;
        $best['tp_source'] = 'Measured Move Triple/IHS (0.5x / 1.0x)';

        if ($usedTpModel !== null || !empty($tpMeta)) {
            $curClose = (float) $best['current_price'];
            $st = (string) ($best['trade_status'] ?? 'forming');
            $effSl = ($st === 'buy_zone')
                ? (float) $best['stop_loss_tight']
                : ($st === 'retest' ? (float) $best['stop_loss_retest'] : (float) $best['stop_loss_swing']);
            if ($curClose > 0 && ($curClose - $effSl) < ($curClose * 0.008)) {
                $effSl = round($curClose * 0.985, 2);
            }
            $atrVal = (float) ($best['atr'] ?? ($curClose * 0.02));
            $modelToUse = $usedTpModel ?: 'measured';

            if (in_array($modelToUse, BacktestMetricsHelper::getTpModelNames(), true)) {
                $cal = BacktestMetricsHelper::calibrateLiveTpLevels($curClose, $effSl, $atrVal, $modelToUse, $tpMeta);
                $best['tp1_price'] = $cal['tp1'];
                $best['tp2_price'] = $cal['tp2'];
                $best['tp3_price'] = $cal['tp3'];
                $best['target_price'] = $cal['tp2'];
                $best['tp_calibrated'] = $cal['tp_calibrated'];
                $best['tp_source'] = $cal['tp_source'];
            } elseif (!empty($tpMeta['mfe_p35']) && !empty($tpMeta['mfe_p60']) && $curClose > 0) {
                $certainty = (float) ($tpMeta['certainty_score'] ?? 0.0);
                $weight = $certainty > 0 ? min(0.65, max(0.25, ($certainty / 100.0) * 0.70)) : 0.45;
                $riskRef = max(0.01, $curClose - $effSl);
                $empTp1 = $curClose * (1.0 + ((float) $tpMeta['mfe_p35'] / 100.0));
                $empTp2 = $curClose * (1.0 + ((float) $tpMeta['mfe_p60'] / 100.0));
                $empTp3 = $curClose * (1.0 + ((((float) ($tpMeta['mfe_p80'] ?? 0)) ?: ((float) $tpMeta['mfe_p60'] * 1.35)) / 100.0));

                $tp1Cal = round(max($curClose + ($riskRef * 0.65), ((1.0 - $weight) * (float) $best['tp1_price']) + ($weight * $empTp1)), 2);
                $tp2Cal = round(max($tp1Cal + ($riskRef * 0.45), $tp1Cal * 1.01, ((1.0 - $weight) * (float) $best['tp2_price']) + ($weight * $empTp2)), 2);
                $tp3Cal = round(max($tp2Cal + ($riskRef * 0.55), $tp2Cal * 1.012, ((1.0 - $weight) * (float) $best['tp3_price']) + ($weight * $empTp3)), 2);

                $best['tp1_price'] = $tp1Cal;
                $best['tp2_price'] = $tp2Cal;
                $best['tp3_price'] = $tp3Cal;
                $best['target_price'] = $tp2Cal;
                $best['tp_calibrated'] = true;
                $best['tp_source'] = 'Measured Move + Empiris MFE Backtest';
            }

            // Sinkronkan ulang R:R terhadap level TP terkalibrasi
            $minRiskAmt = max($atrVal * 0.35, (float) $best['neckline'] * 0.008);
            $riskT = max($curClose > (float) $best['stop_loss_tight'] ? ($curClose - (float) $best['stop_loss_tight']) : $minRiskAmt, $minRiskAmt);
            $riskS = max($curClose - (float) $best['stop_loss_swing'], $minRiskAmt);
            $best['rr_tight'] = min(round(max(0.0, (float) $best['tp2_price'] - $curClose) / $riskT, 2), 25.0);
            $best['rr_swing'] = min(round(max(0.0, (float) $best['tp2_price'] - $curClose) / $riskS, 2), 25.0);
            $best['best_rr'] = ($curClose < (float) $best['neckline']) ? $best['rr_swing'] : max($best['rr_tight'], $best['rr_swing']);
            $best['risk_reward'] = $best['best_rr'];
        }

        $curCloseSafe = max(0.01, (float) $best['current_price']);
        $best['tp1_pct'] = round((((float) $best['tp1_price'] - $curCloseSafe) / $curCloseSafe) * 100, 2);
        $best['tp2_pct'] = round((((float) $best['tp2_price'] - $curCloseSafe) / $curCloseSafe) * 100, 2);
        $best['tp3_pct'] = round((((float) $best['tp3_price'] - $curCloseSafe) / $curCloseSafe) * 100, 2);

        return $best;
    }

    /**
     * Evaluasi Risiko False Breakout (Bull Trap / Gagal Breakout) & Rekomendasi Mitigasi
     */
    public function evaluateFalseBreakoutRisk(
        array $candles,
        int $low3Index,
        float $neckline,
        float $currentClose,
        bool $breakout,
        float $rvol,
        float $distanceToNeckline,
        float $stopLossTight,
        bool $buildNarrative = true
    ): array {
        $count = count($candles);
        $highestPostLow3 = 0.0;
        $hadBreakoutClose = false;

        for ($post = $low3Index + 1; $post < $count; $post++) {
            if ($candles[$post]['high'] > $highestPostLow3) {
                $highestPostLow3 = (float) $candles[$post]['high'];
            }
            if ($candles[$post]['close'] > $neckline) {
                $hadBreakoutClose = true;
            }
        }

        // 1. Bull Trap: Sempat closing di atas Neckline tapi harga anjlok kembali ke bawah Neckline
        $bullTrap = ($hadBreakoutClose && $currentClose < $neckline);

        // 2. Penetration Reversal: Sempat menusuk ke atas Neckline secara intraday namun closing di bawah
        $penetrationReversal = (!$hadBreakoutClose && $highestPostLow3 >= $neckline && $currentClose < $neckline);

        // 3. Rejection Upper Wick pada lilin terakhir (ekor atas >= 40% dari total range lilin)
        $latestCandle = end($candles);
        $latestRange = max(0.0001, (float) $latestCandle['high'] - (float) $latestCandle['low']);
        $latestUpperWick = (float) $latestCandle['high'] - max((float) $latestCandle['open'], (float) $latestCandle['close']);
        $upperWickRatio = $latestUpperWick / $latestRange;
        $hasRejectionWick = ($upperWickRatio >= 0.40 && (float) $latestCandle['high'] >= $neckline * 0.98);

        // 4. Low Volume Breakout: Breakout tanpa konfirmasi partisipasi institusi (RVOL < 1.0)
        $lowVolumeBreakout = ($breakout && $rvol < 1.0);

        // 5. Overextended Breakout (>6% di atas neckline tanpa istirahat)
        $isOverextended = ($breakout && $distanceToNeckline > 6.0);

        $riskScore = 10;
        if ($bullTrap) {
            $riskScore += 50;
        } elseif ($penetrationReversal) {
            $riskScore += 30;
        }

        if ($hasRejectionWick) {
            $riskScore += 25;
        }

        if ($lowVolumeBreakout) {
            $riskScore += 25;
        }

        if ($isOverextended) {
            $riskScore += 20;
        }

        if ($breakout && $rvol >= 1.4 && !$hasRejectionWick) {
            $riskScore -= 15;
        }

        if ($breakout && $distanceToNeckline >= 0 && $distanceToNeckline <= 2.5 && $rvol >= 1.2) {
            $riskScore -= 10;
        }

        $riskScore = (int) min(95, max(5, $riskScore));

        if ($riskScore >= 60 || $bullTrap) {
            $riskLevel = self::RISK_HIGH;
        } elseif ($riskScore >= 35 || $penetrationReversal || $hasRejectionWick || $lowVolumeBreakout) {
            $riskLevel = self::RISK_MEDIUM;
        } else {
            $riskLevel = self::RISK_LOW;
        }

        $riskReasons = [];
        $mitigationTips = [];

        if ($buildNarrative) {
            if ($bullTrap) {
                $riskReasons[] = "Bull Trap Terdeteksi: Harga sempat menembus Neckline ($" . number_format($neckline, 2) . ") namun gagal bertahan dan anjlok kembali di bawahnya.";
                $mitigationTips[] = "JANGAN BELI SEKARANG. Tunggu candle baru berhasil ditutup kembali di atas Neckline sebelum entri.";
                $mitigationTips[] = "Jika Anda sudah memegang posisi, pasang Stop Loss disiplin di $" . number_format($stopLossTight, 2) . " untuk memotong kerugian dini.";
            } elseif ($penetrationReversal) {
                $riskReasons[] = "Rejection Resistance Intraday: Harga sempat menyentuh garis Neckline ($" . number_format($neckline, 2) . ") namun ditekan turun dan gagal closing di atas resistance.";
                $mitigationTips[] = "Gunakan strategi Buy Stop Order tepat di atas harga tertinggi ($" . number_format($highestPostLow3, 2) . ") untuk mengonfirmasi penembusan sejati.";
            }

            if ($hasRejectionWick) {
                $riskReasons[] = "Upper Wick Rejection (" . round($upperWickRatio * 100) . "%): Lilin terakhir memiliki ekor atas panjang, menandakan aksi ambil untung / penolakan kuat dari penjual.";
                $mitigationTips[] = "Tunggu lilin konfirmasi berikutnya menembus harga tertinggi ekor ($" . number_format((float)$latestCandle['high'], 2) . ") sebelum membuka posisi baru.";
            }

            if ($lowVolumeBreakout) {
                $riskReasons[] = "Low Volume Breakout (RVOL " . number_format($rvol, 1) . "x): Penembusan terjadi dengan volume di bawah rata-rata (kurang partisipasi institusi).";
                $mitigationTips[] = "Hindari langsung beli agresif. Tunggu fase Retest Neckline dengan volume mengering (dry-up) lalu pantulan bervolume tinggi.";
            }

            if ($isOverextended) {
                $riskReasons[] = "Overextended Breakout (+" . number_format($distanceToNeckline, 1) . "%): Harga telah bergerak terlalu jauh di atas titik breakout tanpa istirahat.";
                $mitigationTips[] = "Hindari FOMO beli di pucuk. Tunggu harga pullback kembali ke area Golden Zone Neckline ($" . number_format($neckline, 2) . " - $" . number_format($neckline * 1.03, 2) . ").";
            }

            if (empty($riskReasons)) {
                $riskReasons[] = "Breakout Sehat & Solid: Penembusan didukung struktur harga yang rapi dan tanpa tekanan jual penolakan yang membahayakan.";
                $mitigationTips[] = "Pasang Stop Loss disiplin 2% di bawah Neckline ($" . number_format($stopLossTight, 2) . ") dan jalankan trailing stop bertahap saat mencapai TP1.";
            }
        }

        return [
            'risk_level' => $riskLevel,
            'risk_score' => $riskScore,
            'bull_trap' => $bullTrap,
            'penetration_reversal' => $penetrationReversal,
            'rejection_wick' => $hasRejectionWick,
            'upper_wick_pct' => round($upperWickRatio * 100, 1),
            'low_volume_breakout' => $lowVolumeBreakout,
            'overextended' => $isOverextended,
            'risk_reasons' => $riskReasons,
            'mitigation_strategies' => $mitigationTips,
        ];
    }

    /**
     * Hitung tingkat keyakinan (Confidence Score 0 - 100%)
     */
    private function calculateConfidence(
        string $patternType,
        array $low1,
        array $low2,
        array $low3,
        float $peak1,
        float $peak2,
        float $neckline,
        float $currentClose,
        bool $breakout,
        float $maxDiff,
        float $headDropLeft,
        float $headDropRight,
        float $shoulderDiff,
        array $candles,
        string $riskLevel = self::RISK_LOW,
        ?float $preAvgVol = null,
        ?int $preCurrentVol = null
    ): int {
        $score = 40; // Base score untuk pola yang terdeteksi

        if ($patternType === self::PATTERN_INVERSE_HS) {
            if ($shoulderDiff <= 0.02) {
                $score += 18;
            } elseif ($shoulderDiff <= 0.04) {
                $score += 12;
            } elseif ($shoulderDiff <= 0.08) {
                $score += 6;
            }
            if ($headDropLeft >= 0.04 && $headDropRight >= 0.04) {
                $score += 10;
            }
        } elseif ($patternType === self::PATTERN_SHAKEOUT_LOW) {
            $sweepPct = abs($low3['price'] - $low1['price']) / max($low1['price'], 0.01);
            if ($sweepPct <= 0.03) {
                $score += 16;
            } elseif ($sweepPct <= 0.05) {
                $score += 12;
            } else {
                $score += 6;
            }
            if ($low3['price'] < $low1['price']) {
                $score += 8;
            }
        } else {
            if ($maxDiff <= 0.01) {
                $score += 18;
            } elseif ($maxDiff <= 0.02) {
                $score += 12;
            } elseif ($maxDiff <= 0.03) {
                $score += 6;
            }
        }

        $peakDiff = abs($peak1 - $peak2) / max(($peak1 + $peak2) / 2, 0.01);
        if ($peakDiff <= 0.02) {
            $score += 10;
        } elseif ($peakDiff <= 0.05) {
            $score += 5;
        }

        if ($breakout) {
            $score += 15;
        }

        $low1Vol = (int) ($candles[$low1['index']]['volume'] ?? 0);
        $low3Vol = (int) ($candles[$low3['index']]['volume'] ?? 0);
        if ($low1Vol > 0 && $low3Vol < $low1Vol * 0.85) {
            $score += 10;
        }

        if ($preAvgVol !== null && $preCurrentVol !== null) {
            $avgVol = $preAvgVol;
            $currentVol = $preCurrentVol;
        } else {
            $vols = array_column($candles, 'volume');
            $avgVol = count($vols) > 0 ? (array_sum($vols) / count($vols)) : 1;
            $currentVol = (int) (end($candles)['volume'] ?? 0);
        }
        if ($avgVol > 0 && ($currentVol / $avgVol) >= 1.3) {
            $score += 7;
        }

        if ($riskLevel === self::RISK_HIGH) {
            $score -= 15;
        } elseif ($riskLevel === self::RISK_MEDIUM) {
            $score -= 5;
        }

        return (int) min(100, max(20, $score));
    }

    /**
     * Memuat candle harian atau intraday
     * @return array{0: array, 1: bool}
     */
    private function loadCandles(int $stockId, int $timeframe, int $lookback): array
    {
        if ($timeframe === self::TIMEFRAME_1D) {
            return [$this->dailyCandles($stockId, $lookback), false];
        }

        try {
            $rows = IntradayPrice::find()
                ->where(['stock_id' => $stockId, 'timeframe' => IntradayPrice::TF_1H])
                ->orderBy(['datetime' => SORT_DESC])
                ->limit(max($lookback * 4, 80))
                ->all();
        } catch (\Throwable $e) {
            \Yii::warning('Intraday unavailable (DB scan ' . $stockId . '): ' . $e->getMessage(), 'app\services\triplebottom');
            return [$this->dailyCandles($stockId, $lookback), true];
        }

        $base = [];
        foreach (array_reverse($rows) as $p) {
            $base[] = [
                'open' => (float) $p->open,
                'high' => (float) $p->high,
                'low' => (float) $p->low,
                'close' => (float) $p->close,
                'volume' => (int) $p->volume,
                'date' => $p->datetime,
            ];
        }

        if (count($base) >= self::MIN_INTRADAY_BARS) {
            $per = $timeframe === self::TIMEFRAME_2H ? 2 : ($timeframe === self::TIMEFRAME_4H ? 4 : 1);
            return [array_slice($this->aggregate($base, $per), -$lookback), false];
        }

        return [$this->dailyCandles($stockId, $lookback), true];
    }

    private function dailyCandles(int $stockId, int $lookback): array
    {
        $prices = DailyPrice::find()
            ->where(['stock_id' => $stockId])
            ->orderBy(['date' => SORT_DESC])
            ->limit($lookback)
            ->all();

        $out = [];
        foreach (array_reverse($prices) as $p) {
            $out[] = [
                'open' => (float) $p->open,
                'high' => (float) $p->high,
                'low' => (float) $p->low,
                'close' => (float) $p->close,
                'volume' => (int) $p->volume,
                'date' => $p->date,
            ];
        }
        return $out;
    }

    private function aggregate(array $bars, int $group): array
    {
        if ($group <= 1) {
            return $bars;
        }
        $out = [];
        $chunk = [];
        foreach ($bars as $b) {
            $chunk[] = $b;
            if (count($chunk) === $group) {
                $out[] = $this->mergeBarChunk($chunk);
                $chunk = [];
            }
        }
        if ($chunk !== []) {
            $out[] = $this->mergeBarChunk($chunk);
        }
        return $out;
    }

    private function mergeBarChunk(array $chunk): array
    {
        $first = $chunk[0];
        $last = end($chunk);
        $high = max(array_column($chunk, 'high'));
        $low = min(array_column($chunk, 'low'));
        $volume = (int) array_sum(array_column($chunk, 'volume'));
        return [
            'open' => (float) $first['open'],
            'high' => (float) $high,
            'low' => (float) $low,
            'close' => (float) $last['close'],
            'volume' => $volume,
            'date' => (string) $last['date'],
        ];
    }

    public static function getTimeframes(): array
    {
        return [
            self::TIMEFRAME_1D => '1 Day (Daily)',
            self::TIMEFRAME_4H => '4 Hours (Swing)',
            self::TIMEFRAME_2H => '2 Hours',
            self::TIMEFRAME_1H => '1 Hour (Intraday)',
        ];
    }

    public static function getTimeframeLabel(int $tf): string
    {
        $tf = self::normalizeTimeframe($tf);
        return self::getTimeframes()[$tf] ?? "{$tf}m";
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
        $trs = [];
        for ($i = 1; $i < $n; $i++) {
            $h = (float) $candles[$i]['high'];
            $l = (float) $candles[$i]['low'];
            $pc = (float) $candles[$i - 1]['close'];
            $trs[] = max($h - $l, abs($h - $pc), abs($l - $pc));
        }
        $slice = array_slice($trs, -$period);
        return count($slice) > 0 ? array_sum($slice) / count($slice) : 0.0;
    }

    public static function getPatternTypes(): array
    {
        return [
            self::PATTERN_ALL => 'Semua Pola (Triple Bottom, IHS & Shakeout)',
            self::PATTERN_TRIPLE_BOTTOM => 'Triple Bottom (3 Lembah Rata)',
            self::PATTERN_INVERSE_HS => 'Inverted Head & Shoulders (Bahu-Kepala-Bahu Terbalik)',
            self::PATTERN_SHAKEOUT_LOW => 'Triple Bottom (Shakeout Low / Liquidity Sweep)',
        ];
    }

    public static function getFalseBreakoutFilters(): array
    {
        return [
            self::RISK_ALL => 'Semua Tingkat Risiko',
            self::RISK_LOW => '🟢 Risiko Rendah (Aman)',
            self::RISK_MEDIUM => '🟡 Risiko Sedang (Butuh Konfirmasi)',
            self::RISK_HIGH => '🔴 Risiko Tinggi (Waspada)',
            self::RISK_BULL_TRAP => '⚠️ Terdeteksi Bull Trap / Gagal Breakout',
        ];
    }

    private function validateOptions(
        int $timeframe,
        int $lookback,
        float $tolerance,
        int $minSeparation,
        ?int $maxSeparation,
        float $necklineMinDepth
    ): void {
        $timeframe = self::normalizeTimeframe($timeframe);
        if (!array_key_exists($timeframe, self::getTimeframes())) {
            throw new \InvalidArgumentException("Timeframe tidak valid: {$timeframe}");
        }
        if ($lookback < 15 || $lookback > 500) {
            throw new \InvalidArgumentException("Lookback harus antara 15 dan 500 candle");
        }
        if ($tolerance <= 0 || $tolerance > 0.20) {
            throw new \InvalidArgumentException("Toleransi harus antara 0% dan 20%");
        }
        if ($minSeparation < 2) {
            throw new \InvalidArgumentException("Pemisahan minimal harus >= 2");
        }
        if ($maxSeparation !== null && $maxSeparation < $minSeparation) {
            throw new \InvalidArgumentException("Pemisahan maksimal harus >= minimal");
        }
        if ($necklineMinDepth < 0 || $necklineMinDepth > 0.50) {
            throw new \InvalidArgumentException("Kedalaman neckline minimal harus antara 0% dan 50%");
        }
    }
}
