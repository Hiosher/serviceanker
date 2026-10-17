<?php
/**
 * @var \App\Models\Ticket $ticket
 * @var ?\App\Models\ServiceCatalogItem $catalogItem
 * @var list<\App\Models\TicketComment> $comments
 * @var list<\App\Models\TicketAttachment> $attachments
 * @var list<\App\Enums\TicketStatus> $allowedNextStatuses
 * @var list<\App\Models\User> $assignableStaff
 * @var \App\Enums\UserRole $currentRole
 */
use App\Enums\TicketStatus;

$schemaFieldLabels = [];
if ($catalogItem !== null) {
    foreach ($catalogItem->formSchema as $fDef) {
        if (isset($fDef['name'], $fDef['label'])) {
            $schemaFieldLabels[(string) $fDef['name']] = (string) $fDef['label'];
        }
    }
}
?>
<!-- Live-Indikator für Agent Collision Detection & Optimistic Locking (Meilenstein 2) -->
<div id="ticket-collaboration-root"
     data-ticket-id="<?= e($ticket->id) ?>"
     data-ticket-version="<?= e($ticket->version) ?>">

    <div id="collision-banner" class="alert alert-warning mb-lg" style="display:none;" role="status" aria-live="polite">
        <strong>⚠️ Live-Kollisionswarnung (Agent Collision Detection):</strong>
        <span id="collision-banner-text"></span>
    </div>

    <div id="outdated-banner" class="alert alert-error mb-lg" style="display:none;" role="alert">
        <strong>🔄 Versionskonflikt erkannt (Optimistic Locking):</strong>
        Dieses Ticket wurde zwischenzeitlich im Hintergrund geändert.
        <a href="/tickets/<?= e($ticket->id) ?>" class="btn btn-outline btn-sm" style="margin-left:0.5rem;">Ansicht jetzt aktualisieren</a>
    </div>

    <div class="grid-ticket-detail">
        <!-- Linke Hauptspalte: Ticket-Details, Dynamische Katalogfelder & Kommunikations-Timeline -->
        <div class="form-stack">
            <section class="card">
                <div class="card-header flex-between">
                    <div>
                        <div class="badge-list" style="margin-bottom:0.4rem;">
                            <span class="badge text-mono"><?= e($ticket->ticketNumber) ?></span>
                            <span class="badge <?= e($ticket->type->badgeClass()) ?>"><?= e($ticket->type->label()) ?></span>
                            <span class="badge <?= e($ticket->priority->badgeClass()) ?>"><?= e($ticket->priority->label()) ?></span>
                            <?php $status = $ticket->status; require dirname(__DIR__) . '/partials/status_badge.php'; ?>
                            <span class="badge" title="Optimistic-Locking-Versionszähler">Version v<?= e($ticket->version) ?></span>
                        </div>
                        <h2 style="font-size:1.25rem;"><?= e($ticket->title) ?></h2>
                    </div>
                    <a href="/tickets" class="btn btn-outline btn-sm">&larr; Zur Übersicht</a>
                </div>

                <?php if ($ticket->isSlaPaused()): ?>
                    <div class="alert alert-info mb-lg">
                        ⏸ <strong>SLA-Uhr pausiert (Stop-Watch-Prinzip):</strong>
                        Das Ticket befindet sich im Status <em>„<?= e($ticket->status->label()) ?>“</em>.
                        Die Netto-Bearbeitungszeit der IT ruht bis zur Rückmeldung.
                    </div>
                <?php endif; ?>

                <div class="ticket-description-box">
                    <div class="text-muted" style="font-size:0.8rem;margin-bottom:0.4rem;">
                        Gemeldet von <strong><?= e($ticket->requesterName) ?></strong>
                        <?php if ($ticket->requesterDepartment !== null): ?>
                            (<?= e($ticket->requesterDepartment) ?>)
                        <?php endif; ?>
                        am <?= e(\App\Core\View::formatLocal($ticket->createdAt, 'd.m.Y H:i:s')) ?> Uhr
                    </div>
                    <div class="ticket-body-text"><?= nl2br(e($ticket->description)) ?></div>
                </div>

                <?php if ($ticket->isServiceRequest() && $ticket->customFields !== null && $ticket->customFields !== []): ?>
                    <div class="mt-lg">
                        <h3 style="font-size:0.95rem;margin:0 0 0.5rem;">
                            🛒 Validierte Service-Katalog-Zusatzfelder
                            <?php if ($ticket->catalogItemName !== null): ?>
                                (<?= e($ticket->catalogItemName) ?>)
                            <?php endif; ?>
                        </h3>
                        <div class="custom-fields-grid">
                            <?php foreach ($ticket->customFields as $fieldKey => $fieldVal): ?>
                                <div class="custom-field-item">
                                    <span class="custom-field-label"><?= e($schemaFieldLabels[$fieldKey] ?? $fieldKey) ?></span>
                                    <span class="custom-field-value">
                                        <?= is_bool($fieldVal) ? ($fieldVal ? 'Ja' : 'Nein') : e($fieldVal) ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($ticket->resolutionSummary !== null && $ticket->resolutionSummary !== ''): ?>
                    <div class="resolution-box mt-lg">
                        <strong>✅ Dokumentierte Lösung (ITIL Resolution Summary):</strong>
                        <p style="margin:0.35rem 0 0;"><?= nl2br(e($ticket->resolutionSummary)) ?></p>
                        <?php if ($ticket->resolvedAt !== null): ?>
                            <small class="text-muted">
                                Gelöst am <?= e(\App\Core\View::formatLocal($ticket->resolvedAt, 'd.m.Y H:i:s')) ?> Uhr
                            </small>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Kommunikations-Stream: Öffentliche Kundenkommunikation vs. Interne Agenten-Notizen -->
            <section class="card">
                <div class="card-header flex-between">
                    <div>
                        <h2>Kommunikationsverlauf &amp; Aktivitätsprotokoll (<?= e(count($comments)) ?>)</h2>
                        <p class="text-muted">
                            <?php if ($currentRole->isStaff() || $currentRole === \App\Enums\UserRole::REVISOR): ?>
                                Sie sehen sowohl öffentliche Kundennachrichten als auch geschützte interne Agenten-Notizen (🔒).
                            <?php else: ?>
                                Öffentliche Kommunikation mit dem IT Service Desk.
                            <?php endif; ?>
                        </p>
                    </div>
                </div>

                <div class="comment-stream">
                    <?php if ($comments === []): ?>
                        <p class="text-muted text-center" style="padding:1rem 0;">
                            Noch keine Kommentare oder Rückfragen zu diesem Ticket vorhanden.
                        </p>
                    <?php else: ?>
                        <?php foreach ($comments as $comment): ?>
                            <article class="comment-card <?= $comment->isInternal ? 'comment-internal' : 'comment-public' ?>">
                                <header class="comment-header flex-between">
                                    <div>
                                        <strong><?= e($comment->authorName) ?></strong>
                                        <span class="badge"><?= e($comment->authorRole->label()) ?></span>
                                        <?php if ($comment->isInternal): ?>
                                            <span class="badge badge-internal">🔒 Interne Agenten-Notiz (für Melder unsichtbar)</span>
                                        <?php else: ?>
                                            <span class="badge badge-permission">🌐 Öffentliche Kundenkommunikation</span>
                                        <?php endif; ?>
                                    </div>
                                    <time class="text-mono text-muted">
                                        <?= e(\App\Core\View::formatLocal($comment->createdAt, 'd.m.Y H:i:s')) ?>
                                    </time>
                                </header>
                                <div class="comment-body"><?= nl2br(e($comment->body)) ?></div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if (!$currentRole->isReadOnly()): ?>
                    <hr style="border:0;border-top:1px solid var(--border-color);margin:1.5rem 0;">
                    <form method="post" action="/tickets/<?= e($ticket->id) ?>/comments" enctype="multipart/form-data" class="form-stack" data-collision-watch="true">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                        <div class="form-group">
                            <label for="comment-body">Neue Antwort oder Notiz verfassen</label>
                            <textarea id="comment-body" name="body" rows="4" class="form-control"
                                      placeholder="Nachricht an den Melder oder interne technische Dokumentation eingeben..."></textarea>
                        </div>

                        <div class="grid-two-col">
                            <?php if ($currentRole->isStaff()): ?>
                                <div class="form-group">
                                    <label for="visibility">Sichtbarkeit der Nachricht *</label>
                                    <select id="visibility" name="visibility" class="form-control">
                                        <option value="public">🌐 Öffentlich (für Kunden / Melder sichtbar)</option>
                                        <option value="internal">🔒 Interne Agenten-Notiz (nur für IT-Staff &amp; Revision)</option>
                                    </select>
                                </div>
                            <?php else: ?>
                                <input type="hidden" name="visibility" value="public">
                            <?php endif; ?>

                            <div class="form-group">
                                <label for="comment-attachment">Dateianhang beifügen (max. 10 MB)</label>
                                <input type="file" id="comment-attachment" name="attachment" class="form-control"
                                       accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
                            </div>
                        </div>

                        <div>
                            <button type="submit" class="btn btn-primary">Beitrag absenden</button>
                        </div>
                    </form>
                <?php endif; ?>
            </section>
        </div>

        <!-- Rechte Seitenleiste: Metadaten, State-Machine-Aktionen, Zuweisung & Dateianhänge -->
        <aside class="form-stack">
            <section class="card">
                <div class="card-header">
                    <h2>Prozess- &amp; Klassifizierungsdaten</h2>
                </div>
                <dl class="meta-list">
                    <dt>Ticket-Nummer</dt>
                    <dd class="text-mono"><?= e($ticket->ticketNumber) ?></dd>

                    <dt>ITIL-Prozesstyp</dt>
                    <dd><?= e($ticket->type->label()) ?></dd>

                    <dt>Kategorie</dt>
                    <dd><?= e($ticket->category) ?></dd>

                    <dt>Auswirkung (Impact)</dt>
                    <dd><?= e($ticket->impact->label()) ?></dd>

                    <dt>Dringlichkeit (Urgency)</dt>
                    <dd><?= e($ticket->urgency->label()) ?></dd>

                    <dt>Berechnete Priorität</dt>
                    <dd><span class="badge <?= e($ticket->priority->badgeClass()) ?>"><?= e($ticket->priority->label()) ?></span></dd>

                    <dt>Zugewiesener Agent</dt>
                    <dd><strong><?= e($ticket->assignedAgentName ?? '– Noch nicht zugewiesen –') ?></strong></dd>

                    <dt>Letzte Aktualisierung</dt>
                    <dd class="text-mono"><?= e(\App\Core\View::formatLocal($ticket->updatedAt, 'd.m.Y H:i:s')) ?></dd>
                </dl>
            </section>

            <?php if (!$currentRole->isReadOnly() && $allowedNextStatuses !== []): ?>
                <section class="card">
                    <div class="card-header">
                        <h2>Statuswechsel (ITIL State Machine)</h2>
                        <p class="text-muted">Erlaubte Übergänge für Ihre Rolle (<?= e($currentRole->label()) ?>)</p>
                    </div>

                    <form method="post" action="/tickets/<?= e($ticket->id) ?>/status" class="form-stack" data-collision-watch="true">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <input type="hidden" name="version" value="<?= e($ticket->version) ?>">

                        <div class="form-group">
                            <label for="next-status">Neuer Ziel-Status *</label>
                            <select id="next-status" name="status" class="form-control" required>
                                <?php foreach ($allowedNextStatuses as $nextStatus): ?>
                                    <option value="<?= e($nextStatus->value) ?>"
                                            data-requires-resolution="<?= $nextStatus->requiresResolutionSummary() ? '1' : '0' ?>"
                                            data-requires-comment="<?= $nextStatus->pausesSla() || ($ticket->status === TicketStatus::RESOLVED && $nextStatus === TicketStatus::IN_PROGRESS) ? '1' : '0' ?>">
                                        &rarr; <?= e($nextStatus->label()) ?>
                                        <?= $nextStatus->pausesSla() ? ' (⏸ pausiert SLA)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group" id="resolution-summary-group">
                            <label for="resolution_summary">Lösungstext (Pflicht bei Gelöst / Geschlossen, min. 10 Zeichen)</label>
                            <textarea id="resolution_summary" name="resolution_summary" rows="3" class="form-control"
                                      placeholder="Dokumentieren Sie die technische Lösung oder den Workaround..."><?= e($ticket->resolutionSummary ?? '') ?></textarea>
                        </div>

                        <div class="form-group">
                            <label for="status_comment">Kommentar / Rückfrage zum Statuswechsel (Pflicht bei Pending / Wiedereröffnung)</label>
                            <textarea id="status_comment" name="comment" rows="2" class="form-control"
                                      placeholder="Begründung oder Rückfrage an den Kunden / Lieferanten..."></textarea>
                        </div>

                        <?php if ($currentRole->isStaff()): ?>
                            <div class="form-group">
                                <label style="font-weight:normal;display:flex;align-items:center;gap:0.4rem;">
                                    <input type="checkbox" name="is_internal_comment" value="1">
                                    Begleitkommentar nur als interne Agenten-Notiz speichern
                                </label>
                            </div>
                        <?php endif; ?>

                        <button type="submit" class="btn btn-primary btn-block">Statusübergang ausführen</button>
                    </form>
                </section>
            <?php endif; ?>

            <?php if ($currentRole->isStaff() && \App\Core\Session::hasPermission('ticket.assign')): ?>
                <section class="card">
                    <div class="card-header">
                        <h2>Ticket-Zuweisung (Dispatching)</h2>
                    </div>
                    <form method="post" action="/tickets/<?= e($ticket->id) ?>/assign" class="form-stack">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <input type="hidden" name="version" value="<?= e($ticket->version) ?>">

                        <div class="form-group">
                            <label for="assigned_agent_id">Bearbeiter (IT-Staff)</label>
                            <select id="assigned_agent_id" name="assigned_agent_id" class="form-control">
                                <option value="">– Nicht zugewiesen (Queue) –</option>
                                <?php foreach ($assignableStaff as $staffUser): ?>
                                    <option value="<?= e($staffUser->id) ?>" <?= $ticket->assignedAgentId === $staffUser->id ? 'selected' : '' ?>>
                                        <?= e($staffUser->fullName()) ?> (<?= e($staffUser->role->value) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-outline btn-block">Zuweisung speichern</button>
                    </form>
                </section>
            <?php endif; ?>

            <!-- Sichere Dateianhänge (Außerhalb von public/ mit nosniff-Download) -->
            <section class="card">
                <div class="card-header">
                    <h2>Dateianhänge (<?= e(count($attachments)) ?>)</h2>
                    <p class="text-muted">Geprüft via <code>finfo_file</code> &amp; SHA-256</p>
                </div>

                <?php if ($attachments === []): ?>
                    <p class="text-muted" style="font-size:0.85rem;margin:0;">Keine Dateianhänge vorhanden.</p>
                <?php else: ?>
                    <ul class="attachment-list">
                        <?php foreach ($attachments as $att): ?>
                            <li class="attachment-item">
                                <div>
                                    <a href="/tickets/<?= e($ticket->id) ?>/attachments/<?= e($att->id) ?>" class="attachment-link">
                                        📎 <?= e($att->originalFilename) ?>
                                    </a>
                                    <?php if ($att->isInternal): ?>
                                        <span class="badge badge-internal">🔒 Intern</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted" style="font-size:0.75rem;">
                                    <?= e($att->formattedSize()) ?> &bull; <code><?= e($att->mimeType) ?></code>
                                    &bull; SHA-256: <code><?= e(substr($att->sha256Hash, 0, 12)) ?>…</code>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </aside>
    </div>
</div>
