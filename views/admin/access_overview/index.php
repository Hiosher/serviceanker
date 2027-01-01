<?php
declare(strict_types=1);

/**
 * @var string $activeTab
 * @var \App\DTOs\AccessGovernance\AccessGovernanceContextDto $ctx
 * @var \App\DTOs\AccessGovernance\AccessGovernanceSummaryDto $summary
 * @var list<\App\DTOs\AccessGovernance\AccessGovernanceFindingDto> $filteredFindings
 * @var string $severityFilter
 * @var string $entityFilter
 * @var array{
 *     users: list<array{id: int, label: string, is_active: bool}>,
 *     roles: list<array{id: int, label: string, is_active: bool}>,
 *     groups: list<array{id: int, label: string, is_active: bool}>,
 *     service_centers: list<array{id: int, label: string, is_active: bool}>,
 *     positions: list<array{id: int, label: string, is_active: bool}>
 * } $selectors
 * @var int|null $selectedUserId
 * @var \App\DTOs\AccessGovernance\EffectiveUserProfileDto|null $userProfile
 * @var string|null $inspectorError
 * @var \App\Enums\AccessGovernanceEntityType $selectedEntityType
 * @var int|null $selectedEntityId
 * @var list<array{id: int, label: string, is_active: bool}> $entityOptionList
 * @var \App\DTOs\AccessGovernance\EntityImpactReportDto|null $impactReport
 * @var string|null $impactError
 * @var bool $irmEnabled
 * @var string $positionsBaseUrl
 */

$canManageUsers = \App\Core\Session::hasPermission('user.manage') && !is_revisor();
$stats = $summary->stats;
$findingCounts = $summary->findingCounts;
$byEntity = $summary->findingCountsByEntity;
?>
<div class="adm-gov-root">
    <div class="page-toolbar">
        <div class="page-toolbar-left inline-cluster">
            <?php if ($findingCounts['critical'] > 0): ?>
                <span class="badge badge-danger">
                    <?= svg_icon('alert-octagon') ?> <?= _e('admin.access_overview.toolbar_critical_badge', ['count' => $findingCounts['critical']]) ?>
                </span>
            <?php endif; ?>
            <?php if ($findingCounts['warning'] > 0): ?>
                <span class="badge badge-warning">
                    <?= svg_icon('alert-triangle') ?> <?= _e('admin.access_overview.toolbar_warning_badge', ['count' => $findingCounts['warning']]) ?>
                </span>
            <?php endif; ?>
            <?php if ($findingCounts['total'] === 0): ?>
                <span class="badge badge-success">
                    <?= svg_icon('check-circle') ?> <?= _e('admin.access_overview.toolbar_clean_badge') ?>
                </span>
            <?php endif; ?>
            <?php if ($summary->hiddenConfidentialCenterCount > 0): ?>
                <span class="badge badge-neutral" title="<?= _e('admin.access_overview.hidden_confidential_title') ?>">
                    <?= svg_icon('lock') ?> <?= _e('admin.access_overview.hidden_confidential_badge', ['count' => $summary->hiddenConfidentialCenterCount]) ?>
                </span>
            <?php endif; ?>
        </div>
        <div class="page-toolbar-right action-group">
            <a href="<?= safe_href('/documentation/admin?doc=ADMIN_MANUAL.md') ?>" class="btn btn-sm btn-outline">
                <?= svg_icon('book') ?> <?= _e('admin.access_overview.btn_manual_matrix') ?>
            </a>
            <a href="/admin/users" class="btn btn-sm btn-outline"><?= svg_icon('users') ?> <?= _e('navigation.items.users') ?></a>
            <a href="/admin/roles" class="btn btn-sm btn-outline"><?= svg_icon('shield') ?> <?= _e('navigation.items.roles_permissions') ?></a>
            <a href="/admin/groups" class="btn btn-sm btn-outline"><?= svg_icon('users') ?> <?= _e('navigation.items.custom_groups') ?></a>
            <?php if (\App\Core\Session::hasPermission('service_center.manage')): ?>
                <a href="/admin/service-centers" class="btn btn-sm btn-outline"><?= svg_icon('layers') ?> <?= _e('navigation.items.service_centers') ?></a>
            <?php endif; ?>
        </div>
    </div>

    <div class="adm-gov-tabs mb-lg" role="tablist">
        <a href="/admin/access-overview?tab=overview"
           role="tab"
           aria-selected="<?= $activeTab === 'overview' ? 'true' : 'false' ?>"
           class="adm-gov-tab<?= $activeTab === 'overview' ? ' active' : '' ?>">
            <?= svg_icon('git-branch') ?> <?= _e('admin.access_overview.tabs.overview') ?>
            <?php if ($findingCounts['total'] > 0): ?>
                <span class="badge <?= $findingCounts['critical'] > 0 ? 'badge-danger' : ($findingCounts['warning'] > 0 ? 'badge-warning' : 'badge-info') ?>"><?= (int) $findingCounts['total'] ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= safe_href('/admin/access-overview?tab=user' . ($selectedUserId !== null ? '&user_id=' . $selectedUserId : '')) ?>"
           role="tab"
           aria-selected="<?= $activeTab === 'user' ? 'true' : 'false' ?>"
           class="adm-gov-tab<?= $activeTab === 'user' ? ' active' : '' ?>">
            <?= svg_icon('user') ?> <?= _e('admin.access_overview.tabs.user_inspector') ?>
        </a>
        <a href="<?= safe_href('/admin/access-overview?tab=impact&entity=' . urlencode($selectedEntityType->value) . ($selectedEntityId !== null ? '&id=' . $selectedEntityId : '')) ?>"
           role="tab"
           aria-selected="<?= $activeTab === 'impact' ? 'true' : 'false' ?>"
           class="adm-gov-tab<?= $activeTab === 'impact' ? ' active' : '' ?>">
            <?= svg_icon('search') ?> <?= _e('admin.access_overview.tabs.entity_impact') ?>
        </a>
    </div>

    <?php if ($activeTab === 'overview'): ?>
        <!-- 5-Säulen-Wirkungskette -->
        <section class="card mb-lg">
            <div class="card-header flex-between">
                <h2><?= svg_icon('git-branch') ?> <?= _e('admin.access_overview.flow.heading') ?></h2>
                <span class="badge badge-neutral"><?= _e('admin.access_overview.flow.readonly_badge') ?></span>
            </div>
            <div class="card-body">
                <div class="adm-gov-flow-grid">
                    <!-- Säule 1: Benutzer & Quellen -->
                    <article class="adm-gov-pillar">
                        <div class="adm-gov-pillar-head">
                            <span class="adm-gov-pillar-title"><?= svg_icon('user') ?> <?= _e('admin.access_overview.flow.pillar_users') ?></span>
                            <?php if (($byEntity['user'] ?? 0) > 0): ?>
                                <span class="badge badge-warning"><?= (int) $byEntity['user'] ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="adm-gov-pillar-kpi"><?= e(format_number($stats['users_active'])) ?> / <?= e(format_number($stats['users_total'])) ?></div>
                        <div class="text-sm text-muted"><?= _e('admin.access_overview.flow.pillar_users_meta', ['external' => $stats['users_external'], 'deputies' => $stats['deputies_active']]) ?></div>
                        <div class="adm-gov-pillar-links">
                            <a href="/admin/users" class="btn btn-sm btn-outline"><?= _e('admin.access_overview.actions.manage') ?></a>
                            <a href="/admin/access-overview?tab=user" class="btn btn-sm btn-outline"><?= _e('admin.access_overview.actions.inspect') ?></a>
                        </div>
                    </article>

                    <div class="adm-gov-flow-connector" aria-hidden="true"><?= svg_icon('arrow-right') ?></div>

                    <!-- Säule 2: Rollen & 4AP -->
                    <article class="adm-gov-pillar">
                        <div class="adm-gov-pillar-head">
                            <span class="adm-gov-pillar-title"><?= svg_icon('shield') ?> <?= _e('admin.access_overview.flow.pillar_roles') ?></span>
                            <?php if (($byEntity['role'] ?? 0) > 0): ?>
                                <span class="badge badge-danger"><?= (int) $byEntity['role'] ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="adm-gov-pillar-kpi"><?= e(format_number($stats['roles_total'])) ?></div>
                        <div class="text-sm text-muted"><?= _e('admin.access_overview.flow.pillar_roles_meta', ['custom' => $stats['roles_custom'], 'priv' => $stats['roles_privileged_4ap'], 'pending' => $stats['pending_dual_control']]) ?></div>
                        <div class="adm-gov-pillar-links">
                            <a href="/admin/roles" class="btn btn-sm btn-outline"><?= _e('admin.access_overview.actions.manage') ?></a>
                            <a href="/admin/access-overview?tab=impact&entity=role" class="btn btn-sm btn-outline"><?= _e('admin.access_overview.actions.impact') ?></a>
                        </div>
                    </article>

                    <div class="adm-gov-flow-connector" aria-hidden="true"><?= svg_icon('arrow-right') ?></div>

                    <!-- Säule 3: Gruppen & LDAP -->
                    <article class="adm-gov-pillar">
                        <div class="adm-gov-pillar-head">
                            <span class="adm-gov-pillar-title"><?= svg_icon('users') ?> <?= _e('admin.access_overview.flow.pillar_groups') ?></span>
                            <?php if (($byEntity['group'] ?? 0) > 0): ?>
                                <span class="badge badge-warning"><?= (int) $byEntity['group'] ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="adm-gov-pillar-kpi"><?= e(format_number($stats['groups_active'])) ?> / <?= e(format_number($stats['groups_total'])) ?></div>
                        <div class="text-sm text-muted"><?= _e('admin.access_overview.flow.pillar_groups_meta', ['empty' => $stats['groups_empty'], 'ldap' => $stats['ldap_mappings_total']]) ?></div>
                        <div class="adm-gov-pillar-links">
                            <a href="/admin/groups" class="btn btn-sm btn-outline"><?= _e('admin.access_overview.actions.manage') ?></a>
                            <a href="/admin/access-overview?tab=impact&entity=group" class="btn btn-sm btn-outline"><?= _e('admin.access_overview.actions.impact') ?></a>
                        </div>
                    </article>

                    <div class="adm-gov-flow-connector" aria-hidden="true"><?= svg_icon('arrow-right') ?></div>

                    <!-- Säule 4: Service-Center -->
                    <article class="adm-gov-pillar">
                        <div class="adm-gov-pillar-head">
                            <span class="adm-gov-pillar-title"><?= svg_icon('layers') ?> <?= _e('admin.access_overview.flow.pillar_service_centers') ?></span>
                            <?php if (($byEntity['service_center'] ?? 0) > 0): ?>
                                <span class="badge badge-warning"><?= (int) $byEntity['service_center'] ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="adm-gov-pillar-kpi"><?= e(format_number($stats['service_centers_active'])) ?> / <?= e(format_number($stats['service_centers_total'])) ?></div>
                        <div class="text-sm text-muted"><?= _e('admin.access_overview.flow.pillar_sc_meta', ['conf' => $stats['service_centers_confidential'], 'nolead' => $stats['service_centers_without_lead']]) ?></div>
                        <div class="adm-gov-pillar-links">
                            <?php if (\App\Core\Session::hasPermission('service_center.manage')): ?>
                                <a href="/admin/service-centers" class="btn btn-sm btn-outline"><?= _e('admin.access_overview.actions.manage') ?></a>
                            <?php endif; ?>
                            <a href="/admin/access-overview?tab=impact&entity=service_center" class="btn btn-sm btn-outline"><?= _e('admin.access_overview.actions.impact') ?></a>
                        </div>
                    </article>

                    <div class="adm-gov-flow-connector" aria-hidden="true"><?= svg_icon('arrow-right') ?></div>

                    <!-- Säule 5: Organisatorische Stellen (IRM) -->
                    <article class="adm-gov-pillar">
                        <div class="adm-gov-pillar-head">
                            <span class="adm-gov-pillar-title"><?= svg_icon('git-branch') ?> <?= _e('admin.access_overview.flow.pillar_positions') ?></span>
                            <?php if (($byEntity['position'] ?? 0) > 0): ?>
                                <span class="badge badge-warning"><?= (int) $byEntity['position'] ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="adm-gov-pillar-kpi"><?= e(format_number($stats['positions_active'])) ?> / <?= e(format_number($stats['positions_total'])) ?></div>
                        <div class="text-sm text-muted"><?= _e('admin.access_overview.flow.pillar_positions_meta', ['vacant' => $stats['positions_vacant']]) ?></div>
                        <?php if ($stats['internal_connector_active']): ?>
                            <div class="mt-xs">
                                <span class="badge badge-info"><?= svg_icon('refresh') ?> <?= _e('admin.access_overview.flow.sa_connector_active') ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="adm-gov-pillar-links">
                            <a href="<?= safe_href($positionsBaseUrl) ?>" class="btn btn-sm btn-outline"><?= _e('admin.access_overview.actions.manage') ?></a>
                            <a href="/admin/access-overview?tab=impact&entity=position" class="btn btn-sm btn-outline"><?= _e('admin.access_overview.actions.impact') ?></a>
                        </div>
                    </article>
                </div>

                <!-- Kompakte Kernregeln-Karten (Wirkungsprinzipien) -->
                <div class="adm-gov-rules-grid mt-md">
                    <div class="adm-gov-rule-card">
                        <strong><?= svg_icon('shield') ?> <?= _e('admin.access_overview.rules.capability_mandate_title') ?></strong>
                        <p class="text-sm text-muted mb-none"><?= _e('admin.access_overview.rules.capability_mandate_body') ?></p>
                    </div>
                    <div class="adm-gov-rule-card">
                        <strong><?= svg_icon('lock') ?> <?= _e('admin.access_overview.rules.dual_control_sync_title') ?></strong>
                        <p class="text-sm text-muted mb-none"><?= _e('admin.access_overview.rules.dual_control_sync_body') ?></p>
                    </div>
                    <div class="adm-gov-rule-card">
                        <strong><?= svg_icon('refresh') ?> <?= _e('admin.access_overview.rules.irm_feedback_title') ?></strong>
                        <p class="text-sm text-muted mb-none"><?= _e('admin.access_overview.rules.irm_feedback_body') ?></p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Governance- & Konflikt-Diagnose -->
        <section class="card" data-table-fullscreen-card="true" data-fs-key="admin_access_governance_findings" data-fs-title="<?= _e('admin.access_overview.findings.heading') ?>">
            <div class="card-header flex-between">
                <h2><?= svg_icon('alert-triangle') ?> <?= _e('admin.access_overview.findings.heading') ?></h2>
                <div class="inline-cluster">
                    <span class="badge badge-danger"><?= _e('enums.access_governance_finding_severity.label.critical') ?>: <?= (int) $findingCounts['critical'] ?></span>
                    <span class="badge badge-warning"><?= _e('enums.access_governance_finding_severity.label.warning') ?>: <?= (int) $findingCounts['warning'] ?></span>
                    <span class="badge badge-info"><?= _e('enums.access_governance_finding_severity.label.info') ?>: <?= (int) $findingCounts['info'] ?></span>
                </div>
            </div>

            <div class="adm-gov-filter-bar" data-fs-filter-target="admin_access_governance_findings">
                <form method="get" action="/admin/access-overview" class="filter-bar">
                    <input type="hidden" name="tab" value="overview">
                    <div class="form-group filter-field">
                        <label for="gov-severity-filter"><?= _e('admin.access_overview.findings.filter_severity') ?></label>
                        <select id="gov-severity-filter" name="severity" class="form-control form-control-sm" data-submit-on-change="true">
                            <option value=""><?= _e('admin.access_overview.findings.filter_all') ?></option>
                            <?php foreach (\App\Enums\AccessGovernanceFindingSeverity::cases() as $sev): ?>
                                <option value="<?= e($sev->value) ?>" <?= $severityFilter === $sev->value ? 'selected' : '' ?>>
                                    <?= e($sev->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group filter-field">
                        <label for="gov-entity-filter"><?= _e('admin.access_overview.findings.filter_entity') ?></label>
                        <select id="gov-entity-filter" name="entity_filter" class="form-control form-control-sm" data-submit-on-change="true">
                            <option value=""><?= _e('admin.access_overview.findings.filter_all') ?></option>
                            <?php foreach (\App\Enums\AccessGovernanceEntityType::cases() as $et): ?>
                                <option value="<?= e($et->value) ?>" <?= $entityFilter === $et->value ? 'selected' : '' ?>>
                                    <?= e($et->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('admin.common.filter') ?></button>
                        <?php if ($severityFilter !== '' || $entityFilter !== ''): ?>
                            <a href="/admin/access-overview?tab=overview" class="btn btn-outline btn-sm"><?= _e('admin.common.reset') ?></a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('admin.access_overview.findings.col_severity') ?></th>
                            <th><?= _e('admin.access_overview.findings.col_entity') ?></th>
                            <th><?= _e('admin.access_overview.findings.col_finding') ?></th>
                            <th class="text-right"><?= _e('admin.common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($filteredFindings === []): ?>
                            <tr>
                                <td colspan="4" class="empty-cell">
                                    <?= svg_icon('check-circle') ?> <?= _e('admin.access_overview.findings.empty') ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($filteredFindings as $f): ?>
                                <tr>
                                    <td class="cell-nowrap">
                                        <span class="badge <?= e($f->severity->badgeClass()) ?>"><?= e($f->severity->label()) ?></span>
                                    </td>
                                    <td>
                                        <span class="badge badge-neutral"><?= svg_icon($f->entityType->icon()) ?> <?= e($f->entityType->label()) ?></span>
                                        <div class="text-bold mt-xs"><?= e($f->entityLabel) ?></div>
                                    </td>
                                    <td>
                                        <div class="text-bold"><?= e($f->title) ?></div>
                                        <div class="text-sm text-muted"><?= e($f->detail) ?></div>
                                    </td>
                                    <td class="text-right cell-nowrap">
                                        <div class="action-group">
                                            <a href="<?= safe_href($f->impactUrl) ?>" class="btn btn-sm btn-outline">
                                                <?= svg_icon('eye') ?> <?= _e('admin.access_overview.actions.details') ?>
                                            </a>
                                            <a href="<?= safe_href($f->actionUrl) ?>" class="btn btn-sm btn-secondary">
                                                <?= svg_icon('external-link') ?> <?= e($f->actionLabel) ?>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $tableFooterTotal = count($filteredFindings);
            $tableFooterKey = 'admin_access_governance_findings';
            require __DIR__ . '/../../partials/table_footer.php';
            ?>
        </section>

    <?php elseif ($activeTab === 'user'): ?>
        <!-- Tab 2: Effektiver 360°-Benutzer-Inspektor -->
        <div class="card filter-card mb-lg">
            <form method="get" action="/admin/access-overview" class="filter-bar">
                <input type="hidden" name="tab" value="user">
                <div class="form-group filter-field-search">
                    <label for="gov-user-select"><?= _e('admin.access_overview.inspector.select_user_label') ?></label>
                    <select id="gov-user-select" name="user_id" class="form-control form-control-sm" data-searchable="true" data-submit-on-change="true">
                        <option value=""><?= _e('admin.access_overview.inspector.select_user_ph') ?></option>
                        <?php foreach ($selectors['users'] as $uOpt): ?>
                            <option value="<?= (int) $uOpt['id'] ?>" <?= $selectedUserId === $uOpt['id'] ? 'selected' : '' ?>>
                                <?= e($uOpt['label']) ?><?= !$uOpt['is_active'] ? ' [' . e(__('admin.common.disabled')) . ']' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('admin.access_overview.actions.inspect') ?></button>
                    <?php if ($userProfile !== null && $canManageUsers): ?>
                        <a href="<?= safe_href('/admin/users/' . (int) $userProfile->user->id . '/edit') ?>" class="btn btn-outline btn-sm">
                            <?= svg_icon('edit') ?> <?= _e('admin.access_overview.actions.edit_user') ?>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <?php if ($inspectorError !== null): ?>
            <div class="alert alert-warning mb-lg"><?= e($inspectorError) ?></div>
        <?php elseif ($userProfile === null): ?>
            <div class="card">
                <div class="card-body text-muted"><?= _e('admin.access_overview.inspector.empty_selection') ?></div>
            </div>
        <?php else: ?>
            <?php $u = $userProfile->user; ?>
            <!-- Kopfkarte: Identität, Rolle & Sonderflags -->
            <section class="card mb-lg">
                <div class="card-header flex-between">
                    <h2><?= svg_icon('user') ?> <?= e($u->fullName()) ?> <span class="text-mono text-muted text-sm">@<?= e($u->username) ?></span></h2>
                    <div class="inline-cluster">
                        <span class="badge <?= $u->isActive ? 'badge-success' : 'badge-danger' ?>">
                            <?= $u->isActive ? _e('admin.common.active') : _e('admin.common.disabled') ?>
                        </span>
                        <span class="badge badge-neutral"><?= e($u->authSource) ?></span>
                        <?php if ($userProfile->isSystemAdmin): ?>
                            <span class="badge badge-danger"><?= svg_icon('shield') ?> <?= _e('admin.access_overview.badge_system_admin') ?></span>
                        <?php endif; ?>
                        <?php if ($userProfile->isRolePrivileged4ap): ?>
                            <span class="badge badge-warning"><?= svg_icon('lock') ?> <?= _e('admin.access_overview.badge_4ap_privileged') ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-body">
                    <div class="adm-gov-meta-grid">
                        <div class="adm-gov-meta-box">
                            <span class="text-xs text-muted"><?= _e('admin.access_overview.inspector.role_and_base') ?></span>
                            <div class="text-bold mt-xs">
                                <a href="<?= safe_href('/admin/access-overview?tab=impact&entity=role&id=' . (int) $u->roleId) ?>"><?= e($userProfile->roleDisplayName) ?></a>
                            </div>
                            <div class="text-sm text-muted">
                                <?= _e('admin.access_overview.badge_base_role', ['base' => $u->role->label()]) ?> ·
                                <?= _e('admin.access_overview.inspector.perm_count', ['count' => count($userProfile->allPermissionSlugs)]) ?>
                            </div>
                            <div class="mt-xs">
                                <a href="<?= safe_href('/admin/roles/' . (int) $u->roleId . '/permissions') ?>" class="btn btn-sm btn-outline">
                                    <?= svg_icon('shield') ?> <?= _e('admin.access_overview.actions.open_role_permissions') ?>
                                </a>
                            </div>
                        </div>

                        <div class="adm-gov-meta-box">
                            <span class="text-xs text-muted"><?= _e('admin.access_overview.inspector.governance_flags') ?></span>
                            <div class="inline-cluster mt-xs">
                                <?php if ($userProfile->hasViewAllServiceCenters): ?>
                                    <span class="badge badge-info"><?= _e('admin.access_overview.flag_view_all_sc') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= _e('admin.access_overview.flag_scoped_sc') ?></span>
                                <?php endif; ?>
                                <?php if ($userProfile->hasLeadScopedPermissions): ?>
                                    <span class="badge badge-primary"><?= _e('admin.access_overview.badge_has_lead_perms', ['count' => count($userProfile->leadScopedPermissions)]) ?></span>
                                <?php endif; ?>
                                <?php if ($userProfile->hasApprovalOverride): ?>
                                    <span class="badge badge-warning">approval.override</span>
                                <?php endif; ?>
                                <?php if ($userProfile->pendingDualControlCount > 0): ?>
                                    <span class="badge badge-warning"><?= _e('admin.access_overview.inspector.pending_4ap', ['count' => $userProfile->pendingDualControlCount]) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="adm-gov-meta-box">
                            <span class="text-xs text-muted"><?= _e('admin.access_overview.inspector.contact_and_org') ?></span>
                            <div class="text-sm mt-xs"><?= e($u->email) ?></div>
                            <div class="text-sm text-muted"><?= e((string) ($u->department ?? '–')) ?></div>
                            <?php if ($u->locationPath !== null): ?>
                                <div class="text-sm text-muted"><?= svg_icon('map-pin') ?> <?= e($u->locationPath) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($userProfile->findings !== []): ?>
                        <div class="adm-gov-findings-inline mt-md">
                            <?php foreach ($userProfile->findings as $uf): ?>
                                <div class="alert alert-<?= $uf->severity === \App\Enums\AccessGovernanceFindingSeverity::CRITICAL ? 'danger' : 'warning' ?> flex-between gap-sm mb-sm">
                                    <span><strong><?= e($uf->title) ?>:</strong> <?= e($uf->detail) ?></span>
                                    <a href="<?= safe_href($uf->actionUrl) ?>" class="btn btn-sm btn-outline"><?= e($uf->actionLabel) ?></a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Effektive Service-Center -->
            <section class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="admin_gov_user_sc" data-fs-title="<?= _e('admin.access_overview.inspector.sc_heading') ?>">
                <div class="card-header flex-between">
                    <h2><?= svg_icon('layers') ?> <?= _e('admin.access_overview.inspector.sc_heading') ?></h2>
                    <span class="badge badge-neutral"><?= count($userProfile->serviceCenters) ?></span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('admin.service_centers.th_center') ?></th>
                                <th><?= _e('admin.access_overview.inspector.col_effective_role') ?></th>
                                <th><?= _e('admin.access_overview.inspector.col_provenance') ?></th>
                                <th><?= _e('admin.access_overview.inspector.col_scope_status') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($userProfile->serviceCenters === []): ?>
                                <tr>
                                    <td colspan="4" class="empty-cell"><?= _e('admin.access_overview.inspector.sc_empty') ?></td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($userProfile->serviceCenters as $scRow): ?>
                                    <?php $isLead = $scRow['effective_role'] === \App\Enums\ServiceCenterMemberRole::LEAD->value; ?>
                                    <tr>
                                        <td>
                                            <a href="<?= safe_href('/admin/access-overview?tab=impact&entity=service_center&id=' . (int) $scRow['id']) ?>" class="text-bold">
                                                <?= e($scRow['name']) ?>
                                            </a>
                                            <?php if ($scRow['code_prefix'] !== ''): ?>
                                                <span class="badge badge-neutral text-mono"><?= e($scRow['code_prefix']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge <?= $isLead ? 'badge-primary' : 'badge-neutral' ?>">
                                                <?= e($isLead ? \App\Enums\ServiceCenterMemberRole::LEAD->label() : \App\Enums\ServiceCenterMemberRole::AGENT->label()) ?>
                                            </span>
                                            <?php if ($scRow['has_rbac_lead_mismatch']): ?>
                                                <span class="badge badge-warning" title="<?= _e('admin.access_overview.findings.sc_lead_without_rbac_title') ?>">
                                                    <?= svg_icon('alert-triangle') ?> <?= _e('admin.access_overview.inspector.lead_mismatch_badge') ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="inline-cluster">
                                                <?php foreach ($scRow['sources'] as $srcLabel): ?>
                                                    <span class="badge badge-info"><?= e($srcLabel) ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="inline-cluster">
                                                <?php if ($scRow['is_confidential']): ?>
                                                    <span class="badge badge-danger"><?= svg_icon('lock') ?> <?= _e('admin.service_centers.badge_confidential') ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-neutral"><?= _e('admin.service_centers.badge_open') ?></span>
                                                <?php endif; ?>
                                                <?php if (!$scRow['is_active']): ?>
                                                    <span class="badge badge-danger"><?= _e('admin.service_centers.badge_decommissioned') ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php
                $tableFooterTotal = count($userProfile->serviceCenters);
                $tableFooterKey = 'admin_gov_user_sc';
                require __DIR__ . '/../../partials/table_footer.php';
                ?>
            </section>

            <!-- 2-Spalten-Raster: Gruppen & Stellen / Stellvertreter -->
            <div class="grid-two-col mb-lg">
                <!-- Gruppen & LDAP -->
                <section class="card">
                    <div class="card-header flex-between">
                        <h2><?= svg_icon('users') ?> <?= _e('admin.access_overview.inspector.groups_heading') ?></h2>
                        <a href="/admin/groups" class="btn btn-sm btn-outline"><?= _e('admin.access_overview.actions.open_groups') ?></a>
                    </div>
                    <div class="card-body">
                        <?php if ($userProfile->customGroups === []): ?>
                            <p class="text-muted text-sm mb-none"><?= _e('admin.access_overview.inspector.groups_empty') ?></p>
                        <?php else: ?>
                            <ul class="adm-gov-ref-list">
                                <?php foreach ($userProfile->customGroups as $cg): ?>
                                    <li class="adm-gov-ref-item">
                                        <div>
                                            <a href="<?= safe_href('/admin/access-overview?tab=impact&entity=group&id=' . (int) $cg['id']) ?>" class="text-bold"><?= e($cg['name']) ?></a>
                                            <span class="text-mono text-xs text-muted"><?= e($cg['slug']) ?></span>
                                            <?php if ($cg['service_centers'] !== []): ?>
                                                <div class="inline-cluster mt-xs">
                                                    <?php foreach ($cg['service_centers'] as $gsc): ?>
                                                        <span class="badge badge-neutral"><?= e($gsc['name']) ?> (<?= e($gsc['member_role']) ?>)</span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <span class="badge <?= $cg['is_active'] ? 'badge-success' : 'badge-neutral' ?>">
                                            <?= $cg['is_active'] ? _e('admin.common.active') : _e('admin.common.disabled') ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                        <?php if ($userProfile->ldapMappings !== []): ?>
                            <h3 class="adm-gov-subhead mt-md"><?= svg_icon('plug') ?> <?= _e('admin.access_overview.sections.ldap_mappings') ?></h3>
                            <ul class="adm-gov-ref-list">
                                <?php foreach ($userProfile->ldapMappings as $lm): ?>
                                    <li class="adm-gov-ref-item">
                                        <div>
                                            <span class="text-mono text-sm"><?= e($lm['group_name']) ?></span>
                                            <?php if ($lm['target_center_name'] !== null): ?>
                                                <div class="text-xs text-muted"><?= e($lm['target_center_name']) ?> (<?= e($lm['target_member_role']) ?>)</div>
                                            <?php endif; ?>
                                        </div>
                                        <span class="badge badge-info">Prio <?= (int) $lm['priority'] ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- Stellen & Stellvertreter -->
                <section class="card">
                    <div class="card-header flex-between">
                        <h2><?= svg_icon('git-branch') ?> <?= _e('admin.access_overview.inspector.positions_deputies_heading') ?></h2>
                        <a href="<?= safe_href($positionsBaseUrl) ?>" class="btn btn-sm btn-outline"><?= _e('admin.access_overview.actions.open_position') ?></a>
                    </div>
                    <div class="card-body">
                        <?php if ($userProfile->positions === []): ?>
                            <p class="text-muted text-sm"><?= _e('admin.access_overview.inspector.positions_empty') ?></p>
                        <?php else: ?>
                            <ul class="adm-gov-ref-list">
                                <?php foreach ($userProfile->positions as $p): ?>
                                    <li class="adm-gov-ref-item">
                                        <div>
                                            <a href="<?= safe_href('/admin/access-overview?tab=impact&entity=position&id=' . (int) $p['id']) ?>" class="text-bold">
                                                <?= e($p['name']) ?> (<?= e($p['code']) ?>)
                                            </a>
                                            <?php if ($p['supervisor_position_name'] !== null): ?>
                                                <div class="text-xs text-muted">
                                                    <?= _e('admin.access_overview.inspector.supervisor_label') ?>:
                                                    <?= e($p['supervisor_position_name']) ?>
                                                    <?php if ($p['supervisor_user_name'] !== null): ?>
                                                        – <?= e($p['supervisor_user_name']) ?>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="inline-cluster">
                                            <span class="badge <?= $p['is_primary'] ? 'badge-primary' : 'badge-neutral' ?>">
                                                <?= $p['is_primary'] ? _e('admin.access_overview.badge_primary_position') : _e('admin.access_overview.badge_secondary_position') ?>
                                            </span>
                                            <?php if ($irmEnabled && $p['entitlement_count'] > 0): ?>
                                                <span class="badge badge-info"><?= _e('admin.access_overview.inspector.soll_count', ['count' => $p['entitlement_count']]) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                        <h3 class="adm-gov-subhead mt-md"><?= svg_icon('users') ?> <?= _e('admin.access_overview.inspector.deputies_of_user') ?></h3>
                        <?php if ($userProfile->deputiesOfUser === []): ?>
                            <p class="text-muted text-sm"><?= _e('admin.access_overview.inspector.deputies_empty') ?></p>
                        <?php else: ?>
                            <ul class="adm-gov-ref-list">
                                <?php foreach ($userProfile->deputiesOfUser as $dep): ?>
                                    <li class="adm-gov-ref-item">
                                        <a href="<?= safe_href('/admin/access-overview?tab=user&user_id=' . (int) $dep['user_id']) ?>"><?= e($dep['name']) ?></a>
                                        <span class="badge <?= $dep['is_effective'] ? 'badge-success' : 'badge-warning' ?>">
                                            <?= $dep['is_effective'] ? _e('admin.access_overview.badge_effective') : _e('admin.access_overview.badge_ineffective') ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                        <h3 class="adm-gov-subhead mt-md"><?= svg_icon('users') ?> <?= _e('admin.access_overview.inspector.represents_principals') ?></h3>
                        <?php if ($userProfile->principalsRepresentedByUser === []): ?>
                            <p class="text-muted text-sm mb-none"><?= _e('admin.access_overview.inspector.principals_empty') ?></p>
                        <?php else: ?>
                            <ul class="adm-gov-ref-list">
                                <?php foreach ($userProfile->principalsRepresentedByUser as $prin): ?>
                                    <li class="adm-gov-ref-item">
                                        <a href="<?= safe_href('/admin/access-overview?tab=user&user_id=' . (int) $prin['user_id']) ?>"><?= e($prin['name']) ?></a>
                                        <span class="badge <?= $prin['is_effective'] ? 'badge-success' : 'badge-warning' ?>">
                                            <?= $prin['is_effective'] ? _e('admin.access_overview.badge_effective') : _e('admin.access_overview.badge_ineffective') ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </section>
            </div>

            <!-- Direkte Verantwortlichkeiten (CMDB, Workflows, Blueprints) -->
            <?php if ($userProfile->responsibilities !== []): ?>
                <div class="grid-two-col">
                    <?php foreach ($userProfile->responsibilities as $respSec): ?>
                        <section class="card">
                            <div class="card-header flex-between">
                                <h2><?= svg_icon($respSec['icon']) ?> <?= e($respSec['title']) ?></h2>
                                <span class="badge badge-neutral"><?= (int) $respSec['count'] ?></span>
                            </div>
                            <div class="card-body">
                                <ul class="adm-gov-ref-list">
                                    <?php foreach ($respSec['items'] as $item): ?>
                                        <li class="adm-gov-ref-item">
                                            <div>
                                                <?php if ($item['url'] !== null): ?>
                                                    <a href="<?= safe_href($item['url']) ?>" class="text-bold"><?= e($item['label']) ?></a>
                                                <?php else: ?>
                                                    <span class="text-bold"><?= e($item['label']) ?></span>
                                                <?php endif; ?>
                                                <?php if ($item['meta'] !== null): ?>
                                                    <div class="text-xs text-muted"><?= e($item['meta']) ?></div>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($item['badge'] !== null): ?>
                                                <span class="badge <?= e($item['badge_class'] ?? 'badge-neutral') ?>"><?= e($item['badge']) ?></span>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

    <?php else: ?>
        <!-- Tab 3: Verwendungs- & Impact-Analyse je Objekt -->
        <div class="card filter-card mb-lg">
            <form method="get" action="/admin/access-overview" class="filter-bar">
                <input type="hidden" name="tab" value="impact">
                <div class="form-group filter-field">
                    <label for="gov-impact-entity-type"><?= _e('admin.access_overview.impact.select_type_label') ?></label>
                    <select id="gov-impact-entity-type" name="entity" class="form-control form-control-sm" data-submit-on-change="true">
                        <?php foreach ([
                            \App\Enums\AccessGovernanceEntityType::ROLE,
                            \App\Enums\AccessGovernanceEntityType::GROUP,
                            \App\Enums\AccessGovernanceEntityType::SERVICE_CENTER,
                            \App\Enums\AccessGovernanceEntityType::POSITION,
                        ] as $eType): ?>
                            <option value="<?= e($eType->value) ?>" <?= $selectedEntityType === $eType ? 'selected' : '' ?>>
                                <?= e($eType->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group filter-field-search">
                    <label for="gov-impact-entity-id"><?= _e('admin.access_overview.impact.select_object_label') ?></label>
                    <select id="gov-impact-entity-id" name="id" class="form-control form-control-sm" data-searchable="true" data-submit-on-change="true">
                        <?php if ($entityOptionList === []): ?>
                            <option value=""><?= _e('admin.access_overview.impact.no_objects') ?></option>
                        <?php else: ?>
                            <?php foreach ($entityOptionList as $opt): ?>
                                <option value="<?= (int) $opt['id'] ?>" <?= $selectedEntityId === $opt['id'] ? 'selected' : '' ?>>
                                    <?= e($opt['label']) ?><?= !$opt['is_active'] ? ' [' . e(__('admin.common.disabled')) . ']' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('admin.access_overview.actions.analyze') ?></button>
                    <?php if ($impactReport !== null): ?>
                        <a href="<?= safe_href($impactReport->adminEditUrl) ?>" class="btn btn-outline btn-sm">
                            <?= svg_icon('external-link') ?> <?= _e('admin.access_overview.actions.open_in_admin') ?>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <?php if ($impactError !== null): ?>
            <div class="alert alert-warning mb-lg"><?= e($impactError) ?></div>
        <?php elseif ($impactReport === null): ?>
            <div class="card">
                <div class="card-body text-muted"><?= _e('admin.access_overview.impact.empty_selection') ?></div>
            </div>
        <?php else: ?>
            <!-- Impact-Kopf & Änderungs-Konsequenzen -->
            <section class="card mb-lg">
                <div class="card-header flex-between">
                    <h2>
                        <?= svg_icon($impactReport->entityType->icon()) ?>
                        <?= e($impactReport->entityTitle) ?>
                        <?php if ($impactReport->entitySubtitle !== null && $impactReport->entitySubtitle !== ''): ?>
                            <span class="text-mono text-muted text-sm"><?= e($impactReport->entitySubtitle) ?></span>
                        <?php endif; ?>
                    </h2>
                    <div class="inline-cluster">
                        <?php foreach ($impactReport->badges as $b): ?>
                            <span class="badge <?= e($b['class']) ?>"><?= e($b['label']) ?></span>
                        <?php endforeach; ?>
                        <span class="badge badge-info">
                            <?= _e('admin.access_overview.impact.total_refs_badge', ['count' => $impactReport->totalReferenceCount]) ?>
                        </span>
                    </div>
                </div>
                <div class="card-body">
                    <h3 class="adm-gov-subhead"><?= svg_icon('alert-triangle') ?> <?= _e('admin.access_overview.impact.consequences_heading') ?></h3>
                    <ul class="adm-gov-consequence-list">
                        <?php foreach ($impactReport->changeConsequences as $line): ?>
                            <li><?= e($line) ?></li>
                        <?php endforeach; ?>
                    </ul>

                    <?php if ($impactReport->findings !== []): ?>
                        <div class="mt-md">
                            <?php foreach ($impactReport->findings as $ef): ?>
                                <div class="alert alert-<?= $ef->severity === \App\Enums\AccessGovernanceFindingSeverity::CRITICAL ? 'danger' : 'warning' ?> flex-between gap-sm mb-sm">
                                    <span><strong><?= e($ef->title) ?>:</strong> <?= e($ef->detail) ?></span>
                                    <a href="<?= safe_href($ef->actionUrl) ?>" class="btn btn-sm btn-outline"><?= e($ef->actionLabel) ?></a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Abhängigkeits-Karten -->
            <div class="grid-two-col">
                <?php foreach ($impactReport->sections as $sec): ?>
                    <section class="card">
                        <div class="card-header flex-between">
                            <h2><?= svg_icon($sec['icon']) ?> <?= e($sec['title']) ?></h2>
                            <span class="badge <?= $sec['count'] > 0 ? 'badge-info' : 'badge-neutral' ?>"><?= (int) $sec['count'] ?></span>
                        </div>
                        <div class="card-body">
                            <?php if ($sec['items'] === []): ?>
                                <p class="text-muted text-sm mb-none"><?= _e('admin.access_overview.impact.section_empty') ?></p>
                            <?php else: ?>
                                <ul class="adm-gov-ref-list">
                                    <?php foreach ($sec['items'] as $item): ?>
                                        <li class="adm-gov-ref-item">
                                            <div>
                                                <?php if ($item['url'] !== null): ?>
                                                    <a href="<?= safe_href($item['url']) ?>" class="text-bold"><?= e($item['label']) ?></a>
                                                <?php else: ?>
                                                    <span class="text-bold"><?= e($item['label']) ?></span>
                                                <?php endif; ?>
                                                <?php if ($item['meta'] !== null && $item['meta'] !== ''): ?>
                                                    <div class="text-xs text-muted"><?= e($item['meta']) ?></div>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($item['badge'] !== null): ?>
                                                <span class="badge <?= e($item['badge_class'] ?? 'badge-neutral') ?>"><?= e($item['badge']) ?></span>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
