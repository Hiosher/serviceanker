<?php
declare(strict_types=1);
/**
 * @var string $content
 * @var string|null $pageTitle
 */
$currentUser = (array) \App\Core\Session::get('user', []);
$currentRole = (string) \App\Core\Session::get('role_slug', 'guest');
$brandAppName = (string) ($brandAppName ?? 'ServiceAnker');
$brandShowPoweredBy = true;
$brandHasCustomAppName = (bool) ($brandHasCustomAppName ?? ($brandAppName !== 'ServiceAnker'));
$brandFaviconUrl = (string) ($brandFaviconUrl ?? '/assets/favicon.svg');
$brandHasCustomFavicon = (bool) ($brandHasCustomFavicon ?? false);
$sidebarToneLight = in_array((string) ($sidebarToneLight ?? 'dark'), ['light', 'dark'], true) ? (string) $sidebarToneLight : 'dark';
$sidebarToneDark = in_array((string) ($sidebarToneDark ?? 'dark'), ['light', 'dark'], true) ? (string) $sidebarToneDark : 'dark';

$rawTitle = (string) ($pageTitle ?? $brandAppName);
$locationTitle = trim(explode(' – ', $rawTitle)[0]);
if ($locationTitle === 'Dashboard' || $locationTitle === 'Startseite') {
    $locationTitle = __('common.topbar.home_title');
}
$activeLocale = (string) ($activeLocale ?? \App\Core\LocaleContext::current());
$activeTextDirection = (string) ($activeTextDirection ?? \App\Core\LocaleContext::direction($activeLocale));
$i18nAssetVersion = (string) ($i18nAssetVersion ?? \App\Core\LocaleRegistry::jsCatalogVersion($activeLocale));
$enabledLocaleManifests = is_array($enabledLocaleManifests ?? null) && $enabledLocaleManifests !== []
    ? $enabledLocaleManifests
    : [\App\Core\LocaleContext::manifest($activeLocale)];
$resolvedRoleLabel = \App\Enums\UserRole::tryFrom($currentRole)?->label()
    ?? (string) ($currentUser['role_label'] ?? $currentRole);
$baseDirForFlag = dirname(__DIR__, 2);
$maintenanceFlagPath = file_exists($baseDirForFlag . '/storage/maintenance.flag')
    ? ($baseDirForFlag . '/storage/maintenance.flag')
    : (file_exists($baseDirForFlag . '/app/storage/maintenance.flag') ? ($baseDirForFlag . '/app/storage/maintenance.flag') : null);
$isMaintenanceActive = $maintenanceFlagPath !== null;
$maintenanceBannerExpectedEnd = null;
$maintenanceBannerOverdue = false;
if ($maintenanceFlagPath !== null) {
    $rawMaintFlag = @file_get_contents($maintenanceFlagPath);
    $decodedMaintFlag = is_string($rawMaintFlag) ? json_decode($rawMaintFlag, true) : null;
    $rawBannerEta = is_array($decodedMaintFlag) && is_string($decodedMaintFlag['expected_end_at'] ?? null)
        ? trim($decodedMaintFlag['expected_end_at'])
        : '';
    if ($rawBannerEta !== '') {
        try {
            $utcBannerTz = new \DateTimeZone('UTC');
            $bannerEtaUtc = (new \DateTimeImmutable($rawBannerEta, $utcBannerTz))->setTimezone($utcBannerTz);
            $maintenanceBannerExpectedEnd = format_datetime($bannerEtaUtc);
            $maintenanceBannerOverdue = $bannerEtaUtc <= new \DateTimeImmutable('now', $utcBannerTz);
        } catch (\Throwable) {
            $maintenanceBannerExpectedEnd = null;
            $maintenanceBannerOverdue = false;
        }
    }
}
$isSidebarCollapsed = (bool) ($isSidebarCollapsed ?? false);
$rawTheme = (string) ($currentTheme ?? 'system');
$currentTheme = in_array($rawTheme, ['system', 'light', 'dark'], true) ? $rawTheme : 'system';

$allowedColorSchemes = ['blue', 'teal', 'emerald', 'indigo', 'amber', 'slate', 'custom'];
$resolvedScheme = (string) ($activeColorScheme ?? '');
if ($resolvedScheme === '' && is_file($baseDirForFlag . '/storage/appearance.json')) {
    $cachedAppearance = @json_decode((string) file_get_contents($baseDirForFlag . '/storage/appearance.json'), true);
    if (is_array($cachedAppearance) && isset($cachedAppearance['color_scheme'])) {
        $resolvedScheme = (string) $cachedAppearance['color_scheme'];
    }
}
$activeColorScheme = in_array($resolvedScheme, $allowedColorSchemes, true) ? $resolvedScheme : 'blue';
$customSchemeCssPath = $baseDirForFlag . '/storage/appearance/custom-scheme.css';
$customSchemeCssVersion = (string) ($customSchemeCssVersion ?? (file_exists($customSchemeCssPath) ? filemtime($customSchemeCssPath) : '1'));

$userId = (int) ($currentUser['id'] ?? \App\Core\Session::get('user_id', 0));
$currentPath = (string) ($currentPath ?? '/');
$quickLinks = $quickLinks ?? [];
$isCurrentPinned = (bool) ($isCurrentPinned ?? false);
$appSourceUrl = trim((string) \App\Core\Env::get('APP_SOURCE_URL', 'https://github.com/Hiosher/serviceanker'));
$safeSourceUrl = safe_href($appSourceUrl, '#');
$appHomepageUrl = \App\Core\DemoMode::homepageUrl();
$safeHomepageUrl = $appHomepageUrl !== '' ? safe_href($appHomepageUrl, '#') : '#';
$appImprintUrl = \App\Core\DemoMode::imprintUrl();
$safeImprintUrl = $appImprintUrl !== '' ? safe_href($appImprintUrl, '#') : '#';
$appPrivacyUrl = \App\Core\DemoMode::privacyUrl();
$safePrivacyUrl = $appPrivacyUrl !== '' ? safe_href($appPrivacyUrl, '#') : '#';
$rawFooterChangelogUrl = is_string($footerChangelogUrl ?? null) ? trim($footerChangelogUrl) : '';
$safeFooterChangelogUrl = $rawFooterChangelogUrl !== '' ? safe_href($rawFooterChangelogUrl, '#') : '#';
$isDemoModeActive = \App\Core\DemoMode::isEnabled();
$demoRoleAccounts = $isDemoModeActive ? \App\Core\DemoMode::demoRoleAccounts() : [];
$demoResetSchedule = $isDemoModeActive ? \App\Core\DemoMode::resetScheduleLabel() : '';
$currentUsername = (string) ($currentUser['username'] ?? '');
?>
<!DOCTYPE html>
<html lang="<?= e($activeLocale) ?>" dir="<?= e($activeTextDirection) ?>" data-theme="<?= e($currentTheme) ?>" data-color-scheme="<?= e($activeColorScheme) ?>" data-sidebar-tone-light="<?= e($sidebarToneLight) ?>" data-sidebar-tone-dark="<?= e($sidebarToneDark) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(\App\Core\Session::getCsrfToken()) ?>">
    <meta name="app-locale" content="<?= e($activeLocale) ?>">
    <meta name="i18n-url" content="/i18n/<?= e($activeLocale) ?>.js?v=<?= e($i18nAssetVersion) ?>">
    <title><?= e($pageTitle ?? $brandAppName) ?></title>
    <?php if ($brandHasCustomFavicon): ?>
        <link rel="icon" href="<?= e($brandFaviconUrl) ?>">
    <?php else: ?>
        <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
    <?php endif; ?>
    <link rel="stylesheet" href="/assets/css/main.css?v=<?= file_exists(dirname(__DIR__, 2) . '/public/assets/css/main.css') ? filemtime(dirname(__DIR__, 2) . '/public/assets/css/main.css') : '1' ?>">
    <link rel="stylesheet" href="/assets/css/components.css?v=<?= file_exists(dirname(__DIR__, 2) . '/public/assets/css/components.css') ? filemtime(dirname(__DIR__, 2) . '/public/assets/css/components.css') : '1' ?>">
    <link rel="stylesheet" href="/appearance/custom-scheme.css?v=<?= e($customSchemeCssVersion) ?>">
</head>
<body class="layout-app<?= $isSidebarCollapsed ? ' sidebar-collapsed' : '' ?>" id="app-layout">
    <div class="sidebar-backdrop" id="sidebar-backdrop"></div>
    <?php require dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <div class="app-main">
        <header class="app-topbar">
            <div class="topbar-location">
                <button type="button" class="sidebar-mobile-toggle" id="sidebar-mobile-toggle" aria-label="<?= _e('navigation.sidebar_mobile_open_aria') ?>" title="<?= _e('navigation.sidebar_mobile_open_aria') ?>" aria-controls="app-sidebar" aria-expanded="false">
                    <?= svg_icon('menu') ?>
                </button>
                <h1 class="topbar-title-text"><?= e($locationTitle) ?></h1>
                <?php if (is_revisor()): ?>
                    <span class="badge badge-revisor" title="<?= _e('common.topbar.revisor_readonly_title') ?>">
                        <?= svg_icon('lock') ?> <?= _e('common.topbar.revisor_badge') ?>
                    </span>
                <?php endif; ?>
                <?php $canManageQuickLinks = $userId > 0 && !is_revisor() && \App\Core\Session::hasPermission('user.quick_links.manage'); ?>
                <?php if ($canManageQuickLinks): ?>
                    <button type="button" class="topbar-pin-btn<?= $isCurrentPinned ? ' is-pinned' : '' ?>" id="topbar-pin-current-btn" title="<?= $isCurrentPinned ? _e('common.topbar.pin_remove_title') : _e('common.topbar.pin_add_title') ?>" aria-label="<?= _e('common.topbar.pin_aria') ?>" data-current-title="<?= e($locationTitle) ?>" data-current-url="<?= e($currentPath) ?>" data-is-pinned="<?= $isCurrentPinned ? '1' : '0' ?>">
                        <?= svg_icon('pin') ?>
                    </button>
                <?php endif; ?>
            </div>

            <div class="topbar-center">
                <?php if (\App\Core\Session::hasPermission('search.global')): ?>
                <button type="button" class="topbar-search-trigger" id="global-search-trigger" aria-label="<?= _e('common.topbar.global_search_aria') ?>" title="<?= _e('common.topbar.global_search_title') ?>">
                    <span class="search-trigger-icon"><?= svg_icon('search') ?></span>
                    <span class="search-trigger-placeholder"><?= _e('common.search') ?></span>
                    <kbd class="search-trigger-kbd"><abbr title="<?= _e('common.topbar.shortcut_modifier_title') ?>"><?= _e('common.topbar.shortcut_modifier') ?></abbr> K</kbd>
                </button>
                <?php endif; ?>

                <nav class="topbar-quick-links" id="topbar-quick-links-nav" aria-label="<?= _e('common.topbar.quick_links_aria') ?>">
                    <?php foreach ($quickLinks as $link): ?>
                        <a href="<?= safe_href($link->url) ?>" class="quick-link-chip<?= $currentPath === $link->url ? ' active' : '' ?>" title="<?= e($link->title) ?>">
                            <span class="chip-icon"><?= svg_icon($link->icon ?: 'bookmark') ?></span>
                            <span class="chip-title"><?= e($link->title) ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <?php if ($canManageQuickLinks): ?>
                    <button type="button" class="topbar-manage-links-btn" id="quick-links-manage-trigger" title="<?= _e('common.topbar.quick_links_manage') ?>" aria-label="<?= _e('common.topbar.quick_links_manage') ?>">
                        <?= svg_icon('plus') ?>
                    </button>
                <?php endif; ?>
            </div>

            <div class="topbar-actions">
                <?php if (is_module_enabled('knowledge_base') && \App\Core\Session::hasPermission('kb.view')): ?>
                <a href="/kb" class="topbar-icon-btn" title="<?= _e('common.topbar.help_kb_title') ?>" aria-label="<?= _e('common.topbar.help_aria') ?>">
                    <?= svg_icon('help-circle') ?>
                </a>
                <?php endif; ?>

                <div class="topbar-dropdown" id="user-menu-container">
                    <button type="button" class="topbar-avatar-btn" id="user-menu-toggle" aria-haspopup="true" aria-expanded="false" title="<?= _e('common.topbar.account_title', ['name' => (string) ($currentUser['full_name'] ?? __('common.user_fallback'))]) ?>">
                        <span class="avatar-icon"><?= svg_icon('user') ?></span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end" id="user-dropdown-menu" role="menu">
                        <div class="dropdown-user-header">
                            <strong class="dropdown-user-name"><?= e($currentUser['full_name'] ?? __('common.unknown')) ?></strong>
                            <span class="dropdown-user-role"><?= e($resolvedRoleLabel) ?></span>
                        </div>
                        <div class="dropdown-divider"></div>
                        <a href="/profile" class="dropdown-item" role="menuitem">
                            <?= svg_icon('user') ?>
                            <span><?= _e('common.topbar.my_profile') ?></span>
                        </a>
                        <div class="dropdown-divider"></div>
                        <div class="dropdown-theme-section" role="group" aria-label="<?= _e('common.topbar.appearance_aria') ?>">
                            <span class="dropdown-theme-label"><?= _e('common.topbar.appearance_label') ?></span>
                            <div class="theme-segmented-control">
                                <button type="button" class="theme-segment-btn<?= $currentTheme === 'system' ? ' is-active' : '' ?>" data-theme-set="system" aria-pressed="<?= $currentTheme === 'system' ? 'true' : 'false' ?>" title="<?= _e('common.topbar.theme_system_title') ?>">
                                    <?= svg_icon('workstation') ?>
                                    <span><?= _e('common.topbar.theme_system') ?></span>
                                </button>
                                <button type="button" class="theme-segment-btn<?= $currentTheme === 'light' ? ' is-active' : '' ?>" data-theme-set="light" aria-pressed="<?= $currentTheme === 'light' ? 'true' : 'false' ?>" title="<?= _e('common.topbar.theme_light_title') ?>">
                                    <?= svg_icon('sun') ?>
                                    <span><?= _e('common.topbar.theme_light') ?></span>
                                </button>
                                <button type="button" class="theme-segment-btn<?= $currentTheme === 'dark' ? ' is-active' : '' ?>" data-theme-set="dark" aria-pressed="<?= $currentTheme === 'dark' ? 'true' : 'false' ?>" title="<?= _e('common.topbar.theme_dark_title') ?>">
                                    <?= svg_icon('moon') ?>
                                    <span><?= _e('common.topbar.theme_dark') ?></span>
                                </button>
                            </div>
                        </div>
                        <?php if (count($enabledLocaleManifests) > 1): ?>
                            <div class="dropdown-divider"></div>
                            <div class="dropdown-theme-section" role="group" aria-label="<?= _e('common.topbar.language_aria') ?>">
                                <span class="dropdown-theme-label"><?= _e('common.topbar.language_label') ?></span>
                                <?php if (count($enabledLocaleManifests) <= 3): ?>
                                    <div class="theme-segmented-control locale-segmented-control">
                                        <?php foreach ($enabledLocaleManifests as $locManifest): ?>
                                            <form method="post" action="/locale" class="locale-segment-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="locale" value="<?= e($locManifest->code) ?>">
                                                <input type="hidden" name="return_to" value="<?= e($currentPath) ?>">
                                                <button type="submit" class="theme-segment-btn<?= $activeLocale === $locManifest->code ? ' is-active' : '' ?>" aria-pressed="<?= $activeLocale === $locManifest->code ? 'true' : 'false' ?>" title="<?= e($locManifest->nativeName) ?>">
                                                    <span><?= e(strtoupper($locManifest->code)) ?></span>
                                                </button>
                                            </form>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <form method="post" action="/locale" class="locale-select-form">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="return_to" value="<?= e($currentPath) ?>">
                                        <select name="locale" class="form-control form-control-sm" aria-label="<?= _e('common.topbar.language_aria') ?>" data-submit-on-change="true">
                                            <?php foreach ($enabledLocaleManifests as $locManifest): ?>
                                                <option value="<?= e($locManifest->code) ?>"<?= $activeLocale === $locManifest->code ? ' selected' : '' ?>>
                                                    <?= e($locManifest->nativeName) ?> (<?= e(strtoupper($locManifest->code)) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div class="dropdown-divider"></div>
                        <form method="post" action="/logout" class="dropdown-logout-form">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <button type="submit" class="dropdown-item dropdown-item-danger" role="menuitem">
                                <?= svg_icon('ban') ?>
                                <span><?= _e('common.topbar.logout') ?></span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <?php if ($isDemoModeActive): ?>
            <div id="global-demo-banner" class="demo-mode-banner" role="region" aria-label="<?= _e('common.demo_banner.aria') ?>">
                <div class="demo-mode-banner-info">
                    <span class="badge badge-info"><?= svg_icon('globe') ?> <?= _e('common.demo_banner.badge') ?></span>
                    <span>
                        <?= _e('common.demo_banner.reset_info', ['schedule' => $demoResetSchedule]) ?>
                    </span>
                </div>
                <div class="demo-mode-banner-actions">
                    <form method="post" action="/demo/switch-role" class="demo-role-switch-form">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <input type="hidden" name="return_to" value="<?= e($currentPath) ?>">
                        <label for="demo-role-switcher" class="demo-role-switch-label"><?= _e('common.demo_banner.switch_role_label') ?></label>
                        <select id="demo-role-switcher" name="role" class="form-control demo-role-select" data-submit-on-change="true">
                            <?php foreach ($demoRoleAccounts as $demoKey => $demoRoleInfo): ?>
                                <option value="<?= e((string) $demoKey) ?>"<?= $currentUsername === $demoRoleInfo['username'] ? ' selected' : '' ?>>
                                    <?= e((string) $demoRoleInfo['label']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <?php if (count($enabledLocaleManifests) > 1): ?>
                        <form method="post" action="/locale" class="demo-role-switch-form demo-locale-switch-form">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="return_to" value="<?= e($currentPath) ?>">
                            <label for="demo-locale-switcher" class="demo-role-switch-label"><?= _e('common.demo_banner.language_label') ?></label>
                            <select id="demo-locale-switcher" name="locale" class="form-control demo-role-select" data-submit-on-change="true">
                                <?php foreach ($enabledLocaleManifests as $locManifest): ?>
                                    <option value="<?= e($locManifest->code) ?>"<?= $activeLocale === $locManifest->code ? ' selected' : '' ?>>
                                        <?= e($locManifest->nativeName) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    <?php endif; ?>
                    <?php if ($safeHomepageUrl !== '#'): ?>
                        <a href="<?= $safeHomepageUrl ?>" class="demo-banner-link" target="_blank" rel="noopener noreferrer">
                            <?= svg_icon('book-open') ?> <?= _e('common.demo_banner.docs_link') ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($safeSourceUrl !== '#'): ?>
                        <a href="<?= $safeSourceUrl ?>" class="demo-banner-link" target="_blank" rel="noopener noreferrer">
                            <?= svg_icon('code') ?> <?= _e('common.demo_banner.github_link') ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($isMaintenanceActive): ?>
            <div id="global-maintenance-banner" class="maintenance-banner">
                <div class="maintenance-banner-info">
                    <?= svg_icon('warning', ['class' => 'maintenance-banner-icon']) ?>
                    <span>
                        <strong><?= _e('common.maintenance_banner.active_title') ?></strong> <?= _e('common.maintenance_banner.active_desc', ['flag' => '/storage/maintenance.flag']) ?>
                        <span id="global-maintenance-banner-eta" class="maintenance-banner-eta<?= $maintenanceBannerExpectedEnd !== null ? '' : ' is-hidden' ?>">
                            <?php if ($maintenanceBannerExpectedEnd !== null): ?>
                                &middot;
                                <?= $maintenanceBannerOverdue
                                    ? _e('common.maintenance_banner.active_eta_overdue', ['datetime' => $maintenanceBannerExpectedEnd])
                                    : _e('common.maintenance_banner.active_eta_until', ['datetime' => $maintenanceBannerExpectedEnd]) ?>
                            <?php endif; ?>
                        </span>
                    </span>
                </div>
                <?php if (\App\Core\Session::hasPermission('system.settings')): ?>
                <a href="/admin/settings/system?tab=maintenance" class="btn btn-sm btn-maintenance">
                    <?= _e('common.maintenance_banner.manage_btn') ?> <?= svg_icon('arrow-right') ?>
                </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="app-scroll-area">
            <main class="app-content">
                <?php require dirname(__DIR__) . '/partials/flash_messages.php'; ?>
                <?php if ($isDemoModeActive && \App\Core\DemoMode::isReadOnlyIntegrationPath($currentPath)): ?>
                    <div class="alert alert-warning mb-lg" role="status">
                        <?= svg_icon('lock') ?>
                        <strong><?= _e('common.demo_banner.readonly_prefix') ?></strong> <?= _e('common.demo_banner.readonly_text') ?>
                    </div>
                <?php endif; ?>
                <?= $content ?>
            </main>
            <footer class="app-legal-footer" aria-label="<?= _e('common.footer.aria') ?>">
                <span><?= e($brandAppName) ?> <?php if ($safeFooterChangelogUrl !== '#'): ?><a href="<?= $safeFooterChangelogUrl ?>" title="<?= _e('common.footer.changelog_title') ?>"><?= e(\App\Core\AppVersion::prefixed()) ?></a><?php else: ?><?= e(\App\Core\AppVersion::prefixed()) ?><?php endif; ?></span>
                <?php if ($brandHasCustomAppName): ?>
                    <span class="app-legal-sep" aria-hidden="true">&middot;</span>
                    <span><?= _e('common.footer.powered_by') ?></span>
                <?php endif; ?>
                <span class="app-legal-sep" aria-hidden="true">&middot;</span>
                <span><?= _e('common.footer.free_software') ?> <a href="https://www.gnu.org/licenses/agpl-3.0.html" target="_blank" rel="noopener noreferrer">GNU AGPL-3.0-or-later</a></span>
                <?php if ($safeHomepageUrl !== '#'): ?>
                    <span class="app-legal-sep" aria-hidden="true">&middot;</span>
                    <a href="<?= $safeHomepageUrl ?>" target="_blank" rel="noopener noreferrer"><?= _e('common.footer.homepage') ?></a>
                <?php endif; ?>
                <?php if ($safeSourceUrl !== '#'): ?>
                    <span class="app-legal-sep" aria-hidden="true">&middot;</span>
                    <a href="<?= $safeSourceUrl ?>" target="_blank" rel="noopener noreferrer"><?= _e('common.footer.source_code') ?></a>
                <?php endif; ?>
                <?php if ($safeImprintUrl !== '#'): ?>
                    <span class="app-legal-sep" aria-hidden="true">&middot;</span>
                    <a href="<?= $safeImprintUrl ?>" target="_blank" rel="noopener noreferrer"><?= _e('common.footer.imprint') ?></a>
                <?php endif; ?>
                <?php if ($safePrivacyUrl !== '#'): ?>
                    <span class="app-legal-sep" aria-hidden="true">&middot;</span>
                    <a href="<?= $safePrivacyUrl ?>" target="_blank" rel="noopener noreferrer"><?= _e('common.footer.privacy') ?></a>
                <?php endif; ?>
            </footer>
        </div>
    </div>

    <!-- Globale Suche (Spotlight Modal) -->
    <div class="modal-backdrop-spotlight" id="global-search-modal" role="dialog" aria-modal="true" aria-labelledby="global-search-input" style="display:none;">
        <div class="spotlight-card">
            <div class="spotlight-header">
                <span class="spotlight-search-icon"><?= svg_icon('search') ?></span>
                <input type="text" id="global-search-input" class="spotlight-input" placeholder="<?= _e('common.spotlight.placeholder') ?>" autocomplete="off" spellcheck="false">
                <button type="button" class="spotlight-close-btn" id="global-search-close-btn" title="<?= _e('common.spotlight.close_title') ?>" aria-label="<?= _e('common.close') ?>">
                    <?= svg_icon('x') ?>
                </button>
            </div>
            <div class="spotlight-body" id="global-search-results">
                <div class="spotlight-hint">
                    <?= _e('common.spotlight.hint') ?>
                </div>
            </div>
            <div class="spotlight-footer">
                <div class="spotlight-keys-guide">
                    <span><kbd class="mini-kbd"><?= svg_icon('arrow-up') ?></kbd> <kbd class="mini-kbd"><?= svg_icon('arrow-down') ?></kbd> <?= _e('common.spotlight.key_navigate') ?></span>
                    <span><kbd class="mini-kbd">&crarr;</kbd> <?= _e('common.spotlight.key_open') ?></span>
                    <span><kbd class="mini-kbd">Esc</kbd> <?= _e('common.spotlight.key_close') ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Schnellzugriffe verwalten Modal -->
    <div class="modal-backdrop-spotlight" id="quick-links-manage-modal" role="dialog" aria-modal="true" style="display:none;">
        <div class="quick-links-modal-card">
            <div class="modal-card-header">
                <div class="modal-title-wrap">
                    <span class="modal-title-icon"><?= svg_icon('pin') ?></span>
                    <h3 class="modal-title"><?= _e('common.quick_links_modal.title') ?></h3>
                </div>
                <button type="button" class="spotlight-close-btn" id="quick-links-modal-close" aria-label="<?= _e('common.close') ?>">
                    <?= svg_icon('x') ?>
                </button>
            </div>
            <div class="modal-card-body">
                <div class="quick-links-list" id="quick-links-manage-list">
                    <!-- Dynamisch via JavaScript befüllt -->
                </div>

                <div class="quick-links-add-form">
                    <h4 class="form-section-title"><?= _e('common.quick_links_modal.configure_title') ?></h4>
                    <form id="quick-link-form" class="ql-form">
                        <input type="hidden" id="ql-id" name="id" value="">
                        <div class="ql-form-row">
                            <label for="ql-title"><?= _e('common.quick_links_modal.name_label') ?></label>
                            <input type="text" id="ql-title" name="title" class="form-control form-control-sm" placeholder="<?= _e('common.quick_links_modal.name_placeholder') ?>" maxlength="60" required>
                        </div>
                        <div class="ql-form-row">
                            <label for="ql-url"><?= _e('common.quick_links_modal.url_label') ?></label>
                            <input type="text" id="ql-url" name="url" class="form-control form-control-sm" placeholder="<?= _e('common.quick_links_modal.url_placeholder') ?>" maxlength="255" required>
                        </div>
                        <div class="ql-form-row">
                            <label for="ql-icon"><?= _e('common.quick_links_modal.icon_label') ?></label>
                            <select id="ql-icon" name="icon" class="form-control form-control-sm">
                                <option value="bookmark"><?= _e('common.quick_links_modal.icon_bookmark') ?></option>
                                <option value="ticket"><?= _e('common.quick_links_modal.icon_ticket') ?></option>
                                <option value="server"><?= _e('common.quick_links_modal.icon_server') ?></option>
                                <option value="book-open"><?= _e('common.quick_links_modal.icon_book_open') ?></option>
                                <option value="users"><?= _e('common.quick_links_modal.icon_users') ?></option>
                                <option value="git-branch"><?= _e('common.quick_links_modal.icon_git_branch') ?></option>
                                <option value="alert-triangle"><?= _e('common.quick_links_modal.icon_alert_triangle') ?></option>
                                <option value="shield"><?= _e('common.quick_links_modal.icon_shield') ?></option>
                                <option value="star"><?= _e('common.quick_links_modal.icon_star') ?></option>
                                <option value="activity"><?= _e('common.quick_links_modal.icon_activity') ?></option>
                            </select>
                        </div>
                        <div class="ql-form-actions">
                            <button type="button" class="btn btn-secondary btn-sm" id="ql-cancel-edit-btn" style="display:none;"><?= _e('common.cancel') ?></button>
                            <button type="submit" class="btn btn-primary btn-sm" id="ql-submit-btn"><?= _e('common.save') ?></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <?php
    $appJsPath = $baseDirForFlag . '/public/assets/js/app.js';
    $jsAssetVersion = file_exists($appJsPath) ? (int) filemtime($appJsPath) : 1;
    foreach (glob($baseDirForFlag . '/public/assets/js/modules/*.js') ?: [] as $modJsPath) {
        $modMtime = (int) (@filemtime($modJsPath) ?: 0);
        if ($modMtime > $jsAssetVersion) {
            $jsAssetVersion = $modMtime;
        }
    }
    ?>
    <script type="module" src="/assets/js/app.js?v=<?= e((string) $jsAssetVersion) ?>"></script>
</body>
</html>
