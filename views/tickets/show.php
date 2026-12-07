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
 * @var array{allowed: bool, summary: bool, reply: bool, triage: bool, kb_draft: bool} $aiAvailability
 */

$serviceCenters      = $serviceCenters ?? [];
$aiAvailability      = $aiAvailability ?? [
    'allowed'  => false,
    'summary'  => false,
    'reply'    => false,
    'triage'   => false,
    'kb_draft' => false,
];
$canUseAiSummary = $currentRole->isStaff() && !empty($aiAvailability['summary']);
$canUseAiReply   = $currentRole->isStaff() && !empty($aiAvailability['reply']);
$canUseAiTriage  = $currentRole->isStaff() && !empty($aiAvailability['triage']);
$canUseAiKbDraft = $currentRole->isStaff() && !empty($aiAvailability['kb_draft']);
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
$initialInboundEmail  = $initialInboundEmail ?? null;
$threadEmails         = $threadEmails ?? [];
$emailsByCommentId    = $emailsByCommentId ?? [];
$cannedResponses      = $cannedResponses ?? [];
$availableMacros      = $availableMacros ?? [];
$decidableApprovalIds = $decidableApprovalIds ?? [];
$isCannedMacrosModuleEnabled = is_module_enabled(\App\Enums\SystemModule::CANNED_RESPONSES_MACROS);
$cannedResponsesJson = ($currentRole->isStaff() && $isCannedMacrosModuleEnabled && !empty($cannedResponses))
    ? json_encode($cannedResponses, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)
    : null;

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
     data-ticket-version="<?= e($ticket->version) ?>"
     <?= $cannedResponsesJson !== null ? 'data-canned-responses="' . e($cannedResponsesJson) . '"' : '' ?>>

    <div id="collision-banner" class="alert alert-warning mb-lg" style="display:none;" role="status" aria-live="polite">
        <strong><?= _e('tickets.show.collision_notice_prefix') ?></strong>
        <span id="collision-banner-text"></span>
    </div>

    <div id="outdated-banner" class="alert alert-error mb-lg" style="display:none;" role="alert">
        <strong><?= _e('tickets.show.outdated_conflict_prefix') ?></strong>
        <?= _e('tickets.show.outdated_conflict_text') ?>
        <a href="/tickets/<?= e($ticket->id) ?>" class="btn btn-outline btn-sm" style="margin-left:0.5rem;"><?= _e('tickets.show.btn_refresh') ?></a>
    </div>

    <?php if (($majorIncident ?? null) !== null): ?>
        <div class="alert alert-danger major-incident-banner mb-lg">
            <div style="display:flex;align-items:center;gap:0.75rem;">
                <span class="text-danger" style="font-size:1.75rem;line-height:1;"><?= svg_icon('zap', ['style' => 'width:28px;height:28px;']) ?></span>
                <div>
                    <strong class="major-incident-banner-title"><?= _e('tickets.show.major_banner_title') ?></strong>
                    <div class="major-incident-banner-meta">
                        <?= _e('tickets.show.major_banner_status') ?> <strong><?= e($majorIncident->currentStatus->label()) ?></strong> |
                        <?= _e('tickets.show.major_banner_commander') ?> <strong><?= e($majorIncident->commanderName ?? __('tickets.show.major_banner_user_fallback', ['id' => $majorIncident->commanderUserId])) ?></strong>
                        <?php if (!empty($majorIncident->bridgeUrl) && \App\Core\UrlSafetyValidator::isSafeHttpUrl($majorIncident->bridgeUrl)): ?>
                            | <a href="<?= safe_href($majorIncident->bridgeUrl) ?>" target="_blank" rel="noopener noreferrer" class="major-incident-bridge-link"><?= _e('tickets.show.major_banner_bridge') ?> &rarr;</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div style="display:flex;gap:0.5rem;">
                <a href="/major-incidents/<?= e($majorIncident->id) ?>/war-room" class="btn btn-danger btn-sm" style="font-weight:600;display:inline-flex;align-items:center;gap:0.4rem;">
                    <?= svg_icon('zap') ?> <?= _e('tickets.show.major_banner_war_room') ?>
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
                            <span class="badge badge-neutral text-mono"><?= e($ticket->ticketNumber) ?></span>
                            <span class="badge <?= e($ticket->type->badgeClass()) ?>"><?= e($ticket->type->label()) ?></span>
                            <span class="badge <?= e($ticket->priority->badgeClass()) ?>"><?= e($ticket->priority->label()) ?></span>
                            <?php $status = $ticket->status; require dirname(__DIR__) . '/partials/status_badge.php'; ?>
                            <span class="badge badge-neutral" title="<?= _e('tickets.show.version_title') ?>">v<?= e($ticket->version) ?></span>
                        </div>
                        <h2 style="font-size:1.25rem;"><?= e($ticket->title) ?></h2>
                    </div>
                    <a href="/tickets" class="btn btn-outline btn-sm">&larr; <?= _e('tickets.common.back') ?></a>
                </div>

                <?php if ($ticket->isSlaPaused()): ?>
                    <div class="alert alert-info mb-lg">
                        <strong><?= _e('tickets.show.sla_paused_prefix') ?></strong>
                        <?= _e('tickets.show.sla_paused_status_prefix') ?> <em>&bdquo;<?= e($ticket->status->label()) ?>&ldquo;</em>.
                        <?= _e('tickets.show.sla_paused_suffix') ?>
                    </div>
                <?php endif; ?>

                <div class="ticket-description-box">
                    <div class="text-muted" style="font-size:0.8rem;margin-bottom:0.4rem;">
                        <?= _e('tickets.show.reported_by_prefix') ?> <strong><?= e($ticket->requesterName) ?></strong>
                        <?php if ($ticket->requesterDepartment !== null): ?>
                            (<?= e($ticket->requesterDepartment) ?>)
                        <?php endif; ?>
                        <?= _e('tickets.show.reported_on', ['datetime' => format_datetime($ticket->createdAt, true)]) ?>
                    </div>
                    <div class="ticket-body-text"><?= nl2br(e($ticket->description)) ?></div>

                    <?php if ($currentRole->isStaff() && !$currentRole->isReadOnly() && ($initialInboundEmail !== null || $ticket->externalMessageId !== null)): ?>
                        <div style="margin-top:0.75rem;padding-top:0.5rem;border-top:1px dashed var(--border-color);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.5rem;">
                            <span class="badge badge-success" style="font-size:0.75rem;display:inline-flex;align-items:center;gap:0.25rem;">
                                <?= svg_icon('mail', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> <?= _e('tickets.show.email_inbound_badge') ?>
                            </span>
                            <div style="display:flex;gap:0.35rem;">
                                <button type="button" class="btn btn-sm btn-outline" style="padding:2px 8px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.3rem;"
                                        data-ticket-email-action="<?= ($initialInboundEmail instanceof TicketEmail) ? 'email-reply' : 'initial-reply' ?>"
                                        data-target-id="<?= ($initialInboundEmail instanceof TicketEmail) ? (int) $initialInboundEmail->id : '' ?>"
                                        title="<?= _e('tickets.show.email_reply_initial_title') ?>">
                                    <?= svg_icon('reply', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> <?= _e('tickets.show.btn_reply') ?>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline" style="padding:2px 8px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.3rem;"
                                        data-ticket-email-action="<?= ($initialInboundEmail instanceof TicketEmail) ? 'email-forward' : 'initial-forward' ?>"
                                        data-target-id="<?= ($initialInboundEmail instanceof TicketEmail) ? (int) $initialInboundEmail->id : '' ?>"
                                        title="<?= _e('tickets.show.email_forward_initial_title') ?>">
                                    <?= svg_icon('forward', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> <?= _e('tickets.show.btn_forward') ?>
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- KI-Ticket-Zusammenfassung -->
                <?php if ($currentRole->isStaff() && ($canUseAiSummary || $ticket->aiSummary !== null)): ?>
                    <div class="card ai-summary-card mt-md mb-md p-0" id="ai-summary-card">
                        <div class="flex-between" style="padding: 0.6rem 0.85rem; align-items: center;">
                            <div style="display: flex; align-items: center; gap: 0.45rem;">
                                <span class="text-primary"><?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:15px;height:15px;']) ?></span>
                                <strong style="font-size: 0.88rem;"><?= _e('tickets.show.ai_summary_title') ?></strong>
                                <span id="ai-summary-badge-container">
                                    <?php if ($ticket->aiSummary !== null): ?>
                                        <span class="badge badge-info" style="font-size: 0.72rem;"><?= _e('tickets.show.ai_summary_cached') ?></span>
                                        <?php if ($ticket->effectiveLastActivityAt() > $ticket->aiSummaryGeneratedAt): ?>
                                            <span class="badge badge-warning" style="font-size: 0.72rem;" title="<?= _e('tickets.show.ai_summary_stale_title') ?>"><?= _e('tickets.show.ai_summary_stale') ?></span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <?php if ($canUseAiSummary): ?>
                                <div style="display: flex; gap: 0.35rem; align-items: center;">
                                    <button type="button" class="btn btn-sm btn-outline" id="btn-ai-summarize"
                                            data-ticket-id="<?= (int) $ticket->id ?>"
                                            data-force-refresh="<?= $ticket->aiSummary !== null ? '1' : '0' ?>"
                                            style="padding: 2px 8px; font-size: 0.75rem; display: inline-flex; align-items: center; gap: 0.3rem;">
                                        <?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:11px;height:11px;']) ?>
                                        <span id="btn-ai-summarize-text"><?= $ticket->aiSummary !== null ? _e('tickets.show.ai_summary_btn_refresh') : _e('tickets.show.ai_summary_btn_generate') ?></span>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div id="ai-summary-content" style="padding: 0 0.85rem 0.6rem; <?= $ticket->aiSummary !== null ? '' : 'display:none;' ?>">
                            <div id="ai-summary-text" class="ai-summary-text"><?= e($ticket->aiSummary ?? '') ?></div>
                            <small class="text-muted d-block" id="ai-summary-time" style="font-size: 0.72rem; margin-top: 0.2rem;">
                                <?php if ($ticket->aiSummaryGeneratedAt !== null): ?>
                                    <?= _e('tickets.show.ai_summary_timestamp', ['datetime' => format_datetime($ticket->aiSummaryGeneratedAt)]) ?>
                                <?php endif; ?>
                            </small>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($ticket->isServiceRequest() && $ticket->customFields !== null && $ticket->customFields !== []): ?>
                    <div class="mt-lg">
                        <h3 style="font-size:0.95rem;margin:0 0 0.5rem;">
                            <?= _e('tickets.show.custom_fields_heading') ?>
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
                                            <?= $fieldVal ? _e('common.yes') : _e('common.no') ?>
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


                <?php if ($ticket->resolutionSummary !== null && $ticket->resolutionSummary !== ''): ?>
                    <div class="resolution-box mt-lg">
                        <strong><?= svg_icon('check-circle', ['class' => 'icon text-success']) ?> <?= _e('tickets.show.resolution_heading') ?></strong>
                        <p style="margin:0.35rem 0 0;"><?= nl2br(e($ticket->resolutionSummary)) ?></p>
                        <?php if ($ticket->resolvedAt !== null): ?>
                            <small class="text-muted">
                                <?= _e('tickets.show.resolved_on', ['datetime' => format_datetime($ticket->resolvedAt, true)]) ?>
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
                            <h2 style="margin:0;font-size:1.1rem;"><?= _e('tickets.show.workflow_heading') ?></h2>
                        </div>
                        <?php if ($isWorkflowBlocked): ?>
                            <span class="badge badge-danger">
                                <?= svg_icon('warning', ['class' => 'icon']) ?> <?= _e('tickets.show.workflow_blocked_badge') ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if ($isWorkflowBlocked): ?>
                        <div class="alert alert-danger" style="margin:0.75rem 1rem 0;display:flex;align-items:flex-start;gap:0.75rem;">
                            <?= svg_icon('warning', ['class' => 'icon text-danger', 'style' => 'width:20px;height:20px;margin-top:2px;flex-shrink:0;']) ?>
                            <div>
                                <strong><?= _e('tickets.show.workflow_blocked_prefix') ?></strong> <?= _e('tickets.show.workflow_blocked_text') ?>
                                <?php if ($isStaffViewer): ?>
                                    <?= _e('tickets.show.workflow_blocked_staff') ?>
                                <?php else: ?>
                                    <?= _e('tickets.show.workflow_blocked_requester') ?>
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
                                <div class="card workflow-step-card">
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
                                                            <span class="badge badge-neutral" title="<?= _e('tickets.show.workflow_internal_only_title') ?>" style="font-size:0.75rem;">
                                                                <?= svg_icon('eye', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> <?= _e('tickets.show.workflow_internal_only_badge') ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <?php if ($stepType === \App\Enums\WorkflowStepType::SUB_REQUEST): ?>
                                                        <span class="badge badge-primary">
                                                            <?= svg_icon('ticket', ['class' => 'icon', 'style' => 'width:14px;height:14px;']) ?> <?= _e('tickets.show.workflow_hidden_sub_badge') ?>
                                                        </span>
                                                        <em><?= _e('tickets.show.workflow_hidden_sub_text') ?></em>
                                                    <?php else: ?>
                                                        <em><?= _e('tickets.show.workflow_hidden_step_text') ?></em>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>

                                            <?php if ($canViewDetails): ?>
                                                <!-- Typ-spezifische Details -->
                                                <?php if ($stepType === \App\Enums\WorkflowStepType::APPROVAL): ?>
                                                    <?php
                                                    $appr = $ws->linkedEntityId !== null ? ($approvalsById[$ws->linkedEntityId] ?? null) : null;
                                                    ?>
                                                    <div class="text-muted" style="font-size:0.85rem;">
                                                        <?php if ($appr !== null): ?>
                                                            <?php
                                                            $approverLabel = __('tickets.show.approver_default');
                                                            if (!empty($appr->positionName)) {
                                                                $approverLabel = __('tickets.show.approver_position', ['name' => $appr->positionName]);
                                                            } elseif (!empty($appr->customGroupName)) {
                                                                $approverLabel = __('tickets.show.approver_custom_group', ['name' => $appr->customGroupName]);
                                                            } elseif (!empty($appr->ldapGroupName)) {
                                                                $approverLabel = __('tickets.show.approver_ldap_group', ['name' => $appr->ldapGroupName]);
                                                            } elseif (!empty($appr->approverName)) {
                                                                $approverLabel = $appr->approverName . ($appr->deputyName ? __('tickets.show.approver_deputy_suffix', ['name' => $appr->deputyName]) : '');
                                                            } elseif (!empty($appr->roleSlug)) {
                                                                $approverLabel = __('tickets.show.approver_role', ['role' => $appr->roleSlug]);
                                                            }
                                                            ?>
                                                            <?= _e('tickets.show.approver_label') ?> <strong><?= e($approverLabel) ?></strong>
                                                            <?php if (!empty($appr->decidedByName) && $appr->decidedByUserId !== $appr->approverId): ?>
                                                                <span class="badge badge-deputy">
                                                                    <?= _e('tickets.show.approver_decided_by_deputy', ['name' => $appr->decidedByName]) ?>
                                                                </span>
                                                            <?php endif; ?>
                                                            <?php if ($appr->comment !== null && $appr->comment !== ''): ?>
                                                                <div style="margin-top:0.25rem;font-style:italic;">
                                                                    &bdquo;<?= e($appr->comment) ?>&ldquo;
                                                                </div>
                                                            <?php endif; ?>
                                                            <?php if ($appr->decidedAt !== null): ?>
                                                                <span style="font-size:0.75rem;"> &bull; <?= _e('tickets.show.approver_decided_on', ['datetime' => format_datetime($appr->decidedAt)]) ?></span>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php elseif ($stepType === \App\Enums\WorkflowStepType::SUB_REQUEST): ?>
                                                    <?php
                                                    $cTicket = $ws->linkedEntityId !== null ? ($childTickets[$ws->linkedEntityId] ?? null) : null;
                                                    ?>
                                                    <div class="text-muted" style="font-size:0.85rem;">
                                                        <?php if ($cTicket !== null): ?>
                                                            <?= _e('tickets.show.workflow_linked_ticket') ?>
                                                            <a href="/tickets/<?= e($cTicket->id) ?>" class="text-mono" style="font-weight:600;">
                                                                #<?= e($cTicket->ticketNumber) ?>: <?= e($cTicket->title) ?>
                                                            </a>
                                                            <span class="badge <?= e($cTicket->status->badgeClass()) ?>" style="margin-left:0.35rem;">
                                                                <?= e($cTicket->status->label()) ?>
                                                            </span>
                                                        <?php else: ?>
                                                            <span><?= _e('tickets.show.workflow_subrequest_init') ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php elseif ($stepType === \App\Enums\WorkflowStepType::SUBTASK): ?>
                                                    <?php
                                                    $subt = $ws->linkedEntityId !== null ? ($subtasksById[$ws->linkedEntityId] ?? null) : null;
                                                    ?>
                                                    <div class="text-muted" style="font-size:0.85rem;">
                                                        <?php if ($subt !== null): ?>
                                                            <?= _e('tickets.show.workflow_responsible_team') ?> <strong><?= e($subt->assignedGroup) ?></strong>
                                                            <?php if ($subt->isCompleted): ?>
                                                                &bull; <span class="text-success"><?= svg_icon('check', ['class' => 'icon text-success']) ?> <?= $subt->completedByUserName ? _e('tickets.show.workflow_subtask_done_by', ['name' => $subt->completedByUserName]) : _e('tickets.show.workflow_subtask_done') ?></span>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php elseif ($stepType === \App\Enums\WorkflowStepType::WEBHOOK): ?>
                                                    <div class="text-muted" style="font-size:0.85rem;">
                                                        <?= _e('tickets.show.workflow_webhook_action') ?> <code><?= e($ws->config['webhook_event'] ?? 'system_action') ?></code>
                                                        <?php if ($ws->errorMessage !== null && $ws->errorMessage !== ''): ?>
                                                            <div class="text-danger" style="margin-top:0.25rem;">
                                                                <?= svg_icon('warning', ['class' => 'icon text-danger']) ?> <?= e($ws->errorMessage) ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>

                                                <?php if ($isStaffViewer && !empty($ws->dependsOn)): ?>
                                                    <div class="text-muted" style="font-size:0.75rem;margin-top:0.25rem;">
                                                        <?= _e('tickets.show.workflow_depends_on') ?> <code><?= e(implode(', ', $ws->dependsOn)) ?></code>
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
                                                    <?= e(format_datetime($ws->completedAt)) ?>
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
                                            } elseif ($currentRole->isAdmin()) {
                                                $canDecide = true;
                                            } elseif ($linkedAppr->approverId !== null && $linkedAppr->approverId === $currentUserId) {
                                                $canDecide = true;
                                            } elseif ($linkedAppr->deputyUserId !== null && $linkedAppr->deputyUserId === $currentUserId) {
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
                                                    <label style="font-size:0.8rem;font-weight:600;"><?= _e('tickets.show.approval_decision_comment_label') ?></label>
                                                    <textarea name="comment" rows="2" class="form-control form-control-sm" placeholder="<?= _e('tickets.show.approval_decision_placeholder') ?>"></textarea>
                                                </div>
                                                <div style="display:flex;gap:0.5rem;">
                                                    <button type="submit" name="decision" value="approved" class="btn btn-sm btn-primary">
                                                        <?= svg_icon('check', ['class' => 'icon']) ?> <?= _e('tickets.show.btn_approve') ?>
                                                    </button>
                                                    <button type="submit" name="decision" value="rejected" class="btn btn-sm btn-danger">
                                                        <?= svg_icon('x', ['class' => 'icon']) ?> <?= _e('tickets.show.btn_reject') ?>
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
                                <div class="card workflow-step-card">
                                    <div style="display:flex;justify-content:space-between;align-items:center;">
                                        <div>
                                            <strong><?= _e('tickets.show.approval_fallback_title', ['step' => $appr->stepNumber]) ?></strong>
                                            <div style="font-size:0.85rem;color:var(--text-muted);">
                                                <?php
                                                $fallbackLabel = __('tickets.show.approver_default');
                                                if (!empty($appr->positionName)) {
                                                    $fallbackLabel = __('tickets.show.approver_position', ['name' => $appr->positionName]);
                                                } elseif (!empty($appr->customGroupName)) {
                                                    $fallbackLabel = __('tickets.show.approver_custom_group', ['name' => $appr->customGroupName]);
                                                } elseif (!empty($appr->ldapGroupName)) {
                                                    $fallbackLabel = __('tickets.show.approver_ldap_group', ['name' => $appr->ldapGroupName]);
                                                } elseif (!empty($appr->approverName)) {
                                                    $fallbackLabel = $appr->approverName . ($appr->deputyName ? __('tickets.show.approver_deputy_suffix', ['name' => $appr->deputyName]) : '');
                                                } elseif (!empty($appr->roleSlug)) {
                                                    $fallbackLabel = __('tickets.show.approver_role', ['role' => $appr->roleSlug]);
                                                }
                                                ?>
                                                <?= _e('tickets.show.approver_label') ?> <?= e($fallbackLabel) ?>
                                                <?php if (!empty($appr->decidedByName) && $appr->decidedByUserId !== $appr->approverId): ?>
                                                    <span class="badge badge-deputy">
                                                        <?= _e('tickets.show.approver_decided_by_deputy', ['name' => $appr->decidedByName]) ?>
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
                                    <?php if ($appr->status === \App\Enums\ApprovalStatus::PENDING && (!empty($decidableApprovalIds[$appr->id]) || $currentRole->isAdmin() || $currentRole->isStaff() || ($appr->approverId && $appr->approverId === $currentUserId) || ($appr->deputyUserId && $appr->deputyUserId === $currentUserId) || ($appr->roleSlug && $appr->roleSlug === $currentUserRoleSlug))): ?>
                                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/approvals/decide" style="margin-top:0.75rem;display:flex;gap:0.5rem;align-items:flex-end;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="approval_id" value="<?= e($appr->id) ?>">
                                            <div style="flex:1;">
                                                <input type="text" name="comment" class="form-control form-control-sm" placeholder="<?= _e('tickets.show.approval_fallback_placeholder') ?>">
                                            </div>
                                            <button type="submit" name="decision" value="approved" class="btn btn-sm btn-primary"><?= _e('tickets.show.btn_approve') ?></button>
                                            <button type="submit" name="decision" value="rejected" class="btn btn-sm btn-danger"><?= _e('tickets.show.btn_reject') ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Kommunikations-Stream: Öffentliche Kundenkommunikation vs. Interne Agenten-Notizen (Einklappbar) -->
            <section class="card">
                <div class="card-header flex-between">
                    <div>
                        <h2><?= _e('tickets.show.history_heading', ['count' => count($comments)]) ?></h2>
                    </div>
                    <?php if (count($comments) > 1): ?>
                        <div class="stream-actions" style="display:flex;gap:0.4rem;align-items:center;">
                            <button type="button" class="btn btn-sm btn-outline" id="btn-toggle-all-comments" style="padding:3px 9px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.35rem;" title="<?= _e('tickets.show.history_toggle_all_title') ?>">
                                <span id="toggle-all-comments-icon"><?= svg_icon('chevron-down', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?></span>
                                <span id="toggle-all-comments-text"><?= _e('tickets.show.history_expand_all') ?></span>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="comment-stream" id="ticket-comment-stream">
                    <?php if ($comments === []): ?>
                        <p class="text-muted text-center" style="padding:1rem 0;">
                            <?= _e('tickets.show.history_empty') ?>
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
                                    $authorRoleBadge = __('tickets.common.external_badge');
                                }
                            }

                            $cleanedBody = trim(preg_replace('/\s+/', ' ', strip_tags($comment->body)));
                            $commentSnippet = function_exists('mb_substr') ? mb_substr($cleanedBody, 0, 90) : substr($cleanedBody, 0, 90);
                            $bodyLen = function_exists('mb_strlen') ? mb_strlen($cleanedBody) : strlen($cleanedBody);
                            if ($bodyLen > 90) {
                                $commentSnippet .= '…';
                            }
                            ?>
                            <details id="comment-<?= (int) $comment->id ?>" class="comment-card comment-collapsible <?= $comment->isInternal ? 'comment-internal' : ($comment->isEmail ? 'comment-email comment-internal-accent' : 'comment-public') ?>" <?= $isLastComment ? 'open' : '' ?>>
                                <summary class="comment-header flex-between cursor-pointer">
                                    <div class="comment-summary-left">
                                        <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                                        <strong><?= e($authorDisplayName) ?></strong>
                                        <span class="badge badge-neutral"><?= e($authorRoleBadge) ?></span>
                                        <?php if ($comment->isEmail): ?>
                                            <?php if ($commentEmail !== null && $commentEmail->direction->isOutbound()): ?>
                                                <span class="badge badge-primary"><?= _e('tickets.show.email_outbound_badge', ['email' => $commentEmail->recipientEmail]) ?></span>
                                            <?php elseif ($commentEmail !== null && $commentEmail->direction->isInbound()): ?>
                                                <span class="badge badge-success"><?= _e('tickets.show.email_inbound_from_badge', ['email' => $commentEmail->senderEmail]) ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-primary"><?= _e('tickets.show.email_badge') ?></span>
                                            <?php endif; ?>
                                        <?php elseif ($comment->isInternal): ?>
                                            <span class="badge badge-internal"><?= _e('tickets.common.internal_badge') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-permission"><?= _e('tickets.common.public_badge') ?></span>
                                        <?php endif; ?>
                                        <?php if ($commentSnippet !== ''): ?>
                                            <span class="comment-collapsed-preview">– <?= e($commentSnippet) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="comment-summary-right">
                                        <time class="text-mono text-muted">
                                            <?= e(format_datetime($comment->createdAt, true)) ?>
                                        </time>
                                        <?php if ($currentRole->isStaff() && !$currentRole->isReadOnly()): ?>
                                            <?php if ($commentEmail !== null): ?>
                                                <?php if ($commentEmail->direction->isInbound()): ?>
                                                    <button type="button" class="btn btn-sm btn-outline" style="padding:2px 8px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.3rem;"
                                                            data-ticket-email-action="email-reply"
                                                            data-target-id="<?= (int) $commentEmail->id ?>"
                                                            title="<?= _e('tickets.show.email_reply_title') ?>">
                                                        <?= svg_icon('reply', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> <?= _e('tickets.show.btn_reply') ?>
                                                    </button>
                                                <?php endif; ?>
                                                <button type="button" class="btn btn-sm btn-outline" style="padding:2px 8px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.3rem;"
                                                        data-ticket-email-action="email-forward"
                                                        data-target-id="<?= (int) $commentEmail->id ?>"
                                                        title="<?= _e('tickets.show.email_forward_title') ?>">
                                                    <?= svg_icon('forward', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> <?= _e('tickets.show.btn_forward') ?>
                                                </button>
                                            <?php elseif ($comment->isEmail): ?>
                                                <button type="button" class="btn btn-sm btn-outline" style="padding:2px 8px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.3rem;"
                                                        data-ticket-email-action="comment-reply"
                                                        data-target-id="<?= (int) $comment->id ?>"
                                                        title="<?= _e('tickets.show.email_reply_title') ?>">
                                                    <?= svg_icon('reply', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> <?= _e('tickets.show.btn_reply') ?>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline" style="padding:2px 8px;font-size:0.78rem;display:inline-flex;align-items:center;gap:0.3rem;"
                                                        data-ticket-email-action="comment-forward"
                                                        data-target-id="<?= (int) $comment->id ?>"
                                                        title="<?= _e('tickets.show.email_forward_title') ?>">
                                                    <?= svg_icon('forward', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> <?= _e('tickets.show.btn_forward') ?>
                                                </button>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </summary>
                                <div class="comment-collapsible-content">
                                    <div class="comment-body"><?= nl2br(e($comment->body)) ?></div>
                                    <?php if ($commentEmail !== null): ?>
                                        <details class="text-muted" style="margin-top:0.5rem;font-size:0.8rem;">
                                            <summary style="cursor:pointer;user-select:none;"><?= _e('tickets.show.email_details_summary') ?></summary>
                                            <div class="email-quote-box">
                                                <div><strong><?= _e('tickets.show.email_details_message_id') ?></strong> <code><?= e($commentEmail->messageId) ?></code></div>
                                                <?php if ($commentEmail->inReplyTo !== null): ?>
                                                    <div><strong><?= _e('tickets.show.email_details_in_reply_to') ?></strong> <code><?= e($commentEmail->inReplyTo) ?></code></div>
                                                <?php endif; ?>
                                                <?php if ($commentEmail->ccEmails !== null): ?>
                                                    <div><strong><?= _e('tickets.show.email_details_cc') ?></strong> <?= e($commentEmail->ccEmails) ?></div>
                                                <?php endif; ?>
                                                <div><strong><?= _e('tickets.show.email_details_subject') ?></strong> <?= e($commentEmail->subject) ?></div>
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
                            <button type="button" class="btn btn-sm btn-primary" id="tab-btn-comment"><?= _e('tickets.show.tab_comment') ?></button>
                            <button type="button" class="btn btn-sm btn-outline" id="tab-btn-email"><?= _e('tickets.show.tab_email') ?></button>
                        </div>
                    <?php endif; ?>

                    <form id="form-ticket-comment" method="post" action="/tickets/<?= e($ticket->id) ?>/comments" enctype="multipart/form-data" class="form-stack" data-collision-watch="true">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                        <div class="form-group" style="position:relative;">
                            <div class="flex-between mb-xs" style="align-items:center;">
                                <label for="comment-body" style="margin:0;"><?= _e('tickets.show.comment_message_label') ?></label>
                                <?php if ($currentRole->isStaff() && $isCannedMacrosModuleEnabled && !empty($cannedResponses)): ?>
                                    <div style="display:flex;align-items:center;gap:0.4rem;">
                                        <span class="text-muted" style="font-size:0.75rem;"><?= _e('tickets.show.canned_shortcut_tip_prefix') ?> <code><?= _e('tickets.show.canned_shortcut_code') ?></code> <?= _e('tickets.show.canned_shortcut_tip_suffix') ?></span>
                                        <select class="form-control form-control-sm" data-searchable="true" style="width:auto;min-width:180px;" data-canned-target="comment-body">
                                            <option value=""><?= _e('tickets.show.canned_select_placeholder') ?></option>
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
                                      placeholder="<?= ($currentRole->isStaff() && $isCannedMacrosModuleEnabled && !empty($cannedResponses)) ? _e('tickets.show.comment_placeholder_canned') : _e('tickets.show.comment_placeholder') ?>"></textarea>
                            <div id="comment-screenshot-preview" class="screenshot-preview-box" style="display:none;"></div>
                            <small class="text-muted d-block" style="font-size:0.8rem;margin-top:0.25rem;">
                                <?= svg_icon('camera', ['class' => 'icon', 'style' => 'vertical-align:-2px;margin-right:2px;']) ?> <?= _e('tickets.common.screenshot_tip_prefix') ?> <kbd><?= _e('tickets.common.screenshot_tip_key_mod') ?></kbd>+<kbd><?= _e('tickets.common.screenshot_tip_key_v') ?></kbd> <?= _e('tickets.common.screenshot_tip_field') ?>
                            </small>
                        </div>

                        <div class="grid-two-col">
                            <?php if ($currentRole->isStaff()): ?>
                                <div class="form-group">
                                    <label for="visibility"><?= _e('tickets.show.visibility_label') ?></label>
                                    <select id="visibility" name="visibility" class="form-control">
                                        <option value="public"><?= _e('tickets.show.visibility_public') ?></option>
                                        <option value="internal"><?= _e('tickets.show.visibility_internal') ?></option>
                                    </select>
                                </div>
                            <?php else: ?>
                                <input type="hidden" name="visibility" value="public">
                            <?php endif; ?>

                            <div class="form-group">
                                <label for="comment-attachment"><?= _e('tickets.common.attachment_label') ?></label>
                                <input type="file" id="comment-attachment" name="attachment" class="form-control"
                                       accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
                            </div>
                        </div>

                        <div>
                            <button type="submit" class="btn btn-primary"><?= _e('tickets.show.btn_send_comment') ?></button>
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
                                <button type="button" class="btn btn-sm btn-outline" id="btn-reset-email-form" style="padding:2px 8px;font-size:0.75rem;">
                                    <?= _e('tickets.show.email_reset_btn') ?>
                                </button>
                            </div>

                            <!-- Fester Absender-Badge (Service-Center) -->
                            <div class="alert alert-info" style="margin-bottom:1rem;display:flex;align-items:center;justify-content:space-between;">
                                <div>
                                    <strong><?= _e('tickets.show.email_sender_label') ?></strong>
                                    <?= e($senderContext['name'] ?? __('tickets.common.default_sender_name')) ?> &lt;<?= e($senderContext['email'] ?? 'support@serviceanker.local') ?>&gt;
                                    <span class="badge badge-neutral" style="margin-left:0.5rem;"><?= e($senderContext['serviceCenterName'] ?? __('tickets.common.default_sender_center')) ?></span>
                                </div>
                            </div>

                            <!-- Empfängerauswahl -->
                            <div class="card email-recipient-box">
                                <label style="font-weight:600;margin-bottom:0.5rem;display:block;"><?= _e('tickets.show.email_recipient_label') ?></label>
                                <div style="display:flex;gap:1.5rem;margin-bottom:0.5rem;">
                                    <label style="cursor:pointer;display:inline-flex;align-items:center;gap:0.35rem;">
                                        <input type="radio" name="recipient_type" value="requester" checked>
                                        <span><?= _e('tickets.show.email_recipient_requester', ['email' => $ticket->requesterEmail ?? '']) ?></span>
                                    </label>
                                    <label style="cursor:pointer;display:inline-flex;align-items:center;gap:0.35rem;">
                                        <input type="radio" name="recipient_type" value="third_party">
                                        <span><?= _e('tickets.show.email_recipient_third_party') ?></span>
                                    </label>
                                </div>

                                <div id="email-requester-display" style="font-size:0.85rem;color:var(--text-muted);">
                                    <input type="hidden" id="recipient-email-requester" name="recipient_email" value="<?= e($ticket->requesterEmail ?? '') ?>">
                                    <input type="hidden" id="recipient-name-requester" name="recipient_name" value="<?= e($ticket->requesterName) ?>">
                                </div>

                                <div id="email-third-party-fields" style="display:none;" class="grid-two-col mt-sm">
                                    <div class="form-group">
                                        <label for="recipient-email-ext"><?= _e('tickets.show.email_ext_address_label') ?></label>
                                        <input type="email" id="recipient-email-ext" class="form-control" placeholder="<?= _e('tickets.show.email_ext_address_placeholder') ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="recipient-name-ext"><?= _e('tickets.show.email_ext_name_label') ?></label>
                                        <input type="text" id="recipient-name-ext" class="form-control" placeholder="<?= _e('tickets.show.email_ext_name_placeholder') ?>">
                                    </div>
                                </div>

                                <div class="form-group mt-sm">
                                    <label for="email-cc"><?= _e('tickets.show.email_cc_label') ?></label>
                                    <input type="text" id="email-cc" name="cc_emails" class="form-control" placeholder="<?= _e('tickets.show.email_cc_placeholder') ?>">
                                </div>
                            </div>

                            <!-- Betreff -->
                            <div class="form-group">
                                <label for="email-subject"><?= _e('tickets.show.email_subject_label') ?></label>
                                <input type="text" id="email-subject" name="subject" class="form-control"
                                       value="[<?= e($ticket->ticketNumber) ?>] <?= e($ticket->title) ?>" required>
                            </div>

                            <!-- E-Mail-Body & KI-Antwortvorschlag & Textbausteine -->
                            <div class="form-group" style="position:relative;">
                                <div class="flex-between mb-xs" style="align-items: center; flex-wrap: wrap; gap: 0.4rem;">
                                    <label for="email-body" style="margin:0;"><?= _e('tickets.show.email_message_label') ?></label>
                                    <div style="display: flex; gap: 0.4rem; align-items: center; flex-wrap: wrap;">
                                        <?php if ($isCannedMacrosModuleEnabled && !empty($cannedResponses)): ?>
                                            <select class="form-control form-control-sm" data-searchable="true" style="width:auto;min-width:180px;" data-canned-target="email-body">
                                                <option value=""><?= _e('tickets.show.canned_select_placeholder') ?></option>
                                                <?php foreach ($cannedResponses as $cr): ?>
                                                    <?php $scHintEmail = !empty($cr['shortcut']) ? ' (' . (str_starts_with((string) $cr['shortcut'], '/') ? $cr['shortcut'] : '/' . $cr['shortcut']) . ')' : ''; ?>
                                                    <option value="<?= e($cr['id']) ?>">
                                                        <?= e($cr['title']) ?><?= e($scHintEmail) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php endif; ?>
                                        <?php if ($canUseAiReply): ?>
                                            <select id="ai-reply-preset" class="form-control form-control-sm" style="font-size: 0.78rem; padding: 2px 6px; height: auto;">
                                                <option value="solution"><?= _e('tickets.show.ai_reply_preset_solution') ?></option>
                                                <option value="inquiry"><?= _e('tickets.show.ai_reply_preset_inquiry') ?></option>
                                                <option value="status_update"><?= _e('tickets.show.ai_reply_preset_status') ?></option>
                                            </select>
                                            <button type="button" class="btn btn-sm btn-outline" id="btn-ai-suggest-reply" data-ticket-id="<?= (int) $ticket->id ?>" style="padding: 2px 8px; font-size: 0.75rem; display: inline-flex; align-items: center; gap: 0.3rem;">
                                                <?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?>
                                                <span><?= _e('tickets.show.ai_reply_btn') ?></span>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if ($canUseAiReply): ?>
                                    <div id="ai-reply-banner" class="ai-reply-banner" style="display:none;">
                                        <div class="flex-between" style="align-items: center;">
                                            <span><?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> <strong><?= _e('tickets.show.ai_reply_banner_strong') ?></strong> <?= _e('tickets.show.ai_reply_banner_text') ?></span>
                                            <button type="button" class="btn btn-sm btn-outline" data-hide-target="ai-reply-banner" style="padding: 1px 5px; font-size: 0.7rem;">&times;</button>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <input type="hidden" name="ai_assisted" id="email-ai-assisted" value="0">
                                <textarea id="email-body" name="body" rows="6" class="form-control"
                                          placeholder="<?= _e('tickets.show.comment_placeholder') ?>" required></textarea>
                                <div id="email-screenshot-preview" class="screenshot-preview-box" style="display:none;"></div>
                                <small class="text-muted d-block" style="font-size:0.8rem;margin-top:0.25rem;">
                                    <?= svg_icon('camera', ['class' => 'icon', 'style' => 'vertical-align:-2px;margin-right:2px;']) ?> <?= _e('tickets.common.screenshot_tip_prefix') ?> <kbd><?= _e('tickets.common.screenshot_tip_key_mod') ?></kbd>+<kbd><?= _e('tickets.common.screenshot_tip_key_v') ?></kbd> <?= _e('tickets.common.screenshot_tip_field') ?>
                                </small>
                            </div>

                            <!-- Signatur-Vorschau -->
                            <?php if (!empty($senderContext['signatureText'])): ?>
                                <details style="margin-bottom:1rem;font-size:0.85rem;color:var(--text-muted);">
                                    <summary style="cursor:pointer;"><?= _e('tickets.show.email_signature_summary') ?></summary>
                                    <div class="email-quote-box" style="white-space:pre-wrap;"><?= e($senderContext['signatureText']) ?></div>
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
                                    <label for="email-transition-status"><?= _e('tickets.show.email_status_after_label') ?></label>
                                    <select id="email-transition-status" name="transition_status" class="form-control">
                                        <option value="" <?= !$canTransitionPendingCustomer ? 'selected' : '' ?>><?= _e('tickets.show.email_status_unchanged', ['status' => $ticket->status->label()]) ?></option>
                                        <?php if ($canTransitionPendingCustomer): ?>
                                            <option value="pending_customer" selected><?= _e('tickets.show.email_status_pending_customer') ?></option>
                                        <?php endif; ?>
                                        <?php if ($canTransitionPendingVendor): ?>
                                            <option value="pending_vendor"><?= _e('tickets.show.email_status_pending_vendor') ?></option>
                                        <?php endif; ?>
                                        <?php if ($canTransitionInProgress): ?>
                                            <option value="in_progress"><?= _e('tickets.show.email_status_in_progress') ?></option>
                                        <?php endif; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="email-attachment"><?= _e('tickets.common.attachment_label') ?></label>
                                    <input type="file" id="email-attachment" name="attachment" class="form-control"
                                           accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
                                </div>
                            </div>

                            <div>
                                <button type="submit" id="btn-submit-email" class="btn btn-primary"><?= _e('tickets.show.btn_send_email') ?></button>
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
                                    'date'           => format_datetime($te->createdAt),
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
                                    'date'       => format_datetime($c->createdAt),
                                ];
                            }
                        }
                        $initialTicketData = [
                            'ticketNumber'   => $ticket->ticketNumber,
                            'title'          => $ticket->title,
                            'description'    => $ticket->description,
                            'requesterEmail' => $ticket->requesterEmail ?? '',
                            'requesterName'  => $ticket->requesterName,
                            'date'           => format_datetime($ticket->createdAt),
                        ];
                        ?>

                        <div id="ticket-email-data-root" class="d-none"
                             data-ticket-emails="<?= e((string) json_encode($emailsDataMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)) ?>"
                             data-ticket-comments="<?= e((string) json_encode($commentsDataMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)) ?>"
                             data-ticket-initial="<?= e((string) json_encode($initialTicketData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)) ?>"></div>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>

        <!-- Rechte Seitenleiste: Netto-SLA-Monitor, Sub-Tasks, Metadaten, Dateianhänge (Einklappbar) -->
        <aside class="form-stack">
            <?php if ($ticket->isSlaExempt): ?>
                <details class="card card-collapsible" open>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.show.sla_heading') ?></strong>
                            <span class="text-muted" style="font-size:0.8rem;"><?= _e('tickets.show.sla_exempt_short') ?></span>
                        </div>
                        <div class="card-summary-right">
                            <span class="badge badge-neutral"><?= _e('tickets.show.sla_exempt_badge') ?></span>
                        </div>
                    </summary>
                    <div class="card-collapsible-content">
                        <p class="text-muted" style="margin:0;font-size:0.85rem;">
                            <?= _e('tickets.show.sla_exempt_desc') ?>
                        </p>
                    </div>
                </details>
            <?php elseif (isset($slaMetrics)): ?>
                <details class="card card-collapsible">
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.show.sla_heading') ?></strong>
                            <span class="text-muted" style="font-size:0.8rem;">(<?= e($slaMetrics->profile !== null ? $slaMetrics->profile->name : ($ticket->slaProfileName ?? __('tickets.common.default_profile'))) ?>)</span>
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
                                <span><?= _e('tickets.show.sla_consumed_label') ?></span>
                                <strong class="text-mono"><?= e($slaMetrics->consumedPercentage) ?>%</strong>
                            </div>
                            <div style="background:var(--border-color);border-radius:999px;height:8px;overflow:hidden;">
                                <div style="width:<?= e(min(100, (int) round($slaMetrics->consumedPercentage))) ?>%;height:100%;background:<?= $slaMetrics->status === \App\Enums\SlaStatus::BREACHED ? 'var(--danger)' : ($slaMetrics->status === \App\Enums\SlaStatus::WARNING ? 'var(--warning)' : 'var(--primary)') ?>;"></div>
                            </div>
                        </div>

                        <dl class="meta-list">
                            <dt><?= _e('tickets.show.sla_first_response_due') ?></dt>
                            <dd class="text-mono">
                                <?= $slaMetrics->firstResponseDueAt !== null ? e(format_datetime($slaMetrics->firstResponseDueAt)) : '–' ?>
                            </dd>

                            <dt><?= _e('tickets.show.sla_resolution_due') ?></dt>
                            <dd class="text-mono">
                                <strong><?= $slaMetrics->resolutionDueAt !== null ? e(format_datetime($slaMetrics->resolutionDueAt)) : '–' ?></strong>
                            </dd>

                            <dt><?= _e('tickets.show.sla_elapsed_time') ?></dt>
                            <dd class="text-mono"><?= e($slaMetrics->formattedElapsedBusinessTime()) ?></dd>

                            <dt><?= _e('tickets.show.sla_remaining_time') ?></dt>
                            <dd class="text-mono"><?= e($slaMetrics->formattedRemainingBusinessTime()) ?></dd>

                            <dt><?= _e('tickets.show.sla_paused_time') ?></dt>
                            <dd class="text-mono"><?= e($slaMetrics->formattedTotalPausedTime()) ?> <?= $slaMetrics->isPaused ? _e('tickets.show.sla_paused_active') : '' ?></dd>
                        </dl>

                        <?php if (!empty($slaPauses)): ?>
                            <hr style="border:0;border-top:1px solid var(--border-color);margin:0.8rem 0;">
                            <div style="font-size:0.8rem;">
                                <strong><?= _e('tickets.show.sla_pauses_heading') ?></strong>
                                <ul style="margin:0.35rem 0 0 1rem;padding:0;">
                                    <?php foreach ($slaPauses as $pause): ?>
                                        <li>
                                            <code><?= e($pause->pauseStatus->label()) ?></code>:
                                            <?= e(format_datetime($pause->startedAt)) ?>
                                            &rarr;
                                            <?= $pause->endedAt !== null ? e(format_datetime($pause->endedAt)) . ' (' . e($pause->formattedNetDuration()) . ')' : '<em>' . _e('tickets.show.sla_pause_running') . '</em>' ?>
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
                            <strong><?= _e('tickets.show.subtasks_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <span class="badge badge-neutral"><?= e(count($subtasks)) ?></span>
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
                                            <?= _e('tickets.show.subtask_team') ?> <strong><?= e($subtask->assignedGroup) ?></strong>
                                            <?php if ($subtask->completedByUserName !== null): ?>
                                                &bull; <?= _e('tickets.show.subtask_done_by', ['name' => $subtask->completedByUserName]) ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php if ($currentRole->isStaff()): ?>
                                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/subtasks/<?= e($subtask->id) ?>/toggle">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-outline btn-sm">
                                                <?= $subtask->isCompleted ? _e('tickets.show.subtask_reopen') : _e('tickets.show.subtask_complete') ?>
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
                        <strong><?= _e('tickets.show.classification_heading') ?></strong>
                    </div>
                    <div class="card-summary-right">
                        <span class="badge <?= e($ticket->priority->badgeClass()) ?>"><?= e($ticket->priority->label()) ?></span>
                    </div>
                </summary>
                <div class="card-collapsible-content">
                    <dl class="meta-list">
                        <dt><?= _e('tickets.show.meta_number') ?></dt>
                        <dd class="text-mono"><?= e($ticket->ticketNumber) ?></dd>

                        <dt><?= _e('tickets.show.meta_type') ?></dt>
                        <dd><?= e($ticket->type->label()) ?></dd>

                        <dt><?= _e('tickets.show.meta_service_center') ?></dt>
                        <dd>
                            <span class="badge badge-info">
                                <?= e($ticket->serviceCenterName ?? __('tickets.common.default_center')) ?>
                            </span>
                        </dd>

                        <dt><?= _e('tickets.show.meta_category') ?></dt>
                        <dd><?= e($ticket->category) ?></dd>

                        <dt><?= _e('tickets.show.meta_impact') ?></dt>
                        <dd><?= e($ticket->impact->label()) ?></dd>

                        <dt><?= _e('tickets.show.meta_urgency') ?></dt>
                        <dd><?= e($ticket->urgency->label()) ?></dd>

                        <dt><?= _e('tickets.show.meta_priority') ?></dt>
                        <dd><span class="badge <?= e($ticket->priority->badgeClass()) ?>"><?= e($ticket->priority->label()) ?></span></dd>

                        <dt><?= _e('tickets.show.meta_assignee') ?></dt>
                        <dd><strong><?= e($ticket->assignedAgentName ?? __('tickets.common.unassigned')) ?></strong></dd>

                        <dt><?= _e('tickets.show.meta_updated_at') ?></dt>
                        <dd class="text-mono"><?= e(format_datetime($ticket->updatedAt, true)) ?></dd>
                    </dl>

                    <?php if ($currentRole->isStaff() && \App\Core\Session::hasPermission('sla.override') && !empty($impacts) && !empty($urgencies)): ?>
                        <hr style="border:0;border-top:1px solid var(--border-color);margin:1rem 0;">
                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/priority" class="form-stack">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="version" value="<?= e($ticket->version) ?>">
                            <h3 style="font-size:0.9rem;margin:0;"><?= _e('tickets.show.priority_override_heading') ?></h3>

                            <div class="form-group">
                                <label for="override-impact"><?= _e('tickets.show.meta_impact') ?></label>
                                <select id="override-impact" name="impact" class="form-control">
                                    <?php foreach ($impacts as $imp): ?>
                                        <option value="<?= e($imp->value) ?>" <?= $ticket->impact === $imp ? 'selected' : '' ?>>
                                            <?= e($imp->label()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="override-urgency"><?= _e('tickets.show.meta_urgency') ?></label>
                                <select id="override-urgency" name="urgency" class="form-control">
                                    <?php foreach ($urgencies as $urg): ?>
                                        <option value="<?= e($urg->value) ?>" <?= $ticket->urgency === $urg ? 'selected' : '' ?>>
                                            <?= e($urg->label()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="override-reason"><?= _e('tickets.show.priority_override_reason') ?></label>
                                <input type="text" id="override-reason" name="reason" class="form-control"
                                       placeholder="<?= _e('tickets.show.priority_override_placeholder') ?>" required minlength="5">
                            </div>

                            <?php if ($ticket->isSlaExempt): ?>
                                <div class="form-group" style="margin-top:0.5rem;">
                                    <label style="display:inline-flex;align-items:center;gap:0.4rem;font-size:0.85rem;cursor:pointer;">
                                        <input type="checkbox" name="enable_sla" value="1">
                                        <span><?= _e('tickets.show.priority_enable_sla_label') ?></span>
                                    </label>
                                    <small class="text-muted" style="display:block;font-size:0.75rem;"><?= _e('tickets.show.priority_enable_sla_help') ?></small>
                                </div>
                            <?php endif; ?>

                            <button type="submit" class="btn btn-outline btn-sm btn-block"><?= _e('tickets.common.save') ?></button>
                        </form>
                    <?php endif; ?>

                    <?php if ($canUseAiTriage): ?>
                        <hr style="border:0;border-top:1px solid var(--border-color);margin:0.8rem 0;">
                        <div style="font-size:0.82rem;">
                            <div class="flex-between" style="align-items:center;">
                                <span style="font-weight:600;display:inline-flex;align-items:center;gap:0.3rem;">
                                    <?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:13px;height:13px;']) ?> <?= _e('tickets.show.ai_triage_heading') ?>
                                </span>
                                <button type="button" class="btn btn-sm btn-outline" id="btn-ai-triage" data-ticket-id="<?= (int) $ticket->id ?>" style="padding:2px 7px;font-size:0.75rem;">
                                    <?= _e('tickets.show.ai_triage_btn_request') ?>
                                </button>
                            </div>
                            <div id="ai-triage-result" class="ai-triage-box" style="display:none;">
                                <div id="ai-triage-badge-line" style="margin-bottom:0.35rem;"></div>
                                <div id="ai-triage-reasoning" class="text-muted" style="font-size:0.76rem;margin-bottom:0.5rem;line-height:1.4;"></div>
                                <div style="display:flex;gap:0.35rem;">
                                    <button type="button" class="btn btn-sm btn-primary" id="btn-apply-ai-triage" data-ticket-id="<?= (int) $ticket->id ?>" data-ticket-version="<?= (int) $ticket->version ?>" style="padding:2px 8px;font-size:0.75rem;"><?= _e('tickets.show.ai_triage_btn_apply') ?></button>
                                    <button type="button" class="btn btn-sm btn-outline" data-hide-target="ai-triage-result" style="padding:2px 8px;font-size:0.75rem;"><?= _e('tickets.show.ai_triage_btn_dismiss') ?></button>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </details>

            <!-- Großstörungen & Wartungsfenster -->
            <?php
            $linkedBroadcasts = $linkedBroadcasts ?? [];
            $activeBroadcasts = $activeBroadcasts ?? [];
            ?>
            <details class="card card-collapsible">
                <summary class="card-header cursor-pointer flex-between">
                    <div class="card-summary-left">
                        <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                        <strong><?= _e('tickets.show.broadcasts_heading') ?></strong>
                    </div>
                    <div class="card-summary-right">
                        <?php if ($linkedBroadcasts !== []): ?>
                            <span class="badge badge-warning"><?= _e('tickets.show.broadcasts_linked_badge', ['count' => count($linkedBroadcasts)]) ?></span>
                        <?php endif; ?>
                    </div>
                </summary>

                <div class="card-collapsible-content">
                    <?php if ($linkedBroadcasts !== []): ?>
                        <div class="form-stack mb-md">
                            <?php foreach ($linkedBroadcasts as $lbc): ?>
                                <div class="broadcast-linked-box">
                                    <div style="display:flex;align-items:center;gap:0.4rem;margin-bottom:0.25rem;">
                                        <span class="badge <?= e($lbc->severity->badgeClass()) ?>"><?= e($lbc->severity->label()) ?></span>
                                        <span class="badge <?= e($lbc->status->badgeClass()) ?>"><?= e($lbc->status->label()) ?></span>
                                        <?php if ($lbc->pauseSla): ?>
                                            <span class="badge badge-info" title="<?= _e('tickets.show.broadcasts_sla_paused') ?>"><?= _e('tickets.show.broadcasts_sla_paused') ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <strong><?= e($lbc->title) ?></strong>
                                    <?php if ($lbc->serviceName !== null): ?>
                                        <div class="text-muted" style="font-size:0.78rem;"><?= _e('tickets.show.broadcasts_service_prefix', ['name' => $lbc->serviceName]) ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted" style="font-size:0.85rem;margin:0 0 0.75rem;"><?= _e('tickets.show.broadcasts_empty') ?></p>
                    <?php endif; ?>

                    <?php if ($currentRole->isStaff() && $activeBroadcasts !== []): ?>
                        <form method="post" action="/admin/services/broadcast/placeholder/link-ticket" class="form-stack"
                              data-broadcast-link-form="true">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="ticket_id" value="<?= e($ticket->id) ?>">
                            <input type="hidden" name="redirect_to" value="/tickets/<?= e($ticket->id) ?>">

                            <div class="form-group" style="margin-bottom:0.5rem;">
                                <label for="broadcast_select" style="font-size:0.82rem;font-weight:600;"><?= _e('tickets.show.broadcasts_link_label') ?></label>
                                <select id="broadcast_select" name="broadcast_select" class="form-control form-control-sm" required>
                                    <option value=""><?= _e('tickets.common.select_placeholder') ?></option>
                                    <?php foreach ($activeBroadcasts as $abc): ?>
                                        <option value="<?= e($abc->id) ?>"><?= e($abc->title) ?> (<?= e($abc->severity->label()) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-outline btn-sm btn-block"><?= _e('tickets.show.broadcasts_btn_link') ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            </details>

            <?php if (is_module_enabled(\App\Enums\SystemModule::PROBLEM_MANAGEMENT)): ?>
                <!-- Problem Management & Ursachenanalyse -->
                <details class="card card-collapsible" <?= ($linkedProblem ?? null) !== null ? 'open' : '' ?>>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.show.problem_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <?php if (($linkedProblem ?? null) !== null): ?>
                                <span class="badge <?= e($linkedProblem->status->badgeClass()) ?>"><?= e($linkedProblem->problemNumber) ?></span>
                            <?php else: ?>
                                <span class="badge badge-neutral" style="font-size:0.75rem;"><?= _e('tickets.show.problem_none_badge') ?></span>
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
                                    <strong><?= _e('tickets.show.problem_workaround') ?></strong>
                                    <div style="white-space:pre-wrap;margin-top:0.25rem;"><?= e($linkedProblem->workaround) ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if ($currentRole->isStaff() && \App\Core\Session::hasPermission('problem.link_incident')): ?>
                                <form method="post" action="/tickets/<?= e($ticket->id) ?>/unlink-problem" data-confirm="<?= _e('tickets.show.problem_unlink_confirm') ?>" data-confirm-title="<?= _e('tickets.show.problem_unlink_title') ?>">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="problem_id" value="<?= e($linkedProblem->id) ?>">
                                    <button type="submit" class="btn btn-outline btn-xs text-danger" style="width:100%;">
                                        <?= svg_icon('x') ?> <?= _e('tickets.show.problem_unlink_btn') ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="text-muted" style="font-size:0.82rem;margin:0 0 0.6rem 0;">
                                <?= _e('tickets.show.problem_empty') ?>
                            </p>
                            <?php if ($currentRole->isStaff() && (\App\Core\Session::hasPermission('problem.create') || \App\Core\Session::hasPermission('problem.link_incident'))): ?>
                                <div style="display:flex;flex-direction:column;gap:0.4rem;">
                                    <?php if (\App\Core\Session::hasPermission('problem.create')): ?>
                                        <a href="/problems/create?incident_id=<?= e($ticket->id) ?>" class="btn btn-outline btn-xs" style="text-align:center;display:flex;align-items:center;justify-content:center;gap:0.3rem;">
                                            <?= svg_icon('plus') ?> <?= _e('tickets.show.problem_create_btn') ?>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (\App\Core\Session::hasPermission('problem.link_incident')): ?>
                                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/link-problem" style="display:flex;gap:0.3rem;margin-top:0.2rem;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="text" name="problem_number" placeholder="<?= _e('tickets.show.problem_link_placeholder') ?>" class="form-control form-control-sm" style="font-size:0.75rem;padding:0.2rem 0.4rem;" required>
                                            <button type="submit" class="btn btn-secondary btn-xs" title="<?= _e('tickets.show.problem_link_title') ?>">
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
                <!-- Großstörungs-Management (Major Incident) -->
                <details class="card card-collapsible" <?= ($majorIncident ?? null) !== null ? 'open' : '' ?>>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.show.major_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <?php if (($majorIncident ?? null) !== null): ?>
                                <span class="badge <?= e($majorIncident->currentStatus->badgeClass()) ?>"><?= e($majorIncident->currentStatus->label()) ?></span>
                            <?php else: ?>
                                <span class="badge badge-neutral" style="font-size:0.75rem;"><?= _e('tickets.show.major_none_badge') ?></span>
                            <?php endif; ?>
                        </div>
                    </summary>

                    <div class="card-collapsible-content">
                        <?php if (($majorIncident ?? null) !== null): ?>
                            <div style="font-size:0.85rem;margin-bottom:0.6rem;">
                                <strong><?= _e('tickets.show.major_impact_label') ?></strong>
                                <div style="white-space:pre-wrap;margin-top:0.25rem;"><?= e($majorIncident->businessImpact) ?></div>
                            </div>
                            <div style="font-size:0.82rem;color:var(--text-muted);margin-bottom:0.6rem;">
                                <?= _e('tickets.show.major_commander_label') ?> <strong><?= e($majorIncident->commanderName ?? __('tickets.show.major_banner_user_fallback', ['id' => $majorIncident->commanderUserId])) ?></strong><br>
                                <?= _e('tickets.show.major_started_on', ['datetime' => format_datetime($majorIncident->startedAt)]) ?>
                            </div>
                            <div style="display:flex;gap:0.4rem;flex-direction:column;">
                                <a href="/major-incidents/<?= e($majorIncident->id) ?>/war-room" class="btn btn-danger btn-xs" style="text-align:center;display:flex;align-items:center;justify-content:center;gap:0.3rem;">
                                    <?= svg_icon('zap') ?> <?= _e('tickets.show.major_war_room_btn') ?>
                                </a>
                                <a href="/major-incidents/<?= e($majorIncident->id) ?>/pir" class="btn btn-outline btn-xs" style="text-align:center;display:flex;align-items:center;justify-content:center;gap:0.3rem;">
                                    <?= svg_icon('file-text') ?> <?= _e('tickets.show.major_pir_btn') ?>
                                </a>
                            </div>
                        <?php else: ?>
                            <p class="text-muted" style="font-size:0.82rem;margin:0 0 0.6rem 0;">
                                <?= _e('tickets.show.major_empty') ?>
                            </p>
                            <?php if ($currentRole->isStaff() && \App\Core\Session::hasPermission('major_incident.declare')): ?>
                                <button type="button" class="btn btn-danger btn-xs btn-block" data-toggle-target="declare-major-form" style="display:flex;align-items:center;justify-content:center;gap:0.3rem;">
                                    <?= svg_icon('zap') ?> <?= _e('tickets.show.major_declare_toggle_btn') ?>
                                </button>
                                <form id="declare-major-form" method="post" action="/tickets/<?= e($ticket->id) ?>/declare-major" class="declare-major-form" style="display:none;">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <div class="form-group mb-sm">
                                        <label style="font-size:0.75rem;font-weight:600;"><?= _e('tickets.show.major_impact_field') ?></label>
                                        <textarea name="business_impact" rows="2" class="form-control form-control-sm" style="font-size:0.78rem;" placeholder="<?= _e('tickets.show.major_impact_placeholder') ?>" required></textarea>
                                    </div>
                                    <div class="form-group mb-sm">
                                        <label style="font-size:0.75rem;font-weight:600;"><?= _e('tickets.show.major_bridge_field') ?></label>
                                        <input type="url" name="bridge_url" class="form-control form-control-sm" style="font-size:0.78rem;" placeholder="https://teams.microsoft.com/...">
                                    </div>
                                    <div class="form-group mb-sm">
                                        <label style="font-size:0.75rem;font-weight:600;"><?= _e('tickets.show.major_interval_field') ?></label>
                                        <select name="broadcast_interval_minutes" class="form-control form-control-sm" style="font-size:0.78rem;">
                                            <option value="15"><?= _e('tickets.show.major_interval_15') ?></option>
                                            <option value="30" selected><?= _e('tickets.show.major_interval_30') ?></option>
                                            <option value="60"><?= _e('tickets.show.major_interval_60') ?></option>
                                        </select>
                                    </div>
                                    <div style="display:flex;flex-direction:column;gap:0.3rem;margin-bottom:0.6rem;font-size:0.75rem;">
                                        <label style="display:flex;align-items:center;gap:0.3rem;">
                                            <input type="checkbox" name="sync_status_page" value="1" checked> <?= _e('tickets.show.major_sync_status_page') ?>
                                        </label>
                                        <label style="display:flex;align-items:center;gap:0.3rem;">
                                            <input type="checkbox" name="broadcast_webhook" value="1" checked> <?= _e('tickets.show.major_broadcast_webhook') ?>
                                        </label>
                                    </div>
                                    <button type="submit" class="btn btn-danger btn-xs btn-block" data-confirm="<?= _e('tickets.show.major_declare_confirm') ?>" data-confirm-title="<?= _e('tickets.show.major_declare_confirm_title') ?>" data-confirm-btn="<?= _e('tickets.show.major_declare_confirm_btn') ?>">
                                        <?= _e('tickets.show.major_declare_submit_btn') ?>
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
                        <strong><?= _e('tickets.show.attachments_heading') ?></strong>
                    </div>
                    <div class="card-summary-right">
                        <span class="badge badge-neutral"><?= e(count($attachments)) ?></span>
                    </div>
                </summary>

                <div class="card-collapsible-content">
                    <?php if ($attachments === []): ?>
                        <p class="text-muted" style="font-size:0.85rem;margin:0;"><?= _e('tickets.show.attachments_empty') ?></p>
                    <?php else: ?>
                        <ul class="attachment-list">
                            <?php foreach ($attachments as $att): ?>
                                <li class="attachment-item">
                                    <div>
                                        <a href="/tickets/<?= e($ticket->id) ?>/attachments/<?= e($att->id) ?>" class="attachment-link">
                                            <?= svg_icon('paperclip') ?> <?= e($att->originalFilename) ?>
                                        </a>
                                        <?php if ($att->isInternal): ?>
                                            <span class="badge badge-internal"><?= _e('tickets.common.internal_badge') ?></span>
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

    <!-- Fixe Aktions-Fußzeile (Sticky Action Bar & 1-Klick-Makros) -->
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
                                <?= svg_icon('edit') ?> <?= _e('tickets.show.drawer_status_heading') ?>
                            </h4>
                            <button type="button" class="btn btn-outline btn-sm" id="btn-close-status-drawer" title="<?= _e('tickets.common.close') ?>">&times; <?= _e('tickets.common.close') ?></button>
                        </div>

                        <div class="form-group" id="resolution-summary-group" style="margin-bottom:0.75rem;">
                            <label for="resolution_summary" style="font-weight:600;font-size:0.85rem;">
                                <?= _e('tickets.show.drawer_resolution_label') ?> <span id="resolution-required-asterisk" class="text-danger" style="display:none;">*</span>
                            </label>
                            <textarea form="form-sticky-status" id="resolution_summary" name="resolution_summary" rows="2" class="form-control"
                                      placeholder="<?= _e('tickets.show.drawer_resolution_placeholder') ?>"><?= e($ticket->resolutionSummary ?? '') ?></textarea>
                            <?php if ($canUseAiKbDraft && !empty($ticket->resolutionSummary)): ?>
                                <div style="margin-top:0.35rem;">
                                    <button type="button" class="btn btn-sm btn-outline" id="btn-ai-kb-draft" data-ticket-id="<?= (int) $ticket->id ?>" style="padding:2px 8px;font-size:0.75rem;display:inline-flex;align-items:center;gap:0.3rem;">
                                        <?= svg_icon('book-open', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> <?= _e('tickets.show.drawer_ai_kb_btn') ?>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="form-group" style="margin-bottom:0.75rem;">
                            <label for="status_comment" style="font-weight:600;font-size:0.85rem;">
                                <?= _e('tickets.show.drawer_comment_label') ?> <span id="comment-required-asterisk" class="text-danger" style="display:none;">*</span>
                            </label>
                            <textarea form="form-sticky-status" id="status_comment" name="comment" rows="2" class="form-control"
                                      placeholder="<?= _e('tickets.show.drawer_comment_placeholder') ?>"></textarea>
                        </div>

                        <?php if ($currentRole->isStaff()): ?>
                            <div class="form-group" style="margin-bottom:0.75rem;">
                                <label style="font-weight:normal;display:flex;align-items:center;gap:0.4rem;font-size:0.85rem;">
                                    <input form="form-sticky-status" type="checkbox" name="is_internal_comment" value="1">
                                    <?= _e('tickets.show.drawer_internal_checkbox') ?>
                                </label>
                            </div>
                        <?php endif; ?>

                        <div style="display:flex;justify-content:flex-end;gap:0.5rem;">
                            <button type="button" class="btn btn-outline btn-sm" id="btn-cancel-status-drawer"><?= _e('tickets.common.cancel') ?></button>
                            <button type="submit" form="form-sticky-status" class="btn btn-primary btn-sm"><?= _e('tickets.show.drawer_status_submit') ?></button>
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
                                    <?= svg_icon('corner-up-right') ?> <?= _e('tickets.show.drawer_transfer_heading') ?>
                                </h4>
                                <button type="button" class="btn btn-outline btn-sm" id="btn-close-transfer-drawer" title="<?= _e('tickets.common.close') ?>">&times; <?= _e('tickets.common.close') ?></button>
                            </div>

                            <div style="display:grid;grid-template-columns:1fr 2fr;gap:1rem;align-items:start;">
                                <div class="form-group" style="margin:0;">
                                    <label for="target_service_center_id" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_transfer_target_label') ?></label>
                                    <select id="target_service_center_id" name="target_service_center_id" class="form-control" data-searchable="true" required>
                                        <option value=""><?= _e('tickets.common.select_placeholder') ?></option>
                                        <?php foreach ($serviceCenters as $sc): ?>
                                            <?php if ($sc->id !== $ticket->serviceCenterId): ?>
                                                <option value="<?= e($sc->id) ?>">
                                                    <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)<?= $sc->isConfidential ? _e('tickets.common.confidential_suffix') : '' ?>
                                                </option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group" style="margin:0;">
                                    <label for="transfer_reason" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_transfer_reason_label') ?></label>
                                    <textarea id="transfer_reason" name="transfer_reason" rows="2" class="form-control" required minlength="5"
                                              placeholder="<?= _e('tickets.show.drawer_transfer_reason_ph') ?>"></textarea>
                                </div>
                            </div>

                            <div style="display:flex;justify-content:flex-end;gap:0.5rem;margin-top:0.75rem;">
                                <button type="button" class="btn btn-outline btn-sm" id="btn-cancel-transfer-drawer"><?= _e('tickets.common.cancel') ?></button>
                                <button type="submit" class="btn btn-primary btn-sm" data-confirm="<?= _e('tickets.show.drawer_transfer_confirm') ?>" data-confirm-title="<?= _e('tickets.show.drawer_transfer_confirm_title') ?>" data-confirm-type="warning" data-confirm-btn="<?= _e('tickets.show.drawer_transfer_btn') ?>">
                                    <?= _e('tickets.show.drawer_transfer_btn') ?>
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
                                    <?= svg_icon('rotate-ccw') ?> <?= _e('tickets.show.sticky_status_label') ?>
                                </div>

                                <select id="next-status" name="status" class="form-control form-control-sm" required style="width:auto;min-width:170px;">
                                    <?php foreach ($allowedNextStatuses as $nextStatus): ?>
                                        <option value="<?= e($nextStatus->value) ?>"
                                                data-requires-resolution="<?= $nextStatus->requiresResolutionSummary() ? '1' : '0' ?>"
                                                data-requires-comment="<?= $nextStatus->pausesSla() || ($ticket->status === TicketStatus::RESOLVED && $nextStatus === TicketStatus::IN_PROGRESS) ? '1' : '0' ?>">
                                            &rarr; <?= e($nextStatus->label()) ?>
                                            <?= $nextStatus->pausesSla() ? _e('tickets.show.sticky_status_paused_suffix') : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <button type="button" id="btn-toggle-status-details" class="btn btn-outline btn-sm" title="<?= _e('tickets.show.sticky_details_title') ?>">
                                    <?= svg_icon('edit') ?> <?= _e('tickets.show.sticky_details_btn') ?> <?= svg_icon('chevron-down') ?>
                                </button>

                                <button type="submit" class="btn btn-primary btn-sm">
                                    <?= _e('tickets.show.sticky_status_submit') ?>
                                </button>
                            </form>
                        <?php endif; ?>

                        <?php if ($canTransferSc): ?>
                            <?php if ($canChangeStatus): ?>
                                <div class="ticket-sticky-divider"></div>
                            <?php endif; ?>
                            <button type="button" class="btn btn-outline btn-sm" id="btn-toggle-transfer-sc" title="<?= _e('tickets.show.sticky_transfer_title') ?>">
                                <?= svg_icon('corner-up-right') ?> <?= _e('tickets.show.sticky_transfer_btn') ?> <?= svg_icon('chevron-down') ?>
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
                                    <?= svg_icon('user') ?> <?= _e('tickets.show.sticky_assign_label') ?>
                                </div>

                                <select id="assigned_agent_id" name="assigned_agent_id" class="form-control form-control-sm" data-searchable="true" style="width:auto;min-width:170px;">
                                    <option value=""><?= _e('tickets.common.unassigned') ?></option>
                                    <?php foreach ($assignableStaff as $staffUser): ?>
                                        <option value="<?= e($staffUser->id) ?>" <?= $ticket->assignedAgentId === $staffUser->id ? 'selected' : '' ?>>
                                            <?= e($staffUser->fullName()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <button type="submit" class="btn btn-outline btn-sm"><?= _e('tickets.show.sticky_assign_btn') ?></button>

                                <?php if ($ticket->assignedAgentId !== $currentUserId && $currentUserId > 0): ?>
                                    <button type="button" id="btn-assign-to-me" class="btn btn-outline btn-sm" title="<?= _e('tickets.show.sticky_assign_me_title') ?>" data-user-id="<?= e($currentUserId) ?>">
                                        <?= svg_icon('check') ?> <?= _e('tickets.show.sticky_assign_me_btn') ?>
                                    </button>
                                <?php endif; ?>
                            </form>
                        <?php endif; ?>

                        <?php if ($canExecuteMacro): ?>
                            <?php if ($canAssign): ?>
                                <div class="ticket-sticky-divider"></div>
                            <?php endif; ?>
                            <form method="post" action="/tickets/<?= e($ticket->id) ?>/apply-macro" id="form-sticky-macro" class="ticket-sticky-actions-group" data-confirm="<?= _e('tickets.show.sticky_macro_confirm') ?>" data-confirm-title="<?= _e('tickets.show.sticky_macro_confirm_title') ?>" data-confirm-type="primary" data-confirm-btn="<?= _e('tickets.show.sticky_macro_confirm_btn') ?>">
                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                <div class="ticket-sticky-label" title="<?= _e('tickets.show.sticky_macro_title') ?>">
                                    <?= svg_icon('zap') ?> <?= _e('tickets.show.sticky_macro_label') ?>
                                </div>
                                <select name="macro_id" id="sticky-macro-select" class="form-control form-control-sm" data-searchable="true" required style="width:auto;min-width:170px;">
                                    <option value=""><?= _e('tickets.show.sticky_macro_select') ?></option>
                                    <?php foreach ($availableMacros as $macroItem): ?>
                                        <option value="<?= e($macroItem->id) ?>" title="<?= e($macroItem->description ?? '') ?>">
                                            <?= _e('tickets.show.sticky_macro_steps', ['name' => $macroItem->name, 'count' => count($macroItem->actions)]) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-outline btn-sm">
                                    <?= _e('tickets.show.sticky_macro_btn') ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($canUseAiKbDraft): ?>
<!-- Modal für Wissensartikel-Entwurf (KB) -->
<div id="dialog-ai-kb-draft" class="dialog-backdrop kb-draft-modal" style="display:none;">
    <div class="card kb-draft-dialog">
        <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color);padding:0.85rem 1.25rem;">
            <div style="display:flex;align-items:center;gap:0.4rem;">
                <span class="text-primary"><?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:16px;height:16px;']) ?></span>
                <strong style="font-size:1rem;"><?= _e('tickets.show.ai_kb_modal_title') ?></strong>
            </div>
            <button type="button" class="btn btn-outline btn-sm" data-close-ai-kb-modal="true">&times;</button>
        </div>
        <form method="post" action="/kb" style="padding:1.25rem;">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <input type="hidden" name="is_public" value="0">

            <div class="alert alert-info" style="font-size:0.82rem;padding:0.5rem 0.75rem;margin-bottom:1rem;">
                <strong><?= _e('tickets.show.ai_kb_modal_notice_prefix') ?></strong> <?= _e('tickets.show.ai_kb_modal_notice_before') ?> <strong><?= _e('tickets.show.ai_kb_modal_notice_bold') ?></strong> <?= _e('tickets.show.ai_kb_modal_notice_after') ?>
            </div>

            <div class="form-group mb-md">
                <label for="kb-draft-title" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.ai_kb_modal_title_label') ?></label>
                <input type="text" id="kb-draft-title" name="title" class="form-control" required>
            </div>

            <div class="form-group mb-md">
                <label for="kb-draft-category" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.ai_kb_modal_category_label') ?></label>
                <input type="text" id="kb-draft-category" name="category" class="form-control" value="<?= _e('tickets.show.ai_kb_modal_category_default') ?>" required>
            </div>

            <div class="form-group mb-md">
                <label for="kb-draft-content" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.ai_kb_modal_content_label') ?></label>
                <textarea id="kb-draft-content" name="content" rows="10" class="form-control text-mono" style="font-size:0.85rem;" required></textarea>
            </div>

            <div style="display:flex;justify-content:flex-end;gap:0.5rem;">
                <button type="button" class="btn btn-outline btn-sm" data-close-ai-kb-modal="true"><?= _e('tickets.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary btn-sm"><?= _e('tickets.show.ai_kb_modal_submit') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
