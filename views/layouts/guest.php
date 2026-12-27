<?php
declare(strict_types=1);
/**
 * @var string $content
 * @var string|null $pageTitle
 */
$rawTheme = (string) ($currentTheme ?? 'system');
$currentTheme = in_array($rawTheme, ['system', 'light', 'dark'], true) ? $rawTheme : 'system';
$guestBaseDir = dirname(__DIR__, 2);
$allowedColorSchemes = ['blue', 'teal', 'emerald', 'indigo', 'amber', 'slate', 'custom'];
$resolvedScheme = (string) ($activeColorScheme ?? '');
if ($resolvedScheme === '' && is_file($guestBaseDir . '/storage/appearance.json')) {
    $cachedAppearance = @json_decode((string) file_get_contents($guestBaseDir . '/storage/appearance.json'), true);
    if (is_array($cachedAppearance) && isset($cachedAppearance['color_scheme'])) {
        $resolvedScheme = (string) $cachedAppearance['color_scheme'];
    }
}
$activeColorScheme = in_array($resolvedScheme, $allowedColorSchemes, true) ? $resolvedScheme : 'blue';
$customSchemeCssPath = $guestBaseDir . '/storage/appearance/custom-scheme.css';
$customSchemeCssVersion = (string) ($customSchemeCssVersion ?? (file_exists($customSchemeCssPath) ? filemtime($customSchemeCssPath) : '1'));
$appSourceUrl = trim((string) \App\Core\Env::get('APP_SOURCE_URL', 'https://github.com/Hiosher/serviceanker'));
$safeSourceUrl = safe_href($appSourceUrl, '#');
$appHomepageUrl = \App\Core\DemoMode::homepageUrl();
$safeHomepageUrl = $appHomepageUrl !== '' ? safe_href($appHomepageUrl, '#') : '#';
$appImprintUrl = \App\Core\DemoMode::imprintUrl();
$safeImprintUrl = $appImprintUrl !== '' ? safe_href($appImprintUrl, '#') : '#';
$appPrivacyUrl = \App\Core\DemoMode::privacyUrl();
$safePrivacyUrl = $appPrivacyUrl !== '' ? safe_href($appPrivacyUrl, '#') : '#';
$isDemoModeGuest = \App\Core\DemoMode::isEnabled();
$activeLocale = (string) ($activeLocale ?? \App\Core\LocaleContext::current());
$activeTextDirection = (string) ($activeTextDirection ?? \App\Core\LocaleContext::direction($activeLocale));
$i18nAssetVersion = (string) ($i18nAssetVersion ?? \App\Core\LocaleRegistry::jsCatalogVersion($activeLocale));
$enabledLocaleManifests = is_array($enabledLocaleManifests ?? null) && $enabledLocaleManifests !== []
    ? $enabledLocaleManifests
    : [\App\Core\LocaleContext::manifest($activeLocale)];
$guestCurrentPath = (string) ($guestCurrentPath ?? '/login');
$brandAppName = (string) ($brandAppName ?? 'ServiceAnker');
$brandShowPoweredBy = (bool) ($brandShowPoweredBy ?? true);
$brandHasCustomAppName = (bool) ($brandHasCustomAppName ?? ($brandAppName !== 'ServiceAnker'));
$brandFaviconUrl = (string) ($brandFaviconUrl ?? '/assets/favicon.svg');
$brandHasCustomFavicon = (bool) ($brandHasCustomFavicon ?? false);
$sidebarToneLight = in_array((string) ($sidebarToneLight ?? 'dark'), ['light', 'dark'], true) ? (string) $sidebarToneLight : 'dark';
$sidebarToneDark = in_array((string) ($sidebarToneDark ?? 'dark'), ['light', 'dark'], true) ? (string) $sidebarToneDark : 'dark';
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
<body class="layout-guest">
    <?php if (count($enabledLocaleManifests) > 1): ?>
        <div class="guest-locale-switcher" role="group" aria-label="<?= _e('common.topbar.language_aria') ?>">
            <?php if (count($enabledLocaleManifests) <= 3): ?>
                <div class="theme-segmented-control locale-segmented-control">
                    <?php foreach ($enabledLocaleManifests as $locManifest): ?>
                        <form method="post" action="/locale" class="locale-segment-form">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="locale" value="<?= e($locManifest->code) ?>">
                            <input type="hidden" name="return_to" value="<?= e($guestCurrentPath) ?>">
                            <button type="submit" class="theme-segment-btn<?= $activeLocale === $locManifest->code ? ' is-active' : '' ?>" aria-pressed="<?= $activeLocale === $locManifest->code ? 'true' : 'false' ?>" title="<?= e($locManifest->nativeName) ?>">
                                <span><?= e(strtoupper($locManifest->code)) ?></span>
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <form method="post" action="/locale" class="locale-select-form">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <input type="hidden" name="return_to" value="<?= e($guestCurrentPath) ?>">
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
    <main class="guest-container<?= $isDemoModeGuest ? ' guest-container-demo' : '' ?>">
        <?php require dirname(__DIR__) . '/partials/flash_messages.php'; ?>
        <?= $content ?>
        <footer class="guest-legal-footer" aria-label="<?= _e('common.footer.aria') ?>">
            <span><?= e($brandAppName) ?></span>
            <?php if ($brandHasCustomAppName && $brandShowPoweredBy): ?>
                <span aria-hidden="true">&middot;</span>
                <span><?= _e('common.footer.powered_by') ?></span>
            <?php endif; ?>
            <span aria-hidden="true">&middot;</span>
            <a href="https://www.gnu.org/licenses/agpl-3.0.html" target="_blank" rel="noopener noreferrer">GNU AGPL-3.0-or-later</a>
            <?php if ($safeHomepageUrl !== '#'): ?>
                <span aria-hidden="true">&middot;</span>
                <a href="<?= $safeHomepageUrl ?>" target="_blank" rel="noopener noreferrer"><?= _e('common.footer.homepage') ?></a>
            <?php endif; ?>
            <?php if ($safeSourceUrl !== '#'): ?>
                <span aria-hidden="true">&middot;</span>
                <a href="<?= $safeSourceUrl ?>" target="_blank" rel="noopener noreferrer"><?= _e('common.footer.source_code') ?></a>
            <?php endif; ?>
            <?php if ($safeImprintUrl !== '#'): ?>
                <span aria-hidden="true">&middot;</span>
                <a href="<?= $safeImprintUrl ?>" target="_blank" rel="noopener noreferrer"><?= _e('common.footer.imprint') ?></a>
            <?php endif; ?>
            <?php if ($safePrivacyUrl !== '#'): ?>
                <span aria-hidden="true">&middot;</span>
                <a href="<?= $safePrivacyUrl ?>" target="_blank" rel="noopener noreferrer"><?= _e('common.footer.privacy') ?></a>
            <?php endif; ?>
        </footer>
    </main>
    <?php
    $guestAppJsPath = $guestBaseDir . '/public/assets/js/app.js';
    $guestJsAssetVersion = file_exists($guestAppJsPath) ? (int) filemtime($guestAppJsPath) : 1;
    foreach (glob($guestBaseDir . '/public/assets/js/modules/*.js') ?: [] as $guestModJsPath) {
        $guestModMtime = (int) (@filemtime($guestModJsPath) ?: 0);
        if ($guestModMtime > $guestJsAssetVersion) {
            $guestJsAssetVersion = $guestModMtime;
        }
    }
    ?>
    <script type="module" src="/assets/js/app.js?v=<?= e((string) $guestJsAssetVersion) ?>"></script>
</body>
</html>
