<?php declare(strict_types=1); ?>
<section class="auth-card card">
    <div class="auth-header">
        <div class="auth-logo text-primary"><?= svg_icon('shield') ?></div>
        <h1><?= _e('auth.mfa.heading') ?></h1>
        <p class="text-muted text-sm mt-xs mb-none">
            <?= $isSetup ? _e('auth.mfa.subtitle_setup') : _e('auth.mfa.subtitle_verify', ['username' => $user->username]) ?>
        </p>
    </div>

    <?php if (!empty($isSetup)): ?>
        <div class="alert alert-warning mb-md">
            <strong><?= _e('auth.mfa.mandatory_prefix') ?></strong> <?= _e('auth.mfa.mandatory_text', ['role' => $user->roleName ?: $user->role->label()]) ?>
        </div>

        <div class="mfa-qr-card is-block text-center mb-md">
            <div class="mfa-qr-box">
                <?= $qrSvg ?>
            </div>
            <div class="mt-sm">
                <span class="text-muted text-sm text-bold"><?= _e('auth.mfa.manual_entry') ?></span>
                <div class="mfa-secret-code mt-xs">
                    <?= chunk_split(e($secret ?? ''), 4, ' ') ?>
                </div>
            </div>
        </div>
    <?php else: ?>
        <p class="text-sm text-center mb-md">
            <?= _e('auth.mfa.verify_prompt') ?>
        </p>
    <?php endif; ?>

    <form method="post" action="/auth/mfa" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <div class="form-group">
            <label for="code" class="text-center is-block">
                <?= $isSetup ? _e('auth.mfa.code_label_setup') : _e('auth.mfa.code_label_verify') ?>
            </label>
            <input
                type="text"
                id="code"
                name="code"
                class="form-control mfa-totp-input"
                placeholder="<?= $isSetup ? '123456' : '123456 / xxxx-xxxx-xxxx-xxxx' ?>"
                maxlength="24"
                <?= $isSetup ? 'inputmode="numeric"' : '' ?>
                required
                autofocus
                autocomplete="one-time-code"
            >
        </div>

        <button type="submit" class="btn btn-primary btn-block">
            <?= svg_icon('check') ?> <?= $isSetup ? _e('auth.mfa.submit_setup') : _e('auth.mfa.submit_verify') ?>
        </button>
    </form>

    <div class="text-center mt-md">
        <a href="/login" class="auth-link">
            <?= svg_icon('arrow-left') ?> <?= _e('auth.mfa.back_to_login') ?>
        </a>
    </div>
</section>

