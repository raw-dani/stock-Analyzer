<?php

/** @var yii\web\View $this */
/** @var app\models\Stock $stock */
/** @var app\models\WeeklyAnalysis|null $currentWeekly */
/** @var app\models\Signal|null $currentSignal */
/** @var yii\data\ActiveDataProvider $weeklyProvider */
/** @var array|null $priceStats */
/** @var array|null $strategyEvaluation */
/** @var string|null $requestedStrategy */
/** @var int|null $currentTimeframe */

use app\assets\ChartAsset;
use app\widgets\SignalBadge;
use yii\bootstrap5\Html;
use yii\grid\GridView;
use yii\helpers\Url;

ChartAsset::register($this);

$this->title = $stock->symbol . ' - ' . $stock->name;
$this->params['breadcrumbs'][] = ['label' => 'Stocks', 'url' => ['/scanner/index']];
$this->params['breadcrumbs'][] = $stock->symbol;

$currentPrice = $priceStats['current_price'] ?? $stock->price ?? 0.0;
$change = $priceStats['change'] ?? 0.0;
$changePct = $priceStats['change_pct'] ?? 0.0;
$isUp = $change >= 0;
$changeClass = $isUp ? 'text-success' : 'text-danger';
$changeIcon = $isUp ? 'arrow-up' : 'arrow-down';

$consensus = $strategyEvaluation['consensus'] ?? null;
$stats = $strategyEvaluation['stats'] ?? null;
$strategies = $strategyEvaluation['strategies'] ?? [];
$exitSignals = $strategyEvaluation['exit_signals'] ?? ['active_sell_count' => 0, 'signals' => [], 'recommendation' => '', 'badge' => 'success'];
$marketRegime = $strategyEvaluation['market_regime'] ?? 'NEUTRAL';
$activeStrategy = $requestedStrategy ?? 'all';
$activeTf = (int) ($currentTimeframe ?? 24);

$tfList = [
    24 => 'Daily (1D)',
    4  => '4 Jam (4H)',
    2  => '2 Jam (2H)',
    1  => '1 Jam (1H)',
];
?>

<!-- Header Saham & Aksi Cepat -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
            <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 760px;">
                <div class="app-hero-icon text-primary bg-primary bg-opacity-10 flex-shrink-0">
                    <?= \app\helpers\SvgHelper::icon('graph-up-arrow') ?>
                </div>
                <div>
                    <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                        <h1 class="app-hero-title mb-0"><?= Html::encode($stock->symbol) ?></h1>
                        <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($stock->exchange ?? 'US') ?></span>
                        <?php if (!empty($stock->sector)): ?>
                            <span class="badge bg-secondary badge-readable"><?= Html::encode($stock->sector) ?></span>
                        <?php endif; ?>
                        <?= SignalBadge::widget(['signal' => $currentWeekly->signal ?? null]) ?>
                    </div>
                    <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                        <strong><?= Html::encode($stock->name) ?></strong>
                        <?php if (!empty($stock->industry)): ?>
                            &bull; Industri: <strong><?= Html::encode($stock->industry) ?></strong>
                        <?php endif; ?>
                        <?php if (!empty($priceStats['date'])): ?>
                            &bull; Terakhir Diperbarui: <strong class="app-num"><?= Html::encode($priceStats['date']) ?></strong>
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <!-- Hubungan Antar Modul (Cross-Module Fast Actions) -->
            <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                <!-- Tombol Get Live Data Yahoo Finance -->
                <button type="button" id="btn-live-sync" class="btn btn-success btn-sm shadow-sm fw-bold d-inline-flex align-items-center gap-1 px-3" data-symbol="<?= Html::encode($stock->symbol) ?>" title="Tarik langsung candle harga & volume harian terbaru dari Yahoo Finance">
                    <span id="btn-live-sync-icon"><?= \app\helpers\SvgHelper::icon('arrow-repeat') ?></span>
                    <span id="btn-live-sync-text">Get Live Data</span>
                </button>
                <a href="<?= Url::to(['/stock-learning/detail', 'symbol' => $stock->symbol]) ?>" class="btn btn-warning btn-sm shadow-sm fw-bold text-dark px-3" title="Latih model adaptif Genetic Algorithm untuk mencari parameter trading paling akurat untuk <?= Html::encode($stock->symbol) ?>">
                    <i class="bi bi-cpu"></i> AI Learning
                </a>
                <a href="<?= Url::to(['/scanner/backtest', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-success btn-sm shadow-sm fw-bold px-3" title="Uji Empiris Historis Akumulasi (RVOL, CMF, Persistence) untuk <?= Html::encode($stock->symbol) ?>">
                    <?= \app\helpers\SvgHelper::icon('graph-up-arrow') ?> Backtest Akumulasi
                </a>
                <a href="#strategy-synthesis-section" class="btn btn-primary btn-sm shadow-sm fw-bold px-3">
                    <?= \app\helpers\SvgHelper::icon('lightning-charge-fill') ?> Keputusan Beli (Multi-Strategi)
                </a>
                <a href="<?= Url::to(['/strategy-confluence/detail', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-danger btn-sm shadow-sm px-3" title="Lihat Confluence Setup A+">
                    <?= \app\helpers\SvgHelper::icon('bullseye') ?> Confluence PRO
                </a>
                <a href="<?= Url::to(['/moving-average/detail', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-primary btn-sm shadow-sm px-3" title="Lihat Setup Moving Average & Level Stop Loss/TP">
                    <?= \app\helpers\SvgHelper::icon('graph-up') ?> Trading Plan MA
                </a>
                <a href="<?= Url::to(['/rsi-double-bottom/detail', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-info btn-sm shadow-sm px-3" title="Lihat Analisis Pola RSI Double Bottom">
                    <?= \app\helpers\SvgHelper::icon('activity') ?> Analisis RSI
                </a>
                <?php if (!Yii::$app->user->isGuest): ?>
                    <a href="<?= Url::to(['/portfolio/index']) ?>" class="btn btn-outline-success btn-sm shadow-sm px-3" title="Buka Portofolio">
                        <?= \app\helpers\SvgHelper::icon('briefcase') ?> Portofolio
                    </a>
                <?php endif; ?>
                <a href="<?= Url::to(['/scanner/index', 'symbol' => $stock->symbol]) ?>" class="btn btn-outline-secondary btn-sm shadow-sm px-3">
                    <?= \app\helpers\SvgHelper::icon('search') ?> Scanner
                </a>
                <?= \app\widgets\BlogQuickPostWidget::widget([
                    'symbol' => $stock->symbol,
                    'stockName' => $stock->name,
                    'timeFrame' => '1D',
                    'strategyName' => 'volume-breakout',
                    'analysisDate' => $priceStats['date'] ?? date('Y-m-d'),
                    'targetElementId' => 'chart-stock',
                    'metrics' => [
                        'current_price' => $currentPrice,
                        'change' => $change,
                        'change_pct' => $changePct,
                        'high' => $priceStats['high'] ?? null,
                        'low' => $priceStats['low'] ?? null,
                        'open' => $priceStats['open'] ?? null,
                        'volume' => $priceStats['volume'] ?? null,
                        'rvol' => $currentWeekly?->rvol ?? null,
                        'buy_ratio' => $currentWeekly?->buy_ratio ? round($currentWeekly->buy_ratio * 100, 1) : null,
                        'sell_ratio' => $currentWeekly?->sell_ratio ? round($currentWeekly->sell_ratio * 100, 1) : null,
                        'score' => $currentWeekly?->score ?? 60,
                        'signal' => $currentWeekly?->signal ?? 'ACCUMULATION',
                    ],
                    'buttonClass' => 'btn btn-outline-warning text-dark btn-sm shadow-sm fw-bold px-3',
                ]) ?>
            </div>
        </div>
    </div>
</div>

<!-- Kartu Ringkasan Harga & Metrik Terkini -->
<div class="row app-grid-wide mb-4">
    <div class="col-6 col-lg-3">
        <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-indigo">
            <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-uppercase mb-2">Harga Terkini</div>
                    <div class="kpi-value text-dark app-num">
                        <?= Yii::$app->formatter->asCurrency($currentPrice) ?>
                    </div>
                </div>
                <div class="kpi-subtext app-micro-note app-num <?= $changeClass ?> fw-bold">
                    <?= \app\helpers\SvgHelper::icon($changeIcon) ?>
                    <?= ($change >= 0 ? '+' : '') . number_format($change, 2) ?> (<?= ($changePct >= 0 ? '+' : '') . number_format($changePct, 2) ?>%)
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-lg-3">
        <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-cyan">
            <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-uppercase mb-2">Rentang Hari Ini (High / Low)</div>
                    <div class="h5 mb-0 fw-bold text-dark app-num">
                        <?php if (!empty($priceStats)): ?>
                            <?= Yii::$app->formatter->asCurrency($priceStats['high']) ?> <span class="app-micro-note fw-normal">/</span> <?= Yii::$app->formatter->asCurrency($priceStats['low']) ?>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </div>
                </div>
                <div class="kpi-subtext app-micro-note app-num">
                    Open: <strong class="text-dark"><?= !empty($priceStats['open']) ? Yii::$app->formatter->asCurrency($priceStats['open']) : '-' ?></strong>
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-lg-3">
        <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-amber">
            <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-uppercase mb-2">Volume Candle Harian</div>
                    <div class="h4 mb-0 fw-bold text-dark app-num">
                        <?= !empty($priceStats['volume']) ? number_format((int) $priceStats['volume']) : '-' ?>
                    </div>
                </div>
                <div class="kpi-subtext app-micro-note app-num">
                    Weekly RVOL: <strong class="text-dark"><?= $currentWeekly?->rvol !== null ? round($currentWeekly->rvol, 2) . 'x' : '-' ?></strong>
                </div>
            </div>
        </div>
    </div>

    <div class="col-6 col-lg-3">
        <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-emerald">
            <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-uppercase mb-2">Skor &amp; Sinyal Mingguan</div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="h4 mb-0 fw-bold text-dark app-num"><?= $currentWeekly?->score ?? 0 ?>/100</div>
                        <div><?= SignalBadge::widget(['signal' => $currentWeekly?->signal ?? null]) ?></div>
                    </div>
                </div>
                <div class="progress mt-1" style="height: 6px;">
                    <div class="progress-bar bg-<?= ($currentWeekly?->score ?? 0) >= 65 ? 'success' : (($currentWeekly?->score ?? 0) >= 35 ? 'warning' : 'danger') ?>"
                         role="progressbar" style="width: <?= min(100, max(0, $currentWeekly?->score ?? 0)) ?>%"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- 🌟 MULTI-STRATEGY SYNTHESIS & BUY/NO BUY DECISION DASHBOARD               -->
<!-- ========================================================================= -->
<div id="strategy-synthesis-section" class="card border-0 shadow-sm mb-4 rounded-3 border-top border-4 border-<?= $consensus['badge'] ?? 'primary' ?>">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge bg-primary text-white badge-readable">Sintesis Multi-Strategi</span>
                <h5 class="mb-0 fw-bold text-dark">
                    <?= \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'text-warning me-1']) ?>
                    Rangkuman Analisis &amp; Keputusan Beli: <?= Html::encode($stock->symbol) ?>
                </h5>
            </div>
            <div class="app-micro-note mt-2">
                Pilih strategi &amp; timeframe yang ingin dianalisis, lalu klik <strong class="text-dark">Jalankan Analisis</strong> untuk mendapatkan keputusan presisi.
            </div>
        </div>

        <!-- 🚀 Form Interaktif: Pilih Strategi + Pilih Timeframe + Tombol RUN -->
        <form method="get" action="<?= Url::to(['view', 'symbol' => $stock->symbol]) ?>#strategy-synthesis-section" class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
            <!-- Pilihan Strategi -->
            <div class="input-group input-group-sm" style="width: auto;">
                <span class="input-group-text bg-light text-dark border">
                    <?= \app\helpers\SvgHelper::icon('sliders2') ?> Strategi
                </span>
                <select name="strategy" class="form-select form-select-sm fw-semibold" style="min-width: 220px;">
                    <option value="all" <?= $activeStrategy === 'all' ? 'selected' : '' ?>>⚡ Semua (10 Strategi Konsensus)</option>
                    <?php foreach ($strategies as $stratKey => $stratData): ?>
                        <option value="<?= Html::encode($stratKey) ?>" <?= $activeStrategy === $stratKey ? 'selected' : '' ?>>
                            <?= Html::encode($stratData['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Pilihan Timeframe -->
            <div class="input-group input-group-sm" style="width: auto;">
                <span class="input-group-text bg-light text-dark border">
                    <?= \app\helpers\SvgHelper::icon('clock-history') ?> TF
                </span>
                <select name="timeframe" class="form-select form-select-sm fw-semibold" style="min-width: 130px;">
                    <?php foreach ($tfList as $tfVal => $tfLabel): ?>
                        <option value="<?= $tfVal ?>" <?= $activeTf === $tfVal ? 'selected' : '' ?>>
                            <?= Html::encode($tfLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Tombol RUN ANALISIS (Execute Scan) -->
            <button type="submit" class="btn btn-sm btn-primary rounded-pill px-4 fw-bold shadow-sm d-inline-flex align-items-center gap-1">
                <?= \app\helpers\SvgHelper::icon('play-fill') ?> Jalankan Analisis (RUN)
            </button>

            <!-- Tombol Buka di Halaman Scanner Penuh -->
            <?php
            $targetScannerUrl = ($activeStrategy !== 'all' && isset($strategies[$activeStrategy]['scan_url']))
                ? Url::to(array_merge($strategies[$activeStrategy]['scan_url'], ['timeframe' => $activeTf]))
                : Url::to(['/strategy-confluence/index', 'symbol' => $stock->symbol, 'timeframe' => $activeTf]);
            ?>
            <a href="<?= $targetScannerUrl ?>" class="btn btn-sm btn-outline-success rounded-pill fw-semibold shadow-sm px-3" title="Buka scanner penuh dengan filter saham ini">
                <?= \app\helpers\SvgHelper::icon('search') ?> Buka di Scanner
            </a>
        </form>
    </div>
    <div class="card-body p-3 p-md-4">
        <!-- Banner Konsensus: Waktunya Beli atau Tidak -->
        <div class="alert alert-<?= $consensus['badge'] ?? 'primary' ?> bg-opacity-10 border-<?= $consensus['badge'] ?? 'primary' ?> mb-4 rounded-3 p-3 p-md-4">
            <div class="row app-grid-wide align-items-center">
                <div class="col-xl-6 col-12">
                    <div class="d-flex align-items-start gap-3">
                        <div class="p-2 rounded-circle bg-<?= $consensus['badge'] ?? 'primary' ?> text-white d-flex align-items-center justify-content-center flex-shrink-0" style="width: 46px; height: 46px;">
                            <?= \app\helpers\SvgHelper::icon(($consensus['is_buy_time'] ?? false) ? 'check-circle-fill' : 'exclamation-circle-fill', ['class' => 'fs-4']) ?>
                        </div>
                        <div>
                            <div class="app-label text-uppercase mb-1">Status Keputusan Konsensus:</div>
                            <h4 class="fw-bold mb-1 <?= ($consensus['is_buy_time'] ?? false) ? 'text-success' : 'text-danger' ?>">
                                <?= Html::encode($consensus['verdict'] ?? 'WAIT') ?>
                            </h4>
                            <div class="fw-semibold text-dark mb-1">
                                <?= Html::encode($consensus['headline'] ?? '') ?>
                            </div>
                            <p class="app-micro-note mb-0">
                                <?= Html::encode($consensus['summary'] ?? '') ?>
                            </p>
                        </div>
                    </div>
                </div>
                <div class="col-xl-6 col-12">
                    <div class="row app-grid-wide text-center">
                        <div class="col-6 col-sm-4 col-md">
                            <div class="app-stat-tile bg-white">
                                <div class="app-label mb-1">Sinyal Beli</div>
                                <div class="h4 fw-bold text-success mb-0 app-num"><?= $stats['buy_votes'] ?? 0 ?></div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4 col-md">
                            <div class="app-stat-tile bg-white">
                                <div class="app-label mb-1">Wait / Netral</div>
                                <div class="h4 fw-bold text-warning-emphasis mb-0 app-num"><?= $stats['neutral_votes'] ?? 0 ?></div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4 col-md">
                            <div class="app-stat-tile bg-white">
                                <div class="app-label mb-1">Peringatan Jual</div>
                                <div class="h4 fw-bold text-danger mb-0 app-num"><?= $stats['sell_votes'] ?? 0 ?></div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-6 col-md">
                            <div class="app-stat-tile bg-white">
                                <div class="app-label mb-1">Weighted Buy</div>
                                <div class="h5 fw-bold text-success mb-0 app-num"><?= $stats['weighted_buy_ratio'] ?? 0 ?>%</div>
                            </div>
                        </div>
                        <div class="col-12 col-sm-6 col-md">
                            <div class="app-stat-tile bg-white">
                                <div class="app-label mb-1">Market Regime</div>
                                <?php
                                $regimeBadge = match($marketRegime) {
                                    'BULL'  => 'success',
                                    'BEAR'  => 'danger',
                                    default => 'secondary',
                                };
                                $regimeIcon = match($marketRegime) {
                                    'BULL'  => '📈',
                                    'BEAR'  => '📉',
                                    default => '➡️',
                                };
                                ?>
                                <div class="mt-1"><span class="badge bg-<?= $regimeBadge ?> badge-readable"><?= $regimeIcon ?> <?= Html::encode($marketRegime) ?></span></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabel Ringkasan Tiap Strategi -->
        <div class="table-responsive">
            <table class="table table-unified table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th style="min-width: 265px;">Strategi &amp; Indikator</th>
                        <th style="min-width: 175px;">Keputusan / Rekomendasi</th>
                        <th style="min-width: 210px;">Sinyal Terdeteksi</th>
                        <th style="min-width: 185px;">Area Beli (Entry)</th>
                        <th style="min-width: 210px;">Risk / Target TP</th>
                        <th class="text-end" style="min-width: 120px;">Aksi Scan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($strategies as $sKey => $s): ?>
                        <tr>
                            <!-- Strategi -->
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <div class="text-primary bg-light p-2 rounded-2 border flex-shrink-0">
                                        <?= \app\helpers\SvgHelper::icon($s['icon'] ?? 'graph-up') ?>
                                    </div>
                                    <div>
                                        <div class="fw-bold text-dark d-flex flex-wrap align-items-center gap-1 mb-1">
                                            <span><?= Html::encode($s['name']) ?></span>
                                            <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($s['badge']) ?></span>
                                        </div>
                                        <div class="app-micro-note">
                                            <?= Html::encode($s['description']) ?>
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <!-- Keputusan Beli / Wait / Sell -->
                            <td>
                                <?php if ($s['action_type'] === 'BUY'): ?>
                                    <span class="badge bg-success badge-readable shadow-xs">
                                        <?= \app\helpers\SvgHelper::icon('check2-circle') ?> WAKTUNYA BELI
                                    </span>
                                <?php elseif ($s['action_type'] === 'SELL'): ?>
                                    <span class="badge bg-danger badge-readable shadow-xs">
                                        <?= \app\helpers\SvgHelper::icon('exclamation-triangle') ?> EXIT / JUAL
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-dark border badge-readable">
                                        <?= \app\helpers\SvgHelper::icon('hourglass-split') ?> WAIT &amp; SEE
                                    </span>
                                <?php endif; ?>
                                <div class="app-micro-note mt-2">
                                    Aksi: <strong class="text-dark"><?= Html::encode($s['action']) ?></strong>
                                </div>
                            </td>

                            <!-- Sinyal Terdeteksi -->
                            <td>
                                <div class="fw-semibold text-dark mb-1" style="font-size: 0.9rem;">
                                    <?= Html::encode($s['signal_title']) ?>
                                </div>
                                <div class="app-micro-note app-num">
                                    Confidence: <strong class="text-dark"><?= $s['score'] ?>/100</strong>
                                </div>
                            </td>

                            <!-- Area Beli -->
                            <td>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle badge-readable app-num">
                                    <?= Html::encode($s['entry']) ?>
                                </span>
                            </td>

                            <!-- Risk & Target -->
                            <td class="app-num">
                                <div class="mb-1">
                                    <span class="text-danger fw-semibold">SL: <?= Html::encode($s['stop_loss']) ?></span>
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-1">
                                    <span class="text-success fw-semibold">TP: <?= Html::encode($s['target']) ?></span>
                                    <?php if ($s['rr_ratio'] !== '-' && $s['rr_ratio'] !== '0x'): ?>
                                        <span class="badge bg-light text-dark border badge-readable">R:R <?= Html::encode($s['rr_ratio']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php
                                // Hitung trailing stop rekomendasi jika harga sudah bergerak naik dari entry
                                $entryRaw = str_replace(['$', ',', ' '], '', explode(' - ', $s['entry'] ?? '')[0] ?? '');
                                $targetClean = preg_replace('/[^0-9.]/', '', explode(' ', $s['target'] ?? '')[0] ?? '');
                                $targetNum = (float)$targetClean;
                                $entryNum = (float)$entryRaw;
                                $slClean = preg_replace('/[^0-9.]/', '', explode(' ', $s['stop_loss'] ?? '')[0] ?? '');
                                $slNum = (float)$slClean;
                                $showTrailing = false;
                                $trailingStop = null;
                                if ($entryNum > 0 && $targetNum > $entryNum && $currentPrice > 0) {
                                    $progressToTp = ($currentPrice - $entryNum) / max(0.001, $targetNum - $entryNum);
                                    if ($progressToTp >= 1.0) {
                                        // Target 1 sudah tercapai -> geser SL ke breakeven + 0.5%
                                        $trailingStop = round($entryNum * 1.005, 2);
                                        $showTrailing = true;
                                    } elseif ($progressToTp >= 0.5) {
                                        // 50% jarak ke TP1 -> geser SL ke 25% profit
                                        $trailingStop = round($entryNum + (($targetNum - $entryNum) * 0.25), 2);
                                        $showTrailing = ($slNum > 0 && $trailingStop > $slNum);
                                    }
                                }
                                ?>
                                <?php if ($showTrailing && $trailingStop !== null): ?>
                                <div class="mt-2">
                                    <span class="badge bg-info text-dark badge-readable" title="Geser stop loss ke level ini untuk mengunci profit karena harga sudah bergerak naik signifikan">
                                        🛡️ Trailing SL: $<?= number_format($trailingStop, 2) ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                            </td>

                            <!-- Aksi Scan / Detail -->
                            <td class="text-end text-nowrap">
                                <div class="btn-group btn-group-sm">
                                    <a href="<?= Url::to($s['url']) ?>" class="btn btn-outline-primary" title="Buka Detail Chart & Analisis Khusus">
                                        <?= \app\helpers\SvgHelper::icon('graph-up') ?>
                                    </a>
                                    <a href="<?= Url::to($s['scan_url']) ?>" class="btn btn-outline-secondary" title="Jalankan Scanner Strategi Ini">
                                        <?= \app\helpers\SvgHelper::icon('search') ?>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ========================================================================= -->
<!-- 🚨 EXIT SIGNAL MONITOR — Agregasi Sinyal Jual & Take Profit               -->
<!-- ========================================================================= -->
<div class="card border-0 shadow-sm mb-4 rounded-3 border-top border-4 border-<?= $exitSignals['badge'] ?? 'success' ?>">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?= \app\helpers\SvgHelper::icon('shield-exclamation', ['class' => 'text-' . ($exitSignals['badge'] ?? 'success') . ' fs-5']) ?>
            <h5 class="mb-0 fw-bold text-dark">Exit Signal Monitor — <?= Html::encode($stock->symbol) ?></h5>
            <span class="badge bg-<?= $exitSignals['badge'] ?? 'success' ?> badge-readable">
                <?= $exitSignals['active_sell_count'] ?? 0 ?> Sinyal Aktif
            </span>
        </div>
        <div class="app-micro-note">Agregasi sinyal jual/take profit dari seluruh 10 strategi untuk panduan exit &amp; proteksi modal.</div>
    </div>
    <div class="card-body p-3 p-md-4">
        <!-- Rekomendasi Utama -->
        <div class="alert alert-<?= $exitSignals['badge'] ?? 'success' ?> bg-opacity-10 border-<?= $exitSignals['badge'] ?? 'success' ?> rounded-3 p-3 mb-3 d-flex align-items-center gap-2">
            <?= \app\helpers\SvgHelper::icon(($exitSignals['active_sell_count'] ?? 0) > 0 ? 'exclamation-triangle-fill' : 'check-circle-fill', ['class' => 'text-' . ($exitSignals['badge'] ?? 'success')]) ?>
            <strong class="text-<?= $exitSignals['badge'] ?? 'success' ?>"><?= Html::encode($exitSignals['recommendation'] ?? 'Tidak ada sinyal jual aktif') ?></strong>
        </div>

        <?php if (!empty($exitSignals['signals'])): ?>
        <div class="table-responsive">
            <table class="table table-unified table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th style="min-width: 175px;">Strategi</th>
                        <th style="min-width: 215px;">Sinyal / Pola</th>
                        <th style="min-width: 135px;">Aksi</th>
                        <th style="min-width: 145px;">Tingkat Urgensi</th>
                        <th style="min-width: 165px;">Level Proteksi (SL)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($exitSignals['signals'] as $sig): ?>
                    <?php
                    $urgencyBadge = match($sig['urgency'] ?? 'LOW') {
                        'URGENT' => 'danger',
                        'HIGH'   => 'warning text-dark',
                        'NORMAL' => 'info text-dark',
                        default  => 'secondary',
                    };
                    ?>
                    <tr>
                        <td class="fw-semibold text-dark"><?= Html::encode($sig['strategy'] ?? '-') ?></td>
                        <td><?= Html::encode($sig['signal_title'] ?? '-') ?></td>
                        <td><span class="badge bg-danger badge-readable"><?= Html::encode($sig['action'] ?? 'SELL') ?></span></td>
                        <td><span class="badge bg-<?= $urgencyBadge ?> badge-readable"><?= Html::encode($sig['urgency'] ?? 'LOW') ?></span></td>
                        <td class="text-danger fw-semibold app-num"><?= Html::encode($sig['stop_loss'] ?? '-') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="text-center py-3 app-micro-note">
            <?= \app\helpers\SvgHelper::icon('check-circle', ['class' => 'text-success me-1']) ?>
            Tidak ada indikator atau pola yang memicu sinyal jual aktif pada saham ini. Posisi aman dipertahankan.
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($currentWeekly !== null): ?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <strong class="text-dark" style="font-size: 0.95rem;"><?= \app\helpers\SvgHelper::icon('calendar-week', ['class' => 'text-primary me-1']) ?> Analisis Mingguan (Minggu Dimulai: <span class="app-num"><?= Html::encode($currentWeekly->week_start) ?></span>)</strong>
        <span class="badge bg-light text-dark border badge-readable app-num">Confidence Score: <?= $currentWeekly->score ?>%</span>
    </div>
    <div class="card-body p-3 p-md-4">
        <div class="row app-grid-wide text-center">
            <div class="col-6 col-md-4 col-xl">
                <div class="app-stat-tile">
                    <div class="app-label mb-1">Buy Ratio</div>
                    <div class="fw-bold fs-5 text-success app-num"><?= Yii::$app->formatter->asRatioPercent($currentWeekly->buy_ratio) ?></div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl">
                <div class="app-stat-tile">
                    <div class="app-label mb-1">Sell Ratio</div>
                    <div class="fw-bold fs-5 text-danger app-num"><?= Yii::$app->formatter->asRatioPercent($currentWeekly->sell_ratio) ?></div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-xl">
                <div class="app-stat-tile">
                    <div class="app-label mb-1">Vol Growth</div>
                    <div class="fw-bold fs-5 text-dark app-num"><?= $currentWeekly->volume_growth !== null ? Yii::$app->formatter->asPercent($currentWeekly->volume_growth) : '-' ?></div>
                </div>
            </div>
            <div class="col-6 col-md-6 col-xl">
                <div class="app-stat-tile">
                    <div class="app-label mb-1">Aktivitas RVOL</div>
                    <div class="fw-bold fs-5 text-primary app-num"><?= $currentWeekly->rvol !== null ? round($currentWeekly->rvol, 2) . 'x Volume Rata-rata' : '-' ?></div>
                </div>
            </div>
            <div class="col-12 col-md-6 col-xl">
                <div class="app-stat-tile">
                    <div class="app-label mb-1">Klasifikasi Sinyal</div>
                    <div class="mt-1"><?= SignalBadge::widget(['signal' => $currentWeekly->signal]) ?></div>
                </div>
            </div>
        </div>

        <?php if ($currentSignal !== null && count($currentSignal->getReasonList()) > 0): ?>
            <hr class="my-4">
            <div>
                <div class="app-label mb-2"><?= \app\helpers\SvgHelper::icon('check2-circle', ['class' => 'text-success me-1']) ?> Alasan &amp; Konfirmasi Sinyal:</div>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach ($currentSignal->getReasonList() as $reason): ?>
                        <span class="badge bg-success-subtle text-success border border-success badge-readable fw-normal">
                            <?= \app\helpers\SvgHelper::icon('check-lg', ['class' => 'me-1']) ?> <?= Html::encode($reason) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Chart Candlestick & Moving Averages -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0 fw-bold text-dark">
            <?= \app\helpers\SvgHelper::icon('graph-up', ['class' => 'text-primary me-1']) ?> Grafik Harga &amp; Volume (Candlestick + MA20/MA50/MA200)
        </h5>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge bg-warning text-dark badge-readable"><span style="color:#ff6600;">■</span> MA20</span>
            <span class="badge bg-primary text-white badge-readable"><span style="color:#0066ff;">■</span> MA50</span>
            <span class="badge bg-secondary text-white badge-readable"><span style="color:#9b59b6;">■</span> MA200</span>
            <span class="app-micro-note ms-1"><?= \app\helpers\SvgHelper::icon('mouse') ?> Scroll untuk zoom</span>
        </div>
    </div>
    <div class="card-body p-3 p-md-4">
        <div id="chart-stock" style="width:100%;height:520px;"></div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var chartDom = document.getElementById('chart-stock');
    if (!chartDom || typeof echarts === 'undefined') { return; }

    var myChart = echarts.init(chartDom);
    myChart.showLoading();

    fetch('<?= Url::to(['/stock/chart-data', 'symbol' => $stock->symbol]) ?>')
        .then(function (r) { return r.json(); })
        .then(function (d) {
            myChart.hideLoading();
            if (!d.dates || d.dates.length === 0) {
                chartDom.innerHTML = '<div class="text-center py-5 text-muted">Data historis belum tersedia.</div>';
                return;
            }

            var totalCount = d.dates.length;
            // Default tampilkan 70 candle terakhir
            var startPercent = totalCount > 70 ? Math.floor(((totalCount - 70) / totalCount) * 100) : 0;

            var option = {
                tooltip: {
                    trigger: 'axis',
                    axisPointer: { type: 'cross' }
                },
                grid: [
                    { left: '3%', right: '2%', top: '8%', height: '60%', containLabel: true },
                    { left: '3%', right: '2%', top: '74%', height: '18%', containLabel: true }
                ],
                xAxis: [
                    {
                        type: 'category',
                        data: d.dates,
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
                        data: d.dates,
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
                    {
                        scale: true,
                        splitArea: { show: true }
                    },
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
                    {
                        type: 'inside',
                        xAxisIndex: [0, 1],
                        start: startPercent,
                        end: 100
                    },
                    {
                        show: true,
                        xAxisIndex: [0, 1],
                        type: 'slider',
                        bottom: '2%',
                        start: startPercent,
                        end: 100
                    }
                ],
                series: [
                    {
                        name: 'Candlestick',
                        type: 'candlestick',
                        data: d.kline,
                        itemStyle: {
                            color: '#26a69a',
                            color0: '#ef5350',
                            borderColor: '#26a69a',
                            borderColor0: '#ef5350'
                        }
                    },
                    {
                        name: 'MA20',
                        type: 'line',
                        data: d.ma20,
                        smooth: true,
                        lineStyle: { color: '#ff6600', width: 1.5 }
                    },
                    {
                        name: 'MA50',
                        type: 'line',
                        data: d.ma50,
                        smooth: true,
                        lineStyle: { color: '#0066ff', width: 1.5 }
                    },
                    {
                        name: 'MA200',
                        type: 'line',
                        data: d.ma200 || [],
                        smooth: true,
                        lineStyle: { color: '#9b59b6', width: 1.5 }
                    },
                    {
                        name: 'Volume',
                        type: 'bar',
                        xAxisIndex: 1,
                        yAxisIndex: 1,
                        data: d.volumes.map(function (v) {
                            return {
                                value: v[1],
                                itemStyle: { color: v[0] === 1 ? '#26a69a' : '#ef5350' }
                            };
                        })
                    }
                ]
            };

            myChart.setOption(option);
            window.addEventListener('resize', function () { myChart.resize(); });
        })
        .catch(function (err) {
            myChart.hideLoading();
            console.error('Chart data fetch error:', err);
        });
});
</script>

<!-- Trend Mingguan RVOL & Buying Pressure -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header app-card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold text-dark">
            <?= \app\helpers\SvgHelper::icon('bar-chart-steps', ['class' => 'text-info me-1']) ?> Tren Mingguan RVOL &amp; Tekanan Beli (Buying Pressure)
        </h5>
    </div>
    <div class="card-body p-3 p-md-4">
        <div id="chart-weekly-trend" style="width:100%;height:320px;"></div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var trendDom = document.getElementById('chart-weekly-trend');
    if (!trendDom || typeof echarts === 'undefined') { return; }

    var trendChart = echarts.init(trendDom);
    trendChart.showLoading();

    fetch('<?= Url::to(['/stock/chart-data', 'symbol' => $stock->symbol]) ?>')
        .then(function (r) { return r.json(); })
        .then(function (d) {
            trendChart.hideLoading();
            if (!d.weeklyDates || d.weeklyDates.length === 0) {
                trendDom.innerHTML = '<div class="text-center py-4 text-muted">Data mingguan belum tersedia.</div>';
                return;
            }

            var trendOpt = {
                tooltip: { trigger: 'axis', axisPointer: { type: 'cross' } },
                grid: { left: '3%', right: '3%', bottom: '12%', containLabel: true },
                xAxis: { type: 'category', data: d.weeklyDates },
                yAxis: [
                    { type: 'value', position: 'left', name: 'RVOL' },
                    { type: 'value', position: 'right', name: 'Buy Pressure', min: 0, max: 1 }
                ],
                series: [
                    {
                        name: 'RVOL',
                        type: 'line',
                        yAxisIndex: 0,
                        data: d.weeklyRvol,
                        smooth: true,
                        lineStyle: { color: '#9a60b5', width: 2 },
                        areaStyle: { color: 'rgba(154, 96, 181, 0.12)' }
                    },
                    {
                        name: 'Buy Pressure',
                        type: 'bar',
                        yAxisIndex: 1,
                        data: d.weeklyBuyPressure.map(function (v) { return v !== null ? v : '-'; }),
                        itemStyle: { color: '#26a69a' }
                    }
                ]
            };

            trendChart.setOption(trendOpt);
            window.addEventListener('resize', function () { trendChart.resize(); });
        })
        .catch(function (err) {
            trendChart.hideLoading();
            console.error('Trend chart fetch error:', err);
        });
});
</script>

<!-- Riwayat Analisis Mingguan -->
<div class="table-card-unified mb-4">
    <div class="table-card-header app-card-header">
        <h5 class="mb-0 fw-bold text-dark">
            <?= \app\helpers\SvgHelper::icon('clock-history', ['class' => 'text-secondary me-1']) ?> Riwayat Analisis Mingguan
        </h5>
    </div>
    <div class="table-responsive">
        <?= GridView::widget([
            'dataProvider' => $weeklyProvider,
            'tableOptions' => ['class' => 'table table-unified table-hover align-middle mb-0'],
            'columns' => [
                [
                    'attribute' => 'week_start',
                    'header' => 'Awal Minggu',
                    'headerOptions' => ['style' => 'min-width: 145px'],
                    'contentOptions' => ['class' => 'app-num text-nowrap'],
                    'format' => 'raw',
                    'value' => function ($m) {
                        return '<strong>' . Html::encode($m->week_start) . '</strong>';
                    },
                ],
                [
                    'attribute' => 'buy_ratio',
                    'header' => 'Buy Ratio',
                    'headerOptions' => ['style' => 'min-width: 120px'],
                    'contentOptions' => ['class' => 'app-num fw-semibold text-success'],
                    'format' => 'percent',
                    'value' => function ($m) { return $m->buy_ratio; },
                ],
                [
                    'attribute' => 'sell_ratio',
                    'header' => 'Sell Ratio',
                    'headerOptions' => ['style' => 'min-width: 120px'],
                    'contentOptions' => ['class' => 'app-num fw-semibold text-danger'],
                    'format' => 'percent',
                    'value' => function ($m) { return $m->sell_ratio; },
                ],
                [
                    'attribute' => 'volume_growth',
                    'header' => 'Vol Growth',
                    'headerOptions' => ['style' => 'min-width: 130px'],
                    'contentOptions' => ['class' => 'app-num'],
                    'format' => 'percent',
                    'value' => function ($m) { return $m->volume_growth; },
                ],
                [
                    'attribute' => 'rvol',
                    'header' => 'RVOL',
                    'headerOptions' => ['style' => 'min-width: 110px'],
                    'contentOptions' => ['class' => 'app-num fw-semibold'],
                    'value' => function ($m) { return $m->rvol !== null ? round($m->rvol, 2) . 'x' : '-'; },
                ],
                [
                    'attribute' => 'score',
                    'header' => 'Skor',
                    'headerOptions' => ['style' => 'min-width: 115px'],
                    'contentOptions' => ['class' => 'app-num'],
                    'format' => 'raw',
                    'value' => function ($m) {
                        $badge = $m->score >= 65 ? 'success' : ($m->score >= 35 ? 'warning text-dark' : 'danger');
                        return '<span class="badge bg-' . $badge . ' badge-readable">' . $m->score . '/100</span>';
                    },
                ],
                [
                    'attribute' => 'signal',
                    'header' => 'Sinyal',
                    'headerOptions' => ['style' => 'min-width: 150px'],
                    'value' => function ($m) { return SignalBadge::widget(['signal' => $m->signal]); },
                    'format' => 'raw',
                ],
            ],
        ]) ?>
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

        // Tampilkan state loading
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
                // Reload halaman agar seluruh analisis, chart, dan metrik terbaru langsung ter-render ulang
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
            // Jika AJAX diblokir atau error jaringan, fallback direct navigation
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
