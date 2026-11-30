<?php

declare(strict_types=1);

namespace app\services;

use app\models\Stock;

/**
 * DoubleBottomBacktestService (Optimized Institutional Edition)
 *
 * Menguji performa historis sinyal pola Double Bottom (W Reversal)
 * untuk satu kode saham secara empiris, robust, dan anti-lookahead bias.
 *
 * Fitur & Optimasi Utama:
 * - Opsi Entry Mode: 'breakout' (Breakout Neckline A+), 'all' (Breakout + Early), 'early' (Rejection B2).
 * - Multi-Model Target Profit (TP Model Learning): Measured W (0.5x/1.0x), Tight, Balanced, ATR-Smart, Adaptive, Standard.
 * - Multi-Timeframe Trend Filter & Anti-Falling-Knife.
 * - Volume Confirmation: Dry-up di Lembah 2 dan Breakout Volume Surge.
 * - Anti-Overlapping / Trade Cooldown & Dynamic Trailing BEP / SL Management.
 * - Hitung kuantil MFE historis (P35, P60, P80) untuk kalibrasi live TP1/TP2/TP3.
 */
final class DoubleBottomBacktestService
{
    public const TIMEFRAME_1H = 1;
    public const TIMEFRAME_2H = 2;
    public const TIMEFRAME_4H = 4;
    public const TIMEFRAME_1D = 24;

    public const MODE_BREAKOUT = 'breakout';
    public const MODE_ALL      = 'all';
    public const MODE_EARLY    = 'early';

    public const TP_MODEL_MEASURED = 'measured';

    private DoubleBottomService $dbService;

    public function __construct(?DoubleBottomService $dbService = null)
    {
        $this->dbService = $dbService ?? new DoubleBottomService();
    }

    /**
     * Daftar model Target Profit yang tersedia untuk Backtest & Auto-Learning Double Bottom.
     *
     * @return array<string, string>
     */
    public static function getTpModels(): array
    {
        return array_merge(
            [self::TP_MODEL_MEASURED => 'Measured Move W (0.5x / 1.0x Tinggi W)'],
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
            return 'Measured W (0.5x / 1.0x)';
        }
        return BacktestMetricsHelper::getTpLabel($tpModel);
    }

    /** @return array{tp1: string, tp2: string} */
    public static function getTpRLabels(string $tpModel): array
    {
        if ($tpModel === self::TP_MODEL_MEASURED) {
            return ['tp1' => '0.5x W', 'tp2' => '1.0x W'];
        }
        return BacktestMetricsHelper::getTpRLabels($tpModel);
    }

    /**
     * Pre-compute raw pola Double Bottom per bar agar Auto-Learning dapat menguji puluhan
     * kombinasi (entryMode × tpModel × volumeFilter × trailingSl) dengan super cepat tanpa duplikasi scan geometri.
     *
     * @return array<int, array<string, mixed>|false>
     */
    public function buildPatternCache(array $candles, array $dailyCandlesAll = [], array $options = []): array
    {
        $timeframe = (int) ($options['timeframe'] ?? DoubleBottomService::DEFAULT_TIMEFRAME);
        $tolerance = (float) (($options['tolerancePercent'] ?? 2.5) / 100);
        $minSeparation = (int) ($options['minSeparation'] ?? DoubleBottomService::DEFAULT_MIN_SEPARATION);
        $maxSeparation = (int) ($options['maxSeparation'] ?? 35);
        $necklineMinDepth = (float) ($options['necklineMinDepth'] ?? DoubleBottomService::NECKLINE_MIN_DEPTH);
        $trendFilter = (bool) ($options['trendFilter'] ?? true);
        $maxBreakoutZone = (float) ($options['maxBreakoutZone'] ?? 3.5);

        $totalBars = count($candles);
        $startBar = 25;
        $cache = [];

        for ($i = $startBar; $i < $totalBars; $i++) {
            $sliceWindow = min(80, $i + 1);
            $sliceCandles = array_slice($candles, $i - $sliceWindow + 1, $sliceWindow);

            $dailySlice = $sliceCandles;
            if ($timeframe !== self::TIMEFRAME_1D && !empty($dailyCandlesAll)) {
                $barDatePrefix = substr((string) ($candles[$i]['date'] ?? ''), 0, 10);
                $dailySlice = array_slice(
                    array_values(array_filter($dailyCandlesAll, fn ($dc) => ($dc['date'] ?? '') <= $barDatePrefix)),
                    -60
                );
            }

            $pattern = $this->dbService->detectPatternFromCandles($sliceCandles, [
                'timeframe'             => $timeframe,
                'tolerance'             => $tolerance,
                'minSeparation'         => $minSeparation,
                'maxSeparation'         => $maxSeparation,
                'necklineMinDepth'      => $necklineMinDepth,
                'requirePriorDowntrend' => $trendFilter,
                'maxBreakoutZone'       => $maxBreakoutZone,
                'maxBreakoutAge'        => 2,
            ], $dailySlice);

            $cache[$i] = $pattern ?? false;
        }

        return $cache;
    }

    /**
     * Jalankan backtesting Double Bottom untuk 1 saham.
     *
     * @param Stock $stock
     * @param array $options {
     *     timeframe?: int,
     *     lookbackCandles?: int,
     *     tolerancePercent?: float,
     *     minSeparation?: int,
     *     maxSeparation?: int,
     *     necklineMinDepth?: float,
     *     feePct?: float,
     *     slippagePct?: float,
     *     splitRatio?: float,
     *     entryMode?: string,
     *     tpModel?: string,
     *     trendFilter?: bool,
     *     volumeFilter?: bool,
     *     trailingSl?: bool,
     *     minRr?: float,
     *     maxBreakoutZone?: float,
     *     maxHoldBars?: int,
     *     candles?: array,
     *     approximated?: bool,
     *     dailyCandles?: array,
     *     precomputedPatterns?: array,
     * }
     * @return array<string, mixed>
     */
    public function runStockBacktest(Stock $stock, array $options = []): array
    {
        $timeframe = (int) ($options['timeframe'] ?? DoubleBottomService::DEFAULT_TIMEFRAME);
        $lookbackCandles = (int) ($options['lookbackCandles'] ?? 300);
        $tolerancePct = round((float) ($options['tolerancePercent'] ?? 2.5), 1);
        $tolerance = $tolerancePct / 100.0;
        $minSeparation = (int) ($options['minSeparation'] ?? DoubleBottomService::DEFAULT_MIN_SEPARATION);
        $maxSeparation = (int) ($options['maxSeparation'] ?? 35);
        $necklineMinDepth = (float) ($options['necklineMinDepth'] ?? DoubleBottomService::NECKLINE_MIN_DEPTH);

        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $totalCostPct = $feePct + $slippagePct;
        $splitRatio = (float) ($options['splitRatio'] ?? 0.70);

        $entryMode = (string) ($options['entryMode'] ?? self::MODE_BREAKOUT);
        if (!in_array($entryMode, [self::MODE_BREAKOUT, self::MODE_ALL, self::MODE_EARLY], true)) {
            $entryMode = self::MODE_BREAKOUT;
        }
        $tpModel = (string) ($options['tpModel'] ?? self::TP_MODEL_MEASURED);
        if (!in_array($tpModel, self::getTpModelNames(), true)) {
            $tpModel = self::TP_MODEL_MEASURED;
        }
        $trendFilter = (bool) ($options['trendFilter'] ?? true);
        $volumeFilter = (bool) ($options['volumeFilter'] ?? true);
        $trailingSl = (bool) ($options['trailingSl'] ?? true);
        $minRr = (float) ($options['minRr'] ?? 1.20);
        $maxBreakoutZone = (float) ($options['maxBreakoutZone'] ?? 3.5);
        $maxHoldBars = max(0, (int) ($options['maxHoldBars'] ?? 0));

        // 1. Ambil Candle Berurutan Kronologis (ASC) — dukung preloaded candles saat Auto-Learning
        if (!empty($options['candles']) && is_array($options['candles'])) {
            $candles = $options['candles'];
            $approx = (bool) ($options['approximated'] ?? false);
        } else {
            [$candles, $approx] = $this->dbService->getAnalysisCandles((int) $stock->id, $timeframe, $lookbackCandles);
        }
        $totalBars = count($candles);

        if ($totalBars < 40) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} tidak mencukupi untuk backtest (tersedia {$totalBars} candle, butuh minimal 40 candle).",
                'stock' => $stock,
            ];
        }

        // Ambil konteks daily penuh jika timeframe intraday agar MTF tetap bebas lookahead
        if (isset($options['dailyCandles']) && is_array($options['dailyCandles'])) {
            $dailyCandlesAll = $options['dailyCandles'];
        } else {
            $dailyCandlesAll = ($timeframe !== self::TIMEFRAME_1D)
                ? $this->dbService->getAnalysisCandles((int) $stock->id, self::TIMEFRAME_1D, max(200, (int) ceil($lookbackCandles / 2) + 60))[0]
                : [];
        }

        $precomputed = is_array($options['precomputedPatterns'] ?? null) ? $options['precomputedPatterns'] : [];

        // 2. Scan sinyal historis bar demi bar (Strictly anti-lookahead)
        $allSignals = [];
        $splitIndex = (int) floor($totalBars * $splitRatio);
        $startBar = 25;
        $currentTradeActiveUntil = -1;

        for ($i = $startBar; $i < $totalBars; $i++) {
            if ($i < $currentTradeActiveUntil) {
                continue;
            }

            $sliceWindow = min(80, $i + 1);
            $sliceCandles = array_slice($candles, $i - $sliceWindow + 1, $sliceWindow);

            $dailySlice = $sliceCandles;
            if ($timeframe !== self::TIMEFRAME_1D && !empty($dailyCandlesAll)) {
                $barDatePrefix = substr((string) ($candles[$i]['date'] ?? ''), 0, 10);
                $dailySlice = array_slice(
                    array_values(array_filter($dailyCandlesAll, fn ($dc) => ($dc['date'] ?? '') <= $barDatePrefix)),
                    -60
                );
            }

            $hasCachedPattern = array_key_exists($i, $precomputed);
            $cachedPat = $hasCachedPattern ? ($precomputed[$i] ?: null) : null;

            $pattern = $this->detectBarDoubleBottom(
                $sliceCandles,
                $tolerance,
                $minSeparation,
                $maxSeparation,
                $necklineMinDepth,
                $entryMode,
                $tpModel,
                $trendFilter,
                $volumeFilter,
                $timeframe,
                $minRr,
                $maxBreakoutZone,
                $dailySlice,
                $hasCachedPattern,
                $cachedPat
            );

            if ($pattern === null) {
                continue;
            }

            // Pilih mode trailing SL sesuai tpModel & parameter user
            $slMode = ($tpModel === self::TP_MODEL_MEASURED || !$trailingSl) ? 'trailing_pattern' : 'bep';

            $evaluated = BacktestMetricsHelper::evaluateForwardOutcome($candles, $i, $pattern, $totalCostPct, [
                'maxHoldBars'   => $maxHoldBars,
                'slMode'        => $slMode,
                'trailingSl'    => $trailingSl,
                'necklinePrice' => (float) ($pattern['neckline_price'] ?? $pattern['entry_price']),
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
                'timeframeLabel' => DoubleBottomService::getTimeframeLabel($timeframe),
                'lookbackCandles' => $lookbackCandles,
                'tolerancePercent' => $tolerancePct,
                'minSeparation' => $minSeparation,
                'maxSeparation' => $maxSeparation,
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
     * Deteksi pembentukan pola Double Bottom pada potongan sliceCandles memakai mesin inti DoubleBottomService.
     */
    private function detectBarDoubleBottom(
        array $slice,
        float $tolerance,
        int $minSep,
        int $maxSep,
        float $necklineMinDepth,
        string $entryMode,
        string $tpModel,
        bool $trendFilter,
        bool $volumeFilter,
        int $timeframe = DoubleBottomService::DEFAULT_TIMEFRAME,
        float $minRr = 1.20,
        float $maxBreakoutZone = 3.5,
        array $dailySlice = [],
        bool $hasCachedPattern = false,
        ?array $cachedPattern = null
    ): ?array {
        $n = count($slice);
        if ($n < 20) {
            return null;
        }

        if ($hasCachedPattern) {
            $pattern = $cachedPattern;
        } else {
            $pattern = $this->dbService->detectPatternFromCandles($slice, [
                'timeframe'             => $timeframe,
                'tolerance'             => $tolerance,
                'minSeparation'         => $minSep,
                'maxSeparation'         => $maxSep,
                'necklineMinDepth'      => $necklineMinDepth,
                'requirePriorDowntrend' => $trendFilter,
                'maxBreakoutZone'       => $maxBreakoutZone,
                'maxBreakoutAge'        => 2,
            ], $dailySlice);
        }

        if ($pattern === null) {
            return null;
        }

        $tradeStatus = $pattern['trade_status'] ?? '';
        $isBreakout = ($tradeStatus === 'buy_zone');
        $isRetest = ($tradeStatus === 'retest');
        $isEarly = ($tradeStatus === 'early_setup');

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

        // 2. Anti-Falling-Knife untuk Early Setup
        $closes = array_column($slice, 'close');
        $sma20 = count($closes) >= 20 ? (array_sum(array_slice($closes, -20)) / 20) : $currentClose;
        if ($trendFilter && $isEarly && $currentClose < ($sma20 * 0.95)) {
            return null;
        }

        // 3. Filter Konfirmasi Volume
        $breakoutRvol = (float) ($pattern['breakout_rvol'] ?? ($pattern['rvol'] ?? 1.0));
        if ($volumeFilter) {
            if (($isBreakout || $isRetest) && $breakoutRvol < 1.15) {
                return null;
            }
            if ($isEarly) {
                if (empty($pattern['volume_dry_up'])) {
                    return null;
                }
                if ($currentClose <= $currentOpen) {
                    return null;
                }
            }
        }

        // 4. Level Entry, SL, dan Target TP1/TP2 Berdasarkan TP Model
        $entryPrice = $currentClose;
        $neckPrice = (float) $pattern['neckline'];
        $patternHeight = (float) $pattern['pattern_height'];
        $atr = (float) ($pattern['atr'] ?? ($entryPrice * 0.02));

        if ($isBreakout) {
            $stopLoss = (float) $pattern['stop_loss_tight'];
        } elseif ($isRetest) {
            $stopLoss = (float) $pattern['stop_loss_retest'];
        } else {
            $stopLoss = (float) $pattern['stop_loss_swing'];
        }

        $maxAllowedSlPct = ($timeframe >= 24) ? ($isEarly ? 0.07 : 0.05) : ($isEarly ? 0.045 : 0.035);
        if ($entryPrice > 0 && (($entryPrice - $stopLoss) / $entryPrice) > $maxAllowedSlPct) {
            $stopLoss = round($entryPrice * (1 - $maxAllowedSlPct), 2);
        }

        if (($entryPrice - $stopLoss) < ($entryPrice * 0.008)) {
            $stopLoss = round($entryPrice * 0.985, 2);
        }

        if ($tpModel === self::TP_MODEL_MEASURED) {
            if ($isEarly) {
                $tp1 = round($neckPrice, 2);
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

        $signalName = $isBreakout
            ? 'Breakout Neckline W'
            : ($isRetest ? 'Retest Neckline W' : 'Early Rebound Lembah 2');
        $badgeClass = $isBreakout ? 'success' : ($isRetest ? 'info text-dark' : 'primary');

        return [
            'date' => $slice[$n - 1]['date'],
            'entry_price' => $entryPrice,
            'stop_loss' => $stopLoss,
            'target_tp1' => $tp1,
            'target_tp2' => $tp2,
            'neckline_price' => round($neckPrice, 2),
            'low1_price' => round((float) $pattern['low1_price'], 2),
            'low2_price' => round((float) $pattern['low2_price'], 2),
            'low2_idx_in_slice' => (int) $pattern['low2_index'],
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
