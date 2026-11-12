<?php
declare(strict_types=1);

/**
 * @var \App\Models\OidcConfig|null $config
 * @var list<\App\Models\Role> $roles
 * @var string $redirectUri
 */
?>
<div data-admin-users-rbac="true">
    <div class="adm-sso-toolbar">
        <a href="/admin/settings" class="btn btn-sm btn-outline">
            <?= svg_icon('arrow-left') ?> Systemeinstellungen
        </a>
    </div>

    <div class="card mb-lg">
        <div class="card-header">
            <h2>OpenID Connect (OIDC) Single Sign-On &amp; MFA-Richtlinien</h2>
        </div>

        <div class="card-body">
            <form id="sso-config-form" method="post" action="/admin/security/sso" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <!-- 1. SSO Grundkonfiguration -->
                <fieldset class="adm-sso-fieldset">
                    <legend class="adm-sso-legend">
                        <?= svg_icon('shield') ?> OIDC Provider Konfiguration
                    </legend>

                    <div class="form-group adm-sso-section-gap">
                        <label class="adm-sso-check-label">
                            <input type="checkbox" name="is_enabled" value="1" <?= ($config?->isEnabled ?? false) ? 'checked' : '' ?>>
                            <span>OpenID Connect Single Sign-On (SSO) für ServiceAnker aktivieren</span>
                        </label>
                    </div>

                    <div class="grid-two-col adm-sso-section-gap">
                        <div class="form-group">
                            <label for="provider_name">Bezeichnung des Identity Providers *</label>
                            <input
                                type="text"
                                id="provider_name"
                                name="provider_name"
                                class="form-control"
                                value="<?= e((string) ($config?->providerName ?? 'Enterprise SSO')) ?>"
                                required
                                placeholder="z. B. Microsoft Entra ID oder Keycloak SSO"
                            >
                        </div>

                        <div class="form-group">
                            <label for="default_role_id">Standard-Rolle für neue SSO-Benutzer *</label>
                            <select id="default_role_id" name="default_role_id" class="form-control" required>
                                <?php foreach ($roles as $r): ?>
                                    <option value="<?= (int) $r->id ?>" <?= ($config?->defaultRoleId === $r->id) ? 'selected' : '' ?>>
                                        <?= e((string) $r->name) ?> (<?= e((string) $r->slug) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group adm-sso-section-gap">
                        <label for="discovery_url">Well-Known Discovery URL / Metadata Endpoint *</label>
                        <div class="adm-sso-url-row">
                            <input
                                type="url"
                                id="discovery_url"
                                name="discovery_url"
                                class="form-control adm-sso-url-input"
                                value="<?= e((string) ($config?->discoveryUrl ?? '')) ?>"
                                placeholder="https://login.microsoftonline.com/{tenant-id}/v2.0/.well-known/openid-configuration"
                            >
                            <button type="button" id="btn-test-connection" class="btn btn-secondary">
                                <?= svg_icon('refresh') ?> <span data-btn-label>Verbindung testen</span>
                            </button>
                        </div>
                        <div id="test-connection-result" class="d-none"></div>
                    </div>

                    <div class="adm-sso-redirect-box">
                        <strong>Redirect-URI für deinen Identity-Provider:</strong>
                        <div class="text-muted">Trage in Microsoft Entra ID, Keycloak oder Okta folgende autorisierte Umleitungs-URI ein:</div>
                        <div class="adm-sso-redirect-row">
                            <code id="sso-redirect-uri" class="adm-sso-redirect-code"><?= e((string) $redirectUri) ?></code>
                            <button type="button" class="btn btn-sm btn-outline" data-copy-target="sso-redirect-uri" title="Redirect-URI kopieren">
                                <?= svg_icon('copy') ?> Kopieren
                            </button>
                        </div>
                    </div>

                    <div class="grid-two-col adm-sso-section-gap">
                        <div class="form-group">
                            <label for="client_id">Client-ID (Application ID) *</label>
                            <input
                                type="text"
                                id="client_id"
                                name="client_id"
                                class="form-control"
                                value="<?= e((string) ($config?->clientId ?? '')) ?>"
                                placeholder="z. B. 12345678-abcd-ef01-2345-6789abcdef01"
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

                    <div class="form-group mb-0">
                        <label for="scopes">OAuth Scopes</label>
                        <input
                            type="text"
                            id="scopes"
                            name="scopes"
                            class="form-control"
                            value="<?= e((string) ($config?->scopes ?? 'openid profile email')) ?>"
                            placeholder="openid profile email"
                        >
                    </div>
                </fieldset>

                <!-- 2. Claim-Mapping -->
                <fieldset class="adm-sso-fieldset">
                    <legend class="adm-sso-legend">
                        Claim- &amp; Rollen-Mapping
                    </legend>

                    <?php $mapping = $config?->claimMapping ?? []; ?>
                    <div class="grid-two-col">
                        <div class="form-group">
                            <label for="claim_email">E-Mail Claim</label>
                            <input type="text" id="claim_email" name="claim_email" class="form-control" value="<?= e((string) ($mapping['email'] ?? 'email')) ?>">
                        </div>
                        <div class="form-group">
                            <label for="claim_roles">Rollen Claim (optional)</label>
                            <input type="text" id="claim_roles" name="claim_roles" class="form-control" value="<?= e((string) ($mapping['roles'] ?? 'roles')) ?>">
                        </div>
                    </div>

                    <div class="grid-two-col adm-sso-grid-spaced">
                        <div class="form-group">
                            <label for="claim_first_name">Vorname Claim</label>
                            <input type="text" id="claim_first_name" name="claim_first_name" class="form-control" value="<?= e((string) ($mapping['first_name'] ?? 'given_name')) ?>">
                        </div>
                        <div class="form-group">
                            <label for="claim_last_name">Nachname Claim</label>
                            <input type="text" id="claim_last_name" name="claim_last_name" class="form-control" value="<?= e((string) ($mapping['last_name'] ?? 'family_name')) ?>">
                        </div>
                    </div>
                </fieldset>

                <!-- 3. Globale MFA-Richtlinien -->
                <fieldset class="adm-sso-fieldset">
                    <legend class="adm-sso-legend">
                        <?= svg_icon('lock') ?> MFA-Erzwingung bei lokalem Login (TOTP nach RFC 6238)
                    </legend>

                    <?php $enforced = $config?->enforceMfaRoles ?? []; ?>
                    <div class="adm-sso-roles-grid">
                        <?php foreach ($roles as $r): ?>
                            <label class="adm-sso-role-option">
                                <input
                                    type="checkbox"
                                    name="enforce_mfa_roles[]"
                                    value="<?= e((string) $r->slug) ?>"
                                    <?= in_array($r->slug, $enforced, true) ? 'checked' : '' ?>
                                >
                                <span><strong><?= e((string) $r->name) ?></strong> (<?= e((string) $r->slug) ?>)</span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <div class="form-actions-end">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('check') ?> Sicherheitskonfiguration speichern
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
