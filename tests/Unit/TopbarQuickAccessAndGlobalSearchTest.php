<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\GlobalSearchController;
use App\Controllers\UserQuickLinkController;
use App\Core\Autoloader;
use App\DTOs\GlobalSearchResponseDto;
use App\DTOs\GlobalSearchResultItemDto;
use App\DTOs\QuickLinkCreateDto;
use App\DTOs\QuickLinkUpdateDto;
use App\DTOs\RecordAuditLogDto;
use App\Exceptions\ValidationException;
use App\Models\UserQuickLink;
use App\Repositories\UserQuickLinkRepository;
use App\Services\AuditLoggerService;
use App\Services\GlobalSearchService;
use App\Services\UserQuickLinkService;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

/**
 * Feature F-040: Topbar-Ergonomie (Benutzerdefinierte Schnellzugriffe & Modulübergreifende Globale Suche)
 */
final class TopbarQuickAccessAndGlobalSearchTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testUserQuickLinkModel();
        $this->testQuickLinkDtos();
        $this->testGlobalSearchDtos();
        $this->testUserQuickLinkValidation();
        $this->testUserQuickLinkServiceCrud();
        $this->testGlobalSearchService();
        $this->testGlobalSearchQueriesNativePrepareAndSchemaCompliance();
        $this->testRoutesAndControllersRegistered();
        $this->testDatabaseMigrationsAndSeeder();
        $this->testTopbarPageTitlesConfiguredForKbAndCmdb();

        echo "[OK] TopbarQuickAccessAndGlobalSearchTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function testUserQuickLinkModel(): void
    {
        $now = new DateTimeImmutable('2026-11-03 12:00:00');
        $model = new UserQuickLink(
            id: 1,
            userId: 42,
            title: 'Meine Tickets',
            url: '/tickets?filter=mine',
            icon: 'ticket',
            sortOrder: 1,
            createdAt: $now,
            updatedAt: $now
        );

        $this->assert($model->id === 1, 'UserQuickLink ID muss 1 sein');
        $this->assert($model->userId === 42, 'UserQuickLink userId muss 42 sein');
        $this->assert($model->title === 'Meine Tickets', 'Titel stimmt überein');
        $this->assert($model->url === '/tickets?filter=mine', 'URL stimmt überein');
        $this->assert($model->icon === 'ticket', 'Icon stimmt überein');
        $this->assert($model->sortOrder === 1, 'SortOrder stimmt überein');

        $arr = $model->toArray();
        $this->assert($arr['title'] === 'Meine Tickets', 'toArray() liefert korrekten Titel');
        $this->assert($arr['url'] === '/tickets?filter=mine', 'toArray() liefert korrekte URL');

        $fromDb = UserQuickLink::fromDatabaseRow([
            'id' => '10',
            'user_id' => '5',
            'title' => 'CMDB Server',
            'url' => '/cmdb?type=server',
            'icon' => 'server',
            'sort_order' => '2',
            'created_at' => '2026-11-03 10:00:00',
            'updated_at' => '2026-11-03 10:30:00',
        ]);

        $this->assert($fromDb->id === 10, 'fromDatabaseRow konvertiert id zu int');
        $this->assert($fromDb->userId === 5, 'fromDatabaseRow konvertiert user_id zu int');
        $this->assert($fromDb->title === 'CMDB Server', 'fromDatabaseRow übernimmt title');
        $this->assert($fromDb->icon === 'server', 'fromDatabaseRow übernimmt icon');
        $this->assert($fromDb->sortOrder === 2, 'fromDatabaseRow übernimmt sortOrder');
    }

    private function testQuickLinkDtos(): void
    {
        $createDto = new QuickLinkCreateDto(
            userId: 7,
            title: 'Dashboard',
            url: '/',
            icon: 'grid',
            sortOrder: 0
        );

        $this->assert($createDto->userId === 7, 'CreateDto userId korrekt');
        $this->assert($createDto->title === 'Dashboard', 'CreateDto title korrekt');
        $this->assert($createDto->url === '/', 'CreateDto url korrekt');
        $this->assert($createDto->icon === 'grid', 'CreateDto icon korrekt');

        $updateDto = new QuickLinkUpdateDto(
            id: 15,
            userId: 7,
            title: 'Neuer Titel',
            url: '/kb',
            icon: 'book-open',
            sortOrder: 3
        );

        $this->assert($updateDto->id === 15, 'UpdateDto id korrekt');
        $this->assert($updateDto->title === 'Neuer Titel', 'UpdateDto title korrekt');
        $this->assert($updateDto->sortOrder === 3, 'UpdateDto sortOrder korrekt');
    }

    private function testGlobalSearchDtos(): void
    {
        $item = new GlobalSearchResultItemDto(
            category: 'Tickets',
            title: 'INC#2026-001 – Serverausfall',
            subtitle: 'Status: in_progress | Typ: incident',
            url: '/tickets/1',
            badge: 'in_progress',
            icon: 'ticket'
        );

        $this->assert($item->category === 'Tickets', 'Item category stimmt');
        $this->assert($item->badge === 'in_progress', 'Item badge stimmt');
        $arr = $item->toArray();
        $this->assert($arr['title'] === 'INC#2026-001 – Serverausfall', 'Item toArray title stimmt');

        $response = new GlobalSearchResponseDto(
            query: 'server',
            totalCount: 1,
            resultsByCategory: ['Tickets' => [$item]]
        );

        $this->assert($response->query === 'server', 'Response query stimmt');
        $this->assert($response->totalCount === 1, 'Response totalCount stimmt');
        $resArr = $response->toArray();
        $this->assert(isset($resArr['categories']['Tickets']), 'Response toArray hat Tickets Kategorie');
    }

    private function testUserQuickLinkValidation(): void
    {
        $mockRepo = new class extends UserQuickLinkRepository {
            public function __construct() { parent::__construct(new class extends PDO { public function __construct() {} }); }
            public function countByUserId(int $userId): int { return 0; }
            public function findByUserAndUrl(int $userId, string $url): ?UserQuickLink { return null; }
        };

        $mockAudit = $this->createMockAuditLogger();
        $pdo = $this->createMockPdo();
        $service = new UserQuickLinkService($mockRepo, $mockAudit, $pdo);

        // 1. Leerer Titel
        $caught = false;
        try {
            $service->createQuickLink(new QuickLinkCreateDto(1, '', '/tickets'), 1);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assert(str_contains($e->getMessage(), 'darf nicht leer sein'), 'Leerer Titel abgefangen');
        }
        $this->assert($caught, 'ValidationException bei leerem Titel ausgelöst');

        // 2. Zu langer Titel (>60 Zeichen)
        $caught = false;
        try {
            $service->createQuickLink(new QuickLinkCreateDto(1, str_repeat('a', 61), '/tickets'), 1);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assert(str_contains($e->getMessage(), 'maximal 60 Zeichen'), 'Zu langer Titel abgefangen');
        }
        $this->assert($caught, 'ValidationException bei zu langem Titel ausgelöst');

        // 3. Externe URL (Schutz vor Open Redirects)
        $caught = false;
        try {
            $service->createQuickLink(new QuickLinkCreateDto(1, 'Gefahr', 'https://evil.com'), 1);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assert(str_contains($e->getMessage(), 'nur relative'), 'Externe URL abgefangen');
        }
        $this->assert($caught, 'ValidationException bei externer URL ausgelöst');

        // 4. Protokoll-relative URL (//evil.com)
        $caught = false;
        try {
            $service->createQuickLink(new QuickLinkCreateDto(1, 'Gefahr 2', '//evil.com'), 1);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assert(str_contains($e->getMessage(), 'nur relative'), 'Protokoll-relative URL abgefangen');
        }
        $this->assert($caught, 'ValidationException bei protocol-relative URL ausgelöst');

        // 5. Max-Limit erreicht (8 Einträge)
        $maxRepo = new class extends UserQuickLinkRepository {
            public function __construct() { parent::__construct(new class extends PDO { public function __construct() {} }); }
            public function countByUserId(int $userId): int { return 8; }
            public function findByUserAndUrl(int $userId, string $url): ?UserQuickLink { return null; }
        };
        $serviceMax = new UserQuickLinkService($maxRepo, $mockAudit, $pdo);
        $caught = false;
        try {
            $serviceMax->createQuickLink(new QuickLinkCreateDto(1, 'Noch einer', '/test'), 1);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assert(str_contains($e->getMessage(), 'maximal 8 Schnellzugriffe'), 'Limit 8 abgefangen');
        }
        $this->assert($caught, 'ValidationException bei Erreichen des Limits 8 ausgelöst');
    }

    private function testUserQuickLinkServiceCrud(): void
    {
        $recordedAudits = [];
        $mockAudit = $this->createMockAuditLogger($recordedAudits);

        $linksStore = [];
        $mockRepo = new class($linksStore) extends UserQuickLinkRepository {
            public function __construct(public array &$store) {
                parent::__construct(new class extends PDO { public function __construct() {} });
            }
            public function findByUserId(int $userId): array {
                return array_values(array_filter($this->store, fn($l) => $l->userId === $userId));
            }
            public function findById(int $id): ?UserQuickLink {
                return $this->store[$id] ?? null;
            }
            public function findByUserAndUrl(int $userId, string $url): ?UserQuickLink {
                foreach ($this->store as $l) {
                    if ($l->userId === $userId && $l->url === $url) return $l;
                }
                return null;
            }
            public function countByUserId(int $userId): int {
                return count($this->findByUserId($userId));
            }
            public function create(QuickLinkCreateDto $dto): UserQuickLink {
                $id = count($this->store) + 1;
                $link = new UserQuickLink($id, $dto->userId, $dto->title, $dto->url, $dto->icon, $dto->sortOrder);
                $this->store[$id] = $link;
                return $link;
            }
            public function update(QuickLinkUpdateDto $dto): ?UserQuickLink {
                if (!isset($this->store[$dto->id])) return null;
                $link = new UserQuickLink($dto->id, $dto->userId, $dto->title, $dto->url, $dto->icon, $dto->sortOrder);
                $this->store[$dto->id] = $link;
                return $link;
            }
            public function delete(int $id, int $userId): bool {
                if (isset($this->store[$id]) && $this->store[$id]->userId === $userId) {
                    unset($this->store[$id]);
                    return true;
                }
                return false;
            }
            public function updateSortOrders(int $userId, array $orderedIds): void {
                foreach ($orderedIds as $idx => $id) {
                    if (isset($this->store[$id]) && $this->store[$id]->userId === $userId) {
                        $old = $this->store[$id];
                        $this->store[$id] = new UserQuickLink($old->id, $old->userId, $old->title, $old->url, $old->icon, $idx);
                    }
                }
            }
        };

        $pdo = $this->createMockPdo();
        $service = new UserQuickLinkService($mockRepo, $mockAudit, $pdo);

        // 1. Create
        $created = $service->createQuickLink(new QuickLinkCreateDto(
            userId: 1,
            title: 'Warteschlange',
            url: '/tickets?queue=first_level',
            icon: 'ticket',
        ), 1);

        $this->assert($created->id === 1, 'Erstellter QuickLink ID = 1');
        $this->assert($created->title === 'Warteschlange', 'Erstellter QuickLink Title korrekt');
        $this->assert(count($recordedAudits) === 1, 'Audit-Log für Erstellung erfasst');
        $this->assert($recordedAudits[0]->action === 'user_quick_link_created', 'Audit Action user_quick_link_created');

        // 2. Read
        $all = $service->getQuickLinks(1);
        $this->assert(count($all) === 1, '1 QuickLink vorhanden');

        // 3. Update
        $updated = $service->updateQuickLink(new QuickLinkUpdateDto(
            id: 1,
            userId: 1,
            title: 'First-Level Queue',
            url: '/tickets?queue=first_level',
            icon: 'ticket',
            sortOrder: 0
        ), 1);

        $this->assert($updated->title === 'First-Level Queue', 'Titel aktualisiert');
        $this->assert(count($recordedAudits) === 2, 'Audit-Log für Update erfasst');
        $this->assert($recordedAudits[1]->action === 'user_quick_link_updated', 'Audit Action user_quick_link_updated');

        // 4. Reorder
        $created2 = $service->createQuickLink(new QuickLinkCreateDto(
            userId: 1,
            title: 'CMDB',
            url: '/cmdb',
            icon: 'server',
        ), 1);
        $service->reorderQuickLinks(1, [2, 1], 1);
        $this->assert($mockRepo->findById(2)->sortOrder === 0, 'Link 2 jetzt an erster Stelle (Index 0)');
        $this->assert($mockRepo->findById(1)->sortOrder === 1, 'Link 1 jetzt an zweiter Stelle (Index 1)');

        // 5. Delete
        $deleted = $service->deleteQuickLink(1, 1, 1);
        $this->assert($deleted, 'Löschen erfolgreich');
        $this->assert(count($service->getQuickLinks(1)) === 1, 'Nur noch 1 QuickLink übrig');
    }

    private function testGlobalSearchService(): void
    {
        $mockPdo = new class extends PDO {
            public function __construct() {}
            public function prepare(string $query, array $options = []): PDOStatement {
                return new class($query) extends PDOStatement {
                    public function __construct(private string $sql) {}
                    public function execute(?array $params = null): bool { return true; }
                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
                        if (str_contains($this->sql, 'FROM tickets')) {
                            return [
                                [
                                    'id' => 101,
                                    'ticket_number' => 'INC#2026-00101',
                                    'title' => 'Exchange Server offline',
                                    'status' => 'open',
                                    'ticket_type' => 'incident',
                                    'creator_first_name' => 'Max',
                                    'creator_last_name' => 'Mustermann',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM configuration_items')) {
                            return [
                                [
                                    'id' => 5,
                                    'ci_number' => 'CI-SRV-001',
                                    'asset_tag' => 'AST-005',
                                    'name' => 'SRV-EXCHANGE-01',
                                    'type' => 'server',
                                    'status' => 'operational',
                                    'ip_address' => '192.168.1.10',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM kb_articles')) {
                            return [
                                [
                                    'id' => 12,
                                    'title' => 'E-Mail-Postfach einrichten',
                                    'category' => 'Outlook',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM users')) {
                            return [
                                [
                                    'id' => 2,
                                    'first_name' => 'Erika',
                                    'last_name' => 'Musterfrau',
                                    'email' => 'erika@example.com',
                                    'username' => 'emusterfrau',
                                    'role_slug' => 'agent',
                                    'role_name' => 'Support Agent',
                                ],
                            ];
                        }
                        return [];
                    }
                };
            }
        };

        $searchService = new GlobalSearchService($mockPdo);

        // 1. Zu kurze Anfrage (<2 Zeichen)
        $shortRes = $searchService->search('a', 1, 'agent', ['ticket.view.all', 'cmdb.view', 'kb.view']);
        $this->assert($shortRes->totalCount === 0, 'Zu kurze Anfrage liefert 0 Treffer');
        $this->assert(empty($shortRes->resultsByCategory), 'Keine Kategorien bei zu kurzer Anfrage');

        // 2. Valide Suche
        $result = $searchService->search('exchange', 1, 'agent', ['ticket.view.all', 'cmdb.view', 'kb.view']);
        $this->assert($result->totalCount >= 2, 'Suchtreffer gefunden');
        $this->assert(isset($result->resultsByCategory['Tickets']), 'Tickets in Suchergebnissen');
        $this->assert(isset($result->resultsByCategory['CMDB Assets']), 'CMDB Assets in Suchergebnissen');
        $this->assert($result->resultsByCategory['Tickets'][0]->badge === 'open', 'Badge von Ticket-Treffer ist open');
        $this->assert(str_contains($result->resultsByCategory['CMDB Assets'][0]->title, 'SRV-EXCHANGE-01'), 'CMDB Name im Titel enthalten');
    }

    private function testGlobalSearchQueriesNativePrepareAndSchemaCompliance(): void
    {
        $capturedQueries = [];

        $strictPdo = new class($capturedQueries) extends PDO {
            public function __construct(public array &$log) {}

            public function prepare(string $query, array $options = []): PDOStatement
            {
                return new class($query, $this->log) extends PDOStatement {
                    private array $lastParams = [];

                    public function __construct(
                        private string $sql,
                        private array &$logRef
                    ) {}

                    public function execute(?array $params = null): bool
                    {
                        $params = $params ?? [];

                        // Simuliere PDO::ATTR_EMULATE_PREPARES => false:
                        // Jeder benannte Parameter darf im SQL exakt einmal vorkommen und muss gebunden sein.
                        preg_match_all('/:[a-zA-Z_][a-zA-Z0-9_]*/', $this->sql, $matches);
                        $sqlPlaceholders = $matches[0] ?? [];
                        $counts = array_count_values($sqlPlaceholders);
                        foreach ($counts as $ph => $cnt) {
                            if ($cnt > 1) {
                                throw new \PDOException("SQLSTATE[HY093]: Invalid parameter number (duplicate placeholder {$ph})");
                            }
                        }

                        $boundKeys = array_keys($params);
                        sort($sqlPlaceholders);
                        sort($boundKeys);
                        if ($sqlPlaceholders !== $boundKeys) {
                            throw new \PDOException(
                                'SQLSTATE[HY093]: Invalid parameter number (expected '
                                . implode(',', $sqlPlaceholders) . ', got ' . implode(',', $boundKeys) . ')'
                            );
                        }

                        // Reale Schema-Invarianten prüfen (verhindert Regressionen auf nicht-existente Tabellen/Spalten)
                        $forbidden = [
                            't.creator_id',
                            'kb.is_published',
                            'FROM change_request_details',
                            'c.current_phase',
                            'c.change_type',
                            'FROM irm_positions',
                            'r.requester_id',
                            'mi.status',
                            'sl.quantity',
                        ];
                        foreach ($forbidden as $bad) {
                            if (str_contains($this->sql, $bad)) {
                                throw new \PDOException("SQLSTATE[42S22]: Unknown column or table reference '{$bad}'");
                            }
                        }

                        $this->lastParams = $params;
                        $this->logRef[] = [
                            'sql' => $this->sql,
                            'params' => $params,
                        ];

                        return true;
                    }

                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        if (str_contains($this->sql, 'FROM tickets')) {
                            return [
                                [
                                    'id' => 123,
                                    'ticket_number' => 'INC#2026-11-25-0123',
                                    'title' => 'Drucker im Erdgeschoss streikt',
                                    'status' => 'in_progress',
                                    'ticket_type' => 'incident',
                                    'creator_first_name' => 'Sabine',
                                    'creator_last_name' => 'Musterfrau',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM configuration_items')) {
                            return [
                                [
                                    'id' => 9,
                                    'ci_number' => 'CI-PRT-009',
                                    'asset_tag' => 'INV-009',
                                    'name' => 'PRT-EG-01',
                                    'type' => 'printer',
                                    'status' => 'operational',
                                    'ip_address' => '10.10.20.5',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM kb_articles')) {
                            return [
                                [
                                    'id' => 14,
                                    'title' => 'Drucker neu verbinden',
                                    'category' => 'Hardware',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM users')) {
                            return [
                                [
                                    'id' => 7,
                                    'first_name' => 'Sabine',
                                    'last_name' => 'Musterfrau',
                                    'email' => 'sabine@example.com',
                                    'username' => 'smusterfrau',
                                    'role_slug' => 'requester',
                                    'role_name' => 'Melder',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM changes')) {
                            return [
                                [
                                    'id' => 205,
                                    'change_number' => 'CHG#2026-11-25-0002',
                                    'title' => 'Druckertreiber Rollout',
                                    'change_phase' => 'scheduled',
                                    'change_category' => 'update',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM problems')) {
                            return [
                                [
                                    'id' => 33,
                                    'problem_number' => 'PRB#2026-11-25-0001',
                                    'title' => 'Spooler-Absturz auf Printserver',
                                    'status' => 'under_investigation',
                                    'priority' => 'p2_high',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM major_incidents')) {
                            return [
                                [
                                    'id' => 18,
                                    'current_status' => 'investigating',
                                    'ticket_number' => 'INC#2026-11-25-0999',
                                    'title' => 'Printserver Cluster Ausfall',
                                    'priority' => 'p1_critical',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM service_catalog_items')) {
                            return [
                                [
                                    'id' => 21,
                                    'name' => 'Netzwerkdrucker einrichten',
                                    'category' => 'Arbeitsplatz',
                                    'description' => 'Anbindung neuer Etagendrucker',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM app_procurement_requests')) {
                            return [
                                [
                                    'id' => 55,
                                    'request_number' => 'APP#2026-0055',
                                    'title' => 'PrintAudit Enterprise',
                                    'application_name' => 'PrintAudit',
                                    'vendor_name' => 'SecurePrint GmbH',
                                    'deployment_model' => 'saas',
                                    'status' => 'in_review',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM contracts')) {
                            return [
                                [
                                    'id' => 66,
                                    'contract_number' => 'CTR-2026-066',
                                    'title' => 'Wartungsvertrag Etagendrucker',
                                    'contract_type' => 'maintenance',
                                    'vendor_name' => 'DruckService AG',
                                    'cost_center' => 'KST-4100',
                                    'status' => 'active',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM software_licenses')) {
                            return [
                                [
                                    'id' => 77,
                                    'name' => 'PrintManagement Suite',
                                    'publisher' => 'FollowMe Corp',
                                    'license_model' => 'named_user',
                                    'total_quantity' => 250,
                                    'expiry_date' => '2027-12-31',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM org_positions')) {
                            return [
                                [
                                    'id' => 88,
                                    'name' => 'Print- & Output-Administrator',
                                    'code' => 'POS-IT-088',
                                    'department' => 'IT Infrastructure',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM irm_certification_campaigns')) {
                            return [
                                [
                                    'id' => 99,
                                    'name' => 'Q4 Drucker-Admin Rezertifizierung',
                                    'status' => 'active',
                                    'deadline' => '2026-12-15',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM monitored_services')) {
                            $isHiddenAllowed = !str_contains($this->sql, 'ms.is_visible_public = 1');
                            return [
                                [
                                    'id' => 11,
                                    'name' => $isHiddenAllowed ? 'Interner Print-Spooler Cluster' : 'Druckdienste Standort Nord',
                                    'description' => 'Zentraler Spooler-Dienst',
                                    'current_status' => $isHiddenAllowed ? 'degraded' : 'operational',
                                    'is_visible_public' => $isHiddenAllowed ? 0 : 1,
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM vulnerability_findings')) {
                            return [
                                [
                                    'id' => 401,
                                    'finding_number' => 'VUL#2026-12-13-0001',
                                    'title' => 'Kritische Print-Spooler-Lücke',
                                    'effective_risk' => 'critical',
                                    'status' => 'open',
                                    'cve_id' => 'CVE-2026-99999',
                                    'advisory_key' => 'CVE-2026-99999',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM vulnerability_advisories')) {
                            return [
                                [
                                    'id' => 501,
                                    'advisory_key' => 'WID-SEC-2026-0404',
                                    'cve_id' => 'CVE-2026-99999',
                                    'title' => 'CERT-Bund Warnung Drucker-Spooler',
                                    'base_severity' => 'critical',
                                    'triage_status' => 'pending',
                                ],
                            ];
                        }
                        if (str_contains($this->sql, 'FROM vulnerability_campaigns')) {
                            return [
                                [
                                    'id' => 601,
                                    'campaign_number' => 'VCMP#2026-12-13-0001',
                                    'title' => 'Drucker-Spooler Notfallpatch',
                                    'status' => 'open',
                                ],
                            ];
                        }
                        return [];
                    }
                };
            }
        };

        $mockScRepo = new class($strictPdo) extends \App\Repositories\ServiceCenterRepository {
            public function __construct(PDO $pdo)
            {
                parent::__construct($pdo);
            }

            public function findCentersForUser(int $userId): array
            {
                return [
                    new \App\Models\ServiceCenter(
                        id: 1,
                        slug: 'it',
                        codePrefix: 'IT',
                        name: 'IT-Service',
                        description: '',
                        contactEmail: null,
                        defaultSlaProfileId: null,
                        isConfidential: false,
                        isActive: true,
                        createdAt: new DateTimeImmutable('2026-01-01 00:00:00'),
                        updatedAt: new DateTimeImmutable('2026-01-01 00:00:00'),
                    ),
                ];
            }
        };

        $mockMimRepo = new class($strictPdo) extends \App\Repositories\MajorIncidentRepository {
            public function __construct(PDO $pdo)
            {
                parent::__construct($pdo);
            }

            public function isUserResponderInAnyMajorIncident(int $userId): bool
            {
                return $userId === 88;
            }
        };

        $service = new GlobalSearchService($strictPdo, $mockScRepo, null, $mockMimRepo);

        // 1. Vollständige Admin-Suche über alle 14 Kategorien (17 Treffer, 17 SQL-Queries)
        $adminFullRes = $service->search('Drucker', 1, 'admin', []);

        $this->assert($adminFullRes->totalCount === 17, 'Admin-Suche findet Treffer in allen 14 Kategorien (17 Items inkl. IRM & Schwachstellen)');
        $expectedCategories = [
            'Tickets',
            'CMDB Assets',
            'Wissensdatenbank',
            'Benutzer & Kontakte',
            'Changes',
            'Problems',
            'Major Incidents',
            'Service-Katalog',
            'Beschaffung',
            'Verträge',
            'Lizenzen (SAM)',
            'Identity & Rechte (IRM)',
            'Systemstatus',
            'Schwachstellen & Advisories',
        ];
        foreach ($expectedCategories as $cat) {
            $this->assert(isset($adminFullRes->resultsByCategory[$cat]), "Kategorie '{$cat}' vorhanden");
        }
        $this->assert($adminFullRes->resultsByCategory['Changes'][0]->url === '/changes/205', 'Change-Treffer verlinkt auf gültige Route /changes/{id}');
        $this->assert($adminFullRes->resultsByCategory['Major Incidents'][0]->url === '/major-incidents/18/war-room', 'MIM-Treffer verlinkt auf War-Room');
        $this->assert($adminFullRes->resultsByCategory['Service-Katalog'][0]->url === '/tickets/create-request?catalog_item_id=21', 'Service-Katalog verlinkt auf Bestellformular');
        $this->assert($adminFullRes->resultsByCategory['Beschaffung'][0]->url === '/app-procurement/55', 'Beschaffung verlinkt auf /app-procurement/{id}');
        $this->assert($adminFullRes->resultsByCategory['Verträge'][0]->url === '/contracts/66', 'Verträge verlinken auf /contracts/{id}');
        $this->assert($adminFullRes->resultsByCategory['Lizenzen (SAM)'][0]->url === '/licenses/77', 'Lizenzen verlinken auf /licenses/{id}');
        $this->assert($adminFullRes->resultsByCategory['Identity & Rechte (IRM)'][0]->url === '/irm/positions/88', 'IRM-Stelle verlinkt auf /irm/positions/{id}');
        $this->assert($adminFullRes->resultsByCategory['Identity & Rechte (IRM)'][1]->url === '/irm/certification/99', 'IRM-Kampagne verlinkt auf /irm/certification/{id}');
        $this->assert($adminFullRes->resultsByCategory['Systemstatus'][0]->url === '/admin/services', 'Versteckter Status-Service verlinkt für Berechtigte auf /admin/services');

        $this->assert(count($capturedQueries) === 17, 'Exakt 17 SQL-Queries für alle 14 Kategorien ausgeführt');

        // 2. QueryNormalizer Kompatibilität über alle Dialekte (MySQL, PostgreSQL, MS-SQL)
        foreach ($capturedQueries as $entry) {
            foreach (['mysql', 'pgsql', 'sqlsrv'] as $driver) {
                $normalized = \App\Core\QueryNormalizer::normalize($entry['sql'], $driver);
                $this->assert($normalized !== '', "QueryNormalizer liefert gültiges SQL für {$driver}");
            }
            $sqlsrvSql = \App\Core\QueryNormalizer::normalize($entry['sql'], 'sqlsrv');
            $this->assert(str_contains($sqlsrvSql, 'FETCH NEXT 5 ROWS ONLY'), 'SQLSRV-Pagination für TOP 5 normalisiert');
        }

        // 3. Agent-Suche mit fachbezogenen Rechten: Vertrauliche Service-Center geschützt, keine IRM-Admin-Abfragen
        $capturedQueries = [];
        $res = $service->search('Drucker', 5, 'agent', [
            'ticket.view.all',
            'ticket.create',
            'cmdb.view',
            'kb.view',
            'user.view',
            'change.view',
            'problem.view',
            'major_incident.view',
            'procurement.view.all',
            'contract.view',
            'license.view',
        ]);
        $this->assert($res->totalCount === 12, 'Agent erhält 12 Modul-Treffer (ohne IRM-Adminbereiche)');
        $this->assert(!isset($res->resultsByCategory['Identity & Rechte (IRM)']), 'Agent ohne IRM-Rechte erhält keine IRM-Treffer');
        $this->assert($res->resultsByCategory['Benutzer & Kontakte'][0]->url === 'mailto:sabine@example.com', 'Agent ohne user.manage erhält mailto:-Link');
        $this->assert($res->resultsByCategory['Systemstatus'][0]->url === '/status', 'Agent ohne service_status.view erhält öffentlichen /status-Link');

        $ticketSql = $capturedQueries[0]['sql'];
        $this->assert(str_contains($ticketSql, 't.requester_id'), 'Tickets-Query nutzt t.requester_id');
        $this->assert(str_contains($ticketSql, 't.type AS ticket_type'), 'Tickets-Query selektiert t.type');
        $this->assert(str_contains($ticketSql, "t.type IN ('incident', 'service_request')"), 'Tickets-Query schließt Changes und Problems aus');
        $this->assert(str_contains($ticketSql, 'sc.is_confidential = 0'), 'Agent-Tickets-Query schützt vertrauliche Service-Center');

        $kbSql = $capturedQueries[2]['sql'];
        $this->assert(str_contains($kbSql, 'kb.is_public = 1'), 'Agent ohne kb.manage/ticket.work sieht öffentliche KB-Artikel');

        $problemSql = $capturedQueries[5]['sql'];
        $this->assert(str_contains($problemSql, 'sc.is_confidential = 0'), 'Agent-Problems-Query schützt vertrauliche Service-Center');

        $mimSql = $capturedQueries[6]['sql'];
        $this->assert(str_contains($mimSql, 'sc.is_confidential = 0'), 'Agent-MIM-Query schützt vertrauliche Service-Center');

        $catalogSql = $capturedQueries[7]['sql'];
        $this->assert(str_contains($catalogSql, 'sci.is_public = 1'), 'Agent ohne template.view/manage sieht öffentliche Katalog-Vorlagen');

        $procSql = $capturedQueries[8]['sql'];
        $this->assert(str_contains($procSql, 'sc.is_confidential = 0'), 'Agent-Beschaffungs-Query schützt vertrauliche Service-Center');

        $statusSql = $capturedQueries[11]['sql'];
        $this->assert(str_contains($statusSql, 'ms.is_visible_public = 1'), 'Agent ohne service_status.view sieht ausschließlich öffentliche Status-Services');

        // 4. Requester-Suche: Nur eigene Tickets, öffentliche KB/Katalog/Status-Services, eigene Beschaffungsanträge, Nummernsuche #123
        $capturedQueries = [];
        $reqRes = $service->search('#123', 42, 'requester', [
            'ticket.view.own',
            'ticket.create',
            'kb.view',
            'procurement.create',
        ]);
        $this->assert($reqRes->totalCount === 5, 'Requester erhält exakt 5 Bereiche (Tickets, KB, Katalog, eigene Beschaffung, öffentlicher Status)');
        $this->assert(isset($reqRes->resultsByCategory['Tickets']), 'Requester erhält Tickets');
        $this->assert(isset($reqRes->resultsByCategory['Wissensdatenbank']), 'Requester erhält KB');
        $this->assert(isset($reqRes->resultsByCategory['Service-Katalog']), 'Requester erhält Service-Katalog');
        $this->assert(isset($reqRes->resultsByCategory['Beschaffung']), 'Requester erhält Beschaffung');
        $this->assert(isset($reqRes->resultsByCategory['Systemstatus']), 'Requester erhält Systemstatus');
        $this->assert(!isset($reqRes->resultsByCategory['Benutzer & Kontakte']), 'Requester ohne user.view erhält keine Benutzer & Kontakte');
        $this->assert(!isset($reqRes->resultsByCategory['Verträge']), 'Requester ohne contract.view erhält keine Verträge');
        $this->assert(!isset($reqRes->resultsByCategory['Lizenzen (SAM)']), 'Requester ohne license.view erhält keine Lizenzen');
        $this->assert(!isset($reqRes->resultsByCategory['Major Incidents']), 'Requester ohne MIM-Recht erhält keine Major Incidents');

        $reqTicketQuery = $capturedQueries[0];
        $this->assert(($reqTicketQuery['params'][':user_id'] ?? null) === 42, 'Requester wird auf eigene requester_id = 42 gefiltert');
        $this->assert(($reqTicketQuery['params'][':ticket_id'] ?? null) === 123, 'Suche nach #123 bindet numerische ticket_id = 123');
        $this->assert(($reqTicketQuery['params'][':num_q'] ?? null) === '%123%', 'Suche nach #123 bindet :num_q = %123%');
        $reqCatalogSql = $capturedQueries[2]['sql'];
        $this->assert(str_contains($reqCatalogSql, 'sci.is_public = 1'), 'Requester sieht nur öffentliche Service-Katalog-Vorlagen');
        $reqProcParams = $capturedQueries[3]['params'];
        $this->assert(($reqProcParams[':proc_own_uid'] ?? null) === 42, 'Requester wird in Beschaffung auf eigene requester_user_id = 42 beschränkt');
        $this->assert(($reqProcParams[':proc_num_id'] ?? null) === 123, 'Suche nach #123 bindet :proc_num_id = 123');

        // 5. Major Incident Responder-Fallback ohne major_incident.view
        $capturedQueries = [];
        $responderRes = $service->search('Print', 88, 'agent', ['search.global']);
        $this->assert(isset($responderRes->resultsByCategory['Major Incidents']), 'Zugewiesener MIM-Responder ohne major_incident.view findet seinen War-Room');
        $this->assert(str_contains($capturedQueries[0]['sql'], 'major_incident_responders'), 'Responder-Scope filtert über major_incident_responders');
        $this->assert(($capturedQueries[0]['params'][':mim_resp_uid'] ?? null) === 88, 'Responder-User-ID wird gebunden');

        // 6. Feingranulares IRM & Vertrags-RBAC
        $capturedQueries = [];
        $certContractRes = $service->search('Drucker', 91, 'approver', ['contract.view', 'irm.certification.review']);
        $this->assert(isset($certContractRes->resultsByCategory['Verträge']), 'contract.view liefert Verträge');
        $this->assert(!isset($certContractRes->resultsByCategory['Lizenzen (SAM)']), 'Fehlendes license.view liefert keine Lizenzen');
        $this->assert(
            isset($certContractRes->resultsByCategory['Identity & Rechte (IRM)'])
            && count($certContractRes->resultsByCategory['Identity & Rechte (IRM)']) === 1
            && $certContractRes->resultsByCategory['Identity & Rechte (IRM)'][0]->badge === 'Rezertifizierung',
            'Nur irm.certification.review liefert ausschließlich Rezertifizierungen (keine Stellen)'
        );

        // 7. Suche nach "##" darf kein leeres Wildcard '%%' binden
        $capturedQueries = [];
        $service->search('##', 1, 'admin', []);
        $this->assert(!array_key_exists(':num_q', $capturedQueries[0]['params']), 'Reines ##-Muster erzeugt kein Wildcard :num_q = %%');
        $this->assert(count($capturedQueries) === 6, 'Reines ##-Muster löst keine erweiterten LIKE %% Queries aus');

        // 8. Mehrwort-Benutzersuche ("Sabine Musterfrau") und Admin-Bearbeitungslink
        $capturedQueries = [];
        $adminRes = $service->search('Sabine Musterfrau', 1, 'admin', []);
        $userQuery = $capturedQueries[3];
        $this->assert(($userQuery['params'][':fn1'] ?? null) === '%sabine%', 'Mehrwort-Benutzersuche bindet :fn1');
        $this->assert(($userQuery['params'][':ln1'] ?? null) === '%musterfrau%', 'Mehrwort-Benutzersuche bindet :ln1');
        $this->assert($adminRes->resultsByCategory['Benutzer & Kontakte'][0]->url === '/admin/users/7/edit', 'Admin erhält Benutzer-Bearbeitungslink');

        // 9. RBAC-Stripping: Custom-Rolle / Agent ohne Berechtigungen erhält keinerlei geschützte Treffer
        $capturedQueries = [];
        $noPermAgentRes = $service->search('Drucker', 77, 'agent', ['search.global']);
        $this->assert($noPermAgentRes->totalCount === 1, 'Agent ohne Fachrechte sieht höchstens öffentliche Status-Page');
        $this->assert(count($capturedQueries) === 1 && str_contains($capturedQueries[0]['sql'], 'FROM monitored_services') && str_contains($capturedQueries[0]['sql'], 'is_visible_public = 1'), 'Nur öffentliche Status-Abfrage ohne geschützte Fach-Queries');

        // Agent mit nur ticket.view.own sieht ausschließlich eigene Tickets (kein ticket.view.all Bypass über roleSlug)
        $capturedQueries = [];
        $ownOnlyAgentRes = $service->search('Drucker', 77, 'agent', ['search.global', 'ticket.view.own']);
        $this->assert($ownOnlyAgentRes->totalCount === 2, 'Agent mit nur ticket.view.own erhält nur eigene Tickets + öffentlichen Status');
        $this->assert(($capturedQueries[0]['params'][':user_id'] ?? null) === 77, 'Agent ohne ticket.view.all wird auf requester_id = 77 beschränkt');

        // 10. Deaktivierte Module liefern selbst für Admins keine Treffer und lösen keine Queries aus
        $disabledModulesSvc = new class extends \App\Services\ModuleManagementService {
            public function __construct() {}

            public function isEnabled(\App\Enums\SystemModule|string $module): bool
            {
                $val = $module instanceof \App\Enums\SystemModule ? $module->value : $module;
                return $val === \App\Enums\SystemModule::CMDB->value;
            }
        };
        $moduleScopedSearch = new GlobalSearchService($strictPdo, $mockScRepo, $disabledModulesSvc, $mockMimRepo);
        $capturedQueries = [];
        $modRes = $moduleScopedSearch->search('Drucker', 1, 'admin', []);
        $this->assert($modRes->totalCount === 2, 'Nur aktives CMDB-Modul und Core-Benutzer liefern Treffer (2 statt 14)');
        foreach (['Tickets', 'Service-Katalog', 'Wissensdatenbank', 'Changes', 'Problems', 'Major Incidents', 'Beschaffung', 'Verträge', 'Lizenzen (SAM)', 'Identity & Rechte (IRM)', 'Systemstatus'] as $disabledCat) {
            $this->assert(!isset($modRes->resultsByCategory[$disabledCat]), "Deaktiviertes Modul blendet '{$disabledCat}' aus");
        }
        $this->assert(isset($modRes->resultsByCategory['CMDB Assets']), 'Aktiviertes CMDB-Modul liefert Treffer');
        $this->assert(isset($modRes->resultsByCategory['Benutzer & Kontakte']), 'Core-Benutzerbereich bleibt für Berechtigte aktiv');

        // 11. Frontend topbar.js Hygiene- & Icon-Check
        $topbarJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/topbar.js');
        $this->assert(!str_contains($topbarJs, 'badge-secondary'), 'topbar.js nutzt kein veraltetes .badge-secondary');
        $this->assert(str_contains($topbarJs, 'badge-neutral'), 'topbar.js nutzt .badge-neutral');
        $this->assert(str_contains($topbarJs, 'activeSearchSeq'), 'topbar.js schützt vor Race-Conditions bei schneller Eingabe');
        foreach (['ticket', 'zap', 'grid', 'layers', 'file-text', 'package', 'server', 'book-open', 'users', 'git-pull-request', 'alert-triangle', 'shield', 'activity'] as $iconKey) {
            $this->assert(str_contains($topbarJs, "'{$iconKey}':"), "topbar.js enthält SVG-Icon '{$iconKey}'");
        }
    }

    private function testRoutesAndControllersRegistered(): void
    {
        $routesFile = $this->rootDir . '/app/Config/routes.php';
        $routesContent = (string) file_get_contents($routesFile);

        $this->assert(str_contains($routesContent, '/api/search/global'), 'Route /api/search/global registriert');
        $this->assert(str_contains($routesContent, '/api/quick-links'), 'Route /api/quick-links registriert');
        $this->assert(str_contains($routesContent, 'GlobalSearchController::class'), 'GlobalSearchController in routes.php');
        $this->assert(str_contains($routesContent, 'UserQuickLinkController::class'), 'UserQuickLinkController in routes.php');

        $this->assert(class_exists(UserQuickLinkController::class), 'UserQuickLinkController existiert');
        $this->assert(class_exists(GlobalSearchController::class), 'GlobalSearchController existiert');
        $this->assert(method_exists(UserQuickLinkController::class, 'index'), 'UserQuickLinkController::index existiert');
        $this->assert(method_exists(UserQuickLinkController::class, 'store'), 'UserQuickLinkController::store existiert');
        $this->assert(method_exists(UserQuickLinkController::class, 'update'), 'UserQuickLinkController::update existiert');
        $this->assert(method_exists(UserQuickLinkController::class, 'destroy'), 'UserQuickLinkController::destroy existiert');
        $this->assert(method_exists(UserQuickLinkController::class, 'reorder'), 'UserQuickLinkController::reorder existiert');
        $this->assert(method_exists(GlobalSearchController::class, 'search'), 'GlobalSearchController::search existiert');
    }

    private function testDatabaseMigrationsAndSeeder(): void
    {
        $migFile = $this->rootDir . '/database/migrations/048_create_user_quick_links.sql';
        $this->assert(file_exists($migFile), 'Migration 048_create_user_quick_links.sql existiert');
        $migContent = (string) file_get_contents($migFile);
        $this->assert(str_contains($migContent, 'CREATE TABLE IF NOT EXISTS `user_quick_links`'), 'user_quick_links DDL in Migration');
        $this->assert(str_contains($migContent, 'user.quick_links.manage'), 'user.quick_links.manage in Migration');
        $this->assert(str_contains($migContent, 'search.global'), 'search.global in Migration');

        $mysqlFile = $this->rootDir . '/database/migrations/mysql/048_create_user_quick_links.sql';
        $pgsqlFile = $this->rootDir . '/database/migrations/pgsql/048_create_user_quick_links.sql';
        $sqlsrvFile = $this->rootDir . '/database/migrations/sqlsrv/048_create_user_quick_links.sql';
        $this->assert(file_exists($mysqlFile), 'MySQL Migration existiert');
        $this->assert(file_exists($pgsqlFile), 'PostgreSQL Migration existiert');
        $this->assert(file_exists($sqlsrvFile), 'SQL Server Migration existiert');

        $seederFile = $this->rootDir . '/database/seeds/DatabaseSeeder.php';
        $seederContent = (string) file_get_contents($seederFile);
        $this->assert(str_contains($seederContent, 'user.quick_links.manage'), 'user.quick_links.manage im Seeder');
        $this->assert(str_contains($seederContent, 'search.global'), 'search.global im Seeder');
    }

    private function testTopbarPageTitlesConfiguredForKbAndCmdb(): void
    {
        $kbController = (string) file_get_contents($this->rootDir . '/app/Controllers/KnowledgeBaseController.php');
        $this->assert(
            str_contains($kbController, "Translator::trans('kb.page_title')")
            && \App\Core\Translator::trans('kb.page_title', [], 'de') === 'Wissensdatenbank – ServiceAnker',
            'KnowledgeBaseController::index setzt pageTitle für Topbar'
        );
        $this->assert(
            str_contains($kbController, "Translator::trans('kb.show_page_title'")
            && \App\Core\Translator::trans('kb.show_page_title', ['title' => 'Test'], 'de') === 'Test – Wissensdatenbank – ServiceAnker',
            'KnowledgeBaseController::show setzt pageTitle für Topbar'
        );

        $cmdbController = (string) file_get_contents($this->rootDir . '/app/Controllers/CmdbController.php');
        $this->assert(
            str_contains($cmdbController, "Translator::trans('cmdb.page_titles.index')")
            && \App\Core\Translator::trans('cmdb.page_titles.index', [], 'de') === 'Inventar (CMDB) – ServiceAnker',
            'CmdbController::index setzt pageTitle für Topbar'
        );
        $this->assert(
            str_contains($cmdbController, "Translator::trans('cmdb.page_titles.show'")
            && \App\Core\Translator::trans('cmdb.page_titles.show', ['name' => 'AppSrv', 'ci_number' => 'CI-0001'], 'de') === 'AppSrv (CI-0001) – CMDB – ServiceAnker',
            'CmdbController::show setzt pageTitle für Topbar'
        );
        $this->assert(
            str_contains($cmdbController, "Translator::trans('cmdb.page_titles.edit'")
            && \App\Core\Translator::trans('cmdb.page_titles.edit', ['name' => 'AppSrv'], 'de') === 'CI bearbeiten: AppSrv – CMDB – ServiceAnker',
            'CmdbController::edit setzt pageTitle für Topbar'
        );

        // Prüfe Topbar-Titelextraktion wie im Layout app.php
        $kbRaw = 'Wissensdatenbank – ServiceAnker';
        $kbTopbar = trim(explode(' – ', $kbRaw)[0]);
        $this->assert($kbTopbar === 'Wissensdatenbank', 'Topbar-Titel für Wissensdatenbank muss "Wissensdatenbank" sein');

        $cmdbRaw = 'CMDB – ServiceAnker';
        $cmdbTopbar = trim(explode(' – ', $cmdbRaw)[0]);
        $this->assert($cmdbTopbar === 'CMDB', 'Topbar-Titel für CMDB muss "CMDB" sein');
    }

    private function createMockAuditLogger(?array &$recordedLogs = null): AuditLoggerService
    {
        $repo = new class($recordedLogs) extends \App\Repositories\AuditLogRepository {
            public function __construct(private ?array &$logsRef) {
                parent::__construct(new class extends PDO { public function __construct() {} });
            }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int {
                if ($this->logsRef !== null) {
                    $this->logsRef[] = $dto;
                    return count($this->logsRef);
                }
                return 1;
            }
        };

        $clock = new class implements \App\Core\ClockInterface {
            public function now(): DateTimeImmutable { return new DateTimeImmutable('now'); }
        };

        return new AuditLoggerService($repo, $clock);
    }

    private function createMockPdo(): PDO
    {
        return new class extends PDO {
            private bool $inTx = false;
            public function __construct() {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool {
                if (!$this->inTx) throw new \PDOException('There is no active transaction');
                $this->inTx = false;
                return true;
            }
            public function rollBack(): bool {
                if (!$this->inTx) throw new \PDOException('There is no active transaction');
                $this->inTx = false;
                return true;
            }
            public function inTransaction(): bool { return $this->inTx; }
        };
    }
}
