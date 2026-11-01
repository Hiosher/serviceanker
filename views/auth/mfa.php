<section class="auth-card card">
    <div class="auth-header">
        <div class="auth-logo" style="color: var(--color-primary, #0284c7);"><?= svg_icon('shield') ?></div>
        <h1>Zwei-Faktor-Authentifizierung</h1>
        <p class="text-muted" style="margin-top: 0.25rem; font-size: 0.9rem;">
            <?= $isSetup ? 'MFA-Einrichtung für Ihr Konto erforderlich' : 'Sicherheitsüberprüfung für ' . e($user->username) ?>
        </p>
    </div>

    <?php if (!empty($isSetup)): ?>
        <div class="alert alert-warning" style="margin-bottom: 1.25rem; font-size: 0.88rem;">
            <strong>MFA-Pflicht:</strong> Für Ihre Rolle (<strong><?= e($user->role->label()) ?></strong>) ist die Zwei-Faktor-Authentifizierung verpflichtend. Bitte scannen Sie den QR-Code mit einer Authenticator-App (z.&nbsp;B. Microsoft Authenticator, Google Authenticator, FreeOTP).
        </div>

        <div style="text-align: center; margin-bottom: 1.25rem; background: #ffffff; padding: 1rem; border-radius: var(--radius); border: 1px solid var(--border-color);">
            <div style="max-width: 180px; margin: 0 auto;">
                <?= $qrSvg ?>
            </div>
            <div style="margin-top: 0.75rem;">
                <span class="text-muted" style="font-size: 0.75rem; text-transform: uppercase; font-weight: 600;">Manuelle Eingabe:</span>
                <div style="font-family: monospace; font-size: 0.95rem; font-weight: 700; color: var(--color-primary, #0284c7); word-break: break-all; margin-top: 0.2rem; user-select: all;">
                    <?= chunk_split(e($secret ?? ''), 4, ' ') ?>
                </div>
            </div>
        </div>
    <?php else: ?>
        <p style="font-size: 0.9rem; margin-bottom: 1.25rem; text-align: center; color: var(--text-color);">
            Bitte geben Sie den 6-stelligen Bestätigungscode aus Ihrer Authenticator-App oder einen Notfall-Wiederherstellungscode ein.
        </p>
    <?php endif; ?>

    <form method="post" action="/auth/mfa" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <div class="form-group">
            <label for="code" style="text-align: center; display: block; font-weight: 600;">
                <?= $isSetup ? '6-stelliger Bestätigungscode zur Aktivierung' : 'Einmalkennwort oder Notfall-Code' ?>
            </label>
            <input
                type="text"
                id="code"
                name="code"
                class="form-control"
                style="text-align: center; font-size: 1.35rem; letter-spacing: 0.25em; font-family: monospace; font-weight: 700;"
                placeholder="<?= $isSetup ? '123456' : '123456 / xxxx-xxxx' ?>"
                maxlength="19"
                required
                autofocus
                autocomplete="one-time-code"
            >
        </div>

        <button type="submit" class="btn btn-primary btn-block" style="margin-top: 0.5rem;">
            <?= svg_icon('check') ?> <?= $isSetup ? 'MFA aktivieren & weiter' : 'Verifizieren & Anmelden' ?>
        </button>
    </form>

    <div style="margin-top: 1.5rem; text-align: center;">
        <a href="/login" style="font-size: 0.85rem; color: var(--text-muted); text-decoration: none;">
            &larr; Zurück zur Anmeldemaske
        </a>
    </div>
</section>

