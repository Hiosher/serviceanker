<?php declare(strict_types=1); ?>
<section class="auth-card card">
    <div class="auth-header">
        <div class="auth-logo"><?= svg_icon('anchor') ?></div>
        <h1><?= _e('auth.forgot_password.heading') ?></h1>
        <p class="text-muted text-sm mt-xs mb-none">
            <?= _e('auth.forgot_password.intro') ?>
        </p>
    </div>

    <form method="post" action="/password-reset" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <div class="form-group">
            <label for="identifier"><?= _e('auth.login.identifier_label') ?></label>
            <input
                type="text"
                id="identifier"
                name="identifier"
                class="form-control"
                placeholder="<?= _e('auth.forgot_password.identifier_ph') ?>"
                required
                autofocus
                autocomplete="username"
            >
        </div>

        <button type="submit" class="btn btn-primary btn-block">
            <?= svg_icon('key') ?> <?= _e('auth.forgot_password.submit_btn') ?>
        </button>
    </form>

    <div class="text-center mt-md">
        <a href="/login" class="auth-link">
            <?= svg_icon('arrow-left') ?> <?= _e('auth.forgot_password.back_to_login') ?>
        </a>
    </div>
</section>
