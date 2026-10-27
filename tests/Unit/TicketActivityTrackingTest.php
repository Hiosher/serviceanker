<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\AddTicketCommentDto;
use App\DTOs\ChangeTicketStatusDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\TicketFilterDto;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\ServiceCatalogItem;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AttachmentService;
use App\Services\AuditLoggerService;
use App\Services\PriorityMatrixService;
use App\Services\SlaCalculatorService;
use App\Services\TicketService;
use App\Services\TicketStateMachine;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class TicketActivityTrackingTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testTicketModelActivityHelpers();
        $this->testTicketFilterDtoDefaultsAndAttributes();
        $this->testAddCommentRecordsActivityAndTouchesUpdatedAt();
        $this->testMarkTicketReadByUserTracking();
        $this->testStatusChangeUpdatesActivityAndReadStatus();
        $this->testActivityFilterLogic();

        echo "[OK] TicketActivityTrackingTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testTicketModelActivityHelpers(): void
    {
        $utc = new \DateTimeZone('UTC');
        $created = new DateTimeImmutable('2026-10-25 10:00:00', $utc);
        $updated = new DateTimeImmutable('2026-10-27 08:30:00', $utc);

        // 1. Ticket im Status PENDING_CUSTOMER, Kunde hat noch NICHT geantwortet
        $t1 = new Ticket(
            id: 1,
            ticketNumber: 'INC-2026-00001',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 10,
            requesterName: 'Max Melder',
            requesterDepartment: 'Vertrieb',
            assignedAgentId: 5,
            assignedAgentName: 'Anna Agent',
            masterTicketId: null,
            title: 'Warten auf Kundenfeedback',
            description: 'Bitte Screenshot senden',
            category: 'Hardware',
            status: TicketStatus::PENDING_CUSTOMER,
            impact: Impact::MEDIUM,
            urgency: Urgency::MEDIUM,
            priority: Priority::P3_MEDIUM,
            customFields: null,
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: $created,
            updatedAt: $updated,
            lastActivityAt: $updated,
            lastActivityAuthorName: 'Anna Agent',
            lastActivityIsRequester: false,
            hasUnreadUpdate: false,
        );

        $this->assertTrue($t1->isWaitingForResponse(), 'Ticket sollte auf Antwort warten');
        $this->assertFalse($t1->hasCustomerResponse(), 'Ticket hat noch keine Kundenantwort');
        $this->assertEquals($updated, $t1->effectiveLastActivityAt(), 'effectiveLastActivityAt sollte lastActivityAt entsprechen');

        // 2. Ticket mit Kundenantwort
        $customerUpdate = new DateTimeImmutable('2026-10-27 09:15:00', $utc);
        $t2 = new Ticket(
            id: 2,
            ticketNumber: 'INC-2026-00002',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 10,
            requesterName: 'Max Melder',
            requesterDepartment: 'Vertrieb',
            assignedAgentId: 5,
            assignedAgentName: 'Anna Agent',
            masterTicketId: null,
            title: 'Kunde hat geantwortet',
            description: 'Hier ist der Screenshot',
            category: 'Hardware',
            status: TicketStatus::IN_PROGRESS,
            impact: Impact::MEDIUM,
            urgency: Urgency::MEDIUM,
            priority: Priority::P3_MEDIUM,
            customFields: null,
            resolutionSummary: null,
            version: 2,
            resolvedAt: null,
            closedAt: null,
            createdAt: $created,
            updatedAt: $customerUpdate,
            lastActivityAt: $customerUpdate,
            lastActivityAuthorName: 'Max Melder',
            lastActivityIsRequester: true,
            hasUnreadUpdate: true,
        );

        $this->assertTrue($t2->hasCustomerResponse(), 'Ticket sollte als Kundenantwort erkannt werden');
        $this->assertFalse($t2->isWaitingForResponse(), 'Ticket wartet nicht auf Antwort');
        $this->assertTrue($t2->hasUnreadUpdate, 'Ticket sollte ungelesen sein');
    }

    private function testTicketFilterDtoDefaultsAndAttributes(): void
    {
        $dto = new TicketFilterDto();
        $this->assertEquals('updated_at', $dto->sortBy, 'Standard-Sortierung sollte updated_at sein');
        $this->assertEquals('desc', $dto->sortOrder, 'Standard-Reihenfolge sollte desc sein');
        $this->assertNull($dto->activityFilter, 'activityFilter sollte standardmäßig null sein');
        $this->assertNull($dto->viewerUserId, 'viewerUserId sollte standardmäßig null sein');

        $filteredDto = new TicketFilterDto(
            sortBy: 'created_at',
            sortOrder: 'asc',
            activityFilter: 'needs_attention',
            viewerUserId: 42,
        );
        $this->assertEquals('created_at', $filteredDto->sortBy);
        $this->assertEquals('asc', $filteredDto->sortOrder);
        $this->assertEquals('needs_attention', $filteredDto->activityFilter);
        $this->assertEquals(42, $filteredDto->viewerUserId);
    }

    private function testAddCommentRecordsActivityAndTouchesUpdatedAt(): void
    {
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-27 12:00:00', new \DateTimeZone('UTC'));
            }
        };

        $activityRecorded = [];
        $readsRecorded = [];

        $mockRepo = new class($activityRecorded, $readsRecorded) extends TicketRepository {
            public function __construct(public array &$act, public array &$reads) {
                // Keine echte DB-Verbindung nötig
            }
            public function findById(int $id): ?Ticket {
                $utc = new \DateTimeZone('UTC');
                return new Ticket(
                    id: $id,
                    ticketNumber: 'INC-2026-00010',
                    type: TicketType::INCIDENT,
                    catalogItemId: null,
                    catalogItemName: null,
                    requesterId: 10,
                    requesterName: 'Max Melder',
                    requesterDepartment: null,
                    assignedAgentId: 5,
                    assignedAgentName: 'Anna Agent',
                    masterTicketId: null,
                    title: 'Test-Ticket',
                    description: 'Beschreibung',
                    category: 'IT',
                    status: TicketStatus::PENDING_CUSTOMER,
                    impact: Impact::MEDIUM,
                    urgency: Urgency::MEDIUM,
                    priority: Priority::P3_MEDIUM,
                    customFields: null,
                    resolutionSummary: null,
                    version: 1,
                    resolvedAt: null,
                    closedAt: null,
                    createdAt: new DateTimeImmutable('2026-10-26 10:00:00', $utc),
                    updatedAt: new DateTimeImmutable('2026-10-26 10:00:00', $utc),
                );
            }
            public function insertComment(int $ticketId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int {
                return 101;
            }
            public function recordTicketActivity(int $ticketId, DateTimeImmutable $nowUtc, ?string $authorName = null, bool $isRequester = false): void {
                $this->act[] = [
                    'ticket_id'    => $ticketId,
                    'now'          => $nowUtc->format('Y-m-d H:i:s'),
                    'author_name'  => $authorName,
                    'is_requester' => $isRequester,
                ];
            }
            public function markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void {
                $this->reads[] = [
                    'ticket_id' => $ticketId,
                    'user_id'   => $userId,
                    'read_at'   => $nowUtc->format('Y-m-d H:i:s'),
                ];
            }
            public function updateStatusWithOptimisticLock(int $ticketId, TicketStatus $newStatus, ?string $resolutionSummary, ?DateTimeImmutable $resolvedAtUtc, ?DateTimeImmutable $closedAtUtc, int $expectedVersion, DateTimeImmutable $nowUtc): bool {
                return true;
            }
            public function findCommentsByTicketId(int $ticketId, bool $includeInternal): array {
                return [
                    new TicketComment(
                        id: 101,
                        ticketId: $ticketId,
                        authorId: 10,
                        authorName: 'Max Melder',
                        authorRole: UserRole::REQUESTER,
                        body: 'Hier ist die Rückmeldung!',
                        isInternal: false,
                        createdAt: new DateTimeImmutable(),
                    ),
                ];
            }
        };

        $mockUserRepo = new class extends UserRepository {
            public function __construct() {}
            public function findById(int $id): ?User {
                $now = new DateTimeImmutable();
                if ($id === 10) {
                    return new User(
                        id: 10,
                        roleId: 4,
                        role: UserRole::REQUESTER,
                        roleName: 'Requester',
                        username: 'max.melder',
                        email: 'max@example.com',
                        passwordHash: '',
                        firstName: 'Max',
                        lastName: 'Melder',
                        department: 'Vertrieb',
                        phone: null,
                        isActive: true,
                        isAnonymized: false,
                        anonymizedAt: null,
                        failedLoginAttempts: 0,
                        lockedUntil: null,
                        lastLoginAt: null,
                        createdAt: $now,
                        updatedAt: $now,
                    );
                }
                return new User(
                    id: $id,
                    roleId: 2,
                    role: UserRole::AGENT,
                    roleName: 'Agent',
                    username: 'anna.agent',
                    email: 'anna@example.com',
                    passwordHash: '',
                    firstName: 'Anna',
                    lastName: 'Agent',
                    department: 'IT',
                    phone: null,
                    isActive: true,
                    isAnonymized: false,
                    anonymizedAt: null,
                    failedLoginAttempts: 0,
                    lockedUntil: null,
                    lastLoginAt: null,
                    createdAt: $now,
                    updatedAt: $now,
                );
            }
        };

        $service = $this->createTicketService($mockRepo, $mockUserRepo, $clock);

        // Melder schreibt Kommentar auf PENDING_CUSTOMER
        $dto = new AddTicketCommentDto(
            ticketId:   10,
            authorId:   10,
            authorRole: UserRole::REQUESTER,
            body:       'Hier ist die Rückmeldung!',
            isInternal: false,
            attachment: null,
            ipAddress:  '127.0.0.1',
            userAgent:  'PHPUnit',
        );

        $service->addComment($dto);

        $this->assertNotEmpty($mockRepo->act, 'recordTicketActivity sollte aufgerufen worden sein');
        $lastAct = end($mockRepo->act);
        $this->assertEquals(10, $lastAct['ticket_id']);
        $this->assertTrue($lastAct['is_requester'], 'Aktivität sollte als Melder-Aktivität markiert sein');
        $this->assertEquals('Max Melder', $lastAct['author_name']);

        $this->assertNotEmpty($mockRepo->reads, 'markTicketReadByUser sollte für den Autor aufgerufen worden sein');
        $lastRead = end($mockRepo->reads);
        $this->assertEquals(10, $lastRead['user_id']);
    }

    private function testMarkTicketReadByUserTracking(): void
    {
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-27 15:30:00', new \DateTimeZone('UTC'));
            }
        };

        $readsRecorded = [];
        $mockRepo = new class($readsRecorded) extends TicketRepository {
            public function __construct(public array &$reads) {}
            public function markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void {
                $this->reads[] = ['ticket_id' => $ticketId, 'user_id' => $userId, 'time' => $nowUtc->format('H:i:s')];
            }
        };

        $mockUserRepo = new class extends UserRepository {
            public function __construct() {}
        };

        $service = $this->createTicketService($mockRepo, $mockUserRepo, $clock);
        $service->markTicketRead(42, 7);

        $this->assertCount(1, $mockRepo->reads);
        $this->assertEquals(42, $mockRepo->reads[0]['ticket_id']);
        $this->assertEquals(7, $mockRepo->reads[0]['user_id']);
        $this->assertEquals('15:30:00', $mockRepo->reads[0]['time']);
    }

    private function testStatusChangeUpdatesActivityAndReadStatus(): void
    {
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-27 16:00:00', new \DateTimeZone('UTC'));
            }
        };

        $acts = [];
        $reads = [];

        $mockRepo = new class($acts, $reads) extends TicketRepository {
            public function __construct(public array &$acts, public array &$reads) {}
            public function findById(int $id): ?Ticket {
                $utc = new \DateTimeZone('UTC');
                return new Ticket(
                    id: $id,
                    ticketNumber: 'INC-2026-00020',
                    type: TicketType::INCIDENT,
                    catalogItemId: null,
                    catalogItemName: null,
                    requesterId: 10,
                    requesterName: 'Max Melder',
                    requesterDepartment: null,
                    assignedAgentId: 5,
                    assignedAgentName: 'Anna Agent',
                    masterTicketId: null,
                    title: 'Test',
                    description: 'Test',
                    category: 'IT',
                    status: TicketStatus::IN_PROGRESS,
                    impact: Impact::MEDIUM,
                    urgency: Urgency::MEDIUM,
                    priority: Priority::P3_MEDIUM,
                    customFields: null,
                    resolutionSummary: null,
                    version: 1,
                    resolvedAt: null,
                    closedAt: null,
                    createdAt: new DateTimeImmutable('2026-10-26 10:00:00', $utc),
                    updatedAt: new DateTimeImmutable('2026-10-26 10:00:00', $utc),
                );
            }
            public function updateStatusWithOptimisticLock(int $ticketId, TicketStatus $newStatus, ?string $resolutionSummary, ?DateTimeImmutable $resolvedAtUtc, ?DateTimeImmutable $closedAtUtc, int $expectedVersion, DateTimeImmutable $nowUtc): bool {
                return true;
            }
            public function findCommentsByTicketId(int $ticketId, bool $includeInternal): array {
                return [
                    new TicketComment(
                        id: 101,
                        ticketId: $ticketId,
                        authorId: 10,
                        authorName: 'Max Melder',
                        authorRole: UserRole::REQUESTER,
                        body: 'Hier ist die Rückmeldung!',
                        isInternal: false,
                        createdAt: new DateTimeImmutable(),
                    ),
                ];
            }
            public function insertComment(int $ticketId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int {
                return 201;
            }
            public function recordTicketActivity(int $ticketId, DateTimeImmutable $nowUtc, ?string $authorName = null, bool $isRequester = false): void {
                $this->acts[] = ['ticket_id' => $ticketId, 'author' => $authorName, 'is_requester' => $isRequester];
            }
            public function markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void {
                $this->reads[] = ['ticket_id' => $ticketId, 'user_id' => $userId];
            }
        };

        $mockUserRepo = new class extends UserRepository {
            public function __construct() {}
            public function findById(int $id): ?User {
                $now = new DateTimeImmutable();
                return new User(
                    id: $id,
                    roleId: 2,
                    role: UserRole::AGENT,
                    roleName: 'Agent',
                    username: 'anna.agent',
                    email: 'anna@example.com',
                    passwordHash: '',
                    firstName: 'Anna',
                    lastName: 'Agent',
                    department: 'IT',
                    phone: null,
                    isActive: true,
                    isAnonymized: false,
                    anonymizedAt: null,
                    failedLoginAttempts: 0,
                    lockedUntil: null,
                    lastLoginAt: null,
                    createdAt: $now,
                    updatedAt: $now,
                );
            }
        };

        $service = $this->createTicketService($mockRepo, $mockUserRepo, $clock);

        $service->changeStatus(new ChangeTicketStatusDto(
            ticketId: 20,
            targetStatus: TicketStatus::PENDING_CUSTOMER,
            expectedVersion: 1,
            actorUserId: 5,
            actorRole: UserRole::AGENT,
            resolutionSummary: null,
            comment: 'Warten auf Kundenangaben',
            isInternalComment: true,
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit',
        ));

        $this->assertNotEmpty($mockRepo->acts);
        $this->assertEquals('Anna Agent', $mockRepo->acts[0]['author']);
        $this->assertFalse($mockRepo->acts[0]['is_requester']);
        $this->assertNotEmpty($mockRepo->reads);
        $this->assertEquals(5, $mockRepo->reads[0]['user_id']);
    }

    private function testActivityFilterLogic(): void
    {
        // Prüft die Filterkriterien für needs_attention und waiting_on_others
        $utc = new \DateTimeZone('UTC');
        $now = new DateTimeImmutable('2026-10-27 10:00:00', $utc);

        $t1 = new Ticket(
            id: 1,
            ticketNumber: 'INC-1',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 10,
            requesterName: 'Kunde',
            requesterDepartment: null,
            assignedAgentId: 5,
            assignedAgentName: 'Agent',
            masterTicketId: null,
            title: 'Kundenantwort',
            description: '',
            category: 'IT',
            status: TicketStatus::IN_PROGRESS,
            impact: Impact::MEDIUM,
            urgency: Urgency::MEDIUM,
            priority: Priority::P3_MEDIUM,
            customFields: null,
            resolutionSummary: null,
            version: 2,
            resolvedAt: null,
            closedAt: null,
            createdAt: $now,
            updatedAt: $now,
            lastActivityAt: $now,
            lastActivityAuthorName: 'Kunde',
            lastActivityIsRequester: true,
            hasUnreadUpdate: true,
        );

        $t2 = new Ticket(
            id: 2,
            ticketNumber: 'INC-2',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 10,
            requesterName: 'Kunde',
            requesterDepartment: null,
            assignedAgentId: 5,
            assignedAgentName: 'Agent',
            masterTicketId: null,
            title: 'Wartet auf Melder',
            description: '',
            category: 'IT',
            status: TicketStatus::PENDING_CUSTOMER,
            impact: Impact::MEDIUM,
            urgency: Urgency::MEDIUM,
            priority: Priority::P3_MEDIUM,
            customFields: null,
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: $now,
            updatedAt: $now,
            lastActivityAt: $now,
            lastActivityAuthorName: 'Agent',
            lastActivityIsRequester: false,
            hasUnreadUpdate: false,
        );

        $tickets = [$t1, $t2];

        // Filter: needs_attention -> sollte t1 finden
        $needsAttention = array_filter($tickets, fn(Ticket $t) => $t->hasCustomerResponse() || $t->hasUnreadUpdate);
        $this->assertCount(1, $needsAttention);
        $this->assertEquals(1, reset($needsAttention)->id);

        // Filter: waiting_on_others -> sollte t2 finden
        $waitingOnOthers = array_filter($tickets, fn(Ticket $t) => $t->isWaitingForResponse());
        $this->assertCount(1, $waitingOnOthers);
        $this->assertEquals(2, reset($waitingOnOthers)->id);
    }

    private function createTicketService(TicketRepository $repo, UserRepository $userRepo, ClockInterface $clock): TicketService
    {
        $pdo = new class extends PDO {
            public bool $inTx = false;
            public function __construct() {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }
        };

        $auditRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(\App\DTOs\RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $clock);
        $stateMachine = new TicketStateMachine();
        $eventDispatcher = new EventDispatcher();
        $slaRepo = new class extends SlaRepository {
            public function __construct() {}
            public function findActiveRoutingRules(): array { return []; }
            public function findById(int $id): ?\App\Models\SlaProfile { return null; }
            public function findActiveProfileByPriority(Priority $priority): ?\App\Models\SlaProfile { return null; }
            public function getStandardPriority(Impact $i, Urgency $u): Priority { return Priority::P3_MEDIUM; }
        };
        $catalogValidator = new \App\Services\ServiceCatalogValidator();
        $priorityMatrix = (new \ReflectionClass(PriorityMatrixService::class))->newInstanceWithoutConstructor();
        $slaCalc = (new \ReflectionClass(SlaCalculatorService::class))->newInstanceWithoutConstructor();
        $attachmentService = (new \ReflectionClass(AttachmentService::class))->newInstanceWithoutConstructor();

        return new TicketService(
            pdo: $pdo,
            ticketRepository: $repo,
            userRepository: $userRepo,
            slaRepository: $slaRepo,
            stateMachine: $stateMachine,
            catalogValidator: $catalogValidator,
            priorityMatrix: $priorityMatrix,
            slaCalculator: $slaCalc,
            attachmentService: $attachmentService,
            auditLogger: $auditLogger,
            eventDispatcher: $eventDispatcher,
            clock: $clock,
        );
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: $message");
        }
    }

    private function assertFalse(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion failed: $message");
        }
    }

    private function assertEquals(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $eStr = var_export($expected, true);
            $aStr = var_export($actual, true);
            throw new RuntimeException("Assertion failed: Expected $eStr but got $aStr. $message");
        }
    }

    private function assertNull(mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException("Assertion failed: Expected null but got " . var_export($actual, true) . ". $message");
        }
    }

    private function assertNotEmpty(mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if (empty($actual)) {
            throw new RuntimeException("Assertion failed: Expected not empty. $message");
        }
    }

    private function assertCount(int $expectedCount, array|\Countable $actual, string $message = ''): void
    {
        $this->assertions++;
        $actualCount = count($actual);
        if ($expectedCount !== $actualCount) {
            throw new RuntimeException("Assertion failed: Expected count $expectedCount but got $actualCount. $message");
        }
    }
}
