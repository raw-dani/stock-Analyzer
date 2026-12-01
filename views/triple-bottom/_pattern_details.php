<?php

/** @var array $pattern */

use yii\bootstrap5\Html;
use app\services\TripleBottomService;

$src = $pattern['data_source'] ?? (($pattern['approximated'] ?? false) ? 'daily_fallback' : 'daily');
$tradeStatus = $pattern['trade_status'] ?? ($pattern['breakout'] ? 'buy_zone' : 'forming');
$currentPrice = (float) $pattern['current_price'];
$neckline = (float) $pattern['neckline'];
$targetPrice = (float) $pattern['target_price'];
$tp1 = (float) ($pattern['tp1_price'] ?? ($neckline + (($targetPrice - $neckline) * 0.5)));
$tp2 = (float) ($pattern['tp2_price'] ?? $targetPrice);
$tp3 = (float) ($pattern['tp3_price'] ?? ($neckline + (($targetPrice - $neckline) * 1.618)));
$stopLossTight = (float) ($pattern['stop_loss_tight'] ?? round($neckline * 0.98, 2));
$stopLossSwing = (float) ($pattern['stop_loss'] ?? round($pattern['min_support'] * 0.98, 2));
$distPct = (float) ($pattern['distance_neckline_pct'] ?? 0);
$bestRr = (float) ($pattern['best_rr'] ?? ($pattern['risk_reward'] ?? 0));
$rvol = (float) ($pattern['rvol'] ?? 1.0);
$volDryUp = !empty($pattern['volume_dry_up']);
$volConfirmed = !empty($pattern['volume_confirmed']) || $rvol >= 1.3;

$isIhs = ($pattern['pattern_type'] ?? '') === TripleBottomService::PATTERN_INVERSE_HS;
$patternName = $pattern['pattern_name'] ?? ($isIhs ? 'Inverted Head & Shoulders' : 'Triple Bottom');

$profitTp1Pct = $currentPrice > 0 ? (($tp1 - $currentPrice) / $currentPrice) * 100 : 0;
$profitTp2Pct = $currentPrice > 0 ? (($tp2 - $currentPrice) / $currentPrice) * 100 : 0;
$profitTp3Pct = $currentPrice > 0 ? (($tp3 - $currentPrice) / $currentPrice) * 100 : 0;
$lossTightPct = $currentPrice > 0 ? abs(($currentPrice - $stopLossTight) / $currentPrice) * 100 : 0;
$lossSwingPct = $currentPrice > 0 ? abs(($currentPrice - $stopLossSwing) / $currentPrice) * 100 : 0;

$riskLevel = $pattern['false_breakout_risk'] ?? 'LOW';
$riskScore = (int) ($pattern['false_breakout_score'] ?? 10);
$isBullTrap = !empty($pattern['bull_trap_detected']);
$hasUpperWick = !empty($pattern['rejection_wick']);
$upperWickPct = (float) ($pattern['upper_wick_pct'] ?? 0);
$lowVolBreakout = !empty($pattern['low_volume_breakout']);
$riskReasons = (array) ($pattern['false_breakout_reasons'] ?? []);
$mitigationStrategies = (array) ($pattern['mitigation_strategies'] ?? []);
?>

<?php if ($src === 'daily_fallback'): ?>
<div class="alert alert-warning py-3 px-3 px-md-4 mb-4" style="font-size: 0.9rem;">
    <strong>⚠️ Mode Fallback:</strong> Data intraday belum tersedia untuk saham ini — menggunakan data harian.
</div>
<?php endif; ?>

<!-- Bar Status Eksekusi Beli / Jual -->
<div class="card mb-4 border-0 shadow-sm <?php
    if ($tradeStatus === 'buy_zone') echo 'bg-success text-white';
    elseif ($tradeStatus === 'retest') echo 'bg-info text-dark';
    elseif ($tradeStatus === 'bottom3_bounce') echo 'bg-primary text-white';
    elseif ($tradeStatus === 'extended') echo 'bg-warning text-dark';
    elseif ($tradeStatus === 'overextended') echo 'bg-danger text-white';
    elseif ($tradeStatus === 'approaching') echo 'bg-info text-white';
    else echo 'bg-secondary text-white';
?>">
    <div class="card-body p-3 p-md-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                <span class="text-uppercase fw-bold" style="font-size: 0.78rem; letter-spacing: 0.05rem;">Sinyal Eksekusi <?= Html::encode($patternName) ?></span>
                <?php if ($isIhs): ?>
                    <span class="badge text-white badge-readable" style="background-color: rgba(15, 23, 42, 0.25);"><?= \app\helpers\SvgHelper::icon('person-arms-up') ?> Inverse H&amp;S Reversal</span>
                <?php elseif (!empty($pattern['is_shakeout_low'])): ?>
                    <span class="badge text-white badge-readable" style="background-color: rgba(15, 23, 42, 0.25);"><?= \app\helpers\SvgHelper::icon('lightning-charge') ?> Shakeout Low (Liquidity Sweep)</span>
                <?php else: ?>
                    <span class="badge text-white badge-readable" style="background-color: rgba(15, 23, 42, 0.25);"><?= \app\helpers\SvgHelper::icon('triangle-half') ?> Triple Bottom Reversal</span>
                <?php endif; ?>
            </div>
            <h4 class="mb-0 fw-bold">
                <?php if ($tradeStatus === 'buy_zone'): ?>
                    🎯 Golden Breakout Buy Zone (0% - +3% dari Neckline)
                <?php elseif ($tradeStatus === 'retest'): ?>
                    🔄 Retest Neckline (Peluang Beli Reversal Sangat Kuat)
                <?php elseif ($tradeStatus === 'bottom3_bounce'): ?>
                    ⚡ Agresif Buy Zone (<?= $isIhs ? 'Memantul dari Bahu Kanan' : 'Memantul dari Lembah ke-3' ?>)
                <?php elseif ($tradeStatus === 'extended'): ?>
                    ⚠️ Harga Extended (+3% - +6%) — Amankan Sebagian atau Beli Terukur
                <?php elseif ($tradeStatus === 'overextended'): ?>
                    ⛔ Waktu Jual / Amankan Profit (&gt; +6%) — JANGAN KEJAR BELI!
                <?php elseif ($tradeStatus === 'approaching'): ?>
                    👀 Menjelang Breakout (Pantau Penembusan Resistance)
                <?php else: ?>
                    ⏳ Pola Sedang Terbentuk (Menunggu Konfirmasi)
                <?php endif; ?>
            </h4>
        </div>
        <div class="text-end">
            <span class="fs-3 fw-bold app-num"><?= $pattern['confidence'] ?? 0 ?>%</span>
            <div style="font-size: 0.82rem; font-weight: 600;">Confidence Score</div>
        </div>
    </div>
</div>

<!-- DEDICATED CARD: DETEKSI & PENANGANAN RISIKO FALSE BREAKOUT -->
<div class="card shadow-sm border-0 mb-4 <?php
    if ($isBullTrap || $riskLevel === 'HIGH') echo 'border-start border-danger border-4';
    elseif ($riskLevel === 'MEDIUM') echo 'border-start border-warning border-4';
    else echo 'border-start border-success border-4';
?>">
    <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0 fw-bold text-dark">
            <?= \app\helpers\SvgHelper::icon('shield-exclamation', ['class' => 'text-danger me-1']) ?> Deteksi &amp; Penanganan Risiko False Breakout (Bull Trap Protection)
        </h5>
        <div class="d-flex align-items-center gap-2">
            <span class="app-label">Skor Risiko:</span>
            <span class="badge <?= $riskLevel === 'HIGH' ? 'bg-danger' : ($riskLevel === 'MEDIUM' ? 'bg-warning text-dark' : 'bg-success') ?> badge-readable app-num">
                <?= $riskScore ?> / 100 (<?= $riskLevel === 'HIGH' ? 'TINGGI' : ($riskLevel === 'MEDIUM' ? 'SEDANG' : 'RENDAH') ?>)
            </span>
        </div>
    </div>
    <div class="card-body p-3 p-md-4">
        <?php if ($isBullTrap): ?>
            <div class="alert alert-danger d-flex align-items-start gap-3 py-3 px-3 mb-4">
                <?= \app\helpers\SvgHelper::icon('exclamation-octagon-fill', ['class' => 'fs-4 text-danger flex-shrink-0']) ?>
                <div style="font-size: 0.9rem; line-height: 1.55;">
                    <strong class="d-block mb-1">⚠️ PERINGATAN: TERDETEKSI BULL TRAP (FALSE BREAKOUT)!</strong>
                    Harga sempat menembus garis Neckline ($<?= number_format($neckline, 2) ?>), namun kehilangan tenaga beli dan ditutup kembali di bawah neckline. Segera terapkan protokol mitigasi di bawah!
                </div>
            </div>
        <?php elseif ($riskLevel === 'HIGH'): ?>
            <div class="alert alert-danger d-flex align-items-start gap-3 py-3 px-3 mb-4">
                <?= \app\helpers\SvgHelper::icon('exclamation-triangle-fill', ['class' => 'fs-4 text-danger flex-shrink-0']) ?>
                <div style="font-size: 0.9rem; line-height: 1.55;">
                    <strong>🔴 RISIKO FALSE BREAKOUT TINGGI:</strong> Terdapat indikasi penolakan harga atau kelemahan volume di area resistance neckline. Jangan terburu-buru masuk.
                </div>
            </div>
        <?php elseif ($riskLevel === 'MEDIUM'): ?>
            <div class="alert alert-warning d-flex align-items-start gap-3 py-3 px-3 mb-4">
                <?= \app\helpers\SvgHelper::icon('info-circle-fill', ['class' => 'fs-4 text-warning flex-shrink-0']) ?>
                <div style="font-size: 0.9rem; line-height: 1.55;">
                    <strong>🟡 RISIKO SEDANG:</strong> Penembusan memerlukan konfirmasi lilin berikutnya atau retest ke garis Neckline sebelum menambah posisi penuh.
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-success d-flex align-items-start gap-3 py-3 px-3 mb-4">
                <?= \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'fs-4 text-success flex-shrink-0']) ?>
                <div style="font-size: 0.9rem; line-height: 1.55;">
                    <strong>🟢 RISIKO FALSE BREAKOUT RENDAH (BREAKOUT SOLID):</strong> Struktur harga stabil, penolakan atas rendah, dan volume mendukung momentum kelanjutan tren naik.
                </div>
            </div>
        <?php endif; ?>

        <!-- Parameter Diagnosa Risiko -->
        <div class="row app-grid-wide mb-4">
            <div class="col-md-3 col-6">
                <div class="app-stat-tile">
                    <span class="app-label d-block mb-1">Status Bull Trap</span>
                    <strong class="<?= $isBullTrap ? 'text-danger' : 'text-success' ?>" style="font-size: 0.95rem;">
                        <?= $isBullTrap ? '⚠️ Terjadi Bull Trap' : '✓ Tidak Ada Bull Trap' ?>
                    </strong>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="app-stat-tile">
                    <span class="app-label d-block mb-1">Upper Wick Rejection</span>
                    <strong class="app-num <?= $hasUpperWick ? 'text-danger' : 'text-success' ?>" style="font-size: 0.95rem;">
                        <?= $upperWickPct ?>% <?= $hasUpperWick ? '(Tekanan Jual Masif)' : '(Wajar)' ?>
                    </strong>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="app-stat-tile">
                    <span class="app-label d-block mb-1">Volume Breakout (RVOL)</span>
                    <strong class="app-num <?= $lowVolBreakout ? 'text-danger' : ($rvol >= 1.3 ? 'text-success' : 'text-dark') ?>" style="font-size: 0.95rem;">
                        <?= number_format($rvol, 1) ?>x <?= $lowVolBreakout ? '(Rendah / Kurang Vol)' : ($rvol >= 1.3 ? '(Institusi Aktif)' : '(Normal)') ?>
                    </strong>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="app-stat-tile">
                    <span class="app-label d-block mb-1">Ekstensi dari Neckline</span>
                    <strong class="app-num <?= $distPct > 6.0 ? 'text-danger' : ($distPct >= 0 ? 'text-success' : 'text-dark') ?>" style="font-size: 0.95rem;">
                        <?= ($distPct >= 0 ? '+' : '') . number_format($distPct, 1) ?>% <?= $distPct > 6.0 ? '(Overextended)' : '' ?>
                    </strong>
                </div>
            </div>
        </div>

        <!-- Alasan & Panduan Mitigasi -->
        <div class="row app-grid-wide">
            <div class="col-md-6">
                <div class="app-stat-tile bg-white">
                    <h6 class="fw-bold text-dark mb-2" style="font-size: 0.95rem;"><?= \app\helpers\SvgHelper::icon('search', ['class' => 'text-danger me-1']) ?> Temuan Analisis Risiko:</h6>
                    <ul class="mb-0 ps-3" style="font-size: 0.875rem; line-height: 1.65; color: #334155;">
                        <?php foreach ($riskReasons as $reason): ?>
                            <li class="mb-1"><?= Html::encode($reason) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
            <div class="col-md-6">
                <div class="app-stat-tile">
                    <h6 class="fw-bold text-success mb-2" style="font-size: 0.95rem;"><?= \app\helpers\SvgHelper::icon('shield-check', ['class' => 'text-success me-1']) ?> Protokol &amp; Strategi Mitigasi Trader:</h6>
                    <ul class="mb-0 ps-3" style="font-size: 0.875rem; line-height: 1.65; color: #1e293b;">
                        <?php foreach ($mitigationStrategies as $strategy): ?>
                            <li class="mb-1"><strong><?= Html::encode($strategy) ?></strong></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row app-grid-wide mb-4">
    <!-- Panel Kiri: Level Harga & Multi-Target Jual/Beli -->
    <div class="col-lg-6">
        <div class="card shadow-sm h-100 border-0">
            <div class="card-header app-card-header">
                <h5 class="mb-0 fw-bold text-dark"><?= \app\helpers\SvgHelper::icon('layers-fill', ['class' => 'text-primary me-1']) ?> Level Kunci Trading &amp; Anatomi Pola</h5>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="table-responsive">
                    <table class="table table-borderless app-kv-table align-middle mb-0">
                        <tbody>
                            <tr class="border-bottom">
                                <td>Tipe &amp; Rentang Pola</td>
                                <td class="text-end fw-bold">
                                    <?php if ($isIhs): ?>
                                        <span class="badge text-white badge-readable" style="background-color: #6f42c1;">Inverted Head &amp; Shoulders</span>
                                    <?php elseif (!empty($pattern['is_shakeout_low'])): ?>
                                        <span class="badge bg-secondary text-white badge-readable"><?= \app\helpers\SvgHelper::icon('lightning-charge') ?> Triple Bottom (Shakeout Low)</span>
                                    <?php else: ?>
                                        <span class="badge bg-primary badge-readable">Triple Bottom</span>
                                    <?php endif; ?>
                                    <div class="app-micro-note fw-normal mt-2 app-num"><?= $pattern['total_span'] ?? 0 ?> bars total (L1→L2: <?= $pattern['span_12'] ?? 0 ?>, L2→L3: <?= $pattern['span_23'] ?? 0 ?>)</div>
                                </td>
                            </tr>
                            <?php if ($isIhs): ?>
                                <tr class="border-bottom">
                                    <td>Bahu Kiri (Left Shoulder)</td>
                                    <td class="text-end app-num">
                                        <strong class="text-dark">$<?= number_format($pattern['low1_price'], 2) ?></strong>
                                        <div class="app-micro-note mt-1"><?= substr((string)$pattern['low1_date'], 0, 10) ?></div>
                                    </td>
                                </tr>
                                <tr class="border-bottom table-light">
                                    <td class="fw-bold text-dark">Kepala Terendah (Head)</td>
                                    <td class="text-end app-num">
                                        <strong class="text-primary fs-6">$<?= number_format($pattern['low2_price'], 2) ?></strong>
                                        <span class="badge bg-primary badge-readable ms-2">-<?= $pattern['head_drop_left_pct'] ?? 0 ?>% vs Bahu</span>
                                        <div class="app-micro-note mt-1"><?= substr((string)$pattern['low2_date'], 0, 10) ?></div>
                                    </td>
                                </tr>
                                <tr class="border-bottom">
                                    <td>Bahu Kanan (Right Shoulder)</td>
                                    <td class="text-end app-num">
                                        <strong class="text-dark">$<?= number_format($pattern['low3_price'], 2) ?></strong>
                                        <div class="app-micro-note mt-1">Selisih Bahu: <?= $pattern['shoulder_diff_pct'] ?? 0 ?>%</div>
                                    </td>
                                </tr>
                            <?php elseif (!empty($pattern['is_shakeout_low'])): ?>
                                <tr class="border-bottom">
                                    <td>Level Lembah &amp; Shakeout</td>
                                    <td class="text-end app-num">
                                        <div><strong class="text-dark">L1: $<?= number_format($pattern['low1_price'], 2) ?></strong> <span class="app-micro-note">(Support Acuan)</span></div>
                                        <div class="mt-1"><strong class="text-dark">L2: $<?= number_format($pattern['low2_price'], 2) ?></strong> <?= ($pattern['shakeout_low_type'] ?? '') === 'L2_undercut' ? '<span class="badge bg-danger badge-readable ms-1">Shakeout Undercut</span>' : '' ?></div>
                                        <div class="mt-1"><strong class="text-dark">L3: $<?= number_format($pattern['low3_price'], 2) ?></strong> <?= ($pattern['shakeout_low_type'] ?? '') === 'L3_undercut' ? '<span class="badge bg-danger badge-readable ms-1">Shakeout Undercut</span>' : '' ?></div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <tr class="border-bottom">
                                    <td>Level Lembah 1, 2 &amp; 3</td>
                                    <td class="text-end app-num">
                                        <div><strong class="text-dark">L1: $<?= number_format($pattern['low1_price'], 2) ?></strong> <span class="app-micro-note">(<?= substr((string)$pattern['low1_date'], 0, 10) ?>)</span></div>
                                        <div class="mt-1"><strong class="text-dark">L2: $<?= number_format($pattern['low2_price'], 2) ?></strong> <span class="app-micro-note">(<?= substr((string)$pattern['low2_date'], 0, 10) ?>)</span></div>
                                        <div class="mt-1"><strong class="text-dark">L3: $<?= number_format($pattern['low3_price'], 2) ?></strong> <span class="app-micro-note">(<?= substr((string)$pattern['low3_date'], 0, 10) ?>)</span></div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                            <tr class="border-bottom table-light">
                                <td class="fw-bold text-dark">Neckline Resistance (Puncak Konfirmasi)</td>
                                <td class="text-end fw-bold fs-6 text-dark app-num">
                                    $<?= number_format($neckline, 2) ?>
                                    <div class="app-micro-note fw-normal mt-1">Zona Beli Breakout: $<?= number_format($pattern['entry_zone_min'] ?? $neckline, 2) ?> &ndash; $<?= number_format($pattern['entry_zone_max'] ?? ($neckline * 1.03), 2) ?></div>
                                </td>
                            </tr>
                            <tr class="border-bottom table-primary">
                                <td class="fw-bold text-dark">Harga Saat Ini</td>
                                <td class="text-end fw-bold fs-5 text-primary app-num">
                                    $<?= number_format($currentPrice, 2) ?>
                                    <span class="badge <?= $distPct >= 0 ? 'bg-success' : 'bg-secondary' ?> badge-readable ms-2">
                                        <?= ($distPct >= 0 ? '+' : '') . number_format($distPct, 1) ?>% vs Neckline
                                    </span>
                                </td>
                            </tr>
                            <!-- Target Jual (Take Profit) -->
                            <?php
                            $tpCalibrated = !empty($pattern['tp_calibrated']);
                            $tpSourceLabel = $pattern['tp_source'] ?? null;
                            ?>
                            <tr class="border-bottom table-success bg-opacity-25">
                                <td>
                                    <strong class="text-success"><?= \app\helpers\SvgHelper::icon('bullseye', ['class' => 'me-1']) ?> Target Jual 1 (<?= $tpCalibrated ? 'TP1 Kalibrasi P35' : 'TP1 - Amankan 50%' ?>)</strong>
                                    <div class="app-micro-note mt-1"><?= !empty($tpSourceLabel) ? Html::encode($tpSourceLabel) : 'Tutup 30-50% posisi &amp; pasang Trailing Stop' ?></div>
                                </td>
                                <td class="text-end app-num">
                                    <strong class="text-success fs-5">$<?= number_format($tp1, 2) ?></strong>
                                    <span class="badge bg-success text-white fw-bold ms-2 badge-readable">+<?= number_format($profitTp1Pct, 1) ?>%</span>
                                </td>
                            </tr>
                            <tr class="border-bottom table-success bg-opacity-10">
                                <td>
                                    <strong class="text-success"><?= \app\helpers\SvgHelper::icon('flag-fill', ['class' => 'me-1']) ?> Target Jual 2 (<?= $tpCalibrated ? 'TP2 Kalibrasi P60' : 'TP2 - Target Pola 100%' ?>)</strong>
                                    <div class="app-micro-note mt-1"><?= $tpCalibrated ? 'Kalibrasi Learning + MFE Historis' : 'Target Measured Move (Neckline + ' . ($isIhs ? 'Tinggi Kepala' : 'Tinggi Pola') . ')' ?></div>
                                </td>
                                <td class="text-end app-num">
                                    <strong class="text-success fs-6">$<?= number_format($tp2, 2) ?></strong>
                                    <span class="badge bg-primary-subtle text-primary border border-primary ms-2 badge-readable">+<?= number_format($profitTp2Pct, 1) ?>%</span>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td>
                                    <strong class="text-dark"><?= \app\helpers\SvgHelper::icon('rocket-takeoff', ['class' => 'text-warning me-1']) ?> Target Jual 3 (<?= $tpCalibrated ? 'TP3 Kalibrasi P80' : 'TP3 - Extension 161.8%' ?>)</strong>
                                    <div class="app-micro-note mt-1"><?= $tpCalibrated ? 'Extended Runner Berbasis MFE P80' : 'Fibonacci Extended Move bila momentum sangat kuat' ?></div>
                                </td>
                                <td class="text-end app-num">
                                    <strong class="text-dark fs-6">$<?= number_format($tp3, 2) ?></strong>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning ms-2 badge-readable">+<?= number_format($profitTp3Pct, 1) ?>%</span>
                                </td>
                            </tr>
                            <!-- Batas Rugi (Stop Loss / Cut Loss) -->
                            <tr class="border-bottom table-danger bg-opacity-25">
                                <td>
                                    <strong class="text-danger"><?= \app\helpers\SvgHelper::icon('shield-x', ['class' => 'me-1']) ?> Cut Loss Ketat (Tight Stop Loss)</strong>
                                    <div class="app-micro-note mt-1">2% di bawah Neckline (Batal bila false breakout)</div>
                                </td>
                                <td class="text-end app-num">
                                    <strong class="text-danger fs-5">$<?= number_format($stopLossTight, 2) ?></strong>
                                    <span class="badge bg-danger-subtle text-danger border border-danger ms-2 badge-readable">-<?= number_format($lossTightPct, 1) ?>%</span>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td>
                                    <strong class="text-danger"><?= \app\helpers\SvgHelper::icon('shield-slash', ['class' => 'me-1']) ?> <?= $isIhs ? 'Cut Loss Bahu Kanan (Swing SL)' : 'Cut Loss Swing (Wide Stop Loss)' ?></strong>
                                    <div class="app-micro-note mt-1"><?= $isIhs ? '2% di bawah level Bahu Kanan' : '2% di bawah level terendah Bottom' ?></div>
                                </td>
                                <td class="text-end app-num">
                                    <strong class="text-danger fs-6">$<?= number_format($stopLossSwing, 2) ?></strong>
                                    <span class="app-micro-note fw-semibold d-block mt-1">-<?= number_format($lossSwingPct, 1) ?>%</span>
                                </td>
                            </tr>
                            <tr class="table-light">
                                <td class="fw-bold text-dark">Rasio Risk / Reward (R:R)</td>
                                <td class="text-end fw-bold fs-5 app-num <?= $bestRr >= 2.0 ? 'text-success' : ($bestRr >= 1.5 ? 'text-warning-emphasis' : 'text-danger') ?>">
                                    <?= number_format($bestRr, 1) ?> : 1
                                    <div class="app-micro-note fw-normal mt-1">(Berdasarkan Tight SL ke Target TP2)</div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Panel Kanan: Rencana Aksi, Panduan Waktu Beli/Jual & Checklist -->
    <div class="col-lg-6">
        <!-- Rencana Aksi Langsung -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header app-card-header">
                <h5 class="mb-0 fw-bold text-dark"><?= \app\helpers\SvgHelper::icon('compass-fill', ['class' => 'text-success me-1']) ?> Rencana Eksekusi: Kapan Beli &amp; Jual?</h5>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="alert <?= in_array($tradeStatus, ['buy_zone', 'retest', 'bottom3_bounce'], true) ? 'alert-success' : ($tradeStatus === 'overextended' ? 'alert-danger' : 'alert-warning') ?> py-3 px-3 mb-4">
                    <strong class="d-block mb-1" style="font-size: 0.92rem;"><?= \app\helpers\SvgHelper::icon('clock-history', ['class' => 'me-1']) ?> Rekomendasi Waktu Eksekusi:</strong>
                    <p class="mb-0" style="font-size: 0.9rem; line-height: 1.55; color: #1e293b;"><?= Html::encode($pattern['action_description']) ?></p>
                </div>

                <div class="row app-grid-wide mb-4">
                    <div class="col-sm-6">
                        <div class="app-stat-tile">
                            <span class="fw-bold text-success d-block mb-2" style="font-size: 0.85rem;"><?= \app\helpers\SvgHelper::icon('cart-check-fill', ['class' => 'me-1']) ?> WAKTU BELI TERBAIK:</span>
                            <ul class="mb-0 ps-3" style="font-size: 0.85rem; line-height: 1.65; color: #334155;">
                                <li class="mb-1"><strong>Breakout:</strong> Saat candle tembus $<?= number_format($neckline, 2) ?> dengan RVOL &gt; 1.3x.</li>
                                <li class="mb-1"><strong>Pullback:</strong> Saat harga uji ulang (retest) $<?= number_format($neckline, 2) ?> dan memantul.</li>
                                <li><strong>Area Beli:</strong> $<?= number_format($pattern['entry_zone_min'] ?? $neckline, 2) ?> &ndash; $<?= number_format($pattern['entry_zone_max'] ?? ($neckline * 1.03), 2) ?>.</li>
                            </ul>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="app-stat-tile">
                            <span class="fw-bold text-danger d-block mb-2" style="font-size: 0.85rem;"><?= \app\helpers\SvgHelper::icon('cash-stack', ['class' => 'me-1']) ?> WAKTU JUAL TERBAIK:</span>
                            <ul class="mb-0 ps-3" style="font-size: 0.85rem; line-height: 1.65; color: #334155;">
                                <li class="mb-1"><strong>TP Parsial:</strong> Jual 50% di $<?= number_format($tp1, 2) ?> (+<?= number_format($profitTp1Pct, 1) ?>%).</li>
                                <li class="mb-1"><strong>TP Penuh:</strong> Jual sisa di $<?= number_format($tp2, 2) ?> (+<?= number_format($profitTp2Pct, 1) ?>%).</li>
                                <li><strong>Cut Loss:</strong> Segera jual jika closing &lt; $<?= number_format($stopLossTight, 2) ?>.</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Quality Checklist -->
                <h6 class="fw-bold text-dark mb-2" style="font-size: 0.95rem;">5-Point Reversal Quality Checklist:</h6>
                <ul class="list-group list-group-flush app-checklist mb-0">
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span class="text-dark fw-semibold" style="font-size: 0.9rem;">1. <?= $isIhs ? 'Struktur Inverted H&S (Bahu Kiri, Kepala Terendah, Bahu Kanan)' : 'Tiga Lembah Teruji (3 Support Touches)' ?></span>
                        <span class="badge bg-success badge-readable flex-shrink-0">Lulus ✓</span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span class="text-dark fw-semibold" style="font-size: 0.9rem;">2. Volume Mengering di Lembah Akhir (Selling Exhaustion)</span>
                        <?php if ($volDryUp): ?>
                            <span class="badge bg-success badge-readable flex-shrink-0">Lulus ✓ (Tekanan Jual Habis)</span>
                        <?php else: ?>
                            <span class="badge bg-secondary badge-readable flex-shrink-0">Netral (Volume Normal)</span>
                        <?php endif; ?>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span class="text-dark fw-semibold" style="font-size: 0.9rem;">3. Konfirmasi Penembusan Neckline</span>
                        <?php if ($pattern['breakout']): ?>
                            <span class="badge bg-success badge-readable flex-shrink-0">Lulus ✓ (Breakout Sukses)</span>
                        <?php else: ?>
                            <span class="badge bg-warning text-dark badge-readable flex-shrink-0">Belum (Menunggu Penembusan)</span>
                        <?php endif; ?>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span class="text-dark fw-semibold" style="font-size: 0.9rem;">4. Proteksi False Breakout / RVOL Volume</span>
                        <?php if ($riskLevel === 'LOW'): ?>
                            <span class="badge bg-success badge-readable flex-shrink-0">Aman ✓ (Rendah Resiko)</span>
                        <?php elseif ($isBullTrap): ?>
                            <span class="badge bg-danger badge-readable flex-shrink-0">Waspada ⚠️ (Bull Trap)</span>
                        <?php else: ?>
                            <span class="badge bg-warning text-dark badge-readable flex-shrink-0">Perlu Hati-hati (<?= $riskLevel ?>)</span>
                        <?php endif; ?>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center border-bottom-0">
                        <span class="text-dark fw-semibold" style="font-size: 0.9rem;">5. Rasio Risk-to-Reward Layak (R:R &ge; 2.0x)</span>
                        <?php if ($bestRr >= 2.0): ?>
                            <span class="badge bg-success badge-readable app-num flex-shrink-0">Lulus ✓ (<?= number_format($bestRr, 1) ?> : 1)</span>
                        <?php else: ?>
                            <span class="badge bg-danger badge-readable app-num flex-shrink-0">Kurang (<?= number_format($bestRr, 1) ?> : 1)</span>
                        <?php endif; ?>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Kalkulator Manajemen Risiko & Ukuran Posisi (Multi-Target TP1/TP2/TP3) -->
        <?php
        $isBreakout = !empty($pattern['breakout']);
        $effectiveSl = ($isBreakout && $currentPrice > $stopLossTight) ? $stopLossTight : $stopLossSwing;
        $accountCapitalDefault = (int) round((float) ($pattern['position_sizing']['account_capital'] ?? 10000));
        ?>
        <div class="card shadow-sm border-0">
            <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0 fw-bold text-dark"><?= \app\helpers\SvgHelper::icon('calculator', ['class' => 'text-primary me-1']) ?> Kalkulator Ukuran Posisi &amp; Multi-Target TP</h5>
                <span class="badge bg-light text-dark border badge-readable">TP1 / TP2 / TP3</span>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="row app-grid-wide mb-3">
                    <div class="col-md-4 col-6">
                        <label class="form-label mb-2">Modal Trading ($)</label>
                        <input type="number" id="tb-calc-capital" class="form-control" value="<?= $accountCapitalDefault ?>" min="100" step="500">
                    </div>
                    <div class="col-md-4 col-6">
                        <label class="form-label mb-2">Toleransi Risiko (%)</label>
                        <input type="number" id="tb-calc-risk" class="form-control" value="1.5" min="0.1" max="5.0" step="0.1">
                    </div>
                    <div class="col-md-4 col-12">
                        <label class="form-label mb-2">Target Profit (TP)</label>
                        <select id="tb-calc-tp-select" class="form-select">
                            <option value="<?= $tp1 ?>">TP1: $<?= number_format($tp1, 2) ?> (+<?= number_format($profitTp1Pct, 1) ?>%)</option>
                            <option value="<?= $tp2 ?>" selected>TP2: $<?= number_format($tp2, 2) ?> (+<?= number_format($profitTp2Pct, 1) ?>%)</option>
                            <option value="<?= $tp3 ?>">TP3: $<?= number_format($tp3, 2) ?> (+<?= number_format($profitTp3Pct, 1) ?>%)</option>
                        </select>
                    </div>
                    <div class="col-md-6 col-6">
                        <label class="form-label mb-2">Harga Entry ($)</label>
                        <input type="number" id="tb-calc-entry" class="form-control" value="<?= $currentPrice ?>" step="0.01">
                    </div>
                    <div class="col-md-6 col-6">
                        <label class="form-label mb-2">Stop Loss ($)</label>
                        <input type="number" id="tb-calc-sl" class="form-control" value="<?= $effectiveSl ?>" step="0.01">
                    </div>
                </div>

                <div class="row app-grid-wide mt-2 pt-3 border-top">
                    <div class="col-lg-3 col-6">
                        <div class="app-stat-tile text-center">
                            <div class="app-label mb-2">MAKS RISIKO</div>
                            <div class="h4 mb-0 text-danger fw-bold app-num" id="tb-calc-max-risk">$150.00</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-6">
                        <div class="app-stat-tile text-center">
                            <div class="app-label mb-2">REKOMENDASI LEMBAR</div>
                            <div class="h4 mb-0 text-primary fw-bold app-num" id="tb-calc-shares">- shs</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-6">
                        <div class="app-stat-tile text-center">
                            <div class="app-label mb-2">TOTAL ALOKASI</div>
                            <div class="h4 mb-0 text-dark fw-bold app-num" id="tb-calc-alloc">$0</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-6">
                        <div class="app-stat-tile text-center">
                            <div class="app-label mb-2">POTENSI PROFIT (<span id="tb-calc-rr-lbl">R:R</span>)</div>
                            <div class="h4 mb-0 text-success fw-bold app-num" id="tb-calc-profit">+$0.00</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function recalcTb() {
        const cap = parseFloat(document.getElementById('tb-calc-capital').value) || 0;
        const riskPct = parseFloat(document.getElementById('tb-calc-risk').value) || 0;
        const curPrice = parseFloat(document.getElementById('tb-calc-entry').value) || 0;
        const slPrice = parseFloat(document.getElementById('tb-calc-sl').value) || 0;
        const tpPrice = parseFloat(document.getElementById('tb-calc-tp-select').value) || 0;

        const maxRiskDollar = cap * (riskPct / 100);
        document.getElementById('tb-calc-max-risk').textContent = '$' + maxRiskDollar.toFixed(2);

        const riskPerShare = Math.max(curPrice - slPrice, curPrice * 0.01);
        let shares = riskPerShare > 0 ? Math.floor(maxRiskDollar / riskPerShare) : 0;
        if (shares < 0) shares = 0;

        const maxAlloc = cap * 0.30;
        if (shares * curPrice > maxAlloc && curPrice > 0) {
            shares = Math.floor(maxAlloc / curPrice);
        }

        const totalAlloc = shares * curPrice;
        const profit = shares * Math.max(tpPrice - curPrice, 0);
        const rr = (curPrice - slPrice > 0 && tpPrice > curPrice) ? ((tpPrice - curPrice) / (curPrice - slPrice)) : 0;

        document.getElementById('tb-calc-shares').textContent = shares.toLocaleString() + ' shs';
        document.getElementById('tb-calc-alloc').textContent = '$' + totalAlloc.toLocaleString(undefined, {maximumFractionDigits: 0});
        document.getElementById('tb-calc-profit').textContent = '+$' + profit.toLocaleString(undefined, {maximumFractionDigits: 0});
        const rrLbl = document.getElementById('tb-calc-rr-lbl');
        if (rrLbl) rrLbl.textContent = '1:' + rr.toFixed(1);
    }
    ['tb-calc-capital', 'tb-calc-risk', 'tb-calc-tp-select', 'tb-calc-entry', 'tb-calc-sl'].forEach(function(id) {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', recalcTb);
            el.addEventListener('change', recalcTb);
        }
    });
    recalcTb();
});
</script>
