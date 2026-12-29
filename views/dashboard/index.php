<?php
declare(strict_types=1);

/**
 * Rollenadaptives ITIL-Dashboard (F-092).
 *
 * @var string|null $dashboardProfile
 * @var int $activeUserCount
 * @var int $auditLogCount
 * @var array{total: int, open_incidents: int, open_requests: int, pending: int} $ticketStats
 * @var array{collaborations: int, open_collaborations: int, pending_approvals: int}|null $involvementCounts
 * @var array{tickets: int, changes: int, procurement: int, vulnerabilities: int, irm: int, total: int}|null $approvalCounts
 * @var int|null $activeMajorIncidentsCount
 * @var array{has_cmdb: bool, has_drifts: bool, has_contracts: bool, has_licenses: bool, total_cis: int, open_drifts: int, expiring_contracts: int, license_alerts: int}|null $assetStats
 * @var array{pending_permission_grants: int, pending_module_requests: int, total: int}|null $adminDualControlStats
 * @var list<\App\Models\AuditLog> $recentAuditLogs
 * @var list<\App\Models\ServiceIncidentBroadcast> $activeBanners
 * @var array{active_entitlements: int, assigned_positions: int} $irmStats
 * @var array{open_total: int, critical_open: int, high_open: int, kev_open: int, sla_breached: int, pending_triage: int, can_triage?: bool}|null $vulnStats
 */

$roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
$baseRole = (string) \App\Core\Session::get('base_role', $roleSlug);
$profile  = $dashboardProfile ?? (
    is_revisor() ? 'revisor' : ($roleSlug === 'admin' ? 'admin' : match ($baseRole !== '' ? $baseRole : $roleSlug) {
        'admin', 'teamlead' => 'teamlead',
        'agent'             => 'agent',
        'approver'          => 'approver',
        'asset_manager'     => 'asset_manager',
        default             => 'requester',
    })
);

$stats             = $ticketStats ?? ['total' => 0, 'open_incidents' => 0, 'open_requests' => 0, 'pending' => 0];
$activeBanners     = $activeBanners ?? [];
$irmStats          = $irmStats ?? ['active_entitlements' => 0, 'assigned_positions' => 0];
$involvementCounts = $involvementCounts ?? [
    'collaborations'      => 0,
    'open_collaborations' => 0,
    'pending_approvals'   => 0,
];
$approvalCounts = $approvalCounts ?? [
    'tickets'         => 0,
    'changes'         => 0,
    'procurement'     => 0,
    'vulnerabilities' => 0,
    'irm'             => 0,
    'total'           => 0,
];
$activeMajorIncidentsCount = (int) ($activeMajorIncidentsCount ?? 0);
$assetStats                = $assetStats ?? null;
$adminDualControlStats     = $adminDualControlStats ?? null;
$recentAuditLogs           = $recentAuditLogs ?? [];

$canUseDeflection    = \App\Core\Session::hasPermission('deflection.use') || $roleSlug === 'requester';
$canViewIrmPositions = \App\Core\Session::hasPermission('irm.positions.manage')
    || \App\Core\Session::hasPermission('irm.audit.view')
    || \App\Core\Session::hasPermission('system.settings');
$canViewVulnTriage   = isset($vulnStats['can_triage'])
    ? (bool) $vulnStats['can_triage']
    : ($roleSlug === 'admin' || is_revisor() || \App\Core\Session::hasPermission('vulnerability.view') || \App\Core\Session::hasPermission('vulnerability.triage') || \App\Core\Session::hasPermission('vulnerability.view_all'));
$canOpenApprovalHub  = is_module_enabled(\App\Enums\SystemModule::SELF_SERVICE_ORDERS)
    && !is_revisor()
    && (
        $approvalCounts['total'] > 0
        || $roleSlug === 'admin'
        || \App\Core\Session::hasPermission('approval.decide')
        || \App\Core\Session::hasPermission('change.approve')
        || \App\Core\Session::hasPermission('irm.certification.review')
        || \App\Core\Session::hasPermission('procurement.gate.decide')
        || \App\Core\Session::hasPermission('vulnerability.exception.approve')
    );

$showSmartSearch = $canUseDeflection && is_dashboard_widget_visible('smart_search');
$showActionTiles = is_dashboard_widget_visible('action_tiles');
$showNavTiles    = is_dashboard_widget_visible('navigation_tiles');
$isRequesterView = $profile === 'requester';
?>

<?php require dirname(__DIR__) . '/partials/broadcast_banner.php'; ?>

<?php if ($profile === 'admin' && $adminDualControlStats !== null && ($adminDualControlStats['total'] ?? 0) > 0): ?>
<section class="alert alert-warning dashboard-4ap-banner mb-lg" role="status">
    <div class="dashboard-4ap-banner-content">
        <span class="dashboard-4ap-banner-icon"><?= svg_icon('shield') ?></span>
        <div>
            <strong><?= _e('portal.dashboard.dual_control_banner_title') ?></strong>
            <div class="text-sm">
                <?= _e('portal.dashboard.dual_control_banner_desc', ['total' => (int) $adminDualControlStats['total']]) ?>
            </div>
        </div>
    </div>
    <div class="action-group">
        <?php if (($adminDualControlStats['pending_permission_grants'] ?? 0) > 0): ?>
            <a href="/admin/roles" class="btn btn-secondary btn-sm">
                <?= svg_icon('shield') ?> <?= _e('portal.dashboard.dual_control_btn_roles', ['count' => (int) $adminDualControlStats['pending_permission_grants']]) ?>
            </a>
        <?php endif; ?>
        <?php if (($adminDualControlStats['pending_module_requests'] ?? 0) > 0): ?>
            <a href="/admin/settings/platform?tab=modules" class="btn btn-outline btn-sm">
                <?= svg_icon('sliders') ?> <?= _e('portal.dashboard.dual_control_btn_modules', ['count' => (int) $adminDualControlStats['pending_module_requests']]) ?>
            </a>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<?php if (!$isRequesterView): ?>
    <?php
    $heroMeta = match ($profile) {
        'teamlead' => [
            'icon'  => 'bar-chart',
            'title' => __('portal.dashboard.role_hero_teamlead_title'),
            'desc'  => __('portal.dashboard.role_hero_teamlead_desc'),
        ],
        'agent' => [
            'icon'  => 'ticket',
            'title' => __('portal.dashboard.role_hero_agent_title'),
            'desc'  => __('portal.dashboard.role_hero_agent_desc'),
        ],
        'approver' => [
            'icon'  => 'check-circle',
            'title' => __('portal.dashboard.role_hero_approver_title'),
            'desc'  => __('portal.dashboard.role_hero_approver_desc'),
        ],
        'asset_manager' => [
            'icon'  => 'server',
            'title' => __('portal.dashboard.role_hero_asset_manager_title'),
            'desc'  => __('portal.dashboard.role_hero_asset_manager_desc'),
        ],
        'revisor' => [
            'icon'  => 'shield',
            'title' => __('portal.dashboard.role_hero_revisor_title'),
            'desc'  => __('portal.dashboard.role_hero_revisor_desc'),
        ],
        default => [
            'icon'  => 'settings',
            'title' => __('portal.dashboard.role_hero_admin_title'),
            'desc'  => __('portal.dashboard.role_hero_admin_desc'),
        ],
    };
    ?>
    <section class="card dashboard-role-hero mb-lg" data-dashboard-profile="<?= e($profile) ?>">
        <div class="dashboard-role-hero-head">
            <div class="dashboard-role-hero-title-wrap">
                <span class="dashboard-role-hero-icon"><?= svg_icon($heroMeta['icon']) ?></span>
                <div>
                    <h2 class="dashboard-role-hero-title"><?= e($heroMeta['title']) ?></h2>
                    <p class="text-muted text-sm mb-none"><?= e($heroMeta['desc']) ?></p>
                </div>
            </div>
            <div class="dashboard-role-actions action-group">
                <?php if ($profile === 'approver'): ?>
                    <?php if ($canOpenApprovalHub): ?>
                        <a href="/orders?tab=approvals" class="btn btn-primary btn-sm">
                            <?= svg_icon('check-circle') ?> <?= _e('portal.dashboard.approval_hub_open_all', ['count' => (int) $approvalCounts['total']]) ?>
                        </a>
                    <?php endif; ?>
                    <?php if (is_module_enabled(\App\Enums\SystemModule::TICKETING)): ?>
                        <a href="/tickets" class="btn btn-outline btn-sm"><?= svg_icon('ticket') ?> <?= _e('portal.dashboard.btn_open_tickets') ?></a>
                    <?php endif; ?>
                <?php elseif ($profile === 'agent' || $profile === 'teamlead'): ?>
                    <?php if (is_module_enabled(\App\Enums\SystemModule::TICKETING)): ?>
                        <a href="/tickets" class="btn btn-primary btn-sm"><?= svg_icon('ticket') ?> <?= _e('portal.dashboard.btn_open_tickets') ?></a>
                    <?php endif; ?>
                    <?php if ($activeMajorIncidentsCount > 0): ?>
                        <a href="/major-incidents" class="btn btn-danger btn-sm">
                            <?= svg_icon('zap') ?> <?= _e('portal.dashboard.btn_open_major_incidents', ['count' => $activeMajorIncidentsCount]) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($profile === 'teamlead' && is_module_enabled(\App\Enums\SystemModule::REPORTING_CSAT) && \App\Core\Session::hasPermission('report.view')): ?>
                        <a href="/reports" class="btn btn-outline btn-sm"><?= svg_icon('bar-chart') ?> <?= _e('portal.dashboard.btn_open_reports') ?></a>
                    <?php endif; ?>
                    <?php if ($profile === 'teamlead' && is_module_enabled(\App\Enums\SystemModule::REPORTING_CSAT) && \App\Core\Session::hasPermission('csat.view')): ?>
                        <a href="/admin/csat" class="btn btn-outline btn-sm"><?= svg_icon('star') ?> <?= _e('portal.dashboard.btn_open_csat') ?></a>
                    <?php endif; ?>
                    <?php if ($canOpenApprovalHub && ($approvalCounts['total'] ?? 0) > 0): ?>
                        <a href="/orders?tab=approvals" class="btn btn-secondary btn-sm">
                            <?= svg_icon('check-circle') ?> <?= _e('portal.dashboard.approval_hub_open_all', ['count' => (int) $approvalCounts['total']]) ?>
                        </a>
                    <?php endif; ?>
                <?php elseif ($profile === 'asset_manager'): ?>
                    <?php if (is_module_enabled(\App\Enums\SystemModule::CMDB) && (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.manage'))): ?>
                        <a href="/cmdb" class="btn btn-primary btn-sm"><?= svg_icon('server') ?> <?= _e('portal.dashboard.btn_open_cmdb') ?></a>
                    <?php endif; ?>
                    <?php if (is_module_enabled(\App\Enums\SystemModule::CMDB) && (\App\Core\Session::hasPermission('cmdb.drift_view') || \App\Core\Session::hasPermission('cmdb.drift_manage'))): ?>
                        <a href="/cmdb/drifts" class="btn btn-outline btn-sm"><?= svg_icon('activity') ?> <?= _e('portal.dashboard.btn_open_drifts') ?></a>
                    <?php endif; ?>
                    <?php if (is_module_enabled(\App\Enums\SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT) && \App\Core\Session::hasPermission('contract.view')): ?>
                        <a href="/contracts" class="btn btn-outline btn-sm"><?= svg_icon('file-text') ?> <?= _e('portal.dashboard.btn_open_contracts') ?></a>
                    <?php endif; ?>
                    <?php if (is_module_enabled(\App\Enums\SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT) && \App\Core\Session::hasPermission('license.view')): ?>
                        <a href="/licenses" class="btn btn-outline btn-sm"><?= svg_icon('key') ?> <?= _e('portal.dashboard.btn_open_licenses') ?></a>
                    <?php endif; ?>
                    <?php if (\App\Core\Session::hasPermission('data.cmdb.import') || \App\Core\Session::hasPermission('data.cmdb.export')): ?>
                        <a href="/data" class="btn btn-outline btn-sm"><?= svg_icon('database') ?> <?= _e('portal.dashboard.btn_open_data_hub') ?></a>
                    <?php endif; ?>
                <?php elseif ($profile === 'revisor'): ?>
                    <?php if (\App\Core\Session::hasPermission('audit.view')): ?>
                        <a href="/revisor" class="btn btn-primary btn-sm"><?= svg_icon('shield') ?> <?= _e('portal.dashboard.btn_open_revisor_cockpit') ?></a>
                        <a href="/audit" class="btn btn-outline btn-sm"><?= svg_icon('list') ?> <?= _e('portal.dashboard.btn_open_audit_log') ?></a>
                    <?php endif; ?>
                    <?php if (is_module_enabled(\App\Enums\SystemModule::REPORTING_CSAT) && (\App\Core\Session::hasPermission('report.view') || \App\Core\Session::hasPermission('audit.view'))): ?>
                        <a href="/reports" class="btn btn-outline btn-sm"><?= svg_icon('bar-chart') ?> <?= _e('portal.dashboard.btn_open_reports') ?></a>
                    <?php endif; ?>
                    <?php if (is_module_enabled(\App\Enums\SystemModule::CMDB) && \App\Core\Session::hasPermission('cmdb.drift_view')): ?>
                        <a href="/cmdb/drifts" class="btn btn-outline btn-sm"><?= svg_icon('activity') ?> <?= _e('portal.dashboard.btn_open_drifts') ?></a>
                    <?php endif; ?>
                <?php else: ?>
                    <?php if (\App\Core\Session::hasPermission('system.settings')): ?>
                        <a href="/admin/settings/platform" class="btn btn-primary btn-sm"><?= svg_icon('settings') ?> <?= _e('portal.dashboard.btn_open_settings') ?></a>
                    <?php endif; ?>
                    <?php if (\App\Core\Session::hasPermission('user.view')): ?>
                        <a href="/admin/users" class="btn btn-outline btn-sm"><?= svg_icon('users') ?> <?= _e('portal.dashboard.btn_open_users') ?></a>
                    <?php endif; ?>
                    <?php if ($canOpenApprovalHub && ($approvalCounts['total'] ?? 0) > 0): ?>
                        <a href="/orders?tab=approvals" class="btn btn-secondary btn-sm">
                            <?= svg_icon('check-circle') ?> <?= _e('portal.dashboard.approval_hub_open_all', ['count' => (int) $approvalCounts['total']]) ?>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($profile === 'approver' || ($canOpenApprovalHub && ($approvalCounts['total'] ?? 0) > 0)): ?>
            <div class="dashboard-approval-strip">
                <?php if (($approvalCounts['total'] ?? 0) === 0): ?>
                    <span class="text-muted text-sm"><?= svg_icon('check-circle') ?> <?= _e('portal.dashboard.approval_hub_none') ?></span>
                <?php else: ?>
                    <?php if (($approvalCounts['tickets'] ?? 0) > 0): ?>
                        <a href="/orders?tab=approvals" class="dashboard-involvement-pill is-approval">
                            <?= svg_icon('ticket') ?>
                            <span><?= _e('portal.dashboard.approval_pill_tickets') ?></span>
                            <span class="badge badge-warning"><?= (int) $approvalCounts['tickets'] ?></span>
                        </a>
                    <?php endif; ?>
                    <?php if (($approvalCounts['changes'] ?? 0) > 0): ?>
                        <a href="/orders?tab=approvals" class="dashboard-involvement-pill is-approval">
                            <?= svg_icon('calendar') ?>
                            <span><?= _e('portal.dashboard.approval_pill_changes') ?></span>
                            <span class="badge badge-warning"><?= (int) $approvalCounts['changes'] ?></span>
                        </a>
                    <?php endif; ?>
                    <?php if (($approvalCounts['procurement'] ?? 0) > 0): ?>
                        <a href="/orders?tab=approvals" class="dashboard-involvement-pill is-approval">
                            <?= svg_icon('layers') ?>
                            <span><?= _e('portal.dashboard.approval_pill_procurement') ?></span>
                            <span class="badge badge-warning"><?= (int) $approvalCounts['procurement'] ?></span>
                        </a>
                    <?php endif; ?>
                    <?php if (($approvalCounts['vulnerabilities'] ?? 0) > 0): ?>
                        <a href="/orders?tab=approvals" class="dashboard-involvement-pill is-approval">
                            <?= svg_icon('shield') ?>
                            <span><?= _e('portal.dashboard.approval_pill_vulnerabilities') ?></span>
                            <span class="badge badge-warning"><?= (int) $approvalCounts['vulnerabilities'] ?></span>
                        </a>
                    <?php endif; ?>
                    <?php if (($approvalCounts['irm'] ?? 0) > 0): ?>
                        <a href="/orders?tab=approvals" class="dashboard-involvement-pill is-approval">
                            <?= svg_icon('users') ?>
                            <span><?= _e('portal.dashboard.approval_pill_irm') ?></span>
                            <span class="badge badge-warning"><?= (int) $approvalCounts['irm'] ?></span>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($isRequesterView): ?>
    <?php if ($showSmartSearch): ?>
        <section class="card smart-search-card mb-lg">
            <div class="smart-search-inner">
                <h2 class="smart-search-title"><?= _e('portal.dashboard.smart_search_title') ?></h2>
                <p class="smart-search-subtitle"><?= _e('portal.dashboard.smart_search_subtitle') ?></p>

                <div class="smart-search-wrapper">
                    <div class="smart-search-field-row">
                        <span class="smart-search-icon-left"><?= svg_icon('search') ?></span>
                        <input type="text" id="smart-search-input" class="form-control smart-search-input-hero" autocomplete="off"
                               placeholder="<?= _e('portal.dashboard.smart_search_ph') ?>">
                        <span id="smart-search-spinner" class="smart-search-spinner-right"><?= svg_icon('spinner', ['class' => 'icon icon-spin']) ?></span>
                    </div>
                    <div id="smart-search-dropdown" class="card smart-search-dropdown-card"></div>
                </div>

                <div class="smart-search-topics">
                    <span class="smart-search-topics-label"><?= _e('portal.dashboard.topics_label') ?></span>
                    <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="<?= _e('portal.dashboard.topic_password_query') ?>"><?= _e('portal.dashboard.topic_password_label') ?></button>
                    <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="<?= _e('portal.dashboard.topic_vpn_query') ?>"><?= _e('portal.dashboard.topic_vpn_label') ?></button>
                    <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="<?= _e('portal.dashboard.topic_hardware_query') ?>"><?= _e('portal.dashboard.topic_hardware_label') ?></button>
                    <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="<?= _e('portal.dashboard.topic_printer_query') ?>"><?= _e('portal.dashboard.topic_printer_label') ?></button>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($showActionTiles): ?>
        <section class="portal-dispatcher mb-lg">
            <div class="portal-section-header">
                <h2><?= is_module_enabled('ticketing') ? _e('portal.dashboard.section_problem_type') : _e('portal.dashboard.section_actions_orders') ?></h2>
            </div>

            <div class="grid-action-tiles">
                <?php if (is_module_enabled('ticketing') && \App\Core\Session::hasPermission('ticket.create')): ?>
                    <a href="/tickets/create-incident" class="action-tile">
                        <span class="action-tile-icon"><?= svg_icon('settings') ?></span>
                        <h3><?= _e('portal.dashboard.tile_incident_title') ?></h3>
                        <p><?= _e('portal.dashboard.tile_incident_desc') ?></p>
                    </a>

                    <a href="/tickets/create-request" class="action-tile">
                        <span class="action-tile-icon"><?= svg_icon('help-circle') ?></span>
                        <h3><?= _e('portal.dashboard.tile_request_title') ?></h3>
                        <p><?= _e('portal.dashboard.tile_request_desc') ?></p>
                    </a>
                <?php elseif (is_module_enabled('irm')): ?>
                    <?php if (\App\Core\Session::hasPermission('irm.catalog.request')): ?>
                        <a href="/irm/request" class="action-tile">
                            <span class="action-tile-icon"><?= svg_icon('shield') ?></span>
                            <h3><?= _e('portal.dashboard.tile_irm_title') ?></h3>
                            <p><?= _e('portal.dashboard.tile_irm_desc') ?></p>
                        </a>
                    <?php endif; ?>
                    <?php if (is_module_enabled(\App\Enums\SystemModule::SELF_SERVICE_ORDERS)): ?>
                        <a href="/orders" class="action-tile">
                            <span class="action-tile-icon"><?= svg_icon('file-text') ?></span>
                            <h3><?= _e('portal.dashboard.tile_orders_title') ?></h3>
                            <p><?= _e('portal.dashboard.tile_orders_desc') ?></p>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
<?php endif; ?>

<?php $dueFollowUpsCount = (int) ($dueFollowUpsCount ?? 0); ?>
<?php if (is_module_enabled('ticketing') && ($dueFollowUpsCount > 0 || ($involvementCounts['open_collaborations'] ?? 0) > 0 || ($involvementCounts['pending_approvals'] ?? 0) > 0 || ($involvementCounts['co_requested'] ?? 0) > 0)): ?>
<section class="card dashboard-involvement-card mb-lg" id="dashboard-involvement-widget">
    <div class="dashboard-involvement-head">
        <div class="dashboard-involvement-title-wrap">
            <?= svg_icon('bell', ['class' => 'icon text-primary']) ?>
            <h2><?= _e('portal.dashboard.involvement_title') ?></h2>
        </div>
        <div class="dashboard-involvement-links">
            <?php if ($dueFollowUpsCount > 0): ?>
                <a href="/tickets?activity=follow_ups" class="dashboard-involvement-pill is-follow-up">
                    <?= svg_icon('clock', ['class' => 'icon']) ?>
                    <span><?= _e('portal.dashboard.involvement_follow_ups_label') ?></span>
                    <span class="badge badge-danger"><?= $dueFollowUpsCount ?></span>
                </a>
            <?php endif; ?>
            <?php if (($involvementCounts['pending_approvals'] ?? 0) > 0): ?>
                <a href="/tickets?involvement=pending_approvals" class="dashboard-involvement-pill is-approval">
                    <?= svg_icon('shield', ['class' => 'icon']) ?>
                    <span><?= _e('portal.dashboard.involvement_approvals_label') ?></span>
                    <span class="badge badge-warning"><?= (int) $involvementCounts['pending_approvals'] ?></span>
                </a>
            <?php endif; ?>
            <?php if (($involvementCounts['open_collaborations'] ?? 0) > 0): ?>
                <a href="/tickets?involvement=collaborations" class="dashboard-involvement-pill is-collab">
                    <?= svg_icon('users', ['class' => 'icon']) ?>
                    <span><?= _e('portal.dashboard.involvement_collaborations_label') ?></span>
                    <span class="badge badge-info"><?= (int) $involvementCounts['open_collaborations'] ?></span>
                </a>
            <?php endif; ?>
            <?php if (($involvementCounts['co_requested'] ?? 0) > 0): ?>
                <a href="/tickets?involvement=co_requested" class="dashboard-involvement-pill is-collab">
                    <?= svg_icon('user', ['class' => 'icon']) ?>
                    <span><?= _e('portal.dashboard.involvement_co_requested_label') ?></span>
                    <span class="badge badge-info"><?= (int) $involvementCounts['co_requested'] ?></span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Zentrale KPI-Übersicht (rollenspezifisch angereichert) -->
<div class="grid-stats">
    <?php if ($profile === 'asset_manager' && $assetStats !== null): ?>
        <?php if (!empty($assetStats['has_cmdb'])): ?>
            <div class="card stat-card">
                <div class="stat-label"><?= _e('portal.dashboard.stat_total_cis') ?></div>
                <div class="stat-value"><?= (int) $assetStats['total_cis'] ?></div>
                <div class="stat-meta"><a href="/cmdb"><?= _e('portal.dashboard.stat_show_cmdb') ?> <?= svg_icon('arrow-right') ?></a></div>
            </div>
        <?php endif; ?>
        <?php if (!empty($assetStats['has_drifts'])): ?>
            <div class="card stat-card">
                <div class="stat-label"><?= _e('portal.dashboard.stat_open_drifts') ?></div>
                <div class="stat-value<?= (int) $assetStats['open_drifts'] > 0 ? ' text-warning' : '' ?>"><?= (int) $assetStats['open_drifts'] ?></div>
                <div class="stat-meta"><a href="/cmdb/drifts"><?= _e('portal.dashboard.stat_show_drifts') ?> <?= svg_icon('arrow-right') ?></a></div>
            </div>
        <?php endif; ?>
        <?php if (!empty($assetStats['has_contracts'])): ?>
            <div class="card stat-card">
                <div class="stat-label"><?= _e('portal.dashboard.stat_expiring_contracts') ?></div>
                <div class="stat-value<?= (int) $assetStats['expiring_contracts'] > 0 ? ' text-warning' : '' ?>"><?= (int) $assetStats['expiring_contracts'] ?></div>
                <div class="stat-meta"><a href="/contracts"><?= _e('portal.dashboard.stat_show_contracts') ?> <?= svg_icon('arrow-right') ?></a></div>
            </div>
        <?php endif; ?>
        <?php if (!empty($assetStats['has_licenses'])): ?>
            <div class="card stat-card">
                <div class="stat-label"><?= _e('portal.dashboard.stat_license_alerts') ?></div>
                <div class="stat-value<?= (int) $assetStats['license_alerts'] > 0 ? ' text-danger' : '' ?>"><?= (int) $assetStats['license_alerts'] ?></div>
                <div class="stat-meta"><a href="/licenses"><?= _e('portal.dashboard.stat_show_licenses') ?> <?= svg_icon('arrow-right') ?></a></div>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($canOpenApprovalHub && ($profile === 'approver' || ($approvalCounts['total'] ?? 0) > 0)): ?>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_pending_approvals_total') ?></div>
            <div class="stat-value<?= (int) $approvalCounts['total'] > 0 ? ' text-warning' : '' ?>"><?= (int) $approvalCounts['total'] ?></div>
            <div class="stat-meta"><a href="/orders?tab=approvals"><?= _e('portal.dashboard.stat_open_approval_hub') ?> <?= svg_icon('arrow-right') ?></a></div>
        </div>
    <?php endif; ?>

    <?php if ($activeMajorIncidentsCount > 0): ?>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_active_major') ?></div>
            <div class="stat-value text-danger"><?= $activeMajorIncidentsCount ?></div>
            <div class="stat-meta"><a href="/major-incidents"><?= _e('portal.dashboard.stat_show_major') ?> <?= svg_icon('arrow-right') ?></a></div>
        </div>
    <?php endif; ?>

    <?php if (is_dashboard_widget_visible('ticket_stats')): ?>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_open_incidents') ?></div>
            <div class="stat-value"><?= (int) $stats['open_incidents'] ?></div>
            <div class="stat-meta"><a href="/tickets?type=incident&amp;status=open&amp;activity=&amp;q="><?= _e('portal.dashboard.stat_show_incidents') ?> <?= svg_icon('arrow-right') ?></a></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_open_requests') ?></div>
            <div class="stat-value"><?= (int) $stats['open_requests'] ?></div>
            <div class="stat-meta"><a href="/tickets?type=service_request&amp;status=open&amp;activity=&amp;q="><?= _e('portal.dashboard.stat_show_requests') ?> <?= svg_icon('arrow-right') ?></a></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_sla_paused') ?></div>
            <div class="stat-value"><?= (int) $stats['pending'] ?></div>
            <div class="stat-meta"><a href="/tickets?status=pending"><?= _e('portal.dashboard.stat_show_pending') ?> <?= svg_icon('arrow-right') ?></a></div>
        </div>
    <?php endif; ?>

    <?php if ($profile !== 'asset_manager' && $assetStats !== null && !empty($assetStats['has_drifts'])): ?>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_open_drifts') ?></div>
            <div class="stat-value<?= (int) $assetStats['open_drifts'] > 0 ? ' text-warning' : '' ?>"><?= (int) $assetStats['open_drifts'] ?></div>
            <div class="stat-meta"><a href="/cmdb/drifts"><?= _e('portal.dashboard.stat_show_drifts') ?> <?= svg_icon('arrow-right') ?></a></div>
        </div>
    <?php endif; ?>

    <?php if (is_dashboard_widget_visible('irm_stats')): ?>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_active_rights') ?></div>
            <div class="stat-value"><?= (int) ($irmStats['active_entitlements'] ?? 0) ?></div>
            <div class="stat-meta"><a href="/irm/my-access"><?= _e('portal.dashboard.stat_my_rights') ?> <?= svg_icon('arrow-right') ?></a></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_assigned_pos') ?></div>
            <div class="stat-value"><?= (int) ($irmStats['assigned_positions'] ?? 0) ?></div>
            <div class="stat-meta">
                <?php if ($canViewIrmPositions): ?>
                    <a href="/irm/positions"><?= _e('portal.dashboard.stat_show_positions') ?> <?= svg_icon('arrow-right') ?></a>
                <?php else: ?>
                    <a href="/irm/my-access"><?= _e('portal.dashboard.stat_my_rights') ?> <?= svg_icon('arrow-right') ?></a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (is_dashboard_widget_visible('audit_logs')): ?>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_audit_entries') ?></div>
            <div class="stat-value"><?= (int) $auditLogCount ?></div>
            <div class="stat-meta"><?= _e('portal.dashboard.stat_active_users', ['count' => $activeUserCount]) ?></div>
        </div>
    <?php endif; ?>

    <?php if (!empty($vulnStats) && is_module_enabled(\App\Enums\SystemModule::VULNERABILITY_MANAGEMENT)): ?>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_vuln_open') ?></div>
            <div class="stat-value"><?= (int) ($vulnStats['open_total'] ?? 0) ?></div>
            <div class="stat-meta">
                <?= _e('portal.dashboard.stat_vuln_meta', [
                    'critical' => (int) ($vulnStats['critical_open'] ?? 0),
                    'kev'      => (int) ($vulnStats['kev_open'] ?? 0),
                    'breached' => (int) ($vulnStats['sla_breached'] ?? 0),
                ]) ?>
                · <a href="/vulnerabilities"><?= _e('portal.dashboard.stat_vuln_cockpit') ?> <?= svg_icon('arrow-right') ?></a>
            </div>
        </div>

        <?php if ($canViewVulnTriage): ?>
            <div class="card stat-card">
                <div class="stat-label"><?= _e('portal.dashboard.stat_vuln_triage') ?></div>
                <div class="stat-value"><?= (int) ($vulnStats['pending_triage'] ?? 0) ?></div>
                <div class="stat-meta"><a href="/vulnerabilities/triage"><?= _e('portal.dashboard.stat_vuln_open_triage') ?> <?= svg_icon('arrow-right') ?></a></div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if ($recentAuditLogs !== [] && is_dashboard_widget_visible('audit_logs')): ?>
<section class="card mt-lg">
    <div class="card-header flex-between">
        <h2><?= _e('portal.dashboard.recent_audit_title') ?></h2>
        <a href="/audit" class="btn btn-outline btn-sm"><?= _e('portal.dashboard.show_all') ?> <?= svg_icon('arrow-right') ?></a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('portal.dashboard.col_timestamp') ?></th>
                    <th><?= _e('portal.dashboard.col_actor') ?></th>
                    <th><?= _e('portal.dashboard.col_object') ?></th>
                    <th><?= _e('portal.dashboard.col_action') ?></th>
                    <th><?= _e('portal.dashboard.col_ip') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentAuditLogs as $log): ?>
                    <tr>
                        <td class="text-mono"><?= e(format_datetime($log->createdAt, true)) ?></td>
                        <td><?= e($log->actorUsername ?? __('portal.dashboard.actor_system')) ?></td>
                        <td><span class="badge badge-neutral"><?= e($log->entityType) ?> #<?= (int) $log->entityId ?></span></td>
                        <td><code><?= e($log->action) ?></code></td>
                        <td class="text-mono">
                            <?php if (\App\Core\Session::hasPermission('audit.view_ip')): ?>
                                <?= e($log->ipAddress ?? '–') ?>
                            <?php else: ?>
                                <span class="text-muted text-sm"><em><?= _e('portal.dashboard.ip_hidden') ?></em></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($isRequesterView && $showNavTiles): ?>
    <div class="mt-lg">
        <?php require __DIR__ . '/partials/navigation_tiles.php'; ?>
    </div>
<?php elseif (!$isRequesterView && ($showSmartSearch || $showActionTiles || $showNavTiles)): ?>
    <details class="card card-collapsible mt-lg dashboard-secondary-tools">
        <summary class="card-header cursor-pointer flex-between">
            <div class="card-summary-left">
                <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                <strong><?= _e('portal.dashboard.secondary_tools_summary') ?></strong>
            </div>
        </summary>
        <div class="card-collapsible-content">
            <?php if ($showSmartSearch): ?>
                <section class="card smart-search-card mb-lg">
                    <div class="smart-search-inner">
                        <h2 class="smart-search-title"><?= _e('portal.dashboard.smart_search_title') ?></h2>
                        <p class="smart-search-subtitle"><?= _e('portal.dashboard.smart_search_subtitle') ?></p>

                        <div class="smart-search-wrapper">
                            <div class="smart-search-field-row">
                                <span class="smart-search-icon-left"><?= svg_icon('search') ?></span>
                                <input type="text" id="smart-search-input" class="form-control smart-search-input-hero" autocomplete="off"
                                       placeholder="<?= _e('portal.dashboard.smart_search_ph') ?>">
                                <span id="smart-search-spinner" class="smart-search-spinner-right"><?= svg_icon('spinner', ['class' => 'icon icon-spin']) ?></span>
                            </div>
                            <div id="smart-search-dropdown" class="card smart-search-dropdown-card"></div>
                        </div>

                        <div class="smart-search-topics">
                            <span class="smart-search-topics-label"><?= _e('portal.dashboard.topics_label') ?></span>
                            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="<?= _e('portal.dashboard.topic_password_query') ?>"><?= _e('portal.dashboard.topic_password_label') ?></button>
                            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="<?= _e('portal.dashboard.topic_vpn_query') ?>"><?= _e('portal.dashboard.topic_vpn_label') ?></button>
                            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="<?= _e('portal.dashboard.topic_hardware_query') ?>"><?= _e('portal.dashboard.topic_hardware_label') ?></button>
                            <button type="button" class="btn btn-outline btn-sm quick-topic-btn" data-query="<?= _e('portal.dashboard.topic_printer_query') ?>"><?= _e('portal.dashboard.topic_printer_label') ?></button>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($showActionTiles): ?>
                <section class="portal-dispatcher mb-lg">
                    <div class="portal-section-header">
                        <h2><?= is_module_enabled('ticketing') ? _e('portal.dashboard.section_problem_type') : _e('portal.dashboard.section_actions_orders') ?></h2>
                    </div>

                    <div class="grid-action-tiles">
                        <?php if (is_module_enabled('ticketing') && \App\Core\Session::hasPermission('ticket.create')): ?>
                            <a href="/tickets/create-incident" class="action-tile">
                                <span class="action-tile-icon"><?= svg_icon('settings') ?></span>
                                <h3><?= _e('portal.dashboard.tile_incident_title') ?></h3>
                                <p><?= _e('portal.dashboard.tile_incident_desc') ?></p>
                            </a>

                            <a href="/tickets/create-request" class="action-tile">
                                <span class="action-tile-icon"><?= svg_icon('help-circle') ?></span>
                                <h3><?= _e('portal.dashboard.tile_request_title') ?></h3>
                                <p><?= _e('portal.dashboard.tile_request_desc') ?></p>
                            </a>
                        <?php elseif (is_module_enabled('irm')): ?>
                            <?php if (\App\Core\Session::hasPermission('irm.catalog.request')): ?>
                                <a href="/irm/request" class="action-tile">
                                    <span class="action-tile-icon"><?= svg_icon('shield') ?></span>
                                    <h3><?= _e('portal.dashboard.tile_irm_title') ?></h3>
                                    <p><?= _e('portal.dashboard.tile_irm_desc') ?></p>
                                </a>
                            <?php endif; ?>
                            <?php if (is_module_enabled(\App\Enums\SystemModule::SELF_SERVICE_ORDERS)): ?>
                                <a href="/orders" class="action-tile">
                                    <span class="action-tile-icon"><?= svg_icon('file-text') ?></span>
                                    <h3><?= _e('portal.dashboard.tile_orders_title') ?></h3>
                                    <p><?= _e('portal.dashboard.tile_orders_desc') ?></p>
                                </a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($showNavTiles): ?>
                <?php require __DIR__ . '/partials/navigation_tiles.php'; ?>
            <?php endif; ?>
        </div>
    </details>
<?php endif; ?>
