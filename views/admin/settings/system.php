<?php
declare(strict_types=1);

/**
 * Systemeinstellungen: Systembetrieb & Technik (F-099).
 *
 * @var \App\DTOs\SslSettingsDto $sslSettings
 * @var array<string, mixed>|null $systemHealth
 * @var array<string, mixed>|null $maintenanceStatus
 * @var array<string, mixed>|null $dbInfo
 * @var object|null $dbHardening
 * @var \App\Enums\DeploymentEnvironment|null $detectedDbEnvironment
 * @var list<\App\Enums\DeploymentEnvironment>|null $dbEnvironments
 * @var string $activeTab
 * @var bool|null $canSystemSettings
 * @var bool|null $canViewLogs
 * @var bool|null $canRotateLogs
 * @var list<\App\DTOs\LogFileInfoDto>|null $logFiles
 * @var array<string, mixed>|null $logSummary
 * @var \App\DTOs\LogDirectoryDiagnosticDto|null $logDiagnostic
 * @var string|null $logInitialFile
 * @var string|null $logInitialQuery
 * @var string|null $logInitialSeverity
 */
$canSystemSettings = (bool) ($canSystemSettings ?? true);
$canViewLogs = (bool) ($canViewLogs ?? false);
$canRotateLogs = (bool) ($canRotateLogs ?? false);
$cert   = $sslSettings->certificateDetails;
$health = $systemHealth ?? [];

$maint = $maintenanceStatus ?? [
    'maintenance_active'    => false,
    'is_quiet'              => true,
    'ready_for_maintenance' => false,
    'state'                 => 'inactive',
    'state_label'           => __('admin_settings.maintenance.fallback_state_label'),
    'blockers_count'        => 0,
    'blockers'              => [],
    'workers'               => ['active_count' => 0, 'total_count' => 8, 'items' => []],
    'queues'                => ['in_progress_count' => 0, 'stale_in_progress_count' => 0, 'items' => []],
    'cli_processes'         => ['active_count' => 0, 'items' => []],
    'database'              => ['active_count' => 0, 'open_transactions' => 0, 'active_queries' => 0, 'items' => []],
    'ticket_locks'          => ['active_count' => 0, 'items' => []],
    'checked_at'            => format_datetime(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), true),
];

$csrfToken = e(\App\Core\Session::getCsrfToken());
?>
<div class="card mb-lg" id="admin-settings-root" data-admin-settings>
    <div class="adm-set-tabs" role="tablist">
        <?php if ($canSystemSettings): ?>
        <button type="button" class="tab-btn <?= $activeTab === 'system' ? 'active' : '' ?>" data-tab="tab-system">
            <?= svg_icon('server') ?> <?= _e('admin_settings.settings.tabs.system') ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'maintenance' ? 'active' : '' ?>" data-tab="tab-maintenance">
            <?= svg_icon('hourglass') ?> <?= _e('admin_settings.settings.tabs.maintenance') ?>
            <span id="tab-maint-badge" class="badge badge-warning <?= !empty($maint['maintenance_active']) ? '' : 'is-hidden' ?>"><?= _e('admin_settings.settings.tabs.maintenance_active_badge') ?></span>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'ssl' ? 'active' : '' ?>" data-tab="tab-ssl">
            <?= svg_icon('shield') ?> <?= _e('admin_settings.settings.tabs.ssl') ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'database' ? 'active' : '' ?>" data-tab="tab-database">
            <?= svg_icon('database') ?> <?= _e('admin_settings.settings.tabs.database') ?>
        </button>
        <?php endif; ?>
        <?php if ($canViewLogs): ?>
        <button type="button" class="tab-btn <?= $activeTab === 'logs' ? 'active' : '' ?>" data-tab="tab-logs">
            <?= svg_icon('terminal') ?> <?= _e('admin_settings.settings.tabs.logs') ?>
        </button>
        <?php endif; ?>
    </div>

    <?php if ($canSystemSettings): ?>
    <!-- TAB 1: KOMPONENTEN & LIFECYCLE-MONITORING                               -->
    <!-- ======================================================================= -->
    <div id="tab-system" class="tab-content adm-set-panel <?= $activeTab === 'system' ? 'active' : '' ?>">
        <?php
        $overallStatus = (string) ($health['overall_status'] ?? 'ok');
        $bannerMod = match ($overallStatus) {
            'danger'  => 'is-danger',
            'warning' => 'is-warning',
            default   => 'is-ok',
        };
        $bannerIcon = match ($overallStatus) {
            'danger'  => 'critical',
            'warning' => 'warning',
            default   => 'check-circle',
        };
        ?>
        <div class="adm-set-status-banner <?= e($bannerMod) ?>">
            <div class="adm-set-status-banner-left">
                <?= svg_icon($bannerIcon) ?>
                <div class="adm-set-status-headline"><?= e((string) ($health['overall_label'] ?? __('admin_settings.system.diagnosis_fallback'))) ?></div>
            </div>
            <div class="adm-set-status-time text-mono">
                <?= _e('admin_settings.system.app_version_value', ['version' => (string) ($health['app_version'] ?? \App\Core\AppVersion::current())]) ?>
                &middot;
                <?= _e('admin_settings.system.checked_at', ['time' => (string) ($health['checked_at'] ?? '–')]) ?>
            </div>
        </div>

        <?php $healthActionItems = is_array($health['action_items'] ?? null) ? $health['action_items'] : []; ?>
        <?php if ($healthActionItems !== []): ?>
            <div class="card bg-subtle mb-lg" id="system-health-remediation-card">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title"><?= svg_icon($overallStatus === 'danger' ? 'critical' : 'warning') ?> <?= _e('admin_settings.system.remediation_heading') ?></h3>
                    <span class="badge <?= $overallStatus === 'danger' ? 'badge-danger' : 'badge-warning' ?>">
                        <?= _e('admin_settings.system.action_count_badge', ['count' => count($healthActionItems)]) ?>
                    </span>
                </div>
                <div class="card-body">
                    <div class="adm-set-action-list">
                        <?php foreach ($healthActionItems as $item): ?>
                            <?php $isDangerItem = ($item['severity'] ?? 'warning') === 'danger'; ?>
                            <div class="adm-set-action-item <?= $isDangerItem ? 'is-danger' : 'is-warning' ?>">
                                <div class="adm-set-action-head">
                                    <div class="adm-set-action-title-wrap">
                                        <span class="badge <?= $isDangerItem ? 'badge-danger' : 'badge-warning' ?>">
                                            <?= $isDangerItem ? _e('admin_settings.system.severity_critical') : _e('admin_settings.system.severity_notice') ?>
                                        </span>
                                        <span class="badge badge-neutral"><?= e((string) ($item['category'] ?? __('admin_settings.system.category_default'))) ?></span>
                                        <strong class="adm-set-action-title"><?= e((string) ($item['title'] ?? '')) ?></strong>
                                    </div>
                                </div>
                                <?php if (!empty($item['summary'])): ?>
                                    <div class="adm-set-action-summary"><?= e((string) $item['summary']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($item['steps']) && is_array($item['steps'])): ?>
                                    <div class="adm-set-action-steps">
                                        <?php foreach ($item['steps'] as $step): ?>
                                            <div class="adm-set-action-step">
                                                <div class="adm-set-action-step-label"><?= e((string) ($step['label'] ?? '')) ?></div>
                                                <?php if (!empty($step['command'])): ?>
                                                    <div class="adm-set-env-cmd-row">
                                                        <pre class="adm-set-env-cmd-code"><code><?= e((string) $step['command']) ?></code></pre>
                                                        <button type="button" class="btn btn-outline btn-sm" data-copy-text="<?= e((string) $step['command']) ?>">
                                                            <?= svg_icon('copy') ?> <?= _e('admin_settings.common.copy') ?>
                                                        </button>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if (!empty($step['action_url']) && $canViewLogs): ?>
                                                    <div class="mt-xs">
                                                        <a href="<?= safe_href((string) $step['action_url']) ?>" class="btn btn-outline btn-sm">
                                                            <?= svg_icon('terminal') ?> <?= e((string) ($step['action_label'] ?? __('admin_settings.logs.open_logs_btn'))) ?>
                                                        </a>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if (!empty($step['note'])): ?>
                                                    <div class="adm-set-action-step-note"><?= e((string) $step['note']) ?></div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php
        $updates             = is_array($health['updates'] ?? null) ? $health['updates'] : [];
        $updateComponents    = is_array($updates['components'] ?? null) ? $updates['components'] : [];
        $updateCommands      = is_array($updates['recommended_commands'] ?? null) ? $updates['recommended_commands'] : [];
        $updateIsDocker      = !empty($updates['is_docker']);
        $updateOverallStatus = (string) ($updates['overall_status'] ?? 'info');
        $updateOverallBadge  = match ($updateOverallStatus) {
            'ok'      => 'badge-success',
            'warning' => 'badge-warning',
            default   => 'badge-neutral',
        };
        $updateOnlineAllowed = !empty($updates['online_check_allowed']) && empty($isDemoMode);
        $updateBtnDisabledTitle = !empty($isDemoMode)
            ? __('admin_settings.system.update_check_btn_demo_title')
            : __('admin_settings.system.update_check_btn_revisor_title');
        ?>
        <div class="card bg-subtle mb-lg"
             id="system-update-check-card"
             data-system-update-check
             data-update-check-url="/api/admin/system/update-check"
             data-table-fullscreen-card="true"
             data-fs-key="admin_system_updates"
             data-fs-title="<?= _e('admin_settings.system.update_heading') ?>">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('refresh-cw') ?> <?= _e('admin_settings.system.update_heading') ?></h3>
                <div class="adm-set-update-header-actions">
                    <span class="badge <?= $updateIsDocker ? 'badge-info' : 'badge-neutral' ?>" id="system-update-runtime-badge">
                        <?= $updateIsDocker ? _e('admin_settings.system.update_runtime_docker') : _e('admin_settings.system.update_runtime_baremetal') ?>
                    </span>
                    <span class="badge <?= e($updateOverallBadge) ?>" id="system-update-overall-badge">
                        <?= e((string) ($updates['overall_label'] ?? __('admin_settings.system.update_overall_unchecked'))) ?>
                    </span>
                    <button type="button"
                            id="btn-system-update-check"
                            class="btn btn-primary btn-sm"
                            <?= $updateOnlineAllowed ? '' : 'disabled title="' . e($updateBtnDisabledTitle) . '"' ?>>
                        <?= svg_icon('refresh-cw') ?> <?= _e('admin_settings.system.update_check_btn') ?>
                    </button>
                </div>
            </div>

            <div class="card-body p-none">
                <div class="table-responsive">
                    <table class="table table-hover mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('admin_settings.system.update_col_component') ?></th>
                                <th><?= _e('admin_settings.system.update_col_active') ?></th>
                                <th><?= _e('admin_settings.system.update_col_upstream') ?></th>
                                <th class="text-right"><?= _e('admin_settings.system.update_col_status') ?></th>
                            </tr>
                        </thead>
                        <tbody id="system-update-table-body">
                            <?php foreach ($updateComponents as $comp): ?>
                                <?php
                                $compBadge = (string) ($comp['badge_class'] ?? 'badge-neutral');
                                $compAllowedBadges = ['badge-success', 'badge-warning', 'badge-info', 'badge-danger', 'badge-neutral'];
                                if (!in_array($compBadge, $compAllowedBadges, true)) {
                                    $compBadge = 'badge-neutral';
                                }
                                $compReleaseUrl = is_string($comp['release_url'] ?? null) && $comp['release_url'] !== ''
                                    ? $comp['release_url']
                                    : null;
                                ?>
                                <tr>
                                    <td>
                                        <div class="text-bold">
                                            <?= e((string) ($comp['label'] ?? '')) ?>
                                            <?php if (!empty($comp['is_optional_dev'])): ?>
                                                <span class="badge badge-neutral"><?= _e('admin_settings.system.update_optional_dev_badge') ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($comp['source_label'])): ?>
                                            <div class="adm-set-update-subline"><?= e((string) $comp['source_label']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($comp['note'])): ?>
                                            <div class="adm-set-update-note"><?= e((string) $comp['note']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-mono">
                                        <?php if (!empty($comp['running_version'])): ?>
                                            <div class="text-bold"><?= e((string) $comp['running_version']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($comp['pinned_image'])): ?>
                                            <div class="adm-set-update-subline"><?= _e('admin_settings.system.update_pin_label', ['image' => (string) $comp['pinned_image']]) ?></div>
                                        <?php elseif (empty($comp['running_version'])): ?>
                                            <span class="text-muted">–</span>
                                        <?php endif; ?>
                                        <?php if (!empty($comp['short_pinned_digest'])): ?>
                                            <div class="adm-set-update-subline" title="<?= e((string) ($comp['pinned_digest'] ?? '')) ?>"><?= e((string) $comp['short_pinned_digest']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-mono">
                                        <?php if (!empty($comp['latest_version']) || !empty($comp['latest_tag'])): ?>
                                            <div class="text-bold"><?= e((string) ($comp['latest_tag'] ?: $comp['latest_version'])) ?></div>
                                            <?php if (!empty($comp['short_latest_digest'])): ?>
                                                <div class="adm-set-update-subline" title="<?= e((string) ($comp['latest_digest'] ?? '')) ?>">
                                                    <?= e((string) $comp['short_latest_digest']) ?>
                                                    <?php if (!empty($comp['digest_drift'])): ?>
                                                        &middot; <span class="text-warning text-bold"><?= _e('admin_settings.system.update_digest_changed') ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($comp['published_at_display'])): ?>
                                                <div class="adm-set-update-subline"><?= _e('admin_settings.system.update_published_at', ['date' => (string) $comp['published_at_display']]) ?></div>
                                            <?php endif; ?>
                                            <?php if ($compReleaseUrl !== null): ?>
                                                <div class="adm-set-update-subline">
                                                    <a href="<?= safe_href($compReleaseUrl) ?>" target="_blank" rel="noopener noreferrer" class="adm-set-update-link">
                                                        <?= svg_icon('external-link') ?> <?= _e('admin_settings.system.update_release_link') ?>
                                                    </a>
                                                </div>
                                            <?php endif; ?>
                                        <?php elseif (($comp['status'] ?? '') === 'unchecked'): ?>
                                            <span class="text-muted"><?= _e('admin_settings.system.update_not_checked_yet') ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">–</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-right">
                                        <span class="badge <?= e($compBadge) ?>"><?= e((string) ($comp['status_label'] ?? '')) ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div id="system-update-commands-box" class="adm-set-update-commands <?= $updateCommands === [] ? 'is-hidden' : '' ?>">
                    <div class="adm-set-update-commands-title"><?= _e('admin_settings.system.update_commands_heading') ?></div>
                    <div class="adm-set-update-subline mb-sm"><?= _e('admin_settings.system.update_commands_hint') ?></div>
                    <div class="adm-set-action-steps" id="system-update-commands-list">
                        <?php foreach ($updateCommands as $cmdItem): ?>
                            <div class="adm-set-action-step">
                                <div class="adm-set-action-step-label"><?= e((string) ($cmdItem['label'] ?? '')) ?></div>
                                <div class="adm-set-env-cmd-row">
                                    <pre class="adm-set-env-cmd-code"><code><?= e((string) ($cmdItem['command'] ?? '')) ?></code></pre>
                                    <button type="button" class="btn btn-outline btn-sm" data-copy-text="<?= e((string) ($cmdItem['command'] ?? '')) ?>">
                                        <?= svg_icon('copy') ?> <?= _e('admin_settings.common.copy') ?>
                                    </button>
                                </div>
                                <?php if (!empty($cmdItem['note'])): ?>
                                    <div class="adm-set-action-step-note"><?= e((string) $cmdItem['note']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="adm-set-update-footer">
                    <span id="system-update-footer-meta">
                        <?php if (!empty($updates['online_checked_at_display'])): ?>
                            <?= _e('admin_settings.system.update_footer_checked_at', ['time' => (string) $updates['online_checked_at_display']]) ?>
                            <?php if (!empty($updates['from_cache'])): ?>
                                <?= _e('admin_settings.system.update_footer_cached_suffix') ?>
                            <?php endif; ?>
                        <?php else: ?>
                            <?= _e('admin_settings.system.update_footer_never_checked') ?>
                        <?php endif; ?>
                    </span>
                    <?php if (!empty($updates['corporate_proxy_configured'])): ?>
                        <span class="badge badge-neutral"><?= _e('admin_settings.system.update_footer_proxy_active') ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <?php
            $tableFooterTotal = count($updateComponents);
            $tableFooterKey = 'admin_system_updates';
            require __DIR__ . '/../../partials/table_footer.php';
            ?>
        </div>

        <?php $php = is_array($health['php'] ?? null) ? $health['php'] : []; ?>
        <div class="card bg-subtle mb-lg">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('server') ?> <?= _e('admin_settings.system.php_heading') ?></h3>
                <div>
                    <?php if (($php['status'] ?? '') === 'ok'): ?>
                        <span class="badge badge-success"><?= e((string) ($php['status_label'] ?? __('admin_settings.system.php_status_ok'))) ?></span>
                    <?php elseif (($php['status'] ?? '') === 'warning'): ?>
                        <span class="badge badge-warning"><?= e((string) ($php['status_label'] ?? __('admin_settings.system.php_status_warning'))) ?></span>
                    <?php else: ?>
                        <span class="badge badge-danger"><?= e((string) ($php['status_label'] ?? __('admin_settings.system.php_status_eol'))) ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-body">
                <div class="adm-set-meta-grid">
                    <div>
                        <div class="adm-set-meta-label"><?= _e('admin_settings.system.php_version_label') ?></div>
                        <div class="adm-set-meta-value-lg text-mono"><?= _e('admin_settings.system.php_version_value', ['version' => (string) ($php['version'] ?? PHP_VERSION)]) ?></div>
                        <small class="text-muted"><?= _e('admin_settings.system.php_branch', ['branch' => (string) ($php['branch'] ?? '–')]) ?></small>
                    </div>

                    <div>
                        <div class="adm-set-meta-label"><?= _e('admin_settings.system.php_sapi_webserver') ?></div>
                        <div class="adm-set-meta-value"><?= e((string) ($health['webserver'] ?? '–')) ?></div>
                        <small class="text-muted"><?= _e('admin_settings.system.php_sapi_label', ['sapi' => (string) ($php['sapi'] ?? PHP_SAPI)]) ?></small>
                    </div>

                    <div>
                        <div class="adm-set-meta-label"><?= _e('admin_settings.system.php_support_period') ?></div>
                        <div>
                            <?= _e('admin_settings.system.php_active_support') ?> <strong><?= e((string) ($php['active_support_until'] ?? '–')) ?></strong><br>
                            <?= _e('admin_settings.system.php_security_fixes') ?> <strong><?= e((string) ($php['security_support_until'] ?? '–')) ?></strong>
                        </div>
                    </div>

                    <div>
                        <div class="adm-set-meta-label"><?= _e('admin_settings.system.php_limits_timezone') ?></div>
                        <div>
                            <?= _e('admin_settings.system.php_memory') ?> <strong><?= e((string) ($php['memory_limit'] ?? '–')) ?></strong> | <?= _e('admin_settings.system.php_max_time') ?> <strong><?= e((string) ($php['max_execution_time'] ?? '–')) ?></strong><br>
                            <?= _e('admin_settings.system.php_timezone') ?> <strong><?= e((string) ($php['timezone'] ?? 'UTC')) ?></strong>
                        </div>
                    </div>
                </div>

                <?php if (!empty($php['recommendation'])): ?>
                    <div class="alert alert-warning mt-lg mb-none">
                        <strong><?= _e('admin_settings.system.recommendation_prefix') ?></strong> <?= e((string) $php['recommendation']) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php
        $storage                = is_array($health['storage'] ?? null) ? $health['storage'] : [];
        $diskPercent            = min(100, max(0, (int) ($storage['disk_used_percent'] ?? 0)));
        $unwritableStoragePaths = is_array($storage['unwritable_paths'] ?? null) ? $storage['unwritable_paths'] : [];
        $protectedPaths         = is_array($storage['protected_paths'] ?? null) ? $storage['protected_paths'] : [];
        $writableProtectedPaths = is_array($storage['writable_protected_paths'] ?? null) ? $storage['writable_protected_paths'] : [];
        $hardeningStatus        = (string) ($storage['hardening_status'] ?? 'ok');
        $hardeningHiddenInDemo  = !empty($storage['hardening_hidden_in_demo']);
        $isDevEnv               = !empty($storage['is_dev_environment']);
        $isWindowsOs            = !empty($storage['is_windows']);
        ?>
        <div class="card bg-subtle mb-lg" id="system-health-filesystem-card">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('folder') ?> <?= _e('admin_settings.system.storage_heading') ?></h3>
                <span class="adm-set-header-stat text-muted">
                    <?= _e('admin_settings.system.storage_free_prefix') ?> <strong><?= e((string) ($storage['disk_free_human'] ?? '–')) ?></strong> / <?= e((string) ($storage['disk_total_human'] ?? '–')) ?> <?= _e('admin_settings.system.storage_used_pct', ['percent' => $diskPercent]) ?>
                </span>
            </div>

            <div class="card-body">
                <div class="adm-set-progress" role="progressbar" aria-valuenow="<?= (int) $diskPercent ?>" aria-valuemin="0" aria-valuemax="100">
                    <div class="adm-set-progress-bar <?= $diskPercent > 85 ? 'is-danger' : '' ?>" data-progress-width="<?= (int) $diskPercent ?>"></div>
                </div>

                <div class="grid-two-col">
                    <div class="adm-set-fs-panel table-fs-subpanel" id="system-health-storage-writable-panel" data-table-fullscreen-card="true" data-fs-key="admin_system_storage_writable" data-fs-title="<?= _e('admin_settings.system.storage_writable_section') ?>">
                        <div class="adm-set-fs-panel-head">
                            <h4 class="adm-set-fs-panel-title"><?= svg_icon('folder') ?> <?= _e('admin_settings.system.storage_writable_section') ?></h4>
                            <div class="adm-set-fs-panel-meta">
                                <span class="adm-set-fs-target"><?= _e('admin_settings.system.storage_target_writable') ?></span>
                                <?php if ($unwritableStoragePaths === []): ?>
                                    <span class="badge badge-success"><?= _e('admin_settings.system.storage_writable') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-danger"><?= _e('admin_settings.system.storage_missing_count_badge', ['count' => count($unwritableStoragePaths)]) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover mb-none">
                                <thead>
                                    <tr>
                                        <th><?= _e('admin_settings.system.storage_col_path') ?></th>
                                        <th><?= _e('admin_settings.system.storage_col_exists') ?></th>
                                        <th class="text-right"><?= _e('admin_settings.system.storage_col_status') ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($storage['paths'] ?? [] as $p): ?>
                                        <?php
                                        $pExists = !empty($p['exists']);
                                        $pState  = (string) ($p['state'] ?? (!empty($p['writable']) ? 'writable' : 'unwritable'));
                                        ?>
                                        <tr>
                                            <td class="text-mono"><?= e((string) $p['name']) ?>/</td>
                                            <td>
                                                <?php if ($pExists): ?>
                                                    <span class="text-success"><?= _e('admin_settings.common.yes') ?></span>
                                                <?php elseif ($pState === 'on_demand'): ?>
                                                    <span class="text-muted"><?= _e('admin_settings.common.no') ?></span>
                                                <?php else: ?>
                                                    <span class="text-danger"><?= _e('admin_settings.common.no') ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-right">
                                                <?php if ($pState === 'writable'): ?>
                                                    <span class="badge badge-success"><?= _e('admin_settings.system.storage_writable') ?></span>
                                                <?php elseif ($pState === 'on_demand'): ?>
                                                    <span class="badge badge-neutral"><?= _e('admin_settings.system.storage_on_demand') ?></span>
                                                <?php elseif ($pExists): ?>
                                                    <span class="badge badge-danger"><?= _e('admin_settings.system.storage_readonly_existing') ?></span>
                                                <?php else: ?>
                                                    <span class="badge badge-danger"><?= _e('admin_settings.system.storage_readonly') ?></span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php
                        $tableFooterTotal = count($storage['paths'] ?? []);
                        $tableFooterKey = 'admin_system_storage_writable';
                        require __DIR__ . '/../../partials/table_footer.php';
                        ?>
                    </div>

                    <div class="adm-set-fs-panel table-fs-subpanel" id="system-health-filesystem-hardening-panel" data-table-fullscreen-card="true" data-fs-key="admin_system_storage_hardening" data-fs-title="<?= _e('admin_settings.system.storage_hardening_section') ?>">
                        <div class="adm-set-fs-panel-head">
                            <h4 class="adm-set-fs-panel-title"><?= svg_icon('lock') ?> <?= _e('admin_settings.system.storage_hardening_section') ?></h4>
                            <div class="adm-set-fs-panel-meta">
                                <span class="adm-set-fs-target"><?= _e('admin_settings.system.storage_target_readonly') ?></span>
                                <?php if ($hardeningHiddenInDemo): ?>
                                    <span class="badge badge-neutral"><?= _e('admin_settings.system.storage_hardening_badge_demo') ?></span>
                                <?php elseif ($hardeningStatus === 'warning'): ?>
                                    <span class="badge badge-warning"><?= _e('admin_settings.system.storage_hardening_badge_risk', ['count' => count($writableProtectedPaths)]) ?></span>
                                <?php elseif ($writableProtectedPaths !== [] && $isDevEnv): ?>
                                    <span class="badge badge-neutral"><?= _e('admin_settings.system.storage_hardening_badge_dev') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-success"><?= _e('admin_settings.system.storage_hardening_badge_ok') ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ($hardeningHiddenInDemo): ?>
                            <div class="adm-set-fs-demo-box">
                                <?= _e('admin_settings.system.storage_hardening_demo_notice') ?>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-none">
                                    <thead>
                                        <tr>
                                            <th><?= _e('admin_settings.system.storage_hardening_col_path') ?></th>
                                            <th class="text-right"><?= _e('admin_settings.system.storage_col_status') ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($protectedPaths as $pp): ?>
                                            <?php
                                            $ppName  = (string) ($pp['name'] ?? '');
                                            $ppType  = (string) ($pp['type'] ?? 'dir');
                                            $ppState = (string) ($pp['state'] ?? 'readonly');
                                            $ppDisplay = $ppName === '.'
                                                ? './'
                                                : ($ppType === 'dir' ? $ppName . '/' : $ppName);
                                            ?>
                                            <tr>
                                                <td class="text-mono"><?= e($ppDisplay) ?></td>
                                                <td class="text-right">
                                                    <?php if ($ppState === 'readonly'): ?>
                                                        <span class="badge badge-success"><?= _e('admin_settings.system.storage_hardening_state_readonly') ?></span>
                                                    <?php elseif ($ppState === 'restricted_protected'): ?>
                                                        <span class="badge badge-success"><?= _e('admin_settings.system.storage_hardening_state_restricted') ?></span>
                                                    <?php elseif ($ppState === 'absent_protected'): ?>
                                                        <span class="badge badge-success"><?= _e('admin_settings.system.storage_hardening_state_absent') ?></span>
                                                    <?php elseif ($ppState === 'writable_risk'): ?>
                                                        <span class="badge badge-warning"><?= _e('admin_settings.system.storage_hardening_state_writable_risk') ?></span>
                                                    <?php else: ?>
                                                        <span class="badge badge-neutral"><?= _e('admin_settings.system.storage_hardening_state_writable_dev') ?></span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php
                            $tableFooterTotal = count($protectedPaths);
                            $tableFooterKey = 'admin_system_storage_hardening';
                            require __DIR__ . '/../../partials/table_footer.php';
                            ?>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($unwritableStoragePaths !== []): ?>
                    <div class="alert alert-danger mt-md mb-none">
                        <strong><?= _e('admin_settings.system.storage_unwritable_prefix') ?></strong> <?= _e('admin_settings.system.storage_unwritable_before') ?> <code>storage/</code> <?= _e('admin_settings.system.storage_unwritable_middle') ?> <code>chown</code> / <code>chmod</code> <?= _e('admin_settings.system.storage_unwritable_or') ?> <code>icacls</code>).
                    </div>
                <?php endif; ?>

                <?php if ($hardeningStatus === 'warning' && $writableProtectedPaths !== []): ?>
                    <div class="alert alert-warning mt-md mb-none">
                        <strong><?= _e('admin_settings.system.storage_hardening_warning_prefix') ?></strong> <?= _e('admin_settings.system.storage_hardening_warning_body') ?>
                    </div>
                <?php endif; ?>

                <?php if (!$hardeningHiddenInDemo && $isDevEnv && $writableProtectedPaths !== []): ?>
                    <p class="adm-set-fs-footnote"><?= _e('admin_settings.system.storage_hardening_dev_note') ?></p>
                <?php endif; ?>

                <?php if (!$hardeningHiddenInDemo && $isWindowsOs): ?>
                    <p class="adm-set-fs-footnote"><?= _e('admin_settings.system.storage_hardening_windows_note') ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="card bg-subtle mb-lg" data-table-fullscreen-card="true" data-fs-key="admin_system_extensions">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('package') ?> <?= _e('admin_settings.system.extensions_heading') ?></h3>
                <?php if ($health['extensions']['all_required_loaded'] ?? false): ?>
                    <span class="badge badge-success"><?= _e('admin_settings.system.extensions_complete') ?></span>
                <?php else: ?>
                    <span class="badge badge-danger"><?= _e('admin_settings.system.extensions_missing') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body p-none">
                <div class="table-responsive">
                    <table class="table table-hover mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('admin_settings.system.extensions_col_module') ?></th>
                                <th><?= _e('admin_settings.system.extensions_col_purpose') ?></th>
                                <th class="text-right"><?= _e('admin_settings.common.status') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($health['extensions']['items'] ?? [] as $ext): ?>
                                <tr>
                                    <td class="text-mono text-bold"><?= e((string) $ext['name']) ?></td>
                                    <td class="text-muted"><?= e((string) $ext['purpose']) ?></td>
                                    <td class="text-right">
                                        <?php if (!empty($ext['loaded'])): ?>
                                            <span class="badge badge-success"><?= _e('admin_settings.common.active') ?></span>
                                        <?php elseif (!empty($ext['required'])): ?>
                                            <span class="badge badge-danger"><?= _e('admin_settings.system.extensions_missing_badge') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-neutral"><?= _e('admin_settings.common.optional') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php
            $tableFooterTotal = count($health['extensions']['items'] ?? []);
            $tableFooterKey = 'admin_system_extensions';
            require __DIR__ . '/../../partials/table_footer.php';
            ?>
        </div>

        <?php $db = is_array($health['database'] ?? null) ? $health['database'] : []; ?>
        <div class="card bg-subtle mb-lg">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('database') ?> <?= _e('admin_settings.system.db_heading') ?></h3>
                <div class="action-group">
                    <button type="button" class="btn btn-outline btn-sm" data-switch-tab="tab-database">
                        <?= svg_icon('database') ?> <?= _e('admin_settings.system.db_wizard_btn') ?>
                    </button>
                    <?php if (($db['status'] ?? '') === 'ok'): ?>
                        <span class="badge badge-success"><?= e((string) ($db['status_label'] ?? __('admin_settings.system.db_status_connected'))) ?></span>
                    <?php elseif (($db['status'] ?? '') === 'warning'): ?>
                        <span class="badge badge-warning"><?= e((string) ($db['status_label'] ?? __('admin_settings.system.db_status_warning'))) ?></span>
                    <?php else: ?>
                        <span class="badge badge-danger"><?= e((string) ($db['status_label'] ?? __('admin_settings.system.db_status_disconnected'))) ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-body">
                <?php if ($db['connected'] ?? false): ?>
                    <div class="adm-set-meta-grid">
                        <div>
                            <div class="adm-set-meta-label"><?= _e('admin_settings.system.db_engine_version') ?></div>
                            <div class="adm-set-meta-value-lg text-mono"><?= e((string) ($db['raw_version'] ?? '–')) ?></div>
                            <small class="text-muted"><?= !empty($db['is_mariadb']) ? _e('admin_settings.system.db_mariadb_compat') : _e('admin_settings.system.db_oracle_mysql') ?></small>
                        </div>

                        <div>
                            <div class="adm-set-meta-label"><?= _e('admin_settings.system.db_schema_migrations') ?></div>
                            <div class="adm-set-meta-value-lg">
                                <?= _e('admin_settings.system.db_migrations_active', ['executed' => (int) ($db['executed_migrations'] ?? 0), 'total' => (int) ($db['total_migrations'] ?? 0)]) ?>
                            </div>
                            <?php if ((int) ($db['pending_migrations'] ?? 0) > 0): ?>
                                <small class="text-warning text-bold"><?= _e('admin_settings.system.db_migrations_pending', ['count' => (int) $db['pending_migrations']]) ?></small>
                            <?php else: ?>
                                <small class="text-success text-bold"><?= _e('admin_settings.system.db_migrations_up_to_date') ?></small>
                            <?php endif; ?>
                        </div>

                        <div>
                            <div class="adm-set-meta-label"><?= _e('admin_settings.system.db_charset_collation') ?></div>
                            <div class="adm-set-meta-value text-mono"><?= e((string) ($db['charset'] ?? 'utf8mb4')) ?></div>
                            <small class="text-muted"><?= e((string) ($db['collation'] ?? 'utf8mb4_unicode_ci')) ?></small>
                        </div>
                    </div>

                    <?php if (!empty($db['recommendation'])): ?>
                        <div class="alert alert-warning mt-lg mb-none">
                            <strong><?= _e('admin_settings.system.recommendation_prefix') ?></strong> <?= e((string) $db['recommendation']) ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="alert alert-danger mb-none">
                        <strong><?= _e('admin_settings.system.db_connection_failed_prefix') ?></strong> <?= e((string) ($db['error'] ?? __('admin_settings.system.db_connection_failed_fallback'))) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php $opcache = is_array($health['opcache'] ?? null) ? $health['opcache'] : []; ?>
        <div class="card bg-subtle mb-lg">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('refresh') ?> <?= _e('admin_settings.system.opcache_heading') ?></h3>
                <?php if ($opcache['enabled'] ?? false): ?>
                    <span class="badge badge-success"><?= _e('admin_settings.common.enabled') ?></span>
                <?php else: ?>
                    <span class="badge badge-warning"><?= _e('admin_settings.common.disabled') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($opcache['enabled'] ?? false): ?>
                    <div class="grid-two-col">
                        <div class="adm-set-stat-box">
                            <div class="adm-set-meta-label"><?= _e('admin_settings.system.opcache_memory_usage') ?></div>
                            <div class="adm-set-meta-value-lg">
                                <?= ($opcache['used_memory_mb'] ?? null) !== null ? e((string) $opcache['used_memory_mb']) . ' MB' : '–' ?>
                            </div>
                            <small class="text-muted"><?= _e('admin_settings.system.opcache_free', ['value' => ($opcache['free_memory_mb'] ?? null) !== null ? ((string) $opcache['free_memory_mb'] . ' MB') : '–']) ?></small>
                        </div>
                        <div class="adm-set-stat-box">
                            <div class="adm-set-meta-label"><?= _e('admin_settings.system.opcache_hit_rate') ?></div>
                            <div class="adm-set-meta-value-lg text-success">
                                <?= ($opcache['hit_rate'] ?? null) !== null ? e((string) $opcache['hit_rate']) . ' %' : '–' ?>
                            </div>
                            <small class="text-muted"><?= _e('admin_settings.system.opcache_cached_scripts', ['count' => (int) ($opcache['cached_scripts'] ?? 0)]) ?></small>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-none">
                        <?= _e('admin_settings.system.opcache_disabled_prefix') ?> <code>opcache.enable = 1</code> <?= _e('admin_settings.system.opcache_disabled_in') ?> <code>php.ini</code>.
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <div class="card bg-subtle">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('hourglass') ?> <?= _e('admin_settings.system.workers_heading') ?></h3>
                <span class="adm-set-header-stat text-muted">
                    <?= _e('admin_settings.system.workers_container_label') ?> <code>serviceanker_worker</code>
                </span>
            </div>

            <div class="card-body">
                <div class="adm-set-worker-grid">
                    <?php foreach ($health['workers']['items'] ?? [] as $worker): ?>
                        <div class="adm-set-worker-card">
                            <div class="adm-set-worker-head">
                                <strong><?= e((string) $worker['name']) ?></strong>
                                <?php if (($worker['status'] ?? '') === 'ok'): ?>
                                    <span class="badge badge-success"><?= _e('admin_settings.common.active') ?></span>
                                <?php elseif (($worker['status'] ?? '') === 'warning'): ?>
                                    <span class="badge badge-warning"><?= _e('admin_settings.system.workers_status_delayed') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= _e('admin_settings.system.workers_status_waiting') ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="adm-set-worker-desc text-muted"><?= e((string) $worker['description']) ?></div>
                            <div class="adm-set-worker-last text-mono">
                                <?= _e('admin_settings.system.workers_last_run', ['time' => !empty($worker['last_run']) ? (string) $worker['last_run'] : __('admin_settings.system.workers_never_run')]) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php $queues = is_array($health['queues'] ?? null) ? $health['queues'] : []; ?>
                <div class="adm-set-queue-summary">
                    <div>
                        <?= _e('admin_settings.system.queues_mail_label') ?> <strong><?= (int) ($queues['mail_queued'] ?? 0) ?></strong> <?= _e('admin_settings.system.queues_waiting_suffix') ?>
                        <?php if ((int) ($queues['mail_failed'] ?? 0) > 0): ?>
                            | <span class="text-danger text-bold"><?= _e('admin_settings.system.queues_failed', ['count' => (int) $queues['mail_failed']]) ?></span>
                        <?php endif; ?>
                    </div>
                    <div>
                        <?= _e('admin_settings.system.queues_webhook_label') ?> <strong><?= (int) ($queues['webhook_queued'] ?? 0) ?></strong> <?= _e('admin_settings.system.queues_waiting_suffix') ?>
                        <?php if ((int) ($queues['webhook_failed'] ?? 0) > 0): ?>
                            | <span class="text-danger text-bold"><?= _e('admin_settings.system.queues_failed', ['count' => (int) $queues['webhook_failed']]) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 5: WARTUNGSMODUS & RUHE-/DRAIN-PRÜFUNG                              -->
    <!-- ======================================================================= -->
    <div id="tab-maintenance" class="tab-content adm-set-panel <?= $activeTab === 'maintenance' ? 'active' : '' ?>">
        <?php
        $mActive = !empty($maint['maintenance_active']);
        $mState  = (string) ($maint['state'] ?? 'inactive');
        $mBannerClass = match ($mState) {
            'ready'    => 'is-ready',
            'draining' => 'is-draining',
            default    => 'is-inactive',
        };
        $mSchedule           = is_array($maint['schedule'] ?? null) ? $maint['schedule'] : [];
        $mExpectedEndInput   = (string) ($mSchedule['expected_end_local_input'] ?? '');
        $mExpectedEndDisplay = is_string($mSchedule['expected_end_display'] ?? null) && $mSchedule['expected_end_display'] !== ''
            ? (string) $mSchedule['expected_end_display']
            : null;
        $mIsOverdue          = !empty($mSchedule['is_overdue']);
        $mDisplayTimezone    = (string) ($mSchedule['display_timezone'] ?? \App\Core\Env::get('APP_DISPLAY_TIMEZONE', 'Europe/Berlin'));
        ?>

        <div id="maint-status-banner" class="adm-set-maint-banner <?= e($mBannerClass) ?> mb-lg">
            <div class="adm-set-maint-header">
                <div class="adm-set-maint-left">
                    <div id="maint-status-icon" class="adm-set-maint-icon">
                        <?php if ($mState === 'ready'): ?>
                            <?= svg_icon('check-circle') ?>
                        <?php elseif ($mState === 'draining'): ?>
                            <?= svg_icon('hourglass') ?>
                        <?php else: ?>
                            <?= svg_icon('status-dot') ?>
                        <?php endif; ?>
                    </div>
                    <div>
                        <div id="maint-status-headline" class="adm-set-maint-headline">
                            <?php if ($mState === 'ready'): ?>
                                <?= _e('admin_settings.maintenance.headline_ready') ?>
                            <?php elseif ($mState === 'draining'): ?>
                                <?= _e('admin_settings.maintenance.headline_draining') ?>
                            <?php else: ?>
                                <?= _e('admin_settings.maintenance.headline_inactive') ?>
                            <?php endif; ?>
                        </div>
                        <div id="maint-status-subline" class="adm-set-maint-subline">
                            <?php if ($mState === 'ready'): ?>
                                <?= _e('admin_settings.maintenance.subline_flag_prefix') ?> <code>/storage/maintenance.flag</code> <?= _e('admin_settings.maintenance.subline_ready_after') ?>
                            <?php elseif ($mState === 'draining'): ?>
                                <?= _e('admin_settings.maintenance.subline_flag_prefix') ?> <code>/storage/maintenance.flag</code> <?= _e('admin_settings.maintenance.subline_drain_after') ?>
                            <?php else: ?>
                                <?= _e('admin_settings.maintenance.subline_inactive') ?>
                            <?php endif; ?>
                        </div>
                        <div id="maint-eta-meta" class="adm-set-maint-eta-meta<?= $mActive ? '' : ' is-hidden' ?>">
                            <?= svg_icon('clock', ['class' => 'icon']) ?>
                            <span id="maint-eta-summary">
                                <?php if ($mExpectedEndDisplay !== null): ?>
                                    <?php if ($mIsOverdue): ?>
                                        <span class="badge badge-warning"><?= _e('admin_settings.maintenance.eta_overdue_badge') ?></span>
                                    <?php endif; ?>
                                    <?= _e('admin_settings.maintenance.eta_active_until', ['datetime' => $mExpectedEndDisplay]) ?>
                                <?php else: ?>
                                    <?= _e('admin_settings.maintenance.eta_active_default') ?>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="action-group">
                    <button type="button" class="btn btn-outline btn-sm" id="btn-maint-refresh" title="<?= _e('admin_settings.maintenance.refresh_title') ?>">
                        <?= svg_icon('refresh') ?> <?= _e('admin_settings.maintenance.refresh_btn') ?>
                    </button>
                    <?php if (!is_revisor()): ?>
                        <form method="post" action="/admin/settings/maintenance" id="maint-toggle-form" class="inline-form">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="action" id="maint-form-action" value="<?= $mActive ? 'disable' : 'enable' ?>">
                            <button type="submit" id="btn-maint-toggle" class="btn <?= $mActive ? 'btn-primary' : 'btn-danger' ?>">
                                <?= $mActive ? svg_icon('unlock') . ' ' . _e('admin_settings.maintenance.disable_btn') : svg_icon('lock') . ' ' . _e('admin_settings.maintenance.enable_btn') ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!is_revisor()): ?>
                <div id="maint-schedule-bar" class="adm-set-maint-schedule" data-display-timezone="<?= e($mDisplayTimezone) ?>">
                    <div class="adm-set-maint-schedule-label">
                        <label for="maint-expected-end-at" class="adm-set-maint-schedule-title">
                            <?= svg_icon('clock', ['class' => 'icon']) ?>
                            <?= _e('admin_settings.maintenance.expected_end_label') ?>
                        </label>
                        <span class="text-xs text-muted">
                            <?= _e('admin_settings.maintenance.expected_end_hint', ['timezone' => $mDisplayTimezone]) ?>
                        </span>
                    </div>
                    <div class="adm-set-maint-schedule-controls">
                        <input
                            type="datetime-local"
                            id="maint-expected-end-at"
                            name="expected_end_at"
                            form="maint-toggle-form"
                            class="form-control form-control-sm adm-set-maint-datetime"
                            value="<?= e($mExpectedEndInput) ?>"
                        >
                        <div class="adm-set-maint-presets" role="group" aria-label="<?= _e('admin_settings.maintenance.presets_aria') ?>">
                            <button type="button" class="btn btn-xs btn-outline" data-maint-eta-preset="15"><?= _e('admin_settings.maintenance.preset_15m') ?></button>
                            <button type="button" class="btn btn-xs btn-outline" data-maint-eta-preset="30"><?= _e('admin_settings.maintenance.preset_30m') ?></button>
                            <button type="button" class="btn btn-xs btn-outline" data-maint-eta-preset="60"><?= _e('admin_settings.maintenance.preset_1h') ?></button>
                            <button type="button" class="btn btn-xs btn-outline" data-maint-eta-preset="120"><?= _e('admin_settings.maintenance.preset_2h') ?></button>
                            <button type="button" class="btn btn-xs btn-outline<?= $mExpectedEndInput === '' ? ' is-hidden' : '' ?>" id="btn-maint-eta-clear" data-maint-eta-clear><?= _e('admin_settings.maintenance.preset_clear') ?></button>
                        </div>
                        <button
                            type="submit"
                            form="maint-toggle-form"
                            name="maint_submit_action"
                            value="update_schedule"
                            id="btn-maint-schedule-save"
                            class="btn btn-outline btn-sm<?= $mActive ? '' : ' is-hidden' ?>"
                        >
                            <?= svg_icon('save') ?> <?= _e('admin_settings.maintenance.save_eta_btn') ?>
                        </button>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="grid-two-col mb-lg">
            <div class="card" data-table-fullscreen-card="true" data-fs-key="admin_system_maint_workers" data-table-live-count="true">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title"><?= svg_icon('hourglass') ?> <?= _e('admin_settings.maintenance.workers_heading') ?></h3>
                    <?php
                    $wActive = (int) ($maint['workers']['active_count'] ?? 0);
                    $wErrors = (int) ($maint['workers']['error_count'] ?? 0);
                    $wBadgeClass = $wErrors > 0 ? 'badge-danger' : ($wActive > 0 ? 'badge-warning' : 'badge-success');
                    ?>
                    <span id="maint-workers-badge" class="badge <?= $wBadgeClass ?>">
                        <?php if ($wErrors > 0): ?>
                            <?= _e('admin_settings.maintenance.workers_error_count', ['count' => $wErrors]) ?>
                        <?php elseif ($wActive > 0): ?>
                            <?= _e('admin_settings.maintenance.workers_active_count', ['count' => $wActive]) ?>
                        <?php else: ?>
                            <?= _e('admin_settings.maintenance.workers_all_quiet') ?>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="card-body p-none">
                    <div class="table-responsive">
                        <table class="table table-hover mb-none">
                            <thead>
                                <tr>
                                    <th><?= _e('admin_settings.maintenance.workers_col_worker') ?></th>
                                    <th><?= _e('admin_settings.maintenance.workers_col_activity') ?></th>
                                    <th class="text-right"><?= _e('admin_settings.common.status') ?></th>
                                </tr>
                            </thead>
                            <tbody id="maint-workers-tbody">
                                <?php foreach ($maint['workers']['items'] ?? [] as $w): ?>
                                    <tr>
                                        <td><?= e((string) $w['name']) ?></td>
                                        <td class="text-mono text-muted"><?= e((string) ($w['last_activity'] ?? __('admin_settings.maintenance.workers_never'))) ?></td>
                                        <td class="text-right">
                                            <?php if (!empty($w['lock_error'])): ?>
                                                <span class="badge badge-danger" title="<?= e((string) $w['lock_error']) ?>"><?= svg_icon('warning') ?> <?= _e('admin_settings.maintenance.workers_lock_error') ?></span>
                                            <?php elseif (!empty($w['is_running'])): ?>
                                                <span class="badge badge-warning"><?= svg_icon('hourglass') ?> <?= _e('admin_settings.maintenance.workers_running') ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-success"><?= _e('admin_settings.maintenance.workers_quiet') ?></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php
                $tableFooterTotal = count($maint['workers']['items'] ?? []);
                $tableFooterKey = 'admin_system_maint_workers';
                $tableFooterLiveCount = true;
                require __DIR__ . '/../../partials/table_footer.php';
                ?>
            </div>

            <div class="adm-set-stack">
                <div class="card">
                    <div class="card-header flex-between">
                        <h3 class="adm-set-card-title"><?= svg_icon('server') ?> <?= _e('admin_settings.maintenance.queues_heading') ?></h3>
                        <?php
                        $qAndProcActive = (int) ($maint['queues']['in_progress_count'] ?? 0) + (int) ($maint['cli_processes']['active_count'] ?? 0);
                        ?>
                        <span id="maint-queues-badge" class="badge <?= $qAndProcActive === 0 ? 'badge-success' : 'badge-warning' ?>">
                            <?= $qAndProcActive === 0 ? _e('admin_settings.maintenance.queues_quiet') : _e('admin_settings.maintenance.queues_in_progress', ['count' => $qAndProcActive]) ?>
                        </span>
                    </div>
                    <div class="card-body" id="maint-queues-box">
                        <div class="adm-set-kv-list" id="maint-queues-list">
                            <?php foreach ($maint['queues']['items'] ?? [] as $q): ?>
                                <?php
                                $qInProgress = (int) ($q['in_progress'] ?? 0);
                                $qStale      = (int) ($q['stale_in_progress'] ?? 0);
                                $qManageUrl  = is_string($q['manage_url'] ?? null) ? (string) $q['manage_url'] : '';
                                ?>
                                <div class="adm-set-kv-row">
                                    <span><?= e((string) $q['name']) ?></span>
                                    <span class="adm-set-queue-status">
                                        <?php if ($qInProgress > 0): ?>
                                            <strong class="text-warning"><?= _e('admin_settings.maintenance.queues_sending_now', ['count' => $qInProgress]) ?></strong>
                                            <?php if ($qStale > 0): ?>
                                                <span class="badge badge-warning"><?= _e('admin_settings.maintenance.queues_stale_badge', ['count' => $qStale]) ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-success"><?= _e('admin_settings.maintenance.queues_zero_proc') ?></span>
                                        <?php endif; ?>
                                        <span class="text-muted"><?= _e('admin_settings.maintenance.queues_waiting_paren', ['count' => (int) ($q['queued'] ?? 0)]) ?></span>
                                        <?php if ($qInProgress > 0 && $qManageUrl !== ''): ?>
                                            <a href="<?= safe_href($qManageUrl) ?>" class="btn btn-xs btn-outline"><?= _e('admin_settings.maintenance.queues_open_btn') ?></a>
                                        <?php endif; ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                            <div class="adm-set-kv-row">
                                <span><?= _e('admin_settings.maintenance.cli_processes_label') ?></span>
                                <span id="maint-cli-proc-count">
                                    <?php if ((int) ($maint['cli_processes']['active_count'] ?? 0) > 0): ?>
                                        <strong class="text-warning"><?= _e('admin_settings.maintenance.cli_processes_active', ['count' => (int) $maint['cli_processes']['active_count']]) ?></strong>
                                    <?php else: ?>
                                        <span class="text-success"><?= _e('admin_settings.maintenance.cli_processes_none') ?></span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                        <?php $staleQueuesTotal = (int) ($maint['queues']['stale_in_progress_count'] ?? 0); ?>
                        <?php if (!is_revisor()): ?>
                            <div id="maint-stale-recovery-box" class="adm-set-stale-recovery <?= $staleQueuesTotal > 0 ? '' : 'is-hidden' ?>">
                                <span id="maint-stale-recovery-text" class="text-sm text-muted">
                                    <?= _e('admin_settings.maintenance.recover_stale_hint', ['count' => max(1, $staleQueuesTotal)]) ?>
                                </span>
                                <button type="button" id="btn-maint-recover-stale" class="btn btn-outline btn-sm">
                                    <?= svg_icon('refresh') ?> <?= _e('admin_settings.maintenance.recover_stale_btn') ?>
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header flex-between">
                        <h3 class="adm-set-card-title"><?= svg_icon('database') ?> <?= _e('admin_settings.maintenance.db_locks_heading') ?></h3>
                        <?php
                        $dbAndLocksActive = (int) ($maint['database']['active_count'] ?? 0) + (int) ($maint['ticket_locks']['active_count'] ?? 0);
                        ?>
                        <span id="maint-db-badge" class="badge <?= $dbAndLocksActive === 0 ? 'badge-success' : 'badge-warning' ?>">
                            <?= $dbAndLocksActive === 0 ? _e('admin_settings.maintenance.db_locks_quiet') : _e('admin_settings.maintenance.db_locks_active', ['count' => $dbAndLocksActive]) ?>
                        </span>
                    </div>
                    <div class="card-body">
                        <div class="adm-set-kv-list">
                            <div class="adm-set-kv-row">
                                <span><?= _e('admin_settings.maintenance.db_queries_label') ?></span>
                                <span id="maint-db-detail">
                                    <?php if ((int) ($maint['database']['active_count'] ?? 0) > 0): ?>
                                        <strong class="text-warning"><?= _e('admin_settings.maintenance.db_queries_active', ['count' => (int) $maint['database']['active_count']]) ?></strong>
                                    <?php else: ?>
                                        <span class="text-success"><?= _e('admin_settings.maintenance.db_queries_quiet') ?></span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="adm-set-kv-row">
                                <span><?= _e('admin_settings.maintenance.ticket_locks_label') ?></span>
                                <span id="maint-locks-detail">
                                    <?php if ((int) ($maint['ticket_locks']['active_count'] ?? 0) > 0): ?>
                                        <strong class="text-warning"><?= _e('admin_settings.maintenance.ticket_locks_active', ['count' => (int) $maint['ticket_locks']['active_count']]) ?></strong>
                                    <?php else: ?>
                                        <span class="text-success"><?= _e('admin_settings.maintenance.ticket_locks_quiet') ?></span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="adm-set-maint-footer text-mono">
            <?= _e('admin_settings.maintenance.footer_prefix') ?> <span id="maint-checked-at"><?= e((string) ($maint['checked_at'] ?? '–')) ?></span> <?= _e('admin_settings.maintenance.footer_suffix') ?>
        </div>
    </div>

    <!-- TAB 6: SSL/TLS & HTTPS                                                  -->
    <!-- ======================================================================= -->
    <div id="tab-ssl" class="tab-content adm-set-panel <?= $activeTab === 'ssl' ? 'active' : '' ?>">
        <div class="card bg-subtle mb-lg">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('lock') ?> <?= _e('admin_settings.ssl.active_cert_heading') ?></h3>
                <div>
                    <?php if ($cert !== null && $cert->installed): ?>
                        <?php if ($cert->isExpired): ?>
                            <span class="badge badge-danger"><?= _e('admin_settings.ssl.cert_expired') ?></span>
                        <?php elseif ($cert->daysRemaining <= 30): ?>
                            <span class="badge badge-warning"><?= _e('admin_settings.ssl.cert_valid_days', ['days' => (int) $cert->daysRemaining]) ?></span>
                        <?php else: ?>
                            <span class="badge badge-success"><?= _e('admin_settings.ssl.cert_valid_days', ['days' => (int) $cert->daysRemaining]) ?></span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="badge badge-neutral"><?= _e('admin_settings.ssl.cert_none_badge') ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-body">
                <?php if ($cert !== null && $cert->installed): ?>
                    <div class="adm-set-meta-grid">
                        <div>
                            <div class="adm-set-meta-label"><?= _e('admin_settings.ssl.cert_cn_label') ?></div>
                            <div class="adm-set-meta-value text-mono"><?= e((string) ($cert->commonName ?? '–')) ?></div>
                        </div>

                        <div>
                            <div class="adm-set-meta-label"><?= _e('admin_settings.ssl.cert_issuer_label') ?></div>
                            <div>
                                <?= e((string) ($cert->issuerCommonName ?? $cert->issuerOrganization ?? '–')) ?>
                                <?php if (!empty($cert->issuerOrganization) && $cert->issuerOrganization !== $cert->issuerCommonName): ?>
                                    <span class="text-muted">(<?= e((string) $cert->issuerOrganization) ?>)</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div>
                            <div class="adm-set-meta-label"><?= _e('admin_settings.ssl.cert_validity_label') ?></div>
                            <div>
                                <?= _e('admin_settings.ssl.cert_valid_from_until', ['from' => $cert->validFrom ? format_datetime($cert->validFrom) : '–']) ?><br>
                                <strong><?= $cert->validUntil ? e(format_datetime($cert->validUntil)) : '–' ?></strong>
                            </div>
                        </div>

                        <div>
                            <div class="adm-set-meta-label"><?= _e('admin_settings.ssl.cert_crypto_label') ?></div>
                            <div>
                                <?= e((string) ($cert->keyType ?? 'RSA')) ?> <?= $cert->keyBits ? _e('admin_settings.ssl.cert_bits', ['bits' => (int) $cert->keyBits]) : '' ?><br>
                                <small class="text-muted"><?= e((string) ($cert->signatureAlgorithm ?? 'SHA256withRSA')) ?></small>
                            </div>
                        </div>

                        <?php if (!empty($cert->sans)): ?>
                            <div class="adm-set-meta-span-full">
                                <div class="adm-set-meta-label"><?= _e('admin_settings.ssl.cert_sans_label') ?></div>
                                <div class="adm-set-tag-list">
                                    <?php foreach ($cert->sans as $san): ?>
                                        <span class="badge badge-neutral text-mono"><?= e((string) $san) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($cert->fingerprintSha256)): ?>
                            <div class="adm-set-meta-span-full">
                                <div class="adm-set-meta-label"><?= _e('admin_settings.ssl.cert_fingerprint_label') ?></div>
                                <div class="adm-set-fingerprint text-mono"><?= e((string) $cert->fingerprintSha256) ?></div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="adm-set-cert-footer flex-between">
                        <span class="text-muted">
                            <?php if ($cert->hasChain): ?>
                                <?= svg_icon('check-circle') ?> <?= _e('admin_settings.ssl.cert_chain_present') ?>
                            <?php else: ?>
                                <?= svg_icon('info') ?> <?= _e('admin_settings.ssl.cert_chain_missing') ?>
                            <?php endif; ?>
                        </span>
                        <form method="post" action="/admin/settings/ssl/delete" class="inline-form"
                              data-confirm="<?= _e('admin_settings.ssl.delete_confirm') ?>"
                              data-confirm-title="<?= _e('admin_settings.ssl.delete_confirm_title') ?>">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                            <button type="submit" class="btn btn-outline btn-sm text-danger">
                                <?= svg_icon('trash') ?> <?= _e('admin_settings.ssl.delete_btn') ?>
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-none">
                        <?= _e('admin_settings.ssl.no_cert_desc') ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <form method="post" action="/admin/settings/https" class="form-stack mb-lg">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

            <fieldset class="schema-fieldset">
                <legend><?= svg_icon('shield') ?> <?= _e('admin_settings.ssl.enforcement_legend') ?></legend>

                <div class="form-group">
                    <label class="adm-set-check-option">
                        <input type="checkbox" name="force_https" value="1"
                               <?= $sslSettings->forceHttps ? 'checked' : '' ?>
                               <?= ($cert === null || !$cert->installed) ? 'disabled' : '' ?>>
                        <span>
                            <strong><?= _e('admin_settings.ssl.force_https_title') ?></strong><br>
                            <span class="text-muted"><?= _e('admin_settings.ssl.force_https_desc') ?></span>
                            <?php if ($cert === null || !$cert->installed): ?>
                                <br><strong class="text-danger"><?= _e('admin_settings.ssl.force_https_requires') ?></strong>
                            <?php endif; ?>
                        </span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="adm-set-check-option">
                        <input type="checkbox" name="hsts_enabled" value="1" <?= $sslSettings->hstsEnabled ? 'checked' : '' ?>>
                        <span>
                            <strong><?= _e('admin_settings.ssl.hsts_title') ?></strong><br>
                            <span class="text-muted"><?= _e('admin_settings.ssl.hsts_desc_before') ?> <code>Strict-Transport-Security</code> <?= _e('admin_settings.ssl.hsts_desc_after') ?></span>
                        </span>
                    </label>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="hsts_max_age"><?= _e('admin_settings.ssl.hsts_max_age_label') ?></label>
                        <input type="number" id="hsts_max_age" name="hsts_max_age" class="form-control"
                               min="0" max="63072000" required value="<?= (int) $sslSettings->hstsMaxAge ?>">
                        <small class="form-hint"><?= _e('admin_settings.ssl.hsts_max_age_hint') ?></small>
                    </div>

                    <div class="adm-set-checkbox-stack">
                        <label class="adm-set-check-option">
                            <input type="checkbox" name="hsts_include_subdomains" value="1" <?= $sslSettings->hstsIncludeSubdomains ? 'checked' : '' ?>>
                            <span><strong>includeSubDomains</strong> <?= _e('admin_settings.ssl.hsts_subdomains_desc') ?></span>
                        </label>

                        <label class="adm-set-check-option">
                            <input type="checkbox" name="hsts_preload" value="1" <?= $sslSettings->hstsPreload ? 'checked' : '' ?>>
                            <span><strong>preload</strong> <?= _e('admin_settings.ssl.hsts_preload_desc') ?></span>
                        </label>
                    </div>
                </div>

                <div class="alert alert-warning mt-lg">
                    <?= svg_icon('warning') ?>
                    <span><strong><?= _e('admin_settings.ssl.https_warning_prefix') ?></strong> <?= _e('admin_settings.ssl.https_warning_text') ?></span>
                </div>

                <div class="form-actions-end mt-lg">
                    <button type="submit" class="btn btn-secondary">
                        <?= svg_icon('check') ?> <?= _e('admin_settings.ssl.save_https_btn') ?>
                    </button>
                </div>
            </fieldset>
        </form>

        <form method="post" action="/admin/settings/ssl" enctype="multipart/form-data" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

            <fieldset class="schema-fieldset">
                <legend><?= svg_icon('key') ?> <?= _e('admin_settings.ssl.upload_legend') ?></legend>

                <div class="form-group">
                    <label for="cert_file"><?= _e('admin_settings.ssl.cert_file_label') ?></label>
                    <div class="adm-set-file-row">
                        <input type="file" id="cert_file" name="cert_file" accept=".pem,.crt,.cer,.txt" class="form-control">
                        <span class="text-muted"><?= _e('admin_settings.ssl.or_pem_textarea') ?></span>
                    </div>
                    <textarea name="cert_text" rows="5" class="form-control text-mono"
                              placeholder="-----BEGIN CERTIFICATE-----&#10;MII...&#10;-----END CERTIFICATE-----"></textarea>
                    <small class="form-hint"><?= _e('admin_settings.ssl.cert_format_hint') ?></small>
                </div>

                <div class="form-group">
                    <label for="key_file"><?= _e('admin_settings.ssl.key_file_label') ?></label>
                    <div class="adm-set-file-row">
                        <input type="file" id="key_file" name="key_file" accept=".key,.pem,.txt" class="form-control">
                        <span class="text-muted"><?= _e('admin_settings.ssl.or_pem_textarea') ?></span>
                    </div>
                    <textarea name="key_text" rows="5" class="form-control text-mono"
                              placeholder="-----BEGIN PRIVATE KEY-----&#10;MII...&#10;-----END PRIVATE KEY-----"></textarea>
                    <small class="form-hint"><?= _e('admin_settings.ssl.key_format_hint') ?></small>
                </div>

                <div class="form-group adm-set-input-medium">
                    <label for="passphrase"><?= _e('admin_settings.ssl.passphrase_label') ?></label>
                    <input type="password" id="passphrase" name="passphrase" class="form-control" autocomplete="off" placeholder="<?= _e('admin_settings.ssl.passphrase_placeholder') ?>">
                </div>

                <div class="form-group mb-lg">
                    <label for="chain_file"><?= _e('admin_settings.ssl.chain_file_label') ?></label>
                    <div class="adm-set-file-row">
                        <input type="file" id="chain_file" name="chain_file" accept=".pem,.crt,.cer,.txt" class="form-control">
                        <span class="text-muted"><?= _e('admin_settings.ssl.or_pem_textarea') ?></span>
                    </div>
                    <textarea name="chain_text" rows="4" class="form-control text-mono"
                              placeholder="-----BEGIN CERTIFICATE-----&#10;MII... (Intermediate / CA Bundle)&#10;-----END CERTIFICATE-----"></textarea>
                </div>

                <div class="flex-between">
                    <a href="/admin/settings/system?tab=ssl" class="btn btn-outline"><?= _e('admin_settings.common.reset') ?></a>
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('shield') ?> <?= _e('admin_settings.ssl.save_cert_btn') ?>
                    </button>
                </div>
            </fieldset>
        </form>
    </div>

    <!-- TAB 9: EXTERNE UNTERNEHMENS-DATENBANK & LIVE-MIGRATIONSASSISTENT        -->
    <!-- ======================================================================= -->
    <?php $dbData = $dbInfo ?? []; ?>
    <div id="tab-database" class="tab-content adm-set-panel <?= $activeTab === 'database' ? 'active' : '' ?>">
        <div class="card bg-subtle mb-lg">
            <div class="card-header flex-between">
                <div class="adm-set-title-group">
                    <h3 class="adm-set-card-title"><?= svg_icon('database') ?> <?= _e('admin_settings.database.active_config_heading') ?></h3>
                    <span class="badge badge-neutral"><?= svg_icon('shield') ?> <?= _e('admin_settings.database.partially_anonymized') ?></span>
                </div>
                <div>
                    <?php if (!empty($dbData['maintenance_mode'])): ?>
                        <span class="badge badge-warning"><?= svg_icon('warning') ?> <?= _e('admin_settings.database.maintenance_active') ?></span>
                    <?php else: ?>
                        <span class="badge badge-success"><?= _e('admin_settings.database.production_mode') ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-body">
                <div class="adm-set-meta-grid">
                    <div>
                        <div class="adm-set-meta-label"><?= _e('admin_settings.database.label_driver') ?></div>
                        <div class="adm-set-meta-value text-mono"><?= e(strtoupper((string) ($dbData['driver'] ?? 'MYSQL'))) ?></div>
                    </div>
                    <div>
                        <div class="adm-set-meta-label"><?= _e('admin_settings.database.label_host') ?></div>
                        <div class="adm-set-meta-value text-mono"><?= e((string) ($dbData['host'] ?? '127.0.0.1')) ?>:<?= e((string) ($dbData['port'] ?? '3306')) ?></div>
                    </div>
                    <div>
                        <div class="adm-set-meta-label"><?= _e('admin_settings.database.label_database') ?></div>
                        <div class="adm-set-meta-value text-mono"><?= e((string) ($dbData['database'] ?? 'serviceanker')) ?></div>
                    </div>
                    <div>
                        <div class="adm-set-meta-label"><?= _e('admin_settings.database.label_user') ?></div>
                        <div class="adm-set-meta-value text-mono"><?= e((string) ($dbData['username'] ?? 'serviceanker_user')) ?></div>
                    </div>
                    <div>
                        <div class="adm-set-meta-label"><?= _e('admin_settings.database.label_environment') ?></div>
                        <div class="adm-set-meta-value"><?= e((string) ($dbData['environment_label'] ?? ($detectedDbEnvironment?->shortLabel() ?? 'Docker'))) ?></div>
                    </div>
                    <div>
                        <div class="adm-set-meta-label"><?= _e('admin_settings.database.label_env_config') ?></div>
                        <div class="adm-set-meta-value"><?= !empty($dbData['env_writable']) ? _e('admin_settings.database.env_writable') : _e('admin_settings.database.env_readonly') ?></div>
                    </div>
                </div>
            </div>
        </div>

        <?php $dbHard = $dbHardening ?? null; ?>
        <div class="card mb-lg">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('shield') ?> <?= _e('admin_settings.database.hardening_heading') ?></h3>
                <div>
                    <?php if ($dbHard?->isHardened): ?>
                        <span class="badge badge-success">
                            <?= svg_icon('shield') ?> <?= e((string) $dbHard->activeTierLabel) ?>
                        </span>
                    <?php else: ?>
                        <span class="badge badge-warning">
                            <?= svg_icon('warning') ?> <?= e((string) ($dbHard?->activeTierLabel ?? __('admin_settings.database.tier_a_fallback'))) ?> <?= _e('admin_settings.database.unhardened_suffix') ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-body">
                <div class="adm-set-tier-grid mb-lg">
                    <div class="adm-set-tier-card <?= ($dbHard?->activeTier === 'a') ? 'is-active-a' : '' ?>">
                        <div>
                            <div class="flex-between">
                                <strong><?= _e('admin_settings.database.tier_a_title') ?></strong>
                                <?php if ($dbHard?->activeTier === 'a'): ?>
                                    <span class="badge badge-primary"><?= _e('admin_settings.common.active') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= _e('admin_settings.common.inactive') ?></span>
                                <?php endif; ?>
                            </div>
                            <p class="adm-set-mode-desc">
                                <?= _e('admin_settings.database.tier_a_desc_before') ?> <strong><?= _e('admin_settings.database.tier_a_desc_strong') ?></strong> <?= _e('admin_settings.database.tier_a_desc_mid') ?><code>audit_logs</code><?= _e('admin_settings.database.tier_a_desc_after') ?>
                            </p>
                        </div>
                        <div class="adm-set-tier-env text-mono">
                            DB_USERNAME=<?= e((string) ($dbHard?->runtimeUser ?? 'serviceanker_user')) ?>
                        </div>
                    </div>

                    <div class="adm-set-tier-card <?= ($dbHard?->activeTier === 'b') ? 'is-active-b' : '' ?>">
                        <div>
                            <div class="flex-between">
                                <div class="adm-set-title-group">
                                    <strong><?= _e('admin_settings.database.tier_b_title') ?></strong>
                                    <span class="badge badge-success"><?= _e('admin_settings.common.recommended') ?></span>
                                </div>
                                <?php if ($dbHard?->activeTier === 'b'): ?>
                                    <span class="badge badge-success"><?= _e('admin_settings.common.active') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= _e('admin_settings.common.inactive') ?></span>
                                <?php endif; ?>
                            </div>
                            <p class="adm-set-mode-desc">
                                <strong><?= _e('admin_settings.database.tier_b_desc_strong') ?></strong> <?= _e('admin_settings.database.tier_b_desc_before') ?> <code>bin/migrate.php</code><?= _e('admin_settings.database.tier_b_desc_mid') ?> <code>audit_logs</code>.
                            </p>
                        </div>
                        <div class="adm-set-tier-env text-mono">
                            DB_MIGRATION_USERNAME=<?= e((string) ($dbHard?->migrationUser ?? 'serviceanker_migrator')) ?>
                        </div>
                    </div>

                    <div class="adm-set-tier-card <?= ($dbHard?->activeTier === 'c') ? 'is-active-c' : '' ?>">
                        <div>
                            <div class="flex-between">
                                <strong><?= _e('admin_settings.database.tier_c_title') ?></strong>
                                <?php if ($dbHard?->activeTier === 'c'): ?>
                                    <span class="badge badge-revisor"><?= _e('admin_settings.common.active') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= _e('admin_settings.common.inactive') ?></span>
                                <?php endif; ?>
                            </div>
                            <p class="adm-set-mode-desc">
                                <strong><?= _e('admin_settings.database.tier_c_desc_strong') ?></strong> <?= _e('admin_settings.database.tier_c_desc_text') ?>
                            </p>
                        </div>
                        <div class="adm-set-tier-env text-mono">
                            DB_AUDIT_READONLY_USERNAME=<?= e((string) ($dbHard?->auditorUser ?? 'serviceanker_auditor')) ?>
                        </div>
                    </div>
                </div>

                <div class="adm-set-generator-box">
                    <h3 class="adm-set-card-title mb-lg">
                        <?= svg_icon('terminal') ?> <?= _e('admin_settings.database.generator_heading') ?>
                    </h3>

                    <form id="hardening-generator-form">
                        <div class="form-group mb-lg">
                            <label><?= _e('admin_settings.database.select_role_model') ?></label>
                            <div class="adm-set-radio-row">
                                <label class="radio-inline-label">
                                    <input type="radio" name="target_tier" value="a" <?= ($dbHard?->activeTier === 'a') ? 'checked' : '' ?>>
                                    <span><strong><?= _e('admin_settings.database.tier_a_title') ?></strong> <?= _e('admin_settings.database.radio_tier_a_suffix') ?></span>
                                </label>
                                <label class="radio-inline-label">
                                    <input type="radio" name="target_tier" value="b" <?= ($dbHard?->activeTier === 'b' || !$dbHard?->isHardened) ? 'checked' : '' ?>>
                                    <span><strong><?= _e('admin_settings.database.tier_b_title') ?></strong> <?= _e('admin_settings.database.radio_tier_b_suffix') ?></span>
                                </label>
                                <label class="radio-inline-label">
                                    <input type="radio" name="target_tier" value="c" <?= ($dbHard?->activeTier === 'c') ? 'checked' : '' ?>>
                                    <span><strong><?= _e('admin_settings.database.radio_tier_c_strong') ?></strong> <?= _e('admin_settings.database.radio_tier_c_suffix') ?></span>
                                </label>
                            </div>
                        </div>

                        <div class="adm-set-form-grid mb-lg">
                            <div class="form-group mb-none">
                                <label for="gen-environment"><?= _e('admin_settings.database.gen_env_label') ?></label>
                                <select id="gen-environment" class="form-control" data-no-search="true" required>
                                    <?php $selectedEnvKey = (string) ($detectedDbEnvironment?->value ?? 'docker_local'); ?>
                                    <?php foreach ($dbEnvironments ?? [] as $envCase): ?>
                                        <option value="<?= e($envCase->value) ?>" data-default-host="<?= e($envCase->defaultMysqlHostFilter()) ?>" <?= ($selectedEnvKey === $envCase->value) ? 'selected' : '' ?>>
                                            <?= e($envCase->label()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group mb-none">
                                <label for="gen-driver"><?= _e('admin_settings.database.gen_driver_label') ?></label>
                                <select id="gen-driver" class="form-control" data-no-search="true" required>
                                    <option value="mysql" <?= ($dbHard?->driver === 'mysql') ? 'selected' : '' ?>><?= _e('admin_settings.database.driver_mysql') ?></option>
                                    <option value="pgsql" <?= ($dbHard?->driver === 'pgsql') ? 'selected' : '' ?>><?= _e('admin_settings.database.driver_pgsql') ?></option>
                                    <option value="sqlsrv" <?= ($dbHard?->driver === 'sqlsrv') ? 'selected' : '' ?>><?= _e('admin_settings.database.driver_sqlsrv') ?></option>
                                </select>
                            </div>

                            <div class="form-group mb-none">
                                <label for="gen-database"><?= _e('admin_settings.database.gen_database_label') ?></label>
                                <input type="text" id="gen-database" class="form-control" value="<?= e((string) ($dbHard?->database ?? 'serviceanker')) ?>" required>
                            </div>

                            <div class="form-group mb-none">
                                <label for="gen-app-user"><?= _e('admin_settings.database.gen_app_user_label') ?></label>
                                <input type="text" id="gen-app-user" class="form-control" value="<?= e((string) ($dbHard?->runtimeUser ?? 'serviceanker_app')) ?>" required>
                            </div>

                            <div class="form-group mb-none">
                                <label for="gen-app-pass"><?= _e('admin_settings.database.gen_app_pass_label') ?></label>
                                <input type="password" id="gen-app-pass" class="form-control" placeholder="<?= _e('admin_settings.common.optional') ?>">
                            </div>

                            <div id="gen-box-migrator" class="form-group mb-none <?= ($dbHard?->activeTier === 'a') ? 'is-hidden' : '' ?>">
                                <label for="gen-mig-user"><?= _e('admin_settings.database.gen_mig_user_label') ?></label>
                                <input type="text" id="gen-mig-user" class="form-control" value="<?= e((string) ($dbHard?->migrationUser ?? 'serviceanker_migrator')) ?>">
                            </div>

                            <div id="gen-box-migrator-pass" class="form-group mb-none <?= ($dbHard?->activeTier === 'a') ? 'is-hidden' : '' ?>">
                                <label for="gen-mig-pass"><?= _e('admin_settings.database.gen_mig_pass_label') ?></label>
                                <input type="password" id="gen-mig-pass" class="form-control" placeholder="<?= _e('admin_settings.common.optional') ?>">
                            </div>

                            <div id="gen-box-auditor" class="form-group mb-none <?= ($dbHard?->activeTier === 'c') ? '' : 'is-hidden' ?>">
                                <label for="gen-aud-user"><?= _e('admin_settings.database.gen_aud_user_label') ?></label>
                                <input type="text" id="gen-aud-user" class="form-control" value="<?= e((string) ($dbHard?->auditorUser ?? 'serviceanker_auditor')) ?>">
                            </div>

                            <div id="gen-box-auditor-pass" class="form-group mb-none <?= ($dbHard?->activeTier === 'c') ? '' : 'is-hidden' ?>">
                                <label for="gen-aud-pass"><?= _e('admin_settings.database.gen_aud_pass_label') ?></label>
                                <input type="password" id="gen-aud-pass" class="form-control" placeholder="<?= _e('admin_settings.common.optional') ?>">
                            </div>

                            <?php
                            $initialDriver = (string) ($dbHard?->driver ?? 'mysql');
                            $initialHostLabel = $initialDriver === 'mysql' ? __('admin_settings.database.gen_host_label_mysql') : __('admin_settings.database.gen_host_label_schema');
                            $initialHostValue = match ($initialDriver) {
                                'pgsql'  => 'public',
                                'sqlsrv' => 'dbo',
                                default  => $detectedDbEnvironment?->defaultMysqlHostFilter() ?? '%',
                            };
                            $initialHostPlaceholder = match ($initialDriver) {
                                'pgsql'  => 'public',
                                'sqlsrv' => 'dbo',
                                default  => __('admin_settings.database.gen_host_placeholder_mysql'),
                            };
                            ?>
                            <div class="form-group mb-none">
                                <label for="gen-host" id="gen-host-label"><?= e($initialHostLabel) ?></label>
                                <input type="text" id="gen-host" class="form-control" value="<?= e($initialHostValue) ?>" placeholder="<?= e($initialHostPlaceholder) ?>">
                            </div>
                        </div>

                        <div class="action-group">
                            <button type="submit" class="btn btn-secondary">
                                <?= svg_icon('terminal') ?> <?= _e('admin_settings.database.gen_submit_btn') ?>
                            </button>
                            <button type="button" class="btn btn-outline" id="btn-verify-hardening">
                                <?= svg_icon('shield') ?> <?= _e('admin_settings.database.gen_verify_btn') ?>
                            </button>
                        </div>
                    </form>

                    <div id="hardening-results-area" class="adm-set-results-area is-hidden">
                        <div id="hardening-tier-summary" class="adm-set-tier-summary mb-lg"></div>

                        <div class="grid-two-col mb-lg">
                            <div>
                                <div class="adm-set-code-header">
                                    <strong><?= _e('admin_settings.database.result_sql_heading') ?></strong>
                                    <div class="action-group">
                                        <button type="button" class="btn btn-outline btn-sm" data-copy-hardening="hardening-sql-output">
                                            <?= svg_icon('copy') ?> <?= _e('admin_settings.common.copy') ?>
                                        </button>
                                        <button type="button" class="btn btn-outline btn-sm" id="btn-download-hardening-sql">
                                            <?= svg_icon('download') ?> <?= _e('admin_settings.database.download_sql_btn') ?>
                                        </button>
                                    </div>
                                </div>
                                <textarea id="hardening-sql-output" class="adm-set-code-textarea" readonly aria-label="<?= _e('admin_settings.database.sql_textarea_aria') ?>"></textarea>
                            </div>

                            <div>
                                <div class="adm-set-code-header">
                                    <strong><?= _e('admin_settings.database.result_env_before') ?> <code>.env</code> <?= _e('admin_settings.database.result_env_after') ?></strong>
                                    <button type="button" class="btn btn-outline btn-sm" data-copy-hardening="hardening-env-output">
                                        <?= svg_icon('copy') ?> <?= _e('admin_settings.common.copy') ?>
                                    </button>
                                </div>
                                <textarea id="hardening-env-output" class="adm-set-code-textarea is-env" readonly aria-label="<?= _e('admin_settings.database.env_textarea_aria') ?>"></textarea>
                            </div>
                        </div>

                        <div id="hardening-instructions-panel" class="adm-set-env-guide">
                            <div class="adm-set-env-guide-header">
                                <strong class="adm-set-card-title"><?= svg_icon('server') ?> <?= _e('admin_settings.database.next_steps_heading') ?></strong>
                                <div id="hardening-env-tabs" class="adm-set-env-tabs" role="tablist" aria-label="<?= _e('admin_settings.database.next_steps_tabs_aria') ?>"></div>
                            </div>
                            <div id="hardening-env-warnings" class="adm-set-env-warnings is-hidden"></div>
                            <div id="hardening-env-steps" class="adm-set-env-steps"></div>
                        </div>
                    </div>

                    <div id="hardening-verification-box" class="adm-set-results-area is-hidden">
                        <h3 class="adm-set-card-title mb-lg">
                            <?= svg_icon('shield') ?> <?= _e('admin_settings.database.verify_results_heading') ?>
                        </h3>
                        <div id="hardening-checks-list" class="adm-set-checks-list"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="adm-set-card-title"><?= svg_icon('refresh-cw') ?> <?= _e('admin_settings.database.wizard_heading') ?></h3>
            </div>

            <div class="card-body">
                <div id="migration-alert" class="alert is-hidden mb-lg"></div>

                <form id="db-migration-form"
                      data-is-docker="<?= !empty($dbData['is_docker']) ? '1' : '0' ?>"
                      data-env-writable="<?= !empty($dbData['env_writable']) ? '1' : '0' ?>">
                    <div class="adm-set-form-grid mb-lg">
                        <div class="form-group mb-none">
                            <label for="target-driver"><?= _e('admin_settings.database.target_driver_label') ?></label>
                            <select id="target-driver" class="form-control" data-no-search="true" required>
                                <option value="sqlsrv"><?= _e('admin_settings.database.target_driver_sqlsrv') ?></option>
                                <option value="pgsql"><?= _e('admin_settings.database.target_driver_pgsql') ?></option>
                                <option value="mysql"><?= _e('admin_settings.database.target_driver_mysql') ?></option>
                            </select>
                        </div>

                        <div class="form-group mb-none">
                            <label for="target-host"><?= _e('admin_settings.database.target_host_label') ?></label>
                            <input type="text" id="target-host" class="form-control" placeholder="<?= _e('admin_settings.database.target_host_placeholder') ?>" required>
                        </div>

                        <div class="form-group mb-none">
                            <label for="target-port"><?= _e('admin_settings.database.target_port_label') ?></label>
                            <input type="number" id="target-port" class="form-control" value="1433" required>
                            <small class="form-hint" id="port-hint"><?= _e('admin_settings.database.target_port_hint') ?></small>
                        </div>

                        <div class="form-group mb-none">
                            <label for="target-database"><?= _e('admin_settings.database.target_database_label') ?></label>
                            <input type="text" id="target-database" class="form-control" value="serviceanker_prod" required>
                            <small class="form-hint"><?= _e('admin_settings.database.target_database_hint') ?></small>
                        </div>

                        <div class="form-group mb-none">
                            <label for="target-username"><?= _e('admin_settings.database.target_username_label') ?></label>
                            <input type="text" id="target-username" class="form-control" placeholder="sa_serviceanker" required>
                            <small class="form-hint"><?= _e('admin_settings.database.target_username_hint') ?></small>
                        </div>

                        <div class="form-group mb-none">
                            <label for="target-password"><?= _e('admin_settings.database.target_password_label') ?></label>
                            <input type="password" id="target-password" class="form-control" required>
                        </div>
                    </div>

                    <div id="sqlsrv-options" class="adm-set-driver-options mb-lg">
                        <strong><?= _e('admin_settings.database.sqlsrv_options_title') ?></strong>
                        <div class="adm-set-radio-row">
                            <label class="radio-inline-label">
                                <input type="checkbox" id="sqlsrv-trust-cert" checked>
                                <span><?= _e('admin_settings.database.sqlsrv_trust_cert') ?></span>
                            </label>
                            <label class="radio-inline-label">
                                <input type="checkbox" id="sqlsrv-encrypt" checked>
                                <span><?= _e('admin_settings.database.sqlsrv_encrypt') ?></span>
                            </label>
                        </div>
                    </div>

                    <div id="pgsql-options" class="adm-set-driver-options mb-lg is-hidden">
                        <strong><?= _e('admin_settings.database.pgsql_options_title') ?></strong>
                        <div class="form-group adm-set-input-medium mb-none mt-lg">
                            <label for="pgsql-ssl-mode"><?= _e('admin_settings.database.pgsql_ssl_mode_label') ?></label>
                            <select id="pgsql-ssl-mode" class="form-control" data-no-search="true">
                                <option value="prefer" selected><?= _e('admin_settings.database.pgsql_ssl_prefer') ?></option>
                                <option value="require"><?= _e('admin_settings.database.pgsql_ssl_require') ?></option>
                                <option value="disable"><?= _e('admin_settings.database.pgsql_ssl_disable') ?></option>
                            </select>
                        </div>
                    </div>

                    <div class="adm-set-mig-actions">
                        <button type="button" id="btn-test-conn" class="btn btn-secondary">
                            <?= svg_icon('plug') ?> <?= _e('admin_settings.database.btn_test_conn') ?>
                        </button>

                        <button type="button" id="btn-start-mig" class="btn btn-primary" disabled>
                            <?= svg_icon('refresh-cw') ?> <?= _e('admin_settings.database.btn_start_mig') ?>
                        </button>

                        <?php if (!empty($dbData['maintenance_mode'])): ?>
                            <button type="button" id="btn-cancel-mig" class="btn btn-outline text-danger">
                                <?= svg_icon('warning') ?> <?= _e('admin_settings.database.btn_cancel_mig') ?>
                            </button>
                        <?php endif; ?>
                    </div>
                </form>

                <div id="migration-progress-card" class="adm-set-mig-progress is-hidden">
                    <div class="flex-between">
                        <strong id="progress-phase-label"><?= _e('admin_settings.database.progress_init') ?></strong>
                        <span id="progress-percent-label" class="text-mono text-bold text-primary">0%</span>
                    </div>

                    <div class="adm-set-progress adm-set-progress-lg mt-lg">
                        <div id="migration-progress-bar" class="adm-set-progress-bar"></div>
                    </div>

                    <div class="flex-between">
                        <span class="adm-set-meta-label mb-none"><?= _e('admin_settings.database.progress_log_label') ?></span>
                        <span id="progress-detail-label" class="text-mono text-muted"><?= _e('admin_settings.database.progress_ready') ?></span>
                    </div>

                    <div id="migration-console-log" class="adm-set-console"></div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($canViewLogs): ?>
        <?php require __DIR__ . '/partials/system_logs_tab.php'; ?>
    <?php endif; ?>
</div>
