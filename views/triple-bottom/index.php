<?php

/** @var yii\web\View $this */
/** @var array $results */
/** @var int $timeframe */
/** @var int $lookback */
/** @var float $tolerance */
/** @var float $tolerancePercent */
/** @var int $minSeparation */
/** @var int $maxSeparation */
/** @var float $necklineMinDepth */
/** @var bool $breakoutOnly */
/** @var int $minConfidence */
/** @var string $statusFilter */
/** @var float $minRr */
/** @var bool $volOnly */
/** @var string $patternType */
/** @var string $falseBreakoutFilter */
/** @var string $sort */
/** @var array $timeframes */
/** @var array $patternTypes */
/** @var array $falseBreakoutFilters */
/** @var array $filterParams */
/** @var array $stats */
/** @var bool $fromCache */
/** @var int $lookbackDays */
/** @var int $tbCount */
/** @var int $ihsCount */
/** @var int $shakeoutCount */
/** @var int $bullTrapCount */
/** @var int $safeBreakoutCount */
/** @var bool|null $useLearned */
/** @var array $learnedMap */

use yii\bootstrap5\Html;
use app\services\TripleBottomService;

$this->title = 'Triple Bottom & Inverted Head-and-Shoulders Scanner';
$this->params['breadcrumbs'][] = $this->title;
$lookbackDays = $lookbackDays ?? $lookback;
$statusFilter = $statusFilter ?? 'all';
$patternType = $patternType ?? TripleBottomService::PATTERN_ALL;
$falseBreakoutFilter = $falseBreakoutFilter ?? TripleBottomService::RISK_ALL;
$minRr = $minRr ?? 0.0;
$volOnly = !empty($volOnly);
$useLearned = !empty($useLearned);
$learnedMap = $learnedMap ?? [];

$breakoutCount = count(array_filter($results, fn($r) => !empty($r['breakout'])));
$buyZoneCount = count(array_filter($results, fn($r) => in_array($r['trade_status'] ?? '', ['buy_zone', 'retest', 'bottom3_bounce'], true)));
$highRrCount = count(array_filter($results, fn($r) => ((float)($r['best_rr'] ?? 0)) >= 2.0));
$tbCount = $tbCount ?? count(array_filter($results, fn($r) => ($r['pattern_type'] ?? '') === TripleBottomService::PATTERN_TRIPLE_BOTTOM));
$ihsCount = $ihsCount ?? count(array_filter($results, fn($r) => ($r['pattern_type'] ?? '') === TripleBottomService::PATTERN_INVERSE_HS));
$shakeoutCount = $shakeoutCount ?? count(array_filter($results, fn($r) => ($r['pattern_type'] ?? '') === TripleBottomService::PATTERN_SHAKEOUT_LOW || !empty($r['is_shakeout_low'])));
$bullTrapCount = $bullTrapCount ?? count(array_filter($results, fn($r) => !empty($r['bull_trap_detected'])));

$stockCount = (int) ($stats['stockCount'] ?? 0);
$sortLink = fn(string $key, string $label) => Html::a($label . ($sort === $key ? ' ▼' : ''), array_merge(['/triple-bottom/index'], $filterParams, ['sort' => $key]), ['class' => 'text-decoration-none text-dark fw-bold']);
$filterWith = fn(array $overrides) => \yii\helpers\Url::to(array_merge(['/triple-bottom/index'], $filterParams, $overrides));
?>

<!-- 1. Unified App Hero Header -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
            <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 780px;">
                <div class="app-hero-icon text-warning flex-shrink-0" style="background: rgba(245, 158, 11, 0.14);">
                    <?= \app\helpers\SvgHelper::icon('graph-up') ?>
                </div>
                <div>
                    <h1 class="app-hero-title mb-2">
                        <?= Html::encode($this->title) ?>
                    </h1>
                    <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                        Deteksi pola 3 lembah (<strong>Triple Bottom &amp; Inverted H&amp;S</strong>) dengan timing presisi Beli/Jual, proteksi risiko <strong>False Breakout (Bull Trap)</strong>, dan target berjenjang TP1/TP2/TP3.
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
    'timeframe' => ((int) ($timeframe ?? 0) === TripleBottomService::TIMEFRAME_1D) ? 24 : (int) $timeframe,
]) ?>

<!-- 2. Unified KPI Metric Cards -->
<div class="row app-grid-wide mb-4">
    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['patternType' => \app\services\TripleBottomService::PATTERN_ALL, 'statusFilter' => 'all']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= ($statusFilter === 'all' && $patternType === \app\services\TripleBottomService::PATTERN_ALL) ? 'kpi-selected' : '' ?>">
            <div class="card-body p-2 p-md-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label">Pola Ditemukan</span>
                        <?= \app\helpers\SvgHelper::icon('grid', ['class' => 'text-primary']) ?>
                    </div>
                    <div class="kpi-value app-num text-dark"><?= count($results) ?></div>
                </div>
                <div class="app-micro-note fw-semibold app-num">TB: <?= $tbCount ?> &bull; IHS: <?= $ihsCount ?></div>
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
                <div class="app-micro-note text-success fw-semibold">Optimal Entry Area</div>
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
                <div class="app-micro-note fw-semibold">Potensi Profit &ge; 2x Risiko</div>
            </div>
        </a>
    </div>
</div>

<!-- 3. Unified Filter Card & Presets -->
<div class="card border-0 shadow-sm mb-4 filter-card-unified">
    <div class="card-header app-card-header filter-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="fw-bold text-dark" style="font-size: 0.95rem;">
            <?= \app\helpers\SvgHelper::icon('funnel', ['class' => 'text-primary me-1']) ?> Filter Pola Triple Bottom &amp; Inverted H&amp;S
        </div>
        <div class="app-micro-note">
            TF: <strong class="text-dark"><?= TripleBottomService::getTimeframeLabel($timeframe) ?></strong>
        </div>
    </div>

    <!-- Preset Pills Bar -->
    <div class="bg-light border-bottom d-flex flex-wrap align-items-center preset-pills-bar app-preset-bar">
        <span class="preset-pills-title me-1">
            <?= \app\helpers\SvgHelper::icon('sliders2', ['class' => 'text-primary me-1']) ?> Preset Cepat:
        </span>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('grid-fill') . ' Semua Pola',
            $filterWith(['statusFilter' => 'all']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($statusFilter === 'all' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('check-circle-fill') . ' In Buy Zone (0-3%)',
            $filterWith(['statusFilter' => 'buy_zone']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($statusFilter === 'buy_zone' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('arrow-repeat') . ' Retest Neckline',
            $filterWith(['statusFilter' => 'retest']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($statusFilter === 'retest' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('lightning-fill') . ' Bottom 3 Bounce',
            $filterWith(['statusFilter' => 'bottom3_bounce']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($statusFilter === 'bottom3_bounce' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('rocket-takeoff') . ' Terkonfirmasi Breakout',
            $filterWith(['statusFilter' => 'breakout']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($statusFilter === 'breakout' ? 'active' : '')]
        ) ?>
    </div>

    <!-- Filter Form -->
    <div class="card-body p-3 p-md-4 filter-card-body">
        <?= Html::beginForm(['/triple-bottom/index'], 'get', ['class' => 'row app-grid-wide align-items-end']) ?>
            <input type="hidden" name="timeframe" value="<?= Html::encode($timeframe) ?>">

            <div class="col-xl-3 col-md-4 col-12">
                <label class="form-label mb-2">Tipe Pola Reversal</label>
                <?= Html::dropDownList('patternType', $patternType, $patternTypes, ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-xl-3 col-md-4 col-12">
                <label class="form-label mb-2">Status Eksekusi</label>
                <?= Html::dropDownList('statusFilter', $statusFilter, [
                    'all' => 'Semua Status Sinyal',
                    'buy_zone' => '🟢 In Breakout Buy Zone (0-3%)',
                    'retest' => '🔄 Retest Neckline (Peluang Beli)',
                    'bottom3_bounce' => '⚡ Bottom 3 Bounce (Beli Awal)',
                    'breakout' => '🚀 Terkonfirmasi Breakout',
                    'approaching' => '👀 Mendekati Neckline Resistance',
                ], ['class' => 'form-select form-select-sm']) ?>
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
                    'distance' => 'Terdekat ke Neckline',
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
                <label class="form-label mb-2">Toleransi Level (%)</label>
                <?= Html::input('number', 'tolerance', round($tolerancePercent, 1), ['class' => 'form-control form-control-sm', 'min' => 0.1, 'max' => 20, 'step' => 0.1]) ?>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Min. Confidence (%)</label>
                <?= Html::input('number', 'minConfidence', $minConfidence, ['class' => 'form-control form-control-sm', 'min' => 0, 'max' => 100, 'step' => 5]) ?>
            </div>

            <div class="col-xl-4 col-md-8 col-12">
                <div class="d-flex flex-wrap align-items-center gap-3 gap-md-4 py-1">
                    <div class="form-check mb-0">
                        <?= Html::checkbox('breakoutOnly', $breakoutOnly, ['class' => 'form-check-input', 'id' => 'tb-cb-bo']) ?>
                        <label class="form-check-label" for="tb-cb-bo">Hanya Breakout</label>
                    </div>
                    <div class="form-check mb-0">
                        <?= Html::checkbox('volOnly', $volOnly, ['class' => 'form-check-input', 'id' => 'tb-cb-vol']) ?>
                        <label class="form-check-label" for="tb-cb-vol">Volume</label>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <?= Html::checkbox('useLearned', $useLearned, [
                            'class' => 'form-check-input', 'id' => 'tbUseLearnedCheck', 'value' => '1', 'uncheck' => '0',
                            'onchange' => 'this.form.submit()',
                        ]) ?>
                        <label class="form-check-label text-primary" for="tbUseLearnedCheck" title="Gunakan Toleransi & Learning TP terbaik per saham">
                            ✨ Setup Terpelajari
                        </label>
                    </div>
                </div>
            </div>

            <div class="col-xl-2 col-md-12 col-12 d-flex flex-wrap justify-content-xl-end gap-2">
                <?= Html::submitButton(\app\helpers\SvgHelper::icon('search') . ' Pindai', ['class' => 'btn btn-primary btn-sm flex-grow-1 shadow-sm px-3']) ?>
                <?= Html::a(\app\helpers\SvgHelper::icon('arrow-counterclockwise'), ['/triple-bottom/index'], ['class' => 'btn btn-outline-secondary btn-sm px-3', 'title' => 'Reset Filter']) ?>
            </div>
        <?= Html::endForm() ?>
    </div>
</div>

<!-- 4. Tabel Hasil Scanner Unified -->
<div class="table-card-unified">
    <div class="table-card-header px-3 px-md-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2 flex-wrap">
            <span><?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-1']) ?> Daftar Saham Pola Reversal (Triple Bottom &amp; Inverted H&amp;S)</span>
            <span class="badge bg-secondary badge-readable"><?= count($results) ?> Saham</span>
        </h5>
        <div class="app-micro-note">
            TF: <strong class="text-dark"><?= TripleBottomService::getTimeframeLabel($timeframe) ?></strong>
            <span class="mx-2">&bull;</span>
            Mode: <strong class="text-dark"><?= $useLearned ? '✨ Setup Adaptif Terpelajari' : 'Standar Global' ?></strong>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if (empty($results)): ?>
            <div class="p-5 text-center">
                <?= \app\helpers\SvgHelper::icon('inbox', ['class' => 'display-6 text-secondary d-block mb-3 mx-auto']) ?>
                <strong class="d-block fs-6 text-dark mb-1">Tidak ada saham yang memenuhi kriteria pola saat ini.</strong>
                <p class="app-micro-note mb-0">Coba ubah filter jenis pola, perbesar toleransi (misal 4-5%), atau ubah timeframe.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-unified table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="min-width: 195px;"><?= $sortLink('symbol', 'Saham &amp; Pola') ?></th>
                            <th class="text-end" style="min-width: 145px;">Harga Saat Ini</th>
                            <th style="min-width: 245px;">Support Lembah</th>
                            <th class="text-end" style="min-width: 120px;">Neckline</th>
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
                            $status = $p['trade_status'] ?? '';
                            $badgeClass = 'bg-secondary';
                            if ($status === 'buy_zone') $badgeClass = 'bg-success';
                            elseif ($status === 'retest') $badgeClass = 'bg-info text-dark';
                            elseif ($status === 'bottom3_bounce') $badgeClass = 'bg-primary';
                            elseif ($status === 'extended') $badgeClass = 'bg-warning text-dark';
                            elseif ($status === 'overextended') $badgeClass = 'bg-danger';
                            elseif ($status === 'approaching') $badgeClass = 'bg-info text-white';

                            $profitTp1 = $p['current_price'] > 0 ? round((($p['tp1_price'] - $p['current_price']) / $p['current_price']) * 100, 1) : 0;
                            $profitTp2 = $p['current_price'] > 0 ? round((($p['tp2_price'] - $p['current_price']) / $p['current_price']) * 100, 1) : 0;
                            $isIhs = ($p['pattern_type'] ?? '') === TripleBottomService::PATTERN_INVERSE_HS;
                            $risk = $p['false_breakout_risk'] ?? 'LOW';
                            $isBullTrap = !empty($p['bull_trap_detected']);
                            ?>
                            <tr>
                                <td>
                                    <div class="d-flex flex-column align-items-start gap-1">
                                        <strong class="fs-6 text-primary"><?= Html::encode($p['symbol']) ?></strong>
                                        <div class="app-micro-note"><?= Html::encode($p['sector'] ?? '-') ?></div>
                                        <?php if ($isIhs): ?>
                                            <span class="badge text-white badge-readable" style="background-color: #6f42c1;" title="Inverted Head and Shoulders"><?= \app\helpers\SvgHelper::icon('person-arms-up') ?> Inverted H&amp;S</span>
                                        <?php elseif (($p['pattern_type'] ?? '') === TripleBottomService::PATTERN_SHAKEOUT_LOW || !empty($p['is_shakeout_low'])): ?>
                                            <span class="badge bg-secondary text-white badge-readable" title="Triple Bottom dengan Shakeout Low (Liquidity Sweep)"><?= \app\helpers\SvgHelper::icon('lightning-charge') ?> Shakeout Low</span>
                                        <?php else: ?>
                                            <span class="badge bg-primary badge-readable" title="Triple Bottom (3 Troughs)"><?= \app\helpers\SvgHelper::icon('triangle-half') ?> Triple Bottom</span>
                                        <?php endif; ?>
                                        <?php $learnedRow = $learnedMap[(int) ($p['stock_id'] ?? 0)] ?? null; ?>
                                        <?php if (!empty($p['used_learned_config'])): ?>
                                            <span class="badge bg-warning text-dark badge-readable" title="Memakai Toleransi &amp; Target TP optimal hasil learning">
                                                ✨ Tol <?= number_format((float)($p['tolerance_pct'] ?? 3.0), 1) ?>% &bull; <?= Html::encode(ucfirst((string)($p['tp_model'] ?? 'measured'))) ?>
                                            </span>
                                        <?php elseif ($learnedRow !== null): ?>
                                            <span class="badge bg-light text-primary border badge-readable" title="Setup terbaik hasil learning: Tol <?= number_format((float)$learnedRow['tolerance_pct'], 1) ?>%, TP <?= Html::encode((string)$learnedRow['tp_model']) ?>, Net <?= ($learnedRow['combined_net_return'] >= 0 ? '+' : '') . number_format((float)$learnedRow['combined_net_return'], 1) ?>%">
                                                Best: Tol <?= number_format((float)$learnedRow['tolerance_pct'], 1) ?>% / <?= Html::encode(ucfirst((string)$learnedRow['tp_model'])) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-end app-num">
                                    <div class="fw-bold text-dark" style="font-size: 0.96rem;">$<?= number_format($p['current_price'], 2) ?></div>
                                    <div class="app-micro-note fw-semibold <?= $p['distance_neckline_pct'] >= 0 ? 'text-success' : '' ?>">
                                        <?= ($p['distance_neckline_pct'] >= 0 ? '+' : '') . number_format($p['distance_neckline_pct'], 1) ?>% vs Neckline
                                    </div>
                                </td>
                                <td class="app-num">
                                    <?php if ($isIhs): ?>
                                        <div class="d-flex flex-column gap-1" style="font-size: 0.85rem;">
                                            <div>Bahu Kiri: <strong class="text-dark">$<?= number_format($p['low1_price'], 2) ?></strong></div>
                                            <div>Kepala: <strong class="text-primary">$<?= number_format($p['low2_price'], 2) ?></strong> (-<?= $p['head_drop_left_pct'] ?? 0 ?>%)</div>
                                            <div>Bahu Kanan: <strong class="text-dark">$<?= number_format($p['low3_price'], 2) ?></strong></div>
                                        </div>
                                    <?php else: ?>
                                        <div class="fw-semibold text-dark" style="font-size: 0.86rem;">
                                            $<?= number_format($p['low1_price'], 2) ?> &bull; $<?= number_format($p['low2_price'], 2) ?> &bull; $<?= number_format($p['low3_price'], 2) ?>
                                        </div>
                                        <div class="app-micro-note mt-1">Avg: $<?= number_format($p['avg_bottom'], 2) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end app-num">
                                    <strong class="text-dark" style="font-size: 0.95rem;">$<?= number_format($p['neckline'], 2) ?></strong>
                                </td>
                                <td>
                                    <span class="badge <?= $badgeClass ?> badge-readable"><?= Html::encode($p['trade_action']) ?></span>
                                </td>
                                <td>
                                    <div class="d-flex flex-column align-items-start gap-1">
                                        <?php if ($isBullTrap): ?>
                                            <span class="badge bg-danger text-white badge-readable"><?= \app\helpers\SvgHelper::icon('exclamation-octagon-fill') ?> Bull Trap</span>
                                            <span class="app-micro-note text-danger fw-semibold">Anjlok di bawah neckline</span>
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
                                    <div class="app-micro-note fw-semibold">Swing: $<?= number_format($p['stop_loss'], 2) ?></div>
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
                                    <?= Html::a(\app\helpers\SvgHelper::icon('graph-up') . ' Detail &amp; Chart', array_merge(['triple-bottom/detail', 'symbol' => $p['symbol']], $filterParams), ['class' => 'btn btn-sm btn-primary px-3 py-1 text-nowrap shadow-sm']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
