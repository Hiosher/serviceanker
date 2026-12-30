<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\DocumentationController;
use App\Core\Autoloader;
use App\Core\MarkdownHelper;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

/**
 * F-037: Unit-Test für das einheitliche, rollenbasierte Dokumentations-Center
 * und die dynamische Link-Standardisierung im MarkdownHelper.
 */
final class RoleBasedDocumentationCenterTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testDocumentationControllerHasRequiredMethods();
        $this->testRoutesConfigContainsDocumentationCenterRoutes();
        $this->testMarkdownHelperNormalizesDocLinks();
        $this->testMarkdownHelperPreventsAdminRelativeLinks();
        $this->testMarkdownHelperPreservesAnchorsAndExternalLinks();
        $this->testKnowledgeBaseViewLinksToDocumentationCenter();
        $this->testSidebarFooterContainsDocumentationLink();
        $this->testFilterUserManualByEnabledModules();
        $this->testDockerignoreIncludesInAppDocsDirectory();

        echo "[OK] RoleBasedDocumentationCenterTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testDocumentationControllerHasRequiredMethods(): void
    {
        $ref = new \ReflectionClass(DocumentationController::class);
        $methods = ['index', 'admin', 'user', 'adminRedirect', 'userManualRedirect', 'adminManualRedirect'];
        foreach ($methods as $m) {
            if (!$ref->hasMethod($m)) {
                throw new RuntimeException("DocumentationController fehlt die Methode '{$m}'.");
            }
            $this->assertions++;
        }
    }

    private function testRoutesConfigContainsDocumentationCenterRoutes(): void
    {
        $routesContent = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $requiredRoutes = ['/documentation', '/documentation/admin', '/documentation/user'];
        foreach ($requiredRoutes as $r) {
            if (!str_contains($routesContent, "'{$r}'") && !str_contains($routesContent, "\"{$r}\"")) {
                throw new RuntimeException("app/Config/routes.php fehlt die Route '{$r}'.");
            }
            $this->assertions++;
        }
    }

    private function testMarkdownHelperNormalizesDocLinks(): void
    {
        // 1. Link zu hardening.md im Admin-Modus
        $link1 = MarkdownHelper::normalizeDocLink('hardening.md', '/documentation/admin');
        if ($link1 !== '/documentation/admin?doc=hardening.md') {
            throw new RuntimeException("normalizeDocLink hardening.md fehlgeschlagen: '{$link1}'");
        }
        $this->assertions++;

        // 2. Link mit docs/ Präfix
        $link2 = MarkdownHelper::normalizeDocLink('docs/hardening.md', '/documentation/admin');
        if ($link2 !== '/documentation/admin?doc=hardening.md') {
            throw new RuntimeException("normalizeDocLink docs/hardening.md fehlgeschlagen: '{$link2}'");
        }
        $this->assertions++;

        // 3. Link zu historischem /kb/manual/admin
        $link3 = MarkdownHelper::normalizeDocLink('/kb/manual/admin', '/documentation/admin');
        if ($link3 !== '/documentation/admin?doc=ADMIN_MANUAL.md') {
            throw new RuntimeException("normalizeDocLink /kb/manual/admin fehlgeschlagen: '{$link3}'");
        }
        $this->assertions++;

        // 4. Link zu historischem /admin/settings/documentation
        $link4 = MarkdownHelper::normalizeDocLink('/admin/settings/documentation', '/documentation/admin');
        if ($link4 !== '/documentation/admin?doc=TECHNICAL_DOCUMENTATION.md') {
            throw new RuntimeException("normalizeDocLink /admin/settings/documentation fehlgeschlagen: '{$link4}'");
        }
        $this->assertions++;

        // 5. Link zu USER_MANUAL.md im User-Modus
        $link5 = MarkdownHelper::normalizeDocLink('USER_MANUAL.md', '/documentation/user');
        if ($link5 !== '/documentation/user?doc=USER_MANUAL.md') {
            throw new RuntimeException("normalizeDocLink USER_MANUAL.md in /documentation/user fehlgeschlagen: '{$link5}'");
        }
        $this->assertions++;

        // 6. Relativer Link aus Unterverzeichnis features/
        $link6 = MarkdownHelper::normalizeDocLink('010-asset-tracking.md', '/documentation/admin', 'features/035-contract.md');
        if ($link6 !== '/documentation/admin?doc=features/010-asset-tracking.md') {
            throw new RuntimeException("normalizeDocLink relativer Feature-Link fehlgeschlagen: '{$link6}'");
        }
        $this->assertions++;

        // 7. Relativer Link mit ../ aus Unterverzeichnis features/
        $link7 = MarkdownHelper::normalizeDocLink('../hardening.md', '/documentation/admin', 'features/035-contract.md');
        if ($link7 !== '/documentation/admin?doc=hardening.md') {
            throw new RuntimeException("normalizeDocLink ../hardening.md fehlgeschlagen: '{$link7}'");
        }
        $this->assertions++;

        // 8. Relativer Link auf Projekt-Root-CHANGELOG.md
        $link8 = MarkdownHelper::normalizeDocLink('../CHANGELOG.md', '/documentation/admin');
        if ($link8 !== '/documentation/admin?doc=CHANGELOG.md') {
            throw new RuntimeException("normalizeDocLink ../CHANGELOG.md fehlgeschlagen: '{$link8}'");
        }
        $this->assertions++;
    }

    private function testMarkdownHelperPreventsAdminRelativeLinks(): void
    {
        $md = "Lesen Sie den [Sicherheitsleitfaden](hardening.md) und das [Admin-Handbuch](/kb/manual/admin) sowie die [Technik](/admin/settings/documentation).";
        $html = MarkdownHelper::render($md, '/documentation/admin');

        // Unzulässiges /admin/hardening.md darf NIEMALS vorkommen
        if (str_contains($html, 'href="hardening.md"') || str_contains($html, '/admin/hardening.md')) {
            throw new RuntimeException("MarkdownHelper hat unzulässigen Pfad 'hardening.md' oder '/admin/hardening.md' gerendert.");
        }
        $this->assertions++;

        if (!str_contains($html, 'href="/documentation/admin?doc=hardening.md"')) {
            throw new RuntimeException("Zielpfad /documentation/admin?doc=hardening.md fehlt im gerenderten HTML.");
        }
        $this->assertions++;

        if (!str_contains($html, 'href="/documentation/admin?doc=ADMIN_MANUAL.md"')) {
            throw new RuntimeException("Admin-Handbuch wurde nicht zu /documentation/admin?doc=ADMIN_MANUAL.md standardisiert.");
        }
        $this->assertions++;

        if (!str_contains($html, 'href="/documentation/admin?doc=TECHNICAL_DOCUMENTATION.md"')) {
            throw new RuntimeException("Technische Doku wurde nicht zu /documentation/admin?doc=TECHNICAL_DOCUMENTATION.md standardisiert.");
        }
        $this->assertions++;
    }

    private function testMarkdownHelperPreservesAnchorsAndExternalLinks(): void
    {
        $md = "[Zum Abschnitt](#kapitel-2) oder [Extern](https://example.com) oder [Mail](mailto:support@example.com)";
        $html = MarkdownHelper::render($md, '/documentation/admin');

        if (!str_contains($html, 'href="#kapitel-2"')) {
            throw new RuntimeException("Anker-Link #kapitel-2 wurde verändert.");
        }
        $this->assertions++;

        if (!str_contains($html, 'href="https://example.com"') || !str_contains($html, 'target="_blank"')) {
            throw new RuntimeException("Externer Link wurde nicht korrekt mit target=_blank formatiert.");
        }
        $this->assertions++;

        if (!str_contains($html, 'href="mailto:support@example.com"')) {
            throw new RuntimeException("Mailto-Link wurde modifiziert.");
        }
        $this->assertions++;
    }

    private function testKnowledgeBaseViewLinksToDocumentationCenter(): void
    {
        $kbView = (string) file_get_contents($this->rootDir . '/views/kb/index.php');
        if (!str_contains($kbView, 'href="/documentation"')) {
            throw new RuntimeException("views/kb/index.php enthält nicht den Link auf '/documentation'.");
        }
        $this->assertions++;

        $hasInlineTitle = str_contains($kbView, 'ServiceAnker Dokumentations-Center &amp; Handbücher');
        $hasI18nTitle   = str_contains($kbView, "kb.index.doc_banner_title")
            && \App\Core\Translator::trans('kb.index.doc_banner_title', [], 'de') === 'ServiceAnker Dokumentations-Center & Handbücher';
        if (!$hasInlineTitle && !$hasI18nTitle) {
            throw new RuntimeException("views/kb/index.php enthält nicht den Titel der einheitlichen Kachel.");
        }
        $this->assertions++;
    }

    private function testSidebarFooterContainsDocumentationLink(): void
    {
        $sidebarView = (string) file_get_contents($this->rootDir . '/views/partials/sidebar.php');
        if (!str_contains($sidebarView, 'sidebar-footer-link') || !str_contains($sidebarView, 'href="/documentation"')) {
            throw new RuntimeException("views/partials/sidebar.php fehlt der Footer-Link auf /documentation.");
        }
        $this->assertions += 2;
    }

    private function testFilterUserManualByEnabledModules(): void
    {
        $userDocPath = $this->rootDir . '/docs/USER_MANUAL.md';
        if (!file_exists($userDocPath)) {
            throw new RuntimeException("docs/USER_MANUAL.md existiert nicht.");
        }

        $rawMarkdown = (string) file_get_contents($userDocPath);
        $ref = new \ReflectionClass(DocumentationController::class);
        $method = $ref->getMethod('filterUserManualByEnabledModules');
        $method->setAccessible(true);

        $controller = $ref->newInstanceWithoutConstructor();

        // 1. Ungefiltert (alle Module aktiv)
        $filteredAll = (string) $method->invoke($controller, $rawMarkdown);
        if (empty($filteredAll) || strlen($filteredAll) < 1000) {
            throw new RuntimeException("filterUserManualByEnabledModules hat leeren oder unvollständigen Inhalt zurückgegeben.");
        }
        $this->assertions += 2;

        // 2. Modul Change Management simulativ deaktivieren
        $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'] = 'false';
        \App\Services\ModuleManagementService::clearCache();

        $filteredDisabled = (string) $method->invoke($controller, $rawMarkdown);

        // Im Inhaltsverzeichnis darf Kapitel 5 und Unterabschnitt 4.2 nicht mehr auftauchen
        $tocPos = strpos($filteredDisabled, '## Inhaltsverzeichnis');
        $tocEnd = strpos($filteredDisabled, "\n---", $tocPos);
        $tocBlock = substr($filteredDisabled, $tocPos, $tocEnd - $tocPos);

        if (str_contains($tocBlock, 'Enterprise Change Management') || str_contains($tocBlock, '5.1 [Änderungsantrag')) {
            throw new RuntimeException("Kapitel 5 wurde im Inhaltsverzeichnis trotz deaktiviertem Modul nicht entfernt.");
        }
        $this->assertions++;

        if (str_contains($tocBlock, '4.2 [Change Advisory Board')) {
            throw new RuntimeException("Unterabschnitt 4.2 wurde im Inhaltsverzeichnis trotz deaktiviertem Change-Modul nicht entfernt.");
        }
        $this->assertions++;

        // Im Fließtext darf Kapitel 5 ebenfalls nicht mehr auftauchen
        if (str_contains($filteredDisabled, '## 5. Enterprise Change Management (ECM)')) {
            throw new RuntimeException("Fließtext-Kapitel 5 wurde bei deaktiviertem Modul nicht ausgeblendet.");
        }
        $this->assertions++;

        // Bereinigung
        unset($_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED']);
        \App\Services\ModuleManagementService::clearCache();

        // 3. Module IRM und Problem Management simulativ deaktivieren
        $_ENV['MODULE_IRM_ENABLED'] = 'false';
        $_ENV['MODULE_PROBLEM_MANAGEMENT_ENABLED'] = 'false';
        \App\Services\ModuleManagementService::clearCache();

        $filteredMulti = (string) $method->invoke($controller, $rawMarkdown);
        $tocPosMulti = strpos($filteredMulti, '## Inhaltsverzeichnis');
        $tocEndMulti = strpos($filteredMulti, "\n---", $tocPosMulti);
        $tocBlockMulti = substr($filteredMulti, $tocPosMulti, $tocEndMulti - $tocPosMulti);

        if (str_contains($tocBlockMulti, '2.10 [Neue Berechtigungen beantragen') || str_contains($tocBlockMulti, '4.3 [Rezertifizierung')) {
            throw new RuntimeException("IRM-Abschnitte (2.10 / 4.3) wurden im TOC bei deaktiviertem IRM-Modul nicht entfernt.");
        }
        $this->assertions += 2;

        if (str_contains($tocBlockMulti, 'Problem Management & Ursachenanalyse') || str_contains($tocBlockMulti, '6.1 [Übersicht')) {
            throw new RuntimeException("Kapitel 6 (Problem Management) wurde im TOC bei deaktiviertem Modul nicht entfernt.");
        }
        $this->assertions += 2;

        unset($_ENV['MODULE_IRM_ENABLED'], $_ENV['MODULE_PROBLEM_MANAGEMENT_ENABLED']);
        \App\Services\ModuleManagementService::clearCache();
    }

    private function testDockerignoreIncludesInAppDocsDirectory(): void
    {
        $dockerignorePath = $this->rootDir . '/.dockerignore';
        if (!file_exists($dockerignorePath)) {
            throw new RuntimeException('.dockerignore wurde nicht gefunden.');
        }
        $lines = array_map('trim', file($dockerignorePath, FILE_IGNORE_NEW_LINES) ?: []);
        $activeRules = array_values(array_filter(
            $lines,
            static fn (string $line): bool => $line !== '' && !str_starts_with($line, '#')
        ));

        if (in_array('docs/', $activeRules, true) || in_array('docs', $activeRules, true)) {
            throw new RuntimeException('.dockerignore darf docs/ nicht ausschließen, da das In-App-Dokumentations-Center (/documentation/*) die Handbücher im Produktiv-Container (docker-compose.prod.yml) benötigt.');
        }
        $this->assertions++;

        if (in_array('CHANGELOG.md', $activeRules, true)) {
            throw new RuntimeException('.dockerignore darf CHANGELOG.md nicht ausschließen, da das In-App-Dokumentations-Center (/documentation?doc=CHANGELOG.md) die lokale Änderungshistorie benötigt.');
        }
        $this->assertions++;

        foreach (['website/', 'mkdocs.yml', 'mkdocs.en.yml', '.agents/', 'AGENTS.md', 'GEMINI.md'] as $expectedExcluded) {
            if (!in_array($expectedExcluded, $activeRules, true)) {
                throw new RuntimeException(".dockerignore muss '{$expectedExcluded}' weiterhin ausschließen.");
            }
            $this->assertions++;
        }
    }
}

