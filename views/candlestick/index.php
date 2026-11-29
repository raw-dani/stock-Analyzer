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

<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="app-hero-icon text-primary bg-primary bg-opacity-10">
                    <?= \app\helpers\SvgHelper::icon('bar-chart-steps') ?>
                </div>
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <h1 class="app-hero-title mb-0">
                            <?= Html::encode($this->title) ?>
                        </h1>
                        <?php if ($learnedCount > 0): ?>
                            <span class="badge" style="background:linear-gradient(90deg,#7c3aed,#2563eb);color:#fff;">
                                ✨ <?= $learnedCount ?> Emiten Terpelajari
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="app-hero-desc mb-0">
                        Analisa pola potensial (<strong>Hammer, Shakeout, Engulfing, Doji, Marubozu</strong>) + <strong>Adaptive Parameter Learning &amp; Kalibrasi TP1/TP2/TP3 MFE Empiris</strong>.
                    </p>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="btn-group-tf btn-group btn-group-sm p-1 bg-light rounded-pill border shadow-sm" id="tf-button-group">
                    <?php foreach ($timeframes as $tfKey => $tfLabel): ?>
                        <?= Html::a(
                            Html::encode($tfLabel),
                            $filterWith(['timeframe' => $tfKey]),
                            ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ((int) $params['timeframe'] === (int) $tfKey ? 'active' : '')]
                        ) ?>
                    <?php endforeach; ?>
                </div>
                <span class="badge bg-dark px-3 py-2 fs-7 shadow-sm rounded-pill">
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
<div class="row g-3 mb-4">
    <!-- Card 1: Total Pola -->
    <div class="col-6 col-lg-2">
        <a href="<?= Url::to(['/candlestick/index', 'timeframe' => $params['timeframe']]) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= (empty($params['action']) || $params['action'] === 'all') && empty($params['volume_filter']) && empty($params['pattern']) ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div>
                    <div class="kpi-card-label">Total Saham</div>
                    <div class="kpi-card-value text-indigo-700"><?= number_format((int) ($stats['total'] ?? 0)) ?></div>
                </div>
                <div class="kpi-card-sub text-muted mt-2">
                    <?= \app\helpers\SvgHelper::icon('arrow-counterclockwise', ['class' => 'me-1']) ?> Reset filter
                </div>
            </div>
        </a>
    </div>

    <!-- Card 2: Sinyal Beli (Buy Setups) -->
    <div class="col-6 col-lg-2">
        <a href="<?= $filterWith(['action' => 'buy_only', 'preset' => '']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-emerald <?= ($params['action'] === 'buy_only') ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div>
                    <div class="kpi-card-label">Waktu Beli (Buys)</div>
                    <div class="kpi-card-value text-emerald-700"><?= number_format((int) ($stats['buyCount'] ?? 0)) ?></div>
                </div>
                <div class="kpi-card-sub text-emerald-600 mt-2">
                    <?= \app\helpers\SvgHelper::icon('cart-check', ['class' => 'me-1']) ?> Reversal &amp; Breakout
                </div>
            </div>
        </a>
    </div>

    <!-- Card 3: Volume Surge -->
    <div class="col-6 col-lg-2">
        <a href="<?= $filterWith(['volume_filter' => 'surge_only', 'preset' => '']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-cyan <?= ($params['volume_filter'] === 'surge_only') ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div>
                    <div class="kpi-card-label">Volume Surge</div>
                    <div class="kpi-card-value text-cyan-700"><?= number_format((int) ($stats['surgeCount'] ?? 0)) ?></div>
                </div>
                <div class="kpi-card-sub text-cyan-600 mt-2">
                    <?= \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'me-1']) ?> RVOL &ge; 2.0x
                </div>
            </div>
        </a>
    </div>

    <!-- Card 4: Volume Mendukung Kenaikan -->
    <div class="col-6 col-lg-2">
        <a href="<?= $filterWith(['volume_filter' => 'supportive_only', 'preset' => '']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= ($params['volume_filter'] === 'supportive_only') ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div>
                    <div class="kpi-card-label">Volume Mendukung</div>
                    <div class="kpi-card-value text-indigo-700"><?= number_format((int) ($stats['supportiveCount'] ?? 0)) ?></div>
                </div>
                <div class="kpi-card-sub text-muted mt-2">
                    <?= \app\helpers\SvgHelper::icon('check2-circle', ['class' => 'me-1']) ?> Akumulasi Positif
                </div>
            </div>
        </a>
    </div>

    <!-- Card 5: Hammer / Pin Reversal -->
    <div class="col-6 col-lg-2">
        <a href="<?= $filterWith(['pattern' => 'HAMMER', 'preset' => '']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-amber <?= ($params['pattern'] === 'HAMMER') ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div>
                    <div class="kpi-card-label">Hammer 🔨</div>
                    <div class="kpi-card-value text-amber-700"><?= number_format((int) ($stats['hammerCount'] ?? 0)) ?></div>
                </div>
                <div class="kpi-card-sub text-amber-600 mt-2">
                    <?= \app\helpers\SvgHelper::icon('shield-check', ['class' => 'me-1']) ?> Reversal at Dip
                </div>
            </div>
        </a>
    </div>

    <!-- Card 6: Alert Jual (Sell Signals) -->
    <div class="col-6 col-lg-2">
        <a href="<?= $filterWith(['action' => 'sell_only', 'preset' => '']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-rose <?= ($params['action'] === 'sell_only') ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div>
                    <div class="kpi-card-label">Alert Jual ⭐/🔴</div>
                    <div class="kpi-card-value text-rose-700"><?= number_format((int) ($stats['sellCount'] ?? 0)) ?></div>
                </div>
                <div class="kpi-card-sub text-rose-600 mt-2">
                    <?= \app\helpers\SvgHelper::icon('exclamation-octagon', ['class' => 'me-1']) ?> Exit &amp; Reversal
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Strategy Quick Presets & Filter Form -->
<div class="card border-0 shadow-sm mb-4 filter-card-unified">
    <div class="card-header bg-white border-bottom py-2 px-3 filter-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="filter-card-title fw-bold text-dark">
            <?= \app\helpers\SvgHelper::icon('funnel', ['class' => 'text-primary me-1']) ?> Parameter Filter Candlestick &amp; Volume
        </div>
        <div class="d-flex align-items-center gap-2">
            <div class="dropdown">
                <button class="btn btn-xs btn-outline-secondary dropdown-toggle shadow-sm py-1 px-2" type="button" data-bs-toggle="dropdown" id="btn-copy-dropdown">
                    <?= \app\helpers\SvgHelper::icon('clipboard') ?> Salin Simbol (<?= count($symbols) ?>)
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm small">
                    <li>
                        <button class="dropdown-item small" type="button" onclick="copyToClipboard('<?= Html::encode($tvSymbolsStr) ?>', 'TradingView')">
                            <?= \app\helpers\SvgHelper::icon('tv', ['class' => 'me-1 text-primary']) ?> Format TradingView (<?= count($tvSymbols) ?>)
                        </button>
                    </li>
                    <li>
                        <button class="dropdown-item small" type="button" onclick="copyToClipboard('<?= Html::encode($symbolsStr) ?>', 'Biasa')">
                            <?= \app\helpers\SvgHelper::icon('card-text', ['class' => 'me-1 text-success']) ?> Format Simbol Biasa (<?= count($symbols) ?>)
                        </button>
                    </li>
                </ul>
            </div>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('download') . ' CSV',
                Url::to(array_merge(['/candlestick/export'], $currentGet)),
                ['class' => 'btn btn-xs btn-outline-success shadow-sm py-1 px-2', 'id' => 'btn-export-csv']
            ) ?>
        </div>
    </div>

    <!-- Quick Presets Pills -->
    <div class="px-3 py-2 bg-light border-bottom d-flex flex-wrap align-items-center gap-2 preset-pills-bar">
        <span class="preset-pills-title text-muted small fw-bold">
            <?= \app\helpers\SvgHelper::icon('lightning-fill', ['class' => 'text-warning me-1']) ?> Presets:
        </span>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('grid-fill') . ' Semua Sinyal',
            $filterWith(['preset' => '', 'pattern' => 'all', 'volume_filter' => 'all', 'action' => 'all']),
            ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . (empty($params['preset']) && $params['pattern'] === 'all' && $params['volume_filter'] === 'all' && $params['action'] === 'all' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '🔨 Hammer Buy',
            $filterWith(['preset' => 'buy_hammer']),
            ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['preset'] === 'buy_hammer' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'text-warning']) . ' Shakeout Low (' . ($stats['shakeoutCount'] ?? 0) . ')',
            $filterWith(['preset' => 'shakeout_low', 'pattern' => 'SHAKEOUT_LOW']),
            ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['preset'] === 'shakeout_low' || $params['pattern'] === 'SHAKEOUT_LOW' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '🟢 Bullish Engulfing',
            $filterWith(['preset' => 'buy_engulfing']),
            ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['preset'] === 'buy_engulfing' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '⚡ Marubozu Momentum',
            $filterWith(['preset' => 'momentum_marubozu']),
            ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['preset'] === 'momentum_marubozu' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '🚀 Volume Surge',
            $filterWith(['preset' => 'volume_surge']),
            ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['preset'] === 'volume_surge' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '✅ Volume Mendukung',
            $filterWith(['preset' => 'supportive_vol']),
            ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['preset'] === 'supportive_vol' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '⚡ Quick +3% (' . ($stats['quickReboundCount'] ?? 0) . ')',
            $filterWith(['preset' => 'quick_3pct']),
            ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['preset'] === 'quick_3pct' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '✝️ Doji Watch',
            $filterWith(['preset' => 'doji_watch']),
            ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['preset'] === 'doji_watch' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            '🔻 Alert Jual / Exit',
            $filterWith(['preset' => 'sell_alerts']),
            ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['preset'] === 'sell_alerts' ? 'active' : '')]
        ) ?>
    </div>

    <!-- Form Filter & Pencarian Lengkap -->
    <div class="filter-card-body">
        <?= Html::beginForm(['/candlestick/index'], 'get', ['id' => 'candlestick-filter-form']) ?>
            <?= Html::hiddenInput('timeframe', $params['timeframe']) ?>
            <div class="row g-3 align-items-end">

            <div class="col-12 col-md-2">
                <label class="form-label small fw-semibold mb-1">Cari Simbol Ticker</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><?= \app\helpers\SvgHelper::icon('search') ?></span>
                    <?= Html::textInput('symbol', $params['symbol'], [
                        'class' => 'form-control',
                        'placeholder' => 'Misal: AAPL, NVDA...',
                        'id' => 'input-search-symbol'
                    ]) ?>
                </div>
            </div>

            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Pola Candlestick</label>
                <?= Html::dropDownList('pattern', $params['pattern'], array_merge(['all' => '— Semua Pola —'], $patterns), [
                    'class' => 'form-select form-select-sm',
                    'id' => 'select-pattern'
                ]) ?>
            </div>

            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Konfirmasi Volume</label>
                <?= Html::dropDownList('volume_filter', $params['volume_filter'], [
                    'all' => '— Semua Kondisi Volume —',
                    'supportive_only' => '✅ Mendukung Kenaikan Saham',
                    'surge_only' => '🚀 Lonjakan Volume Surge (RVOL &ge; 2.0x)',
                ], [
                    'class' => 'form-select form-select-sm',
                    'id' => 'select-volume-filter'
                ]) ?>
            </div>

            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Sinyal / Aksi</label>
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

            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Sektor</label>
                <?= Html::dropDownList('sector', $params['sector'], array_merge(['' => '— Semua Sektor —'], array_combine($sectors, $sectors)), [
                    'class' => 'form-select form-select-sm',
                    'id' => 'select-sector-filter'
                ]) ?>
            </div>

            <div class="col-6 col-md-1">
                <label class="form-label small fw-semibold mb-1">Urutkan</label>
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

            <div class="col-6 col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100 shadow-sm" id="btn-submit-filter">
                    <?= \app\helpers\SvgHelper::icon('funnel-fill') ?>
                </button>
                <a href="<?= Url::to(['/candlestick/index', 'timeframe' => $params['timeframe']]) ?>" class="btn btn-sm btn-outline-secondary" title="Reset Filter" id="btn-reset-filter">
                    <?= \app\helpers\SvgHelper::icon('arrow-counterclockwise') ?>
                </a>
            </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-2 border-top">
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="useLearnedSwitch"
                           name="useLearned" value="1" <?= !empty($useLearned) ? 'checked' : '' ?>
                           onchange="this.form.submit()">
                    <label class="form-check-label small fw-semibold" for="useLearnedSwitch">
                        ✨ Pakai Setup Candlestick &amp; Kalibrasi TP Optimal Terpelajari (Per-Saham)
                        <?php if ($learnedCount > 0): ?>
                            <span class="badge bg-success ms-1"><?= $learnedCount ?> profil siap</span>
                        <?php else: ?>
                            <span class="badge bg-secondary ms-1">Belum ada profil tersimpan</span>
                        <?php endif; ?>
                    </label>
                </div>
                <span class="text-muted small">Quick Rebound +3% aktif: <strong><?= (int) ($stats['quickReboundCount'] ?? 0) ?></strong> saham</span>
            </div>
        <?= Html::endForm() ?>
    </div>
</div>

<!-- Scanner Results Table -->
<div class="table-card-unified">
    <div class="table-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="mb-0 fw-bold text-dark">
                <?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-1']) ?> Hasil Analisa Pola &amp; Sinyal Trading (<?= count($results) ?> Saham)
            </h5>
            <small class="text-muted">
                Peringkat diurutkan berdasarkan parameter pencarian aktif. Klik pada baris saham untuk membuka chart interaktif &amp; kalkulator trading plan.
            </small>
        </div>
        <div class="badge bg-light text-dark border px-2 py-1">
            Mode TF: <strong><?= Html::encode($timeframes[$params['timeframe']] ?? '1D') ?></strong>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table-unified" id="candlestick-results-table">
            <thead class="table-light text-muted small text-uppercase">
                <tr>
                    <th style="min-width: 140px;">Saham &amp; Sektor</th>
                    <th style="min-width: 170px;">Pola Candlestick</th>
                    <th style="min-width: 120px;">Sinyal / Aksi</th>
                    <th style="min-width: 110px;">Harga Terakhir</th>
                    <th style="min-width: 190px;">Konfirmasi Volume</th>
                    <th style="min-width: 180px;">Rencana Trading (Entry &bull; SL &bull; TP1)</th>
                    <th style="min-width: 110px;">Skor Keyakinan</th>
                    <th class="text-center" style="min-width: 100px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($results)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-5">
                            <div class="text-muted">
                                <?= \app\helpers\SvgHelper::icon('search', ['class' => 'fs-1 d-block mb-2 text-secondary']) ?>
                                <strong>Tidak ditemukan pola candlestick yang cocok dengan filter saat ini.</strong>
                                <p class="small mb-3">Coba ganti pilihan pola, pilih time frame lain (1D, 4H, 2H, 1H), atau reset filter.</p>
                                <a href="<?= Url::to(['/candlestick/index', 'timeframe' => $params['timeframe']]) ?>" class="btn btn-sm btn-outline-primary">
                                    <?= \app\helpers\SvgHelper::icon('arrow-counterclockwise') ?> Reset Semua Filter
                                </a>
                            </div>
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
                                <div class="d-flex align-items-center gap-1">
                                    <a href="<?= Url::to(['/candlestick/detail', 'symbol' => $r['symbol'], 'timeframe' => $params['timeframe']]) ?>" class="fw-bold text-dark text-decoration-none fs-6">
                                        <?= Html::encode($r['symbol']) ?>
                                    </a>
                                    <span class="badge bg-light text-secondary border px-1" style="font-size: 0.65rem;"><?= Html::encode($r['exchange']) ?></span>
                                    <?php if (!empty($r['is_fallback_daily'])): ?>
                                        <span class="badge bg-warning text-dark" style="font-size: 0.6rem;" title="Data intraday belum tersedia, analisis menggunakan data daily fallback">1D fallback</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted text-truncate" style="font-size: 0.75rem; max-width: 130px;" title="<?= Html::encode($r['name']) ?>">
                                    <?= Html::encode($r['name']) ?>
                                </div>
                                <span class="badge bg-light text-muted border-0 p-0" style="font-size: 0.68rem;">
                                    <?= Html::encode($r['sector']) ?>
                                </span>
                            </td>

                            <!-- 2. Pola Candlestick & Status Konfirmasi -->
                            <td>
                                <div class="d-flex align-items-center gap-1 mb-1 flex-wrap">
                                    <span class="badge bg-<?= $r['pattern_badge'] ?> candlestick-badge shadow-sm">
                                        <?= $r['pattern_icon'] ?> <?= Html::encode($r['pattern_name']) ?>
                                    </span>
                                    <?php if (!empty($r['used_learned'])): ?>
                                        <span class="badge" style="background:linear-gradient(90deg,#7c3aed,#2563eb);color:#fff;font-size:0.65rem;">
                                            ✨ Learned
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($r['is_quick_rebound'])): ?>
                                        <span class="badge bg-primary" style="font-size:0.65rem;">⚡ Quick +3%</span>
                                    <?php endif; ?>
                                    <?php if (!empty($r['confirmation_status']) && $r['confirmation_status'] === 'CONFIRMED'): ?>
                                        <span class="badge bg-success text-white" style="font-size: 0.65rem;" title="Candle konfirmasi berikutnya berhasil ditutup valid">
                                            ✓ Confirmed
                                        </span>
                                    <?php elseif (!empty($r['confirmation_status']) && $r['confirmation_status'] === 'EARLY'): ?>
                                        <span class="badge bg-info text-dark" style="font-size: 0.65rem;" title="Pola baru terbentuk pada bar terakhir, tunggu konfirmasi candle berikutnya">
                                            ⚡ Early Detection
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($r['bar_offset'] > 0): ?>
                                        <span class="badge bg-light text-muted border" style="font-size: 0.65rem;">
                                            <?= $r['bar_offset'] ?> bar lalu
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-secondary small fw-medium" style="font-size: 0.74rem;">
                                    <?= Html::encode($r['pattern_subtype']) ?>
                                </div>
                                <?php if (is_array($learnedProf) && empty($r['used_learned'])): ?>
                                    <div class="text-primary" style="font-size: 0.69rem;">
                                        Best: <?= Html::encode((string) ($learnedProf['pattern_group'] ?? 'all_bull')) ?> (S&ge;<?= (int) ($learnedProf['min_score'] ?? 65) ?> &bull; Pasti <?= number_format((float) ($learnedProf['certainty_score'] ?? 0), 0) ?>%)
                                    </div>
                                <?php elseif (!empty($r['location_context']['label'])): ?>
                                    <div class="small text-primary fw-semibold mt-1" style="font-size: 0.69rem;" title="<?= Html::encode($r['location_context']['proximity'] ?? '') ?>">
                                        <?= Html::encode($r['location_context']['label']) ?>
                                    </div>
                                <?php endif; ?>
                                <div class="text-muted" style="font-size: 0.68rem;">
                                    <?= \app\helpers\SvgHelper::icon('clock') ?> <?= Html::encode($r['bar_date']) ?>
                                </div>
                            </td>

                            <!-- 3. Sinyal / Waktu Aksi -->
                            <td>
                                <span class="badge bg-<?= $actionBadge ?> px-2 py-1 shadow-sm fs-7">
                                    <?php if (str_contains($action, 'BUY')): ?>
                                        <?= \app\helpers\SvgHelper::icon('check2-circle', ['class' => 'me-1']) ?>
                                    <?php elseif (str_contains($action, 'SELL')): ?>
                                        <?= \app\helpers\SvgHelper::icon('exclamation-triangle', ['class' => 'me-1']) ?>
                                    <?php else: ?>
                                        <?= \app\helpers\SvgHelper::icon('eye', ['class' => 'me-1']) ?>
                                    <?php endif; ?>
                                    <?= Html::encode($action) ?>
                                </span>
                                <div class="small text-muted mt-1" style="font-size: 0.72rem;">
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
                            <td>
                                <div class="fw-bold text-dark fs-6">
                                    $<?= number_format((float) $r['last_price'], 2) ?>
                                </div>
                                <?php if ($r['price_change_pct'] >= 0): ?>
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" style="font-size: 0.72rem;">
                                        <?= \app\helpers\SvgHelper::icon('arrow-up-short') ?> +<?= number_format((float) $r['price_change_pct'], 2) ?>%
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25" style="font-size: 0.72rem;">
                                        <?= \app\helpers\SvgHelper::icon('arrow-down-short') ?> <?= number_format((float) $r['price_change_pct'], 2) ?>%
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- 5. Konfirmasi Volume Kenaikan -->
                            <td>
                                <div class="d-flex align-items-center gap-1 mb-1">
                                    <span class="badge <?= $r['volume_badge'] ?> px-2 py-1" style="font-size: 0.72rem;">
                                        RVOL: <?= $r['rvol'] ?>x
                                    </span>
                                    <span class="small fw-bold text-dark" style="font-size: 0.72rem;">
                                        <?= Html::encode($r['volume_strength_label']) ?>
                                    </span>
                                </div>
                                <div class="small mt-1" style="font-size: 0.72rem;">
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
                                <div class="text-muted" style="font-size: 0.68rem;">
                                    Vol: <?= number_format((int) $r['volume']) ?> vs SMA20: <?= number_format((int) $r['volume_sma20']) ?>
                                </div>
                            </td>

                            <!-- 6. Rencana Trading Presisi -->
                            <td>
                                <div class="small" style="font-size: 0.75rem;">
                                    <div class="d-flex justify-content-between mb-1">
                                        <span class="text-muted">Entry:</span>
                                        <span class="fw-bold text-dark">$<?= number_format((float) $r['entry_price'], 2) ?></span>
                                    </div>
                                    <div class="d-flex justify-content-between mb-1">
                                        <span class="text-danger">Stop Loss:</span>
                                        <span class="text-danger fw-semibold">$<?= number_format((float) $r['stop_loss'], 2) ?> (-<?= $r['stop_loss_pct'] ?>%)</span>
                                    </div>
                                    <div class="d-flex justify-content-between">
                                        <span class="text-success">TP1 / TP2:</span>
                                        <span class="text-success fw-bold">$<?= number_format((float) $r['target_1'], 2) ?> / $<?= number_format((float) $r['target_2'], 2) ?></span>
                                    </div>
                                </div>
                                <div class="mt-1 d-flex justify-content-between align-items-center flex-wrap gap-1" style="font-size: 0.68rem;">
                                    <span class="badge bg-light text-dark border">R:R: <strong><?= $r['rr_ratio'] ?>x</strong></span>
                                    <span class="text-muted">TP3: $<?= number_format($tp3Val, 2) ?></span>
                                    <?php if (!empty($r['tp_calibrated'])): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size:0.62rem;">✨ MFE</span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- 7. Skor Keyakinan (7-Component Score Matrix) -->
                            <td>
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <span class="fw-bold fs-6 <?= $r['confidence_score'] >= 80 ? 'text-success' : ($r['confidence_score'] >= 60 ? 'text-primary' : 'text-secondary') ?>">
                                        <?= $r['confidence_score'] ?>%
                                    </span>
                                    <span class="badge bg-<?= ($r['setup_quality'] ?? '') === 'EXCELLENT' ? 'success' : (($r['setup_quality'] ?? '') === 'STRONG' ? 'primary' : (($r['setup_quality'] ?? '') === 'MODERATE' ? 'warning text-dark' : 'secondary')) ?>" style="font-size: 0.65rem;">
                                        <?= Html::encode($r['setup_quality'] ?? 'SCORE') ?>
                                    </span>
                                </div>
                                <div class="progress progress-confidence" title="Pattern: <?= $r['score_matrix']['pattern_quality'] ?? 0 ?> | Volume: <?= $r['score_matrix']['volume'] ?? 0 ?> | Location: <?= $r['score_matrix']['location'] ?? 0 ?> | MTF: <?= $r['score_matrix']['mtf'] ?? 0 ?>">
                                    <div class="progress-bar <?= $r['confidence_score'] >= 80 ? 'bg-success' : ($r['confidence_score'] >= 60 ? 'bg-primary' : 'bg-warning') ?>"
                                         role="progressbar"
                                         style="width: <?= $r['confidence_score'] ?>%;">
                                    </div>
                                </div>
                                <div class="text-muted text-truncate mt-1" style="font-size: 0.66rem;" title="<?= Html::encode($r['decision_label'] ?? '') ?>">
                                    <?= Html::encode($r['decision_label'] ?? '') ?>
                                </div>
                            </td>

                            <!-- 8. Aksi -->
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <?= Html::a(
                                        \app\helpers\SvgHelper::icon('graph-up', ['class' => 'me-1']) . ' Detail',
                                        ['/candlestick/detail', 'symbol' => $r['symbol'], 'timeframe' => $params['timeframe']],
                                        ['class' => 'btn btn-sm btn-primary shadow-sm', 'title' => 'Buka Trading Plan & Chart ECharts']
                                    ) ?>
                                    <a href="https://www.tradingview.com/chart/?symbol=<?= !empty($r['exchange']) ? urlencode($r['exchange'] . ':' . $r['symbol']) : urlencode($r['symbol']) ?>"
                                       target="_blank"
                                       class="btn btn-sm btn-outline-secondary"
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
    <div class="card-body p-4">
        <h5 class="fw-bold text-dark mb-3">
            <?= \app\helpers\SvgHelper::icon('book-half', ['class' => 'text-primary me-2']) ?> Panduan Edukasi: Pola Candlestick Potensial &amp; Konfirmasi Volume
        </h5>
        <div class="row g-4">
            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm bg-white p-3">
                    <h6 class="fw-bold text-success mb-2">
                        🔨 Hammer &amp; Inverted Hammer
                    </h6>
                    <p class="small text-secondary mb-2">
                        <strong>Karakteristik:</strong> Body kecil di ujung atas dengan ekor bawah panjang (minimal 2x panjang body) yang terbentuk setelah penurunan harga.
                    </p>
                    <p class="small text-secondary mb-0">
                        <strong>Waktu Beli Terbaik:</strong> Saat harga menembus di atas High Hammer dengan stop loss di bawah Low ekor. Volume tinggi mengonfirmasi penyerapan supply institusional.
                    </p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm bg-white p-3">
                    <h6 class="fw-bold text-success mb-2">
                        🟢 Bullish Engulfing
                    </h6>
                    <p class="small text-secondary mb-2">
                        <strong>Karakteristik:</strong> Candle hijau besar yang membungkus (engulf) seluruh badan candle merah sebelumnya di area support.
                    </p>
                    <p class="small text-secondary mb-0">
                        <strong>Waktu Beli Terbaik:</strong> Entry pada penutupan candle engulfing. Sinyal akumulasi mutlak dengan potensi kenaikan tinggi jika disertai volume di atas rata-rata.
                    </p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm bg-white p-3">
                    <h6 class="fw-bold text-primary mb-2">
                        ⚡ Bullish Marubozu (Solid Momentum)
                    </h6>
                    <p class="small text-secondary mb-2">
                        <strong>Karakteristik:</strong> Candle hijau solid pejal tanpa jarum atas/bawah (body &ge; 85% range). Pembeli mendominasi sejak detik awal hingga tutup.
                    </p>
                    <p class="small text-secondary mb-0">
                        <strong>Waktu Beli Terbaik:</strong> Momentum breakout murni. Entry langsung atau saat pullback ringan ke separuh body Marubozu.
                    </p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm bg-white p-3">
                    <h6 class="fw-bold text-warning-emphasis mb-2">
                        ✝️ Doji (Titik Balik Reversal)
                    </h6>
                    <p class="small text-secondary mb-2">
                        <strong>Karakteristik:</strong> Body sangat tipis/garis (open &asymp; close). Menggambarkan keseimbangan kekuatan atau keraguan pasar (indecision).
                    </p>
                    <p class="small text-secondary mb-0">
                        <strong>Strategi:</strong> Waktu pantau (wait &amp; see). Masuk posisi saat candle berikutnya berhasil breakout di atas High Doji dengan lonjakan volume.
                    </p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm bg-white p-3">
                    <h6 class="fw-bold text-danger mb-2">
                        ⭐ Shooting Star &amp; Bearish Engulfing
                    </h6>
                    <p class="small text-secondary mb-2">
                        <strong>Karakteristik:</strong> Ekor atas panjang atau candle merah menelan candle hijau di puncak tren naik (resistance area).
                    </p>
                    <p class="small text-secondary mb-0">
                        <strong>Waktu Jual Terbaik:</strong> Segera lakukan Take Profit atau pasang proteksi stop loss ketat sebelum tekanan jual membanting harga lebih dalam.
                    </p>
                </div>
            </div>

            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-0 shadow-sm bg-white p-3">
                    <h6 class="fw-bold text-info-emphasis mb-2">
                        🚀 Mengapa Konfirmasi Volume Mutlak Diperlukan?
                    </h6>
                    <p class="small text-secondary mb-2">
                        <strong>Bahaya Fakeout / Bull Trap:</strong> Pola bullish yang terbentuk dengan volume rendah (kering) sering kali hanya pantulan semu ritel yang mudah gagal.
                    </p>
                    <p class="small text-secondary mb-0">
                        <strong>Jejak Big Money:</strong> Lonjakan volume (RVOL &ge; 1.5x - 2.0x) membuktikan institusi / paus sedang memborong saham, memberikan jaminan probabilitas kenaikan tertinggi!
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
            <p class="small text-muted mb-0" id="copyModalMessage">Daftar simbol telah disalin ke clipboard.</p>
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
