<?php

/** @var yii\web\View $this */
/** @var bool|null $fromCache */
/** @var string|null $timeframe */

use app\services\ScannerCacheService;
use yii\bootstrap5\Html;

$info = ScannerCacheService::getCryptoSyncStatusInfo($timeframe ?? '1h');
$latestBarStr = !empty($info['latest_bar_time']) ? Html::encode($info['latest_bar_time']) : '—';
$latestSync = !empty($info['latest_created_at']) ? Yii::$app->formatter->asRelativeTime($info['latest_created_at']) : '—';
$totalCoins = (int) ($info['total_coins'] ?? 0);
?>

<div class="card border-0 shadow-sm bg-white mb-4" style="border-left: 4px solid #f0b90b !important;">
    <div class="card-body py-3 px-3 px-md-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="text-warning fs-5 flex-shrink-0"><i class="bi bi-currency-bitcoin"></i></span>
                <div>
                    <span class="fw-bold text-dark" style="font-size: 0.875rem;">Status Data Binance (24/7):</span>
                    <?php if (!empty($fromCache)): ?>
                        <span class="badge bg-success bg-opacity-10 text-success border border-success ms-2 badge-readable">
                            ✓ Hasil Analisis Tersimpan (Data Terkini)
                        </span>
                    <?php else: ?>
                        <span class="badge bg-warning bg-opacity-10 text-dark border border-warning ms-2 badge-readable">
                            ⚡ Analisis Baru Selesai (Sinkron dengan DB)
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="d-flex align-items-center gap-3 flex-wrap" style="font-size: 0.84rem; color: #334155;">
                <div>
                    <i class="bi bi-clock-history"></i> Sync Binance:
                    <strong class="text-dark"><?= $latestSync ?></strong>
                    <span class="badge bg-light text-dark border ms-1 badge-readable" title="Bar Candle Terakhir"><?= $latestBarStr ?> (UTC)</span>
                    <span class="badge bg-light text-dark border ms-1 badge-readable"><?= $totalCoins ?> Koin</span>
                </div>
                <div class="d-none d-md-block border-start ps-3">
                    <span style="color: #334155;" title="Sistem tidak akan melakukan kalkulasi ulang jika database belum di-sync data baru dari Binance">
                        <i class="bi bi-lightning-charge-fill text-warning"></i> Fast Cache Enabled
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>
