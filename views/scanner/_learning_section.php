<?php

declare(strict_types=1);

/** @var yii\web\View $this */
/** @var \app\models\Stock $stock */
/** @var int $timeframe */
/** @var array $timeframes */
/** @var \app\models\AccLearningProfile|null $bestLearned */
/** @var \app\models\AccLearningProfile[] $leaderboard */
/** @var \app\models\AccLearningProfile[] $bySetup */
/** @var array<int, \app\models\AccLearningProfile|null> $crossTfSummary */
/** @var int $btLookback */
/** @var bool $autoAppliedLearned */
/** @var float $rvol */
/** @var float $cmf */
/** @var int $persistence */
/** @var array $params */

use app\services\BacktestMetricsHelper;
use yii\bootstrap5\Html;

$tfLabels      = [1 => '1 Hour (1H)', 2 => '2 Hours (2H)', 4 => '4 Hours (4H)', 24 => 'Daily (1D)'];
$activeTfLabel = $tfLabels[$timeframe] ?? ($timeframes[$timeframe] ?? "{$timeframe}H");
$setupChartId  = 'acc-learning-setup-chart';
$feePct        = (float) ($params['feePct'] ?? 0.30);
$slippagePct   = (float) ($params['slippagePct'] ?? 0.10);
$splitRatio    = (float) ($params['splitRatio'] ?? 0.70);
?>

<div class="card border-0 shadow-sm mb-4 border-start border-warning border-4" id="acc-learning-section">
    <div class="card-header bg-white py-3 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
        <div class="d-flex align-items-center gap-2">
            <span class="text-warning fs-4"><?= \app\helpers\SvgHelper::icon('cpu') ?></span>
            <div>
                <h5 class="mb-0 fw-bold text-dark">
                    Accumulation Adaptive Learning &amp; Kalibrasi TP: <?= Html::encode($stock->symbol) ?> (<?= Html::encode($activeTfLabel) ?>)
                </h5>
                <small class="text-muted">
                    Setiap kode saham &amp; timeframe menyimpan kombinasi RVOL, CMF, Persistensi Akumulasi, Model TP, &amp; Filter Tren terbaik secara persisten.
                </small>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?= Html::a(
                \app\helpers\SvgHelper::icon('lightning-charge-fill') . ' Auto-Learning Cepat',
                ['/scanner/backtest', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'btLookback' => $btLookback, 'learn' => 1, 'learnMode' => 'quick', 'feePct' => $feePct, 'slippagePct' => $slippagePct],
                ['class' => 'btn btn-sm btn-warning text-dark fw-bold shadow-sm']
            ) ?>
            <?= Html::a(
                \app\helpers\SvgHelper::icon('stars') . ' Deep Learning (Multi-Horizon)',
                ['/scanner/backtest', 'symbol' => $stock->symbol, 'timeframe' => $timeframe, 'btLookback' => $btLookback, 'learn' => 1, 'learnMode' => 'deep', 'feePct' => $feePct, 'slippagePct' => $slippagePct],
                ['class' => 'btn btn-sm btn-outline-dark fw-semibold shadow-sm']
            ) ?>
        </div>
    </div>

    <div class="card-body p-3 p-md-4">
        <?php if ($bestLearned !== null): ?>
            <?php $bestTpMeta = BacktestMetricsHelper::extractTpMeta($bestLearned); ?>
            <div class="alert alert-success border border-success bg-success bg-opacity-10 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="small text-uppercase fw-bold text-success mb-1">
                        🏆 Setup &amp; Target TP Akumulasi Terpilih untuk <?= Html::encode($stock->symbol) ?> (<?= Html::encode($activeTfLabel) ?>)
                    </div>
                    <div class="h5 mb-1 fw-bold text-dark">
                        Setup: <span class="badge bg-primary fs-6"><?= Html::encode($bestLearned->getSetupLabel()) ?></span>
                        &bull; Target TP: <span class="badge bg-info text-dark"><?= Html::encode(BacktestMetricsHelper::getTpLabel((string) $bestLearned->tp_model)) ?></span>
                        &bull; Trend MA50: <span class="badge bg-<?= $bestLearned->trend_filter ? 'success' : 'secondary' ?>"><?= $bestLearned->trend_filter ? 'ON' : 'OFF' ?></span>
                    </div>
                    <div class="small text-muted">
                        Diuji <strong><?= (int) $bestLearned->backtest_count ?>x</strong>
                        (<?= (int) $bestLearned->unique_snapshots ?> snapshot, <?= (int) $bestLearned->unique_lookbacks ?> horizon, <?= (int) $bestLearned->total_trades ?> trade tuntas)
                        <?php if ($bestTpMeta['avg_tp1_pct'] > 0): ?>
                            &bull; Rata TP1/TP2: <strong>+<?= number_format($bestTpMeta['avg_tp1_pct'], 1) ?>% / +<?= number_format($bestTpMeta['avg_tp2_pct'], 1) ?>%</strong>
                        <?php endif; ?>
                        <?php if ($bestTpMeta['mfe_p35'] > 0 && $bestTpMeta['mfe_p60'] > 0): ?>
                            &bull; Empiris MFE P35/P60: <strong>+<?= number_format($bestTpMeta['mfe_p35'], 1) ?>% / +<?= number_format($bestTpMeta['mfe_p60'], 1) ?>%</strong>
                        <?php endif; ?>
                        &bull; Open (Menggantung): <strong class="<?= $bestTpMeta['open_ratio'] <= 12.0 ? 'text-success' : 'text-danger' ?>"><?= (int) $bestTpMeta['open_signals'] ?> (<?= number_format($bestTpMeta['open_ratio'], 0) ?>%)</strong>
                    </div>
                </div>
                <div class="text-end">
                    <div class="small text-muted fw-semibold">KEPASTIAN STATISTIK</div>
                    <div class="display-6 fw-bold <?= $bestLearned->certainty_score >= 70 ? 'text-success' : 'text-primary' ?>">
                        <?= number_format((float) $bestLearned->certainty_score, 1) ?>%
                    </div>
                    <div class="small fw-semibold">
                        Net: <span class="<?= $bestLearned->combined_net_return >= 0 ? 'text-success' : 'text-danger' ?>"><?= ($bestLearned->combined_net_return >= 0 ? '+' : '') . number_format((float) $bestLearned->combined_net_return, 2) ?>%</span>
                        &bull; PF: <?= number_format((float) $bestLearned->combined_profit_factor, 2) ?>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-light border mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="small text-muted">
                    Belum ada profil Akumulasi terpelajari untuk <strong><?= Html::encode($stock->symbol) ?> (<?= Html::encode($activeTfLabel) ?>)</strong>. Klik <strong>Auto-Learning Cepat</strong> untuk menguji kombinasi RVOL, CMF, Persistensi Akumulasi, dan Model TP terbaik.
                </div>
            </div>
        <?php endif; ?>

        <!-- Ringkasan Setup Optimal Lintas Timeframe (1H, 2H, 4H, 1D) -->
        <div class="mb-4">
            <h6 class="fw-bold text-dark mb-2">
                <?= \app\helpers\SvgHelper::icon('clock', ['class' => 'text-primary me-1']) ?> Profil Optimal Lintas Timeframe (1H / 2H / 4H / 1D)
            </h6>
            <div class="row g-2">
                <?php foreach ([1, 2, 4, 24] as $tfVal): ?>
                    <?php $prof = $crossTfSummary[$tfVal] ?? null; ?>
                    <div class="col-6 col-md-3">
                        <div class="card h-100 <?= ($tfVal === $timeframe) ? 'border-primary border-2 shadow-sm' : 'border bg-light' ?>">
                            <div class="card-body p-2 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="badge <?= ($tfVal === $timeframe) ? 'bg-primary' : 'bg-secondary' ?>"><?= $tfLabels[$tfVal] ?></span>
                                        <?php if ($prof !== null): ?>
                                            <span class="small fw-bold text-success"><?= number_format((float) $prof->certainty_score, 0) ?>% pasti</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($prof !== null): ?>
                                        <div class="fw-bold text-dark small mb-1">
                                            <?= Html::encode($prof->getSetupLabel()) ?> &bull; <span class="text-primary"><?= ucfirst((string) $prof->tp_model) ?></span>
                                        </div>
                                        <div class="small text-muted mb-1" style="font-size: 0.74rem;">
                                            Net: <strong class="<?= $prof->combined_net_return >= 0 ? 'text-success' : 'text-danger' ?>"><?= ($prof->combined_net_return >= 0 ? '+' : '') . number_format((float) $prof->combined_net_return, 1) ?>%</strong>
                                            &bull; PF: <strong><?= number_format((float) $prof->combined_profit_factor, 2) ?></strong>
                                            &bull; OOS WR: <strong><?= number_format((float) $prof->oos_win_rate, 0) ?>%</strong>
                                        </div>
                                        <div class="progress mb-2" style="height: 6px;">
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
                                            '/scanner/backtest',
                                            'symbol'    => $stock->symbol,
                                            'timeframe' => $tfVal,
                                            'learn'     => $prof === null ? 1 : null,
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

        <?php if (!empty($bySetup) && count($bySetup) >= 2): ?>
            <div class="card border shadow-none mb-4">
                <div class="card-header bg-light py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark">
                        <?= \app\helpers\SvgHelper::icon('bar-chart-fill', ['class' => 'text-primary']) ?> Perbandingan Profitabilitas Setup Akumulasi — <?= Html::encode($stock->symbol) ?> (<?= Html::encode($activeTfLabel) ?>)
                    </h6>
                    <small class="text-muted">Membandingkan ambang RVOL, CMF, &amp; Persistensi terbaik</small>
                </div>
                <div class="card-body p-2">
                    <div id="<?= $setupChartId ?>" style="height: 240px; width: 100%;"></div>
                    <?php
                    $sLabels = array_map(fn ($x) => $x->getSetupLabel(), $bySetup);
                    $sNets = array_map(fn ($x) => [
                        'value'     => round((float) $x->combined_net_return, 2),
                        'itemStyle' => ['color' => ((float) $x->combined_net_return >= 0) ? '#198754' : '#dc3545'],
                    ], $bySetup);
                    $sPfs = array_map(fn ($x) => round(min((float) $x->combined_profit_factor, 10.0), 2), $bySetup);
                    $sChartOpt = [
                        'tooltip' => ['trigger' => 'axis'],
                        'legend'  => ['data' => ['Net Return (%)', 'Profit Factor'], 'top' => 0],
                        'grid'    => ['left' => '45', 'right' => '45', 'top' => '32', 'bottom' => '28'],
                        'xAxis'   => ['type' => 'category', 'data' => $sLabels, 'axisLabel' => ['fontSize' => 10, 'rotate' => 15]],
                        'yAxis'   => [
                            ['type' => 'value', 'name' => 'Net %'],
                            ['type' => 'value', 'name' => 'PF', 'min' => 0],
                        ],
                        'series'  => [
                            ['name' => 'Net Return (%)', 'type' => 'bar', 'data' => $sNets],
                            ['name' => 'Profit Factor', 'type' => 'line', 'yAxisIndex' => 1, 'smooth' => true, 'data' => $sPfs, 'lineStyle' => ['color' => '#0d6efd', 'width' => 2], 'itemStyle' => ['color' => '#0d6efd']],
                        ],
                    ];
                    $sChartJson = json_encode($sChartOpt, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                    $this->registerJs(<<<JS
                    (function() {
                        const dom = document.getElementById('{$setupChartId}');
                        if (!dom || typeof echarts === 'undefined') return;
                        const ch = echarts.init(dom);
                        ch.setOption({$sChartJson});
                        window.addEventListener('resize', function() { ch.resize(); });
                    })();
JS
                    );
                    ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($leaderboard)): ?>
            <div class="card border shadow-none">
                <div class="card-header bg-light py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark">
                        <?= \app\helpers\SvgHelper::icon('trophy', ['class' => 'text-warning']) ?> Peringkat Setup Akumulasi Teruji (<?= count($leaderboard) ?> Teratas)
                    </h6>
                    <small class="text-muted">Diurutkan berdasar profitabilitas tervalidasi, penalti open rendah &amp; konsistensi OOS</small>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light text-muted text-uppercase">
                            <tr>
                                <th class="ps-3">#</th>
                                <th>Setup (RVOL, CMF, Persistensi)</th>
                                <th>Model TP</th>
                                <th>Filter</th>
                                <th class="text-center">Trade (OOS)</th>
                                <th class="text-center">OOS WR</th>
                                <th class="text-center">Profit Factor</th>
                                <th class="text-end">Net Return</th>
                                <th class="text-center">Riwayat</th>
                                <th style="width: 120px;">Kepastian</th>
                                <th class="pe-3 text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($leaderboard as $idx => $row): ?>
                                <?php
                                $isWinner = ((int) $row->is_best === 1);
                                $isActive = (abs((float) $row->rvol_thresh - (float) $rvol) < 0.01
                                    && abs((float) $row->cmf_thresh - (float) $cmf) < 0.01
                                    && (int) $row->persistence_days === (int) $persistence);
                                $tpMeta   = BacktestMetricsHelper::extractTpMeta($row);
                                ?>
                                <tr class="<?= $isWinner ? 'table-success bg-opacity-25' : '' ?>">
                                    <td class="ps-3 fw-bold"><?= $isWinner ? '🏆 1' : ($idx + 1) ?></td>
                                    <td>
                                        <strong class="text-primary font-monospace"><?= Html::encode($row->getSetupLabel()) ?></strong>
                                        <?php if ($isWinner): ?>
                                            <span class="badge bg-success ms-1" style="font-size: 0.62rem;">TERBAIK</span>
                                        <?php elseif ($isActive): ?>
                                            <span class="badge bg-info text-dark ms-1" style="font-size: 0.62rem;">AKTIF</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border"><?= Html::encode(BacktestMetricsHelper::getTpLabel((string) $row->tp_model)) ?></span>
                                        <?php if ($tpMeta['avg_tp1_pct'] > 0): ?>
                                            <div class="text-muted" style="font-size:0.68rem;">TP1 +<?= number_format($tpMeta['avg_tp1_pct'], 1) ?>%</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-nowrap">
                                        <span class="badge bg-<?= $row->trend_filter ? 'success-subtle text-success border border-success' : 'light text-muted border' ?>">
                                            MA50 <?= $row->trend_filter ? 'ON' : 'OFF' ?>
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
                                                '/scanner/backtest',
                                                'symbol'        => $stock->symbol,
                                                'timeframe'     => $timeframe,
                                                'rvol'          => round((float) $row->rvol_thresh, 2),
                                                'cmf'           => round((float) $row->cmf_thresh, 2),
                                                'persistence'   => (int) $row->persistence_days,
                                                'btTpModel'     => $row->tp_model,
                                                'btTrendFilter' => (int) $row->trend_filter,
                                                'btLookback'    => $btLookback,
                                                'feePct'        => $feePct,
                                                'slippagePct'   => $slippagePct,
                                                'splitRatio'    => $splitRatio,
                                                'backtest'      => 1,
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
