<?php
declare(strict_types=1);

/**
 * @var \App\Models\MailAccount|null $account
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var string|null $prefillEmail
 */

$account        = $account ?? null;
$serviceCenters = $serviceCenters ?? [];
$prefillEmail   = is_string($prefillEmail ?? null) ? $prefillEmail : '';
$isEdit         = $account !== null;
$actionUrl      = $isEdit ? "/admin/mail-accounts/{$account->id}" : '/admin/mail-accounts';
$providerType   = $account?->providerType ?? \App\Enums\MailProviderType::MS_GRAPH;
?>

<div class="adm-mail-root" data-admin-mail-root>
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <a href="/admin/mail?tab=accounts" class="btn btn-outline btn-sm">
                <?= svg_icon('arrow-left') ?> <?= _e('emails.admin.toolbar.back') ?>
            </a>
        </div>
    </div>

    <div id="test-connection-alert" class="adm-mail-feedback is-hidden"></div>

    <form action="<?= e($actionUrl) ?>" method="POST" id="form-mail-account">
        <?= \App\Core\Csrf::tokenField() ?>
        <?php if ($isEdit): ?>
            <input type="hidden" id="account_id" name="account_id" value="<?= (int) $account->id ?>">
        <?php endif; ?>

        <div class="card mb-lg">
            <div class="card-header">
                <h2><?= _e('emails.admin.account_form.card_master_data') ?></h2>
            </div>
            <div class="card-body">
                <div class="adm-mail-form-grid-2">
                    <div class="form-group">
                        <label for="name"><?= _e('emails.admin.account_form.name_label') ?></label>
                        <input type="text" id="name" name="name" class="form-control" value="<?= e($account?->name ?? '') ?>" placeholder="<?= _e('emails.admin.account_form.name_ph') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="email_address"><?= _e('emails.admin.account_form.email_label') ?></label>
                        <input type="email" id="email_address" name="email_address" class="form-control" value="<?= e($account?->emailAddress ?? $prefillEmail) ?>" placeholder="<?= _e('emails.admin.account_form.email_ph') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="from_name"><?= _e('emails.admin.account_form.from_name_label') ?></label>
                        <input type="text" id="from_name" name="from_name" class="form-control" value="<?= e($account?->fromName ?? __('emails.admin.account_form.from_name_default')) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="target_service_center_id"><?= _e('emails.admin.account_form.center_label') ?></label>
                        <select id="target_service_center_id" name="target_service_center_id" class="form-control" required>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>" <?= ($account?->targetServiceCenterId === $sc->id) ? 'selected' : '' ?>>
                                    <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?><?= $sc->isConfidential ? _e('emails.admin.account_form.center_confidential') : '' ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group adm-mail-span-full mb-none">
                        <label for="default_category"><?= _e('emails.admin.account_form.default_category_label') ?></label>
                        <input type="text" id="default_category" name="default_category" class="form-control" value="<?= e($account?->defaultCategory ?? __('emails.admin.account_form.default_category_default')) ?>">
                    </div>
                </div>

                <div class="adm-mail-divider-top">
                    <label class="is-block text-bold"><?= _e('emails.admin.account_form.provider_label') ?></label>
                    <div class="adm-mail-radio-row">
                        <label class="radio-inline-label">
                            <input type="radio" name="provider_type" value="ms_graph" <?= ($providerType === \App\Enums\MailProviderType::MS_GRAPH) ? 'checked' : '' ?> id="provider_ms_graph">
                            <span><?= _e('emails.admin.account_form.provider_ms_graph') ?></span>
                        </label>
                        <label class="radio-inline-label">
                            <input type="radio" name="provider_type" value="imap_smtp" <?= ($providerType === \App\Enums\MailProviderType::IMAP_SMTP) ? 'checked' : '' ?> id="provider_imap_smtp">
                            <span><?= _e('emails.admin.account_form.provider_imap_smtp') ?></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-lg<?= ($providerType !== \App\Enums\MailProviderType::MS_GRAPH) ? ' is-hidden' : '' ?>" id="section-ms-graph">
            <div class="card-header flex-between">
                <h2><?= _e('emails.admin.account_form.card_ms_graph') ?></h2>
                <span class="badge badge-info"><?= _e('emails.admin.account_form.oauth_badge') ?></span>
            </div>
            <div class="card-body">
                <div class="adm-mail-form-grid-2">
                    <div class="form-group">
                        <label for="tenant_id"><?= _e('emails.admin.account_form.tenant_id_label') ?></label>
                        <input type="text" id="tenant_id" name="tenant_id" class="form-control text-mono" value="<?= e($account?->tenantId ?? '') ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx">
                    </div>

                    <div class="form-group">
                        <label for="client_id"><?= _e('emails.admin.account_form.client_id_label') ?></label>
                        <input type="text" id="client_id" name="client_id" class="form-control text-mono" value="<?= e($account?->clientId ?? '') ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx">
                        <small class="text-muted"><?= _e('emails.admin.account_form.entra_permissions_prefix') ?> <code>Mail.ReadWrite</code>, <code>Mail.Send</code></small>
                    </div>

                    <div class="form-group adm-mail-span-full">
                        <label for="client_secret">
                            <?= _e('emails.admin.account_form.client_secret_label') ?> <?= $isEdit ? '' : '*' ?>
                            <?php if ($isEdit && $account->hasClientSecret()): ?>
                                <span class="badge badge-success"><?= _e('emails.admin.account_form.saved_badge') ?></span>
                            <?php endif; ?>
                        </label>
                        <input type="password" id="client_secret" name="client_secret" class="form-control text-mono"
                               placeholder="<?= ($isEdit && $account->hasClientSecret()) ? _e('emails.admin.account_form.secret_keep_ph') : _e('emails.admin.account_form.secret_enter_ph') ?>">
                    </div>

                    <div class="form-group">
                        <label for="graph_mailbox_upn"><?= _e('emails.admin.account_form.shared_mailbox_label') ?></label>
                        <input type="text" id="graph_mailbox_upn" name="graph_mailbox_upn" class="form-control" value="<?= e($account?->graphMailboxUpn ?? '') ?>" placeholder="<?= _e('emails.admin.account_form.email_ph') ?>">
                    </div>

                    <div class="form-group">
                        <label for="graph_folder"><?= _e('emails.admin.account_form.folder_label') ?></label>
                        <input type="text" id="graph_folder" name="graph_folder" class="form-control" value="<?= e($account?->graphFolder ?? 'Inbox') ?>" placeholder="Inbox">
                    </div>

                    <div class="form-group mb-none">
                        <label for="graph_post_action"><?= _e('emails.admin.account_form.post_action_label') ?></label>
                        <select id="graph_post_action" name="graph_post_action" class="form-control">
                            <option value="mark_read" <?= ($account?->graphPostAction === \App\Enums\MailPostProcessAction::MARK_READ) ? 'selected' : '' ?>>
                                <?= _e('emails.admin.account_form.action_mark_read') ?>
                            </option>
                            <option value="move_to_archive" <?= ($account?->graphPostAction === \App\Enums\MailPostProcessAction::MOVE_TO_ARCHIVE) ? 'selected' : '' ?>>
                                <?= _e('emails.admin.account_form.action_move_archive') ?>
                            </option>
                            <option value="delete" <?= ($account?->graphPostAction === \App\Enums\MailPostProcessAction::DELETE) ? 'selected' : '' ?>>
                                <?= _e('emails.admin.account_form.action_delete') ?>
                            </option>
                        </select>
                    </div>

                    <div class="form-group mb-none" id="group-archive-folder">
                        <label for="graph_archive_folder"><?= _e('emails.admin.account_form.archive_folder_label') ?></label>
                        <input type="text" id="graph_archive_folder" name="graph_archive_folder" class="form-control" value="<?= e($account?->graphArchiveFolder ?? 'Archive') ?>" placeholder="Archive">
                    </div>
                </div>

                <div class="adm-mail-test-bar">
                    <button type="button" id="btn-test-graph-connection" class="btn btn-secondary">
                        <?= _e('emails.admin.account_form.btn_test_connection') ?>
                    </button>
                    <span id="test-spinner" class="text-muted is-hidden">
                        <?= svg_icon('spinner', ['class' => 'icon-spin']) ?> <?= _e('emails.admin.account_form.testing_connection') ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="card mb-lg<?= ($providerType !== \App\Enums\MailProviderType::IMAP_SMTP) ? ' is-hidden' : '' ?>" id="section-imap-smtp">
            <div class="card-header">
                <h2><?= _e('emails.admin.account_form.card_imap_smtp') ?></h2>
            </div>
            <div class="card-body">
                <h3 class="adm-mail-subsection-title"><?= _e('emails.admin.account_form.imap_section') ?></h3>
                <div class="adm-mail-form-grid-server">
                    <div class="form-group">
                        <label for="imap_host"><?= _e('emails.admin.account_form.imap_host_label') ?></label>
                        <input type="text" id="imap_host" name="imap_host" class="form-control" value="<?= e($account?->imapHost ?? '') ?>" placeholder="<?= _e('emails.admin.account_form.imap_host_ph') ?>">
                    </div>
                    <div class="form-group">
                        <label for="imap_port"><?= _e('emails.admin.account_form.port_label') ?></label>
                        <input type="number" id="imap_port" name="imap_port" class="form-control" value="<?= (int) ($account?->imapPort ?? 993) ?>">
                    </div>
                    <div class="form-group">
                        <label for="imap_encryption"><?= _e('emails.admin.account_form.encryption_label') ?></label>
                        <select id="imap_encryption" name="imap_encryption" class="form-control">
                            <option value="ssl" <?= ($account?->imapEncryption === 'ssl') ? 'selected' : '' ?>><?= _e('emails.admin.account_form.enc_ssl_993') ?></option>
                            <option value="starttls" <?= ($account?->imapEncryption === 'starttls') ? 'selected' : '' ?>><?= _e('emails.admin.account_form.enc_starttls_143') ?></option>
                            <option value="none" <?= ($account?->imapEncryption === 'none') ? 'selected' : '' ?>><?= _e('emails.admin.account_form.enc_none') ?></option>
                        </select>
                    </div>
                </div>
                <div class="adm-mail-form-grid-2">
                    <div class="form-group mb-none">
                        <label for="imap_username"><?= _e('emails.admin.account_form.username_label') ?></label>
                        <input type="text" id="imap_username" name="imap_username" class="form-control" value="<?= e($account?->imapUsername ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="imap_password">
                            <?= _e('emails.admin.account_form.password_label') ?>
                            <?php if ($isEdit && $account->hasImapPassword()): ?>
                                <span class="badge badge-success"><?= _e('emails.admin.account_form.saved_badge') ?></span>
                            <?php endif; ?>
                        </label>
                        <input type="password" id="imap_password" name="imap_password" class="form-control"
                               placeholder="<?= ($isEdit && $account->hasImapPassword()) ? _e('emails.admin.account_form.password_keep_ph') : _e('emails.admin.account_form.password_enter_ph') ?>">
                    </div>
                </div>

                <h3 class="adm-mail-subsection-title adm-mail-subsection-spaced"><?= _e('emails.admin.account_form.smtp_section') ?></h3>
                <div class="adm-mail-form-grid-server">
                    <div class="form-group">
                        <label for="smtp_host"><?= _e('emails.admin.account_form.smtp_host_label') ?></label>
                        <input type="text" id="smtp_host" name="smtp_host" class="form-control" value="<?= e($account?->smtpHost ?? '') ?>" placeholder="<?= _e('emails.admin.account_form.smtp_host_ph') ?>">
                    </div>
                    <div class="form-group">
                        <label for="smtp_port"><?= _e('emails.admin.account_form.port_label') ?></label>
                        <input type="number" id="smtp_port" name="smtp_port" class="form-control" value="<?= (int) ($account?->smtpPort ?? 587) ?>">
                    </div>
                    <div class="form-group">
                        <label for="smtp_encryption"><?= _e('emails.admin.account_form.encryption_label') ?></label>
                        <select id="smtp_encryption" name="smtp_encryption" class="form-control">
                            <option value="starttls" <?= ($account?->smtpEncryption === 'starttls') ? 'selected' : '' ?>><?= _e('emails.admin.account_form.enc_starttls_587') ?></option>
                            <option value="ssl" <?= ($account?->smtpEncryption === 'ssl') ? 'selected' : '' ?>><?= _e('emails.admin.account_form.enc_ssl_465') ?></option>
                            <option value="none" <?= ($account?->smtpEncryption === 'none') ? 'selected' : '' ?>><?= _e('emails.admin.account_form.enc_none_25') ?></option>
                        </select>
                    </div>
                </div>
                <div class="adm-mail-form-grid-2">
                    <div class="form-group mb-none">
                        <label for="smtp_username"><?= _e('emails.admin.account_form.username_label') ?></label>
                        <input type="text" id="smtp_username" name="smtp_username" class="form-control" value="<?= e($account?->smtpUsername ?? '') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="smtp_password">
                            <?= _e('emails.admin.account_form.password_label') ?>
                            <?php if ($isEdit && $account->hasSmtpPassword()): ?>
                                <span class="badge badge-success"><?= _e('emails.admin.account_form.saved_badge') ?></span>
                            <?php endif; ?>
                        </label>
                        <input type="password" id="smtp_password" name="smtp_password" class="form-control"
                               placeholder="<?= ($isEdit && $account->hasSmtpPassword()) ? _e('emails.admin.account_form.password_keep_ph') : _e('emails.admin.account_form.password_enter_ph') ?>">
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header">
                <h2><?= _e('emails.admin.account_form.card_options') ?></h2>
            </div>
            <div class="card-body">
                <div class="adm-mail-check-stack">
                    <label class="adm-mail-check-label">
                        <input type="checkbox" name="is_ingest_enabled" value="1" <?= ($account?->isIngestEnabled ?? true) ? 'checked' : '' ?>>
                        <span><?= _e('emails.admin.account_form.opt_ingest') ?></span>
                    </label>

                    <label class="adm-mail-check-label">
                        <input type="checkbox" name="is_outbound_enabled" value="1" <?= ($account?->isOutboundEnabled ?? true) ? 'checked' : '' ?>>
                        <span><?= _e('emails.admin.account_form.opt_outbound') ?></span>
                    </label>

                    <label class="adm-mail-check-label">
                        <input type="checkbox" name="is_default_outbound" value="1" <?= ($account?->isDefaultOutbound ?? false) ? 'checked' : '' ?>>
                        <span><?= _e('emails.admin.account_form.opt_default_outbound') ?></span>
                    </label>

                    <label class="adm-mail-check-label">
                        <input type="checkbox" name="import_attachments" value="1" <?= ($account?->importAttachments ?? true) ? 'checked' : '' ?>>
                        <span><?= _e('emails.admin.account_form.opt_attachments') ?></span>
                    </label>
                </div>

                <?php $currentAuthMode = $account?->authCheckMode->value ?? 'off'; ?>
                <div class="adm-mail-form-grid-2 mt-md">
                    <div class="form-group mb-none">
                        <label for="auth_check_mode"><?= _e('emails.admin.account_form.auth_check_mode_label') ?></label>
                        <select id="auth_check_mode" name="auth_check_mode" class="form-control">
                            <?php foreach (\App\Enums\MailAuthCheckMode::cases() as $modeCase): ?>
                                <option value="<?= e($modeCase->value) ?>" <?= ($currentAuthMode === $modeCase->value) ? 'selected' : '' ?>>
                                    <?= e($modeCase->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="form-hint"><?= _e('emails.admin.account_form.auth_check_mode_help') ?></small>
                    </div>
                    <div class="form-group mb-none">
                        <label for="trusted_authserv_id"><?= _e('emails.admin.account_form.trusted_authserv_label') ?></label>
                        <input type="text" id="trusted_authserv_id" name="trusted_authserv_id" class="form-control"
                               value="<?= e($account?->trustedAuthservId ?? '') ?>"
                               placeholder="<?= _e('emails.admin.account_form.trusted_authserv_ph') ?>">
                        <small class="form-hint"><?= _e('emails.admin.account_form.trusted_authserv_help') ?></small>
                    </div>
                </div>
            </div>
        </div>

        <div class="form-actions-end">
            <a href="/admin/mail?tab=accounts" class="btn btn-secondary"><?= _e('emails.admin.account_form.btn_cancel') ?></a>
            <button type="submit" class="btn btn-primary">
                <?= svg_icon('save') ?> <?= $isEdit ? _e('emails.admin.account_form.btn_save') : _e('emails.admin.account_form.btn_create') ?>
            </button>
        </div>
    </form>
</div>
