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
        $this->testMarkdownHelperRendersTablesAndMermaidDiagrams();
        $this->testMarkdownHelperRendersLatexMathFormulas();
        $this->testMarkdownHelperReplacesUrlsDynamically();
        $this->testMarkdownHelperGeneratesAccurateAnchorSlugs();
        $this->testUserManualCanBeRenderedAsHtml();
        $this->testAdminManualCanBeRenderedAsHtml();
        $this->testKnowledgeBaseControllerHasManualMethods();
        $this->testManualRoutesAreConfiguredInRouter();

        echo "[OK] KnowledgeBaseManualIntegrationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testMarkdownHelperRendersLatexMathFormulas(): void
    {
        $md = "Bedingung: PHP $\\ge$ 8.2\n\n$$\\text{Priorität} = f(\\text{Auswirkung / Impact}, \\text{Dringlichkeit / Urgency})$$";
        $html = MarkdownHelper::render($md);

        if (!str_contains($html, 'math-inline') || !str_contains($html, '≥')) {
            throw new RuntimeException("Inline-Math mit LaTeX-Symbol $\\ge$ wurde nicht zu ≥ transformiert.");
        }
        $this->assertions++;

        if (!str_contains($html, 'math-formula-card') || !str_contains($html, 'Priorität = f(Auswirkung / Impact, Dringlichkeit / Urgency)')) {
            throw new RuntimeException("Display-Math Formel wurde nicht korrekt als Formelkarte formatiert.");
        }
        $this->assertions++;
    }

    private function testMarkdownHelperRendersTablesAndMermaidDiagrams(): void
    {
        $md = "| Spalte 1 | Spalte 2 |\n| :--- | :---: |\n| Wert A | Wert B |\n\n```mermaid\ngraph TD\nA --> B\n```\n\n```mermaid\nsequenceDiagram\nactor User\nparticipant Svc\nUser->>Svc: Request\nSvc-->>User: Response\n```";
        $html = MarkdownHelper::render($md);

        if (!str_contains($html, '<table') || !str_contains($html, 'table-responsive') || !str_contains($html, 'Wert A')) {
            throw new RuntimeException("Tabelle wurde nicht korrekt als responsive HTML-Tabelle gerendert.");
        }
        $this->assertions++;

        if (!str_contains($html, 'native-diagram-card') || !str_contains($html, '<svg')) {
            throw new RuntimeException("Mermaid-Diagramm wurde nicht in ein natives SVG-Vektordiagramm transformiert.");
        }
        $this->assertions++;

        if (!str_contains($html, 'ITIL Sequenzdiagramm') || !str_contains($html, 'seq-arrow')) {
            throw new RuntimeException("Mermaid-Sequenzdiagramm wurde nicht als natives SVG transformiert.");
        }
        $this->assertions++;
    }

    private function testMarkdownHelperReplacesUrlsDynamically(): void
    {
        $md = "Hier ist die URL: http://localhost:8080/login oder https://itsm.ihre-domain.de/api.";
        $html = MarkdownHelper::render($md);

        $configuredAppUrl = rtrim((string) \App\Core\Env::get('APP_URL', 'http://localhost:8080'), '/');
        if (str_contains($html, 'https://itsm.ihre-domain.de')) {
            throw new RuntimeException("Platzhalter-Domain https://itsm.ihre-domain.de wurde nicht durch APP_URL ersetzt.");
        }
        $this->assertions++;

        if (!str_contains($html, $configuredAppUrl)) {
            throw new RuntimeException("APP_URL wurde nicht im gerenderten Text gefunden.");
        }
        $this->assertions++;
    }

    private function testMarkdownHelperGeneratesAccurateAnchorSlugs(): void
    {
        $slug1 = MarkdownHelper::slugify("1. Einleitung & Erste Schritte");
        $slug2 = MarkdownHelper::slugify("2.10 Neue Berechtigungen beantragen (IRM)");
        $slug3 = MarkdownHelper::slugify("6. SLA-Profile, Prioritätsmatrix & Feiertagskalender");

        if ($slug1 !== '1-einleitung--erste-schritte') {
            throw new RuntimeException("Slug 1 ungültig: '{$slug1}'");
        }
        $this->assertions++;

        if ($slug2 !== '210-neue-berechtigungen-beantragen-irm') {
            throw new RuntimeException("Slug 2 ungültig: '{$slug2}'");
        }
        $this->assertions++;

        if ($slug3 !== '6-sla-profile-prioritätsmatrix--feiertagskalender') {
            throw new RuntimeException("Slug 3 ungültig: '{$slug3}'");
        }
        $this->assertions++;
    }

    private function testMarkdownHelperTransformsBasicElements(): void
    {
        $md = "# Haupttitel\n\nEin einfacher Absatz mit **fettem** und *kursivem* Text.\n\n- Punkt 1\n- Punkt 2\n\n---\n\n1. Schritt 1\n2. Schritt 2\n   * Unterpunkt 2.1\n\n- [ ] Offene Aufgabe\n- [x] Erledigte Aufgabe";
        $html = MarkdownHelper::render($md);

        if (!str_contains($html, '<h1 id="haupttitel"') || !str_contains($html, '<strong>fettem</strong>') || !str_contains($html, '<em>kursivem</em>')) {
            throw new RuntimeException("MarkdownHelper hat Überschrift, Fettdruck oder Kursivtext nicht korrekt transformiert.");
        }
        $this->assertions++;

        if (!str_contains($html, '<li>Punkt 1</li>') || !str_contains($html, '<hr class="my-4">')) {
            throw new RuntimeException("MarkdownHelper hat Liste oder Trennlinie nicht korrekt transformiert.");
        }
        $this->assertions++;

        if (!str_contains($html, '<ol class="my-2">') || !str_contains($html, '<li>Schritt 1</li>') || !str_contains($html, '<li>Unterpunkt 2.1</li>')) {
            throw new RuntimeException("MarkdownHelper hat nummerierte oder verschachtelte Listen nicht korrekt transformiert.");
        }
        $this->assertions++;

        if (!str_contains($html, 'task-list-item') || !str_contains($html, 'type="checkbox"') || !str_contains($html, 'checked')) {
            throw new RuntimeException("MarkdownHelper hat Checklisten / Task-Lists nicht korrekt transformiert.");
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
