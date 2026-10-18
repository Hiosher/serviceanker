<section class="auth-card card">
    <div class="auth-header">
        <div class="auth-logo"><?= svg_icon('anchor') ?></div>
        <h1>Kennwort vergessen</h1>
        <p class="text-muted" style="margin-top: 0.5rem; font-size: 0.9rem; line-height: 1.4;">
            Geben Sie Ihren Benutzernamen oder Ihre hinterlegte E-Mail-Adresse ein. Wir senden Ihnen einen sicheren Link zur Kennwortvergabe per E-Mail.
        </p>
    </div>

    <form method="post" action="/password-reset" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <div class="form-group">
            <label for="identifier">Benutzername oder E-Mail</label>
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
            <?= svg_icon('key') ?> Reset-Link anfordern
        </button>
    </form>

    <div style="margin-top: 1.5rem; text-align: center;">
        <a href="/login" style="font-size: 0.85rem; color: var(--color-primary, #0284c7); text-decoration: none;">
            &larr; Zurück zur Anmeldung
        </a>
    </div>
</section>
