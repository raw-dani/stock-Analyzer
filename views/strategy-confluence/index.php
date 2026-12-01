<?php

/** @var yii\web\View $this */
/** @var array $results */
/** @var array $params */
/** @var array $stats */
/** @var array $symbols */
/** @var array $tvSymbols */
/** @var array $timeframes */
/** @var array $presets */
/** @var bool $useLearned */
/** @var array<int, array<string, mixed>> $learnedMap */

use app\services\ConfluenceBacktestService;
use yii\bootstrap5\Html;
use yii\helpers\Url;

$this->title = '🎯 Confluence Strategy Scanner (MA, RSI, MACD & Fibonacci)';
$this->params['breadcrumbs'][] = 'Strategy Confluence';

$symbolsStr = implode(', ', $symbols);
$tvSymbolsStr = implode(', ', $tvSymbols);
$useLearned = !empty($useLearned);
$learnedMap = $learnedMap ?? [];

$currentGet = Yii::$app->request->get();
$filterWith = fn(array $overrides) => Url::to(array_filter(
    array_merge(['/strategy-confluence/index'], $currentGet, ['useLearned' => $useLearned ? 1 : null], $overrides),
    fn($v) => $v !== null
));

$badgeAction = [
    'STRONG_BUY' => 'success',
    'BUY'        => 'primary',
    'HOLD'       => 'info text-white',
    'SELL'       => 'danger',
    'WAIT'       => 'secondary',
];
?>

<!-- 1. Unified App Hero Header -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
            <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 780px;">
                <div class="app-hero-icon text-danger flex-shrink-0" style="background: rgba(239, 68, 68, 0.12);">
                    <?= \app\helpers\SvgHelper::icon('crosshair') ?>
                </div>
                <div>
                    <h1 class="app-hero-title mb-2">
                        <?= Html::encode($this->title) ?>
                    </h1>
                    <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                        Sistem analisis <strong>Multi-Indikator &amp; Multi-Timeframe</strong>: Support/Resistance MA (SMA/EMA), RSI Oversold, MACD Momentum, dan Fibonacci Golden Pocket (61.8% &ndash; 78.6%) dengan Learning TP &amp; Kalibrasi MFE.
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
                            ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ((int) $params['timeframe'] === (int) $tfKey ? 'active' : '')]
                        ) ?>
                    <?php endforeach; ?>
                </div>

                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill shadow-sm px-3" data-bs-toggle="modal" data-bs-target="#tvModal" <?= empty($tvSymbols) ? 'disabled' : '' ?>>
                    <?= \app\helpers\SvgHelper::icon('tv') ?> TradingView (<?= count($tvSymbols) ?>)
                </button>

                <?= Html::a(
                    \app\helpers\SvgHelper::icon('download') . ' Ekspor CSV',
                    Url::to(array_merge(['/strategy-confluence/export'], $currentGet, ['useLearned' => $useLearned ? 1 : 0])),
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
<div class="row app-grid-wide mb-4">
    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['strategy' => 'all']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= $params['strategy'] === 'all' ? 'kpi-selected' : '' ?>">
            <div class="card-body p-2 p-md-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label">Total Saham Dianalisis</span>
                        <?= \app\helpers\SvgHelper::icon('grid', ['class' => 'text-primary']) ?>
                    </div>
                    <div class="kpi-value app-num text-dark"><?= number_format($stats['total']) ?></div>
                </div>
                <div class="app-micro-note fw-semibold"><?= \app\helpers\SvgHelper::icon('check2-circle', ['class' => 'text-primary me-1']) ?> Multi-Timeframe Scan</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['strategy' => 'confluence_buy']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-emerald <?= $params['strategy'] === 'confluence_buy' ? 'kpi-selected' : '' ?>">
            <div class="card-body p-2 p-md-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-success">Strong Buy Confluence</span>
                        <?= \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'text-success']) ?>
                    </div>
                    <div class="kpi-value app-num text-success"><?= number_format($stats['strongBuyCount']) ?></div>
                </div>
                <div class="app-micro-note text-success fw-semibold">Skor Konfluensi &ge; 75/100</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['strategy' => 'golden_pocket_a_plus']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-amber <?= in_array($params['strategy'], ['golden_pocket_a_plus', 'golden_fib_rsi', 'shakeout_low'], true) ? 'kpi-selected' : '' ?>">
            <div class="card-body p-2 p-md-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-warning-emphasis">A+ Golden Pocket Setup</span>
                        <?= \app\helpers\SvgHelper::icon('star-fill', ['class' => 'text-warning']) ?>
                    </div>
                    <div class="kpi-value app-num text-dark d-flex flex-wrap align-items-center gap-2">
                        <span><?= number_format($stats['aPlusCount'] ?? 0) ?></span>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning badge-readable">🎯 <?= $stats['goldenPocketCount'] ?> in Zone</span>
                    </div>
                </div>
                <div class="app-micro-note fw-semibold">Fib 0.618-0.786 + EMA50 + Pin Bar</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['strategy' => 'macd_bullish_cross']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-cyan <?= in_array($params['strategy'], ['macd_bullish_cross', 'oversold_bounce'], true) ? 'kpi-selected' : '' ?>">
            <div class="card-body p-2 p-md-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-cyan">MACD Cross / RSI</span>
                        <?= \app\helpers\SvgHelper::icon('graph-up-arrow', ['class' => 'text-info']) ?>
                    </div>
                    <div class="kpi-value app-num text-info"><?= number_format($stats['macdCrossCount']) ?> / <?= number_format($stats['oversoldCount']) ?></div>
                </div>
                <div class="app-micro-note fw-semibold">Golden Cross &amp; Oversold</div>
            </div>
        </a>
    </div>
</div>

<!-- 3. Unified Filter Card & Presets -->
<div class="card border-0 shadow-sm mb-4 filter-card-unified">
    <div class="card-header app-card-header filter-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="fw-bold text-dark" style="font-size: 0.95rem;">
            <?= \app\helpers\SvgHelper::icon('funnel', ['class' => 'text-primary me-1']) ?> Filter Multi-Indikator Confluence
        </div>
        <div class="app-micro-note">
            TF: <strong class="text-dark"><?= Html::encode($timeframes[(int) ($params['timeframe'] ?? 24)] ?? '1D') ?></strong>
        </div>
    </div>

    <!-- Preset Strategi Cepat -->
    <div class="bg-light border-bottom d-flex flex-wrap align-items-center preset-pills-bar app-preset-bar">
        <span class="preset-pills-title me-1">
            <?= \app\helpers\SvgHelper::icon('sliders2', ['class' => 'text-primary me-1']) ?> Preset Cepat:
        </span>
        <?php foreach ($presets as $pKey => $pLabel): ?>
            <?= Html::a(
                Html::encode($pLabel),
                $filterWith(['strategy' => $pKey]),
                ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($params['strategy'] === $pKey ? 'active' : '')]
            ) ?>
        <?php endforeach; ?>
    </div>

    <!-- Filter Form -->
    <div class="card-body p-3 p-md-4 filter-card-body">
        <form method="get" action="<?= Url::to(['/strategy-confluence/index']) ?>" class="row app-grid-wide align-items-end">
            <input type="hidden" name="strategy" value="<?= Html::encode($params['strategy']) ?>">
            <input type="hidden" name="timeframe" value="<?= Html::encode($params['timeframe']) ?>">

            <div class="col-xl-3 col-md-4 col-12">
                <label class="form-label mb-2">Cari Simbol</label>
                <input type="text" name="symbol" class="form-control form-control-sm text-uppercase" placeholder="misal: AAPL, NVDA" value="<?= Html::encode($params['symbol']) ?>">
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Min Skor Konfluensi</label>
                <select name="minScore" class="form-select form-select-sm">
                    <option value="0" <?= $params['minScore'] === 0 ? 'selected' : '' ?>>Semua Skor</option>
                    <option value="60" <?= $params['minScore'] === 60 ? 'selected' : '' ?>>Skor &ge; 60 (Buy Signal)</option>
                    <option value="75" <?= $params['minScore'] === 75 ? 'selected' : '' ?>>Skor &ge; 75 (High Quality)</option>
                    <option value="85" <?= $params['minScore'] === 85 ? 'selected' : '' ?>>Skor &ge; 85 (Ultra Confluence)</option>
                </select>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Minimal Risk/Reward</label>
                <select name="minRr" class="form-select form-select-sm">
                    <option value="0" <?= $params['minRr'] == 0.0 ? 'selected' : '' ?>>Semua R:R</option>
                    <option value="1.5" <?= $params['minRr'] == 1.5 ? 'selected' : '' ?>>R:R &ge; 1.5x</option>
                    <option value="2.0" <?= $params['minRr'] == 2.0 ? 'selected' : '' ?>>R:R &ge; 2.0x (Sangat Ideal)</option>
                    <option value="3.0" <?= $params['minRr'] == 3.0 ? 'selected' : '' ?>>R:R &ge; 3.0x</option>
                </select>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Bursa / Exchange</label>
                <select name="exchange" class="form-select form-select-sm">
                    <option value="" <?= empty($params['exchange']) ? 'selected' : '' ?>>Semua Bursa</option>
                    <option value="NASDAQ" <?= $params['exchange'] === 'NASDAQ' ? 'selected' : '' ?>>NASDAQ</option>
                    <option value="NYSE" <?= $params['exchange'] === 'NYSE' ? 'selected' : '' ?>>NYSE</option>
                </select>
            </div>

            <div class="col-xl-3 col-md-4 col-6">
                <label class="form-label mb-2">Urutan (Sort)</label>
                <select name="sort" class="form-select form-select-sm">
                    <option value="score" <?= $params['sort'] === 'score' ? 'selected' : '' ?>>Skor Tertinggi</option>
                    <option value="rr" <?= $params['sort'] === 'rr' ? 'selected' : '' ?>>Risk/Reward Ratio</option>
                    <option value="gain" <?= $params['sort'] === 'gain' ? 'selected' : '' ?>>Potensi Gain TP1</option>
                    <option value="rsi" <?= $params['sort'] === 'rsi' ? 'selected' : '' ?>>RSI Terendah (Oversold)</option>
                    <option value="rvol" <?= $params['sort'] === 'rvol' ? 'selected' : '' ?>>Volume RVOL Tertinggi</option>
                </select>
            </div>

            <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-3 pt-2 border-top">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="form-check form-switch mb-0">
                        <?= Html::checkbox('useLearned', $useLearned, [
                            'class' => 'form-check-input', 'id' => 'scUseLearnedCheck', 'value' => '1', 'uncheck' => '0',
                            'onchange' => 'this.form.submit()',
                        ]) ?>
                        <label class="form-check-label text-primary" for="scUseLearnedCheck" title="Gunakan Setup Optimal &amp; Kalibrasi MFE Target Profit terbaik per saham">
                            ✨ Setup Terpelajari (Kalibrasi MFE TP1/TP2/TP3)
                        </label>
                    </div>
                    <?php if (!empty($learnedMap)): ?>
                        <span class="badge bg-info-subtle text-dark border badge-readable"><?= count($learnedMap) ?> saham terlatih pada TF ini</span>
                    <?php endif; ?>
                </div>
                <div class="d-flex gap-2">
                    <a href="<?= Url::to(['/strategy-confluence/index']) ?>" class="btn btn-outline-secondary btn-sm px-3" title="Reset Filter">
                        <?= \app\helpers\SvgHelper::icon('arrow-counterclockwise') ?> Reset
                    </a>
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold shadow-sm">
                        <?= \app\helpers\SvgHelper::icon('search') ?> Pindai Pasar
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- 4. Tabel Hasil Scanner Unified -->
<div class="table-card-unified">
    <div class="table-card-header px-3 px-md-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h5 class="mb-1 fw-bold text-dark d-flex align-items-center gap-2 flex-wrap">
                <span><?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-1']) ?> Peluang Saham Terkonfirmasi</span>
                <span class="badge bg-secondary badge-readable"><?= count($results) ?> Saham</span>
                <?php if ($useLearned): ?>
                    <span class="badge bg-primary-subtle text-primary border border-primary badge-readable">Mode Adaptif Terpelajari</span>
                <?php endif; ?>
            </h5>
            <div class="app-micro-note">Menampilkan <?= count($results) ?> saham teranalisis multi-timeframe</div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge bg-success-subtle text-success border border-success badge-readable">Skor &ge; 75: Strong Buy</span>
            <span class="badge bg-primary-subtle text-primary border border-primary badge-readable">Skor &ge; 60: Buy</span>
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning badge-readable">Golden Pocket: 61.8%</span>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-unified table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th style="min-width: 195px;">Simbol / Emiten</th>
                    <th class="text-end" style="min-width: 125px;">Harga Saat Ini</th>
                    <th style="min-width: 175px;">Skor Konfluensi</th>
                    <th style="min-width: 235px;">Aksi &amp; Sinyal</th>
                    <th style="min-width: 165px;">Support / MA</th>
                    <th class="text-center" style="min-width: 135px;">RSI (14)</th>
                    <th style="min-width: 145px;">MACD</th>
                    <th style="min-width: 160px;">Fibonacci Retrace</th>
                    <th style="min-width: 165px;">Area Beli (Entry)</th>
                    <th class="text-end" style="min-width: 125px;">Stop Loss</th>
                    <th class="text-end" style="min-width: 210px;">Target TP1 / TP2 / TP3</th>
                    <th class="text-center" style="min-width: 95px;">R:R</th>
                    <th class="text-center" style="min-width: 115px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($results)): ?>
                    <tr>
                        <td colspan="13" class="text-center py-5">
                            <?= \app\helpers\SvgHelper::icon('inbox', ['class' => 'display-6 text-secondary d-block mb-3 mx-auto']) ?>
                            <strong class="d-block fs-6 text-dark mb-1">Tidak ada saham yang sesuai dengan kriteria filter confluence yang dipilih.</strong>
                            <p class="app-micro-note mb-0">Coba ubah preset strategi atau turunkan nilai Min Skor Konfluensi.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($results as $r): ?>
                        <?php $learnedInfo = $learnedMap[(int) ($r['stock_id'] ?? 0)] ?? null; ?>
                        <tr>
                            <!-- Simbol & Nama -->
                            <td>
                                <div class="d-flex flex-column align-items-start gap-1">
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <?= Html::a(Html::encode($r['symbol']), ['/strategy-confluence/detail', 'symbol' => $r['symbol'], 'timeframe' => $params['timeframe']], ['class' => 'text-decoration-none text-primary fw-bold fs-6']) ?>
                                        <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($r['exchange']) ?></span>
                                    </div>
                                    <div class="app-micro-note text-truncate" style="max-width: 175px;" title="<?= Html::encode($r['name']) ?>">
                                        <?= Html::encode($r['name']) ?>
                                    </div>
                                    <?php if ($learnedInfo !== null): ?>
                                        <span class="badge bg-warning-subtle text-dark border border-warning badge-readable" title="Profil terlatih terbaik: Min Skor <?= (int) $learnedInfo['min_score'] ?> &bull; <?= Html::encode(ConfluenceBacktestService::getTpLabel((string) $learnedInfo['tp_model'])) ?>">
                                            🧠 &ge;<?= (int) $learnedInfo['min_score'] ?> &bull; <?= Html::encode(strtoupper((string) $learnedInfo['tp_model'])) ?> (<?= number_format((float) $learnedInfo['certainty_score'], 0) ?>%)
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- Harga Saat Ini -->
                            <td class="text-end app-num">
                                <div class="fw-bold text-dark" style="font-size: 0.96rem;">$<?= number_format((float) $r['current_price'], 2) ?></div>
                                <div class="app-micro-note">RVOL: <strong class="text-dark"><?= $r['rvol'] ?>x</strong></div>
                            </td>

                            <!-- Skor Konfluensi -->
                            <td class="app-num">
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <div class="progress flex-grow-1" style="height: 8px; min-width: 55px;">
                                        <div class="progress-bar <?= $r['confluence_score'] >= 75 ? 'bg-success' : ($r['confluence_score'] >= 60 ? 'bg-primary' : 'bg-warning') ?>"
                                             role="progressbar" style="width: <?= (int) $r['confluence_score'] ?>%;"></div>
                                    </div>
                                    <span class="badge <?= $r['confluence_score'] >= 75 ? 'bg-success' : ($r['confluence_score'] >= 60 ? 'bg-primary' : 'bg-secondary') ?> badge-readable">
                                        <?= (int) $r['confluence_score'] ?>/100
                                    </span>
                                </div>
                                <div class="app-micro-note">
                                    Higher TF: <span class="fw-bold <?= $r['higher_tf_trend'] === 'BULLISH' ? 'text-success' : ($r['higher_tf_trend'] === 'BEARISH' ? 'text-danger' : 'text-dark') ?>"><?= Html::encode($r['higher_tf_trend']) ?></span>
                                </div>
                            </td>

                            <!-- Aksi & Sinyal -->
                            <td>
                                <div class="d-flex flex-column align-items-start gap-1">
                                    <div class="d-flex flex-wrap align-items-center gap-1">
                                        <span class="badge bg-<?= $badgeAction[$r['action']] ?? 'secondary' ?> badge-readable">
                                            <?= Html::encode($r['action']) ?>
                                        </span>
                                        <?php if (!empty($r['is_a_plus_setup'])): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning badge-readable">
                                                🏆 A+ Setup
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!empty($r['learned_match'])): ?>
                                            <span class="badge bg-success-subtle text-success border border-success badge-readable">
                                                ✓ Match Terpelajari
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="fw-semibold text-dark" style="font-size: 0.85rem; line-height: 1.4; white-space: normal; max-width: 245px;">
                                        <?= Html::encode($r['signal_title']) ?>
                                    </div>
                                </div>
                            </td>

                            <!-- Support & MA -->
                            <td class="app-num">
                                <div class="d-flex flex-column align-items-start gap-1">
                                    <div class="fw-semibold text-dark" style="font-size: 0.9rem;">
                                        $<?= number_format((float) $r['support'], 2) ?>
                                        <?php if (!empty($r['is_shakeout_low'])): ?>
                                            <span class="badge bg-warning text-dark border border-warning badge-readable ms-1" title="Liquidity sweep <?= $r['shakeout_undercut_pct'] ?? 0 ?>% di bawah support">
                                                ⚡ Sweep <?= $r['shakeout_undercut_pct'] ?? 0 ?>%
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="app-micro-note">
                                        EMA20: $<?= $r['ema_20'] ? number_format((float) $r['ema_20'], 2) : '—' ?>
                                    </div>
                                </div>
                            </td>

                            <!-- RSI (14) -->
                            <td class="text-center app-num">
                                <div class="d-flex flex-column align-items-center gap-1">
                                    <span class="badge badge-readable <?= $r['rsi'] <= 30 ? 'bg-success text-white' : ($r['rsi'] <= 40 ? 'bg-success-subtle text-success border border-success' : ($r['rsi'] >= 70 ? 'bg-danger text-white' : 'bg-light text-dark border')) ?>">
                                        <?= $r['rsi'] ?>
                                    </span>
                                    <div class="app-micro-note">
                                        <?= Html::encode($r['rsi_status']) ?>
                                    </div>
                                </div>
                            </td>

                            <!-- MACD -->
                            <td class="app-num">
                                <div class="d-flex flex-column align-items-start gap-1">
                                    <div class="fw-bold <?= $r['macd'] >= 0 ? 'text-success' : 'text-danger' ?>" style="font-size: 0.9rem;">
                                        <?= $r['macd'] ?>
                                    </div>
                                    <?php if ($r['macd_cross'] === 'BULLISH_CROSS'): ?>
                                        <span class="badge bg-success-subtle text-success border border-success badge-readable">
                                            <?= \app\helpers\SvgHelper::icon('arrow-up-circle-fill') ?> Bullish Cross
                                        </span>
                                    <?php elseif ($r['macd_cross'] === 'BEARISH_CROSS'): ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger badge-readable">
                                            <?= \app\helpers\SvgHelper::icon('arrow-down-circle-fill') ?> Bearish Cross
                                        </span>
                                    <?php else: ?>
                                        <span class="app-micro-note">Hist: <?= $r['macd_hist'] ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- Fibonacci Retracement -->
                            <td class="app-num">
                                <div class="d-flex flex-column align-items-start gap-1">
                                    <div class="fw-semibold text-dark" style="font-size: 0.9rem;"><?= $r['retrace_pct'] ?>%</div>
                                    <?php if (!empty($r['is_a_plus_setup'])): ?>
                                        <span class="badge bg-warning text-dark badge-readable" title="Golden Pocket Confluence + Pin Bar">
                                            <?= \app\helpers\SvgHelper::icon('star-fill') ?> GP + Pin Bar
                                        </span>
                                    <?php elseif (!empty($r['in_golden_pocket'])): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning badge-readable">
                                            <?= \app\helpers\SvgHelper::icon('star-fill') ?> 0.618 - 0.786
                                        </span>
                                    <?php else: ?>
                                        <span class="app-micro-note">Swing: $<?= number_format((float) $r['swing_low'], 2) ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- Area Beli (Entry) -->
                            <td class="app-num">
                                <span class="badge bg-primary-subtle text-primary border border-primary font-monospace badge-readable">
                                    <?= Html::encode($r['entry_range']) ?>
                                </span>
                            </td>

                            <!-- Stop Loss -->
                            <td class="text-end app-num">
                                <div class="fw-bold text-danger" style="font-size: 0.9rem;">$<?= number_format((float) $r['stop_loss'], 2) ?></div>
                                <div class="app-micro-note text-danger fw-semibold">-<?= $r['stop_loss_pct'] ?>%</div>
                            </td>

                            <!-- Target TP1 / TP2 / TP3 -->
                            <td class="text-end app-num">
                                <div class="d-flex flex-column gap-1 align-items-end">
                                    <div class="text-success fw-bold" style="font-size: 0.88rem;">
                                        <span class="badge bg-success text-white me-1 badge-readable" style="padding: 0.2rem 0.45rem !important;">TP1</span>
                                        $<?= number_format((float) $r['target_1'], 2) ?>
                                        <span class="fw-semibold">(+<?= $r['target_1_pct'] ?>%)</span>
                                        <?php if (!empty($r['tp_calibrated'])): ?>
                                            <span class="badge bg-success-subtle text-success border border-success badge-readable ms-1" style="padding: 0.16rem 0.4rem !important;">✨ MFE</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-primary fw-semibold" style="font-size: 0.83rem;">
                                        <span class="badge bg-primary-subtle text-primary border me-1 badge-readable" style="padding: 0.18rem 0.45rem !important;">TP2</span>
                                        $<?= number_format((float) $r['target_2'], 2) ?>
                                    </div>
                                    <div style="font-size: 0.8rem; color: #334155;">
                                        <span class="badge bg-warning-subtle text-dark border me-1 badge-readable" style="padding: 0.18rem 0.45rem !important;">TP3</span>
                                        $<?= number_format((float) ($r['target_3'] ?? $r['target_2']), 2) ?>
                                    </div>
                                </div>
                            </td>

                            <!-- Risk / Reward -->
                            <td class="text-center app-num">
                                <span class="badge <?= $r['rr_ratio'] >= 2.0 ? 'bg-success' : 'bg-primary' ?> badge-readable">
                                    <?= $r['rr_ratio'] ?>x
                                </span>
                            </td>

                            <!-- Aksi Buka Detail -->
                            <td class="text-center">
                                <?= Html::a(
                                    \app\helpers\SvgHelper::icon('graph-up-arrow') . ' Detail',
                                    ['/strategy-confluence/detail', 'symbol' => $r['symbol'], 'timeframe' => $params['timeframe']],
                                    ['class' => 'btn btn-sm btn-primary px-3 py-1 shadow-sm text-nowrap']
                                ) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
