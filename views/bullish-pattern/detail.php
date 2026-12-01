<?php

/** @var yii\web\View $this */
/** @var \app\models\Stock $stock */
/** @var array|null $pattern */
/** @var int $timeframe */
/** @var int $lookback */
/** @var int $lookbackDays */
/** @var string $patternType */
/** @var array $timeframes */
/** @var array $patternTypes */
/** @var array $filterParams */
/** @var array $candles */
/** @var bool|null $runBacktest */
/** @var array|null $backtestResult */

use app\assets\ChartAsset;
use app\services\BullishPatternBacktestService;
use app\services\BullishPatternService;
use yii\bootstrap5\Html;
use yii\helpers\Url;

ChartAsset::register($this);

$patternType = $patternType ?? ($pattern['pattern_type'] ?? BullishPatternService::PATTERN_ALL);
$patternTypes = $patternTypes ?? BullishPatternService::getPatternTypes();
$lookbackDays = $lookbackDays ?? $lookback;

$badge = null;
if ($pattern !== null) {
    $badge = BullishPatternService::getPatternBadge($pattern['pattern_type'] ?? '');
    $patternTitle = $pattern['pattern_name'] ?? 'Bullish Continuation Pattern';
} else {
    $patternTitle = 'Analisis Pola Bullish';
}

$this->title = $patternTitle . ' - ' . $stock->symbol;
$this->params['breadcrumbs'][] = ['label' => 'Bullish Breakout Patterns', 'url' => array_merge(['bullish-pattern/index'], $filterParams)];
$this->params['breadcrumbs'][] = $stock->symbol;
$chartId = 'bullish-pattern-chart';

$runBacktest = $runBacktest ?? false;
$btLookback = (int) ($btLookback ?? Yii::$app->request->get('btLookback', 300));
$btPatternType = (string) ($btPatternType ?? Yii::$app->request->get('btPatternType', $patternType));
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
$byPattern = $byPattern ?? [];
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
                    <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($stock->exchange ?? 'US') ?></span>
                    <span class="badge bg-info text-dark badge-readable">TF: <?= Html::encode($timeframes[$timeframe] ?? "{$timeframe}H") ?></span>
                    <?php if ($pattern !== null && $badge): ?>
                        <span class="badge <?= Html::encode($badge['class'] ?? 'text-white') ?> badge-readable" style="background-color: <?= Html::encode($badge['color'] ?? '#0d6efd') ?>;">
                            <?= \app\helpers\SvgHelper::icon(str_replace('bi-', '', $badge['icon'] ?? 'graph-up')) ?> <?= Html::encode($badge['label'] ?? 'Bullish') ?>
                        </span>
                        <?php if (!empty($pattern['breakout'])): ?>
                            <span class="badge bg-success badge-readable"><?= \app\helpers\SvgHelper::icon('lightning-charge-fill') ?> Breakout Aktif</span>
                        <?php else: ?>
                            <span class="badge bg-warning text-dark badge-readable"><?= \app\helpers\SvgHelper::icon('hourglass-split') ?> Setup Konsolidasi</span>
                        <?php endif; ?>

                        <?php if (!empty($pattern['bull_trap_detected'])): ?>
                            <span class="badge bg-danger badge-readable animate__animated animate__flash"><?= \app\helpers\SvgHelper::icon('exclamation-triangle-fill') ?> Bull Trap Alert</span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 gap-md-3 flex-wrap">
                <div class="btn-group shadow-sm" role="group" aria-label="Timeframe Switcher">
                    <?php foreach ([BullishPatternService::TIMEFRAME_1D => '1D', BullishPatternService::TIMEFRAME_4H => '4H', BullishPatternService::TIMEFRAME_2H => '2H', BullishPatternService::TIMEFRAME_1H => '1H'] as $tfVal => $tfLabel): ?>
                        <?= Html::a(
                            Html::encode($tfLabel),
                            ['bullish-pattern/detail', 'symbol' => $stock->symbol, 'timeframe' => $tfVal],
                            ['class' => 'btn btn-sm px-3 ' . ((int)$timeframe === $tfVal ? 'btn-primary active fw-bold' : 'btn-outline-secondary bg-white text-dark')]
                        ) ?>
                    <?php endforeach; ?>
                </div>
                <a href="<?= Url::to(array_merge(['bullish-pattern/detail', 'symbol' => $stock->symbol, 'backtest' => 1], $filterParams)) ?>" class="btn btn-sm px-3 <?= $runBacktest ? 'btn-success fw-bold shadow-sm' : 'btn-outline-primary shadow-sm' ?> d-inline-flex align-items-center gap-1">
                    <?= \app\helpers\SvgHelper::icon('graph-up-arrow') ?>
                    <span><?= $runBacktest ? 'Mode Backtest Aktif' : 'Uji Backtest' ?></span>
                </a>
                <?= Html::a(\app\helpers\SvgHelper::icon('arrow-left') . ' Kembali ke Scanner', array_merge(['bullish-pattern/index'], $filterParams), ['class' => 'btn btn-sm btn-outline-secondary px-3']) ?>
                <?= \app\widgets\BlogQuickPostWidget::widget([
                    'symbol' => $stock->symbol,
                    'stockName' => $stock->name,
                    'timeFrame' => ($timeframe === 24 || $timeframe === 0 ? '1D' : "{$timeframe}H"),
                    'strategyName' => 'bullish-pattern',
                    'category' => 'Bullish Pattern',
                    'analysisDate' => date('Y-m-d'),
                    'targetElementId' => $chartId,
                    'metrics' => [
                        'pattern_name' => $pattern['pattern_name'] ?? 'Bullish Pattern',
                        'breakout' => !empty($pattern['breakout']),
                        'current_price' => $pattern['current_price'] ?? null,
                        'resistance' => $pattern['resistance_line'] ?? null,
                        'support' => $pattern['support_base'] ?? null,
                        'target_1' => $pattern['tp1_price'] ?? null,
                        'target_2' => $pattern['tp2_price'] ?? null,
                        'stop_loss' => $pattern['stop_loss_swing'] ?? ($pattern['stop_loss_tight'] ?? null),
                        'confidence' => $pattern['confidence'] ?? null,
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
                <?= \app\helpers\SvgHelper::icon('sliders', ['class' => 'text-primary me-1']) ?> Parameter Deteksi Pola Bullish &amp; Pengujian Historis
            </strong>
            <?php if ($autoAppliedLearned && $bestLearned !== null): ?>
                <?php $bestPatLbl = $bestLearned->pattern_type === BullishPatternService::PATTERN_ALL ? 'Semua Pola' : (BullishPatternService::getPatternBadge((string) $bestLearned->pattern_type)['label'] ?? $bestLearned->pattern_type); ?>
                <span class="badge bg-success-subtle text-success border border-success badge-readable">
                    ✨ Setup Optimal Terpelajari Diterapkan: <?= Html::encode($bestPatLbl) ?> &bull; <?= Html::encode(BullishPatternBacktestService::getTpLabel((string) $bestLearned->tp_model)) ?> &bull; Kepastian <?= number_format((float) $bestLearned->certainty_score, 0) ?>%
                </span>
                <?= Html::a(
                    'Reset ke Default (Semua Pola • Measured Move)',
                    ['bullish-pattern/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'useDefault' => 1],
                    ['class' => 'fw-semibold text-decoration-underline', 'style' => 'font-size: 0.82rem; color: #334155;']
                ) ?>
            <?php endif; ?>
        </div>
        <span class="badge bg-light text-dark border badge-readable">Saham: <?= Html::encode($stock->symbol) ?></span>
    </div>
    <div class="card-body p-3 p-md-4">
        <?= Html::beginForm(['bullish-pattern/detail'], 'get', ['class' => 'row app-grid-wide align-items-end']) ?>
            <?= Html::hiddenInput('symbol', $stock->symbol) ?>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Timeframe Analisis</label>
                <?= Html::dropDownList('timeframe', $timeframe, $timeframes, ['class' => 'form-select form-select-sm']) ?>
            </div>
            <div class="col-xl-4 col-md-4 col-6">
                <label class="form-label mb-2">Fokus Pola Dicari</label>
                <?= Html::dropDownList('patternType', $patternType, $patternTypes, ['class' => 'form-select form-select-sm']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Lookback (Bars)</label>
                <?= Html::input('number', 'lookback', $lookbackDays, ['class' => 'form-control form-control-sm', 'min' => 15, 'max' => 500]) ?>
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
                    'early'    => '🎯 Bounce / Shakeout',
                ], ['class' => 'form-select form-select-sm border-primary fw-semibold']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2 text-primary">Target Profit Model</label>
                <?= Html::dropDownList('btTpModel', $btTpModel, BullishPatternBacktestService::getTpModels(), ['class' => 'form-select form-select-sm border-primary']) ?>
            </div>

            <div class="col-xl-3 col-md-4 col-6">
                <label class="form-label mb-2">Mode Auto-Learning</label>
                <?= Html::dropDownList('learnMode', $learnMode, [
                    'quick' => 'Cepat (4 Fokus × Mode × 6 TP)',
                    'deep'  => 'Mendalam (6 Fokus + Multi-Horizon)',
                ], ['class' => 'form-select form-select-sm border-warning']) ?>
            </div>
            <div class="col-xl-3 col-md-4 col-6">
                <label class="form-label mb-2 text-primary">Fee + Slip (%)</label>
                <div class="input-group input-group-sm">
                    <?= Html::input('number', 'btFee', $btFee, ['class' => 'form-control', 'step' => 0.05, 'placeholder' => 'Fee']) ?>
                    <span class="input-group-text">+</span>
                    <?= Html::input('number', 'btSlippage', $btSlippage, ['class' => 'form-control', 'step' => 0.05, 'placeholder' => 'Slip']) ?>
                </div>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2 text-primary" title="Minimum Rasio Risk to Reward">Min R:R</label>
                <?= Html::input('number', 'btMinRr', $btMinRr, ['class' => 'form-control form-control-sm border-primary', 'step' => 0.1, 'min' => 0.5, 'max' => 5.0]) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2 text-primary" title="Maksimal jarak harga beli di atas Resistance">Zone (%)</label>
                <?= Html::input('number', 'btMaxZone', $btMaxZone, ['class' => 'form-control form-control-sm border-primary', 'step' => 0.5, 'min' => 1.0, 'max' => 10.0]) ?>
            </div>

            <div class="col-xl-6 col-12 d-flex flex-wrap gap-3 gap-md-4 pt-1 align-items-center">
                <div class="form-check form-switch mb-0">
                    <?= Html::checkbox('btTrendFilter', $btTrendFilter, [
                        'class' => 'form-check-input', 'id' => 'bpTrendFilterCheck', 'value' => '1', 'uncheck' => '0',
                    ]) ?>
                    <label class="form-check-label" for="bpTrendFilterCheck">Bull Trap &amp; Trend Guard</label>
                </div>
                <div class="form-check form-switch mb-0">
                    <?= Html::checkbox('btVolumeFilter', $btVolumeFilter, [
                        'class' => 'form-check-input', 'id' => 'bpVolumeFilterCheck', 'value' => '1', 'uncheck' => '0',
                    ]) ?>
                    <label class="form-check-label" for="bpVolumeFilterCheck">Volume Guard</label>
                </div>
                <div class="form-check form-switch mb-0">
                    <?= Html::checkbox('btTrailingSl', $btTrailingSl, [
                        'class' => 'form-check-input', 'id' => 'bpTrailingSlCheck', 'value' => '1', 'uncheck' => '0',
                    ]) ?>
                    <label class="form-check-label" for="bpTrailingSlCheck">Trailing BEP</label>
                </div>
            </div>

            <div class="col-xl-6 col-12 d-flex flex-wrap justify-content-xl-end gap-2 gap-md-3">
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
                    'title' => 'Cari otomatis kombinasi Fokus Pola, Entry Mode, TP Model, dan Filter paling menguntungkan untuk saham & timeframe ini',
                ]) ?>
            </div>
        <?= Html::endForm() ?>
    </div>
</div>

<!-- Panel Bullish Pattern Adaptive Learning & Leaderboard -->
<?= $this->render('_learning_section', [
    'stock'              => $stock,
    'timeframe'          => $timeframe,
    'patternType'        => $patternType,
    'timeframes'         => $timeframes,
    'bestLearned'        => $bestLearned,
    'leaderboard'        => $leaderboard,
    'byPattern'          => $byPattern,
    'byTpModel'          => $byTpModel,
    'crossTfSummary'     => $crossTfSummary,
    'btLookback'         => $btLookback,
    'autoAppliedLearned' => $autoAppliedLearned,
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
    <div class="alert alert-info shadow-sm p-4 border-0 mb-4">
        <div class="d-flex align-items-start gap-3 mb-2">
            <?= \app\helpers\SvgHelper::icon('info-circle-fill', ['class' => 'fs-3 text-info flex-shrink-0']) ?>
            <div>
                <h5 class="mb-1 fw-bold text-dark">Pola Bullish Tidak Terdeteksi</h5>
                <p class="mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.55;">
                    Tidak ditemukan pola kelanjutan/breakout (Cup and Handle, Rectangle, Pennant, Flag, atau Ascending Triangle) yang memenuhi kriteria untuk <strong><?= Html::encode($stock->symbol) ?></strong> dengan parameter saat ini.
                </p>
            </div>
        </div>
        <div class="mt-3 ps-4">
            <p class="app-micro-note fw-semibold mb-2">Tips untuk menemukan pola:</p>
            <ul class="mb-3" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                <li>Ubah <strong>Fokus Pola Dicari</strong> menjadi <em>Semua 5 Pola Bullish</em>.</li>
                <li>Sesuaikan <strong>Lookback</strong> (misal 60, 90, atau 120 hari) untuk menyesuaikan rentang formasi.</li>
                <li>Ubah <strong>Timeframe</strong> ke 1 Jam atau 4 Jam jika data intraday tersedia.</li>
            </ul>
            <?= Html::a(\app\helpers\SvgHelper::icon('search') . ' Reset ke Semua Pola &amp; Lookback 90', ['bullish-pattern/detail', 'symbol' => $stock->symbol, 'timeframe' => BullishPatternService::DEFAULT_TIMEFRAME, 'lookback' => 90, 'patternType' => BullishPatternService::PATTERN_ALL, 'useDefault' => 1], ['class' => 'btn btn-sm btn-outline-primary px-3']) ?>
        </div>
    </div>
<?php else: ?>
    <?= $this->render('_pattern_details', ['pattern' => $pattern]) ?>
<?php endif; ?>

<!-- Chart Candlestick & Volume dengan Mark Points, Resistance & Targets -->
<div class="card mt-4 shadow-sm border-0">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="mb-1 fw-bold text-dark">
                <?= \app\helpers\SvgHelper::icon('graph-up', ['class' => 'text-primary me-1']) ?> Grafik Pola <?= Html::encode($patternTitle) ?> &amp; Volume
            </h5>
            <div class="app-micro-note"><?= Html::encode($stock->symbol) ?> &mdash; Candlestick Dual-Grid dengan Level Beli, Target Jual &amp; Stop Loss</div>
        </div>
        <div>
            <span class="badge bg-light text-dark border badge-readable app-num">Candles: <?= count($candles) ?></span>
        </div>
    </div>
    <div class="card-body p-3 p-md-4">
        <?php if (empty($candles)): ?>
            <p class="app-micro-note text-center py-4 mb-0">Data candle tidak tersedia untuk saham ini.</p>
        <?php else: ?>
            <div id="<?= $chartId ?>" style="height: 560px; width: 100%;"></div>

            <!-- Petunjuk Garis Level & Titik Penanda -->
            <div class="d-flex flex-wrap align-items-center gap-3 gap-md-4 mt-3 pt-3 border-top app-micro-note">
                <span class="fw-bold text-dark">Legenda Level:</span>
                <span><span class="badge bg-primary badge-readable" title="Level penembusan konfirmasi pola"><?= \app\helpers\SvgHelper::icon('dash-lg') ?> Resistance Breakout</span></span>
                <span><span class="badge bg-info text-dark badge-readable" title="Area ideal beli 0 - 3% dari resistance"><?= \app\helpers\SvgHelper::icon('dot') ?> Golden Zone (+3%)</span></span>
                <span><span class="badge bg-secondary badge-readable" title="Level lantai konsolidasi support"><?= \app\helpers\SvgHelper::icon('dash') ?> Support Base</span></span>
                <span><span class="badge bg-success badge-readable"><?= \app\helpers\SvgHelper::icon('dash') ?> TP1 <?= !empty($pattern['tp_calibrated']) ? '(Kalibrasi)' : '(50%)' ?></span></span>
                <span><span class="badge bg-success badge-readable" style="background-color: #198754 !important;"><?= \app\helpers\SvgHelper::icon('dash-lg') ?> TP2 <?= !empty($pattern['tp_calibrated']) ? '(Kalibrasi)' : '(100% Target)' ?></span></span>
                <span><span class="badge text-white badge-readable" style="background-color: #0f5132 !important;"><?= \app\helpers\SvgHelper::icon('dot') ?> TP3 <?= !empty($pattern['tp_calibrated']) ? '(Runner)' : '(161.8% Fib)' ?></span></span>
                <span><span class="badge bg-warning text-dark badge-readable" title="Stop Loss ketat di bawah resistance / handle"><?= \app\helpers\SvgHelper::icon('dash') ?> SL Ketat (Tight)</span></span>
                <span><span class="badge bg-danger badge-readable" title="Stop Loss swing di bawah lantai pola (invalidation)"><?= \app\helpers\SvgHelper::icon('dash-lg') ?> SL Swing (Support)</span></span>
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
                $pType = $pattern['pattern_type'] ?? '';
                $pointDefs = [];

                if ($pType === BullishPatternService::PATTERN_CUP_AND_HANDLE) {
                    $pointDefs = [
                        ['left_rim_date', 'left_rim_price', 'Puncak Kiri (Left Rim)', '#0d6efd'],
                        ['cup_low_date', 'cup_low_price', 'Dasar Mangkok (Cup Low)', '#6f42c1'],
                        ['right_rim_date', 'right_rim_price', 'Puncak Kanan (Right Rim)', '#0d6efd'],
                        ['handle_low_date', 'handle_low_price', 'Lembah Gagang (Handle Low)', '#fd7e14'],
                    ];
                } elseif ($pType === BullishPatternService::PATTERN_BULLISH_FLAG || $pType === BullishPatternService::PATTERN_BULLISH_PENNANT) {
                    $pointDefs = [
                        ['pole_start_date', 'pole_start_price', 'Awal Tiang (Pole Base)', '#20c997'],
                        ['pole_peak_date', 'pole_peak_price', 'Puncak Tiang (Pole Peak)', '#0d6efd'],
                    ];
                } elseif ($pType === BullishPatternService::PATTERN_ASCENDING_TRIANGLE) {
                    $pointDefs = [
                        ['high1_date', 'ceiling_price', 'Atap 1 (Ceiling High)', '#0d6efd'],
                        ['high2_date', 'ceiling_price', 'Atap 2 (Ceiling High)', '#0d6efd'],
                        ['low_start_date', 'low_start_price', 'Support Awal (Low 1)', '#6c757d'],
                        ['low_recent_date', 'low_recent_price', 'Support Naik (Higher Low)', '#20c997'],
                    ];
                }

                foreach ($pointDefs as [$dk, $pk, $label, $color]) {
                    if (!empty($pattern[$dk]) && isset($pattern[$pk])) {
                        $idx = array_search($pattern[$dk], $dates, true);
                        if ($idx !== false) {
                            $markPoints[] = [
                                'name' => $label,
                                'coord' => [$dates[$idx], (float) $pattern[$pk]],
                                'value' => $label,
                                'itemStyle' => ['color' => $color],
                            ];
                        }
                    }
                }
            }

            $markLines = [];
            if ($pattern !== null) {
                $isCal = !empty($pattern['tp_calibrated']);
                $levels = [
                    ['resistance_line', 'Resistance Breakout', '#0d6efd', 'solid', 2],
                    ['entry_zone_max', 'Golden Zone (+3%)', '#0dcaf0', 'dotted', 1.5],
                    ['support_base', 'Support Base', '#6c757d', 'dashed', 1.5],
                    ['tp1_price', $isCal ? 'TP1 (Kalibrasi)' : 'TP1 (50%)', '#20c997', 'dashed', 1.5],
                    ['tp2_price', $isCal ? 'TP2 (Kalibrasi)' : 'TP2 (100% Target)', '#198754', 'solid', 2],
                    ['tp3_price', $isCal ? 'TP3 (Runner)' : 'TP3 (161.8% Fib)', '#0f5132', 'dotted', 1.5],
                    ['stop_loss_tight', 'SL Ketat (Tight)', '#fd7e14', 'dashed', 1.5],
                    ['stop_loss_swing', 'SL Swing (Support)', '#dc3545', 'solid', 1.5],
                ];

                foreach ($levels as [$key, $label, $color, $type, $width]) {
                    if (isset($pattern[$key]) && (float) $pattern[$key] > 0) {
                        $markLines[] = [
                            'name' => $label,
                            'yAxis' => (float) $pattern[$key],
                            'lineStyle' => ['color' => $color, 'type' => $type, 'width' => $width],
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
                    ['left' => '50', 'right' => '65', 'top' => '30', 'height' => '56%'],
                    ['left' => '50', 'right' => '65', 'top' => '70%', 'height' => '18%'],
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
                    ['type' => 'inside', 'xAxisIndex' => [0, 1], 'start' => max(0, 100 - min(100, (int)($lookbackDays * 1.2))), 'end' => 100],
                    ['show' => true, 'xAxisIndex' => [0, 1], 'type' => 'slider', 'bottom' => '5', 'start' => max(0, 100 - min(100, (int)($lookbackDays * 1.2))), 'end' => 100],
                ],
                'series' => [
                    [
                        'name' => 'Harga (Candlestick)',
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
