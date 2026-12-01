<?php

declare(strict_types=1);

/** @var array $pattern */

use yii\bootstrap5\Html;

$actionBadge = $pattern['action_badge'] ?? 'bg-secondary';
$actionLabel = $pattern['action_label'] ?? 'WAITING';
$curPrice = (float) ($pattern['current_price'] ?? 0);
$tp1 = (float) ($pattern['tp1_price'] ?? $pattern['target_price'] ?? 0);
$tp2 = (float) ($pattern['tp2_price'] ?? 0);
$tp3 = (float) ($pattern['tp3_price'] ?? 0);
$slTight = (float) ($pattern['sl_tight'] ?? 0);
$slSwing = (float) ($pattern['sl_price'] ?? 0);
$riskReward = $pattern['risk_reward'] ?? null;
$curRsi = (float) ($pattern['current_rsi'] ?? 50);
$prevRsi = (float) ($pattern['prev_rsi'] ?? 50);
$ma50 = $pattern['ma50'] ?? null;
$isAboveMa50 = !empty($pattern['is_above_ma50']);
$ema20 = $pattern['ema20'] ?? null;
$isAboveEma20 = !empty($pattern['is_above_ema20']);
$isBuy = in_array($pattern['action'] ?? '', ['BUY_NOW', 'BUY_PULLBACK', 'MOMENTUM_BUY'], true);
$isSell = in_array($pattern['action'] ?? '', ['SELL_NOW', 'TAKE_PROFIT'], true);
$tp1Pct = (float) ($pattern['tp1_pct'] ?? ($curPrice > 0 ? round((($tp1 - $curPrice) / $curPrice) * 100, 2) : 0));
$tp2Pct = (float) ($pattern['tp2_pct'] ?? ($curPrice > 0 ? round((($tp2 - $curPrice) / $curPrice) * 100, 2) : 0));
$tp3Pct = (float) ($pattern['tp3_pct'] ?? ($curPrice > 0 ? round((($tp3 - $curPrice) / $curPrice) * 100, 2) : 0));
$slPct = (float) ($pattern['potential_risk'] ?? ($curPrice > 0 ? round((($curPrice - $slSwing) / $curPrice) * 100, 2) : 0));
$slTightPct = $curPrice > 0 ? round((($curPrice - $slTight) / $curPrice) * 100, 2) : 0;
?>

<div class="row rsi-grid-wide mb-4">
    <!-- Kolom Kiri: Status & Rekomendasi Sinyal RSI & Multi-Strategi -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header rsi-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0 fw-bold text-dark">
                    <?= \app\helpers\SvgHelper::icon('speedometer2', ['class' => 'text-primary me-1']) ?> Rekomendasi Eksekusi &amp; Level Kunci
                </h5>
                <span class="badge <?= $actionBadge ?> px-3 py-2 fs-6">
                    <?= Html::encode($actionLabel) ?>
                </span>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="alert <?= $isBuy ? 'alert-success' : ($isSell ? 'alert-danger' : 'alert-light border') ?> py-3 px-3 mb-4">
                    <strong class="d-block mb-1" style="font-size: 0.92rem;">
                        <?= $isBuy
                            ? \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'text-success me-1'])
                            : ($isSell
                                ? \app\helpers\SvgHelper::icon('exclamation-triangle-fill', ['class' => 'text-danger me-1'])
                                : \app\helpers\SvgHelper::icon('info-circle', ['class' => 'text-primary me-1'])) ?>
                        Analisa Logika:
                    </strong>
                    <span style="font-size: 0.9rem; line-height: 1.55; color: #1e293b;">
                        <?= Html::encode($pattern['signal_reason'] ?? 'Menunggu formasi konfirmasi RSI.') ?>
                    </span>
                </div>

                <div class="table-responsive">
                    <table class="table table-borderless rsi-kv-table align-middle mb-0">
                        <tbody>
                            <?php if (!empty($pattern['is_quick_rebound'])): ?>
                                <tr class="table-warning border-bottom">
                                    <td class="fw-bold text-dark">
                                        <?= \app\helpers\SvgHelper::icon('lightning-charge-fill', ['class' => 'text-warning me-1']) ?> Quick +3% Setup (1H)
                                    </td>
                                    <td class="text-end rsi-num">
                                        <span class="badge bg-warning text-dark fw-bold badge-readable">
                                            REBOUND CANDIDATE (Skor: <?= $pattern['quick_rebound_score'] ?? 0 ?>%)
                                        </span>
                                        <div class="rsi-micro-note mt-2">
                                            Quick Target: <strong class="text-dark">$<?= number_format((float)($pattern['quick_target_price'] ?? 0), 2) ?></strong> (+3.0%)
                                            <span class="mx-1">&bull;</span>
                                            Cut Loss: <strong class="text-dark">$<?= number_format((float)($pattern['quick_tight_sl'] ?? 0), 2) ?></strong> (-1.2%)
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                            <tr class="border-bottom">
                                <td><?= \app\helpers\SvgHelper::icon('star-fill', ['class' => 'text-warning me-1']) ?> Confidence Score</td>
                                <td class="text-end fw-bold fs-5 text-dark rsi-num"><?= $pattern['confidence'] ?? 50 ?>%</td>
                            </tr>
                            <tr class="border-bottom table-light">
                                <td class="fw-bold text-dark"><?= \app\helpers\SvgHelper::icon('activity', ['class' => 'text-primary me-1']) ?> Current RSI (<?= (int) ($pattern['rsi_period'] ?? 14) ?>)</td>
                                <td class="text-end fw-bold rsi-num <?= $curRsi <= 35 ? 'text-success' : ($curRsi >= 65 ? 'text-danger' : 'text-primary') ?>">
                                    <span class="fs-5"><?= number_format($curRsi, 1) ?></span>
                                    <span class="rsi-micro-note fw-normal d-inline-block ms-2">(Kemarin: <?= number_format($prevRsi, 1) ?>)</span>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td><?= \app\helpers\SvgHelper::icon('compass', ['class' => 'text-info me-1']) ?> Filter Tren (EMA20 / MA50)</td>
                                <td class="text-end">
                                    <div class="d-inline-flex flex-wrap gap-2 justify-content-end">
                                        <?php if ($ema20 !== null): ?>
                                            <?php if ($isAboveEma20): ?>
                                                <span class="badge bg-success-subtle text-success border border-success badge-readable rsi-num" title="Harga di atas EMA20">
                                                    EMA20: $<?= number_format((float)$ema20, 2) ?> ▲
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary border badge-readable rsi-num" title="Harga di bawah EMA20">
                                                    EMA20: $<?= number_format((float)$ema20, 2) ?> ▼
                                                </span>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <?php if ($ma50 !== null): ?>
                                            <?php if ($isAboveMa50): ?>
                                                <span class="badge bg-success-subtle text-success border border-success badge-readable rsi-num" title="Harga di atas MA50">
                                                    MA50: $<?= number_format((float)$ma50, 2) ?> ▲
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary border badge-readable rsi-num" title="Harga di bawah MA50">
                                                    MA50: $<?= number_format((float)$ma50, 2) ?> ▼
                                                </span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td><?= \app\helpers\SvgHelper::icon('bar-chart-fill', ['class' => 'text-primary me-1']) ?> Konfirmasi Volume (RVOL)</td>
                                <td class="text-end rsi-num">
                                    <?php $rvolVal = (float)($pattern['rvol'] ?? 1.0); ?>
                                    <?php if (!empty($pattern['volume_spike'])): ?>
                                        <span class="badge bg-info text-dark badge-readable" title="Lonjakan Volume &gt;= 1.5x SMA20">
                                            <?= \app\helpers\SvgHelper::icon('lightning-fill') ?> RVOL <?= number_format($rvolVal, 2) ?>x (Surge)
                                        </span>
                                    <?php elseif (!empty($pattern['volume_supportive'])): ?>
                                        <span class="badge bg-success-subtle text-success border border-success badge-readable">
                                            <?= \app\helpers\SvgHelper::icon('check-lg') ?> RVOL <?= number_format($rvolVal, 2) ?>x (Mendukung)
                                        </span>
                                    <?php else: ?>
                                        <span class="rsi-micro-note fw-semibold">RVOL <?= number_format($rvolVal, 2) ?>x (Normal)</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td><?= \app\helpers\SvgHelper::icon('reception-4', ['class' => 'text-purple me-1']) ?> Pola Candlestick</td>
                                <td class="text-end">
                                    <?php if (!empty($pattern['candle_pattern'])): ?>
                                        <span class="badge badge-readable <?= ($pattern['candle_signal'] ?? '') === 'BULLISH' ? 'bg-success text-white' : 'bg-danger text-white' ?>">
                                            <?= Html::encode($pattern['candle_pattern']) ?> (<?= Html::encode($pattern['candle_signal'] ?? '') ?>)
                                        </span>
                                    <?php else: ?>
                                        <span class="rsi-micro-note fw-semibold">Konsolidasi Standar</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td><?= \app\helpers\SvgHelper::icon('bullseye', ['class' => 'text-warning me-1']) ?> Fibonacci Retracement</td>
                                <td class="text-end rsi-num">
                                    <?php if (!empty($pattern['is_golden_pocket'])): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning badge-readable">
                                            <?= \app\helpers\SvgHelper::icon('star-fill') ?> Golden Pocket 50%–61.8% ($<?= number_format((float)($pattern['fib618'] ?? 0), 2) ?> – $<?= number_format((float)($pattern['fib50'] ?? 0), 2) ?>)
                                        </span>
                                    <?php else: ?>
                                        <span class="rsi-micro-note fw-semibold">Swing: $<?= number_format((float)($pattern['swing_low'] ?? 0), 2) ?> – $<?= number_format((float)($pattern['swing_high'] ?? 0), 2) ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td><?= \app\helpers\SvgHelper::icon('gem', ['class' => 'text-primary me-1']) ?> Status Divergence</td>
                                <td class="text-end">
                                    <?php if (!empty($pattern['divergence'])): ?>
                                        <?php
                                        $divObj = is_array($pattern['divergence']) ? $pattern['divergence'] : (is_array($pattern['divergence_details'] ?? null) ? $pattern['divergence_details'] : []);
                                        $divBars = (int)($divObj['bars_ago'] ?? 0);
                                        $divFresh = !empty($divObj['is_fresh']) || $divBars <= 5;
                                        $low1Rsi = $divObj['low1']['rsi'] ?? ($pattern['rsi1_value'] ?? null);
                                        $low2Rsi = $divObj['low2']['rsi'] ?? ($pattern['rsi2_value'] ?? null);
                                        ?>
                                        <span class="badge badge-readable <?= $divFresh ? 'bg-success text-white' : 'bg-primary text-white' ?>">
                                            <?= \app\helpers\SvgHelper::icon('check-lg') ?> BULLISH DIVERGENCE (<?= $divFresh ? 'FRESH SETUP' : 'IN PROGRESS' ?>)
                                        </span>
                                        <span class="rsi-micro-note d-block mt-2">
                                            Pivot Low 2 terbentuk <?= $divBars ?> bar lalu <?= ($low1Rsi !== null && $low2Rsi !== null) ? "(RSI: {$low1Rsi} → {$low2Rsi})" : '' ?>
                                        </span>
                                    <?php elseif (!empty($pattern['bearish_divergence'])): ?>
                                        <?php
                                        $bearObj = is_array($pattern['bearish_divergence']) ? $pattern['bearish_divergence'] : (is_array($pattern['divergence_details'] ?? null) ? $pattern['divergence_details'] : []);
                                        $bearBars = (int)($bearObj['bars_ago'] ?? 0);
                                        $bearFresh = !empty($bearObj['is_fresh']) || $bearBars <= 5;
                                        $high1Rsi = $bearObj['high1']['rsi'] ?? null;
                                        $high2Rsi = $bearObj['high2']['rsi'] ?? null;
                                        ?>
                                        <span class="badge badge-readable <?= $bearFresh ? 'bg-danger text-white' : 'bg-warning text-dark' ?>">
                                            <?= \app\helpers\SvgHelper::icon('exclamation-triangle') ?> BEARISH DIVERGENCE (<?= $bearFresh ? 'ACTIVE REVERSAL' : 'IN PROGRESS' ?>)
                                        </span>
                                        <span class="rsi-micro-note d-block mt-2">
                                            Pivot High 2 terbentuk <?= $bearBars ?> bar lalu <?= ($high1Rsi !== null && $high2Rsi !== null) ? "(RSI: {$high1Rsi} → {$high2Rsi})" : '' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-dark border badge-readable">Tidak Ada Divergensi</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td><?= \app\helpers\SvgHelper::icon('lightning-charge', ['class' => 'text-secondary me-1']) ?> Status Shakeout Low</td>
                                <td class="text-end">
                                    <?php if (!empty($pattern['is_shakeout_low']) || ($pattern['signal_type'] ?? '') === 'BUY_SHAKEOUT_LOW'): ?>
                                        <span class="badge bg-secondary text-white badge-readable"><?= \app\helpers\SvgHelper::icon('lightning-charge') ?> Shakeout Low Terdeteksi (-<?= number_format((float)($pattern['shakeout_pct'] ?? 0), 1) ?>%)</span>
                                        <span class="rsi-micro-note d-block mt-2">Undercut support Low 1 sebelum memantul kembali (Liquidity Sweep)</span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-dark border badge-readable">Normal / Tidak Ada Shakeout</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td><?= \app\helpers\SvgHelper::icon('shield-x', ['class' => 'text-danger me-1']) ?> Batas Cut Loss (SL)</td>
                                <td class="text-end rsi-num">
                                    <span class="text-danger fw-bold fs-5">$<?= number_format($slSwing, 2) ?></span>
                                    <span class="badge bg-danger-subtle text-danger border border-danger ms-2 badge-readable">-<?= number_format($slPct, 2) ?>%</span>
                                    <span class="rsi-micro-note d-block mt-1">Tight SL: $<?= number_format($slTight, 2) ?> (-<?= number_format($slTightPct, 2) ?>%)</span>
                                </td>
                            </tr>
                            <?php
                            $tpCalibrated = !empty($pattern['tp_calibrated']);
                            $tpSourceLabel = $pattern['tp_source'] ?? null;
                            ?>
                            <tr class="table-success bg-opacity-25 border-bottom">
                                <td class="fw-bold text-success">
                                    <?= \app\helpers\SvgHelper::icon('bullseye', ['class' => 'me-1']) ?>
                                    Target Profit 1 (<?= $tpCalibrated ? 'TP1 Kalibrasi P35' : 'TP1 Konservatif' ?>)
                                </td>
                                <td class="text-end rsi-num">
                                    <span class="fw-bold text-success fs-5">$<?= number_format($tp1, 2) ?></span>
                                    <span class="badge bg-success text-white fw-bold ms-2 badge-readable">+<?= number_format($tp1Pct, 2) ?>%</span>
                                    <?php if ($riskReward !== null): ?>
                                        <span class="rsi-micro-note d-block mt-1">
                                            Risk/Reward 1:<?= number_format((float) $riskReward, 1) ?>
                                            <?php if (!empty($tpSourceLabel)): ?>
                                                &bull; <span class="<?= $tpCalibrated ? 'text-success fw-semibold' : '' ?>"><?= Html::encode($tpSourceLabel) ?></span>
                                            <?php else: ?>
                                                (Swing High / Min 1.5R – 1.8R)
                                            <?php endif; ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr class="border-bottom">
                                <td>
                                    <?= \app\helpers\SvgHelper::icon('graph-up-arrow', ['class' => 'text-primary me-1']) ?>
                                    Target Profit 2 (<?= $tpCalibrated ? 'TP2 Kalibrasi P60' : 'TP2 Fibonacci Ext 1.272' ?>)
                                </td>
                                <td class="text-end rsi-num">
                                    <span class="fw-bold text-primary fs-6">$<?= number_format($tp2, 2) ?></span>
                                    <span class="badge bg-primary-subtle text-primary border border-primary ms-2 badge-readable">+<?= number_format($tp2Pct, 2) ?>%</span>
                                    <span class="rsi-micro-note d-block mt-1">
                                        <?= !empty($tpSourceLabel) ? Html::encode($tpSourceLabel) : 'Extended 2.8R Target' ?>
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <td>
                                    <?= \app\helpers\SvgHelper::icon('trophy', ['class' => 'text-warning me-1']) ?>
                                    Target Profit 3 (<?= $tpCalibrated ? 'TP3 Kalibrasi P80' : 'TP3 Golden Ext 1.618' ?>)
                                </td>
                                <td class="text-end rsi-num">
                                    <span class="fw-bold text-dark fs-6">$<?= number_format($tp3, 2) ?></span>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning ms-2 badge-readable">+<?= number_format($tp3Pct, 2) ?>%</span>
                                    <span class="rsi-micro-note d-block mt-1">
                                        <?= !empty($tpSourceLabel) ? Html::encode($tpSourceLabel) : 'Extended 4.0R Trend Rider' ?>
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Kolom Kanan: 6-Point Multi-Strategy Trading Checklist -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header rsi-card-header">
                <h5 class="mb-0 fw-bold text-dark">
                    <?= \app\helpers\SvgHelper::icon('check2-all', ['class' => 'text-success me-1']) ?> 6-Point Multi-Strategy Trading Checklist
                </h5>
            </div>
            <div class="card-body p-3 p-md-4">
                <?php
                $cond1 = ($curRsi <= 40 || !empty($pattern['divergence']));
                $cond2 = ($curRsi > $prevRsi);
                $cond3 = ($isAboveMa50 || $isAboveEma20);
                $cond4 = (!empty($pattern['divergence']) || !empty($pattern['breakout']) || !empty($pattern['is_golden_pocket']) || ($pattern['candle_signal'] ?? '') === 'BULLISH');
                $cond5 = (!empty($pattern['volume_spike']) || !empty($pattern['volume_supportive']));
                $cond6 = ($riskReward !== null && $riskReward >= 1.5);
                $scoreCount = (int)$cond1 + (int)$cond2 + (int)$cond3 + (int)$cond4 + (int)$cond5 + (int)$cond6;
                ?>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-3 mb-3 bg-light rounded border">
                    <span class="fw-bold text-dark" style="font-size: 0.9rem;">Kualitas Setup Perdagangan Terkonfirmasi:</span>
                    <span class="badge <?= $scoreCount >= 5 ? 'bg-success' : ($scoreCount >= 3 ? 'bg-warning text-dark' : 'bg-secondary') ?> px-3 py-2" style="font-size: 0.85rem;">
                        <?= $scoreCount ?> / 6 Parameter Terpenuhi
                    </span>
                </div>

                <ul class="list-group list-group-flush rsi-checklist">
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong class="d-block text-dark mb-1" style="font-size: 0.9rem;">1. Area Masuk Diskon (Oversold / Reversal Zone):</strong>
                            <div class="rsi-micro-note">RSI berada di zona pantulan &lt; 40 (Current: <?= number_format($curRsi, 1) ?>)</div>
                        </div>
                        <span class="flex-shrink-0">
                            <?= $cond1
                                ? \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'text-success fs-5'])
                                : \app\helpers\SvgHelper::icon('x-circle-fill', ['class' => 'text-secondary fs-5']) ?>
                        </span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong class="d-block text-dark mb-1" style="font-size: 0.9rem;">2. Konfirmasi Momentum Rebound RSI:</strong>
                            <div class="rsi-micro-note">RSI saat ini melengkung naik (<?= number_format($curRsi, 1) ?> &gt; <?= number_format($prevRsi, 1) ?>)</div>
                        </div>
                        <span class="flex-shrink-0">
                            <?= $cond2
                                ? \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'text-success fs-5'])
                                : \app\helpers\SvgHelper::icon('x-circle-fill', ['class' => 'text-danger fs-5']) ?>
                        </span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong class="d-block text-dark mb-1" style="font-size: 0.9rem;">3. Trend Bias Filter (EMA20 / MA50):</strong>
                            <div class="rsi-micro-note">Harga di atas MA50 ($<?= number_format((float)($ma50 ?? 0), 2) ?>) atau bertahan di atas EMA20 ($<?= number_format((float)($ema20 ?? 0), 2) ?>)</div>
                        </div>
                        <span class="flex-shrink-0">
                            <?= $cond3
                                ? \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'text-success fs-5'])
                                : \app\helpers\SvgHelper::icon('dash-circle', ['class' => 'text-warning fs-5']) ?>
                        </span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong class="d-block text-dark mb-1" style="font-size: 0.9rem;">4. Katalis Reversal (Candle / Fib / Divergence):</strong>
                            <div class="rsi-micro-note">Terdapat Bullish Divergence, Reversal Candle (<?= Html::encode($pattern['candle_pattern'] ?? 'Tidak Ada') ?>), atau Fib Pocket</div>
                        </div>
                        <span class="flex-shrink-0">
                            <?= $cond4
                                ? \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'text-success fs-5'])
                                : \app\helpers\SvgHelper::icon('dash-circle', ['class' => 'text-secondary fs-5']) ?>
                        </span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <strong class="d-block text-dark mb-1" style="font-size: 0.9rem;">5. Konfirmasi Volume Transaksi (RVOL &ge; 1.0x):</strong>
                            <div class="rsi-micro-note">Volume saat harga rebound mencukupi (RVOL: <?= number_format((float)($pattern['rvol'] ?? 1.0), 2) ?>x)</div>
                        </div>
                        <span class="flex-shrink-0">
                            <?= $cond5
                                ? \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'text-success fs-5'])
                                : \app\helpers\SvgHelper::icon('x-circle-fill', ['class' => 'text-secondary fs-5']) ?>
                        </span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center border-bottom-0">
                        <div>
                            <strong class="d-block text-dark mb-1" style="font-size: 0.9rem;">6. Rasio Risk to Reward Memadai (&ge; 1:1.5):</strong>
                            <div class="rsi-micro-note">Potensi keuntungan TP1 jauh lebih besar dibanding batas risiko (R:R 1:<?= number_format((float)($riskReward ?? 0), 1) ?>)</div>
                        </div>
                        <span class="flex-shrink-0">
                            <?= $cond6
                                ? \app\helpers\SvgHelper::icon('check-circle-fill', ['class' => 'text-success fs-5'])
                                : \app\helpers\SvgHelper::icon('x-circle-fill', ['class' => 'text-danger fs-5']) ?>
                        </span>
                    </li>
                </ul>

                <div class="p-3 mt-4 bg-light rounded border">
                    <strong class="d-block text-dark mb-2" style="font-size: 0.9rem;">
                        <?= \app\helpers\SvgHelper::icon('lightbulb-fill', ['class' => 'text-warning me-1']) ?> Strategi Eksekusi Take Profit Bertahap:
                    </strong>
                    <ul class="ps-3 mb-0" style="font-size: 0.86rem; line-height: 1.7; color: #334155;">
                        <li class="mb-1"><strong>TP1 ($<?= number_format($tp1, 2) ?>):</strong> Jual 40%–50% porsi saham untuk amankan modal &amp; kunci cuan.</li>
                        <li class="mb-1"><strong>TP2 ($<?= number_format($tp2, 2) ?>):</strong> Jual 30% porsi tambahan dan naikkan Stop Loss ke Trailing Stop (Break Even).</li>
                        <li><strong>TP3 ($<?= number_format($tp3, 2) ?>):</strong> Biarkan sisa 20%–30% saham <em>let your profits run</em> hingga RSI jenuh jual &gt; 75.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Interactive Position Sizing & Risk Calculator -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header rsi-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0 fw-bold text-dark">
            <?= \app\helpers\SvgHelper::icon('calculator', ['class' => 'text-primary me-1']) ?> Kalkulator Ukuran Posisi &amp; Multi-Target TP (TP1 / TP2 / TP3)
        </h5>
        <span class="badge bg-light text-dark border badge-readable">Kalkulasi Otomatis Sesuai Modal</span>
    </div>
    <div class="card-body p-3 p-md-4">
        <div class="row rsi-grid-wide">
            <div class="col-lg-3 col-sm-6 col-12">
                <label class="form-label mb-2">Total Modal Portofolio ($)</label>
                <input type="number" id="rsi-calc-capital" class="form-control" value="10000" step="500">
            </div>
            <div class="col-lg-2 col-sm-6 col-6">
                <label class="form-label mb-2">Toleransi Risiko (%)</label>
                <input type="number" id="rsi-calc-risk-pct" class="form-control" value="1.0" step="0.5" min="0.1" max="10">
                <div class="form-text mt-1">Standar: 1% – 2% per trade</div>
            </div>
            <div class="col-lg-2 col-sm-6 col-6">
                <label class="form-label mb-2">Harga Entry ($)</label>
                <input type="number" id="rsi-calc-entry" class="form-control" value="<?= $curPrice ?>" step="0.01">
            </div>
            <div class="col-lg-2 col-sm-6 col-6">
                <label class="form-label mb-2">Stop Loss ($)</label>
                <input type="number" id="rsi-calc-sl" class="form-control" value="<?= $slSwing ?>" step="0.01">
            </div>
            <div class="col-lg-3 col-sm-12 col-12">
                <label class="form-label mb-2">Pilihan Target Profit</label>
                <select id="rsi-calc-tp-target" class="form-select">
                    <option value="<?= $tp1 ?>" selected>TP1 Utama: $<?= number_format($tp1, 2) ?> (+<?= number_format($tp1Pct, 1) ?>%)</option>
                    <option value="<?= $tp2 ?>">TP2 Runner: $<?= number_format($tp2, 2) ?> (+<?= number_format($tp2Pct, 1) ?>%)</option>
                    <option value="<?= $tp3 ?>">TP3 Moonbag: $<?= number_format($tp3, 2) ?> (+<?= number_format($tp3Pct, 1) ?>%)</option>
                </select>
                <input type="hidden" id="rsi-calc-tp" value="<?= $tp1 ?>">
            </div>
        </div>

        <div class="row rsi-grid-wide mt-2 pt-3 border-top">
            <div class="col-lg-3 col-6">
                <div class="rsi-stat-tile text-center">
                    <div class="rsi-label mb-2">RISIKO MAKSIMAL ($)</div>
                    <div class="h4 mb-0 text-danger fw-bold rsi-num" id="rsi-res-max-loss">$100.00</div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="rsi-stat-tile text-center">
                    <div class="rsi-label mb-2">UKURAN POSISI (LEMBAR)</div>
                    <div class="h4 mb-1 text-primary fw-bold rsi-num" id="rsi-res-shares">0 lembar</div>
                    <div class="rsi-micro-note fw-semibold rsi-num" id="rsi-res-total-alloc">Alokasi: $0.00</div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="rsi-stat-tile text-center">
                    <div class="rsi-label mb-2">PROYEKSI PROFIT</div>
                    <div class="h4 mb-0 text-success fw-bold rsi-num" id="rsi-res-profit">$0.00</div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="rsi-stat-tile text-center">
                    <div class="rsi-label mb-2">RASIO RISK / REWARD</div>
                    <div class="h4 mb-0 fw-bold rsi-num" id="rsi-res-rr">1 : 0.0</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function recalcRsiPosition() {
        const capital = parseFloat(document.getElementById('rsi-calc-capital').value) || 0;
        const riskPct = parseFloat(document.getElementById('rsi-calc-risk-pct').value) || 0;
        const entry = parseFloat(document.getElementById('rsi-calc-entry').value) || 0;
        const sl = parseFloat(document.getElementById('rsi-calc-sl').value) || 0;
        const tpSelector = document.getElementById('rsi-calc-tp-target');
        const tp = parseFloat(tpSelector ? tpSelector.value : document.getElementById('rsi-calc-tp').value) || 0;

        const maxRiskUsd = (capital * riskPct) / 100;
        document.getElementById('rsi-res-max-loss').innerText = '$' + maxRiskUsd.toFixed(2);

        const riskPerShare = entry - sl;
        if (riskPerShare > 0 && entry > 0) {
            const shares = Math.floor(maxRiskUsd / riskPerShare);
            const totalAlloc = shares * entry;
            const profit = shares * (tp - entry);
            const rr = (tp - entry) / riskPerShare;

            document.getElementById('rsi-res-shares').innerText = shares.toLocaleString() + ' lembar';
            document.getElementById('rsi-res-total-alloc').innerText = 'Alokasi: $' + totalAlloc.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            document.getElementById('rsi-res-profit').innerText = '+$' + profit.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            document.getElementById('rsi-res-rr').innerText = '1 : ' + (rr > 0 ? rr.toFixed(2) : '0.0');
            document.getElementById('rsi-res-rr').className = 'h4 mb-0 fw-bold rsi-num ' + (rr >= 2.0 ? 'text-success' : (rr >= 1.5 ? 'text-primary' : 'text-danger'));
        } else {
            document.getElementById('rsi-res-shares').innerText = '0 lembar';
            document.getElementById('rsi-res-total-alloc').innerText = 'SL harus di bawah Entry';
            document.getElementById('rsi-res-profit').innerText = '$0.00';
            document.getElementById('rsi-res-rr').innerText = 'Invalid';
        }
    }

    ['rsi-calc-capital', 'rsi-calc-risk-pct', 'rsi-calc-entry', 'rsi-calc-sl', 'rsi-calc-tp-target'].forEach(function(id) {
        document.getElementById(id)?.addEventListener('input', recalcRsiPosition);
        document.getElementById(id)?.addEventListener('change', recalcRsiPosition);
    });
    recalcRsiPosition();
});
</script>
