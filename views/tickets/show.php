<?php
/**
 * @var \App\Models\Ticket $ticket
 * @var ?\App\Models\ServiceCatalogItem $catalogItem
 * @var list<\App\Models\TicketComment> $comments
 * @var list<\App\Models\TicketAttachment> $attachments
 * @var list<\App\Enums\TicketStatus> $allowedNextStatuses
 * @var list<\App\Models\User> $assignableStaff
 * @var \App\Enums\UserRole $currentRole
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 */
use App\Enums\TicketStatus;

$serviceCenters = $serviceCenters ?? [];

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
                            Validierte Service-Katalog-Zusatzfelder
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
                            <?php $commentEmail = ($emailsByCommentId ?? [])[$comment->id] ?? null; ?>
                            <article class="comment-card <?= $comment->isInternal ? 'comment-internal' : ($comment->isEmail ? 'comment-email' : 'comment-public') ?>" style="<?= $comment->isEmail ? 'border-left: 3px solid var(--color-primary, #2563eb);' : '' ?>">
                                <header class="comment-header flex-between">
                                    <div>
                                        <strong><?= e($comment->authorName) ?></strong>
                                        <span class="badge"><?= e($comment->authorRole->label()) ?></span>
                                        <?php if ($comment->isEmail): ?>
                                            <?php if ($commentEmail !== null && $commentEmail->direction->isOutbound()): ?>
                                                <span class="badge badge-primary">✉️ Ausgehende E-Mail an: <?= e($commentEmail->recipientEmail) ?></span>
                                            <?php elseif ($commentEmail !== null && $commentEmail->direction->isInbound()): ?>
                                                <span class="badge badge-success">📥 Eingehende E-Mail von: <?= e($commentEmail->senderEmail) ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-primary">✉️ E-Mail-Kommunikation</span>
                                            <?php endif; ?>
                                        <?php elseif ($comment->isInternal): ?>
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
                                <?php if ($commentEmail !== null): ?>
                                    <details style="margin-top:0.5rem;font-size:0.8rem;color:var(--text-muted, #64748b);">
                                        <summary style="cursor:pointer;user-select:none;">E-Mail-Header &amp; Threading-Details</summary>
                                        <div style="padding:0.4rem;background:var(--bg-secondary, #f8fafc);border-radius:4px;margin-top:0.25rem;">
                                            <div><strong>Message-ID:</strong> <code><?= e($commentEmail->messageId) ?></code></div>
                                            <?php if ($commentEmail->inReplyTo !== null): ?>
                                                <div><strong>In-Reply-To:</strong> <code><?= e($commentEmail->inReplyTo) ?></code></div>
                                            <?php endif; ?>
                                            <?php if ($commentEmail->ccEmails !== null): ?>
                                                <div><strong>CC:</strong> <?= e($commentEmail->ccEmails) ?></div>
                                            <?php endif; ?>
                                            <div><strong>Betreff:</strong> <?= e($commentEmail->subject) ?></div>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if (!$currentRole->isReadOnly()): ?>
                    <hr style="border:0;border-top:1px solid var(--border-color);margin:1.5rem 0;">

                    <?php if ($currentRole->isStaff()): ?>
                        <div class="tabs-nav mb-md" style="display:flex;gap:0.5rem;border-bottom:1px solid var(--border-color);padding-bottom:0.5rem;">
                            <button type="button" class="btn btn-sm btn-primary" id="tab-btn-comment" onclick="showTicketActionTab('comment')">💬 Portal-Kommentar / Notiz</button>
                            <button type="button" class="btn btn-sm btn-outline" id="tab-btn-email" onclick="showTicketActionTab('email')">✉️ E-Mail verfassen</button>
                        </div>
                    <?php endif; ?>

                    <form id="form-ticket-comment" method="post" action="/tickets/<?= e($ticket->id) ?>/comments" enctype="multipart/form-data" class="form-stack" data-collision-watch="true">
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

                    <?php if ($currentRole->isStaff()): ?>
                        <form id="form-ticket-email" method="post" action="/tickets/<?= e($ticket->id) ?>/email" enctype="multipart/form-data" class="form-stack" style="display:none;" data-collision-watch="true">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                            <!-- Fester Absender-Badge (Service-Center) -->
                            <div class="alert alert-info" style="margin-bottom:1rem;display:flex;align-items:center;justify-content:space-between;">
                                <div>
                                    <strong>Absender (Service-Center):</strong>
                                    <?= e($senderContext['name'] ?? 'Support') ?> &lt;<?= e($senderContext['email'] ?? 'support@serviceanker.local') ?>&gt;
                                    <span class="badge" style="margin-left:0.5rem;">Center: <?= e($senderContext['serviceCenterName'] ?? 'Allgemein') ?></span>
                                </div>
                                <span class="text-muted" style="font-size:0.8rem;">(unveränderlich)</span>
                            </div>

                            <!-- Empfängerauswahl -->
                            <div class="card" style="padding:0.75rem;background:var(--bg-secondary, #f8fafc);border:1px solid var(--border-color);margin-bottom:1rem;">
                                <label style="font-weight:600;margin-bottom:0.5rem;display:block;">Empfänger auswählen *</label>
                                <div style="display:flex;gap:1.5rem;margin-bottom:0.5rem;">
                                    <label style="cursor:pointer;display:inline-flex;align-items:center;gap:0.35rem;">
                                        <input type="radio" name="recipient_type" value="requester" checked onchange="toggleRecipientType(this.value)">
                                        <span><strong>Melder:</strong> <?= e($ticket->requesterName) ?> &lt;<?= e($ticket->requesterEmail) ?>&gt;</span>
                                    </label>
                                    <label style="cursor:pointer;display:inline-flex;align-items:center;gap:0.35rem;">
                                        <input type="radio" name="recipient_type" value="third_party" onchange="toggleRecipientType(this.value)">
                                        <span>Externer Dritter / Lieferant / Partner</span>
                                    </label>
                                </div>

                                <div id="email-requester-display" style="font-size:0.85rem;color:var(--text-muted);">
                                    <input type="hidden" id="recipient-email-requester" name="recipient_email" value="<?= e($ticket->requesterEmail) ?>">
                                    <input type="hidden" id="recipient-name-requester" name="recipient_name" value="<?= e($ticket->requesterName) ?>">
                                </div>

                                <div id="email-third-party-fields" style="display:none;" class="grid-two-col mt-sm">
                                    <div class="form-group">
                                        <label for="recipient-email-ext">E-Mail-Adresse des Dritten *</label>
                                        <input type="email" id="recipient-email-ext" class="form-control" placeholder="z. B. support@dell.com oder dienstleister@partner.de">
                                    </div>
                                    <div class="form-group">
                                        <label for="recipient-name-ext">Name / Firmenname (optional)</label>
                                        <input type="text" id="recipient-name-ext" class="form-control" placeholder="z. B. Dell ProSupport oder Telekom Netzbetrieb">
                                    </div>
                                </div>

                                <div class="form-group mt-sm">
                                    <label for="email-cc">CC (weitere Empfänger, kommagetrennt, optional)</label>
                                    <input type="text" id="email-cc" name="cc_emails" class="form-control" placeholder="z. B. teamleitung@firma.de, partner@extern.de">
                                </div>
                            </div>

                            <!-- Betreff -->
                            <div class="form-group">
                                <label for="email-subject">Betreff *</label>
                                <input type="text" id="email-subject" name="subject" class="form-control"
                                       value="[<?= e($ticket->ticketNumber) ?>] <?= e($ticket->title) ?>" required>
                            </div>

                            <!-- E-Mail-Body -->
                            <div class="form-group">
                                <label for="email-body">Nachrichtentext *</label>
                                <textarea id="email-body" name="body" rows="6" class="form-control"
                                          placeholder="Nachricht an den Empfänger formulieren..." required></textarea>
                            </div>

                            <!-- Signatur-Vorschau -->
                            <?php if (!empty($senderContext['signatureText'])): ?>
                                <details style="margin-bottom:1rem;font-size:0.85rem;color:var(--text-muted);">
                                    <summary style="cursor:pointer;">✍️ Center-Signatur-Vorschau anzeigen</summary>
                                    <div style="padding:0.5rem;background:var(--bg-secondary, #f8fafc);border-radius:4px;white-space:pre-wrap;margin-top:0.25rem;border:1px solid var(--border-color);"><?= e($senderContext['signatureText']) ?></div>
                                </details>
                            <?php endif; ?>

                            <!-- Statuswechsel-Option & Anhang -->
                            <div class="grid-two-col">
                                <div class="form-group">
                                    <label for="email-transition-status">Status nach Versand ändern (Netto-SLA)</label>
                                    <select id="email-transition-status" name="transition_status" class="form-control">
                                        <option value="">Status nicht ändern (aktuell: <?= e($ticket->status->label()) ?>)</option>
                                        <option value="pending_customer" selected>⏸ Warten auf Kunde (pending_customer – pausiert Netto-SLA)</option>
                                        <option value="pending_vendor">⏸ Warten auf Lieferant / Dritter (pending_vendor – pausiert Netto-SLA)</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="email-attachment">Dateianhang beifügen (max. 10 MB)</label>
                                    <input type="file" id="email-attachment" name="attachment" class="form-control"
                                           accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
                                </div>
                            </div>

                            <div>
                                <button type="submit" class="btn btn-primary">✉️ E-Mail jetzt senden &amp; im Verlauf erfassen</button>
                            </div>
                        </form>

                        <script>
                        function showTicketActionTab(tab) {
                            const btnComment = document.getElementById('tab-btn-comment');
                            const btnEmail = document.getElementById('tab-btn-email');
                            const formComment = document.getElementById('form-ticket-comment');
                            const formEmail = document.getElementById('form-ticket-email');

                            if (tab === 'email') {
                                btnEmail.classList.remove('btn-outline');
                                btnEmail.classList.add('btn-primary');
                                btnComment.classList.remove('btn-primary');
                                btnComment.classList.add('btn-outline');
                                formComment.style.display = 'none';
                                formEmail.style.display = 'block';
                            } else {
                                btnComment.classList.remove('btn-outline');
                                btnComment.classList.add('btn-primary');
                                btnEmail.classList.remove('btn-primary');
                                btnEmail.classList.add('btn-outline');
                                formEmail.style.display = 'none';
                                formComment.style.display = 'block';
                            }
                        }

                        function toggleRecipientType(type) {
                            const reqDisplay = document.getElementById('email-requester-display');
                            const extFields = document.getElementById('email-third-party-fields');
                            const reqEmail = document.getElementById('recipient-email-requester');
                            const reqName = document.getElementById('recipient-name-requester');
                            const extEmail = document.getElementById('recipient-email-ext');
                            const extName = document.getElementById('recipient-name-ext');
                            const statusSelect = document.getElementById('email-transition-status');

                            if (type === 'third_party') {
                                reqDisplay.style.display = 'none';
                                extFields.style.display = 'grid';
                                reqEmail.removeAttribute('name');
                                reqName.removeAttribute('name');
                                extEmail.setAttribute('name', 'recipient_email');
                                extName.setAttribute('name', 'recipient_name');
                                extEmail.required = true;
                                if (statusSelect) {
                                    statusSelect.value = 'pending_vendor';
                                }
                            } else {
                                reqDisplay.style.display = 'block';
                                extFields.style.display = 'none';
                                extEmail.removeAttribute('name');
                                extName.removeAttribute('name');
                                extEmail.required = false;
                                reqEmail.setAttribute('name', 'recipient_email');
                                reqName.setAttribute('name', 'recipient_name');
                                if (statusSelect) {
                                    statusSelect.value = 'pending_customer';
                                }
                            }
                        }
                        </script>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>

        <!-- Rechte Seitenleiste: Netto-SLA-Monitor, Sub-Tasks, Metadaten, State-Machine-Aktionen, Zuweisung & Dateianhänge -->
        <aside class="form-stack">
            <?php if (isset($slaMetrics)): ?>
                <section class="card">
                    <div class="card-header flex-between">
                        <div>
                            <h2>Netto-SLA-Monitor</h2>
                            <p class="text-muted"><?= e($slaMetrics->profile !== null ? $slaMetrics->profile->name : ($ticket->slaProfileName ?? 'Standard-SLA')) ?></p>
                        </div>
                        <span class="badge <?= e($slaMetrics->status->badgeClass()) ?>">
                            <?= e($slaMetrics->status->label()) ?>
                        </span>
                    </div>

                    <div style="margin-bottom:0.8rem;">
                        <div class="flex-between" style="font-size:0.82rem;margin-bottom:0.25rem;">
                            <span>Netto-Lösungszeit verbraucht</span>
                            <strong class="text-mono"><?= e($slaMetrics->consumedPercentage) ?>%</strong>
                        </div>
                        <div style="background:var(--border-color);border-radius:999px;height:8px;overflow:hidden;">
                            <div style="width:<?= e(min(100, (int) round($slaMetrics->consumedPercentage))) ?>%;height:100%;background:<?= $slaMetrics->status === \App\Enums\SlaStatus::BREACHED ? 'var(--color-danger, #dc2626)' : ($slaMetrics->status === \App\Enums\SlaStatus::WARNING ? 'var(--color-warning, #d97706)' : 'var(--color-primary, #2563eb)') ?>;"></div>
                        </div>
                    </div>

                    <dl class="meta-list">
                        <dt>Reaktionsziel (UTC/Lokal)</dt>
                        <dd class="text-mono">
                            <?= $slaMetrics->firstResponseDueAt !== null ? e(\App\Core\View::formatLocal($slaMetrics->firstResponseDueAt, 'd.m.Y H:i')) : '–' ?>
                        </dd>

                        <dt>Lösungsziel (Netto)</dt>
                        <dd class="text-mono">
                            <strong><?= $slaMetrics->resolutionDueAt !== null ? e(\App\Core\View::formatLocal($slaMetrics->resolutionDueAt, 'd.m.Y H:i')) : '–' ?></strong>
                        </dd>

                        <dt>Verstrichene Netto-Zeit</dt>
                        <dd class="text-mono"><?= e($slaMetrics->formattedElapsedBusinessTime()) ?></dd>

                        <dt>Restzeit (Netto)</dt>
                        <dd class="text-mono"><?= e($slaMetrics->formattedRemainingBusinessTime()) ?></dd>

                        <dt>Pausierte Zeit (Pending)</dt>
                        <dd class="text-mono"><?= e($slaMetrics->formattedTotalPausedTime()) ?> <?= $slaMetrics->isPaused ? '(⏸ aktiv)' : '' ?></dd>
                    </dl>

                    <?php if (!empty($slaPauses)): ?>
                        <hr style="border:0;border-top:1px solid var(--border-color);margin:0.8rem 0;">
                        <div style="font-size:0.8rem;">
                            <strong>SLA-Pausen-Historie (Stop-Watch):</strong>
                            <ul style="margin:0.35rem 0 0 1rem;padding:0;">
                                <?php foreach ($slaPauses as $pause): ?>
                                    <li>
                                        <code><?= e($pause->pauseStatus->value) ?></code>:
                                        <?= e(\App\Core\View::formatLocal($pause->startedAt, 'd.m. H:i')) ?>
                                        &rarr;
                                        <?= $pause->endedAt !== null ? e(\App\Core\View::formatLocal($pause->endedAt, 'd.m. H:i')) . ' (' . e($pause->formattedNetDuration()) . ')' : '<em>läuft</em>' ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if (!empty($subtasks)): ?>
                <section class="card">
                    <div class="card-header">
                        <h2>Parallele Workflow-Subtasks (<?= e(count($subtasks)) ?>)</h2>
                        <p class="text-muted">Automatisch erzeugt durch Event-Dispatcher</p>
                    </div>
                    <div class="form-stack" style="gap:0.5rem;">
                        <?php foreach ($subtasks as $subtask): ?>
                            <div class="custom-field-item flex-between" style="align-items:center;">
                                <div>
                                    <div style="<?= $subtask->isCompleted ? 'text-decoration:line-through;opacity:0.75;' : 'font-weight:600;' ?>">
                                        <?= $subtask->isCompleted ? '✅' : '⬜' ?> <?= e($subtask->title) ?>
                                    </div>
                                    <div class="text-muted" style="font-size:0.75rem;">
                                        Team: <strong><?= e($subtask->assignedGroup) ?></strong>
                                        <?php if ($subtask->completedByUserName !== null): ?>
                                            &bull; Erledigt von <?= e($subtask->completedByUserName) ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if ($currentRole->isStaff()): ?>
                                    <form method="post" action="/tickets/<?= e($ticket->id) ?>/subtasks/<?= e($subtask->id) ?>/toggle">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <button type="submit" class="btn btn-outline btn-sm">
                                            <?= $subtask->isCompleted ? 'Öffnen' : 'Erledigen' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <section class="card">
                <div class="card-header">
                    <h2>Prozess- &amp; Klassifizierungsdaten</h2>
                </div>
                <dl class="meta-list">
                    <dt>Ticket-Nummer</dt>
                    <dd class="text-mono"><?= e($ticket->ticketNumber) ?></dd>

                    <dt>ITIL-Prozesstyp</dt>
                    <dd><?= e($ticket->type->label()) ?></dd>

                    <dt>Service-Center</dt>
                    <dd>
                        <span class="badge" style="background:#e0f2fe;color:#0369a1;font-weight:600;">
                            🏢 <?= e($ticket->serviceCenterName ?? 'IT') ?>
                        </span>
                    </dd>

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

                <?php if ($currentRole->isStaff() && \App\Core\Session::hasPermission('sla.override') && !empty($impacts) && !empty($urgencies)): ?>
                    <hr style="border:0;border-top:1px solid var(--border-color);margin:1rem 0;">
                    <form method="post" action="/tickets/<?= e($ticket->id) ?>/priority" class="form-stack">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <input type="hidden" name="version" value="<?= e($ticket->version) ?>">
                        <h3 style="font-size:0.9rem;margin:0;">Prioritätsmatrix &amp; SLA neu berechnen</h3>

                        <div class="form-group">
                            <label for="override-impact">Auswirkung (Impact)</label>
                            <select id="override-impact" name="impact" class="form-control">
                                <?php foreach ($impacts as $imp): ?>
                                    <option value="<?= e($imp->value) ?>" <?= $ticket->impact === $imp ? 'selected' : '' ?>>
                                        <?= e($imp->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="override-urgency">Dringlichkeit (Urgency)</label>
                            <select id="override-urgency" name="urgency" class="form-control">
                                <?php foreach ($urgencies as $urg): ?>
                                    <option value="<?= e($urg->value) ?>" <?= $ticket->urgency === $urg ? 'selected' : '' ?>>
                                        <?= e($urg->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="override-reason">Revisionssichere Begründung (Pflicht) *</label>
                            <input type="text" id="override-reason" name="reason" class="form-control"
                                   placeholder="z.B. Ganze Abteilung betroffen..." required minlength="5">
                        </div>

                        <button type="submit" class="btn btn-outline btn-sm btn-block">Matrix &amp; SLA-Ziele aktualisieren</button>
                    </form>
                <?php endif; ?>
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

            <?php if ($currentRole->isStaff() && \App\Core\Session::hasPermission('ticket.transfer_center') && !empty($serviceCenters)): ?>
                <section class="card">
                    <div class="card-header">
                        <h2>Center-Transfer (ESM)</h2>
                        <p class="text-muted">An anderes Fach-Service-Center übergeben</p>
                    </div>
                    <form method="post" action="/tickets/<?= e($ticket->id) ?>/transfer-center" class="form-stack">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <input type="hidden" name="version" value="<?= e($ticket->version) ?>">

                        <div class="form-group">
                            <label for="target_service_center_id">Ziel-Service-Center *</label>
                            <select id="target_service_center_id" name="target_service_center_id" class="form-control" required>
                                <option value="">– Ziel-Center wählen –</option>
                                <?php foreach ($serviceCenters as $sc): ?>
                                    <?php if ($sc->id !== $ticket->serviceCenterId): ?>
                                        <option value="<?= e($sc->id) ?>">
                                            <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)<?= $sc->isConfidential ? ' 🔒 Vertraulich' : '' ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="transfer_reason">Übergabe-Begründung (Pflicht, min. 5 Zeichen) *</label>
                            <textarea id="transfer_reason" name="transfer_reason" rows="3" class="form-control" required minlength="5"
                                      placeholder="Warum wird das Ticket übergeben? Was wurde bereits unternommen?"></textarea>
                            <small class="text-muted">Wird als interne Übergabenotiz dokumentiert. Bearbeiter wird ggf. entkoppelt und Status auf NEU gesetzt.</small>
                        </div>

                        <button type="submit" class="btn btn-warning btn-block" onclick="return confirm('Ticket wirklich an das gewählte Service-Center übergeben?');">
                            🔄 An Service-Center übergeben
                        </button>
                    </form>
                </section>
            <?php endif; ?>

            <!-- Großstörungen & Wartungsfenster (F-009) -->
            <?php
            $linkedBroadcasts = $linkedBroadcasts ?? [];
            $activeBroadcasts = $activeBroadcasts ?? [];
            ?>
            <section class="card">
                <div class="card-header">
                    <h2>📢 Großstörungen &amp; Wartung (F-009)</h2>
                    <p class="text-muted">Broadcast-Zuordnung &amp; Ticket-Verknüpfung</p>
                </div>

                <?php if ($linkedBroadcasts !== []): ?>
                    <div class="form-stack mb-md">
                        <?php foreach ($linkedBroadcasts as $lbc): ?>
                            <div style="background:var(--bg-subtle, #f8fafc);border:1px solid var(--border-color, #e2e8f0);padding:0.75rem;border-radius:6px;">
                                <div style="display:flex;align-items:center;gap:0.4rem;margin-bottom:0.25rem;">
                                    <span class="badge <?= e($lbc->severity->badgeClass()) ?>"><?= e($lbc->severity->label()) ?></span>
                                    <span class="badge <?= e($lbc->status->badgeClass()) ?>"><?= e($lbc->status->label()) ?></span>
                                    <?php if ($lbc->pauseSla): ?>
                                        <span class="badge badge-info" title="SLA-Frist ist pausiert">⏸ SLA pausiert</span>
                                    <?php endif; ?>
                                </div>
                                <strong><?= e($lbc->title) ?></strong>
                                <?php if ($lbc->serviceName !== null): ?>
                                    <div class="text-muted" style="font-size:0.78rem;">Service: <?= e($lbc->serviceName) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted" style="font-size:0.85rem;margin:0 0 0.75rem;">Keine aktiven Großstörungen mit diesem Ticket verknüpft.</p>
                <?php endif; ?>

                <?php if ($currentRole->isStaff() && $activeBroadcasts !== []): ?>
                    <form method="post" action="/admin/services/broadcast/placeholder/link-ticket" class="form-stack"
                          onsubmit="this.action = '/admin/services/broadcast/' + this.broadcast_select.value + '/link-ticket'; return true;">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <input type="hidden" name="ticket_id" value="<?= e($ticket->id) ?>">
                        <input type="hidden" name="redirect_to" value="/tickets/<?= e($ticket->id) ?>">

                        <div class="form-group" style="margin-bottom:0.5rem;">
                            <label for="broadcast_select" style="font-size:0.82rem;font-weight:600;">Mit aktiver Störung verknüpfen:</label>
                            <select id="broadcast_select" name="broadcast_select" class="form-control form-control-sm" required>
                                <option value="">– Großstörung / Wartung wählen –</option>
                                <?php foreach ($activeBroadcasts as $abc): ?>
                                    <option value="<?= e($abc->id) ?>"><?= e($abc->title) ?> (<?= e($abc->severity->label()) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-outline btn-sm btn-block">🔗 An Großstörung anhängen</button>
                    </form>
                <?php endif; ?>
            </section>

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
