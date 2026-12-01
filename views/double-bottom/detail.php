<?php

/** @var yii\web\View $this */
/** @var \app\models\Stock $stock */
/** @var array|null $pattern */
/** @var int $timeframe */
/** @var int $lookback */
/** @var int $lookbackDays */
/** @var float $tolerance */
/** @var float $tolerancePercent */
/** @var int $minSeparation */
/** @var int $maxSeparation */
/** @var float $necklineMinDepth */
/** @var array $timeframes */
/** @var array $filterParams */
/** @var array $candles candle analisa: open/high/low/close/volume/date */
/** @var bool|null $runBacktest */
/** @var array|null $backtestResult */

use yii\bootstrap5\Html;
use yii\helpers\Url;
use app\assets\ChartAsset;

ChartAsset::register($this);

$this->title = 'Double Bottom - ' . $stock->symbol;
$this->params['breadcrumbs'][] = ['label' => 'Double Bottom Scanner', 'url' => array_merge(['double-bottom/index'], $filterParams)];
$this->params['breadcrumbs'][] = $stock->symbol;
$lookbackDays = $lookbackDays ?? $lookback;
$tolerancePercent = $tolerancePercent ?? round($tolerance * 100, 1);
$chartId = 'db-chart';
$runBacktest = $runBacktest ?? false;
$btLookback = (int) ($btLookback ?? Yii::$app->request->get('btLookback', 300));
$btTolerance = (float) ($btTolerance ?? Yii::$app->request->get('btTolerance', round($tolerancePercent, 1)));
$btFee = (float) ($btFee ?? Yii::$app->request->get('btFee', 0.30));
$btSlippage = (float) ($btSlippage ?? Yii::$app->request->get('btSlippage', 0.10));
$btMode = (string) ($btMode ?? Yii::$app->request->get('btMode', 'breakout'));
$btTpModel = (string) ($btTpModel ?? Yii::$app->request->get('btTpModel', 'measured'));
$btTrendFilter = (bool) ($btTrendFilter ?? Yii::$app->request->get('btTrendFilter', 1));
$btVolumeFilter = (bool) ($btVolumeFilter ?? Yii::$app->request->get('btVolumeFilter', 1));
$btTrailingSl = (bool) ($btTrailingSl ?? Yii::$app->request->get('btTrailingSl', 1));
$btMinRr = (float) ($btMinRr ?? Yii::$app->request->get('btMinRr', 1.20));
$btMaxZone = (float) ($btMaxZone ?? Yii::$app->request->get('btMaxZone', 3.5));
$learnMode = (string) ($learnMode ?? Yii::$app->request->get('learnMode', 'quick'));
$bestLearned = $bestLearned ?? null;
$autoAppliedLearned = $autoAppliedLearned ?? false;
$recordedProfile = $recordedProfile ?? null;
$leaderboard = $leaderboard ?? [];
$byTolerance = $byTolerance ?? [];
$byTpModel = $byTpModel ?? [];
$crossTfSummary = $crossTfSummary ?? [];
?>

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
                        <span class="badge bg-<?= !empty($pattern['breakout']) ? 'success' : 'primary' ?> badge-readable">
                            <?= Html::encode($pattern['trade_action'] ?? 'DOUBLE BOTTOM') ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 gap-md-3 flex-wrap">
                <div class="btn-group shadow-sm" role="group" aria-label="Timeframe Switcher">
                    <?php foreach ([24 => '1D', 4 => '4H', 2 => '2H', 1 => '1H'] as $tfVal => $tfLabel): ?>
                        <?= Html::a(
                            Html::encode($tfLabel),
                            ['double-bottom/detail', 'symbol' => $stock->symbol, 'timeframe' => $tfVal],
                            ['class' => 'btn btn-sm px-3 ' . ((int)$timeframe === $tfVal ? 'btn-primary active fw-bold' : 'btn-outline-secondary bg-white text-dark')]
                        ) ?>
                    <?php endforeach; ?>
                </div>
                <a href="<?= Url::to(array_merge(['double-bottom/detail', 'symbol' => $stock->symbol, 'backtest' => 1], $filterParams)) ?>" class="btn btn-sm px-3 <?= $runBacktest ? 'btn-success fw-bold shadow-sm' : 'btn-outline-primary shadow-sm' ?> d-inline-flex align-items-center gap-1">
                    <?= \app\helpers\SvgHelper::icon('graph-up-arrow') ?>
                    <span><?= $runBacktest ? 'Mode Backtest Aktif' : 'Uji Backtest' ?></span>
                </a>
                <?= Html::a(\app\helpers\SvgHelper::icon('arrow-left') . ' Kembali', array_merge(['double-bottom/index'], $filterParams), ['class' => 'btn btn-sm btn-outline-secondary px-3']) ?>
                <?= \app\widgets\BlogQuickPostWidget::widget([
                    'symbol' => $stock->symbol,
                    'stockName' => $stock->name,
                    'timeFrame' => ($timeframe === 24 || $timeframe === 0 ? '1D' : "{$timeframe}H"),
                    'strategyName' => 'double-bottom',
                    'category' => 'Double Bottom',
                    'analysisDate' => date('Y-m-d'),
                    'targetElementId' => $chartId,
                    'metrics' => [
                        'current_price' => $pattern['current_price'] ?? null,
                        'neckline' => $pattern['neckline'] ?? null,
                        'bottom1' => $pattern['low1_price'] ?? ($pattern['bottom1'] ?? null),
                        'bottom2' => $pattern['low2_price'] ?? ($pattern['bottom2'] ?? null),
                        'target_1' => $pattern['tp1_price'] ?? null,
                        'target_2' => $pattern['tp2_price'] ?? ($pattern['target_price'] ?? null),
                        'stop_loss' => $pattern['stop_loss_tight'] ?? ($pattern['stop_loss_swing'] ?? ($pattern['stop_loss'] ?? null)),
                        'trade_status' => $pattern['trade_status'] ?? null,
                        'rvol' => $pattern['rvol'] ?? null,
                    ],
                    'buttonClass' => 'btn btn-outline-warning text-dark btn-sm shadow-sm fw-bold px-3',
                ]) ?>
            </div>
        </div>
    </div>
</div>

<!-- Filter & Parameter Learning Bar -->
<div class="card mb-4 shadow-sm border-0" id="backtest-form-box">
    <div class="card-header app-card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <strong class="text-dark" style="font-size: 0.92rem;">
                <?= \app\helpers\SvgHelper::icon('sliders', ['class' => 'text-primary me-1']) ?> Parameter Deteksi Pola &amp; Pengujian Historis
            </strong>
            <?php if ($autoAppliedLearned && $bestLearned !== null): ?>
                <span class="badge bg-success-subtle text-success border border-success badge-readable">
                    ✨ Setup Optimal Terpelajari Diterapkan: Tol ±<?= number_format((float) $bestLearned->tolerance_pct, 1) ?>% &bull; <?= Html::encode(\app\services\DoubleBottomBacktestService::getTpLabel((string) $bestLearned->tp_model)) ?> &bull; Kepastian <?= number_format((float) $bestLearned->certainty_score, 0) ?>%
                </span>
                <?= Html::a(
                    'Reset ke Default (Tol 2.5% • Measured W)',
                    ['double-bottom/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'useDefault' => 1],
                    ['class' => 'fw-semibold text-decoration-underline', 'style' => 'font-size: 0.82rem; color: #334155;']
                ) ?>
            <?php endif; ?>
        </div>
        <span class="badge bg-light text-dark border badge-readable">Saham: <?= Html::encode($stock->symbol) ?></span>
    </div>
    <div class="card-body p-3 p-md-4">
        <?= Html::beginForm(['double-bottom/detail'], 'get', ['class' => 'row app-grid-wide align-items-end']) ?>
            <?= Html::hiddenInput('symbol', $stock->symbol) ?>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Timeframe</label>
                <?= Html::dropDownList('timeframe', $timeframe, $timeframes, ['class' => 'form-select form-select-sm']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Lookback (candle)</label>
                <?= Html::input('number', 'lookback', $lookbackDays, ['class' => 'form-control form-control-sm', 'min' => 5, 'max' => 500]) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Toleransi (%)</label>
                <?= Html::input('number', 'tolerance', round($tolerancePercent, 1), ['class' => 'form-control form-control-sm', 'min' => 0.1, 'max' => 20, 'step' => 0.1]) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Separasi min</label>
                <?= Html::input('number', 'minSeparation', $minSeparation, ['class' => 'form-control form-control-sm', 'min' => 2]) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Separasi maks</label>
                <?= Html::input('number', 'maxSeparation', $maxSeparation, ['class' => 'form-control form-control-sm', 'min' => 2]) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Neckline min (%)</label>
                <?= Html::input('number', 'necklineMinDepth', round($necklineMinDepth * 100, 1), ['class' => 'form-control form-control-sm', 'min' => 0, 'max' => 50, 'step' => 0.1]) ?>
            </div>

            <!-- Opsi Backtest & Learning -->
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2 text-primary">Histori Backtest</label>
                <?= Html::dropDownList('btLookback', $btLookback, [
                    150 => '150 Bar',
                    300 => '300 Bar (Standar)',
                    500 => '500 Bar (Optimal)',
                    1000 => '1000 Bar',
                ], ['class' => 'form-select form-select-sm border-primary']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2 text-primary">Mode Eksekusi</label>
                <?= Html::dropDownList('btMode', $btMode, [
                    'breakout' => '🚀 Breakout A+',
                    'all'      => '⚡ Semua Setup',
                    'early'    => '🎯 Rebound Lembah 2',
                ], ['class' => 'form-select form-select-sm border-primary fw-semibold']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2 text-primary">Target Profit Model</label>
                <?= Html::dropDownList('btTpModel', $btTpModel, \app\services\DoubleBottomBacktestService::getTpModels(), ['class' => 'form-select form-select-sm border-primary']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Mode Auto-Learning</label>
                <?= Html::dropDownList('learnMode', $learnMode, [
                    'quick' => 'Cepat (Tol × Mode × 6 TP)',
                    'deep'  => 'Mendalam (Multi-Horizon)',
                ], ['class' => 'form-select form-select-sm border-warning']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2 text-primary">Fee + Slip (%)</label>
                <div class="input-group input-group-sm">
                    <?= Html::input('number', 'btFee', $btFee, ['class' => 'form-control', 'step' => 0.05, 'placeholder' => 'Fee']) ?>
                    <span class="input-group-text">+</span>
                    <?= Html::input('number', 'btSlippage', $btSlippage, ['class' => 'form-control', 'step' => 0.05, 'placeholder' => 'Slip']) ?>
                </div>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2 text-primary" title="Minimum Rasio Risk to Reward">Min R:R &amp; Zone (%)</label>
                <div class="input-group input-group-sm">
                    <?= Html::input('number', 'btMinRr', $btMinRr, ['class' => 'form-control border-primary', 'step' => 0.1, 'min' => 0.5, 'max' => 5.0, 'title' => 'Minimum Rasio Risk to Reward']) ?>
                    <span class="input-group-text">/</span>
                    <?= Html::input('number', 'btMaxZone', $btMaxZone, ['class' => 'form-control border-primary', 'step' => 0.5, 'min' => 1.0, 'max' => 10.0, 'title' => 'Maksimal jarak harga beli di atas Neckline (%)']) ?>
                </div>
            </div>

            <div class="col-xl-5 col-12 d-flex flex-wrap gap-3 gap-md-4 pt-1 align-items-center">
                <div class="form-check form-switch mb-0">
                    <?= Html::checkbox('btTrendFilter', $btTrendFilter, [
                        'class' => 'form-check-input', 'id' => 'btTrendFilterCheck', 'value' => '1', 'uncheck' => '0',
                    ]) ?>
                    <label class="form-check-label" for="btTrendFilterCheck">Trend Guard</label>
                </div>
                <div class="form-check form-switch mb-0">
                    <?= Html::checkbox('btVolumeFilter', $btVolumeFilter, [
                        'class' => 'form-check-input', 'id' => 'btVolumeFilterCheck', 'value' => '1', 'uncheck' => '0',
                    ]) ?>
                    <label class="form-check-label" for="btVolumeFilterCheck">Volume Guard</label>
                </div>
                <div class="form-check form-switch mb-0">
                    <?= Html::checkbox('btTrailingSl', $btTrailingSl, [
                        'class' => 'form-check-input', 'id' => 'btTrailingSlCheck', 'value' => '1', 'uncheck' => '0',
                    ]) ?>
                    <label class="form-check-label" for="btTrailingSlCheck">Trailing BEP</label>
                </div>
            </div>

            <div class="col-xl-7 col-12 d-flex flex-wrap justify-content-xl-end gap-2 gap-md-3">
                <button type="button" id="btn-live-sync" class="btn btn-sm btn-outline-success fw-bold d-inline-flex align-items-center gap-1 shadow-sm px-3" data-symbol="<?= Html::encode($stock->symbol) ?>" title="Tarik data harga & volume terbaru dari Yahoo Finance">
                    <span id="btn-live-sync-icon"><?= \app\helpers\SvgHelper::icon('arrow-repeat') ?></span>
                    <span id="btn-live-sync-text">Get Live Data</span>
                </button>
                <?= Html::submitButton(\app\helpers\SvgHelper::icon('arrow-repeat') . ' Analisis', ['class' => 'btn btn-sm btn-primary shadow-sm px-4']) ?>
                <?= Html::submitButton(\app\helpers\SvgHelper::icon('graph-up-arrow') . ' Jalankan Backtest', [
                    'name' => 'backtest',
                    'value' => '1',
                    'class' => 'btn btn-sm btn-success fw-bold px-4 shadow-sm',
                ]) ?>
                <?= Html::submitButton(\app\helpers\SvgHelper::icon('cpu') . ' Auto Learning Setup Terbaik', [
                    'name' => 'learn',
                    'value' => '1',
                    'class' => 'btn btn-sm btn-warning text-dark fw-bold shadow-sm px-3',
                    'title' => 'Cari otomatis kombinasi Toleransi, Entry Mode, TP Model, dan Filter paling menguntungkan untuk saham & timeframe ini',
                ]) ?>
            </div>
        <?= Html::endForm() ?>
    </div>
</div>

<!-- Panel Double Bottom Adaptive Learning & Leaderboard -->
<?= $this->render('_learning_section', [
    'stock'              => $stock,
    'timeframe'          => $timeframe,
    'timeframes'         => $timeframes,
    'bestLearned'        => $bestLearned,
    'leaderboard'        => $leaderboard,
    'byTolerance'        => $byTolerance,
    'byTpModel'          => $byTpModel,
    'crossTfSummary'     => $crossTfSummary,
    'btLookback'         => $btLookback,
    'autoAppliedLearned' => $autoAppliedLearned,
    'tolerancePercent'   => $tolerancePercent,
]) ?>

<!-- Backtesting Results Section (Jika aktif) -->
<?php if ($runBacktest && !empty($backtestResult)): ?>
    <?= $this->render('_backtest_section', [
        'backtestResult'  => $backtestResult,
        'stock'           => $stock,
        'recordedProfile' => $recordedProfile,
    ]) ?>
<?php endif; ?>

<?php if ($pattern === null): ?>
    <div class="alert alert-info shadow-sm py-4 px-4 text-center mb-4">
        <?= \app\helpers\SvgHelper::icon('info-circle-fill', ['class' => 'display-6 d-block mb-2 text-info mx-auto']) ?>
        <h5 class="fw-bold text-dark">Pola Double Bottom Tidak Terdeteksi</h5>
        <p class="mb-0" style="color: #334155;">Tidak ada pola double bottom yang memenuhi toleransi untuk <?= Html::encode($stock->symbol) ?> dengan pengaturan di atas.</p>
    </div>
<?php else: ?>
    <?= $this->render('_pattern_details', ['pattern' => $pattern]) ?>
<?php endif; ?>

<!-- Chart Candlestick & Volume Profesional Dual-Grid -->
<div class="card mt-4 shadow-sm border-0">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0 fw-bold text-dark"><?= \app\helpers\SvgHelper::icon('graph-up', ['class' => 'text-primary me-1']) ?> Grafik Pola &amp; Konfirmasi Volume (<?= Html::encode($stock->symbol) ?>)</h5>
        <span class="app-micro-note">Candlestick + Volume Akumulasi Dual-Grid</span>
    </div>
    <div class="card-body p-3 p-md-4">
        <?php if (empty($candles)): ?>
            <p class="app-micro-note text-center py-4 mb-0">Data candle tidak tersedia.</p>
        <?php else: ?>
            <div id="<?= $chartId ?>" style="height: 520px; width: 100%;"></div>
            <div class="d-flex flex-wrap gap-3 gap-md-4 mt-3 pt-3 border-top app-micro-note">
                <span><span class="badge bg-info text-dark badge-readable">L1 / L2</span> Support Lembah W</span>
                <span><span class="badge bg-primary badge-readable">N</span> Neckline Resistance</span>
                <span><span class="badge bg-success badge-readable">TP1 / TP2</span> Target Keuntungan</span>
                <span><span class="badge bg-danger badge-readable">SL</span> Level Stop Loss</span>
                <span><span class="badge bg-secondary badge-readable">Vol Hijau/Merah</span> Akumulasi / Distribusi</span>
            </div>
            <?php
            $dates = array_column($candles, 'date');
            $ohlc = array_map(
                fn ($c) => [(float) $c['open'], (float) $c['close'], (float) $c['low'], (float) $c['high']],
                $candles
            );
            $volSeriesData = array_map(function ($c) {
                $isBull = (float) $c['close'] >= (float) $c['open'];
                return [
                    'value' => (int) $c['volume'],
                    'itemStyle' => ['color' => $isBull ? '#26a69a' : '#ef5350'],
                ];
            }, $candles);

            $markPoints = [];
            if ($pattern !== null) {
                foreach ([
                    ['low1_date', 'low1_price', 'L1'],
                    ['low2_date', 'low2_price', 'L2'],
                    ['neckline_date', 'neckline', 'N'],
                ] as [$dk, $pk, $label]) {
                    $idx = array_search($pattern[$dk] ?? null, $dates, true);
                    if ($idx !== false && $idx !== null) {
                        $markPoints[] = [
                            'name' => $label,
                            'coord' => [$dates[$idx], (float) $pattern[$pk]],
                            'value' => $label,
                            'itemStyle' => ['color' => $label === 'N' ? '#0d6efd' : '#0dcaf0'],
                        ];
                    }
                }
            }

            $markLines = [];
            if ($pattern !== null) {
                $levels = [
                    ['neckline', 'Neckline', '#0d6efd', 'solid'],
                    ['tp1_price', 'TP1 (50%)', '#20c997', 'dashed'],
                    ['target_price', 'TP2 (100%)', '#198754', 'solid'],
                    ['tp3_price', 'TP3 (1.618)', '#0f5132', 'dotted'],
                    ['stop_loss_tight', 'Tight SL', '#fd7e14', 'dashed'],
                    ['stop_loss_swing', 'Swing SL', '#dc3545', 'solid'],
                ];
                foreach ($levels as [$key, $label, $color, $type]) {
                    if (isset($pattern[$key])) {
                        $markLines[] = [
                            'name' => $label,
                            'yAxis' => (float) $pattern[$key],
                            'lineStyle' => ['color' => $color, 'type' => $type, 'width' => 1.5],
                            'label' => ['formatter' => $label . ': {c}', 'position' => 'end'],
                        ];
                    }
                }
            }

            $chartOption = [
                'tooltip' => [
                    'trigger' => 'axis',
                    'axisPointer' => ['type' => 'cross'],
                ],
                'axisPointer' => ['link' => [['xAxisIndex' => 'all']]],
                'grid' => [
                    ['left' => '50', 'right' => '50', 'top' => '30', 'height' => '56%'],
                    ['left' => '50', 'right' => '50', 'top' => '70%', 'height' => '18%'],
                ],
                'xAxis' => [
                    [
                        'type' => 'category',
                        'data' => $dates,
                        'scale' => true,
                        'boundaryGap' => false,
                        'axisLine' => ['onZero' => false],
                        'splitLine' => ['show' => false],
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
                    ],
                ],
                'yAxis' => [
                    ['scale' => true, 'splitArea' => ['show' => true]],
                    ['scale' => true, 'gridIndex' => 1, 'splitNumber' => 2, 'axisLabel' => ['show' => false], 'axisLine' => ['show' => false], 'axisTick' => ['show' => false], 'splitLine' => ['show' => false]],
                ],
                'dataZoom' => [
                    ['type' => 'inside', 'xAxisIndex' => [0, 1], 'start' => 20, 'end' => 100],
                    ['show' => true, 'xAxisIndex' => [0, 1], 'type' => 'slider', 'bottom' => '5', 'start' => 20, 'end' => 100],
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
                        'markPoint' => ['data' => $markPoints],
                        'markLine' => ['data' => $markLines, 'symbol' => 'none'],
                    ],
                    [
                        'name' => 'Volume',
                        'type' => 'bar',
                        'xAxisIndex' => 1,
                        'yAxisIndex' => 1,
                        'data' => $volSeriesData,
                    ],
                ],
            ];
            $this->registerJs(
                'var el = document.getElementById(' . json_encode($chartId) . ');'
                . 'if (el && window.echarts) { var ch = echarts.init(el); ch.setOption('
                . json_encode($chartOption) . '); window.addEventListener("resize", function(){ ch.resize(); }); }'
            );
            ?>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const btnSync = document.getElementById('btn-live-sync');
    if (!btnSync) return;

    btnSync.addEventListener('click', function () {
        const symbol = this.getAttribute('data-symbol');
        const iconSpan = document.getElementById('btn-live-sync-icon');
        const textSpan = document.getElementById('btn-live-sync-text');

        if (!confirm('Tarik live data terbaru untuk saham ' + symbol + ' dari Yahoo Finance sekarang?')) {
            return;
        }

        btnSync.disabled = true;
        btnSync.classList.remove('btn-success');
        btnSync.classList.add('btn-secondary');
        iconSpan.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';
        textSpan.textContent = 'Mengambil Data...';

        const syncUrl = '<?= Url::to(['/stock/live-sync']) ?>?symbol=' + encodeURIComponent(symbol) + '&format=json';

        fetch(syncUrl, {
            method: 'GET',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                textSpan.textContent = 'Berhasil Diperbarui!';
                btnSync.classList.remove('btn-secondary');
                btnSync.classList.add('btn-success');
                setTimeout(() => {
                    window.location.reload();
                }, 700);
            } else {
                alert('Gagal mengambil live data: ' + (data.message || 'Terjadi kesalahan sistem'));
                resetBtn();
            }
        })
        .catch(err => {
            console.error('Live sync error:', err);
            window.location.href = '<?= Url::to(['/stock/live-sync']) ?>?symbol=' + encodeURIComponent(symbol);
        });

        function resetBtn() {
            btnSync.disabled = false;
            btnSync.classList.remove('btn-secondary');
            btnSync.classList.add('btn-success');
            iconSpan.innerHTML = '<?= addslashes(\app\helpers\SvgHelper::icon('arrow-repeat')) ?>';
            textSpan.textContent = 'Get Live Data';
        }
    });
});
</script>
