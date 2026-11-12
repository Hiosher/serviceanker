<?php
declare(strict_types=1);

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

$canManageQueue = isset($canManageQueue)
    ? (bool) $canManageQueue
    : (\App\Core\Session::hasPermission('mail_queue.manage') && $userRole !== 'revisor');
?>

<div class="adm-mail-root" data-admin-mail-root>
    <div class="adm-mail-page-header">
        <div class="adm-mail-page-title-group">
            <a href="/admin/mail" class="adm-mail-back-link">
                <?= svg_icon('arrow-left') ?> Zurück
            </a>
            <h2 class="mt-0 mb-0">E-Mail-Überwachung</h2>
        </div>
        <div class="action-group">
            <?php if ($canManageQueue && $stats->failedCount > 0): ?>
                <button type="button" class="btn btn-secondary btn-sm" id="btn-batch-retry" data-service-center-id="<?= e((string) ($serviceCenterId ?? '')) ?>">
                    <?= svg_icon('rotate-ccw') ?> Alle <?= (int) $stats->failedCount ?> Fehlerhaften wiederholen
                </button>
            <?php endif; ?>
            <a href="?tab=<?= e($tab) ?><?= $serviceCenterId ? '&amp;service_center_id=' . (int) $serviceCenterId : '' ?>" class="btn btn-outline btn-sm">
                <?= svg_icon('refresh') ?> Aktualisieren
            </a>
        </div>
    </div>

    <div id="monitor-alert" class="adm-mail-feedback d-none"></div>

    <div class="adm-mail-kpi-grid">
        <div class="card adm-mail-kpi-card adm-mail-kpi-primary">
            <div class="adm-mail-kpi-label">Warteschlange</div>
            <div class="adm-mail-kpi-value"><?= (int) $stats->queuedCount ?></div>
            <small class="text-muted"><?= (int) $stats->sendingCount ?> im Versand</small>
        </div>

        <div class="card adm-mail-kpi-card adm-mail-kpi-danger">
            <div class="adm-mail-kpi-label">Fehlgeschlagen</div>
            <div class="adm-mail-kpi-value adm-mail-kpi-value-danger"><?= (int) $stats->failedCount ?></div>
            <small class="text-muted"><?= $stats->failedCount > 0 ? 'Prüfung nötig' : 'Keine Fehler' ?></small>
        </div>

        <div class="card adm-mail-kpi-card adm-mail-kpi-neutral">
            <div class="adm-mail-kpi-label">Storniert</div>
            <div class="adm-mail-kpi-value adm-mail-kpi-value-muted"><?= (int) $stats->cancelledCount ?></div>
            <small class="text-muted">Manuell abgebrochen</small>
        </div>

        <div class="card adm-mail-kpi-card adm-mail-kpi-success">
            <div class="adm-mail-kpi-label">Versendet (24h)</div>
            <div class="adm-mail-kpi-value adm-mail-kpi-value-success"><?= (int) $stats->sentCount24h ?></div>
            <small class="text-muted">Erfolgreich zugestellt</small>
        </div>

        <div class="card adm-mail-kpi-card adm-mail-kpi-revisor">
            <div class="adm-mail-kpi-label">Empfangen (24h)</div>
            <div class="adm-mail-kpi-value adm-mail-kpi-value-revisor"><?= (int) $stats->ingestTotal24h ?></div>
            <small class="text-muted"><?= (int) $stats->ingestSuppressed24h ?> unterdrückt &bull; <?= (int) $stats->ingestCreated24h ?> Tickets</small>
        </div>
    </div>

    <div class="card adm-mail-filter-card">
        <form method="GET" action="/admin/mail/monitor" class="adm-mail-filter-form">
            <input type="hidden" name="tab" value="<?= e($tab) ?>">

            <div class="form-group adm-mail-filter-grow">
                <label for="search">Suche (Empfänger, Absender, Betreff)</label>
                <input type="text" name="search" id="search" class="form-control" placeholder="Suchbegriff eingeben..."
                       value="<?= e($search ?? '') ?>">
            </div>

            <div class="form-group adm-mail-filter-field">
                <label for="service_center_id">Service-Center</label>
                <select name="service_center_id" id="service_center_id" class="form-control">
                    <?php if ($userRole !== 'teamlead' || count($allowedCenters) > 1): ?>
                        <option value="">– Alle Service-Center –</option>
                    <?php endif; ?>
                    <?php foreach ($allowedCenters as $c): ?>
                        <option value="<?= (int) $c->id ?>" <?= ($serviceCenterId === $c->id) ? 'selected' : '' ?>>
                            <?= e($c->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($tab === 'queue'): ?>
                <div class="form-group adm-mail-filter-field">
                    <label for="status">Status</label>
                    <select name="status" id="status" class="form-control">
                        <option value="">– Alle Status –</option>
                        <option value="queued" <?= ($rawStatus === 'queued') ? 'selected' : '' ?>>In Warteschlange</option>
                        <option value="sending" <?= ($rawStatus === 'sending') ? 'selected' : '' ?>>Wird gesendet</option>
                        <option value="sent" <?= ($rawStatus === 'sent') ? 'selected' : '' ?>>Versendet</option>
                        <option value="failed" <?= ($rawStatus === 'failed') ? 'selected' : '' ?>>Fehlgeschlagen</option>
                        <option value="cancelled" <?= ($rawStatus === 'cancelled') ? 'selected' : '' ?>>Abgebrochen</option>
                    </select>
                </div>
            <?php else: ?>
                <div class="form-group adm-mail-filter-field">
                    <label for="action">Aktion</label>
                    <select name="action" id="action" class="form-control">
                        <option value="">– Alle Aktionen –</option>
                        <option value="suppressed" <?= ($actionTaken === 'suppressed') ? 'selected' : '' ?>>Alle Unterdrückten</option>
                        <option value="suppressed_loop_header" <?= ($actionTaken === 'suppressed_loop_header') ? 'selected' : '' ?>>Schleifenschutz</option>
                        <option value="suppressed_rate_limit" <?= ($actionTaken === 'suppressed_rate_limit') ? 'selected' : '' ?>>Limit erreicht</option>
                        <option value="ticket_created" <?= ($actionTaken === 'ticket_created') ? 'selected' : '' ?>>Ticket erstellt</option>
                        <option value="comment_added" <?= ($actionTaken === 'comment_added') ? 'selected' : '' ?>>Kommentar hinzugefügt</option>
                        <option value="reprocessed" <?= ($actionTaken === 'reprocessed') ? 'selected' : '' ?>>Freigegeben</option>
                        <option value="ignored_duplicate" <?= ($actionTaken === 'ignored_duplicate') ? 'selected' : '' ?>>Duplikat</option>
                    </select>
                </div>
            <?php endif; ?>

            <div class="adm-mail-filter-actions">
                <button type="submit" class="btn btn-primary">Filtern</button>
                <a href="/admin/mail/monitor?tab=<?= e($tab) ?>" class="btn btn-secondary">Zurücksetzen</a>
            </div>
        </form>
    </div>

    <div class="adm-mail-subtab-nav">
        <a href="?tab=queue<?= $serviceCenterId ? '&amp;service_center_id=' . (int) $serviceCenterId : '' ?>"
           class="adm-mail-tab-btn<?= $tab === 'queue' ? ' active' : '' ?>">
            Ausgehend
            <?php if ($tab === 'queue'): ?>
                <span class="badge badge-neutral"><?= (int) $totalItems ?></span>
            <?php endif; ?>
        </a>
        <a href="?tab=ingest<?= $serviceCenterId ? '&amp;service_center_id=' . (int) $serviceCenterId : '' ?>"
           class="adm-mail-tab-btn<?= $tab === 'ingest' ? ' active' : '' ?>">
            Eingehend
            <?php if ($tab === 'ingest'): ?>
                <span class="badge badge-neutral"><?= (int) $totalItems ?></span>
            <?php endif; ?>
        </a>
    </div>

    <?php if ($tab === 'queue'): ?>
        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>ID &amp; Center</th>
                            <th>Empfänger</th>
                            <th>Betreff</th>
                            <th>Status</th>
                            <th>Versuche</th>
                            <th>Zeitpunkt / Fehler</th>
                            <th class="text-right">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($queueItems)): ?>
                            <tr>
                                <td colspan="7" class="empty-cell">Keine E-Mails in der Warteschlange.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($queueItems as $item): ?>
                                <?php
                                $queueBadgeClass = match ($item->status) {
                                    \App\Enums\MailQueueStatus::QUEUED    => 'badge-info',
                                    \App\Enums\MailQueueStatus::SENDING   => 'badge-warning',
                                    \App\Enums\MailQueueStatus::SENT      => 'badge-success',
                                    \App\Enums\MailQueueStatus::FAILED    => 'badge-danger',
                                    \App\Enums\MailQueueStatus::CANCELLED => 'badge-neutral',
                                };
                                ?>
                                <tr id="queue-row-<?= (int) $item->id ?>">
                                    <td>
                                        <strong class="text-mono">#<?= (int) $item->id ?></strong>
                                        <div class="adm-mail-meta"><?= e($item->serviceCenterName ?? 'Standard') ?></div>
                                    </td>
                                    <td>
                                        <strong><?= e($item->recipientEmail) ?></strong>
                                        <?php if (!empty($item->recipientName)): ?>
                                            <div class="adm-mail-meta"><?= e($item->recipientName) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?= e($item->subject) ?></strong>
                                        <?php if ($item->ticketId): ?>
                                            <div class="adm-mail-meta">
                                                Ticket: <a href="/tickets/<?= (int) $item->ticketId ?>">#<?= e((string) ($item->ticketNumber ?? $item->ticketId)) ?></a>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= $queueBadgeClass ?>"><?= e($item->status->label()) ?></span>
                                    </td>
                                    <td>
                                        <code><?= (int) $item->attempts ?> / <?= (int) $item->maxAttempts ?></code>
                                    </td>
                                    <td>
                                        <?php if ($item->status === \App\Enums\MailQueueStatus::CANCELLED): ?>
                                            <div class="adm-mail-meta">
                                                Storniert: <?= $item->cancelledAt !== null ? e(\App\Core\View::formatLocal($item->cancelledAt, 'd.m.Y H:i:s')) : '–' ?>
                                                <?php if ($item->cancelledByUserName): ?>
                                                    (von <?= e($item->cancelledByUserName) ?>)
                                                <?php endif; ?>
                                            </div>
                                        <?php elseif ($item->status === \App\Enums\MailQueueStatus::FAILED && !empty($item->lastError)): ?>
                                            <div class="adm-mail-error-snippet" title="<?= e($item->lastError) ?>">
                                                <?= e(function_exists('mb_substr') ? mb_substr($item->lastError, 0, 70) . '...' : substr($item->lastError, 0, 70) . '...') ?>
                                            </div>
                                        <?php elseif ($item->status === \App\Enums\MailQueueStatus::SENT): ?>
                                            <div class="adm-mail-meta">
                                                Gesendet: <?= $item->sentAt !== null ? e(\App\Core\View::formatLocal($item->sentAt, 'd.m.Y H:i:s')) : '–' ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="adm-mail-meta">
                                                Geplant: <?= e(\App\Core\View::formatLocal($item->scheduledAt, 'd.m.Y H:i:s')) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="adm-mail-actions-cell">
                                        <div class="action-group">
                                            <?php if ($canManageQueue): ?>
                                                <?php if ($item->status === \App\Enums\MailQueueStatus::FAILED || $item->status === \App\Enums\MailQueueStatus::CANCELLED): ?>
                                                    <button type="button" class="btn btn-sm btn-secondary action-retry-queue" data-id="<?= (int) $item->id ?>">
                                                        Wiederholen
                                                    </button>
                                                <?php endif; ?>
                                                <?php if ($item->status !== \App\Enums\MailQueueStatus::SENT && $item->status !== \App\Enums\MailQueueStatus::CANCELLED): ?>
                                                    <button type="button" class="btn btn-sm btn-danger action-cancel-queue" data-id="<?= (int) $item->id ?>">
                                                        Abbrechen
                                                    </button>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <button type="button" class="btn btn-sm btn-outline action-details-queue"
                                                    data-id="<?= (int) $item->id ?>"
                                                    data-subject="<?= e($item->subject) ?>"
                                                    data-error="<?= e($item->lastError ?? '') ?>"
                                                    data-header="<?= e($item->messageIdHeader) ?>"
                                                    data-body="<?= e($item->bodyText) ?>">
                                                Details
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>ID &amp; Center</th>
                            <th>Absender</th>
                            <th>Betreff</th>
                            <th>Status</th>
                            <th>Grund</th>
                            <th>Ticket</th>
                            <th>Zeitpunkt</th>
                            <th class="text-right">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($ingestLogs)): ?>
                            <tr>
                                <td colspan="8" class="empty-cell">Keine Einträge vorhanden.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($ingestLogs as $log): ?>
                                <tr id="ingest-row-<?= (int) $log->id ?>">
                                    <td>
                                        <strong class="text-mono">#<?= (int) $log->id ?></strong>
                                        <div class="adm-mail-meta"><?= e($log->serviceCenterName ?? 'Standard') ?></div>
                                    </td>
                                    <td>
                                        <strong><?= e($log->senderEmail) ?></strong>
                                    </td>
                                    <td>
                                        <strong><?= e($log->subject) ?></strong>
                                        <div class="adm-mail-meta-xs"><code><?= e($log->messageId) ?></code></div>
                                    </td>
                                    <td>
                                        <?php if ($log->actionTaken === 'ticket_created'): ?>
                                            <span class="badge badge-success">Ticket erstellt</span>
                                        <?php elseif ($log->actionTaken === 'comment_added'): ?>
                                            <span class="badge badge-info">Kommentar ergänzt</span>
                                        <?php elseif ($log->actionTaken === 'reprocessed'): ?>
                                            <span class="badge badge-primary">Freigegeben</span>
                                        <?php elseif (str_starts_with($log->actionTaken, 'suppressed_')): ?>
                                            <span class="badge badge-danger">Unterdrückt</span>
                                        <?php else: ?>
                                            <span class="badge badge-neutral"><?= e($log->actionTaken) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="adm-mail-reason-cell">
                                        <?= e($log->suppressionReason ?? '–') ?>
                                    </td>
                                    <td>
                                        <?php if ($log->ticketId): ?>
                                            <a href="/tickets/<?= (int) $log->ticketId ?>" class="text-mono">
                                                #<?= e((string) ($log->ticketNumber ?? $log->ticketId)) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">–</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="text-mono"><?= e(\App\Core\View::formatLocal($log->processedAt, 'd.m.Y H:i:s')) ?></div>
                                        <?php if ($log->isReprocessed()): ?>
                                            <div class="adm-mail-meta-xs text-success">
                                                Freigegeben <?= $log->reprocessedAt !== null ? e(\App\Core\View::formatLocal($log->reprocessedAt, 'd.m.Y H:i')) : '' ?>
                                                <?php if ($log->reprocessedByUserName): ?>
                                                    (von <?= e($log->reprocessedByUserName) ?>)
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="adm-mail-actions-cell">
                                        <div class="action-group">
                                            <?php if ($canManageQueue && $log->isSuppressed() && !$log->isReprocessed()): ?>
                                                <button type="button" class="btn btn-sm btn-secondary action-reprocess-ingest"
                                                        data-id="<?= (int) $log->id ?>"
                                                        data-sender="<?= e($log->senderEmail) ?>"
                                                        data-subject="<?= e($log->subject) ?>"
                                                        data-sc="<?= e((string) ($log->serviceCenterId ?? '')) ?>">
                                                    Als Ticket freigeben
                                                </button>
                                            <?php endif; ?>
                                            <button type="button" class="btn btn-sm btn-outline action-details-ingest"
                                                    data-id="<?= (int) $log->id ?>"
                                                    data-sender="<?= e($log->senderEmail) ?>"
                                                    data-subject="<?= e($log->subject) ?>"
                                                    data-headers="<?= e($log->rawHeaders ?? 'Keine Roh-Header aufgezeichnet.') ?>">
                                                Kopfzeilen
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($totalPages > 1): ?>
        <div class="adm-mail-pagination">
            <div class="adm-mail-meta">
                Seite <?= (int) $page ?> von <?= (int) $totalPages ?> (Gesamt: <?= (int) $totalItems ?>)
            </div>
            <div class="adm-mail-page-links">
                <?php if ($page > 1): ?>
                    <a href="?tab=<?= e($tab) ?>&amp;page=<?= (int) ($page - 1) ?><?= $serviceCenterId ? '&amp;service_center_id=' . (int) $serviceCenterId : '' ?><?= $rawStatus ? '&amp;status=' . e($rawStatus) : '' ?><?= $actionTaken ? '&amp;action=' . e($actionTaken) : '' ?><?= $search ? '&amp;search=' . e(urlencode($search)) : '' ?>" class="btn btn-sm btn-secondary">
                        <?= svg_icon('chevron-left') ?> Vorherige
                    </a>
                <?php endif; ?>

                <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                    <a href="?tab=<?= e($tab) ?>&amp;page=<?= (int) $p ?><?= $serviceCenterId ? '&amp;service_center_id=' . (int) $serviceCenterId : '' ?><?= $rawStatus ? '&amp;status=' . e($rawStatus) : '' ?><?= $actionTaken ? '&amp;action=' . e($actionTaken) : '' ?><?= $search ? '&amp;search=' . e(urlencode($search)) : '' ?>"
                       class="btn btn-sm btn-secondary<?= ($p === $page) ? ' adm-mail-page-active' : '' ?>">
                        <?= (int) $p ?>
                    </a>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="?tab=<?= e($tab) ?>&amp;page=<?= (int) ($page + 1) ?><?= $serviceCenterId ? '&amp;service_center_id=' . (int) $serviceCenterId : '' ?><?= $rawStatus ? '&amp;status=' . e($rawStatus) : '' ?><?= $actionTaken ? '&amp;action=' . e($actionTaken) : '' ?><?= $search ? '&amp;search=' . e(urlencode($search)) : '' ?>" class="btn btn-sm btn-secondary">
                        Nächste <?= svg_icon('chevron-right') ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div id="modal-details" class="adm-mail-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="modal-details-title">
        <div class="adm-mail-modal-card adm-mail-modal-card-lg">
            <div class="adm-mail-modal-header">
                <h3 id="modal-details-title">Details</h3>
                <button type="button" class="btn btn-ghost btn-sm" id="modal-details-close" data-adm-mail-modal-close aria-label="Schließen">
                    <?= svg_icon('x') ?>
                </button>
            </div>
            <div class="adm-mail-modal-body">
                <pre id="modal-details-content" class="adm-mail-pre"></pre>
            </div>
            <div class="adm-mail-modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" id="modal-details-close-btn" data-adm-mail-modal-close>Schließen</button>
            </div>
        </div>
    </div>

    <div id="modal-reprocess" class="adm-mail-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="modal-reprocess-title">
        <div class="adm-mail-modal-card">
            <div class="adm-mail-modal-header">
                <h3 id="modal-reprocess-title">E-Mail als Ticket freigeben</h3>
                <button type="button" class="btn btn-ghost btn-sm" id="modal-reprocess-close" data-adm-mail-modal-close aria-label="Schließen">
                    <?= svg_icon('x') ?>
                </button>
            </div>
            <form id="form-reprocess">
                <div class="adm-mail-modal-body">
                    <input type="hidden" id="reprocess-log-id" value="">
                    <div class="form-group">
                        <label>Absender &amp; Betreff</label>
                        <div id="reprocess-info" class="adm-mail-info-pill"></div>
                    </div>
                    <div class="form-group">
                        <label for="reprocess-center-id">Service-Center</label>
                        <select id="reprocess-center-id" class="form-control">
                            <?php foreach ($allowedCenters as $c): ?>
                                <option value="<?= (int) $c->id ?>"><?= e($c->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-0">
                        <label for="reprocess-comment">Notiz (optional)</label>
                        <textarea id="reprocess-comment" class="form-control" rows="3" placeholder="Optionale interne Notiz..."></textarea>
                    </div>
                </div>
                <div class="adm-mail-modal-footer">
                    <button type="button" class="btn btn-outline btn-sm" id="modal-reprocess-cancel" data-adm-mail-modal-close>Abbrechen</button>
                    <button type="submit" class="btn btn-secondary btn-sm" id="btn-reprocess-submit">Freigeben</button>
                </div>
            </form>
        </div>
    </div>
</div>
