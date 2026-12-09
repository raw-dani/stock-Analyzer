<?php

declare(strict_types=1);

namespace app\services;

use app\models\Stock;
use Yii;

/**
 * RsiBacktestService
 *
 * Menguji performa historis sinyal trading RSI (Double Bottom, Bullish Divergence, Oversold Reversal)
 * untuk satu kode saham secara empiris dan anti-lookahead bias.
 *
 * Metrik yang diuji:
 * - Total Sinyal Muncul & Win Rate (%)
 * - Forward Return: +3 candle, +5 candle, +10 candle, +20 candle
 * - Maximum Favorable Excursion (MFE / Puncak Gain Potensial)
 * - Maximum Adverse Excursion (MAE / Risiko Drawdown Terdalam)
 * - Realistis: Return bersih setelah biaya transaksi (fee beli + fee jual + slippage)
 * - Evaluasi Target: Rasio tercapainya TP1, TP2, dan Stop Loss
 * - Walk-Forward Split: Memisahkan data Train (In-Sample) dan Test (Out-of-Sample)
 */
final class RsiBacktestService
{
    public const TIMEFRAME_1H = 1;
    public const TIMEFRAME_2H = 2;
    public const TIMEFRAME_4H = 4;
    public const TIMEFRAME_1D = 24;

    /**
     * Jalankan backtesting strategi RSI untuk 1 saham.
     *
     * @param Stock $stock
     * @param array $options {
     *     timeframe?: int,
     *     rsiPeriod?: int,
     *     lookbackCandles?: int,
     *     feePct?: float,
     *     slippagePct?: float,
     *     splitRatio?: float,
     *     signalTypes?: array,
     * }
     * @return array<string, mixed>
     */
    public function runStockBacktest(Stock $stock, array $options = []): array
    {
        $timeframe = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $rsiPeriod = (int) ($options['rsiPeriod'] ?? 14);
        $lookbackCandles = (int) ($options['lookbackCandles'] ?? 300);
        $feePct = (float) ($options['feePct'] ?? 0.30); // 0.30% buy + sell
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10); // 0.10% slippage
        $totalCostPct = $feePct + $slippagePct;
        $splitRatio = (float) ($options['splitRatio'] ?? 0.70); // 70% In-Sample, 30% Out-of-Sample
        $trendFilter = (bool) ($options['trendFilter'] ?? false);
        $candleConfirmation = (bool) ($options['candleConfirmation'] ?? false);
        $tpModel = (string) ($options['tpModel'] ?? ($timeframe === self::TIMEFRAME_1D ? 'standard' : 'adaptive'));
        if (!in_array($tpModel, BacktestMetricsHelper::getTpModelNames(), true)) {
            $tpModel = 'adaptive';
        }
        $maxHoldBars = max(0, (int) ($options['maxHoldBars'] ?? 0));

        // 1. Ambil Candle Berurutan Kronologis (ASC) melalui RsiDoubleBottomService (session-aware & noise-filtered)
        if (!empty($options['candles']) && is_array($options['candles'])) {
            $candles = array_slice($options['candles'], -$lookbackCandles);
            $approx = (bool) ($options['approximated'] ?? false);
        } else {
            $rsiDbSvc = new RsiDoubleBottomService();
            [$allCandles, $approx] = $rsiDbSvc->getAnalysisCandles((int) $stock->id, $timeframe, $lookbackCandles);
            $candles = array_slice($allCandles, -$lookbackCandles);
        }
        $totalBars = count($candles);

        if ($totalBars < $rsiPeriod + 25) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} tidak mencukupi untuk backtest (tersedia {$totalBars} candle, butuh minimal " . ($rsiPeriod + 25) . ').',
                'stock' => $stock,
            ];
        }

        // 2. Hitung RSI secara penuh di sepanjang bar
        $closes = array_map(fn ($c) => (float) $c['close'], $candles);
        $rsiSeries = RsiService::calculate($closes, $rsiPeriod);

        // 3. Scan sinyal historis bar demi bar (Strictly anti-lookahead tanpa O(N^2) slicing)
        $allSignals = [];
        $splitIndex = (int) floor($totalBars * $splitRatio);

        // Minimal butuh rsiPeriod + 10 bar untuk evaluasi awal
        $startBar = max($rsiPeriod + 10, 20);
        $currentTradeActiveUntil = -1;

        for ($i = $startBar; $i < $totalBars; $i++) {
            if (($timeframe === self::TIMEFRAME_1H || $timeframe === self::TIMEFRAME_2H) && $i < $currentTradeActiveUntil) {
                continue;
            }
            $signal = $this->evaluateBarSignal($candles, $rsiSeries, $i, $rsiPeriod, $trendFilter, $candleConfirmation, $tpModel, $timeframe);
            if ($signal === null) {
                continue;
            }

            // Evaluasi Forward Outcome (secara default menunggu hingga SL atau minimal TP1)
            $evaluated = BacktestMetricsHelper::evaluateForwardOutcome($candles, $i, $signal, $totalCostPct, [
                'maxHoldBars' => $maxHoldBars,
            ]);
            $evaluated['split_type'] = ($i < $splitIndex) ? 'train' : 'test';
            $allSignals[] = $evaluated;

            // Beri jeda/cooling-off agar tidak membuka posisi bertumpuk saat trade sebelumnya belum tuntas
            if ($timeframe === self::TIMEFRAME_1H || $timeframe === self::TIMEFRAME_2H) {
                $hold = max(4, (int) ($evaluated['holding_bars'] ?? 4));
                $currentTradeActiveUntil = $i + min(16, $hold);
                $i += 3;
            } else {
                $i += 2;
            }
        }

        // 4. Agregasi Metrik Performa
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
                'timeframeLabel' => RsiDoubleBottomService::getTimeframeLabel($timeframe),
                'rsiPeriod' => $rsiPeriod,
                'lookbackCandles' => $lookbackCandles,
                'totalBarsLoaded' => $totalBars,
                'approximated' => $approx,
                'lastBarDate' => (string) ($candles[$totalBars - 1]['date'] ?? ''),
                'splitRatio' => $splitRatio,
                'feePct' => $feePct,
                'slippagePct' => $slippagePct,
                'totalCostPct' => $totalCostPct,
                'trendFilter' => $trendFilter,
                'candleConfirmation' => $candleConfirmation,
                'tpModel' => $tpModel,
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
            'recentTrades' => array_slice(array_reverse($allSignals), 0, 20), // 20 trade terakhir
        ];
    }

    /**
     * Evaluasi ada/tidaknya sinyal Beli RSI pada bar ke-i (tanpa melihat masa depan).
     */
    private function evaluateBarSignal(
        array $candles,
        array $rsi,
        int $idx,
        int $period,
        bool $trendFilter = false,
        bool $candleConfirmation = false,
        string $tpModel = 'adaptive',
        int $timeframe = self::TIMEFRAME_1D
    ): ?array {
        $curCandle = $candles[$idx];
        $prevCandle = $candles[$idx - 1] ?? null;
        $prev2Candle = $candles[$idx - 2] ?? null;

        $curRsi = $rsi[$idx] ?? null;
        $prevRsi = $rsi[$idx - 1] ?? null;
        $prev2Rsi = $rsi[$idx - 2] ?? null;

        if ($curRsi === null || $prevRsi === null || $prevCandle === null) {
            return null;
        }

        $close = (float) $curCandle['close'];
        $open = (float) $curCandle['open'];
        $low = (float) $curCandle['low'];
        $high = (float) $curCandle['high'];
        $barRange = max(0.0001, $high - $low);
        $closePosInBar = ($close - $low) / $barRange;

        // Hitung RVOL terhadap rata-rata 20 bar sebelumnya (anti-lookahead)
        $volSlice = array_map(fn ($c) => (float) ($c['volume'] ?? 0), array_slice($candles, max(0, $idx - 20), 20));
        $avgVol20 = !empty($volSlice) ? max(1.0, array_sum($volSlice) / count($volSlice)) : 1.0;
        $rvol = ((float) ($curCandle['volume'] ?? 0)) / $avgVol20;

        $is1H = ($timeframe === self::TIMEFRAME_1H);
        $is2H = ($timeframe === self::TIMEFRAME_2H);
        $isIntradayShort = ($is1H || $is2H);

        // --- FILTER 1: Trend Protection Filter (Anti-Falling Knife, dikalibrasi per Timeframe) ---
        if ($trendFilter && $idx >= 35) {
            $recentCloses30 = array_map(fn ($c) => (float) $c['close'], array_slice($candles, $idx - 29, 30));
            $prevCloses30 = array_map(fn ($c) => (float) $c['close'], array_slice($candles, $idx - 34, 30));
            $sma30 = array_sum($recentCloses30) / 30;
            $sma30Prev = array_sum($prevCloses30) / 30;
            $isSma30Falling = $sma30 < $sma30Prev;

            $recentCloses10 = array_slice($recentCloses30, -10);
            $sma10 = array_sum($recentCloses10) / 10;

            if ($isIntradayShort) {
                // Pada TF 1H/2H, tolak entry saat tren menengah turun (di bawah SMA30 yang menurun),
                // kecuali harga sudah dekat infleksi SMA30 (-1.5%) + reclaim SMA10 bervolume, atau kapitulasi oversold kuat
                $isNearInflection = ($close >= $sma30 * 0.985) && ($close > $sma10) && ($close > $open) && ($closePosInBar >= 0.55) && ($rvol >= 1.0);
                $isDeepCapitulation = ($rvol >= 1.5) && ($closePosInBar >= 0.65) && ($close > $open) && ($curRsi <= 32.0);
                if ($close < $sma30 && $isSma30Falling && !$isNearInflection && !$isDeepCapitulation) {
                    return null;
                }
            } else {
                // Pada TF 4H/1D, tolak kejatuhan tajam (>6% di bawah SMA30 yang menurun) kecuali reversal volume kuat
                if ($close < ($sma30 * 0.94) && $isSma30Falling) {
                    $hasStrongReversalVolume = ($rvol >= 1.1 && $closePosInBar >= 0.50 && $close > $open);
                    if (!$hasStrongReversalVolume) {
                        return null;
                    }
                }
            }
        }

        // --- FILTER 2: Bullish Reversal Confirmation ---
        if ($candleConfirmation) {
            $isBullishBody = ($close >= $open);
            $isReclaimPrev = ($close > (float) $prevCandle['close']);
            $hasStrongClose = ($closePosInBar >= ($isIntradayShort ? 0.45 : 0.40));
            if ((!$isBullishBody && !$isReclaimPrev) || !$hasStrongClose) {
                return null; // Abaikan candle lemah / tekanan jual di penutupan
            }
        }

        $signalType = null;
        $signalName = null;
        $badgeClass = 'success';

        // 1. Bullish Divergence Reversal (Harga Low lebih rendah, tapi RSI membentuk Higher Low & sudah berbalik naik)
        $div = $this->checkBarBullishDivergence($candles, $rsi, $idx);
        if ($div !== null) {
            $signalType = 'BULLISH_DIVERGENCE';
            $signalName = 'Bullish Divergence (' . $div['desc'] . ')';
            $badgeClass = 'primary';
        }
        // 2. Oversold Cross Up 30 (RSI rebound menembus 30 ke atas dengan momentum >= +1.0)
        elseif ($prevRsi <= 30.5 && $curRsi > 30.5 && $curRsi <= 45.0 && ($curRsi - $prevRsi) >= 1.0) {
            $signalType = 'OVERSOLD_CROSS_UP';
            $signalName = 'RSI Oversold Cross Up (30)';
            $badgeClass = 'success';
        }
        // 3. Oversold Bounce Reversal (RSI memantul dari titik nadir < 33, naik >= +1.0, dan candle hijau)
        elseif ($prev2Rsi !== null && $prev2Rsi <= 33.0 && $curRsi > $prevRsi && ($curRsi - $prevRsi) >= 1.0 && $curRsi <= 45.0 && $close >= $open) {
            $signalType = 'OVERSOLD_BOUNCE';
            $signalName = 'RSI Oversold Bounce Reversal';
            $badgeClass = 'info text-dark';
        }
        // 4. RSI Double Bottom Pattern (W-Pattern) dengan konfirmasi pantulan naik
        else {
            $db = $this->checkBarDoubleBottom($candles, $rsi, $idx);
            if ($db !== null) {
                $signalType = 'RSI_DOUBLE_BOTTOM';
                $signalName = 'RSI Double Bottom Reversal';
                $badgeClass = 'warning text-dark';
            }
            // 5. Uptrend Pullback Bounce (Saham wajib di atas SMA30 yang menanjak, RSI memantul dari zona support)
            elseif ($idx >= 35) {
                $recent30 = array_map(fn ($c) => (float) $c['close'], array_slice($candles, $idx - 29, 30));
                $prev30 = array_map(fn ($c) => (float) $c['close'], array_slice($candles, $idx - 34, 30));
                $sma30Now = array_sum($recent30) / 30;
                $sma30PrevNow = array_sum($prev30) / 30;
                $pullMin = $isIntradayShort ? 35.0 : 36.0;
                $pullMax = $isIntradayShort ? 48.0 : 46.0;
                $curMax  = $isIntradayShort ? 54.0 : 52.0;
                $minStep = $isIntradayShort ? 0.8 : 1.0;
                $trendOk = $isIntradayShort ? ($sma30Now >= $sma30PrevNow) : true;
                if ($trendOk && $close >= $sma30Now && $prevRsi >= $pullMin && $prevRsi <= $pullMax && $curRsi > ($prevRsi + $minStep) && $curRsi <= $curMax && $close >= $open) {
                    $signalType = 'UPTREND_PULLBACK';
                    $signalName = 'RSI Uptrend Pullback Bounce';
                    $badgeClass = 'primary';
                }
            }
        }

        if ($signalType === null) {
            return null;
        }

        // Hitung ATR(14) untuk Stop Loss proporsional terhadap volatilitas saham
        $atrSum = 0.0;
        $atrCount = 0;
        for ($k = max(1, $idx - 13); $k <= $idx; $k++) {
            $tr = max(
                (float) $candles[$k]['high'] - (float) $candles[$k]['low'],
                abs((float) $candles[$k]['high'] - (float) $candles[$k - 1]['close']),
                abs((float) $candles[$k]['low'] - (float) $candles[$k - 1]['close'])
            );
            $atrSum += $tr;
            $atrCount++;
        }
        $atr14 = $atrCount > 0 ? ($atrSum / $atrCount) : ($close * 0.02);

        // Tentukan Stop Loss berbasis Swing Low (6 bar) & ATR, selaras skala volatilitas per Timeframe
        // (mencegah SL minimum 3% memaksa TP terlalu jauh pada saham 1H/2H ber-ATR kecil)
        $windowLow = (float) $curCandle['low'];
        for ($k = max(0, $idx - 5); $k <= $idx; $k++) {
            $windowLow = min($windowLow, (float) $candles[$k]['low']);
        }
        $slBuf = $is1H ? 0.995 : ($is2H ? 0.992 : 0.990);
        $atrMult = $is1H ? 2.2 : 2.0;
        $rawSl = min($windowLow * $slBuf, $close - ($atrMult * $atr14));
        $minSl = $close * ($is1H ? 0.960 : ($is2H ? 0.950 : 0.935)); // Max risiko: 4.0% (1H), 5.0% (2H), 6.5% (4H/1D)
        $maxSl = $close * ($is1H ? 0.985 : ($is2H ? 0.975 : 0.970)); // Min ruang napas: 1.5% (1H), 2.5% (2H), 3.0% (4H/1D)
        $stopLoss = round(max($minSl, min($maxSl, $rawSl)), 2);
        $risk = max(0.01, $close - $stopLoss);
        $tpLevels = BacktestMetricsHelper::calculateTpLevels($close, $stopLoss, $atr14, $tpModel);
        $tp1 = $tpLevels['tp1'];
        $tp2 = $tpLevels['tp2'];

        return [
            'index' => $idx,
            'date' => $curCandle['date'],
            'entry_price' => $close,
            'stop_loss' => $stopLoss,
            'target_tp1' => $tp1,
            'target_tp2' => $tp2,
            'risk_pct' => round((($close - $stopLoss) / $close) * 100, 2),
            'tp1_gain_pct' => $tpLevels['tp1_pct'],
            'tp2_gain_pct' => $tpLevels['tp2_pct'],
            'rsi_at_signal' => round($curRsi, 2),
            'signal_type' => $signalType,
            'signal_name' => $signalName,
            'badge_class' => $badgeClass,
        ];
    }

    /**
     * Cek Bullish Divergence pada bar $idx tanpa lookahead (dengan konfirmasi RSI berbalik naik).
     */
    private function checkBarBullishDivergence(array $candles, array $rsi, int $idx): ?array
    {
        $curRsi = $rsi[$idx] ?? null;
        $prevRsi = $rsi[$idx - 1] ?? null;
        if ($curRsi === null || $prevRsi === null || $curRsi > 45.0) {
            return null;
        }

        // Wajib konfirmasi RSI sudah mulai berbalik naik (mencegah entry saat masih jatuh bebas)
        if ($curRsi <= $prevRsi) {
            return null;
        }

        // Lookback 5 s/d 25 bar ke belakang untuk mencari swing trough sebelumnya
        $p2 = min(
            (float) $candles[$idx]['low'],
            (float) ($candles[$idx - 1]['low'] ?? $candles[$idx]['low'])
        );
        $r2 = (float) $curRsi;

        for ($k = $idx - 5; $k >= max(0, $idx - 25); $k--) {
            $prevR = $rsi[$k] ?? null;
            if ($prevR === null || $prevR > 42.0) {
                continue;
            }

            // Apakah bar $k adalah local trough RSI?
            $prevPrevR = $rsi[$k - 1] ?? 999;
            $nextR = $rsi[$k + 1] ?? 999;
            if ($prevR <= $prevPrevR && $prevR <= $nextR) {
                $p1 = (float) $candles[$k]['low'];
                $r1 = (float) $prevR;

                // Harga membuat Lower Low ($p2 < $p1), RSI membuat Higher Low ($r2 > $r1)
                if ($p2 < $p1 * 0.998 && $r2 >= $r1 + 1.5) {
                    return [
                        'desc' => "RSI: " . round($r1, 1) . ' -> ' . round($r2, 1),
                        'bars_ago' => $idx - $k,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Cek RSI Double Bottom pada bar $idx tanpa lookahead (dengan konfirmasi pantulan naik).
     */
    private function checkBarDoubleBottom(array $candles, array $rsi, int $idx): ?array
    {
        $curRsi = $rsi[$idx] ?? null;
        $prevRsi = $rsi[$idx - 1] ?? null;
        if ($curRsi === null || $prevRsi === null || $curRsi > 48.0 || $curRsi <= $prevRsi) {
            return null;
        }

        $r2 = (float) $curRsi;
        for ($k = $idx - 4; $k >= max(0, $idx - 20); $k--) {
            $r1 = $rsi[$k] ?? null;
            if ($r1 === null || $r1 > 42.0) {
                continue;
            }

            if (abs($r1 - $r2) <= 3.5) {
                // Ada puncak neckline di antara kedua trough
                $neck = 0.0;
                for ($m = $k + 1; $m < $idx; $m++) {
                    $neck = max($neck, (float) ($rsi[$m] ?? 0));
                }
                if ($neck >= max($r1, $r2) + 2.5) {
                    return [
                        'r1' => $r1,
                        'r2' => $r2,
                        'neck' => $neck,
                    ];
                }
            }
        }

        return null;
    }
}

