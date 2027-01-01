<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\User> $users
 * @var list<\App\Models\Role> $roles
 * @var list<\App\Models\User> $assignableStaff
 * @var \DateTimeImmutable|null $nowUtc
 * @var array{is_active: string, role_id: string, auth_source: string, q: string} $filters
 */
$canManageUsers = \App\Core\Session::hasPermission('user.manage')
    && !is_revisor();
$currentUtc = $nowUtc ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
$hasActiveFilters = $filters['q'] !== '' || $filters['is_active'] !== '' || $filters['role_id'] !== '' || $filters['auth_source'] !== '';

$resolveRoleLabel = static function (\App\Models\Role $role): string {
    $key = 'roles_permissions.roles.' . $role->slug . '.name';
    return ($role->isSystem && \App\Core\Translator::has($key)) ? __($key) : (string) $role->name;
};
$roleNameById = [];
foreach ($roles as $r) {
    $roleNameById[$r->id] = $resolveRoleLabel($r);
}
?>
<div data-admin-users-rbac="true">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral"><?= _e('admin.users.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($users)]) ?></span>
        </div>
        <div class="page-toolbar-right action-group">
            <a href="/admin/access-overview?tab=user" class="btn btn-sm btn-outline"><?= svg_icon('git-branch') ?> <?= _e('navigation.items.access_overview') ?></a>
            <?php if (\App\Core\Session::hasPermission('user.view')): ?>
                <a href="/admin/roles" class="btn btn-sm btn-outline"><?= svg_icon('shield') ?> <?= _e('admin.users.btn_roles_permissions') ?></a>
                <a href="/admin/groups" class="btn btn-sm btn-outline"><?= svg_icon('users') ?> <?= _e('navigation.items.custom_groups') ?></a>
            <?php endif; ?>
            <?php if ($canManageUsers): ?>
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-user">
                    <?= svg_icon('plus') ?> <?= _e('admin.users.btn_new_user') ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="card filter-card mb-lg">
        <form method="get" action="/admin/users" class="filter-bar">
            <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
                <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
            <?php endif; ?>
            <div class="form-group filter-field-search">
                <label for="filter-q"><?= _e('admin.users.filter_search_label') ?></label>
                <input type="text" id="filter-q" name="q" class="form-control form-control-sm" placeholder="<?= _e('admin.users.filter_search_placeholder') ?>" value="<?= e((string) $filters['q']) ?>">
            </div>

            <div class="form-group filter-field">
                <label for="filter-status"><?= _e('admin.common.status') ?></label>
                <select id="filter-status" name="is_active" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('admin.users.filter_status_all') ?></option>
                    <option value="1" <?= $filters['is_active'] === '1' ? 'selected' : '' ?>><?= _e('admin.users.filter_status_active') ?></option>
                    <option value="0" <?= $filters['is_active'] === '0' ? 'selected' : '' ?>><?= _e('admin.users.filter_status_disabled') ?></option>
                </select>
            </div>

            <div class="form-group filter-field">
                <label for="filter-role"><?= _e('admin.users.filter_role_label') ?></label>
                <select id="filter-role" name="role_id" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('admin.users.filter_role_all') ?></option>
                    <?php foreach ($roles as $r): ?>
                        <?php $localizedRole = $roleNameById[$r->id] ?? (string) $r->name; ?>
                        <option value="<?= (int) $r->id ?>" <?= $filters['role_id'] === (string) $r->id ? 'selected' : '' ?>>
                            <?= _e($r->isSystem ? 'admin.users.filter_role_system' : 'admin.users.filter_role_custom', ['name' => $localizedRole]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group filter-field">
                <label for="filter-auth"><?= _e('admin.users.filter_auth_label') ?></label>
                <select id="filter-auth" name="auth_source" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('admin.users.filter_auth_all') ?></option>
                    <option value="local" <?= $filters['auth_source'] === 'local' ? 'selected' : '' ?>><?= _e('admin.users.source_local') ?></option>
                    <option value="ldap" <?= $filters['auth_source'] === 'ldap' ? 'selected' : '' ?>><?= _e('admin.users.source_ldap') ?></option>
                    <option value="oidc" <?= $filters['auth_source'] === 'oidc' ? 'selected' : '' ?>><?= _e('admin.users.source_oidc') ?></option>
                    <option value="scim" <?= $filters['auth_source'] === 'scim' ? 'selected' : '' ?>><?= _e('admin.users.source_scim') ?></option>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('admin.common.filter') ?></button>
                <?php if ($hasActiveFilters): ?>
                    <a href="/admin/users" class="btn btn-outline btn-sm"><?= _e('admin.common.reset') ?></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <section class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null, true, 56) ?>>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th><?= _e('admin.users.th_id') ?></th>
                            <th><?= _e('admin.users.th_user') ?></th>
                            <th><?= _e('admin.users.th_email_dept') ?></th>
                            <th><?= _e('admin.users.th_role') ?></th>
                            <th><?= _e('admin.users.th_source') ?></th>
                            <th><?= _e('admin.common.status') ?></th>
                            <th><?= _e('admin.users.th_last_login') ?></th>
                            <th class="text-right"><?= _e('admin.common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($users === []): ?>
                            <tr>
                                <td colspan="8" class="empty-cell">
                                    <?= _e('admin.users.empty') ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($users as $u): ?>
                            <?php $userRoleDisplay = $roleNameById[$u->roleId] ?? (string) $u->roleName; ?>
                            <tr class="<?= !$u->isActive ? 'adm-usr-row-muted' : '' ?>">
                                <td class="text-mono">#<?= (int) $u->id ?></td>
                                <td>
                                    <strong><?= e((string) $u->fullName()) ?></strong>
                                    <div class="text-muted">@<?= e((string) $u->username) ?></div>
                                </td>
                                <td>
                                    <div><?= e((string) $u->email) ?></div>
                                    <div class="adm-usr-subtext"><?= e((string) ($u->department ?? '–')) ?></div>
                                    <?php if ($u->locationPath !== null): ?>
                                        <div class="adm-usr-subtext"><?= svg_icon('map-pin') ?> <?= e($u->locationPath) ?></div>
                                    <?php endif; ?>
                                    <?php $uCiCount = (int) (($assignedCiCounts ?? [])[$u->id] ?? 0); ?>
                                    <?php if ($uCiCount > 0): ?>
                                        <div class="mt-xs">
                                            <span class="badge badge-info"><?= _e('admin.users.assigned_devices_badge', ['count' => $uCiCount]) ?></span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $u->role === \App\Enums\UserRole::REVISOR ? 'badge-revisor' : 'badge-primary' ?>">
                                        <?= e($userRoleDisplay) ?>
                                    </span>
                                    <?php
                                    $scMemberships = ($userCenterMemberships ?? [])[$u->id] ?? [];
                                    if ($scMemberships !== []):
                                    ?>
                                        <div class="adm-usr-sc-badges">
                                            <?php foreach ($scMemberships as $m): ?>
                                                <?php $isLeadMembership = ($m['member_role'] ?? 'agent') === 'lead'; ?>
                                                <span class="badge <?= $isLeadMembership ? 'badge-info' : 'badge-neutral' ?>"
                                                      title="<?= e((string) $m['center_name']) ?> – <?= e($isLeadMembership ? \App\Enums\ServiceCenterMemberRole::LEAD->label() : \App\Enums\ServiceCenterMemberRole::AGENT->label()) ?>">
                                                    <?php if ($isLeadMembership): ?><?= svg_icon('shield') ?> <?php endif; ?><?= e((string) ($m['code_prefix'] !== '' ? $m['code_prefix'] : $m['center_name'])) ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php $srcKey = strtolower(trim((string) $u->authSource)); ?>
                                    <?php if ($srcKey === 'ldap'): ?>
                                        <span class="badge badge-info"><?= _e('admin.users.source_ldap') ?></span>
                                    <?php elseif ($srcKey === 'oidc'): ?>
                                        <span class="badge badge-info"><?= _e('admin.users.source_oidc') ?></span>
                                    <?php elseif ($srcKey === 'scim'): ?>
                                        <span class="badge badge-info"><?= _e('admin.users.source_scim') ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><?= _e('admin.users.source_local') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!$u->isActive): ?>
                                        <span class="badge badge-danger"><?= _e('admin.common.disabled') ?></span>
                                        <?php if ($u->deactivatedAt): ?>
                                            <div class="adm-usr-subtext">
                                                <?= e(format_date($u->deactivatedAt)) ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php elseif ($u->isLocked($currentUtc)): ?>
                                        <span class="badge badge-danger"><?= _e('admin.users.status_locked_attempts', ['count' => (int) $u->failedLoginAttempts]) ?></span>
                                        <?php if ($u->lockedUntil !== null): ?>
                                            <div class="adm-usr-subtext">
                                                <?= _e('admin.users.locked_until', ['datetime' => format_datetime($u->lockedUntil)]) ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php elseif ($u->failedLoginAttempts > 0): ?>
                                        <span class="badge badge-warning"><?= _e('admin.users.status_active_attempts', ['count' => (int) $u->failedLoginAttempts]) ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-success"><?= _e('admin.common.active') ?></span>
                                    <?php endif; ?>
                                    <?php if ($u->totpEnabled): ?>
                                        <div class="adm-usr-mfa-wrap">
                                            <span class="badge badge-success" title="<?= _e('admin.users.mfa_active_title') ?>"><?= _e('admin.users.mfa_active') ?></span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-mono">
                                    <?= $u->lastLoginAt !== null
                                        ? e(format_datetime($u->lastLoginAt))
                                        : '<span class="text-muted">' . _e('admin.common.never') . '</span>' ?>
                                </td>
                                <td class="adm-usr-actions-cell">
                                    <?php $isDemoLockedUser = \App\Core\DemoMode::isEnabled() && \App\Core\DemoMode::isProtectedUsername((string) $u->username); ?>
                                    <div class="action-group">
                                        <a href="<?= safe_href('/admin/access-overview?tab=user&user_id=' . (int) $u->id) ?>"
                                           class="btn btn-sm btn-outline"
                                           title="<?= _e('admin.access_overview.inline.btn_user_inspector_title') ?>">
                                            <?= svg_icon('eye') ?>
                                        </a>
                                        <?php if ($canManageUsers): ?>
                                            <?php if ($isDemoLockedUser): ?>
                                                <span class="badge badge-neutral" title="<?= _e('admin.users.demo_protected_title') ?>">
                                                    <?= svg_icon('lock') ?> <?= _e('admin.users.demo_protected_badge') ?>
                                                </span>
                                            <?php else: ?>
                                            <a href="/admin/users/<?= (int) $u->id ?>/edit" class="btn btn-sm btn-outline">
                                                <?= svg_icon('edit') ?> <?= _e('admin.common.edit') ?>
                                            </a>
                                            <?php if ($u->isActive && !$u->isManagedExternally()): ?>
                                                <form method="post" action="/admin/users/<?= (int) $u->id ?>/send-password-reset" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline" title="<?= _e('admin.users.btn_reset_mail_title') ?>" data-confirm="<?= _e('admin.users.confirm_reset_mail', ['email' => (string) $u->email]) ?>" data-confirm-title="<?= _e('admin.users.confirm_reset_mail_title') ?>" data-confirm-type="primary" data-confirm-btn="<?= _e('admin.users.confirm_reset_mail_btn') ?>">
                                                        <?= svg_icon('key') ?> <?= _e('admin.users.btn_reset_mail') ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($u->failedLoginAttempts > 0 || $u->lockedUntil !== null): ?>
                                                <form method="post" action="/admin/users/<?= (int) $u->id ?>/reset-failed-logins" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-warning" title="<?= _e('admin.users.btn_reset_failed_title') ?>" data-confirm="<?= _e('admin.users.confirm_reset_failed', ['username' => (string) $u->username]) ?>" data-confirm-title="<?= _e('admin.users.confirm_reset_failed_title') ?>" data-confirm-type="warning" data-confirm-btn="<?= _e('admin.common.reset') ?>">
                                                        <?= svg_icon('unlock') ?> <?= _e('admin.users.btn_reset_failed') ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($u->totpEnabled && \App\Core\Session::hasPermission('auth_security.manage')): ?>
                                                <form method="post" action="/admin/users/<?= (int) $u->id ?>/reset-mfa" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-warning" title="<?= _e('admin.users.btn_reset_mfa_title') ?>" data-confirm="<?= _e('admin.users.confirm_reset_mfa', ['username' => (string) $u->username]) ?>" data-confirm-title="<?= _e('admin.users.confirm_reset_mfa_title') ?>" data-confirm-type="warning" data-confirm-btn="<?= _e('admin.users.confirm_reset_mfa_btn') ?>">
                                                        <?= svg_icon('shield') ?> <?= _e('admin.users.btn_reset_mfa') ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($u->isActive): ?>
                                                <button type="button" class="btn btn-sm btn-outline text-danger" data-deactivate-user-id="<?= (int) $u->id ?>" data-deactivate-user-name="<?= e((string) $u->fullName()) ?>">
                                                    <?= svg_icon('ban') ?> <?= _e('admin.common.deactivate') ?>
                                                </button>
                                            <?php else: ?>
                                                <form method="post" action="/admin/users/<?= (int) $u->id ?>/toggle-active" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="deactivate" value="0">
                                                    <button type="submit" class="btn btn-sm btn-outline text-success" data-confirm="<?= _e('admin.users.confirm_reactivate') ?>" data-confirm-title="<?= _e('admin.users.confirm_reactivate_title') ?>" data-confirm-type="primary" data-confirm-btn="<?= _e('admin.users.btn_reactivate') ?>">
                                                        <?= svg_icon('check') ?> <?= _e('admin.users.btn_reactivate') ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
        </div>
        <?php $paginationItemCount = count($users); require dirname(__DIR__) . '/partials/pagination.php'; ?>
    </section>
</div>

<?php if ($canManageUsers): ?>
<!-- Neuanlage-Dialog (Modal) -->
<div id="modal-create-user" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createUserModalTitle">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 id="createUserModalTitle" class="mt-none mb-none"><?= _e('admin.users.create_modal_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-user" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form method="post" action="/admin/users" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-none">
                <label for="username"><?= _e('admin.users.field_username') ?></label>
                <input type="text" id="username" name="username" class="form-control" required minlength="3" maxlength="50" placeholder="<?= _e('admin.users.field_username_ph') ?>">
            </div>

            <div class="form-group mb-none">
                <label for="email"><?= _e('admin.users.field_email') ?></label>
                <input type="email" id="email" name="email" class="form-control" required placeholder="<?= _e('admin.users.field_email_ph') ?>">
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="first_name"><?= _e('admin.users.field_first_name') ?></label>
                    <input type="text" id="first_name" name="first_name" class="form-control" required>
                </div>
                <div class="form-group mb-none">
                    <label for="last_name"><?= _e('admin.users.field_last_name') ?></label>
                    <input type="text" id="last_name" name="last_name" class="form-control" required>
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="role_id"><?= _e('admin.users.field_role') ?></label>
                <select id="role_id" name="role_id" class="form-control" required>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= (int) $r->id ?>">
                            <?= e($roleNameById[$r->id] ?? (string) $r->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="department"><?= _e('admin.users.field_department') ?></label>
                    <input type="text" id="department" name="department" class="form-control" placeholder="<?= _e('admin.users.field_department_ph') ?>">
                </div>

                <div class="form-group mb-none">
                    <label for="phone"><?= _e('admin.users.field_phone') ?></label>
                    <input type="text" id="phone" name="phone" class="form-control" placeholder="<?= _e('admin.users.field_phone_ph') ?>">
                </div>
            </div>

            <?php if (!empty($activeLocations)): ?>
                <div class="form-group mb-none">
                    <label for="create_user_location_id"><?= _e('admin.users.field_location') ?></label>
                    <select id="create_user_location_id" name="location_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('admin.users.field_location_none') ?></option>
                        <?php foreach ($activeLocations as $locOpt): ?>
                            <option value="<?= (int) $locOpt->id ?>"><?= e($locOpt->fullPath) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="form-group mb-none">
                <label for="password"><?= _e('admin.users.field_password_create') ?></label>
                <input type="password" id="password" name="password" class="form-control" required minlength="8">
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-user"><?= _e('admin.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('admin.users.btn_create_submit') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Deaktivierungs-Dialog (Modal) -->
<div id="deactivateDialog" class="adm-usr-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="deactivateModalTitle">
    <div class="adm-usr-modal-card">
        <form method="post" id="deactivateForm" action="" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <input type="hidden" name="deactivate" value="1">

            <div class="card-header">
                <h2 id="deactivateModalTitle" class="text-danger"><?= _e('admin.users.deactivate_modal_title') ?></h2>
            </div>

            <p class="adm-usr-modal-text text-bold" id="deactivateUserName"></p>
            <p class="adm-usr-modal-text text-muted">
                <?= _e('admin.users.deactivate_modal_hint') ?>
            </p>

            <div class="form-group adm-usr-modal-box">
                <label for="reassign_tickets_to"><?= _e('admin.users.deactivate_reassign_label') ?></label>
                <select id="reassign_tickets_to" name="reassign_tickets_to" class="form-control" data-searchable="true">
                    <option value=""><?= _e('admin.users.deactivate_reassign_none') ?></option>
                    <?php foreach ($assignableStaff as $staff): ?>
                        <?php $staffRoleDisplay = $roleNameById[$staff->roleId] ?? (string) $staff->roleName; ?>
                        <option value="<?= (int) $staff->id ?>">
                            <?= e((string) $staff->fullName()) ?> (<?= e($staffRoleDisplay) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-secondary" data-deactivate-close="true"><?= _e('admin.common.cancel') ?></button>
                <button type="submit" class="btn btn-danger"><?= _e('admin.users.deactivate_submit_btn') ?></button>
            </div>
        </form>
    </div>
</div>
