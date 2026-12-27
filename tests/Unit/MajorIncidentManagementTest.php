<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\MajorIncident\AddTimelineEntryDto;
use App\DTOs\MajorIncident\AssignResponderDto;
use App\DTOs\MajorIncident\BroadcastStatusUpdateDto;
use App\DTOs\MajorIncident\CloseMajorIncidentDto;
use App\DTOs\MajorIncident\DeclareMajorIncidentDto;
use App\DTOs\MajorIncident\UpdateMajorIncidentStatusDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveBroadcastDto;
use App\Enums\Impact;
use App\Enums\MajorIncidentEventType;
use App\Enums\MajorIncidentStatus;
use App\Enums\MIMResponderRole;
use App\Enums\Priority;
use App\Enums\SystemModule;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\MajorIncident;
use App\Models\MajorIncidentResponder;
use App\Models\MajorIncidentTimelineEntry;
use App\Models\Ticket;
use App\Repositories\AuditLogRepository;
use App\Repositories\MajorIncidentRepository;
use App\Repositories\MajorIncidentTimelineRepository;
use App\Repositories\TicketRepository;
use App\Services\MajorIncidentService;
use App\Services\ModuleManagementService;
use App\Services\StatusPageService;
use App\Services\WebhookQueueService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockMajorIncidentPdo')) {
    final class MockMajorIncidentPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;

        public function __construct() {}

        public function beginTransaction(): bool
        {
            $this->beginTransactionCalls++;
            $this->inTx = true;
            return true;
        }

        public function commit(): bool
        {
            $this->commitCalls++;
            $this->inTx = false;
            return true;
        }

        public function rollBack(): bool
        {
            $this->rollBackCalls++;
            $this->inTx = false;
            return true;
        }

        public function inTransaction(): bool
        {
            return $this->inTx;
        }

        public function lastInsertId(?string $name = null): string|false
        {
            return '501';
        }
    }
}

final class MajorIncidentManagementTest
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private DateTimeImmutable $now;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
        $this->now = new DateTimeImmutable('2026-10-29 10:00:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $time) {}
            public function now(): DateTimeImmutable { return $this->time; }
        };
    }

    public function runAll(): void
    {
        $this->testSystemModuleEnum();
        $this->testMajorIncidentStatusEnum();
        $this->testMIMResponderRoleEnum();
        $this->testMajorIncidentEventTypeEnum();
        $this->testDtosInstantiation();
        $this->testMajorIncidentModelAndCalculations();
        $this->testMajorIncidentResponderAndTimelineEntryModels();
        $this->testMigrationFilesExistAndHaveContent();
        $this->testDeclareMajorIncidentService();
        $this->testDeclareMajorIncidentThrowsIfAlreadyDeclared();
        $this->testAddTimelineEntryAndPinning();
        $this->testStakeholderBroadcast();
        $this->testStatusTransitions();
        $this->testSwarmRespondersManagement();
        $this->testIsUserResponderInAnyMajorIncident();
        $this->testCloseMajorIncidentAndPir();
        $this->testModuleManagementDualControlIntegration();
        $this->testWarRoomViewRendersCompletely();
        $this->testMajorIncidentControllerIndexRendersAndFiltersCountsSafely();

        echo "[OK] MajorIncidentManagementTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    /**
     * Regressionstest: Die War-Room-View muss mit Bearbeiterliste, Respondern und Timeline
     * vollständig rendern (vorher brach ein Aufruf von User::getFullName() das Rendering ab,
     * wodurch die Seite ohne Layout/CSS ausgeliefert wurde).
     */
    public function testWarRoomViewRendersCompletely(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Core/View.php';

        $now = new DateTimeImmutable('2026-10-29 07:00:00');
        $previousSession = $_SESSION ?? [];
        $_SESSION = ['user_id' => 1, 'role_slug' => 'admin', 'permissions' => []];

        $incident = new MajorIncident(
            1, 1, 1, 'https://teams.example/bridge', 'Alle Standorte betroffen',
            MajorIncidentStatus::ACTIVE, $now, null, null, $now->modify('+30 minutes'),
            null, $now, $now, 'INC#2026-10-29-1', 'ERP-Ausfall'
        );
        $timeline = [new MajorIncidentTimelineEntry(1, 1, 1, MajorIncidentEventType::STATUS_UPDATE, 'Krise ausgerufen', true, $now, 'Commander')];
        $responders = [new MajorIncidentResponder(1, 1, 7, MIMResponderRole::TECH_LEAD, $now, 'Max Muster')];
        $ticket = null;
        $availableStaff = [new \App\Models\User(
            7, 2, \App\Enums\UserRole::AGENT, 'Agent', 'mmuster', 'm@example.org', 'hash',
            'Max', 'Muster', null, null, true, false, null, 0, null, null, $now, $now
        )];
        $eventTypes = MajorIncidentEventType::cases();
        $responderRoles = MIMResponderRole::cases();
        $statuses = MajorIncidentStatus::cases();

        $level = ob_get_level();
        ob_start();
        $error = null;
        try {
            require dirname(__DIR__, 2) . '/views/major_incidents/war_room.php';
        } catch (\Throwable $e) {
            $error = $e;
        }
        $html = (string) ob_get_clean();
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
        $_SESSION = $previousSession;

        $this->assert($error === null, 'War-Room-View rendert ohne Exception: ' . ($error?->getMessage() ?? ''));
        $this->assert(str_contains($html, 'Swarm-Krisenteam'), 'War-Room-View enthält Swarm-Team-Bereich');
        $this->assert(str_contains($html, 'Max Muster (Bearbeiter)'), 'Bearbeiterliste nutzt User::fullName()');
        $this->assert(str_contains($html, 'Krise ausgerufen'), 'Timeline-Eintrag wird gerendert');
        $this->assert(str_contains($html, 'id="war-room-root"') && str_contains($html, 'Zuweisen'), 'War-Room-View wird bis zum Ende gerendert');
        $mimJs = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/js/modules/major_incidents.js');
        $this->assert(str_contains($mimJs, 'fetchTimelineUpdates'), 'War-Room-Polling ist im ES6-Modul major_incidents.js hinterlegt');
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $msg = $message ?: ("Expected " . var_export($expected, true) . ", got " . var_export($actual, true));
            throw new RuntimeException("Assertion failed: {$msg}");
        }
    }

    public function testSystemModuleEnum(): void
    {
        $module = SystemModule::MAJOR_INCIDENTS;
        $this->assertSame('major_incidents', $module->value);
        $this->assertSame('Major Incident Management & Live-War-Room', $module->label());
        $this->assertSame('zap', $module->icon());
        $this->assertSame('module.major_incidents.enabled', $module->settingKey());
        $this->assertSame('MODULE_MAJOR_INCIDENTS_ENABLED', $module->envKey());
        $this->assert(!empty($module->description()), 'SystemModule::MAJOR_INCIDENTS description nicht leer');
    }

    public function testMajorIncidentStatusEnum(): void
    {
        $this->assertSame('active', MajorIncidentStatus::ACTIVE->value);
        $this->assertSame('monitoring', MajorIncidentStatus::MONITORING->value);
        $this->assertSame('mitigated', MajorIncidentStatus::MITIGATED->value);
        $this->assertSame('resolved', MajorIncidentStatus::RESOLVED->value);
        $this->assertSame('closed', MajorIncidentStatus::CLOSED->value);

        $this->assertSame('badge-danger', MajorIncidentStatus::ACTIVE->badgeClass());
        $this->assertSame('badge-warning', MajorIncidentStatus::MONITORING->badgeClass());
        $this->assertSame('badge-info', MajorIncidentStatus::MITIGATED->badgeClass());
        $this->assertSame('badge-success', MajorIncidentStatus::RESOLVED->badgeClass());
        $this->assertSame('badge-secondary', MajorIncidentStatus::CLOSED->badgeClass());

        $this->assert(MajorIncidentStatus::ACTIVE->isActive(), 'ACTIVE is active');
        $this->assert(MajorIncidentStatus::MONITORING->isActive(), 'MONITORING is active');
        $this->assert(!MajorIncidentStatus::MITIGATED->isActive(), 'MITIGATED is not active');
        $this->assert(!MajorIncidentStatus::RESOLVED->isActive(), 'RESOLVED is not active');
        $this->assert(!MajorIncidentStatus::CLOSED->isActive(), 'CLOSED is not active');

        $this->assert(!MajorIncidentStatus::ACTIVE->isTerminal(), 'ACTIVE is not terminal');
        $this->assert(MajorIncidentStatus::CLOSED->isTerminal(), 'CLOSED is terminal');
        $this->assert(!MajorIncidentStatus::ACTIVE->isMitigatedOrResolved(), 'ACTIVE is not mitigated');
        $this->assert(MajorIncidentStatus::MITIGATED->isMitigatedOrResolved(), 'MITIGATED is mitigated');
        $this->assert(MajorIncidentStatus::RESOLVED->isMitigatedOrResolved(), 'RESOLVED is mitigated or resolved');
    }

    public function testMIMResponderRoleEnum(): void
    {
        $commander = MIMResponderRole::COMMANDER;
        $techLead = MIMResponderRole::TECH_LEAD;
        $comms = MIMResponderRole::COMMUNICATIONS;
        $scribe = MIMResponderRole::SCRIBE;

        $this->assertSame('commander', $commander->value);
        $this->assertSame('tech_lead', $techLead->value);
        $this->assertSame('communications', $comms->value);
        $this->assertSame('scribe', $scribe->value);

        $this->assertSame('badge-danger', $commander->badgeClass());
        $this->assertSame('badge-primary', $techLead->badgeClass());
        $this->assertSame('badge-info', $comms->badgeClass());
        $this->assertSame('badge-warning', $scribe->badgeClass());

        $this->assert(str_contains($commander->label(), 'Commander'), 'Commander label');
        $this->assert(str_contains($techLead->label(), 'Technical Lead'), 'Tech lead label');
        $this->assert(!empty($commander->description()), 'Commander description nicht leer');
    }

    public function testMajorIncidentEventTypeEnum(): void
    {
        $types = [
            MajorIncidentEventType::STATUS_UPDATE,
            MajorIncidentEventType::ACTION_TAKEN,
            MajorIncidentEventType::FINDING,
            MajorIncidentEventType::DECISION,
            MajorIncidentEventType::BROADCAST_SENT,
        ];

        foreach ($types as $type) {
            $this->assert(!empty($type->value), 'Event type value');
            $this->assert(!empty($type->label()), 'Event type label');
            $this->assert(!empty($type->icon()), 'Event type icon');
            $this->assert(!empty($type->badgeClass()), 'Event type badgeClass');
        }
    }

    public function testDtosInstantiation(): void
    {
        $declareDto = new DeclareMajorIncidentDto(
            ticketId: 10,
            commanderUserId: 2,
            businessImpact: 'Ausfall des zentralen ERP-Systems',
            bridgeUrl: 'https://teams.microsoft.com/meet/123',
            nextBroadcastMinutes: 30,
            initialMessage: 'Großstörung ausgerufen',
            autoSetP1: true,
            syncStatusPage: true,
            broadcastWebhook: true
        );
        $this->assertSame(10, $declareDto->ticketId);
        $this->assertSame(2, $declareDto->commanderUserId);
        $this->assertSame('https://teams.microsoft.com/meet/123', $declareDto->bridgeUrl);

        $timelineDto = new AddTimelineEntryDto(
            majorIncidentId: 1,
            userId: 5,
            eventType: MajorIncidentEventType::FINDING,
            message: 'DB-Cluster Deadlock identifiziert',
            isPinned: true
        );
        $this->assertSame(1, $timelineDto->majorIncidentId);
        $this->assertSame(MajorIncidentEventType::FINDING, $timelineDto->eventType);
        $this->assert($timelineDto->isPinned, 'Pinned timeline entry');

        $broadcastDto = new BroadcastStatusUpdateDto(
            majorIncidentId: 1,
            userId: 2,
            message: 'Dienst wieder teilweise erreichbar',
            nextBroadcastMinutes: 60,
            statusUpdate: MajorIncidentStatus::MONITORING
        );
        $this->assertSame(MajorIncidentStatus::MONITORING, $broadcastDto->statusUpdate);

        $assignDto = new AssignResponderDto(
            majorIncidentId: 1,
            userId: 8,
            role: MIMResponderRole::TECH_LEAD,
            assignedByUserId: 2
        );
        $this->assertSame(MIMResponderRole::TECH_LEAD, $assignDto->role);

        $statusDto = new UpdateMajorIncidentStatusDto(
            majorIncidentId: 1,
            newStatus: MajorIncidentStatus::RESOLVED,
            userId: 2,
            note: 'Fix ausgerollt'
        );
        $this->assertSame(MajorIncidentStatus::RESOLVED, $statusDto->newStatus);

        $closeDto = new CloseMajorIncidentDto(
            majorIncidentId: 1,
            userId: 2,
            pirSummary: 'Vollständiger Post-Mortem Report',
            closeBasisTicket: true
        );
        $this->assertSame('Vollständiger Post-Mortem Report', $closeDto->pirSummary);
        $this->assert($closeDto->closeBasisTicket, 'closeBasisTicket is true');
    }

    public function testMajorIncidentModelAndCalculations(): void
    {
        $started = new DateTimeImmutable('2026-10-29 08:00:00', new DateTimeZone('UTC'));
        $mitigated = new DateTimeImmutable('2026-10-29 08:45:00', new DateTimeZone('UTC'));
        $resolved = new DateTimeImmutable('2026-10-29 09:30:00', new DateTimeZone('UTC'));
        $nextDue = new DateTimeImmutable('2026-10-29 08:30:00', new DateTimeZone('UTC'));

        $row = [
            'id'                     => '101',
            'ticket_id'              => '45',
            'commander_user_id'      => '3',
            'bridge_url'             => 'https://teams.microsoft.com/meet/123',
            'business_impact'        => 'RZ Stromausfall Rechenzentrum Süd',
            'current_status'         => 'resolved',
            'started_at'             => $started->format('Y-m-d H:i:s'),
            'mitigated_at'           => $mitigated->format('Y-m-d H:i:s'),
            'resolved_at'            => $resolved->format('Y-m-d H:i:s'),
            'next_broadcast_due_at'  => $nextDue->format('Y-m-d H:i:s'),
            'pir_summary'            => 'USV defekt, manuelle Umschaltung auf Notstrom.',
            'created_at'             => $started->format('Y-m-d H:i:s'),
            'updated_at'             => $resolved->format('Y-m-d H:i:s'),
            'ticket_number'          => 'INC#2026-10-29-0010',
            'ticket_title'           => 'Gesamtausfall RZ Süd',
            'ticket_priority'        => 'p1_critical',
            'ticket_status'          => 'resolved',
            'commander_name'         => 'Max Mustermann',
            'commander_email'        => 'max@serviceanker.local',
            'responders_count'       => '4',
            'timeline_count'         => '15',
        ];

        $mi = MajorIncident::fromDatabaseRow($row);
        $this->assertSame(101, $mi->id);
        $this->assertSame(45, $mi->ticketId);
        $this->assertSame(3, $mi->commanderUserId);
        $this->assertSame('https://teams.microsoft.com/meet/123', $mi->bridgeUrl);
        $this->assertSame(MajorIncidentStatus::RESOLVED, $mi->currentStatus);
        $this->assertSame(Priority::P1_CRITICAL, $mi->ticketPriority);
        $this->assertSame('INC#2026-10-29-0010', $mi->ticketNumber);
        $this->assertSame(4, $mi->respondersCount);
        $this->assertSame(15, $mi->timelineCount);

        // MTTR-Berechnung: 08:00 bis 09:30 = 90 Minuten
        $this->assertSame(90, $mi->getMttrMinutes());
        // Mitigation: 08:00 bis 08:45 = 45 Minuten
        $this->assertSame(45, $mi->getMitigationMinutes());
        $this->assertSame(90, $mi->getDurationMinutes());

        $this->assert($mi->isResolved(), 'isResolved');
        $this->assert(!$mi->isActive(), 'not isActive');

        // Broadcast-Fälligkeit
        $overdueCheck = new DateTimeImmutable('2026-10-29 08:35:00', new DateTimeZone('UTC'));
        $this->assert($mi->isBroadcastOverdue($overdueCheck), 'Broadcast overdue at 08:35');
    }

    public function testMajorIncidentResponderAndTimelineEntryModels(): void
    {
        $respRow = [
            'id'                => '1',
            'major_incident_id' => '101',
            'user_id'           => '7',
            'role_in_incident'  => 'tech_lead',
            'joined_at'         => '2026-10-29 08:05:00',
            'user_name'         => 'Erika Musterfrau',
            'user_email'        => 'erika@serviceanker.local',
        ];
        $resp = MajorIncidentResponder::fromDatabaseRow($respRow);
        $this->assertSame(1, $resp->id);
        $this->assertSame(101, $resp->majorIncidentId);
        $this->assertSame(7, $resp->userId);
        $this->assertSame(MIMResponderRole::TECH_LEAD, $resp->roleInIncident);
        $this->assertSame('Erika Musterfrau', $resp->userName);

        $tlRow = [
            'id'                => '5',
            'major_incident_id' => '101',
            'user_id'           => '7',
            'event_type'        => 'decision',
            'message'           => 'Failover auf Ersatz-Switch initiiert.',
            'is_pinned'         => '1',
            'created_at'        => '2026-10-29 08:22:15',
            'user_name'         => 'Erika Musterfrau',
            'user_email'        => 'erika@serviceanker.local',
        ];
        $entry = MajorIncidentTimelineEntry::fromDatabaseRow($tlRow);
        $this->assertSame(5, $entry->id);
        $this->assertSame(MajorIncidentEventType::DECISION, $entry->eventType);
        $this->assert($entry->isPinned, 'isPinned');
        $this->assertSame('Failover auf Ersatz-Switch initiiert.', $entry->message);
    }

    public function testMigrationFilesExistAndHaveContent(): void
    {
        $root = $this->rootDir . '/database/migrations/041_create_major_incident_management.sql';
        $mysql = $this->rootDir . '/database/migrations/mysql/041_create_major_incident_management.sql';
        $pgsql = $this->rootDir . '/database/migrations/pgsql/041_create_major_incident_management.sql';
        $sqlsrv = $this->rootDir . '/database/migrations/sqlsrv/041_create_major_incident_management.sql';

        $this->assert(file_exists($root), 'Migration 041 root existiert');
        $this->assert(file_exists($mysql), 'Migration 041 mysql existiert');
        $this->assert(file_exists($pgsql), 'Migration 041 pgsql existiert');
        $this->assert(file_exists($sqlsrv), 'Migration 041 sqlsrv existiert');

        $content = (string) file_get_contents($root);
        $this->assert(str_contains($content, 'major_incidents'), 'Root migration enthält major_incidents');
        $this->assert(str_contains($content, 'major_incident_responders'), 'Root migration enthält major_incident_responders');
        $this->assert(str_contains($content, 'major_incident_timeline'), 'Root migration enthält major_incident_timeline');
        $this->assert(str_contains($content, 'major_incident.declare'), 'Root migration enthält Berechtigung');
        $this->assert(str_contains($content, 'module.major_incidents.enabled'), 'Root migration enthält Modul-Setting');
    }

    public function testDeclareMajorIncidentService(): void
    {
        $pdo = new MockMajorIncidentPdo();

        $tickets = [
            10 => $this->createDummyTicket(10, TicketStatus::IN_PROGRESS, Impact::HIGH, Urgency::HIGH, Priority::P2_HIGH),
        ];

        $majorIncidents = [];
        $responders = [];
        $timeline = [];
        $audits = [];
        $comments = [];
        $webhooks = [];
        $broadcasts = [];

        $ticketRepo = $this->createMockTicketRepo($pdo, $tickets, $comments);
        $miRepo = $this->createMockMajorIncidentRepo($pdo, $majorIncidents, $responders);
        $tlRepo = $this->createMockTimelineRepo($pdo, $timeline);
        $auditRepo = $this->createMockAuditRepo($pdo, $audits);

        $statusPageService = $this->createMockStatusPageService($pdo, $broadcasts);
        $webhookService = $this->createMockWebhookService($pdo, $webhooks);

        $service = new MajorIncidentService(
            pdo: $pdo,
            majorIncidentRepository: $miRepo,
            timelineRepository: $tlRepo,
            auditLogRepository: $auditRepo,
            ticketRepository: $ticketRepo,
            statusPageService: $statusPageService,
            webhookQueueService: $webhookService,
            clock: $this->clock,
            serviceCenterRepository: $this->createMockServiceCenterRepo($pdo)
        );

        // Validation error on short impact
        $shortFailed = false;
        try {
            $service->declareMajorIncident(
                new DeclareMajorIncidentDto(10, 2, 'abc'),
                actorUserId: 2
            );
        } catch (ValidationException $e) {
            $shortFailed = true;
        }
        $this->assert($shortFailed, 'ValidationException bei kurzem Business Impact (< 5 Zeichen)');

        // Not found error on missing ticket
        $missingFailed = false;
        try {
            $service->declareMajorIncident(
                new DeclareMajorIncidentDto(999, 2, 'Kritische Störung im Rechenzentrum'),
                actorUserId: 2
            );
        } catch (NotFoundException $e) {
            $missingFailed = true;
        }
        $this->assert($missingFailed, 'NotFoundException bei nicht existierendem Basis-Ticket');

        // Successful declaration
        $mi = $service->declareMajorIncident(
            new DeclareMajorIncidentDto(
                ticketId: 10,
                commanderUserId: 2,
                businessImpact: 'ERP-Ausfall betrifft alle Buchungen deutschlandweit',
                bridgeUrl: 'https://teams.microsoft.com/meet/erp-crisis',
                nextBroadcastMinutes: 30,
                initialMessage: 'Krise ausgerufen durch Teamlead.',
                autoSetP1: true,
                syncStatusPage: true,
                broadcastWebhook: true
            ),
            actorUserId: 2,
            ip: '127.0.0.1',
            ua: 'PHPUnit'
        );

        $this->assertSame(1, $mi->id);
        $this->assertSame(10, $mi->ticketId);
        $this->assertSame(2, $mi->commanderUserId);
        $this->assertSame(MajorIncidentStatus::ACTIVE, $mi->currentStatus);
        $this->assertSame('https://teams.microsoft.com/meet/erp-crisis', $mi->bridgeUrl);

        // Basis-Ticket auf P1 hochgestuft
        $this->assertSame(Priority::P1_CRITICAL, $tickets[10]->priority);
        $this->assertSame(Impact::CRITICAL, $tickets[10]->impact);
        $this->assertSame(Urgency::CRITICAL, $tickets[10]->urgency);

        // Commander als Responder angelegt
        $this->assert(isset($responders[1][2]), 'Commander als Responder in major_incident_responders');
        $this->assertSame(MIMResponderRole::COMMANDER, $responders[1][2]->roleInIncident);

        // Initialer Timeline-Eintrag gepinnt
        $this->assert(!empty($timeline[1]), 'Initialer Timeline-Eintrag existiert');
        $this->assert($timeline[1][0]->isPinned, 'Initialer Timeline-Eintrag ist gepinnt');

        // Kommentar im Ticket hinterlegt
        $this->assert(!empty($comments[10]), 'Ticket-Kommentar für War-Room Eröffnung angelegt');

        // Audit-Log geschrieben
        $this->assert(!empty($audits), 'Audit-Log für Deklaration geschrieben');
        $this->assertSame('major_incident_declared', $audits[0]->action);

        // Status-Page Broadcast geschaltet
        $this->assert(count($broadcasts) === 1, 'Status-Page Broadcast geschaltet');

        // Webhook enqueued
        $this->assert(count($webhooks) === 1, 'Krisen-Webhook enqueued');
        $this->assertSame('major_incident.declared', $webhooks[0]['event']);
    }

    public function testDeclareMajorIncidentThrowsIfAlreadyDeclared(): void
    {
        $pdo = new MockMajorIncidentPdo();
        $tickets = [
            10 => $this->createDummyTicket(10, TicketStatus::IN_PROGRESS, Impact::HIGH, Urgency::HIGH, Priority::P1_CRITICAL),
        ];

        $majorIncidents = [
            1 => new MajorIncident(
                id: 1,
                ticketId: 10,
                commanderUserId: 2,
                bridgeUrl: null,
                businessImpact: 'ERP offline',
                currentStatus: MajorIncidentStatus::ACTIVE,
                startedAt: $this->now,
                mitigatedAt: null,
                resolvedAt: null,
                nextBroadcastDueAt: null,
                pirSummary: null,
                createdAt: $this->now,
                updatedAt: $this->now
            ),
        ];

        $service = new MajorIncidentService(
            pdo: $pdo,
            majorIncidentRepository: $this->createMockMajorIncidentRepo($pdo, $majorIncidents),
            timelineRepository: $this->createMockTimelineRepo($pdo),
            auditLogRepository: $this->createMockAuditRepo($pdo),
            ticketRepository: $this->createMockTicketRepo($pdo, $tickets),
            clock: $this->clock
        );

        $failed = false;
        try {
            $service->declareMajorIncident(
                new DeclareMajorIncidentDto(10, 2, 'Nochmal ausrufen'),
                actorUserId: 2
            );
        } catch (ValidationException $e) {
            $failed = true;
        }
        $this->assert($failed, 'Doppeltes Ausrufen desselben Tickets wird abgewiesen');
    }

    public function testAddTimelineEntryAndPinning(): void
    {
        $pdo = new MockMajorIncidentPdo();
        $majorIncidents = [
            1 => new MajorIncident(
                id: 1,
                ticketId: 10,
                commanderUserId: 2,
                bridgeUrl: null,
                businessImpact: 'Kritischer Vorfall',
                currentStatus: MajorIncidentStatus::ACTIVE,
                startedAt: $this->now,
                mitigatedAt: null,
                resolvedAt: null,
                nextBroadcastDueAt: null,
                pirSummary: null,
                createdAt: $this->now,
                updatedAt: $this->now
            ),
        ];
        $timeline = [];
        $audits = [];

        $service = new MajorIncidentService(
            pdo: $pdo,
            majorIncidentRepository: $this->createMockMajorIncidentRepo($pdo, $majorIncidents),
            timelineRepository: $this->createMockTimelineRepo($pdo, $timeline),
            auditLogRepository: $this->createMockAuditRepo($pdo, $audits),
            clock: $this->clock
        );

        $entry = $service->addTimelineEntry(new AddTimelineEntryDto(
            majorIncidentId: 1,
            userId: 5,
            eventType: MajorIncidentEventType::ACTION_TAKEN,
            message: 'Ersatznetzteil eingebaut.',
            isPinned: false
        ));

        $this->assertSame(1, $entry->id);
        $this->assertSame(MajorIncidentEventType::ACTION_TAKEN, $entry->eventType);
        $this->assertSame('Ersatznetzteil eingebaut.', $entry->message);
        $this->assert(!$entry->isPinned, 'Entry is not pinned');

        // Pinning toggeln
        $service->togglePinEntry(1, 1, true, actorUserId: 2);
        $this->assert($timeline[1][0]->isPinned, 'Entry wurde auf gepinnt gesetzt');

        $service->togglePinEntry(1, 1, false, actorUserId: 2);
        $this->assert(!$timeline[1][0]->isPinned, 'Entry wurde entpinnt');
    }

    public function testStakeholderBroadcast(): void
    {
        $pdo = new MockMajorIncidentPdo();
        $majorIncidents = [
            1 => new MajorIncident(
                id: 1,
                ticketId: 10,
                commanderUserId: 2,
                bridgeUrl: null,
                businessImpact: 'Kritischer Vorfall',
                currentStatus: MajorIncidentStatus::ACTIVE,
                startedAt: $this->now,
                mitigatedAt: null,
                resolvedAt: null,
                nextBroadcastDueAt: null,
                pirSummary: null,
                createdAt: $this->now,
                updatedAt: $this->now,
                ticketTitle: 'ERP Problem'
            ),
        ];
        $timeline = [];
        $audits = [];
        $broadcasts = [];
        $webhooks = [];
        $comments = [];
        $tickets = [];

        $service = new MajorIncidentService(
            pdo: $pdo,
            majorIncidentRepository: $this->createMockMajorIncidentRepo($pdo, $majorIncidents),
            timelineRepository: $this->createMockTimelineRepo($pdo, $timeline),
            auditLogRepository: $this->createMockAuditRepo($pdo, $audits),
            ticketRepository: $this->createMockTicketRepo($pdo, $tickets, $comments),
            statusPageService: $this->createMockStatusPageService($pdo, $broadcasts),
            webhookQueueService: $this->createMockWebhookService($pdo, $webhooks),
            clock: $this->clock,
            serviceCenterRepository: $this->createMockServiceCenterRepo($pdo)
        );

        $entry = $service->broadcastStatus(new BroadcastStatusUpdateDto(
            majorIncidentId: 1,
            userId: 2,
            message: 'Ersatzhardware läuft, Datenabgleich bei 80%.',
            nextBroadcastMinutes: 45,
            statusUpdate: MajorIncidentStatus::MONITORING,
            syncStatusPage: true,
            broadcastWebhook: true
        ));

        $this->assertSame(MajorIncidentEventType::BROADCAST_SENT, $entry->eventType);
        $this->assert($entry->isPinned, 'Broadcast entry is pinned');
        $this->assertSame(MajorIncidentStatus::MONITORING, $majorIncidents[1]->currentStatus);
        $this->assert(count($broadcasts) === 1, 'Broadcast an Statusseite gesendet');
        $this->assert(count($webhooks) === 1, 'Webhook Alarm ausgelöst');
    }

    public function testStatusTransitions(): void
    {
        $pdo = new MockMajorIncidentPdo();
        $majorIncidents = [
            1 => new MajorIncident(
                id: 1,
                ticketId: 10,
                commanderUserId: 2,
                bridgeUrl: null,
                businessImpact: 'Kritischer Vorfall',
                currentStatus: MajorIncidentStatus::ACTIVE,
                startedAt: $this->now,
                mitigatedAt: null,
                resolvedAt: null,
                nextBroadcastDueAt: null,
                pirSummary: null,
                createdAt: $this->now,
                updatedAt: $this->now
            ),
        ];

        $service = new MajorIncidentService(
            pdo: $pdo,
            majorIncidentRepository: $this->createMockMajorIncidentRepo($pdo, $majorIncidents),
            timelineRepository: $this->createMockTimelineRepo($pdo),
            auditLogRepository: $this->createMockAuditRepo($pdo),
            clock: $this->clock
        );

        // Zu MITIGATED
        $service->updateStatus(new UpdateMajorIncidentStatusDto(
            majorIncidentId: 1,
            newStatus: MajorIncidentStatus::MITIGATED,
            userId: 2,
            note: 'Workaround DNS Redirect aktiv'
        ));
        $this->assertSame(MajorIncidentStatus::MITIGATED, $majorIncidents[1]->currentStatus);
        $this->assert($majorIncidents[1]->mitigatedAt !== null, 'mitigatedAt gesetzt');

        // Zu RESOLVED
        $service->updateStatus(new UpdateMajorIncidentStatusDto(
            majorIncidentId: 1,
            newStatus: MajorIncidentStatus::RESOLVED,
            userId: 2,
            note: 'Ursache behoben'
        ));
        $this->assertSame(MajorIncidentStatus::RESOLVED, $majorIncidents[1]->currentStatus);
        $this->assert($majorIncidents[1]->resolvedAt !== null, 'resolvedAt gesetzt');
    }

    public function testSwarmRespondersManagement(): void
    {
        $pdo = new MockMajorIncidentPdo();
        $majorIncidents = [
            1 => new MajorIncident(
                id: 1,
                ticketId: 10,
                commanderUserId: 2,
                bridgeUrl: null,
                businessImpact: 'Kritischer Vorfall',
                currentStatus: MajorIncidentStatus::ACTIVE,
                startedAt: $this->now,
                mitigatedAt: null,
                resolvedAt: null,
                nextBroadcastDueAt: null,
                pirSummary: null,
                createdAt: $this->now,
                updatedAt: $this->now
            ),
        ];
        $responders = [
            1 => [
                2 => new MajorIncidentResponder(1, 1, 2, MIMResponderRole::COMMANDER, $this->now, 'Commander User'),
            ],
        ];

        $service = new MajorIncidentService(
            pdo: $pdo,
            majorIncidentRepository: $this->createMockMajorIncidentRepo($pdo, $majorIncidents, $responders),
            timelineRepository: $this->createMockTimelineRepo($pdo),
            auditLogRepository: $this->createMockAuditRepo($pdo),
            clock: $this->clock
        );

        // Tech Lead hinzufügen
        $resp = $service->addResponder(new AssignResponderDto(1, 15, MIMResponderRole::TECH_LEAD, 2));
        $this->assertSame(15, $resp->userId);
        $this->assertSame(MIMResponderRole::TECH_LEAD, $resp->roleInIncident);
        $this->assert(isset($responders[1][15]), 'User 15 ist im Team');

        // Commander entfernen versuchen -> blockiert
        $removeCommanderFailed = false;
        try {
            $service->removeResponder(1, 2, actorUserId: 2);
        } catch (ValidationException) {
            $removeCommanderFailed = true;
        }
        $this->assert($removeCommanderFailed, 'Entfernen des Incident Commanders wird verhindert');

        // Tech Lead entfernen
        $service->removeResponder(1, 15, actorUserId: 2);
        $this->assert(!isset($responders[1][15]), 'User 15 aus Team entfernt');
    }

    public function testIsUserResponderInAnyMajorIncident(): void
    {
        $mockPdo = new class extends PDO {
            public ?string $lastSql = null;
            public array $lastParams = [];
            public function __construct() {}
            public function prepare(string $query, array $options = []): \PDOStatement {
                $this->lastSql = $query;
                $pdo = $this;
                return new class($pdo) extends \PDOStatement {
                    public function __construct(private $parentPdo) {}
                    public function execute(?array $params = null): bool {
                        $this->parentPdo->lastParams = $params ?? [];
                        return true;
                    }
                    public function fetchColumn(int $column = 0): mixed {
                        return 1;
                    }
                };
            }
        };

        $repo = new MajorIncidentRepository($mockPdo);
        $this->assert(!$repo->isUserResponderInAnyMajorIncident(0), 'User 0 ist kein Responder');

        $result = $repo->isUserResponderInAnyMajorIncident(42);
        $this->assert($result, 'User 42 ist Responder');
        $this->assert(str_contains($mockPdo->lastSql, "mi.`current_status` != 'closed'"), 'Query verwendet korrekt mi.current_status statt mi.status');
        $this->assertSame(42, $mockPdo->lastParams[':user_id']);
    }

    public function testCloseMajorIncidentAndPir(): void
    {
        $pdo = new MockMajorIncidentPdo();
        $tickets = [
            10 => $this->createDummyTicket(10, TicketStatus::IN_PROGRESS, Impact::HIGH, Urgency::HIGH, Priority::P1_CRITICAL),
        ];

        $majorIncidents = [
            1 => new MajorIncident(
                id: 1,
                ticketId: 10,
                commanderUserId: 2,
                bridgeUrl: null,
                businessImpact: 'Kritischer Vorfall',
                currentStatus: MajorIncidentStatus::RESOLVED,
                startedAt: $this->now,
                mitigatedAt: $this->now,
                resolvedAt: $this->now,
                nextBroadcastDueAt: null,
                pirSummary: null,
                createdAt: $this->now,
                updatedAt: $this->now,
                ticketTitle: 'ERP-Server nicht erreichbar'
            ),
        ];

        $service = new MajorIncidentService(
            pdo: $pdo,
            majorIncidentRepository: $this->createMockMajorIncidentRepo($pdo, $majorIncidents),
            timelineRepository: $this->createMockTimelineRepo($pdo),
            auditLogRepository: $this->createMockAuditRepo($pdo),
            ticketRepository: $this->createMockTicketRepo($pdo, $tickets),
            clock: $this->clock
        );

        // Validation error on short PIR
        $shortPirFailed = false;
        try {
            $service->closeMajorIncident(new CloseMajorIncidentDto(1, 2, 'Zu kurz'));
        } catch (ValidationException) {
            $shortPirFailed = true;
        }
        $this->assert($shortPirFailed, 'Kurzer PIR-Text (< 10 Zeichen) wird abgewiesen');

        // Successful close
        $closed = $service->closeMajorIncident(new CloseMajorIncidentDto(
            majorIncidentId: 1,
            userId: 2,
            pirSummary: 'Defekter Switchport getauscht. Firmware-Patch für Core-Switch beauftragt.',
            closeBasisTicket: true
        ));

        $this->assertSame(MajorIncidentStatus::CLOSED, $closed->currentStatus);
        $this->assert(!empty($closed->pirSummary), 'PIR summary hinterlegt');
        $this->assertSame(TicketStatus::RESOLVED, $tickets[10]->status);

        // PIR Report erzeugen
        $report = $service->generatePirReport(1);
        $this->assert($report['majorIncident'] instanceof MajorIncident, 'Report enthält majorIncident');
        $this->assert(isset($report['durationMinutes']), 'Report enthält durationMinutes');
        $this->assert(isset($report['timeline']), 'Report enthält timeline');
    }

    /**
     * Regressionstest: GET /major-incidents darf nach der Deklaration eines Major Incidents
     * keinen HTTP 500 (Call to undefined method MajorIncidentStatus::isActive()) auslösen,
     * muss den Gesamt-Tab-Zähler ('total') korrekt ausweisen und vertrauliche Center aus Zählern/MTTR ausschließen.
     */
    public function testMajorIncidentControllerIndexRendersAndFiltersCountsSafely(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Core/View.php';

        $pdo = new MockMajorIncidentPdo();
        $tPublicActive = $this->createDummyTicket(10, TicketStatus::IN_PROGRESS, Impact::CRITICAL, Urgency::CRITICAL, Priority::P1_CRITICAL);
        $tPublicResolved = new Ticket(
            id: 11,
            ticketNumber: 'INC#2026-10-29-0002',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 100,
            requesterName: 'Klaus Kunde',
            requesterDepartment: 'IT',
            assignedAgentId: 2,
            assignedAgentName: 'Admin User',
            masterTicketId: null,
            title: 'Netzwerk-Core gestört',
            description: 'Paketverluste im Backbone',
            category: 'Netzwerk',
            status: TicketStatus::RESOLVED,
            impact: Impact::CRITICAL,
            urgency: Urgency::CRITICAL,
            priority: Priority::P1_CRITICAL,
            customFields: null,
            resolutionSummary: 'Redundanzpfad aktiviert',
            version: 1,
            resolvedAt: $this->now,
            closedAt: null,
            createdAt: $this->now->modify('-60 minutes'),
            updatedAt: $this->now,
            serviceCenterId: 1,
            serviceCenterName: 'IT Operations'
        );
        $tConfidential = new Ticket(
            id: 12,
            ticketNumber: 'INC#2026-10-29-0003',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 101,
            requesterName: 'HR Leitung',
            requesterDepartment: 'HR',
            assignedAgentId: 3,
            assignedAgentName: 'HR Agent',
            masterTicketId: null,
            title: 'Vertraulicher HR-Ausfall',
            description: 'Lohnabrechnung gestört',
            category: 'HR',
            status: TicketStatus::IN_PROGRESS,
            impact: Impact::CRITICAL,
            urgency: Urgency::CRITICAL,
            priority: Priority::P1_CRITICAL,
            customFields: null,
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: $this->now->modify('-30 minutes'),
            updatedAt: $this->now,
            serviceCenterId: 2,
            serviceCenterName: 'HR Vertraulich'
        );

        $tickets = [
            10 => $tPublicActive,
            11 => $tPublicResolved,
            12 => $tConfidential,
        ];
        $incidents = [
            1 => new MajorIncident(
                id: 1,
                ticketId: 10,
                commanderUserId: 2,
                bridgeUrl: 'https://teams.example/erp',
                businessImpact: 'ERP-Ausfall betrifft alle Standorte',
                currentStatus: MajorIncidentStatus::ACTIVE,
                startedAt: $this->now->modify('-20 minutes'),
                mitigatedAt: null,
                resolvedAt: null,
                nextBroadcastDueAt: $this->now->modify('+10 minutes'),
                pirSummary: null,
                createdAt: $this->now->modify('-20 minutes'),
                updatedAt: $this->now,
                ticketNumber: 'INC#2026-10-29-0001',
                ticketTitle: 'ERP-Server nicht erreichbar',
                commanderName: 'Admin User'
            ),
            2 => new MajorIncident(
                id: 2,
                ticketId: 11,
                commanderUserId: 2,
                bridgeUrl: null,
                businessImpact: 'Backbone-Ausfall behoben',
                currentStatus: MajorIncidentStatus::RESOLVED,
                startedAt: $this->now->modify('-60 minutes'),
                mitigatedAt: $this->now->modify('-30 minutes'),
                resolvedAt: $this->now,
                nextBroadcastDueAt: null,
                pirSummary: null,
                createdAt: $this->now->modify('-60 minutes'),
                updatedAt: $this->now,
                ticketNumber: 'INC#2026-10-29-0002',
                ticketTitle: 'Netzwerk-Core gestört',
                commanderName: 'Admin User'
            ),
            3 => new MajorIncident(
                id: 3,
                ticketId: 12,
                commanderUserId: 3,
                bridgeUrl: null,
                businessImpact: 'Vertraulicher Gehaltslauf gestört',
                currentStatus: MajorIncidentStatus::MONITORING,
                startedAt: $this->now->modify('-30 minutes'),
                mitigatedAt: null,
                resolvedAt: null,
                nextBroadcastDueAt: $this->now->modify('+15 minutes'),
                pirSummary: null,
                createdAt: $this->now->modify('-30 minutes'),
                updatedAt: $this->now,
                ticketNumber: 'INC#2026-10-29-0003',
                ticketTitle: 'Vertraulicher HR-Ausfall',
                commanderName: 'HR Agent'
            ),
        ];
        $responders = [];

        $miRepo = $this->createMockMajorIncidentRepo($pdo, $incidents, $responders);
        $ticketRepo = $this->createMockTicketRepo($pdo, $tickets);
        $now = $this->now;
        $scRepo = new class($pdo, $now) extends \App\Repositories\ServiceCenterRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) {
                parent::__construct($pdo);
            }

            public function findById(int $id): ?\App\Models\ServiceCenter {
                return new \App\Models\ServiceCenter(
                    id: $id,
                    slug: $id === 2 ? 'hr-conf' : 'it-ops',
                    codePrefix: $id === 2 ? 'HR' : 'IT',
                    name: $id === 2 ? 'HR Vertraulich' : 'IT Operations',
                    description: null,
                    isConfidential: $id === 2,
                    isActive: true,
                    createdAt: $this->now,
                    updatedAt: $this->now,
                );
            }

            public function isUserAssignedToCenter(int $serviceCenterId, int $userId): bool {
                return $serviceCenterId === 1 || $userId === 3;
            }
        };

        $service = new MajorIncidentService(
            pdo: $pdo,
            majorIncidentRepository: $miRepo,
            timelineRepository: $this->createMockTimelineRepo($pdo),
            auditLogRepository: $this->createMockAuditRepo($pdo),
            ticketRepository: $ticketRepo,
            clock: $this->clock,
            serviceCenterRepository: $scRepo
        );
        $controller = new \App\Controllers\MajorIncidentController(
            majorIncidentService:    $service,
            majorIncidentRepository: $miRepo,
            ticketRepository:        $ticketRepo,
            serviceCenterRepository: $scRepo,
        );

        $previousSession = $_SESSION ?? [];
        $previousServer = $_SERVER;
        $previousGet = $_GET;
        $capturedHtml = '';
        $capturedStatus = 0;
        $warnings = [];
        $prevHandler = set_error_handler(static function (int $severity, string $message, string $file, int $line) use (&$warnings): bool {
            if ((error_reporting() & $severity) === 0) {
                return false;
            }
            $warnings[] = "{$message} ({$file}:{$line})";
            return true;
        });

        try {
            \App\Core\Response::$htmlHandler = static function (string $html, int $status) use (&$capturedHtml, &$capturedStatus): never {
                $capturedHtml = $html;
                $capturedStatus = $status;
                throw new RuntimeException('__HTML_CAPTURED__');
            };

            // 1. System-Admin sieht alle 3 Major Incidents inkl. vertraulichem Center
            $_SESSION = [
                'user_id'     => 1,
                'role'        => 'admin',
                'role_slug'   => 'admin',
                'base_role'   => 'admin',
                'permissions' => ['major_incident.view'],
                'csrf_token'  => 'test-csrf',
            ];
            $_GET = [];
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI'] = '/major-incidents';

            try {
                $controller->index(new \App\Core\Request());
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== '__HTML_CAPTURED__') {
                    throw $e;
                }
            }

            $this->assertSame(200, $capturedStatus, 'GET /major-incidents liefert HTTP 200 für Admin bei aktiven Major Incidents');
            $this->assertSame([], $warnings, 'GET /major-incidents erzeugt für Admin keine PHP-Warnungen: ' . implode('; ', $warnings));
            $this->assert(str_contains($capturedHtml, 'ERP-Server nicht erreichbar'), 'Admin sieht aktiven Major Incident in der Liste');
            $this->assert(str_contains($capturedHtml, 'Vertraulicher HR-Ausfall'), 'Admin sieht vertraulichen Major Incident in der Liste');
            $this->assert(str_contains($capturedHtml, 'Alle (3)'), 'Filter-Tab Alle zeigt korrekten total-Zähler (3) für Admin');
            $this->assert(str_contains($capturedHtml, 'Aktive Krisen &amp; Monitoring (2)'), 'Filter-Tab Aktive Krisen & Monitoring zeigt 2 für Admin');
            $this->assert(str_contains($capturedHtml, '60 <span'), 'KPI-Karte MTTR zeigt berechnete Ø Wiederherstellungszeit (60 Min.)');

            // 2. Normaler Agent ohne Zugang zu SC 2 (vertraulich) sieht nur die 2 öffentlichen Incidents
            $_SESSION = [
                'user_id'     => 2,
                'role'        => 'agent',
                'role_slug'   => 'agent',
                'base_role'   => 'agent',
                'permissions' => ['major_incident.view'],
                'csrf_token'  => 'test-csrf',
            ];
            $capturedHtml = '';
            $capturedStatus = 0;

            try {
                $controller->index(new \App\Core\Request());
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== '__HTML_CAPTURED__') {
                    throw $e;
                }
            }

            $this->assertSame(200, $capturedStatus, 'GET /major-incidents liefert HTTP 200 für Agent mit eingeschränktem SC-Zugriff');
            $this->assertSame([], $warnings, 'GET /major-incidents erzeugt für Agent keine PHP-Warnungen: ' . implode('; ', $warnings));
            $this->assert(str_contains($capturedHtml, 'ERP-Server nicht erreichbar'), 'Agent sieht öffentlichen Major Incident');
            $this->assert(!str_contains($capturedHtml, 'Vertraulicher HR-Ausfall'), 'Agent sieht vertraulichen Major Incident nicht');
            $this->assert(str_contains($capturedHtml, 'Alle (2)'), 'Filter-Tab Alle zählt für Agent nur sichtbare Major Incidents (2, kein Leak)');
        } finally {
            \App\Core\Response::$htmlHandler = null;
            if ($prevHandler !== null) {
                set_error_handler($prevHandler);
            } else {
                restore_error_handler();
            }
            $_SESSION = $previousSession;
            $_SERVER = $previousServer;
            $_GET = $previousGet;
        }
    }

    public function testModuleManagementDualControlIntegration(): void
    {
        $pdo = new MockMajorIncidentPdo();
        $service = new ModuleManagementService($pdo);
        $this->assert($service->isEnabled(SystemModule::MAJOR_INCIDENTS), 'Major Incidents Modul ist standardmäßig aktiviert');
    }

    // Helper Factory Methods for Mocks

    private function createDummyTicket(
        int $id = 10,
        TicketStatus $status = TicketStatus::IN_PROGRESS,
        Impact $impact = Impact::HIGH,
        Urgency $urgency = Urgency::HIGH,
        Priority $priority = Priority::P2_HIGH
    ): Ticket {
        return new Ticket(
            id: $id,
            ticketNumber: 'INC#2026-10-29-0001',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 100,
            requesterName: 'Klaus Kunde',
            requesterDepartment: 'IT',
            assignedAgentId: 2,
            assignedAgentName: 'Admin User',
            masterTicketId: null,
            title: 'ERP-Server nicht erreichbar',
            description: 'Verbindung schlägt fehl',
            category: 'Systeme',
            status: $status,
            impact: $impact,
            urgency: $urgency,
            priority: $priority,
            customFields: null,
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: $this->now,
            updatedAt: $this->now,
            slaProfileId: null,
            slaProfileName: null,
            firstResponseDueAt: null,
            firstRespondedAt: null,
            resolutionDueAt: null,
            slaPausedSeconds: 0,
            slaWarningSentAt: null,
            slaBreachedAt: null,
            isSlaExempt: false,
            externalMessageId: null,
            serviceCenterId: 1,
            serviceCenterName: 'IT Operations'
        );
    }

    private function createMockTicketRepo(PDO $pdo, array &$ticketsRef = [], array &$commentsRef = []): TicketRepository
    {
        return new class($pdo, $ticketsRef, $commentsRef) extends TicketRepository {
            public function __construct(PDO $pdo, private array &$tickets, private array &$comments) {
                parent::__construct($pdo);
            }

            public function findById(int $id): ?Ticket {
                return $this->tickets[$id] ?? null;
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
                bool $isSlaExempt = false
            ): bool {
                if (isset($this->tickets[$ticketId])) {
                    $t = $this->tickets[$ticketId];
                    $this->tickets[$ticketId] = new Ticket(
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
                        impact: $impact,
                        urgency: $urgency,
                        priority: $priority,
                        customFields: $t->customFields,
                        resolutionSummary: $t->resolutionSummary,
                        version: $t->version + 1,
                        resolvedAt: $t->resolvedAt,
                        closedAt: $t->closedAt,
                        createdAt: $t->createdAt,
                        updatedAt: $nowUtc,
                        serviceCenterId: $t->serviceCenterId,
                        serviceCenterName: $t->serviceCenterName
                    );
                    return true;
                }
                return false;
            }

            public function insertComment(int $ticketId, int $userId, string $comment, bool $isInternal, DateTimeImmutable $now): int {
                $this->comments[$ticketId][] = ['user_id' => $userId, 'comment' => $comment, 'is_internal' => $isInternal];
                return count($this->comments[$ticketId]);
            }

            public function updateStatusWithOptimisticLock(
                int $ticketId,
                TicketStatus $newStatus,
                ?string $resolutionSummary,
                ?DateTimeImmutable $resolvedAtUtc,
                ?DateTimeImmutable $closedAtUtc,
                int $expectedVersion,
                DateTimeImmutable $nowUtc
            ): bool {
                if (isset($this->tickets[$ticketId])) {
                    $t = $this->tickets[$ticketId];
                    $this->tickets[$ticketId] = new Ticket(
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
                        status: $newStatus,
                        impact: $t->impact,
                        urgency: $t->urgency,
                        priority: $t->priority,
                        customFields: $t->customFields,
                        resolutionSummary: $resolutionSummary ?? $t->resolutionSummary,
                        version: $t->version + 1,
                        resolvedAt: $resolvedAtUtc ?? $t->resolvedAt,
                        closedAt: $closedAtUtc ?? $t->closedAt,
                        createdAt: $t->createdAt,
                        updatedAt: $nowUtc,
                        serviceCenterId: $t->serviceCenterId,
                        serviceCenterName: $t->serviceCenterName
                    );
                    return true;
                }
                return false;
            }
        };
    }

    private function createMockMajorIncidentRepo(PDO $pdo, array &$incidentsRef = [], array &$respondersRef = []): MajorIncidentRepository
    {
        return new class($pdo, $incidentsRef, $respondersRef) extends MajorIncidentRepository {
            public function __construct(PDO $pdo, private array &$incidents, private array &$responders) {
                parent::__construct($pdo);
            }

            public function findById(int $id): ?MajorIncident {
                return $this->incidents[$id] ?? null;
            }

            public function findAll(?string $statusFilter = null, int $limit = 25, int $offset = 0): array {
                $filtered = array_values(array_filter(
                    $this->incidents,
                    static function (MajorIncident $mi) use ($statusFilter): bool {
                        if ($statusFilter === null || $statusFilter === '' || $statusFilter === 'all') {
                            return true;
                        }
                        if ($statusFilter === 'active_only') {
                            return $mi->currentStatus->isActive();
                        }
                        return $mi->currentStatus->value === $statusFilter;
                    }
                ));
                return array_slice($filtered, $offset, $limit);
            }

            public function isUserResponderInAnyMajorIncident(int $userId): bool {
                foreach ($this->responders as $incidentResponders) {
                    if (isset($incidentResponders[$userId])) {
                        return true;
                    }
                }
                return false;
            }

            public function findByTicketId(int $ticketId): ?MajorIncident {
                foreach ($this->incidents as $mi) {
                    if ($mi->ticketId === $ticketId) {
                        return $mi;
                    }
                }
                return null;
            }

            public function insert(
                int $ticketId,
                int $commanderUserId,
                string $businessImpact,
                ?string $bridgeUrl,
                ?DateTimeImmutable $nextBroadcastDueAt,
                DateTimeImmutable $now
            ): int {
                $id = count($this->incidents) + 1;
                $this->incidents[$id] = new MajorIncident(
                    id: $id,
                    ticketId: $ticketId,
                    commanderUserId: $commanderUserId,
                    bridgeUrl: $bridgeUrl,
                    businessImpact: $businessImpact,
                    currentStatus: MajorIncidentStatus::ACTIVE,
                    startedAt: $now,
                    mitigatedAt: null,
                    resolvedAt: null,
                    nextBroadcastDueAt: $nextBroadcastDueAt,
                    pirSummary: null,
                    createdAt: $now,
                    updatedAt: $now,
                    ticketNumber: 'INC#2026-10-29-0001',
                    ticketTitle: 'ERP-Server nicht erreichbar'
                );
                return $id;
            }

            public function updateStatus(
                int $id,
                MajorIncidentStatus $status,
                ?DateTimeImmutable $mitigatedAt,
                ?DateTimeImmutable $resolvedAt,
                ?DateTimeImmutable $nextBroadcastDue,
                DateTimeImmutable $now
            ): bool {
                if (isset($this->incidents[$id])) {
                    $cur = $this->incidents[$id];
                    $this->incidents[$id] = new MajorIncident(
                        id: $cur->id,
                        ticketId: $cur->ticketId,
                        commanderUserId: $cur->commanderUserId,
                        bridgeUrl: $cur->bridgeUrl,
                        businessImpact: $cur->businessImpact,
                        currentStatus: $status,
                        startedAt: $cur->startedAt,
                        mitigatedAt: $mitigatedAt ?? $cur->mitigatedAt,
                        resolvedAt: $resolvedAt ?? $cur->resolvedAt,
                        nextBroadcastDueAt: $nextBroadcastDue ?? $cur->nextBroadcastDueAt,
                        pirSummary: $cur->pirSummary,
                        createdAt: $cur->createdAt,
                        updatedAt: $now,
                        ticketNumber: $cur->ticketNumber,
                        ticketTitle: $cur->ticketTitle
                    );
                    return true;
                }
                return false;
            }

            public function updateNextBroadcastDue(int $id, ?DateTimeImmutable $nextDue, DateTimeImmutable $now): bool {
                if (isset($this->incidents[$id])) {
                    $cur = $this->incidents[$id];
                    $this->incidents[$id] = new MajorIncident(
                        id: $cur->id,
                        ticketId: $cur->ticketId,
                        commanderUserId: $cur->commanderUserId,
                        bridgeUrl: $cur->bridgeUrl,
                        businessImpact: $cur->businessImpact,
                        currentStatus: $cur->currentStatus,
                        startedAt: $cur->startedAt,
                        mitigatedAt: $cur->mitigatedAt,
                        resolvedAt: $cur->resolvedAt,
                        nextBroadcastDueAt: $nextDue,
                        pirSummary: $cur->pirSummary,
                        createdAt: $cur->createdAt,
                        updatedAt: $now,
                        ticketNumber: $cur->ticketNumber,
                        ticketTitle: $cur->ticketTitle
                    );
                    return true;
                }
                return false;
            }

            public function updatePir(int $id, string $pirSummary, DateTimeImmutable $now): bool {
                if (isset($this->incidents[$id])) {
                    $cur = $this->incidents[$id];
                    $this->incidents[$id] = new MajorIncident(
                        id: $cur->id,
                        ticketId: $cur->ticketId,
                        commanderUserId: $cur->commanderUserId,
                        bridgeUrl: $cur->bridgeUrl,
                        businessImpact: $cur->businessImpact,
                        currentStatus: $cur->currentStatus,
                        startedAt: $cur->startedAt,
                        mitigatedAt: $cur->mitigatedAt,
                        resolvedAt: $cur->resolvedAt,
                        nextBroadcastDueAt: $cur->nextBroadcastDueAt,
                        pirSummary: $pirSummary,
                        createdAt: $cur->createdAt,
                        updatedAt: $now,
                        ticketNumber: $cur->ticketNumber,
                        ticketTitle: $cur->ticketTitle
                    );
                    return true;
                }
                return false;
            }

            public function addResponder(int $majorIncidentId, int $userId, MIMResponderRole $role, DateTimeImmutable $now): int {
                $id = count($this->responders[$majorIncidentId] ?? []) + 1;
                $this->responders[$majorIncidentId][$userId] = new MajorIncidentResponder(
                    id: $id,
                    majorIncidentId: $majorIncidentId,
                    userId: $userId,
                    roleInIncident: $role,
                    joinedAt: $now,
                    userName: 'User ' . $userId
                );
                return $id;
            }

            public function findResponder(int $majorIncidentId, int $userId): ?MajorIncidentResponder {
                return $this->responders[$majorIncidentId][$userId] ?? null;
            }

            public function findResponders(int $majorIncidentId): array {
                return array_values($this->responders[$majorIncidentId] ?? []);
            }

            public function removeResponder(int $majorIncidentId, int $userId): bool {
                unset($this->responders[$majorIncidentId][$userId]);
                return true;
            }
        };
    }

    private function createMockTimelineRepo(PDO $pdo, array &$timelineRef = []): MajorIncidentTimelineRepository
    {
        return new class($pdo, $timelineRef) extends MajorIncidentTimelineRepository {
            public function __construct(PDO $pdo, private array &$timeline) {
                parent::__construct($pdo);
            }

            public function insertEntry(
                int $majorIncidentId,
                int $userId,
                MajorIncidentEventType $eventType,
                string $message,
                bool $isPinned,
                DateTimeImmutable $now
            ): int {
                $id = count($this->timeline[$majorIncidentId] ?? []) + 1;
                $entry = new MajorIncidentTimelineEntry(
                    id: $id,
                    majorIncidentId: $majorIncidentId,
                    userId: $userId,
                    eventType: $eventType,
                    message: $message,
                    isPinned: $isPinned,
                    createdAt: $now,
                    userName: 'User ' . $userId
                );
                $this->timeline[$majorIncidentId][] = $entry;
                return $id;
            }

            public function findEntryById(int $entryId): ?MajorIncidentTimelineEntry {
                foreach ($this->timeline as $entries) {
                    foreach ($entries as $e) {
                        if ($e->id === $entryId) {
                            return $e;
                        }
                    }
                }
                return null;
            }

            public function findByIncidentId(int $majorIncidentId, bool $pinnedOnly = false, string $sort = 'pinned_first'): array {
                $entries = $this->timeline[$majorIncidentId] ?? [];
                if ($pinnedOnly) {
                    $entries = array_filter($entries, static fn(MajorIncidentTimelineEntry $e) => $e->isPinned);
                }
                return array_values($entries);
            }

            public function togglePin(int $entryId, bool $isPinned): bool {
                foreach ($this->timeline as $miId => &$entries) {
                    foreach ($entries as &$e) {
                        if ($e->id === $entryId) {
                            $e = new MajorIncidentTimelineEntry(
                                id: $e->id,
                                majorIncidentId: $e->majorIncidentId,
                                userId: $e->userId,
                                eventType: $e->eventType,
                                message: $e->message,
                                isPinned: $isPinned,
                                createdAt: $e->createdAt,
                                userName: $e->userName
                            );
                            return true;
                        }
                    }
                }
                return false;
            }
        };
    }

    private function createMockAuditRepo(PDO $pdo, array &$auditsRef = []): AuditLogRepository
    {
        return new class($pdo, $auditsRef) extends AuditLogRepository {
            public function __construct(PDO $pdo, private array &$audits) {
                parent::__construct($pdo);
            }

            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $now = null): int {
                $this->audits[] = $dto;
                return count($this->audits);
            }
        };
    }

    private function createMockStatusPageService(PDO $pdo, array &$broadcastsRef = []): StatusPageService
    {
        $repo = new class($pdo, $broadcastsRef) extends \App\Repositories\StatusPageRepository {
            public function __construct(PDO $pdo, private array &$broadcasts) {
                parent::__construct($pdo);
            }

            public function insertBroadcast(SaveBroadcastDto $dto, DateTimeImmutable $now): int {
                $this->broadcasts[] = $dto;
                return count($this->broadcasts);
            }

            public function findBroadcastById(int $id): ?\App\Models\ServiceIncidentBroadcast {
                if (isset($this->broadcasts[$id - 1])) {
                    $dto = $this->broadcasts[$id - 1];
                    return new \App\Models\ServiceIncidentBroadcast(
                        id: $id,
                        serviceId: null,
                        title: $dto->title,
                        message: $dto->message,
                        severity: $dto->severity,
                        status: $dto->status,
                        startTime: $dto->startTime,
                        endTime: $dto->endTime,
                        pauseSla: false,
                        showBannerInPortal: true,
                        createdByUserId: 1,
                        createdAt: $dto->startTime,
                        updatedAt: $dto->startTime
                    );
                }
                return null;
            }
        };

        $auditLogRepo = new class($pdo) extends \App\Repositories\AuditLogRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $now = null): int { return 1; }
        };
        $auditLogger = new \App\Services\AuditLoggerService($auditLogRepo, $this->clock);

        return new StatusPageService(
            repository: $repo,
            auditLogger: $auditLogger,
            clock: $this->clock,
            pdo: $pdo
        );
    }

    private function createMockWebhookService(PDO $pdo, array &$webhooksRef = []): WebhookQueueService
    {
        $clock = $this->clock;
        $repo = new class($pdo, $webhooksRef, $clock) extends \App\Repositories\WebhookRepository {
            public function __construct(PDO $pdo, private array &$webhooks, private ClockInterface $clock) {
                parent::__construct($pdo);
            }

            public function findActiveSubscriptionsForEvent(string $eventName, ?int $serviceCenterId = null): array {
                return [
                    new \App\Models\WebhookSubscription(
                        id: 1,
                        name: 'Krisen-Teams Channel',
                        targetUrl: 'https://webhook.site/crisis-channel',
                        httpMethod: 'POST',
                        secretToken: null,
                        subscribedEvents: [$eventName],
                        filterServiceCenterId: null,
                        payloadFormat: \App\Enums\WebhookPayloadFormat::GENERIC_JSON,
                        isActive: true,
                        createdAt: $this->clock->now()
                    ),
                ];
            }

            public function enqueue(int $subscriptionId, string $eventName, string $payload, DateTimeImmutable $scheduledAt): int {
                $this->webhooks[] = [
                    'sub'     => $subscriptionId,
                    'event'   => $eventName,
                    'payload' => $payload,
                ];
                return count($this->webhooks);
            }
        };

        $auditLogRepo = new class($pdo) extends \App\Repositories\AuditLogRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $now = null): int { return 1; }
        };
        $auditLogger = new \App\Services\AuditLoggerService($auditLogRepo, $this->clock);

        return new WebhookQueueService(
            webhookRepository: $repo,
            clock: $this->clock,
            auditLogger: $auditLogger,
            pdo: $pdo
        );
    }

    private function createMockServiceCenterRepo(PDO $pdo, bool $confidential = false): \App\Repositories\ServiceCenterRepository
    {
        $now = $this->now;
        return new class($pdo, $confidential, $now) extends \App\Repositories\ServiceCenterRepository {
            public function __construct(PDO $pdo, private bool $confidential, private DateTimeImmutable $now) {
                parent::__construct($pdo);
            }

            public function findById(int $id): ?\App\Models\ServiceCenter {
                return new \App\Models\ServiceCenter(
                    id: $id,
                    slug: 'std',
                    codePrefix: 'STD',
                    name: 'Standard-Center',
                    description: null,
                    isConfidential: $this->confidential,
                    isActive: true,
                    createdAt: $this->now,
                    updatedAt: $this->now,
                );
            }
        };
    }
}
