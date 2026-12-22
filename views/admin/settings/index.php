<?php
declare(strict_types=1);

/**
 * @var \App\DTOs\Csat\CsatConfigurationDto $config
 * @var \App\DTOs\SslSettingsDto $sslSettings
 * @var array<string, mixed>|null $systemHealth
 * @var array<string, mixed>|null $maintenanceStatus
 * @var array<string, \App\DTOs\Module\ModuleStatusInfoDto> $moduleStatuses
 * @var list<\App\Models\ModuleStateChangeRequest>|null $pendingModuleRequests
 * @var list<\App\Models\ModuleStateChangeRequest>|null $moduleRequestsHistory
 * @var list<array<string, mixed>> $dashboardWidgets
 * @var \App\DTOs\TicketStateMachineConfigDto|array<string, mixed>|null $stateMachineConfig
 * @var array<string, list<string>>|null $itilStaffTransitions
 * @var array<string, list<string>>|null $itilRequesterTransitions
 * @var array<string, list<string>>|null $flexibleStaffTransitions
 * @var array<string, list<string>>|null $flexibleRequesterTransitions
 * @var array<string, mixed>|null $procurementPdfSettings
 * @var array<string, mixed>|null $dbInfo
 * @var object|null $dbHardening
 * @var string|null $techDocHtml
 * @var int|null $techDocSize
 * @var array<string, array<int, array{path: string, filename: string, title: string, size: int}>>|null $docCatalog
 * @var string|null $selectedDoc
 * @var string|null $selectedDocTitle
 * @var int|null $currentUserId
 * @var string $activeTab
 * @var bool|null $isIrmEnabled
 * @var list<\App\Models\OrgPosition>|null $orgPositions
 * @var \App\DTOs\AppearanceSettingsDto|null $appearanceSettings
 * @var list<\App\Enums\ColorScheme>|null $colorSchemeCases
 */
$cert = $sslSettings->certificateDetails;
$health = $systemHealth ?? [];
$moduleStatuses = $moduleStatuses ?? [];
$pendingModuleRequests = $pendingModuleRequests ?? [];
$moduleRequestsHistory = $moduleRequestsHistory ?? [];
$dashboardWidgets = $dashboardWidgets ?? [];
$currentUserId = (int) ($currentUserId ?? 0);
$isIrmEnabled = (bool) ($isIrmEnabled ?? true);
$orgPositions = is_array($orgPositions ?? null) ? $orgPositions : [];
$colorSchemeCases = is_array($colorSchemeCases ?? null) ? $colorSchemeCases : \App\Enums\ColorScheme::cases();
$defaultPrimaryFallback = chr(35) . '2563eb';
$defaultSidebarFallback = chr(35) . '0f172a';
$defaultTextMainFallback = chr(35) . '0f172a';
$defaultTextSidebarFallback = chr(35) . 'f8fafc';
$defaultTextOnPrimaryFallback = chr(35) . 'ffffff';
$activeAppearanceScheme = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->colorScheme
    : \App\Enums\ColorScheme::BLUE;
$customPrimaryVal = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->customPrimaryColor
    : $defaultPrimaryFallback;
$customSidebarVal = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->customSidebarColor
    : $defaultSidebarFallback;
$customTextMainVal = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->customTextMainColor
    : $defaultTextMainFallback;
$customTextSidebarVal = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->customTextSidebarColor
    : $defaultTextSidebarFallback;
$customTextOnPrimaryVal = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->customTextOnPrimaryColor
    : $defaultTextOnPrimaryFallback;
$primaryContrastVal = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->primaryContrastRatio
    : 5.17;
$sidebarContrastVal = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->sidebarContrastRatio
    : 16.51;
$textMainContrastVal = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->textMainContrastRatio
    : 17.75;
$wcagPrimaryOk = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->wcagPrimaryPassed
    : true;
$wcagSidebarOk = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->wcagSidebarPassed
    : true;
$wcagTextMainOk = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->wcagTextMainPassed
    : true;

$smConfig = $stateMachineConfig ?? [];
$itilStaffMap = is_array($itilStaffTransitions ?? null) ? $itilStaffTransitions : [];
$itilReqMap = is_array($itilRequesterTransitions ?? null) ? $itilRequesterTransitions : [];
$flexStaffMap = is_array($flexibleStaffTransitions ?? null) ? $flexibleStaffTransitions : [];
$flexReqMap = is_array($flexibleRequesterTransitions ?? null) ? $flexibleRequesterTransitions : [];

$smMode = ($smConfig instanceof \App\DTOs\TicketStateMachineConfigDto)
    ? $smConfig->mode
    : \App\Enums\StateMachineMode::ITIL;
$smStaffTransitions = ($smConfig instanceof \App\DTOs\TicketStateMachineConfigDto)
    ? $smConfig->staffTransitions
    : $itilStaffMap;
$smRequesterTransitions = ($smConfig instanceof \App\DTOs\TicketStateMachineConfigDto)
    ? $smConfig->requesterTransitions
    : $itilReqMap;
$smReqResolution = ($smConfig instanceof \App\DTOs\TicketStateMachineConfigDto)
    ? $smConfig->requireResolutionSummary
    : true;
$smReqPending = ($smConfig instanceof \App\DTOs\TicketStateMachineConfigDto)
    ? $smConfig->requirePendingComment
    : true;
$smReqReopen = ($smConfig instanceof \App\DTOs\TicketStateMachineConfigDto)
    ? $smConfig->requireReopenComment
    : true;

$maint = $maintenanceStatus ?? [
    'maintenance_active'    => false,
    'is_quiet'              => true,
    'ready_for_maintenance' => false,
    'state'                 => 'inactive',
    'state_label'           => __('admin_settings.maintenance.fallback_state_label'),
    'blockers_count'        => 0,
    'blockers'              => [],
    'workers'               => ['active_count' => 0, 'total_count' => 8, 'items' => []],
    'queues'                => ['in_progress_count' => 0, 'items' => []],
    'cli_processes'         => ['active_count' => 0, 'items' => []],
    'database'              => ['active_count' => 0, 'open_transactions' => 0, 'active_queries' => 0, 'items' => []],
    'ticket_locks'          => ['active_count' => 0, 'items' => []],
    'checked_at'            => format_datetime(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), true),
];

$csrfToken = e(\App\Core\Session::getCsrfToken());
?>
<div class="card mb-lg" id="admin-settings-root" data-admin-settings>
    <div class="card-header flex-between justify-content-end">
        <div class="action-group">
            <a href="/admin/csat" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('admin_settings.settings.header.csat_overview') ?></a>
            <a href="/admin/services" class="btn btn-outline btn-sm"><?= _e('admin_settings.settings.header.services_status') ?></a>
        </div>
    </div>

    <div class="adm-set-tabs" role="tablist">
        <button type="button" class="tab-btn <?= $activeTab === 'system' ? 'active' : '' ?>" data-tab="tab-system">
            <?= svg_icon('server') ?> <?= _e('admin_settings.settings.tabs.system') ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'modules' ? 'active' : '' ?>" data-tab="tab-modules">
            <?= svg_icon('layers') ?> <?= _e('admin_settings.settings.tabs.modules') ?>
            <?php if ($pendingModuleRequests !== []): ?>
                <span class="badge badge-warning"><?= _e('admin_settings.settings.tabs.modules_pending_badge', ['count' => count($pendingModuleRequests)]) ?></span>
            <?php endif; ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'dashboard' ? 'active' : '' ?>" data-tab="tab-dashboard">
            <?= svg_icon('grid') ?> <?= _e('admin_settings.settings.tabs.dashboard') ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'appearance' ? 'active' : '' ?>" data-tab="tab-appearance">
            <?= svg_icon('palette') ?> <?= _e('admin_settings.settings.tabs.appearance') ?>
            <span class="badge <?= $activeAppearanceScheme->isCustom() ? 'badge-primary' : 'badge-neutral' ?>" id="tab-appearance-badge">
                <?= e($activeAppearanceScheme->shortLabel()) ?>
            </span>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'transitions' ? 'active' : '' ?>" data-tab="tab-transitions">
            <?= svg_icon('git-branch') ?> <?= _e('admin_settings.settings.tabs.transitions') ?>
            <span class="badge <?= $smMode->isCustom() ? 'badge-primary' : 'badge-neutral' ?>">
                <?= $smMode->isCustom() ? _e('admin_settings.settings.tabs.transitions_custom_badge') : _e('admin_settings.settings.tabs.transitions_itil_badge') ?>
            </span>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'maintenance' ? 'active' : '' ?>" data-tab="tab-maintenance">
            <?= svg_icon('hourglass') ?> <?= _e('admin_settings.settings.tabs.maintenance') ?>
            <span id="tab-maint-badge" class="badge badge-warning <?= !empty($maint['maintenance_active']) ? '' : 'd-none' ?>"><?= _e('admin_settings.settings.tabs.maintenance_active_badge') ?></span>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'ssl' ? 'active' : '' ?>" data-tab="tab-ssl">
            <?= svg_icon('shield') ?> <?= _e('admin_settings.settings.tabs.ssl') ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'csat' ? 'active' : '' ?>" data-tab="tab-csat">
            <?= svg_icon('check-circle') ?> <?= _e('admin_settings.settings.tabs.csat') ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'procurement' ? 'active' : '' ?>" data-tab="tab-procurement">
            <?= svg_icon('file-text') ?> <?= _e('admin_settings.settings.tabs.procurement') ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'database' ? 'active' : '' ?>" data-tab="tab-database">
            <?= svg_icon('database') ?> <?= _e('admin_settings.settings.tabs.database') ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'documentation' ? 'active' : '' ?>" data-tab="tab-documentation">
            <?= svg_icon('book-open') ?> <?= _e('admin_settings.settings.tabs.documentation') ?>
        </button>
        <?php if (!$isIrmEnabled): ?>
            <button type="button" class="tab-btn <?= $activeTab === 'positions' ? 'active' : '' ?>" data-tab="tab-positions">
                <?= svg_icon('users') ?> <?= _e('admin_settings.settings.tabs.positions') ?>
                <span class="badge badge-neutral"><?= count($orgPositions) ?></span>
            </button>
        <?php endif; ?>
    </div>

    <!-- ======================================================================= -->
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
        /** @var \App\DTOs\LocalizationSettingsDto|null $localizationSettings */
        /** @var array<string, array{manifest: \App\DTOs\LocaleManifestDto, translatedKeys: int, referenceKeys: int, coveragePercent: int}>|null $localeCoverageStats */
        $locCfg   = $localizationSettings ?? null;
        $locStats = is_array($localeCoverageStats ?? null) ? $localeCoverageStats : [];
        ?>
        <?php if ($locCfg !== null && $locStats !== []): ?>
            <div class="card bg-subtle mb-lg" id="system-localization-card">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title"><?= svg_icon('globe') ?> <?= _e('common.localization_admin.card_title') ?></h3>
                    <span class="badge badge-info">
                        <?= _e('common.localization_admin.active_badge', ['count' => count($locCfg->enabledLocales)]) ?>
                    </span>
                </div>
                <div class="card-body">
                    <form method="post" action="/admin/settings/localization" class="form-stack">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                        <div class="grid-two-col">
                            <div class="form-group">
                                <label for="default_locale"><?= _e('common.localization_admin.default_locale_label') ?></label>
                                <select id="default_locale" name="default_locale" class="form-control">
                                    <?php foreach ($locStats as $code => $stat): ?>
                                        <?php $m = $stat['manifest']; ?>
                                        <option value="<?= e($code) ?>"<?= $locCfg->defaultLocale === $code ? ' selected' : '' ?>>
                                            <?= e($m->nativeName) ?> (<?= e(strtoupper($code)) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="form-help"><?= _e('common.localization_admin.default_locale_help') ?></p>
                            </div>

                            <div class="form-group">
                                <label><?= _e('common.localization_admin.enabled_locales_label') ?></label>
                                <div class="locale-checkbox-grid">
                                    <?php foreach ($locStats as $code => $stat): ?>
                                        <?php
                                        $m = $stat['manifest'];
                                        $isChecked = in_array($code, $locCfg->enabledLocales, true);
                                        $isDisabled = $locCfg->isEnabledLocalesEnvLocked;
                                        ?>
                                        <label class="locale-checkbox-card">
                                            <input
                                                type="checkbox"
                                                name="enabled_locales[]"
                                                value="<?= e($code) ?>"
                                                <?= $isChecked ? 'checked' : '' ?>
                                                <?= $isDisabled ? 'disabled' : '' ?>
                                            >
                                            <span class="locale-checkbox-meta">
                                                <strong><?= e($m->nativeName) ?></strong>
                                                <span class="text-mono text-muted"><?= e(strtoupper($code)) ?></span>
                                            </span>
                                            <span class="locale-checkbox-badges">
                                                <span class="badge <?= $stat['coveragePercent'] >= 100 ? 'badge-success' : 'badge-warning' ?>">
                                                    <?= _e('common.localization_admin.coverage_badge', ['percent' => $stat['coveragePercent']]) ?>
                                                </span>
                                                <span class="badge badge-neutral">
                                                    <?= $m->strict ? _e('common.localization_admin.strict_badge') : _e('common.localization_admin.community_badge') ?>
                                                </span>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($locCfg->isEnabledLocalesEnvLocked): ?>
                                    <p class="form-help"><?= _e('common.localization_admin.enabled_locales_env_note') ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="proc-email-checkbox-row">
                                <input type="hidden" name="detect_browser_locale" value="0">
                                <input type="checkbox" name="detect_browser_locale" value="1"<?= $locCfg->detectBrowserLocale ? ' checked' : '' ?>>
                                <span><?= _e('common.localization_admin.detect_browser_label') ?></span>
                            </label>
                            <p class="form-help"><?= _e('common.localization_admin.detect_browser_help') ?></p>
                        </div>

                        <div class="flex-end">
                            <button type="submit" class="btn btn-primary">
                                <?= svg_icon('check') ?> <?= _e('common.localization_admin.save_btn') ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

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
                    <div class="alert alert-warning mt-lg mb-0">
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
                    <div class="adm-set-fs-panel" id="system-health-storage-writable-panel">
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
                            <table class="table table-hover mb-0">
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
                    </div>

                    <div class="adm-set-fs-panel" id="system-health-filesystem-hardening-panel">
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
                                <table class="table table-hover mb-0">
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
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($unwritableStoragePaths !== []): ?>
                    <div class="alert alert-danger mt-md mb-0">
                        <strong><?= _e('admin_settings.system.storage_unwritable_prefix') ?></strong> <?= _e('admin_settings.system.storage_unwritable_before') ?> <code>storage/</code> <?= _e('admin_settings.system.storage_unwritable_middle') ?> <code>chown</code> / <code>chmod</code> <?= _e('admin_settings.system.storage_unwritable_or') ?> <code>icacls</code>).
                    </div>
                <?php endif; ?>

                <?php if ($hardeningStatus === 'warning' && $writableProtectedPaths !== []): ?>
                    <div class="alert alert-warning mt-md mb-0">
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

        <div class="card bg-subtle mb-lg">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('package') ?> <?= _e('admin_settings.system.extensions_heading') ?></h3>
                <?php if ($health['extensions']['all_required_loaded'] ?? false): ?>
                    <span class="badge badge-success"><?= _e('admin_settings.system.extensions_complete') ?></span>
                <?php else: ?>
                    <span class="badge badge-danger"><?= _e('admin_settings.system.extensions_missing') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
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
                                    <td class="text-mono fw-bold"><?= e((string) $ext['name']) ?></td>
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
                                <small class="text-warning fw-bold"><?= _e('admin_settings.system.db_migrations_pending', ['count' => (int) $db['pending_migrations']]) ?></small>
                            <?php else: ?>
                                <small class="text-success fw-bold"><?= _e('admin_settings.system.db_migrations_up_to_date') ?></small>
                            <?php endif; ?>
                        </div>

                        <div>
                            <div class="adm-set-meta-label"><?= _e('admin_settings.system.db_charset_collation') ?></div>
                            <div class="adm-set-meta-value text-mono"><?= e((string) ($db['charset'] ?? 'utf8mb4')) ?></div>
                            <small class="text-muted"><?= e((string) ($db['collation'] ?? 'utf8mb4_unicode_ci')) ?></small>
                        </div>
                    </div>

                    <?php if (!empty($db['recommendation'])): ?>
                        <div class="alert alert-warning mt-lg mb-0">
                            <strong><?= _e('admin_settings.system.recommendation_prefix') ?></strong> <?= e((string) $db['recommendation']) ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="alert alert-danger mb-0">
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
                    <p class="text-muted mb-0">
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
                            | <span class="text-danger fw-bold"><?= _e('admin_settings.system.queues_failed', ['count' => (int) $queues['mail_failed']]) ?></span>
                        <?php endif; ?>
                    </div>
                    <div>
                        <?= _e('admin_settings.system.queues_webhook_label') ?> <strong><?= (int) ($queues['webhook_queued'] ?? 0) ?></strong> <?= _e('admin_settings.system.queues_waiting_suffix') ?>
                        <?php if ((int) ($queues['webhook_failed'] ?? 0) > 0): ?>
                            | <span class="text-danger fw-bold"><?= _e('admin_settings.system.queues_failed', ['count' => (int) $queues['webhook_failed']]) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 2: MODULE & FUNKTIONEN                                              -->
    <!-- ======================================================================= -->
    <div id="tab-modules" class="tab-content adm-set-panel <?= $activeTab === 'modules' ? 'active' : '' ?>">
        <?php if ($pendingModuleRequests !== []): ?>
            <div class="card adm-set-card-warning mb-lg">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title text-warning">
                        <?= svg_icon('hourglass') ?>
                        <?= _e('admin_settings.modules.pending_heading', ['count' => count($pendingModuleRequests)]) ?>
                    </h3>
                    <span class="badge badge-warning"><?= _e('admin_settings.modules.second_eye_required') ?></span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th><?= _e('admin_settings.modules.col_module') ?></th>
                                    <th><?= _e('admin_settings.modules.col_target_state') ?></th>
                                    <th><?= _e('admin_settings.modules.col_requester') ?></th>
                                    <th><?= _e('admin_settings.modules.col_reason') ?></th>
                                    <th><?= _e('admin_settings.modules.col_timestamp_utc') ?></th>
                                    <th class="text-right"><?= _e('admin_settings.modules.col_review') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pendingModuleRequests as $req): ?>
                                    <?php $isSelf = ($currentUserId === $req->requestedByUserId); ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($req->module->label()) ?></strong>
                                            <div class="text-muted text-mono"><?= e($req->module->value) ?></div>
                                        </td>
                                        <td>
                                            <?php if ($req->requestedState): ?>
                                                <span class="badge badge-success"><?= _e('admin_settings.common.activate') ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-danger"><?= _e('admin_settings.common.deactivate') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?= e($req->requesterName ?? __('admin_settings.common.user_fallback', ['id' => (int) $req->requestedByUserId])) ?>
                                            <?php if ($isSelf): ?>
                                                <span class="badge badge-neutral"><?= _e('admin_settings.modules.your_request_badge') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="adm-set-reason-cell">
                                            &bdquo;<?= e($req->reason) ?>&ldquo;
                                        </td>
                                        <td class="text-mono">
                                            <?= e(format_datetime($req->createdAt)) ?>
                                        </td>
                                        <td class="text-right">
                                            <?php if ($isSelf): ?>
                                                <span class="badge badge-neutral" title="<?= _e('admin_settings.modules.no_self_approval_title') ?>">
                                                    <?= _e('admin_settings.modules.no_self_approval_badge') ?>
                                                </span>
                                            <?php else: ?>
                                                <div class="action-group">
                                                    <form method="POST" action="/admin/settings/modules/review" class="inline-form"
                                                          data-confirm="<?= _e('admin_settings.modules.approve_confirm') ?>"
                                                          data-confirm-title="<?= _e('admin_settings.modules.approve_confirm_title') ?>"
                                                          data-confirm-type="primary"
                                                          data-confirm-btn="<?= _e('admin_settings.modules.approve_btn') ?>">
                                                        <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">
                                                        <input type="hidden" name="request_id" value="<?= (int) $req->id ?>">
                                                        <input type="hidden" name="decision" value="approve">
                                                        <button type="submit" class="btn btn-sm btn-secondary">
                                                            <?= svg_icon('check-circle') ?> <?= _e('admin_settings.modules.approve_btn') ?>
                                                        </button>
                                                    </form>
                                                    <button type="button" class="btn btn-sm btn-outline text-danger" data-adm-toggle="reject-form-<?= (int) $req->id ?>">
                                                        <?= _e('admin_settings.modules.reject_btn') ?>
                                                    </button>
                                                </div>
                                                <div id="reject-form-<?= (int) $req->id ?>" class="adm-set-inline-drawer d-none">
                                                    <form method="POST" action="/admin/settings/modules/review">
                                                        <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">
                                                        <input type="hidden" name="request_id" value="<?= (int) $req->id ?>">
                                                        <input type="hidden" name="decision" value="reject">
                                                        <div class="adm-set-inline-drawer-row">
                                                            <input type="text" name="review_note" class="form-control form-control-sm" placeholder="<?= _e('admin_settings.modules.reject_note_placeholder') ?>">
                                                            <button type="submit" class="btn btn-sm btn-danger"><?= _e('admin_settings.modules.reject_confirm_btn') ?></button>
                                                        </div>
                                                    </form>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="card mb-lg">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('layers') ?> <?= _e('admin_settings.modules.installed_heading') ?></h3>
                <span class="badge badge-neutral"><?= _e('admin_settings.modules.installed_count_badge', ['count' => count($moduleStatuses)]) ?></span>
            </div>

            <div class="card-body">
                <div class="adm-set-stack">
                    <?php foreach ($moduleStatuses as $item): ?>
                        <?php
                        $mEnum = $item->module;
                        $isActive = $item->effectiveEnabled ?? $item->isEnabled;
                        $isLocked = $item->isEnvOverridden;
                        $isPending = $item->isPendingChange ?? $item->hasPendingRequest;
                        ?>
                        <div class="adm-set-module-item <?= $isActive ? '' : 'is-inactive' ?>">
                            <div class="adm-set-module-row">
                                <div class="adm-set-module-info">
                                    <div class="adm-set-title-group">
                                        <strong><?= e($mEnum->label()) ?></strong>
                                        <code><?= e($mEnum->value) ?></code>

                                        <?php if ($isActive): ?>
                                            <span class="badge badge-success"><?= _e('admin_settings.common.active') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-danger"><?= _e('admin_settings.common.inactive') ?></span>
                                        <?php endif; ?>

                                        <?php if ($isLocked): ?>
                                            <span class="badge badge-info" title="<?= _e('admin_settings.modules.env_locked_title', ['env_key' => $mEnum->envKey()]) ?>"><?= _e('admin_settings.modules.env_locked_badge') ?></span>
                                        <?php endif; ?>

                                        <?php if ($isPending): ?>
                                            <span class="badge badge-warning"><?= _e('admin_settings.modules.pending_approval_badge') ?></span>
                                        <?php endif; ?>
                                    </div>

                                    <p class="adm-set-module-desc">
                                        <?= e($mEnum->description()) ?>
                                    </p>

                                    <?php if ($mEnum === \App\Enums\SystemModule::TICKETING && !$isActive): ?>
                                        <div class="adm-set-module-warn">
                                            <?= svg_icon('warning') ?>
                                            <span><?= _e('admin_settings.modules.ticketing_inactive_before') ?><code>/orders</code><?= _e('admin_settings.modules.ticketing_inactive_after') ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="action-group">
                                    <a href="/documentation/admin?doc=<?= urlencode($mEnum->userManualDocPath()) ?>" class="btn btn-sm btn-outline" title="<?= _e('admin_settings.modules.user_manual_title', ['module' => $mEnum->label()]) ?>">
                                        <?= svg_icon('book-open') ?> <?= _e('admin_settings.modules.user_manual_btn') ?>
                                    </a>
                                    <a href="/documentation/admin?doc=<?= urlencode($mEnum->adminManualDocPath()) ?>" class="btn btn-sm btn-outline" title="<?= _e('admin_settings.modules.admin_manual_title', ['module' => $mEnum->label()]) ?>">
                                        <?= svg_icon('settings') ?> <?= _e('admin_settings.modules.admin_manual_btn') ?>
                                    </a>
                                    <?php if ($isLocked): ?>
                                        <button type="button" class="btn btn-sm btn-outline" disabled title="<?= _e('admin_settings.modules.env_locked_btn_title', ['env_key' => $mEnum->envKey()]) ?>">
                                            <?= svg_icon('lock') ?> <?= _e('admin_settings.modules.env_locked_btn') ?>
                                        </button>
                                    <?php elseif ($isPending): ?>
                                        <button type="button" class="btn btn-sm btn-outline" disabled>
                                            <?= svg_icon('hourglass') ?> <?= _e('admin_settings.modules.request_in_review_btn') ?>
                                        </button>
                                    <?php elseif ($isActive): ?>
                                        <button type="button" class="btn btn-sm btn-outline text-danger" data-adm-toggle="req-box-<?= e($mEnum->value) ?>">
                                            <?= _e('admin_settings.modules.request_disable_btn') ?>
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-secondary" data-adm-toggle="req-box-<?= e($mEnum->value) ?>">
                                            <?= _e('admin_settings.modules.request_enable_btn') ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php if (!$isLocked && !$isPending): ?>
                                <div id="req-box-<?= e($mEnum->value) ?>" class="adm-set-req-drawer d-none">
                                    <form method="POST" action="/admin/settings/modules/request">
                                        <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">
                                        <input type="hidden" name="module" value="<?= e($mEnum->value) ?>">
                                        <input type="hidden" name="requested_state" value="<?= $isActive ? '0' : '1' ?>">

                                        <div class="adm-set-req-drawer-inner">
                                            <label for="reason-<?= e($mEnum->value) ?>">
                                                <?= $isActive ? _e('admin_settings.modules.reason_disable_label') : _e('admin_settings.modules.reason_enable_label') ?>
                                            </label>
                                            <div class="adm-set-req-input-row">
                                                <input type="text" id="reason-<?= e($mEnum->value) ?>" name="reason" class="form-control" required minlength="10" placeholder="<?= _e('admin_settings.modules.reason_placeholder') ?>">
                                                <button type="submit" class="btn <?= $isActive ? 'btn-danger' : 'btn-secondary' ?>">
                                                    <?= _e('admin_settings.modules.submit_request_btn') ?>
                                                </button>
                                            </div>
                                            <small class="form-hint">
                                                <?= _e('admin_settings.modules.reason_hint') ?>
                                            </small>
                                        </div>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="adm-set-card-title"><?= svg_icon('clipboard') ?> <?= _e('admin_settings.modules.history_heading') ?></h3>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th><?= _e('admin_settings.modules.history_col_id') ?></th>
                                <th><?= _e('admin_settings.modules.col_module') ?></th>
                                <th><?= _e('admin_settings.modules.history_col_target') ?></th>
                                <th><?= _e('admin_settings.modules.col_requester') ?></th>
                                <th><?= _e('admin_settings.modules.col_reason') ?></th>
                                <th><?= _e('admin_settings.common.status') ?></th>
                                <th><?= _e('admin_settings.modules.history_col_reviewer') ?></th>
                                <th><?= _e('admin_settings.modules.history_col_reviewed_at') ?></th>
                                <th><?= _e('admin_settings.modules.history_col_note') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($moduleRequestsHistory === []): ?>
                                <tr>
                                    <td colspan="9" class="empty-cell text-center text-muted">
                                        <?= _e('admin_settings.modules.history_empty') ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($moduleRequestsHistory as $h): ?>
                                    <tr>
                                        <td class="text-mono">#<?= (int) $h->id ?></td>
                                        <td><strong><?= e($h->module->label()) ?></strong></td>
                                        <td>
                                            <?php if ($h->requestedState): ?>
                                                <span class="badge badge-success"><?= _e('admin_settings.common.activate') ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-danger"><?= _e('admin_settings.common.deactivate') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= e($h->requesterName ?? __('admin_settings.common.user_fallback', ['id' => (int) $h->requestedByUserId])) ?></td>
                                        <td class="adm-set-reason-cell"><?= e($h->reason) ?></td>
                                        <td>
                                            <?php if ($h->status === \App\Enums\ModuleRequestStatus::PENDING): ?>
                                                <span class="badge badge-warning"><?= _e('admin_settings.modules.status_pending') ?></span>
                                            <?php elseif ($h->status === \App\Enums\ModuleRequestStatus::APPROVED): ?>
                                                <span class="badge badge-success"><?= _e('admin_settings.modules.status_approved') ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-danger"><?= _e('admin_settings.modules.status_rejected') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= $h->reviewerName ? e($h->reviewerName) : ($h->reviewedByUserId ? _e('admin_settings.common.user_fallback', ['id' => (int) $h->reviewedByUserId]) : '&ndash;') ?></td>
                                        <td class="text-mono"><?= $h->reviewedAt ? e(format_datetime($h->reviewedAt)) : '&ndash;' ?></td>
                                        <td class="adm-set-reason-cell"><?= ($h->reviewComment ?? $h->reviewNote) ? e((string) ($h->reviewComment ?? $h->reviewNote)) : '&ndash;' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 3: STARTSEITE & WIDGETS                                             -->
    <!-- ======================================================================= -->
    <div id="tab-dashboard" class="tab-content adm-set-panel <?= $activeTab === 'dashboard' ? 'active' : '' ?>">
        <form method="POST" action="/admin/settings/dashboard">
            <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

            <div class="adm-set-stack mb-lg">
                <?php foreach ($dashboardWidgets as $w): ?>
                    <?php
                    $wKey = (string) ($w['key'] ?? '');
                    $wEnabled = !empty($w['enabled']);
                    $reqModule = $w['required_module'] ?? null;
                    ?>
                    <div class="adm-set-widget-item">
                        <div class="adm-set-widget-left">
                            <input type="checkbox" name="widgets[<?= e($wKey) ?>]" value="1" id="w-<?= e($wKey) ?>" <?= $wEnabled ? 'checked' : '' ?>>
                            <div>
                                <label for="w-<?= e($wKey) ?>" class="adm-set-widget-label">
                                    <?= e((string) ($w['label'] ?? '')) ?>
                                </label>
                                <p class="adm-set-widget-desc">
                                    <?= e((string) ($w['description'] ?? '')) ?>
                                </p>
                                <div>
                                    <?php if ($reqModule instanceof \App\Enums\SystemModule): ?>
                                        <?php if (empty($w['is_module_active'])): ?>
                                            <span class="badge badge-danger">
                                                <?= svg_icon('warning') ?> <?= _e('admin_settings.dashboard.module_inactive_badge', ['module' => $reqModule->label()]) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="badge badge-success">
                                                <?= svg_icon('check') ?> <?= _e('admin_settings.common.module_active_badge', ['module' => $reqModule->label()]) ?>
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">
                                            <?= _e('admin_settings.common.base_component') ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div>
                            <span class="badge <?= $wEnabled ? 'badge-primary' : 'badge-neutral' ?>">
                                <?= $wEnabled ? _e('admin_settings.dashboard.state_on') : _e('admin_settings.dashboard.state_off') ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="form-actions-end">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check-circle') ?> <?= _e('admin_settings.dashboard.save_btn') ?>
                </button>
            </div>
        </form>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 3B: ERSCHEINUNGSBILD & GLOBALES FARBSCHEMA (F-062)                  -->
    <!-- ======================================================================= -->
    <div id="tab-appearance" class="tab-content adm-set-panel <?= $activeTab === 'appearance' ? 'active' : '' ?>">
        <div class="adm-set-toolbar-bar mb-lg">
            <div class="adm-set-title-group">
                <h3 class="adm-set-card-title"><?= svg_icon('palette') ?> <?= _e('admin_settings.appearance.heading') ?></h3>
                <span class="badge badge-primary" id="appearance-active-scheme-badge">
                    <?= e($activeAppearanceScheme->label()) ?>
                </span>
            </div>
            <div class="action-group">
                <button type="button" class="btn btn-outline btn-sm" id="btn-reset-appearance-preview"
                        data-saved-scheme="<?= e($activeAppearanceScheme->value) ?>"
                        data-saved-primary="<?= e($customPrimaryVal) ?>"
                        data-saved-sidebar="<?= e($customSidebarVal) ?>"
                        data-saved-text-main="<?= e($customTextMainVal) ?>"
                        data-saved-text-sidebar="<?= e($customTextSidebarVal) ?>"
                        data-saved-text-on-primary="<?= e($customTextOnPrimaryVal) ?>"
                        data-default-primary="<?= e($defaultPrimaryFallback) ?>"
                        data-default-sidebar="<?= e($defaultSidebarFallback) ?>"
                        data-default-text-main="<?= e($defaultTextMainFallback) ?>"
                        data-default-text-sidebar="<?= e($defaultTextSidebarFallback) ?>"
                        data-default-text-on-primary="<?= e($defaultTextOnPrimaryFallback) ?>">
                    <?= svg_icon('rotate-ccw') ?> <?= _e('admin_settings.appearance.reset_preview_btn') ?>
                </button>
            </div>
        </div>

        <form method="POST" action="/admin/settings/appearance" id="form-appearance-settings">
            <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

            <div class="scheme-palette-grid" role="radiogroup" aria-label="<?= _e('admin_settings.appearance.radiogroup_aria') ?>">
                <?php foreach ($colorSchemeCases as $schemeCase): ?>
                    <?php
                    $isSelected = $activeAppearanceScheme === $schemeCase;
                    $schemeKey = $schemeCase->value;
                    $defaults = $schemeCase->defaultColors();
                    ?>
                    <label class="scheme-palette-card <?= $isSelected ? 'is-selected' : '' ?>"
                           for="scheme-radio-<?= e($schemeKey) ?>"
                           data-scheme-card="<?= e($schemeKey) ?>"
                           data-scheme-primary="<?= e($defaults['primary_light']) ?>"
                           data-scheme-sidebar="<?= e($defaults['sidebar_bg']) ?>"
                           data-scheme-text-main="<?= e($defaults['text_main']) ?>"
                           data-scheme-text-sidebar="<?= e($defaults['text_sidebar']) ?>"
                           data-scheme-text-on-primary="<?= e($defaults['text_on_primary']) ?>">
                        <div>
                            <div class="scheme-palette-card-head">
                                <span class="scheme-palette-card-title">
                                    <input type="radio"
                                           name="color_scheme"
                                           id="scheme-radio-<?= e($schemeKey) ?>"
                                           value="<?= e($schemeKey) ?>"
                                           class="scheme-radio-input"
                                           <?= $isSelected ? 'checked' : '' ?>>
                                    <span><?= e($schemeCase->label()) ?></span>
                                </span>
                                <?php if ($schemeCase === \App\Enums\ColorScheme::BLUE): ?>
                                    <span class="badge badge-neutral"><?= _e('admin_settings.common.standard') ?></span>
                                <?php elseif ($schemeCase->isCustom()): ?>
                                    <span class="badge badge-primary"><?= _e('admin_settings.appearance.badge_color_picker') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-success"><?= _e('admin_settings.appearance.badge_wcag_aa') ?></span>
                                <?php endif; ?>
                            </div>
                            <p class="scheme-palette-card-desc"><?= e($schemeCase->description()) ?></p>
                        </div>

                        <div class="scheme-swatch-preview" aria-hidden="true">
                            <div class="scheme-swatch-sidebar swatch-sidebar-<?= e($schemeKey) ?>">
                                <?= _e('admin_settings.appearance.swatch_navigation') ?>
                            </div>
                            <div class="scheme-swatch-main">
                                <span class="scheme-swatch-aa swatch-text-<?= e($schemeKey) ?>" title="<?= _e('admin_settings.appearance.swatch_typography_title') ?>"><?= _e('admin_settings.appearance.swatch_aa_text') ?></span>
                                <div class="scheme-swatch-lines">
                                    <span class="scheme-swatch-line"></span>
                                    <span class="scheme-swatch-line is-short"></span>
                                </div>
                                <span class="scheme-swatch-pill swatch-primary-<?= e($schemeKey) ?>">
                                    <?= _e('admin_settings.appearance.swatch_action') ?>
                                </span>
                            </div>
                        </div>
                    </label>
                <?php endforeach; ?>
            </div>

            <div id="custom-color-scheme-panel" class="scheme-custom-panel <?= $activeAppearanceScheme->isCustom() ? '' : 'd-none' ?>">
                <div class="flex-between mb-md">
                    <h4 class="m-0"><?= svg_icon('sliders') ?> <?= _e('admin_settings.appearance.custom_heading') ?></h4>
                    <div class="action-group">
                        <button type="button" class="btn btn-outline btn-sm" id="btn-auto-tune-text-colors"
                                title="<?= _e('admin_settings.appearance.auto_tune_title') ?>">
                            <?= svg_icon('zap') ?> <?= _e('admin_settings.appearance.auto_tune_btn') ?>
                        </button>
                        <button type="button" class="btn btn-outline btn-sm" id="btn-custom-colors-default">
                            <?= svg_icon('rotate-ccw') ?> <?= _e('admin_settings.appearance.load_defaults_btn') ?>
                        </button>
                    </div>
                </div>

                <div class="grid-two-col mb-md">
                    <div class="form-group mb-0">
                        <label for="custom-primary-hex"><?= _e('admin_settings.appearance.primary_label') ?></label>
                        <div class="scheme-color-picker-group">
                            <input type="color"
                                   id="custom-primary-picker"
                                   class="scheme-color-input-native"
                                   value="<?= e($customPrimaryVal) ?>"
                                   aria-label="<?= _e('admin_settings.appearance.primary_picker_aria') ?>">
                            <input type="text"
                                   id="custom-primary-hex"
                                   name="custom_primary_color"
                                   class="form-control text-mono"
                                   value="<?= e($customPrimaryVal) ?>"
                                   maxlength="7"
                                   pattern="^#[0-9a-fA-F]{6}$"
                                   required>
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label for="custom-sidebar-hex"><?= _e('admin_settings.appearance.sidebar_label') ?></label>
                        <div class="scheme-color-picker-group">
                            <input type="color"
                                   id="custom-sidebar-picker"
                                   class="scheme-color-input-native"
                                   value="<?= e($customSidebarVal) ?>"
                                   aria-label="<?= _e('admin_settings.appearance.sidebar_picker_aria') ?>">
                            <input type="text"
                                   id="custom-sidebar-hex"
                                   name="custom_sidebar_color"
                                   class="form-control text-mono"
                                   value="<?= e($customSidebarVal) ?>"
                                   maxlength="7"
                                   pattern="^#[0-9a-fA-F]{6}$"
                                   required>
                        </div>
                    </div>
                </div>

                <div class="scheme-typography-grid">
                    <div class="form-group mb-0">
                        <label for="custom-text-main-hex"><?= _e('admin_settings.appearance.text_main_label') ?></label>
                        <div class="scheme-color-picker-group">
                            <input type="color"
                                   id="custom-text-main-picker"
                                   class="scheme-color-input-native"
                                   value="<?= e($customTextMainVal) ?>"
                                   aria-label="<?= _e('admin_settings.appearance.text_main_picker_aria') ?>">
                            <input type="text"
                                   id="custom-text-main-hex"
                                   name="custom_text_main_color"
                                   class="form-control text-mono"
                                   value="<?= e($customTextMainVal) ?>"
                                   maxlength="7"
                                   pattern="^#[0-9a-fA-F]{6}$"
                                   required>
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label for="custom-text-sidebar-hex"><?= _e('admin_settings.appearance.text_sidebar_label') ?></label>
                        <div class="scheme-color-picker-group">
                            <input type="color"
                                   id="custom-text-sidebar-picker"
                                   class="scheme-color-input-native"
                                   value="<?= e($customTextSidebarVal) ?>"
                                   aria-label="<?= _e('admin_settings.appearance.text_sidebar_picker_aria') ?>">
                            <input type="text"
                                   id="custom-text-sidebar-hex"
                                   name="custom_text_sidebar_color"
                                   class="form-control text-mono"
                                   value="<?= e($customTextSidebarVal) ?>"
                                   maxlength="7"
                                   pattern="^#[0-9a-fA-F]{6}$"
                                   required>
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label for="custom-text-on-primary-hex"><?= _e('admin_settings.appearance.text_on_primary_label') ?></label>
                        <div class="scheme-color-picker-group">
                            <input type="color"
                                   id="custom-text-on-primary-picker"
                                   class="scheme-color-input-native"
                                   value="<?= e($customTextOnPrimaryVal) ?>"
                                   aria-label="<?= _e('admin_settings.appearance.text_on_primary_picker_aria') ?>">
                            <input type="text"
                                   id="custom-text-on-primary-hex"
                                   name="custom_text_on_primary_color"
                                   class="form-control text-mono"
                                   value="<?= e($customTextOnPrimaryVal) ?>"
                                   maxlength="7"
                                   pattern="^#[0-9a-fA-F]{6}$"
                                   required>
                        </div>
                    </div>
                </div>

                <div class="scheme-wcag-grid">
                    <div class="scheme-wcag-box">
                        <div>
                            <div class="text-xs text-muted"><?= _e('admin_settings.appearance.wcag_text_main_label') ?></div>
                            <strong class="text-mono" id="wcag-text-main-ratio-label"><?= _e('admin_settings.appearance.wcag_ratio', ['ratio' => format_number($textMainContrastVal, 2)]) ?></strong>
                        </div>
                        <span class="badge <?= $wcagTextMainOk ? 'badge-success' : 'badge-warning' ?>" id="wcag-text-main-badge">
                            <?= $wcagTextMainOk ? _e('admin_settings.appearance.wcag_passed') : _e('admin_settings.appearance.wcag_check') ?>
                        </span>
                    </div>

                    <div class="scheme-wcag-box">
                        <div>
                            <div class="text-xs text-muted"><?= _e('admin_settings.appearance.wcag_sidebar_label') ?></div>
                            <strong class="text-mono" id="wcag-sidebar-ratio-label"><?= _e('admin_settings.appearance.wcag_ratio', ['ratio' => format_number($sidebarContrastVal, 2)]) ?></strong>
                        </div>
                        <span class="badge <?= $wcagSidebarOk ? 'badge-success' : 'badge-warning' ?>" id="wcag-sidebar-badge">
                            <?= $wcagSidebarOk ? _e('admin_settings.appearance.wcag_passed') : _e('admin_settings.appearance.wcag_check') ?>
                        </span>
                    </div>

                    <div class="scheme-wcag-box">
                        <div>
                            <div class="text-xs text-muted"><?= _e('admin_settings.appearance.wcag_primary_label') ?></div>
                            <strong class="text-mono" id="wcag-primary-ratio-label"><?= _e('admin_settings.appearance.wcag_ratio', ['ratio' => format_number($primaryContrastVal, 2)]) ?></strong>
                        </div>
                        <span class="badge <?= $wcagPrimaryOk ? 'badge-success' : 'badge-warning' ?>" id="wcag-primary-badge">
                            <?= $wcagPrimaryOk ? _e('admin_settings.appearance.wcag_passed') : _e('admin_settings.appearance.wcag_check') ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="card bg-subtle mb-lg">
                <div class="card-body flex-between">
                    <div>
                        <strong><?= _e('admin_settings.appearance.theme_interplay_title') ?></strong>
                        <p class="text-muted text-sm mb-0">
                            <?= _e('admin_settings.appearance.theme_interplay_desc') ?>
                        </p>
                    </div>
                    <div class="theme-switcher-group" role="group" aria-label="<?= _e('admin_settings.appearance.theme_switcher_aria') ?>">
                        <button type="button" class="theme-switcher-btn" data-theme-set="system" aria-pressed="false">
                            <?= svg_icon('workstation') ?>
                            <span><?= _e('admin_settings.appearance.theme_system') ?></span>
                        </button>
                        <button type="button" class="theme-switcher-btn" data-theme-set="light" aria-pressed="false">
                            <?= svg_icon('sun') ?>
                            <span><?= _e('admin_settings.appearance.theme_light') ?></span>
                        </button>
                        <button type="button" class="theme-switcher-btn" data-theme-set="dark" aria-pressed="false">
                            <?= svg_icon('moon') ?>
                            <span><?= _e('admin_settings.appearance.theme_dark') ?></span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="form-actions-end">
                <button type="submit" class="btn btn-primary" id="btn-save-appearance">
                    <?= svg_icon('check-circle') ?> <?= _e('admin_settings.appearance.save_btn') ?>
                </button>
            </div>
        </form>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 4: KONFIGURIERBARE TICKET-STATUSÜBERGÄNGE                           -->
    <!-- ======================================================================= -->
    <div id="tab-transitions" class="tab-content adm-set-panel <?= $activeTab === 'transitions' ? 'active' : '' ?>">
        <?php
        $allTicketStatuses = \App\Enums\TicketStatus::cases();
        $isCustomMode = $smMode === \App\Enums\StateMachineMode::CUSTOM;
        ?>

        <div class="adm-set-toolbar-bar mb-lg">
            <div class="adm-set-title-group">
                <h3 class="adm-set-card-title"><?= svg_icon('git-branch') ?> <?= _e('admin_settings.transitions.heading') ?></h3>
                <span class="badge <?= $isCustomMode ? 'badge-primary' : 'badge-success' ?>">
                    <?= e($smMode->label()) ?>
                </span>
            </div>
            <form method="post" action="/admin/settings/transitions/reset" class="inline-form"
                  data-confirm="<?= _e('admin_settings.transitions.reset_confirm') ?>"
                  data-confirm-title="<?= _e('admin_settings.transitions.reset_confirm_title') ?>"
                  data-confirm-type="warning"
                  data-confirm-btn="<?= _e('admin_settings.common.reset') ?>">
                <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">
                <button type="submit" class="btn btn-outline btn-sm">
                    <?= svg_icon('rotate-ccw') ?> <?= _e('admin_settings.transitions.reset_btn') ?>
                </button>
            </form>
        </div>

        <form method="post" action="/admin/settings/transitions" id="form-state-machine-settings"
              data-preset-itil-staff="<?= e((string) json_encode($itilStaffMap)) ?>"
              data-preset-itil-req="<?= e((string) json_encode($itilReqMap)) ?>"
              data-preset-flex-staff="<?= e((string) json_encode($flexStaffMap)) ?>"
              data-preset-flex-req="<?= e((string) json_encode($flexReqMap)) ?>">
            <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

            <div class="grid-two-col mb-lg">
                <label class="card adm-set-mode-card <?= !$isCustomMode ? 'is-selected' : '' ?>" id="card-mode-itil">
                    <input type="radio" name="mode" value="itil" <?= !$isCustomMode ? 'checked' : '' ?>>
                    <div>
                        <div class="adm-set-mode-title"><?= _e('admin_settings.transitions.mode_itil_title') ?></div>
                        <div class="adm-set-mode-desc">
                            <?= _e('admin_settings.transitions.mode_itil_desc') ?>
                        </div>
                    </div>
                </label>

                <label class="card adm-set-mode-card <?= $isCustomMode ? 'is-selected' : '' ?>" id="card-mode-custom">
                    <input type="radio" name="mode" value="custom" <?= $isCustomMode ? 'checked' : '' ?>>
                    <div>
                        <div class="adm-set-mode-title"><?= _e('admin_settings.transitions.mode_custom_title') ?></div>
                        <div class="adm-set-mode-desc">
                            <?= _e('admin_settings.transitions.mode_custom_desc') ?>
                        </div>
                    </div>
                </label>
            </div>

            <div class="adm-set-toolbar-bar mb-lg">
                <div>
                    <strong><?= _e('admin_settings.transitions.presets_label') ?></strong>
                    <span class="text-muted"><?= _e('admin_settings.transitions.presets_hint') ?></span>
                </div>
                <div class="action-group">
                    <button type="button" class="btn btn-outline btn-sm" data-sm-preset="flexible">
                        <?= svg_icon('zap') ?> <?= _e('admin_settings.transitions.preset_flexible_btn') ?>
                    </button>
                    <button type="button" class="btn btn-outline btn-sm" data-sm-preset="itil">
                        <?= svg_icon('check-circle') ?> <?= _e('admin_settings.transitions.preset_itil_btn') ?>
                    </button>
                </div>
            </div>

            <div class="card mb-lg">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title"><?= _e('admin_settings.transitions.staff_matrix_heading') ?></h3>
                    <span class="badge badge-info" id="matrix-mode-hint-badge">
                        <?= $isCustomMode ? _e('admin_settings.transitions.matrix_mode_custom') : _e('admin_settings.transitions.matrix_mode_itil') ?>
                    </span>
                </div>

                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table adm-set-matrix-table mb-0">
                            <thead>
                                <tr>
                                    <th><?= _e('admin_settings.transitions.matrix_from') ?> <?= svg_icon('arrow-down') ?> / <?= _e('admin_settings.transitions.matrix_to') ?> <?= svg_icon('arrow-right') ?></th>
                                    <?php foreach ($allTicketStatuses as $toStatus): ?>
                                        <th>
                                            <span class="badge <?= e($toStatus->badgeClass()) ?>">
                                                <?= e($toStatus->label()) ?>
                                            </span>
                                        </th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($allTicketStatuses as $fromStatus): ?>
                                    <?php
                                    $fromKey = $fromStatus->value;
                                    $activeTargets = $isCustomMode
                                        ? ($smStaffTransitions[$fromKey] ?? [])
                                        : ($itilStaffMap[$fromKey] ?? []);
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="badge <?= e($fromStatus->badgeClass()) ?>">
                                                <?= e($fromStatus->label()) ?>
                                            </span>
                                        </td>
                                        <?php foreach ($allTicketStatuses as $toStatus): ?>
                                            <?php
                                            $toKey = $toStatus->value;
                                            $isSame = ($fromKey === $toKey);
                                            $isChecked = !$isSame && in_array($toKey, $activeTargets, true);
                                            ?>
                                            <td class="<?= $isSame ? 'adm-set-matrix-same' : '' ?>">
                                                <?php if ($isSame): ?>
                                                    <span title="<?= _e('admin_settings.transitions.matrix_same_status_title') ?>">&mdash;</span>
                                                <?php else: ?>
                                                    <input type="checkbox"
                                                           class="sm-staff-checkbox adm-set-matrix-cb"
                                                           data-from="<?= e($fromKey) ?>"
                                                           data-to="<?= e($toKey) ?>"
                                                           name="staff_transitions[<?= e($fromKey) ?>][]"
                                                           value="<?= e($toKey) ?>"
                                                           <?= $isChecked ? 'checked' : '' ?>
                                                           title="<?= _e('admin_settings.transitions.staff_cb_title', ['from' => $fromStatus->label(), 'to' => $toStatus->label()]) ?>">
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card mb-lg">
                <div class="card-header">
                    <h3 class="adm-set-card-title"><?= _e('admin_settings.transitions.requester_matrix_heading') ?></h3>
                </div>

                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table adm-set-matrix-table mb-0">
                            <thead>
                                <tr>
                                    <th><?= _e('admin_settings.transitions.matrix_from') ?> <?= svg_icon('arrow-down') ?> / <?= _e('admin_settings.transitions.matrix_to') ?> <?= svg_icon('arrow-right') ?></th>
                                    <?php foreach ($allTicketStatuses as $toStatus): ?>
                                        <th>
                                            <span class="badge <?= e($toStatus->badgeClass()) ?>">
                                                <?= e($toStatus->label()) ?>
                                            </span>
                                        </th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($allTicketStatuses as $fromStatus): ?>
                                    <?php
                                    $fromKey = $fromStatus->value;
                                    $activeReqTargets = $isCustomMode
                                        ? ($smRequesterTransitions[$fromKey] ?? [])
                                        : ($itilReqMap[$fromKey] ?? []);
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="badge <?= e($fromStatus->badgeClass()) ?>">
                                                <?= e($fromStatus->label()) ?>
                                            </span>
                                        </td>
                                        <?php foreach ($allTicketStatuses as $toStatus): ?>
                                            <?php
                                            $toKey = $toStatus->value;
                                            $isSame = ($fromKey === $toKey);
                                            $isChecked = !$isSame && in_array($toKey, $activeReqTargets, true);
                                            ?>
                                            <td class="<?= $isSame ? 'adm-set-matrix-same' : '' ?>">
                                                <?php if ($isSame): ?>
                                                    <span title="<?= _e('admin_settings.transitions.matrix_same_status_title') ?>">&mdash;</span>
                                                <?php else: ?>
                                                    <input type="checkbox"
                                                           class="sm-req-checkbox adm-set-matrix-cb"
                                                           data-from="<?= e($fromKey) ?>"
                                                           data-to="<?= e($toKey) ?>"
                                                           name="requester_transitions[<?= e($fromKey) ?>][]"
                                                           value="<?= e($toKey) ?>"
                                                           <?= $isChecked ? 'checked' : '' ?>
                                                           title="<?= _e('admin_settings.transitions.requester_cb_title', ['from' => $fromStatus->label(), 'to' => $toStatus->label()]) ?>">
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card mb-lg">
                <div class="card-header">
                    <h3 class="adm-set-card-title"><?= _e('admin_settings.transitions.mandatory_heading') ?></h3>
                </div>
                <div class="card-body">
                    <div class="adm-set-stack">
                        <label class="adm-set-check-option">
                            <input type="checkbox" id="sm-req-resolution" name="require_resolution_summary" value="1" <?= $smReqResolution ? 'checked' : '' ?>>
                            <span>
                                <strong><?= _e('admin_settings.transitions.req_resolution_title') ?></strong>
                                <?= _e('admin_settings.transitions.req_resolution_before') ?><code>resolution_summary</code><?= _e('admin_settings.transitions.req_resolution_after') ?>
                            </span>
                        </label>

                        <label class="adm-set-check-option">
                            <input type="checkbox" id="sm-req-pending" name="require_pending_comment" value="1" <?= $smReqPending ? 'checked' : '' ?>>
                            <span>
                                <strong><?= _e('admin_settings.transitions.req_pending_title') ?></strong>
                                <?= _e('admin_settings.transitions.req_pending_desc') ?>
                            </span>
                        </label>

                        <label class="adm-set-check-option">
                            <input type="checkbox" id="sm-req-reopen" name="require_reopen_comment" value="1" <?= $smReqReopen ? 'checked' : '' ?>>
                            <span>
                                <strong><?= _e('admin_settings.transitions.req_reopen_title') ?></strong>
                                <?= _e('admin_settings.transitions.req_reopen_desc') ?>
                            </span>
                        </label>
                    </div>

                    <div class="adm-set-note-box">
                        <strong><?= _e('admin_settings.transitions.role_invariant_prefix') ?></strong> <?= _e('admin_settings.transitions.role_invariant_part1') ?> <strong><?= _e('admin_settings.transitions.role_invariant_revisor') ?> (<code>revisor</code>)</strong> <?= _e('admin_settings.transitions.role_invariant_part2') ?> <strong><?= _e('admin_settings.transitions.role_invariant_approver') ?> (<code>approver</code>)</strong> <?= _e('admin_settings.transitions.role_invariant_part3') ?>
                    </div>
                </div>
            </div>

            <div class="form-actions-end">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check-circle') ?> <?= _e('admin_settings.transitions.save_btn') ?>
                </button>
            </div>
        </form>
    </div>

    <!-- ======================================================================= -->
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
        ?>

        <div id="maint-status-banner" class="adm-set-maint-banner <?= e($mBannerClass) ?> mb-lg">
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
                </div>
            </div>

            <div class="action-group">
                <button type="button" class="btn btn-outline btn-sm" id="btn-maint-refresh" title="<?= _e('admin_settings.maintenance.refresh_title') ?>">
                    <?= svg_icon('refresh') ?> <?= _e('admin_settings.maintenance.refresh_btn') ?>
                </button>
                <form method="post" action="/admin/settings/maintenance" id="maint-toggle-form" class="inline-form">
                    <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">
                    <input type="hidden" name="action" id="maint-form-action" value="<?= $mActive ? 'disable' : 'enable' ?>">
                    <button type="submit" id="btn-maint-toggle" class="btn <?= $mActive ? 'btn-primary' : 'btn-danger' ?>">
                        <?= $mActive ? svg_icon('unlock') . ' ' . _e('admin_settings.maintenance.disable_btn') : svg_icon('lock') . ' ' . _e('admin_settings.maintenance.enable_btn') ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="grid-two-col mb-lg">
            <div class="card">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title"><?= svg_icon('hourglass') ?> <?= _e('admin_settings.maintenance.workers_heading') ?></h3>
                    <span id="maint-workers-badge" class="badge <?= ((int) ($maint['workers']['active_count'] ?? 0)) === 0 ? 'badge-success' : 'badge-warning' ?>">
                        <?= ((int) ($maint['workers']['active_count'] ?? 0)) === 0 ? _e('admin_settings.maintenance.workers_all_quiet') : _e('admin_settings.maintenance.workers_active_count', ['count' => (int) $maint['workers']['active_count']]) ?>
                    </span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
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
                                            <?php if (!empty($w['is_running'])): ?>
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
                                <div class="adm-set-kv-row">
                                    <span><?= e((string) $q['name']) ?></span>
                                    <span>
                                        <?php if ((int) ($q['in_progress'] ?? 0) > 0): ?>
                                            <strong class="text-warning"><?= _e('admin_settings.maintenance.queues_sending_now', ['count' => (int) $q['in_progress']]) ?></strong>
                                        <?php else: ?>
                                            <span class="text-success"><?= _e('admin_settings.maintenance.queues_zero_proc') ?></span>
                                        <?php endif; ?>
                                        <span class="text-muted"> <?= _e('admin_settings.maintenance.queues_waiting_paren', ['count' => (int) ($q['queued'] ?? 0)]) ?></span>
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

    <!-- ======================================================================= -->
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
                            <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">
                            <button type="submit" class="btn btn-outline btn-sm text-danger">
                                <?= svg_icon('trash') ?> <?= _e('admin_settings.ssl.delete_btn') ?>
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-0">
                        <?= _e('admin_settings.ssl.no_cert_desc') ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <form method="post" action="/admin/settings/https" class="form-stack mb-lg">
            <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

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
            <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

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
                    <a href="/admin/settings?tab=ssl" class="btn btn-outline"><?= _e('admin_settings.common.reset') ?></a>
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('shield') ?> <?= _e('admin_settings.ssl.save_cert_btn') ?>
                    </button>
                </div>
            </fieldset>
        </form>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 7: CSAT & KUNDENBEFRAGUNG                                           -->
    <!-- ======================================================================= -->
    <div id="tab-csat" class="tab-content adm-set-panel <?= $activeTab === 'csat' ? 'active' : '' ?>">
        <form method="post" action="/admin/settings/csat" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

            <fieldset class="schema-fieldset mb-lg">
                <legend><?= _e('admin_settings.csat.legend') ?></legend>

                <div class="form-group">
                    <label class="adm-set-check-option">
                        <input type="checkbox" name="csat_enabled" value="1" <?= $config->enabled ? 'checked' : '' ?>>
                        <span>
                            <strong><?= _e('admin_settings.csat.enable_title') ?></strong><br>
                            <span class="text-muted"><?= _e('admin_settings.csat.enable_desc') ?></span>
                        </span>
                    </label>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="token_validity_days"><?= _e('admin_settings.csat.token_validity_label') ?></label>
                        <input type="number" id="token_validity_days" name="token_validity_days" class="form-control"
                               min="1" max="90" required value="<?= (int) $config->tokenValidityDays ?>">
                        <small class="form-hint"><?= _e('admin_settings.csat.token_validity_hint') ?></small>
                    </div>

                    <div class="form-group">
                        <label for="cooldown_days"><?= _e('admin_settings.csat.cooldown_label') ?></label>
                        <input type="number" id="cooldown_days" name="cooldown_days" class="form-control"
                               min="0" max="365" required value="<?= (int) $config->cooldownDays ?>">
                        <small class="form-hint"><?= _e('admin_settings.csat.cooldown_hint') ?></small>
                    </div>
                </div>

                <div class="form-group adm-set-input-narrow">
                    <label for="default_sample_rate"><?= _e('admin_settings.csat.sample_rate_label') ?></label>
                    <input type="number" id="default_sample_rate" name="default_sample_rate" class="form-control"
                           min="1" max="100" required value="<?= (int) $config->defaultSampleRate ?>">
                    <small class="form-hint"><?= _e('admin_settings.csat.sample_rate_hint') ?></small>
                </div>

                <div class="adm-set-note-box">
                    <strong><?= _e('admin_settings.csat.cascade_prefix') ?></strong>
                    <?= _e('admin_settings.csat.cascade_step1') ?> &bull;
                    <?= _e('admin_settings.csat.cascade_step2_prefix') ?> <a href="/admin/service-centers"><?= _e('admin_settings.csat.cascade_step2_link') ?></a> &bull;
                    <?= _e('admin_settings.csat.cascade_step3_prefix') ?> <a href="/admin/templates"><?= _e('admin_settings.csat.cascade_step3_link') ?></a>.
                </div>
            </fieldset>

            <div class="flex-between">
                <a href="/admin/csat" class="btn btn-outline"><?= _e('admin_settings.common.cancel') ?></a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> <?= _e('admin_settings.csat.save_btn') ?>
                </button>
            </div>
        </form>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 8: BESCHAFFUNG & COMPLIANCE-PDF DOSSIER                             -->
    <!-- ======================================================================= -->
    <?php
    $pdfSettings = $procurementPdfSettings ?? [
        'document_title'    => __('admin_settings.procurement.default_title'),
        'document_subtitle' => __('admin_settings.procurement.default_subtitle'),
        'footer_text'       => __('admin_settings.procurement.default_footer'),
    ];
    ?>
    <div id="tab-procurement" class="tab-content adm-set-panel <?= $activeTab === 'procurement' ? 'active' : '' ?>">
        <form method="post" action="/admin/settings/procurement-pdf" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

            <fieldset class="schema-fieldset mb-lg">
                <legend><?= _e('admin_settings.procurement.legend') ?></legend>

                <div class="form-group">
                    <label for="pdf_document_title"><?= _e('admin_settings.procurement.title_label') ?></label>
                    <input type="text" id="pdf_document_title" name="document_title" class="form-control"
                           value="<?= e((string) ($pdfSettings['document_title'] ?? '')) ?>" required
                           placeholder="<?= _e('admin_settings.procurement.title_placeholder') ?>">
                </div>

                <div class="form-group">
                    <label for="pdf_document_subtitle"><?= _e('admin_settings.procurement.subtitle_label') ?></label>
                    <input type="text" id="pdf_document_subtitle" name="document_subtitle" class="form-control"
                           value="<?= e((string) ($pdfSettings['document_subtitle'] ?? '')) ?>" required
                           placeholder="<?= _e('admin_settings.procurement.subtitle_placeholder') ?>">
                </div>

                <div class="form-group mb-0">
                    <label for="pdf_footer_text"><?= _e('admin_settings.procurement.footer_label') ?></label>
                    <input type="text" id="pdf_footer_text" name="footer_text" class="form-control"
                           value="<?= e((string) ($pdfSettings['footer_text'] ?? '')) ?>" required
                           placeholder="<?= _e('admin_settings.procurement.footer_placeholder') ?>">
                    <small class="form-hint">
                        <?= _e('admin_settings.procurement.footer_hint_before') ?> <code>{request_number}</code> <?= _e('admin_settings.procurement.footer_hint_after') ?>
                    </small>
                </div>
            </fieldset>

            <div class="flex-between">
                <a href="/admin/settings?tab=procurement" class="btn btn-outline"><?= _e('admin_settings.common.reset') ?></a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> <?= _e('admin_settings.procurement.save_btn') ?>
                </button>
            </div>
        </form>
    </div>

    <!-- ======================================================================= -->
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
                            <div class="form-group mb-0">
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

                            <div class="form-group mb-0">
                                <label for="gen-driver"><?= _e('admin_settings.database.gen_driver_label') ?></label>
                                <select id="gen-driver" class="form-control" data-no-search="true" required>
                                    <option value="mysql" <?= ($dbHard?->driver === 'mysql') ? 'selected' : '' ?>><?= _e('admin_settings.database.driver_mysql') ?></option>
                                    <option value="pgsql" <?= ($dbHard?->driver === 'pgsql') ? 'selected' : '' ?>><?= _e('admin_settings.database.driver_pgsql') ?></option>
                                    <option value="sqlsrv" <?= ($dbHard?->driver === 'sqlsrv') ? 'selected' : '' ?>><?= _e('admin_settings.database.driver_sqlsrv') ?></option>
                                </select>
                            </div>

                            <div class="form-group mb-0">
                                <label for="gen-database"><?= _e('admin_settings.database.gen_database_label') ?></label>
                                <input type="text" id="gen-database" class="form-control" value="<?= e((string) ($dbHard?->database ?? 'serviceanker')) ?>" required>
                            </div>

                            <div class="form-group mb-0">
                                <label for="gen-app-user"><?= _e('admin_settings.database.gen_app_user_label') ?></label>
                                <input type="text" id="gen-app-user" class="form-control" value="<?= e((string) ($dbHard?->runtimeUser ?? 'serviceanker_app')) ?>" required>
                            </div>

                            <div class="form-group mb-0">
                                <label for="gen-app-pass"><?= _e('admin_settings.database.gen_app_pass_label') ?></label>
                                <input type="password" id="gen-app-pass" class="form-control" placeholder="<?= _e('admin_settings.common.optional') ?>">
                            </div>

                            <div id="gen-box-migrator" class="form-group mb-0 <?= ($dbHard?->activeTier === 'a') ? 'd-none' : '' ?>">
                                <label for="gen-mig-user"><?= _e('admin_settings.database.gen_mig_user_label') ?></label>
                                <input type="text" id="gen-mig-user" class="form-control" value="<?= e((string) ($dbHard?->migrationUser ?? 'serviceanker_migrator')) ?>">
                            </div>

                            <div id="gen-box-migrator-pass" class="form-group mb-0 <?= ($dbHard?->activeTier === 'a') ? 'd-none' : '' ?>">
                                <label for="gen-mig-pass"><?= _e('admin_settings.database.gen_mig_pass_label') ?></label>
                                <input type="password" id="gen-mig-pass" class="form-control" placeholder="<?= _e('admin_settings.common.optional') ?>">
                            </div>

                            <div id="gen-box-auditor" class="form-group mb-0 <?= ($dbHard?->activeTier === 'c') ? '' : 'd-none' ?>">
                                <label for="gen-aud-user"><?= _e('admin_settings.database.gen_aud_user_label') ?></label>
                                <input type="text" id="gen-aud-user" class="form-control" value="<?= e((string) ($dbHard?->auditorUser ?? 'serviceanker_auditor')) ?>">
                            </div>

                            <div id="gen-box-auditor-pass" class="form-group mb-0 <?= ($dbHard?->activeTier === 'c') ? '' : 'd-none' ?>">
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
                            <div class="form-group mb-0">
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

                    <div id="hardening-results-area" class="adm-set-results-area d-none">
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
                            <div id="hardening-env-warnings" class="adm-set-env-warnings d-none"></div>
                            <div id="hardening-env-steps" class="adm-set-env-steps"></div>
                        </div>
                    </div>

                    <div id="hardening-verification-box" class="adm-set-results-area d-none">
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
                <div id="migration-alert" class="alert d-none mb-lg"></div>

                <form id="db-migration-form"
                      data-is-docker="<?= !empty($dbData['is_docker']) ? '1' : '0' ?>"
                      data-env-writable="<?= !empty($dbData['env_writable']) ? '1' : '0' ?>">
                    <div class="adm-set-form-grid mb-lg">
                        <div class="form-group mb-0">
                            <label for="target-driver"><?= _e('admin_settings.database.target_driver_label') ?></label>
                            <select id="target-driver" class="form-control" data-no-search="true" required>
                                <option value="sqlsrv"><?= _e('admin_settings.database.target_driver_sqlsrv') ?></option>
                                <option value="pgsql"><?= _e('admin_settings.database.target_driver_pgsql') ?></option>
                                <option value="mysql"><?= _e('admin_settings.database.target_driver_mysql') ?></option>
                            </select>
                        </div>

                        <div class="form-group mb-0">
                            <label for="target-host"><?= _e('admin_settings.database.target_host_label') ?></label>
                            <input type="text" id="target-host" class="form-control" placeholder="<?= _e('admin_settings.database.target_host_placeholder') ?>" required>
                        </div>

                        <div class="form-group mb-0">
                            <label for="target-port"><?= _e('admin_settings.database.target_port_label') ?></label>
                            <input type="number" id="target-port" class="form-control" value="1433" required>
                            <small class="form-hint" id="port-hint"><?= _e('admin_settings.database.target_port_hint') ?></small>
                        </div>

                        <div class="form-group mb-0">
                            <label for="target-database"><?= _e('admin_settings.database.target_database_label') ?></label>
                            <input type="text" id="target-database" class="form-control" value="serviceanker_prod" required>
                            <small class="form-hint"><?= _e('admin_settings.database.target_database_hint') ?></small>
                        </div>

                        <div class="form-group mb-0">
                            <label for="target-username"><?= _e('admin_settings.database.target_username_label') ?></label>
                            <input type="text" id="target-username" class="form-control" placeholder="sa_serviceanker" required>
                            <small class="form-hint"><?= _e('admin_settings.database.target_username_hint') ?></small>
                        </div>

                        <div class="form-group mb-0">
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

                    <div id="pgsql-options" class="adm-set-driver-options mb-lg d-none">
                        <strong><?= _e('admin_settings.database.pgsql_options_title') ?></strong>
                        <div class="form-group adm-set-input-medium mb-0 mt-lg">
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

                <div id="migration-progress-card" class="adm-set-mig-progress d-none">
                    <div class="flex-between">
                        <strong id="progress-phase-label"><?= _e('admin_settings.database.progress_init') ?></strong>
                        <span id="progress-percent-label" class="text-mono fw-bold text-primary">0%</span>
                    </div>

                    <div class="adm-set-progress adm-set-progress-lg mt-lg">
                        <div id="migration-progress-bar" class="adm-set-progress-bar"></div>
                    </div>

                    <div class="flex-between">
                        <span class="adm-set-meta-label mb-0"><?= _e('admin_settings.database.progress_log_label') ?></span>
                        <span id="progress-detail-label" class="text-mono text-muted"><?= _e('admin_settings.database.progress_ready') ?></span>
                    </div>

                    <div id="migration-console-log" class="adm-set-console"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 10: DOKUMENTATIONS-CENTER & ARCHITEKTUR-KATALOG                     -->
    <!-- ======================================================================= -->
    <div id="tab-documentation" class="tab-content adm-set-panel <?= $activeTab === 'documentation' ? 'active' : '' ?>">
        <?php
        $tabDocCount = count($docCatalog['master'] ?? [])
            + count($docCatalog['user_manuals'] ?? [])
            + count($docCatalog['module_user_manuals'] ?? [])
            + count($docCatalog['module_admin_manuals'] ?? [])
            + count($docCatalog['architecture'] ?? [])
            + count($docCatalog['features'] ?? []);
        $tabSelectedDoc = (string) ($selectedDoc ?? 'TECHNICAL_DOCUMENTATION.md');
        $docVisItems = $docVisibilityItems ?? [];
        $docVisGroups = [];
        $docVisEffectiveCount = 0;
        foreach ($docVisItems as $docVisItem) {
            $docVisGroups[$docVisItem->category]['label'] = $docVisItem->categoryLabel;
            $docVisGroups[$docVisItem->category]['items'][] = $docVisItem;
            if ($docVisItem->effectiveVisible) {
                $docVisEffectiveCount++;
            }
        }
        $todayDocFormatted = format_date(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        ?>

        <?php if (!empty($docVisGroups)): ?>
            <div class="card mb-lg">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title"><?= svg_icon('book-open') ?> <?= _e('admin_settings.docs.visibility_heading') ?></h3>
                    <span class="badge badge-neutral"><?= _e('admin_settings.docs.visibility_count_badge', ['visible' => $docVisEffectiveCount, 'total' => count($docVisItems)]) ?></span>
                </div>
                <div class="card-body">
                    <form method="POST" action="/admin/settings/documentation/visibility">
                        <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

                        <?php foreach ($docVisGroups as $catKey => $group): ?>
                            <h4 class="mb-sm mt-md"><?= e((string) $group['label']) ?></h4>
                            <div class="adm-set-stack mb-lg">
                                <?php foreach ($group['items'] as $item): ?>
                                    <?php
                                    $itemId = 'doc-vis-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $item->path);
                                    $reqMod = $item->requiredModule;
                                    ?>
                                    <div class="adm-set-widget-item">
                                        <div class="adm-set-widget-left">
                                            <input type="checkbox"
                                                   name="visible_docs[<?= e($item->path) ?>]"
                                                   value="1"
                                                   id="<?= e($itemId) ?>"
                                                   <?= $item->adminEnabled ? 'checked' : '' ?>>
                                            <div>
                                                <label for="<?= e($itemId) ?>" class="adm-set-widget-label">
                                                    <?= e($item->title) ?>
                                                </label>
                                                <p class="adm-set-widget-desc">
                                                    <code>docs/<?= e($item->path) ?></code>
                                                </p>
                                                <div>
                                                    <?php if ($reqMod instanceof \App\Enums\SystemModule): ?>
                                                        <?php if (!$item->isModuleActive): ?>
                                                            <span class="badge badge-danger">
                                                                <?= svg_icon('warning') ?> <?= _e('admin_settings.docs.module_inactive_hidden_badge', ['module' => $reqMod->label()]) ?>
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge badge-success">
                                                                <?= svg_icon('check') ?> <?= _e('admin_settings.common.module_active_badge', ['module' => $reqMod->label()]) ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="badge badge-neutral">
                                                            <?= _e('admin_settings.common.base_component') ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>

                                        <div>
                                            <?php if ($item->effectiveVisible): ?>
                                                <span class="badge badge-success"><?= _e('admin_settings.docs.status_visible') ?></span>
                                            <?php elseif (!$item->isModuleActive): ?>
                                                <span class="badge badge-neutral"><?= _e('admin_settings.docs.status_module_inactive') ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-warning"><?= _e('admin_settings.docs.status_hidden') ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>

                        <div class="form-actions-end">
                            <button type="submit" class="btn btn-primary">
                                <?= svg_icon('check-circle') ?> <?= _e('admin_settings.docs.save_visibility_btn') ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <div class="adm-set-toolbar-bar mb-lg">
            <div>
                <div class="adm-doc-badges">
                    <span class="badge badge-info"><?= _e('admin_settings.docs.badge_doc_as_code') ?></span>
                    <span class="badge badge-success"><?= _e('admin_settings.docs.badge_sync_integrity') ?></span>
                    <span class="badge badge-neutral">docs/<?= e($tabSelectedDoc) ?></span>
                    <span class="text-muted"><?= _e('admin_settings.docs.file_size_bytes', ['bytes' => format_number((int) ($techDocSize ?? 0), 0)]) ?></span>
                </div>
                <h3 class="adm-doc-title"><?= e((string) ($selectedDocTitle ?? __('admin_settings.docs.default_title'))) ?></h3>
            </div>
            <div class="action-group">
                <a href="/documentation/admin?doc=<?= urlencode($tabSelectedDoc) ?>" class="btn btn-outline btn-sm">
                    <?= svg_icon('external-link') ?> <?= _e('admin_settings.docs.open_in_center_btn') ?>
                </a>
            </div>
        </div>

        <div class="doc-explorer-container">
            <?php
            $sidebarSelectedDoc = $tabSelectedDoc;
            $sidebarLinkPrefix = '/admin/settings?tab=documentation&doc=';
            $sidebarSearchPlaceholderKey = 'admin_settings.docs.filter_placeholder';
            $sidebarScope = 'settings';
            require dirname(__DIR__, 2) . '/partials/doc_explorer_sidebar.php';
            ?>

            <div class="doc-viewer-wrapper">
                <div id="techdoc-viewer" class="card markdown-body adm-set-techdoc-viewer">
                    <div id="top"></div>
                    <?= $techDocHtml ?? '' ?>
                    <div class="doc-viewer-footer">
                        <p class="adm-doc-footer-text"><?= _e('admin_settings.docs.footer_with_date', ['date' => $todayDocFormatted]) ?></p>
                        <a href="#top" class="btn btn-outline btn-sm"><?= svg_icon('arrow-up') ?> <?= _e('admin_settings.common.scroll_to_top') ?></a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if (!$isIrmEnabled): ?>
    <!-- ======================================================================= -->
    <!-- TAB 11: ORGANISATORISCHE STELLEN (FALLBACK BEI DEAKTIVIERTEM IRM-MODUL) -->
    <!-- ======================================================================= -->
    <div id="tab-positions" class="tab-content adm-set-panel <?= $activeTab === 'positions' ? 'active' : '' ?>">
        <?php
        $positions = $orgPositions;
        $basePositionPath = '/admin/settings/positions';
        require dirname(__DIR__, 2) . '/irm/positions_index.php';
        ?>
    </div>
    <?php endif; ?>
</div>
