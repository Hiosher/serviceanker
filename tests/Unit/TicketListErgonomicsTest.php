<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\TablePreferencesDto;
use App\DTOs\TicketFilterDto;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Models\ServiceCenter;
use App\Models\User;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AttachmentService;
use App\Services\AuditLoggerService;
use App\Services\PriorityMatrixService;
use App\Services\ServiceCatalogValidator;
use App\Services\SlaCalculatorService;
use App\Services\TicketService;
use App\Services\TicketStateMachine;
use App\Services\UserUiPreferenceService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class TicketListErgonomicsTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testUiPreferenceDefaultsAndContext();
        $this->testUiPreferenceSaveNormalizationAndRequiredColumns();
        $this->testUiPreferenceResetAndInvalidTableKey();
        $this->testSummaryStatsVisibilityAndCenterIntersection();
        $this->testFindByFilterStatusGroupsUnassignedAndCenterHardening();
        $this->testTicketServiceSummaryStatsDelegatesVisibilityScope();
        $this->testViewAndRevisorMiddlewareInvariants();

        echo "[OK] TicketListErgonomicsTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testUiPreferenceDefaultsAndContext(): void
    {
        $repo = $this->createInMemoryUserRepo();
        $service = new UserUiPreferenceService($repo, $this->fixedClock());

        $singleCenter = $service->getTablePreferences(7, UserUiPreferenceService::TABLE_TICKETS, ['has_multiple_centers' => false]);
        $this->assertFalse($singleCenter->isVisible('service_center'), 'Service-Center bei nur 1 Center standardmäßig aus');
        $this->assertFalse($singleCenter->isVisible('created_at'), 'Erstellt am standardmäßig aus');
        $this->assertTrue($singleCenter->isVisible('number'), 'Nummer standardmäßig sichtbar');
        $this->assertFalse($singleCenter->isVisible('subject'), 'Betreff wird vollbreit oberhalb der Metadaten gerendert (keine schmale Spalte)');
        $this->assertFalse(in_array('subject', $singleCenter->order, true), 'Betreff ist nicht mehr in den Metadaten-Spalten');
        $this->assertFalse($singleCenter->isVisible('actions'), 'Obsolete Spalte actions ist nicht mehr vorhanden');
        $this->assertFalse(in_array('actions', $singleCenter->order, true), 'Obsolete Spalte actions ist nicht mehr in Spaltenreihenfolge');

        $multiCenter = $service->getTablePreferences(7, UserUiPreferenceService::TABLE_TICKETS, ['has_multiple_centers' => true]);
        $this->assertTrue($multiCenter->isVisible('service_center'), 'Service-Center ab 2 Centern standardmäßig an');
        $this->assertTrue($multiCenter->isVisible('follow_up'), 'Wiedervorlage-Spalte für Staff standardmäßig sichtbar');
        $this->assertEquals(11, count($multiCenter->order), 'Alle 11 konfigurierbaren Ticket-Metadaten-Spalten für Staff in Reihenfolge enthalten');
        $requesterPrefs = $service->getTablePreferences(7, UserUiPreferenceService::TABLE_TICKETS, ['has_multiple_centers' => true, 'is_requester_view' => true]);
        $this->assertFalse(in_array('follow_up', $requesterPrefs->order, true), 'Wiedervorlage-Spalte ist für Melder vollständig unsichtbar');
        $this->assertEquals(10, count($requesterPrefs->order), 'Melder-Ansicht enthält 10 Spalten ohne Wiedervorlage');
    }

    private function testUiPreferenceSaveNormalizationAndRequiredColumns(): void
    {
        $repo = $this->createInMemoryUserRepo([
            7 => ['other_feature' => ['flag' => true]],
        ]);
        $service = new UserUiPreferenceService($repo, $this->fixedClock());

        $saved = $service->saveTablePreferences(
            7,
            new TablePreferencesDto(
                tableKey: UserUiPreferenceService::TABLE_TICKETS,
                order:    ['created_at', 'priority', 'number', 'unknown_col', 'subject', 'priority'],
                visible:  ['created_at', 'invalid_col', 'subject'], // versucht Pflichtspalte number auszublenden & veraltetes subject einzuschleusen
            ),
            ['has_multiple_centers' => true],
        );

        $this->assertEquals('created_at', $saved->order[0], 'Benutzerdefinierte Reihenfolge beginnt mit created_at');
        $this->assertEquals('priority', $saved->order[1], 'Optionale Spalte priority darf verschoben werden');
        $this->assertEquals('number', $saved->order[2], 'Pflichtspalte number darf verschoben werden');
        $this->assertEquals(11, count($saved->order), 'Fehlende gültige Metadaten-Spalten werden automatisch ergänzt');
        $this->assertFalse(in_array('unknown_col', $saved->order, true), 'Unbekannte Spalten werden herausgefiltert');
        $this->assertFalse(in_array('subject', $saved->order, true), 'Veraltete Spalte subject wird beim Speichern bereinigt');

        $this->assertTrue($saved->isVisible('number'), 'Pflichtspalte number bleibt erzwungen sichtbar');
        $this->assertFalse($saved->isVisible('subject'), 'Betreff wird nicht mehr als Spaltenpräferenz gespeichert');
        $this->assertTrue($saved->isVisible('created_at'), 'Optionale Spalte created_at wurde eingeblendet');
        $this->assertFalse($saved->isVisible('due_date'), 'Abgewählte Spalte due_date wurde ausgeblendet');
        $this->assertEquals(['created_at', 'number'], $saved->visibleOrderedColumns(), 'visibleOrderedColumns entspricht Anzeigereihenfolge');

        $reloaded = $service->getTablePreferences(7, UserUiPreferenceService::TABLE_TICKETS, ['has_multiple_centers' => true]);
        $this->assertEquals($saved->order, $reloaded->order, 'Reihenfolge wurde persistent gespeichert');
        $this->assertEquals($saved->visible, $reloaded->visible, 'Sichtbarkeit wurde persistent gespeichert');
        $raw = $repo->findUiPreferencesById(7);
        $this->assertTrue(($raw['other_feature']['flag'] ?? false) === true, 'Bestehende andere UI-Präferenzen bleiben erhalten');
    }

    private function testUiPreferenceResetAndInvalidTableKey(): void
    {
        $repo = $this->createInMemoryUserRepo([
            7 => [
                'other_feature' => ['flag' => true],
                'tables'        => ['tickets' => ['order' => ['actions', 'updated_at', 'number'], 'visible' => ['actions', 'number', 'subject']]],
            ],
        ]);
        $service = new UserUiPreferenceService($repo, $this->fixedClock());

        $migrated = $service->getTablePreferences(7, UserUiPreferenceService::TABLE_TICKETS, ['has_multiple_centers' => false]);
        $this->assertFalse(in_array('actions', $migrated->order, true), 'Alte gespeicherte Spalte actions wird beim Laden aus Reihenfolge entfernt');
        $this->assertFalse($migrated->isVisible('actions'), 'Alte gespeicherte Spalte actions wird beim Laden aus Sichtbarkeit entfernt');
        $this->assertFalse(in_array('subject', $migrated->order, true), 'Alte gespeicherte Spalte subject wird beim Laden aus Reihenfolge entfernt');
        $this->assertFalse($migrated->isVisible('subject'), 'Alte gespeicherte Spalte subject wird beim Laden aus Sichtbarkeit entfernt');
        $this->assertEquals('updated_at', $migrated->order[0], 'Verbleibende benutzerdefinierte Reihenfolge bleibt nach Bereinigung erhalten');

        $defaults = $service->resetTablePreferences(7, UserUiPreferenceService::TABLE_TICKETS, ['has_multiple_centers' => false]);
        $this->assertEquals('number', $defaults->order[0], 'Reset stellt Standardreihenfolge wieder her');
        $this->assertFalse($defaults->isVisible('service_center'), 'Reset wendet Kontext-Default für service_center an');
        $raw = $repo->findUiPreferencesById(7);
        $this->assertTrue(($raw['other_feature']['flag'] ?? false) === true, 'Reset löscht keine anderen UI-Präferenzen');
        $this->assertFalse(isset($raw['tables']['tickets']), 'Ticket-Tabellenpräferenz wurde beim Reset entfernt');

        $threw = false;
        try {
            $service->saveTablePreferences(7, new TablePreferencesDto('nonexistent_table', [], []));
        } catch (ValidationException) {
            $threw = true;
        }
        $this->assertTrue($threw, 'Unbekannter tableKey löst ValidationException aus');
    }

    private function testSummaryStatsVisibilityAndCenterIntersection(): void
    {
        $spyPdo = $this->createSpyPdo([
            'total'          => 4,
            'open_incidents' => 2,
            'open_requests'  => 1,
            'pending'        => 1,
        ]);
        $repo = new TicketRepository($spyPdo);

        // 1. Globaler Admin/Revisor: kein requester_id und kein service_center_id
        $global = $repo->getSummaryStats(null, null, null);
        $this->assertEquals(4, $global['total'], 'Global liefert Ergebnis aus DB');
        $this->assertFalse(str_contains($spyPdo->lastSql, 'requester_id'), 'Global filtert nicht nach requester_id');
        $this->assertFalse(str_contains($spyPdo->lastSql, 'service_center_id'), 'Global ohne Center-Filter hat keine Center-Bedingung');

        // 2. Melder 10: filtert nach requester_id
        $repo->getSummaryStats(10, null, null);
        $this->assertTrue(str_contains($spyPdo->lastSql, '`requester_id` = :requester_id'), 'Melder filtert nach requester_id');
        $this->assertEquals(10, $spyPdo->lastParams[':requester_id'] ?? null, 'Parameter :requester_id ist 10');

        // 3. Agent nur in Center [1, 3] (vertrauliches Center 2 ausgeschlossen!)
        $repo->getSummaryStats(null, [1, 3], null);
        $this->assertTrue(str_contains($spyPdo->lastSql, '`service_center_id` IN (:sc_stats_0, :sc_stats_1)'), 'Agent-Statistik beschränkt auf erlaubte Center');
        $this->assertEquals(1, $spyPdo->lastParams[':sc_stats_0'] ?? null, 'Erstes erlaubtes Center ist 1');
        $this->assertEquals(3, $spyPdo->lastParams[':sc_stats_1'] ?? null, 'Zweites erlaubtes Center ist 3');

        // 4. Agent (Center [1, 2]) filtert aktiv auf Center 2
        $repo->getSummaryStats(null, [1, 2], 2);
        $this->assertTrue(str_contains($spyPdo->lastSql, '`service_center_id` = :service_center_id'), 'Aktives erlaubtes Center engt Statistik ein');
        $this->assertEquals(2, $spyPdo->lastParams[':service_center_id'] ?? null, 'Parameter :service_center_id ist 2');

        // 5. Security-Invariante: Agent (nur Center [1]) manipuliert ?center_id=2 -> Fail-Closed (alle 0 ohne Query)
        $spyPdo->queryCount = 0;
        $tampered = $repo->getSummaryStats(null, [1], 2);
        $this->assertEquals(0, $spyPdo->queryCount, 'Fremdes Center löst keinen SQL-Query aus');
        $this->assertEquals(0, $tampered['total'], 'Manipulation auf fremdes Center liefert 0 gesamt');
        $this->assertEquals(0, $tampered['open_incidents'], 'Manipulation auf fremdes Center liefert 0 Störungen');
        $this->assertEquals(0, $tampered['open_requests'], 'Manipulation auf fremdes Center liefert 0 Anfragen');
        $this->assertEquals(0, $tampered['pending'], 'Manipulation auf fremdes Center liefert 0 pausiert');

        // 6. Agent ohne Center-Zuordnung -> alle 0 ohne Query
        $spyPdo->queryCount = 0;
        $emptyAllowed = $repo->getSummaryStats(null, [], null);
        $this->assertEquals(0, $spyPdo->queryCount, 'Leere Center-Liste löst keinen SQL-Query aus');
        $this->assertEquals(0, $emptyAllowed['total'], 'Leere Center-Liste liefert 0');
    }

    private function testFindByFilterStatusGroupsUnassignedAndCenterHardening(): void
    {
        $spyPdo = $this->createSpyPdo(null);
        $repo = new TicketRepository($spyPdo);

        // 1. statusGroup=open + onlyUnassigned=true + LIKE-Escaping
        $repo->findByFilter(new TicketFilterDto(
            searchQuery:    '100%_test',
            statusGroup:    'open',
            onlyUnassigned: true,
        ));
        $this->assertTrue(str_contains($spyPdo->lastSql, "t.`status` NOT IN ('resolved', 'closed')"), 'statusGroup=open schließt resolved/closed aus');
        $this->assertTrue(str_contains($spyPdo->lastSql, 't.`assigned_agent_id` IS NULL'), 'onlyUnassigned filtert auf IS NULL');
        $this->assertTrue(str_contains($spyPdo->lastSql, "ESCAPE '!'"), 'LIKE-Suche nutzt Multi-DBMS-portables ESCAPE !');
        $this->assertEquals('%100!%!_test%', $spyPdo->lastParams[':q1'] ?? '', 'LIKE-Suche escaped % und _ portabel mit !');

        // 2. statusGroup=pending
        $repo->findByFilter(new TicketFilterDto(statusGroup: 'pending'));
        $this->assertTrue(str_contains($spyPdo->lastSql, "t.`status` IN ('pending_customer', 'pending_vendor')"), 'statusGroup=pending filtert pausierte Status');

        // 3. Fremdes center_id trotz allowedServiceCenterIds -> 1 = 0 (kein Bypass)
        $repo->findByFilter(new TicketFilterDto(
            serviceCenterId:         99,
            allowedServiceCenterIds: [1, 2],
        ));
        $this->assertTrue(str_contains($spyPdo->lastSql, 'AND 1 = 0'), 'Unzulässiges center_id wird gegen allowedServiceCenterIds gesperrt');

        // 4. Erlaubtes center_id innerhalb allowedServiceCenterIds
        $repo->findByFilter(new TicketFilterDto(
            serviceCenterId:         2,
            allowedServiceCenterIds: [1, 2],
        ));
        $this->assertTrue(str_contains($spyPdo->lastSql, 't.`service_center_id` = :service_center_id'), 'Zulässiges center_id filtert gezielt auf Center 2');
        $this->assertEquals(2, $spyPdo->lastParams[':service_center_id'] ?? null, 'Parameter :service_center_id ist 2');
    }

    private function testTicketServiceSummaryStatsDelegatesVisibilityScope(): void
    {
        $capturedCalls = [];
        $pdo = $this->createSpyPdo(null);

        $ticketRepo = new class($pdo, $capturedCalls) extends TicketRepository {
            /** @var array<int, array<string, mixed>> */
            private array $calls;

            public function __construct(PDO $pdo, array &$capturedCalls)
            {
                parent::__construct($pdo);
                $this->calls = &$capturedCalls;
            }

            public function getSummaryStats(?int $requesterId = null, ?array $allowedServiceCenterIds = null, ?int $serviceCenterId = null): array
            {
                $this->calls[] = [
                    'requesterId'             => $requesterId,
                    'allowedServiceCenterIds' => $allowedServiceCenterIds,
                    'serviceCenterId'         => $serviceCenterId,
                ];
                return ['total' => 5, 'open_incidents' => 2, 'open_requests' => 2, 'pending' => 1];
            }
        };

        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('2026-12-11 10:00:00', $utc);

        $makeUser = static fn(int $id, int $roleId, UserRole $role, string $username, string $first, string $last): User => new User(
            id:                  $id,
            roleId:              $roleId,
            role:                $role,
            roleName:            $role->value,
            username:            $username,
            email:               $username . '@example.test',
            passwordHash:        'hash',
            firstName:           $first,
            lastName:            $last,
            department:          'IT',
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $now,
            updatedAt:           $now,
        );

        $users = [
            1 => $makeUser(1, 1, UserRole::ADMIN, 'admin', 'Ada', 'Admin'),
            2 => $makeUser(2, 2, UserRole::AGENT, 'agent', 'Alex', 'Agent'),
            3 => $makeUser(3, 3, UserRole::REVISOR, 'revisor', 'Rita', 'Revisor'),
            4 => $makeUser(4, 4, UserRole::REQUESTER, 'req', 'Rolf', 'Melder'),
        ];

        $userRepo = new class($pdo, $users) extends UserRepository {
            /** @param array<int, User> $users */
            public function __construct(PDO $pdo, private array $users)
            {
                parent::__construct($pdo);
            }

            public function findById(int $id): ?User
            {
                return $this->users[$id] ?? null;
            }

            public function findPermissionSlugsByRoleId(int $roleId): array
            {
                return [];
            }
        };

        $scRepo = new class($pdo, $now) extends ServiceCenterRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now)
            {
                parent::__construct($pdo);
            }

            public function findCentersForUser(int $userId): array
            {
                if ($userId === 2) {
                    return [new ServiceCenter(id: 10, slug: 'it', codePrefix: 'IT', name: 'IT', isConfidential: false, isActive: true, createdAt: $this->now, updatedAt: $this->now)];
                }
                return [];
            }
        };

        $priorityMatrix = (new ReflectionClass(PriorityMatrixService::class))->newInstanceWithoutConstructor();
        $slaCalc = (new ReflectionClass(SlaCalculatorService::class))->newInstanceWithoutConstructor();
        $attachmentService = (new ReflectionClass(AttachmentService::class))->newInstanceWithoutConstructor();
        $auditLogger = (new ReflectionClass(AuditLoggerService::class))->newInstanceWithoutConstructor();

        $service = new TicketService(
            pdo:                     $pdo,
            ticketRepository:        $ticketRepo,
            userRepository:          $userRepo,
            slaRepository:           new SlaRepository($pdo),
            stateMachine:            new TicketStateMachine(),
            catalogValidator:        new ServiceCatalogValidator(),
            priorityMatrix:          $priorityMatrix,
            slaCalculator:           $slaCalc,
            attachmentService:       $attachmentService,
            auditLogger:             $auditLogger,
            eventDispatcher:         new EventDispatcher(),
            clock:                   $this->fixedClock(),
            serviceCenterRepository: $scRepo,
        );

        // Agent (canViewAll=true, kein service_center.view_all) -> auf Center [10] begrenzt + gewählter Filter 10
        $service->getSummaryStatsForUser(2, true, 10);
        $this->assertNull($capturedCalls[0]['requesterId'], 'Agent hat keinen requesterId-Filter');
        $this->assertEquals([10], $capturedCalls[0]['allowedServiceCenterIds'], 'Agent-Statistik auf Center [10] begrenzt');
        $this->assertEquals(10, $capturedCalls[0]['serviceCenterId'], 'Ausgewähltes Center 10 weitergereicht');

        // Admin -> global (allowedServiceCenterIds = null)
        $service->getSummaryStatsForUser(1, true, null);
        $this->assertNull($capturedCalls[1]['allowedServiceCenterIds'], 'Admin sieht alle Service-Center');

        // Revisor -> global (allowedServiceCenterIds = null)
        $service->getSummaryStatsForUser(3, true, null);
        $this->assertNull($capturedCalls[2]['allowedServiceCenterIds'], 'Revisor sieht alle Service-Center');

        // Requester -> requesterId = 4
        $service->getSummaryStatsForUser(4, false, null);
        $this->assertEquals(4, $capturedCalls[3]['requesterId'], 'Melder sieht nur eigene Ticket-Statistik');
    }

    private function testViewAndRevisorMiddlewareInvariants(): void
    {
        $rootDir = dirname(__DIR__, 2);
        $viewContent = (string) file_get_contents($rootDir . '/views/tickets/index.php');

        $this->assertFalse(str_contains($viewContent, 'count_badge'), 'Ticket-Zähler-Badges wurden entfernt');
        $this->assertFalse(str_contains($viewContent, 'filter-card'), 'Separate filter-card wurde entfernt');
        $this->assertFalse(str_contains($viewContent, 'table-quick-search-input'), 'Doppeltes Schnellsuche-Feld wurde entfernt');
        $this->assertTrue(str_contains($viewContent, 'id="ticket-search-input"'), 'Einheitliches Suchfeld existiert');
        $this->assertTrue(str_contains($viewContent, 'data-th-filter-trigger="service_center"'), 'Service-Center Spaltenfilter existiert');
        $this->assertTrue(str_contains($viewContent, 'data-th-filter-trigger="type"'), 'Typ Spaltenfilter existiert');
        $this->assertTrue(str_contains($viewContent, 'data-th-filter-trigger="priority"'), 'Priorität Spaltenfilter existiert');
        $this->assertTrue(str_contains($viewContent, 'data-th-filter-trigger="status"'), 'Status Spaltenfilter existiert');
        $this->assertTrue(str_contains($viewContent, 'data-th-filter-trigger="assignee"'), 'Bearbeiter Spaltenfilter existiert');
        $this->assertTrue(str_contains($viewContent, 'data-columns-picker'), 'Spalten-Konfigurator existiert');
        $this->assertFalse(str_contains($viewContent, 'data-col="actions"'), 'Obsolete Spalte Aktion wurde aus Ticket-Tabelle entfernt');
        $this->assertFalse(str_contains($viewContent, 'data-col="subject"'), 'Schmale Betreff-Spalte wurde durch vollbreite Zeile ersetzt');
        $this->assertTrue(str_contains($viewContent, 'ticket-row-subject'), 'Vollbreite Betreff-Zeile (Variante B) existiert');
        $this->assertTrue(str_contains($viewContent, 'ticket-row-meta'), 'Zugehörige Metadaten-Zeile (Variante B) existiert');
        $this->assertTrue(str_contains($viewContent, 'data-subject-colspan'), 'Dynamisches colspan für Betreff-Zeile existiert');
        $this->assertTrue(str_contains($viewContent, 'data-vp-item-group='), 'Zweizeilige Ticket-Gruppierung für Auto-Paginierung existiert');
        $this->assertTrue(str_contains($viewContent, 'rowspan="2"'), 'Checkbox erstreckt sich über beide Ticket-Zeilen');
        $this->assertEquals(1, substr_count($viewContent, 'btn-primary'), 'Maximal ein btn-primary in der Ticket-Übersicht');

        $revisorMw = (string) file_get_contents($rootDir . '/app/Middleware/RevisorReadOnlyMiddleware.php');
        $this->assertTrue(
            str_contains($revisorMw, '/api/ui-preferences/tables/'),
            'RevisorReadOnlyMiddleware erlaubt persönliche Tabellen-Präferenzen'
        );
    }

    /**
     * @param array<string, mixed>|null $fetchRow
     */
    private function createSpyPdo(?array $fetchRow): PDO
    {
        return new class($fetchRow) extends PDO {
            public string $lastSql = '';
            /** @var array<string, mixed> */
            public array $lastParams = [];
            public int $queryCount = 0;

            /** @param array<string, mixed>|null $fetchRow */
            public function __construct(private ?array $fetchRow) {}

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $this->lastSql = $query;
                $this->queryCount++;
                $parent = $this;
                $row = $this->fetchRow;
                return new class($parent, $row) extends PDOStatement {
                    /** @param array<string, mixed>|null $row */
                    public function __construct(private object $parent, private ?array $row) {}

                    public function execute(?array $params = null): bool
                    {
                        $this->parent->lastParams = $params ?? [];
                        return true;
                    }

                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        return $this->row ?? false;
                    }
                };
            }
        };
    }

    /**
     * @param array<int, array<string, mixed>> $initial
     */
    private function createInMemoryUserRepo(array $initial = []): UserRepository
    {
        $pdo = $this->createSpyPdo(null);
        return new class($pdo, $initial) extends UserRepository {
            /** @param array<int, array<string, mixed>> $store */
            public function __construct(PDO $pdo, private array $store)
            {
                parent::__construct($pdo);
            }

            public function findUiPreferencesById(int $userId): array
            {
                return $this->store[$userId] ?? [];
            }

            public function updateUiPreferences(int $userId, array $preferences, ?DateTimeImmutable $nowUtc = null): void
            {
                if ($preferences === []) {
                    unset($this->store[$userId]);
                    return;
                }
                $this->store[$userId] = $preferences;
            }
        };
    }

    private function fixedClock(): ClockInterface
    {
        return new class() implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-11 14:30:00', new DateTimeZone('UTC'));
            }
        };
    }

    private function assertTrue(bool $cond, string $msg): void
    {
        $this->assertions++;
        if (!$cond) {
            throw new RuntimeException('Assertion failed (assertTrue): ' . $msg);
        }
    }

    private function assertFalse(bool $cond, string $msg): void
    {
        $this->assertions++;
        if ($cond) {
            throw new RuntimeException('Assertion failed (assertFalse): ' . $msg);
        }
    }

    private function assertNull(mixed $val, string $msg): void
    {
        $this->assertions++;
        if ($val !== null) {
            throw new RuntimeException('Assertion failed (assertNull): ' . $msg);
        }
    }

    private function assertEquals(mixed $expected, mixed $actual, string $msg = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                'Assertion failed (assertEquals): ' . $msg
                . ' | Expected: ' . json_encode($expected)
                . ' | Actual: ' . json_encode($actual)
            );
        }
    }
}
