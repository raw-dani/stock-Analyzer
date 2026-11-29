<?php

declare(strict_types=1);

namespace app\services;

use app\models\CandleLearningProfile;
use app\models\Stock;

/**
 * CandlestickBacktestService
 *
 * Walk-Forward Backtesting untuk strategi 5-Layer Candlestick + Volume Confirmation:
 * - Zero lookahead bias: pada bar $i, hanya menggunakan histori <= $i dan Daily bars <= tanggal bar $i
 * - Reuses `CandlestickService::evaluateBarForBacktest()` tanpa duplikasi rumus geometri pola
 * - Mendukung filter `patternGroup`, `minScore`, `trendFilter`, `volConfirm`, dan `tpModel`
 * - Mengeluarkan metrik Walk-Forward 70/30, kuantil MFE (`mfe_p35/p60/p80`), serta log eksekusi historis.
 */
final class CandlestickBacktestService
{
    public const TIMEFRAME_1H = 1;
    public const TIMEFRAME_2H = 2;
    public const TIMEFRAME_4H = 4;
    public const TIMEFRAME_1D = 24;

    private CandlestickService $candleService;

    public function __construct(?CandlestickService $candleService = null)
    {
        $this->candleService = $candleService ?? new CandlestickService();
    }

    /**
     * Jalankan backtest Walk-Forward untuk 1 saham.
     *
     * @param Stock $stock
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function runStockBacktest(Stock $stock, array $options = []): array
    {
        $timeframe       = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);
        $patternGroup    = (string) ($options['patternGroup'] ?? CandleLearningProfile::GROUP_ALL_BULL);
        if (!array_key_exists($patternGroup, CandleLearningProfile::getPatternGroupLabels())) {
            $patternGroup = CandleLearningProfile::GROUP_ALL_BULL;
        }
        $minScore        = max(40, min(95, (int) ($options['minScore'] ?? 65)));
        $lookbackCandles = max(60, (int) ($options['lookbackCandles'] ?? 300));
        $feePct          = (float) ($options['feePct'] ?? 0.30);
        $slippagePct     = (float) ($options['slippagePct'] ?? 0.10);
        $totalCostPct    = $feePct + $slippagePct;
        $splitRatio      = (float) ($options['splitRatio'] ?? 0.70);
        $trendFilter     = (bool) ($options['trendFilter'] ?? true);
        $volConfirm      = (bool) ($options['volConfirm'] ?? true);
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
            [$candles, $approx] = $this->candleService->getAnalysisCandles(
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
                'message' => "Data historis {$stock->symbol} tidak mencukupi untuk backtest Candlestick (tersedia {$totalBars} bar).",
                'stock'   => $stock,
            ];
        }

        if (isset($options['rawCandidates']) && is_array($options['rawCandidates'])) {
            $rawCandidates = $options['rawCandidates'];
        } else {
            $dailyCandles = is_array($options['dailyCandles'] ?? null)
                ? $options['dailyCandles']
                : (($timeframe === self::TIMEFRAME_1D || $approx) ? [] : $this->candleService->dailyCandles((int) $stock->id, $lookbackCandles + 120));
            $rawCandidates = $this->extractRawCandidates($candles, $timeframe, $dailyCandles, $lookbackCandles);
        }

        return $this->evaluateFromCandidates($stock, $candles, $rawCandidates, [
            'timeframe'       => $timeframe,
            'approximated'    => $approx,
            'patternGroup'    => $patternGroup,
            'minScore'        => $minScore,
            'lookbackCandles' => $lookbackCandles,
            'feePct'          => $feePct,
            'slippagePct'     => $slippagePct,
            'totalCostPct'    => $totalCostPct,
            'splitRatio'      => $splitRatio,
            'trendFilter'     => $trendFilter,
            'volConfirm'      => $volConfirm,
            'tpModel'         => $tpModel,
            'maxHoldBars'     => $maxHoldBars,
        ]);
    }

    /**
     * Ekstrak seluruh sinyal pola bullish mentah satu kali sepanjang horizon (anti-lookahead).
     *
     * @return array<int, array<string, mixed>>
     */
    public function extractRawCandidates(
        array $candles,
        int $timeframe,
        array $dailyCandles = [],
        int $lookbackCandles = 300
    ): array {
        $totalBars = count($candles);
        if ($totalBars < 30) {
            return [];
        }

        $evalStart = max(25, $totalBars - $lookbackCandles);

        // Precompute MA50 & Volume SMA20 dalam O(N)
        $closes     = array_map(fn ($c) => (float) $c['close'], $candles);
        $volumes    = array_map(fn ($c) => (int) $c['volume'], $candles);
        $ma50Series = array_fill(0, $totalBars, null);
        $maSum      = 0.0;
        for ($i = 0; $i < $totalBars; $i++) {
            $maSum += $closes[$i];
            if ($i >= 50) {
                $maSum -= $closes[$i - 50];
            }
            if ($i >= 49) {
                $ma50Series[$i] = $maSum / 50.0;
            }
        }

        $volSma20Series = array_fill(0, $totalBars, 1.0);
        $vSum           = 0.0;
        for ($i = 0; $i < $totalBars; $i++) {
            $vSum += (float) $volumes[$i];
            if ($i >= 20) {
                $vSum -= (float) $volumes[$i - 20];
            }
            $win                  = min(20, $i + 1);
            $volSma20Series[$i]   = max(1.0, $vSum / $win);
        }

        // Index pointer Daily untuk timeframe intraday (tanpa bocoran data masa depan)
        $dailyPtr = 0;
        $dailyCnt = count($dailyCandles);
        $candidates = [];

        for ($i = $evalStart; $i < $totalBars - 2; $i++) {
            $curr  = $candles[$i];
            $prev  = $candles[$i - 1];
            $prev2 = $candles[$i - 2];

            $histStart = max(0, $i - 99);
            $history   = array_slice($candles, $histStart, ($i - $histStart) + 1);

            if ($timeframe === self::TIMEFRAME_1D || $dailyCnt === 0) {
                $dailySlice = $history;
            } else {
                $barDay = substr((string) ($curr['date'] ?? ''), 0, 10);
                while ($dailyPtr < $dailyCnt && substr((string) ($dailyCandles[$dailyPtr]['date'] ?? ''), 0, 10) <= $barDay) {
                    $dailyPtr++;
                }
                $dStart     = max(0, $dailyPtr - 60);
                $dailySlice = array_slice($dailyCandles, $dStart, $dailyPtr - $dStart);
            }

            $eval = $this->candleService->evaluateBarForBacktest(
                $curr,
                $prev,
                $prev2,
                $history,
                $dailySlice,
                $volSma20Series[$i],
                $timeframe
            );
            if ($eval === null) {
                continue;
            }

            $action = (string) ($eval['action'] ?? '');
            $pCode  = (string) ($eval['pattern_code'] ?? '');
            $isDojiAtSupport = ($pCode === CandlestickService::PATTERN_DOJI && !empty($eval['location_context']['near_key_level']));
            $isBuyCandidate  = in_array($action, [CandlestickService::ACTION_BUY, CandlestickService::ACTION_STRONG_BUY], true) || $isDojiAtSupport;
            if (!$isBuyCandidate) {
                continue;
            }

            $atr = $this->candleService->calculateAtr(array_slice($candles, max(0, $i - 20), min(21, $i + 1)), 14);
            $ma50 = $ma50Series[$i];
            $close = (float) $curr['close'];
            $trendOk = ($ma50 === null || $close >= ($ma50 * 0.985)) || !empty($eval['mtf_context']['aligned']);
            $volOk   = !empty($eval['volume_supports_bullish']) && (float) ($eval['rvol'] ?? 0) >= 0.95;

            $candidates[] = [
                'idx'              => $i,
                'date'             => (string) $curr['date'],
                'pattern_code'     => $pCode,
                'pattern_name'     => (string) ($eval['pattern_name'] ?? 'Pattern'),
                'badge_class'      => (string) ($eval['pattern_badge'] ?? 'primary'),
                'confidence_score' => (int) ($eval['confidence_score'] ?? 50),
                'rvol'             => (float) ($eval['rvol'] ?? 1.0),
                'entry_price'      => (float) ($eval['entry_price'] ?? $close),
                'stop_loss'        => (float) ($eval['stop_loss'] ?? round($close * 0.97, 2)),
                'atr'              => $atr > 0.0 ? $atr : ($close * 0.02),
                'trend_ok'         => $trendOk,
                'vol_ok'           => $volOk,
            ];
        }

        return $candidates;
    }

    /**
     * Evaluasi metrik backtest dari array `$rawCandidates` untuk satu konfigurasi setup.
     *
     * @return array<string, mixed>
     */
    public function evaluateFromCandidates(
        Stock $stock,
        array $candles,
        array $rawCandidates,
        array $options
    ): array {
        $totalBars       = count($candles);
        $lookbackCandles = (int) ($options['lookbackCandles'] ?? 300);
        $evalStart       = max(25, $totalBars - $lookbackCandles);
        $evalBars        = max(1, $totalBars - $evalStart);
        $splitRatio      = (float) ($options['splitRatio'] ?? 0.70);
        $splitIdx        = $evalStart + (int) floor($evalBars * $splitRatio);

        $patternGroup  = (string) ($options['patternGroup'] ?? CandleLearningProfile::GROUP_ALL_BULL);
        $minScore      = (int) ($options['minScore'] ?? 65);
        $trendFilter   = (bool) ($options['trendFilter'] ?? true);
        $volConfirm    = (bool) ($options['volConfirm'] ?? true);
        $tpModel       = (string) ($options['tpModel'] ?? 'balanced');
        $totalCostPct  = (float) ($options['totalCostPct'] ?? 0.40);
        $maxHoldBars   = (int) ($options['maxHoldBars'] ?? 0);

        $allowedPatterns = match ($patternGroup) {
            CandleLearningProfile::GROUP_REVERSAL => [
                CandlestickService::PATTERN_HAMMER,
                CandlestickService::PATTERN_INVERTED_HAMMER,
                CandlestickService::PATTERN_SHAKEOUT_LOW,
                CandlestickService::PATTERN_BULLISH_ENGULFING,
                CandlestickService::PATTERN_MORNING_STAR,
            ],
            CandleLearningProfile::GROUP_SHAKEOUT_ENGULF => [
                CandlestickService::PATTERN_SHAKEOUT_LOW,
                CandlestickService::PATTERN_BULLISH_ENGULFING,
                CandlestickService::PATTERN_HAMMER,
            ],
            CandleLearningProfile::GROUP_MOMENTUM => [
                CandlestickService::PATTERN_BULLISH_MARUBOZU,
                CandlestickService::PATTERN_BULLISH_ENGULFING,
                CandlestickService::PATTERN_MORNING_STAR,
            ],
            default => [
                CandlestickService::PATTERN_HAMMER,
                CandlestickService::PATTERN_INVERTED_HAMMER,
                CandlestickService::PATTERN_SHAKEOUT_LOW,
                CandlestickService::PATTERN_BULLISH_ENGULFING,
                CandlestickService::PATTERN_BULLISH_MARUBOZU,
                CandlestickService::PATTERN_MORNING_STAR,
                CandlestickService::PATTERN_DOJI,
            ],
        };

        $trainSignals  = [];
        $testSignals   = [];
        $allSignals    = [];
        $lastSignalIdx = -999;

        foreach ($rawCandidates as $cand) {
            $idx = (int) $cand['idx'];
            if ($idx < $evalStart || $idx >= ($totalBars - 2)) {
                continue;
            }
            if (($idx - $lastSignalIdx) < 3) {
                continue;
            }
            if (!in_array($cand['pattern_code'], $allowedPatterns, true)) {
                continue;
            }
            if ((int) $cand['confidence_score'] < $minScore) {
                continue;
            }
            if ($trendFilter && empty($cand['trend_ok'])) {
                continue;
            }
            if ($volConfirm && empty($cand['vol_ok'])) {
                continue;
            }

            $tpLevels  = BacktestMetricsHelper::calculateTpLevels((float) $cand['entry_price'], (float) $cand['stop_loss'], (float) $cand['atr'], $tpModel);
            $splitType = ($idx < $splitIdx) ? 'train' : 'test';

            $signalRecord = [
                'date'                 => $cand['date'],
                'split_type'           => $splitType,
                'signal_name'          => $cand['pattern_name'],
                'badge_class'          => $cand['badge_class'],
                'confidence_at_signal' => $cand['confidence_score'],
                'rvol'                 => $cand['rvol'],
                'entry_price'          => $cand['entry_price'],
                'stop_loss'            => $cand['stop_loss'],
                'target_tp1'           => $tpLevels['tp1'],
                'target_tp2'           => $tpLevels['tp2'],
                'target_tp3'           => $tpLevels['tp3'],
                'tp1_gain_pct'         => $tpLevels['tp1_pct'],
                'tp2_gain_pct'         => $tpLevels['tp2_pct'],
            ];

            $evaluated = BacktestMetricsHelper::evaluateForwardOutcome(
                $candles,
                $idx,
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
            $lastSignalIdx = $idx;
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

        $grpShort = match ($patternGroup) {
            CandleLearningProfile::GROUP_REVERSAL        => 'Reversal',
            CandleLearningProfile::GROUP_SHAKEOUT_ENGULF => 'Sweep+Engulf',
            CandleLearningProfile::GROUP_MOMENTUM        => 'Momentum',
            default                                      => 'All Bullish',
        };
        $timeframe = (int) ($options['timeframe'] ?? self::TIMEFRAME_1D);

        return [
            'success'      => true,
            'stock'        => $stock,
            'params'       => [
                'timeframe'       => $timeframe,
                'timeframeLabel'  => CandlestickService::getTimeframeLabel($timeframe),
                'approximated'    => (bool) ($options['approximated'] ?? false),
                'patternGroup'    => $patternGroup,
                'minScore'        => $minScore,
                'setupLabel'      => sprintf('Candle(%s, S>=%d)', $grpShort, $minScore),
                'lookbackCandles' => $lookbackCandles,
                'evalBarsCount'   => $evalBars,
                'totalBarsLoaded' => $totalBars,
                'lastBarDate'     => (string) ($candles[$totalBars - 1]['date'] ?? ''),
                'feePct'          => (float) ($options['feePct'] ?? 0.30),
                'slippagePct'     => (float) ($options['slippagePct'] ?? 0.10),
                'totalCostPct'    => $totalCostPct,
                'splitRatio'      => $splitRatio,
                'trendFilter'     => $trendFilter,
                'volConfirm'      => $volConfirm,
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
