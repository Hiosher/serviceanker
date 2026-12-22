<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\QueryNormalizer;
use App\Core\Request;
use App\Core\SystemClock;
use App\DTOs\PaginationDto;
use App\Enums\ChangeCategory;
use App\Enums\ChangePhase;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\IrmQueueStatus;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ContractRepository;
use App\Repositories\ImportJobRepository;
use App\Repositories\IrmRepository;
use App\Repositories\SoftwareLicenseRepository;
use App\Repositories\UserRepository;
use App\Repositories\VulnerabilityAdvisoryRepository;
use App\Repositories\VulnerabilityCampaignRepository;
use App\Repositories\VulnerabilityExceptionRepository;
use App\Repositories\VulnerabilityScannerRepository;
use App\Services\AuditLoggerService;
use App\Services\KnowledgeBaseService;
use PDO;
use PDOStatement;
use RuntimeException;

/**
 * Unit- & Integrations-Testsuite für Feature F-101:
 * Einheitliche serverseitige Tabellen-Paginierung (PaginationDto, Partial, Multi-DBMS SQL & View-Parität).
 */
final class UnifiedTablePaginationTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testPaginationDtoClampingAllowlistAndUrls();
        $this->testPaginationDtoPageNumbersAndEllipsis();
        $this->testPaginationDtoOpenRedirectHardening();
        $this->testPaginationDtoPaginateArray();
        $this->testPaginationPartialRenderingDeAndEn();
        $this->testRepositorySqlCountLimitOffsetAndEscape();
        $this->testAllTargetViewsAndControllersWired();

        echo "✅ [OK] UnifiedTablePaginationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testPaginationDtoClampingAllowlistAndUrls(): void
    {
        $oldGet = $_GET;
        $oldPost = $_POST;

        try {
            // Ungültiges per_page fällt fail-closed auf Default (25) zurück; page wird auf max. totalPages geklemmt
            $_GET = ['page' => '99', 'per_page' => '999', 'q' => 'patch'];
            $_POST = [];
            $req = new Request();

            $dto = PaginationDto::fromRequest(
                request:     $req,
                totalItems:  60,
                basePath:    '/changes',
                queryParams: ['q' => 'patch', 'phase' => 'scheduled', 'empty' => '', 'null_val' => null, 'page' => '99'],
            );

            $this->assertSame(25, $dto->perPage, 'Ungültiges per_page fällt auf 25 zurück');
            $this->assertSame(3, $dto->totalPages(), '60 Einträge bei 25/Seite ergeben 3 Seiten');
            $this->assertSame(3, $dto->page, 'page=99 wird auf letzte Seite (3) geklemmt');
            $this->assertSame(50, $dto->offset(), 'Offset für Seite 3 bei 25/Seite ist 50');
            $this->assertSame(51, $dto->rangeStart(), 'rangeStart auf Seite 3 ist 51');
            $this->assertSame(60, $dto->rangeEnd(10), 'rangeEnd auf Seite 3 mit 10 Zeilen ist 60');
            $this->assertTrue($dto->hasPrevious(), 'Seite 3 hat vorherige Seite');
            $this->assertFalse($dto->hasNext(), 'Seite 3 hat keine nächste Seite');
            $this->assertTrue($dto->shouldShowBar(), 'Leiste wird bei > 0 Einträgen angezeigt');

            // URL-Generierung erhält Filter, lässt page=1 und Default-per_page weg
            $this->assertSame('/changes?q=patch&phase=scheduled', $dto->urlForPage(1), 'Seite 1 ohne page-Parameter');
            $this->assertSame('/changes?q=patch&phase=scheduled&page=2', $dto->urlForPage(2), 'Seite 2 mit Filtererhalt');
            $this->assertSame('/changes?q=patch&phase=scheduled&per_page=50', $dto->urlForPerPage(50), 'per_page-Wechsel setzt page auf 1 zurück');
            $this->assertSame('/changes?q=patch&phase=scheduled', $dto->urlForPerPage(25), 'Default-per_page wird aus URL weggelassen');

            // Nicht-Default per_page bleibt beim Seitenwechsel erhalten
            $_GET = ['page' => '2', 'per_page' => '50'];
            $dto50 = PaginationDto::fromRequest(new Request(), 140, '/cmdb', ['type' => 'server']);
            $this->assertSame(50, $dto50->perPage, 'Erlaubtes per_page=50 wird übernommen');
            $this->assertSame(2, $dto50->page, 'Seite 2 aktiv');
            $this->assertSame('/cmdb?type=server&per_page=50&page=3', $dto50->urlForPage(3), 'per_page=50 bleibt beim Blättern erhalten');

            // Custom perPageParam ('limit') wie in /audit & /revisor
            $_GET = ['page' => '2', 'limit' => '250'];
            $auditDto = PaginationDto::fromRequest(
                request:         new Request(),
                totalItems:      600,
                basePath:        '/audit',
                queryParams:     ['entity_type' => 'ticket'],
                defaultPerPage:  100,
                allowedPerPages: [50, 100, 250, 500],
                perPageParam:    'limit',
            );
            $this->assertSame(250, $auditDto->perPage, 'Custom perPageParam limit=250 akzeptiert');
            $this->assertSame('/audit?entity_type=ticket&limit=250&page=3', $auditDto->urlForPage(3), 'Audit-URL nutzt limit-Parameter');
            $this->assertSame('/audit?entity_type=ticket&limit=50', $auditDto->urlForPerPage(50), 'Audit-Wechsel auf limit=50 setzt page zurück');

            // Leerzustand (0 Einträge)
            $emptyDto = PaginationDto::create(5, 25, 0, '/changes');
            $this->assertSame(1, $emptyDto->page, 'Leere Liste klemmt auf Seite 1');
            $this->assertSame(1, $emptyDto->totalPages(), 'Leere Liste hat totalPages=1');
            $this->assertSame(0, $emptyDto->rangeStart(), 'Leere Liste hat rangeStart=0');
            $this->assertSame(0, $emptyDto->rangeEnd(), 'Leere Liste hat rangeEnd=0');
            $this->assertFalse($emptyDto->shouldShowBar(), 'Leere Liste blendet Paginierungsleiste aus');
        } finally {
            $_GET = $oldGet;
            $_POST = $oldPost;
        }
    }

    private function testPaginationDtoPageNumbersAndEllipsis(): void
    {
        $small = PaginationDto::create(3, 25, 120, '/changes'); // 5 Seiten
        $this->assertSame([1, 2, 3, 4, 5], $small->pageNumbers(), 'Bei 5 Seiten keine Ellipsis');

        $mid = PaginationDto::create(6, 25, 300, '/changes'); // 12 Seiten, Seite 6
        $this->assertSame([1, null, 5, 6, 7, null, 12], $mid->pageNumbers(), 'Mittlere Seite zeigt beidseitige Ellipsis');

        $nearStart = PaginationDto::create(3, 25, 300, '/changes'); // 12 Seiten, Seite 3 -> [1,2,3,4,null,12]
        $this->assertSame([1, 2, 3, 4, null, 12], $nearStart->pageNumbers(), 'Keine unnötige Ellipsis vor Seite 2');

        $nearEnd = PaginationDto::create(10, 25, 300, '/changes'); // 12 Seiten, Seite 10 -> [1,null,9,10,11,12]
        $this->assertSame([1, null, 9, 10, 11, 12], $nearEnd->pageNumbers(), 'Keine unnötige Ellipsis vor letzter Seite');
    }

    private function testPaginationDtoOpenRedirectHardening(): void
    {
        $cases = [
            '//evil.example/changes',
            'https://evil.example/changes',
            '/\\evil.example',
            '/%5cevil.example',
            "/changes\r\nLocation: https://evil.example",
            '',
        ];

        foreach ($cases as $badPath) {
            $dto = PaginationDto::create(1, 25, 100, $badPath);
            $this->assertSame('/', $dto->basePath, "Unsicherer basePath '{$badPath}' wird auf '/' normalisiert");
        }

        $withFragment = PaginationDto::create(1, 25, 100, '/admin/mail', ['tab' => 'queue'], fragment: 'queue-table');
        $this->assertSame('/admin/mail?tab=queue&page=2#queue-table', $withFragment->urlForPage(2), 'Gültiges Fragment wird angehängt');

        $badFragment = PaginationDto::create(1, 25, 100, '/admin/mail', [], fragment: 'bad"><script>');
        $this->assertSame('/admin/mail?page=2', $badFragment->urlForPage(2), 'Ungültiges Fragment wird verworfen');
    }

    private function testPaginationDtoPaginateArray(): void
    {
        $oldGet = $_GET;
        $oldPost = $_POST;

        try {
            $all = range(1, 63);
            $_GET = ['page' => '3', 'per_page' => '25'];
            $_POST = [];

            $res = PaginationDto::paginateArray($all, new Request(), '/app-procurement', ['tab' => 'mine']);
            $this->assertSame(range(51, 63), $res['items'], 'paginateArray liefert exakten Slice für Seite 3');
            $this->assertSame(63, $res['pagination']->totalItems, 'paginateArray erhält exakte Gesamtanzahl');
            $this->assertSame(3, $res['pagination']->page, 'paginateArray setzt Seite 3');
            $this->assertSame('/app-procurement?tab=mine&page=2', $res['pagination']->urlForPage(2), 'paginateArray erhält Query-Parameter');
        } finally {
            $_GET = $oldGet;
            $_POST = $oldPost;
        }
    }

    private function testPaginationPartialRenderingDeAndEn(): void
    {
        LocaleRegistry::setBaseDir($this->rootDir . '/lang');
        $prevLocale = LocaleContext::current();

        try {
            $pagination = PaginationDto::create(
                requestedPage: 2,
                perPage:       25,
                totalItems:    120,
                basePath:      '/changes',
                queryParams:   ['phase' => 'scheduled', 'q' => 'erp'],
            );
            $paginationItemCount = 25;

            LocaleContext::set('de');
            ob_start();
            require $this->rootDir . '/views/partials/pagination.php';
            $htmlDe = (string) ob_get_clean();

            $this->assertTrue(str_contains($htmlDe, 'class="table-pagination-bar"'), 'Partial rendert .table-pagination-bar');
            $this->assertTrue(str_contains($htmlDe, 'Zeige 26–50 von 120'), 'DE-Bereichsanzeige korrekt formatiert');
            $this->assertTrue(str_contains($htmlDe, 'Pro Seite:'), 'DE-Seitengrößen-Label vorhanden');
            $this->assertTrue(str_contains($htmlDe, 'aria-current="page">2</span>'), 'Aktive Seite trägt aria-current="page"');
            $this->assertTrue(str_contains($htmlDe, 'phase=scheduled&amp;q=erp&amp;page=3'), 'Filter bleiben in Seiten-Links erhalten');
            $this->assertTrue(str_contains($htmlDe, 'phase=scheduled&amp;q=erp&amp;per_page=50'), 'per_page-Link erhält Filter und setzt page zurück');
            $this->assertTrue(str_contains($htmlDe, 'Zurück') && str_contains($htmlDe, 'Weiter'), 'DE Vor/Zurück-Buttons vorhanden');

            LocaleContext::set('en');
            ob_start();
            require $this->rootDir . '/views/partials/pagination.php';
            $htmlEn = (string) ob_get_clean();

            $this->assertTrue(str_contains($htmlEn, 'Showing 26–50 of 120'), 'EN-Bereichsanzeige korrekt formatiert');
            $this->assertTrue(str_contains($htmlEn, 'Per page:'), 'EN-Seitengrößen-Label vorhanden');
            $this->assertTrue(str_contains($htmlEn, 'Previous') && str_contains($htmlEn, 'Next'), 'EN Previous/Next-Buttons vorhanden');

            // Bei 0 Einträgen keine Ausgabe
            $pagination = PaginationDto::create(1, 25, 0, '/changes');
            $paginationItemCount = 0;
            ob_start();
            require $this->rootDir . '/views/partials/pagination.php';
            $emptyHtml = trim((string) ob_get_clean());
            $this->assertSame('', $emptyHtml, 'Partial rendert bei 0 Einträgen nichts');
        } finally {
            LocaleContext::set($prevLocale);
        }
    }

    private function testRepositorySqlCountLimitOffsetAndEscape(): void
    {
        $pdo = new class extends PDO {
            /** @var list<array{sql: string, params: array<string|int, mixed>}> */
            public array $queries = [];
            public int $nextCount = 42;

            public function __construct() {}

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $recorder = $this;
                return new class($recorder, $query) extends PDOStatement {
                    private object $recorder;
                    private string $sql;
                    /** @var array<string|int, mixed> */
                    private array $bound = [];

                    public function __construct(object $recorder, string $sql)
                    {
                        $this->recorder = $recorder;
                        $this->sql = $sql;
                    }

                    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
                    {
                        $this->bound[$param] = $value;
                        return true;
                    }

                    public function execute(?array $params = null): bool
                    {
                        $this->recorder->queries[] = [
                            'sql'    => $this->sql,
                            'params' => $params ?? $this->bound,
                        ];
                        return true;
                    }

                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        return false;
                    }

                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        return [];
                    }

                    public function fetchColumn(int $column = 0): mixed
                    {
                        return $this->recorder->nextCount;
                    }
                };
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                $stmt = $this->prepare($query);
                $stmt->execute([]);
                return $stmt;
            }
        };

        // 1. ChangeManagementRepository: countChanges & listChanges mit OFFSET, ESCAPE '!' & Vertraulichkeit
        $changeRepo = new ChangeManagementRepository($pdo);
        $pdo->queries = [];
        $cnt = $changeRepo->countChanges(
            category:                ChangeCategory::UPDATE,
            phase:                   ChangePhase::SCHEDULED,
            searchQuery:             '100%_erp!v2',
            allowedServiceCenterIds: [1, 3],
            viewerUserId:            7,
        );
        $this->assertSame(42, $cnt, 'ChangeManagementRepository::countChanges liefert Zeilenzahl');
        $countSql = $pdo->queries[0]['sql'] ?? '';
        $countParams = $pdo->queries[0]['params'] ?? [];
        $this->assertTrue(str_contains($countSql, 'SELECT COUNT(*)'), 'countChanges führt SELECT COUNT(*) aus');
        $this->assertTrue(str_contains($countSql, "ESCAPE '!'"), 'countChanges nutzt portables ESCAPE !');
        $this->assertSame('%100!%!_erp!!v2%', $countParams[':sq1'] ?? null, 'countChanges maskiert !, % und _');
        $this->assertTrue(str_contains($countSql, 'service_center_id'), 'countChanges isoliert vertrauliche Service-Center');

        $pdo->queries = [];
        $changeRepo->listChanges(
            category:                ChangeCategory::UPDATE,
            phase:                   ChangePhase::SCHEDULED,
            searchQuery:             '100%_erp!v2',
            limit:                   25,
            allowedServiceCenterIds: [1, 3],
            viewerUserId:            7,
            offset:                  50,
        );
        $listSql = $pdo->queries[0]['sql'] ?? '';
        $this->assertTrue(str_contains($listSql, 'LIMIT 25 OFFSET 50'), 'listChanges nutzt LIMIT 25 OFFSET 50');
        $sqlsrvNormalized = QueryNormalizer::normalize($listSql, 'sqlsrv');
        $this->assertTrue(
            str_contains($sqlsrvNormalized, 'OFFSET 50 ROWS FETCH NEXT 25 ROWS ONLY'),
            'Change-SQL normalisiert portabel für MS SQL Server'
        );

        // 2. CmdbRepository: countAll & findPaged
        $cmdbRepo = new CmdbRepository($pdo);
        $pdo->queries = [];
        $this->assertSame(42, $cmdbRepo->countAll(CiType::SERVER, CiStatus::OPERATIONAL, 'srv_01%'), 'CmdbRepository::countAll liefert Zeilenzahl');
        $this->assertTrue(str_contains($pdo->queries[0]['sql'], "ESCAPE '!'"), 'CmdbRepository::countAll nutzt ESCAPE !');
        $this->assertSame('%srv!_01!%%', $pdo->queries[0]['params'][':search1'] ?? null, 'CmdbRepository maskiert _ und %');

        $pdo->queries = [];
        $cmdbRepo->findPaged(CiType::SERVER, CiStatus::OPERATIONAL, 'srv_01%', 25, 75);
        $this->assertTrue(str_contains($pdo->queries[0]['sql'], 'LIMIT 25 OFFSET 75'), 'CmdbRepository::findPaged nutzt LIMIT/OFFSET');

        // 3. UserRepository: countByFilters & findByFilters
        $userRepo = new UserRepository($pdo);
        $pdo->queries = [];
        $this->assertSame(42, $userRepo->countByFilters(true, 2, 'ldap', 'max_100%'), 'UserRepository::countByFilters liefert Zeilenzahl');
        $this->assertTrue(str_contains($pdo->queries[0]['sql'], "ESCAPE '!'"), 'UserRepository::countByFilters nutzt ESCAPE !');
        $pdo->queries = [];
        $userRepo->findByFilters(true, 2, 'ldap', 'max_100%', 50, 100);
        $this->assertTrue(str_contains($pdo->queries[0]['sql'], 'LIMIT 50 OFFSET 100'), 'UserRepository::findByFilters nutzt LIMIT/OFFSET');

        // 4. ContractRepository & SoftwareLicenseRepository
        $contractRepo = new ContractRepository($pdo);
        $pdo->queries = [];
        $this->assertSame(42, $contractRepo->countAll(ContractStatus::ACTIVE, ContractType::MAINTENANCE, 'sap'), 'ContractRepository::countAll funktioniert');
        $contractRepo->findAll(ContractStatus::ACTIVE, ContractType::MAINTENANCE, 'sap', 25, 25);
        $this->assertTrue(str_contains($pdo->queries[1]['sql'], 'LIMIT 25 OFFSET 25'), 'ContractRepository::findAll nutzt LIMIT/OFFSET');

        $licenseRepo = new SoftwareLicenseRepository($pdo);
        $pdo->queries = [];
        $this->assertSame(42, $licenseRepo->countAll('office'), 'SoftwareLicenseRepository::countAll funktioniert');
        $licenseRepo->findAll('office', 25, 50);
        $this->assertTrue(str_contains($pdo->queries[1]['sql'], 'LIMIT 25 OFFSET 50'), 'SoftwareLicenseRepository::findAll nutzt LIMIT/OFFSET');

        // 5. KnowledgeBaseService & ImportJobRepository
        $clock = new SystemClock();
        $kbService = new KnowledgeBaseService($pdo, new AuditLoggerService(new AuditLogRepository($pdo), $clock), $clock);
        $pdo->queries = [];
        $this->assertSame(42, $kbService->countArticles('Netzwerk & VPN', true), 'KnowledgeBaseService::countArticles funktioniert');
        $this->assertSame(42, $kbService->countSearchArticles('VPN 2FA', null, false), 'KnowledgeBaseService::countSearchArticles funktioniert');
        $kbService->searchArticles('VPN 2FA', null, false, 25, 25);
        $this->assertTrue(str_contains($pdo->queries[2]['sql'], 'LIMIT 25 OFFSET 25'), 'KnowledgeBaseService::searchArticles nutzt LIMIT/OFFSET');

        $jobRepo = new ImportJobRepository($pdo);
        $pdo->queries = [];
        $this->assertSame(42, $jobRepo->countAll('cmdb'), 'ImportJobRepository::countAll funktioniert');
        $jobRepo->findAll('cmdb', 25, 50);
        $this->assertTrue(str_contains($pdo->queries[1]['sql'], 'LIMIT 25 OFFSET 50'), 'ImportJobRepository::findAll nutzt LIMIT/OFFSET');

        // 6. IrmRepository
        $irmRepo = new IrmRepository($pdo);
        $pdo->queries = [];
        $this->assertSame(42, $irmRepo->countQueueItems(IrmQueueStatus::FAILED), 'IrmRepository::countQueueItems funktioniert');
        $irmRepo->findAllQueueItems(IrmQueueStatus::FAILED, 25, 50);
        $this->assertTrue(str_contains($pdo->queries[1]['sql'], 'LIMIT 25 OFFSET 50'), 'IrmRepository::findAllQueueItems nutzt LIMIT/OFFSET');
        $this->assertSame(42, $irmRepo->countPositions(false), 'IrmRepository::countPositions funktioniert');
        $this->assertSame(42, $irmRepo->countAllEntitlements(false), 'IrmRepository::countAllEntitlements funktioniert');
        $this->assertSame(42, $irmRepo->countEntitlementsByCiId(5, false), 'IrmRepository::countEntitlementsByCiId funktioniert');

        // 7. Vulnerability Sub-List Repositories (fail-closed bei leerem allowedServiceCenterIds = [])
        $campRepo = new VulnerabilityCampaignRepository($pdo);
        $this->assertSame(0, $campRepo->countAllCampaigns([]), 'countAllCampaigns ist fail-closed bei leerem SC-Scope');
        $pdo->queries = [];
        $this->assertSame(42, $campRepo->countAllCampaigns([1]), 'countAllCampaigns zählt im SC-Scope');
        $campRepo->findAllCampaigns([1], 25, 25);
        $this->assertTrue(str_contains($pdo->queries[1]['sql'], 'LIMIT 25 OFFSET 25'), 'findAllCampaigns nutzt LIMIT/OFFSET');

        $excRepo = new VulnerabilityExceptionRepository($pdo);
        $this->assertSame(0, $excRepo->countAllScoped('pending', []), 'countAllScoped ist fail-closed bei leerem SC-Scope');
        $pdo->queries = [];
        $this->assertSame(42, $excRepo->countAllScoped('pending', [1]), 'countAllScoped zählt im SC-Scope');
        $excRepo->findAllScoped('pending', [1], 25, 50);
        $this->assertTrue(str_contains($pdo->queries[1]['sql'], 'LIMIT 25 OFFSET 50'), 'findAllScoped nutzt LIMIT/OFFSET');

        $scanRepo = new VulnerabilityScannerRepository($pdo);
        $this->assertSame(0, $scanRepo->countScanRuns([]), 'countScanRuns ist fail-closed bei leerem SC-Scope');
        $this->assertSame(0, $scanRepo->countUnmatchedHosts('pending', []), 'countUnmatchedHosts ist fail-closed bei leerem SC-Scope');
        $pdo->queries = [];
        $scanRepo->findRecentScanRuns([1], 25, 25);
        $this->assertTrue(str_contains($pdo->queries[0]['sql'], 'LIMIT 25 OFFSET 25'), 'findRecentScanRuns nutzt LIMIT/OFFSET');
        $pdo->queries = [];
        $scanRepo->findUnmatchedHosts('pending', [1], 25, 50);
        $this->assertTrue(str_contains($pdo->queries[0]['sql'], 'LIMIT 25 OFFSET 50'), 'findUnmatchedHosts nutzt LIMIT/OFFSET');

        $advRepo = new VulnerabilityAdvisoryRepository($pdo);
        $pdo->queries = [];
        $this->assertSame(42, $advRepo->countNotAffectedInRange(), 'countNotAffectedInRange zählt Nicht-betroffen-Advisories');
        $advRepo->findNotAffectedInRange(null, null, 10, 20);
        $this->assertTrue(str_contains($pdo->queries[1]['sql'], 'LIMIT 10 OFFSET 20'), 'findNotAffectedInRange nutzt LIMIT/OFFSET');
    }

    private function testAllTargetViewsAndControllersWired(): void
    {
        $expectedViews = [
            'views/changes/index.php',
            'views/cmdb/index.php',
            'views/cmdb/baselines.php',
            'views/cmdb/drifts.php',
            'views/admin/users.php',
            'views/procurement/index.php',
            'views/contracts/index.php',
            'views/licenses/index.php',
            'views/data/history.php',
            'views/kb/index.php',
            'views/irm/queue_index.php',
            'views/irm/positions_index.php',
            'views/irm/entitlements_index.php',
            'views/irm/actual_entitlements_index.php',
            'views/irm/certification_index.php',
            'views/tickets/index.php',
            'views/problems/index.php',
            'views/major_incidents/index.php',
            'views/audit/index.php',
            'views/revisor/index.php',
            'views/admin/mail/index.php',
            'views/admin/csat/index.php',
            'views/vulnerabilities/index.php',
            'views/vulnerabilities/triage.php',
            'views/vulnerabilities/campaigns.php',
            'views/vulnerabilities/exceptions.php',
            'views/vulnerabilities/shadow_it.php',
            'views/vulnerabilities/imports.php',
            'views/vulnerabilities/reports.php',
        ];

        foreach ($expectedViews as $relView) {
            $content = (string) file_get_contents($this->rootDir . '/' . $relView);
            $this->assertTrue(
                str_contains($content, "partials/pagination.php"),
                "{$relView} bindet das zentrale Paginierungs-Partial ein"
            );
            $this->assertFalse(
                str_contains($content, 'adm-mail-pagination') || str_contains($content, 'adm-csat-pagination'),
                "{$relView} enthält keine veralteten modul-spezifischen Paginierungs-Klassen"
            );
        }

        // Spezifische Regressionsprüfungen
        $changeCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/ChangeController.php');
        $this->assertFalse(str_contains($changeCtrl, 'limit:                   150'), 'ChangeController::index hat kein hartes 150er-Limit mehr');
        $this->assertTrue(str_contains($changeCtrl, 'countChanges('), 'ChangeController::index zählt Gesamtmenge über countChanges()');

        $miCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/MajorIncidentController.php');
        $this->assertTrue(str_contains($miCtrl, 'PaginationDto::paginateArray('), 'MajorIncidentController nutzt ACL-sicheres paginateArray()');
        $this->assertFalse(str_contains($miCtrl, 'count($incidents) < $totalCount'), 'MajorIncidentController enthält fehlerhafte TotalCount-Überschreibung nicht mehr');

        $posView = (string) file_get_contents($this->rootDir . '/views/irm/positions_index.php');
        $this->assertTrue(str_contains($posView, '$allPositions ?? $positions'), 'Stellen-Vorgesetzten-Dropdown behält alle Stellen trotz Tabellen-Paginierung');

        $css = (string) file_get_contents($this->rootDir . '/public/assets/css/components.css');
        $this->assertTrue(str_contains($css, '.table-pagination-bar') && str_contains($css, '.table-pagination-num'), 'components.css definiert einheitliche Paginierungs-Klassen');
        $this->assertFalse(str_contains($css, '.adm-mail-pagination') || str_contains($css, '.adm-csat-pagination'), 'Veraltete Paginierungs-CSS-Duplikate wurden entfernt');

        // /vulnerabilities/reports: alle 5 Tabellen mit eigenen Ankern und 5 Partial-Einbindungen ohne doppelte IDs
        $reportsView = (string) file_get_contents($this->rootDir . '/views/vulnerabilities/reports.php');
        $this->assertSame(5, substr_count($reportsView, "partials/pagination.php"), 'views/vulnerabilities/reports.php paginiert alle 5 Report-Tabellen');
        foreach (['report-trend-table', 'report-top-cves', 'report-not-affected', 'report-exceptions', 'report-exclusions'] as $anchorId) {
            $this->assertSame(1, substr_count($reportsView, 'id="' . $anchorId . '"'), "Anker #{$anchorId} existiert genau einmal in reports.php");
        }
        $multiTableDto = PaginationDto::create(
            requestedPage:   2,
            perPage:         25,
            totalItems:      60,
            basePath:        '/vulnerabilities/reports',
            queryParams:     ['trend_days' => '365', 'top_page' => '2', 'exc_page' => '3', 'exc_per_page' => '25'],
            defaultPerPage:  10,
            allowedPerPages: [10, 25, 50],
            pageParam:       'exc_page',
            perPageParam:    'exc_per_page',
            fragment:        'report-exceptions',
        );
        $this->assertSame(
            '/vulnerabilities/reports?trend_days=365&top_page=2&exc_per_page=25&exc_page=3#report-exceptions',
            $multiTableDto->urlForPage(3),
            'Mehr-Tabellen-Paginierung erhält Parameter anderer Tabellen sowie Sprunganker'
        );
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                "Assertion fehlgeschlagen (%s): Erwartet %s, erhalten %s",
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

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion fehlgeschlagen (erwartet false): {$message}");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new UnifiedTablePaginationTest())->runAll();
}
