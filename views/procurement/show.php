<?php
declare(strict_types=1);
/**
 * @var \App\Models\AppProcurementRequest $procurement
 * @var \App\Models\AppProcurementRequest|null $predecessorProc
 * @var array<string, mixed>|null $rejectionDetails
 * @var list<\App\Models\AppProcurementRequest> $successors
 * @var bool $canRestart
 * @var list<\App\Models\AppProcurementGateInstance> $gates
 * @var array<int, \App\DTOs\Procurement\ProcurementGateSlaMetricsDto> $gateSlaMetrics
 * @var list<\App\Models\AppProcurementGateInstance> $myActiveGates
 * @var list<\App\Models\AppProcurementComment> $comments
 * @var list<\App\Models\AppProcurementAttachment> $attachments
 * @var list<\App\Models\AppProcurementGateVote> $votes
 * @var list<\App\Models\AppProcurementClarification> $clarifications
 * @var list<\App\Models\AppProcurementEmail> $emails
 * @var array<int, list<\App\Models\AppProcurementAttachment>> $emailAttachmentsMap
 * @var list<\App\Models\AppProcurementSlaPause> $openVendorPauses
 * @var ?string $requesterEmail
 * @var array{email: string, name: ?string, accountId: ?int, signatureText: ?string, serviceCenterName: string} $senderContext
 * @var bool $canSendEmail
 * @var array<int, list<\App\Models\AppProcurementTestCase>> $testCasesByGate
 * @var array<int, bool> $testGateMap
 * @var array<int, \App\DTOs\Procurement\ProcurementTestSummaryDto> $testSummariesByGate
 * @var list<\App\Enums\ProcurementDocumentCategory> $documentCategories
 * @var list<\App\Enums\CiType> $ciTypes
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\OrgPosition> $positions
 * @var list<\App\Models\Role> $roles
 * @var list<\App\Models\User> $users
 * @var bool $canDecideGates
 * @var bool $canVote
 * @var bool $canReopen
 * @var bool $canAssignAnyGate
 * @var bool $canAdhoc
 * @var bool $canClarify
 * @var bool $canTransition
 * @var bool $canExportPdf
 * @var bool $aiAvailable
 */

$votes = $votes ?? [];
$clarifications = $clarifications ?? [];
$myActiveGates = $myActiveGates ?? [];
$serviceCenterMap = $serviceCenterMap ?? [];
$positionMap = $positionMap ?? [];
$roleMap = $roleMap ?? [];
$userMap = $userMap ?? [];
$serviceCenters = $serviceCenters ?? [];
$positions = $positions ?? [];
$roles = $roles ?? [];
$users = $users ?? [];
$ciTypes = $ciTypes ?? [];
$testCasesByGate = $testCasesByGate ?? [];
$testGateMap = $testGateMap ?? [];
$testSummariesByGate = $testSummariesByGate ?? [];
$gateSlaMetrics = $gateSlaMetrics ?? [];
$userServiceCenterIds = $userServiceCenterIds ?? [];
$userPositionIds = $userPositionIds ?? [];

$blueprintSnapshot = $procurement->blueprintSnapshot;
$intakeSchema = is_array($blueprintSnapshot['intake_form_schema'] ?? null) ? $blueprintSnapshot['intake_form_schema'] : [];
$govSchema    = is_array($blueprintSnapshot['governance_form_schema'] ?? null) ? $blueprintSnapshot['governance_form_schema'] : [];
$allFieldSchemas = array_merge($govSchema, $intakeSchema);

$uploadedDocCats = [];
foreach ($attachments as $att) {
    $uploadedDocCats[$att->documentCategory->value] = true;
}

$gateRequiredDocsMap = [];
foreach (($blueprintSnapshot['stages'] ?? []) as $stSnap) {
    foreach (($stSnap['gates'] ?? []) as $gSnap) {
        $gKeySnap = (string) ($gSnap['gate_key'] ?? '');
        if ($gKeySnap !== '' && !empty($gSnap['required_document_categories']) && is_array($gSnap['required_document_categories'])) {
            $gateRequiredDocsMap[$gKeySnap] = array_values(array_filter(array_map('strval', $gSnap['required_document_categories'])));
        }
    }
}

$transitionConfig = is_array($blueprintSnapshot['pdf_config']['transition_config'] ?? null)
    ? $blueprintSnapshot['pdf_config']['transition_config']
    : [];
$intakeLabels = [];
$intakeOptionsMap = [];
foreach ($allFieldSchemas as $field) {
    $k = (string) ($field['key'] ?? '');
    if ($k !== '') {
        $intakeLabels[$k] = (string) ($field['label'] ?? $k);
        $optSource = (string) ($field['options_source'] ?? 'custom');
        if ($optSource === 'irm_positions') {
            $intakeOptionsMap[$k] = $positionMap;
        } elseif ($optSource === 'roles') {
            $intakeOptionsMap[$k] = $roleMap;
        } elseif ($optSource === 'users') {
            $intakeOptionsMap[$k] = $userMap;
        } elseif (isset($field['options']) && is_array($field['options'])) {
            foreach ($field['options'] as $optKey => $opt) {
                if (is_array($opt)) {
                    $oVal = (string) ($opt['value'] ?? $optKey);
                    $oLbl = (string) ($opt['label'] ?? $oVal);
                } elseif (is_string($optKey) && !is_numeric($optKey)) {
                    $oVal = (string) $optKey;
                    $oLbl = (string) $opt;
                } else {
                    $oVal = (string) $opt;
                    $oLbl = (string) $opt;
                }
                $intakeOptionsMap[$k][$oVal] = $oLbl;
            }
        }
    }
}

$resolveAssigneeLabel = static function (\App\Models\AppProcurementGateInstance $gate) use ($roleMap, $serviceCenterMap, $positionMap, $userMap): string {
    $type = $gate->assigneeType;
    $val  = $gate->assigneeValue;

    if ($type === 'role') {
        $rName = $roleMap[$val] ?? $val;
        return __('procurement.common.role_prefix', ['name' => $rName]);
    }
    if ($type === 'service_center') {
        $scName = $serviceCenterMap[(int) $val] ?? null;
        return __('procurement.common.service_center_prefix', ['name' => $scName ?? ('#' . $val)]);
    }
    if ($type === 'service_center_lead') {
        $scName = $serviceCenterMap[(int) $val] ?? null;
        return __('procurement.common.service_center_lead_prefix', ['name' => $scName ?? ('#' . $val)]);
    }
    if ($type === 'position') {
        $posName = $positionMap[(int) $val] ?? null;
        return __('procurement.common.position_prefix', ['name' => $posName ?? ('#' . $val)]);
    }
    if ($type === 'user') {
        $uName = $userMap[(int) $val] ?? null;
        return __('procurement.common.user_prefix', ['name' => $uName ?? ('#' . $val)]);
    }
    if ($type === 'requester') {
        $uName = $userMap[(int) $val] ?? null;
        return $uName ? __('procurement.common.requester_prefix', ['name' => $uName]) : __('procurement.common.requester_label');
    }
    if ($type === 'business_owner') {
        return __('procurement.common.business_owner');
    }
    if ($type === 'functional_admin') {
        return __('procurement.common.functional_admin');
    }
    if ($type === 'technical_owner') {
        return __('procurement.common.technical_owner');
    }

    return ucfirst($type) . ': ' . $val;
};

// Gates nach Phase gruppieren
$gatesByStage = [];
$conditionsList = [];
foreach ($gates as $gate) {
    $gatesByStage[$gate->stageOrder . '|' . $gate->stageTitle][] = $gate;
    if ($gate->conditionsText !== null && trim($gate->conditionsText) !== '') {
        $conditionsList[] = [
            'gate_title' => $gate->gateTitle,
            'decided_by' => $gate->decidedByName ?? __('procurement.show.reviewer_fallback'),
            'text'       => $gate->conditionsText,
        ];
    }
}

// F-055: Aufteilung in abgeschlossene (nach oben verlagerte) und noch aktive/offene Arbeitsphasen
$completedStages = [];
$activeOrPendingStages = [];
$closedStageOrders = [];

foreach ($gatesByStage as $stageKey => $stageGates) {
    $parts = explode('|', $stageKey, 2);
    $sOrder = (int) ($parts[0] ?? 0);
    $sTitle = $parts[1] ?? $stageKey;

    $totalGates = count($stageGates);
    $satisfiedCount = 0;
    $hasRejected = false;
    $allDecided = true;

    foreach ($stageGates as $sg) {
        if ($sg->status->isSatisfied()) {
            $satisfiedCount++;
        }
        if ($sg->status === \App\Enums\ProcurementGateStatus::REJECTED) {
            $hasRejected = true;
        }
        if (!$sg->isDecided()) {
            $allDecided = false;
        }
    }

    $isCompleted = ($totalGates > 0 && ($allDecided || $hasRejected));

    if ($isCompleted) {
        $completedStages[$stageKey] = [
            'order'          => $sOrder,
            'title'          => $sTitle,
            'gates'          => $stageGates,
            'satisfiedCount' => $satisfiedCount,
            'totalCount'     => $totalGates,
            'hasRejected'    => $hasRejected,
        ];
        $closedStageOrders[] = $sOrder;
    } else {
        $activeOrPendingStages[$stageKey] = $stageGates;
    }
}

$maxClosedStageOrder = $closedStageOrders !== [] ? max($closedStageOrders) : null;

$votesByGate = [];
foreach ($votes as $v) {
    $votesByGate[$v->gateInstanceId][] = $v;
}

$pipelineStep = match ($procurement->status) {
    \App\Enums\ProcurementStatus::DRAFT => 1,
    \App\Enums\ProcurementStatus::SUBMITTED => 2,
    \App\Enums\ProcurementStatus::IN_REVIEW, \App\Enums\ProcurementStatus::CLARIFICATION_NEEDED => ($procurement->currentStageKey === 'stage_0_triage' ? 2 : 3),
    \App\Enums\ProcurementStatus::APPROVED, \App\Enums\ProcurementStatus::APPROVED_WITH_CONDITIONS => 4,
    \App\Enums\ProcurementStatus::PURCHASING, \App\Enums\ProcurementStatus::ROLLOUT, \App\Enums\ProcurementStatus::COMPLETED => 5,
    default => 0,
};
$isTerminalRejected = in_array($procurement->status, [\App\Enums\ProcurementStatus::REJECTED, \App\Enums\ProcurementStatus::CANCELLED], true);
?>

<div class="proc-workspace-split" id="procurement-dossier-root">
<div class="proc-workspace-main">

<div class="proc-dossier-top-sticky">
    <button type="button"
            class="btn btn-outline btn-sm proc-dossier-floating-toggle"
            data-dossier-toggle="1"
            aria-expanded="false"
            aria-controls="proc-dossier-sidebar"
            title="<?= _e('procurement.show.dossier_toggle_title') ?>">
        <?= svg_icon('book-open') ?> <span data-dossier-toggle-label><?= _e('procurement.show.dossier_toggle_label') ?></span>
    </button>
</div>

<div class="page-toolbar proc-top-toolbar">
    <div class="page-toolbar-left">
        <a href="/app-procurement" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> <?= _e('procurement.common.back_to_overview') ?>
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if (!empty($canAdhoc) && !$procurement->status->isTerminal()): ?>
            <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-adhoc-gate">
                <?= svg_icon('plus') ?> <?= _e('procurement.show.btn_add_adhoc_gate') ?>
            </button>
        <?php endif; ?>
        <?php if ($canExportPdf): ?>
            <a href="/app-procurement/<?= e((string) $procurement->id) ?>/pdf" class="btn btn-primary btn-sm">
                <?= svg_icon('file-text') ?> <?= _e('procurement.show.btn_export_pdf') ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Prozessfortschritt (Pipeline) -->
<div class="card mb-lg">
    <div class="card-body">
        <div class="proc-pipeline" style="padding: 0;">
            <?php
            $steps = [
                1 => __('procurement.show.pipeline_step_1'),
                2 => __('procurement.show.pipeline_step_2'),
                3 => __('procurement.show.pipeline_step_3'),
                4 => __('procurement.show.pipeline_step_4'),
                5 => __('procurement.show.pipeline_step_5'),
            ];
            foreach ($steps as $sNum => $sTitle):
                $isPassed = $pipelineStep > $sNum && !$isTerminalRejected;
                $isCurrent = $pipelineStep === $sNum && !$isTerminalRejected;
                $stepClass = $isPassed ? 'is-done' : ($isCurrent ? 'is-active' : ($isTerminalRejected && $pipelineStep === $sNum ? 'is-rejected' : ''));
            ?>
                <div class="proc-pipeline-step <?= e($stepClass) ?>">
                    <div class="text-sm" style="display: flex; align-items: center; gap: 0.35rem; font-weight: 600;">
                        <?php if ($isPassed): ?>
                            <?= svg_icon('check-circle') ?>
                        <?php elseif ($isCurrent): ?>
                            <?= svg_icon('chevron-right') ?>
                        <?php endif; ?>
                        <span><?= e($sTitle) ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($isTerminalRejected): ?>
            <div class="text-sm text-danger mt-sm" style="display: flex; align-items: center; gap: 0.35rem;">
                <?= svg_icon('alert-circle') ?>
                <strong><?= _e('procurement.show.process_ended', ['status' => $procurement->status->label()]) ?></strong>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($procurement->status === \App\Enums\ProcurementStatus::REJECTED): ?>
    <div class="proc-banner proc-banner-danger">
        <div class="flex-between flex-wrap-items gap-md">
            <div>
                <h2 class="mb-xs text-danger" style="display: flex; align-items: center; gap: 0.4rem;">
                    <?= svg_icon('x-circle') ?>
                    <span><?= _e('procurement.show.rejected_banner_title') ?></span>
                </h2>
                <p class="text-sm mb-none">
                    <?= _e('procurement.show.rejected_banner_desc') ?>
                </p>
            </div>
            <?php if (!empty($canRestart)): ?>
                <form method="post"
                      action="/app-procurement/<?= e((string) $procurement->id) ?>/restart"
                      data-confirm="<?= _e('procurement.show.restart_confirm') ?>"
                      data-confirm-title="<?= _e('procurement.show.restart_confirm_title') ?>"
                      data-confirm-type="warning"
                      data-confirm-btn="<?= _e('procurement.show.restart_confirm_btn') ?>"
                      style="margin: 0;">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <?= svg_icon('rotate-ccw') ?> <?= _e('procurement.show.btn_restart_draft') ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($successors)): ?>
    <div class="proc-banner proc-banner-info">
        <h3 class="mb-sm" style="display: flex; align-items: center; gap: 0.4rem;">
            <?= svg_icon('link') ?>
            <span><?= _e('procurement.show.successors_heading') ?></span>
        </h3>
        <div style="display: flex; flex-direction: column; gap: 0.5rem;">
            <?php foreach ($successors as $succ): ?>
                <div class="proc-subbox-surface" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.5rem;">
                    <div class="action-group">
                        <a href="/app-procurement/<?= e((string) $succ->id) ?>">
                            <code><?= e($succ->requestNumber) ?></code> – <strong><?= e($succ->title) ?></strong>
                        </a>
                        <span class="badge <?= e($succ->status->badgeClass()) ?>"><?= e($succ->status->label()) ?></span>
                    </div>
                    <small class="text-muted text-mono"><?= _e('procurement.show.timestamp_with_clock', ['datetime' => format_datetime($succ->createdAt)]) ?></small>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($procurement->replacesProcurementId !== null): ?>
    <div class="proc-banner proc-banner-info">
        <div style="display: flex; align-items: flex-start; gap: 0.6rem;">
            <?= svg_icon('info') ?>
            <div style="flex: 1;">
                <strong><?= _e('procurement.show.predecessor_prefix') ?></strong> <?= _e('procurement.show.predecessor_body') ?>
                <a href="/app-procurement/<?= e((string) $procurement->replacesProcurementId) ?>">
                    <code><?= e($procurement->replacesRequestNumber ?? ('#' . $procurement->replacesProcurementId)) ?></code>
                    <?php if (!empty($predecessorProc)): ?>
                        (<?= e($predecessorProc->applicationName) ?>)
                    <?php endif; ?>
                </a>.
                <?php if (!empty($rejectionDetails)): ?>
                    <div class="proc-banner proc-banner-danger mt-sm mb-none">
                        <div class="text-sm">
                            <strong><?= _e('procurement.show.predecessor_rejection_heading', ['gate' => (string) ($rejectionDetails['gate_title'] ?? '')]) ?></strong>
                        </div>
                        <div class="text-sm mt-xs" style="white-space: pre-wrap;"><?= e((string) ($rejectionDetails['decision_comment'] ?? __('procurement.common.no_reason_provided'))) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($procurement->status === \App\Enums\ProcurementStatus::DRAFT): ?>
    <div class="proc-banner proc-banner-info">
        <div class="flex-between flex-wrap-items gap-md">
            <div>
                <h2 class="mb-xs" style="display: flex; align-items: center; gap: 0.4rem;">
                    <?= svg_icon('edit') ?>
                    <span><?= _e('procurement.show.draft_banner_title') ?></span>
                </h2>
                <p class="text-sm text-muted mb-none">
                    <?= _e('procurement.show.draft_banner_desc') ?>
                </p>
            </div>
            <?php
            $canEditOrSubmitDraft = !is_revisor() && (
                $procurement->requesterUserId === ($currentUserId ?? 0)
                || ($roleSlug ?? '') === 'admin'
                || !empty($canManage)
            );
            ?>
            <div class="action-group">
                <?php if ($canEditOrSubmitDraft && \App\Core\Session::hasPermission('procurement.create')): ?>
                    <a href="/app-procurement/<?= e((string) $procurement->id) ?>/edit" class="btn btn-outline btn-sm">
                        <?= svg_icon('edit') ?> <?= _e('procurement.show.btn_edit_draft') ?>
                    </a>
                <?php endif; ?>
                <?php if ($canEditOrSubmitDraft): ?>
                    <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/submit" style="margin: 0;">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <?= svg_icon('send') ?> <?= _e('procurement.show.btn_submit_binding') ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php
$openClarificationsCount = 0;
foreach ($clarifications as $clarCheck) {
    if (!$clarCheck->isAnswered()) {
        $openClarificationsCount++;
    }
}
?>
<?php if ($procurement->isSlaPaused()): ?>
    <div class="alert alert-warning mb-lg flex-between" role="status">
        <div class="action-group">
            <?= svg_icon('clock') ?>
            <div>
                <strong><?= _e('procurement.show.sla_paused_prefix') ?></strong> <?= _e('procurement.show.sla_paused_desc') ?>
            </div>
        </div>
        <?php if ($openClarificationsCount > 0): ?>
            <a href="#proc-clarifications-section" class="btn btn-secondary btn-sm">
                <?= svg_icon('message-square') ?> <?= _e('procurement.show.btn_jump_open_clarification', ['count' => $openClarificationsCount]) ?>
            </a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Fachprüfer-Cockpit (Mein Prüf-Fokus) – F-055: Prioritär ganz oben platziert -->
<?php if ($myActiveGates !== []): ?>
    <div class="card mb-lg" style="border-left: 4px solid var(--primary);">
        <div class="card-header">
            <h2 class="mb-none" style="display: flex; align-items: center; gap: 0.4rem;">
                <?= svg_icon('zap') ?>
                <span><?= _e('procurement.show.cockpit_title') ?></span>
            </h2>
            <span class="badge badge-info"><?= _e('procurement.show.cockpit_open_tasks', ['count' => count($myActiveGates)]) ?></span>
        </div>
        <div class="card-body">
            <div style="display: flex; flex-direction: column; gap: 0.65rem;">
                <?php foreach ($myActiveGates as $mGate): ?>
                    <div class="proc-subbox" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem;">
                        <div>
                            <strong><?= e($mGate->gateTitle) ?></strong>
                            <div class="text-sm text-muted">
                                <span><?= e($mGate->stageTitle) ?></span>
                                <?php if ($mGate->slaTargetMinutes): ?>
                                    · <?= _e('procurement.show.cockpit_sla_target_hours', ['hours' => (int) round($mGate->slaTargetMinutes / 60)]) ?>
                                <?php endif; ?>
                                <?php if ($mGate->requiredApprovalsCount > 1): ?>
                                    · <?= _e('procurement.show.cockpit_quorum', ['received' => $mGate->approvalsReceivedCount, 'required' => $mGate->requiredApprovalsCount]) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <a href="#gate-card-<?= e((string) $mGate->id) ?>" class="btn btn-primary btn-sm">
                            <?= _e('procurement.show.cockpit_btn_review') ?> <?= svg_icon('arrow-down') ?>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Dossier-Kopfbereich -->
<div class="card mb-lg">
    <div class="card-header">
        <div>
            <div class="action-group mb-xs">
                <code><?= e($procurement->requestNumber) ?></code>
                <span class="badge <?= e($procurement->status->badgeClass()) ?>">
                    <?= e($procurement->status->label()) ?>
                </span>
            </div>
            <h2 class="mb-none">
                <?= e($procurement->applicationName) ?>
                <?php if ($procurement->targetVersion): ?>
                    <span class="text-muted">(<?= e($procurement->targetVersion) ?>)</span>
                <?php endif; ?>
                – <span class="text-muted"><?= e($procurement->vendorName) ?></span>
            </h2>
        </div>
    </div>
    <div class="card-body">
        <div class="proc-meta-grid">
            <div>
                <span class="proc-meta-label"><?= _e('procurement.show.meta_requester') ?></span>
                <span class="proc-meta-val"><?= e($procurement->requesterName ?? __('procurement.common.user_fallback', ['id' => $procurement->requesterUserId])) ?></span>
            </div>
            <div>
                <span class="proc-meta-label"><?= _e('procurement.common.business_owner') ?></span>
                <span class="proc-meta-val">
                    <?php
                    if ($procurement->businessOwnerType === 'position' && isset($positionMap[(int) $procurement->businessOwnerValue])) {
                        echo _e('procurement.common.position_prefix', ['name' => $positionMap[(int) $procurement->businessOwnerValue]]);
                    } elseif ($procurement->businessOwnerType === 'role' && !empty($procurement->businessOwnerValue)) {
                        echo _e('procurement.common.role_prefix', ['name' => $roleMap[$procurement->businessOwnerValue] ?? $procurement->businessOwnerValue]);
                    } else {
                        echo e($procurement->businessOwnerName ?? __('procurement.common.unassigned'));
                    }
                    ?>
                </span>
            </div>
            <div>
                <span class="proc-meta-label"><?= _e('procurement.common.functional_admin') ?></span>
                <span class="proc-meta-val">
                    <?php
                    if ($procurement->functionalAdminType === 'position' && isset($positionMap[(int) $procurement->functionalAdminValue])) {
                        echo _e('procurement.common.position_prefix', ['name' => $positionMap[(int) $procurement->functionalAdminValue]]);
                    } elseif ($procurement->functionalAdminType === 'role' && !empty($procurement->functionalAdminValue)) {
                        echo _e('procurement.common.role_prefix', ['name' => $roleMap[$procurement->functionalAdminValue] ?? $procurement->functionalAdminValue]);
                    } else {
                        echo e($procurement->functionalAdminName ?? __('procurement.common.unassigned'));
                    }
                    ?>
                </span>
            </div>
            <div>
                <span class="proc-meta-label"><?= _e('procurement.common.technical_owner') ?></span>
                <span class="proc-meta-val">
                    <?php
                    if ($procurement->technicalOwnerType === 'position' && isset($positionMap[(int) $procurement->technicalOwnerValue])) {
                        echo _e('procurement.common.position_prefix', ['name' => $positionMap[(int) $procurement->technicalOwnerValue]]);
                    } elseif ($procurement->technicalOwnerType === 'role' && !empty($procurement->technicalOwnerValue)) {
                        echo _e('procurement.common.role_prefix', ['name' => $roleMap[$procurement->technicalOwnerValue] ?? $procurement->technicalOwnerValue]);
                    } else {
                        echo e($procurement->technicalOwnerName ?? __('procurement.common.unassigned'));
                    }
                    ?>
                </span>
            </div>
        </div>

        <?php if ($procurement->hasLinkedTransitionArtifacts()): ?>
            <div class="proc-banner proc-banner-success mt-md mb-none">
                <strong style="display: inline-flex; align-items: center; gap: 0.4rem;">
                    <?= svg_icon('check-circle') ?>
                    <span><?= _e('procurement.show.transition_done_heading') ?></span>
                </strong>
                <div class="action-group mt-sm">
                    <?php if ($procurement->linkedCmdbCiId !== null): ?>
                        <?php if (is_module_enabled('cmdb') && (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.manage'))): ?>
                            <a href="/cmdb/<?= e((string) $procurement->linkedCmdbCiId) ?>" class="badge badge-success">
                                <?= _e('procurement.show.linked_ci', ['id' => $procurement->linkedCmdbCiId]) ?>
                            </a>
                        <?php else: ?>
                            <span class="badge badge-success"><?= _e('procurement.show.linked_ci', ['id' => $procurement->linkedCmdbCiId]) ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($procurement->linkedContractId !== null): ?>
                        <?php if (is_module_enabled('contract_and_license_management') && \App\Core\Session::hasPermission('contract.view')): ?>
                            <a href="/contracts/<?= e((string) $procurement->linkedContractId) ?>" class="badge badge-success">
                                <?= _e('procurement.show.linked_contract', ['id' => $procurement->linkedContractId]) ?>
                            </a>
                        <?php else: ?>
                            <span class="badge badge-success"><?= _e('procurement.show.linked_contract', ['id' => $procurement->linkedContractId]) ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($procurement->linkedLicenseId !== null): ?>
                        <?php if (is_module_enabled('contract_and_license_management') && \App\Core\Session::hasPermission('license.view')): ?>
                            <a href="/licenses/<?= e((string) $procurement->linkedLicenseId) ?>" class="badge badge-success">
                                <?= _e('procurement.show.linked_license', ['id' => $procurement->linkedLicenseId]) ?>
                            </a>
                        <?php else: ?>
                            <span class="badge badge-success"><?= _e('procurement.show.linked_license', ['id' => $procurement->linkedLicenseId]) ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($procurement->linkedChangeTicketId !== null): ?>
                        <?php if (is_module_enabled('change_management') && \App\Core\Session::hasPermission('change.view')): ?>
                            <a href="/changes/<?= e((string) $procurement->linkedChangeTicketId) ?>" class="badge badge-info">
                                <?= _e('procurement.show.linked_change', ['id' => $procurement->linkedChangeTicketId]) ?>
                            </a>
                        <?php else: ?>
                            <span class="badge badge-info"><?= _e('procurement.show.linked_change', ['id' => $procurement->linkedChangeTicketId]) ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- F-057: Schnellzugriff auf die 3 Reiter der rechten Beschaffungsakte -->
        <div class="proc-dossier-quickbar">
            <span class="text-sm text-muted"><strong><?= _e('procurement.show.quickbar_label') ?></strong></span>
            <button type="button" class="btn btn-outline btn-sm" data-dossier-open-tab="intake">
                <?= svg_icon('file-text') ?> <?= _e('procurement.show.quickbar_intake', ['count' => count($procurement->intakeData)]) ?>
            </button>
            <button type="button" class="btn btn-outline btn-sm" data-dossier-open-tab="stages">
                <?= svg_icon('check-circle') ?> <?= _e('procurement.show.quickbar_stages', ['count' => count($completedStages)]) ?>
            </button>
            <button type="button" class="btn btn-outline btn-sm" data-dossier-open-tab="docs">
                <?= svg_icon('folder') ?> <?= _e('procurement.show.quickbar_docs', ['count' => count($attachments)]) ?>
            </button>
        </div>
    </div>
</div>

<!-- Aktive & noch offene Prüfphasen -->
<?php if ($activeOrPendingStages === [] && !$procurement->status->isTerminal()): ?>
    <div class="proc-banner proc-banner-success">
        <div style="display: flex; align-items: center; gap: 0.6rem;">
            <?= svg_icon('check-circle') ?>
            <div>
                <h3 class="mb-none"><?= _e('procurement.show.all_stages_done_title') ?></h3>
                <p class="text-sm text-muted mb-none"><?= _e('procurement.show.all_stages_done_desc') ?></p>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php foreach ($activeOrPendingStages as $stageKey => $stageGates): ?>
    <?php
    $parts = explode('|', $stageKey, 2);
    $stageTitle = $parts[1] ?? $stageKey;

    $totalStageGates = count($stageGates);
    $satisfiedGatesCount = 0;
    $stageHasActive = false;
    $stageHasRejected = false;

    foreach ($stageGates as $sg) {
        if ($sg->status->isSatisfied()) {
            $satisfiedGatesCount++;
        }
        if ($sg->isActionable()) {
            $stageHasActive = true;
        }
        if ($sg->status === \App\Enums\ProcurementGateStatus::REJECTED) {
            $stageHasRejected = true;
        }
    }

    $isStageCompleted = ($totalStageGates > 0 && $satisfiedGatesCount === $totalStageGates);
    $isStageOpen = $stageHasActive || $procurement->status->isTerminal() || (!$isStageCompleted && $stageHasRejected);

    if ($isStageCompleted) {
        $stageBorderColor = 'var(--success)';
        $stageBadgeClass = 'badge-success';
        $stageBadgeText  = __('procurement.show.stage_badge_completed', ['satisfied' => $satisfiedGatesCount, 'total' => $totalStageGates]);
    } elseif ($stageHasRejected) {
        $stageBorderColor = 'var(--danger)';
        $stageBadgeClass = 'badge-danger';
        $stageBadgeText  = __('procurement.show.stage_badge_rejected', ['satisfied' => $satisfiedGatesCount, 'total' => $totalStageGates]);
    } elseif ($stageHasActive) {
        $stageBorderColor = 'var(--primary)';
        $stageBadgeClass = 'badge-info';
        $stageBadgeText  = __('procurement.show.stage_badge_in_progress', ['satisfied' => $satisfiedGatesCount, 'total' => $totalStageGates]);
    } else {
        $stageBorderColor = 'var(--border-input)';
        $stageBadgeClass = 'badge-neutral';
        $stageBadgeText  = __('procurement.show.stage_badge_waiting', ['satisfied' => $satisfiedGatesCount, 'total' => $totalStageGates]);
    }
    ?>
    <details class="proc-accordion mb-lg" <?= $isStageOpen ? 'open' : '' ?> style="border-left: 4px solid <?= e($stageBorderColor) ?>;">
        <summary>
            <span><?= e($stageTitle) ?></span>
            <span class="badge <?= e($stageBadgeClass) ?>"><?= e($stageBadgeText) ?></span>
        </summary>
        <div class="proc-accordion-body">
            <?php foreach ($stageGates as $gate): ?>
                <?php
                $isRequesterForGate = $procurement->requesterUserId === ($currentUserId ?? 0);
                if (isset($gateAuthMap) && is_array($gateAuthMap) && array_key_exists($gate->id, $gateAuthMap)) {
                    $isAssignedToGate = (bool) $gateAuthMap[$gate->id];
                } else {
                    $isAssignedToGate = ($gate->assigneeType === 'user' && (int) $gate->assigneeValue === ($currentUserId ?? 0))
                        || ($gate->assigneeType === 'requester' && ((int) $gate->assigneeValue === ($currentUserId ?? 0) || $isRequesterForGate))
                        || ($gate->assigneeType === 'role' && $gate->assigneeValue === ($roleSlug ?? ''))
                        || ($gate->assigneeType === 'service_center' && in_array((int) $gate->assigneeValue, $userServiceCenterIds ?? [], true))
                        || ($gate->assigneeType === 'service_center_lead' && in_array((int) $gate->assigneeValue, $userLeadServiceCenterIds ?? [], true))
                        || ($gate->assigneeType === 'position' && in_array((int) $gate->assigneeValue, $userPositionIds ?? [], true));
                }
                $isOverrideForGate   = !$isAssignedToGate && !empty(($gateOverrideMap ?? [])[$gate->id]);

                $canDecideThisGate   = !is_revisor() && ($isAssignedToGate || $isOverrideForGate);
                $canVoteThisGate     = $canDecideThisGate;
                $canReassignThisGate = !is_revisor() && ($isAssignedToGate || !empty($canAssignAnyGate));

                $gateCardMod = match ($gate->status) {
                    \App\Enums\ProcurementGateStatus::APPROVED => 'is-approved',
                    \App\Enums\ProcurementGateStatus::APPROVED_WITH_CONDITIONS => 'is-conditions',
                    \App\Enums\ProcurementGateStatus::PENDING,
                    \App\Enums\ProcurementGateStatus::IN_PROGRESS,
                    \App\Enums\ProcurementGateStatus::CLARIFICATION_REQUESTED => 'is-mine',
                    \App\Enums\ProcurementGateStatus::REJECTED => 'is-rejected',
                    \App\Enums\ProcurementGateStatus::LOCKED => 'is-locked',
                    default => '',
                };
                ?>
                <div class="proc-gate-card <?= e($gateCardMod) ?>" id="gate-card-<?= e((string) $gate->id) ?>">
                    <div class="flex-between flex-wrap-items gap-md mb-sm">
                        <div>
                            <div class="action-group mb-xs">
                                <h4 class="mb-none"><?= e($gate->gateTitle) ?></h4>
                                <span class="badge <?= e($gate->status->badgeClass()) ?>">
                                    <?= e($gate->status->label()) ?>
                                </span>
                                <?php if ($gate->requiredApprovalsCount > 1): ?>
                                    <span class="badge badge-neutral" title="<?= _e('procurement.show.gate_quorum_title', ['received' => $gate->approvalsReceivedCount, 'required' => $gate->requiredApprovalsCount]) ?>">
                                        <?= _e('procurement.show.gate_quorum_badge', ['received' => $gate->approvalsReceivedCount, 'required' => $gate->requiredApprovalsCount]) ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($gate->isAdhoc): ?>
                                    <span class="badge badge-warning"><?= _e('procurement.common.adhoc_badge') ?></span>
                                <?php endif; ?>
                                <?php if ($gate->isReopened()): ?>
                                    <span class="badge badge-danger"><?= _e('procurement.show.gate_reopened_badge', ['count' => $gate->reopenedCount]) ?></span>
                                <?php endif; ?>
                                <?php
                                $gateMetrics = $gateSlaMetrics[$gate->id] ?? null;
                                if ($gateMetrics !== null && $gateMetrics->targetMinutes !== null):
                                ?>
                                    <span class="badge <?= e($gateMetrics->status->badgeClass()) ?>" title="<?= _e('procurement.show.gate_sla_title', ['elapsed' => $gateMetrics->formattedElapsed()]) ?>">
                                        <?= e($gateMetrics->status->label()) ?> (<?= e($gateMetrics->formattedElapsed()) ?>)
                                    </span>
                                <?php elseif ($gate->slaTargetMinutes): ?>
                                    <span class="badge badge-neutral"><?= _e('procurement.show.gate_sla_target_minutes', ['minutes' => $gate->slaTargetMinutes]) ?></span>
                                <?php endif; ?>
                                <?php if ($gate->isOverride): ?>
                                    <span class="badge badge-warning"><?= svg_icon('shield') ?> <?= _e('procurement.show.override_badge') ?></span>
                                <?php endif; ?>
                                <?php if ($gate->aiAssisted): ?>
                                    <span class="badge badge-info"><?= _e('procurement.show.gate_ai_assisted') ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="text-sm text-muted action-group">
                                <span><?= _e('procurement.show.gate_responsible_label') ?> <strong><?= e($resolveAssigneeLabel($gate)) ?></strong></span>
                                <?php if ($canReassignThisGate && !$gate->status->isTerminal() && !$procurement->status->isTerminal()): ?>
                                    <button type="button"
                                            class="btn btn-outline btn-sm"
                                            data-open-reassign="1"
                                            data-proc-id="<?= e((string) $procurement->id) ?>"
                                            data-gate-id="<?= e((string) $gate->id) ?>"
                                            data-gate-title="<?= e($gate->gateTitle) ?>"
                                            data-assignee-type="<?= e($gate->assigneeType) ?>"
                                            data-assignee-value="<?= e($gate->assigneeValue) ?>">
                                        <?= svg_icon('users') ?> <?= _e('procurement.show.gate_btn_reassign') ?>
                                    </button>
                                <?php endif; ?>
                            </div>
                            <?php $reqDocCatsForGate = $gateRequiredDocsMap[$gate->gateKey] ?? []; ?>
                            <?php if ($reqDocCatsForGate !== []): ?>
                                <div class="text-sm mt-xs" style="display: flex; align-items: center; gap: 0.4rem; flex-wrap: wrap;">
                                    <span class="text-muted"><strong><?= _e('procurement.show.gate_required_docs_label') ?></strong></span>
                                    <?php foreach ($reqDocCatsForGate as $reqCatKey): ?>
                                        <?php
                                        $catEnum = \App\Enums\ProcurementDocumentCategory::tryFrom($reqCatKey);
                                        $catLbl = $catEnum !== null ? $catEnum->label() : $reqCatKey;
                                        $hasUploadedCat = isset($uploadedDocCats[$reqCatKey]);
                                        ?>
                                        <span class="badge <?= $hasUploadedCat ? 'badge-success' : 'badge-danger' ?>">
                                            <?= e($catLbl) ?> (<?= $hasUploadedCat ? _e('procurement.show.gate_doc_present') : _e('procurement.show.gate_doc_missing') ?>)
                                        </span>
                                    <?php endforeach; ?>
                                    <button type="button" class="btn btn-outline btn-xs" data-dossier-open-tab="docs">
                                        <?= svg_icon('folder') ?> <?= _e('procurement.show.gate_btn_open_docs') ?>
                                    </button>
                                </div>
                            <?php endif; ?>

                            <?php if ($gateMetrics !== null && $gateMetrics->targetMinutes !== null && !$gate->status->isTerminal()): ?>
                                <?php
                                $slaBannerMod = $gateMetrics->isPaused
                                    ? 'proc-banner-info'
                                    : ($gateMetrics->ownOverdueMinutes > 0 ? 'proc-banner-danger' : ($gateMetrics->consumedPercentage >= 80 ? 'proc-banner-warning' : ''));
                                ?>
                                <div class="proc-banner <?= e($slaBannerMod) ?> mt-sm mb-none text-sm" style="padding: 0.55rem 0.85rem;">
                                    <div class="flex-between flex-wrap-items gap-md">
                                        <div>
                                            <strong><?= _e('procurement.show.gate_sla_banner_label') ?></strong>
                                            <?= _e('procurement.show.gate_sla_banner_consumed', [
                                                'elapsed' => $gateMetrics->formattedElapsed(),
                                                'days'    => (int) round($gateMetrics->targetMinutes / (8 * 60)),
                                                'pct'     => $gateMetrics->consumedPercentage,
                                            ]) ?>
                                            <?php if ($gateMetrics->isPaused): ?>
                                                · <span class="text-primary"><?= _e('procurement.show.gate_sla_banner_paused', ['reason' => $gateMetrics->pauseReason ?? __('procurement.show.gate_sla_pause_default_reason')]) ?></span>
                                            <?php elseif ($gateMetrics->ownOverdueMinutes > 0): ?>
                                                · <span class="text-danger"><?= _e('procurement.show.gate_sla_own_overdue', ['days' => $gateMetrics->ownOverdueDays()]) ?></span>
                                            <?php else: ?>
                                                · <?= e($gateMetrics->formattedRemaining()) ?>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($gateMetrics->aggregatedOtherOverdueMinutes > 0): ?>
                                            <div class="text-muted text-sm">
                                                <?= _e('procurement.show.gate_sla_other_overdue_label') ?> <strong><?= _e('procurement.show.gate_sla_overdue_plus_days', ['days' => $gateMetrics->aggregatedOtherOverdueDays()]) ?></strong>
                                                (<?= _e('procurement.show.gate_sla_total_deviation_label') ?> <strong class="text-danger"><?= _e('procurement.show.gate_sla_overdue_plus_days', ['days' => $gateMetrics->totalOverdueDays()]) ?></strong>)
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="action-group">
                            <button type="button"
                                    class="btn btn-outline btn-sm"
                                    data-dossier-open-tab="intake"
                                    title="<?= _e('procurement.show.gate_btn_open_dossier_title') ?>">
                                <?= svg_icon('book-open') ?> <?= _e('procurement.show.gate_btn_open_dossier') ?>
                            </button>
                            <?php if (!empty($aiAvailable) && $canDecideThisGate && $gate->isActionable() && !$procurement->status->isTerminal()): ?>
                                <button type="button"
                                        class="btn btn-secondary btn-sm btn-ai-gate-prefill"
                                        data-proc-id="<?= e((string) $procurement->id) ?>"
                                        data-gate-id="<?= e((string) $gate->id) ?>">
                                    <?= svg_icon('sparkles') ?> <?= _e('procurement.show.gate_btn_ai_prefill') ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php $gateVotes = $votesByGate[$gate->id] ?? []; ?>
                    <?php if ($gateVotes !== []): ?>
                        <div class="proc-subbox mt-sm mb-sm text-sm">
                            <span class="text-muted"><strong><?= _e('procurement.show.votes_heading', ['count' => count($gateVotes), 'required' => $gate->requiredApprovalsCount]) ?></strong></span>
                            <ul class="mb-none mt-xs">
                                <?php foreach ($gateVotes as $gv): ?>
                                    <li>
                                        <strong><?= e($gv->voterName ?? __('procurement.common.user_fallback', ['id' => $gv->userId])) ?></strong>
                                        <?php if ($gv->isOverride): ?><span class="badge badge-warning"><?= _e('procurement.show.override_badge') ?></span><?php elseif ($gv->onBehalfOfName): ?><span class="text-muted"><?= _e('procurement.show.vote_on_behalf', ['name' => $gv->onBehalfOfName]) ?></span><?php endif; ?>:
                                        <span class="badge <?= $gv->isApproval() ? 'badge-success' : 'badge-danger' ?>"><?= e($gv->voteStatus->label()) ?></span>
                                        <span class="text-muted text-mono">(<?= e(format_datetime($gv->createdAt)) ?>)</span>
                                        <?= $gv->decisionComment ? ' – <em>' . e($gv->decisionComment) . '</em>' : '' ?>
                                        <?= $gv->conditionsText ? ' – <strong>' . _e('procurement.show.conditions_label') . '</strong> ' . e($gv->conditionsText) : '' ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <div id="ai-gate-status-<?= e((string) $gate->id) ?>" class="text-sm text-primary mb-sm" style="display: none;"></div>

                    <?php if (!empty($testGateMap[$gate->id])): ?>
                        <?php
                        $testCases = $testCasesByGate[$gate->id] ?? [];
                        require __DIR__ . '/_test_matrix.php';
                        ?>
                    <?php endif; ?>

                    <?php if ($gate->status === \App\Enums\ProcurementGateStatus::SKIPPED_BY_CONDITION): ?>
                        <p class="text-muted text-sm mb-none">
                            <em><?= _e('procurement.show.gate_skipped_notice') ?></em>
                        </p>
                    <?php elseif ($canDecideThisGate && $gate->isActionable() && !$procurement->status->isTerminal()): ?>
                        <?php if ($isOverrideForGate): ?>
                            <div class="alert alert-warning mb-sm" role="status">
                                <?= svg_icon('shield') ?>
                                <strong><?= _e('procurement.show.override_badge') ?>:</strong>
                                <?= _e('procurement.show.override_notice') ?>
                            </div>
                        <?php endif; ?>
                        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/decide" class="mt-sm">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="ai_assisted" id="ai_assisted_<?= e((string) $gate->id) ?>" value="<?= $gate->aiAssisted ? '1' : '0' ?>">
                            <input type="hidden" name="ai_source_attachment_ids" id="ai_sources_<?= e((string) $gate->id) ?>" value="<?= e(implode(',', $gate->aiSourceAttachmentIds)) ?>">

                            <?php foreach ($gate->formSchema as $field): ?>
                                <?php
                                $fKey   = (string) ($field['key'] ?? '');
                                $fLabel = (string) ($field['label'] ?? $fKey);
                                $fType  = (string) ($field['type'] ?? 'text');
                                $fReq   = (bool) ($field['required'] ?? false);
                                $fOpts  = is_array($field['options'] ?? null) ? $field['options'] : [];
                                $curVal = (string) ($gate->formData[$fKey] ?? '');
                                ?>
                                <div class="form-group">
                                    <label for="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>">
                                        <?= e($fLabel) ?><?= $fReq ? ' *' : '' ?>
                                    </label>
                                    <?php if ($fType === 'select'): ?>
                                        <select id="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"
                                                name="gate_field_<?= e($fKey) ?>"
                                                class="form-control form-control-sm"
                                                <?= $fReq ? 'required' : '' ?>>
                                            <option value=""><?= _e('procurement.show.gate_select_evaluate') ?></option>
                                            <?php foreach ($fOpts as $optKey => $opt): ?>
                                                <?php
                                                if (is_array($opt)) {
                                                    $oVal = (string) ($opt['value'] ?? $optKey);
                                                    $oLbl = (string) ($opt['label'] ?? $oVal);
                                                } elseif (is_string($optKey) && !is_numeric($optKey)) {
                                                    $oVal = (string) $optKey;
                                                    $oLbl = (string) $opt;
                                                } else {
                                                    $oVal = (string) $opt;
                                                    $oLbl = (string) $opt;
                                                }
                                                ?>
                                                <option value="<?= e($oVal) ?>" <?= $curVal === $oVal ? 'selected' : '' ?>>
                                                    <?= e($oLbl) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php elseif ($fType === 'textarea'): ?>
                                        <textarea id="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"
                                                  name="gate_field_<?= e($fKey) ?>"
                                                  class="form-control form-control-sm"
                                                  rows="2"
                                                  <?= $fReq ? 'required' : '' ?>><?= e($curVal) ?></textarea>
                                    <?php elseif ($fType === 'date'): ?>
                                        <input type="date"
                                               id="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"
                                               name="gate_field_<?= e($fKey) ?>"
                                               class="form-control form-control-sm"
                                               value="<?= e($curVal) ?>"
                                               <?= $fReq ? 'required' : '' ?>>
                                    <?php else: ?>
                                        <input type="text"
                                               id="gf_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"
                                               name="gate_field_<?= e($fKey) ?>"
                                               class="form-control form-control-sm"
                                               value="<?= e($curVal) ?>"
                                               <?= $fReq ? 'required' : '' ?>>
                                    <?php endif; ?>
                                    <small class="text-primary form-hint" id="gquote_<?= e((string) $gate->id) ?>_<?= e($fKey) ?>"></small>
                                </div>
                            <?php endforeach; ?>

                            <div class="grid-two-col mt-sm">
                                <div class="form-group">
                                    <label for="gcond_<?= e((string) $gate->id) ?>"><?= _e('procurement.show.gate_field_conditions') ?></label>
                                    <textarea id="gcond_<?= e((string) $gate->id) ?>"
                                              name="conditions_text"
                                              class="form-control form-control-sm"
                                              rows="2"
                                              placeholder="<?= _e('procurement.show.gate_field_conditions_ph') ?>"><?= e($gate->conditionsText ?? '') ?></textarea>
                                </div>
                                <div class="form-group">
                                    <label for="gcomm_<?= e((string) $gate->id) ?>"><?= $isOverrideForGate ? _e('procurement.show.gate_field_comment_override') : _e('procurement.show.gate_field_comment') ?></label>
                                    <textarea id="gcomm_<?= e((string) $gate->id) ?>"
                                              name="decision_comment"
                                              class="form-control form-control-sm"
                                              rows="2"
                                              placeholder="<?= _e('procurement.show.gate_field_comment_ph') ?>"<?= $isOverrideForGate ? ' required' : '' ?>><?= e($gate->decisionComment ?? '') ?></textarea>
                                </div>
                            </div>

                            <div class="flex-between flex-wrap-items gap-md mt-sm pt-sm section-divider-top">
                                <?php
                                $isTestGate = !empty($testGateMap[$gate->id]);
                                $testSummary = $isTestGate ? ($testSummariesByGate[$gate->id] ?? null) : null;
                                $isTestBlocked = $testSummary !== null && !$testSummary->isReadyForApproval;
                                ?>
                                <div class="action-group">
                                    <label class="text-sm mb-none" for="gdec_<?= e((string) $gate->id) ?>"><strong><?= _e('procurement.show.gate_decision_label') ?></strong></label>
                                    <select id="gdec_<?= e((string) $gate->id) ?>"
                                            name="decision_status"
                                            class="form-control form-control-sm"
                                            style="max-width: 260px;"
                                            data-test-blocked-select="1"
                                            data-test-blocked="<?= $isTestBlocked ? '1' : '0' ?>">
                                        <option value="approved"><?= _e('procurement.show.gate_decision_approved') ?></option>
                                        <option value="approved_with_conditions"><?= _e('procurement.show.gate_decision_conditions') ?></option>
                                        <option value="rejected"><?= _e('procurement.show.gate_decision_rejected') ?></option>
                                    </select>
                                </div>
                                <button type="submit"
                                        class="btn btn-primary btn-sm"
                                        <?= $isTestBlocked ? 'disabled title="' . _e('procurement.show.gate_decision_blocked_title') . '"' : '' ?>>
                                    <?= svg_icon('check') ?> <?= _e('procurement.show.gate_btn_save_decision') ?>
                                </button>
                            </div>
                        </form>

                        <?php
                        $userHasVoted = false;
                        foreach ($gateVotes as $gv) {
                            if ($gv->userId === ($currentUserId ?? 0)) {
                                $userHasVoted = true;
                                break;
                            }
                        }
                        $isRequester = $procurement->requesterUserId === ($currentUserId ?? 0);
                        ?>
                        <?php if ($gate->requiredApprovalsCount > 1): ?>
                            <?php if ($isRequester && $gate->assigneeType !== 'requester'): ?>
                                <div class="proc-subbox mt-sm text-sm text-muted">
                                    <em><?= _e('procurement.show.self_approval_block') ?></em>
                                </div>
                            <?php elseif (!$userHasVoted && !empty($canVoteThisGate)): ?>
                                <details class="proc-accordion mt-sm">
                                    <summary>
                                        <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                                            <?= svg_icon('check-square') ?>
                                            <span><?= _e('procurement.show.quorum_vote_summary') ?></span>
                                        </span>
                                    </summary>
                                    <div class="proc-accordion-body">
                                        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/vote">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <div class="grid-two-col">
                                                <div class="form-group">
                                                    <label for="vote_sel_<?= e((string) $gate->id) ?>"><?= _e('procurement.show.quorum_field_vote') ?></label>
                                                    <select id="vote_sel_<?= e((string) $gate->id) ?>" name="vote" class="form-control form-control-sm">
                                                        <option value="approved"><?= _e('procurement.show.quorum_vote_approved') ?></option>
                                                        <option value="approved_with_conditions"><?= _e('procurement.show.quorum_vote_conditions') ?></option>
                                                        <option value="rejected"><?= _e('procurement.show.quorum_vote_rejected') ?></option>
                                                    </select>
                                                </div>
                                                <?php if (!$isOverrideForGate): ?>
                                                    <div class="form-group">
                                                        <label for="vote_behalf_<?= e((string) $gate->id) ?>"><?= _e('procurement.show.quorum_field_behalf') ?></label>
                                                        <input type="number" id="vote_behalf_<?= e((string) $gate->id) ?>" name="on_behalf_of_user_id" class="form-control form-control-sm" placeholder="<?= _e('procurement.show.quorum_field_behalf_ph') ?>">
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="form-group">
                                                <label for="vote_cond_<?= e((string) $gate->id) ?>"><?= _e('procurement.show.quorum_field_conditions') ?></label>
                                                <input type="text" id="vote_cond_<?= e((string) $gate->id) ?>" name="conditions_text" class="form-control form-control-sm" placeholder="<?= _e('procurement.show.quorum_field_conditions_ph') ?>">
                                            </div>
                                            <div class="form-group">
                                                <label for="vote_reason_<?= e((string) $gate->id) ?>"><?= $isOverrideForGate ? _e('procurement.show.quorum_field_reason_override') : _e('procurement.show.quorum_field_reason') ?></label>
                                                <input type="text" id="vote_reason_<?= e((string) $gate->id) ?>" name="reason" class="form-control form-control-sm" placeholder="<?= _e('procurement.show.quorum_field_reason_ph') ?>"<?= $isOverrideForGate ? ' required' : '' ?>>
                                            </div>
                                            <button type="submit" class="btn btn-primary btn-sm">
                                                <?= svg_icon('check') ?> <?= _e('procurement.show.quorum_btn_submit') ?>
                                            </button>
                                        </form>
                                    </div>
                                </details>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if ($canDecideThisGate): ?>
                            <details class="proc-accordion mt-sm">
                                <summary>
                                    <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                                        <?= svg_icon('help-circle') ?>
                                        <span><?= _e('procurement.show.clarify_summary') ?></span>
                                    </span>
                                </summary>
                                <div class="proc-accordion-body">
                                    <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/clarify">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <div class="form-group">
                                            <label for="clar_q_<?= e((string) $gate->id) ?>"><?= _e('procurement.show.clarify_field_question') ?></label>
                                            <textarea id="clar_q_<?= e((string) $gate->id) ?>" name="question" class="form-control form-control-sm" rows="2" placeholder="<?= _e('procurement.show.clarify_field_question_ph') ?>" required></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-secondary btn-sm">
                                            <?= svg_icon('send') ?> <?= _e('procurement.show.clarify_btn_send') ?>
                                        </button>
                                    </form>
                                </div>
                            </details>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php if ($gate->status === \App\Enums\ProcurementGateStatus::LOCKED): ?>
                            <div class="text-sm text-muted mt-sm">
                                <em><?= _e('procurement.show.gate_locked_notice') ?></em>
                            </div>
                        <?php endif; ?>
                        <?php if ($gate->formData !== []): ?>
                            <div class="proc-subbox mt-sm">
                                <?php foreach ($gate->formSchema as $field): ?>
                                    <?php
                                    $fKey    = (string) ($field['key'] ?? '');
                                    $fLabel  = (string) ($field['label'] ?? $fKey);
                                    $rawAns  = $gate->formData[$fKey] ?? null;
                                    $ansText = '–';
                                    if ($rawAns !== null && $rawAns !== '') {
                                        if (is_scalar($rawAns)) {
                                            $strAns = (string) $rawAns;
                                            $ansText = $strAns;
                                            if (isset($field['options']) && is_array($field['options'])) {
                                                foreach ($field['options'] as $optKey => $optVal) {
                                                    if (is_array($optVal)) {
                                                        $oK = (string) ($optVal['value'] ?? $optKey);
                                                        $oL = (string) ($optVal['label'] ?? $oK);
                                                    } elseif (is_string($optKey) && !is_numeric($optKey)) {
                                                        $oK = (string) $optKey;
                                                        $oL = (string) $optVal;
                                                    } else {
                                                        $oK = (string) $optVal;
                                                        $oL = (string) $optVal;
                                                    }
                                                    if ($oK === $strAns) {
                                                        $ansText = $oL;
                                                        break;
                                                    }
                                                }
                                            } elseif ($strAns === 'yes') {
                                                $ansText = __('procurement.common.yes');
                                            } elseif ($strAns === 'no') {
                                                $ansText = __('procurement.common.no');
                                            }
                                        } else {
                                            $ansText = (string) json_encode($rawAns, JSON_UNESCAPED_UNICODE);
                                        }
                                    }
                                    ?>
                                    <div class="text-sm mb-xs">
                                        <strong><?= e($fLabel) ?>:</strong> <?= e($ansText) ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($gate->conditionsText): ?>
                            <div class="proc-banner proc-banner-warning mt-sm mb-none text-sm">
                                <strong><?= _e('procurement.show.conditions_label') ?></strong> <?= nl2br(e($gate->conditionsText)) ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($gate->decidedAt !== null): ?>
                            <div class="text-sm text-muted mt-sm">
                                <?= _e('procurement.show.gate_decided_by_prefix') ?> <strong><?= e($gate->decidedByName ?? __('procurement.common.user_fallback', ['id' => $gate->decidedByUserId])) ?></strong> <?= _e('procurement.show.gate_decided_on_connector') ?> <span class="text-mono"><?= e(format_datetime($gate->decidedAt)) ?></span>
                                <?= $gate->decisionComment ? ' – „' . e($gate->decisionComment) . '“' : '' ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($gate->isDecided() && !empty($canReopen) && !$procurement->status->isTerminal()): ?>
                            <details class="proc-accordion mt-sm">
                                <summary class="text-danger">
                                    <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                                        <?= svg_icon('rotate-ccw') ?>
                                        <span><?= _e('procurement.show.gate_reopen_summary') ?></span>
                                    </span>
                                </summary>
                                <div class="proc-accordion-body">
                                    <form method="post"
                                          action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/reopen"
                                          data-confirm="<?= _e('procurement.show.gate_reopen_confirm') ?>"
                                          data-confirm-title="<?= _e('procurement.show.gate_reopen_confirm_title') ?>"
                                          data-confirm-type="danger"
                                          data-confirm-btn="<?= _e('procurement.show.gate_reopen_confirm_btn') ?>">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <div class="form-group">
                                            <label for="reopen_active_<?= e((string) $gate->id) ?>"><?= _e('procurement.show.gate_reopen_field_reason') ?></label>
                                            <input type="text" id="reopen_active_<?= e((string) $gate->id) ?>" name="reason" class="form-control form-control-sm" placeholder="<?= _e('procurement.show.gate_reopen_field_reason_ph') ?>" required>
                                        </div>
                                        <button type="submit" class="btn btn-danger btn-sm">
                                            <?= svg_icon('rotate-ccw') ?> <?= _e('procurement.show.gate_reopen_btn') ?>
                                        </button>
                                    </form>
                                </div>
                            </details>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </details>
<?php endforeach; ?>

<!-- Betriebsüberführung (Inventar + Vertrag + Lizenzbestand + Einführungs-Änderung) -->
<?php if ($canTransition && $procurement->status->allowsTransition() && !$procurement->status->isTerminal()): ?>
    <div class="card mb-lg" style="border-left: 4px solid var(--success);">
        <div class="card-header">
            <h2 class="mb-none" style="display: flex; align-items: center; gap: 0.4rem;">
                <?= svg_icon('check-circle') ?>
                <span><?= _e('procurement.show.transition_title') ?></span>
            </h2>
        </div>
        <div class="card-body">
            <p class="text-sm text-muted mb-md">
                <?= _e('procurement.show.transition_intro') ?>
            </p>
            <?php
            $ciReq  = !empty($transitionConfig['create_cmdb_ci']['required']);
            $ciDef  = $ciReq || ($transitionConfig['create_cmdb_ci']['default'] ?? true);
            $ctrReq = !empty($transitionConfig['create_sam_contract']['required']);
            $ctrDef = $ctrReq || ($transitionConfig['create_sam_contract']['default'] ?? true);
            $licReq = !empty($transitionConfig['create_sam_license_pool']['required']);
            $licDef = $licReq || ($transitionConfig['create_sam_license_pool']['default'] ?? true);
            $chgReq = !empty($transitionConfig['create_rollout_change']['required']);
            $chgDef = $chgReq || ($transitionConfig['create_rollout_change']['default'] ?? true);
            ?>
            <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/transition">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="grid-two-col">
                    <div class="proc-subbox">
                        <div class="form-group">
                            <?php if ($ciReq): ?>
                                <input type="hidden" name="create_cmdb_ci" value="1">
                            <?php endif; ?>
                            <label style="display: flex; align-items: center; gap: 0.45rem;">
                                <input type="checkbox" name="create_cmdb_ci" value="1" <?= $ciDef ? 'checked' : '' ?> <?= $ciReq ? 'disabled' : '' ?>>
                                <span><?= _e('procurement.show.transition_create_ci_before') ?><code>CI#</code><?= _e('procurement.show.transition_create_ci_after') ?></span>
                                <?php if ($ciReq): ?>
                                    <span class="badge badge-success"><?= _e('procurement.common.required_badge') ?></span>
                                <?php endif; ?>
                            </label>
                        </div>
                        <div class="form-group">
                            <label for="tr_ci_type"><?= _e('procurement.show.transition_field_ci_type') ?></label>
                            <select id="tr_ci_type" name="cmdb_ci_type" class="form-control form-control-sm">
                                <?php foreach ($ciTypes as $ct): ?>
                                    <option value="<?= e($ct->value) ?>" <?= ($procurement->targetCiType === $ct->value) ? 'selected' : '' ?>>
                                        <?= e($ct->label()) ?> (<?= e($ct->value) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="tr_crit"><?= _e('procurement.show.transition_field_criticality') ?></label>
                            <select id="tr_crit" name="cmdb_criticality" class="form-control form-control-sm">
                                <option value="low"><?= _e('procurement.show.criticality_low') ?></option>
                                <option value="medium" selected><?= _e('procurement.show.criticality_medium') ?></option>
                                <option value="high"><?= _e('procurement.show.criticality_high') ?></option>
                                <option value="critical"><?= _e('procurement.show.criticality_critical') ?></option>
                            </select>
                        </div>
                        <div class="form-group mb-none">
                            <?php if ($ctrReq): ?>
                                <input type="hidden" name="create_sam_contract" value="1">
                            <?php endif; ?>
                            <label style="display: flex; align-items: center; gap: 0.45rem;">
                                <input type="checkbox" name="create_sam_contract" value="1" <?= $ctrDef ? 'checked' : '' ?> <?= $ctrReq ? 'disabled' : '' ?>>
                                <span><?= _e('procurement.show.transition_create_ctr_before') ?><code>CTR#</code><?= _e('procurement.show.transition_create_ctr_after') ?></span>
                                <?php if ($ctrReq): ?>
                                    <span class="badge badge-success"><?= _e('procurement.common.required_badge') ?></span>
                                <?php endif; ?>
                            </label>
                        </div>
                    </div>

                    <div class="proc-subbox">
                        <div class="form-group">
                            <?php if ($licReq): ?>
                                <input type="hidden" name="create_sam_license_pool" value="1">
                            <?php endif; ?>
                            <label style="display: flex; align-items: center; gap: 0.45rem;">
                                <input type="checkbox" name="create_sam_license_pool" value="1" <?= $licDef ? 'checked' : '' ?> <?= $licReq ? 'disabled' : '' ?>>
                                <span><?= _e('procurement.show.transition_create_license', ['count' => $procurement->estimatedUsersCount ?? 1]) ?></span>
                                <?php if ($licReq): ?>
                                    <span class="badge badge-success"><?= _e('procurement.common.required_badge') ?></span>
                                <?php endif; ?>
                            </label>
                        </div>
                        <div class="form-group">
                            <label for="tr_lic_metric"><?= _e('procurement.show.transition_field_metric') ?></label>
                            <select id="tr_lic_metric" name="license_metric" class="form-control form-control-sm">
                                <option value="named_user"><?= _e('procurement.show.metric_named_user') ?></option>
                                <option value="concurrent_user"><?= _e('procurement.show.metric_concurrent_user') ?></option>
                                <option value="subscription"><?= _e('procurement.show.metric_subscription') ?></option>
                                <option value="per_instance"><?= _e('procurement.show.metric_per_instance') ?></option>
                            </select>
                        </div>
                        <div class="form-group mb-none">
                            <?php if ($chgReq): ?>
                                <input type="hidden" name="create_rollout_change" value="1">
                            <?php endif; ?>
                            <label style="display: flex; align-items: center; gap: 0.45rem;">
                                <input type="checkbox" name="create_rollout_change" value="1" <?= $chgDef ? 'checked' : '' ?> <?= $chgReq ? 'disabled' : '' ?>>
                                <span><?= _e('procurement.show.transition_create_chg_before') ?><code>CHG#</code><?= _e('procurement.show.transition_create_chg_after') ?></span>
                                <?php if ($chgReq): ?>
                                    <span class="badge badge-success"><?= _e('procurement.common.required_badge') ?></span>
                                <?php endif; ?>
                            </label>
                        </div>
                    </div>
                </div>
                <div class="text-right mt-md">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('check') ?> <?= _e('procurement.show.transition_btn_execute') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- F-072: Bidirektionale E-Mail-Kommunikation (Hersteller & Beteiligte) -->
<?php
$emailsList          = $emails ?? [];
$emailAttachmentsMap = $emailAttachmentsMap ?? [];
$openVendorPauses    = $openVendorPauses ?? [];
$canSendEmail        = (bool) ($canSendEmail ?? false);
$senderContext       = $senderContext ?? ['email' => 'servicedesk@serviceanker.local', 'name' => null, 'accountId' => null, 'signatureText' => null, 'serviceCenterName' => __('procurement.common.service_center')];
$defaultEmailSubject = '[' . $procurement->requestNumber . '] ' . $procurement->applicationName . ' – ' . $procurement->title;
$emailTotalCount     = count($emailsList);
?>
<div class="card mb-lg" id="procurement-emails">
    <div class="card-header">
        <h2 class="mb-none">
            <?= svg_icon('mail') ?>
            <span><?= _e('procurement.show.email_section_title') ?></span>
        </h2>
        <div class="action-group">
            <?php if ($openVendorPauses !== []): ?>
                <span class="badge badge-warning"><?= svg_icon('pause') ?> <?= _e('procurement.show.email_vendor_pause_badge') ?></span>
            <?php endif; ?>
            <span class="badge badge-neutral"><?= _e('procurement.show.email_count_badge', ['count' => $emailTotalCount]) ?></span>
        </div>
    </div>
    <div class="card-body">
        <?php if ($openVendorPauses !== []): ?>
            <div class="proc-banner proc-banner-warning mb-md">
                <div class="page-toolbar">
                    <div>
                        <strong><?= _e('procurement.show.email_vendor_pause_title') ?></strong>
                        <div class="text-sm text-muted">
                            <?= _e('procurement.show.email_vendor_pause_since', ['datetime' => format_datetime($openVendorPauses[0]->startedAt)]) ?>
                        </div>
                    </div>
                    <?php if ($canSendEmail): ?>
                        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/sla/resume-vendor-pause">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <button type="submit" class="btn btn-outline btn-sm">
                                <?= svg_icon('play') ?> <?= _e('procurement.show.email_btn_resume_sla') ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($emailsList !== []): ?>
            <div class="proc-email-stream">
                <?php foreach ($emailsList as $emailIdx => $em): ?>
                    <?php
                    $isInbound = $em->direction === \App\Enums\EmailDirection::INBOUND;
                    $isRecent  = $emailIdx >= max(0, $emailTotalCount - 2);
                    $emAtts    = $emailAttachmentsMap[$em->id] ?? [];
                    $emDateStr = format_datetime($em->createdAt);
                    ?>
                    <details class="proc-email-item <?= $isInbound ? 'proc-email-item-inbound' : 'proc-email-item-outbound' ?>"
                             data-email-id="<?= (int) $em->id ?>"
                             data-direction="<?= e($em->direction->value) ?>"
                             data-recipient-type="<?= e($em->recipientType->value) ?>"
                             data-from-email="<?= e($em->fromEmail) ?>"
                             data-from-name="<?= e((string) ($em->fromName ?? '')) ?>"
                             data-to-email="<?= e($em->toEmail) ?>"
                             data-to-name="<?= e((string) ($em->toName ?? '')) ?>"
                             data-subject="<?= e($em->subject) ?>"
                             data-created-at="<?= e($emDateStr) ?>"
                             data-gate-id="<?= e((string) ($em->gateInstanceId ?? '')) ?>"<?= $isRecent ? ' open' : '' ?>>
                        <summary class="proc-email-summary">
                            <div class="proc-email-summary-left">
                                <span class="badge <?= $isInbound ? 'badge-success' : 'badge-info' ?>"><?= e($em->actionLabel()) ?></span>
                                <?php if ($em->isInternal): ?>
                                    <span class="badge badge-warning"><?= _e('emails.admin.queue.badge_internal_third_party') ?></span>
                                <?php endif; ?>
                                <strong><?= e($em->subject) ?></strong>
                                <?php if ($em->gateTitle !== null): ?>
                                    <span class="badge badge-neutral"><?= e($em->gateTitle) ?></span>
                                <?php endif; ?>
                                <?php if ($emAtts !== []): ?>
                                    <span class="badge badge-neutral"><?= svg_icon('paperclip') ?> <?= (int) count($emAtts) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="proc-email-summary-meta">
                                <span><?= $isInbound ? _e('procurement.show.email_summary_from', ['sender' => $em->formattedSender()]) : _e('procurement.show.email_summary_to', ['recipient' => $em->formattedRecipient()]) ?></span>
                                <span class="text-mono"><?= e($emDateStr) ?></span>
                            </div>
                        </summary>
                        <div class="proc-email-body-wrap">
                            <div class="proc-email-headers">
                                <div><strong><?= _e('procurement.show.email_header_from') ?></strong> <?= e($em->formattedSender()) ?><?php if ($em->sentByUserName !== null): ?> <?= _e('procurement.show.email_sent_by_user', ['name' => $em->sentByUserName]) ?><?php endif; ?></div>
                                <div><strong><?= _e('procurement.show.email_header_to') ?></strong> <?= e($em->formattedRecipient()) ?></div>
                                <?php if ($em->ccEmails !== null): ?>
                                    <div><strong><?= _e('procurement.show.email_header_cc') ?></strong> <?= e($em->ccEmails) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="proc-email-body-text proc-email-raw-body"><?= e($em->bodyText) ?></div>

                            <?php if ($emAtts !== []): ?>
                                <div class="proc-email-attachments">
                                    <span class="text-sm text-muted"><?= svg_icon('paperclip') ?> <?= _e('procurement.show.email_imported_attachments') ?></span>
                                    <?php foreach ($emAtts as $eAtt): ?>
                                        <a href="/app-procurement/<?= e((string) $procurement->id) ?>/attachments/<?= e((string) $eAtt->id) ?>/download" class="btn btn-outline btn-sm">
                                            <?= svg_icon('download') ?> <?= e($eAtt->originalFilename) ?> <?= _e('procurement.show.email_attachment_kb', ['kb' => (int) max(1, round($eAtt->fileSizeBytes / 1024))]) ?>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($canSendEmail): ?>
                                <div class="proc-email-item-actions">
                                    <button type="button" class="btn btn-outline btn-sm" data-proc-email-reply="1">
                                        <?= svg_icon('reply') ?> <?= _e('procurement.show.email_btn_reply') ?>
                                    </button>
                                    <button type="button" class="btn btn-outline btn-sm" data-proc-email-forward="1">
                                        <?= svg_icon('forward') ?> <?= _e('procurement.show.email_btn_forward') ?>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-muted text-sm mb-md"><?= _e('procurement.show.email_empty_before_code') ?> <code class="text-mono">[<?= e($procurement->requestNumber) ?>]</code> <?= _e('procurement.show.email_empty_after_code') ?></p>
        <?php endif; ?>

        <?php if ($canSendEmail): ?>
            <?php
            $initialToEmail = (string) ($procurement->vendorContactEmail ?? '');
            $initialToName  = (string) ($procurement->vendorContactName ?? '');
            $initialPreset  = $initialToEmail !== '' ? 'vendor' : 'external';
            ?>
            <form method="post"
                  action="/app-procurement/<?= e((string) $procurement->id) ?>/emails/send"
                  id="procurement-email-form"
                  class="proc-email-composer"
                  data-request-number="<?= e($procurement->requestNumber) ?>"
                  data-default-subject="<?= e($defaultEmailSubject) ?>">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <input type="hidden" name="recipient_type" id="proc_email_recipient_type" value="third_party">
                <input type="hidden" name="reply_to_email_id" id="proc_email_reply_to_id" value="">
                <input type="hidden" name="action_type" id="proc_email_action_type" value="compose">

                <div class="proc-email-sender-hint">
                    <?= _e('procurement.show.email_sender_mailbox_label') ?> <strong class="text-mono"><?= e((string) $senderContext['email']) ?></strong> · <?= _e('procurement.show.email_subject_tag_label') ?> <code class="text-mono">[<?= e($procurement->requestNumber) ?>]</code>
                </div>

                <div id="proc-email-action-banner" class="proc-email-action-banner is-hidden">
                    <span id="proc-email-action-banner-text"></span>
                    <button type="button" id="proc-email-reset-action" class="btn btn-outline btn-sm">
                        <?= svg_icon('x') ?> <?= _e('procurement.common.reset') ?>
                    </button>
                </div>

                <div class="proc-email-presets">
                    <span class="text-sm text-muted"><?= _e('procurement.show.email_presets_label') ?></span>
                    <?php if ($procurement->vendorContactEmail !== null): ?>
                        <button type="button"
                                class="btn btn-outline btn-sm proc-email-preset-btn<?= $initialPreset === 'vendor' ? ' is-active' : '' ?>"
                                data-proc-email-preset="vendor"
                                data-recipient-type="third_party"
                                data-email="<?= e($procurement->vendorContactEmail) ?>"
                                data-name="<?= e((string) ($procurement->vendorContactName ?? $procurement->vendorName)) ?>">
                            <?= svg_icon('building') ?> <?= _e('procurement.show.email_preset_vendor', ['name' => $procurement->vendorContactName ?? $procurement->vendorName]) ?>
                        </button>
                    <?php endif; ?>
                    <?php if (!empty($requesterEmail)): ?>
                        <button type="button"
                                class="btn btn-outline btn-sm proc-email-preset-btn"
                                data-proc-email-preset="requester"
                                data-recipient-type="requester"
                                data-email="<?= e((string) $requesterEmail) ?>"
                                data-name="<?= e((string) ($procurement->requesterName ?? '')) ?>">
                            <?= svg_icon('user') ?> <?= _e('procurement.show.email_preset_requester', ['name' => (string) ($procurement->requesterName ?? $requesterEmail)]) ?>
                        </button>
                    <?php endif; ?>
                    <button type="button"
                            class="btn btn-outline btn-sm proc-email-preset-btn<?= $initialPreset === 'external' ? ' is-active' : '' ?>"
                            data-proc-email-preset="external"
                            data-recipient-type="third_party"
                            data-email=""
                            data-name="">
                        <?= svg_icon('mail') ?> <?= _e('procurement.show.email_preset_external') ?>
                    </button>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="proc_email_to"><?= _e('procurement.show.email_field_to') ?></label>
                        <input type="email" id="proc_email_to" name="to_email" class="form-control form-control-sm"
                               value="<?= e($initialToEmail) ?>" required placeholder="<?= _e('procurement.show.email_field_to_ph') ?>">
                    </div>
                    <div class="form-group">
                        <label for="proc_email_to_name"><?= _e('procurement.show.email_field_to_name') ?></label>
                        <input type="text" id="proc_email_to_name" name="to_name" class="form-control form-control-sm"
                               value="<?= e($initialToName) ?>" placeholder="<?= _e('procurement.show.email_field_to_name_ph') ?>">
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="proc_email_cc"><?= _e('procurement.show.email_field_cc') ?></label>
                        <input type="text" id="proc_email_cc" name="cc_emails" class="form-control form-control-sm"
                               placeholder="<?= _e('procurement.show.email_field_cc_ph') ?>">
                    </div>
                    <div class="form-group">
                        <label for="proc_email_gate"><?= _e('procurement.show.email_field_gate') ?></label>
                        <select id="proc_email_gate" name="gate_instance_id" class="form-control form-control-sm">
                            <option value=""><?= _e('procurement.show.email_field_gate_general') ?></option>
                            <?php foreach ($gates as $emGate): ?>
                                <?php if ($emGate->status !== \App\Enums\ProcurementGateStatus::SKIPPED_BY_CONDITION): ?>
                                    <option value="<?= (int) $emGate->id ?>">
                                        <?= e($emGate->stageTitle) ?> – <?= e($emGate->gateTitle) ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="proc_email_subject"><?= _e('procurement.show.email_field_subject') ?></label>
                    <input type="text" id="proc_email_subject" name="subject" class="form-control form-control-sm"
                           value="<?= e($defaultEmailSubject) ?>" required>
                </div>

                <div class="form-group">
                    <label for="proc_email_body"><?= _e('procurement.show.email_field_body') ?></label>
                    <textarea id="proc_email_body" name="body_text" class="form-control form-control-sm" rows="4" required
                              placeholder="<?= _e('procurement.show.email_field_body_ph') ?>"></textarea>
                </div>

                <?php if ($procurement->status !== \App\Enums\ProcurementStatus::DRAFT && !$procurement->status->isTerminal()): ?>
                    <div class="form-group">
                        <label class="proc-email-checkbox-row">
                            <input type="checkbox" name="pause_sla_for_vendor" value="1">
                            <span><?= _e('procurement.show.email_field_pause_sla') ?></span>
                        </label>
                    </div>
                <?php endif; ?>

                <div class="form-actions">
                    <button type="submit" class="btn btn-secondary btn-sm">
                        <?= svg_icon('send') ?> <?= _e('procurement.show.email_btn_send') ?>
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- F-055: Konsolidierter Kommunikationsbereich -->
<div class="card mb-lg" id="proc-clarifications-section">
    <div class="card-header">
        <h2 class="mb-none" style="display: flex; align-items: center; gap: 0.4rem;">
            <?= svg_icon('message-square') ?>
            <span><?= _e('procurement.show.comm_section_title') ?></span>
        </h2>
        <span class="badge badge-neutral"><?= _e('procurement.show.comm_count_badge', ['count' => count($clarifications) + count($comments)]) ?></span>
    </div>
    <div class="card-body">
        <?php if ($clarifications !== []): ?>
            <div class="mb-lg">
                <h3 class="mb-sm"><?= _e('procurement.show.clarifications_heading') ?></h3>
                <?php foreach ($clarifications as $clar): ?>
                    <div class="proc-subbox-surface mb-md">
                        <div class="flex-between flex-wrap-items gap-md mb-xs">
                            <strong><?= _e('procurement.show.clarification_requested_by', [
                                'gate'   => $clar->gateTitle ?? __('procurement.show.gate_fallback', ['id' => $clar->gateInstanceId]),
                                'author' => $clar->requestedByName ?? __('procurement.common.user_fallback', ['id' => $clar->requestedByUserId]),
                            ]) ?></strong>
                            <span class="text-sm text-muted text-mono"><?= e(format_datetime($clar->createdAt)) ?></span>
                        </div>
                        <div class="proc-banner proc-banner-info mb-sm text-sm">
                            <?= nl2br(e($clar->question)) ?>
                        </div>
                        <?php if ($clar->isAnswered()): ?>
                            <div class="proc-banner proc-banner-success mb-none text-sm">
                                <strong><?= _e('procurement.show.clarification_answered_by', ['author' => $clar->answeredByName ?? __('procurement.common.user_fallback', ['id' => $clar->answeredByUserId])]) ?> <span class="text-mono"><?= e(format_datetime($clar->answeredAt)) ?></span>:</strong>
                                <div class="mt-xs"><?= nl2br(e($clar->answer)) ?></div>
                            </div>
                        <?php else: ?>
                            <div class="proc-banner proc-banner-warning mb-none">
                                <span class="badge badge-warning mb-sm"><?= _e('procurement.show.clarification_open_badge') ?></span>
                                <?php if (!is_revisor() && ($procurement->requesterUserId === ($currentUserId ?? 0) || ($roleSlug ?? '') === 'admin')): ?>
                                    <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/clarifications/<?= e((string) $clar->id) ?>/answer" class="mt-xs">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <div class="form-group">
                                            <label for="clar_ans_<?= e((string) $clar->id) ?>"><?= _e('procurement.show.clarification_answer_label') ?></label>
                                            <textarea id="clar_ans_<?= e((string) $clar->id) ?>" name="answer" class="form-control form-control-sm" rows="2" placeholder="<?= _e('procurement.show.clarification_answer_ph') ?>" required></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-primary btn-sm">
                                            <?= svg_icon('send') ?> <?= _e('procurement.show.clarification_btn_answer') ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <div class="text-sm text-muted"><?= _e('procurement.show.clarification_waiting_for', ['name' => $procurement->requesterName ?? '–']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <h3 class="mb-sm"><?= _e('procurement.show.comments_heading') ?></h3>
        <?php if ($comments !== []): ?>
            <div class="comment-stream mb-md">
                <?php foreach ($comments as $c): ?>
                    <div class="comment-card <?= $c->isInternal ? 'comment-internal' : 'comment-public' ?>">
                        <div class="comment-header flex-between flex-wrap-items gap-md mb-xs">
                            <strong><?= e($c->authorName ?? __('procurement.common.user_fallback', ['id' => $c->userId])) ?></strong>
                            <span class="text-muted text-mono"><?= e(format_datetime($c->createdAt)) ?></span>
                        </div>
                        <div class="comment-body"><?= nl2br(e($c->body)) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-muted text-sm mb-md"><?= _e('procurement.show.comments_empty') ?></p>
        <?php endif; ?>

        <?php if (!is_revisor()): ?>
        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/comments">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group">
                <label for="proc_comment_body"><?= _e('procurement.show.comment_field_body') ?></label>
                <textarea id="proc_comment_body" name="body" class="form-control form-control-sm" rows="2" required placeholder="<?= _e('procurement.show.comment_field_body_ph') ?>"></textarea>
            </div>
            <div class="text-right">
                <button type="submit" class="btn btn-secondary btn-sm">
                    <?= svg_icon('send') ?> <?= _e('procurement.show.comment_btn_save') ?>
                </button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>

</div><!-- /.proc-workspace-main -->

<div class="proc-dossier-backdrop" data-dossier-close="1"></div>

<!-- F-057: Ausklappbare rechte Beschaffungsakte (Split-Screen-Seitenleiste) -->
<aside class="proc-dossier-sidebar" id="proc-dossier-sidebar" aria-label="<?= _e('procurement.show.sidebar_aria') ?>">
    <div class="proc-dossier-header">
        <h2 class="proc-dossier-header-title">
            <?= svg_icon('book-open') ?>
            <span><?= _e('procurement.show.sidebar_title') ?></span>
            <code class="text-sm"><?= e($procurement->requestNumber) ?></code>
        </h2>
        <button type="button" class="btn btn-outline btn-sm" data-dossier-close="1" title="<?= _e('procurement.show.sidebar_close_title') ?>">
            <?= svg_icon('x') ?> <?= _e('procurement.common.close') ?>
        </button>
    </div>

    <div class="proc-dossier-tabs" role="tablist" aria-label="<?= _e('procurement.show.sidebar_tabs_aria') ?>">
        <button type="button"
                class="proc-dossier-tab-btn is-active"
                role="tab"
                aria-selected="true"
                data-dossier-tab-btn="intake">
            <?= svg_icon('file-text') ?>
            <span><?= _e('procurement.show.sidebar_tab_intake', ['count' => count($procurement->intakeData)]) ?></span>
        </button>
        <button type="button"
                class="proc-dossier-tab-btn"
                role="tab"
                aria-selected="false"
                data-dossier-tab-btn="stages">
            <?= svg_icon('check-circle') ?>
            <span><?= _e('procurement.show.sidebar_tab_stages', ['count' => count($completedStages)]) ?></span>
        </button>
        <button type="button"
                class="proc-dossier-tab-btn"
                role="tab"
                aria-selected="false"
                data-dossier-tab-btn="docs">
            <?= svg_icon('folder') ?>
            <span><?= _e('procurement.show.sidebar_tab_docs', ['count' => count($attachments)]) ?></span>
        </button>
    </div>

    <div class="proc-dossier-body">
        <!-- Tab 1: Antrag & Intake -->
        <div class="proc-dossier-pane is-active" data-dossier-pane="intake" role="tabpanel">
            <div class="proc-subbox mb-md">
                <div class="text-sm text-muted mb-xs"><strong><?= _e('procurement.show.sidebar_key_data_heading') ?></strong></div>
                <div class="text-sm mb-xs">
                    <span class="text-muted"><?= _e('procurement.show.sidebar_label_application') ?></span>
                    <strong><?= e($procurement->applicationName) ?><?= $procurement->targetVersion ? ' (' . e($procurement->targetVersion) . ')' : '' ?></strong>
                </div>
                <div class="text-sm mb-xs">
                    <span class="text-muted"><?= _e('procurement.show.sidebar_label_vendor') ?></span>
                    <strong><?= e($procurement->vendorName) ?></strong>
                </div>
                <div class="text-sm mb-xs">
                    <span class="text-muted"><?= _e('procurement.show.sidebar_label_vendor_contact') ?></span>
                    <?php if ($procurement->vendorContactName !== null || $procurement->vendorContactEmail !== null): ?>
                        <strong><?= e((string) ($procurement->vendorContactName ?? '–')) ?></strong>
                        <?php if ($procurement->vendorContactEmail !== null): ?>
                            <span class="text-mono">(<?= e($procurement->vendorContactEmail) ?>)</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="text-muted"><?= _e('procurement.show.sidebar_not_provided') ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($canSendEmail): ?>
                    <details class="mt-sm">
                        <summary class="text-sm text-muted"><?= svg_icon('edit') ?> <?= _e('procurement.show.sidebar_edit_vendor_contact') ?></summary>
                        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/vendor-contact" class="mt-sm">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <div class="form-group">
                                <label for="sidebar_vendor_contact_name"><?= _e('procurement.show.sidebar_field_contact_person') ?></label>
                                <input type="text" id="sidebar_vendor_contact_name" name="vendor_contact_name" class="form-control form-control-sm"
                                       value="<?= e((string) ($procurement->vendorContactName ?? '')) ?>" placeholder="<?= _e('procurement.show.sidebar_field_contact_person_ph') ?>">
                            </div>
                            <div class="form-group">
                                <label for="sidebar_vendor_contact_email"><?= _e('procurement.show.sidebar_field_contact_email') ?></label>
                                <input type="email" id="sidebar_vendor_contact_email" name="vendor_contact_email" class="form-control form-control-sm"
                                       value="<?= e((string) ($procurement->vendorContactEmail ?? '')) ?>" placeholder="<?= _e('procurement.show.sidebar_field_contact_email_ph') ?>">
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('save') ?> <?= _e('procurement.common.save') ?></button>
                            </div>
                        </form>
                    </details>
                <?php endif; ?>
                <div class="text-sm mb-xs">
                    <span class="text-muted"><?= _e('procurement.show.sidebar_label_deployment') ?></span>
                    <strong><?= e($procurement->deploymentModel->label()) ?></strong>
                </div>
                <div class="text-sm mb-xs">
                    <span class="text-muted"><?= _e('procurement.show.sidebar_label_requester') ?></span>
                    <strong><?= e($procurement->requesterName ?? __('procurement.common.user_fallback', ['id' => $procurement->requesterUserId])) ?></strong>
                </div>
            </div>

            <!-- F-055: Antrags- & Fachfragen des Antragstellers (Intake-Stammdaten) -->
            <div class="flex-between flex-wrap-items gap-md mb-md">
                <h3 class="mb-none" style="display: flex; align-items: center; gap: 0.45rem;">
                    <?= svg_icon('file-text') ?>
                    <span><?= _e('procurement.show.sidebar_intake_heading') ?></span>
                </h3>
                <span class="badge badge-neutral"><?= _e('procurement.show.sidebar_intake_fields_count', ['count' => count($procurement->intakeData)]) ?></span>
            </div>

            <?php if ($procurement->intakeData === []): ?>
                <p class="text-muted text-sm mb-none"><?= _e('procurement.show.sidebar_intake_empty') ?></p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 0.65rem;">
                    <?php foreach ($procurement->intakeData as $k => $v): ?>
                        <div class="proc-subbox-surface">
                            <span class="proc-meta-label"><?= e($intakeLabels[$k] ?? (string) $k) ?></span>
                            <div class="text-sm">
                                <?php
                                if (is_scalar($v)) {
                                    $vStr = (string) $v;
                                    if (isset($intakeOptionsMap[$k][$vStr])) {
                                        echo '<strong>' . e($intakeOptionsMap[$k][$vStr]) . '</strong> <span class="text-muted">(' . e($vStr) . ')</span>';
                                    } elseif ($vStr === 'yes') {
                                        echo '<span class="badge badge-success">' . _e('procurement.common.yes') . '</span>';
                                    } elseif ($vStr === 'no') {
                                        echo '<span class="badge badge-neutral">' . _e('procurement.common.no') . '</span>';
                                    } else {
                                        echo nl2br(e($vStr));
                                    }
                                } else {
                                    echo e((string) json_encode($v, JSON_UNESCAPED_UNICODE));
                                }
                                ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Tab 2: Abgeschlossene Phasen & Freigabeprotokoll -->
        <div class="proc-dossier-pane" data-dossier-pane="stages" role="tabpanel">
            <div class="flex-between flex-wrap-items gap-md mb-md">
                <h3 class="mb-none" style="display: flex; align-items: center; gap: 0.45rem;">
                    <?= svg_icon('check-circle') ?>
                    <span><?= _e('procurement.show.sidebar_stages_heading') ?></span>
                </h3>
                <span class="badge badge-success"><?= _e('procurement.show.sidebar_stages_completed_badge', ['count' => count($completedStages)]) ?></span>
            </div>

            <?php if ($completedStages === []): ?>
                <p class="text-muted text-sm mb-none"><?= _e('procurement.show.sidebar_stages_empty') ?></p>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 0.75rem;">
                    <?php foreach ($completedStages as $sKey => $sData): ?>
                        <?php
                        $isLatestClosed = ($sData['order'] === $maxClosedStageOrder);
                        $badgeClass = $sData['hasRejected'] ? 'badge-danger' : 'badge-success';
                        $badgeText = $sData['hasRejected']
                            ? __('procurement.show.stage_badge_rejected', ['satisfied' => $sData['satisfiedCount'], 'total' => $sData['totalCount']])
                            : __('procurement.show.stage_badge_completed', ['satisfied' => $sData['satisfiedCount'], 'total' => $sData['totalCount']]);
                        ?>
                        <details class="proc-accordion" open style="border-left: 4px solid <?= $sData['hasRejected'] ? 'var(--danger)' : 'var(--success)' ?>;">
                            <summary>
                                <span><?= e($sData['title']) ?></span>
                                <span class="badge <?= e($badgeClass) ?>"><?= e($badgeText) ?></span>
                            </summary>

                            <div class="proc-accordion-body">
                                <?php foreach ($sData['gates'] as $gate): ?>
                                    <?php
                                    $closedGateMod = $gate->status === \App\Enums\ProcurementGateStatus::REJECTED
                                        ? 'is-rejected'
                                        : ($gate->status === \App\Enums\ProcurementGateStatus::APPROVED_WITH_CONDITIONS ? 'is-conditions' : 'is-approved');
                                    ?>
                                    <div class="proc-gate-card <?= e($closedGateMod) ?>">
                                        <div class="flex-between flex-wrap-items gap-md mb-sm">
                                            <div>
                                                <h4 class="mb-xs"><?= e($gate->gateTitle) ?></h4>
                                                <div class="text-sm text-muted">
                                                    <?= _e('procurement.show.sidebar_gate_assignee', ['assignee' => $resolveAssigneeLabel($gate)]) ?>
                                                    <?php if ($gate->decidedAt !== null): ?>
                                                        · <?= _e('procurement.show.sidebar_gate_decided_prefix') ?> <span class="text-mono"><?= e(format_datetime($gate->decidedAt)) ?></span> <?= _e('procurement.show.sidebar_gate_decided_clock') ?> <strong><?= e($gate->decidedByName ?? __('procurement.common.user_fallback', ['id' => $gate->decidedByUserId])) ?></strong>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <span class="badge <?= e($gate->status->badgeClass()) ?>"><?= e($gate->status->label()) ?></span>
                                        </div>

                                        <?php if ($gate->status === \App\Enums\ProcurementGateStatus::REJECTED): ?>
                                            <div class="proc-banner proc-banner-danger mb-sm">
                                                <div class="text-sm"><strong><?= _e('procurement.show.sidebar_rejection_heading') ?></strong></div>
                                                <div class="text-sm mt-xs" style="white-space: pre-wrap;"><?= e($gate->decisionComment ?? __('procurement.common.no_reason_provided')) ?></div>
                                            </div>
                                        <?php elseif ($gate->decisionComment): ?>
                                            <div class="text-sm text-muted mb-sm">
                                                <?= _e('procurement.show.sidebar_review_note', ['comment' => $gate->decisionComment]) ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if ($gate->conditionsText): ?>
                                            <div class="proc-banner proc-banner-warning mb-sm text-sm">
                                                <strong><?= _e('procurement.show.sidebar_conditions_heading') ?></strong> <?= nl2br(e($gate->conditionsText)) ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if ($gate->formData !== []): ?>
                                            <div class="proc-subbox mt-sm">
                                                <div class="text-sm text-muted mb-xs"><strong><?= _e('procurement.show.sidebar_recorded_info_heading') ?></strong></div>
                                                <?php foreach ($gate->formSchema as $field): ?>
                                                    <?php
                                                    $fKey    = (string) ($field['key'] ?? '');
                                                    $fLabel  = (string) ($field['label'] ?? $fKey);
                                                    $rawAns  = $gate->formData[$fKey] ?? null;
                                                    $ansText = '–';
                                                    if ($rawAns !== null && $rawAns !== '') {
                                                        if (is_scalar($rawAns)) {
                                                            $strAns = (string) $rawAns;
                                                            $ansText = $strAns;
                                                            if (isset($field['options']) && is_array($field['options'])) {
                                                                foreach ($field['options'] as $optKey => $optVal) {
                                                                    if (is_array($optVal)) {
                                                                        $oK = (string) ($optVal['value'] ?? $optKey);
                                                                        $oL = (string) ($optVal['label'] ?? $oK);
                                                                    } elseif (is_string($optKey) && !is_numeric($optKey)) {
                                                                        $oK = (string) $optKey;
                                                                        $oL = (string) $optVal;
                                                                    } else {
                                                                        $oK = (string) $optVal;
                                                                        $oL = (string) $optVal;
                                                                    }
                                                                    if ($oK === $strAns) {
                                                                        $ansText = $oL;
                                                                        break;
                                                                    }
                                                                }
                                                            } elseif ($strAns === 'yes') {
                                                                $ansText = __('procurement.common.yes');
                                                            } elseif ($strAns === 'no') {
                                                                $ansText = __('procurement.common.no');
                                                            }
                                                        } else {
                                                            $ansText = (string) json_encode($rawAns, JSON_UNESCAPED_UNICODE);
                                                        }
                                                    }
                                                    ?>
                                                    <div class="text-sm mb-xs">
                                                        <span class="text-muted"><?= e($fLabel) ?>:</span> <strong><?= e($ansText) ?></strong>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php
                                        $hasTestCasesForGate = !empty($testCasesByGate[$gate->id]);
                                        $isGateTest = !empty($testGateMap[$gate->id]) || $hasTestCasesForGate;
                                        ?>
                                        <?php if ($isGateTest && $hasTestCasesForGate): ?>
                                            <details class="proc-accordion mt-sm">
                                                <summary>
                                                    <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                                                        <?= svg_icon('check-square') ?>
                                                        <span><?= _e('procurement.show.sidebar_view_test_cases', ['count' => count($testCasesByGate[$gate->id])]) ?></span>
                                                    </span>
                                                </summary>
                                                <div class="proc-accordion-body">
                                                    <?php
                                                    $testCases = $testCasesByGate[$gate->id];
                                                    $canDecideThisGate = false;
                                                    $canReassignThisGate = false;
                                                    require __DIR__ . '/_test_matrix.php';
                                                    ?>
                                                </div>
                                            </details>
                                        <?php endif; ?>

                                        <!-- F-055: LIFO-Wiedereröffnung NUR für die zuletzt geschlossene Phase -->
                                        <?php if ($gate->isDecided() && !empty($canReopen) && !$procurement->status->isTerminal() && $isLatestClosed): ?>
                                            <details class="proc-accordion mt-sm">
                                                <summary class="text-danger">
                                                    <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                                                        <?= svg_icon('rotate-ccw') ?>
                                                        <span><?= _e('procurement.show.sidebar_reopen_latest_summary') ?></span>
                                                    </span>
                                                </summary>
                                                <div class="proc-accordion-body">
                                                    <form method="post"
                                                          action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/reopen"
                                                          data-confirm="<?= _e('procurement.show.sidebar_reopen_latest_confirm') ?>"
                                                          data-confirm-title="<?= _e('procurement.show.gate_reopen_confirm_title') ?>"
                                                          data-confirm-type="danger"
                                                          data-confirm-btn="<?= _e('procurement.show.gate_reopen_confirm_btn') ?>">
                                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                        <div class="form-group">
                                                            <label for="reopen_closed_<?= e((string) $gate->id) ?>"><?= _e('procurement.show.gate_reopen_field_reason') ?></label>
                                                            <input type="text" id="reopen_closed_<?= e((string) $gate->id) ?>" name="reason" class="form-control form-control-sm" placeholder="<?= _e('procurement.show.sidebar_reopen_latest_ph') ?>" required>
                                                        </div>
                                                        <button type="submit" class="btn btn-danger btn-sm">
                                                            <?= svg_icon('rotate-ccw') ?> <?= _e('procurement.show.gate_reopen_btn') ?>
                                                        </button>
                                                    </form>
                                                </div>
                                            </details>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Tab 3: Unterlagen & Auflagen -->
        <div class="proc-dossier-pane" data-dossier-pane="docs" role="tabpanel">
            <?php if ($conditionsList !== []): ?>
                <div class="proc-banner proc-banner-warning mb-md">
                    <h3 class="mb-sm" style="display: flex; align-items: center; gap: 0.4rem;">
                        <?= svg_icon('alert-triangle') ?>
                        <span><?= _e('procurement.show.sidebar_all_conditions_heading') ?></span>
                    </h3>
                    <ul class="mb-none">
                        <?php foreach ($conditionsList as $cond): ?>
                            <li class="mb-xs text-sm">
                                <strong><?= e($cond['gate_title']) ?> (<?= e($cond['decided_by']) ?>):</strong>
                                <?= nl2br(e($cond['text'])) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="flex-between flex-wrap-items gap-md mb-md">
                <h3 class="mb-none" style="display: flex; align-items: center; gap: 0.4rem;">
                    <?= svg_icon('folder') ?>
                    <span><?= _e('procurement.show.sidebar_attachments_heading') ?></span>
                </h3>
                <span class="badge badge-neutral"><?= _e('procurement.show.sidebar_attachments_count', ['count' => count($attachments)]) ?></span>
            </div>

            <?php if ($attachments !== []): ?>
                <div style="display: flex; flex-direction: column; gap: 0.55rem;" class="mb-md">
                    <?php foreach ($attachments as $att): ?>
                        <div class="proc-subbox-surface">
                            <div class="flex-between flex-wrap-items gap-md mb-xs">
                                <span class="badge <?= e($att->documentCategory->badgeClass()) ?>">
                                    <?= e($att->documentCategory->label()) ?>
                                </span>
                                <?php if ($att->hasExtractedText()): ?>
                                    <?php if (!empty($aiAvailable)): ?>
                                        <span class="badge badge-success"><?= _e('procurement.show.sidebar_badge_ai_ready') ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><?= _e('procurement.show.sidebar_badge_text_extracted') ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= _e('procurement.show.sidebar_badge_binary') ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="flex-between flex-wrap-items gap-md">
                                <div class="text-sm" title="SHA-256: <?= e($att->sha256Hash) ?>">
                                    <strong><?= e($att->originalFilename) ?></strong>
                                    <div class="text-muted"><?= _e('procurement.show.sidebar_uploaded_by', ['name' => $att->uploadedByName ?? __('procurement.common.user_fallback', ['id' => $att->uploadedByUserId])]) ?></div>
                                </div>
                                <a href="/app-procurement/<?= e((string) $procurement->id) ?>/attachments/<?= e((string) $att->id) ?>/download" class="btn btn-outline btn-sm">
                                    <?= svg_icon('download') ?> <?= _e('procurement.show.sidebar_btn_download') ?>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted text-sm mb-md"><?= _e('procurement.show.sidebar_attachments_empty') ?></p>
            <?php endif; ?>

            <?php if (!is_revisor()): ?>
            <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/attachments" enctype="multipart/form-data" class="proc-subbox">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="form-group">
                    <label for="up_doc_cat"><?= _e('procurement.show.sidebar_upload_category') ?></label>
                    <select id="up_doc_cat" name="document_category" class="form-control form-control-sm">
                        <?php foreach ($documentCategories as $cat): ?>
                            <option value="<?= e($cat->value) ?>"><?= e($cat->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="up_doc_file"><?= _e('procurement.show.sidebar_upload_file') ?></label>
                    <input type="file" id="up_doc_file" name="document" class="form-control form-control-sm" required>
                </div>
                <button type="submit" class="btn btn-secondary btn-sm">
                    <?= svg_icon('upload') ?> <?= _e('procurement.show.sidebar_btn_upload') ?>
                </button>
            </form>
            <?php endif; ?>
        </div>
    </div>
</aside>
</div><!-- /.proc-workspace-split -->

<!-- Dialog: Ad-hoc Prüfschritt einfügen -->
<div id="modal-adhoc-gate" class="sa-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="adhoc-modal-title" style="display: none;">
    <div class="sa-modal-card sa-modal-card-lg">
        <div class="sa-modal-header">
            <h3 class="sa-modal-title" id="adhoc-modal-title"><?= _e('procurement.show.modal_adhoc_title') ?></h3>
            <button type="button" class="sa-modal-close" data-modal-close="1" aria-label="<?= _e('procurement.common.close') ?>">
                <?= svg_icon('x') ?>
            </button>
        </div>
        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/adhoc-gate">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="sa-modal-body">
                <div class="form-group">
                    <label for="adhoc_gate_title"><?= _e('procurement.show.modal_adhoc_field_title') ?></label>
                    <input type="text" id="adhoc_gate_title" name="gate_title" class="form-control form-control-sm" placeholder="<?= _e('procurement.show.modal_adhoc_field_title_ph') ?>" required>
                </div>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="adhoc_assignee_type"><?= _e('procurement.show.modal_assignee_type_label') ?></label>
                        <select name="assignee_type" id="adhoc_assignee_type" class="form-control form-control-sm" data-requester-id="<?= e((string) $procurement->requesterUserId) ?>">
                            <option value="role"><?= _e('procurement.show.modal_assignee_type_role') ?></option>
                            <option value="service_center"><?= _e('procurement.show.modal_assignee_type_sc') ?></option>
                            <option value="service_center_lead"><?= _e('procurement.show.modal_assignee_type_sc_lead') ?></option>
                            <?php if ($positions !== []): ?>
                                <option value="position"><?= _e('procurement.show.modal_assignee_type_position') ?></option>
                            <?php endif; ?>
                            <option value="user"><?= _e('procurement.show.modal_assignee_type_user') ?></option>
                            <option value="requester"><?= _e('procurement.show.modal_assignee_type_requester') ?></option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label><?= _e('procurement.show.modal_assignee_unit_label') ?></label>
                        <input type="hidden" name="assignee_value" id="adhoc_assignee_value" value="approver">

                        <select id="adhoc_val_role" class="form-control form-control-sm adhoc-val-picker" aria-label="<?= _e('procurement.show.modal_pick_role_aria') ?>">
                            <?php foreach ($roles as $r): ?>
                                <?php if ($r->slug === 'revisor' || $r->baseRole === \App\Enums\UserRole::REVISOR): continue; endif; ?>
                                <option value="<?= e($r->slug) ?>" <?= $r->slug === 'approver' ? 'selected' : '' ?>>
                                    <?= _e('procurement.common.role_prefix', ['name' => $r->name]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <select id="adhoc_val_service_center" class="form-control form-control-sm adhoc-val-picker" aria-label="<?= _e('procurement.show.modal_pick_sc_aria') ?>" style="display: none;">
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= e((string) $sc->id) ?>"><?= _e('procurement.common.service_center_prefix', ['name' => $sc->name]) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <?php if ($positions !== []): ?>
                            <select id="adhoc_val_position" class="form-control form-control-sm adhoc-val-picker" aria-label="<?= _e('procurement.show.modal_pick_position_aria') ?>" style="display: none;">
                                <?php foreach ($positions as $pos): ?>
                                    <?php $adhocPosLabel = $pos->name . ($pos->code ? ' (' . $pos->code . ')' : ''); ?>
                                    <option value="<?= e((string) $pos->id) ?>"><?= _e('procurement.common.position_prefix', ['name' => $adhocPosLabel]) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>

                        <select id="adhoc_val_user" class="form-control form-control-sm adhoc-val-picker" aria-label="<?= _e('procurement.show.modal_pick_user_aria') ?>" style="display: none;">
                            <?php foreach ($users as $u): ?>
                                <option value="<?= e((string) $u->id) ?>"><?= _e('procurement.common.user_prefix', ['name' => $u->fullName()]) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <input type="text" id="adhoc_val_requester" class="form-control form-control-sm adhoc-val-picker" style="display: none;" value="<?= _e('procurement.common.requester_in_parens', ['name' => $userMap[$procurement->requesterUserId] ?? ('#' . $procurement->requesterUserId)]) ?>" readonly>
                    </div>
                </div>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="adhoc_quorum"><?= _e('procurement.show.modal_adhoc_field_quorum') ?></label>
                        <input type="number" id="adhoc_quorum" name="required_approvals_count" class="form-control form-control-sm" min="1" max="10" value="1">
                    </div>
                    <div class="form-group">
                        <label for="adhoc_sla"><?= _e('procurement.show.modal_adhoc_field_sla') ?></label>
                        <input type="number" id="adhoc_sla" name="sla_target_minutes" class="form-control form-control-sm" placeholder="<?= _e('procurement.show.modal_adhoc_field_sla_ph') ?>">
                    </div>
                </div>
                <div class="form-group mb-none">
                    <label for="adhoc_insert_after"><?= _e('procurement.show.modal_adhoc_field_after') ?></label>
                    <select id="adhoc_insert_after" name="insert_after_gate_key" class="form-control form-control-sm">
                        <option value=""><?= _e('procurement.show.modal_adhoc_after_immediate') ?></option>
                        <?php foreach ($gates as $g): ?>
                            <option value="<?= e($g->gateKey) ?>"><?= e($g->stageTitle) ?> &rsaquo; <?= e($g->gateTitle) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="sa-modal-footer">
                <button type="button" class="btn btn-outline btn-sm" data-modal-close="1"><?= _e('procurement.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary btn-sm"><?= _e('procurement.show.modal_adhoc_btn_add') ?></button>
            </div>
        </form>
    </div>
</div>

<!-- Dialog: Prüfschritt zuweisen / delegieren -->
<div id="modal-reassign-gate" class="sa-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="reassign-modal-title" style="display: none;">
    <div class="sa-modal-card sa-modal-card-lg">
        <div class="sa-modal-header">
            <h3 class="sa-modal-title" id="reassign-modal-title"><?= _e('procurement.show.modal_reassign_title') ?></h3>
            <button type="button" class="sa-modal-close" data-modal-close="1" aria-label="<?= _e('procurement.common.close') ?>">
                <?= svg_icon('x') ?>
            </button>
        </div>
        <form id="reassign-gate-form" method="post" action="">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="sa-modal-body">
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="reassign_assignee_type"><?= _e('procurement.show.modal_assignee_type_label') ?></label>
                        <select name="assignee_type" id="reassign_assignee_type" class="form-control form-control-sm" data-requester-id="<?= e((string) $procurement->requesterUserId) ?>">
                            <option value="role"><?= _e('procurement.show.modal_assignee_type_role') ?></option>
                            <option value="service_center"><?= _e('procurement.show.modal_assignee_type_sc') ?></option>
                            <option value="service_center_lead"><?= _e('procurement.show.modal_assignee_type_sc_lead') ?></option>
                            <?php if ($positions !== []): ?>
                                <option value="position"><?= _e('procurement.show.modal_assignee_type_position') ?></option>
                            <?php endif; ?>
                            <option value="user"><?= _e('procurement.show.modal_assignee_type_user') ?></option>
                            <option value="requester"><?= _e('procurement.show.modal_assignee_type_requester') ?></option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label><?= _e('procurement.show.modal_assignee_unit_label') ?></label>
                        <input type="hidden" name="assignee_value" id="reassign_assignee_value" value="">

                        <select id="reassign_val_role" class="form-control form-control-sm reassign-val-picker" aria-label="<?= _e('procurement.show.modal_pick_role_aria') ?>">
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= e($r->slug) ?>"><?= _e('procurement.common.role_prefix', ['name' => $r->name]) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <select id="reassign_val_service_center" class="form-control form-control-sm reassign-val-picker" aria-label="<?= _e('procurement.show.modal_pick_sc_aria') ?>" style="display: none;">
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= e((string) $sc->id) ?>"><?= _e('procurement.common.service_center_prefix', ['name' => $sc->name]) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <?php if ($positions !== []): ?>
                            <select id="reassign_val_position" class="form-control form-control-sm reassign-val-picker" aria-label="<?= _e('procurement.show.modal_pick_position_aria') ?>" style="display: none;">
                                <?php foreach ($positions as $pos): ?>
                                    <option value="<?= e((string) $pos->id) ?>"><?= _e('procurement.common.position_prefix', ['name' => $positionMap[(int) $pos->id] ?? $pos->name]) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>

                        <select id="reassign_val_user" class="form-control form-control-sm reassign-val-picker" aria-label="<?= _e('procurement.show.modal_pick_user_aria') ?>" style="display: none;">
                            <?php foreach ($users as $u): ?>
                                <option value="<?= e((string) $u->id) ?>"><?= _e('procurement.common.user_prefix', ['name' => $u->fullName()]) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <input type="text" id="reassign_val_requester" class="form-control form-control-sm reassign-val-picker" style="display: none;" value="<?= _e('procurement.common.requester_in_parens', ['name' => $userMap[$procurement->requesterUserId] ?? ('#' . $procurement->requesterUserId)]) ?>" readonly>
                    </div>
                </div>

                <div class="form-group mb-none">
                    <label for="reassign_reason"><?= _e('procurement.show.modal_reassign_field_reason') ?></label>
                    <textarea id="reassign_reason" name="reason" class="form-control form-control-sm" rows="3" placeholder="<?= _e('procurement.show.modal_reassign_field_reason_ph') ?>"></textarea>
                </div>
            </div>
            <div class="sa-modal-footer">
                <button type="button" class="btn btn-outline btn-sm" data-modal-close="1"><?= _e('procurement.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary btn-sm"><?= _e('procurement.show.modal_reassign_btn_submit') ?></button>
            </div>
        </form>
    </div>
</div>
