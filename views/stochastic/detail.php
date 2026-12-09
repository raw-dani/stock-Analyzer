<?php

declare(strict_types=1);

use app\assets\ChartAsset;
use app\helpers\SvgHelper;
use app\services\BacktestMetricsHelper;
use app\services\StochasticService;
use app\services\StochLearningService;
use yii\bootstrap5\Html;
use yii\helpers\Url;

/** @var yii\web\View $this */
/** @var app\models\Stock $stock */
/** @var array $analysis */
/** @var array $params */
/** @var array $timeframes */
/** @var bool $runBacktest */
/** @var array|null $backtestResult */
/** @var array|null $learningResult */
/** @var int $btLookback */
/** @var string $btTpModel */
/** @var bool $btTrendFilter */
/** @var bool $btCandleConfirm */
/** @var bool $runLearn */
/** @var string $learnMode */
/** @var app\models\StochLearningProfile|null $bestLearned */
/** @var bool $autoAppliedLearned */
/** @var app\models\StochLearningProfile|null $recordedProfile */
/** @var app\models\StochLearningProfile[] $leaderboard */
/** @var app\models\StochLearningProfile[] $bySetup */
/** @var array<int, app\models\StochLearningProfile|null> $crossTfSummary */

ChartAsset::register($this);

$timeframe = (int) ($params['timeframe'] ?? StochasticService::TIMEFRAME_1D);
$periodK = (int) ($params['periodK'] ?? 14);
$smoothK = (int) ($params['smoothK'] ?? 3);
$periodD = (int) ($params['periodD'] ?? 3);
$lookback = (int) ($params['lookback'] ?? 80);
$tfLabel = $timeframes[$timeframe] ?? '1D';
$setupLabel = sprintf('Stoch(%d, %d, %d)', $periodK, $smoothK, $periodD);

$this->title = "{$stock->symbol} — Analisis Stochastic Oscillator {$setupLabel} ({$tfLabel})";
$this->params['breadcrumbs'][] = ['label' => 'Stochastic Strategy', 'url' => ['/stochastic/index', 'timeframe' => $timeframe]];
$this->params['breadcrumbs'][] = $stock->symbol;

$action = (string) ($analysis['action'] ?? StochasticService::ACTION_WATCH);
$actionBadgeClass = match ($action) {
    StochasticService::ACTION_STRONG_BUY => 'bg-success',
    StochasticService::ACTION_BUY => 'bg-primary',
    StochasticService::ACTION_SELL => 'bg-danger',
    StochasticService::ACTION_TAKE_PROFIT => 'bg-warning text-dark',
    default => 'bg-secondary',
};

$chg = (float) ($analysis['change_pct'] ?? 0.0);
$chgClass = $chg >= 0 ? 'text-success' : 'text-danger';

$checklist = is_array($analysis['checklist'] ?? null) ? $analysis['checklist'] : [];
$passedCount = 0;
foreach ($checklist as $chk) {
    if (!empty($chk['pass'])) {
        $passedCount++;
    }
}

$candles = is_array($analysis['candles'] ?? null) ? $analysis['candles'] : [];
$dates = is_array($analysis['dates'] ?? null) ? $analysis['dates'] : [];
$kSeries = is_array($analysis['k_series'] ?? null) ? $analysis['k_series'] : [];
$dSeries = is_array($analysis['d_series'] ?? null) ? $analysis['d_series'] : [];

$ohlcData = [];
$volData = [];
foreach ($candles as $c) {
    $o = round((float) $c['open'], 2);
    $cl = round((float) $c['close'], 2);
    $l = round((float) $c['low'], 2);
    $h = round((float) $c['high'], 2);
    $ohlcData[] = [$o, $cl, $l, $h];
    $volData[] = [
        'value' => (int) ($c['volume'] ?? 0),
        'itemStyle' => ['color' => $cl >= $o ? 'rgba(25, 135, 84, 0.45)' : 'rgba(220, 53, 69, 0.45)'],
    ];
}

$entryPrice = (float) ($analysis['entry_price'] ?? 0.0);
$stopLoss = (float) ($analysis['stop_loss'] ?? 0.0);
$tp1 = (float) ($analysis['target_profit_1'] ?? 0.0);
$tp2 = (float) ($analysis['target_profit_2'] ?? 0.0);
$tp3 = (float) ($analysis['target_profit_3'] ?? round($tp2 * 1.03, 2));

$markLines = [
    ['yAxis' => $entryPrice, 'name' => 'Entry', 'lineStyle' => ['color' => '#0d6efd', 'type' => 'solid', 'width' => 1.5], 'label' => ['formatter' => 'Entry: ' . number_format($entryPrice, 2), 'position' => 'insideEndTop']],
    ['yAxis' => $stopLoss, 'name' => 'SL', 'lineStyle' => ['color' => '#dc3545', 'type' => 'dashed', 'width' => 1.5], 'label' => ['formatter' => 'SL: ' . number_format($stopLoss, 2), 'position' => 'insideEndBottom']],
    ['yAxis' => $tp1, 'name' => 'TP1', 'lineStyle' => ['color' => '#198754', 'type' => 'dashed', 'width' => 1.5], 'label' => ['formatter' => 'TP1: ' . number_format($tp1, 2), 'position' => 'insideEndTop']],
    ['yAxis' => $tp2, 'name' => 'TP2', 'lineStyle' => ['color' => '#0dcaf0', 'type' => 'dashed', 'width' => 1.2], 'label' => ['formatter' => 'TP2: ' . number_format($tp2, 2), 'position' => 'insideEndTop']],
];
if ($tp3 > 0) {
    $markLines[] = ['yAxis' => $tp3, 'name' => 'TP3', 'lineStyle' => ['color' => '#6f42c1', 'type' => 'dotted', 'width' => 1.5], 'label' => ['formatter' => 'TP3: ' . number_format($tp3, 2), 'position' => 'insideEndTop']];
}
if (!empty($analysis['fib50']) && (float) $analysis['fib50'] > 0) {
    $markLines[] = ['yAxis' => (float) $analysis['fib50'], 'name' => 'Fib 50%', 'lineStyle' => ['color' => '#f59e0b', 'type' => 'dotted', 'width' => 1], 'label' => ['formatter' => 'Fib 50%: ' . number_format((float) $analysis['fib50'], 2), 'position' => 'insideStartTop']];
}

$chartOption = [
    'animation' => false,
    'tooltip' => [
        'trigger' => 'axis',
        'axisPointer' => ['type' => 'cross'],
    ],
    'axisPointer' => [
        'link' => [['xAxisIndex' => 'all']],
    ],
    'grid' => [
        ['left' => '6%', 'right' => '6%', 'top' => '6%', 'height' => '52%'],
        ['left' => '6%', 'right' => '6%', 'top' => '63%', 'height' => '10%'],
        ['left' => '6%', 'right' => '6%', 'top' => '78%', 'height' => '16%'],
    ],
    'xAxis' => [
        ['type' => 'category', 'data' => $dates, 'boundaryGap' => true, 'axisLine' => ['onZero' => false], 'axisLabel' => ['show' => false], 'gridIndex' => 0],
        ['type' => 'category', 'data' => $dates, 'boundaryGap' => true, 'axisLabel' => ['show' => false], 'gridIndex' => 1],
        ['type' => 'category', 'data' => $dates, 'boundaryGap' => true, 'gridIndex' => 2],
    ],
    'yAxis' => [
        ['scale' => true, 'splitArea' => ['show' => true], 'gridIndex' => 0],
        ['scale' => true, 'splitNumber' => 2, 'axisLabel' => ['show' => false], 'axisLine' => ['show' => false], 'splitLine' => ['show' => false], 'gridIndex' => 1],
        ['min' => 0, 'max' => 100, 'interval' => 20, 'gridIndex' => 2],
    ],
    'dataZoom' => [
        ['type' => 'inside', 'xAxisIndex' => [0, 1, 2], 'start' => 20, 'end' => 100],
        ['show' => true, 'xAxisIndex' => [0, 1, 2], 'type' => 'slider', 'bottom' => '0%', 'height' => 18, 'start' => 20, 'end' => 100],
    ],
    'series' => [
        [
            'name' => $stock->symbol,
            'type' => 'candlestick',
            'xAxisIndex' => 0,
            'yAxisIndex' => 0,
            'data' => $ohlcData,
            'itemStyle' => [
                'color' => '#198754',
                'color0' => '#dc3545',
                'borderColor' => '#198754',
                'borderColor0' => '#dc3545',
            ],
            'markLine' => [
                'symbol' => ['none', 'none'],
                'silent' => true,
                'data' => $markLines,
            ],
        ],
        [
            'name' => 'Volume',
            'type' => 'bar',
            'xAxisIndex' => 1,
            'yAxisIndex' => 1,
            'data' => $volData,
        ],
        [
            'name' => '%K (' . $periodK . ',' . $smoothK . ')',
            'type' => 'line',
            'xAxisIndex' => 2,
            'yAxisIndex' => 2,
            'data' => array_map(fn ($v) => $v !== null ? round((float) $v, 2) : null, $kSeries),
            'smooth' => true,
            'showSymbol' => false,
            'lineStyle' => ['color' => '#2563eb', 'width' => 2],
            'markLine' => [
                'symbol' => ['none', 'none'],
                'silent' => true,
                'data' => [
                    ['yAxis' => 80, 'lineStyle' => ['color' => '#dc3545', 'type' => 'dashed'], 'label' => ['formatter' => '80 Overbought']],
                    ['yAxis' => 20, 'lineStyle' => ['color' => '#198754', 'type' => 'dashed'], 'label' => ['formatter' => '20 Oversold']],
                ],
            ],
        ],
        [
            'name' => '%D (' . $periodD . ')',
            'type' => 'line',
            'xAxisIndex' => 2,
            'yAxisIndex' => 2,
            'data' => array_map(fn ($v) => $v !== null ? round((float) $v, 2) : null, $dSeries),
            'smooth' => true,
            'showSymbol' => false,
            'lineStyle' => ['color' => '#f97316', 'width' => 1.5, 'type' => 'dashed'],
        ],
    ],
];
$chartJson = json_encode($chartOption, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$this->registerJs(<<<JS
(function() {
    var dom = document.getElementById('stochastic-echarts-container');
    if (!dom || typeof echarts === 'undefined') return;
    var ch = echarts.init(dom);
    ch.setOption({$chartJson});
    window.addEventListener('resize', function() { ch.resize(); });
})();
JS
);
?>

<!-- Hero Summary Header -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start align-items-lg-center gap-3 gap-lg-4">
            <div style="max-width: 780px;">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <h1 class="app-hero-title mb-0">
                        <?= Html::encode($stock->symbol) ?>
                        <small class="fs-6 fw-normal" style="color: #475569;">&mdash; <?= Html::encode($stock->name) ?></small>
                    </h1>
                    <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($stock->exchange ?: 'IDX/US') ?></span>
                    <span class="badge bg-secondary badge-readable"><?= Html::encode($stock->sector ?: 'General') ?></span>
                    <span class="badge bg-info text-dark badge-readable"><?= Html::encode($setupLabel) ?></span>
                    <span class="badge <?= $actionBadgeClass ?> badge-readable"><?= Html::encode($action) ?></span>
                </div>
                <p class="app-hero-desc mb-3" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                    Harga Terkini: <strong class="app-num text-dark"><?= number_format((float) $analysis['current_price'], 2) ?></strong>
                    <span class="fw-bold app-num <?= $chgClass ?>">(<?= ($chg >= 0 ? '+' : '') . number_format($chg, 2) ?>%)</span>
                    <span class="mx-2">&bull;</span>
                    %K: <strong class="app-num text-dark"><?= number_format((float) $analysis['curr_k'], 2) ?></strong>
                    <span class="mx-1">&bull;</span>
                    %D: <strong class="app-num text-dark"><?= number_format((float) $analysis['curr_d'], 2) ?></strong>
                    <span class="mx-2">&bull;</span>
                    Zona: <strong class="text-dark"><?= Html::encode($analysis['zone']) ?></strong>
                    <span class="mx-2">&bull;</span>
                    Confidence: <strong class="app-num text-primary"><?= (int) $analysis['confidence_score'] ?>%</strong>
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <span class="badge badge-readable <?= !empty($analysis['is_above_ema20']) ? 'bg-success-subtle text-success border border-success' : 'bg-danger-subtle text-danger border border-danger' ?>">
                        EMA20: <?= $analysis['ema20'] !== null ? number_format((float) $analysis['ema20'], 2) : '-' ?>
                    </span>
                    <span class="badge badge-readable <?= !empty($analysis['is_above_ma50']) ? 'bg-success-subtle text-success border border-success' : 'bg-danger-subtle text-danger border border-danger' ?>">
                        MA50: <?= $analysis['ma50'] !== null ? number_format((float) $analysis['ma50'], 2) : '-' ?>
                    </span>
                    <span class="badge badge-readable <?= !empty($analysis['is_golden_pocket']) ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>">
                        Fib Golden Zone: <?= !empty($analysis['is_golden_pocket']) ? 'AKTIF (50%-61.8%)' : 'Di Luar Zona' ?>
                    </span>
                    <span class="badge bg-info-subtle text-dark border badge-readable">
                        Candle: <?= Html::encode($analysis['candle_pattern'] ?? '-') ?>
                    </span>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                <div class="btn-group-tf btn-group btn-group-sm p-1 bg-light rounded-pill border shadow-sm flex-wrap" role="group" aria-label="Timeframe switcher">
                    <?php foreach ($timeframes as $tfVal => $tfName): ?>
                        <?= Html::a(
                            Html::encode(StochasticService::getTimeframeLabel((int) $tfVal)),
                            ['/stochastic/detail', 'symbol' => $stock->symbol, 'timeframe' => $tfVal],
                            ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ((int) $timeframe === (int) $tfVal ? 'active' : '')]
                        ) ?>
                    <?php endforeach; ?>
                </div>
                <?= Html::a(
                    SvgHelper::icon('graph-up-arrow') . ' Uji Backtest',
                    ['/stochastic/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'backtest' => 1],
                    ['class' => 'btn btn-sm px-3 ' . ($runBacktest ? 'btn-success fw-bold shadow-sm' : 'btn-outline-primary shadow-sm')]
                ) ?>
                <?= Html::a(
                    SvgHelper::icon('arrow-left') . ' Kembali ke Scanner',
                    ['/stochastic/index', 'timeframe' => $timeframe],
                    ['class' => 'btn btn-outline-secondary btn-sm px-3 fw-semibold']
                ) ?>
            </div>
        </div>
    </div>
</div>

<!-- Alerts -->
<?php if (!empty($analysis['is_fallback_tf'])): ?>
    <div class="alert alert-warning border-warning d-flex align-items-center gap-2 py-3 px-3 px-md-4 mb-4">
        <span>⚠️</span>
        <div style="font-size: 0.9rem; line-height: 1.55;">
            Data intraday <strong><?= Html::encode($tfLabel) ?></strong> untuk <?= Html::encode($stock->symbol) ?> belum mencukupi, sehingga sistem otomatis beralih ke data <strong>Daily (1D)</strong>.
        </div>
    </div>
<?php endif; ?>

<?php if ($autoAppliedLearned && $bestLearned !== null): ?>
    <div class="alert alert-success border-success bg-success bg-opacity-10 d-flex flex-wrap justify-content-between align-items-center gap-3 p-3 p-md-4 mb-4">
        <div style="font-size: 0.92rem; line-height: 1.55;">
            <strong>✨ Setup Optimal Terpelajari Diterapkan Otomatis:</strong>
            <span class="badge bg-primary ms-1 badge-readable"><?= Html::encode($bestLearned->getSetupLabel()) ?></span>
            &bull; Model TP: <span class="badge bg-info text-dark badge-readable"><?= Html::encode(BacktestMetricsHelper::getTpLabel((string) $bestLearned->tp_model)) ?></span>
            &bull; Kepastian: <strong class="app-num"><?= number_format((float) $bestLearned->certainty_score, 1) ?>%</strong>
            (diuji <?= (int) $bestLearned->backtest_count ?>x)
        </div>
        <?= Html::a(
            'Reset ke Default (14, 3, 3)',
            ['/stochastic/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'useDefault' => 1],
            ['class' => 'btn btn-sm btn-outline-dark px-3']
        ) ?>
    </div>
<?php endif; ?>

<!-- 6 Highlight Price Cards (Entry, SL, TP1, TP2, TP3, R:R) -->
<div class="row app-grid-wide mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="app-stat-tile border-primary">
            <div class="app-label text-primary mb-2">ENTRY PRICE</div>
            <div class="fs-5 fw-bold text-primary app-num mb-1"><?= number_format($entryPrice, 2) ?></div>
            <div class="app-micro-note">Sinyal: <span class="badge badge-readable bg-<?= Html::encode($analysis['strategy_badge'] ?? 'secondary') ?>"><?= Html::encode($analysis['strategy_name'] ?? ($analysis['signal'] ?? '-')) ?></span></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="app-stat-tile border-danger">
            <div class="app-label text-danger mb-2">STOP LOSS</div>
            <div class="fs-5 fw-bold text-danger app-num mb-1"><?= number_format($stopLoss, 2) ?></div>
            <div class="app-micro-note text-danger fw-semibold app-num">-<?= number_format((float) $analysis['stop_loss_pct'], 2) ?>%</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="app-stat-tile border-success">
            <div class="app-label text-success mb-2">TARGET PROFIT 1</div>
            <div class="fs-5 fw-bold text-success app-num mb-1"><?= number_format($tp1, 2) ?></div>
            <div class="app-micro-note text-success fw-semibold app-num">+<?= number_format((float) $analysis['target_profit_1_pct'], 2) ?>%</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="app-stat-tile" style="border-color: #0e7490;">
            <div class="app-label text-cyan mb-2">TARGET PROFIT 2</div>
            <div class="fs-5 fw-bold text-cyan app-num mb-1" style="color: #0e7490;"><?= number_format($tp2, 2) ?></div>
            <div class="app-micro-note text-cyan fw-semibold app-num" style="color: #0e7490;">+<?= number_format((float) $analysis['target_profit_2_pct'], 2) ?>%</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="app-stat-tile" style="border-color: #8b5cf6;">
            <div class="app-label mb-2" style="color: #5b21b6;">TARGET PROFIT 3</div>
            <div class="fs-5 fw-bold app-num mb-1" style="color: #5b21b6;"><?= number_format($tp3, 2) ?></div>
            <div class="app-micro-note fw-semibold app-num d-flex align-items-center gap-1 flex-wrap" style="color: #5b21b6;">
                <span>+<?= number_format((float) ($analysis['target_profit_3_pct'] ?? 0), 2) ?>%</span>
                <?php if (!empty($analysis['tp_calibrated'])): ?>
                    <span class="badge bg-success-subtle text-success border border-success badge-readable">MFE</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="app-stat-tile">
            <div class="app-label mb-2">RISK : REWARD</div>
            <div class="fs-5 fw-bold text-dark app-num mb-1">1 : <?= number_format((float) $analysis['risk_reward_ratio'], 2) ?></div>
            <div class="app-micro-note text-truncate" title="<?= Html::encode((string) ($analysis['tp_source'] ?? '')) ?>">
                <?= Html::encode((string) ($analysis['tp_source'] ?? 'Static RR')) ?>
            </div>
        </div>
    </div>
</div>

<!-- Backtest & Learning Control Panel -->
<div class="card border-0 shadow-sm mb-4" id="backtest-form-box">
    <div class="card-header app-card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.95rem;">
            <?= SvgHelper::icon('sliders', ['class' => 'text-primary me-1']) ?> Parameter Osilator, Walk-Forward Backtest &amp; Adaptive Learning
        </h6>
        <span class="app-micro-note">Atur %K / Smooth / %D, pilih Model TP, lalu uji atau biarkan sistem mencari setup paling menguntungkan.</span>
    </div>
    <div class="card-body p-3 p-md-4">
        <form method="get" action="<?= Url::to(['/stochastic/detail']) ?>">
            <input type="hidden" name="symbol" value="<?= Html::encode($stock->symbol) ?>">
            <input type="hidden" name="timeframe" value="<?= (int) $timeframe ?>">

            <div class="row app-grid-wide align-items-end">
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">%K Period</label>
                    <input type="number" name="periodK" min="3" max="50" class="form-control form-control-sm" value="<?= $periodK ?>">
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Smooth %K</label>
                    <input type="number" name="smoothK" min="1" max="15" class="form-control form-control-sm" value="<?= $smoothK ?>">
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">%D Period</label>
                    <input type="number" name="periodD" min="1" max="15" class="form-control form-control-sm" value="<?= $periodD ?>">
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Horizon Backtest</label>
                    <select name="btLookback" class="form-select form-select-sm">
                        <?php foreach ([150 => '150 Bar', 300 => '300 Bar (Standar)', 500 => '500 Bar (Panjang)'] as $lbVal => $lbLabel): ?>
                            <option value="<?= $lbVal ?>" <?= (int) $btLookback === $lbVal ? 'selected' : '' ?>><?= $lbLabel ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Model Target TP</label>
                    <?= Html::dropDownList('btTpModel', $btTpModel, BacktestMetricsHelper::getTpModels(), ['class' => 'form-select form-select-sm']) ?>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Mode Auto-Learning</label>
                    <select name="learnMode" class="form-select form-select-sm border-warning">
                        <option value="<?= StochLearningService::MODE_QUICK ?>" <?= $learnMode === StochLearningService::MODE_QUICK ? 'selected' : '' ?>>Quick Search</option>
                        <option value="<?= StochLearningService::MODE_DEEP ?>" <?= $learnMode === StochLearningService::MODE_DEEP ? 'selected' : '' ?>>Deep Grid (%K 5–21 Multi-Horizon)</option>
                    </select>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Filter Proteksi</label>
                    <div class="form-check form-switch pt-1 mb-0">
                        <input type="hidden" name="btTrendFilter" value="0">
                        <input class="form-check-input" type="checkbox" name="btTrendFilter" value="1" id="btTrendFilterChk" <?= $btTrendFilter ? 'checked' : '' ?>>
                        <label class="form-check-label" for="btTrendFilterChk">Trend MA50 Guard</label>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Konfirmasi Candle</label>
                    <div class="form-check form-switch pt-1 mb-0">
                        <input type="hidden" name="btCandleConfirm" value="0">
                        <input class="form-check-input" type="checkbox" name="btCandleConfirm" value="1" id="btCandleConfirmChk" <?= $btCandleConfirm ? 'checked' : '' ?>>
                        <label class="form-check-label" for="btCandleConfirmChk">Bullish Bar Filter</label>
                    </div>
                </div>
                <div class="col-xl-8 col-12 d-flex flex-wrap gap-2 gap-md-3">
                    <button type="submit" name="backtest" value="1" class="btn btn-primary btn-sm fw-bold px-4 shadow-sm">
                        <?= SvgHelper::icon('play-fill') ?> Jalankan Backtest &amp; Latih Setup
                    </button>
                    <button type="submit" name="learn" value="1" class="btn btn-warning text-dark btn-sm fw-bold px-4 shadow-sm flex-grow-1">
                        <?= SvgHelper::icon('cpu') ?> Auto-Learning Setup Terbaik
                    </button>
                    <button type="submit" class="btn btn-outline-secondary btn-sm px-3">
                        Terapkan Parameter Live Saja
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Backtest Result Section -->
<?php if ($runBacktest && $backtestResult !== null): ?>
    <?= $this->render('_backtest_section', [
        'backtestResult' => $backtestResult,
        'recordedProfile' => $recordedProfile,
        'stock' => $stock,
    ]) ?>
<?php endif; ?>

<!-- Adaptive Learning Section -->
<?= $this->render('_learning_section', [
    'stock' => $stock,
    'timeframe' => $timeframe,
    'timeframes' => $timeframes,
    'bestLearned' => $bestLearned,
    'leaderboard' => $leaderboard,
    'bySetup' => $bySetup,
    'crossTfSummary' => $crossTfSummary,
    'btLookback' => $btLookback,
    'autoAppliedLearned' => $autoAppliedLearned,
    'periodK' => $periodK,
    'smoothK' => $smoothK,
    'periodD' => $periodD,
]) ?>

<!-- Two Column Trading Plan & 6-Point Checklist -->
<div class="row app-grid-wide mb-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.98rem;">📋 Rencana Trading &amp; Level Kunci</h6>
                <span class="badge <?= $actionBadgeClass ?> badge-readable"><?= Html::encode($action) ?></span>
            </div>
            <div class="card-body p-3 p-md-4">
                <?php if (!empty($analysis['shakeout_low']['detected'])): ?>
                    <div class="alert alert-success py-2 px-3 mb-3" style="font-size: 0.88rem;">
                        <strong>🧹 Shakeout Low Sweep Terdeteksi!</strong>
                        <?= Html::encode((string) ($analysis['shakeout_low']['description'] ?? 'Sweep likuiditas lalu rebound kuat.')) ?>
                    </div>
                <?php endif; ?>
                <?php if (($analysis['divergence']['type'] ?? '') === 'BULLISH_REGULAR'): ?>
                    <div class="alert alert-info py-2 px-3 mb-3" style="font-size: 0.88rem;">
                        <strong>📐 Bullish Divergence Aktif:</strong> Harga mencetak Lower Low sementara %K membentuk Higher Low.
                    </div>
                <?php endif; ?>
                <?php if (!empty($analysis['is_quick_rebound'])): ?>
                    <div class="alert alert-primary py-2 px-3 mb-3" style="font-size: 0.88rem;">
                        <strong>⚡ Intraday Quick Rebound (+3%)</strong> — Score: <strong class="app-num"><?= (int) $analysis['quick_rebound_score'] ?>/100</strong>
                        &bull; Ruang ke Swing High 20-bar: <strong class="app-num">+<?= number_format((float) $analysis['room_to_resistance_pct'], 2) ?>%</strong>
                    </div>
                <?php endif; ?>

                <div class="table-responsive">
                    <table class="table table-borderless app-kv-table align-middle mb-0">
                        <tbody>
                            <tr class="border-bottom">
                                <td>Ulasan Sinyal</td>
                                <td class="fw-semibold text-end text-dark"><?= Html::encode($analysis['description']) ?></td>
                            </tr>
                            <tr class="border-bottom">
                                <td>Sumber Kalibrasi TP</td>
                                <td class="fw-semibold text-end text-dark"><?= Html::encode((string) ($analysis['tp_source'] ?? 'Static RR')) ?></td>
                            </tr>
                            <tr class="border-bottom">
                                <td>Tren EMA20 / MA50</td>
                                <td class="fw-semibold text-end app-num text-dark">
                                    <?= $analysis['ema20'] !== null ? number_format((float) $analysis['ema20'], 2) : '-' ?> /
                                    <?= $analysis['ma50'] !== null ? number_format((float) $analysis['ma50'], 2) : '-' ?>
                                    <span class="badge bg-light text-dark border ms-1 badge-readable"><?= Html::encode($analysis['trend_bias'] ?? 'NEUTRAL') ?></span>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td>Fibonacci Swing Range</td>
                                <td class="fw-semibold text-end app-num text-dark">
                                    Low <?= number_format((float) ($analysis['swing_low'] ?? 0), 2) ?> — High <?= number_format((float) ($analysis['swing_high'] ?? 0), 2) ?>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td>Golden Pocket (50% / 61.8%)</td>
                                <td class="fw-semibold text-end app-num <?= !empty($analysis['is_golden_pocket']) ? 'text-warning-emphasis' : 'text-dark' ?>">
                                    <?= number_format((float) ($analysis['fib50'] ?? 0), 2) ?> — <?= number_format((float) ($analysis['fib618'] ?? 0), 2) ?>
                                </td>
                            </tr>
                            <tr>
                                <td>RVOL (20-Bar) &amp; ATR%</td>
                                <td class="fw-semibold text-end app-num text-dark"><?= number_format((float) $analysis['rvol'], 2) ?>x &bull; ATR <?= number_format((float) ($analysis['atr_pct'] ?? 0), 2) ?>%</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.98rem;">✅ 6-Point Multi-Strategy Trading Checklist</h6>
                <span class="badge badge-readable <?= $passedCount >= 4 ? 'bg-success' : ($passedCount >= 3 ? 'bg-warning text-dark' : 'bg-secondary') ?>">
                    <?= $passedCount ?> / <?= count($checklist) ?> Terpenuhi
                </span>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="list-group list-group-flush app-checklist mb-3">
                    <?php foreach ($checklist as $item): ?>
                        <?php $ok = !empty($item['pass']); ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-bold text-dark mb-1" style="font-size: 0.9rem;"><?= Html::encode($item['label']) ?></div>
                                <div class="app-micro-note"><?= Html::encode($item['detail']) ?></div>
                            </div>
                            <span class="fs-5 flex-shrink-0 <?= $ok ? 'text-success' : 'text-danger' ?>">
                                <?= SvgHelper::icon($ok ? 'check-circle-fill' : 'x-circle-fill') ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="bg-light rounded border p-3" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                    <strong class="text-dark">Strategi Eksekusi Multi-Target:</strong>
                    Realisasikan sebagian posisi di <strong>TP1 (+<?= number_format((float) $analysis['target_profit_1_pct'], 1) ?>%)</strong> dan geser Stop Loss ke harga beli (Break Even), biarkan sisa posisi mengejar <strong>TP2</strong> hingga <strong>TP3</strong>.
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Interactive Position Sizing & Multi-Target TP Calculator -->
<div class="card border-0 shadow-sm mb-4" id="stoch-position-calculator">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.98rem;">
            <?= SvgHelper::icon('calculator', ['class' => 'text-primary me-1']) ?> Kalkulator Ukuran Posisi &amp; Multi-Target TP (TP1 / TP2 / TP3)
        </h6>
        <span class="badge bg-light text-dark border badge-readable">Simulasi Manajemen Risiko Otomatis</span>
    </div>
    <div class="card-body p-3 p-md-4">
        <div class="row app-grid-wide mb-3">
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Total Modal Trading</label>
                <input type="number" id="calcCapital" class="form-control form-control-sm" value="10000" min="10" step="100">
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Risiko / Trade (%)</label>
                <input type="number" id="calcRiskPct" class="form-control form-control-sm" value="1.5" min="0.1" max="10" step="0.1">
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Harga Entry</label>
                <input type="number" id="calcEntry" class="form-control form-control-sm" value="<?= round($entryPrice, 2) ?>" step="0.01">
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Stop Loss</label>
                <input type="number" id="calcSl" class="form-control form-control-sm" value="<?= round($stopLoss, 2) ?>" step="0.01">
            </div>
            <div class="col-xl-4 col-md-8 col-12">
                <label class="form-label mb-2">Skema Realisasi Target Profit</label>
                <select id="calcTpScheme" class="form-select form-select-sm">
                    <option value="tp1">TP1 Konservatif (<?= number_format($tp1, 2) ?> | +<?= number_format((float) $analysis['target_profit_1_pct'], 1) ?>%)</option>
                    <option value="tp2" selected>TP2 Seimbang (<?= number_format($tp2, 2) ?> | +<?= number_format((float) $analysis['target_profit_2_pct'], 1) ?>%)</option>
                    <option value="tp3">TP3 Agresif (<?= number_format($tp3, 2) ?> | +<?= number_format((float) ($analysis['target_profit_3_pct'] ?? 0), 1) ?>%)</option>
                    <option value="split">Split Scaling 40% TP1 / 40% TP2 / 20% TP3</option>
                </select>
            </div>
        </div>

        <div class="row app-grid-wide mt-2 pt-3 border-top">
            <div class="col-lg-3 col-6">
                <div class="app-stat-tile text-center">
                    <div class="app-label mb-2">MAKS. RISIKO NOMINAL</div>
                    <div class="h4 mb-0 fw-bold text-danger app-num" id="calcRiskVal">-</div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="app-stat-tile text-center">
                    <div class="app-label mb-2">UKURAN POSISI DISARANKAN</div>
                    <div class="h4 mb-1 fw-bold text-primary app-num" id="calcQtyVal">-</div>
                    <div class="app-micro-note fw-semibold app-num" id="calcPosVal">-</div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="app-stat-tile text-center">
                    <div class="app-label mb-2">POTENSI PROFIT</div>
                    <div class="h4 mb-0 fw-bold text-success app-num" id="calcProfitVal">-</div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="app-stat-tile text-center">
                    <div class="app-label mb-2">RISK : REWARD SKEMA</div>
                    <div class="h4 mb-0 fw-bold text-dark app-num" id="calcRrVal">-</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Main Interactive ECharts Candlestick + Stochastic Oscillator Chart -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.98rem;">
            📈 Grafik Harga <?= Html::encode($stock->symbol) ?> &amp; <?= Html::encode($setupLabel) ?> (<?= Html::encode($tfLabel) ?>)
        </h6>
        <span class="app-micro-note">Garis horizontal menampilkan Entry, Stop Loss, TP1, TP2, TP3, dan Fibonacci 50%</span>
    </div>
    <div class="card-body p-3 p-md-4">
        <div id="stochastic-echarts-container" style="height: 540px; width: 100%;"></div>
    </div>
</div>

<script>
(function() {
    var tp1 = <?= json_encode($tp1) ?>;
    var tp2 = <?= json_encode($tp2) ?>;
    var tp3 = <?= json_encode($tp3) ?>;

    function recalcPositionSizing() {
        var capital = parseFloat(document.getElementById('calcCapital').value) || 0;
        var riskPct = parseFloat(document.getElementById('calcRiskPct').value) || 0;
        var entry = parseFloat(document.getElementById('calcEntry').value) || 0;
        var sl = parseFloat(document.getElementById('calcSl').value) || 0;
        var scheme = document.getElementById('calcTpScheme').value;

        var riskBudget = capital * (riskPct / 100);
        var riskPerUnit = Math.max(0.01, entry - sl);
        var units = Math.max(0, Math.floor(riskBudget / riskPerUnit));
        var posCost = units * entry;

        var targetPx = tp2;
        if (scheme === 'tp1') targetPx = tp1;
        else if (scheme === 'tp3') targetPx = tp3;
        else if (scheme === 'split') targetPx = (tp1 * 0.4) + (tp2 * 0.4) + (tp3 * 0.2);

        var rewardPerUnit = Math.max(0, targetPx - entry);
        var estProfit = units * rewardPerUnit;
        var rr = riskPerUnit > 0 ? (rewardPerUnit / riskPerUnit) : 0;

        document.getElementById('calcRiskVal').textContent = riskBudget.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('calcQtyVal').textContent = units.toLocaleString() + ' unit';
        document.getElementById('calcPosVal').textContent = 'Nilai: ' + posCost.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('calcProfitVal').textContent = '+' + estProfit.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('calcRrVal').textContent = '1 : ' + rr.toFixed(2);
    }

    ['calcCapital', 'calcRiskPct', 'calcEntry', 'calcSl', 'calcTpScheme'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', recalcPositionSizing);
            el.addEventListener('change', recalcPositionSizing);
        }
    });
    recalcPositionSizing();
})();
</script>
