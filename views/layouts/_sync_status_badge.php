<?php

/** @var yii\web\View $this */
/** @var bool|null $fromCache */
/** @var int|null $timeframe */

use app\services\ScannerCacheService;
use yii\bootstrap5\Html;

$info = ScannerCacheService::getSyncStatusInfo();
$isDaily = ($timeframe === 24 || $timeframe === null);

$lastSyncTime = $isDaily 
    ? (!empty($info['daily_updated_at']) ? Yii::$app->formatter->asRelativeTime($info['daily_updated_at']) : '—')
    : (!empty($info['intraday_updated_at']) ? Yii::$app->formatter->asRelativeTime($info['intraday_updated_at']) : (!empty($info['intraday_datetime']) ? Html::encode($info['intraday_datetime']) : '—'));

$lastDateStr = $isDaily
    ? (!empty($info['daily_date']) ? Html::encode($info['daily_date']) : '—')
    : (!empty($info['intraday_datetime']) ? Html::encode($info['intraday_datetime']) : '—');
?>

<div class="card border-0 shadow-sm bg-white mb-4" style="border-left: 3px solid var(--brand-primary) !important;">
    <div class="card-body py-3 px-3 px-md-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="text-primary fs-5 flex-shrink-0"><?= \app\helpers\SvgHelper::icon('shield-check') ?></span>
                <div>
                    <span class="fw-bold text-dark" style="font-size: 0.875rem;">Status Data Pasar:</span>
                    <?php if (!empty($fromCache)): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle ms-2 badge-readable">
                            ✓ Cache Cepat Aktif (Data Terkini)
                        </span>
                    <?php else: ?>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-2 badge-readable">
                            ⚡ Analisis Terkini
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="d-flex align-items-center gap-3 flex-wrap" style="font-size: 0.84rem; color: #334155;">
                <div>
                    <?= \app\helpers\SvgHelper::icon('clock-history') ?> Terakhir Diperbarui:
                    <strong class="text-dark"><?= $lastSyncTime ?></strong>
                    <span class="badge bg-light text-dark border ms-1 badge-readable"><?= $lastDateStr ?></span>
                </div>
                <div class="d-none d-md-block border-start ps-3">
                    <span style="color: #334155;" title="Sistem menggunakan indexing pintar agar respon tabel instan">
                        <?= \app\helpers\SvgHelper::icon('lightning-charge', ['class' => 'text-warning']) ?> Turbo Index
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>
