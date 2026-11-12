<section class="auth-card card">
    <div class="auth-header">
        <div class="auth-logo"><?= svg_icon('anchor') ?></div>
        <h1>Neues Kennwort festlegen</h1>
        <p class="text-muted small mt-xs mb-0">
            Für Benutzerkonto: <strong><?= e($user->fullName()) ?> (<?= e($user->username) ?>)</strong>
        </p>
    </div>

    <form method="post" action="/password-reset/<?= e($token) ?>" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <div class="form-group">
            <label for="password">Neues Kennwort (mind. 8 Zeichen) *</label>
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
            <label for="password_confirmation">Kennwort wiederholen *</label>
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

    <div class="text-center mt-md">
        <a href="/login" class="auth-link">
            &larr; Zurück zur Anmeldung
        </a>
    </div>
</section>
