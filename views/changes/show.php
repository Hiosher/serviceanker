<?php
use App\Enums\ApprovalStatus;
use App\Enums\ChangeOutcome;
use App\Enums\ChangePhase;

/**
 * @var \App\Models\ChangeRequest $change
 * @var bool $isRequesterOnly
 * @var bool $canEdit
 * @var bool $canImplement
 * @var list<\App\Models\ChangeApproval> $approvals
 * @var list<int> $decidableApprovalIds
 * @var list<\App\Models\ChangeWorkflowStep> $workflowSteps
 * @var list<\App\Models\ChangeComment> $comments
 * @var list<\App\Models\ChangeAttachment> $attachments
 * @var list<\App\Models\ChangeSubtask> $subtasks
 * @var list<array{id: int, asset_tag: string, name: string, ci_type: string, status: string, owner_user_id: ?int}> $linkedAssets
 * @var list<\App\Models\ChangeEmail> $emails
 * @var bool $ticketingEnabled
 * @var list<array{id: int, ticket_number: string, title: string, status: string, type: string}> $linkedTickets
 * @var list<\App\Models\CiChangeAttribute> $plannedCiAttributes
 * @var list<\App\Models\AuditLog> $auditLogs
 * @var list<\App\Models\User> $agents
 * @var list<ChangeOutcome> $outcomes
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/changes" class="btn btn-outline btn-sm"><?= svg_icon('chevron-left') ?> Übersicht</a>
        <span class="badge badge-neutral"><?= e($change->changeNumber) ?></span>
        <span class="badge <?= e($change->changeCategory->badgeClass()) ?>"><?= e($change->changeCategory->label()) ?></span>
        <span class="badge <?= e($change->riskLevel->badgeClass()) ?>">Risiko: <?= e($change->riskLevel->label()) ?></span>
        <span class="badge <?= e($change->changePhase->badgeClass()) ?>">Phase: <?= e($change->changePhase->label()) ?></span>
        <?php if ($change->isEmergencyFastTrack): ?>
            <span class="badge badge-danger">Notfallpatch (Fast-Track)</span>
        <?php endif; ?>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/changes/calendar" class="btn btn-outline btn-sm"><?= svg_icon('calendar') ?> Change-Kalender</a>
    </div>
</div>

<!-- Stammdaten & Pläne -->
<div class="card mb-lg">
    <div class="card-header">
        <h3><?= e($change->title) ?></h3>
    </div>
    <div class="card-body">
        <div class="grid-2 mb-md">
            <div>
                <div><strong>Antragsteller:</strong> <?= e($change->requesterName ?? ('Benutzer #' . $change->requesterId)) ?></div>
                <div><strong>Verantwortlich:</strong> <?= e($change->assignedUserName ?? 'Nicht zugewiesen') ?></div>
                <?php if ($change->serviceCenterName !== null): ?>
                    <div><strong>Service-Center:</strong> <?= e($change->serviceCenterName) ?></div>
                <?php endif; ?>
                <?php if ($change->templateName !== null): ?>
                    <div><strong>Vorlage:</strong> <?= e($change->templateName) ?></div>
                <?php endif; ?>
                <div><strong>Priorität:</strong> <?= e($change->priority->label()) ?> (Impact: <?= e($change->impact->label()) ?>, Dringlichkeit: <?= e($change->urgency->label()) ?>)</div>
            </div>
            <div>
                <div><strong>Geplantes Zeitfenster (UTC):</strong> <?= e($change->plannedStartAt->format('d.m.Y H:i')) ?> bis <?= e($change->plannedEndAt->format('d.m.Y H:i')) ?></div>
                <?php if ($change->actualStartAt !== null): ?>
                    <div>
                        <strong>Tatsächliche Durchführung (UTC):</strong>
                        <?= e($change->actualStartAt->format('d.m.Y H:i')) ?>
                        <?= $change->actualEndAt !== null ? (' bis ' . e($change->actualEndAt->format('d.m.Y H:i'))) : ' (läuft)' ?>
                    </div>
                <?php endif; ?>
                <div>
                    <strong>Ziel:</strong>
                    <?php if ($change->targetsDeploymentType()): ?>
                        <?= e($change->deploymentTypeName ?? 'Ausbringungstyp') ?>
                    <?php else: ?>
                        <?= (int) count($linkedAssets) ?> CMDB-Asset(s)
                    <?php endif; ?>
                </div>
                <?php if ($change->requiresDowntime): ?>
                    <div><strong>Geplante Ausfallzeit:</strong> <?= (int) $change->estimatedDowntimeMinutes ?> Minuten</div>
                <?php endif; ?>
                <?php if ($change->relatedProblemId !== null): ?>
                    <div>
                        <strong>Verknüpftes Problem:</strong>
                        <a href="/problems/<?= e($change->relatedProblemId) ?>"><?= e($change->relatedProblemNumber ?? ('#' . $change->relatedProblemId)) ?></a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($change->isEmergencyFastTrack && $change->emergencyJustification !== null): ?>
            <div class="alert alert-warning mb-md">
                <strong>Notfallpatch-Begründung:</strong> <?= nl2br(e($change->emergencyJustification)) ?>
            </div>
        <?php endif; ?>

        <div class="mb-md">
            <strong>Beschreibung &amp; Anlass</strong>
            <p><?= nl2br(e($change->description)) ?></p>
        </div>

        <div class="grid-2 mb-md">
            <div>
                <strong>Durchführungsplan</strong>
                <p><?= nl2br(e($change->implementationPlan)) ?></p>
            </div>
            <div>
                <strong>Rückfallplan (Backout-Plan)</strong>
                <p><?= nl2br(e($change->rollbackPlan)) ?></p>
            </div>
        </div>

        <?php if ($change->testPlan !== null || $change->communicationPlan !== null): ?>
            <div class="grid-2 mb-md">
                <?php if ($change->testPlan !== null): ?>
                    <div>
                        <strong>Test- &amp; Validierungsplan</strong>
                        <p><?= nl2br(e($change->testPlan)) ?></p>
                    </div>
                <?php endif; ?>
                <?php if ($change->communicationPlan !== null): ?>
                    <div>
                        <strong>Kommunikationsplan</strong>
                        <p><?= nl2br(e($change->communicationPlan)) ?></p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($change->customFields)): ?>
            <div class="mb-md">
                <strong>Zusatzfelder der Vorlage</strong>
                <div class="table-responsive">
                    <table class="table">
                        <tbody>
                            <?php foreach ($change->customFields as $k => $v): ?>
                                <tr>
                                    <th><?= e((string) $k) ?></th>
                                    <td><?= e(is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string) $v) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($change->outcome !== null || $change->pirSummary !== null): ?>
            <div class="card mt-md">
                <div class="card-header">
                    <h3>Post-Implementation Review (PIR)</h3>
                </div>
                <div class="card-body">
                    <?php if ($change->outcome !== null): ?>
                        <div class="mb-sm">
                            <span class="badge <?= e($change->outcome->badgeClass()) ?>"><?= e($change->outcome->label()) ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if ($change->pirSummary !== null): ?>
                        <p><?= nl2br(e($change->pirSummary)) ?></p>
                    <?php endif; ?>
                    <?php if ($change->pirCompletedByUserName !== null && $change->pirCompletedAt !== null): ?>
                        <div class="text-muted text-sm">
                            Dokumentiert von <?= e($change->pirCompletedByUserName) ?> am <?= e($change->pirCompletedAt->format('d.m.Y H:i')) ?> UTC
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Zuständigkeit & Phasensteuerung -->
<?php if (!$isRequesterOnly && ($canEdit || $canImplement) && !$change->isTerminal()): ?>
<div class="grid-2 mb-lg">
    <?php if ($canEdit && !empty($agents)): ?>
        <div class="card">
            <div class="card-header">
                <h3>Zuständigkeit</h3>
            </div>
            <div class="card-body">
                <form method="post" action="/changes/<?= e($change->id) ?>/assign" class="filter-bar">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <div class="form-group filter-field-search">
                        <label for="chg_assign">Verantwortlicher Bearbeiter</label>
                        <select id="chg_assign" name="assigned_user_id" class="form-control form-control-sm">
                            <option value="0">– Nicht zugewiesen –</option>
                            <?php foreach ($agents as $ag): ?>
                                <option value="<?= e($ag->id) ?>" <?= $change->assignedUserId === $ag->id ? 'selected' : '' ?>>
                                    <?= e($ag->fullName()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-secondary btn-sm">Zuweisen</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($canImplement): ?>
        <div class="card">
            <div class="card-header">
                <h3>Phasensteuerung &amp; Abschluss (PIR)</h3>
            </div>
            <div class="card-body">
                <form method="post" action="/changes/<?= e($change->id) ?>/phase">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <div class="form-group">
                        <label for="chg_next_phase">Nächste Phase</label>
                        <select id="chg_next_phase" name="target_phase" class="form-control form-control-sm" required>
                            <?php if ($change->changePhase === ChangePhase::DRAFT): ?>
                                <option value="submitted">Einreichen (Workflow starten)</option>
                            <?php elseif (in_array($change->changePhase, [ChangePhase::SUBMITTED, ChangePhase::CAB_REVIEW], true)): ?>
                                <option value="scheduled">Freigeben &amp; Einplanen</option>
                                <option value="implementing">Direkt in Durchführung starten</option>
                            <?php elseif ($change->changePhase === ChangePhase::SCHEDULED): ?>
                                <option value="implementing">Durchführung starten</option>
                            <?php elseif ($change->changePhase === ChangePhase::IMPLEMENTING): ?>
                                <option value="pir_review">Durchführung beenden (Nachprüfung PIR)</option>
                                <option value="completed">Direkt abschließen (inkl. PIR)</option>
                            <?php elseif ($change->changePhase === ChangePhase::PIR_REVIEW): ?>
                                <option value="completed">PIR abschließen &amp; Change beenden</option>
                            <?php endif; ?>
                            <option value="cancelled">Änderung abbrechen</option>
                        </select>
                    </div>

                    <?php if (in_array($change->changePhase, [ChangePhase::IMPLEMENTING, ChangePhase::PIR_REVIEW], true)): ?>
                        <div class="form-group">
                            <label for="chg_outcome">Ergebnis (für Abschluss / PIR)</label>
                            <select id="chg_outcome" name="outcome" class="form-control form-control-sm">
                                <?php foreach ($outcomes as $co): ?>
                                    <option value="<?= e($co->value) ?>"><?= e($co->label()) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="chg_pir">PIR-Abschlussbericht</label>
                            <textarea id="chg_pir" name="pir_summary" class="form-control form-control-sm" rows="2"
                                      placeholder="Kurze Bewertung der Durchführung, Abweichungen oder Erkenntnisse…"></textarea>
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="btn btn-primary btn-sm">Phase aktualisieren</button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- CAB-Genehmigungen & DAG-Workflow -->
<?php if (!empty($approvals) || !empty($workflowSteps)): ?>
<div class="card mb-lg">
    <div class="card-header">
        <h3><?= svg_icon('check-circle') ?> Freigaben (CAB) &amp; Workflow</h3>
    </div>
    <div class="card-body">
        <?php if (!empty($workflowSteps)): ?>
            <div class="table-responsive mb-md">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Schritt</th>
                            <th>Typ</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($workflowSteps as $ws): ?>
                            <tr>
                                <td><?= e($ws->name) ?></td>
                                <td><span class="badge badge-neutral"><?= e($ws->stepType->value) ?></span></td>
                                <td><span class="badge badge-info"><?= e($ws->status->value) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php foreach ($approvals as $appr): ?>
            <div class="card mb-sm">
                <div class="card-body">
                    <div>
                        <strong>Stufe <?= (int) $appr->stepOrder ?>: <?= e($appr->stepName) ?></strong>
                        <span class="badge <?= $appr->status === ApprovalStatus::APPROVED ? 'badge-success' : ($appr->status === ApprovalStatus::REJECTED ? 'badge-danger' : 'badge-warning') ?>">
                            <?= e($appr->status->label()) ?>
                        </span>
                    </div>
                    <div class="text-muted text-sm">
                        Zuständig: <?= e($appr->approverName ?? ($appr->approverRole !== null ? ('Rolle: ' . $appr->approverRole) : 'CAB')) ?>
                        <?php if ($appr->decidedByName !== null && $appr->decidedAt !== null): ?>
                            · Entschieden von <?= e($appr->decidedByName) ?> am <?= e($appr->decidedAt->format('d.m.Y H:i')) ?> UTC
                        <?php endif; ?>
                    </div>
                    <?php if ($appr->decisionComment !== null): ?>
                        <p class="mt-xs"><?= nl2br(e($appr->decisionComment)) ?></p>
                    <?php endif; ?>

                    <?php if ($appr->status === ApprovalStatus::PENDING && in_array($appr->id, $decidableApprovalIds, true)): ?>
                        <form method="post" action="/changes/<?= e($change->id) ?>/approvals/decide" class="mt-sm">
                            <?= \App\Core\Csrf::tokenField() ?>
                            <input type="hidden" name="approval_id" value="<?= e($appr->id) ?>">
                            <div class="form-group">
                                <label for="appr_comment_<?= e($appr->id) ?>">CAB-Protokollnotiz / Begründung (bei Ablehnung Pflicht)</label>
                                <textarea id="appr_comment_<?= e($appr->id) ?>" name="comment" class="form-control form-control-sm" rows="2"></textarea>
                            </div>
                            <div class="action-group">
                                <button type="submit" name="decision" value="approved" class="btn btn-secondary btn-sm">Genehmigen</button>
                                <button type="submit" name="decision" value="rejected" class="btn btn-danger btn-sm">Ablehnen</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- CMDB-Assets, SACM-Attribute & Optionale Ticket-Links -->
<div class="grid-2 mb-lg">
    <div class="card">
        <div class="card-header">
            <h3><?= svg_icon('database') ?> Betroffene CMDB-Assets (<?= (int) count($linkedAssets) ?>)</h3>
        </div>
        <div class="card-body">
            <?php if (empty($linkedAssets)): ?>
                <p class="text-muted">Keine direkten CMDB-Assets verknüpft.</p>
            <?php else: ?>
                <ul>
                    <?php foreach ($linkedAssets as $asset): ?>
                        <li>
                            <a href="/cmdb/<?= e($asset['id']) ?>"><?= e($asset['name']) ?></a>
                            <span class="badge badge-neutral"><?= e($asset['asset_tag']) ?></span>
                            <span class="badge badge-info"><?= e($asset['status']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if (!empty($plannedCiAttributes) && $canEdit): ?>
                <div class="mt-md">
                    <strong>Geplante CI-Attributänderungen (SACM)</strong>
                    <form method="post" action="/cmdb/changes/<?= e($change->id) ?>/apply-attributes" class="mt-xs">
                        <?= \App\Core\Csrf::tokenField() ?>
                        <button type="submit" class="btn btn-outline btn-sm">Geplante CI-Attribute jetzt anwenden</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($ticketingEnabled && !$isRequesterOnly): ?>
        <div class="card">
            <div class="card-header">
                <h3><?= svg_icon('ticket') ?> Verknüpfte Tickets (<?= (int) count($linkedTickets) ?>)</h3>
            </div>
            <div class="card-body">
                <?php if (empty($linkedTickets)): ?>
                    <p class="text-muted">Keine Tickets verknüpft.</p>
                <?php else: ?>
                    <ul>
                        <?php foreach ($linkedTickets as $lt): ?>
                            <li>
                                <a href="/tickets/<?= e($lt['id']) ?>"><?= e($lt['ticket_number']) ?> – <?= e($lt['title']) ?></a>
                                <?php if ($canEdit): ?>
                                    <form method="post" action="/changes/<?= e($change->id) ?>/tickets/unlink" class="inline-form">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <input type="hidden" name="ticket_id" value="<?= e($lt['id']) ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm">Trennen</button>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php if ($canEdit): ?>
                    <form method="post" action="/changes/<?= e($change->id) ?>/tickets/link" class="filter-bar mt-sm">
                        <?= \App\Core\Csrf::tokenField() ?>
                        <div class="form-group filter-field-search">
                            <label for="link_ticket_ref">Ticket-ID oder Ticketnummer</label>
                            <input type="text" id="link_ticket_ref" name="ticket_ref" class="form-control form-control-sm" placeholder="z. B. INC#2026-11-27-0001">
                        </div>
                        <div class="filter-actions">
                            <button type="submit" class="btn btn-outline btn-sm">Verknüpfen</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Teilaufgaben & Dateianhänge -->
<div class="grid-2 mb-lg">
    <div class="card">
        <div class="card-header">
            <h3><?= svg_icon('check-square') ?> Umsetzungs-Checkliste (<?= (int) count($subtasks) ?>)</h3>
        </div>
        <div class="card-body">
            <?php if (empty($subtasks)): ?>
                <p class="text-muted">Noch keine Teilaufgaben angelegt.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <tbody>
                            <?php foreach ($subtasks as $st): ?>
                                <tr>
                                    <td>
                                        <?php if ($canEdit || $canImplement): ?>
                                            <form method="post" action="/changes/<?= e($change->id) ?>/subtasks/<?= e($st->id) ?>/toggle" class="inline-form">
                                                <?= \App\Core\Csrf::tokenField() ?>
                                                <button type="submit" class="btn btn-ghost btn-sm">
                                                    <?= $st->isCompleted ? svg_icon('check-circle') : svg_icon('clock') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <span><?= e($st->title) ?></span>
                                        <?php if ($st->assignedUserName !== null): ?>
                                            <span class="badge badge-neutral"><?= e($st->assignedUserName) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($canEdit): ?>
                                            <form method="post" action="/changes/<?= e($change->id) ?>/subtasks/<?= e($st->id) ?>/delete" class="inline-form">
                                                <?= \App\Core\Csrf::tokenField() ?>
                                                <button type="submit" class="btn btn-ghost btn-sm">Entfernen</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($canEdit || $canImplement): ?>
                <form method="post" action="/changes/<?= e($change->id) ?>/subtasks" class="filter-bar mt-sm">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <div class="form-group filter-field-search">
                        <label for="st_title">Neue Teilaufgabe</label>
                        <input type="text" id="st_title" name="title" class="form-control form-control-sm" required placeholder="z. B. Backup vor Rollout prüfen">
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-outline btn-sm">Hinzufügen</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><?= svg_icon('paperclip') ?> Dateianhänge (<?= (int) count($attachments) ?>)</h3>
        </div>
        <div class="card-body">
            <?php if (empty($attachments)): ?>
                <p class="text-muted">Keine Dateianhänge vorhanden.</p>
            <?php else: ?>
                <ul>
                    <?php foreach ($attachments as $att): ?>
                        <li>
                            <a href="/changes/<?= e($change->id) ?>/attachments/<?= e($att->id) ?>">
                                <?= e($att->originalFilename) ?>
                            </a>
                            <span class="text-muted text-sm">(<?= (int) round($att->fileSizeBytes / 1024) ?> KB · <?= e($att->uploadedByUserName) ?>)</span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if (!$change->isTerminal()): ?>
                <form method="post" action="/changes/<?= e($change->id) ?>/attachments" enctype="multipart/form-data" class="filter-bar mt-sm">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <div class="form-group filter-field-search">
                        <label for="att_file">Datei hochladen (max. 15 MB)</label>
                        <input type="file" id="att_file" name="attachment" class="form-control form-control-sm" required>
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-outline btn-sm">Hochladen</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Bidirektionale E-Mail-Kommunikation (nur Bearbeiter) -->
<?php if (!$isRequesterOnly && ($canEdit || $canImplement)): ?>
<div class="card mb-lg">
    <div class="card-header">
        <h3><?= svg_icon('mail') ?> E-Mail-Kommunikation (<?= (int) count($emails) ?>)</h3>
    </div>
    <div class="card-body">
        <?php if (!empty($emails)): ?>
            <div class="table-responsive mb-md">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Richtung</th>
                            <th>Von / An</th>
                            <th>Betreff</th>
                            <th>Zeitpunkt (UTC)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($emails as $em): ?>
                            <tr>
                                <td><span class="badge badge-info"><?= e($em->direction->value) ?></span></td>
                                <td><?= e($em->fromEmail) ?> / <?= e($em->toEmail) ?></td>
                                <td><?= e($em->subject) ?></td>
                                <td><?= e($em->createdAt->format('d.m.Y H:i')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <form method="post" action="/changes/<?= e($change->id) ?>/emails/send">
            <?= \App\Core\Csrf::tokenField() ?>
            <div class="grid-2">
                <div class="form-group">
                    <label for="em_to">Empfänger (E-Mail) *</label>
                    <input type="email" id="em_to" name="to_email" class="form-control form-control-sm"
                           value="<?= e($change->requesterEmail ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label for="em_cc">CC (optional)</label>
                    <input type="text" id="em_cc" name="cc_emails" class="form-control form-control-sm" placeholder="a@example.org, b@example.org">
                </div>
            </div>
            <div class="form-group">
                <label for="em_subject">Betreff</label>
                <input type="text" id="em_subject" name="subject" class="form-control form-control-sm"
                       value="[<?= e($change->changeNumber) ?>] <?= e($change->title) ?>">
            </div>
            <div class="form-group">
                <label for="em_body">Nachricht *</label>
                <textarea id="em_body" name="body_text" class="form-control form-control-sm" rows="3" required></textarea>
            </div>
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('mail') ?> E-Mail senden</button>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Kommentare & Verlauf -->
<div class="card mb-lg">
    <div class="card-header">
        <h3><?= svg_icon('message-square') ?> Kommentare &amp; Verlauf (<?= (int) count($comments) ?>)</h3>
    </div>
    <div class="card-body">
        <?php if (empty($comments)): ?>
            <p class="text-muted">Noch keine Kommentare vorhanden.</p>
        <?php else: ?>
            <?php foreach ($comments as $c): ?>
                <div class="card mb-sm">
                    <div class="card-body">
                        <div>
                            <strong><?= e($c->authorName) ?></strong>
                            <span class="text-muted text-sm"><?= e($c->createdAt->format('d.m.Y H:i')) ?> UTC</span>
                            <?php if ($c->isInternal): ?>
                                <span class="badge badge-warning">Intern</span>
                            <?php else: ?>
                                <span class="badge badge-neutral">Öffentlich</span>
                            <?php endif; ?>
                        </div>
                        <p class="mt-xs"><?= nl2br(e($c->body)) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <form method="post" action="/changes/<?= e($change->id) ?>/comments" class="mt-md">
            <?= \App\Core\Csrf::tokenField() ?>
            <div class="form-group">
                <label for="chg_comment_body">Neuer Kommentar *</label>
                <textarea id="chg_comment_body" name="body" class="form-control" rows="3" required></textarea>
            </div>
            <?php if (!$isRequesterOnly): ?>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_internal" value="1">
                        Interner Kommentar (nicht sichtbar für Endanwender)
                    </label>
                </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-secondary btn-sm">Kommentar speichern</button>
        </form>
    </div>
</div>
