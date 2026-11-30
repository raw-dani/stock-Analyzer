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
    'STRONG_BUY' => 'success shadow-sm',
    'BUY'        => 'primary shadow-sm',
    'HOLD'       => 'info text-white shadow-sm',
    'SELL'       => 'danger shadow-sm',
    'WAIT'       => 'secondary',
];
?>

<!-- 1. Unified App Hero Header -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="app-hero-icon text-danger rounded-3 d-flex align-items-center justify-content-center" style="width: 44px; height: 44px; background: rgba(239, 68, 68, 0.1);">
                    <?= \app\helpers\SvgHelper::icon('crosshair') ?>
                </div>
                <div>
                    <h1 class="app-hero-title h4 fw-bold mb-1 text-dark">
                        <?= Html::encode($this->title) ?>
                    </h1>
                    <p class="app-hero-desc small text-muted mb-0">
                        Sistem analisis <strong>Multi-Indikator &amp; Multi-Timeframe</strong>: Support/Resistance MA (SMA/EMA), RSI Oversold, MACD Momentum, dan Fibonacci Golden Pocket (61.8% - 78.6%) dengan Learning TP &amp; Kalibrasi MFE.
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
                            ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ((int) $params['timeframe'] === (int) $tfKey ? 'active btn-primary text-white shadow-sm' : 'btn-light text-secondary border-0')]
                        ) ?>
                    <?php endforeach; ?>
                </div>

                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill shadow-xs" data-bs-toggle="modal" data-bs-target="#tvModal" <?= empty($tvSymbols) ? 'disabled' : '' ?>>
                    <?= \app\helpers\SvgHelper::icon('tv') ?> TradingView (<?= count($tvSymbols) ?>)
                </button>

                <?= Html::a(
                    \app\helpers\SvgHelper::icon('download') . ' Ekspor CSV',
                    Url::to(array_merge(['/strategy-confluence/export'], $currentGet, ['useLearned' => $useLearned ? 1 : 0])),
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
    <div class="col-6 col-md-3">
        <a href="<?= $filterWith(['strategy' => 'all']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= $params['strategy'] === 'all' ? 'kpi-selected border border-primary' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div class="kpi-header d-flex justify-content-between align-items-center mb-1">
                    <span class="kpi-label small fw-bold text-uppercase text-muted">Total Saham Dianalisis</span>
                    <?= \app\helpers\SvgHelper::icon('grid', ['class' => 'text-muted']) ?>
                </div>
                <div class="kpi-value h3 fw-bold mb-1 text-dark"><?= number_format($stats['total']) ?></div>
                <div class="kpi-subtext small text-muted"><?= \app\helpers\SvgHelper::icon('check2-circle', ['class' => 'text-primary']) ?> Multi-Timeframe Scan</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= $filterWith(['strategy' => 'confluence_buy']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-emerald <?= $params['strategy'] === 'confluence_buy' ? 'kpi-selected border border-success' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div class="kpi-header d-flex justify-content-between align-items-center mb-1">
                    <span class="kpi-label small fw-bold text-uppercase text-success">Strong Buy Confluence</span>
                    <?= \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'text-success']) ?>
                </div>
                <div class="kpi-value h3 fw-bold mb-1 text-success"><?= number_format($stats['strongBuyCount']) ?></div>
                <div class="kpi-subtext small text-success">Skor Konfluensi &ge; 75/100</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= $filterWith(['strategy' => 'golden_pocket_a_plus']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-amber <?= in_array($params['strategy'], ['golden_pocket_a_plus', 'golden_fib_rsi', 'shakeout_low'], true) ? 'kpi-selected border border-warning' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div class="kpi-header d-flex justify-content-between align-items-center mb-1">
                    <span class="kpi-label small fw-bold text-uppercase text-warning-emphasis">A+ Golden Pocket Setup</span>
                    <?= \app\helpers\SvgHelper::icon('star-fill', ['class' => 'text-warning']) ?>
                </div>
                <div class="kpi-value h3 fw-bold mb-1 text-dark">
                    <?= number_format($stats['aPlusCount'] ?? 0) ?>
                    <span class="badge bg-warning-subtle text-warning-emphasis fs-7 ms-1">🎯 <?= $stats['goldenPocketCount'] ?> in Zone</span>
                </div>
                <div class="kpi-subtext small text-muted">Fib 0.618-0.786 + EMA50 + Pin Bar</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-3">
        <a href="<?= $filterWith(['strategy' => 'macd_bullish_cross']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-cyan <?= in_array($params['strategy'], ['macd_bullish_cross', 'oversold_bounce'], true) ? 'kpi-selected border border-info' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between">
                <div class="kpi-header d-flex justify-content-between align-items-center mb-1">
                    <span class="kpi-label small fw-bold text-uppercase text-cyan">MACD Cross / RSI</span>
                    <?= \app\helpers\SvgHelper::icon('graph-up-arrow', ['class' => 'text-info']) ?>
                </div>
                <div class="kpi-value h3 fw-bold mb-1 text-info"><?= number_format($stats['macdCrossCount']) ?> / <?= number_format($stats['oversoldCount']) ?></div>
                <div class="kpi-subtext small text-muted">Golden Cross &amp; Oversold</div>
            </div>
        </a>
    </div>
</div>

<!-- 3. Unified Filter Card & Presets -->
<div class="card border-0 shadow-sm mb-4 filter-card-unified">
    <!-- Preset Strategi Cepat -->
    <div class="card-header bg-white border-bottom py-2 px-3 filter-card-header">
        <div class="preset-pills-bar d-flex flex-wrap align-items-center gap-1 mb-0">
            <span class="small fw-bold text-muted me-2"><?= \app\helpers\SvgHelper::icon('sliders2', ['class' => 'text-primary']) ?> Preset Cepat:</span>
            <?php foreach ($presets as $pKey => $pLabel): ?>
                <?= Html::a(
                    Html::encode($pLabel),
                    $filterWith(['strategy' => $pKey]),
                    ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($params['strategy'] === $pKey ? 'active btn-primary text-white border-primary shadow-sm' : 'btn-light text-secondary border')]
                ) ?>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Filter Form -->
    <div class="card-body p-3 filter-card-body">
        <form method="get" action="<?= Url::to(['/strategy-confluence/index']) ?>" class="row g-3 align-items-end">
            <input type="hidden" name="strategy" value="<?= Html::encode($params['strategy']) ?>">
            <input type="hidden" name="timeframe" value="<?= Html::encode($params['timeframe']) ?>">

            <div class="col-lg-3 col-md-6 col-12">
                <label class="form-label small fw-bold text-dark mb-1">Cari Simbol</label>
                <input type="text" name="symbol" class="form-control form-control-sm text-uppercase" placeholder="misal: AAPL, NVDA" value="<?= Html::encode($params['symbol']) ?>">
            </div>

            <div class="col-lg-2 col-md-3 col-6">
                <label class="form-label small fw-bold text-dark mb-1">Min Skor Konfluensi</label>
                <select name="minScore" class="form-select form-select-sm">
                    <option value="0" <?= $params['minScore'] === 0 ? 'selected' : '' ?>>Semua Skor</option>
                    <option value="60" <?= $params['minScore'] === 60 ? 'selected' : '' ?>>Skor &ge; 60 (Buy Signal)</option>
                    <option value="75" <?= $params['minScore'] === 75 ? 'selected' : '' ?>>Skor &ge; 75 (High Quality)</option>
                    <option value="85" <?= $params['minScore'] === 85 ? 'selected' : '' ?>>Skor &ge; 85 (Ultra Confluence)</option>
                </select>
            </div>

            <div class="col-lg-2 col-md-3 col-6">
                <label class="form-label small fw-bold text-dark mb-1">Minimal Risk/Reward</label>
                <select name="minRr" class="form-select form-select-sm">
                    <option value="0" <?= $params['minRr'] == 0.0 ? 'selected' : '' ?>>Semua R:R</option>
                    <option value="1.5" <?= $params['minRr'] == 1.5 ? 'selected' : '' ?>>R:R &ge; 1.5x</option>
                    <option value="2.0" <?= $params['minRr'] == 2.0 ? 'selected' : '' ?>>R:R &ge; 2.0x (Sangat Ideal)</option>
                    <option value="3.0" <?= $params['minRr'] == 3.0 ? 'selected' : '' ?>>R:R &ge; 3.0x</option>
                </select>
            </div>

            <div class="col-lg-2 col-md-6 col-6">
                <label class="form-label small fw-bold text-dark mb-1">Bursa / Exchange</label>
                <select name="exchange" class="form-select form-select-sm">
                    <option value="" <?= empty($params['exchange']) ? 'selected' : '' ?>>Semua Bursa</option>
                    <option value="NASDAQ" <?= $params['exchange'] === 'NASDAQ' ? 'selected' : '' ?>>NASDAQ</option>
                    <option value="NYSE" <?= $params['exchange'] === 'NYSE' ? 'selected' : '' ?>>NYSE</option>
                </select>
            </div>

            <div class="col-lg-3 col-md-6 col-6">
                <label class="form-label small fw-bold text-dark mb-1">Urutan (Sort)</label>
                <select name="sort" class="form-select form-select-sm">
                    <option value="score" <?= $params['sort'] === 'score' ? 'selected' : '' ?>>Skor Tertinggi</option>
                    <option value="rr" <?= $params['sort'] === 'rr' ? 'selected' : '' ?>>Risk/Reward Ratio</option>
                    <option value="gain" <?= $params['sort'] === 'gain' ? 'selected' : '' ?>>Potensi Gain TP1</option>
                    <option value="rsi" <?= $params['sort'] === 'rsi' ? 'selected' : '' ?>>RSI Terendah (Oversold)</option>
                    <option value="rvol" <?= $params['sort'] === 'rvol' ? 'selected' : '' ?>>Volume RVOL Tertinggi</option>
                </select>
            </div>

            <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                <div class="form-check form-switch mb-0">
                    <?= Html::checkbox('useLearned', $useLearned, [
                        'class' => 'form-check-input', 'id' => 'scUseLearnedCheck', 'value' => '1', 'uncheck' => '0',
                        'onchange' => 'this.form.submit()',
                    ]) ?>
                    <label class="form-check-label small fw-bold text-primary" for="scUseLearnedCheck" title="Gunakan Setup Optimal &amp; Kalibrasi MFE Target Profit terbaik per saham">
                        ✨ Setup Terpelajari (Kalibrasi MFE TP1/TP2/TP3)
                    </label>
                    <?php if (!empty($learnedMap)): ?>
                        <span class="badge bg-info-subtle text-dark border ms-1"><?= count($learnedMap) ?> saham terlatih pada TF ini</span>
                    <?php endif; ?>
                </div>
                <div class="d-flex gap-2">
                    <a href="<?= Url::to(['/strategy-confluence/index']) ?>" class="btn btn-outline-secondary btn-sm" title="Reset Filter">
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
    <div class="table-card-header">
        <div>
            <h5 class="mb-0">
                <?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-1']) ?> Peluang Saham Terkonfirmasi
                <?php if ($useLearned): ?>
                    <span class="badge bg-primary-subtle text-primary border border-primary ms-2 fs-7">Mode Adaptif Terpelajari</span>
                <?php endif; ?>
            </h5>
            <small class="text-muted">Menampilkan <?= count($results) ?> saham teranalisis multi-timeframe</small>
        </div>
        <div class="small text-muted">
            <span class="badge bg-success-subtle text-success border border-success-subtle me-1">Skor &ge; 75: Strong Buy</span>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle me-1">Skor &ge; 60: Buy</span>
            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Golden Pocket: 61.8%</span>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-unified table-hover align-middle mb-0">
            <thead class="table-light text-secondary small text-uppercase">
                <tr>
                    <th>Simbol / Emiten</th>
                    <th>Harga Saat Ini</th>
                    <th>Skor Konfluensi</th>
                    <th>Aksi &amp; Sinyal</th>
                    <th>Support / MA</th>
                    <th>RSI (14)</th>
                    <th>MACD</th>
                    <th>Fibonacci Retrace</th>
                    <th>Area Beli (Entry)</th>
                    <th>Stop Loss</th>
                    <th>Target TP1 (TP2/TP3)</th>
                    <th>R:R</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($results)): ?>
                    <tr>
                        <td colspan="13" class="text-center py-5 text-muted">
                            <?= \app\helpers\SvgHelper::icon('inbox', ['class' => 'fs-1 d-block mb-2 text-secondary opacity-50']) ?>
                            Tidak ada saham yang sesuai dengan kriteria filter confluence yang dipilih.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($results as $r): ?>
                        <?php $learnedInfo = $learnedMap[(int) ($r['stock_id'] ?? 0)] ?? null; ?>
                        <tr>
                            <!-- Simbol & Nama -->
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div>
                                        <div class="fw-bold text-dark">
                                            <?= Html::a(Html::encode($r['symbol']), ['/strategy-confluence/detail', 'symbol' => $r['symbol'], 'timeframe' => $params['timeframe']], ['class' => 'text-decoration-none text-primary fw-bold']) ?>
                                            <span class="badge bg-light text-secondary border small ms-1"><?= Html::encode($r['exchange']) ?></span>
                                        </div>
                                        <div class="text-muted text-truncate small" style="max-width: 140px;" title="<?= Html::encode($r['name']) ?>">
                                            <?= Html::encode($r['name']) ?>
                                        </div>
                                        <?php if ($learnedInfo !== null): ?>
                                            <span class="badge bg-warning-subtle text-dark border border-warning mt-1" style="font-size:0.65rem;" title="Profil terlatih terbaik: Min Skor <?= (int) $learnedInfo['min_score'] ?> &bull; <?= Html::encode(ConfluenceBacktestService::getTpLabel((string) $learnedInfo['tp_model'])) ?>">
                                                🧠 &ge;<?= (int) $learnedInfo['min_score'] ?> &bull; <?= Html::encode(strtoupper((string) $learnedInfo['tp_model'])) ?> (<?= number_format((float) $learnedInfo['certainty_score'], 0) ?>%)
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>

                            <!-- Harga Saat Ini -->
                            <td>
                                <div class="fw-bold text-dark">$<?= number_format((float) $r['current_price'], 2) ?></div>
                                <div class="small text-muted">RVOL: <?= $r['rvol'] ?>x</div>
                            </td>

                            <!-- Skor Konfluensi -->
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height: 6px; width: 50px;">
                                        <div class="progress-bar <?= $r['confluence_score'] >= 75 ? 'bg-success' : ($r['confluence_score'] >= 60 ? 'bg-primary' : 'bg-warning') ?>"
                                             role="progressbar" style="width: <?= (int) $r['confluence_score'] ?>%;"></div>
                                    </div>
                                    <span class="badge <?= $r['confluence_score'] >= 75 ? 'bg-success' : ($r['confluence_score'] >= 60 ? 'bg-primary' : 'bg-secondary') ?> fs-7">
                                        <?= (int) $r['confluence_score'] ?>/100
                                    </span>
                                </div>
                                <div class="small text-muted mt-1" style="font-size: 0.72rem;">
                                    Higher TF: <span class="fw-semibold <?= $r['higher_tf_trend'] === 'BULLISH' ? 'text-success' : ($r['higher_tf_trend'] === 'BEARISH' ? 'text-danger' : 'text-muted') ?>"><?= Html::encode($r['higher_tf_trend']) ?></span>
                                </div>
                            </td>

                            <!-- Aksi & Sinyal -->
                            <td>
                                <span class="badge bg-<?= $badgeAction[$r['action']] ?? 'secondary' ?> mb-1">
                                    <?= Html::encode($r['action']) ?>
                                </span>
                                <?php if (!empty($r['is_a_plus_setup'])): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle mb-1" style="font-size: 0.65rem;">
                                        🏆 A+ Setup
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($r['learned_match'])): ?>
                                    <span class="badge bg-success-subtle text-success border border-success mb-1" style="font-size: 0.65rem;">
                                        ✓ Match Terpelajari
                                    </span>
                                <?php endif; ?>
                                <div class="small text-dark fw-semibold"><?= Html::encode($r['signal_title']) ?></div>
                            </td>

                            <!-- Support & MA -->
                            <td>
                                <div class="small fw-semibold text-dark">
                                    $<?= number_format((float) $r['support'], 2) ?>
                                    <?php if (!empty($r['is_shakeout_low'])): ?>
                                        <span class="badge bg-warning text-dark border border-warning ms-1" style="font-size: 0.65rem;" title="Liquidity sweep <?= $r['shakeout_undercut_pct'] ?? 0 ?>% di bawah support">
                                            ⚡ Sweep <?= $r['shakeout_undercut_pct'] ?? 0 ?>%
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="small text-muted" style="font-size: 0.72rem;">
                                    EMA20: $<?= $r['ema_20'] ? number_format((float) $r['ema_20'], 2) : '—' ?>
                                </div>
                            </td>

                            <!-- RSI (14) -->
                            <td>
                                <span class="badge <?= $r['rsi'] <= 30 ? 'bg-success text-white' : ($r['rsi'] <= 40 ? 'bg-success-subtle text-success border border-success' : ($r['rsi'] >= 70 ? 'bg-danger text-white' : 'bg-light text-dark border')) ?>">
                                    <?= $r['rsi'] ?>
                                </span>
                                <div class="small text-muted mt-1" style="font-size: 0.72rem;">
                                    <?= Html::encode($r['rsi_status']) ?>
                                </div>
                            </td>

                            <!-- MACD -->
                            <td>
                                <div class="small fw-semibold <?= $r['macd'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                    <?= $r['macd'] ?>
                                </div>
                                <?php if ($r['macd_cross'] === 'BULLISH_CROSS'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success" style="font-size: 0.65rem;">
                                        <?= \app\helpers\SvgHelper::icon('arrow-up-circle-fill') ?> Bullish Cross
                                    </span>
                                <?php elseif ($r['macd_cross'] === 'BEARISH_CROSS'): ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger" style="font-size: 0.65rem;">
                                        <?= \app\helpers\SvgHelper::icon('arrow-down-circle-fill') ?> Bearish Cross
                                    </span>
                                <?php else: ?>
                                    <span class="small text-muted" style="font-size: 0.7rem;">Hist: <?= $r['macd_hist'] ?></span>
                                <?php endif; ?>
                            </td>

                            <!-- Fibonacci Retracement -->
                            <td>
                                <div class="small fw-semibold text-dark"><?= $r['retrace_pct'] ?>%</div>
                                <?php if (!empty($r['is_a_plus_setup'])): ?>
                                    <span class="badge bg-warning text-dark shadow-sm" style="font-size: 0.65rem;" title="Golden Pocket Confluence + Pin Bar">
                                        <?= \app\helpers\SvgHelper::icon('star-fill') ?> GP + Pin Bar
                                    </span>
                                <?php elseif (!empty($r['in_golden_pocket'])): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle shadow-sm" style="font-size: 0.65rem;">
                                        <?= \app\helpers\SvgHelper::icon('star-fill') ?> 0.618 - 0.786
                                    </span>
                                <?php else: ?>
                                    <span class="small text-muted" style="font-size: 0.7rem;">Swing: $<?= number_format((float) $r['swing_low'], 2) ?></span>
                                <?php endif; ?>
                            </td>

                            <!-- Area Beli (Entry) -->
                            <td>
                                <span class="badge bg-primary-subtle text-primary border border-primary font-monospace">
                                    <?= Html::encode($r['entry_range']) ?>
                                </span>
                            </td>

                            <!-- Stop Loss -->
                            <td>
                                <div class="fw-bold text-danger">$<?= number_format((float) $r['stop_loss'], 2) ?></div>
                                <div class="small text-danger" style="font-size: 0.72rem;">-<?= $r['stop_loss_pct'] ?>%</div>
                            </td>

                            <!-- Target TP1 / TP2 / TP3 -->
                            <td>
                                <div class="fw-bold text-success">
                                    $<?= number_format((float) $r['target_1'], 2) ?>
                                    <?php if (!empty($r['tp_calibrated'])): ?>
                                        <span class="badge bg-success-subtle text-success border border-success" style="font-size:0.6rem;">✨ MFE</span>
                                    <?php endif; ?>
                                </div>
                                <div class="small text-success" style="font-size: 0.72rem;">+<?= $r['target_1_pct'] ?>%</div>
                                <div class="small text-muted" style="font-size: 0.68rem;">
                                    TP2: $<?= number_format((float) $r['target_2'], 2) ?> | TP3: $<?= number_format((float) ($r['target_3'] ?? $r['target_2']), 2) ?>
                                </div>
                            </td>

                            <!-- Risk / Reward -->
                            <td>
                                <span class="badge <?= $r['rr_ratio'] >= 2.0 ? 'bg-success' : 'bg-primary' ?> fs-7">
                                    <?= $r['rr_ratio'] ?>x
                                </span>
                            </td>

                            <!-- Aksi Buka Detail -->
                            <td class="text-center">
                                <?= Html::a(
                                    \app\helpers\SvgHelper::icon('graph-up-arrow') . ' Detail',
                                    ['/strategy-confluence/detail', 'symbol' => $r['symbol'], 'timeframe' => $params['timeframe']],
                                    ['class' => 'btn btn-sm btn-outline-primary shadow-sm text-nowrap']
                                ) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
