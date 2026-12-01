<?php
/** @var yii\web\View $this */
/** @var array $results */
/** @var int $timeframe */
/** @var int $minSellCount */
/** @var int $totalScanned */

use yii\bootstrap5\Html;
use yii\helpers\Url;

$this->title = 'Scanner Sinyal Jual & Exit Terpadu';
$this->params['breadcrumbs'][] = ['label' => 'Scanner', 'url' => ['/scanner/index']];
$this->params['breadcrumbs'][] = 'Sinyal Jual';

$tfList = [
    24 => 'Daily (1D)',
    4  => '4 Jam (4H)',
    2  => '2 Jam (2H)',
    1  => '1 Jam (1H)',
];
?>

<!-- Hero Header -->
<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
            <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 780px;">
                <div class="app-hero-icon text-danger bg-danger bg-opacity-10 flex-shrink-0">
                    <?= \app\helpers\SvgHelper::icon('shield-exclamation') ?>
                </div>
                <div>
                    <h1 class="app-hero-title mb-2">
                        Scanner Sinyal Jual &amp; Exit Terpadu
                    </h1>
                    <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                        Agregasi peringatan <strong>JUAL</strong>, <strong>TAKE PROFIT</strong>, dan <strong>BREAKDOWN</strong> dari seluruh 10 strategi. Menampilkan saham dengan &ge; <?= $minSellCount ?> sinyal jual aktif.
                        Total dipindai: <strong class="app-num"><?= $totalScanned ?> saham aktif</strong>.
                    </p>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                <a href="<?= Url::to(['/scanner/index']) ?>" class="btn btn-outline-secondary btn-sm shadow-sm px-3">
                    <?= \app\helpers\SvgHelper::icon('search') ?> Scanner Akumulasi
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Filter Bar -->
<div class="card border-0 shadow-sm mb-4 filter-card-unified">
    <div class="card-body p-3 p-md-4 filter-card-body">
        <form method="get" class="row app-grid-wide align-items-end">
            <div class="col-md-4 col-sm-6 col-12">
                <label class="form-label mb-2"><?= \app\helpers\SvgHelper::icon('clock-history', ['class' => 'text-primary me-1']) ?> Timeframe Analisis</label>
                <select name="timeframe" class="form-select form-select-sm fw-semibold">
                    <?php foreach ($tfList as $v => $l): ?>
                        <option value="<?= $v ?>" <?= $timeframe === $v ? 'selected' : '' ?>><?= Html::encode($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 col-sm-6 col-12">
                <label class="form-label mb-2">Minimal Sinyal Jual Aktif</label>
                <select name="min_sell" class="form-select form-select-sm fw-semibold">
                    <?php foreach ([1, 2, 3, 4] as $v): ?>
                        <option value="<?= $v ?>" <?= $minSellCount === $v ? 'selected' : '' ?>>&ge; <?= $v ?> Sinyal</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 col-12 d-flex align-items-end">
                <button type="submit" class="btn btn-sm btn-danger fw-bold rounded-pill px-4 shadow-sm">
                    <?= \app\helpers\SvgHelper::icon('search') ?> Scan Sinyal Jual
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Hasil -->
<?php if (empty($results)): ?>
<div class="card border-0 shadow-sm">
    <div class="card-body text-center py-5 px-3">
        <?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'text-success fs-1 mb-3 d-block mx-auto']) ?>
        <h5 class="fw-bold text-success mb-2">Tidak Ada Sinyal Jual Terdeteksi</h5>
        <p class="app-micro-note mb-0">Tidak ditemukan saham dengan &ge; <?= $minSellCount ?> sinyal jual aktif pada timeframe ini. Kondisi portofolio relatif stabil.</p>
    </div>
</div>
<?php else: ?>
<div class="table-card-unified">
    <div class="table-card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2 flex-wrap">
            <?= \app\helpers\SvgHelper::icon('exclamation-triangle-fill', ['class' => 'text-danger']) ?>
            <span>Ditemukan <?= count($results) ?> Saham Memerlukan Evaluasi Exit</span>
        </h5>
        <span class="badge bg-danger rounded-pill badge-readable app-num"><?= count($results) ?> Saham</span>
    </div>
    <div class="table-responsive">
        <table class="table table-unified table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th style="min-width: 195px;">Saham</th>
                    <th class="text-center" style="min-width: 135px;">Jumlah Sinyal</th>
                    <th style="min-width: 245px;">Rekomendasi Exit</th>
                    <th style="min-width: 280px;">Strategi Yang Memicu Jual</th>
                    <th class="text-center" style="min-width: 115px;">Regime</th>
                    <th class="text-end" style="min-width: 120px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($results as $r): ?>
                <?php
                $stock = $r['stock'];
                $exit  = $r['exit_signals'];
                $badge = $exit['badge'] ?? 'secondary';
                $regimeBadge = match($r['market_regime']) { 'BULL' => 'success', 'BEAR' => 'danger', default => 'secondary' };
                ?>
                <tr>
                    <td>
                        <div class="fw-bold text-dark fs-6"><?= Html::encode($stock->symbol) ?></div>
                        <div class="app-micro-note"><?= Html::encode($stock->name ?? '') ?></div>
                    </td>
                    <td class="text-center app-num">
                        <span class="badge bg-<?= $badge ?> fs-6 px-3 py-2 rounded-pill"><?= $r['sell_count'] ?></span>
                    </td>
                    <td>
                        <div class="fw-bold text-<?= $badge ?> mb-1" style="font-size: 0.9rem;">
                            <?= Html::encode($exit['recommendation'] ?? '-') ?>
                        </div>
                        <div class="app-micro-note app-num">
                            Weighted Buy: <strong class="text-dark"><?= $r['stats']['weighted_buy_ratio'] ?? 0 ?>%</strong> &bull; Sell Ratio: <strong class="text-dark"><?= $r['stats']['weighted_sell_ratio'] ?? 0 ?>%</strong>
                        </div>
                    </td>
                    <td>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach (array_slice($exit['signals'] ?? [], 0, 4) as $sig): ?>
                            <?php
                            $urgencyClass = match($sig['urgency'] ?? 'LOW') {
                                'URGENT' => 'bg-danger text-white',
                                'HIGH'   => 'bg-danger-subtle text-danger border border-danger-subtle',
                                default  => 'bg-warning-subtle text-dark border border-warning-subtle',
                            };
                            ?>
                            <span class="badge <?= $urgencyClass ?> badge-readable">
                                <?= Html::encode($sig['strategy']) ?>: <?= Html::encode($sig['action']) ?>
                            </span>
                            <?php endforeach; ?>
                            <?php if (count($exit['signals'] ?? []) > 4): ?>
                            <span class="app-micro-note align-self-center">+<?= count($exit['signals']) - 4 ?> lagi</span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="text-center">
                        <span class="badge bg-<?= $regimeBadge ?> badge-readable"><?= Html::encode($r['market_regime']) ?></span>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="<?= Url::to(['/stock/view', 'symbol' => $stock->symbol, 'timeframe' => $timeframe]) ?>#strategy-synthesis-section"
                           class="btn btn-sm btn-outline-danger rounded-pill fw-semibold shadow-sm px-3" title="Buka Detail Analisis Saham">
                            <?= \app\helpers\SvgHelper::icon('graph-up') ?> Detail
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
