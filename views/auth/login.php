<section class="auth-card card">
    <div class="auth-header">
        <div class="auth-logo"><?= svg_icon('anchor') ?></div>
        <h1>ServiceAnker</h1>
    </div>

    <?php if (!empty($oidcEnabled)): ?>
        <div class="mb-md">
            <a href="/auth/oidc/redirect" class="btn btn-secondary btn-block auth-sso-btn">
                <?= svg_icon('shield') ?> <?= e($oidcProviderName ?? 'Mit Single Sign-On (SSO) anmelden') ?>
            </a>
        </div>

        <div class="auth-divider">
            <hr>
            <span>oder lokal anmelden</span>
            <hr>
        </div>
    <?php endif; ?>

    <form method="post" action="/login" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        <div class="form-group">
            <label for="identifier">Benutzername oder E-Mail *</label>
            <input
                type="text"
                id="identifier"
                name="identifier"
                class="form-control"
                placeholder="z.B. admin oder admin@serviceanker.local"
                required
                autofocus
                autocomplete="username"
            >
        </div>
        <div class="form-group">
            <label for="password" class="mb-0">Passwort *</label>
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
        <button type="submit" class="btn btn-primary btn-block">Anmelden</button>
        <a href="/password-reset" class="auth-link">Passwort vergessen?</a>
    </form>

    <div class="auth-demo-hint">
        <strong>Entwicklungs-Testkonten:</strong>
        <div class="demo-roles">
            <code>admin</code> &bull;
            <code>revisor</code> &bull;
            <code>teamlead</code> &bull;
            <code>agent</code> &bull;
            <code>approver</code> &bull;
            <code>requester</code>
        </div>
    </div>
</section>
