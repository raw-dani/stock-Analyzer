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
/** @var array $presets */

use app\models\FibLearningProfile;
use app\services\FibonacciService;
use yii\bootstrap5\Html;
use yii\helpers\Url;

$this->title = 'Fibonacci Retracement & Extension Scanner';
$this->params['breadcrumbs'][] = 'Fibonacci Strategy & Levels';

$symbolsStr   = implode(', ', $symbols);
$tvSymbolsStr = implode(', ', $tvSymbols);
$learnedCount = count($learnedMap);

$currentGet = Yii::$app->request->get();
$filterWith = fn (array $overrides) => Url::to(array_merge(['/fibonacci/index'], $currentGet, $overrides));

$badgeAction = [
    'BUY'         => 'success',
    'SELL'        => 'danger',
    'TAKE_PROFIT' => 'warning text-dark',
    'WAIT'        => 'light text-dark border',
];
?>

<!-- 1. Unified App Hero Header -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
            <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 780px;">
                <div class="app-hero-icon text-primary bg-primary bg-opacity-10 flex-shrink-0">
                    <?= \app\helpers\SvgHelper::icon('bullseye') ?>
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
                        Penentuan <strong>waktu beli terbaik</strong> (Golden Pocket 50% &ndash; 61.8%), Shakeout Sweep, konfirmasi EMA20/MA50 &amp; Candlestick, serta <strong>Kalibrasi Target TP1/TP2/TP3</strong> berbasis Adaptive Learning.
                    </p>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                <div class="btn-group-tf btn-group btn-group-sm p-1 bg-light rounded-pill border shadow-sm flex-wrap" role="group" aria-label="Timeframe Selector">
                    <?php foreach ($timeframes as $tfKey => $tfLabel): ?>
                        <?= Html::a(
                            Html::encode($tfLabel),
                            $filterWith(['timeframe' => $tfKey]),
                            ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ((int) $params['timeframe'] === (int) $tfKey ? 'active' : '')]
                        ) ?>
                    <?php endforeach; ?>
                </div>

                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary rounded-pill dropdown-toggle shadow-sm px-3" type="button" data-bs-toggle="dropdown">
                        <?= \app\helpers\SvgHelper::icon('clipboard') ?> Salin Simbol (<?= count($symbols) ?>)
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow">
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
                    \app\helpers\SvgHelper::icon('download') . ' Ekspor CSV',
                    Url::to(array_merge(['/fibonacci/export'], $currentGet)),
                    ['class' => 'btn btn-sm btn-outline-success rounded-pill shadow-sm px-3 fw-semibold']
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
<div class="row app-grid-wide mb-4">
    <div class="col-6 col-md-3">
        <a href="<?= Url::to(['/fibonacci/index', 'timeframe' => $params['timeframe'], 'useLearned' => $useLearned ? 1 : 0]) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= ($params['strategy'] === 'all' || empty($params['strategy'])) ? 'kpi-selected border border-primary' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label">Total Saham Terfilter</span>
                        <?= \app\helpers\SvgHelper::icon('grid', ['class' => 'text-primary']) ?>
                    </div>
                    <div class="kpi-value app-num"><?= number_format((int) ($stats['total'] ?? 0)) ?></div>
                </div>
                <div class="app-micro-note fw-semibold app-num"><?= (int) ($stats['buyCount'] ?? 0) ?> Posisi Beli &bull; Reset Filter</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= $filterWith(['strategy' => 'golden_pocket']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-emerald <?= ($params['strategy'] === 'golden_pocket') ? 'kpi-selected border border-success' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-success">⭐ Golden Pocket Buys</span>
                        <?= \app\helpers\SvgHelper::icon('check-circle', ['class' => 'text-success']) ?>
                    </div>
                    <div class="kpi-value text-success app-num"><?= number_format((int) ($stats['goldenPocketCount'] ?? 0)) ?></div>
                </div>
                <div class="app-micro-note text-success fw-semibold">Waktu Beli Terbaik (50%–61.8%)</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= $filterWith(['strategy' => 'target_reached']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-amber <?= ($params['strategy'] === 'target_reached') ? 'kpi-selected border border-warning' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-warning-emphasis">🎯 Target Ekstensi Tercapai</span>
                        <?= \app\helpers\SvgHelper::icon('trophy-fill', ['class' => 'text-warning']) ?>
                    </div>
                    <div class="kpi-value text-dark app-num"><?= number_format((int) ($stats['targetReachedCount'] ?? 0)) ?></div>
                </div>
                <div class="app-micro-note fw-semibold">Waktu Jual TP (1.272 / 1.618)</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= $filterWith(['strategy' => 'quick_3pct']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-cyan <?= ($params['strategy'] === 'quick_3pct') ? 'kpi-selected border border-info' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-cyan">⚡ Quick Rebound +3%</span>
                        <?= \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'text-cyan']) ?>
                    </div>
                    <div class="kpi-value text-cyan app-num" style="color: #0e7490;"><?= number_format((int) ($stats['quickReboundCount'] ?? 0)) ?></div>
                </div>
                <div class="app-micro-note fw-semibold app-num">Shakeout <?= (int) ($stats['shakeoutCount'] ?? 0) ?> &bull; Breakdown <?= (int) ($stats['breakdownCount'] ?? 0) ?></div>
            </div>
        </a>
    </div>
</div>

<!-- 3. Unified Filter Card & Presets -->
<div class="card border-0 shadow-sm mb-4 filter-card-unified">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="fw-bold text-dark" style="font-size: 0.95rem;">
            <?= \app\helpers\SvgHelper::icon('funnel', ['class' => 'text-primary me-1']) ?> Parameter Filter &amp; Strategi Fibonacci
        </div>
        <button class="btn btn-sm btn-outline-secondary py-1 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#fibAdvancedParams" aria-expanded="false">
            <?= \app\helpers\SvgHelper::icon('sliders') ?> Parameter Swing (Window: <?= (int) $params['swingLookback'] ?> bar)
        </button>
    </div>

    <div class="bg-light border-bottom d-flex flex-wrap align-items-center preset-pills-bar app-preset-bar">
        <span class="preset-pills-title me-1">
            <?= \app\helpers\SvgHelper::icon('sliders2', ['class' => 'text-primary me-1']) ?> Preset Cepat:
        </span>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('grid-fill') . ' Semua Sinyal',
            $filterWith(['strategy' => 'all']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'all' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('star-fill', ['class' => 'text-warning']) . ' Golden Pocket',
            $filterWith(['strategy' => 'golden_pocket']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'golden_pocket' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'text-warning']) . ' Shakeout Low (' . ($stats['shakeoutCount'] ?? 0) . ')',
            $filterWith(['strategy' => 'shakeout_low']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'shakeout_low' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('arrow-down-right') . ' Pullback 38.2%',
            $filterWith(['strategy' => 'pullback_382']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'pullback_382' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('rocket-takeoff') . ' Quick +3%',
            $filterWith(['strategy' => 'quick_3pct']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'quick_3pct' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('shield-check') . ' Confidence >=80%',
            $filterWith(['strategy' => 'high_conf']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'high_conf' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('cash-stack') . ' TP Tercapai',
            $filterWith(['strategy' => 'target_reached']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'target_reached' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('shield-slash') . ' Breakdown Alert',
            $filterWith(['strategy' => 'breakdown']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'breakdown' ? 'active' : '')]
        ) ?>
    </div>

    <div class="card-body p-3 p-md-4 filter-card-body">
        <?= Html::beginForm(['/fibonacci/index'], 'get', ['id' => 'filter-form']) ?>
            <input type="hidden" name="timeframe" value="<?= Html::encode((string) $params['timeframe']) ?>">

            <div class="row app-grid-wide align-items-end">
                <div class="col-xl-3 col-md-6 col-12">
                    <label class="form-label mb-2">Cari Simbol Saham</label>
                    <?= Html::textInput('symbol', $params['symbol'] ?? '', [
                        'class'       => 'form-control form-control-sm text-uppercase',
                        'placeholder' => 'Contoh: NVDA, AAPL, BBCA',
                    ]) ?>
                </div>

                <div class="col-xl-3 col-md-6 col-12">
                    <label class="form-label mb-2">Strategi Setup</label>
                    <?= Html::dropDownList('strategy', $params['strategy'], $presets, ['class' => 'form-select form-select-sm']) ?>
                </div>

                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Min. Risk/Reward</label>
                    <?= Html::dropDownList('minRr', (string) $params['minRr'], [
                        '0'   => 'Semua R:R',
                        '1.5' => '>= 1.5 : 1',
                        '2'   => '>= 2.0 : 1 (Ideal)',
                        '3'   => '>= 3.0 : 1 (Super)',
                    ], ['class' => 'form-select form-select-sm']) ?>
                </div>

                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Urutkan (Sort)</label>
                    <?= Html::dropDownList('sort', $params['sort'], [
                        'rr'          => 'R:R Tertinggi',
                        'confidence'  => 'Confidence Tertinggi',
                        'quick_score' => 'Quick Rebound Score',
                        'gain'        => 'Potensi Gain TP1 Terbesar',
                        'retrace'     => 'Retracement Terdalam',
                        'rvol'        => 'Volume RVOL Terbesar',
                        'symbol'      => 'Simbol (A-Z)',
                        'price'       => 'Harga Tertinggi',
                    ], ['class' => 'form-select form-select-sm']) ?>
                </div>

                <div class="col-xl-2 col-md-4 col-12 d-flex gap-2">
                    <?= Html::submitButton(\app\helpers\SvgHelper::icon('search') . ' Pindai', ['class' => 'btn btn-primary btn-sm flex-grow-1 shadow-sm px-3']) ?>
                    <?= Html::a(\app\helpers\SvgHelper::icon('arrow-counterclockwise'), ['/fibonacci/index'], ['class' => 'btn btn-outline-secondary btn-sm px-3', 'title' => 'Reset Filter']) ?>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-4 pt-3 border-top">
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="useLearnedSwitch"
                           name="useLearned" value="1" <?= $useLearned ? 'checked' : '' ?>
                           onchange="this.form.submit()">
                    <label class="form-check-label" for="useLearnedSwitch">
                        ✨ Pakai Setup Fibonacci &amp; Kalibrasi TP Optimal Terpelajari (Per-Saham)
                        <?php if ($learnedCount > 0): ?>
                            <span class="badge bg-success ms-1 badge-readable"><?= $learnedCount ?> profil siap</span>
                        <?php else: ?>
                            <span class="badge bg-secondary ms-1 badge-readable">Belum ada profil tersimpan</span>
                        <?php endif; ?>
                    </label>
                </div>
            </div>

            <div class="collapse mt-4 pt-3 border-top" id="fibAdvancedParams">
                <div class="row app-grid-wide align-items-end">
                    <div class="col-xl-3 col-md-6 col-6">
                        <label class="form-label mb-2">Swing Lookback (20-180 bar)</label>
                        <input type="number" min="20" max="180" name="swingLookback" class="form-control form-control-sm"
                               value="<?= (int) $params['swingLookback'] ?>">
                    </div>
                    <div class="col-xl-3 col-md-6 col-6">
                        <label class="form-label mb-2">Min. Confidence (%)</label>
                        <input type="number" min="0" max="95" name="minConf" class="form-control form-control-sm"
                               value="<?= (int) ($params['minConf'] ?? 0) ?>">
                    </div>
                    <div class="col-xl-3 col-md-6 col-6">
                        <label class="form-label mb-2">Bursa</label>
                        <input type="text" name="exchange" class="form-control form-control-sm" placeholder="IDX / NASDAQ"
                               value="<?= Html::encode((string) ($params['exchange'] ?? '')) ?>">
                    </div>
                    <div class="col-xl-3 col-md-6 col-6">
                        <label class="form-label mb-2">Sektor</label>
                        <input type="text" name="sector" class="form-control form-control-sm" placeholder="Technology / Financials"
                               value="<?= Html::encode((string) ($params['sector'] ?? '')) ?>">
                    </div>
                </div>
            </div>
        <?= Html::endForm() ?>
    </div>
</div>

<!-- 4. Tabel Hasil Scanner Unified -->
<div class="table-card-unified">
    <div class="table-card-header px-3 px-md-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h5 class="mb-1 fw-bold text-dark d-flex align-items-center gap-2 flex-wrap">
                <span><?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-1']) ?> Daftar Sinyal Fibonacci Retracement &amp; Extension</span>
                <span class="badge bg-secondary badge-readable"><?= count($results) ?> Saham</span>
            </h5>
            <div class="app-micro-note">Menampilkan <strong class="text-dark"><?= count($results) ?></strong> saham hasil scanner Fibonacci</div>
        </div>
        <div style="max-width: 260px;" class="w-100">
            <input type="text" id="tableSearchInput" class="form-control form-control-sm" placeholder="Filter cepat di tabel...">
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-unified table-hover align-middle mb-0" id="fib-grid-table">
            <thead>
                <tr>
                    <th style="min-width: 175px;">Simbol</th>
                    <th style="min-width: 145px;">Harga &amp; Range</th>
                    <th style="min-width: 165px;">Retrace &amp; Tren</th>
                    <th style="min-width: 245px;">Sinyal &amp; Setup</th>
                    <th class="text-center" style="min-width: 110px;">Confidence</th>
                    <th style="min-width: 185px;">Posisi Beli Presisi (Entry)</th>
                    <th style="min-width: 130px;">Stop Loss</th>
                    <th style="min-width: 215px;">TP1 / TP2 / TP3</th>
                    <th class="text-center" style="min-width: 90px;">R:R</th>
                    <th class="text-center" style="min-width: 95px;">RVOL</th>
                    <th class="text-center" style="min-width: 100px;">Checklist</th>
                    <th class="text-center" style="min-width: 150px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($results)): ?>
                    <tr>
                        <td colspan="12" class="text-center py-5">
                            <?= \app\helpers\SvgHelper::icon('inbox', ['class' => 'fs-1 d-block mb-2 text-secondary mx-auto']) ?>
                            <strong class="d-block fs-6 text-dark mb-1">Tidak ditemukan saham yang cocok dengan kriteria filter Fibonacci saat ini.</strong>
                            <p class="app-micro-note mb-0">Coba ubah opsi strategi ke <em>"Semua Sinyal"</em> atau pilih timeframe lainnya.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($results as $r): ?>
                        <?php
                        $sid         = (int) ($r['stock_id'] ?? 0);
                        $learnedProf = $learnedMap[$sid] ?? null;
                        $act         = $r['action'];
                        $actBadge    = $badgeAction[$act] ?? 'secondary';
                        $isGolden    = ($r['signal'] === FibonacciService::SIGNAL_GOLDEN_POCKET);
                        $isBuy       = ($act === 'BUY');
                        $isSell      = ($act === 'SELL');
                        $isTp        = ($act === 'TAKE_PROFIT');
                        $chkPass     = 0;
                        foreach (($r['checklist'] ?? []) as $chk) {
                            if (!empty($chk['pass'])) {
                                $chkPass++;
                            }
                        }
                        $detailParams = ['/fibonacci/detail', 'symbol' => $r['symbol'], 'timeframe' => $params['timeframe']];
                        if (empty($r['used_learned'])) {
                            $detailParams['swingLookback'] = $r['swing_lookback'] ?? $params['swingLookback'];
                        }
                        ?>
                        <tr data-symbol="<?= Html::encode($r['symbol']) ?>">
                            <td class="fw-bold">
                                <div class="d-flex align-items-center gap-2">
                                    <?php if ($isBuy || $isGolden): ?>
                                        <span class="bg-success rounded-circle d-inline-block flex-shrink-0" style="width: 9px; height: 9px;"></span>
                                    <?php elseif ($isSell): ?>
                                        <span class="bg-danger rounded-circle d-inline-block flex-shrink-0" style="width: 9px; height: 9px;"></span>
                                    <?php elseif ($isTp): ?>
                                        <span class="bg-warning rounded-circle d-inline-block flex-shrink-0" style="width: 9px; height: 9px;"></span>
                                    <?php else: ?>
                                        <span class="bg-secondary bg-opacity-50 rounded-circle d-inline-block flex-shrink-0" style="width: 9px; height: 9px;"></span>
                                    <?php endif; ?>
                                    <?= Html::a(
                                        Html::encode($r['symbol']),
                                        $detailParams,
                                        ['class' => 'text-decoration-none text-primary fs-6']
                                    ) ?>
                                </div>
                                <span class="d-block app-micro-note fw-semibold text-truncate mt-1" style="max-width: 165px;" title="<?= Html::encode($r['name']) ?>">
                                    <?= Html::encode($r['name']) ?>
                                </span>
                            </td>

                            <td class="app-num">
                                <strong class="fs-6 text-dark">$<?= number_format((float) $r['current_price'], 2) ?></strong>
                                <span class="d-block app-micro-note mt-1">
                                    $<?= number_format((float) $r['swing_low'], 2) ?> – $<?= number_format((float) $r['swing_high'], 2) ?>
                                </span>
                            </td>

                            <td>
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                    <span class="badge bg-light text-dark border fw-semibold badge-readable app-num">
                                        <?= number_format((float) $r['retrace_pct'], 1) ?>%
                                    </span>
                                    <span class="badge badge-readable <?= !empty($r['is_above_ma50']) ? 'bg-success-subtle text-success border border-success' : 'bg-secondary-subtle text-secondary border' ?>">
                                        MA50 <?= !empty($r['is_above_ma50']) ? '▲' : '▼' ?>
                                    </span>
                                </div>
                                <div class="app-micro-note">
                                    <?= Html::encode($r['candle_pattern'] ?? '-') ?>
                                </div>
                            </td>

                            <td>
                                <div class="d-flex flex-wrap align-items-center gap-1 mb-2">
                                    <span class="badge bg-<?= $actBadge ?> badge-readable"><?= Html::encode($act) ?></span>
                                    <span class="badge bg-<?= $r['strategy_badge'] ?> badge-readable text-truncate" style="max-width: 195px;" title="<?= Html::encode($r['strategy_name']) ?>">
                                        <?= Html::encode($r['strategy_name']) ?>
                                    </span>
                                    <?php if (!empty($r['used_learned'])): ?>
                                        <span class="badge badge-readable" style="background: linear-gradient(90deg, #4f46e5, #0891b2); color: #fff;">
                                            ✨ W=<?= (int) ($r['swing_lookback'] ?? 60) ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($r['is_quick_rebound'])): ?>
                                        <span class="badge bg-primary badge-readable">⚡ Quick +3%</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (is_array($learnedProf) && empty($r['used_learned'])): ?>
                                    <div class="text-primary fw-semibold app-micro-note">
                                        Best: W=<?= (int) ($learnedProf['swing_lookback'] ?? 60) ?> (<?= Html::encode((string) ($learnedProf['entry_zone'] ?? 'golden')) ?>) &bull; Pasti <?= number_format((float) ($learnedProf['certainty_score'] ?? 0), 0) ?>%
                                    </div>
                                <?php else: ?>
                                    <span class="app-micro-note fw-semibold <?= ($act === 'BUY') ? 'text-success' : (($act === 'TAKE_PROFIT') ? 'text-warning-emphasis' : 'text-danger') ?>">
                                        <?= Html::encode($r['timing_recommendation']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td class="text-center app-num">
                                <?php $conf = (int) ($r['confidence_score'] ?? 0); ?>
                                <span class="badge rounded-pill badge-readable <?= $conf >= 80 ? 'bg-success' : ($conf >= 65 ? 'bg-primary' : 'bg-secondary') ?>">
                                    <?= $conf ?>%
                                </span>
                            </td>

                            <td class="app-num">
                                <div class="fw-bold text-primary" style="font-size: 0.9rem;">
                                    <?= Html::encode($r['entry_range']) ?>
                                </div>
                                <span class="app-micro-note d-block mt-1">
                                    Optimal: <strong class="text-dark">$<?= number_format((float) $r['entry_price'], 2) ?></strong>
                                </span>
                            </td>

                            <td class="app-num">
                                <div class="fw-bold text-danger mb-1" style="font-size: 0.92rem;">
                                    $<?= number_format((float) $r['stop_loss'], 2) ?>
                                </div>
                                <span class="badge bg-danger-subtle text-danger border border-danger badge-readable">
                                    -<?= number_format((float) $r['stop_loss_pct'], 1) ?>%
                                </span>
                            </td>

                            <td class="text-nowrap app-num">
                                <div class="d-flex flex-column gap-1">
                                    <div class="text-success fw-bold" style="font-size: 0.88rem;">
                                        TP1: $<?= number_format((float) $r['target_1'], 2) ?> (+<?= number_format((float) $r['target_1_pct'], 1) ?>%)
                                    </div>
                                    <div class="text-dark fw-semibold" style="font-size: 0.83rem;">
                                        TP2: $<?= number_format((float) $r['target_2'], 2) ?> (+<?= number_format((float) $r['target_2_pct'], 1) ?>%)
                                    </div>
                                    <div class="app-micro-note">
                                        TP3: $<?= number_format((float) $r['target_3'], 2) ?> (+<?= number_format((float) $r['target_3_pct'], 1) ?>%)
                                    </div>
                                    <?php if (!empty($r['tp_calibrated'])): ?>
                                        <div>
                                            <span class="badge bg-success-subtle text-success border border-success badge-readable">
                                                ✨ MFE Calibrated
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td class="text-center app-num">
                                <span class="badge badge-readable <?= ($r['rr_ratio'] >= 2.0) ? 'bg-success' : (($r['rr_ratio'] >= 1.5) ? 'bg-primary' : 'bg-secondary') ?>">
                                    <?= number_format((float) $r['rr_ratio'], 1) ?>x
                                </span>
                            </td>

                            <td class="text-center app-num">
                                <span class="badge badge-readable <?= ($r['rvol'] >= 1.5) ? 'bg-primary' : 'bg-light text-dark border' ?>">
                                    <?= number_format((float) $r['rvol'], 2) ?>x
                                </span>
                            </td>

                            <td class="text-center app-num">
                                <span class="badge badge-readable <?= $chkPass >= 4 ? 'bg-success' : ($chkPass >= 3 ? 'bg-info text-dark' : 'bg-light text-dark border') ?>">
                                    <?= $chkPass ?>/6
                                </span>
                            </td>

                            <td class="text-center text-nowrap">
                                <?= Html::a(
                                    \app\helpers\SvgHelper::icon('compass') . ' Analisa & Learn',
                                    $detailParams,
                                    ['class' => 'btn btn-sm btn-outline-primary shadow-sm px-3 py-1']
                                ) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Floating Copy Notification Toast -->
<div class="position-fixed bottom-0 end-0 p-3" style="z-index: 1080">
    <div id="copyToast" class="toast align-items-center text-white bg-dark border-0 shadow-lg" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body small" id="copyToastMsg">
                <?= \app\helpers\SvgHelper::icon('check2-circle', ['class' => 'text-success me-1']) ?> Simbol disalin ke clipboard!
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('tableSearchInput');
    const table = document.getElementById('fib-grid-table');
    if (searchInput && table) {
        searchInput.addEventListener('input', function() {
            const query = this.value.toLowerCase().trim();
            const rows = table.querySelectorAll('tbody tr');
            rows.forEach(function(row) {
                if (row.querySelector('td[colspan]')) return;
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        });
    }
});

function copyToClipboard(text, label) {
    if (!text) return;
    navigator.clipboard.writeText(text).then(function() {
        const msgEl = document.getElementById('copyToastMsg');
        if (msgEl) {
            msgEl.innerHTML = '<?= \app\helpers\SvgHelper::icon('check2-circle', ['class' => 'text-success me-1']) ?> Berhasil menyalin ' + label + ' ke clipboard!';
        }
        const toastEl = document.getElementById('copyToast');
        if (toastEl && window.bootstrap) {
            const toast = new bootstrap.Toast(toastEl, { delay: 3000 });
            toast.show();
        }
    }).catch(function(err) {
        alert('Gagal menyalin: ' + err);
    });
}
</script>
