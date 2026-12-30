<?php
declare(strict_types=1);

namespace App\Core {

use RuntimeException;

final class View
{
    public static function render(string $_viewTemplate, array $_viewData = [], ?string $_viewLayout = 'layouts/app', int $_statusCode = 200): void
    {
        $_viewBasePath = dirname(__DIR__, 2) . '/views/';
        $_viewFilePath = $_viewBasePath . ltrim($_viewTemplate, '/') . '.php';

        if (!is_file($_viewFilePath)) {
            throw new RuntimeException("View-Template nicht gefunden: {$_viewTemplate}");
        }

        if ($_viewLayout === 'layouts/app') {
            $_viewData = self::enrichAppLayoutData($_viewTemplate, $_viewData);
        }
        if ($_viewLayout === 'layouts/app' || $_viewLayout === 'layouts/guest') {
            $_viewData = self::enrichColorSchemeData($_viewData);
            $_viewData = self::enrichLocaleData($_viewData);
        }

        extract($_viewData, EXTR_SKIP);

        ob_start();
        require $_viewFilePath;
        $content = (string) ob_get_clean();

        if ($_viewLayout !== null) {
            $_viewLayoutFile = $_viewBasePath . ltrim($_viewLayout, '/') . '.php';
            if (!is_file($_viewLayoutFile)) {
                throw new RuntimeException("Layout-Template nicht gefunden: {$_viewLayout}");
            }
            ob_start();
            require $_viewLayoutFile;
            $finalHtml = (string) ob_get_clean();
            Response::html($finalHtml, $_statusCode);
        }

        Response::html($content, $_statusCode);
    }

    /**
     * XSS-sicheres Escaping für Ausgaben in Views (Architekturregel 8)
     */
    public static function e(mixed $value): string
    {
        if (is_array($value)) {
            $flat = array_map(
                static fn(mixed $item): string => is_scalar($item) || $item === null
                    ? (string) $item
                    : (string) json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $value
            );
            $str = implode(', ', $flat);
        } elseif (is_bool($value)) {
            $str = $value ? '1' : '';
        } elseif (is_scalar($value) || $value === null || (is_object($value) && method_exists($value, '__toString'))) {
            $str = (string) $value;
        } else {
            $str = (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Validiert und escapet URLs für HTML-`href`-Attribute (verhindert javascript:/data:/vbscript: und Protocol-Relative Redirects).
     */
    public static function safeHref(?string $url, string $fallback = '#'): string
    {
        if ($url === null) {
            return htmlspecialchars($fallback, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        $trimmed = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $lowerTrimmed = strtolower($trimmed);
        if (
            $trimmed === ''
            || preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1
            || str_starts_with($trimmed, '//')
            || str_starts_with($trimmed, '/\\')
            || str_starts_with($lowerTrimmed, '/%5c')
        ) {
            return htmlspecialchars($fallback, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        $compactLower = preg_replace('/\s+/', '', strtolower($trimmed)) ?? '';
        if (str_starts_with($compactLower, 'http://') || str_starts_with($compactLower, 'https://')) {
            $parsed = parse_url($trimmed);
            if (is_array($parsed) && !empty($parsed['host']) && filter_var($trimmed, FILTER_VALIDATE_URL) !== false) {
                return htmlspecialchars($trimmed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
            return htmlspecialchars($fallback, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        if (str_starts_with($compactLower, 'mailto:') || str_starts_with($trimmed, '/') || str_starts_with($trimmed, '#')) {
            if (preg_match('/^(?:javascript|vbscript|data|file):/i', $compactLower) === 1) {
                return htmlspecialchars($fallback, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
            return htmlspecialchars($trimmed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        return htmlspecialchars($fallback, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Formatiert einen UTC-DateTimeImmutable-Zeitstempel in die lokale Anzeige-Zeitzone (Architekturregel 6 & F-074)
     */
    public static function formatLocal(?\DateTimeImmutable $utcDate, ?string $format = null, string $default = ''): string
    {
        return LocaleFormatter::formatLocal($utcDate, $format, $default);
    }

    /**
     * Rendert ein sicheres Inline-SVG-Icon (Architekturregel 10)
     *
     * @param array<string, string|int> $attributes
     */
    public static function svgIcon(string $name, array $attributes = []): string
    {
        return IconHelper::render($name, $attributes);
    }

    /**
     * Bereitet globale Layout- und Navigationsdaten zentral vor, damit Views frei von Service-Aufrufen bleiben.
     *
     * @param array<string, mixed> $viewData
     * @return array<string, mixed>
     */
    private static function enrichAppLayoutData(string $viewTemplate, array $viewData): array
    {
        $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $currentPath = parse_url($requestUri, PHP_URL_PATH) ?: '/';
        $requestTab = is_string($_GET['tab'] ?? null) ? $_GET['tab'] : '';
        $viewData['currentPath'] ??= $currentPath;

        if (!array_key_exists('navigationGroups', $viewData)) {
            try {
                $navService = new \App\Services\NavigationService();
                $groups = $navService->buildForCurrentRequest($requestUri, $requestTab);
                $viewData['navigationGroups'] = $groups;
                if (in_array($viewTemplate, ['dashboard/index', 'requester/dashboard'], true) && !array_key_exists('navigationTiles', $viewData)) {
                    $viewData['navigationTiles'] = $navService->filterForDashboard($groups);
                }
            } catch (\Throwable) {
                $viewData['navigationGroups'] = [];
            }
        }

        if (!array_key_exists('quickLinks', $viewData) || !array_key_exists('isCurrentPinned', $viewData)) {
            $currentUser = (array) Session::get('user', []);
            $userId = (int) ($currentUser['id'] ?? Session::get('user_id', 0));
            $quickLinks = [];
            $isCurrentPinned = false;

            if ($userId > 0) {
                try {
                    $container = Container::getInstance();
                    if ($container->has(\App\Services\UserQuickLinkService::class) || class_exists(\App\Services\UserQuickLinkService::class)) {
                        /** @var \App\Services\UserQuickLinkService $quickLinkService */
                        $quickLinkService = $container->get(\App\Services\UserQuickLinkService::class);
                        $quickLinks = $quickLinkService->getQuickLinks($userId);
                        foreach ($quickLinks as $ql) {
                            if ($ql->url === $currentPath) {
                                $isCurrentPinned = true;
                                break;
                            }
                        }
                    }
                } catch (\Throwable) {
                    $quickLinks = [];
                }
            }

            $viewData['quickLinks'] ??= $quickLinks;
            $viewData['isCurrentPinned'] ??= $isCurrentPinned;
        }

        if (!array_key_exists('footerChangelogUrl', $viewData)) {
            $viewData['footerChangelogUrl'] = self::resolveFooterChangelogUrl();
        }

        return $viewData;
    }

    /**
     * Ermittelt den In-App-Changelog-Link für den angemeldeten App-Footer, sofern die aktuelle Rolle
     * Zugriff auf `CHANGELOG.md` im Dokumentations-Center besitzt und die Datei lokal vorhanden ist.
     */
    public static function resolveFooterChangelogUrl(
        ?string $roleSlug = null,
        ?bool $hasAdminSettingsPermission = null,
        ?string $docsBaseDir = null,
        ?\App\Services\DocumentationVisibilityService $visibilityService = null,
    ): ?string
    {
        try {
            $effectiveRole = $roleSlug ?? (string) Session::get('role_slug', 'requester');
            $hasAdminAccess = $hasAdminSettingsPermission ?? Session::hasPermission('system.settings');
            $resolvedVisibilityService = $visibilityService ?? new \App\Services\DocumentationVisibilityService();
            if (!$resolvedVisibilityService->canRoleAccessDoc('CHANGELOG.md', $effectiveRole, $hasAdminAccess)) {
                return null;
            }

            $docLocaleService = new \App\Services\DocumentationLocaleService($docsBaseDir);
            if ($docLocaleService->resolveFile('CHANGELOG.md') === null) {
                return null;
            }

            return '/documentation?doc=CHANGELOG.md';
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Reichert Layout-Daten um das aktive Corporate-Farbschema (F-062) und White-Labeling-Branding (F-116) an.
     *
     * @param array<string, mixed> $viewData
     * @return array<string, mixed>
     */
    private static function enrichColorSchemeData(array $viewData): array
    {
        $rawTheme = (string) ($_COOKIE['serviceanker_theme'] ?? 'system');
        $viewData['currentTheme'] ??= in_array($rawTheme, ['system', 'light', 'dark'], true) ? $rawTheme : 'system';
        $viewData['isSidebarCollapsed'] ??= (($_COOKIE['serviceanker_sidebar_collapsed'] ?? '') === 'true');
        $viewData['guestCurrentPath'] ??= (parse_url($_SERVER['REQUEST_URI'] ?? '/login', PHP_URL_PATH) ?: '/login');

        if (!array_key_exists('activeColorScheme', $viewData) || !array_key_exists('customSchemeCssVersion', $viewData)) {
            try {
                $schemeService = new \App\Services\ColorSchemeService();
                $resolved = $schemeService->resolveLayoutData();
                $viewData['activeColorScheme'] ??= $resolved['colorScheme'];
                $viewData['customSchemeCssVersion'] ??= $resolved['customCssVersion'];
                $viewData['sidebarToneLight'] ??= $resolved['sidebarIsLightLightMode'] ? 'light' : 'dark';
                $viewData['sidebarToneDark']  ??= $resolved['sidebarIsLightDarkMode'] ? 'light' : 'dark';
            } catch (\Throwable) {
                $viewData['activeColorScheme'] ??= 'blue';
                $viewData['customSchemeCssVersion'] ??= '1';
                $viewData['sidebarToneLight'] ??= 'dark';
                $viewData['sidebarToneDark']  ??= 'dark';
            }
        } else {
            $viewData['sidebarToneLight'] ??= 'dark';
            $viewData['sidebarToneDark']  ??= 'dark';
        }

        if (!array_key_exists('brandAppName', $viewData)) {
            try {
                $brandingService = new \App\Services\BrandingService();
                foreach ($brandingService->resolveLayoutData() as $bKey => $bVal) {
                    $viewData[$bKey] ??= $bVal;
                }
            } catch (\Throwable) {
                $viewData['brandAppName']            ??= \App\Services\BrandingService::DEFAULT_APP_NAME;
                $viewData['brandTagline']            ??= '';
                $viewData['brandLogoDisplay']        ??= 'logo_and_title';
                $viewData['brandShowPoweredBy']      ??= true;
                $viewData['brandHasCustomAppName']   ??= false;
                $viewData['brandLogoLightUrl']       ??= '';
                $viewData['brandLogoDarkUrl']        ??= '';
                $viewData['brandFaviconUrl']         ??= \App\Services\BrandingService::DEFAULT_FAVICON_URL;
                $viewData['brandHasCustomLogoLight'] ??= false;
                $viewData['brandHasCustomLogoDark']  ??= false;
                $viewData['brandHasCustomFavicon']   ??= false;
            }
        }
        $viewData['brandShowPoweredBy'] = true;

        // Dynamischen Seitentitel an konfigurierten Portalnamen anpassen (F-116)
        $brandName = (string) ($viewData['brandAppName'] ?? \App\Services\BrandingService::DEFAULT_APP_NAME);
        if (isset($viewData['pageTitle']) && is_string($viewData['pageTitle']) && $brandName !== '' && $brandName !== 'ServiceAnker') {
            $pt = $viewData['pageTitle'];
            if ($pt === 'ServiceAnker') {
                $viewData['pageTitle'] = $brandName;
            } elseif (str_ends_with($pt, ' – ServiceAnker')) {
                $viewData['pageTitle'] = substr($pt, 0, -strlen(' – ServiceAnker')) . ' – ' . $brandName;
            } elseif (str_ends_with($pt, ' - ServiceAnker')) {
                $viewData['pageTitle'] = substr($pt, 0, -strlen(' - ServiceAnker')) . ' - ' . $brandName;
            }
        }

        return $viewData;
    }

    /**
     * Reichert Layout-Daten zentral um aktive Sprache, Textrichtung, aktivierte Sprachpakete
     * und die Cache-Busting-Version für `/i18n/{locale}.js` an (F-074).
     *
     * @param array<string, mixed> $viewData
     * @return array<string, mixed>
     */
    private static function enrichLocaleData(array $viewData): array
    {
        $activeLocale = (string) ($viewData['activeLocale'] ?? LocaleContext::current());
        $manifest     = LocaleContext::manifest($activeLocale);

        $viewData['activeLocale']        ??= $manifest->code;
        $viewData['activeTextDirection'] ??= $manifest->direction;
        $viewData['i18nAssetVersion']    ??= LocaleRegistry::jsCatalogVersion($manifest->code);

        if (!array_key_exists('enabledLocaleManifests', $viewData)) {
            try {
                $localeService = new \App\Services\LocaleService();
                $viewData['enabledLocaleManifests'] = $localeService->getEnabledManifests();
            } catch (\Throwable) {
                $viewData['enabledLocaleManifests'] = [$manifest];
            }
        }

        return $viewData;
    }

    /**
     * Liefert die CSS-Klasse für Viewport-Tabellen-Cards (F-102).
     */
    public static function tableViewportClass(mixed $pagination, bool $enabled = true): string
    {
        if (
            !$enabled
            || !$pagination instanceof \App\DTOs\PaginationDto
            || !$pagination->autoModeEnabled
            || $pagination->viewportKey === ''
        ) {
            return '';
        }

        return ' table-viewport-card';
    }

    /**
     * Rendert XSS-sichere deklarative `data-vp-*`-Attribute für Viewport-Tabellen-Cards (F-102).
     */
    public static function tableViewportAttrs(mixed $pagination, bool $enabled = true, int $estimatedRowHeight = 48): string
    {
        if (
            !$enabled
            || !$pagination instanceof \App\DTOs\PaginationDto
            || !$pagination->autoModeEnabled
            || $pagination->viewportKey === ''
        ) {
            return '';
        }

        $attrs = $pagination->viewportAttributes($estimatedRowHeight);
        if ($attrs === []) {
            return '';
        }

        $html = '';
        foreach ($attrs as $name => $value) {
            $html .= ' ' . self::e($name) . '="' . self::e($value) . '"';
        }

        return $html;
    }
}
}

namespace {
    if (!function_exists('e')) {
        function e(mixed $value): string
        {
            return \App\Core\View::e($value);
        }
    }

    if (!function_exists('safe_href')) {
        function safe_href(?string $url, string $fallback = '#'): string
        {
            return \App\Core\View::safeHref($url, $fallback);
        }
    }

    if (!function_exists('table_viewport_class')) {
        /**
         * Liefert bei aktivem Viewport-Modus die CSS-Klasse ` table-viewport-card` (F-102).
         */
        function table_viewport_class(mixed $pagination, bool $enabled = true): string
        {
            return \App\Core\View::tableViewportClass($pagination, $enabled);
        }
    }

    if (!function_exists('table_viewport_attrs')) {
        /**
         * Rendert XSS-sichere `data-vp-*`-Attribute für die adaptive Viewport-Paginierung (F-102).
         */
        function table_viewport_attrs(mixed $pagination, bool $enabled = true, int $estimatedRowHeight = 48): string
        {
            return \App\Core\View::tableViewportAttrs($pagination, $enabled, $estimatedRowHeight);
        }
    }

    if (!function_exists('__')) {
        /**
         * Übersetzt einen Sprachschlüssel in die aktive oder angegebene Sprache (F-074).
         *
         * @param array<string, string|int|float|bool|null> $params
         */
        function __(string $key, array $params = [], ?string $locale = null): string
        {
            return \App\Core\Translator::trans($key, $params, $locale);
        }
    }

    if (!function_exists('_e')) {
        /**
         * Übersetzt einen Sprachschlüssel und escapet die Ausgabe XSS-sicher für HTML-Views (F-074).
         *
         * @param array<string, string|int|float|bool|null> $params
         */
        function _e(string $key, array $params = [], ?string $locale = null): string
        {
            return \App\Core\View::e(\App\Core\Translator::trans($key, $params, $locale));
        }
    }

    if (!function_exists('format_local')) {
        /**
         * Formatiert einen UTC-DateTimeImmutable-Zeitstempel in die lokale Anzeige-Zeitzone (Architekturregel 6 & F-074)
         */
        function format_local(?\DateTimeImmutable $utcDate, ?string $format = null, string $default = ''): string
        {
            return \App\Core\View::formatLocal($utcDate, $format, $default);
        }
    }

    if (!function_exists('format_date')) {
        function format_date(?\DateTimeImmutable $utcDate, string $default = '', ?string $locale = null): string
        {
            return \App\Core\LocaleFormatter::formatDate($utcDate, $default, $locale);
        }
    }

    if (!function_exists('format_datetime')) {
        function format_datetime(?\DateTimeImmutable $utcDate, bool $withSeconds = false, string $default = '', ?string $locale = null): string
        {
            return \App\Core\LocaleFormatter::formatDateTime($utcDate, $withSeconds, $default, $locale);
        }
    }

    if (!function_exists('format_number')) {
        function format_number(int|float $value, int $decimals = 0, ?string $locale = null): string
        {
            return \App\Core\LocaleFormatter::formatNumber($value, $decimals, $locale);
        }
    }

    if (!function_exists('format_currency')) {
        function format_currency(int|float $value, string $currency = 'EUR', ?string $locale = null): string
        {
            return \App\Core\LocaleFormatter::formatCurrency($value, $currency, $locale);
        }
    }

    if (!function_exists('svg_icon')) {
        /**
         * @param array<string, string|int> $attributes
         */
        function svg_icon(string $name, array $attributes = []): string
        {
            return \App\Core\View::svgIcon($name, $attributes);
        }
    }

    if (!function_exists('icon')) {
        /**
         * @param array<string, string|int> $attributes
         */
        function icon(string $name, array $attributes = []): string
        {
            return \App\Core\View::svgIcon($name, $attributes);
        }
    }

    if (!function_exists('is_revisor')) {
        /**
         * Prüft konsistent zu RevisorReadOnlyMiddleware, ob der aktuelle Benutzer eine
         * schreibgeschützte Revisor-Rolle (Systemrolle oder Custom-Rolle mit base_role=revisor) hat (F-092).
         */
        function is_revisor(): bool
        {
            return \App\Core\Session::isReadOnlyRevisor();
        }
    }

    if (!function_exists('is_module_enabled')) {
        /**
         * Prüft, ob ein Systemmodul aktiv ist (Fail-Closed bei unerwarteten Fehlern).
         */
        function is_module_enabled(\App\Enums\SystemModule|string $module): bool
        {
            try {
                $service = new \App\Services\ModuleManagementService();
                return $service->isEnabled($module);
            } catch (\Throwable) {
                return false;
            }
        }
    }

    if (!function_exists('is_dashboard_widget_visible')) {
        /**
         * Prüft, ob ein Dashboard-Widget sichtbar ist (Fail-Closed bei unerwarteten Fehlern).
         */
        function is_dashboard_widget_visible(string $widgetKey): bool
        {
            try {
                $service = new \App\Services\ModuleManagementService();
                return $service->isDashboardWidgetVisible($widgetKey);
            } catch (\Throwable) {
                return false;
            }
        }
    }

    if (!function_exists('has_visible_documentation')) {
        /**
         * Prüft, ob für die aktuell angemeldete Rolle mindestens ein Dokument im Dokumentations-Center sichtbar ist (F-067).
         */
        function has_visible_documentation(): bool
        {
            try {
                $roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
                $hasAdminAccess = \App\Core\Session::hasPermission('system.settings');
                $service = new \App\Services\DocumentationVisibilityService();
                return $service->hasAnyVisibleDocsForRole($roleSlug, $hasAdminAccess);
            } catch (\Throwable) {
                return true;
            }
        }
    }

    if (!function_exists('navigation_groups')) {
        /**
         * Fallback-Helper für isoliert gerenderte Sidebar-Partials (z. B. in Unit-Tests).
         *
         * @return list<\App\DTOs\Navigation\NavigationGroupDto>
         */
        function navigation_groups(): array
        {
            try {
                $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
                $requestTab = is_string($_GET['tab'] ?? null) ? $_GET['tab'] : '';
                return (new \App\Services\NavigationService())->buildForCurrentRequest($requestUri, $requestTab);
            } catch (\Throwable) {
                return [];
            }
        }
    }

    if (!function_exists('navigation_dashboard_tiles')) {
        /**
         * Liefert die gefilterten Startseiten-Navigationskacheln.
         *
         * @param list<\App\DTOs\Navigation\NavigationGroupDto>|null $groups
         * @return list<\App\DTOs\Navigation\NavigationGroupDto>
         */
        function navigation_dashboard_tiles(?array $groups = null): array
        {
            try {
                $service = new \App\Services\NavigationService();
                $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
                $requestTab = is_string($_GET['tab'] ?? null) ? $_GET['tab'] : '';
                return $service->filterForDashboard($groups ?? $service->buildForCurrentRequest($requestUri, $requestTab));
            } catch (\Throwable) {
                return [];
            }
        }
    }
}
