<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\Request;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\PaginationDto;
use RuntimeException;

/**
 * Unit- & Integrations-Testsuite für Feature F-102:
 * Viewport-angepasster Tabellenrahmen & dynamische Zeilenanzahl („Auto“-Paginierung als Standard).
 */
final class AdaptiveViewportTablePaginationTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testCookieParserValidationAndHardening();
        $this->testAutoModeResolutionPrecedenceAndClamping();
        $this->testAutoModeUrlsAndFormPersistence();
        $this->testViewportHelperAttributesAndPartialRendering();
        $this->testAll25TargetViewsAnd18ControllersWired();
        $this->testFrontendModuleCssAndI18nIntegrity();

        echo "✅ [OK] AdaptiveViewportTablePaginationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testCookieParserValidationAndHardening(): void
    {
        $cookie = 'tickets:16,changes:12,audit:28';
        $this->assertSame(16, PaginationDto::parseViewportRowsCookie($cookie, 'tickets'), 'Cookie liest tickets=16');
        $this->assertSame(12, PaginationDto::parseViewportRowsCookie($cookie, 'changes'), 'Cookie liest changes=12');
        $this->assertSame(28, PaginationDto::parseViewportRowsCookie($cookie, 'audit'), 'Cookie liest audit=28');
        $this->assertSame(null, PaginationDto::parseViewportRowsCookie($cookie, 'cmdb'), 'Unbekannter Schlüssel liefert null');
        $this->assertSame(null, PaginationDto::parseViewportRowsCookie(null, 'tickets'), 'null-Cookie liefert null');
        $this->assertSame(null, PaginationDto::parseViewportRowsCookie('', 'tickets'), 'Leeres Cookie liefert null');

        // Härtung gegen manipulierte Schlüssel, übergroße Cookies, negative/nicht-numerische Werte
        $this->assertSame(null, PaginationDto::parseViewportRowsCookie('tickets:0', 'tickets'), '0 wird abgewiesen');
        $this->assertSame(null, PaginationDto::parseViewportRowsCookie('tickets:-5', 'tickets'), 'Negative Zahl wird abgewiesen');
        $this->assertSame(null, PaginationDto::parseViewportRowsCookie('tickets:9999', 'tickets'), '4-stellige Zahl wird abgewiesen');
        $this->assertSame(null, PaginationDto::parseViewportRowsCookie('tickets:12;drop', 'tickets'), 'Zusatzzeichen werden abgewiesen');
        $this->assertSame(null, PaginationDto::parseViewportRowsCookie('bad key:12', 'bad key'), 'Ungültiger Key mit Leerzeichen wird abgewiesen');
        $this->assertSame(null, PaginationDto::parseViewportRowsCookie('tickets:15', 'UPPER'), 'Großbuchstaben-Key wird sanitiziert und abgewiesen falls ungültig');
        $this->assertSame(15, PaginationDto::parseViewportRowsCookie('tickets:15', 'TICKETS'), 'Schlüssel wird klein normalisiert');

        $oversized = str_repeat('a:10,', 250) . 'tickets:18';
        $this->assertTrue(strlen($oversized) > 1024, 'Test-Cookie überschreitet 1024 Bytes');
        $this->assertSame(null, PaginationDto::parseViewportRowsCookie($oversized, 'tickets'), 'Überlanges Cookie (>1024 Bytes) wird komplett verworfen');

        // Maximal 32 Einträge werden ausgewertet
        $manyEntries = [];
        for ($i = 1; $i <= 35; $i++) {
            $manyEntries[] = 'k' . $i . ':' . (10 + $i);
        }
        $manyCookie = implode(',', $manyEntries);
        $this->assertSame(11, PaginationDto::parseViewportRowsCookie($manyCookie, 'k1'), 'Erster Eintrag innerhalb Limit 32 wird gelesen');
        $this->assertSame(42, PaginationDto::parseViewportRowsCookie($manyCookie, 'k32'), '32. Eintrag wird gelesen');
        $this->assertSame(null, PaginationDto::parseViewportRowsCookie($manyCookie, 'k33'), '33. Eintrag wird abgeschnitten');
    }

    private function testAutoModeResolutionPrecedenceAndClamping(): void
    {
        $origGet = $_GET;
        $origPost = $_POST;
        $origCookie = $_COOKIE;

        try {
            // 1. Standardfall ohne per_page + Cookie vorhanden -> Auto aktiv mit Cookie-Wert
            $_GET = ['page' => '2'];
            $_POST = [];
            $_COOKIE = [PaginationDto::VIEWPORT_ROWS_COOKIE => 'changes:14,audit:180'];

            $dto = PaginationDto::fromRequest(
                request:         new Request(),
                totalItems:      100,
                basePath:        '/changes',
                queryParams:     ['q' => 'net'],
                autoModeEnabled: true,
                viewportKey:     'changes',
            );
            $this->assertTrue($dto->autoModeEnabled, 'Auto-Modus ist aktiviert');
            $this->assertTrue($dto->isAutoActive, 'Auto ist Standard ohne per_page');
            $this->assertSame(14, $dto->perPage, 'Cookie-Zeilenanzahl 14 wird direkt übernommen');
            $this->assertSame(2, $dto->page, 'Seite 2 bleibt erhalten');
            $this->assertSame(14, $dto->offset(), 'Offset = (2-1)*14');

            // 2. Erstaufruf ohne Cookie -> Auto aktiv mit defaultPerPage als Fallback
            $_GET = [];
            $_COOKIE = [];
            $dtoDefault = PaginationDto::fromRequest(
                request:         new Request(),
                totalItems:      100,
                basePath:        '/changes',
                autoModeEnabled: true,
                viewportKey:     'changes',
            );
            $this->assertTrue($dtoDefault->isAutoActive, 'Ohne Cookie bleibt Auto aktiv');
            $this->assertSame(25, $dtoDefault->perPage, 'Fallback auf defaultPerPage=25 ohne Cookie');

            // 3. vp_rows Query-Parameter überschreibt Cookie für sofortige Fetch-Kalibrierung & wird geklemmt
            $_GET = ['vp_rows' => '19', 'page' => '3'];
            $_COOKIE = [PaginationDto::VIEWPORT_ROWS_COOKIE => 'changes:14'];
            $dtoVpQuery = PaginationDto::fromRequest(
                request:         new Request(),
                totalItems:      100,
                basePath:        '/changes',
                queryParams:     ['vp_rows' => '19', 'q' => 'erp'],
                autoModeEnabled: true,
                viewportKey:     'changes',
            );
            $this->assertTrue($dtoVpQuery->isAutoActive, 'vp_rows hält Auto aktiv');
            $this->assertSame(19, $dtoVpQuery->perPage, 'vp_rows=19 hat Vorrang vor Cookie 14');
            $this->assertFalse(array_key_exists('vp_rows', $dtoVpQuery->queryParams), 'vp_rows wird aus queryParams bereinigt');

            // 4. Clamping gegen zu kleine / zu große Werte (Standard 5..100, Audit 10..250)
            $_GET = ['vp_rows' => '2'];
            $dtoTooSmall = PaginationDto::fromRequest(
                request:         new Request(),
                totalItems:      100,
                basePath:        '/changes',
                autoModeEnabled: true,
                viewportKey:     'changes',
            );
            $this->assertSame(5, $dtoTooSmall->perPage, 'Standard-Auto klemmt 2 auf Minimum 5');

            $_GET = ['vp_rows' => '999'];
            $dtoTooLarge = PaginationDto::fromRequest(
                request:         new Request(),
                totalItems:      100,
                basePath:        '/changes',
                autoModeEnabled: true,
                viewportKey:     'changes',
            );
            $this->assertSame(100, $dtoTooLarge->perPage, 'Standard-Auto klemmt 999 auf Maximum 100');

            $_GET = [];
            $_COOKIE = [PaginationDto::VIEWPORT_ROWS_COOKIE => 'audit:4'];
            $dtoAuditMin = PaginationDto::fromRequest(
                request:         new Request(),
                totalItems:      500,
                basePath:        '/audit',
                defaultPerPage:  100,
                allowedPerPages: [50, 100, 250, 500],
                perPageParam:    'limit',
                autoModeEnabled: true,
                viewportKey:     'audit',
                autoMinPerPage:  10,
                autoMaxPerPage:  250,
            );
            $this->assertSame(10, $dtoAuditMin->perPage, 'Audit-Auto klemmt 4 auf Minimum 10');

            $_COOKIE = [PaginationDto::VIEWPORT_ROWS_COOKIE => 'audit:400'];
            $dtoAuditMax = PaginationDto::fromRequest(
                request:         new Request(),
                totalItems:      500,
                basePath:        '/audit',
                defaultPerPage:  100,
                allowedPerPages: [50, 100, 250, 500],
                perPageParam:    'limit',
                autoModeEnabled: true,
                viewportKey:     'audit',
                autoMinPerPage:  10,
                autoMaxPerPage:  250,
            );
            $this->assertSame(250, $dtoAuditMax->perPage, 'Audit-Auto klemmt 400 auf Maximum 250');

            // 5. Explizite feste Seitengröße (auch 25 === defaultPerPage) übersteuert Auto
            $_GET = ['per_page' => '25'];
            $_COOKIE = [PaginationDto::VIEWPORT_ROWS_COOKIE => 'changes:14'];
            $dtoFixed25 = PaginationDto::fromRequest(
                request:         new Request(),
                totalItems:      100,
                basePath:        '/changes',
                autoModeEnabled: true,
                viewportKey:     'changes',
            );
            $this->assertTrue($dtoFixed25->autoModeEnabled, 'Auto-Option bleibt wählbar');
            $this->assertFalse($dtoFixed25->isAutoActive, 'Explizites per_page=25 deaktiviert Auto');
            $this->assertSame(25, $dtoFixed25->perPage, 'Explizite Seitengröße 25 wird genutzt');

            // 6. Explizites per_page=auto aktiviert Auto
            $_GET = ['per_page' => 'auto'];
            $dtoExplicitAuto = PaginationDto::fromRequest(
                request:         new Request(),
                totalItems:      100,
                basePath:        '/changes',
                autoModeEnabled: true,
                viewportKey:     'changes',
            );
            $this->assertTrue($dtoExplicitAuto->isAutoActive, 'per_page=auto aktiviert Auto');
            $this->assertSame(14, $dtoExplicitAuto->perPage, 'per_page=auto liest Cookie 14');

            // 7. Manipuliertes per_page=777 fällt sicher auf Auto zurück
            $_GET = ['per_page' => '777'];
            $dtoInvalidPerPage = PaginationDto::fromRequest(
                request:         new Request(),
                totalItems:      100,
                basePath:        '/changes',
                autoModeEnabled: true,
                viewportKey:     'changes',
            );
            $this->assertTrue($dtoInvalidPerPage->isAutoActive, 'Ungültiges per_page fällt sicher auf Auto zurück');
            $this->assertSame(14, $dtoInvalidPerPage->perPage, 'Ungültiges per_page nutzt geklemmten Cookie-Wert');

            // 8. Deaktiviertes Auto (Gruppe C) ignoriert Cookie & vp_rows vollständig
            $_GET = ['vp_rows' => '12'];
            $_COOKIE = [PaginationDto::VIEWPORT_ROWS_COOKIE => 'reports:12'];
            $dtoDisabled = PaginationDto::fromRequest(
                request:         new Request(),
                totalItems:      100,
                basePath:        '/vulnerabilities/reports',
                defaultPerPage:  10,
                allowedPerPages: [10, 25, 50],
                autoModeEnabled: false,
                viewportKey:     'reports',
            );
            $this->assertFalse($dtoDisabled->autoModeEnabled, 'Auto bleibt bei Gruppe C deaktiviert');
            $this->assertFalse($dtoDisabled->isAutoActive, 'isAutoActive ist false');
            $this->assertSame(10, $dtoDisabled->perPage, 'Gruppe C bleibt strikt bei defaultPerPage=10');

            // 9. Fehlender oder ungültiger viewportKey schaltet Auto fail-closed ab
            $dtoEmptyKey = PaginationDto::fromRequest(
                request:         new Request(),
                totalItems:      100,
                basePath:        '/changes',
                autoModeEnabled: true,
                viewportKey:     '../evil',
            );
            $this->assertFalse($dtoEmptyKey->autoModeEnabled, 'Ungültiger viewportKey deaktiviert Auto fail-closed');
            $this->assertSame('', $dtoEmptyKey->viewportKey, 'Ungültiger viewportKey wird verworfen');
        } finally {
            $_GET = $origGet;
            $_POST = $origPost;
            $_COOKIE = $origCookie;
        }
    }

    private function testAutoModeUrlsAndFormPersistence(): void
    {
        // Im aktiven Auto-Modus bleiben URLs sauber ohne per_page / vp_rows
        $autoDto = PaginationDto::create(
            requestedPage:   2,
            perPage:         14,
            totalItems:      100,
            basePath:        '/changes',
            queryParams:     ['q' => 'firewall', 'vp_rows' => '14'],
            autoModeEnabled: true,
            isAutoActive:    true,
            viewportKey:     'changes',
        );
        $this->assertSame('/changes?q=firewall', $autoDto->urlForPage(1), 'Auto Seite 1 ohne per_page/page');
        $this->assertSame('/changes?q=firewall&page=3', $autoDto->urlForPage(3), 'Auto Seite 3 ohne per_page');
        $this->assertSame('/changes?q=firewall&per_page=25', $autoDto->urlForPerPage(25), 'Feste Wahl 25 setzt explizit per_page=25');
        $this->assertSame('/changes?q=firewall&per_page=50', $autoDto->urlForPerPage(50), 'Feste Wahl 50 setzt per_page=50');
        $this->assertSame('/changes?q=firewall', $autoDto->urlForAuto(), 'urlForAuto entfernt per_page & setzt Seite 1');
        $this->assertFalse($autoDto->shouldPersistPerPageInForm(), 'Filter-Formular persistiert kein per_page im Auto-Modus');

        // Bei expliziter manueller Wahl (auch 25 === defaultPerPage) wird per_page stets mitgeführt
        $fixedDto = PaginationDto::create(
            requestedPage:   2,
            perPage:         25,
            totalItems:      100,
            basePath:        '/changes',
            queryParams:     ['q' => 'firewall'],
            autoModeEnabled: true,
            isAutoActive:    false,
            viewportKey:     'changes',
        );
        $this->assertSame('/changes?q=firewall&per_page=25&page=3', $fixedDto->urlForPage(3), 'Explizites per_page=25 bleibt beim Blättern erhalten');
        $this->assertSame('/changes?q=firewall', $fixedDto->urlForAuto(), 'Wechsel zurück auf Auto entfernt per_page=25');
        $this->assertTrue($fixedDto->shouldPersistPerPageInForm(), 'Filter-Formular persistiert explizites per_page=25');
    }

    private function testViewportHelperAttributesAndPartialRendering(): void
    {
        LocaleRegistry::resetCache();
        LocaleContext::set('de');

        // 1. Auto aktiv mit 25 Zeilen: NUR "Auto (25)" darf aria-current="true" / btn-secondary tragen, NICHT Button "25"!
        $dtoAuto25 = PaginationDto::create(
            requestedPage:   1,
            perPage:         25,
            totalItems:      80,
            basePath:        '/cmdb',
            autoModeEnabled: true,
            isAutoActive:    true,
            viewportKey:     'cmdb',
        );

        $this->assertSame(' table-viewport-card', table_viewport_class($dtoAuto25), 'table_viewport_class liefert Viewport-Klasse');
        $this->assertSame('', table_viewport_class($dtoAuto25, false), 'table_viewport_class respektiert enabled=false');
        $attrsHtml = table_viewport_attrs($dtoAuto25, true, 56);
        $this->assertTrue(str_contains($attrsHtml, 'data-table-viewport="true"'), 'data-table-viewport gerendert');
        $this->assertTrue(str_contains($attrsHtml, 'data-vp-key="cmdb"'), 'data-vp-key gerendert');
        $this->assertTrue(str_contains($attrsHtml, 'data-vp-auto="1"'), 'data-vp-auto=1 gerendert');
        $this->assertTrue(str_contains($attrsHtml, 'data-vp-per-page="25"'), 'data-vp-per-page gerendert');
        $this->assertTrue(str_contains($attrsHtml, 'data-vp-est-row-height="56"'), 'data-vp-est-row-height gerendert');
        $this->assertSame('', table_viewport_attrs($dtoAuto25, false), 'table_viewport_attrs respektiert enabled=false');

        $htmlAuto = $this->renderPaginationPartial($dtoAuto25, 25);
        $this->assertTrue(str_contains($htmlAuto, 'Auto (25)'), 'Aktiver Auto-Button zeigt Auto (25)');
        $this->assertSame(1, substr_count($htmlAuto, 'aria-current="true"'), 'Genau ein aktiver Seitengrößen-Button bei Auto (25)');
        $this->assertTrue(str_contains($htmlAuto, 'href="/cmdb?per_page=25"'), 'Fester 25-Button verlinkt explizit auf per_page=25');

        // 2. Manuelle Auswahl 50 aktiv: "Auto" ist btn-outline, "50" ist btn-secondary + aria-current="true"
        $dtoFixed50 = PaginationDto::create(
            requestedPage:   1,
            perPage:         50,
            totalItems:      80,
            basePath:        '/cmdb',
            autoModeEnabled: true,
            isAutoActive:    false,
            viewportKey:     'cmdb',
        );
        $this->assertTrue(str_contains(table_viewport_attrs($dtoFixed50), 'data-vp-auto="0"'), 'Fester Modus setzt data-vp-auto=0');
        $htmlFixed = $this->renderPaginationPartial($dtoFixed50, 50);
        $this->assertFalse(str_contains($htmlFixed, 'Auto (50)'), 'Inaktiver Auto-Button zeigt keine feste Zahl');
        $this->assertTrue(str_contains($htmlFixed, 'href="/cmdb"'), 'Auto-Button verlinkt auf sauberes /cmdb');
        $this->assertSame(1, substr_count($htmlFixed, 'aria-current="true"'), 'Genau ein aktiver Seitengrößen-Button bei fixem 50');

        // 3. Gruppe C (autoModeEnabled=false): kein Auto-Button, keine Viewport-Attribute
        $dtoClassic = PaginationDto::create(
            requestedPage:   1,
            perPage:         10,
            totalItems:      40,
            basePath:        '/vulnerabilities/reports',
            defaultPerPage:  10,
            allowedPerPages: [10, 25, 50],
        );
        $this->assertSame('', table_viewport_class($dtoClassic), 'Klassisches DTO erzeugt keine Viewport-Klasse');
        $this->assertSame('', table_viewport_attrs($dtoClassic), 'Klassisches DTO erzeugt keine Viewport-Attribute');
        $htmlClassic = $this->renderPaginationPartial($dtoClassic, 10);
        $this->assertFalse(str_contains($htmlClassic, 'Auto'), 'Klassische Ansicht rendert keinen Auto-Button');
    }

    private function testAll25TargetViewsAnd18ControllersWired(): void
    {
        $enabledViews = [
            // Gruppe A (22 Einzel-Tabellen-Views)
            'views/tickets/index.php',
            'views/problems/index.php',
            'views/major_incidents/index.php',
            'views/cmdb/index.php',
            'views/cmdb/baselines.php',
            'views/cmdb/drifts.php',
            'views/contracts/index.php',
            'views/licenses/index.php',
            'views/procurement/index.php',
            'views/data/history.php',
            'views/admin/users.php',
            'views/audit/index.php',
            'views/revisor/index.php',
            'views/irm/queue_index.php',
            'views/irm/positions_index.php',
            'views/irm/entitlements_index.php',
            'views/irm/actual_entitlements_index.php',
            'views/irm/certification_index.php',
            'views/vulnerabilities/index.php',
            'views/vulnerabilities/campaigns.php',
            'views/vulnerabilities/exceptions.php',
            'views/vulnerabilities/shadow_it.php',
            // Gruppe B (3 bedingt Viewport-fähige Views)
            'views/changes/index.php',
            'views/vulnerabilities/triage.php',
            'views/vulnerabilities/imports.php',
        ];

        foreach ($enabledViews as $relView) {
            $content = (string) file_get_contents($this->rootDir . '/' . $relView);
            $this->assertTrue(str_contains($content, 'table_viewport_class('), "{$relView} setzt table_viewport_class()");
            $this->assertTrue(str_contains($content, 'table_viewport_attrs('), "{$relView} setzt table_viewport_attrs()");
        }

        // Filter-Selects mit Auto-Option prüfen
        foreach (['views/audit/index.php', 'views/revisor/index.php', 'views/vulnerabilities/index.php', 'views/vulnerabilities/triage.php'] as $selectView) {
            $content = (string) file_get_contents($this->rootDir . '/' . $selectView);
            $this->assertTrue(str_contains($content, 'value="auto"'), "{$selectView} enthält Auto-Option im Seitengrößen-Filter");
        }

        // Gruppe C (4 bewusst ausgenommene Ansichten)
        $excludedViews = [
            'views/vulnerabilities/reports.php',
            'views/kb/index.php',
            'views/admin/mail/index.php',
            'views/admin/csat/index.php',
        ];
        foreach ($excludedViews as $relView) {
            $content = (string) file_get_contents($this->rootDir . '/' . $relView);
            $this->assertFalse(str_contains($content, 'table_viewport_class('), "Gruppe C {$relView} nutzt keinen Viewport-Lock");
            $this->assertFalse(str_contains($content, 'table_viewport_attrs('), "Gruppe C {$relView} nutzt keine Viewport-Attribute");
        }

        // Alle 25 eindeutigen viewportKeys in den Controllern prüfen
        $controllerFiles = [
            'app/Controllers/TicketController.php'                 => ['tickets'],
            'app/Controllers/ProblemController.php'                => ['problems'],
            'app/Controllers/MajorIncidentController.php'          => ['major_incidents'],
            'app/Controllers/ChangeController.php'                 => ['changes'],
            'app/Controllers/CmdbController.php'                   => ['cmdb'],
            'app/Controllers/SacmController.php'                   => ['cmdb_baselines', 'cmdb_drifts'],
            'app/Controllers/ContractController.php'               => ['contracts'],
            'app/Controllers/LicenseController.php'                => ['licenses'],
            'app/Controllers/AppProcurementController.php'         => ['procurement'],
            'app/Controllers/DataManagementController.php'         => ['data_history'],
            'app/Controllers/Admin/UserController.php'             => ['admin_users'],
            'app/Controllers/AuditLogController.php'               => ['audit', 'revisor'],
            'app/Controllers/Irm/ProvisioningQueueController.php'  => ['irm_queue'],
            'app/Controllers/Irm/PositionController.php'           => ['irm_positions'],
            'app/Controllers/Irm/EntitlementController.php'        => ['irm_entitlements'],
            'app/Controllers/Irm/TargetSystemImportController.php' => ['irm_actual_entitlements'],
            'app/Controllers/Irm/CertificationController.php'      => ['irm_certification'],
            'app/Controllers/VulnerabilityController.php'          => [
                'vulnerabilities',
                'vuln_triage',
                'vuln_campaigns',
                'vuln_exceptions',
                'vuln_shadow_it',
                'vuln_imports',
            ],
        ];

        $allKeys = [];
        foreach ($controllerFiles as $relCtrl => $expectedKeys) {
            $content = (string) file_get_contents($this->rootDir . '/' . $relCtrl);
            $this->assertTrue(str_contains($content, 'autoModeEnabled:'), "{$relCtrl} konfiguriert autoModeEnabled");
            foreach ($expectedKeys as $key) {
                $this->assertTrue(str_contains($content, "'{$key}'"), "{$relCtrl} definiert viewportKey '{$key}'");
                $allKeys[] = $key;
            }
        }
        $this->assertSame(25, count(array_unique($allKeys)), 'Alle 25 Viewport-Schlüssel sind eindeutig');
    }

    private function testFrontendModuleCssAndI18nIntegrity(): void
    {
        $jsPath = $this->rootDir . '/public/assets/js/modules/table_viewport.js';
        $this->assertTrue(is_file($jsPath), 'ES6-Modul table_viewport.js existiert');
        $js = (string) file_get_contents($jsPath);
        $this->assertTrue(str_contains($js, 'ResizeObserver'), 'table_viewport.js nutzt ResizeObserver');
        $this->assertTrue(str_contains($js, 'AbortController'), 'table_viewport.js nutzt AbortController gegen Race Conditions');
        $this->assertTrue(str_contains($js, 'DOMParser'), 'table_viewport.js nutzt sicheres DOMParser statt innerHTML');
        $this->assertTrue(str_contains($js, "sa_vp_rows"), 'table_viewport.js persistiert Cookie sa_vp_rows');
        $this->assertTrue(str_contains($js, 'serviceanker:table-updated'), 'table_viewport.js feuert serviceanker:table-updated');
        $this->assertTrue(str_contains($js, 'input[type="checkbox"]:checked'), 'table_viewport.js schützt laufende Checkbox-Auswahl');
        $this->assertTrue(str_contains($js, 'data-vp-item-group'), 'table_viewport.js misst mehrzeilige Ticket-Gruppen kombiniert');
        $this->assertTrue(str_contains($js, 'response.redirected'), 'table_viewport.js behandelt Session-Timeout-Redirects sauber');

        $appJs = (string) file_get_contents($this->rootDir . '/public/assets/js/app.js');
        $this->assertTrue(str_contains($appJs, 'table_viewport.js'), 'app.js lädt table_viewport.js bedarfsgesteuert');

        $css = (string) file_get_contents($this->rootDir . '/public/assets/css/components.css');
        $vpMarker = 'Viewport-angepasster Tabellenrahmen';
        $pos = strpos($css, $vpMarker);
        $this->assertTrue($pos !== false, 'components.css enthält Viewport-Tabellen-Sektion');
        $vpBlock = substr($css, (int) $pos, 3200);
        $this->assertTrue(str_contains($vpBlock, '.table-viewport-card'), 'CSS definiert .table-viewport-card');
        $this->assertTrue(str_contains($vpBlock, 'min-width: 993px') && str_contains($vpBlock, 'min-height: 700px'), 'CSS prüft Desktop-Mindestgröße 993x700');
        $this->assertTrue(str_contains($vpBlock, 'position: sticky'), 'CSS pinnt thead th sticky');
        $this->assertTrue(str_contains($vpBlock, 'is-viewport-fallback'), 'CSS unterstützt .is-viewport-fallback');
        $this->assertTrue(str_contains($vpBlock, '@media print'), 'CSS deaktiviert Viewport-Lock im Druck');
        $this->assertSame(0, preg_match('/#[0-9a-fA-F]{3,8}\b/', $vpBlock), 'Keine #hex-Farbliterale im Viewport-CSS');

        // DE & EN i18n-Schlüssel prüfen
        foreach (['de', 'en'] as $locale) {
            LocaleContext::set($locale);
            $this->assertSame('Auto', Translator::trans('common.pagination.auto'), "{$locale}: common.pagination.auto");
            $this->assertSame('Auto (16)', Translator::trans('common.pagination.auto_active', ['count' => 16]), "{$locale}: common.pagination.auto_active");
            $this->assertTrue(Translator::trans('common.pagination.auto_title') !== 'common.pagination.auto_title', "{$locale}: common.pagination.auto_title vorhanden");
            $this->assertTrue(Translator::trans('common.pagination.updating_aria') !== 'common.pagination.updating_aria', "{$locale}: common.pagination.updating_aria vorhanden");
        }
        LocaleContext::set('de');
    }

    private function renderPaginationPartial(PaginationDto $pagination, ?int $paginationItemCount = null): string
    {
        ob_start();
        require $this->rootDir . '/views/partials/pagination.php';
        return (string) ob_get_clean();
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertTrue(!$condition, $message);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $expStr = var_export($expected, true);
            $actStr = var_export($actual, true);
            throw new RuntimeException("Assertion fehlgeschlagen ({$message}): Erwartet {$expStr}, erhalten {$actStr}");
        }
    }
}

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    (new AdaptiveViewportTablePaginationTest())->runAll();
}
