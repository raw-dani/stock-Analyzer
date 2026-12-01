<?php

/** @var yii\web\View $this */
/** @var app\models\PortfolioPosition $position */
/** @var app\models\Stock $stock */
/** @var array $multiAnalysis */
/** @var array $dcaData */

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;
use yii\helpers\Url;

$this->title = 'Analisis Portofolio & Averaging: ' . $stock->symbol;
$this->params['breadcrumbs'][] = ['label' => 'Portofolio', 'url' => ['/portfolio/index']];
$this->params['breadcrumbs'][] = $stock->symbol;

$fmt = Yii::$app->formatter;
$currentPrice = $position->getCurrentPrice();
$buyPrice = (float) $position->buy_price;
$shares = (float) $position->shares;
$plAmount = $position->getProfitLossAmount();
$plPct = $position->getProfitLossPct();
$isProfit = $position->isProfit();
$isLoss = $position->isLoss();
$targetPrice = $position->getTargetSellPrice();
$targetPct = (float) $position->target_profit_pct;

$signals = $multiAnalysis['signals'] ?? [];
$candlestick = $signals['candlestick'] ?? null;
$bottomPatterns = $signals['bottom_patterns'] ?? null;
$rsi = $signals['rsi'] ?? null;
$ma = $signals['moving_average'] ?? null;
$fib = $signals['fibonacci'] ?? null;
?>

<div class="portfolio-detail">
    <!-- Header Nav & Title -->
    <div class="card border-0 shadow-sm mb-4 app-hero-header">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                        <h1 class="app-hero-title mb-0">
                            <?= Html::encode($stock->symbol) ?>
                        </h1>
                        <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($stock->exchange) ?></span>
                        <span class="badge bg-<?= $isProfit ? 'success' : ($isLoss ? 'danger' : 'secondary') ?> badge-readable shadow-sm">
                            <?= $isProfit ? '🟢 UNTUNG (PROFIT)' : ($isLoss ? '🔴 MINUS (FLOATING LOSS)' : '⚪ IMPAS') ?>
                        </span>
                        <span class="badge bg-primary badge-readable app-num shadow-sm">
                            Target: +<?= $targetPct ?>% ($<?= number_format($targetPrice, 2) ?>)
                        </span>
                    </div>
                    <p class="app-micro-note mb-0" style="font-size: 0.9rem; color: #334155;">
                        <?= Html::encode($stock->name) ?> &bull; Sektor: <strong><?= Html::encode($stock->sector ?? 'Umum') ?></strong>
                        &bull; Tanggal Beli: <strong class="app-num"><?= Html::encode($position->buy_date ?? '—') ?></strong>
                    </p>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <?php if ($isProfit): ?>
                        <button type="button" class="btn btn-success btn-sm shadow-sm fw-bold d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#modalDetailSell">
                            <?= \app\helpers\SvgHelper::icon('cash-stack') ?> Realisasi Jual Untung
                        </button>
                    <?php elseif ($isLoss): ?>
                        <button type="button" class="btn btn-danger btn-sm shadow-sm fw-bold d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#modalDetailCutLoss">
                            <?= \app\helpers\SvgHelper::icon('shield-exclamation') ?> Eksekusi Cut Loss
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm shadow-sm fw-bold d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#modalDetailSell">
                            <?= \app\helpers\SvgHelper::icon('box-arrow-right') ?> Jual (Impas)
                        </button>
                    <?php endif; ?>
                    <a href="<?= Url::to(['/portfolio/refresh-prices', 'id' => $position->id]) ?>" class="btn btn-outline-success btn-sm shadow-sm fw-semibold" title="Ambil quote harga realtime terbaru dari Yahoo Finance">
                        <?= \app\helpers\SvgHelper::icon('arrow-repeat', ['class' => 'me-1']) ?> Update Harga Real-Time
                    </a>
                    <button type="button" class="btn btn-outline-secondary btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#modalEditPosition">
                        <?= \app\helpers\SvgHelper::icon('pencil-square') ?> Edit Posisi
                    </button>
                    <a href="<?= Url::to(['/portfolio/index']) ?>" class="btn btn-outline-primary btn-sm shadow-sm">
                        <?= \app\helpers\SvgHelper::icon('arrow-left') ?> Kembali ke Portofolio
                    </a>
                    <a href="<?= Url::to(['/stock/view', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-dark btn-sm shadow-sm">
                        <?= \app\helpers\SvgHelper::icon('box-arrow-up-right') ?> Fundamental Saham
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Ringkasan Posisi Saham (4 KPI Cards) -->
    <div class="row app-grid-wide mb-4">
        <!-- Card 1: Harga Beli & Modal -->
        <div class="col-6 col-lg-3">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-indigo">
                <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label mb-2">Harga Beli Awal (Avg)</div>
                        <div class="kpi-value text-dark app-num"><?= $fmt->asCurrency($buyPrice) ?></div>
                    </div>
                    <div class="kpi-subtext app-micro-note app-num">
                        Jumlah: <strong class="text-dark"><?= $position->getFormattedShares() ?> lbr</strong> (Modal: <?= $fmt->asCurrency($position->getTotalCost()) ?>)
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 2: Harga Pasar Terkini -->
        <div class="col-6 col-lg-3">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-cyan">
                <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div class="kpi-label text-primary mb-0">Harga Pasar Terkini</div>
                            <?php $quote = $position->getLiveQuoteDetails(); ?>
                            <?php if ($quote && !empty($quote['is_live'])): ?>
                                <span class="badge bg-success-subtle text-success border border-success badge-readable" title="Data real-time Yahoo Finance">
                                    <?= \app\helpers\SvgHelper::icon('broadcast') ?> LIVE
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="kpi-value text-primary app-num"><?= $fmt->asCurrency($currentPrice) ?></div>
                    </div>
                    <div class="kpi-subtext app-micro-note app-num">
                        <?php if ($quote): ?>
                            <span class="<?= $quote['change'] >= 0 ? 'text-success' : 'text-danger' ?> fw-semibold">
                                <?= $quote['change'] >= 0 ? '+' : '' ?><?= number_format($quote['change'], 2) ?> (<?= $quote['change_pct'] >= 0 ? '+' : '' ?><?= $quote['change_pct'] ?>%)
                            </span>
                            <span class="ms-1">&bull; <?= date('H:i', strtotime($quote['datetime'])) ?></span>
                        <?php else: ?>
                            Nilai: <strong class="text-dark"><?= $fmt->asCurrency($position->getCurrentValue()) ?></strong>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 3: Status Floating P/L -->
        <div class="col-6 col-lg-3">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 <?= $isProfit ? 'kpi-accent-emerald' : 'kpi-accent-rose' ?>">
                <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label <?= $isProfit ? 'text-success' : 'text-danger' ?> mb-2">Floating Profit / Loss</div>
                        <div class="kpi-value <?= $isProfit ? 'text-success' : 'text-danger' ?> app-num">
                            <?= ($plAmount >= 0 ? '+' : '') . $fmt->asCurrency($plAmount) ?>
                        </div>
                    </div>
                    <div class="kpi-subtext <?= $isProfit ? 'text-success' : 'text-danger' ?> fw-semibold app-num">
                        <?= ($plPct >= 0 ? '+' : '') . $plPct ?>% dari modal beli
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 4: Target Jual & Progress -->
        <div class="col-6 col-lg-3">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-amber">
                <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label text-primary mb-2">Target Jual (+<?= $targetPct ?>%)</div>
                        <div class="kpi-value text-primary app-num"><?= $fmt->asCurrency($targetPrice) ?></div>
                    </div>
                    <div class="kpi-subtext app-micro-note app-num">
                        Estimasi Cuan: <strong class="text-success">+<?= $fmt->asCurrency($position->getTargetProfitAmount()) ?></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Nav Tab Navigasi Fitur -->
    <ul class="nav nav-tabs nav-fill mb-4 bg-white rounded-top shadow-sm border" id="portfolioTab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= $isLoss ? 'active' : '' ?> fw-bold py-3 text-danger" id="averaging-tab" data-bs-toggle="tab" data-bs-target="#averaging-pane" type="button" role="tab">
                <?= \app\helpers\SvgHelper::icon('tools', ['class' => 'text-danger me-2']) ?> 1. Strategi &amp; Kalkulator Average Down (Ketika Minus)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= !$isLoss ? 'active' : '' ?> fw-bold py-3 text-success" id="target-tab" data-bs-toggle="tab" data-bs-target="#target-pane" type="button" role="tab">
                <?= \app\helpers\SvgHelper::icon('bullseye', ['class' => 'text-success me-2']) ?> 2. Target Untung &amp; Exit Plan (Jual Berapa?)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold py-3 text-primary" id="analysis-tab" data-bs-toggle="tab" data-bs-target="#analysis-pane" type="button" role="tab">
                <?= \app\helpers\SvgHelper::icon('cpu-fill', ['class' => 'text-primary me-2']) ?> 3. Pusat Analisis Multi-Fitur (Candle, RSI, MA, Fibo)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold py-3 text-dark" id="history-tab" data-bs-toggle="tab" data-bs-target="#history-pane" type="button" role="tab">
                <?= \app\helpers\SvgHelper::icon('clock-history', ['class' => 'text-primary me-2']) ?> 4. Riwayat Skenario Diterapkan (<?= count($histories ?? []) ?>)
            </button>
        </li>
    </ul>

    <div class="tab-content" id="portfolioTabContent">
        <!-- ========================================== -->
        <!-- TAB 1: STRATEGI & KALKULATOR AVERAGE DOWN  -->
        <!-- ========================================== -->
        <div class="tab-pane fade <?= $isLoss ? 'show active' : '' ?>" id="averaging-pane" role="tabpanel">
            <!-- Alert Penjelasan Konsep Average Down -->
            <div class="alert alert-info border-0 shadow-sm d-flex align-items-start align-items-md-center gap-3 mb-4 p-3 p-md-4">
                <div class="display-6 text-info flex-shrink-0"><?= \app\helpers\SvgHelper::icon('lightbulb-fill') ?></div>
                <div>
                    <h5 class="alert-heading fw-bold mb-1">Strategi Smart Averaging: Cukup 1 atau 2 Kali, Keluar Untung!</h5>
                    <p class="mb-0" style="color: #334155; font-size: 0.9rem; line-height: 1.6;">
                        Tidak perlu average down secara membabi buta setiap kali saham turun. Sistem menganalisis titik pantulan teknikal terbaik (Support &amp; Confluence), memandu Anda <strong>membeli di harga support presisi</strong> dan <strong>menjual di harga target/resistance</strong> agar langsung keluar dalam posisi <strong>untung (profit)</strong> hanya dengan pantulan kecil!
                    </p>
                </div>
            </div>

            <?php $smartPlan = $dcaData['smart_plan'] ?? null; ?>
            <?php if (!empty($smartPlan)): ?>
                <!-- ======================================================== -->
                <!-- PANDUAN PINTAR: SMART 2-STEP RECOVERY & EXIT PLAN       -->
                <!-- ======================================================== -->
                <div class="card border-0 shadow-sm mb-4 bg-gradient border-start border-success border-5" style="background: linear-gradient(135deg, #f8fdf9 0%, #ffffff 100%);">
                    <div class="card-body p-3 p-md-4">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4 pb-3 border-bottom">
                            <div>
                                <span class="badge bg-success-subtle text-success border border-success fw-bold badge-readable mb-2">
                                    <?= \app\helpers\SvgHelper::icon('stars', ['class' => 'me-1']) ?> REKOMENDASI PINTAR SISTEM (ANTI-BLIND DCA)
                                </span>
                                <h4 class="fw-bold text-dark mb-1">Rencana Pemulihan 2 Tahap (Smart 2-Step Recovery)</h4>
                                <div class="app-micro-note">Cukup maksimal 1 atau 2 kali beli bertahap, lalu exit cuan saat rebound teknikal</div>
                            </div>
                            <div class="text-md-end">
                                <span class="badge bg-<?= $smartPlan['verdict_badge'] ?> badge-readable fs-6">
                                    <?= Html::encode($smartPlan['verdict']) ?>
                                </span>
                                <div class="app-micro-note mt-2 app-num">Confluence Reversal: <strong class="text-dark"><?= $smartPlan['confluence_score'] ?>%</strong></div>
                            </div>
                        </div>

                        <!-- 2 Langkah Presisi (Step 1 & Step 2) -->
                        <div class="row app-grid-wide mb-4">
                            <!-- STEP 1: Main Recovery (Sekali DCA Saja Cuan) -->
                            <div class="col-lg-6">
                                <div class="card h-100 border border-success border-2 shadow-sm rounded-3 overflow-hidden">
                                    <div class="card-header bg-success text-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                        <span class="fw-bold"><?= \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'me-1']) ?> LANGKAH 1: Amunisi Utama (Sekali DCA)</span>
                                        <span class="badge bg-white text-success badge-readable fw-bold">Paling Disarankan</span>
                                    </div>
                                    <div class="card-body p-3 p-md-4">
                                        <div class="row app-grid-wide mb-3">
                                            <div class="col-6">
                                                <div class="app-stat-tile text-center">
                                                    <div class="app-label mb-1">BELI DI HARGA</div>
                                                    <div class="h4 mb-1 fw-bold text-primary app-num"><?= $fmt->asCurrency($smartPlan['recommended_buy_price']) ?></div>
                                                    <div class="app-micro-note app-num">Sebanyak <strong>+<?= \app\models\PortfolioPosition::formatShares($smartPlan['recommended_buy_shares']) ?> lbr</strong> (1x modal)</div>
                                                </div>
                                            </div>
                                            <div class="col-6">
                                                <div class="app-stat-tile text-center" style="background-color: #ecfdf5; border-color: #a7f3d0;">
                                                    <div class="app-label text-success mb-1">JUAL EXIT DI HARGA</div>
                                                    <div class="h4 mb-1 fw-bold text-success app-num"><?= $fmt->asCurrency($smartPlan['recommended_sell_price']) ?></div>
                                                    <div class="fw-semibold text-success app-num" style="font-size: 0.8rem;">Potensi Cuan: <strong>+<?= $fmt->asCurrency($smartPlan['recommended_sell_profit']) ?></strong></div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="table-responsive mb-3">
                                            <table class="table table-borderless app-kv-table align-middle mb-0">
                                                <tbody>
                                                    <tr class="border-bottom">
                                                        <td>Modal Rata-Rata Baru (Avg)</td>
                                                        <td class="text-end fw-bold text-dark app-num"><?= $fmt->asCurrency($smartPlan['new_avg_price']) ?></td>
                                                    </tr>
                                                    <tr class="border-bottom">
                                                        <td>Pantulan yang Dibutuhkan untuk BEP</td>
                                                        <td class="text-end fw-bold text-primary app-num">+<?= $smartPlan['bep_rebound_needed'] ?>%</td>
                                                    </tr>
                                                    <tr>
                                                        <td>Pantulan untuk Langsung Exit Cuan</td>
                                                        <td class="text-end fw-bold text-success app-num">+<?= $smartPlan['recommended_rebound_needed'] ?>% saja</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>

                                        <?php $sc1 = $smartPlan['step1_scenario']; ?>
                                        <?php $formApply1 = ActiveForm::begin(['action' => ['/portfolio/apply-average', 'id' => $position->id], 'method' => 'post']); ?>
                                            <input type="hidden" name="new_avg_price" value="<?= $sc1['new_avg_price'] ?>">
                                            <input type="hidden" name="new_total_shares" value="<?= $sc1['new_total_shares'] ?>">
                                            <input type="hidden" name="scenario_name" value="<?= Html::encode($sc1['title']) ?>">
                                            <input type="hidden" name="add_price" value="<?= $sc1['add_price'] ?>">
                                            <input type="hidden" name="add_shares" value="<?= $sc1['add_shares'] ?>">
                                            <input type="hidden" name="add_cost" value="<?= $sc1['add_cost'] ?>">
                                            <input type="hidden" name="notes" value="Eksekusi Smart Step 1: Beli di $<?= $sc1['add_price'] ?> (+<?= \app\models\PortfolioPosition::formatShares($sc1['add_shares']) ?> lbr), Target Exit di $<?= number_format($smartPlan['recommended_sell_price'], 2) ?>">
                                            <button type="submit" class="btn btn-success btn-sm w-100 fw-bold shadow-sm py-2" onclick="return confirm('Terapkan Smart Step 1 ke portofolio Anda?');">
                                                <?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'me-1']) ?> Eksekusi Smart Step 1 (Avg Baru: <?= $fmt->asCurrency($sc1['new_avg_price']) ?>)
                                            </button>
                                        <?php ActiveForm::end(); ?>
                                    </div>
                                </div>
                            </div>

                            <!-- STEP 2: Defensive Backup (Jika Terjadi Koreksi Tambahan) -->
                            <div class="col-lg-6">
                                <div class="card h-100 border border-secondary border-opacity-50 shadow-sm rounded-3 overflow-hidden">
                                    <div class="card-header bg-dark text-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                        <span class="fw-bold"><?= \app\helpers\SvgHelper::icon('shield-shaded', ['class' => 'me-1']) ?> LANGKAH 2: Amunisi Cadangan Terakhir</span>
                                        <span class="badge bg-secondary badge-readable">Hanya jika turun lagi</span>
                                    </div>
                                    <div class="card-body p-3 p-md-4">
                                        <div class="row app-grid-wide mb-3">
                                            <div class="col-6">
                                                <div class="app-stat-tile text-center">
                                                    <div class="app-label mb-1">BELI DI SUPPORT 2</div>
                                                    <div class="h4 mb-1 fw-bold text-dark app-num"><?= $fmt->asCurrency($smartPlan['step2_price']) ?></div>
                                                    <div class="app-micro-note app-num">Sebanyak <strong>+<?= \app\models\PortfolioPosition::formatShares($smartPlan['step2_shares']) ?> lbr</strong> (1.5x modal)</div>
                                                </div>
                                            </div>
                                            <div class="col-6">
                                                <div class="app-stat-tile text-center">
                                                    <div class="app-label text-success mb-1">JUAL EXIT DI HARGA</div>
                                                    <div class="h4 mb-1 fw-bold text-success app-num"><?= $fmt->asCurrency($smartPlan['step2_sell_price']) ?></div>
                                                    <div class="fw-semibold text-success app-num" style="font-size: 0.8rem;">Potensi Cuan: <strong>+<?= $fmt->asCurrency($smartPlan['step2_sell_profit']) ?></strong></div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="table-responsive mb-3">
                                            <table class="table table-borderless app-kv-table align-middle mb-0">
                                                <tbody>
                                                    <tr class="border-bottom">
                                                        <td>Modal Rata-Rata Total Akhir</td>
                                                        <td class="text-end fw-bold text-dark app-num"><?= $fmt->asCurrency($smartPlan['step2_new_avg']) ?></td>
                                                    </tr>
                                                    <tr class="border-bottom">
                                                        <td>Pantulan yang Dibutuhkan untuk Cuan</td>
                                                        <td class="text-end fw-bold text-success app-num">+<?= $smartPlan['step2_rebound_needed'] ?>%</td>
                                                    </tr>
                                                    <tr>
                                                        <td>Batas Pengaman Disiplin (Hard Stop Loss)</td>
                                                        <td class="text-end fw-bold text-danger app-num"><?= $fmt->asCurrency($smartPlan['stop_loss_price']) ?> (<?= $smartPlan['stop_loss_pct'] ?>%)</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>

                                        <?php $sc2 = $smartPlan['step2_scenario']; ?>
                                        <?php $formApply2 = ActiveForm::begin(['action' => ['/portfolio/apply-average', 'id' => $position->id], 'method' => 'post']); ?>
                                            <input type="hidden" name="new_avg_price" value="<?= $sc2['new_avg_price'] ?>">
                                            <input type="hidden" name="new_total_shares" value="<?= $sc2['new_total_shares'] ?>">
                                            <input type="hidden" name="scenario_name" value="<?= Html::encode($sc2['title']) ?>">
                                            <input type="hidden" name="add_price" value="<?= $sc2['add_price'] ?>">
                                            <input type="hidden" name="add_shares" value="<?= $sc2['add_shares'] ?>">
                                            <input type="hidden" name="add_cost" value="<?= $sc2['add_cost'] ?>">
                                            <input type="hidden" name="notes" value="Eksekusi Smart Step 2: Beli cadangan di $<?= $sc2['add_price'] ?> (+<?= \app\models\PortfolioPosition::formatShares($sc2['add_shares']) ?> lbr), Target Exit di $<?= number_format($smartPlan['step2_sell_price'], 2) ?>">
                                            <button type="submit" class="btn btn-outline-dark btn-sm w-100 fw-bold shadow-sm py-2" onclick="return confirm('Terapkan Smart Step 2 ke portofolio Anda?');">
                                                <?= \app\helpers\SvgHelper::icon('shield-fill', ['class' => 'me-1']) ?> Eksekusi Smart Step 2 (Avg Baru: <?= $fmt->asCurrency($sc2['new_avg_price']) ?>)
                                            </button>
                                        <?php ActiveForm::end(); ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Banner Edukasi Disiplin -->
                        <div class="alert alert-warning border-0 mb-0 py-3 px-3 px-md-4 d-flex align-items-center gap-3" style="font-size: 0.875rem; line-height: 1.55;">
                            <?= \app\helpers\SvgHelper::icon('shield-exclamation', ['class' => 'fs-4 text-warning-emphasis flex-shrink-0']) ?>
                            <div>
                                <strong>Kunci Sukses:</strong> Cukup jalankan <strong>Langkah 1</strong> jika harga langsung memantul. Siapkan <strong>Langkah 2</strong> hanya jika market terkoreksi lebih lanjut ke Support 2. Jika harga menembus ke bawah <strong class="app-num"><?= $fmt->asCurrency($smartPlan['stop_loss_price']) ?></strong>, <strong>JANGAN</strong> average down lagi &mdash; disiplin cut loss demi melindungi aset Anda.
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Tabel Perbandingan Skenario Averaging Down -->
            <div class="table-card-unified mb-4">
                <div class="table-card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h5 class="mb-0 fw-bold text-dark">
                        <?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-2']) ?> Simulasi <?= count($dcaData['scenarios']) ?> Skenario Averaging Down
                    </h5>
                    <span class="badge bg-light text-dark border badge-readable app-num">Target Untung: +<?= $targetPct ?>%</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-unified table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="min-width: 230px;">Skenario</th>
                                <th class="text-end" style="min-width: 145px;">Harga Beli Tambahan</th>
                                <th class="text-center" style="min-width: 150px;">Lembar Tambahan</th>
                                <th class="text-end" style="min-width: 135px;">Modal Tambahan</th>
                                <th class="text-end text-primary" style="min-width: 165px;">Harga Rata-Rata Baru (Avg)</th>
                                <th class="text-center" style="min-width: 145px;">Turun Dari Beli Awal</th>
                                <th class="text-end text-success" style="min-width: 165px;">Target Jual Baru (+<?= $targetPct ?>%)</th>
                                <th class="text-center" style="min-width: 185px;">Kenaikan Yg Dibutuhkan</th>
                                <th class="text-center" style="min-width: 135px;">Aksi Cepat</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- Baris Kondisi Sekarang Tanpa Averaging -->
                            <tr class="table-warning bg-opacity-10">
                                <td>
                                    <strong class="text-dark">Tanpa Averaging (Kondisi Saat Ini)</strong>
                                    <div class="app-micro-note mt-1">Menunggu harga balik ke modal lama</div>
                                </td>
                                <td class="text-end app-num">—</td>
                                <td class="text-center app-num"><?= $position->getFormattedShares() ?> lbr</td>
                                <td class="text-end app-num">—</td>
                                <td class="text-end fw-bold app-num"><?= $fmt->asCurrency($buyPrice) ?></td>
                                <td class="text-center app-num">0%</td>
                                <td class="text-end fw-bold text-primary app-num"><?= $fmt->asCurrency($targetPrice) ?></td>
                                <td class="text-center app-num">
                                    <span class="badge bg-danger badge-readable">Butuh naik +<?= $dcaData['old_rebound_to_target'] ?>%</span>
                                </td>
                                <td class="text-center app-micro-note">Posisi Saat Ini</td>
                            </tr>

                            <?php foreach ($dcaData['scenarios'] as $scKey => $sc): ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-<?= $sc['badge_class'] ?> badge-readable mb-1"><?= Html::encode($sc['title']) ?></span>
                                        <div class="app-micro-note mt-1" style="white-space: normal;"><?= Html::encode($sc['description']) ?></div>
                                    </td>
                                    <td class="text-end fw-bold app-num">
                                        <?= $fmt->asCurrency($sc['add_price']) ?>
                                    </td>
                                    <td class="text-center app-num">
                                        <span class="fw-semibold">+<?= \app\models\PortfolioPosition::formatShares($sc['add_shares']) ?> lbr</span>
                                        <div class="app-micro-note">(Total: <?= \app\models\PortfolioPosition::formatShares($sc['new_total_shares']) ?>)</div>
                                    </td>
                                    <td class="text-end app-micro-note fw-semibold app-num">
                                        +<?= $fmt->asCurrency($sc['add_cost']) ?>
                                    </td>
                                    <td class="text-end fw-bold text-primary fs-6 app-num">
                                        <?= $fmt->asCurrency($sc['new_avg_price']) ?>
                                    </td>
                                    <td class="text-center text-success fw-bold app-num">
                                        -<?= $sc['reduction_pct'] ?>%
                                        <div class="app-micro-note">(-$<?= number_format($sc['reduction_amount'], 2) ?>)</div>
                                    </td>
                                    <td class="text-end fw-bold text-success fs-6 app-num">
                                        <?= $fmt->asCurrency($sc['new_target_price']) ?>
                                        <div class="app-micro-note">Cuan: +<?= $fmt->asCurrency($sc['new_target_net_profit']) ?></div>
                                    </td>
                                    <td class="text-center app-num">
                                        <span class="badge bg-<?= $sc['difficulty']['class'] ?? 'success' ?> badge-readable mb-1">
                                            Target: +<?= $sc['rebound_to_target_pct'] ?>%
                                        </span>
                                        <div class="app-micro-note">Impas di +<?= $sc['rebound_to_breakeven_pct'] ?>%</div>
                                        <div class="fw-semibold" style="font-size: 0.78rem; color: #334155;"><?= $sc['difficulty']['text'] ?? '' ?></div>
                                    </td>
                                    <td class="text-center">
                                        <?php $formApply = ActiveForm::begin(['action' => ['/portfolio/apply-average', 'id' => $position->id], 'method' => 'post']); ?>
                                            <input type="hidden" name="new_avg_price" value="<?= $sc['new_avg_price'] ?>">
                                            <input type="hidden" name="new_total_shares" value="<?= $sc['new_total_shares'] ?>">
                                            <input type="hidden" name="scenario_name" value="<?= Html::encode($sc['title']) ?>">
                                            <input type="hidden" name="add_price" value="<?= $sc['add_price'] ?>">
                                            <input type="hidden" name="add_shares" value="<?= $sc['add_shares'] ?>">
                                            <input type="hidden" name="add_cost" value="<?= $sc['add_cost'] ?>">
                                            <input type="hidden" name="notes" value="Eksekusi <?= Html::encode($sc['title']) ?> di harga $<?= $sc['add_price'] ?> (+<?= \app\models\PortfolioPosition::formatShares($sc['add_shares']) ?> lbr)">
                                            <button type="submit" class="btn btn-outline-success btn-sm px-3 fw-semibold text-nowrap" onclick="return confirm('Terapkan harga rata-rata baru $<?= $sc['new_avg_price'] ?> dan total <?= \app\models\PortfolioPosition::formatShares($sc['new_total_shares']) ?> lembar ke posisi portofolio Anda?');">
                                                <?= \app\helpers\SvgHelper::icon('check-lg') ?> Terapkan
                                            </button>
                                        <?php ActiveForm::end(); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Kalkulator Simulasi Averaging Interaktif (Multi-Mode Live Calculator) -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header app-card-header d-flex justify-content-between align-items-center flex-wrap gap-3">
                    <div>
                        <h5 class="fw-bold text-dark mb-1">
                            <?= \app\helpers\SvgHelper::icon('calculator-fill', ['class' => 'text-primary me-2']) ?> Kalkulator Averaging Interaktif Kustom
                        </h5>
                        <div class="app-micro-note">Simulasikan pembelian tambahan berdasarkan modal uang, lembar saham, atau target pantulan cepat</div>
                    </div>
                    <div class="btn-group btn-group-sm" role="group" id="calc-mode-group">
                        <input type="radio" class="btn-check" name="calc_mode" id="mode-shares" value="shares" checked autocomplete="off">
                        <label class="btn btn-outline-primary" for="mode-shares"><?= \app\helpers\SvgHelper::icon('pie-chart', ['class' => 'me-1']) ?> Jumlah Lembar</label>

                        <input type="radio" class="btn-check" name="calc_mode" id="mode-budget" value="budget" autocomplete="off">
                        <label class="btn btn-outline-primary" for="mode-budget"><?= \app\helpers\SvgHelper::icon('cash', ['class' => 'me-1']) ?> Budget Modal ($)</label>

                        <input type="radio" class="btn-check" name="calc_mode" id="mode-rebound" value="rebound" autocomplete="off">
                        <label class="btn btn-outline-primary" for="mode-rebound"><?= \app\helpers\SvgHelper::icon('lightning-charge', ['class' => 'me-1']) ?> Target Pantulan (%)</label>
                    </div>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div class="row app-grid-wide align-items-end mb-4">
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold text-dark">Rencana Harga Beli ($)</label>
                            <input type="number" step="any" min="0.0001" id="custom-add-price" class="form-control fw-bold text-primary app-num" value="<?= $currentPrice ?>">
                            <div class="d-flex gap-2 mt-2 flex-wrap">
                                <button type="button" class="btn btn-outline-secondary btn-sm badge-readable app-num" id="btn-use-current-price" title="Gunakan harga real-time saat ini">
                                    Real: $<?= number_format($currentPrice, 2) ?>
                                </button>
                                <?php if (!empty($multiAnalysis['best_support_price'])): ?>
                                    <button type="button" class="btn btn-outline-info text-dark btn-sm badge-readable app-num" id="btn-use-support-price" title="Gunakan harga level support terkuat">
                                        Support: $<?= number_format((float)$multiAnalysis['best_support_price'], 2) ?>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Mode Lembar -->
                        <div class="col-md-3 col-6" id="input-shares-container">
                            <label class="form-label fw-bold text-dark">Rencana Lembar Tambahan</label>
                            <input type="number" step="any" min="0.000001" id="custom-add-shares" class="form-control fw-bold app-num" value="<?= $shares ?>">
                            <div class="form-text app-micro-note">Bisa pecahan/desimal</div>
                        </div>

                        <!-- Mode Budget Modal ($) -->
                        <div class="col-md-3 col-6 d-none" id="input-budget-container">
                            <label class="form-label fw-bold text-dark">Budget Modal Tersedia ($)</label>
                            <input type="number" step="any" min="0.01" id="custom-budget" class="form-control fw-bold app-num" value="<?= round($currentPrice * $shares, 2) ?>">
                            <div class="form-text app-micro-note">Alokasi dana Anda dalam USD</div>
                        </div>

                        <!-- Mode Target Pantulan (%) -->
                        <div class="col-md-3 col-6 d-none" id="input-rebound-container">
                            <label class="form-label fw-bold text-dark">Target Pantulan ke Impas (%)</label>
                            <div class="input-group">
                                <input type="number" step="0.5" min="0.1" id="custom-rebound-target" class="form-control fw-bold app-num" value="5.0">
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="form-text app-micro-note">Saham mantul segini langsung BEP</div>
                        </div>

                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold text-dark">Target Untung Diinginkan (%)</label>
                            <div class="input-group">
                                <input type="number" step="0.1" min="0.1" id="custom-target-pct" class="form-control app-num" value="<?= $targetPct ?>">
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="form-text app-micro-note">Target profit setelah averaging</div>
                        </div>

                        <div class="col-md-3 col-6">
                            <button type="button" id="btn-calc-custom" class="btn btn-outline-primary w-100 fw-bold">
                                <?= \app\helpers\SvgHelper::icon('arrow-repeat') ?> Hitung Ulang
                            </button>
                        </div>
                    </div>

                    <!-- Output Hasil Live Calculator (2x2 Mobile, 4x1 Desktop Stat Tiles) -->
                    <div class="row app-grid-wide pt-3 border-top mb-4">
                        <div class="col-6 col-lg-3">
                            <div class="app-stat-tile text-center">
                                <div class="app-label mb-2">Modal &amp; Lembar Tambahan</div>
                                <div class="h5 mb-1 fw-bold text-dark app-num" id="res-add-info">—</div>
                                <div class="app-micro-note app-num" id="res-total-shares-info">—</div>
                            </div>
                        </div>
                        <div class="col-6 col-lg-3">
                            <div class="app-stat-tile app-stat-tile-active text-center">
                                <div class="app-label mb-2">Harga Modal Rata-Rata Baru</div>
                                <div class="h4 mb-1 fw-bold text-primary app-num" id="res-new-avg">—</div>
                                <div class="fw-semibold text-success app-num" id="res-reduction-info" style="font-size: 0.8rem;">—</div>
                            </div>
                        </div>
                        <div class="col-6 col-lg-3">
                            <div class="app-stat-tile text-center">
                                <div class="app-label mb-2">Pantulan Dibutuhkan ke Impas</div>
                                <div class="h5 mb-1 fw-bold text-dark app-num" id="res-bep-rebound">—</div>
                                <div id="res-difficulty-badge" style="font-size: 0.8rem;">—</div>
                            </div>
                        </div>
                        <div class="col-6 col-lg-3">
                            <div class="app-stat-tile text-center">
                                <div class="app-label mb-2">Target Jual (+<span id="lbl-target-pct"><?= $targetPct ?></span>%)</div>
                                <div class="h4 mb-1 fw-bold text-success app-num" id="res-new-target">—</div>
                                <div class="app-micro-note app-num" id="res-profit-info">—</div>
                            </div>
                        </div>
                    </div>

                    <!-- Tombol Terapkan Hasil Kustom ke Portofolio -->
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div class="app-micro-note" id="res-summary-note">
                            <?= \app\helpers\SvgHelper::icon('info-circle', ['class' => 'me-1']) ?> Perhitungan di atas otomatis diperbarui secara live setiap ada input baru.
                        </div>
                        <?php $formApplyCustom = ActiveForm::begin([
                            'action' => ['/portfolio/apply-average', 'id' => $position->id],
                            'method' => 'post',
                            'options' => ['id' => 'form-apply-custom']
                        ]); ?>
                            <input type="hidden" name="new_avg_price" id="custom-form-new-avg" value="">
                            <input type="hidden" name="new_total_shares" id="custom-form-new-shares" value="">
                            <input type="hidden" name="scenario_name" value="Kalkulator Kustom Averaging">
                            <input type="hidden" name="add_price" id="custom-form-add-price" value="">
                            <input type="hidden" name="add_shares" id="custom-form-add-shares" value="">
                            <input type="hidden" name="add_cost" id="custom-form-add-cost" value="">
                            <input type="hidden" name="notes" id="custom-form-notes" value="">
                            <button type="submit" class="btn btn-success fw-bold shadow-sm" id="btn-apply-custom" onclick="return confirm('Terapkan harga rata-rata baru ini ke posisi portofolio Anda?');" disabled>
                                <?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'me-1']) ?> Terapkan Hasil Kustom ke Portofolio
                            </button>
                        <?php ActiveForm::end(); ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- TAB 2: RENCANA TARGET KEUNTUNGAN (PROFIT)  -->
        <!-- ========================================== -->
        <div class="tab-pane fade <?= !$isLoss ? 'show active' : '' ?>" id="target-pane" role="tabpanel">
            <div class="row app-grid-wide">
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header app-card-header">
                            <h5 class="mb-0 fw-bold text-success">
                                <?= \app\helpers\SvgHelper::icon('cash-stack', ['class' => 'me-2']) ?> Rencana Penjualan Bertahap (Multi-Target TP)
                            </h5>
                        </div>
                        <div class="card-body p-3 p-md-4">
                            <p class="app-micro-note mb-3" style="font-size: 0.9rem; color: #334155;">
                                Berdasarkan harga beli Anda di <strong class="app-num text-dark"><?= $fmt->asCurrency($buyPrice) ?></strong>, berikut adalah target harga jual presisi dan proyeksi laba bersih:
                            </p>

                            <ul class="list-group list-group-flush app-checklist mb-4">
                                <?php
                                $tpTiers = [
                                    ['label' => 'Target Cepat (Konservatif)', 'pct' => 3.0, 'badge' => 'primary'],
                                    ['label' => 'Target Swing Normal', 'pct' => 5.0, 'badge' => 'success'],
                                    ['label' => 'Target Momentum Bagus', 'pct' => 10.0, 'badge' => 'info text-dark'],
                                    ['label' => 'Target Big Runner', 'pct' => 15.0, 'badge' => 'warning text-dark'],
                                ];
                                foreach ($tpTiers as $tier):
                                    $tpPrice = round($buyPrice * (1 + ($tier['pct'] / 100)), 2);
                                    $tpProfit = round(($tpPrice - $buyPrice) * $shares, 2);
                                    $needGain = $currentPrice > 0 ? round((($tpPrice - $currentPrice) / $currentPrice) * 100, 2) : 0;
                                    $isReached = ($currentPrice >= $tpPrice);
                                ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center border-bottom">
                                        <div>
                                            <span class="badge bg-<?= $tier['badge'] ?> badge-readable app-num mb-2">+<?= $tier['pct'] ?>% &mdash; <?= $tier['label'] ?></span>
                                            <div class="h5 mb-1 fw-bold text-dark app-num"><?= $fmt->asCurrency($tpPrice) ?></div>
                                            <div class="app-micro-note app-num">
                                                <?php if ($isReached): ?>
                                                    <span class="text-success fw-bold"><?= \app\helpers\SvgHelper::icon('check-circle-fill') ?> Sudah Terlampaui!</span>
                                                <?php else: ?>
                                                    <span>Kurang +<?= $needGain ?>% dari harga pasar saat ini</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <div class="h5 mb-1 fw-bold text-success app-num">+<?= $fmt->asCurrency($tpProfit) ?></div>
                                            <div class="app-micro-note">Laba Bersih</div>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>

                            <div class="p-3 bg-light rounded border" style="font-size: 0.875rem; line-height: 1.55; color: #334155;">
                                <?= \app\helpers\SvgHelper::icon('info-circle', ['class' => 'text-primary me-1']) ?>
                                <strong>Tips Eksekusi Jual Profesional:</strong> Jual 50% porsi saham Anda saat Target 1 (3%) tercapai untuk mengunci keuntungan pasti, lalu geser batas Stop Loss ke titik impas (Breakeven) untuk 50% sisanya.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header app-card-header">
                            <h5 class="mb-0 fw-bold text-dark">
                                <?= \app\helpers\SvgHelper::icon('speedometer2', ['class' => 'text-primary me-2']) ?> Status Pencapaian Target Saat Ini
                            </h5>
                        </div>
                        <div class="card-body p-3 p-md-4 text-center">
                            <div class="display-5 fw-bold text-<?= $isProfit ? 'success' : 'secondary' ?> mb-2 app-num">
                                <?= ($plPct >= 0 ? '+' : '') . $plPct ?>%
                            </div>
                            <p class="app-micro-note mb-4" style="font-size: 0.9rem;">
                                Posisi saat ini terhadap Target Profit yang ditetapkan (+<?= $targetPct ?>%)
                            </p>

                            <div class="progress mb-3" style="height: 25px;">
                                <div class="progress-bar bg-<?= $isProfit ? 'success' : 'secondary' ?> fw-bold app-num" role="progressbar" style="width: <?= $position->getProgressToTargetPct() ?>%;">
                                    <?= $position->getProgressToTargetPct() ?>% Menuju Target
                                </div>
                            </div>
                            <div class="row app-grid-wide mb-4 text-center">
                                <div class="col-4">
                                    <div class="app-stat-tile">
                                        <span class="app-label d-block mb-1">Harga Beli</span>
                                        <strong class="text-dark app-num"><?= $fmt->asCurrency($buyPrice) ?></strong>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="app-stat-tile">
                                        <span class="app-label d-block mb-1">Sekarang</span>
                                        <strong class="text-primary app-num"><?= $fmt->asCurrency($currentPrice) ?></strong>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="app-stat-tile">
                                        <span class="app-label d-block mb-1">Target Jual</span>
                                        <strong class="text-success app-num"><?= $fmt->asCurrency($targetPrice) ?></strong>
                                    </div>
                                </div>
                            </div>

                            <div class="card bg-light border p-3 p-md-4 text-start" style="font-size: 0.9rem; line-height: 1.55;">
                                <h6 class="fw-bold mb-2 text-dark"><?= \app\helpers\SvgHelper::icon('shield-check', ['class' => 'text-success me-1']) ?> Rekomendasi Tindakan:</h6>
                                <?php if ($isProfit && $currentPrice >= $targetPrice): ?>
                                    <p class="text-success fw-bold mb-1">🎉 TARGET PROFIT TELAH TERCAPAI!</p>
                                    <p class="app-micro-note mb-3">Harga saat ini (<span class="app-num fw-semibold"><?= $fmt->asCurrency($currentPrice) ?></span>) sudah menyentuh target <span class="app-num"><?= $targetPct ?>%</span>. Sangat disarankan untuk segera merealisasikan keuntungan (Sell/Take Profit).</p>
                                    <button type="button" class="btn btn-success btn-sm w-100 fw-bold shadow-sm py-2" data-bs-toggle="modal" data-bs-target="#modalDetailSell">
                                        <?= \app\helpers\SvgHelper::icon('cash-stack', ['class' => 'me-1']) ?> Realisasikan Jual Untung Sekarang
                                    </button>
                                <?php elseif ($isProfit): ?>
                                    <p class="text-primary fw-bold mb-1">📈 DALAM TREN UNTUNG MENUJU TARGET</p>
                                    <p class="app-micro-note mb-3">Posisi Anda sedang mengapung profit <span class="app-num fw-semibold">+<?= $plPct ?>%</span>. Pertahankan posisi dengan trailing stop hingga menyentuh <span class="app-num"><?= $fmt->asCurrency($targetPrice) ?></span> atau kunci keuntungan sebagian sekarang.</p>
                                    <button type="button" class="btn btn-outline-success btn-sm w-100 fw-bold shadow-sm py-2" data-bs-toggle="modal" data-bs-target="#modalDetailSell">
                                        <?= \app\helpers\SvgHelper::icon('cash-coin', ['class' => 'me-1']) ?> Kunci / Jual Untung Sebagian
                                    </button>
                                <?php else: ?>
                                    <p class="text-danger fw-bold mb-1">⚠️ SEDANG MINUS DARI HARGA BELI</p>
                                    <p class="app-micro-note mb-3">Harga saat ini di bawah harga modal beli. Anda bisa membatasi risiko kerugian dengan <strong>Cut Loss</strong>, atau menggunakan <strong>Kalkulator Average Down</strong> di Tab 1.</p>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-outline-danger btn-sm w-50 fw-bold shadow-sm py-2" data-bs-toggle="modal" data-bs-target="#modalDetailCutLoss">
                                            <?= \app\helpers\SvgHelper::icon('shield-x', ['class' => 'me-1']) ?> Cut Loss
                                        </button>
                                        <a href="#averaging-pane" onclick="document.getElementById('averaging-tab').click();" class="btn btn-outline-primary btn-sm w-50 fw-bold shadow-sm py-2">
                                            <?= \app\helpers\SvgHelper::icon('tools', ['class' => 'me-1']) ?> Average Down
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- TAB 3: PUSAT ANALISIS MULTI-FITUR LENGKAP  -->
        <!-- ========================================== -->
        <div class="tab-pane fade" id="analysis-pane" role="tabpanel">
            <!-- Verdict Kesimpulan Analisis Confluence -->
            <div class="card border-0 shadow-sm bg-<?= $multiAnalysis['verdict_badge'] ?> bg-opacity-10 border-start border-<?= $multiAnalysis['verdict_badge'] ?> border-5 mb-4">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <span class="badge bg-<?= $multiAnalysis['verdict_badge'] ?> badge-readable fs-6">
                            <?= Html::encode($multiAnalysis['verdict']) ?>
                        </span>
                        <div class="fw-bold text-<?= $multiAnalysis['verdict_badge'] ?> app-num">
                            Confluence Score: <strong><?= $multiAnalysis['confluence_score'] ?>% Bullish Reversal</strong>
                        </div>
                    </div>
                    <p class="text-dark fw-semibold mb-2" style="line-height: 1.55;">
                        <?= Html::encode($multiAnalysis['verdict_explanation']) ?>
                    </p>
                    <?php if (!empty($multiAnalysis['best_support_price'])): ?>
                        <div style="color: #334155; font-size: 0.9rem;">
                            <?= \app\helpers\SvgHelper::icon('geo-alt-fill', ['class' => 'text-danger me-1']) ?> Area Support Beli Terbaik Berdasarkan Analisis: 
                            <strong class="text-primary fs-6 app-num"><?= $fmt->asCurrency($multiAnalysis['best_support_price']) ?></strong>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 6 Feature Cards Grid -->
            <div class="row app-grid-wide">
                <!-- 1. Candlestick Scanner Analysis -->
                <div class="col-md-6 col-lg-4">
                    <div class="card h-100 border-0 shadow-sm border-top border-warning border-4">
                        <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-warning text-dark badge-readable">Price Action</span>
                                    <span class="app-micro-note">Pola Candle</span>
                                </div>
                                <h6 class="fw-bold text-dark mb-2">🕯️ Candlestick Reversal</h6>
                                <?php if ($candlestick !== null): ?>
                                    <div class="mb-2">
                                        Pola: <strong><?= Html::encode($candlestick['pattern_name']) ?></strong>
                                        <span class="badge bg-<?= $candlestick['is_bullish'] ? 'success' : 'secondary' ?> badge-readable ms-1">
                                            <?= Html::encode($candlestick['pattern_type']) ?>
                                        </span>
                                    </div>
                                    <div class="app-micro-note mb-3">
                                        Konfirmasi Volume: <strong class="text-dark"><?= Html::encode($candlestick['volume_confirmation']) ?></strong>
                                    </div>
                                <?php else: ?>
                                    <p class="app-micro-note mb-3">Belum terbentuk pola pembalikan arah candlestick signifikan hari ini.</p>
                                <?php endif; ?>
                            </div>
                            <a href="<?= Url::to(['/candlestick/detail', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-warning btn-sm w-100 text-dark fw-semibold">
                                Buka Candlestick &raquo;
                            </a>
                        </div>
                    </div>
                </div>

                <!-- 2. Double & Triple Bottom Patterns -->
                <div class="col-md-6 col-lg-4">
                    <div class="card h-100 border-0 shadow-sm border-top border-primary border-4">
                        <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-primary badge-readable">Pola Reversal</span>
                                    <span class="app-micro-note">Formasi W</span>
                                </div>
                                <h6 class="fw-bold text-dark mb-2">📉 Double / Triple Bottom</h6>
                                <div class="mb-2" style="font-size: 0.875rem;">
                                    Double Bottom: 
                                    <?php if (!empty($bottomPatterns['has_double_bottom'])): ?>
                                        <span class="badge bg-success badge-readable">Terdeteksi (<?= Html::encode($bottomPatterns['double_bottom_status']) ?>)</span>
                                    <?php else: ?>
                                        <span class="app-micro-note">Tidak Aktif</span>
                                    <?php endif; ?>
                                </div>
                                <div class="mb-3" style="font-size: 0.875rem;">
                                    Triple Bottom: 
                                    <?php if (!empty($bottomPatterns['has_triple_bottom'])): ?>
                                        <span class="badge bg-success badge-readable">Terdeteksi</span>
                                    <?php else: ?>
                                        <span class="app-micro-note">Tidak Aktif</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <a href="<?= Url::to(['/double-bottom/detail', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-primary btn-sm w-100 fw-semibold">
                                Buka Double Bottom &raquo;
                            </a>
                        </div>
                    </div>
                </div>

                <!-- 3. RSI Momentum & Oversold -->
                <div class="col-md-6 col-lg-4">
                    <div class="card h-100 border-0 shadow-sm border-top border-info border-4">
                        <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-info text-dark badge-readable">Momentum</span>
                                    <span class="app-micro-note">RSI (14)</span>
                                </div>
                                <h6 class="fw-bold text-dark mb-2">📊 RSI Oversold &amp; Divergence</h6>
                                <?php if ($rsi !== null): ?>
                                    <div class="mb-2">
                                        Nilai RSI: <strong class="<?= $rsi['is_oversold'] ? 'text-success' : 'text-dark' ?> fs-6 app-num"><?= $rsi['rsi_current'] ?></strong>
                                        <span class="badge bg-<?= $rsi['is_oversold'] ? 'success' : 'light text-dark border' ?> badge-readable ms-1"><?= Html::encode($rsi['status']) ?></span>
                                    </div>
                                    <div class="app-micro-note mb-3">
                                        Divergensi: <?= !empty($rsi['divergence_type']) ? Html::encode($rsi['divergence_type']) : 'Tidak terdeteksi' ?>
                                    </div>
                                <?php else: ?>
                                    <p class="app-micro-note mb-3">Data RSI dalam zona konsolidasi normal.</p>
                                <?php endif; ?>
                            </div>
                            <a href="<?= Url::to(['/rsi-double-bottom/index', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-info btn-sm w-100 text-dark fw-semibold">
                                Buka RSI Scanner &raquo;
                            </a>
                        </div>
                    </div>
                </div>

                <!-- 4. Moving Average Dynamic Support -->
                <div class="col-md-6 col-lg-4">
                    <div class="card h-100 border-0 shadow-sm border-top border-success border-4">
                        <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-success badge-readable">Tren &amp; Support</span>
                                    <span class="app-micro-note">MA20 / MA50</span>
                                </div>
                                <h6 class="fw-bold text-dark mb-2">📈 Moving Average Support</h6>
                                <?php if ($ma !== null): ?>
                                    <div class="app-num mb-2" style="font-size: 0.875rem;">MA20: <strong><?= $fmt->asCurrency($ma['fast_ma']) ?></strong> &bull; MA50: <strong><?= $fmt->asCurrency($ma['slow_ma']) ?></strong></div>
                                    <div class="app-micro-note mb-3">Tren: <strong class="text-dark"><?= Html::encode($ma['trend_status']) ?></strong> (<?= Html::encode($ma['strategy_name']) ?>)</div>
                                <?php else: ?>
                                    <p class="app-micro-note mb-3">Data MA sedang dikalkulasi.</p>
                                <?php endif; ?>
                            </div>
                            <a href="<?= Url::to(['/moving-average/detail', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-success btn-sm w-100 fw-semibold">
                                Buka Moving Average &raquo;
                            </a>
                        </div>
                    </div>
                </div>

                <!-- 5. Fibonacci Retracement Levels -->
                <div class="col-md-6 col-lg-4">
                    <div class="card h-100 border-0 shadow-sm border-top border-danger border-4">
                        <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-danger badge-readable">Golden Pocket</span>
                                    <span class="app-micro-note">Fibonacci</span>
                                </div>
                                <h6 class="fw-bold text-dark mb-2">🌀 Fibonacci Retracement</h6>
                                <?php if ($fib !== null): ?>
                                    <div class="app-num mb-2" style="font-size: 0.875rem;">Golden Ratio (0.618): <strong class="text-danger"><?= $fmt->asCurrency($fib['fibo_618']) ?></strong></div>
                                    <div class="app-micro-note app-num mb-3">Support 0.50: <strong class="text-dark"><?= $fmt->asCurrency($fib['fibo_500']) ?></strong></div>
                                <?php else: ?>
                                    <p class="app-micro-note mb-3">Data Fibonacci level tidak tersedia.</p>
                                <?php endif; ?>
                            </div>
                            <a href="<?= Url::to(['/fibonacci/detail', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-danger btn-sm w-100 fw-semibold">
                                Buka Fibonacci &raquo;
                            </a>
                        </div>
                    </div>
                </div>

                <!-- 6. Confluence Strategy PRO -->
                <div class="col-md-6 col-lg-4">
                    <div class="card h-100 border-0 shadow-sm border-top border-dark border-4">
                        <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-dark badge-readable">Multi-Sinyal</span>
                                    <span class="app-micro-note">PRO</span>
                                </div>
                                <h6 class="fw-bold text-dark mb-2">🎯 Confluence Strategy</h6>
                                <p class="app-micro-note mb-3" style="line-height: 1.55;">
                                    Validasi sinyal gabungan untuk akurasi posisi averaging dan probabilitas pantulan harga tertinggi.
                                </p>
                            </div>
                            <a href="<?= Url::to(['/strategy-confluence/index', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-dark btn-sm w-100 fw-semibold">
                                Buka Confluence PRO &raquo;
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- TAB 4: RIWAYAT SKENARIO DITERAPKAN         -->
        <!-- ========================================== -->
        <div class="tab-pane fade" id="history-pane" role="tabpanel">
            <div class="table-card-unified mb-4">
                <div class="table-card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h5 class="mb-0 fw-bold text-dark">
                        <?= \app\helpers\SvgHelper::icon('clock-history', ['class' => 'text-primary me-2']) ?> Riwayat Eksekusi Averaging Down &amp; Perubahan Posisi
                    </h5>
                    <span class="badge bg-light text-dark border badge-readable app-num"><?= count($histories ?? []) ?> Catatan</span>
                </div>
                <?php if (empty($histories)): ?>
                    <div class="text-center py-5 px-3">
                        <div class="display-6 text-muted mb-2"><?= \app\helpers\SvgHelper::icon('journal-x') ?></div>
                        <h6 class="fw-bold text-dark">Belum ada riwayat skenario averaging down yang diterapkan</h6>
                        <p class="app-micro-note mb-0">
                            Saat Anda menekan tombol <strong>&ldquo;Terapkan&rdquo;</strong> pada salah satu skenario averaging down atau kalkulator kustom, rekam jejak eksekusi akan otomatis tersimpan di sini.
                        </p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-unified table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="min-width: 52px;">#</th>
                                    <th style="min-width: 145px;">Waktu Eksekusi</th>
                                    <th style="min-width: 175px;">Nama Skenario</th>
                                    <th class="text-end" style="min-width: 135px;">Harga Beli Lama</th>
                                    <th class="text-end text-primary" style="min-width: 165px;">Harga Rata-rata Baru</th>
                                    <th class="text-center" style="min-width: 135px;">Penurunan Avg</th>
                                    <th class="text-center" style="min-width: 150px;">Lembar Ditambah</th>
                                    <th class="text-end" style="min-width: 150px;">Harga Beli Tambahan</th>
                                    <th class="text-end" style="min-width: 145px;">Modal Ditambahkan</th>
                                    <th style="min-width: 220px;">Catatan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($histories as $hIdx => $h): ?>
                                    <?php
                                    $oldP = (float) $h->old_price;
                                    $newP = (float) $h->new_price;
                                    $dropAmount = $oldP - $newP;
                                    $dropPct = $oldP > 0 ? round(($dropAmount / $oldP) * 100, 2) : 0.0;
                                    ?>
                                    <tr>
                                        <td class="app-micro-note app-num"><?= $hIdx + 1 ?></td>
                                        <td class="app-num">
                                            <div class="fw-bold text-dark"><?= date('d M Y', (int) $h->created_at) ?></div>
                                            <div class="app-micro-note"><?= date('H:i:s', (int) $h->created_at) ?> WIB</div>
                                        </td>
                                        <td>
                                            <?php
                                            $actionType = $h->action_type ?? '';
                                            $badgeClass = match ($actionType) {
                                                \app\models\PortfolioHistory::ACTION_SELL => 'bg-success text-white',
                                                \app\models\PortfolioHistory::ACTION_CUT_LOSS => 'bg-danger text-white',
                                                default => 'bg-primary-subtle text-primary border border-primary border-opacity-25',
                                            };
                                            ?>
                                            <span class="badge <?= $badgeClass ?> badge-readable">
                                                <?= Html::encode($h->scenario_name ?? 'Averaging Down') ?>
                                            </span>
                                        </td>
                                        <td class="text-end app-micro-note fw-semibold app-num">
                                            $<?= number_format($oldP, 2) ?>
                                        </td>
                                        <td class="text-end fw-bold app-num <?= $actionType === \app\models\PortfolioHistory::ACTION_SELL ? 'text-success' : ($actionType === \app\models\PortfolioHistory::ACTION_CUT_LOSS ? 'text-danger' : 'text-primary') ?> fs-6">
                                            $<?= number_format($newP, 2) ?>
                                        </td>
                                        <td class="text-center text-success fw-bold app-num">
                                            <?php if ($dropPct > 0): ?>
                                                -<?= $dropPct ?>%
                                                <div class="app-micro-note">(-$<?= number_format($dropAmount, 2) ?>)</div>
                                            <?php else: ?>
                                                —
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center fw-semibold app-num">
                                            +<?= \app\models\PortfolioPosition::formatShares((float) $h->added_shares) ?> lbr
                                            <div class="app-micro-note">(Total: <?= \app\models\PortfolioPosition::formatShares((float) $h->new_shares) ?>)</div>
                                        </td>
                                        <td class="text-end fw-semibold app-num">
                                            <?= $h->added_price ? '$' . number_format((float) $h->added_price, 2) : '—' ?>
                                        </td>
                                        <td class="text-end app-micro-note fw-semibold app-num">
                                            <?= $h->added_cost ? '$' . number_format((float) $h->added_cost, 2) : '—' ?>
                                        </td>
                                        <td class="app-micro-note" style="max-width: 240px; white-space: normal;">
                                            <?= Html::encode($h->notes ?? '—') ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal Edit Posisi Saham -->
<div class="modal fade" id="modalEditPosition" tabindex="-1" aria-labelledby="modalEditPositionLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <?php $formEdit = ActiveForm::begin(['action' => ['/portfolio/update', 'id' => $position->id], 'method' => 'post']); ?>
            <div class="modal-header bg-dark text-white py-3">
                <h5 class="modal-title fw-bold" id="modalEditPositionLabel">
                    <?= \app\helpers\SvgHelper::icon('pencil-square', ['class' => 'me-2']) ?> Edit Posisi <?= Html::encode($stock->symbol) ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row app-grid-wide mb-3">
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-bold text-dark">Harga Beli Awal ($)</label>
                        <input type="number" step="0.0001" name="PortfolioPosition[buy_price]" class="form-control app-num" value="<?= $position->buy_price ?>" required>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-bold text-dark">Jumlah Lembar (Shares)</label>
                        <input type="number" step="any" min="0.0001" name="PortfolioPosition[shares]" class="form-control app-num" value="<?= $position->shares ?>" required>
                        <div class="form-text app-micro-note">Bisa bilangan bulat atau pecahan/desimal.</div>
                    </div>
                </div>

                <div class="row app-grid-wide mb-3">
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-bold text-dark">Target Untung (%)</label>
                        <div class="input-group">
                            <input type="number" step="0.1" name="PortfolioPosition[target_profit_pct]" class="form-control app-num" value="<?= $position->target_profit_pct ?>" required>
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-bold text-dark">Tanggal Pembelian</label>
                        <input type="date" name="PortfolioPosition[buy_date]" class="form-control app-num" value="<?= $position->buy_date ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold text-dark">Catatan / Alasan Entry</label>
                    <textarea name="PortfolioPosition[notes]" class="form-control" rows="3"><?= Html::encode($position->notes) ?></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light py-3">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm px-4 fw-bold">Simpan Perubahan</button>
            </div>
            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>

<!-- Modal Jual Untung (Detail Page) -->
<div class="modal fade" id="modalDetailSell" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <?php $sellForm = ActiveForm::begin([
                'action' => ['/portfolio/sell', 'id' => $position->id],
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
                            <strong class="text-dark app-num"><?= $fmt->asCurrency($buyPrice) ?></strong>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="app-stat-tile text-center">
                            <span class="app-label d-block mb-1">Harga Pasar</span>
                            <strong class="text-success app-num"><?= $fmt->asCurrency($currentPrice) ?></strong>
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
                            <input type="number" step="0.01" name="sell_price" class="form-control fw-bold text-success app-num" value="<?= $currentPrice ?>" required>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-bold text-dark">Jumlah Lembar Jual</label>
                        <div class="input-group">
                            <input type="number" step="any" name="sell_shares" class="form-control fw-bold app-num" value="<?= $shares ?>" max="<?= $shares ?>" min="0.0001" required>
                            <span class="input-group-text">lbr</span>
                        </div>
                        <div class="form-text app-micro-note app-num">Maksimal <?= $position->getFormattedShares() ?> lbr.</div>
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

<!-- Modal Cut Loss (Detail Page) -->
<div class="modal fade" id="modalDetailCutLoss" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <?php $cutForm = ActiveForm::begin([
                'action' => ['/portfolio/cut-loss', 'id' => $position->id],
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
                            <strong class="text-dark app-num"><?= $fmt->asCurrency($buyPrice) ?></strong>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="app-stat-tile text-center">
                            <span class="app-label d-block mb-1">Harga Pasar</span>
                            <strong class="text-danger app-num"><?= $fmt->asCurrency($currentPrice) ?></strong>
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
                            <input type="number" step="0.01" name="exit_price" class="form-control fw-bold text-danger app-num" value="<?= $currentPrice ?>" required>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-bold text-dark">Jumlah Lembar Dipotong</label>
                        <div class="input-group">
                            <input type="number" step="any" name="cut_shares" class="form-control fw-bold app-num" value="<?= $shares ?>" max="<?= $shares ?>" min="0.0001" required>
                            <span class="input-group-text">lbr</span>
                        </div>
                        <div class="form-text app-micro-note app-num">Maksimal <?= $position->getFormattedShares() ?> lbr.</div>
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

<!-- Script Live Multi-Mode Calculator untuk Averaging Down -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const oldPrice = <?= json_encode($buyPrice) ?>;
    const oldShares = <?= json_encode($shares) ?>;
    const currentPriceVal = <?= json_encode($currentPrice) ?>;

    const elAddPrice = document.getElementById('custom-add-price');
    const elAddShares = document.getElementById('custom-add-shares');
    const elBudget = document.getElementById('custom-budget');
    const elReboundTarget = document.getElementById('custom-rebound-target');
    const elTargetPct = document.getElementById('custom-target-pct');

    const containerShares = document.getElementById('input-shares-container');
    const containerBudget = document.getElementById('input-budget-container');
    const containerRebound = document.getElementById('input-rebound-container');

    const formNewAvg = document.getElementById('custom-form-new-avg');
    const formNewShares = document.getElementById('custom-form-new-shares');
    const formNotes = document.getElementById('custom-form-notes');
    const btnApply = document.getElementById('btn-apply-custom');

    function getActiveMode() {
        const checked = document.querySelector('input[name="calc_mode"]:checked');
        return checked ? checked.value : 'shares';
    }

    function switchMode(mode) {
        containerShares.classList.toggle('d-none', mode !== 'shares');
        containerBudget.classList.toggle('d-none', mode !== 'budget');
        containerRebound.classList.toggle('d-none', mode !== 'rebound');
        calculateLive();
    }

    document.querySelectorAll('input[name="calc_mode"]').forEach(radio => {
        radio.addEventListener('change', function () {
            switchMode(this.value);
        });
    });

    const btnUseCurrent = document.getElementById('btn-use-current-price');
    if (btnUseCurrent) {
        btnUseCurrent.addEventListener('click', function () {
            elAddPrice.value = currentPriceVal;
            calculateLive();
        });
    }

    const btnUseSupport = document.getElementById('btn-use-support-price');
    if (btnUseSupport) {
        btnUseSupport.addEventListener('click', function () {
            const supp = <?= json_encode($multiAnalysis['best_support_price'] ?? null) ?>;
            if (supp) {
                elAddPrice.value = parseFloat(supp);
                calculateLive();
            }
        });
    }

    function fmtUSD(val) {
        return '$' + Number(val).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function fmtShares(val) {
        const n = Number(val);
        if (Number.isInteger(n)) return n.toString();
        return parseFloat(n.toFixed(4)).toString();
    }

    function calculateLive() {
        const mode = getActiveMode();
        const addPrice = parseFloat(elAddPrice.value) || 0;
        const targetPct = parseFloat(elTargetPct.value) || 3.0;

        document.getElementById('lbl-target-pct').innerText = targetPct;

        if (addPrice <= 0) {
            btnApply.disabled = true;
            return;
        }

        let addShares = 0;
        let addCost = 0;

        if (mode === 'shares') {
            addShares = parseFloat(elAddShares.value) || 0;
            addCost = addPrice * addShares;
        } else if (mode === 'budget') {
            const budget = parseFloat(elBudget.value) || 0;
            addCost = budget;
            addShares = budget / addPrice;
        } else if (mode === 'rebound') {
            const desiredRebound = parseFloat(elReboundTarget.value) || 0;
            if (desiredRebound <= 0) return;
            const targetNewAvg = addPrice * (1 + (desiredRebound / 100));

            if (targetNewAvg >= oldPrice) {
                // Posisi sudah di atas harga beli lama, tidak butuh avg down
                addShares = 0;
                addCost = 0;
            } else if (targetNewAvg <= addPrice) {
                addShares = 0;
                addCost = 0;
            } else {
                addShares = (oldShares * (oldPrice - targetNewAvg)) / (targetNewAvg - addPrice);
                addCost = addShares * addPrice;
            }
        }

        if (addShares <= 0 || addCost <= 0) {
            document.getElementById('res-add-info').innerText = '—';
            document.getElementById('res-total-shares-info').innerText = 'Masukkan angka yang valid';
            document.getElementById('res-new-avg').innerText = '—';
            document.getElementById('res-reduction-info').innerText = '';
            document.getElementById('res-bep-rebound').innerText = '—';
            document.getElementById('res-difficulty-badge').innerText = '';
            document.getElementById('res-new-target').innerText = '—';
            document.getElementById('res-profit-info').innerText = '';
            btnApply.disabled = true;
            return;
        }

        const oldCost = oldPrice * oldShares;
        const newTotalShares = oldShares + addShares;
        const newTotalCost = oldCost + addCost;
        const newAvgPrice = newTotalCost / newTotalShares;

        const reductionAmount = oldPrice - newAvgPrice;
        const reductionPct = (reductionAmount / oldPrice) * 100;

        const bepReboundPct = ((newAvgPrice - addPrice) / addPrice) * 100;
        const newTargetPrice = newAvgPrice * (1 + (targetPct / 100));
        const targetReboundPct = ((newTargetPrice - addPrice) / addPrice) * 100;
        const netProfit = (newTargetPrice - newAvgPrice) * newTotalShares;

        // Render hasil ke UI
        document.getElementById('res-add-info').innerHTML = fmtUSD(addCost) + ' <span class="badge bg-light text-dark border badge-readable">+' + fmtShares(addShares) + ' lbr</span>';
        document.getElementById('res-total-shares-info').innerText = 'Total lembar baru: ' + fmtShares(newTotalShares) + ' lbr';

        document.getElementById('res-new-avg').innerText = fmtUSD(newAvgPrice);
        document.getElementById('res-reduction-info').innerText = 'Turun -$' + reductionAmount.toFixed(2) + ' (-' + reductionPct.toFixed(2) + '%)';

        document.getElementById('res-bep-rebound').innerText = '+' + bepReboundPct.toFixed(2) + '%';
        
        let diffBadge = '';
        if (targetReboundPct <= 5.0) {
            diffBadge = '<span class="badge bg-success badge-readable">Pantulan Sangat Ringan (Mudah)</span>';
        } else if (targetReboundPct <= 15.0) {
            diffBadge = '<span class="badge bg-info text-dark badge-readable">Pantulan Wajar (Normal)</span>';
        } else if (targetReboundPct <= 30.0) {
            diffBadge = '<span class="badge bg-warning text-dark badge-readable">Pantulan Menengah</span>';
        } else {
            diffBadge = '<span class="badge bg-secondary badge-readable">Butuh Reli Kuat</span>';
        }
        document.getElementById('res-difficulty-badge').innerHTML = diffBadge;

        document.getElementById('res-new-target').innerText = fmtUSD(newTargetPrice);
        document.getElementById('res-profit-info').innerHTML = 'Cuan: <strong class="text-success">+' + fmtUSD(netProfit) + '</strong> (naik +' + targetReboundPct.toFixed(2) + '%)';

        // Set nilai ke form apply
        formNewAvg.value = newAvgPrice.toFixed(2);
        formNewShares.value = newTotalShares.toFixed(4);
        if (document.getElementById('custom-form-add-price')) {
            document.getElementById('custom-form-add-price').value = addPrice.toFixed(2);
        }
        if (document.getElementById('custom-form-add-shares')) {
            document.getElementById('custom-form-add-shares').value = addShares.toFixed(4);
        }
        if (document.getElementById('custom-form-add-cost')) {
            document.getElementById('custom-form-add-cost').value = addCost.toFixed(2);
        }
        formNotes.value = 'Kalkulasi Kustom: Beli di $' + addPrice.toFixed(2) + ' sebanyak +' + fmtShares(addShares) + ' lbr (' + fmtUSD(addCost) + ')';
        btnApply.disabled = false;
    }

    // Event listeners
    [elAddPrice, elAddShares, elBudget, elReboundTarget, elTargetPct].forEach(input => {
        if (input) {
            input.addEventListener('input', calculateLive);
            input.addEventListener('change', calculateLive);
        }
    });

    const btnCalc = document.getElementById('btn-calc-custom');
    if (btnCalc) {
        btnCalc.addEventListener('click', calculateLive);
    }

    // Inisialisasi awal
    calculateLive();
});
</script>
