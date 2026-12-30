<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\DocumentationController;
use App\Core\Autoloader;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\MarkdownHelper;
use App\DTOs\Documentation\ResolvedDocumentationFileDto;
use App\Services\DocumentationLocaleService;
use App\Services\DocumentationVisibilityService;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

/**
 * Unit-Tests für mehrsprachige In-App-Dokumentationsauflösung (`docs/{locale}/`),
 * Fallback-Kette, Path-Traversal-Abwehr, Rollen-Whitelist und Link-Erhalt (F-075).
 */
final class DocumentationLocaleTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        LocaleRegistry::setBaseDir($this->rootDir . '/lang');
        LocaleContext::reset();

        $this->testCanonicalPathNormalizationAndPathTraversalDefense();
        $this->testRootDocumentAllowlistAndChangelogResolution();
        $this->testMultiStepFallbackChainWithTempDocsAndCommunityLocale();
        $this->testMarkdownHelperLocaleAwareAlertsAndNestedLinks();
        $this->testWhitelistCannotBeBypassedWithLocalePrefix();
        $this->testRealEnglishDocsResolutionAndFallbackBanner();
        $this->testSidebarTitleFormattingAcrossLanguagesAndCategories();

        LocaleRegistry::setBaseDir($this->rootDir . '/lang');
        LocaleContext::reset();

        echo "[OK] DocumentationLocaleTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testCanonicalPathNormalizationAndPathTraversalDefense(): void
    {
        $service = new DocumentationLocaleService($this->rootDir . '/docs');

        $this->assertSame('USER_MANUAL.md', $service->normalizeCanonicalPath('USER_MANUAL.md'), 'Einfacher Pfad');
        $this->assertSame('USER_MANUAL.md', $service->normalizeCanonicalPath('docs/USER_MANUAL.md'), 'docs/-Präfix wird entfernt');
        $this->assertSame('USER_MANUAL.md', $service->normalizeCanonicalPath('en/USER_MANUAL.md'), 'Locale-Präfix en/ wird kanonisiert');
        $this->assertSame(
            'modules/user/01_ticketing.md',
            $service->normalizeCanonicalPath('/docs/en/modules/user/01_ticketing.md'),
            'Kombinierter Präfix /docs/en/ wird kanonisiert'
        );

        // Path Traversal, Null-Bytes & Nicht-Markdown strikt ablehnen (Fail-Closed)
        $maliciousInputs = [
            '../.env',
            '../../config.php',
            'en/../../.env',
            "USER_MANUAL.md\0.php",
            'modules/user/../../.env',
            'app/Config/routes.php',
            '',
            '   ',
            '../README.md',
        ];
        foreach ($maliciousInputs as $bad) {
            $this->assertSame(null, $service->normalizeCanonicalPath($bad), "Schadpfad abgelehnt: " . var_export($bad, true));
            $this->assertSame(null, $service->resolveFile($bad, 'en'), "resolveFile lehnt Schadpfad ab: " . var_export($bad, true));
        }

        // Ungültiger Sprachcode (Path-Traversal über Locale-Parameter) fällt sicher auf de zurück
        $resolvedBadLocale = $service->resolveFile('USER_MANUAL.md', '../../etc');
        $this->assertTrue($resolvedBadLocale !== null, 'Ungültiger Locale-Code fällt sicher zurück');
        $this->assertSame('de', $resolvedBadLocale->resolvedLocale, 'Ungültiger Locale-Code löst auf de auf');
        $this->assertTrue(
            str_starts_with($resolvedBadLocale->absoluteFilePath, realpath($this->rootDir . '/docs') . DIRECTORY_SEPARATOR),
            'Aufgelöster Pfad bleibt strikt innerhalb von /docs'
        );
    }

    private function testRootDocumentAllowlistAndChangelogResolution(): void
    {
        $service = new DocumentationLocaleService($this->rootDir . '/docs');

        $this->assertTrue(DocumentationLocaleService::isRootDocument('CHANGELOG.md'), 'CHANGELOG.md ist in der Root-Allowlist');
        $this->assertTrue(!DocumentationLocaleService::isRootDocument('README.md'), 'README.md ist nicht in der Root-Allowlist');
        $this->assertTrue(!DocumentationLocaleService::isRootDocument('USER_MANUAL.md'), 'USER_MANUAL.md ist kein Root-Dokument');

        // Direkter Treffer in DE (kein Fallback)
        $deChangelog = $service->resolveFile('CHANGELOG.md', 'de');
        $this->assertTrue($deChangelog instanceof ResolvedDocumentationFileDto, 'CHANGELOG.md wird in DE aus Projekt-Root aufgelöst');
        $this->assertSame('CHANGELOG.md', $deChangelog->canonicalPath, 'Kanonischer Pfad für CHANGELOG.md');
        $this->assertSame(realpath($this->rootDir . '/CHANGELOG.md'), $deChangelog->absoluteFilePath, 'Absoluter Pfad zeigt auf Root-CHANGELOG.md');
        $this->assertSame('de', $deChangelog->resolvedLocale, 'DE-Anfrage löst auf de auf');
        $this->assertSame(false, $deChangelog->isFallback, 'DE-Anfrage an CHANGELOG.md hat isFallback=false');
        $this->assertSame(true, $deChangelog->isRootDocument, 'CHANGELOG.md setzt isRootDocument=true');
        $this->assertSame('CHANGELOG.md', $deChangelog->displayRelativePath(), 'Anzeigepfad für CHANGELOG.md ohne docs/-Präfix');

        // Fallback in EN (isFallback=true) + en/-Präfix wird kanonisiert
        $enChangelog = $service->resolveFile('en/CHANGELOG.md', 'en');
        $this->assertTrue($enChangelog instanceof ResolvedDocumentationFileDto, 'en/CHANGELOG.md löst in EN mit Fallback auf DE auf');
        $this->assertSame('CHANGELOG.md', $enChangelog->canonicalPath, 'en/CHANGELOG.md wird zu CHANGELOG.md kanonisiert');
        $this->assertSame('de', $enChangelog->resolvedLocale, 'EN-Anfrage fällt auf DE zurück');
        $this->assertSame(true, $enChangelog->isFallback, 'EN-Anfrage an CHANGELOG.md markiert isFallback=true');
        $this->assertSame('CHANGELOG.md', $enChangelog->displayRelativePath(), 'EN-Fallback-Anzeigepfad bleibt CHANGELOG.md');

        // Nicht freigegebene Root-Dateien & Path-Traversal auf CHANGELOG.md bleiben fail-closed gesperrt
        foreach (['README.md', '../CHANGELOG.md', 'en/../../CHANGELOG.md', 'CONTRIBUTING.md', 'SECURITY.md'] as $blocked) {
            $this->assertSame(null, $service->resolveFile($blocked, 'de'), "Nicht freigegebene Root-/Traversal-Datei abgelehnt: {$blocked}");
        }

        // Symlink-Ausbruch über temporäres CHANGELOG.md strikt ablehnen
        $tmpRoot = sys_get_temp_dir() . '/sa_doc_root_symlink_test_' . bin2hex(random_bytes(4));
        $tmpOutside = sys_get_temp_dir() . '/sa_doc_outside_' . bin2hex(random_bytes(4)) . '.md';
        mkdir($tmpRoot . '/docs', 0777, true);
        file_put_contents($tmpOutside, "# Outside\n");
        $symlinkCreated = @symlink($tmpOutside, $tmpRoot . '/CHANGELOG.md');
        try {
            if ($symlinkCreated) {
                $tmpService = new DocumentationLocaleService($tmpRoot . '/docs');
                $this->assertSame(null, $tmpService->resolveFile('CHANGELOG.md', 'de'), 'Symlink außerhalb des Projekt-Roots wird fail-closed abgelehnt');
            }
        } finally {
            @unlink($tmpRoot . '/CHANGELOG.md');
            @unlink($tmpOutside);
            $this->removeDir($tmpRoot);
        }
    }

    private function testMultiStepFallbackChainWithTempDocsAndCommunityLocale(): void
    {
        $tmpRoot = sys_get_temp_dir() . '/sa_doc_locale_test_' . bin2hex(random_bytes(4));
        $tmpLang = $tmpRoot . '/lang';
        $tmpDocs = $tmpRoot . '/docs';

        mkdir($tmpLang . '/de', 0777, true);
        mkdir($tmpLang . '/en', 0777, true);
        mkdir($tmpLang . '/fr', 0777, true);
        mkdir($tmpDocs . '/en/modules/user', 0777, true);
        mkdir($tmpDocs . '/fr/modules/user', 0777, true);
        mkdir($tmpDocs . '/modules/user', 0777, true);

        copy($this->rootDir . '/lang/de/manifest.php', $tmpLang . '/de/manifest.php');
        copy($this->rootDir . '/lang/en/manifest.php', $tmpLang . '/en/manifest.php');
        file_put_contents($tmpLang . '/fr/manifest.php', "<?php\ndeclare(strict_types=1);\nreturn [\n    'code' => 'fr',\n    'native_name' => 'Français',\n    'english_name' => 'French',\n    'direction' => 'ltr',\n    'intl_locale' => 'fr_FR',\n    'date_format' => 'd/m/Y',\n    'datetime_format' => 'd/m/Y H:i',\n    'datetime_seconds_format' => 'd/m/Y H:i:s',\n    'time_format' => 'H:i',\n    'fallback_chain' => ['en', 'de'],\n    'strict' => false,\n];\n");

        file_put_contents($tmpDocs . '/USER_MANUAL.md', "# ServiceAnker – Deutsches Handbuch\n");
        file_put_contents($tmpDocs . '/en/USER_MANUAL.md', "# ServiceAnker – English Manual\n");
        file_put_contents($tmpDocs . '/modules/user/01_ticketing.md', "# Ticketing DE\n");
        file_put_contents($tmpDocs . '/en/modules/user/01_ticketing.md', "# Ticketing EN\n");
        file_put_contents($tmpDocs . '/fr/modules/user/01_ticketing.md', "# Ticketing FR\n");
        file_put_contents($tmpDocs . '/roadmap.md', "# ServiceAnker – Roadmap DE\n");

        try {
            LocaleRegistry::setBaseDir($tmpLang);
            $service = new DocumentationLocaleService($tmpDocs);

            // 1. Direkter Treffer in fr (kein Fallback)
            $frDirect = $service->resolveFile('modules/user/01_ticketing.md', 'fr');
            $this->assertTrue($frDirect instanceof ResolvedDocumentationFileDto, 'FR Direkttreffer gefunden');
            $this->assertSame('fr', $frDirect->resolvedLocale, 'FR löst direkt auf fr auf');
            $this->assertSame(false, $frDirect->isFallback, 'FR Direkttreffer hat isFallback=false');
            $this->assertSame('docs/fr/modules/user/01_ticketing.md', $frDirect->displayRelativePath(), 'FR Anzeigepfad');
            $this->assertSame('Ticketing FR', $service->extractTitle($frDirect->absoluteFilePath), 'FR Titel extrahiert');

            // 2. Fallback fr -> en (USER_MANUAL.md existiert nur in en und de)
            $frToEn = $service->resolveFile('USER_MANUAL.md', 'fr');
            $this->assertTrue($frToEn !== null, 'FR->EN Fallback gefunden');
            $this->assertSame('fr', $frToEn->requestedLocale, 'Angeforderte Locale ist fr');
            $this->assertSame('en', $frToEn->resolvedLocale, 'FR fällt auf en zurück');
            $this->assertSame(true, $frToEn->isFallback, 'FR->EN setzt isFallback=true');
            $this->assertSame('English Manual', $service->extractTitle($frToEn->absoluteFilePath), 'EN Titel extrahiert');

            // 3. Fallback fr -> en -> de (roadmap.md existiert nur in de)
            $frToDe = $service->resolveFile('roadmap.md', 'fr');
            $this->assertTrue($frToDe !== null, 'FR->DE Fallback gefunden');
            $this->assertSame('de', $frToDe->resolvedLocale, 'FR fällt für roadmap.md bis auf de zurück');
            $this->assertSame(true, $frToDe->isFallback, 'FR->DE setzt isFallback=true');
            $this->assertSame('docs/roadmap.md', $frToDe->displayRelativePath(), 'DE Basis-Anzeigepfad ohne Präfix');

            // 4. Direkter Treffer in de
            $deDirect = $service->resolveFile('USER_MANUAL.md', 'de');
            $this->assertTrue($deDirect !== null, 'DE Direkttreffer gefunden');
            $this->assertSame('de', $deDirect->resolvedLocale, 'DE löst auf de auf');
            $this->assertSame(false, $deDirect->isFallback, 'DE Direkttreffer hat isFallback=false');
        } finally {
            LocaleRegistry::setBaseDir($this->rootDir . '/lang');
            $this->removeDir($tmpRoot);
        }
    }

    private function testMarkdownHelperLocaleAwareAlertsAndNestedLinks(): void
    {
        // Lokalisierte GitHub-Alerts in DE vs. EN
        $alertMd = "> [!NOTE]\n> Test note body.\n\n> [!WARNING]\n> Watch out.";
        $deHtml = LocaleContext::runWithLocale('de', static fn(): string => MarkdownHelper::render($alertMd, '/documentation/user', 'USER_MANUAL.md'));
        $enHtml = LocaleContext::runWithLocale('en', static fn(): string => MarkdownHelper::render($alertMd, '/documentation/user', 'USER_MANUAL.md'));

        $this->assertTrue(str_contains($deHtml, '<strong>Hinweis:</strong>'), 'DE Markdown-Alert rendert Hinweis');
        $this->assertTrue(str_contains($deHtml, '<strong>Warnung:</strong>'), 'DE Markdown-Alert rendert Warnung');
        $this->assertTrue(str_contains($enHtml, '<strong>Note:</strong>'), 'EN Markdown-Alert rendert Note');
        $this->assertTrue(str_contains($enHtml, '<strong>Warning:</strong>'), 'EN Markdown-Alert rendert Warning');

        // Mehrstufige relative Links & Locale-Präfix-Kanonisierung
        $this->assertSame(
            '/documentation/user?doc=USER_MANUAL.md',
            MarkdownHelper::normalizeDocLink('../../USER_MANUAL.md', '/documentation/user', 'modules/user/01_ticketing.md'),
            '../../USER_MANUAL.md aus modules/user/ löst kanonisch auf'
        );
        $this->assertSame(
            '/documentation/admin?doc=modules/user/01_ticketing.md',
            MarkdownHelper::normalizeDocLink('../user/01_ticketing.md', '/documentation/admin', 'modules/admin/01_ticketing.md'),
            '../user/01_ticketing.md aus modules/admin/ löst kanonisch auf'
        );
        $this->assertSame(
            '/documentation/admin?doc=hardening.md#tls',
            MarkdownHelper::normalizeDocLink('docs/en/hardening.md#tls', '/documentation/admin', 'ADMIN_MANUAL.md'),
            'docs/en/-Präfix wird für ?doc= kanonisiert inkl. Anker'
        );
        $this->assertSame(
            '/documentation/admin?doc=CHANGELOG.md',
            MarkdownHelper::normalizeDocLink('../CHANGELOG.md', '/documentation/admin', 'TECHNICAL_DOCUMENTATION.md'),
            '../CHANGELOG.md aus docs/ löst kanonisch auf CHANGELOG.md auf'
        );
        $this->assertSame(
            '/documentation/user?doc=CHANGELOG.md',
            MarkdownHelper::normalizeDocLink('CHANGELOG.md', '/documentation/user', 'modules/user/00_base.md'),
            'Direktes CHANGELOG.md aus Unterordner bleibt kanonisches Root-Dokument'
        );
    }

    private function testWhitelistCannotBeBypassedWithLocalePrefix(): void
    {
        $visibility = new DocumentationVisibilityService();
        $requesterAllowed = $visibility->getAllowedDocsForRole('requester', false);
        $this->assertTrue(is_array($requesterAllowed), 'Requester erhält explizite Whitelist');

        $docLocale = new DocumentationLocaleService($this->rootDir . '/docs');
        $normalizedAdmin = $docLocale->normalizeCanonicalPath('en/ADMIN_MANUAL.md');
        $this->assertSame('ADMIN_MANUAL.md', $normalizedAdmin, 'en/ADMIN_MANUAL.md wird zu ADMIN_MANUAL.md kanonisiert');
        $this->assertTrue(
            !in_array($normalizedAdmin, $requesterAllowed, true),
            'Requester-Whitelist blockiert ADMIN_MANUAL.md auch mit en/-Präfix'
        );
    }

    private function testRealEnglishDocsResolutionAndFallbackBanner(): void
    {
        $service = new DocumentationLocaleService($this->rootDir . '/docs');
        $expected = DocumentationLocaleService::getExpectedTranslatedPaths();
        $this->assertSame(43, count($expected['all']), '43 erwartete übersetzte Dokumente in docs/en/ (40 Handbücher + 3 Technik-Docs)');

        // Historische Feature-Spezifikation fällt in EN sauber auf DE zurück (isFallback=true)
        $featureDoc = $service->resolveFile('features/074-internationalization-and-multilingual-support.md', 'en');
        $this->assertTrue($featureDoc !== null, 'Historische Feature-Spezifikation in EN auflösbar');
        $this->assertSame('de', $featureDoc->resolvedLocale, 'Feature-Spezifikation fällt auf de zurück');
        $this->assertSame(true, $featureDoc->isFallback, 'Feature-Spezifikation markiert isFallback=true');

        // Wenn docs/en/USER_MANUAL.md vorhanden ist, prüfe auch EN-Auflösung und EN-Modulfilterung
        if (is_file($this->rootDir . '/docs/en/USER_MANUAL.md')) {
            $enUserManual = $service->resolveFile('USER_MANUAL.md', 'en');
            $this->assertTrue($enUserManual !== null && $enUserManual->resolvedLocale === 'en' && !$enUserManual->isFallback, 'docs/en/USER_MANUAL.md löst direkt in EN auf');

            // Dynamische Modulfilterung auf englischem USER_MANUAL.md prüfen
            $rawEn = (string) file_get_contents($enUserManual->absoluteFilePath);
            $ref = new \ReflectionClass(DocumentationController::class);
            $method = $ref->getMethod('filterUserManualByEnabledModules');
            $method->setAccessible(true);
            $controller = $ref->newInstanceWithoutConstructor();

            $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'] = 'false';
            \App\Services\ModuleManagementService::clearCache();
            try {
                $filteredEn = (string) $method->invoke($controller, $rawEn);
                $this->assertTrue(!preg_match('/^## 5\. /m', $filteredEn), 'Englisches USER_MANUAL.md blendet Kapitel 5 bei deaktiviertem Change-Modul aus');
                $this->assertTrue(!preg_match('/^### 4\.2 /m', $filteredEn), 'Englisches USER_MANUAL.md blendet Abschnitt 4.2 bei deaktiviertem Change-Modul aus');
            } finally {
                unset($_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED']);
                \App\Services\ModuleManagementService::clearCache();
            }
        }
    }

    private function testSidebarTitleFormattingAcrossLanguagesAndCategories(): void
    {
        $service = new DocumentationLocaleService($this->rootDir . '/docs');

        $deUserMod = $service->formatSidebarEntryTitle(
            'Modul-Handbuch (Benutzer): 01. Incident- & Request-Management (Ticketing)',
            'module_user_manuals'
        );
        $this->assertSame('Incident- & Request-Management (Ticketing)', $deUserMod['title'], 'DE Modul-Handbuch (Benutzer) ohne Präfix & Nummer');
        $this->assertSame(null, $deUserMod['badge'], 'Modul-Handbuch trägt kein Badge');

        $deAdminMod = $service->formatSidebarEntryTitle(
            'Modul-Handbuch (Administration): 15. Self-Service-Aufträge & Anträge (`/orders`)',
            'module_admin_manuals'
        );
        $this->assertSame('Self-Service-Aufträge & Anträge (/orders)', $deAdminMod['title'], 'DE Modul-Handbuch (Admin) bereinigt Backticks, Präfix & Nummer');

        $enUserModA = $service->formatSidebarEntryTitle(
            'Module Manual (User): 00. Application Base & Core Features',
            'module_user_manuals'
        );
        $this->assertSame('Application Base & Core Features', $enUserModA['title'], 'EN Module Manual (User) ohne Präfix & Nummer');

        $enUserModB = $service->formatSidebarEntryTitle(
            'User Module Manual: 08. Artificial Intelligence & LLM Assistance',
            'module_user_manuals'
        );
        $this->assertSame('Artificial Intelligence & LLM Assistance', $enUserModB['title'], 'EN User Module Manual ohne Präfix & Nummer');

        $enAdminMod = $service->formatSidebarEntryTitle(
            'Module Manual (Administration): 15. Self-Service Orders & Requests (`/orders`)',
            'module_admin_manuals'
        );
        $this->assertSame('Self-Service Orders & Requests (/orders)', $enAdminMod['title'], 'EN Module Manual (Administration) bereinigt');

        $featureBracket = $service->formatSidebarEntryTitle(
            '[F-001] Vorlagen für Service- und Incident-Tickets über die Web-GUI erstellen und verwalten',
            'features'
        );
        $this->assertSame('F-001', $featureBracket['badge'], 'Standard-Feature-ID wird als Badge extrahiert');
        $this->assertSame('Vorlagen für Service- und Incident-Tickets über die Web-GUI erstellen und verwalten', $featureBracket['title'], 'Standard-Feature-Titel ohne ID-Präfix');

        $featureAlt = $service->formatSidebarEntryTitle(
            'Feature-Spezifikation: F-056 – Flexibler Blueprint-Workflow, Triage-Konfiguration & Erweiterte Bedingungs-Engine',
            'features'
        );
        $this->assertSame('F-056', $featureAlt['badge'], 'Abweichendes Feature-Spezifikation-Präfix extrahiert ID');
        $this->assertSame('Flexibler Blueprint-Workflow, Triage-Konfiguration & Erweiterte Bedingungs-Engine', $featureAlt['title'], 'Abweichendes Feature-Spezifikation-Präfix bereinigt Titel');

        $masterDoc = $service->formatSidebarEntryTitle(
            'Benutzer-Handbuch (Gesamtreferenz & Modul-Übersicht)',
            'master'
        );
        $this->assertSame('Benutzer-Handbuch (Gesamtreferenz & Modul-Übersicht)', $masterDoc['title'], 'Master-Dokumenttitel bleibt unverändert');
        $this->assertSame(null, $masterDoc['badge'], 'Master-Dokument hat kein Badge');
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                'Assertion fehlgeschlagen: %s (Erwartet: %s, Erhalten: %s)',
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new DocumentationLocaleTest())->runAll();
}
