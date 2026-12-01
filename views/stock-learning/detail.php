<?php

declare(strict_types=1);

/** @var yii\web\View $this */
/** @var app\models\Stock $stock */
/** @var app\models\StockLearningRun|null $latestRun */
/** @var array $generations */
/** @var array|null $currentSignal */
/** @var array $simulatedTrades */
/** @var array $strategies */
/** @var array $timeframes */
/** @var app\models\StockLearningRun[] $allRunsForStock */

use app\assets\ChartAsset;
use yii\bootstrap5\Html;
use yii\helpers\Url;

ChartAsset::register($this);

$this->title = 'Hasil Pembelajaran Strategi: ' . $stock->symbol;
$this->params['breadcrumbs'][] = ['label' => 'Stock Learning Engine', 'url' => ['index']];
$this->params['breadcrumbs'][] = $stock->symbol;

$chartId = 'convergence-chart-' . $stock->id;
$params = $latestRun ? $latestRun->getDecodedParams() : [];
$simulatedTrades = $simulatedTrades ?? [];

// Siapkan data untuk ECharts Konvergensi
$genNumbers = [];
$bestFitnessData = [];
$avgFitnessData = [];
$winRateData = [];

foreach ($generations as $g) {
    $genNumbers[] = 'Gen ' . $g['generation'];
    $bestFitnessData[] = round((float) $g['best_fitness'], 2);
    $avgFitnessData[] = round((float) $g['avg_fitness'], 2);
    $winRateData[] = round((float) $g['best_win_rate'], 1);
}
?>

<div class="container-fluid px-0">
    <!-- Header Section -->
    <div class="card border-0 shadow-sm mb-4 app-hero-header">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
                <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 780px;">
                    <div class="app-hero-icon text-primary bg-primary bg-opacity-10 flex-shrink-0">
                        <i class="bi bi-cpu"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                            <h1 class="app-hero-title mb-0"><?= Html::encode($stock->symbol) ?></h1>
                            <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($stock->name ?? '') ?></span>
                            <?php if ($latestRun): ?>
                                <span class="badge bg-primary-subtle text-primary border border-primary badge-readable app-num">
                                    <i class="bi bi-hash"></i>Sesi #<?= $latestRun->id ?>
                                </span>
                                <?php if ($latestRun->status === 'completed'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success badge-readable">
                                        <i class="bi bi-check-circle-fill me-1"></i>Model Terlatih (<?= $latestRun->generation_max ?> Gen)
                                    </span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                            Optimasi parameter trading adaptif menggunakan Algoritma Genetika dan validasi Walk-Forward Out-of-Sample.
                        </p>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                    <a href="<?= Url::to(['/stock/view', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-info text-dark btn-sm shadow-sm px-3">
                        <i class="bi bi-graph-up me-1"></i> Chart Saham
                    </a>
                    <a href="<?= Url::to(['index']) ?>" class="btn btn-outline-secondary btn-sm shadow-sm px-3">
                        <i class="bi bi-arrow-left me-1"></i> Semua Model
                    </a>
                </div>
            </div>
        </div>
    </div>

    <?php if (!$latestRun || $latestRun->status !== 'completed'): ?>
        <!-- Alert Belum Pernah Dilatih -->
        <div class="card border-0 shadow-sm rounded-4 mb-4 text-center py-5 px-3">
            <div class="card-body">
                <i class="bi bi-cpu fs-1 text-primary opacity-50 mb-3 d-block"></i>
                <h5 class="fw-bold text-dark mb-2">Saham Ini Belum Memiliki Model Pembelajaran</h5>
                <p class="app-micro-note mb-4 mx-auto" style="max-width: 550px;">
                    Jalankan simulasi untuk menemukan kombinasi indikator, rasio take-profit, dan stop-loss yang terbukti menghasilkan akurasi tertinggi untuk <strong class="text-dark"><?= Html::encode($stock->symbol) ?></strong>.
                </p>
                <div class="d-inline-block text-start p-4 bg-light rounded-4 border shadow-xs" style="max-width: 640px; width: 100%;">
                    <?= Html::beginForm(['/stock-learning/run'], 'post', ['class' => 'row app-grid-wide align-items-end']) ?>
                        <?= Html::hiddenInput('symbol', $stock->symbol) ?>
                        <div class="col-md-4 col-12">
                            <label class="form-label mb-2">Strategi Basis</label>
                            <?= Html::dropDownList('strategy', 'stochastic', $strategies, ['class' => 'form-select form-select-sm']) ?>
                        </div>
                        <div class="col-md-4 col-6">
                            <label class="form-label mb-2">Timeframe</label>
                            <?= Html::dropDownList('timeframe', 24, $timeframes, ['class' => 'form-select form-select-sm']) ?>
                        </div>
                        <div class="col-md-4 col-6">
                            <label class="form-label mb-2">Generasi Evolusi</label>
                            <?= Html::dropDownList('generations', 35, [20 => '20 Gen (Cepat)', 35 => '35 Gen (Optimal)', 60 => '60 Gen (Mendalam)'], ['class' => 'form-select form-select-sm']) ?>
                        </div>
                        <div class="col-12 text-center mt-2">
                            <?= Html::submitButton('<i class="bi bi-play-circle-fill me-1"></i> Mulai Pembelajaran Sekarang', ['class' => 'btn btn-primary fw-bold px-4 shadow-sm']) ?>
                        </div>
                    <?= Html::endForm() ?>
                </div>
            </div>
        </div>

        <!-- Rekomendasi Cara Mendapatkan Hasil Paling Maksimal -->
        <div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden" style="background: linear-gradient(135deg, #f8fafc 0%, #f0f7ff 100%); border: 1px solid #bae6fd !important;">
            <div class="card-header bg-transparent app-card-header border-bottom border-info border-opacity-25 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-primary p-2 rounded-circle shadow-xs">
                        <i class="bi bi-lightbulb-fill text-white fs-6"></i>
                    </span>
                    <div>
                        <h6 class="fw-bold mb-1 text-dark">Rekomendasi Cara Mendapatkan Hasil Paling Maksimal</h6>
                        <div class="app-micro-note">Untuk mendapatkan model dengan akurasi dan profitabilitas yang benar-benar handal:</div>
                    </div>
                </div>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="row app-grid-wide">
                    <div class="col-12 col-md-6 col-lg-3">
                        <div class="card h-100 border-0 rounded-3 shadow-xs p-3" style="background: #ffffff; border-top: 3px solid #0284c7 !important;">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <span class="badge bg-primary bg-opacity-10 text-primary p-2 rounded-2"><i class="bi bi-calendar-check fs-6"></i></span>
                                <h6 class="fw-bold text-dark mb-0" style="font-size: 0.92rem;">Prioritaskan Daily (1D)</h6>
                            </div>
                            <ul class="ps-3 mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                                <li class="mb-2">Data Daily memiliki <strong>500+ hari historis (2 tahun penuh)</strong> di database Anda.</li>
                                <li>Pembelajaran di Daily jauh lebih stabil, tahan banting, dan teruji di berbagai siklus pasar (bullish, bearish, dan sideways).</li>
                            </ul>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-lg-3">
                        <div class="card h-100 border-0 rounded-3 shadow-xs p-3" style="background: #ffffff; border-top: 3px solid #10b981 !important;">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <span class="badge bg-success bg-opacity-10 text-success p-2 rounded-2"><i class="bi bi-sliders fs-6"></i></span>
                                <h6 class="fw-bold text-dark mb-0" style="font-size: 0.92rem;">Ganti Strategi Sesuai Karakter Saham</h6>
                            </div>
                            <ul class="ps-3 mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                                <li class="mb-2">Jika saham sering <strong>swing / mantul di area jenuh</strong>: Pilih strategi <em>Stochastic Oscillator</em> atau <em>RSI Momentum</em>.</li>
                                <li>Jika saham <strong>tren kuat (trending)</strong>: Pilih strategi <em>Multi-Indicator Confluence</em>.</li>
                            </ul>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-lg-3">
                        <div class="card h-100 border-0 rounded-3 shadow-xs p-3" style="background: #ffffff; border-top: 3px solid #f59e0b !important;">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <span class="badge bg-warning bg-opacity-10 text-warning p-2 rounded-2"><i class="bi bi-graph-up-arrow fs-6"></i></span>
                                <h6 class="fw-bold text-dark mb-0" style="font-size: 0.92rem;">Fokus Profit Factor Tinggi</h6>
                            </div>
                            <ul class="ps-3 mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                                <li class="mb-2">Cari parameter dengan Profit Factor tinggi, bukan hanya Win Rate.</li>
                                <li>Model dengan Win Rate 55% tetapi <strong>Profit Factor 2.50</strong> jauh lebih menguntungkan daripada Win Rate 75% tetapi sekali kalah menghabiskan modal.</li>
                            </ul>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-lg-3">
                        <div class="card h-100 border-0 rounded-3 shadow-xs p-3" style="background: #ffffff; border-top: 3px solid #8b5cf6 !important;">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <span class="badge bg-purple bg-opacity-10 text-purple p-2 rounded-2" style="color: #8b5cf6; background: rgba(139,92,246,0.1);"><i class="bi bi-arrow-repeat fs-6"></i></span>
                                <h6 class="fw-bold text-dark mb-0" style="font-size: 0.92rem;">Cukup Latih 2–3 Kali per Saham</h6>
                            </div>
                            <ul class="ps-3 mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                                <li class="mb-2">Jalankan 1 kali dengan <strong>35 generasi</strong>. Jika ingin hasil lebih mendalam, jalankan 1 kali lagi dengan <strong>60 generasi</strong>.</li>
                                <li>Sistem kini otomatis memilih <strong>Model Terbaik</strong> di antara percobaan-percobaan tersebut.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>
        <!-- Sinyal Real-Time Card -->
        <?php if ($currentSignal !== null): ?>
            <?php
            $isSignalActive = !empty($currentSignal['is_active']);
            $cardBg = $isSignalActive 
                ? 'background: linear-gradient(135deg, #f0fdf4 0%, #e0f2fe 100%); border: 1px solid #bbf7d0 !important;' 
                : 'background: linear-gradient(135deg, #fffbeb 0%, #f8fafc 100%); border: 1px solid #fde68a !important;';
            ?>
            <div class="card border-0 shadow-sm rounded-4 mb-4" style="<?= $cardBg ?>">
                <div class="card-body p-3 p-md-4">
                    <div class="row app-grid-wide align-items-center">
                        <div class="col-xl-5 col-12">
                            <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                                <span class="badge bg-<?= $currentSignal['badge_class'] ?> px-3 py-2 fs-6">
                                    <i class="bi <?= $isSignalActive ? 'bi-lightning-charge-fill' : 'bi-hourglass-split' ?> me-1"></i>
                                    <?= Html::encode($currentSignal['title']) ?>
                                </span>
                                <span class="badge bg-white text-dark border badge-readable app-num">Data Per: <?= Html::encode($currentSignal['last_candle_date']) ?></span>
                            </div>
                            <h5 class="fw-bold text-dark mb-0">
                                <?= $isSignalActive 
                                    ? 'Setup Beli Terkonfirmasi — Siap Eksekusi Sesuai Parameter Optimal' 
                                    : 'Menunggu Kondisi Sinyal Terbentuk — Simpan Trading Plan Berikut' ?>
                            </h5>
                        </div>
                        <div class="col-xl-7 col-12">
                            <div class="row app-grid-wide text-center">
                                <div class="col-lg-3 col-6">
                                    <div class="app-stat-tile bg-white">
                                        <div class="app-label mb-1">HARGA PASAR (ENTRY)</div>
                                        <div class="fw-bold text-primary fs-5 app-num">$<?= number_format((float) $currentSignal['current_price'], 2) ?></div>
                                    </div>
                                </div>
                                <div class="col-lg-3 col-6">
                                    <div class="app-stat-tile bg-white">
                                        <div class="app-label text-success mb-1">TARGET PROFIT (+<?= $currentSignal['target_pct'] ?>%)</div>
                                        <div class="fw-bold text-success fs-5 app-num">$<?= number_format((float) $currentSignal['target_price'], 2) ?></div>
                                    </div>
                                </div>
                                <div class="col-lg-3 col-6">
                                    <div class="app-stat-tile bg-white">
                                        <div class="app-label text-danger mb-1">STOP LOSS (-<?= $currentSignal['stop_loss_pct'] ?>%)</div>
                                        <div class="fw-bold text-danger fs-5 app-num">$<?= number_format((float) $currentSignal['stop_loss'], 2) ?></div>
                                    </div>
                                </div>
                                <div class="col-lg-3 col-6">
                                    <div class="app-stat-tile bg-white">
                                        <div class="app-label mb-1">RISK : REWARD</div>
                                        <div class="fw-bold text-dark fs-5 app-num">1 : <?= $currentSignal['risk_reward'] ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($currentSignal['diagnostics']['conditions'])): ?>
                        <div class="mt-4 pt-3 border-top border-dark border-opacity-10">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <span class="fw-bold text-dark d-flex align-items-center gap-2" style="font-size: 0.94rem;">
                                    <i class="bi bi-ui-checks text-primary"></i> Checklist Syarat Sinyal Beli (Live Indikator Pasar):
                                </span>
                                <span class="app-micro-note fw-semibold"><?= Html::encode($currentSignal['diagnostics']['summary'] ?? '') ?></span>
                            </div>
                            <div class="row app-grid-wide">
                                <?php foreach ($currentSignal['diagnostics']['conditions'] as $cond): ?>
                                    <div class="col-md-6 col-12">
                                        <div class="app-stat-tile bg-white d-flex justify-content-between align-items-center gap-3">
                                            <div>
                                                <div class="fw-bold text-dark mb-1" style="font-size: 0.9rem;"><?= Html::encode($cond['label']) ?></div>
                                                <div class="app-micro-note app-num">
                                                    Saat ini: <strong class="text-dark"><?= Html::encode($cond['current']) ?></strong> &bull; Syarat: <?= Html::encode($cond['required']) ?>
                                                </div>
                                            </div>
                                            <div class="flex-shrink-0">
                                                <?php if ($cond['met']): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success badge-readable">
                                                        <i class="bi bi-check-circle-fill me-1"></i> Terpenuhi
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning-subtle text-dark border border-warning badge-readable">
                                                        <i class="bi bi-hourglass-split me-1"></i> Menunggu
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if (!$isSignalActive && !empty($currentSignal['diagnostics']['trigger_forecast'])): ?>
                                <div class="alert alert-light border mt-3 mb-0 py-2 px-3 app-micro-note d-flex align-items-center gap-2">
                                    <i class="bi bi-info-circle-fill text-primary fs-5 flex-shrink-0"></i>
                                    <span><strong class="text-dark">Kapan sinyal beli muncul?</strong> <?= Html::encode($currentSignal['diagnostics']['trigger_forecast']) ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- KPI Performance Grid -->
        <div class="row app-grid-wide mb-4">
            <div class="col-6 col-lg-3">
                <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-emerald">
                    <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                        <div>
                            <span class="kpi-label text-uppercase d-block mb-2">Out-of-Sample Win-Rate</span>
                            <div class="kpi-value app-num mb-0">
                                <?php if ($latestRun->oos_win_rate !== null): ?>
                                    <?php $oosVal = (float)$latestRun->oos_win_rate; ?>
                                    <span class="<?= $oosVal >= 60.0 ? 'text-success' : ($oosVal >= 40.0 ? 'text-primary' : 'text-danger') ?>">
                                        <?= number_format($oosVal, 1) ?>%
                                    </span>
                                <?php else: ?>
                                    <span class="fs-6 text-secondary">0 Trade di OOS</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="kpi-subtext app-micro-note">Akurasi validasi independen</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-cyan">
                    <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                        <div>
                            <span class="kpi-label text-uppercase d-block mb-2">In-Sample Win-Rate</span>
                            <div class="kpi-value text-primary app-num mb-0">
                                <?= number_format((float) $latestRun->is_win_rate, 1) ?>%
                            </div>
                        </div>
                        <div class="kpi-subtext app-micro-note">Akurasi dataset pelatihan</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-indigo">
                    <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                        <div>
                            <span class="kpi-label text-uppercase d-block mb-2">Profit Factor</span>
                            <div class="kpi-value text-primary app-num mb-0">
                                <?= ($latestRun->profit_factor !== null && (float)$latestRun->profit_factor > 0) ? number_format((float) $latestRun->profit_factor, 2) : '1.00' ?>
                            </div>
                        </div>
                        <div class="kpi-subtext app-micro-note">Rasio Gross Profit / Gross Loss</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-rose">
                    <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                        <div>
                            <span class="kpi-label text-uppercase d-block mb-2">Max Drawdown</span>
                            <div class="kpi-value text-danger app-num mb-0">
                                <?= ((float) $latestRun->max_drawdown > 0) ? '-' . number_format((float) $latestRun->max_drawdown, 1) . '%' : '0.0%' ?>
                            </div>
                        </div>
                        <div class="kpi-subtext app-micro-note">Risiko penurunan modal terdalam</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Convergence Chart & Optimal Parameters -->
        <div class="row app-grid-wide mb-4">
            <!-- Convergence Chart -->
            <div class="col-lg-8 col-12">
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-graph-up-arrow text-primary"></i>
                            <h6 class="fw-bold mb-0 text-dark">Grafik Konvergensi Generasi Evolusi (ECharts)</h6>
                        </div>
                        <span class="app-micro-note app-num"><?= count($generations) ?> Generasi Tercatat</span>
                    </div>
                    <div class="card-body p-3 p-md-4">
                        <div id="<?= $chartId ?>" style="width: 100%; height: 380px;"></div>
                    </div>
                </div>
            </div>

            <!-- Optimal Parameters Breakdown -->
            <div class="col-lg-4 col-12">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-header app-card-header">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-sliders text-warning"></i>
                            <h6 class="fw-bold mb-0 text-dark">Parameter Optimal Ditemukan</h6>
                        </div>
                    </div>
                    <div class="card-body p-3 p-md-4">
                        <div class="table-responsive">
                            <table class="table table-borderless app-kv-table align-middle mb-0">
                                <tbody>
                                    <?php foreach ($params as $k => $val): ?>
                                        <tr class="border-bottom">
                                            <td class="font-monospace"><?= Html::encode($k) ?></td>
                                            <td class="text-end">
                                                <span class="badge bg-light text-dark border badge-readable app-num">
                                                    <?= is_bool($val) ? ($val ? 'TRUE' : 'FALSE') : Html::encode((string) $val) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-4 pt-3 border-top">
                            <div class="app-label mb-2">Simulasi &amp; Komputasi:</div>
                            <div class="d-flex justify-content-between app-micro-note mb-1">
                                <span>Total Backtest:</span>
                                <strong class="text-dark app-num"><?= number_format($latestRun->total_evals) ?> kali</strong>
                            </div>
                            <div class="d-flex justify-content-between app-micro-note">
                                <span>Waktu Eksekusi:</span>
                                <strong class="text-dark app-num"><?= $latestRun->runtime_seconds ?> detik</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabel Log Transaksi Simulasi -->
        <?php if (!empty($simulatedTrades)): ?>
            <div class="table-card-unified mb-4">
                <div class="table-card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-clock-history text-primary"></i>
                        <h6 class="fw-bold mb-0 text-dark">Log Transaksi Simulasi Historis (In-Sample &amp; Out-of-Sample)</h6>
                    </div>
                    <span class="badge bg-secondary rounded-pill badge-readable app-num"><?= count($simulatedTrades) ?> Transaksi</span>
                </div>
                <div class="table-responsive" style="max-height: 440px; overflow-y: auto;">
                    <table class="table table-unified table-hover align-middle mb-0">
                        <thead class="sticky-top">
                            <tr>
                                <th style="min-width: 60px;">#</th>
                                <th style="min-width: 165px;">Segmen</th>
                                <th style="min-width: 155px;">Tanggal Masuk (Entry)</th>
                                <th style="min-width: 125px;">Harga Masuk</th>
                                <th style="min-width: 155px;">Tanggal Keluar (Exit)</th>
                                <th style="min-width: 125px;">Harga Keluar</th>
                                <th class="text-center" style="min-width: 100px;">Durasi</th>
                                <th style="min-width: 155px;">Alasan Keluar</th>
                                <th class="text-end" style="min-width: 125px;">PnL Bersih</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($simulatedTrades, 0, 30) as $idx => $t): ?>
                                <?php
                                $isWin = !empty($t['is_win']);
                                $pnlColor = $isWin ? 'text-success' : 'text-danger';
                                $segmentBadge = ($t['segment'] ?? '') === 'OUT_OF_SAMPLE' 
                                    ? '<span class="badge bg-success-subtle text-success border border-success badge-readable">OUT-OF-SAMPLE</span>'
                                    : '<span class="badge bg-primary-subtle text-primary border border-primary badge-readable">IN-SAMPLE</span>';
                                $reasonLabel = match ($t['exit_reason'] ?? '') {
                                    'TP_HIT' => '<span class="badge bg-success badge-readable">TARGET PROFIT</span>',
                                    'SL_HIT' => '<span class="badge bg-danger badge-readable">STOP LOSS</span>',
                                    default => '<span class="badge bg-secondary badge-readable">TIME EXIT</span>',
                                };
                                ?>
                                <tr>
                                    <td class="app-micro-note fw-semibold app-num"><?= $idx + 1 ?></td>
                                    <td><?= $segmentBadge ?></td>
                                    <td class="app-num text-nowrap"><?= Html::encode($t['entry_date'] ?? '-') ?></td>
                                    <td class="app-num fw-bold text-dark">$<?= number_format((float)($t['entry_price'] ?? 0), 2) ?></td>
                                    <td class="app-num text-nowrap"><?= Html::encode($t['exit_date'] ?? '-') ?></td>
                                    <td class="app-num fw-bold text-dark">$<?= number_format((float)($t['exit_price'] ?? 0), 2) ?></td>
                                    <td class="text-center app-micro-note fw-semibold app-num"><?= $t['hold_bars'] ?? 0 ?> bar</td>
                                    <td><?= $reasonLabel ?></td>
                                    <td class="text-end app-num fw-bold <?= $pnlColor ?>">
                                        <?= ($t['pnl_pct'] > 0 ? '+' : '') . number_format((float)$t['pnl_pct'], 2) ?>%
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- Rekomendasi Cara Mendapatkan Hasil Paling Maksimal -->
        <div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden" style="background: linear-gradient(135deg, #f8fafc 0%, #f0f7ff 100%); border: 1px solid #bae6fd !important;">
            <div class="card-header bg-transparent app-card-header border-bottom border-info border-opacity-25 d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-primary p-2 rounded-circle shadow-xs">
                        <i class="bi bi-lightbulb-fill text-white fs-6"></i>
                    </span>
                    <div>
                        <h6 class="fw-bold mb-1 text-dark">Rekomendasi Cara Mendapatkan Hasil Paling Maksimal</h6>
                        <div class="app-micro-note">Untuk mendapatkan model dengan akurasi dan profitabilitas yang benar-benar handal:</div>
                    </div>
                </div>
                <button class="btn btn-sm btn-outline-primary rounded-pill px-3 shadow-xs" type="button" data-bs-toggle="collapse" data-bs-target="#collapseDetailGuide" aria-expanded="true" aria-controls="collapseDetailGuide">
                    <i class="bi bi-chevron-down me-1"></i> Buka / Sembunyikan Panduan
                </button>
            </div>
            <div class="collapse show" id="collapseDetailGuide">
                <div class="card-body p-3 p-md-4">
                    <div class="row app-grid-wide">
                        <!-- Poin 1 -->
                        <div class="col-12 col-md-6 col-lg-3">
                            <div class="card h-100 border-0 rounded-3 shadow-xs p-3" style="background: #ffffff; border-top: 3px solid #0284c7 !important;">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="badge bg-primary bg-opacity-10 text-primary p-2 rounded-2"><i class="bi bi-calendar-check fs-6"></i></span>
                                    <h6 class="fw-bold text-dark mb-0" style="font-size: 0.92rem;">Prioritaskan Daily (1D)</h6>
                                </div>
                                <ul class="ps-3 mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                                    <li class="mb-2">Data Daily memiliki <strong>500+ hari historis (2 tahun penuh)</strong> di database Anda.</li>
                                    <li>Pembelajaran di Daily jauh lebih stabil, tahan banting, dan teruji di berbagai siklus pasar (bullish, bearish, dan sideways).</li>
                                </ul>
                            </div>
                        </div>

                        <!-- Poin 2 -->
                        <div class="col-12 col-md-6 col-lg-3">
                            <div class="card h-100 border-0 rounded-3 shadow-xs p-3" style="background: #ffffff; border-top: 3px solid #10b981 !important;">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="badge bg-success bg-opacity-10 text-success p-2 rounded-2"><i class="bi bi-sliders fs-6"></i></span>
                                    <h6 class="fw-bold text-dark mb-0" style="font-size: 0.92rem;">Ganti Strategi Sesuai Karakter Saham</h6>
                                </div>
                                <ul class="ps-3 mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                                    <li class="mb-2">Jika saham sering <strong>swing / mantul di area jenuh</strong>: Pilih strategi <em>Stochastic Oscillator</em> atau <em>RSI Momentum</em>.</li>
                                    <li>Jika saham <strong>tren kuat (trending)</strong>: Pilih strategi <em>Multi-Indicator Confluence</em>.</li>
                                </ul>
                            </div>
                        </div>

                        <!-- Poin 3 -->
                        <div class="col-12 col-md-6 col-lg-3">
                            <div class="card h-100 border-0 rounded-3 shadow-xs p-3" style="background: #ffffff; border-top: 3px solid #f59e0b !important;">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="badge bg-warning bg-opacity-10 text-warning p-2 rounded-2"><i class="bi bi-graph-up-arrow fs-6"></i></span>
                                    <h6 class="fw-bold text-dark mb-0" style="font-size: 0.92rem;">Cari Parameter Profit Factor Tinggi, Bukan Hanya Win Rate</h6>
                                </div>
                                <ul class="ps-3 mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                                    <li class="mb-2">Cari parameter dengan Profit Factor tinggi, bukan hanya Win Rate.</li>
                                    <li>Model dengan Win Rate 55% tetapi <strong>Profit Factor 2.50</strong> jauh lebih menguntungkan daripada Win Rate 75% tetapi sekali kalah menghabiskan semua profit.</li>
                                </ul>
                            </div>
                        </div>

                        <!-- Poin 4 -->
                        <div class="col-12 col-md-6 col-lg-3">
                            <div class="card h-100 border-0 rounded-3 shadow-xs p-3" style="background: #ffffff; border-top: 3px solid #8b5cf6 !important;">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="badge bg-purple bg-opacity-10 text-purple p-2 rounded-2" style="color: #8b5cf6; background: rgba(139,92,246,0.1);"><i class="bi bi-arrow-repeat fs-6"></i></span>
                                    <h6 class="fw-bold text-dark mb-0" style="font-size: 0.92rem;">Cukup Latih 2–3 Kali per Saham</h6>
                                </div>
                                <ul class="ps-3 mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                                    <li class="mb-2">Jalankan 1 kali dengan <strong>35 generasi</strong>. Jika ingin hasil lebih mendalam, jalankan 1 kali lagi dengan <strong>60 generasi</strong>.</li>
                                    <li>Sistem kini otomatis memilih <strong>Model Terbaik</strong> di antara percobaan-percobaan tersebut.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Form Latih Ulang (Re-Train) -->
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-header app-card-header">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-arrow-repeat text-primary"></i>
                    <h6 class="fw-bold mb-0 text-dark">Latih Ulang / Eksperimen Konfigurasi Baru</h6>
                </div>
            </div>
            <div class="card-body p-3 p-md-4">
                <?= Html::beginForm(['/stock-learning/run'], 'post', ['class' => 'row app-grid-wide align-items-end']) ?>
                    <?= Html::hiddenInput('symbol', $stock->symbol) ?>
                    <div class="col-lg-3 col-md-6 col-12">
                        <label class="form-label mb-2">Strategi Basis</label>
                        <?= Html::dropDownList('strategy', $latestRun->strategy_type, $strategies, ['class' => 'form-select form-select-sm']) ?>
                    </div>
                    <div class="col-lg-3 col-md-6 col-6">
                        <label class="form-label mb-2">Timeframe</label>
                        <?= Html::dropDownList('timeframe', $latestRun->timeframe, $timeframes, ['class' => 'form-select form-select-sm']) ?>
                    </div>
                    <div class="col-lg-3 col-md-6 col-6">
                        <label class="form-label mb-2">Generasi Evolusi</label>
                        <?= Html::dropDownList('generations', 35, [20 => '20 Gen (Cepat ~15s)', 35 => '35 Gen (Standar ~30s)', 60 => '60 Gen (Mendalam ~1m)', 100 => '100 Gen (Maksimal)'], ['class' => 'form-select form-select-sm']) ?>
                    </div>
                    <div class="col-lg-3 col-md-6 col-12 text-end">
                        <?= Html::submitButton('<i class="bi bi-play-circle-fill me-1"></i> Jalankan Ulang Pembelajaran', ['class' => 'btn btn-primary btn-sm w-100 fw-bold shadow-sm']) ?>
                    </div>
                <?= Html::endForm() ?>
            </div>
        </div>

        <!-- Tabel Riwayat Semua Sesi Latihan Saham Ini -->
        <?php if (!empty($allRunsForStock) && count($allRunsForStock) > 1): ?>
            <div class="table-card-unified mb-4">
                <div class="table-card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-collection-play text-primary"></i>
                        <h6 class="fw-bold mb-0 text-dark">Riwayat Seluruh Sesi Pembelajaran <?= Html::encode($stock->symbol) ?></h6>
                    </div>
                    <span class="badge bg-secondary rounded-pill badge-readable app-num"><?= count($allRunsForStock) ?> Sesi Tercatat</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-unified table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="min-width: 115px;"># ID</th>
                                <th style="min-width: 165px;">Waktu Latihan</th>
                                <th style="min-width: 185px;">Strategi</th>
                                <th style="min-width: 130px;">Timeframe</th>
                                <th class="text-center" style="min-width: 110px;">Generasi</th>
                                <th class="text-center" style="min-width: 145px;">OOS Win-Rate</th>
                                <th class="text-center" style="min-width: 125px;">In-Sample WR</th>
                                <th class="text-center" style="min-width: 125px;">Profit Factor</th>
                                <th class="text-center" style="min-width: 110px;">Max DD</th>
                                <th class="text-center" style="min-width: 125px;">Status</th>
                                <th class="text-end" style="min-width: 145px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allRunsForStock as $r): ?>
                                <?php
                                $isCurrent = ($latestRun && $latestRun->id === $r->id);
                                $rowClass = $isCurrent ? 'table-primary bg-opacity-10' : '';
                                ?>
                                <tr class="<?= $rowClass ?>">
                                    <td class="app-num fw-semibold text-dark text-nowrap">
                                        #<?= $r->id ?>
                                        <?php if ($isCurrent): ?>
                                            <span class="badge bg-primary badge-readable ms-1">AKTIF</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="app-num text-nowrap"><?= date('d M Y H:i:s', $r->created_at) ?></td>
                                    <td><span class="badge bg-light text-dark border badge-readable"><?= Html::encode($strategies[$r->strategy_type] ?? $r->strategy_type) ?></span></td>
                                    <td><span class="badge bg-light text-dark border badge-readable"><?= match((int)$r->timeframe) { 1 => '1 Jam (1H)', 4 => '4 Jam (4H)', default => 'Daily (1D)' } ?></span></td>
                                    <td class="text-center app-num fw-semibold"><?= $r->generation_max ?> gen</td>
                                    <td class="text-center app-num">
                                        <?php if ($r->oos_win_rate !== null): ?>
                                            <?php $rOosVal = (float)$r->oos_win_rate; ?>
                                            <span class="fw-bold <?= $rOosVal >= 60.0 ? 'text-success' : ($rOosVal >= 40.0 ? 'text-primary' : 'text-danger') ?>">
                                                <?= number_format($rOosVal, 1) ?>%
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-dark border badge-readable" title="Tidak ada sinyal entry pada periode validasi Out-of-Sample">0 Trade (OOS)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center app-num app-micro-note fw-semibold"><?= $r->is_win_rate !== null ? number_format((float)$r->is_win_rate, 1) . '%' : '-' ?></td>
                                    <td class="text-center app-num fw-semibold text-dark"><?= ($r->profit_factor !== null && (float)$r->profit_factor > 0) ? number_format((float)$r->profit_factor, 2) : '1.00' ?></td>
                                    <td class="text-center app-num text-danger fw-semibold"><?= ($r->max_drawdown !== null && (float)$r->max_drawdown > 0) ? '-' . number_format((float)$r->max_drawdown, 1) . '%' : '0.0%' ?></td>
                                    <td class="text-center"><span class="badge bg-success badge-readable"><?= strtoupper($r->status) ?></span></td>
                                    <td class="text-end text-nowrap">
                                        <?php if (!$isCurrent): ?>
                                            <a href="<?= Url::to(['/stock-learning/detail', 'symbol' => $stock->symbol, 'run_id' => $r->id]) ?>" class="btn btn-sm btn-outline-primary px-3">
                                                Buka Sesi Ini
                                            </a>
                                        <?php else: ?>
                                            <span class="app-micro-note fw-semibold">Sedang Dibuka</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- ECharts Script -->
<?php if (!empty($generations)): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const chartDom = document.getElementById('<?= $chartId ?>');
    if (!chartDom || typeof echarts === 'undefined') return;

    const myChart = echarts.init(chartDom);
    const option = {
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'cross' }
        },
        legend: {
            data: ['Best Fitness', 'Avg Fitness', 'Win Rate (%)'],
            top: 0
        },
        grid: {
            left: '50',
            right: '50',
            top: '40',
            bottom: '30'
        },
        xAxis: {
            type: 'category',
            data: <?= json_encode($genNumbers) ?>,
            axisLine: { lineStyle: { color: '#cbd5e1' } },
            axisLabel: { color: '#64748b', fontSize: 11 }
        },
        yAxis: [
            {
                type: 'value',
                name: 'Fitness',
                position: 'left',
                axisLine: { lineStyle: { color: '#0284c7' } },
                splitLine: { lineStyle: { color: '#f1f5f9' } }
            },
            {
                type: 'value',
                name: 'Win Rate (%)',
                min: 0,
                max: 100,
                position: 'right',
                axisLine: { lineStyle: { color: '#10b981' } },
                splitLine: { show: false }
            }
        ],
        series: [
            {
                name: 'Best Fitness',
                type: 'line',
                data: <?= json_encode($bestFitnessData) ?>,
                smooth: true,
                lineStyle: { color: '#0284c7', width: 2.5 },
                itemStyle: { color: '#0284c7' }
            },
            {
                name: 'Avg Fitness',
                type: 'line',
                data: <?= json_encode($avgFitnessData) ?>,
                smooth: true,
                lineStyle: { color: '#94a3b8', type: 'dashed', width: 1.5 },
                itemStyle: { color: '#94a3b8' }
            },
            {
                name: 'Win Rate (%)',
                type: 'line',
                yAxisIndex: 1,
                data: <?= json_encode($winRateData) ?>,
                smooth: true,
                lineStyle: { color: '#10b981', width: 2 },
                itemStyle: { color: '#10b981' }
            }
        ]
    };

    myChart.setOption(option);
    window.addEventListener('resize', () => myChart.resize());
});
</script>
<?php endif; ?>
