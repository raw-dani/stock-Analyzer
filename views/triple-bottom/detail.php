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
/** @var int|null $maxSeparation */
/** @var float $necklineMinDepth */
/** @var string $patternType */
/** @var array $timeframes */
/** @var array $patternTypes */
/** @var array $filterParams */
/** @var array $candles */
/** @var bool|null $runBacktest */
/** @var array|null $backtestResult */

use app\assets\ChartAsset;
use app\services\TripleBottomBacktestService;
use app\services\TripleBottomService;
use yii\bootstrap5\Html;
use yii\helpers\Url;

ChartAsset::register($this);

$patternType = $patternType ?? ($pattern['pattern_type'] ?? TripleBottomService::PATTERN_ALL);
$patternTypes = $patternTypes ?? TripleBottomService::getPatternTypes();
$isIhs = ($pattern['pattern_type'] ?? '') === TripleBottomService::PATTERN_INVERSE_HS;
$isShakeout = ($pattern['pattern_type'] ?? '') === TripleBottomService::PATTERN_SHAKEOUT_LOW || !empty($pattern['is_shakeout_low']);
$patternTitle = $isIhs ? 'Inverted Head & Shoulders' : ($isShakeout ? 'Triple Bottom (Shakeout Low)' : 'Triple Bottom');
$this->title = $patternTitle . ' - ' . $stock->symbol;
$this->params['breadcrumbs'][] = ['label' => 'Reversal Scanner', 'url' => array_merge(['triple-bottom/index'], $filterParams)];
$this->params['breadcrumbs'][] = $stock->symbol;
$lookbackDays = $lookbackDays ?? $lookback;
$tolerancePercent = $tolerancePercent ?? round($tolerance * 100, 1);
$chartId = 'tb-chart';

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
$btMaxZone = (float) ($btMaxZone ?? Yii::$app->request->get('btMaxZone', 3.0));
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
                        <?php if ($isIhs): ?>
                            <span class="badge text-white badge-readable" style="background-color: #6f42c1;"><?= \app\helpers\SvgHelper::icon('person-arms-up') ?> Inverted Head &amp; Shoulders</span>
                        <?php elseif ($isShakeout): ?>
                            <span class="badge bg-secondary text-white badge-readable"><?= \app\helpers\SvgHelper::icon('lightning-charge') ?> Triple Bottom (Shakeout Low)</span>
                        <?php else: ?>
                            <span class="badge bg-primary badge-readable"><?= \app\helpers\SvgHelper::icon('triangle-half') ?> Triple Bottom</span>
                        <?php endif; ?>
                        <?php if (!empty($pattern['trade_action'])): ?>
                            <span class="badge bg-<?= !empty($pattern['breakout']) ? 'success' : 'secondary' ?> badge-readable">
                                <?= Html::encode($pattern['trade_action']) ?>
                            </span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="d-flex gap-2 gap-md-3 align-items-center flex-wrap">
                <div class="btn-group shadow-sm" role="group" aria-label="Timeframe Switcher">
                    <?php foreach ([TripleBottomService::TIMEFRAME_1D => '1D', TripleBottomService::TIMEFRAME_4H => '4H', TripleBottomService::TIMEFRAME_2H => '2H', TripleBottomService::TIMEFRAME_1H => '1H'] as $tfVal => $tfLabel): ?>
                        <?= Html::a(
                            Html::encode($tfLabel),
                            ['triple-bottom/detail', 'symbol' => $stock->symbol, 'timeframe' => $tfVal],
                            ['class' => 'btn btn-sm px-3 ' . ((int)$timeframe === $tfVal ? 'btn-primary active fw-bold' : 'btn-outline-secondary bg-white text-dark')]
                        ) ?>
                    <?php endforeach; ?>
                </div>
                <a href="<?= Url::to(array_merge(['triple-bottom/detail', 'symbol' => $stock->symbol, 'backtest' => 1], $filterParams)) ?>" class="btn btn-sm px-3 <?= $runBacktest ? 'btn-success fw-bold shadow-sm' : 'btn-outline-primary shadow-sm' ?> d-inline-flex align-items-center gap-1">
                    <?= \app\helpers\SvgHelper::icon('graph-up-arrow') ?>
                    <span><?= $runBacktest ? 'Mode Backtest Aktif' : 'Uji Backtest' ?></span>
                </a>
                <?= Html::a(\app\helpers\SvgHelper::icon('arrow-left') . ' Kembali ke Scanner', array_merge(['triple-bottom/index'], $filterParams), ['class' => 'btn btn-sm btn-outline-secondary px-3']) ?>
                <?= \app\widgets\BlogQuickPostWidget::widget([
                    'symbol' => $stock->symbol,
                    'stockName' => $stock->name,
                    'timeFrame' => ($timeframe === 24 || $timeframe === 0 ? '1D' : "{$timeframe}H"),
                    'strategyName' => 'triple-bottom',
                    'category' => 'Triple Bottom',
                    'analysisDate' => date('Y-m-d'),
                    'targetElementId' => 'tb-chart',
                    'metrics' => [
                        'current_price' => $pattern['current_price'] ?? null,
                        'neckline' => $pattern['neckline'] ?? null,
                        'bottom1' => $pattern['low1_price'] ?? null,
                        'bottom2' => $pattern['low2_price'] ?? null,
                        'bottom3' => $pattern['low3_price'] ?? null,
                        'target_1' => $pattern['tp1_price'] ?? null,
                        'target_2' => $pattern['tp2_price'] ?? ($pattern['target_price'] ?? null),
                        'stop_loss' => $pattern['stop_loss_tight'] ?? ($pattern['stop_loss'] ?? null),
                        'pattern_type' => $patternTitle,
                        'trade_status' => $pattern['trade_status'] ?? null,
                        'rvol' => $pattern['rvol'] ?? null,
                    ],
                    'buttonClass' => 'btn btn-outline-warning text-dark btn-sm shadow-sm fw-bold px-3',
                ]) ?>
            </div>
        </div>
    </div>
</div>

<!-- Form Parameter Deteksi Pola & Pengujian Learning -->
<div class="card mb-4 shadow-sm border-0" id="backtest-form-box">
    <div class="card-header app-card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <strong class="text-dark" style="font-size: 0.92rem;">
                <?= \app\helpers\SvgHelper::icon('sliders', ['class' => 'text-primary me-1']) ?> Parameter Deteksi Pola <?= Html::encode($patternTitle) ?> &amp; Pengujian Historis
            </strong>
            <?php if ($autoAppliedLearned && $bestLearned !== null): ?>
                <span class="badge bg-success-subtle text-success border border-success badge-readable">
                    ✨ Setup Optimal Terpelajari Diterapkan: Tol ±<?= number_format((float) $bestLearned->tolerance_pct, 1) ?>% &bull; <?= Html::encode(TripleBottomBacktestService::getTpLabel((string) $bestLearned->tp_model)) ?> &bull; Kepastian <?= number_format((float) $bestLearned->certainty_score, 0) ?>%
                </span>
                <?= Html::a(
                    'Reset ke Default (Tol 3.0% • Measured Move)',
                    ['triple-bottom/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'useDefault' => 1],
                    ['class' => 'fw-semibold text-decoration-underline', 'style' => 'font-size: 0.82rem; color: #334155;']
                ) ?>
            <?php endif; ?>
        </div>
        <span class="badge bg-light text-dark border badge-readable">Saham: <?= Html::encode($stock->symbol) ?></span>
    </div>
    <div class="card-body p-3 p-md-4">
        <?= Html::beginForm(['triple-bottom/detail'], 'get', ['class' => 'row app-grid-wide align-items-end']) ?>
            <?= Html::hiddenInput('symbol', $stock->symbol) ?>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Timeframe</label>
                <?= Html::dropDownList('timeframe', $timeframe, $timeframes, ['class' => 'form-select form-select-sm']) ?>
            </div>
            <div class="col-xl-4 col-md-4 col-6">
                <label class="form-label mb-2">Tipe Pola Dicari</label>
                <?= Html::dropDownList('patternType', $patternType, $patternTypes, ['class' => 'form-select form-select-sm']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Lookback (candle)</label>
                <?= Html::input('number', 'lookback', $lookbackDays, ['class' => 'form-control form-control-sm', 'min' => 15, 'max' => 500]) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Toleransi (%)</label>
                <?= Html::input('number', 'tolerance', round($tolerancePercent, 1), ['class' => 'form-control form-control-sm', 'min' => 0.1, 'max' => 20, 'step' => 0.1]) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Sep. Min / Neckline (%)</label>
                <div class="input-group input-group-sm">
                    <?= Html::input('number', 'minSeparation', $minSeparation, ['class' => 'form-control', 'min' => 2, 'title' => 'Separasi minimum']) ?>
                    <span class="input-group-text">/</span>
                    <?= Html::input('number', 'necklineMinDepth', round($necklineMinDepth * 100, 1), ['class' => 'form-control', 'min' => 0, 'max' => 50, 'step' => 0.1, 'title' => 'Neckline Min Depth (%)']) ?>
                </div>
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
                    'early'    => '🎯 Bottom 3 Bounce',
                ], ['class' => 'form-select form-select-sm border-primary fw-semibold']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2 text-primary">Target Profit Model</label>
                <?= Html::dropDownList('btTpModel', $btTpModel, TripleBottomBacktestService::getTpModels(), ['class' => 'form-select form-select-sm border-primary']) ?>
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
                        'class' => 'form-check-input', 'id' => 'tbTrendFilterCheck', 'value' => '1', 'uncheck' => '0',
                    ]) ?>
                    <label class="form-check-label" for="tbTrendFilterCheck">Bull Trap Guard</label>
                </div>
                <div class="form-check form-switch mb-0">
                    <?= Html::checkbox('btVolumeFilter', $btVolumeFilter, [
                        'class' => 'form-check-input', 'id' => 'tbVolumeFilterCheck', 'value' => '1', 'uncheck' => '0',
                    ]) ?>
                    <label class="form-check-label" for="tbVolumeFilterCheck">Volume Guard</label>
                </div>
                <div class="form-check form-switch mb-0">
                    <?= Html::checkbox('btTrailingSl', $btTrailingSl, [
                        'class' => 'form-check-input', 'id' => 'tbTrailingSlCheck', 'value' => '1', 'uncheck' => '0',
                    ]) ?>
                    <label class="form-check-label" for="tbTrailingSlCheck">Trailing BEP</label>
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

<!-- Panel Triple Bottom / IHS Adaptive Learning & Leaderboard -->
<?= $this->render('_learning_section', [
    'stock'              => $stock,
    'timeframe'          => $timeframe,
    'patternType'        => $patternType,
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
        <h5 class="fw-bold text-dark">Pola Reversal Tidak Terdeteksi</h5>
        <p class="mb-0" style="color: #334155;">Tidak ditemukan pola Triple Bottom atau Inverted Head &amp; Shoulders yang memenuhi syarat untuk <?= Html::encode($stock->symbol) ?> dengan parameter saat ini.</p>
    </div>
<?php else: ?>
    <?= $this->render('_pattern_details', ['pattern' => $pattern]) ?>
<?php endif; ?>

<!-- Chart Candlestick & Volume dengan Mark Points, Neckline & Targets -->
<div class="card mt-4 shadow-sm border-0">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0 fw-bold text-dark"><?= \app\helpers\SvgHelper::icon('graph-up', ['class' => 'text-primary me-1']) ?> Grafik Pola <?= Html::encode($patternTitle) ?> &amp; Volume (<?= Html::encode($stock->symbol) ?>)</h5>
        <span class="app-micro-note">Candlestick + Volume Akumulasi Dual-Grid</span>
    </div>
    <div class="card-body p-3 p-md-4">
        <?php if (empty($candles)): ?>
            <p class="app-micro-note text-center py-4 mb-0">Data candle tidak tersedia.</p>
        <?php else: ?>
            <div id="<?= $chartId ?>" style="height: 540px; width: 100%;"></div>
            <div class="d-flex flex-wrap gap-3 gap-md-4 mt-3 pt-3 border-top app-micro-note">
                <?php if ($isIhs): ?>
                    <span><span class="badge bg-info text-dark badge-readable">Bahu Kiri / Kanan</span> Titik Support Bahu</span>
                    <span><span class="badge text-white badge-readable" style="background-color: #6f42c1;">Kepala (Head)</span> Lembah Terendah</span>
                <?php else: ?>
                    <span><span class="badge bg-info text-dark badge-readable">L1 / L2 / L3</span> 3 Titik Lembah Support</span>
                <?php endif; ?>
                <span><span class="badge bg-primary badge-readable">Neckline</span> Garis Resistance Konfirmasi</span>
                <span><span class="badge bg-success badge-readable">TP1 / TP2 / TP3</span> Target Penjualan <?= !empty($pattern['tp_calibrated']) ? '(Kalibrasi MFE)' : '' ?></span>
                <span><span class="badge bg-danger badge-readable">SL</span> Batas Kerugian (Stop Loss)</span>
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
                $pointDefs = $isIhs ? [
                    ['low1_date', 'low1_price', 'Bahu Kiri (LS)'],
                    ['low2_date', 'low2_price', 'Kepala (Head)'],
                    ['low3_date', 'low3_price', 'Bahu Kanan (RS)'],
                    ['peak1_date', 'peak1_price', 'Neckline Peak 1'],
                    ['peak2_date', 'peak2_price', 'Neckline Peak 2'],
                ] : [
                    ['low1_date', 'low1_price', 'L1 (Bottom 1)'],
                    ['low2_date', 'low2_price', 'L2 (Bottom 2)'],
                    ['low3_date', 'low3_price', 'L3 (Bottom 3)'],
                    ['peak1_date', 'peak1_price', 'Peak 1'],
                    ['peak2_date', 'peak2_price', 'Peak 2'],
                ];

                foreach ($pointDefs as [$dk, $pk, $label]) {
                    $idx = array_search($pattern[$dk] ?? null, $dates, true);
                    if ($idx !== false && $idx !== null) {
                        $isPeak = str_contains($label, 'Peak');
                        $isHead = str_contains($label, 'Head');
                        $markPoints[] = [
                            'name' => $label,
                            'coord' => [$dates[$idx], (float) $pattern[$pk]],
                            'value' => $label,
                            'itemStyle' => ['color' => $isPeak ? '#0d6efd' : ($isHead ? '#6f42c1' : '#0dcaf0')],
                        ];
                    }
                }
            }

            $markLines = [];
            if ($pattern !== null) {
                $isCal = !empty($pattern['tp_calibrated']);
                $levels = [
                    ['neckline', 'Neckline', '#0d6efd', 'solid'],
                    ['tp1_price', $isCal ? 'TP1 (Kalibrasi)' : 'TP1 (50%)', '#20c997', 'dashed'],
                    ['tp2_price', $isCal ? 'TP2 (Kalibrasi)' : 'TP2 (100%)', '#198754', 'solid'],
                    ['tp3_price', $isCal ? 'TP3 (Runner)' : 'TP3 (161.8%)', '#0f5132', 'dotted'],
                    ['stop_loss_tight', 'Tight SL', '#fd7e14', 'dashed'],
                    ['stop_loss', $isIhs ? 'Right Shoulder SL' : 'Swing SL', '#dc3545', 'solid'],
                ];
                if ($isIhs && isset($pattern['stop_loss_head'])) {
                    $levels[] = ['stop_loss_head', 'Head SL', '#6c757d', 'dotted'];
                }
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
                    ['type' => 'inside', 'xAxisIndex' => [0, 1], 'start' => 10, 'end' => 100],
                    ['show' => true, 'xAxisIndex' => [0, 1], 'type' => 'slider', 'bottom' => '5', 'start' => 10, 'end' => 100],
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
