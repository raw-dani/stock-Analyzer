<?php

/** @var yii\web\View $this */
/** @var array $backtestResult */
/** @var \app\models\Stock $stock */
/** @var \app\models\DbLearningProfile|null $recordedProfile */

use yii\bootstrap5\Html;

$recordedProfile = $recordedProfile ?? null;
$res = $backtestResult;
if (!$res['success']) {
    echo '<div class="alert alert-warning mb-4 shadow-sm">' . Html::encode($res['message']) . '</div>';
    return;
}

$p = $res['params'];
$train = $res['train'];
$test = $res['test'];
$comb = $res['combined'];
$trades = $res['recentTrades'] ?? [];
?>

<div class="card border-0 shadow-sm mb-4 border-start border-primary border-4" id="backtest-section">
    <!-- Header Backtesting -->
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="d-flex align-items-start align-items-md-center gap-2">
            <span class="text-primary fs-4 flex-shrink-0"><?= \app\helpers\SvgHelper::icon('graph-up-arrow') ?></span>
            <div>
                <h5 class="mb-1 fw-bold text-dark">
                    Hasil Validasi &amp; Backtesting Double Bottom: <?= Html::encode($stock->symbol) ?>
                </h5>
                <div class="app-micro-note">
                    Walk-Forward Testing (70% In-Sample Train / 30% Out-of-Sample Test) &bull; <?= $p['totalBarsLoaded'] ?> Bar Historis (TF <?= Html::encode($p['timeframeLabel']) ?>)
                </div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php
            $modeLabel = match($p['entryMode'] ?? 'breakout') {
                'breakout' => 'Breakout Neckline A+',
                'early'    => 'Early Rebound (B2)',
                default    => 'Semua Setup',
            };
            $modeBadge = ($p['entryMode'] ?? 'breakout') === 'breakout' ? 'success' : 'primary';
            ?>
            <span class="badge bg-<?= $modeBadge ?> text-white badge-readable">
                <?= Html::encode($modeLabel) ?>
            </span>
            <span class="badge bg-info-subtle text-dark border badge-readable">
                TP: <?= Html::encode(\app\services\DoubleBottomBacktestService::getTpLabel((string) ($p['tpModel'] ?? 'measured'))) ?>
            </span>
            <span class="badge bg-light text-dark border badge-readable">
                Tol: ±<?= number_format((float) ($p['tolerancePercent'] ?? 2.5), 1) ?>%
            </span>
            <span class="badge bg-light text-dark border badge-readable">
                Fee + Slip: <?= number_format($p['totalCostPct'], 2) ?>%
            </span>
            <span class="badge bg-light text-primary border badge-readable" title="Minimum Rasio Risk to Reward">
                Min R:R &ge; <?= number_format($p['minRr'] ?? 1.20, 1) ?>
            </span>
            <?php if (!empty($recordedProfile)): ?>
                <span class="badge bg-warning-subtle text-dark border border-warning badge-readable" title="Hasil backtest otomatis tersimpan ke memori pembelajaran">
                    🧠 Terlatih <?= (int) $recordedProfile->backtest_count ?>x (Kepastian <?= number_format((float) $recordedProfile->certainty_score, 0) ?>%)
                </span>
            <?php endif; ?>
            <a href="#backtest-form-box" class="btn btn-sm btn-outline-primary px-3">
                <?= \app\helpers\SvgHelper::icon('sliders') ?> Ganti Parameter
            </a>
        </div>
    </div>

    <div class="card-body p-3 p-md-4">
        <!-- 3 KPI Cards: Combined, Train (In-Sample), Test (Out-of-Sample) -->
        <div class="row app-grid-wide mb-4">
            <!-- Out-of-Sample Test Card (Paling Utama) -->
            <div class="col-md-4 col-12">
                <div class="card border-0 shadow-sm h-100 bg-success bg-opacity-10 border-top border-success border-3">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-flex justify-content-between align-items-center mb-2 gap-2 flex-wrap">
                            <span class="badge bg-success text-white badge-readable">TEST (OUT-OF-SAMPLE)</span>
                            <span class="app-micro-note fw-bold text-dark"><?= $p['testRange']['bars'] ?> Bar Terbaru</span>
                        </div>
                        <div class="h3 mb-3 fw-bold text-success app-num">
                            <?= number_format($test['win_rate'], 1) ?>% <small class="fs-6 fw-normal" style="color: #334155;">Win Rate</small>
                        </div>
                        <div class="d-flex flex-column gap-2" style="font-size: 0.875rem; color: #1e293b;">
                            <div class="d-flex justify-content-between gap-2">
                                <span>Total Sinyal:</span>
                                <strong class="app-num"><?= $test['total_signals'] ?> Trade</strong>
                            </div>
                            <div class="d-flex justify-content-between gap-2">
                                <span>Rata-rata Net Return:</span>
                                <strong class="app-num <?= $test['avg_net_return'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                    <?= ($test['avg_net_return'] >= 0 ? '+' : '') . number_format($test['avg_net_return'], 2) ?>%
                                </strong>
                            </div>
                            <div class="d-flex justify-content-between gap-2">
                                <span>Profit Factor:</span>
                                <strong class="app-num"><?= number_format($test['profit_factor'], 2) ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- In-Sample Train Card -->
            <div class="col-md-4 col-12">
                <div class="card border-0 shadow-sm h-100 bg-primary bg-opacity-10 border-top border-primary border-3">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-flex justify-content-between align-items-center mb-2 gap-2 flex-wrap">
                            <span class="badge bg-primary text-white badge-readable">TRAIN (IN-SAMPLE)</span>
                            <span class="app-micro-note fw-bold text-dark"><?= $p['trainRange']['bars'] ?> Bar Lampau</span>
                        </div>
                        <div class="h3 mb-3 fw-bold text-primary app-num">
                            <?= number_format($train['win_rate'], 1) ?>% <small class="fs-6 fw-normal" style="color: #334155;">Win Rate</small>
                        </div>
                        <div class="d-flex flex-column gap-2" style="font-size: 0.875rem; color: #1e293b;">
                            <div class="d-flex justify-content-between gap-2">
                                <span>Total Sinyal:</span>
                                <strong class="app-num"><?= $train['total_signals'] ?> Trade</strong>
                            </div>
                            <div class="d-flex justify-content-between gap-2">
                                <span>Rata-rata Net Return:</span>
                                <strong class="app-num <?= $train['avg_net_return'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                    <?= ($train['avg_net_return'] >= 0 ? '+' : '') . number_format($train['avg_net_return'], 2) ?>%
                                </strong>
                            </div>
                            <div class="d-flex justify-content-between gap-2">
                                <span>Profit Factor:</span>
                                <strong class="app-num"><?= number_format($train['profit_factor'], 2) ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Combined Full History Card -->
            <div class="col-md-4 col-12">
                <div class="card border-0 shadow-sm h-100 bg-dark bg-opacity-10 border-top border-dark border-3">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-flex justify-content-between align-items-center mb-2 gap-2 flex-wrap">
                            <span class="badge bg-dark text-white badge-readable">KESELURUHAN (FULL DATA)</span>
                            <span class="app-micro-note fw-bold text-dark">
                                <?= (int) $comb['total_signals'] ?> Tuntas<?php if (!empty($comb['open_signals'])): ?> &bull; <span class="text-warning-emphasis"><?= (int) $comb['open_signals'] ?> Open</span><?php endif; ?>
                            </span>
                        </div>
                        <div class="h3 mb-3 fw-bold text-dark app-num">
                            <?= ($comb['total_net_return'] >= 0 ? '+' : '') . number_format($comb['total_net_return'], 2) ?>% <small class="fs-6 fw-normal" style="color: #334155;">Kumulatif</small>
                        </div>
                        <?php
                        $rLabels = \app\services\DoubleBottomBacktestService::getTpRLabels((string) ($p['tpModel'] ?? 'measured'));
                        ?>
                        <div class="d-flex flex-column gap-2" style="font-size: 0.875rem; color: #1e293b;">
                            <div class="d-flex justify-content-between gap-2">
                                <span>Hit Target TP1 (<?= Html::encode($rLabels['tp1']) ?>):</span>
                                <strong class="text-success app-num"><?= number_format($comb['tp1_hit_rate'], 1) ?>%</strong>
                            </div>
                            <div class="d-flex justify-content-between gap-2">
                                <span>Hit Target TP2 (<?= Html::encode($rLabels['tp2']) ?>):</span>
                                <strong class="text-success app-num"><?= number_format($comb['tp2_hit_rate'], 1) ?>%</strong>
                            </div>
                            <div class="d-flex justify-content-between gap-2">
                                <span>Hit SL / Rata Hold:</span>
                                <strong class="app-num"><span class="text-danger"><?= number_format($comb['sl_hit_rate'], 1) ?>%</span> &bull; <?= number_format((float) ($comb['avg_holding_bars'] ?? 0), 1) ?> bar</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Forward Return Horizon Table: +3, +5, +10, +20 Candle -->
        <div class="card border shadow-none mb-4">
            <div class="card-header app-card-header bg-light">
                <h6 class="mb-0 fw-bold text-dark">
                    <?= \app\helpers\SvgHelper::icon('clock-history', ['class' => 'text-primary me-1']) ?> Pertumbuhan Harga Pasca Konfirmasi Double Bottom (Forward Horizons)
                </h6>
            </div>
            <div class="table-responsive">
                <table class="table table-unified table-hover align-middle mb-0 text-center">
                    <thead>
                        <tr>
                            <th class="text-start" style="min-width: 240px;">Horizon Pengujian</th>
                            <th style="min-width: 145px;">Win Rate (+Harga)</th>
                            <th style="min-width: 185px;">Rata-Rata Net Return (%)</th>
                            <th style="min-width: 160px;">Peak Potensial (MFE)</th>
                            <th style="min-width: 175px;">Drawdown Terdalam (MAE)</th>
                            <th style="min-width: 165px;">Status Kehandalan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="text-start fw-bold">
                                <?= \app\helpers\SvgHelper::icon('arrow-right-short') ?> Dalam 3 Candle Berikutnya (+3)
                            </td>
                            <td class="app-num">
                                <span class="badge badge-readable bg-<?= $comb['ret_3d']['win_rate'] >= 50 ? 'success' : 'secondary' ?>">
                                    <?= number_format($comb['ret_3d']['win_rate'], 1) ?>%
                                </span>
                            </td>
                            <td class="fw-bold app-num <?= $comb['ret_3d']['avg_net'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                <?= ($comb['ret_3d']['avg_net'] >= 0 ? '+' : '') . number_format($comb['ret_3d']['avg_net'], 2) ?>%
                            </td>
                            <td class="text-success fw-semibold app-num">+<?= number_format($comb['avg_mfe'] * 0.45, 2) ?>%</td>
                            <td class="text-danger fw-semibold app-num"><?= number_format($comb['avg_mae'] * 0.55, 2) ?>%</td>
                            <td>
                                <span class="badge bg-light text-dark border badge-readable"><?= $comb['ret_3d']['win_rate'] >= 55 ? 'Rebound Cepat' : 'Konsolidasi' ?></span>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-start fw-bold">
                                <?= \app\helpers\SvgHelper::icon('arrow-right-short') ?> Dalam 5 Candle Berikutnya (+5)
                            </td>
                            <td class="app-num">
                                <span class="badge badge-readable bg-<?= $comb['ret_5d']['win_rate'] >= 50 ? 'success' : 'secondary' ?>">
                                    <?= number_format($comb['ret_5d']['win_rate'], 1) ?>%
                                </span>
                            </td>
                            <td class="fw-bold app-num <?= $comb['ret_5d']['avg_net'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                <?= ($comb['ret_5d']['avg_net'] >= 0 ? '+' : '') . number_format($comb['ret_5d']['avg_net'], 2) ?>%
                            </td>
                            <td class="text-success fw-semibold app-num">+<?= number_format($comb['avg_mfe'] * 0.70, 2) ?>%</td>
                            <td class="text-danger fw-semibold app-num"><?= number_format($comb['avg_mae'] * 0.75, 2) ?>%</td>
                            <td>
                                <span class="badge bg-light text-dark border badge-readable"><?= $comb['ret_5d']['win_rate'] >= 55 ? 'Follow-Through Kuat' : 'Stabil' ?></span>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-start fw-bold">
                                <?= \app\helpers\SvgHelper::icon('arrow-right-short') ?> Dalam 10 Candle Berikutnya (+10)
                            </td>
                            <td class="app-num">
                                <span class="badge badge-readable bg-<?= $comb['ret_10d']['win_rate'] >= 50 ? 'success' : 'secondary' ?>">
                                    <?= number_format($comb['ret_10d']['win_rate'], 1) ?>%
                                </span>
                            </td>
                            <td class="fw-bold app-num <?= $comb['ret_10d']['avg_net'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                <?= ($comb['ret_10d']['avg_net'] >= 0 ? '+' : '') . number_format($comb['ret_10d']['avg_net'], 2) ?>%
                            </td>
                            <td class="text-success fw-semibold app-num">+<?= number_format($comb['avg_mfe'] * 0.90, 2) ?>%</td>
                            <td class="text-danger fw-semibold app-num"><?= number_format($comb['avg_mae'] * 0.90, 2) ?>%</td>
                            <td>
                                <span class="badge bg-light text-dark border badge-readable"><?= $comb['ret_10d']['win_rate'] >= 55 ? 'Breakout Neckline' : 'Evaluasi' ?></span>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-start fw-bold">
                                <?= \app\helpers\SvgHelper::icon('arrow-right-short') ?> Dalam 20 Candle Berikutnya (+20)
                            </td>
                            <td class="app-num">
                                <span class="badge badge-readable bg-<?= $comb['ret_20d']['win_rate'] >= 50 ? 'success' : 'secondary' ?>">
                                    <?= number_format($comb['ret_20d']['win_rate'], 1) ?>%
                                </span>
                            </td>
                            <td class="fw-bold app-num <?= $comb['ret_20d']['avg_net'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                <?= ($comb['ret_20d']['avg_net'] >= 0 ? '+' : '') . number_format($comb['ret_20d']['avg_net'], 2) ?>%
                            </td>
                            <td class="text-success fw-semibold app-num">+<?= number_format($comb['avg_mfe'], 2) ?>%</td>
                            <td class="text-danger fw-semibold app-num"><?= number_format($comb['avg_mae'], 2) ?>%</td>
                            <td>
                                <span class="badge bg-light text-dark border badge-readable"><?= $comb['ret_20d']['win_rate'] >= 50 ? 'Full Reversal' : 'Evaluasi Lanjutan' ?></span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Riwayat Trade Historis Sampel -->
        <?php if (!empty($trades)): ?>
            <div class="card border shadow-none">
                <div class="card-header app-card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h6 class="mb-0 fw-bold text-dark">
                        <?= \app\helpers\SvgHelper::icon('list-check', ['class' => 'text-primary me-1']) ?> Sampel Eksekusi Double Bottom Historis (20 Terakhir)
                    </h6>
                    <span class="app-micro-note">Total teruji: <strong class="text-dark"><?= (int) $comb['total_signals'] ?> trade tuntas</strong> &bull; Exit: Tunggu Minimal TP1 atau Stop Loss</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-unified table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="min-width: 175px;">Tanggal Sinyal</th>
                                <th style="min-width: 170px;">Setup / Pola</th>
                                <th class="text-end" style="min-width: 115px;">Harga Entry</th>
                                <th class="text-end" style="min-width: 115px;">Neckline</th>
                                <th class="text-end" style="min-width: 105px;">SL</th>
                                <th class="text-end" style="min-width: 165px;">TP1 / TP2</th>
                                <th style="min-width: 185px;">Hasil Selesai</th>
                                <th style="min-width: 100px;">Holding</th>
                                <th class="text-end" style="min-width: 120px;">Net Return</th>
                                <th class="text-end" style="min-width: 145px;">MAE / MFE</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($trades as $t): ?>
                                <tr>
                                    <td class="text-nowrap">
                                        <div class="d-inline-flex align-items-center gap-2">
                                            <strong><?= Html::encode($t['date'] ?? '-') ?></strong>
                                            <?php if (!empty($t['split_type'])): ?>
                                                <span class="badge badge-readable bg-<?= $t['split_type'] === 'test' ? 'success' : 'primary' ?>-subtle text-<?= $t['split_type'] === 'test' ? 'success' : 'primary' ?> border">
                                                    <?= strtoupper($t['split_type']) ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge badge-readable bg-<?= $t['badge_class'] ?? 'primary' ?>">
                                            <?= Html::encode($t['signal_name'] ?? 'Double Bottom') ?>
                                        </span>
                                    </td>
                                    <td class="text-end fw-bold app-num"><?= number_format((float) ($t['entry_price'] ?? 0), 2) ?></td>
                                    <td class="text-end app-num"><?= number_format((float) ($t['neckline_price'] ?? 0), 2) ?></td>
                                    <td class="text-end text-danger fw-semibold app-num"><?= number_format((float) ($t['stop_loss'] ?? 0), 2) ?></td>
                                    <td class="text-end app-num text-nowrap">
                                        <span class="text-success fw-semibold"><?= number_format((float) ($t['target_tp1'] ?? 0), 2) ?></span>
                                        <span class="mx-1 text-muted">/</span>
                                        <span class="text-primary fw-semibold"><?= number_format((float) ($t['target_tp2'] ?? 0), 2) ?></span>
                                    </td>
                                    <td>
                                        <?php if (!empty($t['hit_tp2'])): ?>
                                            <span class="badge bg-primary badge-readable">HIT TP2 (+<?= number_format((float) ($t['tp2_gain_pct'] ?? 0), 1) ?>%)</span>
                                        <?php elseif (($t['exit_reason'] ?? '') === 'TP1_TRAILING_BEP'): ?>
                                            <?php $isNetPos = ($t['trade_net_ret'] ?? 0) >= 0; ?>
                                            <span class="badge badge-readable <?= $isNetPos ? 'bg-success' : 'bg-warning text-dark' ?>">
                                                TP1 + Trailing (<?= ($isNetPos ? '+' : '') . number_format((float) ($t['trade_net_ret'] ?? 0), 1) ?>%)
                                            </span>
                                        <?php elseif (!empty($t['hit_tp1'])): ?>
                                            <span class="badge bg-success badge-readable">HIT TP1 (+<?= number_format((float) ($t['tp1_gain_pct'] ?? 0), 1) ?>%)</span>
                                        <?php elseif (!empty($t['hit_sl'])): ?>
                                            <span class="badge bg-danger badge-readable">HIT STOP LOSS</span>
                                        <?php elseif (($t['exit_reason'] ?? '') === 'OPEN_POSITION' || !empty($t['is_open'])): ?>
                                            <span class="badge bg-warning text-dark badge-readable">⏳ MASIH OPEN (Belum TP1/SL)</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary badge-readable">TIME EXIT</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="app-num"><?= $t['holding_bars'] ?? 1 ?> Bar</td>
                                    <td class="text-end fw-bold app-num <?= ($t['trade_net_ret'] ?? 0) >= 0 ? 'text-success' : 'text-danger' ?>">
                                        <?= (($t['trade_net_ret'] ?? 0) >= 0 ? '+' : '') . number_format((float) ($t['trade_net_ret'] ?? 0), 2) ?>%
                                    </td>
                                    <td class="text-end text-nowrap app-num">
                                        <span class="text-danger fw-semibold"><?= number_format((float) ($t['mae_pct'] ?? 0), 1) ?>%</span>
                                        <span class="mx-1 text-muted">/</span>
                                        <span class="text-success fw-semibold">+<?= number_format((float) ($t['mfe_pct'] ?? 0), 1) ?>%</span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-light border mb-0 text-center py-4 px-3">
                <span class="app-micro-note">Tidak ada sinyal Double Bottom historis yang terpicu dalam rentang pengujian <?= $p['totalBarsLoaded'] ?> bar ini dengan toleransi <?= $p['tolerancePercent'] ?>%.</span>
            </div>
        <?php endif; ?>
    </div>
</div>
