<?php
declare(strict_types=1);

/**
 * @var \App\Models\MailAccount|null $account
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 */

$account = $account ?? null;
$serviceCenters = $serviceCenters ?? [];
$isEdit = $account !== null;
$actionUrl = $isEdit ? "/admin/mail-accounts/{$account->id}" : '/admin/mail-accounts';
$providerType = $account?->providerType ?? \App\Enums\MailProviderType::MS_GRAPH;
?>

<div class="adm-mail-root" data-admin-mail-root>
    <div class="adm-mail-page-header">
        <div class="adm-mail-page-title-group">
            <a href="/admin/mail?tab=accounts" class="adm-mail-back-link">
                <?= svg_icon('arrow-left') ?> Zurück
            </a>
            <h2 class="mt-0 mb-0"><?= $isEdit ? 'Postfach bearbeiten' : 'Neues Postfach' ?></h2>
        </div>
    </div>

    <div id="test-connection-alert" class="adm-mail-feedback d-none"></div>

    <form action="<?= e($actionUrl) ?>" method="POST" id="form-mail-account">
        <?= \App\Core\Csrf::tokenField() ?>
        <?php if ($isEdit): ?>
            <input type="hidden" id="account_id" name="account_id" value="<?= (int) $account->id ?>">
        <?php endif; ?>

        <div class="card mb-lg">
            <div class="card-header">
                <h2>Stammdaten</h2>
            </div>
            <div class="card-body">
                <div class="adm-mail-form-grid-2">
                    <div class="form-group">
                        <label for="name">Name *</label>
                        <input type="text" id="name" name="name" class="form-control" value="<?= e($account?->name ?? '') ?>" placeholder="z. B. IT-Support" required>
                    </div>

                    <div class="form-group">
                        <label for="email_address">E-Mail-Adresse *</label>
                        <input type="email" id="email_address" name="email_address" class="form-control" value="<?= e($account?->emailAddress ?? '') ?>" placeholder="servicedesk@firma.de" required>
                    </div>

                    <div class="form-group">
                        <label for="from_name">Absendername *</label>
                        <input type="text" id="from_name" name="from_name" class="form-control" value="<?= e($account?->fromName ?? 'ServiceAnker Support') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="target_service_center_id">Service-Center *</label>
                        <select id="target_service_center_id" name="target_service_center_id" class="form-control" required>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>" <?= ($account?->targetServiceCenterId === $sc->id) ? 'selected' : '' ?>>
                                    <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?><?= $sc->isConfidential ? ' – Vertraulich' : '' ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group adm-mail-span-full mb-0">
                        <label for="default_category">Standard-Kategorie</label>
                        <input type="text" id="default_category" name="default_category" class="form-control" value="<?= e($account?->defaultCategory ?? 'E-Mail & Kommunikation') ?>">
                    </div>
                </div>

                <div class="adm-mail-divider-top">
                    <label class="d-block fw-bold">Verbindungstyp *</label>
                    <div class="adm-mail-radio-row">
                        <label class="radio-inline-label">
                            <input type="radio" name="provider_type" value="ms_graph" <?= ($providerType === \App\Enums\MailProviderType::MS_GRAPH) ? 'checked' : '' ?> id="provider_ms_graph">
                            <span>Microsoft Graph (OAuth 2.0)</span>
                        </label>
                        <label class="radio-inline-label">
                            <input type="radio" name="provider_type" value="imap_smtp" <?= ($providerType === \App\Enums\MailProviderType::IMAP_SMTP) ? 'checked' : '' ?> id="provider_imap_smtp">
                            <span>IMAP &amp; SMTP</span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-lg<?= ($providerType !== \App\Enums\MailProviderType::MS_GRAPH) ? ' d-none' : '' ?>" id="section-ms-graph">
            <div class="card-header flex-between">
                <h2>Microsoft Graph Einstellungen</h2>
                <span class="badge badge-info">OAuth 2.0</span>
            </div>
            <div class="card-body">
                <div class="adm-mail-form-grid-2">
                    <div class="form-group">
                        <label for="tenant_id">Mandanten-ID (Tenant ID) *</label>
                        <input type="text" id="tenant_id" name="tenant_id" class="form-control text-mono" value="<?= e($account?->tenantId ?? '') ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx">
                    </div>

                    <div class="form-group">
                        <label for="client_id">Anwendungs-ID (Client ID) *</label>
                        <input type="text" id="client_id" name="client_id" class="form-control text-mono" value="<?= e($account?->clientId ?? '') ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx">
                        <small class="text-muted">Erforderliche Entra-ID-Berechtigungen: <code>Mail.ReadWrite</code>, <code>Mail.Send</code></small>
                    </div>

                    <div class="form-group adm-mail-span-full">
                        <label for="client_secret">
                            Client Secret <?= $isEdit ? '' : '*' ?>
                            <?php if ($isEdit && $account->hasClientSecret()): ?>
                                <span class="badge badge-success">Gespeichert</span>
                            <?php endif; ?>
                        </label>
                        <input type="password" id="client_secret" name="client_secret" class="form-control text-mono"
                               placeholder="<?= ($isEdit && $account->hasClientSecret()) ? '•••••••••••••••••••• (Leer lassen zum Beibehalten)' : 'Client Secret eingeben' ?>">
                    </div>

                    <div class="form-group">
                        <label for="graph_mailbox_upn">Shared-Mailbox-Adresse (optional)</label>
                        <input type="text" id="graph_mailbox_upn" name="graph_mailbox_upn" class="form-control" value="<?= e($account?->graphMailboxUpn ?? '') ?>" placeholder="servicedesk@firma.de">
                    </div>

                    <div class="form-group">
                        <label for="graph_folder">Ordner</label>
                        <input type="text" id="graph_folder" name="graph_folder" class="form-control" value="<?= e($account?->graphFolder ?? 'Inbox') ?>" placeholder="Inbox">
                    </div>

                    <div class="form-group mb-0">
                        <label for="graph_post_action">Aktion nach Import</label>
                        <select id="graph_post_action" name="graph_post_action" class="form-control">
                            <option value="mark_read" <?= ($account?->graphPostAction === \App\Enums\MailPostProcessAction::MARK_READ) ? 'selected' : '' ?>>
                                Als gelesen markieren
                            </option>
                            <option value="move_to_archive" <?= ($account?->graphPostAction === \App\Enums\MailPostProcessAction::MOVE_TO_ARCHIVE) ? 'selected' : '' ?>>
                                In Archivordner verschieben
                            </option>
                            <option value="delete" <?= ($account?->graphPostAction === \App\Enums\MailPostProcessAction::DELETE) ? 'selected' : '' ?>>
                                Löschen
                            </option>
                        </select>
                    </div>

                    <div class="form-group mb-0" id="group-archive-folder">
                        <label for="graph_archive_folder">Ziel-Archivordner</label>
                        <input type="text" id="graph_archive_folder" name="graph_archive_folder" class="form-control" value="<?= e($account?->graphArchiveFolder ?? 'Archive') ?>" placeholder="Archive">
                    </div>
                </div>

                <div class="adm-mail-test-bar">
                    <button type="button" id="btn-test-graph-connection" class="btn btn-secondary">
                        Verbindung testen
                    </button>
                    <span id="test-spinner" class="text-muted d-none">
                        <?= svg_icon('spinner', ['class' => 'icon-spin']) ?> Verbindung wird geprüft...
                    </span>
                </div>
            </div>
        </div>

        <div class="card mb-lg<?= ($providerType !== \App\Enums\MailProviderType::IMAP_SMTP) ? ' d-none' : '' ?>" id="section-imap-smtp">
            <div class="card-header">
                <h2>IMAP- &amp; SMTP-Einstellungen</h2>
            </div>
            <div class="card-body">
                <h3 class="adm-mail-subsection-title">Eingehende E-Mails (IMAP)</h3>
                <div class="adm-mail-form-grid-server">
                    <div class="form-group">
                        <label for="imap_host">IMAP-Server *</label>
                        <input type="text" id="imap_host" name="imap_host" class="form-control" value="<?= e($account?->imapHost ?? '') ?>" placeholder="imap.firma.de">
                    </div>
                    <div class="form-group">
                        <label for="imap_port">Port</label>
                        <input type="number" id="imap_port" name="imap_port" class="form-control" value="<?= (int) ($account?->imapPort ?? 993) ?>">
                    </div>
                    <div class="form-group">
                        <label for="imap_encryption">Verschlüsselung</label>
                        <select id="imap_encryption" name="imap_encryption" class="form-control">
                            <option value="ssl" <?= ($account?->imapEncryption === 'ssl') ? 'selected' : '' ?>>SSL / TLS (993)</option>
                            <option value="starttls" <?= ($account?->imapEncryption === 'starttls') ? 'selected' : '' ?>>STARTTLS (143)</option>
                            <option value="none" <?= ($account?->imapEncryption === 'none') ? 'selected' : '' ?>>Keine</option>
                        </select>
                    </div>
                </div>
                <div class="adm-mail-form-grid-2">
                    <div class="form-group mb-0">
                        <label for="imap_username">Benutzername</label>
                        <input type="text" id="imap_username" name="imap_username" class="form-control" value="<?= e($account?->imapUsername ?? '') ?>">
                    </div>
                    <div class="form-group mb-0">
                        <label for="imap_password">
                            Passwort
                            <?php if ($isEdit && $account->hasImapPassword()): ?>
                                <span class="badge badge-success">Gespeichert</span>
                            <?php endif; ?>
                        </label>
                        <input type="password" id="imap_password" name="imap_password" class="form-control"
                               placeholder="<?= ($isEdit && $account->hasImapPassword()) ? '•••••••• (Leer lassen zum Beibehalten)' : 'Passwort eingeben' ?>">
                    </div>
                </div>

                <h3 class="adm-mail-subsection-title adm-mail-subsection-spaced">Ausgehende E-Mails (SMTP)</h3>
                <div class="adm-mail-form-grid-server">
                    <div class="form-group">
                        <label for="smtp_host">SMTP-Server *</label>
                        <input type="text" id="smtp_host" name="smtp_host" class="form-control" value="<?= e($account?->smtpHost ?? '') ?>" placeholder="smtp.firma.de">
                    </div>
                    <div class="form-group">
                        <label for="smtp_port">Port</label>
                        <input type="number" id="smtp_port" name="smtp_port" class="form-control" value="<?= (int) ($account?->smtpPort ?? 587) ?>">
                    </div>
                    <div class="form-group">
                        <label for="smtp_encryption">Verschlüsselung</label>
                        <select id="smtp_encryption" name="smtp_encryption" class="form-control">
                            <option value="starttls" <?= ($account?->smtpEncryption === 'starttls') ? 'selected' : '' ?>>STARTTLS (587)</option>
                            <option value="ssl" <?= ($account?->smtpEncryption === 'ssl') ? 'selected' : '' ?>>SSL / TLS (465)</option>
                            <option value="none" <?= ($account?->smtpEncryption === 'none') ? 'selected' : '' ?>>Keine (25)</option>
                        </select>
                    </div>
                </div>
                <div class="adm-mail-form-grid-2">
                    <div class="form-group mb-0">
                        <label for="smtp_username">Benutzername</label>
                        <input type="text" id="smtp_username" name="smtp_username" class="form-control" value="<?= e($account?->smtpUsername ?? '') ?>">
                    </div>
                    <div class="form-group mb-0">
                        <label for="smtp_password">
                            Passwort
                            <?php if ($isEdit && $account->hasSmtpPassword()): ?>
                                <span class="badge badge-success">Gespeichert</span>
                            <?php endif; ?>
                        </label>
                        <input type="password" id="smtp_password" name="smtp_password" class="form-control"
                               placeholder="<?= ($isEdit && $account->hasSmtpPassword()) ? '•••••••• (Leer lassen zum Beibehalten)' : 'Passwort eingeben' ?>">
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header">
                <h2>Betriebsoptionen</h2>
            </div>
            <div class="card-body">
                <div class="adm-mail-check-stack">
                    <label class="adm-mail-check-label">
                        <input type="checkbox" name="is_ingest_enabled" value="1" <?= ($account?->isIngestEnabled ?? true) ? 'checked' : '' ?>>
                        <span>Eingehende E-Mails abrufen</span>
                    </label>

                    <label class="adm-mail-check-label">
                        <input type="checkbox" name="is_outbound_enabled" value="1" <?= ($account?->isOutboundEnabled ?? true) ? 'checked' : '' ?>>
                        <span>Ausgehenden E-Mail-Versand aktivieren</span>
                    </label>

                    <label class="adm-mail-check-label">
                        <input type="checkbox" name="is_default_outbound" value="1" <?= ($account?->isDefaultOutbound ?? false) ? 'checked' : '' ?>>
                        <span>Als Standard-Absender nutzen (wenn kein Service-Center-spezifisches Postfach hinterlegt ist)</span>
                    </label>

                    <label class="adm-mail-check-label">
                        <input type="checkbox" name="import_attachments" value="1" <?= ($account?->importAttachments ?? true) ? 'checked' : '' ?>>
                        <span>Dateianhänge importieren</span>
                    </label>
                </div>
            </div>
        </div>

        <div class="form-actions-end">
            <a href="/admin/mail?tab=accounts" class="btn btn-secondary">Abbrechen</a>
            <button type="submit" class="btn btn-primary">
                <?= svg_icon('save') ?> <?= $isEdit ? 'Speichern' : 'Postfach anlegen' ?>
            </button>
        </div>
    </form>
</div>
