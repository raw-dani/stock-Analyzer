<?php

/** @var yii\web\View $this */
/** @var app\models\form\ProfileForm $model */
/** @var app\models\User $user */

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;

$this->title = 'Profil Saya & Pengaturan Akun';
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="site-profile py-3">
    <div class="row justify-content-center">
        <div class="col-lg-8 col-xl-7">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-primary bg-gradient text-white p-4">
                    <div class="d-flex align-items-center gap-3">
                        <div class="bg-white text-primary rounded-circle d-flex align-items-center justify-content-center shadow-sm flex-shrink-0" style="width: 56px; height: 56px; font-size: 1.65rem;">
                            <i class="bi bi-person-fill"></i>
                        </div>
                        <div>
                            <h1 class="h4 fw-bold mb-1 text-white"><?= Html::encode($user->username) ?></h1>
                            <div class="d-flex flex-wrap align-items-center gap-2" style="color: #e0e7ff; font-size: 0.85rem;">
                                <span>Role: <span class="badge bg-light text-dark badge-readable fw-bold ms-1"><?= strtoupper($user->role) ?></span></span>
                                <span>&bull;</span>
                                <span>Terdaftar: <strong class="text-white app-num"><?= date('d M Y', $user->created_at ?: time()) ?></strong></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card-body p-4 p-md-5">
                    <?php $form = ActiveForm::begin([
                        'id' => 'profile-form',
                    ]); ?>

                    <h5 class="fw-bold text-dark mb-3">
                        <?= \app\helpers\SvgHelper::icon('person-lines-fill', ['class' => 'text-primary me-2']) ?>Informasi Pengguna
                    </h5>

                    <div class="row app-grid-wide mb-4">
                        <div class="col-md-6">
                            <?= $form->field($model, 'username')->textInput([
                                'maxlength' => true,
                                'class' => 'form-control',
                            ])->hint('Nama pengguna unik untuk login ke sistem.') ?>
                        </div>
                        <div class="col-md-6">
                            <?= $form->field($model, 'email')->textInput([
                                'type' => 'email',
                                'maxlength' => true,
                                'class' => 'form-control',
                            ])->hint('Alamat email aktif untuk notifikasi alert saham.') ?>
                        </div>
                    </div>

                    <hr class="my-4">

                    <h5 class="fw-bold text-dark mb-2">
                        <?= \app\helpers\SvgHelper::icon('shield-lock', ['class' => 'text-primary me-2']) ?>Ubah Password
                    </h5>
                    <p class="app-micro-note mb-3" style="font-size: 0.875rem; line-height: 1.55; color: #475569;">
                        Biarkan kolom password di bawah ini kosong jika Anda tidak ingin mengganti password Anda.
                    </p>

                    <div class="mb-3">
                        <?= $form->field($model, 'old_password')->passwordInput([
                            'placeholder' => 'Masukkan password saat ini',
                            'class' => 'form-control',
                            'autocomplete' => 'current-password',
                        ])->hint('Wajib diisi jika Anda ingin menentukan password baru.') ?>
                    </div>

                    <div class="row app-grid-wide mb-4">
                        <div class="col-md-6">
                            <?= $form->field($model, 'new_password')->passwordInput([
                                'placeholder' => 'Minimal 6 karakter',
                                'class' => 'form-control',
                                'autocomplete' => 'new-password',
                            ]) ?>
                        </div>
                        <div class="col-md-6">
                            <?= $form->field($model, 'new_password_repeat')->passwordInput([
                                'placeholder' => 'Ulangi password baru',
                                'class' => 'form-control',
                                'autocomplete' => 'new-password',
                            ]) ?>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-3 border-top">
                        <?= Html::a(\app\helpers\SvgHelper::icon('arrow-left', ['class' => 'me-1']) . ' Kembali ke Dashboard', ['/dashboard/index'], [
                            'class' => 'btn btn-outline-secondary',
                        ]) ?>
                        <?= Html::submitButton(\app\helpers\SvgHelper::icon('check2-circle', ['class' => 'me-1']) . ' Simpan Perubahan Profil', [
                            'class' => 'btn btn-primary px-4 fw-bold shadow-sm',
                        ]) ?>
                    </div>

                    <?php ActiveForm::end(); ?>
                </div>
            </div>
        </div>
    </div>
</div>
