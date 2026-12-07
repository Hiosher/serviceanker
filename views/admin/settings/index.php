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
    'state_label'           => 'Normalbetrieb – Wartungsmodus ist nicht aktiviert.',
    'blockers_count'        => 0,
    'blockers'              => [],
    'workers'               => ['active_count' => 0, 'total_count' => 8, 'items' => []],
    'queues'                => ['in_progress_count' => 0, 'items' => []],
    'cli_processes'         => ['active_count' => 0, 'items' => []],
    'database'              => ['active_count' => 0, 'open_transactions' => 0, 'active_queries' => 0, 'items' => []],
    'ticket_locks'          => ['active_count' => 0, 'items' => []],
    'checked_at'            => gmdate('d.m.Y H:i:s') . ' UTC',
];

$csrfToken = e(\App\Core\Session::getCsrfToken());
?>
<div class="card mb-lg" id="admin-settings-root" data-admin-settings>
    <div class="card-header flex-between justify-content-end">
        <div class="action-group">
            <a href="/admin/csat" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> CSAT-Übersicht</a>
            <a href="/admin/services" class="btn btn-outline btn-sm">Services &amp; Status</a>
        </div>
    </div>

    <div class="adm-set-tabs" role="tablist">
        <button type="button" class="tab-btn <?= $activeTab === 'system' ? 'active' : '' ?>" data-tab="tab-system">
            <?= svg_icon('server') ?> Komponenten &amp; Lifecycle
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'modules' ? 'active' : '' ?>" data-tab="tab-modules">
            <?= svg_icon('layers') ?> Module &amp; Funktionen
            <?php if ($pendingModuleRequests !== []): ?>
                <span class="badge badge-warning"><?= count($pendingModuleRequests) ?> OFFEN</span>
            <?php endif; ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'dashboard' ? 'active' : '' ?>" data-tab="tab-dashboard">
            <?= svg_icon('grid') ?> Startseite &amp; Widgets
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'appearance' ? 'active' : '' ?>" data-tab="tab-appearance">
            <?= svg_icon('palette') ?> Erscheinungsbild &amp; Farbschema
            <span class="badge <?= $activeAppearanceScheme->isCustom() ? 'badge-primary' : 'badge-neutral' ?>" id="tab-appearance-badge">
                <?= e($activeAppearanceScheme->shortLabel()) ?>
            </span>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'transitions' ? 'active' : '' ?>" data-tab="tab-transitions">
            <?= svg_icon('git-branch') ?> Ticket-Statusübergänge
            <span class="badge <?= $smMode->isCustom() ? 'badge-primary' : 'badge-neutral' ?>">
                <?= $smMode->isCustom() ? 'INDIVIDUELL' : 'ITIL' ?>
            </span>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'maintenance' ? 'active' : '' ?>" data-tab="tab-maintenance">
            <?= svg_icon('hourglass') ?> Wartungsmodus
            <span id="tab-maint-badge" class="badge badge-warning <?= !empty($maint['maintenance_active']) ? '' : 'd-none' ?>">AKTIV</span>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'ssl' ? 'active' : '' ?>" data-tab="tab-ssl">
            <?= svg_icon('shield') ?> SSL/TLS &amp; HTTPS
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'csat' ? 'active' : '' ?>" data-tab="tab-csat">
            <?= svg_icon('check-circle') ?> CSAT &amp; Kundenbefragung
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'procurement' ? 'active' : '' ?>" data-tab="tab-procurement">
            <?= svg_icon('file-text') ?> Beschaffung &amp; Compliance-PDF
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'database' ? 'active' : '' ?>" data-tab="tab-database">
            <?= svg_icon('database') ?> Externe DB &amp; Migration
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'documentation' ? 'active' : '' ?>" data-tab="tab-documentation">
            <?= svg_icon('book-open') ?> Technische Dokumentation
        </button>
        <?php if (!$isIrmEnabled): ?>
            <button type="button" class="tab-btn <?= $activeTab === 'positions' ? 'active' : '' ?>" data-tab="tab-positions">
                <?= svg_icon('users') ?> Organisatorische Stellen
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
                <div class="adm-set-status-headline"><?= e((string) ($health['overall_label'] ?? 'Systemdiagnose')) ?></div>
            </div>
            <div class="adm-set-status-time text-mono">
                Geprüft: <?= e((string) ($health['checked_at'] ?? '–')) ?>
            </div>
        </div>

        <?php $healthActionItems = is_array($health['action_items'] ?? null) ? $health['action_items'] : []; ?>
        <?php if ($healthActionItems !== []): ?>
            <div class="card bg-subtle mb-lg" id="system-health-remediation-card">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title"><?= svg_icon($overallStatus === 'danger' ? 'critical' : 'warning') ?> Empfohlene Handlungsschritte</h3>
                    <span class="badge <?= $overallStatus === 'danger' ? 'badge-danger' : 'badge-warning' ?>">
                        <?= count($healthActionItems) ?> <?= count($healthActionItems) === 1 ? 'Maßnahme' : 'Maßnahmen' ?>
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
                                            <?= $isDangerItem ? 'Kritisch' : 'Hinweis' ?>
                                        </span>
                                        <span class="badge badge-neutral"><?= e((string) ($item['category'] ?? 'System')) ?></span>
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
                                                            <?= svg_icon('copy') ?> Kopieren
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
                <h3 class="adm-set-card-title"><?= svg_icon('server') ?> PHP Runtime &amp; Support-Lifecycle</h3>
                <div>
                    <?php if (($php['status'] ?? '') === 'ok'): ?>
                        <span class="badge badge-success"><?= e((string) ($php['status_label'] ?? 'Aktiv unterstützt')) ?></span>
                    <?php elseif (($php['status'] ?? '') === 'warning'): ?>
                        <span class="badge badge-warning"><?= e((string) ($php['status_label'] ?? 'Supportende naht')) ?></span>
                    <?php else: ?>
                        <span class="badge badge-danger"><?= e((string) ($php['status_label'] ?? 'End of Life (EOL)')) ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-body">
                <div class="adm-set-meta-grid">
                    <div>
                        <div class="adm-set-meta-label">PHP-Version</div>
                        <div class="adm-set-meta-value-lg text-mono">PHP <?= e((string) ($php['version'] ?? PHP_VERSION)) ?></div>
                        <small class="text-muted">Branch: <?= e((string) ($php['branch'] ?? '–')) ?></small>
                    </div>

                    <div>
                        <div class="adm-set-meta-label">SAPI / Webserver</div>
                        <div class="adm-set-meta-value"><?= e((string) ($health['webserver'] ?? '–')) ?></div>
                        <small class="text-muted">SAPI: <?= e((string) ($php['sapi'] ?? PHP_SAPI)) ?></small>
                    </div>

                    <div>
                        <div class="adm-set-meta-label">Support-Zeitraum</div>
                        <div>
                            Aktiver Support: <strong><?= e((string) ($php['active_support_until'] ?? '–')) ?></strong><br>
                            Sicherheits-Fixes: <strong><?= e((string) ($php['security_support_until'] ?? '–')) ?></strong>
                        </div>
                    </div>

                    <div>
                        <div class="adm-set-meta-label">Limits &amp; Zeitzone</div>
                        <div>
                            Memory: <strong><?= e((string) ($php['memory_limit'] ?? '–')) ?></strong> | Max Time: <strong><?= e((string) ($php['max_execution_time'] ?? '–')) ?></strong><br>
                            Zeitzone: <strong><?= e((string) ($php['timezone'] ?? 'UTC')) ?></strong>
                        </div>
                    </div>
                </div>

                <?php if (!empty($php['recommendation'])): ?>
                    <div class="alert alert-warning mt-lg mb-0">
                        <strong>Hinweis / Empfehlung:</strong> <?= e((string) $php['recommendation']) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid-two-col mb-lg">
            <div class="card bg-subtle">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title"><?= svg_icon('package') ?> Erforderliche PHP-Erweiterungen</h3>
                    <?php if ($health['extensions']['all_required_loaded'] ?? false): ?>
                        <span class="badge badge-success">Vollständig</span>
                    <?php else: ?>
                        <span class="badge badge-danger">Module fehlen</span>
                    <?php endif; ?>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Modul</th>
                                    <th>Zweck</th>
                                    <th class="text-right">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($health['extensions']['items'] ?? [] as $ext): ?>
                                    <tr>
                                        <td class="text-mono fw-bold"><?= e((string) $ext['name']) ?></td>
                                        <td class="text-muted"><?= e((string) $ext['purpose']) ?></td>
                                        <td class="text-right">
                                            <?php if (!empty($ext['loaded'])): ?>
                                                <span class="badge badge-success">Aktiv</span>
                                            <?php elseif (!empty($ext['required'])): ?>
                                                <span class="badge badge-danger">Fehlt</span>
                                            <?php else: ?>
                                                <span class="badge badge-neutral">Optional</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <?php
            $storage = is_array($health['storage'] ?? null) ? $health['storage'] : [];
            $diskPercent = min(100, max(0, (int) ($storage['disk_used_percent'] ?? 0)));
            ?>
            <div class="card bg-subtle">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title"><?= svg_icon('folder') ?> Dateisystem &amp; Speicherplatz</h3>
                    <span class="adm-set-header-stat text-muted">
                        Frei: <strong><?= e((string) ($storage['disk_free_human'] ?? '–')) ?></strong> / <?= e((string) ($storage['disk_total_human'] ?? '–')) ?> (<?= (int) $diskPercent ?>% belegt)
                    </span>
                </div>

                <div class="card-body">
                    <div class="adm-set-progress" role="progressbar" aria-valuenow="<?= (int) $diskPercent ?>" aria-valuemin="0" aria-valuemax="100">
                        <div class="adm-set-progress-bar <?= $diskPercent > 85 ? 'is-danger' : '' ?>" data-progress-width="<?= (int) $diskPercent ?>"></div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Speicherpfad</th>
                                    <th>Existiert</th>
                                    <th class="text-right">Schreibrechte</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($storage['paths'] ?? [] as $p): ?>
                                    <tr>
                                        <td class="text-mono"><?= e((string) $p['name']) ?>/</td>
                                        <td>
                                            <?php if (!empty($p['exists'])): ?>
                                                <span class="text-success">Ja</span>
                                            <?php else: ?>
                                                <span class="text-danger">Nein</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-right">
                                            <?php if (!empty($p['writable'])): ?>
                                                <span class="badge badge-success">Beschreibbar</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger">Schreibgeschützt / Fehlt</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (!empty($storage['unwritable_paths']) && is_array($storage['unwritable_paths'])): ?>
                        <div class="alert alert-danger mt-md mb-0">
                            <strong>Schreibrechte fehlen:</strong> Mindestens ein Verzeichnis unter <code>storage/</code> ist für den Webserver-Benutzer nicht beschreibbar. Siehe die empfohlenen Handlungsschritte oben (z. B. <code>chown</code> / <code>chmod</code> bzw. <code>icacls</code>).
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php $db = is_array($health['database'] ?? null) ? $health['database'] : []; ?>
        <div class="card bg-subtle mb-lg">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('database') ?> Datenbank &amp; Schema-Migrationen</h3>
                <div class="action-group">
                    <button type="button" class="btn btn-outline btn-sm" data-switch-tab="tab-database">
                        <?= svg_icon('database') ?> Migrations-Assistent
                    </button>
                    <?php if (($db['status'] ?? '') === 'ok'): ?>
                        <span class="badge badge-success"><?= e((string) ($db['status_label'] ?? 'Verbunden')) ?></span>
                    <?php elseif (($db['status'] ?? '') === 'warning'): ?>
                        <span class="badge badge-warning"><?= e((string) ($db['status_label'] ?? 'Achtung')) ?></span>
                    <?php else: ?>
                        <span class="badge badge-danger"><?= e((string) ($db['status_label'] ?? 'Nicht verbunden')) ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-body">
                <?php if ($db['connected'] ?? false): ?>
                    <div class="adm-set-meta-grid">
                        <div>
                            <div class="adm-set-meta-label">Engine &amp; Version</div>
                            <div class="adm-set-meta-value-lg text-mono"><?= e((string) ($db['raw_version'] ?? '–')) ?></div>
                            <small class="text-muted"><?= !empty($db['is_mariadb']) ? 'MariaDB-kompatibel' : 'Oracle MySQL' ?></small>
                        </div>

                        <div>
                            <div class="adm-set-meta-label">Schema-Migrationen</div>
                            <div class="adm-set-meta-value-lg">
                                <?= (int) ($db['executed_migrations'] ?? 0) ?> / <?= (int) ($db['total_migrations'] ?? 0) ?> aktiv
                            </div>
                            <?php if ((int) ($db['pending_migrations'] ?? 0) > 0): ?>
                                <small class="text-warning fw-bold"><?= (int) $db['pending_migrations'] ?> ausstehend</small>
                            <?php else: ?>
                                <small class="text-success fw-bold">Schema auf neuestem Stand</small>
                            <?php endif; ?>
                        </div>

                        <div>
                            <div class="adm-set-meta-label">Zeichensatz &amp; Collation</div>
                            <div class="adm-set-meta-value text-mono"><?= e((string) ($db['charset'] ?? 'utf8mb4')) ?></div>
                            <small class="text-muted"><?= e((string) ($db['collation'] ?? 'utf8mb4_unicode_ci')) ?></small>
                        </div>
                    </div>

                    <?php if (!empty($db['recommendation'])): ?>
                        <div class="alert alert-warning mt-lg mb-0">
                            <strong>Hinweis / Empfehlung:</strong> <?= e((string) $db['recommendation']) ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="alert alert-danger mb-0">
                        <strong>Verbindung fehlgeschlagen:</strong> <?= e((string) ($db['error'] ?? 'Keine Verbindung möglich')) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php $opcache = is_array($health['opcache'] ?? null) ? $health['opcache'] : []; ?>
        <div class="card bg-subtle mb-lg">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('refresh') ?> Bytecode-Cache (Zend OPcache)</h3>
                <?php if ($opcache['enabled'] ?? false): ?>
                    <span class="badge badge-success">Aktiviert</span>
                <?php else: ?>
                    <span class="badge badge-warning">Deaktiviert</span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($opcache['enabled'] ?? false): ?>
                    <div class="grid-two-col">
                        <div class="adm-set-stat-box">
                            <div class="adm-set-meta-label">Speichernutzung</div>
                            <div class="adm-set-meta-value-lg">
                                <?= ($opcache['used_memory_mb'] ?? null) !== null ? e((string) $opcache['used_memory_mb']) . ' MB' : '–' ?>
                            </div>
                            <small class="text-muted">Frei: <?= ($opcache['free_memory_mb'] ?? null) !== null ? e((string) $opcache['free_memory_mb']) . ' MB' : '–' ?></small>
                        </div>
                        <div class="adm-set-stat-box">
                            <div class="adm-set-meta-label">Hit-Rate</div>
                            <div class="adm-set-meta-value-lg text-success">
                                <?= ($opcache['hit_rate'] ?? null) !== null ? e((string) $opcache['hit_rate']) . ' %' : '–' ?>
                            </div>
                            <small class="text-muted">Gecacht: <?= (int) ($opcache['cached_scripts'] ?? 0) ?> Dateien</small>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-0">
                        OPcache ist in dieser Umgebung derzeit nicht aktiv. Empfehlung für Produktivumgebungen: <code>opcache.enable = 1</code> in der <code>php.ini</code>.
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <div class="card bg-subtle">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('hourglass') ?> Hintergrund-Worker &amp; Queues (Heartbeats)</h3>
                <span class="adm-set-header-stat text-muted">
                    Container: <code>serviceanker_worker</code>
                </span>
            </div>

            <div class="card-body">
                <div class="adm-set-worker-grid">
                    <?php foreach ($health['workers']['items'] ?? [] as $worker): ?>
                        <div class="adm-set-worker-card">
                            <div class="adm-set-worker-head">
                                <strong><?= e((string) $worker['name']) ?></strong>
                                <?php if (($worker['status'] ?? '') === 'ok'): ?>
                                    <span class="badge badge-success">Aktiv</span>
                                <?php elseif (($worker['status'] ?? '') === 'warning'): ?>
                                    <span class="badge badge-warning">Verzögert</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Wartend</span>
                                <?php endif; ?>
                            </div>
                            <div class="adm-set-worker-desc text-muted"><?= e((string) $worker['description']) ?></div>
                            <div class="adm-set-worker-last text-mono">
                                Letzte Ausführung: <?= !empty($worker['last_run']) ? e((string) $worker['last_run']) : 'noch nicht ausgeführt' ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php $queues = is_array($health['queues'] ?? null) ? $health['queues'] : []; ?>
                <div class="adm-set-queue-summary">
                    <div>
                        E-Mail-Queue: <strong><?= (int) ($queues['mail_queued'] ?? 0) ?></strong> wartend
                        <?php if ((int) ($queues['mail_failed'] ?? 0) > 0): ?>
                            | <span class="text-danger fw-bold"><?= (int) $queues['mail_failed'] ?> fehlgeschlagen</span>
                        <?php endif; ?>
                    </div>
                    <div>
                        Webhook-Queue: <strong><?= (int) ($queues['webhook_queued'] ?? 0) ?></strong> wartend
                        <?php if ((int) ($queues['webhook_failed'] ?? 0) > 0): ?>
                            | <span class="text-danger fw-bold"><?= (int) $queues['webhook_failed'] ?> fehlgeschlagen</span>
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
                        Offene Freigabeanträge (<?= count($pendingModuleRequests) ?> ausstehend)
                    </h3>
                    <span class="badge badge-warning">Zweites Auge erforderlich</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Modul</th>
                                    <th>Zielzustand</th>
                                    <th>Antragsteller</th>
                                    <th>Begründung</th>
                                    <th>Zeitpunkt (UTC)</th>
                                    <th class="text-right">Freigabeprüfung</th>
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
                                                <span class="badge badge-success">Aktivieren</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger">Deaktivieren</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?= e($req->requesterName ?? ('Benutzer #' . (int) $req->requestedByUserId)) ?>
                                            <?php if ($isSelf): ?>
                                                <span class="badge badge-neutral">Dein Antrag</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="adm-set-reason-cell">
                                            &bdquo;<?= e($req->reason) ?>&ldquo;
                                        </td>
                                        <td class="text-mono">
                                            <?= e($req->createdAt->format('d.m.Y H:i')) ?>
                                        </td>
                                        <td class="text-right">
                                            <?php if ($isSelf): ?>
                                                <span class="badge badge-neutral" title="Vier-Augen-Prinzip: Du kannst eigene Anträge nicht selbst freigeben.">
                                                    Keine Selbstfreigabe
                                                </span>
                                            <?php else: ?>
                                                <div class="action-group">
                                                    <form method="POST" action="/admin/settings/modules/review" class="inline-form"
                                                          data-confirm="Möchtest du diesen Antrag genehmigen und das Modul umschalten?"
                                                          data-confirm-title="Antrag genehmigen"
                                                          data-confirm-type="primary"
                                                          data-confirm-btn="Genehmigen">
                                                        <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">
                                                        <input type="hidden" name="request_id" value="<?= (int) $req->id ?>">
                                                        <input type="hidden" name="decision" value="approve">
                                                        <button type="submit" class="btn btn-sm btn-secondary">
                                                            <?= svg_icon('check-circle') ?> Genehmigen
                                                        </button>
                                                    </form>
                                                    <button type="button" class="btn btn-sm btn-outline text-danger" data-adm-toggle="reject-form-<?= (int) $req->id ?>">
                                                        Ablehnen
                                                    </button>
                                                </div>
                                                <div id="reject-form-<?= (int) $req->id ?>" class="adm-set-inline-drawer d-none">
                                                    <form method="POST" action="/admin/settings/modules/review">
                                                        <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">
                                                        <input type="hidden" name="request_id" value="<?= (int) $req->id ?>">
                                                        <input type="hidden" name="decision" value="reject">
                                                        <div class="adm-set-inline-drawer-row">
                                                            <input type="text" name="review_note" class="form-control form-control-sm" placeholder="Grund für die Ablehnung (optional)">
                                                            <button type="submit" class="btn btn-sm btn-danger">Ablehnung bestätigen</button>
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
                <h3 class="adm-set-card-title"><?= svg_icon('layers') ?> Installierte Systemmodule</h3>
                <span class="badge badge-neutral"><?= count($moduleStatuses) ?> Fachmodule</span>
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
                                            <span class="badge badge-success">Aktiv</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">Inaktiv</span>
                                        <?php endif; ?>

                                        <?php if ($isLocked): ?>
                                            <span class="badge badge-info" title="Status wird über <?= e($mEnum->envKey()) ?> in der Serverumgebung gesteuert">Fixiert via .env</span>
                                        <?php endif; ?>

                                        <?php if ($isPending): ?>
                                            <span class="badge badge-warning">Freigabe ausstehend</span>
                                        <?php endif; ?>
                                    </div>

                                    <p class="adm-set-module-desc">
                                        <?= e($mEnum->description()) ?>
                                    </p>

                                    <?php if ($mEnum === \App\Enums\SystemModule::TICKETING && !$isActive): ?>
                                        <div class="adm-set-module-warn">
                                            <?= svg_icon('warning') ?>
                                            <span>Ticketing inaktiv: Ticket-Menü wird durch die schlanke Auftragsverwaltung (<code>/orders</code>) ersetzt; E-Mail-Ingest ist pausiert.</span>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="action-group">
                                    <a href="/documentation/admin?doc=<?= urlencode($mEnum->userManualDocPath()) ?>" class="btn btn-sm btn-outline" title="Benutzer-Handbuch für <?= e($mEnum->label()) ?> öffnen">
                                        <?= svg_icon('book-open') ?> Benutzer-Handbuch
                                    </a>
                                    <a href="/documentation/admin?doc=<?= urlencode($mEnum->adminManualDocPath()) ?>" class="btn btn-sm btn-outline" title="Admin-Handbuch für <?= e($mEnum->label()) ?> öffnen">
                                        <?= svg_icon('settings') ?> Admin-Handbuch
                                    </a>
                                    <?php if ($isLocked): ?>
                                        <button type="button" class="btn btn-sm btn-outline" disabled title="Über .env-Variable <?= e($mEnum->envKey()) ?> gesperrt">
                                            <?= svg_icon('lock') ?> Durch .env fixiert
                                        </button>
                                    <?php elseif ($isPending): ?>
                                        <button type="button" class="btn btn-sm btn-outline" disabled>
                                            <?= svg_icon('hourglass') ?> Antrag in Prüfung
                                        </button>
                                    <?php elseif ($isActive): ?>
                                        <button type="button" class="btn btn-sm btn-outline text-danger" data-adm-toggle="req-box-<?= e($mEnum->value) ?>">
                                            Deaktivierung beantragen
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-secondary" data-adm-toggle="req-box-<?= e($mEnum->value) ?>">
                                            Aktivierung beantragen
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
                                                Begründung für die <?= $isActive ? 'Deaktivierung' : 'Aktivierung' ?> *
                                            </label>
                                            <div class="adm-set-req-input-row">
                                                <input type="text" id="reason-<?= e($mEnum->value) ?>" name="reason" class="form-control" required minlength="10" placeholder="z. B. Wartungsarbeiten am Subsystem, schrittweise Einführung">
                                                <button type="submit" class="btn <?= $isActive ? 'btn-danger' : 'btn-secondary' ?>">
                                                    Antrag einreichen
                                                </button>
                                            </div>
                                            <small class="form-hint">
                                                Mind. 10 Zeichen; ein zweiter Administrator muss diesen Antrag bestätigen (Vier-Augen-Prinzip).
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
                <h3 class="adm-set-card-title"><?= svg_icon('clipboard') ?> Antragshistorie (Vier-Augen-Protokoll)</h3>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Modul</th>
                                <th>Zielstatus</th>
                                <th>Antragsteller</th>
                                <th>Begründung</th>
                                <th>Status</th>
                                <th>Prüfer</th>
                                <th>Prüfzeitpunkt</th>
                                <th>Prüfnotiz</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($moduleRequestsHistory === []): ?>
                                <tr>
                                    <td colspan="9" class="empty-cell text-center text-muted">
                                        Es liegen bisher keine protokollierten Anträge vor.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($moduleRequestsHistory as $h): ?>
                                    <tr>
                                        <td class="text-mono">#<?= (int) $h->id ?></td>
                                        <td><strong><?= e($h->module->label()) ?></strong></td>
                                        <td>
                                            <?php if ($h->requestedState): ?>
                                                <span class="badge badge-success">Aktivieren</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger">Deaktivieren</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= e($h->requesterName ?? ('Benutzer #' . (int) $h->requestedByUserId)) ?></td>
                                        <td class="adm-set-reason-cell"><?= e($h->reason) ?></td>
                                        <td>
                                            <?php if ($h->status === \App\Enums\ModuleRequestStatus::PENDING): ?>
                                                <span class="badge badge-warning">Ausstehend</span>
                                            <?php elseif ($h->status === \App\Enums\ModuleRequestStatus::APPROVED): ?>
                                                <span class="badge badge-success">Genehmigt</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger">Abgelehnt</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= $h->reviewerName ? e($h->reviewerName) : ($h->reviewedByUserId ? 'Benutzer #' . (int) $h->reviewedByUserId : '&ndash;') ?></td>
                                        <td class="text-mono"><?= $h->reviewedAt ? e($h->reviewedAt->format('d.m.Y H:i')) : '&ndash;' ?></td>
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
                                                <?= svg_icon('warning') ?> Modul &bdquo;<?= e($reqModule->label()) ?>&ldquo; inaktiv (Widget wird ausgeblendet)
                                            </span>
                                        <?php else: ?>
                                            <span class="badge badge-success">
                                                <?= svg_icon('check') ?> Modul &bdquo;<?= e($reqModule->label()) ?>&ldquo; aktiv
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">
                                            Basiskomponente (modulunabhängig)
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div>
                            <span class="badge <?= $wEnabled ? 'badge-primary' : 'badge-neutral' ?>">
                                <?= $wEnabled ? 'Eingeschaltet' : 'Ausgeschaltet' ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="form-actions-end">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check-circle') ?> Widget-Konfiguration speichern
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
                <h3 class="adm-set-card-title"><?= svg_icon('palette') ?> Globales Farbschema &amp; Corporate Design</h3>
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
                    <?= svg_icon('rotate-ccw') ?> Vorschau zurücksetzen
                </button>
            </div>
        </div>

        <form method="POST" action="/admin/settings/appearance" id="form-appearance-settings">
            <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

            <div class="scheme-palette-grid" role="radiogroup" aria-label="Globales Farbschema auswählen">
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
                                    <span class="badge badge-neutral">Standard</span>
                                <?php elseif ($schemeCase->isCustom()): ?>
                                    <span class="badge badge-primary">Color-Picker</span>
                                <?php else: ?>
                                    <span class="badge badge-success">WCAG AA</span>
                                <?php endif; ?>
                            </div>
                            <p class="scheme-palette-card-desc"><?= e($schemeCase->description()) ?></p>
                        </div>

                        <div class="scheme-swatch-preview" aria-hidden="true">
                            <div class="scheme-swatch-sidebar swatch-sidebar-<?= e($schemeKey) ?>">
                                Navigation
                            </div>
                            <div class="scheme-swatch-main">
                                <span class="scheme-swatch-aa swatch-text-<?= e($schemeKey) ?>" title="Typografie-Vorschau">Aa Text</span>
                                <div class="scheme-swatch-lines">
                                    <span class="scheme-swatch-line"></span>
                                    <span class="scheme-swatch-line is-short"></span>
                                </div>
                                <span class="scheme-swatch-pill swatch-primary-<?= e($schemeKey) ?>">
                                    Aktion
                                </span>
                            </div>
                        </div>
                    </label>
                <?php endforeach; ?>
            </div>

            <div id="custom-color-scheme-panel" class="scheme-custom-panel <?= $activeAppearanceScheme->isCustom() ? '' : 'd-none' ?>">
                <div class="flex-between mb-md">
                    <h4 class="m-0"><?= svg_icon('sliders') ?> Eigene Marken- &amp; Schriftfarben (Corporate Design) konfigurieren</h4>
                    <div class="action-group">
                        <button type="button" class="btn btn-outline btn-sm" id="btn-auto-tune-text-colors"
                                title="Berechnet automatisch kontraststarke Schriftfarben passend zu Primär- und Sidebar-Hintergrund">
                            <?= svg_icon('zap') ?> Schriftfarben optimal auf Hintergründe abstimmen
                        </button>
                        <button type="button" class="btn btn-outline btn-sm" id="btn-custom-colors-default">
                            <?= svg_icon('rotate-ccw') ?> Standardfarben laden
                        </button>
                    </div>
                </div>

                <div class="grid-two-col mb-md">
                    <div class="form-group mb-0">
                        <label for="custom-primary-hex">Primär- &amp; Akzentfarbe (Buttons, aktive Links, Fokus)</label>
                        <div class="scheme-color-picker-group">
                            <input type="color"
                                   id="custom-primary-picker"
                                   class="scheme-color-input-native"
                                   value="<?= e($customPrimaryVal) ?>"
                                   aria-label="Primärfarbe per Farbwähler bestimmen">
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
                        <label for="custom-sidebar-hex">Sidebar-Hintergrundfarbe (Hauptnavigation &amp; Such-Hero)</label>
                        <div class="scheme-color-picker-group">
                            <input type="color"
                                   id="custom-sidebar-picker"
                                   class="scheme-color-input-native"
                                   value="<?= e($customSidebarVal) ?>"
                                   aria-label="Sidebar-Hintergrundfarbe per Farbwähler bestimmen">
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
                        <label for="custom-text-main-hex">Haupttextfarbe (Fließtext, Überschriften &amp; Sekundär-Ableitung)</label>
                        <div class="scheme-color-picker-group">
                            <input type="color"
                                   id="custom-text-main-picker"
                                   class="scheme-color-input-native"
                                   value="<?= e($customTextMainVal) ?>"
                                   aria-label="Haupttextfarbe per Farbwähler bestimmen">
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
                        <label for="custom-text-sidebar-hex">Sidebar-Schriftfarbe (Menüpunkte &amp; Sektions-Titel)</label>
                        <div class="scheme-color-picker-group">
                            <input type="color"
                                   id="custom-text-sidebar-picker"
                                   class="scheme-color-input-native"
                                   value="<?= e($customTextSidebarVal) ?>"
                                   aria-label="Sidebar-Schriftfarbe per Farbwähler bestimmen">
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
                        <label for="custom-text-on-primary-hex">Button-Schriftfarbe auf Primärfarbe (Aktions-Buttons)</label>
                        <div class="scheme-color-picker-group">
                            <input type="color"
                                   id="custom-text-on-primary-picker"
                                   class="scheme-color-input-native"
                                   value="<?= e($customTextOnPrimaryVal) ?>"
                                   aria-label="Button-Schriftfarbe per Farbwähler bestimmen">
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
                            <div class="text-xs text-muted">Kontrast Fließtext auf Oberfläche (Ziel &ge; 4,5 : 1)</div>
                            <strong class="text-mono" id="wcag-text-main-ratio-label"><?= e(number_format($textMainContrastVal, 2, ',', '.')) ?> : 1</strong>
                        </div>
                        <span class="badge <?= $wcagTextMainOk ? 'badge-success' : 'badge-warning' ?>" id="wcag-text-main-badge">
                            <?= $wcagTextMainOk ? 'WCAG AA erfüllt' : 'Kontrast prüfen' ?>
                        </span>
                    </div>

                    <div class="scheme-wcag-box">
                        <div>
                            <div class="text-xs text-muted">Kontrast Sidebar-Schrift auf Navigation (Ziel &ge; 4,5 : 1)</div>
                            <strong class="text-mono" id="wcag-sidebar-ratio-label"><?= e(number_format($sidebarContrastVal, 2, ',', '.')) ?> : 1</strong>
                        </div>
                        <span class="badge <?= $wcagSidebarOk ? 'badge-success' : 'badge-warning' ?>" id="wcag-sidebar-badge">
                            <?= $wcagSidebarOk ? 'WCAG AA erfüllt' : 'Kontrast prüfen' ?>
                        </span>
                    </div>

                    <div class="scheme-wcag-box">
                        <div>
                            <div class="text-xs text-muted">Kontrast Button-Schrift auf Primärfarbe (Ziel &ge; 3,0 : 1)</div>
                            <strong class="text-mono" id="wcag-primary-ratio-label"><?= e(number_format($primaryContrastVal, 2, ',', '.')) ?> : 1</strong>
                        </div>
                        <span class="badge <?= $wcagPrimaryOk ? 'badge-success' : 'badge-warning' ?>" id="wcag-primary-badge">
                            <?= $wcagPrimaryOk ? 'WCAG AA erfüllt' : 'Kontrast prüfen' ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="card bg-subtle mb-lg">
                <div class="card-body flex-between">
                    <div>
                        <strong>Zusammenspiel mit dem Darstellungs-Modus (System / Hell / Dunkel)</strong>
                        <p class="text-muted text-sm mb-0">
                            Das gewählte Farbschema gilt global für alle Ansichten (inkl. Login). Jeder Benutzer entscheidet weiterhin selbst über seinen Helligkeitsmodus. Du kannst die Kombination hier direkt testen:
                        </p>
                    </div>
                    <div class="theme-switcher-group" role="group" aria-label="Helligkeitsmodus für die Live-Vorschau umschalten">
                        <button type="button" class="theme-switcher-btn" data-theme-set="system" aria-pressed="false">
                            <?= svg_icon('workstation') ?>
                            <span>System</span>
                        </button>
                        <button type="button" class="theme-switcher-btn" data-theme-set="light" aria-pressed="false">
                            <?= svg_icon('sun') ?>
                            <span>Hell</span>
                        </button>
                        <button type="button" class="theme-switcher-btn" data-theme-set="dark" aria-pressed="false">
                            <?= svg_icon('moon') ?>
                            <span>Dunkel</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="form-actions-end">
                <button type="submit" class="btn btn-primary" id="btn-save-appearance">
                    <?= svg_icon('check-circle') ?> Farbschema verbindlich speichern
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
                <h3 class="adm-set-card-title"><?= svg_icon('git-branch') ?> Steuerung der Ticket-Statusübergänge</h3>
                <span class="badge <?= $isCustomMode ? 'badge-primary' : 'badge-success' ?>">
                    <?= e($smMode->label()) ?>
                </span>
            </div>
            <form method="post" action="/admin/settings/transitions/reset" class="inline-form"
                  data-confirm="Möchtest du die Ticket-Statusübergänge wirklich auf das strikte ITIL-v4-Standardregelwerk zurücksetzen?"
                  data-confirm-title="Statusübergänge zurücksetzen"
                  data-confirm-type="warning"
                  data-confirm-btn="Zurücksetzen">
                <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">
                <button type="submit" class="btn btn-outline btn-sm">
                    <?= svg_icon('rotate-ccw') ?> Auf ITIL-Standard zurücksetzen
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
                        <div class="adm-set-mode-title">Striktes ITIL-v4-Regelwerk (Standard)</div>
                        <div class="adm-set-mode-desc">
                            Neue Tickets (<em>Neu</em>) müssen zuerst <em>Zugewiesen</em> oder <em>In Bearbeitung</em> genommen werden, bevor ein Wechsel in <em>Warten auf Kunde</em>, <em>Warten auf Drittanbieter</em> oder <em>Geschlossen</em> möglich ist.
                        </div>
                    </div>
                </label>

                <label class="card adm-set-mode-card <?= $isCustomMode ? 'is-selected' : '' ?>" id="card-mode-custom">
                    <input type="radio" name="mode" value="custom" <?= $isCustomMode ? 'checked' : '' ?>>
                    <div>
                        <div class="adm-set-mode-title">Individuell steuerbare Statusübergänge (Praxis / KMU)</div>
                        <div class="adm-set-mode-desc">
                            Freie Konfiguration aller Statusübergänge über die nachfolgende Matrix – z. B. für Rückfragen oder den direkten Abschluss unmittelbar aus dem Status <em>Neu</em>.
                        </div>
                    </div>
                </label>
            </div>

            <div class="adm-set-toolbar-bar mb-lg">
                <div>
                    <strong>Schnellvorlagen für die Übergangs-Matrix:</strong>
                    <span class="text-muted">Befüllt die Checkboxen unten per Klick.</span>
                </div>
                <div class="action-group">
                    <button type="button" class="btn btn-outline btn-sm" data-sm-preset="flexible">
                        <?= svg_icon('zap') ?> Vorlage: Praxis / KMU (Flexibel) laden
                    </button>
                    <button type="button" class="btn btn-outline btn-sm" data-sm-preset="itil">
                        <?= svg_icon('check-circle') ?> Vorlage: ITIL-Standard laden
                    </button>
                </div>
            </div>

            <div class="card mb-lg">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title">1. Übergangs-Matrix für IT-Personal (Bearbeiter, Teamleitung, Inventarverwaltung &amp; Administrator)</h3>
                    <span class="badge badge-info" id="matrix-mode-hint-badge">
                        <?= $isCustomMode ? 'Individuell editierbar' : 'ITIL-Standard aktiv' ?>
                    </span>
                </div>

                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table adm-set-matrix-table mb-0">
                            <thead>
                                <tr>
                                    <th>Von <?= svg_icon('arrow-down') ?> / Nach <?= svg_icon('arrow-right') ?></th>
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
                                                    <span title="Identischer Status">&mdash;</span>
                                                <?php else: ?>
                                                    <input type="checkbox"
                                                           class="sm-staff-checkbox adm-set-matrix-cb"
                                                           data-from="<?= e($fromKey) ?>"
                                                           data-to="<?= e($toKey) ?>"
                                                           name="staff_transitions[<?= e($fromKey) ?>][]"
                                                           value="<?= e($toKey) ?>"
                                                           <?= $isChecked ? 'checked' : '' ?>
                                                           title="Übergang von '<?= e($fromStatus->label()) ?>' nach '<?= e($toStatus->label()) ?>' erlauben">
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
                    <h3 class="adm-set-card-title">2. Übergangs-Matrix für Melder (nur eigene Tickets)</h3>
                </div>

                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table adm-set-matrix-table mb-0">
                            <thead>
                                <tr>
                                    <th>Von <?= svg_icon('arrow-down') ?> / Nach <?= svg_icon('arrow-right') ?></th>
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
                                                    <span title="Identischer Status">&mdash;</span>
                                                <?php else: ?>
                                                    <input type="checkbox"
                                                           class="sm-req-checkbox adm-set-matrix-cb"
                                                           data-from="<?= e($fromKey) ?>"
                                                           data-to="<?= e($toKey) ?>"
                                                           name="requester_transitions[<?= e($fromKey) ?>][]"
                                                           value="<?= e($toKey) ?>"
                                                           <?= $isChecked ? 'checked' : '' ?>
                                                           title="Melder-Übergang von '<?= e($fromStatus->label()) ?>' nach '<?= e($toStatus->label()) ?>' erlauben">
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
                    <h3 class="adm-set-card-title">3. Pflichtfeld-Regeln bei Statusübergängen</h3>
                </div>
                <div class="card-body">
                    <div class="adm-set-stack">
                        <label class="adm-set-check-option">
                            <input type="checkbox" id="sm-req-resolution" name="require_resolution_summary" value="1" <?= $smReqResolution ? 'checked' : '' ?>>
                            <span>
                                <strong>Lösungstext-Pflicht bei „Gelöst“ und „Geschlossen“:</strong>
                                Erfordert eine dokumentierte Lösung (<code>resolution_summary</code>, mind. 10 Zeichen), bevor ein Ticket gelöst oder geschlossen werden kann.
                            </span>
                        </label>

                        <label class="adm-set-check-option">
                            <input type="checkbox" id="sm-req-pending" name="require_pending_comment" value="1" <?= $smReqPending ? 'checked' : '' ?>>
                            <span>
                                <strong>Kommentar-/Rückfrage-Pflicht bei „Warten auf Kunde“ und „Warten auf Drittanbieter“:</strong>
                                Da diese Status die Netto-Frist (SLA) pausieren, muss ein Kommentar oder eine ausgehende E-Mail den Wartegrund dokumentieren.
                            </span>
                        </label>

                        <label class="adm-set-check-option">
                            <input type="checkbox" id="sm-req-reopen" name="require_reopen_comment" value="1" <?= $smReqReopen ? 'checked' : '' ?>>
                            <span>
                                <strong>Begründungs-Pflicht beim Wiedereröffnen („Gelöst“ / „Geschlossen“ nach „In Bearbeitung“):</strong>
                                Erfordert einen Kommentar mit dem Grund für die Wiederaufnahme der Bearbeitung.
                            </span>
                        </label>
                    </div>

                    <div class="adm-set-note-box">
                        <strong>Rollen-Invariante:</strong> Die Rolle <strong>Prüfer (<code>revisor</code>)</strong> ist systemweit schreibgeschützt und kann unabhängig von dieser Matrix keine Statuswechsel ausführen. Die Rolle <strong>Genehmiger (<code>approver</code>)</strong> steuert Freigaben gezielt über die Genehmigungsschritte eines Tickets.
                    </div>
                </div>
            </div>

            <div class="form-actions-end">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check-circle') ?> Statusübergänge speichern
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
                            OK – Alles ruhig! Wartungsarbeiten können jetzt sicher durchgeführt werden.
                        <?php elseif ($mState === 'draining'): ?>
                            Wartungsmodus aktiv – Warte auf laufende Hintergrundprozesse (Drain-Phase)...
                        <?php else: ?>
                            Normalbetrieb – Wartungsmodus ist deaktiviert
                        <?php endif; ?>
                    </div>
                    <div id="maint-status-subline" class="adm-set-maint-subline">
                        <?php if ($mState === 'ready'): ?>
                            Flag <code>/storage/maintenance.flag</code> ist gesetzt, Benutzer werden auf die Wartungsseite umgeleitet und es laufen keine Hintergrund-Worker oder DB-Prozesse mehr.
                        <?php elseif ($mState === 'draining'): ?>
                            Flag <code>/storage/maintenance.flag</code> ist gesetzt (keine neuen Aufrufe/Worker-Starts), aber es sind noch Prozesse aktiv. Bitte warte mit den Arbeiten auf das grüne OK.
                        <?php else: ?>
                            Alle Benutzer und Hintergrund-Worker arbeiten regulär. Aktiviere den Wartungsmodus vor Updates, Backups oder Infrastrukturarbeiten.
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="action-group">
                <button type="button" class="btn btn-outline btn-sm" id="btn-maint-refresh" title="Ruhe-Prüfung sofort aktualisieren">
                    <?= svg_icon('refresh') ?> Jetzt prüfen
                </button>
                <form method="post" action="/admin/settings/maintenance" id="maint-toggle-form" class="inline-form">
                    <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">
                    <input type="hidden" name="action" id="maint-form-action" value="<?= $mActive ? 'disable' : 'enable' ?>">
                    <button type="submit" id="btn-maint-toggle" class="btn <?= $mActive ? 'btn-primary' : 'btn-danger' ?>">
                        <?= $mActive ? svg_icon('unlock') . ' Wartungsmodus beenden' : svg_icon('lock') . ' Wartungsmodus aktivieren' ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="grid-two-col mb-lg">
            <div class="card">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title"><?= svg_icon('hourglass') ?> 1. Hintergrund-Worker (Dateisperren / flock)</h3>
                    <span id="maint-workers-badge" class="badge <?= ((int) ($maint['workers']['active_count'] ?? 0)) === 0 ? 'badge-success' : 'badge-warning' ?>">
                        <?= ((int) ($maint['workers']['active_count'] ?? 0)) === 0 ? 'Alle ruhig (0 aktiv)' : ((int) $maint['workers']['active_count'] . ' aktiv') ?>
                    </span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Worker</th>
                                    <th>Letzte Aktivität</th>
                                    <th class="text-right">Status</th>
                                </tr>
                            </thead>
                            <tbody id="maint-workers-tbody">
                                <?php foreach ($maint['workers']['items'] ?? [] as $w): ?>
                                    <tr>
                                        <td><?= e((string) $w['name']) ?></td>
                                        <td class="text-mono text-muted"><?= e((string) ($w['last_activity'] ?? 'Noch nie')) ?></td>
                                        <td class="text-right">
                                            <?php if (!empty($w['is_running'])): ?>
                                                <span class="badge badge-warning"><?= svg_icon('hourglass') ?> Arbeitet...</span>
                                            <?php else: ?>
                                                <span class="badge badge-success">Ruhig</span>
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
                        <h3 class="adm-set-card-title"><?= svg_icon('server') ?> 2. Laufende Queue-Jobs &amp; CLI-Prozesse</h3>
                        <?php
                        $qAndProcActive = (int) ($maint['queues']['in_progress_count'] ?? 0) + (int) ($maint['cli_processes']['active_count'] ?? 0);
                        ?>
                        <span id="maint-queues-badge" class="badge <?= $qAndProcActive === 0 ? 'badge-success' : 'badge-warning' ?>">
                            <?= $qAndProcActive === 0 ? 'Ruhig (0 in Arbeit)' : ($qAndProcActive . ' in Arbeit') ?>
                        </span>
                    </div>
                    <div class="card-body" id="maint-queues-box">
                        <div class="adm-set-kv-list" id="maint-queues-list">
                            <?php foreach ($maint['queues']['items'] ?? [] as $q): ?>
                                <div class="adm-set-kv-row">
                                    <span><?= e((string) $q['name']) ?></span>
                                    <span>
                                        <?php if ((int) ($q['in_progress'] ?? 0) > 0): ?>
                                            <strong class="text-warning"><?= (int) $q['in_progress'] ?> wird gerade versendet</strong>
                                        <?php else: ?>
                                            <span class="text-success">0 in Verarbeitung</span>
                                        <?php endif; ?>
                                        <span class="text-muted"> (<?= (int) ($q['queued'] ?? 0) ?> wartend)</span>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                            <div class="adm-set-kv-row">
                                <span>Aktive PHP-CLI-Worker-Prozesse im Container</span>
                                <span id="maint-cli-proc-count">
                                    <?php if ((int) ($maint['cli_processes']['active_count'] ?? 0) > 0): ?>
                                        <strong class="text-warning"><?= (int) $maint['cli_processes']['active_count'] ?> Prozess(e) aktiv</strong>
                                    <?php else: ?>
                                        <span class="text-success">Keine aktiven Prozesse</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header flex-between">
                        <h3 class="adm-set-card-title"><?= svg_icon('database') ?> 3. Datenbank &amp; Aktive Bearbeitungen</h3>
                        <?php
                        $dbAndLocksActive = (int) ($maint['database']['active_count'] ?? 0) + (int) ($maint['ticket_locks']['active_count'] ?? 0);
                        ?>
                        <span id="maint-db-badge" class="badge <?= $dbAndLocksActive === 0 ? 'badge-success' : 'badge-warning' ?>">
                            <?= $dbAndLocksActive === 0 ? 'Ruhig' : ($dbAndLocksActive . ' aktiv') ?>
                        </span>
                    </div>
                    <div class="card-body">
                        <div class="adm-set-kv-list">
                            <div class="adm-set-kv-row">
                                <span>Laufende DB-Abfragen / offene Transaktionen</span>
                                <span id="maint-db-detail">
                                    <?php if ((int) ($maint['database']['active_count'] ?? 0) > 0): ?>
                                        <strong class="text-warning"><?= (int) $maint['database']['active_count'] ?> aktiv</strong>
                                    <?php else: ?>
                                        <span class="text-success">0 aktiv (ruhig)</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="adm-set-kv-row">
                                <span>Aktive Ticket-Bearbeitungen (Heartbeats &lt; 60s)</span>
                                <span id="maint-locks-detail">
                                    <?php if ((int) ($maint['ticket_locks']['active_count'] ?? 0) > 0): ?>
                                        <strong class="text-warning"><?= (int) $maint['ticket_locks']['active_count'] ?> Benutzer aktiv</strong>
                                    <?php else: ?>
                                        <span class="text-success">0 aktive Bearbeitungen</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="adm-set-maint-footer text-mono">
            Letzte Ruhe-Prüfung: <span id="maint-checked-at"><?= e((string) ($maint['checked_at'] ?? '–')) ?></span> (Auto-Refresh alle 2s bei geöffnetem Tab)
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 6: SSL/TLS & HTTPS                                                  -->
    <!-- ======================================================================= -->
    <div id="tab-ssl" class="tab-content adm-set-panel <?= $activeTab === 'ssl' ? 'active' : '' ?>">
        <div class="card bg-subtle mb-lg">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('lock') ?> Aktives SSL/TLS-Zertifikat</h3>
                <div>
                    <?php if ($cert !== null && $cert->installed): ?>
                        <?php if ($cert->isExpired): ?>
                            <span class="badge badge-danger">Abgelaufen</span>
                        <?php elseif ($cert->daysRemaining <= 30): ?>
                            <span class="badge badge-warning">Gültig (noch <?= (int) $cert->daysRemaining ?> Tage)</span>
                        <?php else: ?>
                            <span class="badge badge-success">Gültig (noch <?= (int) $cert->daysRemaining ?> Tage)</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="badge badge-neutral">Kein Zertifikat installiert</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-body">
                <?php if ($cert !== null && $cert->installed): ?>
                    <div class="adm-set-meta-grid">
                        <div>
                            <div class="adm-set-meta-label">Haupt-Domain (Common Name)</div>
                            <div class="adm-set-meta-value text-mono"><?= e((string) ($cert->commonName ?? '–')) ?></div>
                        </div>

                        <div>
                            <div class="adm-set-meta-label">Aussteller (Issuer)</div>
                            <div>
                                <?= e((string) ($cert->issuerCommonName ?? $cert->issuerOrganization ?? '–')) ?>
                                <?php if (!empty($cert->issuerOrganization) && $cert->issuerOrganization !== $cert->issuerCommonName): ?>
                                    <span class="text-muted">(<?= e((string) $cert->issuerOrganization) ?>)</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div>
                            <div class="adm-set-meta-label">Gültigkeitszeitraum</div>
                            <div>
                                <?= $cert->validFrom ? e(format_local($cert->validFrom, 'd.m.Y H:i')) : '–' ?> bis<br>
                                <strong><?= $cert->validUntil ? e(format_local($cert->validUntil, 'd.m.Y H:i')) : '–' ?></strong>
                            </div>
                        </div>

                        <div>
                            <div class="adm-set-meta-label">Kryptografie &amp; Schlüssel</div>
                            <div>
                                <?= e((string) ($cert->keyType ?? 'RSA')) ?> <?= $cert->keyBits ? '(' . (int) $cert->keyBits . ' Bit)' : '' ?><br>
                                <small class="text-muted"><?= e((string) ($cert->signatureAlgorithm ?? 'SHA256withRSA')) ?></small>
                            </div>
                        </div>

                        <?php if (!empty($cert->sans)): ?>
                            <div class="adm-set-meta-span-full">
                                <div class="adm-set-meta-label">Alternative Namen (SANs)</div>
                                <div class="adm-set-tag-list">
                                    <?php foreach ($cert->sans as $san): ?>
                                        <span class="badge badge-neutral text-mono"><?= e((string) $san) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($cert->fingerprintSha256)): ?>
                            <div class="adm-set-meta-span-full">
                                <div class="adm-set-meta-label">SHA-256 Fingerprint</div>
                                <div class="adm-set-fingerprint text-mono"><?= e((string) $cert->fingerprintSha256) ?></div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="adm-set-cert-footer flex-between">
                        <span class="text-muted">
                            <?php if ($cert->hasChain): ?>
                                <?= svg_icon('check-circle') ?> Zertifikatskette (Intermediate) hinterlegt
                            <?php else: ?>
                                <?= svg_icon('info') ?> Keine separate Zertifikatskette hinterlegt
                            <?php endif; ?>
                        </span>
                        <form method="post" action="/admin/settings/ssl/delete" class="inline-form"
                              data-confirm="Möchtest du dieses SSL/TLS-Zertifikat wirklich entfernen?&#10;&#10;Hinweis: Die HTTPS-Erzwingung wird dabei automatisch deaktiviert."
                              data-confirm-title="Zertifikat entfernen">
                            <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">
                            <button type="submit" class="btn btn-outline btn-sm text-danger">
                                <?= svg_icon('trash') ?> Zertifikat entfernen
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-0">
                        Kein SSL/TLS-Zertifikat installiert. Binde nachfolgend dein X.509-Zertifikat und den privaten Schlüssel ein, um die Datenübertragung zu verschlüsseln und HTTPS systemweit erzwingen zu können.
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <form method="post" action="/admin/settings/https" class="form-stack mb-lg">
            <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

            <fieldset class="schema-fieldset">
                <legend><?= svg_icon('shield') ?> HTTPS-Erzwingung &amp; HSTS-Sicherheit</legend>

                <div class="form-group">
                    <label class="adm-set-check-option">
                        <input type="checkbox" name="force_https" value="1"
                               <?= $sslSettings->forceHttps ? 'checked' : '' ?>
                               <?= ($cert === null || !$cert->installed) ? 'disabled' : '' ?>>
                        <span>
                            <strong>HTTPS systemweit erzwingen (HTTP zu HTTPS 301-Weiterleitung)</strong><br>
                            <span class="text-muted">Leitet unverschlüsselte HTTP-Anfragen permanent (HTTP 301) auf HTTPS um.</span>
                            <?php if ($cert === null || !$cert->installed): ?>
                                <br><strong class="text-danger">Erfordert ein zuvor eingebundenes SSL/TLS-Zertifikat.</strong>
                            <?php endif; ?>
                        </span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="adm-set-check-option">
                        <input type="checkbox" name="hsts_enabled" value="1" <?= $sslSettings->hstsEnabled ? 'checked' : '' ?>>
                        <span>
                            <strong>HTTP Strict Transport Security (HSTS) aktivieren</strong><br>
                            <span class="text-muted">Sendet den Sicherheits-Header <code>Strict-Transport-Security</code> an Browser.</span>
                        </span>
                    </label>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="hsts_max_age">HSTS Gültigkeitsdauer (Sekunden) *</label>
                        <input type="number" id="hsts_max_age" name="hsts_max_age" class="form-control"
                               min="0" max="63072000" required value="<?= (int) $sslSettings->hstsMaxAge ?>">
                        <small class="form-hint">0–63072000 s (Empfohlen: 31536000 = 1 Jahr, 15768000 = 6 Monate).</small>
                    </div>

                    <div class="adm-set-checkbox-stack">
                        <label class="adm-set-check-option">
                            <input type="checkbox" name="hsts_include_subdomains" value="1" <?= $sslSettings->hstsIncludeSubdomains ? 'checked' : '' ?>>
                            <span><strong>includeSubDomains</strong> (auch für Subdomains erzwingen)</span>
                        </label>

                        <label class="adm-set-check-option">
                            <input type="checkbox" name="hsts_preload" value="1" <?= $sslSettings->hstsPreload ? 'checked' : '' ?>>
                            <span><strong>preload</strong> (Berechtigung für Browser-Preload-Listen)</span>
                        </label>
                    </div>
                </div>

                <div class="alert alert-warning mt-lg">
                    <?= svg_icon('warning') ?>
                    <span><strong>Sicherheitshinweis:</strong> Stelle sicher, dass dein Webserver (Apache/Nginx) oder Reverse-Proxy auf Port 443 erreichbar ist, bevor du die HTTPS-Erzwingung aktivierst, um Aussperrungen zu vermeiden.</span>
                </div>

                <div class="form-actions-end mt-lg">
                    <button type="submit" class="btn btn-secondary">
                        <?= svg_icon('check') ?> HTTPS-Einstellungen speichern
                    </button>
                </div>
            </fieldset>
        </form>

        <form method="post" action="/admin/settings/ssl" enctype="multipart/form-data" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

            <fieldset class="schema-fieldset">
                <legend><?= svg_icon('key') ?> SSL/TLS-Zertifikat einbinden oder aktualisieren</legend>

                <div class="form-group">
                    <label for="cert_file">1. SSL/TLS-Zertifikat (.crt, .pem, .cer)</label>
                    <div class="adm-set-file-row">
                        <input type="file" id="cert_file" name="cert_file" accept=".pem,.crt,.cer,.txt" class="form-control">
                        <span class="text-muted">oder PEM-Textfeld nutzen:</span>
                    </div>
                    <textarea name="cert_text" rows="5" class="form-control text-mono"
                              placeholder="-----BEGIN CERTIFICATE-----&#10;MII...&#10;-----END CERTIFICATE-----"></textarea>
                    <small class="form-hint">Format: X.509 PEM.</small>
                </div>

                <div class="form-group">
                    <label for="key_file">2. Privater Schlüssel (.key, .pem) *</label>
                    <div class="adm-set-file-row">
                        <input type="file" id="key_file" name="key_file" accept=".key,.pem,.txt" class="form-control">
                        <span class="text-muted">oder PEM-Textfeld nutzen:</span>
                    </div>
                    <textarea name="key_text" rows="5" class="form-control text-mono"
                              placeholder="-----BEGIN PRIVATE KEY-----&#10;MII...&#10;-----END PRIVATE KEY-----"></textarea>
                    <small class="form-hint">Format: RSA oder ECDSA PEM; Dateirechte werden auf 0600 gehärtet.</small>
                </div>

                <div class="form-group adm-set-input-medium">
                    <label for="passphrase">Passphrase für den privaten Schlüssel (optional)</label>
                    <input type="password" id="passphrase" name="passphrase" class="form-control" autocomplete="off" placeholder="Nur falls Schlüssel verschlüsselt ist">
                </div>

                <div class="form-group mb-lg">
                    <label for="chain_file">3. Zertifikatskette / Intermediate CA (optional)</label>
                    <div class="adm-set-file-row">
                        <input type="file" id="chain_file" name="chain_file" accept=".pem,.crt,.cer,.txt" class="form-control">
                        <span class="text-muted">oder PEM-Textfeld nutzen:</span>
                    </div>
                    <textarea name="chain_text" rows="4" class="form-control text-mono"
                              placeholder="-----BEGIN CERTIFICATE-----&#10;MII... (Intermediate / CA Bundle)&#10;-----END CERTIFICATE-----"></textarea>
                </div>

                <div class="flex-between">
                    <a href="/admin/settings?tab=ssl" class="btn btn-outline">Zurücksetzen</a>
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('shield') ?> Zertifikat validieren &amp; speichern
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
                <legend>CSAT &amp; Kundenbefragung</legend>

                <div class="form-group">
                    <label class="adm-set-check-option">
                        <input type="checkbox" name="csat_enabled" value="1" <?= $config->enabled ? 'checked' : '' ?>>
                        <span>
                            <strong>CSAT-Feedback-Loop global aktivieren</strong><br>
                            <span class="text-muted">Zentraler Hauptschalter. Wenn deaktiviert, werden systemweit keine Feedback-Einladungen versendet.</span>
                        </span>
                    </label>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="token_validity_days">Link-Gültigkeit (Tage) *</label>
                        <input type="number" id="token_validity_days" name="token_validity_days" class="form-control"
                               min="1" max="90" required value="<?= (int) $config->tokenValidityDays ?>">
                        <small class="form-hint">1–90 Tage (Standard: 7 Tage).</small>
                    </div>

                    <div class="form-group">
                        <label for="cooldown_days">Cooldown je Melder (Tage) *</label>
                        <input type="number" id="cooldown_days" name="cooldown_days" class="form-control"
                               min="0" max="365" required value="<?= (int) $config->cooldownDays ?>">
                        <small class="form-hint">0–365 Tage (0 = immer senden, Standard: 14 Tage).</small>
                    </div>
                </div>

                <div class="form-group adm-set-input-narrow">
                    <label for="default_sample_rate">Stichprobenquote (%) *</label>
                    <input type="number" id="default_sample_rate" name="default_sample_rate" class="form-control"
                           min="1" max="100" required value="<?= (int) $config->defaultSampleRate ?>">
                    <small class="form-hint">1–100 % (Standard: 100 %).</small>
                </div>

                <div class="adm-set-note-box">
                    <strong>3-stufige Kaskaden-Steuerung:</strong>
                    1. Globaler Hauptschalter hier &bull;
                    2. Freischaltung in der <a href="/admin/service-centers">Service-Center-Verwaltung</a> &bull;
                    3. CSAT-Option in der jeweiligen <a href="/admin/templates">Katalog-Leistung</a>.
                </div>
            </fieldset>

            <div class="flex-between">
                <a href="/admin/csat" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> CSAT-Einstellungen speichern
                </button>
            </div>
        </form>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 8: BESCHAFFUNG & COMPLIANCE-PDF DOSSIER                             -->
    <!-- ======================================================================= -->
    <?php
    $pdfSettings = $procurementPdfSettings ?? [
        'document_title'    => 'Prüf-, Compliance- & Freigabedossier zur Anwendungsbeschaffung',
        'document_subtitle' => 'Revisionssicherer Nachweis gemäß IT-Governance, Informationssicherheit (ISB) & DSGVO',
        'footer_text'       => 'ServiceAnker Compliance-Dossier | Vorgang: {request_number}',
    ];
    ?>
    <div id="tab-procurement" class="tab-content adm-set-panel <?= $activeTab === 'procurement' ? 'active' : '' ?>">
        <form method="post" action="/admin/settings/procurement-pdf" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

            <fieldset class="schema-fieldset mb-lg">
                <legend>Organisationsweiter PDF-Dossier-Standard</legend>

                <div class="form-group">
                    <label for="pdf_document_title">Dokumententitel (Hauptüberschrift im Dossier) *</label>
                    <input type="text" id="pdf_document_title" name="document_title" class="form-control"
                           value="<?= e((string) ($pdfSettings['document_title'] ?? '')) ?>" required
                           placeholder="z. B. Prüf-, Compliance- &amp; Freigabedossier zur Anwendungsbeschaffung">
                </div>

                <div class="form-group">
                    <label for="pdf_document_subtitle">Untertitel &amp; Richtlinien-Referenz *</label>
                    <input type="text" id="pdf_document_subtitle" name="document_subtitle" class="form-control"
                           value="<?= e((string) ($pdfSettings['document_subtitle'] ?? '')) ?>" required
                           placeholder="z. B. Revisionssicherer Nachweis gemäß Informationssicherheit &amp; Datenschutz">
                </div>

                <div class="form-group mb-0">
                    <label for="pdf_footer_text">Fußzeilentext auf allen Dossier-Seiten *</label>
                    <input type="text" id="pdf_footer_text" name="footer_text" class="form-control"
                           value="<?= e((string) ($pdfSettings['footer_text'] ?? '')) ?>" required
                           placeholder="ServiceAnker Freigabedossier | Vorgang: {request_number}">
                    <small class="form-hint">
                        Platzhalter <code>{request_number}</code> wird automatisch durch die jeweilige Vorgangsnummer ersetzt.
                    </small>
                </div>
            </fieldset>

            <div class="flex-between">
                <a href="/admin/settings?tab=procurement" class="btn btn-outline">Zurücksetzen</a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> PDF-Standardeinstellungen speichern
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
                    <h3 class="adm-set-card-title"><?= svg_icon('database') ?> Aktive Datenbank-Konfiguration</h3>
                    <span class="badge badge-neutral"><?= svg_icon('shield') ?> Teilweise anonymisiert</span>
                </div>
                <div>
                    <?php if (!empty($dbData['maintenance_mode'])): ?>
                        <span class="badge badge-warning"><?= svg_icon('warning') ?> Wartungsmodus aktiv</span>
                    <?php else: ?>
                        <span class="badge badge-success">Produktivbetrieb</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-body">
                <div class="adm-set-meta-grid">
                    <div>
                        <div class="adm-set-meta-label">Treiber</div>
                        <div class="adm-set-meta-value text-mono"><?= e(strtoupper((string) ($dbData['driver'] ?? 'MYSQL'))) ?></div>
                    </div>
                    <div>
                        <div class="adm-set-meta-label">Host / Server</div>
                        <div class="adm-set-meta-value text-mono"><?= e((string) ($dbData['host'] ?? '127.0.0.1')) ?>:<?= e((string) ($dbData['port'] ?? '3306')) ?></div>
                    </div>
                    <div>
                        <div class="adm-set-meta-label">Datenbankname</div>
                        <div class="adm-set-meta-value text-mono"><?= e((string) ($dbData['database'] ?? 'serviceanker')) ?></div>
                    </div>
                    <div>
                        <div class="adm-set-meta-label">Benutzer</div>
                        <div class="adm-set-meta-value text-mono"><?= e((string) ($dbData['username'] ?? 'serviceanker_user')) ?></div>
                    </div>
                    <div>
                        <div class="adm-set-meta-label">Installationsumgebung</div>
                        <div class="adm-set-meta-value"><?= e((string) ($dbData['environment_label'] ?? ($detectedDbEnvironment?->shortLabel() ?? 'Docker'))) ?></div>
                    </div>
                    <div>
                        <div class="adm-set-meta-label">Konfiguration (.env)</div>
                        <div class="adm-set-meta-value"><?= !empty($dbData['env_writable']) ? 'Beschreibbar' : 'Schreibgeschützt (Host)' ?></div>
                    </div>
                </div>
            </div>
        </div>

        <?php $dbHard = $dbHardening ?? null; ?>
        <div class="card mb-lg">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('shield') ?> RDBMS-Rollenmodell &amp; Änderungsprotokoll-Härtung</h3>
                <div>
                    <?php if ($dbHard?->isHardened): ?>
                        <span class="badge badge-success">
                            <?= svg_icon('shield') ?> <?= e((string) $dbHard->activeTierLabel) ?>
                        </span>
                    <?php else: ?>
                        <span class="badge badge-warning">
                            <?= svg_icon('warning') ?> <?= e((string) ($dbHard?->activeTierLabel ?? 'Stufe A: Single-User')) ?> (Ungehärtet)
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-body">
                <div class="adm-set-tier-grid mb-lg">
                    <div class="adm-set-tier-card <?= ($dbHard?->activeTier === 'a') ? 'is-active-a' : '' ?>">
                        <div>
                            <div class="flex-between">
                                <strong>a) Nur DDL-User</strong>
                                <?php if ($dbHard?->activeTier === 'a'): ?>
                                    <span class="badge badge-primary">Aktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Inaktiv</span>
                                <?php endif; ?>
                            </div>
                            <p class="adm-set-mode-desc">
                                Klassisches <strong>Single-User-Modell</strong> mit DDL- und DML-Rechten. Das Änderungsprotokoll (<code>audit_logs</code>) ist anwendungsseitig geschützt.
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
                                    <strong>b) mit Runtime-User</strong>
                                    <span class="badge badge-success">Empfohlen</span>
                                </div>
                                <?php if ($dbHard?->activeTier === 'b'): ?>
                                    <span class="badge badge-success">Aktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Inaktiv</span>
                                <?php endif; ?>
                            </div>
                            <p class="adm-set-mode-desc">
                                <strong>Least-Privilege (2 User):</strong> DDL exklusiv für <code>bin/migrate.php</code>; App-User hat nur DML ohne UPDATE/DELETE auf <code>audit_logs</code>.
                            </p>
                        </div>
                        <div class="adm-set-tier-env text-mono">
                            DB_MIGRATION_USERNAME=<?= e((string) ($dbHard?->migrationUser ?? 'serviceanker_migrator')) ?>
                        </div>
                    </div>

                    <div class="adm-set-tier-card <?= ($dbHard?->activeTier === 'c') ? 'is-active-c' : '' ?>">
                        <div>
                            <div class="flex-between">
                                <strong>c) Runtime + Audit-User</strong>
                                <?php if ($dbHard?->activeTier === 'c'): ?>
                                    <span class="badge badge-revisor">Aktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Inaktiv</span>
                                <?php endif; ?>
                            </div>
                            <p class="adm-set-mode-desc">
                                <strong>Enterprise-Compliance (3 User):</strong> Wie Stufe B, ergänzt um einen isolierten Read-Only Prüfer-User für SIEM-Systeme und Revision.
                            </p>
                        </div>
                        <div class="adm-set-tier-env text-mono">
                            DB_AUDIT_READONLY_USERNAME=<?= e((string) ($dbHard?->auditorUser ?? 'serviceanker_auditor')) ?>
                        </div>
                    </div>
                </div>

                <div class="adm-set-generator-box">
                    <h3 class="adm-set-card-title mb-lg">
                        <?= svg_icon('terminal') ?> Interaktiver Grant- &amp; Konfigurations-Generator
                    </h3>

                    <form id="hardening-generator-form">
                        <div class="form-group mb-lg">
                            <label>Gewünschtes Rollenmodell auswählen</label>
                            <div class="adm-set-radio-row">
                                <label class="radio-inline-label">
                                    <input type="radio" name="target_tier" value="a" <?= ($dbHard?->activeTier === 'a') ? 'checked' : '' ?>>
                                    <span><strong>a) Nur DDL-User</strong> (Single-User)</span>
                                </label>
                                <label class="radio-inline-label">
                                    <input type="radio" name="target_tier" value="b" <?= ($dbHard?->activeTier === 'b' || !$dbHard?->isHardened) ? 'checked' : '' ?>>
                                    <span><strong>b) mit Runtime-User</strong> (2-User Least Privilege)</span>
                                </label>
                                <label class="radio-inline-label">
                                    <input type="radio" name="target_tier" value="c" <?= ($dbHard?->activeTier === 'c') ? 'checked' : '' ?>>
                                    <span><strong>c) mit Runtime + Audit-User</strong> (3-User Compliance)</span>
                                </label>
                            </div>
                        </div>

                        <div class="adm-set-form-grid mb-lg">
                            <div class="form-group mb-0">
                                <label for="gen-environment">Installationsumgebung *</label>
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
                                <label for="gen-driver">RDBMS-Treiber *</label>
                                <select id="gen-driver" class="form-control" data-no-search="true" required>
                                    <option value="mysql" <?= ($dbHard?->driver === 'mysql') ? 'selected' : '' ?>>MySQL / MariaDB</option>
                                    <option value="pgsql" <?= ($dbHard?->driver === 'pgsql') ? 'selected' : '' ?>>PostgreSQL 14+</option>
                                    <option value="sqlsrv" <?= ($dbHard?->driver === 'sqlsrv') ? 'selected' : '' ?>>Microsoft SQL Server</option>
                                </select>
                            </div>

                            <div class="form-group mb-0">
                                <label for="gen-database">Datenbankname *</label>
                                <input type="text" id="gen-database" class="form-control" value="<?= e((string) ($dbHard?->database ?? 'serviceanker')) ?>" required>
                            </div>

                            <div class="form-group mb-0">
                                <label for="gen-app-user">Runtime- / App-User *</label>
                                <input type="text" id="gen-app-user" class="form-control" value="<?= e((string) ($dbHard?->runtimeUser ?? 'serviceanker_app')) ?>" required>
                            </div>

                            <div class="form-group mb-0">
                                <label for="gen-app-pass">Runtime-Passwort</label>
                                <input type="password" id="gen-app-pass" class="form-control" placeholder="Optional">
                            </div>

                            <div id="gen-box-migrator" class="form-group mb-0 <?= ($dbHard?->activeTier === 'a') ? 'd-none' : '' ?>">
                                <label for="gen-mig-user">Migrations- / DDL-User *</label>
                                <input type="text" id="gen-mig-user" class="form-control" value="<?= e((string) ($dbHard?->migrationUser ?? 'serviceanker_migrator')) ?>">
                            </div>

                            <div id="gen-box-migrator-pass" class="form-group mb-0 <?= ($dbHard?->activeTier === 'a') ? 'd-none' : '' ?>">
                                <label for="gen-mig-pass">Migrations-Passwort</label>
                                <input type="password" id="gen-mig-pass" class="form-control" placeholder="Optional">
                            </div>

                            <div id="gen-box-auditor" class="form-group mb-0 <?= ($dbHard?->activeTier === 'c') ? '' : 'd-none' ?>">
                                <label for="gen-aud-user">Audit- / Prüfer-User *</label>
                                <input type="text" id="gen-aud-user" class="form-control" value="<?= e((string) ($dbHard?->auditorUser ?? 'serviceanker_auditor')) ?>">
                            </div>

                            <div id="gen-box-auditor-pass" class="form-group mb-0 <?= ($dbHard?->activeTier === 'c') ? '' : 'd-none' ?>">
                                <label for="gen-aud-pass">Audit-Passwort</label>
                                <input type="password" id="gen-aud-pass" class="form-control" placeholder="Optional">
                            </div>

                            <?php
                            $initialDriver = (string) ($dbHard?->driver ?? 'mysql');
                            $initialHostLabel = $initialDriver === 'mysql' ? 'MySQL Host-Filter' : 'Datenbank-Schema';
                            $initialHostValue = match ($initialDriver) {
                                'pgsql'  => 'public',
                                'sqlsrv' => 'dbo',
                                default  => $detectedDbEnvironment?->defaultMysqlHostFilter() ?? '%',
                            };
                            $initialHostPlaceholder = match ($initialDriver) {
                                'pgsql'  => 'public',
                                'sqlsrv' => 'dbo',
                                default  => '% (Docker) oder localhost',
                            };
                            ?>
                            <div class="form-group mb-0">
                                <label for="gen-host" id="gen-host-label"><?= e($initialHostLabel) ?></label>
                                <input type="text" id="gen-host" class="form-control" value="<?= e($initialHostValue) ?>" placeholder="<?= e($initialHostPlaceholder) ?>">
                            </div>
                        </div>

                        <div class="action-group">
                            <button type="submit" class="btn btn-secondary">
                                <?= svg_icon('terminal') ?> SQL-Grant-Skript &amp; .env generieren
                            </button>
                            <button type="button" class="btn btn-outline" id="btn-verify-hardening">
                                <?= svg_icon('shield') ?> Härtungsstatus &amp; Berechtigungen live prüfen
                            </button>
                        </div>
                    </form>

                    <div id="hardening-results-area" class="adm-set-results-area d-none">
                        <div id="hardening-tier-summary" class="adm-set-tier-summary mb-lg"></div>

                        <div class="grid-two-col mb-lg">
                            <div>
                                <div class="adm-set-code-header">
                                    <strong>1. RDBMS-Berechtigungsskript (im DBMS ausführen):</strong>
                                    <div class="action-group">
                                        <button type="button" class="btn btn-outline btn-sm" data-copy-hardening="hardening-sql-output">
                                            <?= svg_icon('copy') ?> Kopieren
                                        </button>
                                        <button type="button" class="btn btn-outline btn-sm" id="btn-download-hardening-sql">
                                            <?= svg_icon('download') ?> Als .sql
                                        </button>
                                    </div>
                                </div>
                                <textarea id="hardening-sql-output" class="adm-set-code-textarea" readonly aria-label="RDBMS-Berechtigungsskript"></textarea>
                            </div>

                            <div>
                                <div class="adm-set-code-header">
                                    <strong>2. Konfiguration für die Datei <code>.env</code>:</strong>
                                    <button type="button" class="btn btn-outline btn-sm" data-copy-hardening="hardening-env-output">
                                        <?= svg_icon('copy') ?> Kopieren
                                    </button>
                                </div>
                                <textarea id="hardening-env-output" class="adm-set-code-textarea is-env" readonly aria-label=".env Konfiguration"></textarea>
                            </div>
                        </div>

                        <div id="hardening-instructions-panel" class="adm-set-env-guide">
                            <div class="adm-set-env-guide-header">
                                <strong class="adm-set-card-title"><?= svg_icon('server') ?> Nächste Schritte nach Installationsumgebung</strong>
                                <div id="hardening-env-tabs" class="adm-set-env-tabs" role="tablist" aria-label="Installationsumgebung wählen"></div>
                            </div>
                            <div id="hardening-env-warnings" class="adm-set-env-warnings d-none"></div>
                            <div id="hardening-env-steps" class="adm-set-env-steps"></div>
                        </div>
                    </div>

                    <div id="hardening-verification-box" class="adm-set-results-area d-none">
                        <h3 class="adm-set-card-title mb-lg">
                            <?= svg_icon('shield') ?> Ergebnisse der Live-Berechtigungsprüfung
                        </h3>
                        <div id="hardening-checks-list" class="adm-set-checks-list"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="adm-set-card-title"><?= svg_icon('refresh-cw') ?> Live-Migrationsassistent (Bring Your Own Database)</h3>
            </div>

            <div class="card-body">
                <div id="migration-alert" class="alert d-none mb-lg"></div>

                <form id="db-migration-form"
                      data-is-docker="<?= !empty($dbData['is_docker']) ? '1' : '0' ?>"
                      data-env-writable="<?= !empty($dbData['env_writable']) ? '1' : '0' ?>">
                    <div class="adm-set-form-grid mb-lg">
                        <div class="form-group mb-0">
                            <label for="target-driver">Ziel-Datenbanksystem *</label>
                            <select id="target-driver" class="form-control" data-no-search="true" required>
                                <option value="sqlsrv">Microsoft SQL Server (T-SQL / sqlsrv)</option>
                                <option value="pgsql">PostgreSQL 14+ (pdo_pgsql)</option>
                                <option value="mysql">Externes MySQL 8.x / MariaDB (pdo_mysql)</option>
                            </select>
                        </div>

                        <div class="form-group mb-0">
                            <label for="target-host">Host / IP-Adresse *</label>
                            <input type="text" id="target-host" class="form-control" placeholder="z. B. sqlserver.corp.local" required>
                        </div>

                        <div class="form-group mb-0">
                            <label for="target-port">TCP-Port *</label>
                            <input type="number" id="target-port" class="form-control" value="1433" required>
                            <small class="form-hint" id="port-hint">Standard-Port für MS-SQL: 1433</small>
                        </div>

                        <div class="form-group mb-0">
                            <label for="target-database">Datenbankname *</label>
                            <input type="text" id="target-database" class="form-control" value="serviceanker_prod" required>
                            <small class="form-hint">Ziel-Datenbank muss bereits existieren.</small>
                        </div>

                        <div class="form-group mb-0">
                            <label for="target-username">Benutzername *</label>
                            <input type="text" id="target-username" class="form-control" placeholder="sa_serviceanker" required>
                            <small class="form-hint">Benötigt DDL-Rechte (CREATE, ALTER, DROP).</small>
                        </div>

                        <div class="form-group mb-0">
                            <label for="target-password">Passwort *</label>
                            <input type="password" id="target-password" class="form-control" required>
                        </div>
                    </div>

                    <div id="sqlsrv-options" class="adm-set-driver-options mb-lg">
                        <strong>Optionen für Microsoft SQL Server:</strong>
                        <div class="adm-set-radio-row">
                            <label class="radio-inline-label">
                                <input type="checkbox" id="sqlsrv-trust-cert" checked>
                                <span>Server-Zertifikat vertrauen (Self-Signed / Internal CA)</span>
                            </label>
                            <label class="radio-inline-label">
                                <input type="checkbox" id="sqlsrv-encrypt" checked>
                                <span>Verbindung verschlüsseln (Encrypt=true)</span>
                            </label>
                        </div>
                    </div>

                    <div id="pgsql-options" class="adm-set-driver-options mb-lg d-none">
                        <strong>Optionen für PostgreSQL:</strong>
                        <div class="form-group adm-set-input-medium mb-0 mt-lg">
                            <label for="pgsql-ssl-mode">SSL-Modus</label>
                            <select id="pgsql-ssl-mode" class="form-control" data-no-search="true">
                                <option value="prefer" selected>prefer (Fallback erlaubt)</option>
                                <option value="require">require (SSL zwingend)</option>
                                <option value="disable">disable (Klartext)</option>
                            </select>
                        </div>
                    </div>

                    <div class="adm-set-mig-actions">
                        <button type="button" id="btn-test-conn" class="btn btn-secondary">
                            <?= svg_icon('plug') ?> 1. Verbindung testen &amp; DDL prüfen
                        </button>

                        <button type="button" id="btn-start-mig" class="btn btn-primary" disabled>
                            <?= svg_icon('refresh-cw') ?> 2. Live-Migration starten
                        </button>

                        <?php if (!empty($dbData['maintenance_mode'])): ?>
                            <button type="button" id="btn-cancel-mig" class="btn btn-outline text-danger">
                                <?= svg_icon('warning') ?> Wartungsmodus aufheben
                            </button>
                        <?php endif; ?>
                    </div>
                </form>

                <div id="migration-progress-card" class="adm-set-mig-progress d-none">
                    <div class="flex-between">
                        <strong id="progress-phase-label">Initialisiere Migration...</strong>
                        <span id="progress-percent-label" class="text-mono fw-bold text-primary">0%</span>
                    </div>

                    <div class="adm-set-progress adm-set-progress-lg mt-lg">
                        <div id="migration-progress-bar" class="adm-set-progress-bar"></div>
                    </div>

                    <div class="flex-between">
                        <span class="adm-set-meta-label mb-0">Echtzeit-Migrationsprotokoll</span>
                        <span id="progress-detail-label" class="text-mono text-muted">Bereit</span>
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
        ?>

        <?php if (!empty($docVisGroups)): ?>
            <div class="card mb-lg">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title"><?= svg_icon('book-open') ?> Sichtbarkeit der Benutzer-Handbücher</h3>
                    <span class="badge badge-neutral"><?= (int) $docVisEffectiveCount ?> / <?= count($docVisItems) ?> für Benutzer sichtbar</span>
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
                                                                <?= svg_icon('warning') ?> Modul &bdquo;<?= e($reqMod->label()) ?>&ldquo; inaktiv (automatisch ausgeblendet)
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge badge-success">
                                                                <?= svg_icon('check') ?> Modul &bdquo;<?= e($reqMod->label()) ?>&ldquo; aktiv
                                                            </span>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <span class="badge badge-neutral">
                                                            Basiskomponente (modulunabhängig)
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>

                                        <div>
                                            <?php if ($item->effectiveVisible): ?>
                                                <span class="badge badge-success">Sichtbar</span>
                                            <?php elseif (!$item->isModuleActive): ?>
                                                <span class="badge badge-neutral">Modul inaktiv</span>
                                            <?php else: ?>
                                                <span class="badge badge-warning">Ausgeblendet</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>

                        <div class="form-actions-end">
                            <button type="submit" class="btn btn-primary">
                                <?= svg_icon('check-circle') ?> Sichtbarkeit speichern
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <div class="adm-set-toolbar-bar mb-lg">
            <div>
                <div class="adm-doc-badges">
                    <span class="badge badge-info">Documentation-as-Code</span>
                    <span class="badge badge-success">Integrität synchron</span>
                    <span class="badge badge-neutral">docs/<?= e($tabSelectedDoc) ?></span>
                    <span class="text-muted">Dateigröße: <?= e(number_format((int) ($techDocSize ?? 0), 0, ',', '.')) ?> Bytes</span>
                </div>
                <h3 class="adm-doc-title"><?= e((string) ($selectedDocTitle ?? 'Dokumentation')) ?></h3>
            </div>
            <div class="action-group">
                <a href="/documentation/admin?doc=<?= urlencode($tabSelectedDoc) ?>" class="btn btn-outline btn-sm">
                    <?= svg_icon('external-link') ?> Im Dokumentations-Center öffnen
                </a>
            </div>
        </div>

        <div class="doc-explorer-container">
            <div class="doc-explorer-sidebar">
                <div class="doc-explorer-sidebar-header">
                    <strong class="doc-explorer-sidebar-title"><?= svg_icon('book-open') ?> Dokumente (/docs)</strong>
                    <span class="badge badge-neutral"><?= (int) $tabDocCount ?> Dateien</span>
                </div>
                <input type="search" id="doc-filter-input" class="form-control form-control-sm doc-explorer-search" placeholder="Dokument filtern..." aria-label="Dokument filtern">

                <div class="doc-explorer-list" id="doc-catalog-list">
                    <?php if (!empty($docCatalog['master'])): ?>
                        <div class="doc-category-title"><?= svg_icon('book-open') ?> Master-Dokumentation</div>
                        <?php foreach ($docCatalog['master'] as $doc): ?>
                            <a href="/admin/settings?tab=documentation&doc=<?= urlencode((string) $doc['path']) ?>" class="doc-item-link <?= $tabSelectedDoc === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                                <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                                <div class="doc-item-meta">
                                    <span><?= e((string) $doc['filename']) ?></span>
                                    <span><?= e(number_format(((int) $doc['size']) / 1024, 1, ',', '.')) ?> KB</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if (!empty($docCatalog['module_user_manuals'])): ?>
                        <div class="doc-category-title"><?= svg_icon('layers') ?> Modul-Handbücher (Anwender)</div>
                        <?php foreach ($docCatalog['module_user_manuals'] as $doc): ?>
                            <a href="/admin/settings?tab=documentation&doc=<?= urlencode((string) $doc['path']) ?>" class="doc-item-link <?= $tabSelectedDoc === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                                <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                                <div class="doc-item-meta">
                                    <span><?= e((string) $doc['filename']) ?></span>
                                    <span><?= e(number_format(((int) $doc['size']) / 1024, 1, ',', '.')) ?> KB</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if (!empty($docCatalog['module_admin_manuals'])): ?>
                        <div class="doc-category-title"><?= svg_icon('settings') ?> Modul-Handbücher (Administration)</div>
                        <?php foreach ($docCatalog['module_admin_manuals'] as $doc): ?>
                            <a href="/admin/settings?tab=documentation&doc=<?= urlencode((string) $doc['path']) ?>" class="doc-item-link <?= $tabSelectedDoc === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                                <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                                <div class="doc-item-meta">
                                    <span><?= e((string) $doc['filename']) ?></span>
                                    <span><?= e(number_format(((int) $doc['size']) / 1024, 1, ',', '.')) ?> KB</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if (!empty($docCatalog['architecture'])): ?>
                        <div class="doc-category-title"><?= svg_icon('shield') ?> Architektur &amp; Richtlinien</div>
                        <?php foreach ($docCatalog['architecture'] as $doc): ?>
                            <a href="/admin/settings?tab=documentation&doc=<?= urlencode((string) $doc['path']) ?>" class="doc-item-link <?= $tabSelectedDoc === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                                <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                                <div class="doc-item-meta">
                                    <span><?= e((string) $doc['filename']) ?></span>
                                    <span><?= e(number_format(((int) $doc['size']) / 1024, 1, ',', '.')) ?> KB</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if (!empty($docCatalog['features'])): ?>
                        <div class="doc-category-title"><?= svg_icon('sparkles') ?> Feature-Spezifikationen</div>
                        <?php foreach ($docCatalog['features'] as $doc): ?>
                            <a href="/admin/settings?tab=documentation&doc=<?= urlencode((string) $doc['path']) ?>" class="doc-item-link <?= $tabSelectedDoc === $doc['path'] ? 'active' : '' ?>" data-name="<?= e(strtolower((string) $doc['title'] . ' ' . (string) $doc['filename'])) ?>">
                                <span class="doc-item-title"><?= e((string) $doc['title']) ?></span>
                                <div class="doc-item-meta">
                                    <span><?= e((string) $doc['filename']) ?></span>
                                    <span><?= e(number_format(((int) $doc['size']) / 1024, 1, ',', '.')) ?> KB</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="doc-viewer-wrapper">
                <div id="techdoc-viewer" class="card markdown-body adm-set-techdoc-viewer">
                    <div id="top"></div>
                    <?= $techDocHtml ?? '' ?>
                    <div class="doc-viewer-footer">
                        <p class="adm-doc-footer-text">ServiceAnker Documentation-as-Code &bull; Stand: <?= e(date('Y-m-d')) ?></p>
                        <a href="#top" class="btn btn-outline btn-sm"><?= svg_icon('arrow-up') ?> Nach oben</a>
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
