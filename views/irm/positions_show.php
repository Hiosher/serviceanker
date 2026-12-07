<?php
declare(strict_types=1);

/**
 * @var \App\Models\OrgPosition $position
 * @var list<\App\Models\OrgPosition> $allPositions
 * @var list<\App\Models\UserPosition> $assignedUsers
 * @var list<\App\Models\IrmEntitlement> $sollEntitlements
 * @var list<\App\Models\IrmEntitlement> $allEntitlements
 * @var list<\App\Models\User> $allUsers
 * @var \App\Models\User|null $supervisor
 * @var bool|null $isIrmEnabled
 * @var string|null $basePositionPath
 * @var string|null $listUrl
 */
$isIrmEnabled = (bool) ($isIrmEnabled ?? true);
$basePositionPath = (string) ($basePositionPath ?? ($isIrmEnabled ? '/irm/positions' : '/admin/settings/positions'));
$listUrl = (string) ($listUrl ?? ($isIrmEnabled ? '/irm/positions' : '/admin/settings?tab=positions'));
$canManage = \App\Core\Session::hasPermission('irm.positions.manage')
    || \App\Core\Session::hasPermission('irm.admin')
    || \App\Core\Session::hasPermission('system.settings');

$sollIds = array_map(static fn($e) => $e->id, $sollEntitlements);
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="<?= e($listUrl) ?>" class="btn btn-sm btn-outline">
            <?= svg_icon('arrow-left') ?> <?= $isIrmEnabled ? _e('irm.positions_show.btn_back_irm') : _e('irm.positions_show.btn_back_settings') ?>
        </a>
    </div>
    <div class="page-toolbar-right action-group">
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
                        <small class="text-muted d-block">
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

    <div class="card">
        <div class="card-header flex-between">
            <h2><?= _e('irm.positions_show.holders_heading', ['count' => count($assignedUsers)]) ?></h2>
        </div>

        <?php if ($canManage): ?>
        <div class="irm-card-section">
            <form method="POST" action="<?= e($basePositionPath) ?>/<?= (int) $position->id ?>/assign" class="irm-assign-grid">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="form-group mb-0">
                    <label for="user_id"><?= _e('irm.positions_show.field_assign_user') ?></label>
                    <select id="user_id" name="user_id" class="form-control" data-searchable="true" required>
                        <option value=""><?= _e('irm.positions_show.select_user') ?></option>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?= (int) $u->id ?>"><?= e($u->fullName()) ?> (<?= e($u->username) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="valid_from"><?= _e('irm.positions_show.field_valid_from') ?></label>
                    <input type="date" id="valid_from" name="valid_from" class="form-control" value="<?= e(date('Y-m-d')) ?>">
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
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($assignedUsers)): ?>
                        <tr>
                            <td colspan="5" class="empty-cell"><?= _e('irm.positions_show.holders_empty') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($assignedUsers as $up): ?>
                            <tr>
                                <td>
                                    <strong><?= e($up->userName) ?></strong>
                                    <?php if ($up->isPrimary): ?>
                                        <span class="badge badge-success"><?= _e('irm.positions_show.badge_primary') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($up->department ?? '–') ?></td>
                                <td><?= e($up->validFrom) ?></td>
                                <td><?= e($up->validUntil ?? __('irm.common.unlimited')) ?></td>
                                <td>
                                    <?php $isNowActive = ($up->validUntil === null || $up->validUntil >= date('Y-m-d')); ?>
                                    <span class="badge <?= $isNowActive ? 'badge-success' : 'badge-neutral' ?>">
                                        <?= $isNowActive ? _e('irm.positions_show.status_occupied') : _e('irm.common.status_ended') ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($isIrmEnabled): ?>
<div class="card">
    <div class="card-header">
        <h2><?= _e('irm.positions_show.blueprint_heading') ?></h2>
    </div>

    <form method="POST" action="/irm/positions/<?= (int) $position->id ?>/sync-entitlements">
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
                            <?php $checked = in_array($ent->id, $sollIds, true); ?>
                            <tr class="<?= $checked ? 'irm-row-confirmed' : '' ?>">
                                <td>
                                    <input type="checkbox" name="entitlement_ids[]" value="<?= (int) $ent->id ?>" <?= $checked ? 'checked' : '' ?> <?= !$canManage ? 'disabled' : '' ?>>
                                </td>
                                <td><strong><?= e($ent->ciName ?? '–') ?></strong></td>
                                <td><?= e($ent->name) ?></td>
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
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($canManage && !empty($allEntitlements)): ?>
            <div class="irm-card-footer-end">
                <button type="submit" class="btn btn-secondary"><?= _e('irm.positions_show.btn_save_blueprint') ?></button>
            </div>
        <?php endif; ?>
    </form>
</div>
<?php endif; ?>
