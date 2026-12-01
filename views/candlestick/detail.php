<?php

/** @var yii\web\View $this */
/** @var app\models\Stock $stock */
/** @var array $analysis */
/** @var array $params */
/** @var array $timeframes */
/** @var array $patterns */
/** @var bool $runBacktest */
/** @var array|null $backtestResult */
/** @var array|null $learningResult */
/** @var string $patternGroup */
/** @var int $btMinScore */
/** @var int $btLookback */
/** @var string $btTpModel */
/** @var bool $btTrendFilter */
/** @var bool $btVolConfirm */
/** @var bool $runLearn */
/** @var string $learnMode */
/** @var app\models\CandleLearningProfile|null $bestLearned */
/** @var bool $autoAppliedLearned */
/** @var app\models\CandleLearningProfile|null $recordedProfile */
/** @var app\models\CandleLearningProfile[] $leaderboard */
/** @var app\models\CandleLearningProfile[] $bySetup */
/** @var array<int, app\models\CandleLearningProfile|null> $crossTfSummary */

use app\assets\ChartAsset;
use app\models\CandleLearningProfile;
use app\services\BacktestMetricsHelper;
use app\services\CandlestickLearningService;
use yii\bootstrap5\Html;
use yii\helpers\Url;

ChartAsset::register($this);

$timeframe = (int) ($params['timeframe'] ?? 24);
$tp3 = (float) ($analysis['target_3'] ?? round((float) ($analysis['target_2'] ?? 0) * 1.04, 2));
$tp3Pct = (float) ($analysis['target_3_pct'] ?? 0);

$this->title = 'Trading Plan Candlestick: ' . $stock->symbol . ' — ' . $analysis['pattern_name'];
$this->params['breadcrumbs'][] = ['label' => 'Candlestick Scanner', 'url' => ['index', 'timeframe' => $params['timeframe']]];
$this->params['breadcrumbs'][] = $stock->symbol;

$action = $analysis['action'];
$actionBadgeColor = match ($action) {
    'STRONG_BUY', 'BUY' => 'success',
    'STRONG_SELL', 'SELL' => 'danger',
    'WATCH' => 'warning text-dark',
    default => 'secondary',
};

// Data untuk ECharts Candlestick & Volume Sub-chart
$dates = $analysis['dates'];
$ohlc = [];
$volData = [];
$sma20VolData = [];

// Hitung moving average volume 20 untuk subchart
$vols = [];
foreach ($analysis['candles'] as $i => $c) {
    $ohlc[] = [(float) $c['open'], (float) $c['close'], (float) $c['low'], (float) $c['high']];
    $vol = (int) $c['volume'];
    $vols[] = $vol;

    $volData[] = [
        'value' => $vol,
        'itemStyle' => [
            'color' => ((float) $c['close'] >= (float) $c['open']) ? '#26a69a' : '#ef5350',
        ],
    ];

    $window = array_slice($vols, max(0, $i - 19), 20);
    $sma20VolData[] = round(array_sum($window) / count($window));
}

// MarkLines untuk level trading
$markLines = [
    [
        'yAxis' => $analysis['entry_price'],
        'name' => 'Entry',
        'lineStyle' => ['color' => '#0d6efd', 'type' => 'solid', 'width' => 2],
        'label' => ['formatter' => 'Entry: $' . number_format((float) $analysis['entry_price'], 2), 'position' => 'insideEndTop'],
    ],
    [
        'yAxis' => $analysis['stop_loss'],
        'name' => 'Stop Loss',
        'lineStyle' => ['color' => '#dc3545', 'type' => 'dashed', 'width' => 2],
        'label' => ['formatter' => 'SL: $' . number_format((float) $analysis['stop_loss'], 2) . ' (-' . $analysis['stop_loss_pct'] . '%)', 'position' => 'insideEndBottom'],
    ],
    [
        'yAxis' => $analysis['target_1'],
        'name' => 'TP1',
        'lineStyle' => ['color' => '#198754', 'type' => 'dashed', 'width' => 2],
        'label' => ['formatter' => 'TP1: $' . number_format((float) $analysis['target_1'], 2) . ' (+' . $analysis['target_1_pct'] . '%)', 'position' => 'insideEndTop'],
    ],
    [
        'yAxis' => $analysis['target_2'],
        'name' => 'TP2',
        'lineStyle' => ['color' => '#0f5132', 'type' => 'dotted', 'width' => 2],
        'label' => ['formatter' => 'TP2: $' . number_format((float) $analysis['target_2'], 2) . ' (+' . $analysis['target_2_pct'] . '%)', 'position' => 'insideEndTop'],
    ],
];
if ($tp3 > 0) {
    $markLines[] = [
        'yAxis' => $tp3,
        'name' => 'TP3',
        'lineStyle' => ['color' => '#6f42c1', 'type' => 'dotted', 'width' => 2],
        'label' => ['formatter' => 'TP3: $' . number_format($tp3, 2) . ' (+' . $tp3Pct . '%)', 'position' => 'insideEndTop'],
    ];
}

// Highlight candle pola yang terdeteksi
$patternDate = $analysis['bar_date'];
$markPoints = [
    [
        'name' => $analysis['pattern_name'],
        'coord' => [$patternDate, (float) $analysis['candle_anatomy']['high']],
        'value' => $analysis['pattern_name'],
        'symbol' => 'pin',
        'symbolSize' => 45,
        'itemStyle' => ['color' => str_contains($action, 'BUY') ? '#198754' : (str_contains($action, 'SELL') ? '#dc3545' : '#ffc107')],
        'label' => ['color' => '#fff', 'fontSize' => 10, 'fontWeight' => 'bold'],
    ],
];
?>

<!-- Header Saham & Navigasi Timeframe -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start align-items-lg-center gap-3 gap-lg-4">
            <div style="max-width: 780px;">
                <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                    <h1 class="app-hero-title mb-0">
                        <?= Html::encode($stock->symbol) ?>
                        <small class="fs-6 fw-normal" style="color: #475569;">&mdash; <?= Html::encode($stock->name) ?></small>
                    </h1>
                    <span class="fs-4 fw-bold text-dark app-num">$<?= number_format((float) $analysis['last_price'], 2) ?></span>
                    <?php if ($analysis['price_change_pct'] >= 0): ?>
                        <span class="badge bg-success-subtle text-success border border-success badge-readable app-num">
                            <?= \app\helpers\SvgHelper::icon('arrow-up-short') ?> +<?= number_format((float) $analysis['price_change_pct'], 2) ?>%
                        </span>
                    <?php else: ?>
                        <span class="badge bg-danger-subtle text-danger border border-danger badge-readable app-num">
                            <?= \app\helpers\SvgHelper::icon('arrow-down-short') ?> <?= number_format((float) $analysis['price_change_pct'], 2) ?>%
                        </span>
                    <?php endif; ?>
                    <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($stock->exchange) ?></span>
                    <span class="badge bg-<?= $actionBadgeColor ?> badge-readable shadow-sm">
                        <?= Html::encode($action) ?>
                    </span>
                    <span class="badge bg-<?= $analysis['pattern_badge'] ?> badge-readable shadow-sm">
                        <?= $analysis['pattern_icon'] ?> <?= Html::encode($analysis['pattern_name']) ?>
                    </span>
                    <?php if (!empty($analysis['confirmation_status'])): ?>
                        <span class="badge bg-<?= $analysis['confirmation_status'] === 'CONFIRMED' ? 'success' : 'info text-dark' ?> badge-readable shadow-sm">
                            <?= $analysis['confirmation_status'] === 'CONFIRMED' ? '✓ Confirmed Signal' : '⚡ Early Detection' ?>
                        </span>
                    <?php endif; ?>
                    <span class="badge bg-dark badge-readable shadow-sm">
                        Setup: <?= Html::encode($analysis['setup_quality'] ?? 'STANDARD') ?> (<?= $analysis['confidence_score'] ?? 0 ?>%)
                    </span>
                </div>
                <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                    Sektor: <strong class="text-dark"><?= Html::encode($stock->sector ?? 'Umum') ?></strong>
                    <span class="mx-2">&bull;</span>
                    Tanggal Bar Pola: <strong class="text-dark app-num"><?= Html::encode($analysis['bar_date']) ?></strong>
                    <?php if (!empty($analysis['is_fallback_daily'])): ?>
                        <span class="mx-2">&bull;</span>
                        <span class="badge bg-warning text-dark badge-readable">Data Intraday belum tersedia, analisis memakai data 1D Daily Fallback</span>
                    <?php endif; ?>
                </p>
            </div>

            <!-- Timeframe Switcher Button Group -->
            <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                <div class="btn-group-tf btn-group btn-group-sm p-1 bg-light rounded-pill border shadow-sm flex-wrap" role="group" aria-label="Timeframe Selector">
                    <?php foreach ($timeframes as $tfKey => $tfLabel): ?>
                        <?= Html::a(
                            Html::encode($tfLabel),
                            ['/candlestick/detail', 'symbol' => $stock->symbol, 'timeframe' => $tfKey],
                            ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ((int) $params['timeframe'] === (int) $tfKey ? 'active' : '')]
                        ) ?>
                    <?php endforeach; ?>
                </div>
                <a href="https://www.tradingview.com/chart/?symbol=<?= !empty($stock->exchange) ? urlencode($stock->exchange . ':' . $stock->symbol) : urlencode($stock->symbol) ?>"
                   target="_blank"
                   class="btn btn-sm btn-outline-dark shadow-sm px-3">
                    <?= \app\helpers\SvgHelper::icon('box-arrow-up-right', ['class' => 'me-1']) ?> TradingView
                </a>
                <?= Html::a(
                    \app\helpers\SvgHelper::icon('arrow-left') . ' Kembali ke Scanner',
                    ['/candlestick/index', 'timeframe' => $params['timeframe']],
                    ['class' => 'btn btn-sm btn-outline-secondary shadow-sm px-3']
                ) ?>
                <?= \app\widgets\BlogQuickPostWidget::widget([
                    'symbol' => $stock->symbol,
                    'stockName' => $stock->name,
                    'timeFrame' => (((int) $params['timeframe'] === 24 || (int) $params['timeframe'] === 0) ? '1D' : "{$params['timeframe']}H"),
                    'strategyName' => 'candlestick',
                    'category' => 'Candlestick Pattern',
                    'analysisDate' => date('Y-m-d'),
                    'targetElementId' => 'candlestick-echart',
                    'metrics' => [
                        'action' => $action,
                        'pattern_name' => $analysis['pattern_name'] ?? null,
                        'entry_price' => $analysis['entry_price'] ?? null,
                        'stop_loss' => $analysis['stop_loss'] ?? null,
                        'target_1' => $analysis['target_1'] ?? null,
                        'target_2' => $analysis['target_2'] ?? null,
                        'risk_reward' => $analysis['risk_reward'] ?? null,
                        'last_price' => $analysis['last_price'] ?? null,
                        'rvol' => $analysis['rvol'] ?? null,
                        'reliability' => $analysis['reliability'] ?? null,
                    ],
                ]) ?>
            </div>
        </div>
    </div>
</div>

<!-- Auto-Applied Learned Setup Banner & Konteks EMA20/MA50 -->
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
            'Reset ke Default (All Bullish, S>=65)',
            ['/candlestick/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'useDefault' => 1],
            ['class' => 'btn btn-sm btn-outline-dark px-3']
        ) ?>
    </div>
<?php endif; ?>

<div class="d-flex flex-wrap gap-2 mb-4">
    <span class="badge badge-readable bg-<?= !empty($analysis['is_above_ema20']) ? 'success' : 'secondary' ?>">
        EMA20: <?= !empty($analysis['ema20']) ? '$' . number_format((float) $analysis['ema20'], 2) : '-' ?>
    </span>
    <span class="badge badge-readable bg-<?= !empty($analysis['is_above_ma50']) ? 'success' : 'secondary' ?>">
        MA50: <?= !empty($analysis['ma50']) ? '$' . number_format((float) $analysis['ma50'], 2) : '-' ?>
    </span>
    <span class="badge bg-light text-dark border badge-readable app-num">
        ATR: $<?= number_format((float) ($analysis['atr'] ?? 0), 2) ?> (<?= number_format((float) ($analysis['atr_pct'] ?? 0), 2) ?>%)
    </span>
    <?php if (!empty($analysis['is_quick_rebound'])): ?>
        <span class="badge bg-primary badge-readable">⚡ Quick Rebound +3% (Score <?= (int) ($analysis['quick_rebound_score'] ?? 0) ?>)</span>
    <?php endif; ?>
    <span class="badge bg-info-subtle text-dark border badge-readable">
        <?= Html::encode((string) ($analysis['tp_source'] ?? 'Candlestick ATR/Risk')) ?>
    </span>
</div>

<!-- 6 Highlight Metric Summary Cards (Termasuk TP3 & Kalibrasi) -->
<div class="row app-grid-wide mb-4">
    <!-- Card 1: Rekomendasi Waktu Transaksi -->
    <div class="col-6 col-md-4 col-xl-2">
        <div class="app-stat-tile">
            <div class="app-label text-uppercase mb-2">Waktu Transaksi</div>
            <div class="h4 mb-1 fw-bold text-<?= $actionBadgeColor === 'warning text-dark' ? 'warning-emphasis' : $actionBadgeColor ?>">
                <?= Html::encode($action) ?>
            </div>
            <div class="app-micro-note">
                <?= str_contains($action, 'BUY') ? 'Waktu Beli Tepat' : (str_contains($action, 'SELL') ? 'Waktu Jual / Exit' : 'Pantau Breakout') ?>
            </div>
        </div>
    </div>

    <!-- Card 2: Entry Price -->
    <div class="col-6 col-md-4 col-xl-2">
        <div class="app-stat-tile border-primary">
            <div class="app-label text-primary text-uppercase mb-2">Level Entry Ideal</div>
            <div class="h4 mb-1 fw-bold text-primary app-num">
                $<?= number_format((float) $analysis['entry_price'], 2) ?>
            </div>
            <div class="app-micro-note text-primary">
                Area: <strong class="text-dark"><?= Html::encode($analysis['entry_range']) ?></strong>
            </div>
        </div>
    </div>

    <!-- Card 3: Stop Loss -->
    <div class="col-6 col-md-4 col-xl-2">
        <div class="app-stat-tile border-danger">
            <div class="app-label text-danger text-uppercase mb-2">Stop Loss (Batas Risiko)</div>
            <div class="h4 mb-1 fw-bold text-danger app-num">
                $<?= number_format((float) $analysis['stop_loss'], 2) ?>
            </div>
            <div class="app-micro-note text-danger fw-semibold app-num">
                <?= \app\helpers\SvgHelper::icon('shield-x') ?> Batas Risiko: <strong>-<?= $analysis['stop_loss_pct'] ?>%</strong>
            </div>
        </div>
    </div>

    <!-- Card 4: Target Profit 1 -->
    <div class="col-6 col-md-4 col-xl-2">
        <div class="app-stat-tile border-success">
            <div class="app-label text-success text-uppercase mb-2">
                TP1 <?= !empty($analysis['tp_calibrated']) ? '(MFE)' : '' ?>
            </div>
            <div class="h4 mb-1 fw-bold text-success app-num">
                $<?= number_format((float) $analysis['target_1'], 2) ?>
            </div>
            <div class="app-micro-note text-success fw-semibold app-num">
                <?= \app\helpers\SvgHelper::icon('graph-up-arrow') ?> Gain: <strong>+<?= $analysis['target_1_pct'] ?>%</strong>
            </div>
        </div>
    </div>

    <!-- Card 5: Target Profit 2 & 3 -->
    <div class="col-6 col-md-4 col-xl-2">
        <div class="app-stat-tile border-success">
            <div class="app-label text-success text-uppercase mb-2">TP2 &amp; TP3</div>
            <div class="h5 mb-1 fw-bold text-success app-num">
                $<?= number_format((float) $analysis['target_2'], 2) ?> <span class="fs-6 fw-normal" style="color: #475569;">/ $<?= number_format($tp3, 2) ?></span>
            </div>
            <div class="app-micro-note text-success fw-semibold app-num">
                <?= \app\helpers\SvgHelper::icon('trophy') ?> +<?= $analysis['target_2_pct'] ?>% / +<?= $tp3Pct ?>%
            </div>
        </div>
    </div>

    <!-- Card 6: Risk / Reward Ratio & RVOL -->
    <div class="col-6 col-md-4 col-xl-2">
        <div class="app-stat-tile">
            <div class="app-label text-uppercase mb-2">Risk / Reward</div>
            <div class="h4 mb-1 fw-bold text-dark app-num">
                <?= $analysis['rr_ratio'] ?>x
            </div>
            <div class="app-micro-note app-num">
                RVOL: <strong class="text-dark"><?= $analysis['rvol'] ?>x</strong> (<?= Html::encode($analysis['volume_status']) ?>)
            </div>
        </div>
    </div>
</div>

<!-- Control Panel Walk-Forward Backtest & Adaptive Learning Candlestick -->
<div class="card border-0 shadow-sm mb-4" id="backtest-form-box">
    <div class="card-header app-card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.95rem;">
            <?= \app\helpers\SvgHelper::icon('sliders', ['class' => 'text-primary me-1']) ?> Parameter Setup Candlestick, Walk-Forward Backtest &amp; Adaptive Learning
        </h6>
        <span class="app-micro-note">Atur Grup Pola, Skor Keyakinan Minimum, &amp; Model TP lalu uji secara Walk-Forward atau jalankan Auto-Learning.</span>
    </div>
    <div class="card-body p-3 p-md-4">
        <form method="get" action="<?= Url::to(['/candlestick/detail']) ?>">
            <input type="hidden" name="symbol" value="<?= Html::encode($stock->symbol) ?>">
            <input type="hidden" name="timeframe" value="<?= $timeframe ?>">

            <div class="row app-grid-wide align-items-end">
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Grup Pola Candlestick</label>
                    <?= Html::dropDownList('patternGroup', $patternGroup, CandleLearningProfile::getPatternGroupLabels(), ['class' => 'form-select form-select-sm']) ?>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Min. Score</label>
                    <input type="number" name="btMinScore" min="40" max="95" class="form-control form-control-sm" value="<?= (int) $btMinScore ?>">
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Horizon Backtest</label>
                    <select name="btLookback" class="form-select form-select-sm">
                        <?php foreach ([150 => '150 Bar', 300 => '300 Bar (Standar)', 500 => '500 Bar (Panjang)'] as $lbVal => $lbLbl): ?>
                            <option value="<?= $lbVal ?>" <?= (int) $btLookback === $lbVal ? 'selected' : '' ?>><?= $lbLbl ?></option>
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
                        <option value="<?= CandlestickLearningService::MODE_QUICK ?>" <?= $learnMode === CandlestickLearningService::MODE_QUICK ? 'selected' : '' ?>>Quick Search</option>
                        <option value="<?= CandlestickLearningService::MODE_DEEP ?>" <?= $learnMode === CandlestickLearningService::MODE_DEEP ? 'selected' : '' ?>>Deep Multi-Horizon</option>
                    </select>
                </div>
                <div class="col-xl-2 col-md-4 col-6">
                    <label class="form-label mb-2">Filter Proteksi</label>
                    <div class="d-flex flex-column gap-2">
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="btTrendFilter" value="0">
                            <input class="form-check-input" type="checkbox" name="btTrendFilter" value="1" id="candleTrendChk" <?= $btTrendFilter ? 'checked' : '' ?>>
                            <label class="form-check-label" for="candleTrendChk">Trend MA50 Guard</label>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="btVolConfirm" value="0">
                            <input class="form-check-input" type="checkbox" name="btVolConfirm" value="1" id="candleVolChk" <?= $btVolConfirm ? 'checked' : '' ?>>
                            <label class="form-check-label" for="candleVolChk">Volume Confirm Filter</label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2 gap-md-3 mt-4 pt-3 border-top">
                <button type="submit" name="backtest" value="1" class="btn btn-primary btn-sm fw-bold px-4 shadow-sm">
                    <?= \app\helpers\SvgHelper::icon('play-fill') ?> Jalankan Backtest &amp; Latih Setup
                </button>
                <button type="submit" name="learn" value="1" class="btn btn-warning text-dark btn-sm fw-bold px-4 shadow-sm">
                    <?= \app\helpers\SvgHelper::icon('cpu') ?> Auto-Learning Setup Terbaik
                </button>
                <button type="submit" class="btn btn-outline-secondary btn-sm px-3">
                    Terapkan Parameter Live Saja
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Hasil Backtest & Adaptive Learning -->
<?php if ($runBacktest && $backtestResult !== null): ?>
    <?= $this->render('_backtest_section', [
        'backtestResult'  => $backtestResult,
        'recordedProfile' => $recordedProfile,
        'stock'           => $stock,
    ]) ?>
<?php endif; ?>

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
    'patternGroup'       => $patternGroup,
    'btMinScore'         => $btMinScore,
]) ?>

<div class="row app-grid-wide mb-4">
    <!-- Kolom Kiri (8 Kolom): Chart ECharts & Instruksi Eksekusi -->
    <div class="col-lg-8 col-12">
        <!-- Chart Candlestick & Volume Sub-chart -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0 fw-bold text-dark">
                    <?= \app\helpers\SvgHelper::icon('graph-up', ['class' => 'text-primary me-1']) ?> Chart Candlestick &amp; Volume Sub-chart
                </h5>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="badge bg-light text-dark border badge-readable">Candle Hijau/Merah: OHLC</span>
                    <span class="badge bg-light text-primary border badge-readable">Garis Biru: Entry</span>
                    <span class="badge bg-light text-danger border badge-readable">Garis Merah: SL</span>
                    <span class="badge bg-light text-success border badge-readable">Garis Hijau: TP</span>
                    <span class="badge bg-light text-dark border badge-readable">Garis Oranye: SMA20 Volume</span>
                </div>
            </div>
            <div class="card-body p-3 p-md-4">
                <div id="candlestick-echart" style="height: 520px; width: 100%;"></div>
            </div>
        </div>

        <!-- Panduan Eksekusi Waktu Beli & Waktu Jual -->
        <div class="card border-0 shadow-sm">
            <div class="card-header app-card-header">
                <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.96rem;">
                    <?= \app\helpers\SvgHelper::icon('compass', ['class' => 'text-primary me-1']) ?> Rekomendasi Waktu Transaksi &amp; Strategi Eksekusi
                </h6>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="alert alert-<?= $actionBadgeColor === 'warning text-dark' ? 'warning' : $actionBadgeColor ?> bg-opacity-10 border mb-4 p-3">
                    <h6 class="fw-bold mb-1" style="font-size: 0.94rem;">
                        <?= \app\helpers\SvgHelper::icon('info-circle-fill', ['class' => 'me-1']) ?> Panduan Timing:
                    </h6>
                    <p class="mb-0 fw-medium" style="font-size: 0.9rem; line-height: 1.6; color: #1e293b;">
                        <?= Html::encode($analysis['timing_advice']) ?>
                    </p>
                </div>

                <div class="row app-grid-wide">
                    <div class="col-md-6">
                        <div class="app-stat-tile">
                            <h6 class="fw-bold text-success mb-2" style="font-size: 0.94rem;">
                                <?= \app\helpers\SvgHelper::icon('box-arrow-in-down-right') ?> Langkah Waktu Beli (Entry Strategy):
                            </h6>
                            <p class="mb-2" style="font-size: 0.875rem; line-height: 1.6; color: #1e293b;">
                                <?= Html::encode($analysis['entry_advice']) ?>
                            </p>
                            <ul class="list-unstyled mb-0 app-micro-note d-flex flex-column gap-1">
                                <li>&bull; Jangan mengejar harga (*chasing*) jika sudah melompat lebih dari 2% di atas level entry.</li>
                                <li>&bull; Pastikan volume saat menembus level High lebih tinggi dari volume bar sebelumnya.</li>
                            </ul>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="app-stat-tile">
                            <h6 class="fw-bold text-danger mb-2" style="font-size: 0.94rem;">
                                <?= \app\helpers\SvgHelper::icon('box-arrow-up-right') ?> Langkah Waktu Jual (Exit &amp; Proteksi Modal):
                            </h6>
                            <p class="mb-2" style="font-size: 0.875rem; line-height: 1.6; color: #1e293b;">
                                <?= Html::encode($analysis['exit_advice']) ?>
                            </p>
                            <ul class="list-unstyled mb-0 app-micro-note d-flex flex-column gap-1">
                                <li>&bull; Lakukan penjualan parsial (50%) di TP1 ($<?= number_format((float) $analysis['target_1'], 2) ?>).</li>
                                <li>&bull; Geser stop loss ke titik impas (*Breakeven SL*) untuk mengunci posisi tanpa risiko (*free-ride*).</li>
                                <li>&bull; Jual 100% sisa posisi jika menyentuh Stop Loss pada $<?= number_format((float) $analysis['stop_loss'], 2) ?>.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Kolom Kanan (4 Kolom): Analisa Volume Mendalam & Anatomi Candle -->
    <div class="col-lg-4 col-12">
        <!-- Panel 1: Analisa Konfirmasi Volume Mendalam -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header app-card-header">
                <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.96rem;">
                    <?= \app\helpers\SvgHelper::icon('activity', ['class' => 'text-primary me-1']) ?> Analisa Konfirmasi Volume
                </h6>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                    <span class="app-label">Status Konfirmasi:</span>
                    <span class="badge <?= $analysis['volume_badge'] ?> badge-readable">
                        <?= Html::encode($analysis['volume_strength_label']) ?>
                    </span>
                </div>

                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                    <span class="app-label">Relative Volume (RVOL):</span>
                    <span class="fw-bold fs-5 text-dark app-num"><?= $analysis['rvol'] ?>x SMA20</span>
                </div>

                <div class="progress mb-3" style="height: 10px;">
                    <?php
                    $volWidth = min(100, (int) round(($analysis['rvol'] / 3.0) * 100));
                    $volColor = $analysis['rvol'] >= 2.0 ? 'bg-success' : ($analysis['rvol'] >= 1.2 ? 'bg-primary' : ($analysis['rvol'] >= 0.85 ? 'bg-info' : 'bg-warning'));
                    ?>
                    <div class="progress-bar <?= $volColor ?> progress-bar-striped progress-bar-animated"
                         role="progressbar"
                         style="width: <?= $volWidth ?>%;">
                    </div>
                </div>

                <div class="p-3 bg-light rounded border mb-3">
                    <div class="fw-bold mb-1 <?= $analysis['volume_supports_bullish'] ? 'text-success' : 'text-danger' ?>" style="font-size: 0.88rem;">
                        <?php if ($analysis['volume_supports_bullish']): ?>
                            <?= \app\helpers\SvgHelper::icon('check-circle-fill') ?> Volume MENDUKUNG Kenaikan Saham
                        <?php else: ?>
                            <?= \app\helpers\SvgHelper::icon('exclamation-triangle-fill') ?> Volume TIDAK CUKUP Mendukung
                        <?php endif; ?>
                    </div>
                    <p class="app-micro-note mb-0">
                        <?= Html::encode($analysis['volume_verdict']) ?>
                    </p>
                </div>

                <div class="row app-grid-wide text-center">
                    <div class="col-6">
                        <div class="app-stat-tile">
                            <span class="app-micro-note d-block mb-1">Volume Bar Pola</span>
                            <span class="fw-bold text-dark app-num"><?= number_format((int) $analysis['volume']) ?></span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="app-stat-tile">
                            <span class="app-micro-note d-block mb-1">SMA20 Rata-rata</span>
                            <span class="fw-bold text-dark app-num"><?= number_format((int) $analysis['volume_sma20']) ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Panel 2: Anatomi Candlestick yang Terdeteksi -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header app-card-header">
                <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.96rem;">
                    <?= \app\helpers\SvgHelper::icon('aspect-ratio', ['class' => 'text-primary me-1']) ?> Anatomi Candlestick: <?= Html::encode($analysis['pattern_name']) ?>
                </h6>
            </div>
            <div class="card-body p-3 p-md-4">
                <p class="mb-3" style="font-size: 0.875rem; line-height: 1.6; color: #334155;">
                    <?= Html::encode($analysis['pattern_description']) ?>
                </p>

                <div class="table-responsive">
                    <table class="table table-borderless app-kv-table align-middle mb-0">
                        <tbody>
                            <tr class="border-bottom">
                                <td>Open:</td>
                                <td class="fw-bold text-end app-num">$<?= number_format((float) $analysis['candle_anatomy']['open'], 2) ?></td>
                            </tr>
                            <tr class="border-bottom">
                                <td>High:</td>
                                <td class="fw-bold text-end text-success app-num">$<?= number_format((float) $analysis['candle_anatomy']['high'], 2) ?></td>
                            </tr>
                            <tr class="border-bottom">
                                <td>Low:</td>
                                <td class="fw-bold text-end text-danger app-num">$<?= number_format((float) $analysis['candle_anatomy']['low'], 2) ?></td>
                            </tr>
                            <tr class="border-bottom">
                                <td>Close:</td>
                                <td class="fw-bold text-end app-num">$<?= number_format((float) $analysis['candle_anatomy']['close'], 2) ?></td>
                            </tr>
                            <tr class="border-bottom">
                                <td>Persentase Body:</td>
                                <td class="fw-bold text-end app-num"><?= $analysis['candle_anatomy']['body_pct'] ?>% dari total range</td>
                            </tr>
                            <tr class="border-bottom">
                                <td>Ekor Atas (Upper Wick):</td>
                                <td class="fw-bold text-end app-num"><?= $analysis['candle_anatomy']['upper_wick_pct'] ?>%</td>
                            </tr>
                            <tr>
                                <td>Ekor Bawah (Lower Wick):</td>
                                <td class="fw-bold text-end app-num"><?= $analysis['candle_anatomy']['lower_wick_pct'] ?>%</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Panel 2b: 7-Component Score Matrix Breakdown -->
        <?php if (!empty($analysis['score_matrix'])): ?>
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header app-card-header d-flex justify-content-between align-items-center gap-2">
                    <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.96rem;">
                        <?= \app\helpers\SvgHelper::icon('bar-chart-steps', ['class' => 'text-primary me-1']) ?> Matriks Skor 7-Komponen (100%)
                    </h6>
                    <span class="badge badge-readable app-num bg-<?= ($analysis['setup_quality'] ?? '') === 'EXCELLENT' ? 'success' : (($analysis['setup_quality'] ?? '') === 'STRONG' ? 'primary' : 'warning text-dark') ?>">
                        Total: <?= $analysis['confidence_score'] ?>/100
                    </span>
                </div>
                <div class="card-body p-3 p-md-4 d-flex flex-column gap-3">
                    <div>
                        <div class="d-flex justify-content-between mb-1" style="font-size: 0.86rem;">
                            <span>1. Kualitas Pola (20%):</span>
                            <strong class="app-num"><?= $analysis['score_matrix']['pattern_quality'] ?>/100</strong>
                        </div>
                        <div class="progress" style="height: 6px;">
                            <div class="progress-bar bg-primary" style="width: <?= $analysis['score_matrix']['pattern_quality'] ?>%;"></div>
                        </div>
                    </div>

                    <div>
                        <div class="d-flex justify-content-between mb-1" style="font-size: 0.86rem;">
                            <span>2. Konfirmasi Volume (20%):</span>
                            <strong class="app-num"><?= $analysis['score_matrix']['volume'] ?>/100</strong>
                        </div>
                        <div class="progress" style="height: 6px;">
                            <div class="progress-bar bg-success" style="width: <?= $analysis['score_matrix']['volume'] ?>%;"></div>
                        </div>
                    </div>

                    <div>
                        <div class="d-flex justify-content-between mb-1" style="font-size: 0.86rem;">
                            <span>3. Arah &amp; Konteks Tren (15%):</span>
                            <strong class="app-num"><?= $analysis['score_matrix']['trend'] ?>/100</strong>
                        </div>
                        <div class="progress" style="height: 6px;">
                            <div class="progress-bar bg-info" style="width: <?= $analysis['score_matrix']['trend'] ?>%;"></div>
                        </div>
                    </div>

                    <div>
                        <div class="d-flex justify-content-between mb-1" style="font-size: 0.86rem;">
                            <span>4. Lokasi S/R &amp; Fib Golden Pocket (15%):</span>
                            <strong class="app-num"><?= $analysis['score_matrix']['location'] ?>/100</strong>
                        </div>
                        <div class="progress" style="height: 6px;">
                            <div class="progress-bar bg-warning" style="width: <?= $analysis['score_matrix']['location'] ?>%;"></div>
                        </div>
                    </div>

                    <div>
                        <div class="d-flex justify-content-between mb-1" style="font-size: 0.86rem;">
                            <span>5. Keselarasan Multi-Timeframe 1D (15%):</span>
                            <strong class="app-num"><?= $analysis['score_matrix']['mtf'] ?>/100</strong>
                        </div>
                        <div class="progress" style="height: 6px;">
                            <div class="progress-bar bg-dark" style="width: <?= $analysis['score_matrix']['mtf'] ?>%;"></div>
                        </div>
                    </div>

                    <div>
                        <div class="d-flex justify-content-between mb-1" style="font-size: 0.86rem;">
                            <span>6. Price Action / Next Candle (10%):</span>
                            <strong class="app-num"><?= $analysis['score_matrix']['price_action'] ?>/100</strong>
                        </div>
                        <div class="progress" style="height: 6px;">
                            <div class="progress-bar bg-secondary" style="width: <?= $analysis['score_matrix']['price_action'] ?>%;"></div>
                        </div>
                    </div>

                    <div>
                        <div class="d-flex justify-content-between mb-1" style="font-size: 0.86rem;">
                            <span>7. Konteks Volatilitas ATR (5%):</span>
                            <strong class="app-num"><?= $analysis['score_matrix']['volatility'] ?>/100</strong>
                        </div>
                        <div class="progress" style="height: 6px;">
                            <div class="progress-bar bg-secondary" style="width: <?= $analysis['score_matrix']['volatility'] ?>%;"></div>
                        </div>
                    </div>

                    <div class="p-3 bg-light rounded border text-center fw-semibold text-dark" style="font-size: 0.875rem;">
                        Keputusan: <?= Html::encode($analysis['decision_label'] ?? '') ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Panel 3: 6-Point Checklist Konfirmasi Sinyal -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header app-card-header">
                <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.96rem;">
                    <?= \app\helpers\SvgHelper::icon('shield-check', ['class' => 'text-success me-1']) ?> 6-Point Checklist Sinyal
                </h6>
            </div>
            <div class="card-body p-3 p-md-4">
                <ul class="list-group list-group-flush app-checklist">
                    <?php foreach ($analysis['checklist'] as $item): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-start">
                            <div>
                                <div class="fw-bold mb-1 <?= $item['pass'] ? 'text-dark' : '' ?>" style="font-size: 0.9rem; <?= empty($item['pass']) ? 'color: #475569;' : '' ?>">
                                    <?= Html::encode($item['title']) ?>
                                </div>
                                <div class="app-micro-note">
                                    <?= Html::encode($item['desc']) ?>
                                </div>
                            </div>
                            <span class="flex-shrink-0">
                                <?php if ($item['pass']): ?>
                                    <?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'text-success fs-5']) ?>
                                <?php else: ?>
                                    <?= \app\helpers\SvgHelper::icon('x-circle', ['class' => 'text-secondary fs-5']) ?>
                                <?php endif; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Kalkulator Ukuran Posisi & Multi-Target TP (TP1 / TP2 / TP3) -->
<div class="card border-0 shadow-sm mb-4" id="candle-position-calculator">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h6 class="mb-0 fw-bold text-dark" style="font-size: 0.98rem;">
            <?= \app\helpers\SvgHelper::icon('calculator', ['class' => 'text-primary me-1']) ?> Kalkulator Ukuran Posisi &amp; Multi-Target TP (TP1 / TP2 / TP3)
        </h6>
        <span class="badge bg-light text-dark border badge-readable">Simulasi Manajemen Risiko Otomatis</span>
    </div>
    <div class="card-body p-3 p-md-4">
        <div class="row app-grid-wide mb-3">
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Total Modal Trading</label>
                <input type="number" id="candleCalcCapital" class="form-control form-control-sm" value="10000" min="10" step="100">
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Risiko / Trade (%)</label>
                <input type="number" id="candleCalcRiskPct" class="form-control form-control-sm" value="1.5" min="0.1" max="10" step="0.1">
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Harga Entry</label>
                <input type="number" id="candleCalcEntry" class="form-control form-control-sm" value="<?= round((float) $analysis['entry_price'], 2) ?>" step="0.01">
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <label class="form-label mb-2">Stop Loss</label>
                <input type="number" id="candleCalcSl" class="form-control form-control-sm" value="<?= round((float) $analysis['stop_loss'], 2) ?>" step="0.01">
            </div>
            <div class="col-xl-4 col-md-8 col-12">
                <label class="form-label mb-2">Skema Realisasi Target Profit</label>
                <select id="candleCalcTpScheme" class="form-select form-select-sm">
                    <option value="tp1">TP1 Konservatif ($<?= number_format((float) $analysis['target_1'], 2) ?> | +<?= number_format((float) $analysis['target_1_pct'], 1) ?>%)</option>
                    <option value="tp2" selected>TP2 Seimbang ($<?= number_format((float) $analysis['target_2'], 2) ?> | +<?= number_format((float) $analysis['target_2_pct'], 1) ?>%)</option>
                    <option value="tp3">TP3 Agresif ($<?= number_format($tp3, 2) ?> | +<?= number_format($tp3Pct, 1) ?>%)</option>
                    <option value="split">Split Scaling 40% TP1 / 40% TP2 / 20% TP3</option>
                </select>
            </div>
        </div>

        <div class="row app-grid-wide mt-2 pt-3 border-top">
            <div class="col-lg-3 col-6">
                <div class="app-stat-tile text-center">
                    <div class="app-label mb-2">MAKS. RISIKO NOMINAL</div>
                    <div class="h4 mb-0 fw-bold text-danger app-num" id="candleCalcRiskVal">-</div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="app-stat-tile text-center">
                    <div class="app-label mb-2">UKURAN POSISI DISARANKAN</div>
                    <div class="h4 mb-1 fw-bold text-primary app-num" id="candleCalcQtyVal">-</div>
                    <div class="app-micro-note fw-semibold app-num" id="candleCalcPosVal">-</div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="app-stat-tile text-center">
                    <div class="app-label mb-2">POTENSI PROFIT</div>
                    <div class="h4 mb-0 fw-bold text-success app-num" id="candleCalcProfitVal">-</div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="app-stat-tile text-center">
                    <div class="app-label mb-2">RISK : REWARD SKEMA</div>
                    <div class="h4 mb-0 fw-bold text-dark app-num" id="candleCalcRrVal">-</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    var tp1 = <?= json_encode((float) $analysis['target_1']) ?>;
    var tp2 = <?= json_encode((float) $analysis['target_2']) ?>;
    var tp3 = <?= json_encode($tp3) ?>;

    function recalcCandlePos() {
        var capital = parseFloat(document.getElementById('candleCalcCapital').value) || 0;
        var riskPct = parseFloat(document.getElementById('candleCalcRiskPct').value) || 0;
        var entry = parseFloat(document.getElementById('candleCalcEntry').value) || 0;
        var sl = parseFloat(document.getElementById('candleCalcSl').value) || 0;
        var scheme = document.getElementById('candleCalcTpScheme').value;

        var riskBudget = capital * (riskPct / 100);
        var riskPerUnit = Math.max(0.01, Math.abs(entry - sl));
        var units = Math.max(0, Math.floor(riskBudget / riskPerUnit));
        var posCost = units * entry;

        var targetPx = tp2;
        if (scheme === 'tp1') targetPx = tp1;
        else if (scheme === 'tp3') targetPx = tp3;
        else if (scheme === 'split') targetPx = (tp1 * 0.4) + (tp2 * 0.4) + (tp3 * 0.2);

        var rewardPerUnit = (tp1 >= entry) ? Math.max(0, targetPx - entry) : Math.max(0, entry - targetPx);
        var estProfit = units * rewardPerUnit;
        var rr = riskPerUnit > 0 ? (rewardPerUnit / riskPerUnit) : 0;

        document.getElementById('candleCalcRiskVal').textContent = riskBudget.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('candleCalcQtyVal').textContent = units.toLocaleString() + ' unit';
        document.getElementById('candleCalcPosVal').textContent = 'Nilai: ' + posCost.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('candleCalcProfitVal').textContent = '+' + estProfit.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.getElementById('candleCalcRrVal').textContent = '1 : ' + rr.toFixed(2);
    }

    ['candleCalcCapital', 'candleCalcRiskPct', 'candleCalcEntry', 'candleCalcSl', 'candleCalcTpScheme'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', recalcCandlePos);
            el.addEventListener('change', recalcCandlePos);
        }
    });
    recalcCandlePos();
})();
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const chartDom = document.getElementById('candlestick-echart');
    if (!chartDom || typeof echarts === 'undefined') return;

    const myChart = echarts.init(chartDom);
    const dates = <?= json_encode($dates) ?>;
    const ohlc = <?= json_encode($ohlc) ?>;
    const volData = <?= json_encode($volData) ?>;
    const sma20VolData = <?= json_encode($sma20VolData) ?>;
    const markLines = <?= json_encode($markLines) ?>;
    const markPoints = <?= json_encode($markPoints) ?>;

    const option = {
        animation: true,
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'cross' }
        },
        legend: {
            data: ['Price Candlestick', 'Volume Bar', 'SMA 20 Volume'],
            top: 5
        },
        grid: [
            { left: '55', right: '110', top: '40', height: '62%' },
            { left: '55', right: '110', top: '75%', height: '16%' }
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
                axisLabel: { show: false }
            }
        ],
        yAxis: [
            {
                scale: true,
                splitArea: { show: true }
            },
            {
                scale: true,
                gridIndex: 1,
                splitNumber: 2,
                axisLabel: { show: false },
                splitLine: { show: false }
            }
        ],
        dataZoom: [
            { type: 'inside', xAxisIndex: [0, 1], start: 30, end: 100 },
            { show: true, xAxisIndex: [0, 1], type: 'slider', top: '93%', start: 30, end: 100 }
        ],
        series: [
            {
                name: 'Price Candlestick',
                type: 'candlestick',
                data: ohlc,
                itemStyle: {
                    color: '#26a69a',
                    color0: '#ef5350',
                    borderColor: '#26a69a',
                    borderColor0: '#ef5350'
                },
                markLine: {
                    symbol: 'none',
                    data: markLines
                },
                markPoint: {
                    data: markPoints
                }
            },
            {
                name: 'Volume Bar',
                type: 'bar',
                xAxisIndex: 1,
                yAxisIndex: 1,
                data: volData
            },
            {
                name: 'SMA 20 Volume',
                type: 'line',
                xAxisIndex: 1,
                yAxisIndex: 1,
                data: sma20VolData,
                smooth: true,
                lineStyle: {
                    color: '#f59e0b',
                    width: 1.5
                },
                symbol: 'none'
            }
        ]
    };

    myChart.setOption(option);
    window.addEventListener('resize', function () {
        myChart.resize();
    });
});
</script>
