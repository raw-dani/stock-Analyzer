<?php

/** @var yii\web\View $this */
/** @var app\models\Stock|null $stock */
/** @var array|null $singleStockResult */
/** @var array|null $livePlan */
/** @var array|null $learningResult */
/** @var app\models\AccLearningProfile|null $bestLearned */
/** @var bool $autoAppliedLearned */
/** @var app\models\AccLearningProfile|null $recordedProfile */
/** @var app\models\AccLearningProfile[] $leaderboard */
/** @var app\models\AccLearningProfile[] $bySetup */
/** @var array<int, app\models\AccLearningProfile|null> $crossTfSummary */
/** @var array $singleResult */
/** @var array $comparisonResults */
/** @var array $timeframes */
/** @var int $timeframe */
/** @var bool $runLearn */
/** @var string $learnMode */
/** @var bool $runBacktest */
/** @var int $btLookback */
/** @var string $btTpModel */
/** @var bool $btTrendFilter */
/** @var array $params */

use app\assets\ChartAsset;
use app\services\AccLearningService;
use app\services\AccumulationBacktestService;
use app\services\BacktestMetricsHelper;
use yii\bootstrap5\Html;
use yii\helpers\Url;

ChartAsset::register($this);

$stock              = $stock ?? null;
$singleStockResult  = $singleStockResult ?? null;
$livePlan           = $livePlan ?? null;
$learningResult     = $learningResult ?? null;
$bestLearned        = $bestLearned ?? null;
$autoAppliedLearned = (bool) ($autoAppliedLearned ?? false);
$recordedProfile    = $recordedProfile ?? null;
$leaderboard        = $leaderboard ?? [];
$bySetup            = $bySetup ?? [];
$crossTfSummary     = $crossTfSummary ?? [];
$singleResult       = $singleResult ?? ['test' => [], 'train' => [], 'params' => [], 'sampleTrades' => []];
$comparisonResults  = $comparisonResults ?? [];
$timeframes         = $timeframes ?? AccumulationBacktestService::getTimeframes();
$timeframe          = (int) ($timeframe ?? AccumulationBacktestService::TIMEFRAME_1D);
$runLearn           = (bool) ($runLearn ?? false);
$learnMode          = (string) ($learnMode ?? AccLearningService::MODE_QUICK);
$runBacktest        = (bool) ($runBacktest ?? false);
$btLookback         = (int) ($btLookback ?? 300);
$btTpModel          = (isset($btTpModel) && is_string($btTpModel) && $btTpModel !== '') ? $btTpModel : 'balanced';
$btTrendFilter      = (bool) ($btTrendFilter ?? true);
$params             = array_merge([
    'symbol'      => '',
    'exchange'    => '',
    'rvol'        => 1.5,
    'cmf'         => 0.05,
    'persistence' => 2,
    'netBuyDays'  => 5,
    'obvSlope'    => 10,
    'accWindow'   => 10,
    'feePct'      => 0.30,
    'slippagePct' => 0.10,
    'splitRatio'  => 0.70,
    'maxStocks'   => 30,
], is_array($params ?? null) ? $params : []);

$tfLabels  = [1 => '1H', 2 => '2H', 4 => '4H', 24 => '1D'];
$activeTf  = $tfLabels[$timeframe] ?? '1D';

$this->title = $stock !== null
    ? "Backtest & Adaptive Learning Akumulasi: {$stock->symbol} ({$activeTf})"
    : 'Backtest Strategi & Adaptive Learning — Accumulation Scanner';
$this->params['breadcrumbs'][] = ['label' => 'Stock Scanner', 'url' => ['index']];
$this->params['breadcrumbs'][] = $stock !== null ? $stock->symbol : 'Backtest & Learning';

// Tentukan data scorecard aktif: Single Stock Walk-Forward (TP Engine) atau Portofolio
$isSingleMode = ($stock !== null && !empty($singleStockResult['success']));
$testStats  = $isSingleMode ? ($singleStockResult['test'] ?? []) : ($singleResult['test'] ?? []);
$trainStats = $isSingleMode ? ($singleStockResult['train'] ?? []) : ($singleResult['train'] ?? []);
$btParams   = $isSingleMode ? ($singleStockResult['params'] ?? []) : ($singleResult['params'] ?? []);
$recentRows = $isSingleMode ? ($singleStockResult['recentTrades'] ?? []) : ($singleResult['sampleTrades'] ?? []);
?>

<!-- Hero Header -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
            <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 780px;">
                <div class="app-hero-icon text-primary bg-primary bg-opacity-10 flex-shrink-0">
                    <?= \app\helpers\SvgHelper::icon('graph-up-arrow') ?>
                </div>
                <div>
                    <h1 class="app-hero-title mb-2 d-flex flex-wrap align-items-center gap-2">
                        <?php if ($stock !== null): ?>
                            <span>Backtest &amp; Adaptive Learning Akumulasi: <span class="text-primary"><?= Html::encode($stock->symbol) ?></span></span>
                            <span class="badge bg-secondary badge-readable"><?= Html::encode($activeTf) ?></span>
                        <?php else: ?>
                            <span>Backtest Strategi Akumulasi &amp; Adaptive Learning</span>
                        <?php endif; ?>
                    </h1>
                    <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                        Validasi <strong>Walk-Forward (In-Sample Train / Out-of-Sample Test)</strong> dengan mesin exit menunggu hingga TP1 / Trailing BEP / Stop Loss (tanpa pemotongan paksa 20 bar) &amp; kalibrasi target profit empiris MFE.
                    </p>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                <?php if ($stock !== null): ?>
                    <div class="btn-group-tf btn-group btn-group-sm p-1 bg-light rounded-pill border shadow-sm flex-wrap" role="group" aria-label="Pilih Timeframe">
                        <?php foreach ([1 => '1H', 2 => '2H', 4 => '4H', 24 => '1D'] as $tfVal => $tfName): ?>
                            <?= Html::a(
                                $tfName,
                                ['/scanner/backtest', 'symbol' => $stock->symbol, 'timeframe' => $tfVal],
                                ['class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ($timeframe === $tfVal ? 'active' : '')]
                            ) ?>
                        <?php endforeach; ?>
                    </div>
                    <?= Html::a(
                        \app\helpers\SvgHelper::icon('lightning-charge-fill') . ' Quick Learning',
                        ['/scanner/backtest', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'btLookback' => $btLookback, 'learn' => 1, 'learnMode' => 'quick'],
                        ['class' => 'btn btn-sm btn-warning text-dark fw-bold shadow-sm px-3']
                    ) ?>
                <?php endif; ?>
                <a href="<?= Url::to(['/scanner/index']) ?>" class="btn btn-outline-secondary btn-sm shadow-sm px-3">
                    <?= \app\helpers\SvgHelper::icon('arrow-left') ?> Kembali ke Scanner
                </a>
            </div>
        </div>
    </div>
</div>

<?php if ($stock === null): ?>
    <!-- Quick Stock Picker untuk Masuk ke Mode Single-Stock Learning & Kalibrasi TP -->
    <div class="alert alert-light border border-primary border-start border-4 shadow-sm p-3 p-md-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div style="font-size: 0.9rem; color: #1e293b; line-height: 1.55;">
            <strong>💡 Mode Portofolio Saat Ini Aktif.</strong> Pilih kode saham spesifik untuk membuka <strong>Live Calibrated Trading Plan (TP1/TP2/TP3)</strong>, <strong>6-Point Checklist</strong>, <strong>Position Calculator</strong>, &amp; <strong>Adaptive Learning Lintas Timeframe</strong>:
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach (['NVDA', 'AAPL', 'MSFT', 'AMD', 'META', 'TSLA'] as $qSym): ?>
                <?= Html::a(
                    $qSym,
                    ['/scanner/backtest', 'symbol' => $qSym, 'timeframe' => 24],
                    ['class' => 'btn btn-sm btn-outline-primary fw-semibold px-3']
                ) ?>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($stock !== null && $autoAppliedLearned && $bestLearned !== null): ?>
    <div class="alert alert-success border-success bg-success bg-opacity-10 d-flex flex-wrap justify-content-between align-items-center gap-3 p-3 p-md-4 mb-4">
        <div class="d-flex flex-wrap align-items-center gap-2" style="color: #1e293b;">
            <strong>✨ Setup Optimal Terpelajari Diterapkan Otomatis:</strong>
            <span class="badge bg-primary badge-readable"><?= Html::encode($bestLearned->getSetupLabel()) ?></span>
            <span>&bull; Model TP:</span>
            <span class="badge bg-info text-dark badge-readable"><?= Html::encode(BacktestMetricsHelper::getTpLabel((string) $bestLearned->tp_model)) ?></span>
            <span>&bull; Trend MA50:</span>
            <span class="badge badge-readable bg-<?= $bestLearned->trend_filter ? 'success' : 'secondary' ?>"><?= $bestLearned->trend_filter ? 'ON' : 'OFF' ?></span>
            <span class="app-num">&bull; Kepastian: <strong><?= number_format((float) $bestLearned->certainty_score, 1) ?>%</strong> (diuji <?= (int) $bestLearned->backtest_count ?>x)</span>
        </div>
        <?= Html::a(
            'Reset ke Default',
            ['/scanner/backtest', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'useDefault' => 1],
            ['class' => 'btn btn-sm btn-outline-dark px-3']
        ) ?>
    </div>
<?php endif; ?>

<?php if ($livePlan !== null): ?>
    <!-- Konteks Indikator & Quick Rebound Pill -->
    <div class="d-flex flex-wrap gap-2 mb-4">
        <span class="badge badge-readable app-num bg-<?= !empty($livePlan['is_above_ema20']) ? 'success' : 'secondary' ?>">
            EMA20: <?= !empty($livePlan['ema20']) ? '$' . number_format((float) $livePlan['ema20'], 2) : '-' ?>
        </span>
        <span class="badge badge-readable app-num bg-<?= !empty($livePlan['is_above_ma50']) ? 'success' : 'secondary' ?>">
            MA50: <?= !empty($livePlan['ma50']) ? '$' . number_format((float) $livePlan['ma50'], 2) : '-' ?>
        </span>
        <span class="badge badge-readable app-num bg-light text-dark border">
            ATR: $<?= number_format((float) ($livePlan['atr'] ?? 0), 2) ?> (<?= number_format((float) ($livePlan['atr_pct'] ?? 0), 2) ?>%)
        </span>
        <span class="badge badge-readable app-num bg-light text-dark border">
            RVOL: <strong><?= number_format((float) $livePlan['rvol'], 2) ?>x</strong>
            &bull; CMF: <strong><?= ($livePlan['cmf'] >= 0 ? '+' : '') . number_format((float) $livePlan['cmf'], 2) ?></strong>
            &bull; Buy Ratio: <strong><?= number_format((float) $livePlan['buy_ratio_pct'], 1) ?>%</strong>
        </span>
        <?php if (!empty($livePlan['is_quick_rebound'])): ?>
            <span class="badge badge-readable bg-primary app-num">⚡ Quick Rebound +3% (Score <?= (int) ($livePlan['quick_rebound_score'] ?? 0) ?>)</span>
        <?php endif; ?>
        <?php if (!empty($livePlan['is_fallback_tf'])): ?>
            <span class="badge badge-readable bg-warning text-dark">Fallback 1D (Data Intraday Terbatas)</span>
        <?php endif; ?>
        <span class="badge badge-readable bg-info-subtle text-dark border">
            <?= Html::encode((string) ($livePlan['tp_source'] ?? 'Accumulation ATR/Risk')) ?>
        </span>
    </div>

    <!-- 6-Card Live Trading Plan (Entry, SL, TP1, TP2, TP3, R:R) -->
    <div class="row app-grid-wide mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-indigo">
                <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label text-primary text-uppercase mb-2">Harga Entry</div>
                        <div class="h4 mb-0 fw-bold text-primary app-num">$<?= number_format((float) $livePlan['entry_price'], 2) ?></div>
                    </div>
                    <div class="app-micro-note app-num">
                        Close <?= Html::encode($livePlan['last_date']) ?> (<?= ($livePlan['change_pct'] >= 0 ? '+' : '') . number_format((float) $livePlan['change_pct'], 2) ?>%)
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-rose">
                <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label text-danger text-uppercase mb-2">Stop Loss (SL)</div>
                        <div class="h4 mb-0 fw-bold text-danger app-num">$<?= number_format((float) $livePlan['stop_loss'], 2) ?></div>
                    </div>
                    <div class="app-micro-note text-danger app-num">
                        Risiko Maks: <strong>-<?= number_format((float) $livePlan['stop_loss_pct'], 2) ?>%</strong>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-emerald">
                <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label text-success text-uppercase mb-2">TP1 Konservatif</div>
                        <div class="h4 mb-0 fw-bold text-success app-num">$<?= number_format((float) $livePlan['target_1'], 2) ?></div>
                    </div>
                    <div class="app-micro-note text-success app-num">
                        Gain: <strong>+<?= number_format((float) $livePlan['target_1_pct'], 2) ?>%</strong> (50% Partial + BEP)
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-emerald">
                <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label text-success text-uppercase mb-2">TP2 Seimbang</div>
                        <div class="h4 mb-0 fw-bold text-success app-num">$<?= number_format((float) $livePlan['target_2'], 2) ?></div>
                    </div>
                    <div class="app-micro-note text-success app-num">
                        Gain: <strong>+<?= number_format((float) $livePlan['target_2_pct'], 2) ?>%</strong> (Core Exit)
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-cyan">
                <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label text-cyan text-uppercase mb-2">TP3 Runner</div>
                        <div class="h4 mb-0 fw-bold text-primary app-num">$<?= number_format((float) $livePlan['target_3'], 2) ?></div>
                    </div>
                    <div class="app-micro-note app-num d-flex flex-wrap align-items-center gap-1">
                        <span>Gain: <strong class="text-success">+<?= number_format((float) $livePlan['target_3_pct'], 2) ?>%</strong></span>
                        <?php if (!empty($livePlan['tp_calibrated'])): ?>
                            <span class="badge bg-success badge-readable">MFE Calibrated</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-amber">
                <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label text-warning-emphasis text-uppercase mb-2">Risk : Reward</div>
                        <div class="h4 mb-0 fw-bold text-dark app-num">1 : <?= number_format((float) $livePlan['rr_ratio'], 2) ?></div>
                    </div>
                    <div class="app-micro-note">
                        Model TP: <strong class="text-dark"><?= Html::encode(ucfirst($btTpModel)) ?></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Checklist 6-Poin & Position Sizing Calculator -->
    <div class="row app-grid-wide mb-4">
        <div class="col-lg-5 col-12">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header app-card-header">
                    <h6 class="mb-0 fw-bold text-dark">
                        <?= \app\helpers\SvgHelper::icon('shield-check', ['class' => 'text-success me-1']) ?> 6-Point Accumulation Checklist
                    </h6>
                </div>
                <div class="card-body p-3 p-md-4">
                    <ul class="list-group list-group-flush app-checklist">
                        <?php foreach ($livePlan['checklist'] as $item): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-bold mb-1 <?= $item['pass'] ? 'text-dark' : 'text-secondary' ?>" style="font-size: 0.9rem;"><?= Html::encode($item['title']) ?></div>
                                    <div class="app-micro-note"><?= Html::encode($item['desc']) ?></div>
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

        <div class="col-lg-7 col-12">
            <div class="card border-0 shadow-sm h-100" id="acc-position-calculator">
                <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h6 class="mb-0 fw-bold text-dark">
                        <?= \app\helpers\SvgHelper::icon('calculator', ['class' => 'text-primary me-1']) ?> Kalkulator Ukuran Posisi &amp; Multi-Target TP (TP1 / TP2 / TP3)
                    </h6>
                    <span class="badge bg-light text-dark border badge-readable">Manajemen risiko berbasis Modal &amp; SL</span>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div class="row app-grid-wide mb-3">
                        <div class="col-sm-6 col-md-3 col-12">
                            <label class="form-label mb-2">Total Modal</label>
                            <input type="number" id="accCalcCapital" class="form-control form-control-sm" value="10000" min="10" step="100">
                        </div>
                        <div class="col-sm-6 col-md-3 col-12">
                            <label class="form-label mb-2">Risiko / Trade (%)</label>
                            <input type="number" id="accCalcRiskPct" class="form-control form-control-sm" value="1.5" min="0.1" max="10" step="0.1">
                        </div>
                        <div class="col-sm-6 col-md-3 col-12">
                            <label class="form-label mb-2">Harga Entry</label>
                            <input type="number" id="accCalcEntry" class="form-control form-control-sm" value="<?= round((float) $livePlan['entry_price'], 2) ?>" step="0.01">
                        </div>
                        <div class="col-sm-6 col-md-3 col-12">
                            <label class="form-label mb-2">Stop Loss</label>
                            <input type="number" id="accCalcSl" class="form-control form-control-sm" value="<?= round((float) $livePlan['stop_loss'], 2) ?>" step="0.01">
                        </div>
                        <div class="col-12">
                            <label class="form-label mb-2">Skema Realisasi Target Profit</label>
                            <select id="accCalcTpScheme" class="form-select form-select-sm">
                                <option value="tp1">TP1 Konservatif ($<?= number_format((float) $livePlan['target_1'], 2) ?> | +<?= number_format((float) $livePlan['target_1_pct'], 1) ?>%)</option>
                                <option value="tp2" selected>TP2 Seimbang ($<?= number_format((float) $livePlan['target_2'], 2) ?> | +<?= number_format((float) $livePlan['target_2_pct'], 1) ?>%)</option>
                                <option value="tp3">TP3 Runner ($<?= number_format((float) $livePlan['target_3'], 2) ?> | +<?= number_format((float) $livePlan['target_3_pct'], 1) ?>%)</option>
                                <option value="split">Split Scaling 40% TP1 / 40% TP2 / 20% TP3</option>
                            </select>
                        </div>
                    </div>

                    <div class="row app-grid-wide mt-2 pt-3 border-top">
                        <div class="col-lg-3 col-6">
                            <div class="app-stat-tile text-center">
                                <div class="app-label mb-2">MAKS. RISIKO</div>
                                <div class="h4 mb-0 fw-bold text-danger app-num" id="accCalcRiskVal">-</div>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="app-stat-tile text-center">
                                <div class="app-label mb-2">UKURAN POSISI</div>
                                <div class="h4 mb-1 fw-bold text-primary app-num" id="accCalcQtyVal">-</div>
                                <div class="app-micro-note fw-semibold app-num" id="accCalcPosVal">-</div>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="app-stat-tile text-center">
                                <div class="app-label mb-2">ESTIMASI PROFIT</div>
                                <div class="h4 mb-0 fw-bold text-success app-num" id="accCalcProfitVal">-</div>
                            </div>
                        </div>
                        <div class="col-lg-3 col-6">
                            <div class="app-stat-tile text-center">
                                <div class="app-label mb-2">R:R SKEMA</div>
                                <div class="h4 mb-0 fw-bold text-dark app-num" id="accCalcRrVal">-</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var tp1 = <?= json_encode((float) $livePlan['target_1']) ?>;
        var tp2 = <?= json_encode((float) $livePlan['target_2']) ?>;
        var tp3 = <?= json_encode((float) $livePlan['target_3']) ?>;

        function recalcAccPos() {
            var capital = parseFloat(document.getElementById('accCalcCapital').value) || 0;
            var riskPct = parseFloat(document.getElementById('accCalcRiskPct').value) || 0;
            var entry = parseFloat(document.getElementById('accCalcEntry').value) || 0;
            var sl = parseFloat(document.getElementById('accCalcSl').value) || 0;
            var scheme = document.getElementById('accCalcTpScheme').value;

            var riskBudget = capital * (riskPct / 100);
            var riskPerUnit = Math.max(0.01, Math.abs(entry - sl));
            var units = Math.max(0, Math.floor(riskBudget / riskPerUnit));
            var posCost = units * entry;

            var targetPx = tp2;
            if (scheme === 'tp1') targetPx = tp1;
            else if (scheme === 'tp3') targetPx = tp3;
            else if (scheme === 'split') targetPx = (tp1 * 0.4) + (tp2 * 0.4) + (tp3 * 0.2);

            var rewardPerUnit = Math.max(0, targetPx - entry);
            var estProfit = units * rewardPerUnit;
            var rr = riskPerUnit > 0 ? (rewardPerUnit / riskPerUnit) : 0;

            document.getElementById('accCalcRiskVal').textContent = '$' + riskBudget.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            document.getElementById('accCalcQtyVal').textContent = units.toLocaleString() + ' lbr';
            document.getElementById('accCalcPosVal').textContent = 'Nilai: $' + posCost.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            document.getElementById('accCalcProfitVal').textContent = '+$' + estProfit.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            document.getElementById('accCalcRrVal').textContent = '1 : ' + rr.toFixed(2);
        }

        ['accCalcCapital', 'accCalcRiskPct', 'accCalcEntry', 'accCalcSl', 'accCalcTpScheme'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) {
                el.addEventListener('input', recalcAccPos);
                el.addEventListener('change', recalcAccPos);
            }
        });
        recalcAccPos();
    })();
    </script>
<?php endif; ?>

<!-- Custom Configuration & Adaptive Learning Form -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h6 class="mb-0 fw-bold text-dark">
            <?= \app\helpers\SvgHelper::icon('sliders', ['class' => 'text-primary me-1']) ?> Konfigurasi Parameter Backtest, TP Engine &amp; Adaptive Learning
        </h6>
        <span class="badge bg-info-subtle text-dark border border-info badge-readable app-num">
            Walk-Forward: <?= number_format((float) $params['splitRatio'] * 100, 0) ?>% Train / <?= number_format((1 - (float) $params['splitRatio']) * 100, 0) ?>% Out-of-Sample Test
        </span>
    </div>
    <div class="card-body p-3 p-md-4">
        <?= Html::beginForm(['/scanner/backtest'], 'get', ['id' => 'backtest-form']) ?>
            <div class="row app-grid-wide mb-3">
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <label class="form-label mb-2">Simbol Saham</label>
                    <input type="text" name="symbol" class="form-control form-control-sm text-uppercase" value="<?= Html::encode($params['symbol']) ?>" placeholder="NVDA / Kosong=Portofolio">
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <label class="form-label mb-2">Timeframe</label>
                    <select name="timeframe" class="form-select form-select-sm">
                        <?php foreach ($timeframes as $tfKey => $tfLabel): ?>
                            <option value="<?= (int) $tfKey ?>" <?= (int) $tfKey === $timeframe ? 'selected' : '' ?>><?= Html::encode($tfLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <label class="form-label mb-2">Horizon Uji</label>
                    <select name="btLookback" class="form-select form-select-sm">
                        <?php foreach ([180 => '180 Bar', 300 => '300 Bar (Standar)', 450 => '450 Bar', 600 => '600 Bar (Dalam)'] as $lbK => $lbLabel): ?>
                            <option value="<?= $lbK ?>" <?= $btLookback === $lbK ? 'selected' : '' ?>><?= $lbLabel ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <label class="form-label mb-2">Min RVOL</label>
                    <input type="number" step="0.1" name="rvol" class="form-control form-control-sm" value="<?= Html::encode((string) $params['rvol']) ?>">
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <label class="form-label mb-2">Min CMF</label>
                    <input type="number" step="0.01" name="cmf" class="form-control form-control-sm" value="<?= Html::encode((string) $params['cmf']) ?>">
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <label class="form-label mb-2">Min Persisten (Bar)</label>
                    <input type="number" name="persistence" class="form-control form-control-sm" value="<?= (int) $params['persistence'] ?>">
                </div>
            </div>

            <div class="row app-grid-wide mb-4">
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <label class="form-label mb-2">Model Target Profit</label>
                    <select name="btTpModel" class="form-select form-select-sm">
                        <?php foreach (BacktestMetricsHelper::getTpModels() as $tpKey => $tpLabel): ?>
                            <option value="<?= Html::encode($tpKey) ?>" <?= $btTpModel === $tpKey ? 'selected' : '' ?>><?= Html::encode($tpLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <label class="form-label mb-2">Trend Filter (MA50)</label>
                    <select name="btTrendFilter" class="form-select form-select-sm">
                        <option value="1" <?= $btTrendFilter ? 'selected' : '' ?>>ON (Harga >= MA50)</option>
                        <option value="0" <?= !$btTrendFilter ? 'selected' : '' ?>>OFF (Semua Kondisi)</option>
                    </select>
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <label class="form-label mb-2">Mode Auto-Learning</label>
                    <select name="learnMode" class="form-select form-select-sm">
                        <option value="<?= AccLearningService::MODE_QUICK ?>" <?= $learnMode === AccLearningService::MODE_QUICK ? 'selected' : '' ?>>Quick Grid + Multi-Horizon</option>
                        <option value="<?= AccLearningService::MODE_DEEP ?>" <?= $learnMode === AccLearningService::MODE_DEEP ? 'selected' : '' ?>>Deep Exhaustive Search</option>
                    </select>
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <label class="form-label mb-2">Exchange (Portofolio)</label>
                    <select name="exchange" class="form-select form-select-sm">
                        <option value="">Semua Bursa</option>
                        <option value="NASDAQ" <?= $params['exchange'] === 'NASDAQ' ? 'selected' : '' ?>>NASDAQ</option>
                        <option value="NYSE" <?= $params['exchange'] === 'NYSE' ? 'selected' : '' ?>>NYSE</option>
                        <option value="IDX" <?= $params['exchange'] === 'IDX' ? 'selected' : '' ?>>IDX (BEI)</option>
                    </select>
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <label class="form-label mb-2">Fee + Slippage (%)</label>
                    <div class="input-group input-group-sm">
                        <input type="number" step="0.05" name="feePct" class="form-control" value="<?= Html::encode((string) $params['feePct']) ?>" title="Fee %">
                        <input type="number" step="0.05" name="slippagePct" class="form-control" value="<?= Html::encode((string) $params['slippagePct']) ?>" title="Slippage %">
                    </div>
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <label class="form-label mb-2">Split Train / Max Stock</label>
                    <div class="input-group input-group-sm">
                        <select name="splitRatio" class="form-select">
                            <option value="0.7" <?= (float) $params['splitRatio'] == 0.7 ? 'selected' : '' ?>>70/30</option>
                            <option value="0.6" <?= (float) $params['splitRatio'] == 0.6 ? 'selected' : '' ?>>60/40</option>
                            <option value="0.8" <?= (float) $params['splitRatio'] == 0.8 ? 'selected' : '' ?>>80/20</option>
                        </select>
                        <input type="number" name="maxStocks" class="form-control" value="<?= (int) $params['maxStocks'] ?>" title="Max Saham Portofolio">
                    </div>
                </div>
                <input type="hidden" name="netBuyDays" value="<?= (int) $params['netBuyDays'] ?>">
                <input type="hidden" name="obvSlope" value="<?= (int) $params['obvSlope'] ?>">
                <input type="hidden" name="accWindow" value="<?= (int) $params['accWindow'] ?>">
            </div>

            <div class="d-flex flex-wrap justify-content-end gap-2 gap-md-3 pt-3 border-top">
                <a href="<?= Url::to(['/scanner/backtest']) ?>" class="btn btn-outline-secondary btn-sm px-3">Reset Default</a>
                <button type="submit" name="learn" value="1" class="btn btn-warning text-dark btn-sm px-4 fw-bold shadow-sm">
                    <?= \app\helpers\SvgHelper::icon('cpu') ?> Auto-Learning Setup Terbaik
                </button>
                <button type="submit" name="backtest" value="1" class="btn btn-primary btn-sm px-4 fw-bold shadow-sm">
                    <?= \app\helpers\SvgHelper::icon('play-fill') ?> Jalankan Backtest &amp; Latih Setup
                </button>
            </div>
        <?= Html::endForm() ?>
    </div>
</div>

<!-- Out-of-Sample & In-Sample Performance Scorecards -->
<div class="row app-grid-wide mb-4">
    <!-- Out-of-Sample Test (MAIN REALISTIC SCORECARD) -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100 border-top border-primary border-4">
            <div class="card-header app-card-header d-flex justify-content-between align-items-center gap-2">
                <div>
                    <span class="badge bg-primary badge-readable mb-2">OUT-OF-SAMPLE (VALIDASI NYATA)</span>
                    <h5 class="mb-0 fw-bold text-dark">Performa Prediksi Tuntas &amp; TP Engine</h5>
                </div>
                <div class="text-end">
                    <span class="h4 mb-0 fw-bold text-dark app-num"><?= (int) ($testStats['total_signals'] ?? $testStats['totalSignals'] ?? 0) ?></span>
                    <div class="app-micro-note">
                        Trade Tuntas
                        <?php if (!empty($testStats['open_signals'])): ?>
                            <span class="text-warning-emphasis fw-semibold">(+<?= (int) $testStats['open_signals'] ?> open)</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="card-body p-3 p-md-4">
                <?php if ((int) ($testStats['total_signals'] ?? $testStats['totalSignals'] ?? 0) > 0): ?>
                    <?php
                    $tWinRate   = (float) ($testStats['win_rate'] ?? $testStats['winRate10d'] ?? 0);
                    $tTp1Hit    = (float) ($testStats['tp1_hit_rate'] ?? 0);
                    $tAvgNet    = (float) ($testStats['avg_net_return'] ?? $testStats['avgNetReturn10d'] ?? 0);
                    $tPf        = (float) ($testStats['profit_factor'] ?? $testStats['profitFactor10d'] ?? 0);
                    $tMfeP35    = (float) ($testStats['mfe_p35'] ?? 0);
                    $tMfeP60    = (float) ($testStats['mfe_p60'] ?? 0);
                    $tMfeP80    = (float) ($testStats['mfe_p80'] ?? 0);
                    $tAvgMae    = (float) ($testStats['avg_mae'] ?? $testStats['avgMae'] ?? 0);
                    $tAvgMfe    = (float) ($testStats['avg_mfe'] ?? $testStats['avgMfe'] ?? 0);
                    ?>
                    <div class="row app-grid-wide text-center mb-3">
                        <div class="col-sm-4 col-12">
                            <div class="app-stat-tile">
                                <div class="app-label mb-1">Win Rate (Tuntas)</div>
                                <div class="fs-5 fw-bold app-num <?= $tWinRate >= 55 ? 'text-success' : 'text-dark' ?>">
                                    <?= number_format($tWinRate, 1) ?>%
                                </div>
                                <div class="app-micro-note app-num mt-1">TP1 Hit: <?= number_format($tTp1Hit, 1) ?>%</div>
                            </div>
                        </div>
                        <div class="col-sm-4 col-12">
                            <div class="app-stat-tile">
                                <div class="app-label mb-1">Avg Net Return</div>
                                <div class="fs-5 fw-bold app-num <?= $tAvgNet > 0 ? 'text-success' : 'text-danger' ?>">
                                    <?= $tAvgNet > 0 ? '+' : '' ?><?= number_format($tAvgNet, 2) ?>%
                                </div>
                                <div class="app-micro-note app-num mt-1">Avg Hold: <?= number_format((float) ($testStats['avg_holding_bars'] ?? 0), 1) ?> bar</div>
                            </div>
                        </div>
                        <div class="col-sm-4 col-12">
                            <div class="app-stat-tile">
                                <div class="app-label mb-1">Profit Factor</div>
                                <div class="fs-5 fw-bold app-num <?= $tPf >= 1.5 ? 'text-success' : ($tPf >= 1.0 ? 'text-primary' : 'text-danger') ?>">
                                    <?= number_format($tPf, 2) ?>
                                </div>
                                <div class="app-micro-note app-num mt-1">Empiris MFE P60: +<?= number_format($tMfeP60, 1) ?>%</div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 bg-success bg-opacity-10 border border-success rounded mb-2" style="font-size: 0.875rem;">
                        <span class="text-dark"><strong>Kuantil MFE (Kalibrasi TP):</strong></span>
                        <span class="app-num fw-bold text-success">
                            P35: +<?= number_format($tMfeP35, 1) ?>% | P60: +<?= number_format($tMfeP60, 1) ?>% | P80: +<?= number_format($tMfeP80, 1) ?>%
                        </span>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 bg-light rounded border" style="font-size: 0.875rem; color: #1e293b;">
                        <span><strong>Avg Max Drawdown (MAE):</strong> <span class="text-danger fw-bold app-num"><?= number_format($tAvgMae, 2) ?>%</span></span>
                        <span><strong>Avg Peak Gain (MFE):</strong> <span class="text-success fw-bold app-num">+<?= number_format($tAvgMfe, 2) ?>%</span></span>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4">
                        <p class="app-micro-note mb-0">Tidak ada sinyal Out-of-Sample yang ditemukan untuk parameter ini. Coba turunkan Min RVOL/CMF atau nonaktifkan Trend Filter.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- In-Sample Train Scorecard -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100 border-top border-secondary border-4">
            <div class="card-header app-card-header d-flex justify-content-between align-items-center gap-2">
                <div>
                    <span class="badge bg-secondary badge-readable mb-2">IN-SAMPLE TRAIN (SEJARAH)</span>
                    <h5 class="mb-0 fw-bold text-dark">Baseline Kalibrasi Historis</h5>
                </div>
                <div class="text-end">
                    <span class="h4 mb-0 fw-bold text-dark app-num"><?= (int) ($trainStats['total_signals'] ?? $trainStats['totalSignals'] ?? 0) ?></span>
                    <div class="app-micro-note">Trade Tuntas</div>
                </div>
            </div>
            <div class="card-body p-3 p-md-4">
                <?php if ((int) ($trainStats['total_signals'] ?? $trainStats['totalSignals'] ?? 0) > 0): ?>
                    <?php
                    $trWinRate = (float) ($trainStats['win_rate'] ?? $trainStats['winRate10d'] ?? 0);
                    $trTp1Hit  = (float) ($trainStats['tp1_hit_rate'] ?? 0);
                    $trAvgNet  = (float) ($trainStats['avg_net_return'] ?? $trainStats['avgNetReturn10d'] ?? 0);
                    $trPf      = (float) ($trainStats['profit_factor'] ?? $trainStats['profitFactor10d'] ?? 0);
                    $trAvgMae  = (float) ($trainStats['avg_mae'] ?? $trainStats['avgMae'] ?? 0);
                    $trAvgMfe  = (float) ($trainStats['avg_mfe'] ?? $trainStats['avgMfe'] ?? 0);
                    ?>
                    <div class="row app-grid-wide text-center mb-3">
                        <div class="col-sm-4 col-12">
                            <div class="app-stat-tile">
                                <div class="app-label mb-1">Win Rate (Tuntas)</div>
                                <div class="fs-5 fw-bold text-dark app-num"><?= number_format($trWinRate, 1) ?>%</div>
                                <div class="app-micro-note app-num mt-1">TP1 Hit: <?= number_format($trTp1Hit, 1) ?>%</div>
                            </div>
                        </div>
                        <div class="col-sm-4 col-12">
                            <div class="app-stat-tile">
                                <div class="app-label mb-1">Avg Net Return</div>
                                <div class="fs-5 fw-bold app-num <?= $trAvgNet > 0 ? 'text-success' : 'text-danger' ?>">
                                    <?= $trAvgNet > 0 ? '+' : '' ?><?= number_format($trAvgNet, 2) ?>%
                                </div>
                                <div class="app-micro-note mt-1">After Cost</div>
                            </div>
                        </div>
                        <div class="col-sm-4 col-12">
                            <div class="app-stat-tile">
                                <div class="app-label mb-1">Profit Factor</div>
                                <div class="fs-5 fw-bold text-primary app-num"><?= number_format($trPf, 2) ?></div>
                                <div class="app-micro-note app-num mt-1">Empiris P60: +<?= number_format((float) ($trainStats['mfe_p60'] ?? 0), 1) ?>%</div>
                            </div>
                        </div>
                    </div>

                    <div class="p-3 bg-light rounded border mb-2" style="font-size: 0.875rem; color: #1e293b;">
                        <strong>Setup Teruji:</strong>
                        <code>Acc(R&gt;=<?= number_format((float) $params['rvol'], 1) ?>x, CMF&gt;=<?= number_format((float) $params['cmf'], 2) ?>, <?= (int) $params['persistence'] ?>d)</code>
                        &bull; TP: <strong><?= Html::encode(BacktestMetricsHelper::getTpLabel($btTpModel)) ?></strong>
                        &bull; Biaya: <strong class="app-num"><?= number_format((float) ($btParams['totalCostPct'] ?? 0.4), 2) ?>%</strong>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 bg-light rounded border" style="font-size: 0.875rem; color: #1e293b;">
                        <span><strong>Avg MAE:</strong> <span class="text-danger fw-bold app-num"><?= number_format($trAvgMae, 2) ?>%</span></span>
                        <span><strong>Avg MFE:</strong> <span class="text-success fw-bold app-num">+<?= number_format($trAvgMfe, 2) ?>%</span></span>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4">
                        <p class="app-micro-note mb-0">Data In-Sample tidak cukup atau tidak ada sinyal yang lolos.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($isSingleMode && !empty($singleStockResult['equityCurve']) && count($singleStockResult['equityCurve']) >= 2): ?>
    <!-- Equity Curve Walk-Forward -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="mb-0 fw-bold text-dark">
                <?= \app\helpers\SvgHelper::icon('graph-up', ['class' => 'text-success me-1']) ?> Kurva Ekuitas Simulasi Walk-Forward (<?= Html::encode($stock->symbol) ?> - Base $100)
            </h6>
            <span class="app-micro-note">Ekuitas majemuk berdasarkan trade tuntas (setelah fee &amp; slippage)</span>
        </div>
        <div class="card-body p-3 p-md-4">
            <div id="acc-equity-chart" style="height: 230px; width: 100%;"></div>
            <?php
            $eqDates = array_map(fn ($p) => (string) $p['date'], $singleStockResult['equityCurve']);
            $eqVals  = array_map(fn ($p) => (float) $p['equity'], $singleStockResult['equityCurve']);
            $eqOpt   = json_encode([
                'tooltip' => ['trigger' => 'axis'],
                'grid'    => ['left' => '48', 'right' => '24', 'top' => '20', 'bottom' => '28'],
                'xAxis'   => ['type' => 'category', 'data' => $eqDates, 'axisLabel' => ['fontSize' => 10]],
                'yAxis'   => ['type' => 'value', 'scale' => true],
                'series'  => [[
                    'name'      => 'Ekuitas ($)',
                    'type'      => 'line',
                    'smooth'    => true,
                    'data'      => $eqVals,
                    'lineStyle' => ['color' => '#198754', 'width' => 2.5],
                    'areaStyle' => ['color' => 'rgba(25, 135, 84, 0.12)'],
                ]],
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            $this->registerJs(<<<JS
            (function() {
                const dom = document.getElementById('acc-equity-chart');
                if (!dom || typeof echarts === 'undefined') return;
                const ch = echarts.init(dom);
                ch.setOption({$eqOpt});
                window.addEventListener('resize', function() { ch.resize(); });
            })();
JS
            );
            ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($stock !== null): ?>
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
        'rvol'               => $params['rvol'],
        'cmf'                => $params['cmf'],
        'persistence'        => $params['persistence'],
        'params'             => $params,
    ]) ?>
<?php endif; ?>

<!-- Multi-Preset Parameter Comparison Matrix -->
<div class="table-card-unified mb-4">
    <div class="table-card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="mb-1 fw-bold text-dark">
                <?= \app\helpers\SvgHelper::icon('bar-chart-steps', ['class' => 'text-primary me-1']) ?> Perbandingan Benchmark Multi-Preset Akumulasi (Out-of-Sample)
            </h5>
            <p class="app-micro-note mb-0">Membandingkan 5 varian filter akumulasi secara objektif termasuk TP1 Hit Rate &amp; Empiris MFE P60.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-unified table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th style="min-width: 195px;">Preset Konfigurasi</th>
                    <th style="min-width: 225px;">Parameter Filter</th>
                    <th class="text-center" style="min-width: 155px;">Sinyal (Train / Test)</th>
                    <th class="text-center" style="min-width: 155px;">OOS WR (5d / 10d)</th>
                    <th class="text-center" style="min-width: 115px;">TP1 Hit %</th>
                    <th class="text-center" style="min-width: 115px;">MFE P60</th>
                    <th class="text-end" style="min-width: 125px;">Avg Net 10d</th>
                    <th class="text-center" style="min-width: 125px;">Profit Factor</th>
                    <th class="text-center" style="min-width: 165px;">MAE / MFE</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($comparisonResults as $comp): ?>
                    <?php
                    $c = $comp['config'];
                    $pf = (float) ($comp['profitFactor'] ?? 0);
                    $net10 = (float) ($comp['avgNetReturn10d'] ?? 0);
                    $maeAbs = abs((float) ($comp['avgMae'] ?? 0));
                    $mfeVal = (float) ($comp['avgMfe'] ?? 0);
                    $rrStr = $maeAbs > 0 ? number_format($mfeVal / $maeAbs, 2) : '0.00';
                    ?>
                    <tr>
                        <td class="fw-bold text-dark"><?= Html::encode($comp['name']) ?></td>
                        <td class="app-micro-note app-num fw-semibold">
                            RVOL &ge; <?= $c['rvol'] ?>x, CMF &ge; <?= $c['cmf'] ?>, <?= $c['pers'] ?> hari
                        </td>
                        <td class="text-center app-num">
                            <span class="badge bg-light text-dark border badge-readable"><?= (int) $comp['trainCount'] ?></span>
                            <span class="mx-1">/</span>
                            <span class="badge bg-primary badge-readable"><?= (int) $comp['testCount'] ?></span>
                        </td>
                        <td class="text-center app-num">
                            <span class="fw-bold <?= $comp['winRate10d'] >= 55 ? 'text-success' : 'text-dark' ?>">
                                <?= number_format((float) $comp['winRate5d'], 1) ?>% / <?= number_format((float) $comp['winRate10d'], 1) ?>%
                            </span>
                        </td>
                        <td class="text-center fw-bold text-primary app-num">
                            <?= number_format((float) ($comp['tp1HitRate'] ?? 0), 1) ?>%
                        </td>
                        <td class="text-center text-success fw-semibold app-num">
                            +<?= number_format((float) ($comp['mfeP60'] ?? 0), 1) ?>%
                        </td>
                        <td class="text-end fw-bold app-num <?= $net10 > 0 ? 'text-success' : 'text-danger' ?>">
                            <?= $net10 > 0 ? '+' : '' ?><?= number_format($net10, 2) ?>%
                        </td>
                        <td class="text-center app-num">
                            <span class="badge badge-readable <?= $pf >= 1.5 ? 'bg-success' : ($pf >= 1.0 ? 'bg-primary' : 'bg-danger') ?>">
                                <?= number_format($pf, 2) ?>
                            </span>
                        </td>
                        <td class="text-center app-num">
                            <span class="text-danger fw-semibold"><?= number_format((float) $comp['avgMae'], 1) ?>%</span> /
                            <span class="text-success fw-semibold">+<?= number_format($mfeVal, 1) ?>%</span>
                            <div class="app-micro-note">(R:R 1:<?= $rrStr ?>)</div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Sample Recent Signals Inspection -->
<?php if (!empty($recentRows)): ?>
    <div class="table-card-unified mb-4">
        <div class="table-card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-bold text-dark">
                <?= \app\helpers\SvgHelper::icon('list-check', ['class' => 'text-success me-1']) ?> Sampel Riwayat Trade &amp; Eksekusi TP Engine (Terbaru)
            </h5>
            <span class="app-micro-note">Menunjukkan alasan exit (TP1 Trailing BEP / TP2 / Stop Loss) tanpa time-exit paksa 20 bar</span>
        </div>
        <div class="table-responsive">
            <table class="table table-unified table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th style="min-width: 130px;">Tanggal</th>
                        <th style="min-width: 110px;">Simbol</th>
                        <th style="min-width: 100px;">Split</th>
                        <th class="text-end" style="min-width: 135px;">Entry / SL</th>
                        <th class="text-end" style="min-width: 135px;">TP1 / TP2</th>
                        <th class="text-center" style="min-width: 100px;">Hold</th>
                        <th class="text-center" style="min-width: 175px;">Exit Reason</th>
                        <th class="text-end" style="min-width: 120px;">Net Return</th>
                        <th class="text-end" style="min-width: 155px;">MAE / MFE</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentRows as $sig): ?>
                        <?php
                        $netRet = (float) ($sig['trade_net_ret'] ?? $sig['netRet10d'] ?? 0);
                        $reason = (string) ($sig['exit_reason'] ?? 'OPEN');
                        $reasonBadge = match ($reason) {
                            'TAKE_PROFIT_2', 'TAKE_PROFIT_1'   => 'bg-success',
                            'TP1_TRAILING_BEP', 'TP1_PARTIAL_BEP' => 'bg-info text-dark',
                            'STOP_LOSS'                        => 'bg-danger',
                            default                            => 'bg-warning text-dark',
                        };
                        ?>
                        <tr>
                            <td class="text-nowrap app-num fw-semibold"><?= Html::encode((string) ($sig['date'] ?? '')) ?></td>
                            <td>
                                <span class="badge bg-primary-subtle text-primary border border-primary badge-readable fw-bold">
                                    <?= Html::encode((string) ($sig['symbol'] ?? '')) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge badge-readable <?= (($sig['split_type'] ?? 'test') === 'test') ? 'bg-primary' : 'bg-secondary' ?>">
                                    <?= strtoupper((string) ($sig['split_type'] ?? 'TEST')) ?>
                                </span>
                            </td>
                            <td class="text-end app-num text-nowrap">
                                <span class="fw-bold text-dark">$<?= number_format((float) ($sig['entry_price'] ?? $sig['entryPrice'] ?? 0), 2) ?></span>
                                <div class="app-micro-note text-danger fw-semibold">SL $<?= number_format((float) ($sig['stop_loss'] ?? 0), 2) ?></div>
                            </td>
                            <td class="text-end app-num text-nowrap">
                                <span class="fw-bold text-success">$<?= number_format((float) ($sig['target_tp1'] ?? 0), 2) ?></span>
                                <div class="app-micro-note">TP2 $<?= number_format((float) ($sig['target_tp2'] ?? 0), 2) ?></div>
                            </td>
                            <td class="text-center app-num"><?= (int) ($sig['holding_bars'] ?? 0) ?> bar</td>
                            <td class="text-center">
                                <span class="badge <?= $reasonBadge ?> badge-readable">
                                    <?= Html::encode($reason) ?>
                                </span>
                            </td>
                            <td class="text-end fw-bold app-num <?= $netRet >= 0 ? 'text-success' : 'text-danger' ?>">
                                <?= ($netRet >= 0 ? '+' : '') . number_format($netRet, 2) ?>%
                            </td>
                            <td class="text-end app-num text-nowrap">
                                <span class="text-danger fw-semibold"><?= number_format((float) ($sig['mae_pct'] ?? $sig['mae'] ?? 0), 1) ?>%</span> /
                                <span class="text-success fw-semibold">+<?= number_format((float) ($sig['mfe_pct'] ?? $sig['mfe'] ?? 0), 1) ?>%</span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
