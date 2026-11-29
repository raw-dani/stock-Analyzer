<?php

/** @var yii\web\View $this */
/** @var array $backtestResult */
/** @var \app\models\StochLearningProfile|null $recordedProfile */
/** @var \app\models\Stock $stock */

use yii\bootstrap5\Html;

$res = $backtestResult;
if (empty($res['success'])) {
    echo '<div class="alert alert-warning mb-4 shadow-sm">' . Html::encode($res['message'] ?? 'Backtest tidak tersedia.') . '</div>';
    return;
}

$p = $res['params'];
$train = $res['train'];
$test = $res['test'];
$comb = $res['combined'];
$trades = $res['recentTrades'] ?? [];
$rLabels = \app\services\BacktestMetricsHelper::getTpRLabels((string) ($p['tpModel'] ?? 'adaptive'));
?>

<div class="card border-0 shadow-sm mb-4 border-start border-primary border-4" id="backtest-section">
    <!-- Header Backtesting -->
    <div class="card-header bg-white py-3 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
        <div class="d-flex align-items-center gap-2">
            <span class="text-primary fs-4"><?= \app\helpers\SvgHelper::icon('graph-up-arrow') ?></span>
            <div>
                <h5 class="mb-0 fw-bold text-dark">
                    Hasil Validasi &amp; Backtesting Sinyal Stochastic: <?= Html::encode($stock->symbol) ?>
                </h5>
                <small class="text-muted">
                    Walk-Forward Testing (70% In-Sample Train / 30% Out-of-Sample Test) &bull; <?= (int) $p['totalBarsLoaded'] ?> Bar Historis (<?= Html::encode($p['timeframeLabel']) ?>)
                </small>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge bg-dark text-white px-2 py-1">
                Stoch (<?= (int) ($p['periodK'] ?? 14) ?>, <?= (int) ($p['smoothK'] ?? 3) ?>, <?= (int) ($p['periodD'] ?? 3) ?>)
            </span>
            <span class="badge bg-light text-secondary border px-2 py-1">
                Fee + Slip: <?= number_format((float) $p['totalCostPct'], 2) ?>%
            </span>
            <?php if (!empty($p['trendFilter'])): ?>
                <span class="badge bg-success-subtle text-success border px-2 py-1">Trend Guard ON</span>
            <?php endif; ?>
            <?php if (!empty($p['candleConfirmation'])): ?>
                <span class="badge bg-primary-subtle text-primary border px-2 py-1">Bullish Bar ON</span>
            <?php endif; ?>
            <span class="badge bg-info-subtle text-dark border px-2 py-1">
                TP: <?= Html::encode(\app\services\BacktestMetricsHelper::getTpLabel((string) ($p['tpModel'] ?? 'adaptive'))) ?>
            </span>
            <?php if (!empty($recordedProfile)): ?>
                <span class="badge bg-warning-subtle text-dark border border-warning px-2 py-1" title="Hasil backtest otomatis tersimpan ke profil Stochastic Learning">
                    🧠 Terlatih <?= (int) $recordedProfile->backtest_count ?>x (Kepastian <?= number_format((float) $recordedProfile->certainty_score, 0) ?>%)
                </span>
            <?php endif; ?>
            <a href="#backtest-form-box" class="btn btn-sm btn-outline-primary">
                <?= \app\helpers\SvgHelper::icon('sliders') ?> Ganti Parameter
            </a>
        </div>
    </div>

    <div class="card-body p-3 p-md-4">
        <!-- 3 KPI Cards: Test (Out-of-Sample), Train (In-Sample), Combined -->
        <div class="row g-3 mb-4">
            <!-- Out-of-Sample Test Card -->
            <div class="col-md-4 col-12">
                <div class="card border-0 shadow-sm h-100 bg-success bg-opacity-10 border-top border-success border-3">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="badge bg-success text-white px-2 py-1">TEST (OUT-OF-SAMPLE)</span>
                            <small class="text-muted fw-bold"><?= (int) $p['testRange']['bars'] ?> Bar Terbaru</small>
                        </div>
                        <div class="h3 mb-0 fw-bold text-success">
                            <?= number_format((float) $test['win_rate'], 1) ?>% <small class="fs-6 text-muted fw-normal">Win Rate</small>
                        </div>
                        <div class="small mt-2 text-dark">
                            <div class="d-flex justify-content-between">
                                <span>Total Sinyal:</span>
                                <strong><?= (int) $test['total_signals'] ?> Trade</strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Rata-rata Net Return:</span>
                                <strong class="<?= $test['avg_net_return'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                    <?= ($test['avg_net_return'] >= 0 ? '+' : '') . number_format((float) $test['avg_net_return'], 2) ?>%
                                </strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Profit Factor:</span>
                                <strong><?= number_format((float) $test['profit_factor'], 2) ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- In-Sample Train Card -->
            <div class="col-md-4 col-12">
                <div class="card border-0 shadow-sm h-100 bg-primary bg-opacity-10 border-top border-primary border-3">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="badge bg-primary text-white px-2 py-1">TRAIN (IN-SAMPLE)</span>
                            <small class="text-muted fw-bold"><?= (int) $p['trainRange']['bars'] ?> Bar Lampau</small>
                        </div>
                        <div class="h3 mb-0 fw-bold text-primary">
                            <?= number_format((float) $train['win_rate'], 1) ?>% <small class="fs-6 text-muted fw-normal">Win Rate</small>
                        </div>
                        <div class="small mt-2 text-dark">
                            <div class="d-flex justify-content-between">
                                <span>Total Sinyal:</span>
                                <strong><?= (int) $train['total_signals'] ?> Trade</strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Rata-rata Net Return:</span>
                                <strong class="<?= $train['avg_net_return'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                    <?= ($train['avg_net_return'] >= 0 ? '+' : '') . number_format((float) $train['avg_net_return'], 2) ?>%
                                </strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Profit Factor:</span>
                                <strong><?= number_format((float) $train['profit_factor'], 2) ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Combined Full History Card -->
            <div class="col-md-4 col-12">
                <div class="card border-0 shadow-sm h-100 bg-dark bg-opacity-10 border-top border-dark border-3">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="badge bg-dark text-white px-2 py-1">KESELURUHAN (FULL DATA)</span>
                            <small class="text-muted fw-bold">
                                <?= (int) $comb['total_signals'] ?> Tuntas<?php if (!empty($comb['open_signals'])): ?> &bull; <span class="text-warning-emphasis"><?= (int) $comb['open_signals'] ?> Open</span><?php endif; ?>
                            </small>
                        </div>
                        <div class="h3 mb-0 fw-bold text-dark">
                            <?= ($comb['total_net_return'] >= 0 ? '+' : '') . number_format((float) $comb['total_net_return'], 2) ?>% <small class="fs-6 text-muted fw-normal">Kumulatif</small>
                        </div>
                        <div class="small mt-2 text-dark">
                            <div class="d-flex justify-content-between">
                                <span>Hit Target TP1 (<?= Html::encode($rLabels['tp1']) ?>):</span>
                                <strong class="text-success"><?= number_format((float) $comb['tp1_hit_rate'], 1) ?>%</strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Hit Target TP2 (<?= Html::encode($rLabels['tp2']) ?>):</span>
                                <strong class="text-success"><?= number_format((float) $comb['tp2_hit_rate'], 1) ?>%</strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Hit SL / Rata Hold:</span>
                                <strong><span class="text-danger"><?= number_format((float) $comb['sl_hit_rate'], 1) ?>%</span> &bull; <?= number_format((float) ($comb['avg_holding_bars'] ?? 0), 1) ?> bar</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Forward Return Horizon Table: +3, +5, +10, +20 Candle -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-light py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h6 class="mb-0 fw-bold text-dark">
                    <?= \app\helpers\SvgHelper::icon('clock-history') ?> Pertumbuhan Harga Pasca Sinyal Stochastic Muncul (Forward Horizons)
                </h6>
                <?php if (!empty($comb['mfe_p35']) && !empty($comb['mfe_p60'])): ?>
                    <span class="badge bg-success-subtle text-success border border-success">
                        Kuantil MFE Empiris (P35 / P60 / P80): +<?= number_format((float) $comb['mfe_p35'], 1) ?>% / +<?= number_format((float) $comb['mfe_p60'], 1) ?>% / +<?= number_format((float) ($comb['mfe_p80'] ?? 0), 1) ?>%
                    </span>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-center">
                    <thead class="table-light small text-uppercase">
                        <tr>
                            <th class="text-start ps-3">Horizon Pengujian</th>
                            <th>Win Rate (+Harga)</th>
                            <th>Rata-Rata Net Return (%)</th>
                            <th>Peak Potensial (MFE)</th>
                            <th>Drawdown Terdalam (MAE)</th>
                            <th>Status Kehandalan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $horizons = [
                            ['ret_3d', 'Dalam 3 Candle Berikutnya (+3)', 0.45, 0.55, 55, 'Cepat Bereaksi', 'Konsolidasi'],
                            ['ret_5d', 'Dalam 5 Candle Berikutnya (+5)', 0.70, 0.75, 55, 'Momentum Reversal', 'Wajar'],
                            ['ret_10d', 'Dalam 10 Candle Berikutnya (+10)', 0.90, 0.90, 55, 'Swing Optimal', 'Evaluasi'],
                            ['ret_20d', 'Dalam 20 Candle Berikutnya (+20)', 1.00, 1.00, 50, 'Trend Continuation', 'Evaluasi Lanjutan'],
                        ];
                        foreach ($horizons as [$hKey, $hTitle, $mfeFactor, $maeFactor, $wrMin, $okLbl, $waitLbl]):
                            $hStat = $comb[$hKey] ?? ['win_rate' => 0.0, 'avg_net' => 0.0];
                        ?>
                        <tr>
                            <td class="text-start ps-3 fw-bold">
                                <?= \app\helpers\SvgHelper::icon('arrow-right-short') ?> <?= Html::encode($hTitle) ?>
                            </td>
                            <td>
                                <span class="badge bg-<?= $hStat['win_rate'] >= 50 ? 'success' : 'secondary' ?>">
                                    <?= number_format((float) $hStat['win_rate'], 1) ?>%
                                </span>
                            </td>
                            <td class="fw-bold <?= $hStat['avg_net'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                <?= ($hStat['avg_net'] >= 0 ? '+' : '') . number_format((float) $hStat['avg_net'], 2) ?>%
                            </td>
                            <td class="text-success small">+<?= number_format((float) $comb['avg_mfe'] * $mfeFactor, 2) ?>%</td>
                            <td class="text-danger small"><?= number_format((float) $comb['avg_mae'] * $maeFactor, 2) ?>%</td>
                            <td>
                                <span class="badge bg-light text-dark border"><?= $hStat['win_rate'] >= $wrMin ? $okLbl : $waitLbl ?></span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Sampel Eksekusi Historis -->
        <?php if (!empty($trades)): ?>
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-light py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark">
                        <?= \app\helpers\SvgHelper::icon('list-check') ?> Sampel Eksekusi Sinyal Stochastic Historis (20 Terakhir)
                    </h6>
                    <small class="text-muted">Total teruji: <?= (int) $comb['total_signals'] ?> trade tuntas &bull; Exit: Tunggu Minimal TP1 atau Stop Loss</small>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light text-muted text-uppercase">
                            <tr>
                                <th class="ps-3">Tanggal Sinyal</th>
                                <th>Setup / Pola</th>
                                <th>%K / %D</th>
                                <th>Harga Beli</th>
                                <th>Stop Loss</th>
                                <th>TP1 / TP2</th>
                                <th>Hasil Selesai</th>
                                <th>Holding</th>
                                <th>Net Return</th>
                                <th class="pe-3 text-end">MAE / MFE</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($trades as $t): ?>
                                <tr>
                                    <td class="ps-3 text-nowrap">
                                        <strong><?= Html::encode($t['date'] ?? '-') ?></strong>
                                        <span class="badge bg-<?= ($t['split_type'] ?? '') === 'test' ? 'success' : 'primary' ?>-subtle text-<?= ($t['split_type'] ?? '') === 'test' ? 'success' : 'primary' ?> border" style="font-size:0.65rem;">
                                            <?= strtoupper($t['split_type'] ?? 'TRAIN') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?= $t['badge_class'] ?? 'primary' ?>">
                                            <?= Html::encode($t['signal_name'] ?? 'Stochastic Rebound') ?>
                                        </span>
                                    </td>
                                    <td><?= number_format((float) ($t['k_at_signal'] ?? 0), 1) ?> / <?= number_format((float) ($t['d_at_signal'] ?? 0), 1) ?></td>
                                    <td class="fw-bold">$<?= number_format((float) ($t['entry_price'] ?? 0), 2) ?></td>
                                    <td class="text-danger">$<?= number_format((float) ($t['stop_loss'] ?? 0), 2) ?></td>
                                    <td>
                                        <span class="text-success">$<?= number_format((float) ($t['target_tp1'] ?? 0), 2) ?></span> /
                                        <span class="text-primary">$<?= number_format((float) ($t['target_tp2'] ?? 0), 2) ?></span>
                                    </td>
                                    <td>
                                        <?php if (!empty($t['hit_tp2'])): ?>
                                            <span class="badge bg-primary">HIT TP2 (+<?= number_format((float) ($t['tp2_gain_pct'] ?? 0), 1) ?>%)</span>
                                        <?php elseif (($t['exit_reason'] ?? '') === 'TP1_TRAILING_BEP' || ($t['exit_reason'] ?? '') === 'TP1_PARTIAL_BEP'): ?>
                                            <span class="badge bg-success">TP1 + BEP</span>
                                        <?php elseif (!empty($t['hit_tp1'])): ?>
                                            <span class="badge bg-success">HIT TP1 (+<?= number_format((float) ($t['tp1_gain_pct'] ?? 0), 1) ?>%)</span>
                                        <?php elseif (!empty($t['hit_sl'])): ?>
                                            <span class="badge bg-danger">HIT STOP LOSS</span>
                                        <?php elseif (($t['exit_reason'] ?? '') === 'OPEN_POSITION' || !empty($t['is_open'])): ?>
                                            <span class="badge bg-warning text-dark">⏳ MASIH OPEN (Belum TP1/SL)</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">TIME EXIT</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= (int) ($t['holding_bars'] ?? 1) ?> Bar</td>
                                    <td class="fw-bold <?= ($t['trade_net_ret'] ?? 0) >= 0 ? 'text-success' : 'text-danger' ?>">
                                        <?= (($t['trade_net_ret'] ?? 0) >= 0 ? '+' : '') . number_format((float) ($t['trade_net_ret'] ?? 0), 2) ?>%
                                    </td>
                                    <td class="pe-3 text-end text-nowrap">
                                        <span class="text-danger small"><?= number_format((float) ($t['mae_pct'] ?? 0), 1) ?>%</span> /
                                        <span class="text-success small">+<?= number_format((float) ($t['mfe_pct'] ?? 0), 1) ?>%</span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-light border mb-0 text-center py-3">
                <span class="text-muted">Tidak ada sinyal Stochastic historis yang terpicu dalam rentang pengujian <?= (int) $p['totalBarsLoaded'] ?> bar ini.</span>
            </div>
        <?php endif; ?>
    </div>
</div>
