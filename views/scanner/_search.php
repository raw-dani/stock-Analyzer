<?php

/** @var yii\web\View $this */
/** @var app\models\form\ScanFilterForm $model */

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;
use yii\helpers\Url;

$isWeekly = ($model->mode ?? 'weekly') !== 'daily';
$isDaily = !$isWeekly;

// Cek preset yang aktif
$isPresetDayBreakout = ($model->minChangePct == 2.0 && $model->minBuyRatio == 0.65);
$isPresetDaySpike = ($model->minBuyRatio == 0.70 && $model->minVolume == 500000);
$isPresetDayAbsorption = ($model->minBuyRatio == 0.65 && $model->maxPrice == 50);

$isPresetInstAcc = ($model->minBuyRatio == 0.7 && $model->minScore == 60);
$isPresetVolBreakout = ($model->minVolumeGrowth == 0.5 && $model->minScore == 65);
$isPresetStrongBuy = ($model->signal === 'STRONG_BUY');
$isPresetRvolSurge = ($model->minRvol == 2.0 && $model->minScore == 50);
$isPresetLargeCap = ($model->minMarketCap == 10000000000 && $model->minBuyRatio == 0.55);
$isPresetMomentum = ($model->maxPrice == 20 && $model->minVolumeGrowth == 0.3);
?>

<!-- Filter & Presets Card -->
<div class="card border-0 shadow-sm mb-4 filter-card-unified">
    <div class="card-header bg-white border-bottom app-card-header filter-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="filter-card-title fw-bold text-dark" style="font-size: 0.95rem;">
            <?= \app\helpers\SvgHelper::icon('funnel', ['class' => 'text-primary me-1']) ?> Parameter Filter Scanner &amp; Akumulasi
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
            <span class="badge bg-light text-dark border badge-readable">Mode: <?= strtoupper($model->mode ?? 'weekly') ?></span>
            <?= Html::a(
                \app\helpers\SvgHelper::icon('graph-up') . ' Validasi & Backtesting',
                ['/scanner/backtest'],
                ['class' => 'btn btn-sm btn-outline-primary px-3 fw-semibold', 'title' => 'Uji empiris efektivitas threshold RVOL, CMF & Net Buy dengan walk-forward validation']
            ) ?>
            <?= Html::a(\app\helpers\SvgHelper::icon('arrow-counterclockwise') . ' Reset', ['/scanner/index', 'mode' => $model->mode], ['class' => 'btn btn-sm btn-outline-secondary px-3']) ?>
        </div>
    </div>

    <!-- Quick Presets Pills Bar -->
    <div class="bg-light border-bottom d-flex flex-wrap align-items-center preset-pills-bar app-preset-bar">
        <span class="preset-pills-title fw-bold me-1">
            <?= \app\helpers\SvgHelper::icon('lightning-fill', ['class' => 'text-warning me-1']) ?> Presets (<?= $isDaily ? 'Daily' : 'Weekly' ?>):
        </span>
        
        <?php if ($isDaily): ?>
            <?= Html::a(
                \app\helpers\SvgHelper::icon('shield-check', ['class' => 'text-success me-1']) . ' Absorption Reversal',
                ['/scanner/index', 'mode' => 'daily', 'pattern' => \app\services\AccumulationPatternService::PATTERN_SELLING_ABSORPTION],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($model->pattern === \app\services\AccumulationPatternService::PATTERN_SELLING_ABSORPTION ? 'active' : ''), 'title' => 'Selling Absorption: Tekanan jual tertahan di support & potensi recovery']
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('eye-fill', ['class' => 'text-primary me-1']) . ' Hidden Acc',
                ['/scanner/index', 'mode' => 'daily', 'pattern' => \app\services\AccumulationPatternService::PATTERN_HIDDEN_ACC],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($model->pattern === \app\services\AccumulationPatternService::PATTERN_HIDDEN_ACC ? 'active' : ''), 'title' => 'Hidden Accumulation: CVD naik, harga belum naik signifikan']
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('rocket-takeoff-fill') . ' Day Breakout (+2% & Acc ≥65%)',
                ['/scanner/index', 'mode' => 'daily', 'minChangePct' => '2.0', 'minBuyRatio' => '0.65'],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($isPresetDayBreakout ? 'active' : ''), 'title' => 'Momentum kenaikan hari ini dengan dominasi akumulasi buy']
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('fire') . ' High Vol Surge (≥70% Buy)',
                ['/scanner/index', 'mode' => 'daily', 'minBuyRatio' => '0.70', 'minVolume' => '500000'],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($isPresetDaySpike ? 'active' : ''), 'title' => 'Tekanan beli kuat dengan likuiditas volume tinggi']
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('arrow-down-left-square') . ' Absorption (<$50)',
                ['/scanner/index', 'mode' => 'daily', 'minBuyRatio' => '0.65', 'maxPrice' => '50'],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($isPresetDayAbsorption ? 'active' : ''), 'title' => 'Saham terjangkau dengan akumulasi buy dominan']
            ) ?>
        <?php else: ?>
            <?= Html::a(
                \app\helpers\SvgHelper::icon('arrow-repeat', ['class' => 'text-info me-1']) . ' Sideways Acc',
                ['/scanner/index', 'mode' => 'weekly', 'pattern' => \app\services\AccumulationPatternService::PATTERN_SIDEWAYS_ACC],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($model->pattern === \app\services\AccumulationPatternService::PATTERN_SIDEWAYS_ACC ? 'active' : ''), 'title' => 'Sideways Accumulation: Rentang harga sempit, CMF/OBV naik']
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('box-arrow-up-right', ['class' => 'text-success me-1']) . ' Acc Breakout',
                ['/scanner/index', 'mode' => 'weekly', 'pattern' => \app\services\AccumulationPatternService::PATTERN_ACC_BREAKOUT],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($model->pattern === \app\services\AccumulationPatternService::PATTERN_ACC_BREAKOUT ? 'active' : ''), 'title' => 'Accumulation Breakout: Penembusan resistance didukung akumulasi & RVOL']
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('exclamation-triangle-fill', ['class' => 'text-danger me-1']) . ' Dist Warning',
                ['/scanner/index', 'mode' => 'weekly', 'pattern' => \app\services\AccumulationPatternService::PATTERN_DISTRIBUTION_WARNING],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($model->pattern === \app\services\AccumulationPatternService::PATTERN_DISTRIBUTION_WARNING ? 'active' : ''), 'title' => 'Distribution Warning: Volume tinggi tapi harga gagal naik, risiko distribusi']
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'text-warning']) . ' Shakeout Low',
                ['/candlestick/index', 'preset' => 'shakeout_low'],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1', 'title' => 'Scan saham dengan pola Shakeout Low / Bear Trap Reversal']
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('buildings') . ' Akumulasi Institusi',
                ['/scanner/index', 'minBuyRatio' => '0.7', 'minScore' => '60', 'mode' => 'weekly'],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($isPresetInstAcc ? 'active' : ''), 'title' => 'Buy Ratio ≥ 70%, Skor ≥ 60']
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('graph-up-arrow') . ' Volume Breakout',
                ['/scanner/index', 'minVolumeGrowth' => '0.5', 'minScore' => '65', 'mode' => 'weekly'],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($isPresetVolBreakout ? 'active' : ''), 'title' => 'Vol Growth ≥ 50%, Skor ≥ 65']
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('gem') . ' Strong Buy Signal',
                ['/scanner/index', 'signal' => 'STRONG_BUY', 'mode' => 'weekly'],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($isPresetStrongBuy ? 'active' : ''), 'title' => 'Sinyal akumulasi terkuat']
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('fire') . ' Lonjakan RVOL (≥ 2.0x)',
                ['/scanner/index', 'minRvol' => '2.0', 'minScore' => '50', 'mode' => 'weekly'],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($isPresetRvolSurge ? 'active' : ''), 'title' => 'Volume 2x lipat rata-rata mingguan']
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('shield-check') . ' Large Cap Giants (>$10B)',
                ['/scanner/index', 'minMarketCap' => '10000000000', 'minBuyRatio' => '0.55', 'mode' => 'weekly'],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($isPresetLargeCap ? 'active' : ''), 'title' => 'Saham berkapitalisasi pasar raksasa']
            ) ?>

            <?= Html::a(
                \app\helpers\SvgHelper::icon('rocket-takeoff') . ' Momentum Murah (<$20)',
                ['/scanner/index', 'maxPrice' => '20', 'minVolumeGrowth' => '0.3', 'mode' => 'weekly'],
                ['class' => 'preset-pill btn btn-sm rounded-pill px-3 py-1 ' . ($isPresetMomentum ? 'active' : ''), 'title' => 'Harga di bawah $20 dengan pertumbuhan volume']
            ) ?>
        <?php endif; ?>
    </div>

    <div class="card-body p-3 p-md-4 filter-card-body">
        <?php $form = ActiveForm::begin([
            'action' => ['/scanner/index'],
            'method' => 'get',
            'fieldConfig' => [
                'template' => '{label}{input}{error}',
                'options' => ['class' => 'mb-0'],
                'labelOptions' => ['class' => 'form-label mb-2'],
                'inputOptions' => ['class' => 'form-control form-control-sm'],
            ],
        ]) ?>
            <!-- Row 1: Identitas & Sektor -->
            <div class="row app-grid-wide">
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <?= $form->field($model, 'symbol')->textInput(['placeholder' => 'Cth: NVDA, AAPL']) ?>
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <?= $form->field($model, 'mode')->dropDownList(
                        ['weekly' => 'Weekly (Mingguan)', 'daily' => 'Daily (Harian)'],
                        ['class' => 'form-select form-select-sm', 'id' => 'mode', 'onchange' => 'this.form.submit()']
                    ) ?>
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <?= $form->field($model, 'exchange')->dropDownList(
                        ['NASDAQ' => 'NASDAQ', 'NYSE' => 'NYSE', 'NYSEARCA' => 'NYSEARCA', 'AMEX' => 'AMEX', 'IDX' => 'IDX (BEI)'],
                        ['prompt' => 'Semua Bursa', 'class' => 'form-select form-select-sm', 'id' => 'exchange']
                    ) ?>
                </div>
                <div class="col-xl-3 col-md-6 col-sm-6 col-12">
                    <?= $form->field($model, 'sector')->dropDownList(
                        ['' => 'Semua Sektor'] + app\models\Stock::find()->select('sector')->distinct()->where(['not', ['sector' => null]])->indexBy('sector')->column(),
                        ['class' => 'form-select form-select-sm']
                    ) ?>
                </div>
                <div class="col-xl-3 col-md-6 col-12">
                    <?= $form->field($model, 'signal')->dropDownList(
                        ['' => 'Semua Sinyal'] + \app\models\WeeklyAnalysis::SIGNALS,
                        ['class' => 'form-select form-select-sm']
                    ) ?>
                </div>
            </div>

            <!-- Row 2: Metrik Volume & Skor -->
            <div class="row app-grid-wide mt-1">
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <?= $form->field($model, 'minBuyRatio')->textInput(['placeholder' => 'Cth: 0.65 atau 65%'])->label('Min Buy Ratio (0.0 - 1.0)') ?>
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <?php if ($isDaily): ?>
                        <?= $form->field($model, 'minChangePct')->textInput(['placeholder' => 'Cth: 2.0 (+2%)'])->label('Min Perubahan Hari Ini (%)') ?>
                    <?php else: ?>
                        <?= $form->field($model, 'minVolumeGrowth')->textInput(['placeholder' => 'Cth: 0.5 (50%)'])->label('Min Vol Growth') ?>
                    <?php endif; ?>
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <?= $form->field($model, 'minRvol')->textInput(['placeholder' => 'Cth: 1.5 atau 2.0'])->label('Min RVOL (Relatif)') ?>
                </div>
                <div class="col-xl-3 col-md-6 col-sm-6 col-12">
                    <?= $form->field($model, 'minScore')->textInput(['placeholder' => 'Cth: 70'])->label('Min Skor Komposit (0-100)') ?>
                </div>
                <div class="col-xl-3 col-md-6 col-12">
                    <?= $form->field($model, 'minVolume')->textInput(['placeholder' => 'Cth: 500,000'])->label('Min Total Volume (Lembar)') ?>
                </div>
            </div>

            <!-- Row 3: Rentang Harga & Market Cap -->
            <div class="row app-grid-wide mt-1">
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <?= $form->field($model, 'minPrice')->textInput(['placeholder' => 'Min $'])->label('Harga Minimal ($)') ?>
                </div>
                <div class="col-xl-2 col-md-4 col-sm-6 col-12">
                    <?= $form->field($model, 'maxPrice')->textInput(['placeholder' => 'Maks $'])->label('Harga Maksimal ($)') ?>
                </div>
                <div class="col-xl-3 col-md-4 col-sm-6 col-12">
                    <?= $form->field($model, 'minMarketCap')->textInput(['placeholder' => 'Cth: 1000000000 (1B)'])->label('Min Market Cap ($)') ?>
                </div>
                <div class="col-xl-3 col-md-6 col-sm-6 col-12">
                    <?= $form->field($model, 'maxMarketCap')->textInput(['placeholder' => 'Cth: 50000000000 (50B)'])->label('Maks Market Cap ($)') ?>
                </div>
                <div class="col-xl-2 col-md-6 col-12">
                    <?= $form->field($model, 'limit')->dropDownList(
                        [25 => '25 Baris', 50 => '50 Baris', 100 => '100 Baris', 200 => '200 Baris'],
                        ['class' => 'form-select form-select-sm']
                    )->label('Baris per Halaman') ?>
                </div>
            </div>

            <!-- Row 4: Deteksi Pola Akumulasi & Papan Transaksi (Khusus BEI) -->
            <div class="row app-grid-wide mt-2 pt-3 border-top">
                <div class="col-lg-6 col-12">
                    <?= $form->field($model, 'pattern')->dropDownList(
                        [
                            '' => 'Semua Pola / Tanpa Filter Pola',
                            \app\services\AccumulationPatternService::PATTERN_SIDEWAYS_ACC => 'A. Sideways Accumulation (Bullish Candidate)',
                            \app\services\AccumulationPatternService::PATTERN_HIDDEN_ACC => 'B. Hidden Accumulation (Early Candidate)',
                            \app\services\AccumulationPatternService::PATTERN_SELLING_ABSORPTION => 'C. Selling Absorption (Potential Reversal)',
                            \app\services\AccumulationPatternService::PATTERN_ACC_BREAKOUT => 'D. Accumulation Breakout (Breakout Candidate)',
                            \app\services\AccumulationPatternService::PATTERN_DISTRIBUTION_WARNING => 'E. Distribution Warning (Distribution Risk)',
                        ],
                        ['class' => 'form-select form-select-sm border-primary fw-semibold']
                    )->label('Deteksi Pola Akumulasi / Distribusi') ?>
                </div>
                <div class="col-lg-3 col-md-6 col-12">
                    <?= $form->field($model, 'marketBoard')->dropDownList(
                        [
                            'REGULAR' => 'Reguler (RG) - Standar',
                            'NEGO' => 'Negosiasi (NG) - Terpisah',
                            'ALL' => 'Semua Papan (RG + NG + TN)',
                        ],
                        ['class' => 'form-select form-select-sm']
                    )->label('Papan Pasar (Khusus BEI)') ?>
                </div>
                <div class="col-lg-3 col-md-6 col-12 d-flex align-items-end">
                    <div class="app-micro-note pb-1 d-flex flex-wrap align-items-center gap-2">
                        <span class="badge bg-light text-dark border badge-readable">Guardrails Aktif</span>
                        <span title="Mengecualikan lonjakan palsu, suspensi, dan low-volume pumps">Penalti &amp; False-Filter</span>
                    </div>
                </div>
            </div>

            <!-- Tombol Aksi -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-4 pt-3 border-top">
                <div class="app-micro-note">
                    <?= \app\helpers\SvgHelper::icon('info-circle', ['class' => 'text-primary me-1']) ?> Data diurutkan otomatis berdasarkan <strong class="text-dark">Skor Tertinggi</strong> &amp; <strong class="text-dark">Volume Akumulasi</strong>.
                </div>
                <div class="d-flex flex-wrap gap-2 gap-md-3">
                    <?= Html::a(\app\helpers\SvgHelper::icon('x-circle') . ' Reset', ['/scanner/index', 'mode' => $model->mode], ['class' => 'btn btn-outline-secondary btn-sm px-3']) ?>
                    <?= Html::submitButton(\app\helpers\SvgHelper::icon('search') . ' Terapkan Filter', ['class' => 'btn btn-primary btn-sm px-4 fw-bold']) ?>
                    <button type="submit" class="btn btn-warning text-dark fw-semibold btn-sm px-3 shadow-sm" id="btn-run-scan">
                        <span class="btn-text"><?= \app\helpers\SvgHelper::icon('arrow-clockwise') ?> Jalankan Scan Harian</span>
                        <span class="scan-progress" style="display:none">
                            <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                            Memproses...
                        </span>
                    </button>
                </div>
            </div>
        <?php ActiveForm::end() ?>

        <div class="progress mt-3" id="scan-progress-bar" style="display:none; height: 1.25rem;">
            <div class="progress-bar progress-bar-striped progress-bar-animated bg-warning text-dark fw-bold" role="progressbar" style="width: 100%">Menganalisis indikator volume, momentum &amp; scoring sinyal...</div>
        </div>

        <script>
            document.getElementById('btn-run-scan')?.addEventListener('click', function (e) {
                const bar = document.getElementById('scan-progress-bar');
                const btn = document.getElementById('btn-run-scan');
                if (bar) bar.style.display = 'block';
                if (btn) {
                    btn.querySelector('.btn-text').style.display = 'none';
                    btn.querySelector('.scan-progress').style.display = 'inline';
                    btn.disabled = true;
                }
                const form = this.closest('form');
                form.setAttribute('action', '<?= Url::to(['/scanner/run-scan']) ?>');
                form.submit();
            });

            document.getElementById('exchange')?.addEventListener('change', function () {
                if (this.value === 'All') this.value = '';
            });
        </script>
    </div>
</div>
