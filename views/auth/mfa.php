<section class="auth-card card">
    <div class="auth-header">
        <div class="auth-logo text-primary"><?= svg_icon('shield') ?></div>
        <h1>Zwei-Faktor-Authentifizierung</h1>
        <p class="text-muted small mt-xs mb-0">
            <?= $isSetup ? 'MFA-Einrichtung für dein Konto erforderlich' : 'Sicherheitsüberprüfung für ' . e($user->username) ?>
        </p>
    </div>

    <?php if (!empty($isSetup)): ?>
        <div class="alert alert-warning mb-md">
            <strong>MFA-Pflicht:</strong> Für deine Rolle (<strong><?= e($user->role->label()) ?></strong>) ist die Zwei-Faktor-Authentifizierung verpflichtend. Bitte scanne den QR-Code mit einer Authenticator-App (z.&nbsp;B. Microsoft Authenticator, Google Authenticator, FreeOTP).
        </div>

        <div class="mfa-qr-card d-block text-center mb-md">
            <div class="mfa-qr-box">
                <?= $qrSvg ?>
            </div>
            <div class="mt-sm">
                <span class="text-muted small fw-bold">Manuelle Eingabe:</span>
                <div class="mfa-secret-code mt-xs">
                    <?= chunk_split(e($secret ?? ''), 4, ' ') ?>
                </div>
            </div>
        </div>
    <?php else: ?>
        <p class="small text-center mb-md">
            Bitte gib den 6-stelligen Bestätigungscode aus deiner Authenticator-App oder einen Notfall-Wiederherstellungscode ein.
        </p>
    <?php endif; ?>

    <form method="post" action="/auth/mfa" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <div class="form-group">
            <label for="code" class="text-center d-block">
                <?= $isSetup ? '6-stelliger Bestätigungscode zur Aktivierung *' : 'Einmalkennwort oder Notfall-Code *' ?>
            </label>
            <input
                type="text"
                id="code"
                name="code"
                class="form-control mfa-totp-input"
                placeholder="<?= $isSetup ? '123456' : '123456 / xxxx-xxxx' ?>"
                maxlength="19"
                required
                autofocus
                autocomplete="one-time-code"
            >
        </div>

        <button type="submit" class="btn btn-primary btn-block">
            <?= svg_icon('check') ?> <?= $isSetup ? 'MFA aktivieren &amp; weiter' : 'Verifizieren &amp; Anmelden' ?>
        </button>
    </form>

    <div class="text-center mt-md">
        <a href="/login" class="auth-link">
            &larr; Zurück zur Anmeldemaske
        </a>
    </div>
</section>

