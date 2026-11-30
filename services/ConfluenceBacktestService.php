<?php

declare(strict_types=1);

namespace app\services;

use app\models\Stock;

/**
 * ConfluenceBacktestService
 *
 * Engine validasi & backtesting walk-forward historis untuk strategi Multi-Indicator Confluence:
 * - Strictly anti-lookahead bar-by-bar simulation (70% In-Sample Train / 30% Out-of-Sample Test).
 * - Entry Mode:
 *   - 'strong_buy': Strong Confluence / A+ / MACD Cross dengan skor >= minScore
 *   - 'all_buy': Semua sinyal Buy (Strong Buy + Buy) dengan skor >= minScore
 *   - 'a_plus': Khusus A+ Golden Pocket / Shakeout Low / Pin Bar dengan skor >= minScore
 * - Learning TP: Measured (Fibonacci / Swing 1.8R–3.0R), Tight, Balanced, ATR-Smart, Adaptive, Standard.
 * - Filter Guard: Higher TF / EMA Trend Filter & Volume / Pin Bar Confirmation Guard + Trailing BEP.
 * - MFE empiris (P35/P60/P80) dikomputasi oleh BacktestMetricsHelper untuk kalibrasi live TP1/TP2/TP3.
 */
final class ConfluenceBacktestService
{
    public const TIMEFRAME_1H = MultiIndicatorStrategyService::TIMEFRAME_1H;
    public const TIMEFRAME_2H = MultiIndicatorStrategyService::TIMEFRAME_2H;
    public const TIMEFRAME_4H = MultiIndicatorStrategyService::TIMEFRAME_4H;
    public const TIMEFRAME_1D = MultiIndicatorStrategyService::TIMEFRAME_1D;

    public const MODE_STRONG_BUY = 'strong_buy';
    public const MODE_ALL_BUY    = 'all_buy';
    public const MODE_A_PLUS     = 'a_plus';

    public const TP_MODEL_MEASURED = 'measured';

    private MultiIndicatorStrategyService $strategyService;

    public function __construct(?MultiIndicatorStrategyService $strategyService = null)
    {
        $this->strategyService = $strategyService ?? new MultiIndicatorStrategyService();
    }

    /**
     * Daftar model Target Profit untuk Backtest & Auto-Learning Strategy Confluence.
     *
     * @return array<string, string>
     */
    public static function getTpModels(): array
    {
        return array_merge(
            [self::TP_MODEL_MEASURED => 'Fibonacci / Swing Target (1.8R–3.0R)'],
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
            return 'Fib / Swing (1.8R–3.0R)';
        }
        return BacktestMetricsHelper::getTpLabel($tpModel);
    }

    /** @return array{tp1: string, tp2: string} */
    public static function getTpRLabels(string $tpModel): array
    {
        if ($tpModel === self::TP_MODEL_MEASURED) {
            return ['tp1' => '1.8R / High', 'tp2' => '3.0R / Fib'];
        }
        return BacktestMetricsHelper::getTpRLabels($tpModel);
    }

    /**
     * @return array<string, string>
     */
    public static function getEntryModes(): array
    {
        return [
            self::MODE_STRONG_BUY => 'Strong Buy / A+ / Cross',
            self::MODE_ALL_BUY    => 'Semua Sinyal Confluence',
            self::MODE_A_PLUS     => 'A+ Golden Pocket / Shakeout',
        ];
    }

    public static function getEntryModeLabel(string $mode): string
    {
        $modes = self::getEntryModes();
        return $modes[$mode] ?? $mode;
    }

    public static function getTimeframeLabel(int $timeframe): string
    {
        $tf = MultiIndicatorStrategyService::normalizeTimeframe($timeframe);
        return match ($tf) {
            self::TIMEFRAME_1H => '1 Jam (1H)',
            self::TIMEFRAME_2H => '2 Jam (2H)',
            self::TIMEFRAME_4H => '4 Jam (4H)',
            default            => 'Daily (1D)',
        };
    }

    /**
     * Precompute sinyal confluence dasar per bar menggunakan 1x indikator seri agar
     * evaluasi grid parameter Auto-Learning berjalan cepat dan tetap bebas lookahead.
     *
     * @param Stock $stock
     * @param array<int, array<string, mixed>> $candles
     * @param array<int, array<string, mixed>> $dailyCandles
     * @param array<string, mixed> $options
     * @return array<int, array<string, mixed>>
     */
    public function buildSignalCache(Stock $stock, array $candles, array $dailyCandles = [], array $options = []): array
    {
        $timeframe = MultiIndicatorStrategyService::normalizeTimeframe((int) ($options['timeframe'] ?? self::TIMEFRAME_1D));
        $totalBars = count($candles);
        $startBar = 45;
        if ($totalBars <= $startBar) {
            return [];
        }

        $preSeries = $this->strategyService->precomputeSeries($candles, $dailyCandles);
        $cache = [];

        for ($i = $startBar; $i < $totalBars; $i++) {
            $a = $this->strategyService->analyzeFromCandles($stock, $candles, $dailyCandles, [
                'timeframe'          => $timeframe,
                'idx'                => $i,
                'precomputed'        => $preSeries,
                'includeChartSeries' => false,
            ]);
            if ($a === null) {
                continue;
            }
            $cache[$i] = [
                'date'               => $a['date'],
                'entry_price'        => $a['entry_price'],
                'stop_loss'          => $a['stop_loss'],
                'target_1'           => $a['target_1'],
                'target_2'           => $a['target_2'],
                'atr'                => $a['atr'],
                'confluence_score'   => $a['confluence_score'],
                'action'             => $a['action'],
                'signal_title'       => $a['signal_title'],
                'rsi'                => $a['rsi'],
                'rvol'               => $a['rvol'],
                'macd_cross'         => $a['macd_cross'],
                'higher_tf_trend'    => $a['higher_tf_trend'],
                'is_a_plus_setup'    => $a['is_a_plus_setup'],
                'is_shakeout_low'    => $a['is_shakeout_low'],
                'has_pinbar_signal'  => $a['has_pinbar_signal'],
                'in_golden_pocket'   => $a['in_golden_pocket'],
                'trend_filter_pass'  => $a['trend_filter_pass'],
                'volume_filter_pass' => $a['volume_filter_pass'],
                'swing_high'         => $a['swing_high'],
            ];
        }

        return $cache;
    }

    /**
     * Jalankan backtesting Strategy Confluence untuk 1 saham.
     *
     * @return array<string, mixed>
     */
    public function runStockBacktest(Stock $stock, array $options = []): array
    {
        $timeframe = MultiIndicatorStrategyService::normalizeTimeframe((int) ($options['timeframe'] ?? self::TIMEFRAME_1D));
        $lookbackCandles = max(60, (int) ($options['lookbackCandles'] ?? 300));
        $minScore = max(40, min(95, (int) ($options['minScore'] ?? 60)));

        $entryMode = (string) ($options['entryMode'] ?? self::MODE_STRONG_BUY);
        if (!array_key_exists($entryMode, self::getEntryModes())) {
            $entryMode = self::MODE_STRONG_BUY;
        }
        $tpModel = (string) ($options['tpModel'] ?? self::TP_MODEL_MEASURED);
        if (!in_array($tpModel, self::getTpModelNames(), true)) {
            $tpModel = self::TP_MODEL_MEASURED;
        }

        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $totalCostPct = $feePct + $slippagePct;
        $splitRatio = (float) ($options['splitRatio'] ?? 0.70);
        $trendFilter = (bool) ($options['trendFilter'] ?? true);
        $volumeFilter = (bool) ($options['volumeFilter'] ?? true);
        $trailingSl = (bool) ($options['trailingSl'] ?? true);
        $minRr = (float) ($options['minRr'] ?? 1.20);
        $maxHoldBars = max(0, (int) ($options['maxHoldBars'] ?? 0));

        // 1. Ambil Candle Berurutan Kronologis (ASC) — dukung preloaded candles saat Auto-Learning
        if (!empty($options['candles']) && is_array($options['candles'])) {
            $candles = $options['candles'];
            $dailyCandles = is_array($options['dailyCandles'] ?? null) ? $options['dailyCandles'] : [];
        } else {
            $candles = $this->strategyService->getAnalysisCandles((int) $stock->id, $timeframe, $lookbackCandles);
            $dailyCandles = $this->strategyService->getAnalysisCandles((int) $stock->id, self::TIMEFRAME_1D, max($lookbackCandles, 500));
        }

        $totalBars = count($candles);
        if ($totalBars < 55) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} tidak mencukupi untuk backtest Confluence (tersedia {$totalBars} candle, butuh minimal 55 candle).",
                'stock' => $stock,
            ];
        }

        $precomputed = is_array($options['precomputedSignals'] ?? null) ? $options['precomputedSignals'] : null;
        if ($precomputed === null) {
            $precomputed = $this->buildSignalCache($stock, $candles, $dailyCandles, ['timeframe' => $timeframe]);
        }

        // 2. Scan sinyal historis bar demi bar (Strictly anti-lookahead)
        $allSignals = [];
        $splitIndex = (int) floor($totalBars * $splitRatio);
        $startBar = 45;
        $currentTradeActiveUntil = -1;

        for ($i = $startBar; $i < $totalBars; $i++) {
            if ($i < $currentTradeActiveUntil) {
                continue;
            }

            $baseSig = $precomputed[$i] ?? null;
            if ($baseSig === null) {
                continue;
            }

            $signal = $this->evaluateSignalForConfig(
                $baseSig,
                $minScore,
                $entryMode,
                $tpModel,
                $trendFilter,
                $volumeFilter,
                $minRr
            );
            if ($signal === null) {
                continue;
            }

            $slMode = $trailingSl ? 'bep' : 'trailing_pattern';
            $evaluated = BacktestMetricsHelper::evaluateForwardOutcome($candles, $i, $signal, $totalCostPct, [
                'maxHoldBars'   => $maxHoldBars,
                'slMode'        => $slMode,
                'trailingSl'    => $trailingSl,
                'necklinePrice' => (float) ($baseSig['swing_high'] ?? $signal['entry_price']),
            ]);
            $evaluated['split_type'] = ($i < $splitIndex) ? 'train' : 'test';
            $allSignals[] = $evaluated;

            $holdingBars = max(4, (int) ($evaluated['holding_bars'] ?? 4));
            $currentTradeActiveUntil = $i + $holdingBars;
            $i += max(2, min(6, $holdingBars - 1));
        }

        // 3. Agregasi Metrik Performa
        $trainSignals = array_values(array_filter($allSignals, fn($s) => $s['split_type'] === 'train'));
        $testSignals = array_values(array_filter($allSignals, fn($s) => $s['split_type'] === 'test'));

        $trainStats = BacktestMetricsHelper::compileStats($trainSignals);
        $testStats = BacktestMetricsHelper::compileStats($testSignals);
        $combinedStats = BacktestMetricsHelper::compileStats($allSignals);

        return [
            'success' => true,
            'stock' => $stock,
            'params' => [
                'timeframe' => $timeframe,
                'timeframeLabel' => self::getTimeframeLabel($timeframe),
                'lookbackCandles' => $lookbackCandles,
                'minScore' => $minScore,
                'entryMode' => $entryMode,
                'tpModel' => $tpModel,
                'totalBarsLoaded' => $totalBars,
                'lastBarDate' => (string) ($candles[$totalBars - 1]['date'] ?? ''),
                'splitRatio' => $splitRatio,
                'feePct' => $feePct,
                'slippagePct' => $slippagePct,
                'totalCostPct' => $totalCostPct,
                'trendFilter' => $trendFilter,
                'volumeFilter' => $volumeFilter,
                'trailingSl' => $trailingSl,
                'minRr' => $minRr,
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
     * Filter sinyal dasar sesuai (minScore, entryMode, filter guard) & hitung TP sesuai model.
     *
     * @param array<string, mixed> $sig
     * @return array<string, mixed>|null
     */
    private function evaluateSignalForConfig(
        array $sig,
        int $minScore,
        string $entryMode,
        string $tpModel,
        bool $trendFilter,
        bool $volumeFilter,
        float $minRr
    ): ?array {
        $score = (int) ($sig['confluence_score'] ?? 0);
        if ($score < $minScore) {
            return null;
        }
        if (($sig['action'] ?? '') === MultiIndicatorStrategyService::ACTION_SELL) {
            return null;
        }

        $isAPlus = !empty($sig['is_a_plus_setup']);
        $isShakeout = !empty($sig['is_shakeout_low']);
        $isPinBar = !empty($sig['has_pinbar_signal']);
        $inGolden = !empty($sig['in_golden_pocket']);
        $isMacdCross = (($sig['macd_cross'] ?? '') === 'BULLISH_CROSS');

        $modeOk = match ($entryMode) {
            self::MODE_STRONG_BUY => ($score >= 70 || $isAPlus || $isMacdCross),
            self::MODE_A_PLUS     => ($isAPlus || $isShakeout || ($inGolden && $isPinBar)),
            default               => true,
        };
        if (!$modeOk) {
            return null;
        }

        if ($trendFilter && empty($sig['trend_filter_pass'])) {
            return null;
        }
        if ($volumeFilter && empty($sig['volume_filter_pass'])) {
            return null;
        }

        $entry = (float) ($sig['entry_price'] ?? 0.0);
        $sl = (float) ($sig['stop_loss'] ?? 0.0);
        $atr = (float) ($sig['atr'] ?? ($entry * 0.02));
        if ($entry <= 0.0 || $sl <= 0.0 || $sl >= $entry) {
            return null;
        }

        if ($tpModel === self::TP_MODEL_MEASURED) {
            $tp1 = (float) ($sig['target_1'] ?? ($entry * 1.05));
            $tp2 = (float) ($sig['target_2'] ?? ($entry * 1.10));
        } else {
            $tpLevels = BacktestMetricsHelper::calculateTpLevels($entry, $sl, $atr, $tpModel);
            $tp1 = (float) $tpLevels['tp1'];
            $tp2 = (float) $tpLevels['tp2'];
        }

        $risk = max(0.01, $entry - $sl);
        $fullRr = round(($tp2 - $entry) / $risk, 2);
        if ($fullRr < $minRr) {
            return null;
        }

        $signalName = $isAPlus
            ? 'A+ Golden Pocket'
            : ($isShakeout ? 'Shakeout Low Rebound' : ($isMacdCross ? 'MACD Cross Confluence' : (string) ($sig['signal_title'] ?? 'Confluence Buy')));
        $badgeClass = $score >= 75 ? 'success' : ($isShakeout || $isAPlus ? 'info text-dark' : 'primary');

        return [
            'date'             => $sig['date'],
            'entry_price'      => $entry,
            'stop_loss'        => $sl,
            'target_tp1'       => $tp1,
            'target_tp2'       => $tp2,
            'confluence_score' => $score,
            'rsi'              => (float) ($sig['rsi'] ?? 50.0),
            'rvol'             => (float) ($sig['rvol'] ?? 1.0),
            'higher_tf_trend'  => (string) ($sig['higher_tf_trend'] ?? 'SIDEWAYS'),
            'risk_reward'      => $fullRr,
            'risk_pct'         => round((($entry - $sl) / $entry) * 100, 2),
            'tp1_gain_pct'     => round((($tp1 - $entry) / $entry) * 100, 2),
            'tp2_gain_pct'     => round((($tp2 - $entry) / $entry) * 100, 2),
            'signal_name'      => $signalName,
            'badge_class'      => $badgeClass,
        ];
    }
}
