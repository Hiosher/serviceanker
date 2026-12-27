<?php
declare(strict_types=1);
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

    <div class="flex-row gap-xs justify-center flex-wrap-items">
        <a href="/password-reset" class="btn btn-primary btn-sm">
            <?= _e('auth.reset_password.request_new_link') ?>
        </a>
        <a href="/login" class="btn btn-outline btn-sm">
            <?= _e('auth.reset_password.back_to_login') ?>
        </a>
    </div>
</div>
