<?php
declare(strict_types=1);

/**
 * Systemeinstellungen: Plattform & Oberfläche (F-099).
 *
 * @var array<string, \App\DTOs\Module\ModuleStatusInfoDto> $moduleStatuses
 * @var list<\App\Models\ModuleStateChangeRequest>|null $pendingModuleRequests
 * @var list<\App\Models\ModuleStateChangeRequest>|null $moduleRequestsHistory
 * @var list<array<string, mixed>> $dashboardWidgets
 * @var \App\DTOs\AppearanceSettingsDto|null $appearanceSettings
 * @var \App\DTOs\BrandingSettingsDto|null $brandingSettings
 * @var list<\App\Enums\ColorScheme>|null $colorSchemeCases
 * @var list<\App\Enums\DarkModeMood>|null $darkModeMoodCases
 * @var list<\App\Enums\BrandLogoDisplayMode>|null $brandLogoDisplayCases
 * @var array<string, array<string, mixed>>|null $studioPresets
 * @var \App\DTOs\LocalizationSettingsDto|null $localizationSettings
 * @var array<string, array{manifest: \App\DTOs\LocaleManifestDto, translatedKeys: int, referenceKeys: int, coveragePercent: int}>|null $localeCoverageStats
 * @var list<\App\DTOs\Documentation\DocumentationVisibilityItemDto>|null $docVisibilityItems
 * @var int|null $currentUserId
 * @var string $activeTab
 * @var bool|null $isDemoMode
 */
$moduleStatuses        = $moduleStatuses ?? [];
$pendingModuleRequests = $pendingModuleRequests ?? [];
$moduleRequestsHistory = $moduleRequestsHistory ?? [];
$dashboardWidgets      = $dashboardWidgets ?? [];
$currentUserId         = (int) ($currentUserId ?? 0);
$isDemoMode            = isset($isDemoMode) ? (bool) $isDemoMode : \App\Core\DemoMode::isEnabled();
$colorSchemeCases      = is_array($colorSchemeCases ?? null) ? $colorSchemeCases : \App\Enums\ColorScheme::cases();
$darkModeMoodCases     = is_array($darkModeMoodCases ?? null) ? $darkModeMoodCases : \App\Enums\DarkModeMood::cases();
$brandLogoDisplayCases = is_array($brandLogoDisplayCases ?? null) ? $brandLogoDisplayCases : \App\Enums\BrandLogoDisplayMode::cases();
$studioPresets         = is_array($studioPresets ?? null) ? $studioPresets : [];
$locCfg                = $localizationSettings ?? null;
$locStats              = is_array($localeCoverageStats ?? null) ? $localeCoverageStats : [];
$docVisItems           = is_array($docVisibilityItems ?? null) ? $docVisibilityItems : [];

$brandingCfg = ($brandingSettings instanceof \App\DTOs\BrandingSettingsDto)
    ? $brandingSettings
    : new \App\DTOs\BrandingSettingsDto();

$activeAppearanceScheme = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->colorScheme
    : \App\Enums\ColorScheme::BLUE;
$darkSyncEnabled = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->darkSyncEnabled
    : true;
$activeDarkMood = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->darkMood
    : \App\Enums\DarkModeMood::SLATE;
$lightPaletteDto = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->resolvedLightPalette()
    : \App\DTOs\CustomModePaletteDto::defaultLight();
$darkPaletteDto = ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto)
    ? $appearanceSettings->resolvedDarkPalette()
    : \App\DTOs\CustomModePaletteDto::defaultDark();

$resolvedTokensByMode = [
    'light' => ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto && $appearanceSettings->resolvedLightTokens !== [])
        ? $appearanceSettings->resolvedLightTokens
        : [],
    'dark'  => ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto && $appearanceSettings->resolvedDarkTokens !== [])
        ? $appearanceSettings->resolvedDarkTokens
        : [],
];
$contrastByMode = [
    'light' => ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto) ? $appearanceSettings->lightContrast : [],
    'dark'  => ($appearanceSettings instanceof \App\DTOs\AppearanceSettingsDto) ? $appearanceSettings->darkContrast : [],
];
$palettesByMode = [
    'light' => $lightPaletteDto,
    'dark'  => $darkPaletteDto,
];

$savedStudioStateJson = (string) json_encode([
    'color_scheme'      => $activeAppearanceScheme->value,
    'dark_sync_enabled' => $darkSyncEnabled,
    'dark_mood'         => $activeDarkMood->value,
    'light'             => $lightPaletteDto->toArray(),
    'dark'              => $darkPaletteDto->toArray(),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

$studioPresetsJson = (string) json_encode($studioPresets, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$defaultLightJson  = (string) json_encode(\App\DTOs\CustomModePaletteDto::defaultLight()->toArray(), JSON_UNESCAPED_SLASHES);
$defaultDarkJson   = (string) json_encode(\App\DTOs\CustomModePaletteDto::defaultDark()->toArray(), JSON_UNESCAPED_SLASHES);

$csrfToken = e(\App\Core\Session::getCsrfToken());
?>
<div class="card mb-lg" id="admin-settings-root" data-admin-settings>
    <div class="adm-set-tabs" role="tablist">
        <button type="button" class="tab-btn <?= $activeTab === 'modules' ? 'active' : '' ?>" data-tab="tab-modules">
            <?= svg_icon('layers') ?> <?= _e('admin_settings.settings.tabs.modules') ?>
            <?php if ($pendingModuleRequests !== []): ?>
                <span class="badge badge-warning"><?= _e('admin_settings.settings.tabs.modules_pending_badge', ['count' => count($pendingModuleRequests)]) ?></span>
            <?php endif; ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'appearance' ? 'active' : '' ?>" data-tab="tab-appearance">
            <?= svg_icon('palette') ?> <?= _e('admin_settings.settings.tabs.appearance') ?>
            <span class="badge <?= $activeAppearanceScheme->isCustom() ? 'badge-primary' : 'badge-neutral' ?>" id="tab-appearance-badge">
                <?= e($activeAppearanceScheme->shortLabel()) ?>
            </span>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'localization' ? 'active' : '' ?>" data-tab="tab-localization">
            <?= svg_icon('globe') ?> <?= _e('admin_settings.settings.tabs.localization') ?>
            <?php if ($locCfg !== null): ?>
                <span class="badge badge-neutral"><?= (int) count($locCfg->enabledLocales) ?></span>
            <?php endif; ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'dashboard' ? 'active' : '' ?>" data-tab="tab-dashboard">
            <?= svg_icon('grid') ?> <?= _e('admin_settings.settings.tabs.dashboard') ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'documentation' ? 'active' : '' ?>" data-tab="tab-documentation">
            <?= svg_icon('book-open') ?> <?= _e('admin_settings.settings.tabs.documentation') ?>
        </button>
    </div>

    <!-- TAB 2: MODULE & FUNKTIONEN                                              -->
    <!-- ======================================================================= -->
    <div id="tab-modules" class="tab-content adm-set-panel <?= $activeTab === 'modules' ? 'active' : '' ?>">
        <?php if ($pendingModuleRequests !== []): ?>
            <div class="card adm-set-card-warning mb-lg" data-table-fullscreen-card="true" data-fs-key="admin_platform_pending_modules">
                <div class="card-header flex-between">
                    <h3 class="adm-set-card-title text-warning">
                        <?= svg_icon('hourglass') ?>
                        <?= _e('admin_settings.modules.pending_heading', ['count' => count($pendingModuleRequests)]) ?>
                    </h3>
                    <span class="badge badge-warning"><?= _e('admin_settings.modules.second_eye_required') ?></span>
                </div>
                <div class="card-body p-none">
                    <div class="table-responsive">
                        <table class="table table-hover mb-none">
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
                                                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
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
                                                <div id="reject-form-<?= (int) $req->id ?>" class="adm-set-inline-drawer is-hidden">
                                                    <form method="POST" action="/admin/settings/modules/review">
                                                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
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
                <?php
                $tableFooterTotal = count($pendingModuleRequests);
                $tableFooterKey = 'admin_platform_pending_modules';
                require __DIR__ . '/../../partials/table_footer.php';
                ?>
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
                                <div id="req-box-<?= e($mEnum->value) ?>" class="adm-set-req-drawer is-hidden">
                                    <form method="POST" action="/admin/settings/modules/request">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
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

        <div class="card" data-table-fullscreen-card="true" data-fs-key="admin_platform_module_history">
            <div class="card-header">
                <h3 class="adm-set-card-title"><?= svg_icon('clipboard') ?> <?= _e('admin_settings.modules.history_heading') ?></h3>
            </div>
            <div class="card-body p-none">
                <div class="table-responsive">
                    <table class="table table-hover mb-none">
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
            <?php
            $tableFooterTotal = count($moduleRequestsHistory);
            $tableFooterKey = 'admin_platform_module_history';
            require __DIR__ . '/../../partials/table_footer.php';
            ?>
        </div>
    </div>

    <!-- TAB 3B: ERSCHEINUNGSBILD, WHITE-LABELING & CORPORATE-DESIGN-STUDIO (F-062 / F-116) -->
    <!-- ======================================================================= -->
    <div id="tab-appearance" class="tab-content adm-set-panel <?= $activeTab === 'appearance' ? 'active' : '' ?>">

        <!-- KARTE 1: MARKENIDENTITÄT & WHITE-LABELING (SCHEMA-UNABHÄNGIG) -->
        <div class="card mb-lg" id="branding-settings-card">
            <div class="card-header flex-between">
                <h3 class="adm-set-card-title"><?= svg_icon('image') ?> <?= _e('admin_settings.branding.heading') ?></h3>
                <?php if ($isDemoMode): ?>
                    <span class="badge badge-neutral" id="branding-demo-locked-badge">
                        <?= svg_icon('lock') ?> <?= _e('admin_settings.branding.demo_locked_badge') ?>
                    </span>
                <?php else: ?>
                    <span class="badge <?= ($brandingCfg->hasCustomAppName || $brandingCfg->hasCustomLogoLight || $brandingCfg->hasCustomLogoDark || $brandingCfg->hasCustomFavicon) ? 'badge-primary' : 'badge-neutral' ?>">
                        <?= e($brandingCfg->appName) ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($isDemoMode): ?>
                    <div class="alert alert-warning mb-md" role="status" id="branding-demo-locked-notice">
                        <?= svg_icon('lock') ?>
                        <strong><?= _e('admin_settings.branding.demo_locked_prefix') ?></strong>
                        <?= _e('admin_settings.branding.demo_locked_notice') ?>
                    </div>
                <?php endif; ?>

                <form method="POST"
                      action="/admin/settings/branding"
                      enctype="multipart/form-data"
                      id="form-branding-settings"<?= $isDemoMode ? ' class="branding-form-demo-locked" data-demo-locked="1"' : '' ?>>
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <fieldset class="branding-demo-fieldset"<?= $isDemoMode ? ' disabled' : '' ?>>
                        <div class="grid-two-col mb-md">
                            <div class="form-group mb-none">
                                <label for="brand-name-input"><?= _e('admin_settings.branding.app_name_label') ?></label>
                                <input type="text"
                                       id="brand-name-input"
                                       name="brand_name"
                                       class="form-control"
                                       value="<?= e($brandingCfg->appName) ?>"
                                       maxlength="60"
                                       required
                                       <?= $isDemoMode ? 'disabled' : '' ?>
                                       placeholder="<?= _e('admin_settings.branding.app_name_ph') ?>">
                                <small class="form-hint"><?= _e('admin_settings.branding.app_name_hint') ?></small>
                            </div>

                            <div class="form-group mb-none">
                                <label for="brand-tagline-input"><?= _e('admin_settings.branding.tagline_label') ?></label>
                                <input type="text"
                                       id="brand-tagline-input"
                                       name="brand_tagline"
                                       class="form-control"
                                       value="<?= e($brandingCfg->loginTagline) ?>"
                                       maxlength="140"
                                       <?= $isDemoMode ? 'disabled' : '' ?>
                                       placeholder="<?= _e('admin_settings.branding.tagline_ph') ?>">
                                <small class="form-hint"><?= _e('admin_settings.branding.tagline_hint') ?></small>
                            </div>
                        </div>

                        <div class="branding-upload-grid mb-md">
                            <!-- Logo Hell / Standard -->
                            <div class="branding-upload-box">
                                <div class="branding-upload-head">
                                    <label for="brand-logo-light-input" class="text-bold mb-none"><?= _e('admin_settings.branding.logo_light_label') ?></label>
                                    <span class="badge <?= $brandingCfg->hasCustomLogoLight ? 'badge-success' : 'badge-neutral' ?>">
                                        <?= $brandingCfg->hasCustomLogoLight ? _e('admin_settings.branding.status_uploaded') : _e('admin_settings.common.standard') ?>
                                    </span>
                                </div>
                                <div class="branding-preview-stage is-light-canvas" data-brand-preview-stage="logo_light">
                                    <?php if ($brandingCfg->hasCustomLogoLight): ?>
                                        <img src="<?= e($brandingCfg->logoLightUrl) ?>" alt="<?= e($brandingCfg->appName) ?>" class="branding-preview-img">
                                    <?php else: ?>
                                        <span class="branding-preview-empty"><?= svg_icon('anchor') ?> <?= _e('admin_settings.branding.no_logo_uploaded') ?></span>
                                    <?php endif; ?>
                                </div>
                                <input type="file"
                                       id="brand-logo-light-input"
                                       name="brand_logo_light"
                                       class="form-control form-control-sm"
                                       accept=".png,.webp,.svg,image/png,image/webp,image/svg+xml"
                                       <?= $isDemoMode ? 'disabled' : '' ?>
                                       data-brand-file-input="logo_light">
                                <small class="form-hint"><?= _e('admin_settings.branding.logo_light_hint') ?></small>
                                <?php if ($brandingCfg->hasCustomLogoLight): ?>
                                    <label class="branding-remove-label">
                                        <input type="checkbox" name="remove_brand_logo_light" value="1"<?= $isDemoMode ? ' disabled' : '' ?>>
                                        <span><?= svg_icon('trash') ?> <?= _e('admin_settings.branding.remove_logo_light') ?></span>
                                    </label>
                                <?php endif; ?>
                            </div>

                            <!-- Logo Dunkel / Sidebar -->
                            <div class="branding-upload-box">
                                <div class="branding-upload-head">
                                    <label for="brand-logo-dark-input" class="text-bold mb-none"><?= _e('admin_settings.branding.logo_dark_label') ?></label>
                                    <span class="badge <?= $brandingCfg->hasCustomLogoDark ? 'badge-success' : 'badge-neutral' ?>">
                                        <?= $brandingCfg->hasCustomLogoDark ? _e('admin_settings.branding.status_uploaded') : _e('admin_settings.branding.status_optional') ?>
                                    </span>
                                </div>
                                <div class="branding-preview-stage is-dark-canvas" data-brand-preview-stage="logo_dark">
                                    <?php if ($brandingCfg->hasCustomLogoDark): ?>
                                        <img src="<?= e($brandingCfg->logoDarkUrl) ?>" alt="<?= e($brandingCfg->appName) ?>" class="branding-preview-img">
                                    <?php else: ?>
                                        <span class="branding-preview-empty"><?= svg_icon('anchor') ?> <?= _e('admin_settings.branding.no_logo_dark_uploaded') ?></span>
                                    <?php endif; ?>
                                </div>
                                <input type="file"
                                       id="brand-logo-dark-input"
                                       name="brand_logo_dark"
                                       class="form-control form-control-sm"
                                       accept=".png,.webp,.svg,image/png,image/webp,image/svg+xml"
                                       <?= $isDemoMode ? 'disabled' : '' ?>
                                       data-brand-file-input="logo_dark">
                                <small class="form-hint"><?= _e('admin_settings.branding.logo_dark_hint') ?></small>
                                <?php if ($brandingCfg->hasCustomLogoDark): ?>
                                    <label class="branding-remove-label">
                                        <input type="checkbox" name="remove_brand_logo_dark" value="1"<?= $isDemoMode ? ' disabled' : '' ?>>
                                        <span><?= svg_icon('trash') ?> <?= _e('admin_settings.branding.remove_logo_dark') ?></span>
                                    </label>
                                <?php endif; ?>
                            </div>

                            <!-- Favicon -->
                            <div class="branding-upload-box">
                                <div class="branding-upload-head">
                                    <label for="brand-favicon-input" class="text-bold mb-none"><?= _e('admin_settings.branding.favicon_label') ?></label>
                                    <span class="badge <?= $brandingCfg->hasCustomFavicon ? 'badge-success' : 'badge-neutral' ?>">
                                        <?= $brandingCfg->hasCustomFavicon ? _e('admin_settings.branding.status_uploaded') : _e('admin_settings.common.standard') ?>
                                    </span>
                                </div>
                                <div class="branding-preview-stage is-light-canvas" data-brand-preview-stage="favicon">
                                    <img src="<?= e($brandingCfg->faviconUrl) ?>" alt="Favicon" class="branding-preview-img is-favicon">
                                </div>
                                <input type="file"
                                       id="brand-favicon-input"
                                       name="brand_favicon"
                                       class="form-control form-control-sm"
                                       accept=".ico,.png,.webp,.svg,image/x-icon,image/vnd.microsoft.icon,image/png,image/webp,image/svg+xml"
                                       <?= $isDemoMode ? 'disabled' : '' ?>
                                       data-brand-file-input="favicon">
                                <small class="form-hint"><?= _e('admin_settings.branding.favicon_hint') ?></small>
                                <?php if ($brandingCfg->hasCustomFavicon): ?>
                                    <label class="branding-remove-label">
                                        <input type="checkbox" name="remove_brand_favicon" value="1"<?= $isDemoMode ? ' disabled' : '' ?>>
                                        <span><?= svg_icon('trash') ?> <?= _e('admin_settings.branding.remove_favicon') ?></span>
                                    </label>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="branding-option-row mb-md">
                            <div class="form-group mb-none">
                                <label for="brand-logo-display-select"><?= _e('admin_settings.branding.logo_display_label') ?></label>
                                <select id="brand-logo-display-select" name="brand_logo_display" class="form-control"<?= $isDemoMode ? ' disabled' : '' ?>>
                                    <?php foreach ($brandLogoDisplayCases as $dispCase): ?>
                                        <option value="<?= e($dispCase->value) ?>"<?= $brandingCfg->logoDisplayMode === $dispCase ? ' selected' : '' ?>>
                                            <?= e($dispCase->label()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="form-hint"><?= _e('admin_settings.branding.logo_display_hint') ?></small>
                            </div>

                            <div class="branding-toggle-card is-locked" id="brand-powered-by-locked-card">
                                <input type="checkbox"
                                       id="brand-show-powered-by"
                                       value="1"
                                       checked
                                       disabled
                                       aria-label="<?= _e('admin_settings.branding.powered_by_label') ?>">
                                <span>
                                    <span class="inline-cluster gap-xs">
                                        <strong><?= _e('admin_settings.branding.powered_by_label') ?></strong>
                                        <span class="badge badge-neutral">
                                            <?= svg_icon('lock') ?> <?= _e('admin_settings.branding.powered_by_always_active_badge') ?>
                                        </span>
                                    </span>
                                    <span class="is-block text-xs text-muted mt-xs"><?= _e('admin_settings.branding.powered_by_hint') ?></span>
                                </span>
                            </div>
                        </div>

                        <div class="form-actions-end">
                            <?php if ($isDemoMode): ?>
                                <button type="submit" class="btn btn-outline" id="btn-save-branding" disabled title="<?= _e('admin_settings.branding.demo_locked_btn_title') ?>">
                                    <?= svg_icon('lock') ?> <?= _e('admin_settings.branding.demo_locked_btn') ?>
                                </button>
                            <?php else: ?>
                                <button type="submit" class="btn btn-primary" id="btn-save-branding">
                                    <?= svg_icon('check-circle') ?> <?= _e('admin_settings.branding.save_btn') ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </fieldset>
                </form>
            </div>
        </div>

        <!-- KARTE 2: GLOBALES FARBSCHEMA & CORPORATE-DESIGN-STUDIO -->
        <div class="card" id="color-scheme-studio-card">
            <div class="card-header flex-between">
                <div class="adm-set-title-group">
                    <h3 class="adm-set-card-title"><?= svg_icon('palette') ?> <?= _e('admin_settings.appearance.heading') ?></h3>
                    <span class="badge badge-primary" id="appearance-active-scheme-badge">
                        <?= e($activeAppearanceScheme->label()) ?>
                    </span>
                </div>
                <div class="action-group">
                    <button type="button" class="btn btn-outline btn-sm" id="btn-reset-appearance-preview"
                            data-saved-state="<?= e($savedStudioStateJson) ?>"
                            data-default-light="<?= e($defaultLightJson) ?>"
                            data-default-dark="<?= e($defaultDarkJson) ?>">
                        <?= svg_icon('rotate-ccw') ?> <?= _e('admin_settings.appearance.reset_preview_btn') ?>
                    </button>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" action="/admin/settings/appearance" id="form-appearance-settings"
                      data-studio-presets="<?= e($studioPresetsJson) ?>"
                      data-brand-name="<?= e($brandingCfg->appName) ?>">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="palette_studio_v2" value="1">
                    <input type="hidden" name="dark_sync_enabled" id="studio-dark-sync-input" value="<?= $darkSyncEnabled ? '1' : '0' ?>">

                    <div class="scheme-palette-grid" role="radiogroup" aria-label="<?= _e('admin_settings.appearance.radiogroup_aria') ?>">
                        <?php foreach ($colorSchemeCases as $schemeCase): ?>
                            <?php
                            $isSelected = $activeAppearanceScheme === $schemeCase;
                            $schemeKey  = $schemeCase->value;
                            ?>
                            <label class="scheme-palette-card <?= $isSelected ? 'is-selected' : '' ?>"
                                   for="scheme-radio-<?= e($schemeKey) ?>"
                                   data-scheme-card="<?= e($schemeKey) ?>">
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

                    <div id="custom-color-scheme-panel" class="scheme-custom-panel <?= $activeAppearanceScheme->isCustom() ? '' : 'is-hidden' ?>">
                        <div class="studio-header-bar">
                            <h4 class="m-none"><?= svg_icon('sliders') ?> <?= _e('admin_settings.appearance.custom_heading') ?></h4>
                            <div class="action-group">
                                <a href="/admin/settings/appearance/export" class="btn btn-outline btn-sm" id="btn-studio-export-json">
                                    <?= svg_icon('download') ?> <?= _e('admin_settings.appearance.export_json_btn') ?>
                                </a>
                                <button type="button" class="btn btn-outline btn-sm" id="btn-studio-import-json">
                                    <?= svg_icon('upload') ?> <?= _e('admin_settings.appearance.import_json_btn') ?>
                                </button>
                                <input type="file" id="studio-json-import-file" class="studio-file-input-hidden" accept=".json,application/json">
                                <button type="button" class="btn btn-outline btn-sm" id="btn-custom-colors-default">
                                    <?= svg_icon('rotate-ccw') ?> <?= _e('admin_settings.appearance.load_defaults_btn') ?>
                                </button>
                            </div>
                        </div>

                        <!-- INTERAKTIVE LIVE-VORSCHAU (MINI-UI + SEITEN-MODUS) -->
                        <div class="studio-preview-stage" id="studio-preview-stage">
                            <div class="studio-preview-head">
                                <div class="inline-cluster">
                                    <strong class="text-sm"><?= svg_icon('eye') ?> <?= _e('admin_settings.appearance.preview_heading') ?></strong>
                                    <div class="studio-mode-tabs" role="group" aria-label="<?= _e('admin_settings.appearance.preview_layout_aria') ?>">
                                        <button type="button" class="studio-mode-tab is-active" data-preview-layout="split">
                                            <?= svg_icon('columns') ?> <?= _e('admin_settings.appearance.preview_split') ?>
                                        </button>
                                        <button type="button" class="studio-mode-tab" data-preview-layout="light">
                                            <?= svg_icon('sun') ?> <?= _e('admin_settings.appearance.mode_light') ?>
                                        </button>
                                        <button type="button" class="studio-mode-tab" data-preview-layout="dark">
                                            <?= svg_icon('moon') ?> <?= _e('admin_settings.appearance.mode_dark') ?>
                                        </button>
                                    </div>
                                </div>
                                <label class="studio-live-toggle-label" for="studio-live-page-toggle">
                                    <input type="checkbox" id="studio-live-page-toggle" checked>
                                    <span><?= _e('admin_settings.appearance.live_page_preview_toggle') ?></span>
                                </label>
                            </div>

                            <div class="studio-preview-grid is-split" id="studio-preview-grid">
                                <?php foreach (['light', 'dark'] as $pvMode): ?>
                                    <div class="studio-mini-frame" data-studio-preview="<?= e($pvMode) ?>">
                                        <div class="studio-mini-caption">
                                            <span><?= $pvMode === 'light' ? _e('admin_settings.appearance.mode_light') : _e('admin_settings.appearance.mode_dark') ?></span>
                                            <span class="text-mono" data-preview-wcag-summary="<?= e($pvMode) ?>">WCAG AA</span>
                                        </div>
                                        <div class="studio-mini-shell">
                                            <div class="studio-mini-sidebar">
                                                <div class="studio-mini-brand">
                                                    <span class="studio-mini-brand-dot"></span>
                                                    <span class="studio-mini-brand-title" data-preview-brand-name><?= e($brandingCfg->appName) ?></span>
                                                </div>
                                                <div class="studio-mini-nav-item is-active"><?= _e('admin_settings.appearance.preview_nav_dashboard') ?></div>
                                                <div class="studio-mini-nav-item"><?= _e('admin_settings.appearance.preview_nav_tickets') ?></div>
                                                <div class="studio-mini-nav-item"><?= _e('admin_settings.appearance.preview_nav_cmdb') ?></div>
                                            </div>
                                            <div class="studio-mini-main">
                                                <div class="studio-mini-topbar">
                                                    <span><?= _e('admin_settings.appearance.preview_topbar_title') ?></span>
                                                    <span class="studio-mini-badge"><?= _e('admin_settings.appearance.preview_badge_active') ?></span>
                                                </div>
                                                <div class="studio-mini-body">
                                                    <div class="studio-mini-card">
                                                        <div class="studio-mini-card-head">
                                                            <span class="studio-mini-card-title"><?= _e('admin_settings.appearance.preview_card_title') ?></span>
                                                            <span class="studio-mini-muted"><?= _e('admin_settings.appearance.preview_muted_meta') ?></span>
                                                        </div>
                                                        <div class="studio-mini-subtext"><?= _e('admin_settings.appearance.preview_card_body') ?></div>
                                                        <div class="studio-mini-input-row">
                                                            <div class="studio-mini-input"><?= _e('admin_settings.appearance.preview_input_ph') ?></div>
                                                            <span class="studio-mini-btn-primary"><?= _e('admin_settings.appearance.swatch_action') ?></span>
                                                            <span class="studio-mini-btn-outline"><?= _e('admin_settings.appearance.preview_btn_secondary') ?></span>
                                                        </div>
                                                        <div class="studio-mini-table-row">
                                                            <span>INC#2026-12-001</span>
                                                            <span class="studio-mini-muted"><?= _e('admin_settings.appearance.preview_row_status') ?></span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- BEARBEITUNGS-TABS (HELL / DUNKEL) & STARTVORLAGE -->
                        <div class="studio-toolbar-strip">
                            <div class="studio-mode-tabs" role="tablist" aria-label="<?= _e('admin_settings.appearance.editor_mode_aria') ?>">
                                <button type="button" class="studio-mode-tab is-active" role="tab" aria-selected="true" data-studio-edit-mode="light">
                                    <?= svg_icon('sun') ?> <?= _e('admin_settings.appearance.edit_mode_light') ?>
                                </button>
                                <button type="button" class="studio-mode-tab" role="tab" aria-selected="false" data-studio-edit-mode="dark">
                                    <?= svg_icon('moon') ?> <?= _e('admin_settings.appearance.edit_mode_dark') ?>
                                    <span class="badge <?= $darkSyncEnabled ? 'badge-info' : 'badge-neutral' ?>" id="studio-dark-sync-badge">
                                        <?= $darkSyncEnabled ? _e('admin_settings.appearance.dark_sync_auto_badge') : _e('admin_settings.appearance.dark_sync_custom_badge') ?>
                                    </span>
                                </button>
                            </div>

                            <div class="studio-preset-inline">
                                <label for="studio-preset-select" class="sr-only"><?= _e('admin_settings.appearance.preset_select_label') ?></label>
                                <select id="studio-preset-select" class="form-control form-control-sm studio-preset-select">
                                    <?php foreach ($colorSchemeCases as $presetCase): ?>
                                        <?php if ($presetCase->isCustom()) { continue; } ?>
                                        <option value="<?= e($presetCase->value) ?>"><?= e($presetCase->label()) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="btn btn-outline btn-sm" id="btn-studio-apply-preset">
                                    <?= svg_icon('palette') ?> <?= _e('admin_settings.appearance.apply_preset_btn') ?>
                                </button>
                            </div>
                        </div>

                        <!-- DUNKEL-MODUS-ABLEITUNG & GRUNDSTIMMUNG -->
                        <div class="studio-dark-sync-bar">
                            <div class="studio-dark-mood-group">
                                <label for="studio-dark-mood-select" class="text-sm text-bold mb-none"><?= _e('admin_settings.appearance.dark_mood_label') ?></label>
                                <select id="studio-dark-mood-select" name="dark_mood" class="form-control form-control-sm studio-preset-select">
                                    <?php foreach ($darkModeMoodCases as $moodCase): ?>
                                        <option value="<?= e($moodCase->value) ?>"<?= $activeDarkMood === $moodCase ? ' selected' : '' ?>>
                                            <?= e($moodCase->label()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="action-group">
                                <button type="button" class="btn btn-outline btn-sm" id="btn-derive-dark-from-light">
                                    <?= svg_icon('zap') ?> <?= _e('admin_settings.appearance.derive_dark_btn') ?>
                                </button>
                            </div>
                        </div>

                        <!-- BEARBEITUNGS-BEREICHE JE MODUS (HELL & DUNKEL) -->
                        <?php foreach (['light', 'dark'] as $editMode): ?>
                            <?php
                            /** @var \App\DTOs\CustomModePaletteDto $modePalette */
                            $modePalette  = $palettesByMode[$editMode];
                            $modeCoreMap  = $modePalette->coreMap();
                            $modeResolved = $resolvedTokensByMode[$editMode];
                            $modeContrast = $contrastByMode[$editMode];
                            ?>
                            <div id="studio-pane-<?= e($editMode) ?>" class="studio-mode-pane <?= $editMode === 'light' ? '' : 'is-hidden' ?>" data-studio-pane="<?= e($editMode) ?>">
                                <div class="studio-wcag-header">
                                    <strong class="text-sm">
                                        <?= $editMode === 'light' ? _e('admin_settings.appearance.core_colors_light_heading') : _e('admin_settings.appearance.core_colors_dark_heading') ?>
                                    </strong>
                                    <button type="button" class="btn btn-outline btn-sm" data-studio-fix-contrast="<?= e($editMode) ?>">
                                        <?= svg_icon('zap') ?> <?= _e('admin_settings.appearance.fix_contrast_btn') ?>
                                    </button>
                                </div>

                                <!-- 7 KERNFARBEN -->
                                <div class="studio-core-grid">
                                    <?php foreach (\App\DTOs\CustomModePaletteDto::CORE_KEYS as $coreKey): ?>
                                        <?php $coreVal = $modeCoreMap[$coreKey]; ?>
                                        <div class="form-group mb-none">
                                            <label for="studio-<?= e($editMode) ?>-<?= e($coreKey) ?>-hex">
                                                <?= _e('admin_settings.appearance.token_' . $coreKey) ?>
                                            </label>
                                            <div class="scheme-color-picker-group">
                                                <input type="color"
                                                       id="studio-<?= e($editMode) ?>-<?= e($coreKey) ?>-picker"
                                                       class="scheme-color-input-native"
                                                       value="<?= e($coreVal) ?>"
                                                       data-studio-core-picker="<?= e($editMode) ?>:<?= e($coreKey) ?>"
                                                       aria-label="<?= _e('admin_settings.appearance.token_' . $coreKey) ?>">
                                                <input type="text"
                                                       id="studio-<?= e($editMode) ?>-<?= e($coreKey) ?>-hex"
                                                       name="<?= e($editMode) ?>_<?= e($coreKey) ?>"
                                                       class="form-control text-mono"
                                                       value="<?= e($coreVal) ?>"
                                                       maxlength="7"
                                                       pattern="^#[0-9a-fA-F]{6}$"
                                                       data-studio-core-hex="<?= e($editMode) ?>:<?= e($coreKey) ?>"
                                                       required>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- 5 AUFKLAPPBARE FEINTUNING-GRUPPEN -->
                                <div class="studio-finetune-stack">
                                    <?php foreach (\App\DTOs\CustomModePaletteDto::OVERRIDE_GROUPS as $groupKey => $groupTokenKeys): ?>
                                        <?php
                                        $groupActiveCount = 0;
                                        foreach ($groupTokenKeys as $gtk) {
                                            if ($modePalette->override($gtk) !== null) {
                                                $groupActiveCount++;
                                            }
                                        }
                                        ?>
                                        <details class="studio-finetune-group" data-studio-override-group="<?= e($editMode) ?>:<?= e($groupKey) ?>"<?= $groupActiveCount > 0 ? ' open' : '' ?>>
                                            <summary class="studio-finetune-summary">
                                                <span class="inline-cluster">
                                                    <?= svg_icon('sliders') ?>
                                                    <span><?= _e('admin_settings.appearance.group_' . $groupKey) ?></span>
                                                </span>
                                                <span class="inline-cluster">
                                                    <span class="badge <?= $groupActiveCount > 0 ? 'badge-primary' : 'badge-neutral' ?>" data-studio-group-badge="<?= e($editMode) ?>:<?= e($groupKey) ?>">
                                                        <?= $groupActiveCount > 0
                                                            ? _e('admin_settings.appearance.group_overrides_active', ['count' => $groupActiveCount])
                                                            : _e('admin_settings.appearance.group_overrides_auto') ?>
                                                    </span>
                                                    <?= svg_icon('chevron-down') ?>
                                                </span>
                                            </summary>
                                            <div class="studio-finetune-body">
                                                <?php foreach ($groupTokenKeys as $ovKey): ?>
                                                    <?php
                                                    $cssVarName = \App\DTOs\CustomModePaletteDto::TOKEN_TO_CSS_VAR[$ovKey];
                                                    $ovExplicit = $modePalette->override($ovKey);
                                                    $isOverridden = $ovExplicit !== null;
                                                    $displayVal = $isOverridden
                                                        ? $ovExplicit
                                                        : ($modeResolved[$cssVarName] ?? $modeCoreMap['bg_surface']);
                                                    ?>
                                                    <div class="studio-override-field <?= $isOverridden ? 'is-overridden' : '' ?>" data-studio-override-card="<?= e($editMode) ?>:<?= e($ovKey) ?>">
                                                        <div class="studio-override-head">
                                                            <label class="studio-override-label" for="studio-<?= e($editMode) ?>-ov-<?= e($ovKey) ?>-hex">
                                                                <?= _e('admin_settings.appearance.token_' . $ovKey) ?>
                                                            </label>
                                                            <label class="studio-override-auto-toggle">
                                                                <input type="checkbox"
                                                                       name="<?= e($editMode) ?>_override_enabled_<?= e($ovKey) ?>"
                                                                       value="1"
                                                                       data-studio-override-toggle="<?= e($editMode) ?>:<?= e($ovKey) ?>"
                                                                       <?= $isOverridden ? 'checked' : '' ?>>
                                                                <span><?= _e('admin_settings.appearance.override_custom_label') ?></span>
                                                            </label>
                                                        </div>
                                                        <div class="text-xs text-mono text-muted"><?= e($cssVarName) ?></div>
                                                        <div class="scheme-color-picker-group">
                                                            <input type="color"
                                                                   id="studio-<?= e($editMode) ?>-ov-<?= e($ovKey) ?>-picker"
                                                                   class="scheme-color-input-native"
                                                                   value="<?= e($displayVal) ?>"
                                                                   data-studio-override-picker="<?= e($editMode) ?>:<?= e($ovKey) ?>"
                                                                   aria-label="<?= _e('admin_settings.appearance.token_' . $ovKey) ?>">
                                                            <input type="text"
                                                                   id="studio-<?= e($editMode) ?>-ov-<?= e($ovKey) ?>-hex"
                                                                   name="<?= e($editMode) ?>_override_<?= e($ovKey) ?>"
                                                                   class="form-control form-control-sm text-mono"
                                                                   value="<?= e($displayVal) ?>"
                                                                   maxlength="7"
                                                                   pattern="^#[0-9a-fA-F]{6}$"
                                                                   data-studio-override-hex="<?= e($editMode) ?>:<?= e($ovKey) ?>">
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </details>
                                    <?php endforeach; ?>
                                </div>

                                <!-- 5-PUNKTE-WCAG-2.1-KONTRASTPRÜFUNG FÜR DIESEN MODUS -->
                                <div class="studio-wcag-grid" data-studio-wcag-grid="<?= e($editMode) ?>">
                                    <?php foreach (['text_main', 'text_secondary', 'sidebar', 'primary', 'topbar'] as $wcagKey): ?>
                                        <?php
                                        $wInfo   = $modeContrast[$wcagKey] ?? ['ratio' => 7.0, 'passed' => true];
                                        $wRatio  = (float) ($wInfo['ratio'] ?? 7.0);
                                        $wPassed = (bool) ($wInfo['passed'] ?? true);
                                        ?>
                                        <div class="studio-wcag-card">
                                            <div>
                                                <div class="text-xs text-muted"><?= _e('admin_settings.appearance.wcag_pair_' . $wcagKey) ?></div>
                                                <strong class="text-mono" data-wcag-ratio="<?= e($editMode) ?>:<?= e($wcagKey) ?>"><?= _e('admin_settings.appearance.wcag_ratio', ['ratio' => format_number($wRatio, 2)]) ?></strong>
                                            </div>
                                            <span class="badge <?= $wPassed ? 'badge-success' : 'badge-warning' ?>" data-wcag-badge="<?= e($editMode) ?>:<?= e($wcagKey) ?>">
                                                <?= $wPassed ? _e('admin_settings.appearance.wcag_passed') : _e('admin_settings.appearance.wcag_check') ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="card bg-subtle mb-lg">
                        <div class="card-body flex-between">
                            <div>
                                <strong><?= _e('admin_settings.appearance.theme_interplay_title') ?></strong>
                                <p class="text-muted text-sm mb-none">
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
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 3: SPRACHE & REGION (LOKALISIERUNG, F-074)                          -->
    <!-- ======================================================================= -->
    <div id="tab-localization" class="tab-content adm-set-panel <?= $activeTab === 'localization' ? 'active' : '' ?>">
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
    </div>

    <!-- TAB 3: STARTSEITE & WIDGETS                                             -->
    <!-- ======================================================================= -->
    <div id="tab-dashboard" class="tab-content adm-set-panel <?= $activeTab === 'dashboard' ? 'active' : '' ?>">
        <form method="POST" action="/admin/settings/dashboard">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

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
    <!-- TAB 5: HANDBUCH-SICHTBARKEIT (F-067 / F-099)                            -->
    <!-- ======================================================================= -->
    <div id="tab-documentation" class="tab-content adm-set-panel <?= $activeTab === 'documentation' ? 'active' : '' ?>">
        <?php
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
        <div class="adm-set-toolbar-bar mb-lg">
            <div class="adm-set-title-group">
                <h3 class="adm-set-card-title"><?= svg_icon('book-open') ?> <?= _e('admin_settings.docs.visibility_heading') ?></h3>
                <span class="badge badge-neutral"><?= _e('admin_settings.docs.visibility_count_badge', ['visible' => $docVisEffectiveCount, 'total' => count($docVisItems)]) ?></span>
            </div>
            <div class="action-group">
                <a href="/documentation/admin" class="btn btn-outline btn-sm">
                    <?= svg_icon('external-link') ?> <?= _e('admin_settings.docs.open_in_center_btn') ?>
                </a>
            </div>
        </div>

        <?php if (!empty($docVisGroups)): ?>
            <div class="card">
                <div class="card-body">
                    <form method="POST" action="/admin/settings/documentation/visibility">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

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
                                                    <code><?= e($item->displayPath()) ?></code>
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
    </div>
</div>
