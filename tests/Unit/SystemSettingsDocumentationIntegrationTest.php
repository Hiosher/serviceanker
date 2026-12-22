<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\SystemSettingsController;
use App\Core\Autoloader;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Testet die Einbindung der technischen Gesamtdokumentation in die Systemeinstellungen (/admin/settings)
 */
final class SystemSettingsDocumentationIntegrationTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testSystemSettingsControllerHasDocumentationMethod();
        $this->testDocumentationRouteExistsInRoutesConfig();
        $this->testSettingsViewIncludesDocumentationTab();
        $this->testDocumentationStandaloneViewExists();
        $this->testDocumentationCatalogProvidesAllDocsAndFeatures();
        $this->testDocumentationTabIncludesExplorerListAndSearch();

        echo "[OK] SystemSettingsDocumentationIntegrationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testDocumentationCatalogProvidesAllDocsAndFeatures(): void
    {
        $ref = new \ReflectionClass(SystemSettingsController::class);
        $controller = $ref->newInstanceWithoutConstructor();
        $method = $ref->getMethod('getDocumentationCatalog');
        $method->setAccessible(true);
        /** @var array<string, array<int, array{path: string, filename: string, title: string, display_title: string, badge: ?string, size: int}>> $catalog */
        $catalog = $method->invoke($controller);

        if (empty($catalog['master']) || count($catalog['master']) < 3) {
            throw new RuntimeException("Master-Dokumentation im Katalog ist leer oder unvollständig.");
        }
        $this->assertions++;

        if (empty($catalog['user_manuals']) || count($catalog['user_manuals']) < 4) {
            throw new RuntimeException("Rollen-Handbücher im Katalog sind unvollständig.");
        }
        $this->assertions++;

        if (empty($catalog['module_user_manuals'])) {
            throw new RuntimeException("Modul-Handbücher (Anwender) im Katalog fehlen.");
        }
        $firstModUser = $catalog['module_user_manuals'][0];
        if (str_contains((string) ($firstModUser['display_title'] ?? ''), 'Modul-Handbuch')) {
            throw new RuntimeException("Redundantes Kategorie-Präfix wurde in display_title nicht entfernt.");
        }
        $this->assertions += 2;

        if (empty($catalog['architecture']) || count($catalog['architecture']) < 4) {
            throw new RuntimeException("Architektur-Dokumentation im Katalog ist unvollständig.");
        }
        $this->assertions++;

        if (empty($catalog['features']) || count($catalog['features']) < 25) {
            throw new RuntimeException("Feature-Spezifikationen im Katalog sind unvollständig (< 25 Features).");
        }
        $firstFeature = $catalog['features'][0];
        if (($firstFeature['badge'] ?? null) === null || !str_starts_with((string) $firstFeature['badge'], 'F-')) {
            throw new RuntimeException("Feature-Spezifikation enthält kein kompaktes Feature-ID-Badge.");
        }
        $this->assertions += 2;
    }

    private function testDocumentationTabIncludesExplorerListAndSearch(): void
    {
        $platformView = (string) file_get_contents($this->rootDir . '/views/admin/settings/platform.php');
        if (!str_contains($platformView, '/admin/settings/documentation/visibility') || !str_contains($platformView, 'href="/documentation/admin"')) {
            throw new RuntimeException("views/admin/settings/platform.php enthält nicht Sichtbarkeitsformular und Link ins Dokumentations-Center.");
        }
        $this->assertions += 2;

        $standaloneView = (string) file_get_contents($this->rootDir . '/views/admin/settings/documentation.php');
        if (!str_contains($standaloneView, 'doc-explorer-container') || !str_contains($standaloneView, 'doc_explorer_sidebar.php')) {
            throw new RuntimeException("views/admin/settings/documentation.php bindet das gemeinsame Dokumenten-Explorer-Partial nicht ein.");
        }
        $this->assertions += 2;

        $partialContent = (string) file_get_contents($this->rootDir . '/views/partials/doc_explorer_sidebar.php');
        foreach (['doc-filter-input', 'data-doc-sidebar', 'data-doc-category-toggle', 'data-doc-sidebar-toggle', 'doc-filter-empty'] as $marker) {
            if (!str_contains($partialContent, $marker)) {
                throw new RuntimeException("views/partials/doc_explorer_sidebar.php fehlt der erwartete Marker '{$marker}'.");
            }
            $this->assertions++;
        }
    }

    private function testSystemSettingsControllerHasDocumentationMethod(): void
    {
        $ref = new \ReflectionClass(SystemSettingsController::class);
        if (!$ref->hasMethod('documentation')) {
            throw new RuntimeException("SystemSettingsController fehlt die Methode 'documentation'.");
        }
        $this->assertions++;

        $controllerSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Admin/SystemSettingsController.php');
        if (!str_contains($controllerSrc, "'documentation'")) {
            throw new RuntimeException("SystemSettingsController::index() akzeptiert den Tab 'documentation' nicht.");
        }
        $this->assertions++;
    }

    private function testDocumentationRouteExistsInRoutesConfig(): void
    {
        $routesContent = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        if (!str_contains($routesContent, '/admin/settings/documentation') || !str_contains($routesContent, '/admin/documentation')) {
            throw new RuntimeException("Die Routen '/admin/settings/documentation' oder '/admin/documentation' fehlen in app/Config/routes.php.");
        }
        $this->assertions += 2;

        $sidebarContent = (string) file_get_contents($this->rootDir . '/views/partials/sidebar.php');
        if (!str_contains($sidebarContent, '/documentation')) {
            throw new RuntimeException("Die Sidebar views/partials/sidebar.php enthält nicht den Menüpunkt '/documentation'.");
        }
        $this->assertions++;
    }

    private function testSettingsViewIncludesDocumentationTab(): void
    {
        $viewContent = (string) file_get_contents($this->rootDir . '/views/admin/settings/platform.php');
        if (!str_contains($viewContent, 'data-tab="tab-documentation"') || !str_contains($viewContent, 'id="tab-documentation"')) {
            throw new RuntimeException("views/admin/settings/platform.php enthält nicht den Tab 'tab-documentation'.");
        }
        $this->assertions += 2;
    }

    private function testDocumentationStandaloneViewExists(): void
    {
        $viewFile = $this->rootDir . '/views/admin/settings/documentation.php';
        if (!file_exists($viewFile)) {
            throw new RuntimeException("views/admin/settings/documentation.php existiert nicht.");
        }
        $this->assertions++;
    }
}
