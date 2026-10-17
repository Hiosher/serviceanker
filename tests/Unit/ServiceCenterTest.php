<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\CreateIncidentDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveServiceCenterDto;
use App\DTOs\TicketFilterDto;
use App\DTOs\TransferTicketServiceCenterDto;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\TicketTransferredEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AuditLog;
use App\Models\RoutingRule;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AttachmentService;
use App\Services\AuditLoggerService;
use App\Services\PriorityMatrixService;
use App\Services\ServiceCatalogValidator;
use App\Services\ServiceCenterService;
use App\Services\SlaCalculatorService;
use App\Services\TicketService;
use App\Services\TicketStateMachine;
use App\Services\TicketTransferService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockServiceCenterPdo')) {
    final class MockServiceCenterPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginTransactionCalls++; $this->inTx = true; return true; }
        public function commit(): bool { $this->commitCalls++; $this->inTx = false; return true; }
        public function rollBack(): bool { $this->rollBackCalls++; $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
    }
}

final class InMemoryServiceCenterRepository extends ServiceCenterRepository
{
    /** @var array<int, ServiceCenter> */
    public array $centers = [];
    /** @var array<int, list<int>> centerId => userIds */
    public array $assignedUsers = [];
    private int $autoIncrement = 1;

    public function __construct() {}

    public function findById(int $id): ?ServiceCenter
    {
        return $this->centers[$id] ?? null;
    }

    public function findBySlug(string $slug): ?ServiceCenter
    {
        foreach ($this->centers as $c) {
            if ($c->slug === $slug) {
                return $c;
            }
        }
        return null;
    }

    public function findAll(): array
    {
        return array_values($this->centers);
    }

    public function findAllActive(): array
    {
        return array_values(array_filter($this->centers, fn($c) => $c->isActive));
    }

    public function findCentersForUser(int $userId): array
    {
        $result = [];
        foreach ($this->assignedUsers as $cId => $userIds) {
            if (in_array($userId, $userIds, true) && isset($this->centers[$cId])) {
                $result[] = $this->centers[$cId];
            }
        }
        return $result;
    }

    public function isUserAssignedToCenter(int $centerId, int $userId): bool
    {
        $users = $this->assignedUsers[$centerId] ?? [];
        return in_array($userId, $users, true);
    }

    public function findAssignedUserIds(int $centerId): array
    {
        return $this->assignedUsers[$centerId] ?? [];
    }

    public function syncAgentsForCenter(int $centerId, array $userIds, ?int $primaryUserId = null): void
    {
        $this->assignedUsers[$centerId] = array_values(array_unique(array_map('intval', $userIds)));
    }

    public function insert(SaveServiceCenterDto $dto, DateTimeImmutable $nowUtc): int
    {
        $id = $this->autoIncrement++;
        $saved = new ServiceCenter(
            id:                  $id,
            slug:                $dto->slug,
            codePrefix:          $dto->codePrefix,
            name:                $dto->name,
            description:         $dto->description,
            contactEmail:        $dto->contactEmail,
            defaultSlaProfileId: $dto->defaultSlaProfileId,
            isConfidential:      $dto->isConfidential,
            isActive:            $dto->isActive,
            createdAt:           $nowUtc,
            updatedAt:           $nowUtc,
            assignedAgentCount:  0,
            openTicketCount:     0,
        );
        $this->centers[$id] = $saved;
        return $id;
    }

    public function update(SaveServiceCenterDto $dto, DateTimeImmutable $nowUtc): void
    {
        if ($dto->id === null || !isset($this->centers[$dto->id])) {
            return;
        }
        $existing = $this->centers[$dto->id];
        $this->centers[$dto->id] = new ServiceCenter(
            id:                  $existing->id,
            slug:                $dto->slug,
            codePrefix:          $dto->codePrefix,
            name:                $dto->name,
            description:         $dto->description,
            contactEmail:        $dto->contactEmail,
            defaultSlaProfileId: $dto->defaultSlaProfileId,
            isConfidential:      $dto->isConfidential,
            isActive:            $dto->isActive,
            createdAt:           $existing->createdAt,
            updatedAt:           $nowUtc,
            assignedAgentCount:  $existing->assignedAgentCount,
            openTicketCount:     $existing->openTicketCount,
        );
    }

    public function addCenter(ServiceCenter $center): void
    {
        $this->centers[$center->id] = $center;
        if ($center->id >= $this->autoIncrement) {
            $this->autoIncrement = $center->id + 1;
        }
    }
}

final class InMemoryTicketRepository extends TicketRepository
{
    /** @var array<int, Ticket> */
    public array $tickets = [];
    /** @var list<array{ticketId: int, authorId: int, body: string, isInternal: bool, createdAt: DateTimeImmutable}> */
    public array $comments = [];
    public bool $forceLockFailure = false;
    private int $autoIncrement = 1;

    public function __construct() {}

    public function findById(int $id): ?Ticket
    {
        return $this->tickets[$id] ?? null;
    }

    public function insertTicket(
        string $ticketNumber,
        TicketType $type,
        ?int $catalogItemId,
        int $requesterId,
        ?int $assignedAgentId,
        string $title,
        string $description,
        string $category,
        TicketStatus $status,
        Impact $impact,
        Urgency $urgency,
        Priority $priority,
        ?array $customFields,
        DateTimeImmutable $nowUtc,
        int $serviceCenterId = 1,
    ): int {
        $id = $this->autoIncrement++;
        $saved = new Ticket(
            id:                  $id,
            ticketNumber:        $ticketNumber,
            type:                $type,
            catalogItemId:       $catalogItemId,
            catalogItemName:     null,
            requesterId:         $requesterId,
            requesterName:       'Requester User',
            requesterDepartment: 'Marketing',
            assignedAgentId:     $assignedAgentId,
            assignedAgentName:   $assignedAgentId !== null ? 'Agent #' . $assignedAgentId : null,
            masterTicketId:      null,
            title:               $title,
            description:         $description,
            category:            $category,
            status:              $status,
            impact:              $impact,
            urgency:             $urgency,
            priority:            $priority,
            customFields:        $customFields,
            resolutionSummary:   null,
            version:             1,
            resolvedAt:          null,
            closedAt:            null,
            createdAt:           $nowUtc,
            updatedAt:           $nowUtc,
            serviceCenterId:     $serviceCenterId,
            serviceCenterName:   $serviceCenterId === 2 ? 'Personalwesen & HR' : 'IT Service Desk',
        );
        $this->tickets[$id] = $saved;
        return $id;
    }

    public function addTicket(Ticket $ticket): Ticket
    {
        $id = $ticket->id ?: $this->autoIncrement++;
        $saved = new Ticket(
            id:                  $id,
            ticketNumber:        $ticket->ticketNumber ?: 'TICK-' . $id,
            type:                $ticket->type,
            catalogItemId:       $ticket->catalogItemId,
            catalogItemName:     $ticket->catalogItemName,
            requesterId:         $ticket->requesterId,
            requesterName:       $ticket->requesterName ?: 'Requester User',
            requesterDepartment: $ticket->requesterDepartment ?: 'Marketing',
            assignedAgentId:     $ticket->assignedAgentId,
            assignedAgentName:   $ticket->assignedAgentName,
            masterTicketId:      $ticket->masterTicketId,
            title:               $ticket->title,
            description:         $ticket->description,
            category:            $ticket->category,
            status:              $ticket->status,
            impact:              $ticket->impact,
            urgency:             $ticket->urgency,
            priority:            $ticket->priority,
            customFields:        $ticket->customFields,
            resolutionSummary:   $ticket->resolutionSummary,
            version:             $ticket->version,
            resolvedAt:          $ticket->resolvedAt,
            closedAt:            $ticket->closedAt,
            createdAt:           $ticket->createdAt,
            updatedAt:           $ticket->updatedAt,
            serviceCenterId:     $ticket->serviceCenterId,
            serviceCenterName:   $ticket->serviceCenterName,
        );
        $this->tickets[$id] = $saved;
        if ($id >= $this->autoIncrement) {
            $this->autoIncrement = $id + 1;
        }
        return $saved;
    }

    public function transferServiceCenterWithOptimisticLock(
        int $ticketId,
        int $targetServiceCenterId,
        ?int $targetAgentId,
        TicketStatus $newStatus,
        int $expectedVersion,
        DateTimeImmutable $nowUtc,
    ): bool {
        if ($this->forceLockFailure) {
            return false;
        }

        $ticket = $this->tickets[$ticketId] ?? null;
        if ($ticket === null || $ticket->version !== $expectedVersion) {
            return false;
        }

        $this->tickets[$ticketId] = new Ticket(
            id:                  $ticket->id,
            ticketNumber:        $ticket->ticketNumber,
            type:                $ticket->type,
            catalogItemId:       $ticket->catalogItemId,
            catalogItemName:     $ticket->catalogItemName,
            requesterId:         $ticket->requesterId,
            requesterName:       $ticket->requesterName,
            requesterDepartment: $ticket->requesterDepartment,
            assignedAgentId:     $targetAgentId,
            assignedAgentName:   $targetAgentId !== null ? 'Agent #' . $targetAgentId : null,
            masterTicketId:      $ticket->masterTicketId,
            title:               $ticket->title,
            description:         $ticket->description,
            category:            $ticket->category,
            status:              $newStatus,
            impact:              $ticket->impact,
            urgency:             $ticket->urgency,
            priority:            $ticket->priority,
            customFields:        $ticket->customFields,
            resolutionSummary:   $ticket->resolutionSummary,
            version:             $ticket->version + 1,
            resolvedAt:          $ticket->resolvedAt,
            closedAt:            $ticket->closedAt,
            createdAt:           $ticket->createdAt,
            updatedAt:           $nowUtc,
            serviceCenterId:     $targetServiceCenterId,
            serviceCenterName:   'Updated Center',
        );

        return true;
    }

    public function insertComment(int $ticketId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int
    {
        $this->comments[] = [
            'ticketId'   => $ticketId,
            'authorId'   => $authorId,
            'body'       => $body,
            'isInternal' => $isInternal,
            'createdAt'  => $nowUtc,
        ];
        return count($this->comments);
    }

    public function findByFilter(TicketFilterDto $filter): array
    {
        return array_values(array_filter($this->tickets, function (Ticket $t) use ($filter) {
            if ($filter->serviceCenterId !== null && $t->serviceCenterId !== $filter->serviceCenterId) {
                return false;
            }
            if ($filter->allowedServiceCenterIds !== null && !in_array($t->serviceCenterId, $filter->allowedServiceCenterIds, true)) {
                return false;
            }
            if ($filter->requesterId !== null && $t->requesterId !== $filter->requesterId) {
                return false;
            }
            return true;
        }));
    }

    public function countByFilter(TicketFilterDto $filter): int
    {
        return count($this->findByFilter($filter));
    }

    public function findCommentsByTicketId(int $ticketId, bool $includeInternal = true): array
    {
        return [];
    }

    public function findAttachmentsByTicketId(int $ticketId, bool $includeInternal = true): array
    {
        return [];
    }

    /** @var array<int, ServiceCatalogItem> */
    public array $catalogItems = [];

    public function findCatalogItemById(int $catalogItemId): ?ServiceCatalogItem
    {
        return $this->catalogItems[$catalogItemId] ?? null;
    }
}

final class InMemoryUserRepository extends UserRepository
{
    /** @var array<int, User> */
    public array $users = [];
    /** @var array<int, list<string>> roleId => permissions */
    public array $rolePermissions = [];

    public function __construct() {}

    public function findById(int $id): ?User
    {
        return $this->users[$id] ?? null;
    }

    public function findPermissionSlugsByRoleId(int $roleId): array
    {
        return $this->rolePermissions[$roleId] ?? [];
    }

    public function findAssignableStaff(): array
    {
        return array_values(array_filter($this->users, fn($u) => $u->role->isStaff()));
    }
}

final class InMemoryAuditLogRepository extends AuditLogRepository
{
    /** @var list<AuditLog> */
    public array $logs = [];
    public bool $failInsert = false;
    private int $autoIncrement = 1;

    public function __construct() {}

    public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
    {
        if ($this->failInsert) {
            throw new RuntimeException('Database failure on audit_logs insert.');
        }
        $id = $this->autoIncrement++;
        $this->logs[] = new AuditLog(
            id:            $id,
            actorUserId:   $dto->actorUserId,
            actorUsername: $dto->actorUserId !== null ? 'user_' . $dto->actorUserId : null,
            actorFullName: $dto->actorUserId !== null ? 'User #' . $dto->actorUserId : null,
            entityType:    $dto->entityType,
            entityId:      $dto->entityId,
            action:        $dto->action,
            oldValues:     $dto->oldValues,
            newValues:     $dto->newValues,
            ipAddress:     $dto->ipAddress,
            userAgent:     $dto->userAgent,
            createdAt:     $createdAtUtc,
        );
        return $id;
    }
}

/**
 * Unit-Test-Suite für Feature F-002: Multi-Service-Center (ESM), Agent-Zuordnung & Ticket-Verschiebung
 */
final class ServiceCenterTest
{
    private int $assertions = 0;
    private MockServiceCenterPdo $pdo;
    private ClockInterface $clock;
    private InMemoryServiceCenterRepository $centerRepo;
    private InMemoryTicketRepository $ticketRepo;
    private InMemoryUserRepository $userRepo;
    private InMemoryAuditLogRepository $auditLogRepo;
    private EventDispatcher $dispatcher;
    /** @var list<object> */
    private array $dispatchedEvents = [];
    /** @var list<RoutingRule> */
    public array $routingRules = [];
    private AuditLoggerService $auditLogger;
    private ServiceCenterService $centerService;
    private TicketTransferService $transferService;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-17 14:00:00');
            }
        };

        $this->setUp();
    }

    private function setUp(): void
    {
        $this->pdo          = new MockServiceCenterPdo();
        $this->centerRepo   = new InMemoryServiceCenterRepository();
        $this->ticketRepo   = new InMemoryTicketRepository();
        $this->userRepo     = new InMemoryUserRepository();
        $this->auditLogRepo = new InMemoryAuditLogRepository();
        $this->dispatchedEvents = [];
        $this->routingRules     = [];
        $this->dispatcher       = new EventDispatcher();
        $this->dispatcher->listen(TicketTransferredEvent::class, function (TicketTransferredEvent $event): void {
            $this->dispatchedEvents[] = $event;
        });

        $this->auditLogger     = new AuditLoggerService($this->auditLogRepo, $this->clock);
        $this->centerService   = new ServiceCenterService($this->pdo, $this->centerRepo, $this->userRepo, $this->auditLogger, $this->clock);
        $this->transferService = new TicketTransferService(
            pdo:                     $this->pdo,
            ticketRepository:        $this->ticketRepo,
            serviceCenterRepository: $this->centerRepo,
            userRepository:          $this->userRepo,
            auditLogger:             $this->auditLogger,
            eventDispatcher:         $this->dispatcher,
            clock:                   $this->clock,
        );

        // Initialisiere Basis-Service-Center: IT (ID 1), HR (ID 2, vertraulich)
        $this->centerRepo->addCenter(new ServiceCenter(
            id:             1,
            slug:           'it',
            codePrefix:     'IT',
            name:           'IT Service Desk',
            description:    'Zentraler IT-Support',
            contactEmail:   'it-support@test.local',
            isConfidential: false,
            isActive:       true,
            createdAt:      $this->clock->now(),
            updatedAt:      $this->clock->now(),
        ));

        $this->centerRepo->addCenter(new ServiceCenter(
            id:             2,
            slug:           'hr',
            codePrefix:     'HR',
            name:           'Personalwesen & HR',
            description:    'Mitarbeiterangelegenheiten',
            contactEmail:   'hr-service@test.local',
            isConfidential: true,
            isActive:       true,
            createdAt:      $this->clock->now(),
            updatedAt:      $this->clock->now(),
        ));

        // Initialisiere Test-Benutzer
        $this->userRepo->users[1]  = $this->createUser(1, 'it_agent', 'it_agent@test.local', 'IT', 'Agent', UserRole::AGENT, 10, 'IT');
        $this->userRepo->users[2]  = $this->createUser(2, 'hr_agent', 'hr_agent@test.local', 'HR', 'Agent', UserRole::AGENT, 11, 'HR');
        $this->userRepo->users[3]  = $this->createUser(3, 'dual_agent', 'dual_agent@test.local', 'Dual', 'Agent', UserRole::AGENT, 10, 'Operations');
        $this->userRepo->users[4]  = $this->createUser(4, 'admin', 'admin@test.local', 'System', 'Admin', UserRole::ADMIN, 1, 'Management');
        $this->userRepo->users[99] = $this->createUser(99, 'requester', 'requester@test.local', 'Requester', 'User', UserRole::REQUESTER, 20, 'Marketing');

        // Rollenberechtigungen
        $this->userRepo->rolePermissions[10] = ['ticket.view.all', 'ticket.transfer_center']; // IT Agent
        $this->userRepo->rolePermissions[11] = ['ticket.view.all', 'ticket.transfer_center']; // HR Agent
        $this->userRepo->rolePermissions[1]  = ['service_center.manage', 'service_center.view_all', 'ticket.transfer_center', 'ticket.view.all']; // Admin
        $this->userRepo->rolePermissions[20] = ['ticket.create']; // Requester

        // Center-Zuordnungen:
        // IT Center (1): User 1, User 3
        $this->centerRepo->assignedUsers[1] = [1, 3];
        // HR Center (2): User 2, User 3
        $this->centerRepo->assignedUsers[2] = [2, 3];
    }

    public function runAll(): void
    {
        $this->testServiceCenterEntityAndDto();
        $this->testServiceCenterServiceCreateAndUpdate();
        $this->testServiceCenterAgentSyncNm();
        $this->testConfidentialityBarrier();
        $this->testSystemWideViewAllAccess();
        $this->testTicketTransferDecouplesAgentIfNotInTargetCenter();
        $this->testTicketTransferRetainsAgentIfMemberOfTargetCenter();
        $this->testTicketTransferExplicitTargetAgent();
        $this->testTicketTransferValidationFailures();
        $this->testTicketTransferOptimisticLocking();
        $this->testAtomicAuditTrailRollbackOnFailure();
        $this->testTicketCreationRoutingResolution();

        echo "[OK] ServiceCenterTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testServiceCenterEntityAndDto(): void
    {
        $now = $this->clock->now();
        $center = new ServiceCenter(
            id:                  5,
            slug:                'facility',
            codePrefix:          'FAC',
            name:                'Facility Management',
            description:         'Gebäude und Büromanagement',
            contactEmail:        'facility@test.local',
            defaultSlaProfileId: 1,
            isConfidential:      false,
            isActive:            true,
            createdAt:           $now,
            updatedAt:           $now,
            assignedAgentCount:  3,
            openTicketCount:     12,
        );

        $this->assertSame(5, $center->id, 'ServiceCenter ID');
        $this->assertSame('facility', $center->slug, 'ServiceCenter slug');
        $this->assertSame('FAC', $center->codePrefix, 'ServiceCenter codePrefix');
        $this->assertSame('Facility Management', $center->name, 'ServiceCenter name');
        $this->assertFalse($center->isConfidential, 'ServiceCenter isConfidential');
        $this->assertTrue($center->isActive, 'ServiceCenter isActive');
        $this->assertSame(3, $center->assignedAgentCount, 'Assigned agent count');
        $this->assertSame(12, $center->openTicketCount, 'Open ticket count');

        $saveDto = new SaveServiceCenterDto(
            id:             null,
            slug:           'finance',
            codePrefix:     'FIN',
            name:           'Finanzbuchhaltung',
            description:    'Buchhaltung & Rechnungen',
            contactEmail:   'finance@test.local',
            isConfidential: true,
            isActive:       true,
            agentUserIds:   [1, 2],
        );

        $this->assertSame('finance', $saveDto->slug, 'SaveServiceCenterDto slug');
        $this->assertSame('FIN', $saveDto->codePrefix, 'SaveServiceCenterDto codePrefix');
        $this->assertTrue($saveDto->isConfidential, 'SaveServiceCenterDto isConfidential');
        $this->assertSame([1, 2], $saveDto->agentUserIds, 'SaveServiceCenterDto agentUserIds');

        $transferDto = new TransferTicketServiceCenterDto(
            ticketId:              10,
            targetServiceCenterId: 2,
            targetAgentId:         2,
            transferReason:        'Fachliche Übergabe an HR',
            actorUserId:           1,
            expectedVersion:       1,
        );

        $this->assertSame(10, $transferDto->ticketId, 'TransferTicketServiceCenterDto ticketId');
        $this->assertSame(2, $transferDto->targetServiceCenterId, 'TransferTicketServiceCenterDto targetServiceCenterId');
        $this->assertSame('Fachliche Übergabe an HR', $transferDto->transferReason, 'TransferTicketServiceCenterDto reason');
    }

    private function testServiceCenterServiceCreateAndUpdate(): void
    {
        $dto = new SaveServiceCenterDto(
            id:             null,
            slug:           'legal',
            codePrefix:     'LEG',
            name:           'Rechtsabteilung',
            description:    'Verträge und Compliance',
            contactEmail:   'legal@test.local',
            isConfidential: true,
            isActive:       true,
            agentUserIds:   [2],
        );

        $created = $this->centerService->createCenter($dto, actorUserId: 4);

        $this->assertNotNull($created->id, 'Created center has an ID');
        $this->assertSame('legal', $created->slug, 'Created center slug');
        $this->assertSame('LEG', $created->codePrefix, 'Created center codePrefix');
        $this->assertTrue($created->isConfidential, 'Created center is confidential');
        $this->assertTrue($this->centerRepo->isUserAssignedToCenter($created->id, 2), 'Agent 2 assigned to legal');

        // Audit Log prüfen
        $lastLog = end($this->auditLogRepo->logs);
        $this->assertInstanceOf(AuditLog::class, $lastLog, 'Audit log recorded for center creation');
        $this->assertSame('service_center_created', $lastLog->action, 'Audit action is service_center_created');
        $this->assertSame(4, $lastLog->actorUserId, 'Audit actor is admin');

        // Update
        $updateDto = new SaveServiceCenterDto(
            id:             $created->id,
            slug:           'legal',
            codePrefix:     'LEG',
            name:           'Rechtsabteilung & Compliance',
            description:    'Aktualisierte Beschreibung',
            contactEmail:   'compliance@test.local',
            isConfidential: true,
            isActive:       true,
        );

        $updated = $this->centerService->updateCenter($updateDto, actorUserId: 4);
        $this->assertSame('Rechtsabteilung & Compliance', $updated->name, 'Updated center name');
        $this->assertSame('compliance@test.local', $updated->contactEmail, 'Updated center contactEmail');

        // Validierungsfehler: ungültiger Slug
        $invalidDto = new SaveServiceCenterDto(
            id:             null,
            slug:           'INVALID SLUG!',
            codePrefix:     'INV',
            name:           'Invalid Center',
            description:    null,
            contactEmail:   null,
            isConfidential: false,
            isActive:       true,
        );

        $caught = false;
        try {
            $this->centerService->createCenter($invalidDto, actorUserId: 4);
        } catch (ValidationException $e) {
            $caught = true;
        }
        $this->assertTrue($caught, 'ValidationException thrown for invalid slug format');
    }

    private function testServiceCenterAgentSyncNm(): void
    {
        // Initial hat Center 1 (IT) die User 1 und 3
        $assigned = $this->centerService->getAssignedUserIds(1);
        $this->assertSame([1, 3], $assigned, 'Initial agents for IT center');

        // Sync auf User 2 und 4
        $this->centerService->syncAgents(centerId: 1, userIds: [2, 4], actorUserId: 4);

        $newAssigned = $this->centerService->getAssignedUserIds(1);
        $this->assertSame([2, 4], $newAssigned, 'Synced agents for IT center');
        $this->assertTrue($this->centerService->isUserAssigned(1, 2), 'User 2 now assigned to IT');
        $this->assertFalse($this->centerService->isUserAssigned(1, 1), 'User 1 no longer assigned to IT');

        // Rollen zurück auf [1, 3]
        $this->centerService->syncAgents(centerId: 1, userIds: [1, 3], actorUserId: 4);
    }

    private function testConfidentialityBarrier(): void
    {
        // Erstelle ein Ticket im vertraulichen HR-Center (ID 2)
        $hrTicket = $this->ticketRepo->addTicket($this->createTicket(
            id:                1,
            ticketNumber:      'HR-2026-0001',
            serviceCenterId:   2,
            serviceCenterName: 'Personalwesen & HR',
            requesterId:       99,
        ));

        // Melder (Requester ID 99) darf sein eigenes Ticket immer sehen
        $ticketService = $this->buildTicketService();
        $detailsForRequester = $ticketService->getTicketDetailsForUser($hrTicket->id, viewerUserId: 99, viewerRole: UserRole::REQUESTER, canViewAll: false);
        $this->assertSame($hrTicket->id, $detailsForRequester['ticket']->id, 'Requester can view their own confidential ticket');

        // IT Agent (User 1) ist NICHT Mitglied im HR-Center -> Zugriff MUSS verweigert werden
        $blocked = false;
        try {
            $ticketService->getTicketDetailsForUser($hrTicket->id, viewerUserId: 1, viewerRole: UserRole::AGENT, canViewAll: true);
        } catch (AuthorizationException $e) {
            $blocked = true;
            $this->assertTrue(str_contains($e->getMessage(), 'vertrauliche Tickets'), 'Error message contains confidentiality notice');
        }
        $this->assertTrue($blocked, 'IT Agent cannot view HR confidential ticket');

        // HR Agent (User 2) ist Mitglied im HR-Center -> Zugriff MUSS erlaubt sein
        $detailsForHrAgent = $ticketService->getTicketDetailsForUser($hrTicket->id, viewerUserId: 2, viewerRole: UserRole::AGENT, canViewAll: true);
        $this->assertSame($hrTicket->id, $detailsForHrAgent['ticket']->id, 'HR Agent can view HR confidential ticket');

        // Dual Agent (User 3) ist Mitglied in BEIDEN Centern -> Zugriff MUSS erlaubt sein
        $detailsForDualAgent = $ticketService->getTicketDetailsForUser($hrTicket->id, viewerUserId: 3, viewerRole: UserRole::AGENT, canViewAll: true);
        $this->assertSame($hrTicket->id, $detailsForDualAgent['ticket']->id, 'Dual Agent can view HR confidential ticket');
    }

    private function testSystemWideViewAllAccess(): void
    {
        $hrTicket = $this->ticketRepo->tickets[1] ?? null;
        if ($hrTicket === null) {
            $this->assertTrue(false, 'HR ticket exists');
            return;
        }

        $ticketService = $this->buildTicketService();

        // Admin (User 4) besitzt service_center.view_all -> Zugriff MUSS erlaubt sein
        $detailsForAdmin = $ticketService->getTicketDetailsForUser($hrTicket->id, viewerUserId: 4, viewerRole: UserRole::ADMIN, canViewAll: true);
        $this->assertSame($hrTicket->id, $detailsForAdmin['ticket']->id, 'Admin can view HR confidential ticket');
    }

    private function testTicketTransferDecouplesAgentIfNotInTargetCenter(): void
    {
        // Ticket in IT (Center 1), zugewiesen an Agent 1 (nur IT), Status IN_PROGRESS
        $ticket = $this->ticketRepo->addTicket($this->createTicket(
            id:                5,
            ticketNumber:      'IT-2026-0005',
            status:            TicketStatus::IN_PROGRESS,
            assignedAgentId:   1,
            serviceCenterId:   1,
            serviceCenterName: 'IT Service Desk',
            version:           1,
        ));

        $dto = new TransferTicketServiceCenterDto(
            ticketId:              $ticket->id,
            targetServiceCenterId: 2, // HR Center
            targetAgentId:         null,
            transferReason:        'Zuständigkeit liegt beim Personalwesen (Vertragsprüfung)',
            actorUserId:           1, // IT Agent führt Transfer durch
            expectedVersion:       1,
        );

        $transferred = $this->transferService->transferToServiceCenter($dto);

        // Prüfungen:
        // 1. Center gewechselt auf 2 (HR)
        $this->assertSame(2, $transferred->serviceCenterId, 'Service center updated to HR (2)');
        // 2. Agent 1 entkoppelt, da nicht im HR-Center
        $this->assertNull($transferred->assignedAgentId, 'Agent 1 decoupled because not in target center');
        // 3. Status auf NEW zurückgesetzt (da Bearbeiter entkoppelt wurde)
        $this->assertSame(TicketStatus::NEW, $transferred->status, 'Status reset to NEW');
        // 4. Version inkrementiert
        $this->assertSame(2, $transferred->version, 'Version incremented to 2');

        // 5. Interner Kommentar hinterlegt
        $lastComment = end($this->ticketRepo->comments);
        $this->assertNotNull($lastComment, 'Internal comment added');
        $this->assertTrue($lastComment['isInternal'], 'Comment is marked internal');
        $this->assertTrue(str_contains($lastComment['body'], 'Zuständigkeit liegt beim Personalwesen'), 'Comment contains transfer reason');

        // 6. Domain-Event abgefeuert
        $lastEvent = end($this->dispatchedEvents);
        $this->assertInstanceOf(TicketTransferredEvent::class, $lastEvent, 'TicketTransferredEvent dispatched');
        $this->assertSame(1, $lastEvent->sourceServiceCenter->id, 'Source center in event is IT');
        $this->assertSame(2, $lastEvent->targetServiceCenter->id, 'Target center in event is HR');

        // 7. Audit-Trail geschrieben
        $lastLog = end($this->auditLogRepo->logs);
        $this->assertSame('service_center_transferred', $lastLog->action, 'Audit action is service_center_transferred');
        $this->assertSame(1, $lastLog->actorUserId, 'Audit actor is user 1');
    }

    private function testTicketTransferRetainsAgentIfMemberOfTargetCenter(): void
    {
        // Ticket in IT (Center 1), zugewiesen an Agent 3 (Mitglied in IT UND HR), Status IN_PROGRESS
        $ticket = $this->ticketRepo->addTicket($this->createTicket(
            id:                6,
            ticketNumber:      'IT-2026-0006',
            status:            TicketStatus::IN_PROGRESS,
            assignedAgentId:   3,
            serviceCenterId:   1,
            serviceCenterName: 'IT Service Desk',
            version:           1,
        ));

        $dto = new TransferTicketServiceCenterDto(
            ticketId:              $ticket->id,
            targetServiceCenterId: 2, // HR Center
            targetAgentId:         null,
            transferReason:        'Wechsel in den HR-Bereich, Agent 3 betreut Vorgang weiter',
            actorUserId:           3,
            expectedVersion:       1,
        );

        $transferred = $this->transferService->transferToServiceCenter($dto);

        // Da Agent 3 auch im Ziel-Center Mitglied ist, bleibt er zugewiesen und Status bleibt IN_PROGRESS
        $this->assertSame(2, $transferred->serviceCenterId, 'Service center updated to HR');
        $this->assertSame(3, $transferred->assignedAgentId, 'Agent 3 retained because member of target center');
        $this->assertSame(TicketStatus::IN_PROGRESS, $transferred->status, 'Status remains IN_PROGRESS');
    }

    private function testTicketTransferExplicitTargetAgent(): void
    {
        // Ticket in IT (Center 1), wird an HR übergeben mit gezielter Zuweisung an Agent 2 (HR Agent)
        $ticket = $this->ticketRepo->addTicket($this->createTicket(
            id:                7,
            ticketNumber:      'IT-2026-0007',
            status:            TicketStatus::NEW,
            assignedAgentId:   null,
            serviceCenterId:   1,
            serviceCenterName: 'IT Service Desk',
            version:           1,
        ));

        $dto = new TransferTicketServiceCenterDto(
            ticketId:              $ticket->id,
            targetServiceCenterId: 2,
            targetAgentId:         2, // HR Agent
            transferReason:        'Direkte Übergabe an HR-Spezialist User 2',
            actorUserId:           1,
            expectedVersion:       1,
        );

        $transferred = $this->transferService->transferToServiceCenter($dto);

        $this->assertSame(2, $transferred->serviceCenterId, 'Service center updated to HR');
        $this->assertSame(2, $transferred->assignedAgentId, 'Agent 2 explicitly assigned');
        $this->assertSame(TicketStatus::ASSIGNED, $transferred->status, 'Status transitioned from NEW to ASSIGNED');
    }

    private function testTicketTransferValidationFailures(): void
    {
        $ticket = $this->ticketRepo->addTicket($this->createTicket(
            id:                8,
            ticketNumber:      'IT-2026-0008',
            status:            TicketStatus::NEW,
            assignedAgentId:   null,
            serviceCenterId:   1,
            serviceCenterName: 'IT Service Desk',
            version:           1,
        ));

        // 1. Transfer ins selbe Center
        $caughtSameCenter = false;
        try {
            $this->transferService->transferToServiceCenter(new TransferTicketServiceCenterDto(
                ticketId:              $ticket->id,
                targetServiceCenterId: 1, // Gleiches Center
                targetAgentId:         null,
                transferReason:        'Gültiger Grund für Test',
                actorUserId:           1,
                expectedVersion:       1,
            ));
        } catch (ValidationException $e) {
            $caughtSameCenter = true;
            $this->assertTrue(str_contains($e->getMessage(), 'befindet sich bereits'), 'Same center error message');
        }
        $this->assertTrue($caughtSameCenter, 'Transfer to same center blocked');

        // 2. Leere Begründung
        $caughtEmptyReason = false;
        try {
            $this->transferService->transferToServiceCenter(new TransferTicketServiceCenterDto(
                ticketId:              $ticket->id,
                targetServiceCenterId: 2,
                targetAgentId:         null,
                transferReason:        '   ',
                actorUserId:           1,
                expectedVersion:       1,
            ));
        } catch (ValidationException $e) {
            $caughtEmptyReason = true;
        }
        $this->assertTrue($caughtEmptyReason, 'Empty transfer reason blocked');

        // 3. Ziel-Agent gehört nicht zum Ziel-Center (z.B. IT Agent 1 als Ziel in HR wählen)
        $caughtInvalidAgent = false;
        try {
            $this->transferService->transferToServiceCenter(new TransferTicketServiceCenterDto(
                ticketId:              $ticket->id,
                targetServiceCenterId: 2,
                targetAgentId:         1, // Agent 1 ist nicht in HR
                transferReason:        'Übergabe an falschen Agent',
                actorUserId:           1,
                expectedVersion:       1,
            ));
        } catch (ValidationException $e) {
            $caughtInvalidAgent = true;
            // echo "DEBUG: " . $e->getMessage() . "\n";
            $this->assertTrue(str_contains($e->getMessage(), 'gehört nicht'), 'Target agent mismatch error: ' . $e->getMessage());
        }
        $this->assertTrue($caughtInvalidAgent, 'Target agent not in target center blocked');

        // 4. Nicht existierendes Ziel-Center
        $caughtNotFound = false;
        try {
            $this->transferService->transferToServiceCenter(new TransferTicketServiceCenterDto(
                ticketId:              $ticket->id,
                targetServiceCenterId: 9999,
                targetAgentId:         null,
                transferReason:        'Übergabe an Fantasie-Center',
                actorUserId:           1,
                expectedVersion:       1,
            ));
        } catch (NotFoundException $e) {
            $caughtNotFound = true;
        }
        $this->assertTrue($caughtNotFound, 'Non-existent target center throws NotFoundException');
    }

    private function testTicketTransferOptimisticLocking(): void
    {
        $ticket = $this->ticketRepo->addTicket($this->createTicket(
            id:                9,
            ticketNumber:      'IT-2026-0009',
            status:            TicketStatus::NEW,
            assignedAgentId:   null,
            serviceCenterId:   1,
            serviceCenterName: 'IT Service Desk',
            version:           5, // Aktuelle Version ist 5
        ));

        // Erwartete Version 4 statt 5 übergeben -> Konflikt (HTTP 409)
        $caughtConflict = false;
        try {
            $this->transferService->transferToServiceCenter(new TransferTicketServiceCenterDto(
                ticketId:              $ticket->id,
                targetServiceCenterId: 2,
                targetAgentId:         null,
                transferReason:        'Parallel geänderter Datensatz',
                actorUserId:           1,
                expectedVersion:       4, // Veraltet!
            ));
        } catch (ConflictException $e) {
            $caughtConflict = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Versionskonflikt'), 'Conflict error message');
        }
        $this->assertTrue($caughtConflict, 'Version mismatch throws ConflictException');
    }

    private function testAtomicAuditTrailRollbackOnFailure(): void
    {
        $ticket = $this->ticketRepo->addTicket($this->createTicket(
            id:                10,
            ticketNumber:      'IT-2026-0010',
            status:            TicketStatus::NEW,
            assignedAgentId:   null,
            serviceCenterId:   1,
            serviceCenterName: 'IT Service Desk',
            version:           1,
        ));

        // Simuliere Fehlschlag beim Schreiben des Audit-Logs
        $this->auditLogRepo->failInsert = true;

        $caught = false;
        try {
            $this->transferService->transferToServiceCenter(new TransferTicketServiceCenterDto(
                ticketId:              $ticket->id,
                targetServiceCenterId: 2,
                targetAgentId:         null,
                transferReason:        'Rollback Test Übergabe',
                actorUserId:           1,
                expectedVersion:       1,
            ));
        } catch (RuntimeException $e) {
            $caught = true;
        }

        $this->assertTrue($caught, 'RuntimeException from audit logger thrown');
        $this->assertTrue($this->pdo->rollBackCalls > 0, 'PDO rollBack was called');
        $this->assertFalse($this->pdo->inTransaction(), 'PDO is no longer in transaction');

        // Reset
        $this->auditLogRepo->failInsert = false;
    }

    private function testTicketCreationRoutingResolution(): void
    {
        $ticketService = $this->buildTicketService();

        // 1. Fallback auf IT (ID 1), wenn nichts angegeben ist
        $centerId = $ticketService->resolveServiceCenterId(catalogItemId: null, category: 'Hardware', dtoServiceCenterId: null);
        $this->assertSame(1, $centerId, 'Fallback to IT service center (1) when neither catalog nor routing matches');

        // 2. Explizite Ersteller-Auswahl über DTO überschreibt Standard-Fallback
        $centerId = $ticketService->resolveServiceCenterId(catalogItemId: null, category: 'Hardware', dtoServiceCenterId: 2);
        $this->assertSame(2, $centerId, 'Explicit selection via DTO overrides default fallback');

        // 3. Vorlagen-Vorgabe (defaultServiceCenterId) aus Service-Katalog
        $now = $this->clock->now();
        $this->ticketRepo->catalogItems[10] = new ServiceCatalogItem(
            id:                     10,
            slug:                   'hr-onboarding',
            name:                   'Mitarbeiter-Onboarding',
            category:               'Personal',
            description:            'Onboarding-Prozess',
            formSchema:             [],
            defaultImpact:          Impact::MEDIUM,
            defaultUrgency:         Urgency::MEDIUM,
            defaultPriority:        Priority::P3_MEDIUM,
            requiresApproval:       false,
            isActive:               true,
            createdAt:              $now,
            updatedAt:              $now,
            defaultServiceCenterId: 2, // HR Center
        );

        $centerId = $ticketService->resolveServiceCenterId(catalogItemId: 10, category: null, dtoServiceCenterId: null);
        $this->assertSame(2, $centerId, 'Template default service center ID is respected');

        // 4. Aktive Routing-Regel überschreibt Vorlagen-Standard
        $this->routingRules = [
            new RoutingRule(
                id:                     1,
                name:                   'HR Onboarding to IT Hardware Exception',
                matchCategory:          null,
                matchCatalogSlug:       'hr-onboarding',
                targetAgentId:          null,
                targetAgentName:        null,
                subtaskTemplates:       [],
                priorityOrder:          1,
                isActive:               true,
                createdAt:              $now,
                targetServiceCenterId:  1, // Zurück an IT leiten
                targetServiceCenterName:'IT Service Desk',
            ),
        ];

        $centerId = $ticketService->resolveServiceCenterId(catalogItemId: 10, category: null, dtoServiceCenterId: 2);
        $this->assertSame(1, $centerId, 'Routing rule target service center takes precedence over template and DTO');

        // 5. Kategorie-basierte Routing-Regel (ohne Catalog-Slug)
        $this->routingRules = [
            new RoutingRule(
                id:                     2,
                name:                   'Category Personal to HR',
                matchCategory:          'Personal',
                matchCatalogSlug:       null,
                targetAgentId:          null,
                targetAgentName:        null,
                subtaskTemplates:       [],
                priorityOrder:          1,
                isActive:               true,
                createdAt:              $now,
                targetServiceCenterId:  2, // HR Center
                targetServiceCenterName:'Personalwesen & HR',
            ),
        ];

        $centerId = $ticketService->resolveServiceCenterId(catalogItemId: null, category: 'Personal', dtoServiceCenterId: null);
        $this->assertSame(2, $centerId, 'Category-based routing rule routes correctly to HR');

        // Cleanup
        $this->routingRules = [];
    }

    private function createUser(
        int $id,
        string $username,
        string $email,
        string $firstName,
        string $lastName,
        UserRole $role,
        int $roleId,
        string $department,
    ): User {
        $now = $this->clock->now();
        return new User(
            id:                  $id,
            roleId:              $roleId,
            role:                $role,
            roleName:            $role->label(),
            username:            $username,
            email:               $email,
            passwordHash:        '$2y$10$dummyHash',
            firstName:           $firstName,
            lastName:            $lastName,
            department:          $department,
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $now,
            updatedAt:           $now,
            authSource:          'local',
        );
    }

    private function createTicket(
        ?int $id = null,
        string $ticketNumber = 'TICK-001',
        TicketType $type = TicketType::INCIDENT,
        TicketStatus $status = TicketStatus::NEW,
        Priority $priority = Priority::P3_MEDIUM,
        Impact $impact = Impact::MEDIUM,
        Urgency $urgency = Urgency::MEDIUM,
        string $title = 'Test Ticket',
        string $description = 'Test Description',
        string $category = 'Allgemein',
        int $requesterId = 99,
        ?int $assignedAgentId = null,
        int $serviceCenterId = 1,
        ?string $serviceCenterName = 'IT Service Desk',
        int $version = 1,
    ): Ticket {
        $now = $this->clock->now();
        return new Ticket(
            id:                  $id ?? 1,
            ticketNumber:        $ticketNumber,
            type:                $type,
            catalogItemId:       null,
            catalogItemName:     null,
            requesterId:         $requesterId,
            requesterName:       'Requester User',
            requesterDepartment: 'Marketing',
            assignedAgentId:     $assignedAgentId,
            assignedAgentName:   $assignedAgentId !== null ? 'Agent #' . $assignedAgentId : null,
            masterTicketId:      null,
            title:               $title,
            description:         $description,
            category:            $category,
            status:              $status,
            impact:              $impact,
            urgency:             $urgency,
            priority:            $priority,
            customFields:        null,
            resolutionSummary:   null,
            version:             $version,
            resolvedAt:          null,
            closedAt:            null,
            createdAt:           $now,
            updatedAt:           $now,
            serviceCenterId:     $serviceCenterId,
            serviceCenterName:   $serviceCenterName,
        );
    }

    private function buildTicketService(): TicketService
    {
        $stateMachine      = new TicketStateMachine();
        $test              = $this;
        $slaRepo           = new class($test) extends SlaRepository {
            public function __construct(private readonly ServiceCenterTest $test) {}
            public function findActiveRoutingRules(): array { return $this->test->routingRules; }
            public function findPausesByTicketId(int $ticketId): array { return []; }
            public function findSubtasksByTicketId(int $ticketId): array { return []; }
            public function findActiveProfileByPriority(Priority $priority): ?\App\Models\SlaProfile { return null; }
            public function getStandardPriority(Impact $i, Urgency $u): Priority { return Priority::P3_MEDIUM; }
        };
        $slaCalculator     = new SlaCalculatorService($this->clock, $slaRepo);
        $catalogValidator  = new ServiceCatalogValidator();
        $priorityMatrix    = (new \ReflectionClass(PriorityMatrixService::class))->newInstanceWithoutConstructor();
        $attachmentService = (new \ReflectionClass(AttachmentService::class))->newInstanceWithoutConstructor();

        return new TicketService(
            pdo:                     $this->pdo,
            ticketRepository:        $this->ticketRepo,
            userRepository:          $this->userRepo,
            slaRepository:           $slaRepo,
            stateMachine:            $stateMachine,
            catalogValidator:        $catalogValidator,
            priorityMatrix:          $priorityMatrix,
            slaCalculator:           $slaCalculator,
            attachmentService:       $attachmentService,
            auditLogger:             $this->auditLogger,
            eventDispatcher:         $this->dispatcher,
            clock:                   $this->clock,
            serviceCenterRepository: $this->centerRepo,
            ticketTransferService:   $this->transferService,
        );
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                "Assertion fehlgeschlagen: %s (Erwartet: %s, Erhalten: %s)",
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
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException(sprintf(
                "Assertion fehlgeschlagen: %s (Erwartet: null, Erhalten: %s)",
                $message,
                var_export($actual, true)
            ));
        }
    }

    private function assertNotNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual === null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist null)");
        }
    }

    private function assertInstanceOf(string $expectedClass, mixed $actual, string $message): void
    {
        $this->assertions++;
        if (!($actual instanceof $expectedClass)) {
            $type = is_object($actual) ? get_class($actual) : gettype($actual);
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$expectedClass}, Erhalten: {$type})");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new ServiceCenterTest())->runAll();
}
