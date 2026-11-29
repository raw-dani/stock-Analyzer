<?php

declare(strict_types=1);

namespace app\services;

use app\models\FibLearningProfile;
use app\models\Stock;

/**
 * FibBacktestService
 *
 * Walk-Forward Backtesting untuk strategi Fibonacci Retracement & Extension per saham & timeframe:
 * - Zero lookahead bias: pada tiap bar evaluasi $i, Swing High/Low hanya dihitung dari histori <= $i
 * - Mendukung filter zona entry (`golden`, `balanced`, `deep`, `all_bull`), Trend MA50 Guard, & Bullish Bar Confirm
 * - Menggunakan `BacktestMetricsHelper::calculateTpLevels()` + `evaluateForwardOutcome()` (Trailing BEP pasca TP1)
 *   serta mengeluarkan distribusi kuantil MFE (`mfe_p35`, `mfe_p60`, `mfe_p80`) untuk kalibrasi live TP1/TP2/TP3.
 */
final class FibBacktestService
{
    public const TIMEFRAME_1H = 1;
    public const TIMEFRAME_2H = 2;
    public const TIMEFRAME_4H = 4;
    public const TIMEFRAME_1D = 24;

    private FibonacciService $fibService;

    public function __construct(?FibonacciService $fibService = null)
    {
        $this->fibService = $fibService ?? new FibonacciService();
    }

    /**
     * Jalankan Walk-Forward Backtesting strategi Fibonacci untuk 1 saham.
     *
     * @param Stock $stock
     * @param array<string, mixed> $options {
     *     timeframe?: int,
     *     swingLookback?: int,
     *     entryZone?: string,
     *     lookbackCandles?: int,
     *     feePct?: float,
     *     slippagePct?: float,
     *     splitRatio?: float,
     *     trendFilter?: bool,
     *     confirmFilter?: bool,
     *     tpModel?: string,
     *     maxHoldBars?: int,
     *     candles?: array,
     *     approximated?: bool,
     * }
     * @return array<string, mixed>
     */
    public function runStockBacktest(Stock $stock, array $options = []): array
    {
        $timeframe       = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $swingLookback   = max(20, min(180, (int) ($options['swingLookback'] ?? FibonacciService::DEFAULT_LOOKBACK)));
        $entryZone       = (string) ($options['entryZone'] ?? FibLearningProfile::ZONE_GOLDEN);
        if (!array_key_exists($entryZone, FibLearningProfile::getEntryZoneLabels())) {
            $entryZone = FibLearningProfile::ZONE_GOLDEN;
        }
        $lookbackCandles = max(60, (int) ($options['lookbackCandles'] ?? 300));
        $feePct          = (float) ($options['feePct'] ?? 0.30);
        $slippagePct     = (float) ($options['slippagePct'] ?? 0.10);
        $totalCostPct    = $feePct + $slippagePct;
        $splitRatio      = (float) ($options['splitRatio'] ?? 0.70);
        $trendFilter     = (bool) ($options['trendFilter'] ?? true);
        $confirmFilter   = (bool) ($options['confirmFilter'] ?? true);
        $tpModel         = (string) ($options['tpModel'] ?? 'balanced');
        if (!in_array($tpModel, BacktestMetricsHelper::getTpModelNames(), true)) {
            $tpModel = 'balanced';
        }
        $maxHoldBars = max(0, (int) ($options['maxHoldBars'] ?? 0));

        $warmUp = max($swingLookback + 30, 65);
        if (!empty($options['candles']) && is_array($options['candles'])) {
            $candles = array_slice($options['candles'], -($lookbackCandles + $warmUp));
            $approx  = (bool) ($options['approximated'] ?? false);
        } else {
            [$candles, $approx] = $this->fibService->getAnalysisCandles(
                (int) $stock->id,
                $timeframe,
                $lookbackCandles + $warmUp,
                $swingLookback + 15
            );
        }

        $totalBars = count($candles);
        if ($totalBars < max(35, $swingLookback + 10)) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} tidak mencukupi untuk backtest Fibonacci (tersedia {$totalBars} bar).",
                'stock'   => $stock,
            ];
        }

        $evalStart = max($swingLookback, $totalBars - $lookbackCandles);
        $evalBars  = max(1, $totalBars - $evalStart);
        $splitIdx  = $evalStart + (int) floor($evalBars * $splitRatio);

        // Precompute seri MA50, RVOL 20, dan ATR 14 dalam O(N) sebelum loop walk-forward
        $closes     = array_map(fn ($c) => (float) $c['close'], $candles);
        $volumes    = array_map(fn ($c) => (int) $c['volume'], $candles);
        $ma50Series = FibonacciService::calculateSma($closes, 50);

        $atrSeries = array_fill(0, $totalBars, 0.0);
        $trSum = 0.0;
        $trQueue = [];
        for ($k = 1; $k < $totalBars; $k++) {
            $tr = max(
                (float) $candles[$k]['high'] - (float) $candles[$k]['low'],
                abs((float) $candles[$k]['high'] - (float) $candles[$k - 1]['close']),
                abs((float) $candles[$k]['low'] - (float) $candles[$k - 1]['close'])
            );
            $trQueue[] = $tr;
            $trSum += $tr;
            if (count($trQueue) > 14) {
                $trSum -= array_shift($trQueue);
            }
            $atrSeries[$k] = $trSum / count($trQueue);
        }

        $avgVolSeries = array_fill(0, $totalBars, 1.0);
        $volSum = 0.0;
        $volQueue = [];
        for ($k = 0; $k < $totalBars; $k++) {
            $v = (float) $volumes[$k];
            $volQueue[] = $v;
            $volSum += $v;
            if (count($volQueue) > 20) {
                $volSum -= array_shift($volQueue);
            }
            $avgVolSeries[$k] = max(1.0, $volSum / count($volQueue));
        }

        $trainSignals  = [];
        $testSignals   = [];
        $allSignals    = [];
        $lastSignalIdx = -999;

        for ($i = $evalStart; $i < $totalBars - 2; $i++) {
            if (($i - $lastSignalIdx) < 4) {
                continue;
            }

            $window = array_slice($candles, max(0, $i - $swingLookback + 1), $swingLookback);
            $swing  = FibonacciService::findSwingPoints($window, $swingLookback);
            if ($swing === null) {
                continue;
            }

            $fib   = FibonacciService::computeFibLevels($swing['high'], $swing['low']);
            $range = max(0.01, $swing['high'] - $swing['low']);

            $currBar    = $candles[$i];
            $prevBar    = $candles[$i - 1];
            $close      = (float) $currBar['close'];
            $low        = (float) $currBar['low'];
            $high       = (float) $currBar['high'];
            $retraceRat = ($swing['high'] - $close) / $range;
            $rvol       = (int) $currBar['volume'] / $avgVolSeries[$i];

            $setup = $this->fibService->evaluateFibonacciSetup(
                $close,
                $low,
                $high,
                $fib,
                $retraceRat,
                (bool) $swing['is_uptrend'],
                $rvol,
                $prevBar
            );

            if ($setup['action'] !== 'BUY') {
                continue;
            }

            // Saring berdasarkan entryZone yang diuji
            $sig = (string) $setup['signal'];
            $zoneOk = match ($entryZone) {
                FibLearningProfile::ZONE_GOLDEN   => in_array($sig, [FibonacciService::SIGNAL_GOLDEN_POCKET, FibonacciService::SIGNAL_SHAKEOUT_LOW], true),
                FibLearningProfile::ZONE_BALANCED => in_array($sig, [FibonacciService::SIGNAL_GOLDEN_POCKET, FibonacciService::SIGNAL_SHAKEOUT_LOW, FibonacciService::SIGNAL_PULLBACK_382], true),
                FibLearningProfile::ZONE_DEEP     => in_array($sig, [FibonacciService::SIGNAL_DEEP_DISCOUNT, FibonacciService::SIGNAL_GOLDEN_POCKET, FibonacciService::SIGNAL_SHAKEOUT_LOW], true),
                default                           => true,
            };
            if (!$zoneOk) {
                continue;
            }

            if ($trendFilter) {
                $ma50 = $ma50Series[$i] ?? null;
                if ($ma50 !== null && $close < ($ma50 * 0.985)) {
                    continue;
                }
            }

            if ($confirmFilter) {
                $pat = FibonacciService::detectCandlePattern($currBar, $prevBar);
                if ($pat['signal'] !== 'BULLISH' && $close < (float) $prevBar['close'] && $rvol < 1.1) {
                    continue;
                }
            }

            // Hitung SL & Target TP terkalibrasi
            $slRef    = ($sig === FibonacciService::SIGNAL_DEEP_DISCOUNT) ? $fib['fib_1000'] : $fib['fib_786'];
            $stopLoss = round((float) $slRef * 0.985, 2);
            if ($stopLoss >= $close * 0.99 || $stopLoss <= 0.0) {
                $stopLoss = round($close * 0.97, 2);
            } elseif ((($close - $stopLoss) / max(0.01, $close)) > 0.12) {
                // Batasi risiko maksimum per trade di backtest agar ATR/SL tetap realistis
                $stopLoss = round($close - max($atrSeries[$i] * 1.6, $close * 0.045), 2);
            }

            $tpLevels = BacktestMetricsHelper::calculateTpLevels($close, $stopLoss, $atrSeries[$i], $tpModel);
            $splitType = ($i < $splitIdx) ? 'train' : 'test';

            $signalRecord = [
                'date'         => (string) $currBar['date'],
                'split_type'   => $splitType,
                'signal_name'  => (string) $setup['strategy_name'],
                'badge_class'  => (string) ($setup['strategy_badge'] ?? 'primary'),
                'retrace_pct'  => round($retraceRat * 100, 1),
                'entry_price'  => $close,
                'stop_loss'    => $stopLoss,
                'target_tp1'   => $tpLevels['tp1'],
                'target_tp2'   => $tpLevels['tp2'],
                'target_tp3'   => $tpLevels['tp3'],
                'tp1_gain_pct' => $tpLevels['tp1_pct'],
                'tp2_gain_pct' => $tpLevels['tp2_pct'],
                'atr_at_sig'   => round($atrSeries[$i], 2),
                'rvol'         => round($rvol, 2),
            ];

            $evaluated = BacktestMetricsHelper::evaluateForwardOutcome(
                $candles,
                $i,
                $signalRecord,
                $totalCostPct,
                ['maxHoldBars' => $maxHoldBars]
            );

            $allSignals[] = $evaluated;
            if ($splitType === 'train') {
                $trainSignals[] = $evaluated;
            } else {
                $testSignals[] = $evaluated;
            }
            $lastSignalIdx = $i;
        }

        $trainStats    = BacktestMetricsHelper::compileStats($trainSignals);
        $testStats     = BacktestMetricsHelper::compileStats($testSignals);
        $combinedStats = BacktestMetricsHelper::compileStats($allSignals);

        $equityCurve = [['bar' => 0, 'date' => 'Start', 'equity' => 100.0]];
        $eq = 100.0;
        foreach ($allSignals as $s) {
            if (!empty($s['is_open'])) {
                continue;
            }
            $eq = round($eq * (1.0 + ((float) $s['trade_net_ret'] / 100.0)), 2);
            $equityCurve[] = [
                'bar'        => count($equityCurve),
                'date'       => (string) $s['date'],
                'equity'     => $eq,
                'split_type' => $s['split_type'],
            ];
        }

        $zoneShort = match ($entryZone) {
            FibLearningProfile::ZONE_BALANCED => '38.2-61.8%',
            FibLearningProfile::ZONE_DEEP     => '61.8-78.6%',
            FibLearningProfile::ZONE_ALL_BULL => 'All Bullish',
            default                           => 'Golden 50-61.8%',
        };

        return [
            'success'      => true,
            'stock'        => $stock,
            'params'       => [
                'timeframe'       => $timeframe,
                'timeframeLabel'  => FibonacciService::getTimeframeLabel($timeframe),
                'approximated'    => $approx,
                'swingLookback'   => $swingLookback,
                'entryZone'       => $entryZone,
                'setupLabel'      => sprintf('Fib(W=%d, %s)', $swingLookback, $zoneShort),
                'lookbackCandles' => $lookbackCandles,
                'evalBarsCount'   => $evalBars,
                'totalBarsLoaded' => $totalBars,
                'lastBarDate'     => (string) ($candles[$totalBars - 1]['date'] ?? ''),
                'feePct'          => $feePct,
                'slippagePct'     => $slippagePct,
                'totalCostPct'    => $totalCostPct,
                'splitRatio'      => $splitRatio,
                'trendFilter'     => $trendFilter,
                'confirmFilter'   => $confirmFilter,
                'tpModel'         => $tpModel,
                'trainRange'      => [
                    'start' => (string) ($candles[$evalStart]['date'] ?? ''),
                    'end'   => (string) ($candles[max($evalStart, $splitIdx - 1)]['date'] ?? ''),
                    'bars'  => max(0, $splitIdx - $evalStart),
                ],
                'testRange'       => [
                    'start' => (string) ($candles[min($totalBars - 1, $splitIdx)]['date'] ?? ''),
                    'end'   => (string) ($candles[$totalBars - 1]['date'] ?? ''),
                    'bars'  => max(0, $totalBars - $splitIdx),
                ],
            ],
            'train'        => $trainStats,
            'test'         => $testStats,
            'combined'     => $combinedStats,
            'equityCurve'  => $equityCurve,
            'recentTrades' => array_slice(array_reverse($allSignals), 0, 20),
        ];
    }
}
