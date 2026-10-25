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

        echo "[OK] SystemSettingsDocumentationIntegrationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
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
        if (!str_contains($routesContent, '/admin/settings/documentation')) {
            throw new RuntimeException("Die Route '/admin/settings/documentation' fehlt in app/Config/routes.php.");
        }
        $this->assertions++;
    }

    private function testSettingsViewIncludesDocumentationTab(): void
    {
        $viewContent = (string) file_get_contents($this->rootDir . '/views/admin/settings/index.php');
        if (!str_contains($viewContent, 'data-tab="tab-documentation"') || !str_contains($viewContent, 'id="tab-documentation"')) {
            throw new RuntimeException("views/admin/settings/index.php enthält nicht den Tab 'tab-documentation'.");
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
