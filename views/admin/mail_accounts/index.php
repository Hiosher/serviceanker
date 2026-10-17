<?php
/**
 * @var list<\App\Models\MailAccount> $accounts
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 */

$canManage = \App\Core\Session::hasPermission('mail_account.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
?>

<div class="container-fluid" style="padding: 1.5rem 0;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
        <div>
            <h2 style="margin: 0;">✉️ E-Mail-Postfächer &amp; Microsoft Graph Integration</h2>
            <p class="text-muted" style="margin: 4px 0 0 0;">
                Mandantenfähiger E-Mail-Empfang und Versand über Microsoft 365 / Entra ID (Graph REST API) oder klassisches IMAP/SMTP (F-005).
            </p>
        </div>
        <div style="display: flex; gap: 8px;">
            <?php if ($canManage): ?>
                <a href="/admin/mail-accounts/create" class="btn btn-primary">
                    ➕ Neues Postfach anlegen
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Alert / Statusbereich für asynchrone Aktionen -->
    <div id="mail-accounts-alert" style="display: none; margin-bottom: 1.5rem;"></div>

    <div class="card">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 1.1rem;">Eingerichtete E-Mail-Konten (<?= count($accounts) ?>)</h3>
            <span class="text-muted" style="font-size: 0.85rem;">Automatische Weiterleitung in Service-Center (ESM)</span>
        </div>

        <div class="table-responsive">
            <table class="table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th>Postfach &amp; Absender</th>
                        <th>Provider</th>
                        <th>Ziel-Service-Center</th>
                        <th>Kategorie</th>
                        <th>Betriebsstatus</th>
                        <th>Letzter Abruf</th>
                        <th style="text-align: right;">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($accounts)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted" style="padding: 3rem;">
                                <div style="font-size: 2rem; margin-bottom: 0.5rem;">📭</div>
                                <strong>Noch keine E-Mail-Postfächer eingerichtet.</strong>
                                <p style="margin: 0.5rem 0 0 0;">
                                    Legen Sie Ihr erstes Postfach (z. B. via Microsoft Graph API für Exchange Online) an.
                                </p>
                                <?php if ($canManage): ?>
                                    <div style="margin-top: 1rem;">
                                        <a href="/admin/mail-accounts/create" class="btn btn-primary btn-sm">
                                            ➕ Erstes Postfach konfigurieren
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($accounts as $acc): ?>
                            <tr>
                                <td>
                                    <strong><?= e($acc->name) ?></strong>
                                    <?php if ($acc->isDefaultOutbound): ?>
                                        <span class="badge badge-success" title="Standard-Absender für ausgehende Systemmails" style="margin-left: 4px; font-size: 0.72rem;">★ Standard-Absender</span>
                                    <?php endif; ?>
                                    <div class="text-mono text-muted" style="font-size: 0.8rem; margin-top: 2px;">
                                        <?= e($acc->emailAddress) ?>
                                    </div>
                                    <div class="text-muted" style="font-size: 0.75rem;">
                                        Absender: &bdquo;<?= e($acc->fromName) ?>&ldquo;
                                    </div>
                                </td>
                                <td>
                                    <?php if ($acc->providerType->isMsGraph()): ?>
                                        <span class="badge" style="background: #e0f2fe; color: #0369a1; font-weight: 600;">
                                            ☁️ MS Graph (OAuth 2.0)
                                        </span>
                                        <div class="text-muted text-mono" style="font-size: 0.72rem; margin-top: 3px;">
                                            Ordner: <?= e($acc->graphFolder) ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge" style="background: #f1f5f9; color: #334155;">
                                            📧 IMAP / SMTP
                                        </span>
                                        <div class="text-muted text-mono" style="font-size: 0.72rem; margin-top: 3px;">
                                            <?= e($acc->imapHost ?? '-') ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= e($acc->serviceCenterName ?? ('Center #' . $acc->targetServiceCenterId)) ?></strong>
                                </td>
                                <td>
                                    <span class="badge" style="background: #f8fafc; border: 1px solid #cbd5e1; color: #334155;">
                                        <?= e($acc->defaultCategory) ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                                        <?php if ($acc->isIngestEnabled): ?>
                                            <span class="badge badge-success" title="Eingehende Mails werden abgerufen">📥 Ingest aktiv</span>
                                        <?php else: ?>
                                            <span class="badge" style="background: #fee2e2; color: #991b1b;" title="Ingest pausiert">📥 Ingest inaktiv</span>
                                        <?php endif; ?>

                                        <?php if ($acc->isOutboundEnabled): ?>
                                            <span class="badge badge-success" title="Für Antworten &amp; Benachrichtigungen aktiv">📤 Versand aktiv</span>
                                        <?php else: ?>
                                            <span class="badge" style="background: #fee2e2; color: #991b1b;" title="Versand pausiert">📤 Versand inaktiv</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($acc->importAttachments): ?>
                                        <div class="text-muted" style="font-size: 0.72rem; margin-top: 3px;">
                                            📎 Anhänge werden importiert
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($acc->lastPolledAt !== null): ?>
                                        <div><?= e($acc->lastPolledAt->format('d.m.Y H:i:s')) ?> <small class="text-muted">UTC</small></div>
                                        <?php if ($acc->lastPollStatus !== null): ?>
                                            <span class="badge <?= e($acc->lastPollStatus->badgeClass()) ?>" style="margin-top: 3px;">
                                                <?= e($acc->lastPollStatus->label()) ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!empty($acc->lastPollMessage)): ?>
                                            <div class="text-muted" style="font-size: 0.75rem; max-width: 200px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?= e($acc->lastPollMessage) ?>">
                                                <?= e($acc->lastPollMessage) ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">Noch nicht abgerufen</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <?php if ($canManage): ?>
                                        <button type="button" class="btn btn-sm btn-outline btn-poll-now" data-account-id="<?= $acc->id ?>" title="Sofortigen Ingest-Lauf ausführen">
                                            🔄 Abrufen
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline btn-send-test" data-account-id="<?= $acc->id ?>" data-account-name="<?= e($acc->name) ?>" title="Diagnose-E-Mail senden">
                                            ✉️ Test-Mail
                                        </button>
                                        <a href="/admin/mail-accounts/<?= $acc->id ?>/edit" class="btn btn-sm btn-outline" title="Konfiguration bearbeiten">
                                            ✏️
                                        </a>
                                        <form action="/admin/mail-accounts/<?= $acc->id ?>/delete" method="POST" style="display: inline;" onsubmit="return confirm('Möchten Sie das E-Mail-Postfach \'<?= e(addslashes($acc->name)) ?>\' wirklich unwiderruflich löschen?');">
                                            <?= \App\Core\Csrf::tokenField() ?>
                                            <button type="submit" class="btn btn-sm btn-outline" style="color: #dc2626;" title="Postfach löschen">
                                                🗑️
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted" style="font-size: 0.8rem;">Nur Lesezugriff</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal für Test-E-Mail -->
<div id="modal-test-mail" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div class="card" style="width: 100%; max-width: 480px; margin: 1rem; background: #fff; box-shadow: 0 10px 25px rgba(0,0,0,0.2);">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <h3 id="modal-test-title" style="margin: 0; font-size: 1.1rem;">✉️ Test-E-Mail versenden</h3>
            <button type="button" id="btn-close-test-modal" style="background: none; border: none; font-size: 1.2rem; cursor: pointer;">&times;</button>
        </div>
        <div class="card-body">
            <p class="text-muted" style="font-size: 0.9rem;">
                Senden Sie eine Diagnose-Nachricht über dieses Postfach, um die ausgehende SMTP- oder Microsoft-Graph-Berechtigung (<span class="text-mono">Mail.Send</span>) zu überprüfen.
            </p>
            <input type="hidden" id="modal-test-account-id" value="">
            <div class="form-group" style="margin-bottom: 1rem;">
                <label for="modal-test-recipient"><strong>Empfänger-E-Mail-Adresse:</strong></label>
                <input type="email" id="modal-test-recipient" class="form-control" placeholder="ihre-adresse@firma.de" style="width: 100%;" required>
            </div>
            <div id="modal-test-feedback" style="display: none; margin-bottom: 1rem;"></div>
        </div>
        <div class="card-footer" style="display: flex; justify-content: flex-end; gap: 8px;">
            <button type="button" id="btn-cancel-test" class="btn btn-outline">Abbrechen</button>
            <button type="button" id="btn-submit-test-mail" class="btn btn-primary">📤 Jetzt senden</button>
        </div>
    </div>
</div>

<script src="/assets/js/admin-mail-accounts.js"></script>
