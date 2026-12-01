<?php

/** @var yii\web\View $this */
/** @var array $results */
/** @var array $params */
/** @var array $stats */
/** @var bool|null $useLearned */
/** @var array $learnedMap */
/** @var array $symbols */
/** @var array $tvSymbols */
/** @var array $timeframes */
/** @var array $presets */

use yii\bootstrap5\Html;
use yii\helpers\Url;

$this->title = 'Bollinger Bands Strategy & Position Scanner';
$this->params['breadcrumbs'][] = 'Bollinger Bands Strategy';

$useLearned = !empty($useLearned);
$learnedMap = $learnedMap ?? [];

$symbolsStr = implode(', ', $symbols);
$tvSymbolsStr = implode(', ', $tvSymbols);

$currentGet = Yii::$app->request->get();
$filterWith = fn (array $overrides) => Url::to(array_merge(['/bollinger-band/index'], $currentGet, $overrides));

$badgeAction = [
    'STRONG_BUY'  => 'success',
    'BUY'         => 'success',
    'HOLD'        => 'primary',
    'SELL'        => 'danger',
    'TAKE_PROFIT' => 'warning text-dark',
    'WATCH'       => 'secondary',
];
?>

<?= $this->render('_styles') ?>

<div class="bb-page">

    <!-- 1. Unified App Hero Header -->
    <div class="card border-0 shadow-sm mb-4 app-hero-header">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
                <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 780px;">
                    <div class="app-hero-icon text-primary rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px; background: #eef2ff;">
                        <?= \app\helpers\SvgHelper::icon('bounding-box') ?>
                    </div>
                    <div>
                        <h1 class="app-hero-title h4 fw-bold mb-2 text-dark">
                            <?= Html::encode($this->title) ?>
                        </h1>
                        <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                            Strategi terpisah: <strong>A. Mean Reversion</strong>, <strong>B. Trend Continuation</strong>, <strong>C. Squeeze Breakout</strong>, <strong>⚡ Shakeout Low</strong>, serta <strong>Adaptive Learning &amp; Kalibrasi TP1/TP2/TP3 Empiris</strong>.
                        </p>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                    <!-- Timeframe Group -->
                    <div class="btn-group-tf btn-group btn-group-sm p-1 bg-light rounded-pill border shadow-sm flex-wrap">
                        <?php foreach ($timeframes as $tfKey => $tfLabel): ?>
                            <?= Html::a(
                                Html::encode($tfLabel),
                                $filterWith(['timeframe' => $tfKey]),
                                ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ((int) $params['timeframe'] === $tfKey ? 'active' : '')]
                            ) ?>
                        <?php endforeach; ?>
                    </div>

                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill shadow-sm px-3" data-bs-toggle="modal" data-bs-target="#tvModal" <?= empty($tvSymbols) ? 'disabled' : '' ?>>
                        <?= \app\helpers\SvgHelper::icon('tv') ?> TradingView (<?= count($tvSymbols) ?>)
                    </button>

                    <?= Html::a(
                        \app\helpers\SvgHelper::icon('download') . ' Export CSV',
                        Url::to(array_merge(['/bollinger-band/export'], $currentGet)),
                        ['class' => 'btn btn-sm btn-outline-success rounded-pill shadow-sm px-3']
                    ) ?>
                </div>
            </div>
        </div>
    </div>

    <?= $this->render('//layouts/_sync_status_badge', [
        'fromCache' => $fromCache ?? false,
        'timeframe' => (int) ($params['timeframe'] ?? 24),
    ]) ?>

    <!-- 2. Unified KPI Metric Cards -->
    <div class="row bb-grid-wide mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <a href="<?= $filterWith(['strategy' => 'all']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= $params['strategy'] === 'all' ? 'kpi-selected border border-primary' : '' ?>">
                <div class="card-body d-flex flex-column justify-content-between gap-2">
                    <div class="kpi-header d-flex justify-content-between align-items-center gap-1">
                        <span class="kpi-label text-uppercase">Total Saham</span>
                        <?= \app\helpers\SvgHelper::icon('grid', ['class' => 'text-secondary flex-shrink-0']) ?>
                    </div>
                    <div class="kpi-value text-dark"><?= number_format((int) ($stats['total'] ?? 0)) ?></div>
                    <div class="kpi-subtext bb-subtext">Semua Hasil Scan</div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <a href="<?= $filterWith(['strategy' => 'shakeout_low']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-amber <?= in_array($params['strategy'], ['shakeout_low', 'confirmed_sweep'], true) ? 'kpi-selected border border-warning' : '' ?>">
                <div class="card-body d-flex flex-column justify-content-between gap-2">
                    <div class="kpi-header d-flex justify-content-between align-items-center gap-1 flex-wrap">
                        <span class="kpi-label text-uppercase text-warning">⚡ Shakeout Low</span>
                        <span class="badge bg-warning text-dark badge-readable" style="font-size: 0.68rem !important; padding: 0.2rem 0.45rem !important;">PRIORITAS</span>
                    </div>
                    <div class="kpi-value text-dark"><?= number_format((int) ($stats['shakeoutCount'] ?? 0)) ?></div>
                    <div class="kpi-subtext bb-subtext">Liquidity Sweep Reclaim</div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <a href="<?= $filterWith(['strategy' => 'mean_reversion']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-emerald <?= $params['strategy'] === 'mean_reversion' ? 'kpi-selected border border-success' : '' ?>">
                <div class="card-body d-flex flex-column justify-content-between gap-2">
                    <div class="kpi-header d-flex justify-content-between align-items-center gap-1">
                        <span class="kpi-label text-uppercase text-success">A. Mean Reversion</span>
                        <?= \app\helpers\SvgHelper::icon('arrow-down-up', ['class' => 'text-success flex-shrink-0']) ?>
                    </div>
                    <div class="kpi-value text-success"><?= number_format((int) ($stats['meanReversionCount'] ?? 0)) ?></div>
                    <div class="kpi-subtext text-emerald-700">Buy the Dip (Lower Reclaim)</div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <a href="<?= $filterWith(['strategy' => 'trend_continuation']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-cyan <?= $params['strategy'] === 'trend_continuation' ? 'kpi-selected border border-info' : '' ?>">
                <div class="card-body d-flex flex-column justify-content-between gap-2">
                    <div class="kpi-header d-flex justify-content-between align-items-center gap-1">
                        <span class="kpi-label text-uppercase text-cyan">B. Trend Continue</span>
                        <?= \app\helpers\SvgHelper::icon('graph-up-arrow', ['class' => 'text-cyan flex-shrink-0']) ?>
                    </div>
                    <div class="kpi-value text-cyan"><?= number_format((int) ($stats['trendContinuationCount'] ?? 0)) ?></div>
                    <div class="kpi-subtext bb-subtext">Pullback SMA / Upper Run</div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <a href="<?= $filterWith(['strategy' => 'squeeze_breakout']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= $params['strategy'] === 'squeeze_breakout' ? 'kpi-selected border border-primary' : '' ?>">
                <div class="card-body d-flex flex-column justify-content-between gap-2">
                    <div class="kpi-header d-flex justify-content-between align-items-center gap-1">
                        <span class="kpi-label text-uppercase text-primary">C. Squeeze Breakout</span>
                        <?= \app\helpers\SvgHelper::icon('box-arrow-up-right', ['class' => 'text-primary flex-shrink-0']) ?>
                    </div>
                    <div class="kpi-value text-primary"><?= number_format((int) ($stats['squeezeCount'] ?? 0)) ?></div>
                    <div class="kpi-subtext bb-subtext">Ledakan Volatilitas</div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-xl-2">
            <a href="<?= $filterWith(['strategy' => 'sell_all']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-rose <?= $params['strategy'] === 'sell_all' ? 'kpi-selected border border-danger' : '' ?>">
                <div class="card-body d-flex flex-column justify-content-between gap-2">
                    <div class="kpi-header d-flex justify-content-between align-items-center gap-1">
                        <span class="kpi-label text-uppercase text-danger">Take Profit / Exit</span>
                        <?= \app\helpers\SvgHelper::icon('exclamation-triangle', ['class' => 'text-danger flex-shrink-0']) ?>
                    </div>
                    <div class="kpi-value text-danger"><?= number_format((int) ($stats['sellCount'] ?? 0)) ?></div>
                    <div class="kpi-subtext text-rose-700">Upper Rejection &amp; Cut Loss</div>
                </div>
            </a>
        </div>
    </div>

    <!-- 3. Unified Filter Card & Presets -->
    <div class="card border-0 shadow-sm mb-4 filter-card-unified">
        <!-- Preset Pills Bar -->
        <div class="card-header bg-white border-bottom px-3 px-md-4 py-3 filter-card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="filter-card-title fw-bold text-dark" style="font-size: 0.95rem;">
                <?= \app\helpers\SvgHelper::icon('funnel', ['class' => 'text-primary me-1']) ?> Filter Strategi &amp; Parameter Bollinger Bands
            </div>
            <button class="btn btn-sm btn-outline-secondary py-1 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#bbAdvancedParams" aria-expanded="false">
                <?= \app\helpers\SvgHelper::icon('sliders') ?> Parameter BB
            </button>
        </div>

        <div class="bg-light border-bottom d-flex flex-wrap align-items-center preset-pills-bar bb-preset-bar">
            <span class="preset-pills-title fw-bold me-1">
                <?= \app\helpers\SvgHelper::icon('sliders2', ['class' => 'text-primary me-1']) ?> Preset:
            </span>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('grid-fill') . ' Semua (' . ($stats['total'] ?? 0) . ')',
                $filterWith(['strategy' => 'all']),
                ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'all' ? 'active' : '')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('lightning-charge-fill') . ' ⚡ Quick +3% (' . ($stats['quick3PctCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'quick_3pct']),
                ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'quick_3pct' ? 'active' : 'border-warning')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('lightning-charge-fill') . ' Shakeout Low (' . ($stats['shakeoutCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'shakeout_low']),
                ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'shakeout_low' ? 'active' : '')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('check2-circle') . ' Sweep ≥70',
                $filterWith(['strategy' => 'confirmed_sweep']),
                ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'confirmed_sweep' ? 'active' : '')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('bullseye') . ' Fib Zone (' . ($stats['fibPocketCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'fib_pocket']),
                ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'fib_pocket' ? 'active' : '')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('arrow-down-up') . ' Mean Reversion (' . ($stats['meanReversionCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'mean_reversion']),
                ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'mean_reversion' ? 'active' : '')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('graph-up-arrow') . ' Trend (' . ($stats['trendContinuationCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'trend_continuation']),
                ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'trend_continuation' ? 'active' : '')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('box-arrow-up-right') . ' Squeeze (' . ($stats['squeezeCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'squeeze_breakout']),
                ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'squeeze_breakout' ? 'active' : '')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('shield-exclamation') . ' Exit / TP (' . ($stats['sellCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'sell_all']),
                ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'sell_all' ? 'active' : '')]
            ) ?>
        </div>

        <!-- Filter Form Grid -->
        <div class="card-body p-3 p-md-4 filter-card-body">
            <?= Html::beginForm(['/bollinger-band/index'], 'get', ['class' => 'row bb-grid-wide align-items-end', 'id' => 'bb-filter-form']) ?>
                <?= Html::hiddenInput('timeframe', $params['timeframe']) ?>

                <div class="col-lg-3 col-md-6 col-12">
                    <label class="form-label mb-2">Strategi Bollinger Bands</label>
                    <?= Html::dropDownList('strategy', $params['strategy'], $presets, ['class' => 'form-select form-select-sm', 'onchange' => 'this.form.submit()']) ?>
                </div>

                <div class="col-lg-2 col-md-3 col-6">
                    <label class="form-label mb-2">Urutan Hasil</label>
                    <?= Html::dropDownList('sort', $params['sort'], [
                        'rr'          => 'R:R Tertinggi',
                        'confidence'  => 'Confidence Tertinggi',
                        'quick_score' => '⚡ Skor Quick +3%',
                        'gain'        => 'Potensi TP1 (%)',
                        'rvol'        => 'RVOL Tertinggi',
                        'bandwidth'   => 'BandWidth Tersempit',
                        'price'       => 'Harga Tertinggi',
                        'symbol'      => 'Simbol (A-Z)',
                    ], ['class' => 'form-select form-select-sm', 'onchange' => 'this.form.submit()']) ?>
                </div>

                <div class="col-lg-2 col-md-3 col-6">
                    <label class="form-label mb-2">Min. Risk:Reward</label>
                    <?= Html::dropDownList('minRr', $params['minRr'], [
                        '0'   => 'Semua R:R',
                        '1.5' => 'Min. 1.5 : 1',
                        '2.0' => 'Min. 2.0 : 1',
                        '3.0' => 'Min. 3.0 : 1 (Asimetris)',
                    ], ['class' => 'form-select form-select-sm']) ?>
                </div>

                <div class="col-lg-2 col-md-4 col-6">
                    <label class="form-label mb-2">Cari Simbol</label>
                    <?= Html::textInput('symbol', $params['symbol'], ['class' => 'form-control form-control-sm text-uppercase', 'placeholder' => 'Contoh: AMZN, NVDA']) ?>
                </div>

                <div class="col-lg-3 col-md-8 col-12 d-flex flex-wrap gap-3 align-items-center justify-content-lg-end">
                    <div class="form-check form-switch mb-0">
                        <?= Html::checkbox('useLearned', $useLearned, [
                            'class'    => 'form-check-input',
                            'id'       => 'bbUseLearnedSwitch',
                            'value'    => '1',
                            'uncheck'  => '0',
                            'onchange' => 'this.form.submit()',
                        ]) ?>
                        <label class="form-check-label" for="bbUseLearnedSwitch">
                            ✨ Pakai Setup Optimal Terpelajari
                        </label>
                    </div>
                    <div class="d-flex gap-2">
                        <?= Html::submitButton(\app\helpers\SvgHelper::icon('search') . ' Pindai', ['class' => 'btn btn-primary btn-sm px-3 shadow-sm']) ?>
                        <?= Html::a(\app\helpers\SvgHelper::icon('arrow-counterclockwise'), ['/bollinger-band/index'], ['class' => 'btn btn-outline-secondary btn-sm px-2', 'title' => 'Reset Filter']) ?>
                    </div>
                </div>

                <!-- Collapsible Advanced BB Parameters -->
                <div class="col-12 collapse mt-2 pt-3 border-top" id="bbAdvancedParams">
                    <div class="row bb-grid-wide align-items-end">
                        <div class="col-lg-2 col-md-4 col-6">
                            <label class="form-label mb-2">BB Period (SMA)</label>
                            <?= Html::input('number', 'period', $params['period'], ['class' => 'form-control form-control-sm', 'min' => 5, 'max' => 50]) ?>
                        </div>
                        <div class="col-lg-2 col-md-4 col-6">
                            <label class="form-label mb-2">StdDev Multiplier</label>
                            <?= Html::input('number', 'multiplier', $params['multiplier'], ['class' => 'form-control form-control-sm', 'min' => 1.0, 'max' => 3.5, 'step' => 0.1]) ?>
                        </div>
                        <div class="col-lg-2 col-md-4 col-6">
                            <label class="form-label mb-2">Min. Confidence</label>
                            <?= Html::dropDownList('minConf', $params['minConf'] ?? 0, [
                                0  => 'Semua',
                                65 => '≥ 65%',
                                75 => '≥ 75% (High)',
                            ], ['class' => 'form-select form-select-sm']) ?>
                        </div>
                        <div class="col-lg-3 col-md-6 col-6">
                            <label class="form-label mb-2">Sektor</label>
                            <?= Html::textInput('sector', $params['sector'], ['class' => 'form-control form-control-sm', 'placeholder' => 'Semua Sektor']) ?>
                        </div>
                        <div class="col-lg-3 col-md-6 col-12">
                            <?= Html::submitButton(\app\helpers\SvgHelper::icon('arrow-repeat') . ' Terapkan Parameter', ['class' => 'btn btn-primary btn-sm w-100 shadow-sm']) ?>
                        </div>
                    </div>
                </div>
            <?= Html::endForm() ?>
        </div>
    </div>

    <!-- 4. Tabel Hasil Scanner Unified -->
    <div class="table-card-unified">
        <div class="table-card-header px-3 px-md-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2 flex-wrap">
                <span><?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-1']) ?> Daftar Sinyal Bollinger Bands</span>
                <span class="badge bg-secondary badge-readable"><?= count($results) ?> saham</span>
            </h5>
            <div class="bb-micro-note">
                Parameter: <strong class="text-dark"><?= $useLearned ? 'Adaptif Per Saham & TF' : ('Period ' . (int) $params['period'] . ', Multiplier ' . number_format((float) $params['multiplier'], 1)) ?></strong>
                <span class="mx-2">&bull;</span>
                Engine: <strong class="text-dark">Liquidity Sweep, Fib &amp; TP Learning</strong>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-unified bb-table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th style="min-width: 170px;">Saham</th>
                        <th class="text-end" style="min-width: 120px;">Harga Saat Ini</th>
                        <th style="min-width: 185px;">Bollinger &amp; Trend</th>
                        <th style="min-width: 140px;">%B &amp; BandWidth</th>
                        <th style="min-width: 225px;">Setup, Sinyal &amp; Learning</th>
                        <th style="min-width: 185px;">Confluence &amp; Sweep</th>
                        <th class="text-end" style="min-width: 145px;">Entry &amp; SL</th>
                        <th class="text-end" style="min-width: 215px;">Target TP1 / TP2 / TP3</th>
                        <th class="text-center" style="min-width: 115px;">R:R &amp; Conf</th>
                        <th style="min-width: 125px;">RVOL &amp; RSI</th>
                        <th class="text-end" style="min-width: 135px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($results)): ?>
                        <tr>
                            <td colspan="11" class="text-center py-5">
                                <?= \app\helpers\SvgHelper::icon('inbox', ['class' => 'fs-1 d-block mb-3 text-secondary mx-auto']) ?>
                                <strong class="d-block fs-6 text-dark mb-1">Tidak ada saham yang memenuhi kriteria filter saat ini.</strong>
                                <p class="bb-micro-note mb-0">Cobalah ganti preset strategi atau reset filter.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($results as $r): ?>
                            <?php
                            $act = $r['action'];
                            $actBadge = $badgeAction[$act] ?? 'secondary';
                            $isShakeout = !empty($r['is_shakeout_low']);
                            $sweepScore = (int) ($r['sweep_score'] ?? 0);
                            $sweepBadge = $r['sweep_badge'] ?? null;
                            $conf = (int) ($r['confidence_score'] ?? 50);
                            $confColor = $conf >= 80 ? 'success' : ($conf >= 65 ? 'warning text-dark' : 'secondary');
                            $learnedRow = $learnedMap[(int) ($r['stock_id'] ?? 0)] ?? null;
                            ?>
                            <tr class="<?= $isShakeout ? 'table-warning bg-opacity-25' : '' ?>">
                                <td>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <strong class="fs-6 text-primary"><?= Html::encode($r['symbol']) ?></strong>
                                        <?php if (!empty($r['exchange'])): ?>
                                            <span class="badge bg-light text-dark border badge-readable" style="font-size: 0.7rem !important; padding: 0.2rem 0.45rem !important;"><?= Html::encode($r['exchange']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="bb-micro-note fw-medium text-truncate" style="max-width: 165px;" title="<?= Html::encode($r['name']) ?>">
                                        <?= Html::encode($r['name']) ?>
                                    </div>
                                </td>

                                <td class="text-end bb-num">
                                    <div class="fw-bold text-dark" style="font-size: 0.96rem;">
                                        <?= Yii::$app->formatter->asCurrency($r['price']) ?>
                                    </div>
                                    <div class="fw-semibold mt-1 <?= ($r['price_change_pct'] ?? 0) >= 0 ? 'text-success' : 'text-danger' ?>" style="font-size: 0.82rem;">
                                        <?= ($r['price_change_pct'] ?? 0) >= 0 ? '+' : '' ?><?= $r['price_change_pct'] ?>%
                                    </div>
                                </td>

                                <td>
                                    <div class="bb-num d-flex flex-column gap-1" style="font-size: 0.82rem; line-height: 1.4;">
                                        <span class="text-danger fw-semibold" title="Upper Band">U: <?= Yii::$app->formatter->asCurrency($r['upper_band']) ?></span>
                                        <span class="bb-subtext fw-semibold" title="Middle Band (SMA)">M: <?= Yii::$app->formatter->asCurrency($r['middle_band']) ?></span>
                                        <span class="text-success fw-semibold" title="Lower Band">L: <?= Yii::$app->formatter->asCurrency($r['lower_band']) ?></span>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2 mt-2">
                                        <span class="badge badge-readable <?= !empty($r['is_above_ema20']) ? 'bg-success-subtle text-success border border-success' : 'bg-secondary-subtle text-secondary border' ?>" style="font-size: 0.72rem !important; padding: 0.22rem 0.48rem !important;">
                                            EMA20 <?= !empty($r['is_above_ema20']) ? '▲' : '▼' ?>
                                        </span>
                                        <span class="badge badge-readable <?= !empty($r['is_above_ma50']) ? 'bg-success-subtle text-success border border-success' : 'bg-secondary-subtle text-secondary border' ?>" style="font-size: 0.72rem !important; padding: 0.22rem 0.48rem !important;">
                                            MA50 <?= !empty($r['is_above_ma50']) ? '▲' : '▼' ?>
                                        </span>
                                    </div>
                                </td>

                                <td class="bb-num">
                                    <div>
                                        <span class="badge bg-light text-dark border badge-readable" title="%B: Posisi harga relatif terhadap Upper &amp; Lower Band">
                                            %B: <?= $r['percent_b'] ?>
                                        </span>
                                    </div>
                                    <div class="mt-2">
                                        <?php if (!empty($r['is_squeeze'])): ?>
                                            <span class="badge bg-primary text-white badge-readable" title="BandWidth Sempit (Fase Squeeze)">
                                                Squeeze <?= $r['bandwidth'] ?>%
                                            </span>
                                        <?php else: ?>
                                            <span class="bb-micro-note fw-semibold">BW: <?= $r['bandwidth'] ?>%</span>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td>
                                    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                                        <span class="badge bg-<?= $actBadge ?> badge-readable">
                                            <?= Html::encode($r['action']) ?>
                                        </span>
                                        <?php if (!empty($r['used_learned'])): ?>
                                            <span class="badge bg-warning text-dark badge-readable" title="Memakai parameter BB optimal terpelajari">
                                                ✨ BB(<?= (int) $r['period'] ?>,<?= number_format((float) $r['multiplier'], 1) ?>)
                                            </span>
                                        <?php elseif ($learnedRow !== null): ?>
                                            <span class="badge bg-light text-primary border badge-readable" title="Setup terbaik hasil learning: BB(<?= (int) $learnedRow['bb_period'] ?>, <?= number_format((float) $learnedRow['bb_multiplier'], 1) ?>), Net <?= ($learnedRow['combined_net_return'] >= 0 ? '+' : '') . number_format((float) $learnedRow['combined_net_return'], 1) ?>%">
                                                Best: BB(<?= (int) $learnedRow['bb_period'] ?>,<?= number_format((float) $learnedRow['bb_multiplier'], 1) ?>)
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="bb-micro-note" style="max-width: 220px; white-space: normal;">
                                        <?= Html::encode($r['strategy_name']) ?>
                                    </div>
                                </td>

                                <!-- Confluence & Sweep -->
                                <td>
                                    <div class="d-flex flex-column gap-2 align-items-start">
                                        <?php if (!empty($r['is_quick_rebound'])): ?>
                                            <span class="badge bg-warning text-dark border border-warning badge-readable" title="Quick +3% Candidate (Skor: <?= $r['quick_rebound_score'] ?? 0 ?>%)">
                                                ⚡ QUICK +3% (<?= $r['quick_rebound_score'] ?? 0 ?>%)
                                            </span>
                                        <?php endif; ?>
                                        <?php if ($sweepScore > 0 || $sweepBadge !== null): ?>
                                            <span class="badge bg-<?= $sweepBadge['class'] ?? 'secondary' ?> badge-readable" title="<?= Html::encode($sweepBadge['desc'] ?? '') ?>">
                                                Sweep <?= $sweepScore ?>/100
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!empty($r['is_golden_pocket'])): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning badge-readable">
                                                🎯 Fib 50–61.8%
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!empty($r['candle_pattern'])): ?>
                                            <span class="badge badge-readable <?= ($r['candle_signal'] ?? '') === 'BULLISH' ? 'bg-success-subtle text-success border border-success' : 'bg-danger-subtle text-danger border border-danger' ?>">
                                                <?= Html::encode($r['candle_pattern']) ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if (empty($r['is_quick_rebound']) && $sweepScore <= 0 && $sweepBadge === null && empty($r['is_golden_pocket']) && empty($r['candle_pattern'])): ?>
                                            <span class="bb-micro-note">—</span>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td class="text-end bb-num">
                                    <div class="fw-bold text-primary" style="font-size: 0.94rem;">
                                        <?= Yii::$app->formatter->asCurrency($r['entry_price']) ?>
                                    </div>
                                    <div class="text-danger fw-semibold mt-1" style="font-size: 0.82rem;">
                                        SL: <?= Yii::$app->formatter->asCurrency($r['stop_loss']) ?>
                                        <span class="bb-micro-note d-block">(-<?= $r['stop_loss_pct'] ?>%)</span>
                                    </div>
                                </td>

                                <td class="text-end bb-num">
                                    <div class="d-flex flex-column gap-1 align-items-end">
                                        <div class="text-success fw-bold" style="font-size: 0.88rem;">
                                            <span class="badge bg-success text-white me-1 badge-readable" style="padding: 0.18rem 0.45rem !important;">TP1</span>
                                            <?= Yii::$app->formatter->asCurrency($r['target_1']) ?> (+<?= $r['target_1_pct'] ?>%)
                                        </div>
                                        <div class="text-primary fw-semibold" style="font-size: 0.83rem;">
                                            <span class="badge bg-primary-subtle text-primary border me-1 badge-readable" style="padding: 0.18rem 0.45rem !important;">TP2</span>
                                            <?= Yii::$app->formatter->asCurrency($r['target_2']) ?> (+<?= $r['target_2_pct'] ?>%)
                                        </div>
                                        <?php if (!empty($r['target_3'])): ?>
                                        <div style="font-size: 0.8rem; color: #334155;">
                                            <span class="badge bg-warning-subtle text-dark border me-1 badge-readable" style="padding: 0.18rem 0.45rem !important;">TP3</span>
                                            <?= Yii::$app->formatter->asCurrency($r['target_3']) ?> (+<?= $r['target_3_pct'] ?? 0 ?>%)
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td class="text-center bb-num">
                                    <div class="d-flex flex-column gap-2 align-items-center">
                                        <span class="badge bg-<?= ($r['rr_ratio'] >= 2.0) ? 'success' : (($r['rr_ratio'] >= 1.5) ? 'primary' : 'secondary') ?> badge-readable">
                                            <?= $r['rr_ratio'] ?>x
                                        </span>
                                        <span class="badge bg-<?= $confColor ?> badge-readable">
                                            <?= $conf ?>%
                                        </span>
                                    </div>
                                </td>

                                <td class="bb-num">
                                    <div class="d-flex flex-column gap-2 align-items-start">
                                        <span class="fw-bold <?= ($r['rvol'] >= 1.5) ? 'text-success' : 'text-dark' ?>" style="font-size: 0.86rem;" title="RVOL terhadap SMA 20">
                                            <?= $r['rvol'] ?>x Vol
                                        </span>
                                        <span class="badge bg-purple text-white badge-readable" style="background-color: #6f42c1;" title="RSI 14">
                                            RSI <?= $r['rsi'] ?>
                                        </span>
                                    </div>
                                </td>

                                <td class="text-end">
                                    <?= Html::a(
                                        \app\helpers\SvgHelper::icon('box-arrow-up-right') . ' Plan &amp; Chart',
                                        ['/bollinger-band/detail', 'symbol' => $r['symbol'], 'timeframe' => $params['timeframe']],
                                        ['class' => 'btn btn-sm btn-outline-primary shadow-none py-1 px-3 text-nowrap']
                                    ) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal TradingView Watchlist Multi-Symbol -->
    <div class="modal fade" id="tvModal" tabindex="-1" aria-labelledby="tvModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header px-4 py-3">
                    <h5 class="modal-title fw-bold text-dark" id="tvModalLabel">
                        <?= \app\helpers\SvgHelper::icon('tv') ?> Copy Simbol untuk TradingView
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="bb-micro-note mb-3">
                        Salin daftar simbol di bawah ini untuk dimasukkan langsung ke Watchlist TradingView Anda:
                    </p>
                    <div class="mb-3">
                        <label class="form-label mb-2">Format Simbol dengan Bursa (NASDAQ:NVDA, ...)</label>
                        <textarea id="tvSymbolsArea" class="form-control form-control-sm" rows="4" readonly><?= Html::encode($tvSymbolsStr) ?></textarea>
                    </div>
                    <div>
                        <label class="form-label mb-2">Format Simbol Standar (NVDA, AMZN, ...)</label>
                        <textarea id="plainSymbolsArea" class="form-control form-control-sm" rows="3" readonly><?= Html::encode($symbolsStr) ?></textarea>
                    </div>
                </div>
                <div class="modal-footer px-4 py-3">
                    <button type="button" class="btn btn-sm btn-outline-secondary px-3" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-sm btn-primary px-3" onclick="navigator.clipboard.writeText(document.getElementById('tvSymbolsArea').value); alert('Simbol berhasil disalin ke clipboard!');">
                        <?= \app\helpers\SvgHelper::icon('clipboard') ?> Salin Simbol TradingView
                    </button>
                </div>
            </div>
        </div>
    </div>

</div>
