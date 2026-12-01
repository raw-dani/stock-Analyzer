<?php

/** @var yii\web\View $this */
/** @var string|null $lastWeek */
/** @var int $marketVolume */
/** @var float $buyPressure */
/** @var app\models\WeeklyAnalysis[] $topBuy */
/** @var app\models\WeeklyAnalysis[] $topSell */
/** @var app\models\WeeklyAnalysis[] $topRanked */
/** @var app\models\Signal[] $recentBuySignals */
/** @var array $signalCount */
/** @var array $dailyStats */
/** @var array $portfolioData */
/** @var array $confluencePicks */
/** @var app\models\StockLearningRun[] $topAiModels */
/** @var int $totalTrackedStocks */
/** @var app\models\Stock[]|null $availableStocks */

use app\widgets\SignalBadge;
use yii\bootstrap5\Html;
use yii\helpers\Url;

$this->title = 'Market & Strategy Intelligence Dashboard';
$fmt = Yii::$app->formatter;

$lastDailyDate = $dailyStats['date'] ?? null;
$gainersCount = $dailyStats['gainersCount'] ?? 0;
$losersCount = $dailyStats['losersCount'] ?? 0;
$totalDaily = $dailyStats['totalStocks'] ?? 0;
$dailyAdvRatio = $totalDaily > 0 ? round(($gainersCount / $totalDaily) * 100, 1) : 50;
?>

<div class="dashboard-index">
    <!-- Header Page & Quick Actions -->
    <div class="card border-0 shadow-sm mb-4 app-hero-header">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="app-hero-icon text-primary bg-primary bg-opacity-10">
                        <?= \app\helpers\SvgHelper::icon('speedometer2') ?>
                    </div>
                    <div>
                        <h1 class="app-hero-title mb-1">
                            <?= Html::encode($this->title) ?>
                        </h1>
                        <p class="app-hero-desc mb-0">
                            Pusat navigasi dan pemantauan menyeluruh: Volume Breakout Institusi, Pola Reversal, Confluence Multi-Indikator, serta Portofolio Aktif Anda.
                        </p>
                    </div>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="<?= Url::to(['/stock-learning/index']) ?>" class="btn btn-primary btn-sm px-3 shadow-sm fw-bold rounded-pill">
                        <i class="bi bi-cpu me-1"></i> AI Learning Engine
                    </a>
                    <a href="<?= Url::to(['/strategy-confluence/index']) ?>" class="btn btn-outline-primary btn-sm px-3 shadow-sm fw-semibold rounded-pill">
                        <?= \app\helpers\SvgHelper::icon('bullseye', ['class' => 'me-1']) ?> Confluence PRO
                    </a>
                    <a href="<?= Url::to(['/portfolio/index']) ?>" class="btn btn-success btn-sm px-3 shadow-sm fw-bold rounded-pill">
                        <?= \app\helpers\SvgHelper::icon('briefcase-fill', ['class' => 'me-1']) ?> Portofolio
                    </a>
                    <a href="<?= Url::to(['/scanner/index']) ?>" class="btn btn-outline-secondary btn-sm px-3 shadow-sm fw-semibold rounded-pill">
                        <?= \app\helpers\SvgHelper::icon('search', ['class' => 'me-1']) ?> Volume Scanner
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- 🔍 Universal Stock Search & Multi-Strategy Analysis Launcher -->
    <div class="card border-0 shadow-sm mb-4 bg-white rounded-3 border-start border-4 border-primary">
        <div class="card-body p-3 p-md-4">
            <?php 
            $missingStockData = Yii::$app->session->getFlash('stock_not_found');
            $missingSymbol = is_array($missingStockData) ? ($missingStockData['symbol'] ?? '') : (string) Yii::$app->request->get('missing', '');
            ?>
            <?php if (!empty($missingSymbol)): ?>
                <!-- Banner Penawaran Tambah Saham dari Yahoo Finance -->
                <div class="alert alert-warning border border-warning shadow-sm rounded-3 mb-3 p-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <div class="p-2 rounded-circle bg-warning text-dark d-flex align-items-center justify-content-center" style="width: 44px; height: 44px;">
                                <?= \app\helpers\SvgHelper::icon('plus-circle-fill', ['class' => 'fs-4']) ?>
                            </div>
                            <div>
                                <h6 class="fw-bold mb-1 text-dark">
                                    Simbol "<?= Html::encode($missingSymbol) ?>" Belum Terdaftar di Database
                                </h6>
                                <p class="small text-muted mb-0">
                                    Apakah Anda ingin memverifikasi kode saham ini langsung ke <strong>Yahoo Finance</strong> dan menambahkannya ke daftar analisa aplikasi?
                                </p>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="<?= Url::to(['/stock/check-and-add', 'symbol' => $missingSymbol]) ?>" class="btn btn-success btn-sm px-3 fw-bold rounded-pill shadow-xs d-flex align-items-center gap-1">
                                <?= \app\helpers\SvgHelper::icon('check2-circle') ?> Cek Yahoo Finance &amp; Daftarkan Saham
                            </a>
                            <a href="<?= Url::to(['/dashboard/index']) ?>" class="btn btn-outline-secondary btn-sm px-3 rounded-pill">
                                Batal
                            </a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="row align-items-center app-grid-wide">
                <div class="col-lg-5">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="badge bg-primary-subtle text-primary fw-bold badge-readable">
                            <?= \app\helpers\SvgHelper::icon('search', ['class' => 'me-1']) ?> Analisis Cepat Saham
                        </span>
                        <span class="app-micro-note fw-semibold">Rangkuman 10 Strategi &amp; Keputusan Beli</span>
                    </div>
                    <h5 class="fw-bold mb-1 text-dark">Cari Kode Saham &amp; Cek &ldquo;Waktunya Beli atau Tidak&rdquo;</h5>
                    <p class="app-micro-note mb-0" style="font-size: 0.875rem; line-height: 1.55;">
                        Masukkan simbol saham untuk melihat sintesis gabungan: AI Learning Engine, Confluence, Moving Average, RSI, Bollinger Bands, Stochastic, Fibonacci, Pola Reversal, serta jalankan scanner instan.
                    </p>
                </div>
                <div class="col-lg-7">
                    <form action="<?= Url::to(['/stock/search']) ?>" method="get" class="row app-grid-wide align-items-center">
                        <div class="col-sm-8 col-12 position-relative">
                            <div class="input-group">
                                <span class="input-group-text bg-light border-end-0 text-muted">
                                    <?= \app\helpers\SvgHelper::icon('search') ?>
                                </span>
                                <input list="dashboardStockList" name="symbol" class="form-control form-control-lg border-start-0 text-uppercase fw-bold fs-6" placeholder="Ketik kode saham (cth: AAPL, NVDA, TSLA, MSFT)..." required autocomplete="off" style="letter-spacing: 1px;">
                            </div>
                            <?php if (!empty($availableStocks)): ?>
                                <datalist id="dashboardStockList">
                                    <?php foreach ($availableStocks as $stk): ?>
                                        <option value="<?= Html::encode($stk->symbol) ?>"><?= Html::encode($stk->name) ?> (<?= Html::encode($stk->exchange) ?>) - <?= Html::encode($stk->sector ?? '') ?></option>
                                    <?php endforeach; ?>
                                </datalist>
                            <?php endif; ?>
                        </div>
                        <div class="col-sm-4 col-12 d-grid">
                            <button type="submit" class="btn btn-primary btn-lg fw-bold shadow-sm d-flex align-items-center justify-content-center gap-2">
                                <?= \app\helpers\SvgHelper::icon('arrow-right-circle') ?> Analisis Saham
                            </button>
                        </div>
                    </form>
                    <!-- Quick Popular Chips -->
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                        <span class="app-micro-note fw-semibold me-1">Sering Dicari:</span>
                        <?php foreach (['NVDA', 'AAPL', 'TSLA', 'MSFT', 'AMZN', 'META', 'GOOGL', 'AMD'] as $popSymbol): ?>
                            <a href="<?= Url::to(['/stock/view', 'symbol' => $popSymbol]) ?>" class="badge bg-light text-dark text-decoration-none border badge-readable hover-shadow">
                                <?= $popSymbol ?>
                            </a>
                        <?php endforeach; ?>
                        <a href="<?= Url::to(['/stock-learning/index']) ?>" class="badge bg-primary-subtle text-primary text-decoration-none border border-primary border-opacity-25 badge-readable ms-md-auto">
                            <i class="bi bi-cpu me-1"></i>Buka AI Learning Engine &raquo;
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Navigation Hub to All Available Features in the App -->
    <div class="row app-grid-wide mb-4">
        <!-- 1. AI Learning Engine -->
        <div class="col-6 col-md-3 col-xl-3">
            <a href="<?= Url::to(['/stock-learning/index']) ?>" class="card text-decoration-none border-0 shadow-sm bg-white h-100 hover-card p-3 p-md-4 text-center rounded-3 position-relative" style="border-top: 3px solid #0284c7 !important;">
                <span class="position-absolute top-0 end-0 badge bg-primary text-white badge-readable m-2">AI OPTIMIZER</span>
                <div class="text-primary mb-2" style="font-size: 1.5rem;"><i class="bi bi-cpu"></i></div>
                <div class="fw-bold text-dark mb-1" style="font-size: 0.92rem;">AI Learning Engine</div>
                <div class="app-micro-note">Algoritma Genetika &amp; WFO</div>
            </a>
        </div>
        <!-- 2. Portofolio & DCA -->
        <div class="col-6 col-md-3 col-xl-3">
            <a href="<?= Url::to(['/portfolio/index']) ?>" class="card text-decoration-none border-0 shadow-sm bg-white h-100 hover-card p-3 p-md-4 text-center rounded-3">
                <div class="text-success mb-2" style="font-size: 1.5rem;"><?= \app\helpers\SvgHelper::icon('wallet2') ?></div>
                <div class="fw-bold text-dark mb-1" style="font-size: 0.92rem;">Portofolio &amp; DCA</div>
                <div class="app-micro-note">Target Profit &amp; Avg Down</div>
            </a>
        </div>
        <!-- 3. Confluence PRO -->
        <div class="col-6 col-md-3 col-xl-3">
            <a href="<?= Url::to(['/strategy-confluence/index']) ?>" class="card text-decoration-none border-0 shadow-sm bg-white h-100 hover-card p-3 p-md-4 text-center rounded-3">
                <div class="text-primary mb-2" style="font-size: 1.5rem;"><?= \app\helpers\SvgHelper::icon('diagram-3-fill') ?></div>
                <div class="fw-bold text-dark mb-1" style="font-size: 0.92rem;">Confluence PRO</div>
                <div class="app-micro-note">MA + RSI + MACD + Fibo</div>
            </a>
        </div>
        <!-- 4. Stochastic Rebound -->
        <div class="col-6 col-md-3 col-xl-3">
            <a href="<?= Url::to(['/stochastic/index']) ?>" class="card text-decoration-none border-0 shadow-sm bg-white h-100 hover-card p-3 p-md-4 text-center rounded-3">
                <div class="text-cyan mb-2" style="font-size: 1.5rem;"><i class="bi bi-lightning-charge-fill"></i></div>
                <div class="fw-bold text-dark mb-1" style="font-size: 0.92rem;">Stochastic Strategy</div>
                <div class="app-micro-note">Quick +3% Rebound</div>
            </a>
        </div>
        <!-- 5. Double Bottom -->
        <div class="col-6 col-md-3 col-xl-3">
            <a href="<?= Url::to(['/double-bottom/index']) ?>" class="card text-decoration-none border-0 shadow-sm bg-white h-100 hover-card p-3 p-md-4 text-center rounded-3">
                <div class="text-cyan mb-2" style="font-size: 1.5rem;"><?= \app\helpers\SvgHelper::icon('graph-down') ?></div>
                <div class="fw-bold text-dark mb-1" style="font-size: 0.92rem;">Double Bottom</div>
                <div class="app-micro-note">W-Formation Reversal</div>
            </a>
        </div>
        <!-- 6. Triple Bottom -->
        <div class="col-6 col-md-3 col-xl-3">
            <a href="<?= Url::to(['/triple-bottom/index']) ?>" class="card text-decoration-none border-0 shadow-sm bg-white h-100 hover-card p-3 p-md-4 text-center rounded-3">
                <div class="text-warning-emphasis mb-2" style="font-size: 1.5rem;"><?= \app\helpers\SvgHelper::icon('water') ?></div>
                <div class="fw-bold text-dark mb-1" style="font-size: 0.92rem;">Triple Bottom</div>
                <div class="app-micro-note">Kuat Menahan Support</div>
            </a>
        </div>
        <!-- 7. RSI & Momentum -->
        <div class="col-6 col-md-3 col-xl-3">
            <a href="<?= Url::to(['/rsi-double-bottom/index']) ?>" class="card text-decoration-none border-0 shadow-sm bg-white h-100 hover-card p-3 p-md-4 text-center rounded-3">
                <div class="text-danger mb-2" style="font-size: 1.5rem;"><?= \app\helpers\SvgHelper::icon('activity') ?></div>
                <div class="fw-bold text-dark mb-1" style="font-size: 0.92rem;">RSI &amp; Momentum</div>
                <div class="app-micro-note">Oversold &amp; Divergensi</div>
            </a>
        </div>
        <!-- 8. Candlestick Scanner -->
        <div class="col-6 col-md-3 col-xl-3">
            <a href="<?= Url::to(['/candlestick/index']) ?>" class="card text-decoration-none border-0 shadow-sm bg-white h-100 hover-card p-3 p-md-4 text-center rounded-3">
                <div class="text-dark mb-2" style="font-size: 1.5rem;"><?= \app\helpers\SvgHelper::icon('bar-chart-steps') ?></div>
                <div class="fw-bold text-dark mb-1" style="font-size: 0.92rem;">Candlestick Scanner</div>
                <div class="app-micro-note">Hammer, Engulfing, Vol</div>
            </a>
        </div>
    </div>

    <!-- Personal Portfolio Banner (if Logged in) -->
    <?php if (!$portfolioData['isGuest']): ?>
    <div class="card border-0 shadow-sm bg-primary bg-gradient text-white mb-4 rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <span class="badge bg-white text-primary badge-readable mb-2 fw-semibold">Portofolio Pengguna Aktif</span>
                    <h4 class="fw-bold mb-1 text-white">
                        <?= \app\helpers\SvgHelper::icon('person-circle', ['class' => 'me-1']) ?> Halo, <?= Html::encode(Yii::$app->user->identity->username) ?>
                    </h4>
                    <p class="mb-0" style="color: #e0e7ff; font-size: 0.9rem; line-height: 1.55;">
                        <?php if ($portfolioData['count'] > 0): ?>
                            Anda memiliki <strong class="text-white"><?= $portfolioData['count'] ?> posisi saham</strong> aktif. Pantau target keuntungan atau manfaatkan strategi Averaging Down.
                        <?php else: ?>
                            Portofolio Anda masih kosong. Daftarkan saham yang sudah Anda beli untuk memantau target profit dan kalkulasi modal otomatis!
                        <?php endif; ?>
                    </p>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <?php if ($portfolioData['count'] > 0): ?>
                        <div class="px-3 py-2 rounded-3" style="background: rgba(255, 255, 255, 0.14); border: 1px solid rgba(255, 255, 255, 0.2);">
                            <div style="color: #e0e7ff; font-size: 0.78rem; font-weight: 600;">Total Nilai Saham</div>
                            <div class="fs-4 fw-bold text-white app-num"><?= $fmt->asCurrency($portfolioData['currentValue']) ?></div>
                        </div>
                        <div class="px-3 py-2 rounded-3" style="background: rgba(255, 255, 255, 0.14); border: 1px solid rgba(255, 255, 255, 0.2);">
                            <div class="mb-1" style="color: #e0e7ff; font-size: 0.78rem; font-weight: 600;">Status Posisi</div>
                            <div class="d-flex gap-2">
                                <span class="badge bg-success badge-readable app-num"><?= $portfolioData['profitCount'] ?> Profit</span>
                                <span class="badge bg-danger badge-readable app-num"><?= $portfolioData['lossCount'] ?> Minus</span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <a href="<?= Url::to(['/portfolio/index']) ?>" class="btn btn-light fw-bold px-3 shadow-sm rounded-pill">
                        Kelola Portofolio &raquo;
                    </a>
                </div>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="alert alert-info border-0 shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 rounded-3">
        <div style="line-height: 1.55;">
            <?= \app\helpers\SvgHelper::icon('info-circle-fill', ['class' => 'me-2 fs-5 align-middle']) ?>
            <strong>Kelola Portofolio Pribadi Anda:</strong> Masuk atau daftar akun untuk melacak saham yang Anda miliki, kalkulasi target jual +3%, dan simulasi Averaging Down.
        </div>
        <div class="d-flex gap-2">
            <a href="<?= Url::to(['/site/login']) ?>" class="btn btn-primary btn-sm px-3 fw-bold rounded-pill">Login</a>
            <a href="<?= Url::to(['/site/register']) ?>" class="btn btn-outline-primary btn-sm px-3 fw-bold rounded-pill">Register</a>
        </div>
    </div>
    <?php endif; ?>

    <!-- KPI Metric Cards: Market Sentiment & Weekly Volume -->
    <div class="row app-grid-wide mb-4">
        <!-- Market Breadth / Advance-Decline -->
        <div class="col-6 col-lg-3">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-emerald">
                <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <span class="kpi-label mb-0">Market Breadth (Harian)</span>
                            <span class="badge bg-light text-dark border badge-readable app-num"><?= Html::encode($lastDailyDate ?? 'N/A') ?></span>
                        </div>
                        <div class="d-flex flex-wrap align-items-baseline gap-2 mb-2">
                            <div class="kpi-value mb-0 app-num" style="color: #059669;"><?= $gainersCount ?> Naik</div>
                            <span class="app-micro-note">vs</span>
                            <div class="h5 text-danger fw-bold mb-0 app-num"><?= $losersCount ?> Turun</div>
                        </div>
                        <div class="progress" style="height: 6px;">
                            <div class="progress-bar bg-success" style="width: <?= $dailyAdvRatio ?>%"></div>
                            <div class="progress-bar bg-danger" style="width: <?= 100 - $dailyAdvRatio ?>%"></div>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between gap-2 app-micro-note app-num mt-1">
                        <span><?= $dailyAdvRatio ?>% Advancing</span>
                        <span>Total <?= $totalDaily ?> Saham</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Market Volume (Mingguan) -->
        <div class="col-6 col-lg-3">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-indigo">
                <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label mb-2">Total Volume Pasar</div>
                        <div class="kpi-value app-num" style="color: #4f46e5;"><?= $fmt->asVolume($marketVolume) ?></div>
                    </div>
                    <div class="kpi-subtext app-micro-note mt-1">
                        Minggu: <strong class="text-dark app-num"><?= Html::encode($lastWeek ?? 'N/A') ?></strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- Buy Pressure (Akumulasi Institusi) -->
        <div class="col-6 col-lg-3">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-cyan">
                <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <div class="kpi-label mb-2">Rasio Tekanan Beli</div>
                        <div class="kpi-value app-num" style="color: #0e7490;"><?= $fmt->asRatioPercent($buyPressure) ?></div>
                        <div class="progress my-2" style="height: 6px;">
                            <div class="progress-bar bg-success" style="width: <?= round($buyPressure * 100) ?>%"></div>
                            <div class="progress-bar bg-danger" style="width: <?= round((1 - $buyPressure) * 100) ?>%"></div>
                        </div>
                    </div>
                    <div class="kpi-subtext app-micro-note mt-1">
                        Institusional Akumulasi (Buy / Total)
                    </div>
                </div>
            </div>
        </div>

        <!-- Total Sinyal Terverifikasi -->
        <div class="col-6 col-lg-3">
            <div class="kpi-card-unified card border-0 shadow-sm h-100 kpi-accent-amber">
                <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between gap-2">
                    <div>
                        <?php
                            $signalMap = [];
                            foreach ($signalCount as $row) {
                                $signalMap[$row['signal']] = (int) $row['cnt'];
                            }
                            $strongBuy = ($signalMap['STRONG_BUY'] ?? 0) + ($signalMap['BUY'] ?? 0);
                            $totalSignals = array_sum($signalMap);
                        ?>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <span class="kpi-label mb-0">Sinyal Buy / Strong Buy</span>
                            <span class="badge bg-success-subtle text-success border border-success-subtle badge-readable app-num"><?= $strongBuy ?> Aktif</span>
                        </div>
                        <div class="kpi-value app-num" style="color: #b45309;"><?= $strongBuy ?> <span class="fs-6 fw-normal text-muted">/ <?= $totalSignals ?> sinyal</span></div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-1">
                        <?php foreach ($signalCount as $row): ?>
                            <span class="badge bg-light text-dark border badge-readable app-num">
                                <?= Html::encode($row['signal']) ?>: <strong><?= $row['cnt'] ?></strong>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Multi-Indicator Confluence Picks Section (PRO Feature Highlights) -->
    <?php if (!empty($confluencePicks)): ?>
    <div class="table-card-unified mb-4">
        <div class="table-card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 class="fw-bold mb-1 text-dark">
                    <?= \app\helpers\SvgHelper::icon('stars', ['class' => 'text-warning me-2']) ?>Pilihan Saham Potensial: Confluence Strategy (PRO)
                </h5>
                <span class="app-micro-note">Peringkat keselarasan teknikal (Fibonacci Golden Pocket 61.8%, RSI, Moving Average &amp; MACD)</span>
            </div>
            <a href="<?= Url::to(['/strategy-confluence/index']) ?>" class="btn btn-outline-primary btn-sm px-3 fw-bold rounded-pill">
                Lihat Semua (Full Scan) &raquo;
            </a>
        </div>
        <div class="table-responsive">
            <table class="table table-unified table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="min-width: 165px;">Simbol</th>
                            <th class="text-end" style="min-width: 130px;">Harga Terakhir</th>
                            <th style="min-width: 165px;">Confluence Score</th>
                            <th style="min-width: 155px;">Sinyal Rekomendasi</th>
                            <th class="text-center" style="min-width: 95px;">RSI (14)</th>
                            <th style="min-width: 185px;">Golden Pocket (61.8%)</th>
                            <th class="text-center" style="min-width: 135px;">Rasio R:R Target</th>
                            <th class="text-end" style="min-width: 120px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($confluencePicks as $pick): ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-dark fs-6"><?= Html::encode($pick['symbol']) ?></div>
                                <div class="app-micro-note"><?= Html::encode($pick['name'] ?? '') ?></div>
                            </td>
                            <td class="text-end fw-bold text-dark app-num">
                                $<?= number_format((float)$pick['current_price'], 2) ?>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height: 6px; min-width: 65px;">
                                        <div class="progress-bar bg-success" style="width: <?= min(100, $pick['confluence_score']) ?>%"></div>
                                    </div>
                                    <span class="fw-bold text-success app-num" style="font-size: 0.875rem;"><?= $pick['confluence_score'] ?></span>
                                </div>
                            </td>
                            <td>
                                <?php
                                    $actionBadgeClass = match($pick['action']) {
                                        'STRONG_BUY' => 'bg-success',
                                        'BUY' => 'bg-primary',
                                        'WATCH' => 'bg-warning text-dark',
                                        default => 'bg-secondary',
                                    };
                                ?>
                                <span class="badge <?= $actionBadgeClass ?> badge-readable"><?= Html::encode($pick['action']) ?></span>
                            </td>
                            <td class="text-center app-num">
                                <span class="fw-semibold <?= $pick['rsi'] <= 35 ? 'text-success' : ($pick['rsi'] >= 70 ? 'text-danger' : 'text-dark') ?>">
                                    <?= round($pick['rsi'], 1) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($pick['in_golden_pocket'])): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning badge-readable">
                                        <?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'me-1']) ?> Area Golden Pocket
                                    </span>
                                <?php else: ?>
                                    <span class="app-micro-note">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center app-num">
                                <span class="badge bg-light text-dark border badge-readable">
                                    1 : <?= number_format((float)($pick['rr_ratio'] ?? 2.0), 1) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <a href="<?= Url::to(['/strategy-confluence/detail', 'symbol' => $pick['symbol']]) ?>" class="btn btn-outline-primary btn-sm px-3 text-nowrap">
                                    <?= \app\helpers\SvgHelper::icon('graph-up', ['class' => 'me-1']) ?> Analisis
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- 🤖 AI Learning Engine — Model Adaptif Terlatih Paling Handal -->
    <?php if (!empty($topAiModels)): ?>
    <div class="table-card-unified mb-4 border-0 shadow-sm rounded-4 overflow-hidden" style="border-left: 4px solid #0284c7 !important;">
        <div class="table-card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <span class="badge bg-primary bg-opacity-10 text-primary p-2 rounded-2"><i class="bi bi-cpu fs-6"></i></span>
                    <h5 class="fw-bold mb-0 text-dark">
                        Model Trading Adaptif AI (Stock Learning Engine)
                    </h5>
                    <span class="badge bg-primary-subtle text-primary border border-primary border-opacity-25 badge-readable">AI Genetic Optimizer</span>
                </div>
                <span class="app-micro-note">Hasil optimasi algoritma genetika dengan validasi independen Walk-Forward (Anti-Overfitting)</span>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= Url::to(['/stock-learning/index', 'view' => 'screener']) ?>" class="btn btn-outline-danger btn-sm px-3 fw-bold rounded-pill shadow-xs">
                    <i class="bi bi-radar me-1"></i> AI Daily Screener
                </a>
                <a href="<?= Url::to(['/stock-learning/index']) ?>" class="btn btn-outline-primary btn-sm px-3 fw-bold rounded-pill shadow-xs">
                    Semua Model AI &raquo;
                </a>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-unified table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th style="min-width: 170px;">Saham</th>
                        <th style="min-width: 185px;">Strategi Basis</th>
                        <th style="min-width: 120px;">Timeframe</th>
                        <th class="text-center" style="min-width: 165px;">Out-of-Sample Win Rate</th>
                        <th class="text-center" style="min-width: 120px;">In-Sample WR</th>
                        <th class="text-center" style="min-width: 120px;">Profit Factor</th>
                        <th class="text-center" style="min-width: 130px;">Maks Drawdown</th>
                        <th class="text-end" style="min-width: 140px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($topAiModels as $model): ?>
                    <?php 
                        $oosWr = (float)($model->oos_win_rate ?? 0);
                        $wrBadgeClass = ($oosWr >= 60.0) ? 'text-success fw-bold' : (($oosWr >= 50.0) ? 'text-primary fw-bold' : 'text-danger fw-bold');
                        $stratLabel = match($model->strategy_type) {
                            'stochastic' => 'Stochastic Oscillator',
                            'rsi_momentum' => 'RSI Momentum',
                            'multi_indicator' => 'Multi-Indicator Confluence',
                            default => $model->strategy_type,
                        };
                        $tfLabel = match((int)$model->timeframe) {
                            1 => '1 Jam (1H)',
                            4 => '4 Jam (4H)',
                            default => 'Daily (1D)',
                        };
                    ?>
                    <tr>
                        <td>
                            <div class="fw-bold text-dark font-monospace fs-6"><?= Html::encode($model->symbol) ?></div>
                            <div class="app-micro-note text-truncate" style="max-width: 185px;"><?= Html::encode($model->stock->name ?? '') ?></div>
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border badge-readable"><?= Html::encode($stratLabel) ?></span>
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border badge-readable"><?= $tfLabel ?></span>
                        </td>
                        <td class="text-center app-num">
                            <?php if ($model->oos_win_rate !== null): ?>
                                <span class="fs-6 <?= $wrBadgeClass ?>"><?= number_format($oosWr, 1) ?>%</span>
                            <?php else: ?>
                                <span class="badge bg-light text-dark border badge-readable">0 Trade (OOS)</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center app-num fw-semibold" style="color: #475569;">
                            <?= $model->is_win_rate !== null ? number_format((float)$model->is_win_rate, 1) . '%' : '-' ?>
                        </td>
                        <td class="text-center app-num fw-semibold text-dark">
                            <?= ($model->profit_factor !== null && (float)$model->profit_factor > 0) ? number_format((float)$model->profit_factor, 2) : '1.00' ?>
                        </td>
                        <td class="text-center app-num fw-semibold text-danger">
                            <?= ($model->max_drawdown !== null && (float)$model->max_drawdown > 0) ? '-' . number_format((float)$model->max_drawdown, 1) . '%' : '0.0%' ?>
                        </td>
                        <td class="text-end">
                            <a href="<?= Url::to(['/stock-learning/detail', 'symbol' => $model->symbol]) ?>" class="btn btn-primary btn-sm px-3 shadow-xs fw-semibold text-nowrap">
                                <i class="bi bi-eye-fill me-1"></i> Buka Model
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Daily Movers: Top Gainers, Losers, and Volume Leaders -->
    <div class="row app-grid-wide mb-4">
        <!-- Top Gainers -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100 overflow-hidden">
                <div class="card-header app-card-header d-flex justify-content-between align-items-center gap-2">
                    <h6 class="fw-bold mb-0 text-success">
                        <?= \app\helpers\SvgHelper::icon('arrow-up-right-circle-fill', ['class' => 'me-1']) ?> Top Gainers Harian
                    </h6>
                    <span class="app-micro-note app-num"><?= Html::encode($lastDailyDate ?? '') ?></span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-unified table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="min-width: 145px;">Saham</th>
                                    <th class="text-end" style="min-width: 100px;">Harga</th>
                                    <th class="text-end" style="min-width: 110px;">Perubahan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dailyStats['topGainers'] as $g): 
                                    $gainPct = $g->open > 0 ? round(($g->close - $g->open) / $g->open * 100, 2) : 0;
                                ?>
                                <tr>
                                    <td>
                                        <?= Html::a(Html::encode($g->stock->symbol), ['/stock/view', 'symbol' => $g->stock->symbol], ['class' => 'fw-bold text-decoration-none text-primary']) ?>
                                        <div class="app-micro-note text-truncate" style="max-width: 150px;"><?= Html::encode($g->stock->name ?? '') ?></div>
                                    </td>
                                    <td class="text-end app-num">
                                        <div class="fw-semibold text-dark">$<?= number_format((float)$g->close, 2) ?></div>
                                    </td>
                                    <td class="text-end app-num">
                                        <span class="badge bg-success-subtle text-success border border-success-subtle badge-readable fw-bold">
                                            +<?= number_format($gainPct, 2) ?>%
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Losers (Potensial Averaging Down & Buy on Dip) -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100 overflow-hidden">
                <div class="card-header app-card-header d-flex justify-content-between align-items-center gap-2">
                    <h6 class="fw-bold mb-0 text-danger">
                        <?= \app\helpers\SvgHelper::icon('arrow-down-right-circle-fill', ['class' => 'me-1']) ?> Top Decliners (Buy on Dip)
                    </h6>
                    <span class="badge bg-light text-dark border badge-readable">Peluang Rebound</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-unified table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="min-width: 145px;">Saham</th>
                                    <th class="text-end" style="min-width: 100px;">Harga</th>
                                    <th class="text-end" style="min-width: 110px;">Perubahan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dailyStats['topLosers'] as $l): 
                                    $dropPct = $l->open > 0 ? round(($l->close - $l->open) / $l->open * 100, 2) : 0;
                                ?>
                                <tr>
                                    <td>
                                        <?= Html::a(Html::encode($l->stock->symbol), ['/stock/view', 'symbol' => $l->stock->symbol], ['class' => 'fw-bold text-decoration-none text-primary']) ?>
                                        <div class="app-micro-note text-truncate" style="max-width: 150px;"><?= Html::encode($l->stock->name ?? '') ?></div>
                                    </td>
                                    <td class="text-end app-num">
                                        <div class="fw-semibold text-dark">$<?= number_format((float)$l->close, 2) ?></div>
                                    </td>
                                    <td class="text-end app-num">
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle badge-readable fw-bold">
                                            <?= number_format($dropPct, 2) ?>%
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Volume Leaders -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100 overflow-hidden">
                <div class="card-header app-card-header d-flex justify-content-between align-items-center gap-2">
                    <h6 class="fw-bold mb-0 text-primary">
                        <?= \app\helpers\SvgHelper::icon('bar-chart-fill', ['class' => 'me-1']) ?> Volume Leaders
                    </h6>
                    <span class="app-micro-note">Aktivitas Terbesar</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-unified table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="min-width: 145px;">Saham</th>
                                    <th class="text-end" style="min-width: 100px;">Harga</th>
                                    <th class="text-end" style="min-width: 115px;">Volume</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dailyStats['topVolumes'] as $v): ?>
                                <tr>
                                    <td>
                                        <?= Html::a(Html::encode($v->stock->symbol), ['/stock/view', 'symbol' => $v->stock->symbol], ['class' => 'fw-bold text-decoration-none text-primary']) ?>
                                        <div class="app-micro-note text-truncate" style="max-width: 150px;"><?= Html::encode($v->stock->name ?? '') ?></div>
                                    </td>
                                    <td class="text-end app-num">
                                        <div class="fw-semibold text-dark">$<?= number_format((float)$v->close, 2) ?></div>
                                    </td>
                                    <td class="text-end app-num">
                                        <span class="badge bg-light text-dark border badge-readable">
                                            <?= $fmt->asVolume((int)$v->volume) ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Institutional Volume Breakdown & Technical Sinyal -->
    <div class="row app-grid-wide">
        <!-- Top Institutional Accumulation (Buy Pressure) -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100 overflow-hidden">
                <div class="card-header app-card-header">
                    <h6 class="card-title fw-bold text-success mb-0">
                        <?= \app\helpers\SvgHelper::icon('shield-fill-check', ['class' => 'me-1']) ?> Akumulasi Volume Institusi
                    </h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-unified table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="min-width: 100px;">Saham</th>
                                    <th style="min-width: 110px;">Buy Ratio</th>
                                    <th class="text-end" style="min-width: 130px;">Sinyal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($topBuy as $w): if (!empty($w->stock)): ?>
                                <tr>
                                    <td>
                                        <?= Html::a(Html::encode($w->stock->symbol), ['/stock/view', 'symbol' => $w->stock->symbol], ['class' => 'fw-bold text-decoration-none text-primary']) ?>
                                    </td>
                                    <td class="app-num">
                                        <span class="fw-semibold text-success"><?= $fmt->asRatioPercent($w->buy_ratio) ?></span>
                                    </td>
                                    <td class="text-end"><?= SignalBadge::widget(['signal' => $w->signal]) ?></td>
                                </tr>
                                <?php endif; endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Ranked by Institutional Score -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100 overflow-hidden">
                <div class="card-header app-card-header">
                    <h6 class="card-title fw-bold text-dark mb-0">
                        <?= \app\helpers\SvgHelper::icon('trophy-fill', ['class' => 'text-warning me-1']) ?> Top Ranked (Volume Score)
                    </h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-unified table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="min-width: 100px;">Saham</th>
                                    <th style="min-width: 115px;">Score (0-100)</th>
                                    <th class="text-end" style="min-width: 130px;">Sinyal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($topRanked as $w): if (!empty($w->stock)): ?>
                                <tr>
                                    <td>
                                        <?= Html::a(Html::encode($w->stock->symbol), ['/stock/view', 'symbol' => $w->stock->symbol], ['class' => 'fw-bold text-decoration-none text-primary']) ?>
                                    </td>
                                    <td class="app-num">
                                        <span class="badge bg-primary badge-readable"><?= (int) $w->score ?> pts</span>
                                    </td>
                                    <td class="text-end"><?= SignalBadge::widget(['signal' => $w->signal]) ?></td>
                                </tr>
                                <?php endif; endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Buy Signals with Reasoning -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100 overflow-hidden">
                <div class="card-header app-card-header">
                    <h6 class="card-title fw-bold text-primary mb-0">
                        <?= \app\helpers\SvgHelper::icon('bell-fill', ['class' => 'text-info me-1']) ?> Sinyal Buy Terkini
                    </h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-unified table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="min-width: 95px;">Saham</th>
                                    <th style="min-width: 115px;">Tanggal</th>
                                    <th style="min-width: 120px;">Sinyal</th>
                                    <th class="text-end" style="min-width: 85px;">Score</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentBuySignals as $s): if (!empty($s->stock)): ?>
                                <tr>
                                    <td>
                                        <?= Html::a(Html::encode($s->stock->symbol), ['/stock/view', 'symbol' => $s->stock->symbol], ['class' => 'fw-bold text-decoration-none text-primary']) ?>
                                    </td>
                                    <td class="app-micro-note app-num"><?= Html::encode($s->date) ?></td>
                                    <td><?= SignalBadge::widget(['signal' => $s->signal]) ?></td>
                                    <td class="text-end fw-bold text-dark app-num"><?= (int) $s->score ?></td>
                                </tr>
                                <?php endif; endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.hover-card {
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}
.hover-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.08) !important;
}
</style>
