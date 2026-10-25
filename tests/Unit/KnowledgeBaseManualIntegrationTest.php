<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\KnowledgeBaseController;
use App\Core\Autoloader;
use App\Core\MarkdownHelper;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Testet die Einbindung der beiden Handbücher (User & Admin) in das Knowledge-Management (/kb)
 */
final class KnowledgeBaseManualIntegrationTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testMarkdownHelperTransformsBasicElements();
        $this->testMarkdownHelperHandlesAlertsAndCodeBlocks();
        $this->testUserManualCanBeRenderedAsHtml();
        $this->testAdminManualCanBeRenderedAsHtml();
        $this->testKnowledgeBaseControllerHasManualMethods();
        $this->testManualRoutesAreConfiguredInRouter();

        echo "[OK] KnowledgeBaseManualIntegrationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testMarkdownHelperTransformsBasicElements(): void
    {
        $md = "# Haupttitel\n\nEin einfacher Absatz mit **fettem** und *kursivem* Text.\n\n- Punkt 1\n- Punkt 2\n\n---";
        $html = MarkdownHelper::render($md);

        if (!str_contains($html, '<h1 id="haupttitel"') || !str_contains($html, '<strong>fettem</strong>')) {
            throw new RuntimeException("MarkdownHelper hat Überschrift oder Fettdruck nicht korrekt transformiert.");
        }
        $this->assertions++;

        if (!str_contains($html, '<li>Punkt 1</li>') || !str_contains($html, '<hr class="my-4">')) {
            throw new RuntimeException("MarkdownHelper hat Liste oder Trennlinie nicht korrekt transformiert.");
        }
        $this->assertions++;
    }

    private function testMarkdownHelperHandlesAlertsAndCodeBlocks(): void
    {
        $md = "> [!IMPORTANT]\n> Dies ist ein wichtiger Hinweis.\n\n```bash\necho 'hello world'\n```";
        $html = MarkdownHelper::render($md);

        if (!str_contains($html, 'alert-primary') || !str_contains($html, 'Wichtig:')) {
            throw new RuntimeException("MarkdownHelper hat GitHub-Alert nicht korrekt verarbeitet.");
        }
        $this->assertions++;

        if (!str_contains($html, '<pre class="bg-dark') || !str_contains($html, 'hello world')) {
            throw new RuntimeException("MarkdownHelper hat Fenced Code Block nicht geschützt oder gerendert.");
        }
        $this->assertions++;
    }

    private function testUserManualCanBeRenderedAsHtml(): void
    {
        $userDocPath = $this->rootDir . '/docs/USER_MANUAL.md';
        if (!file_exists($userDocPath)) {
            throw new RuntimeException("USER_MANUAL.md existiert nicht.");
        }
        $this->assertions++;

        $md = (string) file_get_contents($userDocPath);
        $html = MarkdownHelper::render($md);

        if (strlen($html) < 5000 || !str_contains($html, 'Benutzer-Handbuch')) {
            throw new RuntimeException("USER_MANUAL.md HTML-Rendering fehlgeschlagen oder auffällig kurz.");
        }
        $this->assertions++;
    }

    private function testAdminManualCanBeRenderedAsHtml(): void
    {
        $adminDocPath = $this->rootDir . '/docs/ADMIN_MANUAL.md';
        if (!file_exists($adminDocPath)) {
            throw new RuntimeException("ADMIN_MANUAL.md existiert nicht.");
        }
        $this->assertions++;

        $md = (string) file_get_contents($adminDocPath);
        $html = MarkdownHelper::render($md);

        if (strlen($html) < 5000 || !str_contains($html, 'Administrator-Handbuch')) {
            throw new RuntimeException("ADMIN_MANUAL.md HTML-Rendering fehlgeschlagen oder auffällig kurz.");
        }
        $this->assertions++;
    }

    private function testKnowledgeBaseControllerHasManualMethods(): void
    {
        $ref = new \ReflectionClass(KnowledgeBaseController::class);
        if (!$ref->hasMethod('userManual') || !$ref->hasMethod('adminManual')) {
            throw new RuntimeException("KnowledgeBaseController fehlen die Methoden userManual oder adminManual.");
        }
        $this->assertions += 2;
    }

    private function testManualRoutesAreConfiguredInRouter(): void
    {
        $routesContent = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        if (!str_contains($routesContent, '/kb/manual/user') || !str_contains($routesContent, '/kb/manual/admin')) {
            throw new RuntimeException("Die Routen /kb/manual/user und /kb/manual/admin fehlen in app/Config/routes.php.");
        }
        $this->assertions += 2;
    }
}
