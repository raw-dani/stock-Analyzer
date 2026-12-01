<?php

/** @var yii\web\View $this */
/** @var array $results */
/** @var array $params */
/** @var array $stats */
/** @var array $symbols */
/** @var array $tvSymbols */
/** @var array $maPairs */
/** @var array $timeframes */

use yii\bootstrap5\Html;
use yii\helpers\Url;

$this->title = 'Moving Average Strategy & Position Scanner';
$this->params['breadcrumbs'][] = 'Moving Average Signals';

$symbolsStr = implode(', ', $symbols);
$tvSymbolsStr = implode(', ', $tvSymbols);

$currentGet = Yii::$app->request->get();
$filterWith = fn(array $overrides) => Url::to(array_merge(['/moving-average/index'], $currentGet, $overrides));

$badgeAction = [
    'BUY' => 'success',
    'HOLD' => 'secondary',
    'SELL' => 'danger',
    'TAKE_PROFIT' => 'warning text-dark',
    'WAIT' => 'light text-dark border',
];
?>

<!-- 1. Unified App Hero Header -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
            <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 780px;">
                <div class="app-hero-icon text-primary bg-primary bg-opacity-10 flex-shrink-0">
                    <?= \app\helpers\SvgHelper::icon('graph-up') ?>
                </div>
                <div>
                    <h1 class="app-hero-title mb-2">
                        <?= Html::encode($this->title) ?>
                    </h1>
                    <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                        Penentuan posisi beli (<em>entry</em>), batas risiko (<em>stop loss</em>), dan target keuntungan (<em>take profit</em>) presisi menggunakan <strong>Moving Average</strong> &amp; <strong>konfirmasi volume</strong>.
                    </p>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                <!-- MA Type Toggle: SMA vs EMA -->
                <div class="btn-group-tf btn-group btn-group-sm p-1 bg-light rounded-pill border shadow-sm flex-wrap" role="group" aria-label="MA Type Selector">
                    <?= Html::a(
                        'SMA',
                        $filterWith(['maType' => 'sma']),
                        ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . (($params['maType'] ?? 'sma') === 'sma' ? 'active' : '')]
                    ) ?>
                    <?= Html::a(
                        'EMA',
                        $filterWith(['maType' => 'ema']),
                        ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . (($params['maType'] ?? 'sma') === 'ema' ? 'active' : '')]
                    ) ?>
                </div>
                <!-- Timeframe Group -->
                <div class="btn-group-tf btn-group btn-group-sm p-1 bg-light rounded-pill border shadow-sm flex-wrap" role="group" aria-label="Timeframe Selector">
                    <?php foreach ($timeframes as $tfKey => $tfLabel): ?>
                        <?= Html::a(
                            Html::encode($tfLabel),
                            $filterWith(['timeframe' => $tfKey]),
                            ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ((int) $params['timeframe'] === (int) $tfKey ? 'active' : '')]
                        ) ?>
                    <?php endforeach; ?>
                </div>
                <span class="badge bg-light text-dark border px-3 py-2 badge-readable rounded-pill">
                    <?php if (!empty($params['useLearned'])): ?>
                        ✨ Adaptif Terpelajari (Per Saham &amp; TF)
                    <?php else: ?>
                        <?= strtoupper($params['maType'] ?? 'SMA') ?>: <?= Html::encode($maPairs[$params['maPair']] ?? 'MA20 / MA50') ?>
                    <?php endif; ?>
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
    <div class="col-6 col-md-3">
        <a href="<?= Url::to(['/moving-average/index', 'timeframe' => $params['timeframe'], 'maPair' => $params['maPair']]) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= (empty($params['strategy']) || $params['strategy'] === 'all') ? 'kpi-selected border border-primary' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label">Total Saham Terfilter</span>
                        <?= \app\helpers\SvgHelper::icon('grid', ['class' => 'text-primary']) ?>
                    </div>
                    <div class="kpi-value app-num"><?= number_format((int) ($stats['total'] ?? 0)) ?></div>
                </div>
                <div class="app-micro-note fw-semibold">
                    <?= \app\helpers\SvgHelper::icon('arrow-counterclockwise', ['class' => 'me-1']) ?> Reset ke semua
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= $filterWith(['strategy' => 'buy_all']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-emerald <?= ($params['strategy'] === 'buy_all') ? 'kpi-selected border border-success' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-success">Posisi Beli (Buy Setups)</span>
                        <?= \app\helpers\SvgHelper::icon('check-circle', ['class' => 'text-success']) ?>
                    </div>
                    <div class="kpi-value text-success app-num"><?= number_format((int) ($stats['buyCount'] ?? 0)) ?></div>
                </div>
                <div class="app-micro-note text-success fw-semibold">
                    <?= \app\helpers\SvgHelper::icon('check2-circle', ['class' => 'me-1']) ?> Golden Cross &amp; Rebound
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= $filterWith(['strategy' => 'candle_bounce']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-cyan <?= ($params['strategy'] === 'candle_bounce') ? 'kpi-selected border border-info' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-cyan">Konfirmasi Multi-Strategi</span>
                        <?= \app\helpers\SvgHelper::icon('reception-4', ['class' => 'text-cyan']) ?>
                    </div>
                    <div class="kpi-value text-cyan app-num" style="color: #0e7490;"><?= number_format((int) (($stats['candleBounceCount'] ?? 0) + ($stats['volumeSurgeCount'] ?? 0))) ?></div>
                </div>
                <div class="app-micro-note fw-semibold app-num">
                    Rebound (<?= $stats['candleBounceCount'] ?? 0 ?>) &bull; Vol (<?= $stats['volumeSurgeCount'] ?? 0 ?>)
                </div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= $filterWith(['strategy' => 'sell_all']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-rose <?= ($params['strategy'] === 'sell_all') ? 'kpi-selected border border-danger' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-danger">Alert Jual / Take Profit</span>
                        <?= \app\helpers\SvgHelper::icon('exclamation-triangle', ['class' => 'text-danger']) ?>
                    </div>
                    <div class="kpi-value text-danger app-num"><?= number_format((int) ($stats['sellCount'] ?? 0)) ?></div>
                </div>
                <div class="app-micro-note text-danger fw-semibold">
                    Exit &amp; Realisasi Profit
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Strategy Quick Presets & Filter Form -->
<div class="card border-0 shadow-sm mb-4 filter-card-unified">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="fw-bold text-dark" style="font-size: 0.95rem;">
            <?= \app\helpers\SvgHelper::icon('funnel', ['class' => 'text-primary me-1']) ?> Parameter Filter &amp; Strategi Moving Average
        </div>
        <span class="badge bg-light text-dark border badge-readable">
            <?= Html::encode($timeframes[$params['timeframe']] ?? 'Daily') ?>
        </span>
    </div>

    <!-- Strategy Quick Presets Pills -->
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
            \app\helpers\SvgHelper::icon('check-circle-fill') . ' Semua Posisi Beli',
            $filterWith(['strategy' => 'buy_all']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'buy_all' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('arrow-repeat') . ' Golden Cross',
            $filterWith(['strategy' => 'golden_cross']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'golden_cross' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('reception-4') . ' MA + Rebound',
            $filterWith(['strategy' => 'candle_bounce']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'candle_bounce' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('bullseye') . ' Pullback Buy',
            $filterWith(['strategy' => 'pullback']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'pullback' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'text-warning']) . ' Shakeout Low (' . ($stats['shakeoutCount'] ?? 0) . ')',
            $filterWith(['strategy' => 'shakeout_low']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'shakeout_low' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('graph-up-arrow') . ' MA Breakout + Vol',
            $filterWith(['strategy' => 'breakout']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'breakout' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('currency-dollar') . ' Take Profit Climax',
            $filterWith(['strategy' => 'take_profit']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'take_profit' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('x-octagon-fill') . ' Death Cross (Sell)',
            $filterWith(['strategy' => 'death_cross']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === 'death_cross' ? 'active' : '')]
        ) ?>
    </div>

    <div class="card-body p-3 p-md-4 filter-card-body">
        <?= Html::beginForm(['/moving-average/index'], 'get', ['class' => 'row app-grid-wide align-items-end']) ?>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Tipe MA</label>
                <?= Html::dropDownList('maType', $params['maType'] ?? 'sma', [
                    'sma' => 'SMA (Simple)',
                    'ema' => 'EMA (Exponential)',
                ], ['class' => 'form-select form-select-sm', 'onchange' => 'this.form.submit()']) ?>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Kombinasi MA (Periode)</label>
                <?= Html::dropDownList('maPair', $params['maPair'], $maPairs, ['class' => 'form-select form-select-sm', 'onchange' => 'this.form.submit()']) ?>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Timeframe</label>
                <?= Html::dropDownList('timeframe', $params['timeframe'], $timeframes, ['class' => 'form-select form-select-sm', 'onchange' => 'this.form.submit()']) ?>
            </div>

            <div class="col-xl-3 col-md-6 col-6">
                <label class="form-label mb-2">Strategi Spesifik</label>
                <?= Html::dropDownList('strategy', $params['strategy'], [
                    'all' => 'Semua Setup Strategi',
                    'buy_all' => '🟢 Semua Setup BELI (BUY)',
                    'golden_cross' => '⭐ Golden Cross (Persilangan MA)',
                    'shakeout_low' => '⚡ Shakeout Low (MA Bear Trap)',
                    'candle_bounce' => '🕯️ MA Bounce + Candlestick Reversal',
                    'pullback' => '🎯 Pullback Buy on Dip (MA Support)',
                    'breakout' => '🚀 Breakout di Atas MA',
                    'sell_all' => '🔴 Semua Sinyal JUAL (SELL)',
                    'death_cross' => '⚠️ Death Cross (Bearish Exit)',
                    'take_profit' => '💰 Overextended Climax (Take Profit)',
                ], ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-xl-3 col-md-6 col-6">
                <label class="form-label mb-2">Urutan Hasil (Sorting)</label>
                <?= Html::dropDownList('sort', $params['sort'], [
                    'rr' => 'Risk/Reward Tertinggi',
                    'gain' => 'Potensi Gain TP1 Tertinggi (%)',
                    'rvol' => 'Lonjakan Volume (RVOL)',
                    'symbol' => 'Simbol Saham (A-Z)',
                    'price' => 'Harga Tertinggi',
                ], ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Min. R:R</label>
                <?= Html::dropDownList('minRr', $params['minRr'], [
                    '0' => 'Semua R:R',
                    '1.5' => '≥ 1.5 : 1 (Standar)',
                    '2.0' => '≥ 2.0 : 1 (Ideal)',
                    '3.0' => '≥ 3.0 : 1 (Super Ratio)',
                ], ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Simbol</label>
                <?= Html::textInput('symbol', $params['symbol'], ['class' => 'form-control form-control-sm text-uppercase', 'placeholder' => 'Cth: NVDA']) ?>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Bursa</label>
                <?= Html::dropDownList('exchange', $params['exchange'], [
                    '' => 'Semua Bursa',
                    'NASDAQ' => 'NASDAQ',
                    'NYSE' => 'NYSE',
                    'AMEX' => 'AMEX',
                ], ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-xl-4 col-md-8 col-12">
                <div class="form-check form-switch mb-1">
                    <?= Html::checkbox('useLearned', !empty($params['useLearned']), [
                        'class'    => 'form-check-input',
                        'id'       => 'useLearnedMaSwitch',
                        'value'    => '1',
                        'uncheck'  => '0',
                        'onchange' => 'this.form.submit()',
                    ]) ?>
                    <label class="form-check-label" for="useLearnedMaSwitch">
                        ✨ Pakai Setup MA Optimal Terpelajari
                    </label>
                </div>
                <div class="app-micro-note">
                    <?= \app\helpers\SvgHelper::icon('shield-check', ['class' => 'text-success me-1']) ?>
                    <strong>Stop Loss ATR</strong> &amp; <strong>Slope MA</strong> aktif.
                </div>
            </div>

            <div class="col-xl-2 col-md-4 col-12 d-flex gap-2">
                <?= Html::a(\app\helpers\SvgHelper::icon('arrow-counterclockwise'), ['/moving-average/index'], ['class' => 'btn btn-outline-secondary btn-sm px-3', 'title' => 'Reset Filter']) ?>
                <?= Html::submitButton(\app\helpers\SvgHelper::icon('search') . ' Pindai', ['class' => 'btn btn-primary btn-sm flex-grow-1 fw-bold shadow-sm px-3']) ?>
            </div>
        <?= Html::endForm() ?>
    </div>
</div>

<!-- Table Results with Actions -->
<div class="table-card-unified">
    <div class="table-card-header px-3 px-md-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2 flex-wrap">
                <span><?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-1']) ?> Sinyal &amp; Rencana Posisi Trading</span>
                <span class="badge bg-secondary badge-readable"><?= count($results) ?> Saham Lolos</span>
                <span class="badge bg-primary badge-readable"><?= \app\helpers\SvgHelper::icon('stopwatch') ?> <?= Html::encode($timeframes[$params['timeframe']] ?? 'Daily') ?></span>
            </h5>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <!-- Client-side quick filter input -->
            <div class="input-group input-group-sm" style="max-width: 230px;">
                <span class="input-group-text bg-light border-end-0"><?= \app\helpers\SvgHelper::icon('search', ['class' => 'text-secondary']) ?></span>
                <input type="text" id="ma-table-search" class="form-control form-control-sm border-start-0" placeholder="Filter di tabel...">
            </div>

            <!-- Copy Symbols Dropdown -->
            <div class="dropdown">
                <button class="btn btn-outline-primary btn-sm dropdown-toggle shadow-sm px-3" type="button" data-bs-toggle="dropdown" aria-expanded="false" <?= empty($symbols) ? 'disabled' : '' ?>>
                    <?= \app\helpers\SvgHelper::icon('clipboard') ?> Salin Simbol (<?= count($symbols) ?>)
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                    <li><h6 class="dropdown-header">Pilih Format Simbol</h6></li>
                    <li>
                        <a class="dropdown-item" href="javascript:void(0)" onclick="copySymbolsText('<?= Html::encode($symbolsStr) ?>', 'Simbol standar')">
                            <?= \app\helpers\SvgHelper::icon('file-text', ['class' => 'me-1']) ?> Standar (Cth: NVDA, AAPL)
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="javascript:void(0)" onclick="copySymbolsText('<?= Html::encode($tvSymbolsStr) ?>', 'Format TradingView')">
                            <?= \app\helpers\SvgHelper::icon('graph-up', ['class' => 'me-1']) ?> TradingView (Cth: NASDAQ:NVDA)
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Export CSV -->
            <a href="<?= Url::to(array_merge(['/moving-average/export'], $currentGet)) ?>" class="btn btn-outline-success btn-sm shadow-sm px-3 fw-semibold" title="Download data hasil filter dalam format CSV">
                <?= \app\helpers\SvgHelper::icon('download') ?> Export CSV
            </a>
        </div>
    </div>

    <!-- Toast Notification for Copy -->
    <div id="copy-toast" class="alert alert-dark position-fixed bottom-0 end-0 m-3 shadow py-2 px-3 fade" style="display:none; z-index:9999;" role="alert">
        <?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'text-success me-1']) ?> <span id="copy-toast-text">Simbol disalin ke clipboard!</span>
    </div>

    <div class="table-responsive">
        <table class="table table-unified table-hover align-middle mb-0" id="ma-grid-table">
            <thead>
                <tr>
                    <th style="min-width: 60px;">#</th>
                    <th style="min-width: 175px;">Simbol</th>
                    <th style="min-width: 165px;">Harga Terkini</th>
                    <th class="text-center" style="min-width: 130px;">Rekomendasi</th>
                    <th style="min-width: 245px;">Setup Strategi</th>
                    <th class="text-center" style="min-width: 205px;">Konfirmasi Multi-Strategi</th>
                    <th class="text-end text-primary" style="min-width: 165px;">Posisi Beli</th>
                    <th class="text-end text-danger" style="min-width: 145px;">Stop Loss (SL)</th>
                    <th class="text-end text-success" style="min-width: 220px;">Target TP1 / TP2 / TP3</th>
                    <th class="text-center" style="min-width: 105px;">Risk/Reward</th>
                    <th class="text-center" style="min-width: 95px;">RVOL</th>
                    <th class="text-center" style="min-width: 150px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($results)): ?>
                    <tr class="empty">
                        <td colspan="12" class="text-center py-5">
                            <div class="display-6 text-secondary mb-2"><?= \app\helpers\SvgHelper::icon('funnel') ?></div>
                            <h5 class="fw-bold text-dark">Tidak ada saham yang cocok dengan kriteria filter</h5>
                            <p class="app-micro-note mb-3">Coba longgarkan filter strategi atau pilih timeframe yang berbeda.</p>
                            <a href="<?= Url::to(['/moving-average/index']) ?>" class="btn btn-primary btn-sm px-3 shadow-sm">
                                <?= \app\helpers\SvgHelper::icon('arrow-counterclockwise') ?> Reset Semua Filter
                            </a>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($results as $idx => $r): ?>
                        <?php
                        $act = $r['action'];
                        $isBuy = ($act === 'BUY');
                        $isSell = ($act === 'SELL');
                        $isTp = ($act === 'TAKE_PROFIT');
                        $rsiVal = (float)($r['rsi'] ?? 50.0);
                        $rsiColor = $rsiVal <= 40 ? 'text-success fw-bold' : ($rsiVal >= 70 ? 'text-danger fw-bold' : 'text-primary');
                        $learnedRow = $learnedMap[(int) ($r['stock_id'] ?? 0)] ?? null;
                        $detailRoute = !empty($params['useLearned'])
                            ? ['/moving-average/detail', 'symbol' => $r['symbol'], 'timeframe' => $params['timeframe'], 'useLearned' => 1]
                            : ['/moving-average/detail', 'symbol' => $r['symbol'], 'timeframe' => $params['timeframe'], 'maPair' => $params['maPair'], 'maType' => $params['maType'] ?? 'sma'];
                        ?>
                        <tr>
                            <td class="app-micro-note fw-semibold app-num"><?= $idx + 1 ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                    <?php if ($isBuy): ?>
                                        <span class="bg-success rounded-circle d-inline-block flex-shrink-0" title="Potensi Beli (MA Golden Cross / Bullish)" style="width: 9px; height: 9px;"></span>
                                    <?php elseif ($isSell): ?>
                                        <span class="bg-danger rounded-circle d-inline-block flex-shrink-0" title="Exit / Sell (MA Death Cross / Bearish)" style="width: 9px; height: 9px;"></span>
                                    <?php elseif ($isTp): ?>
                                        <span class="bg-warning rounded-circle d-inline-block flex-shrink-0" title="Take Profit" style="width: 9px; height: 9px;"></span>
                                    <?php else: ?>
                                        <span class="bg-secondary bg-opacity-50 rounded-circle d-inline-block flex-shrink-0" title="Hold / Wait" style="width: 9px; height: 9px;"></span>
                                    <?php endif; ?>
                                    <?= Html::a(
                                        Html::encode($r['symbol']),
                                        $detailRoute,
                                        ['class' => 'fw-bold text-primary text-decoration-none fs-6']
                                    ) ?>
                                    <?php if (!empty($r['exchange'])): ?>
                                        <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($r['exchange']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="app-micro-note text-truncate" style="max-width: 165px;">
                                    <?= Html::encode($r['name'] ?? $r['sector'] ?? '') ?>
                                </div>
                            </td>
                            <td class="app-num">
                                <div class="fw-bold text-dark" style="font-size: 0.96rem;"><?= Yii::$app->formatter->asCurrency($r['current_price']) ?></div>
                                <div class="app-micro-note mt-1">
                                    Fast MA<?= (int) $r['fast_period'] ?>: <?= Yii::$app->formatter->asCurrency($r['fast_ma']) ?>
                                </div>
                                <div class="app-micro-note mt-1 d-flex align-items-center gap-1 flex-wrap">
                                    <span><?= \app\helpers\SvgHelper::icon('clock', ['class' => 'me-1']) ?><?= Html::encode($r['date']) ?></span>
                                    <?php if (!empty($r['is_fallback'])): ?>
                                        <span class="badge bg-warning text-dark badge-readable" title="Data intraday belum cukup, memakai data harian">Harian</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-<?= $badgeAction[$act] ?? 'secondary' ?> badge-readable shadow-sm">
                                    <?= Html::encode($act) ?>
                                </span>
                            </td>
                            <td>
                                <div class="fw-bold text-dark mb-1 d-flex flex-wrap align-items-center gap-2" style="font-size: 0.9rem;">
                                    <span><?= Html::encode($r['strategy_name']) ?></span>
                                    <?php if (!empty($r['is_shakeout_low'])): ?>
                                        <span class="badge bg-warning text-dark border border-warning badge-readable" title="Liquidity sweep undercuts MA by <?= $r['shakeout_undercut_pct'] ?? 0 ?>%">
                                            <?= \app\helpers\SvgHelper::icon('lightning-charge-fill') ?> Sweep <?= $r['shakeout_undercut_pct'] ?? 0 ?>%
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($r['used_learned_setup'])): ?>
                                    <div class="mb-1">
                                        <span class="badge bg-warning text-dark badge-readable" title="Memakai setup MA optimal hasil learning per saham & TF">
                                            ✨ <?= Html::encode($r['ma_type'] ?? 'SMA') ?> <?= (int) $r['fast_period'] ?>/<?= (int) $r['slow_period'] ?>
                                        </span>
                                    </div>
                                <?php elseif ($learnedRow !== null): ?>
                                    <div class="mb-1">
                                        <span class="badge bg-light text-primary border badge-readable" title="Setup terbaik hasil learning: <?= strtoupper((string) $learnedRow['ma_type']) ?> <?= (int) $learnedRow['fast_period'] ?>/<?= (int) $learnedRow['slow_period'] ?> (Net <?= ($learnedRow['combined_net_return'] >= 0 ? '+' : '') . number_format((float) $learnedRow['combined_net_return'], 1) ?>%)">
                                            Best: <?= strtoupper((string) $learnedRow['ma_type']) ?> <?= (int) $learnedRow['fast_period'] ?>/<?= (int) $learnedRow['slow_period'] ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                                <div class="app-micro-note app-num">
                                    Jarak MA: <span class="<?= $r['dist_fast_pct'] >= 0 ? 'text-success' : 'text-danger' ?> fw-bold"><?= ($r['dist_fast_pct'] > 0 ? '+' : '') . $r['dist_fast_pct'] ?>%</span>
                                    &bull; Tren: <strong class="text-dark"><?= Html::encode($r['trend_status']) ?></strong>
                                </div>
                            </td>
                            <td class="text-center">
                                <div class="d-flex flex-column gap-2 align-items-center">
                                    <?php if (!empty($r['is_shakeout_low'])): ?>
                                        <span class="badge bg-warning text-dark border border-warning badge-readable" title="Bear Trap: Undercut lalu rebound di atas MA">
                                            <?= \app\helpers\SvgHelper::icon('shield-check') ?> Shakeout Low
                                        </span>
                                    <?php endif; ?>
                                    <span class="badge bg-light text-dark border badge-readable app-num" title="RSI Momentum (14)">
                                        RSI(14): <strong class="<?= $rsiColor ?>"><?= number_format($rsiVal, 1) ?></strong>
                                    </span>
                                    <?php if (!empty($r['candle_pattern'])): ?>
                                        <span class="badge badge-readable <?= ($r['candle_signal'] ?? '') === 'BULLISH' ? 'bg-success-subtle text-success border border-success' : 'bg-danger-subtle text-danger border border-danger' ?>">
                                            <?= \app\helpers\SvgHelper::icon('reception-4') ?> <?= Html::encode($r['candle_pattern']) ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if (($r['rvol'] ?? 0) >= 1.5): ?>
                                        <span class="badge bg-info text-dark badge-readable app-num" title="Lonjakan Volume RVOL &ge; 1.5x">
                                            <?= \app\helpers\SvgHelper::icon('lightning-fill') ?> RVOL <?= $r['rvol'] ?>x
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="text-end app-num">
                                <?php if ($act === 'BUY' || $act === 'HOLD'): ?>
                                    <div class="fw-bold text-primary" style="font-size: 0.94rem;"><?= Yii::$app->formatter->asCurrency($r['entry_price']) ?></div>
                                    <div class="app-micro-note mt-1"><?= Html::encode($r['entry_range']) ?></div>
                                <?php else: ?>
                                    <span class="app-micro-note">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end app-num">
                                <?php if ($act === 'BUY' || $act === 'HOLD'): ?>
                                    <div class="fw-bold text-danger" style="font-size: 0.92rem;"><?= Yii::$app->formatter->asCurrency($r['stop_loss']) ?></div>
                                    <div class="text-danger fw-semibold app-micro-note mt-1">-<?= $r['stop_loss_pct'] ?>% Risk</div>
                                <?php else: ?>
                                    <span class="badge bg-danger text-white badge-readable">Exit / Sell</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end app-num">
                                <?php if ($act === 'BUY' || $act === 'HOLD'): ?>
                                    <div class="d-flex flex-column gap-1 align-items-end">
                                        <div class="text-success fw-bold" style="font-size: 0.88rem;" title="TP1: Target Swing / Minimum 1.8R">
                                            <span class="badge bg-success text-white me-1 badge-readable" style="padding: 0.2rem 0.45rem !important;">TP1</span>
                                            <?= Yii::$app->formatter->asCurrency($r['target_1']) ?>
                                            <span class="fw-semibold">(+<?= $r['target_1_pct'] ?>%)</span>
                                        </div>
                                        <div class="text-primary fw-semibold" style="font-size: 0.83rem;" title="TP2: Target Runner 3.0R">
                                            <span class="badge bg-primary-subtle text-primary border me-1 badge-readable" style="padding: 0.18rem 0.45rem !important;">TP2</span>
                                            <?= Yii::$app->formatter->asCurrency($r['target_2']) ?>
                                            <span>(+<?= $r['target_2_pct'] ?>%)</span>
                                        </div>
                                        <?php if (!empty($r['target_3'])): ?>
                                            <div class="app-micro-note" title="TP3: Target Moonbag 4.2R">
                                                <span class="badge bg-warning-subtle text-dark border me-1 badge-readable" style="padding: 0.18rem 0.45rem !important;">TP3</span>
                                                <?= Yii::$app->formatter->asCurrency($r['target_3']) ?>
                                                <span>(+<?= $r['target_3_pct'] ?>%)</span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="app-micro-note">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center app-num">
                                <?php if (($r['rr_ratio'] ?? 0) > 0): ?>
                                    <span class="badge badge-readable bg-<?= $r['rr_ratio'] >= 2.0 ? 'success' : 'primary' ?>">
                                        <?= $r['rr_ratio'] ?>x
                                    </span>
                                <?php else: ?>
                                    <span class="app-micro-note">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center app-num">
                                <?php if ($r['rvol'] >= 1.5): ?>
                                    <span class="badge bg-warning text-dark badge-readable"><?= \app\helpers\SvgHelper::icon('fire') ?> <?= $r['rvol'] ?>x</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-dark border badge-readable"><?= $r['rvol'] ?>x</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center text-nowrap">
                                <div class="btn-group btn-group-sm">
                                    <?= Html::a(
                                        \app\helpers\SvgHelper::icon('eye') . ' Plan',
                                        $detailRoute,
                                        ['class' => 'btn btn-sm btn-primary px-3 py-1 fw-semibold', 'title' => 'Lihat Rencana Trading Presisi, Backtest & Learning MA']
                                    ) ?>
                                    <?= Html::a(
                                        \app\helpers\SvgHelper::icon('graph-up'),
                                        ['/stock/view', 'symbol' => $r['symbol']],
                                        ['class' => 'btn btn-sm btn-outline-secondary px-2 py-1', 'title' => 'Detail Saham Fundamental']
                                    ) ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
// Live client-side instant filtering on the table
document.getElementById('ma-table-search')?.addEventListener('input', function () {
    const filter = this.value.toLowerCase().trim();
    const rows = document.querySelectorAll('#ma-grid-table tbody tr');
    rows.forEach(row => {
        if (row.classList.contains('empty')) return;
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(filter) ? '' : 'none';
    });
});

// Copy symbols to clipboard with feedback
function copySymbolsText(text, label) {
    if (!text) return;
    navigator.clipboard.writeText(text).then(function() {
        const toast = document.getElementById('copy-toast');
        const toastText = document.getElementById('copy-toast-text');
        if (toast && toastText) {
            toastText.textContent = label + ' berhasil disalin ke clipboard!';
            toast.style.display = 'block';
            toast.classList.add('show');
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => { toast.style.display = 'none'; }, 200);
            }, 2500);
        }
    }).catch(function(err) {
        alert('Gagal menyalin: ' + err);
    });
}
</script>
