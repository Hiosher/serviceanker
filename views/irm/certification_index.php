<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\IrmCertificationCampaign> $campaigns
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Models\User> $users
 * @var list<\App\Models\IrmTargetSystemSnapshot> $snapshots
 */
$snapshots = $snapshots ?? [];
$canReview = isset($canReview)
    ? (bool) $canReview
    : (!is_revisor() && (
        \App\Core\Session::hasPermission('irm.certification.review')
        || \App\Core\Session::hasPermission('irm.admin')
    ));
$canViewActualImports = isset($canViewActualImports)
    ? (bool) $canViewActualImports
    : (\App\Core\Session::hasPermission('irm.target_systems.import')
        || \App\Core\Session::hasPermission('irm.audit.view'));
$canViewEntitlements = isset($canViewEntitlements)
    ? (bool) $canViewEntitlements
    : (\App\Core\Session::hasPermission('irm.ci.manage_entitlements')
        || \App\Core\Session::hasPermission('irm.audit.view'));
$canViewPositions = isset($canViewPositions)
    ? (bool) $canViewPositions
    : (\App\Core\Session::hasPermission('irm.positions.manage')
        || \App\Core\Session::hasPermission('irm.audit.view')
        || \App\Core\Session::hasPermission('system.settings'));

$preSelectedCiId = isset($_GET['ci_id']) ? (int) $_GET['ci_id'] : 0;
$preSelectedSnapshotId = isset($_GET['snapshot_id']) ? (int) $_GET['snapshot_id'] : 0;
$preSelectedType = isset($_GET['type']) ? (string) $_GET['type'] : 'soll_soll';
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('irm.certification_index.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($campaigns)]) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if ($canViewActualImports): ?>
            <a href="/irm/actual-entitlements" class="btn btn-sm btn-outline"><?= svg_icon('database') ?> <?= _e('irm.certification_index.btn_actual_imports') ?></a>
        <?php endif; ?>
        <?php if ($canViewEntitlements): ?>
            <a href="/irm/entitlements" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_blueprints') ?></a>
        <?php endif; ?>
        <?php if ($canViewPositions): ?>
            <a href="/irm/positions" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_positions_short') ?></a>
        <?php endif; ?>
    </div>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>

    <?php if ($canReview): ?>
    <div class="irm-card-section">
        <h3 class="irm-section-title"><?= _e('irm.certification_index.create_heading') ?></h3>
        <form method="POST" action="/irm/certification" class="irm-inline-create-grid" data-irm-campaign-form="true">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-0">
                <label for="campaign_type"><?= _e('irm.certification_index.field_type') ?></label>
                <select id="campaign_type" name="campaign_type" class="form-control" required>
                    <option value="soll_soll" <?= $preSelectedType === 'soll_soll' ? 'selected' : '' ?>>
                        <?= _e('irm.certification_index.type_soll_soll') ?>
                    </option>
                    <option value="soll_ist" <?= $preSelectedType === 'soll_ist' ? 'selected' : '' ?>>
                        <?= _e('irm.certification_index.type_soll_ist') ?>
                    </option>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="name"><?= _e('irm.certification_index.field_name') ?></label>
                <input type="text" id="name" name="name" class="form-control" placeholder="<?= _e('irm.certification_index.field_name_ph') ?>" required>
            </div>

            <div class="form-group mb-0">
                <label for="ci_id"><?= _e('irm.common.ci_required') ?></label>
                <select id="ci_id" name="ci_id" class="form-control" data-searchable="true" required>
                    <option value=""><?= _e('irm.common.select_ci') ?></option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= (int) $ci->id ?>" <?= $preSelectedCiId === $ci->id ? 'selected' : '' ?>>
                            <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0 <?= $preSelectedType === 'soll_ist' ? '' : 'd-none' ?>" id="snapshot_field_group">
                <label for="target_snapshot_id"><?= _e('irm.certification_index.field_snapshot') ?></label>
                <select id="target_snapshot_id" name="target_snapshot_id" class="form-control" data-searchable="true" <?= $preSelectedType === 'soll_ist' ? 'required' : '' ?>>
                    <option value=""><?= _e('irm.certification_index.select_snapshot') ?></option>
                    <?php foreach ($snapshots as $snap): ?>
                        <option value="<?= (int) $snap->id ?>" data-ci="<?= (int) $snap->ciId ?>" <?= $preSelectedSnapshotId === $snap->id ? 'selected' : '' ?>>
                            <?= e($snap->name) ?> (<?= e($snap->ciName) ?> &bull; <?= e($snap->snapshotDate) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="reviewer_id"><?= _e('irm.certification_index.field_reviewer') ?></label>
                <select id="reviewer_id" name="reviewer_id" class="form-control" data-searchable="true" required>
                    <option value=""><?= _e('irm.certification_index.select_reviewer') ?></option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int) $u->id ?>" <?= $u->id === (int) \App\Core\Session::get('user_id') ? 'selected' : '' ?>>
                            <?= e($u->fullName()) ?> (<?= e($u->username) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="deadline"><?= _e('irm.certification_index.field_deadline') ?></label>
                <input type="date" id="deadline" name="deadline" class="form-control" value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>" required>
            </div>

            <div>
                <button type="submit" class="btn btn-primary irm-btn-block"><?= _e('irm.certification_index.btn_start') ?></button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?= _e('irm.certification_index.col_campaign') ?></th>
                    <th><?= _e('irm.common.col_type') ?></th>
                    <th><?= _e('irm.common.col_ci') ?></th>
                    <th><?= _e('irm.certification_index.col_reviewer') ?></th>
                    <th><?= _e('irm.certification_index.col_deadline') ?></th>
                    <th><?= _e('irm.certification_index.col_deviations') ?></th>
                    <th><?= _e('irm.certification_index.col_progress') ?></th>
                    <th><?= _e('irm.common.col_status') ?></th>
                    <th class="text-right"><?= _e('irm.common.col_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($campaigns)): ?>
                    <tr>
                        <td colspan="9" class="empty-cell"><?= _e('irm.certification_index.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($campaigns as $camp): ?>
                        <tr>
                            <td>
                                <a href="/irm/certification/<?= (int) $camp->id ?>" class="irm-link-strong">
                                    <?= e($camp->name) ?>
                                </a>
                                <?php if ($camp->targetSnapshotName): ?>
                                    <div class="text-muted irm-subtext-xs"><?= _e('irm.certification_index.snapshot_label', ['name' => $camp->targetSnapshotName]) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($camp->campaignType->badgeClass()) ?>">
                                    <?= e($camp->campaignType->shortLabel()) ?>
                                </span>
                            </td>
                            <td><strong><?= e($camp->ciName) ?></strong></td>
                            <td><?= e($camp->reviewerName) ?></td>
                            <td>
                                <?php $isOverdue = ($camp->status === \App\Enums\IrmCampaignStatus::ACTIVE && $camp->deadline < date('Y-m-d')); ?>
                                <span class="<?= $isOverdue ? 'text-danger fw-bold' : '' ?>">
                                    <?= e($camp->deadline) ?> <?= $isOverdue ? _e('irm.certification_index.overdue_suffix') : '' ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($camp->campaignType === \App\Enums\IrmCampaignType::SOLL_IST): ?>
                                    <div class="irm-badge-group">
                                        <?php if ($camp->unauthorizedCount > 0): ?>
                                            <span class="badge badge-danger" title="<?= _e('irm.certification_index.badge_unauthorized_title') ?>"><?= _e('irm.certification_index.badge_unauthorized', ['count' => $camp->unauthorizedCount]) ?></span>
                                        <?php endif; ?>
                                        <?php if ($camp->orphanCount > 0): ?>
                                            <span class="badge badge-danger" title="<?= _e('irm.certification_index.badge_orphan_title') ?>"><?= _e('irm.certification_index.badge_orphan', ['count' => $camp->orphanCount]) ?></span>
                                        <?php endif; ?>
                                        <?php if ($camp->missingCount > 0): ?>
                                            <span class="badge badge-warning" title="<?= _e('irm.certification_index.badge_missing_title') ?>"><?= _e('irm.certification_index.badge_missing', ['count' => $camp->missingCount]) ?></span>
                                        <?php endif; ?>
                                        <?php if ($camp->conformCount > 0): ?>
                                            <span class="badge badge-success" title="<?= _e('irm.certification_index.badge_conform_title') ?>"><?= _e('irm.certification_index.badge_conform', ['count' => $camp->conformCount]) ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext"><?= _e('irm.certification_index.focus_soll_soll') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="irm-badge-group">
                                    <span class="badge badge-success"><?= _e('irm.certification_index.progress_confirmed', ['count' => $camp->confirmedItems]) ?></span>
                                    <span class="badge badge-danger"><?= _e('irm.certification_index.progress_revoked', ['count' => $camp->revokedItems]) ?></span>
                                    <span class="badge badge-warning"><?= _e('irm.certification_index.progress_pending', ['count' => $camp->pendingItems]) ?></span>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($camp->status->badgeClass()) ?>">
                                    <?= e($camp->status->label()) ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <a href="/irm/certification/<?= (int) $camp->id ?>" class="btn btn-xs btn-outline"><?= _e('irm.certification_index.btn_open_review') ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($campaigns); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
