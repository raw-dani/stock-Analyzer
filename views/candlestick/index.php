<?php

/** @var yii\web\View $this */
/** @var array $results */
/** @var array $params */
/** @var array $stats */
/** @var bool $fromCache */
/** @var bool $useLearned */
/** @var array $learnedMap */
/** @var array $symbols */
/** @var array $tvSymbols */
/** @var array $timeframes */
/** @var array $patterns */
/** @var array $sectors */

use yii\bootstrap5\Html;
use yii\helpers\Url;

$this->title = 'Scanner Pola Candlestick & Konfirmasi Volume';
$this->params['breadcrumbs'][] = 'Candlestick Scanner';

$symbolsStr = implode(', ', $symbols);
$tvSymbolsStr = implode(', ', $tvSymbols);
$learnedCount = count($learnedMap ?? []);

$currentGet = Yii::$app->request->get();
$filterWith = fn(array $overrides) => Url::to(array_merge(['/candlestick/index'], $currentGet, $overrides));

$badgeAction = [
    'STRONG_BUY' => 'success',
    'BUY' => 'success',
    'WATCH' => 'warning text-dark',
    'SELL' => 'danger',
    'STRONG_SELL' => 'danger',
];
?>

<!-- Hero Header -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
            <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 780px;">
                <div class="app-hero-icon text-primary bg-primary bg-opacity-10 flex-shrink-0">
                    <?= \app\helpers\SvgHelper::icon('bar-chart-steps') ?>
                </div>
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <h1 class="app-hero-title mb-0">
                            <?= Html::encode($this->title) ?>
                        </h1>
                        <?php if ($learnedCount > 0): ?>
                            <span class="badge badge-readable" style="background: linear-gradient(90deg, #4f46e5, #0891b2); color: #fff;">
                                ✨ <?= $learnedCount ?> Emiten Terpelajari
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                        Analisa pola potensial (<strong>Hammer, Shakeout, Engulfing, Doji, Marubozu</strong>) + <strong>Adaptive Parameter Learning &amp; Kalibrasi TP1/TP2/TP3 MFE Empiris</strong>.
                    </p>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                <div class="btn-group-tf btn-group btn-group-sm p-1 bg-light rounded-pill border shadow-sm flex-wrap" id="tf-button-group" role="group" aria-label="Timeframe Selector">
                    <?php foreach ($timeframes as $tfKey => $tfLabel): ?>
                        <?= Html::a(
                            Html::encode($tfLabel),
                            $filterWith(['timeframe' => $tfKey]),
                            ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ((int) $params['timeframe'] === (int) $tfKey ? 'active' : '')]
                        ) ?>
                    <?php endforeach; ?>
                </div>
                <span class="badge bg-dark px-3 py-2 badge-readable shadow-sm rounded-pill">
                    TF: <?= Html::encode($timeframes[$params['timeframe']] ?? '1D') ?>
                </span>
            </div>
        </div>
    </div>
</div>

<?= $this->render('//layouts/_sync_status_badge', [
    'fromCache' => $fromCache ?? false,
    'timeframe' => (int) ($params['timeframe'] ?? 24),
]) ?>

<!-- Interactive KPI Metric Summary Cards -->
<div class="row app-grid-wide mb-4">
    <!-- Card 1: Total Pola -->
    <div class="col-6 col-md-4 col-xl-2">
        <a href="<?= Url::to(['/candlestick/index', 'timeframe' => $params['timeframe']]) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= (empty($params['action']) || $params['action'] === 'all') && empty($params['volume_filter']) && empty($params['pattern']) ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label mb-2">Total Saham</div>
                    <div class="kpi-value text-primary app-num"><?= number_format((int) ($stats['total'] ?? 0)) ?></div>
                </div>
                <div class="app-micro-note fw-semibold">
                    <?= \app\helpers\SvgHelper::icon('arrow-counterclockwise', ['class' => 'me-1']) ?> Reset filter
                </div>
            </div>
        </a>
    </div>

    <!-- Card 2: Sinyal Beli (Buy Setups) -->
    <div class="col-6 col-md-4 col-xl-2">
        <a href="<?= $filterWith(['action' => 'buy_only', 'preset' => '']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-emerald <?= ($params['action'] === 'buy_only') ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-success mb-2">Waktu Beli (Buys)</div>
                    <div class="kpi-value text-success app-num"><?= number_format((int) ($stats['buyCount'] ?? 0)) ?></div>
                </div>
                <div class="app-micro-note text-success fw-semibold">
                    <?= \app\helpers\SvgHelper::icon('cart-check', ['class' => 'me-1']) ?> Reversal &amp; Breakout
                </div>
            </div>
        </a>
    </div>

    <!-- Card 3: Volume Surge -->
    <div class="col-6 col-md-4 col-xl-2">
        <a href="<?= $filterWith(['volume_filter' => 'surge_only', 'preset' => '']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-cyan <?= ($params['volume_filter'] === 'surge_only') ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-cyan mb-2">Volume Surge</div>
                    <div class="kpi-value text-cyan app-num" style="color: #0e7490;"><?= number_format((int) ($stats['surgeCount'] ?? 0)) ?></div>
                </div>
                <div class="app-micro-note text-cyan fw-semibold" style="color: #0e7490;">
                    <?= \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'me-1']) ?> RVOL &ge; 2.0x
                </div>
            </div>
        </a>
    </div>

    <!-- Card 4: Volume Mendukung Kenaikan -->
    <div class="col-6 col-md-4 col-xl-2">
        <a href="<?= $filterWith(['volume_filter' => 'supportive_only', 'preset' => '']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= ($params['volume_filter'] === 'supportive_only') ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-primary mb-2">Volume Mendukung</div>
                    <div class="kpi-value text-primary app-num"><?= number_format((int) ($stats['supportiveCount'] ?? 0)) ?></div>
                </div>
                <div class="app-micro-note fw-semibold">
                    <?= \app\helpers\SvgHelper::icon('check2-circle', ['class' => 'me-1']) ?> Akumulasi Positif
                </div>
            </div>
        </a>
    </div>

    <!-- Card 5: Hammer / Pin Reversal -->
    <div class="col-6 col-md-4 col-xl-2">
        <a href="<?= $filterWith(['pattern' => 'HAMMER', 'preset' => '']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-amber <?= ($params['pattern'] === 'HAMMER') ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-warning-emphasis mb-2">Hammer 🔨</div>
                    <div class="kpi-value text-warning-emphasis app-num"><?= number_format((int) ($stats['hammerCount'] ?? 0)) ?></div>
                </div>
                <div class="app-micro-note text-warning-emphasis fw-semibold">
                    <?= \app\helpers\SvgHelper::icon('shield-check', ['class' => 'me-1']) ?> Reversal at Dip
                </div>
            </div>
        </a>
    </div>

    <!-- Card 6: Alert Jual (Sell Signals) -->
    <div class="col-6 col-md-4 col-xl-2">
        <a href="<?= $filterWith(['action' => 'sell_only', 'preset' => '']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-rose <?= ($params['action'] === 'sell_only') ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-danger mb-2">Alert Jual ⭐/🔴</div>
                    <div class="kpi-value text-danger app-num"><?= number_format((int) ($stats['sellCount'] ?? 0)) ?></div>
                </div>
                <div class="app-micro-note text-danger fw-semibold">
                    <?= \app\helpers\SvgHelper::icon('exclamation-octagon', ['class' => 'me-1']) ?> Exit &amp; Reversal
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Strategy Quick Presets & Filter Form -->
<div class="card border-0 shadow-sm mb-4 filter-card-unified">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="fw-bold text-dark" style="font-size: 0.95rem;">
            <?= \app\helpers\SvgHelper::icon('funnel', ['class' => 'text-primary me-1']) ?> Parameter Filter Candlestick &amp; Volume
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-secondary dropdown-toggle shadow-sm px-3" type="button" data-bs-toggle="dropdown" id="btn-copy-dropdown">
                    <?= \app\helpers\SvgHelper::icon('clipboard') ?> Salin Simbol (<?= count($symbols) ?>)
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                    <li>
                        <button class="dropdown-item" type="button" onclick="copyToClipboard('<?= Html::encode($tvSymbolsStr) ?>', 'TradingView')">
                            <?= \app\helpers\SvgHelper::icon('tv', ['class' => 'me-1 text-primary']) ?> Format TradingView (<?= count($tvSymbols) ?>)
                        </button>
                    </li>
                    <li>
                        <button class="dropdown-item" type="button" onclick="copyToClipboard('<?= Html::encode($symbolsStr) ?>', 'Biasa')">
                            <?= \app\helpers\SvgHelper::icon('card-text', ['class' => 'me-1 text-success']) ?> Format Simbol Biasa (<?= count($symbols) ?>)
                        </button>
                    </li>
                </ul>
            </div>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('download') . ' CSV',
                Url::to(array_merge(['/candlestick/export'], $currentGet)),
                ['class' => 'btn btn-sm btn-outline-success shadow-sm px-3 fw-semibold', 'id' => 'btn-export-csv']
            ) ?>
        </div>
    </div>

    <!-- Quick Presets Pills -->
    <div class="bg-light border-bottom d-flex flex-wrap align-items-center preset-pills-bar app-preset-bar">
        <span class="preset-pills-title me-1">
            <?= \app\helpers\SvgHelper::icon('lightning-fill', ['class' => 'text-warning me-1']) ?> Presets:
        </span>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('grid-fill') . ' Semua Sinyal',
            $filterWith(['preset' => '', 'pattern' => 'all', 'volume_filter' => 'all', 'action' => 'all']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . (empty($params['preset']) && $params['pattern'] === 'all' && $params['volume_filter'] === 'all' && $params['action'] === 'all' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '🔨 Hammer Buy',
            $filterWith(['preset' => 'buy_hammer']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['preset'] === 'buy_hammer' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'text-warning']) . ' Shakeout Low (' . ($stats['shakeoutCount'] ?? 0) . ')',
            $filterWith(['preset' => 'shakeout_low', 'pattern' => 'SHAKEOUT_LOW']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['preset'] === 'shakeout_low' || $params['pattern'] === 'SHAKEOUT_LOW' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '🟢 Bullish Engulfing',
            $filterWith(['preset' => 'buy_engulfing']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['preset'] === 'buy_engulfing' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '⚡ Marubozu Momentum',
            $filterWith(['preset' => 'momentum_marubozu']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['preset'] === 'momentum_marubozu' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '🚀 Volume Surge',
            $filterWith(['preset' => 'volume_surge']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['preset'] === 'volume_surge' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '✅ Volume Mendukung',
            $filterWith(['preset' => 'supportive_vol']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['preset'] === 'supportive_vol' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '⚡ Quick +3% (' . ($stats['quickReboundCount'] ?? 0) . ')',
            $filterWith(['preset' => 'quick_3pct']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['preset'] === 'quick_3pct' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '✝️ Doji Watch',
            $filterWith(['preset' => 'doji_watch']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['preset'] === 'doji_watch' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '🔻 Alert Jual / Exit',
            $filterWith(['preset' => 'sell_alerts']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['preset'] === 'sell_alerts' ? 'active' : '')]
        ) ?>
    </div>

    <!-- Form Filter & Pencarian Lengkap -->
    <div class="card-body p-3 p-md-4 filter-card-body">
        <?= Html::beginForm(['/candlestick/index'], 'get', ['id' => 'candlestick-filter-form']) ?>
            <?= Html::hiddenInput('timeframe', $params['timeframe']) ?>
            <div class="row app-grid-wide align-items-end">
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Cari Simbol Ticker</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><?= \app\helpers\SvgHelper::icon('search') ?></span>
                        <?= Html::textInput('symbol', $params['symbol'], [
                            'class' => 'form-control',
                            'placeholder' => 'Misal: AAPL, NVDA...',
                            'id' => 'input-search-symbol'
                        ]) ?>
                    </div>
                </div>

                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Pola Candlestick</label>
                    <?= Html::dropDownList('pattern', $params['pattern'], array_merge(['all' => '— Semua Pola —'], $patterns), [
                        'class' => 'form-select form-select-sm',
                        'id' => 'select-pattern'
                    ]) ?>
                </div>

                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Konfirmasi Volume</label>
                    <?= Html::dropDownList('volume_filter', $params['volume_filter'], [
                        'all' => '— Semua Kondisi Volume —',
                        'supportive_only' => '✅ Mendukung Kenaikan Saham',
                        'surge_only' => '🚀 Lonjakan Volume Surge (RVOL ≥ 2.0x)',
                    ], [
                        'class' => 'form-select form-select-sm',
                        'id' => 'select-volume-filter'
                    ]) ?>
                </div>

                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Sinyal / Aksi</label>
                    <?= Html::dropDownList('action', $params['action'], [
                        'all' => '— Semua Sinyal Aksi —',
                        'buy_only' => '🛒 Waktu Beli (BUY / Strong Buy)',
                        'sell_only' => '🔻 Waktu Jual (SELL / Exit)',
                        'watch_only' => '👁️ Pantau (WATCH / Doji)',
                    ], [
                        'class' => 'form-select form-select-sm',
                        'id' => 'select-action-filter'
                    ]) ?>
                </div>

                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Sektor</label>
                    <?= Html::dropDownList('sector', $params['sector'], array_merge(['' => '— Semua Sektor —'], array_combine($sectors, $sectors)), [
                        'class' => 'form-select form-select-sm',
                        'id' => 'select-sector-filter'
                    ]) ?>
                </div>

                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Urutkan</label>
                    <?= Html::dropDownList('sort', $params['sort'], [
                        'confidence_desc' => 'Keyakinan Tertinggi',
                        'quick_score' => 'Quick Rebound Score',
                        'rvol_desc' => 'Volume Tertinggi (RVOL)',
                        'change_desc' => 'Perubahan % Tertinggi',
                        'change_asc' => 'Perubahan % Terendah',
                        'rr_desc' => 'R:R Ratio Terbaik',
                        'symbol_asc' => 'Simbol A-Z',
                    ], [
                        'class' => 'form-select form-select-sm',
                        'id' => 'select-sort-filter'
                    ]) ?>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-4 pt-3 border-top">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="useLearnedSwitch"
                               name="useLearned" value="1" <?= !empty($useLearned) ? 'checked' : '' ?>
                               onchange="this.form.submit()">
                        <label class="form-check-label" for="useLearnedSwitch">
                            ✨ Pakai Setup Candlestick &amp; Kalibrasi TP Optimal Terpelajari (Per-Saham)
                            <?php if ($learnedCount > 0): ?>
                                <span class="badge bg-success ms-1 badge-readable"><?= $learnedCount ?> profil siap</span>
                            <?php else: ?>
                                <span class="badge bg-secondary ms-1 badge-readable">Belum ada profil tersimpan</span>
                            <?php endif; ?>
                        </label>
                    </div>
                    <span class="app-micro-note">Quick Rebound +3% aktif: <strong class="text-dark app-num"><?= (int) ($stats['quickReboundCount'] ?? 0) ?></strong> saham</span>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= Url::to(['/candlestick/index', 'timeframe' => $params['timeframe']]) ?>" class="btn btn-sm btn-outline-secondary px-3" title="Reset Filter" id="btn-reset-filter">
                        <?= \app\helpers\SvgHelper::icon('arrow-counterclockwise') ?> Reset
                    </a>
                    <button type="submit" class="btn btn-sm btn-primary shadow-sm px-4 fw-semibold" id="btn-submit-filter">
                        <?= \app\helpers\SvgHelper::icon('funnel-fill') ?> Terapkan Filter
                    </button>
                </div>
            </div>
        <?= Html::endForm() ?>
    </div>
</div>

<!-- Scanner Results Table -->
<div class="table-card-unified">
    <div class="table-card-header px-3 px-md-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h5 class="mb-1 fw-bold text-dark d-flex align-items-center gap-2 flex-wrap">
                <span><?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-1']) ?> Hasil Analisa Pola &amp; Sinyal Trading</span>
                <span class="badge bg-secondary badge-readable"><?= count($results) ?> Saham</span>
            </h5>
            <div class="app-micro-note">
                Peringkat diurutkan berdasarkan parameter pencarian aktif. Klik pada baris saham untuk membuka chart interaktif &amp; kalkulator trading plan.
            </div>
        </div>
        <div class="badge bg-light text-dark border badge-readable">
            Mode TF: <strong><?= Html::encode($timeframes[$params['timeframe']] ?? '1D') ?></strong>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-unified table-hover align-middle mb-0" id="candlestick-results-table">
            <thead>
                <tr>
                    <th style="min-width: 175px;">Saham &amp; Sektor</th>
                    <th style="min-width: 245px;">Pola Candlestick</th>
                    <th style="min-width: 155px;">Sinyal / Aksi</th>
                    <th style="min-width: 130px;">Harga Terakhir</th>
                    <th style="min-width: 225px;">Konfirmasi Volume</th>
                    <th style="min-width: 235px;">Rencana Trading (Entry &bull; SL &bull; TP1)</th>
                    <th style="min-width: 155px;">Skor Keyakinan</th>
                    <th class="text-center" style="min-width: 140px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($results)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-5">
                            <?= \app\helpers\SvgHelper::icon('search', ['class' => 'fs-1 d-block mb-2 text-secondary mx-auto']) ?>
                            <strong class="d-block fs-6 text-dark mb-1">Tidak ditemukan pola candlestick yang cocok dengan filter saat ini.</strong>
                            <p class="app-micro-note mb-3">Coba ganti pilihan pola, pilih time frame lain (1D, 4H, 2H, 1H), atau reset filter.</p>
                            <a href="<?= Url::to(['/candlestick/index', 'timeframe' => $params['timeframe']]) ?>" class="btn btn-sm btn-outline-primary px-3">
                                <?= \app\helpers\SvgHelper::icon('arrow-counterclockwise') ?> Reset Semua Filter
                            </a>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($results as $r): ?>
                        <?php
                        $sid = (int) ($r['stock_id'] ?? 0);
                        $learnedProf = $learnedMap[$sid] ?? null;
                        $action = $r['action'];
                        $actionBadge = $badgeAction[$action] ?? 'secondary';
                        $volSupports = $r['volume_supports_bullish'];
                        $tp3Val = (float) ($r['target_3'] ?? round((float) $r['target_2'] * 1.04, 2));
                        ?>
                        <tr>
                            <!-- 1. Saham & Sektor -->
                            <td>
                                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                    <a href="<?= Url::to(['/candlestick/detail', 'symbol' => $r['symbol'], 'timeframe' => $params['timeframe']]) ?>" class="fw-bold text-primary text-decoration-none fs-6">
                                        <?= Html::encode($r['symbol']) ?>
                                    </a>
                                    <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($r['exchange']) ?></span>
                                    <?php if (!empty($r['is_fallback_daily'])): ?>
                                        <span class="badge bg-warning text-dark badge-readable" title="Data intraday belum tersedia, analisis menggunakan data daily fallback">1D fallback</span>
                                    <?php endif; ?>
                                </div>
                                <div class="fw-semibold text-dark text-truncate" style="font-size: 0.875rem; max-width: 160px;" title="<?= Html::encode($r['name']) ?>">
                                    <?= Html::encode($r['name']) ?>
                                </div>
                                <div class="app-micro-note">
                                    <?= Html::encode($r['sector']) ?>
                                </div>
                            </td>

                            <!-- 2. Pola Candlestick & Status Konfirmasi -->
                            <td>
                                <div class="d-flex align-items-center gap-1 mb-2 flex-wrap">
                                    <span class="badge bg-<?= $r['pattern_badge'] ?> candlestick-badge badge-readable shadow-sm">
                                        <?= $r['pattern_icon'] ?> <?= Html::encode($r['pattern_name']) ?>
                                    </span>
                                    <?php if (!empty($r['used_learned'])): ?>
                                        <span class="badge badge-readable" style="background: linear-gradient(90deg, #4f46e5, #0891b2); color: #fff;">
                                            ✨ Learned
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($r['is_quick_rebound'])): ?>
                                        <span class="badge bg-primary badge-readable">⚡ Quick +3%</span>
                                    <?php endif; ?>
                                    <?php if (!empty($r['confirmation_status']) && $r['confirmation_status'] === 'CONFIRMED'): ?>
                                        <span class="badge bg-success text-white badge-readable" title="Candle konfirmasi berikutnya berhasil ditutup valid">
                                            ✓ Confirmed
                                        </span>
                                    <?php elseif (!empty($r['confirmation_status']) && $r['confirmation_status'] === 'EARLY'): ?>
                                        <span class="badge bg-info text-dark badge-readable" title="Pola baru terbentuk pada bar terakhir, tunggu konfirmasi candle berikutnya">
                                            ⚡ Early Detection
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($r['bar_offset'] > 0): ?>
                                        <span class="badge bg-light text-dark border badge-readable">
                                            <?= $r['bar_offset'] ?> bar lalu
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="fw-semibold text-dark app-micro-note mb-1">
                                    <?= Html::encode($r['pattern_subtype']) ?>
                                </div>
                                <?php if (is_array($learnedProf) && empty($r['used_learned'])): ?>
                                    <div class="text-primary fw-semibold app-micro-note">
                                        Best: <?= Html::encode((string) ($learnedProf['pattern_group'] ?? 'all_bull')) ?> (S&ge;<?= (int) ($learnedProf['min_score'] ?? 65) ?> &bull; Pasti <?= number_format((float) ($learnedProf['certainty_score'] ?? 0), 0) ?>%)
                                    </div>
                                <?php elseif (!empty($r['location_context']['label'])): ?>
                                    <div class="text-primary fw-semibold app-micro-note mt-1" title="<?= Html::encode($r['location_context']['proximity'] ?? '') ?>">
                                        <?= Html::encode($r['location_context']['label']) ?>
                                    </div>
                                <?php endif; ?>
                                <div class="app-micro-note app-num mt-1">
                                    <?= \app\helpers\SvgHelper::icon('clock') ?> <?= Html::encode($r['bar_date']) ?>
                                </div>
                            </td>

                            <!-- 3. Sinyal / Waktu Aksi -->
                            <td>
                                <span class="badge bg-<?= $actionBadge ?> shadow-sm badge-readable mb-2 d-inline-block">
                                    <?php if (str_contains($action, 'BUY')): ?>
                                        <?= \app\helpers\SvgHelper::icon('check2-circle', ['class' => 'me-1']) ?>
                                    <?php elseif (str_contains($action, 'SELL')): ?>
                                        <?= \app\helpers\SvgHelper::icon('exclamation-triangle', ['class' => 'me-1']) ?>
                                    <?php else: ?>
                                        <?= \app\helpers\SvgHelper::icon('eye', ['class' => 'me-1']) ?>
                                    <?php endif; ?>
                                    <?= Html::encode($action) ?>
                                </span>
                                <div class="app-micro-note">
                                    <?php if (str_contains($action, 'BUY')): ?>
                                        <span class="text-success fw-semibold">Waktu Beli Tepat</span>
                                    <?php elseif (str_contains($action, 'SELL')): ?>
                                        <span class="text-danger fw-semibold">Waktu Jual / Exit</span>
                                    <?php else: ?>
                                        <span class="text-warning-emphasis fw-semibold">Pantau Breakout</span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- 4. Harga Terakhir & Chg % -->
                            <td class="app-num">
                                <div class="fw-bold text-dark fs-6 mb-1">
                                    $<?= number_format((float) $r['last_price'], 2) ?>
                                </div>
                                <?php if ($r['price_change_pct'] >= 0): ?>
                                    <span class="badge bg-success-subtle text-success border border-success badge-readable">
                                        <?= \app\helpers\SvgHelper::icon('arrow-up-short') ?> +<?= number_format((float) $r['price_change_pct'], 2) ?>%
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger badge-readable">
                                        <?= \app\helpers\SvgHelper::icon('arrow-down-short') ?> <?= number_format((float) $r['price_change_pct'], 2) ?>%
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- 5. Konfirmasi Volume Kenaikan -->
                            <td>
                                <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                                    <span class="badge <?= $r['volume_badge'] ?> badge-readable app-num">
                                        RVOL: <?= $r['rvol'] ?>x
                                    </span>
                                    <span class="fw-bold text-dark app-micro-note">
                                        <?= Html::encode($r['volume_strength_label']) ?>
                                    </span>
                                </div>
                                <div class="app-micro-note mb-1">
                                    <?php if ($volSupports): ?>
                                        <span class="text-success fw-semibold">
                                            <?= \app\helpers\SvgHelper::icon('check-circle-fill') ?> Mendukung Kenaikan Saham
                                        </span>
                                    <?php else: ?>
                                        <?php if (str_contains($action, 'SELL')): ?>
                                            <span class="text-danger fw-semibold">
                                                <?= \app\helpers\SvgHelper::icon('arrow-down-circle-fill') ?> Tekanan Distribusi Penjualan
                                            </span>
                                        <?php else: ?>
                                            <span class="text-warning-emphasis fw-semibold">
                                                <?= \app\helpers\SvgHelper::icon('exclamation-triangle-fill') ?> Volume Tipis (Waspada Fakeout)
                                            </span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                                <div class="app-micro-note app-num">
                                    Vol: <?= number_format((int) $r['volume']) ?> vs SMA20: <?= number_format((int) $r['volume_sma20']) ?>
                                </div>
                            </td>

                            <!-- 6. Rencana Trading Presisi -->
                            <td class="app-num">
                                <div class="d-flex flex-column gap-1" style="font-size: 0.84rem;">
                                    <div class="d-flex justify-content-between gap-2">
                                        <span style="color: #475569;">Entry:</span>
                                        <span class="fw-bold text-dark">$<?= number_format((float) $r['entry_price'], 2) ?></span>
                                    </div>
                                    <div class="d-flex justify-content-between gap-2">
                                        <span class="text-danger">Stop Loss:</span>
                                        <span class="text-danger fw-semibold">$<?= number_format((float) $r['stop_loss'], 2) ?> (-<?= $r['stop_loss_pct'] ?>%)</span>
                                    </div>
                                    <div class="d-flex justify-content-between gap-2">
                                        <span class="text-success">TP1 / TP2:</span>
                                        <span class="text-success fw-bold">$<?= number_format((float) $r['target_1'], 2) ?> / $<?= number_format((float) $r['target_2'], 2) ?></span>
                                    </div>
                                </div>
                                <div class="mt-2 d-flex justify-content-between align-items-center flex-wrap gap-1">
                                    <span class="badge bg-light text-dark border badge-readable">R:R: <strong><?= $r['rr_ratio'] ?>x</strong></span>
                                    <span class="app-micro-note">TP3: $<?= number_format($tp3Val, 2) ?></span>
                                    <?php if (!empty($r['tp_calibrated'])): ?>
                                        <span class="badge bg-success-subtle text-success border border-success badge-readable">✨ MFE</span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- 7. Skor Keyakinan (7-Component Score Matrix) -->
                            <td class="app-num">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                    <span class="fw-bold fs-6 <?= $r['confidence_score'] >= 80 ? 'text-success' : ($r['confidence_score'] >= 60 ? 'text-primary' : 'text-dark') ?>">
                                        <?= $r['confidence_score'] ?>%
                                    </span>
                                    <span class="badge badge-readable bg-<?= ($r['setup_quality'] ?? '') === 'EXCELLENT' ? 'success' : (($r['setup_quality'] ?? '') === 'STRONG' ? 'primary' : (($r['setup_quality'] ?? '') === 'MODERATE' ? 'warning text-dark' : 'secondary')) ?>">
                                        <?= Html::encode($r['setup_quality'] ?? 'SCORE') ?>
                                    </span>
                                </div>
                                <div class="progress progress-confidence mb-1" title="Pattern: <?= $r['score_matrix']['pattern_quality'] ?? 0 ?> | Volume: <?= $r['score_matrix']['volume'] ?? 0 ?> | Location: <?= $r['score_matrix']['location'] ?? 0 ?> | MTF: <?= $r['score_matrix']['mtf'] ?? 0 ?>">
                                    <div class="progress-bar <?= $r['confidence_score'] >= 80 ? 'bg-success' : ($r['confidence_score'] >= 60 ? 'bg-primary' : 'bg-warning') ?>"
                                         role="progressbar"
                                         style="width: <?= $r['confidence_score'] ?>%;">
                                    </div>
                                </div>
                                <div class="app-micro-note text-truncate mt-1" style="max-width: 145px;" title="<?= Html::encode($r['decision_label'] ?? '') ?>">
                                    <?= Html::encode($r['decision_label'] ?? '') ?>
                                </div>
                            </td>

                            <!-- 8. Aksi -->
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <?= Html::a(
                                        \app\helpers\SvgHelper::icon('graph-up', ['class' => 'me-1']) . ' Detail',
                                        ['/candlestick/detail', 'symbol' => $r['symbol'], 'timeframe' => $params['timeframe']],
                                        ['class' => 'btn btn-sm btn-primary shadow-sm px-3', 'title' => 'Buka Trading Plan & Chart ECharts']
                                    ) ?>
                                    <a href="https://www.tradingview.com/chart/?symbol=<?= !empty($r['exchange']) ? urlencode($r['exchange'] . ':' . $r['symbol']) : urlencode($r['symbol']) ?>"
                                       target="_blank"
                                       class="btn btn-sm btn-outline-secondary px-2"
                                       title="Lihat di TradingView">
                                        <?= \app\helpers\SvgHelper::icon('tv') ?>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Card Edukasi Panduan Pola Candlestick & Volume Konfirmasi -->
<div class="card border-0 shadow-sm bg-light mb-4">
    <div class="card-body p-3 p-md-4">
        <h5 class="fw-bold text-dark mb-3">
            <?= \app\helpers\SvgHelper::icon('book-half', ['class' => 'text-primary me-2']) ?> Panduan Edukasi: Pola Candlestick Potensial &amp; Konfirmasi Volume
        </h5>
        <div class="row app-grid-wide">
            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm bg-white p-3 p-md-4">
                    <h6 class="fw-bold text-success mb-2" style="font-size: 0.96rem;">
                        🔨 Hammer &amp; Inverted Hammer
                    </h6>
                    <p class="mb-2" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                        <strong class="text-dark">Karakteristik:</strong> Body kecil di ujung atas dengan ekor bawah panjang (minimal 2x panjang body) yang terbentuk setelah penurunan harga.
                    </p>
                    <p class="mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                        <strong class="text-dark">Waktu Beli Terbaik:</strong> Saat harga menembus di atas High Hammer dengan stop loss di bawah Low ekor. Volume tinggi mengonfirmasi penyerapan supply institusional.
                    </p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm bg-white p-3 p-md-4">
                    <h6 class="fw-bold text-success mb-2" style="font-size: 0.96rem;">
                        🟢 Bullish Engulfing
                    </h6>
                    <p class="mb-2" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                        <strong class="text-dark">Karakteristik:</strong> Candle hijau besar yang membungkus (engulf) seluruh badan candle merah sebelumnya di area support.
                    </p>
                    <p class="mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                        <strong class="text-dark">Waktu Beli Terbaik:</strong> Entry pada penutupan candle engulfing. Sinyal akumulasi mutlak dengan potensi kenaikan tinggi jika disertai volume di atas rata-rata.
                    </p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm bg-white p-3 p-md-4">
                    <h6 class="fw-bold text-primary mb-2" style="font-size: 0.96rem;">
                        ⚡ Bullish Marubozu (Solid Momentum)
                    </h6>
                    <p class="mb-2" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                        <strong class="text-dark">Karakteristik:</strong> Candle hijau solid pejal tanpa jarum atas/bawah (body &ge; 85% range). Pembeli mendominasi sejak detik awal hingga tutup.
                    </p>
                    <p class="mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                        <strong class="text-dark">Waktu Beli Terbaik:</strong> Momentum breakout murni. Entry langsung atau saat pullback ringan ke separuh body Marubozu.
                    </p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm bg-white p-3 p-md-4">
                    <h6 class="fw-bold text-warning-emphasis mb-2" style="font-size: 0.96rem;">
                        ✝️ Doji (Titik Balik Reversal)
                    </h6>
                    <p class="mb-2" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                        <strong class="text-dark">Karakteristik:</strong> Body sangat tipis/garis (open &asymp; close). Menggambarkan keseimbangan kekuatan atau keraguan pasar (indecision).
                    </p>
                    <p class="mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                        <strong class="text-dark">Strategi:</strong> Waktu pantau (wait &amp; see). Masuk posisi saat candle berikutnya berhasil breakout di atas High Doji dengan lonjakan volume.
                    </p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm bg-white p-3 p-md-4">
                    <h6 class="fw-bold text-danger mb-2" style="font-size: 0.96rem;">
                        ⭐ Shooting Star &amp; Bearish Engulfing
                    </h6>
                    <p class="mb-2" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                        <strong class="text-dark">Karakteristik:</strong> Ekor atas panjang atau candle merah menelan candle hijau di puncak tren naik (resistance area).
                    </p>
                    <p class="mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                        <strong class="text-dark">Waktu Jual Terbaik:</strong> Segera lakukan Take Profit atau pasang proteksi stop loss ketat sebelum tekanan jual membanting harga lebih dalam.
                    </p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm bg-white p-3 p-md-4">
                    <h6 class="fw-bold text-cyan mb-2" style="font-size: 0.96rem; color: #0e7490;">
                        🚀 Mengapa Konfirmasi Volume Mutlak Diperlukan?
                    </h6>
                    <p class="mb-2" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                        <strong class="text-dark">Bahaya Fakeout / Bull Trap:</strong> Pola bullish yang terbentuk dengan volume rendah (kering) sering kali hanya pantulan semu ritel yang mudah gagal.
                    </p>
                    <p class="mb-0" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                        <strong class="text-dark">Jejak Big Money:</strong> Lonjakan volume (RVOL &ge; 1.5x - 2.0x) membuktikan institusi / paus sedang memborong saham, memberikan jaminan probabilitas kenaikan tertinggi!
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Notifikasi Copy Sukses -->
<div class="modal fade" id="copySuccessModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content text-center p-3">
            <div class="text-success mb-2"><?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'fs-1']) ?></div>
            <h6 class="fw-bold mb-1">Berhasil Disalin!</h6>
            <p class="app-micro-note mb-0" id="copyModalMessage">Daftar simbol telah disalin ke clipboard.</p>
        </div>
    </div>
</div>

<script>
function copyToClipboard(text, format) {
    if (!text) {
        alert('Tidak ada simbol untuk disalin.');
        return;
    }
    navigator.clipboard.writeText(text).then(function () {
        document.getElementById('copyModalMessage').innerText = 'Simbol format ' + format + ' (' + text.split(',').length + ' item) disalin ke clipboard.';
        const modal = new bootstrap.Modal(document.getElementById('copySuccessModal'));
        modal.show();
        setTimeout(() => modal.hide(), 1600);
    }).catch(function (err) {
        alert('Gagal menyalin: ' + err);
    });
}
</script>
