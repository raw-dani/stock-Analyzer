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
$this->params['breadcrumbs'][] = 'Stochastic Strategy';
$currentTfLabel = $timeframes[$params['timeframe']] ?? '1 Hari (Daily)';
$learnedCount = count($learnedMap);
?>

<!-- Hero Header -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
            <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 780px;">
                <div class="app-hero-icon text-primary bg-primary bg-opacity-10 flex-shrink-0">
                    <?= \app\helpers\SvgHelper::icon('activity') ?>
                </div>
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <h1 class="app-hero-title mb-0">
                            <?= Html::encode($this->title) ?>
                        </h1>
                        <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($currentTfLabel) ?></span>
                        <?php if ($learnedCount > 0): ?>
                            <span class="badge badge-readable" style="background: linear-gradient(90deg, #4f46e5, #0891b2); color: #fff;">
                                ✨ <?= $learnedCount ?> Emiten Terpelajari
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                        Deteksi <strong>Golden Cross Oversold</strong>, <strong>Bullish Divergence</strong>, <strong>Shakeout Sweep</strong>, <strong>Fibonacci Golden Zone</strong> &amp; Kalibrasi TP1/TP2/TP3 berbasis Adaptive Learning per emiten.
                    </p>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                <div class="btn-group-tf btn-group btn-group-sm p-1 bg-light rounded-pill border shadow-sm flex-wrap" role="group" aria-label="Timeframe Selector">
                    <?php foreach ($timeframes as $tfVal => $tfName): ?>
                        <?= Html::a(
                            Html::encode($tfName),
                            Url::to(array_merge(['stochastic/index'], $params, ['timeframe' => (int) $tfVal, 'useLearned' => $useLearned ? 1 : 0])),
                            ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ((int) $params['timeframe'] === (int) $tfVal ? 'active' : '')]
                        ) ?>
                    <?php endforeach; ?>
                </div>
                <?= Html::a(
                    \app\helpers\SvgHelper::icon('download') . ' Export CSV',
                    array_merge(['stochastic/export'], Yii::$app->request->queryParams),
                    ['class' => 'btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold']
                ) ?>
                <button type="button" class="btn btn-warning text-dark btn-sm rounded-pill px-3 fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#tvModal">
                    <?= \app\helpers\SvgHelper::icon('tv', ['class' => 'me-1']) ?> Watchlist TV (<?= count($tvSymbols) ?>)
                </button>
            </div>
        </div>
    </div>
</div>

<?= $this->render('//layouts/_sync_status_badge', [
    'fromCache' => $fromCache ?? false,
    'timeframe' => (int) ($params['timeframe'] ?? 24),
]) ?>

<!-- 5 KPI Summary Cards -->
<div class="row app-grid-wide mb-4">
    <div class="col-6 col-md-4 col-lg">
        <a href="<?= Url::to(array_merge(['stochastic/index'], $params, ['strategy' => 'all'])) ?>"
           class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= ($params['strategy'] === 'all') ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label mb-2">Total Emiten Cocok</div>
                    <div class="kpi-value app-num"><?= (int) ($stats['total_scanned'] ?? 0) ?></div>
                </div>
                <div class="kpi-subtext text-success fw-semibold app-num">
                    <?= (int) ($stats['total_buy'] ?? 0) ?> Buy &bull; <?= (int) ($stats['total_sell'] ?? 0) ?> Sell/TP
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <a href="<?= Url::to(array_merge(['stochastic/index'], $params, ['strategy' => 'quick_3pct'])) ?>"
           class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-cyan <?= ($params['strategy'] === 'quick_3pct') ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-cyan mb-2">Quick Rebound (+3%)</div>
                    <div class="kpi-value app-num text-cyan"><?= (int) ($stats['quick_3pct_count'] ?? 0) ?></div>
                </div>
                <div class="app-micro-note fw-semibold">Peluang pantulan intraday</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-4 col-lg">
        <a href="<?= Url::to(array_merge(['stochastic/index'], $params, ['strategy' => 'fib_pocket'])) ?>"
           class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-amber <?= ($params['strategy'] === 'fib_pocket') ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-warning-emphasis mb-2">Fib Golden Zone (50–61.8%)</div>
                    <div class="kpi-value app-num text-primary"><?= (int) ($stats['fib_pocket_count'] ?? 0) ?></div>
                </div>
                <div class="app-micro-note fw-semibold">Area retracement kuat</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-6 col-lg">
        <a href="<?= Url::to(array_merge(['stochastic/index'], $params, ['strategy' => 'shakeout_low'])) ?>"
           class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-emerald <?= in_array($params['strategy'], ['shakeout_low', 'bullish_divergence'], true) ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-success mb-2">Shakeout &amp; Divergence</div>
                    <div class="kpi-value app-num text-success">
                        <?= (int) ($stats['shakeout_low_count'] ?? 0) + (int) ($stats['bullish_divergence'] ?? 0) ?>
                    </div>
                </div>
                <div class="app-micro-note fw-semibold app-num">
                    <?= (int) ($stats['shakeout_low_count'] ?? 0) ?> Shakeout &bull; <?= (int) ($stats['bullish_divergence'] ?? 0) ?> Div
                </div>
            </div>
        </a>
    </div>
    <div class="col-12 col-md-6 col-lg">
        <a href="<?= Url::to(array_merge(['stochastic/index'], $params, ['strategy' => 'oversold'])) ?>"
           class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-rose <?= in_array($params['strategy'], ['oversold', 'overbought'], true) ? 'kpi-selected' : '' ?>">
            <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label mb-2">Zona Oversold / Overbought</div>
                    <div class="kpi-value app-num">
                        <span class="text-success"><?= (int) ($stats['oversold_count'] ?? 0) ?></span>
                        <span class="fs-5 fw-normal" style="color: #475569;">/</span>
                        <span class="text-danger"><?= (int) ($stats['overbought_count'] ?? 0) ?></span>
                    </div>
                </div>
                <div class="app-micro-note fw-semibold">&percnt;K &lt; 20 vs &percnt;K &gt; 80</div>
            </div>
        </a>
    </div>
</div>

<!-- Filter & Strategy Presets Card -->
<div class="card border-0 shadow-sm mb-4 filter-card-unified">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="fw-bold text-dark" style="font-size: 0.95rem;">
            <?= \app\helpers\SvgHelper::icon('funnel', ['class' => 'text-primary me-1']) ?> Parameter Filter &amp; Osilator Stochastic
        </div>
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-sm btn-outline-secondary py-1 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#stochAdvancedParams" aria-expanded="false">
                <?= \app\helpers\SvgHelper::icon('sliders') ?> Parameter Osilator (%K: <?= (int) $params['periodK'] ?>, Smooth: <?= (int) $params['smoothK'] ?>, %D: <?= (int) $params['periodD'] ?>)
            </button>
        </div>
    </div>

    <!-- Quick Presets Pills Bar -->
    <div class="bg-light border-bottom d-flex flex-wrap align-items-center preset-pills-bar app-preset-bar">
        <span class="preset-pills-title me-1">
            <?= \app\helpers\SvgHelper::icon('lightning-fill', ['class' => 'text-warning me-1']) ?> Preset Strategi:
        </span>
        <?php foreach ($presets as $key => $label): ?>
            <?php
            $isActive = ($params['strategy'] === $key);
            $presetUrl = Url::to(array_merge(
                ['stochastic/index'],
                $params,
                ['strategy' => $key, 'useLearned' => $useLearned ? 1 : 0]
            ));
            ?>
            <a href="<?= Html::encode($presetUrl) ?>" class="preset-pill btn btn-sm rounded-pill <?= $isActive ? 'active' : '' ?>">
                <?= Html::encode($label) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="card-body p-3 p-md-4 filter-card-body">
        <form method="get" action="<?= Url::to(['stochastic/index']) ?>" id="stoch-filter-form">
            <div class="row app-grid-wide align-items-end">
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Timeframe</label>
                    <select name="timeframe" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php foreach ($timeframes as $tfVal => $tfName): ?>
                            <option value="<?= (int) $tfVal ?>" <?= (int) $params['timeframe'] === (int) $tfVal ? 'selected' : '' ?>>
                                <?= Html::encode($tfName) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Strategi</label>
                    <select name="strategy" class="form-select form-select-sm">
                        <?php foreach ($presets as $key => $label): ?>
                            <option value="<?= Html::encode($key) ?>" <?= $params['strategy'] === $key ? 'selected' : '' ?>>
                                <?= Html::encode($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Ticker / Symbol</label>
                    <input type="text" name="symbol" class="form-control form-control-sm" placeholder="Contoh: AMZN, BBCA"
                           value="<?= Html::encode($params['symbol']) ?>">
                </div>

                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Sektor</label>
                    <select name="sector" class="form-select form-select-sm">
                        <option value="all">Semua Sektor</option>
                        <?php foreach ($sectors as $sec): ?>
                            <option value="<?= Html::encode($sec) ?>" <?= $params['sector'] === $sec ? 'selected' : '' ?>>
                                <?= Html::encode($sec) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Min. R:R</label>
                    <input type="number" step="0.1" min="0" name="minRr" class="form-control form-control-sm"
                           value="<?= Html::encode((string) $params['minRr']) ?>">
                </div>

                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Urutkan</label>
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
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-4 pt-3 border-top">
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="useLearnedSwitch"
                           name="useLearned" value="1" <?= $useLearned ? 'checked' : '' ?>
                           onchange="this.form.submit()">
                    <label class="form-check-label" for="useLearnedSwitch">
                        ✨ Pakai Setup Stochastic &amp; Kalibrasi TP Optimal Terpelajari (Per-Saham)
                        <?php if ($learnedCount > 0): ?>
                            <span class="badge bg-success ms-1 badge-readable"><?= $learnedCount ?> profil siap</span>
                        <?php else: ?>
                            <span class="badge bg-secondary ms-1 badge-readable">Belum ada profil tersimpan</span>
                        <?php endif; ?>
                    </label>
                </div>

                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <?= Html::a(\app\helpers\SvgHelper::icon('arrow-counterclockwise') . ' Reset', ['stochastic/index'], ['class' => 'btn btn-outline-secondary btn-sm px-3']) ?>
                    <button type="submit" class="btn btn-primary btn-sm fw-semibold px-4 shadow-sm">
                        <?= \app\helpers\SvgHelper::icon('search') ?> Scan
                    </button>
                </div>
            </div>

            <div class="collapse mt-4 pt-3 border-top" id="stochAdvancedParams">
                <div class="row app-grid-wide align-items-end">
                    <div class="col-xl-2 col-md-4 col-6">
                        <label class="form-label mb-2">%K Period (3-50)</label>
                        <input type="number" min="3" max="50" name="periodK" class="form-control form-control-sm"
                               value="<?= (int) $params['periodK'] ?>">
                    </div>
                    <div class="col-xl-2 col-md-4 col-6">
                        <label class="form-label mb-2">Smooth %K (1-15)</label>
                        <input type="number" min="1" max="15" name="smoothK" class="form-control form-control-sm"
                               value="<?= (int) $params['smoothK'] ?>">
                    </div>
                    <div class="col-xl-2 col-md-4 col-6">
                        <label class="form-label mb-2">%D Period (1-15)</label>
                        <input type="number" min="1" max="15" name="periodD" class="form-control form-control-sm"
                               value="<?= (int) $params['periodD'] ?>">
                    </div>
                    <div class="col-xl-2 col-md-4 col-6">
                        <label class="form-label mb-2">Lookback Bar</label>
                        <input type="number" min="30" max="400" name="lookback" class="form-control form-control-sm"
                               value="<?= (int) $params['lookback'] ?>">
                    </div>
                    <div class="col-xl-2 col-md-4 col-6">
                        <label class="form-label mb-2">Min. Confidence</label>
                        <input type="number" min="0" max="95" name="minConf" class="form-control form-control-sm"
                               value="<?= (int) $params['minConf'] ?>">
                    </div>
                    <div class="col-xl-2 col-md-4 col-6">
                        <label class="form-label mb-2">Bursa</label>
                        <input type="text" name="exchange" class="form-control form-control-sm" placeholder="IDX / NASDAQ"
                               value="<?= Html::encode($params['exchange']) ?>">
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Results Table -->
<div class="table-card-unified">
    <div class="table-card-header px-3 px-md-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2 flex-wrap">
            <span><?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-1']) ?> Rekomendasi Sinyal Stochastic &amp; Level Eksekusi</span>
            <span class="badge bg-secondary badge-readable"><?= count($results) ?> Saham</span>
        </h5>
        <div class="app-micro-note">
            TF: <strong class="text-dark"><?= Html::encode($currentTfLabel) ?></strong>
            <span class="mx-2">&bull;</span>
            Setup Default: <strong class="text-dark">Stoch(<?= (int) $params['periodK'] ?>, <?= (int) $params['smoothK'] ?>, <?= (int) $params['periodD'] ?>)</strong>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-unified table-hover align-middle mb-0" id="table-stochastic">
            <thead>
                <tr>
                    <th style="min-width: 185px;">Saham</th>
                    <th class="text-end" style="min-width: 120px;">Harga</th>
                    <th style="min-width: 175px;">Stoch (%K/%D) &amp; Setup</th>
                    <th style="min-width: 215px;">Tren, Fib &amp; Volume</th>
                    <th style="min-width: 235px;">Sinyal Utama</th>
                    <th class="text-center" style="min-width: 145px;">Validasi &amp; Quick</th>
                    <th class="text-center" style="min-width: 110px;">Confidence</th>
                    <th class="text-end" style="min-width: 155px;">Entry / SL</th>
                    <th class="text-end" style="min-width: 210px;">TP1 / TP2 / TP3</th>
                    <th class="text-center" style="min-width: 95px;">R:R</th>
                    <th class="text-center" style="min-width: 125px;">Aksi</th>
                    <th class="text-end" style="min-width: 145px;">Detail</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($results)): ?>
                    <tr>
                        <td colspan="12" class="text-center py-5">
                            <strong class="d-block fs-6 text-dark mb-1">Tidak ada saham yang memenuhi kriteria filter Stochastic saat ini.</strong>
                            <p class="app-micro-note mb-0">Coba ubah preset strategi atau turunkan filter R:R.</p>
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
                                <a href="<?= Url::to($detailUrlParams) ?>" class="fw-bold text-decoration-none text-primary fs-6">
                                    <?= Html::encode($r['symbol']) ?>
                                </a>
                                <div class="fw-semibold text-dark text-truncate mt-1" style="max-width: 170px; font-size: 0.875rem;" title="<?= Html::encode($r['name']) ?>">
                                    <?= Html::encode($r['name']) ?>
                                </div>
                                <div class="app-micro-note">
                                    <?= Html::encode($r['exchange'] ?: '-') ?> &bull; <?= Html::encode($r['sector'] ?: '-') ?>
                                </div>
                            </td>

                            <td class="text-end text-nowrap app-num">
                                <div class="fw-bold text-dark" style="font-size: 0.96rem;"><?= number_format((float) $r['current_price'], 2) ?></div>
                                <div class="fw-semibold <?= $chgClass ?>" style="font-size: 0.84rem;">
                                    <?= ($chg >= 0 ? '+' : '') . number_format($chg, 2) ?>%
                                </div>
                                <div class="app-micro-note">ATR <?= number_format((float) ($r['atr_pct'] ?? 0), 1) ?>%</div>
                            </td>

                            <td class="text-nowrap app-num">
                                <div class="fw-bold text-dark">
                                    %K <?= number_format((float) $r['curr_k'], 1) ?>
                                    <span class="fw-normal" style="color: #475569;">/ %D <?= number_format((float) $r['curr_d'], 1) ?></span>
                                </div>
                                <div class="mt-2 d-flex flex-column gap-1 align-items-start">
                                    <?php if (!empty($r['used_learned'])): ?>
                                        <span class="badge badge-readable" style="background: linear-gradient(90deg, #4f46e5, #0891b2); color: #fff;">
                                            ✨ Stoch(<?= (int) $r['period_k'] ?>,<?= (int) $r['smooth_k'] ?>,<?= (int) $r['period_d'] ?>)
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-dark border badge-readable">
                                            Stoch(<?= (int) ($r['period_k'] ?? 14) ?>,<?= (int) ($r['smooth_k'] ?? 3) ?>,<?= (int) ($r['period_d'] ?? 3) ?>)
                                        </span>
                                    <?php endif; ?>
                                    <?php if (is_array($learnedProf) && empty($r['used_learned'])): ?>
                                        <?php
                                        $lpLabel = sprintf(
                                            'Stoch(%d,%d,%d)',
                                            (int) ($learnedProf['period_k'] ?? 14),
                                            (int) ($learnedProf['smooth_k'] ?? 3),
                                            (int) ($learnedProf['period_d'] ?? 3)
                                        );
                                        ?>
                                        <div class="text-primary fw-semibold app-micro-note">
                                            Best: <?= Html::encode($lpLabel) ?> (Pasti <?= number_format((float) ($learnedProf['certainty_score'] ?? 0), 0) ?>%)
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td>
                                <div class="d-flex flex-wrap gap-1 mb-2">
                                    <span class="badge badge-readable <?= !empty($r['is_above_ema20']) ? 'bg-success-subtle text-success border border-success' : 'bg-secondary-subtle text-secondary border' ?>">
                                        EMA20 <?= !empty($r['is_above_ema20']) ? '▲' : '▼' ?>
                                    </span>
                                    <span class="badge badge-readable <?= !empty($r['is_above_ma50']) ? 'bg-primary-subtle text-primary border border-primary' : 'bg-secondary-subtle text-secondary border' ?>">
                                        MA50 <?= !empty($r['is_above_ma50']) ? '▲' : '▼' ?>
                                    </span>
                                    <?php if (!empty($r['is_golden_pocket'])): ?>
                                        <span class="badge bg-warning text-dark badge-readable">Fib Golden</span>
                                    <?php endif; ?>
                                </div>
                                <div class="app-micro-note app-num">
                                    RVOL <?= number_format((float) $r['rvol'], 2) ?>x &bull; <?= Html::encode($r['candle_pattern'] ?? '-') ?>
                                </div>
                            </td>

                            <td>
                                <?php $stratBadge = (string) ($r['strategy_badge'] ?? 'secondary'); ?>
                                <div class="mb-1">
                                    <span class="badge badge-readable bg-<?= Html::encode($stratBadge) ?>"><?= Html::encode($r['strategy_name'] ?? ($r['signal'] ?? '-')) ?></span>
                                </div>
                                <div class="app-micro-note" style="max-width: 240px; white-space: normal;">
                                    <?= Html::encode($r['description']) ?>
                                </div>
                            </td>

                            <td class="text-center text-nowrap">
                                <div class="d-flex flex-column gap-1 align-items-center">
                                    <span class="badge badge-readable <?= $checklistPass >= 4 ? 'bg-success' : ($checklistPass >= 3 ? 'bg-info text-dark' : 'bg-light text-dark border') ?>">
                                        <?= $checklistPass ?>/6 Check
                                    </span>
                                    <?php if (!empty($r['is_quick_rebound'])): ?>
                                        <span class="badge bg-primary badge-readable">⚡ Quick +3% (<?= (int) $r['quick_rebound_score'] ?>)</span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td class="text-center app-num">
                                <?php $conf = (int) ($r['confidence_score'] ?? 0); ?>
                                <span class="badge rounded-pill badge-readable <?= $conf >= 80 ? 'bg-success' : ($conf >= 65 ? 'bg-primary' : 'bg-secondary') ?>">
                                    <?= $conf ?>%
                                </span>
                            </td>

                            <td class="text-end text-nowrap app-num">
                                <div class="fw-bold text-dark" style="font-size: 0.92rem;"><?= number_format((float) $r['entry_price'], 2) ?></div>
                                <div class="text-danger fw-semibold app-micro-note mt-1">
                                    SL <?= number_format((float) $r['stop_loss'], 2) ?> (-<?= number_format((float) $r['stop_loss_pct'], 1) ?>%)
                                </div>
                            </td>

                            <td class="text-end text-nowrap app-num">
                                <div class="d-flex flex-column gap-1 align-items-end">
                                    <div class="text-success fw-bold" style="font-size: 0.88rem;">
                                        TP1: <?= number_format((float) $r['target_profit_1'], 2) ?> (+<?= number_format((float) $r['target_profit_1_pct'], 1) ?>%)
                                    </div>
                                    <div class="text-primary fw-semibold" style="font-size: 0.83rem;">
                                        TP2: <?= number_format((float) $r['target_profit_2'], 2) ?> (+<?= number_format((float) $r['target_profit_2_pct'], 1) ?>%)
                                    </div>
                                    <?php if (!empty($r['target_profit_3'])): ?>
                                        <div class="app-micro-note">
                                            TP3: <?= number_format((float) $r['target_profit_3'], 2) ?> (+<?= number_format((float) ($r['target_profit_3_pct'] ?? 0), 1) ?>%)
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($r['tp_calibrated'])): ?>
                                        <span class="badge bg-success-subtle text-success border border-success badge-readable">
                                            ✨ MFE Calibrated
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td class="text-center fw-bold text-nowrap app-num" style="font-size: 0.92rem;">
                                1 : <?= number_format((float) $r['risk_reward_ratio'], 2) ?>
                            </td>

                            <td class="text-center">
                                <span class="badge <?= $actionBadge ?> badge-readable"><?= Html::encode($action) ?></span>
                            </td>

                            <td class="text-end">
                                <?= Html::a('Analisa & Learn', $detailUrlParams, [
                                    'class' => 'btn btn-outline-primary btn-sm px-3 py-1 text-nowrap shadow-sm',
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
                <p class="app-micro-note mb-2">Salin daftar simbol di bawah ini lalu import ke Watchlist TradingView:</p>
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
