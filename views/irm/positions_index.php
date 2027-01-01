<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\OrgPosition> $positions
 * @var list<\App\Models\OrgPosition>|null $allPositions
 * @var list<\App\Models\OrgPosition>|null $activePositions
 * @var list<\App\Models\UserPosition>|null $activeAssignments
 * @var list<\App\Models\User>|null $activeUsers
 * @var bool|null $canDeactivateAccounts
 * @var int|null $currentUserId
 * @var bool|null $isIrmEnabled
 * @var string|null $basePositionPath
 */
$isIrmEnabled = (bool) ($isIrmEnabled ?? true);
$basePositionPath = (string) ($basePositionPath ?? ($isIrmEnabled ? '/irm/positions' : '/admin/settings/positions'));
$canManage = !is_revisor() && (
    \App\Core\Session::hasPermission('irm.positions.manage')
    || \App\Core\Session::hasPermission('irm.admin')
    || \App\Core\Session::hasPermission('system.settings')
);
$csrfToken = \App\Core\Session::getCsrfToken();
$activePositionsList = $activePositions ?? array_values(array_filter($allPositions ?? $positions, static fn($p): bool => $p->isActive));
$activeAssignmentsList = $activeAssignments ?? [];
$activeUsersList = $activeUsers ?? [];
$inlineImpactMap = $inlineImpactMap ?? [];
$canDeactivateAccounts = (bool) ($canDeactivateAccounts ?? (
    \App\Core\Session::hasPermission('user.manage')
    || strtolower(trim((string) \App\Core\Session::get('role_slug', ''))) === 'admin'
));
$currentUserId = (int) ($currentUserId ?? \App\Core\Session::get('user_id', 0));
$todayIso = date('Y-m-d');

// Aktive Stellen je Mitarbeiter für den Mover-/Leaver-Dialog gruppieren (F-103)
$moverUsersMap = [];
$activePosCountByUser = [];
foreach ($activeAssignmentsList as $assign) {
    $uid = (int) $assign->userId;
    if (!isset($moverUsersMap[$uid])) {
        $moverUsersMap[$uid] = [
            'user_id'   => $uid,
            'name'      => (string) ($assign->userName ?? ('#' . $uid)),
            'username'  => (string) ($assign->username ?? ''),
            'positions' => [],
        ];
    }
    $moverUsersMap[$uid]['positions'][] = [
        'id'         => (int) $assign->positionId,
        'name'       => (string) ($assign->positionName ?? ('#' . $assign->positionId)),
        'code'       => (string) ($assign->positionCode ?? ''),
        'is_primary' => (bool) $assign->isPrimary,
    ];
    $activePosCountByUser[$uid] = ($activePosCountByUser[$uid] ?? 0) + 1;
}
$moverPositionsPayload = [];
foreach ($moverUsersMap as $uid => $entry) {
    $moverPositionsPayload[(string) $uid] = $entry['positions'];
}
$moverPositionsJson = json_encode($moverPositionsPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

$leaverUsersById = [];
foreach ($activeUsersList as $u) {
    $leaverUsersById[(int) $u->id] = [
        'id'         => (int) $u->id,
        'name'       => $u->fullName(),
        'username'   => $u->username,
        'is_active'  => $u->isActive,
        'pos_count'  => (int) ($activePosCountByUser[(int) $u->id] ?? 0),
    ];
}
foreach ($moverUsersMap as $uid => $entry) {
    if (!isset($leaverUsersById[$uid])) {
        $leaverUsersById[$uid] = [
            'id'         => $uid,
            'name'       => $entry['name'],
            'username'   => $entry['username'],
            'is_active'  => true,
            'pos_count'  => count($entry['positions']),
        ];
    }
}
usort($leaverUsersById, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
?>
<div data-irm-positions-root="true">
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('irm.positions_index.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($positions)]) ?></span>
    </div>
    <?php if ($canManage || $isIrmEnabled): ?>
        <div class="page-toolbar-right action-group">
            <a href="/admin/access-overview?tab=impact&entity=position" class="btn btn-sm btn-outline">
                <?= svg_icon('git-branch') ?> <?= _e('navigation.items.access_overview') ?>
            </a>
            <?php if ($canManage): ?>
                <button type="button" class="btn btn-sm btn-outline" data-modal-open="modal-irm-mover" data-irm-mover-open="true">
                    <?= svg_icon('arrow-right') ?> <?= _e('irm.positions_jml.btn_mover') ?>
                </button>
                <button type="button" class="btn btn-sm btn-outline text-danger" data-modal-open="modal-irm-leaver" data-irm-leaver-open="true">
                    <?= svg_icon('user-x') ?> <?= _e('irm.positions_jml.btn_leaver') ?>
                </button>
            <?php endif; ?>
            <?php if ($isIrmEnabled): ?>
                <a href="/irm/entitlements" class="btn btn-sm btn-outline"><?= _e('irm.positions_index.btn_blueprints_cis') ?></a>
                <a href="/irm/certification" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_certification_short') ?></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>

    <?php if ($canManage): ?>
    <div class="irm-card-section">
        <form method="POST" action="<?= e($basePositionPath) ?>" class="irm-inline-create-grid">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <div class="form-group mb-none">
                <label for="name"><?= _e('irm.positions_index.field_name') ?></label>
                <input type="text" id="name" name="name" class="form-control" placeholder="<?= _e('irm.positions_index.field_name_ph') ?>" required>
            </div>
            <div class="form-group mb-none">
                <label for="code"><?= _e('irm.positions_index.field_code') ?></label>
                <input type="text" id="code" name="code" class="form-control" placeholder="<?= _e('irm.positions_index.field_code_ph') ?>" required>
            </div>
            <div class="form-group mb-none">
                <label for="department"><?= _e('irm.positions_index.field_department') ?></label>
                <input type="text" id="department" name="department" class="form-control" placeholder="<?= _e('irm.positions_index.field_department_ph') ?>">
            </div>
            <div class="form-group mb-none">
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
                            <td><span class="text-mono text-bold"><?= e($pos->code) ?></span></td>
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
                            <td class="text-right cell-nowrap">
                                <?php $posImpact = $inlineImpactMap[$pos->id] ?? null; ?>
                                <div class="action-group">
                                    <a href="<?= safe_href('/admin/access-overview?tab=impact&entity=position&id=' . (int) $pos->id) ?>"
                                       class="btn btn-xs btn-outline"
                                       title="<?= e($posImpact !== null ? $posImpact->summaryText : __('admin.access_overview.inline.btn_impact_title')) ?>">
                                        <?= svg_icon('git-branch') ?>
                                        <?php if ($posImpact !== null && $posImpact->warningCount > 0): ?>
                                            <span class="badge badge-warning"><?= (int) $posImpact->warningCount ?></span>
                                        <?php endif; ?>
                                    </a>
                                    <a href="<?= e($basePositionPath) ?>/<?= (int) $pos->id ?>" class="btn btn-xs btn-outline">
                                        <?= $isIrmEnabled ? _e('irm.positions_index.btn_details_irm') : _e('irm.positions_index.btn_details_basic') ?>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($positions); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>

<?php if ($canManage): ?>
<div id="modal-irm-mover" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="irmMoverModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="irmMoverModalTitle" class="mt-none mb-none"><?= _e('irm.positions_jml.mover_modal_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-irm-mover" aria-label="<?= _e('irm.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form id="irm-mover-index-form" method="POST" action="<?= e($basePositionPath) ?>/mover" class="form-stack" data-user-positions-map="<?= e((string) $moverPositionsJson) ?>">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

            <div class="form-group mb-none">
                <label for="mover_user_id"><?= _e('irm.positions_jml.mover_field_employee') ?></label>
                <select id="mover_user_id" name="user_id" class="form-control" data-irm-mover-user-select="true" required>
                    <option value="">
                        <?= empty($moverUsersMap) ? _e('irm.positions_jml.mover_no_active_employees') : _e('irm.positions_jml.mover_select_employee') ?>
                    </option>
                    <?php foreach ($moverUsersMap as $mu): ?>
                        <option value="<?= (int) $mu['user_id'] ?>">
                            <?= e($mu['name']) ?><?= $mu['username'] !== '' ? ' (' . e($mu['username']) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="mover_old_position_id"><?= _e('irm.positions_jml.mover_field_old_position') ?></label>
                <select id="mover_old_position_id" name="old_position_id" class="form-control" data-no-search="true" required disabled>
                    <option value=""><?= _e('irm.positions_jml.mover_select_employee_first') ?></option>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="mover_new_position_id"><?= _e('irm.positions_jml.mover_field_new_position') ?></label>
                <select id="mover_new_position_id" name="new_position_id" class="form-control" required>
                    <option value=""><?= _e('irm.positions_jml.mover_select_new_position') ?></option>
                    <?php foreach ($activePositionsList as $ap): ?>
                        <option value="<?= (int) $ap->id ?>"><?= e($ap->name) ?> (<?= e($ap->code) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="mover_effective_date"><?= _e('irm.positions_jml.mover_field_effective_date') ?></label>
                <input type="date" id="mover_effective_date" name="effective_date" class="form-control" value="<?= e($todayIso) ?>" max="<?= e($todayIso) ?>" required>
            </div>

            <div class="form-group mb-none">
                <label class="irm-checkbox-label">
                    <input type="checkbox" id="mover_is_primary" name="is_primary" value="1" checked>
                    <span><?= _e('irm.positions_jml.mover_field_is_primary') ?></span>
                </label>
            </div>

            <div class="form-group mb-none">
                <label for="mover_comment"><?= _e('irm.positions_jml.mover_field_comment') ?></label>
                <textarea id="mover_comment" name="comment" class="form-control" rows="2" maxlength="1000" placeholder="<?= _e('irm.positions_jml.mover_field_comment_ph') ?>"></textarea>
            </div>

            <p class="text-muted irm-subtext mb-none">
                <?= $isIrmEnabled ? _e('irm.positions_jml.mover_hint_irm') : _e('irm.positions_jml.mover_hint_basic') ?>
            </p>

            <div class="form-actions">
                <button type="button" class="btn btn-outline" data-modal-close="modal-irm-mover"><?= _e('irm.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-secondary" <?= empty($moverUsersMap) ? 'disabled' : '' ?>><?= svg_icon('arrow-right') ?> <?= _e('irm.positions_jml.mover_btn_submit') ?></button>
            </div>
        </form>
    </div>
</div>

<div id="modal-irm-leaver" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="irmLeaverModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="irmLeaverModalTitle" class="mt-none mb-none"><?= _e('irm.positions_jml.leaver_modal_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-irm-leaver" aria-label="<?= _e('irm.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form id="irm-leaver-index-form" method="POST" action="<?= e($basePositionPath) ?>/leaver" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

            <div class="form-group mb-none">
                <label for="leaver_user_id"><?= _e('irm.positions_jml.leaver_field_employee') ?></label>
                <select id="leaver_user_id" name="user_id" class="form-control" data-irm-leaver-user-select="true" required>
                    <option value=""><?= _e('irm.positions_jml.leaver_select_employee') ?></option>
                    <?php foreach ($leaverUsersById as $lu): ?>
                        <option value="<?= (int) $lu['id'] ?>"
                                data-is-self="<?= (int) $lu['id'] === $currentUserId ? '1' : '0' ?>"
                                data-is-active="<?= $lu['is_active'] ? '1' : '0' ?>">
                            <?= e($lu['name']) ?><?= $lu['username'] !== '' ? ' (' . e($lu['username']) . ')' : '' ?> – <?= _e('irm.positions_jml.leaver_user_positions_count', ['count' => (int) $lu['pos_count']]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="leaver_effective_date"><?= _e('irm.positions_jml.leaver_field_effective_date') ?></label>
                <input type="date" id="leaver_effective_date" name="effective_date" class="form-control" value="<?= e($todayIso) ?>" max="<?= e($todayIso) ?>" required>
            </div>

            <div class="form-group mb-none">
                <label class="irm-checkbox-label">
                    <input type="checkbox"
                           id="leaver_deactivate_account"
                           name="deactivate_account"
                           value="1"
                           data-can-deactivate="<?= $canDeactivateAccounts ? '1' : '0' ?>"
                           <?= $canDeactivateAccounts ? 'checked' : 'disabled' ?>>
                    <span><?= _e('irm.positions_jml.leaver_field_deactivate_account') ?></span>
                </label>
                <small id="leaver_deactivate_hint" class="text-muted<?= $canDeactivateAccounts ? ' is-hidden' : '' ?>">
                    <?= !$canDeactivateAccounts ? _e('irm.positions_jml.leaver_deactivate_no_permission_hint') : '' ?>
                </small>
            </div>

            <?php if (is_module_enabled(\App\Enums\SystemModule::CMDB) && !is_revisor() && (\App\Core\Session::hasPermission('cmdb.manage') || (string) \App\Core\Session::get('role_slug', '') === 'admin')): ?>
                <div class="form-group mb-none">
                    <label class="irm-checkbox-label">
                        <input type="checkbox" id="leaver_unassign_personal_cis" name="unassign_personal_cis" value="1">
                        <span><?= _e('irm.positions_jml.leaver_field_unassign_personal_cis') ?></span>
                    </label>
                    <small class="text-muted"><?= _e('irm.positions_jml.leaver_field_unassign_personal_cis_hint') ?></small>
                </div>
            <?php endif; ?>

            <div class="form-group mb-none">
                <label for="leaver_comment"><?= _e('irm.positions_jml.leaver_field_comment') ?></label>
                <textarea id="leaver_comment" name="comment" class="form-control" rows="2" maxlength="1000" placeholder="<?= _e('irm.positions_jml.leaver_field_comment_ph') ?>"></textarea>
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
