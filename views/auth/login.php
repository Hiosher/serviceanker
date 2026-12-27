<?php declare(strict_types=1); ?>
<section class="auth-card card<?= !empty($demoModeEnabled) ? ' auth-card-demo' : '' ?>">
    <div class="auth-header">
        <div class="auth-logo"><?= svg_icon('anchor') ?></div>
        <h1>ServiceAnker</h1>
        <?php if (!empty($demoModeEnabled)): ?>
            <div class="auth-demo-badge-row">
                <span class="badge badge-info"><?= svg_icon('globe') ?> <?= _e('auth.login.demo_badge') ?></span>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!empty($demoModeEnabled) && !empty($demoRoles)): ?>
        <div class="demo-login-section">
            <p class="demo-login-intro">
                <?= _e('auth.login.demo_intro', ['schedule' => (string) ($demoResetSchedule ?? __('portal.demo.reset_schedule_default'))]) ?>
            </p>
            <div class="demo-role-grid">
                <?php foreach ($demoRoles as $roleKey => $roleInfo): ?>
                    <form method="post" action="/demo/login" class="demo-role-form">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <input type="hidden" name="role" value="<?= e((string) $roleKey) ?>">
                        <button type="submit" class="demo-role-btn">
                            <span class="demo-role-btn-head">
                                <strong><?= e((string) $roleInfo['label']) ?></strong>
                                <span class="badge <?= e((string) $roleInfo['badge_class']) ?>"><?= e((string) $roleInfo['username']) ?></span>
                            </span>
                            <span class="demo-role-btn-desc"><?= e((string) $roleInfo['description']) ?></span>
                        </button>
                    </form>
                <?php endforeach; ?>
            </div>
            <p class="demo-login-footnote">
                <?= _e('auth.login.demo_footnote') ?>
            </p>
        </div>

        <details class="demo-manual-login">
            <summary><?= _e('auth.login.demo_manual_summary') ?></summary>
            <form method="post" action="/login" class="form-stack demo-manual-login-form">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="form-group">
                    <label for="identifier"><?= _e('auth.login.identifier_label') ?></label>
                    <input
                        type="text"
                        id="identifier"
                        name="identifier"
                        class="form-control"
                        placeholder="<?= _e('auth.login.identifier_ph_demo') ?>"
                        required
                        autocomplete="username"
                    >
                </div>
                <div class="form-group">
                    <label for="password" class="mb-none"><?= _e('auth.login.password_label') ?></label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control"
                        placeholder="••••••••••••"
                        required
                        autocomplete="current-password"
                    >
                </div>
                <button type="submit" class="btn btn-primary btn-block"><?= _e('auth.login.submit_btn') ?></button>
            </form>
        </details>
    <?php else: ?>
        <?php if (!empty($oidcEnabled)): ?>
            <div class="mb-md">
                <a href="/auth/oidc/redirect" class="btn btn-secondary btn-block auth-sso-btn">
                    <?= svg_icon('shield') ?> <?= e($oidcProviderName ?? __('auth.login.sso_fallback_btn')) ?>
                </a>
            </div>

            <div class="auth-divider">
                <hr>
                <span><?= _e('auth.login.or_local') ?></span>
                <hr>
            </div>
        <?php endif; ?>

        <form method="post" action="/login" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group">
                <label for="identifier"><?= _e('auth.login.identifier_label') ?></label>
                <input
                    type="text"
                    id="identifier"
                    name="identifier"
                    class="form-control"
                    placeholder="<?= _e('auth.login.identifier_ph') ?>"
                    required
                    autofocus
                    autocomplete="username"
                >
            </div>
            <div class="form-group">
                <label for="password" class="mb-none"><?= _e('auth.login.password_label') ?></label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    class="form-control"
                    placeholder="••••••••••••"
                    required
                    autocomplete="current-password"
                >
            </div>
            <button type="submit" class="btn btn-primary btn-block"><?= _e('auth.login.submit_btn') ?></button>
            <a href="/password-reset" class="auth-link"><?= _e('auth.login.forgot_password_link') ?></a>
        </form>

        <?php if (!empty($showLocalDevHint)): ?>
            <div class="auth-demo-hint">
                <strong><?= _e('auth.login.dev_accounts_heading') ?></strong>
                <div class="demo-roles">
                    <code>admin</code> &bull;
                    <code>revisor</code> &bull;
                    <code>teamlead</code> &bull;
                    <code>agent</code> &bull;
                    <code>approver</code> &bull;
                    <code>requester</code>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
