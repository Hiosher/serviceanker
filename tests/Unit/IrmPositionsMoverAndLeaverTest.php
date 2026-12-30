<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Irm\PositionController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\DTOs\AssignUserPositionDto;
use App\DTOs\EndUserPositionDto;
use App\DTOs\MoveUserPositionDto;
use App\DTOs\ProcessUserDepartureDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\IrmRiskLevel;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\HttpRedirectException;
use App\Exceptions\ValidationException;
use App\Models\IrmUserEntitlement;
use App\Models\OrgPosition;
use App\Models\User;
use App\Models\UserPosition;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\RoleRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\IrmService;
use App\Services\ModuleManagementService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit- & Integrations-Tests für F-103:
 * IRM-JML-Lebenszyklus in der Stellenverwaltung (Mover, Stellenbeendigung & Leaver)
 * inkl. inklusiver `valid_until >= today`-Tagessemantik, Sicherheits-/Lockout-/Demo-Guards,
 * Controller-Endpunkten, Fallback-Modus (IRM deaktiviert) und View-Rendering.
 */
final class IrmPositionsMoverAndLeaverTest
{
    private int $assertions = 0;
    private PDO $pdo;
    private ClockInterface $clock;

    public function __construct()
    {
        if (getenv('APP_ENV') === false && !isset($_ENV['APP_ENV'])) {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = 'testing';
        }

        $this->pdo = new class extends PDO {
            private bool $inTx = false;
            public function __construct() {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }
        };

        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-23 12:00:00', new DateTimeZone('UTC'));
            }
        };
    }

    public function runAll(): void
    {
        $this->testInclusiveValidUntilJoinMoverEndAndLeaverSameDaySemantics();
        $this->testValidationGuardsForJoinMoverEndAndLeaver();
        $this->testLeaverSecurityAndLockoutAndDemoGuards();
        $this->testPositionControllerEndpointsAndFallbackMode();
        $this->testViewsRenderJmlControlsAndHideForRevisor();
        $this->testRoutesRepositorySqlAndJsModuleWiring();

        echo "✅ [OK] IrmPositionsMoverAndLeaverTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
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
     * Erstellt konsistente In-Memory-Repositories mit exakter Abbildung der SQL-Semantik
     * (`valid_until IS NULL OR valid_until >= today`, `u.is_active = 1`, `uq_user_pos_period`).
     *
     * @return array{service: IrmService, irmRepo: IrmRepository, userRepo: UserRepository, state: object}
     */
    private function createHarness(): array
    {
        $now = $this->clock->now();
        $state = new class {
            /** @var array<int, User> */
            public array $users = [];
            /** @var array<int, list<string>> */
            public array $rolePermissions = [];
            /** @var array<int, OrgPosition> */
            public array $positions = [];
            /** @var array<int, list<int>> */
            public array $positionEntitlements = [];
            /** @var list<UserPosition> */
            public array $userPositions = [];
            /** @var array<int, IrmUserEntitlement> */
            public array $userEntitlements = [];
            /** @var list<array{id: int, ue_id: int, action: string}> */
            public array $queue = [];
            /** @var list<RecordAuditLogDto> */
            public array $audits = [];
            public int $nextUpId = 1;
            public int $nextUeId = 1;
            public int $nextQueueId = 1;
        };

        $state->rolePermissions = [
            1 => ['irm.positions.manage', 'user.manage', 'role.manage'],
            2 => ['irm.catalog.request'],
            3 => ['irm.audit.view'],
            4 => ['approval.override'], // 4AP-Berechtigung in Custom-Rolle
            5 => ['irm.positions.manage', 'user.manage'],
        ];

        $state->users = [
            1  => new User(1, 1, UserRole::ADMIN, 'Admin', 'admin1', 'admin1@example.com', 'h', 'System', 'Admin One', 'IT', null, true, false, null, 0, null, null, $now, $now, roleSlug: 'admin'),
            2  => new User(2, 1, UserRole::ADMIN, 'Admin', 'admin2', 'admin2@example.com', 'h', 'System', 'Admin Two', 'IT', null, true, false, null, 0, null, null, $now, $now, roleSlug: 'admin'),
            10 => new User(10, 2, UserRole::REQUESTER, 'Requester', 'anna.wechsler', 'anna@example.com', 'h', 'Anna', 'Wechsler', 'Support', null, true, false, null, 0, null, null, $now, $now, roleSlug: 'requester'),
            11 => new User(11, 3, UserRole::REVISOR, 'Revisor', 'eva.revisor', 'eva@example.com', 'h', 'Eva', 'Revisor', 'Revision', null, true, false, null, 0, null, null, $now, $now, roleSlug: 'revisor'),
            12 => new User(12, 4, UserRole::TEAMLEAD, 'Custom 4AP', 'karl.fourap', 'karl@example.com', 'h', 'Karl', 'FourAP', 'Compliance', null, true, false, null, 0, null, null, $now, $now, roleSlug: 'custom_4ap'),
            13 => new User(13, 5, UserRole::AGENT, 'HR Manager', 'hannah.hr', 'hannah@example.com', 'h', 'Hannah', 'Personal', 'HR', null, true, false, null, 0, null, null, $now, $now, roleSlug: 'hr_manager'),
            14 => new User(14, 2, UserRole::REQUESTER, 'Requester', 'inactive.user', 'inactive@example.com', 'h', 'Inaktiv', 'Alt', 'Alt', null, false, false, null, 0, null, null, $now, $now, roleSlug: 'requester'),
            15 => new User(15, 2, UserRole::REQUESTER, 'Requester', 'requester', 'requester@example.com', 'h', 'Demo', 'Requester', 'Vertrieb', null, true, false, null, 0, null, null, $now, $now, roleSlug: 'requester'),
        ];

        $state->positions = [
            100 => new OrgPosition(100, 'Junior Support', 'POS-SUP-01', null, 'Support', null, true, $now, $now),
            200 => new OrgPosition(200, 'DevOps Engineer', 'POS-DEV-01', null, 'DevOps', null, true, $now, $now),
            300 => new OrgPosition(300, 'Stellv. Datenschutz', 'POS-DSB-02', null, 'Compliance', null, true, $now, $now),
            400 => new OrgPosition(400, 'Archivierte Stelle', 'POS-OLD-01', null, 'Archiv', null, false, $now, $now),
        ];

        $state->positionEntitlements = [
            100 => [1, 2], // Helpdesk Tool, Confluence Wiki
            200 => [2, 3], // Confluence Wiki, Kubernetes Admin
            300 => [4],    // DSB Portal
        ];

        $clock = $this->clock;

        $userRepo = new class($this->pdo, $state) extends UserRepository {
            public function __construct(PDO $pdo, private object $s) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->s->users[$id] ?? null; }
            public function findAll(): array { return array_values($this->s->users); }
            public function countActiveAdmins(): int {
                $cnt = 0;
                foreach ($this->s->users as $u) {
                    if ($u->isActive && ($u->isSystemAdmin() || $u->role === UserRole::ADMIN)) {
                        $cnt++;
                    }
                }
                return $cnt;
            }
            public function deactivateUser(int $userId, DateTimeImmutable $nowUtc): void {
                $u = $this->s->users[$userId] ?? null;
                if ($u === null) return;
                $this->s->users[$userId] = new User(
                    id: $u->id, roleId: $u->roleId, role: $u->role, roleName: $u->roleName,
                    username: $u->username, email: $u->email, passwordHash: $u->passwordHash,
                    firstName: $u->firstName, lastName: $u->lastName, department: $u->department,
                    phone: $u->phone, isActive: false, isAnonymized: $u->isAnonymized,
                    anonymizedAt: $u->anonymizedAt, failedLoginAttempts: $u->failedLoginAttempts,
                    lockedUntil: $u->lockedUntil, lastLoginAt: $u->lastLoginAt,
                    createdAt: $u->createdAt, updatedAt: $nowUtc, deactivatedAt: $nowUtc,
                    roleSlug: $u->roleSlug,
                );
            }
        };

        $roleRepo = new class($this->pdo, $state) extends RoleRepository {
            public function __construct(PDO $pdo, private object $s) { parent::__construct($pdo); }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return $this->s->rolePermissions[$roleId] ?? [];
            }
        };

        $irmRepo = new class($this->pdo, $state, $clock) extends IrmRepository {
            public function __construct(PDO $pdo, private object $s, private ClockInterface $clock) { parent::__construct($pdo); }

            private function countActiveHolders(int $positionId): int {
                $today = $this->clock->now()->format('Y-m-d');
                $userIds = [];
                foreach ($this->s->userPositions as $up) {
                    $u = $this->s->users[$up->userId] ?? null;
                    if (
                        $up->positionId === $positionId
                        && $u !== null && $u->isActive
                        && ($up->validUntil === null || $up->validUntil >= $today)
                    ) {
                        $userIds[$up->userId] = true;
                    }
                }
                return count($userIds);
            }

            public function findPositionById(int $id): ?OrgPosition {
                $p = $this->s->positions[$id] ?? null;
                if ($p === null) return null;
                return new OrgPosition(
                    id: $p->id, name: $p->name, code: $p->code, description: $p->description, department: $p->department,
                    supervisorPositionId: $p->supervisorPositionId, isActive: $p->isActive,
                    createdAt: $p->createdAt, updatedAt: $p->updatedAt,
                    supervisorPositionName: $p->supervisorPositionName,
                    assignedUsersCount: $this->countActiveHolders($p->id),
                );
            }

            public function findAllPositions(bool $onlyActive = false, ?int $limit = null, int $offset = 0): array {
                $out = [];
                foreach ($this->s->positions as $p) {
                    if ($onlyActive && !$p->isActive) continue;
                    $out[] = $this->findPositionById($p->id);
                }
                return $out;
            }

            public function findUserPositions(int $userId, bool $onlyActive = false): array {
                $today = $this->clock->now()->format('Y-m-d');
                $out = [];
                foreach ($this->s->userPositions as $up) {
                    if ($up->userId !== $userId) continue;
                    if ($onlyActive && !($up->validUntil === null || $up->validUntil >= $today)) {
                        continue;
                    }
                    $out[] = $up;
                }
                return $out;
            }

            public function findUsersByPosition(int $positionId, bool $onlyActive = true): array {
                $today = $this->clock->now()->format('Y-m-d');
                $out = [];
                foreach ($this->s->userPositions as $up) {
                    if ($up->positionId !== $positionId) continue;
                    $u = $this->s->users[$up->userId] ?? null;
                    if ($u === null) continue;
                    if ($onlyActive && (!$u->isActive || !($up->validUntil === null || $up->validUntil >= $today))) {
                        continue;
                    }
                    $out[] = new UserPosition(
                        $up->id, $up->userId, $up->positionId, $up->isPrimary,
                        $up->validFrom, $up->validUntil, $up->createdAt,
                        $up->positionName, $up->positionCode, $u->fullName(), $u->department,
                        $u->username, $u->isActive
                    );
                }
                return $out;
            }

            public function findAllActiveUserPositions(): array {
                $today = $this->clock->now()->format('Y-m-d');
                $out = [];
                foreach ($this->s->userPositions as $up) {
                    $u = $this->s->users[$up->userId] ?? null;
                    if ($u === null || !$u->isActive) continue;
                    if (!($up->validUntil === null || $up->validUntil >= $today)) continue;
                    $out[] = new UserPosition(
                        $up->id, $up->userId, $up->positionId, $up->isPrimary,
                        $up->validFrom, $up->validUntil, $up->createdAt,
                        $up->positionName, $up->positionCode, $u->fullName(), $u->department,
                        $u->username, $u->isActive
                    );
                }
                return $out;
            }

            public function assignUserToPosition(int $userId, int $positionId, bool $isPrimary, string $validFrom, ?string $validUntil = null): int {
                if ($isPrimary) {
                    foreach ($this->s->userPositions as $idx => $up) {
                        if ($up->userId === $userId) {
                            $this->s->userPositions[$idx] = new UserPosition(
                                $up->id, $up->userId, $up->positionId, false,
                                $up->validFrom, $up->validUntil, $up->createdAt,
                                $up->positionName, $up->positionCode, $up->userName, $up->department,
                                $up->username, $up->userIsActive
                            );
                        }
                    }
                }

                // Exakte Abbildung der neuen SQL-Prüfung (valid_from = exact OR valid_until IS NULL OR valid_until >= validFrom)
                foreach ($this->s->userPositions as $idx => $up) {
                    if (
                        $up->userId === $userId
                        && $up->positionId === $positionId
                        && ($up->validFrom === $validFrom || $up->validUntil === null || $up->validUntil >= $validFrom)
                    ) {
                        $this->s->userPositions[$idx] = new UserPosition(
                            $up->id, $up->userId, $up->positionId, $isPrimary,
                            $up->validFrom, $validUntil, $up->createdAt,
                            $up->positionName, $up->positionCode, $up->userName, $up->department,
                            $up->username, $up->userIsActive
                        );
                        return $up->id;
                    }
                }

                $pos = $this->s->positions[$positionId] ?? null;
                $u = $this->s->users[$userId] ?? null;
                $id = $this->s->nextUpId++;
                $this->s->userPositions[] = new UserPosition(
                    $id, $userId, $positionId, $isPrimary, $validFrom, $validUntil,
                    $this->clock->now(), $pos?->name, $pos?->code, $u?->fullName(), $u?->department,
                    $u?->username, $u?->isActive
                );
                return $id;
            }

            public function endUserPosition(int $userId, int $positionId, string $validUntilDate): void {
                foreach ($this->s->userPositions as $idx => $up) {
                    if (
                        $up->userId === $userId
                        && $up->positionId === $positionId
                        && ($up->validUntil === null || $up->validUntil > $validUntilDate)
                    ) {
                        $this->s->userPositions[$idx] = new UserPosition(
                            $up->id, $up->userId, $up->positionId, $up->isPrimary,
                            $up->validFrom, $validUntilDate, $up->createdAt,
                            $up->positionName, $up->positionCode, $up->userName, $up->department,
                            $up->username, $up->userIsActive
                        );
                    }
                }
            }

            public function endAllUserPositions(int $userId, string $validUntilDate): void {
                foreach ($this->s->userPositions as $idx => $up) {
                    if ($up->userId === $userId && ($up->validUntil === null || $up->validUntil > $validUntilDate)) {
                        $this->s->userPositions[$idx] = new UserPosition(
                            $up->id, $up->userId, $up->positionId, $up->isPrimary,
                            $up->validFrom, $validUntilDate, $up->createdAt,
                            $up->positionName, $up->positionCode, $up->userName, $up->department,
                            $up->username, $up->userIsActive
                        );
                    }
                }
            }

            public function findEntitlementIdsForPosition(int $positionId): array {
                return $this->s->positionEntitlements[$positionId] ?? [];
            }

            public function findEntitlementIdsForPositions(array $positionIds): array {
                $ids = [];
                foreach ($positionIds as $pid) {
                    $ids = array_merge($ids, $this->s->positionEntitlements[$pid] ?? []);
                }
                return array_values(array_unique($ids));
            }

            public function findUserEntitlements(int $userId, ?IrmEntitlementStatus $status = null): array {
                $out = [];
                foreach ($this->s->userEntitlements as $ue) {
                    if ($ue->userId !== $userId) continue;
                    if ($status !== null && $ue->status !== $status) continue;
                    $out[] = $ue;
                }
                return $out;
            }

            public function insertUserEntitlement(
                int $userId, int $entitlementId, IrmAssignmentType $assignmentType,
                ?int $sourcePositionId, ?int $ticketId, IrmEntitlementStatus $status,
                string $validFrom, ?string $validUntil = null
            ): int {
                $id = $this->s->nextUeId++;
                $this->s->userEntitlements[$id] = new IrmUserEntitlement(
                    id: $id, userId: $userId, entitlementId: $entitlementId,
                    assignmentType: $assignmentType, sourcePositionId: $sourcePositionId,
                    ticketId: $ticketId, status: $status, validFrom: $validFrom,
                    validUntil: $validUntil, lastCertifiedAt: null, lastCertifiedBy: null,
                    createdAt: $this->clock->now(), updatedAt: $this->clock->now(),
                    riskLevel: IrmRiskLevel::LOW, provisioningType: IrmProvisioningType::MANUAL_TICKET,
                );
                return $id;
            }

            public function updateUserEntitlementStatus(int $id, IrmEntitlementStatus $status): void {
                $ue = $this->s->userEntitlements[$id] ?? null;
                if ($ue === null) return;
                $this->s->userEntitlements[$id] = new IrmUserEntitlement(
                    id: $ue->id, userId: $ue->userId, entitlementId: $ue->entitlementId,
                    assignmentType: $ue->assignmentType, sourcePositionId: $ue->sourcePositionId,
                    ticketId: $ue->ticketId, status: $status, validFrom: $ue->validFrom,
                    validUntil: $ue->validUntil, lastCertifiedAt: $ue->lastCertifiedAt,
                    lastCertifiedBy: $ue->lastCertifiedBy, createdAt: $ue->createdAt,
                    updatedAt: $this->clock->now(), riskLevel: $ue->riskLevel,
                    provisioningType: $ue->provisioningType,
                );
            }

            public function insertQueueItem(
                int $userEntitlementId, IrmQueueAction $action,
                IrmQueueStatus $status = IrmQueueStatus::PENDING,
                ?int $requestedByUserId = null
            ): int {
                $id = $this->s->nextQueueId++;
                $this->s->queue[] = ['id' => $id, 'ue_id' => $userEntitlementId, 'action' => $action->value];
                return $id;
            }
        };

        $auditRepo = new class($this->pdo, $state) extends AuditLogRepository {
            public function __construct(PDO $pdo, private object $s) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->s->audits[] = $dto;
                return count($this->s->audits);
            }
        };

        $service = new IrmService(
            pdo:              $this->pdo,
            irmRepository:    $irmRepo,
            ticketRepository: new TicketRepository($this->pdo),
            cmdbRepository:   new CmdbRepository($this->pdo),
            userRepository:   $userRepo,
            auditLogger:      new AuditLoggerService($auditRepo, $clock),
            clock:            $clock,
            roleRepository:   $roleRepo,
        );

        return ['service' => $service, 'irmRepo' => $irmRepo, 'userRepo' => $userRepo, 'state' => $state];
    }

    private function testInclusiveValidUntilJoinMoverEndAndLeaverSameDaySemantics(): void
    {
        $h = $this->createHarness();
        $service = $h['service'];
        $irmRepo = $h['irmRepo'];
        $userRepo = $h['userRepo'];
        $state = $h['state'];

        $today = '2026-12-23';
        $yesterday = '2026-12-22';

        // 1. Joiner: Primärstelle 100 + Zweitstelle 300 + direkte Sonderausnahme E5
        $join1 = $service->assignUserToPosition(new AssignUserPositionDto(
            userId: 10, positionId: 100, isPrimary: true, validFrom: '2026-01-01'
        ), actorUserId: 1);
        $this->assertSame([1, 2], $join1->addedEntitlementIds, 'Joiner Primärstelle reiht E1 und E2 ein');

        $join2 = $service->assignUserToPosition(new AssignUserPositionDto(
            userId: 10, positionId: 300, isPrimary: false, validFrom: '2026-06-01'
        ), actorUserId: 1);
        $this->assertSame([4], $join2->addedEntitlementIds, 'Joiner Zweitstelle reiht E4 ein');

        $e5Id = $irmRepo->insertUserEntitlement(
            userId: 10, entitlementId: 5, assignmentType: IrmAssignmentType::DIRECT_EXCEPTION,
            sourcePositionId: null, ticketId: null, status: IrmEntitlementStatus::ACTIVE, validFrom: '2026-02-01'
        );

        $this->assertSame(1, $irmRepo->findPositionById(100)?->assignedUsersCount, 'POS-SUP-01 zählt 1 aktiven Inhaber');
        $this->assertSame(2, count($irmRepo->findAllActiveUserPositions()), 'findAllActiveUserPositions liefert 2 aktive Besetzungen');

        // 2. Mover am selben Tag (100 -> 200) unter strikter inklusiver `valid_until >= today`-Semantik
        $moveDelta = $service->moveUserPosition(new MoveUserPositionDto(
            userId: 10, oldPositionId: 100, newPositionId: 200, isPrimary: true,
            effectiveDate: $today, comment: 'Interner Wechsel zu DevOps'
        ), actorUserId: 1);

        $this->assertSame([3], $moveDelta->addedEntitlementIds, 'Mover: E3 (Kubernetes) neu zur Vergabe eingereiht');
        $this->assertSame([1], $moveDelta->revokedEntitlementIds, 'Mover: E1 (Helpdesk) unmittelbar am selben Tag zum Entzug vorgemerkt');
        $this->assertSame(2, count($moveDelta->queuedJobIds), 'Mover: 2 Queue-Jobs (1 GRANT, 1 REVOKE)');

        // Inklusive Tagessemantik: alte Stelle sofort beendet (valid_until = gestern)
        $this->assertSame(0, $irmRepo->findPositionById(100)?->assignedUsersCount, 'POS-SUP-01 hat sofort 0 aktive Inhaber');
        $this->assertSame(1, $irmRepo->findPositionById(200)?->assignedUsersCount, 'POS-DEV-01 hat sofort 1 aktiven Inhaber');
        $this->assertSame(1, $irmRepo->findPositionById(300)?->assignedUsersCount, 'Zweitstelle POS-DSB-02 bleibt aktiv');

        $activePosIds = array_map(static fn(UserPosition $up): int => $up->positionId, $irmRepo->findUserPositions(10, onlyActive: true));
        sort($activePosIds);
        $this->assertSame([200, 300], $activePosIds, 'Aktive Stellen nach Mover sind POS-DEV-01 und POS-DSB-02');

        $holdersPos100 = $irmRepo->findUsersByPosition(100, onlyActive: false);
        $this->assertSame($yesterday, $holdersPos100[0]->validUntil, 'Alte Stelle endet auf Vortag des Wechseldatums');
        $this->assertSame('anna.wechsler', $holdersPos100[0]->username, 'UserPosition trägt username');
        $this->assertSame(true, $holdersPos100[0]->userIsActive, 'UserPosition trägt userIsActive');
        $this->assertSame(IrmEntitlementStatus::ACTIVE, $state->userEntitlements[$e5Id]->status, 'Direktes Sonderrecht E5 bleibt bei Mover aktiv');

        // Audit-Log prüfen
        $moveAudit = null;
        foreach ($state->audits as $a) {
            if ($a->action === 'user_position_changed') {
                $moveAudit = $a;
            }
        }
        $this->assert($moveAudit !== null, 'Audit-Log user_position_changed wurde erfasst');
        $this->assertSame($today, $moveAudit->newValues['effective_date'] ?? null, 'Mover-Audit dokumentiert effective_date');
        $this->assertSame($yesterday, $moveAudit->newValues['old_position_valid_until'] ?? null, 'Mover-Audit dokumentiert old_position_valid_until');
        $this->assertSame('Interner Wechsel zu DevOps', $moveAudit->newValues['comment'] ?? null, 'Mover-Audit dokumentiert Kommentar');

        // 3. Einzelstellen-Beendigung (Zweitstelle 300 beenden)
        $endDelta = $service->endUserPositionAssignment(new EndUserPositionDto(
            userId: 10, positionId: 300, effectiveDate: $today, comment: 'Ende Vertretung'
        ), actorUserId: 1);

        $this->assertSame([], $endDelta->addedEntitlementIds, 'Stellenbeendigung fügt keine Rechte hinzu');
        $this->assertSame([4], $endDelta->revokedEntitlementIds, 'Stellenbeendigung entzieht ausschließlich E4 der beendeten Stelle');
        $this->assertSame(0, $irmRepo->findPositionById(300)?->assignedUsersCount, 'POS-DSB-02 sofort 0 aktive Inhaber');
        $this->assertSame(1, $irmRepo->findPositionById(200)?->assignedUsersCount, 'Hauptstelle POS-DEV-01 bleibt aktiv');
        $this->assertSame(true, $userRepo->findById(10)?->isActive, 'Benutzerkonto bleibt bei Einzelstellen-Beendigung aktiv');
        $this->assertSame(IrmEntitlementStatus::ACTIVE, $state->userEntitlements[$e5Id]->status, 'Sonderrecht E5 bleibt bei Einzelstellen-Beendigung aktiv');

        // 4. Wiederzuweisung einer früher beendeten Stelle (erzeugt neuen Zeitraum, Historie bleibt erhalten)
        $rejoin = $service->assignUserToPosition(new AssignUserPositionDto(
            userId: 10, positionId: 300, isPrimary: false, validFrom: $today
        ), actorUserId: 1);
        $this->assertSame([4], $rejoin->addedEntitlementIds, 'Wiederzuweisung nach Beendigung reiht Soll-Recht erneut ein');
        $this->assertSame(2, count($irmRepo->findUsersByPosition(300, onlyActive: false)), 'Historischer und neuer Zeitraum auf POS-DSB-02 bleiben erhalten');

        // 5. Vollständiger Austritt (Leaver) inkl. Konto-Deaktivierung
        $leaverDelta = $service->processUserDeparture(
            dto: new ProcessUserDepartureDto(
                userId: 10, deactivateAccount: true, effectiveDate: $today, comment: 'Austritt zum Monatsende'
            ),
            actorUserId:         1,
            actorIsSystemAdmin:  true,
            actorCanManageUsers: true,
        );

        $revokedSorted = $leaverDelta->revokedEntitlementIds;
        sort($revokedSorted);
        $this->assertSame([2, 3, 4, 5], $revokedSorted, 'Leaver entzieht alle verbleibenden Rechte inkl. Sonderrecht E5');
        $this->assertSame([], $irmRepo->findUserPositions(10, onlyActive: true), 'Leaver beendet sofort alle aktiven Stellen');
        $this->assertSame([], $irmRepo->findAllActiveUserPositions(), 'Keine aktiven Stellenbesetzungen mehr nach Leaver');
        $this->assertSame(0, $irmRepo->findPositionById(200)?->assignedUsersCount, 'POS-DEV-01 hat 0 aktive Inhaber');
        $this->assertSame(false, $userRepo->findById(10)?->isActive, 'Benutzerkonto wurde deaktiviert');

        $leaverAudit = null;
        foreach ($state->audits as $a) {
            if ($a->action === 'user_departure_processed') {
                $leaverAudit = $a;
            }
        }
        $this->assert($leaverAudit !== null, 'Audit-Log user_departure_processed wurde geschrieben');
        $this->assertSame(false, $leaverAudit->newValues['is_active'] ?? null, 'Leaver-Audit dokumentiert is_active=false');
        $this->assertSame(true, $leaverAudit->newValues['account_deactivated'] ?? null, 'Leaver-Audit dokumentiert account_deactivated=true');
        $this->assertSame('Austritt zum Monatsende', $leaverAudit->newValues['comment'] ?? null, 'Leaver-Audit dokumentiert Kommentar');
    }

    private function testValidationGuardsForJoinMoverEndAndLeaver(): void
    {
        $h = $this->createHarness();
        $service = $h['service'];
        $today = '2026-12-23';
        $tomorrow = '2026-12-24';

        // Inaktiver Benutzer
        $caught = false;
        try {
            $service->assignUserToPosition(new AssignUserPositionDto(userId: 14, positionId: 100), actorUserId: 1);
        } catch (ValidationException) {
            $caught = true;
        }
        $this->assert($caught, 'Joiner lehnt deaktiviertes Benutzerkonto ab');

        // Inaktive Stelle
        $caught = false;
        try {
            $service->assignUserToPosition(new AssignUserPositionDto(userId: 10, positionId: 400), actorUserId: 1);
        } catch (ValidationException) {
            $caught = true;
        }
        $this->assert($caught, 'Joiner lehnt inaktive Stelle ab');

        $service->assignUserToPosition(new AssignUserPositionDto(userId: 10, positionId: 100, validFrom: $today), actorUserId: 1);

        // Mover: gleiche Quell- und Zielstelle
        $caught = false;
        try {
            $service->moveUserPosition(new MoveUserPositionDto(userId: 10, oldPositionId: 100, newPositionId: 100), actorUserId: 1);
        } catch (ValidationException) {
            $caught = true;
        }
        $this->assert($caught, 'Mover lehnt identische Quell- und Zielstelle ab');

        // Mover: inaktive Zielstelle
        $caught = false;
        try {
            $service->moveUserPosition(new MoveUserPositionDto(userId: 10, oldPositionId: 100, newPositionId: 400), actorUserId: 1);
        } catch (ValidationException) {
            $caught = true;
        }
        $this->assert($caught, 'Mover lehnt inaktive Zielstelle ab');

        // Mover: Quellstelle nicht gehalten
        $caught = false;
        try {
            $service->moveUserPosition(new MoveUserPositionDto(userId: 10, oldPositionId: 200, newPositionId: 300), actorUserId: 1);
        } catch (ValidationException) {
            $caught = true;
        }
        $this->assert($caught, 'Mover lehnt nicht gehaltene Quellstelle ab');

        // Mover: Zukunftsdatum
        $caught = false;
        try {
            $service->moveUserPosition(new MoveUserPositionDto(userId: 10, oldPositionId: 100, newPositionId: 200, effectiveDate: $tomorrow), actorUserId: 1);
        } catch (ValidationException) {
            $caught = true;
        }
        $this->assert($caught, 'Mover lehnt Zukunftsdatum ab');

        // Mover: ungültiges Datum
        $caught = false;
        try {
            $service->moveUserPosition(new MoveUserPositionDto(userId: 10, oldPositionId: 100, newPositionId: 200, effectiveDate: '2026-02-30'), actorUserId: 1);
        } catch (ValidationException) {
            $caught = true;
        }
        $this->assert($caught, 'Mover lehnt ungültiges Kalenderdatum ab');

        // End-Assignment: Stelle nicht gehalten
        $caught = false;
        try {
            $service->endUserPositionAssignment(new EndUserPositionDto(userId: 10, positionId: 200), actorUserId: 1);
        } catch (ValidationException) {
            $caught = true;
        }
        $this->assert($caught, 'Stellenbeendigung lehnt nicht gehaltene Stelle ab');

        // Leaver: Zukunftsdatum
        $caught = false;
        try {
            $service->processUserDeparture(new ProcessUserDepartureDto(userId: 10, deactivateAccount: false, effectiveDate: $tomorrow), actorUserId: 1);
        } catch (ValidationException) {
            $caught = true;
        }
        $this->assert($caught, 'Leaver lehnt Zukunftsdatum ab');
    }

    private function testLeaverSecurityAndLockoutAndDemoGuards(): void
    {
        $h = $this->createHarness();
        $service = $h['service'];
        $userRepo = $h['userRepo'];
        $state = $h['state'];

        // 1. Selbst-Deaktivierung blockiert
        $caught = false;
        try {
            $service->processUserDeparture(
                dto: new ProcessUserDepartureDto(userId: 1, deactivateAccount: true),
                actorUserId: 1, actorIsSystemAdmin: true, actorCanManageUsers: true
            );
        } catch (ValidationException) {
            $caught = true;
        }
        $this->assert($caught, 'Leaver blockiert Selbst-Deaktivierung');

        // 2. Fehlende user.manage Berechtigung -> AuthorizationException
        $caught = false;
        try {
            $service->processUserDeparture(
                dto: new ProcessUserDepartureDto(userId: 10, deactivateAccount: true),
                actorUserId: 13, actorIsSystemAdmin: false, actorCanManageUsers: false
            );
        } catch (AuthorizationException) {
            $caught = true;
        }
        $this->assert($caught, 'Leaver blockiert Konto-Deaktivierung ohne user.manage');

        // 3. Nicht-System-Admin darf keinen Revisor deaktivieren
        $caught = false;
        try {
            $service->processUserDeparture(
                dto: new ProcessUserDepartureDto(userId: 11, deactivateAccount: true),
                actorUserId: 13, actorIsSystemAdmin: false, actorCanManageUsers: true
            );
        } catch (AuthorizationException) {
            $caught = true;
        }
        $this->assert($caught, 'Nicht-System-Admin darf Revisor-Konto nicht deaktivieren');

        // 4. Nicht-System-Admin darf Custom-Rolle mit 4AP-Recht nicht deaktivieren
        $caught = false;
        try {
            $service->processUserDeparture(
                dto: new ProcessUserDepartureDto(userId: 12, deactivateAccount: true),
                actorUserId: 13, actorIsSystemAdmin: false, actorCanManageUsers: true
            );
        } catch (AuthorizationException) {
            $caught = true;
        }
        $this->assert($caught, 'Nicht-System-Admin darf Custom-4AP-Konto nicht deaktivieren');

        // 5. Min-2-Admin-Lockout-Schutz
        $caught = false;
        try {
            $service->processUserDeparture(
                dto: new ProcessUserDepartureDto(userId: 2, deactivateAccount: true),
                actorUserId: 1, actorIsSystemAdmin: true, actorCanManageUsers: true
            );
        } catch (ValidationException) {
            $caught = true;
        }
        $this->assert($caught, 'Leaver schützt vor Unterschreitung von MIN_ACTIVE_ADMINS (2)');

        // 6. DemoMode-Schutz für Seed-Demo-Konto 'requester'
        $prevDemo = $_ENV['APP_DEMO_MODE'] ?? null;
        $_ENV['APP_DEMO_MODE'] = 'true';
        try {
            $caught = false;
            try {
                $service->processUserDeparture(
                    dto: new ProcessUserDepartureDto(userId: 15, deactivateAccount: true),
                    actorUserId: 1, actorIsSystemAdmin: true, actorCanManageUsers: true
                );
            } catch (ValidationException) {
                $caught = true;
            }
            $this->assert($caught, 'Leaver blockiert Deaktivierung geschützter Demo-Konten im Demo-Modus');

            // Ohne Konto-Deaktivierung bleibt Stellenbeendigung im Demo-Modus erlaubt
            $service->assignUserToPosition(new AssignUserPositionDto(userId: 15, positionId: 100), actorUserId: 1);
            $deltaDemoKeep = $service->processUserDeparture(
                dto: new ProcessUserDepartureDto(userId: 15, deactivateAccount: false),
                actorUserId: 1, actorIsSystemAdmin: true, actorCanManageUsers: true
            );
            $this->assertSame([1, 2], $deltaDemoKeep->revokedEntitlementIds, 'Leaver ohne Deaktivierung funktioniert im Demo-Modus');
            $this->assertSame(true, $userRepo->findById(15)?->isActive, 'Demo-Konto blieb aktiv');
        } finally {
            if ($prevDemo === null) {
                unset($_ENV['APP_DEMO_MODE']);
            } else {
                $_ENV['APP_DEMO_MODE'] = $prevDemo;
            }
        }

        // 7. Nicht-System-Admin ohne user.manage darf Leaver OHNE Konto-Deaktivierung ausführen (Audit-Log is_active=true!)
        $service->assignUserToPosition(new AssignUserPositionDto(userId: 10, positionId: 100), actorUserId: 1);
        $deltaKeep = $service->processUserDeparture(
            dto: new ProcessUserDepartureDto(userId: 10, deactivateAccount: false),
            actorUserId: 13, actorIsSystemAdmin: false, actorCanManageUsers: false
        );
        $this->assertSame([1, 2], $deltaKeep->revokedEntitlementIds, 'Leaver ohne Konto-Deaktivierung entzieht alle IRM-Rechte');
        $this->assertSame(true, $userRepo->findById(10)?->isActive, 'Benutzerkonto blieb aktiv bei deactivateAccount=false');

        $lastDepartureAudit = null;
        foreach ($state->audits as $a) {
            if ($a->action === 'user_departure_processed' && $a->entityId === 10) {
                $lastDepartureAudit = $a;
            }
        }
        $this->assert($lastDepartureAudit !== null, 'Leaver-Audit für Benutzer 10 vorhanden');
        $this->assertSame(true, $lastDepartureAudit->newValues['is_active'] ?? null, 'Audit dokumentiert is_active=true wenn Konto aktiv bleibt');
        $this->assertSame(false, $lastDepartureAudit->newValues['account_deactivated'] ?? null, 'Audit dokumentiert account_deactivated=false');
    }

    private function testPositionControllerEndpointsAndFallbackMode(): void
    {
        Response::$redirectHandler = static function (string $url, int $statusCode = 302): never {
            throw new HttpRedirectException($url, $statusCode);
        };
        Response::$htmlHandler = static function (string $content, int $statusCode = 200): never {
            throw new RuntimeException('HTTP_HTML_' . $statusCode, $statusCode);
        };

        try {
            $h = $this->createHarness();
            $service = $h['service'];
            $irmRepo = $h['irmRepo'];
            $userRepo = $h['userRepo'];
            $state = $h['state'];

            $moduleOn = new class($this->pdo) extends ModuleManagementService {
                public function __construct(PDO $pdo) { parent::__construct($pdo); }
                public function isEnabled(SystemModule|string $module): bool { return true; }
            };
            $moduleOff = new class($this->pdo) extends ModuleManagementService {
                public function __construct(PDO $pdo) { parent::__construct($pdo); }
                public function isEnabled(SystemModule|string $module): bool {
                    $v = $module instanceof SystemModule ? $module->value : $module;
                    return $v !== SystemModule::IRM->value;
                }
            };

            $ctrlOn = new PositionController($service, $irmRepo, $userRepo, $moduleOn);
            $ctrlOff = new PositionController($service, $irmRepo, $userRepo, $moduleOff);

            // 1. Fail-Closed ohne Authentifizierung
            Session::remove('user_id');
            unset($_SERVER['HTTP_REFERER']);
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = ['user_id' => '10', 'old_position_id' => '100', 'new_position_id' => '200'];
            $abortCode = null;
            try {
                $ctrlOn->moveUser(new Request());
            } catch (RuntimeException $e) {
                $abortCode = $e->getCode();
            }
            $this->assertSame(403, $abortCode, 'moveUser bricht ohne user_id fail-closed mit HTTP 403 ab');

            // 2. Admin: Mover aus Übersicht (/irm/positions/mover)
            Session::set('user_id', 1);
            Session::set('role_slug', 'admin');
            Session::set('permissions', ['irm.positions.manage', 'user.manage']);
            $service->assignUserToPosition(new AssignUserPositionDto(userId: 10, positionId: 100), actorUserId: 1);

            $_SERVER['REQUEST_URI'] = '/irm/positions/mover';
            $_POST = [
                'user_id'         => '10',
                'old_position_id' => '100',
                'new_position_id' => '200',
                'is_primary'      => '1',
                'comment'         => 'Wechsel über Übersicht',
            ];
            $redirectUrl = null;
            try {
                $ctrlOn->moveUser(new Request());
            } catch (HttpRedirectException $e) {
                $redirectUrl = $e->url;
            }
            $this->assertSame('/irm/positions', $redirectUrl, 'moveUser aus Übersicht leitet auf /irm/positions weiter');
            $flash = Session::getFlash('success');
            $this->assert(is_string($flash) && str_contains($flash, 'Mover'), 'moveUser setzt Erfolgs-Flash mit Delta-Info');

            // 3. Einzelstellen-Beendigung aus Detailansicht (/irm/positions/200/end-assignment)
            $_SERVER['REQUEST_URI'] = '/irm/positions/200/end-assignment';
            $_POST = ['user_id' => '10', 'comment' => 'Ende'];
            $redirectUrl = null;
            try {
                $ctrlOn->endAssignment(new Request(), '200');
            } catch (HttpRedirectException $e) {
                $redirectUrl = $e->url;
            }
            $this->assertSame('/irm/positions/200', $redirectUrl, 'endAssignment leitet zurück auf /irm/positions/200');

            // 4. Fallback-Modus (IRM deaktiviert): Mover & Leaver ohne IRM-Queue-Jobs
            $service->assignUserToPosition(new AssignUserPositionDto(userId: 10, positionId: 100), actorUserId: 1, evaluateSollEntitlements: false);
            $queueCountBefore = count($state->queue);

            $_SERVER['REQUEST_URI'] = '/admin/settings/positions/100/mover';
            $_POST = ['user_id' => '10', 'new_position_id' => '200', 'is_primary' => '1'];
            $redirectUrl = null;
            try {
                $ctrlOff->moveUser(new Request(), '100');
            } catch (HttpRedirectException $e) {
                $redirectUrl = $e->url;
            }
            $this->assertSame('/admin/settings/positions/100', $redirectUrl, 'Fallback-Mover leitet auf /admin/settings/positions/100 weiter');
            $this->assertSame($queueCountBefore, count($state->queue), 'Fallback-Mover reiht keine IRM-Queue-Jobs ein');

            $_SERVER['REQUEST_URI'] = '/admin/settings/positions/leaver';
            $_POST = ['user_id' => '10', 'deactivate_account' => '1'];
            $redirectUrl = null;
            try {
                $ctrlOff->processLeaver(new Request());
            } catch (HttpRedirectException $e) {
                $redirectUrl = $e->url;
            }
            $this->assertSame('/admin/settings/positions', $redirectUrl, 'Fallback-Leaver leitet auf /admin/settings/positions weiter');
            $this->assertSame(false, $userRepo->findById(10)?->isActive, 'Fallback-Leaver deaktiviert Benutzerkonto');
            $this->assertSame($queueCountBefore, count($state->queue), 'Fallback-Leaver reiht keine IRM-Queue-Jobs ein');

            // 5. Stellenverwalter ohne user.manage -> HTTP 403 bei deactivate_account=1
            Session::set('user_id', 13);
            Session::set('role_slug', 'hr_manager');
            Session::set('permissions', ['irm.positions.manage']);
            $_POST = ['user_id' => '11', 'deactivate_account' => '1'];
            $abortCode = null;
            try {
                $ctrlOn->processLeaver(new Request());
            } catch (RuntimeException $e) {
                $abortCode = $e->getCode();
            }
            $this->assertSame(403, $abortCode, 'processLeaver ohne user.manage mit deactivate_account=1 liefert HTTP 403');
        } finally {
            Response::$redirectHandler = null;
            Response::$htmlHandler = null;
            $_POST = [];
        }
    }

    private function testViewsRenderJmlControlsAndHideForRevisor(): void
    {
        $now = $this->clock->now();
        $posA = new OrgPosition(100, 'Junior Support', 'POS-SUP-01', null, 'Support', null, true, $now, $now, assignedUsersCount: 1);
        $posB = new OrgPosition(200, 'DevOps Engineer', 'POS-DEV-01', null, 'DevOps', null, true, $now, $now, assignedUsersCount: 0);
        $userAnna = new User(10, 2, UserRole::REQUESTER, 'Requester', 'anna.wechsler', 'anna@example.com', 'h', 'Anna', 'Wechsler', 'Support', null, true, false, null, 0, null, null, $now, $now);

        $activeUp = new UserPosition(1, 10, 100, true, '2026-01-01', null, $now, 'Junior Support', 'POS-SUP-01', 'Anna Wechsler', 'Support', 'anna.wechsler', true);
        $endedUp = new UserPosition(2, 11, 100, false, '2025-01-01', '2025-12-31', $now, 'Junior Support', 'POS-SUP-01', 'Alt Mitarbeiter', 'Support', 'alt.ma', true);

        // 1. Admin auf positions_index.php (IRM aktiv)
        Session::set('user_id', 1);
        Session::set('role_slug', 'admin');
        Session::set('role', 'admin');
        Session::set('permissions', ['irm.positions.manage', 'user.manage']);

        $positions = [$posA, $posB];
        $allPositions = [$posA, $posB];
        $activePositions = [$posA, $posB];
        $activeAssignments = [$activeUp];
        $activeUsers = [$userAnna];
        $canDeactivateAccounts = true;
        $currentUserId = 1;
        $isIrmEnabled = true;
        $basePositionPath = '/irm/positions';

        ob_start();
        require dirname(__DIR__, 2) . '/views/irm/positions_index.php';
        $htmlIndexAdmin = (string) ob_get_clean();

        $this->assert(str_contains($htmlIndexAdmin, 'data-irm-positions-root="true"'), 'positions_index setzt DOM-Marker data-irm-positions-root');
        $this->assert(str_contains($htmlIndexAdmin, 'data-modal-open="modal-irm-mover"'), 'positions_index zeigt Mover-Button');
        $this->assert(str_contains($htmlIndexAdmin, 'data-modal-open="modal-irm-leaver"'), 'positions_index zeigt Leaver-Button');
        $this->assert(str_contains($htmlIndexAdmin, 'action="/irm/positions/mover"'), 'positions_index Mover-Formular zeigt auf /irm/positions/mover');
        $this->assert(str_contains($htmlIndexAdmin, 'action="/irm/positions/leaver"'), 'positions_index Leaver-Formular zeigt auf /irm/positions/leaver');

        // 2. Fallback-Modus auf positions_index.php (IRM deaktiviert)
        $isIrmEnabled = false;
        $basePositionPath = '/admin/settings/positions';
        ob_start();
        require dirname(__DIR__, 2) . '/views/irm/positions_index.php';
        $htmlIndexFallback = (string) ob_get_clean();
        $this->assert(str_contains($htmlIndexFallback, 'action="/admin/settings/positions/mover"'), 'Fallback Mover-Formular zeigt auf /admin/settings/positions/mover');
        $this->assert(str_contains($htmlIndexFallback, 'action="/admin/settings/positions/leaver"'), 'Fallback Leaver-Formular zeigt auf /admin/settings/positions/leaver');

        // 3. Admin auf positions_show.php (IRM aktiv)
        $position = $posA;
        $assignedUsers = [$activeUp, $endedUp];
        $sollEntitlements = [];
        $allEntitlements = [];
        $allUsers = [$userAnna];
        $supervisor = null;
        $isIrmEnabled = true;
        $basePositionPath = '/irm/positions';
        $listUrl = '/irm/positions';

        ob_start();
        require dirname(__DIR__, 2) . '/views/irm/positions_show.php';
        $htmlShowAdmin = (string) ob_get_clean();

        $this->assert(str_contains($htmlShowAdmin, 'data-irm-position-detail-root="true"'), 'positions_show setzt DOM-Marker data-irm-position-detail-root');
        $this->assert(substr_count($htmlShowAdmin, 'data-irm-mover-trigger="true"') === 1, 'Mover-Button erscheint ausschließlich für aktive Stelleninhaber');
        $this->assert(substr_count($htmlShowAdmin, 'data-irm-end-pos-trigger="true"') === 1, 'Beenden-Button erscheint ausschließlich für aktive Stelleninhaber');
        $this->assert(substr_count($htmlShowAdmin, 'data-irm-leaver-trigger="true"') === 1, 'Leaver-Button erscheint ausschließlich für aktive Stelleninhaber');
        $this->assert(str_contains($htmlShowAdmin, 'action="/irm/positions/100/mover"'), 'Detail-Mover-Modal zeigt auf /irm/positions/100/mover');
        $this->assert(str_contains($htmlShowAdmin, 'action="/irm/positions/100/end-assignment"'), 'Detail-Beenden-Modal zeigt auf /irm/positions/100/end-assignment');
        $this->assert(str_contains($htmlShowAdmin, 'action="/irm/positions/100/leaver"'), 'Detail-Leaver-Modal zeigt auf /irm/positions/100/leaver');

        // 4. Stellenverwalter ohne user.manage: Checkbox deaktiviert
        $canDeactivateAccounts = false;
        ob_start();
        require dirname(__DIR__, 2) . '/views/irm/positions_show.php';
        $htmlShowNoUserManage = (string) ob_get_clean();
        $this->assert(str_contains($htmlShowNoUserManage, 'data-can-deactivate="0"'), 'Ohne user.manage wird Konto-Deaktivierung als gesperrt markiert');

        // 5. Revisor (Read-Only): keine JML-Buttons oder Modale
        Session::set('user_id', 11);
        Session::set('role_slug', 'revisor');
        Session::set('role', 'revisor');
        Session::set('permissions', ['irm.audit.view']);

        ob_start();
        require dirname(__DIR__, 2) . '/views/irm/positions_index.php';
        $htmlIndexRevisor = (string) ob_get_clean();
        $this->assert(!str_contains($htmlIndexRevisor, 'modal-irm-mover'), 'Revisor sieht kein Mover-Modal in positions_index');
        $this->assert(!str_contains($htmlIndexRevisor, 'modal-irm-leaver'), 'Revisor sieht kein Leaver-Modal in positions_index');

        ob_start();
        require dirname(__DIR__, 2) . '/views/irm/positions_show.php';
        $htmlShowRevisor = (string) ob_get_clean();
        $this->assert(!str_contains($htmlShowRevisor, 'data-irm-mover-trigger'), 'Revisor sieht keine Mover-Aktion in positions_show');
        $this->assert(!str_contains($htmlShowRevisor, 'modal-irm-leaver'), 'Revisor sieht kein Leaver-Modal in positions_show');
    }

    private function testRoutesRepositorySqlAndJsModuleWiring(): void
    {
        $root = dirname(__DIR__, 2);

        // 1. Routen-Reihenfolge (statische /mover & /leaver vor /{id})
        $routes = (string) file_get_contents($root . '/app/Config/routes.php');
        $irmMoverPos = strpos($routes, "'/irm/positions/mover'");
        $irmLeaverPos = strpos($routes, "'/irm/positions/leaver'");
        $irmShowPos = strpos($routes, "'/irm/positions/{id}'");
        $this->assert($irmMoverPos !== false && $irmShowPos !== false && $irmMoverPos < $irmShowPos, 'Route /irm/positions/mover ist vor /irm/positions/{id} registriert');
        $this->assert($irmLeaverPos !== false && $irmLeaverPos < $irmShowPos, 'Route /irm/positions/leaver ist vor /irm/positions/{id} registriert');

        $fbMoverPos = strpos($routes, "'/admin/settings/positions/mover'");
        $fbLeaverPos = strpos($routes, "'/admin/settings/positions/leaver'");
        $fbShowPos = strpos($routes, "'/admin/settings/positions/{id}'");
        $this->assert($fbMoverPos !== false && $fbShowPos !== false && $fbMoverPos < $fbShowPos, 'Fallback-Route /admin/settings/positions/mover ist vor /{id} registriert');
        $this->assert($fbLeaverPos !== false && $fbLeaverPos < $fbShowPos, 'Fallback-Route /admin/settings/positions/leaver ist vor /{id} registriert');

        // 2. Multi-DBMS-SQL-Prüfungen in IrmRepository
        $repoSrc = (string) file_get_contents($root . '/app/Repositories/IrmRepository.php');
        $this->assert(str_contains($repoSrc, 'public function findAllActiveUserPositions(): array'), 'IrmRepository stellt findAllActiveUserPositions() bereit');
        $this->assert(str_contains($repoSrc, 'INNER JOIN users u ON u.id = up.user_id'), 'assigned_users_count filtert über u.is_active = 1');
        $this->assert(str_contains($repoSrc, ':valid_from_exact') && str_contains($repoSrc, ':valid_from_check'), 'assignUserToPosition nutzt eindeutige PDO-Parameternamen');
        $this->assert(str_contains($repoSrc, 'u.is_active AS user_is_active'), 'findUsersByPosition selektiert user_is_active');

        // 3. JS-Loader & Modul-Wiring
        $appJs = (string) file_get_contents($root . '/public/assets/js/app.js');
        $this->assert(str_contains($appJs, '[data-irm-positions-root]'), 'app.js lädt irm.js für [data-irm-positions-root]');
        $this->assert(str_contains($appJs, '[data-irm-position-detail-root]'), 'app.js lädt irm.js für [data-irm-position-detail-root]');

        $irmJs = (string) file_get_contents($root . '/public/assets/js/modules/irm.js');
        $this->assert(str_contains($irmJs, 'initIrmPositionJmlModals'), 'irm.js initialisiert initIrmPositionJmlModals()');
    }
}
