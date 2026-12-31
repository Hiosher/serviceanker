<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\EnqueueMailDto;
use App\DTOs\LinkBroadcastTicketDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveBroadcastDto;
use App\DTOs\SaveMonitoredServiceDto;
use App\DTOs\SubscribeBroadcastDto;
use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\ServiceHealthStatus;
use App\Enums\SlaStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AuditLog;
use App\Models\BroadcastSubscriber;
use App\Models\MonitoredService;
use App\Models\ServiceIncidentBroadcast;
use App\Models\SlaProfile;
use App\Models\Ticket;
use App\Repositories\AuditLogRepository;
use App\Repositories\SlaRepository;
use App\Repositories\StatusPageRepository;
use App\Services\AuditLoggerService;
use App\Services\PriorityMatrixService;
use App\Services\SlaCalculatorService;
use App\Services\StatusPageService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockStatusPdo')) {
    final class MockStatusPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public ?string $lastPreparedSql = null;
        public ?array $lastExecutedParams = null;

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginTransactionCalls++; return true; }
        public function commit(): bool { $this->commitCalls++; return true; }
        public function rollBack(): bool { $this->rollBackCalls++; return true; }
        public function inTransaction(): bool { return false; }

        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            $this->lastPreparedSql = $query;
            return new class($this, $query) extends \PDOStatement {
                public function __construct(private MockStatusPdo $pdoMock, private string $sql) {}

                public function execute(?array $params = null): bool
                {
                    $this->pdoMock->lastExecutedParams = $params;
                    // Überprüfung auf doppelte Named-Parameter (verursacht SQLSTATE[HY093] wenn ATTR_EMULATE_PREPARES=false)
                    preg_match_all('/:([a-zA-Z0-9_]+)/', $this->sql, $matches);
                    $counts = array_count_values($matches[1]);
                    foreach ($counts as $param => $cnt) {
                        if ($cnt > 1) {
                            throw new \PDOException("SQLSTATE[HY093]: Invalid parameter number (doppelter Parameter :{$param})");
                        }
                    }
                    if ($params !== null) {
                        foreach (array_keys($counts) as $param) {
                            if (!array_key_exists($param, $params) && !array_key_exists(':' . $param, $params)) {
                                throw new \PDOException("SQLSTATE[HY093]: Invalid parameter number (fehlender Parameter :{$param})");
                            }
                        }
                    }
                    return true;
                }

                public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
                {
                    return [];
                }

                public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                {
                    return false;
                }
            };
        }
    }
}

final class InMemoryStatusPageRepository extends StatusPageRepository
{
    /** @var array<int, MonitoredService> */
    public array $services = [];
    /** @var array<int, ServiceIncidentBroadcast> */
    public array $broadcasts = [];
    /** @var array<int, list<BroadcastSubscriber>> */
    public array $subscribers = [];
    /** @var array<int, list<int>> */
    public array $broadcastTickets = []; // broadcastId => list<ticketId>

    private int $nextServiceId = 1;
    private int $nextBroadcastId = 1;
    private int $nextSubscriberId = 1;

    public function __construct()
    {
        // Kein PDO-Aufruf
    }

    public function findServiceById(int $id): ?MonitoredService
    {
        return $this->services[$id] ?? null;
    }

    public function findAllServices(bool $publicOnly = false, ?array $allowedServiceCenterIds = null): array
    {
        $res = [];
        foreach ($this->services as $s) {
            if ($publicOnly && !$s->isVisiblePublic) {
                continue;
            }
            $res[] = $s;
        }
        usort($res, fn($a, $b) => $a->displayOrder <=> $b->displayOrder);
        return $res;
    }

    public function findServicesByCenter(int $serviceCenterId, bool $publicOnly = false): array
    {
        $res = [];
        foreach ($this->services as $s) {
            if ($s->serviceCenterId === $serviceCenterId) {
                if ($publicOnly && !$s->isVisiblePublic) {
                    continue;
                }
                $res[] = $s;
            }
        }
        return $res;
    }

    public function insertService(SaveMonitoredServiceDto $dto, DateTimeImmutable $now): int
    {
        $id = $this->nextServiceId++;
        $service = new MonitoredService(
            id:                $id,
            serviceCenterId:   $dto->serviceCenterId,
            name:              $dto->name,
            description:       $dto->description,
            currentStatus:     $dto->currentStatus,
            ciId:              $dto->ciId,
            displayOrder:      $dto->displayOrder,
            isVisiblePublic:   $dto->isVisiblePublic,
            createdAt:         $now,
            updatedAt:         $now,
            serviceCenterName: 'IT Operations',
            ciName:            $dto->ciId !== null ? 'SRV-001' : null,
            ciNumber:          $dto->ciId !== null ? 'CI-SRV-001' : null,
        );
        $this->services[$id] = $service;
        return $id;
    }

    public function updateService(int $id, SaveMonitoredServiceDto $dto, DateTimeImmutable $now): void
    {
        if (!isset($this->services[$id])) {
            return;
        }
        $existing = $this->services[$id];
        $this->services[$id] = new MonitoredService(
            id:                $id,
            serviceCenterId:   $dto->serviceCenterId,
            name:              $dto->name,
            description:       $dto->description,
            currentStatus:     $dto->currentStatus,
            ciId:              $dto->ciId,
            displayOrder:      $dto->displayOrder,
            isVisiblePublic:   $dto->isVisiblePublic,
            createdAt:         $existing->createdAt,
            updatedAt:         $now,
            serviceCenterName: $existing->serviceCenterName,
            ciName:            $existing->ciName,
            ciNumber:          $existing->ciNumber,
        );
    }

    public function updateServiceStatus(int $id, ServiceHealthStatus $status, DateTimeImmutable $now): void
    {
        if (!isset($this->services[$id])) {
            return;
        }
        $existing = $this->services[$id];
        $this->services[$id] = new MonitoredService(
            id:                $id,
            serviceCenterId:   $existing->serviceCenterId,
            name:              $existing->name,
            description:       $existing->description,
            currentStatus:     $status,
            ciId:              $existing->ciId,
            displayOrder:      $existing->displayOrder,
            isVisiblePublic:   $existing->isVisiblePublic,
            createdAt:         $existing->createdAt,
            updatedAt:         $now,
            serviceCenterName: $existing->serviceCenterName,
            ciName:            $existing->ciName,
            ciNumber:          $existing->ciNumber,
        );
    }

    public function deleteService(int $id): void
    {
        unset($this->services[$id]);
    }

    public function findBroadcastById(int $id): ?ServiceIncidentBroadcast
    {
        if (!isset($this->broadcasts[$id])) {
            return null;
        }
        $b = $this->broadcasts[$id];
        $subCount = count($this->subscribers[$id] ?? []);
        $ticketCount = count($this->broadcastTickets[$id] ?? []);

        return new ServiceIncidentBroadcast(
            id:                 $b->id,
            serviceId:          $b->serviceId,
            title:              $b->title,
            message:            $b->message,
            severity:           $b->severity,
            status:             $b->status,
            startTime:          $b->startTime,
            endTime:            $b->endTime,
            pauseSla:           $b->pauseSla,
            showBannerInPortal: $b->showBannerInPortal,
            createdByUserId:    $b->createdByUserId,
            createdAt:          $b->createdAt,
            updatedAt:          $b->updatedAt,
            serviceName:        $b->serviceName,
            createdByName:      $b->createdByName,
            subscriberCount:    $subCount,
            linkedTicketCount:  $ticketCount,
        );
    }

    public function findAllBroadcasts(?bool $activeOnly = null, ?array $allowedServiceCenterIds = null): array
    {
        $res = [];
        foreach ($this->broadcasts as $id => $b) {
            if ($activeOnly === true && !$b->status->isActive()) {
                continue;
            }
            if ($activeOnly === false && $b->status->isActive()) {
                continue;
            }
            $res[] = $this->findBroadcastById($id);
        }
        return $res;
    }

    public function findActivePortalBanners(bool $publicOnly = false, ?array $allowedServiceCenterIds = null): array
    {
        $res = [];
        foreach ($this->broadcasts as $id => $b) {
            if ($b->showBannerInPortal && $b->status->isActive()) {
                $full = $this->findBroadcastById($id);
                if ($full !== null && (!$publicOnly || $full->isPublic)) {
                    $res[] = $full;
                }
            }
        }
        return $res;
    }

    public function findActiveMaintenanceWindows(): array
    {
        $res = [];
        foreach ($this->broadcasts as $id => $b) {
            if ($b->pauseSla && $b->status->isActive()) {
                $res[] = $this->findBroadcastById($id);
            }
        }
        return $res;
    }

    public function findBroadcastsByService(int $serviceId): array
    {
        $res = [];
        foreach ($this->broadcasts as $id => $b) {
            if ($b->serviceId === $serviceId) {
                $res[] = $this->findBroadcastById($id);
            }
        }
        return $res;
    }

    public function insertBroadcast(SaveBroadcastDto $dto, DateTimeImmutable $now): int
    {
        $id = $this->nextBroadcastId++;
        $serviceName = null;
        if ($dto->serviceId !== null && isset($this->services[$dto->serviceId])) {
            $serviceName = $this->services[$dto->serviceId]->name;
        }

        $broadcast = new ServiceIncidentBroadcast(
            id:                 $id,
            serviceId:          $dto->serviceId,
            title:              $dto->title,
            message:            $dto->message,
            severity:           $dto->severity,
            status:             $dto->status,
            startTime:          $dto->startTime,
            endTime:            $dto->endTime,
            pauseSla:           $dto->pauseSla,
            showBannerInPortal: $dto->showBannerInPortal,
            createdByUserId:    $dto->userId,
            createdAt:          $now,
            updatedAt:          $now,
            serviceName:        $serviceName,
            createdByName:      'Admin User',
            subscriberCount:    0,
            linkedTicketCount:  0,
        );
        $this->broadcasts[$id] = $broadcast;
        return $id;
    }

    public function updateBroadcast(int $id, SaveBroadcastDto $dto, DateTimeImmutable $now): void
    {
        if (!isset($this->broadcasts[$id])) {
            return;
        }
        $existing = $this->broadcasts[$id];
        $serviceName = null;
        if ($dto->serviceId !== null && isset($this->services[$dto->serviceId])) {
            $serviceName = $this->services[$dto->serviceId]->name;
        }

        $this->broadcasts[$id] = new ServiceIncidentBroadcast(
            id:                 $id,
            serviceId:          $dto->serviceId,
            title:              $dto->title,
            message:            $dto->message,
            severity:           $dto->severity,
            status:             $dto->status,
            startTime:          $dto->startTime,
            endTime:            $dto->endTime,
            pauseSla:           $dto->pauseSla,
            showBannerInPortal: $dto->showBannerInPortal,
            createdByUserId:    $dto->userId,
            createdAt:          $existing->createdAt,
            updatedAt:          $now,
            serviceName:        $serviceName,
            createdByName:      $existing->createdByName,
            subscriberCount:    $existing->subscriberCount,
            linkedTicketCount:  $existing->linkedTicketCount,
        );
    }

    public function updateBroadcastStatus(
        int $id,
        BroadcastStatus $status,
        ?DateTimeImmutable $endTime,
        DateTimeImmutable $now,
    ): void {
        if (!isset($this->broadcasts[$id])) {
            return;
        }
        $existing = $this->broadcasts[$id];
        $this->broadcasts[$id] = new ServiceIncidentBroadcast(
            id:                 $id,
            serviceId:          $existing->serviceId,
            title:              $existing->title,
            message:            $existing->message,
            severity:           $existing->severity,
            status:             $status,
            startTime:          $existing->startTime,
            endTime:            $endTime,
            pauseSla:           $existing->pauseSla,
            showBannerInPortal: $existing->showBannerInPortal,
            createdByUserId:    $existing->createdByUserId,
            createdAt:          $existing->createdAt,
            updatedAt:          $now,
            serviceName:        $existing->serviceName,
            createdByName:      $existing->createdByName,
            subscriberCount:    $existing->subscriberCount,
            linkedTicketCount:  $existing->linkedTicketCount,
        );
    }

    public function deleteBroadcast(int $id): void
    {
        unset($this->broadcasts[$id]);
        unset($this->subscribers[$id]);
        unset($this->broadcastTickets[$id]);
    }

    public function addSubscriber(int $broadcastId, ?int $userId, string $email, DateTimeImmutable $now): void
    {
        $this->subscribers[$broadcastId] ??= [];
        foreach ($this->subscribers[$broadcastId] as $sub) {
            if ($sub->email === $email) {
                return;
            }
        }
        $sub = new BroadcastSubscriber(
            id:          $this->nextSubscriberId++,
            broadcastId: $broadcastId,
            userId:      $userId,
            email:       $email,
            createdAt:   $now,
            userName:    'Max Mustermann',
        );
        $this->subscribers[$broadcastId][] = $sub;
    }

    public function isSubscribed(int $broadcastId, string $email): bool
    {
        foreach ($this->subscribers[$broadcastId] ?? [] as $sub) {
            if ($sub->email === $email) {
                return true;
            }
        }
        return false;
    }

    public function findSubscribersByBroadcast(int $broadcastId): array
    {
        return $this->subscribers[$broadcastId] ?? [];
    }

    public function linkTicket(int $broadcastId, int $ticketId, DateTimeImmutable $now): void
    {
        $this->broadcastTickets[$broadcastId] ??= [];
        if (!in_array($ticketId, $this->broadcastTickets[$broadcastId], true)) {
            $this->broadcastTickets[$broadcastId][] = $ticketId;
        }
    }

    public function unlinkTicket(int $broadcastId, int $ticketId): void
    {
        if (isset($this->broadcastTickets[$broadcastId])) {
            $this->broadcastTickets[$broadcastId] = array_values(
                array_filter($this->broadcastTickets[$broadcastId], fn($t) => $t !== $ticketId)
            );
        }
    }

    public function findLinkedTicketIds(int $broadcastId): array
    {
        return $this->broadcastTickets[$broadcastId] ?? [];
    }

    public function findBroadcastsForTicket(int $ticketId): array
    {
        $res = [];
        foreach ($this->broadcastTickets as $bId => $tickets) {
            if (in_array($ticketId, $tickets, true)) {
                $b = $this->findBroadcastById($bId);
                if ($b !== null) {
                    $res[] = $b;
                }
            }
        }
        return $res;
    }

    public function findSlaPausingBroadcastsForTicket(int $ticketId, ?int $serviceCenterId = null): array
    {
        $res = [];
        foreach ($this->broadcasts as $id => $b) {
            if (!$b->pauseSla) {
                continue;
            }
            $isLinked = in_array($ticketId, $this->broadcastTickets[$id] ?? [], true);
            $isCenterMatch = false;
            if ($serviceCenterId !== null && $b->serviceId !== null && isset($this->services[$b->serviceId])) {
                $isCenterMatch = ($this->services[$b->serviceId]->serviceCenterId === $serviceCenterId);
            }

            if ($isLinked || $isCenterMatch) {
                $res[] = $this->findBroadcastById($id);
            }
        }
        return $res;
    }
}

final class InMemoryStatusAuditLogRepository extends AuditLogRepository
{
    /** @var list<AuditLog> */
    public array $logs = [];
    private int $nextId = 1;

    public function __construct() {}

    public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int
    {
        $id = $this->nextId++;
        $this->logs[] = new AuditLog(
            id:            $id,
            actorUserId:   $dto->actorUserId,
            actorUsername: 'admin',
            actorFullName: 'Admin User',
            entityType:    $dto->entityType,
            entityId:      $dto->entityId,
            action:        $dto->action,
            oldValues:     $dto->oldValues,
            newValues:     $dto->newValues,
            ipAddress:     $dto->ipAddress,
            userAgent:     $dto->userAgent,
            createdAt:     $now,
        );
        return $id;
    }
}

final class InMemoryStatusSlaRepository extends SlaRepository
{
    /** @var list<EnqueueMailDto> */
    public array $enqueuedMails = [];

    public function __construct() {}

    public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int
    {
        $this->enqueuedMails[] = $dto;
        return count($this->enqueuedMails);
    }
}

/**
 * Test-Suite für Feature F-009:
 * Wartungsfenster, Service-Status-Page, Incident-Broadcast-Banner & SLA-Pausierung.
 */
final class StatusPageTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testCreateAndListMonitoredServices();
        $this->testUpdateAndDeleteMonitoredService();
        $this->testCreateBroadcastUpdatesServiceStatusAndRendersBanner();
        $this->testResolveBroadcastResetsServiceAndNotifiesSubscribers();
        $this->testTicketLinkingAndDeflection();
        $this->testMaintenanceWindowPausesSlaDeterministically();
        $this->testAggregatedSystemHealthHierarchy();
        $this->testFindSlaPausingBroadcastsSqlExecutionWithPdo();

        echo "[OK] StatusPageTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    public function testCreateAndListMonitoredServices(): void
    {
        $clock = $this->createFixedClock('2026-10-17 10:00:00');
        $repo = new InMemoryStatusPageRepository();
        $auditRepo = new InMemoryStatusAuditLogRepository();
        $auditLogger = new AuditLoggerService($auditRepo, $clock);
        $pdo = new MockStatusPdo();

        $service = new StatusPageService(
            repository:  $repo,
            auditLogger: $auditLogger,
            clock:       $clock,
            pdo:         $pdo,
        );

        $dto = new SaveMonitoredServiceDto(
            id:                null,
            serviceCenterId:   1,
            name:              'SAP ERP',
            description:       'Zentrales ERP-System',
            currentStatus:     ServiceHealthStatus::OPERATIONAL,
            ciId:              10,
            displayOrder:      1,
            isVisiblePublic:   true,
        );

        $created = $service->createService($dto, actorUserId: 42);

        $this->assertSame(1, $created->id, 'Service ID sollte 1 sein');
        $this->assertSame('SAP ERP', $created->name, 'Service-Name sollte übereinstimmen');
        $this->assertSame(ServiceHealthStatus::OPERATIONAL, $created->currentStatus, 'Status sollte operational sein');
        $this->assertSame(1, count($auditRepo->logs), 'Audit-Log muss geschrieben worden sein');
        $this->assertSame('monitored_service', $auditRepo->logs[0]->entityType, 'Entity-Type im Audit-Log');
        $this->assertSame('create', $auditRepo->logs[0]->action, 'Aktion im Audit-Log');

        // Validierung fehlerhafter Name
        $failed = false;
        try {
            $service->createService(new SaveMonitoredServiceDto(
                id: null, serviceCenterId: 1, name: '', description: null,
                currentStatus: ServiceHealthStatus::OPERATIONAL
            ), 42);
        } catch (ValidationException) {
            $failed = true;
        }
        $this->assertTrue($failed, 'Leerer Service-Name muss Validierungsfehler auslösen');
    }

    public function testUpdateAndDeleteMonitoredService(): void
    {
        $clock = $this->createFixedClock('2026-10-17 10:00:00');
        $repo = new InMemoryStatusPageRepository();
        $auditRepo = new InMemoryStatusAuditLogRepository();
        $auditLogger = new AuditLoggerService($auditRepo, $clock);
        $pdo = new MockStatusPdo();

        $service = new StatusPageService(
            repository:  $repo,
            auditLogger: $auditLogger,
            clock:       $clock,
            pdo:         $pdo,
        );

        $created = $service->createService(new SaveMonitoredServiceDto(
            id: null, serviceCenterId: 1, name: 'Exchange E-Mail',
            description: 'Mailing', currentStatus: ServiceHealthStatus::OPERATIONAL
        ), 1);

        $updated = $service->updateService($created->id, new SaveMonitoredServiceDto(
            id: $created->id, serviceCenterId: 1, name: 'Exchange E-Mail Cluster',
            description: 'Neuer Cluster', currentStatus: ServiceHealthStatus::DEGRADED
        ), 1);

        $this->assertSame('Exchange E-Mail Cluster', $updated->name, 'Name muss aktualisiert worden sein');
        $this->assertSame(ServiceHealthStatus::DEGRADED, $updated->currentStatus, 'Status muss DEGRADED sein');

        $service->deleteService($created->id, 1);
        $this->assertSame(null, $service->getService($created->id), 'Service muss gelöscht sein');
    }

    public function testCreateBroadcastUpdatesServiceStatusAndRendersBanner(): void
    {
        $clock = $this->createFixedClock('2026-10-17 10:00:00');
        $repo = new InMemoryStatusPageRepository();
        $auditRepo = new InMemoryStatusAuditLogRepository();
        $auditLogger = new AuditLoggerService($auditRepo, $clock);
        $pdo = new MockStatusPdo();

        $service = new StatusPageService(
            repository:  $repo,
            auditLogger: $auditLogger,
            clock:       $clock,
            pdo:         $pdo,
        );

        $monitored = $service->createService(new SaveMonitoredServiceDto(
            id: null, serviceCenterId: 1, name: 'VPN Gateway',
            description: null, currentStatus: ServiceHealthStatus::OPERATIONAL
        ), 1);

        // Großstörung (Critical) anlegen
        $broadcast = $service->createBroadcast(new SaveBroadcastDto(
            id:                 null,
            serviceId:          $monitored->id,
            title:              'VPN-Einwahl gestört',
            message:            'Technik untersucht Ausfall des Gateways.',
            severity:           BroadcastSeverity::CRITICAL,
            status:             BroadcastStatus::INVESTIGATING,
            startTime:          new DateTimeImmutable('2026-10-17 09:30:00'),
            endTime:            null,
            pauseSla:           false,
            showBannerInPortal: true,
            userId:             1,
        ), 1);

        $this->assertSame(1, $broadcast->id, 'Broadcast ID');
        $this->assertTrue($broadcast->isActive(), 'Broadcast muss aktiv sein');

        // Service muss automatisch auf MAJOR_OUTAGE gesetzt worden sein
        $reloadedService = $service->getService($monitored->id);
        $this->assertSame(ServiceHealthStatus::MAJOR_OUTAGE, $reloadedService->currentStatus, 'Service-Status muss MAJOR_OUTAGE sein');

        // Banner im Portal muss vorhanden sein
        $banners = $service->getActivePortalBanners();
        $this->assertSame(1, count($banners), '1 aktives Banner im Portal');
        $this->assertSame('VPN-Einwahl gestört', $banners[0]->title, 'Banner-Titel');

        // Gesamt-Health auf Status-Page muss MAJOR_OUTAGE sein
        $overview = $service->getStatusOverview();
        $this->assertSame(ServiceHealthStatus::MAJOR_OUTAGE, $overview['systemHealth'], 'System-Health aggregiert');
    }

    public function testResolveBroadcastResetsServiceAndNotifiesSubscribers(): void
    {
        $clock = $this->createFixedClock('2026-10-17 12:00:00');
        $repo = new InMemoryStatusPageRepository();
        $auditRepo = new InMemoryStatusAuditLogRepository();
        $auditLogger = new AuditLoggerService($auditRepo, $clock);
        $slaRepo = new InMemoryStatusSlaRepository();
        $pdo = new MockStatusPdo();

        $service = new StatusPageService(
            repository:    $repo,
            auditLogger:   $auditLogger,
            clock:         $clock,
            pdo:           $pdo,
            slaRepository: $slaRepo,
        );

        $monitored = $service->createService(new SaveMonitoredServiceDto(
            id: null, serviceCenterId: 1, name: 'Exchange Online',
            description: null, currentStatus: ServiceHealthStatus::OPERATIONAL
        ), 1);

        $broadcast = $service->createBroadcast(new SaveBroadcastDto(
            id:                 null,
            serviceId:          $monitored->id,
            title:              'Exchange Störung',
            message:            'E-Mail-Zustellung verzögert.',
            severity:           BroadcastSeverity::WARNING,
            status:             BroadcastStatus::INVESTIGATING,
            startTime:          new DateTimeImmutable('2026-10-17 10:00:00'),
            endTime:            null,
            pauseSla:           false,
            showBannerInPortal: true,
            userId:             1,
        ), 1);

        // Zwei Benutzer abonnieren die Störung ("Ich bin auch betroffen")
        $service->subscribe(new SubscribeBroadcastDto($broadcast->id, 5, 'user1@company.local'));
        $service->subscribe(new SubscribeBroadcastDto($broadcast->id, 6, 'user2@company.local'));

        $this->assertTrue($repo->isSubscribed($broadcast->id, 'user1@company.local'), 'user1 muss abonniert sein');
        $this->assertTrue($repo->isSubscribed($broadcast->id, 'user2@company.local'), 'user2 muss abonniert sein');

        // Broadcast beheben (Resolve)
        $resolved = $service->resolveBroadcast($broadcast->id, actorUserId: 1);

        $this->assertSame(BroadcastStatus::RESOLVED, $resolved->status, 'Broadcast muss RESOLVED sein');
        $this->assertTrue(!$resolved->isActive(), 'Darf nicht mehr aktiv sein');

        // Service muss wieder OPERATIONAL sein
        $reloadedService = $service->getService($monitored->id);
        $this->assertSame(ServiceHealthStatus::OPERATIONAL, $reloadedService->currentStatus, 'Service muss wieder OPERATIONAL sein');

        // E-Mails an alle Abonnenten eingereiht
        $this->assertSame(2, count($slaRepo->enqueuedMails), '2 Benachrichtigungs-Mails in Warteschlange');
        $this->assertSame('user1@company.local', $slaRepo->enqueuedMails[0]->recipientEmail);
        $this->assertSame('user2@company.local', $slaRepo->enqueuedMails[1]->recipientEmail);
        $this->assertTrue(str_contains($slaRepo->enqueuedMails[0]->subject, 'Störung behoben'), 'Mail-Betreff enthält Entwarnung');
    }

    public function testTicketLinkingAndDeflection(): void
    {
        $clock = $this->createFixedClock('2026-10-17 10:00:00');
        $repo = new InMemoryStatusPageRepository();
        $auditRepo = new InMemoryStatusAuditLogRepository();
        $auditLogger = new AuditLoggerService($auditRepo, $clock);
        $pdo = new MockStatusPdo();

        $service = new StatusPageService(
            repository:  $repo,
            auditLogger: $auditLogger,
            clock:       $clock,
            pdo:         $pdo,
        );

        $broadcast = $service->createBroadcast(new SaveBroadcastDto(
            id:                 null,
            serviceId:          null,
            title:              'Netzwerkausfall Gebäude B',
            message:            'Switch-Defekt',
            severity:           BroadcastSeverity::CRITICAL,
            status:             BroadcastStatus::IDENTIFIED,
            startTime:          new DateTimeImmutable('2026-10-17 08:00:00'),
            endTime:            null,
            pauseSla:           true,
            showBannerInPortal: true,
            userId:             1,
        ), 1);

        // Ticket #101 mit Großstörung verknüpfen
        $service->linkTicket(new LinkBroadcastTicketDto(
            broadcastId: $broadcast->id,
            ticketId:    101,
            userId:      2,
        ));

        $linkedBroadcasts = $service->getBroadcastsForTicket(101);
        $this->assertSame(1, count($linkedBroadcasts), '1 Großstörung verknüpft');
        $this->assertSame('Netzwerkausfall Gebäude B', $linkedBroadcasts[0]->title);

        $linkedTicketIds = $repo->findLinkedTicketIds($broadcast->id);
        $this->assertSame([101], $linkedTicketIds, 'Ticket ID 101 im Broadcast verknüpft');
    }

    public function testMaintenanceWindowPausesSlaDeterministically(): void
    {
        // Ticket wird Freitag 08:00 UTC erstellt (Profil Mo-Fr 08:00-17:00, Resolution: 480 Min = 8h, Due At regulär 17:00 UTC)
        $ticketCreatedAt = new DateTimeImmutable('2026-10-16 08:00:00');
        $clock = $this->createFixedClock('2026-10-16 12:00:00'); // 4 Stunden vergangen

        $profile = new SlaProfile(
            id:                      1,
            slug:                    'standard-8h',
            name:                    'Standard 8h',
            priority:                Priority::P2_HIGH,
            responseTimeMinutes:     60,
            resolutionTimeMinutes:   480, // 8h
            warningThresholdPercent: 80,
            timezone:                'UTC',
            calendarCode:            'DE-BUND',
            is24x7:                  false,
            businessDays:            [1, 2, 3, 4, 5],
            workStartTime:           '08:00:00',
            workEndTime:             '17:00:00',
            isActive:                true,
            createdAt:               $ticketCreatedAt,
            updatedAt:               $ticketCreatedAt,
        );

        $ticket = new Ticket(
            id:                  99,
            ticketNumber:        'INC-2026-00099',
            type:                TicketType::INCIDENT,
            catalogItemId:       null,
            catalogItemName:     null,
            requesterId:         10,
            requesterName:       'Anna Schmidt',
            requesterDepartment: 'Buchhaltung',
            assignedAgentId:     2,
            assignedAgentName:   'Agent 007',
            masterTicketId:      null,
            title:               'Server langsam',
            description:         'Wartungstest',
            category:            'Server & Cloud-Infrastruktur',
            status:              TicketStatus::IN_PROGRESS,
            impact:              Impact::HIGH,
            urgency:             Urgency::HIGH,
            priority:            Priority::P2_HIGH,
            customFields:        null,
            resolutionSummary:   null,
            version:             1,
            resolvedAt:          null,
            closedAt:            null,
            createdAt:           $ticketCreatedAt,
            updatedAt:           $ticketCreatedAt,
            slaProfileId:        1,
            firstResponseDueAt:  $ticketCreatedAt->modify('+60 minutes'),
            firstRespondedAt:    $ticketCreatedAt->modify('+15 minutes'),
            resolutionDueAt:     $ticketCreatedAt->modify('+9 hours'), // regulär 17:00 UTC
            slaPausedSeconds:    0,
        );

        // Fall A: OHNE Wartungsfenster -> 4h (14400s) vergangen, Deadline 17:00 UTC
        $slaService = new SlaCalculatorService($clock);
        $metricsA = $slaService->evaluateTicketSla($ticket, $profile);

        $this->assertSame(14400, $metricsA->elapsedBusinessSeconds, '4h Netto-Arbeitszeit verstrichen');
        $this->assertSame('2026-10-16 16:00:00', $metricsA->resolutionDueAt->format('Y-m-d H:i:s'), 'Reguläre Deadline 16:00');
        $this->assertSame(SlaStatus::ON_TRACK, $metricsA->status, 'SLA Status On Track');

        // Fall B: MIT aktivem Wartungsfenster von 10:00 bis 13:00 (pause_sla = 1)
        // Um 12:00 Uhr ist das Wartungsfenster aktiv.
        // Zwischen 10:00 und 12:00 Uhr liegen genau 2h (7200s) Wartung.
        $maintenanceBroadcast = new ServiceIncidentBroadcast(
            id:                 50,
            serviceId:          null,
            title:              'Planmäßige Wartung Storage-Cluster',
            message:            'SLA ruht planmäßig',
            severity:           BroadcastSeverity::INFO,
            status:             BroadcastStatus::SCHEDULED,
            startTime:          new DateTimeImmutable('2026-10-16 10:00:00'),
            endTime:            new DateTimeImmutable('2026-10-16 13:00:00'),
            pauseSla:           true,
            showBannerInPortal: true,
            createdByUserId:    1,
            createdAt:          new DateTimeImmutable('2026-10-16 07:00:00'),
            updatedAt:          new DateTimeImmutable('2026-10-16 07:00:00'),
        );

        $metricsB = $slaService->evaluateTicketSla(
            ticket:             $ticket,
            profile:            $profile,
            maintenanceWindows: [$maintenanceBroadcast],
        );

        // Um 12:00 Uhr: Brutto 4h (08:00 - 12:00), Pausenzeit im Wartungsfenster: 2h (10:00 - 12:00)
        // Netto-Laufzeit = 4h - 2h = 2h (7200s)!
        $this->assertSame(7200, $metricsB->elapsedBusinessSeconds, 'Netto-Laufzeit um 2h Wartung gutgeschrieben');
        $this->assertTrue($metricsB->isPaused, 'SLA muss während aktivem Wartungsfenster pausiert sein');
        $this->assertSame(SlaStatus::PAUSED, $metricsB->status, 'SLA Status muss PAUSED sein');

        // Fall C: Wartungsfenster ist abgeschlossen (10:00 - 12:00 = exakt 2h Pause)
        // Uhrzeit jetzt: 15:00 UTC.
        // Deadline muss sich exakt um 2 Geschäftsstunden nach hinten verschoben haben (17:00 -> 19:00 bzw. Mo 10:00 bei Feierabend)
        $completedMaintenance = new ServiceIncidentBroadcast(
            id:                 51,
            serviceId:          null,
            title:              'Abgeschlossene Wartung',
            message:            'Fertig',
            severity:           BroadcastSeverity::INFO,
            status:             BroadcastStatus::RESOLVED,
            startTime:          new DateTimeImmutable('2026-10-16 10:00:00'),
            endTime:            new DateTimeImmutable('2026-10-16 12:00:00'),
            pauseSla:           true,
            showBannerInPortal: false,
            createdByUserId:    1,
            createdAt:          new DateTimeImmutable('2026-10-16 07:00:00'),
            updatedAt:          new DateTimeImmutable('2026-10-16 12:00:00'),
        );

        $clockAfter = $this->createFixedClock('2026-10-16 15:00:00');
        $slaServiceAfter = new SlaCalculatorService($clockAfter);

        $metricsC = $slaServiceAfter->evaluateTicketSla(
            ticket:             $ticket,
            profile:            $profile,
            maintenanceWindows: [$completedMaintenance],
        );

        // 7h Brutto (08:00 - 15:00) minus 2h Pause = 5h Netto (18000s)
        $this->assertSame(18000, $metricsC->elapsedBusinessSeconds, '5h Netto nach 2h Wartungspause');
        $this->assertTrue(!$metricsC->isPaused, 'SLA ist nach Wartung wieder aktiv');

        // Target: 8h Netto + 2h Pause = 10h Geschäftszeit ab 08:00 Uhr
        // 08:00 bis 17:00 = 9h Arbeitstag. Der verbleibende 1h Rest landet am Montag um 09:00 UTC!
        $this->assertSame('2026-10-19 09:00:00', $metricsC->resolutionDueAt->format('Y-m-d H:i:s'), 'Deadline exakt um 2h über Wochenende verschoben');
    }

    public function testAggregatedSystemHealthHierarchy(): void
    {
        $clock = $this->createFixedClock('2026-10-17 10:00:00');
        $repo = new InMemoryStatusPageRepository();
        $auditLogger = new AuditLoggerService(new InMemoryStatusAuditLogRepository(), $clock);
        $service = new StatusPageService($repo, $auditLogger, $clock, new MockStatusPdo());

        // Keine Services -> OPERATIONAL
        $this->assertSame(ServiceHealthStatus::OPERATIONAL, $service->getStatusOverview()['systemHealth']);

        // 1 Service in MAINTENANCE -> SystemHealth = MAINTENANCE
        $s1 = $service->createService(new SaveMonitoredServiceDto(null, 1, 'S1', null, ServiceHealthStatus::MAINTENANCE), 1);
        $this->assertSame(ServiceHealthStatus::MAINTENANCE, $service->getStatusOverview()['systemHealth']);

        // 1 Service DEGRADED -> SystemHealth = DEGRADED
        $s2 = $service->createService(new SaveMonitoredServiceDto(null, 1, 'S2', null, ServiceHealthStatus::DEGRADED), 1);
        $this->assertSame(ServiceHealthStatus::DEGRADED, $service->getStatusOverview()['systemHealth']);

        // 1 Service PARTIAL_OUTAGE -> SystemHealth = PARTIAL_OUTAGE
        $s3 = $service->createService(new SaveMonitoredServiceDto(null, 1, 'S3', null, ServiceHealthStatus::PARTIAL_OUTAGE), 1);
        $this->assertSame(ServiceHealthStatus::PARTIAL_OUTAGE, $service->getStatusOverview()['systemHealth']);

        // 1 Service MAJOR_OUTAGE -> SystemHealth = MAJOR_OUTAGE
        $s4 = $service->createService(new SaveMonitoredServiceDto(null, 1, 'S4', null, ServiceHealthStatus::MAJOR_OUTAGE), 1);
        $this->assertSame(ServiceHealthStatus::MAJOR_OUTAGE, $service->getStatusOverview()['systemHealth']);
    }

    public function testFindSlaPausingBroadcastsSqlExecutionWithPdo(): void
    {
        $pdo = new MockStatusPdo();
        $realRepo = new StatusPageRepository($pdo);

        // Aufruf ohne Service-Center (darf keine doppelten Parameter haben und nicht mit HY093 fehlschlagen)
        $result = $realRepo->findSlaPausingBroadcastsForTicket(ticketId: 42, serviceCenterId: null);
        $this->assertSame([], $result);
        $this->assertTrue($pdo->lastPreparedSql !== null);
        $this->assertTrue(str_contains((string) $pdo->lastPreparedSql, ':ticket_id_broadcast'));
        $this->assertTrue(str_contains((string) $pdo->lastPreparedSql, ':ticket_id_asset'));
        $this->assertSame(42, $pdo->lastExecutedParams['ticket_id_broadcast'] ?? null);
        $this->assertSame(42, $pdo->lastExecutedParams['ticket_id_asset'] ?? null);

        // Aufruf mit Service-Center
        $resultWithCenter = $realRepo->findSlaPausingBroadcastsForTicket(ticketId: 42, serviceCenterId: 5);
        $this->assertSame([], $resultWithCenter);
        $this->assertSame(5, $pdo->lastExecutedParams['service_center_id'] ?? null);
    }

    private function createFixedClock(string $utcDateTime): ClockInterface
    {
        $fixed = new DateTimeImmutable($utcDateTime);
        return new class($fixed) implements ClockInterface {
            public function __construct(private readonly DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable
            {
                return $this->now;
            }
        };
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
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

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new StatusPageTest())->runAll();
}
