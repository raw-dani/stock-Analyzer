<?php

/** @var yii\web\View $this */
/** @var app\models\form\ScanFilterForm $searchModel */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var array $stats */
/** @var array $symbols */
/** @var array $tvSymbols */

use app\widgets\SignalBadge;
use yii\bootstrap5\Html;
use yii\grid\GridView;
use yii\helpers\Url;

$this->title = 'Stock Scanner - Volume & Accumulation';
$this->params['breadcrumbs'][] = 'Stock Scanner';

$isDaily = ($searchModel->mode ?? 'weekly') === 'daily';
$stats = $stats ?? [
    'total' => $dataProvider->getTotalCount(),
    'strongBuy' => 0,
    'heavyAccumulation' => 0,
    'avgRvol' => 0.0,
];

$symbols = $symbols ?? [];
$tvSymbols = $tvSymbols ?? [];
$symbolsStr = implode(', ', $symbols);
$tvSymbolsStr = implode(', ', $tvSymbols);

// Filter params generator
$currentGet = Yii::$app->request->get();
$filterWith = fn(array $overrides) => Url::to(array_merge(['/scanner/index'], $currentGet, $overrides));

$weeklyColumns = [
    ['class' => \yii\grid\SerialColumn::class, 'header' => '#', 'headerOptions' => ['style' => 'min-width: 56px']],
    [
        'attribute' => 'week_start',
        'label' => 'Tanggal',
        'headerOptions' => ['style' => 'min-width: 120px'],
        'contentOptions' => ['class' => 'app-num text-nowrap'],
        'value' => function ($m) {
            return Yii::$app->formatter->asDate($m->week_start, 'd MMM y');
        },
    ],
    [
        'attribute' => 'symbol',
        'label' => 'Simbol',
        'headerOptions' => ['style' => 'min-width: 165px'],
        'value' => function ($m) {
            $sym = Html::encode($m->stock->symbol);
            $exchange = Html::encode($m->stock->exchange ?? '');
            $exchBadge = $exchange ? ' <span class="badge bg-light text-dark border badge-readable">' . $exchange . '</span>' : '';
            return '<div class="d-flex align-items-center gap-2 flex-wrap">'
                . Html::a($sym, ['/stock/view', 'symbol' => $m->stock->symbol], ['class' => 'fw-bold text-primary text-decoration-none fs-6'])
                . $exchBadge
                . '</div>';
        },
        'format' => 'raw',
    ],
    [
        'attribute' => 'sector',
        'label' => 'Sektor / Industri',
        'headerOptions' => ['style' => 'min-width: 210px'],
        'value' => function ($m) {
            return '<div class="fw-semibold text-dark text-truncate" style="max-width: 220px;" title="' . Html::encode($m->stock->name ?? '') . '">' . Html::encode($m->stock->name ?? $m->stock->symbol) . '</div>'
                . '<div class="app-micro-note">' . Html::encode($m->stock->sector ?? 'Unassigned') . '</div>';
        },
        'format' => 'raw',
    ],
    [
        'attribute' => 'price',
        'label' => 'Harga',
        'headerOptions' => ['class' => 'text-end', 'style' => 'min-width: 115px'],
        'contentOptions' => ['class' => 'text-end fw-bold text-dark app-num text-nowrap'],
        'value' => function ($m) {
            return Yii::$app->formatter->asCurrency($m->close_price);
        },
        'format' => 'raw',
    ],
    [
        'attribute' => 'market_cap',
        'label' => 'Mkt Cap',
        'headerOptions' => ['class' => 'text-end', 'style' => 'min-width: 115px'],
        'contentOptions' => ['class' => 'text-end app-micro-note fw-semibold app-num text-nowrap'],
        'value' => function ($m) {
            return $m->stock->market_cap !== null ? Yii::$app->formatter->asVolume($m->stock->market_cap) : '-';
        },
    ],
    [
        'attribute' => 'buy_ratio',
        'label' => 'Akumulasi (Buy Ratio)',
        'headerOptions' => ['class' => 'text-center', 'style' => 'min-width: 170px'],
        'contentOptions' => ['class' => 'text-center'],
        'value' => function ($m) {
            if ($m->buy_ratio === null) return '-';
            $pct = round($m->buy_ratio * 100, 1);
            $sellPct = round(100 - $pct, 1);
            $color = $pct >= 70 ? 'text-success' : ($pct >= 50 ? 'text-warning-emphasis' : 'text-danger');
            
            return '<div class="progress" style="height: 7px; width: 100%;" title="Buy: ' . $pct . '% | Sell: ' . $sellPct . '%">'
                . '<div class="progress-bar bg-success" style="width: ' . $pct . '%"></div>'
                . '<div class="progress-bar bg-danger" style="width: ' . $sellPct . '%"></div>'
                . '</div>'
                . '<div class="app-micro-note fw-bold app-num ' . $color . ' mt-1">' . $pct . '% Buy</div>';
        },
        'format' => 'raw',
    ],
    [
        'attribute' => 'rvol',
        'label' => 'RVOL',
        'headerOptions' => ['class' => 'text-center', 'style' => 'min-width: 115px'],
        'contentOptions' => ['class' => 'text-center app-num'],
        'value' => function ($m) {
            if ($m->rvol === null) return '-';
            $val = round((float) $m->rvol, 1);
            if ($val >= 2.0) {
                return '<span class="badge bg-danger text-white badge-readable shadow-sm" title="Lonjakan Volume Kuat ≥2.0x">' . \app\helpers\SvgHelper::icon('fire') . ' ' . $val . 'x</span>';
            } elseif ($val >= 1.5) {
                return '<span class="badge bg-warning text-dark badge-readable shadow-sm" title="Volume Meningkat ≥1.5x">' . \app\helpers\SvgHelper::icon('lightning-fill') . ' ' . $val . 'x</span>';
            } elseif ($val >= 1.0) {
                return '<span class="badge bg-primary badge-readable">' . $val . 'x</span>';
            }
            return '<span class="badge bg-light text-dark border badge-readable">' . $val . 'x</span>';
        },
        'format' => 'raw',
    ],
    [
        'attribute' => 'volume_growth',
        'label' => 'Vol Growth',
        'headerOptions' => ['class' => 'text-end', 'style' => 'min-width: 120px'],
        'contentOptions' => ['class' => 'text-end app-num text-nowrap'],
        'value' => function ($m) {
            if ($m->volume_growth === null) return '-';
            $color = $m->volume_growth >= 0.5 ? 'text-success fw-bold' : ($m->volume_growth >= 0 ? 'text-warning-emphasis fw-semibold' : 'text-danger fw-semibold');
            $prefix = $m->volume_growth > 0 ? '+' : '';
            return Html::tag('span', $prefix . Yii::$app->formatter->asPercent($m->volume_growth), ['class' => $color]);
        },
        'format' => 'raw',
    ],
    [
        'attribute' => 'score',
        'label' => 'Skor',
        'headerOptions' => ['class' => 'text-center', 'style' => 'min-width: 95px'],
        'contentOptions' => ['class' => 'text-center app-num'],
        'value' => function ($m) {
            if ($m->score === null) return '-';
            $sc = (int) $m->score;
            $color = $sc >= 70 ? 'success' : ($sc >= 50 ? 'warning text-dark' : 'secondary');
            return '<span class="badge bg-' . $color . ' badge-readable" title="Skor Komposit: ' . $sc . '/100">' . $sc . '</span>';
        },
        'format' => 'raw',
    ],
    [
        'label' => 'Pola Akumulasi',
        'headerOptions' => ['class' => 'text-center', 'style' => 'min-width: 170px'],
        'contentOptions' => ['class' => 'text-center'],
        'value' => function ($m) {
            static $patternService = null;
            if ($patternService === null) {
                $patternService = new \app\services\AccumulationPatternService();
            }
            $res = $patternService->analyze($m->stock, 20);
            $badge = $res['badge'];
            if (!$badge) {
                return '<span class="app-micro-note">-</span>';
            }
            $title = Html::encode($badge['desc'] . ' | CMF: ' . $res['cmf'] . ' | CVD: ' . $res['cvdTrend']);
            $html = '<span class="badge ' . $badge['class'] . ' badge-readable shadow-sm" title="' . $title . '">' . Html::encode($badge['label']) . '</span>';
            if (!empty($res['warnings'])) {
                $warnTip = Html::encode(implode('; ', $res['warnings']));
                $html .= ' <span class="badge bg-warning text-dark border badge-readable" title="' . $warnTip . '"><i class="bi bi-exclamation-triangle"></i> !</span>';
            }
            return $html;
        },
        'format' => 'raw',
    ],
    [
        'attribute' => 'signal',
        'label' => 'Sinyal',
        'headerOptions' => ['class' => 'text-center', 'style' => 'min-width: 140px'],
        'contentOptions' => ['class' => 'text-center'],
        'value' => function ($m) {
            return SignalBadge::widget(['signal' => $m->signal]);
        },
        'format' => 'raw',
    ],
    [
        'label' => 'Aksi Pola',
        'headerOptions' => ['class' => 'text-center', 'style' => 'min-width: 245px'],
        'contentOptions' => ['class' => 'text-center text-nowrap'],
        'value' => function ($m) {
            $sym = $m->stock->symbol;
            return '<div class="btn-group btn-group-sm" role="group">'
                . Html::a('BT', ['/scanner/backtest', 'symbol' => $sym], ['class' => 'btn btn-success py-1 px-2 fw-bold shadow-xs', 'title' => 'Uji Backtesting Validasi Akumulasi: ' . $sym])
                . Html::a('CF', ['/strategy-confluence/index', 'symbol' => $sym], ['class' => 'btn btn-primary py-1 px-2 fw-bold', 'title' => 'Cek Confluence Multi-Strategi'])
                . Html::a('DB', ['/double-bottom/detail', 'symbol' => $sym], ['class' => 'btn btn-outline-primary py-1 px-2', 'title' => 'Cek Pola Double Bottom'])
                . Html::a('TB', ['/triple-bottom/detail', 'symbol' => $sym], ['class' => 'btn btn-outline-success py-1 px-2', 'title' => 'Cek Pola Triple Bottom'])
                . Html::a('RSI', ['/rsi-double-bottom/detail', 'symbol' => $sym], ['class' => 'btn btn-outline-info py-1 px-2', 'title' => 'Cek Pola RSI Double Bottom'])
                . Html::a('MA', ['/moving-average/detail', 'symbol' => $sym], ['class' => 'btn btn-outline-warning text-dark py-1 px-2', 'title' => 'Cek Moving Average'])
                . Html::a(\app\helpers\SvgHelper::icon('box-arrow-up-right'), ['/stock/view', 'symbol' => $sym], ['class' => 'btn btn-outline-secondary py-1 px-2', 'title' => 'Detail Saham'])
                . '</div>';
        },
        'format' => 'raw',
    ],
];

$dailyColumns = [
    ['class' => \yii\grid\SerialColumn::class, 'header' => '#', 'headerOptions' => ['style' => 'min-width: 56px']],
    [
        'attribute' => 'date',
        'label' => 'Tanggal',
        'headerOptions' => ['style' => 'min-width: 120px'],
        'contentOptions' => ['class' => 'app-num text-nowrap'],
        'value' => function ($m) {
            return Yii::$app->formatter->asDate($m->date, 'd MMM y');
        },
    ],
    [
        'attribute' => 'symbol',
        'label' => 'Simbol',
        'headerOptions' => ['style' => 'min-width: 165px'],
        'value' => function ($m) {
            $sym = Html::encode($m->stock->symbol);
            $exchange = Html::encode($m->stock->exchange ?? '');
            $exchBadge = $exchange ? ' <span class="badge bg-light text-dark border badge-readable">' . $exchange . '</span>' : '';
            return '<div class="d-flex align-items-center gap-2 flex-wrap">'
                . Html::a($sym, ['/stock/view', 'symbol' => $m->stock->symbol], ['class' => 'fw-bold text-primary text-decoration-none fs-6'])
                . $exchBadge
                . '</div>';
        },
        'format' => 'raw',
    ],
    [
        'attribute' => 'sector',
        'label' => 'Sektor / Industri',
        'headerOptions' => ['style' => 'min-width: 210px'],
        'value' => function ($m) {
            return '<div class="fw-semibold text-dark text-truncate" style="max-width: 220px;" title="' . Html::encode($m->stock->name ?? '') . '">' . Html::encode($m->stock->name ?? $m->stock->symbol) . '</div>'
                . '<div class="app-micro-note">' . Html::encode($m->stock->sector ?? 'Unassigned') . '</div>';
        },
        'format' => 'raw',
    ],
    [
        'attribute' => 'close',
        'label' => 'Harga Close',
        'headerOptions' => ['class' => 'text-end', 'style' => 'min-width: 125px'],
        'contentOptions' => ['class' => 'text-end fw-bold text-dark app-num text-nowrap'],
        'value' => function ($m) {
            return Yii::$app->formatter->asCurrency($m->close);
        },
        'format' => 'raw',
    ],
    [
        'label' => 'Perubahan Hari Ini',
        'headerOptions' => ['class' => 'text-end', 'style' => 'min-width: 155px'],
        'contentOptions' => ['class' => 'text-end app-num text-nowrap'],
        'value' => function ($m) {
            if (empty($m->open) || $m->open <= 0) return '-';
            $diff = (float) $m->close - (float) $m->open;
            $pct = round(($diff / (float) $m->open) * 100, 2);
            $badgeClass = $pct > 0 ? 'text-success fw-bold' : ($pct < 0 ? 'text-danger fw-bold' : 'app-micro-note');
            $icon = $pct > 0 ? \app\helpers\SvgHelper::icon('caret-up-fill') . ' +' : ($pct < 0 ? \app\helpers\SvgHelper::icon('caret-down-fill') . ' ' : '');
            return '<span class="' . $badgeClass . '">' . $icon . $pct . '%</span>';
        },
        'format' => 'raw',
    ],
    [
        'attribute' => 'volume',
        'label' => 'Volume Total',
        'headerOptions' => ['class' => 'text-end', 'style' => 'min-width: 135px'],
        'contentOptions' => ['class' => 'text-end app-num text-nowrap'],
        'value' => function ($m) {
            return $m->volume !== null ? Yii::$app->formatter->asInteger($m->volume) : '-';
        },
    ],
    [
        'label' => 'Buy Pressure (Harian)',
        'headerOptions' => ['class' => 'text-center', 'style' => 'min-width: 175px'],
        'contentOptions' => ['class' => 'text-center'],
        'value' => function ($m) {
            $total = (int) $m->buy_volume + (int) $m->sell_volume;
            if ($total <= 0 || $m->buy_volume === null) return '-';
            $ratio = $m->buy_volume / $total;
            $pct = round($ratio * 100, 1);
            $sellPct = round(100 - $pct, 1);
            $color = $ratio >= 0.7 ? 'text-success' : ($ratio >= 0.5 ? 'text-warning-emphasis' : 'text-danger');

            return '<div class="progress" style="height: 7px; width: 100%;" title="Buy: ' . $pct . '% | Sell: ' . $sellPct . '%">'
                . '<div class="progress-bar bg-success" style="width: ' . $pct . '%"></div>'
                . '<div class="progress-bar bg-danger" style="width: ' . $sellPct . '%"></div>'
                . '</div>'
                . '<div class="app-micro-note fw-bold app-num ' . $color . ' mt-1">' . $pct . '% Buy</div>';
        },
        'format' => 'raw',
    ],
    [
        'label' => 'Pola Akumulasi',
        'headerOptions' => ['class' => 'text-center', 'style' => 'min-width: 170px'],
        'contentOptions' => ['class' => 'text-center'],
        'value' => function ($m) {
            static $patternService = null;
            if ($patternService === null) {
                $patternService = new \app\services\AccumulationPatternService();
            }
            $res = $patternService->analyze($m->stock, 20);
            $badge = $res['badge'];
            if (!$badge) {
                return '<span class="app-micro-note">-</span>';
            }
            $title = Html::encode($badge['desc'] . ' | CMF: ' . $res['cmf'] . ' | CVD: ' . $res['cvdTrend']);
            $html = '<span class="badge ' . $badge['class'] . ' badge-readable shadow-sm" title="' . $title . '">' . Html::encode($badge['label']) . '</span>';
            if (!empty($res['warnings'])) {
                $warnTip = Html::encode(implode('; ', $res['warnings']));
                $html .= ' <span class="badge bg-warning text-dark border badge-readable" title="' . $warnTip . '"><i class="bi bi-exclamation-triangle"></i> !</span>';
            }
            return $html;
        },
        'format' => 'raw',
    ],
    [
        'label' => 'Kategori Day Trade',
        'headerOptions' => ['class' => 'text-center', 'style' => 'min-width: 155px'],
        'contentOptions' => ['class' => 'text-center'],
        'value' => function ($m) {
            $total = (int) $m->buy_volume + (int) $m->sell_volume;
            $ratio = $total > 0 ? (int) $m->buy_volume / $total : 0.5;
            $gainPct = !empty($m->open) && $m->open > 0 ? (($m->close - $m->open) / $m->open) * 100 : 0;

            if ($gainPct >= 2.0 && $ratio >= 0.65) {
                return '<span class="badge bg-success text-white badge-readable shadow-sm" title="Momentum breakout kuat dengan akumulasi dominan">' . \app\helpers\SvgHelper::icon('rocket-takeoff-fill') . ' BREAKOUT</span>';
            } elseif ($ratio >= 0.70) {
                return '<span class="badge bg-primary text-white badge-readable shadow-sm" title="Tekanan beli tinggi">' . \app\helpers\SvgHelper::icon('buildings') . ' AKUMULASI</span>';
            } elseif ($gainPct >= 3.0) {
                return '<span class="badge bg-warning text-dark badge-readable shadow-sm" title="Kenaikan harga tajam">' . \app\helpers\SvgHelper::icon('lightning-fill') . ' MOMENTUM</span>';
            } elseif ($gainPct <= -1.0 && $ratio >= 0.60) {
                return '<span class="badge bg-info text-dark badge-readable shadow-sm" title="Harga turun namun volume beli terserap (Buy on weakness)">' . \app\helpers\SvgHelper::icon('arrow-down-left-square') . ' ABSORPTION</span>';
            }
            return '<span class="badge bg-light text-dark border badge-readable">NETRAL</span>';
        },
        'format' => 'raw',
    ],
    [
        'attribute' => 'market_cap',
        'label' => 'Mkt Cap',
        'headerOptions' => ['class' => 'text-end', 'style' => 'min-width: 115px'],
        'contentOptions' => ['class' => 'text-end app-micro-note fw-semibold app-num text-nowrap'],
        'value' => function ($m) {
            return $m->stock->market_cap !== null ? Yii::$app->formatter->asVolume($m->stock->market_cap) : '-';
        },
    ],
    [
        'label' => 'Aksi Pola',
        'headerOptions' => ['class' => 'text-center', 'style' => 'min-width: 220px'],
        'contentOptions' => ['class' => 'text-center text-nowrap'],
        'value' => function ($m) {
            $sym = $m->stock->symbol;
            return '<div class="btn-group btn-group-sm" role="group">'
                . Html::a('BT', ['/scanner/backtest', 'symbol' => $sym], ['class' => 'btn btn-success py-1 px-2 fw-bold shadow-xs', 'title' => 'Uji Backtesting Validasi Akumulasi: ' . $sym])
                . Html::a('DB', ['/double-bottom/detail', 'symbol' => $sym], ['class' => 'btn btn-outline-primary py-1 px-2', 'title' => 'Cek Pola Double Bottom'])
                . Html::a('TB', ['/triple-bottom/detail', 'symbol' => $sym], ['class' => 'btn btn-outline-success py-1 px-2', 'title' => 'Cek Pola Triple Bottom'])
                . Html::a('RSI', ['/rsi-double-bottom/detail', 'symbol' => $sym], ['class' => 'btn btn-outline-info py-1 px-2', 'title' => 'Cek Pola RSI Double Bottom'])
                . Html::a('MA', ['/moving-average/detail', 'symbol' => $sym], ['class' => 'btn btn-outline-warning text-dark py-1 px-2', 'title' => 'Cek Posisi Beli/Jual Moving Average'])
                . Html::a(\app\helpers\SvgHelper::icon('box-arrow-up-right'), ['/stock/view', 'symbol' => $sym], ['class' => 'btn btn-outline-secondary py-1 px-2', 'title' => 'Detail Saham'])
                . '</div>';
        },
        'format' => 'raw',
    ],
];
?>

<div class="card border-0 shadow-sm mb-4 app-hero-header">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 gap-lg-4">
            <div class="d-flex align-items-start align-items-md-center gap-3" style="max-width: 760px;">
                <div class="app-hero-icon text-primary bg-primary bg-opacity-10 flex-shrink-0">
                    <?= \app\helpers\SvgHelper::icon('funnel-fill') ?>
                </div>
                <div>
                    <h1 class="app-hero-title mb-2">
                        <?= Html::encode($this->title) ?>
                    </h1>
                    <p class="app-hero-desc mb-0" style="color: #334155; font-size: 0.92rem; line-height: 1.6;">
                        Deteksi aliran dana institusi / bandar melalui analisis rasio volume beli vs jual, lonjakan RVOL, dan scoring komposit.
                    </p>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
                <div class="btn-group-tf btn-group btn-group-sm p-1 bg-light rounded-pill border shadow-sm flex-wrap">
                    <?= Html::a(\app\helpers\SvgHelper::icon('calendar3-week', ['class' => 'me-1']) . ' Mode Weekly', $filterWith(['mode' => 'weekly']), [
                        'class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . (!$isDaily ? 'active' : ''),
                    ]) ?>
                    <?= Html::a(\app\helpers\SvgHelper::icon('calendar-day', ['class' => 'me-1']) . ' Mode Daily', $filterWith(['mode' => 'daily']), [
                        'class' => 'btn-tf btn btn-sm rounded-pill px-3 ' . ($isDaily ? 'active' : ''),
                    ]) ?>
                </div>
                <?= Html::a(
                    \app\helpers\SvgHelper::icon('graph-up-arrow', ['class' => 'me-1']) . ' Validasi &amp; Backtesting',
                    ['/scanner/backtest'],
                    ['class' => 'btn btn-outline-success btn-sm fw-bold px-3 shadow-sm rounded-pill', 'title' => 'Uji Historis Walk-Forward Validation & Grid Parameter Akumulasi']
                ) ?>
                <a href="<?= Url::to(array_merge(['/scanner/run-scan'], $currentGet)) ?>" class="btn btn-warning btn-sm fw-bold px-3 shadow-sm rounded-pill text-dark">
                    <?= \app\helpers\SvgHelper::icon('arrow-clockwise') ?> <?= $isDaily ? 'Scan Harian' : 'Scan Mingguan' ?>
                </a>
            </div>
        </div>
    </div>
</div>

<?= $this->render('//layouts/_sync_status_badge', [
    'fromCache' => true,
    'timeframe' => 24,
]) ?>

<?php foreach ((array) Yii::$app->session->getFlash('success') as $msg): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'me-1']) ?> <?= Html::encode($msg) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endforeach; ?>
<?php foreach ((array) Yii::$app->session->getFlash('danger') as $msg): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?= \app\helpers\SvgHelper::icon('exclamation-triangle-fill', ['class' => 'me-1']) ?> <?= Html::encode($msg) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endforeach; ?>

<?php if ($searchModel->hasErrors()): ?>
    <div class="alert alert-warning" role="alert">
        <strong>Filter tidak valid — hasil dikosongkan agar tidak menyesatkan:</strong>
        <ul class="mb-0 ps-3">
            <?php foreach ($searchModel->getErrors() as $attribute => $messages): ?>
                <?php foreach ($messages as $message): ?>
                    <li><?= Html::encode($message) ?></li>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<!-- KPI Metric Summary Cards (Interactive Quick Filters) -->
<div class="row app-grid-wide mb-4">
    <div class="col-6 col-lg-3">
        <a href="<?= Url::to(['/scanner/index', 'mode' => $searchModel->mode]) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-indigo">
            <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-uppercase mb-2">Total Saham Lolos</div>
                    <div class="kpi-value text-primary app-num"><?= number_format((int) ($stats['total'] ?? 0)) ?></div>
                </div>
                <div class="kpi-subtext app-micro-note">
                    <?= \app\helpers\SvgHelper::icon('arrow-counterclockwise', ['class' => 'me-1']) ?> Reset filter
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="<?= $isDaily ? $filterWith(['minBuyRatio' => '0.7', 'minChangePct' => '2.0']) : $filterWith(['signal' => 'STRONG_BUY']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-emerald <?= ((!$isDaily && $searchModel->signal === 'STRONG_BUY') || ($isDaily && $searchModel->minBuyRatio == 0.7 && $searchModel->minChangePct == 2.0)) ? 'kpi-selected' : '' ?>">
            <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-uppercase text-success mb-2"><?= $isDaily ? 'Strong Breakout' : 'Strong Buy Signals' ?></div>
                    <div class="kpi-value text-success app-num"><?= number_format((int) ($stats['strongBuy'] ?? 0)) ?></div>
                </div>
                <div class="kpi-subtext app-micro-note text-success">
                    <?= \app\helpers\SvgHelper::icon('gem', ['class' => 'me-1']) ?> <?= $isDaily ? 'Tekanan Beli & Gain Tinggi' : 'Dominasi Akumulasi Kuat' ?>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="<?= $filterWith(['minBuyRatio' => '0.7']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-cyan <?= ($searchModel->minBuyRatio == 0.7) ? 'kpi-selected' : '' ?>">
            <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-uppercase text-cyan mb-2">Akumulasi &ge; 70%</div>
                    <div class="kpi-value text-cyan app-num"><?= number_format((int) ($stats['heavyAccumulation'] ?? 0)) ?></div>
                </div>
                <div class="kpi-subtext app-micro-note">
                    <?= \app\helpers\SvgHelper::icon('buildings', ['class' => 'me-1 text-cyan']) ?> Tekanan Beli Tinggi
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="<?= $isDaily ? $filterWith(['minChangePct' => '2.0']) : $filterWith(['minRvol' => '1.5']) ?>" class="kpi-card-unified card border-0 shadow-sm text-decoration-none h-100 kpi-accent-amber <?= (($isDaily && $searchModel->minChangePct == 2.0) || (!$isDaily && $searchModel->minRvol == 1.5)) ? 'kpi-selected' : '' ?>">
            <div class="card-body p-1 p-md-2 d-flex flex-column justify-content-between gap-2">
                <div>
                    <div class="kpi-label text-uppercase text-warning-emphasis mb-2"><?= $isDaily ? 'Rata-rata Buy Pressure' : 'Rata-rata RVOL' ?></div>
                    <div class="kpi-value text-dark app-num"><?= number_format((float) ($stats['avgRvol'] ?? 0), 1) ?><?= $isDaily ? '%' : 'x' ?></div>
                </div>
                <div class="kpi-subtext app-micro-note">
                    <?= \app\helpers\SvgHelper::icon('lightning-fill', ['class' => 'me-1 text-warning']) ?> <?= $isDaily ? 'Intensitas Akumulasi' : 'Aktivitas Relatif Mingguan' ?>
                </div>
            </div>
        </a>
    </div>
</div>

<?php
/** @var array<int, array<string, mixed>> $learnedMap */
/** @var bool $useLearned */
$learnedMap = $learnedMap ?? [];
$useLearned = $useLearned ?? false;
$topLearnedList = array_values($learnedMap);
usort($topLearnedList, fn ($a, $b) => (float) ($b['composite_score'] ?? 0) <=> (float) ($a['composite_score'] ?? 0));
$topLearnedPreview = array_slice($topLearnedList, 0, 8);
?>

<!-- Adaptive Learning Memory Bar (Scanner) -->
<div class="alert <?= !empty($learnedMap) ? 'alert-light border border-warning border-start border-4' : 'alert-light border' ?> shadow-sm p-3 px-md-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="badge bg-warning text-dark fw-bold badge-readable">
            <?= \app\helpers\SvgHelper::icon('cpu', ['class' => 'me-1']) ?> Adaptive Learning &amp; Kalibrasi TP MFE
        </span>
        <?php if (!empty($learnedMap)): ?>
            <span class="text-dark fw-semibold" style="font-size: 0.9rem;">
                ✨ <?= count($learnedMap) ?> Emiten Terpelajari (1D)
            </span>
            <span class="app-micro-note d-none d-md-inline">| Setup Terbaik:</span>
            <?php foreach ($topLearnedPreview as $lp): ?>
                <a href="<?= Url::to(['/scanner/backtest', 'symbol' => $lp['symbol'], 'timeframe' => 24]) ?>"
                   class="badge bg-success-subtle text-success border border-success text-decoration-none badge-readable app-num"
                   title="<?= Html::encode(sprintf('Setup Acc(R>=%.1fx, CMF>=%.2f, %dd) · Net %+.1f%% · Kepastian %.0f%%', (float) $lp['rvol_thresh'], (float) $lp['cmf_thresh'], (int) $lp['persistence_days'], (float) $lp['combined_net_return'], (float) $lp['certainty_score'])) ?>">
                    <?= Html::encode($lp['symbol']) ?> (<?= number_format((float) $lp['certainty_score'], 0) ?>%)
                </a>
            <?php endforeach; ?>
        <?php else: ?>
            <span class="app-micro-note">Belum ada profil saham terpelajari. Klik <strong>BT</strong> pada baris saham atau jalankan <code>php yii acc-learning/run</code>.</span>
        <?php endif; ?>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
        <?php if (!empty($learnedMap)): ?>
            <button type="button" id="btn-filter-learned" class="btn btn-outline-primary btn-sm px-3" data-active="0">
                <?= \app\helpers\SvgHelper::icon('stars') ?> Hanya Terpelajari (<?= count($learnedMap) ?>)
            </button>
        <?php endif; ?>
        <a href="<?= Url::to(['/scanner/backtest']) ?>" class="btn btn-warning text-dark fw-semibold btn-sm px-3 shadow-sm">
            <?= \app\helpers\SvgHelper::icon('sliders') ?> Backtest &amp; Learning TP
        </a>
    </div>
</div>

<!-- Search Filter Form with Presets -->
<?= $this->render('_search', ['model' => $searchModel]) ?>

<!-- Table Results with Toolbar -->
<div class="table-card-unified">
    <div class="table-card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2 flex-wrap">
                <span><?= \app\helpers\SvgHelper::icon('table', ['class' => 'text-primary me-1']) ?> Daftar Saham Terfilter</span>
                <span class="badge bg-secondary badge-readable"><?= $dataProvider->getTotalCount() ?> Saham</span>
            </h5>
            <span class="badge bg-light text-dark border badge-readable">
                Tampilan: <strong><?= strtoupper($searchModel->mode ?? 'weekly') ?></strong>
            </span>
            <?php if (!empty($learnedMap)): ?>
                <span class="badge bg-warning-subtle text-dark border border-warning badge-readable">
                    ✨ <?= count($learnedMap) ?> Terpelajari
                </span>
            <?php endif; ?>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2 gap-md-3">
            <!-- Client-side quick filter input -->
            <div class="input-group input-group-sm" style="max-width: 240px;">
                <span class="input-group-text bg-light border-end-0"><?= \app\helpers\SvgHelper::icon('search', ['class' => 'text-secondary']) ?></span>
                <input type="text" id="scanner-table-search" class="form-control form-control-sm border-start-0" placeholder="Filter di tabel...">
            </div>

            <!-- Copy Symbols Dropdown -->
            <div class="dropdown">
                <button class="btn btn-outline-primary btn-sm dropdown-toggle shadow-sm px-3" type="button" data-bs-toggle="dropdown" aria-expanded="false" <?= empty($symbols) ? 'disabled' : '' ?>>
                    <?= \app\helpers\SvgHelper::icon('clipboard') ?> Salin Simbol (<?= count($symbols) ?>)
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                    <li><h6 class="dropdown-header">Pilih Format Simbol</h6></li>
                    <li>
                        <a class="dropdown-item" href="javascript:void(0)" onclick="copySymbolsText('<?= Html::encode($symbolsStr) ?>', 'Simbol standar')">
                            <?= \app\helpers\SvgHelper::icon('file-text', ['class' => 'me-1']) ?> Standar (Cth: NVDA, AAPL)
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="javascript:void(0)" onclick="copySymbolsText('<?= Html::encode($tvSymbolsStr) ?>', 'Format TradingView')">
                            <?= \app\helpers\SvgHelper::icon('graph-up', ['class' => 'me-1']) ?> TradingView (Cth: NASDAQ:NVDA)
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Export CSV -->
            <a href="<?= Url::to(array_merge(['scanner/export'], $currentGet)) ?>" class="btn btn-outline-success btn-sm shadow-sm px-3" title="Download data hasil filter dalam format CSV">
                <?= \app\helpers\SvgHelper::icon('download') ?> Export CSV
            </a>
        </div>
    </div>

    <!-- Toast Notification for Copy -->
    <div id="copy-toast" class="alert alert-dark position-fixed bottom-0 end-0 m-3 shadow py-2 px-3 fade" style="display:none; z-index:9999;" role="alert">
        <?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'text-success me-1']) ?> <span id="copy-toast-text">Simbol disalin ke clipboard!</span>
    </div>

    <div class="table-responsive">
        <?= GridView::widget([
            'dataProvider' => $dataProvider,
            'filterModel' => null,
            'emptyText' => '<div class="text-center py-5">
                <div class="display-6 text-secondary mb-2">' . \app\helpers\SvgHelper::icon('funnel') . '</div>
                <h5 class="fw-bold text-dark">Tidak ada saham yang cocok dengan filter</h5>
                <p class="app-micro-note mb-3">Coba longgarkan kriteria filter Anda (misal kurangi Min Skor, Min Buy Ratio, atau pilih Semua Sinyal).</p>
                <a href="' . Url::to(['/scanner/index', 'mode' => $searchModel->mode]) . '" class="btn btn-primary btn-sm px-3 shadow-sm">
                    ' . \app\helpers\SvgHelper::icon('arrow-counterclockwise') . ' Reset Semua Filter
                </a>
            </div>',
            'tableOptions' => ['class' => 'table table-unified table-hover align-middle mb-0', 'id' => 'scanner-grid-table'],
            'headerRowOptions' => ['class' => ''],
            'rowOptions' => function ($m) use ($isDaily, $learnedMap) {
                $sid = (int) ($m->stock_id ?? 0);
                $lp = $learnedMap[$sid] ?? null;
                if ($isDaily) {
                    $total = (int) $m->buy_volume + (int) $m->sell_volume;
                    $ratio = $total > 0 ? (int) $m->buy_volume / $total : 0.5;
                    $cls = $ratio >= 0.7 ? 'table-success bg-opacity-10' : '';
                } else {
                    $cls = ($m->signal === 'STRONG_BUY' ? 'table-success bg-opacity-10' : '');
                }
                $attrs = ['class' => trim($cls . ($lp !== null ? ' has-learned-setup' : ''))];
                if ($lp !== null) {
                    $rawMeta = !empty($lp['tested_meta']) ? json_decode((string) $lp['tested_meta'], true) : null;
                    $tpStats = is_array($rawMeta['tp_stats'] ?? null) ? $rawMeta['tp_stats'] : [];
                    $attrs['data-learned'] = json_encode([
                        'symbol'    => (string) ($lp['symbol'] ?? ''),
                        'setup'     => sprintf('Acc(R>=%.1fx, CMF>=%.2f, %dd)', (float) $lp['rvol_thresh'], (float) $lp['cmf_thresh'], (int) $lp['persistence_days']),
                        'tpModel'   => (string) ($lp['tp_model'] ?? 'balanced'),
                        'certainty' => round((float) ($lp['certainty_score'] ?? 0), 0),
                        'net'       => round((float) ($lp['combined_net_return'] ?? 0), 1),
                        'tp1Pct'    => round((float) ($tpStats['avg_tp1_pct'] ?? 0), 1),
                        'mfeP35'    => round((float) ($tpStats['mfe_p35'] ?? 0), 1),
                        'mfeP60'    => round((float) ($tpStats['mfe_p60'] ?? 0), 1),
                    ], JSON_UNESCAPED_UNICODE);
                }
                return $attrs;
            },
            'columns' => $isDaily ? $dailyColumns : $weeklyColumns,
        ]); ?>
    </div>
</div>

<style>
.hover-card {
    transition: transform 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
}
.hover-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 .5rem 1rem rgba(0,0,0,.1) !important;
}
.ring-active {
    box-shadow: 0 0 0 2px #0d6efd !important;
}
#scanner-grid-table th.sortable-col {
    cursor: pointer;
    user-select: none;
    position: relative;
    padding-right: 1.75rem !important;
    transition: background-color 0.15s ease;
}
#scanner-grid-table th.sortable-col:hover {
    background-color: rgba(13, 110, 253, 0.08) !important;
    color: #0d6efd !important;
}
#scanner-grid-table th.sortable-col::after {
    content: '⇅';
    position: absolute;
    right: 0.5rem;
    opacity: 0.35;
    font-size: 0.85rem;
}
#scanner-grid-table th.sortable-col.asc::after {
    content: '▲';
    opacity: 1;
    color: #0d6efd;
}
#scanner-grid-table th.sortable-col.desc::after {
    content: '▼';
    opacity: 1;
    color: #0d6efd;
}
</style>

<script>
// Live client-side instant filtering & Learned Setup badge injection
(function () {
    const searchInput = document.getElementById('scanner-table-search');
    const learnedBtn = document.getElementById('btn-filter-learned');

    function applyTableFilters() {
        const filter = (searchInput?.value || '').toLowerCase().trim();
        const onlyLearned = learnedBtn?.getAttribute('data-active') === '1';
        const rows = document.querySelectorAll('#scanner-grid-table tbody tr');
        rows.forEach(row => {
            if (row.classList.contains('empty')) return;
            const text = row.textContent.toLowerCase();
            const matchText = !filter || text.includes(filter);
            const matchLearned = !onlyLearned || row.classList.contains('has-learned-setup');
            row.style.display = (matchText && matchLearned) ? '' : 'none';
        });
    }

    searchInput?.addEventListener('input', applyTableFilters);

    learnedBtn?.addEventListener('click', function () {
        const active = this.getAttribute('data-active') === '1';
        this.setAttribute('data-active', active ? '0' : '1');
        this.classList.toggle('btn-primary', !active);
        this.classList.toggle('btn-outline-primary', active);
        applyTableFilters();
    });

    // Inject ✨ Learned Setup & MFE TP pill on matching rows
    document.querySelectorAll('#scanner-grid-table tbody tr[data-learned]').forEach(row => {
        try {
            const info = JSON.parse(row.getAttribute('data-learned') || '{}');
            const symCell = row.children[1] || row.children[0];
            if (!symCell || !info.setup) return;
            const badgeWrap = document.createElement('div');
            badgeWrap.className = 'mt-2';
            const tip = info.setup + ' | Model TP: ' + info.tpModel + ' | Net: ' + (info.net >= 0 ? '+' : '') + info.net + '%';
            const tpInfo = info.mfeP35 > 0 ? (' · MFE +' + info.mfeP35 + '%/+' + info.mfeP60 + '%') : (info.tp1Pct > 0 ? (' · TP1 +' + info.tp1Pct + '%') : '');
            badgeWrap.innerHTML = '<a href="<?= Url::to(['/scanner/backtest']) ?>?symbol=' + encodeURIComponent(info.symbol || '') + '&timeframe=24" '
                + 'class="badge bg-warning-subtle text-dark border border-warning text-decoration-none badge-readable app-num" title="' + tip.replace(/"/g, '&quot;') + '">'
                + '✨ Learned ' + info.certainty + '%' + tpInfo + '</a>';
            symCell.appendChild(badgeWrap);
        } catch (e) {}
    });
})();

// Interactive Client-Side Sorting for #scanner-grid-table
(function () {
    const table = document.getElementById('scanner-grid-table');
    if (!table) return;

    const thead = table.querySelector('thead');
    const tbody = table.querySelector('tbody');
    if (!thead || !tbody) return;

    const headers = thead.querySelectorAll('tr th');

    // Parse value helper for dates, numbers, currency, percentages, and text
    function parseCellValue(text) {
        if (!text) return '';
        const cleaned = text.trim();
        
        // Remove currency symbols, commas, percent, x (RVOL), +, etc.
        const numCleaned = cleaned.replace(/[Rp$,+%\s]/g, '').replace(/x$/i, '');
        
        // Check if numeric
        if (numCleaned !== '' && !isNaN(numCleaned)) {
            return parseFloat(numCleaned);
        }

        // Check if date format (e.g., "24 Feb 2026" or "2026-02-24")
        const parsedDate = Date.parse(cleaned);
        if (!isNaN(parsedDate) && isNaN(cleaned)) {
            return parsedDate;
        }

        return cleaned.toLowerCase();
    }

    headers.forEach((th, colIdx) => {
        // Lewati kolom nomor (#) dan kolom aksi pola
        const title = th.textContent.trim().toLowerCase();
        if (title === '#' || title === 'aksi pola' || th.classList.contains('no-sort')) {
            return;
        }

        th.classList.add('sortable-col');
        th.setAttribute('title', 'Klik untuk mengurutkan kolom ini (Naik / Turun)');

        let currentOrder = null; // null -> asc -> desc

        th.addEventListener('click', function (e) {
            // Jangan trigger jika klik elemen <a> yang memiliki link sorting server
            if (e.target.tagName.toLowerCase() === 'a') return;

            headers.forEach(h => {
                if (h !== th) {
                    h.classList.remove('asc', 'desc');
                }
            });

            currentOrder = (currentOrder === 'asc') ? 'desc' : 'asc';
            th.classList.remove('asc', 'desc');
            th.classList.add(currentOrder);

            const rows = Array.from(tbody.querySelectorAll('tr')).filter(r => !r.classList.contains('empty'));
            if (rows.length === 0) return;

            rows.sort((rowA, rowB) => {
                const cellA = rowA.children[colIdx]?.innerText || '';
                const cellB = rowB.children[colIdx]?.innerText || '';

                const valA = parseCellValue(cellA);
                const valB = parseCellValue(cellB);

                if (typeof valA === 'number' && typeof valB === 'number') {
                    return currentOrder === 'asc' ? valA - valB : valB - valA;
                }

                const strA = valA.toString();
                const strB = valB.toString();
                return currentOrder === 'asc' 
                    ? strA.localeCompare(strB, undefined, { numeric: true, sensitivity: 'base' })
                    : strB.localeCompare(strA, undefined, { numeric: true, sensitivity: 'base' });
            });

            // Re-render sorted rows
            rows.forEach(r => tbody.appendChild(r));
        });
    });
})();

// Copy symbols to clipboard with visual feedback
function copySymbolsText(text, label) {
    if (!text) return;
    navigator.clipboard.writeText(text).then(function() {
        const toast = document.getElementById('copy-toast');
        const toastText = document.getElementById('copy-toast-text');
        if (toast && toastText) {
            toastText.textContent = label + ' berhasil disalin ke clipboard!';
            toast.style.display = 'block';
            toast.classList.add('show');
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => { toast.style.display = 'none'; }, 200);
            }, 2500);
        }
    }).catch(function(err) {
        alert('Gagal menyalin: ' + err);
    });
}
</script>
