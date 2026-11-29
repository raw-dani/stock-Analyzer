<?php

declare(strict_types=1);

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
/** @var bool $btConfirmFilter */
/** @var bool $runLearn */
/** @var string $learnMode */
/** @var app\models\FibLearningProfile|null $bestLearned */
/** @var bool $autoAppliedLearned */
/** @var app\models\FibLearningProfile|null $recordedProfile */
/** @var app\models\FibLearningProfile[] $leaderboard */
/** @var app\models\FibLearningProfile[] $bySetup */
/** @var array<int, app\models\FibLearningProfile|null> $crossTfSummary */

use app\assets\ChartAsset;
use app\helpers\SvgHelper;
use app\models\FibLearningProfile;
use app\services\BacktestMetricsHelper;
use app\services\FibLearningService;
use app\services\FibonacciService;
use yii\bootstrap5\Html;
use yii\helpers\Url;

ChartAsset::register($this);

$timeframe     = (int) ($params['timeframe'] ?? FibonacciService::TIMEFRAME_1D);
$swingLookback = (int) ($params['swingLookback'] ?? FibonacciService::DEFAULT_LOOKBACK);
$entryZone     = (string) ($params['entryZone'] ?? FibLearningProfile::ZONE_GOLDEN);
$tfLabel       = $timeframes[$timeframe] ?? '1D';

$this->title = 'Trading Plan Fibonacci: ' . $stock->symbol . ' — ' . $analysis['strategy_name'];
$this->params['breadcrumbs'][] = ['label' => 'Fibonacci Strategy & Levels', 'url' => ['index']];
$this->params['breadcrumbs'][] = $stock->symbol;

$action = $analysis['action'];
$badgeColor = match ($action) {
    'BUY'         => 'success',
    'SELL'        => 'danger',
    'TAKE_PROFIT' => 'warning text-dark',
    'HOLD'        => 'primary',
    default       => 'secondary',
};

$dates   = $analysis['dates'];
$ohlc    = [];
$volData = [];

foreach ($analysis['candles'] as $c) {
    $ohlc[] = [(float) $c['open'], (float) $c['close'], (float) $c['low'], (float) $c['high']];
    $volData[] = [
        'value'     => (int) $c['volume'],
        'itemStyle' => [
            'color' => ((float) $c['close'] >= (float) $c['open']) ? '#26a69a' : '#ef5350',
        ],
    ];
}

$fib = $analysis['fib_levels'];

$markLines = [
    [
        'yAxis'     => $fib['fib_1618'],
        'name'      => '1.618 Golden Extension',
        'lineStyle' => ['color' => '#d35400', 'type' => 'solid', 'width' => 2],
        'label'     => ['formatter' => '🏆 1.618 Fib: $' . number_format($fib['fib_1618'], 2), 'position' => 'insideEndTop'],
    ],
    [
        'yAxis'     => $fib['fib_1272'],
        'name'      => '1.272 Extension',
        'lineStyle' => ['color' => '#9b59b6', 'type' => 'dashed', 'width' => 1.5],
        'label'     => ['formatter' => '🎯 1.272 Fib: $' . number_format($fib['fib_1272'], 2), 'position' => 'insideEndTop'],
    ],
    [
        'yAxis'     => $fib['fib_0'],
        'name'      => '0.0% Swing High',
        'lineStyle' => ['color' => '#e74c3c', 'type' => 'solid', 'width' => 1.5],
        'label'     => ['formatter' => '0.0% High: $' . number_format($fib['fib_0'], 2), 'position' => 'insideEndTop'],
    ],
    [
        'yAxis'     => $fib['fib_382'],
        'name'      => '38.2% Dip',
        'lineStyle' => ['color' => '#3498db', 'type' => 'dotted', 'width' => 1],
        'label'     => ['formatter' => '38.2%: $' . number_format($fib['fib_382'], 2), 'position' => 'insideEndTop'],
    ],
    [
        'yAxis'     => $fib['fib_500'],
        'name'      => '50.0% Retest',
        'lineStyle' => ['color' => '#f39c12', 'type' => 'dashed', 'width' => 1.5],
        'label'     => ['formatter' => '50.0%: $' . number_format($fib['fib_500'], 2), 'position' => 'insideEndTop'],
    ],
    [
        'yAxis'     => $fib['fib_618'],
        'name'      => '61.8% Golden Pocket',
        'lineStyle' => ['color' => '#2ecc71', 'type' => 'solid', 'width' => 2.5],
        'label'     => ['formatter' => '⭐ 61.8% Golden Pocket: $' . number_format($fib['fib_618'], 2), 'position' => 'insideEndBottom'],
    ],
    [
        'yAxis'     => $fib['fib_786'],
        'name'      => '78.6% Deep',
        'lineStyle' => ['color' => '#e67e22', 'type' => 'dashed', 'width' => 1],
        'label'     => ['formatter' => '78.6%: $' . number_format($fib['fib_786'], 2), 'position' => 'insideEndBottom'],
    ],
    [
        'yAxis'     => $fib['fib_1000'],
        'name'      => '100.0% Swing Low',
        'lineStyle' => ['color' => '#34495e', 'type' => 'solid', 'width' => 1.5],
        'label'     => ['formatter' => '100% Low: $' . number_format($fib['fib_1000'], 2), 'position' => 'insideEndBottom'],
    ],
    [
        'yAxis'     => $analysis['stop_loss'],
        'name'      => 'Stop Loss',
        'lineStyle' => ['color' => '#dc3545', 'type' => 'dashed', 'width' => 2],
        'label'     => ['formatter' => 'SL: $' . number_format((float) $analysis['stop_loss'], 2) . ' (-' . $analysis['stop_loss_pct'] . '%)', 'position' => 'insideEndBottom'],
    ],
];

if (!empty($analysis['tp_calibrated'])) {
    $markLines[] = [
        'yAxis'     => $analysis['target_1'],
        'name'      => 'TP1 MFE',
        'lineStyle' => ['color' => '#198754', 'type' => 'dashed', 'width' => 1.5],
        'label'     => ['formatter' => '✨ TP1 MFE: $' . number_format((float) $analysis['target_1'], 2), 'position' => 'insideStartTop'],
    ];
    $markLines[] = [
        'yAxis'     => $analysis['target_2'],
        'name'      => 'TP2 MFE',
        'lineStyle' => ['color' => '#0dcaf0', 'type' => 'dashed', 'width' => 1.5],
        'label'     => ['formatter' => '✨ TP2 MFE: $' . number_format((float) $analysis['target_2'], 2), 'position' => 'insideStartTop'],
    ];
    $markLines[] = [
        'yAxis'     => $analysis['target_3'],
        'name'      => 'TP3 MFE',
        'lineStyle' => ['color' => '#6f42c1', 'type' => 'dotted', 'width' => 1.5],
        'label'     => ['formatter' => '✨ TP3 MFE: $' . number_format((float) $analysis['target_3'], 2), 'position' => 'insideStartTop'],
    ];
}

$checklist = is_array($analysis['checklist'] ?? null) ? $analysis['checklist'] : [];
$passedCount = 0;
foreach ($checklist as $chk) {
    if (!empty($chk['pass'])) {
        $passedCount++;
    }
}

$entryPrice = (float) ($analysis['entry_price'] ?? 0.0);
$stopLoss   = (float) ($analysis['stop_loss'] ?? 0.0);
$tp1        = (float) ($analysis['target_1'] ?? 0.0);
$tp2        = (float) ($analysis['target_2'] ?? 0.0);
$tp3        = (float) ($analysis['target_3'] ?? 0.0);

$chartOption = [
    'animation'   => false,
    'tooltip'     => ['trigger' => 'axis', 'axisPointer' => ['type' => 'cross']],
    'legend'      => ['data' => ['Price', 'Volume'], 'top' => 5],
    'grid'        => [
        ['left' => '55', 'right' => '120', 'top' => '40', 'height' => '64%'],
        ['left' => '55', 'right' => '120', 'top' => '78%', 'height' => '14%'],
    ],
    'xAxis' => [
        ['type' => 'category', 'data' => $dates, 'scale' => true, 'boundaryGap' => false, 'axisLine' => ['onZero' => false], 'splitLine' => ['show' => false], 'min' => 'dataMin', 'max' => 'dataMax'],
        ['type' => 'category', 'gridIndex' => 1, 'data' => $dates, 'axisLabel' => ['show' => false]],
    ],
    'yAxis' => [
        ['scale' => true, 'splitArea' => ['show' => true]],
        ['scale' => true, 'gridIndex' => 1, 'splitNumber' => 2, 'axisLabel' => ['show' => false], 'splitLine' => ['show' => false]],
    ],
    'dataZoom' => [
        ['type' => 'inside', 'xAxisIndex' => [0, 1], 'start' => 20, 'end' => 100],
        ['show' => true, 'xAxisIndex' => [0, 1], 'type' => 'slider', 'top' => '94%', 'start' => 20, 'end' => 100],
    ],
    'series' => [
        [
            'name'      => 'Price',
            'type'      => 'candlestick',
            'data'      => $ohlc,
            'itemStyle' => ['color' => '#26a69a', 'color0' => '#ef5350', 'borderColor' => '#26a69a', 'borderColor0' => '#ef5350'],
            'markLine'  => ['symbol' => 'none', 'data' => $markLines],
        ],
        [
            'name'       => 'Volume',
            'type'       => 'bar',
            'xAxisIndex' => 1,
            'yAxisIndex' => 1,
            'data'       => $volData,
        ],
    ],
];
$chartJson = json_encode($chartOption, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$this->registerJs(<<<JS
(function() {
    var dom = document.getElementById('fib-echart');
    if (!dom || typeof echarts === 'undefined') return;
    var ch = echarts.init(dom);
    ch.setOption({$chartJson});
    window.addEventListener('resize', function() { ch.resize(); });
})();
JS
);
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <h1 class="h3 mb-0 fw-bold text-dark">
                <?= Html::encode($stock->symbol) ?>
            </h1>
            <span class="badge bg-light text-secondary border fs-6"><?= Html::encode($stock->exchange) ?></span>
            <span class="badge bg-<?= $badgeColor ?> fs-6 px-3 py-1 shadow-sm">
                <?= Html::encode($action) ?>
            </span>
            <span class="badge bg-<?= $analysis['strategy_badge'] ?> fs-6 px-3 py-1 shadow-sm">
                <?= Html::encode($analysis['strategy_name']) ?>
            </span>
            <span class="badge bg-dark">Swing Window: <?= $swingLookback ?> bar</span>
        </div>
        <p class="text-muted small mb-0">
            <?= Html::encode($stock->name) ?> &bull; Sektor: <strong><?= Html::encode($stock->sector ?? 'Umum') ?></strong>
            &bull; Tanggal Analisis: <?= Html::encode($analysis['date']) ?>
            &bull; Retracement: <strong><?= number_format((float) $analysis['retrace_pct'], 1) ?>%</strong>
            &bull; Confidence: <strong><?= (int) ($analysis['confidence_score'] ?? 0) ?>%</strong>
        </p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="btn-group btn-group-sm shadow-sm" role="group">
            <?php foreach ($timeframes as $tfKey => $tfLabelOpt): ?>
                <?= Html::a(
                    Html::encode($tfLabelOpt),
                    ['/fibonacci/detail', 'symbol' => $stock->symbol, 'timeframe' => $tfKey],
                    ['class' => 'btn btn-sm ' . ($timeframe === (int) $tfKey ? 'btn-primary' : 'btn-outline-secondary')]
                ) ?>
            <?php endforeach; ?>
        </div>
        <a href="<?= Url::to(['/fibonacci/index', 'timeframe' => $timeframe]) ?>" class="btn btn-outline-secondary btn-sm shadow-sm">
            <?= SvgHelper::icon('arrow-left') ?> Kembali ke Scanner
        </a>
        <a href="<?= Url::to(['/stock/view', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-primary btn-sm shadow-sm">
            <?= SvgHelper::icon('box-arrow-up-right') ?> Detail Saham
        </a>
        <?= \app\widgets\BlogQuickPostWidget::widget([
            'symbol'           => $stock->symbol,
            'stockName'        => $stock->name,
            'timeFrame'        => ($timeframe === 24 || $timeframe === 0) ? '1D' : "{$timeframe}H",
            'strategyName'     => 'fibonacci',
            'category'         => 'Fibonacci Retracement',
            'analysisDate'     => date('Y-m-d'),
            'targetElementId'  => 'fib-echart',
            'metrics'          => [
                'action'        => $action,
                'current_price' => $analysis['current_price'] ?? null,
                'retrace_pct'   => $analysis['retrace_pct'] ?? null,
                'entry_price'   => $analysis['entry_price'] ?? null,
                'stop_loss'     => $analysis['stop_loss'] ?? null,
                'target_1'      => $analysis['target_1'] ?? null,
                'target_2'      => $analysis['target_2'] ?? null,
                'target_3'      => $analysis['target_3'] ?? null,
                'rr_ratio'      => $analysis['rr_ratio'] ?? null,
                'rvol'          => $analysis['rvol'] ?? null,
                'swing_high'    => $analysis['swing_high'] ?? null,
                'swing_low'     => $analysis['swing_low'] ?? null,
            ],
        ]) ?>
    </div>
</div>

<!-- Alerts: Fallback Intraday & Auto-Applied Learned Setup -->
<?php if (!empty($analysis['is_fallback_tf'])): ?>
    <div class="alert alert-warning border-warning d-flex align-items-center gap-2 py-2 small mb-3">
        <span>⚠️</span>
        <div>
            Data intraday <strong><?= Html::encode($tfLabel) ?></strong> untuk <?= Html::encode($stock->symbol) ?> belum mencukupi, sehingga sistem otomatis beralih ke data <strong>Daily (1D)</strong>.
        </div>
    </div>
<?php endif; ?>

<?php if ($autoAppliedLearned && $bestLearned !== null): ?>
    <div class="alert alert-success border-success bg-success bg-opacity-10 d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <strong>✨ Setup Optimal Terpelajari Diterapkan Otomatis:</strong>
            <span class="badge bg-primary ms-1"><?= Html::encode($bestLearned->getSetupLabel()) ?></span>
            &bull; Model TP: <span class="badge bg-info text-dark"><?= Html::encode(BacktestMetricsHelper::getTpLabel((string) $bestLearned->tp_model)) ?></span>
            &bull; Kepastian: <strong><?= number_format((float) $bestLearned->certainty_score, 1) ?>%</strong>
            (diuji <?= (int) $bestLearned->backtest_count ?>x)
        </div>
        <?= Html::a(
            'Reset ke Default (W=60, Golden)',
            ['/fibonacci/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'useDefault' => 1],
            ['class' => 'btn btn-sm btn-outline-dark']
        ) ?>
    </div>
<?php endif; ?>

<!-- Banner Timing Rekomendasi Beli / Jual & Konfluensi Teknikal -->
<div class="card border-0 shadow-sm mb-4 <?= ($action === 'BUY') ? 'bg-success bg-opacity-10 border-start border-success border-4' : (($action === 'TAKE_PROFIT') ? 'bg-warning bg-opacity-10 border-start border-warning border-4' : 'bg-danger bg-opacity-10 border-start border-danger border-4') ?>">
    <div class="card-body p-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-3">
            <div class="display-6 <?= ($action === 'BUY') ? 'text-success' : (($action === 'TAKE_PROFIT') ? 'text-warning-emphasis' : 'text-danger') ?>">
                <?php if ($action === 'BUY'): ?>
                    <?= SvgHelper::icon('bullseye') ?>
                <?php elseif ($action === 'TAKE_PROFIT'): ?>
                    <?= SvgHelper::icon('trophy-fill') ?>
                <?php else: ?>
                    <?= SvgHelper::icon('shield-x') ?>
                <?php endif; ?>
            </div>
            <div>
                <h5 class="fw-bold mb-1 <?= ($action === 'BUY') ? 'text-success' : (($action === 'TAKE_PROFIT') ? 'text-warning-emphasis' : 'text-danger') ?>">
                    <?= Html::encode($analysis['timing_recommendation']) ?>
                </h5>
                <p class="mb-1 small text-dark"><?= Html::encode($analysis['description']) ?></p>
                <div class="d-flex flex-wrap gap-1 small">
                    <span class="badge bg-<?= !empty($analysis['is_above_ema20']) ? 'success' : 'secondary' ?>">
                        EMA20: <?= $analysis['ema20'] !== null ? '$' . number_format((float) $analysis['ema20'], 2) : '-' ?>
                    </span>
                    <span class="badge bg-<?= !empty($analysis['is_above_ma50']) ? 'success' : 'secondary' ?>">
                        MA50: <?= $analysis['ma50'] !== null ? '$' . number_format((float) $analysis['ma50'], 2) : '-' ?>
                    </span>
                    <span class="badge bg-info text-dark">
                        Candle: <?= Html::encode($analysis['candle_pattern'] ?? '-') ?>
                    </span>
                    <?php if (!empty($analysis['is_quick_rebound'])): ?>
                        <span class="badge bg-primary">⚡ Quick Rebound +3% (Score <?= (int) $analysis['quick_rebound_score'] ?>)</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="d-flex gap-2 align-items-center">
            <span class="badge bg-white text-dark border px-3 py-2 fs-7 shadow-sm">
                Harga Saat Ini: <strong>$<?= number_format((float) $analysis['current_price'], 2) ?></strong>
            </span>
            <span class="badge bg-white text-dark border px-3 py-2 fs-7 shadow-sm">
                Retracement: <strong><?= number_format((float) $analysis['retrace_pct'], 1) ?>%</strong>
            </span>
        </div>
    </div>
</div>

<!-- Kartu Rencana Trading Presisi (Precision Trading Plan) -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-2">
        <div class="card border-0 shadow-sm bg-primary bg-opacity-10 h-100 border-start border-primary border-4">
            <div class="card-body p-2 p-md-3">
                <div class="text-primary small fw-semibold text-uppercase">Posisi Beli (Entry)</div>
                <div class="h4 mb-0 fw-bold text-primary">$<?= number_format($entryPrice, 2) ?></div>
                <div class="small text-muted mt-1" style="font-size: 0.72rem;">
                    Area: <strong><?= Html::encode($analysis['entry_range']) ?></strong>
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-lg-2">
        <div class="card border-0 shadow-sm bg-danger bg-opacity-10 h-100 border-start border-danger border-4">
            <div class="card-body p-2 p-md-3">
                <div class="text-danger small fw-semibold text-uppercase">Stop Loss (Batas Risiko)</div>
                <div class="h4 mb-0 fw-bold text-danger">$<?= number_format($stopLoss, 2) ?></div>
                <div class="small text-danger mt-1" style="font-size: 0.72rem;">
                    <?= SvgHelper::icon('shield-x') ?> Risiko: <strong>-<?= $analysis['stop_loss_pct'] ?>%</strong>
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-lg-2">
        <div class="card border-0 shadow-sm bg-success bg-opacity-10 h-100 border-start border-success border-4">
            <div class="card-body p-2 p-md-3">
                <div class="text-success small fw-semibold text-uppercase">
                    TP1 <?= !empty($analysis['tp_calibrated']) ? '(Kalibrasi MFE)' : '(Swing High 0%)' ?>
                </div>
                <div class="h4 mb-0 fw-bold text-success">$<?= number_format($tp1, 2) ?></div>
                <div class="small text-success mt-1" style="font-size: 0.72rem;">
                    <?= SvgHelper::icon('graph-up-arrow') ?> Gain: <strong>+<?= $analysis['target_1_pct'] ?>%</strong>
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-lg-2">
        <div class="card border-0 shadow-sm bg-success bg-opacity-10 h-100 border-start border-success border-4">
            <div class="card-body p-2 p-md-3">
                <div class="text-success small fw-semibold text-uppercase">
                    TP2 <?= !empty($analysis['tp_calibrated']) ? '(Kalibrasi MFE)' : '(1.272 Ext)' ?>
                </div>
                <div class="h4 mb-0 fw-bold text-success">$<?= number_format($tp2, 2) ?></div>
                <div class="small text-success mt-1" style="font-size: 0.72rem;">
                    <?= SvgHelper::icon('trophy') ?> Gain: <strong>+<?= $analysis['target_2_pct'] ?>%</strong>
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-lg-2">
        <div class="card border-0 shadow-sm bg-warning bg-opacity-10 h-100 border-start border-warning border-4">
            <div class="card-body p-2 p-md-3">
                <div class="text-warning-emphasis small fw-semibold text-uppercase">
                    TP3 <?= !empty($analysis['tp_calibrated']) ? '(Kalibrasi MFE)' : '(1.618 Golden)' ?>
                </div>
                <div class="h4 mb-0 fw-bold text-dark">$<?= number_format($tp3, 2) ?></div>
                <div class="small text-warning-emphasis mt-1" style="font-size: 0.72rem;">
                    <?= SvgHelper::icon('star-fill') ?> Gain: <strong>+<?= $analysis['target_3_pct'] ?>%</strong>
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-lg-2">
        <div class="card border-0 shadow-sm bg-light h-100 border-start border-dark border-4">
            <div class="card-body p-2 p-md-3">
                <div class="text-muted small fw-semibold text-uppercase">Risk / Reward</div>
                <div class="h4 mb-0 fw-bold text-dark"><?= $analysis['rr_ratio'] ?>x</div>
                <div class="small text-muted mt-1 text-truncate" style="font-size: 0.72rem;" title="<?= Html::encode((string) ($analysis['tp_source'] ?? '')) ?>">
                    <?= Html::encode((string) ($analysis['tp_source'] ?? 'Fib Ext')) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Control Panel Backtesting & Adaptive Learning Fibonacci -->
<div class="card border-0 shadow-sm mb-4" id="backtest-form-box">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex flex-wrap justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold text-dark">
            <?= SvgHelper::icon('sliders') ?> Parameter Setup Fibonacci, Walk-Forward Backtest &amp; Adaptive Learning
        </h6>
        <small class="text-muted">Atur Swing Lookback, Zona Entry, &amp; Model TP lalu jalankan validasi historis atau biarkan mesin mencari setup terbaik.</small>
    </div>
    <div class="card-body">
        <form method="get" action="<?= Url::to(['/fibonacci/detail']) ?>">
            <input type="hidden" name="symbol" value="<?= Html::encode($stock->symbol) ?>">
            <input type="hidden" name="timeframe" value="<?= $timeframe ?>">

            <div class="row g-2 align-items-end">
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Swing Window (20-180)</label>
                    <input type="number" name="swingLookback" min="20" max="180" class="form-control form-control-sm" value="<?= $swingLookback ?>">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Zona Entry Fibonacci</label>
                    <?= Html::dropDownList('entryZone', $entryZone, FibLearningProfile::getEntryZoneLabels(), ['class' => 'form-select form-select-sm']) ?>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Horizon Backtest</label>
                    <select name="btLookback" class="form-select form-select-sm">
                        <?php foreach ([150 => '150 Bar', 300 => '300 Bar (Standar)', 500 => '500 Bar (Panjang)'] as $lbVal => $lbLbl): ?>
                            <option value="<?= $lbVal ?>" <?= (int) $btLookback === $lbVal ? 'selected' : '' ?>><?= $lbLbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Model Target TP</label>
                    <?= Html::dropDownList('btTpModel', $btTpModel, BacktestMetricsHelper::getTpModels(), ['class' => 'form-select form-select-sm']) ?>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Mode Auto-Learning</label>
                    <select name="learnMode" class="form-select form-select-sm">
                        <option value="<?= FibLearningService::MODE_QUICK ?>" <?= $learnMode === FibLearningService::MODE_QUICK ? 'selected' : '' ?>>Quick Search</option>
                        <option value="<?= FibLearningService::MODE_DEEP ?>" <?= $learnMode === FibLearningService::MODE_DEEP ? 'selected' : '' ?>>Deep Multi-Horizon</option>
                    </select>
                </div>
                <div class="col-6 col-md-2 d-flex flex-column gap-1">
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="btTrendFilter" value="0">
                        <input class="form-check-input" type="checkbox" name="btTrendFilter" value="1" id="fibTrendChk" <?= $btTrendFilter ? 'checked' : '' ?>>
                        <label class="form-check-label small fw-semibold" for="fibTrendChk">Trend MA50 Guard</label>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="btConfirmFilter" value="0">
                        <input class="form-check-input" type="checkbox" name="btConfirmFilter" value="1" id="fibConfChk" <?= $btConfirmFilter ? 'checked' : '' ?>>
                        <label class="form-check-label small fw-semibold" for="fibConfChk">Bullish Bar Filter</label>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2 mt-3 pt-2 border-top">
                <button type="submit" name="backtest" value="1" class="btn btn-primary btn-sm fw-bold">
                    <?= SvgHelper::icon('play-fill') ?> Jalankan Backtest &amp; Latih Setup
                </button>
                <button type="submit" name="learn" value="1" class="btn btn-warning text-dark btn-sm fw-bold">
                    <?= SvgHelper::icon('cpu') ?> Auto-Learning Setup Terbaik
                </button>
                <button type="submit" class="btn btn-outline-secondary btn-sm">
                    Terapkan Parameter Live Saja
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Backtest Result Section -->
<?php if ($runBacktest && $backtestResult !== null): ?>
    <?= $this->render('_backtest_section', [
        'backtestResult'  => $backtestResult,
        'recordedProfile' => $recordedProfile,
        'stock'           => $stock,
    ]) ?>
<?php endif; ?>

<!-- Adaptive Learning Section -->
<?= $this->render('_learning_section', [
    'stock'              => $stock,
    'timeframe'          => $timeframe,
    'timeframes'         => $timeframes,
    'bestLearned'        => $bestLearned,
    'leaderboard'        => $leaderboard,
    'bySetup'            => $bySetup,
    'crossTfSummary'     => $crossTfSummary,
    'btLookback'         => $btLookback,
    'autoAppliedLearned' => $autoAppliedLearned,
    'swingLookback'      => $swingLookback,
    'entryZone'          => $entryZone,
]) ?>

<div class="row g-3 mb-4">
    <!-- Kolom Kiri: Chart Interaktif Candlestick & Fibonacci Overlays -->
    <div class="col-lg-8 col-12">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0 fw-bold text-dark">
                    <?= SvgHelper::icon('graph-up', ['class' => 'text-primary me-1']) ?> Chart Candlestick &amp; Level Fibonacci (W=<?= $swingLookback ?> bar)
                </h5>
                <div class="d-flex flex-wrap align-items-center gap-1 small">
                    <span class="badge" style="background-color: #dcfce7; color: #14532d; border: 1px solid #86efac; font-weight: 700;">⭐ Golden Pocket 61.8%</span>
                    <span class="badge" style="background-color: #fef3c7; color: #78350f; border: 1px solid #fcd34d; font-weight: 700;">50.0% Half</span>
                    <span class="badge" style="background-color: #e0e7ff; color: #1e1b4b; border: 1px solid #a5b4fc; font-weight: 700;">38.2% Dip</span>
                    <span class="badge" style="background-color: #f3e8ff; color: #581c87; border: 1px solid #d8b4fe; font-weight: 700;">1.272 Ext</span>
                    <span class="badge" style="background-color: #ffedd5; color: #7c2d12; border: 1px solid #fed7aa; font-weight: 700;">1.618 Ext</span>
                </div>
            </div>
            <div class="card-body p-2">
                <div id="fib-echart" style="width: 100%; height: 480px;"></div>
            </div>
        </div>
    </div>

    <!-- Kolom Kanan: Detail Level Fibonacci & 6-Point Checklist -->
    <div class="col-lg-4 col-12">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-2 border-bottom">
                <h6 class="mb-0 fw-bold text-dark">
                    <?= SvgHelper::icon('layers', ['class' => 'text-primary me-1']) ?> Level Kunci Retracement &amp; Extension
                </h6>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-striped mb-0 small">
                        <thead>
                            <tr class="table-light">
                                <th>Rasio</th>
                                <th>Harga Level</th>
                                <th>Status / Peran</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><strong>161.8%</strong></td>
                                <td class="fw-semibold text-danger">$<?= number_format($fib['fib_1618'], 2) ?></td>
                                <td><span class="badge bg-warning text-dark">TP3 / Climax Target</span></td>
                            </tr>
                            <tr>
                                <td><strong>127.2%</strong></td>
                                <td class="fw-semibold text-primary">$<?= number_format($fib['fib_1272'], 2) ?></td>
                                <td><span class="badge bg-info text-dark">TP2 / First Extension</span></td>
                            </tr>
                            <tr class="table-secondary">
                                <td><strong>0.0%</strong></td>
                                <td class="fw-bold">$<?= number_format($fib['fib_0'], 2) ?></td>
                                <td><span class="badge bg-dark">Swing High (TP1)</span></td>
                            </tr>
                            <tr>
                                <td><strong>23.6%</strong></td>
                                <td>$<?= number_format($fib['fib_236'], 2) ?></td>
                                <td><span class="text-muted">Koreksi Minimal</span></td>
                            </tr>
                            <tr>
                                <td><strong>38.2%</strong></td>
                                <td class="fw-semibold">$<?= number_format($fib['fib_382'], 2) ?></td>
                                <td><span class="badge bg-primary">Strong Trend Dip</span></td>
                            </tr>
                            <tr class="table-warning">
                                <td><strong>50.0%</strong></td>
                                <td class="fw-bold">$<?= number_format($fib['fib_500'], 2) ?></td>
                                <td><span class="badge bg-warning text-dark">Median Retest</span></td>
                            </tr>
                            <tr class="table-success">
                                <td><strong>61.8%</strong></td>
                                <td class="fw-bold text-success">$<?= number_format($fib['fib_618'], 2) ?></td>
                                <td><span class="badge bg-success">⭐ Golden Pocket</span></td>
                            </tr>
                            <tr>
                                <td><strong>78.6%</strong></td>
                                <td class="text-muted">$<?= number_format($fib['fib_786'], 2) ?></td>
                                <td><span class="badge bg-secondary">Deep Discount</span></td>
                            </tr>
                            <tr class="table-dark text-white">
                                <td><strong>100.0%</strong></td>
                                <td class="fw-bold text-white">$<?= number_format($fib['fib_1000'], 2) ?></td>
                                <td><span class="badge bg-light text-dark">Swing Low (Basis)</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-2 border-bottom d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold text-dark">
                    <?= SvgHelper::icon('shield-check', ['class' => 'text-success me-1']) ?> 6-Point Checklist Fibonacci
                </h6>
                <span class="badge <?= $passedCount >= 4 ? 'bg-success' : 'bg-secondary' ?>"><?= $passedCount ?>/<?= count($checklist) ?></span>
            </div>
            <div class="card-body p-3">
                <ul class="list-group list-group-flush small">
                    <?php foreach ($checklist as $item): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-start px-0 py-2 border-bottom">
                            <div class="me-2">
                                <div class="fw-bold <?= !empty($item['pass']) ? 'text-dark' : 'text-muted' ?>">
                                    <?= Html::encode($item['title']) ?>
                                </div>
                                <div class="text-muted" style="font-size: 0.73rem;">
                                    <?= Html::encode($item['desc']) ?>
                                </div>
                            </div>
                            <span>
                                <?php if (!empty($item['pass'])): ?>
                                    <?= SvgHelper::icon('check-circle-fill', ['class' => 'text-success fs-5']) ?>
                                <?php else: ?>
                                    <?= SvgHelper::icon('x-circle', ['class' => 'text-muted fs-5']) ?>
                                <?php endif; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="card border-0 shadow-sm bg-light">
            <div class="card-body p-3">
                <h6 class="fw-bold text-dark mb-2">
                    <?= SvgHelper::icon('lightbulb', ['class' => 'text-warning me-1']) ?> Panduan Eksekusi Trading
                </h6>
                <div class="small text-secondary">
                    <?php if ($action === 'BUY'): ?>
                        Pasang antrean beli bertahap pada zona <strong><?= Html::encode($analysis['entry_range']) ?></strong>.
                        Proteksi Stop Loss ketat pada <strong>$<?= number_format($stopLoss, 2) ?></strong>.
                        Realisasi sebagian profit di TP1 (<strong>$<?= number_format($tp1, 2) ?></strong>) lalu geser SL ke Break Even untuk mengejar TP2 &amp; TP3.
                    <?php elseif ($action === 'TAKE_PROFIT'): ?>
                        Harga telah mencapai target ekstensi utama. Lakukan penjualan bertahap untuk mengunci profit sebelum potensi retracement terjadi.
                    <?php elseif ($action === 'SELL'): ?>
                        Level pertahanan kritis 78.6% tertembus ke bawah. Segera lakukan cut loss pada <strong>$<?= number_format($stopLoss, 2) ?></strong> untuk melindungi modal.
                    <?php else: ?>
                        Tunggu hingga harga menguji level Fibonacci kunci (38.2% atau 61.8%) dengan konfirmasi candle bullish sebelum masuk posisi.
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Kalkulator Ukuran Posisi & Multi-Target TP (TP1 / TP2 / TP3) -->
<div class="card border-0 shadow-sm mb-4" id="fib-position-calculator">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex flex-wrap justify-content-between align-items-center">
        <h6 class="mb-0 fw-bold text-dark">
            <?= SvgHelper::icon('calculator') ?> Kalkulator Ukuran Posisi &amp; Multi-Target TP (TP1 / TP2 / TP3)
        </h6>
        <small class="text-muted">Simulasi manajemen risiko otomatis berbasis Modal &amp; Risiko Maksimal per Trade</small>
    </div>
    <div class="card-body">
        <div class="row g-2 mb-3">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Total Modal Trading</label>
                <input type="number" id="fibCalcCapital" class="form-control form-control-sm" value="10000" min="10" step="100">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Risiko / Trade (%)</label>
                <input type="number" id="fibCalcRiskPct" class="form-control form-control-sm" value="1.5" min="0.1" max="10" step="0.1">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Harga Entry</label>
                <input type="number" id="fibCalcEntry" class="form-control form-control-sm" value="<?= round($entryPrice, 2) ?>" step="0.01">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Stop Loss</label>
                <input type="number" id="fibCalcSl" class="form-control form-control-sm" value="<?= round($stopLoss, 2) ?>" step="0.01">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold mb-1">Skema Realisasi Target Profit</label>
                <select id="fibCalcTpScheme" class="form-select form-select-sm">
                    <option value="tp1">TP1 Konservatif ($<?= number_format($tp1, 2) ?> | +<?= number_format((float) $analysis['target_1_pct'], 1) ?>%)</option>
                    <option value="tp2" selected>TP2 Seimbang ($<?= number_format($tp2, 2) ?> | +<?= number_format((float) $analysis['target_2_pct'], 1) ?>%)</option>
                    <option value="tp3">TP3 Ekstensi ($<?= number_format($tp3, 2) ?> | +<?= number_format((float) $analysis['target_3_pct'], 1) ?>%)</option>
                    <option value="split">Split Scaling 40% TP1 / 40% TP2 / 20% TP3</option>
                </select>
            </div>
        </div>

        <div class="row g-2 text-center">
            <div class="col-6 col-md-3">
                <div class="bg-light rounded p-2 border">
                    <div class="small text-muted fw-semibold">MAKS. RISIKO NOMINAL</div>
                    <div class="fs-5 fw-bold text-danger" id="fibCalcRiskVal">-</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="bg-light rounded p-2 border">
                    <div class="small text-muted fw-semibold">UKURAN POSISI DISARANKAN</div>
                    <div class="fs-5 fw-bold text-primary" id="fibCalcQtyVal">-</div>
                    <div class="small text-muted" id="fibCalcPosVal">-</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="bg-light rounded p-2 border">
                    <div class="small text-muted fw-semibold">POTENSI PROFIT</div>
                    <div class="fs-5 fw-bold text-success" id="fibCalcProfitVal">-</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="bg-light rounded p-2 border">
                    <div class="small text-muted fw-semibold">RISK : REWARD SKEMA</div>
                    <div class="fs-5 fw-bold text-dark" id="fibCalcRrVal">-</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    var tp1 = <?= json_encode($tp1) ?>;
    var tp2 = <?= json_encode($tp2) ?>;
    var tp3 = <?= json_encode($tp3) ?>;

    function recalcFibPosition() {
        var capital = parseFloat(document.getElementById('fibCalcCapital').value) || 0;
        var riskPct = parseFloat(document.getElementById('fibCalcRiskPct').value) || 0;
        var entry = parseFloat(document.getElementById('fibCalcEntry').value) || 0;
        var sl = parseFloat(document.getElementById('fibCalcSl').value) || 0;
        var scheme = document.getElementById('fibCalcTpScheme').value;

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

        document.getElementById('fibCalcRiskVal').textContent = riskBudget.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('fibCalcQtyVal').textContent = units.toLocaleString() + ' unit';
        document.getElementById('fibCalcPosVal').textContent = 'Nilai: ' + posCost.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('fibCalcProfitVal').textContent = '+' + estProfit.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('fibCalcRrVal').textContent = '1 : ' + rr.toFixed(2);
    }

    ['fibCalcCapital', 'fibCalcRiskPct', 'fibCalcEntry', 'fibCalcSl', 'fibCalcTpScheme'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', recalcFibPosition);
            el.addEventListener('change', recalcFibPosition);
        }
    });
    recalcFibPosition();
})();
</script>
