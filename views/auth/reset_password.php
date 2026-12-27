<?php declare(strict_types=1); ?>
<section class="auth-card card">
    <div class="auth-header">
        <div class="auth-logo"><?= svg_icon('anchor') ?></div>
        <h1><?= _e('auth.reset_password.heading') ?></h1>
        <p class="text-muted text-sm mt-xs mb-none">
            <?= _e('auth.reset_password.for_account') ?> <strong><?= e($user->fullName()) ?> (<?= e($user->username) ?>)</strong>
        </p>
    </div>

    <form method="post" action="/password-reset/<?= e($token) ?>" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <div class="form-group">
            <label for="password"><?= _e('auth.reset_password.new_password_label') ?></label>
            <input
                type="password"
                id="password"
                name="password"
                class="form-control"
                placeholder="••••••••••••"
                required
                minlength="8"
                autofocus
                autocomplete="new-password"
            >
        </div>

        <div class="form-group">
            <label for="password_confirmation"><?= _e('auth.reset_password.confirm_label') ?></label>
            <input
                type="password"
                id="password_confirmation"
                name="password_confirmation"
                class="form-control"
                placeholder="••••••••••••"
                required
                minlength="8"
                autocomplete="new-password"
            >
        </div>

        <button type="submit" class="btn btn-primary btn-block">
            <?= svg_icon('check') ?> <?= _e('auth.reset_password.submit_btn') ?>
        </button>
    </form>

    <div class="text-center mt-md">
        <a href="/login" class="auth-link">
            <?= svg_icon('arrow-left') ?> <?= _e('auth.reset_password.back_to_login') ?>
        </a>
    </div>
</section>
