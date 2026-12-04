<?php

/** @var yii\web\View $this */
/** @var app\models\PortfolioPosition[] $positions */
/** @var int $allCount */
/** @var int $profitCount */
/** @var int $lossCount */
/** @var float $totalInvested */
/** @var float $currentValue */
/** @var float $totalPlAmount */
/** @var float $totalPlPct */
/** @var string $tab */
/** @var app\models\Stock[] $availableStocks */
/** @var app\models\PortfolioPosition $newPosition */
/** @var app\models\PortfolioHistory[] $sellHistories */
/** @var float $totalRealizedPl */
/** @var float $totalSellTurnover */

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;
use yii\helpers\Url;

$this->title = 'Portofolio & Strategi Averaging';
$this->params['breadcrumbs'][] = $this->title;

$fmt = Yii::$app->formatter;
$sellHistoryCount = count($sellHistories);
?>

<div class="portfolio-index">
    <!-- Header Page -->
    <div class="card border-0 shadow-sm mb-4 app-hero-header">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="app-hero-icon text-primary bg-primary bg-opacity-10">
                        <?= \app\helpers\SvgHelper::icon('briefcase-fill') ?>
                    </div>
                    <div>
                        <h1 class="app-hero-title mb-1">
                            <?= Html::encode($this->title) ?>
                            <span class="badge bg-light text-primary border badge-readable align-middle ms-2 rounded-pill">
                                <?= \app\helpers\SvgHelper::icon('person-fill', ['class' => 'me-1']) ?><?= Html::encode(Yii::$app->user->identity->username ?? 'User') ?>
                            </span>
                        </h1>
                        <p class="app-hero-desc mb-0">
                            Portofolio pribadi Anda: Pantau status untung/rugi saham yang sudah dibeli, set target profit presisi (contoh: 3%), serta jalankan simulasi strategi <strong>Average Down</strong> terintegrasi sinyal teknikal.
                        </p>
                    </div>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="<?= Url::to(['/portfolio/refresh-prices']) ?>" class="btn btn-outline-success btn-sm px-3 shadow-sm fw-semibold rounded-pill" title="Ambil quote harga realtime terkini dari Yahoo Finance">
                        <?= \app\helpers\SvgHelper::icon('arrow-repeat', ['class' => 'me-1']) ?> Sinkronkan Harga
                    </a>
                    <button type="button" class="btn btn-primary btn-sm px-3 shadow-sm fw-bold rounded-pill" data-bs-toggle="modal" data-bs-target="#modalAddPosition">
                        <?= \app\helpers\SvgHelper::icon('plus-circle-fill', ['class' => 'me-1']) ?> Tambah Posisi
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- KPI Metric Cards Summary -->
    <div class="row app-grid-wide mb-4">
        <!-- Total Nilai Portofolio -->
        <div class="col-6 col-lg-3">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-indigo">
                <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label mb-2">Total Nilai Portofolio</div>
                        <div class="kpi-value app-num" style="color: #4f46e5;"><?= $fmt->asCurrency($currentValue) ?></div>
                    </div>
                    <div class="kpi-subtext app-micro-note app-num mt-1">Modal: <strong class="text-dark"><?= $fmt->asCurrency($totalInvested) ?></strong></div>
                </div>
            </div>
        </div>

        <!-- Total P/L (Untung/Rugi) -->
        <div class="col-6 col-lg-3">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 <?= $totalPlAmount >= 0 ? 'kpi-accent-emerald' : 'kpi-accent-rose' ?>">
                <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label mb-2">Total Floating P/L</div>
                        <div class="kpi-value app-num" style="color: <?= $totalPlAmount >= 0 ? '#059669' : '#e11d48' ?>;">
                            <?= ($totalPlAmount >= 0 ? '+' : '') . $fmt->asCurrency($totalPlAmount) ?>
                        </div>
                    </div>
                    <div class="kpi-subtext fw-semibold app-num mt-1" style="color: <?= $totalPlAmount >= 0 ? '#059669' : '#e11d48' ?>;">
                        <?= ($totalPlPct >= 0 ? '+' : '') . $totalPlPct ?>%
                    </div>
                </div>
            </div>
        </div>

        <!-- Posisi Sedang Untung -->
        <div class="col-6 col-lg-3">
            <a href="<?= Url::to(['/portfolio/index', 'tab' => 'profit']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-emerald <?= $tab === 'profit' ? 'kpi-selected' : '' ?>">
                <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label mb-2">Posisi Sedang Untung</div>
                        <div class="kpi-value app-num" style="color: #059669;"><?= $profitCount ?> Saham</div>
                    </div>
                    <div class="kpi-subtext fw-semibold mt-1" style="color: #047857;">
                        <?= \app\helpers\SvgHelper::icon('graph-up-arrow', ['class' => 'me-1']) ?> Monitor Target Jual
                    </div>
                </div>
            </a>
        </div>

        <!-- Riwayat Jual Saham (Realized P/L) -->
        <div class="col-6 col-lg-3">
            <a href="<?= Url::to(['/portfolio/index', 'tab' => 'history']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-cyan <?= $tab === 'history' ? 'kpi-selected' : '' ?>">
                <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label mb-2">Riwayat Jual Saham</div>
                        <div class="kpi-value app-num" style="color: <?= $totalRealizedPl >= 0 ? '#059669' : '#e11d48' ?>;">
                            <?= ($totalRealizedPl >= 0 ? '+' : '') . $fmt->asCurrency($totalRealizedPl) ?>
                        </div>
                    </div>
                    <div class="kpi-subtext app-micro-note app-num mt-1">
                        <?= \app\helpers\SvgHelper::icon('clock-history', ['class' => 'me-1']) ?><?= $sellHistoryCount ?> Transaksi Jual / Exit
                    </div>
                </div>
            </a>
        </div>
    </div>

    <!-- Filter Tabs Nav -->
    <div class="card border-0 shadow-sm mb-4 filter-card-unified">
        <div class="card-body d-flex flex-wrap align-items-center preset-pills-bar app-preset-bar border-0">
            <span class="preset-pills-title fw-bold">
                <?= \app\helpers\SvgHelper::icon('funnel', ['class' => 'text-primary me-1']) ?> Status Portofolio:
            </span>
            <a class="preset-pill btn btn-sm rounded-pill px-3 py-1 <?= $tab === 'all' ? 'active' : '' ?>" href="<?= Url::to(['/portfolio/index', 'tab' => 'all']) ?>">
                Semua Posisi Aktif (<?= $allCount ?>)
            </a>
            <a class="preset-pill btn btn-sm rounded-pill px-3 py-1 <?= $tab === 'profit' ? 'active' : '' ?>" href="<?= Url::to(['/portfolio/index', 'tab' => 'profit']) ?>">
                🟢 Sedang Untung (<?= $profitCount ?>)
            </a>
            <a class="preset-pill btn btn-sm rounded-pill px-3 py-1 <?= $tab === 'loss' ? 'active' : '' ?>" href="<?= Url::to(['/portfolio/index', 'tab' => 'loss']) ?>">
                🔴 Minus / Butuh Average (<?= $lossCount ?>)
            </a>
            <a class="preset-pill btn btn-sm rounded-pill px-3 py-1 <?= $tab === 'history' ? 'active' : '' ?>" href="<?= Url::to(['/portfolio/index', 'tab' => 'history']) ?>">
                📜 Riwayat Realisasi Jual (<?= $sellHistoryCount ?>)
            </a>
        </div>
    </div>

    <?php if ($tab !== 'history'): ?>
    <!-- Bulk Action Bar -->
    <div id="bulkActionBar" class="d-none alert alert-light border shadow-sm py-2 px-3 mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="small fw-semibold text-dark">
            <span id="bulkSelectedCount" class="badge bg-primary rounded-pill me-1">0</span> posisi dipilih
        </div>
        <?= Html::beginForm(['/portfolio/bulk-delete'], 'post', ['id' => 'bulkDeleteForm', 'class' => 'm-0']) ?>
            <?= Html::hiddenInput('tab', $tab) ?>
            <div id="bulkDeleteInputs"></div>
            <button type="submit" class="btn btn-danger btn-sm rounded-pill px-3 fw-semibold">
                <?= \app\helpers\SvgHelper::icon('trash', ['class' => 'me-1']) ?> Hapus Terpilih
            </button>
        <?= Html::endForm() ?>
    </div>

    <!-- Tabel Daftar Posisi Portofolio -->
    <div class="table-card-unified mb-4">
        <div class="table-responsive">
            <table class="table table-unified table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 42px;">
                                <input type="checkbox" id="bulkSelectAll" class="form-check-input" title="Pilih semua posisi" aria-label="Pilih semua posisi">
                            </th>
                            <th style="min-width: 52px;">#</th>
                            <th style="min-width: 185px;">Simbol Saham</th>
                            <th class="text-end" style="min-width: 135px;">Harga Beli (Avg)</th>
                            <th class="text-center" style="min-width: 130px;">Jumlah Lembar</th>
                            <th class="text-end" style="min-width: 125px;">Total Modal</th>
                            <th class="text-end" style="min-width: 155px;">Harga Pasar Terkini</th>
                            <th class="text-end" style="min-width: 135px;">Nilai Portofolio</th>
                            <th class="text-center" style="min-width: 145px;">Status P/L (%)</th>
                            <th style="min-width: 220px;">Target Profit (TP)</th>
                            <th class="text-center" style="min-width: 165px;">Rekomendasi Aksi</th>
                            <th class="text-center" style="min-width: 215px;">Kelola</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($positions)): ?>
                            <tr>
                                <td colspan="12" class="text-center py-5">
                                    <div class="display-6 text-muted mb-2"><?= \app\helpers\SvgHelper::icon('wallet2') ?></div>
                                    <h5 class="fw-bold text-dark">Belum ada data saham di portofolio</h5>
                                    <p class="app-micro-note mb-3">Tambahkan saham yang telah Anda beli untuk memantau status untung/rugi, target jual, dan simulasi averaging.</p>
                                    <button type="button" class="btn btn-primary btn-sm px-4 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalAddPosition">
                                        <?= \app\helpers\SvgHelper::icon('plus-circle') ?> Tambah Saham Sekarang
                                    </button>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach (array_values($positions) as $i => $pos): ?>
                                <?php
                                $stock = $pos->stock;
                                $plAmount = $pos->getProfitLossAmount();
                                $plPct = $pos->getProfitLossPct();
                                $isProfit = $pos->isProfit();
                                $targetPrice = $pos->getTargetSellPrice();
                                $remainingPct = $pos->getRemainingToTargetPct();
                                $rowBg = $isProfit ? 'table-success bg-opacity-10' : ($pos->isLoss() ? 'table-danger bg-opacity-10' : '');
                                ?>
                                <tr class="<?= $rowBg ?>">
                                    <td class="text-center">
                                        <input type="checkbox" class="form-check-input bulk-position-cb" value="<?= (int) $pos->id ?>" aria-label="Pilih <?= Html::encode($stock->symbol ?? 'posisi') ?>">
                                    </td>
                                    <td class="app-micro-note app-num"><?= $i + 1 ?></td>
                                    <td>
                                        <div class="fw-bold fs-6 d-flex flex-wrap align-items-center gap-1">
                                            <?= Html::a(Html::encode($stock->symbol), ['/portfolio/detail', 'id' => $pos->id], ['class' => 'text-decoration-none text-primary']) ?>
                                            <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($stock->exchange) ?></span>
                                            <?php $histCount = count($pos->getHistoriesList()); ?>
                                            <?php if ($histCount > 0): ?>
                                                <a href="<?= Url::to(['/portfolio/detail', 'id' => $pos->id]) ?>#history-tab" class="badge bg-info-subtle text-primary border border-primary border-opacity-25 text-decoration-none badge-readable app-num" title="<?= $histCount ?>x riwayat averaging down telah diterapkan">
                                                    <?= \app\helpers\SvgHelper::icon('clock-history') ?> <?= $histCount ?>x Avg
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                        <div class="app-micro-note text-truncate mt-1" style="max-width: 175px;">
                                            <?= Html::encode($stock->name) ?>
                                        </div>
                                    </td>
                                    <td class="text-end fw-semibold app-num">
                                        <?= $fmt->asCurrency($pos->buy_price) ?>
                                    </td>
                                    <td class="text-center app-num">
                                        <span class="badge bg-secondary badge-readable"><?= $pos->getFormattedShares() ?> lbr</span>
                                    </td>
                                    <td class="text-end app-micro-note fw-semibold app-num">
                                        <?= $fmt->asCurrency($pos->getTotalCost()) ?>
                                    </td>
                                    <td class="text-end app-num">
                                        <div class="fw-bold text-dark"><?= $fmt->asCurrency($pos->getCurrentPrice()) ?></div>
                                        <?php $q = $pos->getLiveQuoteDetails(); ?>
                                        <?php if ($q): ?>
                                            <div class="fw-semibold mt-1 <?= $q['change'] >= 0 ? 'text-success' : 'text-danger' ?>" style="font-size: 0.78rem;">
                                                <?= $q['change'] >= 0 ? '+' : '' ?><?= number_format($q['change'], 2) ?> (<?= $q['change_pct'] >= 0 ? '+' : '' ?><?= $q['change_pct'] ?>%)
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end fw-bold app-num">
                                        <?= $fmt->asCurrency($pos->getCurrentValue()) ?>
                                    </td>
                                    <td class="text-center app-num">
                                        <span class="badge bg-<?= $isProfit ? 'success' : ($pos->isLoss() ? 'danger' : 'secondary') ?> badge-readable shadow-sm">
                                            <?= ($plPct >= 0 ? '+' : '') . $plPct ?>%
                                        </span>
                                        <div class="fw-semibold mt-1 text-<?= $isProfit ? 'success' : 'danger' ?>" style="font-size: 0.8rem;">
                                            <?= ($plAmount >= 0 ? '+' : '') . $fmt->asCurrency($plAmount) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                            <span class="badge bg-primary-subtle text-primary border border-primary badge-readable app-num">
                                                Target: +<?= $pos->target_profit_pct ?>%
                                            </span>
                                            <span class="fw-bold text-dark app-num"><?= $fmt->asCurrency($targetPrice) ?></span>
                                        </div>
                                        <div class="progress mt-1" style="height: 6px;">
                                            <div class="progress-bar bg-<?= $isProfit ? 'success' : 'secondary' ?>" role="progressbar" style="width: <?= $pos->getProgressToTargetPct() ?>%;"></div>
                                        </div>
                                        <div class="app-micro-note app-num mt-1">
                                            <?php if ($remainingPct <= 0): ?>
                                                 <span class="text-success fw-bold"><?= \app\helpers\SvgHelper::icon('check-all') ?> Target Tercapai! Siap Jual</span>
                                            <?php else: ?>
                                                <span>Kurang +<?= $remainingPct ?>% ke Target ($<?= number_format($pos->getRemainingToTargetAmount(), 2) ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($isProfit): ?>
                                            <span class="badge bg-success-subtle text-success border border-success badge-readable">
                                                <?= \app\helpers\SvgHelper::icon('bullseye', ['class' => 'me-1']) ?> Amankan Target
                                            </span>
                                        <?php elseif ($pos->isLoss()): ?>
                                            <a href="<?= Url::to(['/portfolio/detail', 'id' => $pos->id]) ?>" class="badge bg-danger-subtle text-danger border border-danger text-decoration-none badge-readable">
                                                <?= \app\helpers\SvgHelper::icon('calculator', ['class' => 'me-1']) ?> Hitung Average
                                            </a>
                                        <?php else: ?>
                                            <span class="badge bg-secondary badge-readable">Impas</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex align-items-center justify-content-center gap-2 flex-nowrap">
                                            <?php if ($isProfit): ?>
                                                <button type="button" 
                                                        class="btn btn-success btn-sm px-2 fw-semibold d-inline-flex align-items-center gap-1 shadow-xs text-nowrap" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#modalSellPosition<?= $pos->id ?>" 
                                                        title="Realisasi Keuntungan (Jual / Take Profit)">
                                                    <?= \app\helpers\SvgHelper::icon('cash-coin') ?> Jual Cuan
                                                </button>
                                            <?php elseif ($pos->isLoss()): ?>
                                                <button type="button" 
                                                        class="btn btn-danger btn-sm px-2 fw-semibold d-inline-flex align-items-center gap-1 shadow-xs text-nowrap" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#modalCutLossPosition<?= $pos->id ?>" 
                                                        title="Eksekusi Cut Loss untuk membatasi risiko kerugian">
                                                    <?= \app\helpers\SvgHelper::icon('shield-x') ?> Cut Loss
                                                </button>
                                            <?php else: ?>
                                                <button type="button" 
                                                        class="btn btn-secondary btn-sm px-2 fw-semibold d-inline-flex align-items-center gap-1 shadow-xs text-nowrap" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#modalSellPosition<?= $pos->id ?>" 
                                                        title="Jual di harga impas">
                                                    <?= \app\helpers\SvgHelper::icon('box-arrow-right') ?> Jual
                                                </button>
                                            <?php endif; ?>

                                            <div class="btn-group btn-group-sm">
                                                <?= Html::a(\app\helpers\SvgHelper::icon('lightning-fill') . ' Strategi', ['/portfolio/detail', 'id' => $pos->id], ['class' => 'btn btn-outline-primary btn-sm px-2 fw-semibold text-nowrap', 'title' => 'Buka Analisis Multi-Fitur & Simulasi Averaging']) ?>
                                                <?= Html::a(\app\helpers\SvgHelper::icon('trash'), ['/portfolio/delete', 'id' => $pos->id], [
                                                    'class' => 'btn btn-outline-secondary btn-sm px-2',
                                                    'title' => 'Hapus dari Portofolio',
                                                    'data' => [
                                                        'confirm' => "Apakah Anda yakin ingin menghapus {$stock->symbol} dari portofolio?",
                                                        'method' => 'post',
                                                    ],
                                                ]) ?>
                                            </div>
                                        </div>

                                        <!-- Modal Jual Untung (Take Profit) -->
                                        <div class="modal fade text-start" id="modalSellPosition<?= $pos->id ?>" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog modal-dialog-centered">
                                                <div class="modal-content border-0 shadow">
                                                    <?php $sellForm = ActiveForm::begin([
                                                        'action' => ['/portfolio/sell', 'id' => $pos->id],
                                                        'method' => 'post'
                                                    ]); ?>
                                                    <div class="modal-header bg-success text-white py-3">
                                                        <h5 class="modal-title fw-bold">
                                                            <?= \app\helpers\SvgHelper::icon('cash-stack', ['class' => 'me-2']) ?> Jual / Amankan Untung — <?= Html::encode($stock->symbol) ?>
                                                        </h5>
                                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body p-4">
                                                        <div class="row app-grid-wide mb-3">
                                                            <div class="col-4">
                                                                <div class="app-stat-tile text-center">
                                                                    <span class="app-label d-block mb-1">Harga Modal</span>
                                                                    <strong class="text-dark app-num"><?= $fmt->asCurrency($pos->buy_price) ?></strong>
                                                                </div>
                                                            </div>
                                                            <div class="col-4">
                                                                <div class="app-stat-tile text-center">
                                                                    <span class="app-label d-block mb-1">Harga Pasar</span>
                                                                    <strong class="text-success app-num"><?= $fmt->asCurrency($pos->getCurrentPrice()) ?></strong>
                                                                </div>
                                                            </div>
                                                            <div class="col-4">
                                                                <div class="app-stat-tile text-center">
                                                                    <span class="app-label d-block mb-1">Floating P/L</span>
                                                                    <strong class="text-success app-num">+<?= $plPct ?>%</strong>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div class="row app-grid-wide mb-3">
                                                            <div class="col-12 col-sm-6">
                                                                <label class="form-label fw-bold text-dark">Harga Eksekusi Jual ($)</label>
                                                                <div class="input-group">
                                                                    <span class="input-group-text">$</span>
                                                                    <input type="number" step="0.01" name="sell_price" class="form-control fw-bold text-success app-num" value="<?= $pos->getCurrentPrice() ?>" required>
                                                                </div>
                                                                <div class="form-text app-micro-note">Bisa disesuaikan dengan harga real antrean order.</div>
                                                            </div>
                                                            <div class="col-12 col-sm-6">
                                                                <label class="form-label fw-bold text-dark">Jumlah Lembar Jual</label>
                                                                <div class="input-group">
                                                                    <input type="number" step="any" name="sell_shares" class="form-control fw-bold app-num" value="<?= $pos->shares ?>" max="<?= $pos->shares ?>" min="0.0001" required>
                                                                    <span class="input-group-text">lbr</span>
                                                                </div>
                                                                <div class="form-text app-micro-note app-num">Maksimal <?= $pos->getFormattedShares() ?> lembar.</div>
                                                            </div>
                                                        </div>

                                                        <div class="mb-3">
                                                            <label class="form-label fw-bold text-dark">Catatan Jual / Rencana Exit (Opsional)</label>
                                                            <input type="text" name="notes" class="form-control" placeholder="Misal: Jual 50% porsi amankan target +3%, sisanya trailing stop">
                                                        </div>

                                                        <div class="p-3 bg-light rounded app-micro-note" style="color: #334155;">
                                                            <?= \app\helpers\SvgHelper::icon('info-circle-fill', ['class' => 'text-success me-1']) ?>
                                                            Jika Anda menjual <strong>seluruhnya</strong>, posisi saham ini akan dipindahkan ke riwayat terealisasi. Jika menjual <strong>sebagian</strong>, sisa lembar tetap aktif dipantau.
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer bg-light py-3">
                                                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                                                        <button type="submit" class="btn btn-success btn-sm px-4 fw-bold">
                                                            <?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'me-1']) ?> Konfirmasi Realisasi Jual
                                                        </button>
                                                    </div>
                                                    <?php ActiveForm::end(); ?>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Modal Cut Loss (Stop Loss) -->
                                        <div class="modal fade text-start" id="modalCutLossPosition<?= $pos->id ?>" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog modal-dialog-centered">
                                                <div class="modal-content border-0 shadow">
                                                    <?php $cutForm = ActiveForm::begin([
                                                        'action' => ['/portfolio/cut-loss', 'id' => $pos->id],
                                                        'method' => 'post'
                                                    ]); ?>
                                                    <div class="modal-header bg-danger text-white py-3">
                                                        <h5 class="modal-title fw-bold">
                                                            <?= \app\helpers\SvgHelper::icon('shield-exclamation', ['class' => 'me-2']) ?> Eksekusi Cut Loss — <?= Html::encode($stock->symbol) ?>
                                                        </h5>
                                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body p-4">
                                                        <div class="row app-grid-wide mb-3">
                                                            <div class="col-4">
                                                                <div class="app-stat-tile text-center">
                                                                    <span class="app-label d-block mb-1">Harga Modal</span>
                                                                    <strong class="text-dark app-num"><?= $fmt->asCurrency($pos->buy_price) ?></strong>
                                                                </div>
                                                            </div>
                                                            <div class="col-4">
                                                                <div class="app-stat-tile text-center">
                                                                    <span class="app-label d-block mb-1">Harga Pasar</span>
                                                                    <strong class="text-danger app-num"><?= $fmt->asCurrency($pos->getCurrentPrice()) ?></strong>
                                                                </div>
                                                            </div>
                                                            <div class="col-4">
                                                                <div class="app-stat-tile text-center">
                                                                    <span class="app-label d-block mb-1">Floating Rugi</span>
                                                                    <strong class="text-danger app-num"><?= $plPct ?>%</strong>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div class="row app-grid-wide mb-3">
                                                            <div class="col-12 col-sm-6">
                                                                <label class="form-label fw-bold text-dark">Harga Eksekusi Cut ($)</label>
                                                                <div class="input-group">
                                                                    <span class="input-group-text">$</span>
                                                                    <input type="number" step="0.01" name="exit_price" class="form-control fw-bold text-danger app-num" value="<?= $pos->getCurrentPrice() ?>" required>
                                                                </div>
                                                                <div class="form-text app-micro-note">Harga jual riil saat order dieksekusi.</div>
                                                            </div>
                                                            <div class="col-12 col-sm-6">
                                                                <label class="form-label fw-bold text-dark">Jumlah Lembar Dipotong</label>
                                                                <div class="input-group">
                                                                    <input type="number" step="any" name="cut_shares" class="form-control fw-bold app-num" value="<?= $pos->shares ?>" max="<?= $pos->shares ?>" min="0.0001" required>
                                                                    <span class="input-group-text">lbr</span>
                                                                </div>
                                                                <div class="form-text app-micro-note app-num">Maksimal <?= $pos->getFormattedShares() ?> lembar.</div>
                                                            </div>
                                                        </div>

                                                        <div class="mb-3">
                                                            <label class="form-label fw-bold text-dark">Alasan Cut Loss (Opsional)</label>
                                                            <input type="text" name="notes" class="form-control" placeholder="Misal: Breakdown support teknikal MA50 / ganti ke saham momentum lain">
                                                        </div>

                                                        <div class="p-3 bg-light rounded app-micro-note" style="color: #334155;">
                                                            <?= \app\helpers\SvgHelper::icon('shield-check', ['class' => 'text-danger me-1']) ?>
                                                            <strong>Manajemen Modal:</strong> Cut loss secara disiplin adalah langkah tepat seorang trader handal untuk melindungi modal utama dari risiko kejatuhan pasar yang lebih dalam.
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer bg-light py-3">
                                                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                                                        <button type="submit" class="btn btn-danger btn-sm px-4 fw-bold">
                                                            <?= \app\helpers\SvgHelper::icon('shield-x', ['class' => 'me-1']) ?> Konfirmasi Eksekusi Cut Loss
                                                        </button>
                                                    </div>
                                                    <?php ActiveForm::end(); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
        </div>
    </div>
    <?php else: ?>
    <!-- Tabel Riwayat Realisasi Jual Saham (Take Profit & Cut Loss) -->
    <div class="table-card-unified mb-4">
        <div class="table-card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 class="fw-bold mb-1 text-dark">
                    <?= \app\helpers\SvgHelper::icon('clock-history', ['class' => 'text-primary me-2']) ?>Histori Realisasi Penjualan Saham
                </h5>
                <p class="app-micro-note mb-0">Catatan riwayat transaksi penjualan saham (Take Profit dan Cut Loss) yang sudah direalisasikan.</p>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <span class="badge bg-light text-dark border badge-readable app-num">
                    Total Omset Penjualan: <strong class="text-dark"><?= $fmt->asCurrency($totalSellTurnover) ?></strong>
                </span>
                <span class="badge bg-<?= $totalRealizedPl >= 0 ? 'success' : 'danger' ?>-subtle text-<?= $totalRealizedPl >= 0 ? 'success' : 'danger' ?> border border-<?= $totalRealizedPl >= 0 ? 'success' : 'danger' ?> badge-readable app-num">
                    Total Realisasi P/L: 
                    <strong><?= ($totalRealizedPl >= 0 ? '+' : '') . $fmt->asCurrency($totalRealizedPl) ?></strong>
                </span>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-unified table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="min-width: 52px;">#</th>
                            <th style="min-width: 145px;">Tanggal &amp; Waktu</th>
                            <th style="min-width: 170px;">Simbol Saham</th>
                            <th class="text-center" style="min-width: 165px;">Aksi / Skenario</th>
                            <th class="text-end" style="min-width: 140px;">Harga Beli Modal</th>
                            <th class="text-end" style="min-width: 140px;">Harga Jual / Exit</th>
                            <th class="text-center" style="min-width: 135px;">Lembar Terjual</th>
                            <th class="text-end" style="min-width: 140px;">Nilai Penjualan</th>
                            <th class="text-center" style="min-width: 140px;">Realisasi P/L (%)</th>
                            <th class="text-end" style="min-width: 145px;">Realisasi P/L ($)</th>
                            <th style="min-width: 220px;">Catatan / Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($sellHistories)): ?>
                            <tr>
                                <td colspan="11" class="text-center py-5">
                                    <div class="display-6 text-muted mb-2"><?= \app\helpers\SvgHelper::icon('clock-history') ?></div>
                                    <h5 class="fw-bold text-dark">Belum ada riwayat transaksi jual saham</h5>
                                    <p class="app-micro-note mb-0">Riwayat penjualan saham (Take Profit atau Cut Loss) akan otomatis tercatat di sini saat Anda mengeksekusi tombol jual.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($sellHistories as $hIdx => $h): ?>
                                <?php
                                $actionType = $h->action_type;
                                $symbol = $h->getStockSymbol();
                                $buyPrice = (float) $h->old_price;
                                $sellPrice = (float) ($h->added_price ?: $h->new_price);
                                $sharesSold = abs((float) $h->added_shares);
                                if ($sharesSold <= 0 && (float) $h->old_shares > 0) {
                                    $sharesSold = (float) $h->old_shares - (float) $h->new_shares;
                                }
                                $turnover = (float) ($h->added_cost ?: ($sellPrice * $sharesSold));
                                $realizedPl = $h->getRealizedPlAmount();
                                $realizedPct = $h->getRealizedPlPct();
                                $isProfit = $realizedPl >= 0;
                                $badgeClass = match ($actionType) {
                                    \app\models\PortfolioHistory::ACTION_SELL => 'bg-success text-white',
                                    \app\models\PortfolioHistory::ACTION_CUT_LOSS => 'bg-danger text-white',
                                    default => 'bg-secondary text-white',
                                };
                                ?>
                                <tr>
                                    <td class="app-micro-note app-num"><?= $hIdx + 1 ?></td>
                                    <td class="app-num">
                                        <div class="fw-bold text-dark"><?= date('d M Y', (int) $h->created_at) ?></div>
                                        <div class="app-micro-note"><?= date('H:i:s', (int) $h->created_at) ?> WIB</div>
                                    </td>
                                    <td>
                                        <div class="fw-bold fs-6 text-primary">
                                            <?= Html::encode($symbol) ?>
                                        </div>
                                        <?php if ($h->position && $h->position->stock): ?>
                                            <div class="app-micro-note text-truncate" style="max-width: 155px;">
                                                <?= Html::encode($h->position->stock->name) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge <?= $badgeClass ?> badge-readable shadow-xs">
                                            <?= $actionType === \app\models\PortfolioHistory::ACTION_SELL ? '💰 Take Profit' : '🛡️ Cut Loss' ?>
                                        </span>
                                        <div class="app-micro-note mt-1">
                                            <?= Html::encode($h->scenario_name) ?>
                                        </div>
                                    </td>
                                    <td class="text-end app-micro-note fw-semibold app-num">
                                        $<?= number_format($buyPrice, 2) ?>
                                    </td>
                                    <td class="text-end fw-bold text-dark fs-6 app-num">
                                        $<?= number_format($sellPrice, 2) ?>
                                    </td>
                                    <td class="text-center fw-semibold app-num">
                                        <?= \app\models\PortfolioPosition::formatShares($sharesSold) ?> lbr
                                        <?php if ((float) $h->new_shares > 0): ?>
                                            <div class="app-micro-note">(Sisa: <?= \app\models\PortfolioPosition::formatShares((float) $h->new_shares) ?>)</div>
                                        <?php else: ?>
                                            <div class="app-micro-note">(Habis / Closed)</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end fw-semibold text-dark app-num">
                                        <?= $fmt->asCurrency($turnover) ?>
                                    </td>
                                    <td class="text-center app-num">
                                        <span class="badge bg-<?= $isProfit ? 'success' : 'danger' ?> badge-readable shadow-sm">
                                            <?= ($realizedPct >= 0 ? '+' : '') . $realizedPct ?>%
                                        </span>
                                    </td>
                                    <td class="text-end fw-bold fs-6 app-num <?= $isProfit ? 'text-success' : 'text-danger' ?>">
                                        <?= ($realizedPl >= 0 ? '+' : '') . $fmt->asCurrency($realizedPl) ?>
                                    </td>
                                    <td class="app-micro-note" style="max-width: 250px; white-space: normal;">
                                        <?= Html::encode($h->notes ?: '—') ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Modal Tambah Posisi Saham Baru -->
<div class="modal fade" id="modalAddPosition" tabindex="-1" aria-labelledby="modalAddPositionLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <?php $form = ActiveForm::begin(['action' => ['/portfolio/create'], 'method' => 'post']); ?>
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fw-bold" id="modalAddPositionLabel">
                    <?= \app\helpers\SvgHelper::icon('plus-circle-fill', ['class' => 'me-2']) ?> Tambah Saham yang Sudah Dibeli
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label fw-bold text-dark">Simbol Saham</label>
                    <input list="stockList" name="symbol" class="form-control text-uppercase fw-bold" placeholder="Cth: NVDA, AAPL, TSLA" required autofocus autocomplete="off">
                    <datalist id="stockList">
                        <?php foreach ($availableStocks as $stk): ?>
                            <option value="<?= Html::encode($stk->symbol) ?>"><?= Html::encode($stk->name) ?> (<?= Html::encode($stk->exchange) ?>)</option>
                        <?php endforeach; ?>
                    </datalist>
                    <div class="form-text app-micro-note">Pilih simbol saham yang ada di database aplikasi.</div>
                </div>

                <div class="row app-grid-wide mb-3">
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-bold text-dark">Harga Beli Awal ($)</label>
                        <input type="number" step="0.0001" name="PortfolioPosition[buy_price]" class="form-control app-num" placeholder="Cth: 125.50" required>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-bold text-dark">Jumlah Lembar (Shares)</label>
                        <input type="number" step="any" min="0.0001" name="PortfolioPosition[shares]" class="form-control app-num" placeholder="Cth: 100 atau 10.5" required>
                        <div class="form-text app-micro-note">Bisa bilangan bulat atau pecahan/desimal.</div>
                    </div>
                </div>

                <div class="row app-grid-wide mb-3">
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-bold text-dark">Target Untung (%)</label>
                        <div class="input-group">
                            <input type="number" step="0.1" name="PortfolioPosition[target_profit_pct]" class="form-control app-num" value="3.0" required>
                            <span class="input-group-text">%</span>
                        </div>
                        <div class="form-text app-micro-note">Contoh: 3% untuk target jual cepat.</div>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-bold text-dark">Tanggal Pembelian</label>
                        <input type="date" name="PortfolioPosition[buy_date]" class="form-control app-num" value="<?= date('Y-m-d') ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark">Catatan / Alasan Entry (Opsional)</label>
                    <textarea name="PortfolioPosition[notes]" class="form-control" rows="2" placeholder="Cth: Beli saat Golden Cross MA20, stop loss di bawah $120"></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm px-4 fw-bold">💾 Simpan ke Portofolio</button>
            </div>
            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>

<style>
.hover-card {
    transition: transform 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
}
.hover-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 .5rem 1rem rgba(0,0,0,.1) !important;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const selectAll = document.getElementById('bulkSelectAll');
    const actionBar = document.getElementById('bulkActionBar');
    const countEl = document.getElementById('bulkSelectedCount');
    const form = document.getElementById('bulkDeleteForm');
    const inputsWrap = document.getElementById('bulkDeleteInputs');
    const checkboxes = Array.from(document.querySelectorAll('.bulk-position-cb'));

    if (!selectAll || !actionBar || !form || checkboxes.length === 0) {
        return;
    }

    function syncBulkState() {
        const checked = checkboxes.filter(cb => cb.checked);
        countEl.textContent = String(checked.length);
        actionBar.classList.toggle('d-none', checked.length === 0);
        selectAll.checked = checked.length > 0 && checked.length === checkboxes.length;
        selectAll.indeterminate = checked.length > 0 && checked.length < checkboxes.length;
    }

    selectAll.addEventListener('change', function () {
        checkboxes.forEach(cb => { cb.checked = selectAll.checked; });
        syncBulkState();
    });

    checkboxes.forEach(cb => cb.addEventListener('change', syncBulkState));

    form.addEventListener('submit', function (e) {
        const checked = checkboxes.filter(cb => cb.checked);
        if (checked.length === 0) {
            e.preventDefault();
            return;
        }
        if (!confirm('Hapus ' + checked.length + ' posisi terpilih dari portofolio?')) {
            e.preventDefault();
            return;
        }
        inputsWrap.innerHTML = '';
        checked.forEach(cb => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ids[]';
            input.value = cb.value;
            inputsWrap.appendChild(input);
        });
    });
});
</script>
