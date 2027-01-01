<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\Role> $roles
 * @var array<int, int> $userCounts
 * @var array<int, int> $scAssignmentCounts
 * @var list<\App\Enums\UserRole> $baseRoles
 * @var list<\App\Models\PermissionGrantRequest> $pendingGrants
 * @var list<string>|null $dualControlSlugs
 * @var bool $isSystemAdmin
 */
$canManageRoles = \App\Core\Session::hasPermission('role.manage')
    && !is_revisor();
$canManageUsers = (bool) ($canManageUsers ?? (\App\Core\Session::hasPermission('user.manage') && !is_revisor()));
$isSystemAdmin = (bool) ($isSystemAdmin ?? false);
$scAssignmentCounts = $scAssignmentCounts ?? [];
$inlineImpactMap = $inlineImpactMap ?? [];
$assignableRoleIds = $assignableRoleIds ?? [];
$roleAssignState = $roleAssignState ?? null;
$roleAssignStateJson = $roleAssignState !== null
    ? (string) json_encode(
        $roleAssignState,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    )
    : '';

$resolveRoleLabel = static function (\App\Models\Role $role): string {
    $key = 'roles_permissions.roles.' . $role->slug . '.name';
    return ($role->isSystem && \App\Core\Translator::has($key)) ? __($key) : (string) $role->name;
};
$resolveRoleDesc = static function (\App\Models\Role $role): ?string {
    $key = 'roles_permissions.roles.' . $role->slug . '.description';
    if ($role->isSystem && \App\Core\Translator::has($key)) {
        return __($key);
    }
    return $role->description;
};
?>
<div data-admin-users-rbac="true"<?= $roleAssignStateJson !== '' ? ' data-role-assign-state="' . e($roleAssignStateJson) . '"' : '' ?>>

<?php if (!empty($pendingGrants)): ?>
    <section class="card mb-lg adm-rbac-pending-card" data-table-fullscreen-card="true" data-fs-key="admin_roles_pending_grants">
        <div class="card-header flex-between">
            <h2 class="adm-rbac-heading-icon">
                <?= svg_icon('shield') ?> <?= _e('admin.roles.pending.heading', ['count' => count($pendingGrants)]) ?>
            </h2>
            <span class="badge badge-warning"><?= _e('admin.roles.pending.badge_active') ?></span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th><?= _e('admin.roles.pending.th_role') ?></th>
                        <th><?= _e('admin.roles.pending.th_permission') ?></th>
                        <th><?= _e('admin.roles.pending.th_requester') ?></th>
                        <th><?= _e('admin.roles.pending.th_timestamp') ?></th>
                        <th class="text-right"><?= _e('admin.roles.pending.th_action') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingGrants as $grant): ?>
                        <?php
                        $grantRoleKey = ($grant->roleSlug !== null && $grant->roleSlug !== '')
                            ? ('roles_permissions.roles.' . $grant->roleSlug . '.name')
                            : '';
                        $grantRoleLabel = ($grantRoleKey !== '' && \App\Core\Translator::has($grantRoleKey))
                            ? __($grantRoleKey)
                            : ($grant->roleName ?? __('admin.common.role_fallback', ['id' => (int) $grant->roleId]));
                        ?>
                        <tr>
                            <td>
                                <?php if ($grant->grantType === \App\Enums\PermissionGrantType::DUAL_CONTROL_REMOVAL): ?>
                                    <span class="badge badge-neutral"><?= _e('admin.roles.pending.global_dc_badge') ?></span>
                                <?php else: ?>
                                    <strong><?= e($grantRoleLabel) ?></strong>
                                    <code class="adm-rbac-code-sub"><?= e((string) ($grant->roleSlug ?? '')) ?></code>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($grant->grantType === \App\Enums\PermissionGrantType::DUAL_CONTROL_REMOVAL): ?>
                                    <span class="badge badge-warning"><?= _e('admin.roles.pending.badge_remove_dc') ?></span>
                                    <code><?= e((string) $grant->permissionSlug) ?></code>
                                    <div class="adm-rbac-subtext"><?= e(\App\Models\Permission::translateDescription($grant->permissionSlug, $grant->permissionDescription) ?: __('admin.roles.pending.remove_dc_fallback_desc')) ?></div>
                                <?php elseif ($grant->grantType === \App\Enums\PermissionGrantType::ROLE_ASSIGNMENT): ?>
                                    <span class="badge badge-revisor"><?= _e('admin.roles.pending.badge_privileged_role') ?></span>
                                    <div class="adm-rbac-subtext">
                                        <?= _e('admin.roles.pending.target_user_label') ?> <strong><?= e((string) ($grant->targetUserName ?? __('admin.common.user_fallback', ['id' => (int) $grant->targetUserId]))) ?></strong>
                                    </div>
                                    <?php if ($grant->reason !== null && trim($grant->reason) !== ''): ?>
                                        <div class="adm-rbac-subtext"><?= e(trim($grant->reason)) ?></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <code><?= e((string) $grant->permissionSlug) ?></code>
                                    <div class="adm-rbac-subtext"><?= e(\App\Models\Permission::translateDescription($grant->permissionSlug, $grant->permissionDescription) ?: __('admin.roles.pending.sensitive_perm_fallback')) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e((string) ($grant->requesterName ?? __('admin.common.user_fallback', ['id' => (int) $grant->requestedByUserId]))) ?>
                                <?php if ($grant->requestedByUserId === \App\Core\Session::userId()): ?>
                                    <span class="badge badge-neutral"><?= _e('admin.roles.pending.own_request_badge') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-mono"><?= e(format_datetime($grant->createdAt)) ?></td>
                            <td class="adm-rbac-actions-cell">
                                <?php
                                $currentUid = \App\Core\Session::userId();
                                $isSelfOrBeneficiary = $grant->requestedByUserId === $currentUid
                                    || ($grant->targetUserId !== null && $grant->targetUserId === $currentUid);
                                ?>
                                <?php if ($isSelfOrBeneficiary): ?>
                                    <span class="text-muted" title="<?= _e('admin.roles.pending.waiting_reviewer_title') ?>">
                                        <?= svg_icon('lock') ?> <?= _e('admin.roles.pending.waiting_reviewer') ?>
                                    </span>
                                <?php elseif ($canManageRoles): ?>
                                    <div class="action-group">
                                        <form method="post" action="/admin/roles/permission-grants/<?= (int) $grant->id ?>/approve" class="inline-form"
                                              data-confirm="<?= _e('admin.roles.pending.confirm_approve') ?>"
                                              data-confirm-title="<?= _e('admin.roles.pending.confirm_approve_title') ?>"
                                              data-confirm-type="warning"
                                              data-confirm-btn="<?= _e('admin.roles.pending.btn_approve') ?>">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="return_url" value="/admin/roles">
                                            <button type="submit" class="btn btn-sm btn-secondary">
                                                <?= svg_icon('check') ?> <?= _e('admin.roles.pending.btn_approve') ?>
                                            </button>
                                        </form>
                                        <form method="post" action="/admin/roles/permission-grants/<?= (int) $grant->id ?>/reject" class="inline-form"
                                              data-confirm="<?= _e('admin.roles.pending.confirm_reject') ?>"
                                              data-confirm-title="<?= _e('admin.roles.pending.confirm_reject_title') ?>"
                                              data-confirm-type="danger"
                                              data-confirm-btn="<?= _e('admin.roles.pending.btn_reject') ?>">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="return_url" value="/admin/roles">
                                            <button type="submit" class="btn btn-sm btn-outline text-danger">
                                                <?= svg_icon('x') ?> <?= _e('admin.roles.pending.btn_reject') ?>
                                            </button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted"><?= _e('admin.common.read_only') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($pendingGrants);
        $tableFooterKey = 'admin_roles_pending_grants';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </section>
<?php endif; ?>

<section class="card" data-table-fullscreen-card="true" data-fs-key="admin_roles_list">
    <div class="card-header flex-between">
        <span class="badge badge-neutral"><?= _e('admin.roles.count_badge', ['count' => count($roles)]) ?></span>
        <div class="action-group">
            <a href="/admin/access-overview?tab=impact&entity=role" class="btn btn-sm btn-outline"><?= svg_icon('git-branch') ?> <?= _e('navigation.items.access_overview') ?></a>
            <a href="/admin/roles/dual-control" class="btn btn-sm btn-outline"><?= svg_icon('shield') ?> <?= _e('admin.roles.btn_manage_dual_control') ?></a>
            <a href="/admin/users" class="btn btn-sm btn-outline"><?= svg_icon('users') ?> <?= _e('admin.roles.btn_user_management') ?></a>
            <?php if ($canManageRoles): ?>
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-role">
                    <?= svg_icon('plus') ?> <?= _e('admin.roles.btn_new_role') ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th><?= _e('admin.roles.th_id_slug') ?></th>
                        <th><?= _e('admin.roles.th_role') ?></th>
                        <th><?= _e('admin.roles.th_type') ?></th>
                        <th><?= _e('admin.roles.th_base_role') ?></th>
                        <th><?= _e('admin.roles.th_users') ?></th>
                        <th><?= _e('admin.roles.th_permissions') ?></th>
                        <th class="text-right"><?= _e('admin.common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($roles as $r): ?>
                        <?php
                        $assigned = $userCounts[$r->id] ?? 0;
                        $roleLabel = $resolveRoleLabel($r);
                        $roleDesc = $resolveRoleDesc($r);
                        ?>
                        <tr>
                            <td>
                                <div class="text-mono text-bold">#<?= (int) $r->id ?></div>
                                <code class="adm-rbac-code-sub"><?= e((string) $r->slug) ?></code>
                            </td>
                            <td>
                                <strong><?= e($roleLabel) ?></strong>
                                <?php if ($roleDesc !== null && $roleDesc !== ''): ?>
                                    <div class="adm-rbac-subtext">
                                        <?= e($roleDesc) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($r->isSystem): ?>
                                    <span class="badge badge-neutral"><?= _e('admin.roles.badge_system_role') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-warning"><?= _e('admin.roles.badge_custom_role') ?></span>
                                <?php endif; ?>
                                <?php if ($r->isPrivileged($dualControlSlugs ?? [])): ?>
                                    <div class="adm-rbac-badge-wrap">
                                        <span class="badge badge-revisor" title="<?= _e('admin.roles.badge_4ap_role_title') ?>">
                                            <?= svg_icon('shield') ?> <?= _e('admin.roles.badge_4ap_role') ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-primary">
                                    <?= e((string) $r->baseRole->label()) ?>
                                </span>
                            </td>
                            <td>
                                <a href="/admin/users?role_id=<?= (int) $r->id ?>" class="text-mono">
                                    <?= _e('admin.roles.assigned_users_count', ['count' => (int) $assigned]) ?>
                                </a>
                            </td>
                            <td>
                                <span class="badge badge-success">
                                    <?= _e('admin.roles.active_perms_count', ['count' => format_number(count($r->permissionSlugs))]) ?>
                                </span>
                            </td>
                            <td class="adm-rbac-actions-cell">
                                <?php
                                $isDemoLockedRole = \App\Core\DemoMode::isEnabled() && \App\Core\DemoMode::isProtectedRole($r->isSystem, (string) $r->slug);
                                $isPrivilegedRole = $r->isPrivileged($dualControlSlugs ?? [])
                                    || in_array($r->baseRole, [\App\Enums\UserRole::ADMIN, \App\Enums\UserRole::REVISOR], true);
                                $canEditRole = $canManageRoles && !$r->isSystem && !$isDemoLockedRole && ($isSystemAdmin || !$isPrivilegedRole);
                                $scAssignments = (int) ($scAssignmentCounts[$r->id] ?? 0);
                                $roleImpact = $inlineImpactMap[$r->id] ?? null;
                                ?>
                                <div class="action-group">
                                    <a href="<?= safe_href('/admin/access-overview?tab=impact&entity=role&id=' . (int) $r->id) ?>"
                                       class="btn btn-sm btn-outline"
                                       title="<?= e($roleImpact !== null ? $roleImpact->summaryText : __('admin.access_overview.inline.btn_impact_title')) ?>">
                                        <?= svg_icon('git-branch') ?>
                                        <?php if ($roleImpact !== null && $roleImpact->warningCount > 0): ?>
                                            <span class="badge badge-warning"><?= (int) $roleImpact->warningCount ?></span>
                                        <?php endif; ?>
                                    </a>
                                    <?php if ($isDemoLockedRole): ?>
                                        <span class="badge badge-neutral" title="<?= _e('admin.roles.badge_demo_title') ?>">
                                            <?= svg_icon('lock') ?> <?= _e('admin.roles.badge_demo_protected') ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($canEditRole): ?>
                                        <button type="button"
                                                class="btn btn-sm btn-outline"
                                                data-modal-open="modal-edit-role"
                                                data-role-edit-trigger="true"
                                                data-role-id="<?= (int) $r->id ?>"
                                                data-role-slug="<?= e((string) $r->slug) ?>"
                                                data-role-name="<?= e((string) $r->name) ?>"
                                                data-role-description="<?= e((string) ($r->description ?? '')) ?>"
                                                data-role-base="<?= e((string) $r->baseRole->value) ?>"
                                                data-role-base-label="<?= e((string) $r->baseRole->label()) ?>"
                                                data-role-users="<?= (int) $assigned ?>"
                                                data-role-sc-assignments="<?= $scAssignments ?>"
                                                title="<?= _e('admin.roles.btn_edit_title') ?>">
                                            <?= svg_icon('edit') ?> <?= _e('admin.common.edit') ?>
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canManageUsers && isset($assignableRoleIds[$r->id])): ?>
                                        <button type="button"
                                                class="btn btn-sm btn-outline"
                                                data-role-assign-users="<?= (int) $r->id ?>"
                                                title="<?= _e('admin.roles.btn_assign_users_title') ?>">
                                            <?= svg_icon('users') ?> <?= _e('admin.roles.btn_assign_users') ?>
                                        </button>
                                    <?php endif; ?>
                                    <a href="/admin/roles/<?= (int) $r->id ?>/permissions" class="btn btn-sm btn-outline">
                                        <?= $isDemoLockedRole ? _e('admin.roles.btn_view_permissions') : _e('admin.roles.btn_permissions') ?>
                                    </a>

                                    <?php if ($canManageRoles && !$r->isSystem): ?>
                                        <?php if ($assigned === 0): ?>
                                            <form method="post" action="/admin/roles/<?= (int) $r->id ?>/delete" class="inline-form" data-confirm="<?= _e('admin.roles.confirm_delete', ['name' => $roleLabel]) ?>" data-confirm-title="<?= _e('admin.roles.confirm_delete_title') ?>">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline text-danger">
                                                    <?= svg_icon('trash') ?> <?= _e('admin.common.delete') ?>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-sm btn-outline adm-rbac-btn-locked" disabled title="<?= _e('admin.roles.btn_delete_locked_title', ['count' => (int) $assigned]) ?>">
                                                <?= svg_icon('trash') ?> <?= _e('admin.roles.btn_delete_locked') ?>
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
    </div>
    <?php
    $tableFooterTotal = count($roles);
    $tableFooterKey = 'admin_roles_list';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</section>

<?php if ($canManageRoles): ?>
<div id="modal-create-role" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createRoleModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="createRoleModalTitle" class="mt-none mb-none"><?= _e('admin.roles.create_modal_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-role" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form method="post" action="/admin/roles" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-none">
                <label for="slug"><?= _e('admin.roles.field_slug') ?></label>
                <input type="text" id="slug" name="slug" class="form-control" required minlength="2" maxlength="50" pattern="^[a-z0-9_-]+$" placeholder="<?= _e('admin.roles.field_slug_ph') ?>">
                <small class="text-muted"><?= _e('admin.roles.field_slug_hint') ?></small>
            </div>

            <div class="form-group mb-none">
                <label for="name"><?= _e('admin.roles.field_name') ?></label>
                <input type="text" id="name" name="name" class="form-control" required maxlength="100" placeholder="<?= _e('admin.roles.field_name_ph') ?>">
            </div>

            <div class="form-group mb-none">
                <label for="description"><?= _e('admin.common.description') ?></label>
                <textarea id="description" name="description" class="form-control" rows="2"></textarea>
            </div>

            <div class="form-group mb-none">
                <label for="base_role"><?= _e('admin.roles.field_base_role') ?></label>
                <select id="base_role" name="base_role" class="form-control" data-no-search="true" required>
                    <?php foreach ($baseRoles as $bRole): ?>
                        <?php $isPrivOption = in_array($bRole, [\App\Enums\UserRole::ADMIN, \App\Enums\UserRole::REVISOR], true); ?>
                        <option value="<?= e((string) $bRole->value) ?>"<?= (!$isSystemAdmin && $isPrivOption) ? ' disabled' : '' ?>>
                            <?= e((string) $bRole->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-role"><?= _e('admin.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('admin.roles.btn_create_submit') ?></button>
            </div>
        </form>
    </div>
</div>

<div id="modal-edit-role"
     class="app-modal-overlay"
     data-modal-overlay="true"
     data-is-system-admin="<?= $isSystemAdmin ? '1' : '0' ?>"
     role="dialog"
     aria-modal="true"
     aria-labelledby="editRoleModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="editRoleModalTitle" class="mt-none mb-none"><?= _e('admin.roles.edit_modal_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-edit-role" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form id="form-edit-role" method="post" action="/admin/roles/0" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <input type="hidden" id="edit_base_role_fallback" name="base_role" value="" disabled>

            <div class="adm-rbac-edit-meta">
                <span><?= _e('admin.roles.edit_slug_label') ?> <code id="edit_role_slug_display"></code></span>
                <span class="badge badge-neutral" id="edit_role_users_badge"></span>
            </div>

            <div class="form-group mb-none">
                <label for="edit_role_name"><?= _e('admin.roles.field_name') ?></label>
                <input type="text" id="edit_role_name" name="name" class="form-control" required maxlength="100" placeholder="<?= _e('admin.roles.field_name_ph') ?>">
            </div>

            <div class="form-group mb-none">
                <label for="edit_role_description"><?= _e('admin.common.description') ?></label>
                <textarea id="edit_role_description" name="description" class="form-control" rows="2" maxlength="500"></textarea>
            </div>

            <div class="form-group mb-none">
                <label for="edit_base_role"><?= _e('admin.roles.field_base_role') ?></label>
                <select id="edit_base_role" name="base_role" class="form-control" data-no-search="true" required>
                    <?php foreach ($baseRoles as $bRole): ?>
                        <option value="<?= e((string) $bRole->value) ?>">
                            <?= e((string) $bRole->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small id="edit_base_role_hint" class="text-muted is-hidden"></small>
            </div>

            <div id="edit_base_role_lock_notice" class="adm-rbac-base-notice is-hidden" role="status">
                <span class="adm-rbac-base-notice-icon"><?= svg_icon('lock') ?></span>
                <span id="edit_base_role_lock_text"></span>
            </div>

            <div id="edit_base_role_impact_notice" class="adm-rbac-base-notice is-hidden" role="status">
                <span class="adm-rbac-base-notice-icon"><?= svg_icon('warning') ?></span>
                <span id="edit_base_role_impact_text"></span>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-edit-role"><?= _e('admin.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('admin.roles.btn_edit_submit') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canManageUsers && $roleAssignState !== null): ?>
<div id="modal-assign-role-users"
     class="app-modal-overlay"
     data-modal-overlay="true"
     role="dialog"
     aria-modal="true"
     aria-labelledby="role-assign-modal-title">
    <div class="app-modal-dialog adm-sc-modal adm-sc-modal-xl">
        <div class="adm-sc-modal-header">
            <h3 id="role-assign-modal-title"><?= _e('admin.roles.assign_modal.title_default') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-assign-role-users" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form id="form-assign-role-users" method="post" action="/admin/roles/0/users" class="adm-sc-modal-form">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="adm-rbac-assign-meta-bar">
                <div class="inline-cluster">
                    <span><?= _e('admin.roles.edit_slug_label') ?> <code id="role-assign-slug-display"></code></span>
                    <span class="badge badge-primary" id="role-assign-base-badge"></span>
                    <span class="badge badge-revisor is-hidden" id="role-assign-4ap-badge"><?= svg_icon('shield') ?> <?= _e('admin.roles.badge_4ap_role') ?></span>
                </div>
                <span class="text-muted"><?= _e('admin.roles.assign_modal.meta_hint') ?></span>
            </div>

            <div class="adm-sc-modal-tabs" role="tablist">
                <button type="button" role="tab" aria-selected="true" class="adm-sc-modal-tab-btn active" data-role-assign-tab="assign">
                    <?= svg_icon('plus') ?> <?= _e('admin.roles.assign_modal.tab_assign') ?>
                    <span class="badge badge-primary" id="role-assign-selected-count">0</span>
                </button>
                <button type="button" role="tab" aria-selected="false" class="adm-sc-modal-tab-btn" data-role-assign-tab="current">
                    <?= svg_icon('users') ?> <?= _e('admin.roles.assign_modal.tab_current') ?>
                    <span class="badge badge-neutral" id="role-assign-current-count">0</span>
                </button>
            </div>

            <div class="adm-sc-modal-body">
                <div id="role-assign-panel-assign" class="adm-sc-modal-panel active" role="tabpanel">
                    <div id="role-assign-4ap-notice" class="adm-rbac-base-notice mb-md is-hidden" role="status">
                        <span class="adm-rbac-base-notice-icon"><?= svg_icon('shield') ?></span>
                        <span id="role-assign-4ap-text"></span>
                    </div>

                    <div id="role-assign-dual-list"></div>

                    <div class="adm-rbac-assign-impact-stack">
                        <div id="role-assign-groups-notice" class="adm-rbac-info-notice is-hidden" role="status">
                            <span class="adm-rbac-info-notice-icon"><?= svg_icon('info') ?></span>
                            <span id="role-assign-groups-text"></span>
                        </div>
                        <div id="role-assign-extra-notice" class="adm-rbac-base-notice is-hidden" role="status">
                            <span class="adm-rbac-base-notice-icon"><?= svg_icon('warning') ?></span>
                            <span id="role-assign-extra-text"></span>
                        </div>
                    </div>
                </div>

                <div id="role-assign-panel-current" class="adm-sc-modal-panel" role="tabpanel">
                    <div class="adm-sc-effective-controls">
                        <input type="search"
                               id="role-assign-current-search"
                               class="form-control form-control-sm"
                               placeholder="<?= _e('admin.roles.assign_modal.current_search_ph') ?>"
                               aria-label="<?= _e('admin.roles.assign_modal.current_search_ph') ?>">
                    </div>
                    <div id="role-assign-current-list" class="adm-sc-effective-list"></div>
                </div>
            </div>

            <div class="adm-sc-modal-footer flex-between">
                <span id="role-assign-footer-summary" class="text-sm text-muted"></span>
                <div class="form-actions">
                    <button type="button" class="btn btn-outline" data-modal-close="modal-assign-role-users"><?= _e('admin.common.cancel') ?></button>
                    <button type="submit" id="role-assign-submit-btn" class="btn btn-primary" disabled><?= _e('admin.roles.assign_modal.btn_submit_default') ?></button>
                </div>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
</div>
