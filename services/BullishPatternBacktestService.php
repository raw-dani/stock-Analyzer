<?php

declare(strict_types=1);

namespace app\services;

use app\models\Stock;

/**
 * BullishPatternBacktestService
 *
 * Engine validasi & backtesting walk-forward historis untuk 5 pola Bullish Continuation & Breakout:
 * Cup & Handle, Bullish Flag, Bullish Pennant, Bullish Rectangle, dan Ascending Triangle.
 * - Strictly anti-lookahead bar-by-bar simulation (70% Train / 30% Out-of-Sample Test).
 * - Entry Mode: 'breakout' (Breakout Resistance A+), 'all' (Breakout + Retest + Bounce/Shakeout), 'early' (Support Bounce / Shakeout Low).
 * - Learning TP: Measured Move (0.5x / 1.0x), Tight, Balanced, ATR-Smart, Adaptive, Standard.
 * - False Breakout / Bull Trap Guard & Volume Confirmation Guard.
 * - Penghitungan MFE empiris (P35/P60/P80) untuk kalibrasi live TP1/TP2/TP3.
 */
final class BullishPatternBacktestService
{
    public const TIMEFRAME_1H = BullishPatternService::TIMEFRAME_1H;
    public const TIMEFRAME_2H = BullishPatternService::TIMEFRAME_2H;
    public const TIMEFRAME_4H = BullishPatternService::TIMEFRAME_4H;
    public const TIMEFRAME_1D = BullishPatternService::TIMEFRAME_1D;

    public const MODE_BREAKOUT = 'breakout';
    public const MODE_ALL      = 'all';
    public const MODE_EARLY    = 'early';

    public const TP_MODEL_MEASURED = 'measured';

    private BullishPatternService $bpService;

    public function __construct(?BullishPatternService $bpService = null)
    {
        $this->bpService = $bpService ?? new BullishPatternService();
    }

    /**
     * Daftar model Target Profit untuk Backtest & Auto-Learning Bullish Pattern.
     *
     * @return array<string, string>
     */
    public static function getTpModels(): array
    {
        return array_merge(
            [self::TP_MODEL_MEASURED => 'Measured Move (0.5x / 1.0x Tinggi Pola)'],
            BacktestMetricsHelper::getTpModels()
        );
    }

    /** @return string[] */
    public static function getTpModelNames(): array
    {
        return array_keys(self::getTpModels());
    }

    public static function getTpLabel(string $tpModel): string
    {
        if ($tpModel === self::TP_MODEL_MEASURED) {
            return 'Measured Move (0.5x / 1.0x)';
        }
        return BacktestMetricsHelper::getTpLabel($tpModel);
    }

    /** @return array{tp1: string, tp2: string} */
    public static function getTpRLabels(string $tpModel): array
    {
        if ($tpModel === self::TP_MODEL_MEASURED) {
            return ['tp1' => '0.5x H', 'tp2' => '1.0x H'];
        }
        return BacktestMetricsHelper::getTpRLabels($tpModel);
    }

    /**
     * Pre-compute seluruh 5 pola Bullish per bar agar Auto-Learning menguji kombinasi
     * Focus Pattern × Entry Mode × TP Model × Filter Guard dengan super cepat dalam 1 kali pass.
     *
     * @return array<int, array<string, array<string, mixed>>>
     */
    public function buildPatternCache(array $candles, array $options = []): array
    {
        $sliceLookback = max(45, min(120, (int) ($options['sliceWindow'] ?? 95)));
        $totalBars = count($candles);
        $startBar = 30;
        $cache = [];

        for ($i = $startBar; $i < $totalBars; $i++) {
            $sliceWindow = min($sliceLookback, $i + 1);
            $sliceCandles = array_slice($candles, $i - $sliceWindow + 1, $sliceWindow);
            $cache[$i] = $this->bpService->detectAllPatternsFromCandles($sliceCandles);
        }

        return $cache;
    }

    /**
     * Jalankan backtesting Bullish Pattern untuk 1 saham.
     *
     * @return array<string, mixed>
     */
    public function runStockBacktest(Stock $stock, array $options = []): array
    {
        $timeframe = BullishPatternService::normalizeTimeframe((int) ($options['timeframe'] ?? BullishPatternService::DEFAULT_TIMEFRAME));
        $lookbackCandles = (int) ($options['lookbackCandles'] ?? 300);
        $patternType = (string) ($options['patternType'] ?? BullishPatternService::PATTERN_ALL);
        if (!array_key_exists($patternType, BullishPatternService::getPatternTypes())) {
            $patternType = BullishPatternService::PATTERN_ALL;
        }

        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $totalCostPct = $feePct + $slippagePct;
        $splitRatio = (float) ($options['splitRatio'] ?? 0.70);

        $entryMode = (string) ($options['entryMode'] ?? self::MODE_BREAKOUT);
        if (!in_array($entryMode, [self::MODE_BREAKOUT, self::MODE_ALL, self::MODE_EARLY], true)) {
            $entryMode = self::MODE_BREAKOUT;
        }
        $is2h = ($timeframe === self::TIMEFRAME_2H);
        $defaultTp = ($is2h && in_array('atr_dynamic', self::getTpModelNames(), true))
            ? 'atr_dynamic'
            : self::TP_MODEL_MEASURED;

        $tpModel = (string) ($options['tpModel'] ?? $defaultTp);
        if (!in_array($tpModel, self::getTpModelNames(), true)) {
            $tpModel = $defaultTp;
        }
        $trendFilter = (bool) ($options['trendFilter'] ?? true);
        $volumeFilter = (bool) ($options['volumeFilter'] ?? true);
        $trailingSl = (bool) ($options['trailingSl'] ?? true);
        $minRr = (float) ($options['minRr'] ?? ($is2h ? 1.50 : 1.20));
        $maxBreakoutZone = (float) ($options['maxBreakoutZone'] ?? ($is2h ? 2.0 : 3.0));
        $maxHoldBars = max(0, (int) ($options['maxHoldBars'] ?? ($is2h ? 20 : 0)));

        // 1. Ambil Candle Berurutan Kronologis (ASC) — dukung preloaded candles saat Auto-Learning
        if (!empty($options['candles']) && is_array($options['candles'])) {
            $candles = $options['candles'];
            $approx = (bool) ($options['approximated'] ?? false);
        } else {
            [$candles, $approx] = $this->bpService->getAnalysisCandles((int) $stock->id, $timeframe, $lookbackCandles);
        }
        $totalBars = count($candles);

        if ($totalBars < 45) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} tidak mencukupi untuk backtest Bullish Pattern (tersedia {$totalBars} candle, butuh minimal 45 candle).",
                'stock' => $stock,
            ];
        }

        $precomputed = is_array($options['precomputedPatterns'] ?? null) ? $options['precomputedPatterns'] : [];

        // 2. Scan sinyal historis bar demi bar (Strictly anti-lookahead)
        $allSignals = [];
        $splitIndex = (int) floor($totalBars * $splitRatio);
        $startBar = 30;
        $currentTradeActiveUntil = -1;

        for ($i = $startBar; $i < $totalBars; $i++) {
            if ($i < $currentTradeActiveUntil) {
                continue;
            }

            $sliceWindow = min(95, $i + 1);
            $sliceCandles = array_slice($candles, $i - $sliceWindow + 1, $sliceWindow);

            $hasCachedMap = array_key_exists($i, $precomputed);
            $cachedMap = $hasCachedMap ? (is_array($precomputed[$i]) ? $precomputed[$i] : []) : [];

            $pattern = $this->detectBarBullishPattern(
                $sliceCandles,
                $patternType,
                $entryMode,
                $tpModel,
                $trendFilter,
                $volumeFilter,
                $timeframe,
                $minRr,
                $maxBreakoutZone,
                $hasCachedMap,
                $cachedMap
            );

            if ($pattern === null) {
                continue;
            }

            $slMode = ($tpModel === self::TP_MODEL_MEASURED || !$trailingSl) ? 'trailing_pattern' : 'bep';

            $evaluated = BacktestMetricsHelper::evaluateForwardOutcome($candles, $i, $pattern, $totalCostPct, [
                'maxHoldBars'   => $maxHoldBars,
                'slMode'        => $slMode,
                'trailingSl'    => $trailingSl,
                'necklinePrice' => (float) ($pattern['resistance_price'] ?? $pattern['entry_price']),
                'patternHeight' => (float) ($pattern['pattern_height'] ?? 0.0),
            ]);
            $evaluated['split_type'] = ($i < $splitIndex) ? 'train' : 'test';
            $allSignals[] = $evaluated;

            $holdingBars = max(4, (int) ($evaluated['holding_bars'] ?? 4));
            $currentTradeActiveUntil = $i + $holdingBars;
            $i += max(2, min(6, $holdingBars - 1));
        }

        // 3. Agregasi Metrik Performa
        $trainSignals = array_values(array_filter($allSignals, fn ($s) => $s['split_type'] === 'train'));
        $testSignals = array_values(array_filter($allSignals, fn ($s) => $s['split_type'] === 'test'));

        $trainStats = BacktestMetricsHelper::compileStats($trainSignals);
        $testStats = BacktestMetricsHelper::compileStats($testSignals);
        $combinedStats = BacktestMetricsHelper::compileStats($allSignals);

        return [
            'success' => true,
            'stock' => $stock,
            'params' => [
                'timeframe' => $timeframe,
                'timeframeLabel' => BullishPatternService::getTimeframeLabel($timeframe),
                'lookbackCandles' => $lookbackCandles,
                'patternType' => $patternType,
                'totalBarsLoaded' => $totalBars,
                'approximated' => $approx,
                'lastBarDate' => (string) ($candles[$totalBars - 1]['date'] ?? ''),
                'splitRatio' => $splitRatio,
                'feePct' => $feePct,
                'slippagePct' => $slippagePct,
                'totalCostPct' => $totalCostPct,
                'entryMode' => $entryMode,
                'tpModel' => $tpModel,
                'trendFilter' => $trendFilter,
                'volumeFilter' => $volumeFilter,
                'trailingSl' => $trailingSl,
                'minRr' => $minRr,
                'maxBreakoutZone' => $maxBreakoutZone,
                'maxHoldBars' => $maxHoldBars,
                'trainRange' => [
                    'start' => $candles[$startBar]['date'] ?? '',
                    'end' => $candles[min($splitIndex - 1, $totalBars - 1)]['date'] ?? '',
                    'bars' => $splitIndex - $startBar,
                ],
                'testRange' => [
                    'start' => $candles[min($splitIndex, $totalBars - 1)]['date'] ?? '',
                    'end' => $candles[$totalBars - 1]['date'] ?? '',
                    'bars' => $totalBars - $splitIndex,
                ],
            ],
            'train' => $trainStats,
            'test' => $testStats,
            'combined' => $combinedStats,
            'recentTrades' => array_slice(array_reverse($allSignals), 0, 20),
        ];
    }

    /**
     * Pilih pola Bullish terbaik pada potongan bar & terapkan Filter Guard + TP Model.
     */
    private function detectBarBullishPattern(
        array $slice,
        string $patternType,
        string $entryMode,
        string $tpModel,
        bool $trendFilter,
        bool $volumeFilter,
        int $timeframe,
        float $minRr = 1.20,
        float $maxBreakoutZone = 3.0,
        bool $hasCachedMap = false,
        array $cachedMap = []
    ): ?array {
        $n = count($slice);
        if ($n < 25) {
            return null;
        }

        if ($hasCachedMap) {
            if ($patternType === BullishPatternService::PATTERN_ALL) {
                $pattern = null;
                foreach ($cachedMap as $cand) {
                    if ($pattern === null || ($cand['confidence'] ?? 0) > ($pattern['confidence'] ?? 0)) {
                        $pattern = $cand;
                    }
                }
            } else {
                $pattern = $cachedMap[$patternType] ?? null;
            }
        } else {
            $pattern = $this->bpService->detectPatternFromCandles($slice, [
                'patternType' => $patternType,
            ]);
        }

        if ($pattern === null) {
            return null;
        }

        $distPct = (float) ($pattern['distance_resistance_pct'] ?? 0.0);
        $tradeStatus = $pattern['trade_status'] ?? '';
        $isBreakout = ($tradeStatus === BullishPatternService::STATUS_BUY_ZONE && $distPct <= $maxBreakoutZone);
        $isRetest = ($tradeStatus === BullishPatternService::STATUS_RETEST);
        $isEarly = in_array($tradeStatus, [
            BullishPatternService::STATUS_CONSOLIDATION_BOUNCE,
            BullishPatternService::STATUS_SHAKEOUT_LOW,
        ], true);

        // Tolak breakout lama agar simulasi tidak masuk terlalu terlambat
        $boAge = (int) ($pattern['breakout_age_bars'] ?? 0);
        if ($isBreakout && !$isRetest && $boAge > 2) {
            return null;
        }

        // 1. Filter Entry Mode
        if ($entryMode === self::MODE_BREAKOUT && !$isBreakout) {
            return null;
        } elseif ($entryMode === self::MODE_EARLY && !$isEarly) {
            return null;
        } elseif (!$isBreakout && !$isRetest && !$isEarly) {
            return null;
        }

        $currentClose = (float) $slice[$n - 1]['close'];
        $currentOpen  = (float) $slice[$n - 1]['open'];

        // 2. Bull Trap & Trend Guard Filter
        if ($trendFilter) {
            if (!empty($pattern['bull_trap_detected']) || ($pattern['false_breakout_risk'] ?? '') === BullishPatternService::RISK_HIGH) {
                return null;
            }
            $closes = array_column($slice, 'close');
            $sma20 = count($closes) >= 20 ? (array_sum(array_slice($closes, -20)) / 20) : $currentClose;
            if ($isEarly && $currentClose < ($sma20 * 0.94)) {
                return null;
            }
            if (($isBreakout || $isRetest) && $currentClose < ($sma20 * 0.96)) {
                return null;
            }
        }

        // 3. Volume Confirmation Guard
        $breakoutRvol = (float) ($pattern['breakout_rvol'] ?? ($pattern['rvol'] ?? 1.0));
        if ($volumeFilter) {
            if (($isBreakout || $isRetest) && $breakoutRvol < 1.15 && empty($pattern['volume_dry_up'])) {
                return null;
            }
            if ($isEarly) {
                if (empty($pattern['volume_dry_up']) && empty($pattern['is_shakeout_low'])) {
                    return null;
                }
                if ($currentClose <= $currentOpen) {
                    return null;
                }
            }
        }

        // 4. Level Entry, SL, dan Target TP1/TP2 Berdasarkan TP Model
        $entryPrice = $currentClose;
        $resPrice = (float) $pattern['resistance_line'];
        $patternHeight = (float) $pattern['pattern_height'];
        $atr = (float) ($pattern['atr'] ?? ($entryPrice * 0.02));

        if ($isBreakout) {
            $stopLoss = (float) $pattern['stop_loss_tight'];
        } elseif ($isRetest) {
            $stopLoss = (float) ($pattern['stop_loss_retest'] ?? $pattern['stop_loss_tight']);
        } else {
            $stopLoss = (float) $pattern['stop_loss_swing'];
        }

        $isDaily = ($timeframe === self::TIMEFRAME_1D);
        $maxAllowedSlPct = $isDaily ? ($isEarly ? 0.075 : 0.055) : ($isEarly ? 0.05 : 0.038);
        if ($entryPrice > 0 && (($entryPrice - $stopLoss) / $entryPrice) > $maxAllowedSlPct) {
            $stopLoss = round($entryPrice * (1 - $maxAllowedSlPct), 2);
        }

        if (($entryPrice - $stopLoss) < ($entryPrice * 0.008)) {
            $stopLoss = round($entryPrice * 0.985, 2);
        }

        if ($tpModel === self::TP_MODEL_MEASURED) {
            if ($isEarly) {
                $tp1 = round($resPrice, 2);
                $tp2 = (float) $pattern['tp1_price'];
            } else {
                $tp1 = (float) $pattern['tp1_price'];
                $tp2 = (float) $pattern['tp2_price'];
            }
            if ($tp1 <= $entryPrice) {
                $tp1 = round($entryPrice + max($patternHeight * 0.50, $entryPrice * 0.02), 2);
            }
            if ($tp2 <= $tp1) {
                $tp2 = round($tp1 + max($patternHeight * 0.50, $entryPrice * 0.02), 2);
            }
        } else {
            $tpLevels = BacktestMetricsHelper::calculateTpLevels($entryPrice, $stopLoss, $atr, $tpModel);
            $tp1 = $tpLevels['tp1'];
            $tp2 = $tpLevels['tp2'];
        }

        $risk = max(0.01, $entryPrice - $stopLoss);
        $fullRr = round(($tp2 - $entryPrice) / $risk, 2);

        if ($fullRr < $minRr) {
            return null;
        }

        $badge = BullishPatternService::getPatternBadge((string) ($pattern['pattern_type'] ?? ''));
        $shortName = $badge['label'] ?? 'Bullish';
        $signalName = $isBreakout
            ? "Breakout {$shortName}"
            : ($isRetest ? "Retest {$shortName}" : (!empty($pattern['is_shakeout_low']) ? "Shakeout {$shortName}" : "Bounce {$shortName}"));
        $badgeClass = $isBreakout ? 'success' : ($isRetest ? 'info text-dark' : 'primary');

        return [
            'date' => $slice[$n - 1]['date'],
            'entry_price' => $entryPrice,
            'stop_loss' => $stopLoss,
            'target_tp1' => $tp1,
            'target_tp2' => $tp2,
            'resistance_price' => round($resPrice, 2),
            'support_price' => round((float) $pattern['support_base'], 2),
            'pattern_type' => $pattern['pattern_type'] ?? BullishPatternService::PATTERN_CUP_AND_HANDLE,
            'pattern_height' => round($patternHeight, 2),
            'is_breakout' => $isBreakout,
            'is_early' => $isEarly,
            'risk_reward' => $fullRr,
            'rvol' => round($breakoutRvol, 2),
            'risk_pct' => round((($entryPrice - $stopLoss) / max($entryPrice, 0.01)) * 100, 2),
            'tp1_gain_pct' => round((($tp1 - $entryPrice) / max($entryPrice, 0.01)) * 100, 2),
            'tp2_gain_pct' => round((($tp2 - $entryPrice) / max($entryPrice, 0.01)) * 100, 2),
            'signal_name' => $signalName,
            'badge_class' => $badgeClass,
        ];
    }
}
