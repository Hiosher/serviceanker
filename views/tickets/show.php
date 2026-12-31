<?php
declare(strict_types=1);
use App\DTOs\SlaMetricsDto;
use App\DTOs\TicketCustomFieldsViewDto;
use App\DTOs\TicketFollowUpConfigDto;
use App\DTOs\TicketReclassificationEligibilityDto;
use App\Enums\ApprovalStatus;
use App\Enums\ChangePhase;
use App\Enums\TicketCollaborationStatus;
use App\Enums\TicketCollaborationTargetType;
use App\Enums\TicketFollowUpStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\UserRole;
use App\Enums\WorkflowApproverSource;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCenter;
use App\Models\SlaPause;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\TicketAttachment;
use App\Models\TicketCollaboration;
use App\Models\TicketComment;
use App\Models\TicketEmail;
use App\Models\TicketFollowUp;
use App\Models\TicketNumberAlias;
use App\Models\TicketSubtask;
use App\Models\TicketWorkflowStep;
use App\Models\User;

/**
 * @var Ticket $ticket
 * @var ?ServiceCatalogItem $catalogItem
 * @var ?TicketCustomFieldsViewDto $formattedCustomFields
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
$hasStaffCenterAccess = $hasStaffCenterAccess ?? $currentRole->isStaff();
$isReadOnly           = $currentRole->isReadOnly() || is_revisor();
$canWorkTicket        = !$isReadOnly && $hasStaffCenterAccess && \App\Core\Session::hasPermission('ticket.work');
$canSendTicketEmail   = !$isReadOnly && $hasStaffCenterAccess && \App\Core\Session::hasPermission('ticket.email.send');
$canUseAiSummary = $canWorkTicket && !empty($aiAvailability['summary']);
$canUseAiReply   = $canSendTicketEmail && !empty($aiAvailability['reply']);
$canUseAiTriage  = $canWorkTicket && !empty($aiAvailability['triage']);
$canUseAiKbDraft = $canWorkTicket && !empty($aiAvailability['kb_draft']);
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
$followUpConfig       = ($followUpConfig ?? null) instanceof TicketFollowUpConfigDto
    ? $followUpConfig
    : new TicketFollowUpConfigDto(true, '09:00', true, true, false);
$activeFollowUp       = ($activeFollowUp ?? null) instanceof TicketFollowUp ? $activeFollowUp : null;
$followUpHistory      = is_array($followUpHistory ?? null) ? $followUpHistory : [];
$followUpPresets      = is_array($followUpPresets ?? null) ? $followUpPresets : [];
$canViewFollowUp      = !empty($canViewFollowUp) && $followUpConfig->enabled;
$canManageFollowUp    = !empty($canManageFollowUp) && $followUpConfig->enabled;
$activeFollowUpLocalInput = '';
if ($activeFollowUp !== null) {
    $fuDisplayTzName = (string) \App\Core\Env::get('APP_DISPLAY_TIMEZONE', 'Europe/Berlin');
    try {
        $fuDisplayTz = new \DateTimeZone($fuDisplayTzName);
    } catch (\Throwable) {
        $fuDisplayTz = new \DateTimeZone('Europe/Berlin');
    }
    $activeFollowUpLocalInput = $activeFollowUp->dueAt->setTimezone($fuDisplayTz)->format('Y-m-d\TH:i');
} elseif (isset($followUpPresets[2]['due_at_local_input'])) {
    $activeFollowUpLocalInput = (string) $followUpPresets[2]['due_at_local_input'];
}
$emailsByCommentId    = $emailsByCommentId ?? [];
$cannedResponses            = $cannedResponses ?? [];
$availableMacros            = $availableMacros ?? [];
$decidableApprovalIds        = $decidableApprovalIds ?? [];
$regularDecidableApprovalIds = $regularDecidableApprovalIds ?? $decidableApprovalIds;
$overrideApprovalIds         = $overrideApprovalIds ?? [];
$collaborations             = $collaborations ?? [];
$myOpenCollaborations       = $myOpenCollaborations ?? [];
$isActiveCollaborator       = $isActiveCollaborator ?? false;
$isActiveApprover           = $isActiveApprover ?? false;
$canCollaborate             = $canCollaborate ?? false;
$canRequestApproval         = $canRequestApproval ?? false;
$isConfidentialCenter       = $isConfidentialCenter ?? false;
$allActiveUsers             = $allActiveUsers ?? [];
$activeCustomGroups         = $activeCustomGroups ?? [];
$activeOrgPositions         = $activeOrgPositions ?? [];
$ldapGroupNames             = $ldapGroupNames ?? [];
$requesterSupervisorPreview = $requesterSupervisorPreview ?? null;
$hasPendingApprovals        = $hasPendingApprovals ?? false;
$ticketAliases              = $ticketAliases ?? [];
$reclassificationEligibility = ($reclassificationEligibility ?? null) instanceof TicketReclassificationEligibilityDto
    ? $reclassificationEligibility
    : null;
$canReclassifyPermission    = !empty($canReclassifyPermission) && !$isReadOnly;
$canReclassify              = !empty($canReclassify) && !$isReadOnly;
$reclassificationCategories = $reclassificationCategories ?? [];
$reclassificationCatalogItems = $reclassificationCatalogItems ?? [];
$linkedChanges              = $linkedChanges ?? [];
$canViewChanges             = !empty($canViewChanges);
$canCreateChange            = !empty($canCreateChange) && !$isReadOnly;

$currentUserId         = (int) (\App\Core\Session::get('user_id') ?? (\App\Core\Session::get('user')['id'] ?? 0));
$coRequesters          = $coRequesters ?? [];
$isPrimaryRequester    = !empty($isPrimaryRequester) || ($currentUserId > 0 && $ticket->requesterId === $currentUserId);
$isCoRequester         = !empty($isCoRequester);
$isAnyRequester        = $isPrimaryRequester || $isCoRequester;
$blockedRequesterIds   = [$ticket->requesterId => true];
if ($ticket->createdByUserId !== null) {
    $blockedRequesterIds[$ticket->createdByUserId] = true;
}
foreach ($coRequesters as $crBlocked) {
    $blockedRequesterIds[$crBlocked->userId] = true;
}
$canSeeInternalContext = $hasStaffCenterAccess || $isActiveCollaborator || $isActiveApprover;

$myOpenCollabIds = [];
foreach ($myOpenCollaborations as $myCollab) {
    $myOpenCollabIds[$myCollab->id] = true;
}

$openCollabCount      = 0;
$completedCollabCount = 0;
foreach ($collaborations as $cItem) {
    if ($cItem->status === TicketCollaborationStatus::OPEN) {
        $openCollabCount++;
    } elseif ($cItem->status === TicketCollaborationStatus::COMPLETED) {
        $completedCollabCount++;
    }
}
$activeCollabCount = $openCollabCount + $completedCollabCount;

$linkedWorkflowApprovalIds = [];
foreach ($workflowSteps as $wsCheck) {
    if ($wsCheck->stepType === \App\Enums\WorkflowStepType::APPROVAL && $wsCheck->linkedEntityId !== null) {
        $linkedWorkflowApprovalIds[$wsCheck->linkedEntityId] = true;
    }
}
$standaloneApprovals = [];
foreach ($approvals as $apprItem) {
    if (!isset($linkedWorkflowApprovalIds[$apprItem->id])) {
        $standaloneApprovals[] = $apprItem;
    }
}

$isCannedMacrosModuleEnabled = is_module_enabled(\App\Enums\SystemModule::CANNED_RESPONSES_MACROS);
$cannedResponsesJson = ($hasStaffCenterAccess && $isCannedMacrosModuleEnabled && !empty($cannedResponses))
    ? json_encode($cannedResponses, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)
    : null;

$formattedCustomFields = ($formattedCustomFields ?? null) instanceof TicketCustomFieldsViewDto
    ? $formattedCustomFields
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
     data-collision-enabled="<?= $canWorkTicket ? '1' : '0' ?>"
     <?= $cannedResponsesJson !== null ? 'data-canned-responses="' . e($cannedResponsesJson) . '"' : '' ?>>

    <div id="ticket-live-alerts" class="ticket-live-alerts-sticky">
        <div id="collision-banner" class="alert alert-warning ticket-live-alert-banner" style="display:none;" role="status" aria-live="polite">
            <?= svg_icon('users', ['class' => 'icon']) ?>
            <div class="ticket-live-alert-body">
                <span>
                    <strong><?= _e('tickets.show.collision_notice_prefix') ?></strong>
                    <span id="collision-banner-text"></span>
                </span>
            </div>
        </div>

        <div id="outdated-banner" class="alert alert-error ticket-live-alert-banner" style="display:none;" role="alert">
            <?= svg_icon('warning', ['class' => 'icon']) ?>
            <div class="ticket-live-alert-body">
                <span>
                    <strong><?= _e('tickets.show.outdated_conflict_prefix') ?></strong>
                    <?= _e('tickets.show.outdated_conflict_text') ?>
                </span>
                <a href="/tickets/<?= e($ticket->id) ?>" class="btn btn-outline btn-sm"><?= _e('tickets.show.btn_refresh') ?></a>
            </div>
        </div>
    </div>

    <?php if (!empty($regularDecidableApprovalIds) || !empty($myOpenCollaborations)): ?>
        <div class="ticket-focus-banner-stack mb-lg" id="ticket-personal-focus-banner">
            <?php if (!empty($regularDecidableApprovalIds)): ?>
                <div class="alert alert-warning ticket-focus-banner" role="status">
                    <div class="ticket-focus-banner-main">
                        <span class="ticket-focus-banner-icon"><?= svg_icon('shield', ['class' => 'icon']) ?></span>
                        <div>
                            <strong><?= _e('tickets.show.focus_approval_title') ?></strong>
                            <div class="ticket-focus-banner-desc"><?= _e('tickets.show.focus_approval_desc', ['count' => count($regularDecidableApprovalIds)]) ?></div>
                        </div>
                    </div>
                    <div class="ticket-focus-banner-actions">
                        <a href="#ticket-approvals-section" class="btn btn-primary btn-sm">
                            <?= svg_icon('check', ['class' => 'icon']) ?> <?= _e('tickets.show.focus_approval_cta') ?>
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($myOpenCollaborations)): ?>
                <div class="alert alert-info ticket-focus-banner" role="status">
                    <div class="ticket-focus-banner-main">
                        <span class="ticket-focus-banner-icon"><?= svg_icon('users', ['class' => 'icon']) ?></span>
                        <div>
                            <strong><?= _e('tickets.show.focus_collab_title') ?></strong>
                            <div class="ticket-focus-banner-desc">
                                <?php foreach ($myOpenCollaborations as $focusCollab): ?>
                                    <div class="ticket-focus-collab-note">
                                        <span class="badge <?= e($focusCollab->targetType->badgeClass()) ?>"><?= e($focusCollab->targetDisplayName()) ?></span>
                                        <span><?= e($focusCollab->requestNote) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <div class="ticket-focus-banner-actions">
                        <?php if (!$isReadOnly || $isActiveCollaborator): ?>
                            <a href="#form-ticket-comment" class="btn btn-outline btn-sm">
                                <?= svg_icon('edit', ['class' => 'icon']) ?> <?= _e('tickets.show.focus_collab_note_cta') ?>
                            </a>
                        <?php endif; ?>
                        <a href="#ticket-collaborations-card" class="btn btn-primary btn-sm">
                            <?= svg_icon('check-circle', ['class' => 'icon']) ?> <?= _e('tickets.show.focus_collab_complete_cta') ?>
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (($majorIncident ?? null) !== null): ?>
        <?php $canAccessMajorWarRoom = $hasStaffCenterAccess && \App\Core\Session::hasPermission('major_incident.view'); ?>
        <div class="alert alert-danger major-incident-banner mb-lg">
            <div style="display:flex;align-items:center;gap:0.75rem;">
                <span class="text-danger" style="font-size:1.75rem;line-height:1;"><?= svg_icon('zap', ['style' => 'width:28px;height:28px;']) ?></span>
                <div>
                    <strong class="major-incident-banner-title"><?= _e('tickets.show.major_banner_title') ?></strong>
                    <div class="major-incident-banner-meta">
                        <?= _e('tickets.show.major_banner_status') ?> <strong><?= e($majorIncident->currentStatus->label()) ?></strong> |
                        <?= _e('tickets.show.major_banner_commander') ?> <strong><?= e($majorIncident->commanderName ?? __('tickets.show.major_banner_user_fallback', ['id' => $majorIncident->commanderUserId])) ?></strong>
                        <?php if ($canAccessMajorWarRoom && !empty($majorIncident->bridgeUrl) && \App\Core\UrlSafetyValidator::isSafeHttpUrl($majorIncident->bridgeUrl)): ?>
                            | <a href="<?= safe_href($majorIncident->bridgeUrl) ?>" target="_blank" rel="noopener noreferrer" class="major-incident-bridge-link"><?= _e('tickets.show.major_banner_bridge') ?> <?= svg_icon('arrow-right') ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php if ($canAccessMajorWarRoom): ?>
                <div style="display:flex;gap:0.5rem;">
                    <a href="/major-incidents/<?= e($majorIncident->id) ?>/war-room" class="btn btn-danger btn-sm" style="font-weight:600;display:inline-flex;align-items:center;gap:0.4rem;">
                        <?= svg_icon('zap') ?> <?= _e('tickets.show.major_banner_war_room') ?>
                    </a>
                </div>
            <?php endif; ?>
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
                            <?php if (!empty($ticketAliases)): ?>
                                <?php
                                $latestAlias = $ticketAliases[0];
                                $allAliasNums = array_map(static fn(TicketNumberAlias $a): string => $a->aliasNumber, $ticketAliases);
                                $aliasTooltip = __('tickets.reclassify.alias_badge_tooltip', ['numbers' => implode(', ', $allAliasNums)]);
                                ?>
                                <span class="badge badge-neutral text-mono ticket-alias-badge" title="<?= e($aliasTooltip) ?>">
                                    <?= svg_icon('refresh-cw', ['class' => 'icon']) ?>
                                    <?= _e('tickets.reclassify.alias_badge', ['number' => $latestAlias->aliasNumber]) ?>
                                    <?php if (count($ticketAliases) > 1): ?>
                                        (+<?= (int) (count($ticketAliases) - 1) ?>)
                                    <?php endif; ?>
                                </span>
                            <?php endif; ?>
                            <?php $status = $ticket->status; require dirname(__DIR__) . '/partials/status_badge.php'; ?>
                        </div>
                        <h2 style="font-size:1.25rem;"><?= e($ticket->title) ?></h2>
                    </div>
                    <a href="/tickets" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('tickets.common.back') ?></a>
                </div>

                <div class="ticket-description-box">
                    <div class="text-muted" style="font-size:0.8rem;margin-bottom:0.4rem;">
                        <?= _e('tickets.show.reported_by_prefix') ?> <strong><?= e($ticket->requesterName) ?></strong>
                        <?php if ($ticket->requesterDepartment !== null): ?>
                            (<?= e($ticket->requesterDepartment) ?>)
                        <?php endif; ?>
                        <?= _e('tickets.show.reported_on', ['datetime' => format_datetime($ticket->createdAt, true)]) ?>
                        <?php if ($ticket->isCreatedOnBehalf() && $ticket->createdByName !== null): ?>
                            <span class="badge badge-neutral ticket-on-behalf-badge">
                                <?= svg_icon('users') ?>
                                <?= _e('tickets.co_requesters.created_on_behalf_badge', [
                                    'creator'   => $ticket->createdByName,
                                    'requester' => $ticket->requesterName,
                                ]) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="ticket-body-text"><?= nl2br(e($ticket->description)) ?></div>

                    <?php if ($canSendTicketEmail && ($initialInboundEmail !== null || $ticket->externalMessageId !== null)): ?>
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
                <?php if ($hasStaffCenterAccess && ($canUseAiSummary || $ticket->aiSummary !== null)): ?>
                    <div class="card ai-summary-card mt-md mb-md p-none" id="ai-summary-card">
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
                            <small class="text-muted form-hint" id="ai-summary-time" style="font-size: 0.72rem; margin-top: 0.2rem;">
                                <?php if ($ticket->aiSummaryGeneratedAt !== null): ?>
                                    <?= _e('tickets.show.ai_summary_timestamp', ['datetime' => format_datetime($ticket->aiSummaryGeneratedAt)]) ?>
                                <?php endif; ?>
                            </small>
                        </div>
                    </div>
                <?php endif; ?>

                <?php $intakeSnap = $ticket->intakeSnapshot; ?>
                <?php if ($intakeSnap !== null): ?>
                    <?php
                    $canLinkSnapshotCi = $intakeSnap->ciId !== null && (
                        $hasStaffCenterAccess
                        || is_revisor()
                        || \App\Core\Session::hasPermission('cmdb.view')
                        || \App\Core\Session::hasPermission('cmdb.manage')
                    );
                    ?>
                    <div class="mt-lg" id="ticket-intake-snapshot">
                        <h3 class="custom-fields-heading"><?= _e('tickets.show.intake_snapshot_heading') ?></h3>
                        <div class="custom-fields-grid">
                            <div class="custom-field-item">
                                <span class="custom-field-label"><?= _e('tickets.show.intake_snapshot_impact_label') ?></span>
                                <span class="custom-field-value"><?= e($intakeSnap->impactAnswerLabel()) ?></span>
                            </div>
                            <div class="custom-field-item">
                                <span class="custom-field-label"><?= _e('tickets.show.intake_snapshot_urgency_label') ?></span>
                                <span class="custom-field-value"><?= e($intakeSnap->urgencyAnswerLabel()) ?></span>
                            </div>
                            <?php if ($intakeSnap->intakeAreaName !== null): ?>
                                <div class="custom-field-item">
                                    <span class="custom-field-label"><?= _e('tickets.show.intake_snapshot_area_label') ?></span>
                                    <span class="custom-field-value"><?= e($intakeSnap->intakeAreaName) ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if ($intakeSnap->catalogItemName !== null): ?>
                                <div class="custom-field-item">
                                    <span class="custom-field-label"><?= _e('tickets.show.intake_snapshot_template_label') ?></span>
                                    <span class="custom-field-value"><?= e($intakeSnap->catalogItemName) ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if ($intakeSnap->ciName !== null): ?>
                                <div class="custom-field-item">
                                    <span class="custom-field-label"><?= _e('tickets.show.intake_snapshot_ci_label') ?></span>
                                    <span class="custom-field-value">
                                        <?php if ($canLinkSnapshotCi): ?>
                                            <a href="/cmdb/<?= (int) $intakeSnap->ciId ?>"><?= e($intakeSnap->ciName) ?></a>
                                        <?php else: ?>
                                            <?= e($intakeSnap->ciName) ?>
                                        <?php endif; ?>
                                        <?php if ($intakeSnap->ciNumber !== null): ?>
                                            <span class="text-mono text-muted"> (<?= e($intakeSnap->ciNumber) ?>)</span>
                                        <?php endif; ?>
                                        <?php if ($intakeSnap->ciLocation !== null): ?>
                                            <span class="text-muted"> · <?= e($intakeSnap->ciLocation) ?></span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                            <?php if ($intakeSnap->requesterLocation !== null): ?>
                                <div class="custom-field-item">
                                    <span class="custom-field-label"><?= _e('tickets.show.intake_snapshot_requester_location_label') ?></span>
                                    <span class="custom-field-value">
                                        <?= svg_icon('map-pin', ['class' => 'icon']) ?> <?= e($intakeSnap->requesterLocation) ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php
                $displayCustomFields = $formattedCustomFields?->fields;
                $customFieldsContext = $formattedCustomFields !== null
                    ? $formattedCustomFields->contextLabel
                    : $ticket->catalogItemName;
                $hasCustomFieldsToShow = ($displayCustomFields !== null && $displayCustomFields !== [])
                    || ($displayCustomFields === null && $ticket->customFields !== null && $ticket->customFields !== []);
                ?>
                <?php if ($hasCustomFieldsToShow): ?>
                    <div class="mt-lg">
                        <h3 class="custom-fields-heading">
                            <?= $ticket->isServiceRequest()
                                ? _e('tickets.show.custom_fields_heading')
                                : _e('tickets.show.custom_fields_original_heading') ?>
                            <?php if ($customFieldsContext !== null && $customFieldsContext !== ''): ?>
                                (<?= e($customFieldsContext) ?>)
                            <?php endif; ?>
                        </h3>
                        <div class="custom-fields-grid">
                            <?php if ($displayCustomFields !== null): ?>
                                <?php foreach ($displayCustomFields as $cfItem): ?>
                                    <div class="custom-field-item<?= $cfItem->isMultiline ? ' custom-field-item-wide' : '' ?>">
                                        <span class="custom-field-label"><?= e($cfItem->label) ?></span>
                                        <span class="custom-field-value">
                                            <?= $cfItem->isMultiline ? nl2br(e($cfItem->value)) : e($cfItem->value) ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <?php foreach ($ticket->customFields as $fieldKey => $fieldVal): ?>
                                    <?php if ($fieldVal === null || (is_string($fieldVal) && trim($fieldVal) === '')) { continue; } ?>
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
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>


                <?php if ($ticket->resolutionSummary !== null && $ticket->resolutionSummary !== ''): ?>
                    <div class="resolution-box mt-lg">
                        <strong><?= svg_icon('check-circle', ['class' => 'icon text-success']) ?> <?= _e('tickets.show.resolution_heading') ?></strong>
                        <p class="ticket-resolution-text"><?= nl2br(e($ticket->resolutionSummary)) ?></p>
                        <?php if ($ticket->resolvedAt !== null): ?>
                            <small class="text-muted">
                                <?= _e('tickets.show.resolved_on', ['datetime' => format_datetime($ticket->resolvedAt, true)]) ?>
                            </small>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($canViewFollowUp && $activeFollowUp !== null && $activeFollowUp->isDue()): ?>
                    <div class="ticket-follow-up-banner is-due mt-md" role="status">
                        <div class="ticket-follow-up-banner-body">
                            <div class="ticket-follow-up-banner-title">
                                <?= svg_icon('clock', ['class' => 'icon text-danger']) ?>
                                <strong><?= _e('tickets.follow_up.banner_due_title', ['datetime' => format_datetime($activeFollowUp->dueAt)]) ?></strong>
                                <span class="badge badge-danger"><?= _e('tickets.follow_up.badge_due') ?></span>
                            </div>
                            <?php if ($activeFollowUp->note !== null): ?>
                                <div class="text-sm"><?= e($activeFollowUp->note) ?></div>
                            <?php endif; ?>
                            <div class="text-xs text-muted"><?= _e('tickets.follow_up.banner_due_hint') ?></div>
                        </div>
                        <?php if ($canManageFollowUp): ?>
                            <div class="ticket-follow-up-banner-actions">
                                <form method="post" action="/tickets/<?= (int) $ticket->id ?>/follow-up/resolve" class="inline-form">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="mode" value="complete">
                                    <button type="submit" class="btn btn-secondary btn-sm">
                                        <?= svg_icon('check') ?> <?= _e('tickets.follow_up.btn_complete') ?>
                                    </button>
                                </form>
                                <form method="post" action="/tickets/<?= (int) $ticket->id ?>/follow-up" class="inline-form">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="quick_preset" value="tomorrow">
                                    <button type="submit" class="btn btn-outline btn-sm">
                                        <?= _e('tickets.follow_up.btn_snooze_1d') ?>
                                    </button>
                                </form>
                                <form method="post" action="/tickets/<?= (int) $ticket->id ?>/follow-up" class="inline-form">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="quick_preset" value="plus_1_week">
                                    <button type="submit" class="btn btn-outline btn-sm">
                                        <?= _e('tickets.follow_up.btn_snooze_1w') ?>
                                    </button>
                                </form>
                                <button type="button" class="btn btn-outline btn-sm" data-open-ticket-drawer="follow_up">
                                    <?= svg_icon('edit') ?> <?= _e('tickets.follow_up.btn_edit') ?>
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php
                $showAutoClosePanel = ($autoCloseStatus instanceof \App\DTOs\TicketAutoCloseStatusDto)
                    && (
                        ($ticket->status === \App\Enums\TicketStatus::RESOLVED && ($autoCloseStatus->isApplicable || $autoCloseStatus->isExempt))
                        || ($ticket->status !== \App\Enums\TicketStatus::CLOSED && $autoCloseStatus->isExempt && !empty($canToggleAutoCloseExempt))
                    );
                ?>
                <?php if ($showAutoClosePanel): ?>
                    <div class="ticket-auto-close-box mt-md <?= $autoCloseStatus->isExempt ? 'is-exempt' : ($autoCloseStatus->isBlocked() ? 'is-blocked' : '') ?>">
                        <div class="ticket-auto-close-info">
                            <div class="ticket-auto-close-headline">
                                <?= svg_icon('clock', ['class' => 'icon']) ?>
                                <?php if ($autoCloseStatus->isExempt): ?>
                                    <strong><?= _e('tickets.auto_close.banner_exempt_title') ?></strong>
                                    <span class="badge badge-warning"><?= _e('tickets.auto_close.badge_exempt') ?></span>
                                <?php elseif ($autoCloseStatus->isBlocked()): ?>
                                    <strong><?= _e('tickets.auto_close.banner_blocked_title') ?></strong>
                                    <span class="badge badge-warning"><?= _e('tickets.auto_close.badge_blocked') ?></span>
                                <?php elseif ($autoCloseStatus->scheduledCloseAt !== null): ?>
                                    <strong><?= _e('tickets.auto_close.banner_scheduled_title', ['date' => format_date($autoCloseStatus->scheduledCloseAt)]) ?></strong>
                                    <span class="badge badge-info"><?= _e('tickets.auto_close.badge_scheduled') ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($autoCloseStatus->isExempt): ?>
                                <small class="text-muted"><?= _e('tickets.auto_close.banner_exempt_desc') ?></small>
                            <?php elseif ($autoCloseStatus->isBlocked()): ?>
                                <?php
                                $reasonLabels = array_map(
                                    static fn(string $r): string => __('tickets.auto_close.block_reason.' . $r),
                                    $autoCloseStatus->blockingReasons
                                );
                                ?>
                                <small class="text-muted"><?= _e('tickets.auto_close.banner_blocked_desc', ['reasons' => implode(', ', $reasonLabels)]) ?></small>
                            <?php elseif ($autoCloseStatus->scheduledCloseAt !== null): ?>
                                <small class="text-muted">
                                    <?= _e('tickets.auto_close.banner_scheduled_desc', ['date' => format_date($autoCloseStatus->scheduledCloseAt)]) ?>
                                    <?php if ($autoCloseStatus->warningSentAt !== null): ?>
                                        · <?= _e('tickets.auto_close.warning_sent_on', ['datetime' => format_datetime($autoCloseStatus->warningSentAt)]) ?>
                                    <?php endif; ?>
                                </small>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($canToggleAutoCloseExempt)): ?>
                            <form method="post" action="/tickets/<?= (int) $ticket->id ?>/auto-close-exempt" class="inline-form">
                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                <input type="hidden" name="exempt" value="<?= $autoCloseStatus->isExempt ? '0' : '1' ?>">
                                <button type="submit" class="btn btn-outline btn-sm">
                                    <?php if ($autoCloseStatus->isExempt): ?>
                                        <?= svg_icon('play') ?> <?= _e('tickets.auto_close.btn_resume') ?>
                                    <?php else: ?>
                                        <?= svg_icon('pause') ?> <?= _e('tickets.auto_close.btn_exempt') ?>
                                    <?php endif; ?>
                                </button>
                            </form>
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
                $isStaffViewer = $hasStaffCenterAccess;
                $formatApproverLabel = static function (TicketApproval $appr): string {
                    if ($appr->approverSource === WorkflowApproverSource::IRM_SUPERVISOR->value) {
                        if (!empty($appr->approverName) && !empty($appr->positionName)) {
                            return __('tickets.show.approver_irm_supervisor_named', [
                                'name'     => $appr->approverName,
                                'position' => $appr->positionName,
                            ]);
                        }
                        if (!empty($appr->positionName)) {
                            return __('tickets.show.approver_irm_supervisor_pos', ['position' => $appr->positionName]);
                        }
                    }
                    if (!empty($appr->positionName)) {
                        return __('tickets.show.approver_position', ['name' => $appr->positionName]);
                    }
                    if (!empty($appr->customGroupName)) {
                        return __('tickets.show.approver_custom_group', ['name' => $appr->customGroupName]);
                    }
                    if (!empty($appr->ldapGroupName)) {
                        return __('tickets.show.approver_ldap_group', ['name' => $appr->ldapGroupName]);
                    }
                    if (!empty($appr->approverName)) {
                        return $appr->approverName . ($appr->deputyName ? __('tickets.show.approver_deputy_suffix', ['name' => $appr->deputyName]) : '');
                    }
                    if (!empty($appr->roleSlug)) {
                        return __('tickets.show.approver_role', ['role' => $appr->roleSlug]);
                    }
                    return __('tickets.show.approver_default');
                };
                ?>
                <section class="card" id="ticket-approvals-section">
                    <div class="card-header flex-between" style="align-items:center;">
                        <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;">
                            <?= svg_icon('git-branch', ['class' => 'icon text-primary', 'style' => 'width:18px;height:18px;']) ?>
                            <h2 style="margin:0;font-size:1.1rem;"><?= _e('tickets.show.workflow_heading') ?></h2>
                            <?php if ($hasPendingApprovals): ?>
                                <span class="badge badge-warning">
                                    <?= svg_icon('lock', ['class' => 'icon', 'style' => 'width:12px;height:12px;']) ?> <?= _e('tickets.show.approval_closure_lock_badge') ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div style="display:flex;align-items:center;gap:0.4rem;">
                            <?php if ($isWorkflowBlocked): ?>
                                <span class="badge badge-danger">
                                    <?= svg_icon('warning', ['class' => 'icon']) ?> <?= _e('tickets.show.workflow_blocked_badge') ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($canRequestApproval): ?>
                                <button type="button" class="btn btn-outline btn-sm" data-open-ticket-drawer="approval">
                                    <?= svg_icon('plus', ['class' => 'icon']) ?> <?= _e('tickets.show.approval_add_btn') ?>
                                </button>
                            <?php endif; ?>
                        </div>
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
                                $canViewDetails = $canSeeInternalContext || $ws->isVisibleToRequester;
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
                                                            <?= _e('tickets.show.approver_label') ?> <strong><?= e($formatApproverLabel($appr)) ?></strong>
                                                            <?php if ($appr->requiredApprovalsCount > 1): ?>
                                                                <span class="badge badge-info">
                                                                    <?= _e('tickets.show.approval_quorum_progress', ['current' => $appr->approvedVotesCount, 'required' => $appr->requiredApprovalsCount]) ?>
                                                                </span>
                                                            <?php endif; ?>
                                                            <?php if ($appr->isOverride && !empty($appr->decidedByName)): ?>
                                                                <span class="badge badge-warning">
                                                                    <?= svg_icon('shield', ['class' => 'icon']) ?>
                                                                    <?= _e('tickets.show.approver_decided_by_override', ['name' => $appr->decidedByName]) ?>
                                                                </span>
                                                            <?php elseif (!empty($appr->decidedByName) && $appr->decidedByUserId !== $appr->approverId): ?>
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

                                    <!-- Freigabe-Aktion für berechtigte Benutzer (4AP-geprüft durch ApprovalWorkflowService) -->
                                    <?php if ($stepType === \App\Enums\WorkflowStepType::APPROVAL && $ws->status === \App\Enums\WorkflowStepStatus::IN_PROGRESS && $ws->linkedEntityId !== null): ?>
                                        <?php $linkedAppr = $approvalsById[$ws->linkedEntityId] ?? null; ?>
                                        <?php if ($linkedAppr !== null && $linkedAppr->status === ApprovalStatus::PENDING && !empty($decidableApprovalIds[$linkedAppr->id])): ?>
                                            <?php $isLinkedOverride = !empty($overrideApprovalIds[$linkedAppr->id]); ?>
                                            <hr style="border:0;border-top:1px dashed var(--border-color);margin:0.75rem 0;">
                                            <?php if ($isLinkedOverride): ?>
                                                <div class="alert alert-warning mb-sm" role="status">
                                                    <?= svg_icon('shield', ['class' => 'icon']) ?>
                                                    <strong><?= _e('tickets.show.approval_override_badge') ?>:</strong>
                                                    <?= _e('tickets.show.approval_override_notice') ?>
                                                </div>
                                            <?php endif; ?>
                                            <form method="post" action="/tickets/<?= e($ticket->id) ?>/approvals/decide" style="margin-top:0.5rem;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="approval_id" value="<?= e($linkedAppr->id) ?>">
                                                <div class="form-group mb-sm">
                                                    <label style="font-size:0.8rem;font-weight:600;"><?= $isLinkedOverride ? _e('tickets.show.approval_override_comment_label') : _e('tickets.show.approval_decision_comment_label') ?></label>
                                                    <textarea name="comment" rows="2" class="form-control form-control-sm" placeholder="<?= _e('tickets.show.approval_decision_placeholder') ?>"<?= $isLinkedOverride ? ' required' : '' ?>></textarea>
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
                        <?php endif; ?>

                        <?php if (!empty($standaloneApprovals)): ?>
                            <!-- Ad-hoc-Genehmigungen (F-077) sowie eigenständige Genehmigungen ohne DAG-Workflow -->
                            <?php foreach ($standaloneApprovals as $appr): ?>
                                <?php
                                $apprTitle = ($appr->title !== null && trim($appr->title) !== '')
                                    ? $appr->title
                                    : __('tickets.show.approval_fallback_title', ['step' => $appr->stepNumber]);
                                $canDecideThis = $appr->status === ApprovalStatus::PENDING && !empty($decidableApprovalIds[$appr->id]);
                                $canCancelThis = $appr->isAdhoc && $appr->status === ApprovalStatus::PENDING && $canRequestApproval;
                                ?>
                                <div class="card workflow-step-card ticket-approval-card<?= $appr->status === ApprovalStatus::CANCELLED ? ' is-cancelled' : '' ?>" id="approval-item-<?= (int) $appr->id ?>">
                                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap;">
                                        <div style="flex:1;min-width:240px;">
                                            <div style="display:flex;align-items:center;gap:0.45rem;flex-wrap:wrap;margin-bottom:0.35rem;">
                                                <span class="badge <?= $appr->isAdhoc ? 'badge-info' : 'badge-neutral' ?>" style="display:inline-flex;align-items:center;gap:0.25rem;">
                                                    <?= svg_icon('shield', ['class' => 'icon', 'style' => 'width:13px;height:13px;']) ?>
                                                    <?= $appr->isAdhoc ? _e('tickets.show.approval_adhoc_badge') : _e('tickets.show.approval_standard_badge') ?>
                                                </span>
                                                <strong style="font-size:0.95rem;"><?= e($apprTitle) ?></strong>
                                                <?php if ($appr->requiredApprovalsCount > 1): ?>
                                                    <span class="badge badge-info">
                                                        <?= _e('tickets.show.approval_quorum_progress', ['current' => $appr->approvedVotesCount, 'required' => $appr->requiredApprovalsCount]) ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ($appr->confidentialAcknowledged && $canSeeInternalContext): ?>
                                                    <span class="badge badge-warning" title="<?= _e('tickets.show.confidential_ack_title') ?>">
                                                        <?= svg_icon('lock', ['class' => 'icon', 'style' => 'width:11px;height:11px;']) ?> <?= _e('tickets.show.confidential_ack_badge') ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>

                                            <div class="text-muted" style="font-size:0.85rem;">
                                                <?= _e('tickets.show.approver_label') ?> <strong><?= e($formatApproverLabel($appr)) ?></strong>
                                                <?php if ($canSeeInternalContext && $appr->requestedByName !== null): ?>
                                                    &bull; <?= _e('tickets.show.approval_requested_by', ['name' => $appr->requestedByName, 'datetime' => format_datetime($appr->createdAt)]) ?>
                                                <?php endif; ?>
                                                <?php if ($appr->isOverride && !empty($appr->decidedByName) && $appr->requiredApprovalsCount === 1): ?>
                                                    <span class="badge badge-warning">
                                                        <?= svg_icon('shield', ['class' => 'icon']) ?>
                                                        <?= _e('tickets.show.approver_decided_by_override', ['name' => $appr->decidedByName]) ?>
                                                    </span>
                                                <?php elseif (!empty($appr->decidedByName) && $appr->decidedByUserId !== $appr->approverId && $appr->requiredApprovalsCount === 1): ?>
                                                    <span class="badge badge-deputy">
                                                        <?= _e('tickets.show.approver_decided_by_deputy', ['name' => $appr->decidedByName]) ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ($appr->decidedAt !== null): ?>
                                                    <span style="font-size:0.78rem;"> &bull; <?= _e('tickets.show.approver_decided_on', ['datetime' => format_datetime($appr->decidedAt)]) ?></span>
                                                <?php endif; ?>
                                            </div>

                                            <?php if ($canSeeInternalContext && $appr->requestReason !== null && trim($appr->requestReason) !== ''): ?>
                                                <div class="ticket-approval-reason">
                                                    <strong><?= _e('tickets.show.approval_reason_label') ?></strong> <?= nl2br(e($appr->requestReason)) ?>
                                                </div>
                                            <?php endif; ?>

                                            <?php if ($appr->status === ApprovalStatus::CANCELLED): ?>
                                                <div class="ticket-approval-cancelled-box">
                                                    <strong><?= _e('tickets.show.approval_cancelled_label') ?></strong>
                                                    <?php if ($appr->cancelledByName !== null): ?>
                                                        <?= e($appr->cancelledByName) ?>
                                                    <?php endif; ?>
                                                    <?php if ($appr->cancelledAt !== null): ?>
                                                        (<?= e(format_datetime($appr->cancelledAt)) ?>)
                                                    <?php endif; ?>
                                                    <?php if ($canSeeInternalContext && $appr->cancellationReason !== null && trim($appr->cancellationReason) !== ''): ?>
                                                        &ndash; <em>&bdquo;<?= e($appr->cancellationReason) ?>&ldquo;</em>
                                                    <?php endif; ?>
                                                </div>
                                            <?php elseif ($appr->comment !== null && trim($appr->comment) !== '' && empty($appr->votes)): ?>
                                                <div style="margin-top:0.35rem;font-size:0.84rem;font-style:italic;">
                                                    &bdquo;<?= e($appr->comment) ?>&ldquo;
                                                </div>
                                            <?php endif; ?>

                                            <?php if (!empty($appr->votes)): ?>
                                                <div class="ticket-approval-votes">
                                                    <div class="ticket-approval-votes-heading"><?= _e('tickets.show.approval_votes_heading') ?></div>
                                                    <ul class="ticket-approval-votes-list">
                                                        <?php foreach ($appr->votes as $vote): ?>
                                                            <li class="ticket-approval-vote-item">
                                                                <span class="badge <?= e($vote->decision->badgeClass()) ?>"><?= e($vote->decision->label()) ?></span>
                                                                <strong><?= e($vote->voterName ?? ('#' . $vote->voterUserId)) ?></strong>
                                                                <?php if ($vote->isOverride): ?>
                                                                    <span class="badge badge-warning"><?= _e('tickets.show.approval_override_badge') ?></span>
                                                                <?php elseif ($vote->isDeputyDecision): ?>
                                                                    <span class="badge badge-deputy"><?= _e('tickets.show.approval_vote_deputy_badge') ?></span>
                                                                <?php endif; ?>
                                                                <span class="text-muted" style="font-size:0.75rem;"><?= e(format_datetime($vote->decidedAt)) ?></span>
                                                                <?php if ($vote->comment !== null && trim($vote->comment) !== '' && ($canSeeInternalContext || $appr->status !== ApprovalStatus::PENDING)): ?>
                                                                    <span class="ticket-approval-vote-comment">&bdquo;<?= e($vote->comment) ?>&ldquo;</span>
                                                                <?php endif; ?>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <div style="text-align:right;display:flex;flex-direction:column;align-items:flex-end;gap:0.35rem;">
                                            <span class="badge <?= e($appr->status->badgeClass()) ?>" style="font-size:0.85rem;">
                                                <?= e($appr->status->label()) ?>
                                            </span>
                                            <?php if ($canCancelThis): ?>
                                                <button type="button" class="btn btn-outline btn-xs text-danger" data-toggle-target="cancel-approval-form-<?= (int) $appr->id ?>">
                                                    <?= svg_icon('ban', ['class' => 'icon']) ?> <?= _e('tickets.show.approval_cancel_toggle') ?>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <?php if ($canDecideThis): ?>
                                        <?php $isThisOverride = !empty($overrideApprovalIds[$appr->id]); ?>
                                        <hr style="border:0;border-top:1px dashed var(--border-color);margin:0.75rem 0;">
                                        <?php if ($isThisOverride): ?>
                                            <div class="alert alert-warning mb-sm" role="status">
                                                <?= svg_icon('shield', ['class' => 'icon']) ?>
                                                <strong><?= _e('tickets.show.approval_override_badge') ?>:</strong>
                                                <?= _e('tickets.show.approval_override_notice') ?>
                                            </div>
                                        <?php endif; ?>
                                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/approvals/decide" style="margin-top:0.5rem;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="approval_id" value="<?= e($appr->id) ?>">
                                            <div class="form-group mb-sm">
                                                <label for="approval-comment-<?= (int) $appr->id ?>" style="font-size:0.8rem;font-weight:600;"><?= $isThisOverride ? _e('tickets.show.approval_override_comment_label') : _e('tickets.show.approval_decision_comment_label') ?></label>
                                                <textarea id="approval-comment-<?= (int) $appr->id ?>" name="comment" rows="2" class="form-control form-control-sm" placeholder="<?= _e('tickets.show.approval_decision_placeholder') ?>"<?= $isThisOverride ? ' required' : '' ?>></textarea>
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
                                    <?php elseif ($appr->status === ApprovalStatus::PENDING && $appr->hasUserVoted($currentUserId)): ?>
                                        <div class="text-muted" style="font-size:0.8rem;margin-top:0.5rem;">
                                            <?= svg_icon('check-circle', ['class' => 'icon text-success']) ?> <?= _e('tickets.show.approval_already_voted_hint') ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($canCancelThis): ?>
                                        <form id="cancel-approval-form-<?= (int) $appr->id ?>"
                                              method="post"
                                              action="/tickets/<?= e($ticket->id) ?>/approvals/<?= (int) $appr->id ?>/cancel"
                                              class="ticket-inline-subform"
                                              style="display:none;"
                                              data-confirm="<?= _e('tickets.show.approval_cancel_confirm') ?>"
                                              data-confirm-title="<?= _e('tickets.show.approval_cancel_confirm_title') ?>"
                                              data-confirm-type="danger"
                                              data-confirm-btn="<?= _e('tickets.show.approval_cancel_submit') ?>">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <div class="form-group mb-sm">
                                                <label for="cancel-reason-<?= (int) $appr->id ?>" style="font-size:0.8rem;font-weight:600;"><?= _e('tickets.show.approval_cancel_reason_label') ?></label>
                                                <input type="text" id="cancel-reason-<?= (int) $appr->id ?>" name="cancellation_reason" class="form-control form-control-sm" required minlength="5" placeholder="<?= _e('tickets.show.approval_cancel_reason_ph') ?>">
                                            </div>
                                            <div style="display:flex;gap:0.4rem;justify-content:flex-end;">
                                                <button type="button" class="btn btn-outline btn-xs" data-hide-target="cancel-approval-form-<?= (int) $appr->id ?>"><?= _e('tickets.common.cancel') ?></button>
                                                <button type="submit" class="btn btn-danger btn-xs"><?= _e('tickets.show.approval_cancel_submit') ?></button>
                                            </div>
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
                            if ($comment->isSystem()) {
                                $authorDisplayName = __('tickets.auto_close.system_author_name');
                                $authorRoleBadge   = __('tickets.auto_close.system_badge');
                            } else {
                                $authorDisplayName = $comment->authorName;
                                $authorRoleBadge   = $comment->authorRole->label();
                            }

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
                                        <?php if ($canSendTicketEmail): ?>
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

                <?php
                $canPostComment = !$isReadOnly && (
                    $hasStaffCenterAccess
                    || $isActiveCollaborator
                    || $isActiveApprover
                    || $isAnyRequester
                );
                ?>
                <?php if ($canPostComment): ?>
                    <hr style="border:0;border-top:1px solid var(--border-color);margin:1.5rem 0;">

                    <?php if ($canSendTicketEmail): ?>
                        <div class="tabs-nav mb-md" style="display:flex;gap:0.5rem;border-bottom:1px solid var(--border-color);padding-bottom:0.5rem;">
                            <button type="button" class="btn btn-sm btn-primary" id="tab-btn-comment"><?= _e('tickets.show.tab_comment') ?></button>
                            <button type="button" class="btn btn-sm btn-outline" id="tab-btn-email"><?= _e('tickets.show.tab_email') ?></button>
                        </div>
                    <?php endif; ?>

                    <form id="form-ticket-comment" method="post" action="/tickets/<?= e($ticket->id) ?>/comments" enctype="multipart/form-data" class="form-stack" data-collision-watch="true" data-composer-visibility-form="true">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                        <div class="form-group" style="position:relative;">
                            <div class="flex-between mb-xs" style="align-items:center;">
                                <label for="comment-body" style="margin:0;"><?= _e('tickets.show.comment_message_label') ?></label>
                                <?php if ($hasStaffCenterAccess && $isCannedMacrosModuleEnabled && !empty($cannedResponses)): ?>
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
                                      placeholder="<?= ($hasStaffCenterAccess && $isCannedMacrosModuleEnabled && !empty($cannedResponses)) ? _e('tickets.show.comment_placeholder_canned') : _e('tickets.show.comment_placeholder') ?>"></textarea>
                            <div id="comment-screenshot-preview" class="screenshot-preview-box" style="display:none;"></div>
                            <small class="text-muted form-hint" style="font-size:0.8rem;margin-top:0.25rem;">
                                <?= svg_icon('camera', ['class' => 'icon', 'style' => 'vertical-align:-2px;margin-right:2px;']) ?> <?= _e('tickets.common.screenshot_tip_prefix') ?> <kbd><?= _e('tickets.common.screenshot_tip_key_mod') ?></kbd>+<kbd><?= _e('tickets.common.screenshot_tip_key_v') ?></kbd> <?= _e('tickets.common.screenshot_tip_field') ?>
                            </small>
                        </div>

                        <div class="grid-two-col">
                            <?php if ($hasStaffCenterAccess): ?>
                                <div class="form-group">
                                    <label for="visibility"><?= _e('tickets.show.visibility_label') ?></label>
                                    <select id="visibility" name="visibility" class="form-control">
                                        <option value="public"><?= _e('tickets.show.visibility_public') ?></option>
                                        <option value="internal"><?= _e('tickets.show.visibility_internal') ?></option>
                                    </select>
                                </div>
                            <?php elseif (($isActiveCollaborator || $isActiveApprover) && !$isAnyRequester): ?>
                                <div class="form-group">
                                    <label><?= _e('tickets.show.visibility_label') ?></label>
                                    <input type="hidden" name="visibility" value="internal">
                                    <div class="ticket-collab-internal-lock">
                                        <span class="badge badge-internal"><?= _e('tickets.common.internal_badge') ?></span>
                                        <span class="text-muted" style="font-size:0.82rem;"><?= _e('tickets.show.collab_internal_only_hint') ?></span>
                                    </div>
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
                            <button type="submit"
                                    id="btn-submit-comment"
                                    class="btn btn-primary"
                                    data-label-public="<?= _e('tickets.show.btn_send_comment_public') ?>"
                                    data-label-internal="<?= _e('tickets.show.btn_send_comment_internal') ?>">
                                <?= ($hasStaffCenterAccess || $isAnyRequester) ? _e('tickets.show.btn_send_comment_public') : _e('tickets.show.btn_send_comment_internal') ?>
                            </button>
                        </div>
                    </form>

                    <?php if ($canSendTicketEmail): ?>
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
                                    <?php $coReqDefaultCc = (string) ($coRequesterCcEmails ?? ''); ?>
                                    <input type="text" id="email-cc" name="cc_emails" class="form-control"
                                           value="<?= e($coReqDefaultCc) ?>"
                                           data-default-co-requester-cc="<?= e($coReqDefaultCc) ?>"
                                           placeholder="<?= _e('tickets.show.email_cc_placeholder') ?>">
                                    <?php if ($coReqDefaultCc !== ''): ?>
                                        <small class="text-muted"><?= _e('tickets.co_requesters.email_cc_prefill_hint') ?></small>
                                    <?php endif; ?>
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
                                <small class="text-muted form-hint" style="font-size:0.8rem;margin-top:0.25rem;">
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

                            <?php if ($canManageFollowUp): ?>
                                <div class="ticket-follow-up-inline-box mb-md"
                                     id="email-follow-up-box"
                                     data-mandatory-on-pending="<?= $followUpConfig->mandatoryOnPending ? '1' : '0' ?>"
                                     data-has-scheduled="<?= ($activeFollowUp !== null && $activeFollowUp->isScheduled()) ? '1' : '0' ?>">
                                    <div class="flex-between items-center mb-xs">
                                        <label for="email-follow-up-due-at" class="text-sm text-bold mb-none">
                                            <?= svg_icon('calendar', ['class' => 'icon']) ?>
                                            <?= _e('tickets.follow_up.inline_heading') ?>
                                            <span id="email-follow-up-required-star" class="text-danger is-hidden">*</span>
                                        </label>
                                        <div class="ticket-follow-up-presets">
                                            <?php foreach ($followUpPresets as $preset): ?>
                                                <button type="button"
                                                        class="btn btn-outline ticket-follow-up-preset-btn"
                                                        data-follow-up-preset-target="email-follow-up-due-at"
                                                        data-follow-up-preset-value="<?= e((string) $preset['due_at_local_input']) ?>"
                                                        title="<?= e((string) $preset['formatted']) ?>">
                                                    <?= e((string) $preset['label']) ?>
                                                </button>
                                            <?php endforeach; ?>
                                            <button type="button"
                                                    class="btn btn-outline ticket-follow-up-preset-btn"
                                                    data-follow-up-preset-target="email-follow-up-due-at"
                                                    data-follow-up-preset-value="">
                                                <?= _e('tickets.follow_up.btn_clear_date') ?>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="grid-two-col">
                                        <div class="form-group mb-none">
                                            <label for="email-follow-up-due-at" class="text-xs text-muted"><?= _e('tickets.follow_up.due_at_label') ?></label>
                                            <input type="datetime-local"
                                                   id="email-follow-up-due-at"
                                                   name="follow_up_due_at"
                                                   class="form-control form-control-sm"
                                                   value="">
                                        </div>
                                        <div class="form-group mb-none">
                                            <label for="email-follow-up-note" class="text-xs text-muted"><?= _e('tickets.follow_up.note_label') ?></label>
                                            <input type="text"
                                                   id="email-follow-up-note"
                                                   name="follow_up_note"
                                                   class="form-control form-control-sm"
                                                   maxlength="500"
                                                   placeholder="<?= _e('tickets.follow_up.note_placeholder_short') ?>">
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>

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

                        <div id="ticket-email-data-root" class="is-hidden"
                             data-ticket-emails="<?= e((string) json_encode($emailsDataMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)) ?>"
                             data-ticket-comments="<?= e((string) json_encode($commentsDataMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)) ?>"
                             data-ticket-initial="<?= e((string) json_encode($initialTicketData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)) ?>"></div>
                    <?php endif; ?>
                <?php endif; ?>
            </section>

            <?php if (!empty($canViewAuditTrail)): ?>
                <?php $ticketAuditLogs = $ticketAuditLogs ?? []; ?>
                <?php $canViewAuditIp = \App\Core\Session::hasPermission('audit.view_ip'); ?>
                <details class="card card-collapsible" id="ticket-audit-trail-card" <?= is_revisor() ? 'open' : '' ?>>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= svg_icon('shield') ?> <?= _e('tickets.show.audit_trail_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <span class="badge badge-neutral"><?= (int) count($ticketAuditLogs) ?></span>
                        </div>
                    </summary>
                    <div class="card-collapsible-content">
                        <?php if (empty($ticketAuditLogs)): ?>
                            <p class="text-muted mb-none"><?= _e('tickets.show.audit_trail_empty') ?></p>
                        <?php else: ?>
                            <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="ticket_audit_trail" data-fs-title="<?= _e('tickets.show.audit_trail_heading') ?>">
                            <div class="table-responsive">
                                <table class="table table-hover mb-none">
                                    <thead>
                                        <tr>
                                            <th><?= _e('reports.audit.table.col_timestamp') ?></th>
                                            <th><?= _e('reports.audit.table.col_actor') ?></th>
                                            <th><?= _e('reports.audit.table.col_action') ?></th>
                                            <th><?= _e('reports.audit.table.col_new_value') ?></th>
                                            <th><?= _e('reports.audit.table.col_ip_address') ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($ticketAuditLogs as $aLog): ?>
                                            <tr>
                                                <td class="text-mono text-sm"><?= e(format_datetime($aLog->createdAt, true)) ?></td>
                                                <td class="text-sm"><?= e($aLog->actorFullName ?? $aLog->actorUsername ?? __('reports.audit.table.system_cron')) ?></td>
                                                <td><span class="badge badge-neutral"><?= e($aLog->action) ?></span></td>
                                                <td class="text-sm audit-value-cell">
                                                    <?php if ($aLog->newValues !== null): ?>
                                                        <pre class="json-preview"><?= e((string) json_encode($aLog->newValues, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                                                    <?php else: ?>
                                                        <span class="text-muted">–</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-mono text-sm text-muted">
                                                    <?= $canViewAuditIp ? e($aLog->ipAddress ?? '–') : e(__('reports.audit.table.ip_hidden_badge')) ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php
                            $tableFooterTotal = count($ticketAuditLogs);
                            $tableFooterKey = 'ticket_audit_trail';
                            require __DIR__ . '/../partials/table_footer.php';
                            ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endif; ?>
        </div>

        <!-- Rechte Seitenleiste: Mitlaufend (Sticky) – Fristen, Sub-Tasks, Klassifizierung, Eskalation & Anhänge -->
        <aside class="form-stack ticket-detail-sidebar">
            <?php if ($ticket->isSlaExempt): ?>
                <details class="card card-collapsible">
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.show.sla_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <?php $status = $ticket->status; require dirname(__DIR__) . '/partials/status_badge.php'; ?>
                            <span class="badge badge-neutral" title="<?= _e('tickets.show.sla_exempt_badge') ?>"><?= _e('tickets.show.sla_exempt_compact_badge') ?></span>
                        </div>
                    </summary>
                    <div class="card-collapsible-content">
                        <p class="text-muted" style="margin:0;font-size:0.85rem;">
                            <?= _e('tickets.show.sla_exempt_desc') ?>
                        </p>
                    </div>
                </details>
            <?php elseif (isset($slaMetrics)): ?>
                <?php
                $slaProfileDisplayName = $slaMetrics->profile !== null
                    ? $slaMetrics->profile->name
                    : ($ticket->slaProfileName ?? __('tickets.common.default_profile'));
                $slaCompactBadgeText = match ($slaMetrics->status) {
                    \App\Enums\SlaStatus::BREACHED => $slaMetrics->status->label(),
                    \App\Enums\SlaStatus::PAUSED   => $slaMetrics->status->label(),
                    default                        => $slaMetrics->consumedPercentage . ' %',
                };
                $slaBadgeTitle = $slaMetrics->status->label() . ' (' . $slaMetrics->consumedPercentage . ' %)';
                $slaAutoOpen = $slaMetrics->status === \App\Enums\SlaStatus::BREACHED || $slaMetrics->consumedPercentage >= 75;
                ?>
                <details class="card card-collapsible" <?= $slaAutoOpen ? 'open' : '' ?>>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.show.sla_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <?php $status = $ticket->status; require dirname(__DIR__) . '/partials/status_badge.php'; ?>
                            <span class="badge <?= e($slaMetrics->status->badgeClass()) ?>" title="<?= e($slaBadgeTitle) ?>">
                                <?= e($slaCompactBadgeText) ?>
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
                            <dt><?= _e('tickets.show.sla_profile_label') ?></dt>
                            <dd><?= e($slaProfileDisplayName) ?></dd>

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
                                            <?= svg_icon('arrow-right') ?>
                                            <?= $pause->endedAt !== null ? e(format_datetime($pause->endedAt)) . ' (' . e($pause->formattedNetDuration()) . ')' : '<em>' . _e('tickets.show.sla_pause_running') . '</em>' ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endif; ?>

            <?php if ($canViewFollowUp): ?>
                <details class="card card-collapsible" <?= $activeFollowUp !== null ? 'open' : '' ?>>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.follow_up.sidebar_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <?php if ($activeFollowUp !== null): ?>
                                <span class="badge <?= e($activeFollowUp->status->badgeClass()) ?>">
                                    <?= e($activeFollowUp->status->label()) ?>
                                </span>
                            <?php else: ?>
                                <span class="badge badge-neutral"><?= _e('tickets.follow_up.badge_none') ?></span>
                            <?php endif; ?>
                        </div>
                    </summary>
                    <div class="card-collapsible-content">
                        <?php if ($activeFollowUp !== null): ?>
                            <dl class="meta-list mb-sm">
                                <dt><?= _e('tickets.follow_up.due_at_label') ?></dt>
                                <dd class="text-mono text-bold<?= $activeFollowUp->isDue() ? ' text-danger' : '' ?>">
                                    <?= e(format_datetime($activeFollowUp->dueAt)) ?>
                                </dd>
                                <?php if ($activeFollowUp->note !== null): ?>
                                    <dt><?= _e('tickets.follow_up.note_label') ?></dt>
                                    <dd><?= e($activeFollowUp->note) ?></dd>
                                <?php endif; ?>
                                <dt><?= _e('tickets.follow_up.options_label') ?></dt>
                                <dd class="inline-cluster gap-xs">
                                    <span class="badge <?= $activeFollowUp->autoResumeOnDue ? 'badge-info' : 'badge-neutral' ?>">
                                        <?= $activeFollowUp->autoResumeOnDue ? _e('tickets.follow_up.opt_auto_resume_on') : _e('tickets.follow_up.opt_auto_resume_off') ?>
                                    </span>
                                    <span class="badge <?= $activeFollowUp->cancelOnReply ? 'badge-info' : 'badge-neutral' ?>">
                                        <?= $activeFollowUp->cancelOnReply ? _e('tickets.follow_up.opt_cancel_on_reply_on') : _e('tickets.follow_up.opt_cancel_on_reply_off') ?>
                                    </span>
                                </dd>
                                <?php if ($activeFollowUp->createdByName !== null): ?>
                                    <dt><?= _e('tickets.follow_up.set_by_label') ?></dt>
                                    <dd><?= e($activeFollowUp->updatedByName ?? $activeFollowUp->createdByName) ?></dd>
                                <?php endif; ?>
                            </dl>

                            <?php if ($canManageFollowUp): ?>
                                <div class="inline-cluster gap-xs mb-sm">
                                    <button type="button" class="btn btn-outline btn-sm" data-open-ticket-drawer="follow_up">
                                        <?= svg_icon('edit') ?> <?= _e('tickets.follow_up.btn_edit') ?>
                                    </button>
                                    <form method="post" action="/tickets/<?= (int) $ticket->id ?>/follow-up" class="inline-form">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="quick_preset" value="tomorrow">
                                        <button type="submit" class="btn btn-outline btn-sm"><?= _e('tickets.follow_up.btn_snooze_1d') ?></button>
                                    </form>
                                    <form method="post" action="/tickets/<?= (int) $ticket->id ?>/follow-up" class="inline-form">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="quick_preset" value="plus_1_week">
                                        <button type="submit" class="btn btn-outline btn-sm"><?= _e('tickets.follow_up.btn_snooze_1w') ?></button>
                                    </form>
                                    <form method="post" action="/tickets/<?= (int) $ticket->id ?>/follow-up/resolve" class="inline-form">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="mode" value="complete">
                                        <button type="submit" class="btn btn-secondary btn-sm">
                                            <?= svg_icon('check') ?> <?= _e('tickets.follow_up.btn_complete') ?>
                                        </button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="text-muted text-sm mb-sm"><?= _e('tickets.follow_up.sidebar_empty') ?></p>
                            <?php if ($canManageFollowUp): ?>
                                <button type="button" class="btn btn-outline btn-sm" data-open-ticket-drawer="follow_up">
                                    <?= svg_icon('calendar') ?> <?= _e('tickets.follow_up.btn_set') ?>
                                </button>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if ($followUpHistory !== []): ?>
                            <details class="mt-sm">
                                <summary class="cursor-pointer text-xs text-muted text-bold">
                                    <?= _e('tickets.follow_up.history_summary', ['count' => count($followUpHistory)]) ?>
                                </summary>
                                <ul class="ticket-follow-up-history">
                                    <?php foreach ($followUpHistory as $histFu): ?>
                                        <li class="ticket-follow-up-history-item">
                                            <div class="flex-between items-center gap-xs">
                                                <span class="text-mono text-bold"><?= e(format_datetime($histFu->dueAt)) ?></span>
                                                <span class="badge <?= e($histFu->status->badgeClass()) ?>"><?= e($histFu->status->label()) ?></span>
                                            </div>
                                            <?php if ($histFu->note !== null): ?>
                                                <div class="text-muted"><?= e($histFu->note) ?></div>
                                            <?php endif; ?>
                                            <div class="text-muted text-xs">
                                                <?php if ($histFu->rescheduleCount > 0): ?>
                                                    <?= _e('tickets.follow_up.history_rescheduled_count', ['count' => $histFu->rescheduleCount]) ?> &middot;
                                                <?php endif; ?>
                                                <?php if ($histFu->resolutionReason !== null): ?>
                                                    <?= _e('tickets.follow_up.reason.' . $histFu->resolutionReason) ?>
                                                    <?php if ($histFu->resolvedAt !== null): ?>
                                                        (<?= e(format_datetime($histFu->resolvedAt)) ?>)
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <?= e(format_datetime($histFu->createdAt)) ?>
                                                <?php endif; ?>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </details>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endif; ?>

            <?php if (!empty($subtasks)): ?>
                <?php
                $openSubtaskCount = 0;
                foreach ($subtasks as $stCheck) {
                    if (!$stCheck->isCompleted) {
                        $openSubtaskCount++;
                    }
                }
                ?>
                <details class="card card-collapsible" <?= $openSubtaskCount > 0 ? 'open' : '' ?>>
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
                                    <?php if ($canWorkTicket): ?>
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

            <!-- Melder & Mitmelder (F-114) -->
            <?php
            $coRequesters = $coRequesters ?? [];
            $coReqCount = count($coRequesters);
            $isPrimaryRequesterView = !empty($isPrimaryRequester);
            $isCoRequesterView = !empty($isCoRequester);
            $canManageCoReqView = !empty($canManageCoRequesters) && !is_revisor();
            $canChangePrimaryView = !empty($canChangePrimaryRequester) && !is_revisor();
            $requiresCoReqConfAck = !empty($requiresCoRequesterConfidentialAck);
            $currentUserIdView = (int) ($currentUserId ?? \App\Core\Session::get('user_id', 0));
            $existingCoReqIdSet = [$ticket->requesterId => true];
            foreach ($coRequesters as $crTmp) {
                $existingCoReqIdSet[$crTmp->userId] = true;
            }
            $coReqCardOpen = $coReqCount > 0 || $isCoRequesterView;
            ?>
            <details class="card card-collapsible" id="ticket-co-requesters-card" <?= $coReqCardOpen ? 'open' : '' ?>>
                <summary class="card-header cursor-pointer flex-between">
                    <div class="card-summary-left">
                        <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                        <strong><?= _e('tickets.co_requesters.card_heading') ?></strong>
                    </div>
                    <div class="card-summary-right">
                        <span class="badge <?= $coReqCount > 0 ? 'badge-info' : 'badge-neutral' ?>"><?= e(1 + $coReqCount) ?></span>
                    </div>
                </summary>
                <div class="card-collapsible-content">
                    <div class="co-requester-list">
                        <div class="co-requester-item co-requester-item-primary">
                            <div class="co-requester-item-info">
                                <div class="co-requester-item-name">
                                    <span><?= e($ticket->requesterName) ?></span>
                                    <span class="badge badge-info"><?= _e('tickets.co_requesters.primary_label') ?></span>
                                </div>
                                <div class="co-requester-item-meta">
                                    <?php if ($ticket->requesterDepartment !== null && $ticket->requesterDepartment !== ''): ?>
                                        <?= e($ticket->requesterDepartment) ?>
                                        <?php if ($ticket->requesterEmail !== null && $ticket->requesterEmail !== ''): ?>&middot; <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if ($ticket->requesterEmail !== null && $ticket->requesterEmail !== ''): ?>
                                        <?= e($ticket->requesterEmail) ?>
                                    <?php endif; ?>
                                    <?php if (!empty($requesterLocationPath)): ?>
                                        <br><?= svg_icon('map-pin') ?> <?= e((string) $requesterLocationPath) ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <?php if ($coRequesters === []): ?>
                            <div class="text-muted text-sm"><?= _e('tickets.co_requesters.empty_list') ?></div>
                        <?php else: ?>
                            <?php foreach ($coRequesters as $coReq): ?>
                                <?php
                                $isSelfCoReq = ($coReq->userId === $currentUserIdView);
                                $canRemoveThisCoReq = $ticket->status !== \App\Enums\TicketStatus::CLOSED
                                    && !is_revisor()
                                    && ($canChangePrimaryView || $isPrimaryRequesterView || $isSelfCoReq);
                                ?>
                                <div class="co-requester-item">
                                    <div class="co-requester-item-info">
                                        <div class="co-requester-item-name">
                                            <span><?= e($coReq->userName) ?></span>
                                            <span class="badge badge-neutral"><?= _e('tickets.index.badge_co_requester') ?></span>
                                        </div>
                                        <div class="co-requester-item-meta">
                                            <?php if ($coReq->userDepartment !== null && $coReq->userDepartment !== ''): ?>
                                                <?= e($coReq->userDepartment) ?> &middot;
                                            <?php endif; ?>
                                            <?= e($coReq->userEmail) ?>
                                            <?php if ($coReq->addedByName !== null): ?>
                                                <br><?= _e('tickets.co_requesters.added_by_meta', ['name' => $coReq->addedByName]) ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php if ($canChangePrimaryView || $canRemoveThisCoReq): ?>
                                        <div class="co-requester-item-actions">
                                            <?php if ($canChangePrimaryView): ?>
                                                <form method="post" action="/tickets/<?= e($ticket->id) ?>/primary-requester">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="new_requester_user_id" value="<?= (int) $coReq->userId ?>">
                                                    <input type="hidden" name="keep_previous_present" value="1">
                                                    <input type="hidden" name="keep_previous_as_co_requester" value="1">
                                                    <button type="submit" class="btn btn-outline btn-sm"
                                                            title="<?= _e('tickets.co_requesters.btn_promote_primary_title', ['name' => $coReq->userName]) ?>"
                                                            data-confirm="<?= _e('tickets.co_requesters.btn_promote_confirm', ['name' => $coReq->userName]) ?>"
                                                            data-confirm-title="<?= _e('tickets.co_requesters.btn_promote_confirm_title') ?>"
                                                            data-confirm-type="info"
                                                            data-confirm-btn="<?= _e('tickets.co_requesters.btn_promote_primary') ?>">
                                                        <?= svg_icon('refresh-cw') ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($canRemoveThisCoReq): ?>
                                                <form method="post" action="/tickets/<?= e($ticket->id) ?>/co-requesters/<?= (int) $coReq->userId ?>/remove">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <button type="submit" class="btn btn-outline btn-sm"
                                                            title="<?= $isSelfCoReq ? _e('tickets.co_requesters.btn_leave') : _e('tickets.co_requesters.btn_remove') ?>"
                                                            data-confirm="<?= $isSelfCoReq ? _e('tickets.co_requesters.btn_leave_confirm') : _e('tickets.co_requesters.btn_remove_confirm', ['name' => $coReq->userName]) ?>"
                                                            data-confirm-title="<?= $isSelfCoReq ? _e('tickets.co_requesters.btn_leave_confirm_title') : _e('tickets.co_requesters.btn_remove_confirm_title') ?>"
                                                            data-confirm-type="warning"
                                                            data-confirm-btn="<?= $isSelfCoReq ? _e('tickets.co_requesters.btn_leave') : _e('tickets.co_requesters.btn_remove') ?>">
                                                        <?php if ($isSelfCoReq): ?>
                                                            <?= svg_icon('user-x') ?> <?= _e('tickets.co_requesters.btn_leave') ?>
                                                        <?php else: ?>
                                                            <?= svg_icon('x') ?>
                                                        <?php endif; ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <?php if ($canManageCoReqView && !empty($allActiveUsers)): ?>
                        <hr class="co-requester-divider">
                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/co-requesters" class="form-stack">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <div class="form-group m-none">
                                <label for="add_co_requester_user_id"><?= _e('tickets.co_requesters.add_label') ?></label>
                                <select id="add_co_requester_user_id" name="target_user_id" class="form-control" data-searchable="true" required>
                                    <option value=""><?= _e('tickets.co_requesters.add_select_placeholder') ?></option>
                                    <?php foreach ($allActiveUsers as $uOpt): ?>
                                        <?php if (isset($existingCoReqIdSet[$uOpt->id])) continue; ?>
                                        <option value="<?= (int) $uOpt->id ?>"><?= e($uOpt->fullName()) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php if ($requiresCoReqConfAck): ?>
                                <label class="co-requester-conf-box co-requester-transfer-option">
                                    <input type="checkbox" name="confidential_acknowledged" value="1" required>
                                    <span><?= svg_icon('lock') ?> <?= _e('tickets.co_requesters.confidential_ack_label') ?></span>
                                </label>
                            <?php endif; ?>
                            <div>
                                <button type="submit" class="btn btn-outline btn-sm">
                                    <?= svg_icon('plus') ?> <?= _e('tickets.co_requesters.btn_add') ?>
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>

                    <?php if ($canChangePrimaryView && !empty($allActiveUsers)): ?>
                        <details class="co-requester-primary-swap">
                            <summary><?= svg_icon('refresh-cw') ?> <?= _e('tickets.co_requesters.primary_change_heading') ?></summary>
                            <div class="co-requester-primary-swap-body">
                                <form method="post" action="/tickets/<?= e($ticket->id) ?>/primary-requester" class="form-stack">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="keep_previous_present" value="1">
                                    <div class="form-group m-none">
                                        <label for="change_primary_requester_user_id"><?= _e('tickets.co_requesters.primary_change_select_label') ?></label>
                                        <select id="change_primary_requester_user_id" name="new_requester_user_id" class="form-control" data-searchable="true" required>
                                            <option value=""><?= _e('tickets.co_requesters.add_select_placeholder') ?></option>
                                            <?php foreach ($allActiveUsers as $uOpt): ?>
                                                <?php if ($uOpt->id === $ticket->requesterId) continue; ?>
                                                <option value="<?= (int) $uOpt->id ?>"><?= e($uOpt->fullName()) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <label class="co-requester-transfer-option">
                                        <input type="checkbox" name="keep_previous_as_co_requester" value="1" checked>
                                        <span><?= _e('tickets.co_requesters.primary_change_keep_previous') ?></span>
                                    </label>
                                    <?php if ($requiresCoReqConfAck): ?>
                                        <label class="co-requester-conf-box co-requester-transfer-option">
                                            <input type="checkbox" name="confidential_acknowledged" value="1" required>
                                            <span><?= svg_icon('lock') ?> <?= _e('tickets.co_requesters.confidential_ack_label') ?></span>
                                        </label>
                                    <?php endif; ?>
                                    <div>
                                        <button type="submit" class="btn btn-outline btn-sm">
                                            <?= _e('tickets.co_requesters.primary_change_btn') ?>
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </details>
                    <?php endif; ?>
                </div>
            </details>

            <!-- Beteiligte & Zuarbeiten (F-077) -->
            <?php if ($canSeeInternalContext && ($collaborations !== [] || $canCollaborate)): ?>
                <details class="card card-collapsible" id="ticket-collaborations-card" <?= $openCollabCount > 0 ? 'open' : '' ?>>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.show.collab_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <?php if ($openCollabCount > 0): ?>
                                <span class="badge badge-warning"><?= _e('tickets.show.collab_open_badge', ['count' => $openCollabCount]) ?></span>
                            <?php else: ?>
                                <span class="badge badge-neutral"><?= e($activeCollabCount) ?></span>
                            <?php endif; ?>
                        </div>
                    </summary>

                    <div class="card-collapsible-content">
                        <?php if ($canCollaborate): ?>
                            <div style="margin-bottom:0.75rem;">
                                <button type="button" class="btn btn-outline btn-xs btn-block" data-open-ticket-drawer="collaborate" style="display:flex;align-items:center;justify-content:center;gap:0.35rem;">
                                    <?= svg_icon('plus', ['class' => 'icon']) ?> <?= _e('tickets.show.collab_add_btn') ?>
                                </button>
                            </div>
                        <?php endif; ?>

                        <?php if ($collaborations === []): ?>
                            <p class="text-muted" style="font-size:0.82rem;margin:0;"><?= _e('tickets.show.collab_empty') ?></p>
                        <?php else: ?>
                            <div class="ticket-collab-list">
                                <?php foreach ($collaborations as $collab): ?>
                                    <?php
                                    $canCompleteThis = $collab->status === TicketCollaborationStatus::OPEN
                                        && (($hasStaffCenterAccess && !$currentRole->isReadOnly()) || isset($myOpenCollabIds[$collab->id]));
                                    $canRemoveThis = $canCollaborate && $collab->status !== TicketCollaborationStatus::REMOVED;
                                    ?>
                                    <div class="ticket-collab-item<?= $collab->status === TicketCollaborationStatus::REMOVED ? ' is-removed' : '' ?>" id="collab-item-<?= (int) $collab->id ?>">
                                        <div class="ticket-collab-item-header">
                                            <div class="ticket-collab-target">
                                                <span class="badge <?= e($collab->targetType->badgeClass()) ?>" style="display:inline-flex;align-items:center;gap:0.2rem;">
                                                    <?= svg_icon($collab->targetType->iconName(), ['class' => 'icon', 'style' => 'width:11px;height:11px;']) ?>
                                                    <?= e($collab->targetType->label()) ?>
                                                </span>
                                                <strong class="ticket-collab-target-name"><?= e($collab->targetDisplayName()) ?></strong>
                                            </div>
                                            <span class="badge <?= e($collab->status->badgeClass()) ?>"><?= e($collab->status->label()) ?></span>
                                        </div>

                                        <div class="ticket-collab-note"><?= nl2br(e($collab->requestNote)) ?></div>

                                        <div class="ticket-collab-meta text-muted">
                                            <?= _e('tickets.show.collab_requested_meta', [
                                                'name'     => $collab->requestedByUserName ?? ('#' . $collab->requestedByUserId),
                                                'datetime' => format_datetime($collab->createdAt),
                                            ]) ?>
                                            <?php if ($collab->confidentialAcknowledged): ?>
                                                <span class="badge badge-warning" title="<?= _e('tickets.show.confidential_ack_title') ?>">
                                                    <?= svg_icon('lock', ['class' => 'icon', 'style' => 'width:10px;height:10px;']) ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ($collab->status === TicketCollaborationStatus::COMPLETED): ?>
                                            <div class="ticket-collab-outcome text-success">
                                                <?= svg_icon('check-circle', ['class' => 'icon']) ?>
                                                <span>
                                                    <?= _e('tickets.show.collab_completed_meta', [
                                                        'name'     => $collab->completedByUserName ?? ('#' . ($collab->completedByUserId ?? 0)),
                                                        'datetime' => $collab->completedAt !== null ? format_datetime($collab->completedAt) : '–',
                                                    ]) ?>
                                                </span>
                                            </div>
                                            <?php if ($collab->completionNote !== null && trim($collab->completionNote) !== ''): ?>
                                                <div class="ticket-collab-outcome-note">&bdquo;<?= e($collab->completionNote) ?>&ldquo;</div>
                                            <?php endif; ?>
                                        <?php elseif ($collab->status === TicketCollaborationStatus::REMOVED): ?>
                                            <div class="ticket-collab-outcome text-muted">
                                                <?= svg_icon('x-circle', ['class' => 'icon']) ?>
                                                <span>
                                                    <?= _e('tickets.show.collab_removed_meta', [
                                                        'name'     => $collab->removedByUserName ?? ('#' . ($collab->removedByUserId ?? 0)),
                                                        'datetime' => $collab->removedAt !== null ? format_datetime($collab->removedAt) : '–',
                                                    ]) ?>
                                                </span>
                                            </div>
                                            <?php if ($collab->removalReason !== null && trim($collab->removalReason) !== ''): ?>
                                                <div class="ticket-collab-outcome-note">&bdquo;<?= e($collab->removalReason) ?>&ldquo;</div>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <?php if ($canCompleteThis || $canRemoveThis): ?>
                                            <div class="ticket-collab-actions">
                                                <?php if ($canCompleteThis): ?>
                                                    <button type="button" class="btn btn-outline btn-xs" data-toggle-target="complete-collab-form-<?= (int) $collab->id ?>">
                                                        <?= svg_icon('check', ['class' => 'icon']) ?> <?= _e('tickets.show.collab_complete_toggle') ?>
                                                    </button>
                                                <?php endif; ?>
                                                <?php if ($canRemoveThis): ?>
                                                    <button type="button" class="btn btn-outline btn-xs text-danger" data-toggle-target="remove-collab-form-<?= (int) $collab->id ?>">
                                                        <?= svg_icon('x', ['class' => 'icon']) ?> <?= _e('tickets.show.collab_remove_toggle') ?>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if ($canCompleteThis): ?>
                                            <form id="complete-collab-form-<?= (int) $collab->id ?>"
                                                  method="post"
                                                  action="/tickets/<?= e($ticket->id) ?>/collaborations/<?= (int) $collab->id ?>/complete"
                                                  class="ticket-inline-subform"
                                                  style="display:none;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <div class="form-group mb-sm">
                                                    <label for="collab-complete-note-<?= (int) $collab->id ?>" style="font-size:0.78rem;font-weight:600;"><?= _e('tickets.show.collab_complete_note_label') ?></label>
                                                    <textarea id="collab-complete-note-<?= (int) $collab->id ?>" name="completion_note" rows="2" class="form-control form-control-sm" placeholder="<?= _e('tickets.show.collab_complete_note_ph') ?>"></textarea>
                                                </div>
                                                <div style="display:flex;gap:0.35rem;justify-content:flex-end;">
                                                    <button type="button" class="btn btn-outline btn-xs" data-hide-target="complete-collab-form-<?= (int) $collab->id ?>"><?= _e('tickets.common.cancel') ?></button>
                                                    <button type="submit" class="btn btn-primary btn-xs"><?= _e('tickets.show.collab_complete_submit') ?></button>
                                                </div>
                                            </form>
                                        <?php endif; ?>

                                        <?php if ($canRemoveThis): ?>
                                            <form id="remove-collab-form-<?= (int) $collab->id ?>"
                                                  method="post"
                                                  action="/tickets/<?= e($ticket->id) ?>/collaborations/<?= (int) $collab->id ?>/remove"
                                                  class="ticket-inline-subform"
                                                  style="display:none;"
                                                  data-confirm="<?= _e('tickets.show.collab_remove_confirm') ?>"
                                                  data-confirm-title="<?= _e('tickets.show.collab_remove_confirm_title') ?>"
                                                  data-confirm-type="danger"
                                                  data-confirm-btn="<?= _e('tickets.show.collab_remove_submit') ?>">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <div class="form-group mb-sm">
                                                    <label for="collab-remove-reason-<?= (int) $collab->id ?>" style="font-size:0.78rem;font-weight:600;"><?= _e('tickets.show.collab_remove_reason_label') ?></label>
                                                    <input type="text" id="collab-remove-reason-<?= (int) $collab->id ?>" name="removal_reason" class="form-control form-control-sm" placeholder="<?= _e('tickets.show.collab_remove_reason_ph') ?>">
                                                </div>
                                                <div style="display:flex;gap:0.35rem;justify-content:flex-end;">
                                                    <button type="button" class="btn btn-outline btn-xs" data-hide-target="remove-collab-form-<?= (int) $collab->id ?>"><?= _e('tickets.common.cancel') ?></button>
                                                    <button type="submit" class="btn btn-danger btn-xs"><?= _e('tickets.show.collab_remove_submit') ?></button>
                                                </div>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </details>
            <?php elseif (!$canSeeInternalContext && $activeCollabCount > 0): ?>
                <!-- Neutrale Transparenzanzeige für Melder ohne Offenlegung interner Hinweise -->
                <details class="card card-collapsible" id="ticket-collaborations-card" open>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.show.collab_requester_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <?php if ($openCollabCount > 0): ?>
                                <span class="badge badge-info"><?= _e('tickets.show.collab_requester_running_badge') ?></span>
                            <?php else: ?>
                                <span class="badge badge-success"><?= _e('tickets.show.collab_requester_done_badge') ?></span>
                            <?php endif; ?>
                        </div>
                    </summary>
                    <div class="card-collapsible-content">
                        <p class="text-muted" style="font-size:0.82rem;margin:0;">
                            <?php if ($openCollabCount > 0): ?>
                                <?= _e('tickets.show.collab_requester_running_text', ['count' => $openCollabCount]) ?>
                            <?php else: ?>
                                <?= _e('tickets.show.collab_requester_done_text', ['count' => $completedCollabCount]) ?>
                            <?php endif; ?>
                        </p>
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

                        <?php if (!empty($ticketAliases)): ?>
                            <dt><?= _e('tickets.reclassify.meta_previous_numbers') ?></dt>
                            <dd>
                                <div class="ticket-alias-list">
                                    <?php foreach ($ticketAliases as $aliasItem): ?>
                                        <span class="badge badge-neutral text-mono"
                                              title="<?= e(__('tickets.reclassify.alias_entry_tooltip', [
                                                  'type'     => $aliasItem->previousType->label(),
                                                  'datetime' => format_datetime($aliasItem->createdAt),
                                                  'actor'    => $aliasItem->reclassifiedByName ?? __('tickets.common.default_sender_name'),
                                              ])) ?>">
                                            <?= e($aliasItem->aliasNumber) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </dd>
                        <?php endif; ?>

                        <dt><?= _e('tickets.show.meta_type') ?></dt>
                        <dd><?= e($ticket->type->label()) ?></dd>

                        <dt><?= _e('tickets.show.meta_service_center') ?></dt>
                        <dd>
                            <span class="badge badge-info">
                                <?= e($ticket->serviceCenterName ?? __('tickets.common.default_center')) ?>
                            </span>
                            <?php if (!empty($secondLevelEscalationHint) && $hasStaffCenterAccess): ?>
                                <div class="text-xs text-muted mt-xs">
                                    <?= svg_icon('corner-up-right', ['class' => 'icon']) ?>
                                    <?= _e('tickets.show.second_level_hint', [
                                        'center' => (string) $secondLevelEscalationHint['service_center_name'],
                                        'ci'     => (string) $secondLevelEscalationHint['ci_name'],
                                    ]) ?>
                                </div>
                            <?php endif; ?>
                        </dd>

                        <?php if ($ticket->intakeAreaName !== null): ?>
                            <dt><?= _e('tickets.show.meta_intake_area') ?></dt>
                            <dd><span class="badge badge-neutral"><?= e($ticket->intakeAreaName) ?></span></dd>
                        <?php endif; ?>

                        <dt><?= _e('tickets.show.meta_category') ?></dt>
                        <dd><?= trim($ticket->category) !== '' ? e($ticket->category) : '<span class="text-muted">–</span>' ?></dd>

                        <dt><?= _e('tickets.show.meta_impact') ?></dt>
                        <dd><?= e($ticket->impact->label()) ?></dd>

                        <dt><?= _e('tickets.show.meta_urgency') ?></dt>
                        <dd><?= e($ticket->urgency->label()) ?></dd>

                        <dt><?= _e('tickets.show.meta_priority') ?></dt>
                        <dd><span class="badge <?= e($ticket->priority->badgeClass()) ?>"><?= e($ticket->priority->label()) ?></span></dd>

                        <dt><?= _e('tickets.show.meta_assignee') ?></dt>
                        <dd><strong><?= e($ticket->assignedAgentName ?? __('tickets.common.unassigned')) ?></strong></dd>

                        <dt><?= _e('tickets.show.meta_version') ?></dt>
                        <dd class="text-mono" title="<?= _e('tickets.show.version_title') ?>">v<?= e($ticket->version) ?></dd>

                        <dt><?= _e('tickets.show.meta_updated_at') ?></dt>
                        <dd class="text-mono"><?= e(format_datetime($ticket->updatedAt, true)) ?></dd>
                    </dl>

                    <?php if ($canReclassifyPermission && $reclassificationEligibility !== null): ?>
                        <hr class="ticket-reclassify-divider">
                        <?php if ($canReclassify && $reclassificationEligibility->targetType !== null): ?>
                            <button type="button"
                                    class="btn btn-outline btn-sm btn-block flex-row items-center gap-xs ticket-reclassify-trigger"
                                    data-open-ticket-drawer="reclassify">
                                <?= svg_icon('refresh-cw', ['class' => 'icon']) ?>
                                <span>
                                    <?= $reclassificationEligibility->targetType === TicketType::INCIDENT
                                        ? _e('tickets.reclassify.btn_to_incident')
                                        : _e('tickets.reclassify.btn_to_request') ?>
                                </span>
                            </button>
                        <?php elseif (!empty($reclassificationEligibility->blockingReasons)): ?>
                            <?php
                            $blockLabels = array_map(
                                static fn(string $code): string => __('tickets.reclassify.block_reason.' . $code),
                                $reclassificationEligibility->blockingReasons
                            );
                            ?>
                            <div class="ticket-reclassify-block-note text-xs text-muted">
                                <?= svg_icon('lock', ['class' => 'icon']) ?>
                                <span>
                                    <strong><?= _e('tickets.reclassify.blocked_heading') ?></strong>
                                    <?= e(implode(' · ', $blockLabels)) ?>
                                </span>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php $canLeadThisCenter = isset($canLeadTicketCenter) ? (bool) $canLeadTicketCenter : true; ?>
                    <?php if (!$isReadOnly && $hasStaffCenterAccess && $canLeadThisCenter && \App\Core\Session::hasPermission('sla.override') && !empty($impacts) && !empty($urgencies)): ?>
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

            <!-- Konsolidierte Karte: Eskalation & Verknüpfungen (Geführter Einstieg, Major Incident, Problem RCA, Change RfC & Broadcasts) -->
            <?php
            $linkedBroadcasts = $linkedBroadcasts ?? [];
            $activeBroadcasts = $activeBroadcasts ?? [];
            $availableOpenProblems = $availableOpenProblems ?? [];
            $formatOpenProblemOptionLabel = static function (\App\Models\Problem $probOpt) use ($ticket): string {
                $metaParts = [$probOpt->status->label()];
                if (
                    $probOpt->serviceCenterId !== $ticket->serviceCenterId
                    && $probOpt->serviceCenterName !== null
                    && trim($probOpt->serviceCenterName) !== ''
                ) {
                    $metaParts[] = trim($probOpt->serviceCenterName);
                }
                return $probOpt->problemNumber . ' – ' . $probOpt->title . ' [' . implode(' · ', $metaParts) . ']';
            };
            $isMajorModuleEnabled = is_module_enabled(\App\Enums\SystemModule::MAJOR_INCIDENTS);
            $isProblemModuleEnabled = is_module_enabled(\App\Enums\SystemModule::PROBLEM_MANAGEMENT);
            $isChangeModuleEnabledView = is_module_enabled(\App\Enums\SystemModule::CHANGE_MANAGEMENT);
            $canViewMajorSection = $hasStaffCenterAccess && \App\Core\Session::hasPermission('major_incident.view');
            $canViewProblemSection = $hasStaffCenterAccess && \App\Core\Session::hasPermission('problem.view');
            $canDeclareMajorAction = $canWorkTicket && ($canLeadTicketCenter ?? true) && \App\Core\Session::hasPermission('major_incident.declare');
            $canCreateProblemAction = $canWorkTicket && \App\Core\Session::hasPermission('problem.create');
            $canLinkProblemAction = $canWorkTicket && \App\Core\Session::hasPermission('problem.link_incident');
            $showBroadcastsSection = ($hasStaffCenterAccess && is_module_enabled(\App\Enums\SystemModule::STATUS_PAGE)) || $linkedBroadcasts !== [];
            $showProblemSection = $isProblemModuleEnabled && $canViewProblemSection && ($ticket->isIncident() || ($linkedProblem ?? null) !== null);
            $showMajorSection = $isMajorModuleEnabled && $canViewMajorSection && ($ticket->isIncident() || ($majorIncident ?? null) !== null);
            $showGuidedRequestEscalation = $ticket->isServiceRequest()
                && $canReclassifyPermission
                && ($isMajorModuleEnabled || $isProblemModuleEnabled);
            $showChangeSection = $isChangeModuleEnabledView && ($canViewChanges || $canCreateChange);
            $hasActiveProblem = ($linkedProblem ?? null) !== null;
            $hasActiveMajor = ($majorIncident ?? null) !== null;
            $hasLinkedChanges = $linkedChanges !== [];
            $hasEscalationCard = $showBroadcastsSection || $showProblemSection || $showMajorSection || $showGuidedRequestEscalation || $showChangeSection;
            $isEscalationOpen = $hasActiveProblem || $hasActiveMajor || $hasLinkedChanges;
            ?>
            <?php if ($hasEscalationCard): ?>
                <details class="card card-collapsible" id="ticket-escalations-card" <?= $isEscalationOpen ? 'open' : '' ?>>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.show.escalations_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <?php if ($hasActiveMajor): ?>
                                <span class="badge <?= e($majorIncident->currentStatus->badgeClass()) ?>"><?= e($majorIncident->currentStatus->label()) ?></span>
                            <?php endif; ?>
                            <?php if ($hasActiveProblem): ?>
                                <span class="badge <?= e($linkedProblem->status->badgeClass()) ?>"><?= e($linkedProblem->problemNumber) ?></span>
                            <?php endif; ?>
                            <?php if ($hasLinkedChanges): ?>
                                <span class="badge badge-info"><?= _e('tickets.reclassify.changes_count_badge', ['count' => count($linkedChanges)]) ?></span>
                            <?php endif; ?>
                            <?php if ($linkedBroadcasts !== []): ?>
                                <span class="badge badge-warning"><?= _e('tickets.show.broadcasts_linked_badge', ['count' => count($linkedBroadcasts)]) ?></span>
                            <?php endif; ?>
                        </div>
                    </summary>

                    <div class="card-collapsible-content ticket-escalation-stack">
                        <?php if ($showGuidedRequestEscalation): ?>
                            <div class="ticket-escalation-section ticket-escalation-guided-box" data-reclassify-escalation="true">
                                <div class="ticket-escalation-section-title">
                                    <?= svg_icon('refresh-cw', ['class' => 'icon']) ?>
                                    <span><?= _e('tickets.reclassify.guided_heading') ?></span>
                                </div>
                                <?php if ($canReclassify): ?>
                                    <p class="text-muted text-xs mt-none mb-sm">
                                        <?= _e('tickets.reclassify.guided_intro') ?>
                                    </p>
                                    <div class="ticket-escalation-actions">
                                        <button type="button" class="btn btn-outline btn-xs btn-block" data-open-ticket-drawer="reclassify">
                                            <?= svg_icon('refresh-cw', ['class' => 'icon']) ?> <?= _e('tickets.reclassify.btn_to_incident') ?>
                                        </button>

                                        <?php if ($isMajorModuleEnabled && $canDeclareMajorAction): ?>
                                            <button type="button" class="btn btn-danger btn-xs btn-block" data-reclassify-toggle-target="reclassify-major-form">
                                                <?= svg_icon('zap', ['class' => 'icon']) ?> <?= _e('tickets.reclassify.btn_reclassify_and_major') ?>
                                            </button>
                                            <form id="reclassify-major-form"
                                                  method="post"
                                                  action="/tickets/<?= (int) $ticket->id ?>/reclassify-and-declare-major"
                                                  class="ticket-escalation-inline-form is-hidden">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="version" value="<?= (int) $ticket->version ?>">

                                                <div class="form-group mb-xs">
                                                    <label for="reclass-major-reason" class="text-xs text-bold"><?= _e('tickets.reclassify.field_reason_label') ?> *</label>
                                                    <textarea id="reclass-major-reason" name="reason" rows="2" class="form-control form-control-sm" required minlength="10" placeholder="<?= _e('tickets.reclassify.field_reason_ph_to_incident') ?>"></textarea>
                                                </div>

                                                <div class="form-group mb-xs">
                                                    <label for="reclass-major-impact" class="text-xs text-bold"><?= _e('tickets.show.major_impact_field') ?> *</label>
                                                    <textarea id="reclass-major-impact" name="business_impact" rows="2" class="form-control form-control-sm" required minlength="5" placeholder="<?= _e('tickets.show.major_impact_placeholder') ?>"></textarea>
                                                </div>

                                                <div class="form-group mb-xs">
                                                    <label for="reclass-major-bridge" class="text-xs text-bold"><?= _e('tickets.show.major_bridge_field') ?></label>
                                                    <input type="url" id="reclass-major-bridge" name="bridge_url" class="form-control form-control-sm" placeholder="https://teams.microsoft.com/...">
                                                </div>

                                                <div class="form-group mb-xs">
                                                    <label for="reclass-major-interval" class="text-xs text-bold"><?= _e('tickets.show.major_interval_field') ?></label>
                                                    <select id="reclass-major-interval" name="broadcast_interval_minutes" class="form-control form-control-sm">
                                                        <option value="15"><?= _e('tickets.show.major_interval_15') ?></option>
                                                        <option value="30" selected><?= _e('tickets.show.major_interval_30') ?></option>
                                                        <option value="60"><?= _e('tickets.show.major_interval_60') ?></option>
                                                    </select>
                                                </div>

                                                <div class="ticket-reclassify-options mb-sm">
                                                    <?php if ($isConfidentialCenter): ?>
                                                        <input type="hidden" name="sync_status_page" value="0">
                                                        <div class="text-xs text-muted flex-row items-center gap-xs">
                                                            <?= svg_icon('lock', ['class' => 'icon']) ?>
                                                            <span><?= _e('tickets.reclassify.confidential_no_status_page') ?></span>
                                                        </div>
                                                    <?php else: ?>
                                                        <label class="ticket-reclassify-checkbox text-xs">
                                                            <input type="checkbox" name="sync_status_page" value="1" checked>
                                                            <span><?= _e('tickets.show.major_sync_status_page') ?></span>
                                                        </label>
                                                    <?php endif; ?>
                                                    <label class="ticket-reclassify-checkbox text-xs">
                                                        <input type="checkbox" name="broadcast_webhook" value="1" checked>
                                                        <span><?= _e('tickets.show.major_broadcast_webhook') ?></span>
                                                    </label>
                                                    <label class="ticket-reclassify-checkbox text-xs">
                                                        <input type="checkbox" name="notify_requester" value="1" checked>
                                                        <span><?= _e('tickets.reclassify.field_notify_requester') ?></span>
                                                    </label>
                                                </div>

                                                <button type="submit"
                                                        class="btn btn-danger btn-xs btn-block"
                                                        data-confirm="<?= _e('tickets.reclassify.confirm_major') ?>"
                                                        data-confirm-title="<?= _e('tickets.reclassify.confirm_major_title') ?>"
                                                        data-confirm-type="danger"
                                                        data-confirm-btn="<?= _e('tickets.reclassify.btn_reclassify_and_major') ?>">
                                                    <?= _e('tickets.reclassify.submit_reclassify_and_major') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if ($isProblemModuleEnabled && $canCreateProblemAction): ?>
                                            <button type="button" class="btn btn-outline btn-xs btn-block" data-reclassify-toggle-target="reclassify-problem-create-form">
                                                <?= svg_icon('git-branch', ['class' => 'icon']) ?> <?= _e('tickets.reclassify.btn_reclassify_and_problem_create') ?>
                                            </button>
                                            <form id="reclassify-problem-create-form"
                                                  method="post"
                                                  action="/tickets/<?= (int) $ticket->id ?>/reclassify-and-problem"
                                                  class="ticket-escalation-inline-form is-hidden">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="version" value="<?= (int) $ticket->version ?>">
                                                <input type="hidden" name="mode" value="create">
                                                <div class="form-group mb-xs">
                                                    <label for="reclass-prb-create-reason" class="text-xs text-bold"><?= _e('tickets.reclassify.field_reason_label') ?> *</label>
                                                    <textarea id="reclass-prb-create-reason" name="reason" rows="2" class="form-control form-control-sm" required minlength="10" placeholder="<?= _e('tickets.reclassify.field_reason_ph_to_incident') ?>"></textarea>
                                                </div>
                                                <label class="ticket-reclassify-checkbox text-xs mb-sm">
                                                    <input type="checkbox" name="notify_requester" value="1" checked>
                                                    <span><?= _e('tickets.reclassify.field_notify_requester') ?></span>
                                                </label>
                                                <button type="submit" class="btn btn-secondary btn-xs btn-block">
                                                    <?= _e('tickets.reclassify.submit_reclassify_and_problem_create') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if ($isProblemModuleEnabled && $canViewProblemSection && $canLinkProblemAction): ?>
                                            <button type="button" class="btn btn-outline btn-xs btn-block" data-reclassify-toggle-target="reclassify-problem-link-form">
                                                <?= svg_icon('link', ['class' => 'icon']) ?> <?= _e('tickets.reclassify.btn_reclassify_and_problem_link') ?>
                                            </button>
                                            <?php if ($availableOpenProblems !== []): ?>
                                                <form id="reclassify-problem-link-form"
                                                      method="post"
                                                      action="/tickets/<?= (int) $ticket->id ?>/reclassify-and-problem"
                                                      class="ticket-escalation-inline-form is-hidden">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="version" value="<?= (int) $ticket->version ?>">
                                                    <input type="hidden" name="mode" value="link">
                                                    <div class="form-group mb-xs">
                                                        <label for="reclass-prb-id" class="text-xs text-bold"><?= _e('tickets.reclassify.field_problem_number_label') ?> *</label>
                                                        <select id="reclass-prb-id" name="problem_id" class="form-control form-control-sm" data-searchable="true" required>
                                                            <option value=""><?= _e('tickets.show.problem_link_placeholder') ?></option>
                                                            <?php foreach ($availableOpenProblems as $probOpt): ?>
                                                                <option value="<?= (int) $probOpt->id ?>"><?= e($formatOpenProblemOptionLabel($probOpt)) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                    <div class="form-group mb-xs">
                                                        <label for="reclass-prb-link-reason" class="text-xs text-bold"><?= _e('tickets.reclassify.field_reason_label') ?> *</label>
                                                        <textarea id="reclass-prb-link-reason" name="reason" rows="2" class="form-control form-control-sm" required minlength="10" placeholder="<?= _e('tickets.reclassify.field_reason_ph_to_incident') ?>"></textarea>
                                                    </div>
                                                    <label class="ticket-reclassify-checkbox text-xs mb-sm">
                                                        <input type="checkbox" name="notify_requester" value="1" checked>
                                                        <span><?= _e('tickets.reclassify.field_notify_requester') ?></span>
                                                    </label>
                                                    <button type="submit" class="btn btn-secondary btn-xs btn-block">
                                                        <?= _e('tickets.reclassify.submit_reclassify_and_problem_link') ?>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <div id="reclassify-problem-link-form" class="ticket-escalation-inline-form is-hidden">
                                                    <p class="text-muted text-xs mt-none mb-none"><?= _e('tickets.show.problem_link_none_open') ?></p>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($reclassificationEligibility !== null && !empty($reclassificationEligibility->blockingReasons)): ?>
                                    <?php
                                    $guidedBlockLabels = array_map(
                                        static fn(string $code): string => __('tickets.reclassify.block_reason.' . $code),
                                        $reclassificationEligibility->blockingReasons
                                    );
                                    ?>
                                    <div class="ticket-reclassify-block-note text-xs text-muted">
                                        <?= svg_icon('lock', ['class' => 'icon']) ?>
                                        <span>
                                            <strong><?= _e('tickets.reclassify.blocked_heading') ?></strong>
                                            <?= e(implode(' · ', $guidedBlockLabels)) ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($showMajorSection): ?>
                            <div class="ticket-escalation-section">
                                <div class="ticket-escalation-section-title">
                                    <?= svg_icon('zap', ['class' => 'icon']) ?>
                                    <span><?= _e('tickets.show.major_heading') ?></span>
                                </div>
                                <?php if ($hasActiveMajor): ?>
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
                                    <?php if ($canWorkTicket && ($canLeadTicketCenter ?? true) && \App\Core\Session::hasPermission('major_incident.declare')): ?>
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
                        <?php endif; ?>

                        <?php if ($showProblemSection): ?>
                            <div class="ticket-escalation-section">
                                <div class="ticket-escalation-section-title">
                                    <?= svg_icon('git-branch', ['class' => 'icon']) ?>
                                    <span><?= _e('tickets.show.problem_heading') ?></span>
                                </div>
                                <?php if ($hasActiveProblem): ?>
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
                                    <?php if ($canWorkTicket && \App\Core\Session::hasPermission('problem.link_incident')): ?>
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
                                    <?php if ($canWorkTicket && (\App\Core\Session::hasPermission('problem.create') || \App\Core\Session::hasPermission('problem.link_incident'))): ?>
                                        <div class="form-stack gap-xs">
                                            <?php if (\App\Core\Session::hasPermission('problem.create')): ?>
                                                <a href="/problems/create?incident_id=<?= (int) $ticket->id ?>" class="btn btn-outline btn-xs btn-block">
                                                    <?= svg_icon('plus', ['class' => 'icon']) ?> <?= _e('tickets.show.problem_create_btn') ?>
                                                </a>
                                            <?php endif; ?>
                                            <?php if (\App\Core\Session::hasPermission('problem.link_incident')): ?>
                                                <?php if ($availableOpenProblems !== []): ?>
                                                    <form method="post" action="/tickets/<?= (int) $ticket->id ?>/link-problem" class="form-stack mt-xs">
                                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                        <div class="form-group mb-xs">
                                                            <label for="ticket-link-problem-id" class="text-xs text-bold"><?= _e('tickets.show.problem_link_label') ?></label>
                                                            <select id="ticket-link-problem-id" name="problem_id" class="form-control form-control-sm" data-searchable="true" required>
                                                                <option value=""><?= _e('tickets.show.problem_link_placeholder') ?></option>
                                                                <?php foreach ($availableOpenProblems as $probOpt): ?>
                                                                    <option value="<?= (int) $probOpt->id ?>"><?= e($formatOpenProblemOptionLabel($probOpt)) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <button type="submit" class="btn btn-outline btn-sm btn-block">
                                                            <?= svg_icon('link', ['class' => 'icon']) ?> <?= _e('tickets.show.problem_link_title') ?>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <p class="text-muted text-xs mt-xs mb-none"><?= _e('tickets.show.problem_link_none_open') ?></p>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($showBroadcastsSection): ?>
                            <div class="ticket-escalation-section">
                                <div class="ticket-escalation-section-title">
                                    <?= svg_icon('megaphone', ['class' => 'icon']) ?>
                                    <span><?= _e('tickets.show.broadcasts_heading') ?></span>
                                </div>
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
                                    <p class="text-muted" style="font-size:0.82rem;margin:0 0 0.6rem;"><?= _e('tickets.show.broadcasts_empty') ?></p>
                                <?php endif; ?>

                                <?php if ($canWorkTicket && $activeBroadcasts !== []): ?>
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
                        <?php endif; ?>

                        <?php if ($showChangeSection): ?>
                            <div class="ticket-escalation-section" id="ticket-linked-changes-section">
                                <div class="ticket-escalation-section-title">
                                    <?= svg_icon('git-pull-request', ['class' => 'icon']) ?>
                                    <span><?= _e('tickets.reclassify.change_heading') ?></span>
                                </div>
                                <?php if ($linkedChanges !== []): ?>
                                    <ul class="ticket-linked-change-list">
                                        <?php foreach ($linkedChanges as $chg): ?>
                                            <?php $chgPhase = ChangePhase::tryFrom((string) ($chg['change_phase'] ?? '')); ?>
                                            <li class="ticket-linked-change-item">
                                                <div class="flex-between items-center gap-xs">
                                                    <a href="/changes/<?= (int) $chg['id'] ?>" class="ticket-linked-change-link text-mono text-bold">
                                                        <?= e($chg['change_number']) ?>
                                                    </a>
                                                    <?php if ($chgPhase !== null): ?>
                                                        <span class="badge <?= e($chgPhase->badgeClass()) ?>"><?= e($chgPhase->label()) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-xs text-muted ticket-linked-change-meta">
                                                    <?= e($chg['title']) ?>
                                                </div>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <p class="text-muted text-xs mt-none mb-sm"><?= _e('tickets.reclassify.change_empty') ?></p>
                                <?php endif; ?>
                                <?php if ($canCreateChange): ?>
                                    <a href="/changes/create?ticket_id=<?= (int) $ticket->id ?>" class="btn btn-outline btn-xs btn-block">
                                        <?= svg_icon('plus', ['class' => 'icon']) ?> <?= _e('tickets.reclassify.change_create_btn') ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endif; ?>

            <?php
            $linkedAssets = $linkedAssets ?? [];
            $availableCis = $availableCis ?? [];
            $canViewCmdbAssetLink = is_module_enabled(\App\Enums\SystemModule::CMDB)
                && (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.manage'));
            $canLinkCmdbAssets = !$isReadOnly && $hasStaffCenterAccess && is_module_enabled(\App\Enums\SystemModule::CMDB);
            ?>
            <?php if (is_module_enabled(\App\Enums\SystemModule::CMDB) && ($linkedAssets !== [] || $canLinkCmdbAssets)): ?>
                <details class="card card-collapsible" id="ticket-linked-assets-card" <?= $linkedAssets !== [] ? 'open' : '' ?>>
                    <summary class="card-header cursor-pointer flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <strong><?= _e('tickets.show.assets_heading') ?></strong>
                        </div>
                        <div class="card-summary-right">
                            <span class="badge <?= $linkedAssets !== [] ? 'badge-info' : 'badge-neutral' ?>"><?= (int) count($linkedAssets) ?></span>
                        </div>
                    </summary>
                    <div class="card-collapsible-content">
                        <?php if ($linkedAssets === []): ?>
                            <p class="text-muted text-sm mb-sm"><?= _e('tickets.show.assets_empty') ?></p>
                        <?php else: ?>
                            <ul class="attachment-list mb-sm">
                                <?php foreach ($linkedAssets as $assetLink): ?>
                                    <li class="attachment-item">
                                        <div>
                                            <?php if ($canViewCmdbAssetLink): ?>
                                                <a href="/cmdb/<?= (int) $assetLink->ciId ?>" class="attachment-link">
                                                    <?= svg_icon('server') ?> <strong><?= e($assetLink->ciName) ?></strong>
                                                </a>
                                            <?php else: ?>
                                                <span class="attachment-link">
                                                    <?= svg_icon('server') ?> <strong><?= e($assetLink->ciName) ?></strong>
                                                </span>
                                            <?php endif; ?>
                                            <div class="text-muted text-sm text-mono"><?= e($assetLink->ciNumber) ?></div>
                                        </div>
                                        <div class="action-group">
                                            <?php $ciSt = \App\Enums\CiStatus::tryFrom($assetLink->ciStatus); ?>
                                            <?php if ($ciSt !== null): ?>
                                                <span class="badge <?= e($ciSt->badgeClass()) ?>"><?= e($ciSt->label()) ?></span>
                                            <?php endif; ?>
                                            <?php if ($canLinkCmdbAssets): ?>
                                                <form method="post" action="/tickets/<?= (int) $ticket->id ?>/assets/<?= (int) $assetLink->ciId ?>/unlink" class="inline-form"
                                                      data-confirm="<?= _e('tickets.show.asset_unlink_confirm') ?>"
                                                      data-confirm-title="<?= _e('tickets.show.asset_unlink_title') ?>">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <button type="submit" class="btn btn-ghost btn-xs text-danger" aria-label="<?= _e('tickets.show.asset_unlink_btn') ?>" title="<?= _e('tickets.show.asset_unlink_btn') ?>">
                                                        <?= svg_icon('x') ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if ($canLinkCmdbAssets && $availableCis !== []): ?>
                            <form method="post" action="/tickets/<?= (int) $ticket->id ?>/assets/link" class="form-stack">
                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                <div class="form-group mb-xs">
                                    <label for="ticket-link-ci-id" class="text-sm"><?= _e('tickets.show.asset_link_label') ?></label>
                                    <select id="ticket-link-ci-id" name="ci_id" class="form-control form-control-sm" data-searchable="true" required>
                                        <option value=""><?= _e('tickets.show.asset_link_placeholder') ?></option>
                                        <?php foreach ($availableCis as $ciOpt): ?>
                                            <option value="<?= (int) $ciOpt->id ?>"><?= e($ciOpt->ciNumber) ?> – <?= e($ciOpt->name) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-secondary btn-xs"><?= svg_icon('link') ?> <?= _e('tickets.show.asset_link_btn') ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endif; ?>

            <!-- Sichere Dateianhänge (Außerhalb von public/ mit nosniff-Download) -->
            <details class="card card-collapsible" <?= $attachments !== [] ? 'open' : '' ?>>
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
    $canChangeStatus = !$isReadOnly && $allowedNextStatuses !== [];
    $canAssign = !$isReadOnly && $hasStaffCenterAccess && \App\Core\Session::hasPermission('ticket.assign');
    $canTransferSc = !$isReadOnly && $hasStaffCenterAccess && \App\Core\Session::hasPermission('ticket.transfer_center') && !empty($serviceCenters);
    $canExecuteMacro = !$isReadOnly && $hasStaffCenterAccess && $isCannedMacrosModuleEnabled && \App\Core\Session::hasPermission('macro.use') && !empty($availableMacros);
    ?>
    <?php if ($canChangeStatus || $canAssign || $canTransferSc || $canExecuteMacro || $canCollaborate || $canRequestApproval || $canReclassify || $canManageFollowUp): ?>
        <div class="ticket-sticky-footer-wrap" id="ticket-action-bar-wrap">
            <!-- Ausklappbarer Drawer für Aktions-Panels (Status-Details, Zuweisen, Service-Center, Hinzuziehen, Genehmigung, Makros) -->
            <div class="ticket-sticky-footer-drawer" id="ticket-action-drawer">
                <?php if ($canChangeStatus): ?>
                    <div id="drawer-panel-status" class="ticket-drawer-panel ticket-drawer-panel-left" style="display:none;">
                        <div class="flex-between mb-sm" style="align-items:center;">
                            <h4 class="ticket-drawer-title">
                                <?= svg_icon('edit') ?> <?= _e('tickets.show.drawer_status_heading') ?>
                            </h4>
                            <button type="button" class="btn btn-outline btn-sm" id="btn-close-status-drawer" data-close-ticket-drawer="true" title="<?= _e('tickets.common.close') ?>">&times; <?= _e('tickets.common.close') ?></button>
                        </div>

                        <?php if ($hasPendingApprovals): ?>
                            <div class="alert alert-warning mb-sm" style="font-size:0.82rem;padding:0.5rem 0.75rem;">
                                <?= svg_icon('lock', ['class' => 'icon']) ?> <?= _e('tickets.show.drawer_status_approval_lock_hint') ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($hasStaffCenterAccess): ?>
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
                        <?php endif; ?>

                        <div class="form-group" style="margin-bottom:0.75rem;">
                            <label for="status_comment" style="font-weight:600;font-size:0.85rem;">
                                <?= _e('tickets.show.drawer_comment_label') ?> <span id="comment-required-asterisk" class="text-danger" style="display:none;">*</span>
                            </label>
                            <textarea form="form-sticky-status" id="status_comment" name="comment" rows="2" class="form-control"
                                      placeholder="<?= _e('tickets.show.drawer_comment_placeholder') ?>"></textarea>
                        </div>

                        <?php if ($hasStaffCenterAccess): ?>
                            <div class="form-group" style="margin-bottom:0.75rem;">
                                <label style="font-weight:normal;display:flex;align-items:center;gap:0.4rem;font-size:0.85rem;">
                                    <input form="form-sticky-status" type="checkbox" name="is_internal_comment" value="1">
                                    <?= _e('tickets.show.drawer_internal_checkbox') ?>
                                </label>
                            </div>
                        <?php endif; ?>

                        <?php if ($canManageFollowUp): ?>
                            <div id="status-drawer-follow-up-box"
                                 class="ticket-follow-up-inline-box mb-sm is-hidden"
                                 data-mandatory-on-pending="<?= $followUpConfig->mandatoryOnPending ? '1' : '0' ?>"
                                 data-has-scheduled="<?= ($activeFollowUp !== null && $activeFollowUp->isScheduled()) ? '1' : '0' ?>">
                                <div class="flex-between items-center mb-xs">
                                    <label for="status_follow_up_due_at" class="text-sm text-bold mb-none">
                                        <?= svg_icon('calendar', ['class' => 'icon']) ?>
                                        <?= _e('tickets.follow_up.inline_heading') ?>
                                        <span id="status-follow-up-required-star" class="text-danger is-hidden">*</span>
                                    </label>
                                    <div class="ticket-follow-up-presets">
                                        <?php foreach ($followUpPresets as $preset): ?>
                                            <button type="button"
                                                    class="btn btn-outline ticket-follow-up-preset-btn"
                                                    data-follow-up-preset-target="status_follow_up_due_at"
                                                    data-follow-up-preset-value="<?= e((string) $preset['due_at_local_input']) ?>"
                                                    title="<?= e((string) $preset['formatted']) ?>">
                                                <?= e((string) $preset['label']) ?>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <div class="grid-two-col">
                                    <div class="form-group mb-none">
                                        <label for="status_follow_up_due_at" class="text-xs text-muted"><?= _e('tickets.follow_up.due_at_label') ?></label>
                                        <input form="form-sticky-status"
                                               type="datetime-local"
                                               id="status_follow_up_due_at"
                                               name="follow_up_due_at"
                                               class="form-control form-control-sm"
                                               value="">
                                    </div>
                                    <div class="form-group mb-none">
                                        <label for="status_follow_up_note" class="text-xs text-muted"><?= _e('tickets.follow_up.note_label') ?></label>
                                        <input form="form-sticky-status"
                                               type="text"
                                               id="status_follow_up_note"
                                               name="follow_up_note"
                                               class="form-control form-control-sm"
                                               maxlength="500"
                                               placeholder="<?= _e('tickets.follow_up.note_placeholder_short') ?>">
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="ticket-drawer-actions">
                            <button type="button" class="btn btn-outline btn-sm" id="btn-cancel-status-drawer" data-close-ticket-drawer="true"><?= _e('tickets.common.cancel') ?></button>
                            <button type="submit" form="form-sticky-status" class="btn btn-primary btn-sm"><?= _e('tickets.show.drawer_status_submit') ?></button>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($canManageFollowUp): ?>
                    <div id="drawer-panel-follow-up"
                         class="ticket-drawer-panel ticket-drawer-panel-right ticket-drawer-panel-wide is-hidden"
                         data-use-hidden-class="1">
                        <form method="post" action="/tickets/<?= (int) $ticket->id ?>/follow-up" id="form-sticky-follow-up" class="form-stack">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                            <div class="flex-between items-center mb-sm">
                                <h4 class="ticket-drawer-title">
                                    <?= svg_icon('calendar') ?>
                                    <?= $activeFollowUp !== null ? _e('tickets.follow_up.drawer_heading_edit') : _e('tickets.follow_up.drawer_heading_create') ?>
                                </h4>
                                <button type="button" class="btn btn-outline btn-sm" id="btn-close-follow-up-drawer" data-close-ticket-drawer="true" title="<?= _e('tickets.common.close') ?>">&times; <?= _e('tickets.common.close') ?></button>
                            </div>

                            <div class="form-group mb-sm">
                                <span class="text-xs text-muted text-bold"><?= _e('tickets.follow_up.presets_label') ?></span>
                                <div class="ticket-follow-up-presets mt-xs">
                                    <?php foreach ($followUpPresets as $preset): ?>
                                        <button type="button"
                                                class="btn btn-outline ticket-follow-up-preset-btn"
                                                data-follow-up-preset-target="follow_up_due_at"
                                                data-follow-up-preset-value="<?= e((string) $preset['due_at_local_input']) ?>"
                                                title="<?= e((string) $preset['formatted']) ?>">
                                            <?= e((string) $preset['label']) ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="grid-two-col mb-sm">
                                <div class="form-group mb-none">
                                    <label for="follow_up_due_at" class="text-sm text-bold"><?= _e('tickets.follow_up.due_at_label') ?> <span class="text-danger">*</span></label>
                                    <input type="datetime-local"
                                           id="follow_up_due_at"
                                           name="due_at"
                                           class="form-control"
                                           required
                                           value="<?= e($activeFollowUpLocalInput) ?>">
                                </div>
                                <div class="form-group mb-none">
                                    <label for="follow_up_note" class="text-sm text-bold"><?= _e('tickets.follow_up.note_label') ?></label>
                                    <input type="text"
                                           id="follow_up_note"
                                           name="note"
                                           class="form-control"
                                           maxlength="500"
                                           value="<?= e($activeFollowUp?->note ?? '') ?>"
                                           placeholder="<?= _e('tickets.follow_up.note_placeholder') ?>">
                                </div>
                            </div>

                            <div class="inline-cluster gap-md mb-sm">
                                <label class="inline-cluster gap-xs text-sm">
                                    <input type="checkbox"
                                           name="auto_resume_on_due"
                                           value="1"
                                           <?= ($activeFollowUp !== null ? $activeFollowUp->autoResumeOnDue : $followUpConfig->defaultAutoResume) ? 'checked' : '' ?>>
                                    <span><?= _e('tickets.follow_up.checkbox_auto_resume') ?></span>
                                </label>
                                <label class="inline-cluster gap-xs text-sm">
                                    <input type="checkbox"
                                           name="cancel_on_reply"
                                           value="1"
                                           <?= ($activeFollowUp !== null ? $activeFollowUp->cancelOnReply : $followUpConfig->defaultCancelOnReply) ? 'checked' : '' ?>>
                                    <span><?= _e('tickets.follow_up.checkbox_cancel_on_reply') ?></span>
                                </label>
                            </div>

                            <div class="ticket-drawer-actions">
                                <button type="button" class="btn btn-outline btn-sm" data-close-ticket-drawer="true"><?= _e('tickets.common.cancel') ?></button>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <?= svg_icon('check') ?> <?= $activeFollowUp !== null ? _e('tickets.follow_up.btn_update') : _e('tickets.follow_up.btn_save') ?>
                                </button>
                            </div>
                        </form>

                        <?php if ($activeFollowUp !== null): ?>
                            <div class="flex-end gap-xs mt-sm">
                                <form method="post" action="/tickets/<?= (int) $ticket->id ?>/follow-up/resolve" class="inline-form">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="mode" value="complete">
                                    <button type="submit" class="btn btn-secondary btn-sm">
                                        <?= svg_icon('check') ?> <?= _e('tickets.follow_up.btn_complete') ?>
                                    </button>
                                </form>
                                <form method="post" action="/tickets/<?= (int) $ticket->id ?>/follow-up/resolve" class="inline-form">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="mode" value="cancel">
                                    <button type="submit" class="btn btn-outline btn-sm text-danger">
                                        <?= svg_icon('x') ?> <?= _e('tickets.follow_up.btn_cancel') ?>
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($canAssign): ?>
                    <div id="drawer-panel-assign" class="ticket-drawer-panel ticket-drawer-panel-right ticket-drawer-panel-compact" style="display:none;">
                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/assign" id="form-sticky-assign" class="form-stack">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="version" value="<?= e($ticket->version) ?>">

                            <div class="flex-between mb-sm" style="align-items:center;">
                                <h4 class="ticket-drawer-title">
                                    <?= svg_icon('user') ?> <?= _e('tickets.show.drawer_assign_heading') ?>
                                </h4>
                                <button type="button" class="btn btn-outline btn-sm" id="btn-close-assign-drawer" data-close-ticket-drawer="true" title="<?= _e('tickets.common.close') ?>">&times; <?= _e('tickets.common.close') ?></button>
                            </div>

                            <div class="ticket-drawer-inline-form">
                                <div class="form-group" style="margin:0;flex:1;max-width:420px;">
                                    <label for="assigned_agent_id" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_assign_label') ?></label>
                                    <select id="assigned_agent_id" name="assigned_agent_id" class="form-control" data-searchable="true">
                                        <option value=""><?= _e('tickets.common.unassigned') ?></option>
                                        <?php foreach ($assignableStaff as $staffUser): ?>
                                            <option value="<?= e($staffUser->id) ?>" <?= $ticket->assignedAgentId === $staffUser->id ? 'selected' : '' ?>>
                                                <?= e($staffUser->fullName()) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="ticket-drawer-actions">
                                    <button type="button" class="btn btn-outline btn-sm" data-close-ticket-drawer="true"><?= _e('tickets.common.cancel') ?></button>
                                    <button type="submit" class="btn btn-primary btn-sm"><?= _e('tickets.show.sticky_assign_btn') ?></button>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if ($canTransferSc): ?>
                    <div id="drawer-panel-transfer" class="ticket-drawer-panel ticket-drawer-panel-right ticket-drawer-panel-wide" style="display:none;">
                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/transfer-center" id="form-sticky-transfer" class="form-stack">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="version" value="<?= e($ticket->version) ?>">

                            <div class="flex-between mb-sm" style="align-items:center;">
                                <h4 class="ticket-drawer-title">
                                    <?= svg_icon('corner-up-right') ?> <?= _e('tickets.show.drawer_transfer_heading') ?>
                                </h4>
                                <button type="button" class="btn btn-outline btn-sm" id="btn-close-transfer-drawer" data-close-ticket-drawer="true" title="<?= _e('tickets.common.close') ?>">&times; <?= _e('tickets.common.close') ?></button>
                            </div>

                            <div class="ticket-drawer-transfer-grid">
                                <div class="form-group m-none">
                                    <label for="target_service_center_id" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_transfer_target_label') ?></label>
                                    <select id="target_service_center_id" name="target_service_center_id" class="form-control" data-searchable="true" required>
                                        <option value=""><?= _e('tickets.common.select_placeholder') ?></option>
                                        <?php foreach ($serviceCenters as $sc): ?>
                                            <?php if ($sc->id !== $ticket->serviceCenterId): ?>
                                                <?php $isRecommendedSecondLevel = !empty($secondLevelEscalationHint) && (int) $secondLevelEscalationHint['service_center_id'] === $sc->id; ?>
                                                <option value="<?= e($sc->id) ?>"
                                                        data-restricts-co-requesters="<?= ($sc->isConfidential || !$sc->allowRequesterCoRequesters) ? '1' : '0' ?>"
                                                        <?= $isRecommendedSecondLevel ? 'selected' : '' ?>>
                                                    <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?> · <?= e($sc->supportLevel->shortLabel()) ?>)<?= $sc->isConfidential ? _e('tickets.common.confidential_suffix') : '' ?><?= $isRecommendedSecondLevel ? ' – ' . _e('tickets.show.second_level_recommended_suffix') : '' ?>
                                                </option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if (!empty($secondLevelEscalationHint)): ?>
                                        <small class="form-hint text-muted">
                                            <?= _e('tickets.show.second_level_drawer_hint', [
                                                'center' => (string) $secondLevelEscalationHint['service_center_name'],
                                                'ci'     => (string) $secondLevelEscalationHint['ci_name'],
                                            ]) ?>
                                        </small>
                                    <?php endif; ?>
                                </div>

                                <div class="form-group m-none">
                                    <label for="transfer_reason" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_transfer_reason_label') ?></label>
                                    <textarea id="transfer_reason" name="transfer_reason" rows="2" class="form-control" required minlength="5"
                                              placeholder="<?= _e('tickets.show.drawer_transfer_reason_ph') ?>"></textarea>
                                </div>
                            </div>

                            <?php if (!empty($coRequesters)): ?>
                                <div id="transfer-co-requester-warning"
                                     class="co-requester-transfer-warning is-hidden"
                                     data-co-requester-count="<?= e(count($coRequesters)) ?>">
                                    <strong><?= svg_icon('alert-triangle') ?> <?= _e('tickets.co_requesters.transfer_warning_heading', ['count' => count($coRequesters)]) ?></strong>
                                    <p class="text-muted mt-xs mb-none"><?= _e('tickets.co_requesters.transfer_warning_desc') ?></p>
                                    <div class="co-requester-transfer-options">
                                        <label class="co-requester-transfer-option">
                                            <input type="radio" name="co_requester_transfer_action" value="remove" checked disabled>
                                            <span><?= _e('tickets.co_requesters.transfer_action_remove') ?></span>
                                        </label>
                                        <label class="co-requester-transfer-option">
                                            <input type="radio" name="co_requester_transfer_action" value="keep" disabled>
                                            <span><?= _e('tickets.co_requesters.transfer_action_keep') ?></span>
                                        </label>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if ($activeFollowUp !== null): ?>
                                <div class="form-group mt-sm mb-none">
                                    <label class="inline-cluster gap-xs text-sm">
                                        <input type="checkbox" name="remove_follow_up" value="1">
                                        <span><?= _e('tickets.follow_up.transfer_remove_checkbox', ['datetime' => format_datetime($activeFollowUp->dueAt)]) ?></span>
                                    </label>
                                </div>
                            <?php endif; ?>

                            <div class="ticket-drawer-actions" style="margin-top:0.75rem;">
                                <button type="button" class="btn btn-outline btn-sm" id="btn-cancel-transfer-drawer" data-close-ticket-drawer="true"><?= _e('tickets.common.cancel') ?></button>
                                <button type="submit" class="btn btn-primary btn-sm" data-confirm="<?= _e('tickets.show.drawer_transfer_confirm') ?>" data-confirm-title="<?= _e('tickets.show.drawer_transfer_confirm_title') ?>" data-confirm-type="warning" data-confirm-btn="<?= _e('tickets.show.drawer_transfer_btn') ?>">
                                    <?= _e('tickets.show.drawer_transfer_btn') ?>
                                </button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if ($canReclassify && $reclassificationEligibility !== null && $reclassificationEligibility->targetType !== null): ?>
                    <?php
                    $reclassTargetType = $reclassificationEligibility->targetType;
                    $canAdjustSlaOnReclassify = !$isReadOnly
                        && $hasStaffCenterAccess
                        && ($canLeadTicketCenter ?? false)
                        && \App\Core\Session::hasPermission('sla.override');
                    ?>
                    <div id="drawer-panel-reclassify"
                         class="ticket-drawer-panel ticket-drawer-panel-right ticket-drawer-panel-wide is-hidden"
                         data-use-hidden-class="1"
                         data-reclassify-drawer="true"
                         data-target-type="<?= e($reclassTargetType->value) ?>">
                        <form method="post"
                              action="/tickets/<?= (int) $ticket->id ?>/reclassify"
                              id="form-sticky-reclassify"
                              class="form-stack">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="version" value="<?= (int) $ticket->version ?>">
                            <input type="hidden" name="target_type" value="<?= e($reclassTargetType->value) ?>">

                            <div class="flex-between items-center mb-sm">
                                <h4 class="ticket-drawer-title">
                                    <?= svg_icon('refresh-cw', ['class' => 'icon']) ?>
                                    <?= $reclassTargetType === TicketType::INCIDENT
                                        ? _e('tickets.reclassify.drawer_heading_to_incident')
                                        : _e('tickets.reclassify.drawer_heading_to_request') ?>
                                </h4>
                                <button type="button" class="btn btn-outline btn-sm" id="btn-close-reclassify-drawer" data-close-ticket-drawer="true" title="<?= _e('tickets.common.close') ?>">&times; <?= _e('tickets.common.close') ?></button>
                            </div>

                            <div class="ticket-reclassify-summary">
                                <span class="badge badge-neutral text-mono"><?= e($ticket->ticketNumber) ?></span>
                                <span class="badge <?= e($ticket->type->badgeClass()) ?>"><?= e($ticket->type->label()) ?></span>
                                <?= svg_icon('arrow-right', ['class' => 'icon text-muted']) ?>
                                <span class="badge badge-info text-mono"><?= e($reclassTargetType->prefix()) ?>#…</span>
                                <span class="badge <?= e($reclassTargetType->badgeClass()) ?>"><?= e($reclassTargetType->label()) ?></span>
                            </div>

                            <?php if ($reclassTargetType === TicketType::INCIDENT && $ticket->isSlaExempt): ?>
                                <div class="alert alert-info ticket-reclassify-sla-hint mb-none" role="status">
                                    <?= svg_icon('clock', ['class' => 'icon']) ?>
                                    <span><?= _e('tickets.reclassify.sla_auto_activate_hint') ?></span>
                                </div>
                            <?php endif; ?>

                            <div class="ticket-reclassify-grid">
                                <div class="form-group m-none">
                                    <label for="reclassify-category" class="text-sm text-bold"><?= _e('tickets.show.meta_category') ?></label>
                                    <?php if (!empty($reclassificationCategories)): ?>
                                        <?php
                                        $catNames = array_map(static fn($c): string => $c->name, $reclassificationCategories);
                                        $currentCatInList = in_array($ticket->category, $catNames, true);
                                        ?>
                                        <select id="reclassify-category" name="category" class="form-control form-control-sm" data-searchable="true">
                                            <?php if (!$currentCatInList && $ticket->category !== ''): ?>
                                                <option value="<?= e($ticket->category) ?>" selected><?= e($ticket->category) ?></option>
                                            <?php endif; ?>
                                            <?php foreach ($reclassificationCategories as $catOpt): ?>
                                                <option value="<?= e($catOpt->name) ?>" <?= $ticket->category === $catOpt->name ? 'selected' : '' ?>>
                                                    <?= e($catOpt->name) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php else: ?>
                                        <input type="text" id="reclassify-category" name="category" class="form-control form-control-sm" value="<?= e($ticket->category) ?>" maxlength="120">
                                    <?php endif; ?>
                                </div>

                                <?php if ($reclassTargetType === TicketType::SERVICE_REQUEST && !empty($reclassificationCatalogItems)): ?>
                                    <div class="form-group m-none">
                                        <label for="reclassify-catalog-item" class="text-sm text-bold"><?= _e('tickets.reclassify.field_catalog_item_label') ?></label>
                                        <select id="reclassify-catalog-item" name="catalog_item_id" class="form-control form-control-sm" data-searchable="true" data-reclassify-catalog-select="true">
                                            <option value=""><?= _e('tickets.reclassify.field_catalog_item_none') ?></option>
                                            <?php foreach ($reclassificationCatalogItems as $tplOpt): ?>
                                                <option value="<?= (int) $tplOpt->id ?>"
                                                        data-sla-exempt="<?= $tplOpt->isSlaEnabled ? '0' : '1' ?>"
                                                        <?= $ticket->catalogItemId === $tplOpt->id ? 'selected' : '' ?>>
                                                    <?= e($tplOpt->name) ?><?= !$tplOpt->isSlaEnabled ? ' (' . e(__('tickets.show.sla_exempt_compact_badge')) . ')' : '' ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small id="reclassify-catalog-sla-hint" class="text-muted form-hint is-hidden">
                                            <?= _e('tickets.reclassify.catalog_sla_exempt_hint') ?>
                                        </small>
                                    </div>
                                <?php endif; ?>

                                <?php if ($canAdjustSlaOnReclassify && !empty($impacts) && !empty($urgencies)): ?>
                                    <div class="form-group m-none">
                                        <label for="reclassify-impact" class="text-sm text-bold"><?= _e('tickets.show.meta_impact') ?></label>
                                        <select id="reclassify-impact" name="impact" class="form-control form-control-sm" data-reclassify-impact="true">
                                            <?php foreach ($impacts as $impOpt): ?>
                                                <option value="<?= e($impOpt->value) ?>" <?= $ticket->impact === $impOpt ? 'selected' : '' ?>>
                                                    <?= e($impOpt->label()) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="form-group m-none">
                                        <label for="reclassify-urgency" class="text-sm text-bold"><?= _e('tickets.show.meta_urgency') ?></label>
                                        <select id="reclassify-urgency" name="urgency" class="form-control form-control-sm" data-reclassify-urgency="true">
                                            <?php foreach ($urgencies as $urgOpt): ?>
                                                <option value="<?= e($urgOpt->value) ?>" <?= $ticket->urgency === $urgOpt ? 'selected' : '' ?>>
                                                    <?= e($urgOpt->label()) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="mt-xs text-xs text-muted flex-row items-center gap-xs">
                                            <span><?= _e('tickets.reclassify.priority_preview_label') ?></span>
                                            <span id="reclassify-priority-preview" class="badge <?= e($ticket->priority->badgeClass()) ?>">
                                                <?= e($ticket->priority->label()) ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="form-group m-none">
                                <label for="reclassify-reason" class="text-sm text-bold"><?= _e('tickets.reclassify.field_reason_label') ?> *</label>
                                <textarea id="reclassify-reason"
                                          name="reason"
                                          rows="2"
                                          class="form-control"
                                          required
                                          minlength="10"
                                          placeholder="<?= $reclassTargetType === TicketType::INCIDENT
                                              ? _e('tickets.reclassify.field_reason_ph_to_incident')
                                              : _e('tickets.reclassify.field_reason_ph_to_request') ?>"></textarea>
                            </div>

                            <div class="ticket-reclassify-options">
                                <label class="ticket-reclassify-checkbox text-sm">
                                    <input type="checkbox" name="add_public_comment" value="1" checked>
                                    <span><?= _e('tickets.reclassify.field_add_public_comment') ?></span>
                                </label>
                                <label class="ticket-reclassify-checkbox text-sm">
                                    <input type="checkbox" name="notify_requester" value="1" checked>
                                    <span><?= _e('tickets.reclassify.field_notify_requester') ?></span>
                                </label>
                            </div>

                            <div class="ticket-drawer-actions">
                                <button type="button" class="btn btn-outline btn-sm" data-close-ticket-drawer="true"><?= _e('tickets.common.cancel') ?></button>
                                <button type="submit"
                                        class="btn btn-primary btn-sm"
                                        data-confirm="<?= $reclassTargetType === TicketType::INCIDENT
                                            ? _e('tickets.reclassify.confirm_to_incident')
                                            : _e('tickets.reclassify.confirm_to_request') ?>"
                                        data-confirm-title="<?= _e('tickets.reclassify.confirm_title') ?>"
                                        data-confirm-type="warning"
                                        data-confirm-btn="<?= _e('tickets.reclassify.submit_btn') ?>">
                                    <?= svg_icon('refresh-cw', ['class' => 'icon']) ?> <?= _e('tickets.reclassify.submit_btn') ?>
                                </button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if ($canCollaborate): ?>
                    <div id="drawer-panel-collaborate" class="ticket-drawer-panel ticket-drawer-panel-right ticket-drawer-panel-wide" style="display:none;">
                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/collaborations" id="form-sticky-collaborate" class="form-stack" data-collab-form="true">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                            <div class="flex-between mb-sm" style="align-items:center;">
                                <h4 class="ticket-drawer-title">
                                    <?= svg_icon('users') ?> <?= _e('tickets.show.drawer_collab_heading') ?>
                                </h4>
                                <button type="button" class="btn btn-outline btn-sm" id="btn-close-collaborate-drawer" data-close-ticket-drawer="true" title="<?= _e('tickets.common.close') ?>">&times; <?= _e('tickets.common.close') ?></button>
                            </div>

                            <div class="ticket-drawer-transfer-grid">
                                <div class="form-group m-none">
                                    <label for="collab-target-type" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_collab_type_label') ?></label>
                                    <select id="collab-target-type" name="target_type" class="form-control" data-collab-target-type="true" required>
                                        <?php foreach (TicketCollaborationTargetType::cases() as $tType): ?>
                                            <option value="<?= e($tType->value) ?>"><?= e($tType->label()) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group" style="margin:0;" data-collab-target-group="user">
                                    <label for="collab-target-user" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_collab_user_label') ?></label>
                                    <select id="collab-target-user" name="target_user_id" class="form-control" data-searchable="true">
                                        <option value=""><?= _e('tickets.common.select_placeholder') ?></option>
                                        <?php foreach ($allActiveUsers as $uItem): ?>
                                            <?php if (!isset($blockedRequesterIds[$uItem->id])): ?>
                                                <option value="<?= e($uItem->id) ?>">
                                                    <?= e($uItem->fullName()) ?><?= $uItem->department ? ' (' . e($uItem->department) . ')' : '' ?>
                                                </option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group" style="margin:0;display:none;" data-collab-target-group="custom_group">
                                    <label for="collab-target-group" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_collab_group_label') ?></label>
                                    <select id="collab-target-group" name="target_custom_group_id" class="form-control" data-searchable="true">
                                        <option value=""><?= _e('tickets.common.select_placeholder') ?></option>
                                        <?php foreach ($activeCustomGroups as $cgItem): ?>
                                            <option value="<?= e($cgItem->id) ?>"><?= e($cgItem->name) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group" style="margin:0;display:none;" data-collab-target-group="ldap_group">
                                    <label for="collab-target-ldap" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_collab_ldap_label') ?></label>
                                    <input type="text" id="collab-target-ldap" name="target_ldap_group_name" class="form-control" list="collab-ldap-groups-list" placeholder="<?= _e('tickets.show.drawer_collab_ldap_ph') ?>">
                                    <datalist id="collab-ldap-groups-list">
                                        <?php foreach ($ldapGroupNames as $lgName): ?>
                                            <option value="<?= e($lgName) ?>"></option>
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>

                                <div class="form-group" style="margin:0;display:none;" data-collab-target-group="irm_position">
                                    <label for="collab-target-position" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_collab_position_label') ?></label>
                                    <select id="collab-target-position" name="target_position_id" class="form-control" data-searchable="true">
                                        <option value=""><?= _e('tickets.common.select_placeholder') ?></option>
                                        <?php foreach ($activeOrgPositions as $posItem): ?>
                                            <option value="<?= e($posItem->id) ?>"><?= e($posItem->name) ?><?= $posItem->code ? ' (' . e($posItem->code) . ')' : '' ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group" style="margin:0;display:none;" data-collab-target-group="service_center">
                                    <label for="collab-target-center" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_collab_center_label') ?></label>
                                    <select id="collab-target-center" name="target_service_center_id" class="form-control" data-searchable="true">
                                        <option value=""><?= _e('tickets.common.select_placeholder') ?></option>
                                        <?php foreach ($serviceCenters as $scItem): ?>
                                            <?php if ($scItem->id !== $ticket->serviceCenterId): ?>
                                                <option value="<?= e($scItem->id) ?>">
                                                    <?= e($scItem->name) ?> (<?= e($scItem->codePrefix) ?>)<?= $scItem->isConfidential ? _e('tickets.common.confidential_suffix') : '' ?>
                                                </option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="form-group" style="margin:0.75rem 0 0;">
                                <label for="collab-request-note" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_collab_note_label') ?></label>
                                <textarea id="collab-request-note" name="request_note" rows="2" class="form-control" required minlength="3" placeholder="<?= _e('tickets.show.drawer_collab_note_ph') ?>"></textarea>
                            </div>

                            <?php if ($isConfidentialCenter): ?>
                                <div class="ticket-drawer-confidential-box">
                                    <div class="ticket-drawer-confidential-head">
                                        <?= svg_icon('lock', ['class' => 'icon text-warning']) ?>
                                        <strong><?= _e('tickets.show.confidential_warning_title') ?></strong>
                                    </div>
                                    <p class="ticket-drawer-confidential-desc"><?= _e('tickets.show.confidential_collab_warning_desc') ?></p>
                                    <label class="ticket-drawer-confidential-check">
                                        <input type="checkbox" name="confidential_acknowledged" value="1" required>
                                        <span><?= _e('tickets.show.confidential_ack_checkbox') ?></span>
                                    </label>
                                </div>
                            <?php endif; ?>

                            <div class="ticket-drawer-actions" style="margin-top:0.75rem;">
                                <button type="button" class="btn btn-outline btn-sm" data-close-ticket-drawer="true"><?= _e('tickets.common.cancel') ?></button>
                                <button type="submit" class="btn btn-primary btn-sm"><?= _e('tickets.show.drawer_collab_submit') ?></button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if ($canRequestApproval): ?>
                    <div id="drawer-panel-approval" class="ticket-drawer-panel ticket-drawer-panel-right ticket-drawer-panel-wide" style="display:none;">
                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/approvals/request" id="form-sticky-approval" class="form-stack" data-adhoc-approval-form="true">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                            <div class="flex-between mb-sm" style="align-items:center;">
                                <h4 class="ticket-drawer-title">
                                    <?= svg_icon('shield') ?> <?= _e('tickets.show.drawer_approval_heading') ?>
                                </h4>
                                <button type="button" class="btn btn-outline btn-sm" id="btn-close-approval-drawer" data-close-ticket-drawer="true" title="<?= _e('tickets.common.close') ?>">&times; <?= _e('tickets.common.close') ?></button>
                            </div>

                            <div class="ticket-drawer-transfer-grid">
                                <div class="form-group m-none">
                                    <label for="adhoc-approval-title" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_approval_title_label') ?></label>
                                    <input type="text" id="adhoc-approval-title" name="title" class="form-control" required maxlength="200" placeholder="<?= _e('tickets.show.drawer_approval_title_ph') ?>">
                                </div>

                                <div class="form-group m-none">
                                    <label for="adhoc-approval-source" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_approval_source_label') ?></label>
                                    <select id="adhoc-approval-source" name="approver_source" class="form-control" data-approval-source-select="true" required>
                                        <option value="user"><?= e(WorkflowApproverSource::USER->label()) ?></option>
                                        <option value="irm_supervisor"><?= e(WorkflowApproverSource::IRM_SUPERVISOR->label()) ?></option>
                                        <option value="irm_position"><?= e(WorkflowApproverSource::IRM_POSITION->label()) ?></option>
                                        <option value="custom_group"><?= e(WorkflowApproverSource::CUSTOM_GROUP->label()) ?></option>
                                        <option value="ldap_group"><?= e(WorkflowApproverSource::LDAP_GROUP->label()) ?></option>
                                        <option value="service_center_lead"><?= e(WorkflowApproverSource::SERVICE_CENTER_LEAD->label()) ?></option>
                                    </select>
                                </div>
                            </div>

                            <div class="ticket-drawer-transfer-grid" style="margin-top:0.65rem;" data-approval-source-group="user">
                                <div class="form-group m-none">
                                    <label for="adhoc-approver-user" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_approval_user_label') ?></label>
                                    <select id="adhoc-approver-user" name="approver_user_id" class="form-control" data-searchable="true">
                                        <option value=""><?= _e('tickets.common.select_placeholder') ?></option>
                                        <?php foreach ($allActiveUsers as $uItem): ?>
                                            <?php if (!isset($blockedRequesterIds[$uItem->id]) && $uItem->id !== $currentUserId): ?>
                                                <option value="<?= e($uItem->id) ?>">
                                                    <?= e($uItem->fullName()) ?><?= $uItem->department ? ' (' . e($uItem->department) . ')' : '' ?>
                                                </option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group m-none">
                                    <label for="adhoc-deputy-user" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_approval_deputy_label') ?></label>
                                    <select id="adhoc-deputy-user" name="deputy_user_id" class="form-control" data-searchable="true">
                                        <option value=""><?= _e('tickets.show.drawer_approval_deputy_none') ?></option>
                                        <?php foreach ($allActiveUsers as $uItem): ?>
                                            <?php if (!isset($blockedRequesterIds[$uItem->id]) && $uItem->id !== $currentUserId): ?>
                                                <option value="<?= e($uItem->id) ?>"><?= e($uItem->fullName()) ?></option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div style="margin-top:0.65rem;display:none;" data-approval-source-group="irm_supervisor">
                                <?php if ($requesterSupervisorPreview !== null): ?>
                                    <div class="ticket-supervisor-preview is-resolved">
                                        <?= svg_icon('check-circle', ['class' => 'icon text-success']) ?>
                                        <div>
                                            <strong><?= _e('tickets.show.drawer_approval_supervisor_found') ?></strong>
                                            <span>
                                                <?= e($requesterSupervisorPreview['user_name'] ?? __('tickets.show.drawer_approval_supervisor_vacant')) ?>
                                                &ndash; <?= e($requesterSupervisorPreview['position_name']) ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="ticket-supervisor-preview is-missing">
                                        <?= svg_icon('warning', ['class' => 'icon text-warning']) ?>
                                        <span><?= _e('tickets.show.drawer_approval_supervisor_missing') ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="ticket-drawer-transfer-grid" style="margin-top:0.65rem;display:none;" data-approval-source-group="irm_position">
                                <div class="form-group m-none">
                                    <label for="adhoc-approval-position" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_approval_position_label') ?></label>
                                    <select id="adhoc-approval-position" name="position_id" class="form-control" data-searchable="true">
                                        <option value=""><?= _e('tickets.common.select_placeholder') ?></option>
                                        <?php foreach ($activeOrgPositions as $posItem): ?>
                                            <option value="<?= e($posItem->id) ?>"><?= e($posItem->name) ?><?= $posItem->code ? ' (' . e($posItem->code) . ')' : '' ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="ticket-drawer-transfer-grid" style="margin-top:0.65rem;display:none;" data-approval-source-group="custom_group">
                                <div class="form-group m-none">
                                    <label for="adhoc-approval-group" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_approval_group_label') ?></label>
                                    <select id="adhoc-approval-group" name="custom_group_id" class="form-control" data-searchable="true">
                                        <option value=""><?= _e('tickets.common.select_placeholder') ?></option>
                                        <?php foreach ($activeCustomGroups as $cgItem): ?>
                                            <option value="<?= e($cgItem->id) ?>"><?= e($cgItem->name) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="ticket-drawer-transfer-grid" style="margin-top:0.65rem;display:none;" data-approval-source-group="ldap_group">
                                <div class="form-group m-none">
                                    <label for="adhoc-approval-ldap" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_approval_ldap_label') ?></label>
                                    <input type="text" id="adhoc-approval-ldap" name="ldap_group_name" class="form-control" list="approval-ldap-groups-list" placeholder="<?= _e('tickets.show.drawer_collab_ldap_ph') ?>">
                                    <datalist id="approval-ldap-groups-list">
                                        <?php foreach ($ldapGroupNames as $lgName): ?>
                                            <option value="<?= e($lgName) ?>"></option>
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                            </div>

                            <div class="form-group" style="margin:0.65rem 0 0;display:none;max-width:260px;" data-approval-quorum-group="true">
                                <label for="adhoc-approval-quorum" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_approval_quorum_label') ?></label>
                                <input type="number" id="adhoc-approval-quorum" name="required_approvals_count" class="form-control" min="1" max="10" value="1">
                                <small class="text-muted" style="font-size:0.75rem;"><?= _e('tickets.show.drawer_approval_quorum_help') ?></small>
                            </div>

                            <div class="form-group" style="margin:0.65rem 0 0;">
                                <label for="adhoc-approval-reason" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_approval_reason_label') ?></label>
                                <textarea id="adhoc-approval-reason" name="request_reason" rows="2" class="form-control" required minlength="3" placeholder="<?= _e('tickets.show.drawer_approval_reason_ph') ?>"></textarea>
                            </div>

                            <?php if ($isConfidentialCenter): ?>
                                <div class="ticket-drawer-confidential-box">
                                    <div class="ticket-drawer-confidential-head">
                                        <?= svg_icon('lock', ['class' => 'icon text-warning']) ?>
                                        <strong><?= _e('tickets.show.confidential_warning_title') ?></strong>
                                    </div>
                                    <p class="ticket-drawer-confidential-desc"><?= _e('tickets.show.confidential_approval_warning_desc') ?></p>
                                    <label class="ticket-drawer-confidential-check">
                                        <input type="checkbox" name="confidential_acknowledged" value="1" required>
                                        <span><?= _e('tickets.show.confidential_ack_checkbox') ?></span>
                                    </label>
                                </div>
                            <?php endif; ?>

                            <div class="ticket-drawer-actions" style="margin-top:0.75rem;">
                                <button type="button" class="btn btn-outline btn-sm" data-close-ticket-drawer="true"><?= _e('tickets.common.cancel') ?></button>
                                <button type="submit" class="btn btn-primary btn-sm"><?= _e('tickets.show.drawer_approval_submit') ?></button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if ($canExecuteMacro): ?>
                    <div id="drawer-panel-macro" class="ticket-drawer-panel ticket-drawer-panel-right ticket-drawer-panel-compact" style="display:none;">
                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/apply-macro" id="form-sticky-macro" class="form-stack" data-confirm="<?= _e('tickets.show.sticky_macro_confirm') ?>" data-confirm-title="<?= _e('tickets.show.sticky_macro_confirm_title') ?>" data-confirm-type="primary" data-confirm-btn="<?= _e('tickets.show.sticky_macro_confirm_btn') ?>">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                            <div class="flex-between mb-sm" style="align-items:center;">
                                <h4 class="ticket-drawer-title">
                                    <?= svg_icon('zap') ?> <?= _e('tickets.show.drawer_macro_heading') ?>
                                </h4>
                                <button type="button" class="btn btn-outline btn-sm" id="btn-close-macro-drawer" data-close-ticket-drawer="true" title="<?= _e('tickets.common.close') ?>">&times; <?= _e('tickets.common.close') ?></button>
                            </div>

                            <div class="ticket-drawer-inline-form">
                                <div class="form-group" style="margin:0;flex:1;max-width:460px;">
                                    <label for="sticky-macro-select" style="font-weight:600;font-size:0.85rem;"><?= _e('tickets.show.drawer_macro_label') ?></label>
                                    <select name="macro_id" id="sticky-macro-select" class="form-control" data-searchable="true" required>
                                        <option value=""><?= _e('tickets.show.sticky_macro_select') ?></option>
                                        <?php foreach ($availableMacros as $macroItem): ?>
                                            <option value="<?= e($macroItem->id) ?>" title="<?= e($macroItem->description ?? '') ?>">
                                                <?= _e('tickets.show.sticky_macro_steps', ['name' => $macroItem->name, 'count' => count($macroItem->actions)]) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="ticket-drawer-actions">
                                    <button type="button" class="btn btn-outline btn-sm" data-close-ticket-drawer="true"><?= _e('tickets.common.cancel') ?></button>
                                    <button type="submit" class="btn btn-primary btn-sm">
                                        <?= _e('tickets.show.sticky_macro_btn') ?>
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Schlanke 1-Zeilen-Aktionsleiste (F-078): Status-Primärfokus links, kompakte Drawer-Aktionen rechts -->
            <div class="ticket-sticky-footer">
                <div class="ticket-sticky-bar">
                    <?php if ($canChangeStatus): ?>
                        <?php
                        $isRequesterResolvedView = !$hasStaffCenterAccess
                            && $isAnyRequester
                            && $ticket->status === TicketStatus::RESOLVED;
                        ?>
                        <?php if ($isRequesterResolvedView): ?>
                            <div class="ticket-sticky-bar-primary action-group">
                                <span class="ticket-sticky-label"><?= svg_icon('check-circle') ?> <?= _e('tickets.show.requester_resolved_prompt') ?></span>
                                <form method="post" action="/tickets/<?= e($ticket->id) ?>/status" class="inline-form">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="version" value="<?= e($ticket->version) ?>">
                                    <input type="hidden" name="status" value="closed">
                                    <button type="submit" class="btn btn-primary btn-sm">
                                        <?= svg_icon('check') ?> <?= _e('tickets.show.requester_btn_confirm_close') ?>
                                    </button>
                                </form>
                                <form method="post" action="/tickets/<?= e($ticket->id) ?>/status" id="form-sticky-status" class="inline-form">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="version" value="<?= e($ticket->version) ?>">
                                    <input type="hidden" name="status" value="in_progress">
                                    <button type="button" id="btn-toggle-status-details" class="btn btn-outline btn-sm ticket-drawer-toggle" aria-expanded="false">
                                        <?= svg_icon('rotate-ccw') ?> <?= _e('tickets.show.requester_btn_reopen') ?>
                                    </button>
                                </form>
                            </div>
                        <?php else: ?>
                        <form method="post" action="/tickets/<?= e($ticket->id) ?>/status" id="form-sticky-status" class="ticket-sticky-bar-primary" data-collision-watch="true">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="version" value="<?= e($ticket->version) ?>">

                            <div class="ticket-sticky-label">
                                <?= svg_icon('rotate-ccw') ?> <?= _e('tickets.show.sticky_status_label') ?>
                            </div>

                            <select id="next-status" name="status" class="form-control form-control-sm ticket-sticky-status-select" required>
                                <?php foreach ($allowedNextStatuses as $nextStatus): ?>
                                    <option value="<?= e($nextStatus->value) ?>"
                                            data-requires-resolution="<?= $nextStatus->requiresResolutionSummary() ? '1' : '0' ?>"
                                            data-requires-comment="<?= $nextStatus->pausesSla() || ($ticket->status === TicketStatus::RESOLVED && $nextStatus === TicketStatus::IN_PROGRESS) ? '1' : '0' ?>"
                                            data-pauses-sla="<?= $nextStatus->pausesSla() ? '1' : '0' ?>">
                                        <?= e($nextStatus->label()) ?>
                                        <?= $nextStatus->pausesSla() ? _e('tickets.show.sticky_status_paused_suffix') : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <button type="button" id="btn-toggle-status-details" class="btn btn-outline btn-sm ticket-drawer-toggle" aria-expanded="false" title="<?= _e('tickets.show.sticky_details_title') ?>">
                                <?= svg_icon('edit') ?> <?= _e('tickets.show.sticky_details_btn') ?> <span class="ticket-drawer-chevron"><?= svg_icon('chevron-down') ?></span>
                            </button>

                            <button type="submit" class="btn btn-primary btn-sm">
                                <?= _e('tickets.show.sticky_status_submit') ?>
                            </button>
                        </form>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($canAssign || $canTransferSc || $canExecuteMacro || $canCollaborate || $canRequestApproval || $canManageFollowUp): ?>
                        <div class="ticket-sticky-bar-secondary">
                            <?php if ($canManageFollowUp): ?>
                                <button type="button" id="btn-toggle-follow-up-drawer" class="btn btn-outline btn-sm ticket-drawer-toggle" aria-expanded="false" title="<?= _e('tickets.follow_up.sticky_btn_title') ?>">
                                    <?= svg_icon($activeFollowUp !== null && $activeFollowUp->isDue() ? 'clock' : 'calendar') ?>
                                    <span><?= _e('tickets.follow_up.sticky_btn') ?></span>
                                    <?php if ($activeFollowUp !== null): ?>
                                        <span class="badge <?= e($activeFollowUp->status->badgeClass()) ?>">
                                            <?= $activeFollowUp->isDue() ? _e('tickets.follow_up.badge_due') : e(format_date($activeFollowUp->dueAt)) ?>
                                        </span>
                                    <?php endif; ?>
                                    <span class="ticket-drawer-chevron"><?= svg_icon('chevron-down') ?></span>
                                </button>
                            <?php endif; ?>

                            <?php if ($canAssign && $ticket->assignedAgentId !== $currentUserId && $currentUserId > 0): ?>
                                <button type="button" id="btn-assign-to-me" class="btn btn-outline btn-sm" title="<?= _e('tickets.show.sticky_assign_me_title') ?>" data-user-id="<?= e($currentUserId) ?>">
                                    <?= svg_icon('check') ?> <?= _e('tickets.show.sticky_assign_me_btn') ?>
                                </button>
                            <?php endif; ?>

                            <?php if ($canAssign): ?>
                                <button type="button" id="btn-toggle-assign-drawer" class="btn btn-outline btn-sm ticket-drawer-toggle" aria-expanded="false" title="<?= _e('tickets.show.sticky_assign_toggle_title') ?> (<?= e($ticket->assignedAgentName ?? __('tickets.common.unassigned')) ?>)">
                                    <?= svg_icon('user') ?> <?= _e('tickets.show.sticky_assign_btn') ?> <span class="ticket-drawer-chevron"><?= svg_icon('chevron-down') ?></span>
                                </button>
                            <?php endif; ?>

                            <?php if ($canCollaborate): ?>
                                <button type="button" id="btn-toggle-collaborate-drawer" class="btn btn-outline btn-sm ticket-drawer-toggle" aria-expanded="false" title="<?= _e('tickets.show.sticky_collab_title') ?>">
                                    <?= svg_icon('users') ?> <?= _e('tickets.show.sticky_collab_btn') ?> <span class="ticket-drawer-chevron"><?= svg_icon('chevron-down') ?></span>
                                </button>
                            <?php endif; ?>

                            <?php if ($canRequestApproval): ?>
                                <button type="button" id="btn-toggle-approval-drawer" class="btn btn-outline btn-sm ticket-drawer-toggle" aria-expanded="false" title="<?= _e('tickets.show.sticky_approval_title') ?>">
                                    <?= svg_icon('shield') ?> <?= _e('tickets.show.sticky_approval_btn') ?> <span class="ticket-drawer-chevron"><?= svg_icon('chevron-down') ?></span>
                                </button>
                            <?php endif; ?>

                            <?php if ($canTransferSc): ?>
                                <button type="button" id="btn-toggle-transfer-sc" class="btn btn-outline btn-sm ticket-drawer-toggle" aria-expanded="false" title="<?= _e('tickets.show.sticky_transfer_title') ?>">
                                    <?= svg_icon('corner-up-right') ?> <?= _e('tickets.show.sticky_transfer_btn') ?> <span class="ticket-drawer-chevron"><?= svg_icon('chevron-down') ?></span>
                                </button>
                            <?php endif; ?>

                            <?php if ($canExecuteMacro): ?>
                                <button type="button" id="btn-toggle-macro-drawer" class="btn btn-outline btn-sm ticket-drawer-toggle" aria-expanded="false" title="<?= _e('tickets.show.sticky_macro_title') ?>">
                                    <?= svg_icon('zap') ?> <?= _e('tickets.show.sticky_macro_toggle_btn') ?> <span class="ticket-drawer-chevron"><?= svg_icon('chevron-down') ?></span>
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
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
            <input type="hidden" name="ai_assisted" value="1">

            <p class="form-hint mb-md">
                <strong><?= _e('tickets.show.ai_kb_modal_notice_prefix') ?></strong> <?= _e('tickets.show.ai_kb_modal_notice_before') ?> <strong><?= _e('tickets.show.ai_kb_modal_notice_bold') ?></strong> <?= _e('tickets.show.ai_kb_modal_notice_after') ?>
            </p>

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
