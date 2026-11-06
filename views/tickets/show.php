<?php
use App\DTOs\SlaMetricsDto;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCenter;
use App\Models\SlaPause;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\TicketEmail;
use App\Models\TicketSubtask;
use App\Models\TicketWorkflowStep;
use App\Models\User;

/**
 * @var Ticket $ticket
 * @var ?ServiceCatalogItem $catalogItem
 * @var list<TicketComment> $comments
 * @var list<TicketAttachment> $attachments
 * @var list<TicketStatus> $allowedNextStatuses
 * @var list<User> $assignableStaff
 * @var UserRole $currentRole
 * @var list<ServiceCenter> $serviceCenters
 * @var ?SlaMetricsDto $slaMetrics
 * @var list<SlaPause> $slaPauses
 * @var list<TicketSubtask> $subtasks
 * @var list<TicketApproval> $approvals
 * @var list<TicketWorkflowStep> $workflowSteps
 * @var bool $isWorkflowBlocked
 * @var array<int, Ticket> $childTickets
 * @var ?TicketEmail $initialInboundEmail
 * @var list<TicketEmail> $threadEmails
 * @var array<int, TicketEmail> $emailsByCommentId
 * @var list<array<string, mixed>> $cannedResponses
 * @var list<\App\Models\TicketMacro> $availableMacros
 */

$serviceCenters      = $serviceCenters ?? [];
$workflowSteps       = $workflowSteps ?? [];
$isWorkflowBlocked   = $isWorkflowBlocked ?? false;
$childTickets        = $childTickets ?? [];
$approvals           = $approvals ?? [];
$approvalsById       = [];
if (!empty($approvals)) {
    foreach ($approvals as $appr) {
        $approvalsById[$appr->id] = $appr;
    }
}
$initialInboundEmail = $initialInboundEmail ?? null;
$threadEmails        = $threadEmails ?? [];
$emailsByCommentId   = $emailsByCommentId ?? [];
$cannedResponses     = $cannedResponses ?? [];
$availableMacros     = $availableMacros ?? [];
$isCannedMacrosModuleEnabled = is_module_enabled(\App\Enums\SystemModule::CANNED_RESPONSES_MACROS);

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
        <strong>Hinweis:</strong>
        <span id="collision-banner-text"></span>
    </div>

    <div id="outdated-banner" class="alert alert-error mb-lg" style="display:none;" role="alert">
        <strong>Versionskonflikt:</strong>
        Dieses Ticket wurde zwischenzeitlich geändert.
        <a href="/tickets/<?= e($ticket->id) ?>" class="btn btn-outline btn-sm" style="margin-left:0.5rem;">Aktualisieren</a>
    </div>

    <?php if (($majorIncident ?? null) !== null): ?>
        <div class="alert alert-danger mb-lg" style="background:#fee2e2;border:2px solid #ef4444;border-radius:var(--radius);padding:1rem;display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;">
            <div style="display:flex;align-items:center;gap:0.75rem;">
                <span style="font-size:1.75rem;line-height:1;"><?= svg_icon('zap', ['style' => 'width:28px;height:28px;color:#dc2626;']) ?></span>
                <div>
                    <strong style="color:#b91c1c;font-size:1.05rem;">DIESER VORGANG IST ALS MAJOR INCIDENT DEKLARIERT!</strong>
                    <div style="font-size:0.85rem;color:#7f1d1d;margin-top:0.2rem;">
                        Status: <strong><?= e($majorIncident->currentStatus->label()) ?></strong> |
                        Krisenleitung: <strong><?= e($majorIncident->commanderName ?? 'User #' . $majorIncident->commanderUserId) ?></strong>
                        <?php if (!empty($majorIncident->bridgeUrl)): ?>
                            | <a href="<?= e($majorIncident->bridgeUrl) ?>" target="_blank" rel="noopener noreferrer" style="font-weight:600;color:#991b1b;text-decoration:underline;">Zur Konferenz-Bridge &rarr;</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div style="display:flex;gap:0.5rem;">
                <a href="/major-incidents/<?= e($majorIncident->id) ?>/war-room" class="btn btn-danger btn-sm" style="font-weight:600;display:inline-flex;align-items:center;gap:0.4rem;">
                    <?= svg_icon('zap') ?> Zum Live-War-Room
                </a>
            </div>
        </div>
    <?php endif; ?>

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
                            <span class="badge" title="Version">v<?= e($ticket->version) ?></span>
                        </div>
                        <h2 style="font-size:1.25rem;"><?= e($ticket->title) ?></h2>
                    </div>
                    <a href="/tickets" class="btn btn-outline btn-sm">&larr; Zurück</a>
                </div>

                <?php if ($ticket->isSlaPaused()): ?>
                    <div class="alert alert-info mb-lg">
                        <strong>Frist pausiert:</strong>
                        Status ist <em>„<?= e($ticket->status->label()) ?>“</em>.
                        Die Frist ruht bis zur Rückmeldung.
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

                    <?php if ($currentRole->isStaff() && !$currentRole->isReadOnly() && ($initialInboundEmail !== null || $ticket->externalMessageId !== null)): ?>
                        <div style="margin-top:0.75rem;padding-top:0.5rem;border-top:1px dashed var(--border-color);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.5rem;">
                            <span class="badge badge-success" style="font-size:0.75rem;display:inline-flex;align-items:center;gap:0.25rem;">
                                <?= svg_icon('mail', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> E-Mail-Eingang
                            </span>
                            <div style="display:flex;gap:0.35rem;">
                                <button type="button" class="btn btn-sm btn-outline" style="padding:2px 8px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.3rem;"
                                        onclick="<?= ($initialInboundEmail instanceof TicketEmail) ? 'prepareEmailReply(' . (int) $initialInboundEmail->id . ')' : 'prepareTicketInitialReply()' ?>"
                                        title="Auf eingegangene E-Mail antworten">
                                    <?= svg_icon('reply', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> Antworten
                                </button>
                                <button type="button" class="btn btn-sm btn-outline" style="padding:2px 8px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.3rem;"
                                        onclick="<?= ($initialInboundEmail instanceof TicketEmail) ? 'prepareEmailForward(' . (int) $initialInboundEmail->id . ')' : 'prepareTicketInitialForward()' ?>"
                                        title="Eingegangene E-Mail weiterleiten">
                                    <?= svg_icon('forward', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> Weiterleiten
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- F-028: KI-Ticket-Zusammenfassung -->
                <?php if ($currentRole->isStaff()): ?>
                    <div class="card mt-md mb-md" id="ai-summary-card" style="border-left: 4px solid var(--primary, #0284c7); background: var(--bg-surface, #fff);">
                        <div class="flex-between" style="padding: 0.6rem 0.85rem; align-items: center;">
                            <div style="display: flex; align-items: center; gap: 0.45rem;">
                                <span class="text-primary"><?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:15px;height:15px;']) ?></span>
                                <strong style="font-size: 0.88rem;">KI-Zusammenfassung</strong>
                                <span id="ai-summary-badge-container">
                                    <?php if ($ticket->aiSummary !== null): ?>
                                        <span class="badge badge-info" style="font-size: 0.72rem;">Gecacht</span>
                                        <?php if ($ticket->effectiveLastActivityAt() > $ticket->aiSummaryGeneratedAt): ?>
                                            <span class="badge badge-warning" style="font-size: 0.72rem;" title="Seit der letzten Zusammenfassung sind neue Aktivitäten eingegangen">Veraltet</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div style="display: flex; gap: 0.35rem; align-items: center;">
                                <button type="button" class="btn btn-sm btn-outline" id="btn-ai-summarize" onclick="runAiSummarize(<?= (int) $ticket->id ?>, <?= $ticket->aiSummary !== null ? 'true' : 'false' ?>)" style="padding: 2px 8px; font-size: 0.75rem; display: inline-flex; align-items: center; gap: 0.3rem;">
                                    <?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:11px;height:11px;']) ?>
                                    <span id="btn-ai-summarize-text"><?= $ticket->aiSummary !== null ? 'Aktualisieren' : 'Zusammenfassen' ?></span>
                                </button>
                            </div>
                        </div>
                        <div id="ai-summary-content" style="padding: 0 0.85rem 0.6rem; <?= $ticket->aiSummary !== null ? '' : 'display:none;' ?>">
                            <div id="ai-summary-text" style="font-size: 0.84rem; line-height: 1.5; white-space: pre-wrap; background: var(--bg-subtle, #f8fafc); padding: 0.6rem 0.75rem; border-radius: 4px; border: 1px solid var(--border-color, #e2e8f0);"><?= e($ticket->aiSummary ?? '') ?></div>
                            <small class="text-muted" id="ai-summary-time" style="font-size: 0.72rem; margin-top: 0.2rem; display: block;">
                                <?php if ($ticket->aiSummaryGeneratedAt !== null): ?>
                                    Stand: <?= e(\App\Core\View::formatLocal($ticket->aiSummaryGeneratedAt, 'd.m.Y H:i')) ?> Uhr
                                <?php endif; ?>
                            </small>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (($ticket->isServiceRequest() || $ticket->isChange()) && $ticket->customFields !== null && $ticket->customFields !== []): ?>
                    <div class="mt-lg">
                        <h3 style="font-size:0.95rem;margin:0 0 0.5rem;">
                            Validierte Vorlagen-Zusatzfelder
                            <?php if ($ticket->catalogItemName !== null): ?>
                                (<?= e($ticket->catalogItemName) ?>)
                            <?php endif; ?>
                        </h3>
                        <div class="custom-fields-grid">
                            <?php foreach ($ticket->customFields as $fieldKey => $fieldVal): ?>
                                <div class="custom-field-item">
                                    <span class="custom-field-label"><?= e($schemaFieldLabels[$fieldKey] ?? $fieldKey) ?></span>
                                    <span class="custom-field-value">
                                        <?php if (is_bool($fieldVal)): ?>
                                            <?= $fieldVal ? 'Ja' : 'Nein' ?>
                                        <?php elseif (is_array($fieldVal)): ?>
                                            <?= e(implode(', ', array_map(static fn(mixed $v): string => is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE), $fieldVal))) ?>
                                        <?php else: ?>
                                            <?= e($fieldVal) ?>
                                        <?php endif; ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($ticket->isChange() && isset($changeDetail) && $changeDetail instanceof \App\Models\ChangeRequestDetail): ?>
                    <?php
                    $canImplementChange = (
                        \App\Core\Session::hasPermission('change.implement')
                        || \App\Core\Session::hasPermission('change.manage')
                        || $currentRole->isStaff()
                    ) && !$currentRole->isReadOnly();
                    ?>
                    <div class="mt-lg" style="border-top:1px solid var(--border-color,#e2e8f0);padding-top:1rem;">
                        <div class="flex-between mb-sm" style="flex-wrap:wrap;gap:0.5rem;">
                            <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;">
                                <span class="badge <?= e($changeDetail->changeCategory->badgeClass()) ?>">
                                    <?= svg_icon($changeDetail->changeCategory->icon()) ?>
                                    Change-Art: <?= e($changeDetail->changeCategory->label()) ?>
                                </span>
                                <span class="badge <?= e($changeDetail->riskLevel->badgeClass()) ?>">
                                    Risiko: <?= e($changeDetail->riskLevel->label()) ?>
                                </span>
                                <span class="badge <?= e($changeDetail->changePhase->badgeClass()) ?>">
                                    Phase: <?= e($changeDetail->changePhase->label()) ?>
                                </span>
                                <?php if ($changeDetail->isEmergencyFastTrack): ?>
                                    <span class="badge badge-danger">
                                        <?= svg_icon('zap') ?> Notfallpatch-Fast-Track
                                    </span>
                                <?php endif; ?>
                            </div>
                            <a href="/changes/calendar" class="btn btn-outline btn-sm">
                                <?= svg_icon('calendar') ?> Im Change-Kalender öffnen
                            </a>
                        </div>

                        <?php if ($changeDetail->isEmergencyFastTrack && $changeDetail->emergencyJustification): ?>
                            <div class="alert alert-danger mb-md" style="font-size:0.85rem;">
                                <strong>Notfallbegründung (Fast-Track):</strong>
                                <?= nl2br(e($changeDetail->emergencyJustification)) ?>
                            </div>
                        <?php endif; ?>

                        <div class="grid-two-col mb-md" style="gap:0.75rem;">
                            <div style="background:var(--bg-subtle,#f8fafc);padding:0.75rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);font-size:0.85rem;">
                                <div class="text-muted" style="font-size:0.75rem;font-weight:600;text-transform:uppercase;">Zielzuordnung</div>
                                <div style="margin-top:0.25rem;font-weight:600;">
                                    <?php if ($changeDetail->targetsDeploymentType()): ?>
                                        <?= svg_icon($changeDetail->deploymentTypeIcon ?? 'layers') ?>
                                        Ausbringungstyp: <?= e($changeDetail->deploymentTypeName ?? 'Standard') ?>
                                    <?php else: ?>
                                        <?= svg_icon('server') ?>
                                        CMDB-Assets (<?= isset($linkedAssets) ? count($linkedAssets) : 0 ?> verknüpft)
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div style="background:var(--bg-subtle,#f8fafc);padding:0.75rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);font-size:0.85rem;">
                                <div class="text-muted" style="font-size:0.75rem;font-weight:600;text-transform:uppercase;">Durchführungsfenster (UTC)</div>
                                <div style="margin-top:0.25rem;">
                                    <strong><?= e($changeDetail->plannedStartAt->format('d.m.Y H:i')) ?></strong>
                                    bis
                                    <strong><?= e($changeDetail->plannedEndAt->format('d.m.Y H:i')) ?></strong>
                                    <?php if ($changeDetail->requiresDowntime): ?>
                                        <span class="badge badge-warning" style="font-size:0.7rem;margin-left:4px;">
                                            Ausfallzeit: <?= e($changeDetail->estimatedDowntimeMinutes) ?> Min.
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($changeDetail->actualStartAt !== null): ?>
                                    <div class="text-muted" style="font-size:0.78rem;margin-top:2px;">
                                        Tatsächlich: <?= e($changeDetail->actualStartAt->format('d.m.Y H:i')) ?>
                                        <?= $changeDetail->actualEndAt !== null ? ' – ' . e($changeDetail->actualEndAt->format('d.m.Y H:i')) : ' (läuft)' ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="grid-two-col" style="gap:0.75rem;">
                            <div style="background:#fff;padding:0.75rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
                                <strong style="font-size:0.85rem;">Durchführungsplan:</strong>
                                <div style="font-size:0.85rem;margin-top:0.25rem;"><?= nl2br(e($changeDetail->implementationPlan)) ?></div>
                            </div>
                            <div style="background:#fff;padding:0.75rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
                                <strong style="font-size:0.85rem;">Rückfallplan (Rollback):</strong>
                                <div style="font-size:0.85rem;margin-top:0.25rem;"><?= nl2br(e($changeDetail->rollbackPlan)) ?></div>
                            </div>
                        </div>

                        <?php if ($changeDetail->testPlan || $changeDetail->communicationPlan): ?>
                            <div class="grid-two-col mt-sm" style="gap:0.75rem;">
                                <?php if ($changeDetail->testPlan): ?>
                                    <div style="background:#fff;padding:0.75rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
                                        <strong style="font-size:0.85rem;">Test- &amp; Validierungsplan:</strong>
                                        <div style="font-size:0.85rem;margin-top:0.25rem;"><?= nl2br(e($changeDetail->testPlan)) ?></div>
                                    </div>
                                <?php endif; ?>
                                <?php if ($changeDetail->communicationPlan): ?>
                                    <div style="background:#fff;padding:0.75rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
                                        <strong style="font-size:0.85rem;">Kommunikationsplan:</strong>
                                        <div style="font-size:0.85rem;margin-top:0.25rem;"><?= nl2br(e($changeDetail->communicationPlan)) ?></div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($changeDetail->outcome !== null || $changeDetail->pirSummary !== null): ?>
                            <div class="mt-md" style="background:#f0fdf4;border:1px solid #bbf7d0;padding:0.85rem 1rem;border-radius:6px;">
                                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.5rem;">
                                    <strong>Post-Implementation Review (PIR):</strong>
                                    <?php if ($changeDetail->outcome !== null): ?>
                                        <span class="badge <?= e($changeDetail->outcome->badgeClass()) ?>">
                                            <?= e($changeDetail->outcome->label()) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($changeDetail->pirSummary): ?>
                                    <p style="margin:0.4rem 0 0;font-size:0.88rem;"><?= nl2br(e($changeDetail->pirSummary)) ?></p>
                                <?php endif; ?>
                                <?php if ($changeDetail->pirCompletedByUserName && $changeDetail->pirCompletedAt): ?>
                                    <small class="text-muted">
                                        Dokumentiert von <?= e($changeDetail->pirCompletedByUserName) ?> am <?= e($changeDetail->pirCompletedAt->format('d.m.Y H:i')) ?> UTC
                                    </small>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php
                        $activeApprovalStep = null;
                        $activeApprovalModel = null;
                        if (!empty($workflowSteps)) {
                            foreach ($workflowSteps as $ws) {
                                if ($ws->stepType === \App\Enums\WorkflowStepType::APPROVAL && $ws->status === \App\Enums\WorkflowStepStatus::IN_PROGRESS && $ws->linkedEntityId !== null) {
                                    $activeApprovalStep = $ws;
                                    $activeApprovalModel = $approvalsById[$ws->linkedEntityId] ?? null;
                                    break;
                                }
                            }
                        } elseif (!empty($approvals)) {
                            foreach ($approvals as $appr) {
                                if ($appr->status === \App\Enums\ApprovalStatus::PENDING) {
                                    $activeApprovalModel = $appr;
                                    break;
                                }
                            }
                        }

                        $currentUserId = (int) \App\Core\Session::get('user_id', 0);
                        $currentUserRoleSlug = (string) \App\Core\Session::get('role_slug', '');
                        $canDecideActiveApproval = false;
                        if ($activeApprovalModel !== null && $activeApprovalModel->status === \App\Enums\ApprovalStatus::PENDING) {
                            if (!empty($decidableApprovalIds[$activeApprovalModel->id])) {
                                $canDecideActiveApproval = true;
                            } elseif (isset($approvalService) && $approvalService->canUserDecideApproval($activeApprovalModel, $currentUserId, $currentUserRoleSlug)) {
                                $canDecideActiveApproval = true;
                            } elseif ($currentRole->isAdmin()) {
                                $canDecideActiveApproval = true;
                            } elseif ($activeApprovalModel->approverId !== null && $activeApprovalModel->approverId === $currentUserId) {
                                $canDecideActiveApproval = true;
                            } elseif ($activeApprovalModel->deputyUserId !== null && $activeApprovalModel->deputyUserId === $currentUserId) {
                                $canDecideActiveApproval = true;
                            } elseif (in_array($currentUserRoleSlug, ['approver', 'teamlead'], true)) {
                                $canDecideActiveApproval = true;
                            } elseif ($activeApprovalModel->roleSlug !== '' && $currentUserRoleSlug === $activeApprovalModel->roleSlug) {
                                $canDecideActiveApproval = true;
                            }
                        }

                        $activeApproverLabel = 'Change Advisory Board (CAB)';
                        if ($activeApprovalModel !== null) {
                            if (!empty($activeApprovalModel->positionName)) {
                                $activeApproverLabel = 'Stelle: ' . $activeApprovalModel->positionName . ' (IRM)';
                            } elseif (!empty($activeApprovalModel->customGroupName)) {
                                $activeApproverLabel = 'Gruppe: ' . $activeApprovalModel->customGroupName;
                            } elseif (!empty($activeApprovalModel->ldapGroupName)) {
                                $activeApproverLabel = 'LDAP-Gruppe: ' . $activeApprovalModel->ldapGroupName;
                            } elseif (!empty($activeApprovalModel->approverName)) {
                                $activeApproverLabel = $activeApprovalModel->approverName . ($activeApprovalModel->deputyName ? ' (Stellv.: ' . $activeApprovalModel->deputyName . ')' : '');
                            } elseif ($activeApprovalModel->roleSlug === 'teamlead') {
                                $activeApproverLabel = 'Teamleitung / CAB';
                            }
                        }
                        ?>

                        <?php if ($activeApprovalModel !== null): ?>
                            <div class="mt-md" style="border-left:4px solid var(--color-warning, #f59e0b);background:var(--bg-subtle, #f8fafc);border-radius:6px;padding:1rem;border-top:1px solid var(--border-color,#e2e8f0);border-right:1px solid var(--border-color,#e2e8f0);border-bottom:1px solid var(--border-color,#e2e8f0);">
                                <div class="flex-between mb-sm" style="flex-wrap:wrap;gap:0.5rem;align-items:center;">
                                    <div style="display:flex;align-items:center;gap:0.5rem;">
                                        <?= svg_icon('shield-check', ['class' => 'icon text-warning', 'style' => 'width:20px;height:20px;']) ?>
                                        <strong style="font-size:0.95rem;">CAB-Freigabeprüfung (Change Advisory Board)</strong>
                                        <span class="badge badge-warning">
                                            Stufe <?= e($activeApprovalModel->stepNumber) ?>: <?= e($activeApprovalStep->name ?? 'CAB-Freigabe') ?>
                                        </span>
                                    </div>
                                    <div class="text-muted" style="font-size:0.8rem;">
                                        Zuständig: <strong><?= e($activeApproverLabel) ?></strong>
                                    </div>
                                </div>

                                <?php if ($canDecideActiveApproval): ?>
                                    <p style="font-size:0.85rem;color:var(--text-muted);margin:0 0 0.75rem;">
                                        Als berechtigtes Mitglied des CAB bzw. der Teamleitung kannst du diesen Change prüfen und freigeben oder mit Begründung ablehnen:
                                    </p>
                                    <form method="post" action="/tickets/<?= e($ticket->id) ?>/approvals/decide">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="approval_id" value="<?= e($activeApprovalModel->id) ?>">
                                        <div class="form-group mb-sm">
                                            <label for="cab_approval_comment" style="font-size:0.8rem;font-weight:600;">Entscheidungskommentar / CAB-Protokollnotiz (optional bei Freigabe, empfohlen bei Ablehnung):</label>
                                            <textarea id="cab_approval_comment" name="comment" rows="2" class="form-control form-control-sm" placeholder="z. B. Risiken und Rollback-Plan im CAB geprüft und freigegeben..."></textarea>
                                        </div>
                                        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
                                            <button type="submit" name="decision" value="approved" class="btn btn-sm btn-success" style="background:#16a34a;color:#fff;border:none;">
                                                <?= svg_icon('check', ['class' => 'icon']) ?> Change genehmigen (CAB-Freigabe erteilen)
                                            </button>
                                            <button type="submit" name="decision" value="rejected" class="btn btn-sm btn-danger">
                                                <?= svg_icon('x', ['class' => 'icon']) ?> Change ablehnen
                                            </button>
                                        </div>
                                    </form>
                                <?php else: ?>
                                    <div class="alert alert-warning" style="margin:0;font-size:0.85rem;display:flex;align-items:center;gap:0.5rem;">
                                        <?= svg_icon('clock', ['class' => 'icon text-warning']) ?>
                                        <span>Dieser Change befindet sich in der regulären Freigabeprüfung. Die Genehmigung obliegt dem Change Advisory Board (CAB) bzw. der Teamleitung.</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($canImplementChange && !in_array($changeDetail->changePhase, [\App\Enums\ChangePhase::COMPLETED, \App\Enums\ChangePhase::REJECTED, \App\Enums\ChangePhase::CANCELLED], true)): ?>
                            <form method="post" action="/tickets/<?= e($ticket->id) ?>/change-phase" class="mt-md" style="background:var(--bg-subtle,#f8fafc);padding:0.85rem 1rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                <input type="hidden" name="expected_version" value="<?= e($ticket->version) ?>">

                                <div style="font-weight:600;font-size:0.9rem;margin-bottom:0.5rem;">
                                    Change-Phase fortschalten / Post-Implementation Review (PIR)
                                </div>

                                <div class="grid-two-col">
                                    <div class="form-group mb-sm">
                                        <label for="target_phase" style="font-size:0.82rem;">Nächste Phase *</label>
                                        <select id="target_phase" name="target_phase" class="form-control form-control-sm" required>
                                            <?php if (in_array($changeDetail->changePhase, [\App\Enums\ChangePhase::SUBMITTED, \App\Enums\ChangePhase::CAB_REVIEW], true)): ?>
                                                <option value="scheduled" <?= $activeApprovalModel !== null ? 'disabled' : '' ?>>Eingeplant (Scheduled)<?= $activeApprovalModel !== null ? ' – CAB-Freigabe ausstehend' : '' ?></option>
                                                <option value="implementing" <?= $activeApprovalModel !== null ? 'disabled' : '' ?>>In Durchführung (Implementing)<?= $activeApprovalModel !== null ? ' – CAB-Freigabe ausstehend' : '' ?></option>
                                                <option value="cancelled">Abbrechen</option>
                                            <?php elseif ($changeDetail->changePhase === \App\Enums\ChangePhase::SCHEDULED): ?>
                                                <option value="implementing">Durchführung starten (Implementing)</option>
                                                <option value="cancelled">Vor Durchführung abbrechen</option>
                                            <?php elseif ($changeDetail->changePhase === \App\Enums\ChangePhase::IMPLEMENTING): ?>
                                                <option value="pir_review">Durchführung beendet -> Nachprüfung (PIR)</option>
                                                <option value="completed">Direkt abschließen (Completed)</option>
                                                <option value="cancelled">Abbrechen</option>
                                            <?php elseif ($changeDetail->changePhase === \App\Enums\ChangePhase::PIR_REVIEW): ?>
                                                <option value="completed">Abschließen (Completed)</option>
                                            <?php endif; ?>
                                        </select>
                                    </div>

                                    <div class="form-group mb-sm">
                                        <label for="outcome" style="font-size:0.82rem;">Durchführungsergebnis (bei Abschluss Pflicht)</label>
                                        <select id="outcome" name="outcome" class="form-control form-control-sm">
                                            <option value="">– Ergebnis wählen –</option>
                                            <?php foreach (\App\Enums\ChangeOutcome::cases() as $co): ?>
                                                <option value="<?= e($co->value) ?>" <?= $changeDetail->outcome === $co ? 'selected' : '' ?>>
                                                    <?= e($co->label()) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="form-group mb-sm">
                                    <label for="pir_summary" style="font-size:0.82rem;">Abschlussbericht / Post-Implementation Review (bei Abschluss Pflicht)</label>
                                    <textarea id="pir_summary" name="pir_summary" rows="2" class="form-control form-control-sm"
                                              placeholder="Ergebnis der Durchführung, Validierung und eventuelle Abweichungen dokumentieren..."><?= e($changeDetail->pirSummary ?? '') ?></textarea>
                                </div>

                                <button type="submit" class="btn btn-primary btn-sm">Phase aktualisieren</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($ticket->resolutionSummary !== null && $ticket->resolutionSummary !== ''): ?>
                    <div class="resolution-box mt-lg">
                        <strong><?= svg_icon('check-circle', ['class' => 'icon text-success']) ?> Dokumentierte Lösung (ITIL Resolution Summary):</strong>
                        <p style="margin:0.35rem 0 0;"><?= nl2br(e($ticket->resolutionSummary)) ?></p>
                        <?php if ($ticket->resolvedAt !== null): ?>
                            <small class="text-muted">
                                Gelöst am <?= e(\App\Core\View::formatLocal($ticket->resolvedAt, 'd.m.Y H:i:s')) ?> Uhr
                            </small>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <?php if (!empty($workflowSteps) || !empty($approvals)): ?>
                <?php
                $approvalsById = [];
                if (!empty($approvals)) {
                    foreach ($approvals as $appr) {
                        $approvalsById[$appr->id] = $appr;
                    }
                }
                $subtasksById = [];
                if (!empty($subtasks)) {
                    foreach ($subtasks as $st) {
                        $subtasksById[$st->id] = $st;
                    }
                }
                $isStaffViewer = $currentRole->isStaff();
                $currentUserId = (int) \App\Core\Session::get('user_id', 0);
                $currentUserRoleSlug = (string) \App\Core\Session::get('role_slug', '');
                ?>
                <section class="card">
                    <div class="card-header flex-between" style="align-items:center;">
                        <div style="display:flex;align-items:center;gap:0.5rem;">
                            <?= svg_icon('git-branch', ['class' => 'icon text-primary', 'style' => 'width:18px;height:18px;']) ?>
                            <h2 style="margin:0;font-size:1.1rem;">Workflow &amp; Prozessschritte</h2>
                        </div>
                        <?php if ($isWorkflowBlocked): ?>
                            <span class="badge badge-danger">
                                <?= svg_icon('warning', ['class' => 'icon']) ?> Angehalten / Blockiert
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if ($isWorkflowBlocked): ?>
                        <div class="alert alert-danger" style="margin:0.75rem 1rem 0;display:flex;align-items:flex-start;gap:0.75rem;">
                            <?= svg_icon('warning', ['class' => 'icon text-danger', 'style' => 'width:20px;height:20px;margin-top:2px;flex-shrink:0;']) ?>
                            <div>
                                <strong>Workflow unterbrochen:</strong> Ein Prozessschritt wurde abgelehnt oder konnte nicht ausgeführt werden. Folgeprozesse sind gestoppt.
                                <?php if ($isStaffViewer): ?>
                                    Die manuelle Weiterbearbeitung oder Klärung durch das Support-Team ist erforderlich.
                                <?php else: ?>
                                    Das Support-Team wurde benachrichtigt und prüft die Anfrage.
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div style="padding:1rem;display:flex;flex-direction:column;gap:0.85rem;">
                        <?php if (!empty($workflowSteps)): ?>
                            <?php foreach ($workflowSteps as $ws): ?>
                                <?php
                                $canViewDetails = $isStaffViewer || $ws->isVisibleToRequester;
                                $stepType = $ws->stepType;
                                ?>
                                <div class="card" style="padding:0.85rem 1rem;background:var(--bg-secondary, #f8fafc);border:1px solid var(--border-color);border-radius:6px;">
                                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap;">
                                        <div style="flex:1;min-width:240px;">
                                            <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;margin-bottom:0.35rem;">
                                                <?php if ($canViewDetails): ?>
                                                    <span class="badge <?= e($stepType->badgeClass()) ?>" style="display:inline-flex;align-items:center;gap:0.3rem;">
                                                        <?= svg_icon($stepType->iconName(), ['class' => 'icon', 'style' => 'width:14px;height:14px;']) ?>
                                                        <?= e($stepType->label()) ?>
                                                    </span>
                                                    <strong style="font-size:0.95rem;"><?= e($ws->name) ?></strong>
                                                    <?php if ($isStaffViewer): ?>
                                                        <code class="text-muted" style="font-size:0.75rem;">[<?= e($ws->stepKey) ?>]</code>
                                                        <?php if (!$ws->isVisibleToRequester): ?>
                                                            <span class="badge badge-neutral" title="Für Melder ausgeblendet" style="font-size:0.75rem;">
                                                                <?= svg_icon('eye', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> Nur intern
                                                            </span>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <?php if ($stepType === \App\Enums\WorkflowStepType::SUB_REQUEST): ?>
                                                        <span class="badge badge-primary">
                                                            <?= svg_icon('ticket', ['class' => 'icon', 'style' => 'width:14px;height:14px;']) ?> Unterauftrag
                                                        </span>
                                                        <em>Wartet auf internen Unterauftrag (Details ausgeblendet)</em>
                                                    <?php else: ?>
                                                        <em>Ausgeblendeter interner Prozessschritt</em>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>

                                            <?php if ($canViewDetails): ?>
                                                <!-- Typ-spezifische Details -->
                                                <?php if ($stepType === \App\Enums\WorkflowStepType::APPROVAL): ?>
                                                    <?php
                                                    $appr = $ws->linkedEntityId !== null ? ($approvalsById[$ws->linkedEntityId] ?? null) : null;
                                                    ?>
                                                    <div style="font-size:0.85rem;color:var(--text-muted, #64748b);">
                                                        <?php if ($appr !== null): ?>
                                                            <?php
                                                            $approverLabel = 'Dataowner';
                                                            if (!empty($appr->positionName)) {
                                                                $approverLabel = 'Stelle: ' . $appr->positionName . ' (IRM)';
                                                            } elseif (!empty($appr->customGroupName)) {
                                                                $approverLabel = 'Berechtigungsgruppe: ' . $appr->customGroupName;
                                                            } elseif (!empty($appr->ldapGroupName)) {
                                                                $approverLabel = 'LDAP-Gruppe: ' . $appr->ldapGroupName;
                                                            } elseif (!empty($appr->approverName)) {
                                                                $approverLabel = $appr->approverName . ($appr->deputyName ? ' (Stellv.: ' . $appr->deputyName . ')' : '');
                                                            } elseif (!empty($appr->roleSlug)) {
                                                                $approverLabel = 'Rolle ' . $appr->roleSlug;
                                                            }
                                                            ?>
                                                            Genehmiger: <strong><?= e($approverLabel) ?></strong>
                                                            <?php if (!empty($appr->decidedByName) && $appr->decidedByUserId !== $appr->approverId): ?>
                                                                <span class="badge" style="background:#e0e7ff;color:#3730a3;font-size:0.75rem;margin-left:0.35rem;">
                                                                    in Stellvertretung entschieden durch <?= e($appr->decidedByName) ?>
                                                                </span>
                                                            <?php endif; ?>
                                                            <?php if ($appr->comment !== null && $appr->comment !== ''): ?>
                                                                <div style="margin-top:0.25rem;font-style:italic;">
                                                                    &bdquo;<?= e($appr->comment) ?>&ldquo;
                                                                </div>
                                                            <?php endif; ?>
                                                            <?php if ($appr->decidedAt !== null): ?>
                                                                <span style="font-size:0.75rem;"> &bull; Entschieden am <?= e(\App\Core\View::formatLocal($appr->decidedAt, 'd.m.Y H:i')) ?></span>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php elseif ($stepType === \App\Enums\WorkflowStepType::SUB_REQUEST): ?>
                                                    <?php
                                                    $cTicket = $ws->linkedEntityId !== null ? ($childTickets[$ws->linkedEntityId] ?? null) : null;
                                                    ?>
                                                    <div style="font-size:0.85rem;color:var(--text-muted, #64748b);">
                                                        <?php if ($cTicket !== null): ?>
                                                            Verknüpftes Ticket:
                                                            <a href="/tickets/<?= e($cTicket->id) ?>" class="text-mono" style="font-weight:600;">
                                                                #<?= e($cTicket->ticketNumber) ?>: <?= e($cTicket->title) ?>
                                                            </a>
                                                            <span class="badge <?= e($cTicket->status->badgeClass()) ?>" style="margin-left:0.35rem;">
                                                                <?= e($cTicket->status->label()) ?>
                                                            </span>
                                                        <?php else: ?>
                                                            <span>Unterauftrag wird initialisiert...</span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php elseif ($stepType === \App\Enums\WorkflowStepType::SUBTASK): ?>
                                                    <?php
                                                    $subt = $ws->linkedEntityId !== null ? ($subtasksById[$ws->linkedEntityId] ?? null) : null;
                                                    ?>
                                                    <div style="font-size:0.85rem;color:var(--text-muted, #64748b);">
                                                        <?php if ($subt !== null): ?>
                                                            Zuständiges Team: <strong><?= e($subt->assignedGroup) ?></strong>
                                                            <?php if ($subt->isCompleted): ?>
                                                                &bull; <span class="text-success"><?= svg_icon('check', ['class' => 'icon text-success']) ?> Erledigt<?= $subt->completedByUserName ? ' von ' . e($subt->completedByUserName) : '' ?></span>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php elseif ($stepType === \App\Enums\WorkflowStepType::WEBHOOK): ?>
                                                    <div style="font-size:0.85rem;color:var(--text-muted, #64748b);">
                                                        Aktion: <code><?= e($ws->config['webhook_event'] ?? 'system_action') ?></code>
                                                        <?php if ($ws->errorMessage !== null && $ws->errorMessage !== ''): ?>
                                                            <div class="text-danger" style="margin-top:0.25rem;">
                                                                <?= svg_icon('warning', ['class' => 'icon text-danger']) ?> <?= e($ws->errorMessage) ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>

                                                <?php if ($isStaffViewer && !empty($ws->dependsOn)): ?>
                                                    <div style="font-size:0.75rem;color:var(--text-muted, #94a3b8);margin-top:0.25rem;">
                                                        Voraussetzung: Wartet auf <code><?= e(implode(', ', $ws->dependsOn)) ?></code>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>

                                        <div style="text-align:right;display:flex;flex-direction:column;align-items:flex-end;gap:0.35rem;">
                                            <span class="badge <?= e($ws->status->badgeClass()) ?>" style="font-size:0.85rem;">
                                                <?= e($ws->status->label()) ?>
                                            </span>
                                            <?php if ($ws->completedAt !== null): ?>
                                                <small class="text-muted" style="font-size:0.75rem;">
                                                    <?= e(\App\Core\View::formatLocal($ws->completedAt, 'd.m. H:i')) ?>
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- Freigabe-Aktion für berechtigte Benutzer -->
                                    <?php if ($stepType === \App\Enums\WorkflowStepType::APPROVAL && $ws->status === \App\Enums\WorkflowStepStatus::IN_PROGRESS && $ws->linkedEntityId !== null): ?>
                                        <?php
                                        $linkedAppr = $approvalsById[$ws->linkedEntityId] ?? null;
                                        $canDecide = false;
                                        if ($linkedAppr !== null && $linkedAppr->status === \App\Enums\ApprovalStatus::PENDING) {
                                            if (!empty($decidableApprovalIds[$linkedAppr->id])) {
                                                $canDecide = true;
                                            } elseif (isset($approvalService) && $approvalService->canUserDecideApproval($linkedAppr, $currentUserId, $currentUserRoleSlug)) {
                                                $canDecide = true;
                                            } elseif ($currentRole->isAdmin()) {
                                                $canDecide = true;
                                            } elseif ($linkedAppr->approverId !== null && $linkedAppr->approverId === $currentUserId) {
                                                $canDecide = true;
                                            } elseif ($linkedAppr->deputyUserId !== null && $linkedAppr->deputyUserId === $currentUserId) {
                                                $canDecide = true;
                                            } elseif ($ticket->isChange() && in_array($currentUserRoleSlug, ['approver', 'teamlead'], true)) {
                                                $canDecide = true;
                                            } elseif ($linkedAppr->roleSlug !== '' && ($currentUserRoleSlug === $linkedAppr->roleSlug || $currentRole->isStaff())) {
                                                $canDecide = true;
                                            }
                                        }
                                        ?>
                                        <?php if ($canDecide && $linkedAppr !== null): ?>
                                            <hr style="border:0;border-top:1px dashed var(--border-color);margin:0.75rem 0;">
                                            <form method="post" action="/tickets/<?= e($ticket->id) ?>/approvals/decide" style="margin-top:0.5rem;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="approval_id" value="<?= e($linkedAppr->id) ?>">
                                                <div class="form-group mb-sm">
                                                    <label style="font-size:0.8rem;font-weight:600;">Entscheidungskommentar / Begründung (optional bei Freigabe, empfohlen bei Ablehnung):</label>
                                                    <textarea name="comment" rows="2" class="form-control form-control-sm" placeholder="Begründung eingeben..."></textarea>
                                                </div>
                                                <div style="display:flex;gap:0.5rem;">
                                                    <button type="submit" name="decision" value="approved" class="btn btn-sm btn-success" style="background:#16a34a;color:#fff;border:none;">
                                                        <?= svg_icon('check', ['class' => 'icon']) ?> Genehmigen
                                                    </button>
                                                    <button type="submit" name="decision" value="rejected" class="btn btn-sm btn-danger">
                                                        <?= svg_icon('x', ['class' => 'icon']) ?> Ablehnen
                                                    </button>
                                                </div>
                                            </form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php elseif (!empty($approvals)): ?>
                            <!-- Fallback für klassische Tickets ohne Workflow-Engine -->
                            <?php foreach ($approvals as $appr): ?>
                                <div class="card" style="padding:0.75rem 1rem;background:var(--bg-secondary, #f8fafc);border:1px solid var(--border-color);border-radius:6px;">
                                    <div style="display:flex;justify-content:space-between;align-items:center;">
                                        <div>
                                            <strong>Schritt #<?= e($appr->stepNumber) ?>: Genehmigung</strong>
                                            <div style="font-size:0.85rem;color:var(--text-muted);">
                                                <?php
                                                $fallbackLabel = 'Dataowner';
                                                if (!empty($appr->positionName)) {
                                                    $fallbackLabel = 'Stelle: ' . $appr->positionName . ' (IRM)';
                                                } elseif (!empty($appr->customGroupName)) {
                                                    $fallbackLabel = 'Berechtigungsgruppe: ' . $appr->customGroupName;
                                                } elseif (!empty($appr->ldapGroupName)) {
                                                    $fallbackLabel = 'LDAP-Gruppe: ' . $appr->ldapGroupName;
                                                } elseif (!empty($appr->approverName)) {
                                                    $fallbackLabel = $appr->approverName . ($appr->deputyName ? ' (Stellv.: ' . $appr->deputyName . ')' : '');
                                                } elseif (!empty($appr->roleSlug)) {
                                                    $fallbackLabel = 'Rolle ' . $appr->roleSlug;
                                                }
                                                ?>
                                                Genehmiger: <?= e($fallbackLabel) ?>
                                                <?php if (!empty($appr->decidedByName) && $appr->decidedByUserId !== $appr->approverId): ?>
                                                    <span class="badge" style="background:#e0e7ff;color:#3730a3;font-size:0.75rem;margin-left:0.35rem;">
                                                        in Stellvertretung entschieden durch <?= e($appr->decidedByName) ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ($appr->comment): ?>
                                                    &bull; <em>&bdquo;<?= e($appr->comment) ?>&ldquo;</em>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div>
                                            <span class="badge <?= e($appr->status->badgeClass()) ?>"><?= e($appr->status->label()) ?></span>
                                        </div>
                                    </div>
                                    <?php if ($appr->status === \App\Enums\ApprovalStatus::PENDING && (!empty($decidableApprovalIds[$appr->id]) || (isset($approvalService) && $approvalService->canUserDecideApproval($appr, $currentUserId, $currentUserRoleSlug)) || $currentRole->isAdmin() || $currentRole->isStaff() || ($ticket->isChange() && in_array($currentUserRoleSlug, ['approver', 'teamlead'], true)) || ($appr->approverId && $appr->approverId === $currentUserId) || ($appr->deputyUserId && $appr->deputyUserId === $currentUserId) || ($appr->roleSlug && $appr->roleSlug === $currentUserRoleSlug))): ?>
                                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/approvals/decide" style="margin-top:0.75rem;display:flex;gap:0.5rem;align-items:flex-end;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="approval_id" value="<?= e($appr->id) ?>">
                                            <div style="flex:1;">
                                                <input type="text" name="comment" class="form-control form-control-sm" placeholder="Kommentar / Begründung...">
                                            </div>
                                            <button type="submit" name="decision" value="approved" class="btn btn-sm btn-success" style="background:#16a34a;color:#fff;border:none;">Genehmigen</button>
                                            <button type="submit" name="decision" value="rejected" class="btn btn-sm btn-danger">Ablehnen</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Kommunikations-Stream: Öffentliche Kundenkommunikation vs. Interne Agenten-Notizen (Einklappbar, F-026) -->
            <section class="card">
                <div class="card-header flex-between">
                    <div>
                        <h2>Verlauf (<?= e(count($comments)) ?>)</h2>
                    </div>
                    <?php if (count($comments) > 1): ?>
                        <div class="stream-actions" style="display:flex;gap:0.4rem;align-items:center;">
                            <button type="button" class="btn btn-sm btn-outline" id="btn-toggle-all-comments" onclick="toggleAllTicketComments()" style="padding:3px 9px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.35rem;" title="Alle Verlaufseinträge auf- oder einklappen">
                                <span id="toggle-all-comments-icon"><?= svg_icon('chevron-down', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?></span>
                                <span id="toggle-all-comments-text">Alle aufklappen</span>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="comment-stream" id="ticket-comment-stream">
                    <?php if ($comments === []): ?>
                        <p class="text-muted text-center" style="padding:1rem 0;">
                            Noch keine Nachrichten vorhanden.
                        </p>
                    <?php else: ?>
                        <?php
                        $totalComments = count($comments);
                        foreach ($comments as $commentIndex => $comment):
                            $isLastComment = ($commentIndex === $totalComments - 1);
                        ?>
                            <?php
                            $commentEmail = ($emailsByCommentId ?? [])[$comment->id] ?? null;
                            if ($commentEmail === null && $comment->emailId !== null && isset($threadEmails)) {
                                foreach ($threadEmails as $te) {
                                    if ($te->id === $comment->emailId) {
                                        $commentEmail = $te;
                                        break;
                                    }
                                }
                            }

                            $isExternalSender = false;
                            $authorDisplayName = $comment->authorName;
                            $authorRoleBadge = $comment->authorRole->label();

                            if ($comment->isEmail && $commentEmail !== null && $commentEmail->direction->isInbound()) {
                                $reqEmail = strtolower(trim((string) ($ticket->requesterEmail ?? '')));
                                $sndEmail = strtolower(trim($commentEmail->senderEmail));
                                if ($commentEmail->recipientType->isThirdParty() || ($reqEmail !== '' && $sndEmail !== $reqEmail)) {
                                    $isExternalSender = true;
                                    $authorDisplayName = (!empty($commentEmail->senderName) && trim($commentEmail->senderName) !== '')
                                        ? trim($commentEmail->senderName)
                                        : (!empty($comment->authorName) && $comment->authorName !== $ticket->requesterName ? $comment->authorName : $commentEmail->senderEmail);
                                    $authorRoleBadge = 'Extern';
                                }
                            }

                            $cleanedBody = trim(preg_replace('/\s+/', ' ', strip_tags($comment->body)));
                            $commentSnippet = function_exists('mb_substr') ? mb_substr($cleanedBody, 0, 90) : substr($cleanedBody, 0, 90);
                            $bodyLen = function_exists('mb_strlen') ? mb_strlen($cleanedBody) : strlen($cleanedBody);
                            if ($bodyLen > 90) {
                                $commentSnippet .= '…';
                            }
                            ?>
                            <details id="comment-<?= (int) $comment->id ?>" class="comment-card comment-collapsible <?= $comment->isInternal ? 'comment-internal' : ($comment->isEmail ? 'comment-email' : 'comment-public') ?>" style="<?= $comment->isEmail ? 'border-left: 3px solid var(--color-primary, #2563eb);' : '' ?>" <?= $isLastComment ? 'open' : '' ?>>
                                <summary class="comment-header flex-between cursor-pointer">
                                    <div class="comment-summary-left">
                                        <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                                        <strong><?= e($authorDisplayName) ?></strong>
                                        <span class="badge"><?= e($authorRoleBadge) ?></span>
                                        <?php if ($comment->isEmail): ?>
                                            <?php if ($commentEmail !== null && $commentEmail->direction->isOutbound()): ?>
                                                <span class="badge badge-primary">Ausgehend: <?= e($commentEmail->recipientEmail) ?></span>
                                            <?php elseif ($commentEmail !== null && $commentEmail->direction->isInbound()): ?>
                                                <span class="badge badge-success">Eingehend: <?= e($commentEmail->senderEmail) ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-primary">E-Mail</span>
                                            <?php endif; ?>
                                        <?php elseif ($comment->isInternal): ?>
                                            <span class="badge badge-internal">Intern</span>
                                        <?php else: ?>
                                            <span class="badge badge-permission">Öffentlich</span>
                                        <?php endif; ?>
                                        <?php if ($commentSnippet !== ''): ?>
                                            <span class="comment-collapsed-preview">– <?= e($commentSnippet) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="comment-summary-right">
                                        <time class="text-mono text-muted">
                                            <?= e(\App\Core\View::formatLocal($comment->createdAt, 'd.m.Y H:i:s')) ?>
                                        </time>
                                        <?php if ($currentRole->isStaff() && !$currentRole->isReadOnly()): ?>
                                            <?php if ($commentEmail !== null): ?>
                                                <?php if ($commentEmail->direction->isInbound()): ?>
                                                    <button type="button" class="btn btn-sm btn-outline" style="padding:2px 8px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.3rem;"
                                                            onclick="event.stopPropagation(); prepareEmailReply(<?= (int) $commentEmail->id ?>)"
                                                            title="Auf diese E-Mail antworten">
                                                        <?= svg_icon('reply', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> Antworten
                                                    </button>
                                                <?php endif; ?>
                                                <button type="button" class="btn btn-sm btn-outline" style="padding:2px 8px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.3rem;"
                                                        onclick="event.stopPropagation(); prepareEmailForward(<?= (int) $commentEmail->id ?>)"
                                                        title="Diese E-Mail weiterleiten">
                                                    <?= svg_icon('forward', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> Weiterleiten
                                                </button>
                                            <?php elseif ($comment->isEmail): ?>
                                                <button type="button" class="btn btn-sm btn-outline" style="padding:2px 8px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.3rem;"
                                                        onclick="event.stopPropagation(); prepareCommentReply(<?= (int) $comment->id ?>)"
                                                        title="Auf diese E-Mail antworten">
                                                    <?= svg_icon('reply', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> Antworten
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline" style="padding:2px 8px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.3rem;"
                                                        onclick="event.stopPropagation(); prepareCommentForward(<?= (int) $comment->id ?>)"
                                                        title="Diese E-Mail weiterleiten">
                                                    <?= svg_icon('forward', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> Weiterleiten
                                                </button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </summary>
                                <div class="comment-collapsible-content">
                                    <div class="comment-body"><?= nl2br(e($comment->body)) ?></div>
                                    <?php if ($commentEmail !== null): ?>
                                        <details style="margin-top:0.5rem;font-size:0.8rem;color:var(--text-muted, #64748b);">
                                            <summary style="cursor:pointer;user-select:none;">E-Mail-Details</summary>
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
                                </div>
                            </details>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if (!$currentRole->isReadOnly()): ?>
                    <hr style="border:0;border-top:1px solid var(--border-color);margin:1.5rem 0;">

                    <?php if ($currentRole->isStaff()): ?>
                        <div class="tabs-nav mb-md" style="display:flex;gap:0.5rem;border-bottom:1px solid var(--border-color);padding-bottom:0.5rem;">
                            <button type="button" class="btn btn-sm btn-primary" id="tab-btn-comment" onclick="showTicketActionTab('comment')">Kommentar / Notiz</button>
                            <button type="button" class="btn btn-sm btn-outline" id="tab-btn-email" onclick="showTicketActionTab('email')">E-Mail</button>
                        </div>
                    <?php endif; ?>

                    <form id="form-ticket-comment" method="post" action="/tickets/<?= e($ticket->id) ?>/comments" enctype="multipart/form-data" class="form-stack" data-collision-watch="true">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                        <div class="form-group" style="position:relative;">
                            <div class="flex-between mb-xs" style="align-items:center;">
                                <label for="comment-body" style="margin:0;">Nachricht</label>
                                <?php if ($currentRole->isStaff() && $isCannedMacrosModuleEnabled && !empty($cannedResponses)): ?>
                                    <div style="display:flex;align-items:center;gap:0.4rem;">
                                        <span class="text-muted" style="font-size:0.75rem;">Tipp: <code>/kürzel</code> tippen oder</span>
                                        <select class="form-control form-control-sm" data-searchable="true" style="width:auto;min-width:180px;" onchange="insertCannedResponseIntoField(this, 'comment-body')">
                                            <option value="">+ Textbaustein einfügen...</option>
                                            <?php foreach ($cannedResponses as $cr): ?>
                                                <?php $scHint = !empty($cr['shortcut']) ? ' (' . (str_starts_with((string) $cr['shortcut'], '/') ? $cr['shortcut'] : '/' . $cr['shortcut']) . ')' : ''; ?>
                                                <option value="<?= e($cr['id']) ?>">
                                                    <?= e($cr['title']) ?><?= e($scHint) ?> [<?= e($cr['category']) ?>]
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <textarea id="comment-body" name="body" rows="4" class="form-control"
                                      placeholder="Deine Nachricht...<?= ($currentRole->isStaff() && $isCannedMacrosModuleEnabled && !empty($cannedResponses)) ? ' (Tipp: / tippen für Textbausteine)' : '' ?>"></textarea>
                            <div id="comment-screenshot-preview" style="display:none;"></div>
                            <small class="form-text text-muted" style="color:var(--text-muted);font-size:0.8rem;margin-top:0.25rem;display:block;">
                                <?= svg_icon('camera', ['class' => 'icon', 'style' => 'vertical-align:-2px;margin-right:2px;']) ?> Tipp: Screenshots aus der Zwischenablage können per <kbd>Strg</kbd>+<kbd>V</kbd> direkt in das Textfeld eingefügt werden.
                            </small>
                        </div>

                        <div class="grid-two-col">
                            <?php if ($currentRole->isStaff()): ?>
                                <div class="form-group">
                                    <label for="visibility">Sichtbarkeit *</label>
                                    <select id="visibility" name="visibility" class="form-control">
                                        <option value="public">Öffentlich (für Melder sichtbar)</option>
                                        <option value="internal">Intern (nur Mitarbeiter)</option>
                                    </select>
                                </div>
                            <?php else: ?>
                                <input type="hidden" name="visibility" value="public">
                            <?php endif; ?>

                            <div class="form-group">
                                <label for="comment-attachment">Anhang (max. 10 MB)</label>
                                <input type="file" id="comment-attachment" name="attachment" class="form-control"
                                       accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
                            </div>
                        </div>

                        <div>
                            <button type="submit" class="btn btn-primary">Absenden</button>
                        </div>
                    </form>

                    <?php if ($currentRole->isStaff()): ?>
                        <form id="form-ticket-email" method="post" action="/tickets/<?= e($ticket->id) ?>/email" enctype="multipart/form-data" class="form-stack" style="display:none;" data-collision-watch="true">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" id="email-reply-to-id" name="reply_to_email_id" value="">
                            <input type="hidden" id="email-action-type" name="action_type" value="">

                            <!-- Kontext-Banner bei Antwort / Weiterleitung -->
                            <div id="email-context-banner" class="alert alert-info" style="display:none;margin-bottom:1rem;align-items:center;justify-content:space-between;">
                                <div style="display:flex;align-items:center;gap:0.5rem;">
                                    <span id="email-context-text" style="font-weight:600;font-size:0.88rem;"></span>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline" onclick="resetEmailForm()" style="padding:2px 8px;font-size:0.75rem;">
                                    Zurücksetzen
                                </button>
                            </div>

                            <!-- Fester Absender-Badge (Service-Center) -->
                            <div class="alert alert-info" style="margin-bottom:1rem;display:flex;align-items:center;justify-content:space-between;">
                                <div>
                                    <strong>Absender:</strong>
                                    <?= e($senderContext['name'] ?? 'Support') ?> &lt;<?= e($senderContext['email'] ?? 'support@serviceanker.local') ?>&gt;
                                    <span class="badge" style="margin-left:0.5rem;"><?= e($senderContext['serviceCenterName'] ?? 'Allgemein') ?></span>
                                </div>
                            </div>

                            <!-- Empfängerauswahl -->
                            <div class="card" style="padding:0.75rem;background:var(--bg-secondary, #f8fafc);border:1px solid var(--border-color);margin-bottom:1rem;">
                                <label style="font-weight:600;margin-bottom:0.5rem;display:block;">Empfänger *</label>
                                <div style="display:flex;gap:1.5rem;margin-bottom:0.5rem;">
                                    <label style="cursor:pointer;display:inline-flex;align-items:center;gap:0.35rem;">
                                        <input type="radio" name="recipient_type" value="requester" checked onchange="toggleRecipientType(this.value)">
                                        <span>Melder (<?= e($ticket->requesterEmail ?? '') ?>)</span>
                                    </label>
                                    <label style="cursor:pointer;display:inline-flex;align-items:center;gap:0.35rem;">
                                        <input type="radio" name="recipient_type" value="third_party" onchange="toggleRecipientType(this.value)">
                                        <span>Externer Empfänger</span>
                                    </label>
                                </div>

                                <div id="email-requester-display" style="font-size:0.85rem;color:var(--text-muted);">
                                    <input type="hidden" id="recipient-email-requester" name="recipient_email" value="<?= e($ticket->requesterEmail ?? '') ?>">
                                    <input type="hidden" id="recipient-name-requester" name="recipient_name" value="<?= e($ticket->requesterName) ?>">
                                </div>

                                <div id="email-third-party-fields" style="display:none;" class="grid-two-col mt-sm">
                                    <div class="form-group">
                                        <label for="recipient-email-ext">E-Mail-Adresse *</label>
                                        <input type="email" id="recipient-email-ext" class="form-control" placeholder="z.B. partner@firma.de">
                                    </div>
                                    <div class="form-group">
                                        <label for="recipient-name-ext">Name (optional)</label>
                                        <input type="text" id="recipient-name-ext" class="form-control" placeholder="z.B. Partnerfirma">
                                    </div>
                                </div>

                                <div class="form-group mt-sm">
                                    <label for="email-cc">CC (optional)</label>
                                    <input type="text" id="email-cc" name="cc_emails" class="form-control" placeholder="z.B. kollege@firma.de">
                                </div>
                            </div>

                            <!-- Betreff -->
                            <div class="form-group">
                                <label for="email-subject">Betreff *</label>
                                <input type="text" id="email-subject" name="subject" class="form-control"
                                       value="[<?= e($ticket->ticketNumber) ?>] <?= e($ticket->title) ?>" required>
                            </div>

                            <!-- E-Mail-Body & F-028 KI-Antwortvorschlag & F-032 Textbausteine -->
                            <div class="form-group" style="position:relative;">
                                <div class="flex-between mb-xs" style="align-items: center; flex-wrap: wrap; gap: 0.4rem;">
                                    <label for="email-body" style="margin:0;">Nachricht *</label>
                                    <div style="display: flex; gap: 0.4rem; align-items: center; flex-wrap: wrap;">
                                        <?php if ($isCannedMacrosModuleEnabled && !empty($cannedResponses)): ?>
                                            <select class="form-control form-control-sm" data-searchable="true" style="width:auto;min-width:180px;" onchange="insertCannedResponseIntoField(this, 'email-body')">
                                                <option value="">+ Textbaustein einfügen...</option>
                                                <?php foreach ($cannedResponses as $cr): ?>
                                                    <?php $scHintEmail = !empty($cr['shortcut']) ? ' (' . (str_starts_with((string) $cr['shortcut'], '/') ? $cr['shortcut'] : '/' . $cr['shortcut']) . ')' : ''; ?>
                                                    <option value="<?= e($cr['id']) ?>">
                                                        <?= e($cr['title']) ?><?= e($scHintEmail) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php endif; ?>
                                        <select id="ai-reply-preset" class="form-control form-control-sm" style="font-size: 0.78rem; padding: 2px 6px; height: auto;">
                                            <option value="solution">Lösung / Problemlösung</option>
                                            <option value="inquiry">Rückfrage nach Details</option>
                                            <option value="status_update">Zwischenstand / In Bearbeitung</option>
                                        </select>
                                        <button type="button" class="btn btn-sm btn-outline" id="btn-ai-suggest-reply" onclick="runAiReplySuggestion(<?= (int) $ticket->id ?>)" style="padding: 2px 8px; font-size: 0.75rem; display: inline-flex; align-items: center; gap: 0.3rem;">
                                            <?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?>
                                            <span>Antwort vorschlagen</span>
                                        </button>
                                    </div>
                                </div>
                                <div id="ai-reply-banner" style="display: none; background: var(--bg-subtle, #f0fdf4); border: 1px solid var(--success-border, #bbf7d0); color: var(--success-text, #166534); padding: 0.4rem 0.6rem; border-radius: 4px; font-size: 0.78rem; margin-bottom: 0.4rem;">
                                    <div class="flex-between" style="align-items: center;">
                                        <span><?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> <strong>KI-Vorschlag eingesetzt.</strong> Bitte vor dem Absenden prüfen und ggf. anpassen.</span>
                                        <button type="button" class="btn btn-sm btn-outline" onclick="document.getElementById('ai-reply-banner').style.display='none'" style="padding: 1px 5px; font-size: 0.7rem;">&times;</button>
                                    </div>
                                </div>
                                <input type="hidden" name="ai_assisted" id="email-ai-assisted" value="0">
                                <textarea id="email-body" name="body" rows="6" class="form-control"
                                          placeholder="Deine Nachricht..." required></textarea>
                                <div id="email-screenshot-preview" style="display:none;"></div>
                                <small class="form-text text-muted" style="color:var(--text-muted);font-size:0.8rem;margin-top:0.25rem;display:block;">
                                    <?= svg_icon('camera', ['class' => 'icon', 'style' => 'vertical-align:-2px;margin-right:2px;']) ?> Tipp: Screenshots aus der Zwischenablage können per <kbd>Strg</kbd>+<kbd>V</kbd> direkt in das Textfeld eingefügt werden.
                                </small>
                            </div>

                            <!-- Signatur-Vorschau -->
                            <?php if (!empty($senderContext['signatureText'])): ?>
                                <details style="margin-bottom:1rem;font-size:0.85rem;color:var(--text-muted);">
                                    <summary style="cursor:pointer;">Signatur anzeigen</summary>
                                    <div style="padding:0.5rem;background:var(--bg-secondary, #f8fafc);border-radius:4px;white-space:pre-wrap;margin-top:0.25rem;border:1px solid var(--border-color);"><?= e($senderContext['signatureText']) ?></div>
                                </details>
                            <?php endif; ?>

                            <!-- Statuswechsel-Option & Anhang -->
                            <?php
                            $canTransitionPendingCustomer = in_array(TicketStatus::PENDING_CUSTOMER, $allowedNextStatuses, true);
                            $canTransitionPendingVendor   = in_array(TicketStatus::PENDING_VENDOR, $allowedNextStatuses, true);
                            $canTransitionInProgress      = in_array(TicketStatus::IN_PROGRESS, $allowedNextStatuses, true);
                            ?>
                            <div class="grid-two-col">
                                <div class="form-group">
                                    <label for="email-transition-status">Status nach Versand</label>
                                    <select id="email-transition-status" name="transition_status" class="form-control">
                                        <option value="" <?= !$canTransitionPendingCustomer ? 'selected' : '' ?>>Nicht ändern (aktuell: <?= e($ticket->status->label()) ?>)</option>
                                        <?php if ($canTransitionPendingCustomer): ?>
                                            <option value="pending_customer" selected>Warten auf Kunde (pausiert Frist)</option>
                                        <?php endif; ?>
                                        <?php if ($canTransitionPendingVendor): ?>
                                            <option value="pending_vendor">Warten auf Drittanbieter (pausiert Frist)</option>
                                        <?php endif; ?>
                                        <?php if ($canTransitionInProgress): ?>
                                            <option value="in_progress">In Bearbeitung</option>
                                        <?php endif; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="email-attachment">Anhang (max. 10 MB)</label>
                                    <input type="file" id="email-attachment" name="attachment" class="form-control"
                                           accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
                                </div>
                            </div>

                            <div>
                                <button type="submit" id="btn-submit-email" class="btn btn-primary">E-Mail senden</button>
                            </div>
                        </form>

                        <?php
                        $emailsDataMap = [];
                        if (!empty($threadEmails)) {
                            $reqEmail = strtolower(trim((string) ($ticket->requesterEmail ?? '')));
                            foreach ($threadEmails as $te) {
                                $sndEmail = strtolower(trim($te->senderEmail));
                                $isReq = ($reqEmail !== '' && $sndEmail === $reqEmail);
                                $emailsDataMap[$te->id] = [
                                    'id'             => $te->id,
                                    'direction'      => $te->direction->value,
                                    'senderEmail'    => $te->senderEmail,
                                    'senderName'     => $te->senderName,
                                    'recipientEmail' => $te->recipientEmail,
                                    'recipientName'  => $te->recipientName,
                                    'ccEmails'       => $te->ccEmails,
                                    'subject'        => $te->subject,
                                    'bodyText'       => $te->bodyText,
                                    'date'           => \App\Core\View::formatLocal($te->createdAt, 'd.m.Y H:i'),
                                    'isRequester'    => $isReq,
                                ];
                            }
                        }
                        $commentsDataMap = [];
                        if (!empty($comments)) {
                            foreach ($comments as $c) {
                                $commentsDataMap[$c->id] = [
                                    'id'         => $c->id,
                                    'authorName' => $c->authorName,
                                    'body'       => $c->body,
                                    'date'       => \App\Core\View::formatLocal($c->createdAt, 'd.m.Y H:i'),
                                ];
                            }
                        }
                        $initialTicketData = [
                            'ticketNumber'   => $ticket->ticketNumber,
                            'title'          => $ticket->title,
                            'description'    => $ticket->description,
                            'requesterEmail' => $ticket->requesterEmail ?? '',
                            'requesterName'  => $ticket->requesterName,
                            'date'           => \App\Core\View::formatLocal($ticket->createdAt, 'd.m.Y H:i'),
                        ];
                        ?>

                        <script>
                        window.TICKET_EMAILS_DATA = <?= json_encode($emailsDataMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
                        window.TICKET_COMMENTS_DATA = <?= json_encode($commentsDataMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
                        window.TICKET_INITIAL_DATA = <?= json_encode($initialTicketData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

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
                                    statusSelect.value = statusSelect.querySelector('option[value="pending_vendor"]') ? 'pending_vendor' : '';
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
                                    statusSelect.value = statusSelect.querySelector('option[value="pending_customer"]') ? 'pending_customer' : '';
                                }
                            }
                        }

                        function showEmailContextBanner(type, message) {
                            const banner = document.getElementById('email-context-banner');
                            const text = document.getElementById('email-context-text');
                            if (banner && text) {
                                text.textContent = message;
                                banner.style.display = 'flex';
                            }
                        }

                        function prepareEmailReply(emailId) {
                            const email = window.TICKET_EMAILS_DATA[emailId];
                            if (!email) return;

                            showTicketActionTab('email');

                            document.getElementById('email-reply-to-id').value = email.id;
                            document.getElementById('email-action-type').value = 'reply';

                            if (email.isRequester) {
                                const reqRadio = document.querySelector('input[name="recipient_type"][value="requester"]');
                                if (reqRadio) { reqRadio.checked = true; toggleRecipientType('requester'); }
                            } else {
                                const extRadio = document.querySelector('input[name="recipient_type"][value="third_party"]');
                                if (extRadio) { extRadio.checked = true; toggleRecipientType('third_party'); }
                                const extEmail = document.getElementById('recipient-email-ext');
                                const extName = document.getElementById('recipient-name-ext');
                                if (extEmail) extEmail.value = email.senderEmail;
                                if (extName) extName.value = email.senderName || '';
                            }

                            const ticketTag = '[' + window.TICKET_INITIAL_DATA.ticketNumber + ']';
                            let cleanSubj = email.subject.replace(ticketTag, '').trim();
                            cleanSubj = cleanSubj.replace(/^((Re|AW|WG|Fwd):\s*)+/i, '').trim();
                            document.getElementById('email-subject').value = ticketTag + ' Re: ' + cleanSubj;

                            const senderDisplay = email.senderName ? (email.senderName + ' <' + email.senderEmail + '>') : email.senderEmail;
                            const quoted = email.bodyText.split('\n').map(l => '> ' + l).join('\n');
                            const quoteText = '\n\n--- Ursprüngliche Nachricht von ' + senderDisplay + ' am ' + email.date + ' ---\n' + quoted;
                            const bodyEl = document.getElementById('email-body');
                            bodyEl.value = quoteText;

                            showEmailContextBanner('reply', 'Antwort auf E-Mail von ' + senderDisplay + ' (' + email.date + ')');

                            const submitBtn = document.getElementById('btn-submit-email');
                            if (submitBtn) submitBtn.textContent = 'Antwort senden';

                            const formEmail = document.getElementById('form-ticket-email');
                            formEmail.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            bodyEl.focus();
                            bodyEl.setSelectionRange(0, 0);
                        }

                        function prepareEmailForward(emailId) {
                            const email = window.TICKET_EMAILS_DATA[emailId];
                            if (!email) return;

                            showTicketActionTab('email');

                            document.getElementById('email-reply-to-id').value = email.id;
                            document.getElementById('email-action-type').value = 'forward';

                            const extRadio = document.querySelector('input[name="recipient_type"][value="third_party"]');
                            if (extRadio) { extRadio.checked = true; toggleRecipientType('third_party'); }
                            const extEmail = document.getElementById('recipient-email-ext');
                            const extName = document.getElementById('recipient-name-ext');
                            if (extEmail) { extEmail.value = ''; }
                            if (extName) extName.value = '';

                            const ticketTag = '[' + window.TICKET_INITIAL_DATA.ticketNumber + ']';
                            let cleanSubj = email.subject.replace(ticketTag, '').trim();
                            cleanSubj = cleanSubj.replace(/^((Re|AW|WG|Fwd):\s*)+/i, '').trim();
                            document.getElementById('email-subject').value = ticketTag + ' WG: ' + cleanSubj;

                            const senderDisplay = email.senderName ? (email.senderName + ' <' + email.senderEmail + '>') : email.senderEmail;
                            const fwdHeader = '\n\n---------- Weitergeleitete Nachricht ----------\n' +
                                'Von: ' + senderDisplay + '\n' +
                                'Datum: ' + email.date + '\n' +
                                'Betreff: ' + email.subject + '\n' +
                                'An: ' + (email.recipientEmail || 'Support') + '\n\n' +
                                email.bodyText;
                            const bodyEl = document.getElementById('email-body');
                            bodyEl.value = fwdHeader;

                            showEmailContextBanner('forward', 'Weiterleitung der E-Mail von ' + senderDisplay + ' (' + email.date + ')');

                            const submitBtn = document.getElementById('btn-submit-email');
                            if (submitBtn) submitBtn.textContent = 'Weiterleiten';

                            const formEmail = document.getElementById('form-ticket-email');
                            formEmail.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            if (extEmail) extEmail.focus();
                        }

                        function prepareCommentReply(commentId) {
                            const c = window.TICKET_COMMENTS_DATA[commentId];
                            if (!c) return;

                            showTicketActionTab('email');
                            document.getElementById('email-reply-to-id').value = '';
                            document.getElementById('email-action-type').value = 'reply';

                            const reqRadio = document.querySelector('input[name="recipient_type"][value="requester"]');
                            if (reqRadio) { reqRadio.checked = true; toggleRecipientType('requester'); }

                            const t = window.TICKET_INITIAL_DATA;
                            const ticketTag = '[' + t.ticketNumber + ']';
                            let cleanSubj = t.title.replace(ticketTag, '').trim();
                            cleanSubj = cleanSubj.replace(/^((Re|AW|WG|Fwd):\s*)+/i, '').trim();
                            document.getElementById('email-subject').value = ticketTag + ' Re: ' + cleanSubj;

                            const quoted = c.body.split('\n').map(l => '> ' + l).join('\n');
                            const quoteText = '\n\n--- Ursprüngliche Nachricht von ' + c.authorName + ' am ' + c.date + ' ---\n' + quoted;
                            const bodyEl = document.getElementById('email-body');
                            bodyEl.value = quoteText;

                            showEmailContextBanner('reply', 'Antwort auf Nachricht von ' + c.authorName + ' (' + c.date + ')');

                            const submitBtn = document.getElementById('btn-submit-email');
                            if (submitBtn) submitBtn.textContent = 'Antwort senden';

                            const formEmail = document.getElementById('form-ticket-email');
                            formEmail.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            bodyEl.focus();
                            bodyEl.setSelectionRange(0, 0);
                        }

                        function prepareCommentForward(commentId) {
                            const c = window.TICKET_COMMENTS_DATA[commentId];
                            if (!c) return;

                            showTicketActionTab('email');
                            document.getElementById('email-reply-to-id').value = '';
                            document.getElementById('email-action-type').value = 'forward';

                            const extRadio = document.querySelector('input[name="recipient_type"][value="third_party"]');
                            if (extRadio) { extRadio.checked = true; toggleRecipientType('third_party'); }
                            const extEmail = document.getElementById('recipient-email-ext');
                            const extName = document.getElementById('recipient-name-ext');
                            if (extEmail) { extEmail.value = ''; }
                            if (extName) extName.value = '';

                            const t = window.TICKET_INITIAL_DATA;
                            const ticketTag = '[' + t.ticketNumber + ']';
                            let cleanSubj = t.title.replace(ticketTag, '').trim();
                            cleanSubj = cleanSubj.replace(/^((Re|AW|WG|Fwd):\s*)+/i, '').trim();
                            document.getElementById('email-subject').value = ticketTag + ' WG: ' + cleanSubj;

                            const fwdHeader = '\n\n---------- Weitergeleitete Nachricht ----------\n' +
                                'Von: ' + c.authorName + '\n' +
                                'Datum: ' + c.date + '\n\n' +
                                c.body;
                            const bodyEl = document.getElementById('email-body');
                            bodyEl.value = fwdHeader;

                            showEmailContextBanner('forward', 'Weiterleitung der Nachricht von ' + c.authorName + ' (' + c.date + ')');

                            const submitBtn = document.getElementById('btn-submit-email');
                            if (submitBtn) submitBtn.textContent = 'Weiterleiten';

                            const formEmail = document.getElementById('form-ticket-email');
                            formEmail.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            if (extEmail) extEmail.focus();
                        }

                        function prepareTicketInitialReply() {
                            const t = window.TICKET_INITIAL_DATA;
                            showTicketActionTab('email');
                            document.getElementById('email-reply-to-id').value = '';
                            document.getElementById('email-action-type').value = 'reply';

                            const reqRadio = document.querySelector('input[name="recipient_type"][value="requester"]');
                            if (reqRadio) { reqRadio.checked = true; toggleRecipientType('requester'); }

                            const ticketTag = '[' + t.ticketNumber + ']';
                            let cleanSubj = t.title.replace(ticketTag, '').trim();
                            cleanSubj = cleanSubj.replace(/^((Re|AW|WG|Fwd):\s*)+/i, '').trim();
                            document.getElementById('email-subject').value = ticketTag + ' Re: ' + cleanSubj;

                            const senderDisplay = t.requesterName + ' <' + t.requesterEmail + '>';
                            const quoted = t.description.split('\n').map(l => '> ' + l).join('\n');
                            const quoteText = '\n\n--- Ursprüngliche Nachricht von ' + senderDisplay + ' am ' + t.date + ' ---\n' + quoted;
                            const bodyEl = document.getElementById('email-body');
                            bodyEl.value = quoteText;

                            showEmailContextBanner('reply', 'Antwort auf Ticket-Erstanfrage von ' + senderDisplay);

                            const submitBtn = document.getElementById('btn-submit-email');
                            if (submitBtn) submitBtn.textContent = 'Antwort senden';

                            const formEmail = document.getElementById('form-ticket-email');
                            formEmail.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            bodyEl.focus();
                            bodyEl.setSelectionRange(0, 0);
                        }

                        function prepareTicketInitialForward() {
                            const t = window.TICKET_INITIAL_DATA;
                            showTicketActionTab('email');
                            document.getElementById('email-reply-to-id').value = '';
                            document.getElementById('email-action-type').value = 'forward';

                            const extRadio = document.querySelector('input[name="recipient_type"][value="third_party"]');
                            if (extRadio) { extRadio.checked = true; toggleRecipientType('third_party'); }
                            const extEmail = document.getElementById('recipient-email-ext');
                            const extName = document.getElementById('recipient-name-ext');
                            if (extEmail) { extEmail.value = ''; }
                            if (extName) extName.value = '';

                            const ticketTag = '[' + t.ticketNumber + ']';
                            let cleanSubj = t.title.replace(ticketTag, '').trim();
                            cleanSubj = cleanSubj.replace(/^((Re|AW|WG|Fwd):\s*)+/i, '').trim();
                            document.getElementById('email-subject').value = ticketTag + ' WG: ' + cleanSubj;

                            const senderDisplay = t.requesterName + ' <' + t.requesterEmail + '>';
                            const fwdHeader = '\n\n---------- Weitergeleitete Nachricht ----------\n' +
                                'Von: ' + senderDisplay + '\n' +
                                'Datum: ' + t.date + '\n' +
                                'Betreff: ' + t.title + '\n\n' +
                                t.description;
                            const bodyEl = document.getElementById('email-body');
                            bodyEl.value = fwdHeader;

                            showEmailContextBanner('forward', 'Weiterleitung der Ticket-Erstanfrage von ' + senderDisplay);

                            const submitBtn = document.getElementById('btn-submit-email');
                            if (submitBtn) submitBtn.textContent = 'Weiterleiten';

                            const formEmail = document.getElementById('form-ticket-email');
                            formEmail.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            if (extEmail) extEmail.focus();
                        }

                        function resetEmailForm() {
                            document.getElementById('email-reply-to-id').value = '';
                            document.getElementById('email-action-type').value = '';
                            const banner = document.getElementById('email-context-banner');
                            if (banner) banner.style.display = 'none';

                            const reqRadio = document.querySelector('input[name="recipient_type"][value="requester"]');
                            if (reqRadio) { reqRadio.checked = true; toggleRecipientType('requester'); }

                            const t = window.TICKET_INITIAL_DATA;
                            document.getElementById('email-subject').value = '[' + t.ticketNumber + '] ' + t.title;
                            document.getElementById('email-body').value = '';

                            const submitBtn = document.getElementById('btn-submit-email');
                            if (submitBtn) submitBtn.textContent = 'E-Mail senden';
                        }
                        </script>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>

        <!-- Rechte Seitenleiste: Netto-SLA-Monitor, Sub-Tasks, Metadaten, Dateianhänge (Einklappbar, F-023) -->
        <aside class="form-stack">
            <?php if ($ticket->isSlaExempt): ?>
                <details class="card card-collapsible" open>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong>Fristen</strong>
                            <span class="text-muted" style="font-size:0.8rem;">(Fristfrei)</span>
                        </div>
                        <div class="card-summary-right">
                            <span class="badge badge-neutral">Keine Frist vereinbart</span>
                        </div>
                    </summary>
                    <div class="card-collapsible-content">
                        <p class="text-muted" style="margin:0;font-size:0.85rem;">
                            Für diesen Vorgang gelten keine zeitlichen Zusicherungen (SLA). Es werden keine Eskalationswarnungen erzeugt.
                        </p>
                    </div>
                </details>
            <?php elseif (isset($slaMetrics)): ?>
                <details class="card card-collapsible">
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong>Fristen</strong>
                            <span class="text-muted" style="font-size:0.8rem;">(<?= e($slaMetrics->profile !== null ? $slaMetrics->profile->name : ($ticket->slaProfileName ?? 'Standard')) ?>)</span>
                        </div>
                        <div class="card-summary-right">
                            <span class="badge <?= e($slaMetrics->status->badgeClass()) ?>">
                                <?= e($slaMetrics->status->label()) ?> (<?= e($slaMetrics->consumedPercentage) ?>%)
                            </span>
                        </div>
                    </summary>

                    <div class="card-collapsible-content">
                        <div style="margin-bottom:0.8rem;">
                            <div class="flex-between" style="font-size:0.82rem;margin-bottom:0.25rem;">
                                <span>Bearbeitungszeit verbraucht</span>
                                <strong class="text-mono"><?= e($slaMetrics->consumedPercentage) ?>%</strong>
                            </div>
                            <div style="background:var(--border-color);border-radius:999px;height:8px;overflow:hidden;">
                                <div style="width:<?= e(min(100, (int) round($slaMetrics->consumedPercentage))) ?>%;height:100%;background:<?= $slaMetrics->status === \App\Enums\SlaStatus::BREACHED ? 'var(--danger)' : ($slaMetrics->status === \App\Enums\SlaStatus::WARNING ? 'var(--warning)' : 'var(--primary)') ?>;"></div>
                            </div>
                        </div>

                        <dl class="meta-list">
                            <dt>Erste Reaktion bis</dt>
                            <dd class="text-mono">
                                <?= $slaMetrics->firstResponseDueAt !== null ? e(\App\Core\View::formatLocal($slaMetrics->firstResponseDueAt, 'd.m.Y H:i')) : '–' ?>
                            </dd>

                            <dt>Lösung bis</dt>
                            <dd class="text-mono">
                                <strong><?= $slaMetrics->resolutionDueAt !== null ? e(\App\Core\View::formatLocal($slaMetrics->resolutionDueAt, 'd.m.Y H:i')) : '–' ?></strong>
                            </dd>

                            <dt>Verstrichene Zeit</dt>
                            <dd class="text-mono"><?= e($slaMetrics->formattedElapsedBusinessTime()) ?></dd>

                            <dt>Verbleibende Zeit</dt>
                            <dd class="text-mono"><?= e($slaMetrics->formattedRemainingBusinessTime()) ?></dd>

                            <dt>Pausierte Zeit</dt>
                            <dd class="text-mono"><?= e($slaMetrics->formattedTotalPausedTime()) ?> <?= $slaMetrics->isPaused ? '(aktiv)' : '' ?></dd>
                        </dl>

                        <?php if (!empty($slaPauses)): ?>
                            <hr style="border:0;border-top:1px solid var(--border-color);margin:0.8rem 0;">
                            <div style="font-size:0.8rem;">
                                <strong>Pausenzeiten:</strong>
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
                    </div>
                </details>
            <?php endif; ?>

            <?php if (!empty($subtasks)): ?>
                <details class="card card-collapsible">
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong>Teilaufgaben</strong>
                        </div>
                        <div class="card-summary-right">
                            <span class="badge"><?= e(count($subtasks)) ?></span>
                        </div>
                    </summary>
                    <div class="card-collapsible-content">
                        <div class="form-stack" style="gap:0.5rem;">
                            <?php foreach ($subtasks as $subtask): ?>
                                <div class="custom-field-item flex-between" style="align-items:center;">
                                    <div>
                                        <div style="<?= $subtask->isCompleted ? 'text-decoration:line-through;opacity:0.75;' : 'font-weight:600;' ?>">
                                            <?= $subtask->isCompleted ? svg_icon('check-square', ['class' => 'icon text-success']) : svg_icon('square', ['class' => 'icon text-muted']) ?> <?= e($subtask->title) ?>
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
                    </div>
                </details>
            <?php endif; ?>

            <details class="card card-collapsible">
                <summary class="card-header cursor-pointer flex-between">
                    <div class="card-summary-left">
                        <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                        <strong>Klassifizierung</strong>
                    </div>
                    <div class="card-summary-right">
                        <span class="badge <?= e($ticket->priority->badgeClass()) ?>"><?= e($ticket->priority->label()) ?></span>
                    </div>
                </summary>
                <div class="card-collapsible-content">
                    <dl class="meta-list">
                        <dt>Nummer</dt>
                        <dd class="text-mono"><?= e($ticket->ticketNumber) ?></dd>

                        <dt>Typ</dt>
                        <dd><?= e($ticket->type->label()) ?></dd>

                        <dt>Service-Center</dt>
                        <dd>
                            <span class="badge" style="background:#e0f2fe;color:#0369a1;font-weight:600;">
                                <?= e($ticket->serviceCenterName ?? 'IT') ?>
                            </span>
                        </dd>

                        <dt>Kategorie</dt>
                        <dd><?= e($ticket->category) ?></dd>

                        <dt>Auswirkung</dt>
                        <dd><?= e($ticket->impact->label()) ?></dd>

                        <dt>Dringlichkeit</dt>
                        <dd><?= e($ticket->urgency->label()) ?></dd>

                        <dt>Priorität</dt>
                        <dd><span class="badge <?= e($ticket->priority->badgeClass()) ?>"><?= e($ticket->priority->label()) ?></span></dd>

                        <dt>Bearbeiter</dt>
                        <dd><strong><?= e($ticket->assignedAgentName ?? '– Nicht zugewiesen –') ?></strong></dd>

                        <dt>Letzte Aktualisierung</dt>
                        <dd class="text-mono"><?= e(\App\Core\View::formatLocal($ticket->updatedAt, 'd.m.Y H:i:s')) ?></dd>
                    </dl>

                    <?php if ($currentRole->isStaff() && \App\Core\Session::hasPermission('sla.override') && !empty($impacts) && !empty($urgencies)): ?>
                        <hr style="border:0;border-top:1px solid var(--border-color);margin:1rem 0;">
                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/priority" class="form-stack">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="version" value="<?= e($ticket->version) ?>">
                            <h3 style="font-size:0.9rem;margin:0;">Priorität anpassen</h3>

                            <div class="form-group">
                                <label for="override-impact">Auswirkung</label>
                                <select id="override-impact" name="impact" class="form-control">
                                    <?php foreach ($impacts as $imp): ?>
                                        <option value="<?= e($imp->value) ?>" <?= $ticket->impact === $imp ? 'selected' : '' ?>>
                                            <?= e($imp->label()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="override-urgency">Dringlichkeit</label>
                                <select id="override-urgency" name="urgency" class="form-control">
                                    <?php foreach ($urgencies as $urg): ?>
                                        <option value="<?= e($urg->value) ?>" <?= $ticket->urgency === $urg ? 'selected' : '' ?>>
                                            <?= e($urg->label()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="override-reason">Begründung *</label>
                                <input type="text" id="override-reason" name="reason" class="form-control"
                                       placeholder="Grund der Änderung..." required minlength="5">
                            </div>

                            <?php if ($ticket->isSlaExempt): ?>
                                <div class="form-group" style="margin-top:0.5rem;">
                                    <label style="display:inline-flex;align-items:center;gap:0.4rem;font-size:0.85rem;cursor:pointer;">
                                        <input type="checkbox" name="enable_sla" value="1">
                                        <span>Fristen &amp; SLA für dieses Ticket aktivieren</span>
                                    </label>
                                    <small class="text-muted" style="display:block;font-size:0.75rem;">Im Standard bleibt der Vorgang fristfrei. Bei Aktivierung wird das passende SLA-Profil berechnet.</small>
                                </div>
                            <?php endif; ?>

                            <button type="submit" class="btn btn-outline btn-sm btn-block">Speichern</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($currentRole->isStaff()): ?>
                        <hr style="border:0;border-top:1px solid var(--border-color);margin:0.8rem 0;">
                        <div style="font-size:0.82rem;">
                            <div class="flex-between" style="align-items:center;">
                                <span style="font-weight:600;display:inline-flex;align-items:center;gap:0.3rem;">
                                    <?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:13px;height:13px;']) ?> KI-Triage
                                </span>
                                <button type="button" class="btn btn-sm btn-outline" id="btn-ai-triage" onclick="runAiTriage(<?= (int) $ticket->id ?>)" style="padding:2px 7px;font-size:0.75rem;">
                                    Vorschlag anfordern
                                </button>
                            </div>
                            <div id="ai-triage-result" style="display:none;margin-top:0.5rem;background:var(--bg-subtle, #f8fafc);padding:0.6rem;border-radius:4px;border:1px solid var(--border-color, #e2e8f0);">
                                <div id="ai-triage-badge-line" style="margin-bottom:0.35rem;"></div>
                                <div id="ai-triage-reasoning" class="text-muted" style="font-size:0.76rem;margin-bottom:0.5rem;line-height:1.4;"></div>
                                <div style="display:flex;gap:0.35rem;">
                                    <button type="button" class="btn btn-sm btn-primary" id="btn-apply-ai-triage" onclick="applyAiTriage(<?= (int) $ticket->id ?>, <?= (int) $ticket->version ?>)" style="padding:2px 8px;font-size:0.75rem;">Übernehmen</button>
                                    <button type="button" class="btn btn-sm btn-outline" onclick="document.getElementById('ai-triage-result').style.display='none'" style="padding:2px 8px;font-size:0.75rem;">Verwerfen</button>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </details>

            <!-- Großstörungen & Wartungsfenster (F-009) -->
            <?php
            $linkedBroadcasts = $linkedBroadcasts ?? [];
            $activeBroadcasts = $activeBroadcasts ?? [];
            ?>
            <details class="card card-collapsible">
                <summary class="card-header cursor-pointer flex-between">
                    <div class="card-summary-left">
                        <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                        <strong>Großstörungen &amp; Wartung</strong>
                    </div>
                    <div class="card-summary-right">
                        <?php if ($linkedBroadcasts !== []): ?>
                            <span class="badge badge-warning"><?= e(count($linkedBroadcasts)) ?> verknüpft</span>
                        <?php endif; ?>
                    </div>
                </summary>

                <div class="card-collapsible-content">
                    <?php if ($linkedBroadcasts !== []): ?>
                        <div class="form-stack mb-md">
                            <?php foreach ($linkedBroadcasts as $lbc): ?>
                                <div style="background:var(--bg-subtle, #f8fafc);border:1px solid var(--border-color, #e2e8f0);padding:0.75rem;border-radius:6px;">
                                    <div style="display:flex;align-items:center;gap:0.4rem;margin-bottom:0.25rem;">
                                        <span class="badge <?= e($lbc->severity->badgeClass()) ?>"><?= e($lbc->severity->label()) ?></span>
                                        <span class="badge <?= e($lbc->status->badgeClass()) ?>"><?= e($lbc->status->label()) ?></span>
                                        <?php if ($lbc->pauseSla): ?>
                                            <span class="badge badge-info" title="Frist pausiert">Frist pausiert</span>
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
                        <p class="text-muted" style="font-size:0.85rem;margin:0 0 0.75rem;">Keine aktiven Großstörungen verknüpft.</p>
                    <?php endif; ?>

                    <?php if ($currentRole->isStaff() && $activeBroadcasts !== []): ?>
                        <form method="post" action="/admin/services/broadcast/placeholder/link-ticket" class="form-stack"
                              onsubmit="this.action = '/admin/services/broadcast/' + this.broadcast_select.value + '/link-ticket'; return true;">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="ticket_id" value="<?= e($ticket->id) ?>">
                            <input type="hidden" name="redirect_to" value="/tickets/<?= e($ticket->id) ?>">

                            <div class="form-group" style="margin-bottom:0.5rem;">
                                <label for="broadcast_select" style="font-size:0.82rem;font-weight:600;">Störung verknüpfen:</label>
                                <select id="broadcast_select" name="broadcast_select" class="form-control form-control-sm" required>
                                    <option value="">– Bitte wählen –</option>
                                    <?php foreach ($activeBroadcasts as $abc): ?>
                                        <option value="<?= e($abc->id) ?>"><?= e($abc->title) ?> (<?= e($abc->severity->label()) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-outline btn-sm btn-block">Verknüpfen</button>
                        </form>
                    <?php endif; ?>
                </div>
            </details>

            <?php if (is_module_enabled(\App\Enums\SystemModule::PROBLEM_MANAGEMENT)): ?>
                <!-- Problem Management & Ursachenanalyse (F-031) -->
                <details class="card card-collapsible" <?= ($linkedProblem ?? null) !== null ? 'open' : '' ?>>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong>Problem Management (RCA)</strong>
                        </div>
                        <div class="card-summary-right">
                            <?php if (($linkedProblem ?? null) !== null): ?>
                                <span class="badge <?= e($linkedProblem->status->badgeClass()) ?>"><?= e($linkedProblem->problemNumber) ?></span>
                            <?php else: ?>
                                <span class="badge badge-neutral" style="font-size:0.75rem;">Kein Problem</span>
                            <?php endif; ?>
                        </div>
                    </summary>

                    <div class="card-collapsible-content">
                        <?php if (($linkedProblem ?? null) !== null): ?>
                            <div style="font-size:0.85rem;margin-bottom:0.6rem;">
                                <strong><a href="/problems/<?= e($linkedProblem->id) ?>" class="text-primary"><?= e($linkedProblem->problemNumber) ?></a></strong>: <?= e($linkedProblem->title) ?>
                            </div>
                            <div style="display:flex;gap:0.4rem;align-items:center;margin-bottom:0.6rem;">
                                <span class="badge <?= e($linkedProblem->status->badgeClass()) ?>"><?= e($linkedProblem->status->label()) ?></span>
                                <span class="badge <?= e($linkedProblem->priority->badgeClass()) ?>"><?= e($linkedProblem->priority->label()) ?></span>
                            </div>
                            <?php if (!empty($linkedProblem->workaround)): ?>
                                <div style="background:var(--bg-body);padding:0.5rem;border-radius:var(--radius);font-size:0.8rem;margin-bottom:0.6rem;border-left:3px solid var(--warning);">
                                    <strong>Workaround:</strong>
                                    <div style="white-space:pre-wrap;margin-top:0.25rem;"><?= e($linkedProblem->workaround) ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if ($currentRole->isStaff() && \App\Core\Session::hasPermission('problem.link_incident')): ?>
                                <form method="post" action="/tickets/<?= e($ticket->id) ?>/unlink-problem" data-confirm="Verknüpfung zu diesem Problem wirklich aufheben?" data-confirm-title="Problem-Verknüpfung trennen">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="problem_id" value="<?= e($linkedProblem->id) ?>">
                                    <button type="submit" class="btn btn-outline btn-xs text-danger" style="width:100%;">
                                        <?= svg_icon('x') ?> Verknüpfung trennen
                                    </button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="text-muted" style="font-size:0.82rem;margin:0 0 0.6rem 0;">
                                Dieser Vorgang ist keinem Problem-Ticket zur Ursachenanalyse zugeordnet.
                            </p>
                            <?php if ($currentRole->isStaff() && (\App\Core\Session::hasPermission('problem.create') || \App\Core\Session::hasPermission('problem.link_incident'))): ?>
                                <div style="display:flex;flex-direction:column;gap:0.4rem;">
                                    <?php if (\App\Core\Session::hasPermission('problem.create')): ?>
                                        <a href="/problems/create?incident_id=<?= e($ticket->id) ?>" class="btn btn-outline btn-xs" style="text-align:center;display:flex;align-items:center;justify-content:center;gap:0.3rem;">
                                            <?= svg_icon('plus') ?> Problem aus Incident erstellen
                                        </a>
                                    <?php endif; ?>
                                    <?php if (\App\Core\Session::hasPermission('problem.link_incident')): ?>
                                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/link-problem" style="display:flex;gap:0.3rem;margin-top:0.2rem;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="text" name="problem_number" placeholder="PRB#... oder ID" class="form-control form-control-sm" style="font-size:0.75rem;padding:0.2rem 0.4rem;" required>
                                            <button type="submit" class="btn btn-secondary btn-xs" title="Verknüpfen">
                                                <?= svg_icon('check') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endif; ?>

            <?php if (is_module_enabled(\App\Enums\SystemModule::MAJOR_INCIDENTS)): ?>
                <!-- Major Incident Management (F-033) -->
                <details class="card card-collapsible" <?= ($majorIncident ?? null) !== null ? 'open' : '' ?>>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong>Major Incident (MIM)</strong>
                        </div>
                        <div class="card-summary-right">
                            <?php if (($majorIncident ?? null) !== null): ?>
                                <span class="badge <?= e($majorIncident->currentStatus->badgeClass()) ?>"><?= e($majorIncident->currentStatus->label()) ?></span>
                            <?php else: ?>
                                <span class="badge badge-neutral" style="font-size:0.75rem;">Keine Großstörung</span>
                            <?php endif; ?>
                        </div>
                    </summary>

                    <div class="card-collapsible-content">
                        <?php if (($majorIncident ?? null) !== null): ?>
                            <div style="font-size:0.85rem;margin-bottom:0.6rem;">
                                <strong>Auswirkung:</strong>
                                <div style="white-space:pre-wrap;margin-top:0.25rem;"><?= e($majorIncident->businessImpact) ?></div>
                            </div>
                            <div style="font-size:0.82rem;color:var(--text-muted);margin-bottom:0.6rem;">
                                Leitung: <strong><?= e($majorIncident->commanderName ?? 'User #' . $majorIncident->commanderUserId) ?></strong><br>
                                Beginn: <?= e(\App\Core\View::formatLocal($majorIncident->startedAt, 'd.m.Y H:i')) ?> Uhr
                            </div>
                            <div style="display:flex;gap:0.4rem;flex-direction:column;">
                                <a href="/major-incidents/<?= e($majorIncident->id) ?>/war-room" class="btn btn-danger btn-xs" style="text-align:center;display:flex;align-items:center;justify-content:center;gap:0.3rem;">
                                    <?= svg_icon('zap') ?> Zum Live-War-Room
                                </a>
                                <a href="/major-incidents/<?= e($majorIncident->id) ?>/pir" class="btn btn-outline btn-xs" style="text-align:center;display:flex;align-items:center;justify-content:center;gap:0.3rem;">
                                    <?= svg_icon('file-text') ?> Post-Incident Review (PIR)
                                </a>
                            </div>
                        <?php else: ?>
                            <p class="text-muted" style="font-size:0.82rem;margin:0 0 0.6rem 0;">
                                Dieser Vorgang ist nicht als Major Incident deklariert.
                            </p>
                            <?php if ($currentRole->isStaff() && \App\Core\Session::hasPermission('major_incident.declare')): ?>
                                <button type="button" class="btn btn-danger btn-xs btn-block" onclick="document.getElementById('declare-major-form').style.display = document.getElementById('declare-major-form').style.display === 'none' ? 'block' : 'none';" style="display:flex;align-items:center;justify-content:center;gap:0.3rem;">
                                    <?= svg_icon('zap') ?> Als Major Incident ausrufen
                                </button>
                                <form id="declare-major-form" method="post" action="/tickets/<?= e($ticket->id) ?>/declare-major" style="display:none;margin-top:0.6rem;background:var(--bg-body);padding:0.6rem;border-radius:var(--radius);border:1px solid var(--danger);">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <div class="form-group mb-sm">
                                        <label style="font-size:0.75rem;font-weight:600;">Fachliche Auswirkung (Business Impact) *</label>
                                        <textarea name="business_impact" rows="2" class="form-control form-control-sm" style="font-size:0.78rem;" placeholder="z. B. ERP-Ausfall, 500 Mitarbeiter arbeitsunfähig" required></textarea>
                                    </div>
                                    <div class="form-group mb-sm">
                                        <label style="font-size:0.75rem;font-weight:600;">Konferenz-Link (Bridge URL)</label>
                                        <input type="url" name="bridge_url" class="form-control form-control-sm" style="font-size:0.78rem;" placeholder="https://teams.microsoft.com/...">
                                    </div>
                                    <div class="form-group mb-sm">
                                        <label style="font-size:0.75rem;font-weight:600;">Stakeholder-Takt (Minuten)</label>
                                        <select name="broadcast_interval_minutes" class="form-control form-control-sm" style="font-size:0.78rem;">
                                            <option value="15">Alle 15 Minuten</option>
                                            <option value="30" selected>Alle 30 Minuten</option>
                                            <option value="60">Alle 60 Minuten</option>
                                        </select>
                                    </div>
                                    <div style="display:flex;flex-direction:column;gap:0.3rem;margin-bottom:0.6rem;font-size:0.75rem;">
                                        <label style="display:flex;align-items:center;gap:0.3rem;">
                                            <input type="checkbox" name="sync_status_page" value="1" checked> Status-Page Banner schalten
                                        </label>
                                        <label style="display:flex;align-items:center;gap:0.3rem;">
                                            <input type="checkbox" name="broadcast_webhook" value="1" checked> Krisen-Webhook senden
                                        </label>
                                    </div>
                                    <button type="submit" class="btn btn-danger btn-xs btn-block" data-confirm="Soll dieser Incident wirklich zur P1-Großstörung hochgestuft und der War-Room eröffnet werden?" data-confirm-title="Krisen-Workflow starten" data-confirm-btn="War-Room eröffnen">
                                        Krisen-Workflow starten
                                    </button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endif; ?>

            <!-- Sichere Dateianhänge (Außerhalb von public/ mit nosniff-Download) -->
            <details class="card card-collapsible">
                <summary class="card-header cursor-pointer flex-between">
                    <div class="card-summary-left">
                        <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                        <strong>Dateianhänge</strong>
                    </div>
                    <div class="card-summary-right">
                        <span class="badge"><?= e(count($attachments)) ?></span>
                    </div>
                </summary>

                <div class="card-collapsible-content">
                    <?php if ($attachments === []): ?>
                        <p class="text-muted" style="font-size:0.85rem;margin:0;">Keine Dateianhänge vorhanden.</p>
                    <?php else: ?>
                        <ul class="attachment-list">
                            <?php foreach ($attachments as $att): ?>
                                <li class="attachment-item">
                                    <div>
                                        <a href="/tickets/<?= e($ticket->id) ?>/attachments/<?= e($att->id) ?>" class="attachment-link">
                                            <?= svg_icon('paperclip') ?> <?= e($att->originalFilename) ?>
                                        </a>
                                        <?php if ($att->isInternal): ?>
                                            <span class="badge badge-internal">Intern</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-muted" style="font-size:0.75rem;">
                                        <?= e($att->formattedSize()) ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </details>
        </aside>
    </div>

    <!-- Fixe Aktions-Fußzeile (Sticky Action Bar - F-023 & F-032 1-Klick-Makros) -->
    <?php
    $canChangeStatus = !$currentRole->isReadOnly() && $allowedNextStatuses !== [];
    $canAssign = $currentRole->isStaff() && \App\Core\Session::hasPermission('ticket.assign');
    $canTransferSc = $currentRole->isStaff() && \App\Core\Session::hasPermission('ticket.transfer_center') && !empty($serviceCenters);
    $canExecuteMacro = $currentRole->isStaff() && $isCannedMacrosModuleEnabled && \App\Core\Session::hasPermission('macro.use') && !empty($availableMacros);
    $currentUserId = (int) (\App\Core\Session::get('user_id') ?? (\App\Core\Session::get('user')['id'] ?? 0));
    ?>
    <?php if ($canChangeStatus || $canAssign || $canTransferSc || $canExecuteMacro): ?>
        <div class="ticket-sticky-footer-wrap" id="ticket-action-bar-wrap">
            <!-- Ausklappbarer Drawer für erweiterte Eingaben (Lösungstext, Begründung, Service-Center) -->
            <div class="ticket-sticky-footer-drawer" id="ticket-action-drawer">
                <?php if ($canChangeStatus): ?>
                    <div id="drawer-panel-status" style="display:none;">
                        <div class="flex-between mb-sm" style="align-items:center;">
                            <h4 style="margin:0;font-size:0.95rem;display:flex;align-items:center;gap:0.4rem;">
                                <?= svg_icon('edit') ?> Status-Details &amp; Begründung
                            </h4>
                            <button type="button" class="btn btn-outline btn-sm" id="btn-close-status-drawer" title="Schließen">&times; Schließen</button>
                        </div>

                        <div class="form-group" id="resolution-summary-group" style="margin-bottom:0.75rem;">
                            <label for="resolution_summary" style="font-weight:600;font-size:0.85rem;">
                                Lösungstext <span id="resolution-required-asterisk" class="text-danger" style="display:none;">*</span>
                            </label>
                            <textarea form="form-sticky-status" id="resolution_summary" name="resolution_summary" rows="2" class="form-control"
                                      placeholder="Beschreibung der Lösung..."><?= e($ticket->resolutionSummary ?? '') ?></textarea>
                            <?php if ($currentRole->isStaff() && !empty($ticket->resolutionSummary)): ?>
                                <div style="margin-top:0.35rem;">
                                    <button type="button" class="btn btn-sm btn-outline" id="btn-ai-kb-draft" onclick="runAiKbDraft(<?= (int) $ticket->id ?>)" style="padding:2px 8px;font-size:0.75rem;display:inline-flex;align-items:center;gap:0.3rem;">
                                        <?= svg_icon('book-open', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> Wissensartikel entwerfen
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="form-group" style="margin-bottom:0.75rem;">
                            <label for="status_comment" style="font-weight:600;font-size:0.85rem;">
                                Kommentar / Rückfrage <span id="comment-required-asterisk" class="text-danger" style="display:none;">*</span>
                            </label>
                            <textarea form="form-sticky-status" id="status_comment" name="comment" rows="2" class="form-control"
                                      placeholder="Optionale Begründung oder Nachricht an den Melder..."></textarea>
                        </div>

                        <?php if ($currentRole->isStaff()): ?>
                            <div class="form-group" style="margin-bottom:0.75rem;">
                                <label style="font-weight:normal;display:flex;align-items:center;gap:0.4rem;font-size:0.85rem;">
                                    <input form="form-sticky-status" type="checkbox" name="is_internal_comment" value="1">
                                    Kommentar als interne Notiz speichern
                                </label>
                            </div>
                        <?php endif; ?>

                        <div style="display:flex;justify-content:flex-end;gap:0.5rem;">
                            <button type="button" class="btn btn-outline btn-sm" id="btn-cancel-status-drawer">Abbrechen</button>
                            <button type="submit" form="form-sticky-status" class="btn btn-primary btn-sm">Status jetzt ändern</button>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($canTransferSc): ?>
                    <div id="drawer-panel-transfer" style="display:none;">
                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/transfer-center" id="form-sticky-transfer" class="form-stack">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="version" value="<?= e($ticket->version) ?>">

                            <div class="flex-between mb-sm" style="align-items:center;">
                                <h4 style="margin:0;font-size:0.95rem;display:flex;align-items:center;gap:0.4rem;">
                                    <?= svg_icon('corner-up-right') ?> Ticket an anderes Service-Center übergeben
                                </h4>
                                <button type="button" class="btn btn-outline btn-sm" id="btn-close-transfer-drawer" title="Schließen">&times; Schließen</button>
                            </div>

                            <div style="display:grid;grid-template-columns:1fr 2fr;gap:1rem;align-items:start;">
                                <div class="form-group" style="margin:0;">
                                    <label for="target_service_center_id" style="font-weight:600;font-size:0.85rem;">Neues Service-Center *</label>
                                    <select id="target_service_center_id" name="target_service_center_id" class="form-control" data-searchable="true" required>
                                        <option value="">– Bitte wählen –</option>
                                        <?php foreach ($serviceCenters as $sc): ?>
                                            <?php if ($sc->id !== $ticket->serviceCenterId): ?>
                                                <option value="<?= e($sc->id) ?>">
                                                    <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)<?= $sc->isConfidential ? ' (Vertraulich)' : '' ?>
                                                </option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group" style="margin:0;">
                                    <label for="transfer_reason" style="font-weight:600;font-size:0.85rem;">Begründung *</label>
                                    <textarea id="transfer_reason" name="transfer_reason" rows="2" class="form-control" required minlength="5"
                                              placeholder="Grund für die Übergabe an das andere Service-Center..."></textarea>
                                </div>
                            </div>

                            <div style="display:flex;justify-content:flex-end;gap:0.5rem;margin-top:0.75rem;">
                                <button type="button" class="btn btn-outline btn-sm" id="btn-cancel-transfer-drawer">Abbrechen</button>
                                <button type="submit" class="btn btn-warning btn-sm" data-confirm="Ticket wirklich an das gewählte Service-Center übergeben?" data-confirm-title="Service-Center-Transfer" data-confirm-type="warning" data-confirm-btn="Übergeben">
                                    Übergeben
                                </button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Haupt-Aktionsleiste: Immer sichtbar am Bildschirmrand (2-zeiliges festes Raster für konsistente Ergonomie) -->
            <div class="ticket-sticky-footer">
                <?php if ($canChangeStatus || $canTransferSc): ?>
                    <!-- Zeile 1: Ticket-Lebenszyklus (Status & Service-Center) -->
                    <div class="ticket-sticky-row">
                        <?php if ($canChangeStatus): ?>
                            <form method="post" action="/tickets/<?= e($ticket->id) ?>/status" id="form-sticky-status" class="ticket-sticky-actions-group" data-collision-watch="true">
                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                <input type="hidden" name="version" value="<?= e($ticket->version) ?>">

                                <div class="ticket-sticky-label ticket-sticky-label-primary">
                                    <?= svg_icon('rotate-ccw') ?> Status:
                                </div>

                                <select id="next-status" name="status" class="form-control form-control-sm" required style="width:auto;min-width:170px;">
                                    <?php foreach ($allowedNextStatuses as $nextStatus): ?>
                                        <option value="<?= e($nextStatus->value) ?>"
                                                data-requires-resolution="<?= $nextStatus->requiresResolutionSummary() ? '1' : '0' ?>"
                                                data-requires-comment="<?= $nextStatus->pausesSla() || ($ticket->status === TicketStatus::RESOLVED && $nextStatus === TicketStatus::IN_PROGRESS) ? '1' : '0' ?>">
                                            &rarr; <?= e($nextStatus->label()) ?>
                                            <?= $nextStatus->pausesSla() ? ' (pausiert)' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <button type="button" id="btn-toggle-status-details" class="btn btn-outline btn-sm" title="Lösungstext oder Kommentar ergänzen">
                                    <?= svg_icon('edit') ?> Details ▾
                                </button>

                                <button type="submit" class="btn btn-primary btn-sm">
                                    Status ändern
                                </button>
                            </form>
                        <?php endif; ?>

                        <?php if ($canTransferSc): ?>
                            <?php if ($canChangeStatus): ?>
                                <div class="ticket-sticky-divider"></div>
                            <?php endif; ?>
                            <button type="button" class="btn btn-outline btn-sm" id="btn-toggle-transfer-sc" title="Ticket an ein anderes Service-Center übergeben">
                                <?= svg_icon('corner-up-right') ?> Center wechseln ▾
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($canAssign || $canExecuteMacro): ?>
                    <!-- Zeile 2: Zuständigkeit & Schnellaktionen (Bearbeiter & Makros) -->
                    <div class="ticket-sticky-row">
                        <?php if ($canAssign): ?>
                            <form method="post" action="/tickets/<?= e($ticket->id) ?>/assign" id="form-sticky-assign" class="ticket-sticky-actions-group">
                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                <input type="hidden" name="version" value="<?= e($ticket->version) ?>">

                                <div class="ticket-sticky-label ticket-sticky-label-primary">
                                    <?= svg_icon('user') ?> Zuweisung:
                                </div>

                                <select id="assigned_agent_id" name="assigned_agent_id" class="form-control form-control-sm" data-searchable="true" style="width:auto;min-width:170px;">
                                    <option value="">– Nicht zugewiesen –</option>
                                    <?php foreach ($assignableStaff as $staffUser): ?>
                                        <option value="<?= e($staffUser->id) ?>" <?= $ticket->assignedAgentId === $staffUser->id ? 'selected' : '' ?>>
                                            <?= e($staffUser->fullName()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <button type="submit" class="btn btn-outline btn-sm">Zuweisen</button>

                                <?php if ($ticket->assignedAgentId !== $currentUserId && $currentUserId > 0): ?>
                                    <button type="button" id="btn-assign-to-me" class="btn btn-outline btn-sm" title="Mir selbst zuweisen" data-user-id="<?= e($currentUserId) ?>">
                                        <?= svg_icon('check') ?> Mir zuweisen
                                    </button>
                                <?php endif; ?>
                            </form>
                        <?php endif; ?>

                        <?php if ($canExecuteMacro): ?>
                            <?php if ($canAssign): ?>
                                <div class="ticket-sticky-divider"></div>
                            <?php endif; ?>
                            <form method="post" action="/tickets/<?= e($ticket->id) ?>/apply-macro" id="form-sticky-macro" class="ticket-sticky-actions-group" data-confirm="Gewähltes Makro jetzt für dieses Ticket ausführen?" data-confirm-title="Makro ausführen" data-confirm-type="primary" data-confirm-btn="Ausführen">
                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                <div class="ticket-sticky-label" title="1-Klick-Aktions-Makro ausführen (F-032)">
                                    <?= svg_icon('zap') ?> Makro:
                                </div>
                                <select name="macro_id" id="sticky-macro-select" class="form-control form-control-sm" data-searchable="true" required style="width:auto;min-width:170px;">
                                    <option value="">– Makro wählen –</option>
                                    <?php foreach ($availableMacros as $macroItem): ?>
                                        <option value="<?= e($macroItem->id) ?>" title="<?= e($macroItem->description ?? '') ?>">
                                            <?= e($macroItem->name) ?> (<?= count($macroItem->actions) ?> Schritte)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-outline btn-sm">
                                    Makro ausführen
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- F-028: Modal für Wissensartikel-Entwurf (KB) -->
<div id="dialog-ai-kb-draft" class="dialog-backdrop" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);z-index:9999;align-items:center;justify-content:center;">
    <div class="card" style="max-width:700px;width:90%;max-height:90vh;overflow-y:auto;background:var(--bg-surface,#fff);box-shadow:0 10px 25px rgba(0,0,0,0.2);">
        <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);padding:0.85rem 1.25rem;">
            <div style="display:flex;align-items:center;gap:0.4rem;">
                <span class="text-primary"><?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:16px;height:16px;']) ?></span>
                <strong style="font-size:1rem;">Wissensdatenbank-Artikelentwurf (KI)</strong>
            </div>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeAiKbModal()">&times;</button>
        </div>
        <form method="post" action="/kb" style="padding:1.25rem;">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <input type="hidden" name="is_public" value="0">

            <div class="alert alert-info" style="font-size:0.82rem;padding:0.5rem 0.75rem;margin-bottom:1rem;">
                <strong>Leitplanke 1 &amp; 2:</strong> Dieser Artikel wurde aus dem Ticketverlauf generiert und enthält maskierte personenbezogene Daten. Er wird als <strong>nicht-öffentlicher Entwurf</strong> gespeichert und bedarf der redaktionellen Freigabe.
            </div>

            <div class="form-group mb-md">
                <label for="kb-draft-title" style="font-weight:600;font-size:0.85rem;">Titel des Artikels *</label>
                <input type="text" id="kb-draft-title" name="title" class="form-control" required>
            </div>

            <div class="form-group mb-md">
                <label for="kb-draft-category" style="font-weight:600;font-size:0.85rem;">Kategorie *</label>
                <input type="text" id="kb-draft-category" name="category" class="form-control" value="Allgemein" required>
            </div>

            <div class="form-group mb-md">
                <label for="kb-draft-content" style="font-weight:600;font-size:0.85rem;">Inhalt (Markdown) *</label>
                <textarea id="kb-draft-content" name="content" rows="10" class="form-control font-mono" style="font-family:monospace;font-size:0.85rem;" required></textarea>
            </div>

            <div style="display:flex;justify-content:flex-end;gap:0.5rem;">
                <button type="button" class="btn btn-outline btn-sm" onclick="closeAiKbModal()">Abbrechen</button>
                <button type="submit" class="btn btn-primary btn-sm">Als Entwurf in Wissensdatenbank speichern</button>
            </div>
        </form>
    </div>
</div>

<script src="/assets/js/ticket-ai-assistant.js"></script>
<?php if ($currentRole->isStaff() && $isCannedMacrosModuleEnabled && !empty($cannedResponses)): ?>
<script>
(function () {
    const cannedResponsesData = <?= json_encode($cannedResponses, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    window.insertCannedResponseIntoField = function (selectEl, targetTextareaId) {
        const selectedId = parseInt(selectEl.value || '0', 10);
        selectEl.value = '';
        if (!selectedId) return;

        const item = cannedResponsesData.find(function (cr) { return parseInt(cr.id, 10) === selectedId; });
        if (!item) return;

        const textarea = document.getElementById(targetTextareaId);
        if (!textarea) return;

        const textToInsert = String(item.interpolated_content || item.content || '');
        const start = typeof textarea.selectionStart === 'number' ? textarea.selectionStart : textarea.value.length;
        const end = typeof textarea.selectionEnd === 'number' ? textarea.selectionEnd : textarea.value.length;
        const before = textarea.value.substring(0, start);
        const after = textarea.value.substring(end);
        const prefix = (before.length > 0 && !before.endsWith('\n') && !before.endsWith(' ')) ? '\n\n' : '';
        textarea.value = before + prefix + textToInsert + after;
        textarea.focus();
        const cursor = (before + prefix + textToInsert).length;
        textarea.setSelectionRange(cursor, cursor);
    };

    function attachSlashCommandAutocomplete(textareaId) {
        const textarea = document.getElementById(textareaId);
        if (!textarea || !textarea.parentElement) return;

        const popup = document.createElement('div');
        popup.className = 'card';
        popup.style.cssText = 'display:none;position:absolute;left:0;right:0;bottom:100%;margin-bottom:4px;max-height:220px;overflow-y:auto;z-index:1000;padding:0.25rem;box-shadow:0 8px 20px rgba(0,0,0,0.15);border:1px solid var(--border-color,#cbd5e1);background:var(--bg-surface,#fff);';
        textarea.parentElement.appendChild(popup);

        textarea.addEventListener('input', function () {
            const cursorPos = textarea.selectionStart || 0;
            const textBeforeCursor = textarea.value.substring(0, cursorPos);
            const match = textBeforeCursor.match(/(?:^|\s)\/([a-zA-Z0-9_-]*)$/);

            if (!match) {
                popup.style.display = 'none';
                return;
            }

            const query = (match[1] || '').toLowerCase();
            const matches = cannedResponsesData.filter(function (cr) {
                return String(cr.shortcut || '').toLowerCase().indexOf(query) !== -1 ||
                       String(cr.title || '').toLowerCase().indexOf(query) !== -1;
            }).slice(0, 8);

            if (matches.length === 0) {
                popup.style.display = 'none';
                return;
            }

            popup.innerHTML = '';
            matches.forEach(function (cr) {
                const row = document.createElement('button');
                row.type = 'button';
                row.style.cssText = 'display:flex;justify-content:space-between;align-items:center;width:100%;text-align:left;padding:0.4rem 0.6rem;border:none;background:transparent;cursor:pointer;font-size:0.82rem;border-radius:4px;';
                row.onmouseenter = function () { row.style.background = 'var(--bg-subtle,#f1f5f9)'; };
                row.onmouseleave = function () { row.style.background = 'transparent'; };

                const leftSpan = document.createElement('span');
                const normalizedShortcut = String(cr.shortcut || '').replace(/^\/+/, '');
                leftSpan.innerHTML = (normalizedShortcut ? '<strong>/' + normalizedShortcut.replace(/</g, '&lt;') + '</strong> &ndash; ' : '') + String(cr.title || '').replace(/</g, '&lt;');
                const rightSpan = document.createElement('span');
                rightSpan.className = 'badge badge-neutral';
                rightSpan.style.fontSize = '0.7rem';
                rightSpan.textContent = String(cr.category || 'Allgemein');

                row.appendChild(leftSpan);
                row.appendChild(rightSpan);

                row.addEventListener('mousedown', function (ev) {
                    ev.preventDefault();
                    const slashIndex = textBeforeCursor.lastIndexOf('/' + match[1]);
                    const beforeSlash = textarea.value.substring(0, slashIndex);
                    const afterCursor = textarea.value.substring(cursorPos);
                    const replacement = String(cr.interpolated_content || cr.content || '');
                    textarea.value = beforeSlash + replacement + afterCursor;
                    popup.style.display = 'none';
                    textarea.focus();
                    const newPos = (beforeSlash + replacement).length;
                    textarea.setSelectionRange(newPos, newPos);
                });

                popup.appendChild(row);
            });

            popup.style.display = 'block';
        });

        textarea.addEventListener('blur', function () {
            setTimeout(function () { popup.style.display = 'none'; }, 150);
        });
    }

    attachSlashCommandAutocomplete('comment-body');
    attachSlashCommandAutocomplete('email-body');
})();
</script>
<?php endif; ?>

<script>
(function() {
    function enableScreenshotPaste(textareaId, fileInputId, previewContainerId) {
        const textarea = document.getElementById(textareaId);
        const fileInput = document.getElementById(fileInputId);
        const previewContainer = document.getElementById(previewContainerId);
        if (!textarea || !fileInput) return;

        function renderPreview(file) {
            if (!previewContainer) return;
            if (!file || !file.type.startsWith('image/')) {
                previewContainer.style.display = 'none';
                previewContainer.innerHTML = '';
                return;
            }

            const reader = new FileReader();
            reader.onload = function(e) {
                const sizeKb = Math.round(file.size / 1024);
                previewContainer.style.display = 'flex';
                previewContainer.style.cssText = 'display:flex;align-items:center;gap:0.75rem;padding:0.5rem 0.75rem;margin-top:0.5rem;background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#cbd5e1);border-radius:6px;';
                previewContainer.innerHTML = `
                    <img src="${e.target.result}" alt="Vorschau" style="max-height:50px;max-width:80px;border-radius:4px;border:1px solid var(--border-color);object-fit:cover;">
                    <div style="flex:1;min-width:0;font-size:0.82rem;">
                        <div style="font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${file.name}</div>
                        <div style="color:var(--text-muted);font-size:0.75rem;">${sizeKb} KB (aus Zwischenablage eingefügt)</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline" style="color:var(--danger);border-color:var(--danger);font-size:0.75rem;padding:2px 8px;" title="Screenshot entfernen">
                        &times; Entfernen
                    </button>
                `;

                previewContainer.querySelector('button').addEventListener('click', function() {
                    fileInput.value = '';
                    previewContainer.style.display = 'none';
                    previewContainer.innerHTML = '';
                });
            };
            reader.readAsDataURL(file);
        }

        textarea.addEventListener('paste', function(e) {
            const clipboardData = e.clipboardData || window.clipboardData;
            if (!clipboardData || !clipboardData.items) return;

            for (let i = 0; i < clipboardData.items.length; i++) {
                const item = clipboardData.items[i];
                if (item.type.indexOf('image') !== -1) {
                    const blob = item.getAsFile();
                    if (!blob) continue;

                    const now = new Date();
                    const pad = (n) => String(n).padStart(2, '0');
                    const stamp = `${now.getFullYear()}-${pad(now.getMonth()+1)}-${pad(now.getDate())}_${pad(now.getHours())}-${pad(now.getMinutes())}-${pad(now.getSeconds())}`;
                    const ext = blob.type.split('/')[1] || 'png';
                    const filename = `screenshot_${stamp}.${ext}`;

                    const file = new File([blob], filename, { type: blob.type || 'image/png' });
                    try {
                        const dt = new DataTransfer();
                        dt.items.add(file);
                        fileInput.files = dt.files;
                    } catch (err) {}

                    renderPreview(file);
                    break;
                }
            }
        });

        fileInput.addEventListener('change', function() {
            if (fileInput.files && fileInput.files[0]) {
                renderPreview(fileInput.files[0]);
            } else {
                renderPreview(null);
            }
        });
    }

    enableScreenshotPaste('comment-body', 'comment-attachment', 'comment-screenshot-preview');
    enableScreenshotPaste('email-body', 'email-attachment', 'email-screenshot-preview');
})();
</script>
