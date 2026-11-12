<?php
/**
 * @var string $title
 * @var string $message
 */
?>
<div class="card guest-feedback-card guest-feedback-card-center">
    <div class="guest-feedback-icon guest-feedback-icon-danger">
        <?= svg_icon('warning', ['style' => 'width:34px;height:34px;']) ?>
    </div>

    <h1 class="guest-feedback-title"><?= e($title) ?></h1>

    <p class="text-muted mb-md">
        <?= e($message) ?>
    </p>

    <div class="d-flex gap-xs justify-center flex-wrap">
        <a href="/password-reset" class="btn btn-primary btn-sm">
            Neuen Zurücksetzungs-Link anfordern
        </a>
        <a href="/login" class="btn btn-outline btn-sm">
            Zurück zur Anmeldung
        </a>
    </div>
</div>
