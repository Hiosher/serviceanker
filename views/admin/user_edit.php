<?php
declare(strict_types=1);

/**
 * @var \App\Models\User $user
 * @var list<\App\Models\Role> $roles
 * @var list<string>|null $dualControlSlugs
 * @var \DateTimeImmutable|null $nowUtc
 */
$currentUtc = $nowUtc ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
$isLocked = $user->isLocked($currentUtc);

$resolveRoleLabel = static function (\App\Models\Role $role): string {
    $key = 'roles_permissions.roles.' . $role->slug . '.name';
    return ($role->isSystem && \App\Core\Translator::has($key)) ? __($key) : (string) $role->name;
};
$roleNameById = [];
foreach ($roles as $r) {
    $roleNameById[$r->id] = $resolveRoleLabel($r);
}
$userRoleDisplay = $roleNameById[$user->roleId] ?? (string) $user->roleName;
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/admin/users" class="btn btn-sm btn-outline"><?= svg_icon('arrow-left') ?> <?= _e('admin.common.back') ?></a>
    </div>
    <div class="page-toolbar-right">
        <a href="<?= safe_href('/admin/access-overview?tab=user&user_id=' . (int) $user->id) ?>" class="btn btn-sm btn-outline">
            <?= svg_icon('git-branch') ?> <?= _e('admin.access_overview.inline.btn_open_inspector') ?>
        </a>
    </div>
</div>

<?php if (isset($governanceProfile) && $governanceProfile instanceof \App\DTOs\AccessGovernance\EffectiveUserProfileDto): ?>
    <div class="adm-gov-inline-strip mb-lg">
        <div class="inline-cluster">
            <strong><?= svg_icon('git-branch') ?> <?= _e('admin.access_overview.inline.user_impact_label') ?></strong>
            <span class="badge badge-neutral"><?= _e('admin.access_overview.inline.user_sc_count', ['count' => count($governanceProfile->serviceCenters)]) ?></span>
            <span class="badge badge-neutral"><?= _e('admin.access_overview.inline.user_group_count', ['count' => count($governanceProfile->customGroups)]) ?></span>
            <span class="badge badge-neutral"><?= _e('admin.access_overview.inline.user_pos_count', ['count' => count($governanceProfile->positions)]) ?></span>
            <?php if ($governanceProfile->findings !== []): ?>
                <span class="badge badge-warning"><?= svg_icon('alert-triangle') ?> <?= _e('admin.access_overview.inline.warnings_count', ['count' => count($governanceProfile->findings)]) ?></span>
            <?php endif; ?>
        </div>
        <a href="<?= safe_href('/admin/access-overview?tab=user&user_id=' . (int) $user->id) ?>" class="btn btn-sm btn-outline">
            <?= svg_icon('eye') ?> <?= _e('admin.access_overview.inline.btn_full_analysis') ?>
        </a>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header flex-between">
        <div class="badge-list">
            <span class="badge badge-neutral text-mono">@<?= e((string) $user->username) ?> (#<?= (int) $user->id ?>)</span>

            <?php if ($user->isManagedExternally()): ?>
                <span class="badge badge-info" title="<?= _e('admin.users.edit.badge_ldap_title') ?>"><?= _e('admin.users.edit.badge_ldap') ?></span>
            <?php else: ?>
                <span class="badge badge-neutral"><?= _e('admin.users.edit.badge_local') ?></span>
            <?php endif; ?>

            <span class="badge badge-primary"><?= e($userRoleDisplay) ?></span>

            <?php if (!$user->isActive): ?>
                <span class="badge badge-danger"><?= _e('admin.common.disabled') ?></span>
            <?php elseif ($isLocked): ?>
                <span class="badge badge-danger"><?= _e('admin.users.status_locked_attempts', ['count' => (int) $user->failedLoginAttempts]) ?></span>
            <?php elseif ($user->failedLoginAttempts > 0): ?>
                <span class="badge badge-warning"><?= _e('admin.users.status_active_attempts', ['count' => (int) $user->failedLoginAttempts]) ?></span>
            <?php else: ?>
                <span class="badge badge-success"><?= _e('admin.common.active') ?></span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($user->isManagedExternally()): ?>
        <div class="alert alert-warning mb-lg">
            <?= _e('admin.users.edit.ldap_readonly_notice') ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/admin/users/<?= (int) $user->id ?>/edit" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <fieldset class="adm-usr-fieldset">
            <legend class="adm-usr-legend"><?= _e('admin.users.edit.legend_master_data') ?></legend>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="first_name"><?= _e('admin.users.field_first_name') ?></label>
                    <input type="text" id="first_name" name="first_name" class="form-control" required value="<?= e((string) $user->firstName) ?>">
                </div>
                <div class="form-group">
                    <label for="last_name"><?= _e('admin.users.field_last_name') ?></label>
                    <input type="text" id="last_name" name="last_name" class="form-control" required value="<?= e((string) $user->lastName) ?>">
                </div>
            </div>

            <div class="grid-two-col adm-usr-grid-spaced">
                <div class="form-group">
                    <label for="username"><?= _e('admin.users.field_username') ?></label>
                    <input type="text" id="username" name="username" class="form-control" required minlength="3" maxlength="50" value="<?= e((string) $user->username) ?>">
                </div>
                <div class="form-group">
                    <label for="email"><?= _e('admin.users.field_email') ?></label>
                    <input type="email" id="email" name="email" class="form-control" required value="<?= e((string) $user->email) ?>">
                </div>
            </div>

            <div class="grid-two-col adm-usr-grid-spaced">
                <div class="form-group">
                    <label for="department"><?= _e('admin.users.field_department') ?></label>
                    <input type="text" id="department" name="department" class="form-control" value="<?= e((string) ($user->department ?? '')) ?>" placeholder="<?= _e('admin.users.field_department_ph') ?>">
                </div>
                <div class="form-group">
                    <label for="phone"><?= _e('admin.users.field_phone') ?></label>
                    <input type="text" id="phone" name="phone" class="form-control" value="<?= e((string) ($user->phone ?? '')) ?>" placeholder="<?= _e('admin.users.edit.field_phone_ph') ?>">
                </div>
            </div>

            <div class="form-group adm-usr-grid-spaced">
                <label for="edit_user_location_id"><?= _e('admin.users.field_location') ?></label>
                <select id="edit_user_location_id" name="location_id" class="form-control" data-searchable="true">
                    <option value=""><?= _e('admin.users.field_location_none') ?></option>
                    <?php foreach (($activeLocations ?? []) as $locOpt): ?>
                        <option value="<?= (int) $locOpt->id ?>" <?= $user->locationId === $locOpt->id ? 'selected' : '' ?>>
                            <?= e($locOpt->fullPath) ?>
                        </option>
                    <?php endforeach; ?>
                    <?php if ($user->locationId !== null && $user->locationPath !== null): ?>
                        <?php
                        $locInActive = false;
                        foreach (($activeLocations ?? []) as $locOpt) {
                            if ($locOpt->id === $user->locationId) {
                                $locInActive = true;
                                break;
                            }
                        }
                        ?>
                        <?php if (!$locInActive): ?>
                            <option value="<?= (int) $user->locationId ?>" selected><?= e($user->locationPath) ?></option>
                        <?php endif; ?>
                    <?php endif; ?>
                </select>
            </div>
        </fieldset>

        <?php if (!empty($assignedCis)): ?>
            <fieldset class="adm-usr-fieldset">
                <legend class="adm-usr-legend"><?= _e('admin.users.edit.legend_assigned_devices', ['count' => count($assignedCis)]) ?></legend>
                <div class="table-responsive">
                    <table class="table table-sm mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('cmdb.index.col_number') ?></th>
                                <th><?= _e('cmdb.index.col_name') ?></th>
                                <th><?= _e('cmdb.index.col_type') ?></th>
                                <th><?= _e('cmdb.assignments.col_assigned_at') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($assignedCis as $devRow): ?>
                                <?php $devCi = $devRow['ci']; $devSince = $devRow['assigned_at'] ?? null; ?>
                                <tr>
                                    <td class="text-mono">
                                        <a href="/cmdb/<?= (int) $devCi->id ?>" class="text-bold"><?= e($devCi->ciNumber) ?></a>
                                    </td>
                                    <td><?= e($devCi->name) ?></td>
                                    <td><?= e($devCi->type->label()) ?></td>
                                    <td class="text-sm"><?= $devSince instanceof \DateTimeImmutable ? e(format_datetime($devSince)) : '–' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </fieldset>
        <?php endif; ?>

        <fieldset class="adm-usr-fieldset">
            <legend class="adm-usr-legend"><?= _e('admin.users.edit.legend_role') ?></legend>

            <div class="form-group">
                <label for="role_id"><?= _e('admin.users.edit.field_assigned_role') ?></label>
                <select id="role_id" name="role_id" class="form-control" required>
                    <?php foreach ($roles as $r): ?>
                        <?php
                        $isPriv = $r->isPrivileged($dualControlSlugs ?? []);
                        $localizedRole = $roleNameById[$r->id] ?? (string) $r->name;
                        ?>
                        <option value="<?= (int) $r->id ?>" <?= $user->roleId === $r->id ? 'selected' : '' ?>>
                            <?= $isPriv ? _e('admin.users.edit.role_option_dual_control', ['name' => $localizedRole]) : e($localizedRole) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="adm-usr-role-hint">
                    <?= svg_icon('shield') ?>
                    <span><?= _e('admin.users.edit.role_dual_control_hint') ?></span>
                </div>
            </div>
        </fieldset>

        <fieldset class="adm-usr-fieldset">
            <legend class="adm-usr-legend"><?= _e('admin.users.edit.legend_password') ?></legend>

            <?php if ($user->isManagedExternally()): ?>
                <div class="form-group">
                    <label for="password_ldap"><?= _e('admin.users.edit.field_password_ldap_label') ?></label>
                    <input type="text" id="password_ldap" class="form-control" disabled value="<?= _e('admin.users.edit.field_password_ldap_value') ?>">
                </div>
            <?php else: ?>
                <div class="form-group">
                    <label for="password"><?= _e('admin.users.edit.field_new_password') ?></label>
                    <input type="password" id="password" name="password" class="form-control" minlength="8" placeholder="<?= _e('admin.users.edit.field_new_password_ph') ?>">
                </div>

                <div class="form-group adm-usr-grid-spaced">
                    <label class="adm-usr-check-label">
                        <input type="checkbox" name="must_change_password" value="1" <?= $user->mustChangePassword ? 'checked' : '' ?>>
                        <span><?= _e('admin.users.edit.field_must_change_password') ?></span>
                    </label>
                </div>

                <?php if ($user->isActive): ?>
                    <div class="adm-usr-reset-panel">
                        <div>
                            <strong class="adm-usr-reset-title"><?= _e('admin.users.edit.reset_mail_title') ?></strong>
                            <span class="adm-usr-reset-desc"><?= _e('admin.users.edit.reset_mail_desc_prefix') ?> <strong><?= e((string) $user->email) ?></strong> <?= _e('admin.users.edit.reset_mail_desc_suffix') ?></span>
                        </div>
                        <button type="submit" form="form-reset-password-mail" class="btn btn-outline btn-sm" data-confirm="<?= _e('admin.users.confirm_reset_mail', ['email' => (string) $user->email]) ?>" data-confirm-title="<?= _e('admin.users.confirm_reset_mail_title') ?>" data-confirm-type="primary" data-confirm-btn="<?= _e('admin.users.confirm_reset_mail_btn') ?>">
                            <?= svg_icon('key') ?> <?= _e('admin.users.edit.btn_send_reset_mail') ?>
                        </button>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </fieldset>

        <?php if ($user->failedLoginAttempts > 0 || $user->lockedUntil !== null): ?>
            <fieldset class="adm-usr-fieldset">
                <legend class="adm-usr-legend"><?= _e('admin.users.edit.legend_login_security') ?></legend>

                <div class="adm-usr-reset-panel">
                    <div>
                        <strong class="adm-usr-reset-title"><?= _e('admin.users.edit.reset_failed_title') ?></strong>
                        <span class="adm-usr-reset-desc">
                            <?= _e('admin.users.edit.failed_attempts_prefix') ?> <strong><?= e(format_number((int) $user->failedLoginAttempts)) ?></strong><?php if ($isLocked && $user->lockedUntil !== null): ?> <?= _e('admin.users.edit.failed_attempts_locked_until') ?> <strong><?= _e('admin.users.edit.locked_until_datetime', ['datetime' => format_datetime($user->lockedUntil)]) ?></strong><?php endif; ?>.
                        </span>
                    </div>
                    <button type="submit" form="form-reset-failed-logins" class="btn btn-outline btn-sm text-warning" data-confirm="<?= _e('admin.users.confirm_reset_failed', ['username' => (string) $user->username]) ?>" data-confirm-title="<?= _e('admin.users.confirm_reset_failed_title') ?>" data-confirm-type="warning" data-confirm-btn="<?= _e('admin.common.reset') ?>">
                        <?= svg_icon('unlock') ?> <?= _e('admin.users.btn_reset_failed') ?>
                    </button>
                </div>
            </fieldset>
        <?php endif; ?>

        <div class="form-actions-end">
            <a href="/admin/users" class="btn btn-secondary"><?= _e('admin.common.cancel') ?></a>
            <button type="submit" class="btn btn-primary"><?= _e('admin.common.save_changes') ?></button>
        </div>
    </form>

    <?php if (!$user->isManagedExternally() && $user->isActive): ?>
        <form id="form-reset-password-mail" method="post" action="/admin/users/<?= (int) $user->id ?>/send-password-reset" class="is-hidden">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        </form>
    <?php endif; ?>

    <?php if ($user->failedLoginAttempts > 0 || $user->lockedUntil !== null): ?>
        <form id="form-reset-failed-logins" method="post" action="/admin/users/<?= (int) $user->id ?>/reset-failed-logins" class="is-hidden">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        </form>
    <?php endif; ?>
</div>
