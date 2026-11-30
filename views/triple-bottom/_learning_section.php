<?php

declare(strict_types=1);

/** @var yii\web\View $this */
/** @var \app\models\Stock $stock */
/** @var int $timeframe */
/** @var string $patternType */
/** @var array $timeframes */
/** @var \app\models\TbLearningProfile|null $bestLearned */
/** @var \app\models\TbLearningProfile[] $leaderboard */
/** @var \app\models\TbLearningProfile[] $byTolerance */
/** @var \app\models\TbLearningProfile[] $byTpModel */
/** @var array<int, \app\models\TbLearningProfile|null> $crossTfSummary */
/** @var int $btLookback */
/** @var bool $autoAppliedLearned */
/** @var float $tolerancePercent */

use app\services\BacktestMetricsHelper;
use app\services\TripleBottomBacktestService;
use app\services\TripleBottomService;
use yii\bootstrap5\Html;

$tfLabels = [1 => '1 Hour (1H)', 2 => '2 Hours (2H)', 4 => '4 Hours (4H)', 0 => 'Daily (1D)'];
$activeTfLabel = $tfLabels[$timeframe] ?? ($timeframes[$timeframe] ?? "{$timeframe}H");
$patternType = $patternType ?? TripleBottomService::PATTERN_ALL;
$tpChartId = 'tb-learning-tp-chart';
$byTpModel = $byTpModel ?? [];
$byTolerance = $byTolerance ?? [];
?>

<div class="card border-0 shadow-sm mb-4 border-start border-warning border-4" id="tb-learning-section">
    <div class="card-header bg-white py-3 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
        <div class="d-flex align-items-center gap-2">
            <span class="text-warning fs-4"><?= \app\helpers\SvgHelper::icon('cpu') ?></span>
            <div>
                <h5 class="mb-0 fw-bold text-dark">
                    Triple Bottom &amp; IHS Adaptive Learning &amp; Pemilih Setup Terbaik: <?= Html::encode($stock->symbol) ?> (<?= Html::encode($activeTfLabel) ?>)
                </h5>
                <small class="text-muted">
                    Setiap kode saham &amp; timeframe menyimpan setup optimal (Toleransi 3 Lembah, Mode Entry, &amp; Model Target TP) yang terus terakumulasi setiap backtest maupun Auto-Learning dijalankan.
                </small>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?= Html::a(
                \app\helpers\SvgHelper::icon('lightning-charge-fill') . ' Auto-Learning Cepat',
                ['/triple-bottom/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'patternType' => $patternType, 'btLookback' => $btLookback, 'learn' => 1, 'learnMode' => 'quick'],
                ['class' => 'btn btn-sm btn-warning text-dark fw-bold shadow-sm']
            ) ?>
            <?= Html::a(
                \app\helpers\SvgHelper::icon('stars') . ' Deep Learning (5 Toleransi × 3 Mode × 6 TP)',
                ['/triple-bottom/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'patternType' => $patternType, 'btLookback' => $btLookback, 'learn' => 1, 'learnMode' => 'deep'],
                ['class' => 'btn btn-sm btn-outline-dark fw-semibold shadow-sm']
            ) ?>
        </div>
    </div>

    <div class="card-body p-3 p-md-4">
        <?php if ($bestLearned !== null): ?>
            <?php $bestTpMeta = BacktestMetricsHelper::extractTpMeta($bestLearned); ?>
            <!-- Highlight Banner Pemenang Aktif -->
            <div class="alert alert-success border border-success bg-success bg-opacity-10 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="small text-uppercase fw-bold text-success mb-1">
                        🏆 Setup &amp; Target TP Optimal Terpilih untuk <?= Html::encode($stock->symbol) ?> (<?= Html::encode($activeTfLabel) ?>)
                    </div>
                    <div class="h5 mb-1 fw-bold text-dark">
                        Toleransi: <span class="badge bg-primary fs-6">±<?= number_format((float) $bestLearned->tolerance_pct, 1) ?>%</span>
                        &bull; Mode: <span class="badge bg-dark"><?= Html::encode(strtoupper((string) $bestLearned->entry_mode)) ?></span>
                        &bull; Target TP: <span class="badge bg-info text-dark"><?= Html::encode(TripleBottomBacktestService::getTpLabel((string) $bestLearned->tp_model)) ?></span>
                        &bull; Guard: <span class="badge bg-<?= $bestLearned->trend_filter ? 'success' : 'secondary' ?>"><?= $bestLearned->trend_filter ? 'ON' : 'OFF' ?></span>
                        &bull; Vol: <span class="badge bg-<?= $bestLearned->volume_filter ? 'success' : 'secondary' ?>"><?= $bestLearned->volume_filter ? 'ON' : 'OFF' ?></span>
                    </div>
                    <div class="small text-muted">
                        Diuji <strong><?= (int) $bestLearned->backtest_count ?>x</strong>
                        (<?= (int) $bestLearned->unique_snapshots ?> snapshot, <?= (int) $bestLearned->unique_lookbacks ?> horizon, <?= (int) $bestLearned->total_trades ?> trade tuntas)
                        <?php if ($bestTpMeta['avg_tp1_pct'] > 0): ?>
                            &bull; Rata TP1/TP2: <strong>+<?= number_format($bestTpMeta['avg_tp1_pct'], 1) ?>% / +<?= number_format($bestTpMeta['avg_tp2_pct'], 1) ?>%</strong>
                        <?php endif; ?>
                        <?php if ($bestTpMeta['avg_holding_bars'] > 0): ?>
                            &bull; Rata Hold: <strong><?= number_format($bestTpMeta['avg_holding_bars'], 1) ?> bar</strong>
                        <?php endif; ?>
                        &bull; Menggantung (Open): <strong class="<?= $bestTpMeta['open_ratio'] <= 12.0 ? 'text-success' : 'text-danger' ?>"><?= (int) $bestTpMeta['open_signals'] ?> (<?= number_format($bestTpMeta['open_ratio'], 0) ?>%)</strong>
                        &bull; Update: <strong><?= date('d M Y H:i', (int) $bestLearned->last_tested_at) ?></strong>
                    </div>
                </div>
                <div class="d-flex gap-3 text-center flex-wrap">
                    <div class="bg-white px-3 py-2 rounded border shadow-xs">
                        <div class="small text-muted">Total Net Return</div>
                        <div class="h5 mb-0 fw-bold <?= $bestLearned->combined_net_return >= 0 ? 'text-success' : 'text-danger' ?>">
                            <?= ($bestLearned->combined_net_return >= 0 ? '+' : '') . number_format((float) $bestLearned->combined_net_return, 2) ?>%
                        </div>
                    </div>
                    <div class="bg-white px-3 py-2 rounded border shadow-xs">
                        <div class="small text-muted">Profit Factor</div>
                        <div class="h5 mb-0 fw-bold text-primary"><?= number_format((float) $bestLearned->combined_profit_factor, 2) ?></div>
                    </div>
                    <div class="bg-white px-3 py-2 rounded border shadow-xs">
                        <div class="small text-muted">OOS Win Rate</div>
                        <div class="h5 mb-0 fw-bold text-dark"><?= number_format((float) $bestLearned->oos_win_rate, 1) ?>%</div>
                    </div>
                    <div class="bg-white px-3 py-2 rounded border shadow-xs">
                        <div class="small text-muted">Kepastian Setup</div>
                        <div class="h5 mb-0 fw-bold text-warning-emphasis"><?= number_format((float) $bestLearned->certainty_score, 1) ?>%</div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-light border text-center py-4 mb-4">
                <div class="fw-bold text-dark mb-1">Belum Ada Memori Pembelajaran Triple Bottom / IHS untuk <?= Html::encode($stock->symbol) ?> pada <?= Html::encode($activeTfLabel) ?></div>
                <p class="small text-muted mb-3">
                    Klik <strong>Auto-Learning Cepat</strong> atau <strong>Deep Learning</strong> untuk membandingkan berbagai toleransi 3 lembah, mode eksekusi, dan 6 model Target Profit (Measured Move, Tight, Balanced, ATR-Smart, Adaptive, Standard) secara otomatis.
                </p>
                <?= Html::a(
                    \app\helpers\SvgHelper::icon('lightning-charge-fill') . ' Jalankan Auto-Learning Sekarang',
                    ['/triple-bottom/detail', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'patternType' => $patternType, 'btLookback' => $btLookback, 'learn' => 1, 'learnMode' => 'quick'],
                    ['class' => 'btn btn-warning text-dark fw-bold shadow-sm']
                ) ?>
            </div>
        <?php endif; ?>

        <!-- Matriks Perbandingan Lintas Timeframe (1H, 2H, 4H, 1D) -->
        <div class="mb-4">
            <h6 class="fw-bold text-dark mb-2">
                <?= \app\helpers\SvgHelper::icon('grid-3x3-gap') ?> Profil Optimal Lintas Timeframe — <?= Html::encode($stock->symbol) ?> (Nilai Khusus Tiap Timeframe)
            </h6>
            <div class="row g-2">
                <?php foreach ([1, 2, 4, TripleBottomService::TIMEFRAME_1D] as $tfVal): ?>
                    <?php
                    $prof = $crossTfSummary[$tfVal] ?? null;
                    $isCurrentTf = ($tfVal === $timeframe);
                    ?>
                    <div class="col-md-3 col-6">
                        <div class="card h-100 border <?= $isCurrentTf ? 'border-primary border-2 shadow-sm' : 'border-light bg-light' ?>">
                            <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="badge <?= $isCurrentTf ? 'bg-primary' : 'bg-secondary' ?>"><?= Html::encode($tfLabels[$tfVal] ?? "{$tfVal}H") ?></span>
                                        <?php if ($prof !== null): ?>
                                            <small class="text-muted fw-semibold"><?= (int) $prof->backtest_count ?>x uji</small>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($prof !== null): ?>
                                        <div class="fw-bold text-dark fs-6 mb-1">
                                            Tol <?= number_format((float) $prof->tolerance_pct, 1) ?>% &bull; <small class="text-primary"><?= ucfirst($prof->tp_model) ?></small>
                                        </div>
                                        <div class="small text-muted mb-1" style="font-size: 0.74rem;">
                                            Mode: <strong><?= strtoupper($prof->entry_mode) ?></strong>
                                            &bull; Net: <strong class="<?= $prof->combined_net_return >= 0 ? 'text-success' : 'text-danger' ?>"><?= ($prof->combined_net_return >= 0 ? '+' : '') . number_format((float) $prof->combined_net_return, 1) ?>%</strong>
                                            &bull; PF: <strong><?= number_format((float) $prof->combined_profit_factor, 2) ?></strong>
                                        </div>
                                        <div class="progress mb-2" style="height: 6px;" title="Tingkat Kepastian: <?= number_format((float) $prof->certainty_score, 1) ?>%">
                                            <div class="progress-bar <?= $prof->certainty_score >= 70 ? 'bg-success' : ($prof->certainty_score >= 50 ? 'bg-warning' : 'bg-secondary') ?>"
                                                 style="width: <?= min(100, max(5, (float) $prof->certainty_score)) ?>%;"></div>
                                        </div>
                                    <?php else: ?>
                                        <div class="small text-muted py-2">Belum dilatih pada TF ini.</div>
                                    <?php endif; ?>
                                </div>
                                <div class="d-flex gap-1 mt-1">
                                    <?= Html::a(
                                        $prof !== null ? 'Buka' : 'Latih TF Ini',
                                        array_filter([
                                            '/triple-bottom/detail',
                                            'symbol'      => $stock->symbol,
                                            'timeframe'   => $tfVal,
                                            'patternType' => $patternType !== TripleBottomService::PATTERN_ALL ? $patternType : null,
                                            'learn'       => $prof === null ? 1 : null,
                                            'backtest'    => $prof !== null ? 1 : null,
                                        ], fn ($v) => $v !== null),
                                        ['class' => 'btn btn-xs ' . ($prof !== null ? 'btn-outline-primary' : 'btn-outline-warning text-dark') . ' w-100 py-0']
                                    ) ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if (!empty($byTpModel) && count($byTpModel) >= 2): ?>
            <!-- Grafik Perbandingan Profitabilitas Tiap Model TP (Learning TP) -->
            <div class="card border shadow-none mb-4">
                <div class="card-header bg-light py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark">
                        <?= \app\helpers\SvgHelper::icon('bar-chart-fill', ['class' => 'text-primary']) ?> Learning TP: Perbandingan Profitabilitas Tiap Model Target Profit — <?= Html::encode($stock->symbol) ?> (<?= Html::encode($activeTfLabel) ?>)
                    </h6>
                    <small class="text-muted">Membandingkan Measured Move vs Risk/ATR Models secara historis</small>
                </div>
                <div class="card-body p-2">
                    <div id="<?= $tpChartId ?>" style="height: 240px; width: 100%;"></div>
                    <?php
                    $tpLabels = array_map(fn ($x) => TripleBottomBacktestService::getTpLabel((string) $x->tp_model), $byTpModel);
                    $tpNets = array_map(fn ($x) => [
                        'value' => round((float) $x->combined_net_return, 2),
                        'itemStyle' => ['color' => ((float) $x->combined_net_return >= 0) ? '#198754' : '#dc3545'],
                    ], $byTpModel);
                    $tpPfs = array_map(fn ($x) => round(min((float) $x->combined_profit_factor, 10.0), 2), $byTpModel);
                    $tpChartOpt = [
                        'tooltip' => ['trigger' => 'axis'],
                        'legend' => ['data' => ['Net Return (%)', 'Profit Factor'], 'top' => 0],
                        'grid' => ['left' => '45', 'right' => '45', 'top' => '32', 'bottom' => '28'],
                        'xAxis' => ['type' => 'category', 'data' => $tpLabels],
                        'yAxis' => [
                            ['type' => 'value', 'name' => 'Net %'],
                            ['type' => 'value', 'name' => 'PF', 'min' => 0],
                        ],
                        'series' => [
                            ['name' => 'Net Return (%)', 'type' => 'bar', 'data' => $tpNets],
                            ['name' => 'Profit Factor', 'type' => 'line', 'yAxisIndex' => 1, 'smooth' => true, 'data' => $tpPfs, 'lineStyle' => ['color' => '#0d6efd', 'width' => 2], 'itemStyle' => ['color' => '#0d6efd']],
                        ],
                    ];
                    $tpChartJson = json_encode($tpChartOpt, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                    $this->registerJs(<<<JS
                    (function() {
                        const dom = document.getElementById('{$tpChartId}');
                        if (!dom || typeof echarts === 'undefined') return;
                        const ch = echarts.init(dom);
                        ch.setOption({$tpChartJson});
                        window.addEventListener('resize', function() { ch.resize(); });
                    })();
JS
                    );
                    ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($leaderboard)): ?>
            <!-- Leaderboard Setup Terbaik -->
            <div class="card border shadow-none">
                <div class="card-header bg-light py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark">
                        <?= \app\helpers\SvgHelper::icon('trophy', ['class' => 'text-warning']) ?> Peringkat Setup Triple Bottom / IHS Teruji (<?= count($leaderboard) ?> Teratas)
                    </h6>
                    <small class="text-muted">Diurutkan berdasar profitabilitas tervalidasi, efisiensi TP, &amp; konsistensi OOS</small>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light text-muted text-uppercase">
                            <tr>
                                <th class="ps-3">#</th>
                                <th>Toleransi &amp; Mode</th>
                                <th>Model TP</th>
                                <th>Filter Guard</th>
                                <th class="text-center">Trades (Tuntas / OOS / Open)</th>
                                <th class="text-center">OOS WR</th>
                                <th class="text-center">Profit Factor</th>
                                <th class="text-end">Total Net Return</th>
                                <th class="text-center">Riwayat &amp; Durasi</th>
                                <th style="width: 130px;">Kepastian</th>
                                <th class="pe-3 text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($leaderboard as $idx => $row): ?>
                                <?php
                                $isWinner = ((int) $row->is_best === 1);
                                $isActive = (abs((float) $row->tolerance_pct - (float) $tolerancePercent) < 0.05);
                                $tpMeta = BacktestMetricsHelper::extractTpMeta($row);
                                ?>
                                <tr class="<?= $isWinner ? 'table-success bg-opacity-25' : '' ?>">
                                    <td class="ps-3 fw-bold">
                                        <?= $isWinner ? '🏆 1' : ($idx + 1) ?>
                                    </td>
                                    <td>
                                        <strong class="text-primary">±<?= number_format((float) $row->tolerance_pct, 1) ?>%</strong>
                                        <span class="badge bg-light text-dark border ms-1"><?= Html::encode(strtoupper((string) $row->entry_mode)) ?></span>
                                        <?php if ($isWinner): ?>
                                            <span class="badge bg-success ms-1" style="font-size: 0.62rem;">TERBAIK</span>
                                        <?php elseif ($isActive): ?>
                                            <span class="badge bg-info text-dark ms-1" style="font-size: 0.62rem;">TOL SAMA</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border"><?= Html::encode(TripleBottomBacktestService::getTpLabel((string) $row->tp_model)) ?></span>
                                        <?php if ($tpMeta['avg_tp1_pct'] > 0): ?>
                                            <div class="text-muted" style="font-size:0.68rem;">TP1 +<?= number_format($tpMeta['avg_tp1_pct'], 1) ?>%</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-nowrap">
                                        <span class="badge bg-<?= $row->trend_filter ? 'success-subtle text-success border border-success' : 'light text-muted border' ?>">
                                            Guard <?= $row->trend_filter ? 'ON' : 'OFF' ?>
                                        </span>
                                        <span class="badge bg-<?= $row->volume_filter ? 'primary-subtle text-primary border border-primary' : 'light text-muted border' ?>">
                                            Vol <?= $row->volume_filter ? 'ON' : 'OFF' ?>
                                        </span>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <strong><?= (int) $row->total_trades ?></strong>
                                        <span class="text-muted">/ <?= (int) $row->oos_trades ?></span>
                                        <?php if ($tpMeta['open_signals'] > 0): ?>
                                            <span class="badge <?= $tpMeta['open_ratio'] > 15 ? 'bg-warning text-dark' : 'bg-light text-muted border' ?> ms-1" style="font-size:0.65rem;">
                                                <?= (int) $tpMeta['open_signals'] ?> open
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center fw-bold <?= $row->oos_win_rate >= 55 ? 'text-success' : 'text-dark' ?>">
                                        <?= number_format((float) $row->oos_win_rate, 1) ?>%
                                    </td>
                                    <td class="text-center fw-bold text-primary">
                                        <?= number_format((float) $row->combined_profit_factor, 2) ?>
                                    </td>
                                    <td class="text-end fw-bold <?= $row->combined_net_return >= 0 ? 'text-success' : 'text-danger' ?>">
                                        <?= ($row->combined_net_return >= 0 ? '+' : '') . number_format((float) $row->combined_net_return, 2) ?>%
                                    </td>
                                    <td class="text-center text-muted text-nowrap" style="font-size: 0.74rem;">
                                        <?= (int) $row->backtest_count ?>x uji &bull; <?= (int) $row->unique_snapshots ?> snap
                                        <?php if ($tpMeta['avg_holding_bars'] > 0): ?>
                                            <br><span class="text-dark">Hold ~<?= number_format($tpMeta['avg_holding_bars'], 1) ?> bar</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-1">
                                            <div class="progress flex-grow-1" style="height: 7px;">
                                                <div class="progress-bar <?= $row->certainty_score >= 70 ? 'bg-success' : ($row->certainty_score >= 50 ? 'bg-warning' : 'bg-secondary') ?>"
                                                     style="width: <?= min(100, max(5, (float) $row->certainty_score)) ?>%;"></div>
                                            </div>
                                            <span class="fw-bold" style="font-size: 0.72rem;"><?= number_format((float) $row->certainty_score, 0) ?>%</span>
                                        </div>
                                    </td>
                                    <td class="pe-3 text-end text-nowrap">
                                        <?= Html::a(
                                            \app\helpers\SvgHelper::icon('play-fill') . ' Terapkan &amp; Uji',
                                            [
                                                '/triple-bottom/detail',
                                                'symbol'         => $stock->symbol,
                                                'timeframe'      => $timeframe,
                                                'patternType'    => $patternType,
                                                'tolerance'      => (float) $row->tolerance_pct,
                                                'btTolerance'    => (float) $row->tolerance_pct,
                                                'btMode'         => $row->entry_mode,
                                                'btTpModel'      => $row->tp_model,
                                                'btTrendFilter'  => (int) $row->trend_filter,
                                                'btVolumeFilter' => (int) $row->volume_filter,
                                                'btTrailingSl'   => (int) $row->trailing_sl,
                                                'btLookback'     => $btLookback,
                                                'backtest'       => 1,
                                            ],
                                            ['class' => 'btn btn-xs ' . ($isWinner ? 'btn-success' : 'btn-outline-primary') . ' py-0 px-2']
                                        ) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
