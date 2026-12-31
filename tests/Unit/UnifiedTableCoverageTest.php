<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\Translator;
use App\DTOs\PaginationDto;
use App\Repositories\WebhookRepository;
use PDO;
use PDOStatement;
use RuntimeException;

/**
 * Unit- & Integrations-Testsuite für Feature F-129:
 * Einheitlicher 2-Stufen-Tabellenstandard (Stufe 1: Paginierung + Vollbild,
 * Stufe 2: Schlanke Fußleiste `views/partials/table_footer.php` + Vollbild,
 * Live-Zähler bei clientseitiger Filterung, SQL-Paginierung der Webhook-Queue
 * sowie 100-%-Abdeckung aller Nicht-Ausnahme-Tabellen).
 */
final class UnifiedTableCoverageTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testSanitizeFullscreenKeyPublicAndHardened();
        $this->testTableFooterPartialRenderingAndStateReset();
        $this->testWebhookRepositorySqlPaginationAndServiceCenterIsolation();
        $this->testWave1To3ControllersAndViewsWiring();
        $this->testFrontendAssetsAndI18nParity();
        $this->testGlobalViewTableCoverageInvariant();

        echo "[OK] UnifiedTableCoverageTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testSanitizeFullscreenKeyPublicAndHardened(): void
    {
        $this->assertSame('admin_roles', PaginationDto::sanitizeFullscreenKey('Admin_Roles'), 'Normalisiert Großbuchstaben zu Kleinbuchstaben');
        $this->assertSame('cmdb-show_relations', PaginationDto::sanitizeFullscreenKey('  cmdb-show_relations  '), 'Trimmt Leerzeichen und erlaubt Bindestrich/Unterstrich');

        $xssSanitized = PaginationDto::sanitizeFullscreenKey('"><script>alert(1)</script>');
        $this->assertTrue(preg_match('/^[a-z0-9_-]{1,64}$/', $xssSanitized) === 1, 'XSS-Eingabe wird auf strikte Allowlist reduziert');
        $this->assertFalse(str_contains($xssSanitized, '<') || str_contains($xssSanitized, '"'), 'Sanitizierter Key enthält keine HTML-Sonderzeichen');

        $longKey = PaginationDto::sanitizeFullscreenKey(str_repeat('ab12', 30));
        $this->assertSame(64, strlen($longKey), 'Länge wird hart auf 64 Zeichen begrenzt');

        $this->assertSame('', PaginationDto::sanitizeFullscreenKey('   !!!@@@   '), 'Reine Sonderzeichen ergeben leeren Key');
    }

    private function testTableFooterPartialRenderingAndStateReset(): void
    {
        $prevLocale = LocaleContext::current();
        try {
            LocaleContext::set('de');

            // 0 Einträge: standardmäßig ausgeblendet
            $emptyHtml = $this->renderTableFooter(0, 'test_empty');
            $this->assertSame('', trim($emptyHtml), 'Fußleiste bleibt bei 0 Einträgen standardmäßig leer');

            // 0 Einträge mit alwaysShow: sichtbar, aber Flag darf nicht leaken
            $alwaysHtml = $this->renderTableFooter(0, 'test_always', alwaysShow: true);
            $this->assertTrue(str_contains($alwaysHtml, 'data-table-footer-bar="true"'), 'alwaysShow rendert Fußleiste auch bei 0 Einträgen');
            $this->assertTrue(str_contains($alwaysHtml, '0 Einträge'), 'alwaysShow zeigt 0 Einträge an');

            // Singular DE & EN
            $oneDe = $this->renderTableFooter(1, 'test_one');
            $this->assertTrue(str_contains($oneDe, '1 Eintrag'), 'DE-Singular zeigt „1 Eintrag“');
            $this->assertTrue(str_contains($oneDe, 'data-table-fullscreen-toggle="true"'), 'Vollbild-Button standardmäßig aktiv');
            $this->assertTrue(str_contains($oneDe, 'data-fs-key="test_one"'), 'Sanitizierter Key wird gesetzt');
            $this->assertFalse(str_contains($oneDe, 'data-table-live-count="true"'), 'liveCount standardmäßig nicht gesetzt');

            LocaleContext::set('en');
            $oneEn = $this->renderTableFooter(1, 'test_one');
            $this->assertTrue(str_contains($oneEn, '1 item'), 'EN-Singular zeigt "1 item"');

            $manyEn = $this->renderTableFooter(1234, 'test_many', liveCount: true);
            $this->assertTrue(str_contains($manyEn, '1,234 items'), 'EN-Plural formatiert Zahl korrekt');
            $this->assertTrue(str_contains($manyEn, 'data-table-live-count="true"'), 'liveCount setzt data-table-live-count="true"');
            $this->assertTrue(str_contains($manyEn, 'data-fs-total="1234"'), 'data-fs-total trägt Rohzahl');

            LocaleContext::set('de');
            $manyDe = $this->renderTableFooter(1234, 'test_many_de');
            $this->assertTrue(str_contains($manyDe, '1.234 Einträge'), 'DE-Plural formatiert Zahl mit Tausenderpunkt');

            // Opt-out für Vollbild
            $noFs = $this->renderTableFooter(5, 'test_no_fs', fullscreen: false);
            $this->assertFalse(str_contains($noFs, 'data-table-fullscreen-toggle="true"'), 'fullscreen=false blendet Vollbild-Button aus');
            $this->assertTrue(str_contains($noFs, '5 Einträge'), 'Zähler bleibt bei fullscreen=false sichtbar');

            // Sequentieller State-Reset im selben Scope (wichtig bei mehreren Tabellen pro View)
            $tableFooterTotal = 3;
            $tableFooterKey = 'seq_first';
            $tableFooterFullscreen = false;
            $tableFooterLiveCount = true;
            $tableFooterAlwaysShow = true;
            ob_start();
            include $this->rootDir . '/views/partials/table_footer.php';
            $seq1 = (string) ob_get_clean();

            $tableFooterTotal = 0;
            $tableFooterKey = 'seq_second_empty';
            ob_start();
            include $this->rootDir . '/views/partials/table_footer.php';
            $seq2 = (string) ob_get_clean();

            $tableFooterTotal = 4;
            $tableFooterKey = 'seq_third';
            ob_start();
            include $this->rootDir . '/views/partials/table_footer.php';
            $seq3 = (string) ob_get_clean();

            $this->assertFalse(str_contains($seq1, 'data-table-fullscreen-toggle'), 'Erster Aufruf respektiert fullscreen=false');
            $this->assertTrue(str_contains($seq1, 'data-table-live-count="true"'), 'Erster Aufruf respektiert liveCount=true');
            $this->assertSame('', trim($seq2), 'alwaysShow leakt nicht in den zweiten Aufruf (0 Einträge bleibt leer)');
            $this->assertTrue(str_contains($seq3, 'data-table-fullscreen-toggle="true"'), 'fullscreen=false leakt nicht in den dritten Aufruf');
            $this->assertFalse(str_contains($seq3, 'data-table-live-count="true"'), 'liveCount=true leakt nicht in den dritten Aufruf');

            // XSS-Härtung für Key
            $xssHtml = $this->renderTableFooter(2, 'bad"><svg/onload=1>');
            $this->assertFalse(str_contains($xssHtml, 'onload='), 'Malicious Key wird vor Ausgabe sanitiziert');
            $this->assertTrue(str_contains($xssHtml, 'data-fs-key="bad_svg_onload_1"'), 'Nur erlaubte Zeichen bleiben im data-fs-key');
        } finally {
            LocaleContext::set($prevLocale);
        }
    }

    private function testWebhookRepositorySqlPaginationAndServiceCenterIsolation(): void
    {
        $captured = new \stdClass();
        $captured->queries = [];
        $captured->nextColumn = 0;
        $captured->nextRows = [];

        $pdo = new class($captured) extends PDO {
            public function __construct(private \stdClass $captured)
            {
            }

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $cap = $this->captured;
                return new class($query, $cap) extends PDOStatement {
                    private int $cursor = 0;
                    /** @var list<array<string, mixed>> */
                    private array $rows = [];
                    private mixed $colVal = 0;

                    public function __construct(private string $sql, private \stdClass $captured)
                    {
                    }

                    public function execute(?array $params = null): bool
                    {
                        $this->captured->queries[] = [
                            'sql'    => $this->sql,
                            'params' => $params ?? [],
                        ];
                        $this->rows = $this->captured->nextRows;
                        $this->colVal = $this->captured->nextColumn;
                        $this->cursor = 0;
                        return true;
                    }

                    public function fetchColumn(int $column = 0): mixed
                    {
                        return $this->colVal;
                    }

                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        if (!isset($this->rows[$this->cursor])) {
                            return false;
                        }
                        return $this->rows[$this->cursor++];
                    }
                };
            }
        };

        $repo = new WebhookRepository($pdo);

        // 1. Ungefiltert (System-Admin: allowedServiceCenterIds = null) + Limit/Offset Clamping
        $captured->nextColumn = 42;
        $total = $repo->countQueueItems();
        $this->assertSame(42, $total, 'countQueueItems gibt COUNT(*)-Wert zurück');
        $qCountAll = end($captured->queries);
        $this->assertTrue(str_contains($qCountAll['sql'], 'SELECT COUNT(*)'), 'countQueueItems nutzt SELECT COUNT(*)');
        $this->assertSame([], $qCountAll['params'], 'Ungefiltertes countQueueItems bindet keine Parameter');

        $captured->nextRows = [
            [
                'id' => 11,
                'subscription_id' => 2,
                'subscription_name' => 'SC10 Hook',
                'target_url' => 'https://example.invalid/hook',
                'secret_token' => null,
                'http_method' => 'POST',
                'event_name' => 'ticket.created',
                'payload_json' => '{}',
                'status' => 'failed',
                'attempts' => 2,
                'last_http_code' => 500,
                'last_error' => 'Timeout',
                'scheduled_at' => '2026-01-01 10:00:00',
                'delivered_at' => null,
                'created_at' => '2026-01-01 10:00:00',
            ],
        ];
        $items = $repo->findRecentQueueItems(9999, 'failed', [10, 10, 20], -5);
        $this->assertSame(1, count($items), 'findRecentQueueItems hydriert WebhookQueueItem-Objekte');
        $this->assertSame(11, $items[0]->id, 'Hydriertes Item trägt erwartete ID');
        $qListScoped = end($captured->queries);
        $this->assertTrue(str_contains($qListScoped['sql'], 'LIMIT 500 OFFSET 0'), 'Limit wird auf 500 und negativer Offset auf 0 geclampt');
        $this->assertTrue(str_contains($qListScoped['sql'], 'wq.status = :status'), 'Statusfilter wird parametrisiert angehängt');
        $this->assertTrue(str_contains($qListScoped['sql'], 'ws.filter_service_center_id IS NULL OR ws.filter_service_center_id IN (:qsc_0, :qsc_1)'), 'SC-Isolation dedupliziert IDs mit eindeutigen PDO-Parametern');
        $this->assertSame([':status' => 'failed', ':qsc_0' => 10, ':qsc_1' => 20], $qListScoped['params'], 'Parameter-Array stimmt exakt mit Status- & SC-Filter überein');

        // 2. countQueueItems nutzt exakt dieselbe Status- & Service-Center-Isolation
        $captured->nextColumn = 5;
        $this->assertSame(5, $repo->countQueueItems('failed', [10, 20]), 'Gefiltertes countQueueItems liefert 5');
        $qCountScoped = end($captured->queries);
        $this->assertTrue(str_contains($qCountScoped['sql'], 'wq.status = :status'), 'countQueueItems filtert nach Status');
        $this->assertTrue(str_contains($qCountScoped['sql'], 'ws.filter_service_center_id IN (:qsc_0, :qsc_1)'), 'countQueueItems wendet dieselbe SC-Isolation an');
        $this->assertSame([':status' => 'failed', ':qsc_0' => 10, ':qsc_1' => 20], $qCountScoped['params'], 'countQueueItems bindet identische Filterparameter');

        // 3. Leere SC-Liste (kein Zugriff auf vertrauliche SC-Hooks, nur globale NULL-Hooks) + echter Seiten-Offset
        $captured->nextRows = [];
        $repo->findRecentQueueItems(25, null, [], 50);
        $qGlobalOnly = end($captured->queries);
        $this->assertTrue(str_contains($qGlobalOnly['sql'], 'ws.filter_service_center_id IS NULL'), 'Leere SC-Liste beschränkt auf globale Hooks');
        $this->assertTrue(str_contains($qGlobalOnly['sql'], 'LIMIT 25 OFFSET 50'), 'findRecentQueueItems setzt LIMIT 25 OFFSET 50 für Seite 3');
        $this->assertSame([], $qGlobalOnly['params'], 'Leere SC-Liste ohne Status bindet keine Parameter');
    }

    private function testWave1To3ControllersAndViewsWiring(): void
    {
        // Echte SQL-Paginierung in OrderController & WebhookController
        $orderCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/OrderController.php');
        $this->assertTrue(str_contains($orderCtrl, 'countChanges('), 'OrderController nutzt echtes SQL-COUNT für Changes');
        $this->assertTrue(str_contains($orderCtrl, 'countQueueItems('), 'OrderController nutzt echtes SQL-COUNT für Provisioning-Queue');

        $webhookCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/Admin/WebhookController.php');
        $this->assertTrue(str_contains($webhookCtrl, 'countQueueItems('), 'WebhookController nutzt echtes SQL-COUNT für Webhook-Queue');
        $this->assertTrue(str_contains($webhookCtrl, '$queuePagination->offset()'), 'WebhookController übergibt SQL-Offset');

        // Unabhängige Mehr-Tabellen-Paginierung in CertificationController
        $certCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/Irm/CertificationController.php');
        $this->assertTrue(
            str_contains($certCtrl, "'conform_page'") && str_contains($certCtrl, "'standard_page'"),
            'CertificationController trennt conform_page und standard_page'
        );

        // Neue Stufe-1-Einzel-Tabellen-Views nutzen Desktop-Viewport-Rahmen + Auto (F-102 + F-129)
        $newViewportViews = [
            'views/data/templates_import.php',
            'views/data/templates_export.php',
            'views/irm/provisioning_connectors.php',
            'views/procurement/reporting_blueprint.php',
            'views/admin/categories/index.php',
            'views/admin/macros/index.php',
            'views/admin/canned_responses/index.php',
            'views/admin/templates/index.php',
            'views/admin/mail_accounts/index.php',
            'views/admin/cmdb_api_keys.php',
            'views/admin/cmdb_external/index.php',
            'views/admin/cmdb_templates/index.php',
            'views/admin/procurement_blueprints/index.php',
        ];
        foreach ($newViewportViews as $relView) {
            $src = (string) file_get_contents($this->rootDir . '/' . $relView);
            $this->assertTrue(
                str_contains($src, 'table_viewport_class(') && str_contains($src, 'table_viewport_attrs('),
                "{$relView} aktiviert Desktop-Viewport-Rahmen & Auto"
            );
        }

        // Clientseitig gefilterte Stufe-2-Tabellen aktivieren Live-Zähler
        foreach ([
            'views/admin/service_centers/index.php',
            'views/admin/settings/system.php',
            'views/irm/positions_show.php',
        ] as $liveView) {
            $src = (string) file_get_contents($this->rootDir . '/' . $liveView);
            $this->assertTrue(
                str_contains($src, '$tableFooterLiveCount = true;'),
                "{$liveView} aktiviert Live-Zähler für clientseitige Filterung"
            );
        }

        // Collapsible <details>-Tabellen kapseln in .table-fs-subpanel (nie data-table-fullscreen-card direkt auf <details>)
        foreach ([
            'views/cmdb/show.php',
            'views/changes/show.php',
            'views/tickets/show.php',
            'views/admin/vulnerabilities/index.php',
        ] as $detailsView) {
            $src = (string) file_get_contents($this->rootDir . '/' . $detailsView);
            $this->assertTrue(str_contains($src, 'class="table-fs-subpanel'), "{$detailsView} nutzt .table-fs-subpanel");
            $this->assertSame(
                0,
                preg_match('/<details\b[^>]*data-table-fullscreen-card=/i', $src),
                "{$detailsView} setzt data-table-fullscreen-card niemals direkt auf <details>"
            );
        }
    }

    private function testFrontendAssetsAndI18nParity(): void
    {
        $appJs = (string) file_get_contents($this->rootDir . '/public/assets/js/app.js');
        $this->assertTrue(str_contains($appJs, '[data-table-footer-bar="true"]'), 'app.js lädt table_viewport.js für Stufe-2-Fußleisten');

        $vpJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/table_viewport.js');
        $this->assertTrue(str_contains($vpJs, 'data-table-footer-bar'), 'table_viewport.js unterstützt data-table-footer-bar');
        $this->assertTrue(str_contains($vpJs, 'MutationObserver'), 'table_viewport.js beobachtet DOM-Filteränderungen für Live-Zähler');
        $this->assertTrue(str_contains($vpJs, 'serviceanker:table-filtered'), 'table_viewport.js hört auf serviceanker:table-filtered');
        $this->assertTrue(str_contains($vpJs, 'isRowFilteredHidden'), 'table_viewport.js prüft explizite Filter-Ausblendung statt offsetParent');
        $this->assertFalse(str_contains($vpJs, '.innerHTML'), 'table_viewport.js bleibt frei von innerHTML');

        $css = (string) file_get_contents($this->rootDir . '/public/assets/css/components.css');
        $this->assertTrue(str_contains($css, '.table-pagination-bar.table-footer-bar'), 'components.css stylt .table-footer-bar mobil horizontal');
        $this->assertTrue(str_contains($css, '.table-fs-subpanel'), 'components.css stylt .table-fs-subpanel');
        $this->assertTrue(str_contains($css, '.table-fullscreen-toggle-btn'), 'components.css blendet Vollbild-Buttons im Druck aus');

        // i18n-Parität DE & EN
        $prevLocale = LocaleContext::current();
        try {
            foreach (['de', 'en'] as $loc) {
                LocaleContext::set($loc);
                foreach ([
                    'common.table_footer.count_one',
                    'common.table_footer.count',
                    'common.table_footer.filtered_count',
                ] as $key) {
                    $val = Translator::trans($key);
                    $this->assertTrue($val !== '' && $val !== $key, "{$loc}: Key {$key} vorhanden");
                }
            }

            $jsDe = LocaleRegistry::loadDomain('de', 'js');
            $jsEn = LocaleRegistry::loadDomain('en', 'js');
            $this->assertTrue(
                isset($jsDe['table_fullscreen']['items_count_filtered'], $jsEn['table_fullscreen']['items_count_filtered']),
                'js.table_fullscreen.items_count_filtered existiert in DE & EN'
            );
        } finally {
            LocaleContext::set($prevLocale);
        }
    }

    private function testGlobalViewTableCoverageInvariant(): void
    {
        $allowlist = array_flip([
            'views/changes/calendar.php',
            'views/admin/transitions/index.php',
            'views/procurement/_test_matrix.php',
            'views/data/template_form.php',
            'views/data/import_wizard.php',
            'views/admin/procurement_blueprints/form.php',
            'views/profile/index.php',
            'views/admin/user_edit.php',
            'views/dashboard/index.php',
        ]);
        $structuralDeltas = [
            'views/admin/mail/index.php' => 1,
            'views/cmdb/baseline_diff.php' => 1,
        ];

        $iter = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->rootDir . '/views', \FilesystemIterator::SKIP_DOTS)
        );
        $coveredViews = 0;
        foreach ($iter as $fileInfo) {
            if (!$fileInfo instanceof \SplFileInfo || $fileInfo->getExtension() !== 'php') {
                continue;
            }
            $rel = str_replace('\\', '/', substr($fileInfo->getPathname(), strlen($this->rootDir) + 1));
            $src = (string) file_get_contents($fileInfo->getPathname());
            $tableCount = preg_match_all('/<table\b/i', $src);
            if ($tableCount === 0 || isset($allowlist[$rel])) {
                continue;
            }
            $coveredViews++;
            $pagCount = preg_match_all('/partials\/pagination\.php/', $src);
            $ftrCount = preg_match_all('/partials\/table_footer\.php/', $src);
            $delta = $structuralDeltas[$rel] ?? 0;

            $this->assertTrue(
                ($pagCount + $ftrCount + $delta) >= $tableCount,
                "{$rel} deckt alle {$tableCount} Tabellen über pagination.php/table_footer.php ab"
            );
            $this->assertTrue(
                str_contains($src, 'data-table-fullscreen-card="true"') || str_contains($src, 'table_viewport_attrs('),
                "{$rel} markiert Vollbild-/Viewport-Container"
            );
        }

        $this->assertTrue($coveredViews >= 80, "Mindestens 80 Datentabellen-Views vollständig abgedeckt (gefunden: {$coveredViews})");
    }

    private function renderTableFooter(
        int $total,
        string $key,
        ?bool $fullscreen = null,
        ?bool $liveCount = null,
        ?bool $alwaysShow = null,
    ): string {
        $tableFooterTotal = $total;
        $tableFooterKey = $key;
        $tableFooterFullscreen = $fullscreen;
        $tableFooterLiveCount = $liveCount;
        $tableFooterAlwaysShow = $alwaysShow;
        ob_start();
        include $this->rootDir . '/views/partials/table_footer.php';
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
    (new UnifiedTableCoverageTest())->runAll();
}
