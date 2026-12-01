<?php

/** @var array $pattern */

use yii\bootstrap5\Html;

$src = $pattern['data_source'] ?? (($pattern['approximated'] ?? false) ? 'daily_fallback' : 'daily');
$tradeStatus = $pattern['trade_status'] ?? ($pattern['breakout'] ? 'buy_zone' : 'forming');
$currentPrice = (float) $pattern['current_price'];
$neckline = (float) $pattern['neckline'];
$targetPrice = (float) $pattern['target_price'];
$tp1 = (float) ($pattern['tp1_price'] ?? ($neckline + (($targetPrice - $neckline) * 0.5)));
$tp2 = (float) ($pattern['tp2_price'] ?? $targetPrice);
$tp3 = (float) ($pattern['tp3_price'] ?? ($neckline + (($targetPrice - $neckline) * 1.618)));
$stopLossTight = (float) ($pattern['stop_loss_tight'] ?? round($neckline * 0.98, 2));
$stopLossSwing = (float) ($pattern['stop_loss_swing'] ?? ($pattern['stop_loss'] ?? round((($pattern['low1_price'] + $pattern['low2_price']) / 2) * 0.98, 2)));
$distPct = (float) ($pattern['distance_neckline_pct'] ?? 0);
$bestRr = (float) ($pattern['best_rr'] ?? ($pattern['risk_reward'] ?? 0));
$rvol = (float) ($pattern['rvol'] ?? 1.0);
$breakoutRvol = (float) ($pattern['breakout_rvol'] ?? $rvol);
$volDryUp = !empty($pattern['volume_dry_up']);
$boVolConfirmed = !empty($pattern['breakout_volume_confirmed']);
$hasValidDowntrend = !empty($pattern['prior_downtrend']['valid']);
$isMidClean = $pattern['mid_pattern_clean'] ?? true;
$accountCapitalDefault = (int) round((float) ($pattern['position_sizing']['account_capital'] ?? 10000));

$isBreakout = !empty($pattern['breakout']);
$effectiveSl = ($isBreakout && $currentPrice > $stopLossTight) ? $stopLossTight : $stopLossSwing;
$profitTp1Pct = $currentPrice > 0 ? (($tp1 - $currentPrice) / $currentPrice) * 100 : 0;
$profitTp2Pct = $currentPrice > 0 ? (($tp2 - $currentPrice) / $currentPrice) * 100 : 0;
$lossTightPct = $currentPrice > 0 ? abs(($currentPrice - $stopLossTight) / $currentPrice) * 100 : 0;
$lossSwingPct = $currentPrice > 0 ? abs(($currentPrice - $stopLossSwing) / $currentPrice) * 100 : 0;
?>

<?php if ($src === 'daily_fallback'): ?>
<div class="alert alert-warning py-3 px-3 px-md-4 mb-4" style="font-size: 0.9rem;">
    <strong>⚠️ Mode Fallback:</strong> Data intraday belum tersedia untuk saham ini — memakai agregasi harian.
</div>
<?php endif; ?>

<!-- Bar Status Eksekusi -->
<div class="card mb-4 border-0 shadow-sm <?php
    if ($tradeStatus === 'buy_zone') echo 'bg-success text-white';
    elseif ($tradeStatus === 'retest') echo 'bg-info text-dark';
    elseif ($tradeStatus === 'early_setup') echo 'bg-primary text-white';
    elseif ($tradeStatus === 'extended') echo 'bg-warning text-dark';
    elseif ($tradeStatus === 'overextended') echo 'bg-danger text-white';
    elseif ($tradeStatus === 'approaching') echo 'bg-info text-white';
    else echo 'bg-secondary text-white';
?>">
    <div class="card-body p-3 p-md-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <span class="text-uppercase fw-bold d-block mb-1" style="font-size: 0.78rem; letter-spacing: 0.05rem;">Status Trading &amp; Eksekusi</span>
            <h4 class="mb-0 fw-bold">
                <?php if ($tradeStatus === 'buy_zone'): ?>
                    🎯 Golden Entry Zone (0% - +3.5% dari Neckline)
                <?php elseif ($tradeStatus === 'retest'): ?>
                    🔄 Retest Neckline (Peluang Beli Reversal Optimal)
                <?php elseif ($tradeStatus === 'early_setup'): ?>
                    ⚡ Early Entry Setup (Rejection Bullish di B2)
                <?php elseif ($tradeStatus === 'extended'): ?>
                    ⚠️ Harga Mulai Extended (+3.5% - +6.5%)
                <?php elseif ($tradeStatus === 'overextended'): ?>
                    ⛔ Overextended (&gt; +6.5%) — Jangan Kejar! Tunggu Pullback
                <?php elseif ($tradeStatus === 'approaching'): ?>
                    👀 Menjelang Breakout (Pantau Penembusan Neckline)
                <?php else: ?>
                    ⏳ Pola Sedang Terbentuk (Menunggu Breakout)
                <?php endif; ?>
            </h4>
        </div>
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <div class="text-center px-3 py-2 rounded" style="background-color: rgba(255, 255, 255, 0.22);">
                <span class="fs-4 fw-bold app-num"><?= $pattern['trade_score'] ?? ($pattern['confidence'] ?? 0) ?></span>
                <div style="font-size: 0.8rem; font-weight: 600;">Trade Score</div>
            </div>
            <div class="text-center px-3 py-2 rounded" style="background-color: rgba(255, 255, 255, 0.22);">
                <span class="fs-4 fw-bold app-num"><?= $pattern['pattern_score'] ?? ($pattern['confidence'] ?? 0) ?></span>
                <div style="font-size: 0.8rem; font-weight: 600;">Pattern Score</div>
            </div>
        </div>
    </div>
</div>

<div class="row app-grid-wide mb-4">
    <!-- Panel Kiri: Level Harga & Multi-Target -->
    <div class="col-lg-6">
        <div class="card shadow-sm h-100 border-0">
            <div class="card-header app-card-header">
                <h5 class="mb-0 fw-bold text-dark"><?= \app\helpers\SvgHelper::icon('layers-fill', ['class' => 'text-primary me-1']) ?> Struktur Harga &amp; Level Kunci</h5>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="table-responsive">
                    <table class="table table-borderless app-kv-table align-middle mb-0">
                        <tbody>
                            <tr class="border-bottom">
                                <td>Bentuk Pola (Geometry)</td>
                                <td class="text-end fw-bold">
                                    <?php if (($pattern['pattern_type'] ?? '') === 'Higher Low'): ?>
                                        <span class="badge bg-success badge-readable">Higher Low 🚀 (Bullish)</span>
                                    <?php elseif (($pattern['pattern_type'] ?? '') === 'Lower Low'): ?>
                                        <span class="badge bg-secondary badge-readable">Lower Low (Shakeout)</span>
                                    <?php else: ?>
                                        <span class="badge bg-primary badge-readable">Twin Low (Support Datar)</span>
                                    <?php endif; ?>
                                    <div class="app-micro-note fw-normal mt-2 app-num"><?= $pattern['pattern_span'] ?? 0 ?> candle jarak L1-L2</div>
                                </td>
                            </tr>
                            <?php if (isset($pattern['entries'])): ?>
                            <tr class="border-bottom">
                                <td colspan="2" class="px-0 py-3">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                                        <span class="fw-bold text-dark" style="font-size: 0.92rem;">🎯 3 Skenario Eksekusi Entri:</span>
                                        <span class="badge bg-light text-dark border badge-readable">Pilih Sesuai Karakteristik</span>
                                    </div>
                                    <div class="row app-grid-wide">
                                        <div class="col-sm-4 col-12">
                                            <div class="app-stat-tile app-num" style="font-size: 0.86rem;">
                                                <strong class="d-block text-dark mb-2">1. Early (B2):</strong>
                                                <div>Buy: <strong>$<?= number_format($pattern['entries']['early']['entry'], 2) ?></strong></div>
                                                <div>SL: <span class="text-danger fw-semibold">$<?= number_format($pattern['entries']['early']['sl'], 2) ?></span></div>
                                                <div>R/R: <span class="text-success fw-bold"><?= $pattern['entries']['early']['rr'] ?>x</span></div>
                                            </div>
                                        </div>
                                        <div class="col-sm-4 col-12">
                                            <div class="app-stat-tile app-stat-tile-active app-num" style="font-size: 0.86rem;">
                                                <strong class="d-block text-primary mb-2">2. Breakout:</strong>
                                                <div>Buy: <strong>$<?= number_format($pattern['entries']['breakout']['entry'], 2) ?></strong></div>
                                                <div>SL: <span class="text-danger fw-semibold">$<?= number_format($pattern['entries']['breakout']['sl'], 2) ?></span></div>
                                                <div>R/R: <span class="text-success fw-bold"><?= $pattern['entries']['breakout']['rr'] ?>x</span></div>
                                            </div>
                                        </div>
                                        <div class="col-sm-4 col-12">
                                            <div class="app-stat-tile app-num" style="font-size: 0.86rem;">
                                                <strong class="d-block text-dark mb-2">3. Retest:</strong>
                                                <div>Buy: <strong>$<?= number_format($pattern['entries']['retest']['entry'], 2) ?></strong></div>
                                                <div>SL: <span class="text-danger fw-semibold">$<?= number_format($pattern['entries']['retest']['sl'], 2) ?></span></div>
                                                <div>R/R: <span class="text-success fw-bold"><?= $pattern['entries']['retest']['rr'] ?>x</span></div>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <?php endif; ?>
                            <tr class="border-bottom">
                                <td>Support Low 1 &amp; Low 2</td>
                                <td class="text-end app-num">
                                    <div><strong class="text-dark">$<?= number_format($pattern['low1_price'], 2) ?></strong> <span class="app-micro-note">(<?= substr((string)$pattern['low1_date'], 0, 10) ?>)</span></div>
                                    <div class="mt-1"><strong class="text-dark">$<?= number_format($pattern['low2_price'], 2) ?></strong> <span class="app-micro-note">(<?= substr((string)$pattern['low2_date'], 0, 10) ?>)</span></div>
                                </td>
                            </tr>
                            <tr class="border-bottom table-light">
                                <td class="fw-bold text-dark">Neckline (Titik Konfirmasi)</td>
                                <td class="text-end fw-bold fs-6 text-dark app-num">
                                    $<?= number_format($neckline, 2) ?>
                                    <div class="app-micro-note fw-normal mt-1">Zona Beli: $<?= number_format($pattern['entry_zone_min'] ?? $neckline, 2) ?> &ndash; $<?= number_format($pattern['entry_zone_max'] ?? ($neckline * 1.025), 2) ?></div>
                                </td>
                            </tr>
                            <tr class="border-bottom table-primary">
                                <td class="fw-bold text-dark">Harga Saat Ini</td>
                                <td class="text-end fw-bold fs-5 text-primary app-num">
                                    $<?= number_format($currentPrice, 2) ?>
                                    <span class="badge <?= $distPct >= 0 ? 'bg-success' : 'bg-secondary' ?> badge-readable ms-2">
                                        <?= ($distPct >= 0 ? '+' : '') . number_format($distPct, 1) ?>% dari Neckline
                                    </span>
                                </td>
                            </tr>
                            <?php
                            $tpCalibrated = !empty($pattern['tp_calibrated']);
                            $tpSourceLabel = $pattern['tp_source'] ?? null;
                            ?>
                            <tr class="border-bottom table-success bg-opacity-25">
                                <td>
                                    <strong class="text-success">Target 1 (<?= $tpCalibrated ? 'TP1 Kalibrasi P35' : 'TP1 Konservatif 50%' ?>)</strong>
                                    <div class="app-micro-note mt-1"><?= !empty($tpSourceLabel) ? Html::encode($tpSourceLabel) : 'Titik kunci amankan 50% profit & BEP' ?></div>
                                </td>
                                <td class="text-end app-num">
                                    <strong class="text-success fs-5">$<?= number_format($tp1, 2) ?></strong>
                                    <span class="badge bg-success text-white fw-bold ms-2 badge-readable">+<?= number_format($profitTp1Pct, 1) ?>%</span>
                                </td>
                            </tr>
                            <tr class="border-bottom table-success bg-opacity-10">
                                <td>
                                    <strong class="text-success">Target 2 (<?= $tpCalibrated ? 'TP2 Kalibrasi P60' : 'TP2 Standar 100%' ?>)</strong>
                                    <div class="app-micro-note mt-1"><?= $tpCalibrated ? 'Kalibrasi Learning + MFE Historis' : 'Full Measured Move (Neckline + Tinggi W)' ?></div>
                                </td>
                                <td class="text-end app-num">
                                    <strong class="text-success fs-6">$<?= number_format($tp2, 2) ?></strong>
                                    <span class="badge bg-primary-subtle text-primary border border-primary ms-2 badge-readable">+<?= number_format($profitTp2Pct, 1) ?>%</span>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td>
                                    <strong class="text-dark">Target 3 (<?= $tpCalibrated ? 'TP3 Kalibrasi P80' : 'TP3 Runner 161.8%' ?>)</strong>
                                    <div class="app-micro-note mt-1"><?= $tpCalibrated ? 'Extended Runner Berbasis MFE P80' : 'Fibonacci Extension untuk tren kuat' ?></div>
                                </td>
                                <td class="text-end app-num">
                                    <strong class="text-dark fs-6">$<?= number_format($tp3, 2) ?></strong>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning ms-2 badge-readable">+<?= number_format($currentPrice > 0 ? (($tp3 - $currentPrice) / $currentPrice * 100) : 0, 1) ?>%</span>
                                </td>
                            </tr>
                            <tr class="border-bottom table-danger bg-opacity-25">
                                <td>
                                    <strong class="text-danger">Stop Loss Ketat (Tight SL)</strong>
                                    <div class="app-micro-note mt-1">2% di bawah Neckline (Batal bila Fakeout)</div>
                                </td>
                                <td class="text-end app-num">
                                    <strong class="text-danger fs-5">$<?= number_format($stopLossTight, 2) ?></strong>
                                    <span class="badge bg-danger-subtle text-danger border border-danger ms-2 badge-readable">-<?= number_format($lossTightPct, 1) ?>%</span>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td>
                                    <strong class="text-danger">Stop Loss Swing (Wide SL)</strong>
                                    <div class="app-micro-note mt-1">2% di bawah Support Lows</div>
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
                                    <div class="app-micro-note fw-normal mt-1">(<?= ($isBreakout && $currentPrice > $stopLossTight) ? 'Berdasarkan Tight SL ke TP2' : 'Berdasarkan Swing SL ke TP2' ?>)</div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Panel Kanan: Rencana Aksi, 5-Point Checklist & Kalkulator Lot -->
    <div class="col-lg-6">
        <!-- Rencana Aksi Langsung -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header app-card-header">
                <h5 class="mb-0 fw-bold text-dark"><?= \app\helpers\SvgHelper::icon('compass-fill', ['class' => 'text-success me-1']) ?> Rencana Eksekusi Trading</h5>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="alert <?= in_array($tradeStatus, ['buy_zone', 'retest', 'early_setup'], true) ? 'alert-success' : ($tradeStatus === 'overextended' ? 'alert-danger' : 'alert-warning') ?> py-3 px-3 mb-4">
                    <strong class="d-block mb-1" style="font-size: 0.92rem;"><?= \app\helpers\SvgHelper::icon('arrow-right-circle-fill', ['class' => 'me-1']) ?> Instruksi Eksekusi:</strong>
                    <div style="font-size: 0.9rem; line-height: 1.55; color: #1e293b;">
                        <?php if ($tradeStatus === 'buy_zone'): ?>
                            Saham berada di <strong>Golden Buy Zone</strong>. Anda dapat mengambil posisi beli saat ini di harga $<?= number_format($currentPrice, 2) ?> dengan target TP1 $<?= number_format($tp1, 2) ?> dan Stop Loss ketat di $<?= number_format($stopLossTight, 2) ?>.
                        <?php elseif ($tradeStatus === 'retest'): ?>
                            Harga sedang melakukan <strong>Pullback / Retest</strong> di area Neckline. Ini merupakan titik entri berprobabilitas tinggi dengan rasio R:R optimal.
                        <?php elseif ($tradeStatus === 'early_setup'): ?>
                            Saham menunjukkan <strong>Early Rebound</strong> di Lembah 2 ($<?= number_format($pattern['low2_price'] ?? $currentPrice, 2) ?>) dengan tekanan jual mengering. Opsi beli agresif dengan target awal Neckline $<?= number_format($neckline, 2) ?> dan Swing SL ketat di $<?= number_format($stopLossSwing, 2) ?>.
                        <?php elseif ($tradeStatus === 'extended'): ?>
                            Harga sudah mulai menjauh <strong>(+<?= number_format($distPct, 1) ?>% di atas Neckline)</strong>. Disarankan tahan untuk tidak mengejar di pucuk; tunggu koreksi ke area retest Neckline ($<?= number_format($neckline, 2) ?>).
                        <?php elseif ($tradeStatus === 'overextended'): ?>
                            <strong>JANGAN BELI SEKARANG!</strong> Harga sudah naik lebih dari 6.5% dari titik breakout. Pasang alert atau limit order di area retest neckline ($<?= number_format($neckline, 2) ?>).
                        <?php elseif ($tradeStatus === 'approaching'): ?>
                            Harga sedang mendekati Neckline ($<?= number_format($neckline, 2) ?>). Anda dapat memasang <strong>Buy Stop Order</strong> di $<?= number_format($neckline * 1.005, 2) ?> untuk otomatis membeli begitu breakout terkonfirmasi.
                        <?php else: ?>
                            Pola masih dalam tahap pembentukan. Tunggu hingga harga mampu menembus dan bertahan di atas Neckline $<?= number_format($neckline, 2) ?>.
                        <?php endif; ?>
                    </div>
                </div>

                <!-- 5-Point Quality Checklist -->
                <h6 class="fw-bold text-dark mb-2" style="font-size: 0.95rem;">5-Point Trading Checklist:</h6>
                <ul class="list-group list-group-flush app-checklist mb-0">
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span class="text-dark fw-semibold" style="font-size: 0.9rem;">1. Bentuk Pola W Valid &amp; Didahului Downtrend</span>
                        <?php if ($hasValidDowntrend && $isMidClean): ?>
                            <span class="badge bg-success badge-readable app-num flex-shrink-0">Lulus ✓ (Drop <?= number_format((float)($pattern['prior_downtrend']['drop_pct'] ?? 0), 1) ?>%)</span>
                        <?php else: ?>
                            <span class="badge bg-warning text-dark badge-readable flex-shrink-0">Lemah ⚠️</span>
                        <?php endif; ?>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span class="text-dark fw-semibold" style="font-size: 0.9rem;">2. Volume Low 2 Mengering (Supply Dry-up)</span>
                        <?php if ($volDryUp): ?>
                            <span class="badge bg-success badge-readable flex-shrink-0">Lulus ✓ (Tekanan Jual Habis)</span>
                        <?php else: ?>
                            <span class="badge bg-secondary badge-readable flex-shrink-0">Netral (Vol Normal)</span>
                        <?php endif; ?>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span class="text-dark fw-semibold" style="font-size: 0.9rem;">3. Konfirmasi Penembusan Neckline</span>
                        <?php if ($pattern['breakout']): ?>
                            <span class="badge bg-success badge-readable flex-shrink-0">Lulus ✓ (Breakout Sukses)</span>
                        <?php else: ?>
                            <span class="badge bg-warning text-dark badge-readable flex-shrink-0">Belum (Menunggu Breakout)</span>
                        <?php endif; ?>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span class="text-dark fw-semibold" style="font-size: 0.9rem;">4. Lonjakan Volume Breakout (RVOL &ge; 1.3x)</span>
                        <?php if (!$isBreakout && $tradeStatus !== 'retest'): ?>
                            <span class="badge bg-secondary badge-readable app-num flex-shrink-0">Menunggu (RVOL <?= number_format($rvol, 1) ?>x)</span>
                        <?php elseif ($boVolConfirmed): ?>
                            <span class="badge bg-success badge-readable app-num flex-shrink-0">Lulus ✓ (RVOL <?= number_format($breakoutRvol, 1) ?>x)</span>
                        <?php else: ?>
                            <span class="badge bg-warning text-dark badge-readable app-num flex-shrink-0">Rendah (RVOL <?= number_format($breakoutRvol, 1) ?>x)</span>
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
        <div class="card shadow-sm border-0">
            <div class="card-header app-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0 fw-bold text-dark"><?= \app\helpers\SvgHelper::icon('calculator', ['class' => 'text-primary me-1']) ?> Kalkulator Ukuran Posisi &amp; Multi-Target TP</h5>
                <span class="badge bg-light text-dark border badge-readable">TP1 / TP2 / TP3</span>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="row app-grid-wide mb-3">
                    <div class="col-md-4 col-6">
                        <label class="form-label mb-2">Total Modal ($)</label>
                        <input type="number" id="calc-capital" class="form-control" value="<?= $accountCapitalDefault ?>" min="100" step="500">
                    </div>
                    <div class="col-md-4 col-6">
                        <label class="form-label mb-2">Risiko / Trade (%)</label>
                        <input type="number" id="calc-risk-pct" class="form-control" value="1.0" min="0.1" max="5.0" step="0.1">
                    </div>
                    <div class="col-md-4 col-12">
                        <label class="form-label mb-2">Target Profit (TP)</label>
                        <select id="calc-tp-select" class="form-select">
                            <option value="<?= $tp1 ?>">TP1: $<?= number_format($tp1, 2) ?> (+<?= number_format($profitTp1Pct, 1) ?>%)</option>
                            <option value="<?= $tp2 ?>" selected>TP2: $<?= number_format($tp2, 2) ?> (+<?= number_format($profitTp2Pct, 1) ?>%)</option>
                            <option value="<?= $tp3 ?>">TP3: $<?= number_format($tp3, 2) ?> (+<?= number_format($currentPrice > 0 ? (($tp3 - $currentPrice) / $currentPrice * 100) : 0, 1) ?>%)</option>
                        </select>
                    </div>
                    <div class="col-md-6 col-6">
                        <label class="form-label mb-2">Harga Entry ($)</label>
                        <input type="number" id="calc-entry" class="form-control" value="<?= $currentPrice ?>" step="0.01">
                    </div>
                    <div class="col-md-6 col-6">
                        <label class="form-label mb-2">Stop Loss ($)</label>
                        <input type="number" id="calc-sl" class="form-control" value="<?= $effectiveSl ?>" step="0.01">
                    </div>
                </div>

                <div class="row app-grid-wide mt-2 pt-3 border-top">
                    <div class="col-lg-3 col-6">
                        <div class="app-stat-tile text-center">
                            <div class="app-label mb-2">NOMINAL RISIKO</div>
                            <div class="h4 mb-0 text-danger fw-bold app-num" id="res-risk-amt">$100</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-6">
                        <div class="app-stat-tile text-center">
                            <div class="app-label mb-2">JML LEMBAR SAHAM</div>
                            <div class="h4 mb-0 text-primary fw-bold app-num" id="res-shares">0 shs</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-6">
                        <div class="app-stat-tile text-center">
                            <div class="app-label mb-2">TOTAL ALOKASI</div>
                            <div class="h4 mb-0 text-dark fw-bold app-num" id="res-alloc">$0</div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-6">
                        <div class="app-stat-tile text-center">
                            <div class="app-label mb-2">POTENSI PROFIT (<span id="res-rr-lbl">R:R</span>)</div>
                            <div class="h4 mb-0 text-success fw-bold app-num" id="res-profit">$0</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    function recalc() {
        var cap = parseFloat(document.getElementById('calc-capital').value) || 0;
        var rPct = parseFloat(document.getElementById('calc-risk-pct').value) || 0;
        var currPrice = parseFloat(document.getElementById('calc-entry').value) || 0;
        var sl = parseFloat(document.getElementById('calc-sl').value) || 0;
        var tp = parseFloat(document.getElementById('calc-tp-select').value) || 0;

        var maxRiskDollar = cap * (rPct / 100);
        var riskPerShare = Math.max(currPrice - sl, currPrice * 0.01);
        var shares = riskPerShare > 0 ? Math.floor(maxRiskDollar / riskPerShare) : 0;
        if (shares < 0) shares = 0;

        // Batasi alokasi modal maksimal 30% per transaksi untuk diversifikasi sehat
        var maxAlloc = cap * 0.30;
        if (shares * currPrice > maxAlloc && currPrice > 0) {
            shares = Math.floor(maxAlloc / currPrice);
        }

        var totalAlloc = shares * currPrice;
        var potentialProfit = shares * Math.max(tp - currPrice, 0);
        var rr = (currPrice - sl > 0 && tp > currPrice) ? ((tp - currPrice) / (currPrice - sl)) : 0;

        document.getElementById('res-risk-amt').innerText = '$' + maxRiskDollar.toFixed(0);
        document.getElementById('res-shares').innerText = shares.toLocaleString() + ' shs';
        document.getElementById('res-alloc').innerText = '$' + totalAlloc.toLocaleString(undefined, {maximumFractionDigits: 0});
        document.getElementById('res-profit').innerText = '+$' + potentialProfit.toLocaleString(undefined, {maximumFractionDigits: 0});
        var rrLbl = document.getElementById('res-rr-lbl');
        if (rrLbl) rrLbl.innerText = '1:' + rr.toFixed(1);
    }

    ['calc-capital', 'calc-risk-pct', 'calc-tp-select', 'calc-entry', 'calc-sl'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', recalc);
            el.addEventListener('change', recalc);
        }
    });
    recalc();
})();
</script>
