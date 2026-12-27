<?php
declare(strict_types=1);

/**
 * @var \App\Models\OidcConfig|null $config
 * @var list<\App\Models\Role> $roles
 * @var string $redirectUri
 */
$canManageSso = !is_revisor() && \App\Core\Session::hasPermission('auth_security.manage');
$canViewSettings = \App\Core\Session::hasPermission('system.settings');
$disabledAttr = $canManageSso ? '' : ' disabled';
?>
<div data-admin-users-rbac="true">
    <?php if ($canViewSettings): ?>
        <div class="adm-sso-toolbar">
            <a href="/admin/settings/platform" class="btn btn-sm btn-outline">
                <?= svg_icon('arrow-left') ?> <?= _e('admin_settings.common.system_settings') ?>
            </a>
        </div>
    <?php endif; ?>

    <div class="card mb-lg">
        <div class="card-body">
            <form id="sso-config-form" method="post" action="/admin/security/sso" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <!-- 1. SSO Grundkonfiguration -->
                <fieldset class="adm-sso-fieldset">
                    <legend class="adm-sso-legend">
                        <?= svg_icon('shield') ?> <?= _e('admin_settings.sso.provider_legend') ?>
                    </legend>

                    <div class="form-group adm-sso-section-gap">
                        <label class="adm-sso-check-label">
                            <input type="checkbox" name="is_enabled" value="1" <?= ($config?->isEnabled ?? false) ? 'checked' : '' ?><?= $disabledAttr ?>>
                            <span><?= _e('admin_settings.sso.enable_sso_label') ?></span>
                        </label>
                    </div>

                    <div class="grid-two-col adm-sso-section-gap">
                        <div class="form-group">
                            <label for="provider_name"><?= _e('admin_settings.sso.provider_name_label') ?></label>
                            <input
                                type="text"
                                id="provider_name"
                                name="provider_name"
                                class="form-control"
                                value="<?= e((string) ($config?->providerName ?? 'Enterprise SSO')) ?>"
                                required
                                placeholder="<?= _e('admin_settings.sso.provider_name_placeholder') ?>"<?= $disabledAttr ?>
                            >
                        </div>

                        <div class="form-group">
                            <label for="default_role_id"><?= _e('admin_settings.sso.default_role_label') ?></label>
                            <select id="default_role_id" name="default_role_id" class="form-control" required<?= $disabledAttr ?>>
                                <?php foreach ($roles as $r): ?>
                                    <option value="<?= (int) $r->id ?>" <?= ($config?->defaultRoleId === $r->id) ? 'selected' : '' ?>>
                                        <?= e((string) $r->name) ?> (<?= e((string) $r->slug) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group adm-sso-section-gap">
                        <label for="discovery_url"><?= _e('admin_settings.sso.discovery_url_label') ?></label>
                        <div class="adm-sso-url-row">
                            <input
                                type="url"
                                id="discovery_url"
                                name="discovery_url"
                                class="form-control adm-sso-url-input"
                                value="<?= e((string) ($config?->discoveryUrl ?? '')) ?>"
                                placeholder="https://login.microsoftonline.com/{tenant-id}/v2.0/.well-known/openid-configuration"<?= $disabledAttr ?>
                            >
                            <?php if ($canManageSso): ?>
                                <button type="button" id="btn-test-connection" class="btn btn-secondary">
                                    <?= svg_icon('refresh') ?> <span data-btn-label><?= _e('admin_settings.sso.test_conn_btn') ?></span>
                                </button>
                            <?php endif; ?>
                        </div>
                        <div id="test-connection-result" class="is-hidden"></div>
                    </div>

                    <div class="adm-sso-redirect-box">
                        <strong><?= _e('admin_settings.sso.redirect_uri_title') ?></strong>
                        <div class="text-muted"><?= _e('admin_settings.sso.redirect_uri_desc') ?></div>
                        <div class="adm-sso-redirect-row">
                            <code id="sso-redirect-uri" class="adm-sso-redirect-code"><?= e((string) $redirectUri) ?></code>
                            <button type="button" class="btn btn-sm btn-outline" data-copy-target="sso-redirect-uri" title="<?= _e('admin_settings.sso.copy_redirect_title') ?>">
                                <?= svg_icon('copy') ?> <?= _e('admin_settings.common.copy') ?>
                            </button>
                        </div>
                    </div>

                    <div class="grid-two-col adm-sso-section-gap">
                        <div class="form-group">
                            <label for="client_id"><?= _e('admin_settings.sso.client_id_label') ?></label>
                            <input
                                type="text"
                                id="client_id"
                                name="client_id"
                                class="form-control"
                                value="<?= e((string) ($config?->clientId ?? '')) ?>"
                                placeholder="<?= _e('admin_settings.sso.client_id_placeholder') ?>"<?= $disabledAttr ?>
                            >
                        </div>

                        <div class="form-group">
                            <label for="client_secret"><?= _e('admin_settings.sso.client_secret_label') ?></label>
                            <input
                                type="password"
                                id="client_secret"
                                name="client_secret"
                                class="form-control"
                                placeholder="<?= !empty($config?->clientSecretEncrypted) ? _e('admin_settings.sso.client_secret_saved') : _e('admin_settings.sso.client_secret_placeholder') ?>"
                                autocomplete="new-password"<?= $disabledAttr ?>
                            >
                            <?php if (!empty($config?->clientSecretEncrypted)): ?>
                                <small class="text-muted"><?= _e('admin_settings.sso.client_secret_hint') ?></small>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-group mb-none">
                        <label for="scopes"><?= _e('admin_settings.sso.scopes_label') ?></label>
                        <input
                            type="text"
                            id="scopes"
                            name="scopes"
                            class="form-control"
                            value="<?= e((string) ($config?->scopes ?? 'openid profile email')) ?>"
                            placeholder="openid profile email"<?= $disabledAttr ?>
                        >
                    </div>
                </fieldset>

                <!-- 2. Claim-Mapping -->
                <fieldset class="adm-sso-fieldset">
                    <legend class="adm-sso-legend">
                        <?= _e('admin_settings.sso.claim_legend') ?>
                    </legend>

                    <?php $mapping = $config?->claimMapping ?? []; ?>
                    <div class="grid-two-col">
                        <div class="form-group">
                            <label for="claim_email"><?= _e('admin_settings.sso.claim_email') ?></label>
                            <input type="text" id="claim_email" name="claim_email" class="form-control" value="<?= e((string) ($mapping['email'] ?? 'email')) ?>"<?= $disabledAttr ?>>
                        </div>
                        <div class="form-group">
                            <label for="claim_roles"><?= _e('admin_settings.sso.claim_roles') ?></label>
                            <input type="text" id="claim_roles" name="claim_roles" class="form-control" value="<?= e((string) ($mapping['roles'] ?? 'roles')) ?>"<?= $disabledAttr ?>>
                        </div>
                    </div>

                    <div class="grid-two-col adm-sso-grid-spaced">
                        <div class="form-group">
                            <label for="claim_first_name"><?= _e('admin_settings.sso.claim_first_name') ?></label>
                            <input type="text" id="claim_first_name" name="claim_first_name" class="form-control" value="<?= e((string) ($mapping['first_name'] ?? 'given_name')) ?>"<?= $disabledAttr ?>>
                        </div>
                        <div class="form-group">
                            <label for="claim_last_name"><?= _e('admin_settings.sso.claim_last_name') ?></label>
                            <input type="text" id="claim_last_name" name="claim_last_name" class="form-control" value="<?= e((string) ($mapping['last_name'] ?? 'family_name')) ?>"<?= $disabledAttr ?>>
                        </div>
                    </div>
                </fieldset>

                <!-- 3. Globale MFA-Richtlinien -->
                <fieldset class="adm-sso-fieldset">
                    <legend class="adm-sso-legend">
                        <?= svg_icon('lock') ?> <?= _e('admin_settings.sso.mfa_legend') ?>
                    </legend>

                    <?php $enforced = $config?->enforceMfaRoles ?? []; ?>
                    <div class="adm-sso-roles-grid">
                        <?php foreach ($roles as $r): ?>
                            <label class="adm-sso-role-option">
                                <input
                                    type="checkbox"
                                    name="enforce_mfa_roles[]"
                                    value="<?= e((string) $r->slug) ?>"
                                    <?= in_array($r->slug, $enforced, true) ? 'checked' : '' ?><?= $disabledAttr ?>
                                >
                                <span><strong><?= e((string) $r->name) ?></strong> (<?= e((string) $r->slug) ?>)</span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <?php if ($canManageSso): ?>
                    <div class="form-actions-end">
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('check') ?> <?= _e('admin_settings.sso.save_btn') ?>
                        </button>
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>
