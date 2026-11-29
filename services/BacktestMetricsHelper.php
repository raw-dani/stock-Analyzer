<?php

declare(strict_types=1);

namespace app\services;

use Yii;
use yii\db\ActiveRecord;

/**
 * Helper bersama untuk backtesting & pembelajaran adaptif (dipakai oleh RSI & Moving Average):
 * - Simulasi Forward Outcome (t+1..t+20) + Trailing Break-Even setelah TP1 tercapai
 * - Kompilasi statistik In-Sample / Out-of-Sample / Combined & Forward Horizons
 * - Perhitungan Certainty Score (0-100%) dan Composite Score
 * - Auto-provisioning skema DB untuk mencegah error #42S02 bila migrasi belum dijalankan di server
 */
final class BacktestMetricsHelper
{
    /** @var array<string, bool> */
    private static array $readyKeys = [];

    /**
     * Pastikan tabel pembelajaran tersedia (auto-provision bila belum dimigrasi di produksi).
     *
     * @param string[] $tableNames
     */
    public static function ensureTablesReady(
        array $tableNames,
        string $migrationAlias,
        string $migrationClass
    ): bool {
        try {
            $db = Yii::$app->db;
            $cacheKey = spl_object_id($db) . '|' . $migrationClass;
            if (!empty(self::$readyKeys[$cacheKey])) {
                return true;
            }

            $allExist = true;
            foreach ($tableNames as $tbl) {
                if ($db->getTableSchema($tbl, true) === null) {
                    $allExist = false;
                    break;
                }
            }
            if ($allExist) {
                self::$readyKeys[$cacheKey] = true;
                return true;
            }

            $migFile = Yii::getAlias($migrationAlias);
            if (is_file($migFile)) {
                require_once $migFile;
                $mig = new $migrationClass(['db' => $db, 'compact' => true]);
                ob_start();
                try {
                    $mig->safeUp();
                } finally {
                    ob_end_clean();
                }

                if ($db->getTableSchema('{{%migration}}', true) !== null) {
                    $exists = (bool) $db->createCommand(
                        'SELECT 1 FROM {{%migration}} WHERE version = :v',
                        [':v' => $migrationClass]
                    )->queryScalar();
                    if (!$exists) {
                        $db->createCommand()->insert('{{%migration}}', [
                            'version'    => $migrationClass,
                            'apply_time' => time(),
                        ])->execute();
                    }
                }
            }

            $readyNow = true;
            foreach ($tableNames as $tbl) {
                if ($db->getTableSchema($tbl, true) === null) {
                    $readyNow = false;
                    break;
                }
            }
            if ($readyNow) {
                self::$readyKeys[$cacheKey] = true;
            }
            return $readyNow;
        } catch (\Throwable $e) {
            Yii::warning("Schema check/init failed ({$migrationClass}): " . $e->getMessage(), __METHOD__);
            return false;
        }
    }

    /**
     * Evaluasi performa masa depan (forward outcome):
     * - Mengukur horizon tetap +3, +5, +10, +20 candle untuk tabel pertumbuhan harga.
     * - Simulasi eksekusi trade: secara default ($maxHoldBars = 0) menunggu sampai minimal TP1 tercapai
     *   (lalu lanjut ke Trailing BEP / TP2) atau menyentuh Stop Loss, tanpa terpotong Time Exit 20 bar.
     *
     * @param array $options {
     *     maxHoldBars?: int,       // 0 = tunggu hingga TP1/SL atau akhir data (default: 0)
     *     slMode?: string,         // 'bep' | 'trailing_pattern'
     *     trailingSl?: bool,
     *     necklinePrice?: float,
     *     patternHeight?: float,
     * }
     */
    public static function evaluateForwardOutcome(
        array $candles,
        int $signalIdx,
        array $signal,
        float $totalCostPct,
        array $options = []
    ): array {
        $totalBars = count($candles);
        $entryPrice = (float) $signal['entry_price'];
        $stopLoss = (float) $signal['stop_loss'];
        $tp1 = (float) $signal['target_tp1'];
        $tp2 = (float) $signal['target_tp2'];

        $maxHoldBars = max(0, (int) ($options['maxHoldBars'] ?? 0));
        $slMode = (string) ($options['slMode'] ?? 'bep');
        $trailingSl = (bool) ($options['trailingSl'] ?? true);
        $necklineRef = (float) ($options['necklinePrice'] ?? $entryPrice);
        $patternHeight = (float) ($options['patternHeight'] ?? max(0.01, $tp1 - $entryPrice));

        $horizons = [3, 5, 10, 20];
        $forwardReturns = [];
        $netReturns = [];
        $isPositive = [];

        foreach ($horizons as $h) {
            $targetIdx = $signalIdx + $h;
            if ($targetIdx < $totalBars) {
                $fClose = (float) $candles[$targetIdx]['close'];
                $ret = round((($fClose - $entryPrice) / $entryPrice) * 100, 2);
                $netRet = round($ret - $totalCostPct, 2);
                $forwardReturns["ret_{$h}d"] = $ret;
                $netReturns["net_{$h}d"] = $netRet;
                $isPositive["win_{$h}d"] = ($netRet > 0);
            } else {
                $forwardReturns["ret_{$h}d"] = null;
                $netReturns["net_{$h}d"] = null;
                $isPositive["win_{$h}d"] = null;
            }
        }

        $scanEnd = ($maxHoldBars > 0)
            ? min($totalBars - 1, $signalIdx + $maxHoldBars)
            : ($totalBars - 1);

        $minLowForward = $entryPrice;
        $maxHighForward = $entryPrice;
        $hitTp1 = false;
        $hitTp2 = false;
        $hitSl = false;
        $isOpen = false;
        $activeSl = $stopLoss;
        $exitPrice = (float) ($candles[$scanEnd]['close'] ?? $entryPrice);
        $exitReason = 'OPEN_POSITION';
        $exitBar = $scanEnd;

        for ($j = $signalIdx + 1; $j <= $scanEnd; $j++) {
            $cHigh = (float) $candles[$j]['high'];
            $cLow = (float) $candles[$j]['low'];

            $minLowForward = min($minLowForward, $cLow);
            $maxHighForward = max($maxHighForward, $cHigh);

            if (!$hitTp1) {
                if ($cLow <= $activeSl) {
                    $hitSl = true;
                    $exitPrice = $activeSl;
                    $exitReason = 'STOP_LOSS';
                    $exitBar = $j;
                    break;
                }

                if ($cHigh >= $tp1) {
                    $hitTp1 = true;
                    $exitReason = 'TAKE_PROFIT_1';
                    $exitBar = $j;

                    if ($slMode === 'trailing_pattern') {
                        if ($trailingSl) {
                            $activeSl = max(round($necklineRef * 0.995, 2), round($entryPrice * 0.995, 2));
                        }
                    } else {
                        $activeSl = $entryPrice;
                        if ($cHigh >= $tp2) {
                            $hitTp2 = true;
                            $exitPrice = ($tp1 + $tp2) / 2.0;
                            $exitReason = 'TAKE_PROFIT_2';
                            $exitBar = $j;
                            break;
                        }
                    }
                }
            } else {
                $checkTrailingSl = ($slMode !== 'trailing_pattern') || $trailingSl;
                if ($checkTrailingSl && $cLow <= $activeSl) {
                    $exitPrice = round(($tp1 + $activeSl) / 2.0, 2);
                    $exitReason = ($slMode === 'trailing_pattern') ? 'TP1_TRAILING_BEP' : 'TP1_PARTIAL_BEP';
                    $exitBar = $j;
                    break;
                }

                if ($cHigh >= $tp2) {
                    $hitTp2 = true;
                    $exitPrice = round(($tp1 + $tp2) / 2.0, 2);
                    $exitReason = 'TAKE_PROFIT_2';
                    $exitBar = $j;
                    break;
                }

                if ($slMode === 'trailing_pattern' && $trailingSl) {
                    $trailingLevel = round($cHigh - ($patternHeight * 0.40), 2);
                    if ($trailingLevel > $activeSl) {
                        $activeSl = $trailingLevel;
                    }
                }
            }
        }

        if (!$hitSl && !$hitTp2 && !in_array($exitReason, ['TP1_PARTIAL_BEP', 'TP1_TRAILING_BEP'], true)) {
            $finalClose = (float) ($candles[$scanEnd]['close'] ?? $entryPrice);
            if ($hitTp1) {
                $exitPrice = round(($tp1 + $finalClose) / 2.0, 2);
                $exitReason = 'TAKE_PROFIT_1';
            } else {
                $exitPrice = $finalClose;
                $exitReason = ($maxHoldBars > 0) ? 'TIME_EXIT' : 'OPEN_POSITION';
                $isOpen = ($maxHoldBars === 0);
            }
            $exitBar = $scanEnd;
        }

        $tradeGrossRet = round((($exitPrice - $entryPrice) / $entryPrice) * 100, 2);
        $tradeNetRet = round($tradeGrossRet - $totalCostPct, 2);

        $maePct = round((($minLowForward - $entryPrice) / $entryPrice) * 100, 2);
        $mfePct = round((($maxHighForward - $entryPrice) / $entryPrice) * 100, 2);

        return array_merge($signal, [
            'forward_returns' => $forwardReturns,
            'net_returns'     => $netReturns,
            'is_positive'     => $isPositive,
            'mae_pct'         => $maePct,
            'mfe_pct'         => $mfePct,
            'hit_tp1'         => $hitTp1,
            'hit_tp2'         => $hitTp2,
            'hit_sl'          => $hitSl,
            'is_open'         => $isOpen,
            'exit_price'      => $exitPrice,
            'exit_reason'     => $exitReason,
            'holding_bars'    => max(1, $exitBar - $signalIdx),
            'trade_gross_ret' => $tradeGrossRet,
            'trade_net_ret'   => $tradeNetRet,
            'is_winner'       => ($tradeNetRet > 0),
        ]);
    }

    /**
     * Hitung ringkasan statistik dari kumpulan trade sinyal.
     * Trade yang masih terbuka hingga ujung chart ($is_open = true, belum hit SL atau TP1)
     * dipisahkan dari metrik Win Rate / Profit Factor agar hasil backtest selalu mencerminkan trade tuntas.
     */
    public static function compileStats(array $signals): array
    {
        $horizonStats = [];
        foreach ([3, 5, 10, 20] as $h) {
            $validRets = [];
            $hWins = 0;
            foreach ($signals as $s) {
                $net = $s['net_returns']["net_{$h}d"] ?? null;
                if ($net !== null) {
                    $validRets[] = (float) $net;
                    if ($net > 0) {
                        $hWins++;
                    }
                }
            }
            $vCount = count($validRets);
            $horizonStats["ret_{$h}d"] = [
                'win_rate' => $vCount > 0 ? round(($hWins / $vCount) * 100, 1) : 0.0,
                'avg_net'  => $vCount > 0 ? round(array_sum($validRets) / $vCount, 2) : 0.0,
                'count'    => $vCount,
            ];
        }

        $closedSignals = array_values(array_filter($signals, fn ($s) => empty($s['is_open'])));
        $openSignalsCount = count($signals) - count($closedSignals);
        $count = count($closedSignals);

        if ($count === 0) {
            return [
                'total_signals'    => 0,
                'open_signals'     => $openSignalsCount,
                'win_rate'         => 0.0,
                'tp1_hit_rate'     => 0.0,
                'tp2_hit_rate'     => 0.0,
                'sl_hit_rate'      => 0.0,
                'avg_net_return'   => 0.0,
                'total_net_return' => 0.0,
                'profit_factor'    => 0.0,
                'avg_mfe'          => 0.0,
                'avg_mae'          => 0.0,
                'ret_3d'           => $horizonStats['ret_3d'],
                'ret_5d'           => $horizonStats['ret_5d'],
                'ret_10d'          => $horizonStats['ret_10d'],
                'ret_20d'          => $horizonStats['ret_20d'],
            ];
        }

        $wins = count(array_filter($closedSignals, fn ($s) => !empty($s['is_winner'])));
        $tp1Hits = count(array_filter($closedSignals, fn ($s) => !empty($s['hit_tp1'])));
        $tp2Hits = count(array_filter($closedSignals, fn ($s) => !empty($s['hit_tp2'])));
        $slHits = count(array_filter($closedSignals, fn ($s) => !empty($s['hit_sl'])));

        $netReturns = array_column($closedSignals, 'trade_net_ret');
        $sumNet = array_sum($netReturns);
        $avgNet = round($sumNet / $count, 2);

        $grossGains = array_filter($netReturns, fn ($v) => $v > 0);
        $grossLosses = array_map(fn ($v) => abs($v), array_filter($netReturns, fn ($v) => $v < 0));
        $sumGains = array_sum($grossGains);
        $sumLosses = array_sum($grossLosses);
        $profitFactor = $sumLosses > 0 ? round($sumGains / $sumLosses, 2) : ($sumGains > 0 ? 99.9 : 1.0);

        $avgMfe = round(array_sum(array_column($closedSignals, 'mfe_pct')) / $count, 2);
        $avgMae = round(array_sum(array_column($closedSignals, 'mae_pct')) / $count, 2);

        return [
            'total_signals'    => $count,
            'open_signals'     => $openSignalsCount,
            'win_rate'         => round(($wins / $count) * 100, 1),
            'tp1_hit_rate'     => round(($tp1Hits / $count) * 100, 1),
            'tp2_hit_rate'     => round(($tp2Hits / $count) * 100, 1),
            'sl_hit_rate'      => round(($slHits / $count) * 100, 1),
            'avg_net_return'   => $avgNet,
            'total_net_return' => round($sumNet, 2),
            'profit_factor'    => $profitFactor,
            'avg_mfe'          => $avgMfe,
            'avg_mae'          => $avgMae,
            'ret_3d'           => $horizonStats['ret_3d'],
            'ret_5d'           => $horizonStats['ret_5d'],
            'ret_10d'          => $horizonStats['ret_10d'],
            'ret_20d'          => $horizonStats['ret_20d'],
        ];
    }

    /**
     * Hitung Tingkat Kepastian Statistik (Certainty Score 0-100%).
     */
    public static function calculateCertaintyScore(array $m): float
    {
        $totalTrades = max(0, (int) ($m['total_trades'] ?? 0));
        $oosTrades   = max(0, (int) ($m['oos_trades'] ?? 0));
        $isWr        = (float) ($m['is_win_rate'] ?? 0.0);
        $oosWr       = (float) ($m['oos_win_rate'] ?? 0.0);
        $combPf      = (float) ($m['combined_pf'] ?? 0.0);
        $oosPf       = (float) ($m['oos_pf'] ?? 0.0);
        $combNet     = (float) ($m['combined_net'] ?? 0.0);
        $oosNet      = (float) ($m['oos_net'] ?? 0.0);
        $runs        = max(1, (int) ($m['backtest_count'] ?? 1));
        $snapshots   = max(1, (int) ($m['unique_snapshots'] ?? 1));
        $lookbacks   = max(1, (int) ($m['unique_lookbacks'] ?? 1));

        $sampleScore = min(25.0, 25.0 * sqrt(min($totalTrades, 25) / 25.0))
                     + min(10.0, 10.0 * sqrt(min($oosTrades, 8) / 8.0));

        $depthScore = min(12.0, $snapshots * 4.0)
                    + min(10.0, $lookbacks * 3.5)
                    + min(8.0, $runs * 1.5);

        $stabilityScore = 0.0;
        if ($oosTrades > 0) {
            $wrGap = abs($isWr - $oosWr);
            $stabilityScore += max(0.0, 12.0 - ($wrGap * 0.30));
            if ($oosPf >= 1.1 && $combPf >= 1.1) {
                $stabilityScore += 8.0;
            } elseif ($oosPf >= 1.0 && $combPf >= 1.0) {
                $stabilityScore += 4.0;
            }
        }

        $edgeScore = 0.0;
        if ($combNet > 0) {
            $edgeScore += 5.0;
        }
        if ($oosNet > 0) {
            $edgeScore += 5.0;
        }
        if ($combPf >= 1.5 && ($oosTrades === 0 || $oosPf >= 1.3)) {
            $edgeScore += 5.0;
        }

        return round(min(100.0, max(5.0, $sampleScore + $depthScore + $stabilityScore + $edgeScore)), 2);
    }

    /**
     * Hitung Skor Komposit Penentuan Setup Terbaik (Profitabilitas + Stabilitas OOS + Reliabilitas Sampel).
     */
    public static function calculateCompositeScore(array $m): float
    {
        $totalTrades = max(0, (int) ($m['total_trades'] ?? 0));
        $oosTrades   = max(0, (int) ($m['oos_trades'] ?? 0));
        $combWr      = (float) ($m['combined_wr'] ?? 0.0);
        $oosWr       = (float) ($m['oos_wr'] ?? 0.0);
        $combPf      = min((float) ($m['combined_pf'] ?? 0.0), 5.0);
        $oosPf       = min((float) ($m['oos_pf'] ?? 0.0), 5.0);
        $combNet     = (float) ($m['combined_net'] ?? 0.0);
        $avgOosNet   = (float) ($m['avg_oos_net'] ?? (float) ($m['oos_net'] ?? 0.0));
        $certainty   = (float) ($m['certainty_score'] ?? 0.0);

        if ($totalTrades === 0) {
            return -999.0;
        }

        $tradeReliability = min(1.0, sqrt($totalTrades / 10.0));
        $oosReliability   = min(1.0, sqrt($oosTrades / 5.0));

        $maxAllowedOosPf = ($oosTrades < 5) ? (1.2 + ($oosTrades * 0.45)) : 5.0;
        $cappedOosPf = min($oosPf, $maxAllowedOosPf);

        $lowSamplePenalty = ($totalTrades < 5) ? -45.0 : 0.0;
        $unprofitablePenalty = ($combNet <= 0.0 || $combPf < 1.0) ? -35.0 : 0.0;

        $profitComponent = ($combNet * 1.2)
            + ($avgOosNet * 1.5)
            + (($combPf - 1.0) * 12.0)
            + (($cappedOosPf - 1.0) * 8.0 * $oosReliability)
            + (($combWr - 50.0) * 0.30)
            + (($oosWr - 50.0) * 0.25 * $oosReliability);

        $rawScore = ($profitComponent * (0.55 + (0.45 * $tradeReliability)))
            + ($certainty * 0.15)
            + $lowSamplePenalty
            + $unprofitablePenalty;

        return round($rawScore, 4);
    }

    /**
     * Perbarui metrik profil pembelajaran kumulatif + log metadata dari satu hasil backtest.
     *
     * @param ActiveRecord $profile Model profil (memiliki method getDecodedTestedMeta & properti standar)
     */
    public static function applyBacktestToProfile(
        ActiveRecord $profile,
        array $backtestResult,
        string $source,
        int $now
    ): void {
        $params = $backtestResult['params'] ?? [];
        $train  = $backtestResult['train'] ?? [];
        $test   = $backtestResult['test'] ?? [];
        $comb   = $backtestResult['combined'] ?? [];

        $lookbackBars = (int) ($params['lookbackCandles'] ?? 300);
        $lastBarDate  = substr((string) ($params['lastBarDate'] ?? ($params['testRange']['end'] ?? '')), 0, 32);

        $isWr       = (float) ($train['win_rate'] ?? 0.0);
        $oosWr      = (float) ($test['win_rate'] ?? 0.0);
        $oosPf      = (float) ($test['profit_factor'] ?? 0.0);
        $oosNet     = (float) ($test['total_net_return'] ?? 0.0);
        $oosTrades  = (int) ($test['total_signals'] ?? 0);

        $combWr     = (float) ($comb['win_rate'] ?? 0.0);
        $combPf     = (float) ($comb['profit_factor'] ?? 0.0);
        $combNet    = (float) ($comb['total_net_return'] ?? 0.0);
        $totalTrade = (int) ($comb['total_signals'] ?? 0);

        $prevCount        = (int) $profile->backtest_count;
        $prevLastBarDate  = (string) ($profile->last_bar_date ?? '');
        $prevLastLookback = (int) ($profile->last_lookback_bars ?? 0);

        $meta = $profile->getDecodedTestedMeta();
        $isNewerDate   = ($lastBarDate !== '' && $prevLastBarDate !== '' && strcmp($lastBarDate, $prevLastBarDate) > 0);
        $isNewSnapshot = ($prevCount === 0) || ($lastBarDate !== '' && !in_array($lastBarDate, $meta['dates'], true));
        $isNewLookback = ($lookbackBars > 0 && !in_array($lookbackBars, $meta['lookbacks'], true));

        if ($lastBarDate !== '' && !in_array($lastBarDate, $meta['dates'], true)) {
            $meta['dates'][] = $lastBarDate;
            if (count($meta['dates']) > 50) {
                $meta['dates'] = array_slice($meta['dates'], -50);
            }
        }
        if ($lookbackBars > 0 && !in_array($lookbackBars, $meta['lookbacks'], true)) {
            $meta['lookbacks'][] = $lookbackBars;
            sort($meta['lookbacks']);
        }

        $profile->backtest_count   = $prevCount + 1;
        $profile->unique_snapshots = count($meta['dates']);
        $profile->unique_lookbacks = count($meta['lookbacks']);
        $profile->tested_meta      = json_encode($meta);

        $shouldOverwriteLatest = ($prevCount === 0)
            || $isNewerDate
            || ($lookbackBars >= $prevLastLookback);

        if ($shouldOverwriteLatest) {
            $profile->last_bar_date          = $lastBarDate;
            $profile->last_lookback_bars     = $lookbackBars;
            $profile->oos_win_rate           = round($oosWr, 2);
            $profile->oos_profit_factor      = round($oosPf, 2);
            $profile->oos_net_return         = round($oosNet, 2);
            $profile->oos_trades             = $oosTrades;
            $profile->combined_win_rate      = round($combWr, 2);
            $profile->combined_profit_factor = round($combPf, 2);
            $profile->combined_net_return    = round($combNet, 2);
            $profile->total_trades           = $totalTrade;
        }

        if ($prevCount === 0) {
            $profile->avg_oos_net_return = round($oosNet, 2);
            $profile->avg_profit_factor  = round(min($combPf, 15.0), 2);
            $profile->avg_win_rate       = round($combWr, 2);
        } elseif ($isNewSnapshot || $isNewLookback || $source === 'manual') {
            $n = min((int) $profile->backtest_count, 20);
            $alpha = max(0.20, 1.0 / $n);
            $profile->avg_oos_net_return = round(((1.0 - $alpha) * (float) $profile->avg_oos_net_return) + ($alpha * $oosNet), 2);
            $profile->avg_profit_factor  = round(((1.0 - $alpha) * (float) $profile->avg_profit_factor) + ($alpha * min($combPf, 15.0)), 2);
            $profile->avg_win_rate       = round(((1.0 - $alpha) * (float) $profile->avg_win_rate) + ($alpha * $combWr), 2);
        }

        $profile->certainty_score = self::calculateCertaintyScore([
            'total_trades'     => (int) $profile->total_trades,
            'oos_trades'       => (int) $profile->oos_trades,
            'is_win_rate'      => $isWr,
            'oos_win_rate'     => (float) $profile->oos_win_rate,
            'combined_pf'      => (float) $profile->combined_profit_factor,
            'oos_pf'           => (float) $profile->oos_profit_factor,
            'combined_net'     => (float) $profile->combined_net_return,
            'oos_net'          => (float) $profile->oos_net_return,
            'backtest_count'   => (int) $profile->backtest_count,
            'unique_snapshots' => (int) $profile->unique_snapshots,
            'unique_lookbacks' => (int) $profile->unique_lookbacks,
        ]);

        $profile->composite_score = self::calculateCompositeScore([
            'total_trades'    => (int) $profile->total_trades,
            'oos_trades'      => (int) $profile->oos_trades,
            'combined_wr'     => (float) $profile->combined_win_rate,
            'oos_wr'          => (float) $profile->oos_win_rate,
            'combined_pf'     => (float) $profile->combined_profit_factor,
            'oos_pf'          => (float) $profile->oos_profit_factor,
            'combined_net'    => (float) $profile->combined_net_return,
            'oos_net'         => (float) $profile->oos_net_return,
            'avg_oos_net'     => (float) $profile->avg_oos_net_return,
            'certainty_score' => (float) $profile->certainty_score,
        ]);

        $profile->last_tested_at = $now;
    }

    /**
     * Isi field log trial standar dari hasil backtest.
     */
    public static function populateTrialFromBacktest(
        ActiveRecord $trial,
        array $backtestResult,
        string $source,
        int $now
    ): void {
        $params = $backtestResult['params'] ?? [];
        $train  = $backtestResult['train'] ?? [];
        $test   = $backtestResult['test'] ?? [];
        $comb   = $backtestResult['combined'] ?? [];

        $trial->lookback_candles       = (int) ($params['lookbackCandles'] ?? 300);
        $trial->bars_loaded            = (int) ($params['totalBarsLoaded'] ?? 0);
        $trial->last_bar_date          = substr((string) ($params['lastBarDate'] ?? ($params['testRange']['end'] ?? '')), 0, 32);
        $trial->source                 = $source;
        $trial->is_win_rate            = round((float) ($train['win_rate'] ?? 0.0), 2);
        $trial->oos_win_rate           = round((float) ($test['win_rate'] ?? 0.0), 2);
        $trial->oos_profit_factor      = round((float) ($test['profit_factor'] ?? 0.0), 2);
        $trial->oos_net_return         = round((float) ($test['total_net_return'] ?? 0.0), 2);
        $trial->oos_trades             = (int) ($test['total_signals'] ?? 0);
        $trial->combined_win_rate      = round((float) ($comb['win_rate'] ?? 0.0), 2);
        $trial->combined_profit_factor = round((float) ($comb['profit_factor'] ?? 0.0), 2);
        $trial->combined_net_return    = round((float) ($comb['total_net_return'] ?? 0.0), 2);
        $trial->total_trades           = (int) ($comb['total_signals'] ?? 0);
        $trial->created_at             = $now;
    }
}
