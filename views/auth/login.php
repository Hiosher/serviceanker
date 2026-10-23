<section class="auth-card card">
    <div class="auth-header">
        <div class="auth-logo"><?= svg_icon('anchor') ?></div>
        <h1>ServiceAnker</h1>
    </div>

    <form method="post" action="/login" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <div class="form-group">
            <label for="identifier">Benutzername oder E-Mail</label>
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
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.35rem;">
                <label for="password" style="margin-bottom: 0;">Passwort</label>
                <a href="/password-reset" style="font-size: 0.82rem; color: var(--color-primary, #0284c7); text-decoration: none;">Passwort vergessen?</a>
            </div>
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

    <div class="auth-demo-hint">
        <strong>Entwicklungs-Testkonten (Passwort: <code>Password123!</code>):</strong>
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
