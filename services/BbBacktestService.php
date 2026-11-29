<?php

declare(strict_types=1);

namespace app\services;

use app\models\Stock;

/**
 * BbBacktestService
 *
 * Mesin Walk-Forward Backtesting empiris anti-lookahead bias untuk strategi Bollinger Bands:
 * - Shakeout Low / Lower Band Liquidity Sweep
 * - Bollinger Squeeze Breakout (Ekspansi Volatilitas)
 * - Trend Pullback to Middle Band (SMA Period)
 * - Mean Reversion Lower Band Bounce
 *
 * Menggunakan BacktestMetricsHelper::evaluateForwardOutcome() agar tidak terpotong Time Exit 20 bar
 * (menunggu hingga minimal TP1 tercapai lalu Trailing BEP ke TP2 atau menyentuh Stop Loss) dan
 * menghitung distribusi MFE (P35, P60, P80) untuk kalibrasi live TP1/TP2/TP3.
 */
final class BbBacktestService
{
    public const TIMEFRAME_1H = BollingerBandService::TIMEFRAME_1H;
    public const TIMEFRAME_2H = BollingerBandService::TIMEFRAME_2H;
    public const TIMEFRAME_4H = BollingerBandService::TIMEFRAME_4H;
    public const TIMEFRAME_1D = BollingerBandService::TIMEFRAME_1D;

    /**
     * Jalankan backtesting strategi Bollinger Bands untuk 1 kode saham.
     *
     * @param Stock $stock
     * @param array $options {
     *     timeframe?: int,
     *     bbPeriod?: int,
     *     bbMultiplier?: float,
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
        $bbService = new BollingerBandService();
        $timeframe = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $bbPeriod = max(5, min(50, (int) ($options['bbPeriod'] ?? 20)));
        $bbMultiplier = max(1.0, min(3.5, round((float) ($options['bbMultiplier'] ?? 2.0), 2)));

        $lookbackCandles = max(60, (int) ($options['lookbackCandles'] ?? 300));
        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $totalCostPct = $feePct + $slippagePct;
        $splitRatio = (float) ($options['splitRatio'] ?? 0.70);
        $trendFilter = (bool) ($options['trendFilter'] ?? true);
        $confirmFilter = (bool) ($options['confirmFilter'] ?? true);
        $tpModel = (string) ($options['tpModel'] ?? ($timeframe === self::TIMEFRAME_1D ? 'standard' : 'adaptive'));
        if (!in_array($tpModel, BacktestMetricsHelper::getTpModelNames(), true)) {
            $tpModel = 'standard';
        }
        $maxHoldBars = max(0, (int) ($options['maxHoldBars'] ?? 0));

        $warmUpNeeded = max($bbPeriod + 55, 100);
        if (!empty($options['candles']) && is_array($options['candles'])) {
            $candles = array_slice($options['candles'], -($lookbackCandles + $warmUpNeeded));
            $approx = (bool) ($options['approximated'] ?? false);
        } else {
            [$candles, $approx] = $bbService->getAnalysisCandles(
                (int) $stock->id,
                $timeframe,
                $lookbackCandles + $warmUpNeeded,
                $bbPeriod + 20
            );
        }

        $totalBars = count($candles);
        $evalStart = max($bbPeriod + 15, 25, $totalBars - $lookbackCandles);
        $evalBars = $totalBars - $evalStart;

        if ($evalBars < 20) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} belum mencukupi untuk backtest BB({$bbPeriod}, " . number_format($bbMultiplier, 1) . ") (tersedia {$totalBars} bar).",
                'stock'   => $stock,
            ];
        }

        $closes = array_map(fn ($c) => (float) $c['close'], $candles);
        $bb = $bbService->calculateBollingerBands($closes, $bbPeriod, $bbMultiplier);
        $rsiSeries = $bbService->calculateRsi($closes, 14);
        $sma50 = $bbService->calculateSma($closes, 50);
        $trSeries = $this->buildTrueRangeSeries($candles);

        $allSignals = [];
        $splitIndex = $evalStart + (int) floor($evalBars * $splitRatio);

        for ($i = $evalStart; $i < $totalBars; $i++) {
            $signal = $this->evaluateBarSignal(
                $candles,
                $bb,
                $rsiSeries,
                $sma50,
                $trSeries,
                $i,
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
                'timeframeLabel'  => BollingerBandService::getTimeframeLabel($timeframe),
                'bbPeriod'        => $bbPeriod,
                'bbMultiplier'    => $bbMultiplier,
                'setupLabel'      => sprintf('BB(%d, %s)', $bbPeriod, number_format($bbMultiplier, 1)),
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
     * Evaluasi sinyal BELI Bollinger Bands pada bar $idx secara ketat anti-lookahead.
     */
    private function evaluateBarSignal(
        array $candles,
        array $bb,
        array $rsiSeries,
        array $sma50Series,
        array $trSeries,
        int $idx,
        bool $trendFilter,
        bool $confirmFilter,
        string $tpModel
    ): ?array {
        $currMiddle = $bb['middle'][$idx] ?? null;
        $prevMiddle = $bb['middle'][$idx - 1] ?? null;
        $currUpper  = $bb['upper'][$idx] ?? null;
        $prevUpper  = $bb['upper'][$idx - 1] ?? null;
        $currLower  = $bb['lower'][$idx] ?? null;
        $prevLower  = $bb['lower'][$idx - 1] ?? null;
        $currBw     = $bb['bandwidth'][$idx] ?? null;
        $prevBw     = $bb['bandwidth'][$idx - 1] ?? null;

        if ($currMiddle === null || $prevMiddle === null || $currUpper === null || $prevUpper === null || $currLower === null) {
            return null;
        }

        $curCandle  = $candles[$idx];
        $prevCandle = $candles[$idx - 1];

        $open  = (float) $curCandle['open'];
        $high  = (float) $curCandle['high'];
        $low   = (float) $curCandle['low'];
        $close = (float) $curCandle['close'];
        $prevClose = (float) $prevCandle['close'];

        if ($close <= 0.0) {
            return null;
        }

        $barRange = max(0.0001, $high - $low);
        $closePosInBar = ($close - $low) / $barRange;
        $body = abs($close - $open);
        $lowerWick = min($open, $close) - $low;
        $lowerWickRatio = $lowerWick / $barRange;
        $currRsi = (float) ($rsiSeries[$idx] ?? 50.0);

        $avgVol20 = $this->avgVolumeWindow($candles, $idx, 20);
        $rvol = ((float) ($curCandle['volume'] ?? 0)) / $avgVol20;
        $isBullishBar = ($close >= $open) || ($close > $prevClose);
        $isSmaUp = ($currMiddle > $prevMiddle);

        $signalType = null;
        $signalName = null;
        $badgeClass = 'success';

        // 1. Shakeout Low / Liquidity Sweep (undercut Lower Band atau swing low 10-bar lalu reclaim tajam)
        $swingLow10 = $this->priorSwingLow($candles, $idx, 10);
        $refSupport = min($currLower, $swingLow10);
        $undercutPct = $refSupport > 0.0 ? (($refSupport - $low) / $refSupport) * 100.0 : 0.0;
        if (
            $low < $refSupport
            && $close >= $refSupport * 0.996
            && $undercutPct >= 0.15
            && $undercutPct <= 5.5
            && $lowerWickRatio >= 0.35
            && $closePosInBar >= 0.45
        ) {
            $signalType = BollingerBandService::SIGNAL_SHAKEOUT_BUY;
            $signalName = sprintf('⚡ Shakeout Low (-%.1f%%)', $undercutPct);
            $badgeClass = 'warning text-dark';
        }

        // 2. Squeeze Breakout (ekspansi dari Bandwidth sempit <= 9.5%)
        $wasSqueezed = ($prevBw !== null && $prevBw <= 9.5) || ($currBw !== null && $currBw <= 9.5);
        if ($signalType === null && $wasSqueezed && $close > $open && $rvol >= 1.15) {
            if ($prevClose <= $prevUpper && $close > $currUpper && $currRsi >= 48.0) {
                $signalType = BollingerBandService::SIGNAL_SQUEEZE_BREAKOUT;
                $signalName = 'Squeeze Breakout Upper Band';
                $badgeClass = 'primary';
            } elseif ($prevClose <= $prevMiddle && $close > $currMiddle && $currRsi >= 45.0) {
                $signalType = BollingerBandService::SIGNAL_SQUEEZE_BREAKOUT;
                $signalName = 'Squeeze Breakout Middle Band';
                $badgeClass = 'primary';
            }
        }

        // 3. Trend Continuation Pullback ke Middle Band
        if (
            $signalType === null
            && $close >= $currMiddle
            && $isSmaUp
            && $low <= $currMiddle * 1.015
            && $currRsi >= 48.0
            && $currRsi <= 68.0
            && $isBullishBar
        ) {
            $signalType = BollingerBandService::SIGNAL_TREND_BUY;
            $signalName = 'Trend Pullback Middle Band';
            $badgeClass = 'info text-dark';
        }

        // 4. Mean Reversion Lower Band Bounce (Buy the Dip)
        if (
            $signalType === null
            && $low <= $currLower * 1.015
            && $close >= $currLower * 0.992
            && $currRsi <= 48.0
            && $isBullishBar
        ) {
            $signalType = BollingerBandService::SIGNAL_LOWER_BOUNCE;
            $signalName = 'Mean Reversion Lower Bounce';
            $badgeClass = 'success';
        }

        if ($signalType === null) {
            return null;
        }

        // Filter 1: Trend Guard (hindari falling knife melawan SMA50 turun tajam)
        if ($trendFilter) {
            $currSma50 = $sma50Series[$idx] ?? null;
            $prevSma50 = $sma50Series[max(0, $idx - 5)] ?? null;
            $isDowntrend = ($currSma50 !== null && $prevSma50 !== null && $currSma50 < $prevSma50 && $close < $currSma50 * 0.94);
            if ($isDowntrend && $signalType !== BollingerBandService::SIGNAL_SHAKEOUT_BUY && $rvol < 1.35) {
                return null;
            }
            if ($signalType === BollingerBandService::SIGNAL_LOWER_BOUNCE && !$isSmaUp && $currRsi > 42.0 && $rvol < 1.1) {
                return null;
            }
        }

        // Filter 2: Konfirmasi Bar Bullish & Tenaga Penutupan
        if ($confirmFilter) {
            if ((!$isBullishBar || $closePosInBar < 0.40) && ($body > 0.0)) {
                return null;
            }
        }

        // Hitung ATR(14) pada bar $idx
        $atr14 = $this->atrAt($trSeries, $idx, 14, $close * 0.02);

        // Hitung Stop Loss terukur
        if ($signalType === BollingerBandService::SIGNAL_SHAKEOUT_BUY) {
            $rawSl = $low * 0.992;
        } else {
            $windowLow = $this->priorSwingLow($candles, $idx + 1, 5);
            $rawSl = min($windowLow * 0.99, $currLower - ($atr14 * 0.35), $close - ($atr14 * 1.8));
        }
        $minSl = $close * 0.932; // Maks risiko 6.8%
        $maxSl = $close * 0.975; // Min ruang napas 2.5%
        $stopLoss = round(max($minSl, min($maxSl, $rawSl)), 2);

        $tpLevels = BacktestMetricsHelper::calculateTpLevels($close, $stopLoss, $atr14, $tpModel);

        return [
            'index'         => $idx,
            'date'          => (string) ($curCandle['date'] ?? ''),
            'entry_price'   => $close,
            'stop_loss'     => $stopLoss,
            'target_tp1'    => $tpLevels['tp1'],
            'target_tp2'    => $tpLevels['tp2'],
            'risk_pct'      => round((($close - $stopLoss) / $close) * 100, 2),
            'tp1_gain_pct'  => $tpLevels['tp1_pct'],
            'tp2_gain_pct'  => $tpLevels['tp2_pct'],
            'rsi_at_signal' => round($currRsi, 1),
            'pct_b'         => round((float) ($bb['percent_b'][$idx] ?? 0.5), 2),
            'signal_type'   => $signalType,
            'signal_name'   => $signalName,
            'badge_class'   => $badgeClass,
        ];
    }

    private function priorSwingLow(array $candles, int $endExclusive, int $barsBack): float
    {
        $start = max(0, $endExclusive - $barsBack);
        $minLow = (float) $candles[$start]['low'];
        for ($k = $start + 1; $k < $endExclusive; $k++) {
            $minLow = min($minLow, (float) $candles[$k]['low']);
        }
        return $minLow;
    }

    private function avgVolumeWindow(array $candles, int $idx, int $bars): float
    {
        $start = max(0, $idx - $bars);
        $sum = 0.0;
        $cnt = 0;
        for ($k = $start; $k < $idx; $k++) {
            $sum += (float) ($candles[$k]['volume'] ?? 0);
            $cnt++;
        }
        return $cnt > 0 ? max(1.0, $sum / $cnt) : 1.0;
    }

    /** @return float[] */
    private function buildTrueRangeSeries(array $candles): array
    {
        $n = count($candles);
        $tr = array_fill(0, $n, 0.0);
        for ($k = 1; $k < $n; $k++) {
            $h = (float) $candles[$k]['high'];
            $l = (float) $candles[$k]['low'];
            $pc = (float) $candles[$k - 1]['close'];
            $tr[$k] = max($h - $l, abs($h - $pc), abs($l - $pc));
        }
        return $tr;
    }

    private function atrAt(array $trSeries, int $idx, int $period, float $fallback): float
    {
        $start = max(1, $idx - $period + 1);
        $sum = 0.0;
        $cnt = 0;
        for ($k = $start; $k <= $idx; $k++) {
            $sum += (float) ($trSeries[$k] ?? 0.0);
            $cnt++;
        }
        return $cnt > 0 ? max($fallback * 0.25, $sum / $cnt) : $fallback;
    }
}
