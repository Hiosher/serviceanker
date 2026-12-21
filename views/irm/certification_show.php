<?php
declare(strict_types=1);

/**
 * @var \App\Models\IrmCertificationCampaign $campaign
 * @var list<\App\Models\IrmCertificationItem> $items
 * @var int $currentUserId
 * @var bool|null $canReviewCampaign
 * @var bool|null $isOverrideReviewer
 */
$canReview = isset($canReviewCampaign)
    ? (bool) $canReviewCampaign
    : ($campaign->reviewerId === $currentUserId
        && $campaign->status === \App\Enums\IrmCampaignStatus::ACTIVE
        && !is_revisor());
$isOverrideReview = !empty($isOverrideReviewer);
$canExportCsv     = !empty($canExportCsv);

$bulkReviewableCount = 0;
if ($canReview) {
    foreach ($items as $item) {
        if ($item->decision === \App\Enums\IrmDecision::PENDING && $item->userId !== $currentUserId) {
            $bulkReviewableCount++;
        }
    }
}
$showBulkCol = $canReview && $bulkReviewableCount > 0;

$isSollIst = ($campaign->campaignType === \App\Enums\IrmCampaignType::SOLL_IST);

$unauthorizedItems = [];
$orphanItems = [];
$missingItems = [];
$conformItems = [];

$standardItems = [];
$exceptionItems = [];

if ($isSollIst) {
    foreach ($items as $item) {
        match ($item->deltaStatus) {
            \App\Enums\IrmDeltaStatus::UNAUTHORIZED => $unauthorizedItems[] = $item,
            \App\Enums\IrmDeltaStatus::ORPHAN       => $orphanItems[]       = $item,
            \App\Enums\IrmDeltaStatus::MISSING      => $missingItems[]      = $item,
            \App\Enums\IrmDeltaStatus::CONFORM      => $conformItems[]      = $item,
        };
    }
} else {
    foreach ($items as $item) {
        if ($item->assignmentType === \App\Enums\IrmAssignmentType::DIRECT_EXCEPTION) {
            $exceptionItems[] = $item;
        } else {
            $standardItems[] = $item;
        }
    }
}
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/irm/certification" class="btn btn-sm btn-outline">
            <?= svg_icon('arrow-left') ?> <?= _e('irm.certification_show.btn_back') ?>
        </a>
    </div>
    <div class="action-group">
        <span class="badge <?= e($campaign->campaignType->badgeClass()) ?>"><?= e($campaign->campaignType->label()) ?></span>
        <span class="badge <?= e($campaign->status->badgeClass()) ?>"><?= e($campaign->status->label()) ?></span>
        <span class="text-muted"><?= _e('irm.certification_show.deadline_label') ?> <strong><?= e($campaign->deadline) ?></strong></span>
        <?php if ($canExportCsv): ?>
            <a href="/irm/certification/<?= (int) $campaign->id ?>/export" class="btn btn-sm btn-outline">
                <?= svg_icon('download') ?> <?= _e('irm.certification_show.btn_export_csv') ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($campaign->status === \App\Enums\IrmCampaignStatus::COMPLETED): ?>
    <div class="alert alert-success irm-special-rights-alert mb-lg">
        <?= svg_icon('check-circle', ['class' => 'irm-alert-icon-lg']) ?>
        <div>
            <strong><?= _e('irm.certification_show.completed_title') ?></strong><br>
            <span><?= _e('irm.certification_show.completed_desc') ?></span>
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
                        'reviewed' => $campaign->totalItems - $campaign->pendingItems,
                        'total'    => $campaign->totalItems,
                    ]) ?>
                </div>
                <small class="text-muted"><?= _e('irm.certification_show.progress_pending', ['count' => $campaign->pendingItems]) ?></small>
            </div>
        </div>
    </div>

    <?php if ($showBulkCol): ?>
<form id="irm-bulk-decide-form" method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/bulk-decide" class="card mb-lg irm-bulk-bar" data-irm-bulk-form>
    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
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

<?php if ($isSollIst): ?>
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

<?php if ($showBulkCol): ?>
<form id="irm-bulk-decide-form" method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/bulk-decide" class="card mb-lg irm-bulk-bar" data-irm-bulk-form>
    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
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

<?php if ($isSollIst): ?>
<div class="card irm-card-danger mb-lg">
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
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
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

                                        <div id="regularize_form_<?= (int) $item->id ?>" class="irm-regularize-panel d-none">
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/regularize">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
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
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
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
</div>

<div class="card irm-card-danger mb-lg">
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
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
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
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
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
</div>

<div class="card irm-card-warning mb-lg">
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
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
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
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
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
</div>

<div class="card irm-card-success">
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
                <?php if (empty($conformItems)): ?>
                    <tr>
                        <td colspan="<?= $showBulkCol ? 6 : 5 ?>" class="empty-cell"><?= _e('irm.certification_show.empty_conform') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($conformItems as $item): ?>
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
                                <?php if ($item->isOverride): ?>
                                    <span class="badge badge-warning"><?= _e('irm.certification_show.override_badge') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview && $item->userId !== $currentUserId): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <?php if ($isOverrideReview): ?>
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="action-group">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="text" name="comment" class="form-control irm-input-xs" placeholder="<?= _e('irm.certification_show.override_comment_ph') ?>" required>
                                                <button type="submit" name="decision" value="confirmed" class="btn btn-xs btn-secondary"><?= svg_icon('check') ?> <?= _e('irm.certification_show.btn_confirm') ?></button>
                                                <button type="submit" name="decision" value="revoked" class="btn btn-xs btn-danger"><?= svg_icon('x') ?> <?= _e('irm.certification_show.btn_revoke') ?></button>
                                            </form>
                                        <?php else: ?>
                                            <div class="action-group">
                                                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                    <input type="hidden" name="decision" value="confirmed">
                                                    <button type="submit" class="btn btn-xs btn-secondary"><?= svg_icon('check') ?> <?= _e('irm.certification_show.btn_confirm') ?></button>
                                                </form>
                                                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                    <input type="hidden" name="decision" value="revoked">
                                                    <button type="submit" class="btn btn-xs btn-danger"><?= svg_icon('x') ?> <?= _e('irm.certification_show.btn_revoke') ?></button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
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
</div>

<?php else: ?>
<div class="card irm-card-warning mb-lg">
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
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="text" name="comment" class="form-control irm-input-xs" placeholder="<?= _e('irm.certification_show.override_comment_ph') ?>" required>
                                                <button type="submit" name="decision" value="confirmed" class="btn btn-xs btn-secondary" title="<?= _e('irm.certification_show.btn_confirm_access_title') ?>"><?= svg_icon('check') ?> <?= _e('irm.certification_show.btn_confirm') ?></button>
                                                <button type="submit" name="decision" value="revoked" class="btn btn-xs btn-danger" title="<?= _e('irm.certification_show.btn_revoke_access_title') ?>"><?= svg_icon('x') ?> <?= _e('irm.certification_show.btn_revoke') ?></button>
                                            </form>
                                        <?php else: ?>
                                            <div class="action-group">
                                                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                    <input type="hidden" name="decision" value="confirmed">
                                                    <button type="submit" class="btn btn-xs btn-secondary" title="<?= _e('irm.certification_show.btn_confirm_access_title') ?>"><?= svg_icon('check') ?> <?= _e('irm.certification_show.btn_confirm') ?></button>
                                                </form>
                                                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                    <input type="hidden" name="decision" value="revoked">
                                                    <button type="submit" class="btn btn-xs btn-danger" title="<?= _e('irm.certification_show.btn_revoke_access_title') ?>"><?= svg_icon('x') ?> <?= _e('irm.certification_show.btn_revoke') ?></button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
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
</div>

<div class="card">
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
                <?php if (empty($standardItems)): ?>
                    <tr>
                        <td colspan="<?= $showBulkCol ? 7 : 6 ?>" class="empty-cell"><?= _e('irm.certification_show.empty_standard') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($standardItems as $item): ?>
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
                                <?php if ($item->isOverride): ?>
                                    <span class="badge badge-warning"><?= _e('irm.certification_show.override_badge') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview && $item->userId !== $currentUserId): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <?php if ($isOverrideReview): ?>
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="action-group">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="text" name="comment" class="form-control irm-input-xs" placeholder="<?= _e('irm.certification_show.override_comment_ph') ?>" required>
                                                <button type="submit" name="decision" value="confirmed" class="btn btn-xs btn-secondary"><?= svg_icon('check') ?> <?= _e('irm.certification_show.btn_confirm') ?></button>
                                                <button type="submit" name="decision" value="revoked" class="btn btn-xs btn-danger"><?= svg_icon('x') ?> <?= _e('irm.certification_show.btn_revoke') ?></button>
                                            </form>
                                        <?php else: ?>
                                            <div class="action-group">
                                                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                    <input type="hidden" name="decision" value="confirmed">
                                                    <button type="submit" class="btn btn-xs btn-secondary"><?= svg_icon('check') ?> <?= _e('irm.certification_show.btn_confirm') ?></button>
                                                </form>
                                                <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                    <input type="hidden" name="decision" value="revoked">
                                                    <button type="submit" class="btn btn-xs btn-danger"><?= svg_icon('x') ?> <?= _e('irm.certification_show.btn_revoke') ?></button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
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
</div>
<?php endif; ?>
