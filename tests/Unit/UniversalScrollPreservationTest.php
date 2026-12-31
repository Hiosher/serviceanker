<?php
declare(strict_types=1);

namespace Tests\Unit;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Unit- & Regressions-Tests für F-130:
 * Flächendeckende automatische Scroll-Wiederherstellung für Haupt-Sidebar,
 * Dokumentations-Explorer, fachliche Scroll-Container, History/Reload,
 * serverseitige Modals, cache-sichere ES6-Modul-Imports sowie CI-Regressionsschutz.
 */
final class UniversalScrollPreservationTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testAppEntryInitializesScrollAndSidebarSynchronouslyBeforeI18n();
        $this->testMainSidebarImplementsZeroJumpModeAwareScrollPersistence();
        $this->testDocExplorerSidebarImplementsZeroJumpFilterSafeScrollPersistence();
        $this->testScrollPreservationCoversAllPageRegionsHistoryAndTransientDialogs();
        $this->testDynamicModulesReapplyPreservedScrollAndModalClosePreservesScroll();
        $this->testAllJsLocationReloadCallsPreserveScroll();
        $this->testSidebarAndDocExplorerTemplatesExposeExpectedScrollHooks();
        $this->testStaticJsCacheRevalidationHeadersPreventStaleEsModuleImports();
        $this->testGuiGuidelinesAndCiGuardEnforceUniversalScrollRule();

        echo "[OK] UniversalScrollPreservationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException('Assertion fehlgeschlagen: ' . $message);
        }
    }

    private function readProjectFile(string $relativePath): string
    {
        $fullPath = $this->rootDir . '/' . $relativePath;
        $this->assertTrue(is_file($fullPath), "Datei fehlt: {$relativePath}");
        return (string) file_get_contents($fullPath);
    }

    private function testAppEntryInitializesScrollAndSidebarSynchronouslyBeforeI18n(): void
    {
        $appJs = $this->readProjectFile('public/assets/js/app.js');

        // Cache-sicher: app.js importiert von älteren Modulen nur bestehende Exports (`initSidebar`)
        // und bezieht alle neuen F-130-Exports aus dem eigenständigen Modul `scroll_restoration.js`.
        $this->assertTrue(
            str_contains($appJs, "import { initSidebar } from './modules/sidebar.js';"),
            'app.js importiert ausschließlich den bestehenden Export initSidebar aus sidebar.js (Cache-Sicherheit)'
        );
        $this->assertTrue(
            str_contains($appJs, "import { initScrollPreservation, preserveScroll, reapplyPreservedScroll, restoreSidebarStateEarly } from './modules/scroll_restoration.js';"),
            'app.js importiert die Scroll- und Sidebar-Frühinitialisierung aus scroll_restoration.js'
        );
        $this->assertTrue(
            str_contains($appJs, 'reapplyPreservedScroll,'),
            'window.ServiceAnker stellt reapplyPreservedScroll bereit'
        );

        $posScroll = strpos($appJs, 'initScrollPreservation();');
        $posSidebarEarly = strpos($appJs, 'restoreSidebarStateEarly();');
        $posI18n = strpos($appJs, 'await initI18n();');
        $posSidebarInit = strpos($appJs, 'initSidebar();');

        $this->assertTrue(
            $posScroll !== false && $posI18n !== false && $posScroll < $posI18n,
            'initScrollPreservation() läuft synchron vor await initI18n()'
        );
        $this->assertTrue(
            $posSidebarEarly !== false && $posI18n !== false && $posSidebarEarly < $posI18n,
            'restoreSidebarStateEarly() läuft synchron vor await initI18n()'
        );
        $this->assertTrue(
            $posSidebarInit !== false && $posSidebarInit > $posI18n,
            'initSidebar() (inkl. i18n-Tooltips) läuft nach await initI18n()'
        );
    }

    private function testMainSidebarImplementsZeroJumpModeAwareScrollPersistence(): void
    {
        $scrollJs = $this->readProjectFile('public/assets/js/modules/scroll_restoration.js');
        $sidebarJs = $this->readProjectFile('public/assets/js/modules/sidebar.js');

        $this->assertTrue(
            str_contains($scrollJs, "const MAIN_SIDEBAR_SCROLL_KEY = 'serviceanker:sidebar-scroll:v1';"),
            'scroll_restoration.js nutzt dedizierten sessionStorage-Schlüssel für die Haupt-Sidebar'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'export function saveSidebarScrollPosition('),
            'scroll_restoration.js exportiert saveSidebarScrollPosition()'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'export function restoreSidebarScrollPosition('),
            'scroll_restoration.js exportiert restoreSidebarScrollPosition()'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'export function restoreSidebarStateEarly('),
            'scroll_restoration.js exportiert restoreSidebarStateEarly()'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'expanded: null, collapsed: null, lastActiveHref:'),
            'Haupt-Sidebar trennt Scroll-Positionen zwischen ausgeklappter Navigation und Icon-Rail'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'isMainSidebarScrollableVisible(layout)'),
            'Geschlossener mobiler Sidebar-Drawer überschreibt gespeicherten Scroll-Stand nicht'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'ensureElementVisibleInScrollContainer(sidebarNav, activeTarget'),
            'Aktiver Menüpunkt wird bei Sprüngen von außen ins Sichtfeld gerückt'
        );
        $this->assertTrue(
            str_contains($scrollJs, "window.addEventListener('pagehide'"),
            'scroll_restoration.js sichert Scroll-Position bei pagehide'
        );
        $this->assertTrue(
            str_contains($sidebarJs, "from './scroll_restoration.js';"),
            'sidebar.js bindet die Scroll-Helfer aus scroll_restoration.js ein'
        );
        $this->assertTrue(
            str_contains($sidebarJs, "flyout.addEventListener('click'"),
            'Icon-Rail-Flyout-Klicks sichern Scroll-Position vor Navigation'
        );

        // Reihenfolge in restoreSidebarStateEarly: <details>-Gruppen VOR scrollTop-Wiederherstellung
        $earlyStart = strpos($scrollJs, 'export function restoreSidebarStateEarly()');
        $this->assertTrue($earlyStart !== false, 'restoreSidebarStateEarly gefunden');
        $earlyBody = substr($scrollJs, (int) $earlyStart, 3500);
        $posGroups = strpos($earlyBody, "sidebar.querySelectorAll('.nav-group')");
        $posRestoreScroll = strpos($earlyBody, 'restoreSidebarScrollPosition();');
        $this->assertTrue(
            $posGroups !== false && $posRestoreScroll !== false && $posGroups < $posRestoreScroll,
            'Navigationsgruppen werden vor scrollTop wiederhergestellt, damit scrollHeight stimmt'
        );
    }

    private function testDocExplorerSidebarImplementsZeroJumpFilterSafeScrollPersistence(): void
    {
        $scrollJs = $this->readProjectFile('public/assets/js/modules/scroll_restoration.js');
        $adminSettingsJs = $this->readProjectFile('public/assets/js/modules/admin_settings.js');

        $this->assertTrue(
            str_contains($scrollJs, "const DOC_SIDEBAR_SCROLL_PREFIX = 'serviceanker:doc-sidebar-scroll:v1';"),
            'scroll_restoration.js definiert Scope-/Modus-Schlüssel für den Dokumentations-Explorer'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'export function saveDocExplorerScroll('),
            'scroll_restoration.js exportiert saveDocExplorerScroll()'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'export function restoreDocExplorerScroll('),
            'scroll_restoration.js exportiert restoreDocExplorerScroll()'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'export function restoreDocExplorerSidebarEarly('),
            'scroll_restoration.js exportiert restoreDocExplorerSidebarEarly()'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'isDocSidebarCurrentlyCollapsed(sidebar) || isDocExplorerFiltering()'),
            'Eingeklappter Zustand und aktive Live-Suche überschreiben die Dokumentations-Scrollposition nicht'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'restoreDocExplorerSidebarEarly();'),
            'initScrollPreservation() ruft restoreDocExplorerSidebarEarly() synchron beim Laden auf'
        );

        // Reihenfolge in restoreDocExplorerSidebarEarly: Kategorien VOR Scroll-Wiederherstellung
        $docEarlyStart = strpos($scrollJs, 'export function restoreDocExplorerSidebarEarly()');
        $this->assertTrue($docEarlyStart !== false, 'restoreDocExplorerSidebarEarly gefunden');
        $docEarlyBody = substr($scrollJs, (int) $docEarlyStart, 3500);
        $posCats = strpos($docEarlyBody, "catalogList.querySelectorAll('.doc-category-group')");
        $posDocRestore = strpos($docEarlyBody, 'restoreDocExplorerScroll();');
        $this->assertTrue(
            $posCats !== false && $posDocRestore !== false && $posCats < $posDocRestore,
            'Dokumentations-Kategorien werden vor scrollTop wiederhergestellt, damit scrollHeight stimmt'
        );

        // admin_settings.js delegiert cache-sicher an scroll_restoration.js
        $this->assertTrue(
            str_contains($adminSettingsJs, "import { restoreDocExplorerScroll, saveDocExplorerScroll } from './scroll_restoration.js';"),
            'admin_settings.js importiert restoreDocExplorerScroll und saveDocExplorerScroll aus scroll_restoration.js'
        );
        $this->assertTrue(
            str_contains($adminSettingsJs, 'saveDocExplorerScroll();'),
            'admin_settings.js sichert Scroll-Position vor Collapse & nach Kategorie-Toggle'
        );
        $this->assertTrue(
            str_contains($adminSettingsJs, 'restoreDocExplorerScroll('),
            'admin_settings.js nutzt restoreDocExplorerScroll() statt bedingungslosem Neu-Zentrieren'
        );
    }

    private function testScrollPreservationCoversAllPageRegionsHistoryAndTransientDialogs(): void
    {
        $scrollJs = $this->readProjectFile('public/assets/js/modules/scroll_restoration.js');
        $facadeJs = $this->readProjectFile('public/assets/js/modules/scroll_preservation.js');

        $this->assertTrue(
            str_contains($facadeJs, "from './scroll_restoration.js';"),
            'scroll_preservation.js fungiert als rückwärtskompatible Re-Export-Fassade für scroll_restoration.js'
        );

        foreach ([
            'ticket-detail-sidebar',
            'doc-viewer-scroll',
            'proc-dossier-body',
            'bp-outline-body',
            'cmdb-snapshot-list',
            'import-preview-scroll',
            'adm-set-techdoc-viewer',
            'syslog-viewport',
            '[data-scroll-container]',
            '[data-scroll-persist]',
            'data-scroll-ignore',
        ] as $selectorToken) {
            $this->assertTrue(
                str_contains($scrollJs, $selectorToken),
                "scroll_restoration.js deckt Scroll-Bereich/Attribut '{$selectorToken}' ab"
            );
        }

        $this->assertTrue(
            str_contains($scrollJs, 'export function ensureElementVisibleInScrollContainer('),
            'ensureElementVisibleInScrollContainer() exportiert'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'export function reapplyPreservedScroll('),
            'reapplyPreservedScroll() für dynamisch nachgeladene Container exportiert'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'export function resetPreservedScroll('),
            'resetPreservedScroll() für data-scroll-reset Opt-out exportiert'
        );
        $this->assertTrue(
            str_contains($scrollJs, "const HISTORY_STORAGE_KEY = 'serviceanker:scroll-history:v1';"),
            'History-/Reload-Scroll-Speicher (LRU) vorhanden'
        );
        $this->assertTrue(
            str_contains($scrollJs, "navType === 'reload' || navType === 'back_forward'"),
            'Browser-Reload (F5) und Zurück/Vor (back_forward) werden unterstützt'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'userScrolledContainers'),
            'Manuelles Scrollen des Nutzers wird niemals durch verzögertes reapplyPreservedScroll überschrieben'
        );
        $this->assertTrue(
            str_contains($scrollJs, 'parsed.search !== window.location.search'),
            'Transiente Same-Page-Dialog-Links (?edit=/?modal=) sichern Scroll-Position automatisch'
        );
    }

    private function testDynamicModulesReapplyPreservedScrollAndModalClosePreservesScroll(): void
    {
        $formsJs = $this->readProjectFile('public/assets/js/modules/forms.js');
        $posCloseUrl = strpos($formsJs, 'window.location.assign(safeCloseUrl);');
        $this->assertTrue($posCloseUrl !== false, 'forms.js enthält data-modal-close-url Navigation');
        $closeContext = substr($formsJs, max(0, (int) $posCloseUrl - 220), 260);
        $this->assertTrue(
            str_contains($closeContext, 'preserveScroll()'),
            'forms.js sichert Scroll-Position vor data-modal-close-url Navigation'
        );

        foreach ([
            'public/assets/js/modules/tickets.js' => 'reapplyPreservedScroll?.(sidebar)',
            'public/assets/js/modules/procurement.js' => 'reapplyPreservedScroll?.(sidebarBody)',
            'public/assets/js/modules/procurement_blueprint_designer.js' => 'reapplyPreservedScroll?.()',
            'public/assets/js/modules/table_viewport.js' => 'reapplyPreservedScroll?.()',
        ] as $relPath => $expectedCall) {
            $content = $this->readProjectFile($relPath);
            $this->assertTrue(
                str_contains($content, $expectedCall),
                "{$relPath} zieht Scroll-Position nach asynchronem Layout-Aufbau via {$expectedCall} nach"
            );
        }
    }

    private function testAllJsLocationReloadCallsPreserveScroll(): void
    {
        $iter = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->rootDir . '/public/assets/js', FilesystemIterator::SKIP_DOTS)
        );
        $checkedReloads = 0;

        foreach ($iter as $file) {
            if (!$file instanceof SplFileInfo || $file->getExtension() !== 'js') {
                continue;
            }
            $relJs = str_replace('\\', '/', substr($file->getPathname(), strlen($this->rootDir) + 1));
            $lines = explode("\n", (string) file_get_contents($file->getPathname()));
            foreach ($lines as $idx => $lineText) {
                $trimmed = ltrim($lineText);
                if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*')) {
                    continue;
                }
                if (preg_match('/\b(?:window\.)?location\.reload\s*\(/', $trimmed)) {
                    $checkedReloads++;
                    $window = implode("\n", array_slice($lines, max(0, $idx - 6), min(7, $idx + 1)));
                    $this->assertTrue(
                        str_contains($window, 'preserveScroll') || str_contains($window, 'data-scroll-reset'),
                        "{$relJs}:" . ($idx + 1) . ' ruft location.reload() ohne vorheriges preserveScroll() auf'
                    );
                }
            }
        }

        $this->assertTrue($checkedReloads >= 11, 'Alle JS-Reload-Stellen im gesamten Projekt wurden geprüft');
    }

    private function testSidebarAndDocExplorerTemplatesExposeExpectedScrollHooks(): void
    {
        $sidebarView = $this->readProjectFile('views/partials/sidebar.php');
        $docSidebarView = $this->readProjectFile('views/partials/doc_explorer_sidebar.php');

        $this->assertTrue(str_contains($sidebarView, 'class="sidebar-nav"'), 'sidebar.php rendert .sidebar-nav');
        $this->assertTrue(str_contains($sidebarView, 'class="nav-group"'), 'sidebar.php rendert .nav-group');
        $this->assertTrue(str_contains($docSidebarView, 'data-doc-sidebar'), 'doc_explorer_sidebar.php rendert data-doc-sidebar');
        $this->assertTrue(str_contains($docSidebarView, 'id="doc-catalog-list"'), 'doc_explorer_sidebar.php rendert #doc-catalog-list');
        $this->assertTrue(str_contains($docSidebarView, 'data-storage-scope='), 'doc_explorer_sidebar.php liefert Scope-Attribut');
        $this->assertTrue(str_contains($docSidebarView, 'data-catalog-mode='), 'doc_explorer_sidebar.php liefert Catalog-Mode-Attribut');
    }

    private function testStaticJsCacheRevalidationHeadersPreventStaleEsModuleImports(): void
    {
        foreach (['public/.htaccess', 'docker/apache-security.conf'] as $apacheRel) {
            $cfg = $this->readProjectFile($apacheRel);
            $this->assertTrue(
                str_contains($cfg, 'Header setifempty Cache-Control "no-cache"'),
                "{$apacheRel} erzwingt Revalidierung (Cache-Control: no-cache) für statische ES6-Module/CSS"
            );
        }

        $webConfig = $this->readProjectFile('public/web.config');
        $this->assertTrue(
            str_contains($webConfig, '<location path="assets/js">') && str_contains($webConfig, 'value="no-cache"'),
            'public/web.config setzt Cache-Control: no-cache für statische ES6-Module unter assets/js'
        );
    }

    private function testGuiGuidelinesAndCiGuardEnforceUniversalScrollRule(): void
    {
        $guiGuidelines = $this->readProjectFile('docs/gui_guidelines.md');
        $verifyDocs = $this->readProjectFile('bin/verify_docs.php');

        $this->assertTrue(str_contains($guiGuidelines, 'data-scroll-container'), 'gui_guidelines.md dokumentiert data-scroll-container');
        $this->assertTrue(str_contains($guiGuidelines, 'data-scroll-persist'), 'gui_guidelines.md dokumentiert data-scroll-persist');
        $this->assertTrue(str_contains($guiGuidelines, 'reapplyPreservedScroll'), 'gui_guidelines.md dokumentiert reapplyPreservedScroll');
        $this->assertTrue(str_contains($guiGuidelines, 'F-130'), 'gui_guidelines.md referenziert F-130');

        $this->assertTrue(
            str_contains($verifyDocs, 'restoreSidebarStateEarly();'),
            'bin/verify_docs.php prüft synchrone Zero-Jump-Startreihenfolge in app.js'
        );
        $this->assertTrue(
            str_contains($verifyDocs, 'location.reload() ohne vorheriges preserveScroll()'),
            'bin/verify_docs.php prüft alle JS-Reloads auf preserveScroll()'
        );
    }
}
