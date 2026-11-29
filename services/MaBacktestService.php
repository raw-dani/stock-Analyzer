<?php

declare(strict_types=1);

namespace app\services;

use app\models\Stock;

/**
 * MaBacktestService
 *
 * Menguji performa historis strategi Moving Average (Golden Cross, MA Bounce + Candlestick,
 * Shakeout Low / Bear Trap, Pullback Buy, dan MA Breakout + Volume) untuk satu kode saham
 * secara empiris dan anti-lookahead bias.
 */
final class MaBacktestService
{
    public const TIMEFRAME_1H = MovingAverageService::TIMEFRAME_1H;
    public const TIMEFRAME_2H = MovingAverageService::TIMEFRAME_2H;
    public const TIMEFRAME_4H = MovingAverageService::TIMEFRAME_4H;
    public const TIMEFRAME_1D = MovingAverageService::TIMEFRAME_1D;

    /**
     * Jalankan backtesting strategi Moving Average untuk 1 saham.
     *
     * @param Stock $stock
     * @param array $options {
     *     timeframe?: int,
     *     maType?: string,          // 'sma' | 'ema'
     *     maPair?: string,          // e.g. '20_50', '8_21'
     *     fastPeriod?: int,
     *     slowPeriod?: int,
     *     lookbackCandles?: int,    // Jendela evaluasi (150, 300, 500)
     *     feePct?: float,
     *     slippagePct?: float,
     *     splitRatio?: float,
     *     trendFilter?: bool,
     *     confirmFilter?: bool,
     *     tpModel?: string,         // 'adaptive' | 'standard'
     *     candles?: array,
     *     approximated?: bool,
     * }
     * @return array<string, mixed>
     */
    public function runStockBacktest(Stock $stock, array $options = []): array
    {
        $maService = new MovingAverageService();
        $timeframe = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $maType = strtolower((string) ($options['maType'] ?? 'sma'));
        if (!in_array($maType, ['sma', 'ema'], true)) {
            $maType = 'sma';
        }

        if (!empty($options['fastPeriod']) && !empty($options['slowPeriod'])) {
            $fastPeriod = max(2, (int) $options['fastPeriod']);
            $slowPeriod = max($fastPeriod + 1, (int) $options['slowPeriod']);
        } else {
            [$fastPeriod, $slowPeriod] = $maService->parsePeriods((string) ($options['maPair'] ?? MovingAverageService::PAIR_20_50));
        }

        $lookbackCandles = max(60, (int) ($options['lookbackCandles'] ?? 300));
        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $totalCostPct = $feePct + $slippagePct;
        $splitRatio = (float) ($options['splitRatio'] ?? 0.70);
        $trendFilter = (bool) ($options['trendFilter'] ?? true);
        $confirmFilter = (bool) ($options['confirmFilter'] ?? true);
        $tpModel = (string) ($options['tpModel'] ?? ($timeframe === self::TIMEFRAME_1D ? 'standard' : 'adaptive'));
        if (!in_array($tpModel, ['adaptive', 'standard'], true)) {
            $tpModel = 'standard';
        }
        $maxHoldBars = max(0, (int) ($options['maxHoldBars'] ?? 0));

        $warmUpNeeded = max($slowPeriod + 25, 220);
        if (!empty($options['candles']) && is_array($options['candles'])) {
            $candles = array_slice($options['candles'], -($lookbackCandles + $warmUpNeeded));
            $approx = (bool) ($options['approximated'] ?? false);
        } else {
            [$candles, $approx] = $maService->getCandles(
                (int) $stock->id,
                $timeframe,
                $lookbackCandles + $warmUpNeeded,
                $slowPeriod + 15
            );
        }

        $totalBars = count($candles);
        $evalStart = max($slowPeriod + 5, 25, $totalBars - $lookbackCandles);
        $evalBars = $totalBars - $evalStart;

        if ($evalBars < 20) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} tidak mencukupi untuk backtest " . strtoupper($maType) . " {$fastPeriod}/{$slowPeriod} (tersedia {$totalBars} bar, butuh minimal " . ($slowPeriod + 25) . ').',
                'stock'   => $stock,
            ];
        }

        $closes = array_map(fn ($c) => (float) $c['close'], $candles);
        $fastSeries = ($maType === 'ema') ? $maService->ema($closes, $fastPeriod) : $maService->sma($closes, $fastPeriod);
        $slowSeries = ($maType === 'ema') ? $maService->ema($closes, $slowPeriod) : $maService->sma($closes, $slowPeriod);
        $trendSeries = ($maType === 'ema') ? $maService->ema($closes, 200) : $maService->sma($closes, 200);
        $rsiSeries = RsiService::calculate($closes, 14);
        $trSeries = $this->buildTrueRangeSeries($candles);

        $allSignals = [];
        $splitIndex = $evalStart + (int) floor($evalBars * $splitRatio);

        for ($i = $evalStart; $i < $totalBars; $i++) {
            $signal = $this->evaluateBarSignal(
                $candles,
                $fastSeries,
                $slowSeries,
                $trendSeries,
                $rsiSeries,
                $trSeries,
                $i,
                $fastPeriod,
                $slowPeriod,
                $trendFilter,
                $confirmFilter,
                $tpModel
            );

            if ($signal === null) {
                continue;
            }

            $evaluated = BacktestMetricsHelper::evaluateForwardOutcome($candles, $i, $signal, $totalCostPct, [
                'maxHoldBars' => $maxHoldBars,
            ]);
            $evaluated['split_type'] = ($i < $splitIndex) ? 'train' : 'test';
            $allSignals[] = $evaluated;

            $i += 2;
        }

        $trainSignals = array_values(array_filter($allSignals, fn ($s) => $s['split_type'] === 'train'));
        $testSignals  = array_values(array_filter($allSignals, fn ($s) => $s['split_type'] === 'test'));

        $trainStats    = BacktestMetricsHelper::compileStats($trainSignals);
        $testStats     = BacktestMetricsHelper::compileStats($testSignals);
        $combinedStats = BacktestMetricsHelper::compileStats($allSignals);

        return [
            'success' => true,
            'stock'   => $stock,
            'params'  => [
                'timeframe'       => $timeframe,
                'timeframeLabel'  => MovingAverageService::getTimeframeLabel($timeframe),
                'maType'          => $maType,
                'fastPeriod'      => $fastPeriod,
                'slowPeriod'      => $slowPeriod,
                'maPair'          => "{$fastPeriod}_{$slowPeriod}",
                'setupLabel'      => strtoupper($maType) . " {$fastPeriod}/{$slowPeriod}",
                'lookbackCandles' => $lookbackCandles,
                'totalBarsLoaded' => $totalBars,
                'evalBarsCount'   => $evalBars,
                'approximated'    => $approx,
                'lastBarDate'     => (string) ($candles[$totalBars - 1]['date'] ?? ''),
                'splitRatio'      => $splitRatio,
                'feePct'          => $feePct,
                'slippagePct'     => $slippagePct,
                'totalCostPct'    => $totalCostPct,
                'trendFilter'     => $trendFilter,
                'confirmFilter'   => $confirmFilter,
                'tpModel'         => $tpModel,
                'maxHoldBars'     => $maxHoldBars,
                'trainRange'      => [
                    'start' => $candles[$evalStart]['date'] ?? '',
                    'end'   => $candles[min($splitIndex - 1, $totalBars - 1)]['date'] ?? '',
                    'bars'  => max(0, $splitIndex - $evalStart),
                ],
                'testRange'       => [
                    'start' => $candles[min($splitIndex, $totalBars - 1)]['date'] ?? '',
                    'end'   => $candles[$totalBars - 1]['date'] ?? '',
                    'bars'  => max(0, $totalBars - $splitIndex),
                ],
            ],
            'train'        => $trainStats,
            'test'         => $testStats,
            'combined'     => $combinedStats,
            'recentTrades' => array_slice(array_reverse($allSignals), 0, 20),
        ];
    }

    /**
     * Evaluasi sinyal BELI Moving Average pada bar $idx tanpa lookahead bias.
     */
    private function evaluateBarSignal(
        array $candles,
        array $fastSeries,
        array $slowSeries,
        array $trendSeries,
        array $rsiSeries,
        array $trSeries,
        int $idx,
        int $fastPeriod,
        int $slowPeriod,
        bool $trendFilter,
        bool $confirmFilter,
        string $tpModel
    ): ?array {
        $currFast = $fastSeries[$idx] ?? null;
        $prevFast = $fastSeries[$idx - 1] ?? null;
        $currSlow = $slowSeries[$idx] ?? null;
        $prevSlow = $slowSeries[$idx - 1] ?? null;
        if ($currFast === null || $prevFast === null || $currSlow === null || $prevSlow === null) {
            return null;
        }

        $currTrend = $trendSeries[$idx] ?? null;
        $currRsi   = (float) ($rsiSeries[$idx] ?? 50.0);

        $curCandle  = $candles[$idx];
        $prevCandle = $candles[$idx - 1];

        $open  = (float) $curCandle['open'];
        $high  = (float) $curCandle['high'];
        $low   = (float) $curCandle['low'];
        $close = (float) $curCandle['close'];
        $prevOpen  = (float) $prevCandle['open'];
        $prevClose = (float) $prevCandle['close'];

        if ($close <= 0.0) {
            return null;
        }

        $barRange = max(0.0001, $high - $low);
        $closePosInBar = ($close - $low) / $barRange;
        $body = abs($close - $open);
        $lowerWick = min($open, $close) - $low;
        $upperWick = $high - max($open, $close);

        $avgVol20 = $this->avgVolumeWindow($candles, $idx, 20);
        $rvol = ((float) ($curCandle['volume'] ?? 0)) / $avgVol20;

        // Candlestick Reversal Check
        $candlePattern = null;
        if ($lowerWick >= ($body * 1.8) && $upperWick <= ($body * 0.7) && $body >= ($barRange * 0.15)) {
            $candlePattern = 'Hammer / Pinbar';
        } elseif ($close > $open && $prevClose < $prevOpen && $open <= $prevClose && $close >= $prevOpen) {
            $candlePattern = 'Bullish Engulfing';
        }

        $nearFast   = (abs($close - $currFast) / max(0.0001, $currFast) <= 0.025);
        $testedFast = ($low <= $currFast * 1.015 && $close >= $currFast * 0.99);

        $signalType = null;
        $signalName = null;
        $badgeClass = 'success';

        // 1. Golden Cross
        if ($prevFast <= $prevSlow && $currFast > $currSlow) {
            $signalType = 'GOLDEN_CROSS';
            $signalName = "Golden Cross (MA{$fastPeriod}/MA{$slowPeriod})";
            $badgeClass = 'success';
        }
        // 2. MA Bounce + Bullish Candlestick Reversal
        elseif ($candlePattern !== null && ($nearFast || $testedFast) && $currFast >= $currSlow * 0.985) {
            $signalType = 'MA_CANDLE_BOUNCE';
            $signalName = 'MA Bounce + ' . $candlePattern;
            $badgeClass = 'success';
        }
        // 3. Shakeout Low (MA Bear Trap)
        else {
            $maRef = ($currFast > $currSlow) ? $currFast : $currSlow;
            if ($low < $maRef && $close >= $maRef) {
                $undercutPct = (($maRef - $low) / max(0.0001, $maRef)) * 100.0;
                if ($undercutPct >= 0.2 && $undercutPct <= 4.5 && $currRsi >= 35.0 && $currRsi <= 68.0) {
                    $signalType = 'SHAKEOUT_LOW';
                    $signalName = sprintf('Shakeout Low (-%.1f%% Sweep)', $undercutPct);
                    $badgeClass = 'warning text-dark';
                }
            }
        }

        // 4. Pullback Buy (Support Retest saat uptrend)
        if ($signalType === null && $currFast > $currSlow && ($nearFast || $testedFast) && $currRsi >= 38.0 && $currRsi <= 62.0 && $close >= $open) {
            $signalType = 'PULLBACK_BUY';
            $signalName = "Pullback Buy (MA{$fastPeriod} Support)";
            $badgeClass = 'primary';
        }

        // 5. MA Breakout + Volume Surge
        if ($signalType === null && $prevClose < $prevFast && $close > $currFast && $rvol >= 1.2) {
            $signalType = 'MA_BREAKOUT';
            $signalName = sprintf('MA Breakout + Vol (%.1fx)', $rvol);
            $badgeClass = 'info text-dark';
        }

        if ($signalType === null) {
            return null;
        }

        // Filter 1: Trend Guard (hindari counter-trend downtrend tajam)
        if ($trendFilter) {
            if ($currTrend !== null && $close < $currTrend * 0.96) {
                $strongException = ($signalType === 'GOLDEN_CROSS' && $rvol >= 1.4)
                    || ($signalType === 'SHAKEOUT_LOW' && $rvol >= 1.5);
                if (!$strongException) {
                    return null;
                }
            }
            $slowLookbackIdx = max(0, $idx - 3);
            $prevSlowRef = (float) ($slowSeries[$slowLookbackIdx] ?? $prevSlow);
            if ($signalType === 'MA_BREAKOUT' && ($currSlow < $prevSlowRef * 0.992 || $currFast < $currSlow * 0.97)) {
                return null;
            }
            if ($signalType === 'GOLDEN_CROSS' && $currSlow < $prevSlow * 0.9985 && $rvol < 1.3) {
                return null;
            }
        }

        // Filter 2: Volume & Candle Momentum Guard
        if ($confirmFilter) {
            $isStrongClose = ($closePosInBar >= 0.40) && ($close >= $open || $close > $prevClose);
            if (!$isStrongClose || $currRsi > 70.0 || $rvol < 0.85) {
                return null;
            }
        }

        // Hitung ATR(14) pada bar $idx
        $atr = $this->atrAt($trSeries, $idx, 14, $close);

        // Stop Loss dinamis berbasis support MA & 1.5x ATR (dibatasi 1.8% - 6.5%)
        $slRef = min($low, $currFast);
        $atrBuffer = $atr > 0.0 ? ($atr * 1.5) : ($close * 0.025);
        $minSl = $close * 0.935;
        $maxSl = $close * 0.982;
        $stopLoss = round(max($minSl, min($maxSl, $slRef - $atrBuffer)), 2);
        if ($stopLoss >= $close) {
            $stopLoss = round($close * 0.97, 2);
        }

        $risk = max(0.01, $close - $stopLoss);
        if ($tpModel === 'adaptive') {
            $tp1 = round($close + ($risk * 1.4), 2);
            $tp2 = round($close + ($risk * 2.5), 2);
        } else {
            $tp1 = round($close + ($risk * 1.8), 2);
            $tp2 = round($close + ($risk * 3.0), 2);
        }

        return [
            'index'         => $idx,
            'date'          => $curCandle['date'],
            'entry_price'   => $close,
            'stop_loss'     => $stopLoss,
            'target_tp1'    => $tp1,
            'target_tp2'    => $tp2,
            'risk_pct'      => round((($close - $stopLoss) / $close) * 100, 2),
            'tp1_gain_pct'  => round((($tp1 - $close) / $close) * 100, 2),
            'tp2_gain_pct'  => round((($tp2 - $close) / $close) * 100, 2),
            'rsi_at_signal' => round($currRsi, 1),
            'rvol'          => round($rvol, 2),
            'signal_type'   => $signalType,
            'signal_name'   => $signalName,
            'badge_class'   => $badgeClass,
        ];
    }

    private function avgVolumeWindow(array $candles, int $idx, int $window): float
    {
        $start = max(0, $idx - $window);
        $sum = 0.0;
        $cnt = 0;
        for ($k = $start; $k < $idx; $k++) {
            $sum += (float) ($candles[$k]['volume'] ?? 0);
            $cnt++;
        }
        return $cnt > 0 ? max(1.0, $sum / $cnt) : max(1.0, (float) ($candles[$idx]['volume'] ?? 1));
    }

    /** @return float[] */
    private function buildTrueRangeSeries(array $candles): array
    {
        $n = count($candles);
        $tr = array_fill(0, $n, 0.0);
        for ($i = 1; $i < $n; $i++) {
            $h = (float) $candles[$i]['high'];
            $l = (float) $candles[$i]['low'];
            $pc = (float) $candles[$i - 1]['close'];
            $tr[$i] = max($h - $l, abs($h - $pc), abs($l - $pc));
        }
        return $tr;
    }

    private function atrAt(array $trSeries, int $idx, int $period, float $fallbackClose): float
    {
        $start = max(1, $idx - $period + 1);
        $sum = 0.0;
        $cnt = 0;
        for ($k = $start; $k <= $idx; $k++) {
            $sum += $trSeries[$k] ?? 0.0;
            $cnt++;
        }
        return $cnt > 0 ? ($sum / $cnt) : ($fallbackClose * 0.02);
    }
}
