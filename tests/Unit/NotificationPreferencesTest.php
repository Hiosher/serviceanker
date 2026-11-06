<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\ProfileNotificationController;
use App\Core\Autoloader;
use App\DTOs\EnqueueMailDto;
use App\DTOs\NotificationPreferenceItemDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveNotificationPreferencesDto;
use App\DTOs\UserNotificationPreferencesDto;
use App\Enums\NotificationEvent;
use App\Enums\NotificationPreset;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\UserRole;
use App\Events\TicketAssignedEvent;
use App\Events\TicketCreatedEvent;
use App\Events\TicketStatusChangedEvent;
use App\Events\Listeners\QueueNotificationMailListener;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\NotificationPreferenceRepository;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use App\Services\NotificationPreferenceService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Test für F-038: Modulare Benachrichtigungs-Präferenzen (Modular Notification Preferences).
 */
final class NotificationPreferencesTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testNotificationEnums();
        $this->testNotificationDtos();
        $this->testRoleDefaultPreferences();
        $this->testPresetMaps();
        $this->testShouldSendEmailLogic();
        $this->testQueueNotificationMailListenerRespectsPreferences();
        $this->testQueueNotificationMailListenerHandlesTicketAssignedEvent();
        $this->testRoutesAndControllerRegistered();
        $this->testDatabaseMigrationsAndSeederConfigured();

        echo "[OK] NotificationPreferencesTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function testNotificationEnums(): void
    {
        // Enums exist and values
        $assigned = NotificationEvent::TICKET_ASSIGNED;
        $this->assert($assigned->value === 'ticket.assigned', 'TICKET_ASSIGNED hat korrekten Wert.');
        $this->assert($assigned->categoryKey() === 'ticketing', 'TICKET_ASSIGNED Kategorie ist ticketing.');
        $this->assert(!$assigned->isMandatory(), 'TICKET_ASSIGNED ist nicht obligatorisch.');

        $mandatory = NotificationEvent::AUTH_PASSWORD_RESET;
        $this->assert($mandatory->isMandatory(), 'AUTH_PASSWORD_RESET ist als Pflichtbenachrichtigung markiert.');
        $this->assert($mandatory->categoryKey() === 'security', 'AUTH_PASSWORD_RESET Kategorie ist security.');

        // Preset Enums
        $preset = NotificationPreset::URGENT_ONLY;
        $this->assert($preset->value === 'urgent_only', 'NotificationPreset URGENT_ONLY Wert ist korrekt.');
        $this->assert(NotificationPreset::MY_WORK->value === 'my_work', 'NotificationPreset MY_WORK Wert ist korrekt.');
        $this->assert(NotificationPreset::NONE->value === 'none', 'NotificationPreset NONE Wert ist korrekt.');
    }

    private function testNotificationDtos(): void
    {
        $item = new NotificationPreferenceItemDto(
            eventKey:      'ticket.assigned',
            emailEnabled:  true,
            label:         'Ticket-Zuweisung',
            categoryKey:   'ticketing',
            categoryLabel: 'Ticketing & Service Desk',
            description:   'Testbeschreibung',
            isMandatory:   false,
        );

        $this->assert($item->eventKey === 'ticket.assigned', 'ItemDto hat korrekten eventKey.');
        $this->assert($item->emailEnabled === true, 'ItemDto emailEnabled ist true.');
        $arr = $item->toArray();
        $this->assert($arr['event_key'] === 'ticket.assigned', 'ItemDto toArray() funktioniert.');

        $saveDto = new SaveNotificationPreferencesDto(
            userId:      10,
            preferences: ['ticket.assigned' => true, 'ticket.created' => false],
            preset:      NotificationPreset::CUSTOM,
            actorUserId: 10,
            ipAddress:   '127.0.0.1',
            userAgent:   'PHPUnit',
        );
        $this->assert($saveDto->userId === 10, 'SaveDto userId stimmt.');
        $this->assert($saveDto->preferences['ticket.assigned'] === true, 'SaveDto preference stimmt.');
    }

    private function testRoleDefaultPreferences(): void
    {
        // Mock Repositories
        $prefRepo = $this->createMockNotificationPreferenceRepository([]);
        $userRepo = $this->createMockUserRepository();
        $auditRepo = $this->createMockAuditLogRepository();
        $pdo = $this->createMockPdo();

        $service = new NotificationPreferenceService($prefRepo, $userRepo, $auditRepo, $pdo);

        // 1. Requester Default
        $this->assert($service->getDefaultPreferenceForRole('requester', 'ticket.created') === true, 'Requester erhält Eingangsbestätigung standardmäßig.');
        $this->assert($service->getDefaultPreferenceForRole('requester', 'ticket.status_changed') === true, 'Requester erhält Statuswechsel standardmäßig.');
        $this->assert($service->getDefaultPreferenceForRole('requester', 'ticket.assigned') === false, 'Requester erhält Zuweisungsmail standardmäßig nicht.');

        // 2. Agent Default
        $this->assert($service->getDefaultPreferenceForRole('agent', 'ticket.assigned') === true, 'Agent erhält Zuweisungsmail standardmäßig.');
        $this->assert($service->getDefaultPreferenceForRole('agent', 'sla.warning') === true, 'Agent erhält SLA-Warnung standardmäßig.');
        $this->assert($service->getDefaultPreferenceForRole('agent', 'ticket.created') === false, 'Agent erhält Melder-Eingangsbestätigung standardmäßig nicht.');

        // 3. Approver Default
        $this->assert($service->getDefaultPreferenceForRole('approver', 'approval.requested') === true, 'Approver erhält Genehmigungsanfragen standardmäßig.');
        $this->assert($service->getDefaultPreferenceForRole('approver', 'ticket.assigned') === false, 'Approver erhält allgemeine Zuweisungsmail standardmäßig nicht.');
    }

    private function testPresetMaps(): void
    {
        $prefRepo = $this->createMockNotificationPreferenceRepository([]);
        $userRepo = $this->createMockUserRepository();
        $auditRepo = $this->createMockAuditLogRepository();
        $pdo = $this->createMockPdo();

        $service = new NotificationPreferenceService($prefRepo, $userRepo, $auditRepo, $pdo);

        $urgentMap = $service->getPresetMap(NotificationPreset::URGENT_ONLY);
        $this->assert($urgentMap['ticket.assigned'] === true, 'URGENT_ONLY hat ticket.assigned aktiviert.');
        $this->assert($urgentMap['sla.warning'] === true, 'URGENT_ONLY hat sla.warning aktiviert.');
        $this->assert($urgentMap['ticket.created'] === false, 'URGENT_ONLY hat ticket.created deaktiviert.');
        $this->assert($urgentMap['auth.password_reset'] === true, 'URGENT_ONLY lässt Pflichtbenachrichtigung aktiv.');

        $noneMap = $service->getPresetMap(NotificationPreset::NONE);
        $this->assert($noneMap['ticket.assigned'] === false, 'NONE hat ticket.assigned deaktiviert.');
        $this->assert($noneMap['sla.warning'] === false, 'NONE hat sla.warning deaktiviert.');
        $this->assert($noneMap['auth.password_reset'] === true, 'NONE lässt Pflichtbenachrichtigung aktiv.');

        $allMap = $service->getPresetMap(NotificationPreset::ALL);
        $this->assert($allMap['ticket.created'] === true, 'ALL hat ticket.created aktiviert.');
        $this->assert($allMap['ticket.transferred'] === true, 'ALL hat ticket.transferred aktiviert.');
    }

    private function testShouldSendEmailLogic(): void
    {
        // Benutzer mit individueller Deaktivierung von sla.warning
        $prefRepo = $this->createMockNotificationPreferenceRepository([
            'sla.warning' => false,
            'ticket.created' => true,
        ]);
        $userRepo = $this->createMockUserRepository();
        $auditRepo = $this->createMockAuditLogRepository();
        $pdo = $this->createMockPdo();

        $service = new NotificationPreferenceService($prefRepo, $userRepo, $auditRepo, $pdo);

        // Mandatorische Mails immer true
        $this->assert($service->shouldSendEmail(42, NotificationEvent::AUTH_PASSWORD_RESET) === true, 'Mandatorische Mails liefern immer true.');

        // Explizit überschriebene Mails
        $this->assert($service->shouldSendEmail(42, NotificationEvent::SLA_WARNING) === false, 'Individuell deaktivierte Mails liefern false.');
        $this->assert($service->shouldSendEmail(42, NotificationEvent::TICKET_CREATED) === true, 'Individuell aktivierte Mails liefern true.');

        // Nicht gesetzte Mails fallen auf Rollen-Default zurück (Agent 42)
        $this->assert($service->shouldSendEmail(42, NotificationEvent::TICKET_ASSIGNED) === true, 'Rollen-Default für Agent bei ticket.assigned ist true.');
    }

    private function testQueueNotificationMailListenerRespectsPreferences(): void
    {
        // Enqueue Mock
        $enqueuedMails = [];
        $slaRepo = $this->createMockSlaRepository($enqueuedMails);
        $userRepo = $this->createMockUserRepository();

        // Service, bei dem ticket.created deaktiviert ist
        $prefRepo = $this->createMockNotificationPreferenceRepository([
            'ticket.created' => false,
        ]);
        $service = new NotificationPreferenceService($prefRepo, $userRepo, $this->createMockAuditLogRepository(), $this->createMockPdo());

        $listener = new QueueNotificationMailListener($slaRepo, $userRepo, $service);

        $now = new DateTimeImmutable('2026-11-02 12:00:00');
        $ticket = $this->createTestTicket(101, 'INC#2026-11-02-001', 'Test Incident', 42);

        $listener->handle(new TicketCreatedEvent(
            ticket:      $ticket,
            actorUserId: 42,
            occurredAt:  $now,
        ));

        $this->assert(count($enqueuedMails) === 0, 'E-Mail wurde nicht eingereiht, da der Melder ticket.created abgewählt hat.');
    }

    private function testQueueNotificationMailListenerHandlesTicketAssignedEvent(): void
    {
        $enqueuedMails = [];
        $slaRepo = $this->createMockSlaRepository($enqueuedMails);
        $userRepo = $this->createMockUserRepository();

        // Service, bei dem ticket.assigned aktiv ist
        $prefRepo = $this->createMockNotificationPreferenceRepository([
            'ticket.assigned' => true,
        ]);
        $service = new NotificationPreferenceService($prefRepo, $userRepo, $this->createMockAuditLogRepository(), $this->createMockPdo());

        $listener = new QueueNotificationMailListener($slaRepo, $userRepo, $service);

        $now = new DateTimeImmutable('2026-11-02 12:00:00');
        $ticket = $this->createTestTicket(102, 'INC#2026-11-02-002', 'Neues Ticket', 42);
        $agent = $userRepo->findById(42);

        $listener->handle(new TicketAssignedEvent(
            ticket:        $ticket,
            assignedAgent: $agent,
            actorUserId:   1,
            occurredAt:    $now,
        ));

        $this->assert(count($enqueuedMails) === 1, 'E-Mail wurde für TicketAssignedEvent erfolgreich eingereiht.');
        $this->assert($enqueuedMails[0]->eventName === 'ticket.assigned', 'Event-Name der eingereihten Mail ist ticket.assigned.');
        $this->assert(str_contains($enqueuedMails[0]->subject, 'Zuweisung an dich'), 'Betreff enthält Zuweisungshinweis.');
    }

    private function testRoutesAndControllerRegistered(): void
    {
        $ref = new \ReflectionClass(ProfileNotificationController::class);
        $this->assert($ref->hasMethod('index'), 'ProfileNotificationController hat index()-Methode.');
        $this->assert($ref->hasMethod('save'), 'ProfileNotificationController hat save()-Methode.');

        $routesFile = file_get_contents($this->rootDir . '/app/Config/routes.php');
        $this->assert(str_contains($routesFile, '/profile/notifications'), 'routes.php enthält /profile/notifications Routen.');
        $this->assert(str_contains($routesFile, 'user.notifications.manage'), 'routes.php schützt Route mit user.notifications.manage.');
    }

    private function testDatabaseMigrationsAndSeederConfigured(): void
    {
        $mysqlMigration = $this->rootDir . '/database/migrations/mysql/046_create_user_notification_preferences.sql';
        $pgsqlMigration = $this->rootDir . '/database/migrations/pgsql/046_create_user_notification_preferences.sql';
        $sqlsrvMigration = $this->rootDir . '/database/migrations/sqlsrv/046_create_user_notification_preferences.sql';
        $rootMigration = $this->rootDir . '/database/migrations/046_create_user_notification_preferences.sql';

        $this->assert(file_exists($mysqlMigration), 'MySQL Migration 046 existiert.');
        $this->assert(file_exists($pgsqlMigration), 'PostgreSQL Migration 046 existiert.');
        $this->assert(file_exists($sqlsrvMigration), 'SQL Server Migration 046 existiert.');
        $this->assert(file_exists($rootMigration), 'Root Migration 046 existiert.');

        $seederContent = file_get_contents($this->rootDir . '/database/seeds/DatabaseSeeder.php');
        $this->assert(str_contains($seederContent, 'user.notifications.manage'), 'DatabaseSeeder enthält user.notifications.manage Berechtigung.');
    }

    // --- Helper Mocks ---

    private function createMockNotificationPreferenceRepository(array $storedPreferences): NotificationPreferenceRepository
    {
        return new class($this->createMockPdo(), $storedPreferences) extends NotificationPreferenceRepository {
            public function __construct(PDO $pdo, private array $mockPrefs) {
                parent::__construct($pdo);
            }
            public function findByUserId(int $userId): array {
                return $this->mockPrefs;
            }
            public function isEmailEnabled(int $userId, string $eventKey): ?bool {
                return $this->mockPrefs[$eventKey] ?? null;
            }
            public function savePreferences(int $userId, array $preferences): void {
                $this->mockPrefs = array_merge($this->mockPrefs, $preferences);
            }
        };
    }

    private function createMockUserRepository(): UserRepository
    {
        return new class($this->createMockPdo()) extends UserRepository {
            public function __construct(PDO $pdo) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?User {
                return new User(
                    id:                  $id,
                    roleId:              2,
                    role:                UserRole::AGENT,
                    roleName:            'Agent',
                    username:            'agent_alex',
                    email:               'agent@serviceanker.local',
                    passwordHash:        '$argon2id$...',
                    firstName:           'Alex',
                    lastName:            'Agent',
                    department:          'IT Support',
                    phone:               null,
                    isActive:            true,
                    isAnonymized:        false,
                    anonymizedAt:        null,
                    failedLoginAttempts: 0,
                    lockedUntil:         null,
                    lastLoginAt:         null,
                    createdAt:           new DateTimeImmutable('2026-01-01 00:00:00'),
                    updatedAt:           new DateTimeImmutable('2026-01-01 00:00:00'),
                    authSource:          'local',
                    mustChangePassword:  false,
                    totpEnabled:         false,
                );
            }
        };
    }

    private function createMockAuditLogRepository(): AuditLogRepository
    {
        return new class($this->createMockPdo()) extends AuditLogRepository {
            public function __construct(PDO $pdo) {
                parent::__construct($pdo);
            }
            public function record(RecordAuditLogDto $dto): int {
                return 1;
            }
        };
    }

    private function createMockSlaRepository(array &$enqueuedMails): SlaRepository
    {
        return new class($this->createMockPdo(), $enqueuedMails) extends SlaRepository {
            public function __construct(PDO $pdo, private array &$enqueuedRef) {
                parent::__construct($pdo);
            }
            public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int {
                $this->enqueuedRef[] = $dto;
                return count($this->enqueuedRef);
            }
        };
    }

    private function createMockPdo(): PDO
    {
        return new class extends PDO {
            public function __construct() {}
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function rollBack(): bool { return true; }
            public function inTransaction(): bool { return false; }
        };
    }

    private function createTestTicket(int $id, string $ticketNumber, string $title, int $requesterId): Ticket
    {
        $now = new DateTimeImmutable('2026-11-02 12:00:00');
        return new Ticket(
            id:                  $id,
            ticketNumber:        $ticketNumber,
            type:                TicketType::INCIDENT,
            catalogItemId:       null,
            catalogItemName:     null,
            requesterId:         $requesterId,
            requesterName:       'Max Melder',
            requesterDepartment: 'IT',
            assignedAgentId:     null,
            assignedAgentName:   null,
            masterTicketId:      null,
            title:               $title,
            description:         'Beschreibung',
            category:            'Hardware',
            status:              TicketStatus::NEW,
            impact:              \App\Enums\Impact::MEDIUM,
            urgency:             \App\Enums\Urgency::MEDIUM,
            priority:            Priority::P3_MEDIUM,
            customFields:        null,
            resolutionSummary:   null,
            version:             1,
            resolvedAt:          null,
            closedAt:            null,
            createdAt:           $now,
            updatedAt:           $now,
            slaProfileId:        1,
            serviceCenterId:     1,
            lastActivityAt:      $now,
        );
    }
}
