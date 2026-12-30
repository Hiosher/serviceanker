<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\AssignUserPositionDto;
use App\DTOs\CaptureSollEntitlementDto;
use App\DTOs\CreateIrmEntitlementDto;
use App\DTOs\DecidePermissionGrantDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RequestEntitlementDto;
use App\DTOs\RequestRoleAssignmentGrantDto;
use App\DTOs\UpdateInternalServiceAnkerConnectorDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmCampaignPhase;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmCampaignType;
use App\Enums\IrmConnectorAuthType;
use App\Enums\IrmConnectorType;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\IrmRiskLevel;
use App\Enums\IrmSollCaptureProvisionMode;
use App\Enums\PermissionGrantStatus;
use App\Enums\PermissionGrantType;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\CustomGroup;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmEntitlement;
use App\Models\IrmProvisioningConnector;
use App\Models\IrmProvisioningQueueItem;
use App\Models\IrmUserEntitlement;
use App\Models\OrgPosition;
use App\Models\PermissionGrantRequest;
use App\Models\Role;
use App\Models\ServiceCenter;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CustomGroupRepository;
use App\Repositories\IrmProvisioningConnectorRepository;
use App\Repositories\IrmRepository;
use App\Repositories\IrmTargetSystemRepository;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\IrmProvisioningConnectorService;
use App\Services\IrmProvisioningService;
use App\Services\IrmService;
use App\Services\IrmServiceAnkerConnectorService;
use App\Services\RoleService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit- & Integrations-Tests für F-125:
 * Bidirektionale 4-Augen-Prinzip-Brücke im ServiceAnker-IRM-Konnektor,
 * Stellen-Sollkonzept-Schutz für 4AP-Rollen und idempotenter 1-Klick-Katalog-Sync.
 */
final class IrmDualControlBridgeTest
{
    private string $rootDir;
    private int $assertions = 0;
    private ClockInterface $clock;

    public function __construct()
    {
        if (getenv('APP_ENV') === false && !isset($_ENV['APP_ENV'])) {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = 'testing';
        }
        if (getenv('APP_KEY') === false && !isset($_ENV['APP_KEY'])) {
            $testKey = 'f125-unit-test-key-32-bytes-minimum-1234';
            putenv('APP_KEY=' . $testKey);
            $_ENV['APP_KEY'] = $testKey;
        }
        $this->rootDir = dirname(__DIR__, 2);
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-29 18:00:00', new DateTimeZone('UTC'));
            }
        };
    }

    public function runAll(): void
    {
        $this->test4ApGrantCreatesPermissionGrantRequestAndApprovesAtomically();
        $this->test4ApGrantRejectionSynchronizesQueueAndBlocksBypass();
        $this->test4ApGrantIdempotencyDeduplicationAndRoleConflict();
        $this->test4ApRevokeImmediateMinAdminsAndAutoCancelOpenGrant();
        $this->testPositionBlueprintGuardsAndRequestedByUserIdTracking();
        $this->testOneClickCatalogSyncIdempotencyAndRbac();
        $this->testStaticMigrationsRoutesViewsAndI18nIntegrity();

        echo "✅ [OK] IrmDualControlBridgeTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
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
            throw new RuntimeException(
                "Assertion failed: {$message} (expected " . var_export($expected, true)
                . ', got ' . var_export($actual, true) . ')'
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildEnv(): array
    {
        $now = $this->clock->now();

        $pdo = new class extends PDO {
            public bool $inTx = false;
            public function __construct() {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }
        };

        $state = new \stdClass();
        $state->roles = [
            1 => new Role(1, 'admin', 'Systemadministrator', null, true, UserRole::ADMIN, $now, ['user.manage', 'role.manage', 'audit.view_ip']),
            2 => new Role(2, 'revisor', 'Revisor', null, true, UserRole::REVISOR, $now, ['audit.view', 'irm.audit.view']),
            3 => new Role(3, 'teamlead', 'Teamleitung', null, true, UserRole::TEAMLEAD, $now, ['ticket.work', 'irm.positions.manage']),
            4 => new Role(4, 'agent', 'Bearbeiter', null, true, UserRole::AGENT, $now, ['ticket.work']),
            5 => new Role(5, 'requester', 'Mitarbeiter', null, true, UserRole::REQUESTER, $now, []),
            6 => new Role(6, 'custom_4ap', 'Sonderprüfer 4AP', null, false, UserRole::AGENT, $now, ['audit.view_ip']),
        ];

        $makeUser = static function (int $id, string $username, string $email, string $first, string $last, Role $role, bool $active = true) use ($now): User {
            return new User(
                id: $id, roleId: $role->id, role: $role->baseRole, roleName: $role->name,
                username: $username, email: $email, passwordHash: '', firstName: $first, lastName: $last,
                department: 'IT', phone: null, isActive: $active, isAnonymized: false, anonymizedAt: null,
                failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null, createdAt: $now, updatedAt: $now,
                authSource: 'local', roleSlug: $role->slug,
            );
        };

        $state->users = [
            1 => $makeUser(1, 'admin1', 'admin1@example.org', 'First', 'Admin', $state->roles[1]),
            2 => $makeUser(2, 'admin2', 'admin2@example.org', 'Second', 'Admin', $state->roles[1]),
            3 => $makeUser(3, 'hr.lead', 'hr@example.org', 'Hannah', 'Lead', $state->roles[3]),
            4 => $makeUser(4, 'max.mustermann', 'max@example.org', 'Max', 'Mustermann', $state->roles[5]),
            5 => $makeUser(5, 'erika.muster', 'erika@example.org', 'Erika', 'Muster', $state->roles[5]),
            6 => $makeUser(6, 'priv.user', 'priv@example.org', 'Paul', 'Priv', $state->roles[6]),
            9 => $makeUser(9, 'admin3', 'admin3@example.org', 'Third', 'Admin', $state->roles[1]),
        ];

        $state->cis = [
            10 => new ConfigurationItem(
                id: 10, ciNumber: 'CI-SW-002', name: 'ServiceAnker ITSM Portal', type: CiType::SOFTWARE,
                status: CiStatus::OPERATIONAL, ownerId: 1, ownerName: 'First Admin', location: 'RZ1',
                ipAddress: null, attributes: [], createdAt: $now, updatedAt: $now
            ),
            20 => new ConfigurationItem(
                id: 20, ciNumber: 'CI-APP-SAP', name: 'SAP ERP', type: CiType::SOFTWARE,
                status: CiStatus::OPERATIONAL, ownerId: 1, ownerName: 'First Admin', location: 'RZ1',
                ipAddress: null, attributes: [], createdAt: $now, updatedAt: $now
            ),
        ];

        $state->serviceCenters = [
            1 => new ServiceCenter(1, 'it', 'IT', 'IT-Service', null, null, null, false, true, $now, $now),
            2 => new ServiceCenter(2, 'hr', 'HR', 'Personal (HR)', null, null, null, true, true, $now, $now),
            3 => new ServiceCenter(3, 'old_sc', 'OLD', 'Deaktiviert', null, null, null, false, false, $now, $now),
        ];
        $state->groups = [
            1 => new CustomGroup(1, '1st-level-support', '1st-Level Support', null, true, $now, $now),
            2 => new CustomGroup(2, 'cab-board', 'CAB Gremium', null, true, $now, $now),
            3 => new CustomGroup(3, 'archived-group', 'Archiviert', null, false, $now, $now),
        ];

        $state->connectors = [
            1 => new IrmProvisioningConnector(
                id: 1, name: 'ServiceAnker (Integriert)', ciId: 10, targetUrl: 'internal://serviceanker',
                httpMethod: 'INTERNAL', authType: IrmConnectorAuthType::NONE, authHeaderName: null,
                authSecretEncrypted: null, timeoutSeconds: 10, isActive: true, lastTestedAt: null,
                lastTestStatus: null, lastTestMessage: null, createdAt: $now, updatedAt: $now,
                ciName: 'ServiceAnker ITSM Portal', ciNumber: 'CI-SW-002', entitlementsCount: 0,
                connectorType: IrmConnectorType::INTERNAL_SERVICEANKER, isSystem: true,
            ),
        ];

        $state->positions = [
            50 => new OrgPosition(50, 'IT-Systemadministration', 'POS-IT-ADMIN', null, 'IT', null, true, $now, $now),
        ];
        $state->positionEntitlements = [50 => []];
        $state->userPositions = [];
        $state->campaigns = [
            80 => new IrmCertificationCampaign(
                id: 80, name: 'SA Review 2026', ciId: 10, reviewerId: 3, deadline: '2026-12-31',
                status: IrmCampaignStatus::ACTIVE, createdAt: $now, ciName: 'ServiceAnker ITSM Portal',
                campaignType: IrmCampaignType::SOLL_SOLL, currentPhase: IrmCampaignPhase::SOLL_SOLL
            ),
        ];

        $state->entitlements = [];
        $state->userEntitlements = [];
        $state->queue = [];
        $state->grantRequests = [];
        $state->deactivatedDeputies = [];
        $state->auditLogs = [];

        $connRepo = new class($pdo, $state, $now) extends IrmProvisioningConnectorRepository {
            public function __construct(PDO $pdo, private \stdClass $state, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findInternalServiceAnker(): ?IrmProvisioningConnector { return $this->state->connectors[1] ?? null; }
            public function findById(int $id): ?IrmProvisioningConnector { return $this->state->connectors[$id] ?? null; }
            public function updateInternalSystemConnector(UpdateInternalServiceAnkerConnectorDto $dto): void {
                $old = $this->state->connectors[$dto->id] ?? null;
                if ($old === null) { return; }
                $ci = $dto->ciId !== null ? ($this->state->cis[$dto->ciId] ?? null) : null;
                $this->state->connectors[$dto->id] = new IrmProvisioningConnector(
                    id: $old->id, name: trim($dto->name), ciId: $dto->ciId, targetUrl: $old->targetUrl,
                    httpMethod: $old->httpMethod, authType: $old->authType, authHeaderName: null,
                    authSecretEncrypted: null, timeoutSeconds: $old->timeoutSeconds, isActive: $dto->isActive,
                    lastTestedAt: $old->lastTestedAt, lastTestStatus: $old->lastTestStatus, lastTestMessage: $old->lastTestMessage,
                    createdAt: $old->createdAt, updatedAt: $this->now,
                    ciName: $ci?->name, ciNumber: $ci?->ciNumber, entitlementsCount: $old->entitlementsCount,
                    connectorType: $old->connectorType, isSystem: $old->isSystem
                );
            }
        };

        $cmdbRepo = new class($pdo, $state) extends CmdbRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $this->state->cis[$id] ?? null; }
        };

        $roleRepo = new class($pdo, $state) extends RoleRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            public function findAll(): array { return array_values($this->state->roles); }
            public function findById(int $id): ?Role { return $this->state->roles[$id] ?? null; }
            public function findBySlug(string $slug): ?Role {
                $s = strtolower(trim($slug));
                foreach ($this->state->roles as $r) {
                    if (strtolower($r->slug) === $s) { return $r; }
                }
                return null;
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return isset($this->state->roles[$roleId]) ? $this->state->roles[$roleId]->permissionSlugs : [];
            }
        };

        $permRepo = new class($pdo) extends PermissionRepository {
            public function findDualControlSlugs(): array { return ['audit.view_ip', 'approval.override', 'vulnerability.exception.approve']; }
        };

        $userRepo = new class($pdo, $state) extends UserRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            public function findAll(): array { return array_values($this->state->users); }
            public function findById(int $id): ?User { return $this->state->users[$id] ?? null; }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return isset($this->state->roles[$roleId]) ? $this->state->roles[$roleId]->permissionSlugs : [];
            }
            public function findRoleIdByRole(UserRole $role): ?int {
                foreach ($this->state->roles as $r) {
                    if ($r->baseRole === $role) { return $r->id; }
                }
                return null;
            }
            public function countActiveAdmins(): int {
                $cnt = 0;
                foreach ($this->state->users as $u) {
                    if ($u->isActive && $u->isSystemAdmin()) { $cnt++; }
                }
                return $cnt;
            }
            public function updateUserRole(int $userId, int $roleId, DateTimeImmutable $nowUtc): void {
                $u = $this->state->users[$userId] ?? null;
                $r = $this->state->roles[$roleId] ?? null;
                if ($u === null || $r === null) { return; }
                $this->state->users[$userId] = new User(
                    id: $u->id, roleId: $r->id, role: $r->baseRole, roleName: $r->name,
                    username: $u->username, email: $u->email, passwordHash: $u->passwordHash,
                    firstName: $u->firstName, lastName: $u->lastName, department: $u->department, phone: $u->phone,
                    isActive: $u->isActive, isAnonymized: $u->isAnonymized, anonymizedAt: $u->anonymizedAt,
                    failedLoginAttempts: $u->failedLoginAttempts, lockedUntil: $u->lockedUntil, lastLoginAt: $u->lastLoginAt,
                    createdAt: $u->createdAt, updatedAt: $nowUtc, authSource: $u->authSource, roleSlug: $r->slug,
                );
            }
        };

        $scRepo = new class($pdo, $state) extends ServiceCenterRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            public function findAllActive(): array {
                return array_values(array_filter($this->state->serviceCenters, static fn(ServiceCenter $c): bool => $c->isActive));
            }
            public function findBySlug(string $slug): ?ServiceCenter {
                $s = strtolower(trim($slug));
                foreach ($this->state->serviceCenters as $c) {
                    if (strtolower($c->slug) === $s) { return $c; }
                }
                return null;
            }
        };

        $groupRepo = new class($pdo, $state) extends CustomGroupRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            public function findAll(bool $onlyActive = false): array {
                return array_values(array_filter($this->state->groups, static fn(CustomGroup $g): bool => !$onlyActive || $g->isActive));
            }
            public function findBySlug(string $slug): ?CustomGroup {
                $s = strtolower(trim($slug));
                foreach ($this->state->groups as $g) {
                    if (strtolower($g->slug) === $s) { return $g; }
                }
                return null;
            }
        };

        $grantRepo = new class($pdo, $state) extends PermissionGrantRequestRepository {
            private int $nextId = 700;
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            public function insertRoleAssignment(RequestRoleAssignmentGrantDto $dto, DateTimeImmutable $nowUtc): int {
                $id = $this->nextId++;
                $role = $this->state->roles[$dto->roleId] ?? null;
                $target = $this->state->users[$dto->targetUserId] ?? null;
                $req = $this->state->users[$dto->requestedByUserId] ?? null;
                $this->state->grantRequests[$id] = new PermissionGrantRequest(
                    id: $id, permissionSlug: null, roleId: $dto->roleId, requestedByUserId: $dto->requestedByUserId,
                    status: PermissionGrantStatus::PENDING, reason: $dto->reason,
                    reviewedByUserId: null, reviewedAt: null, reviewComment: null,
                    createdAt: $nowUtc, updatedAt: $nowUtc, grantType: PermissionGrantType::ROLE_ASSIGNMENT,
                    targetUserId: $dto->targetUserId, targetUserName: $target?->fullName(),
                    roleName: $role?->name, roleSlug: $role?->slug, requesterName: $req?->fullName(),
                );
                return $id;
            }
            public function findById(int $id): ?PermissionGrantRequest { return $this->state->grantRequests[$id] ?? null; }
            public function findPendingRoleAssignmentByRoleAndUser(int $roleId, int $userId): ?PermissionGrantRequest {
                foreach ($this->state->grantRequests as $g) {
                    if (
                        $g->grantType === PermissionGrantType::ROLE_ASSIGNMENT
                        && $g->status === PermissionGrantStatus::PENDING
                        && $g->roleId === $roleId
                        && $g->targetUserId === $userId
                    ) {
                        return $g;
                    }
                }
                return null;
            }
            public function updateDecision(int $id, PermissionGrantStatus $status, int $reviewerUserId, ?string $comment, DateTimeImmutable $nowUtc): void {
                $g = $this->state->grantRequests[$id] ?? null;
                if ($g === null || $g->status !== PermissionGrantStatus::PENDING) {
                    throw new ValidationException('Der Freigabeantrag wurde bereits parallel entschieden oder existiert nicht mehr.');
                }
                $this->state->grantRequests[$id] = new PermissionGrantRequest(
                    id: $g->id, permissionSlug: $g->permissionSlug, roleId: $g->roleId,
                    requestedByUserId: $g->requestedByUserId, status: $status, reason: $g->reason,
                    reviewedByUserId: $reviewerUserId, reviewedAt: $nowUtc, reviewComment: $comment,
                    createdAt: $g->createdAt, updatedAt: $nowUtc, grantType: $g->grantType,
                    targetUserId: $g->targetUserId, targetUserName: $g->targetUserName,
                    roleName: $g->roleName, roleSlug: $g->roleSlug, requesterName: $g->requesterName,
                );
            }
            public function revokePendingById(int $id, DateTimeImmutable $nowUtc, ?string $comment = null): bool {
                $g = $this->state->grantRequests[$id] ?? null;
                if ($g === null || $g->status !== PermissionGrantStatus::PENDING) { return false; }
                $this->state->grantRequests[$id] = new PermissionGrantRequest(
                    id: $g->id, permissionSlug: $g->permissionSlug, roleId: $g->roleId,
                    requestedByUserId: $g->requestedByUserId, status: PermissionGrantStatus::REVOKED,
                    reason: $g->reason, reviewedByUserId: null, reviewedAt: null, reviewComment: $comment,
                    createdAt: $g->createdAt, updatedAt: $nowUtc, grantType: $g->grantType,
                    targetUserId: $g->targetUserId, targetUserName: $g->targetUserName,
                    roleName: $g->roleName, roleSlug: $g->roleSlug, requesterName: $g->requesterName,
                );
                return true;
            }
        };

        $irmRepo = new class($pdo, $state, $now) extends IrmRepository {
            private int $nextEntId = 500;
            private int $nextUeId = 800;
            private int $nextQueueId = 900;
            public function __construct(PDO $pdo, private \stdClass $state, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findPositionById(int $id): ?OrgPosition { return $this->state->positions[$id] ?? null; }
            public function findEntitlementIdsForPosition(int $positionId): array { return $this->state->positionEntitlements[$positionId] ?? []; }
            public function syncPositionEntitlements(int $positionId, array $entitlementIds): void { $this->state->positionEntitlements[$positionId] = $entitlementIds; }
            public function findPendingPositionEntitlementIds(int $positionId): array { return []; }
            public function findCampaignById(int $id): ?IrmCertificationCampaign { return $this->state->campaigns[$id] ?? null; }
            public function findEntitlementById(int $id): ?IrmEntitlement { return $this->state->entitlements[$id] ?? null; }
            public function findAllEntitlements(bool $onlyActive = false, ?int $limit = null, int $offset = 0): array {
                return array_values(array_filter($this->state->entitlements, static fn(IrmEntitlement $e): bool => !$onlyActive || $e->isActive));
            }
            public function findEntitlementsByCiId(int $ciId, bool $onlyActive = false, ?int $limit = null, int $offset = 0): array {
                return array_values(array_filter($this->state->entitlements, static fn(IrmEntitlement $e): bool => $e->ciId === $ciId && (!$onlyActive || $e->isActive)));
            }
            public function insertEntitlement(CreateIrmEntitlementDto $dto): int {
                $id = $this->nextEntId++;
                $ci = $this->state->cis[$dto->ciId] ?? null;
                $conn = $dto->provisioningConnectorId !== null ? ($this->state->connectors[$dto->provisioningConnectorId] ?? null) : null;
                $this->state->entitlements[$id] = new IrmEntitlement(
                    id: $id, ciId: $dto->ciId, name: $dto->name, identifier: $dto->identifier,
                    description: $dto->description, riskLevel: $dto->riskLevel,
                    isAutoProvisionable: $dto->isAutoProvisionable, provisioningType: $dto->provisioningType,
                    provisioningTarget: $dto->provisioningTarget, isActive: $dto->isActive,
                    createdAt: $this->now, updatedAt: $this->now, ciName: $ci?->name,
                    provisioningConnectorId: $dto->provisioningConnectorId, provisioningConnectorName: $conn?->name
                );
                return $id;
            }
            public function assignUserToPosition(int $userId, int $positionId, bool $isPrimary, string $validFrom, ?string $validUntil = null): int {
                $this->state->userPositions[] = ['user_id' => $userId, 'position_id' => $positionId];
                return count($this->state->userPositions);
            }
            public function findUserEntitlements(int $userId, ?IrmEntitlementStatus $status = null): array {
                $out = [];
                foreach ($this->state->userEntitlements as $ue) {
                    if ($ue['user_id'] === $userId && ($status === null || $ue['status'] === $status->value)) {
                        $out[] = new IrmUserEntitlement(
                            id: $ue['id'], userId: $ue['user_id'], entitlementId: $ue['entitlement_id'],
                            assignmentType: IrmAssignmentType::POSITION_BASED, sourcePositionId: 50, ticketId: null,
                            status: IrmEntitlementStatus::from($ue['status']), validFrom: '2026-12-29', validUntil: null,
                            lastCertifiedAt: null, lastCertifiedBy: null, createdAt: $this->now, updatedAt: $this->now
                        );
                    }
                }
                return $out;
            }
            public function findUserEntitlementById(int $id): ?IrmUserEntitlement {
                $ue = $this->state->userEntitlements[$id] ?? null;
                if ($ue === null) { return null; }
                return new IrmUserEntitlement(
                    id: $ue['id'], userId: $ue['user_id'], entitlementId: $ue['entitlement_id'],
                    assignmentType: IrmAssignmentType::POSITION_BASED, sourcePositionId: 50, ticketId: null,
                    status: IrmEntitlementStatus::from($ue['status']), validFrom: '2026-12-29', validUntil: null,
                    lastCertifiedAt: null, lastCertifiedBy: null, createdAt: $this->now, updatedAt: $this->now
                );
            }
            public function insertUserEntitlement(
                int $userId, int $entitlementId, IrmAssignmentType $assignmentType, ?int $sourcePositionId,
                ?int $ticketId, IrmEntitlementStatus $status, string $validFrom, ?string $validUntil = null
            ): int {
                $id = $this->nextUeId++;
                $this->state->userEntitlements[$id] = [
                    'id' => $id, 'user_id' => $userId, 'entitlement_id' => $entitlementId, 'status' => $status->value,
                ];
                return $id;
            }
            public function insertQueueItem(
                int $userEntitlementId, IrmQueueAction $action, IrmQueueStatus $status = IrmQueueStatus::PENDING, ?int $requestedByUserId = null
            ): int {
                $id = $this->nextQueueId++;
                $ue = $this->state->userEntitlements[$userEntitlementId];
                $u = $this->state->users[$ue['user_id']];
                $ent = $this->state->entitlements[$ue['entitlement_id']];
                $this->state->queue[$id] = new IrmProvisioningQueueItem(
                    id: $id, userEntitlementId: $userEntitlementId, action: $action, status: $status,
                    attempts: 0, errorMessage: null, scheduledAt: $this->now, processedAt: null, createdAt: $this->now,
                    userId: $u->id, userName: $u->fullName(), userEmail: $u->email, userLdapDn: null,
                    entitlementName: $ent->name, entitlementIdentifier: $ent->identifier,
                    provisioningType: $ent->provisioningType, provisioningTarget: $ent->provisioningTarget,
                    ciId: $ent->ciId, ciName: $ent->ciName, accessManagerId: 1,
                    provisioningConnectorId: $ent->provisioningConnectorId,
                    permissionGrantRequestId: null, permissionGrantStatus: null, requestedByUserId: $requestedByUserId,
                );
                return $id;
            }
            public function findActiveInternalTargetsForUserOnCi(int $userId, int $ciId, ?int $excludeUserEntitlementId = null): array {
                $out = [];
                foreach ($this->state->userEntitlements as $ue) {
                    if ($ue['user_id'] !== $userId || $ue['status'] !== IrmEntitlementStatus::ACTIVE->value) { continue; }
                    if ($excludeUserEntitlementId !== null && $ue['id'] === $excludeUserEntitlementId) { continue; }
                    $ent = $this->state->entitlements[$ue['entitlement_id']] ?? null;
                    if ($ent === null || $ent->ciId !== $ciId || $ent->provisioningType !== IrmProvisioningType::INTERNAL_SERVICEANKER) { continue; }
                    $out[] = [
                        'user_entitlement_id' => $ue['id'], 'entitlement_id' => $ent->id,
                        'identifier' => $ent->identifier, 'provisioning_target' => $ent->provisioningTarget,
                    ];
                }
                return $out;
            }
            public function findStaleProcessingQueueItems(DateTimeImmutable $cutoffUtc, int $limit = 25): array { return []; }
            public function findPendingQueueItems(int $limit = 25): array {
                return array_values(array_filter($this->state->queue, static fn(IrmProvisioningQueueItem $q): bool => $q->status === IrmQueueStatus::PENDING));
            }
            public function findQueueItemById(int $id): ?IrmProvisioningQueueItem { return $this->state->queue[$id] ?? null; }
            public function claimQueueItemForProcessing(int $id, ?DateTimeImmutable $nowUtc = null): bool {
                $q = $this->state->queue[$id] ?? null;
                if ($q === null || $q->status !== IrmQueueStatus::PENDING) { return false; }
                $this->state->queue[$id] = $this->cloneQueue($q, status: IrmQueueStatus::PROCESSING);
                return true;
            }
            public function linkPermissionGrantToQueueItem(int $id, int $permissionGrantRequestId): void {
                $q = $this->state->queue[$id] ?? null;
                if ($q === null) { return; }
                $this->state->queue[$id] = $this->cloneQueue($q, grantId: $permissionGrantRequestId, grantStatus: 'pending');
            }
            public function findAwaitingApprovalQueueItemsByGrantId(int $permissionGrantRequestId): array {
                return array_values(array_filter(
                    $this->state->queue,
                    static fn(IrmProvisioningQueueItem $q): bool => $q->status === IrmQueueStatus::AWAITING_APPROVAL
                        && $q->permissionGrantRequestId === $permissionGrantRequestId
                ));
            }
            public function findAwaitingApprovalGrantQueueItemsForUserEntitlement(int $userEntitlementId): array {
                return array_values(array_filter(
                    $this->state->queue,
                    static fn(IrmProvisioningQueueItem $q): bool => $q->status === IrmQueueStatus::AWAITING_APPROVAL
                        && $q->action === IrmQueueAction::GRANT
                        && $q->userEntitlementId === $userEntitlementId
                ));
            }
            public function updateQueueItemStatus(int $id, IrmQueueStatus $status, int $attempts, ?string $errorMessage = null, ?DateTimeImmutable $processedAt = null): void {
                $q = $this->state->queue[$id] ?? null;
                if ($q === null) { return; }
                $this->state->queue[$id] = $this->cloneQueue($q, status: $status, attempts: $attempts, errorMessage: $errorMessage, processedAt: $processedAt, updateError: true, updateProcessed: true);
            }
            public function updateUserEntitlementStatus(int $id, IrmEntitlementStatus $status): void {
                if (isset($this->state->userEntitlements[$id])) {
                    $this->state->userEntitlements[$id]['status'] = $status->value;
                }
            }
            private function cloneQueue(
                IrmProvisioningQueueItem $q,
                ?IrmQueueStatus $status = null,
                ?int $attempts = null,
                ?string $errorMessage = null,
                ?DateTimeImmutable $processedAt = null,
                ?int $grantId = null,
                ?string $grantStatus = null,
                bool $updateError = false,
                bool $updateProcessed = false,
            ): IrmProvisioningQueueItem {
                return new IrmProvisioningQueueItem(
                    id: $q->id, userEntitlementId: $q->userEntitlementId, action: $q->action,
                    status: $status ?? $q->status, attempts: $attempts ?? $q->attempts,
                    errorMessage: $updateError ? $errorMessage : $q->errorMessage,
                    scheduledAt: $q->scheduledAt, processedAt: $updateProcessed ? $processedAt : $q->processedAt,
                    createdAt: $q->createdAt, userId: $q->userId, userName: $q->userName, userEmail: $q->userEmail,
                    userLdapDn: $q->userLdapDn, entitlementName: $q->entitlementName, entitlementIdentifier: $q->entitlementIdentifier,
                    provisioningType: $q->provisioningType, provisioningTarget: $q->provisioningTarget,
                    ciId: $q->ciId, ciName: $q->ciName, accessManagerId: $q->accessManagerId,
                    provisioningConnectorId: $q->provisioningConnectorId,
                    permissionGrantRequestId: $grantId ?? $q->permissionGrantRequestId,
                    permissionGrantStatus: $grantStatus ?? $q->permissionGrantStatus,
                    requestedByUserId: $q->requestedByUserId,
                );
            }
        };

        $deputyRepo = new class($pdo, $state) extends UserDeputyRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            public function deactivateByDeputyUserId(int $deputyUserId, DateTimeImmutable $nowUtc): int {
                $this->state->deactivatedDeputies[] = $deputyUserId;
                return 1;
            }
        };

        $auditRepo = new class($pdo, $state) extends AuditLogRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->state->auditLogs[] = $dto;
                return count($this->state->auditLogs);
            }
        };

        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);
        $roleService = new RoleService($pdo, $roleRepo, $permRepo, $auditLogger, $this->clock, $grantRepo, $userRepo, $irmRepo);

        $internalService = new IrmServiceAnkerConnectorService(
            pdo:                              $pdo,
            connectorRepository:              $connRepo,
            irmRepository:                    $irmRepo,
            targetSystemRepository:           new IrmTargetSystemRepository($pdo),
            cmdbRepository:                   $cmdbRepo,
            userRepository:                   $userRepo,
            roleRepository:                   $roleRepo,
            serviceCenterRepository:          $scRepo,
            customGroupRepository:            $groupRepo,
            roleService:                      $roleService,
            auditLogger:                      $auditLogger,
            clock:                            $this->clock,
            userDeputyRepository:             $deputyRepo,
            permissionGrantRequestRepository: $grantRepo,
        );

        $connectorService = new IrmProvisioningConnectorService(
            pdo:                      $pdo,
            connectorRepository:      $connRepo,
            cmdbRepository:           $cmdbRepo,
            auditLogger:              $auditLogger,
            clock:                    $this->clock,
            httpTransport:            null,
            internalConnectorService: $internalService,
        );

        $provisioningService = new IrmProvisioningService(
            pdo:                      $pdo,
            irmRepository:            $irmRepo,
            ticketRepository:         new TicketRepository($pdo),
            auditLogger:              $auditLogger,
            clock:                    $this->clock,
            ldapClient:               null,
            ldapConfigRepository:     null,
            cmdbRepository:           $cmdbRepo,
            connectorService:         $connectorService,
            internalConnectorService: $internalService,
        );

        $irmService = new IrmService(
            pdo:                      $pdo,
            irmRepository:            $irmRepo,
            ticketRepository:         new TicketRepository($pdo),
            cmdbRepository:           $cmdbRepo,
            userRepository:           $userRepo,
            auditLogger:              $auditLogger,
            clock:                    $this->clock,
            eventDispatcher:          null,
            targetSystemService:      null,
            connectorRepository:      $connRepo,
            roleRepository:           $roleRepo,
            scheduleRepository:       null,
            internalConnectorService: $internalService,
        );

        return [
            'state'               => $state,
            'irmRepo'             => $irmRepo,
            'userRepo'            => $userRepo,
            'grantRepo'           => $grantRepo,
            'roleService'         => $roleService,
            'internalService'     => $internalService,
            'connectorService'    => $connectorService,
            'provisioningService' => $provisioningService,
            'irmService'          => $irmService,
        ];
    }

    private function enqueue(
        \stdClass $state,
        int $queueId,
        int $ueId,
        int $userId,
        IrmEntitlement $ent,
        IrmQueueAction $action,
        ?int $requestedByUserId = null,
        int $attempts = 0,
    ): void {
        $now = $this->clock->now();
        $u = $state->users[$userId];
        $state->userEntitlements[$ueId] = [
            'id'             => $ueId,
            'user_id'        => $userId,
            'entitlement_id' => $ent->id,
            'status'         => $action === IrmQueueAction::GRANT
                ? IrmEntitlementStatus::PENDING_PROVISIONING->value
                : IrmEntitlementStatus::PENDING_REVOCATION->value,
        ];
        $state->queue[$queueId] = new IrmProvisioningQueueItem(
            id: $queueId, userEntitlementId: $ueId, action: $action, status: IrmQueueStatus::PENDING,
            attempts: $attempts, errorMessage: null, scheduledAt: $now, processedAt: null, createdAt: $now,
            userId: $u->id, userName: $u->fullName(), userEmail: $u->email, userLdapDn: null,
            entitlementName: $ent->name, entitlementIdentifier: $ent->identifier,
            provisioningType: $ent->provisioningType, provisioningTarget: $ent->provisioningTarget,
            ciId: $ent->ciId, ciName: $ent->ciName, accessManagerId: 1,
            provisioningConnectorId: $ent->provisioningConnectorId,
            permissionGrantRequestId: null, permissionGrantStatus: null, requestedByUserId: $requestedByUserId,
        );
    }

    private function test4ApGrantCreatesPermissionGrantRequestAndApprovesAtomically(): void
    {
        $env = $this->buildEnv();
        $state = $env['state'];
        $now = $this->clock->now();
        /** @var IrmProvisioningService $provSvc */
        $provSvc = $env['provisioningService'];
        /** @var RoleService $roleSvc */
        $roleSvc = $env['roleService'];
        /** @var UserRepository $userRepo */
        $userRepo = $env['userRepo'];

        $entAdmin = new IrmEntitlement(101, 10, 'ServiceAnker System-Admin', 'role:admin', null, IrmRiskLevel::CRITICAL, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'role:admin', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $state->entitlements[101] = $entAdmin;

        // Admin #1 löst GRANT role:admin für Max Mustermann (#4) aus
        $this->enqueue($state, 301, 201, 4, $entAdmin, IrmQueueAction::GRANT, requestedByUserId: 1);
        $batch = $provSvc->processBatch(10);

        $this->assertSame(1, $batch['processed'], 'Ein Auftrag verarbeitet');
        $this->assertSame(0, $batch['granted'], '4AP-Rolle noch nicht als granted gezählt');
        $this->assertSame(1, $batch['awaiting_approval'], '4AP-Rolle als awaiting_approval gezählt');
        $this->assertSame(0, $batch['failed'], 'Kein Fehler bei 4AP-Übergabe');

        $qItem = $state->queue[301];
        $this->assertSame(IrmQueueStatus::AWAITING_APPROVAL, $qItem->status, 'Queue-Status ist awaiting_approval');
        $this->assert($qItem->permissionGrantRequestId !== null && $qItem->permissionGrantRequestId > 0, 'permission_grant_request_id am Queue-Auftrag verknüpft');
        $this->assertSame(IrmEntitlementStatus::PENDING_PROVISIONING->value, $state->userEntitlements[201]['status'], 'User-Entitlement bleibt pending_provisioning bis zur 2.-Auge-Freigabe');
        $this->assertSame('requester', $userRepo->findById(4)?->roleSlug, 'users.role_id wurde vor 4AP-Freigabe NICHT geändert');

        $grantId = (int) $qItem->permissionGrantRequestId;
        /** @var PermissionGrantRequest $grant */
        $grant = $state->grantRequests[$grantId];
        $this->assertSame(PermissionGrantType::ROLE_ASSIGNMENT, $grant->grantType, 'PermissionGrantRequest hat Typ ROLE_ASSIGNMENT');
        $this->assertSame(1, $grant->roleId, 'Zielrolle ist admin (#1)');
        $this->assertSame(4, $grant->targetUserId, 'Zielbenutzer ist #4');
        $this->assertSame(1, $grant->requestedByUserId, 'Erstauge wurde aus Queue-Auftrag übernommen (#1)');
        $this->assert(str_contains((string) $grant->reason, '#301'), 'Begründung referenziert den IRM-Queue-Auftrag');

        // Zweiter Worker-Lauf fasst awaiting_approval nicht an
        $batch2 = $provSvc->processBatch(10);
        $this->assertSame(0, $batch2['processed'], 'awaiting_approval wird vom Pending-Worker ignoriert');

        // Erstauge (#1) darf nicht selbst freigeben
        $selfBlocked = false;
        try {
            $roleSvc->decidePermissionGrant(new DecidePermissionGrantDto($grantId, 1, PermissionGrantStatus::APPROVED));
        } catch (ValidationException) {
            $selfBlocked = true;
        }
        $this->assert($selfBlocked, 'Erstauge (#1) darf eigenen 4AP-Antrag nicht freigeben');

        // Begünstigter (#4) darf nicht selbst freigeben
        $beneficiaryBlocked = false;
        try {
            $roleSvc->decidePermissionGrant(new DecidePermissionGrantDto($grantId, 4, PermissionGrantStatus::APPROVED));
        } catch (ValidationException) {
            $beneficiaryBlocked = true;
        }
        $this->assert($beneficiaryBlocked, 'Begünstigter (#4) darf eigene Rollenzuweisung nicht freigeben');

        // Nicht-System-Admin (#3 teamlead) darf nicht freigeben
        $nonAdminBlocked = false;
        try {
            $roleSvc->decidePermissionGrant(new DecidePermissionGrantDto($grantId, 3, PermissionGrantStatus::APPROVED));
        } catch (AuthorizationException) {
            $nonAdminBlocked = true;
        }
        $this->assert($nonAdminBlocked, 'Nicht-System-Admin (#3) darf 4AP-Rollenzuweisung nicht freigeben');

        // Zweiter System-Admin (#2) genehmigt -> atomare Synchronisation!
        $decided = $roleSvc->decidePermissionGrant(new DecidePermissionGrantDto(
            requestId: $grantId,
            reviewerUserId: 2,
            decision: PermissionGrantStatus::APPROVED,
            comment: 'Vier-Augen-Prüfung bestanden',
        ));
        $this->assertSame(PermissionGrantStatus::APPROVED, $decided->status, 'PermissionGrantRequest wurde genehmigt');
        $this->assertSame('admin', $userRepo->findById(4)?->roleSlug, 'Benutzer #4 besitzt nach 4AP-Freigabe Rolle admin');
        $this->assertSame(IrmQueueStatus::COMPLETED, $state->queue[301]->status, 'Verknüpfter Queue-Job #301 atomar auf completed gesetzt');
        $this->assert($state->queue[301]->processedAt !== null, 'processed_at am Queue-Job gesetzt');
        $this->assertSame(IrmEntitlementStatus::ACTIVE->value, $state->userEntitlements[201]['status'], 'Verknüpftes User-Entitlement #201 atomar auf active gesetzt');

        $hasSyncAudit = false;
        foreach ($state->auditLogs as $log) {
            if ($log->action === 'irm_provisioning_completed_via_dual_control' && $log->entityId === 301) {
                $hasSyncAudit = true;
            }
        }
        $this->assert($hasSyncAudit, 'Audit-Log dokumentiert irm_provisioning_completed_via_dual_control');
    }

    private function test4ApGrantRejectionSynchronizesQueueAndBlocksBypass(): void
    {
        $env = $this->buildEnv();
        $state = $env['state'];
        $now = $this->clock->now();
        /** @var IrmProvisioningService $provSvc */
        $provSvc = $env['provisioningService'];
        /** @var RoleService $roleSvc */
        $roleSvc = $env['roleService'];
        /** @var UserRepository $userRepo */
        $userRepo = $env['userRepo'];

        $entRevisor = new IrmEntitlement(102, 10, 'ServiceAnker Revisor', 'role:revisor', null, IrmRiskLevel::CRITICAL, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'role:revisor', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $state->entitlements[102] = $entRevisor;

        // Ohne requestedByUserId (Fallback auf targetUserId #5)
        $this->enqueue($state, 302, 202, 5, $entRevisor, IrmQueueAction::GRANT, requestedByUserId: null);
        $provSvc->processBatch(10);

        $grantId = (int) $state->queue[302]->permissionGrantRequestId;
        $this->assertSame(5, $state->grantRequests[$grantId]->requestedByUserId, 'Fallback requested_by_user_id nutzt target_user_id (#5)');

        // System-Admin #1 lehnt mit Begründung ab
        $roleSvc->decidePermissionGrant(new DecidePermissionGrantDto(
            requestId: $grantId,
            reviewerUserId: 1,
            decision: PermissionGrantStatus::REJECTED,
            comment: 'Kein Revisionsmandat vorhanden',
        ));

        $this->assertSame('requester', $userRepo->findById(5)?->roleSlug, 'Rolle von Benutzer #5 blieb nach Ablehnung requester');
        $this->assertSame(IrmQueueStatus::FAILED, $state->queue[302]->status, 'Verknüpfter Queue-Job #302 auf failed gesetzt');
        $this->assert(str_contains((string) $state->queue[302]->errorMessage, 'Kein Revisionsmandat vorhanden'), 'Ablehnungsgrund im Queue-Job gespeichert');
        $this->assertSame(IrmEntitlementStatus::REVOKED->value, $state->userEntitlements[202]['status'], 'User-Entitlement #202 atomar auf revoked gesetzt');

        // Retry muss scheitern (Entitlement ist revoked)
        $retryBlocked = false;
        try {
            $provSvc->retryFailedJob(302, 1);
        } catch (ValidationException) {
            $retryBlocked = true;
        }
        $this->assert($retryBlocked, 'Retry eines abgelehnten 4AP-Jobs ist gesperrt');

        // Manueller Ticket-Fallback muss ebenfalls scheitern (kein 4AP-Bypass)
        $manualBlocked = false;
        try {
            $provSvc->convertFailedJobToManual(302, 1);
        } catch (ValidationException) {
            $manualBlocked = true;
        }
        $this->assert($manualBlocked, 'Umwandlung eines 4AP-Jobs in manuelles Ticket ist gesperrt');
    }

    private function test4ApGrantIdempotencyDeduplicationAndRoleConflict(): void
    {
        $env = $this->buildEnv();
        $state = $env['state'];
        $now = $this->clock->now();
        /** @var IrmProvisioningService $provSvc */
        $provSvc = $env['provisioningService'];

        $entAdmin = new IrmEntitlement(101, 10, 'SA Admin', 'role:admin', null, IrmRiskLevel::CRITICAL, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'role:admin', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $entCustom4Ap = new IrmEntitlement(103, 10, 'SA Sonderprüfer', 'role:custom_4ap', null, IrmRiskLevel::CRITICAL, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'role:custom_4ap', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $entAgent = new IrmEntitlement(104, 10, 'SA Bearbeiter', 'role:agent', null, IrmRiskLevel::MEDIUM, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'role:agent', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $state->entitlements = [101 => $entAdmin, 103 => $entCustom4Ap, 104 => $entAgent];

        // 1. Idempotenz für Bestands-Admin (#1 hat bereits role:admin) -> sofort completed ohne neuen 4AP-Antrag
        $this->enqueue($state, 310, 210, 1, $entAdmin, IrmQueueAction::GRANT, requestedByUserId: 2);
        $resIdemp = $provSvc->processBatch(10);
        $this->assertSame(1, $resIdemp['granted'], 'Bestands-Admin wird idempotent sofort als granted abgeschlossen');
        $this->assertSame(0, $resIdemp['awaiting_approval'], 'Kein redundanter 4AP-Antrag für Bestands-Admin');
        $this->assertSame(0, count($state->grantRequests), 'Keine PermissionGrantRequest-Zeile für Bestands-Admin angelegt');
        $this->assertSame(IrmQueueStatus::COMPLETED, $state->queue[310]->status, 'Bestands-Admin-Job sofort completed');
        $this->assertSame(IrmEntitlementStatus::ACTIVE->value, $state->userEntitlements[210]['status'], 'Bestands-Admin-Entitlement sofort active');

        // 2. Deduplizierung bestehender Pending-Grants: Zwei GRANT-Aufträge für (custom_4ap, user #4) teilen denselben Request
        $this->enqueue($state, 311, 211, 4, $entCustom4Ap, IrmQueueAction::GRANT, requestedByUserId: 1);
        $provSvc->processBatch(10);
        $firstGrantId = $state->queue[311]->permissionGrantRequestId;
        $this->assert($firstGrantId !== null, 'Erster 4AP-Antrag angelegt');

        $this->enqueue($state, 312, 212, 4, $entCustom4Ap, IrmQueueAction::GRANT, requestedByUserId: 2);
        $provSvc->processBatch(10);
        $this->assertSame($firstGrantId, $state->queue[312]->permissionGrantRequestId, 'Zweiter Auftrag verknüpft sich mit bestehendem offenem 4AP-Antrag');
        $this->assertSame(1, count($state->grantRequests), 'Kein doppelter PermissionGrantRequest erzeugt');

        // 3. 1:1-Konfliktschutz gilt auch für 4AP-Rollen: Benutzer #5 hat aktive IRM-Rolle agent -> GRANT role:admin schlägt fehl
        $this->enqueue($state, 313, 213, 5, $entAgent, IrmQueueAction::GRANT, requestedByUserId: 1);
        $provSvc->processBatch(10);
        $this->assertSame(IrmEntitlementStatus::ACTIVE->value, $state->userEntitlements[213]['status'], 'Vorbedingung: agent für #5 aktiv');

        $this->enqueue($state, 314, 214, 5, $entAdmin, IrmQueueAction::GRANT, requestedByUserId: 1, attempts: 2);
        $resConflict = $provSvc->processBatch(10);
        $this->assertSame(1, $resConflict['failed'], '1:1-Rollenkonflikt blockiert auch 4AP-GRANT bei bestehender anderer aktiver IRM-Rolle');
        $this->assertSame(1, count($state->grantRequests), 'Bei Rollenkonflikt wird kein 4AP-Antrag angelegt');
    }

    private function test4ApRevokeImmediateMinAdminsAndAutoCancelOpenGrant(): void
    {
        $env = $this->buildEnv();
        $state = $env['state'];
        $now = $this->clock->now();
        /** @var IrmProvisioningService $provSvc */
        $provSvc = $env['provisioningService'];
        /** @var RoleService $roleSvc */
        $roleSvc = $env['roleService'];
        /** @var UserRepository $userRepo */
        $userRepo = $env['userRepo'];

        $entAdmin = new IrmEntitlement(101, 10, 'SA Admin', 'role:admin', null, IrmRiskLevel::CRITICAL, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'role:admin', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $entAgent = new IrmEntitlement(104, 10, 'SA Bearbeiter', 'role:agent', null, IrmRiskLevel::MEDIUM, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'role:agent', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $state->entitlements = [101 => $entAdmin, 104 => $entAgent];

        // 1. Auto-Stornierung offener 4AP-Anträge bei eingehendem REVOKE (z. B. Austritt/Mover vor Freigabe)
        $this->enqueue($state, 320, 220, 4, $entAdmin, IrmQueueAction::GRANT, requestedByUserId: 1);
        $provSvc->processBatch(10);
        $openGrantId = (int) $state->queue[320]->permissionGrantRequestId;
        $this->assertSame(PermissionGrantStatus::PENDING, $state->grantRequests[$openGrantId]->status, '4AP-Antrag offen vor REVOKE');

        // REVOKE trifft für dasselbe User-Entitlement #220 ein
        $this->enqueue($state, 321, 220, 4, $entAdmin, IrmQueueAction::REVOKE, requestedByUserId: 3);
        $resRevokeCancel = $provSvc->processBatch(10);
        $this->assertSame(1, $resRevokeCancel['revoked'], 'REVOKE schließt sauber ab');
        $this->assertSame(PermissionGrantStatus::REVOKED, $state->grantRequests[$openGrantId]->status, 'Offener 4AP-Antrag wurde automatisch auf revoked gesetzt');
        $this->assertSame(IrmQueueStatus::FAILED, $state->queue[320]->status, 'Wartender GRANT-Queue-Job #320 wurde geschlossen');
        $this->assertSame(IrmEntitlementStatus::REVOKED->value, $state->userEntitlements[220]['status'], 'Entitlement #220 ist revoked');

        // Ein späterer Klick auf Freigeben in /admin/roles darf den ausgeschiedenen Benutzer nicht mehr hochstufen
        $lateApproveBlocked = false;
        try {
            $roleSvc->decidePermissionGrant(new DecidePermissionGrantDto($openGrantId, 2, PermissionGrantStatus::APPROVED));
        } catch (ValidationException) {
            $lateApproveBlocked = true;
        }
        $this->assert($lateApproveBlocked, 'Nachträgliche Freigabe eines automatisch stornierten 4AP-Antrags wird blockiert');
        $this->assertSame('requester', $userRepo->findById(4)?->roleSlug, 'Benutzer #4 blieb nach Stornierung requester');

        // 2. Sofortiger 4AP-REVOKE für 3. Admin (#9 -> 2 verbleiben) gelingt sofort inkl. SA-M02-Stellvertreter-Entzug
        $this->enqueue($state, 322, 222, 9, $entAdmin, IrmQueueAction::REVOKE, requestedByUserId: 1);
        $resRevokeAdmin3 = $provSvc->processBatch(10);
        $this->assertSame(1, $resRevokeAdmin3['revoked'], 'REVOKE role:admin für 3. Admin (#9) erfolgreich');
        $this->assertSame('requester', $userRepo->findById(9)?->roleSlug, 'Admin #9 wurde sofort auf requester herabgestuft');
        $this->assert(in_array(9, $state->deactivatedDeputies, true), 'Stellvertretungen von #9 wurden deaktiviert (SA-M02)');

        // 3. MIN_ACTIVE_ADMINS = 2 schützt die letzten beiden aktiven Admins (#1 und #2)
        $this->enqueue($state, 323, 223, 1, $entAdmin, IrmQueueAction::REVOKE, requestedByUserId: 2, attempts: 2);
        $resMinAdmins = $provSvc->processBatch(10);
        $this->assertSame(1, $resMinAdmins['failed'], 'REVOKE für einen der letzten 2 Admins wird durch MIN_ACTIVE_ADMINS blockiert');
        $this->assertSame('admin', $userRepo->findById(1)?->roleSlug, 'Admin #1 blieb durch MIN_ACTIVE_ADMINS geschützt');

        // 4. Regulärer GRANT auf bestehendes Admin-Konto (#1) blockiert, aber regulärer REVOKE (nicht innegehabt) ist unschädlicher No-Op
        $this->enqueue($state, 324, 224, 1, $entAgent, IrmQueueAction::GRANT, requestedByUserId: 2, attempts: 2);
        $resRegOnAdmin = $provSvc->processBatch(10);
        $this->assertSame(1, $resRegOnAdmin['failed'], 'Regulärer GRANT role:agent auf Admin-Konto bleibt blockiert');
        $this->assertSame('admin', $userRepo->findById(1)?->roleSlug, 'Admin #1 unverändert');

        $this->enqueue($state, 325, 225, 1, $entAgent, IrmQueueAction::REVOKE, requestedByUserId: 2);
        $resRegRevokeOnAdmin = $provSvc->processBatch(10);
        $this->assertSame(1, $resRegRevokeOnAdmin['revoked'], 'Regulärer REVOKE für nicht gehaltene Rolle auf Admin-Konto schließt ohne Rollenänderung ab');
        $this->assertSame('admin', $userRepo->findById(1)?->roleSlug, 'Admin #1 behält weiterhin Rolle admin');
    }

    private function testPositionBlueprintGuardsAndRequestedByUserIdTracking(): void
    {
        $env = $this->buildEnv();
        $state = $env['state'];
        $now = $this->clock->now();
        /** @var IrmService $irmSvc */
        $irmSvc = $env['irmService'];

        $entAdmin = new IrmEntitlement(101, 10, 'SA Admin', 'role:admin', null, IrmRiskLevel::CRITICAL, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'role:admin', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $entSap = new IrmEntitlement(105, 20, 'SAP Viewer', 'SAP_VIEW', null, IrmRiskLevel::LOW, false, IrmProvisioningType::MANUAL_TICKET, null, true, $now, $now, ciName: 'SAP ERP');
        $state->entitlements = [101 => $entAdmin, 105 => $entSap];

        // 1. Nicht-System-Admin (#3 teamlead) darf 4AP-Rolle nicht zum Stellen-Sollkonzept hinzufügen
        $addBlocked = false;
        try {
            $irmSvc->syncPositionEntitlements(50, [101], actorUserId: 3, comment: 'Versuch 4AP hinzuzufügen', actorIsSystemAdmin: false);
        } catch (AuthorizationException) {
            $addBlocked = true;
        }
        $this->assert($addBlocked, 'Nicht-System-Admin darf 4AP-ServiceAnker-Rolle nicht ins Stellen-Sollkonzept aufnehmen');

        // 2. System-Admin (#1) darf 4AP-Rolle ins Stellen-Sollkonzept aufnehmen
        $irmSvc->syncPositionEntitlements(50, [101], actorUserId: 1, comment: 'System-Admin definiert Admin-Stelle', actorIsSystemAdmin: true);
        $this->assertSame([101], $state->positionEntitlements[50], 'System-Admin konnte 4AP-Rolle im Sollkonzept speichern');

        // 3. Nicht-System-Admin (#3) darf 4AP-Rolle nicht entfernen ...
        $removeBlocked = false;
        try {
            $irmSvc->syncPositionEntitlements(50, [], actorUserId: 3, comment: 'Versuch 4AP zu entfernen', actorIsSystemAdmin: false);
        } catch (AuthorizationException) {
            $removeBlocked = true;
        }
        $this->assert($removeBlocked, 'Nicht-System-Admin darf 4AP-ServiceAnker-Rolle nicht aus Stellen-Sollkonzept entfernen');

        // ... darf aber reguläre Rechte (#105) hinzufügen, solange bestehendes #101 unverändert bleibt!
        $irmSvc->syncPositionEntitlements(50, [101, 105], actorUserId: 3, comment: 'Reguläres SAP-Recht ergänzt', actorIsSystemAdmin: false);
        $this->assertSame([101, 105], $state->positionEntitlements[50], 'Nicht-System-Admin kann reguläre Rechte pflegen ohne 4AP anzutasten');

        // 4. Stellen-Besetzung durch Nicht-System-Admin (#3) speichert requested_by_user_id = 3 am Queue-Auftrag
        $delta = $irmSvc->assignUserToPosition(new AssignUserPositionDto(userId: 4, positionId: 50), actorUserId: 3);
        $this->assertSame(2, count($delta->queuedJobIds), 'Beide Soll-Rechte in Provisioning-Queue eingereiht');
        foreach ($delta->queuedJobIds as $qId) {
            $this->assertSame(3, $state->queue[$qId]->requestedByUserId, "Queue-Auftrag #{$qId} protokolliert Auslöser (#3) als Erstauge");
        }

        // 5. Stellen-Antrag via /irm/request für 4AP-Rolle durch Nicht-System-Admin (#3) blockiert
        $reqPosBlocked = false;
        try {
            $irmSvc->requestEntitlement(new RequestEntitlementDto(
                requesterId: 3, ciId: 10, entitlementId: 101, justification: 'Braucht die Stelle',
                targetPositionId: 50, recipientType: 'position'
            ));
        } catch (AuthorizationException) {
            $reqPosBlocked = true;
        }
        // Stelle 50 hat #101 bereits — testen mit neuer Stelle 51 ohne #101:
        $state->positions[51] = new OrgPosition(51, 'Neue Stelle', 'POS-NEW', null, 'IT', null, true, $now, $now);
        $state->positionEntitlements[51] = [];
        $reqPosBlocked = false;
        try {
            $irmSvc->requestEntitlement(new RequestEntitlementDto(
                requesterId: 3, ciId: 10, entitlementId: 101, justification: 'Braucht die neue Stelle',
                targetPositionId: 51, recipientType: 'position'
            ));
        } catch (AuthorizationException) {
            $reqPosBlocked = true;
        }
        $this->assert($reqPosBlocked, 'Stellen-Berechtigungsantrag für 4AP-Rolle ist für Nicht-System-Admin gesperrt');

        // 6. Soll-Nacherfassung auf Stellenebene in Rezertifizierungskampagne für Nicht-System-Admin (#3) blockiert
        $captureBlocked = false;
        try {
            $irmSvc->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
                campaignId: 80, reviewerId: 3, recipientType: 'position', entitlementId: 101,
                targetPositionId: 51, provisionMode: IrmSollCaptureProvisionMode::DOCUMENT_ONLY,
                justification: 'Nacherfassung 4AP', actorPermissions: ['irm.positions.manage'], actorRoleSlug: 'teamlead'
            ));
        } catch (AuthorizationException) {
            $captureBlocked = true;
        }
        $this->assert($captureBlocked, 'Soll-Nacherfassung einer 4AP-Rolle auf Stellenebene ist für Nicht-System-Admin gesperrt');
    }

    private function testOneClickCatalogSyncIdempotencyAndRbac(): void
    {
        $env = $this->buildEnv();
        $state = $env['state'];
        $now = $this->clock->now();
        /** @var IrmServiceAnkerConnectorService $internalSvc */
        $internalSvc = $env['internalService'];
        /** @var IrmProvisioningConnectorService $connSvc */
        $connSvc = $env['connectorService'];

        // 1. Nicht-System-Admin blockiert
        $nonAdminBlocked = false;
        try {
            $internalSvc->syncMissingCatalogEntitlements(3, false);
        } catch (AuthorizationException) {
            $nonAdminBlocked = true;
        }
        $this->assert($nonAdminBlocked, '1-Klick-Katalog-Sync ist exklusiv für Systemadministratoren');

        // 2. Ungebundener Konnektor -> ValidationException
        $connSvc->updateInternalConnector(new UpdateInternalServiceAnkerConnectorDto(1, 'ServiceAnker (Integriert)', null, false), 1, true);
        $unboundBlocked = false;
        try {
            $internalSvc->syncMissingCatalogEntitlements(1, true);
        } catch (ValidationException) {
            $unboundBlocked = true;
        }
        $this->assert($unboundBlocked, '1-Klick-Katalog-Sync erfordert gebundenes CI');

        // CI #10 wieder binden & 2 bestehende Entitlements vorab anlegen (einmal via provisioning_target, einmal via identifier)
        $connSvc->updateInternalConnector(new UpdateInternalServiceAnkerConnectorDto(1, 'ServiceAnker (Integriert)', 10, true), 1, true);
        $state->entitlements = [
            1 => new IrmEntitlement(1, 10, 'Bestehende Agent-Rolle', 'CUSTOM_AGENT_ID', null, IrmRiskLevel::MEDIUM, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'role:agent', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1),
            2 => new IrmEntitlement(2, 10, 'Bestehendes IT-SC', 'service_center:it:agent', null, IrmRiskLevel::MEDIUM, false, IrmProvisioningType::MANUAL_TICKET, null, true, $now, $now, ciName: 'ServiceAnker ITSM Portal'),
        ];

        // Erwartete Kandidaten: 6 Rollen + 2 aktive SC * 2 (4) + 2 aktive Gruppen = 12 gesamt, davon 2 bereits vorhanden -> 10 neu!
        $res1 = $internalSvc->syncMissingCatalogEntitlements(1, true);
        $this->assertSame(10, $res1['created'], 'Erster Katalog-Sync legt exakt 10 fehlende Berechtigungen an');
        $this->assertSame(2, $res1['skipped'], 'Erster Katalog-Sync überspringt exakt 2 bestehende Berechtigungen');
        $this->assertSame(10, $res1['ci_id'], 'Katalog-Sync arbeitet am gebundenen CI #10');
        $this->assert(in_array('role:admin', $res1['created_targets'], true), '4AP-Rolle role:admin wurde in den Katalog übernommen');
        $this->assert(in_array('role:revisor', $res1['created_targets'], true), '4AP-Rolle role:revisor wurde in den Katalog übernommen');
        $this->assert(in_array('role:custom_4ap', $res1['created_targets'], true), '4AP-Custom-Rolle wurde in den Katalog übernommen');
        $this->assert(!in_array('service_center:old_sc:agent', $res1['created_targets'], true), 'Inaktives Service-Center wurde nicht angelegt');
        $this->assert(!in_array('group:archived-group', $res1['created_targets'], true), 'Inaktive Gruppe wurde nicht angelegt');

        // Risikostufen prüfen: 4AP-Rollen = CRITICAL, vertrauliches HR lead = CRITICAL, HR agent = HIGH, Gruppe = LOW
        $byTarget = [];
        foreach ($state->entitlements as $ent) {
            $key = strtolower((string) ($ent->provisioningTarget ?: $ent->identifier));
            $byTarget[$key] = $ent;
        }
        $this->assertSame(IrmRiskLevel::CRITICAL, $byTarget['role:admin']->riskLevel, 'role:admin hat Risiko CRITICAL');
        $this->assertSame(IrmRiskLevel::CRITICAL, $byTarget['role:custom_4ap']->riskLevel, '4AP-Custom-Rolle hat Risiko CRITICAL');
        $this->assertSame(IrmRiskLevel::CRITICAL, $byTarget['service_center:hr:lead']->riskLevel, 'Vertrauliches SC Lead hat Risiko CRITICAL');
        $this->assertSame(IrmRiskLevel::HIGH, $byTarget['service_center:hr:agent']->riskLevel, 'Vertrauliches SC Agent hat Risiko HIGH');
        $this->assertSame(IrmRiskLevel::LOW, $byTarget['group:1st-level-support']->riskLevel, 'Gruppe hat Risiko LOW');

        // 2. Lauf -> 100 % idempotent (0 angelegt, 12 übersprungen)
        $res2 = $internalSvc->syncMissingCatalogEntitlements(1, true);
        $this->assertSame(0, $res2['created'], 'Zweiter Katalog-Sync legt 0 Duplikate an (idempotent)');
        $this->assertSame(12, $res2['skipped'], 'Zweiter Katalog-Sync überspringt alle 12 vorhandenen Einträge');

        $hasSyncAudit = false;
        foreach ($state->auditLogs as $log) {
            if ($log->action === 'irm_internal_catalog_synced' && $log->actorUserId === 1) {
                $hasSyncAudit = true;
            }
        }
        $this->assert($hasSyncAudit, 'Audit-Log dokumentiert irm_internal_catalog_synced');
    }

    private function testStaticMigrationsRoutesViewsAndI18nIntegrity(): void
    {
        $migrationFiles = [
            $this->rootDir . '/database/migrations/105_irm_internal_connector_dual_control_bridge.sql',
            $this->rootDir . '/database/migrations/mysql/105_irm_internal_connector_dual_control_bridge.sql',
            $this->rootDir . '/database/migrations/pgsql/105_irm_internal_connector_dual_control_bridge.sql',
            $this->rootDir . '/database/migrations/sqlsrv/105_irm_internal_connector_dual_control_bridge.sql',
        ];
        foreach ($migrationFiles as $mf) {
            $this->assert(is_file($mf), 'Migration 105 vorhanden: ' . basename(dirname($mf)) . '/' . basename($mf));
            $sql = (string) file_get_contents($mf);
            $this->assert(str_contains($sql, 'permission_grant_request_id'), 'Migration 105 enthält permission_grant_request_id');
            $this->assert(str_contains($sql, 'requested_by_user_id'), 'Migration 105 enthält requested_by_user_id');
        }
        $mysqlSql = (string) file_get_contents($migrationFiles[0]);
        $this->assert(str_contains($mysqlSql, 'awaiting_approval'), 'MySQL-Migration 105 erweitert status-ENUM um awaiting_approval');

        $routes = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $this->assert(str_contains($routes, '/irm/entitlements/connectors/sync-serviceanker-catalog'), 'Katalog-Sync-Route registriert');

        $queueView = (string) file_get_contents($this->rootDir . '/views/irm/queue_index.php');
        $this->assert(str_contains($queueView, 'AWAITING_APPROVAL'), 'Queue-View behandelt Status AWAITING_APPROVAL');
        $this->assert(str_contains($queueView, '/admin/roles'), 'Queue-View verlinkt zur 4AP-Freigabe unter /admin/roles');

        $posView = (string) file_get_contents($this->rootDir . '/views/irm/positions_show.php');
        $this->assert(str_contains($posView, 'privilegedServiceAnkerEntitlementIds'), 'Stellen-View schützt 4AP-ServiceAnker-Rollen im Sollkonzept');

        $connView = (string) file_get_contents($this->rootDir . '/views/irm/provisioning_connectors.php');
        $this->assert(str_contains($connView, '/irm/entitlements/connectors/sync-serviceanker-catalog'), 'Konnektor-View enthält 1-Klick-Katalog-Sync-Button');

        $entView = (string) file_get_contents($this->rootDir . '/views/irm/entitlements_index.php');
        $this->assert(str_contains($entView, '/irm/entitlements/connectors/sync-serviceanker-catalog'), 'Entitlement-View enthält 1-Klick-Katalog-Sync-Button');

        $rolesView = (string) file_get_contents($this->rootDir . '/views/admin/roles.php');
        $this->assert(str_contains($rolesView, '$grant->reason'), 'Rollen-View zeigt die Antragsbegründung für IRM-4AP-Anträge');
    }
}
