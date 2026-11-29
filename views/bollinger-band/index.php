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

<!-- 1. Unified App Hero Header -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="app-hero-icon text-primary rounded-3 d-flex align-items-center justify-content-center" style="width: 44px; height: 44px; background: #eef2ff;">
                    <?= \app\helpers\SvgHelper::icon('bounding-box') ?>
                </div>
                <div>
                    <h1 class="app-hero-title h4 fw-bold mb-1 text-dark">
                        <?= Html::encode($this->title) ?>
                    </h1>
                    <p class="app-hero-desc small text-muted mb-0">
                        Strategi terpisah: <strong>A. Mean Reversion</strong>, <strong>B. Trend Continuation</strong>, <strong>C. Squeeze Breakout</strong>, <strong>⚡ Shakeout Low</strong>, serta <strong>Adaptive Learning &amp; Kalibrasi TP1/TP2/TP3 Empiris</strong>.
                    </p>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <!-- Timeframe Group -->
                <div class="btn-group-tf btn-group btn-group-sm p-1 bg-light rounded-pill border">
                    <?php foreach ($timeframes as $tfKey => $tfLabel): ?>
                        <?= Html::a(
                            Html::encode($tfLabel),
                            $filterWith(['timeframe' => $tfKey]),
                            ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ((int) $params['timeframe'] === $tfKey ? 'active btn-primary text-white shadow-sm' : 'btn-light text-secondary border-0')]
                        ) ?>
                    <?php endforeach; ?>
                </div>

                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill shadow-xs" data-bs-toggle="modal" data-bs-target="#tvModal" <?= empty($tvSymbols) ? 'disabled' : '' ?>>
                    <?= \app\helpers\SvgHelper::icon('tv') ?> TradingView (<?= count($tvSymbols) ?>)
                </button>

                <?= Html::a(
                    \app\helpers\SvgHelper::icon('download') . ' Export CSV',
                    Url::to(array_merge(['/bollinger-band/export'], $currentGet)),
                    ['class' => 'btn btn-sm btn-outline-success rounded-pill shadow-xs']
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
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-lg-2">
        <a href="<?= $filterWith(['strategy' => 'all']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= $params['strategy'] === 'all' ? 'kpi-selected border border-primary' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div class="kpi-header d-flex justify-content-between align-items-center mb-1">
                    <span class="kpi-label small fw-bold text-uppercase text-muted">Total Saham</span>
                    <?= \app\helpers\SvgHelper::icon('grid', ['class' => 'text-muted']) ?>
                </div>
                <div class="kpi-value h3 fw-bold mb-1 text-dark"><?= number_format((int) ($stats['total'] ?? 0)) ?></div>
                <div class="kpi-subtext small text-muted">Semua Hasil Scan</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-4 col-lg-2">
        <a href="<?= $filterWith(['strategy' => 'shakeout_low']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-amber <?= in_array($params['strategy'], ['shakeout_low', 'confirmed_sweep'], true) ? 'kpi-selected border border-warning' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div class="kpi-header d-flex justify-content-between align-items-center mb-1">
                    <span class="kpi-label small fw-bold text-uppercase text-warning-emphasis">
                        ⚡ Shakeout Low
                    </span>
                    <span class="badge bg-warning text-dark px-1 py-0" style="font-size:0.65rem;">PRIORITAS</span>
                </div>
                <div class="kpi-value h3 fw-bold mb-1 text-dark"><?= number_format((int) ($stats['shakeoutCount'] ?? 0)) ?></div>
                <div class="kpi-subtext small text-muted">Liquidity Sweep Reclaim</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-4 col-lg-2">
        <a href="<?= $filterWith(['strategy' => 'mean_reversion']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-emerald <?= $params['strategy'] === 'mean_reversion' ? 'kpi-selected border border-success' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div class="kpi-header d-flex justify-content-between align-items-center mb-1">
                    <span class="kpi-label small fw-bold text-uppercase text-success">A. Mean Reversion</span>
                    <?= \app\helpers\SvgHelper::icon('arrow-down-up', ['class' => 'text-success']) ?>
                </div>
                <div class="kpi-value h3 fw-bold mb-1 text-success"><?= number_format((int) ($stats['meanReversionCount'] ?? 0)) ?></div>
                <div class="kpi-subtext small text-muted">Buy the Dip (Lower Reclaim)</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-4 col-lg-2">
        <a href="<?= $filterWith(['strategy' => 'trend_continuation']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-cyan <?= $params['strategy'] === 'trend_continuation' ? 'kpi-selected border border-info' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div class="kpi-header d-flex justify-content-between align-items-center mb-1">
                    <span class="kpi-label small fw-bold text-uppercase text-cyan">B. Trend Continue</span>
                    <?= \app\helpers\SvgHelper::icon('graph-up-arrow', ['class' => 'text-info']) ?>
                </div>
                <div class="kpi-value h3 fw-bold mb-1 text-info"><?= number_format((int) ($stats['trendContinuationCount'] ?? 0)) ?></div>
                <div class="kpi-subtext small text-muted">Pullback SMA / Upper Run</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-4 col-lg-2">
        <a href="<?= $filterWith(['strategy' => 'squeeze_breakout']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= $params['strategy'] === 'squeeze_breakout' ? 'kpi-selected border border-primary' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div class="kpi-header d-flex justify-content-between align-items-center mb-1">
                    <span class="kpi-label small fw-bold text-uppercase text-primary">C. Squeeze Breakout</span>
                    <?= \app\helpers\SvgHelper::icon('box-arrow-up-right', ['class' => 'text-primary']) ?>
                </div>
                <div class="kpi-value h3 fw-bold mb-1 text-primary"><?= number_format((int) ($stats['squeezeCount'] ?? 0)) ?></div>
                <div class="kpi-subtext small text-muted">Ledakan Volatilitas</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-4 col-lg-2">
        <a href="<?= $filterWith(['strategy' => 'sell_all']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-rose <?= $params['strategy'] === 'sell_all' ? 'kpi-selected border border-danger' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div class="kpi-header d-flex justify-content-between align-items-center mb-1">
                    <span class="kpi-label small fw-bold text-uppercase text-danger">Take Profit / Exit</span>
                    <?= \app\helpers\SvgHelper::icon('exclamation-triangle', ['class' => 'text-danger']) ?>
                </div>
                <div class="kpi-value h3 fw-bold mb-1 text-danger"><?= number_format((int) ($stats['sellCount'] ?? 0)) ?></div>
                <div class="kpi-subtext small text-danger">Upper Rejection &amp; Cut Loss</div>
            </div>
        </a>
    </div>
</div>

<!-- 3. Unified Filter Card & Presets -->
<div class="card border-0 shadow-sm mb-4 filter-card-unified">
    <!-- Preset Pills Bar -->
    <div class="card-header bg-white border-bottom py-2 px-3 filter-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="preset-pills-bar d-flex flex-wrap align-items-center gap-1 mb-0">
            <span class="small fw-bold text-muted me-2">
                <?= \app\helpers\SvgHelper::icon('sliders2', ['class' => 'text-primary']) ?> Preset:
            </span>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('grid-fill') . ' Semua (' . ($stats['total'] ?? 0) . ')',
                $filterWith(['strategy' => 'all']),
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['strategy'] === 'all' ? 'active btn-primary text-white border-primary shadow-sm' : 'btn-light text-secondary border')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('lightning-charge-fill') . ' ⚡ Quick +3% (' . ($stats['quick3PctCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'quick_3pct']),
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['strategy'] === 'quick_3pct' ? 'active btn-warning text-dark border-warning shadow-sm fw-bold' : 'btn-outline-warning text-dark fw-semibold')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('lightning-charge-fill') . ' Shakeout Low (' . ($stats['shakeoutCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'shakeout_low']),
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['strategy'] === 'shakeout_low' ? 'active btn-warning text-dark border-warning shadow-sm fw-bold' : 'btn-light text-secondary border')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('check2-circle') . ' Sweep ≥70',
                $filterWith(['strategy' => 'confirmed_sweep']),
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['strategy'] === 'confirmed_sweep' ? 'active btn-warning text-dark border-warning shadow-sm fw-bold' : 'btn-light text-secondary border')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('bullseye') . ' Fib Zone (' . ($stats['fibPocketCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'fib_pocket']),
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['strategy'] === 'fib_pocket' ? 'active btn-primary text-white border-primary shadow-sm' : 'btn-light text-secondary border')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('arrow-down-up') . ' Mean Reversion (' . ($stats['meanReversionCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'mean_reversion']),
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['strategy'] === 'mean_reversion' ? 'active btn-success text-white border-success shadow-sm' : 'btn-light text-secondary border')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('graph-up-arrow') . ' Trend (' . ($stats['trendContinuationCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'trend_continuation']),
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['strategy'] === 'trend_continuation' ? 'active btn-info text-white border-info shadow-sm' : 'btn-light text-secondary border')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('box-arrow-up-right') . ' Squeeze (' . ($stats['squeezeCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'squeeze_breakout']),
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['strategy'] === 'squeeze_breakout' ? 'active btn-primary text-white border-primary shadow-sm' : 'btn-light text-secondary border')]
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('shield-exclamation') . ' Exit / TP (' . ($stats['sellCount'] ?? 0) . ')',
                $filterWith(['strategy' => 'sell_all']),
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['strategy'] === 'sell_all' ? 'active btn-danger text-white border-danger shadow-sm' : 'btn-light text-secondary border')]
            ) ?>
        </div>
        <button class="btn btn-xs btn-outline-secondary py-1 px-2" type="button" data-bs-toggle="collapse" data-bs-target="#bbAdvancedParams" aria-expanded="false">
            <?= \app\helpers\SvgHelper::icon('sliders') ?> Parameter BB
        </button>
    </div>

    <!-- Filter Form Grid -->
    <div class="card-body p-3 filter-card-body">
        <?= Html::beginForm(['/bollinger-band/index'], 'get', ['class' => 'row g-3 align-items-end', 'id' => 'bb-filter-form']) ?>
            <?= Html::hiddenInput('timeframe', $params['timeframe']) ?>

            <div class="col-lg-3 col-md-6 col-12">
                <label class="form-label small fw-bold text-dark mb-1">Strategi Bollinger Bands</label>
                <?= Html::dropDownList('strategy', $params['strategy'], $presets, ['class' => 'form-select form-select-sm', 'onchange' => 'this.form.submit()']) ?>
            </div>

            <div class="col-lg-2 col-md-3 col-6">
                <label class="form-label small fw-bold text-dark mb-1">Urutan Hasil</label>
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
                <label class="form-label small fw-bold text-dark mb-1">Min. Risk:Reward</label>
                <?= Html::dropDownList('minRr', $params['minRr'], [
                    '0'   => 'Semua R:R',
                    '1.5' => 'Min. 1.5 : 1',
                    '2.0' => 'Min. 2.0 : 1',
                    '3.0' => 'Min. 3.0 : 1 (Asimetris)',
                ], ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-lg-2 col-md-4 col-6">
                <label class="form-label small fw-bold text-dark mb-1">Cari Simbol</label>
                <?= Html::textInput('symbol', $params['symbol'], ['class' => 'form-control form-control-sm text-uppercase', 'placeholder' => 'Contoh: AMZN, NVDA']) ?>
            </div>

            <div class="col-lg-3 col-md-8 col-12 d-flex flex-wrap gap-2 align-items-center justify-content-lg-end">
                <div class="form-check form-switch mb-0">
                    <?= Html::checkbox('useLearned', $useLearned, [
                        'class'    => 'form-check-input',
                        'id'       => 'bbUseLearnedSwitch',
                        'value'    => '1',
                        'uncheck'  => '0',
                        'onchange' => 'this.form.submit()',
                    ]) ?>
                    <label class="form-check-label small fw-bold text-dark" for="bbUseLearnedSwitch">
                        ✨ Pakai Setup Optimal Terpelajari
                    </label>
                </div>
                <?= Html::submitButton(\app\helpers\SvgHelper::icon('search') . ' Pindai', ['class' => 'btn btn-primary btn-sm px-3 shadow-sm']) ?>
                <?= Html::a(\app\helpers\SvgHelper::icon('arrow-counterclockwise'), ['/bollinger-band/index'], ['class' => 'btn btn-outline-secondary btn-sm', 'title' => 'Reset Filter']) ?>
            </div>

            <!-- Collapsible Advanced BB Parameters -->
            <div class="col-12 collapse mt-2 pt-3 border-top" id="bbAdvancedParams">
                <div class="row g-3 align-items-end">
                    <div class="col-md-2 col-6">
                        <label class="form-label small fw-bold text-dark mb-1">BB Period (SMA)</label>
                        <?= Html::input('number', 'period', $params['period'], ['class' => 'form-control form-control-sm', 'min' => 5, 'max' => 50]) ?>
                    </div>
                    <div class="col-md-2 col-6">
                        <label class="form-label small fw-bold text-dark mb-1">StdDev Multiplier</label>
                        <?= Html::input('number', 'multiplier', $params['multiplier'], ['class' => 'form-control form-control-sm', 'min' => 1.0, 'max' => 3.5, 'step' => 0.1]) ?>
                    </div>
                    <div class="col-md-2 col-6">
                        <label class="form-label small fw-bold text-dark mb-1">Min. Confidence</label>
                        <?= Html::dropDownList('minConf', $params['minConf'] ?? 0, [
                            0  => 'Semua',
                            65 => '≥ 65%',
                            75 => '≥ 75% (High)',
                        ], ['class' => 'form-select form-select-sm']) ?>
                    </div>
                    <div class="col-md-3 col-6">
                        <label class="form-label small fw-bold text-dark mb-1">Sektor</label>
                        <?= Html::textInput('sector', $params['sector'], ['class' => 'form-control form-control-sm', 'placeholder' => 'Semua Sektor']) ?>
                    </div>
                    <div class="col-md-3 col-12">
                        <?= Html::submitButton(\app\helpers\SvgHelper::icon('arrow-repeat') . ' Terapkan Parameter', ['class' => 'btn btn-primary btn-sm w-100 shadow-sm']) ?>
                    </div>
                </div>
            </div>
        <?= Html::endForm() ?>
    </div>
</div>

<!-- 4. Tabel Hasil Scanner Unified -->
<div class="table-card-unified">
    <div class="table-card-header">
        <div>
            <h5 class="mb-0">
                <?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-1']) ?> Daftar Sinyal Bollinger Bands
            </h5>
            <small class="text-muted">Menampilkan <?= count($results) ?> saham teranalisis</small>
        </div>
        <div class="small text-muted">
            Parameter: <strong><?= $useLearned ? 'Adaptif Per Saham & TF' : ('Period ' . (int) $params['period'] . ', Multiplier ' . number_format((float) $params['multiplier'], 1)) ?></strong>
            &bull; Engine: <strong>Liquidity Sweep, Fib &amp; TP Learning</strong>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-unified table-hover align-middle mb-0">
            <thead class="table-light text-muted small text-uppercase">
                <tr>
                    <th class="ps-3">Saham</th>
                    <th>Harga Saat Ini</th>
                    <th>Bollinger &amp; Trend</th>
                    <th>%B &amp; BandWidth</th>
                    <th>Setup, Sinyal &amp; Learning</th>
                    <th>Confluence &amp; Sweep</th>
                    <th>Entry &amp; SL</th>
                    <th>Target TP1 / TP2 / TP3</th>
                    <th>R:R &amp; Conf</th>
                    <th>RVOL &amp; RSI</th>
                    <th class="pe-3 text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($results)): ?>
                    <tr>
                        <td colspan="11" class="text-center py-5 text-muted">
                            <?= \app\helpers\SvgHelper::icon('inbox', ['class' => 'fs-1 d-block mb-2 text-secondary opacity-50']) ?>
                            Tidak ada saham yang memenuhi kriteria filter saat ini. Cobalah ganti preset atau reset filter.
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
                            <td class="ps-3">
                                <div class="d-flex align-items-center gap-1">
                                    <strong><?= Html::encode($r['symbol']) ?></strong>
                                    <?php if (!empty($r['exchange'])): ?>
                                        <span class="badge bg-light text-secondary border" style="font-size: 0.65rem;"><?= Html::encode($r['exchange']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted small text-truncate" style="max-width: 130px;" title="<?= Html::encode($r['name']) ?>">
                                    <?= Html::encode($r['name']) ?>
                                </div>
                            </td>

                            <td>
                                <div class="fw-bold text-dark">
                                    <?= Yii::$app->formatter->asCurrency($r['price']) ?>
                                </div>
                                <small class="<?= ($r['price_change_pct'] ?? 0) >= 0 ? 'text-success' : 'text-danger' ?>">
                                    <?= ($r['price_change_pct'] ?? 0) >= 0 ? '+' : '' ?><?= $r['price_change_pct'] ?>%
                                </small>
                            </td>

                            <td>
                                <div class="small">
                                    <span class="text-danger" title="Upper Band">U: <?= Yii::$app->formatter->asCurrency($r['upper_band']) ?></span><br>
                                    <span class="text-muted" title="Middle Band (SMA)">M: <?= Yii::$app->formatter->asCurrency($r['middle_band']) ?></span><br>
                                    <span class="text-success" title="Lower Band">L: <?= Yii::$app->formatter->asCurrency($r['lower_band']) ?></span>
                                </div>
                                <div class="d-flex gap-1 mt-1">
                                    <span class="badge <?= !empty($r['is_above_ema20']) ? 'bg-success-subtle text-success border border-success' : 'bg-secondary-subtle text-secondary border' ?> py-0" style="font-size:0.62rem;">EMA20 <?= !empty($r['is_above_ema20']) ? '▲' : '▼' ?></span>
                                    <span class="badge <?= !empty($r['is_above_ma50']) ? 'bg-success-subtle text-success border border-success' : 'bg-secondary-subtle text-secondary border' ?> py-0" style="font-size:0.62rem;">MA50 <?= !empty($r['is_above_ma50']) ? '▲' : '▼' ?></span>
                                </div>
                            </td>

                            <td>
                                <div>
                                    <span class="badge bg-light text-dark border" style="font-size: 0.7rem;" title="%B: Posisi harga relatif terhadap Upper &amp; Lower Band">
                                        %B: <?= $r['percent_b'] ?>
                                    </span>
                                </div>
                                <div class="mt-1">
                                    <?php if (!empty($r['is_squeeze'])): ?>
                                        <span class="badge bg-primary text-white" style="font-size: 0.65rem;" title="BandWidth Sempit (Fase Squeeze)">
                                            Squeeze <?= $r['bandwidth'] ?>%
                                        </span>
                                    <?php else: ?>
                                        <small class="text-muted">BW: <?= $r['bandwidth'] ?>%</small>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td>
                                <div class="d-flex flex-wrap gap-1 align-items-center">
                                    <span class="badge bg-<?= $actBadge ?> fs-7">
                                        <?= Html::encode($r['action']) ?>
                                    </span>
                                    <?php if (!empty($r['used_learned'])): ?>
                                        <span class="badge bg-warning text-dark" style="font-size: 0.62rem;" title="Memakai parameter BB optimal terpelajari">
                                            ✨ BB(<?= (int) $r['period'] ?>,<?= number_format((float) $r['multiplier'], 1) ?>)
                                        </span>
                                    <?php elseif ($learnedRow !== null): ?>
                                        <span class="badge bg-light text-primary border" style="font-size: 0.62rem;" title="Setup terbaik hasil learning: BB(<?= (int) $learnedRow['bb_period'] ?>, <?= number_format((float) $learnedRow['bb_multiplier'], 1) ?>), Net <?= ($learnedRow['combined_net_return'] >= 0 ? '+' : '') . number_format((float) $learnedRow['combined_net_return'], 1) ?>%">
                                            Best: BB(<?= (int) $learnedRow['bb_period'] ?>,<?= number_format((float) $learnedRow['bb_multiplier'], 1) ?>)
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="small text-muted mt-1" style="max-width: 175px;">
                                    <?= Html::encode($r['strategy_name']) ?>
                                </div>
                            </td>

                            <!-- Confluence & Sweep -->
                            <td>
                                <div class="d-flex flex-column gap-1 align-items-start">
                                    <?php if (!empty($r['is_quick_rebound'])): ?>
                                        <span class="badge bg-warning text-dark border border-warning" style="font-size: 0.65rem;" title="Quick +3% Candidate (Skor: <?= $r['quick_rebound_score'] ?? 0 ?>%)">
                                            ⚡ QUICK +3% (<?= $r['quick_rebound_score'] ?? 0 ?>%)
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($sweepScore > 0 || $sweepBadge !== null): ?>
                                        <span class="badge bg-<?= $sweepBadge['class'] ?? 'secondary' ?>" style="font-size: 0.7rem;" title="<?= Html::encode($sweepBadge['desc'] ?? '') ?>">
                                            Sweep <?= $sweepScore ?>/100
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($r['is_golden_pocket'])): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning" style="font-size: 0.65rem;">
                                            🎯 Fib 50–61.8%
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($r['candle_pattern'])): ?>
                                        <span class="badge <?= ($r['candle_signal'] ?? '') === 'BULLISH' ? 'bg-success-subtle text-success border border-success' : 'bg-danger-subtle text-danger border border-danger' ?>" style="font-size: 0.65rem;">
                                            <?= Html::encode($r['candle_pattern']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td>
                                <div class="fw-semibold text-primary">
                                    <?= Yii::$app->formatter->asCurrency($r['entry_price']) ?>
                                </div>
                                <div class="text-danger small">
                                    SL: <?= Yii::$app->formatter->asCurrency($r['stop_loss']) ?>
                                    <span class="text-muted">(-<?= $r['stop_loss_pct'] ?>%)</span>
                                </div>
                            </td>

                            <td>
                                <div class="text-success fw-semibold small">
                                    <span class="badge bg-success text-white py-0 me-1" style="font-size: 0.62rem;">TP1</span>
                                    <?= Yii::$app->formatter->asCurrency($r['target_1']) ?> (+<?= $r['target_1_pct'] ?>%)
                                </div>
                                <div class="text-primary small">
                                    <span class="badge bg-primary-subtle text-primary border py-0 me-1" style="font-size: 0.60rem;">TP2</span>
                                    <?= Yii::$app->formatter->asCurrency($r['target_2']) ?> (+<?= $r['target_2_pct'] ?>%)
                                </div>
                                <?php if (!empty($r['target_3'])): ?>
                                <div class="text-muted small" style="font-size: 0.72rem;">
                                    <span class="badge bg-warning-subtle text-dark border py-0 me-1" style="font-size: 0.60rem;">TP3</span>
                                    <?= Yii::$app->formatter->asCurrency($r['target_3']) ?> (+<?= $r['target_3_pct'] ?? 0 ?>%)
                                </div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="badge bg-<?= ($r['rr_ratio'] >= 2.0) ? 'success' : (($r['rr_ratio'] >= 1.5) ? 'primary' : 'secondary') ?> fs-7">
                                    <?= $r['rr_ratio'] ?>x
                                </span>
                                <div class="mt-1">
                                    <span class="badge bg-<?= $confColor ?>" style="font-size: 0.68rem;">
                                        <?= $conf ?>%
                                    </span>
                                </div>
                            </td>

                            <td>
                                <div class="small">
                                    <span class="<?= ($r['rvol'] >= 1.5) ? 'text-success fw-bold' : 'text-muted' ?>" title="RVOL terhadap SMA 20">
                                        <?= $r['rvol'] ?>x Vol
                                    </span>
                                </div>
                                <div class="small">
                                    <span class="badge bg-purple text-white" style="font-size: 0.65rem; background-color: #6f42c1;" title="RSI 14">
                                        RSI <?= $r['rsi'] ?>
                                    </span>
                                </div>
                            </td>

                            <td class="pe-3 text-end">
                                <?= Html::a(
                                    \app\helpers\SvgHelper::icon('box-arrow-up-right') . ' Plan &amp; Chart',
                                    ['/bollinger-band/detail', 'symbol' => $r['symbol'], 'timeframe' => $params['timeframe']],
                                    ['class' => 'btn btn-sm btn-outline-primary shadow-none py-1 px-2 text-nowrap']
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
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="tvModalLabel">
                    <?= \app\helpers\SvgHelper::icon('tv') ?> Copy Simbol untuk TradingView
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">
                    Salin daftar simbol di bawah ini untuk dimasukkan langsung ke Watchlist TradingView Anda:
                </p>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark">Format Simbol dengan Bursa (NASDAQ:NVDA, ...)</label>
                    <textarea id="tvSymbolsArea" class="form-control form-control-sm" rows="4" readonly><?= Html::encode($tvSymbolsStr) ?></textarea>
                </div>
                <div>
                    <label class="form-label small fw-bold text-dark">Format Simbol Standar (NVDA, AMZN, ...)</label>
                    <textarea id="plainSymbolsArea" class="form-control form-control-sm" rows="3" readonly><?= Html::encode($symbolsStr) ?></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
                <button type="button" class="btn btn-sm btn-primary" onclick="navigator.clipboard.writeText(document.getElementById('tvSymbolsArea').value); alert('Simbol berhasil disalin ke clipboard!');">
                    <?= \app\helpers\SvgHelper::icon('clipboard') ?> Salin Simbol TradingView
                </button>
            </div>
        </div>
    </div>
</div>
