<?php
/**
 * @var int $activeUserCount
 * @var int $auditLogCount
 * @var array{total: int, open_incidents: int, open_requests: int, pending: int} $ticketStats
 * @var list<\App\Models\AuditLog> $recentAuditLogs
 * @var list<\App\Models\ServiceIncidentBroadcast> $activeBanners
 * @var array{active_entitlements: int, assigned_positions: int} $irmStats
 */
$user              = (array) \App\Core\Session::get('user', []);
$stats             = $ticketStats ?? ['total' => 0, 'open_incidents' => 0, 'open_requests' => 0, 'pending' => 0];
$activeBanners     = $activeBanners ?? [];
$irmStats          = $irmStats ?? ['active_entitlements' => 0, 'assigned_positions' => 0];
$involvementCounts = $involvementCounts ?? [
    'collaborations'      => 0,
    'open_collaborations' => 0,
    'pending_approvals'   => 0,
];
?>

<?php require dirname(__DIR__) . '/partials/broadcast_banner.php'; ?>

<?php 
$roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
$canUseDeflection = \App\Core\Session::hasPermission('deflection.use') || $roleSlug === 'requester';
?>
<?php if ($canUseDeflection && is_dashboard_widget_visible('smart_search')): ?>
<section class="card smart-search-card mb-lg">
    <div class="smart-search-inner">
        <h2 class="smart-search-title">
            <?= _e('portal.dashboard.smart_search_title') ?>
        </h2>
        <p class="smart-search-subtitle">
            <?= _e('portal.dashboard.smart_search_subtitle') ?>
        </p>

        <div class="smart-search-wrapper">
            <div class="smart-search-field-row">
                <span class="smart-search-icon-left"><?= svg_icon('search') ?></span>
                <input type="text" id="smart-search-input" class="form-control smart-search-input-hero" autocomplete="off"
                       placeholder="<?= _e('portal.dashboard.smart_search_ph') ?>">
                <span id="smart-search-spinner" class="smart-search-spinner-right"><?= svg_icon('spinner', ['class' => 'icon icon-spin']) ?></span>
            </div>

            <!-- Dropdown Container für Live-Vorschläge -->
            <div id="smart-search-dropdown" class="card smart-search-dropdown-card">
            </div>
        </div>
        
        <!-- Schnelleinstiegs-Kategorien -->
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

<?php if (is_dashboard_widget_visible('action_tiles')): ?>
<section class="portal-dispatcher mb-lg">
    <div class="portal-section-header">
        <h2><?= is_module_enabled('ticketing') ? _e('portal.dashboard.section_problem_type') : _e('portal.dashboard.section_actions_orders') ?></h2>
    </div>

    <div class="grid-action-tiles">
        <?php if (is_module_enabled('ticketing') && \App\Core\Session::hasPermission('ticket.create')): ?>
            <a href="/tickets/create-incident" class="action-tile">
                <span class="action-tile-icon">
                    <?= svg_icon('settings') ?>
                </span>
                <h3><?= _e('portal.dashboard.tile_incident_title') ?></h3>
                <p><?= _e('portal.dashboard.tile_incident_desc') ?></p>
            </a>

            <a href="/tickets/create-request" class="action-tile">
                <span class="action-tile-icon">
                    <?= svg_icon('help-circle') ?>
                </span>
                <h3><?= _e('portal.dashboard.tile_request_title') ?></h3>
                <p><?= _e('portal.dashboard.tile_request_desc') ?></p>
            </a>
        <?php elseif (is_module_enabled('irm')): ?>
            <a href="/irm/request" class="action-tile">
                <span class="action-tile-icon">
                    <?= svg_icon('shield') ?>
                </span>
                <h3><?= _e('portal.dashboard.tile_irm_title') ?></h3>
                <p><?= _e('portal.dashboard.tile_irm_desc') ?></p>
            </a>

            <?php if (is_module_enabled(\App\Enums\SystemModule::SELF_SERVICE_ORDERS)): ?>
            <a href="/orders" class="action-tile">
                <span class="action-tile-icon">
                    <?= svg_icon('file-text') ?>
                </span>
                <h3><?= _e('portal.dashboard.tile_orders_title') ?></h3>
                <p><?= _e('portal.dashboard.tile_orders_desc') ?></p>
            </a>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<?php if (is_dashboard_widget_visible('navigation_tiles')): ?>
    <?php require __DIR__ . '/partials/navigation_tiles.php'; ?>
<?php endif; ?>

<?php if (is_module_enabled('ticketing') && (($involvementCounts['open_collaborations'] ?? 0) > 0 || ($involvementCounts['pending_approvals'] ?? 0) > 0)): ?>
<section class="card dashboard-involvement-card mb-lg" id="dashboard-involvement-widget">
    <div class="dashboard-involvement-head">
        <div class="dashboard-involvement-title-wrap">
            <?= svg_icon('bell', ['class' => 'icon text-primary']) ?>
            <h2><?= _e('portal.dashboard.involvement_title') ?></h2>
        </div>
        <div class="dashboard-involvement-links">
            <?php if (($involvementCounts['pending_approvals'] ?? 0) > 0): ?>
                <a href="/tickets?involvement=pending_approvals" class="dashboard-involvement-pill is-approval">
                    <?= svg_icon('shield', ['class' => 'icon']) ?>
                    <span><?= _e('portal.dashboard.involvement_approvals_label') ?></span>
                    <span class="badge badge-warning"><?= e((int) $involvementCounts['pending_approvals']) ?></span>
                </a>
            <?php endif; ?>
            <?php if (($involvementCounts['open_collaborations'] ?? 0) > 0): ?>
                <a href="/tickets?involvement=collaborations" class="dashboard-involvement-pill is-collab">
                    <?= svg_icon('users', ['class' => 'icon']) ?>
                    <span><?= _e('portal.dashboard.involvement_collaborations_label') ?></span>
                    <span class="badge badge-info"><?= e((int) $involvementCounts['open_collaborations']) ?></span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<div class="grid-stats">
    <?php if (is_dashboard_widget_visible('ticket_stats')): ?>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_open_incidents') ?></div>
            <div class="stat-value"><?= e($stats['open_incidents']) ?></div>
            <div class="stat-meta"><a href="/tickets?type=incident&amp;status=open&amp;activity=&amp;q="><?= _e('portal.dashboard.stat_show_incidents') ?> &rarr;</a></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_open_requests') ?></div>
            <div class="stat-value"><?= e($stats['open_requests']) ?></div>
            <div class="stat-meta"><a href="/tickets?type=service_request&amp;status=open&amp;activity=&amp;q="><?= _e('portal.dashboard.stat_show_requests') ?> &rarr;</a></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_sla_paused') ?></div>
            <div class="stat-value"><?= e($stats['pending']) ?></div>
            <div class="stat-meta"><?= _e('portal.dashboard.stat_waiting_feedback') ?></div>
        </div>
    <?php endif; ?>

    <?php if (is_dashboard_widget_visible('irm_stats')): ?>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_active_rights') ?></div>
            <div class="stat-value"><?= e((string)($irmStats['active_entitlements'] ?? 0)) ?></div>
            <div class="stat-meta"><a href="/irm/my-access"><?= _e('portal.dashboard.stat_my_rights') ?> &rarr;</a></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_assigned_pos') ?></div>
            <div class="stat-value"><?= e((string)($irmStats['assigned_positions'] ?? 0)) ?></div>
            <div class="stat-meta"><a href="/irm/positions"><?= _e('portal.dashboard.stat_show_positions') ?> &rarr;</a></div>
        </div>
    <?php endif; ?>

    <?php if (is_dashboard_widget_visible('audit_logs')): ?>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_audit_entries') ?></div>
            <div class="stat-value"><?= e($auditLogCount) ?></div>
            <div class="stat-meta"><?= _e('portal.dashboard.stat_active_users', ['count' => $activeUserCount]) ?></div>
        </div>
    <?php endif; ?>

    <?php if (!empty($vulnStats) && is_module_enabled(\App\Enums\SystemModule::VULNERABILITY_MANAGEMENT)): ?>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_vuln_open') ?></div>
            <div class="stat-value"><?= e((string) ($vulnStats['open_total'] ?? 0)) ?></div>
            <div class="stat-meta">
                <?= _e('portal.dashboard.stat_vuln_meta', [
                    'critical' => (int) ($vulnStats['critical_open'] ?? 0),
                    'kev'      => (int) ($vulnStats['kev_open'] ?? 0),
                    'breached' => (int) ($vulnStats['sla_breached'] ?? 0),
                ]) ?>
                · <a href="/vulnerabilities"><?= _e('portal.dashboard.stat_vuln_cockpit') ?> &rarr;</a>
            </div>
        </div>

        <div class="card stat-card">
            <div class="stat-label"><?= _e('portal.dashboard.stat_vuln_triage') ?></div>
            <div class="stat-value"><?= e((string) ($vulnStats['pending_triage'] ?? 0)) ?></div>
            <div class="stat-meta"><a href="/vulnerabilities/triage"><?= _e('portal.dashboard.stat_vuln_open_triage') ?> &rarr;</a></div>
        </div>
    <?php endif; ?>
</div>

<?php if ($recentAuditLogs !== [] && is_dashboard_widget_visible('audit_logs')): ?>
<section class="card mt-lg">
    <div class="card-header flex-between">
        <h2><?= _e('portal.dashboard.recent_audit_title') ?></h2>
        <a href="/audit" class="btn btn-outline btn-sm"><?= _e('portal.dashboard.show_all') ?> &rarr;</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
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
                        <td><span class="badge badge-neutral"><?= e($log->entityType) ?> #<?= e($log->entityId) ?></span></td>
                        <td><code><?= e($log->action) ?></code></td>
                        <td class="text-mono">
                            <?php if (\App\Core\Session::hasPermission('audit.view_ip')): ?>
                                <?= e($log->ipAddress ?? '–') ?>
                            <?php else: ?>
                                <span class="text-muted small"><em><?= _e('portal.dashboard.ip_hidden') ?></em></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
