<section class="auth-card card">
    <div class="auth-header">
        <div class="auth-logo">⚓</div>
        <h1>ServiceAnker</h1>
        <p class="text-muted">ITIL v4 Service Management &amp; Governance</p>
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
            <label for="password">Passwort</label>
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
