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
 * @var list<\App\Enums\ColorScheme>|null $colorSchemeCases
 * @var \App\DTOs\LocalizationSettingsDto|null $localizationSettings
 * @var array<string, array{manifest: \App\DTOs\LocaleManifestDto, translatedKeys: int, referenceKeys: int, coveragePercent: int}>|null $localeCoverageStats
 * @var list<\App\DTOs\Documentation\DocumentationVisibilityItemDto>|null $docVisibilityItems
 * @var int|null $currentUserId
 * @var string $activeTab
 */
$moduleStatuses        = $moduleStatuses ?? [];
$pendingModuleRequests = $pendingModuleRequests ?? [];
$moduleRequestsHistory = $moduleRequestsHistory ?? [];
$dashboardWidgets      = $dashboardWidgets ?? [];
$currentUserId         = (int) ($currentUserId ?? 0);
$colorSchemeCases      = is_array($colorSchemeCases ?? null) ? $colorSchemeCases : \App\Enums\ColorScheme::cases();
$locCfg                = $localizationSettings ?? null;
$locStats              = is_array($localeCoverageStats ?? null) ? $localeCoverageStats : [];
$docVisItems           = is_array($docVisibilityItems ?? null) ? $docVisibilityItems : [];

$defaultPrimaryFallback       = chr(35) . '2563eb';
$defaultSidebarFallback       = chr(35) . '0f172a';
$defaultTextMainFallback      = chr(35) . '0f172a';
$defaultTextSidebarFallback   = chr(35) . 'f8fafc';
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
            <div class="card adm-set-card-warning mb-lg">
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

        <div class="card">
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
        </div>
    </div>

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
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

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

            <div id="custom-color-scheme-panel" class="scheme-custom-panel <?= $activeAppearanceScheme->isCustom() ? '' : 'is-hidden' ?>">
                <div class="flex-between mb-md">
                    <h4 class="m-none"><?= svg_icon('sliders') ?> <?= _e('admin_settings.appearance.custom_heading') ?></h4>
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
                    <div class="form-group mb-none">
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

                    <div class="form-group mb-none">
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
                    <div class="form-group mb-none">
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

                    <div class="form-group mb-none">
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

                    <div class="form-group mb-none">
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
    </div>
</div>
