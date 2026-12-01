<?php

/** @var yii\web\View $this */
/** @var app\models\Stock $stock */
/** @var array $analysis */
/** @var array $params */
/** @var array $timeframes */
/** @var array $dbStats */
/** @var bool $runBacktest */
/** @var array|null $backtestResult */
/** @var int $btLookback */
/** @var int $btMinScore */
/** @var float $btFee */
/** @var float $btSlippage */
/** @var string $btMode */
/** @var string $btTpModel */
/** @var bool $btTrendFilter */
/** @var bool $btVolumeFilter */
/** @var bool $btTrailingSl */
/** @var float $btMinRr */
/** @var array $tpModels */
/** @var array $entryModes */
/** @var bool $runLearn */
/** @var string $learnMode */
/** @var array|null $learningResult */
/** @var \app\models\ScLearningProfile|null $bestLearned */
/** @var \app\models\ScLearningProfile|null $recordedProfile */
/** @var bool $autoAppliedLearned */
/** @var bool $useDefaultParam */
/** @var \app\models\ScLearningProfile[] $leaderboard */
/** @var \app\models\ScLearningProfile[] $byScore */
/** @var \app\models\ScLearningProfile[] $byTpModel */
/** @var array<int, \app\models\ScLearningProfile|null> $crossTfSummary */

use app\assets\ChartAsset;
use app\services\ConfluenceBacktestService;
use app\services\ConfluenceLearningService;
use app\services\MultiIndicatorStrategyService;
use yii\bootstrap5\Html;
use yii\helpers\Url;

ChartAsset::register($this);

$timeframe = (int) ($params['timeframe'] ?? MultiIndicatorStrategyService::TIMEFRAME_1D);
$dbStats = $dbStats ?? [];
$runBacktest = !empty($runBacktest);
$backtestResult = $backtestResult ?? null;
$btLookback = (int) ($btLookback ?? 300);
$btMinScore = (int) ($btMinScore ?? 60);
$btFee = (float) ($btFee ?? 0.30);
$btSlippage = (float) ($btSlippage ?? 0.10);
$btMode = (string) ($btMode ?? ConfluenceBacktestService::MODE_STRONG_BUY);
$btTpModel = (string) ($btTpModel ?? ConfluenceBacktestService::TP_MODEL_MEASURED);
$btTrendFilter = (bool) ($btTrendFilter ?? true);
$btVolumeFilter = (bool) ($btVolumeFilter ?? true);
$btTrailingSl = (bool) ($btTrailingSl ?? true);
$btMinRr = (float) ($btMinRr ?? 1.20);
$tpModels = $tpModels ?? ConfluenceBacktestService::getTpModels();
$entryModes = $entryModes ?? ConfluenceBacktestService::getEntryModes();
$learnMode = (string) ($learnMode ?? ConfluenceLearningService::MODE_QUICK);
$bestLearned = $bestLearned ?? null;
$recordedProfile = $recordedProfile ?? null;
$autoAppliedLearned = !empty($autoAppliedLearned);
$leaderboard = $leaderboard ?? [];
$byScore = $byScore ?? [];
$byTpModel = $byTpModel ?? [];
$crossTfSummary = $crossTfSummary ?? [];

$this->title = 'Trading Plan Confluence: ' . $stock->symbol . ' — ' . ($analysis['signal_title'] ?? 'Confluence');
$this->params['breadcrumbs'][] = ['label' => 'Strategy Confluence', 'url' => ['index']];
$this->params['breadcrumbs'][] = $stock->symbol;

$action = $analysis['action'];
$badgeColor = match ($action) {
    'STRONG_BUY' => 'success',
    'BUY'        => 'primary',
    'HOLD'       => 'info text-white',
    'SELL'       => 'danger',
    default      => 'secondary',
};

$entryPrice = (float) ($analysis['entry_price'] ?? 0.0);
$stopLoss = (float) ($analysis['stop_loss'] ?? 0.0);
$target1 = (float) ($analysis['target_1'] ?? 0.0);
$target1Pct = (float) ($analysis['target_1_pct'] ?? 0.0);
$target2 = (float) ($analysis['target_2'] ?? 0.0);
$target2Pct = (float) ($analysis['target_2_pct'] ?? 0.0);
$target3 = (float) ($analysis['target_3'] ?? ($target2 * 1.05));
$target3Pct = (float) ($analysis['target_3_pct'] ?? ($entryPrice > 0 ? round((($target3 - $entryPrice) / $entryPrice) * 100, 2) : 0.0));
$tpCalibrated = !empty($analysis['tp_calibrated']);
$tpSource = (string) ($analysis['tp_source'] ?? 'Model Fibonacci / Swing');

// Siapkan data untuk ECharts Candlestick, MA, Fibonacci, RSI, dan MACD
$dates = $analysis['dates'] ?? [];
$ohlc = [];
$volData = [];

foreach (($analysis['candles'] ?? []) as $c) {
    $ohlc[] = [(float) $c['open'], (float) $c['close'], (float) $c['low'], (float) $c['high']];
    $volData[] = [
        'value'     => (int) $c['volume'],
        'itemStyle' => [
            'color' => ((float) $c['close'] >= (float) $c['open']) ? '#26a69a' : '#ef5350',
        ],
    ];
}

$sma20Data = array_map(fn($v) => $v !== null ? round((float) $v, 2) : null, $analysis['sma20_series'] ?? []);
$sma50Data = array_map(fn($v) => $v !== null ? round((float) $v, 2) : null, $analysis['sma50_series'] ?? []);
$ema20Data = array_map(fn($v) => $v !== null ? round((float) $v, 2) : null, $analysis['ema20_series'] ?? []);
$rsiData = array_map(fn($v) => $v !== null ? round((float) $v, 2) : null, $analysis['rsi_series'] ?? []);
$macdData = array_map(fn($v) => $v !== null ? round((float) $v, 3) : null, $analysis['macd_series'] ?? []);
$macdSignalData = array_map(fn($v) => $v !== null ? round((float) $v, 3) : null, $analysis['macd_signal_series'] ?? []);
$macdHistData = array_map(fn($v) => $v !== null ? round((float) $v, 3) : null, $analysis['macd_hist_series'] ?? []);

// Garis Target Profit, Stop Loss & Fibonacci
$fibLevels = $analysis['fib_levels'] ?? [];
$markLines = [
    [
        'yAxis'     => $entryPrice,
        'name'      => 'Entry Price',
        'lineStyle' => ['color' => '#0d6efd', 'type' => 'solid', 'width' => 2],
        'label'     => ['formatter' => 'Entry: $' . number_format($entryPrice, 2), 'position' => 'insideEndTop'],
    ],
    [
        'yAxis'     => $stopLoss,
        'name'      => 'Stop Loss',
        'lineStyle' => ['color' => '#dc3545', 'type' => 'dashed', 'width' => 2],
        'label'     => ['formatter' => 'SL: $' . number_format($stopLoss, 2) . ' (-' . $analysis['stop_loss_pct'] . '%)', 'position' => 'insideEndBottom'],
    ],
    [
        'yAxis'     => $target1,
        'name'      => 'TP1 Target',
        'lineStyle' => ['color' => '#198754', 'type' => 'dashed', 'width' => 2],
        'label'     => ['formatter' => 'TP1: $' . number_format($target1, 2) . ' (+' . $target1Pct . '%)', 'position' => 'insideEndTop'],
    ],
    [
        'yAxis'     => $target2,
        'name'      => 'TP2 Target',
        'lineStyle' => ['color' => '#20c997', 'type' => 'dotted', 'width' => 1.5],
        'label'     => ['formatter' => 'TP2: $' . number_format($target2, 2) . ' (+' . $target2Pct . '%)', 'position' => 'insideEndTop'],
    ],
];
if ($target3 > $target2) {
    $markLines[] = [
        'yAxis'     => $target3,
        'name'      => 'TP3 Target',
        'lineStyle' => ['color' => '#6f42c1', 'type' => 'dotted', 'width' => 1.5],
        'label'     => ['formatter' => 'TP3: $' . number_format($target3, 2) . ' (+' . $target3Pct . '%)', 'position' => 'insideStartTop'],
    ];
}
$markLines[] = [
    'yAxis'     => (float) ($fibLevels['618'] ?? 0),
    'name'      => 'Fib 61.8%',
    'lineStyle' => ['color' => '#ffc107', 'type' => 'dashed', 'width' => 1.5],
    'label'     => ['formatter' => 'Fib 61.8%: $' . number_format((float) ($fibLevels['618'] ?? 0), 2), 'position' => 'insideStartTop'],
];
?>

<!-- Top Stock Detail Header -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                    <h1 class="h3 fw-bold text-dark mb-0">
                        <?= Html::encode($stock->symbol) ?>
                    </h1>
                    <span class="badge bg-secondary badge-readable"><?= Html::encode($stock->exchange) ?></span>
                    <span class="badge bg-<?= $badgeColor ?> badge-readable shadow-sm"><?= Html::encode($analysis['action']) ?></span>
                    <span class="badge bg-dark badge-readable shadow-sm app-num">Skor Konfluensi: <?= (int) $analysis['confluence_score'] ?>/100</span>
                    <span class="badge bg-info text-dark badge-readable">TF: <?= Html::encode($timeframes[$timeframe] ?? "{$timeframe}H") ?></span>
                </div>
                <p class="mb-0" style="color: #475569; font-size: 0.9rem; line-height: 1.55;">
                    <?= Html::encode($stock->name) ?> &bull; Sektor: <strong class="text-dark"><?= Html::encode($stock->sector ?: 'Umum') ?></strong> &bull; Higher TF (Harian):
                    <span class="fw-bold <?= $analysis['higher_tf_trend'] === 'BULLISH' ? 'text-success' : ($analysis['higher_tf_trend'] === 'BEARISH' ? 'text-danger' : 'text-dark') ?>">
                        <?= Html::encode($analysis['higher_tf_trend']) ?>
                    </span>
                    <?php if (!empty($dbStats['last_daily_date'])): ?>
                        &bull; Data Terakhir: <strong class="text-dark app-num"><?= Html::encode($timeframe === 24 ? $dbStats['last_daily_date'] : ($dbStats['last_intraday_date'] ?? $dbStats['last_daily_date'])) ?></strong>
                    <?php endif; ?>
                </p>
            </div>

            <!-- Pilihan Timeframe & Actions -->
            <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                <div class="btn-group shadow-sm" role="group" aria-label="Timeframe Switcher">
                    <?php foreach ($timeframes as $tfKey => $tfLabel): ?>
                        <a href="<?= Url::to(['/strategy-confluence/detail', 'symbol' => $stock->symbol, 'timeframe' => $tfKey]) ?>"
                           class="btn btn-sm px-3 <?= ($timeframe === (int) $tfKey) ? 'btn-primary active fw-bold' : 'btn-outline-secondary bg-white text-dark' ?>">
                            <?= Html::encode($tfLabel) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
                <a href="<?= Url::to(['/strategy-confluence/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'backtest' => 1]) ?>"
                   class="btn btn-sm px-3 <?= $runBacktest ? 'btn-success fw-bold shadow-sm' : 'btn-outline-primary shadow-sm' ?> d-inline-flex align-items-center gap-1">
                    <?= \app\helpers\SvgHelper::icon('graph-up-arrow') ?>
                    <span><?= $runBacktest ? 'Mode Backtest Aktif' : 'Uji Backtest' ?></span>
                </a>
                <a href="<?= Url::to(['/strategy-confluence/index', 'timeframe' => $timeframe]) ?>" class="btn btn-sm btn-outline-secondary px-3">
                    <?= \app\helpers\SvgHelper::icon('arrow-left') ?> Kembali ke Scanner
                </a>
                <?= \app\widgets\BlogQuickPostWidget::widget([
                    'symbol'           => $stock->symbol,
                    'stockName'        => $stock->name,
                    'timeFrame'        => (($timeframe === 24 || $timeframe === 0) ? '1D' : "{$timeframe}H"),
                    'strategyName'     => 'strategy-confluence',
                    'category'         => 'Confluence Strategy',
                    'analysisDate'     => date('Y-m-d'),
                    'targetElementId'  => 'confluenceChart',
                    'metrics'          => [
                        'action'            => $analysis['action'] ?? null,
                        'confluence_score'  => $analysis['confluence_score'] ?? null,
                        'current_price'     => $analysis['current_price'] ?? null,
                        'entry_price'       => $analysis['entry_price'] ?? null,
                        'stop_loss'         => $analysis['stop_loss'] ?? null,
                        'target_1'          => $analysis['target_1'] ?? null,
                        'target_2'          => $analysis['target_2'] ?? null,
                        'target_3'          => $analysis['target_3'] ?? null,
                        'risk_reward_ratio' => $analysis['rr_ratio'] ?? null,
                        'higher_tf_trend'   => $analysis['higher_tf_trend'] ?? null,
                    ],
                    'buttonClass'      => 'btn btn-outline-warning text-dark btn-sm shadow-sm fw-bold px-3',
                ]) ?>
            </div>
        </div>
    </div>
</div>

<!-- Form Parameter Strategi Confluence & Pengujian Learning / Backtesting -->
<div class="card mb-4 shadow-sm border-0" id="backtest-form-box">
    <div class="card-header app-card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <strong class="text-dark" style="font-size: 0.92rem;">
                <?= \app\helpers\SvgHelper::icon('sliders', ['class' => 'text-primary me-1']) ?> Parameter Strategy Confluence &amp; Pengujian Historis
            </strong>
            <?php if ($autoAppliedLearned && $bestLearned !== null): ?>
                <span class="badge bg-success-subtle text-success border border-success badge-readable">
                    ✨ Setup Optimal Terpelajari Diterapkan: Skor &ge;<?= (int) $bestLearned->min_score ?> &bull; <?= Html::encode(ConfluenceBacktestService::getEntryModeLabel((string) $bestLearned->entry_mode)) ?> &bull; <?= Html::encode(ConfluenceBacktestService::getTpLabel((string) $bestLearned->tp_model)) ?> &bull; Kepastian <?= number_format((float) $bestLearned->certainty_score, 0) ?>%
                </span>
                <?= Html::a(
                    'Reset ke Default (Skor 60 &bull; Fib/Swing)',
                    ['/strategy-confluence/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'useDefault' => 1],
                    ['class' => 'fw-semibold text-decoration-underline', 'style' => 'font-size: 0.82rem; color: #334155;']
                ) ?>
            <?php endif; ?>
        </div>
        <span class="badge bg-light text-dark border badge-readable">Saham: <?= Html::encode($stock->symbol) ?></span>
    </div>
    <div class="card-body p-3 p-md-4">
        <?= Html::beginForm(['/strategy-confluence/detail'], 'get', ['class' => 'row app-grid-wide align-items-end']) ?>
            <?= Html::hiddenInput('symbol', $stock->symbol) ?>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Timeframe Analisis</label>
                <?= Html::dropDownList('timeframe', $timeframe, $timeframes, ['class' => 'form-select form-select-sm']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2 text-primary">Histori Backtest</label>
                <?= Html::dropDownList('btLookback', $btLookback, [
                    150  => '150 Bar',
                    300  => '300 Bar (Standar)',
                    500  => '500 Bar (Optimal)',
                    1000 => '1000 Bar',
                ], ['class' => 'form-select form-select-sm border-primary']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2 text-primary">Min Skor Confluence</label>
                <?= Html::dropDownList('btMinScore', $btMinScore, [
                    50 => 'Skor >= 50 (Agresif)',
                    55 => 'Skor >= 55 (Moderat)',
                    60 => 'Skor >= 60 (Standar)',
                    65 => 'Skor >= 65 (Selektif)',
                    75 => 'Skor >= 75 (High Quality)',
                    80 => 'Skor >= 80 (Ultra Strict)',
                ], ['class' => 'form-select form-select-sm border-primary']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2 text-primary">Mode Eksekusi</label>
                <?= Html::dropDownList('btMode', $btMode, $entryModes, ['class' => 'form-select form-select-sm border-primary fw-semibold']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2 text-primary">Target Profit Model</label>
                <?= Html::dropDownList('btTpModel', $btTpModel, $tpModels, ['class' => 'form-select form-select-sm border-primary']) ?>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Mode Auto-Learning</label>
                <?= Html::dropDownList('learnMode', $learnMode, [
                    'quick' => 'Cepat (3 Skor × 2 Mode × 6 TP)',
                    'deep'  => 'Mendalam (5 Skor × 3 Mode × 6 TP)',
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
                <label class="form-label mb-2 text-primary" title="Minimum Rasio Risk to Reward TP2">Min R:R</label>
                <?= Html::input('number', 'btMinRr', $btMinRr, ['class' => 'form-control form-control-sm border-primary', 'step' => 0.1, 'min' => 0.5, 'max' => 5.0]) ?>
            </div>

            <div class="col-xl-8 col-12 d-flex flex-wrap justify-content-between align-items-center gap-3 pt-1">
                <div class="d-flex flex-wrap gap-3 gap-md-4 align-items-center">
                    <div class="form-check form-switch mb-0">
                        <?= Html::checkbox('btTrendFilter', $btTrendFilter, [
                            'class' => 'form-check-input', 'id' => 'scTrendFilterCheck', 'value' => '1', 'uncheck' => '0',
                        ]) ?>
                        <label class="form-check-label" for="scTrendFilterCheck">Trend Guard</label>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <?= Html::checkbox('btVolumeFilter', $btVolumeFilter, [
                            'class' => 'form-check-input', 'id' => 'scVolumeFilterCheck', 'value' => '1', 'uncheck' => '0',
                        ]) ?>
                        <label class="form-check-label" for="scVolumeFilterCheck">Volume / Pin Bar</label>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <?= Html::checkbox('btTrailingSl', $btTrailingSl, [
                            'class' => 'form-check-input', 'id' => 'scTrailingSlCheck', 'value' => '1', 'uncheck' => '0',
                        ]) ?>
                        <label class="form-check-label" for="scTrailingSlCheck">Trailing BEP</label>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2 gap-md-3">
                    <button type="button" id="btn-live-sync" class="btn btn-sm btn-outline-success fw-bold d-inline-flex align-items-center gap-1 shadow-sm px-3" data-symbol="<?= Html::encode($stock->symbol) ?>" title="Tarik data harga & volume terbaru dari Yahoo Finance">
                        <span id="btn-live-sync-icon"><?= \app\helpers\SvgHelper::icon('arrow-repeat') ?></span>
                        <span id="btn-live-sync-text">Get Live Data</span>
                    </button>
                    <?= Html::submitButton(\app\helpers\SvgHelper::icon('arrow-repeat') . ' Analisis', ['class' => 'btn btn-sm btn-primary shadow-sm px-4']) ?>
                    <?= Html::submitButton(\app\helpers\SvgHelper::icon('graph-up-arrow') . ' Jalankan Backtest', [
                        'name'  => 'backtest',
                        'value' => '1',
                        'class' => 'btn btn-sm btn-success fw-bold px-4 shadow-sm',
                    ]) ?>
                    <?= Html::submitButton(\app\helpers\SvgHelper::icon('cpu') . ' Auto Learning Setup Terbaik', [
                        'name'  => 'learn',
                        'value' => '1',
                        'class' => 'btn btn-sm btn-warning text-dark fw-bold shadow-sm px-3',
                        'title' => 'Cari otomatis kombinasi Min Skor, Entry Mode, TP Model, dan Guard paling menguntungkan untuk saham & timeframe ini',
                    ]) ?>
                </div>
            </div>
        <?= Html::endForm() ?>
    </div>
</div>

<!-- Panel Confluence Adaptive Learning & Leaderboard -->
<?= $this->render('_learning_section', [
    'stock'              => $stock,
    'timeframe'          => $timeframe,
    'timeframes'         => $timeframes,
    'bestLearned'        => $bestLearned,
    'leaderboard'        => $leaderboard,
    'byScore'            => $byScore,
    'byTpModel'          => $byTpModel,
    'crossTfSummary'     => $crossTfSummary,
    'btLookback'         => $btLookback,
    'autoAppliedLearned' => $autoAppliedLearned,
]) ?>

<?php if ($runBacktest && !empty($backtestResult)): ?>
    <?= $this->render('_backtest_section', [
        'backtestResult'  => $backtestResult,
        'stock'           => $stock,
        'recordedProfile' => $recordedProfile,
    ]) ?>
<?php endif; ?>

<div class="row app-grid-wide mb-4">
    <!-- Kolom Kiri: Chart Multi-Panel ECharts (Candlestick, Volume, RSI, MACD) -->
    <div class="col-12 col-xl-8">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0 fw-bold text-dark">
                    <?= \app\helpers\SvgHelper::icon('graph-up', ['class' => 'text-primary me-1']) ?> Multi-Indicator Technical Chart (Candles, MA, Fib, RSI &amp; MACD)
                </h5>
                <span class="app-micro-note">Interaktif Zoom &amp; Pan</span>
            </div>
            <div class="card-body p-3 p-md-4">
                <div id="confluenceChart" style="height: 640px; width: 100%;"></div>

                <div class="d-flex flex-wrap gap-3 gap-md-4 mt-3 pt-3 border-top app-micro-note">
                    <span><span class="badge bg-primary badge-readable">EMA 20</span> Dinamis Fast MA</span>
                    <span><span class="badge bg-warning text-dark badge-readable">SMA 50</span> Dinamis Slow MA</span>
                    <span><span class="badge bg-warning-subtle text-warning-emphasis border border-warning badge-readable">Fib 61.8%</span> Golden Pocket</span>
                    <span><span class="badge bg-success badge-readable">TP1 / TP2 / TP3</span> Target Keuntungan<?= $tpCalibrated ? ' (Kalibrasi MFE)' : '' ?></span>
                    <span><span class="badge bg-danger badge-readable">SL</span> Batas Risiko Cut Loss</span>
                    <span><span class="badge bg-info text-dark badge-readable">RSI 14</span> Area 30/70</span>
                    <span><span class="badge bg-secondary badge-readable">MACD</span> Histogram Momentum</span>
                </div>
            </div>
        </div>

        <!-- 4 Pilar Indikator Detail Cards -->
        <div class="row app-grid-wide">
            <!-- Pilar 1: S/R & MA -->
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm h-100 bg-white">
                    <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                        <div>
                            <div class="app-label text-uppercase mb-2">
                                <?= \app\helpers\SvgHelper::icon('shield-shaded', ['class' => 'text-primary me-1']) ?> Support &amp; MA
                            </div>
                            <div class="h5 fw-bold mb-0 text-dark app-num">$<?= number_format((float) $analysis['support'], 2) ?></div>
                        </div>
                        <div class="app-micro-note app-num">
                            EMA20: $<?= $analysis['ema_20'] ? number_format((float) $analysis['ema_20'], 2) : '—' ?><br>
                            SMA50: $<?= $analysis['sma_50'] ? number_format((float) $analysis['sma_50'], 2) : '—' ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pilar 2: RSI 14 -->
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm h-100 bg-white">
                    <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                        <div>
                            <div class="app-label text-uppercase mb-2">
                                <?= \app\helpers\SvgHelper::icon('activity', ['class' => 'text-info me-1']) ?> RSI (14)
                            </div>
                            <div class="h5 fw-bold mb-0 app-num <?= $analysis['rsi'] <= 35 ? 'text-success' : ($analysis['rsi'] >= 70 ? 'text-danger' : 'text-primary') ?>">
                                <?= $analysis['rsi'] ?>
                            </div>
                        </div>
                        <div>
                            <span class="badge badge-readable <?= $analysis['rsi'] <= 30 ? 'bg-success' : ($analysis['rsi'] >= 70 ? 'bg-danger' : 'bg-light text-dark border') ?>">
                                <?= Html::encode($analysis['rsi_status']) ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pilar 3: MACD -->
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm h-100 bg-white">
                    <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                        <div>
                            <div class="app-label text-uppercase mb-2">
                                <?= \app\helpers\SvgHelper::icon('soundwave', ['class' => 'text-warning me-1']) ?> MACD (12,26,9)
                            </div>
                            <div class="h5 fw-bold mb-0 app-num <?= $analysis['macd'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                <?= $analysis['macd'] ?>
                            </div>
                        </div>
                        <div class="app-num">
                            <?php if ($analysis['macd_cross'] === 'BULLISH_CROSS'): ?>
                                <span class="badge bg-success-subtle text-success border border-success badge-readable">Bullish Cross</span>
                            <?php elseif ($analysis['macd_cross'] === 'BEARISH_CROSS'): ?>
                                <span class="badge bg-danger-subtle text-danger border border-danger badge-readable">Bearish Cross</span>
                            <?php else: ?>
                                <span class="app-micro-note">Signal: <?= $analysis['macd_signal'] ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pilar 4: Fibonacci -->
            <div class="col-6 col-md-3">
                <div class="card border-0 shadow-sm h-100 bg-white">
                    <div class="card-body p-3 d-flex flex-column justify-content-between gap-2">
                        <div>
                            <div class="app-label text-uppercase mb-2">
                                <?= \app\helpers\SvgHelper::icon('bullseye', ['class' => 'text-danger me-1']) ?> Fibonacci 61.8%
                            </div>
                            <div class="h5 fw-bold mb-0 text-dark app-num"><?= $analysis['retrace_pct'] ?>% Retrace</div>
                        </div>
                        <div class="app-num">
                            <?php if (!empty($analysis['in_golden_pocket'])): ?>
                                <span class="badge bg-warning text-dark badge-readable"><?= \app\helpers\SvgHelper::icon('star-fill') ?> Golden Pocket</span>
                            <?php else: ?>
                                <span class="app-micro-note">Swing High: $<?= number_format((float) $analysis['swing_high'], 2) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Kolom Kanan: Rencana Trading Presisi & Checklist Konfluensi -->
    <div class="col-12 col-xl-4">
        <!-- Rencana Trading Presisi -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header app-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0 fw-bold text-dark">
                    <?= \app\helpers\SvgHelper::icon('calculator', ['class' => 'text-success me-1']) ?> Rencana Eksekusi Trading Presisi
                </h5>
                <?php if ($tpCalibrated): ?>
                    <span class="badge bg-success-subtle text-success border border-success badge-readable" title="Target TP disesuaikan dengan data MFE historis">
                        ✨ Kalibrasi MFE
                    </span>
                <?php endif; ?>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="app-stat-tile mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1 gap-2 flex-wrap">
                        <div class="app-label text-uppercase">Area Beli Rekomendasi (Entry Range)</div>
                        <span class="app-micro-note font-monospace app-num">ATR: $<?= number_format((float) ($analysis['atr'] ?? 0), 2) ?></span>
                    </div>
                    <div class="h4 fw-bold text-primary mb-1 font-monospace app-num"><?= Html::encode($analysis['entry_range']) ?></div>
                    <div class="app-micro-note">Sumber Target: <strong class="text-dark"><?= Html::encode($tpSource) ?></strong></div>
                </div>

                <div class="row app-grid-wide mb-3">
                    <div class="col-6">
                        <div class="p-3 border rounded border-danger bg-danger-subtle text-center h-100">
                            <div class="text-danger fw-semibold mb-1" style="font-size: 0.82rem;">Stop Loss (Risiko)</div>
                            <div class="h5 fw-bold text-danger mb-1 font-monospace app-num">$<?= number_format($stopLoss, 2) ?></div>
                            <div class="text-danger fw-semibold app-num" style="font-size: 0.8rem;">-<?= $analysis['stop_loss_pct'] ?>% risiko</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-3 border rounded border-success bg-success-subtle text-center h-100">
                            <div class="text-success fw-semibold mb-1" style="font-size: 0.82rem;"><?= $tpCalibrated ? 'Target 1 (TP1 P35)' : 'Target 1 (TP1)' ?></div>
                            <div class="h5 fw-bold text-success mb-1 font-monospace app-num">$<?= number_format($target1, 2) ?></div>
                            <div class="text-success fw-semibold app-num" style="font-size: 0.8rem;">+<?= $target1Pct ?>% gain</div>
                        </div>
                    </div>
                </div>

                <div class="row app-grid-wide mb-4">
                    <div class="col-4">
                        <div class="p-2 border rounded border-info bg-info-subtle text-center h-100">
                            <div class="text-info-emphasis fw-semibold mb-1" style="font-size: 0.8rem;"><?= $tpCalibrated ? 'TP2 (P60)' : 'Target 2' ?></div>
                            <div class="h6 fw-bold text-info-emphasis mb-1 font-monospace app-num">$<?= number_format($target2, 2) ?></div>
                            <div class="text-info-emphasis fw-semibold app-num" style="font-size: 0.8rem;">+<?= $target2Pct ?>%</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 border rounded border-secondary bg-light text-center h-100">
                            <div class="text-dark fw-semibold mb-1" style="font-size: 0.8rem;"><?= $tpCalibrated ? 'TP3 (P80)' : 'TP3 Runner' ?></div>
                            <div class="h6 fw-bold text-dark mb-1 font-monospace app-num">$<?= number_format($target3, 2) ?></div>
                            <div class="text-success fw-semibold app-num" style="font-size: 0.8rem;">+<?= $target3Pct ?>%</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 border rounded border-primary bg-primary-subtle text-center h-100">
                            <div class="text-primary fw-semibold mb-1" style="font-size: 0.8rem;">R:R Ratio</div>
                            <div class="h5 fw-bold text-primary mb-1 font-monospace app-num"><?= $analysis['rr_ratio'] ?>x</div>
                            <div class="text-primary fw-semibold app-num" style="font-size: 0.8rem;">TP2: <?= $analysis['rr_tp2'] ?? $analysis['rr_ratio'] ?>x</div>
                        </div>
                    </div>
                </div>

                <!-- Checklist Konfluensi -->
                <div class="border rounded p-3 bg-white mb-3">
                    <div class="fw-bold text-dark text-uppercase mb-2" style="font-size: 0.82rem; letter-spacing: 0.03em;">
                        <?= \app\helpers\SvgHelper::icon('check2-all', ['class' => 'text-primary me-1']) ?> Faktor Konfluensi Terkonfirmasi (<?= count($analysis['signals_list']) ?> Indikator)
                    </div>
                    <ul class="list-group list-group-flush app-checklist mb-0">
                        <?php foreach ($analysis['signals_list'] as $item): ?>
                            <li class="list-group-item d-flex align-items-start border-bottom-0 py-2">
                                <?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'text-success flex-shrink-0 mt-1']) ?>
                                <span style="font-size: 0.88rem; color: #1e293b;"><?= Html::encode($item) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="app-stat-tile">
                    <strong class="d-block text-dark mb-2" style="font-size: 0.9rem;"><?= \app\helpers\SvgHelper::icon('lightbulb-fill', ['class' => 'text-warning me-1']) ?> Strategi Take Profit Bertahap:</strong>
                    <ul class="ps-3 mb-0" style="font-size: 0.85rem; line-height: 1.65; color: #334155;">
                        <li class="mb-1"><strong>TP1 ($<?= number_format($target1, 2) ?>):</strong> Jual 40%-50% posisi &amp; amankan modal.</li>
                        <li class="mb-1"><strong>TP2 ($<?= number_format($target2, 2) ?>):</strong> Jual 30% tambahan &amp; geser SL ke Break Even.</li>
                        <li><strong>TP3 ($<?= number_format($target3, 2) ?>):</strong> Trailing run sisa posisi mengikuti EMA20.</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Tabel Level Fibonacci Lengkap -->
        <div class="card border-0 shadow-sm">
            <div class="card-header app-card-header">
                <h6 class="mb-0 fw-bold text-dark"><?= \app\helpers\SvgHelper::icon('layers', ['class' => 'text-secondary me-1']) ?> Level Fibonacci Retracement &amp; Ekstensi</h6>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="table-responsive">
                    <table class="table table-borderless app-kv-table align-middle mb-0">
                        <tbody>
                            <tr class="border-bottom"><td>Swing High (0.0%)</td><td class="text-end fw-bold font-monospace app-num">$<?= number_format((float) $fibLevels['0'], 2) ?></td></tr>
                            <tr class="border-bottom"><td>Retracement 23.6%</td><td class="text-end font-monospace app-num">$<?= number_format((float) $fibLevels['236'], 2) ?></td></tr>
                            <tr class="border-bottom"><td>Retracement 38.2%</td><td class="text-end font-monospace app-num">$<?= number_format((float) $fibLevels['382'], 2) ?></td></tr>
                            <tr class="border-bottom"><td>Retracement 50.0%</td><td class="text-end font-monospace app-num">$<?= number_format((float) $fibLevels['500'], 2) ?></td></tr>
                            <tr class="border-bottom table-warning fw-bold"><td>Golden Pocket (61.8%)</td><td class="text-end font-monospace app-num">$<?= number_format((float) $fibLevels['618'], 2) ?></td></tr>
                            <tr class="border-bottom"><td>Deep Discount (78.6%)</td><td class="text-end font-monospace app-num">$<?= number_format((float) $fibLevels['786'], 2) ?></td></tr>
                            <tr class="border-bottom"><td>Swing Low (100.0%)</td><td class="text-end fw-bold font-monospace app-num">$<?= number_format((float) $fibLevels['1000'], 2) ?></td></tr>
                            <tr class="border-bottom table-success"><td>Ekstensi 1.272 (Target)</td><td class="text-end fw-bold font-monospace app-num">$<?= number_format((float) $fibLevels['1272'], 2) ?></td></tr>
                            <tr class="table-success"><td>Ekstensi 1.618 (Target Max)</td><td class="text-end fw-bold font-monospace app-num">$<?= number_format((float) $fibLevels['1618'], 2) ?></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Interactive Position Sizing & Multi-Target TP Calculator -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0 fw-bold text-dark">
            <?= \app\helpers\SvgHelper::icon('calculator', ['class' => 'text-primary me-1']) ?> Kalkulator Ukuran Posisi &amp; Multi-Target TP (TP1 / TP2 / TP3)
        </h5>
        <span class="badge bg-light text-dark border badge-readable">Kalkulasi Otomatis Sesuai Modal</span>
    </div>
    <div class="card-body p-3 p-md-4">
        <div class="row app-grid-wide">
            <div class="col-lg-3 col-sm-6 col-12">
                <label class="form-label mb-2">Total Modal Portofolio ($)</label>
                <input type="number" id="sc-calc-capital" class="form-control" value="10000" step="500">
            </div>
            <div class="col-lg-2 col-sm-6 col-6">
                <label class="form-label mb-2">Toleransi Risiko (%)</label>
                <input type="number" id="sc-calc-risk-pct" class="form-control" value="1.0" step="0.5" min="0.1" max="10">
                <div class="form-text mt-1">Standar: 1% – 2% per trade</div>
            </div>
            <div class="col-lg-2 col-sm-6 col-6">
                <label class="form-label mb-2">Harga Entry ($)</label>
                <input type="number" id="sc-calc-entry" class="form-control" value="<?= $entryPrice ?>" step="0.01">
            </div>
            <div class="col-lg-2 col-sm-6 col-6">
                <label class="form-label mb-2">Stop Loss ($)</label>
                <input type="number" id="sc-calc-sl" class="form-control" value="<?= $stopLoss ?>" step="0.01">
            </div>
            <div class="col-lg-3 col-sm-12 col-12">
                <label class="form-label mb-2">Pilihan Target Profit</label>
                <select id="sc-calc-tp-target" class="form-select">
                    <option value="<?= $target1 ?>" selected>TP1 Utama: $<?= number_format($target1, 2) ?> (+<?= number_format($target1Pct, 1) ?>%)</option>
                    <option value="<?= $target2 ?>">TP2 Runner: $<?= number_format($target2, 2) ?> (+<?= number_format($target2Pct, 1) ?>%)</option>
                    <option value="<?= $target3 ?>">TP3 Moonbag: $<?= number_format($target3, 2) ?> (+<?= number_format($target3Pct, 1) ?>%)</option>
                </select>
            </div>
        </div>

        <div class="row app-grid-wide mt-2 pt-3 border-top">
            <div class="col-lg-3 col-6">
                <div class="app-stat-tile text-center">
                    <div class="app-label mb-2">RISIKO MAKSIMAL ($)</div>
                    <div class="h4 mb-0 text-danger fw-bold app-num" id="sc-res-max-loss">$100.00</div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="app-stat-tile text-center">
                    <div class="app-label mb-2">UKURAN POSISI (LEMBAR)</div>
                    <div class="h4 mb-1 text-primary fw-bold app-num" id="sc-res-shares">0 lembar</div>
                    <div class="app-micro-note fw-semibold app-num" id="sc-res-total-alloc">Alokasi: $0.00</div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="app-stat-tile text-center">
                    <div class="app-label mb-2">PROYEKSI PROFIT</div>
                    <div class="h4 mb-0 text-success fw-bold app-num" id="sc-res-profit">$0.00</div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="app-stat-tile text-center">
                    <div class="app-label mb-2">RASIO RISK / REWARD</div>
                    <div class="h4 mb-0 fw-bold app-num" id="sc-res-rr">1 : 0.0</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Multi-Panel ECharts
    const chartDom = document.getElementById('confluenceChart');
    if (chartDom && typeof echarts !== 'undefined') {
        const chart = echarts.init(chartDom);
        const dates = <?= json_encode($dates) ?>;
        const ohlc = <?= json_encode($ohlc) ?>;
        const volData = <?= json_encode($volData) ?>;
        const sma20 = <?= json_encode($sma20Data) ?>;
        const sma50 = <?= json_encode($sma50Data) ?>;
        const ema20 = <?= json_encode($ema20Data) ?>;
        const rsi = <?= json_encode($rsiData) ?>;
        const macd = <?= json_encode($macdData) ?>;
        const macdSignal = <?= json_encode($macdSignalData) ?>;
        const macdHist = <?= json_encode($macdHistData) ?>;
        const markLines = <?= json_encode($markLines) ?>;

        const option = {
            animation: false,
            tooltip: {
                trigger: 'axis',
                axisPointer: { type: 'cross' }
            },
            axisPointer: { link: [{ xAxisIndex: 'all' }] },
            grid: [
                { left: '8%', right: '4%', top: '5%', height: '46%' },
                { left: '8%', right: '4%', top: '55%', height: '11%' },
                { left: '8%', right: '4%', top: '69%', height: '11%' },
                { left: '8%', right: '4%', top: '83%', height: '11%' }
            ],
            xAxis: [
                { type: 'category', data: dates, gridIndex: 0, scale: true, axisLabel: { show: false } },
                { type: 'category', data: dates, gridIndex: 1, scale: true, axisLabel: { show: false } },
                { type: 'category', data: dates, gridIndex: 2, scale: true, axisLabel: { show: false } },
                { type: 'category', data: dates, gridIndex: 3, scale: true }
            ],
            yAxis: [
                { scale: true, gridIndex: 0, splitLine: { lineStyle: { color: '#f0f0f0' } } },
                { scale: true, gridIndex: 1, splitNumber: 2, axisLabel: { show: false } },
                { scale: true, gridIndex: 2, min: 0, max: 100, splitNumber: 2 },
                { scale: true, gridIndex: 3, splitNumber: 2 }
            ],
            dataZoom: [
                { type: 'inside', xAxisIndex: [0, 1, 2, 3], start: 30, end: 100 },
                { type: 'slider', xAxisIndex: [0, 1, 2, 3], start: 30, end: 100, bottom: '0%' }
            ],
            series: [
                {
                    name: 'OHLC',
                    type: 'candlestick',
                    data: ohlc,
                    xAxisIndex: 0,
                    yAxisIndex: 0,
                    itemStyle: {
                        color: '#26a69a',
                        color0: '#ef5350',
                        borderColor: '#26a69a',
                        borderColor0: '#ef5350'
                    },
                    markLine: {
                        symbol: ['none', 'none'],
                        data: markLines
                    }
                },
                { name: 'EMA 20', type: 'line', data: ema20, xAxisIndex: 0, yAxisIndex: 0, smooth: true, showSymbol: false, lineStyle: { color: '#0d6efd', width: 1.5 } },
                { name: 'SMA 50', type: 'line', data: sma50, xAxisIndex: 0, yAxisIndex: 0, smooth: true, showSymbol: false, lineStyle: { color: '#ffc107', width: 1.5 } },
                { name: 'SMA 20', type: 'line', data: sma20, xAxisIndex: 0, yAxisIndex: 0, smooth: true, showSymbol: false, lineStyle: { color: '#6c757d', width: 1.2, type: 'dashed' } },
                { name: 'Volume', type: 'bar', data: volData, xAxisIndex: 1, yAxisIndex: 1 },
                {
                    name: 'RSI(14)',
                    type: 'line',
                    data: rsi,
                    xAxisIndex: 2,
                    yAxisIndex: 2,
                    smooth: true,
                    showSymbol: false,
                    lineStyle: { color: '#6f42c1', width: 1.5 },
                    markLine: {
                        symbol: ['none', 'none'],
                        data: [
                            { yAxis: 70, lineStyle: { color: '#dc3545', type: 'dashed' }, label: { formatter: '70' } },
                            { yAxis: 30, lineStyle: { color: '#198754', type: 'dashed' }, label: { formatter: '30' } }
                        ]
                    }
                },
                { name: 'MACD', type: 'line', data: macd, xAxisIndex: 3, yAxisIndex: 3, showSymbol: false, lineStyle: { color: '#0d6efd', width: 1.2 } },
                { name: 'Signal', type: 'line', data: macdSignal, xAxisIndex: 3, yAxisIndex: 3, showSymbol: false, lineStyle: { color: '#dc3545', width: 1.2 } },
                {
                    name: 'Hist',
                    type: 'bar',
                    data: macdHist,
                    xAxisIndex: 3,
                    yAxisIndex: 3,
                    itemStyle: {
                        color: function (params) {
                            return params.value >= 0 ? '#26a69a' : '#ef5350';
                        }
                    }
                }
            ]
        };

        chart.setOption(option);
        window.addEventListener('resize', function () {
            chart.resize();
        });
    }

    // 2. Kalkulator Position Sizing & Multi-Target TP
    function recalcScPosition() {
        const capEl = document.getElementById('sc-calc-capital');
        const rskEl = document.getElementById('sc-calc-risk-pct');
        const entEl = document.getElementById('sc-calc-entry');
        const slEl = document.getElementById('sc-calc-sl');
        const tpEl = document.getElementById('sc-calc-tp-target');
        if (!capEl || !entEl || !slEl || !tpEl) return;

        const capital = parseFloat(capEl.value) || 0;
        const riskPct = parseFloat(rskEl.value) || 0;
        const entry = parseFloat(entEl.value) || 0;
        const sl = parseFloat(slEl.value) || 0;
        const tp = parseFloat(tpEl.value) || 0;

        const maxRiskUsd = (capital * riskPct) / 100;
        document.getElementById('sc-res-max-loss').innerText = '$' + maxRiskUsd.toFixed(2);

        const riskPerShare = entry - sl;
        if (riskPerShare > 0 && entry > 0) {
            const shares = Math.floor(maxRiskUsd / riskPerShare);
            const totalAlloc = shares * entry;
            const profit = shares * (tp - entry);
            const rr = (tp - entry) / riskPerShare;

            document.getElementById('sc-res-shares').innerText = shares.toLocaleString() + ' lembar';
            document.getElementById('sc-res-total-alloc').innerText = 'Alokasi: $' + totalAlloc.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            document.getElementById('sc-res-profit').innerText = '+$' + profit.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            document.getElementById('sc-res-rr').innerText = '1 : ' + (rr > 0 ? rr.toFixed(2) : '0.0');
            document.getElementById('sc-res-rr').className = 'h4 mb-0 fw-bold app-num ' + (rr >= 2.0 ? 'text-success' : (rr >= 1.5 ? 'text-primary' : 'text-danger'));
        } else {
            document.getElementById('sc-res-shares').innerText = '0 lembar';
            document.getElementById('sc-res-total-alloc').innerText = 'SL harus di bawah Entry';
            document.getElementById('sc-res-profit').innerText = '$0.00';
            document.getElementById('sc-res-rr').innerText = 'Invalid';
        }
    }

    ['sc-calc-capital', 'sc-calc-risk-pct', 'sc-calc-entry', 'sc-calc-sl', 'sc-calc-tp-target'].forEach(function (id) {
        document.getElementById(id)?.addEventListener('input', recalcScPosition);
        document.getElementById(id)?.addEventListener('change', recalcScPosition);
    });
    recalcScPosition();

    // 3. Get Live Data AJAX Sync
    const btnSync = document.getElementById('btn-live-sync');
    if (btnSync) {
        btnSync.addEventListener('click', function () {
            const symbol = this.getAttribute('data-symbol');
            const iconSpan = document.getElementById('btn-live-sync-icon');
            const textSpan = document.getElementById('btn-live-sync-text');

            if (!confirm('Tarik live data terbaru untuk saham ' + symbol + ' dari Yahoo Finance sekarang?')) {
                return;
            }

            btnSync.disabled = true;
            btnSync.classList.remove('btn-outline-success');
            btnSync.classList.add('btn-secondary');
            iconSpan.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';
            textSpan.textContent = 'Mengambil Data...';

            const syncUrl = '<?= Url::to(['/stock/live-sync']) ?>?symbol=' + encodeURIComponent(symbol) + '&format=json';
            fetch(syncUrl, {
                method: 'GET',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    textSpan.textContent = 'Berhasil Diperbarui!';
                    btnSync.classList.remove('btn-secondary');
                    btnSync.classList.add('btn-success');
                    setTimeout(() => window.location.reload(), 700);
                } else {
                    alert('Gagal mengambil live data: ' + (data.message || 'Terjadi kesalahan sistem'));
                    btnSync.disabled = false;
                    btnSync.classList.remove('btn-secondary');
                    btnSync.classList.add('btn-outline-success');
                    iconSpan.innerHTML = '<?= addslashes(\app\helpers\SvgHelper::icon('arrow-repeat')) ?>';
                    textSpan.textContent = 'Get Live Data';
                }
            })
            .catch(() => {
                window.location.href = '<?= Url::to(['/stock/live-sync']) ?>?symbol=' + encodeURIComponent(symbol);
            });
        });
    }
});
</script>
