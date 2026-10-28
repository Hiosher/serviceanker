<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\KpiDashboardDto;
use App\DTOs\OverrideTicketPriorityDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveTicketTemplateDto;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\TicketCreatedEvent;
use App\Events\Listeners\StartSlaTimerListener;
use App\Models\AuditLog;
use App\Models\ServiceCatalogItem;
use App\Models\SlaProfile;
use App\Models\Ticket;
use App\Repositories\AuditLogRepository;
use App\Repositories\ReportingRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Services\AuditLoggerService;
use App\Services\PriorityMatrixService;
use App\Services\ReportingService;
use App\Services\SlaCalculatorService;
use App\Services\TemplateManagementService;
use App\Services\TicketService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class OptionalTemplateSlaDeactivationTest
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-10-28 10:00:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $time) {}
            public function now(): DateTimeImmutable { return $this->time; }
        };
    }

    public function runAll(): void
    {
        $this->testTemplateModelAndDtoSlaEnabledFlag();
        $this->testTemplateManagementServicePersistsSlaFlagAndAuditLog();
        $this->testTicketModelIsSlaExempt();
        $this->testStartSlaTimerListenerSkipsDeadlinesForExemptTemplate();
        $this->testStartSlaTimerListenerCalculatesSlaForRegularTemplate();
        $this->testSlaCalculatorServiceEvaluatesExemptTicketSafely();
        $this->testTicketServicePriorityOverridePreservesOrReactivatesSla();
        $this->testReportingExcludesExemptTicketsAndProvidesMetric();

        echo "✅ [OK] OptionalTemplateSlaDeactivationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException("Assertion failed: expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ". {$message}");
        }
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: expected true, got false. {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion failed: expected false, got true. {$message}");
        }
    }

    private function assertNull(mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException("Assertion failed: expected null, got " . var_export($actual, true) . ". {$message}");
        }
    }

    private function assertNotNull(mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($actual === null) {
            throw new RuntimeException("Assertion failed: expected non-null value, got null. {$message}");
        }
    }

    public function testTemplateModelAndDtoSlaEnabledFlag(): void
    {
        $dtoDefault = new SaveTicketTemplateDto(
            name:         'Standardanfrage',
            slug:         'standard-request',
            templateType: TicketType::SERVICE_REQUEST,
            category:     'Allgemein',
            description:  'Standard-Vorlage mit SLA',
        );
        $this->assertTrue($dtoDefault->isSlaEnabled, 'SaveTicketTemplateDto defaults to isSlaEnabled = true');

        $dtoExempt = new SaveTicketTemplateDto(
            name:         'Fristfreie Rückmeldung',
            slug:         'feedback-exempt',
            templateType: TicketType::SERVICE_REQUEST,
            category:     'Allgemein',
            description:  'Vorlage ohne Fristen',
            isSlaEnabled: false,
        );
        $this->assertFalse($dtoExempt->isSlaEnabled, 'SaveTicketTemplateDto supports isSlaEnabled = false');

        $item = new ServiceCatalogItem(
            id:               1,
            slug:             'feedback-exempt',
            name:             'Fristfreie Rückmeldung',
            category:         'Allgemein',
            description:      'Vorlage ohne Fristen',
            formSchema:       [],
            defaultImpact:    Impact::LOW,
            defaultUrgency:   Urgency::LOW,
            defaultPriority:  Priority::P4_LOW,
            requiresApproval: false,
            isActive:         true,
            createdAt:        $this->now,
            updatedAt:        $this->now,
            isSlaEnabled:     false,
        );
        $this->assertFalse($item->isSlaEnabled, 'ServiceCatalogItem preserves isSlaEnabled = false');
    }

    public function testTemplateManagementServicePersistsSlaFlagAndAuditLog(): void
    {
        $storedItems = [];
        $auditLogs = [];

        $repoMock = new class($this->createMockPdo(), $storedItems) extends ServiceCatalogRepository {
            public function __construct(PDO $pdo, public array &$items) {
                parent::__construct($pdo);
            }
            public function findBySlug(string $slug): ?ServiceCatalogItem {
                return $this->items[$slug] ?? null;
            }
            public function findById(int $id): ?ServiceCatalogItem {
                foreach ($this->items as $item) {
                    if ($item->id === $id) return $item;
                }
                return null;
            }
            public function insert(ServiceCatalogItem $item): int {
                $id = count($this->items) + 1;
                $inserted = new ServiceCatalogItem(
                    id:               $id,
                    slug:             $item->slug,
                    name:             $item->name,
                    category:         $item->category,
                    description:      $item->description,
                    formSchema:       $item->formSchema,
                    defaultImpact:    $item->defaultImpact,
                    defaultUrgency:   $item->defaultUrgency,
                    defaultPriority:  $item->defaultPriority,
                    requiresApproval: $item->requiresApproval,
                    isActive:         $item->isActive,
                    createdAt:        $item->createdAt,
                    updatedAt:        $item->updatedAt,
                    isSlaEnabled:     $item->isSlaEnabled,
                );
                $this->items[$item->slug] = $inserted;
                return $id;
            }
            public function update(ServiceCatalogItem $item): void {
                $this->items[$item->slug] = $item;
            }
        };

        $auditRepoMock = new class($this->createMockPdo(), $auditLogs) extends AuditLogRepository {
            public function __construct(PDO $pdo, public array &$logs) {
                parent::__construct($pdo);
            }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int {
                $this->logs[] = $dto;
                return count($this->logs);
            }
        };

        $service = new TemplateManagementService(
            repository:         $repoMock,
            auditLogRepository: $auditRepoMock,
            pdo:                $this->createMockPdo(),
            clock:              $this->clock,
        );

        $dto = new SaveTicketTemplateDto(
            name:         'Interne Feedback-Vorlage',
            slug:         'intern-feedback',
            templateType: TicketType::SERVICE_REQUEST,
            category:     'Feedback',
            description:  'Keine Fristen gewünscht',
            isSlaEnabled: false,
        );

        $created = $service->createTemplate($dto, actorUserId: 42);
        $this->assertFalse($created->isSlaEnabled, 'Created template has isSlaEnabled = false');
        $this->assertSame(1, count($auditLogs), 'One audit log was written');
        $this->assertSame(false, $auditLogs[0]->newValues['is_sla_enabled'], 'Audit log records is_sla_enabled = false');

        // Jetzt Vorlage bearbeiten und SLA aktivieren
        $updateDto = new SaveTicketTemplateDto(
            name:         'Interne Feedback-Vorlage',
            slug:         'intern-feedback',
            templateType: TicketType::SERVICE_REQUEST,
            category:     'Feedback',
            description:  'Fristen nachträglich aktiviert',
            isSlaEnabled: true,
        );

        $updated = $service->updateTemplate($created->id, $updateDto, actorUserId: 42);
        $this->assertTrue($updated->isSlaEnabled, 'Updated template now has isSlaEnabled = true');
        $this->assertSame(2, count($auditLogs), 'Second audit log written for update');
        $this->assertSame(false, $auditLogs[1]->oldValues['is_sla_enabled'], 'Old audit value was false');
        $this->assertSame(true, $auditLogs[1]->newValues['is_sla_enabled'], 'New audit value is true');
    }

    public function testTicketModelIsSlaExempt(): void
    {
        $ticketRegular = $this->createTestTicket(id: 101, slaProfileId: 1, isSlaExempt: false);
        $this->assertFalse($ticketRegular->isSlaExempt, 'Regular ticket is not exempt');
        $this->assertFalse($ticketRegular->isSlaExempt(), 'Regular ticket with SLA profile is not exempt');

        $ticketExempt = $this->createTestTicket(id: 102, slaProfileId: null, isSlaExempt: true);
        $this->assertTrue($ticketExempt->isSlaExempt, 'Exempt ticket property is true');
        $this->assertTrue($ticketExempt->isSlaExempt(), 'Exempt ticket isSlaExempt() returns true');
    }

    public function testStartSlaTimerListenerSkipsDeadlinesForExemptTemplate(): void
    {
        $exemptCatalogItem = new ServiceCatalogItem(
            id:               55,
            slug:             'exempt-survey',
            name:             'Mitarbeiterbefragung',
            category:         'HR',
            description:      'Fristfreie Vorlage',
            formSchema:       [],
            defaultImpact:    Impact::LOW,
            defaultUrgency:   Urgency::LOW,
            defaultPriority:  Priority::P4_LOW,
            requiresApproval: false,
            isActive:         true,
            createdAt:        $this->now,
            updatedAt:        $this->now,
            isSlaEnabled:     false,
        );

        $timerUpdates = [];
        $auditRecords = [];

        $ticketRepoMock = new class($this->createMockPdo(), $exemptCatalogItem, $timerUpdates) extends TicketRepository {
            public function __construct(PDO $pdo, private ServiceCatalogItem $catalogItem, public array &$updates) {
                parent::__construct($pdo);
            }
            public function findCatalogItemById(int $id): ?ServiceCatalogItem {
                return $this->catalogItem;
            }
            public function updateSlaTimers(int $ticketId, ?int $slaProfileId, ?DateTimeImmutable $firstResponseDueAtUtc, ?DateTimeImmutable $resolutionDueAtUtc, DateTimeImmutable $nowUtc, bool $isSlaExempt = false): void {
                $this->updates[] = [
                    'ticket_id'      => $ticketId,
                    'sla_profile_id' => $slaProfileId,
                    'first_response' => $firstResponseDueAtUtc,
                    'resolution'     => $resolutionDueAtUtc,
                    'is_sla_exempt'  => $isSlaExempt,
                ];
            }
        };

        $slaRepoMock = new class($this->createMockPdo()) extends SlaRepository {
            public function findActiveRoutingRules(): array { return []; }
        };

        $auditRepoMock = new class($this->createMockPdo(), $auditRecords) extends AuditLogRepository {
            public function __construct(PDO $pdo, public array &$records) {
                parent::__construct($pdo);
            }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int {
                $this->records[] = $dto;
                return count($this->records);
            }
        };
        $auditLoggerMock = new AuditLoggerService($auditRepoMock, $this->clock);

        $slaCalculator = new SlaCalculatorService($this->clock, $slaRepoMock);
        $priorityMatrix = new PriorityMatrixService($slaCalculator, $this->clock, $slaRepoMock);
        $listener = new StartSlaTimerListener($priorityMatrix, $ticketRepoMock, $slaRepoMock, $auditLoggerMock);

        $ticket = $this->createTestTicket(id: 201, catalogItemId: 55, isSlaExempt: false);
        $event = new TicketCreatedEvent($ticket, actorUserId: 10, occurredAt: $this->now);

        $listener->handle($event);

        $this->assertSame(1, count($timerUpdates), 'Timer update was performed');
        $this->assertNull($timerUpdates[0]['sla_profile_id'], 'SLA Profile is null');
        $this->assertNull($timerUpdates[0]['first_response'], 'First response due date is null');
        $this->assertNull($timerUpdates[0]['resolution'], 'Resolution due date is null');
        $this->assertTrue($timerUpdates[0]['is_sla_exempt'], 'Ticket is marked as is_sla_exempt = true');

        $this->assertSame(1, count($auditRecords), 'Audit log was recorded');
        $this->assertSame('sla_timers_disabled_by_template', $auditRecords[0]->action, 'Correct audit action recorded');
        $this->assertSame(true, $auditRecords[0]->newValues['is_sla_exempt'], 'Audit log confirms is_sla_exempt');
    }

    public function testStartSlaTimerListenerCalculatesSlaForRegularTemplate(): void
    {
        $regularCatalogItem = new ServiceCatalogItem(
            id:               56,
            slug:             'regular-request',
            name:             'Hardwareanforderung',
            category:         'IT',
            description:      'Reguläre Vorlage mit Frist',
            formSchema:       [],
            defaultImpact:    Impact::MEDIUM,
            defaultUrgency:   Urgency::MEDIUM,
            defaultPriority:  Priority::P3_MEDIUM,
            requiresApproval: false,
            isActive:         true,
            createdAt:        $this->now,
            updatedAt:        $this->now,
            isSlaEnabled:     true,
        );

        $timerUpdates = [];
        $auditRecords = [];

        $profile = new SlaProfile(
            id: 1,
            slug: 'sla-p3',
            name: 'P3 Business',
            priority: Priority::P3_MEDIUM,
            responseTimeMinutes: 240,
            resolutionTimeMinutes: 1440,
            warningThresholdPercent: 80,
            timezone: 'UTC',
            calendarCode: 'DE-BUND',
            is24x7: true,
            businessDays: [1,2,3,4,5,6,7],
            workStartTime: '00:00:00',
            workEndTime: '23:59:59',
            isActive: true,
            createdAt: $this->now,
            updatedAt: $this->now,
        );

        $ticketRepoMock = new class($this->createMockPdo(), $regularCatalogItem, $timerUpdates) extends TicketRepository {
            public function __construct(PDO $pdo, private ServiceCatalogItem $catalogItem, public array &$updates) {
                parent::__construct($pdo);
            }
            public function findCatalogItemById(int $id): ?ServiceCatalogItem {
                return $this->catalogItem;
            }
            public function updateSlaTimers(int $ticketId, ?int $slaProfileId, ?DateTimeImmutable $firstResponseDueAtUtc, ?DateTimeImmutable $resolutionDueAtUtc, DateTimeImmutable $nowUtc, bool $isSlaExempt = false): void {
                $this->updates[] = [
                    'ticket_id'      => $ticketId,
                    'sla_profile_id' => $slaProfileId,
                    'first_response' => $firstResponseDueAtUtc,
                    'resolution'     => $resolutionDueAtUtc,
                    'is_sla_exempt'  => $isSlaExempt,
                ];
            }
        };

        $slaRepoMock = new class($this->createMockPdo(), $profile) extends SlaRepository {
            public function __construct(PDO $pdo, private SlaProfile $p) { parent::__construct($pdo); }
            public function findActiveProfileByPriority(Priority $priority): ?SlaProfile { return $this->p; }
            public function findHolidaysByCalendar(string $calendarCode = 'DE-BUND'): array { return []; }
            public function findActiveRoutingRules(): array { return []; }
        };

        $auditRepoMock = new class($this->createMockPdo(), $auditRecords) extends AuditLogRepository {
            public function __construct(PDO $pdo, public array &$records) {
                parent::__construct($pdo);
            }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int {
                $this->records[] = $dto;
                return count($this->records);
            }
        };
        $auditLoggerMock = new AuditLoggerService($auditRepoMock, $this->clock);

        $slaCalculator = new SlaCalculatorService($this->clock, $slaRepoMock);
        $priorityMatrix = new PriorityMatrixService($slaCalculator, $this->clock, $slaRepoMock);
        $listener = new StartSlaTimerListener($priorityMatrix, $ticketRepoMock, $slaRepoMock, $auditLoggerMock);

        $ticket = $this->createTestTicket(id: 202, catalogItemId: 56, isSlaExempt: false);
        $event = new TicketCreatedEvent($ticket, actorUserId: 10, occurredAt: $this->now);

        $listener->handle($event);

        $this->assertSame(1, count($timerUpdates), 'Timer update performed');
        $this->assertSame(1, $timerUpdates[0]['sla_profile_id'], 'SLA Profile assigned');
        $this->assertNotNull($timerUpdates[0]['first_response'], 'First response date calculated');
        $this->assertNotNull($timerUpdates[0]['resolution'], 'Resolution date calculated');
        $this->assertFalse($timerUpdates[0]['is_sla_exempt'], 'Ticket is not exempt');
        $this->assertSame(0, count($auditRecords), 'No disabled audit log for regular ticket');
    }

    public function testSlaCalculatorServiceEvaluatesExemptTicketSafely(): void
    {
        $calculator = new SlaCalculatorService($this->clock);

        $exemptTicket = $this->createTestTicket(id: 301, slaProfileId: null, isSlaExempt: true);
        $metrics = $calculator->evaluateTicketSla($exemptTicket);

        $this->assertNull($metrics->profile, 'Exempt ticket metrics have null profile');
        $this->assertSame(0, $metrics->elapsedBusinessSeconds, 'Elapsed seconds is 0');
        $this->assertSame(0, $metrics->remainingBusinessSeconds, 'Remaining seconds is 0');
        $this->assertFalse($metrics->isBreached, 'Exempt ticket cannot be breached');
        $this->assertFalse($metrics->isWarning, 'Exempt ticket cannot be in warning');
    }

    public function testTicketServicePriorityOverridePreservesOrReactivatesSla(): void
    {
        $slaProfile = new SlaProfile(
            id: 2,
            slug: 'sla-p1',
            name: 'P1 Notfall',
            priority: Priority::P1_CRITICAL,
            responseTimeMinutes: 30,
            resolutionTimeMinutes: 120,
            warningThresholdPercent: 80,
            timezone: 'UTC',
            calendarCode: 'DE-BUND',
            is24x7: true,
            businessDays: [1,2,3,4,5,6,7],
            workStartTime: '00:00:00',
            workEndTime: '23:59:59',
            isActive: true,
            createdAt: $this->now,
            updatedAt: $this->now,
        );

        $exemptTicket = $this->createTestTicket(id: 401, isSlaExempt: true);
        $updatedValues = [];

        $ticketRepoMock = new class($this->createMockPdo(), $exemptTicket, $updatedValues) extends TicketRepository {
            public function __construct(PDO $pdo, public Ticket $ticket, public array &$updates) {
                parent::__construct($pdo);
            }
            public function findById(int $id, ?int $viewerUserId = null): ?Ticket {
                return $this->ticket;
            }
            public function updatePriorityAndSlaWithOptimisticLock(
                int $ticketId,
                Impact $impact,
                Urgency $urgency,
                Priority $priority,
                ?int $slaProfileId,
                ?DateTimeImmutable $firstResponseDueAtUtc,
                ?DateTimeImmutable $resolutionDueAtUtc,
                int $expectedVersion,
                DateTimeImmutable $nowUtc,
                bool $isSlaExempt = false,
            ): bool {
                $this->updates = [
                    'impact'         => $impact,
                    'urgency'        => $urgency,
                    'priority'       => $priority,
                    'sla_profile_id' => $slaProfileId,
                    'is_sla_exempt'  => $isSlaExempt,
                ];
                $this->ticket = new Ticket(
                    id:                      $this->ticket->id,
                    ticketNumber:            $this->ticket->ticketNumber,
                    type:                    $this->ticket->type,
                    catalogItemId:           $this->ticket->catalogItemId,
                    catalogItemName:         $this->ticket->catalogItemName,
                    requesterId:             $this->ticket->requesterId,
                    requesterName:           $this->ticket->requesterName,
                    requesterDepartment:     $this->ticket->requesterDepartment,
                    assignedAgentId:         $this->ticket->assignedAgentId,
                    assignedAgentName:       $this->ticket->assignedAgentName,
                    masterTicketId:          $this->ticket->masterTicketId,
                    title:                   $this->ticket->title,
                    description:             $this->ticket->description,
                    category:                $this->ticket->category,
                    status:                  $this->ticket->status,
                    impact:                  $impact,
                    urgency:                 $urgency,
                    priority:                $priority,
                    customFields:            $this->ticket->customFields,
                    resolutionSummary:       $this->ticket->resolutionSummary,
                    version:                 $expectedVersion + 1,
                    resolvedAt:              null,
                    closedAt:                null,
                    createdAt:               $this->ticket->createdAt,
                    updatedAt:               $nowUtc,
                    slaProfileId:            $slaProfileId,
                    isSlaExempt:             $isSlaExempt,
                );
                return true;
            }
        };

        $slaRepoMock = new class($this->createMockPdo(), $slaProfile) extends SlaRepository {
            public function __construct(PDO $pdo, private SlaProfile $p) { parent::__construct($pdo); }
            public function findActiveProfileByPriority(Priority $priority): ?SlaProfile { return $this->p; }
            public function findHolidaysByCalendar(string $calendarCode = 'DE-BUND'): array { return []; }
            public function findPausesByTicketId(int $ticketId): array { return []; }
            public function findSubtasksByTicketId(int $ticketId): array { return []; }
        };

        $auditRepo = new class($this->createMockPdo()) extends AuditLogRepository {
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int { return 1; }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);

        $slaCalculator = new SlaCalculatorService($this->clock, $slaRepoMock, $ticketRepoMock);
        $priorityMatrix = new PriorityMatrixService($slaCalculator, $this->clock, $slaRepoMock);

        $ticketService = new TicketService(
            pdo:                    $this->createMockPdo(),
            ticketRepository:       $ticketRepoMock,
            userRepository:         new \App\Repositories\UserRepository($this->createMockPdo()),
            slaRepository:          $slaRepoMock,
            stateMachine:           new \App\Services\TicketStateMachine(),
            catalogValidator:       new \App\Services\ServiceCatalogValidator(),
            priorityMatrix:         $priorityMatrix,
            slaCalculator:          $slaCalculator,
            attachmentService:      new \App\Services\AttachmentService($ticketRepoMock, $this->clock),
            auditLogger:            $auditLogger,
            eventDispatcher:        new \App\Core\EventDispatcher(),
            clock:                  $this->clock,
        );

        // Fall A: Prioritätsänderung OHNE explizite SLA-Aktivierung -> bleibt im Standard fristfrei!
        $dtoWithoutSla = new OverrideTicketPriorityDto(
            ticketId:        401,
            impact:          Impact::HIGH,
            urgency:         Urgency::HIGH,
            reason:          'Kritische Nachjustierung ohne SLA',
            expectedVersion: 1,
            actorUserId:     5,
            actorRole:       UserRole::AGENT,
            enableSla:       null,
        );

        $resA = $ticketService->overridePriorityAndSla($dtoWithoutSla);
        $this->assertTrue($resA->isSlaExempt, 'Remains exempt without enableSla');
        $this->assertNull($resA->slaProfileId, 'SLA Profile remains null');
        $this->assertSame(Priority::P2_HIGH, $resA->priority, 'Priority updated');

        // Fall B: Prioritätsänderung MIT expliziter SLA-Aktivierung (enableSla = true)
        $dtoWithSla = new OverrideTicketPriorityDto(
            ticketId:        401,
            impact:          Impact::CRITICAL,
            urgency:         Urgency::HIGH,
            reason:          'Eskalation: SLA-Fristen nun zwingend erforderlich',
            expectedVersion: 2,
            actorUserId:     5,
            actorRole:       UserRole::AGENT,
            enableSla:       true,
        );

        $resB = $ticketService->overridePriorityAndSla($dtoWithSla);
        $this->assertFalse($resB->isSlaExempt, 'No longer exempt when enableSla = true');
        $this->assertSame(2, $resB->slaProfileId, 'SLA Profile 2 assigned');
        $this->assertSame(Priority::P1_CRITICAL, $resB->priority, 'P1 assigned');
    }

    public function testReportingExcludesExemptTicketsAndProvidesMetric(): void
    {
        $repoMock = new class($this->createMockPdo()) extends ReportingRepository {
            public function calculateMttrMinutes(): int { return 120; }
            public function calculateFcrRate(): float { return 80.0; }
            public function calculateSlaComplianceRate(): float { return 95.0; }
            public function getTicketStatusTotals(): array {
                return ['totalResolved' => 100, 'totalBreached' => 5, 'totalOpen' => 20];
            }
            public function getBacklogByPriority(): array { return []; }
            public function getBacklogByStatus(): array { return []; }
            public function getVolumeByType(): array { return []; }
            public function getSlaExemptStats(): array {
                return [
                    'totalTickets'     => 150,
                    'exemptTickets'    => 30,
                    'exemptPercentage' => 20.0,
                ];
            }
        };

        $auditRepo = new class($this->createMockPdo()) extends AuditLogRepository {};
        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);

        $service = new ReportingService($repoMock, $auditLogger, $this->clock);
        $dashboard = $service->getKpiDashboard();

        $this->assertSame(30, $dashboard->slaExemptTickets, 'Exempt tickets metric present');
        $this->assertSame(20.0, $dashboard->slaExemptPercentage, 'Exempt tickets percentage present');
        $this->assertSame(95.0, $dashboard->slaComplianceRatePercent, 'SLA Compliance rate is 95%');
    }

    private function createTestTicket(int $id, ?int $catalogItemId = null, ?int $slaProfileId = null, bool $isSlaExempt = false): Ticket
    {
        return new Ticket(
            id:                  $id,
            ticketNumber:        'INC-2026-000' . $id,
            type:                TicketType::SERVICE_REQUEST,
            catalogItemId:       $catalogItemId,
            catalogItemName:     $catalogItemId !== null ? 'Katalog-Leistung' : null,
            requesterId:         10,
            requesterName:       'Max Mustermann',
            requesterDepartment: 'Vertrieb',
            assignedAgentId:     null,
            assignedAgentName:   null,
            masterTicketId:      null,
            title:               'Testvorgang ' . $id,
            description:         'Beschreibung für Testvorgang ' . $id,
            category:            'Allgemein',
            status:              TicketStatus::NEW,
            impact:              Impact::LOW,
            urgency:             Urgency::LOW,
            priority:            Priority::P4_LOW,
            customFields:        [],
            resolutionSummary:   null,
            version:             1,
            resolvedAt:          null,
            closedAt:            null,
            createdAt:           $this->now,
            updatedAt:           $this->now,
            slaProfileId:        $slaProfileId,
            isSlaExempt:         $isSlaExempt,
        );
    }

    private function createMockPdo(): PDO
    {
        return new class extends PDO {
            public function __construct() {}
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function rollBack(): bool { return true; }
            public function inTransaction(): bool { return false; }
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): false { return false; }
        };
    }
}
