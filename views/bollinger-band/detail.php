<?php

/** @var yii\web\View $this */
/** @var app\models\Stock $stock */
/** @var array $analysis */
/** @var array $params */
/** @var array $timeframes */
/** @var bool $runBacktest */
/** @var array|null $backtestResult */
/** @var int $btLookback */
/** @var string $btTpModel */
/** @var bool $btTrendFilter */
/** @var bool $btConfirmFilter */
/** @var bool $runLearn */
/** @var string $learnMode */
/** @var app\models\BbLearningProfile|null $bestLearned */
/** @var bool $autoAppliedLearned */
/** @var app\models\BbLearningProfile|null $recordedProfile */
/** @var app\models\BbLearningProfile[] $leaderboard */
/** @var app\models\BbLearningProfile[] $bySetup */
/** @var array<int, app\models\BbLearningProfile|null> $crossTfSummary */

use app\assets\ChartAsset;
use yii\bootstrap5\Html;
use yii\helpers\Url;

ChartAsset::register($this);

$timeframe = (int) ($params['timeframe'] ?? 24);
$activePeriod = (int) ($analysis['period'] ?? $params['period'] ?? 20);
$activeMultiplier = (float) ($analysis['multiplier'] ?? $params['multiplier'] ?? 2.0);
$btLookback = (int) ($btLookback ?? 300);
$btTpModel = (string) ($btTpModel ?? ($timeframe === 24 ? 'standard' : 'adaptive'));
$btTrendFilter = (bool) ($btTrendFilter ?? true);
$btConfirmFilter = (bool) ($btConfirmFilter ?? true);
$learnMode = (string) ($learnMode ?? 'quick');
$runBacktest = !empty($runBacktest);
$bestLearned = $bestLearned ?? null;
$autoAppliedLearned = !empty($autoAppliedLearned);
$recordedProfile = $recordedProfile ?? null;
$leaderboard = $leaderboard ?? [];
$bySetup = $bySetup ?? [];
$crossTfSummary = $crossTfSummary ?? [];

$this->title = 'Trading Plan Bollinger Bands: ' . $stock->symbol . ' — ' . $analysis['strategy_name'];
$this->params['breadcrumbs'][] = ['label' => 'Bollinger Bands Strategy', 'url' => ['index', 'timeframe' => $timeframe]];
$this->params['breadcrumbs'][] = $stock->symbol;

$action = $analysis['action'];
$badgeColor = match ($action) {
    'STRONG_BUY', 'BUY' => 'success',
    'SELL'        => 'danger',
    'TAKE_PROFIT' => 'warning text-dark',
    'HOLD'        => 'primary',
    default       => 'secondary',
};

// Siapkan data untuk ECharts
$dates = $analysis['dates'];
$ohlc = [];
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

$upperSeries = array_map(fn ($v) => $v !== null ? round((float) $v, 2) : null, $analysis['upper_series']);
$middleSeries = array_map(fn ($v) => $v !== null ? round((float) $v, 2) : null, $analysis['middle_series']);
$lowerSeries = array_map(fn ($v) => $v !== null ? round((float) $v, 2) : null, $analysis['lower_series']);

// MarkLines untuk level trading (Entry, SL, TP1, TP2, TP3)
$markLines = [
    [
        'yAxis'     => $analysis['entry_price'],
        'name'      => 'Entry',
        'lineStyle' => ['color' => '#0d6efd', 'type' => 'solid', 'width' => 2],
        'label'     => ['formatter' => 'Entry: $' . number_format($analysis['entry_price'], 2), 'position' => 'insideEndTop'],
    ],
    [
        'yAxis'     => $analysis['stop_loss'],
        'name'      => 'Stop Loss',
        'lineStyle' => ['color' => '#dc3545', 'type' => 'dashed', 'width' => 2],
        'label'     => ['formatter' => 'SL: $' . number_format($analysis['stop_loss'], 2) . ' (-' . $analysis['stop_loss_pct'] . '%)', 'position' => 'insideEndBottom'],
    ],
    [
        'yAxis'     => $analysis['target_1'],
        'name'      => 'TP1',
        'lineStyle' => ['color' => '#198754', 'type' => 'dashed', 'width' => 2],
        'label'     => ['formatter' => 'TP1: $' . number_format($analysis['target_1'], 2) . ' (+' . $analysis['target_1_pct'] . '%)', 'position' => 'insideEndTop'],
    ],
    [
        'yAxis'     => $analysis['target_2'],
        'name'      => 'TP2',
        'lineStyle' => ['color' => '#0f5132', 'type' => 'dotted', 'width' => 2],
        'label'     => ['formatter' => 'TP2: $' . number_format($analysis['target_2'], 2) . ' (+' . $analysis['target_2_pct'] . '%)', 'position' => 'insideEndTop'],
    ],
];
if (!empty($analysis['target_3'])) {
    $markLines[] = [
        'yAxis'     => $analysis['target_3'],
        'name'      => 'TP3',
        'lineStyle' => ['color' => '#d97706', 'type' => 'dotted', 'width' => 2],
        'label'     => ['formatter' => 'TP3: $' . number_format((float) $analysis['target_3'], 2) . ' (+' . ($analysis['target_3_pct'] ?? 0) . '%)', 'position' => 'insideEndTop'],
    ];
}

$sweepAnalysis = $analysis['sweep_analysis'] ?? [];
$sweepScore = (int) ($analysis['sweep_score'] ?? 0);
$sweepBadge = $analysis['sweep_badge'] ?? null;
$tpCalibrated = !empty($analysis['tp_calibrated']);
$tpSource = $analysis['tp_source'] ?? null;
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
            <h1 class="h3 mb-0 fw-bold text-dark">
                <?= Html::encode($stock->symbol) ?>
            </h1>
            <span class="badge bg-light text-secondary border fs-6"><?= Html::encode($stock->exchange) ?></span>
            <span class="badge bg-<?= $badgeColor ?> fs-6 px-3 py-1 shadow-sm">
                <?= Html::encode($action) ?>
            </span>
            <span class="badge bg-primary fs-6 px-3 py-1 shadow-sm">
                <?= \app\helpers\SvgHelper::icon('stopwatch') ?> <?= Html::encode($timeframes[$timeframe] ?? 'Daily') ?>
            </span>
            <span class="badge bg-dark fs-6 px-3 py-1 shadow-sm">
                BB (<?= $activePeriod ?>, <?= number_format($activeMultiplier, 1) ?>)
            </span>
            <span class="badge bg-<?= ($analysis['confidence_score'] ?? 50) >= 75 ? 'success' : 'secondary' ?> fs-6 px-3 py-1 shadow-sm">
                <?= \app\helpers\SvgHelper::icon('star-fill') ?> Conf: <?= (int) ($analysis['confidence_score'] ?? 50) ?>%
            </span>
            <?php if (!empty($analysis['is_shakeout_low'])): ?>
                <span class="badge bg-warning text-dark fs-6 px-3 py-1 shadow-sm border border-warning">
                    <?= \app\helpers\SvgHelper::icon('lightning-charge-fill') ?> Shakeout Low (-<?= $analysis['shakeout_undercut_pct'] ?>%)
                </span>
            <?php endif; ?>
            <?php if ($sweepScore > 0 || $sweepBadge !== null): ?>
                <span class="badge bg-<?= $sweepBadge['class'] ?? 'secondary' ?> fs-6 px-3 py-1 shadow-sm">
                    <?= \app\helpers\SvgHelper::icon('shield-check') ?> Sweep: <?= $sweepScore ?>/100 (<?= Html::encode($analysis['sweep_status_label'] ?? '') ?>)
                </span>
            <?php endif; ?>
            <?php if (!empty($analysis['is_golden_pocket'])): ?>
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning fs-6 px-3 py-1 shadow-sm">
                    🎯 Fib Golden Zone
                </span>
            <?php endif; ?>
            <span class="badge bg-purple text-white fs-6 px-3 py-1 shadow-sm" style="background-color: #6f42c1;">
                RSI(14): <?= number_format((float) ($analysis['rsi'] ?? 50), 1) ?>
            </span>
            <?php if (!empty($analysis['candle_pattern'])): ?>
                <span class="badge <?= ($analysis['candle_signal'] ?? '') === 'BULLISH' ? 'bg-success' : 'bg-danger' ?> fs-6 px-3 py-1 shadow-sm">
                    <?= Html::encode($analysis['candle_pattern']) ?>
                </span>
            <?php endif; ?>
        </div>
        <p class="text-muted small mb-0">
            <?= Html::encode($stock->name) ?> &bull; Sektor: <strong><?= Html::encode($stock->sector ?? 'Umum') ?></strong>
            &bull; Waktu Data: <strong><?= Html::encode($analysis['date']) ?></strong>
            &bull; Setup Strategi: <strong><?= Html::encode($analysis['strategy_name']) ?></strong>
        </p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="btn-group btn-group-sm shadow-sm" role="group">
            <?php foreach ($timeframes as $tfKey => $tfLabel): ?>
                <?= Html::a(
                    Html::encode($tfLabel),
                    ['/bollinger-band/detail', 'symbol' => $stock->symbol, 'timeframe' => $tfKey],
                    ['class' => 'btn btn-sm ' . ($timeframe === $tfKey ? 'btn-primary' : 'btn-outline-secondary')]
                ) ?>
            <?php endforeach; ?>
        </div>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('graph-up-arrow') . ' Uji Backtest',
            [
                '/bollinger-band/detail',
                'symbol'          => $stock->symbol,
                'timeframe'       => $timeframe,
                'period'          => $activePeriod,
                'multiplier'      => number_format($activeMultiplier, 2, '.', ''),
                'btTpModel'       => $btTpModel,
                'btTrendFilter'   => $btTrendFilter ? 1 : 0,
                'btConfirmFilter' => $btConfirmFilter ? 1 : 0,
                'btLookback'      => $btLookback,
                'backtest'        => 1,
            ],
            ['class' => 'btn btn-sm ' . ($runBacktest ? 'btn-success fw-bold shadow-sm' : 'btn-outline-primary shadow-sm')]
        ) ?>

        <?= Html::a(
            \app\helpers\SvgHelper::icon('arrow-left') . ' Kembali ke Scanner',
            ['/bollinger-band/index', 'timeframe' => $timeframe],
            ['class' => 'btn btn-sm btn-outline-secondary shadow-sm']
        ) ?>
        <?= \app\widgets\BlogQuickPostWidget::widget([
            'symbol'           => $stock->symbol,
            'stockName'        => $stock->name,
            'timeFrame'        => (($timeframe === 24 || $timeframe === 0) ? '1D' : ($timeframe . 'H')),
            'strategyName'     => 'bollinger-bands',
            'analysisDate'     => substr((string) ($analysis['date'] ?? date('Y-m-d')), 0, 10),
            'targetElementId'  => 'bb-echart',
            'metrics'          => [
                'current_price'  => $analysis['entry_price'] ?? null,
                'stop_loss'      => $analysis['stop_loss'] ?? null,
                'target_1'       => $analysis['target_1'] ?? null,
                'target_2'       => $analysis['target_2'] ?? null,
                'rsi'            => $analysis['rsi'] ?? null,
                'action'         => $action ?? 'BUY',
                'candle_pattern' => $analysis['candle_pattern'] ?? null,
            ],
            'buttonClass'      => 'btn btn-outline-warning text-dark btn-sm shadow-sm fw-bold',
        ]) ?>
    </div>
</div>

<!-- Form Parameter Tuning, Backtest, & Auto-Learning Setup -->
<div class="card border-0 shadow-sm mb-4" id="bb-backtest-form-box">
    <div class="card-header bg-light py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <strong class="small text-secondary"><?= \app\helpers\SvgHelper::icon('sliders') ?> Parameter Bollinger, Backtest &amp; Auto-Learning</strong>
            <?php if ($autoAppliedLearned && $bestLearned !== null): ?>
                <span class="badge bg-success-subtle text-success border border-success">
                    ✨ Setup Optimal Terpelajari Diterapkan: <?= Html::encode($bestLearned->getSetupLabel()) ?> &bull; TP <?= Html::encode(ucfirst($bestLearned->tp_model)) ?> &bull; Kepastian <?= number_format((float) $bestLearned->certainty_score, 0) ?>%
                </span>
                <?= Html::a(
                    'Reset ke Default (BB 20, 2.0)',
                    ['/bollinger-band/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'useDefault' => 1],
                    ['class' => 'small text-decoration-none text-muted']
                ) ?>
            <?php endif; ?>
        </div>
        <span class="badge bg-light text-muted border">Saham: <?= Html::encode($stock->symbol) ?></span>
    </div>
    <div class="card-body p-3">
        <?= Html::beginForm(['/bollinger-band/detail'], 'get', ['class' => 'row g-2 align-items-end']) ?>
            <?= Html::hiddenInput('symbol', $stock->symbol) ?>
            <div class="col-md-2 col-6">
                <label class="form-label small fw-bold">Timeframe</label>
                <?= Html::dropDownList('timeframe', $timeframe, $timeframes, ['class' => 'form-select form-select-sm']) ?>
            </div>
            <div class="col-md-1 col-6">
                <label class="form-label small fw-bold">BB Period</label>
                <?= Html::input('number', 'period', $activePeriod, ['class' => 'form-control form-control-sm', 'min' => 5, 'max' => 50]) ?>
            </div>
            <div class="col-md-1 col-6">
                <label class="form-label small fw-bold">StdDev</label>
                <?= Html::input('number', 'multiplier', number_format($activeMultiplier, 1, '.', ''), ['class' => 'form-control form-control-sm', 'min' => 1.0, 'max' => 3.5, 'step' => 0.1]) ?>
            </div>
            <div class="col-md-2 col-6">
                <label class="form-label small fw-bold">Histori Backtest</label>
                <?= Html::dropDownList('btLookback', $btLookback, [
                    150 => '150 Bar',
                    300 => '300 Bar (Rekomendasi)',
                    500 => '500 Bar',
                ], ['class' => 'form-select form-select-sm']) ?>
            </div>
            <div class="col-md-2 col-6">
                <label class="form-label small fw-bold">Target Profit Model</label>
                <?= Html::dropDownList('btTpModel', $btTpModel, \app\services\BacktestMetricsHelper::getTpModels(), ['class' => 'form-select form-select-sm']) ?>
            </div>
            <div class="col-md-2 col-6">
                <label class="form-label small fw-bold">Mode Auto-Learning</label>
                <?= Html::dropDownList('learnMode', $learnMode, [
                    'quick' => 'Cepat (6 Config BB)',
                    'deep'  => 'Mendalam (Period 10–25 Multi-Horizon)',
                ], ['class' => 'form-select form-select-sm border-warning']) ?>
            </div>
            <div class="col-md-1 col-6">
                <label class="form-label small fw-bold">Trend</label>
                <div class="form-check form-switch pt-1">
                    <?= Html::checkbox('btTrendFilter', $btTrendFilter, [
                        'class'   => 'form-check-input',
                        'id'      => 'bbTrendFilterCheck',
                        'value'   => '1',
                        'uncheck' => '0',
                    ]) ?>
                    <label class="form-check-label small" for="bbTrendFilterCheck">Guard</label>
                </div>
            </div>
            <div class="col-md-1 col-6">
                <label class="form-label small fw-bold">Bar</label>
                <div class="form-check form-switch pt-1">
                    <?= Html::checkbox('btConfirmFilter', $btConfirmFilter, [
                        'class'   => 'form-check-input',
                        'id'      => 'bbConfirmFilterCheck',
                        'value'   => '1',
                        'uncheck' => '0',
                    ]) ?>
                    <label class="form-check-label small" for="bbConfirmFilterCheck">Bullish</label>
                </div>
            </div>
            <div class="col-12 d-flex flex-wrap gap-2 mt-2">
                <?= Html::submitButton(\app\helpers\SvgHelper::icon('arrow-repeat') . ' Terapkan Parameter', ['class' => 'btn btn-sm btn-primary shadow-sm px-3']) ?>
                <?= Html::submitButton(\app\helpers\SvgHelper::icon('graph-up-arrow') . ' Jalankan Backtest & Latih', [
                    'name'  => 'backtest',
                    'value' => '1',
                    'class' => 'btn btn-sm btn-success fw-bold shadow-sm px-3',
                ]) ?>
                <?= Html::submitButton(\app\helpers\SvgHelper::icon('cpu') . ' Auto Learning Setup Terbaik', [
                    'name'  => 'learn',
                    'value' => '1',
                    'class' => 'btn btn-sm btn-warning text-dark fw-bold shadow-sm flex-grow-1',
                    'title' => 'Cari otomatis kombinasi BB Period, StdDev Multiplier, TP Model, dan Filter paling menguntungkan untuk saham & timeframe ini',
                ]) ?>
            </div>
        <?= Html::endForm() ?>
    </div>
</div>

<!-- Panel Adaptive Learning & Leaderboard -->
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
    'activePeriod'       => $activePeriod,
    'activeMultiplier'   => $activeMultiplier,
]) ?>

<!-- Panel Hasil Walk-Forward Backtesting -->
<?php if ($runBacktest && $backtestResult !== null): ?>
    <?= $this->render('_backtest_section', [
        'backtestResult'  => $backtestResult,
        'stock'           => $stock,
        'recordedProfile' => $recordedProfile,
    ]) ?>
<?php endif; ?>

<!-- Highlight Cards: Entry, Stop Loss, TP1, TP2, TP3, & Confidence/%B -->
<div class="row g-2 mb-4">
    <!-- Area Beli (Entry) Card -->
    <div class="col-6 col-md-4 col-lg">
        <div class="card border-0 shadow-sm bg-primary bg-opacity-10 h-100 border-start border-primary border-4">
            <div class="card-body p-3">
                <div class="text-primary small fw-semibold text-uppercase">Titik Masuk (Entry)</div>
                <div class="h4 mb-0 fw-bold text-primary">
                    <?= Yii::$app->formatter->asCurrency($analysis['entry_price']) ?>
                </div>
                <div class="small text-muted mt-1">
                    Zona: <strong><?= Html::encode($analysis['entry_range']) ?></strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Stop Loss Card -->
    <div class="col-6 col-md-4 col-lg">
        <div class="card border-0 shadow-sm bg-danger bg-opacity-10 h-100 border-start border-danger border-4">
            <div class="card-body p-3">
                <div class="text-danger small fw-semibold text-uppercase">Stop Loss (Risiko)</div>
                <div class="h4 mb-0 fw-bold text-danger">
                    <?= Yii::$app->formatter->asCurrency($analysis['stop_loss']) ?>
                </div>
                <div class="small text-danger mt-1">
                    <?= \app\helpers\SvgHelper::icon('shield-x') ?> Maks: <strong>-<?= $analysis['stop_loss_pct'] ?>%</strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Target Profit 1 Card -->
    <div class="col-6 col-md-4 col-lg">
        <div class="card border-0 shadow-sm bg-success bg-opacity-10 h-100 border-start border-success border-4">
            <div class="card-body p-3">
                <div class="text-success small fw-semibold text-uppercase">TP1 <?= $tpCalibrated ? '(Kalibrasi P35)' : '(Konservatif)' ?></div>
                <div class="h4 mb-0 fw-bold text-success">
                    <?= Yii::$app->formatter->asCurrency($analysis['target_1']) ?>
                </div>
                <div class="small text-success mt-1">
                    <?= \app\helpers\SvgHelper::icon('graph-up-arrow') ?> Target: <strong>+<?= $analysis['target_1_pct'] ?>%</strong>
                </div>
                <?php if (!empty($tpSource)): ?>
                    <div class="small mt-1 <?= $tpCalibrated ? 'text-success fw-semibold' : 'text-muted' ?>" style="font-size: 0.7rem;">
                        <?= Html::encode($tpSource) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Target Profit 2 Card -->
    <div class="col-6 col-md-4 col-lg">
        <div class="card border-0 shadow-sm bg-success bg-opacity-10 h-100 border-start border-success border-4">
            <div class="card-body p-3">
                <div class="text-success small fw-semibold text-uppercase">TP2 <?= $tpCalibrated ? '(Kalibrasi P60)' : '(Runner)' ?></div>
                <div class="h4 mb-0 fw-bold text-success">
                    <?= Yii::$app->formatter->asCurrency($analysis['target_2']) ?>
                </div>
                <div class="small text-success mt-1">
                    <?= \app\helpers\SvgHelper::icon('trophy') ?> Target: <strong>+<?= $analysis['target_2_pct'] ?>%</strong>
                </div>
                <?php if (!empty($tpSource)): ?>
                    <div class="small mt-1 <?= $tpCalibrated ? 'text-success fw-semibold' : 'text-muted' ?>" style="font-size: 0.7rem;">
                        <?= Html::encode($tpSource) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Target Profit 3 Card -->
    <div class="col-6 col-md-4 col-lg">
        <div class="card border-0 shadow-sm bg-warning bg-opacity-10 h-100 border-start border-warning border-4">
            <div class="card-body p-3">
                <div class="text-warning-emphasis small fw-semibold text-uppercase">TP3 <?= $tpCalibrated ? '(Kalibrasi P80)' : '(Moonbag)' ?></div>
                <div class="h4 mb-0 fw-bold text-dark">
                    <?= !empty($analysis['target_3']) ? Yii::$app->formatter->asCurrency($analysis['target_3']) : '-' ?>
                </div>
                <div class="small text-success mt-1">
                    <?= \app\helpers\SvgHelper::icon('rocket-takeoff', ['class' => 'text-warning']) ?> Target: <strong>+<?= $analysis['target_3_pct'] ?? 0 ?>%</strong>
                </div>
                <?php if (!empty($tpSource)): ?>
                    <div class="small mt-1 <?= $tpCalibrated ? 'text-success fw-semibold' : 'text-muted' ?>" style="font-size: 0.7rem;">
                        <?= Html::encode($tpSource) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Bollinger BandWidth & Trend Card -->
    <div class="col-6 col-md-4 col-lg">
        <div class="card border-0 shadow-sm bg-info bg-opacity-10 h-100 border-start border-info border-4">
            <div class="card-body p-3">
                <div class="text-info-emphasis small fw-semibold text-uppercase">%B &amp; BandWidth</div>
                <div class="h4 mb-0 fw-bold text-dark">
                    %B: <?= $analysis['percent_b'] ?>
                </div>
                <div class="small text-muted mt-1">
                    BW: <strong><?= $analysis['bandwidth'] ?>%</strong> <?= !empty($analysis['is_squeeze']) ? '<span class="badge bg-primary ms-1">Squeeze</span>' : '' ?>
                </div>
                <div class="small mt-1">
                    <span class="badge <?= !empty($analysis['is_above_ema20']) ? 'bg-success-subtle text-success border border-success' : 'bg-secondary-subtle text-secondary border' ?>" style="font-size:0.65rem;">EMA20 <?= !empty($analysis['is_above_ema20']) ? '▲' : '▼' ?></span>
                    <span class="badge <?= !empty($analysis['is_above_ma50']) ? 'bg-success-subtle text-success border border-success' : 'bg-secondary-subtle text-secondary border' ?>" style="font-size:0.65rem;">MA50 <?= !empty($analysis['is_above_ma50']) ? '▲' : '▼' ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($analysis['is_quick_rebound'])): ?>
<div class="alert alert-warning border border-warning shadow-sm mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <strong class="text-dark">
            <?= \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'text-warning me-1']) ?>
            Quick +3% Intraday Rebound Candidate (Skor <?= (int) ($analysis['quick_rebound_score'] ?? 0) ?>%)
        </strong>
        <div class="small text-dark">
            Terdapat ruang pantulan cepat menuju Middle/Upper Band dengan dukungan momentum.
        </div>
    </div>
    <div class="small">
        Quick Target (+3%): <strong class="text-success">$<?= number_format((float) ($analysis['quick_target_price'] ?? 0), 2) ?></strong>
        &bull; Tight SL (-1.2%): <strong class="text-danger">$<?= number_format((float) ($analysis['quick_tight_sl'] ?? 0), 2) ?></strong>
    </div>
</div>
<?php endif; ?>

<!-- SECTION SCORECARD: LIQUIDITY SWEEP & REACTION QUALITY -->
<?php if (!empty($sweepAnalysis) && ($sweepScore > 0 || !empty($sweepAnalysis['referenceType']))): ?>
<div class="card border-0 shadow-sm mb-4 border-start border-warning border-4">
    <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-2">
            <span class="text-warning fs-5"><?= \app\helpers\SvgHelper::icon('lightning-charge-fill') ?></span>
            <h6 class="mb-0 fw-bold text-dark">Liquidity Sweep Engine Scorecard (Bobot 7-Komponen)</h6>
        </div>
        <div>
            <span class="badge bg-<?= $sweepBadge['class'] ?? 'secondary' ?> fs-6 px-3 py-1">
                Skor Sweep: <?= $sweepScore ?>/100 &bull; <?= Html::encode($analysis['sweep_status_label'] ?? '') ?>
            </span>
        </div>
    </div>
    <div class="card-body p-3">
        <div class="row g-3">
            <div class="col-md-3 col-6">
                <div class="p-2 bg-light rounded">
                    <span class="small text-muted d-block">Reference Support Low</span>
                    <strong class="text-dark">$<?= number_format((float) ($sweepAnalysis['referenceLow'] ?? 0), 2) ?></strong>
                    <span class="badge bg-secondary-subtle text-secondary px-1 ms-1" style="font-size:0.65rem;"><?= Html::encode($sweepAnalysis['referenceType'] ?? 'N/A') ?></span>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="p-2 bg-light rounded">
                    <span class="small text-muted d-block">Penetrasi &amp; Reclaim</span>
                    <strong class="text-danger">-<?= number_format((float) ($sweepAnalysis['penetrationPct'] ?? 0), 2) ?>%</strong>
                    <span class="text-muted">/</span>
                    <strong class="text-success">+<?= number_format((float) ($sweepAnalysis['reclaimPct'] ?? 0), 2) ?>%</strong>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="p-2 bg-light rounded">
                    <span class="small text-muted d-block">Lower Wick Ratio (Rejection)</span>
                    <strong class="<?= (($sweepAnalysis['lowerWickRatio'] ?? 0) >= 0.40) ? 'text-success' : 'text-muted' ?>">
                        <?= number_format(((float) ($sweepAnalysis['lowerWickRatio'] ?? 0)) * 100, 1) ?>%
                    </strong>
                    <span class="small text-muted">(Min: 40%)</span>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="p-2 bg-light rounded">
                    <span class="small text-muted d-block">Close Location Value (CLV)</span>
                    <strong class="<?= (($sweepAnalysis['clv'] ?? 0) > 0) ? 'text-success' : 'text-danger' ?>">
                        <?= number_format((float) ($sweepAnalysis['clv'] ?? 0), 2) ?>
                    </strong>
                    <span class="small text-muted">(Skala -1 s/d +1)</span>
                </div>
            </div>
        </div>

        <?php if (!empty($sweepAnalysis['hardGateReason'])): ?>
            <div class="alert alert-danger bg-danger bg-opacity-10 border-0 mt-3 mb-0 small">
                <strong><?= \app\helpers\SvgHelper::icon('exclamation-triangle') ?> Catatan Hard Gate:</strong>
                <?= Html::encode($sweepAnalysis['hardGateReason']) ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- SECTION PENTING: KAPAN WAKTU BELI & KAPAN WAKTU JUAL YANG TEPAT -->
<div class="row g-3 mb-4">
    <!-- WAKTU BELI YANG TEPAT -->
    <div class="col-md-6 col-12">
        <div class="card border-0 shadow-sm h-100 border-top border-success border-3">
            <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bold text-success">
                    <?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'me-1']) ?> Kapan Waktu Beli yang Tepat?
                </h5>
                <span class="badge bg-<?= $analysis['timing']['buy']['badge'] ?> px-2 py-1">
                    <?= Html::encode($analysis['timing']['buy']['status']) ?>
                </span>
            </div>
            <div class="card-body p-3">
                <div class="alert alert-success bg-success bg-opacity-10 border-0 mb-3">
                    <h6 class="fw-bold mb-1 text-success"><?= Html::encode($analysis['timing']['buy']['summary']) ?></h6>
                    <div class="small text-dark"><?= nl2br(Html::encode($analysis['timing']['buy']['trigger'])) ?></div>
                </div>

                <div class="mb-3">
                    <div class="small text-muted fw-bold text-uppercase">Area Harga Beli Ideal:</div>
                    <div class="fs-5 fw-bold text-dark"><?= Html::encode($analysis['timing']['buy']['ideal_price']) ?></div>
                </div>

                <div>
                    <div class="small text-muted fw-bold text-uppercase mb-1">Panduan Eksekusi Pembelian:</div>
                    <p class="small text-secondary mb-0">
                        <?= Html::encode($analysis['timing']['buy']['execution']) ?>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- WAKTU JUAL YANG TEPAT -->
    <div class="col-md-6 col-12">
        <div class="card border-0 shadow-sm h-100 border-top border-danger border-3">
            <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bold text-danger">
                    <?= \app\helpers\SvgHelper::icon('exclamation-diamond-fill', ['class' => 'me-1']) ?> Kapan Waktu Jual yang Tepat?
                </h5>
                <span class="badge bg-<?= $analysis['timing']['sell']['badge'] ?> px-2 py-1">
                    <?= Html::encode($analysis['timing']['sell']['status']) ?>
                </span>
            </div>
            <div class="card-body p-3">
                <div class="alert alert-danger bg-danger bg-opacity-10 border-0 mb-3">
                    <h6 class="fw-bold mb-1 text-danger"><?= Html::encode($analysis['timing']['sell']['summary']) ?></h6>
                    <div class="small text-dark"><?= nl2br(Html::encode($analysis['timing']['sell']['trigger'])) ?></div>
                </div>

                <div class="mb-3">
                    <div class="small text-muted fw-bold text-uppercase">Level Harga Jual (Target / Exit):</div>
                    <div class="fs-5 fw-bold text-dark"><?= Html::encode($analysis['timing']['sell']['ideal_price']) ?></div>
                </div>

                <div>
                    <div class="small text-muted fw-bold text-uppercase mb-1">Panduan Eksekusi Penjualan:</div>
                    <p class="small text-secondary mb-0">
                        <?= Html::encode($analysis['timing']['sell']['execution']) ?>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <!-- Kolom Kiri: Chart Interaktif Candlestick & Bollinger Bands -->
    <div class="col-lg-8 col-12">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0 fw-bold text-dark">
                    <?= \app\helpers\SvgHelper::icon('graph-up', ['class' => 'text-primary me-1']) ?> Chart Candlestick &amp; Bollinger Bands (<?= $activePeriod ?>, <?= number_format($activeMultiplier, 1) ?>)
                </h5>
                <div class="d-flex align-items-center gap-2 small">
                    <span class="badge bg-danger text-white"><span>■</span> Upper: <?= Yii::$app->formatter->asCurrency($analysis['upper_band']) ?></span>
                    <span class="badge bg-secondary text-white"><span>■</span> Middle: <?= Yii::$app->formatter->asCurrency($analysis['middle_band']) ?></span>
                    <span class="badge bg-success text-white"><span>■</span> Lower: <?= Yii::$app->formatter->asCurrency($analysis['lower_band']) ?></span>
                </div>
            </div>
            <div class="card-body p-2">
                <div id="bb-echart" style="width: 100%; height: 500px;"></div>
            </div>
        </div>
    </div>

    <!-- Kolom Kanan: Checklist Validasi, Fibonacci & Parameter Indikator -->
    <div class="col-lg-4 col-12">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-3 border-bottom">
                <h6 class="mb-0 fw-bold text-dark">
                    <?= \app\helpers\SvgHelper::icon('shield-check', ['class' => 'text-success me-1']) ?> 6-Point Validasi Sinyal
                </h6>
            </div>
            <div class="card-body p-3">
                <div class="list-group list-group-flush">
                    <?php foreach ($analysis['checklist'] as $item): ?>
                        <div class="list-group-item px-0 py-2 border-bottom">
                            <div class="d-flex align-items-start gap-2">
                                <?php if ($item['pass']): ?>
                                    <span class="text-success mt-1"><?= \app\helpers\SvgHelper::icon('check-circle-fill') ?></span>
                                <?php else: ?>
                                    <span class="text-secondary mt-1"><?= \app\helpers\SvgHelper::icon('x-circle') ?></span>
                                <?php endif; ?>
                                <div>
                                    <div class="small fw-bold text-dark"><?= Html::encode($item['title']) ?></div>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?= Html::encode($item['desc']) ?></div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="mt-3 pt-2 border-top">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-bold text-muted">Confidence Score</span>
                        <span class="badge bg-<?= ($analysis['confidence_score'] ?? 50) >= 75 ? 'success' : 'secondary' ?> fs-7">
                            <?= (int) ($analysis['confidence_score'] ?? 50) ?>%
                        </span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-bold text-muted">Risk to Reward (R:R TP1)</span>
                        <span class="badge bg-<?= $analysis['rr_ratio'] >= 2.0 ? 'success' : 'primary' ?> fs-7">
                            <?= $analysis['rr_ratio'] ?> : 1
                        </span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-bold text-muted">Trend (EMA20 / MA50)</span>
                        <span class="small fw-semibold">
                            $<?= number_format((float) ($analysis['ema20'] ?? 0), 2) ?> / $<?= number_format((float) ($analysis['ma50'] ?? 0), 2) ?>
                        </span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-bold text-muted">Fib Golden Zone (50%–61.8%)</span>
                        <?php if (!empty($analysis['is_golden_pocket'])): ?>
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning">
                                $<?= number_format((float) ($analysis['fib618'] ?? 0), 2) ?> - $<?= number_format((float) ($analysis['fib50'] ?? 0), 2) ?>
                            </span>
                        <?php else: ?>
                            <span class="small text-muted">
                                $<?= number_format((float) ($analysis['fib618'] ?? 0), 2) ?> - $<?= number_format((float) ($analysis['fib50'] ?? 0), 2) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="small fw-bold text-muted">Aktivitas RVOL / BandWidth</span>
                        <span class="badge bg-light text-dark border fs-7">
                            <?= $analysis['rvol'] ?>x &bull; BW <?= $analysis['bandwidth'] ?>%
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm bg-light">
            <div class="card-body p-3">
                <h6 class="fw-bold text-dark mb-2">
                    <?= \app\helpers\SvgHelper::icon('lightbulb', ['class' => 'text-warning me-1']) ?> Penjelasan Strategi
                </h6>
                <p class="small text-muted mb-2">
                    <?= Html::encode($analysis['description']) ?>
                </p>
                <div class="small text-secondary">
                    <strong>Prinsip Bollinger Bands:</strong>
                    <ul class="ps-3 mb-0 mt-1">
                        <li><strong>Beli di Lower Band / Shakeout:</strong> Manfaatkan *oversold dip* dan jebakan *liquidity sweep* dengan stop loss terukur.</li>
                        <li><strong>Take Profit Bertahap (TP1/TP2/TP3):</strong> Kunci profit sebagian di TP1 lalu geser SL ke Break Even menuju TP2 &amp; TP3.</li>
                        <li><strong>Disiplin Cut Loss:</strong> Batasi kerugian jika harga ditutup di bawah level Stop Loss.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Interactive Position Sizing & Multi-Target TP Calculator (RSI-Parity) -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold text-dark">
            <?= \app\helpers\SvgHelper::icon('calculator', ['class' => 'text-primary me-1']) ?> Kalkulator Ukuran Posisi &amp; Multi-Target TP (TP1 / TP2 / TP3)
        </h5>
        <span class="badge bg-light text-muted border">Kalkulasi Otomatis Sesuai Modal</span>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label small fw-bold">Total Modal Portofolio ($)</label>
                <input type="number" id="bb-calc-capital" class="form-control" value="10000" step="500">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Toleransi Risiko (%)</label>
                <input type="number" id="bb-calc-risk-pct" class="form-control" value="1.0" step="0.5" min="0.1" max="10">
                <div class="form-text small text-muted">Standar: 1% - 2% per trade</div>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Harga Entry ($)</label>
                <input type="number" id="bb-calc-entry" class="form-control" value="<?= (float) $analysis['entry_price'] ?>" step="0.01">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Stop Loss ($)</label>
                <input type="number" id="bb-calc-sl" class="form-control" value="<?= (float) $analysis['stop_loss'] ?>" step="0.01">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Pilihan Target Profit</label>
                <select id="bb-calc-tp-target" class="form-select">
                    <option value="<?= (float) $analysis['target_1'] ?>" selected>TP1 Utama: $<?= number_format((float) $analysis['target_1'], 2) ?> (+<?= number_format((float) $analysis['target_1_pct'], 1) ?>%)</option>
                    <option value="<?= (float) $analysis['target_2'] ?>">TP2 Runner: $<?= number_format((float) $analysis['target_2'], 2) ?> (+<?= number_format((float) $analysis['target_2_pct'], 1) ?>%)</option>
                    <?php if (!empty($analysis['target_3'])): ?>
                        <option value="<?= (float) $analysis['target_3'] ?>">TP3 Moonbag: $<?= number_format((float) $analysis['target_3'], 2) ?> (+<?= number_format((float) ($analysis['target_3_pct'] ?? 0), 1) ?>%)</option>
                    <?php endif; ?>
                </select>
            </div>
        </div>

        <div class="row g-3 mt-2 pt-3 border-top bg-light rounded p-2">
            <div class="col-md-3 text-center">
                <div class="small text-muted fw-bold">RISIKO MAKSIMAL ($)</div>
                <div class="h4 mb-0 text-danger fw-bold" id="bb-res-max-loss">$100.00</div>
            </div>
            <div class="col-md-3 text-center border-start">
                <div class="small text-muted fw-bold">UKURAN POSISI (LEMBAR)</div>
                <div class="h4 mb-0 text-primary fw-bold" id="bb-res-shares">0 lembar</div>
                <div class="small text-muted" id="bb-res-total-alloc">Alokasi: $0.00</div>
            </div>
            <div class="col-md-3 text-center border-start">
                <div class="small text-muted fw-bold">PROYEKSI PROFIT</div>
                <div class="h4 mb-0 text-success fw-bold" id="bb-res-profit">$0.00</div>
            </div>
            <div class="col-md-3 text-center border-start">
                <div class="small text-muted fw-bold">RASIO RISK / REWARD</div>
                <div class="h4 mb-0 fw-bold" id="bb-res-rr">1 : 0.0</div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const chartDom = document.getElementById('bb-echart');
    if (chartDom && typeof echarts !== 'undefined') {
        const myChart = echarts.init(chartDom);
        const dates = <?= json_encode($dates) ?>;
        const ohlc = <?= json_encode($ohlc) ?>;
        const volData = <?= json_encode($volData) ?>;
        const upperSeries = <?= json_encode($upperSeries) ?>;
        const middleSeries = <?= json_encode($middleSeries) ?>;
        const lowerSeries = <?= json_encode($lowerSeries) ?>;
        const markLines = <?= json_encode($markLines) ?>;

        const option = {
            animation: false,
            tooltip: { trigger: 'axis', axisPointer: { type: 'cross' } },
            legend: {
                data: ['Candlestick', 'Upper Band', 'Middle Band (SMA <?= $activePeriod ?>)', 'Lower Band', 'Volume'],
                top: 5
            },
            grid: [
                { left: '8%', right: '8%', top: '10%', height: '60%' },
                { left: '8%', right: '8%', top: '75%', height: '18%' }
            ],
            xAxis: [
                {
                    type: 'category',
                    data: dates,
                    scale: true,
                    boundaryGap: false,
                    axisLine: { onZero: false },
                    splitLine: { show: false },
                    min: 'dataMin',
                    max: 'dataMax'
                },
                {
                    type: 'category',
                    gridIndex: 1,
                    data: dates,
                    scale: true,
                    boundaryGap: false,
                    axisLine: { onZero: false },
                    axisTick: { show: false },
                    splitLine: { show: false },
                    axisLabel: { show: false },
                    min: 'dataMin',
                    max: 'dataMax'
                }
            ],
            yAxis: [
                { scale: true, splitArea: { show: true } },
                {
                    scale: true,
                    gridIndex: 1,
                    splitNumber: 2,
                    axisLabel: { show: false },
                    axisLine: { show: false },
                    axisTick: { show: false },
                    splitLine: { show: false }
                }
            ],
            dataZoom: [
                { type: 'inside', xAxisIndex: [0, 1], start: 30, end: 100 },
                { show: true, xAxisIndex: [0, 1], type: 'slider', bottom: 5, start: 30, end: 100 }
            ],
            series: [
                {
                    name: 'Candlestick',
                    type: 'candlestick',
                    data: ohlc,
                    itemStyle: {
                        color: '#26a69a',
                        color0: '#ef5350',
                        borderColor: '#26a69a',
                        borderColor0: '#ef5350'
                    },
                    markLine: { symbol: ['none', 'none'], data: markLines }
                },
                {
                    name: 'Upper Band',
                    type: 'line',
                    data: upperSeries,
                    smooth: true,
                    lineStyle: { opacity: 0.85, width: 1.5, color: '#ef5350' },
                    showSymbol: false
                },
                {
                    name: 'Middle Band (SMA <?= $activePeriod ?>)',
                    type: 'line',
                    data: middleSeries,
                    smooth: true,
                    lineStyle: { opacity: 0.85, width: 2, color: '#9e9e9e' },
                    showSymbol: false
                },
                {
                    name: 'Lower Band',
                    type: 'line',
                    data: lowerSeries,
                    smooth: true,
                    lineStyle: { opacity: 0.85, width: 1.5, color: '#26a69a' },
                    showSymbol: false
                },
                {
                    name: 'Volume',
                    type: 'bar',
                    xAxisIndex: 1,
                    yAxisIndex: 1,
                    data: volData
                }
            ]
        };

        myChart.setOption(option);
        window.addEventListener('resize', function () { myChart.resize(); });
    }

    function recalcBbPosition() {
        const cap = parseFloat(document.getElementById('bb-calc-capital')?.value) || 0;
        const rPct = parseFloat(document.getElementById('bb-calc-risk-pct')?.value) || 0;
        const entry = parseFloat(document.getElementById('bb-calc-entry')?.value) || 0;
        const sl = parseFloat(document.getElementById('bb-calc-sl')?.value) || 0;
        const tp = parseFloat(document.getElementById('bb-calc-tp-target')?.value) || 0;

        const maxRiskUsd = (cap * rPct) / 100;
        const maxLossEl = document.getElementById('bb-res-max-loss');
        if (maxLossEl) maxLossEl.innerText = '$' + maxRiskUsd.toFixed(2);

        const riskPerShare = entry - sl;
        const sharesEl = document.getElementById('bb-res-shares');
        const allocEl = document.getElementById('bb-res-total-alloc');
        const profEl = document.getElementById('bb-res-profit');
        const rrEl = document.getElementById('bb-res-rr');

        if (riskPerShare > 0 && entry > 0) {
            const shares = Math.floor(maxRiskUsd / riskPerShare);
            const totalAlloc = shares * entry;
            const profit = shares * (tp - entry);
            const rr = (tp - entry) / riskPerShare;
            if (sharesEl) sharesEl.innerText = shares.toLocaleString() + ' lembar';
            if (allocEl) allocEl.innerText = 'Alokasi: $' + totalAlloc.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            if (profEl) profEl.innerText = (profit >= 0 ? '+$' : '-$') + Math.abs(profit).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            if (rrEl) rrEl.innerText = '1 : ' + rr.toFixed(2);
        } else {
            if (sharesEl) sharesEl.innerText = '0 lembar';
            if (allocEl) allocEl.innerText = 'Alokasi: $0.00';
            if (profEl) profEl.innerText = '$0.00';
            if (rrEl) rrEl.innerText = 'Invalid SL';
        }
    }

    ['bb-calc-capital', 'bb-calc-risk-pct', 'bb-calc-entry', 'bb-calc-sl', 'bb-calc-tp-target'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', recalcBbPosition);
            el.addEventListener('change', recalcBbPosition);
        }
    });
    recalcBbPosition();
});
</script>
