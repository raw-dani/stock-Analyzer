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
        $lookbackCandles = (int) ($options['lookbackCandles'] ?? 300);
        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $totalCostPct = $feePct + $slippagePct;
        $splitRatio = (float) ($options['splitRatio'] ?? 0.70);
        $trendFilter = (bool) ($options['trendFilter'] ?? false);
        $candleConfirmation = (bool) ($options['candleConfirmation'] ?? false);
        $tpModel = (string) ($options['tpModel'] ?? ($timeframe === self::TIMEFRAME_1D ? 'standard' : 'adaptive'));
        $maxHoldBars = max(0, (int) ($options['maxHoldBars'] ?? 0));

        // 1. Ambil Candle Berurutan Kronologis (ASC)
        $candles = $this->loadAscCandles((int) $stock->id, $timeframe, $lookbackCandles);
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

        $candles = $this->loadAscCandles((int) $stock->id, $timeframe, $lookbackCandles);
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

        // 2. Hitung Stochastic secara penuh di sepanjang bar
        $highs = array_map(fn ($c) => (float) $c['high'], $candles);
        $lows = array_map(fn ($c) => (float) $c['low'], $candles);
        $closes = array_map(fn ($c) => (float) $c['close'], $candles);

        $stochService = new StochasticService();
        $stoch = $stochService->calculateStochastic($highs, $lows, $closes, $periodK, $smoothK, $periodD);
        $kSeries = $stoch['k'];
        $dSeries = $stoch['d'];

        // 3. Scan sinyal historis bar demi bar (Strictly anti-lookahead)
        $allSignals = [];
        $splitIndex = (int) floor($totalBars * $splitRatio);
        $startBar = max($periodK + $smoothK + $periodD + 10, 25);

        for ($i = $startBar; $i < $totalBars; $i++) {
            $sliceCandles = array_slice($candles, 0, $i + 1);
            $sliceCloses = array_slice($closes, 0, $i + 1);
            $sliceK = array_slice($kSeries, 0, $i + 1);
            $sliceD = array_slice($dSeries, 0, $i + 1);

            $signal = $this->evaluateBarSignal(
                $stochService,
                $sliceCandles,
                $sliceCloses,
                $sliceK,
                $sliceD,
                $i,
                $timeframe,
                $trendFilter,
                $candleConfirmation,
                $tpModel
            );

            if ($signal === null) {
                continue;
            }

            // Evaluasi Forward Outcome (secara default menunggu sampai minimal TP1 atau SL)
            $evaluated = BacktestMetricsHelper::evaluateForwardOutcome($candles, $i, $signal, $totalCostPct, [
                'maxHoldBars' => $maxHoldBars,
            ]);
            $evaluated['split_type'] = ($i < $splitIndex) ? 'train' : 'test';
            $allSignals[] = $evaluated;

            // Beri jeda/cooling-off 3 bar agar tidak duplicate sinyal beruntun
            $i += 2;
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
                'timeframeLabel' => StochasticService::getTimeframes()[$timeframe] ?? "TF {$timeframe}",
                'periodK' => $periodK,
                'smoothK' => $smoothK,
                'periodD' => $periodD,
                'lookbackCandles' => $lookbackCandles,
                'totalBarsLoaded' => $totalBars,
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

        $volSlice = array_map(fn ($c) => (float) ($c['volume'] ?? 0), array_slice($candles, max(0, $idx - 20), 20));
        $avgVol20 = !empty($volSlice) ? max(1.0, array_sum($volSlice) / count($volSlice)) : 1.0;
        $rvol = ((float) ($curCandle['volume'] ?? 0)) / $avgVol20;

        // Filter Trend (Anti-Falling Knife)
        if ($trendFilter && $idx >= 35) {
            $recentCloses30 = array_slice($closes, $idx - 29, 30);
            $prevCloses30 = array_slice($closes, $idx - 34, 30);
            $sma30 = array_sum($recentCloses30) / 30;
            $sma30Prev = array_sum($prevCloses30) / 30;
            $isSma30Falling = $sma30 < $sma30Prev;

            // Tolak entry jika jatuh >6% di bawah SMA30 yang menurun, kecuali konfirmasi volume & candle kuat
            if ($close < ($sma30 * 0.94) && $isSma30Falling) {
                $hasStrongReversalVolume = ($rvol >= 1.1 && $closePosInBar >= 0.50 && $close > $open);
                if (!$hasStrongReversalVolume) {
                    return null;
                }
            }
        }

        // Filter Konfirmasi Candle
        if ($candleConfirmation) {
            $isBullishBody = ($close >= $open);
            $isReclaimPrev = ($close > (float) $prevCandle['close']);
            $hasStrongClose = ($closePosInBar >= 0.40);
            if ((!$isBullishBody && !$isReclaimPrev) || !$hasStrongClose) {
                return null;
            }
        }

        $signalType = null;
        $signalName = null;
        $badgeClass = 'success';

        $isCrossUp = ($prevK <= $prevD && $curK > $curD);

        // 1. Shakeout Low / Liquidity Sweep (Wyckoff Spring)
        $shakeout = $stochService->detectShakeoutLow($candles, $kSeries, $dSeries, 30);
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
            $div = ($curK > $prevK) ? $stochService->detectDivergence($closes, $kSeries, 30) : ['type' => 'NONE'];
            if ($div['type'] === 'BULLISH_REGULAR') {
                $signalType = 'BULLISH_DIVERGENCE';
                $signalName = 'Bullish Divergence (%K ' . round($curK, 1) . ')';
                $badgeClass = 'primary';
            }
            // 4. Oversold Recovery (Cross > 20)
            elseif ($prevK <= 20.0 && $curK > 20.0 && $curK > $curD) {
                $signalType = 'OVERSOLD_BOUNCE';
                $signalName = 'Stochastic Oversold Recovery (> 20)';
                $badgeClass = 'info text-dark';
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

        $windowLow = (float) $curCandle['low'];
        for ($k = max(0, $idx - 5); $k <= $idx; $k++) {
            $windowLow = min($windowLow, (float) $candles[$k]['low']);
        }
        $isIntraday = ($timeframe < self::TIMEFRAME_1D);
        $minSl = $close * ($isIntraday ? 0.950 : 0.935); // Maks risk 5.0% intraday / 6.5% daily
        $maxSl = $close * ($isIntraday ? 0.978 : 0.970); // Min ruang napas 2.2% intraday / 3.0% daily
        $rawSl = min($windowLow * 0.99, $close - (2.0 * $atr14));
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
     * Memuat candle terurut ASC (Kronologis).
     */
    private function loadAscCandles(int $stockId, int $tf, int $limit): array
    {
        if ($tf === self::TIMEFRAME_1D) {
            $prices = DailyPrice::find()
                ->where(['stock_id' => $stockId])
                ->orderBy(['date' => SORT_DESC])
                ->limit($limit)
                ->asArray()
                ->all();
            return array_reverse($prices);
        }

        try {
            $rows = IntradayPrice::find()
                ->where(['stock_id' => $stockId, 'timeframe' => '1h'])
                ->orderBy(['datetime' => SORT_DESC])
                ->limit($limit * 3)
                ->asArray()
                ->all();

            if (!empty($rows)) {
                $rows = array_reverse($rows);
                if ($tf === self::TIMEFRAME_2H) {
                    return $this->aggregate2H($rows);
                } elseif ($tf === self::TIMEFRAME_4H) {
                    return $this->aggregate4H($rows);
                }
                $out = [];
                foreach ($rows as $r) {
                    $out[] = [
                        'open' => (float) $r['open'],
                        'high' => (float) $r['high'],
                        'low' => (float) $r['low'],
                        'close' => (float) $r['close'],
                        'volume' => (int) $r['volume'],
                        'date' => $r['datetime'],
                    ];
                }
                return $out;
            }
        } catch (\Throwable $e) {
            // fallback daily
        }

        $daily = DailyPrice::find()
            ->where(['stock_id' => $stockId])
            ->orderBy(['date' => SORT_DESC])
            ->limit($limit)
            ->asArray()
            ->all();
        return array_reverse($daily);
    }

    private function aggregate2H(array $bars): array
    {
        $out = [];
        $chunks = array_chunk($bars, 2);
        foreach ($chunks as $c) {
            $out[] = [
                'open' => (float) $c[0]['open'],
                'high' => max(array_column($c, 'high')),
                'low' => min(array_column($c, 'low')),
                'close' => (float) end($c)['close'],
                'volume' => array_sum(array_column($c, 'volume')),
                'date' => end($c)['datetime'],
            ];
        }
        return $out;
    }

    private function aggregate4H(array $bars): array
    {
        $out = [];
        $chunks = array_chunk($bars, 4);
        foreach ($chunks as $c) {
            $out[] = [
                'open' => (float) $c[0]['open'],
                'high' => max(array_column($c, 'high')),
                'low' => min(array_column($c, 'low')),
                'close' => (float) end($c)['close'],
                'volume' => array_sum(array_column($c, 'volume')),
                'date' => end($c)['datetime'],
            ];
        }
        return $out;
    }
}

