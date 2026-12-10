<?php

declare(strict_types=1);

namespace app\services;

use app\models\DailyPrice;
use app\models\IntradayPrice;
use app\models\Stock;
use Yii;

/**
 * StochasticBacktestService
 *
 * Menguji performa historis sinyal trading Stochastic Oscillator
 * (Golden Cross in Oversold, Regular Bullish Divergence, Shakeout Low, Oversold Bounce)
 * untuk satu kode saham secara empiris, anti-lookahead bias, dan walk-forward testing.
 */
final class StochasticBacktestService
{
    public const TIMEFRAME_1H = 1;
    public const TIMEFRAME_2H = 2;
    public const TIMEFRAME_4H = 4;
    public const TIMEFRAME_1D = 24;

    /**
     * Jalankan backtesting strategi Stochastic untuk 1 saham.
     *
     * @param Stock $stock
     * @param array $options {
     *     timeframe?: int,
     *     periodK?: int,
     *     smoothK?: int,
     *     periodD?: int,
     *     lookbackCandles?: int,
     *     feePct?: float,
     *     slippagePct?: float,
     *     splitRatio?: float,
     *     trendFilter?: bool,
     *     candleConfirmation?: bool,
     *     tpModel?: string,
     * }
     * @return array<string, mixed>
     */
    public function runStockBacktest(Stock $stock, array $options = []): array
    {
        $timeframe = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $periodK = (int) ($options['periodK'] ?? 14);
        $smoothK = (int) ($options['smoothK'] ?? 3);
        $periodD = (int) ($options['periodD'] ?? 3);
        $lookbackCandles = max(60, (int) ($options['lookbackCandles'] ?? 300));
        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $totalCostPct = $feePct + $slippagePct;
        $splitRatio = (float) ($options['splitRatio'] ?? 0.70);
        $trendFilter = (bool) ($options['trendFilter'] ?? false);
        $candleConfirmation = (bool) ($options['candleConfirmation'] ?? false);
        $tpModel = (string) ($options['tpModel'] ?? ($timeframe === self::TIMEFRAME_1D ? 'standard' : 'adaptive'));
        if (!in_array($tpModel, BacktestMetricsHelper::getTpModelNames(), true)) {
            $tpModel = 'adaptive';
        }
        $maxHoldBars = max(0, (int) ($options['maxHoldBars'] ?? 0));

        // 1. Ambil Candle Berurutan Kronologis (ASC) — gunakan session-aware dari StochasticService atau cache candle preloaded
        $warmUp = max($periodK + $smoothK + $periodD + 35, 60);
        if (!empty($options['candles']) && is_array($options['candles'])) {
            $candles = array_slice($options['candles'], -($lookbackCandles + $warmUp));
            $approx = (bool) ($options['approximated'] ?? false);
        } else {
            $stochSvc = new StochasticService();
            [$candles, $approx] = $stochSvc->getAnalysisCandles(
                (int) $stock->id,
                $timeframe,
                $lookbackCandles + $warmUp,
                $periodK + $smoothK + $periodD + 20
            );
        }
        $totalBars = count($candles);

        if ($totalBars < $periodK + $smoothK + $periodD + 20) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} tidak mencukupi untuk backtest Stochastic (tersedia {$totalBars} candle, butuh minimal " . ($periodK + $smoothK + $periodD + 20) . ').',
                'stock' => $stock,
            ];
        }

        return $this->runBacktestOnCandles($stock, $candles, [
            'timeframe' => $timeframe,
            'periodK' => $periodK,
            'smoothK' => $smoothK,
            'periodD' => $periodD,
            'lookbackCandles' => $lookbackCandles,
            'approximated' => $approx,
            'feePct' => $feePct,
            'slippagePct' => $slippagePct,
            'totalCostPct' => $totalCostPct,
            'splitRatio' => $splitRatio,
            'trendFilter' => $trendFilter,
            'candleConfirmation' => $candleConfirmation,
            'tpModel' => $tpModel,
            'maxHoldBars' => $maxHoldBars,
        ]);
    }

    /**
     * Learning / Optimasi Parameter (%K, Smooth, %D) terbaik untuk 1 saham menggunakan Grid Search Walk-Forward.
     *
     * @param Stock $stock
     * @param array $options
     * @return array<string, mixed>
     */
    public function optimizeParameters(Stock $stock, array $options = []): array
    {
        $timeframe = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $lookbackCandles = (int) ($options['lookbackCandles'] ?? 300);
        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $totalCostPct = $feePct + $slippagePct;
        $splitRatio = (float) ($options['splitRatio'] ?? 0.70);
        $trendFilter = (bool) ($options['trendFilter'] ?? true);
        $candleConfirmation = (bool) ($options['candleConfirmation'] ?? true);
        $tpModel = (string) ($options['tpModel'] ?? ($timeframe === self::TIMEFRAME_1D ? 'standard' : 'adaptive'));
        $maxHoldBars = max(0, (int) ($options['maxHoldBars'] ?? 0));

        $stochSvc = new StochasticService();
        [$candles, $approx] = $stochSvc->getAnalysisCandles((int) $stock->id, $timeframe, $lookbackCandles + 60, 45);
        $totalBars = count($candles);
        if ($totalBars < 50) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} tidak mencukupi untuk parameter learning (tersedia {$totalBars} bar, butuh minimal 50).",
            ];
        }

        // Grid kombinasi (%K, SmoothK, %D) representatif dari cepat hingga lambat
        $kCandidates = [5, 8, 10, 14, 18, 21];
        $smoothCandidates = [1, 2, 3, 5];
        $dCandidates = [2, 3, 5];

        $leaderboard = [];
        foreach ($kCandidates as $k) {
            foreach ($smoothCandidates as $sk) {
                foreach ($dCandidates as $d) {
                    // Hindari kombinasi terlalu lambat atau tidak proporsional (smooth > k)
                    if ($sk > $k || ($k + $sk + $d + 20) > $totalBars) {
                        continue;
                    }
                    // Skip beberapa kombinasi redundan untuk menjaga kecepatan eksekusi < 1.5 detik
                    if ($sk === 2 && $d === 5) {
                        continue;
                    }
                    if ($sk === 5 && $d === 2) {
                        continue;
                    }

                    $res = $this->runBacktestOnCandles($stock, $candles, [
                        'timeframe' => $timeframe,
                        'periodK' => $k,
                        'smoothK' => $sk,
                        'periodD' => $d,
                        'lookbackCandles' => $lookbackCandles,
                        'approximated' => $approx,
                        'feePct' => $feePct,
                        'slippagePct' => $slippagePct,
                        'totalCostPct' => $totalCostPct,
                        'splitRatio' => $splitRatio,
                        'trendFilter' => $trendFilter,
                        'candleConfirmation' => $candleConfirmation,
                        'tpModel' => $tpModel,
                        'maxHoldBars' => $maxHoldBars,
                    ]);

                    if (empty($res['success'])) {
                        continue;
                    }

                    $comb = $res['combined'];
                    $test = $res['test'];
                    $train = $res['train'];
                    $totalSig = (int) $comb['total_signals'];
                    if ($totalSig === 0) {
                        continue;
                    }

                    $score = $this->scoreStochResult($train, $test, $comb);

                    $leaderboard[] = [
                        'periodK' => $k,
                        'smoothK' => $sk,
                        'periodD' => $d,
                        'tpModel' => $tpModel,
                        'score' => round($score, 2),
                        'total_signals' => $totalSig,
                        'open_signals' => (int) ($comb['open_signals'] ?? 0),
                        'open_ratio' => (float) ($comb['open_ratio'] ?? 0.0),
                        'avg_holding_bars' => (float) ($comb['avg_holding_bars'] ?? 0.0),
                        'oos_signals' => (int) $test['total_signals'],
                        'oos_win_rate' => (float) $test['win_rate'],
                        'oos_profit_factor' => (float) $test['profit_factor'],
                        'oos_avg_net' => (float) $test['avg_net_return'],
                        'train_win_rate' => (float) $train['win_rate'],
                        'comb_win_rate' => (float) $comb['win_rate'],
                        'comb_profit_factor' => (float) $comb['profit_factor'],
                        'comb_total_return' => (float) $comb['total_net_return'],
                        'backtest' => $res,
                    ];
                }
            }
        }

        if (empty($leaderboard)) {
            return [
                'success' => false,
                'message' => "Tidak ditemukan kombinasi (%K, Smooth, %D) yang menghasilkan sinyal pada {$stock->symbol}. Coba matikan filter atau perbesar histori backtest.",
            ];
        }

        usort($leaderboard, fn ($a, $b) => $b['score'] <=> $a['score']);

        // Learning Penentuan TP Optimal pada 6 kombinasi (K, Smooth, D) terbaik agar tidak banyak posisi menggantung
        $topOsc = array_slice($leaderboard, 0, 6);
        $tpCandidates = BacktestMetricsHelper::getTpModelNames();
        foreach ($topOsc as $cand) {
            foreach ($tpCandidates as $tpCandidate) {
                if ($tpCandidate === $cand['tpModel']) {
                    continue;
                }
                $tpRes = $this->runBacktestOnCandles($stock, $candles, [
                    'timeframe' => $timeframe,
                    'periodK' => $cand['periodK'],
                    'smoothK' => $cand['smoothK'],
                    'periodD' => $cand['periodD'],
                    'lookbackCandles' => $lookbackCandles,
                    'feePct' => $feePct,
                    'slippagePct' => $slippagePct,
                    'totalCostPct' => $totalCostPct,
                    'splitRatio' => $splitRatio,
                    'trendFilter' => $trendFilter,
                    'candleConfirmation' => $candleConfirmation,
                    'tpModel' => $tpCandidate,
                    'maxHoldBars' => $maxHoldBars,
                ]);
                if (empty($tpRes['success'])) {
                    continue;
                }
                $cComb = $tpRes['combined'];
                $cTest = $tpRes['test'];
                $cTrain = $tpRes['train'];
                if ((int) $cComb['total_signals'] === 0) {
                    continue;
                }
                $cScore = $this->scoreStochResult($cTrain, $cTest, $cComb);
                $leaderboard[] = [
                    'periodK' => $cand['periodK'],
                    'smoothK' => $cand['smoothK'],
                    'periodD' => $cand['periodD'],
                    'tpModel' => $tpCandidate,
                    'score' => round($cScore, 2),
                    'total_signals' => (int) $cComb['total_signals'],
                    'open_signals' => (int) ($cComb['open_signals'] ?? 0),
                    'open_ratio' => (float) ($cComb['open_ratio'] ?? 0.0),
                    'avg_holding_bars' => (float) ($cComb['avg_holding_bars'] ?? 0.0),
                    'oos_signals' => (int) $cTest['total_signals'],
                    'oos_win_rate' => (float) $cTest['win_rate'],
                    'oos_profit_factor' => (float) $cTest['profit_factor'],
                    'oos_avg_net' => (float) $cTest['avg_net_return'],
                    'train_win_rate' => (float) $cTrain['win_rate'],
                    'comb_win_rate' => (float) $cComb['win_rate'],
                    'comb_profit_factor' => (float) $cComb['profit_factor'],
                    'comb_total_return' => (float) $cComb['total_net_return'],
                    'backtest' => $tpRes,
                ];
            }
        }

        usort($leaderboard, fn ($a, $b) => $b['score'] <=> $a['score']);
        $top5 = array_slice($leaderboard, 0, 5);
        $best = $top5[0];

        return [
            'success' => true,
            'tested_combinations' => count($leaderboard),
            'best' => $best,
            'leaderboard' => $top5,
        ];
    }

    private function scoreStochResult(array $train, array $test, array $comb): float
    {
        return BacktestMetricsHelper::calculateCompositeScore([
            'total_trades'     => (int) ($comb['total_signals'] ?? 0),
            'oos_trades'       => (int) ($test['total_signals'] ?? 0),
            'open_signals'     => (int) ($comb['open_signals'] ?? 0),
            'open_ratio'       => (float) ($comb['open_ratio'] ?? 0.0),
            'avg_holding_bars' => (float) ($comb['avg_holding_bars'] ?? 0.0),
            'tp1_hit_rate'     => (float) ($comb['tp1_hit_rate'] ?? 0.0),
            'combined_wr'      => (float) ($comb['win_rate'] ?? 0.0),
            'oos_wr'           => (float) ($test['win_rate'] ?? 0.0),
            'combined_pf'      => (float) ($comb['profit_factor'] ?? 0.0),
            'oos_pf'           => (float) ($test['profit_factor'] ?? 0.0),
            'combined_net'     => (float) ($comb['total_net_return'] ?? 0.0),
            'oos_net'          => (float) ($test['total_net_return'] ?? 0.0),
            'avg_oos_net'      => (float) ($test['total_net_return'] ?? 0.0),
            'certainty_score'  => BacktestMetricsHelper::calculateCertaintyScore([
                'total_trades' => (int) ($comb['total_signals'] ?? 0),
                'oos_trades'   => (int) ($test['total_signals'] ?? 0),
                'is_win_rate'  => (float) ($train['win_rate'] ?? 0.0),
                'oos_win_rate' => (float) ($test['win_rate'] ?? 0.0),
                'combined_pf'  => (float) ($comb['profit_factor'] ?? 0.0),
                'oos_pf'       => (float) ($test['profit_factor'] ?? 0.0),
                'combined_net' => (float) ($comb['total_net_return'] ?? 0.0),
                'oos_net'      => (float) ($test['total_net_return'] ?? 0.0),
                'open_ratio'   => (float) ($comb['open_ratio'] ?? 0.0),
            ]),
        ]);
    }

    /**
     * Eksekusi backtest pada array candles yang sudah dimuat (tanpa query DB ulang).
     */
    private function runBacktestOnCandles(Stock $stock, array $candles, array $cfg): array
    {
        $timeframe = (int) $cfg['timeframe'];
        $periodK = (int) $cfg['periodK'];
        $smoothK = (int) $cfg['smoothK'];
        $periodD = (int) $cfg['periodD'];
        $lookbackCandles = (int) $cfg['lookbackCandles'];
        $feePct = (float) $cfg['feePct'];
        $slippagePct = (float) $cfg['slippagePct'];
        $totalCostPct = (float) $cfg['totalCostPct'];
        $splitRatio = (float) $cfg['splitRatio'];
        $trendFilter = (bool) $cfg['trendFilter'];
        $candleConfirmation = (bool) $cfg['candleConfirmation'];
        $tpModel = (string) $cfg['tpModel'];
        $maxHoldBars = max(0, (int) ($cfg['maxHoldBars'] ?? 0));

        $totalBars = count($candles);
        $evalStart = max($periodK + $smoothK + $periodD + 15, 25, $totalBars - $lookbackCandles);
        $evalBars = $totalBars - $evalStart;
        if ($evalBars < 20) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} belum mencukupi untuk backtest Stochastic({$periodK},{$smoothK},{$periodD}).",
                'stock'   => $stock,
            ];
        }

        // 2. Hitung Stochastic + EMA20 + SMA50 + ATR14 secara kasual di sepanjang bar (O(N))
        $highs = array_map(fn ($c) => (float) $c['high'], $candles);
        $lows = array_map(fn ($c) => (float) $c['low'], $candles);
        $closes = array_map(fn ($c) => (float) $c['close'], $candles);

        $stochService = new StochasticService();
        $stoch = $stochService->calculateStochastic($highs, $lows, $closes, $periodK, $smoothK, $periodD);
        $kSeries = $stoch['k'];
        $dSeries = $stoch['d'];
        $ema20Series = $this->calculateEmaSeries($closes, 20);
        $sma50Series = $this->calculateSmaSeries($closes, 50);
        $atr14Series = $this->calculateAtrSeries($candles, 14);

        // 3. Scan sinyal historis bar demi bar (Strictly anti-lookahead, tanpa posisi bertumpuk)
        $allSignals = [];
        $splitIndex = $evalStart + (int) floor($evalBars * $splitRatio);
        $currentTradeActiveUntil = -1;

        for ($i = $evalStart; $i < $totalBars; $i++) {
            if ($i < $currentTradeActiveUntil) {
                continue;
            }

            $signal = $this->evaluateBarSignal(
                $stochService,
                $candles,
                $closes,
                $kSeries,
                $dSeries,
                $ema20Series,
                $sma50Series,
                $atr14Series,
                $i,
                $timeframe,
                $trendFilter,
                $candleConfirmation,
                $tpModel
            );

            if ($signal === null) {
                continue;
            }

            // Evaluasi Forward Outcome dengan Trailing BEP setelah TP1 tercapai
            $evaluated = BacktestMetricsHelper::evaluateForwardOutcome($candles, $i, $signal, $totalCostPct, [
                'maxHoldBars' => $maxHoldBars,
                'slMode'      => 'bep',
                'trailingSl'  => true,
            ]);
            $evaluated['split_type'] = ($i < $splitIndex) ? 'train' : 'test';
            $allSignals[] = $evaluated;

            $holdingBars = max(3, (int) ($evaluated['holding_bars'] ?? 3));
            $currentTradeActiveUntil = $i + $holdingBars;
            $i += max(2, min(6, $holdingBars - 1));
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
                'timeframeLabel' => StochasticService::getTimeframeLabel($timeframe),
                'periodK' => $periodK,
                'smoothK' => $smoothK,
                'periodD' => $periodD,
                'setupLabel' => sprintf('Stoch(%d,%d,%d)', $periodK, $smoothK, $periodD),
                'lookbackCandles' => $lookbackCandles,
                'totalBarsLoaded' => $totalBars,
                'evalBarsCount' => $evalBars,
                'approximated' => (bool) ($cfg['approximated'] ?? false),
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
                    'start' => $candles[$evalStart]['date'] ?? '',
                    'end' => $candles[min($splitIndex - 1, $totalBars - 1)]['date'] ?? '',
                    'bars' => max(0, $splitIndex - $evalStart),
                ],
                'testRange' => [
                    'start' => $candles[min($splitIndex, $totalBars - 1)]['date'] ?? '',
                    'end' => $candles[$totalBars - 1]['date'] ?? '',
                    'bars' => max(0, $totalBars - $splitIndex),
                ],
            ],
            'train' => $trainStats,
            'test' => $testStats,
            'combined' => $combinedStats,
            'recentTrades' => array_slice(array_reverse($allSignals), 0, 20),
        ];
    }

    /**
     * Evaluasi ada/tidaknya sinyal Beli Stochastic pada bar ke-i (tanpa melihat masa depan).
     */
    private function evaluateBarSignal(
        StochasticService $stochService,
        array $candles,
        array $closes,
        array $kSeries,
        array $dSeries,
        array $ema20Series,
        array $sma50Series,
        array $atr14Series,
        int $idx,
        int $timeframe,
        bool $trendFilter = false,
        bool $candleConfirmation = false,
        string $tpModel = 'adaptive'
    ): ?array {
        $curCandle = $candles[$idx];
        $prevCandle = $candles[$idx - 1] ?? null;

        $curK = $kSeries[$idx] ?? null;
        $curD = $dSeries[$idx] ?? null;
        $prevK = $kSeries[$idx - 1] ?? null;
        $prevD = $dSeries[$idx - 1] ?? null;

        if ($curK === null || $curD === null || $prevK === null || $prevD === null || $prevCandle === null) {
            return null;
        }

        $close = (float) $curCandle['close'];
        $open  = (float) $curCandle['open'];
        $low   = (float) $curCandle['low'];
        $high  = (float) $curCandle['high'];
        $barRange = max(0.0001, $high - $low);
        $closePosInBar = ($close - $low) / $barRange;
        $isIntraday = ($timeframe < self::TIMEFRAME_1D);

        $volSlice = array_map(fn ($c) => (float) ($c['volume'] ?? 0), array_slice($candles, max(0, $idx - 20), 20));
        $avgVol20 = !empty($volSlice) ? max(1.0, array_sum($volSlice) / count($volSlice)) : 1.0;
        $rvol = ((float) ($curCandle['volume'] ?? 0)) / $avgVol20;

        $ema20 = $ema20Series[$idx] ?? null;
        $ema20Prev = $ema20Series[max(0, $idx - 3)] ?? null;
        $sma50 = $sma50Series[$idx] ?? null;
        $sma50Prev = $sma50Series[max(0, $idx - 5)] ?? null;
        $isDowntrend = ($sma50 !== null && $sma50Prev !== null && $close < ($sma50 * 0.985) && $sma50 < $sma50Prev);

        // Filter Trend (Anti-Falling Knife: blokir downtrend struktural kecuali ada pembalikan volume kuat)
        if ($trendFilter && $idx >= 35) {
            $recentCloses30 = array_slice($closes, $idx - 29, 30);
            $prevCloses30 = array_slice($closes, $idx - 34, 30);
            $sma30 = array_sum($recentCloses30) / 30;
            $sma30Prev = array_sum($prevCloses30) / 30;
            $isSma30Falling = $sma30 < $sma30Prev;

            $deepBelowSma30 = ($close < ($sma30 * 0.95) && $isSma30Falling);
            if ($isDowntrend || $deepBelowSma30) {
                $hasStrongReversalVolume = ($rvol >= 1.25 && $closePosInBar >= 0.55 && $close > $open);
                if (!$hasStrongReversalVolume) {
                    return null;
                }
            }
        }

        // Filter Konfirmasi Candle
        if ($candleConfirmation) {
            $isBullishBody = ($close > $open);
            $isReclaimPrev = ($close > (float) $prevCandle['close']);
            $hasStrongClose = ($closePosInBar >= 0.48);
            if ((!$isBullishBody && !$isReclaimPrev) || !$hasStrongClose) {
                return null;
            }
        }

        $signalType = null;
        $signalName = null;
        $badgeClass = 'success';

        $isCrossUp = ($prevK <= $prevD && $curK > $curD && $curK > $prevK);

        // Window O(1) 45-bar hingga bar $idx untuk detector shakeout & divergensi
        $sliceStart = max(0, $idx - 44);
        $sliceLen   = $idx - $sliceStart + 1;
        $wCandles   = array_slice($candles, $sliceStart, $sliceLen);
        $wCloses    = array_slice($closes, $sliceStart, $sliceLen);
        $wK         = array_slice($kSeries, $sliceStart, $sliceLen);
        $wD         = array_slice($dSeries, $sliceStart, $sliceLen);

        // 1. Shakeout Low / Liquidity Sweep (Wyckoff Spring)
        $shakeout = $stochService->detectShakeoutLow($wCandles, $wK, $wD, 30);
        if (!empty($shakeout['detected'])) {
            $signalType = 'SHAKEOUT_LOW';
            $signalName = 'Shakeout Low (-' . ($shakeout['sweep_pct'] ?? 0) . '%)';
            $badgeClass = 'warning text-dark';
        }
        // 2. Bullish Golden Cross in Oversold (< 25)
        elseif ($isCrossUp && ($curK <= 25.0 || $prevK <= 20.0)) {
            $signalType = 'GOLDEN_CROSS_OVERSOLD';
            $signalName = 'Stochastic GC in Oversold (%K ' . round($curK, 1) . ')';
            $badgeClass = 'success';
        }
        // 3. Regular Bullish Divergence (wajib %K sedang naik)
        else {
            $div = ($curK > $prevK) ? $stochService->detectDivergence($wCloses, $wK, 30) : ['type' => 'NONE'];
            if ($div['type'] === 'BULLISH_REGULAR') {
                $signalType = 'BULLISH_DIVERGENCE';
                $signalName = 'Bullish Divergence (%K ' . round($curK, 1) . ')';
                $badgeClass = 'primary';
            }
            // 4. Oversold Recovery (Cross > 20) — perketat di intraday & hindari whipsaw di bawah EMA20 turun
            elseif ($prevK <= 20.0 && $curK > 20.0 && $curK <= 45.0 && $curK > $curD && $curK > $prevK) {
                $emaFalling = ($ema20 !== null && $ema20Prev !== null && $close < $ema20 && $ema20 < $ema20Prev);
                $bounceQualityOk = !$isIntraday
                    || ($close > (float) $prevCandle['close'] && $closePosInBar >= 0.45 && (!$emaFalling || $rvol >= 1.1));
                if ($bounceQualityOk && (!$trendFilter || !$emaFalling || $rvol >= 1.15)) {
                    $signalType = 'OVERSOLD_BOUNCE';
                    $signalName = 'Stochastic Oversold Recovery (> 20)';
                    $badgeClass = 'info text-dark';
                }
            }
        }

        if ($signalType === null) {
            return null;
        }

        // Hitung ATR(14) & Stop Loss proporsional dengan ruang bernapas terhadap noise intraday/daily
        $atr14 = (float) ($atr14Series[$idx] ?? ($close * 0.02));
        if ($atr14 <= 0.0) {
            $atr14 = $close * 0.02;
        }

        $windowLow = $low;
        for ($k = max(0, $idx - 7); $k <= $idx; $k++) {
            $windowLow = min($windowLow, (float) $candles[$k]['low']);
        }
        $minSl = $close * ($isIntraday ? 0.935 : 0.920);
        $maxSl = $close * ($isIntraday ? 0.972 : 0.962);
        $rawSl = min($windowLow * 0.988, $close - (2.2 * $atr14));
        $stopLoss = round(max($minSl, min($maxSl, $rawSl)), 2);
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
            'k_at_signal' => round($curK, 2),
            'd_at_signal' => round($curD, 2),
            'signal_type' => $signalType,
            'signal_name' => $signalName,
            'badge_class' => $badgeClass,
        ];
    }

    /**
     * @param float[] $values
     * @return array<int, float|null>
     */
    private function calculateSmaSeries(array $values, int $period): array
    {
        $n = count($values);
        $out = array_fill(0, $n, null);
        if ($period <= 0 || $n < $period) {
            return $out;
        }
        $sum = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $sum += $values[$i];
            if ($i >= $period) {
                $sum -= $values[$i - $period];
            }
            if ($i >= $period - 1) {
                $out[$i] = $sum / $period;
            }
        }
        return $out;
    }

    /**
     * @param float[] $values
     * @return array<int, float|null>
     */
    private function calculateEmaSeries(array $values, int $period): array
    {
        $n = count($values);
        $out = array_fill(0, $n, null);
        if ($period <= 0 || $n < $period) {
            return $out;
        }
        $mult = 2.0 / ($period + 1.0);
        $ema = array_sum(array_slice($values, 0, $period)) / $period;
        $out[$period - 1] = $ema;
        for ($i = $period; $i < $n; $i++) {
            $ema = (($values[$i] - $ema) * $mult) + $ema;
            $out[$i] = $ema;
        }
        return $out;
    }

    /**
     * @param array<int, array<string, mixed>> $candles
     * @return float[]
     */
    private function calculateAtrSeries(array $candles, int $period = 14): array
    {
        $n = count($candles);
        $out = array_fill(0, $n, 0.0);
        if ($n === 0) {
            return $out;
        }
        $trs = [max(0.0, (float) $candles[0]['high'] - (float) $candles[0]['low'])];
        for ($i = 1; $i < $n; $i++) {
            $h = (float) $candles[$i]['high'];
            $l = (float) $candles[$i]['low'];
            $pc = (float) $candles[$i - 1]['close'];
            $trs[] = max($h - $l, abs($h - $pc), abs($l - $pc));
        }
        $rolling = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $rolling += $trs[$i];
            if ($i >= $period) {
                $rolling -= $trs[$i - $period];
                $out[$i] = $rolling / $period;
            } else {
                $out[$i] = $rolling / ($i + 1);
            }
        }
        return $out;
    }
}

