<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

use App\Core\IconHelper;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\Request;
use App\Core\Translator;
use App\DTOs\PaginationDto;
use RuntimeException;

/**
 * Unit- & Integrations-Testsuite für Feature F-121:
 * Tabellen-Vollbildmodus (App-interner Fokusmodus mit dynamischem Auto,
 * AJAX-Blättern, ein-/ausklappbarer Filterleiste & Tab-lokaler Persistenz).
 */
final class TableFullscreenModeTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testPaginationDtoFullscreenFlagAndKeyGeneration();
        $this->testIconHelperFullscreenIcons();
        $this->testPartialRenderingFullscreenToggleAndOptOut();
        $this->testControllersAndViewsWiredForAllDataTablesAndKbOptOut();
        $this->testCssOverlayLayeringAndTokenCompliance();
        $this->testFrontendJsFullscreenInvariantsAndSecurity();
        $this->testI18nParityDeAndEn();

        echo "✅ [OK] TableFullscreenModeTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testPaginationDtoFullscreenFlagAndKeyGeneration(): void
    {
        // Standard: fullscreenEnabled=true
        $dtoViewport = PaginationDto::create(
            requestedPage:   1,
            perPage:         25,
            totalItems:      120,
            basePath:        '/tickets',
            autoModeEnabled: true,
            isAutoActive:    true,
            viewportKey:     'tickets',
        );
        $this->assertTrue($dtoViewport->fullscreenEnabled, 'fullscreenEnabled ist standardmäßig aktiv');
        $this->assertSame('tickets', $dtoViewport->fullscreenKey(), 'fullscreenKey bevorzugt viewportKey');

        // Fragment-Priorität für Mehr-Tabellen-Berichte & SBOM
        $dtoFragment = PaginationDto::create(
            requestedPage: 1,
            perPage:       10,
            totalItems:    45,
            basePath:      '/vulnerabilities/reports',
            pageParam:     'top_page',
            perPageParam:  'top_per_page',
            fragment:      'report-top-cves',
        );
        $this->assertTrue($dtoFragment->fullscreenEnabled, 'Berichtstabellen haben fullscreenEnabled=true');
        $this->assertSame('report-top-cves', $dtoFragment->fullscreenKey(), 'fullscreenKey nutzt Fragment als eindeutige Kennung');

        // BasePath-Fallback für /admin/mail & /admin/csat
        $dtoMail = PaginationDto::create(1, 25, 80, '/admin/mail');
        $this->assertSame('admin_mail', $dtoMail->fullscreenKey(), 'fullscreenKey normalisiert /admin/mail zu admin_mail');

        $dtoCsat = PaginationDto::create(1, 25, 30, '/admin/csat');
        $this->assertSame('admin_csat', $dtoCsat->fullscreenKey(), 'fullscreenKey normalisiert /admin/csat zu admin_csat');

        // BasePath + abweichender pageParam (falls kein Fragment gesetzt)
        $dtoCustomParam = PaginationDto::create(
            requestedPage: 1,
            perPage:       25,
            totalItems:    50,
            basePath:      '/cmdb/42',
            pageParam:     'sbom_page',
            perPageParam:  'sbom_per_page',
        );
        $this->assertSame('cmdb_42_sbom_page', $dtoCustomParam->fullscreenKey(), 'fullscreenKey ergänzt abweichenden pageParam');

        // Opt-out über fromRequest / create / paginateArray (z. B. /kb Karten-Grid)
        $origGet = $_GET;
        $origPost = $_POST;
        try {
            $_GET = ['page' => '1'];
            $_POST = [];
            $dtoKb = PaginationDto::fromRequest(
                request:           new Request(),
                totalItems:        40,
                basePath:          '/kb',
                fullscreenEnabled: false,
            );
            $this->assertFalse($dtoKb->fullscreenEnabled, 'fromRequest übernimmt fullscreenEnabled=false');

            $paged = PaginationDto::paginateArray(
                allItems:          range(1, 30),
                request:           new Request(),
                basePath:          '/kb',
                fullscreenEnabled: false,
            );
            $this->assertFalse($paged['pagination']->fullscreenEnabled, 'paginateArray übernimmt fullscreenEnabled=false');
        } finally {
            $_GET = $origGet;
            $_POST = $origPost;
        }

        // Härtung: gefährliche / überlange Fragmente & Pfade werden strikt sanitiziert
        $dtoMalicious = PaginationDto::create(
            requestedPage: 1,
            perPage:       25,
            totalItems:    10,
            basePath:      '/../../<script>alert(1)</script>',
            fragment:      'bad"><svg/onload=1>',
        );
        $key = $dtoMalicious->fullscreenKey();
        $this->assertTrue(preg_match('/^[a-z0-9_-]{1,64}$/', $key) === 1, 'Sanitizierter fullscreenKey entspricht strikter Allowlist');
        $this->assertFalse(str_contains($key, '<') || str_contains($key, '"'), 'fullscreenKey enthält keine XSS-Zeichen');
    }

    private function testIconHelperFullscreenIcons(): void
    {
        $enterSvg = IconHelper::render('maximize-2', ['class' => 'table-fs-icon-enter']);
        $exitSvg  = IconHelper::render('minimize-2', ['class' => 'table-fs-icon-exit']);

        $this->assertTrue(str_contains($enterSvg, '<svg') && str_contains($enterSvg, 'table-fs-icon-enter'), 'Icon maximize-2 rendert gültiges SVG mit Zusatzklasse');
        $this->assertTrue(str_contains($enterSvg, 'points="15 3 21 3 21 9"'), 'Icon maximize-2 enthält Expand-Pfeile');
        $this->assertTrue(str_contains($exitSvg, '<svg') && str_contains($exitSvg, 'table-fs-icon-exit'), 'Icon minimize-2 rendert gültiges SVG mit Zusatzklasse');
        $this->assertTrue(str_contains($exitSvg, 'points="4 14 10 14 10 20"'), 'Icon minimize-2 enthält Collapse-Pfeile');
    }

    private function testPartialRenderingFullscreenToggleAndOptOut(): void
    {
        $prevLocale = LocaleContext::current();
        try {
            $dtoDataTable = PaginationDto::create(
                requestedPage:   1,
                perPage:         25,
                totalItems:      120,
                basePath:        '/cmdb',
                autoModeEnabled: true,
                isAutoActive:    true,
                viewportKey:     'cmdb',
            );

            LocaleContext::set('de');
            $htmlDe = $this->renderPaginationPartial($dtoDataTable, 25);
            $this->assertTrue(str_contains($htmlDe, 'data-table-pagination-bar="true"'), 'Partial setzt data-table-pagination-bar');
            $this->assertTrue(str_contains($htmlDe, 'data-fs-key="cmdb"'), 'Partial setzt data-fs-key="cmdb"');
            $this->assertTrue(str_contains($htmlDe, 'data-fs-total="120"'), 'Partial setzt data-fs-total="120"');
            $this->assertTrue(str_contains($htmlDe, 'data-fs-per-page-param="per_page"'), 'Partial setzt data-fs-per-page-param');
            $this->assertTrue(str_contains($htmlDe, 'data-table-fullscreen-toggle="true"'), 'Partial rendert Vollbild-Toggle-Button');
            $this->assertTrue(str_contains($htmlDe, 'aria-pressed="false"'), 'Vollbild-Toggle startet mit aria-pressed="false"');
            $this->assertTrue(str_contains($htmlDe, 'table-fs-icon-enter') && str_contains($htmlDe, 'table-fs-icon-exit'), 'Toggle enthält beide SVG-Icon-Varianten');
            $this->assertTrue(str_contains($htmlDe, '>Vollbild<'), 'DE-Vollbild-Button trägt Label „Vollbild“');

            LocaleContext::set('en');
            $htmlEn = $this->renderPaginationPartial($dtoDataTable, 25);
            $this->assertTrue(str_contains($htmlEn, '>Fullscreen<'), 'EN-Vollbild-Button trägt Label "Fullscreen"');

            // Opt-out (z. B. /kb Karten-Grid) unterdrückt den Vollbild-Button vollständig
            $dtoNoFullscreen = PaginationDto::create(
                requestedPage:     1,
                perPage:           25,
                totalItems:        60,
                basePath:          '/kb',
                fullscreenEnabled: false,
            );
            $htmlKb = $this->renderPaginationPartial($dtoNoFullscreen, 25);
            $this->assertFalse(str_contains($htmlKb, 'data-table-fullscreen-toggle'), 'Opt-out rendert keinen Vollbild-Toggle');
            $this->assertFalse(str_contains($htmlKb, 'data-fs-key='), 'Opt-out setzt kein data-fs-key');

            // 0-Einträge-Rückwärtskompatibilität (F-101) bleibt unverändert
            $dtoEmpty = PaginationDto::create(1, 25, 0, '/cmdb');
            $this->assertSame('', trim($this->renderPaginationPartial($dtoEmpty, 0)), 'Partial bleibt bei 0 Einträgen leer');
        } finally {
            LocaleContext::set($prevLocale);
        }
    }

    private function testControllersAndViewsWiredForAllDataTablesAndKbOptOut(): void
    {
        // /kb deaktiviert Vollbild explizit im Controller und markiert die View nicht als Tabelle
        $kbCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/KnowledgeBaseController.php');
        $this->assertSame(
            2,
            substr_count($kbCtrl, 'fullscreenEnabled: false'),
            'KnowledgeBaseController setzt fullscreenEnabled: false für beide Paginierungszweige'
        );
        $kbView = (string) file_get_contents($this->rootDir . '/views/kb/index.php');
        $this->assertFalse(str_contains($kbView, 'data-table-fullscreen-card'), 'views/kb/index.php trägt kein Tabellen-Vollbild-Attribut');

        // Gruppe-C-Datentabellen & CI-SBOM-Tabelle tragen explizite Vollbild-Container-Marker
        $mailView = (string) file_get_contents($this->rootDir . '/views/admin/mail/index.php');
        $this->assertTrue(
            str_contains($mailView, 'data-table-fullscreen-card="true" data-fs-key="admin_mail"'),
            'views/admin/mail/index.php kapselt Queue-/Ingest-Tabelle für Vollbild'
        );

        $csatView = (string) file_get_contents($this->rootDir . '/views/admin/csat/index.php');
        $this->assertTrue(
            str_contains($csatView, 'data-table-fullscreen-card="true" data-fs-key="admin_csat"')
            && str_contains($csatView, 'data-fs-filter-target="admin_csat"'),
            'views/admin/csat/index.php verdrahtet Vollbild-Card und zugehörige Filter-Card'
        );

        $reportsView = (string) file_get_contents($this->rootDir . '/views/vulnerabilities/reports.php');
        foreach (['report-trend-table', 'report-top-cves', 'report-not-affected', 'report-exceptions', 'report-exclusions'] as $key) {
            $this->assertTrue(
                str_contains($reportsView, 'data-table-fullscreen-card="true" data-fs-key="' . $key . '"'),
                "views/vulnerabilities/reports.php markiert Report-Tabelle {$key} für Vollbild"
            );
        }
        $this->assertTrue(
            str_contains($reportsView, 'data-fs-non-table="true"'),
            'Trend-SVG in views/vulnerabilities/reports.php wird im Tabellen-Vollbild sauber ausgeblendet'
        );

        $cmdbShowView = (string) file_get_contents($this->rootDir . '/views/cmdb/show.php');
        $this->assertTrue(
            str_contains($cmdbShowView, 'data-table-fullscreen-card="true" data-fs-key="ci-security-sbom"')
            && str_contains($cmdbShowView, 'data-fs-filter-target="ci-security-sbom"'),
            'views/cmdb/show.php verdrahtet die paginierte SBOM-Komponententabelle samt Filter für Vollbild'
        );

        // /tickets Suchformular und Gruppe-B-Views (0-Treffer-Stabilität auch ohne aktiven Viewport-Rahmen)
        $ticketsView = (string) file_get_contents($this->rootDir . '/views/tickets/index.php');
        $this->assertTrue(
            str_contains($ticketsView, 'data-fs-filter-target="tickets"'),
            'views/tickets/index.php verdrahtet Suchformular für den Vollbild-Filter-Drawer'
        );

        $changesView = (string) file_get_contents($this->rootDir . '/views/changes/index.php');
        $this->assertTrue(
            str_contains($changesView, 'data-table-fullscreen-card="true" data-fs-key="changes"'),
            'views/changes/index.php behält Vollbild-Marker auch bei aktiven ausstehenden Genehmigungen'
        );

        $importsView = (string) file_get_contents($this->rootDir . '/views/vulnerabilities/imports.php');
        $this->assertTrue(
            str_contains($importsView, 'data-table-fullscreen-card="true" data-fs-key="vuln_imports"'),
            'views/vulnerabilities/imports.php behält Vollbild-Marker auch im Upload-/Vorschau-Modus'
        );
    }

    private function testCssOverlayLayeringAndTokenCompliance(): void
    {
        $css = (string) file_get_contents($this->rootDir . '/public/assets/css/components.css');
        $marker = 'Tabellen-Vollbildmodus / App-interner Fokusmodus (F-121)';
        $pos = strpos($css, $marker);
        $this->assertTrue($pos !== false, 'components.css enthält F-121 Vollbild-Sektion');

        $endPos = strpos($css, '.irm-bulk-bar-inner', (int) $pos);
        $block = $endPos !== false ? substr($css, (int) $pos, $endPos - (int) $pos) : substr($css, (int) $pos, 5500);

        $this->assertTrue(str_contains($block, '.table-fullscreen-backdrop'), 'CSS definiert .table-fullscreen-backdrop');
        $this->assertTrue(str_contains($block, 'z-index: 790;'), 'Backdrop nutzt z-index: 790 (unterhalb Overlay 800)');
        $this->assertTrue(str_contains($block, '.is-table-fullscreen'), 'CSS definiert .is-table-fullscreen');
        $this->assertTrue(str_contains($block, 'position: fixed;') && str_contains($block, 'inset: 12px;'), 'Overlay sitzt leicht eingerückt (12px)');
        $this->assertTrue(str_contains($block, 'z-index: 800;'), 'Overlay nutzt z-index: 800 (über Sidebar/Topbar, unter Modals/Popovers/Toasts)');
        $this->assertTrue(str_contains($block, '.table-fullscreen-header'), 'CSS definiert kompakte Vollbild-Kopfzeile');
        $this->assertTrue(str_contains($block, '.table-fullscreen-filter-drawer'), 'CSS definiert einklappbaren Filter-Drawer');
        $this->assertTrue(str_contains($block, 'position: sticky;'), 'CSS hält Tabellenkopf im Vollbild sticky');
        $this->assertTrue(str_contains($block, 'inset: 6px;'), 'CSS passt Außenabstand auf schmalen Mobilgeräten (<= 640px) an');
        $this->assertTrue(str_contains($block, '@media print'), 'CSS neutralisiert Vollbild-Overlay im Druck');
        $this->assertSame(0, preg_match('/#[0-9a-fA-F]{3,8}\b/', $block), 'Keine #hex-Farbliterale im F-121 CSS');
    }

    private function testFrontendJsFullscreenInvariantsAndSecurity(): void
    {
        $appJs = (string) file_get_contents($this->rootDir . '/public/assets/js/app.js');
        $this->assertTrue(
            str_contains($appJs, '[data-table-fullscreen-card="true"]')
            && str_contains($appJs, '[data-table-fullscreen-toggle="true"]'),
            'app.js lädt table_viewport.js auch für Gruppe-C-Vollbildtabellen'
        );

        $js = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/table_viewport.js');
        $this->assertTrue(str_contains($js, 'serviceanker:table_fullscreen'), 'table_viewport.js nutzt Tab-lokales sessionStorage');
        $this->assertTrue(str_contains($js, 'window.sessionStorage'), 'Vollbild-Persistenz läuft über sessionStorage');
        $this->assertTrue(str_contains($js, 'if (!inFullscreen)') && str_contains($js, 'writeViewportCookie'), 'Normalmodus-Cookie sa_vp_rows wird im Vollbild nicht überschrieben');
        $this->assertTrue(str_contains($js, 'table-fullscreen-backdrop'), 'Backdrop-Element wird erzeugt');
        $this->assertFalse(str_contains($js, "backdrop.addEventListener('click'"), 'Klick auf den 12px-Backdrop schließt das Vollbild bewusst nicht');
        $this->assertTrue(str_contains($js, 'table-fullscreen-filter-drawer'), 'Einklappbarer Filter-Drawer wird aufgebaut');
        $this->assertTrue(str_contains($js, 'createComment('), 'Filter-Reparenting nutzt Platzhalter-Kommentar für exakte Rückführung');
        $this->assertTrue(str_contains($js, 'countActiveFilters'), 'Aktive Filteranzahl wird für Filter (N) ermittelt');
        $this->assertTrue(str_contains($js, 'overlayWasOpenOnEscCapture') && str_contains($js, 'hasOpenHigherOverlay'), 'Zweistufige Esc-Hierarchie schützt offene Modals & Popovers');
        $this->assertTrue(str_contains($js, 'history.pushState') && str_contains($js, "addEventListener('popstate'") && str_contains($js, "addEventListener('pageshow'"), 'History- & Browser-Zurück-Synchronisation implementiert');
        $this->assertTrue(str_contains($js, 'parsedTarget.origin !== window.location.origin || parsedTarget.pathname !== window.location.pathname'), 'Strikte Same-Origin- & Same-Pathname-Prüfung vor AJAX-Fetch');
        $this->assertTrue(str_contains($js, 'DOMParser') && str_contains($js, 'document.importNode'), 'Sicherer DOM-Knotentausch ohne innerHTML');
        $this->assertFalse(str_contains($js, '.innerHTML'), 'table_viewport.js verwendet niemals innerHTML');
    }

    private function testI18nParityDeAndEn(): void
    {
        $prevLocale = LocaleContext::current();
        try {
            $serverKeys = [
                'common.pagination.fullscreen_enter',
                'common.pagination.fullscreen_exit',
                'common.pagination.fullscreen_enter_title',
                'common.pagination.fullscreen_exit_title',
                'common.pagination.fullscreen_enter_aria',
                'common.pagination.fullscreen_exit_aria',
            ];

            foreach (['de', 'en'] as $locale) {
                LocaleContext::set($locale);
                foreach ($serverKeys as $key) {
                    $val = Translator::trans($key);
                    $this->assertTrue($val !== '' && $val !== $key, "{$locale}: Server-Key {$key} existiert");
                }
            }

            $jsDe = LocaleRegistry::loadDomain('de', 'js');
            $jsEn = LocaleRegistry::loadDomain('en', 'js');
            $deFs = is_array($jsDe['table_fullscreen'] ?? null) ? $jsDe['table_fullscreen'] : [];
            $enFs = is_array($jsEn['table_fullscreen'] ?? null) ? $jsEn['table_fullscreen'] : [];

            $this->assertTrue($deFs !== [] && $enFs !== [], 'DE & EN enthalten js.table_fullscreen');
            $this->assertSame(array_keys($deFs), array_keys($enFs), 'DE & EN js.table_fullscreen besitzen identische Schlüssel');

            foreach ($deFs as $k => $deVal) {
                $enVal = (string) ($enFs[$k] ?? '');
                $this->assertTrue(is_string($deVal) && trim($deVal) !== '' && trim($enVal) !== '', "Key js.table_fullscreen.{$k} in DE & EN befüllt");
                preg_match_all('/\{[a-zA-Z0-9_]+\}/', (string) $deVal, $mDe);
                preg_match_all('/\{[a-zA-Z0-9_]+\}/', $enVal, $mEn);
                sort($mDe[0]);
                sort($mEn[0]);
                $this->assertSame($mDe[0], $mEn[0], "Platzhalter-Parität für js.table_fullscreen.{$k}");
            }
        } finally {
            LocaleContext::set($prevLocale);
        }
    }

    private function renderPaginationPartial(PaginationDto $pagination, ?int $paginationItemCount = null): string
    {
        ob_start();
        require $this->rootDir . '/views/partials/pagination.php';
        return (string) ob_get_clean();
    }

    private function assertTrue(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException('Assertion failed: ' . $message);
        }
        $this->assertions++;
    }

    private function assertFalse(bool $condition, string $message): void
    {
        if ($condition) {
            throw new RuntimeException('Assertion failed (expected false): ' . $message);
        }
        $this->assertions++;
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                'Assertion failed: %s (expected=%s, actual=%s)',
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
        $this->assertions++;
    }
}

if (PHP_SAPI === 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    (new TableFullscreenModeTest())->runAll();
}
