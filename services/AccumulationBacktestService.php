<?php

declare(strict_types=1);

namespace app\services;

use app\models\DailyPrice;
use app\models\IntradayPrice;
use app\models\Stock;

/**
 * AccumulationBacktestService
 *
 * Mesin Walk-Forward Backtesting, TP Engine, & Live Trade Plan Kalibrasi untuk Volume & Accumulation Scanner:
 * - Walk-Forward Validation (70% In-Sample Train / 30% Out-of-Sample Test, zero lookahead)
 * - Menggunakan `BacktestMetricsHelper::calculateTpLevels()` + `evaluateForwardOutcome()` (Trailing BEP pasca TP1, tanpa potongan Time Exit 20 bar)
 * - Mendukung multi-timeframe (`1H / 2H / 4H / 1D`) dengan agregasi candle session-aware & filter tick datar
 * - Menghitung kuantil MFE empiris (`mfe_p35/p60/p80`) & kalibrasi live `TP1/TP2/TP3` (`calibrateLiveTpLevels`).
 */
final class AccumulationBacktestService
{
    public const TIMEFRAME_1H = 1;
    public const TIMEFRAME_2H = 2;
    public const TIMEFRAME_4H = 4;
    public const TIMEFRAME_1D = 24;

    public const PARAM_GRID = [
        'rvol'        => [1.3, 1.5, 2.0, 2.5],
        'cmf'         => [0.03, 0.08, 0.12],
        'persistence' => [2, 3, 5],
        'netBuyDays'  => [3, 5, 10],
        'obvSlope'    => [5, 10, 20],
        'window'      => [5, 10, 20],
    ];

    public static function getTimeframes(): array
    {
        return [
            self::TIMEFRAME_1D => '1D (Harian)',
            self::TIMEFRAME_4H => '4H (4 Jam)',
            self::TIMEFRAME_2H => '2H (2 Jam)',
            self::TIMEFRAME_1H => '1H (1 Jam)',
        ];
    }

    public static function getTimeframeLabel(int $tf): string
    {
        return match ($tf) {
            self::TIMEFRAME_1H => '1H',
            self::TIMEFRAME_2H => '2H',
            self::TIMEFRAME_4H => '4H',
            default            => '1D',
        };
    }

    /**
     * Muat candle teragregasi session-aware & bebas tick datar untuk analisis/backtest.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: bool} [candles, isFallback]
     */
    public function getAnalysisCandles(
        int $stockId,
        int $timeframe = self::TIMEFRAME_1D,
        int $lookback = 360,
        int $minRequired = 35
    ): array {
        if ($timeframe === self::TIMEFRAME_1D) {
            return [$this->loadDailyCandles($stockId, max($lookback, 180)), false];
        }

        try {
            $per = match ($timeframe) {
                self::TIMEFRAME_4H => 4,
                self::TIMEFRAME_2H => 2,
                default            => 1,
            };
            $fetchLimit = max($lookback * ($per + 1), 240);
            $rows = IntradayPrice::find()
                ->where(['stock_id' => $stockId, 'timeframe' => IntradayPrice::TF_1H])
                ->orderBy(['datetime' => SORT_DESC])
                ->limit($fetchLimit)
                ->asArray()
                ->all();

            if (count($rows) >= 20) {
                $base      = [];
                $seenDates = [];
                foreach (array_reverse($rows) as $p) {
                    $dt = (string) ($p['datetime'] ?? '');
                    if ($dt === '' || isset($seenDates[$dt])) {
                        continue;
                    }
                    $o = (float) $p['open'];
                    $h = (float) $p['high'];
                    $l = (float) $p['low'];
                    $c = (float) $p['close'];
                    $v = (int) $p['volume'];
                    if ($o <= 0.0 || $h <= 0.0 || $l <= 0.0 || $c <= 0.0) {
                        continue;
                    }
                    if ($o === $h && $h === $l && $l === $c && $v <= 0) {
                        continue;
                    }
                    $seenDates[$dt] = true;
                    $base[] = [
                        'open'        => $o,
                        'high'        => $h,
                        'low'         => $l,
                        'close'       => $c,
                        'volume'      => $v,
                        'buy_volume'  => $c >= $o ? (float) $v : 0.0,
                        'sell_volume' => $c < $o ? (float) $v : 0.0,
                        'date'        => $dt,
                    ];
                }
                $candles = self::aggregateSessionCandles($base, $per);
                if (count($candles) >= $minRequired) {
                    return [array_slice($candles, -$lookback), false];
                }
            }
        } catch (\Throwable $e) {
            // fallback ke Daily
        }

        return [$this->loadDailyCandles($stockId, max($lookback, 180)), true];
    }

    /**
     * Agregasi candle intraday berbasis sesi harian (mencegah penggabungan lintas hari).
     *
     * @param array<int, array<string, mixed>> $base
     * @return array<int, array<string, mixed>>
     */
    public static function aggregateSessionCandles(array $base, int $per): array
    {
        if ($per <= 1 || empty($base)) {
            return $base;
        }

        $byDay = [];
        foreach ($base as $row) {
            $dayKey = substr((string) ($row['date'] ?? ''), 0, 10);
            $byDay[$dayKey][] = $row;
        }

        $out = [];
        foreach ($byDay as $dayRows) {
            $chunks = array_chunk($dayRows, $per);
            foreach ($chunks as $chunk) {
                $first  = $chunk[0];
                $last   = end($chunk);
                $high   = -PHP_FLOAT_MAX;
                $low    = PHP_FLOAT_MAX;
                $vol    = 0;
                $buyV   = 0.0;
                $sellV  = 0.0;
                foreach ($chunk as $b) {
                    $high  = max($high, (float) $b['high']);
                    $low   = min($low, (float) $b['low']);
                    $vol  += (int) $b['volume'];
                    $buyV += (float) ($b['buy_volume'] ?? 0.0);
                    $sellV += (float) ($b['sell_volume'] ?? 0.0);
                }
                $out[] = [
                    'open'        => (float) $first['open'],
                    'high'        => $high,
                    'low'         => $low,
                    'close'       => (float) $last['close'],
                    'volume'      => $vol,
                    'buy_volume'  => $buyV,
                    'sell_volume' => $sellV,
                    'date'        => (string) $last['date'],
                ];
            }
        }

        return $out;
    }

    /**
     * Jalankan backtest Walk-Forward spesifik 1 saham (untuk Learning, Trial Audit & UI Per-Saham).
     *
     * @return array<string, mixed>
     */
    public function runStockBacktest(Stock $stock, array $options = []): array
    {
        $timeframe       = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $rvolThresh      = (float) ($options['rvolThreshold'] ?? ($options['rvolThresh'] ?? 1.5));
        $cmfThresh       = (float) ($options['cmfThreshold'] ?? ($options['cmfThresh'] ?? 0.05));
        $persistence     = max(1, (int) ($options['persistenceDays'] ?? ($options['persistence'] ?? 2)));
        $netBuyLb        = max(2, (int) ($options['netBuyLookback'] ?? ($options['netBuyDays'] ?? 5)));
        $obvPeriod       = max(3, (int) ($options['obvSlopePeriod'] ?? ($options['obvSlope'] ?? 10)));
        $accWindow       = max(3, (int) ($options['accWindow'] ?? 10));
        $maxRangePct     = (float) ($options['maxRangePct'] ?? 28.0);
        $lookbackCandles = max(60, (int) ($options['lookbackCandles'] ?? 300));
        $feePct          = (float) ($options['feePct'] ?? 0.30);
        $slippagePct     = (float) ($options['slippagePct'] ?? 0.10);
        $totalCostPct    = $feePct + $slippagePct;
        $splitRatio      = (float) ($options['splitRatio'] ?? 0.70);
        $trendFilter     = (bool) ($options['trendFilter'] ?? true);
        $tpModel         = (string) ($options['tpModel'] ?? 'balanced');
        if (!in_array($tpModel, BacktestMetricsHelper::getTpModelNames(), true)) {
            $tpModel = 'balanced';
        }
        $maxHoldBars = max(0, (int) ($options['maxHoldBars'] ?? 0));

        $warmUp = 65;
        if (!empty($options['candles']) && is_array($options['candles'])) {
            $candles = array_slice($options['candles'], -($lookbackCandles + $warmUp));
            $approx  = (bool) ($options['approximated'] ?? false);
        } else {
            [$candles, $approx] = $this->getAnalysisCandles(
                (int) $stock->id,
                $timeframe,
                $lookbackCandles + $warmUp,
                40
            );
        }

        $totalBars = count($candles);
        if ($totalBars < 35) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} tidak mencukupi untuk backtest Akumulasi (tersedia {$totalBars} bar).",
                'stock'   => $stock,
            ];
        }

        $preprocessed = (!empty($options['preprocessed']) && is_array($options['preprocessed']))
            ? $options['preprocessed']
            : $this->preprocessBars($candles);

        return $this->evaluateStockFromPreprocessed($stock, $candles, $preprocessed, [
            'timeframe'       => $timeframe,
            'approximated'    => $approx,
            'rvolThresh'      => $rvolThresh,
            'cmfThresh'       => $cmfThresh,
            'persistence'     => $persistence,
            'netBuyLb'        => $netBuyLb,
            'obvPeriod'       => $obvPeriod,
            'accWindow'       => $accWindow,
            'maxRangePct'     => $maxRangePct,
            'lookbackCandles' => $lookbackCandles,
            'feePct'          => $feePct,
            'slippagePct'     => $slippagePct,
            'totalCostPct'    => $totalCostPct,
            'splitRatio'      => $splitRatio,
            'trendFilter'     => $trendFilter,
            'tpModel'         => $tpModel,
            'maxHoldBars'     => $maxHoldBars,
        ]);
    }

    /**
     * Evaluasi Walk-Forward dari data yang sudah diprecompute dalam O(N).
     *
     * @return array<string, mixed>
     */
    public function evaluateStockFromPreprocessed(
        Stock $stock,
        array $candles,
        array $p,
        array $options
    ): array {
        $totalBars       = count($candles);
        $lookbackCandles = (int) ($options['lookbackCandles'] ?? 300);
        $evalStart       = max(25, $totalBars - $lookbackCandles);
        $evalBars        = max(1, $totalBars - $evalStart);
        $splitRatio      = (float) ($options['splitRatio'] ?? 0.70);
        $splitIdx        = $evalStart + (int) floor($evalBars * $splitRatio);

        $rvolThresh   = (float) ($options['rvolThresh'] ?? 1.5);
        $cmfThresh    = (float) ($options['cmfThresh'] ?? 0.05);
        $persistence  = (int) ($options['persistence'] ?? 2);
        $netBuyLb     = (int) ($options['netBuyLb'] ?? 5);
        $obvPeriod    = (int) ($options['obvPeriod'] ?? 10);
        $accWindow    = (int) ($options['accWindow'] ?? 10);
        $maxRangePct  = (float) ($options['maxRangePct'] ?? 28.0);
        $trendFilter  = (bool) ($options['trendFilter'] ?? true);
        $tpModel      = (string) ($options['tpModel'] ?? 'balanced');
        $totalCostPct = (float) ($options['totalCostPct'] ?? 0.40);
        $maxHoldBars  = (int) ($options['maxHoldBars'] ?? 0);

        $trainSignals  = [];
        $testSignals   = [];
        $allSignals    = [];
        $lastSignalIdx = -999;

        for ($i = $evalStart; $i < $totalBars - 2; $i++) {
            if (($i - $lastSignalIdx) < 3) {
                continue;
            }
            if (!$this->evaluateSignalFast($p, $i, $rvolThresh, $cmfThresh, $persistence, $netBuyLb, $obvPeriod, $accWindow, $maxRangePct, $trendFilter)) {
                continue;
            }

            $entry = (float) $p['closes'][$i];
            if ($entry <= 0.0) {
                continue;
            }

            $recentLows = array_slice($p['lows'], max(0, $i - 4), 5);
            $swingLow5  = !empty($recentLows) ? min($recentLows) : ($entry * 0.96);
            $atr        = (float) ($p['atr'][$i] ?? ($entry * 0.02));
            $stopLoss   = round($swingLow5 - max($atr * 0.45, $entry * 0.008), 2);
            if ($stopLoss >= ($entry * 0.985) || $stopLoss <= 0.0) {
                $stopLoss = round($entry * 0.97, 2);
            } elseif ((($entry - $stopLoss) / $entry) > 0.09) {
                $stopLoss = round($entry * 0.92, 2);
            }

            $tpLevels  = BacktestMetricsHelper::calculateTpLevels($entry, $stopLoss, $atr, $tpModel);
            $splitType = ($i < $splitIdx) ? 'train' : 'test';

            $sigRecord = [
                'date'         => (string) ($candles[$i]['date'] ?? ''),
                'symbol'       => $stock->symbol,
                'split_type'   => $splitType,
                'signal_name'  => 'Akumulasi RVOL+CMF',
                'badge_class'  => 'primary',
                'rvol'         => round((float) ($p['rvol'][$i] ?? 1.0), 2),
                'cmf'          => round((float) ($p['cmf'][$i] ?? 0.0), 2),
                'entry_price'  => $entry,
                'stop_loss'    => $stopLoss,
                'target_tp1'   => $tpLevels['tp1'],
                'target_tp2'   => $tpLevels['tp2'],
                'target_tp3'   => $tpLevels['tp3'],
                'tp1_gain_pct' => $tpLevels['tp1_pct'],
                'tp2_gain_pct' => $tpLevels['tp2_pct'],
            ];

            $evaluated = BacktestMetricsHelper::evaluateForwardOutcome(
                $candles,
                $i,
                $sigRecord,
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

        $timeframe = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);

        return [
            'success'      => true,
            'stock'        => $stock,
            'params'       => [
                'timeframe'       => $timeframe,
                'timeframeLabel'  => self::getTimeframeLabel($timeframe),
                'approximated'    => (bool) ($options['approximated'] ?? false),
                'rvolThreshold'   => $rvolThresh,
                'cmfThreshold'    => $cmfThresh,
                'persistenceDays' => $persistence,
                'netBuyLookback'  => $netBuyLb,
                'obvSlopePeriod'  => $obvPeriod,
                'accWindow'       => $accWindow,
                'setupLabel'      => sprintf('Acc(R>=%.1fx, CMF>=%.2f, %dd)', $rvolThresh, $cmfThresh, $persistence),
                'lookbackCandles' => $lookbackCandles,
                'evalBarsCount'   => $evalBars,
                'totalBarsLoaded' => $totalBars,
                'lastBarDate'     => (string) ($candles[$totalBars - 1]['date'] ?? ''),
                'feePct'          => (float) ($options['feePct'] ?? 0.30),
                'slippagePct'     => (float) ($options['slippagePct'] ?? 0.10),
                'totalCostPct'    => $totalCostPct,
                'splitRatio'      => $splitRatio,
                'trendFilter'     => $trendFilter,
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

    /**
     * Hitung Rencana Trading Live Terkalibrasi (TP1/TP2/TP3 MFE + 6-Point Checklist + Quick Rebound +3%)
     * untuk satu saham pada halaman Scanner Backtest & Learning.
     *
     * @return array<string, mixed>|null
     */
    public function analyzeStockLivePlan(
        Stock $stock,
        int $timeframe = self::TIMEFRAME_1D,
        array $options = []
    ): ?array {
        [$candles, $isFallback] = $this->getAnalysisCandles((int) $stock->id, $timeframe, 180, 25);
        $n = count($candles);
        if ($n < 20) {
            return null;
        }

        $p     = $this->preprocessBars($candles);
        $idx   = $n - 1;
        $prev  = max(0, $idx - 1);
        $close = (float) $p['closes'][$idx];
        $prevC = (float) $p['closes'][$prev];
        $chg   = $prevC > 0.0 ? round((($close - $prevC) / $prevC) * 100, 2) : 0.0;

        $rvol       = round((float) ($p['rvol'][$idx] ?? 1.0), 2);
        $cmf        = round((float) ($p['cmf'][$idx] ?? 0.0), 2);
        $consecBuy  = (int) ($p['consecBuy'][$idx] ?? 0);
        $obvSlopeOk = ($idx >= 10) && ($p['obv'][$idx] > $p['obv'][$idx - 10]);
        $totVol     = (float) $p['buyVolumes'][$idx] + (float) $p['sellVolumes'][$idx];
        $buyRatio   = $totVol > 0.0 ? round(((float) $p['buyVolumes'][$idx] / $totVol) * 100, 1) : 50.0;

        $ema20    = $p['ema20'][$idx] ?? null;
        $ma50     = $p['ma50'][$idx] ?? null;
        $isAboveEma20 = ($ema20 !== null) ? ($close >= $ema20) : true;
        $isAboveMa50  = ($ma50 !== null) ? ($close >= $ma50) : true;
        $atr      = (float) ($p['atr'][$idx] ?? ($close * 0.02));
        $atrPct   = $close > 0.0 ? round(($atr / $close) * 100, 2) : 0.0;

        $recentLows = array_slice($p['lows'], max(0, $idx - 9), 10);
        $swingLow10 = !empty($recentLows) ? min($recentLows) : ($close * 0.95);
        $stopLoss   = round($swingLow10 - max($atr * 0.45, $close * 0.008), 2);
        if ($stopLoss >= ($close * 0.985) || $stopLoss <= 0.0) {
            $stopLoss = round($close * 0.97, 2);
        } elseif ((($close - $stopLoss) / max(0.01, $close)) > 0.09) {
            $stopLoss = round($close * 0.92, 2);
        }
        $risk        = max(0.01, $close - $stopLoss);
        $stopLossPct = round(($risk / max(0.01, $close)) * 100, 2);

        $tpModel       = isset($options['tpModel']) && $options['tpModel'] !== '' ? (string) $options['tpModel'] : 'balanced';
        $learnedTpMeta = is_array($options['learnedTpMeta'] ?? null) ? $options['learnedTpMeta'] : [];
        $cal           = BacktestMetricsHelper::calibrateLiveTpLevels($close, $stopLoss, $atr, $tpModel, $learnedTpMeta);
        $rr            = round(($cal['tp1'] - $close) / $risk, 2);

        $high20               = max(array_slice($p['highs'], max(0, $idx - 19), 20));
        $roomToResistancePct  = $close > 0.0 ? round((($high20 - $close) / $close) * 100, 2) : 0.0;
        $isQuickRebound       = false;
        $quickScore           = 60;
        if ($rvol >= 1.3) {
            $quickScore += 10;
        }
        if ($cmf >= 0.05) {
            $quickScore += 10;
        }
        if ($buyRatio >= 60.0) {
            $quickScore += 10;
        }
        if ($roomToResistancePct >= 3.0) {
            $quickScore += 9;
        }
        $quickScore = min(99, $quickScore);
        if (($rvol >= 1.2 || $buyRatio >= 60.0) && $roomToResistancePct >= 2.5 && $quickScore >= 75) {
            $isQuickRebound = true;
        }

        $checklist = [
            [
                'title' => 'Lonjakan Volume Relatif (RVOL)',
                'pass'  => ($rvol >= 1.2),
                'desc'  => sprintf('RVOL saat ini %.2fx rata-rata 20 bar.', $rvol),
            ],
            [
                'title' => 'Arus Dana Institusi (CMF 20-bar > 0)',
                'pass'  => ($cmf > 0.0),
                'desc'  => sprintf('Chaikin Money Flow: %+.2f.', $cmf),
            ],
            [
                'title' => 'Dominasi Buyer (Buy Ratio >= 60%)',
                'pass'  => ($buyRatio >= 60.0),
                'desc'  => sprintf('Tekanan beli harian %.1f%% (%d hari akumulasi berturut).', $buyRatio, $consecBuy),
            ],
            [
                'title' => 'Tren OBV Positif (10-bar)',
                'pass'  => $obvSlopeOk,
                'desc'  => $obvSlopeOk ? 'On-Balance Volume menanjak konfirmasi akumulasi.' : 'OBV belum mencetak puncak baru 10-bar.',
            ],
            [
                'title' => 'Konteks Tren (EMA20 / MA50)',
                'pass'  => ($isAboveEma20 || $isAboveMa50),
                'desc'  => ($isAboveEma20 && $isAboveMa50) ? 'Harga di atas EMA20 & MA50.' : 'Perhatikan resistance EMA20/MA50.',
            ],
            [
                'title' => 'Risk / Reward Minimal 1 : 1.5',
                'pass'  => ($rr >= 1.5),
                'desc'  => sprintf('R:R 1 : %.2f (%s).', $rr, $cal['tp_source']),
            ],
        ];

        return [
            'stock_id'               => (int) $stock->id,
            'symbol'                 => $stock->symbol,
            'timeframe'              => $timeframe,
            'is_fallback_tf'         => $isFallback,
            'last_date'              => (string) $candles[$idx]['date'],
            'current_price'          => $close,
            'change_pct'             => $chg,
            'rvol'                   => $rvol,
            'cmf'                    => $cmf,
            'consecutive_buy_days'   => $consecBuy,
            'buy_ratio_pct'          => $buyRatio,
            'obv_slope_ok'           => $obvSlopeOk,
            'ema20'                  => $ema20 !== null ? round($ema20, 2) : null,
            'ma50'                   => $ma50 !== null ? round($ma50, 2) : null,
            'is_above_ema20'         => $isAboveEma20,
            'is_above_ma50'          => $isAboveMa50,
            'atr'                    => round($atr, 2),
            'atr_pct'                => $atrPct,
            'is_quick_rebound'       => $isQuickRebound,
            'quick_rebound_score'    => $quickScore,
            'room_to_resistance_pct' => $roomToResistancePct,
            'entry_price'            => $close,
            'stop_loss'              => $stopLoss,
            'stop_loss_pct'          => $stopLossPct,
            'target_1'               => $cal['tp1'],
            'target_1_pct'           => $cal['tp1_pct'],
            'target_2'               => $cal['tp2'],
            'target_2_pct'           => $cal['tp2_pct'],
            'target_3'               => $cal['tp3'],
            'target_3_pct'           => $cal['tp3_pct'],
            'tp_calibrated'          => $cal['tp_calibrated'],
            'tp_source'              => $cal['tp_source'],
            'rr_ratio'               => $rr,
            'checklist'              => $checklist,
        ];
    }

    /**
     * Portofolio / Multi-Saham Backtest (dipertahankan & ditingkatkan dengan TP Engine + Trailing BEP + MFE).
     */
    public function runBacktest(array $options = []): array
    {
        $symbol       = !empty($options['symbol']) ? strtoupper(trim((string) $options['symbol'])) : null;
        $exchange     = !empty($options['exchange']) ? trim((string) $options['exchange']) : null;
        $timeframe    = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $rvolThresh   = (float) ($options['rvolThreshold'] ?? 2.0);
        $cmfThresh    = (float) ($options['cmfThreshold'] ?? 0.10);
        $persistence  = (int) ($options['persistenceDays'] ?? 3);
        $netBuyLb     = (int) ($options['netBuyLookback'] ?? 5);
        $obvPeriod    = (int) ($options['obvSlopePeriod'] ?? 10);
        $accWindow    = (int) ($options['accWindow'] ?? 10);
        $maxRangePct  = (float) ($options['maxRangePct'] ?? 25.0);
        $feePct       = (float) ($options['feePct'] ?? 0.30);
        $slippagePct  = (float) ($options['slippagePct'] ?? 0.10);
        $totalCostPct = $feePct + $slippagePct;
        $splitRatio   = (float) ($options['splitRatio'] ?? 0.70);
        $maxStocks    = (int) ($options['maxStocks'] ?? 30);
        $tpModel      = (string) ($options['tpModel'] ?? 'balanced');
        $trendFilter  = (bool) ($options['trendFilter'] ?? true);

        $stockQuery = Stock::find()->where(['active' => true]);
        if ($symbol !== null) {
            $stockQuery->andWhere(['symbol' => $symbol]);
        }
        if ($exchange !== null) {
            $stockQuery->andWhere(['exchange' => $exchange]);
        }
        $stocks = $stockQuery->limit($maxStocks)->all();

        $allTrainSignals = [];
        $allTestSignals  = [];

        foreach ($stocks as $stk) {
            [$bars, ] = $this->getAnalysisCandles((int) $stk->id, $timeframe, 400, 40);
            $totalBars = count($bars);
            if ($totalBars < 45) {
                continue;
            }
            $splitIndex = (int) floor($totalBars * $splitRatio);
            $processed  = $this->preprocessBars($bars);

            for ($i = 25; $i <= $totalBars - 3; $i++) {
                if (!$this->evaluateSignalFast($processed, $i, $rvolThresh, $cmfThresh, $persistence, $netBuyLb, $obvPeriod, $accWindow, $maxRangePct, $trendFilter)) {
                    continue;
                }

                $entry = (float) $processed['closes'][$i];
                if ($entry <= 0.0) {
                    continue;
                }
                $recentLows = array_slice($processed['lows'], max(0, $i - 4), 5);
                $swingLow5  = !empty($recentLows) ? min($recentLows) : ($entry * 0.96);
                $atr        = (float) ($processed['atr'][$i] ?? ($entry * 0.02));
                $stopLoss   = round($swingLow5 - max($atr * 0.45, $entry * 0.008), 2);
                if ($stopLoss >= ($entry * 0.985) || $stopLoss <= 0.0) {
                    $stopLoss = round($entry * 0.97, 2);
                } elseif ((($entry - $stopLoss) / $entry) > 0.09) {
                    $stopLoss = round($entry * 0.92, 2);
                }
                $tpLevels = BacktestMetricsHelper::calculateTpLevels($entry, $stopLoss, $atr, $tpModel);

                $fwd = BacktestMetricsHelper::evaluateForwardOutcome(
                    $bars,
                    $i,
                    [
                        'symbol'       => $stk->symbol,
                        'date'         => (string) $bars[$i]['date'],
                        'entryPrice'   => $entry,
                        'entry_price'  => $entry,
                        'stop_loss'    => $stopLoss,
                        'target_tp1'   => $tpLevels['tp1'],
                        'target_tp2'   => $tpLevels['tp2'],
                        'target_tp3'   => $tpLevels['tp3'],
                        'tp1_gain_pct' => $tpLevels['tp1_pct'],
                        'tp2_gain_pct' => $tpLevels['tp2_pct'],
                    ],
                    $totalCostPct,
                    ['maxHoldBars' => 0]
                );

                // Tambahkan alias field legacy agar kompatibel dengan tampilan & caller lama
                $fwd['ret3d']    = $fwd['forward_returns']['ret_3d'] ?? 0.0;
                $fwd['netRet3d'] = $fwd['net_returns']['net_3d'] ?? ($fwd['trade_net_ret'] ?? 0.0);
                $fwd['ret5d']    = $fwd['forward_returns']['ret_5d'] ?? 0.0;
                $fwd['netRet5d'] = $fwd['net_returns']['net_5d'] ?? ($fwd['trade_net_ret'] ?? 0.0);
                $fwd['ret10d']   = $fwd['forward_returns']['ret_10d'] ?? 0.0;
                $fwd['netRet10d'] = $fwd['net_returns']['net_10d'] ?? ($fwd['trade_net_ret'] ?? 0.0);
                $fwd['mae']      = $fwd['mae_pct'];
                $fwd['mfe']      = $fwd['mfe_pct'];
                $fwd['win3d']    = (bool) ($fwd['is_positive']['win_3d'] ?? false);
                $fwd['win5d']    = (bool) ($fwd['is_positive']['win_5d'] ?? false);
                $fwd['win10d']   = (bool) ($fwd['is_positive']['win_10d'] ?? ($fwd['trade_net_ret'] > 0));

                if ($i < $splitIndex) {
                    $allTrainSignals[] = $fwd;
                } else {
                    $allTestSignals[] = $fwd;
                }

                $i += 2;
            }
        }

        $trainMetrics    = $this->aggregatePortfolioMetrics($allTrainSignals);
        $testMetrics     = $this->aggregatePortfolioMetrics($allTestSignals);
        $combinedMetrics = $this->aggregatePortfolioMetrics(array_merge($allTrainSignals, $allTestSignals));

        return [
            'params'       => [
                'timeframe'       => $timeframe,
                'rvolThreshold'   => $rvolThresh,
                'cmfThreshold'    => $cmfThresh,
                'persistenceDays' => $persistence,
                'netBuyLookback'  => $netBuyLb,
                'obvSlopePeriod'  => $obvPeriod,
                'accWindow'       => $accWindow,
                'feePct'          => $feePct,
                'slippagePct'     => $slippagePct,
                'totalCostPct'    => $totalCostPct,
                'splitRatio'      => $splitRatio,
                'symbol'          => $symbol,
                'tpModel'         => $tpModel,
                'trendFilter'     => $trendFilter,
                'stocksTested'    => count($stocks),
            ],
            'train'        => $trainMetrics,
            'test'         => $testMetrics,
            'combined'     => $combinedMetrics,
            'sampleTrades' => array_slice(array_reverse($allTestSignals), 0, 30),
        ];
    }

    /**
     * Multi-parameter benchmark comparison untuk tabel perbandingan konfigurasi.
     */
    public function runParameterComparison(array $options = []): array
    {
        $symbol      = !empty($options['symbol']) ? strtoupper(trim((string) $options['symbol'])) : null;
        $exchange    = !empty($options['exchange']) ? trim((string) $options['exchange']) : null;
        $timeframe   = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $maxStocks   = (int) ($options['maxStocks'] ?? 15);
        $feePct      = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $splitRatio  = (float) ($options['splitRatio'] ?? 0.70);
        $maxRangePct = (float) ($options['maxRangePct'] ?? 25.0);
        $tpModel     = (string) ($options['tpModel'] ?? 'balanced');
        $trendFilter = (bool) ($options['trendFilter'] ?? true);

        $testVariations = [
            ['name' => 'Konservatif (Tinggi Filter)', 'rvol' => 2.5, 'cmf' => 0.15, 'pers' => 5, 'netBuy' => 10, 'obv' => 10, 'win' => 15],
            ['name' => 'Standar Akumulasi',           'rvol' => 2.0, 'cmf' => 0.10, 'pers' => 3, 'netBuy' => 5,  'obv' => 10, 'win' => 10],
            ['name' => 'Early Entry (Sensitif)',       'rvol' => 1.5, 'cmf' => 0.05, 'pers' => 3, 'netBuy' => 3,  'obv' => 5,  'win' => 5],
            ['name' => 'Ultra Breakout (Surge)',       'rvol' => 3.0, 'cmf' => 0.20, 'pers' => 5, 'netBuy' => 5,  'obv' => 5,  'win' => 10],
            ['name' => 'Deep Persistent Base',         'rvol' => 1.8, 'cmf' => 0.08, 'pers' => 10, 'netBuy' => 20, 'obv' => 20, 'win' => 20],
        ];

        $comparisonResults = [];
        foreach ($testVariations as $var) {
            $res = $this->runBacktest([
                'symbol'          => $symbol,
                'exchange'        => $exchange,
                'timeframe'       => $timeframe,
                'rvolThreshold'   => $var['rvol'],
                'cmfThreshold'    => $var['cmf'],
                'persistenceDays' => $var['pers'],
                'netBuyLookback'  => $var['netBuy'],
                'obvSlopePeriod'  => $var['obv'],
                'accWindow'       => $var['win'],
                'maxRangePct'     => $maxRangePct,
                'feePct'          => $feePct,
                'slippagePct'     => $slippagePct,
                'splitRatio'      => $splitRatio,
                'maxStocks'       => $maxStocks,
                'tpModel'         => $tpModel,
                'trendFilter'     => $trendFilter,
            ]);

            $comparisonResults[] = [
                'name'           => $var['name'],
                'config'         => $var,
                'trainCount'     => $res['train']['totalSignals'],
                'testCount'      => $res['test']['totalSignals'],
                'winRate5d'      => $res['test']['winRate5d'],
                'avgNetReturn5d' => $res['test']['avgNetReturn5d'],
                'winRate10d'     => $res['test']['winRate10d'],
                'avgNetReturn10d'=> $res['test']['avgNetReturn10d'],
                'tp1HitRate'     => $res['test']['tp1_hit_rate'] ?? 0.0,
                'mfeP60'         => $res['test']['mfe_p60'] ?? 0.0,
                'avgMae'         => $res['test']['avgMae'],
                'avgMfe'         => $res['test']['avgMfe'],
                'profitFactor'   => $res['test']['profit_factor'] ?? $res['test']['profitFactor10d'],
            ];
        }

        return $comparisonResults;
    }

    /**
     * Precompute seluruh seri RVOL, CMF, Consecutive Buy, OBV, EMA20, MA50 & ATR dalam O(N).
     */
    public function preprocessBars(array $bars): array
    {
        $n          = count($bars);
        $closes     = [];
        $opens      = [];
        $highs      = [];
        $lows       = [];
        $volumes    = [];
        $buyVolumes = [];
        $sellVolumes= [];

        foreach ($bars as $b) {
            $c = (float) $b['close'];
            $o = (float) $b['open'];
            $h = (float) $b['high'];
            $l = (float) $b['low'];
            $v = (float) $b['volume'];

            $bv = isset($b['buy_volume']) && $b['buy_volume'] !== null ? (float) $b['buy_volume'] : ($c >= $o ? $v : 0.0);
            $sv = isset($b['sell_volume']) && $b['sell_volume'] !== null ? (float) $b['sell_volume'] : ($c < $o ? $v : 0.0);

            $closes[]      = $c;
            $opens[]       = $o;
            $highs[]       = $h;
            $lows[]        = $l;
            $volumes[]     = $v;
            $buyVolumes[]  = $bv;
            $sellVolumes[] = $sv;
        }

        $obv          = array_fill(0, $n, 0.0);
        $rvol         = array_fill(0, $n, 1.0);
        $cmf          = array_fill(0, $n, 0.0);
        $consecBuy    = array_fill(0, $n, 0);
        $buyPrefix    = array_fill(0, $n, 0);
        $ema20        = array_fill(0, $n, null);
        $ma50         = array_fill(0, $n, null);
        $atr          = array_fill(0, $n, 0.0);

        $volSum    = 0.0;
        $mfvValues = array_fill(0, $n, 0.0);
        $mfvSum    = 0.0;
        $ma50Sum   = 0.0;
        $trQueue   = [];
        $trSum     = 0.0;
        $emaSeed   = 0.0;
        $kEma      = 2.0 / 21.0;

        for ($i = 0; $i < $n; $i++) {
            $c = $closes[$i];
            $h = $highs[$i];
            $l = $lows[$i];
            $v = $volumes[$i];

            if ($i > 0) {
                if ($c > $closes[$i - 1]) {
                    $obv[$i] = $obv[$i - 1] + $v;
                } elseif ($c < $closes[$i - 1]) {
                    $obv[$i] = $obv[$i - 1] - $v;
                } else {
                    $obv[$i] = $obv[$i - 1];
                }
            }

            // Rolling RVOL 20-bar (strictly using prior bars when computing avgVol20)
            $volSum += $v;
            if ($i >= 20) {
                $volSum -= $volumes[$i - 20];
            }
            $prevAvg = ($i >= 20) ? max(1.0, ($volSum - $v + $volumes[$i - 20]) / 20.0) : max(1.0, $volSum / max(1, $i + 1));
            $rvol[$i] = $prevAvg > 0.0 ? ($v / $prevAvg) : 1.0;

            // Rolling CMF 20-bar
            $range = $h - $l;
            $mfvValues[$i] = $range > 0.0 ? ((($c - $l) - ($h - $c)) / $range) * $v : 0.0;
            $mfvSum += $mfvValues[$i];
            if ($i >= 20) {
                $mfvSum -= $mfvValues[$i - 20];
            }
            $cmf[$i] = $volSum > 0.0 ? ($mfvSum / $volSum) : 0.0;

            // Consecutive net buy days & cumulative net buy count prefix
            $isNetBuy = $buyVolumes[$i] > $sellVolumes[$i];
            $consecBuy[$i] = $isNetBuy ? (($i > 0 ? $consecBuy[$i - 1] : 0) + 1) : 0;
            $buyPrefix[$i] = ($i > 0 ? $buyPrefix[$i - 1] : 0) + ($isNetBuy ? 1 : 0);

            // Rolling MA50
            $ma50Sum += $c;
            if ($i >= 50) {
                $ma50Sum -= $closes[$i - 50];
            }
            if ($i >= 49) {
                $ma50[$i] = $ma50Sum / 50.0;
            }

            // Rolling EMA20
            if ($i < 20) {
                $emaSeed += $c;
                if ($i === 19) {
                    $ema20[$i] = $emaSeed / 20.0;
                }
            } else {
                $ema20[$i] = (($c - (float) $ema20[$i - 1]) * $kEma) + (float) $ema20[$i - 1];
            }

            // Rolling ATR14
            if ($i > 0) {
                $tr = max($h - $l, abs($h - $closes[$i - 1]), abs($l - $closes[$i - 1]));
                $trQueue[] = $tr;
                $trSum += $tr;
                if (count($trQueue) > 14) {
                    $trSum -= array_shift($trQueue);
                }
                $atr[$i] = $trSum / count($trQueue);
            }
        }

        return [
            'bars'        => $bars,
            'closes'      => $closes,
            'opens'       => $opens,
            'highs'       => $highs,
            'lows'        => $lows,
            'volumes'     => $volumes,
            'buyVolumes'  => $buyVolumes,
            'sellVolumes' => $sellVolumes,
            'obv'         => $obv,
            'rvol'        => $rvol,
            'cmf'         => $cmf,
            'consecBuy'   => $consecBuy,
            'buyPrefix'   => $buyPrefix,
            'ema20'       => $ema20,
            'ma50'        => $ma50,
            'atr'         => $atr,
        ];
    }

    private function evaluateSignalFast(
        array $p,
        int $idx,
        float $rvolThresh,
        float $cmfThresh,
        int $persistence,
        int $netBuyLb,
        int $obvPeriod,
        int $accWindow,
        float $maxRangePct,
        bool $trendFilter
    ): bool {
        if ((float) ($p['rvol'][$idx] ?? 0.0) < $rvolThresh) {
            return false;
        }
        if ((float) ($p['cmf'][$idx] ?? 0.0) < $cmfThresh) {
            return false;
        }
        if ((int) ($p['consecBuy'][$idx] ?? 0) < $persistence) {
            return false;
        }

        $startLb     = max(0, $idx - $netBuyLb + 1);
        $prevPrefix  = $startLb > 0 ? (int) $p['buyPrefix'][$startLb - 1] : 0;
        $netBuyCount = (int) $p['buyPrefix'][$idx] - $prevPrefix;
        if ($netBuyCount < (int) ceil($netBuyLb * 0.60)) {
            return false;
        }

        $obvStart = max(0, $idx - $obvPeriod);
        if (($p['obv'][$idx] - $p['obv'][$obvStart]) <= 0.0) {
            return false;
        }

        $winCloses = array_slice($p['closes'], max(0, $idx - $accWindow), $accWindow);
        if (!empty($winCloses)) {
            $minWin   = min($winCloses);
            $rangePct = $minWin > 0.0 ? ((max($winCloses) - $minWin) / $minWin) * 100.0 : 0.0;
            if ($rangePct > $maxRangePct) {
                return false;
            }
        }

        if ($trendFilter) {
            $ma50 = $p['ma50'][$idx] ?? null;
            if ($ma50 !== null && (float) $p['closes'][$idx] < ($ma50 * 0.985)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Gabungan metrik legacy + BacktestMetricsHelper::compileStats() untuk kompatibilitas penuh portofolio & UI baru.
     */
    private function aggregatePortfolioMetrics(array $signals): array
    {
        $compiled = BacktestMetricsHelper::compileStats($signals);
        $n        = count($signals);
        if ($n === 0) {
            return array_merge($compiled, [
                'totalSignals'    => 0,
                'winRate3d'       => 0.0,
                'winRate5d'       => 0.0,
                'winRate10d'      => 0.0,
                'avgReturn3d'     => 0.0,
                'avgNetReturn3d'  => 0.0,
                'avgReturn5d'     => 0.0,
                'avgNetReturn5d'  => 0.0,
                'avgReturn10d'    => 0.0,
                'avgNetReturn10d' => 0.0,
                'avgMae'          => 0.0,
                'avgMfe'          => 0.0,
                'profitFactor10d' => 0.0,
                'rewardRiskRatio' => 0.0,
            ]);
        }

        $wins3   = count(array_filter($signals, fn ($s) => !empty($s['win3d'])));
        $wins5   = count(array_filter($signals, fn ($s) => !empty($s['win5d'])));
        $wins10  = count(array_filter($signals, fn ($s) => !empty($s['win10d'])));
        $avgMae  = round(array_sum(array_column($signals, 'mae')) / $n, 2);
        $avgMfe  = round(array_sum(array_column($signals, 'mfe')) / $n, 2);
        $rrRatio = abs($avgMae) > 0.0 ? round($avgMfe / abs($avgMae), 2) : 0.0;

        return array_merge($compiled, [
            'totalSignals'    => $n,
            'winRate3d'       => round(($wins3 / $n) * 100, 1),
            'winRate5d'       => round(($wins5 / $n) * 100, 1),
            'winRate10d'      => round(($wins10 / $n) * 100, 1),
            'avgReturn3d'     => round(array_sum(array_column($signals, 'ret3d')) / $n, 2),
            'avgNetReturn3d'  => round(array_sum(array_column($signals, 'netRet3d')) / $n, 2),
            'avgReturn5d'     => round(array_sum(array_column($signals, 'ret5d')) / $n, 2),
            'avgNetReturn5d'  => round(array_sum(array_column($signals, 'netRet5d')) / $n, 2),
            'avgReturn10d'    => round(array_sum(array_column($signals, 'ret10d')) / $n, 2),
            'avgNetReturn10d' => round(array_sum(array_column($signals, 'netRet10d')) / $n, 2),
            'avgMae'          => $avgMae,
            'avgMfe'          => $avgMfe,
            'profitFactor10d' => $compiled['profit_factor'] ?? 0.0,
            'rewardRiskRatio' => $rrRatio,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadDailyCandles(int $stockId, int $lookback): array
    {
        $bars = DailyPrice::find()
            ->where(['stock_id' => $stockId])
            ->orderBy(['date' => SORT_DESC])
            ->limit($lookback)
            ->asArray()
            ->all();

        $out = [];
        foreach (array_reverse($bars) as $b) {
            $o = (float) $b['open'];
            $h = (float) $b['high'];
            $l = (float) $b['low'];
            $c = (float) $b['close'];
            $v = (float) $b['volume'];
            if ($o <= 0.0 || $h <= 0.0 || $l <= 0.0 || $c <= 0.0) {
                continue;
            }
            $out[] = [
                'open'        => $o,
                'high'        => $h,
                'low'         => $l,
                'close'       => $c,
                'volume'      => (int) $v,
                'buy_volume'  => $b['buy_volume'] !== null ? (float) $b['buy_volume'] : ($c >= $o ? $v : 0.0),
                'sell_volume' => $b['sell_volume'] !== null ? (float) $b['sell_volume'] : ($c < $o ? $v : 0.0),
                'date'        => (string) $b['date'],
            ];
        }
        return $out;
    }
}
