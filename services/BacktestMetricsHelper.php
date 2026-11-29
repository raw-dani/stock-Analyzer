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
        $totalWithOpen = $count + $openSignalsCount;
        $openRatio = $totalWithOpen > 0 ? round(($openSignalsCount / $totalWithOpen) * 100, 1) : 0.0;

        if ($count === 0) {
            return [
                'total_signals'    => 0,
                'open_signals'     => $openSignalsCount,
                'open_ratio'       => $openRatio,
                'avg_holding_bars' => 0.0,
                'avg_tp1_pct'      => 0.0,
                'avg_tp2_pct'      => 0.0,
                'mfe_p35'          => 0.0,
                'mfe_p60'          => 0.0,
                'mfe_p80'          => 0.0,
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
        $avgHold = round(array_sum(array_column($closedSignals, 'holding_bars')) / $count, 1);
        $avgTp1Pct = round(array_sum(array_map(fn ($s) => (float) ($s['tp1_gain_pct'] ?? 0.0), $closedSignals)) / $count, 2);
        $avgTp2Pct = round(array_sum(array_map(fn ($s) => (float) ($s['tp2_gain_pct'] ?? 0.0), $closedSignals)) / $count, 2);

        // Kuantil MFE historis dari trade yang profit/realistis untuk kalibrasi TP live
        $winningMfes = array_values(array_map(
            fn ($s) => max(0.0, (float) ($s['mfe_pct'] ?? 0.0)),
            array_filter($closedSignals, fn ($s) => !empty($s['is_winner']) || !empty($s['hit_tp1']))
        ));
        if (count($winningMfes) < 2) {
            $winningMfes = array_values(array_map(fn ($s) => max(0.0, (float) ($s['mfe_pct'] ?? 0.0)), $closedSignals));
        }
        sort($winningMfes);
        $mCount = count($winningMfes);
        $mfeP35 = $mCount > 0 ? round($winningMfes[(int) floor(($mCount - 1) * 0.35)], 2) : 0.0;
        $mfeP60 = $mCount > 0 ? round($winningMfes[(int) floor(($mCount - 1) * 0.60)], 2) : 0.0;
        $mfeP80 = $mCount > 0 ? round($winningMfes[(int) floor(($mCount - 1) * 0.80)], 2) : 0.0;

        return [
            'total_signals'    => $count,
            'open_signals'     => $openSignalsCount,
            'open_ratio'       => $openRatio,
            'avg_holding_bars' => $avgHold,
            'avg_tp1_pct'      => $avgTp1Pct,
            'avg_tp2_pct'      => $avgTp2Pct,
            'mfe_p35'          => $mfeP35,
            'mfe_p60'          => $mfeP60,
            'mfe_p80'          => $mfeP80,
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
     * Daftar model Target Profit yang diuji dalam Backtest & Learning.
     *
     * @return array<string, string>
     */
    public static function getTpModels(): array
    {
        return [
            'tight'     => 'Tight / Cepat (0.85R / 1.6R + BEP)',
            'balanced'  => 'Balanced Swing (1.15R / 2.1R + BEP)',
            'atr_smart' => 'ATR-Smart Dynamic (Volatilitas Riil)',
            'adaptive'  => 'Adaptive (1.4R / 2.5R + BEP)',
            'standard'  => 'Standard Trend (1.8R / 3.0R + BEP)',
        ];
    }

    /** @return string[] */
    public static function getTpModelNames(): array
    {
        return array_keys(self::getTpModels());
    }

    public static function getTpLabel(string $tpModel): string
    {
        return match ($tpModel) {
            'tight'     => 'Tight (0.85R / 1.6R)',
            'balanced'  => 'Balanced (1.15R / 2.1R)',
            'atr_smart' => 'ATR-Smart',
            'adaptive'  => 'Adaptive (1.4R / 2.5R)',
            default     => 'Standard (1.8R / 3.0R)',
        };
    }

    /** @return array{tp1: string, tp2: string} */
    public static function getTpRLabels(string $tpModel): array
    {
        return match ($tpModel) {
            'tight'     => ['tp1' => '0.85R', 'tp2' => '1.6R'],
            'balanced'  => ['tp1' => '1.15R', 'tp2' => '2.1R'],
            'atr_smart' => ['tp1' => 'ATR-Smart', 'tp2' => 'ATR-Smart'],
            'adaptive'  => ['tp1' => '1.4R', 'tp2' => '2.5R'],
            default     => ['tp1' => '1.8R', 'tp2' => '3.0R'],
        };
    }

    /**
     * Hitung level Target Profit (TP1, TP2, TP3) terkalibrasi berdasarkan Risk & ATR.
     *
     * @return array{tp1: float, tp2: float, tp3: float, tp1_pct: float, tp2_pct: float, tp3_pct: float}
     */
    public static function calculateTpLevels(float $entry, float $stopLoss, float $atr, string $tpModel): array
    {
        $risk = max(0.01, $entry - $stopLoss);
        $effAtr = ($atr > 0.0) ? $atr : ($entry * 0.02);

        if ($tpModel === 'tight') {
            $d1 = $risk * 0.85;
            $d2 = $risk * 1.60;
            $d3 = $risk * 2.40;
        } elseif ($tpModel === 'balanced') {
            $d1 = $risk * 1.15;
            $d2 = $risk * 2.10;
            $d3 = $risk * 3.10;
        } elseif ($tpModel === 'atr_smart') {
            // Kalibrasi TP berbasis ATR agar target TP1 tetap realistis meski Stop Loss lebar
            $d1 = min($risk * 1.45, max($risk * 0.75, $effAtr * 2.25));
            $d2 = min($risk * 2.60, max($d1 * 1.65, $effAtr * 3.90));
            $d3 = max($d2 * 1.35, $effAtr * 5.20);
        } elseif ($tpModel === 'adaptive') {
            $d1 = $risk * 1.40;
            $d2 = $risk * 2.50;
            $d3 = $risk * 3.60;
        } else {
            $d1 = $risk * 1.80;
            $d2 = $risk * 3.00;
            $d3 = $risk * 4.20;
        }

        $tp1 = round($entry + $d1, 2);
        $tp2 = round(max($tp1 + ($risk * 0.35), $entry + $d2), 2);
        $tp3 = round(max($tp2 + ($risk * 0.35), $entry + $d3), 2);
        $safeEntry = max(0.01, $entry);

        return [
            'tp1'     => $tp1,
            'tp2'     => $tp2,
            'tp3'     => $tp3,
            'tp1_pct' => round((($tp1 - $entry) / $safeEntry) * 100, 2),
            'tp2_pct' => round((($tp2 - $entry) / $safeEntry) * 100, 2),
            'tp3_pct' => round((($tp3 - $entry) / $safeEntry) * 100, 2),
        ];
    }

    /**
     * Ekstrak statistik efisiensi TP & distribusi MFE historis dari tested_meta profil learning.
     *
     * @return array{open_signals:int, open_ratio:float, avg_holding_bars:float, avg_tp1_pct:float, avg_tp2_pct:float, tp1_hit_rate:float, mfe_p35:float, mfe_p60:float, mfe_p80:float, certainty_score:float}
     */
    public static function extractTpMeta(?ActiveRecord $profile): array
    {
        $defaults = [
            'open_signals'     => 0,
            'open_ratio'       => 0.0,
            'avg_holding_bars' => 0.0,
            'avg_tp1_pct'      => 0.0,
            'avg_tp2_pct'      => 0.0,
            'tp1_hit_rate'     => 0.0,
            'mfe_p35'          => 0.0,
            'mfe_p60'          => 0.0,
            'mfe_p80'          => 0.0,
            'certainty_score'  => 0.0,
        ];
        if ($profile === null || empty($profile->tested_meta)) {
            return $defaults;
        }
        $decoded = json_decode((string) $profile->tested_meta, true);
        if (!is_array($decoded) || empty($decoded['tp_stats']) || !is_array($decoded['tp_stats'])) {
            return $defaults;
        }
        $s = $decoded['tp_stats'];
        return [
            'open_signals'     => (int) ($s['open_signals'] ?? 0),
            'open_ratio'       => (float) ($s['open_ratio'] ?? 0.0),
            'avg_holding_bars' => (float) ($s['avg_holding_bars'] ?? 0.0),
            'avg_tp1_pct'      => (float) ($s['avg_tp1_pct'] ?? 0.0),
            'avg_tp2_pct'      => (float) ($s['avg_tp2_pct'] ?? 0.0),
            'tp1_hit_rate'     => (float) ($s['tp1_hit_rate'] ?? 0.0),
            'mfe_p35'          => (float) ($s['mfe_p35'] ?? 0.0),
            'mfe_p60'          => (float) ($s['mfe_p60'] ?? 0.0),
            'mfe_p80'          => (float) ($s['mfe_p80'] ?? 0.0),
            'certainty_score'  => (float) ($profile->certainty_score ?? ($s['certainty_score'] ?? 0.0)),
        ];
    }

    /**
     * Kalibrasi level rekomendasi TP1, TP2, TP3 live dengan memadukan Model TP terpilih
     * dan kuantil distribusi MFE (Maximum Favorable Excursion) empiris dari riwayat backtesting.
     *
     * @return array{tp1: float, tp2: float, tp3: float, tp1_pct: float, tp2_pct: float, tp3_pct: float, tp_calibrated: bool, tp_source: string}
     */
    public static function calibrateLiveTpLevels(
        float $entry,
        float $stopLoss,
        float $atr,
        ?string $tpModel = 'balanced',
        array $tpMeta = []
    ): array {
        $model = !empty($tpModel) && in_array($tpModel, self::getTpModelNames(), true) ? $tpModel : 'standard';
        $base = self::calculateTpLevels($entry, $stopLoss, $atr, $model);

        $mfe35 = (float) ($tpMeta['mfe_p35'] ?? 0.0);
        $mfe60 = (float) ($tpMeta['mfe_p60'] ?? 0.0);
        $mfe80 = (float) ($tpMeta['mfe_p80'] ?? 0.0);
        $certainty = (float) ($tpMeta['certainty_score'] ?? 0.0);

        if ($entry > 0.0 && $mfe35 > 0.0 && $mfe60 > 0.0) {
            $weight = ($certainty > 0.0)
                ? min(0.65, max(0.25, ($certainty / 100.0) * 0.70))
                : 0.45;
            $risk = max(0.01, $entry - $stopLoss);
            $empTp1 = $entry * (1.0 + ($mfe35 / 100.0));
            $empTp2 = $entry * (1.0 + ($mfe60 / 100.0));
            $empTp3 = $entry * (1.0 + (($mfe80 > 0.0 ? $mfe80 : $mfe60 * 1.35) / 100.0));

            $tp1 = round(max($entry + ($risk * 0.65), ((1.0 - $weight) * $base['tp1']) + ($weight * $empTp1)), 2);
            $tp2 = round(max($tp1 + ($risk * 0.45), $tp1 * 1.01, ((1.0 - $weight) * $base['tp2']) + ($weight * $empTp2)), 2);
            $tp3 = round(max($tp2 + ($risk * 0.55), $tp2 * 1.012, ((1.0 - $weight) * $base['tp3']) + ($weight * $empTp3)), 2);

            return [
                'tp1'           => $tp1,
                'tp2'           => $tp2,
                'tp3'           => $tp3,
                'tp1_pct'       => round((($tp1 - $entry) / $entry) * 100, 2),
                'tp2_pct'       => round((($tp2 - $entry) / $entry) * 100, 2),
                'tp3_pct'       => round((($tp3 - $entry) / $entry) * 100, 2),
                'tp_calibrated' => true,
                'tp_source'     => self::getTpLabel($model) . ' + Empiris MFE Backtest',
            ];
        }

        return array_merge($base, [
            'tp_calibrated' => false,
            'tp_source'     => 'Model ' . self::getTpLabel($model),
        ]);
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
        $openRatio   = max(0.0, (float) ($m['open_ratio'] ?? 0.0)); // 0..100 (%)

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

        // Penalti ringan kepastian jika > 20% sinyal menggantung belum selesai
        $openPenalty = ($openRatio > 20.0) ? min(15.0, ($openRatio - 20.0) * 0.35) : 0.0;

        return round(min(100.0, max(5.0, $sampleScore + $depthScore + $stabilityScore + $edgeScore - $openPenalty)), 2);
    }

    /**
     * Hitung Skor Komposit Penentuan Setup & TP Terbaik:
     * Mengutamakan profitabilitas tervalidasi, stabilitas OOS, dan mempenalti posisi menggantung terlalu banyak.
     */
    public static function calculateCompositeScore(array $m): float
    {
        $totalTrades = max(0, (int) ($m['total_trades'] ?? 0));
        $oosTrades   = max(0, (int) ($m['oos_trades'] ?? 0));
        $openSignals = max(0, (int) ($m['open_signals'] ?? 0));
        $combWr      = (float) ($m['combined_wr'] ?? 0.0);
        $oosWr       = (float) ($m['oos_wr'] ?? 0.0);
        $combPf      = min((float) ($m['combined_pf'] ?? 0.0), 5.0);
        $oosPf       = min((float) ($m['oos_pf'] ?? 0.0), 5.0);
        $combNet     = (float) ($m['combined_net'] ?? 0.0);
        $avgOosNet   = (float) ($m['avg_oos_net'] ?? (float) ($m['oos_net'] ?? 0.0));
        $certainty   = (float) ($m['certainty_score'] ?? 0.0);
        $avgHold     = (float) ($m['avg_holding_bars'] ?? 0.0);
        $tp1HitRate  = (float) ($m['tp1_hit_rate'] ?? $combWr);

        if ($totalTrades === 0) {
            return $openSignals > 0 ? -500.0 : -999.0;
        }

        $openRatio = (float) ($m['open_ratio'] ?? (
            ($totalTrades + $openSignals) > 0 ? ($openSignals / ($totalTrades + $openSignals)) * 100.0 : 0.0
        ));

        $tradeReliability = min(1.0, sqrt($totalTrades / 10.0));
        $oosReliability   = min(1.0, sqrt($oosTrades / 5.0));

        $maxAllowedOosPf = ($oosTrades < 5) ? (1.2 + ($oosTrades * 0.45)) : 5.0;
        $cappedOosPf = min($oosPf, $maxAllowedOosPf);

        $lowSamplePenalty = ($totalTrades < 5) ? -45.0 : 0.0;
        $unprofitablePenalty = ($combNet <= 0.0 || $combPf < 1.0) ? -35.0 : 0.0;

        // Penalti posisi menggantung: jika >12% sinyal masih terbuka belum pernah mencapai TP1/SL
        $hangingPenalty = ($openRatio > 12.0) ? -(($openRatio - 12.0) * 0.75) : 0.0;
        // Penalti kelambatan modal tertahan >22 bar rata-rata per trade
        $sluggishPenalty = ($avgHold > 22.0) ? -min(15.0, ($avgHold - 22.0) * 0.45) : 0.0;
        // Bonus efisiensi TP bila sedikit yang menggantung & mayoritas menembus TP1
        $tpEfficiencyBonus = ($openRatio <= 12.0 && $tp1HitRate >= 55.0) ? 5.0 : 0.0;

        $profitComponent = ($combNet * 1.2)
            + ($avgOosNet * 1.5)
            + (($combPf - 1.0) * 12.0)
            + (($cappedOosPf - 1.0) * 8.0 * $oosReliability)
            + (($combWr - 50.0) * 0.30)
            + (($oosWr - 50.0) * 0.25 * $oosReliability);

        $rawScore = ($profitComponent * (0.55 + (0.45 * $tradeReliability)))
            + ($certainty * 0.15)
            + $tpEfficiencyBonus
            + $lowSamplePenalty
            + $unprofitablePenalty
            + $hangingPenalty
            + $sluggishPenalty;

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
        $openSig    = (int) ($comb['open_signals'] ?? 0);
        $openRatio  = (float) ($comb['open_ratio'] ?? 0.0);
        $avgHold    = (float) ($comb['avg_holding_bars'] ?? 0.0);
        $avgTp1Pct  = (float) ($comb['avg_tp1_pct'] ?? 0.0);
        $avgTp2Pct  = (float) ($comb['avg_tp2_pct'] ?? 0.0);
        $tp1HitRate = (float) ($comb['tp1_hit_rate'] ?? 0.0);
        $mfeP35     = (float) ($comb['mfe_p35'] ?? 0.0);
        $mfeP60     = (float) ($comb['mfe_p60'] ?? 0.0);
        $mfeP80     = (float) ($comb['mfe_p80'] ?? 0.0);

        $prevCount        = (int) $profile->backtest_count;
        $prevLastBarDate  = (string) ($profile->last_bar_date ?? '');
        $prevLastLookback = (int) ($profile->last_lookback_bars ?? 0);

        $existingRaw = !empty($profile->tested_meta) ? json_decode((string) $profile->tested_meta, true) : null;
        $meta = $profile->getDecodedTestedMeta();
        if (is_array($existingRaw) && !empty($existingRaw['tp_stats']) && is_array($existingRaw['tp_stats'])) {
            $meta['tp_stats'] = $existingRaw['tp_stats'];
        }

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

        $hasValidMfeStats = isset($meta['tp_stats']['mfe_p35'], $meta['tp_stats']['mfe_p60'])
            && !($mfeP60 > 0.0 && (float) $meta['tp_stats']['mfe_p60'] <= 0.0);

        $shouldOverwriteLatest = ($prevCount === 0)
            || $isNewerDate
            || ($lookbackBars >= $prevLastLookback);

        if ($shouldOverwriteLatest || !$hasValidMfeStats) {
            $meta['tp_stats'] = [
                'open_signals'     => $openSig,
                'open_ratio'       => $openRatio,
                'avg_holding_bars' => $avgHold,
                'avg_tp1_pct'      => $avgTp1Pct,
                'avg_tp2_pct'      => $avgTp2Pct,
                'tp1_hit_rate'     => $tp1HitRate,
                'mfe_p35'          => $mfeP35,
                'mfe_p60'          => $mfeP60,
                'mfe_p80'          => $mfeP80,
            ];
        }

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

        $profile->backtest_count   = $prevCount + 1;
        $profile->unique_snapshots = count($meta['dates']);
        $profile->unique_lookbacks = count($meta['lookbacks']);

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

        $tpMeta = $meta['tp_stats'] ?? [
            'open_signals' => $openSig,
            'open_ratio' => $openRatio,
            'avg_holding_bars' => $avgHold,
            'tp1_hit_rate' => $tp1HitRate,
        ];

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
            'open_ratio'       => (float) ($tpMeta['open_ratio'] ?? 0.0),
        ]);

        if (isset($meta['tp_stats']) && is_array($meta['tp_stats'])) {
            $meta['tp_stats']['certainty_score'] = (float) $profile->certainty_score;
        }
        $profile->tested_meta = json_encode($meta);

        $profile->composite_score = self::calculateCompositeScore([
            'total_trades'     => (int) $profile->total_trades,
            'oos_trades'       => (int) $profile->oos_trades,
            'open_signals'     => (int) ($tpMeta['open_signals'] ?? 0),
            'open_ratio'       => (float) ($tpMeta['open_ratio'] ?? 0.0),
            'avg_holding_bars' => (float) ($tpMeta['avg_holding_bars'] ?? 0.0),
            'tp1_hit_rate'     => (float) ($tpMeta['tp1_hit_rate'] ?? $combWr),
            'combined_wr'      => (float) $profile->combined_win_rate,
            'oos_wr'           => (float) $profile->oos_win_rate,
            'combined_pf'      => (float) $profile->combined_profit_factor,
            'oos_pf'           => (float) $profile->oos_profit_factor,
            'combined_net'     => (float) $profile->combined_net_return,
            'oos_net'          => (float) $profile->oos_net_return,
            'avg_oos_net'      => (float) $profile->avg_oos_net_return,
            'certainty_score'  => (float) $profile->certainty_score,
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
