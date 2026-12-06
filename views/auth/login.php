<section class="auth-card card<?= !empty($demoModeEnabled) ? ' auth-card-demo' : '' ?>">
    <div class="auth-header">
        <div class="auth-logo"><?= svg_icon('anchor') ?></div>
        <h1>ServiceAnker</h1>
        <?php if (!empty($demoModeEnabled)): ?>
            <div class="auth-demo-badge-row">
                <span class="badge badge-info"><?= svg_icon('globe') ?> Öffentliche Live-Demo</span>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!empty($demoModeEnabled) && !empty($demoRoles)): ?>
        <div class="demo-login-section">
            <p class="demo-login-intro">
                Wähle eine ITIL-Rolle für den direkten 1-Klick-Einstieg. Alle Demodaten werden <?= e((string) ($demoResetSchedule ?? 'täglich um 03:00 Uhr')) ?> automatisch zurückgesetzt.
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
                Hinweis: Ausgehende E-Mails, Webhooks, externe Verbindungen sowie Änderungen an Demo-Konten, Wartungsmodus und DB-Migration sind zum Schutz der Demo deaktiviert.
            </p>
        </div>

        <details class="demo-manual-login">
            <summary>Manuell mit Benutzername &amp; Kennwort anmelden</summary>
            <form method="post" action="/login" class="form-stack demo-manual-login-form">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="form-group">
                    <label for="identifier">Benutzername oder E-Mail *</label>
                    <input
                        type="text"
                        id="identifier"
                        name="identifier"
                        class="form-control"
                        placeholder="z.B. admin oder benutzer@serviceanker.local"
                        required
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
            </form>
        </details>
    <?php else: ?>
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

        <?php if (!empty($showLocalDevHint)): ?>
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
        <?php endif; ?>
    <?php endif; ?>
</section>
