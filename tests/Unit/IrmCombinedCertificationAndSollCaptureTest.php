<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));

use App\Core\ClockInterface;
use App\DTOs\CaptureSollEntitlementDto;
use App\DTOs\CreateCertificationCampaignDto;
use App\DTOs\CreateIrmEntitlementDto;
use App\DTOs\DecideCertificationItemDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveCertificationScheduleDto;
use App\DTOs\UpdateCiAccessControlDto;
use App\Enums\CiAccessControlStatus;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmCampaignPhase;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmCampaignType;
use App\Enums\IrmCertificationInterval;
use App\Enums\IrmDecision;
use App\Enums\IrmDeltaStatus;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmRiskLevel;
use App\Enums\IrmSollCaptureProvisionMode;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\CustomCiType;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmCertificationItem;
use App\Models\IrmCertificationSchedule;
use App\Models\IrmEntitlement;
use App\Models\IrmTargetSystemSnapshot;
use App\Models\IrmTargetSystemSnapshotItem;
use App\Models\IrmUserEntitlement;
use App\Models\OrgPosition;
use App\Models\User;
use App\Models\UserPosition;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmCertificationScheduleRepository;
use App\Repositories\IrmRepository;
use App\Repositories\IrmTargetSystemRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\CmdbService;
use App\Services\IrmCertificationScheduleService;
use App\Services\IrmService;
use App\Services\IrmTargetSystemService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

/**
 * Unit- & Integrations-Tests für F-106:
 * - Dreiwertige CI-Klassifikation „Verfügt über Berechtigungssystem“ (unknown / yes / no, yes->no-Schutz & Auto-Hochstufung)
 * - Soll-Nacherfassung direkt im Soll-Soll-Review (Stelle & Person, document_only vs. provision, 4AP-Selbstbegünstigungssperre, Kataloganlage)
 * - Soll-Konzept-Pflicht & begründete Null-Soll-Bestätigung (standalone Soll-Soll & Kombi)
 * - Zweistufige Kombi-Rezertifizierung (Soll-Soll -> Soll-Ist, Phase-1-Freeze, Auto-Konform, zeitstempel-intelligente Entzugs-Behandlung, 0-Abweichungen-Auto-Abschluss, Turnus-Fortschreibung erst nach Phase 2)
 * - Multi-DBMS Migration 090, Routen, Views & JS-Integrität.
 */
final class IrmCombinedCertificationAndSollCaptureTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        if (getenv('APP_ENV') === false && !isset($_ENV['APP_ENV'])) {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = 'testing';
        }
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testCiAccessControlClassificationAndGuards();
        $this->testSollCaptureInPhase1AndFourEyesSelfBenefitBlock();
        $this->testZeroSollConfirmationStandaloneAndCombined();
        $this->testCombinedTwoPhaseWorkflowAutoConformAndTimestampRevocation();
        $this->testCombinedAutoCompletesOnZeroPhase2Deviations();
        $this->testMultiDbmsMigration090RoutesViewsAndJsIntegrity();
        $this->testContainerResolvesAllIrmAndCmdbControllersWithoutCycle();

        echo "✅ [OK] IrmCombinedCertificationAndSollCaptureTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertEquals(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                "Assertion failed (%s): expected %s, got %s",
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    private function makeClock(string $utcDatetime): ClockInterface
    {
        return new class($utcDatetime) implements ClockInterface {
            private DateTimeImmutable $dt;
            public function __construct(string $s)
            {
                $this->dt = new DateTimeImmutable($s, new DateTimeZone('UTC'));
            }
            public function set(string $s): void
            {
                $this->dt = new DateTimeImmutable($s, new DateTimeZone('UTC'));
            }
            public function now(): DateTimeImmutable
            {
                return $this->dt;
            }
        };
    }

    /**
     * Erstellt ein reines In-Memory-Test-Harness (ohne pdo_sqlite-Abhängigkeit).
     *
     * @return array<string, mixed>
     */
    private function buildHarness(string $nowUtcStr = '2026-07-01 10:00:00'): array
    {
        $clock = $this->makeClock($nowUtcStr);
        $now = $clock->now();

        $pdo = new class extends PDO {
            public bool $tx = false;
            public function __construct() {}
            public function beginTransaction(): bool { $this->tx = true; return true; }
            public function commit(): bool { $this->tx = false; return true; }
            public function rollBack(): bool { $this->tx = false; return true; }
            public function inTransaction(): bool { return $this->tx; }
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                return new class extends PDOStatement {
                    public function execute(?array $params = null): bool { return true; }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
                    public function fetchColumn(int $column = 0): mixed { return 0; }
                };
            }
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                return $this->prepare($query);
            }
            public function lastInsertId(?string $name = null): string|false { return '1'; }
        };

        $auditStore = new class($pdo) extends AuditLogRepository {
            /** @var list<RecordAuditLogDto> */
            public array $entries = [];
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
            {
                $this->entries[] = $dto;
                return count($this->entries);
            }
        };
        $auditLogger = new AuditLoggerService($auditStore, $clock);

        $users = [
            1 => new User(1, 1, UserRole::ADMIN, 'Admin', 'admin', 'admin@example.test', '', 'System', 'Admin', null, null, true, false, null, 0, null, null, $now, $now, roleSlug: 'admin'),
            2 => new User(2, 2, UserRole::TEAMLEAD, 'Teamlead', 'reviewer_user', 'reviewer@example.test', '', 'Rita', 'Reviewer', null, null, true, false, null, 0, null, null, $now, $now, roleSlug: 'teamlead'),
            5 => new User(5, 4, UserRole::REQUESTER, 'Requester', 'alice', 'alice@example.test', '', 'Alice', 'Employee', null, null, true, false, null, 0, null, null, $now, $now, roleSlug: 'requester'),
            6 => new User(6, 4, UserRole::REQUESTER, 'Requester', 'bob', 'bob@example.test', '', 'Bob', 'Employee', null, null, true, false, null, 0, null, null, $now, $now, roleSlug: 'requester'),
            7 => new User(7, 4, UserRole::REQUESTER, 'Requester', 'charlie', 'charlie@example.test', '', 'Charlie', 'Shadow', null, null, true, false, null, 0, null, null, $now, $now, roleSlug: 'requester'),
        ];

        $userRepo = new class($pdo, $users) extends UserRepository {
            /** @param array<int, User> $users */
            public function __construct(PDO $pdo, public array $users) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->users[$id] ?? null; }
            public function findAllActive(): array { return array_values($this->users); }
            public function findPermissionSlugsByRoleId(int $roleId): array { return []; }
            public function findActiveUsersWithPermission(string $permissionSlug): array { return [$this->users[1]]; }
        };

        $cis = [
            100 => new ConfigurationItem(100, 'CI-APP-100', 'SAP ERP', CiType::SOFTWARE, CiStatus::OPERATIONAL, null, null, null, null, null, $now, $now, businessOwnerPositionId: 10, accessControlStatus: CiAccessControlStatus::YES),
            101 => new ConfigurationItem(101, 'CI-APP-101', 'Neues Portal (Ungeprüft)', CiType::SOFTWARE, CiStatus::OPERATIONAL, null, null, null, null, null, $now, $now, businessOwnerPositionId: 10, accessControlStatus: CiAccessControlStatus::UNKNOWN),
            102 => new ConfigurationItem(102, 'CI-HW-102', 'Monitor 27 Zoll', CiType::WORKSTATION, CiStatus::OPERATIONAL, null, null, null, null, null, $now, $now, businessOwnerPositionId: 10, accessControlStatus: CiAccessControlStatus::NO),
        ];

        $cmdbRepo = new class($pdo, $cis) extends CmdbRepository {
            /** @param array<int, ConfigurationItem> $cis */
            public function __construct(PDO $pdo, public array $cis) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $this->cis[$id] ?? null; }
            public function findAll(CiType|CustomCiType|null $type = null, ?CiStatus $status = null, ?string $search = null, ?int $limit = null, int $offset = 0): array { return array_values($this->cis); }
            public function updateAccessControlStatus(int $ciId, CiAccessControlStatus $status): void
            {
                if (!isset($this->cis[$ciId])) {
                    return;
                }
                $c = $this->cis[$ciId];
                $this->cis[$ciId] = new ConfigurationItem(
                    id:                       $c->id,
                    ciNumber:                 $c->ciNumber,
                    name:                     $c->name,
                    type:                     $c->type,
                    status:                   $c->status,
                    ownerId:                  $c->ownerId,
                    ownerName:                $c->ownerName,
                    location:                 $c->location,
                    ipAddress:                $c->ipAddress,
                    attributes:               $c->attributes,
                    createdAt:                $c->createdAt,
                    updatedAt:                $c->updatedAt,
                    businessOwnerId:          $c->businessOwnerId,
                    businessOwnerPositionId:  $c->businessOwnerPositionId,
                    accessControlStatus:      $status,
                );
            }
        };

        $irmRepo = new class($pdo, $clock, $users, $cmdbRepo) extends IrmRepository {
            /** @var array<int, OrgPosition> */
            public array $positions = [];
            /** @var list<UserPosition> */
            public array $userPositions = [];
            /** @var array<int, IrmEntitlement> */
            public array $entitlements = [];
            /** @var array<string, bool> "posId_entId" => true */
            public array $positionEntitlements = [];
            /** @var array<int, IrmUserEntitlement> */
            public array $userEntitlements = [];
            /** @var list<array{id: int, ue_id: int, action: IrmQueueAction}> */
            public array $queueItems = [];
            /** @var array<int, IrmCertificationCampaign> */
            public array $campaigns = [];
            /** @var array<int, list<IrmCertificationItem>> */
            public array $items = [];
            public bool $hasActiveScheduleForCi100 = false;

            private int $nextEntId = 200;
            private int $nextUeId = 300;
            private int $nextCampId = 1;
            private int $nextItemId = 1;

            public function __construct(
                PDO $pdo,
                private ClockInterface $clock,
                private array $users,
                private CmdbRepository $cmdbRepo,
            ) {
                parent::__construct($pdo);
                $now = $this->clock->now();
                $this->positions = [
                    10 => new OrgPosition(10, 'Fachverantwortung SAP', 'POS-BO', null, 'IT', null, true, $now, $now),
                    20 => new OrgPosition(20, 'Buchhaltung', 'POS-FIN', null, 'Finanzen', 10, true, $now, $now),
                ];
                // Reviewer (User 2) hält Position 10 aktiv; Alice (User 5) und Bob (User 6) halten Position 20 aktiv
                $this->userPositions = [
                    new UserPosition(1, 2, 10, true, '2025-01-01', null, $now, userName: 'Rita Reviewer', positionName: 'Fachverantwortung SAP'),
                    new UserPosition(2, 5, 20, true, '2025-01-01', null, $now, userName: 'Alice Employee', positionName: 'Buchhaltung'),
                    new UserPosition(3, 6, 20, true, '2025-01-01', null, $now, userName: 'Bob Employee', positionName: 'Buchhaltung'),
                ];
                $this->entitlements = [
                    200 => new IrmEntitlement(200, 100, 'SAP Buchhalter', 'SAP_FIN_USER', 'Standardrolle', IrmRiskLevel::MEDIUM, false, IrmProvisioningType::MANUAL_TICKET, null, true, $now, $now, ciName: 'SAP ERP'),
                    201 => new IrmEntitlement(201, 100, 'SAP Prüfer', 'SAP_AUDITOR', 'Prüfrolle', IrmRiskLevel::HIGH, false, IrmProvisioningType::MANUAL_TICKET, null, true, $now, $now, ciName: 'SAP ERP'),
                ];
            }

            public function findPositionById(int $id): ?OrgPosition { return $this->positions[$id] ?? null; }

            public function findUsersByPosition(int $positionId, bool $onlyActive = true): array
            {
                return array_values(array_filter(
                    $this->userPositions,
                    static fn(UserPosition $up): bool => $up->positionId === $positionId && $up->validUntil === null
                ));
            }

            public function isUserActiveHolderOfPosition(int $userId, int $positionId, string $todayYmd): bool
            {
                foreach ($this->userPositions as $up) {
                    if ($up->userId === $userId && $up->positionId === $positionId && $up->validFrom <= $todayYmd && ($up->validUntil === null || $up->validUntil >= $todayYmd)) {
                        return true;
                    }
                }
                return false;
            }

            public function findEntitlementById(int $id): ?IrmEntitlement { return $this->entitlements[$id] ?? null; }

            public function findEntitlementsByCiId(int $ciId, bool $onlyActive = false, ?int $limit = null, int $offset = 0): array
            {
                return array_values(array_filter(
                    $this->entitlements,
                    static fn(IrmEntitlement $e): bool => $e->ciId === $ciId && (!$onlyActive || $e->isActive)
                ));
            }

            public function insertEntitlement(CreateIrmEntitlementDto $dto): int
            {
                $id = ++$this->nextEntId;
                $now = $this->clock->now();
                $this->entitlements[$id] = new IrmEntitlement(
                    id: $id, ciId: $dto->ciId, name: $dto->name, identifier: $dto->identifier,
                    description: $dto->description, riskLevel: $dto->riskLevel,
                    isAutoProvisionable: $dto->isAutoProvisionable, provisioningType: $dto->provisioningType,
                    provisioningTarget: $dto->provisioningTarget, isActive: $dto->isActive,
                    createdAt: $now, updatedAt: $now,
                );
                return $id;
            }

            public function addPositionEntitlement(int $positionId, int $entitlementId): bool
            {
                $k = "{$positionId}_{$entitlementId}";
                if (isset($this->positionEntitlements[$k])) {
                    return false;
                }
                $this->positionEntitlements[$k] = true;
                return true;
            }

            public function countPositionEntitlementsByCiId(int $ciId): int
            {
                $cnt = 0;
                foreach (array_keys($this->positionEntitlements) as $k) {
                    [, $eid] = explode('_', $k);
                    $ent = $this->entitlements[(int) $eid] ?? null;
                    if ($ent !== null && $ent->ciId === $ciId) {
                        $cnt++;
                    }
                }
                return $cnt;
            }

            public function countBlockingIrmRecordsForCi(int $ciId): array
            {
                $activeUe = 0;
                foreach ($this->userEntitlements as $ue) {
                    $ent = $this->entitlements[$ue->entitlementId] ?? null;
                    if ($ent !== null && $ent->ciId === $ciId && in_array($ue->status, [IrmEntitlementStatus::ACTIVE, IrmEntitlementStatus::PENDING_PROVISIONING], true)) {
                        $activeUe++;
                    }
                }
                $activeCamp = 0;
                foreach ($this->campaigns as $c) {
                    if ($c->ciId === $ciId && $c->status === IrmCampaignStatus::ACTIVE) {
                        $activeCamp++;
                    }
                }
                return [
                    'active_user_entitlements' => $activeUe,
                    'position_entitlements'    => $this->countPositionEntitlementsByCiId($ciId),
                    'active_campaigns'         => $activeCamp,
                    'active_schedule'          => $ciId === 100 && $this->hasActiveScheduleForCi100,
                ];
            }

            public function findActiveOrPendingEntitlementStatusesForUser(int $userId): array
            {
                $out = [];
                foreach ($this->userEntitlements as $ue) {
                    if ($ue->userId !== $userId) {
                        continue;
                    }
                    if ($ue->status === IrmEntitlementStatus::ACTIVE) {
                        $out[$ue->entitlementId] = 'active';
                    } elseif ($ue->status === IrmEntitlementStatus::PENDING_PROVISIONING) {
                        $out[$ue->entitlementId] = 'pending';
                    }
                }
                return $out;
            }

            public function findActiveUserEntitlementsByCi(int $ciId): array
            {
                $out = [];
                foreach ($this->userEntitlements as $ue) {
                    $ent = $this->entitlements[$ue->entitlementId] ?? null;
                    if ($ent !== null && $ent->ciId === $ciId && $ue->status === IrmEntitlementStatus::ACTIVE) {
                        $out[] = $ue;
                    }
                }
                return $out;
            }

            public function findUserEntitlementById(int $id): ?IrmUserEntitlement { return $this->userEntitlements[$id] ?? null; }

            public function insertUserEntitlement(
                int $userId,
                int $entitlementId,
                IrmAssignmentType $assignmentType,
                ?int $sourcePositionId,
                ?int $ticketId,
                IrmEntitlementStatus $status,
                string $validFrom,
                ?string $validUntil = null,
            ): int {
                $id = ++$this->nextUeId;
                $now = $this->clock->now();
                $this->userEntitlements[$id] = new IrmUserEntitlement(
                    id: $id, userId: $userId, entitlementId: $entitlementId,
                    assignmentType: $assignmentType, sourcePositionId: $sourcePositionId,
                    ticketId: $ticketId, status: $status, validFrom: $validFrom, validUntil: $validUntil,
                    lastCertifiedAt: null, lastCertifiedBy: null, createdAt: $now, updatedAt: $now,
                );
                return $id;
            }

            public function certifyUserEntitlement(int $id, int $certifiedByUserId, DateTimeImmutable $certifiedAt): void
            {
                if (!isset($this->userEntitlements[$id])) {
                    return;
                }
                $u = $this->userEntitlements[$id];
                $this->userEntitlements[$id] = new IrmUserEntitlement(
                    $u->id, $u->userId, $u->entitlementId, $u->assignmentType, $u->sourcePositionId, $u->ticketId,
                    $u->status, $u->validFrom, $u->validUntil, $certifiedAt, $certifiedByUserId, $u->createdAt, $certifiedAt,
                );
            }

            public function updateUserEntitlementStatus(int $id, IrmEntitlementStatus $status): void
            {
                if (!isset($this->userEntitlements[$id])) {
                    return;
                }
                $u = $this->userEntitlements[$id];
                $this->userEntitlements[$id] = new IrmUserEntitlement(
                    $u->id, $u->userId, $u->entitlementId, $u->assignmentType, $u->sourcePositionId, $u->ticketId,
                    $status, $u->validFrom, $u->validUntil, $u->lastCertifiedAt, $u->lastCertifiedBy, $u->createdAt, $this->clock->now(),
                );
            }

            public function insertQueueItem(int $userEntitlementId, IrmQueueAction $action, \App\Enums\IrmQueueStatus $status = \App\Enums\IrmQueueStatus::PENDING, ?int $requestedByUserId = null): int
            {
                $id = count($this->queueItems) + 1;
                $this->queueItems[] = ['id' => $id, 'ue_id' => $userEntitlementId, 'action' => $action];
                return $id;
            }

            public function insertCampaign(CreateCertificationCampaignDto $dto): int
            {
                $id = $this->nextCampId++;
                $now = $this->clock->now();
                $ci = $this->cmdbRepo->findById($dto->ciId);
                $this->campaigns[$id] = new IrmCertificationCampaign(
                    id: $id, name: $dto->name, ciId: $dto->ciId, reviewerId: $dto->reviewerId,
                    deadline: $dto->deadline, status: IrmCampaignStatus::ACTIVE, createdAt: $now,
                    ciName: $ci?->name ?? 'CI', reviewerName: $this->users[$dto->reviewerId]->fullName() ?? 'Reviewer',
                    campaignType: $dto->campaignType, targetSnapshotId: $dto->targetSnapshotId,
                    triggerSource: $dto->triggerSource, scheduledDueDate: $dto->scheduledDueDate,
                    currentPhase: $dto->campaignType->initialPhase(),
                );
                $this->items[$id] = [];
                return $id;
            }

            public function insertCertificationItem(
                int $campaignId,
                ?int $userEntitlementId = null,
                IrmDeltaStatus $deltaStatus = IrmDeltaStatus::CONFORM,
                ?int $snapshotItemId = null,
                ?string $targetUserIdentifier = null,
                ?string $targetEntitlementIdentifier = null,
                ?string $targetAccountName = null,
                ?int $userId = null,
                ?int $entitlementId = null,
            ): int {
                $camp = $this->campaigns[$campaignId] ?? null;
                $phase = $camp !== null && $camp->campaignType === IrmCampaignType::SOLL_IST
                    ? IrmCampaignPhase::SOLL_IST
                    : IrmCampaignPhase::SOLL_SOLL;
                return $this->insertCertificationItemForPhase(
                    campaignId: $campaignId, reviewPhase: $phase, userEntitlementId: $userEntitlementId,
                    deltaStatus: $deltaStatus, snapshotItemId: $snapshotItemId,
                    targetUserIdentifier: $targetUserIdentifier, targetEntitlementIdentifier: $targetEntitlementIdentifier,
                    targetAccountName: $targetAccountName, userId: $userId, entitlementId: $entitlementId,
                );
            }

            public function insertCertificationItemForPhase(
                int $campaignId,
                IrmCampaignPhase $reviewPhase,
                ?int $userEntitlementId = null,
                IrmDeltaStatus $deltaStatus = IrmDeltaStatus::CONFORM,
                ?int $snapshotItemId = null,
                ?string $targetUserIdentifier = null,
                ?string $targetEntitlementIdentifier = null,
                ?string $targetAccountName = null,
                ?int $userId = null,
                ?int $entitlementId = null,
                IrmDecision $decision = IrmDecision::PENDING,
                ?string $comment = null,
                ?int $decidedBy = null,
                ?DateTimeImmutable $decidedAt = null,
                bool $isAutoResolved = false,
                bool $isCapturedInReview = false,
            ): int {
                $id = $this->nextItemId++;
                $u = $userId !== null ? ($this->users[$userId] ?? null) : null;
                $e = $entitlementId !== null ? ($this->entitlements[$entitlementId] ?? null) : null;
                $ue = $userEntitlementId !== null ? ($this->userEntitlements[$userEntitlementId] ?? null) : null;
                $this->items[$campaignId][] = new IrmCertificationItem(
                    id: $id, campaignId: $campaignId, userEntitlementId: $userEntitlementId,
                    decision: $decision, comment: $comment, decidedAt: $decidedAt, decidedBy: $decidedBy,
                    userId: $userId, userName: $u?->fullName(), userEmail: $u?->email,
                    entitlementId: $entitlementId, entitlementName: $e?->name, entitlementIdentifier: $e?->identifier,
                    riskLevel: $e?->riskLevel, assignmentType: $ue?->assignmentType,
                    snapshotItemId: $snapshotItemId, deltaStatus: $deltaStatus,
                    targetUserIdentifier: $targetUserIdentifier, targetEntitlementIdentifier: $targetEntitlementIdentifier,
                    targetAccountName: $targetAccountName,
                    reviewPhase: $reviewPhase, isAutoResolved: $isAutoResolved, isCapturedInReview: $isCapturedInReview,
                );
                return $id;
            }

            public function findCampaignById(int $id): ?IrmCertificationCampaign
            {
                if (!isset($this->campaigns[$id])) {
                    return null;
                }
                $c = $this->campaigns[$id];
                $list = $this->items[$id] ?? [];
                $pending = 0; $confirmed = 0; $revoked = 0;
                foreach ($list as $it) {
                    if ($it->decision === IrmDecision::PENDING) { $pending++; }
                    elseif (in_array($it->decision, [IrmDecision::CONFIRMED, IrmDecision::REGULARIZED], true)) { $confirmed++; }
                    elseif ($it->decision === IrmDecision::REVOKED) { $revoked++; }
                }
                return new IrmCertificationCampaign(
                    id: $c->id, name: $c->name, ciId: $c->ciId, reviewerId: $c->reviewerId, deadline: $c->deadline,
                    status: $c->status, createdAt: $c->createdAt, ciName: $c->ciName, reviewerName: $c->reviewerName,
                    totalItems: count($list), pendingItems: $pending, confirmedItems: $confirmed, revokedItems: $revoked,
                    campaignType: $c->campaignType, targetSnapshotId: $c->targetSnapshotId,
                    triggerSource: $c->triggerSource, scheduledDueDate: $c->scheduledDueDate, completedAt: $c->completedAt,
                    currentPhase: $c->currentPhase, phase1CompletedAt: $c->phase1CompletedAt,
                    phase1CompletedBy: $c->phase1CompletedBy, zeroSollJustification: $c->zeroSollJustification,
                );
            }

            public function findCertificationItems(int $campaignId): array { return $this->items[$campaignId] ?? []; }

            public function findCertificationItemById(int $itemId): ?IrmCertificationItem
            {
                foreach ($this->items as $list) {
                    foreach ($list as $it) {
                        if ($it->id === $itemId) { return $it; }
                    }
                }
                return null;
            }

            public function decideCertificationItem(int $itemId, IrmDecision $decision, ?string $comment, int $decidedByUserId, DateTimeImmutable $decidedAt, bool $isOverride = false): void
            {
                foreach ($this->items as $cid => $list) {
                    foreach ($list as $idx => $it) {
                        if ($it->id === $itemId) {
                            $this->items[$cid][$idx] = new IrmCertificationItem(
                                id: $it->id, campaignId: $it->campaignId, userEntitlementId: $it->userEntitlementId,
                                decision: $decision, comment: $comment, decidedAt: $decidedAt, decidedBy: $decidedByUserId,
                                userId: $it->userId, userName: $it->userName, userEmail: $it->userEmail,
                                entitlementId: $it->entitlementId, entitlementName: $it->entitlementName,
                                entitlementIdentifier: $it->entitlementIdentifier, riskLevel: $it->riskLevel,
                                assignmentType: $it->assignmentType, snapshotItemId: $it->snapshotItemId,
                                deltaStatus: $it->deltaStatus, targetUserIdentifier: $it->targetUserIdentifier,
                                targetEntitlementIdentifier: $it->targetEntitlementIdentifier, targetAccountName: $it->targetAccountName,
                                isOverride: $isOverride, reviewPhase: $it->reviewPhase,
                                isAutoResolved: $it->isAutoResolved, isCapturedInReview: $it->isCapturedInReview,
                            );
                            return;
                        }
                    }
                }
            }

            public function resetCertificationItem(int $itemId): void
            {
                foreach ($this->items as $cid => $list) {
                    foreach ($list as $idx => $it) {
                        if ($it->id === $itemId) {
                            $this->items[$cid][$idx] = new IrmCertificationItem(
                                id: $it->id, campaignId: $it->campaignId, userEntitlementId: $it->userEntitlementId,
                                decision: IrmDecision::PENDING, comment: null, decidedAt: null, decidedBy: null,
                                userId: $it->userId, userName: $it->userName, userEmail: $it->userEmail,
                                entitlementId: $it->entitlementId, entitlementName: $it->entitlementName,
                                entitlementIdentifier: $it->entitlementIdentifier, riskLevel: $it->riskLevel,
                                assignmentType: $it->assignmentType, snapshotItemId: $it->snapshotItemId,
                                deltaStatus: $it->deltaStatus, targetUserIdentifier: $it->targetUserIdentifier,
                                targetEntitlementIdentifier: $it->targetEntitlementIdentifier, targetAccountName: $it->targetAccountName,
                                isOverride: false, reviewPhase: $it->reviewPhase,
                                isAutoResolved: false, isCapturedInReview: $it->isCapturedInReview,
                            );
                            return;
                        }
                    }
                }
            }

            public function advanceCampaignToPhase2(int $campaignId, int $actorUserId, DateTimeImmutable $completedAtUtc, ?int $targetSnapshotId = null, ?string $zeroSollJustification = null): void
            {
                $c = $this->campaigns[$campaignId];
                $this->campaigns[$campaignId] = new IrmCertificationCampaign(
                    id: $c->id, name: $c->name, ciId: $c->ciId, reviewerId: $c->reviewerId, deadline: $c->deadline,
                    status: $c->status, createdAt: $c->createdAt, ciName: $c->ciName, reviewerName: $c->reviewerName,
                    campaignType: $c->campaignType, targetSnapshotId: $targetSnapshotId ?? $c->targetSnapshotId,
                    triggerSource: $c->triggerSource, scheduledDueDate: $c->scheduledDueDate, completedAt: $c->completedAt,
                    currentPhase: IrmCampaignPhase::SOLL_IST, phase1CompletedAt: $completedAtUtc,
                    phase1CompletedBy: $actorUserId, zeroSollJustification: $zeroSollJustification ?? $c->zeroSollJustification,
                );
            }

            public function recordZeroSollJustification(int $campaignId, string $justification): void
            {
                $c = $this->campaigns[$campaignId];
                $this->campaigns[$campaignId] = new IrmCertificationCampaign(
                    id: $c->id, name: $c->name, ciId: $c->ciId, reviewerId: $c->reviewerId, deadline: $c->deadline,
                    status: $c->status, createdAt: $c->createdAt, ciName: $c->ciName, reviewerName: $c->reviewerName,
                    campaignType: $c->campaignType, targetSnapshotId: $c->targetSnapshotId,
                    triggerSource: $c->triggerSource, scheduledDueDate: $c->scheduledDueDate, completedAt: $c->completedAt,
                    currentPhase: $c->currentPhase, phase1CompletedAt: $c->phase1CompletedAt,
                    phase1CompletedBy: $c->phase1CompletedBy, zeroSollJustification: $justification,
                );
            }

            public function updateCampaignStatus(int $campaignId, IrmCampaignStatus $status, ?DateTimeImmutable $completedAtUtc = null): void
            {
                $c = $this->campaigns[$campaignId];
                $this->campaigns[$campaignId] = new IrmCertificationCampaign(
                    id: $c->id, name: $c->name, ciId: $c->ciId, reviewerId: $c->reviewerId, deadline: $c->deadline,
                    status: $status, createdAt: $c->createdAt, ciName: $c->ciName, reviewerName: $c->reviewerName,
                    campaignType: $c->campaignType, targetSnapshotId: $c->targetSnapshotId,
                    triggerSource: $c->triggerSource, scheduledDueDate: $c->scheduledDueDate,
                    completedAt: $status === IrmCampaignStatus::COMPLETED ? ($completedAtUtc ?? $this->clock->now()) : null,
                    currentPhase: $c->currentPhase, phase1CompletedAt: $c->phase1CompletedAt,
                    phase1CompletedBy: $c->phase1CompletedBy, zeroSollJustification: $c->zeroSollJustification,
                );
            }

            public function checkAndUpdateCampaignCompletion(int $campaignId): void
            {
                $c = $this->campaigns[$campaignId] ?? null;
                if ($c === null || $c->status !== IrmCampaignStatus::ACTIVE) {
                    return;
                }
                if ($c->campaignType === IrmCampaignType::COMBINED && $c->currentPhase === IrmCampaignPhase::SOLL_SOLL) {
                    return;
                }
                $list = $this->items[$campaignId] ?? [];
                if ($list === []) {
                    return;
                }
                foreach ($list as $it) {
                    if ($it->decision === IrmDecision::PENDING) {
                        return;
                    }
                }
                $this->updateCampaignStatus($campaignId, IrmCampaignStatus::COMPLETED, $this->clock->now());
            }

            public function findLatestCompletedCampaignsIndexedByCiId(): array { return []; }
        };

        $targetSysRepo = new class($pdo) extends IrmTargetSystemRepository {
            /** @var array<int, IrmTargetSystemSnapshot> */
            public array $snapshots = [];
            /** @var array<int, list<IrmTargetSystemSnapshotItem>> */
            public array $snapshotItems = [];

            public function findSnapshotById(int $id): ?IrmTargetSystemSnapshot { return $this->snapshots[$id] ?? null; }
            public function findSnapshotItems(int $snapshotId): array { return $this->snapshotItems[$snapshotId] ?? []; }
        };

        $targetSysService = new class($pdo, $targetSysRepo, $irmRepo, $cmdbRepo, $userRepo, $auditLogger, $clock) extends IrmTargetSystemService {
            public function __construct(
                PDO $pdo,
                private IrmTargetSystemRepository $tRepo,
                private IrmRepository $iRepo,
                CmdbRepository $cmdbRepo,
                UserRepository $userRepo,
                AuditLoggerService $auditLogger,
                ClockInterface $clock,
            ) {
                parent::__construct($pdo, $tRepo, $iRepo, $cmdbRepo, $userRepo, $auditLogger, $clock);
            }

            public function getActiveSollMapForCi(int $ciId, array $excludedKeys = []): array
            {
                $map = [];
                foreach ($this->iRepo->findActiveUserEntitlementsByCi($ciId) as $ue) {
                    $key = "u{$ue->userId}_e{$ue->entitlementId}";
                    if (isset($excludedKeys[$key])) {
                        continue;
                    }
                    $map[$key] = [
                        'user_entitlement_id' => $ue->id,
                        'user_id'             => $ue->userId,
                        'entitlement_id'      => $ue->entitlementId,
                        'assignment_type'     => $ue->assignmentType->value,
                    ];
                }
                return $map;
            }
        };

        $ticketRepo = new class($pdo) extends TicketRepository {
            public array $createdTickets = [];
            public function insertTicket(
                string $ticketNumber,
                \App\Enums\TicketType $type,
                ?int $catalogItemId,
                int $requesterId,
                ?int $assignedAgentId,
                string $title,
                string $description,
                ?string $category,
                \App\Enums\TicketStatus $status,
                \App\Enums\Impact $impact,
                \App\Enums\Urgency $urgency,
                \App\Enums\Priority $priority,
                ?array $customFields,
                DateTimeImmutable $nowUtc,
                int $serviceCenterId = 1,
                ?int $parentTicketId = null,
                bool $isSlaExempt = false,
            ): int {
                $id = count($this->createdTickets) + 1;
                $this->createdTickets[$id] = ['title' => $title, 'custom_fields' => $customFields];
                return $id;
            }
            public function nextTicketNumber(string $prefix, DateTimeImmutable $nowUtc): string { return $prefix . '#2026-07-01-0001'; }
            public function updateTicketNumber(int $ticketId, string $ticketNumber): void {}
        };

        $schedRepo = new class($pdo, $clock) extends IrmCertificationScheduleRepository {
            /** @var array<int, IrmCertificationSchedule> */
            public array $byCi = [];
            public int $advanceCalls = 0;
            private int $nextId = 1;
            public function __construct(PDO $pdo, private ClockInterface $clock) { parent::__construct($pdo); }
            public function findByCiId(int $ciId): ?IrmCertificationSchedule { return $this->byCi[$ciId] ?? null; }
            public function upsert(
                SaveCertificationScheduleDto $dto,
                int $actorUserId,
                DateTimeImmutable $nowUtc,
                ?DateTimeImmutable $lastCompletedAt = null,
                ?int $lastCompletedCampaignId = null,
            ): int {
                $existing = $this->byCi[$dto->ciId] ?? null;
                $id = $existing?->id ?? $this->nextId++;
                $s = new IrmCertificationSchedule(
                    id: $id, ciId: $dto->ciId, intervalType: $dto->intervalType, campaignType: $dto->campaignType,
                    nextDueDate: $dto->nextDueDate, defaultReviewerId: $dto->defaultReviewerId,
                    deadlineDaysOverride: $dto->deadlineDaysOverride, autoStartOnFreshSnapshot: $dto->autoStartOnFreshSnapshot,
                    lastCompletedAt: $lastCompletedAt ?? $existing?->lastCompletedAt,
                    lastCompletedCampaignId: $lastCompletedCampaignId ?? $existing?->lastCompletedCampaignId,
                    lastBlockerCode: null, lastBlockerMessage: null, updatedBy: $actorUserId,
                    createdAt: $existing?->createdAt ?? $nowUtc, updatedAt: $nowUtc,
                );
                $this->byCi[$dto->ciId] = $s;
                return $id;
            }
            public function updateCompletionAndNextDue(
                int $scheduleId,
                ?string $nextDueDate,
                DateTimeImmutable $completedAtUtc,
                int $campaignId,
                DateTimeImmutable $nowUtc,
            ): void {
                $this->advanceCalls++;
                foreach ($this->byCi as $ciId => $s) {
                    if ($s->id === $scheduleId) {
                        $this->byCi[$ciId] = new IrmCertificationSchedule(
                            $s->id, $s->ciId, $s->intervalType, $s->campaignType, $nextDueDate, $s->defaultReviewerId,
                            $s->deadlineDaysOverride, $s->autoStartOnFreshSnapshot, $completedAtUtc, $campaignId,
                            null, null, $s->updatedBy, $s->createdAt, $nowUtc,
                        );
                    }
                }
            }
        };

        $scheduleService = new IrmCertificationScheduleService(
            pdo:                $pdo,
            scheduleRepository: $schedRepo,
            irmRepository:      $irmRepo,
            cmdbRepository:     $cmdbRepo,
            userRepository:     $userRepo,
            auditLogger:        $auditLogger,
            clock:              $clock,
        );

        $irmService = new IrmService(
            pdo:                 $pdo,
            irmRepository:       $irmRepo,
            ticketRepository:    $ticketRepo,
            cmdbRepository:      $cmdbRepo,
            userRepository:      $userRepo,
            auditLogger:         $auditLogger,
            clock:               $clock,
            targetSystemService: $targetSysService,
            scheduleRepository:  $schedRepo,
        );

        $cmdbService = new CmdbService(
            pdo:            $pdo,
            cmdbRepository: $cmdbRepo,
            auditLogger:    $auditLogger,
            clock:          $clock,
        );

        return [
            'clock'            => $clock,
            'pdo'              => $pdo,
            'auditLogs'        => $auditStore,
            'cmdbRepo'         => $cmdbRepo,
            'irmRepo'          => $irmRepo,
            'targetSysRepo'    => $targetSysRepo,
            'ticketRepo'       => $ticketRepo,
            'schedRepo'        => $schedRepo,
            'cmdbService'      => $cmdbService,
            'irmService'       => $irmService,
            'scheduleService'  => $scheduleService,
        ];
    }

    private function testCiAccessControlClassificationAndGuards(): void
    {
        $h = $this->buildHarness();
        $cmdbService = $h['cmdbService'];
        $irmService = $h['irmService'];
        $scheduleService = $h['scheduleService'];
        $irmRepo = $h['irmRepo'];
        $cmdbRepo = $h['cmdbRepo'];

        // 1. CI 100 (YES) mit aktivem User-Entitlement -> Wechsel auf NO strikt blockiert
        $ueId = $irmRepo->insertUserEntitlement(5, 200, IrmAssignmentType::DIRECT_EXCEPTION, null, null, IrmEntitlementStatus::ACTIVE, '2026-01-01');
        $blockedByUe = false;
        try {
            $cmdbService->updateAccessControlStatus(
                new UpdateCiAccessControlDto(100, CiAccessControlStatus::NO, 'Kein Berechtigungssystem mehr'),
                actorUserId: 1,
                irmRepo: $irmRepo,
            );
        } catch (ValidationException) {
            $blockedByUe = true;
        }
        $this->assertTrue($blockedByUe, 'yes -> no blocked while active user entitlement exists');

        // User-Entitlement entfernen, aber Stellen-Sollkonzept vorhanden -> weiterhin blockiert
        unset($irmRepo->userEntitlements[$ueId]);
        $irmRepo->addPositionEntitlement(20, 200);
        $blockedByPos = false;
        try {
            $cmdbService->updateAccessControlStatus(
                new UpdateCiAccessControlDto(100, CiAccessControlStatus::NO, 'Begründung'),
                actorUserId: 1,
                irmRepo: $irmRepo,
            );
        } catch (ValidationException) {
            $blockedByPos = true;
        }
        $this->assertTrue($blockedByPos, 'yes -> no blocked while position blueprint entitlement exists');

        // Stellen-Sollkonzept entfernen, aber aktiver Turnus -> weiterhin blockiert
        $irmRepo->positionEntitlements = [];
        $irmRepo->hasActiveScheduleForCi100 = true;
        $blockedBySched = false;
        try {
            $cmdbService->updateAccessControlStatus(
                new UpdateCiAccessControlDto(100, CiAccessControlStatus::NO, 'Begründung'),
                actorUserId: 1,
                irmRepo: $irmRepo,
            );
        } catch (ValidationException) {
            $blockedBySched = true;
        }
        $this->assertTrue($blockedBySched, 'yes -> no blocked while active schedule exists');

        // Keine IRM-Datensätze mehr, aber Begründung leer -> blockiert!
        $irmRepo->hasActiveScheduleForCi100 = false;
        $blockedNoReason = false;
        try {
            $cmdbService->updateAccessControlStatus(
                new UpdateCiAccessControlDto(100, CiAccessControlStatus::NO, '   '),
                actorUserId: 1,
                irmRepo: $irmRepo,
            );
        } catch (ValidationException) {
            $blockedNoReason = true;
        }
        $this->assertTrue($blockedNoReason, 'yes -> no requires mandatory justification');

        // Mit Begründung erfolgreich -> Status NO + Audit-Log
        $updated = $cmdbService->updateAccessControlStatus(
            new UpdateCiAccessControlDto(100, CiAccessControlStatus::NO, 'Abgelöst durch rein passive Anzeige'),
            actorUserId: 1,
            irmRepo: $irmRepo,
        );
        $this->assertEquals(CiAccessControlStatus::NO, $updated->accessControlStatus, 'yes -> no succeeded with reason');
        $acAudits = array_filter($h['auditLogs']->entries, static fn(RecordAuditLogDto $a): bool => $a->action === 'ci_access_control_updated');
        $this->assertEquals(1, count($acAudits), 'ci_access_control_updated audit log recorded');

        // 2. CI 102 (NO) blockiert sowohl Turnus-Aktivierung als auch Kampagnenstart
        $schedBlockedOnNo = false;
        try {
            $scheduleService->saveSchedule(
                new SaveCertificationScheduleDto(102, IrmCertificationInterval::ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-12-01'),
                actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
            );
        } catch (ValidationException) {
            $schedBlockedOnNo = true;
        }
        $this->assertTrue($schedBlockedOnNo, 'Schedule activation blocked on access_control_status = no');

        $campBlockedOnNo = false;
        try {
            $irmService->createCampaign(
                new CreateCertificationCampaignDto('Monitor Check', 102, 2, '2026-07-20', IrmCampaignType::SOLL_SOLL),
                actorUserId: 1,
            );
        } catch (ValidationException) {
            $campBlockedOnNo = true;
        }
        $this->assertTrue($campBlockedOnNo, 'Campaign creation blocked on access_control_status = no');

        // 3. CI 101 (UNKNOWN) wird bei Turnus-Aktivierung automatisch auf YES hochgestuft (mit Audit-Log)
        $scheduleService->saveSchedule(
            new SaveCertificationScheduleDto(101, IrmCertificationInterval::SEMI_ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-12-01'),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );
        $this->assertEquals(CiAccessControlStatus::YES, $cmdbRepo->findById(101)?->accessControlStatus, 'UNKNOWN auto-promoted to YES on schedule activation');
        $promoAudits = array_filter($h['auditLogs']->entries, static fn(RecordAuditLogDto $a): bool => $a->action === 'ci_access_control_auto_promoted');
        $this->assertTrue(count($promoAudits) >= 1, 'Auto-promotion recorded in audit_logs');
    }

    private function testSollCaptureInPhase1AndFourEyesSelfBenefitBlock(): void
    {
        $h = $this->buildHarness();
        $irmService = $h['irmService'];
        $irmRepo = $h['irmRepo'];
        $cmdbRepo = $h['cmdbRepo'];

        // Kampagne auf CI 101 (UNKNOWN, 0 aktive Soll-Rechte) starten -> erlaubt & stuft CI 101 auf YES hoch!
        $camp = $irmService->createCampaign(
            new CreateCertificationCampaignDto('Erstaufbau Sollkonzept', 101, 2, '2026-07-20', IrmCampaignType::SOLL_SOLL),
            actorUserId: 1,
        );
        $this->assertEquals(IrmCampaignStatus::ACTIVE, $camp->status, '0-entitlement Soll-Soll campaign starts active in Phase 1');
        $this->assertEquals(CiAccessControlStatus::YES, $cmdbRepo->findById(101)?->accessControlStatus, 'UNKNOWN CI promoted to YES on campaign start');

        // Abschluss ohne Soll-Konzept muss scheitern
        $blockedComplete = false;
        try {
            $irmService->completeSollSollCampaign($camp->id, reviewerId: 2);
        } catch (ValidationException) {
            $blockedComplete = true;
        }
        $this->assertTrue($blockedComplete, 'Completing empty Soll-Soll campaign blocked without Soll-Konzept or Zero-Soll');

        // Fehlende CI-Berechtigung direkt aus der Kampagne im Katalog anlegen
        $newEnt = $irmService->createEntitlementInCampaign(
            campaignId: $camp->id,
            reviewerId: 2,
            dto: new CreateIrmEntitlementDto(
                ciId: 999, // wird serverseitig strikt auf campaign->ciId (101) gezwungen
                name: 'Portal Sachbearbeiter',
                identifier: 'PORTAL_CLERK',
                description: 'Standardzugriff',
                riskLevel: IrmRiskLevel::LOW,
                isAutoProvisionable: false,
                provisioningType: IrmProvisioningType::MANUAL_TICKET,
            ),
        );
        $this->assertEquals(101, $newEnt->ciId, 'In-campaign created entitlement is strictly scoped to campaign CI');

        // F-133 Fail-Closed Default: Aktive Selbst-Bereitstellung (PROVISION) für Einzelperson = Reviewer (User 2) -> AuthorizationException!
        $selfUserBlocked = false;
        try {
            $irmService->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
                campaignId: $camp->id, reviewerId: 2, recipientType: 'user',
                entitlementId: $newEnt->id, provisionMode: IrmSollCaptureProvisionMode::PROVISION,
                justification: 'Eigenbedarf im Review', targetUserId: 2,
                actorPermissions: ['irm.entitlements.manage'], actorRoleSlug: 'teamlead',
            ));
        } catch (AuthorizationException) {
            $selfUserBlocked = true;
        }
        $this->assertTrue($selfUserBlocked, 'Fail-Closed default blocks reviewer from self-provisioning entitlement for themselves');

        // F-133 Fail-Closed Default: Aktive Selbst-Bereitstellung (PROVISION) für Stelle 10 (vom Reviewer aktiv besetzt) -> AuthorizationException!
        $selfPosBlocked = false;
        try {
            $irmService->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
                campaignId: $camp->id, reviewerId: 2, recipientType: 'position',
                entitlementId: $newEnt->id, provisionMode: IrmSollCaptureProvisionMode::PROVISION,
                justification: 'Versuch für eigene Stelle', targetPositionId: 10,
                actorPermissions: ['irm.positions.manage', 'irm.entitlements.manage'], actorRoleSlug: 'teamlead',
            ));
        } catch (AuthorizationException) {
            $selfPosBlocked = true;
        }
        $this->assertTrue($selfPosBlocked, 'Fail-Closed default blocks reviewer from self-provisioning entitlement for a position they actively hold');

        // Nacherfassung für Einzelperson (Alice, User 5) im Modus document_only -> active, 0 Queue-Jobs, isCapturedInReview = true
        $resUserDoc = $irmService->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
            campaignId: $camp->id, reviewerId: 2, recipientType: 'user',
            entitlementId: $newEnt->id, provisionMode: IrmSollCaptureProvisionMode::DOCUMENT_ONLY,
            justification: 'Bereits im Zielsystem für Sonderprojekt vorhanden', targetUserId: 5, validUntil: '2026-12-31',
        ));
        $this->assertEquals(1, $resUserDoc['created_items'], 'User capture creates 1 confirmed Phase-1 item');
        $this->assertEquals(0, $resUserDoc['queued_grants'], 'document_only creates 0 provisioning queue jobs');
        $this->assertEquals(0, count($irmRepo->queueItems), 'Queue remains empty for document_only');

        // Duplikatschutz: selbe Berechtigung für Alice erneut -> ValidationException
        $dupUserBlocked = false;
        try {
            $irmService->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
                campaignId: $camp->id, reviewerId: 2, recipientType: 'user',
                entitlementId: $newEnt->id, provisionMode: IrmSollCaptureProvisionMode::DOCUMENT_ONLY,
                justification: 'Doppelter Eintrag', targetUserId: 5,
            ));
        } catch (ValidationException) {
            $dupUserBlocked = true;
        }
        $this->assertTrue($dupUserBlocked, 'Duplicate user entitlement capture rejected');

        // Nacherfassung für organisatorische Stelle 20 (Buchhaltung: Alice + Bob) im Modus provision ->
        // Blueprint hinzugefügt, Alice übersprungen (hat Recht schon), Bob bekommt pending_provisioning + GRANT-Job!
        $resPosProv = $irmService->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
            campaignId: $camp->id, reviewerId: 2, recipientType: 'position',
            entitlementId: $newEnt->id, provisionMode: IrmSollCaptureProvisionMode::PROVISION,
            justification: 'Stellen-Sollkonzept Buchhaltung ergänzt', targetPositionId: 20,
            actorPermissions: ['irm.positions.manage', 'irm.entitlements.manage'], actorRoleSlug: 'teamlead',
        ));
        $this->assertTrue($resPosProv['added_position_blueprint'], 'Position blueprint entry added');
        $this->assertEquals(1, $resPosProv['created_items'], '1 new user item created for Bob (Alice already had it)');
        $this->assertEquals(1, $resPosProv['queued_grants'], '1 GRANT job enqueued in provision mode');
        $this->assertEquals(IrmQueueAction::GRANT, $irmRepo->queueItems[0]['action'], 'Queue job action is GRANT');

        $campItems = $irmRepo->findCertificationItems($camp->id);
        $this->assertEquals(2, count($campItems), '2 captured confirmed items in campaign');
        $this->assertTrue($campItems[0]->isCapturedInReview && $campItems[1]->isCapturedInReview, 'Both items marked is_captured_in_review');

        // Kampagne bleibt aktiv (kein vorzeitiger Auto-Abschluss), erst expliziter Abschluss schließt sie
        $this->assertEquals(IrmCampaignStatus::ACTIVE, $irmRepo->findCampaignById($camp->id)?->status, 'Campaign stays active for further captures');
        $completed = $irmService->completeSollSollCampaign($camp->id, reviewerId: 2);
        $this->assertEquals(IrmCampaignStatus::COMPLETED, $completed->status, 'Explicit completeSollSollCampaign closes campaign');
    }

    private function testZeroSollConfirmationStandaloneAndCombined(): void
    {
        $h = $this->buildHarness();
        $irmService = $h['irmService'];
        $scheduleService = $h['scheduleService'];
        $schedRepo = $h['schedRepo'];
        $targetSysRepo = $h['targetSysRepo'];
        $now = $h['clock']->now();

        // Turnus auf CI 100 anlegen
        $scheduleService->saveSchedule(
            new SaveCertificationScheduleDto(100, IrmCertificationInterval::ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-07-01'),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );

        // 1. Leere Soll-Soll-Kampagne auf CI 100
        $camp1 = $irmService->createCampaign(
            new CreateCertificationCampaignDto('Leeres Soll-Soll', 100, 2, '2026-07-20', IrmCampaignType::SOLL_SOLL),
            actorUserId: 1,
        );

        $shortRejected = false;
        try {
            $irmService->confirmZeroSoll($camp1->id, reviewerId: 2, justification: 'abc');
        } catch (ValidationException) {
            $shortRejected = true;
        }
        $this->assertTrue($shortRejected, 'Zero-Soll rejects justification shorter than 5 chars');

        $closed1 = $irmService->confirmZeroSoll($camp1->id, reviewerId: 2, justification: 'Anwendung befindet sich noch im Aufbau ohne Endbenutzer');
        $this->assertEquals(IrmCampaignStatus::COMPLETED, $closed1->status, 'Zero-Soll completes standalone Soll-Soll campaign');
        $this->assertEquals('Anwendung befindet sich noch im Aufbau ohne Endbenutzer', $closed1->zeroSollJustification, 'Zero-Soll justification persisted');
        $this->assertEquals('2027-07-01', $schedRepo->findByCiId(100)?->nextDueDate, 'Schedule advanced on Zero-Soll completion');

        // 2. Leere Kombi-Kampagne auf CI 100 mit Snapshot (1 Schattenrecht von Charlie) -> Zero-Soll schaltet in Phase 2!
        $targetSysRepo->snapshots[900] = new IrmTargetSystemSnapshot(
            id: 900, ciId: 100, importTemplateId: null, name: 'SAP Snapshot Juli', importedBy: 1,
            snapshotDate: '2026-07-01', filename: 'sap.csv', totalRecords: 1, matchedUsersCount: 1, unmatchedUsersCount: 0,
            notes: null, createdAt: $now,
        );
        $targetSysRepo->snapshotItems[900] = [
            new IrmTargetSystemSnapshotItem(1, 900, 'charlie@example.test', 'SAP_FIN_USER', 'Charlie Shadow', 'active', null, 7, 200, $now),
        ];

        $camp2 = $irmService->createCampaign(
            new CreateCertificationCampaignDto('Kombi Null-Soll', 100, 2, '2026-07-20', IrmCampaignType::COMBINED, targetSnapshotId: 900),
            actorUserId: 1,
        );
        $advanced = $irmService->confirmZeroSoll($camp2->id, reviewerId: 2, justification: 'Keine Benutzer sollen Zugriff haben');
        $this->assertEquals(IrmCampaignPhase::SOLL_IST, $advanced->currentPhase, 'Zero-Soll on Combined advances to Phase 2');
        $this->assertEquals(IrmCampaignStatus::ACTIVE, $advanced->status, 'Combined stays active in Phase 2 due to unauthorized Shadow item');
        $p2Items = array_values(array_filter(
            $h['irmRepo']->findCertificationItems($camp2->id),
            static fn(IrmCertificationItem $i): bool => $i->reviewPhase === IrmCampaignPhase::SOLL_IST
        ));
        $this->assertEquals(1, count($p2Items), 'Phase 2 generated 1 UNAUTHORIZED item for Charlie');
        $this->assertEquals(IrmDeltaStatus::UNAUTHORIZED, $p2Items[0]->deltaStatus, 'Charlie flagged UNAUTHORIZED against Null-Soll');
    }

    private function testCombinedTwoPhaseWorkflowAutoConformAndTimestampRevocation(): void
    {
        $h = $this->buildHarness('2026-07-01 10:00:00');
        $clock = $h['clock'];
        $irmService = $h['irmService'];
        $scheduleService = $h['scheduleService'];
        $irmRepo = $h['irmRepo'];
        $targetSysRepo = $h['targetSysRepo'];
        $schedRepo = $h['schedRepo'];
        $ticketRepo = $h['ticketRepo'];

        // Turnus auf CI 100 (COMBINED, halbjährlich)
        $scheduleService->saveSchedule(
            new SaveCertificationScheduleDto(100, IrmCertificationInterval::SEMI_ANNUAL, IrmCampaignType::COMBINED, '2026-07-01'),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );

        // Zwei bestehende aktive Soll-Rechte an CI 100: Alice (200) & Bob (201)
        $irmRepo->insertUserEntitlement(5, 200, IrmAssignmentType::POSITION_BASED, 20, null, IrmEntitlementStatus::ACTIVE, '2026-01-01');
        $irmRepo->insertUserEntitlement(6, 201, IrmAssignmentType::DIRECT_EXCEPTION, null, null, IrmEntitlementStatus::ACTIVE, '2026-01-01');

        // Snapshot #500 erstellt um 10:00 (enthält Alice:200, Bob:201, und Schattenrecht Charlie:200)
        $snap500At = new DateTimeImmutable('2026-07-01 10:00:00', new DateTimeZone('UTC'));
        $targetSysRepo->snapshots[500] = new IrmTargetSystemSnapshot(
            id: 500, ciId: 100, importTemplateId: null, name: 'SAP Alt-Snapshot 10:00', importedBy: 1,
            snapshotDate: '2026-07-01', filename: 'sap_10.csv', totalRecords: 3, matchedUsersCount: 3, unmatchedUsersCount: 0,
            notes: null, createdAt: $snap500At,
        );
        $targetSysRepo->snapshotItems[500] = [
            new IrmTargetSystemSnapshotItem(1, 500, 'alice@example.test', 'SAP_FIN_USER', 'Alice', 'active', null, 5, 200, $snap500At),
            new IrmTargetSystemSnapshotItem(2, 500, 'bob@example.test', 'SAP_AUDITOR', 'Bob', 'active', null, 6, 201, $snap500At),
            new IrmTargetSystemSnapshotItem(3, 500, 'charlie@example.test', 'SAP_FIN_USER', 'Charlie', 'active', null, 7, 200, $snap500At),
        ];

        // Snapshot #501 neuerer Snapshot um 14:00 (enthält weiterhin Bob:201, d. h. Entzug wurde noch nicht umgesetzt!)
        $snap501At = new DateTimeImmutable('2026-07-01 14:00:00', new DateTimeZone('UTC'));
        $targetSysRepo->snapshots[501] = new IrmTargetSystemSnapshot(
            id: 501, ciId: 100, importTemplateId: null, name: 'SAP Neu-Snapshot 14:00', importedBy: 1,
            snapshotDate: '2026-07-01', filename: 'sap_14.csv', totalRecords: 2, matchedUsersCount: 2, unmatchedUsersCount: 0,
            notes: null, createdAt: $snap501At,
        );
        $targetSysRepo->snapshotItems[501] = [
            new IrmTargetSystemSnapshotItem(10, 501, 'alice@example.test', 'SAP_FIN_USER', 'Alice', 'active', null, 5, 200, $snap501At),
            new IrmTargetSystemSnapshotItem(11, 501, 'bob@example.test', 'SAP_AUDITOR', 'Bob', 'active', null, 6, 201, $snap501At),
        ];

        // Start ohne Snapshot muss scheitern
        $noSnapBlocked = false;
        try {
            $irmService->createCampaign(
                new CreateCertificationCampaignDto('Ohne Snap', 100, 2, '2026-07-20', IrmCampaignType::COMBINED, targetSnapshotId: null),
                actorUserId: 1,
            );
        } catch (ValidationException) {
            $noSnapBlocked = true;
        }
        $this->assertTrue($noSnapBlocked, 'Combined campaign requires a target snapshot before start');

        // Start mit Snapshot #500 -> Phase 1 (SOLL_SOLL) mit 2 Einträgen (Alice & Bob)
        $camp = $irmService->createCampaign(
            new CreateCertificationCampaignDto('H2/2026 Kombi SAP', 100, 2, '2026-07-20', IrmCampaignType::COMBINED, targetSnapshotId: 500),
            actorUserId: 1,
        );
        $this->assertEquals(IrmCampaignPhase::SOLL_SOLL, $camp->currentPhase, 'Combined starts in Phase 1 (soll_soll)');
        $p1Items = $irmRepo->findCertificationItems($camp->id);
        $this->assertEquals(2, count($p1Items), 'Phase 1 seeded with 2 active Soll items');

        // Übergang in Phase 2 bei offenen Phase-1-Items muss blockieren
        $advanceBlocked = false;
        try {
            $irmService->advanceCombinedCampaignToPhase2($camp->id, reviewerId: 2);
        } catch (ValidationException) {
            $advanceBlocked = true;
        }
        $this->assertTrue($advanceBlocked, 'Advance to Phase 2 blocked while Phase-1 items are pending');

        // Zeit auf 12:00 setzen (NACH Snapshot #500 um 10:00, VOR Snapshot #501 um 14:00)
        $clock->set('2026-07-01 12:00:00');
        $aliceP1 = array_values(array_filter($p1Items, static fn(IrmCertificationItem $i): bool => $i->userId === 5))[0];
        $bobP1 = array_values(array_filter($p1Items, static fn(IrmCertificationItem $i): bool => $i->userId === 6))[0];

        $irmService->decideCertificationItem(new DecideCertificationItemDto($camp->id, $aliceP1->id, 2, IrmDecision::CONFIRMED));
        $irmService->decideCertificationItem(new DecideCertificationItemDto($camp->id, $bobP1->id, 2, IrmDecision::REVOKED, 'Nicht mehr erforderlich'));

        // Nach allen Phase-1-Entscheidungen bleibt Kombi-Kampagne ACTIVE in Phase 1, und Turnus wird noch NICHT weitergeschaltet!
        $afterP1 = $irmRepo->findCampaignById($camp->id);
        $this->assertEquals(IrmCampaignStatus::ACTIVE, $afterP1?->status, 'Combined campaign does not auto-complete after Phase 1');
        $this->assertEquals(IrmCampaignPhase::SOLL_SOLL, $afterP1?->currentPhase, 'Combined stays in Phase 1 until explicit advance');
        $this->assertEquals(0, $schedRepo->advanceCalls, 'Schedule NOT advanced before Phase 2 completes');

        // Expliziter Übergang Phase 1 -> Phase 2 mit Alt-Snapshot #500 (10:00 <= 12:00)
        $inPhase2 = $irmService->advanceCombinedCampaignToPhase2($camp->id, reviewerId: 2);
        $this->assertEquals(IrmCampaignPhase::SOLL_IST, $inPhase2->currentPhase, 'Campaign transitioned to Phase 2 (soll_ist)');
        $this->assertTrue($inPhase2->phase1CompletedAt !== null, 'phase1_completed_at timestamp recorded');
        $this->assertEquals(IrmCampaignStatus::ACTIVE, $inPhase2->status, 'Campaign stays active because Charlie UNAUTHORIZED is pending');

        $p2Items = array_values(array_filter(
            $irmRepo->findCertificationItems($camp->id),
            static fn(IrmCertificationItem $i): bool => $i->reviewPhase === IrmCampaignPhase::SOLL_IST
        ));
        $this->assertEquals(3, count($p2Items), 'Phase 2 generated 3 reconciliation items (Alice, Bob, Charlie)');

        $aliceP2 = array_values(array_filter($p2Items, static fn(IrmCertificationItem $i): bool => $i->userId === 5))[0];
        $bobP2 = array_values(array_filter($p2Items, static fn(IrmCertificationItem $i): bool => $i->userId === 6))[0];
        $charlieP2 = array_values(array_filter($p2Items, static fn(IrmCertificationItem $i): bool => $i->userId === 7))[0];

        $this->assertEquals(IrmDeltaStatus::CONFORM, $aliceP2->deltaStatus, 'Alice is CONFORM in Phase 2');
        $this->assertEquals(IrmDecision::CONFIRMED, $aliceP2->decision, 'Alice auto-confirmed from Phase 1');
        $this->assertTrue($aliceP2->isAutoResolved, 'Alice marked is_auto_resolved');

        $this->assertEquals(IrmDeltaStatus::UNAUTHORIZED, $bobP2->deltaStatus, 'Bob excluded from Soll -> UNAUTHORIZED');
        $this->assertEquals(IrmDecision::REVOKED, $bobP2->decision, 'Bob auto-revoked because snapshot (10:00) <= Phase-1 revocation (12:00)');
        $this->assertTrue($bobP2->isAutoResolved, 'Bob marked is_auto_resolved');
        $this->assertEquals(0, count($ticketRepo->createdTickets), 'No duplicate ticket created for Bob Phase-1 revocation');

        $this->assertEquals(IrmDeltaStatus::UNAUTHORIZED, $charlieP2->deltaStatus, 'Charlie is UNAUTHORIZED');
        $this->assertEquals(IrmDecision::PENDING, $charlieP2->decision, 'Charlie remains PENDING for reviewer action');

        // Phase-1-Freeze: Änderung oder Reset an Phase-1-Item ist jetzt streng gesperrt!
        $frozenBlocked = false;
        try {
            $irmService->resetCertificationItem($camp->id, $aliceP1->id, reviewerId: 2);
        } catch (ValidationException) {
            $frozenBlocked = true;
        }
        $this->assertTrue($frozenBlocked, 'Phase-1 items are strictly frozen once Phase 2 starts');

        // Offenes Phase-2-Item (Charlie) entziehen -> Kampagne schließt ab & Turnus schreitet fort (2026-07-01 -> 2027-01-01)!
        $irmService->decideCertificationItem(new DecideCertificationItemDto($camp->id, $charlieP2->id, 2, IrmDecision::REVOKED, 'Schattenrecht bereinigen'));
        $finalCamp = $irmRepo->findCampaignById($camp->id);
        $this->assertEquals(IrmCampaignStatus::COMPLETED, $finalCamp?->status, 'Combined campaign completes once all Phase-2 items decided');
        $this->assertEquals(1, $schedRepo->advanceCalls, 'Schedule advanced exactly once upon Phase-2 completion');
        $this->assertEquals('2027-01-01', $schedRepo->findByCiId(100)?->nextDueDate, 'Fixed calendar anchor advanced 2026-07-01 -> 2027-01-01');

        // Szenario B: Neuerer Snapshot #501 (14:00 > Phase-1-Entzug 12:00) -> Bob bleibt PENDING (noch nicht im Zielsystem umgesetzt)!
        $irmRepo->insertUserEntitlement(6, 201, IrmAssignmentType::DIRECT_EXCEPTION, null, null, IrmEntitlementStatus::ACTIVE, '2026-01-01');
        $campB = $irmService->createCampaign(
            new CreateCertificationCampaignDto('Kombi Neuer Snapshot', 100, 2, '2026-07-25', IrmCampaignType::COMBINED, targetSnapshotId: 500),
            actorUserId: 1,
        );
        $p1B = $irmRepo->findCertificationItems($campB->id);
        foreach ($p1B as $it) {
            $irmService->decideCertificationItem(new DecideCertificationItemDto(
                $campB->id,
                $it->id,
                2,
                $it->userId === 6 ? IrmDecision::REVOKED : IrmDecision::CONFIRMED,
            ));
        }
        // Übergang mit neuerem Snapshot #501 (14:00 > 12:00)!
        $campBPhase2 = $irmService->advanceCombinedCampaignToPhase2($campB->id, reviewerId: 2, overrideSnapshotId: 501);
        $this->assertEquals(501, $campBPhase2->targetSnapshotId, 'Override snapshot #501 applied on Phase-2 transition');
        $p2B = array_values(array_filter(
            $irmRepo->findCertificationItems($campB->id),
            static fn(IrmCertificationItem $i): bool => $i->reviewPhase === IrmCampaignPhase::SOLL_IST
        ));
        $bobP2B = array_values(array_filter($p2B, static fn(IrmCertificationItem $i): bool => $i->userId === 6))[0];
        $this->assertEquals(IrmDeltaStatus::UNAUTHORIZED, $bobP2B->deltaStatus, 'Bob is UNAUTHORIZED in newer snapshot');
        $this->assertEquals(IrmDecision::PENDING, $bobP2B->decision, 'Bob stays PENDING because snapshot (14:00) > revocation (12:00)');
        $this->assertTrue(!$bobP2B->isAutoResolved, 'Bob NOT auto-resolved when still present in newer snapshot');
        $this->assertTrue($bobP2B->comment !== null && $bobP2B->comment !== '', 'Pending revocation hint attached to Bob item');
    }

    private function testCombinedAutoCompletesOnZeroPhase2Deviations(): void
    {
        $h = $this->buildHarness('2026-07-01 10:00:00');
        $irmService = $h['irmService'];
        $scheduleService = $h['scheduleService'];
        $irmRepo = $h['irmRepo'];
        $targetSysRepo = $h['targetSysRepo'];
        $schedRepo = $h['schedRepo'];

        $scheduleService->saveSchedule(
            new SaveCertificationScheduleDto(100, IrmCertificationInterval::ANNUAL, IrmCampaignType::COMBINED, '2026-07-01'),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );

        $irmRepo->insertUserEntitlement(5, 200, IrmAssignmentType::POSITION_BASED, 20, null, IrmEntitlementStatus::ACTIVE, '2026-01-01');
        $snap600At = new DateTimeImmutable('2026-07-01 09:00:00', new DateTimeZone('UTC'));
        $targetSysRepo->snapshots[600] = new IrmTargetSystemSnapshot(
            id: 600, ciId: 100, importTemplateId: null, name: 'SAP Sauber', importedBy: 1,
            snapshotDate: '2026-07-01', filename: 'sap_clean.csv', totalRecords: 1, matchedUsersCount: 1, unmatchedUsersCount: 0,
            notes: null, createdAt: $snap600At,
        );
        $targetSysRepo->snapshotItems[600] = [
            new IrmTargetSystemSnapshotItem(1, 600, 'alice@example.test', 'SAP_FIN_USER', 'Alice', 'active', null, 5, 200, $snap600At),
        ];

        $camp = $irmService->createCampaign(
            new CreateCertificationCampaignDto('Saubere Kombi', 100, 2, '2026-07-20', IrmCampaignType::COMBINED, targetSnapshotId: 600),
            actorUserId: 1,
        );
        $p1 = $irmRepo->findCertificationItems($camp->id)[0];
        $irmService->decideCertificationItem(new DecideCertificationItemDto($camp->id, $p1->id, 2, IrmDecision::CONFIRMED));

        // Phase-2-Übergang: 100% konform -> 0 offene Abweichungen -> sofortiger Auto-Abschluss + Turnus-Fortschreibung!
        $done = $irmService->advanceCombinedCampaignToPhase2($camp->id, reviewerId: 2);
        $this->assertEquals(IrmCampaignPhase::SOLL_IST, $done->currentPhase, 'Phase switched to soll_ist');
        $this->assertEquals(IrmCampaignStatus::COMPLETED, $done->status, '0 open deviations auto-completes Combined campaign immediately');
        $this->assertEquals('2027-07-01', $schedRepo->findByCiId(100)?->nextDueDate, 'Schedule advanced immediately on 0-deviation auto-completion');
        $autoAudit = array_filter($h['auditLogs']->entries, static fn(RecordAuditLogDto $a): bool => $a->action === 'irm_combined_campaign_auto_completed_no_deviations');
        $this->assertEquals(1, count($autoAudit), 'Auto-completion recorded in audit_logs');
    }

    private function testMultiDbmsMigration090RoutesViewsAndJsIntegrity(): void
    {
        $paths = [
            $this->rootDir . '/database/migrations/090_add_combined_certification_and_access_control.sql',
            $this->rootDir . '/database/migrations/mysql/090_add_combined_certification_and_access_control.sql',
            $this->rootDir . '/database/migrations/pgsql/090_add_combined_certification_and_access_control.sql',
            $this->rootDir . '/database/migrations/sqlsrv/090_add_combined_certification_and_access_control.sql',
        ];
        foreach ($paths as $path) {
            $this->assertTrue(file_exists($path), "Migration 090 exists: {$path}");
            $sql = (string) file_get_contents($path);
            $this->assertTrue(str_contains($sql, 'access_control_status'), "Migration adds access_control_status: {$path}");
            $this->assertTrue(str_contains($sql, 'current_phase') && str_contains($sql, 'zero_soll_justification'), "Migration extends campaigns: {$path}");
            $this->assertTrue(str_contains($sql, 'review_phase') && str_contains($sql, 'is_auto_resolved') && str_contains($sql, 'is_captured_in_review'), "Migration extends items: {$path}");
        }

        $sqlsrv = (string) file_get_contents($this->rootDir . '/database/migrations/sqlsrv/090_add_combined_certification_and_access_control.sql');
        $this->assertTrue(!str_contains(strtoupper($sqlsrv), 'ON DELETE CASCADE'), 'SQL Server migration 090 uses NO ACTION instead of ON DELETE CASCADE');

        $routes = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        foreach ([
            '/irm/certification/{id}/capture-soll',
            '/irm/certification/{id}/add-entitlement',
            '/irm/certification/{id}/confirm-zero-soll',
            '/irm/certification/{id}/complete',
            '/irm/certification/{id}/advance-phase',
            '/cmdb/{id}/access-control',
        ] as $route) {
            $this->assertTrue(str_contains($routes, $route), "Route registered: {$route}");
        }

        $showView = (string) file_get_contents($this->rootDir . '/views/irm/certification_show.php');
        $this->assertTrue(
            str_contains($showView, 'data-irm-certification-show-root')
            && str_contains($showView, 'modal-capture-soll')
            && str_contains($showView, 'modal-add-ci-entitlement')
            && str_contains($showView, 'irm-phase-stepper'),
            'certification_show.php contains stepper, root marker, and Soll capture modals'
        );

        $indexView = (string) file_get_contents($this->rootDir . '/views/irm/certification_index.php');
        $this->assertTrue(
            str_contains($indexView, 'value="combined"')
            && str_contains($indexView, 'modal-irm-access-control')
            && str_contains($indexView, 'name="access_control"'),
            'certification_index.php contains combined option, access_control filter, and classify modal'
        );

        $appJs = (string) file_get_contents($this->rootDir . '/public/assets/js/app.js');
        $this->assertTrue(
            str_contains($appJs, '[data-irm-certification-show-root]')
            && str_contains($appJs, '[data-access-control-form]'),
            'app.js lazy-loads irm.js on certification_show and access-control forms'
        );

        $irmJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/irm.js');
        $this->assertTrue(
            str_contains($irmJs, 'initIrmSollCaptureModals') && str_contains($irmJs, 'initAccessControlForms'),
            'irm.js initializes Soll capture and access-control forms'
        );
    }

    private function testContainerResolvesAllIrmAndCmdbControllersWithoutCycle(): void
    {
        $dummyPdo = new class extends PDO {
            public function __construct() {}
            public function getAttribute(int $attribute): mixed { return 'mysql'; }
        };

        $container = new \App\Core\Container();
        $container->singleton(PDO::class, static fn(): PDO => $dummyPdo);
        $container->singleton(ClockInterface::class, static fn(): ClockInterface => new \App\Core\SystemClock());
        $container->singleton(
            \App\Core\EventDispatcher::class,
            static fn(\App\Core\Container $c): \App\Core\EventDispatcher => \App\Core\EventDispatcher::createWithDefaultListeners($c)
        );
        $container->singleton(
            \App\Services\Contracts\LdapClientInterface::class,
            static fn(\App\Core\Container $c): \App\Services\Contracts\LdapClientInterface => $c->get(\App\Services\LdapClientService::class)
        );
        $container->singleton(
            \App\Services\MsGraphClientService::class,
            static fn(\App\Core\Container $c): \App\Services\MsGraphClientService => new \App\Services\MsGraphClientService($c->get(ClockInterface::class))
        );
        $container->singleton(
            \App\Services\Contracts\MsGraphClientInterface::class,
            static fn(\App\Core\Container $c): \App\Services\Contracts\MsGraphClientInterface => $c->get(\App\Services\MsGraphClientService::class)
        );

        $classes = [
            \App\Services\IrmService::class,
            \App\Services\IrmCertificationScheduleService::class,
            \App\Services\IrmLifecycleService::class,
            \App\Services\IrmTargetSystemService::class,
            \App\Controllers\Irm\CertificationController::class,
            \App\Controllers\Irm\PositionController::class,
            \App\Controllers\Irm\AccessRequestController::class,
            \App\Controllers\Irm\EntitlementController::class,
            \App\Controllers\Irm\ProvisioningQueueController::class,
            \App\Controllers\Irm\TargetSystemImportController::class,
            \App\Controllers\Irm\ProvisioningConnectorController::class,
            \App\Controllers\CmdbController::class,
        ];

        foreach ($classes as $cls) {
            $instance = $container->get($cls);
            $this->assertTrue($instance instanceof $cls, "Container resolves {$cls} without circular dependency");
        }

        // Zykluserkennung im DI-Container schlägt deterministisch mit RuntimeException fehl (kein OOM)
        $cycleDetected = false;
        try {
            $container->get(_ContainerCycleStubA::class);
        } catch (RuntimeException $e) {
            $cycleDetected = str_contains($e->getMessage(), 'Zirkuläre Abhängigkeit');
        }
        $this->assertTrue($cycleDetected, 'Container detects circular dependencies fail-fast instead of exhausting memory');

        // Fehlende Tabelle irm_certification_schedules wird in Leseabfragen sauber als leer statt HTTP 500 behandelt
        $missingTablePdo = new class extends PDO {
            public function __construct() {}
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                throw new \PDOException("SQLSTATE[42S02]: Base table or view not found: 1146 Table 'irm_certification_schedules' doesn't exist");
            }
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                throw new \PDOException("SQLSTATE[42S02]: Base table or view not found: 1146 Table 'irm_certification_schedules' doesn't exist");
            }
        };
        $schedRepo = new IrmCertificationScheduleRepository($missingTablePdo);
        $this->assertEquals([], $schedRepo->findAllIndexedByCiId(), 'findAllIndexedByCiId returns [] when table is not yet migrated');
        $this->assertEquals(null, $schedRepo->findByCiId(1), 'findByCiId returns null when table is not yet migrated');
        $this->assertEquals([], $schedRepo->findActiveScheduled(), 'findActiveScheduled returns [] when table is not yet migrated');
    }
}

final class _ContainerCycleStubA
{
    public function __construct(public _ContainerCycleStubB $b) {}
}

final class _ContainerCycleStubB
{
    public function __construct(public _ContainerCycleStubA $a) {}
}
