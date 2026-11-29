<?php

use app\services\StochasticService;
use yii\helpers\Html;
use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var array $results */
/** @var array $params */
/** @var array $stats */
/** @var array $sectors */
/** @var array $symbols */
/** @var array $tvSymbols */
/** @var bool $fromCache */
/** @var bool $useLearned */
/** @var array $learnedMap */
/** @var array $timeframes */
/** @var array $presets */

$this->title = 'Scanner Sinyal Stochastic Oscillator & Adaptive Learning';
$currentTfLabel = $timeframes[$params['timeframe']] ?? '1 Hari (Daily)';
$learnedCount = count($learnedMap);
?>

<style>
    .stoch-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 55%, #312e81 100%);
        color: #f8fafc;
        border-radius: 14px;
        padding: 22px 26px;
        margin-bottom: 18px;
        box-shadow: 0 10px 25px rgba(15, 23, 42, 0.16);
    }
    .stoch-kpi-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 14px 16px;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
        height: 100%;
    }
    .stoch-kpi-label {
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        font-weight: 600;
    }
    .stoch-kpi-value {
        font-size: 24px;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.2;
        margin-top: 4px;
    }
    .preset-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 12px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 600;
        text-decoration: none;
        border: 1px solid #cbd5e1;
        background: #fff;
        color: #334155;
        transition: all 0.15s ease;
    }
    .preset-pill:hover {
        background: #f1f5f9;
        color: #0f172a;
        border-color: #94a3b8;
    }
    .preset-pill.active {
        background: #312e81;
        color: #fff;
        border-color: #312e81;
    }
    .stoch-table th {
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #475569;
        background: #f8fafc;
        border-bottom: 2px solid #cbd5e1 !important;
        white-space: nowrap;
    }
    .stoch-table td {
        vertical-align: middle;
        font-size: 13px;
    }
</style>

<div class="stoch-hero d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <span class="badge bg-indigo text-white px-2 py-1" style="background:#4f46e5;">Stochastic Oscillator</span>
            <span class="badge bg-light text-dark"><?= Html::encode($currentTfLabel) ?></span>
            <?php if ($fromCache): ?>
                <span class="badge bg-info text-dark" title="Hasil dimuat dari cache 10 menit">⚡ Cache Aktif</span>
            <?php else: ?>
                <span class="badge bg-success" title="Dihitung langsung dari database harga">🔄 Live Compute</span>
            <?php endif; ?>
            <?php if ($learnedCount > 0): ?>
                <span class="badge" style="background:linear-gradient(90deg,#7c3aed,#2563eb);color:#fff;">
                    ✨ <?= $learnedCount ?> Emiten Terpelajari
                </span>
            <?php endif; ?>
        </div>
        <h3 class="mb-1 fw-bold text-white">Scanner Sinyal Stochastic Oscillator &amp; TP Calibration</h3>
        <div class="small text-light opacity-75">
            Deteksi Golden Cross Oversold, Bullish Divergence, Shakeout Sweep, Fibonacci Golden Zone &amp; Adaptive Learning per emiten.
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <?= Html::a(
            '📥 Export CSV',
            array_merge(['stochastic/export'], Yii::$app->request->queryParams),
            ['class' => 'btn btn-outline-light btn-sm fw-semibold']
        ) ?>
        <button type="button" class="btn btn-warning btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#tvModal">
            📺 Watchlist TradingView (<?= count($tvSymbols) ?>)
        </button>
    </div>
</div>

<!-- 5 KPI Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-4 col-lg">
        <div class="stoch-kpi-card">
            <div class="stoch-kpi-label">Total Emiten Cocok</div>
            <div class="stoch-kpi-value"><?= (int) ($stats['total_scanned'] ?? 0) ?></div>
            <div class="small text-success fw-semibold mt-1">
                <?= (int) ($stats['total_buy'] ?? 0) ?> Buy &bull; <?= (int) ($stats['total_sell'] ?? 0) ?> Sell/TP
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <div class="stoch-kpi-card border-primary">
            <div class="stoch-kpi-label">Quick Rebound (+3%)</div>
            <div class="stoch-kpi-value text-primary"><?= (int) ($stats['quick_3pct_count'] ?? 0) ?></div>
            <div class="small text-muted mt-1">Peluang pantulan intraday</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <div class="stoch-kpi-card" style="border-color:#c4b5fd;">
            <div class="stoch-kpi-label">Fib Golden Zone (50-61.8%)</div>
            <div class="stoch-kpi-value" style="color:#6d28d9;"><?= (int) ($stats['fib_pocket_count'] ?? 0) ?></div>
            <div class="small text-muted mt-1">Area retracement kuat</div>
        </div>
    </div>
    <div class="col-6 col-md-6 col-lg">
        <div class="stoch-kpi-card">
            <div class="stoch-kpi-label">Shakeout &amp; Divergence</div>
            <div class="stoch-kpi-value text-success">
                <?= (int) ($stats['shakeout_low_count'] ?? 0) + (int) ($stats['bullish_divergence'] ?? 0) ?>
            </div>
            <div class="small text-muted mt-1">
                <?= (int) ($stats['shakeout_low_count'] ?? 0) ?> Shakeout &bull; <?= (int) ($stats['bullish_divergence'] ?? 0) ?> Div
            </div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-lg">
        <div class="stoch-kpi-card">
            <div class="stoch-kpi-label">Zona Oversold / Overbought</div>
            <div class="stoch-kpi-value">
                <span class="text-success"><?= (int) ($stats['oversold_count'] ?? 0) ?></span>
                <span class="text-muted fs-6">/</span>
                <span class="text-danger"><?= (int) ($stats['overbought_count'] ?? 0) ?></span>
            </div>
            <div class="small text-muted mt-1">&percnt;K &lt; 20 vs &percnt;K &gt; 80</div>
        </div>
    </div>
</div>

<!-- Strategy Presets Bar -->
<div class="card shadow-sm border-0 mb-3">
    <div class="card-body py-2 px-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="small fw-bold text-muted me-1">Preset Strategi:</span>
            <?php foreach ($presets as $key => $label): ?>
                <?php
                $isActive = ($params['strategy'] === $key);
                $presetUrl = Url::to(array_merge(
                    ['stochastic/index'],
                    $params,
                    ['strategy' => $key, 'useLearned' => $useLearned ? 1 : 0]
                ));
                ?>
                <a href="<?= Html::encode($presetUrl) ?>" class="preset-pill <?= $isActive ? 'active' : '' ?>">
                    <?= Html::encode($label) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Filter & Oscillator Parameters Form -->
<div class="card shadow-sm border-0 mb-3">
    <div class="card-body">
        <form method="get" action="<?= Url::to(['stochastic/index']) ?>" id="stoch-filter-form">
            <div class="row g-2 align-items-end">
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Timeframe</label>
                    <select name="timeframe" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php foreach ($timeframes as $tfVal => $tfName): ?>
                            <option value="<?= (int) $tfVal ?>" <?= (int) $params['timeframe'] === (int) $tfVal ? 'selected' : '' ?>>
                                <?= Html::encode($tfName) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Strategi</label>
                    <select name="strategy" class="form-select form-select-sm">
                        <?php foreach ($presets as $key => $label): ?>
                            <option value="<?= Html::encode($key) ?>" <?= $params['strategy'] === $key ? 'selected' : '' ?>>
                                <?= Html::encode($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Ticker / Symbol</label>
                    <input type="text" name="symbol" class="form-control form-control-sm" placeholder="Contoh: AMZN, BBCA"
                           value="<?= Html::encode($params['symbol']) ?>">
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Sektor</label>
                    <select name="sector" class="form-select form-select-sm">
                        <option value="all">Semua Sektor</option>
                        <?php foreach ($sectors as $sec): ?>
                            <option value="<?= Html::encode($sec) ?>" <?= $params['sector'] === $sec ? 'selected' : '' ?>>
                                <?= Html::encode($sec) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-1">
                    <label class="form-label small fw-semibold mb-1">Min. R:R</label>
                    <input type="number" step="0.1" min="0" name="minRr" class="form-control form-control-sm"
                           value="<?= Html::encode((string) $params['minRr']) ?>">
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Urutkan</label>
                    <select name="sort" class="form-select form-select-sm">
                        <option value="confidence_desc" <?= $params['sort'] === 'confidence_desc' ? 'selected' : '' ?>>Confidence Tertinggi</option>
                        <option value="quick_score" <?= $params['sort'] === 'quick_score' ? 'selected' : '' ?>>Quick Rebound Score</option>
                        <option value="rr_desc" <?= $params['sort'] === 'rr_desc' ? 'selected' : '' ?>>Risk/Reward Tertinggi</option>
                        <option value="k_asc" <?= $params['sort'] === 'k_asc' ? 'selected' : '' ?>>%K Terendah (Oversold)</option>
                        <option value="k_desc" <?= $params['sort'] === 'k_desc' ? 'selected' : '' ?>>%K Tertinggi</option>
                        <option value="change_desc" <?= $params['sort'] === 'change_desc' ? 'selected' : '' ?>>Perubahan % Tertinggi</option>
                        <option value="price_desc" <?= $params['sort'] === 'price_desc' ? 'selected' : '' ?>>Harga Tertinggi</option>
                        <option value="price_asc" <?= $params['sort'] === 'price_asc' ? 'selected' : '' ?>>Harga Terendah</option>
                        <option value="symbol_asc" <?= $params['sort'] === 'symbol_asc' ? 'selected' : '' ?>>Abjad A-Z</option>
                    </select>
                </div>

                <div class="col-12 col-md-1 d-grid">
                    <button type="submit" class="btn btn-primary btn-sm fw-semibold">Scan</button>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-3 pt-2 border-top">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="useLearnedSwitch"
                           name="useLearned" value="1" <?= $useLearned ? 'checked' : '' ?>
                           onchange="this.form.submit()">
                    <label class="form-check-label small fw-semibold" for="useLearnedSwitch">
                        ✨ Pakai Setup Stochastic &amp; Kalibrasi TP Optimal Terpelajari (Per-Saham)
                        <?php if ($learnedCount > 0): ?>
                            <span class="badge bg-success ms-1"><?= $learnedCount ?> profil siap</span>
                        <?php else: ?>
                            <span class="badge bg-secondary ms-1">Belum ada profil tersimpan</span>
                        <?php endif; ?>
                    </label>
                </div>

                <div class="d-flex gap-2 align-items-center">
                    <button class="btn btn-link btn-sm text-decoration-none p-0" type="button"
                            data-bs-toggle="collapse" data-bs-target="#stochAdvancedParams">
                        ⚙️ Parameter Osilator (%K: <?= (int) $params['periodK'] ?>, Smooth: <?= (int) $params['smoothK'] ?>, %D: <?= (int) $params['periodD'] ?>)
                    </button>
                    <?= Html::a('Reset', ['stochastic/index'], ['class' => 'btn btn-outline-secondary btn-sm py-0 px-2']) ?>
                </div>
            </div>

            <div class="collapse mt-3" id="stochAdvancedParams">
                <div class="row g-2 bg-light p-2 rounded border">
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">%K Period (3-50)</label>
                        <input type="number" min="3" max="50" name="periodK" class="form-control form-control-sm"
                               value="<?= (int) $params['periodK'] ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Smooth %K (1-15)</label>
                        <input type="number" min="1" max="15" name="smoothK" class="form-control form-control-sm"
                               value="<?= (int) $params['smoothK'] ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">%D Period (1-15)</label>
                        <input type="number" min="1" max="15" name="periodD" class="form-control form-control-sm"
                               value="<?= (int) $params['periodD'] ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Lookback Bar</label>
                        <input type="number" min="30" max="400" name="lookback" class="form-control form-control-sm"
                               value="<?= (int) $params['lookback'] ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Min. Confidence</label>
                        <input type="number" min="0" max="95" name="minConf" class="form-control form-control-sm"
                               value="<?= (int) $params['minConf'] ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">Bursa</label>
                        <input type="text" name="exchange" class="form-control form-control-sm" placeholder="IDX / NASDAQ"
                               value="<?= Html::encode($params['exchange']) ?>">
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Results Table -->
<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 stoch-table" id="table-stochastic">
            <thead>
                <tr>
                    <th>Saham</th>
                    <th class="text-end">Harga</th>
                    <th>Stoch (%K/%D) &amp; Setup</th>
                    <th>Tren, Fib &amp; Volume</th>
                    <th>Sinyal Utama</th>
                    <th class="text-center">Validasi &amp; Quick</th>
                    <th class="text-center">Confidence</th>
                    <th class="text-end">Entry / SL</th>
                    <th class="text-end">TP1 / TP2 / TP3</th>
                    <th class="text-center">R:R</th>
                    <th class="text-center">Aksi</th>
                    <th class="text-end">Detail</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($results)): ?>
                    <tr>
                        <td colspan="12" class="text-center py-5 text-muted">
                            Tidak ada saham yang memenuhi kriteria filter Stochastic saat ini. Coba ubah preset strategi atau turunkan filter R:R.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($results as $r): ?>
                        <?php
                        $sid = (int) ($r['stock_id'] ?? 0);
                        $learnedProf = $learnedMap[$sid] ?? null;
                        $chg = (float) ($r['change_pct'] ?? 0);
                        $chgClass = $chg >= 0 ? 'text-success' : 'text-danger';
                        $action = (string) ($r['action'] ?? StochasticService::ACTION_WATCH);
                        $actionBadge = match ($action) {
                            StochasticService::ACTION_STRONG_BUY => 'bg-success',
                            StochasticService::ACTION_BUY => 'bg-primary',
                            StochasticService::ACTION_SELL => 'bg-danger',
                            StochasticService::ACTION_TAKE_PROFIT => 'bg-warning text-dark',
                            default => 'bg-secondary',
                        };
                        $checklistPass = 0;
                        foreach (($r['checklist'] ?? []) as $chk) {
                            if (!empty($chk['pass'])) {
                                $checklistPass++;
                            }
                        }
                        $detailUrlParams = [
                            'stochastic/detail',
                            'symbol' => $r['symbol'],
                            'timeframe' => $params['timeframe'],
                        ];
                        if (empty($r['used_learned'])) {
                            $detailUrlParams['periodK'] = $r['period_k'] ?? $params['periodK'];
                            $detailUrlParams['smoothK'] = $r['smooth_k'] ?? $params['smoothK'];
                            $detailUrlParams['periodD'] = $r['period_d'] ?? $params['periodD'];
                        }
                        ?>
                        <tr>
                            <td>
                                <a href="<?= Url::to($detailUrlParams) ?>" class="fw-bold text-decoration-none text-dark fs-6">
                                    <?= Html::encode($r['symbol']) ?>
                                </a>
                                <div class="small text-muted text-truncate" style="max-width:155px;" title="<?= Html::encode($r['name']) ?>">
                                    <?= Html::encode($r['name']) ?>
                                </div>
                                <div class="small text-muted" style="font-size:11px;">
                                    <?= Html::encode($r['exchange'] ?: '-') ?> &bull; <?= Html::encode($r['sector'] ?: '-') ?>
                                </div>
                            </td>

                            <td class="text-end text-nowrap">
                                <div class="fw-bold"><?= number_format((float) $r['current_price'], 2) ?></div>
                                <div class="small fw-semibold <?= $chgClass ?>">
                                    <?= ($chg >= 0 ? '+' : '') . number_format($chg, 2) ?>%
                                </div>
                                <div class="text-muted" style="font-size:11px;">ATR <?= number_format((float) ($r['atr_pct'] ?? 0), 1) ?>%</div>
                            </td>

                            <td class="text-nowrap">
                                <div class="fw-bold">
                                    %K <?= number_format((float) $r['curr_k'], 1) ?>
                                    <span class="text-muted fw-normal">/ %D <?= number_format((float) $r['curr_d'], 1) ?></span>
                                </div>
                                <div class="mt-1">
                                    <?php if (!empty($r['used_learned'])): ?>
                                        <span class="badge" style="background:linear-gradient(90deg,#7c3aed,#2563eb);color:#fff;font-size:10px;">
                                            ✨ Stoch(<?= (int) $r['period_k'] ?>,<?= (int) $r['smooth_k'] ?>,<?= (int) $r['period_d'] ?>)
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-dark border" style="font-size:10px;">
                                            Stoch(<?= (int) ($r['period_k'] ?? 14) ?>,<?= (int) ($r['smooth_k'] ?? 3) ?>,<?= (int) ($r['period_d'] ?? 3) ?>)
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <?php if (is_array($learnedProf) && empty($r['used_learned'])): ?>
                                    <?php
                                    $lpLabel = sprintf(
                                        'Stoch(%d,%d,%d)',
                                        (int) ($learnedProf['period_k'] ?? 14),
                                        (int) ($learnedProf['smooth_k'] ?? 3),
                                        (int) ($learnedProf['period_d'] ?? 3)
                                    );
                                    ?>
                                    <div class="text-primary mt-1" style="font-size:10px;">
                                        Best: <?= Html::encode($lpLabel) ?> (Kepastian <?= number_format((float) ($learnedProf['certainty_score'] ?? 0), 0) ?>%)
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div class="d-flex flex-wrap gap-1 mb-1">
                                    <span class="badge <?= !empty($r['is_above_ema20']) ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary-subtle text-secondary' ?>" style="font-size:10px;">
                                        EMA20 <?= !empty($r['is_above_ema20']) ? '↑' : '↓' ?>
                                    </span>
                                    <span class="badge <?= !empty($r['is_above_ma50']) ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-secondary-subtle text-secondary' ?>" style="font-size:10px;">
                                        MA50 <?= !empty($r['is_above_ma50']) ? '↑' : '↓' ?>
                                    </span>
                                    <?php if (!empty($r['is_golden_pocket'])): ?>
                                        <span class="badge bg-warning text-dark" style="font-size:10px;">Fib Golden</span>
                                    <?php endif; ?>
                                </div>
                                <div class="small text-muted" style="font-size:11px;">
                                    RVOL <?= number_format((float) $r['rvol'], 2) ?>x &bull; <?= Html::encode($r['candle_pattern'] ?? '-') ?>
                                </div>
                            </td>

                            <td>
                                <div class="fw-semibold text-dark"><?= Html::encode($r['strategy_badge'] ?? $r['strategy_name']) ?></div>
                                <div class="small text-muted" style="font-size:11px; max-width:190px;">
                                    <?= Html::encode($r['description']) ?>
                                </div>
                            </td>

                            <td class="text-center text-nowrap">
                                <span class="badge <?= $checklistPass >= 4 ? 'bg-success' : ($checklistPass >= 3 ? 'bg-info text-dark' : 'bg-light text-dark border') ?>">
                                    <?= $checklistPass ?>/6 Check
                                </span>
                                <?php if (!empty($r['is_quick_rebound'])): ?>
                                    <div class="mt-1">
                                        <span class="badge bg-primary" style="font-size:10px;">⚡ Quick +3% (<?= (int) $r['quick_rebound_score'] ?>)</span>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td class="text-center">
                                <?php $conf = (int) ($r['confidence_score'] ?? 0); ?>
                                <span class="badge rounded-pill <?= $conf >= 80 ? 'bg-success' : ($conf >= 65 ? 'bg-primary' : 'bg-secondary') ?>">
                                    <?= $conf ?>%
                                </span>
                            </td>

                            <td class="text-end text-nowrap">
                                <div class="fw-semibold"><?= number_format((float) $r['entry_price'], 2) ?></div>
                                <div class="small text-danger">
                                    SL <?= number_format((float) $r['stop_loss'], 2) ?> (-<?= number_format((float) $r['stop_loss_pct'], 1) ?>%)
                                </div>
                            </td>

                            <td class="text-end text-nowrap">
                                <div class="small text-success fw-semibold">
                                    TP1: <?= number_format((float) $r['target_profit_1'], 2) ?> (+<?= number_format((float) $r['target_profit_1_pct'], 1) ?>%)
                                </div>
                                <div class="small text-primary">
                                    TP2: <?= number_format((float) $r['target_profit_2'], 2) ?> (+<?= number_format((float) $r['target_profit_2_pct'], 1) ?>%)
                                </div>
                                <?php if (!empty($r['target_profit_3'])): ?>
                                    <div class="small text-muted" style="font-size:11px;">
                                        TP3: <?= number_format((float) $r['target_profit_3'], 2) ?> (+<?= number_format((float) ($r['target_profit_3_pct'] ?? 0), 1) ?>%)
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($r['tp_calibrated'])): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size:9px;">
                                        ✨ MFE Calibrated
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td class="text-center fw-bold text-nowrap">
                                1 : <?= number_format((float) $r['risk_reward_ratio'], 2) ?>
                            </td>

                            <td class="text-center">
                                <span class="badge <?= $actionBadge ?> px-2 py-1"><?= Html::encode($action) ?></span>
                            </td>

                            <td class="text-end">
                                <?= Html::a('Analisa & Learn', $detailUrlParams, [
                                    'class' => 'btn btn-outline-primary btn-sm text-nowrap',
                                ]) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- TradingView Watchlist Modal -->
<div class="modal fade" id="tvModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Watchlist TradingView (<?= count($tvSymbols) ?> Saham)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Salin daftar simbol di bawah ini lalu import ke Watchlist TradingView:</p>
                <textarea class="form-control font-monospace small" rows="5" id="tvWatchlistText" readonly><?= Html::encode(implode(', ', $tvSymbols)) ?></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary btn-sm" onclick="navigator.clipboard.writeText(document.getElementById('tvWatchlistText').value); this.innerText='Tersalin!';">
                    Salin Daftar
                </button>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
