<?php
/**
 * @var string $tab
 * @var \App\DTOs\MailMonitorStatsDto $stats
 * @var list<\App\Models\MailQueueItem> $queueItems
 * @var list<\App\Models\MailIngestLog> $ingestLogs
 * @var list<\App\Models\ServiceCenter> $allowedCenters
 * @var ?int $serviceCenterId
 * @var string $rawStatus
 * @var string $actionTaken
 * @var ?string $search
 * @var int $page
 * @var int $totalPages
 * @var int $totalItems
 * @var string $userRole
 */

$canManageQueue = \App\Core\Session::hasPermission('mail_queue.manage') && $userRole !== 'revisor';
$csrfToken = \App\Core\Session::get('csrf_token', '');
?>

<div class="container-fluid" style="padding: 1.5rem 0;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
        <div>
            <div style="display: flex; align-items: center; gap: 8px;">
                <a href="/admin/mail" class="text-muted" style="text-decoration: none;">&larr; Zurück</a>
            </div>
            <h2 style="margin: 4px 0 0 0;">E-Mail-Überwachung</h2>
        </div>
        <div style="display: flex; gap: 8px;">
            <?php if ($canManageQueue && $stats->failedCount > 0): ?>
                <button type="button" class="btn btn-warning" id="btn-batch-retry">
                    Alle <?= e($stats->failedCount) ?> Fehlerhaften wiederholen
                </button>
            <?php endif; ?>
            <a href="?tab=<?= e($tab) ?><?= $serviceCenterId ? '&service_center_id=' . e($serviceCenterId) : '' ?>" class="btn btn-secondary">
                Aktualisieren
            </a>
        </div>
    </div>

    <!-- Alert / Statusbereich -->
    <div id="monitor-alert" style="display: none; margin-bottom: 1.5rem;"></div>

    <!-- KPI Tiles -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
        <div class="card" style="padding: 1rem; border-left: 4px solid #3b82f6;">
            <div class="text-muted" style="font-size: 0.8rem; font-weight: 600;">WARTESCHLANGE</div>
            <div style="font-size: 1.75rem; font-weight: 700; color: #1e293b; margin: 2px 0;">
                <?= e($stats->queuedCount) ?>
            </div>
            <small class="text-muted"><?= e($stats->sendingCount) ?> im Versand</small>
        </div>

        <div class="card" style="padding: 1rem; border-left: 4px solid var(--danger);">
            <div class="text-muted" style="font-size: 0.8rem; font-weight: 600;">FEHLGESCHLAGEN</div>
            <div style="font-size: 1.75rem; font-weight: 700; color: var(--danger); margin: 2px 0;">
                <?= e($stats->failedCount) ?>
            </div>
        </div>

        <div class="card" style="padding: 1rem; border-left: 4px solid #6b7280;">
            <div class="text-muted" style="font-size: 0.8rem; font-weight: 600;">STORNIERT</div>
            <div style="font-size: 1.75rem; font-weight: 700; color: #6b7280; margin: 2px 0;">
                <?= e($stats->cancelledCount) ?>
            </div>
        </div>

        <div class="card" style="padding: 1rem; border-left: 4px solid #10b981;">
            <div class="text-muted" style="font-size: 0.8rem; font-weight: 600;">VERSENDET (24H)</div>
            <div style="font-size: 1.75rem; font-weight: 700; color: #10b981; margin: 2px 0;">
                <?= e($stats->sentCount24h) ?>
            </div>
        </div>

        <div class="card" style="padding: 1rem; border-left: 4px solid #8b5cf6;">
            <div class="text-muted" style="font-size: 0.8rem; font-weight: 600;">EMPFANGEN (24H)</div>
            <div style="font-size: 1.75rem; font-weight: 700; color: #8b5cf6; margin: 2px 0;">
                <?= e($stats->ingestTotal24h) ?>
            </div>
            <small class="text-muted"><?= e($stats->ingestSuppressed24h) ?> unterdrückt &bull; <?= e($stats->ingestCreated24h) ?> Tickets</small>
        </div>
    </div>

    <!-- Filter & Suchleiste -->
    <div class="card" style="padding: 1.25rem; margin-bottom: 1.5rem;">
        <form method="GET" action="/admin/mail/monitor" style="display: flex; gap: 1rem; flex-wrap: wrap; align-items: flex-end;">
            <input type="hidden" name="tab" value="<?= e($tab) ?>">

            <div style="flex: 1; min-width: 220px;">
                <label for="search" style="font-weight: 600; font-size: 0.85rem; display: block; margin-bottom: 4px;">
                    Suche (Empfänger, Absender, Betreff)
                </label>
                <input type="text" name="search" id="search" class="form-control" placeholder="Suchbegriff eingeben..."
                       value="<?= e($search ?? '') ?>" style="width: 100%;">
            </div>

            <div style="min-width: 180px;">
                <label for="service_center_id" style="font-weight: 600; font-size: 0.85rem; display: block; margin-bottom: 4px;">
                    Service-Center
                </label>
                <select name="service_center_id" id="service_center_id" class="form-control" style="width: 100%;">
                    <?php if ($userRole !== 'teamlead' || count($allowedCenters) > 1): ?>
                        <option value="">-- Alle Service-Center --</option>
                    <?php endif; ?>
                    <?php foreach ($allowedCenters as $c): ?>
                        <option value="<?= e($c->id) ?>" <?= ($serviceCenterId === $c->id) ? 'selected' : '' ?>>
                            <?= e($c->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($tab === 'queue'): ?>
                <div style="min-width: 160px;">
                    <label for="status" style="font-weight: 600; font-size: 0.85rem; display: block; margin-bottom: 4px;">
                        Status
                    </label>
                    <select name="status" id="status" class="form-control" style="width: 100%;">
                        <option value="">-- Alle Status --</option>
                        <option value="queued" <?= ($rawStatus === 'queued') ? 'selected' : '' ?>>In Warteschlange</option>
                        <option value="sending" <?= ($rawStatus === 'sending') ? 'selected' : '' ?>>Wird gesendet</option>
                        <option value="sent" <?= ($rawStatus === 'sent') ? 'selected' : '' ?>>Versendet</option>
                        <option value="failed" <?= ($rawStatus === 'failed') ? 'selected' : '' ?>>Fehlgeschlagen</option>
                        <option value="cancelled" <?= ($rawStatus === 'cancelled') ? 'selected' : '' ?>>Abgebrochen</option>
                    </select>
                </div>
            <?php else: ?>
                <div style="min-width: 180px;">
                    <label for="action" style="font-weight: 600; font-size: 0.85rem; display: block; margin-bottom: 4px;">
                        Aktion
                    </label>
                    <select name="action" id="action" class="form-control" style="width: 100%;">
                        <option value="">-- Alle Aktionen --</option>
                        <option value="suppressed" <?= ($actionTaken === 'suppressed') ? 'selected' : '' ?>>Alle Unterdrückten</option>
                        <option value="suppressed_loop_header" <?= ($actionTaken === 'suppressed_loop_header') ? 'selected' : '' ?>>Schleifenschutz</option>
                        <option value="suppressed_rate_limit" <?= ($actionTaken === 'suppressed_rate_limit') ? 'selected' : '' ?>>Limit erreicht</option>
                        <option value="ticket_created" <?= ($actionTaken === 'ticket_created') ? 'selected' : '' ?>>Ticket erstellt</option>
                        <option value="comment_added" <?= ($actionTaken === 'comment_added') ? 'selected' : '' ?>>Kommentar hinzugefügt</option>
                        <option value="reprocessed" <?= ($actionTaken === 'reprocessed') ? 'selected' : '' ?>>Reprozessiert</option>
                        <option value="ignored_duplicate" <?= ($actionTaken === 'ignored_duplicate') ? 'selected' : '' ?>>Duplikat</option>
                    </select>
                </div>
            <?php endif; ?>

            <div>
                <button type="submit" class="btn btn-primary">Filtern</button>
                <a href="/admin/mail/monitor?tab=<?= e($tab) ?>" class="btn btn-secondary">Zurücksetzen</a>
            </div>
        </form>
    </div>

    <!-- Tabs Navigation -->
    <div style="display: flex; gap: 4px; border-bottom: 2px solid var(--border-color, #e2e8f0); margin-bottom: 1.5rem;">
        <a href="?tab=queue<?= $serviceCenterId ? '&service_center_id=' . e($serviceCenterId) : '' ?>"
           style="padding: 10px 20px; font-weight: 600; text-decoration: none; border-bottom: 3px solid <?= $tab === 'queue' ? '#3b82f6' : 'transparent' ?>; color: <?= $tab === 'queue' ? '#3b82f6' : 'var(--text-color, #475569)' ?>;">
            Ausgehend
            <?php if ($tab === 'queue'): ?>
                <span class="badge badge-secondary" style="margin-left: 6px;"><?= e($totalItems) ?></span>
            <?php endif; ?>
        </a>
        <a href="?tab=ingest<?= $serviceCenterId ? '&service_center_id=' . e($serviceCenterId) : '' ?>"
           style="padding: 10px 20px; font-weight: 600; text-decoration: none; border-bottom: 3px solid <?= $tab === 'ingest' ? '#3b82f6' : 'transparent' ?>; color: <?= $tab === 'ingest' ? '#3b82f6' : 'var(--text-color, #475569)' ?>;">
            Eingehend
            <?php if ($tab === 'ingest'): ?>
                <span class="badge badge-secondary" style="margin-left: 6px;"><?= e($totalItems) ?></span>
            <?php endif; ?>
        </a>
    </div>

    <!-- Tab 1: Queue -->
    <?php if ($tab === 'queue'): ?>
        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr>
                            <th>ID &amp; Center</th>
                            <th>Empfänger</th>
                            <th>Betreff</th>
                            <th>Status</th>
                            <th>Versuche</th>
                            <th>Zeitpunkt / Fehler</th>
                            <th style="text-align: right;">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($queueItems)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted" style="padding: 3rem;">
                                    Keine E-Mails in der Warteschlange.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($queueItems as $item): ?>
                                <tr id="queue-row-<?= e($item->id) ?>">
                                    <td>
                                        <strong>#<?= e($item->id) ?></strong>
                                        <div class="text-muted" style="font-size: 0.8rem;">
                                            <?= e($item->serviceCenterName ?? 'Standard') ?>
                                        </div>
                                    </td>
                                    <td>
                                        <strong><?= e($item->recipientEmail) ?></strong>
                                        <?php if (!empty($item->recipientName)): ?>
                                            <div class="text-muted" style="font-size: 0.8rem;"><?= e($item->recipientName) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?= e($item->subject) ?></strong>
                                        <div class="text-muted" style="font-size: 0.8rem;">
                                            <?php if ($item->ticketId): ?>
                                                Ticket: <a href="/tickets/<?= e($item->ticketId) ?>">#<?= e($item->ticketNumber ?? $item->ticketId) ?></a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge <?= e($item->status->badgeClass()) ?>">
                                            <?= e($item->status->label()) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <code><?= e($item->attempts) ?> / <?= e($item->maxAttempts) ?></code>
                                    </td>
                                    <td style="max-width: 250px;">
                                        <?php if ($item->status === \App\Enums\MailQueueStatus::CANCELLED): ?>
                                            <div style="color: #6b7280; font-size: 0.85rem;">
                                                Storniert: <?= $item->cancelledAt !== null ? e(\App\Core\View::formatLocal($item->cancelledAt, 'd.m.Y H:i:s')) : '–' ?>
                                                <?php if ($item->cancelledByUserName): ?>
                                                    (von <?= e($item->cancelledByUserName) ?>)
                                                <?php endif; ?>
                                            </div>
                                        <?php elseif ($item->status === \App\Enums\MailQueueStatus::FAILED && !empty($item->lastError)): ?>
                                            <div class="text-danger" style="font-size: 0.85rem; word-break: break-word;" title="<?= e($item->lastError) ?>">
                                                <?= e(function_exists('mb_substr') ? mb_substr($item->lastError, 0, 70) . '...' : substr($item->lastError, 0, 70) . '...') ?>
                                            </div>
                                        <?php elseif ($item->status === \App\Enums\MailQueueStatus::SENT): ?>
                                            <div class="text-muted" style="font-size: 0.85rem;">
                                                Gesendet: <?= $item->sentAt !== null ? e(\App\Core\View::formatLocal($item->sentAt, 'd.m.Y H:i:s')) : '–' ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="text-muted" style="font-size: 0.85rem;">
                                                Geplant: <?= e(\App\Core\View::formatLocal($item->scheduledAt, 'd.m.Y H:i:s')) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: right; white-space: nowrap;">
                                        <?php if ($canManageQueue): ?>
                                            <?php if ($item->status === \App\Enums\MailQueueStatus::FAILED || $item->status === \App\Enums\MailQueueStatus::CANCELLED): ?>
                                                <button type="button" class="btn btn-sm btn-primary action-retry-queue" data-id="<?= e($item->id) ?>">
                                                    Wiederholen
                                                </button>
                                            <?php endif; ?>
                                            <?php if ($item->status !== \App\Enums\MailQueueStatus::SENT && $item->status !== \App\Enums\MailQueueStatus::CANCELLED): ?>
                                                <button type="button" class="btn btn-sm btn-danger action-cancel-queue" data-id="<?= e($item->id) ?>">
                                                    Abbrechen
                                                </button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-sm btn-secondary action-details-queue"
                                                data-id="<?= e($item->id) ?>"
                                                data-subject="<?= e($item->subject) ?>"
                                                data-error="<?= e($item->lastError ?? '') ?>"
                                                data-header="<?= e($item->messageIdHeader) ?>"
                                                data-body="<?= e($item->bodyText) ?>">
                                            Details
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <!-- Tab 2: Ingest Logs -->
        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr>
                            <th>ID &amp; Center</th>
                            <th>Absender</th>
                            <th>Betreff</th>
                            <th>Status</th>
                            <th>Grund</th>
                            <th>Ticket</th>
                            <th>Zeitpunkt</th>
                            <th style="text-align: right;">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($ingestLogs)): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted" style="padding: 3rem;">
                                    Keine Einträge vorhanden.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($ingestLogs as $log): ?>
                                <tr id="ingest-row-<?= e($log->id) ?>">
                                    <td>
                                        <strong>#<?= e($log->id) ?></strong>
                                        <div class="text-muted" style="font-size: 0.8rem;">
                                            <?= e($log->serviceCenterName ?? 'Standard') ?>
                                        </div>
                                    </td>
                                    <td>
                                        <strong><?= e($log->senderEmail) ?></strong>
                                    </td>
                                    <td>
                                        <strong><?= e($log->subject) ?></strong>
                                        <div class="text-muted" style="font-size: 0.75rem;">
                                            <code><?= e($log->messageId) ?></code>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($log->actionTaken === 'ticket_created'): ?>
                                            <span class="badge badge-success">Ticket erstellt</span>
                                        <?php elseif ($log->actionTaken === 'comment_added'): ?>
                                            <span class="badge badge-permission">Kommentar ergänzt</span>
                                        <?php elseif ($log->actionTaken === 'reprocessed'): ?>
                                            <span class="badge badge-primary">Reprozessiert</span>
                                        <?php elseif (str_starts_with($log->actionTaken, 'suppressed_')): ?>
                                            <span class="badge badge-danger">Unterdrückt</span>
                                        <?php else: ?>
                                            <span class="badge badge-secondary"><?= e($log->actionTaken) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-danger" style="max-width: 220px; font-size: 0.85rem;">
                                        <?= e($log->suppressionReason ?? '—') ?>
                                    </td>
                                    <td>
                                        <?php if ($log->ticketId): ?>
                                            <a href="/tickets/<?= e($log->ticketId) ?>">
                                                #<?= e($log->ticketNumber ?? $log->ticketId) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-size: 0.85rem;">
                                        <div><?= e(\App\Core\View::formatLocal($log->processedAt, 'd.m.Y H:i:s')) ?></div>
                                        <?php if ($log->isReprocessed()): ?>
                                            <small style="color: #10b981;">
                                                Freigegeben <?= $log->reprocessedAt !== null ? e(\App\Core\View::formatLocal($log->reprocessedAt, 'd.m.Y H:i')) : '' ?>
                                                <?php if ($log->reprocessedByUserName): ?>
                                                    (von <?= e($log->reprocessedByUserName) ?>)
                                                <?php endif; ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: right; white-space: nowrap;">
                                        <?php if ($canManageQueue && $log->isSuppressed() && !$log->isReprocessed()): ?>
                                            <button type="button" class="btn btn-sm btn-success action-reprocess-ingest"
                                                    data-id="<?= e($log->id) ?>"
                                                    data-sender="<?= e($log->senderEmail) ?>"
                                                    data-subject="<?= e($log->subject) ?>"
                                                    data-sc="<?= e($log->serviceCenterId ?? '') ?>">
                                                Als Ticket freigeben
                                            </button>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-sm btn-secondary action-details-ingest"
                                                data-id="<?= e($log->id) ?>"
                                                data-sender="<?= e($log->senderEmail) ?>"
                                                data-subject="<?= e($log->subject) ?>"
                                                data-headers="<?= e($log->rawHeaders ?? 'Keine Roh-Header aufgezeichnet.') ?>">
                                            Kopfzeilen
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Paginierung -->
    <?php if ($totalPages > 1): ?>
        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 1.5rem; flex-wrap: wrap; gap: 1rem;">
            <div class="text-muted" style="font-size: 0.85rem;">
                Seite <?= e($page) ?> von <?= e($totalPages) ?> (Gesamt: <?= e($totalItems) ?>)
            </div>
            <div style="display: flex; gap: 4px;">
                <?php if ($page > 1): ?>
                    <a href="?tab=<?= e($tab) ?>&page=<?= e($page - 1) ?><?= $serviceCenterId ? '&service_center_id=' . e($serviceCenterId) : '' ?><?= $rawStatus ? '&status=' . e($rawStatus) : '' ?><?= $actionTaken ? '&action=' . e($actionTaken) : '' ?><?= $search ? '&search=' . urlencode($search) : '' ?>" class="btn btn-sm btn-secondary">&laquo; Vorherige</a>
                <?php endif; ?>

                <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                    <a href="?tab=<?= e($tab) ?>&page=<?= e($p) ?><?= $serviceCenterId ? '&service_center_id=' . e($serviceCenterId) : '' ?><?= $rawStatus ? '&status=' . e($rawStatus) : '' ?><?= $actionTaken ? '&action=' . e($actionTaken) : '' ?><?= $search ? '&search=' . urlencode($search) : '' ?>"
                       class="btn btn-sm <?= ($p === $page) ? 'btn-primary' : 'btn-secondary' ?>">
                        <?= e($p) ?>
                    </a>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="?tab=<?= e($tab) ?>&page=<?= e($page + 1) ?><?= $serviceCenterId ? '&service_center_id=' . e($serviceCenterId) : '' ?><?= $rawStatus ? '&status=' . e($rawStatus) : '' ?><?= $actionTaken ? '&action=' . e($actionTaken) : '' ?><?= $search ? '&search=' . urlencode($search) : '' ?>" class="btn btn-sm btn-secondary">Nächste &raquo;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Modal für Details / Fehleranzeige -->
<div id="modal-details" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div class="card" style="width: 90%; max-width: 650px; max-height: 85vh; overflow-y: auto; padding: 1.5rem; background: var(--bg-card, #ffffff);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
            <h3 id="modal-details-title" style="margin: 0; font-size: 1.2rem;">Details</h3>
            <button type="button" id="modal-details-close" style="background: none; border: none; font-size: 1.5rem; cursor: pointer;">&times;</button>
        </div>
        <div id="modal-details-content" style="white-space: pre-wrap; font-family: monospace; font-size: 0.85rem; background: var(--bg-body, #f8fafc); padding: 1rem; border-radius: 4px; border: 1px solid var(--border-color, #e2e8f0); max-height: 50vh; overflow-y: auto;"></div>
        <div style="text-align: right; margin-top: 1rem;">
            <button type="button" class="btn btn-secondary" id="modal-details-close-btn">Schließen</button>
        </div>
    </div>
</div>

<!-- Modal für Ingest Reprozessieren -->
<div id="modal-reprocess" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div class="card" style="width: 90%; max-width: 550px; padding: 1.5rem; background: var(--bg-card, #ffffff);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
            <h3 style="margin: 0; font-size: 1.2rem;">E-Mail als Ticket freigeben</h3>
            <button type="button" id="modal-reprocess-close" style="background: none; border: none; font-size: 1.5rem; cursor: pointer;">&times;</button>
        </div>
        <form id="form-reprocess">
            <input type="hidden" id="reprocess-log-id" value="">
            <div class="form-group" style="margin-bottom: 1rem;">
                <label style="font-weight: 600; display: block; margin-bottom: 4px;">Absender &amp; Betreff</label>
                <div id="reprocess-info" style="font-size: 0.9rem; padding: 8px; background: #f1f5f9; border-radius: 4px;"></div>
            </div>
            <div class="form-group" style="margin-bottom: 1rem;">
                <label for="reprocess-center-id" style="font-weight: 600; display: block; margin-bottom: 4px;">Service-Center</label>
                <select id="reprocess-center-id" class="form-control" style="width: 100%;">
                    <?php foreach ($allowedCenters as $c): ?>
                        <option value="<?= e($c->id) ?>"><?= e($c->name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 1rem;">
                <label for="reprocess-comment" style="font-weight: 600; display: block; margin-bottom: 4px;">Notiz (optional)</label>
                <textarea id="reprocess-comment" class="form-control" rows="3" style="width: 100%;" placeholder="Optionale interne Notiz..."></textarea>
            </div>
            <div style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 1.5rem;">
                <button type="button" class="btn btn-secondary" id="modal-reprocess-cancel">Abbrechen</button>
                <button type="submit" class="btn btn-success" id="btn-reprocess-submit">Freigeben</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const csrfToken = <?= json_encode($csrfToken) ?>;

    function showAlert(type, message) {
        const alertBox = document.getElementById('monitor-alert');
        alertBox.className = 'alert alert-' + (type === 'success' ? 'success' : 'danger');
        alertBox.style.display = 'block';
        alertBox.innerHTML = message;
        alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    // Modal Details Handling
    const modalDetails = document.getElementById('modal-details');
    const modalDetailsTitle = document.getElementById('modal-details-title');
    const modalDetailsContent = document.getElementById('modal-details-content');
    const closeDetails = () => { modalDetails.style.display = 'none'; };
    document.getElementById('modal-details-close').addEventListener('click', closeDetails);
    document.getElementById('modal-details-close-btn').addEventListener('click', closeDetails);

    document.querySelectorAll('.action-details-queue').forEach(btn => {
        btn.addEventListener('click', function() {
            modalDetailsTitle.textContent = 'Queue-Details #' + this.dataset.id;
            let out = 'Betreff: ' + this.dataset.subject + '\n';
            out += 'Message-ID: ' + this.dataset.header + '\n';
            if (this.dataset.error) {
                out += '\n--- FEHLERMELDUNG ---\n' + this.dataset.error + '\n';
            }
            out += '\n--- E-MAIL-TEXT ---\n' + this.dataset.body;
            modalDetailsContent.textContent = out;
            modalDetails.style.display = 'flex';
        });
    });

    document.querySelectorAll('.action-details-ingest').forEach(btn => {
        btn.addEventListener('click', function() {
            modalDetailsTitle.textContent = 'E-Mail Header #' + this.dataset.id;
            let out = 'Absender: ' + this.dataset.sender + '\n';
            out += 'Betreff: ' + this.dataset.subject + '\n\n--- ROH-HEADER ---\n' + this.dataset.headers;
            modalDetailsContent.textContent = out;
            modalDetails.style.display = 'flex';
        });
    });

    // Single Queue Retry
    document.querySelectorAll('.action-retry-queue').forEach(btn => {
        btn.addEventListener('click', async function() {
            const id = this.dataset.id;
            const ok = window.ServiceAnker?.confirm
                ? await window.ServiceAnker.confirm('Möchtest du diesen Queue-Eintrag #' + id + ' erneut senden?', { title: 'Queue-Eintrag erneut senden', type: 'primary', confirmText: 'Erneut senden' })
                : confirm('Möchtest du diesen Queue-Eintrag #' + id + ' erneut senden?');
            if (!ok) return;
            this.disabled = true;

            try {
                const res = await fetch('/api/admin/mail/queue/' + id + '/retry', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                });
                const data = await res.json();
                if (data.success) {
                    showAlert('success', data.data.message);
                    setTimeout(() => location.reload(), 800);
                } else {
                    showAlert('danger', data.error ? data.error.message : 'Fehler beim Retry');
                    this.disabled = false;
                }
            } catch (err) {
                showAlert('danger', 'Netzwerkfehler: ' + err.message);
                this.disabled = false;
            }
        });
    });

    // Single Queue Cancel
    document.querySelectorAll('.action-cancel-queue').forEach(btn => {
        btn.addEventListener('click', async function() {
            const id = this.dataset.id;
            const reason = window.ServiceAnker?.prompt
                ? await window.ServiceAnker.prompt('Begründung für die Stornierung (optional):', 'Manuell im Mail-Monitor abgebrochen', { title: 'Versand stornieren', confirmText: 'Stornieren', cancelText: 'Abbrechen' })
                : prompt('Begründung für die Stornierung (optional):', 'Manuell im Mail-Monitor abgebrochen');
            if (reason === null) return;
            this.disabled = true;

            try {
                const res = await fetch('/api/admin/mail/queue/' + id + '/cancel', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify({ reason: reason })
                });
                const data = await res.json();
                if (data.success) {
                    showAlert('success', data.data.message);
                    setTimeout(() => location.reload(), 800);
                } else {
                    showAlert('danger', data.error ? data.error.message : 'Fehler beim Stornieren');
                    this.disabled = false;
                }
            } catch (err) {
                showAlert('danger', 'Netzwerkfehler: ' + err.message);
                this.disabled = false;
            }
        });
    });

    // Batch Retry Failed
    const btnBatchRetry = document.getElementById('btn-batch-retry');
    if (btnBatchRetry) {
        btnBatchRetry.addEventListener('click', async function() {
            const ok = window.ServiceAnker?.confirm
                ? await window.ServiceAnker.confirm('Möchtest du alle derzeit fehlgeschlagenen E-Mails erneut einreihen?', { title: 'Fehlgeschlagene E-Mails wiederholen', type: 'primary', confirmText: 'Alle erneut einreihen' })
                : confirm('Möchtest du alle derzeit fehlgeschlagenen E-Mails erneut einreihen?');
            if (!ok) return;
            this.disabled = true;

            try {
                const res = await fetch('/api/admin/mail/queue/retry-failed', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify({ service_center_id: <?= json_encode($serviceCenterId) ?> })
                });
                const data = await res.json();
                if (data.success) {
                    showAlert('success', data.data.message);
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showAlert('danger', data.error ? data.error.message : 'Fehler beim Batch-Retry');
                    this.disabled = false;
                }
            } catch (err) {
                showAlert('danger', 'Netzwerkfehler: ' + err.message);
                this.disabled = false;
            }
        });
    }

    // Modal Ingest Reprocess
    const modalReprocess = document.getElementById('modal-reprocess');
    const closeReprocess = () => { modalReprocess.style.display = 'none'; };
    document.getElementById('modal-reprocess-close').addEventListener('click', closeReprocess);
    document.getElementById('modal-reprocess-cancel').addEventListener('click', closeReprocess);

    document.querySelectorAll('.action-reprocess-ingest').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('reprocess-log-id').value = this.dataset.id;
            document.getElementById('reprocess-info').textContent = this.dataset.sender + ' - ' + this.dataset.subject;
            if (this.dataset.sc) {
                document.getElementById('reprocess-center-id').value = this.dataset.sc;
            }
            modalReprocess.style.display = 'flex';
        });
    });

    document.getElementById('form-reprocess').addEventListener('submit', async function(e) {
        e.preventDefault();
        const id = document.getElementById('reprocess-log-id').value;
        const centerId = document.getElementById('reprocess-center-id').value;
        const comment = document.getElementById('reprocess-comment').value;
        const submitBtn = document.getElementById('btn-reprocess-submit');
        submitBtn.disabled = true;

        try {
            const res = await fetch('/api/admin/mail/ingest/' + id + '/reprocess', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({
                    target_service_center_id: centerId ? parseInt(centerId, 10) : null,
                    custom_comment: comment
                })
            });
            const data = await res.json();
            if (data.success) {
                closeReprocess();
                showAlert('success', data.data.message);
                setTimeout(() => location.reload(), 1000);
            } else {
                showAlert('danger', data.error ? data.error.message : 'Fehler beim Reprozessieren');
                submitBtn.disabled = false;
            }
        } catch (err) {
            showAlert('danger', 'Netzwerkfehler: ' + err.message);
            submitBtn.disabled = false;
        }
    });
});
</script>
