<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Irm\AccessRequestController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Request;
use App\Core\Response;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RequestEntitlementDto;
use App\Enums\ApprovalStatus;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\Impact;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmRiskLevel;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\IrmEntitlement;
use App\Models\IrmUserEntitlement;
use App\Models\OrgPosition;
use App\Models\ServiceCatalogItem;
use App\Models\User;
use App\Models\UserPosition;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\IrmService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Tests für F-104: Empfänger-geführte Schrittfolge unter `/irm/request`,
 * dynamische Bestandsfilterung (Stellen & Einzelpersonen), JSON-Endpunkt
 * `GET /irm/request/recipient-entitlements` und Fail-Closed-Duplikatsschutz.
 */
final class IrmRequestRecipientFirstFilteringTest
{
    private string $rootDir;
    private int $assertions = 0;
    private DateTimeImmutable $now;
    private ClockInterface $clock;

    public function __construct()
    {
        if (getenv('APP_ENV') === false && !isset($_ENV['APP_ENV'])) {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = 'testing';
        }
        $this->rootDir = dirname(__DIR__, 2);
        $this->now = new DateTimeImmutable('2026-12-23 15:00:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };
    }

    public function runAll(): void
    {
        $this->testRepositoryPendingPositionAndUserStatusQueries();
        $this->testServiceRecipientEntitlementStatusesAndFailClosedDuplicateChecks();
        $this->testControllerRecipientEntitlementsJsonEndpoint();
        $this->testViewOrderRoutesJsAndI18nStructure();

        echo "✅ [OK] IrmRequestRecipientFirstFilteringTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                'Assertion failed: %s (expected %s, got %s)',
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    /**
     * @param list<string|null> $customFieldRows
     */
    private function createQueryCapturingPdo(array $customFieldRows): object
    {
        return new class($customFieldRows) extends PDO {
            public string $lastSql = '';
            /** @var array<string, mixed> */
            public array $lastParams = [];
            public bool $inTx = false;

            /** @param list<string|null> $rows */
            public function __construct(private array $rows) {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $this->lastSql = $query;
                $pdoRef = $this;
                $rows = $this->rows;

                return new class($pdoRef, $rows) extends PDOStatement {
                    /** @param list<string|null> $rows */
                    public function __construct(private object $pdoRef, private array $rows) {}
                    public function execute(?array $params = null): bool
                    {
                        $this->pdoRef->lastParams = $params ?? [];
                        return true;
                    }
                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        return $this->rows;
                    }
                };
            }
        };
    }

    private function testRepositoryPendingPositionAndUserStatusQueries(): void
    {
        $rows = [
            json_encode(['recipient_type' => 'position', 'target_position_id' => 1, 'entitlement_id' => 102]),
            json_encode(['recipient_type' => 'position', 'target_position_id' => 1, 'entitlement_id' => 102]), // Duplikat deduplizieren
            json_encode(['recipient_type' => 'position', 'target_position_id' => 1, 'entitlement_id' => 105]),
            json_encode(['recipient_type' => 'position', 'target_position_id' => 2, 'entitlement_id' => 109]), // andere Stelle
            json_encode(['recipient_type' => 'user', 'target_user_id' => 10, 'entitlement_id' => 101]),       // Personen-Antrag
            'not-valid-json',
            '',
            null,
        ];

        $pdo = $this->createQueryCapturingPdo($rows);
        $repo = new IrmRepository($pdo);

        $pendingPos1 = $repo->findPendingPositionEntitlementIds(1);
        $this->assertSame([102, 105], $pendingPos1, 'Nur gültige, deduplizierte offene Stellenanträge für Stelle 1 ermittelt');
        $this->assertSame([109], $repo->findPendingPositionEntitlementIds(2), 'Stelle 2 sauber von Stelle 1 isoliert');
        $this->assertSame([], $repo->findPendingPositionEntitlementIds(0), 'Ungültige Positions-ID liefert leere Liste');

        // Portabilitäts- und Ablehnungs-Ausschluss-Invarianten im SQL verifizieren
        $this->assert(str_contains($pdo->lastSql, "ESCAPE '!'"), 'LIKE-Präfix nutzt Multi-DBMS-portables ESCAPE !');
        $this->assert(str_contains($pdo->lastSql, "NOT IN ('resolved', 'closed')"), 'Geschlossene/gelöste Tickets werden ausgeschlossen');
        $this->assert(str_contains($pdo->lastSql, "ta_pending.status = 'pending'"), 'Erfordert mindestens eine offene Genehmigungsstufe');
        $this->assert(str_contains($pdo->lastSql, "NOT EXISTS") && str_contains($pdo->lastSql, "ta_rejected.status = 'rejected'"), 'Abgelehnte Anträge werden ausgeschlossen (auch bei noch offener Folgestufe)');
        $this->assert(!str_contains(strtoupper($pdo->lastSql), 'JSON_EXTRACT'), 'Kein dialektspezifisches JSON_EXTRACT im SQL');
        $this->assertSame([':prefix' => 'IRM#%'], $pdo->lastParams, 'Prepared Parameter :prefix exakt gebunden');

        // Benutzer-Berechtigungen: active + pending_provisioning sperren; revoked/expired/pending_revocation bleiben frei;
        // active hat Vorrang vor pending_provisioning bei Doppelzeilen.
        $makeUe = fn(int $id, int $entId, IrmEntitlementStatus $status): IrmUserEntitlement => new IrmUserEntitlement(
            id: $id, userId: 10, entitlementId: $entId, assignmentType: IrmAssignmentType::DIRECT_EXCEPTION,
            sourcePositionId: null, ticketId: null, status: $status, validFrom: '2026-01-01', validUntil: null,
            lastCertifiedAt: null, lastCertifiedBy: null, createdAt: $this->now, updatedAt: $this->now
        );
        $userEntRepo = new class($pdo, [
            $makeUe(1, 101, IrmEntitlementStatus::PENDING_PROVISIONING),
            $makeUe(2, 101, IrmEntitlementStatus::ACTIVE),
            $makeUe(3, 102, IrmEntitlementStatus::PENDING_PROVISIONING),
            $makeUe(4, 103, IrmEntitlementStatus::REVOKED),
            $makeUe(5, 104, IrmEntitlementStatus::EXPIRED),
            $makeUe(6, 105, IrmEntitlementStatus::PENDING_REVOCATION),
        ]) extends IrmRepository {
            /** @param list<IrmUserEntitlement> $items */
            public function __construct(PDO $pdo, private array $items) { parent::__construct($pdo); }
            public function findUserEntitlements(int $userId, ?IrmEntitlementStatus $status = null): array { return $userId === 10 ? $this->items : []; }
        };

        $userStatuses = $userEntRepo->findActiveOrPendingEntitlementStatusesForUser(10);
        $this->assertSame([101 => 'active', 102 => 'pending'], $userStatuses, 'Nur active (mit Vorrang) und pending_provisioning als vergeben/beantragt gemeldet');
        $this->assertSame([], $userEntRepo->findActiveOrPendingEntitlementStatusesForUser(0), 'Ungültige User-ID liefert leere Map');
    }

    private function testServiceRecipientEntitlementStatusesAndFailClosedDuplicateChecks(): void
    {
        $pdo = $this->createQueryCapturingPdo([]);

        $activePos = new OrgPosition(
            id: 5, name: 'Buchhaltung', code: 'POS-FIN', description: null, department: 'Finanzen',
            supervisorPositionId: null, isActive: true, createdAt: $this->now, updatedAt: $this->now
        );
        $inactivePos = new OrgPosition(
            id: 6, name: 'Archiviert', code: 'POS-OLD', description: null, department: null,
            supervisorPositionId: null, isActive: false, createdAt: $this->now, updatedAt: $this->now
        );
        $user = new User(
            id: 12, roleId: 5, role: UserRole::REQUESTER, roleName: 'Melder', username: 'erika',
            email: 'erika@example.org', passwordHash: '', firstName: 'Erika', lastName: 'Muster',
            department: 'Finanzen', phone: null, isActive: true, isAnonymized: false, anonymizedAt: null,
            failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
            createdAt: $this->now, updatedAt: $this->now
        );
        $ci = new ConfigurationItem(
            id: 20, ciNumber: 'CI-SAP', name: 'SAP ERP', type: CiType::SOFTWARE, status: CiStatus::OPERATIONAL,
            ownerId: 99, ownerName: 'Max Fachverantwortlicher', location: null, ipAddress: null, attributes: null,
            createdAt: $this->now, updatedAt: $this->now, businessOwnerId: 99
        );

        $makeEnt = fn(int $id, string $name, string $ident): IrmEntitlement => new IrmEntitlement(
            id: $id, ciId: 20, name: $name, identifier: $ident, description: null,
            riskLevel: IrmRiskLevel::MEDIUM, isAutoProvisionable: false,
            provisioningType: IrmProvisioningType::MANUAL_TICKET, provisioningTarget: null,
            isActive: true, createdAt: $this->now, updatedAt: $this->now, ciName: 'SAP ERP'
        );
        $entitlements = [
            201 => $makeEnt(201, 'SAP Lesen', 'SAP_READ'),
            202 => $makeEnt(202, 'SAP Buchen', 'SAP_POST'),
            203 => $makeEnt(203, 'SAP Export', 'SAP_EXP'),
            204 => $makeEnt(204, 'SAP Archiv', 'SAP_ARC'),
        ];

        $userEntitlements = [
            new IrmUserEntitlement(
                id: 1, userId: 12, entitlementId: 201, assignmentType: IrmAssignmentType::POSITION_BASED,
                sourcePositionId: 5, ticketId: null, status: IrmEntitlementStatus::ACTIVE,
                validFrom: '2026-01-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null,
                createdAt: $this->now, updatedAt: $this->now
            ),
            new IrmUserEntitlement(
                id: 2, userId: 12, entitlementId: 202, assignmentType: IrmAssignmentType::DIRECT_EXCEPTION,
                sourcePositionId: null, ticketId: 90, status: IrmEntitlementStatus::PENDING_PROVISIONING,
                validFrom: '2026-12-20', validUntil: '2027-01-31', lastCertifiedAt: null, lastCertifiedBy: null,
                createdAt: $this->now, updatedAt: $this->now
            ),
            new IrmUserEntitlement(
                id: 3, userId: 12, entitlementId: 203, assignmentType: IrmAssignmentType::DIRECT_EXCEPTION,
                sourcePositionId: null, ticketId: 80, status: IrmEntitlementStatus::EXPIRED,
                validFrom: '2025-01-01', validUntil: '2025-12-31', lastCertifiedAt: null, lastCertifiedBy: null,
                createdAt: $this->now, updatedAt: $this->now
            ),
            new IrmUserEntitlement(
                id: 4, userId: 12, entitlementId: 204, assignmentType: IrmAssignmentType::DIRECT_EXCEPTION,
                sourcePositionId: null, ticketId: 81, status: IrmEntitlementStatus::REVOKED,
                validFrom: '2025-01-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null,
                createdAt: $this->now, updatedAt: $this->now
            ),
        ];

        $irmRepo = new class($pdo, [5 => $activePos, 6 => $inactivePos], $entitlements, $userEntitlements) extends IrmRepository {
            public int $insertedUserEntitlements = 0;
            public function __construct(
                PDO $pdo,
                private array $positions,
                private array $ents,
                private array $userEnts
            ) {
                parent::__construct($pdo);
            }
            public function findPositionById(int $id): ?OrgPosition { return $this->positions[$id] ?? null; }
            public function findEntitlementById(int $id): ?IrmEntitlement { return $this->ents[$id] ?? null; }
            public function findEntitlementIdsForPosition(int $positionId): array { return $positionId === 5 ? [201] : []; }
            public function findPendingPositionEntitlementIds(int $positionId): array { return $positionId === 5 ? [201, 202] : []; }
            public function findUserEntitlements(int $userId, ?IrmEntitlementStatus $status = null): array { return $userId === 12 ? $this->userEnts : []; }
            public function findSupervisorUserForPosition(int $positionId): ?User { return null; }
            public function findSupervisorUserForUser(int $userId): ?User { return null; }
            public function findPrimaryPositionForUser(int $userId): ?UserPosition { return null; }
            public function findUsersByPosition(int $positionId, bool $onlyActive = true): array { return []; }
            public function insertUserEntitlement(
                int $userId, int $entitlementId, IrmAssignmentType $assignmentType, ?int $sourcePositionId,
                ?int $ticketId, IrmEntitlementStatus $status, string $validFrom, ?string $validUntil = null
            ): int {
                $this->insertedUserEntitlements++;
                return 500 + $this->insertedUserEntitlements;
            }
        };

        $cmdbRepo = new class($pdo, $ci) extends CmdbRepository {
            public function __construct(PDO $pdo, private ConfigurationItem $ci) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $id === 20 ? $this->ci : null; }
            public function linkTicketToAsset(int $ticketId, int $ciId, string $impactType = 'affected'): int { return 1; }
            public function insertApproval(
                int $ticketId, int $stepNumber, ?int $approverId, string $roleSlug,
                ApprovalStatus $status = ApprovalStatus::PENDING,
                string $approverSource = 'role', ?int $deputyUserId = null, ?int $positionId = null,
                ?int $customGroupId = null, ?string $ldapGroupName = null
            ): int { return 1; }
        };

        $ticketRepo = new class($pdo) extends TicketRepository {
            public int $nextId = 1;
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function findCatalogItemBySlug(string $slug): ?ServiceCatalogItem { return null; }
            public function insertTicket(
                string $ticketNumber, TicketType $type, ?int $catalogItemId, int $requesterId, ?int $assignedAgentId,
                string $title, string $description, string $category, TicketStatus $status, Impact $impact,
                Urgency $urgency, Priority $priority, ?array $customFields, DateTimeImmutable $nowUtc,
                int $serviceCenterId = 1, ?int $affectedCiId = null, ?int $problemId = null
            ): int { return $this->nextId++; }
            public function nextTicketNumber(string $prefix, DateTimeImmutable $nowUtc): string { return 'IRM#2026-12-23-099'; }
            public function updateTicketNumber(int $ticketId, string $ticketNumber): void {}
        };

        $userRepo = new class($pdo, $user) extends UserRepository {
            public function __construct(PDO $pdo, private User $user) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $id === 12 ? $this->user : null; }
        };

        $auditRepo = new class($pdo) extends AuditLogRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        };

        $service = new IrmService(
            pdo:              $pdo,
            irmRepository:    $irmRepo,
            ticketRepository: $ticketRepo,
            cmdbRepository:   $cmdbRepo,
            userRepository:   $userRepo,
            auditLogger:      new AuditLoggerService($auditRepo, $this->clock),
            clock:            $this->clock,
        );

        // 1. getRecipientEntitlementStatuses für Stelle: Sollkonzept (201) hat Vorrang vor pending (201), 202 ist pending
        $posStatuses = $service->getRecipientEntitlementStatuses('position', 5);
        $this->assertSame([201 => 'soll', 202 => 'pending'], $posStatuses, 'Stellenstatus kombiniert Sollkonzept (Vorrang) und offenen Antrag');

        // 2. getRecipientEntitlementStatuses für Einzelperson: 201 active, 202 pending, 203/204 (expired/revoked) frei
        $usrStatuses = $service->getRecipientEntitlementStatuses('user', 12);
        $this->assertSame([201 => 'active', 202 => 'pending'], $usrStatuses, 'Personenstatus enthält nur active und pending_provisioning');

        // 3. Ungültiger Typ, inaktive Stelle und unbekannter Benutzer werfen erwartete Exceptions
        $invalidTypeThrew = false;
        try {
            $service->getRecipientEntitlementStatuses('group', 5);
        } catch (ValidationException) {
            $invalidTypeThrew = true;
        }
        $this->assert($invalidTypeThrew, 'Ungültiger Empfängertyp wirft ValidationException');

        $inactivePosThrew = false;
        try {
            $service->getRecipientEntitlementStatuses('position', 6);
        } catch (NotFoundException) {
            $inactivePosThrew = true;
        }
        $this->assert($inactivePosThrew, 'Inaktive Stelle wirft NotFoundException');

        $missingUserThrew = false;
        try {
            $service->getRecipientEntitlementStatuses('user', 999);
        } catch (NotFoundException) {
            $missingUserThrew = true;
        }
        $this->assert($missingUserThrew, 'Unbekannter Benutzer wirft NotFoundException');

        // 4. Fail-Closed Backend-Duplikatsprüfung für Stellen: Sollkonzept (201) & offener Antrag (202) abgewiesen
        $posSollRejected = false;
        try {
            $service->requestEntitlement(new RequestEntitlementDto(
                requesterId: 12, targetUserId: null, ciId: 20, entitlementId: 201,
                justification: 'Test Sollkonzept-Duplikat', targetPositionId: 5, recipientType: 'position'
            ));
        } catch (ValidationException $e) {
            $posSollRejected = str_contains($e->getMessage(), 'Sollkonzept') || str_contains($e->getMessage(), 'blueprint');
        }
        $this->assert($posSollRejected, 'Backend lehnt Stellenantrag für bereits im Sollkonzept enthaltenes Recht ab');

        $posPendingRejected = false;
        try {
            $service->requestEntitlement(new RequestEntitlementDto(
                requesterId: 12, targetUserId: null, ciId: 20, entitlementId: 202,
                justification: 'Test laufender Stellenantrag', targetPositionId: 5, recipientType: 'position'
            ));
        } catch (ValidationException $e) {
            $posPendingRejected = str_contains($e->getMessage(), 'offener Berechtigungsantrag') || str_contains($e->getMessage(), 'already pending');
        }
        $this->assert($posPendingRejected, 'Backend lehnt Stellenantrag bei bereits laufendem offenem Antrag ab');

        // 5. Fail-Closed Backend-Duplikatsprüfung für Einzelperson: active (201) & pending_provisioning (202) abgewiesen
        $userActiveRejected = false;
        try {
            $service->requestEntitlement(new RequestEntitlementDto(
                requesterId: 12, targetUserId: 12, ciId: 20, entitlementId: 201,
                justification: 'Fachliche Begründung', recipientType: 'user',
                exceptionJustification: 'Ausführliche Ausnahmebegründung für Sonderrecht'
            ));
        } catch (ValidationException $e) {
            $userActiveRejected = str_contains($e->getMessage(), 'bereits aktiv') || str_contains($e->getMessage(), 'already holds');
        }
        $this->assert($userActiveRejected, 'Backend lehnt Personen-Antrag für bereits aktives Recht ab');

        $userPendingRejected = false;
        try {
            $service->requestEntitlement(new RequestEntitlementDto(
                requesterId: 12, targetUserId: 12, ciId: 20, entitlementId: 202,
                justification: 'Fachliche Begründung', recipientType: 'user',
                exceptionJustification: 'Ausführliche Ausnahmebegründung für Sonderrecht'
            ));
        } catch (ValidationException $e) {
            $userPendingRejected = str_contains($e->getMessage(), 'bereits beantragt') || str_contains($e->getMessage(), 'already requested');
        }
        $this->assert($userPendingRejected, 'Backend lehnt Personen-Antrag für bereits beantragtes Recht (pending_provisioning) ab');

        // 6. Abgelaufenes (203) und entzogenes (204) Recht bleiben für Einzelperson wieder beantragbar
        $resExpired = $service->requestEntitlement(new RequestEntitlementDto(
            requesterId: 12, targetUserId: 12, ciId: 20, entitlementId: 203,
            justification: 'Erneuter Bedarf nach Ablauf', recipientType: 'user',
            exceptionJustification: 'Verlängerung bzw. Neubeantragung nach Ablauf des Sonderprojekts'
        ));
        $this->assert($resExpired['ticket_id'] > 0, 'Abgelaufenes Recht (expired) kann erneut beantragt werden');

        $resRevoked = $service->requestEntitlement(new RequestEntitlementDto(
            requesterId: 12, targetUserId: 12, ciId: 20, entitlementId: 204,
            justification: 'Erneuter Bedarf nach Entzug', recipientType: 'user',
            exceptionJustification: 'Neubeantragung nach Rückkehr aus Elternzeit / Projektwechsel'
        ));
        $this->assert($resRevoked['ticket_id'] > 0, 'Entzogenes Recht (revoked) kann erneut beantragt werden');
    }

    private function testControllerRecipientEntitlementsJsonEndpoint(): void
    {
        $pdo = $this->createQueryCapturingPdo([]);
        $pos10 = new OrgPosition(10, 'IT Support', 'POS-IT', null, 'IT', null, true, $this->now, $this->now);
        $pos11 = new OrgPosition(11, 'Leere Stelle', 'POS-EMPTY', null, 'IT', null, true, $this->now, $this->now);
        $user7 = new User(
            id: 7, roleId: 5, role: UserRole::REQUESTER, roleName: 'Melder', username: 'max',
            email: 'max@example.org', passwordHash: '', firstName: 'Max', lastName: 'Mustermann',
            department: 'IT', phone: null, isActive: true, isAnonymized: false, anonymizedAt: null,
            failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
            createdAt: $this->now, updatedAt: $this->now
        );

        $ueActive = new IrmUserEntitlement(
            id: 1, userId: 7, entitlementId: 401, assignmentType: IrmAssignmentType::POSITION_BASED,
            sourcePositionId: 10, ticketId: null, status: IrmEntitlementStatus::ACTIVE,
            validFrom: '2026-01-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null,
            createdAt: $this->now, updatedAt: $this->now
        );

        $irmRepo = new class($pdo, [10 => $pos10, 11 => $pos11], [$ueActive]) extends IrmRepository {
            public function __construct(PDO $pdo, private array $positions, private array $userEnts) { parent::__construct($pdo); }
            public function findPositionById(int $id): ?OrgPosition { return $this->positions[$id] ?? null; }
            public function findEntitlementIdsForPosition(int $positionId): array { return $positionId === 10 ? [301] : []; }
            public function findPendingPositionEntitlementIds(int $positionId): array { return $positionId === 10 ? [302] : []; }
            public function findUserEntitlements(int $userId, ?IrmEntitlementStatus $status = null): array { return $userId === 7 ? $this->userEnts : []; }
        };

        $userRepo = new class($pdo, $user7) extends UserRepository {
            public function __construct(PDO $pdo, private User $user) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $id === 7 ? $this->user : null; }
        };
        $cmdbRepo = new CmdbRepository($pdo);
        $ticketRepo = new TicketRepository($pdo);
        $auditRepo = new AuditLogRepository($pdo);

        $irmService = new IrmService(
            pdo:              $pdo,
            irmRepository:    $irmRepo,
            ticketRepository: $ticketRepo,
            cmdbRepository:   $cmdbRepo,
            userRepository:   $userRepo,
            auditLogger:      new AuditLoggerService($auditRepo, $this->clock),
            clock:            $this->clock,
        );

        $controller = new AccessRequestController($irmService, $irmRepo, $cmdbRepo, $userRepo);

        $captureJson = static function (callable $fn): array {
            $captured = null;
            $prev = Response::$jsonHandler;
            Response::$jsonHandler = static function (array $payload, int $status) use (&$captured): never {
                $captured = ['status' => $status, 'payload' => $payload];
                throw new RuntimeException('__JSON_CAPTURED__');
            };
            try {
                $fn();
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== '__JSON_CAPTURED__') {
                    Response::$jsonHandler = $prev;
                    throw $e;
                }
            }
            Response::$jsonHandler = $prev;
            return $captured ?? ['status' => 0, 'payload' => []];
        };

        $prevSession = $_SESSION ?? [];
        $prevGet = $_GET;
        $prevPost = $_POST;
        $prevServer = $_SERVER;
        $_SESSION = [];
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/irm/request/recipient-entitlements';

        $runEndpoint = static function (array $query) use ($controller, $captureJson): array {
            $_GET = $query;
            return $captureJson(static function () use ($controller): void {
                $controller->recipientEntitlements(new Request());
            });
        };

        try {
            // 1. Nicht angemeldet -> HTTP 403
            $resUnauth = $runEndpoint(['recipient_type' => 'position', 'recipient_id' => '10']);
            $this->assertSame(403, $resUnauth['status'], 'Ohne Login liefert JSON-Endpunkt HTTP 403');
            $this->assertSame(false, $resUnauth['payload']['success'] ?? null, 'Envelope success=false bei 403');

            // 2. Ungültige Parameter -> HTTP 400 (berechtigter IRM-Admin / Administrator)
            $_SESSION['user_id'] = 1;
            $_SESSION['role_slug'] = 'admin';
            $resBadParam = $runEndpoint(['recipient_type' => 'invalid', 'recipient_id' => '10']);
            $this->assertSame(400, $resBadParam['status'], 'Ungültiger recipient_type liefert HTTP 400');

            // 3. Unbekannte Stelle -> HTTP 404
            $resNotFound = $runEndpoint(['recipient_type' => 'position', 'recipient_id' => '999']);
            $this->assertSame(404, $resNotFound['status'], 'Nicht vorhandene Stelle liefert HTTP 404');

            // 4. Gültige Stelle mit Sollkonzept + offenem Antrag -> HTTP 200 mit JSON-Objekt {"302":"pending","301":"soll"}
            $resOk = $runEndpoint(['recipient_type' => 'position', 'recipient_id' => '10']);
            $this->assertSame(200, $resOk['status'], 'Gültige Stelle liefert HTTP 200');
            $this->assertSame(true, $resOk['payload']['success'] ?? null, 'Envelope success=true bei HTTP 200');
            $decodedOk = json_decode((string) json_encode($resOk['payload']['data']['entitlement_statuses']), true);
            $this->assertSame(['302' => 'pending', '301' => 'soll'], $decodedOk, 'Stellen-Statusmap enthält soll und pending');

            // 5. Gültiger Benutzer -> HTTP 200 mit JSON-Objekt {"401":"active"}
            $resUser = $runEndpoint(['recipient_type' => 'user', 'recipient_id' => '7']);
            $this->assertSame(200, $resUser['status'], 'Gültiger Benutzer liefert HTTP 200');
            $this->assertSame('{"401":"active"}', json_encode($resUser['payload']['data']['entitlement_statuses']), 'Benutzer-Statusmap als JSON-Objekt serialisiert');

            // 6. Gültige Stelle ohne Rechte -> leeres JSON-Objekt {} statt []
            $resEmpty = $runEndpoint(['recipient_type' => 'position', 'recipient_id' => '11']);
            $this->assertSame(200, $resEmpty['status'], 'Leere Stelle liefert HTTP 200');
            $encodedEmpty = json_encode($resEmpty['payload']['data']['entitlement_statuses']);
            $this->assertSame('{}', $encodedEmpty, 'Leere entitlement_statuses werden als {} statt [] serialisiert');
        } finally {
            $_SESSION = $prevSession;
            $_GET = $prevGet;
            $_POST = $prevPost;
            $_SERVER = $prevServer;
        }
    }

    private function testViewOrderRoutesJsAndI18nStructure(): void
    {
        $routesSrc = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $viewSrc = (string) file_get_contents($this->rootDir . '/views/irm/request_index.php');
        $jsSrc = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/irm.js');

        // Route registriert mit can:irm.catalog.request und module:irm
        $this->assert(
            str_contains($routesSrc, "'/irm/request/recipient-entitlements'")
            && str_contains($routesSrc, "'recipientEntitlements'"),
            'Route GET /irm/request/recipient-entitlements ist in routes.php registriert'
        );

        // Exakte Schrittreihenfolge in views/irm/request_index.php: 1. Empfänger -> 2. CI -> 3. Berechtigung -> 4. Gültigkeit -> 5. Fachliche Begründung -> Sonderrechts-Begründung
        $posRecipient = strpos($viewSrc, "irm.request.step_recipient");
        $posCi = strpos($viewSrc, "irm.request.step_ci");
        $posEnt = strpos($viewSrc, "irm.request.step_entitlement");
        $posValidity = strpos($viewSrc, "irm.request.step_validity");
        $posJustification = strpos($viewSrc, "irm.request.step_justification");
        $posException = strpos($viewSrc, 'id="exception_justification_wrapper"');

        $this->assert(
            $posRecipient !== false && $posCi !== false && $posEnt !== false
            && $posValidity !== false && $posJustification !== false && $posException !== false,
            'Alle 5 Schritte und das Sonderrechts-Begründungsfeld sind in request_index.php vorhanden'
        );
        $this->assert(
            $posRecipient < $posCi && $posCi < $posEnt && $posEnt < $posValidity && $posValidity < $posJustification && $posJustification < $posException,
            'Schrittreihenfolge in request_index.php entspricht exakt 1. Empfänger -> 2. Anwendung -> 3. Berechtigung -> 4. Gültigkeit -> 5. Begründung + Sonderrechts-Begründung'
        );
        $this->assert(
            str_contains($viewSrc, 'data-recipient-endpoint="/irm/request/recipient-entitlements"')
            && str_contains($viewSrc, 'data-cis="')
            && str_contains($viewSrc, 'data-initial-ci-id="'),
            'request_index.php übermittelt Endpunkt, CI-Metadaten und initiale ci_id über data-Attribute'
        );
        $this->assert(
            str_contains($viewSrc, 'id="ci_id" name="ci_id" class="form-control" data-searchable="true" required disabled'),
            'Schritt 2 (ci_id) startet initial disabled bis ein Empfänger gewählt ist'
        );

        // JS nutzt apiRequest, AbortController und optgroup-Gruppierung
        $this->assert(str_contains($jsSrc, "import { apiRequest } from './api.js';"), 'irm.js importiert apiRequest');
        $this->assert(str_contains($jsSrc, 'new AbortController()'), 'irm.js verhindert Race-Conditions per AbortController');
        $this->assert(str_contains($jsSrc, "document.createElement('optgroup')"), 'irm.js trennt verfügbare und vergebene/beantragte Einträge via optgroup');
    }
}
