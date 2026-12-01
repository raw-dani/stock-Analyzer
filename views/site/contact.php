<?php

/** @var yii\web\View $this */
/** @var yii\bootstrap5\ActiveForm $form */
/** @var app\models\ContactForm $model */

use yii\bootstrap5\ActiveForm;
use yii\bootstrap5\Html;
use yii\captcha\Captcha;

$this->title = 'Contact';
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="site-contact py-3" style="max-width: 1040px; margin: 0 auto;">
    <div class="card border-0 shadow-sm mb-4 app-hero-header">
        <div class="card-body p-4">
            <div class="d-flex align-items-center gap-3">
                <div class="app-hero-icon text-primary bg-primary bg-opacity-10">
                    <i class="bi bi-envelope-paper-fill"></i>
                </div>
                <div>
                    <h1 class="app-hero-title mb-1"><?= Html::encode($this->title) ?></h1>
                    <p class="app-hero-desc mb-0" style="color: #334155; line-height: 1.6;">
                        If you have business inquiries or other questions, please fill out the following form to contact us. Thank you.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <?php if (Yii::$app->session->hasFlash('contactFormSubmitted')): ?>

        <div class="card border-0 shadow-sm">
            <div class="card-body p-4 p-md-5">
                <div class="alert alert-success mb-3">
                    Thank you for contacting us. We will respond to you as soon as possible.
                </div>

                <p class="mb-0" style="color: #334155; line-height: 1.6;">
                    Note that if you turn on the Yii debugger, you should be able
                    to view the mail message on the mail panel of the debugger.
                    <?php if (Yii::$app->mailer->useFileTransport): ?>
                        Because the application is in development mode, the email is not sent but saved as
                        a file under <code><?= Yii::getAlias(Yii::$app->mailer->fileTransportPath) ?></code>.
                        Please configure the <code>useFileTransport</code> property of the <code>mail</code>
                        application component to be false to enable email sending.
                    <?php endif; ?>
                </p>
            </div>
        </div>

    <?php else: ?>

        <div class="row app-grid-wide">
            <div class="col-lg-7">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header app-card-header">
                        <h5 class="mb-0 fw-bold text-dark">
                            <i class="bi bi-chat-left-text text-primary me-2"></i>Kirim Pesan Langsung
                        </h5>
                    </div>
                    <div class="card-body p-4">
                        <?php $form = ActiveForm::begin(['id' => 'contact-form']); ?>

                            <?= $form->field($model, 'name')->textInput(['autofocus' => true]) ?>

                            <?= $form->field($model, 'email') ?>

                            <?= $form->field($model, 'subject') ?>

                            <?= $form->field($model, 'body')->textarea(['rows' => 6]) ?>

                            <?= $form->field($model, 'verifyCode')->widget(Captcha::class, [
                                'template' => '<div class="row app-grid-wide align-items-center"><div class="col-sm-4 col-5">{image}</div><div class="col-sm-8 col-7">{input}</div></div>',
                            ]) ?>

                            <div class="form-group mt-4">
                                <?= Html::submitButton('Submit', ['class' => 'btn btn-primary px-4 fw-bold shadow-sm', 'name' => 'contact-button']) ?>
                            </div>

                        <?php ActiveForm::end(); ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header app-card-header">
                        <h5 class="mb-0 fw-bold text-dark">
                            <i class="bi bi-info-circle text-primary me-2"></i>Informasi Dukungan
                        </h5>
                    </div>
                    <div class="card-body p-4 d-flex flex-column gap-3">
                        <div class="app-stat-tile">
                            <span class="app-label d-block mb-1">Dukungan Teknis &amp; Kemitraan</span>
                            <div class="fw-semibold text-dark">rohmataliwardani@gmail.com</div>
                            <div class="app-micro-note mt-1">Respon standar 1&ndash;2 hari kerja untuk pertanyaan fitur, API, dan kolaborasi.</div>
                        </div>
                        <div class="app-stat-tile">
                            <span class="app-label d-block mb-1">Partner Teknologi</span>
                            <div class="fw-semibold text-dark">gmteknologi.com</div>
                            <div class="app-micro-note mt-1">Solusi perangkat lunak analitis kuantitatif &amp; sistem intelijen pasar.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    <?php endif; ?>
</div>
