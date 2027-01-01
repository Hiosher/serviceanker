<?php
declare(strict_types=1);

/**
 * @var \App\Models\OrgPosition $position
 * @var list<\App\Models\OrgPosition> $allPositions
 * @var list<\App\Models\OrgPosition>|null $activePositions
 * @var list<\App\Models\UserPosition> $assignedUsers
 * @var list<\App\Models\IrmEntitlement> $sollEntitlements
 * @var list<\App\Models\IrmEntitlement> $allEntitlements
 * @var array<int, string>|null $blueprintCis
 * @var list<\App\Models\AuditLog>|null $blueprintHistory
 * @var list<int>|null $privilegedServiceAnkerEntitlementIds
 * @var bool|null $isSystemAdmin
 * @var list<\App\Models\User> $allUsers
 * @var list<\App\Models\User>|null $activeUsers
 * @var \App\Models\User|null $supervisor
 * @var bool|null $canDeactivateAccounts
 * @var int|null $currentUserId
 * @var bool|null $isIrmEnabled
 * @var string|null $basePositionPath
 * @var string|null $listUrl
 */
$isIrmEnabled = (bool) ($isIrmEnabled ?? true);
$basePositionPath = (string) ($basePositionPath ?? ($isIrmEnabled ? '/irm/positions' : '/admin/settings/positions'));
$listUrl = (string) ($listUrl ?? ($isIrmEnabled ? '/irm/positions' : '/admin/settings/positions'));
$canManage = !is_revisor() && (
    \App\Core\Session::hasPermission('irm.positions.manage')
    || \App\Core\Session::hasPermission('irm.admin')
    || \App\Core\Session::hasPermission('system.settings')
);
$csrfToken = \App\Core\Session::getCsrfToken();
$activePositionsList = $activePositions ?? array_values(array_filter($allPositions, static fn($p): bool => $p->isActive));
$activeUsersList = $activeUsers ?? array_values(array_filter($allUsers, static fn($u): bool => $u->isActive && !$u->isAnonymized));
$canDeactivateAccounts = (bool) ($canDeactivateAccounts ?? (
    \App\Core\Session::hasPermission('user.manage')
    || strtolower(trim((string) \App\Core\Session::get('role_slug', ''))) === 'admin'
));
$currentUserId = (int) ($currentUserId ?? \App\Core\Session::get('user_id', 0));
$todayIso = date('Y-m-d');

$sollIds = array_map(static fn($e) => $e->id, $sollEntitlements);
$blueprintCis = $blueprintCis ?? [];
$blueprintHistory = $blueprintHistory ?? [];
$privilegedServiceAnkerEntitlementIds = $privilegedServiceAnkerEntitlementIds ?? [];
$isSystemAdmin = (bool) ($isSystemAdmin ?? (!is_revisor() && strtolower(trim((string) \App\Core\Session::get('role_slug', ''))) === 'admin'));
$entitlementLabelsById = [];
foreach ($allEntitlements as $entObj) {
    $ciPrefix = ($entObj->ciName !== null && $entObj->ciName !== '') ? $entObj->ciName . ': ' : '';
    $entitlementLabelsById[$entObj->id] = $ciPrefix . $entObj->name . ' (' . $entObj->identifier . ')';
}
$targetMovePositions = array_values(array_filter(
    $activePositionsList,
    static fn($p): bool => (int) $p->id !== (int) $position->id
));
?>
<div data-irm-position-detail-root="true">
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="<?= e($listUrl) ?>" class="btn btn-sm btn-outline">
            <?= svg_icon('arrow-left') ?> <?= _e('irm.positions_show.btn_back_irm') ?>
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="<?= safe_href('/admin/access-overview?tab=impact&entity=position&id=' . (int) $position->id) ?>" class="btn btn-sm btn-outline">
            <?= svg_icon('git-branch') ?> <?= _e('admin.access_overview.inline.btn_full_analysis') ?>
        </a>
        <span class="badge <?= $position->isActive ? 'badge-success' : 'badge-neutral' ?>">
            <?= $position->isActive ? _e('irm.positions_show.status_active') : _e('irm.positions_show.status_inactive') ?>
        </span>
        <?php if ($canManage): ?>
            <form method="POST" action="<?= e($basePositionPath) ?>/<?= (int) $position->id ?>/delete" data-confirm="<?= _e('irm.positions_show.delete_confirm', ['name' => $position->name]) ?>">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <button type="submit" class="btn btn-sm btn-outline text-danger">
                    <?= svg_icon('trash') ?> <?= _e('irm.positions_show.btn_delete') ?>
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if (isset($positionImpact) && $positionImpact instanceof \App\DTOs\AccessGovernance\EntityImpactReportDto): ?>
    <div class="adm-gov-inline-strip mb-lg">
        <div class="inline-cluster">
            <strong><?= svg_icon('git-branch') ?> <?= _e('admin.access_overview.inline.position_impact_label') ?></strong>
            <span class="badge badge-info"><?= _e('admin.access_overview.impact.total_refs_badge', ['count' => $positionImpact->totalReferenceCount]) ?></span>
            <?php if ($positionImpact->findings !== []): ?>
                <span class="badge badge-warning"><?= svg_icon('alert-triangle') ?> <?= _e('admin.access_overview.inline.warnings_count', ['count' => count($positionImpact->findings)]) ?></span>
            <?php endif; ?>
        </div>
        <a href="<?= safe_href('/admin/access-overview?tab=impact&entity=position&id=' . (int) $position->id) ?>" class="btn btn-sm btn-outline">
            <?= svg_icon('eye') ?> <?= _e('admin.access_overview.inline.btn_full_analysis') ?>
        </a>
    </div>
<?php endif; ?>

<div class="grid-two-col mb-lg">
    <div class="card">
        <div class="card-header">
            <h2><?= _e('irm.positions_show.master_data_heading') ?></h2>
        </div>
        <div class="card-body">
            <form method="POST" action="<?= e($basePositionPath) ?>/<?= (int) $position->id ?>" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="form-group">
                    <label for="name"><?= _e('irm.positions_show.field_name') ?></label>
                    <input type="text" id="name" name="name" class="form-control" value="<?= e($position->name) ?>" required <?= !$canManage ? 'disabled' : '' ?>>
                </div>
                <div class="form-group">
                    <label for="code"><?= _e('irm.positions_show.field_code') ?></label>
                    <input type="text" id="code" name="code" class="form-control" value="<?= e($position->code) ?>" required <?= !$canManage ? 'disabled' : '' ?>>
                </div>
                <div class="form-group">
                    <label for="department"><?= _e('irm.positions_show.field_department') ?></label>
                    <input type="text" id="department" name="department" class="form-control" value="<?= e($position->department ?? '') ?>" <?= !$canManage ? 'disabled' : '' ?>>
                </div>
                <div class="form-group">
                    <label for="supervisor_position_id"><?= _e('irm.positions_show.field_supervisor') ?></label>
                    <select id="supervisor_position_id" name="supervisor_position_id" class="form-control" data-searchable="true" <?= !$canManage ? 'disabled' : '' ?>>
                        <option value=""><?= _e('irm.positions_show.supervisor_none') ?></option>
                        <?php foreach ($allPositions as $p): ?>
                            <?php if ($p->id !== $position->id): ?>
                                <option value="<?= (int) $p->id ?>" <?= $position->supervisorPositionId === $p->id ? 'selected' : '' ?>>
                                    <?= e($p->name) ?> (<?= e($p->code) ?>)
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($supervisor !== null): ?>
                        <small class="text-muted form-hint">
                            <?= _e('irm.positions_show.current_supervisor_label') ?> <strong><?= e($supervisor->fullName()) ?></strong> (<?= e($supervisor->email) ?>)
                        </small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="description"><?= _e('irm.positions_show.field_description') ?></label>
                    <textarea id="description" name="description" class="form-control" rows="3" <?= !$canManage ? 'disabled' : '' ?>><?= e($position->description ?? '') ?></textarea>
                </div>
                <div class="form-group">
                    <label class="irm-checkbox-label">
                        <input type="checkbox" name="is_active" value="1" <?= $position->isActive ? 'checked' : '' ?> <?= !$canManage ? 'disabled' : '' ?>>
                        <span><?= _e('irm.positions_show.field_is_active') ?></span>
                    </label>
                </div>
                <?php if ($canManage): ?>
                    <div class="form-actions-end">
                        <button type="submit" class="btn btn-primary"><?= _e('irm.positions_show.btn_save_changes') ?></button>
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <div class="card" data-table-fullscreen-card="true" data-fs-key="irm_position_holders">
        <div class="card-header flex-between">
            <h2><?= _e('irm.positions_show.holders_heading', ['count' => count($assignedUsers)]) ?></h2>
        </div>

        <?php if ($canManage): ?>
        <div class="irm-card-section" data-fs-non-table="true">
            <form method="POST" action="<?= e($basePositionPath) ?>/<?= (int) $position->id ?>/assign" class="irm-assign-grid">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <div class="form-group mb-none">
                    <label for="user_id"><?= _e('irm.positions_show.field_assign_user') ?></label>
                    <select id="user_id" name="user_id" class="form-control" data-searchable="true" required>
                        <option value=""><?= _e('irm.positions_show.select_user') ?></option>
                        <?php foreach ($activeUsersList as $u): ?>
                            <option value="<?= (int) $u->id ?>"><?= e($u->fullName()) ?> (<?= e($u->username) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="valid_from"><?= _e('irm.positions_show.field_valid_from') ?></label>
                    <input type="date" id="valid_from" name="valid_from" class="form-control" value="<?= e($todayIso) ?>">
                </div>
                <div>
                    <button type="submit" class="btn btn-sm btn-secondary irm-btn-block"><?= _e('irm.positions_show.btn_assign') ?></button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th><?= _e('irm.common.col_employee') ?></th>
                        <th><?= _e('irm.common.col_department') ?></th>
                        <th><?= _e('irm.positions_show.col_valid_from') ?></th>
                        <th><?= _e('irm.common.col_valid_until') ?></th>
                        <th><?= _e('irm.common.col_status') ?></th>
                        <?php if ($canManage): ?>
                            <th class="text-right"><?= _e('irm.common.col_actions') ?></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($assignedUsers)): ?>
                        <tr>
                            <td colspan="<?= $canManage ? '6' : '5' ?>" class="empty-cell"><?= _e('irm.positions_show.holders_empty') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($assignedUsers as $up): ?>
                            <?php
                            $isNowActive = ($up->validUntil === null || $up->validUntil >= $todayIso);
                            $holderAccountActive = $up->userIsActive !== false;
                            $jmlPayload = json_encode([
                                'user_id'        => (int) $up->userId,
                                'user_name'      => (string) ($up->userName ?? ('#' . $up->userId)),
                                'position_id'    => (int) $position->id,
                                'position_name'  => $position->name . ' (' . $position->code . ')',
                                'is_primary'     => (bool) $up->isPrimary,
                                'user_is_active' => $holderAccountActive,
                                'is_self'        => (int) $up->userId === $currentUserId,
                            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                            ?>
                            <tr>
                                <td>
                                    <strong><?= e($up->userName) ?></strong>
                                    <?php if ($up->isPrimary): ?>
                                        <span class="badge badge-success"><?= _e('irm.positions_show.badge_primary') ?></span>
                                    <?php endif; ?>
                                    <?php if (!$holderAccountActive): ?>
                                        <span class="badge badge-neutral"><?= _e('irm.positions_jml.badge_account_inactive') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($up->department ?? '–') ?></td>
                                <td><?= e($up->validFrom) ?></td>
                                <td><?= e($up->validUntil ?? __('irm.common.unlimited')) ?></td>
                                <td>
                                    <span class="badge <?= $isNowActive ? 'badge-success' : 'badge-neutral' ?>">
                                        <?= $isNowActive ? _e('irm.positions_show.status_occupied') : _e('irm.common.status_ended') ?>
                                    </span>
                                </td>
                                <?php if ($canManage): ?>
                                    <td class="table-actions">
                                        <?php if ($isNowActive): ?>
                                            <div class="irm-jml-row-actions">
                                                <?php if ($holderAccountActive && !empty($targetMovePositions)): ?>
                                                    <button type="button"
                                                            class="btn btn-xs btn-outline"
                                                            data-irm-mover-trigger="true"
                                                            data-jml-payload="<?= e((string) $jmlPayload) ?>"
                                                            title="<?= _e('irm.positions_jml.btn_row_mover_title') ?>">
                                                        <?= svg_icon('arrow-right') ?> <?= _e('irm.positions_jml.btn_row_mover') ?>
                                                    </button>
                                                <?php endif; ?>
                                                <button type="button"
                                                        class="btn btn-xs btn-outline"
                                                        data-irm-end-pos-trigger="true"
                                                        data-jml-payload="<?= e((string) $jmlPayload) ?>"
                                                        title="<?= _e('irm.positions_jml.btn_row_end_title') ?>">
                                                    <?= svg_icon('slash') ?> <?= _e('irm.positions_jml.btn_row_end') ?>
                                                </button>
                                                <button type="button"
                                                        class="btn btn-xs btn-outline text-danger"
                                                        data-irm-leaver-trigger="true"
                                                        data-jml-payload="<?= e((string) $jmlPayload) ?>"
                                                        title="<?= _e('irm.positions_jml.btn_row_leaver_title') ?>">
                                                    <?= svg_icon('user-x') ?> <?= _e('irm.positions_jml.btn_row_leaver') ?>
                                                </button>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted">–</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($assignedUsers);
        $tableFooterKey = 'irm_position_holders';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>
</div>

<?php if ($isIrmEnabled): ?>
<div class="card mb-lg" data-irm-blueprint-root="true" data-table-fullscreen-card="true" data-fs-key="irm_position_blueprint" data-table-live-count="true">
    <div class="card-header flex-between">
        <h2><?= _e('irm.positions_show.blueprint_heading') ?></h2>
        <?php if (!empty($allEntitlements)): ?>
            <div class="action-group">
                <span class="badge badge-info" data-irm-blueprint-selected-count>
                    <?= _e('irm.positions_show.blueprint_selected_badge', ['selected' => count($sollIds)]) ?>
                </span>
                <span class="badge badge-neutral" data-irm-blueprint-visible-count>
                    <?= _e('irm.positions_show.blueprint_visible_suffix', ['visible' => count($allEntitlements)]) ?>
                </span>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!empty($allEntitlements) && !empty($blueprintCis)): ?>
        <div class="irm-card-section irm-blueprint-filter-bar">
            <div class="form-group mb-none irm-blueprint-filter-field">
                <label for="irm-blueprint-ci-filter"><?= _e('irm.positions_show.blueprint_filter_ci') ?></label>
                <select id="irm-blueprint-ci-filter" class="form-control form-control-sm" data-irm-blueprint-filter="true">
                    <option value=""><?= _e('irm.positions_show.blueprint_filter_all', ['count' => count($blueprintCis)]) ?></option>
                    <?php foreach ($blueprintCis as $bCiId => $bCiName): ?>
                        <option value="<?= (int) $bCiId ?>"><?= e($bCiName) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    <?php endif; ?>

    <form method="POST" action="/irm/positions/<?= (int) $position->id ?>/sync-entitlements" data-irm-blueprint-form="true">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th class="irm-col-check"><?= _e('irm.positions_show.col_target') ?></th>
                        <th><?= _e('irm.common.col_ci') ?></th>
                        <th><?= _e('irm.positions_show.col_entitlement_name') ?></th>
                        <th><?= _e('irm.common.col_technical_id') ?></th>
                        <th><?= _e('irm.common.col_risk_level') ?></th>
                        <th><?= _e('irm.common.col_provisioning') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($allEntitlements)): ?>
                        <tr>
                            <td colspan="6" class="empty-cell"><?= _e('irm.positions_show.blueprint_empty') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($allEntitlements as $ent): ?>
                            <?php
                            $checked = in_array($ent->id, $sollIds, true);
                            $isPrivileged4Ap = in_array($ent->id, $privilegedServiceAnkerEntitlementIds, true);
                            $isLocked4Ap = $isPrivileged4Ap && !$isSystemAdmin;
                            ?>
                            <tr class="<?= $checked ? 'irm-row-confirmed' : '' ?>" data-irm-blueprint-row="true" data-ci-id="<?= (int) $ent->ciId ?>">
                                <td>
                                    <input type="checkbox" class="irm-blueprint-checkbox" name="entitlement_ids[]" value="<?= (int) $ent->id ?>" <?= $checked ? 'checked' : '' ?> <?= (!$canManage || $isLocked4Ap) ? 'disabled' : '' ?>>
                                    <?php if ($checked && $isLocked4Ap && $canManage): ?>
                                        <input type="hidden" name="entitlement_ids[]" value="<?= (int) $ent->id ?>">
                                    <?php endif; ?>
                                </td>
                                <td><strong><?= e($ent->ciName ?? '–') ?></strong></td>
                                <td>
                                    <?= e($ent->name) ?>
                                    <?php if ($isPrivileged4Ap): ?>
                                        <span class="badge badge-revisor"><?= _e('irm.positions_show.badge_dual_control') ?></span>
                                    <?php endif; ?>
                                    <?php if ($isLocked4Ap): ?>
                                        <span class="badge badge-neutral"><?= _e('irm.connectors.internal_admin_only_hint') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><code class="text-mono"><?= e($ent->identifier) ?></code></td>
                                <td>
                                    <span class="badge <?= e($ent->riskLevel->badgeClass()) ?>">
                                        <?= e($ent->riskLevel->label()) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?= $ent->isAutoProvisionable ? 'badge-info' : 'badge-neutral' ?>">
                                        <?= e($ent->provisioningType->label()) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="irm-blueprint-filter-empty" class="is-hidden" data-empty-row="true">
                            <td colspan="6" class="empty-cell"><?= _e('irm.positions_show.blueprint_filter_empty') ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($allEntitlements);
        $tableFooterKey = 'irm_position_blueprint';
        $tableFooterLiveCount = true;
        require __DIR__ . '/../partials/table_footer.php';
        ?>
        <?php if ($canManage && !empty($allEntitlements)): ?>
            <div class="irm-blueprint-save-footer">
                <div class="form-group mb-none irm-blueprint-comment-group">
                    <label for="blueprint_comment"><?= _e('irm.positions_show.field_blueprint_comment') ?></label>
                    <textarea id="blueprint_comment" name="comment" class="form-control" rows="2" minlength="5" maxlength="1000" placeholder="<?= _e('irm.positions_show.field_blueprint_comment_ph') ?>" required></textarea>
                </div>
                <div class="form-actions-end">
                    <button type="submit" class="btn btn-secondary"><?= svg_icon('save') ?> <?= _e('irm.positions_show.btn_save_blueprint') ?></button>
                </div>
            </div>
        <?php endif; ?>
    </form>
</div>

<div class="card" data-table-fullscreen-card="true" data-fs-key="irm_position_history">
    <div class="card-header flex-between">
        <h2><?= _e('irm.positions_show.history_heading', ['count' => count($blueprintHistory)]) ?></h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?= _e('irm.positions_show.history_col_timestamp') ?></th>
                    <th><?= _e('irm.positions_show.history_col_actor') ?></th>
                    <th><?= _e('irm.positions_show.history_col_changes') ?></th>
                    <th><?= _e('irm.positions_show.history_col_comment') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($blueprintHistory)): ?>
                    <tr>
                        <td colspan="4" class="empty-cell"><?= _e('irm.positions_show.history_empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($blueprintHistory as $log): ?>
                        <?php
                        $oldIds = array_map('intval', is_array($log->oldValues['entitlement_ids'] ?? null) ? $log->oldValues['entitlement_ids'] : []);
                        $newIds = array_map('intval', is_array($log->newValues['entitlement_ids'] ?? null) ? $log->newValues['entitlement_ids'] : []);
                        $addedLabels = is_array($log->newValues['added_labels'] ?? null) ? $log->newValues['added_labels'] : null;
                        $removedLabels = is_array($log->newValues['removed_labels'] ?? null) ? $log->newValues['removed_labels'] : null;

                        if ($addedLabels === null) {
                            $diffAdded = array_values(array_diff($newIds, $oldIds));
                            $addedLabels = array_map(static fn(int $eid): string => $entitlementLabelsById[$eid] ?? ('#' . $eid), $diffAdded);
                        }
                        if ($removedLabels === null) {
                            $diffRemoved = array_values(array_diff($oldIds, $newIds));
                            $removedLabels = array_map(static fn(int $eid): string => $entitlementLabelsById[$eid] ?? ('#' . $eid), $diffRemoved);
                        }
                        $logComment = is_string($log->newValues['comment'] ?? null) ? trim($log->newValues['comment']) : '';
                        $actorLabel = $log->actorFullName ?? $log->actorUsername ?? __('irm.common.system_fallback');
                        ?>
                        <tr>
                            <td class="text-mono irm-subtext"><?= e(format_datetime($log->createdAt, true)) ?></td>
                            <td><strong><?= e($actorLabel) ?></strong></td>
                            <td>
                                <?php if (empty($addedLabels) && empty($removedLabels)): ?>
                                    <span class="text-muted irm-subtext"><?= _e('irm.positions_show.history_no_diff') ?></span>
                                <?php else: ?>
                                    <div class="irm-history-diff-stack">
                                        <?php if (!empty($addedLabels)): ?>
                                            <div class="irm-history-diff-group">
                                                <span class="badge badge-success"><?= _e('irm.positions_show.history_added_prefix') ?></span>
                                                <span class="irm-subtext"><?= e(implode(', ', array_map('strval', $addedLabels))) ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($removedLabels)): ?>
                                            <div class="irm-history-diff-group">
                                                <span class="badge badge-danger"><?= _e('irm.positions_show.history_removed_prefix') ?></span>
                                                <span class="irm-subtext"><?= e(implode(', ', array_map('strval', $removedLabels))) ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($logComment !== ''): ?>
                                    <span><?= e($logComment) ?></span>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext"><?= _e('irm.positions_show.history_no_comment') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($blueprintHistory);
    $tableFooterKey = 'irm_position_history';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</div>
<?php endif; ?>

<?php if ($canManage): ?>
<div id="modal-irm-mover" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="irmMoverDetailModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="irmMoverDetailModalTitle" class="mt-none mb-none"><?= _e('irm.positions_jml.mover_modal_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-irm-mover" aria-label="<?= _e('irm.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form id="irm-mover-detail-form" method="POST" action="<?= e($basePositionPath) ?>/<?= (int) $position->id ?>/mover" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" id="detail_mover_user_id" name="user_id" value="0">

            <div class="irm-jml-summary">
                <div class="irm-jml-summary-row">
                    <span class="text-muted"><?= _e('irm.positions_jml.summary_employee') ?>:</span>
                    <strong id="detail_mover_user_name">–</strong>
                </div>
                <div class="irm-jml-summary-row">
                    <span class="text-muted"><?= _e('irm.positions_jml.summary_current_position') ?>:</span>
                    <strong><?= e($position->name) ?> (<?= e($position->code) ?>)</strong>
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="detail_mover_new_position_id"><?= _e('irm.positions_jml.mover_field_new_position') ?></label>
                <select id="detail_mover_new_position_id" name="new_position_id" class="form-control" required>
                    <option value=""><?= _e('irm.positions_jml.mover_select_new_position') ?></option>
                    <?php foreach ($targetMovePositions as $tp): ?>
                        <option value="<?= (int) $tp->id ?>"><?= e($tp->name) ?> (<?= e($tp->code) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="detail_mover_effective_date"><?= _e('irm.positions_jml.mover_field_effective_date') ?></label>
                <input type="date" id="detail_mover_effective_date" name="effective_date" class="form-control" value="<?= e($todayIso) ?>" max="<?= e($todayIso) ?>" required>
            </div>

            <div class="form-group mb-none">
                <label class="irm-checkbox-label">
                    <input type="checkbox" id="detail_mover_is_primary" name="is_primary" value="1" checked>
                    <span><?= _e('irm.positions_jml.mover_field_is_primary') ?></span>
                </label>
            </div>

            <div class="form-group mb-none">
                <label for="detail_mover_comment"><?= _e('irm.positions_jml.mover_field_comment') ?></label>
                <textarea id="detail_mover_comment" name="comment" class="form-control" rows="2" maxlength="1000" placeholder="<?= _e('irm.positions_jml.mover_field_comment_ph') ?>"></textarea>
            </div>

            <p class="text-muted irm-subtext mb-none">
                <?= $isIrmEnabled ? _e('irm.positions_jml.mover_hint_irm') : _e('irm.positions_jml.mover_hint_basic') ?>
            </p>

            <div class="form-actions">
                <button type="button" class="btn btn-outline" data-modal-close="modal-irm-mover"><?= _e('irm.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-secondary"><?= svg_icon('arrow-right') ?> <?= _e('irm.positions_jml.mover_btn_submit') ?></button>
            </div>
        </form>
    </div>
</div>

<div id="modal-irm-end-assignment" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="irmEndAssignmentModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="irmEndAssignmentModalTitle" class="mt-none mb-none"><?= _e('irm.positions_jml.end_modal_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-irm-end-assignment" aria-label="<?= _e('irm.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form id="irm-end-assignment-form" method="POST" action="<?= e($basePositionPath) ?>/<?= (int) $position->id ?>/end-assignment" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" id="detail_end_user_id" name="user_id" value="0">

            <div class="irm-jml-summary">
                <div class="irm-jml-summary-row">
                    <span class="text-muted"><?= _e('irm.positions_jml.summary_employee') ?>:</span>
                    <strong id="detail_end_user_name">–</strong>
                </div>
                <div class="irm-jml-summary-row">
                    <span class="text-muted"><?= _e('irm.positions_jml.summary_current_position') ?>:</span>
                    <strong><?= e($position->name) ?> (<?= e($position->code) ?>)</strong>
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="detail_end_effective_date"><?= _e('irm.positions_jml.end_field_effective_date') ?></label>
                <input type="date" id="detail_end_effective_date" name="effective_date" class="form-control" value="<?= e($todayIso) ?>" max="<?= e($todayIso) ?>" required>
            </div>

            <div class="form-group mb-none">
                <label for="detail_end_comment"><?= _e('irm.positions_jml.end_field_comment') ?></label>
                <textarea id="detail_end_comment" name="comment" class="form-control" rows="2" maxlength="1000" placeholder="<?= _e('irm.positions_jml.end_field_comment_ph') ?>"></textarea>
            </div>

            <p class="text-muted irm-subtext mb-none">
                <?= $isIrmEnabled ? _e('irm.positions_jml.end_hint_irm') : _e('irm.positions_jml.end_hint_basic') ?>
            </p>

            <div class="form-actions">
                <button type="button" class="btn btn-outline" data-modal-close="modal-irm-end-assignment"><?= _e('irm.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-secondary"><?= svg_icon('slash') ?> <?= _e('irm.positions_jml.end_btn_submit') ?></button>
            </div>
        </form>
    </div>
</div>

<div id="modal-irm-leaver" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="irmLeaverDetailModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="irmLeaverDetailModalTitle" class="mt-none mb-none"><?= _e('irm.positions_jml.leaver_modal_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-irm-leaver" aria-label="<?= _e('irm.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form id="irm-leaver-detail-form" method="POST" action="<?= e($basePositionPath) ?>/<?= (int) $position->id ?>/leaver" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" id="detail_leaver_user_id" name="user_id" value="0">

            <div class="irm-jml-summary">
                <div class="irm-jml-summary-row">
                    <span class="text-muted"><?= _e('irm.positions_jml.summary_employee') ?>:</span>
                    <strong id="detail_leaver_user_name">–</strong>
                </div>
                <div class="irm-jml-summary-row">
                    <span class="text-muted"><?= _e('irm.positions_jml.summary_current_position') ?>:</span>
                    <strong><?= e($position->name) ?> (<?= e($position->code) ?>)</strong>
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="detail_leaver_effective_date"><?= _e('irm.positions_jml.leaver_field_effective_date') ?></label>
                <input type="date" id="detail_leaver_effective_date" name="effective_date" class="form-control" value="<?= e($todayIso) ?>" max="<?= e($todayIso) ?>" required>
            </div>

            <div class="form-group mb-none">
                <label class="irm-checkbox-label">
                    <input type="checkbox"
                           id="detail_leaver_deactivate_account"
                           name="deactivate_account"
                           value="1"
                           data-can-deactivate="<?= $canDeactivateAccounts ? '1' : '0' ?>"
                           <?= $canDeactivateAccounts ? 'checked' : 'disabled' ?>>
                    <span><?= _e('irm.positions_jml.leaver_field_deactivate_account') ?></span>
                </label>
                <small id="detail_leaver_deactivate_hint" class="text-muted<?= $canDeactivateAccounts ? ' is-hidden' : '' ?>">
                    <?= !$canDeactivateAccounts ? _e('irm.positions_jml.leaver_deactivate_no_permission_hint') : '' ?>
                </small>
            </div>

            <div class="form-group mb-none">
                <label for="detail_leaver_comment"><?= _e('irm.positions_jml.leaver_field_comment') ?></label>
                <textarea id="detail_leaver_comment" name="comment" class="form-control" rows="2" maxlength="1000" placeholder="<?= _e('irm.positions_jml.leaver_field_comment_ph') ?>"></textarea>
            </div>

            <p class="text-muted irm-subtext mb-none">
                <?= $isIrmEnabled ? _e('irm.positions_jml.leaver_hint_irm') : _e('irm.positions_jml.leaver_hint_basic') ?>
            </p>

            <div class="form-actions">
                <button type="button" class="btn btn-outline" data-modal-close="modal-irm-leaver"><?= _e('irm.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-danger"><?= svg_icon('user-x') ?> <?= _e('irm.positions_jml.leaver_btn_submit') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
</div>
