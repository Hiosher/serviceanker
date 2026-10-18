<section class="auth-card card">
    <div class="auth-header">
        <div class="auth-logo"><?= svg_icon('anchor') ?></div>
        <h1>Neues Kennwort festlegen</h1>
        <p class="text-muted" style="margin-top: 0.5rem; font-size: 0.9rem; line-height: 1.4;">
            Für Benutzerkonto: <strong><?= e($user->fullName()) ?> (<?= e($user->username) ?>)</strong>
        </p>
    </div>

    <form method="post" action="/password-reset/<?= e($token) ?>" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <div class="form-group">
            <label for="password">Neues Kennwort (mind. 8 Zeichen)</label>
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
            <label for="password_confirmation">Kennwort wiederholen</label>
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
            <?= svg_icon('check') ?> Neues Kennwort speichern
        </button>
    </form>

    <div style="margin-top: 1.5rem; text-align: center;">
        <a href="/login" style="font-size: 0.85rem; color: var(--color-primary, #0284c7); text-decoration: none;">
            &larr; Zurück zur Anmeldung
        </a>
    </div>
</section>
