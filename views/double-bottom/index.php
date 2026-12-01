<?php
/** @var yii\web\View $this */
/** @var array $results */
/** @var int $timeframe */
/** @var int $lookback */
/** @var float $tolerance */
/** @var float $tolerancePercent */
/** @var int $minSeparation */
/** @var int $maxSeparation */
/** @var float $necklineMinDepth */
/** @var bool $breakoutOnly */
/** @var int $minConfidence */
/** @var string $statusFilter */
/** @var float $minRr */
/** @var bool $volOnly */
/** @var string $sort */
/** @var array $timeframes */
/** @var array $filterParams */
/** @var array $stats */
/** @var bool $fromCache */
/** @var int $lookbackDays */
/** @var bool|null $useLearned */
/** @var array $learnedMap */

use yii\bootstrap5\Html;
use app\services\DoubleBottomService;

$this->title = 'Double Bottom Pattern Scanner';
$this->params['breadcrumbs'][] = $this->title;
$lookbackDays = $lookbackDays ?? $lookback;
$statusFilter = $statusFilter ?? 'all';
$minRr = $minRr ?? 0.0;
$volOnly = !empty($volOnly);
$useLearned = !empty($useLearned);
$learnedMap = $learnedMap ?? [];

$breakoutCount = count(array_filter($results, fn($r) => !empty($r['breakout'])));
$buyZoneCount = count(array_filter($results, fn($r) => ($r['trade_status'] ?? '') === 'buy_zone'));
$retestCount = count(array_filter($results, fn($r) => ($r['trade_status'] ?? '') === 'retest'));
$earlyCount = count(array_filter($results, fn($r) => ($r['trade_status'] ?? '') === 'early_setup'));
$highRrCount = count(array_filter($results, fn($r) => ((float)($r['best_rr'] ?? 0)) >= 2.0));

$stockCount = (int) ($stats['stockCount'] ?? 0);
$priceCount = (int) ($stats['priceCount'] ?? 0);
$intradayCount = (int) ($stats['intradayCount'] ?? 0);
$dailyMax = $stats['dailyMax'] ?? null;
$intradayMaxRaw = $stats['intradayMax'] ?? null;
$intradayMax = is_string($intradayMaxRaw) && $intradayMaxRaw !== '' ? substr($intradayMaxRaw, 0, 16) : '—';
$intradaySyms = (int) ($stats['intradaySyms'] ?? 0);
$realCount = count(array_filter($results, fn($r) => ($r['data_source'] ?? '') === 'intraday'));
$fbCount = count(array_filter($results, fn($r) => ($r['data_source'] ?? '') === 'daily_fallback'));
$isIntradayTf = in_array($timeframe, [1, 2, 4], true);
$staleDays = null;
if (is_string($dailyMax) && $dailyMax !== '') {
    $staleDays = (int) floor((time() - strtotime($dailyMax . ' 23:59:00')) / 86400);
}
$sortLink = fn(string $key, string $label) => Html::a($label . ($sort === $key ? ' ▼' : ''), array_merge(['/double-bottom/index'], $filterParams, ['sort' => $key]), ['class' => 'text-decoration-none text-dark fw-bold']);
$filterWith = fn(array $overrides) => \yii\helpers\Url::to(array_merge(['/double-bottom/index'], $filterParams, $overrides));
?>

<!-- 1. Unified App Hero Header -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
            <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 780px;">
                <div class="app-hero-icon text-primary bg-primary bg-opacity-10 flex-shrink-0">
                    <?= \app\helpers\SvgHelper::icon('graph-up-arrow') ?>
                </div>
                <div>
                    <h1 class="app-hero-title mb-2">
                        <?= Html::encode($this->title) ?>
                    </h1>
                    <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                        Pindai pola pembalikan arah <strong>W (Double Bottom)</strong> dengan validasi volume agresif, zona entri optimal, target berjenjang <strong>TP1 / TP2 / TP3</strong>, dan kalkulasi Risk/Reward presisi.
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
                            ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ((int) $timeframe === (int) $tfKey ? 'active' : '')]
                        ) ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?= $this->render('//layouts/_sync_status_badge', [
    'fromCache' => $fromCache ?? false,
    'timeframe' => (int) ($timeframe ?? 24),
]) ?>

<?php if ($isIntradayTf && $fbCount > 0): ?>
<div class="alert alert-warning py-3 px-3 px-md-4 mb-4" style="font-size: 0.9rem; line-height: 1.5;">
    <strong>Mode approximasi:</strong>
    <?= $fbCount ?> dari <?= count($results) ?> hasil memakai <em>daily fallback</em>
    (intraday tersedia untuk <?= $intradaySyms ?>/<?= $stockCount ?> saham).
</div>
<?php endif; ?>
<?php if ($staleDays !== null && $staleDays >= 3): ?>
<div class="alert alert-danger py-3 px-3 px-md-4 mb-4" style="font-size: 0.9rem; line-height: 1.5;">
    <strong>Perhatian:</strong> Data harian terakhir <?= Html::encode((string) $dailyMax) ?> (<?= $staleDays ?> hari lalu).
</div>
<?php endif; ?>

<!-- 2. Unified KPI Metric Cards -->
<div class="row app-grid-wide mb-4">
    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['statusFilter' => 'all']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo <?= $statusFilter === 'all' ? 'kpi-selected' : '' ?>">
            <div class="card-body p-2 p-md-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label">Pola Terdeteksi</span>
                        <?= \app\helpers\SvgHelper::icon('grid', ['class' => 'text-primary']) ?>
                    </div>
                    <div class="kpi-value app-num text-dark"><?= count($results) ?></div>
                </div>
                <div class="app-micro-note fw-semibold">Semua Pola W Terkonfirmasi</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['statusFilter' => 'buy_zone']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-emerald <?= $statusFilter === 'buy_zone' ? 'kpi-selected' : '' ?>">
            <div class="card-body p-2 p-md-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-success">Golden Buy Zone (0-3.5%)</span>
                        <?= \app\helpers\SvgHelper::icon('check-circle', ['class' => 'text-success']) ?>
                    </div>
                    <div class="kpi-value app-num text-success"><?= $buyZoneCount ?></div>
                </div>
                <div class="app-micro-note text-success fw-semibold">Optimal Entry Area</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['statusFilter' => 'breakout']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-cyan <?= $statusFilter === 'breakout' ? 'kpi-selected' : '' ?>">
            <div class="card-body p-2 p-md-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-cyan">Breakout Terkonfirmasi</span>
                        <?= \app\helpers\SvgHelper::icon('rocket-takeoff', ['class' => 'text-info']) ?>
                    </div>
                    <div class="kpi-value app-num text-info"><?= $breakoutCount ?></div>
                </div>
                <div class="app-micro-note fw-semibold">Menembus Neckline Resistance</div>
            </div>
        </a>
    </div>

    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['minRr' => '2.0']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-amber <?= (float)$minRr >= 2.0 ? 'kpi-selected' : '' ?>">
            <div class="card-body p-2 p-md-3 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-header d-flex justify-content-between align-items-center mb-2">
                        <span class="kpi-label text-warning-emphasis">High R:R (&ge; 2.0x)</span>
                        <?= \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'text-warning']) ?>
                    </div>
                    <div class="kpi-value app-num text-dark"><?= $highRrCount ?></div>
                </div>
                <div class="app-micro-note fw-semibold">Rasio Risiko:Keuntungan Ideal</div>
            </div>
        </a>
    </div>
</div>

<!-- 3. Unified Filter Card & Presets -->
<div class="card border-0 shadow-sm mb-4 filter-card-unified">
    <div class="card-header app-card-header filter-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="fw-bold text-dark" style="font-size: 0.95rem;">
            <?= \app\helpers\SvgHelper::icon('funnel', ['class' => 'text-primary me-1']) ?> Filter Pola Double Bottom (W) &amp; Parameter
        </div>
        <div class="app-micro-note">
            TF: <strong class="text-dark"><?= DoubleBottomService::getTimeframeLabel($timeframe) ?></strong>
        </div>
    </div>

    <!-- Preset Pills Bar -->
    <div class="bg-light border-bottom d-flex flex-wrap align-items-center preset-pills-bar app-preset-bar">
        <span class="preset-pills-title me-1">
            <?= \app\helpers\SvgHelper::icon('sliders2', ['class' => 'text-primary me-1']) ?> Preset Cepat:
        </span>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('grid-fill') . ' Semua Pola',
            $filterWith(['statusFilter' => 'all']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($statusFilter === 'all' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('check-circle-fill') . ' In Buy Zone (0-3.5%)',
            $filterWith(['statusFilter' => 'buy_zone']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($statusFilter === 'buy_zone' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('lightning-charge-fill') . ' Early Setup (B2)',
            $filterWith(['statusFilter' => 'early_setup']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($statusFilter === 'early_setup' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('rocket-takeoff') . ' Terkonfirmasi Breakout',
            $filterWith(['statusFilter' => 'breakout']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($statusFilter === 'breakout' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('arrow-repeat') . ' Retest Neckline',
            $filterWith(['statusFilter' => 'retest']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($statusFilter === 'retest' ? 'active' : '')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('eye') . ' Mendekati Neckline (-3%..0)',
            $filterWith(['statusFilter' => 'approaching']),
            ['class' => 'preset-pill btn btn-sm rounded-pill ' . ($statusFilter === 'approaching' ? 'active' : '')]
        ) ?>
    </div>

    <!-- Filter Form Body -->
    <div class="card-body p-3 p-md-4 filter-card-body">
        <?= Html::beginForm(['/double-bottom/index'], 'get', ['class' => 'row app-grid-wide align-items-end']) ?>
            <input type="hidden" name="timeframe" value="<?= Html::encode($timeframe) ?>">

            <div class="col-xl-3 col-md-4 col-12">
                <label class="form-label mb-2">Status Transaksi</label>
                <?= Html::dropDownList('statusFilter', $statusFilter, [
                    'all' => 'Semua Status',
                    'buy_zone' => '🟢 In Golden Buy Zone (0-3.5%)',
                    'early_setup' => '⚡ Early Setup (Dekat B2 Rejection)',
                    'breakout' => '🚀 Terkonfirmasi Breakout',
                    'retest' => '🔄 Retest Neckline',
                    'approaching' => '👀 Mendekati Breakout (-3%..0)',
                ], ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Min. Risk/Reward</label>
                <?= Html::dropDownList('minRr', $minRr, [
                    '0' => 'Semua R:R',
                    '1.5' => '≥ 1.5 : 1',
                    '2.0' => '≥ 2.0 : 1 (Ideal)',
                    '3.0' => '≥ 3.0 : 1 (Super)',
                ], ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-xl-3 col-md-4 col-6">
                <label class="form-label mb-2">Urutan (Sort)</label>
                <?= Html::dropDownList('sort', $sort, [
                    'confidence' => 'Score Confidence',
                    'trade_score' => 'Trade Score (Kelayakan Beli)',
                    'pattern_score' => 'Pattern Score (Kualitas W)',
                    'rr' => 'Risk/Reward Tertinggi',
                    'distance' => 'Terdekat ke Neckline',
                    'rvol' => 'Lonjakan Volume (RVOL)',
                    'target' => 'Potensi Gain % Target',
                    'symbol' => 'Simbol Saham',
                ], ['class' => 'form-select form-select-sm']) ?>
            </div>

            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Lookback (Candle)</label>
                <?= Html::input('number', 'lookback', $lookback, ['class' => 'form-control form-control-sm', 'min' => 5, 'max' => 500]) ?>
            </div>

            <div class="col-xl-2 col-md-8 col-6 d-flex flex-wrap gap-2">
                <?= Html::submitButton(\app\helpers\SvgHelper::icon('search') . ' Pindai', ['class' => 'btn btn-primary btn-sm flex-grow-1 shadow-sm px-3']) ?>
                <?= Html::a(\app\helpers\SvgHelper::icon('arrow-counterclockwise'), ['/double-bottom/index'], ['class' => 'btn btn-outline-secondary btn-sm px-3', 'title' => 'Reset Filter']) ?>
            </div>

            <!-- Advanced Toggle Details -->
            <div class="col-12 mt-2">
                <details class="bg-light p-3 rounded border">
                    <summary class="fw-semibold text-dark" style="cursor: pointer; font-size: 0.875rem;">Pengaturan Lanjutan (Separasi candle, Neckline depth, Min. Conf, Vol Only)</summary>
                    <div class="row app-grid-wide mt-2 pt-3 border-top align-items-end">
                        <div class="col-xl-3 col-md-4 col-6">
                            <label class="form-label mb-2">Toleransi Low (%)</label>
                            <?= Html::input('number', 'tolerance', round($tolerancePercent, 1), ['class' => 'form-control form-control-sm', 'min' => 0.1, 'max' => 20, 'step' => 0.1]) ?>
                        </div>
                        <div class="col-xl-3 col-md-4 col-6">
                            <label class="form-label mb-2">Separasi Min - Maks</label>
                            <div class="input-group input-group-sm">
                                <?= Html::input('number', 'minSeparation', $minSeparation, ['class' => 'form-control', 'min' => 2, 'title' => 'Separasi minimum']) ?>
                                <span class="input-group-text">-</span>
                                <?= Html::input('number', 'maxSeparation', $maxSeparation, ['class' => 'form-control', 'min' => 2, 'title' => 'Separasi maksimum']) ?>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-4 col-6">
                            <label class="form-label mb-2">Neckline Min Depth (%)</label>
                            <?= Html::input('number', 'necklineMinDepth', round($necklineMinDepth * 100, 1), ['class' => 'form-control form-control-sm', 'min' => 0, 'max' => 50, 'step' => 0.1]) ?>
                        </div>
                        <div class="col-xl-3 col-md-4 col-6">
                            <label class="form-label mb-2">Confidence Minimum</label>
                            <?= Html::input('number', 'minConfidence', $minConfidence, ['class' => 'form-control form-control-sm', 'min' => 0, 'max' => 100]) ?>
                        </div>
                        <div class="col-md-6 col-12">
                            <div class="form-check mb-0">
                                <?= Html::checkbox('volOnly', $volOnly, ['class' => 'form-check-input', 'id' => 'volOnlyCheck', 'value' => 1]) ?>
                                <label class="form-check-label" for="volOnlyCheck">Hanya dengan Konfirmasi Volume (RVOL ≥ 1.3x atau Dry-Up)</label>
                            </div>
                        </div>
                        <div class="col-md-6 col-12">
                            <div class="form-check form-switch mb-0">
                                <?= Html::checkbox('useLearned', $useLearned, [
                                    'class' => 'form-check-input', 'id' => 'dbUseLearnedCheck', 'value' => 1, 'uncheck' => 0,
                                    'onchange' => 'this.form.submit()',
                                ]) ?>
                                <label class="form-check-label text-primary" for="dbUseLearnedCheck">
                                    ✨ Pakai Setup Optimal &amp; Learning TP Terpelajari (Per Saham &amp; TF)
                                </label>
                            </div>
                        </div>
                    </div>
                </details>
            </div>
        <?= Html::endForm() ?>
    </div>
</div>

<!-- 4. Tabel Hasil Scanner Unified -->
<div class="table-card-unified">
    <div class="table-card-header px-3 px-md-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2 flex-wrap">
            <span><?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-1']) ?> Daftar Peluang Saham Terdeteksi</span>
            <span class="badge bg-secondary badge-readable"><?= count($results) ?> Saham</span>
        </h5>
        <div class="app-micro-note">
            TF: <strong class="text-dark"><?= DoubleBottomService::getTimeframeLabel($timeframe) ?></strong>
            <span class="mx-2">&bull;</span>
            Mode: <strong class="text-dark"><?= $useLearned ? '✨ Setup Adaptif Terpelajari' : 'Standar Global' ?></strong>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-unified table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th style="min-width: 65px;">#</th>
                    <th style="min-width: 195px;"><?= $sortLink('symbol', 'Saham') ?></th>
                    <th class="text-center" style="min-width: 185px;">Rekomendasi</th>
                    <th style="min-width: 220px;">Pola W</th>
                    <th class="text-end" style="min-width: 190px;">Neckline (Entry)</th>
                    <th class="text-end" style="min-width: 120px;">Saat Ini</th>
                    <th class="text-center" style="min-width: 145px;"><?= $sortLink('distance', 'Jarak Neckline') ?></th>
                    <th class="text-end" style="min-width: 205px;">Target TP1 / TP2</th>
                    <th class="text-end" style="min-width: 135px;">Stop Loss</th>
                    <th class="text-center" style="min-width: 110px;"><?= $sortLink('rr', 'R:R Ratio') ?></th>
                    <th class="text-center" style="min-width: 145px;"><?= $sortLink('rvol', 'Volume') ?></th>
                    <th class="text-end" style="min-width: 115px;"><?= $sortLink('confidence', 'Conf.') ?></th>
                    <th class="text-center" style="min-width: 120px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($results)): ?>
                <tr>
                    <td colspan="13" class="text-center py-5">
                        <?= \app\helpers\SvgHelper::icon('inbox', ['class' => 'display-6 text-secondary d-block mb-3 mx-auto']) ?>
                        <strong class="d-block fs-6 text-dark mb-1">Tidak ada pola double bottom yang cocok dengan kriteria filter saat ini.</strong>
                        <p class="app-micro-note mb-0">Coba longgarkan toleransi atau pilih timeframe lain.</p>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($results as $i => $r): ?>
                <?php
                    $toTarget1 = $r['current_price'] > 0 ? ((($r['tp1_price'] ?? $r['target_price']) - $r['current_price']) / $r['current_price']) * 100 : 0;
                    $toTarget = $r['current_price'] > 0 ? ($r['target_price'] - $r['current_price']) / $r['current_price'] * 100 : 0;
                    $dist = (float) ($r['distance_neckline_pct'] ?? 0);
                    $bestRr = (float) ($r['best_rr'] ?? 0);
                    $tradeStatus = $r['trade_status'] ?? ($r['breakout'] ? 'breakout' : 'forming');
                    $rvol = (float) ($r['rvol'] ?? 1.0);
                    $tightSl = (float) ($r['stop_loss_tight'] ?? ($r['neckline'] * 0.98));
                    $slRiskPct = $r['current_price'] > 0 ? abs(($r['current_price'] - $tightSl) / $r['current_price'] * 100) : 0;
                ?>
                <tr>
                    <td class="app-micro-note fw-semibold app-num"><?= $i + 1 ?></td>
                    <td>
                        <div class="d-flex flex-column align-items-start gap-1">
                            <strong class="fs-6 text-primary"><?= Html::encode($r['symbol']) ?></strong>
                            <div class="app-micro-note text-truncate" style="max-width: 175px;" title="<?= Html::encode($r['stock_name']) ?>">
                                <?= Html::encode($r['stock_name']) ?>
                            </div>
                            <span class="badge bg-secondary text-white badge-readable"><?= Html::encode($r['sector'] ?? 'Stock') ?></span>
                        </div>
                    </td>
                    <td class="text-center">
                        <?php if ($tradeStatus === 'buy_zone'): ?>
                            <span class="badge bg-success badge-readable">BUY (Golden Zone)</span>
                        <?php elseif ($tradeStatus === 'retest'): ?>
                            <span class="badge bg-info text-dark badge-readable">BUY (Retest)</span>
                        <?php elseif ($tradeStatus === 'early_setup'): ?>
                            <span class="badge bg-primary badge-readable">⚡ EARLY (B2 Bounce)</span>
                        <?php elseif ($tradeStatus === 'extended'): ?>
                            <span class="badge bg-warning text-dark badge-readable">HATI-HATI (Extended)</span>
                        <?php elseif ($tradeStatus === 'overextended'): ?>
                            <span class="badge bg-danger badge-readable">TUNGGU PULLBACK</span>
                        <?php elseif ($tradeStatus === 'approaching'): ?>
                            <span class="badge bg-info text-white badge-readable">PANTAU BREAKOUT</span>
                        <?php else: ?>
                            <span class="badge bg-secondary badge-readable">WAITING</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="d-flex flex-column align-items-start gap-1">
                            <div class="fw-bold" style="font-size: 0.88rem;">
                                <?php if (($r['pattern_type'] ?? '') === 'Higher Low'): ?>
                                    <span class="text-success">Higher Low 🚀</span>
                                <?php elseif (($r['pattern_type'] ?? '') === 'Lower Low'): ?>
                                    <span class="text-dark">Shakeout Low</span>
                                <?php else: ?>
                                    <span class="text-primary">Twin Low</span>
                                <?php endif; ?>
                            </div>
                            <div class="app-micro-note app-num">
                                L1: $<?= number_format($r['low1_price'], 2) ?> &bull; L2: $<?= number_format($r['low2_price'], 2) ?>
                            </div>
                            <?php $learnedRow = $learnedMap[(int) ($r['stock_id'] ?? 0)] ?? null; ?>
                            <?php if (!empty($r['used_learned_config'])): ?>
                                <span class="badge bg-warning text-dark badge-readable" title="Memakai Toleransi &amp; Target TP optimal hasil learning">
                                    ✨ Tol <?= number_format((float)($r['tolerance_pct'] ?? 2.5), 1) ?>% &bull; <?= Html::encode(ucfirst((string)($r['tp_model'] ?? 'measured'))) ?>
                                </span>
                            <?php elseif ($learnedRow !== null): ?>
                                <span class="badge bg-light text-primary border badge-readable" title="Setup terbaik hasil learning: Tol <?= number_format((float)$learnedRow['tolerance_pct'], 1) ?>%, TP <?= Html::encode((string)$learnedRow['tp_model']) ?>, Net <?= ($learnedRow['combined_net_return'] >= 0 ? '+' : '') . number_format((float)$learnedRow['combined_net_return'], 1) ?>%">
                                    Best: Tol <?= number_format((float)$learnedRow['tolerance_pct'], 1) ?>% / <?= Html::encode(ucfirst((string)$learnedRow['tp_model'])) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="text-end app-num">
                        <strong class="text-dark" style="font-size: 0.95rem;">$<?= number_format($r['neckline'], 2) ?></strong>
                        <div class="app-micro-note">Zone: $<?= number_format($r['entry_zone_min'] ?? $r['neckline'], 2) ?> &ndash; $<?= number_format($r['entry_zone_max'] ?? ($r['neckline'] * 1.025), 2) ?></div>
                    </td>
                    <td class="text-end app-num">
                        <strong class="text-primary" style="font-size: 0.96rem;">$<?= number_format($r['current_price'], 2) ?></strong>
                    </td>
                    <td class="text-center app-num">
                        <?php if ($dist >= 0 && $dist <= 3.5): ?>
                            <span class="badge bg-success text-white badge-readable">+<?= number_format($dist, 1) ?>%</span>
                        <?php elseif ($dist > 3.5): ?>
                            <span class="badge bg-warning text-dark badge-readable">+<?= number_format($dist, 1) ?>%</span>
                        <?php else: ?>
                            <span class="badge bg-light text-dark border badge-readable"><?= number_format($dist, 1) ?>%</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end app-num">
                        <div class="d-flex flex-column gap-1 align-items-end">
                            <div class="text-success fw-bold" style="font-size: 0.88rem;">
                                <span class="badge bg-success text-white me-1 badge-readable" style="padding: 0.2rem 0.45rem !important;">TP1</span>
                                $<?= number_format($r['tp1_price'] ?? $r['target_price'], 2) ?>
                                <span class="fw-semibold">(+<?= number_format($toTarget1, 1) ?>%)</span>
                                <?php if (!empty($r['tp_calibrated'])): ?>
                                    <span class="badge bg-success-subtle text-success border badge-readable ms-1" style="padding: 0.16rem 0.4rem !important;">MFE</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-primary fw-semibold" style="font-size: 0.83rem;">
                                <span class="badge bg-primary-subtle text-primary border me-1 badge-readable" style="padding: 0.18rem 0.45rem !important;">TP2</span>
                                $<?= number_format($r['tp2_price'] ?? $r['target_price'], 2) ?>
                                <span>(+<?= number_format($toTarget, 1) ?>%)</span>
                            </div>
                        </div>
                    </td>
                    <td class="text-end app-num">
                        <strong class="text-danger" style="font-size: 0.9rem;">$<?= number_format($tightSl, 2) ?></strong>
                        <div class="app-micro-note fw-semibold">-<?= number_format($slRiskPct, 1) ?>%</div>
                    </td>
                    <td class="text-center app-num">
                        <?php if ($bestRr >= 2.0): ?>
                            <span class="badge bg-success badge-readable"><?= number_format($bestRr, 1) ?>x</span>
                        <?php elseif ($bestRr >= 1.5): ?>
                            <span class="badge bg-warning text-dark badge-readable"><?= number_format($bestRr, 1) ?>x</span>
                        <?php elseif ($bestRr > 0): ?>
                            <span class="badge bg-light text-dark border badge-readable"><?= number_format($bestRr, 1) ?>x</span>
                        <?php else: ?>
                            <span class="app-micro-note">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center app-num">
                        <?php if (!empty($r['volume_confirmed']) || $rvol >= 1.3): ?>
                            <span class="badge bg-success badge-readable" title="Relative Volume: <?= $rvol ?>x">🔥 RVOL <?= number_format($rvol, 1) ?>x</span>
                        <?php elseif (!empty($r['volume_dry_up'])): ?>
                            <span class="badge bg-info text-dark badge-readable" title="Volume Low 2 Mengering">💧 Dry-Up</span>
                        <?php else: ?>
                            <span class="badge bg-light text-dark border badge-readable">RVOL <?= number_format($rvol, 1) ?>x</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end app-num">
                        <?php $cc = $r['confidence'] >= 75 ? 'text-success' : ($r['confidence'] >= 55 ? 'text-warning-emphasis' : 'text-danger'); ?>
                        <span class="<?= $cc ?> fw-bold fs-6" title="Trade Score: <?= $r['trade_score'] ?? '-' ?> | Pattern Score: <?= $r['pattern_score'] ?? '-' ?>"><?= $r['confidence'] ?>%</span>
                        <?php if (isset($r['trade_score'])): ?>
                            <div class="app-micro-note">Trade: <?= $r['trade_score'] ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <?= Html::a(\app\helpers\SvgHelper::icon('bar-chart-fill') . ' Detail', array_merge(['double-bottom/detail', 'symbol' => $r['symbol']], $filterParams), ['class' => 'btn btn-sm btn-primary px-3 py-1 text-nowrap shadow-sm']) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Panduan Cara Menggunakan Informasi untuk Transaksi Saham yang Baik -->
<div class="card shadow-sm mt-4 border-0">
    <div class="card-header app-card-header">
        <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.98rem;">
            <?= \app\helpers\SvgHelper::icon('lightbulb-fill', ['class' => 'text-warning me-1']) ?> Panduan Eksekusi Trading Double Bottom untuk Hasil Maksimal
        </h6>
    </div>
    <div class="card-body p-3 p-md-4">
        <div class="row app-grid-wide">
            <div class="col-md-4">
                <h6 class="fw-bold text-success mb-2" style="font-size: 0.95rem;"><?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'me-1']) ?> 1. Kapan Harus Masuk Posisi (Entry)?</h6>
                <ul class="ps-3 mb-0" style="font-size: 0.875rem; line-height: 1.65; color: #334155;">
                    <li class="mb-2"><strong>Golden Buy Zone:</strong> Masuk saat harga berada di antara <code>Neckline</code> s/d <code>Neckline + 3.5%</code> sesaat setelah breakout terkonfirmasi.</li>
                    <li><strong>Retest Entry:</strong> Jika harga sudah terlanjur naik tinggi, JANGAN KEJAR! Tunggu harga kembali menguji neckline dengan volume mengecil.</li>
                </ul>
            </div>
            <div class="col-md-4">
                <h6 class="fw-bold text-danger mb-2" style="font-size: 0.95rem;"><?= \app\helpers\SvgHelper::icon('shield-fill-x', ['class' => 'me-1']) ?> 2. Disiplin Stop Loss</h6>
                <ul class="ps-3 mb-0" style="font-size: 0.875rem; line-height: 1.65; color: #334155;">
                    <li class="mb-2"><strong>Tight Stop Loss (2% di bawah Neckline):</strong> Jika harga berbalik turun menembus ke bawah neckline, itu adalah <em>False Breakout</em>. Batasi risiko dan keluar dengan kerugian minimal.</li>
                    <li>Hindari membiarkan floating loss melewati level support Low 1 &amp; Low 2.</li>
                </ul>
            </div>
            <div class="col-md-4">
                <h6 class="fw-bold text-primary mb-2" style="font-size: 0.95rem;"><?= \app\helpers\SvgHelper::icon('cash-stack', ['class' => 'me-1']) ?> 3. Ambil Keuntungan Bertahap (Scaling Out)</h6>
                <ul class="ps-3 mb-0" style="font-size: 0.875rem; line-height: 1.65; color: #334155;">
                    <li class="mb-2"><strong>TP1 (Conservative):</strong> Jual 50% lot saat mencapai TP1, lalu segera pindahkan Stop Loss ke titik impas (Breakeven) untuk <em>Free Trade</em>.</li>
                    <li><strong>TP2 (Full Measured Move):</strong> Likuidasi sisa posisi di target teknikal penuh.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
