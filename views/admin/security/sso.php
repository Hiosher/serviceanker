<div class="card mb-lg">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
        <div>
            <h2>OpenID Connect (OIDC) Single Sign-On &amp; MFA-Richtlinien</h2>
            <p class="text-muted">Konfiguration für Enterprise Identity Provider (Microsoft Entra ID, Keycloak, Okta) und Zwei-Faktor-Authentifizierung.</p>
        </div>
        <div>
            <a href="/admin/settings" class="btn btn-secondary">
                &larr; Systemeinstellungen
            </a>
        </div>
    </div>

    <div class="card-body">
        <form method="post" action="/admin/security/sso" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <!-- 1. SSO Grundkonfiguration -->
            <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.5rem;">
                <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem; display: flex; align-items: center; gap: 0.4rem;">
                    <?= svg_icon('shield') ?> OIDC Provider Konfiguration
                </legend>

                <div style="margin-bottom: 1rem;">
                    <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer; font-weight: 600;">
                        <input type="checkbox" name="is_enabled" value="1" <?= ($config?->isEnabled ?? false) ? 'checked' : '' ?> style="width: 18px; height: 18px;">
                        <span>OpenID Connect Single Sign-On (SSO) für ServiceAnker aktivieren</span>
                    </label>
                    <p class="text-muted" style="font-size: 0.82rem; margin: 0.25rem 0 0 1.65rem;">
                        Aktiviert den Button „Mit SSO anmelden“ auf der Anmeldeseite sowie automatisches Just-in-Time (JIT) Provisioning.
                    </p>
                </div>

                <div class="grid-two-col" style="margin-bottom: 1rem;">
                    <div class="form-group">
                        <label for="provider_name">Bezeichnung des Identity Providers *</label>
                        <input
                            type="text"
                            id="provider_name"
                            name="provider_name"
                            class="form-control"
                            value="<?= e($config?->providerName ?? 'Enterprise SSO') ?>"
                            required
                            placeholder="z.B. Microsoft Entra ID oder Keycloak SSO"
                        >
                    </div>

                    <div class="form-group">
                        <label for="default_role_id">Standard-Rolle für neue SSO-Benutzer *</label>
                        <select id="default_role_id" name="default_role_id" class="form-control" required>
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= e($r->id) ?>" <?= ($config?->defaultRoleId === $r->id) ? 'selected' : '' ?>>
                                    <?= e($r->name) ?> (<?= e($r->slug) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 1rem;">
                    <label for="discovery_url">Well-Known Discovery URL / Metadata Endpoint *</label>
                    <div style="display: flex; gap: 0.5rem;">
                        <input
                            type="url"
                            id="discovery_url"
                            name="discovery_url"
                            class="form-control"
                            value="<?= e($config?->discoveryUrl ?? '') ?>"
                            placeholder="https://login.microsoftonline.com/{tenant-id}/v2.0/.well-known/openid-configuration"
                            style="flex: 1;"
                        >
                        <button type="button" id="btn-test-connection" class="btn btn-secondary" style="white-space: nowrap;">
                            <?= svg_icon('refresh') ?> Verbindung testen
                        </button>
                    </div>
                    <div id="test-connection-result" style="margin-top: 0.5rem; display: none;"></div>
                </div>

                <div class="alert alert-info" style="font-size: 0.85rem; margin-bottom: 1rem;">
                    <strong>Redirect-URI für Ihren Identity-Provider:</strong><br>
                    Tragen Sie in Microsoft Entra ID / Keycloak folgende URL als autorisierte Umleitungs-URI ein:<br>
                    <code style="display: inline-block; margin-top: 0.35rem; padding: 0.2rem 0.5rem; background: #ffffff; border-radius: 4px; border: 1px solid var(--border-color); user-select: all;">
                        <?= e($redirectUri) ?>
                    </code>
                </div>

                <div class="grid-two-col" style="margin-bottom: 1rem;">
                    <div class="form-group">
                        <label for="client_id">Client-ID (Application ID) *</label>
                        <input
                            type="text"
                            id="client_id"
                            name="client_id"
                            class="form-control"
                            value="<?= e($config?->clientId ?? '') ?>"
                            placeholder="z.B. 12345678-abcd-ef01-2345-6789abcdef01"
                        >
                    </div>

                    <div class="form-group">
                        <label for="client_secret">Client Secret (Anwendungsgeheimnis)</label>
                        <input
                            type="password"
                            id="client_secret"
                            name="client_secret"
                            class="form-control"
                            placeholder="<?= !empty($config?->clientSecretEncrypted) ? '•••••••••••• (Bereits verschlüsselt gespeichert)' : 'Geheimschlüssel eingeben' ?>"
                            autocomplete="new-password"
                        >
                        <?php if (!empty($config?->clientSecretEncrypted)): ?>
                            <small class="text-muted">Leer lassen, um den bestehenden Schlüssel beizubehalten.</small>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="scopes">OAuth Scopes</label>
                    <input
                        type="text"
                        id="scopes"
                        name="scopes"
                        class="form-control"
                        value="<?= e($config?->scopes ?? 'openid profile email') ?>"
                        placeholder="openid profile email"
                    >
                </div>
            </fieldset>

            <!-- 2. Claim-Mapping -->
            <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.5rem;">
                <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem;">
                    Claim- &amp; Rollen-Mapping
                </legend>
                <p class="text-muted" style="font-size: 0.85rem; margin-top: 0;">
                    Ordnen Sie OIDC-Token-Claims den Feldern des ServiceAnker-Benutzerkontos zu.
                </p>

                <?php
                $mapping = $config?->claimMapping ?? [];
                ?>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="claim_email">E-Mail Claim</label>
                        <input type="text" id="claim_email" name="claim_email" class="form-control" value="<?= e($mapping['email'] ?? 'email') ?>">
                    </div>
                    <div class="form-group">
                        <label for="claim_roles">Rollen Claim (optional)</label>
                        <input type="text" id="claim_roles" name="claim_roles" class="form-control" value="<?= e($mapping['roles'] ?? 'roles') ?>">
                    </div>
                </div>

                <div class="grid-two-col" style="margin-top: 0.75rem;">
                    <div class="form-group">
                        <label for="claim_first_name">Vorname Claim</label>
                        <input type="text" id="claim_first_name" name="claim_first_name" class="form-control" value="<?= e($mapping['first_name'] ?? 'given_name') ?>">
                    </div>
                    <div class="form-group">
                        <label for="claim_last_name">Nachname Claim</label>
                        <input type="text" id="claim_last_name" name="claim_last_name" class="form-control" value="<?= e($mapping['last_name'] ?? 'family_name') ?>">
                    </div>
                </div>
            </fieldset>

            <!-- 3. Globale MFA-Richtlinien -->
            <fieldset style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.5rem;">
                <legend style="font-weight: 700; font-size: 0.95rem; padding: 0 0.5rem; display: flex; align-items: center; gap: 0.4rem;">
                    <?= svg_icon('lock') ?> MFA-Erzwingung bei lokalem Login
                </legend>
                <p class="text-muted" style="font-size: 0.85rem; margin-top: 0;">
                    Legen Sie fest, für welche Benutzerrollen die Multi-Faktor-Authentifizierung (TOTP nach RFC 6238) beim lokalen Login verpflichtend vorgeschrieben ist.
                </p>

                <?php
                $enforced = $config?->enforceMfaRoles ?? [];
                ?>
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 0.75rem;">
                    <?php foreach ($roles as $r): ?>
                        <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer; padding: 0.5rem; background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius);">
                            <input
                                type="checkbox"
                                name="enforce_mfa_roles[]"
                                value="<?= e($r->slug) ?>"
                                <?= in_array($r->slug, $enforced, true) ? 'checked' : '' ?>
                                style="width: 16px; height: 16px;"
                            >
                            <span><strong><?= e($r->name) ?></strong> (<?= e($r->slug) ?>)</span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <div style="display: flex; justify-content: flex-end;">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> Sicherheitskonfiguration speichern
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnTest = document.getElementById('btn-test-connection');
    const inputUrl = document.getElementById('discovery_url');
    const resultBox = document.getElementById('test-connection-result');

    if (btnTest && inputUrl && resultBox) {
        btnTest.addEventListener('click', function() {
            const url = inputUrl.value.trim();
            if (!url) {
                resultBox.style.display = 'block';
                resultBox.className = 'alert alert-danger';
                resultBox.innerText = 'Bitte geben Sie zuerst eine Discovery-URL ein.';
                return;
            }

            btnTest.disabled = true;
            btnTest.innerText = 'Verbindung wird geprüft...';
            resultBox.style.display = 'none';

            fetch('/api/security/sso/test', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams({
                    '_csrf_token': '<?= e(\App\Core\Session::getCsrfToken()) ?>',
                    'discovery_url': url
                })
            })
            .then(res => res.json())
            .then(data => {
                btnTest.disabled = false;
                btnTest.innerHTML = '<?= svg_icon('refresh') ?> Verbindung testen';
                resultBox.style.display = 'block';

                if (data.success) {
                    resultBox.className = 'alert alert-success';
                    let html = '<strong>' + data.message + '</strong><br>';
                    if (data.details) {
                        html += '<small>Issuer: ' + (data.details.issuer || '–') + '<br>'
                             + 'Auth Endpoint: ' + (data.details.authorization_endpoint || '–') + '<br>'
                             + 'Token Endpoint: ' + (data.details.token_endpoint || '–') + '</small>';
                    }
                    resultBox.innerHTML = html;
                } else {
                    resultBox.className = 'alert alert-danger';
                    resultBox.innerText = data.message || 'Verbindung fehlgeschlagen.';
                }
            })
            .catch(err => {
                btnTest.disabled = false;
                btnTest.innerHTML = '<?= svg_icon('refresh') ?> Verbindung testen';
                resultBox.style.display = 'block';
                resultBox.className = 'alert alert-danger';
                resultBox.innerText = 'Netzwerkfehler: ' + err.message;
            });
        });
    }
});
</script>

