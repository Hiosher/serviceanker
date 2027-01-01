<?php
declare(strict_types=1);

/**
 * @var \App\Models\IrmCertificationCampaign $campaign
 * @var \App\Models\ConfigurationItem|null $ci
 * @var list<\App\Models\IrmCertificationItem> $items
 * @var list<\App\Models\IrmEntitlement>|null $ciEntitlements
 * @var list<array{position_id: int, position_name: string, position_code: string, entitlement_id: int, entitlement_name: string, entitlement_identifier: string}>|null $ciPositionEntitlements
 * @var list<\App\Models\OrgPosition>|null $positions
 * @var list<\App\Models\User>|null $activeUsers
 * @var list<\App\Models\IrmTargetSystemSnapshot>|null $ciSnapshots
 * @var string|null $phase1CompletedByName
 * @var list<\App\Enums\IrmSollCaptureProvisionMode>|null $provisionModes
 * @var list<\App\Enums\IrmRiskLevel>|null $riskLevels
 * @var list<\App\Enums\IrmProvisioningType>|null $provisioningTypes
 * @var int $currentUserId
 * @var bool|null $canReviewCampaign
 * @var bool|null $isOverrideReviewer
 * @var bool|null $canExportCsv
 */
$ciEntitlements = $ciEntitlements ?? [];
$ciPositionEntitlements = $ciPositionEntitlements ?? [];
$positions = $positions ?? [];
$activeUsers = $activeUsers ?? [];
$ciSnapshots = $ciSnapshots ?? [];
$phase1CompletedByName = $phase1CompletedByName ?? $campaign->phase1CompletedByName;
$provisionModes = $provisionModes ?? \App\Enums\IrmSollCaptureProvisionMode::cases();
$riskLevels = $riskLevels ?? \App\Enums\IrmRiskLevel::cases();
$provisioningTypes = $provisioningTypes ?? \App\Enums\IrmProvisioningType::cases();
$csrfToken = \App\Core\Session::getCsrfToken();

$canReview = isset($canReviewCampaign)
    ? (bool) $canReviewCampaign
    : ($campaign->reviewerId === $currentUserId
        && $campaign->status === \App\Enums\IrmCampaignStatus::ACTIVE
        && !is_revisor());
$isOverrideReview = !empty($isOverrideReviewer);
$canExportCsv     = !empty($canExportCsv);

$isCombined = $campaign->campaignType === \App\Enums\IrmCampaignType::COMBINED;
$isStandaloneSollIst = $campaign->campaignType === \App\Enums\IrmCampaignType::SOLL_IST;
$isInPhase1 = !$isStandaloneSollIst && $campaign->currentPhase === \App\Enums\IrmCampaignPhase::SOLL_SOLL;
$isShowingSollIst = $isStandaloneSollIst || ($isCombined && $campaign->currentPhase === \App\Enums\IrmCampaignPhase::SOLL_IST);

$phase1Items = [];
$phase2Items = [];
if ($isStandaloneSollIst) {
    $phase2Items = $items;
} elseif (!$isCombined) {
    $phase1Items = $items;
} else {
    foreach ($items as $it) {
        if ($it->reviewPhase === \App\Enums\IrmCampaignPhase::SOLL_IST) {
            $phase2Items[] = $it;
        } else {
            $phase1Items[] = $it;
        }
    }
}

$activePhaseItems = $isShowingSollIst ? $phase2Items : $phase1Items;
$activeTotalCount = count($activePhaseItems);
$activePendingCount = 0;
$bulkReviewableCount = 0;
foreach ($activePhaseItems as $it) {
    if ($it->decision === \App\Enums\IrmDecision::PENDING) {
        $activePendingCount++;
        if ($canReview && $it->userId !== $currentUserId) {
            $bulkReviewableCount++;
        }
    }
}
$showBulkCol = $canReview && $bulkReviewableCount > 0;

$hasSollKonzept = count($phase1Items) > 0 || count($ciPositionEntitlements) > 0;

$unauthorizedItems = [];
$orphanItems = [];
$missingItems = [];
$conformItems = [];

$standardItems = [];
$exceptionItems = [];

if ($isShowingSollIst) {
    foreach ($phase2Items as $item) {
        match ($item->deltaStatus) {
            \App\Enums\IrmDeltaStatus::UNAUTHORIZED => $unauthorizedItems[] = $item,
            \App\Enums\IrmDeltaStatus::ORPHAN       => $orphanItems[]       = $item,
            \App\Enums\IrmDeltaStatus::MISSING      => $missingItems[]      = $item,
            \App\Enums\IrmDeltaStatus::CONFORM      => $conformItems[]      = $item,
        };
    }
} else {
    foreach ($phase1Items as $item) {
        if ($item->assignmentType === \App\Enums\IrmAssignmentType::DIRECT_EXCEPTION) {
            $exceptionItems[] = $item;
        } else {
            $standardItems[] = $item;
        }
    }
}

$allPhase2AutoResolved = $isCombined
    && $campaign->status === \App\Enums\IrmCampaignStatus::COMPLETED
    && $isShowingSollIst
    && count(array_filter($phase2Items, static fn(\App\Models\IrmCertificationItem $x): bool => !$x->isAutoResolved)) === 0;
?>
<div data-irm-certification-show-root="true">
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/irm/certification" class="btn btn-sm btn-outline">
            <?= svg_icon('arrow-left') ?> <?= _e('irm.certification_show.btn_back') ?>
        </a>
    </div>
    <div class="action-group">
        <span class="badge <?= e($campaign->campaignType->badgeClass()) ?>"><?= e($campaign->campaignType->label()) ?></span>
        <?php if ($isCombined): ?>
            <span class="badge badge-info"><?= e($campaign->currentPhase->shortLabel()) ?></span>
        <?php endif; ?>
        <span class="badge <?= e($campaign->status->badgeClass()) ?>"><?= e($campaign->status->label()) ?></span>
        <span class="text-muted"><?= _e('irm.certification_show.deadline_label') ?> <strong><?= e($campaign->deadline) ?></strong></span>
        <?php if ($canReview && $isInPhase1): ?>
            <button type="button" class="btn btn-sm btn-secondary" data-modal-open="modal-capture-soll">
                <?= svg_icon('plus') ?> <?= _e('irm.combined.btn_capture_soll') ?>
            </button>
            <button type="button" class="btn btn-sm btn-outline" data-modal-open="modal-add-ci-entitlement">
                <?= svg_icon('key') ?> <?= _e('irm.combined.btn_add_ci_entitlement') ?>
            </button>
        <?php endif; ?>
        <?php if ($canExportCsv): ?>
            <a href="<?= safe_href('/irm/certification/' . (int) $campaign->id . '/export') ?>" class="btn btn-sm btn-outline">
                <?= svg_icon('download') ?> <?= _e('irm.certification_show.btn_export_csv') ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($isCombined): ?>
    <?php
    $step1Done = $campaign->currentPhase === \App\Enums\IrmCampaignPhase::SOLL_IST
        || $campaign->status === \App\Enums\IrmCampaignStatus::COMPLETED;
    $step2Done = $campaign->status === \App\Enums\IrmCampaignStatus::COMPLETED;
    $step2Active = !$step2Done && $campaign->currentPhase === \App\Enums\IrmCampaignPhase::SOLL_IST;
    ?>
    <nav class="irm-phase-stepper" aria-label="<?= _e('irm.combined.stepper_aria') ?>">
        <div class="irm-phase-step <?= $step1Done ? 'irm-phase-step-done' : 'irm-phase-step-active' ?>">
            <span class="irm-phase-step-num"><?= $step1Done ? svg_icon('check') : '1' ?></span>
            <div class="irm-phase-step-body">
                <div class="irm-phase-step-head">
                    <span class="irm-phase-step-title"><?= _e('irm.combined.step1_title') ?></span>
                    <span class="badge <?= $step1Done ? 'badge-success' : 'badge-info' ?>">
                        <?= $step1Done ? _e('irm.combined.step_status_done') : _e('irm.combined.step_status_active') ?>
                    </span>
                </div>
                <div class="irm-phase-step-desc"><?= _e('irm.combined.step1_desc') ?></div>
            </div>
        </div>
        <div class="irm-phase-step <?= $step2Done ? 'irm-phase-step-done' : ($step2Active ? 'irm-phase-step-active' : 'irm-phase-step-pending') ?>">
            <span class="irm-phase-step-num"><?= $step2Done ? svg_icon('check') : '2' ?></span>
            <div class="irm-phase-step-body">
                <div class="irm-phase-step-head">
                    <span class="irm-phase-step-title"><?= _e('irm.combined.step2_title') ?></span>
                    <span class="badge <?= $step2Done ? 'badge-success' : ($step2Active ? 'badge-info' : 'badge-neutral') ?>">
                        <?= $step2Done
                            ? _e('irm.combined.step_status_done')
                            : ($step2Active ? _e('irm.combined.step_status_active') : _e('irm.combined.step_status_pending')) ?>
                    </span>
                </div>
                <div class="irm-phase-step-desc"><?= _e('irm.combined.step2_desc') ?></div>
            </div>
        </div>
    </nav>
<?php endif; ?>

<?php if ($campaign->status === \App\Enums\IrmCampaignStatus::COMPLETED): ?>
    <div class="alert alert-success irm-special-rights-alert mb-lg">
        <?= svg_icon('check-circle', ['class' => 'irm-alert-icon-lg']) ?>
        <div>
            <?php if ($allPhase2AutoResolved): ?>
                <strong><?= _e('irm.combined.phase2_zero_deviations_title') ?></strong><br>
                <span><?= _e('irm.combined.phase2_zero_deviations_desc') ?></span>
            <?php else: ?>
                <strong><?= _e('irm.certification_show.completed_title') ?></strong><br>
                <span><?= _e('irm.certification_show.completed_desc') ?></span>
            <?php endif; ?>
            <?php if ($campaign->zeroSollJustification !== null && $campaign->zeroSollJustification !== ''): ?>
                <div class="mt-sm">
                    <strong><?= _e('irm.combined.zero_soll_confirmed_label') ?></strong>
                    <?= e($campaign->zeroSollJustification) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php elseif ($canReview && $isOverrideReview): ?>
    <div class="alert alert-warning irm-special-rights-alert mb-lg" role="status">
        <?= svg_icon('shield', ['class' => 'irm-alert-icon-lg']) ?>
        <div>
            <strong><?= _e('irm.certification_show.override_banner_title') ?></strong><br>
            <span><?= _e('irm.certification_show.override_banner_desc') ?></span>
        </div>
    </div>
<?php endif; ?>

<div class="card mb-lg">
    <div class="card-body">
        <div class="irm-snapshot-meta">
            <div class="text-muted">
                <?= _e('irm.actual_show.meta_ci') ?> <strong><?= e($campaign->ciName) ?></strong> &bull;
                <?= _e('irm.certification_show.meta_reviewer') ?> <strong><?= e($campaign->reviewerName) ?></strong>
                <?php if ($campaign->targetSnapshotName): ?>
                    &bull; <?= _e('irm.certification_show.meta_snapshot') ?> <strong><?= e($campaign->targetSnapshotName) ?></strong>
                <?php endif; ?>
            </div>
            <div class="text-right">
                <div class="irm-snapshot-kpi-val">
                    <?= _e('irm.certification_show.progress_reviewed', [
                        'reviewed' => $activeTotalCount - $activePendingCount,
                        'total'    => $activeTotalCount,
                    ]) ?>
                </div>
                <small class="text-muted"><?= _e('irm.certification_show.progress_pending', ['count' => $activePendingCount]) ?></small>
            </div>
        </div>
    </div>

<?php if ($isShowingSollIst): ?>
    <div class="irm-delta-kpi-grid">
        <div class="irm-delta-kpi irm-delta-kpi-danger">
            <div class="irm-delta-kpi-title">
                <?= svg_icon('alert-triangle') ?> <?= _e('irm.certification_show.kpi_unauthorized_title') ?>
            </div>
            <div class="irm-delta-kpi-num"><?= (int) count($unauthorizedItems) ?></div>
            <small><?= _e('irm.certification_show.kpi_unauthorized_desc') ?></small>
        </div>

        <div class="irm-delta-kpi irm-delta-kpi-danger">
            <div class="irm-delta-kpi-title">
                <?= svg_icon('user-x') ?> <?= _e('irm.certification_show.kpi_orphan_title') ?>
            </div>
            <div class="irm-delta-kpi-num"><?= (int) count($orphanItems) ?></div>
            <small><?= _e('irm.certification_show.kpi_orphan_desc') ?></small>
        </div>

        <div class="irm-delta-kpi irm-delta-kpi-warning">
            <div class="irm-delta-kpi-title">
                <?= svg_icon('help-circle') ?> <?= _e('irm.certification_show.kpi_missing_title') ?>
            </div>
            <div class="irm-delta-kpi-num"><?= (int) count($missingItems) ?></div>
            <small><?= _e('irm.certification_show.kpi_missing_desc') ?></small>
        </div>

        <div class="irm-delta-kpi irm-delta-kpi-success">
            <div class="irm-delta-kpi-title">
                <?= svg_icon('check-circle') ?> <?= _e('irm.certification_show.kpi_conform_title') ?>
            </div>
            <div class="irm-delta-kpi-num"><?= (int) count($conformItems) ?></div>
            <small><?= _e('irm.certification_show.kpi_conform_desc') ?></small>
        </div>
    </div>
<?php endif; ?>
</div>

<?php if ($canReview && $isInPhase1 && $activePendingCount === 0): ?>
    <?php if (!$hasSollKonzept): ?>
        <div class="card irm-card-warning mb-lg">
            <div class="card-header irm-header-warning">
                <h2 class="irm-heading-icon"><?= svg_icon('warning') ?> <?= _e('irm.combined.zero_soll_card_title') ?></h2>
            </div>
            <div class="card-body">
                <p class="mt-none"><?= _e('irm.combined.zero_soll_card_desc') ?></p>
                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/confirm-zero-soll" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <?php if ($isCombined && !empty($ciSnapshots)): ?>
                        <div class="form-group mb-none">
                            <label for="zero_soll_snapshot_id"><?= _e('irm.combined.advance_snapshot_label') ?></label>
                            <select id="zero_soll_snapshot_id" name="target_snapshot_id" class="form-control">
                                <?php foreach ($ciSnapshots as $snap): ?>
                                    <option value="<?= (int) $snap->id ?>" <?= $campaign->targetSnapshotId === $snap->id ? 'selected' : '' ?>>
                                        <?= e($snap->name) ?> (<?= e($snap->snapshotDate) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="form-group mb-none">
                        <label for="zero_soll_justification"><?= _e('irm.combined.zero_soll_field_justification') ?></label>
                        <textarea id="zero_soll_justification" name="justification" class="form-control" rows="2" required minlength="5"
                                  placeholder="<?= _e('irm.combined.zero_soll_field_justification_ph') ?>"></textarea>
                    </div>
                    <div class="form-actions-end">
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('check-circle') ?> <?= _e('irm.combined.btn_confirm_zero_soll') ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php elseif ($isCombined): ?>
        <div class="card irm-card-primary mb-lg">
            <div class="card-header">
                <h2 class="irm-heading-icon"><?= svg_icon('arrow-right') ?> <?= _e('irm.combined.advance_banner_title') ?></h2>
            </div>
            <div class="card-body">
                <p class="mt-none"><?= _e('irm.combined.advance_banner_desc') ?></p>
                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/advance-phase" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <?php if (!empty($ciSnapshots)): ?>
                        <div class="form-group mb-none">
                            <label for="advance_snapshot_id"><?= _e('irm.combined.advance_snapshot_label') ?></label>
                            <select id="advance_snapshot_id" name="target_snapshot_id" class="form-control">
                                <?php foreach ($ciSnapshots as $snap): ?>
                                    <option value="<?= (int) $snap->id ?>" <?= $campaign->targetSnapshotId === $snap->id ? 'selected' : '' ?>>
                                        <?= e($snap->name) ?> (<?= e($snap->snapshotDate) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="form-actions-end">
                        <button type="submit"
                                class="btn btn-primary"
                                data-confirm="<?= _e('irm.combined.advance_confirm_msg') ?>"
                                data-confirm-title="<?= _e('irm.combined.advance_confirm_title') ?>"
                                data-confirm-type="info">
                            <?= svg_icon('arrow-right') ?> <?= _e('irm.combined.btn_advance_phase') ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php else: ?>
        <div class="card irm-card-primary mb-lg">
            <div class="card-header">
                <h2 class="irm-heading-icon"><?= svg_icon('check-circle') ?> <?= _e('irm.combined.complete_banner_title') ?></h2>
            </div>
            <div class="card-body">
                <p class="mt-none"><?= _e('irm.combined.complete_banner_desc') ?></p>
                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/complete" class="form-actions-end">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('check-circle') ?> <?= _e('irm.combined.btn_complete_soll_soll') ?>
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($showBulkCol): ?>
<form id="irm-bulk-decide-form" method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/bulk-decide" class="card mb-lg irm-bulk-bar" data-irm-bulk-form>
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <div class="card-body irm-bulk-bar-inner">
        <div class="irm-bulk-bar-left">
            <label class="irm-bulk-select-all-label">
                <input type="checkbox" id="irm-bulk-select-all">
                <span><?= _e('irm.certification_show.bulk_select_all', ['count' => $bulkReviewableCount]) ?></span>
            </label>
            <span class="badge badge-info">
                <span data-irm-bulk-count>0</span> <?= _e('irm.certification_show.bulk_selected_suffix') ?>
            </span>
        </div>
        <div class="irm-bulk-bar-actions">
            <label class="sr-only" for="irm-bulk-comment"><?= _e('irm.certification_show.bulk_comment_label') ?></label>
            <input type="text"
                   id="irm-bulk-comment"
                   name="comment"
                   class="form-control form-control-sm irm-bulk-comment-input"
                   placeholder="<?= $isOverrideReview ? _e('irm.certification_show.override_comment_ph') : _e('irm.certification_show.bulk_comment_ph') ?>"
                   <?= $isOverrideReview ? 'required' : '' ?>>
            <button type="submit"
                    name="decision"
                    value="confirmed"
                    class="btn btn-sm btn-secondary"
                    data-irm-bulk-submit
                    data-confirm="<?= _e('irm.certification_show.bulk_confirm_approve') ?>"
                    data-confirm-type="info"
                    disabled>
                <?= svg_icon('check') ?> <?= _e('irm.certification_show.bulk_btn_confirm') ?>
            </button>
            <button type="submit"
                    name="decision"
                    value="revoked"
                    class="btn btn-sm btn-danger"
                    data-irm-bulk-submit
                    data-confirm="<?= _e('irm.certification_show.bulk_confirm_revoke') ?>"
                    disabled>
                <?= svg_icon('x') ?> <?= _e('irm.certification_show.bulk_btn_revoke') ?>
            </button>
        </div>
    </div>
</form>
<?php endif; ?>

<?php if ($isShowingSollIst): ?>
<div class="card irm-card-danger mb-lg" data-table-fullscreen-card="true" data-fs-key="irm_cert_unauthorized">
    <div class="card-header irm-header-danger">
        <h2 class="irm-heading-icon">
            <?= svg_icon('alert-octagon') ?> <?= _e('irm.certification_show.sec_unauthorized_heading', ['count' => count($unauthorizedItems)]) ?>
        </h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <?php if ($showBulkCol): ?>
                        <th class="irm-col-select">
                            <input type="checkbox" class="irm-section-select-all" aria-label="<?= _e('irm.certification_show.bulk_select_section_aria') ?>">
                        </th>
                    <?php endif; ?>
                    <th><?= _e('irm.certification_show.col_employee_account') ?></th>
                    <th><?= _e('irm.certification_show.col_target_entitlement') ?></th>
                    <th><?= _e('irm.common.col_status') ?></th>
                    <th><?= _e('irm.certification_show.col_decision') ?></th>
                    <th class="irm-col-actions-wide"><?= _e('irm.common.col_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($unauthorizedItems)): ?>
                    <tr>
                        <td colspan="<?= $showBulkCol ? 6 : 5 ?>" class="empty-cell">
                            <?= svg_icon('check-circle', ['class' => 'text-success']) ?> <?= _e('irm.certification_show.empty_unauthorized') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($unauthorizedItems as $item): ?>
                        <?php
                        $rowClass = match ($item->decision) {
                            \App\Enums\IrmDecision::REVOKED     => 'irm-row-revoked',
                            \App\Enums\IrmDecision::REGULARIZED => 'irm-row-regularized',
                            default                             => '',
                        };
                        ?>
                        <tr class="<?= e($rowClass) ?>">
                            <?php if ($showBulkCol): ?>
                                <td class="irm-col-select">
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING && $item->userId !== $currentUserId): ?>
                                        <input type="checkbox" class="irm-bulk-checkbox" name="item_ids[]" value="<?= (int) $item->id ?>" form="irm-bulk-decide-form" aria-label="<?= e((string) ($item->userName ?? '')) ?>">
                                    <?php else: ?>
                                        <span class="text-muted">–</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted irm-subtext"><?= e($item->userEmail) ?></div>
                            </td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono irm-code-sm"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge badge-danger"><?= e($item->deltaStatus->label()) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= e($item->decision->badgeClass()) ?>">
                                    <?= e($item->decision->label()) ?>
                                </span>
                                <?php if ($item->isAutoResolved): ?>
                                    <span class="badge badge-info"><?= _e('irm.combined.badge_auto_resolved') ?></span>
                                <?php endif; ?>
                                <?php if ($item->isOverride): ?>
                                    <span class="badge badge-warning"><?= _e('irm.certification_show.override_badge') ?></span>
                                <?php endif; ?>
                                <?php if ($item->comment): ?>
                                    <div class="text-muted irm-subtext-xs">
                                        <em><?= e($item->comment) ?></em>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview && $item->userId !== $currentUserId): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <div class="action-group">
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="hidden" name="decision" value="revoked">
                                                <?php if ($isOverrideReview): ?>
                                                    <input type="text" name="comment" class="form-control irm-input-xs" placeholder="<?= _e('irm.certification_show.override_comment_ph') ?>" required>
                                                <?php endif; ?>
                                                <button type="submit" class="btn btn-xs btn-danger" title="<?= _e('irm.certification_show.btn_revoke_title') ?>">
                                                    <?= svg_icon('x') ?> <?= _e('irm.certification_show.btn_revoke') ?>
                                                </button>
                                            </form>

                                            <button type="button" class="btn btn-xs btn-outline" data-irm-regularize-toggle="<?= (int) $item->id ?>" title="<?= _e('irm.certification_show.btn_regularize_title') ?>">
                                                <?= svg_icon('shield') ?> <?= _e('irm.certification_show.btn_regularize') ?>
                                            </button>
                                        </div>

                                        <div id="regularize_form_<?= (int) $item->id ?>" class="irm-regularize-panel is-hidden">
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/regularize">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">

                                                <div class="irm-regularize-title">
                                                    <?= _e('irm.certification_show.regularize_panel_title') ?>
                                                </div>
                                                <div class="irm-regularize-grid">
                                                    <div>
                                                        <label for="reg_valid_until_<?= (int) $item->id ?>" class="irm-label-xs"><?= _e('irm.certification_show.regularize_valid_until') ?></label>
                                                        <input type="date" id="reg_valid_until_<?= (int) $item->id ?>" name="valid_until" class="form-control irm-input-xs" value="<?= e(date('Y-m-d', strtotime('+6 months'))) ?>">
                                                    </div>
                                                    <div>
                                                        <label for="reg_justification_<?= (int) $item->id ?>" class="irm-label-xs"><?= _e('irm.certification_show.regularize_justification') ?></label>
                                                        <input type="text" id="reg_justification_<?= (int) $item->id ?>" name="justification" class="form-control irm-input-xs" placeholder="<?= _e('irm.certification_show.regularize_justification_ph') ?>" required>
                                                    </div>
                                                    <div>
                                                        <button type="submit" class="btn btn-xs btn-secondary">
                                                            <?= _e('irm.certification_show.btn_regularize') ?>
                                                        </button>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" title="<?= _e('irm.certification_show.btn_reset_decision_title') ?>">
                                                <?= svg_icon('rotate-ccw') ?> <?= _e('irm.common.btn_reset') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($unauthorizedItems);
    $tableFooterKey = 'irm_cert_unauthorized';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</div>

<div class="card irm-card-danger mb-lg" data-table-fullscreen-card="true" data-fs-key="irm_cert_orphan">
    <div class="card-header irm-header-danger">
        <h2 class="irm-heading-icon">
            <?= svg_icon('user-x') ?> <?= _e('irm.certification_show.sec_orphan_heading', ['count' => count($orphanItems)]) ?>
        </h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <?php if ($showBulkCol): ?>
                        <th class="irm-col-select">
                            <input type="checkbox" class="irm-section-select-all" aria-label="<?= _e('irm.certification_show.bulk_select_section_aria') ?>">
                        </th>
                    <?php endif; ?>
                    <th><?= _e('irm.certification_show.col_orphan_account') ?></th>
                    <th><?= _e('irm.certification_show.col_entitlement_role') ?></th>
                    <th><?= _e('irm.certification_show.col_delta_status') ?></th>
                    <th><?= _e('irm.certification_show.col_decision') ?></th>
                    <th class="irm-col-actions"><?= _e('irm.common.col_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orphanItems)): ?>
                    <tr>
                        <td colspan="<?= $showBulkCol ? 6 : 5 ?>" class="empty-cell"><?= _e('irm.certification_show.empty_orphan') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($orphanItems as $item): ?>
                        <tr class="<?= $item->decision === \App\Enums\IrmDecision::REVOKED ? 'irm-row-revoked' : '' ?>">
                            <?php if ($showBulkCol): ?>
                                <td class="irm-col-select">
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING && $item->userId !== $currentUserId): ?>
                                        <input type="checkbox" class="irm-bulk-checkbox" name="item_ids[]" value="<?= (int) $item->id ?>" form="irm-bulk-decide-form" aria-label="<?= e((string) ($item->userName ?? '')) ?>">
                                    <?php else: ?>
                                        <span class="text-muted">–</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td>
                                <code class="text-mono"><?= e($item->userName) ?></code>
                                <?php if ($item->targetAccountName): ?>
                                    <div class="text-muted irm-subtext"><?= e($item->targetAccountName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <code class="text-mono"><?= e($item->entitlementIdentifier) ?></code>
                            </td>
                            <td>
                                <span class="badge badge-danger"><?= e($item->deltaStatus->label()) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= e($item->decision->badgeClass()) ?>">
                                    <?= e($item->decision->label()) ?>
                                </span>
                                <?php if ($item->isOverride): ?>
                                    <span class="badge badge-warning"><?= _e('irm.certification_show.override_badge') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview && $item->userId !== $currentUserId): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="revoked">
                                            <?php if ($isOverrideReview): ?>
                                                <input type="text" name="comment" class="form-control irm-input-xs" placeholder="<?= _e('irm.certification_show.override_comment_ph') ?>" required>
                                            <?php endif; ?>
                                            <button type="submit" class="btn btn-xs btn-danger" title="<?= _e('irm.certification_show.btn_cleanup_title') ?>">
                                                <?= svg_icon('trash') ?> <?= _e('irm.certification_show.btn_cleanup') ?>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" title="<?= _e('irm.certification_show.btn_reset_decision_title') ?>">
                                                <?= svg_icon('rotate-ccw') ?> <?= _e('irm.common.btn_reset') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($orphanItems);
    $tableFooterKey = 'irm_cert_orphan';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</div>

<div class="card irm-card-warning mb-lg" data-table-fullscreen-card="true" data-fs-key="irm_cert_missing">
    <div class="card-header irm-header-warning">
        <h2 class="irm-heading-icon">
            <?= svg_icon('help-circle') ?> <?= _e('irm.certification_show.sec_missing_heading', ['count' => count($missingItems)]) ?>
        </h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <?php if ($showBulkCol): ?>
                        <th class="irm-col-select">
                            <input type="checkbox" class="irm-section-select-all" aria-label="<?= _e('irm.certification_show.bulk_select_section_aria') ?>">
                        </th>
                    <?php endif; ?>
                    <th><?= _e('irm.common.col_employee') ?></th>
                    <th><?= _e('irm.certification_show.col_target_right') ?></th>
                    <th><?= _e('irm.certification_show.col_delta_status') ?></th>
                    <th><?= _e('irm.certification_show.col_decision') ?></th>
                    <th class="irm-col-actions"><?= _e('irm.common.col_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($missingItems)): ?>
                    <tr>
                        <td colspan="<?= $showBulkCol ? 6 : 5 ?>" class="empty-cell"><?= _e('irm.certification_show.empty_missing') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($missingItems as $item): ?>
                        <tr>
                            <?php if ($showBulkCol): ?>
                                <td class="irm-col-select">
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING && $item->userId !== $currentUserId): ?>
                                        <input type="checkbox" class="irm-bulk-checkbox" name="item_ids[]" value="<?= (int) $item->id ?>" form="irm-bulk-decide-form" aria-label="<?= e((string) ($item->userName ?? '')) ?>">
                                    <?php else: ?>
                                        <span class="text-muted">–</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted irm-subtext"><?= e($item->userEmail) ?></div>
                            </td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono irm-code-sm"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge badge-warning"><?= e($item->deltaStatus->label()) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= e($item->decision->badgeClass()) ?>">
                                    <?= e($item->decision->label()) ?>
                                </span>
                                <?php if ($item->isOverride): ?>
                                    <span class="badge badge-warning"><?= _e('irm.certification_show.override_badge') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview && $item->userId !== $currentUserId): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="confirmed">
                                            <?php if ($isOverrideReview): ?>
                                                <input type="text" name="comment" class="form-control irm-input-xs" placeholder="<?= _e('irm.certification_show.override_comment_ph') ?>" required>
                                            <?php endif; ?>
                                            <button type="submit" class="btn btn-xs btn-secondary" title="<?= _e('irm.certification_show.btn_acknowledge_title') ?>">
                                                <?= svg_icon('check') ?> <?= _e('irm.certification_show.btn_confirm') ?>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" title="<?= _e('irm.certification_show.btn_reset_decision_title') ?>">
                                                <?= svg_icon('rotate-ccw') ?> <?= _e('irm.common.btn_reset') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($missingItems);
    $tableFooterKey = 'irm_cert_missing';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</div>

<?php $conformRows = isset($conformItemsPaged) && is_array($conformItemsPaged) ? $conformItemsPaged : $conformItems; ?>
<div id="cert-sec-conform" class="card irm-card-success mb-lg" data-table-fullscreen-card="true" data-fs-key="cert-sec-conform">
    <div class="card-header irm-header-success">
        <h2 class="irm-heading-icon">
            <?= svg_icon('check-circle') ?> <?= _e('irm.certification_show.sec_conform_heading', ['count' => count($conformItems)]) ?>
        </h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <?php if ($showBulkCol): ?>
                        <th class="irm-col-select">
                            <input type="checkbox" class="irm-section-select-all" aria-label="<?= _e('irm.certification_show.bulk_select_section_aria') ?>">
                        </th>
                    <?php endif; ?>
                    <th><?= _e('irm.common.col_employee') ?></th>
                    <th><?= _e('irm.common.col_entitlement') ?></th>
                    <th><?= _e('irm.common.col_risk') ?></th>
                    <th><?= _e('irm.certification_show.col_decision') ?></th>
                    <th class="irm-col-actions"><?= _e('irm.common.col_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($conformRows)): ?>
                    <tr>
                        <td colspan="<?= $showBulkCol ? 6 : 5 ?>" class="empty-cell"><?= _e('irm.certification_show.empty_conform') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($conformRows as $item): ?>
                        <?php
                        $conformRowClass = match ($item->decision) {
                            \App\Enums\IrmDecision::REVOKED   => 'irm-row-revoked',
                            \App\Enums\IrmDecision::CONFIRMED => 'irm-row-confirmed',
                            default                           => '',
                        };
                        ?>
                        <tr class="<?= e($conformRowClass) ?>">
                            <?php if ($showBulkCol): ?>
                                <td class="irm-col-select">
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING && $item->userId !== $currentUserId): ?>
                                        <input type="checkbox" class="irm-bulk-checkbox" name="item_ids[]" value="<?= (int) $item->id ?>" form="irm-bulk-decide-form" aria-label="<?= e((string) ($item->userName ?? '')) ?>">
                                    <?php else: ?>
                                        <span class="text-muted">–</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted irm-subtext"><?= e($item->userEmail) ?></div>
                            </td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono irm-code-sm"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge <?= e($item->riskLevel?->badgeClass() ?? 'badge-neutral') ?>">
                                    <?= e($item->riskLevel?->label() ?? '–') ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= e($item->decision->badgeClass()) ?>">
                                    <?= e($item->decision->label()) ?>
                                </span>
                                <?php if ($item->isAutoResolved): ?>
                                    <span class="badge badge-info"><?= _e('irm.combined.badge_auto_resolved') ?></span>
                                <?php endif; ?>
                                <?php if ($item->isOverride): ?>
                                    <span class="badge badge-warning"><?= _e('irm.certification_show.override_badge') ?></span>
                                <?php endif; ?>
                                <?php if ($item->comment): ?>
                                    <div class="text-muted irm-subtext-xs"><em><?= e($item->comment) ?></em></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview && $item->userId !== $currentUserId): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <?php if ($isOverrideReview): ?>
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="action-group">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="text" name="comment" class="form-control irm-input-xs" placeholder="<?= _e('irm.certification_show.override_comment_ph') ?>" required>
                                                <button type="submit" name="decision" value="confirmed" class="btn btn-xs btn-secondary"><?= svg_icon('check') ?> <?= _e('irm.certification_show.btn_confirm') ?></button>
                                                <button type="submit" name="decision" value="revoked" class="btn btn-xs btn-danger"><?= svg_icon('x') ?> <?= _e('irm.certification_show.btn_revoke') ?></button>
                                            </form>
                                        <?php else: ?>
                                            <div class="action-group">
                                                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                    <input type="hidden" name="decision" value="confirmed">
                                                    <button type="submit" class="btn btn-xs btn-secondary"><?= svg_icon('check') ?> <?= _e('irm.certification_show.btn_confirm') ?></button>
                                                </form>
                                                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                    <input type="hidden" name="decision" value="revoked">
                                                    <button type="submit" class="btn btn-xs btn-danger"><?= svg_icon('x') ?> <?= _e('irm.certification_show.btn_revoke') ?></button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" title="<?= _e('irm.certification_show.btn_reset_decision_title') ?>">
                                                <?= svg_icon('rotate-ccw') ?> <?= _e('irm.common.btn_reset') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $pagination = $conformPagination ?? null;
    $paginationItemCount = count($conformRows);
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<?php if ($isCombined): ?>
<details class="irm-phase-protocol-details mb-lg">
    <summary>
        <span class="irm-heading-icon">
            <?= svg_icon('lock') ?>
            <?= _e('irm.combined.phase1_protocol_summary', ['count' => count($phase1Items)]) ?>
        </span>
        <?php if ($campaign->phase1CompletedAt !== null): ?>
            <span class="badge badge-success">
                <?= _e('irm.combined.phase1_completed_meta', ['datetime' => format_datetime($campaign->phase1CompletedAt)]) ?>
                <?php if ($phase1CompletedByName !== null && $phase1CompletedByName !== ''): ?>
                    (<?= e($phase1CompletedByName) ?>)
                <?php endif; ?>
            </span>
        <?php endif; ?>
    </summary>
    <div class="card-body">
        <?php if ($campaign->zeroSollJustification !== null && $campaign->zeroSollJustification !== ''): ?>
            <p class="mt-none">
                <strong><?= _e('irm.combined.zero_soll_confirmed_label') ?></strong>
                <?= e($campaign->zeroSollJustification) ?>
            </p>
        <?php endif; ?>
        <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="irm_cert_phase1_protocol" data-fs-title="<?= _e('irm.combined.phase1_protocol_summary', ['count' => count($phase1Items)]) ?>">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th><?= _e('irm.common.col_employee') ?></th>
                        <th><?= _e('irm.common.col_entitlement') ?></th>
                        <th><?= _e('irm.certification_show.col_source_position') ?></th>
                        <th><?= _e('irm.certification_show.col_decision') ?></th>
                        <th><?= _e('irm.certification_show.csv_col_decided_at') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($phase1Items)): ?>
                        <tr>
                            <td colspan="5" class="empty-cell"><?= _e('irm.certification_show.empty_standard') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($phase1Items as $p1): ?>
                            <tr>
                                <td>
                                    <strong><?= e($p1->userName) ?></strong>
                                    <div class="text-muted irm-subtext"><?= e($p1->userEmail) ?></div>
                                </td>
                                <td>
                                    <strong><?= e($p1->entitlementName) ?></strong>
                                    <div><code class="text-mono irm-code-sm"><?= e($p1->entitlementIdentifier) ?></code></div>
                                </td>
                                <td><?= e($p1->sourcePositionName ?? ($p1->assignmentType?->label() ?? '–')) ?></td>
                                <td>
                                    <span class="badge <?= e($p1->decision->badgeClass()) ?>"><?= e($p1->decision->label()) ?></span>
                                    <?php if ($p1->isCapturedInReview): ?>
                                        <span class="badge badge-info"><?= _e('irm.combined.badge_captured_in_review') ?></span>
                                    <?php endif; ?>
                                    <?php if ($p1->comment): ?>
                                        <div class="text-muted irm-subtext-xs"><em><?= e($p1->comment) ?></em></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= $p1->decidedAt !== null ? e(format_datetime($p1->decidedAt)) : '–' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($phase1Items);
        $tableFooterKey = 'irm_cert_phase1_protocol';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
        </div>
    </div>
</details>
<?php endif; ?>

<?php else: ?>
<?php if (!empty($ciPositionEntitlements)): ?>
<div class="card mb-lg">
    <div class="card-header">
        <h2 class="irm-heading-icon">
            <?= svg_icon('layers') ?> <?= _e('irm.combined.position_blueprints_heading', ['count' => count($ciPositionEntitlements)]) ?>
        </h2>
    </div>
    <div class="card-body">
        <div class="irm-badge-group">
            <?php foreach ($ciPositionEntitlements as $pe): ?>
                <span class="badge badge-neutral">
                    <?= e($pe['position_name']) ?> (<?= e($pe['position_code']) ?>): <?= e($pe['entitlement_name']) ?>
                </span>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="card irm-card-warning mb-lg" data-table-fullscreen-card="true" data-fs-key="irm_cert_exceptions">
    <div class="card-header irm-header-warning">
        <h2 class="irm-heading-icon">
            <?= svg_icon('warning', ['class' => 'text-warning']) ?> <?= _e('irm.certification_show.sec_exceptions_heading', ['count' => count($exceptionItems)]) ?>
        </h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <?php if ($showBulkCol): ?>
                        <th class="irm-col-select">
                            <input type="checkbox" class="irm-section-select-all" aria-label="<?= _e('irm.certification_show.bulk_select_section_aria') ?>">
                        </th>
                    <?php endif; ?>
                    <th><?= _e('irm.common.col_employee') ?></th>
                    <th><?= _e('irm.certification_show.col_special_entitlement') ?></th>
                    <th><?= _e('irm.common.col_risk') ?></th>
                    <th><?= _e('irm.common.col_valid_until') ?></th>
                    <th><?= _e('irm.certification_show.col_decision') ?></th>
                    <th class="irm-col-actions"><?= _e('irm.certification_show.col_review_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($exceptionItems)): ?>
                    <tr>
                        <td colspan="<?= $showBulkCol ? 7 : 6 ?>" class="empty-cell"><?= _e('irm.certification_show.empty_exceptions') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($exceptionItems as $item): ?>
                        <?php
                        $excRowClass = match ($item->decision) {
                            \App\Enums\IrmDecision::REVOKED   => 'irm-row-revoked',
                            \App\Enums\IrmDecision::CONFIRMED => 'irm-row-confirmed',
                            default                           => '',
                        };
                        ?>
                        <tr class="<?= e($excRowClass) ?>">
                            <?php if ($showBulkCol): ?>
                                <td class="irm-col-select">
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING && $item->userId !== $currentUserId): ?>
                                        <input type="checkbox" class="irm-bulk-checkbox" name="item_ids[]" value="<?= (int) $item->id ?>" form="irm-bulk-decide-form" aria-label="<?= e((string) ($item->userName ?? '')) ?>">
                                    <?php else: ?>
                                        <span class="text-muted">–</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted irm-subtext"><?= e($item->userEmail) ?></div>
                            </td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono irm-code-sm"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge <?= e($item->riskLevel?->badgeClass() ?? 'badge-neutral') ?>">
                                    <?= e($item->riskLevel?->label() ?? '–') ?>
                                </span>
                            </td>
                            <td><?= e($item->validUntil ?? __('irm.common.unlimited')) ?></td>
                            <td>
                                <span class="badge <?= e($item->decision->badgeClass()) ?>">
                                    <?= e($item->decision->label()) ?>
                                </span>
                                <?php if ($item->isCapturedInReview): ?>
                                    <span class="badge badge-info"><?= _e('irm.combined.badge_captured_in_review') ?></span>
                                <?php endif; ?>
                                <?php if ($item->isOverride): ?>
                                    <span class="badge badge-warning"><?= _e('irm.certification_show.override_badge') ?></span>
                                <?php endif; ?>
                                <?php if ($item->comment): ?>
                                    <div class="text-muted irm-subtext-xs"><?= e($item->comment) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview && $item->userId !== $currentUserId): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <?php if ($isOverrideReview): ?>
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="action-group">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="text" name="comment" class="form-control irm-input-xs" placeholder="<?= _e('irm.certification_show.override_comment_ph') ?>" required>
                                                <button type="submit" name="decision" value="confirmed" class="btn btn-xs btn-secondary" title="<?= _e('irm.certification_show.btn_confirm_access_title') ?>"><?= svg_icon('check') ?> <?= _e('irm.certification_show.btn_confirm') ?></button>
                                                <button type="submit" name="decision" value="revoked" class="btn btn-xs btn-danger" title="<?= _e('irm.certification_show.btn_revoke_access_title') ?>"><?= svg_icon('x') ?> <?= _e('irm.certification_show.btn_revoke') ?></button>
                                            </form>
                                        <?php else: ?>
                                            <div class="action-group">
                                                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                    <input type="hidden" name="decision" value="confirmed">
                                                    <button type="submit" class="btn btn-xs btn-secondary" title="<?= _e('irm.certification_show.btn_confirm_access_title') ?>"><?= svg_icon('check') ?> <?= _e('irm.certification_show.btn_confirm') ?></button>
                                                </form>
                                                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                    <input type="hidden" name="decision" value="revoked">
                                                    <button type="submit" class="btn btn-xs btn-danger" title="<?= _e('irm.certification_show.btn_revoke_access_title') ?>"><?= svg_icon('x') ?> <?= _e('irm.certification_show.btn_revoke') ?></button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" title="<?= _e('irm.certification_show.btn_reset_decision_title') ?>">
                                                <?= svg_icon('rotate-ccw') ?> <?= _e('irm.common.btn_reset') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($exceptionItems);
    $tableFooterKey = 'irm_cert_exceptions';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</div>

<?php $standardRows = isset($standardItemsPaged) && is_array($standardItemsPaged) ? $standardItemsPaged : $standardItems; ?>
<div id="cert-sec-standard" class="card" data-table-fullscreen-card="true" data-fs-key="cert-sec-standard">
    <div class="card-header">
        <h2><?= _e('irm.certification_show.sec_standard_heading', ['count' => count($standardItems)]) ?></h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <?php if ($showBulkCol): ?>
                        <th class="irm-col-select">
                            <input type="checkbox" class="irm-section-select-all" aria-label="<?= _e('irm.certification_show.bulk_select_section_aria') ?>">
                        </th>
                    <?php endif; ?>
                    <th><?= _e('irm.common.col_employee') ?></th>
                    <th><?= _e('irm.certification_show.col_source_position') ?></th>
                    <th><?= _e('irm.certification_show.col_standard_entitlement') ?></th>
                    <th><?= _e('irm.common.col_risk') ?></th>
                    <th><?= _e('irm.certification_show.col_decision') ?></th>
                    <th class="irm-col-actions"><?= _e('irm.certification_show.col_review_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($standardRows)): ?>
                    <tr>
                        <td colspan="<?= $showBulkCol ? 7 : 6 ?>" class="empty-cell"><?= _e('irm.certification_show.empty_standard') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($standardRows as $item): ?>
                        <?php
                        $stdRowClass = match ($item->decision) {
                            \App\Enums\IrmDecision::REVOKED   => 'irm-row-revoked',
                            \App\Enums\IrmDecision::CONFIRMED => 'irm-row-confirmed',
                            default                           => '',
                        };
                        ?>
                        <tr class="<?= e($stdRowClass) ?>">
                            <?php if ($showBulkCol): ?>
                                <td class="irm-col-select">
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING && $item->userId !== $currentUserId): ?>
                                        <input type="checkbox" class="irm-bulk-checkbox" name="item_ids[]" value="<?= (int) $item->id ?>" form="irm-bulk-decide-form" aria-label="<?= e((string) ($item->userName ?? '')) ?>">
                                    <?php else: ?>
                                        <span class="text-muted">–</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted irm-subtext"><?= e($item->userEmail) ?></div>
                            </td>
                            <td><?= e($item->sourcePositionName ?? '–') ?></td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono irm-code-sm"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge <?= e($item->riskLevel?->badgeClass() ?? 'badge-neutral') ?>">
                                    <?= e($item->riskLevel?->label() ?? '–') ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= e($item->decision->badgeClass()) ?>">
                                    <?= e($item->decision->label()) ?>
                                </span>
                                <?php if ($item->isCapturedInReview): ?>
                                    <span class="badge badge-info"><?= _e('irm.combined.badge_captured_in_review') ?></span>
                                <?php endif; ?>
                                <?php if ($item->isOverride): ?>
                                    <span class="badge badge-warning"><?= _e('irm.certification_show.override_badge') ?></span>
                                <?php endif; ?>
                                <?php if ($item->comment): ?>
                                    <div class="text-muted irm-subtext-xs"><?= e($item->comment) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview && $item->userId !== $currentUserId): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <?php if ($isOverrideReview): ?>
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="action-group">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="text" name="comment" class="form-control irm-input-xs" placeholder="<?= _e('irm.certification_show.override_comment_ph') ?>" required>
                                                <button type="submit" name="decision" value="confirmed" class="btn btn-xs btn-secondary"><?= svg_icon('check') ?> <?= _e('irm.certification_show.btn_confirm') ?></button>
                                                <button type="submit" name="decision" value="revoked" class="btn btn-xs btn-danger"><?= svg_icon('x') ?> <?= _e('irm.certification_show.btn_revoke') ?></button>
                                            </form>
                                        <?php else: ?>
                                            <div class="action-group">
                                                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                    <input type="hidden" name="decision" value="confirmed">
                                                    <button type="submit" class="btn btn-xs btn-secondary"><?= svg_icon('check') ?> <?= _e('irm.certification_show.btn_confirm') ?></button>
                                                </form>
                                                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                    <input type="hidden" name="decision" value="revoked">
                                                    <button type="submit" class="btn btn-xs btn-danger"><?= svg_icon('x') ?> <?= _e('irm.certification_show.btn_revoke') ?></button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" title="<?= _e('irm.certification_show.btn_reset_decision_title') ?>">
                                                <?= svg_icon('rotate-ccw') ?> <?= _e('irm.common.btn_reset') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $pagination = $standardPagination ?? null;
    $paginationItemCount = count($standardRows);
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>
<?php endif; ?>

<?php if ($canReview && $isInPhase1): ?>
<?php
$selfPositionIdsJson = (string) json_encode(array_values(array_map('intval', $selfPositionIds ?? [])));
$ciAmStatus = $ciAccessManagerStatus ?? ['configured' => false, 'distinct_user_id' => null, 'is_same_as_actor' => false];
?>
<div id="modal-capture-soll" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('irm.combined.modal_capture_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-capture-soll" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="POST"
              action="/irm/certification/<?= (int) $campaign->id ?>/capture-soll"
              class="form-stack"
              data-irm-capture-soll-form="true"
              data-current-user-id="<?= (int) $currentUserId ?>"
              data-self-position-ids="<?= e($selfPositionIdsJson) ?>"
              data-allow-self-grant="<?= !empty($allowBusinessOwnerSelfGrant) ? '1' : '0' ?>"
              data-am-configured="<?= !empty($ciAmStatus['configured']) ? '1' : '0' ?>"
              data-am-distinct="<?= ($ciAmStatus['distinct_user_id'] ?? null) !== null ? '1' : '0' ?>">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

            <div class="form-group mb-none">
                <label><?= _e('irm.combined.capture_recipient_type') ?></label>
                <div class="irm-radio-group">
                    <label class="irm-radio-option">
                        <input type="radio" name="recipient_type" value="position" checked>
                        <span><?= _e('irm.combined.capture_recipient_position') ?></span>
                    </label>
                    <label class="irm-radio-option">
                        <input type="radio" name="recipient_type" value="user">
                        <span><?= _e('irm.combined.capture_recipient_user') ?></span>
                    </label>
                </div>
            </div>

            <div class="form-group mb-none" data-capture-position-group="true">
                <label for="capture_position_id"><?= _e('irm.combined.capture_field_position') ?></label>
                <select id="capture_position_id" name="target_position_id" class="form-control" data-capture-position-select="true" required>
                    <option value=""><?= _e('irm.combined.capture_select_position') ?></option>
                    <?php foreach ($positions as $pos): ?>
                        <option value="<?= (int) $pos->id ?>">
                            <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none is-hidden" data-capture-user-group="true">
                <label for="capture_user_id"><?= _e('irm.combined.capture_field_user') ?></label>
                <select id="capture_user_id" name="target_user_id" class="form-control" data-capture-user-select="true">
                    <option value=""><?= _e('irm.combined.capture_select_user') ?></option>
                    <?php foreach ($activeUsers as $u): ?>
                        <option value="<?= (int) $u->id ?>">
                            <?= e($u->fullName()) ?> (<?= e($u->username) ?>)<?= $u->id === $currentUserId ? ' – ' . _e('irm.self_grant.option_self_suffix') : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="capture_entitlement_id"><?= _e('irm.combined.capture_field_entitlement') ?></label>
                <?php if (empty($ciEntitlements)): ?>
                    <p class="text-muted mb-none"><?= _e('irm.combined.capture_no_entitlements_hint') ?></p>
                <?php else: ?>
                    <select id="capture_entitlement_id" name="entitlement_id" class="form-control" required>
                        <option value=""><?= _e('irm.combined.capture_select_entitlement') ?></option>
                        <?php foreach ($ciEntitlements as $ent): ?>
                            <option value="<?= (int) $ent->id ?>">
                                <?= e($ent->name) ?> (<?= e($ent->identifier) ?>) [<?= e($ent->riskLevel->label()) ?>]
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>

            <div class="form-group mb-none">
                <label for="capture_provision_mode"><?= _e('irm.combined.capture_field_provision_mode') ?></label>
                <select id="capture_provision_mode" name="provision_mode" class="form-control" data-capture-provision-select="true" required>
                    <?php foreach ($provisionModes as $pm): ?>
                        <option value="<?= e($pm->value) ?>"><?= e($pm->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div id="capture-soll-self-notice" class="alert alert-warning irm-special-rights-alert is-hidden" role="status" aria-live="polite">
                <?= svg_icon('warning', ['class' => 'irm-alert-icon']) ?>
                <div id="capture-soll-self-notice-text"></div>
            </div>

            <div class="form-group mb-none is-hidden" data-capture-valid-until-group="true">
                <label for="capture_valid_until"><?= _e('irm.combined.capture_field_valid_until') ?></label>
                <input type="date" id="capture_valid_until" name="valid_until" class="form-control">
                <small class="text-muted"><?= _e('irm.combined.capture_field_valid_until_hint') ?></small>
            </div>

            <div class="form-group mb-none">
                <label for="capture_justification"><?= _e('irm.combined.capture_field_justification') ?></label>
                <textarea id="capture_justification" name="justification" class="form-control" rows="2" required minlength="5"
                          placeholder="<?= _e('irm.combined.capture_field_justification_ph') ?>"></textarea>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-capture-soll"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary" data-capture-submit-btn="true" <?= empty($ciEntitlements) ? 'disabled' : '' ?>>
                    <?= svg_icon('plus') ?> <?= _e('irm.combined.capture_btn_submit') ?>
                </button>
            </div>
        </form>
    </div>
</div>

<div id="modal-add-ci-entitlement" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('irm.combined.modal_add_entitlement_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-add-ci-entitlement" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/add-entitlement" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

            <div class="form-group mb-none">
                <label for="add_ent_name"><?= _e('irm.entitlements.field_name') ?></label>
                <input type="text" id="add_ent_name" name="name" class="form-control" required placeholder="<?= _e('irm.entitlements.field_name_ph') ?>">
            </div>

            <div class="form-group mb-none">
                <label for="add_ent_identifier"><?= _e('irm.entitlements.field_identifier') ?></label>
                <input type="text" id="add_ent_identifier" name="identifier" class="form-control text-mono" required placeholder="<?= _e('irm.entitlements.field_identifier_ph') ?>">
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="add_ent_risk"><?= _e('irm.common.col_risk_level') ?></label>
                    <select id="add_ent_risk" name="risk_level" class="form-control" required>
                        <?php foreach ($riskLevels as $rl): ?>
                            <option value="<?= e($rl->value) ?>"><?= e($rl->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="add_ent_prov_type"><?= _e('irm.common.col_provisioning_type') ?></label>
                    <select id="add_ent_prov_type" name="provisioning_type" class="form-control" required>
                        <?php foreach ($provisioningTypes as $pt): ?>
                            <option value="<?= e($pt->value) ?>" <?= $pt === \App\Enums\IrmProvisioningType::MANUAL_TICKET ? 'selected' : '' ?>>
                                <?= e($pt->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="add_ent_target"><?= _e('irm.entitlements.field_target') ?></label>
                <input type="text" id="add_ent_target" name="provisioning_target" class="form-control" placeholder="<?= _e('irm.entitlements.field_target_ph') ?>">
            </div>

            <div class="form-group mb-none">
                <label for="add_ent_desc"><?= _e('irm.entitlements.field_description') ?></label>
                <textarea id="add_ent_desc" name="description" class="form-control" rows="2"></textarea>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-add-ci-entitlement"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('irm.common.btn_create') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
</div>
