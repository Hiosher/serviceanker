<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\AddTicketCommentDto;
use App\DTOs\ChangeTicketStatusDto;
use App\DTOs\CreateIncidentDto;
use App\DTOs\CreateServiceRequestDto;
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
        $this->testCreateIncidentAndServiceRequestDoNotMarkCustomerResponse();
        $this->testAddCommentRecordsActivityAndTouchesUpdatedAt();
        $this->testInternalNoteAndStaffStatusChangeOnOwnTicketAreNotCustomerResponse();
        $this->testMarkTicketReadByUserTracking();
        $this->testStatusChangeUpdatesActivityAndReadStatus();
        $this->testActivityFilterLogic();
        $this->testSqliteRepositoryCommentCountNeedsAttentionAndCleanupMigration();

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
        $this->assertTrue($t2->hasRecordedFollowUpActivity(), 'Ticket mit Antwort hat Folgeaktivität');

        // 3. Frisch angelegtes Ticket in Version 1 ohne Verlauf darf kein Kundenantwort-Badge erhalten
        $t3 = new Ticket(
            id: 3,
            ticketNumber: 'INC-2026-00003',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 10,
            requesterName: 'Max Melder',
            requesterDepartment: 'Vertrieb',
            assignedAgentId: null,
            assignedAgentName: null,
            masterTicketId: null,
            title: 'Neues Ticket ohne Verlauf',
            description: 'Erstmeldung',
            category: 'Hardware',
            status: TicketStatus::NEW,
            impact: Impact::MEDIUM,
            urgency: Urgency::MEDIUM,
            priority: Priority::P3_MEDIUM,
            customFields: null,
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: $created,
            updatedAt: $created,
            lastActivityAt: $created,
            lastActivityAuthorName: null,
            lastActivityIsRequester: false,
            hasUnreadUpdate: true,
            commentCount: 0,
        );
        $this->assertFalse($t3->hasCustomerResponse(), 'Neu angelegtes Ticket darf nicht als Kundenantwort markiert sein');
        $this->assertFalse($t3->hasRecordedFollowUpActivity(), 'Neu angelegtes Ticket hat noch keine Folgeaktivität');

        // 4. Altdaten-Schutz: Ticket in Version 1 (oder auto-routed ASSIGNED) ohne Kommentare trotz lastActivityIsRequester = true
        $tLegacyNew = new Ticket(
            id: 4,
            ticketNumber: 'INC-2026-00004',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 10,
            requesterName: 'Max Melder',
            requesterDepartment: null,
            assignedAgentId: null,
            assignedAgentName: null,
            masterTicketId: null,
            title: 'Altdaten-Ticket v1 ohne Kommentare',
            description: 'Erstmeldung vor Fix',
            category: 'Hardware',
            status: TicketStatus::NEW,
            impact: Impact::LOW,
            urgency: Urgency::LOW,
            priority: Priority::P4_LOW,
            customFields: null,
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: $created,
            updatedAt: $created,
            lastActivityAt: $created,
            lastActivityAuthorName: 'Max Melder',
            lastActivityIsRequester: true,
            hasUnreadUpdate: false,
            commentCount: 0,
        );
        $this->assertFalse($tLegacyNew->hasCustomerResponse(), 'Legacy-Ticket v1 ohne Kommentare darf kein Kundenantwort-Badge zeigen');
        $this->assertFalse($tLegacyNew->hasRecordedFollowUpActivity(), 'Legacy-Ticket v1 ohne Kommentare zeigt Erstellt-Hinweis statt Melder-Antwort');

        $tLegacyRouted = new Ticket(
            id: 5,
            ticketNumber: 'SRQ-2026-00005',
            type: TicketType::SERVICE_REQUEST,
            catalogItemId: 1,
            catalogItemName: 'Software',
            requesterId: 10,
            requesterName: 'Max Melder',
            requesterDepartment: null,
            assignedAgentId: 5,
            assignedAgentName: 'Anna Agent',
            masterTicketId: null,
            title: 'Auto-gerouteter Request ohne Kommentare',
            description: 'Erstmeldung vor Fix',
            category: 'Software',
            status: TicketStatus::ASSIGNED,
            impact: Impact::LOW,
            urgency: Urgency::LOW,
            priority: Priority::P4_LOW,
            customFields: null,
            resolutionSummary: null,
            version: 2,
            resolvedAt: null,
            closedAt: null,
            createdAt: $created,
            updatedAt: $created,
            lastActivityAt: $created,
            lastActivityAuthorName: 'Max Melder',
            lastActivityIsRequester: true,
            hasUnreadUpdate: false,
            commentCount: 0,
        );
        $this->assertFalse($tLegacyRouted->hasCustomerResponse(), 'Auto-geroutetes Ticket ohne Verlauf darf kein Kundenantwort-Badge zeigen');

        // 5. Ticket in Version 1 MIT echtem Kundenkommentar im Verlauf -> Kundenantwort aktiv
        $tCommentedV1 = new Ticket(
            id: 6,
            ticketNumber: 'INC-2026-00006',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 10,
            requesterName: 'Max Melder',
            requesterDepartment: null,
            assignedAgentId: null,
            assignedAgentName: null,
            masterTicketId: null,
            title: 'Neues Ticket mit Nachtrag des Melders',
            description: 'Erstmeldung',
            category: 'Hardware',
            status: TicketStatus::NEW,
            impact: Impact::MEDIUM,
            urgency: Urgency::MEDIUM,
            priority: Priority::P3_MEDIUM,
            customFields: null,
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: $created,
            updatedAt: $customerUpdate,
            lastActivityAt: $customerUpdate,
            lastActivityAuthorName: 'Max Melder',
            lastActivityIsRequester: true,
            hasUnreadUpdate: true,
            commentCount: 1,
        );
        $this->assertTrue($tCommentedV1->hasCustomerResponse(), 'Ticket mit echtem Melder-Kommentar im Verlauf muss Kundenantwort anzeigen');
        $this->assertTrue($tCommentedV1->hasRecordedFollowUpActivity(), 'Ticket mit Kommentar zeigt Akteur der Folgeaktivität');
    }

    private function testCreateIncidentAndServiceRequestDoNotMarkCustomerResponse(): void
    {
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-27 11:00:00', new \DateTimeZone('UTC'));
            }
        };

        $acts = [];
        $reads = [];
        $storedTickets = [];

        $mockRepo = new class($acts, $reads, $storedTickets) extends TicketRepository {
            private int $seq = 100;
            public function __construct(public array &$acts, public array &$reads, public array &$storedTickets) {}
            public function findCatalogItemById(int $id): ?ServiceCatalogItem {
                $now = new DateTimeImmutable('2026-10-01 00:00:00', new \DateTimeZone('UTC'));
                return new ServiceCatalogItem(
                    id: $id,
                    slug: 'standard-software',
                    name: 'Standard-Software',
                    category: 'Software',
                    description: 'Bestellung Standard-Software',
                    formSchema: [],
                    defaultImpact: Impact::LOW,
                    defaultUrgency: Urgency::LOW,
                    defaultPriority: Priority::P4_LOW,
                    requiresApproval: false,
                    isActive: true,
                    createdAt: $now,
                    updatedAt: $now,
                );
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
                $id = ++$this->seq;
                $this->storedTickets[$id] = new Ticket(
                    id: $id,
                    ticketNumber: $ticketNumber,
                    type: $type,
                    catalogItemId: $catalogItemId,
                    catalogItemName: $catalogItemId !== null ? 'Standard-Software' : null,
                    requesterId: $requesterId,
                    requesterName: 'Max Melder',
                    requesterDepartment: 'Vertrieb',
                    assignedAgentId: $assignedAgentId,
                    assignedAgentName: null,
                    masterTicketId: null,
                    title: $title,
                    description: $description,
                    category: $category,
                    status: $status,
                    impact: $impact,
                    urgency: $urgency,
                    priority: $priority,
                    customFields: $customFields,
                    resolutionSummary: null,
                    version: 1,
                    resolvedAt: null,
                    closedAt: null,
                    createdAt: $nowUtc,
                    updatedAt: $nowUtc,
                    serviceCenterId: $serviceCenterId,
                    lastActivityAt: null,
                    lastActivityAuthorName: null,
                    lastActivityIsRequester: false,
                    hasUnreadUpdate: false,
                    commentCount: 0,
                );
                return $id;
            }
            public function setCreatedByUserId(int $ticketId, int $createdByUserId): void {}
            public function nextTicketNumber(string $prefix, DateTimeImmutable $dateUtc): string {
                return sprintf('%s#%s-%04d', $prefix, $dateUtc->format('Y-m-d'), $this->seq);
            }
            public function updateTicketNumber(int $ticketId, string $ticketNumber): void {
                $t = $this->storedTickets[$ticketId];
                $this->storedTickets[$ticketId] = new Ticket(
                    id: $t->id,
                    ticketNumber: $ticketNumber,
                    type: $t->type,
                    catalogItemId: $t->catalogItemId,
                    catalogItemName: $t->catalogItemName,
                    requesterId: $t->requesterId,
                    requesterName: $t->requesterName,
                    requesterDepartment: $t->requesterDepartment,
                    assignedAgentId: $t->assignedAgentId,
                    assignedAgentName: $t->assignedAgentName,
                    masterTicketId: $t->masterTicketId,
                    title: $t->title,
                    description: $t->description,
                    category: $t->category,
                    status: $t->status,
                    impact: $t->impact,
                    urgency: $t->urgency,
                    priority: $t->priority,
                    customFields: $t->customFields,
                    resolutionSummary: $t->resolutionSummary,
                    version: $t->version,
                    resolvedAt: $t->resolvedAt,
                    closedAt: $t->closedAt,
                    createdAt: $t->createdAt,
                    updatedAt: $t->updatedAt,
                    serviceCenterId: $t->serviceCenterId,
                    lastActivityAt: $t->lastActivityAt,
                    lastActivityAuthorName: $t->lastActivityAuthorName,
                    lastActivityIsRequester: $t->lastActivityIsRequester,
                    hasUnreadUpdate: $t->hasUnreadUpdate,
                    commentCount: $t->commentCount,
                );
            }
            public function recordTicketActivity(int $ticketId, DateTimeImmutable $nowUtc, ?string $authorName = null, bool $isRequester = false): void {
                $this->acts[] = [
                    'ticket_id'    => $ticketId,
                    'author_name'  => $authorName,
                    'is_requester' => $isRequester,
                ];
                $t = $this->storedTickets[$ticketId];
                $this->storedTickets[$ticketId] = new Ticket(
                    id: $t->id,
                    ticketNumber: $t->ticketNumber,
                    type: $t->type,
                    catalogItemId: $t->catalogItemId,
                    catalogItemName: $t->catalogItemName,
                    requesterId: $t->requesterId,
                    requesterName: $t->requesterName,
                    requesterDepartment: $t->requesterDepartment,
                    assignedAgentId: $t->assignedAgentId,
                    assignedAgentName: $t->assignedAgentName,
                    masterTicketId: $t->masterTicketId,
                    title: $t->title,
                    description: $t->description,
                    category: $t->category,
                    status: $t->status,
                    impact: $t->impact,
                    urgency: $t->urgency,
                    priority: $t->priority,
                    customFields: $t->customFields,
                    resolutionSummary: $t->resolutionSummary,
                    version: $t->version,
                    resolvedAt: $t->resolvedAt,
                    closedAt: $t->closedAt,
                    createdAt: $t->createdAt,
                    updatedAt: $nowUtc,
                    serviceCenterId: $t->serviceCenterId,
                    lastActivityAt: $nowUtc,
                    lastActivityAuthorName: $authorName,
                    lastActivityIsRequester: $isRequester,
                    hasUnreadUpdate: $t->hasUnreadUpdate,
                    commentCount: $t->commentCount,
                );
            }
            public function markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void {
                $this->reads[] = ['ticket_id' => $ticketId, 'user_id' => $userId];
            }
            public function findById(int $id): ?Ticket {
                return $this->storedTickets[$id] ?? null;
            }
        };

        $mockUserRepo = new class extends UserRepository {
            public function __construct() {}
            public function findById(int $id): ?User {
                $now = new DateTimeImmutable();
                return new User(
                    id: $id,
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
        };

        $service = $this->createTicketService($mockRepo, $mockUserRepo, $clock);

        $incident = $service->createIncident(new CreateIncidentDto(
            title: 'Drucker druckt nicht mehr',
            description: 'Seit heute Morgen meldet der Netzwerkdrucker Papierstau.',
            category: 'Hardware',
            impact: Impact::MEDIUM,
            urgency: Urgency::MEDIUM,
            requesterId: 10,
            attachment: null,
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit',
        ));

        $this->assertFalse($incident->lastActivityIsRequester, 'Neuer Incident darf lastActivityIsRequester nicht auf true setzen');
        $this->assertNull($incident->lastActivityAuthorName, 'Neuer Incident darf keinen Folge-Akteur setzen');
        $this->assertFalse($incident->hasCustomerResponse(), 'Neuer Incident darf kein Kundenantwort-Badge erhalten');
        $this->assertFalse($incident->hasRecordedFollowUpActivity(), 'Neuer Incident zeigt Erstellt-Hinweis statt Antwort-Akteur');
        $this->assertEquals(1, $incident->version, 'Neuer Incident startet in Version 1');
        $this->assertCount(1, $mockRepo->acts, 'recordTicketActivity wird bei Incident-Anlage aufgerufen');
        $this->assertFalse($mockRepo->acts[0]['is_requester'], 'Incident-Erstanlage speichert is_requester = false');
        $this->assertNull($mockRepo->acts[0]['author_name'], 'Incident-Erstanlage speichert author_name = null');

        $request = $service->createServiceRequest(new CreateServiceRequestDto(
            catalogItemId: 1,
            title: 'Bitte Softwarepaket installieren',
            description: 'Ich benötige das Standard-PDF-Werkzeug auf meinem Arbeitsplatz.',
            urgency: Urgency::LOW,
            requesterId: 10,
            customFields: [],
            attachment: null,
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit',
        ));

        $this->assertFalse($request->lastActivityIsRequester, 'Neuer Service Request darf lastActivityIsRequester nicht auf true setzen');
        $this->assertNull($request->lastActivityAuthorName, 'Neuer Service Request darf keinen Folge-Akteur setzen');
        $this->assertFalse($request->hasCustomerResponse(), 'Neuer Service Request darf kein Kundenantwort-Badge erhalten');
        $this->assertFalse($request->hasRecordedFollowUpActivity(), 'Neuer Service Request zeigt Erstellt-Hinweis statt Antwort-Akteur');
        $this->assertEquals(1, $request->version, 'Neuer Service Request startet in Version 1');
        $this->assertCount(2, $mockRepo->acts, 'recordTicketActivity wird bei Service-Request-Anlage aufgerufen');
        $this->assertFalse($mockRepo->acts[1]['is_requester'], 'Service-Request-Erstanlage speichert is_requester = false');
        $this->assertNull($mockRepo->acts[1]['author_name'], 'Service-Request-Erstanlage speichert author_name = null');
        $this->assertCount(2, $mockRepo->reads, 'Ersteller markiert beide neuen Tickets für sich als gelesen');
    }

    private function testInternalNoteAndStaffStatusChangeOnOwnTicketAreNotCustomerResponse(): void
    {
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-27 14:00:00', new \DateTimeZone('UTC'));
            }
        };

        $acts = [];
        $mockRepo = new class($acts) extends TicketRepository {
            public function __construct(public array &$acts) {}
            public function findById(int $id): ?Ticket {
                $utc = new \DateTimeZone('UTC');
                return new Ticket(
                    id: $id,
                    ticketNumber: 'INC-2026-00055',
                    type: TicketType::INCIDENT,
                    catalogItemId: null,
                    catalogItemName: null,
                    requesterId: 5,
                    requesterName: 'Anna Agent',
                    requesterDepartment: 'IT',
                    assignedAgentId: 5,
                    assignedAgentName: 'Anna Agent',
                    masterTicketId: null,
                    title: 'Eigenes Test-Ticket eines Bearbeiters',
                    description: 'Testbeschreibung für Staff-Requester-Fall',
                    category: 'IT',
                    status: TicketStatus::IN_PROGRESS,
                    impact: Impact::LOW,
                    urgency: Urgency::LOW,
                    priority: Priority::P4_LOW,
                    customFields: null,
                    resolutionSummary: null,
                    version: 2,
                    resolvedAt: null,
                    closedAt: null,
                    createdAt: new DateTimeImmutable('2026-10-27 10:00:00', $utc),
                    updatedAt: new DateTimeImmutable('2026-10-27 10:00:00', $utc),
                );
            }
            public function insertComment(int $ticketId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int {
                return 501;
            }
            public function updateStatusWithOptimisticLock(int $ticketId, TicketStatus $newStatus, ?string $resolutionSummary, ?DateTimeImmutable $resolvedAtUtc, ?DateTimeImmutable $closedAtUtc, int $expectedVersion, DateTimeImmutable $nowUtc): bool {
                return true;
            }
            public function recordTicketActivity(int $ticketId, DateTimeImmutable $nowUtc, ?string $authorName = null, bool $isRequester = false): void {
                $this->acts[] = ['author' => $authorName, 'is_requester' => $isRequester];
            }
            public function markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void {}
            public function findCommentsByTicketId(int $ticketId, bool $includeInternal): array {
                return [
                    new TicketComment(
                        id: 501,
                        ticketId: $ticketId,
                        authorId: 5,
                        authorName: 'Anna Agent',
                        authorRole: UserRole::AGENT,
                        body: 'Interne Analyse-Notiz',
                        isInternal: true,
                        createdAt: new DateTimeImmutable(),
                    ),
                ];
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

        // Interne Notiz eines Bearbeiters am eigenen Ticket darf niemals isRequester = true setzen
        $service->addComment(new AddTicketCommentDto(
            ticketId: 55,
            authorId: 5,
            authorRole: UserRole::AGENT,
            body: 'Interne Analyse-Notiz',
            isInternal: true,
            attachment: null,
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit',
        ));
        $this->assertFalse($mockRepo->acts[0]['is_requester'], 'Interne Notiz am eigenen Ticket darf keine Kundenantwort setzen');

        // Statuswechsel eines Bearbeiters am eigenen Ticket in Staff-Rolle ist Support-Aktivität
        $service->changeStatus(new ChangeTicketStatusDto(
            ticketId: 55,
            targetStatus: TicketStatus::PENDING_CUSTOMER,
            expectedVersion: 2,
            actorUserId: 5,
            actorRole: UserRole::AGENT,
            resolutionSummary: null,
            comment: 'Warte auf weitere Logs.',
            isInternalComment: false,
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit',
        ));
        $this->assertFalse($mockRepo->acts[1]['is_requester'], 'Staff-Statuswechsel am eigenen Ticket darf keine Kundenantwort setzen');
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

    private function testSqliteRepositoryCommentCountNeedsAttentionAndCleanupMigration(): void
    {
        // 1. Repository-SQL & Hydration immer ohne Datenbanktreiber prüfen
        $queries = [];
        $fakePdo = new class($queries) extends PDO {
            public function __construct(public array &$queries) {}
            public function getAttribute(int $attribute): mixed
            {
                return $attribute === PDO::ATTR_DRIVER_NAME ? 'mysql' : null;
            }
            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                $this->queries[] = $query;
                return new class extends \PDOStatement {
                    public function execute(?array $params = null): bool { return true; }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
                    public function fetchColumn(int $column = 0): mixed { return 0; }
                };
            }
        };

        $fakeRepo = new TicketRepository($fakePdo);
        $fakeRepo->findByFilter(new TicketFilterDto(activityFilter: 'needs_attention', viewerUserId: 5));
        $sqlNeeds = (string) end($queries);
        $this->assertTrue(str_contains($sqlNeeds, '`comment_count`'), 'baseTicketSelectSql projiziert comment_count');
        $this->assertTrue(str_contains($sqlNeeds, 'EXISTS (SELECT 1 FROM `ticket_comments`'), 'Staff-Filter needs_attention prüft auf Kommentarverlauf oder Folgeversion');
        $this->assertTrue(str_contains($sqlNeeds, "NOT IN ('resolved', 'closed')"), 'Staff-Filter needs_attention schließt gelöste/geschlossene Tickets aus');

        $refHydrate = new \ReflectionMethod(TicketRepository::class, 'hydrateTicket');
        $hydratedLegacy = $refHydrate->invoke($fakeRepo, [
            'id'                         => 200,
            'ticket_number'              => 'INC-2026-00200',
            'type'                       => 'incident',
            'catalog_item_id'            => null,
            'catalog_item_name'          => null,
            'requester_id'               => 10,
            'requester_name'             => 'Max Melder',
            'requester_department'       => 'Vertrieb',
            'assigned_agent_id'          => null,
            'assigned_agent_name'        => null,
            'master_ticket_id'           => null,
            'title'                      => 'Hydrated v1 ohne Verlauf',
            'description'                => 'Beschreibung',
            'category'                   => 'IT',
            'status'                     => 'new',
            'impact'                     => 'medium',
            'urgency'                    => 'medium',
            'priority'                   => 'p3_medium',
            'custom_fields'              => null,
            'resolution_summary'         => null,
            'version'                    => 1,
            'resolved_at'                => null,
            'closed_at'                  => null,
            'created_at'                 => '2026-10-27 09:00:00',
            'updated_at'                 => '2026-10-27 09:00:00',
            'last_activity_at'           => '2026-10-27 09:00:00',
            'last_activity_author_name'  => 'Max Melder',
            'last_activity_is_requester' => 1,
            'has_unread_update'          => 0,
            'comment_count'              => 0,
        ]);
        $this->assertEquals(0, $hydratedLegacy->commentCount, 'hydrateTicket übernimmt comment_count = 0');
        $this->assertFalse($hydratedLegacy->hasCustomerResponse(), 'Hydriertes v1-Ticket ohne Verlauf zeigt kein Kundenantwort-Badge');
        $this->assertFalse($hydratedLegacy->hasRecordedFollowUpActivity(), 'Hydriertes v1-Ticket ohne Verlauf zeigt Erstellt-Hinweis');

        $hydratedWithComment = $refHydrate->invoke($fakeRepo, [
            'id'                         => 201,
            'ticket_number'              => 'INC-2026-00201',
            'type'                       => 'incident',
            'catalog_item_id'            => null,
            'catalog_item_name'          => null,
            'requester_id'               => 10,
            'requester_name'             => 'Max Melder',
            'requester_department'       => 'Vertrieb',
            'assigned_agent_id'          => 5,
            'assigned_agent_name'        => 'Anna Agent',
            'master_ticket_id'           => null,
            'title'                      => 'Hydrated mit Kundenkommentar',
            'description'                => 'Beschreibung',
            'category'                   => 'IT',
            'status'                     => 'in_progress',
            'impact'                     => 'medium',
            'urgency'                    => 'medium',
            'priority'                   => 'p3_medium',
            'custom_fields'              => null,
            'resolution_summary'         => null,
            'version'                    => 2,
            'resolved_at'                => null,
            'closed_at'                  => null,
            'created_at'                 => '2026-10-27 09:00:00',
            'updated_at'                 => '2026-10-27 09:10:00',
            'last_activity_at'           => '2026-10-27 09:10:00',
            'last_activity_author_name'  => 'Max Melder',
            'last_activity_is_requester' => 1,
            'has_unread_update'          => 1,
            'comment_count'              => 1,
        ]);
        $this->assertEquals(1, $hydratedWithComment->commentCount, 'hydrateTicket übernimmt comment_count = 1');
        $this->assertTrue($hydratedWithComment->hasCustomerResponse(), 'Hydriertes Ticket mit Kundenkommentar zeigt Kundenantwort-Badge');
        $this->assertTrue($hydratedWithComment->hasRecordedFollowUpActivity(), 'Hydriertes Ticket mit Kundenkommentar zeigt Akteur');

        // 2. Multi-DBMS-Migration 102 prüfen (Existenz, MySQL-Parität & Dialekt-Syntax)
        $rootDir = dirname(__DIR__, 2);
        $mRoot   = $rootDir . '/database/migrations/102_reset_initial_ticket_customer_response_flag.sql';
        $mMysql  = $rootDir . '/database/migrations/mysql/102_reset_initial_ticket_customer_response_flag.sql';
        $mPgsql  = $rootDir . '/database/migrations/pgsql/102_reset_initial_ticket_customer_response_flag.sql';
        $mSqlsrv = $rootDir . '/database/migrations/sqlsrv/102_reset_initial_ticket_customer_response_flag.sql';

        $this->assertTrue(is_file($mRoot) && is_file($mMysql) && is_file($mPgsql) && is_file($mSqlsrv), 'Migration 102 existiert für alle DBMS-Dialekte');
        $rootSql = (string) file_get_contents($mRoot);
        $this->assertEquals($rootSql, (string) file_get_contents($mMysql), 'Root- und MySQL-Migration 102 sind identisch');
        $this->assertTrue(str_contains((string) file_get_contents($mPgsql), 'UPDATE "tickets"'), 'PostgreSQL-Migration 102 nutzt ANSI-Quotes');
        $this->assertTrue(str_contains((string) file_get_contents($mSqlsrv), 'UPDATE [tickets]'), 'SQL-Server-Migration 102 nutzt T-SQL-Brackets');

        // 3. Optionaler End-to-End-Lauf gegen SQLite In-Memory, sofern pdo_sqlite installiert ist
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            return;
        }

        $pdo = new class('sqlite::memory:') extends PDO {
            public function __construct(string $dsn)
            {
                parent::__construct($dsn);
                $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $this->sqliteCreateFunction('CONCAT', static fn(mixed ...$parts): string => implode('', array_map(static fn(mixed $p): string => (string) ($p ?? ''), $parts)));
            }

            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                $normalized = preg_replace(
                    '/\bOFFSET\s+(\d+|:[a-zA-Z0-9_]+)\s+ROWS\s+FETCH\s+NEXT\s+(\d+|:[a-zA-Z0-9_]+)\s+ROWS\s+ONLY\b/i',
                    'LIMIT $2 OFFSET $1',
                    $query
                ) ?? $query;
                return parent::prepare($normalized, $options);
            }
        };

        $pdo->exec("
            CREATE TABLE users (id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT, department TEXT, email TEXT);
            CREATE TABLE service_centers (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE service_catalog_items (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE sla_profiles (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE tickets (
                id INTEGER PRIMARY KEY,
                ticket_number TEXT NOT NULL,
                type TEXT NOT NULL,
                catalog_item_id INTEGER NULL,
                service_center_id INTEGER NOT NULL DEFAULT 1,
                requester_id INTEGER NOT NULL,
                assigned_agent_id INTEGER NULL,
                master_ticket_id INTEGER NULL,
                title TEXT NOT NULL,
                description TEXT NOT NULL,
                category TEXT NOT NULL,
                status TEXT NOT NULL,
                impact TEXT NOT NULL,
                urgency TEXT NOT NULL,
                priority TEXT NOT NULL,
                custom_fields TEXT NULL,
                resolution_summary TEXT NULL,
                version INTEGER NOT NULL DEFAULT 1,
                resolved_at TEXT NULL,
                closed_at TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                sla_profile_id INTEGER NULL,
                first_response_due_at TEXT NULL,
                first_responded_at TEXT NULL,
                resolution_due_at TEXT NULL,
                sla_paused_seconds INTEGER NOT NULL DEFAULT 0,
                sla_warning_sent_at TEXT NULL,
                sla_breached_at TEXT NULL,
                is_sla_exempt INTEGER NOT NULL DEFAULT 0,
                external_message_id TEXT NULL,
                external_alarm_id TEXT NULL,
                last_activity_at TEXT NULL,
                last_activity_author_name TEXT NULL,
                last_activity_is_requester INTEGER NOT NULL DEFAULT 0,
                ai_summary TEXT NULL,
                ai_summary_generated_at TEXT NULL,
                auto_close_warning_sent_at TEXT NULL,
                auto_close_exempt INTEGER NOT NULL DEFAULT 0,
                created_by_user_id INTEGER NULL
            );
            CREATE TABLE ticket_comments (
                id INTEGER PRIMARY KEY,
                ticket_id INTEGER NOT NULL,
                author_id INTEGER NULL,
                body TEXT NOT NULL,
                is_internal INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL
            );
            CREATE TABLE ticket_user_reads (
                ticket_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                last_read_at TEXT NOT NULL,
                PRIMARY KEY (ticket_id, user_id)
            );
        ");

        $pdo->exec("
            INSERT INTO users (id, first_name, last_name, department, email) VALUES
                (5, 'Anna', 'Agent', 'IT', 'anna@example.com'),
                (6, 'Ben', 'Bearbeiter', 'IT', 'ben@example.com'),
                (10, 'Max', 'Melder', 'Vertrieb', 'max@example.com');
            INSERT INTO service_centers (id, name) VALUES (1, 'IT Service Desk');

            -- Ticket 1: Frisch angelegtes Ticket nach Fix (v1, 0 Kommentare, last_activity_is_requester = 0)
            INSERT INTO tickets (id, ticket_number, type, service_center_id, requester_id, title, description, category, status, impact, urgency, priority, version, created_at, updated_at, last_activity_at, last_activity_author_name, last_activity_is_requester)
            VALUES (1, 'INC-2026-00001', 'incident', 1, 10, 'Neu nach Fix', 'Beschreibung 1', 'IT', 'new', 'medium', 'medium', 'p3_medium', 1, '2026-10-27 09:00:00', '2026-10-27 09:00:00', '2026-10-27 09:00:00', NULL, 0);

            -- Ticket 2: Legacy-Ticket v1 ohne Kommentare mit Alt-Bug (last_activity_is_requester = 1)
            INSERT INTO tickets (id, ticket_number, type, service_center_id, requester_id, title, description, category, status, impact, urgency, priority, version, created_at, updated_at, last_activity_at, last_activity_author_name, last_activity_is_requester)
            VALUES (2, 'SRQ-2026-00002', 'service_request', 1, 10, 'Legacy v1 ohne Verlauf', 'Beschreibung 2', 'Software', 'new', 'low', 'low', 'p4_low', 1, '2026-10-27 09:05:00', '2026-10-27 09:05:00', '2026-10-27 09:05:00', 'Max Melder', 1);

            -- Ticket 3: Echtes Ticket mit Kundenantwort im Verlauf (1 Kommentar, last_activity_is_requester = 1)
            INSERT INTO tickets (id, ticket_number, type, service_center_id, requester_id, title, description, category, status, impact, urgency, priority, version, created_at, updated_at, last_activity_at, last_activity_author_name, last_activity_is_requester)
            VALUES (3, 'INC-2026-00003', 'incident', 1, 10, 'Echte Kundenantwort', 'Beschreibung 3', 'IT', 'in_progress', 'medium', 'medium', 'p3_medium', 2, '2026-10-27 08:00:00', '2026-10-27 09:10:00', '2026-10-27 09:10:00', 'Max Melder', 1);
            INSERT INTO ticket_comments (id, ticket_id, author_id, body, is_internal, created_at)
            VALUES (1, 3, 10, 'Hier ist der angeforderte Screenshot.', 0, '2026-10-27 09:10:00');

            -- Agent 5 hat alle 3 Tickets bereits geöffnet/gelesen
            INSERT INTO ticket_user_reads (ticket_id, user_id, last_read_at) VALUES
                (1, 5, '2026-10-27 09:15:00'),
                (2, 5, '2026-10-27 09:15:00'),
                (3, 5, '2026-10-27 09:15:00');
        ");

        $repo = new TicketRepository($pdo);
        $all = $repo->findByFilter(new TicketFilterDto(viewerUserId: 5));
        $byId = [];
        foreach ($all as $ticket) {
            $byId[$ticket->id] = $ticket;
        }

        $this->assertCount(3, $byId, 'Alle 3 Test-Tickets werden geladen');
        $this->assertEquals(0, $byId[1]->commentCount, 'Ticket 1 hat 0 Kommentare');
        $this->assertEquals(0, $byId[2]->commentCount, 'Ticket 2 hat 0 Kommentare');
        $this->assertEquals(1, $byId[3]->commentCount, 'Ticket 3 hat 1 Kommentar');
        $this->assertFalse($byId[1]->hasCustomerResponse(), 'Ticket 1 zeigt kein Kundenantwort-Badge');
        $this->assertFalse($byId[2]->hasCustomerResponse(), 'Legacy-Ticket 2 ohne Verlauf zeigt kein Kundenantwort-Badge');
        $this->assertFalse($byId[2]->hasRecordedFollowUpActivity(), 'Legacy-Ticket 2 zeigt Erstellt-Hinweis statt Melder-Antwort');
        $this->assertTrue($byId[3]->hasCustomerResponse(), 'Ticket 3 mit echtem Verlauf zeigt Kundenantwort-Badge');
        $this->assertTrue($byId[3]->hasRecordedFollowUpActivity(), 'Ticket 3 zeigt Akteur der Kundenantwort');

        // needs_attention für Agent 5 (alles gelesen): darf nur Ticket 3 mit echter Kundenantwort liefern
        $needsForAgent5 = $repo->findByFilter(new TicketFilterDto(activityFilter: 'needs_attention', viewerUserId: 5));
        $this->assertCount(1, $needsForAgent5, 'needs_attention liefert für lesenden Agenten nur Ticket 3 mit echter Kundenantwort');
        $this->assertEquals(3, $needsForAgent5[0]->id);

        // needs_attention für Agent 6 (noch nichts gelesen): liefert alle 3 als ungelesen
        $needsForAgent6 = $repo->findByFilter(new TicketFilterDto(activityFilter: 'needs_attention', viewerUserId: 6));
        $this->assertCount(3, $needsForAgent6, 'needs_attention liefert für ungelesene Tickets weiterhin alle 3 Vorgänge');

        // Migration 102 gegen SQLite-Altdaten ausführen
        $sqliteMigrationSql = (string) preg_replace('/^\s*SET\s+NAMES\s+[^;]+;\s*/im', '', $rootSql);
        $pdo->exec($sqliteMigrationSql);

        $row2 = $pdo->query("SELECT last_activity_is_requester, last_activity_author_name FROM tickets WHERE id = 2")->fetch(PDO::FETCH_ASSOC);
        $row3 = $pdo->query("SELECT last_activity_is_requester, last_activity_author_name FROM tickets WHERE id = 3")->fetch(PDO::FETCH_ASSOC);
        $this->assertEquals(0, (int) ($row2['last_activity_is_requester'] ?? -1), 'Migration 102 setzt last_activity_is_requester bei Ticket 2 ohne Verlauf auf 0');
        $this->assertNull($row2['last_activity_author_name'] ?? null, 'Migration 102 leert last_activity_author_name bei Ticket 2 ohne Verlauf');
        $this->assertEquals(1, (int) ($row3['last_activity_is_requester'] ?? -1), 'Migration 102 lässt Ticket 3 mit echtem Verlauf unverändert');
        $this->assertEquals('Max Melder', (string) ($row3['last_activity_author_name'] ?? ''), 'Migration 102 bewahrt Akteur bei Ticket 3 mit echtem Verlauf');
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
