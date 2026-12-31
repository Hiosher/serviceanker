<?php
declare(strict_types=1);

/**
 * @var array<string, list<\App\Models\Permission>> $groupedPermissions
 * @var list<string> $dualControlSlugs
 * @var list<\App\Models\PermissionGrantRequest>|null $pendingRemovals
 */
$canManageRoles = \App\Core\Session::hasPermission('role.manage')
    && !is_revisor();
$immutableSlugs = $immutableDualControlSlugs ?? [];

$pendingRemovalBySlug = [];
if (!empty($pendingRemovals)) {
    foreach ($pendingRemovals as $rem) {
        if ($rem->permissionSlug !== null && $rem->permissionSlug !== '') {
            $pendingRemovalBySlug[$rem->permissionSlug] = $rem;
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

$totalPermissionsCount = 0;
$totalDualControlCount = 0;
foreach ($groupedPermissions as $perms) {
    foreach ($perms as $p) {
        $totalPermissionsCount++;
        if ($p->requiresDualControl || in_array($p->slug, $dualControlSlugs, true)) {
            $totalDualControlCount++;
        }
    }
}
?>
<div data-admin-users-rbac="true">
    <div class="page-toolbar">
        <a href="/admin/roles" class="btn btn-sm btn-outline"><?= svg_icon('arrow-left') ?> <?= _e('admin.roles.dual_control.back_to_roles') ?></a>
        <div class="badge-list">
            <span class="badge badge-revisor" id="total-dual-control-badge">
                <?= svg_icon('shield') ?>
                <span id="total-dc-count"><?= (int) $totalDualControlCount ?></span> <?= _e('admin.roles.dual_control.summary_of_total', ['total' => format_number($totalPermissionsCount)]) ?>
            </span>
        </div>
    </div>

    <?php if (!empty($pendingRemovals)): ?>
        <section class="card mb-lg adm-rbac-pending-card" data-table-fullscreen-card="true" data-fs-key="admin_role_dc_pending">
            <div class="card-header flex-between">
                <h2 class="adm-rbac-heading-icon">
                    <?= svg_icon('shield') ?> <?= _e('admin.roles.dual_control.pending_removals_title', ['count' => count($pendingRemovals)]) ?>
                </h2>
                <span class="badge badge-warning"><?= _e('admin.roles.dual_control.badge_review_required') ?></span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th><?= _e('admin.roles.pending.th_permission') ?></th>
                            <th><?= _e('admin.roles.pending.th_requester') ?></th>
                            <th><?= _e('admin.roles.pending.th_timestamp') ?></th>
                            <th class="text-right"><?= _e('admin.roles.pending.th_action') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingRemovals as $grant): ?>
                            <tr>
                                <td>
                                    <span class="badge badge-warning"><?= _e('admin.roles.pending.badge_remove_dc') ?></span>
                                    <code><?= e((string) $grant->permissionSlug) ?></code>
                                    <div class="adm-rbac-subtext"><?= e(\App\Models\Permission::translateDescription($grant->permissionSlug, $grant->permissionDescription) ?: __('admin.roles.pending.remove_dc_fallback_desc')) ?></div>
                                </td>
                                <td>
                                    <?= e((string) ($grant->requesterName ?? __('admin.common.user_fallback', ['id' => (int) $grant->requestedByUserId]))) ?>
                                    <?php if ($grant->requestedByUserId === \App\Core\Session::userId()): ?>
                                        <span class="badge badge-neutral"><?= _e('admin.roles.pending.own_request_badge') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-mono"><?= e(format_datetime($grant->createdAt)) ?></td>
                                <td class="adm-rbac-actions-cell">
                                    <?php if ($grant->requestedByUserId === \App\Core\Session::userId()): ?>
                                        <span class="text-muted" title="<?= _e('admin.roles.pending.waiting_reviewer_title') ?>">
                                            <?= svg_icon('lock') ?> <?= _e('admin.roles.pending.waiting_reviewer') ?>
                                        </span>
                                    <?php elseif ($canManageRoles): ?>
                                        <div class="action-group">
                                            <form method="post" action="/admin/roles/permission-grants/<?= (int) $grant->id ?>/approve" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="return_url" value="/admin/roles/dual-control">
                                                <button type="submit" class="btn btn-sm btn-secondary">
                                                    <?= svg_icon('check') ?> <?= _e('admin.roles.pending.btn_approve') ?>
                                                </button>
                                            </form>
                                            <form method="post" action="/admin/roles/permission-grants/<?= (int) $grant->id ?>/reject" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="return_url" value="/admin/roles/dual-control">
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
            $tableFooterTotal = count($pendingRemovals);
            $tableFooterKey = 'admin_role_dc_pending';
            require __DIR__ . '/../partials/table_footer.php';
            ?>
        </section>
    <?php endif; ?>

    <div class="card">
        <div class="card-header flex-between flex-end">
            <span class="badge badge-warning"><?= _e('admin.roles.dual_control.badge_pam') ?></span>
        </div>

        <?php if (!$canManageRoles): ?>
            <div class="alert alert-warning mb-lg">
                <?= _e('admin.roles.dual_control.readonly_notice') ?>
            </div>
        <?php endif; ?>

        <form id="dual-control-form" method="post" action="/admin/roles/dual-control" class="form-stack">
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
                    <div class="adm-rbac-search-wrap">
                        <span class="adm-rbac-search-icon"><?= svg_icon('search') ?></span>
                        <input type="text" id="dc-search-input" class="form-control form-control-sm adm-rbac-search-input" placeholder="<?= _e('admin.roles.matrix.search_ph') ?>">
                    </div>
                    <button type="button" class="btn btn-sm btn-ghost is-hidden" id="btn-clear-search" title="<?= _e('admin.roles.matrix.clear_search') ?>">
                        <?= svg_icon('x') ?>
                    </button>
                </div>
            </div>

            <?php foreach ($groupedPermissions as $module => $permissions): ?>
                <?php
                $totalInModule = count($permissions);
                $activeInModule = 0;
                foreach ($permissions as $p) {
                    if ($p->requiresDualControl || in_array($p->slug, $dualControlSlugs, true)) {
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
                            <span class="badge <?= $activeInModule > 0 ? 'badge-revisor' : 'badge-neutral' ?>" id="badge-count-<?= e((string) $module) ?>">
                                <span id="active-count-<?= e((string) $module) ?>"><?= (int) $activeInModule ?></span> / <?= (int) $totalInModule ?> <?= _e('admin.roles.dual_control.module_badge_suffix') ?>
                            </span>
                        </div>
                        <div class="card-summary-right">
                            <?php if ($canManageRoles): ?>
                                <div class="action-group">
                                    <button type="button" class="btn btn-xs btn-outline" data-dc-module-toggle="all" data-module="<?= e((string) $module) ?>"><?= _e('admin.roles.dual_control.btn_all_4ap') ?></button>
                                    <button type="button" class="btn btn-xs btn-outline" data-dc-module-toggle="none" data-module="<?= e((string) $module) ?>"><?= _e('admin.roles.dual_control.btn_none_4ap') ?></button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </summary>

                    <div class="card-collapsible-content adm-rbac-module-body">
                        <div class="adm-rbac-perm-grid">
                            <?php foreach ($permissions as $perm): ?>
                                <?php
                                $isImmutableDc = in_array($perm->slug, $immutableSlugs, true);
                                $isDc = $isImmutableDc || $perm->requiresDualControl || in_array($perm->slug, $dualControlSlugs, true);
                                $pendingRemoval = $pendingRemovalBySlug[$perm->slug] ?? null;
                                $itemClasses = 'adm-rbac-perm-item';
                                if (!$canManageRoles || $isImmutableDc) {
                                    $itemClasses .= ' is-readonly';
                                }
                                if ($isDc) {
                                    $itemClasses .= ' is-dc-active';
                                }
                                if ($pendingRemoval !== null) {
                                    $itemClasses .= ' is-pending';
                                }
                                ?>
                                <label class="<?= $itemClasses ?>">
                                    <?php if ($isImmutableDc && $canManageRoles): ?>
                                        <input type="hidden" name="dual_control_slugs[]" value="<?= e((string) $perm->slug) ?>">
                                    <?php endif; ?>
                                    <input type="checkbox" name="<?= $isImmutableDc ? '' : 'dual_control_slugs[]' ?>" value="<?= e((string) $perm->slug) ?>" data-dc-module="<?= e((string) $module) ?>" class="adm-rbac-perm-check dc-check-item" <?= $isDc ? 'checked' : '' ?> <?= (!$canManageRoles || $isImmutableDc) ? 'disabled' : '' ?>>

                                    <div class="adm-rbac-perm-content">
                                        <div class="adm-rbac-perm-header">
                                            <strong class="adm-rbac-perm-slug"><?= e((string) $perm->slug) ?></strong>
                                            <div class="adm-rbac-perm-badges">
                                                <?php if ($isImmutableDc): ?>
                                                    <span class="badge badge-revisor"><?= svg_icon('lock') ?> <?= _e('admin.roles.matrix.badge_4ap') ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-revisor<?= $isDc ? '' : ' is-hidden' ?>" data-dc-indicator="true"><?= _e('admin.roles.matrix.badge_4ap') ?></span>
                                                <?php endif; ?>
                                                <?php if ($pendingRemoval !== null): ?>
                                                    <span class="badge badge-warning"><?= _e('admin.roles.dual_control.badge_removal_pending') ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="adm-rbac-perm-desc">
                                            <?= e($perm->localizedDescription()) ?>
                                        </div>
                                        <?php if ($pendingRemoval !== null): ?>
                                            <div class="adm-rbac-pending-note">
                                                <strong><?= _e('admin.roles.dual_control.pending_removal_label') ?></strong> <?= _e('admin.roles.permissions.pending_requested_by', [
                                                    'requester' => (string) ($pendingRemoval->requesterName ?? __('admin.common.user_fallback', ['id' => (int) $pendingRemoval->requestedByUserId])),
                                                    'datetime'  => format_datetime($pendingRemoval->createdAt),
                                                ]) ?>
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
                <div class="form-actions-end">
                    <a href="/admin/roles" class="btn btn-secondary"><?= _e('admin.common.cancel') ?></a>
                    <button type="submit" class="btn btn-primary"><?= svg_icon('shield') ?> <?= _e('admin.roles.dual_control.btn_save') ?></button>
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>
