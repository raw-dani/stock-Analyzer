<?php

/** @var yii\web\View $this */
/** @var array $results */
/** @var int $timeframe */
/** @var int $lookback */
/** @var string $patternType */
/** @var string $statusFilter */
/** @var float $minRr */
/** @var bool $breakoutOnly */
/** @var bool $volOnly */
/** @var string $falseBreakoutFilter */
/** @var int $minConfidence */
/** @var string $sort */
/** @var array $timeframes */
/** @var array $patternTypes */
/** @var array $statusOptions */
/** @var array $falseBreakoutFilters */
/** @var array $filterParams */
/** @var array $stats */
/** @var bool $fromCache */
/** @var int $lookbackDays */
/** @var int $cupCount */
/** @var int $rectCount */
/** @var int $pennantCount */
/** @var int $flagCount */
/** @var int $triangleCount */
/** @var int $breakoutCount */
/** @var int $buyZoneCount */
/** @var int $bullTrapCount */
/** @var int $highRrCount */
/** @var bool|null $useLearned */
/** @var array $learnedMap */

use yii\bootstrap5\Html;
use app\services\BullishPatternService;

$this->title = 'Bullish Continuation & Breakout Patterns';
$this->params['breadcrumbs'][] = $this->title;
$lookbackDays = $lookbackDays ?? $lookback;
$stockCount = (int) ($stats['stockCount'] ?? 0);
$useLearned = !empty($useLearned);
$learnedMap = $learnedMap ?? [];

$sortLink = fn(string $key, string $label) => Html::a(
    $label . ($sort === $key ? ' ▼' : ''),
    array_merge(['/bullish-pattern/index'], $filterParams, ['sort' => $key]),
    ['class' => 'text-decoration-none text-dark fw-bold']
);
$filterWith = fn(array $overrides) => \yii\helpers\Url::to(array_merge(['/bullish-pattern/index'], $filterParams, $overrides));
?>

<!-- 1. Unified App Hero Header -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
            <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 780px;">
                <div class="app-hero-icon text-primary bg-primary bg-opacity-10 flex-shrink-0">
                    <?= \app\helpers\SvgHelper::icon('rocket-takeoff') ?>
                </div>
                <div>
                    <h1 class="app-hero-title mb-2">
                        <?= Html::encode($this->title) ?>
                    </h1>
                    <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                        Deteksi posisi Beli &amp; Jual ideal dengan <strong>Cup &amp; Handle, Bullish Rectangle, Bullish Pennant, Bullish Flag, dan Ascending Triangle</strong> lengkap dengan proteksi False Breakout dan target TP1/TP2/TP3.
                    </p>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                <!-- Timeframe Group -->
                <div class="btn-group-tf btn-group btn-group-sm p-1 bg-light rounded-pill border shadow-sm flex-wrap" role="group" aria-label="Timeframe Selector">
                    <?php foreach ($timeframes as $tfKey => $tfLabel): ?>
                        <?= Html::a(
                            Html::encode($tfLabel),
                            $filterWith(['timeframe' => $tfKey]),
                            ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ((int) $timeframe === (int) $tfKey ? 'active' : '')]
                        ) ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?= $this->render('//layouts/_sync_status_badge', [
    'fromCache' => $fromCache ?? false,
    'timeframe' => ((int) ($timeframe ?? 0) === BullishPatternService::TIMEFRAME_1D) ? 24 : (int) $timeframe,
]) ?>

<!-- 2. Unified KPI Metric Cards -->
<div class="row app-grid-wide mb-4">
    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['patternType' => 'ALL', 'statusFilter' => 'all']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= ($statusFilter === 'all' && ($patternType === 'ALL' || empty($patternType))) ? 'kpi-selected' : '' ?>">
            <div class="card-body p-2 p-md-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label">Pola Ditemukan</span>
                        <?= \app\helpers\SvgHelper::icon('grid', ['class' => 'text-primary']) ?>
                    </div>
                    <div class="kpi-value app-num text-dark"><?= count($results) ?></div>
                </div>
                <div class="app-micro-note fw-semibold app-num">
                    Cup: <?= $cupCount ?> &bull; Flag: <?= $flagCount ?> &bull; Tri: <?= $triangleCount ?>
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['statusFilter' => 'buy_zone']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-emerald <?= $statusFilter === 'buy_zone' ? 'kpi-selected' : '' ?>">
            <div class="card-body p-2 p-md-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-success">Zona Beli (Buy Zones)</span>
                        <?= \app\helpers\SvgHelper::icon('check-circle', ['class' => 'text-success']) ?>
                    </div>
                    <div class="kpi-value app-num text-success"><?= $buyZoneCount ?></div>
                </div>
                <div class="app-micro-note text-success fw-semibold">
                    Optimal Entry &bull; <?= ($shakeoutCount ?? 0) > 0 ? '⚡ ' . $shakeoutCount . ' Shakeout' : 'Siap Beli' ?>
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['statusFilter' => 'breakout']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-cyan <?= $statusFilter === 'breakout' ? 'kpi-selected' : '' ?>">
            <div class="card-body p-2 p-md-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-cyan">Breakout Tembus</span>
                        <?= \app\helpers\SvgHelper::icon('rocket-takeoff', ['class' => 'text-info']) ?>
                    </div>
                    <div class="kpi-value app-num text-info"><?= $breakoutCount ?></div>
                </div>
                <div class="app-micro-note fw-semibold">
                    <?php if ($bullTrapCount > 0): ?>
                        <span class="badge bg-danger-subtle text-danger border border-danger badge-readable">⚠️ <?= $bullTrapCount ?> Bull Trap</span>
                    <?php else: ?>
                        <span class="text-success">✓ Bebas Bull Trap</span>
                    <?php endif; ?>
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['minRr' => '2.0']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-amber <?= (float)$minRr >= 2.0 ? 'kpi-selected' : '' ?>">
            <div class="card-body p-2 p-md-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-warning-emphasis">Risk/Reward Ideal (&ge; 2.0)</span>
                        <?= \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'text-warning']) ?>
                    </div>
                    <div class="kpi-value app-num text-dark"><?= $highRrCount ?></div>
                </div>
                <div class="app-micro-note fw-semibold">
                    Potensi Profit &ge; 2x Risiko
                </div>
            </div>
        </a>
    </div>
</div>

<!-- 3. Unified Filter Card & Presets -->
<div class="card border-0 shadow-sm mb-4 filter-card-unified">
    <div class="card-header app-card-header filter-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="fw-bold text-dark" style="font-size: 0.95rem;">
            <?= \app\helpers\SvgHelper::icon('funnel', ['class' => 'text-primary me-1']) ?> Filter Pola Bullish &amp; Risiko Breakout
        </div>
        <div class="app-micro-note">
            TF: <strong class="text-dark"><?= BullishPatternService::getTimeframeLabel($timeframe) ?></strong>
        </div>
    </div>

    <!-- Preset Pills Bar -->
    <div class="bg-light border-bottom d-flex flex-wrap align-items-center preset-pills-bar app-preset-bar">
        <span class="preset-pills-title me-1">
            <?= \app\helpers\SvgHelper::icon('sliders2', ['class' => 'text-primary me-1']) ?> Preset Cepat:
        </span>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('grid-fill') . ' Semua Pola',
            $filterWith(['patternType' => 'ALL', 'statusFilter' => 'all']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . (($patternType === 'ALL' || empty($patternType)) && $statusFilter === 'all' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('check-circle-fill') . ' In Buy Zone',
            $filterWith(['statusFilter' => 'buy_zone']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($statusFilter === 'buy_zone' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('rocket-takeoff') . ' Terkonfirmasi Breakout',
            $filterWith(['statusFilter' => 'breakout']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($statusFilter === 'breakout' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('cup-hot-fill') . ' Cup & Handle (' . $cupCount . ')',
            $filterWith(['patternType' => 'CUP_AND_HANDLE']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($patternType === 'CUP_AND_HANDLE' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('flag-fill') . ' Bullish Flag (' . $flagCount . ')',
            $filterWith(['patternType' => 'BULLISH_FLAG']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($patternType === 'BULLISH_FLAG' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('triangle-fill') . ' Ascending Triangle (' . $triangleCount . ')',
            $filterWith(['patternType' => 'ASCENDING_TRIANGLE']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($patternType === 'ASCENDING_TRIANGLE' ? 'active' : '')]
        ) ?>
    </div>

    <!-- Filter Form Body -->
    <div class="card-body p-3 p-md-4 filter-card-body">
        <?= Html::beginForm(['/bullish-pattern/index'], 'get', ['class' => 'row app-grid-wide align-items-end']) ?>
            <input type="hidden" name="timeframe" value="<?= Html::encode($timeframe) ?>">

            <div class="col-xl-3 col-md-4 col-12">
                <label class="form-label mb-2">Jenis Pola Bullish</label>
                <?= Html::dropDownList('patternType', $patternType, $patternTypes, ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-xl-3 col-md-4 col-12">
                <label class="form-label mb-2">Status Eksekusi (Timing)</label>
                <?= Html::dropDownList('statusFilter', $statusFilter, $statusOptions, ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Risiko False Breakout</label>
                <?= Html::dropDownList('falseBreakoutFilter', $falseBreakoutFilter, $falseBreakoutFilters, ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Min. R:R</label>
                <?= Html::dropDownList('minRr', $minRr, [
                    '0' => 'Semua R:R',
                    '1.5' => '≥ 1.5 : 1',
                    '2.0' => '≥ 2.0 : 1 (Ideal)',
                    '3.0' => '≥ 3.0 : 1 (Super)',
                ], ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-xl-2 col-md-4 col-12">
                <label class="form-label mb-2">Urutan (Sort)</label>
                <?= Html::dropDownList('sort', $sort, [
                    'confidence' => 'Score Confidence',
                    'rr' => 'Risk/Reward Tertinggi',
                    'distance' => 'Terdekat ke Breakout',
                    'rvol' => 'Lonjakan Volume (RVOL)',
                    'target' => 'Potensi Profit Terbesar',
                    'symbol' => 'Simbol (A-Z)',
                ], ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Lookback (Bars)</label>
                <?= Html::input('number', 'lookback', $lookbackDays, ['class' => 'form-control form-control-sm', 'min' => 15, 'max' => 500]) ?>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Min. Confidence (%)</label>
                <?= Html::input('number', 'minConfidence', $minConfidence, ['class' => 'form-control form-control-sm', 'min' => 0, 'max' => 100, 'step' => 5]) ?>
            </div>

            <div class="col-xl-5 col-md-8 col-12">
                <div class="d-flex flex-wrap align-items-center gap-3 gap-md-4 py-1">
                    <div class="form-check mb-0">
                        <?= Html::checkbox('breakoutOnly', $breakoutOnly, ['class' => 'form-check-input', 'id' => 'bp-cb-bo']) ?>
                        <label class="form-check-label" for="bp-cb-bo">Hanya Breakout</label>
                    </div>
                    <div class="form-check mb-0">
                        <?= Html::checkbox('volOnly', $volOnly, ['class' => 'form-check-input', 'id' => 'bp-cb-vol']) ?>
                        <label class="form-check-label" for="bp-cb-vol">Volume</label>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <?= Html::checkbox('useLearned', $useLearned, [
                            'class' => 'form-check-input', 'id' => 'bpUseLearnedCheck', 'value' => '1', 'uncheck' => '0',
                            'onchange' => 'this.form.submit()',
                        ]) ?>
                        <label class="form-check-label text-primary" for="bpUseLearnedCheck" title="Gunakan Fokus Pola &amp; Learning TP terbaik per saham">
                            ✨ Setup Terpelajari
                        </label>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-12 col-12 d-flex flex-wrap justify-content-xl-end gap-2">
                <?= Html::submitButton(\app\helpers\SvgHelper::icon('search') . ' Pindai', ['class' => 'btn btn-primary btn-sm flex-grow-1 flex-xl-grow-0 px-4 shadow-sm']) ?>
                <?= Html::a(\app\helpers\SvgHelper::icon('arrow-counterclockwise') . ' Reset', ['/bullish-pattern/index'], ['class' => 'btn btn-outline-secondary btn-sm px-3', 'title' => 'Reset Filter']) ?>
            </div>
        <?= Html::endForm() ?>
    </div>
</div>

<!-- 4. Tabel Hasil Scanner Unified -->
<div class="table-card-unified">
    <div class="table-card-header px-3 px-md-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2 flex-wrap">
            <span><?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-1']) ?> Daftar Saham Pola Bullish Reversal &amp; Continuation</span>
            <span class="badge bg-secondary badge-readable"><?= count($results) ?> Saham</span>
        </h5>
        <div class="app-micro-note">
            TF: <strong class="text-dark"><?= BullishPatternService::getTimeframeLabel($timeframe) ?></strong>
            <span class="mx-2">&bull;</span>
            Mode: <strong class="text-dark"><?= $useLearned ? '✨ Setup Adaptif Terpelajari' : 'Standar Global' ?></strong>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if (empty($results)): ?>
            <div class="p-5 text-center">
                <?= \app\helpers\SvgHelper::icon('inbox', ['class' => 'display-6 text-secondary d-block mb-3 mx-auto']) ?>
                <strong class="d-block fs-6 text-dark mb-1">Tidak ada saham yang memenuhi kriteria pola saat ini.</strong>
                <p class="app-micro-note mb-0">Coba pilih filter "Semua 5 Pola Bullish", perkecil Min R:R, atau ubah timeframe.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-unified table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="min-width: 190px;"><?= $sortLink('symbol', 'Saham &amp; Pola') ?></th>
                            <th class="text-end" style="min-width: 140px;">Harga Saat Ini</th>
                            <th style="min-width: 245px;">Struktur Anatomi Pola</th>
                            <th class="text-end" style="min-width: 155px;">Resistance Breakout</th>
                            <th style="min-width: 195px;">Status Eksekusi (Timing)</th>
                            <th style="min-width: 185px;">Risiko False Breakout</th>
                            <th class="text-end" style="min-width: 205px;">Target Jual (TP1 / TP2 / TP3)</th>
                            <th class="text-end" style="min-width: 145px;">Cut Loss (SL)</th>
                            <th class="text-end" style="min-width: 95px;"><?= $sortLink('rr', 'R:R') ?></th>
                            <th class="text-end" style="min-width: 100px;"><?= $sortLink('rvol', 'RVOL') ?></th>
                            <th style="min-width: 120px;"><?= $sortLink('confidence', 'Skor') ?></th>
                            <th class="text-center" style="min-width: 145px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($results as $p): ?>
                            <?php
                            $badge = BullishPatternService::getPatternBadge($p['pattern_type'] ?? '');
                            $status = $p['trade_status'] ?? '';
                            $badgeClass = 'bg-secondary';
                            if ($status === BullishPatternService::STATUS_BUY_ZONE) $badgeClass = 'bg-success';
                            elseif ($status === BullishPatternService::STATUS_SHAKEOUT_LOW) $badgeClass = 'bg-warning text-dark border border-warning';
                            elseif ($status === BullishPatternService::STATUS_RETEST) $badgeClass = 'bg-info text-dark';
                            elseif ($status === BullishPatternService::STATUS_CONSOLIDATION_BOUNCE) $badgeClass = 'bg-primary';
                            elseif ($status === BullishPatternService::STATUS_EXTENDED) $badgeClass = 'bg-warning text-dark';
                            elseif ($status === BullishPatternService::STATUS_OVEREXTENDED) $badgeClass = 'bg-danger';
                            elseif ($status === BullishPatternService::STATUS_APPROACHING) $badgeClass = 'bg-info text-white';

                            $profitTp1 = $p['current_price'] > 0 ? round((($p['tp1_price'] - $p['current_price']) / $p['current_price']) * 100, 1) : 0;
                            $profitTp2 = $p['current_price'] > 0 ? round((($p['tp2_price'] - $p['current_price']) / $p['current_price']) * 100, 1) : 0;
                            $risk = $p['false_breakout_risk'] ?? 'LOW';
                            $isBullTrap = !empty($p['bull_trap_detected']);
                            ?>
                            <tr>
                                <td>
                                    <div class="d-flex flex-column align-items-start gap-1">
                                        <strong class="fs-6 text-primary"><?= Html::encode($p['symbol']) ?></strong>
                                        <div class="app-micro-note"><?= Html::encode($p['sector'] ?? '-') ?></div>
                                        <span class="badge text-white badge-readable" style="background-color: <?= $badge['color'] ?>;">
                                            <?= \app\helpers\SvgHelper::icon(str_replace('bi-', '', $badge['icon'])) ?> <?= Html::encode($badge['label']) ?>
                                        </span>
                                        <?php $learnedRow = $learnedMap[(int) ($p['stock_id'] ?? 0)] ?? null; ?>
                                        <?php if (!empty($p['used_learned_config'])): ?>
                                            <span class="badge bg-warning text-dark badge-readable" title="Memakai Fokus Pola &amp; Target TP optimal hasil learning">
                                                ✨ <?= Html::encode(($p['pattern_type'] ?? 'ALL')) ?> &bull; <?= Html::encode(ucfirst((string)($p['tp_model'] ?? 'measured'))) ?>
                                            </span>
                                        <?php elseif ($learnedRow !== null): ?>
                                            <span class="badge bg-light text-primary border badge-readable" title="Setup terbaik hasil learning: <?= Html::encode((string)$learnedRow['pattern_type']) ?>, TP <?= Html::encode((string)$learnedRow['tp_model']) ?>, Net <?= ($learnedRow['combined_net_return'] >= 0 ? '+' : '') . number_format((float)$learnedRow['combined_net_return'], 1) ?>%">
                                                Best: <?= Html::encode(ucfirst((string)$learnedRow['tp_model'])) ?> (<?= ($learnedRow['combined_net_return'] >= 0 ? '+' : '') . number_format((float)$learnedRow['combined_net_return'], 1) ?>%)
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-end app-num">
                                    <div class="fw-bold text-dark" style="font-size: 0.96rem;">$<?= number_format($p['current_price'], 2) ?></div>
                                    <div class="app-micro-note fw-semibold <?= $p['distance_resistance_pct'] >= 0 ? 'text-success' : '' ?>">
                                        <?= ($p['distance_resistance_pct'] >= 0 ? '+' : '') . number_format($p['distance_resistance_pct'], 1) ?>% vs Breakout
                                    </div>
                                </td>
                                <td>
                                    <div class="app-micro-note mb-1" style="white-space: normal; max-width: 260px;">
                                        <?= Html::encode($p['structure_desc'] ?? '-') ?>
                                    </div>
                                    <div class="app-num" style="font-size: 0.85rem;">
                                        Lantai Support: <strong class="text-dark">$<?= number_format($p['support_base'], 2) ?></strong>
                                    </div>
                                </td>
                                <td class="text-end app-num">
                                    <strong class="text-primary" style="font-size: 0.95rem;">$<?= number_format($p['resistance_line'], 2) ?></strong>
                                    <div class="app-micro-note">Tinggi: $<?= number_format($p['pattern_height'], 2) ?></div>
                                </td>
                                <td>
                                    <span class="badge <?= $badgeClass ?> badge-readable"><?= Html::encode($p['trade_action']) ?></span>
                                </td>
                                <td>
                                    <div class="d-flex flex-column align-items-start gap-1">
                                        <?php if ($isBullTrap): ?>
                                            <span class="badge bg-danger text-white badge-readable"><?= \app\helpers\SvgHelper::icon('exclamation-octagon-fill') ?> Bull Trap</span>
                                            <span class="app-micro-note text-danger fw-semibold">Anjlok di bawah resist</span>
                                        <?php elseif ($risk === 'HIGH'): ?>
                                            <span class="badge bg-danger badge-readable">🔴 Risiko Tinggi</span>
                                            <span class="app-micro-note app-num">Skor <?= $p['false_breakout_score'] ?? 0 ?>/100</span>
                                        <?php elseif ($risk === 'MEDIUM'): ?>
                                            <span class="badge bg-warning text-dark badge-readable">🟡 Sedang</span>
                                            <span class="app-micro-note app-num">
                                                <?= !empty($p['rejection_wick']) ? 'Upper Wick ' . ($p['upper_wick_pct'] ?? 0) . '%' : (!empty($p['low_volume_breakout']) ? 'RVOL ' . ($p['rvol'] ?? 1) . 'x' : 'Konsolidasi') ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-success badge-readable">🟢 Rendah (Aman)</span>
                                            <span class="app-micro-note text-success fw-semibold">Breakout Solid</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-end app-num">
                                    <div class="d-flex flex-column gap-1 align-items-end">
                                        <div class="text-success fw-bold" style="font-size: 0.88rem;">
                                            <span class="badge bg-success text-white me-1 badge-readable" style="padding: 0.2rem 0.45rem !important;">TP1</span>
                                            $<?= number_format($p['tp1_price'], 2) ?>
                                            <span class="fw-semibold">(+<?= number_format($profitTp1, 1) ?>%)</span>
                                            <?php if (!empty($p['tp_calibrated'])): ?>
                                                <span class="badge bg-success-subtle text-success border badge-readable ms-1" style="padding: 0.16rem 0.4rem !important;">MFE</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-primary fw-semibold" style="font-size: 0.83rem;">
                                            <span class="badge bg-primary-subtle text-primary border me-1 badge-readable" style="padding: 0.18rem 0.45rem !important;">TP2</span>
                                            $<?= number_format($p['tp2_price'], 2) ?>
                                            <span>(+<?= number_format($profitTp2, 1) ?>%)</span>
                                        </div>
                                        <?php if (isset($p['tp3_price'])): ?>
                                            <div style="font-size: 0.8rem; color: #334155;">
                                                <span class="badge bg-warning-subtle text-dark border me-1 badge-readable" style="padding: 0.18rem 0.45rem !important;">TP3</span>
                                                $<?= number_format($p['tp3_price'], 2) ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-end app-num">
                                    <div class="text-danger fw-bold" style="font-size: 0.9rem;">$<?= number_format($p['stop_loss_tight'], 2) ?></div>
                                    <div class="app-micro-note fw-semibold">Swing: $<?= number_format($p['stop_loss_swing'], 2) ?></div>
                                </td>
                                <td class="text-end fw-bold app-num" style="font-size: 0.92rem;">
                                    <span class="<?= ((float)($p['best_rr'] ?? 0)) >= 2.0 ? 'text-success' : 'text-dark' ?>">
                                        <?= number_format((float)($p['best_rr'] ?? 0), 1) ?> : 1
                                    </span>
                                </td>
                                <td class="text-end app-num" style="font-size: 0.9rem;">
                                    <span class="<?= ((float)($p['rvol'] ?? 1.0)) >= 1.3 ? 'text-success fw-bold' : 'app-micro-note fw-semibold' ?>">
                                        <?= number_format((float)($p['rvol'] ?? 1.0), 1) ?>x
                                    </span>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="progress flex-grow-1" style="height: 8px; min-width: 55px;">
                                            <div class="progress-bar <?= $p['confidence'] >= 75 ? 'bg-success' : ($p['confidence'] >= 60 ? 'bg-primary' : 'bg-warning') ?>" role="progressbar" style="width: <?= $p['confidence'] ?>%;"></div>
                                        </div>
                                        <span class="fw-bold text-dark app-num" style="font-size: 0.84rem;"><?= $p['confidence'] ?>%</span>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <?= Html::a(\app\helpers\SvgHelper::icon('graph-up') . ' Detail &amp; Chart', array_merge(['/bullish-pattern/detail', 'symbol' => $p['symbol']], $filterParams), ['class' => 'btn btn-sm btn-primary px-3 py-1 text-nowrap shadow-sm']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
