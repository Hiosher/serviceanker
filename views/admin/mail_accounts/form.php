<?php
/**
 * @var \App\Models\MailAccount|null $account
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 */

$isEdit = $account !== null;
$actionUrl = $isEdit ? "/admin/mail-accounts/{$account->id}" : '/admin/mail-accounts';
$providerType = $account?->providerType ?? \App\Enums\MailProviderType::MS_GRAPH;
?>

<div class="container-fluid" style="padding: 1.5rem 0; max-width: 900px; margin: 0 auto;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
        <div>
            <h2 style="margin: 0;"><?= $isEdit ? '✏️ E-Mail-Postfach bearbeiten' : '➕ Neues E-Mail-Postfach einrichten' ?></h2>
            <p class="text-muted" style="margin: 4px 0 0 0;">
                Konfiguration für Microsoft 365 (Graph API via OAuth 2.0) oder klassisches IMAP/SMTP (F-005).
            </p>
        </div>
        <a href="/admin/mail-accounts" class="btn btn-outline">⬅️ Zur Übersicht</a>
    </div>

    <!-- Alert / Feedback Area -->
    <div id="test-connection-alert" style="display: none; margin-bottom: 1.5rem;"></div>

    <form action="<?= $actionUrl ?>" method="POST" id="form-mail-account">
        <?= \App\Core\Csrf::tokenField() ?>
        <?php if ($isEdit): ?>
            <input type="hidden" id="account_id" name="account_id" value="<?= $account->id ?>">
        <?php endif; ?>

        <!-- 1. Allgemeine Basis-Einstellungen -->
        <div class="card" style="margin-bottom: 1.5rem;">
            <div class="card-header">
                <h3 style="margin: 0; font-size: 1.1rem;">1. Allgemeine Postfach-Informationen</h3>
            </div>
            <div class="card-body">
                <div class="form-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label for="name"><strong>Anzeigename des Postfachs *</strong></label>
                        <input type="text" id="name" name="name" class="form-control" value="<?= e($account?->name ?? '') ?>" placeholder="z. B. IT-Support M365 oder HR Shared Mailbox" required>
                    </div>

                    <div class="form-group">
                        <label for="email_address"><strong>Primäre E-Mail-Adresse / Postfach-UPN *</strong></label>
                        <input type="email" id="email_address" name="email_address" class="form-control" value="<?= e($account?->emailAddress ?? '') ?>" placeholder="servicedesk@firma.de" required>
                    </div>

                    <div class="form-group">
                        <label for="from_name"><strong>Absendername (From-Header) *</strong></label>
                        <input type="text" id="from_name" name="from_name" class="form-control" value="<?= e($account?->fromName ?? 'ServiceAnker Service Desk') ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="target_service_center_id"><strong>Ziel-Service-Center für Tickets (F-002 ESM) *</strong></label>
                        <select id="target_service_center_id" name="target_service_center_id" class="form-control" required>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= $sc->id ?>" <?= ($account?->targetServiceCenterId === $sc->id) ? 'selected' : '' ?>>
                                    <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?><?= $sc->isConfidential ? ' - Vertraulich' : '' ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Neu erstellte E-Mail-Tickets werden automatisch diesem Center zugewiesen.</small>
                    </div>

                    <div class="form-group" style="grid-column: span 2;">
                        <label for="default_category"><strong>Standard-Kategorie für neue Tickets</strong></label>
                        <input type="text" id="default_category" name="default_category" class="form-control" value="<?= e($account?->defaultCategory ?? 'E-Mail & Kommunikation') ?>">
                    </div>
                </div>

                <div style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid #e2e8f0;">
                    <label><strong>Verbindungstyp / Protokoll *</strong></label>
                    <div style="display: flex; gap: 1.5rem; margin-top: 0.5rem;">
                        <label style="cursor: pointer; display: flex; align-items: center; gap: 6px;">
                            <input type="radio" name="provider_type" value="ms_graph" <?= ($providerType === \App\Enums\MailProviderType::MS_GRAPH) ? 'checked' : '' ?> id="provider_ms_graph">
                            <strong>☁️ Microsoft Graph API (OAuth 2.0 / Entra ID)</strong>
                        </label>
                        <label style="cursor: pointer; display: flex; align-items: center; gap: 6px;">
                            <input type="radio" name="provider_type" value="imap_smtp" <?= ($providerType === \App\Enums\MailProviderType::IMAP_SMTP) ? 'checked' : '' ?> id="provider_imap_smtp">
                            <strong>📧 Klassisches IMAP &amp; SMTP</strong>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Microsoft Graph Konfiguration -->
        <div class="card" id="section-ms-graph" style="margin-bottom: 1.5rem; <?= ($providerType !== \App\Enums\MailProviderType::MS_GRAPH) ? 'display: none;' : '' ?>">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <h3 style="margin: 0; font-size: 1.1rem;">2. Microsoft Graph &amp; Entra ID Einstellungen</h3>
                <span class="badge" style="background: #e0f2fe; color: #0369a1;">OAuth 2.0 Client Credentials</span>
            </div>
            <div class="card-body">
                <!-- Entra ID Anleitung / Hinweis -->
                <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 0.85rem 1rem; margin-bottom: 1.25rem;">
                    <strong>ℹ️ Microsoft 365 / Entra ID Berechtigungen:</strong>
                    <div style="font-size: 0.85rem; color: #166534; margin-top: 4px;">
                        Erstellen Sie im Microsoft Entra Admin Center eine App-Registrierung mit Anwendungsberechtigungen (<span class="text-mono">Application Permissions</span>):
                        <strong><code>Mail.ReadWrite</code></strong> (für E-Mail-Ingest) und <strong><code>Mail.Send</code></strong> (für Ticket-Benachrichtigungen).
                        Erteilen Sie anschließend die Administrator-Zustimmung (<span class="text-mono">Grant admin consent</span>).
                    </div>
                </div>

                <div class="form-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label for="tenant_id"><strong>Verzeichnis- / Mandanten-ID (Tenant ID) *</strong></label>
                        <input type="text" id="tenant_id" name="tenant_id" class="form-control text-mono" value="<?= e($account?->tenantId ?? '') ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx">
                    </div>

                    <div class="form-group">
                        <label for="client_id"><strong>Anwendungs- / Client-ID *</strong></label>
                        <input type="text" id="client_id" name="client_id" class="form-control text-mono" value="<?= e($account?->clientId ?? '') ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx">
                    </div>

                    <div class="form-group" style="grid-column: span 2;">
                        <label for="client_secret">
                            <strong>Client Secret (Geheimnis) <?= $isEdit ? '' : '*' ?></strong>
                            <?php if ($isEdit && $account->hasClientSecret()): ?>
                                <span class="badge badge-success" style="margin-left: 8px;">Verschlüsselt gespeichert (AES-256-GCM)</span>
                            <?php endif; ?>
                        </label>
                        <input type="password" id="client_secret" name="client_secret" class="form-control text-mono" placeholder="<?= ($isEdit && $account->hasClientSecret()) ? '•••••••••••••••••••• (Unverändert lassen zum Beibehalten)' : 'Client-Secret-Wert eingeben' ?>">
                        <small class="text-muted">Wird vor dem Speichern in der Datenbank automatisch per AES-256-GCM verschlüsselt.</small>
                    </div>

                    <div class="form-group">
                        <label for="graph_mailbox_upn"><strong>Abweichender Shared-Mailbox-UPN (optional)</strong></label>
                        <input type="text" id="graph_mailbox_upn" name="graph_mailbox_upn" class="form-control" value="<?= e($account?->graphMailboxUpn ?? '') ?>" placeholder="servicedesk@firma.de (Standard: Primäre Adresse)">
                    </div>

                    <div class="form-group">
                        <label for="graph_folder"><strong>Abzurufender Ordner in MS Graph</strong></label>
                        <input type="text" id="graph_folder" name="graph_folder" class="form-control" value="<?= e($account?->graphFolder ?? 'Inbox') ?>" placeholder="Inbox">
                        <small class="text-muted">Standard: <span class="text-mono">Inbox</span> (Posteingang).</small>
                    </div>

                    <div class="form-group">
                        <label for="graph_post_action"><strong>Aktion nach erfolgreichem E-Mail-Import</strong></label>
                        <select id="graph_post_action" name="graph_post_action" class="form-control">
                            <option value="mark_read" <?= ($account?->graphPostAction === \App\Enums\MailPostProcessAction::MARK_READ) ? 'selected' : '' ?>>
                                Als gelesen markieren (isRead = true)
                            </option>
                            <option value="move_to_archive" <?= ($account?->graphPostAction === \App\Enums\MailPostProcessAction::MOVE_TO_ARCHIVE) ? 'selected' : '' ?>>
                                In Archivordner verschieben
                            </option>
                            <option value="delete" <?= ($account?->graphPostAction === \App\Enums\MailPostProcessAction::DELETE) ? 'selected' : '' ?>>
                                Nachricht nach Import löschen
                            </option>
                        </select>
                    </div>

                    <div class="form-group" id="group-archive-folder">
                        <label for="graph_archive_folder"><strong>Ziel-Archivordner</strong></label>
                        <input type="text" id="graph_archive_folder" name="graph_archive_folder" class="form-control" value="<?= e($account?->graphArchiveFolder ?? 'Archive') ?>" placeholder="Archive">
                    </div>
                </div>

                <div style="margin-top: 1.25rem; display: flex; align-items: center; gap: 12px;">
                    <button type="button" id="btn-test-graph-connection" class="btn btn-outline">
                        🔌 OAuth2-Token &amp; Graph-Zugriff testen
                    </button>
                    <span id="test-spinner" style="display: none;">⏳ Prüfe Verbindung...</span>
                </div>
            </div>
        </div>

        <!-- 3. Klassisches IMAP / SMTP Konfiguration -->
        <div class="card" id="section-imap-smtp" style="margin-bottom: 1.5rem; <?= ($providerType !== \App\Enums\MailProviderType::IMAP_SMTP) ? 'display: none;' : '' ?>">
            <div class="card-header">
                <h3 style="margin: 0; font-size: 1.1rem;">2. Klassische IMAP &amp; SMTP Servereinstellungen</h3>
            </div>
            <div class="card-body">
                <h4 style="font-size: 1rem; margin-top: 0; border-bottom: 1px solid #e2e8f0; padding-bottom: 0.5rem;">
                    📥 Eingehende E-Mails (IMAP)
                </h4>
                <div class="form-grid" style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label for="imap_host"><strong>IMAP-Server *</strong></label>
                        <input type="text" id="imap_host" name="imap_host" class="form-control" value="<?= e($account?->imapHost ?? '') ?>" placeholder="imap.firma.de">
                    </div>
                    <div class="form-group">
                        <label for="imap_port"><strong>Port</strong></label>
                        <input type="number" id="imap_port" name="imap_port" class="form-control" value="<?= e((string) ($account?->imapPort ?? 993)) ?>">
                    </div>
                    <div class="form-group">
                        <label for="imap_encryption"><strong>Verschlüsselung</strong></label>
                        <select id="imap_encryption" name="imap_encryption" class="form-control">
                            <option value="ssl" <?= ($account?->imapEncryption === 'ssl') ? 'selected' : '' ?>>SSL / TLS (993)</option>
                            <option value="starttls" <?= ($account?->imapEncryption === 'starttls') ? 'selected' : '' ?>>STARTTLS (143)</option>
                            <option value="none" <?= ($account?->imapEncryption === 'none') ? 'selected' : '' ?>>Keine</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="imap_username"><strong>IMAP-Benutzername</strong></label>
                        <input type="text" id="imap_username" name="imap_username" class="form-control" value="<?= e($account?->imapUsername ?? '') ?>">
                    </div>
                    <div class="form-group" style="grid-column: span 2;">
                        <label for="imap_password">
                            <strong>IMAP-Passwort</strong>
                            <?php if ($isEdit && $account->hasImapPassword()): ?>
                                <span class="badge badge-success" style="margin-left: 8px;">Verschlüsselt gespeichert</span>
                            <?php endif; ?>
                        </label>
                        <input type="password" id="imap_password" name="imap_password" class="form-control" placeholder="<?= ($isEdit && $account->hasImapPassword()) ? '•••••••• (Unverändert lassen zum Beibehalten)' : 'Kennwort eingeben' ?>">
                    </div>
                </div>

                <h4 style="font-size: 1rem; margin-top: 1.5rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 0.5rem;">
                    📤 Ausgehende E-Mails (SMTP)
                </h4>
                <div class="form-grid" style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label for="smtp_host"><strong>SMTP-Server *</strong></label>
                        <input type="text" id="smtp_host" name="smtp_host" class="form-control" value="<?= e($account?->smtpHost ?? '') ?>" placeholder="smtp.firma.de">
                    </div>
                    <div class="form-group">
                        <label for="smtp_port"><strong>Port</strong></label>
                        <input type="number" id="smtp_port" name="smtp_port" class="form-control" value="<?= e((string) ($account?->smtpPort ?? 587)) ?>">
                    </div>
                    <div class="form-group">
                        <label for="smtp_encryption"><strong>Verschlüsselung</strong></label>
                        <select id="smtp_encryption" name="smtp_encryption" class="form-control">
                            <option value="starttls" <?= ($account?->smtpEncryption === 'starttls') ? 'selected' : '' ?>>STARTTLS (587)</option>
                            <option value="ssl" <?= ($account?->smtpEncryption === 'ssl') ? 'selected' : '' ?>>SSL / TLS (465)</option>
                            <option value="none" <?= ($account?->smtpEncryption === 'none') ? 'selected' : '' ?>>Keine (25)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="smtp_username"><strong>SMTP-Benutzername</strong></label>
                        <input type="text" id="smtp_username" name="smtp_username" class="form-control" value="<?= e($account?->smtpUsername ?? '') ?>">
                    </div>
                    <div class="form-group" style="grid-column: span 2;">
                        <label for="smtp_password">
                            <strong>SMTP-Passwort</strong>
                            <?php if ($isEdit && $account->hasSmtpPassword()): ?>
                                <span class="badge badge-success" style="margin-left: 8px;">Verschlüsselt gespeichert</span>
                            <?php endif; ?>
                        </label>
                        <input type="password" id="smtp_password" name="smtp_password" class="form-control" placeholder="<?= ($isEdit && $account->hasSmtpPassword()) ? '•••••••• (Unverändert lassen zum Beibehalten)' : 'Kennwort eingeben' ?>">
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. Betriebs- und Automatisierungs-Flags -->
        <div class="card" style="margin-bottom: 1.5rem;">
            <div class="card-header">
                <h3 style="margin: 0; font-size: 1.1rem;">3. Betriebssteuerung &amp; Loop-Protection</h3>
            </div>
            <div class="card-body">
                <div style="display: flex; flex-direction: column; gap: 0.85rem;">
                    <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer;">
                        <input type="checkbox" name="is_ingest_enabled" value="1" <?= ($account?->isIngestEnabled ?? true) ? 'checked' : '' ?> style="margin-top: 3px;">
                        <div>
                            <strong>Eingehenden E-Mail-Abruf aktivieren (Ingest)</strong>
                            <div class="text-muted" style="font-size: 0.85rem;">
                                Der CLI-Worker <span class="text-mono">cron_mail_ingest.php</span> ruft ungelesene E-Mails aus diesem Postfach ab und erzeugt Tickets oder Antworten.
                            </div>
                        </div>
                    </label>

                    <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer;">
                        <input type="checkbox" name="is_outbound_enabled" value="1" <?= ($account?->isOutboundEnabled ?? true) ? 'checked' : '' ?> style="margin-top: 3px;">
                        <div>
                            <strong>Ausgehenden E-Mail-Versand aktivieren</strong>
                            <div class="text-muted" style="font-size: 0.85rem;">
                                Antworten auf Tickets dieses Service-Centers werden über dieses Postfach mit dessen Absenderadresse versendet.
                            </div>
                        </div>
                    </label>

                    <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer;">
                        <input type="checkbox" name="is_default_outbound" value="1" <?= ($account?->isDefaultOutbound ?? false) ? 'checked' : '' ?> style="margin-top: 3px;">
                        <div>
                            <strong>Als systemweiten Standard-Fallback-Absender nutzen</strong>
                            <div class="text-muted" style="font-size: 0.85rem;">
                                Wird verwendet, wenn für ein Ticket-Service-Center kein spezifisches Postfach definiert ist.
                            </div>
                        </div>
                    </label>

                    <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer;">
                        <input type="checkbox" name="import_attachments" value="1" <?= ($account?->importAttachments ?? true) ? 'checked' : '' ?> style="margin-top: 3px;">
                        <div>
                            <strong>Dateianhänge automatisch prüfen &amp; importieren</strong>
                            <div class="text-muted" style="font-size: 0.85rem;">
                                Dateianhänge (z. B. PDF, Bilder) werden per Magic-Bytes validiert und revisionssicher außerhalb des Webroots abgelegt (Architekturregel 8).
                            </div>
                        </div>
                    </label>
                </div>
            </div>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 12px; margin-bottom: 2rem;">
            <a href="/admin/mail-accounts" class="btn btn-outline">Abbrechen</a>
            <button type="submit" class="btn btn-primary">
                💾 <?= $isEdit ? 'Änderungen speichern' : 'Postfach anlegen' ?>
            </button>
        </div>
    </form>
</div>

<script src="/assets/js/admin-mail-accounts.js"></script>
