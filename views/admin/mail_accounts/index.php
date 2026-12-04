<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\MailAccount> $accounts
 * @var list<\App\Models\ServiceCenter>|null $serviceCenters
 */

$accounts = $accounts ?? [];
$canManage = isset($canManage)
    ? (bool) $canManage
    : (\App\Core\Session::hasPermission('mail_account.manage') && \App\Core\Session::get('role_slug') !== 'revisor');
?>

<div class="adm-mail-root" data-admin-mail-root>
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral"><?= (int) count($accounts) ?> Postfächer</span>
        </div>
        <?php if ($canManage): ?>
            <div class="page-toolbar-right action-group">
                <a href="/admin/mail-accounts/create" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus') ?> Neues Postfach anlegen
                </a>
            </div>
        <?php endif; ?>
    </div>

    <?php
    $ticketingEnabled   = is_module_enabled(\App\Enums\SystemModule::TICKETING);
    $changeEnabled      = is_module_enabled(\App\Enums\SystemModule::CHANGE_MANAGEMENT);
    $procurementEnabled = is_module_enabled(\App\Enums\SystemModule::APP_PROCUREMENT);
    $ingestEnabled      = $ticketingEnabled || $changeEnabled || $procurementEnabled;
    ?>
    <?php if (!$ingestEnabled): ?>
        <div class="alert alert-warning adm-mail-alert-banner">
            <?= svg_icon('alert-triangle') ?>
            <div>
                <strong>E-Mail-Abruf pausiert:</strong> Weder Ticketing, Change Management noch Anwendungsbeschaffung sind aktiv. Der ausgehende E-Mail-Versand für alle anderen Module läuft unverändert weiter.
            </div>
        </div>
    <?php elseif (!$ticketingEnabled): ?>
        <div class="alert alert-warning adm-mail-alert-banner">
            <?= svg_icon('alert-triangle') ?>
            <div>
                <strong>Modul Ticketing ist deaktiviert:</strong> Der E-Mail-Abruf verarbeitet ausschließlich Antworten zu aktiven Modulen (z. B. Change Management / Anwendungsbeschaffung). Der ausgehende E-Mail-Versand läuft unverändert weiter.
            </div>
        </div>
    <?php endif; ?>

    <div id="mail-accounts-alert" class="adm-mail-feedback d-none"></div>

    <div class="card">
        <div class="card-header flex-between">
            <h2>Postfächer</h2>
            <span class="badge badge-neutral"><?= (int) count($accounts) ?></span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Postfach</th>
                        <th>Anbindung</th>
                        <th>Service-Center</th>
                        <th>Kategorie</th>
                        <th>Status</th>
                        <th>Letzter Abruf</th>
                        <th class="text-right">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($accounts)): ?>
                        <tr>
                            <td colspan="7" class="empty-cell">Keine E-Mail-Postfächer vorhanden.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($accounts as $acc): ?>
                            <tr>
                                <td>
                                    <div class="adm-mail-badge-row">
                                        <strong><?= e($acc->name) ?></strong>
                                        <?php if ($acc->isDefaultOutbound): ?>
                                            <span class="badge badge-success" title="Standard-Absender für ausgehende E-Mails">Standard</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-mono adm-mail-meta"><?= e($acc->emailAddress) ?></div>
                                    <div class="adm-mail-meta-xs">Absender: &bdquo;<?= e($acc->fromName) ?>&ldquo;</div>
                                </td>
                                <td>
                                    <?php if ($acc->providerType->isMsGraph()): ?>
                                        <span class="badge badge-info">MS Graph</span>
                                        <div class="text-mono adm-mail-meta-xs">Ordner: <?= e($acc->graphFolder) ?></div>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">IMAP / SMTP</span>
                                        <div class="text-mono adm-mail-meta-xs"><?= e($acc->imapHost ?? '–') ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= e($acc->serviceCenterName ?? ('Center #' . (int) $acc->targetServiceCenterId)) ?></strong>
                                </td>
                                <td>
                                    <span class="badge badge-neutral"><?= e($acc->defaultCategory) ?></span>
                                </td>
                                <td>
                                    <div class="adm-mail-badge-row">
                                        <?php if ($acc->isIngestEnabled): ?>
                                            <span class="badge badge-success" title="Eingehende E-Mails werden abgerufen">Eingehend aktiv</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger" title="Abruf pausiert">Eingehend inaktiv</span>
                                        <?php endif; ?>

                                        <?php if ($acc->isOutboundEnabled): ?>
                                            <span class="badge badge-success" title="Für Antworten aktiv">Ausgehend aktiv</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger" title="Versand pausiert">Ausgehend inaktiv</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($acc->importAttachments): ?>
                                        <div class="adm-mail-meta-xs">Anhänge aktiv</div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($acc->lastPolledAt !== null): ?>
                                        <div class="text-mono"><?= e(\App\Core\View::formatLocal($acc->lastPolledAt, 'd.m.Y H:i:s')) ?></div>
                                        <?php if ($acc->lastPollStatus !== null): ?>
                                            <span class="badge <?= e($acc->lastPollStatus->badgeClass()) ?>">
                                                <?= e($acc->lastPollStatus->label()) ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!empty($acc->lastPollMessage)): ?>
                                            <div class="adm-mail-truncate" title="<?= e($acc->lastPollMessage) ?>">
                                                <?= e($acc->lastPollMessage) ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">Nie</span>
                                    <?php endif; ?>
                                </td>
                                <td class="adm-mail-actions-cell">
                                    <?php if ($canManage): ?>
                                        <div class="action-group">
                                            <button type="button" class="btn btn-sm btn-outline btn-poll-now" data-account-id="<?= (int) $acc->id ?>" title="<?= $ingestEnabled ? 'Sofort abrufen' : 'E-Mail-Abruf pausiert (kein empfangsfähiges Modul aktiv)' ?>"<?= !$ingestEnabled ? ' disabled' : '' ?>>
                                                Abrufen
                                            </button>
                                            <button type="button" class="btn btn-sm btn-outline btn-send-test" data-account-id="<?= (int) $acc->id ?>" data-account-name="<?= e($acc->name) ?>" title="Test-E-Mail senden">
                                                Test
                                            </button>
                                            <a href="/admin/mail-accounts/<?= (int) $acc->id ?>/edit" class="btn btn-sm btn-outline" title="Bearbeiten">
                                                <?= svg_icon('edit') ?>
                                            </a>
                                            <form action="/admin/mail-accounts/<?= (int) $acc->id ?>/delete" method="POST" class="inline-form"
                                                  data-confirm="Möchtest du das Postfach &bdquo;<?= e($acc->name) ?>&ldquo; wirklich löschen?"
                                                  data-confirm-title="Postfach löschen"
                                                  data-confirm-type="danger"
                                                  data-confirm-btn="Löschen">
                                                <?= \App\Core\Csrf::tokenField() ?>
                                                <button type="submit" class="btn btn-sm btn-outline text-danger" title="Löschen">
                                                    <?= svg_icon('trash') ?>
                                                </button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">Nur Lesen</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div id="modal-test-mail" class="adm-mail-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="modal-test-title">
        <div class="adm-mail-modal-card">
            <div class="adm-mail-modal-header">
                <h3 id="modal-test-title">Test-E-Mail senden</h3>
                <button type="button" class="btn btn-ghost btn-sm" id="btn-close-test-modal" data-adm-mail-modal-close aria-label="Schließen">
                    <?= svg_icon('x') ?>
                </button>
            </div>
            <form id="form-test-mail">
                <div class="adm-mail-modal-body">
                    <input type="hidden" id="modal-test-account-id" value="">
                    <div class="form-group mb-0">
                        <label for="modal-test-recipient">Empfänger *</label>
                        <input type="email" id="modal-test-recipient" class="form-control" placeholder="deine-adresse@firma.de" required>
                    </div>
                    <div id="modal-test-feedback" class="adm-mail-feedback d-none"></div>
                </div>
                <div class="adm-mail-modal-footer">
                    <button type="button" id="btn-cancel-test" class="btn btn-outline btn-sm" data-adm-mail-modal-close>Abbrechen</button>
                    <button type="submit" id="btn-submit-test-mail" class="btn btn-secondary btn-sm">
                        <?= svg_icon('send') ?> Senden
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
