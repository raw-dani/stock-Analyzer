<?php

/** @var yii\web\View $this */
/** @var string $name */
/** @var string $message */
/** @var Exception $exception */

use yii\helpers\Html;

$this->title = $name;
?>
<div class="site-error py-4" style="max-width: 760px; margin: 0 auto;">
    <div class="card border-0 shadow-sm app-hero-header">
        <div class="card-body p-4 p-md-5">
            <div class="d-flex align-items-start gap-3 mb-4">
                <div class="app-hero-icon bg-danger bg-opacity-10 text-danger flex-shrink-0">
                    <i class="bi bi-exclamation-octagon-fill"></i>
                </div>
                <div>
                    <h1 class="app-hero-title mb-1"><?= Html::encode($this->title) ?></h1>
                    <p class="app-micro-note mb-0">Permintaan tidak dapat diproses oleh server aplikasi.</p>
                </div>
            </div>

            <div class="alert alert-danger py-3 px-4 mb-4" style="line-height: 1.55;">
                <?= nl2br(Html::encode($message)) ?>
            </div>

            <div class="app-stat-tile mb-4">
                <p class="mb-2" style="color: #334155; line-height: 1.6;">
                    The above error occurred while the Web server was processing your request.
                </p>
                <p class="mb-0" style="color: #334155; line-height: 1.6;">
                    Please contact us if you think this is a server error. Thank you.
                </p>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <?= Html::a('<i class="bi bi-speedometer2 me-1"></i> Ke Dashboard', ['/dashboard/index'], ['class' => 'btn btn-primary btn-sm px-3 fw-semibold']) ?>
                <?= Html::a('<i class="bi bi-house me-1"></i> Halaman Utama', ['/site/index'], ['class' => 'btn btn-outline-secondary btn-sm px-3 fw-semibold']) ?>
                <?= Html::a('<i class="bi bi-envelope me-1"></i> Hubungi Support', ['/site/contact'], ['class' => 'btn btn-outline-primary btn-sm px-3 fw-semibold']) ?>
            </div>
        </div>
    </div>
</div>
