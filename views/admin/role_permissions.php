<?php
declare(strict_types=1);

/**
 * @var \App\Models\Role $role
 * @var array<string, list<\App\Models\Permission>> $groupedPermissions
 * @var list<string> $rolePermissions
 * @var list<\App\Models\PermissionGrantRequest>|null $rolePendingGrants
 * @var list<string>|null $dualControlSlugs
 */
$isDemoProtectedRole = \App\Core\DemoMode::isEnabled()
    && \App\Core\DemoMode::isProtectedRole($role->isSystem, (string) $role->slug);
$canManageRoles = \App\Core\Session::hasPermission('role.manage')
    && !is_revisor()
    && !$isDemoProtectedRole;

$coreAdminPermissions = ['user.manage', 'role.manage', 'system.settings'];
$dualControlPerms = $dualControlSlugs ?? [];

$pendingByPerm = [];
if (!empty($rolePendingGrants)) {
    foreach ($rolePendingGrants as $g) {
        if ($g->status === \App\Enums\PermissionGrantStatus::PENDING) {
            $pendingByPerm[$g->permissionSlug] = $g;
        }
    }
}

$moduleLabels = [
    'ticket'                          => __('admin.roles.modules.ticket'),
    'ticketing'                       => __('admin.roles.modules.ticketing'),
    'approval'                        => __('admin.roles.modules.approval'),
    'sla'                             => __('admin.roles.modules.sla'),
    'change'                          => __('admin.roles.modules.change'),
    'problem'                         => __('admin.roles.modules.problem'),
    'major_incidents'                 => __('admin.roles.modules.major_incidents'),
    'canned_responses_macros'         => __('admin.roles.modules.canned_responses_macros'),
    'cmdb'                            => __('admin.roles.modules.cmdb'),
    'contract_and_license_management' => __('admin.roles.modules.contract_and_license_management'),
    'app_procurement'                 => __('admin.roles.modules.app_procurement'),
    'kb'                              => __('admin.roles.modules.kb'),
    'deflection'                      => __('admin.roles.modules.deflection'),
    'llm'                             => __('admin.roles.modules.llm'),
    'service_status'                  => __('admin.roles.modules.service_status'),
    'irm'                             => __('admin.roles.modules.irm'),
    'scim'                            => __('admin.roles.modules.scim'),
    'auth_security'                   => __('admin.roles.modules.auth_security'),
    'data'                            => __('admin.roles.modules.data'),
    'report'                          => __('admin.roles.modules.report'),
    'webhooks'                        => __('admin.roles.modules.webhooks'),
    'vulnerability'                   => __('admin.roles.modules.vulnerability'),
    'audit'                           => __('admin.roles.modules.audit'),
    'admin'                           => __('admin.roles.modules.admin'),
];
?>
<div data-admin-users-rbac="true">
    <div class="adm-rbac-toolbar">
        <div class="action-group">
            <a href="/admin/roles" class="btn btn-sm btn-outline"><?= svg_icon('arrow-left') ?> <?= _e('admin.common.back') ?></a>
            <a href="/admin/roles/dual-control" class="btn btn-sm btn-outline"><?= svg_icon('shield') ?> <?= _e('admin.roles.btn_manage_dual_control') ?></a>
        </div>
        <div class="badge-list">
            <?php if ($role->isSystem): ?>
                <span class="badge badge-neutral"><?= _e('admin.roles.badge_system_role') ?></span>
            <?php else: ?>
                <span class="badge badge-warning"><?= _e('admin.roles.badge_custom_role') ?></span>
            <?php endif; ?>
            <span class="badge badge-primary"><?= _e('admin.roles.permissions.base_role_badge', ['role' => (string) $role->baseRole->label()]) ?></span>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <span class="badge badge-neutral text-mono"><?= e((string) $role->slug) ?></span>
        </div>

        <?php if ($role->slug === 'admin'): ?>
            <div class="alert alert-warning mb-lg">
                <?= _e('admin.roles.permissions.admin_core_notice_pre') ?><code>user.manage</code>, <code>role.manage</code>, <code>system.settings</code><?= _e('admin.roles.permissions.admin_core_notice_post') ?>
            </div>
        <?php endif; ?>

        <?php if ($isDemoProtectedRole): ?>
            <div class="alert alert-warning mb-lg">
                <?= _e('admin.roles.permissions.demo_readonly_notice') ?>
            </div>
        <?php elseif (!$canManageRoles): ?>
            <div class="alert alert-warning mb-lg">
                <?= _e('admin.roles.permissions.readonly_notice') ?>
            </div>
        <?php endif; ?>

        <form id="role-permissions-form" method="post" action="/admin/roles/<?= (int) $role->id ?>/permissions" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="adm-rbac-control-bar">
                <div class="adm-rbac-control-left">
                    <span class="adm-rbac-control-label"><?= _e('admin.roles.matrix.sections_label') ?></span>
                    <button type="button" class="btn btn-sm btn-outline" id="btn-expand-all">
                        <?= svg_icon('chevron-down') ?> <?= _e('admin.roles.matrix.btn_expand_all') ?>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline" id="btn-collapse-all">
                        <?= svg_icon('chevron-right') ?> <?= _e('admin.roles.matrix.btn_collapse_all') ?>
                    </button>
                </div>
                <div class="adm-rbac-control-right">
                    <label class="sr-only" for="perm-status-filter"><?= _e('admin.roles.matrix.filter_status_label') ?></label>
                    <select id="perm-status-filter" class="form-control form-control-sm adm-rbac-status-filter">
                        <option value="all"><?= _e('admin.roles.matrix.filter_all') ?></option>
                        <option value="active"><?= _e('admin.roles.matrix.filter_active') ?></option>
                        <option value="inactive"><?= _e('admin.roles.matrix.filter_inactive') ?></option>
                        <option value="dual_control"><?= _e('admin.roles.matrix.filter_4ap') ?></option>
                        <option value="pending"><?= _e('admin.roles.matrix.filter_pending') ?></option>
                    </select>
                    <div class="adm-rbac-search-wrap">
                        <span class="adm-rbac-search-icon"><?= svg_icon('search') ?></span>
                        <input type="text" id="perm-search-input" class="form-control form-control-sm adm-rbac-search-input" placeholder="<?= _e('admin.roles.matrix.search_ph') ?>">
                    </div>
                    <button type="button" class="btn btn-sm btn-ghost is-hidden" id="btn-clear-search" title="<?= _e('admin.roles.matrix.clear_search') ?>">
                        <?= svg_icon('x') ?>
                    </button>
                </div>
            </div>

            <?php
            $totalPermissionsOverall = 0;
            $totalActiveOverall = 0;
            foreach ($groupedPermissions as $modPerms) {
                foreach ($modPerms as $mp) {
                    $totalPermissionsOverall++;
                    if (!\App\Core\DemoMode::isPermissionForbiddenInDemo((string) $mp->slug) && in_array($mp->slug, $rolePermissions, true)) {
                        $totalActiveOverall++;
                    }
                }
            }
            ?>

            <?php foreach ($groupedPermissions as $module => $permissions): ?>
                <?php
                $totalInModule = count($permissions);
                $activeInModule = 0;
                foreach ($permissions as $p) {
                    if (\App\Core\DemoMode::isPermissionForbiddenInDemo((string) $p->slug)) {
                        continue;
                    }
                    // Ausstehende 4AP-Anträge sind noch nicht aktiv und zählen erst nach Freigabe (F-094)
                    if (in_array($p->slug, $rolePermissions, true)) {
                        $activeInModule++;
                    }
                }
                ?>
                <details class="card card-collapsible adm-rbac-module-card" data-module="<?= e((string) $module) ?>" open>
                    <summary class="card-header flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <h3 class="adm-rbac-module-title">
                                <?= e((string) ($moduleLabels[$module] ?? ucfirst((string) $module))) ?>
                            </h3>
                            <span class="badge <?= $activeInModule > 0 ? 'badge-primary' : 'badge-neutral' ?>" id="badge-count-<?= e((string) $module) ?>">
                                <span id="active-count-<?= e((string) $module) ?>"><?= (int) $activeInModule ?></span> / <?= (int) $totalInModule ?> <?= _e('admin.roles.permissions.active_suffix') ?>
                            </span>
                        </div>
                        <div class="card-summary-right">
                            <?php if ($canManageRoles): ?>
                                <div class="action-group">
                                    <button type="button" class="btn btn-xs btn-outline" data-perm-module-toggle="all" data-module="<?= e((string) $module) ?>"><?= _e('admin.roles.permissions.btn_select_all') ?></button>
                                    <button type="button" class="btn btn-xs btn-outline" data-perm-module-toggle="none" data-module="<?= e((string) $module) ?>"><?= _e('admin.roles.permissions.btn_deselect_all') ?></button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </summary>

                    <div class="card-collapsible-content adm-rbac-module-body">
                        <div class="adm-rbac-perm-grid">
                            <?php foreach ($permissions as $perm): ?>
                                <?php
                                $isDemoForbiddenPerm = \App\Core\DemoMode::isPermissionForbiddenInDemo((string) $perm->slug);
                                $isChecked = !$isDemoForbiddenPerm && in_array($perm->slug, $rolePermissions, true);
                                $isCoreLocked = ($role->slug === 'admin' && in_array($perm->slug, $coreAdminPermissions, true));
                                $isDualControl = $perm->requiresDualControl || in_array($perm->slug, $dualControlPerms, true);
                                $pendingGrant = $isDemoForbiddenPerm ? null : ($pendingByPerm[$perm->slug] ?? null);
                                $itemClasses = 'adm-rbac-perm-item';
                                if (!$canManageRoles || $isCoreLocked || $isDemoForbiddenPerm) {
                                    $itemClasses .= ' is-readonly';
                                }
                                if ($pendingGrant !== null) {
                                    $itemClasses .= ' is-pending';
                                }
                                ?>
                                <label class="<?= $itemClasses ?>"
                                       data-perm-active="<?= $isChecked ? '1' : '0' ?>"
                                       data-perm-dc="<?= $isDualControl ? '1' : '0' ?>"
                                       data-perm-pending="<?= $pendingGrant !== null ? '1' : '0' ?>">
                                    <?php if ($isDemoForbiddenPerm): ?>
                                        <input type="checkbox" disabled class="adm-rbac-perm-check">
                                    <?php elseif ($isCoreLocked): ?>
                                        <input type="hidden" name="permissions[]" value="<?= e((string) $perm->slug) ?>" data-perm-locked="<?= e((string) $module) ?>">
                                        <input type="checkbox" checked disabled class="adm-rbac-perm-check">
                                    <?php else: ?>
                                        <input type="checkbox" name="permissions[]" value="<?= e((string) $perm->slug) ?>" data-perm-module="<?= e((string) $module) ?>" class="adm-rbac-perm-check" <?= $isChecked ? 'checked' : '' ?> <?= !$canManageRoles ? 'disabled' : '' ?>>
                                    <?php endif; ?>

                                    <div class="adm-rbac-perm-content">
                                        <div class="adm-rbac-perm-header">
                                            <strong class="adm-rbac-perm-slug"><?= e((string) $perm->slug) ?></strong>
                                            <div class="adm-rbac-perm-badges">
                                                <?php if ($isDemoForbiddenPerm): ?>
                                                    <span class="badge badge-danger" title="<?= _e('admin.roles.permissions.badge_demo_locked_tip') ?>"><?= _e('admin.roles.permissions.badge_demo_locked') ?></span>
                                                <?php endif; ?>
                                                <?php if ($isCoreLocked): ?>
                                                    <span class="badge badge-warning"><?= _e('admin.roles.permissions.badge_locked') ?></span>
                                                <?php endif; ?>
                                                <?php if ($isDualControl): ?>
                                                    <span class="badge badge-revisor" title="<?= _e('admin.roles.matrix.badge_4ap_title') ?>"><?= _e('admin.roles.matrix.badge_4ap') ?></span>
                                                <?php endif; ?>
                                                <?php if ($pendingGrant !== null): ?>
                                                    <span class="badge badge-warning"><?= _e('admin.roles.permissions.badge_pending_4ap') ?></span>
                                                <?php endif; ?>
                                                <?php if ($isChecked && $isDualControl): ?>
                                                    <span class="badge badge-success"><?= _e('admin.common.active') ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="adm-rbac-perm-desc">
                                            <?= e($perm->localizedDescription()) ?>
                                        </div>
                                        <?php if ($pendingGrant !== null): ?>
                                            <div class="adm-rbac-pending-note">
                                                <strong><?= _e('admin.roles.permissions.pending_label') ?></strong> <?= _e('admin.roles.permissions.pending_requested_by', [
                                                    'requester' => (string) ($pendingGrant->requesterName ?? __('admin.common.user_fallback', ['id' => (int) $pendingGrant->requestedByUserId])),
                                                    'datetime'  => format_datetime($pendingGrant->createdAt),
                                                ]) ?>
                                                <?php if ($pendingGrant->requestedByUserId === \App\Core\Session::userId()): ?>
                                                    <div class="text-muted"><?= _e('admin.roles.permissions.pending_waiting_other') ?></div>
                                                <?php elseif ($canManageRoles): ?>
                                                    <div class="adm-rbac-pending-actions">
                                                        <a href="/admin/roles" class="btn btn-xs btn-outline"><?= _e('admin.roles.permissions.pending_go_to_roles') ?></a>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </details>
            <?php endforeach; ?>

            <?php if ($canManageRoles): ?>
                <div class="adm-rbac-sticky-bar">
                    <div class="adm-rbac-sticky-summary text-muted">
                        <span class="badge badge-primary">
                            <span id="role-perm-total-active"><?= (int) $totalActiveOverall ?></span> / <?= (int) $totalPermissionsOverall ?>
                        </span>
                        <span><?= _e('admin.roles.permissions.sticky_summary_label') ?></span>
                    </div>
                    <div class="action-group">
                        <a href="/admin/roles" class="btn btn-secondary"><?= _e('admin.common.cancel') ?></a>
                        <button type="submit" class="btn btn-primary"><?= _e('admin.roles.permissions.btn_save') ?></button>
                    </div>
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>
