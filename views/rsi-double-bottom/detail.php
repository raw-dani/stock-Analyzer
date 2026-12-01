<?php

declare(strict_types=1);

/** @var yii\web\View $this */
/** @var \app\models\Stock $stock */
/** @var array|null $pattern */
/** @var int $timeframe */
/** @var int $lookback */
/** @var float $tolerance */
/** @var int $rsiPeriod */
/** @var float $maxRsi */
/** @var string $statusFilter */
/** @var string $sortBy */
/** @var array $timeframes */
/** @var bool|null $runBacktest */
/** @var array|null $backtestResult */

use yii\bootstrap5\Html;
use app\assets\ChartAsset;

ChartAsset::register($this);

$statusFilter = $statusFilter ?? 'all';
$sortBy = $sortBy ?? 'confidence';
$runBacktest = $runBacktest ?? false;
$btLookback = (int) ($btLookback ?? Yii::$app->request->get('btLookback', 300));
$btTpModel = (string) ($btTpModel ?? Yii::$app->request->get('btTpModel', $timeframe === 24 ? 'standard' : 'adaptive'));
$btTrendFilter = (bool) ($btTrendFilter ?? Yii::$app->request->get('btTrendFilter', 1));
$btCandleConfirm = (bool) ($btCandleConfirm ?? Yii::$app->request->get('btCandleConfirm', 1));
$learnMode = (string) ($learnMode ?? Yii::$app->request->get('learnMode', 'quick'));
$bestLearned = $bestLearned ?? null;
$autoAppliedLearned = $autoAppliedLearned ?? false;
$recordedProfile = $recordedProfile ?? null;
$leaderboard = $leaderboard ?? [];
$byPeriod = $byPeriod ?? [];
$crossTfSummary = $crossTfSummary ?? [];

$this->title = 'RSI Strategy & Signal - ' . $stock->symbol;
$this->params['breadcrumbs'][] = [
    'label' => 'RSI Strategy Scanner',
    'url' => [
        '/rsi-double-bottom/index',
        'timeframe' => $timeframe,
        'statusFilter' => $statusFilter,
        'sortBy' => $sortBy,
        'rsiPeriod' => $rsiPeriod,
        'lookback' => $lookback,
        'tolerance' => $tolerance,
        'maxRsi' => $maxRsi,
    ]
];
$this->params['breadcrumbs'][] = $stock->symbol;

$chartId = 'rsi-signal-chart';
$candles = $pattern['candles'] ?? [];
$rsiSeries = $pattern['rsi_series'] ?? [];
$ema20Series = $pattern['ema20_series'] ?? [];
$ma50Series = $pattern['ma50_series'] ?? [];
?>

<?= $this->render('_styles') ?>

<div class="rsi-page">

    <!-- Top Stock Detail Header -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h1 class="h3 mb-2 fw-bold text-dark d-flex flex-wrap align-items-baseline gap-2">
                        <span><?= Html::encode($stock->symbol) ?></span>
                        <small class="fs-6 fw-normal" style="color: #475569;"><?= Html::encode($stock->name) ?></small>
                    </h1>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="badge bg-secondary badge-readable"><?= Html::encode($stock->sector ?? 'Stock') ?></span>
                        <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($stock->exchange ?? '-') ?></span>
                        <span class="badge bg-info text-dark badge-readable">TF: <?= Html::encode($timeframes[$timeframe] ?? "{$timeframe}H") ?></span>
                        <?php if ($pattern !== null): ?>
                            <span class="badge <?= $pattern['action_badge'] ?? 'bg-primary' ?> badge-readable">
                                <?= Html::encode($pattern['action_label'] ?? 'ANALYSIS READY') ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 gap-md-3 flex-wrap">
                    <div class="btn-group shadow-sm" role="group" aria-label="Timeframe Switcher">
                        <?php foreach ([24 => '1D', 4 => '4H', 2 => '2H', 1 => '1H'] as $tfVal => $tfLabel): ?>
                            <?= Html::a(
                                Html::encode($tfLabel),
                                [
                                    '/rsi-double-bottom/detail',
                                    'symbol' => $stock->symbol,
                                    'timeframe' => $tfVal,
                                    'statusFilter' => $statusFilter,
                                    'sortBy' => $sortBy,
                                ],
                                [
                                    'class' => 'btn btn-sm px-3 ' . ($timeframe === $tfVal ? 'btn-primary active fw-bold' : 'btn-outline-secondary bg-white text-dark'),
                                ]
                            ) ?>
                        <?php endforeach; ?>
                    </div>
                    <?= Html::a(
                        \app\helpers\SvgHelper::icon('graph-up-arrow') . ' Uji Backtest',
                        [
                            '/rsi-double-bottom/detail',
                            'symbol' => $stock->symbol,
                            'timeframe' => $timeframe,
                            'statusFilter' => $statusFilter,
                            'sortBy' => $sortBy,
                            'lookback' => $lookback,
                            'tolerance' => $tolerance,
                            'rsiPeriod' => $rsiPeriod,
                            'maxRsi' => $maxRsi,
                            'backtest' => 1,
                        ],
                        [
                            'class' => 'btn btn-sm px-3 ' . ($runBacktest ? 'btn-success fw-bold shadow-sm' : 'btn-outline-primary shadow-sm'),
                            'title' => 'Jalankan Validasi & Backtesting historis per kode saham ini',
                        ]
                    ) ?>
                    <?= Html::a(
                        \app\helpers\SvgHelper::icon('arrow-left') . ' Kembali',
                        [
                            '/rsi-double-bottom/index',
                            'timeframe' => $timeframe,
                            'statusFilter' => $statusFilter,
                            'sortBy' => $sortBy,
                            'lookback' => $lookback,
                            'tolerance' => $tolerance,
                            'rsiPeriod' => $rsiPeriod,
                            'maxRsi' => $maxRsi
                        ],
                        ['class' => 'btn btn-sm btn-outline-secondary px-3']
                    ) ?>
                    <?= \app\widgets\BlogQuickPostWidget::widget([
                        'symbol' => $stock->symbol,
                        'stockName' => $stock->name,
                        'timeFrame' => ($timeframe === 24 || $timeframe === 0 ? '1D' : "{$timeframe}H"),
                        'strategyName' => 'rsi-double-bottom',
                        'analysisDate' => date('Y-m-d'),
                        'targetElementId' => 'rsi-signal-chart',
                        'metrics' => [
                            'current_price' => $pattern['current_price'] ?? null,
                            'neckline' => $pattern['neckline'] ?? null,
                            'bottom1' => $pattern['bottom1'] ?? null,
                            'bottom2' => $pattern['bottom2'] ?? null,
                            'confidence' => $pattern['confidence'] ?? null,
                            'action_label' => $pattern['action_label'] ?? null,
                        ],
                        'buttonClass' => 'btn btn-outline-warning text-dark btn-sm shadow-sm fw-bold px-3',
                    ]) ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Parameter Tuning & Backtest Form -->
    <div class="card border-0 shadow-sm mb-4" id="backtest-form-box">
        <div class="card-header rsi-card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <strong class="text-dark" style="font-size: 0.92rem;">
                    <?= \app\helpers\SvgHelper::icon('sliders', ['class' => 'text-primary me-1']) ?> Parameter Analisis &amp; Pengujian Historis
                </strong>
                <?php if ($autoAppliedLearned && $bestLearned !== null): ?>
                    <span class="badge bg-success-subtle text-success border border-success badge-readable">
                        ✨ Setup Optimal Terpelajari Diterapkan: RSI(<?= (int) $bestLearned->rsi_period ?>) &bull; Kepastian <?= number_format((float) $bestLearned->certainty_score, 0) ?>%
                    </span>
                    <?= Html::a(
                        'Reset ke Default (RSI 14)',
                        ['/rsi-double-bottom/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'useDefault' => 1],
                        ['class' => 'small fw-semibold text-decoration-underline', 'style' => 'color: #334155;']
                    ) ?>
                <?php endif; ?>
            </div>
            <span class="badge bg-light text-dark border badge-readable">Saham: <?= Html::encode($stock->symbol) ?></span>
        </div>
        <div class="card-body p-3 p-md-4">
            <?= Html::beginForm(['/rsi-double-bottom/detail'], 'get', ['class' => 'row rsi-grid-wide align-items-end']) ?>
                <?= Html::hiddenInput('symbol', $stock->symbol) ?>
                <?= Html::hiddenInput('statusFilter', $statusFilter) ?>
                <?= Html::hiddenInput('sortBy', $sortBy) ?>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Timeframe</label>
                    <?= Html::dropDownList('timeframe', $timeframe, $timeframes, ['class' => 'form-select form-select-sm']) ?>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">RSI Period</label>
                    <?= Html::input('number', 'rsiPeriod', $rsiPeriod, ['class' => 'form-control form-control-sm', 'min' => 2, 'max' => 50]) ?>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Lookback (candles)</label>
                    <?= Html::input('number', 'lookback', $lookback, ['class' => 'form-control form-control-sm', 'min' => 20, 'max' => 300]) ?>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Histori Backtest</label>
                    <?= Html::dropDownList('btLookback', $btLookback, [
                        150 => '150 Bar',
                        300 => '300 Bar (Rekomendasi)',
                        500 => '500 Bar',
                    ], ['class' => 'form-select form-select-sm']) ?>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Target Profit Model</label>
                    <?= Html::dropDownList('btTpModel', $btTpModel, \app\services\BacktestMetricsHelper::getTpModels(), ['class' => 'form-select form-select-sm']) ?>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Mode Auto-Learning</label>
                    <?= Html::dropDownList('learnMode', $learnMode, [
                        'quick' => 'Cepat (14 RSI Period)',
                        'deep'  => 'Mendalam (5-25 Multi-Horizon)',
                    ], ['class' => 'form-select form-select-sm border-warning']) ?>
                </div>
                <div class="col-xl-2 col-sm-6 col-6">
                    <label class="form-label mb-2">Filter Proteksi</label>
                    <div class="form-check form-switch pt-1 mb-0">
                        <?= Html::checkbox('btTrendFilter', $btTrendFilter, [
                            'class' => 'form-check-input',
                            'id' => 'btTrendFilterCheck',
                            'value' => '1',
                            'uncheck' => '0',
                        ]) ?>
                        <label class="form-check-label" for="btTrendFilterCheck">Trend Guard</label>
                    </div>
                </div>
                <div class="col-xl-2 col-sm-6 col-6">
                    <label class="form-label mb-2">Konfirmasi Candle</label>
                    <div class="form-check form-switch pt-1 mb-0">
                        <?= Html::checkbox('btCandleConfirm', $btCandleConfirm, [
                            'class' => 'form-check-input',
                            'id' => 'btCandleConfirmCheck',
                            'value' => '1',
                            'uncheck' => '0',
                        ]) ?>
                        <label class="form-check-label" for="btCandleConfirmCheck">Bullish Bar</label>
                    </div>
                </div>
                <div class="col-xl-8 col-12 d-flex flex-wrap gap-2 gap-md-3">
                    <?= Html::submitButton(\app\helpers\SvgHelper::icon('arrow-repeat') . ' Analisis', ['class' => 'btn btn-sm btn-primary shadow-sm px-4']) ?>
                    <?= Html::submitButton(\app\helpers\SvgHelper::icon('graph-up-arrow') . ' Jalankan Backtest', [
                        'name' => 'backtest',
                        'value' => '1',
                        'class' => 'btn btn-sm btn-success fw-bold shadow-sm px-4',
                    ]) ?>
                    <?= Html::submitButton(\app\helpers\SvgHelper::icon('cpu') . ' Auto Learning Setup Terbaik', [
                        'name' => 'learn',
                        'value' => '1',
                        'class' => 'btn btn-sm btn-warning text-dark fw-bold shadow-sm flex-grow-1 px-3',
                        'title' => 'Cari otomatis kombinasi RSI Period, TP Model, dan Filter paling menguntungkan untuk saham & timeframe ini',
                    ]) ?>
                </div>
            <?= Html::endForm() ?>
        </div>
    </div>

    <!-- Panel RSI Adaptive Learning & Leaderboard -->
    <?= $this->render('_learning_section', [
        'stock'              => $stock,
        'timeframe'          => $timeframe,
        'timeframes'         => $timeframes,
        'bestLearned'        => $bestLearned,
        'leaderboard'        => $leaderboard,
        'byPeriod'           => $byPeriod,
        'crossTfSummary'     => $crossTfSummary,
        'btLookback'         => $btLookback,
        'autoAppliedLearned' => $autoAppliedLearned,
        'rsiPeriod'          => $rsiPeriod,
    ]) ?>

    <?php if ($runBacktest && !empty($backtestResult)): ?>
        <?= $this->render('_backtest_section', [
            'backtestResult'  => $backtestResult,
            'stock'           => $stock,
            'recordedProfile' => $recordedProfile,
        ]) ?>
    <?php endif; ?>

    <?php if ($pattern === null): ?>
        <div class="alert alert-info shadow-sm py-4 px-4 text-center">
            <?= \app\helpers\SvgHelper::icon('info-circle', ['class' => 'display-6 d-block mb-2 text-info mx-auto']) ?>
            <h5 class="fw-bold text-dark">Data Tidak Cukup untuk Analisis RSI</h5>
            <p class="mb-0" style="color: #334155;">Jumlah candle yang tersedia kurang dari periode yang dibutuhkan.</p>
        </div>
    <?php else: ?>
        <!-- Pattern Details & Trade Execution Plan -->
        <?= $this->render('_pattern_details', ['pattern' => $pattern]) ?>

        <!-- Dual-Grid Interactive ECharts (Candlestick + MA50 + RSI Oscillator) -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header rsi-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0 fw-bold text-dark">
                    <?= \app\helpers\SvgHelper::icon('graph-up', ['class' => 'text-primary me-1']) ?> Grafik Interaktif Harga (MA50) &amp; Osilator RSI(<?= $rsiPeriod ?>)
                </h5>
                <span class="rsi-micro-note">Sinkronisasi Candlestick, Moving Average 50, dan Area Overbought/Oversold</span>
            </div>
            <div class="card-body p-3 p-md-4">
                <?php if (empty($candles)): ?>
                    <p class="mb-0 text-center py-4" style="color: #475569;">Data candle tidak tersedia untuk grafik.</p>
                <?php else: ?>
                    <div id="<?= $chartId ?>" style="height: 560px; width: 100%;"></div>
                    <div class="d-flex flex-wrap gap-3 gap-md-4 mt-3 pt-3 border-top rsi-micro-note">
                        <span><span class="badge bg-warning text-dark badge-readable">EMA 20</span> Momentum Filter</span>
                        <span><span class="badge bg-info text-dark badge-readable">MA 50</span> Trend Baseline</span>
                        <span><span class="badge bg-success badge-readable">TP1 / TP2</span> Target Keuntungan</span>
                        <span><span class="badge bg-danger badge-readable">SL</span> Level Stop Loss</span>
                        <span><span class="badge bg-danger-subtle text-danger border border-danger badge-readable">70</span> Overbought Line</span>
                        <span><span class="badge bg-success-subtle text-success border border-success badge-readable">30</span> Oversold Line</span>
                    </div>

                    <?php
                    $dates = array_column($candles, 'date');
                    $ohlc = array_map(
                        fn ($c) => [(float) $c['open'], (float) $c['close'], (float) $c['low'], (float) $c['high']],
                        $candles
                    );

                    // Format RSI and MA/EMA series data aligned with dates
                    $rsiData = [];
                    $ema20Data = [];
                    $ma50Data = [];
                    foreach ($dates as $idx => $d) {
                        $rsiVal = $rsiSeries[$idx] ?? null;
                        $rsiData[] = $rsiVal !== null ? round((float) $rsiVal, 2) : null;

                        $emaVal = $ema20Series[$idx] ?? null;
                        $ema20Data[] = $emaVal !== null ? round((float) $emaVal, 2) : null;

                        $maVal = $ma50Series[$idx] ?? null;
                        $ma50Data[] = $maVal !== null ? round((float) $maVal, 2) : null;
                    }

                    // Price MarkPoints & Lines
                    $tp1Label = sprintf('TP1: ${c} (+%.1f%%)', (float)($pattern['tp1_pct'] ?? 0));
                    $tp2Label = sprintf('TP2: ${c} (+%.1f%%)', (float)($pattern['tp2_pct'] ?? 0));
                    $tp3Label = sprintf('TP3: ${c} (+%.1f%%)', (float)($pattern['tp3_pct'] ?? 0));
                    $slLabel = sprintf('SL: ${c} (-%.1f%%)', (float)($pattern['potential_risk'] ?? 0));

                    $priceMarkPoints = [];
                    $priceMarkLines = [
                        [
                            'name' => 'TP1',
                            'yAxis' => (float) ($pattern['tp1_price'] ?? 0),
                            'lineStyle' => ['color' => '#198754', 'type' => 'dashed', 'width' => 1.5],
                            'label' => ['formatter' => $tp1Label, 'position' => 'end'],
                        ],
                        [
                            'name' => 'TP2',
                            'yAxis' => (float) ($pattern['tp2_price'] ?? 0),
                            'lineStyle' => ['color' => '#0d6efd', 'type' => 'dashed', 'width' => 1.5],
                            'label' => ['formatter' => $tp2Label, 'position' => 'end'],
                        ],
                        [
                            'name' => 'TP3',
                            'yAxis' => (float) ($pattern['tp3_price'] ?? 0),
                            'lineStyle' => ['color' => '#ffc107', 'type' => 'dotted', 'width' => 1.8],
                            'label' => ['formatter' => $tp3Label, 'position' => 'end'],
                        ],
                        [
                            'name' => 'Stop Loss',
                            'yAxis' => (float) ($pattern['sl_price'] ?? 0),
                            'lineStyle' => ['color' => '#dc3545', 'type' => 'solid', 'width' => 1.5],
                            'label' => ['formatter' => $slLabel, 'position' => 'end'],
                        ],
                    ];

                    // RSI Grid MarkLines
                    $rsiMarkLines = [
                        [
                            'name' => 'Overbought 70',
                            'yAxis' => 70,
                            'lineStyle' => ['color' => '#dc3545', 'type' => 'dashed', 'width' => 1.2],
                            'label' => ['formatter' => 'OB (70)', 'position' => 'end'],
                        ],
                        [
                            'name' => 'Mid 50',
                            'yAxis' => 50,
                            'lineStyle' => ['color' => '#adb5bd', 'type' => 'dotted', 'width' => 1],
                            'label' => ['formatter' => '50', 'position' => 'end'],
                        ],
                        [
                            'name' => 'Oversold 30',
                            'yAxis' => 30,
                            'lineStyle' => ['color' => '#198754', 'type' => 'dashed', 'width' => 1.2],
                            'label' => ['formatter' => 'OS (30)', 'position' => 'end'],
                        ],
                    ];

                    $chartOption = [
                        'tooltip' => [
                            'trigger' => 'axis',
                            'axisPointer' => ['type' => 'cross'],
                        ],
                        'axisPointer' => ['link' => [['xAxisIndex' => 'all']]],
                        'grid' => [
                            ['left' => '60', 'right' => '60', 'top' => '30', 'height' => '50%'],
                            ['left' => '60', 'right' => '60', 'top' => '65%', 'height' => '25%'],
                        ],
                        'xAxis' => [
                            [
                                'type' => 'category',
                                'data' => $dates,
                                'scale' => true,
                                'boundaryGap' => false,
                                'axisLine' => ['onZero' => false],
                                'splitLine' => ['show' => false],
                                'min' => 'dataMin',
                                'max' => 'dataMax',
                            ],
                            [
                                'type' => 'category',
                                'gridIndex' => 1,
                                'data' => $dates,
                                'scale' => true,
                                'boundaryGap' => false,
                                'axisLine' => ['onZero' => false],
                                'axisTick' => ['show' => false],
                                'splitLine' => ['show' => false],
                                'axisLabel' => ['show' => false],
                                'min' => 'dataMin',
                                'max' => 'dataMax',
                            ],
                        ],
                        'yAxis' => [
                            [
                                'scale' => true,
                                'splitArea' => ['show' => true],
                            ],
                            [
                                'scale' => false,
                                'gridIndex' => 1,
                                'min' => 10,
                                'max' => 90,
                                'interval' => 20,
                                'splitNumber' => 4,
                                'axisLabel' => ['formatter' => '{value}'],
                            ],
                        ],
                        'dataZoom' => [
                            [
                                'type' => 'inside',
                                'xAxisIndex' => [0, 1],
                                'start' => max(0, 100 - (int) ((50 / max(count($dates), 1)) * 100)),
                                'end' => 100,
                            ],
                            [
                                'show' => true,
                                'xAxisIndex' => [0, 1],
                                'type' => 'slider',
                                'top' => '93%',
                                'start' => max(0, 100 - (int) ((50 / max(count($dates), 1)) * 100)),
                                'end' => 100,
                            ],
                        ],
                        'series' => [
                            [
                                'name' => 'Price',
                                'type' => 'candlestick',
                                'data' => $ohlc,
                                'itemStyle' => [
                                    'color' => '#26a69a',
                                    'color0' => '#ef5350',
                                    'borderColor' => '#26a69a',
                                    'borderColor0' => '#ef5350',
                                ],
                                'markPoint' => ['data' => $priceMarkPoints],
                                'markLine' => ['data' => $priceMarkLines, 'symbol' => ['none', 'none']],
                            ],
                            [
                                'name' => 'EMA 20',
                                'type' => 'line',
                                'data' => $ema20Data,
                                'smooth' => true,
                                'showSymbol' => false,
                                'lineStyle' => ['color' => '#f59e0b', 'width' => 1.5],
                            ],
                            [
                                'name' => 'MA 50',
                                'type' => 'line',
                                'data' => $ma50Data,
                                'smooth' => true,
                                'showSymbol' => false,
                                'lineStyle' => ['color' => '#0dcaf0', 'width' => 1.5],
                            ],
                            [
                                'name' => 'RSI (' . $rsiPeriod . ')',
                                'type' => 'line',
                                'xAxisIndex' => 1,
                                'yAxisIndex' => 1,
                                'data' => $rsiData,
                                'smooth' => true,
                                'lineStyle' => ['color' => '#8b5cf6', 'width' => 2],
                                'itemStyle' => ['color' => '#8b5cf6'],
                                'markLine' => ['data' => $rsiMarkLines, 'symbol' => ['none', 'none']],
                            ],
                        ],
                    ];

                    $chartJson = json_encode($chartOption, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                    $this->registerJs(<<<JS
                    (function() {
                        const dom = document.getElementById('{$chartId}');
                        if (!dom || typeof echarts === 'undefined') return;
                        const chart = echarts.init(dom);
                        chart.setOption({$chartJson});
                        window.addEventListener('resize', function() { chart.resize(); });
                    })();
JS
                    );
                    ?>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Stock Information Card -->
    <div class="card border-0 shadow-sm mt-3">
        <div class="card-header rsi-card-header">
            <h6 class="mb-0 fw-bold text-dark"><?= \app\helpers\SvgHelper::icon('building', ['class' => 'text-primary me-1']) ?> Profil Saham <?= Html::encode($stock->symbol) ?></h6>
        </div>
        <div class="card-body p-3 p-md-4">
            <div class="row rsi-grid-wide">
                <div class="col-md-3 col-6">
                    <div class="rsi-stat-tile">
                        <span class="rsi-label d-block mb-1">Simbol / Kode</span>
                        <strong class="fs-5 text-dark"><?= Html::encode($stock->symbol) ?></strong>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="rsi-stat-tile">
                        <span class="rsi-label d-block mb-1">Nama Perusahaan</span>
                        <strong class="text-dark"><?= Html::encode($stock->name) ?></strong>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="rsi-stat-tile">
                        <span class="rsi-label d-block mb-1">Sektor Industri</span>
                        <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($stock->sector ?? 'Unassigned') ?></span>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="rsi-stat-tile">
                        <span class="rsi-label d-block mb-1">Bursa Saham</span>
                        <strong class="text-dark"><?= Html::encode($stock->exchange ?? '-') ?></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>
