<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\OrgPosition> $positions
 * @var bool|null $isIrmEnabled
 * @var string|null $basePositionPath
 */
$isIrmEnabled = (bool) ($isIrmEnabled ?? true);
$basePositionPath = (string) ($basePositionPath ?? ($isIrmEnabled ? '/irm/positions' : '/admin/settings/positions'));
$canManage = \App\Core\Session::hasPermission('irm.positions.manage')
    || \App\Core\Session::hasPermission('irm.admin')
    || \App\Core\Session::hasPermission('system.settings');
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('irm.positions_index.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($positions)]) ?></span>
    </div>
    <?php if ($isIrmEnabled): ?>
        <div class="page-toolbar-right action-group">
            <a href="/irm/entitlements" class="btn btn-sm btn-outline"><?= _e('irm.positions_index.btn_blueprints_cis') ?></a>
            <a href="/irm/certification" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_certification_short') ?></a>
        </div>
    <?php endif; ?>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>

    <?php if ($canManage): ?>
    <div class="irm-card-section">
        <form method="POST" action="<?= e($basePositionPath) ?>" class="irm-inline-create-grid">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group mb-0">
                <label for="name"><?= _e('irm.positions_index.field_name') ?></label>
                <input type="text" id="name" name="name" class="form-control" placeholder="<?= _e('irm.positions_index.field_name_ph') ?>" required>
            </div>
            <div class="form-group mb-0">
                <label for="code"><?= _e('irm.positions_index.field_code') ?></label>
                <input type="text" id="code" name="code" class="form-control" placeholder="<?= _e('irm.positions_index.field_code_ph') ?>" required>
            </div>
            <div class="form-group mb-0">
                <label for="department"><?= _e('irm.positions_index.field_department') ?></label>
                <input type="text" id="department" name="department" class="form-control" placeholder="<?= _e('irm.positions_index.field_department_ph') ?>">
            </div>
            <div class="form-group mb-0">
                <label for="supervisor_position_id"><?= _e('irm.positions_index.field_supervisor') ?></label>
                <select id="supervisor_position_id" name="supervisor_position_id" class="form-control" data-searchable="true">
                    <option value=""><?= _e('irm.positions_index.supervisor_none') ?></option>
                    <?php foreach (($allPositions ?? $positions) as $p): ?>
                        <option value="<?= (int) $p->id ?>"><?= e($p->name) ?> (<?= e($p->code) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-primary irm-btn-block"><?= _e('irm.common.btn_create') ?></button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?= _e('irm.positions_index.col_code') ?></th>
                    <th><?= _e('irm.positions_index.col_position_name') ?></th>
                    <th><?= _e('irm.common.col_department') ?></th>
                    <th><?= _e('irm.positions_index.col_supervisor') ?></th>
                    <th><?= _e('irm.positions_index.col_staffing') ?></th>
                    <th><?= _e('irm.common.col_status') ?></th>
                    <th class="text-right"><?= _e('irm.common.col_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($positions)): ?>
                    <tr>
                        <td colspan="7" class="empty-cell"><?= _e('irm.positions_index.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($positions as $pos): ?>
                        <tr>
                            <td><span class="text-mono fw-bold"><?= e($pos->code) ?></span></td>
                            <td>
                                <a href="<?= e($basePositionPath) ?>/<?= (int) $pos->id ?>" class="irm-link-strong">
                                    <?= e($pos->name) ?>
                                </a>
                                <?php if ($pos->description): ?>
                                    <div class="text-muted irm-subtext"><?= e($pos->description) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($pos->department ?? '–') ?></td>
                            <td>
                                <?php if ($pos->supervisorPositionName): ?>
                                    <span><?= e($pos->supervisorPositionName) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">–</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= ($pos->assignedUsersCount ?? 0) > 0 ? 'badge-info' : 'badge-neutral' ?>">
                                    <?= _e('irm.positions_index.employees_badge', ['count' => (int) ($pos->assignedUsersCount ?? 0)]) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $pos->isActive ? 'badge-success' : 'badge-neutral' ?>">
                                    <?= $pos->isActive ? _e('irm.common.status_active') : _e('irm.common.status_inactive') ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <a href="<?= e($basePositionPath) ?>/<?= (int) $pos->id ?>" class="btn btn-xs btn-outline">
                                    <?= $isIrmEnabled ? _e('irm.positions_index.btn_details_irm') : _e('irm.positions_index.btn_details_basic') ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($positions); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
