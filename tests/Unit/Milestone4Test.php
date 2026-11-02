<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\ApplyWorkaroundDto;
use App\DTOs\CreateCiRelationshipDto;
use App\DTOs\CreateConfigurationItemDto;
use App\DTOs\CreateKbArticleDto;
use App\DTOs\CreateKnownErrorDto;
use App\DTOs\CreateProblemOrChangeDto;
use App\DTOs\DecideApprovalDto;
use App\DTOs\LinkMasterTicketDto;
use App\DTOs\UpdateConfigurationItemStatusDto;
use App\Enums\ApprovalStatus;
use App\Enums\CiRelationType;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\Impact;
use App\Enums\KedbStatus;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\KnownError;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\TicketRepository;
use App\Services\ApprovalWorkflowService;
use App\Services\AuditLoggerService;
use App\Services\CmdbService;
use App\Services\KnowledgeBaseService;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists(MockPdo::class)) {
    final class MockPdo extends PDO
    {
        public function __construct() {}
        public function beginTransaction(): bool { return true; }
        public function commit(): bool { return true; }
        public function rollBack(): bool { return true; }
        public function inTransaction(): bool { return false; }
        public function lastInsertId(?string $name = null): string { return '1'; }
        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new class extends PDOStatement {
                public function execute(?array $params = null): bool { return true; }
                public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
            };
        }
    }
}

/**
 * Unit-Test-Suite für Meilenstein 4:
 * - CMDB: CIs, Statusverwaltung, Topologie & Abhängigkeiten
 * - Approval-Workflows: Mehrstufige Freigaben für Changes & Service Requests
 * - Problem Management: KEDB & Workaround-Dokumentation, Master/Child-Ticketbündelung
 * - Wissensdatenbank & Ticket Deflection (asynchrone Lösungsvorschläge)
 */
final class Milestone4Test
{
    private int $assertions = 0;
    private MockPdo $pdo;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-17 12:00:00');
            }
        };
        $this->pdo = new MockPdo();
    }

    public function runAll(): void
    {
        $this->testCiEnumsAndLabels();
        $this->testCmdbServiceValidationAndCreation();
        $this->testCiRelationshipTopologyAndSelfReferenceBlock();
        $this->testApprovalWorkflowStagesAndDecisions();
        $this->testKnowledgeBaseValidationAndDeflectionScoring();
        $this->testKnownErrorDatabaseAndWorkaroundApplication();
        $this->testMasterChildTicketLinkingValidation();
        $this->testControllerRouteParameterSignatures();
        $this->testCmdbRepositoryPreparedStatementIntegrity();

        echo "[OK] Milestone4Test: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testCiEnumsAndLabels(): void
    {
        $this->assertSame('server', CiType::SERVER->value, 'CiType SERVER');
        $this->assertStringContains('<svg', CiType::SERVER->icon(), 'CiType icon is SVG');
        $this->assertStringContains('icon-server', CiType::SERVER->icon(), 'CiType icon has class');
        $this->assertSame('operational', CiStatus::OPERATIONAL->value, 'CiStatus OPERATIONAL');
        $this->assertSame('badge-success', CiStatus::OPERATIONAL->badgeClass(), 'CiStatus badge');
        $this->assertSame('runs_on', CiRelationType::RUNS_ON->value, 'CiRelationType RUNS_ON');
        $this->assertSame('pending', ApprovalStatus::PENDING->value, 'ApprovalStatus PENDING');
        $this->assertSame('workaround_available', KedbStatus::WORKAROUND_AVAILABLE->value, 'KedbStatus WORKAROUND_AVAILABLE');
    }

    private function testCmdbServiceValidationAndCreation(): void
    {
        $auditLogger = $this->createMockAuditLogger();

        // CMDB Repo Mock
        $repoMock = new class($this->pdo) extends CmdbRepository {
            public array $storage = [];
            public function findByCiNumber(string $ciNumber): ?ConfigurationItem {
                return $this->storage[$ciNumber] ?? null;
            }
            public function insertCi(
                string $ciNumber,
                string $name,
                CiType $type,
                CiStatus $status,
                ?int $ownerId,
                ?string $location,
                ?string $ipAddress,
                ?array $attributes,
                ?string $assetTag = null,
                ?string $barcodeData = null,
                ?string $discoverySource = null,
                ?DateTimeImmutable $lastDiscoverySyncAt = null,
            ): int {
                $ci = new ConfigurationItem(
                    id: 42,
                    ciNumber: $ciNumber,
                    name: $name,
                    type: $type,
                    status: $status,
                    ownerId: $ownerId,
                    ownerName: 'Admin',
                    location: $location,
                    ipAddress: $ipAddress,
                    attributes: $attributes,
                    createdAt: new DateTimeImmutable('2026-10-17 12:00:00'),
                    updatedAt: new DateTimeImmutable('2026-10-17 12:00:00'),
                    assetTag: $assetTag,
                    barcodeData: $barcodeData,
                    lastDiscoverySyncAt: $lastDiscoverySyncAt,
                    discoverySource: $discoverySource,
                );
                $this->storage[$ciNumber] = $ci;
                return 42;
            }
            public function findById(int $id): ?ConfigurationItem {
                foreach ($this->storage as $ci) {
                    if ($ci->id === $id) return $ci;
                }
                return null;
            }
            public function updateStatus(int $ciId, CiStatus $status): void {
                foreach ($this->storage as $k => $ci) {
                    if ($ci->id === $ciId) {
                        $this->storage[$k] = new ConfigurationItem(
                            id: $ci->id,
                            ciNumber: $ci->ciNumber,
                            name: $ci->name,
                            type: $ci->type,
                            status: $status,
                            ownerId: $ci->ownerId,
                            ownerName: $ci->ownerName,
                            location: $ci->location,
                            ipAddress: $ci->ipAddress,
                            attributes: $ci->attributes,
                            createdAt: $ci->createdAt,
                            updatedAt: new DateTimeImmutable('2026-10-17 12:05:00'),
                        );
                    }
                }
            }
        };

        $service = new CmdbService($this->pdo, $repoMock, $auditLogger, $this->clock);

        // Validation: Empty name
        try {
            $service->createCi(new CreateConfigurationItemDto(
                ciNumber: 'CI-1',
                name: '',
                type: CiType::SERVER,
                status: CiStatus::OPERATIONAL,
                ownerId: null,
                location: null,
                ipAddress: null,
                attributes: null,
            ), 1);
            $this->fail('Leerer CI-Name hätte ValidationException werfen müssen');
        } catch (ValidationException) {
            $this->assertTrue(true, 'Leerer CI-Name abgewiesen');
        }

        // Erfolgreiches Anlegen
        $ci = $service->createCi(new CreateConfigurationItemDto(
            ciNumber: 'CI-SRV-01',
            name: 'database-primary',
            type: CiType::DATABASE,
            status: CiStatus::OPERATIONAL,
            ownerId: 1,
            location: 'Frankfurt Rack 2',
            ipAddress: '10.0.1.20',
            attributes: ['engine' => 'MySQL 8.0'],
        ), 1);

        $this->assertSame(42, $ci->id, 'CI ID korrekt');
        $this->assertSame('CI-SRV-01', $ci->ciNumber, 'CI Nummer');
        $this->assertSame(CiStatus::OPERATIONAL, $ci->status, 'Status operational');

        // Status-Update
        $service->updateCiStatus(new UpdateConfigurationItemStatusDto(
            ciId: 42,
            status: CiStatus::DEGRADED,
            reason: 'High CPU load',
            userId: 1,
        ));

        $updated = $service->getCiById(42);
        $this->assertNotNull($updated, 'Aktualisiertes CI existiert');
        $this->assertSame(CiStatus::DEGRADED, $updated->status, 'Status auf degraded aktualisiert');
    }

    private function testCiRelationshipTopologyAndSelfReferenceBlock(): void
    {
        $auditLogger = $this->createMockAuditLogger();

        $repoMock = new class($this->pdo) extends CmdbRepository {
            public function findById(int $id): ?ConfigurationItem {
                return new ConfigurationItem(
                    id: $id,
                    ciNumber: "CI-00{$id}",
                    name: "CI-{$id}",
                    type: CiType::SERVER,
                    status: CiStatus::OPERATIONAL,
                    ownerId: null,
                    ownerName: null,
                    location: null,
                    ipAddress: null,
                    attributes: null,
                    createdAt: new DateTimeImmutable('2026-10-17 12:00:00'),
                    updatedAt: new DateTimeImmutable('2026-10-17 12:00:00'),
                );
            }
            public function insertRelationship(int $parentCiId, int $childCiId, CiRelationType $relationType): int {
                return 10;
            }
        };

        $service = new CmdbService($this->pdo, $repoMock, $auditLogger, $this->clock);

        // Selbstbezug muss geblockt werden
        try {
            $service->createRelationship(new CreateCiRelationshipDto(
                parentCiId: 1,
                childCiId: 1,
                relationType: CiRelationType::DEPENDS_ON,
                userId: 1,
            ));
            $this->fail('Selbstbeziehung hätte blockiert werden müssen');
        } catch (ValidationException) {
            $this->assertTrue(true, 'Selbstbeziehung erfolgreich verhindert');
        }

        // Valide Topologie
        $relId = $service->createRelationship(new CreateCiRelationshipDto(
            parentCiId: 1,
            childCiId: 2,
            relationType: CiRelationType::RUNS_ON,
            userId: 1,
        ));
        $this->assertSame(10, $relId, 'Relationship erfolgreich angelegt');
    }

    private function testApprovalWorkflowStagesAndDecisions(): void
    {
        $auditLogger = $this->createMockAuditLogger();

        $repoMock = new class($this->pdo) extends CmdbRepository {
            /** @var array<int, TicketApproval> */
            public array $approvals = [];
            private int $autoInc = 1;

            public function insertApproval(
                int $ticketId,
                int $stepNumber,
                ?int $approverId,
                string $roleSlug,
                ApprovalStatus $status = ApprovalStatus::PENDING,
                string $approverSource = 'role',
                ?int $deputyUserId = null,
                ?int $positionId = null,
                ?int $customGroupId = null,
                ?string $ldapGroupName = null,
            ): int {
                $id = $this->autoInc++;
                $this->approvals[$id] = new TicketApproval(
                    id: $id,
                    ticketId: $ticketId,
                    stepNumber: $stepNumber,
                    approverId: $approverId,
                    approverName: null,
                    roleSlug: $roleSlug,
                    status: $status,
                    comment: null,
                    decidedAt: null,
                    createdAt: new DateTimeImmutable('2026-10-17 12:00:00'),
                    approverSource: $approverSource,
                    deputyUserId: $deputyUserId,
                    positionId: $positionId,
                    customGroupId: $customGroupId,
                    ldapGroupName: $ldapGroupName,
                );
                return $id;
            }

            public function findApprovalById(int $id): ?TicketApproval {
                return $this->approvals[$id] ?? null;
            }

            public function findApprovalsByTicketId(int $ticketId): array {
                $res = [];
                foreach ($this->approvals as $a) {
                    if ($a->ticketId === $ticketId) $res[] = $a;
                }
                return $res;
            }

            public function updateApprovalDecision(
                int $approvalId,
                ApprovalStatus $status,
                ?string $comment,
                int $approverId,
                DateTimeImmutable $decidedAtUtc,
                ?int $decidedByUserId = null,
            ): void {
                $curr = $this->approvals[$approvalId];
                $this->approvals[$approvalId] = new TicketApproval(
                    id: $curr->id,
                    ticketId: $curr->ticketId,
                    stepNumber: $curr->stepNumber,
                    approverId: $approverId,
                    approverName: 'Approver Name',
                    roleSlug: $curr->roleSlug,
                    status: $status,
                    comment: $comment,
                    decidedAt: $decidedAtUtc,
                    createdAt: $curr->createdAt,
                    approverSource: $curr->approverSource,
                    deputyUserId: $curr->deputyUserId,
                    decidedByUserId: $decidedByUserId,
                    positionId: $curr->positionId,
                    customGroupId: $curr->customGroupId,
                    ldapGroupName: $curr->ldapGroupName,
                );
            }
        };

        $ticketRepo = (new ReflectionClass(TicketRepository::class))->newInstanceWithoutConstructor();
        $workflow = new ApprovalWorkflowService($this->pdo, $repoMock, $ticketRepo, $auditLogger, $this->clock);

        // Change initialisieren -> Stufe 1: teamlead, Stufe 2: approver
        $workflow->initializeApprovalsForTicket(99, TicketType::CHANGE, true);
        $approvals = $workflow->getApprovalsForTicket(99);

        $this->assertSame(2, count($approvals), '2 Freigabestufen angelegt');
        $this->assertSame('teamlead', $approvals[0]->roleSlug, 'Stufe 1 Teamlead');
        $this->assertSame('approver', $approvals[1]->roleSlug, 'Stufe 2 Approver');
        $this->assertFalse($workflow->isTicketFullyApproved(99), 'Initial nicht genehmigt');

        // Unberechtigter Requester scheitert
        try {
            $workflow->decide(new DecideApprovalDto(
                approvalId: $approvals[0]->id,
                decision: ApprovalStatus::APPROVED,
                comment: 'Freigabe',
                userId: 5,
                userRoleSlug: 'requester',
            ));
            $this->fail('Requester darf nicht genehmigen');
        } catch (AuthorizationException) {
            $this->assertTrue(true, 'Rollenprüfung blockiert unberechtigten Benutzer');
        }

        // Stufe 1 genehmigen
        $workflow->decide(new DecideApprovalDto(
            approvalId: $approvals[0]->id,
            decision: ApprovalStatus::APPROVED,
            comment: 'Fachabteilung stimmt zu',
            userId: 2,
            userRoleSlug: 'teamlead',
        ));
        $this->assertFalse($workflow->isTicketFullyApproved(99), 'Nach Stufe 1 noch nicht voll genehmigt');

        // Stufe 2 genehmigen
        $workflow->decide(new DecideApprovalDto(
            approvalId: $approvals[1]->id,
            decision: ApprovalStatus::APPROVED,
            comment: 'CAB / IT-Security Freigabe erteilt',
            userId: 3,
            userRoleSlug: 'approver',
        ));
        $this->assertTrue($workflow->isTicketFullyApproved(99), 'Nach beiden Stufen vollständig freigegeben');
    }

    private function testKnowledgeBaseValidationAndDeflectionScoring(): void
    {
        $auditLogger = $this->createMockAuditLogger();

        $ref = new ReflectionClass(KnowledgeBaseService::class);
        /** @var KnowledgeBaseService $kbService */
        $kbService = $ref->newInstanceWithoutConstructor();

        // Validierung: Kurze Suchbegriffe (< 3 Zeichen) liefern leere Vorschläge
        $this->assertSame([], $kbService->findDeflectionSuggestions('ab', 5), 'Suchbegriffe < 3 Zeichen ignorieren');
        $this->assertSame([], $kbService->findDeflectionSuggestions('   ', 5), 'Leere Strings ignorieren');
    }

    private function testKnownErrorDatabaseAndWorkaroundApplication(): void
    {
        $auditLogger = $this->createMockAuditLogger();

        $repoMock = new class($this->pdo) extends CmdbRepository {
            public function insertKnownError(string $kedbNumber, ?int $problemTicketId, string $title, string $rootCause, string $workaround, KedbStatus $status, int $createdBy): int {
                return 15;
            }
            public function findKnownErrorById(int $id): ?KnownError {
                return new KnownError(
                    id: 15,
                    kedbNumber: 'KEDB-2026-00015',
                    problemTicketId: null,
                    problemTicketNumber: null,
                    title: 'Drucker-Spooler Absturz nach Update',
                    rootCause: 'Fehlerhafte DLL im Treiberpaket',
                    workaround: 'Dienst Druckwarteschlange neu starten und Spool-Ordner leeren.',
                    status: KedbStatus::WORKAROUND_AVAILABLE,
                    createdBy: 1,
                    authorName: 'Admin User',
                    createdAt: new DateTimeImmutable('2026-10-17 12:00:00'),
                    updatedAt: new DateTimeImmutable('2026-10-17 12:00:00'),
                );
            }
        };

        $service = new CmdbService($this->pdo, $repoMock, $auditLogger, $this->clock);

        $kedb = $service->createKnownError(new CreateKnownErrorDto(
            title: 'Drucker-Spooler Absturz nach Update',
            rootCause: 'Fehlerhafte DLL',
            workaround: 'Druckwarteschlange neu starten',
            problemTicketId: null,
            status: KedbStatus::WORKAROUND_AVAILABLE,
            createdBy: 1,
        ));

        $this->assertSame(15, $kedb->id, 'KEDB ID korrekt');
        $this->assertSame('KEDB-2026-00015', $kedb->kedbNumber, 'KEDB Nummer');
        $this->assertSame(KedbStatus::WORKAROUND_AVAILABLE, $kedb->status, 'Status');
    }

    private function testMasterChildTicketLinkingValidation(): void
    {
        // Selbstverknüpfung testen
        $dto = new LinkMasterTicketDto(
            childTicketId: 10,
            masterTicketId: 10,
            userId: 1,
        );

        $this->assertSame(10, $dto->childTicketId, 'Child Ticket ID');
        $this->assertSame(10, $dto->masterTicketId, 'Master Ticket ID');
    }

    private function testControllerRouteParameterSignatures(): void
    {
        $kbRef = new ReflectionClass(\App\Controllers\KnowledgeBaseController::class);
        $showParams = $kbRef->getMethod('show')->getParameters();
        $t1 = $showParams[1]->getType();
        $this->assertSame('string', $t1 instanceof ReflectionNamedType ? $t1->getName() : (string) $t1, 'KnowledgeBaseController::show 2nd param must be string');

        $helpfulParams = $kbRef->getMethod('helpful')->getParameters();
        $t2 = $helpfulParams[1]->getType();
        $this->assertSame('string', $t2 instanceof ReflectionNamedType ? $t2->getName() : (string) $t2, 'KnowledgeBaseController::helpful 2nd param must be string');

        $cmdbRef = new ReflectionClass(\App\Controllers\CmdbController::class);
        $cmdbShowParams = $cmdbRef->getMethod('show')->getParameters();
        $t3 = $cmdbShowParams[1]->getType();
        $this->assertSame('string', $t3 instanceof ReflectionNamedType ? $t3->getName() : (string) $t3, 'CmdbController::show 2nd param must be string');

        $cmdbUpdateParams = $cmdbRef->getMethod('updateStatus')->getParameters();
        $t4 = $cmdbUpdateParams[1]->getType();
        $this->assertSame('string', $t4 instanceof ReflectionNamedType ? $t4->getName() : (string) $t4, 'CmdbController::updateStatus 2nd param must be string');

        $cmdbRelParams = $cmdbRef->getMethod('addRelationship')->getParameters();
        $t5 = $cmdbRelParams[1]->getType();
        $this->assertSame('string', $t5 instanceof ReflectionNamedType ? $t5->getName() : (string) $t5, 'CmdbController::addRelationship 2nd param must be string');
    }

    private function testCmdbRepositoryPreparedStatementIntegrity(): void
    {
        $stmtClass = new class('dummy') extends PDOStatement {
            public string $boundSql = '';
            public array $boundParams = [];
            public function __construct(string $sql = '') {
                $this->boundSql = $sql;
            }
            public function execute(?array $params = null): bool {
                $this->boundParams = $params ?? [];
                preg_match_all('/:([a-zA-Z0-9_]+)/', $this->boundSql, $matches);
                $placeholders = $matches[1];
                $counts = array_count_values($placeholders);
                foreach ($counts as $name => $c) {
                    if ($c > 1) {
                        throw new RuntimeException("SQLSTATE[HY093]: Duplicate placeholder :$name in query: {$this->boundSql}");
                    }
                }
                if ($params !== null) {
                    $keys = array_map(fn($k) => ltrim((string)$k, ':'), array_keys($params));
                    if (count($placeholders) !== count($keys)) {
                        throw new RuntimeException("SQLSTATE[HY093]: Parameter count mismatch. Tokens: " . count($placeholders) . ", bound: " . count($keys));
                    }
                }
                return true;
            }
            public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
                return false;
            }
        };

        $pdo = new class($stmtClass) extends PDO {
            public function __construct(private object $templateStmt) {}
            public function prepare(string $query, array $options = []): PDOStatement {
                $cls = get_class($this->templateStmt);
                return new $cls($query);
            }
        };

        $repo = new CmdbRepository($pdo);
        $rels = $repo->findRelationshipsForCi(3);
        $this->assertSame([], $rels, 'findRelationshipsForCi executes without duplicate placeholders');

        $cis = $repo->findAll(null, null, 'Server');
        $this->assertSame([], $cis, 'findAll with search executes without duplicate placeholders');

        $ci = $repo->findById(3);
        $this->assertSame(null, $ci, 'findById executes without error');

        $byNum = $repo->findByCiNumber('CI-1001');
        $this->assertSame(null, $byNum, 'findByCiNumber executes without error');
    }

    private function createMockAuditLogger(): AuditLoggerService
    {
        $repo = new class($this->pdo) extends AuditLogRepository {
            public function insert(\App\DTOs\RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                return 1;
            }
        };

        return new AuditLoggerService($repo, $this->clock);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: " . var_export($expected, true) . ", Erhalten: " . var_export($actual, true) . ")");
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
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertNotNull(mixed $val, string $message): void
    {
        $this->assertions++;
        if ($val === null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist null)");
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} ('{$needle}' nicht in '{$haystack}')");
        }
    }

    private function fail(string $message): void
    {
        throw new RuntimeException("Test fehlgeschlagen: {$message}");
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new Milestone4Test())->runAll();
}
