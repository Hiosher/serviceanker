<section class="auth-card card">
    <div class="auth-header">
        <div class="auth-logo"><?= svg_icon('anchor') ?></div>
        <h1>Kennwort vergessen</h1>
        <p class="text-muted small mt-xs mb-0">
            Gib deinen Benutzernamen oder deine hinterlegte E-Mail-Adresse ein. Wir senden dir einen sicheren Link zur Kennwortvergabe per E-Mail.
        </p>
    </div>

    <form method="post" action="/password-reset" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <div class="form-group">
            <label for="identifier">Benutzername oder E-Mail *</label>
            <input
                type="text"
                id="identifier"
                name="identifier"
                class="form-control"
                placeholder="z. B. max.mustermann oder max@firma.de"
                required
                autofocus
                autocomplete="username"
            >
        </div>

        <button type="submit" class="btn btn-primary btn-block">
            <?= svg_icon('key') ?> Zurücksetzungs-Link anfordern
        </button>
    </form>

    <div class="text-center mt-md">
        <a href="/login" class="auth-link">
            &larr; Zurück zur Anmeldung
        </a>
    </div>
</section>
