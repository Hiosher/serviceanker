<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\CreateIrmEntitlementDto;
use App\DTOs\CreateServiceAnkerLiveSnapshotDto;
use App\DTOs\CreateTargetSystemSnapshotDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateInternalServiceAnkerConnectorDto;
use App\DTOs\UpdateIrmEntitlementDto;
use App\DTOs\UpdateIrmProvisioningConnectorDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\ImportMode;
use App\Enums\IrmConnectorAuthType;
use App\Enums\IrmConnectorType;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\IrmRiskLevel;
use App\Enums\ServiceCenterMemberRole;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\CustomGroup;
use App\Models\IrmEntitlement;
use App\Models\IrmProvisioningConnector;
use App\Models\IrmProvisioningQueueItem;
use App\Models\IrmTargetSystemSnapshot;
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
use App\Services\ImportExport\IrmImportExportHandler;
use App\Services\IrmProvisioningConnectorService;
use App\Services\IrmProvisioningService;
use App\Services\IrmService;
use App\Services\IrmServiceAnkerConnectorService;
use App\Services\RoleService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit- & Integrations-Tests für F-124:
 * Integrierter ServiceAnker-Provisionierungs-Konnektor (In-Process System-Adapter)
 * und direkter Live-Ist-Snapshot für den Soll-Ist-Abgleich im IRM.
 */
final class IrmInternalServiceAnkerConnectorTest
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
            $testKey = 'f124-unit-test-key-32-bytes-minimum-1234';
            putenv('APP_KEY=' . $testKey);
            $_ENV['APP_KEY'] = $testKey;
        }
        $this->rootDir = dirname(__DIR__, 2);
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-29 14:00:00', new DateTimeZone('UTC'));
            }
        };
    }

    public function runAll(): void
    {
        $this->testTargetParsingValidationAnd4ApExclusion();
        $this->testSystemConnectorLifecycleRbacAndSelfTest();
        $this->testRoleProvisioningConflictFallbackDeputiesAnd4ApProtection();
        $this->testServiceCenterProvenanceHierarchyAndForeignProtection();
        $this->testCustomGroupProvisioningAndInactiveUserLeaver();
        $this->testLiveSnapshotRbacScopesAndMatching();
        $this->testEntitlementRbacAndCsvImportGuards();
        $this->testStaticMigrationsRoutesViewsAndJsIntegrity();

        echo "✅ [OK] IrmInternalServiceAnkerConnectorTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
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
     * Erzeugt eine treiberunabhängige In-Memory-Testumgebung mit vollständigen Repository-Doubles.
     *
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
            3 => new Role(3, 'teamlead', 'Teamleitung', null, true, UserRole::TEAMLEAD, $now, ['ticket.work']),
            4 => new Role(4, 'agent', 'Bearbeiter', null, true, UserRole::AGENT, $now, ['ticket.work']),
            5 => new Role(5, 'requester', 'Mitarbeiter', null, true, UserRole::REQUESTER, $now, []),
            6 => new Role(6, 'custom_4ap', 'Sonderprüfer 4AP', null, false, UserRole::AGENT, $now, ['audit.view_ip']),
            7 => new Role(7, 'custom_analyst', 'Service Analyst', null, false, UserRole::AGENT, $now, ['ticket.work']),
        ];

        $makeUser = static function (int $id, string $username, string $email, string $first, string $last, Role $role, bool $active = true, string $authSource = 'local', bool $anonymized = false) use ($now): User {
            return new User(
                id: $id,
                roleId: $role->id,
                role: $role->baseRole,
                roleName: $role->name,
                username: $username,
                email: $email,
                passwordHash: '',
                firstName: $first,
                lastName: $last,
                department: 'IT',
                phone: null,
                isActive: $active,
                isAnonymized: $anonymized,
                anonymizedAt: null,
                failedLoginAttempts: 0,
                lockedUntil: null,
                lastLoginAt: null,
                createdAt: $now,
                updatedAt: $now,
                authSource: $authSource,
                roleSlug: $role->slug,
            );
        };

        $state->users = [
            1 => $makeUser(1, 'admin', 'admin@example.org', 'Sys', 'Admin', $state->roles[1]),
            2 => $makeUser(2, 'admin2', 'admin2@example.org', 'Second', 'Admin', $state->roles[1]),
            3 => $makeUser(3, 'revisor', 'revisor@example.org', 'Rev', 'Isor', $state->roles[2]),
            4 => $makeUser(4, 'max.mustermann', 'max@example.org', 'Max', 'Mustermann', $state->roles[5]),
            5 => $makeUser(5, 'ldap.user', 'ldap@example.org', 'Lena', 'Ldap', $state->roles[5], true, 'ldap'),
            6 => $makeUser(6, 'priv.user', 'priv@example.org', 'Paul', 'Privileged', $state->roles[6]),
            7 => $makeUser(7, 'inactive.user', 'inactive@example.org', 'Ina', 'Aktiv', $state->roles[4], false),
            8 => $makeUser(8, 'requester', 'requester@example.org', 'Demo', 'Requester', $state->roles[5]),
        ];

        $state->cis = [
            10 => new ConfigurationItem(
                id: 10, ciNumber: 'CI-SW-002', name: 'ServiceAnker ITSM Portal', type: CiType::SOFTWARE,
                status: CiStatus::OPERATIONAL, ownerId: 1, ownerName: 'Sys Admin', location: 'RZ1', ipAddress: null,
                attributes: [], createdAt: $now, updatedAt: $now
            ),
            20 => new ConfigurationItem(
                id: 20, ciNumber: 'CI-APP-SAP', name: 'SAP ERP', type: CiType::SOFTWARE,
                status: CiStatus::OPERATIONAL, ownerId: 1, ownerName: 'Sys Admin', location: 'RZ1', ipAddress: null,
                attributes: [], createdAt: $now, updatedAt: $now
            ),
        ];

        $state->serviceCenters = [
            1 => new ServiceCenter(1, 'it', 'IT', 'IT-Service', null, null, null, false, true, $now, $now),
            2 => new ServiceCenter(2, 'hr', 'HR', 'Personal (HR)', null, null, null, true, true, $now, $now),
            3 => new ServiceCenter(3, 'old_sc', 'OLD', 'Deaktiviert', null, null, null, false, false, $now, $now),
        ];
        // Map "centerId:userId" => ['member_role' => 'agent'|'lead', 'source' => 'manual'|'ldap'|'scim'|'irm', 'is_primary' => false]
        $state->scUsers = [];

        $state->groups = [
            1 => new CustomGroup(1, '1st-level-support', '1st-Level Support', null, true, $now, $now),
            2 => new CustomGroup(2, 'cab-board', 'CAB Gremium', null, true, $now, $now),
            3 => new CustomGroup(3, 'archived-group', 'Archivierte Gruppe', null, false, $now, $now),
        ];
        // Map "groupId:userId" => true
        $state->groupMembers = [];

        $state->connectors = [
            1 => new IrmProvisioningConnector(
                id: 1,
                name: 'ServiceAnker (Integriert)',
                ciId: null,
                targetUrl: 'internal://serviceanker',
                httpMethod: 'INTERNAL',
                authType: IrmConnectorAuthType::NONE,
                authHeaderName: null,
                authSecretEncrypted: null,
                timeoutSeconds: 10,
                isActive: false,
                lastTestedAt: null,
                lastTestStatus: null,
                lastTestMessage: null,
                createdAt: $now,
                updatedAt: $now,
                ciName: null,
                ciNumber: null,
                entitlementsCount: 0,
                connectorType: IrmConnectorType::INTERNAL_SERVICEANKER,
                isSystem: true,
            ),
        ];

        $state->entitlements = [];
        $state->userEntitlements = []; // ueId => ['id', 'user_id', 'entitlement_id', 'status']
        $state->queue = [];            // queueId => IrmProvisioningQueueItem
        $state->grantRequests = [];    // grantId => \App\Models\PermissionGrantRequest
        $state->snapshots = [];
        $state->snapshotItems = [];
        $state->deactivatedDeputies = [];
        $state->auditLogs = [];

        $connRepo = new class($pdo, $state, $now) extends IrmProvisioningConnectorRepository {
            public function __construct(PDO $pdo, private \stdClass $state, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findAll(?int $ciId = null, bool $onlyActive = false): array {
                return array_values(array_filter($this->state->connectors, static function (IrmProvisioningConnector $c) use ($ciId, $onlyActive): bool {
                    if ($onlyActive && !$c->isActive) { return false; }
                    if ($ciId !== null && $ciId > 0) {
                        return $c->ciId === $ciId || ($c->ciId === null && !$c->isSystem);
                    }
                    return true;
                }));
            }
            public function findInternalServiceAnker(): ?IrmProvisioningConnector {
                foreach ($this->state->connectors as $c) {
                    if ($c->isInternalServiceAnker()) { return $c; }
                }
                return null;
            }
            public function findById(int $id): ?IrmProvisioningConnector { return $this->state->connectors[$id] ?? null; }
            public function findActiveForCi(int $ciId, ?IrmConnectorType $connectorType = IrmConnectorType::WEBHOOK): ?IrmProvisioningConnector {
                foreach ($this->state->connectors as $c) {
                    if ($c->ciId === $ciId && $c->isActive && ($connectorType === null || $c->connectorType === $connectorType)) {
                        return $c;
                    }
                }
                return null;
            }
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
            public function toggleActive(int $id, bool $isActive): void {
                $old = $this->state->connectors[$id] ?? null;
                if ($old === null) { return; }
                $this->state->connectors[$id] = new IrmProvisioningConnector(
                    id: $old->id, name: $old->name, ciId: $old->ciId, targetUrl: $old->targetUrl,
                    httpMethod: $old->httpMethod, authType: $old->authType, authHeaderName: $old->authHeaderName,
                    authSecretEncrypted: $old->authSecretEncrypted, timeoutSeconds: $old->timeoutSeconds, isActive: $isActive,
                    lastTestedAt: $old->lastTestedAt, lastTestStatus: $old->lastTestStatus, lastTestMessage: $old->lastTestMessage,
                    createdAt: $old->createdAt, updatedAt: $this->now,
                    ciName: $old->ciName, ciNumber: $old->ciNumber, entitlementsCount: $old->entitlementsCount,
                    connectorType: $old->connectorType, isSystem: $old->isSystem
                );
            }
            public function recordTestResult(int $id, string $status, ?string $message, DateTimeImmutable $testedAtUtc): void {
                $old = $this->state->connectors[$id] ?? null;
                if ($old === null) { return; }
                $this->state->connectors[$id] = new IrmProvisioningConnector(
                    id: $old->id, name: $old->name, ciId: $old->ciId, targetUrl: $old->targetUrl,
                    httpMethod: $old->httpMethod, authType: $old->authType, authHeaderName: $old->authHeaderName,
                    authSecretEncrypted: $old->authSecretEncrypted, timeoutSeconds: $old->timeoutSeconds, isActive: $old->isActive,
                    lastTestedAt: $testedAtUtc, lastTestStatus: $status, lastTestMessage: $message,
                    createdAt: $old->createdAt, updatedAt: $testedAtUtc,
                    ciName: $old->ciName, ciNumber: $old->ciNumber, entitlementsCount: $old->entitlementsCount,
                    connectorType: $old->connectorType, isSystem: $old->isSystem
                );
            }
            public function delete(int $id): void {
                if (isset($this->state->connectors[$id]) && !$this->state->connectors[$id]->isSystem) {
                    unset($this->state->connectors[$id]);
                }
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

        $userRepo = new class($pdo, $state, $now) extends UserRepository {
            public function __construct(PDO $pdo, private \stdClass $state, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findAll(): array { return array_values($this->state->users); }
            public function findById(int $id): ?User { return $this->state->users[$id] ?? null; }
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
                    id: $u->id,
                    roleId: $r->id,
                    role: $r->baseRole,
                    roleName: $r->name,
                    username: $u->username,
                    email: $u->email,
                    passwordHash: $u->passwordHash,
                    firstName: $u->firstName,
                    lastName: $u->lastName,
                    department: $u->department,
                    phone: $u->phone,
                    isActive: $u->isActive,
                    isAnonymized: $u->isAnonymized,
                    anonymizedAt: $u->anonymizedAt,
                    failedLoginAttempts: $u->failedLoginAttempts,
                    lockedUntil: $u->lockedUntil,
                    lastLoginAt: $u->lastLoginAt,
                    createdAt: $u->createdAt,
                    updatedAt: $nowUtc,
                    authSource: $u->authSource,
                    roleSlug: $r->slug,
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
            public function findUserCenterAssignment(int $centerId, int $userId): ?array {
                return $this->state->scUsers[$centerId . ':' . $userId] ?? null;
            }
            public function assignUserToCenter(int $centerId, int $userId, ServiceCenterMemberRole $memberRole, bool $isPrimary = false, string $source = 'manual'): void {
                $cleanSource = in_array($source, ['manual', 'ldap', 'scim', 'irm'], true) ? $source : 'manual';
                $key = $centerId . ':' . $userId;
                if (isset($this->state->scUsers[$key])) {
                    $this->state->scUsers[$key]['member_role'] = $memberRole->value;
                    return;
                }
                $this->state->scUsers[$key] = ['member_role' => $memberRole->value, 'source' => $cleanSource, 'is_primary' => $isPrimary];
            }
            public function updateUserCenterMemberRole(int $centerId, int $userId, ServiceCenterMemberRole $memberRole): void {
                $key = $centerId . ':' . $userId;
                if (isset($this->state->scUsers[$key])) {
                    $this->state->scUsers[$key]['member_role'] = $memberRole->value;
                }
            }
            public function removeUserCenterMembership(int $centerId, int $userId, ?string $onlySource = null): int {
                $key = $centerId . ':' . $userId;
                if (!isset($this->state->scUsers[$key])) { return 0; }
                if ($onlySource !== null && $onlySource !== '' && $this->state->scUsers[$key]['source'] !== $onlySource) { return 0; }
                unset($this->state->scUsers[$key]);
                return 1;
            }
            public function revokeManagedMembershipsNotIn(int $userId, string $source, array $keepCenterIds, array $managedCenterIds = []): int {
                if (!in_array($source, ['ldap', 'scim'], true)) { return 0; }
                $removed = 0;
                foreach ($this->state->scUsers as $key => $row) {
                    [$cid, $uid] = array_map('intval', explode(':', $key));
                    if ($uid === $userId && $row['source'] === $source && !in_array($cid, $keepCenterIds, true)) {
                        unset($this->state->scUsers[$key]);
                        $removed++;
                    }
                }
                return $removed;
            }
            public function findAllDirectAssignmentsForSnapshot(bool $includeInactiveUsers = false): array {
                $out = [];
                foreach ($this->state->scUsers as $key => $row) {
                    [$cid, $uid] = array_map('intval', explode(':', $key));
                    $u = $this->state->users[$uid] ?? null;
                    $sc = $this->state->serviceCenters[$cid] ?? null;
                    if ($u === null || $sc === null || $u->isAnonymized) { continue; }
                    if (!$includeInactiveUsers && !$u->isActive) { continue; }
                    $out[] = [
                        'user_id' => $u->id, 'username' => $u->username, 'email' => $u->email,
                        'full_name' => $u->fullName(), 'user_is_active' => $u->isActive,
                        'center_id' => $sc->id, 'center_slug' => $sc->slug, 'center_name' => $sc->name,
                        'member_role' => $row['member_role'], 'source' => $row['source'],
                    ];
                }
                return $out;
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
            public function isMember(int $groupId, int $userId): bool {
                return isset($this->state->groupMembers[$groupId . ':' . $userId]);
            }
            public function addMember(int $groupId, int $userId): bool {
                $key = $groupId . ':' . $userId;
                if (isset($this->state->groupMembers[$key])) { return false; }
                $this->state->groupMembers[$key] = true;
                return true;
            }
            public function removeMember(int $groupId, int $userId): bool {
                $key = $groupId . ':' . $userId;
                if (!isset($this->state->groupMembers[$key])) { return false; }
                unset($this->state->groupMembers[$key]);
                return true;
            }
            public function findAllMembershipsForSnapshot(bool $includeInactiveUsers = false): array {
                $out = [];
                foreach ($this->state->groupMembers as $key => $_) {
                    [$gid, $uid] = array_map('intval', explode(':', $key));
                    $u = $this->state->users[$uid] ?? null;
                    $g = $this->state->groups[$gid] ?? null;
                    if ($u === null || $g === null || $u->isAnonymized) { continue; }
                    if (!$includeInactiveUsers && !$u->isActive) { continue; }
                    $out[] = [
                        'user_id' => $u->id, 'username' => $u->username, 'email' => $u->email,
                        'full_name' => $u->fullName(), 'user_is_active' => $u->isActive,
                        'group_id' => $g->id, 'group_slug' => $g->slug, 'group_name' => $g->name,
                    ];
                }
                return $out;
            }
        };

        $irmRepo = new class($pdo, $state, $now) extends IrmRepository {
            private int $nextEntId = 500;
            public function __construct(PDO $pdo, private \stdClass $state, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findEntitlementById(int $id): ?IrmEntitlement { return $this->state->entitlements[$id] ?? null; }
            public function findEntitlementsByCiId(int $ciId, bool $onlyActive = false, ?int $limit = null, int $offset = 0): array {
                return array_values(array_filter($this->state->entitlements, static function (IrmEntitlement $e) use ($ciId, $onlyActive): bool {
                    return $e->ciId === $ciId && (!$onlyActive || $e->isActive);
                }));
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
            public function updateEntitlement(UpdateIrmEntitlementDto $dto): void {
                $old = $this->state->entitlements[$dto->id] ?? null;
                if ($old === null) { return; }
                $conn = $dto->provisioningConnectorId !== null ? ($this->state->connectors[$dto->provisioningConnectorId] ?? null) : null;
                $this->state->entitlements[$dto->id] = new IrmEntitlement(
                    id: $old->id, ciId: $old->ciId, name: $dto->name, identifier: $dto->identifier,
                    description: $dto->description, riskLevel: $dto->riskLevel,
                    isAutoProvisionable: $dto->isAutoProvisionable, provisioningType: $dto->provisioningType,
                    provisioningTarget: $dto->provisioningTarget, isActive: $dto->isActive,
                    createdAt: $old->createdAt, updatedAt: $this->now, ciName: $old->ciName,
                    provisioningConnectorId: $dto->provisioningConnectorId, provisioningConnectorName: $conn?->name
                );
            }
            public function findActiveInternalTargetsForUserOnCi(int $userId, int $ciId, ?int $excludeUserEntitlementId = null): array {
                $out = [];
                foreach ($this->state->userEntitlements as $ue) {
                    if ($ue['user_id'] !== $userId || $ue['status'] !== IrmEntitlementStatus::ACTIVE->value) { continue; }
                    if ($excludeUserEntitlementId !== null && $ue['id'] === $excludeUserEntitlementId) { continue; }
                    $ent = $this->state->entitlements[$ue['entitlement_id']] ?? null;
                    if ($ent === null || $ent->ciId !== $ciId || $ent->provisioningType !== IrmProvisioningType::INTERNAL_SERVICEANKER) { continue; }
                    $out[] = [
                        'user_entitlement_id' => $ue['id'],
                        'entitlement_id'      => $ent->id,
                        'identifier'          => $ent->identifier,
                        'provisioning_target' => $ent->provisioningTarget,
                    ];
                }
                return $out;
            }
            public function findStaleProcessingQueueItems(DateTimeImmutable $cutoffUtc, int $limit = 25): array { return []; }
            public function findPendingQueueItems(int $limit = 25): array {
                return array_values(array_filter($this->state->queue, static fn(IrmProvisioningQueueItem $q): bool => $q->status === IrmQueueStatus::PENDING));
            }
            public function claimQueueItemForProcessing(int $id, ?DateTimeImmutable $nowUtc = null): bool {
                $q = $this->state->queue[$id] ?? null;
                if ($q === null || $q->status !== IrmQueueStatus::PENDING) { return false; }
                $this->state->queue[$id] = $this->cloneQueueWithStatus($q, IrmQueueStatus::PROCESSING, $q->attempts, $q->errorMessage, $q->processedAt);
                return true;
            }
            public function updateQueueItemStatus(int $id, IrmQueueStatus $status, int $attempts, ?string $errorMessage = null, ?DateTimeImmutable $processedAt = null): void {
                $q = $this->state->queue[$id] ?? null;
                if ($q === null) { return; }
                $this->state->queue[$id] = $this->cloneQueueWithStatus($q, $status, $attempts, $errorMessage, $processedAt);
            }
            public function updateUserEntitlementStatus(int $id, IrmEntitlementStatus $status): void {
                if (isset($this->state->userEntitlements[$id])) {
                    $this->state->userEntitlements[$id]['status'] = $status->value;
                }
            }
            public function linkPermissionGrantToQueueItem(int $id, int $permissionGrantRequestId): void {
                $q = $this->state->queue[$id] ?? null;
                if ($q === null) { return; }
                $this->state->queue[$id] = new IrmProvisioningQueueItem(
                    id: $q->id, userEntitlementId: $q->userEntitlementId, action: $q->action, status: $q->status,
                    attempts: $q->attempts, errorMessage: $q->errorMessage, scheduledAt: $q->scheduledAt, processedAt: $q->processedAt,
                    createdAt: $q->createdAt, userId: $q->userId, userName: $q->userName, userEmail: $q->userEmail,
                    userLdapDn: $q->userLdapDn, entitlementName: $q->entitlementName, entitlementIdentifier: $q->entitlementIdentifier,
                    provisioningType: $q->provisioningType, provisioningTarget: $q->provisioningTarget,
                    ciId: $q->ciId, ciName: $q->ciName, accessManagerId: $q->accessManagerId,
                    provisioningConnectorId: $q->provisioningConnectorId,
                    permissionGrantRequestId: $permissionGrantRequestId,
                    permissionGrantStatus: 'pending',
                    requestedByUserId: $q->requestedByUserId,
                );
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
            private function cloneQueueWithStatus(IrmProvisioningQueueItem $q, IrmQueueStatus $status, int $attempts, ?string $error, ?DateTimeImmutable $processedAt): IrmProvisioningQueueItem {
                return new IrmProvisioningQueueItem(
                    id: $q->id, userEntitlementId: $q->userEntitlementId, action: $q->action, status: $status,
                    attempts: $attempts, errorMessage: $error, scheduledAt: $q->scheduledAt, processedAt: $processedAt,
                    createdAt: $q->createdAt, userId: $q->userId, userName: $q->userName, userEmail: $q->userEmail,
                    userLdapDn: $q->userLdapDn, entitlementName: $q->entitlementName, entitlementIdentifier: $q->entitlementIdentifier,
                    provisioningType: $q->provisioningType, provisioningTarget: $q->provisioningTarget,
                    ciId: $q->ciId, ciName: $q->ciName, accessManagerId: $q->accessManagerId,
                    provisioningConnectorId: $q->provisioningConnectorId,
                    permissionGrantRequestId: $q->permissionGrantRequestId,
                    permissionGrantStatus: $q->permissionGrantStatus,
                    requestedByUserId: $q->requestedByUserId,
                );
            }
        };

        $targetRepo = new class($pdo, $state, $now) extends IrmTargetSystemRepository {
            private int $nextSnapId = 1;
            public function __construct(PDO $pdo, private \stdClass $state, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function insertSnapshot(CreateTargetSystemSnapshotDto $dto, int $importedByUserId): int {
                $id = $this->nextSnapId++;
                $matched = count(array_filter($dto->records, static fn(array $r): bool => !empty($r['matched_user_id'])));
                $ci = $this->state->cis[$dto->ciId] ?? null;
                $this->state->snapshots[$id] = new IrmTargetSystemSnapshot(
                    id: $id, ciId: $dto->ciId, importTemplateId: $dto->importTemplateId, name: $dto->name,
                    importedBy: $importedByUserId, snapshotDate: $dto->snapshotDate, filename: $dto->filename,
                    totalRecords: count($dto->records), matchedUsersCount: $matched,
                    unmatchedUsersCount: count($dto->records) - $matched, notes: $dto->notes,
                    createdAt: $this->now, ciName: $ci?->name
                );
                $this->state->snapshotItems[$id] = $dto->records;
                return $id;
            }
            public function findSnapshotById(int $id): ?IrmTargetSystemSnapshot { return $this->state->snapshots[$id] ?? null; }
            public function findSnapshotItems(int $snapshotId): array { return $this->state->snapshotItems[$snapshotId] ?? []; }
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

        $grantRepo = new class($pdo, $state) extends PermissionGrantRequestRepository {
            private int $nextId = 900;
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            public function insertRoleAssignment(\App\DTOs\RequestRoleAssignmentGrantDto $dto, DateTimeImmutable $nowUtc): int {
                $id = $this->nextId++;
                $this->state->grantRequests[$id] = new \App\Models\PermissionGrantRequest(
                    id: $id, permissionSlug: null, roleId: $dto->roleId, requestedByUserId: $dto->requestedByUserId,
                    status: \App\Enums\PermissionGrantStatus::PENDING, reason: $dto->reason,
                    reviewedByUserId: null, reviewedAt: null, reviewComment: null, createdAt: $nowUtc, updatedAt: $nowUtc,
                    grantType: \App\Enums\PermissionGrantType::ROLE_ASSIGNMENT, targetUserId: $dto->targetUserId,
                );
                return $id;
            }
            public function findPendingRoleAssignmentByRoleAndUser(int $roleId, int $userId): ?\App\Models\PermissionGrantRequest {
                foreach ($this->state->grantRequests as $g) {
                    if (
                        $g->grantType === \App\Enums\PermissionGrantType::ROLE_ASSIGNMENT
                        && $g->status === \App\Enums\PermissionGrantStatus::PENDING
                        && $g->roleId === $roleId
                        && $g->targetUserId === $userId
                    ) {
                        return $g;
                    }
                }
                return null;
            }
            public function revokePendingById(int $id, DateTimeImmutable $nowUtc, ?string $comment = null): bool {
                $g = $this->state->grantRequests[$id] ?? null;
                if ($g === null || $g->status !== \App\Enums\PermissionGrantStatus::PENDING) { return false; }
                $this->state->grantRequests[$id] = new \App\Models\PermissionGrantRequest(
                    id: $g->id, permissionSlug: $g->permissionSlug, roleId: $g->roleId, requestedByUserId: $g->requestedByUserId,
                    status: \App\Enums\PermissionGrantStatus::REVOKED, reason: $g->reason,
                    reviewedByUserId: null, reviewedAt: null, reviewComment: $comment, createdAt: $g->createdAt, updatedAt: $nowUtc,
                    grantType: $g->grantType, targetUserId: $g->targetUserId,
                );
                return true;
            }
        };

        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);
        $roleService = new RoleService($pdo, $roleRepo, $permRepo, $auditLogger, $this->clock, $grantRepo, $userRepo, $irmRepo);

        $internalService = new IrmServiceAnkerConnectorService(
            pdo:                              $pdo,
            connectorRepository:              $connRepo,
            irmRepository:                    $irmRepo,
            targetSystemRepository:           $targetRepo,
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
            'pdo'                 => $pdo,
            'state'               => $state,
            'connRepo'            => $connRepo,
            'irmRepo'             => $irmRepo,
            'targetRepo'          => $targetRepo,
            'cmdbRepo'            => $cmdbRepo,
            'userRepo'            => $userRepo,
            'roleRepo'            => $roleRepo,
            'scRepo'              => $scRepo,
            'groupRepo'           => $groupRepo,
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
            id: $queueId,
            userEntitlementId: $ueId,
            action: $action,
            status: IrmQueueStatus::PENDING,
            attempts: $attempts,
            errorMessage: null,
            scheduledAt: $now,
            processedAt: null,
            createdAt: $now,
            userId: $u->id,
            userName: $u->fullName(),
            userEmail: $u->email,
            userLdapDn: null,
            entitlementName: $ent->name,
            entitlementIdentifier: $ent->identifier,
            provisioningType: $ent->provisioningType,
            provisioningTarget: $ent->provisioningTarget,
            ciId: $ent->ciId,
            ciName: $ent->ciName,
            accessManagerId: 1,
            provisioningConnectorId: $ent->provisioningConnectorId,
        );
    }

    private function testTargetParsingValidationAnd4ApExclusion(): void
    {
        $env = $this->buildEnv();
        /** @var IrmServiceAnkerConnectorService $svc */
        $svc = $env['internalService'];

        $r = $svc->validateTargetOrFail('ROLE:Agent');
        $this->assertSame('role', $r['kind'], 'Ziel-Typ role erkannt');
        $this->assertSame('role:agent', $r['canonical'], 'Kanonische Kleinschreibung für Rolle');

        $sc = $svc->validateTargetOrFail('service_center:HR:LEAD');
        $this->assertSame('service_center', $sc['kind'], 'Ziel-Typ service_center erkannt');
        $this->assertSame('service_center:hr:lead', $sc['canonical'], 'Kanonische Kleinschreibung für Service-Center (vertraulich erlaubt)');

        $g = $svc->validateTargetOrFail('group:1st-level-support');
        $this->assertSame('group', $g['kind'], 'Ziel-Typ group erkannt');
        $this->assertSame('group:1st-level-support', $g['canonical'], 'Kanonische Kleinschreibung für Gruppe');

        foreach (['', 'invalid', 'role:x', 'service_center:it:owner', 'service_center:old_sc:agent', 'group:archived-group', 'role:nonexistent'] as $bad) {
            $threw = false;
            try {
                $svc->validateTargetOrFail($bad);
            } catch (ValidationException) {
                $threw = true;
            }
            $this->assert($threw, "Ungültiges Ziel '{$bad}' wird abgelehnt");
        }

        foreach (['role:admin', 'role:revisor', 'role:custom_4ap'] as $privTarget) {
            $validated = $svc->validateTargetOrFail($privTarget);
            $this->assertSame(true, $validated['requires_dual_control'], "Privilegierte/4AP-Rolle '{$privTarget}' ist seit F-125 zulässig und als 4AP markiert");

            $threwStrict = false;
            try {
                $svc->validateTargetOrFail($privTarget, allowPrivilegedRoles: false);
            } catch (ValidationException) {
                $threwStrict = true;
            }
            $this->assert($threwStrict, "Explizites allowPrivilegedRoles=false blockiert '{$privTarget}' weiterhin");
        }

        $catalog = $svc->listAvailableTargets();
        $roleTargets = array_column($catalog['roles'], 'target');
        $this->assert(in_array('role:agent', $roleTargets, true), 'role:agent ist im Auswahlkatalog');
        $this->assert(in_array('role:custom_analyst', $roleTargets, true), 'Nicht-privilegierte Custom-Rolle ist im Auswahlkatalog');
        $this->assert(in_array('role:admin', $roleTargets, true), 'role:admin ist seit F-125 im Auswahlkatalog enthalten');
        $this->assert(in_array('role:revisor', $roleTargets, true), 'role:revisor ist seit F-125 im Auswahlkatalog enthalten');
        $this->assert(in_array('role:custom_4ap', $roleTargets, true), '4AP-Custom-Rolle ist seit F-125 im Auswahlkatalog enthalten');

        $scTargets = array_column($catalog['service_centers'], 'target');
        $this->assert(in_array('service_center:it:agent', $scTargets, true), 'IT agent im Katalog');
        $this->assert(in_array('service_center:hr:lead', $scTargets, true), 'HR lead (vertraulich) im Katalog');
        $this->assert(!in_array('service_center:old_sc:agent', $scTargets, true), 'Inaktives Service-Center fehlt im Katalog');

        $groupTargets = array_column($catalog['groups'], 'target');
        $this->assert(in_array('group:1st-level-support', $groupTargets, true), 'Aktive Gruppe im Katalog');
        $this->assert(!in_array('group:archived-group', $groupTargets, true), 'Inaktive Gruppe fehlt im Katalog');
    }

    private function testSystemConnectorLifecycleRbacAndSelfTest(): void
    {
        $env = $this->buildEnv();
        /** @var IrmProvisioningConnectorService $connSvc */
        $connSvc = $env['connectorService'];
        $state = $env['state'];
        $now = $this->clock->now();

        $sysConn = $connSvc->getInternalServiceAnkerConnector();
        $this->assert($sysConn !== null, 'System-Konnektor existiert initial');
        $this->assertSame(IrmConnectorType::INTERNAL_SERVICEANKER, $sysConn->connectorType, 'ConnectorType ist INTERNAL_SERVICEANKER');
        $this->assertSame(true, $sysConn->isSystem, 'isSystem ist true');
        $this->assertSame(false, $sysConn->isActive, 'System-Konnektor startet inaktiv');
        $this->assertSame(null, $sysConn->ciId, 'System-Konnektor startet ohne CI-Bindung');

        $deleteBlocked = false;
        try {
            $connSvc->deleteConnector($sysConn->id, 1);
        } catch (ValidationException) {
            $deleteBlocked = true;
        }
        $this->assert($deleteBlocked, 'System-Konnektor kann nicht gelöscht werden');

        $webhookUpdateBlocked = false;
        try {
            $connSvc->updateConnector(new UpdateIrmProvisioningConnectorDto(
                id: $sysConn->id, name: 'Hack', ciId: 10, targetUrl: 'https://example.org/hook',
                httpMethod: 'POST', authType: IrmConnectorAuthType::NONE,
            ), 1);
        } catch (ValidationException) {
            $webhookUpdateBlocked = true;
        }
        $this->assert($webhookUpdateBlocked, 'Reguläres Webhook-Update blockiert System-Konnektor');

        $nonAdminBlocked = false;
        try {
            $connSvc->updateInternalConnector(new UpdateInternalServiceAnkerConnectorDto(1, 'SA', 10, true), 4, false);
        } catch (AuthorizationException) {
            $nonAdminBlocked = true;
        }
        $this->assert($nonAdminBlocked, 'Nicht-System-Admin darf System-Konnektor nicht aktualisieren');

        $nonAdminToggleBlocked = false;
        try {
            $connSvc->toggleConnector(1, 4, '127.0.0.1', 'Test', false);
        } catch (AuthorizationException) {
            $nonAdminToggleBlocked = true;
        }
        $this->assert($nonAdminToggleBlocked, 'Nicht-System-Admin darf System-Konnektor nicht toggeln');

        $nonAdminTestBlocked = false;
        try {
            $connSvc->testConnector(1, 4, '127.0.0.1', 'Test', false);
        } catch (AuthorizationException) {
            $nonAdminTestBlocked = true;
        }
        $this->assert($nonAdminTestBlocked, 'Nicht-System-Admin darf System-Konnektor nicht testen');

        $activateWithoutCiBlocked = false;
        try {
            $connSvc->updateInternalConnector(new UpdateInternalServiceAnkerConnectorDto(1, 'ServiceAnker (Integriert)', null, true), 1, true);
        } catch (ValidationException) {
            $activateWithoutCiBlocked = true;
        }
        $this->assert($activateWithoutCiBlocked, 'Aktivierung ohne CI-Zuordnung wird blockiert');

        $toggleWithoutCiBlocked = false;
        try {
            $connSvc->toggleConnector(1, 1, '127.0.0.1', 'Test', true);
        } catch (ValidationException) {
            $toggleWithoutCiBlocked = true;
        }
        $this->assert($toggleWithoutCiBlocked, 'Toggle auf Aktiv ohne CI-Zuordnung wird blockiert');

        $testUnbound = $connSvc->testConnector(1, 1, '127.0.0.1', 'Test', true);
        $this->assertSame(false, $testUnbound['success'], 'Selbsttest ohne CI schlägt fehl');
        $this->assertSame('error', $connSvc->getInternalServiceAnkerConnector()?->lastTestStatus, 'last_test_status = error nach fehlgeschlagenem Selbsttest');

        $bound = $connSvc->updateInternalConnector(new UpdateInternalServiceAnkerConnectorDto(1, 'ServiceAnker Self-Provisioning', 10, true), 1, true);
        $this->assertSame(10, $bound->ciId, 'CI-Bindung auf CI 10 gespeichert');
        $this->assertSame(true, $bound->isActive, 'System-Konnektor erfolgreich aktiviert');

        $testBound = $connSvc->testConnector(1, 1, '127.0.0.1', 'Test', true);
        $this->assertSame(true, $testBound['success'], 'Selbsttest mit gebundenem CI erfolgreich');
        $this->assertSame('ok', $connSvc->getInternalServiceAnkerConnector()?->lastTestStatus, 'last_test_status = ok nach erfolgreichem Selbsttest');

        $state->entitlements[998] = new IrmEntitlement(
            id: 998, ciId: 10, name: 'SA Admin (4AP)', identifier: 'role:admin', description: null,
            riskLevel: IrmRiskLevel::CRITICAL, isAutoProvisionable: true,
            provisioningType: IrmProvisioningType::INTERNAL_SERVICEANKER, provisioningTarget: 'role:admin',
            isActive: true, createdAt: $now, updatedAt: $now, ciName: 'ServiceAnker ITSM Portal',
            provisioningConnectorId: 1
        );
        $testWith4Ap = $connSvc->testConnector(1, 1, '127.0.0.1', 'Test', true);
        $this->assertSame(true, $testWith4Ap['success'], 'Selbsttest akzeptiert valide 4AP-Rolle am CI (F-125)');

        $state->entitlements[999] = new IrmEntitlement(
            id: 999, ciId: 10, name: 'Defektes Ziel', identifier: 'SA_BROKEN', description: null,
            riskLevel: IrmRiskLevel::LOW, isAutoProvisionable: true,
            provisioningType: IrmProvisioningType::INTERNAL_SERVICEANKER, provisioningTarget: 'role:does_not_exist',
            isActive: true, createdAt: $now, updatedAt: $now, ciName: 'ServiceAnker ITSM Portal',
            provisioningConnectorId: 1
        );
        $testInvalidEnt = $connSvc->testConnector(1, 1, '127.0.0.1', 'Test', true);
        $this->assertSame(false, $testInvalidEnt['success'], 'Selbsttest erkennt nicht existierendes Rollen-Ziel am CI');
    }

    private function testRoleProvisioningConflictFallbackDeputiesAnd4ApProtection(): void
    {
        $env = $this->buildEnv();
        $state = $env['state'];
        $now = $this->clock->now();
        /** @var IrmProvisioningConnectorService $connSvc */
        $connSvc = $env['connectorService'];
        /** @var IrmProvisioningService $provSvc */
        $provSvc = $env['provisioningService'];
        /** @var UserRepository $userRepo */
        $userRepo = $env['userRepo'];

        $connSvc->updateInternalConnector(new UpdateInternalServiceAnkerConnectorDto(1, 'ServiceAnker (Integriert)', 10, true), 1, true);

        $entAgent = new IrmEntitlement(101, 10, 'SA Bearbeiter', 'SA_ROLE_AGENT', null, IrmRiskLevel::MEDIUM, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'role:agent', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $entLead  = new IrmEntitlement(102, 10, 'SA Teamlead', 'SA_ROLE_TEAMLEAD', null, IrmRiskLevel::HIGH, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'role:teamlead', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $entAdmin = new IrmEntitlement(103, 10, 'SA Admin', 'SA_ROLE_ADMIN', null, IrmRiskLevel::CRITICAL, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'role:admin', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $state->entitlements = [101 => $entAgent, 102 => $entLead, 103 => $entAdmin];

        // 1. GRANT role:agent für max.mustermann (#4)
        $this->enqueue($state, 301, 201, 4, $entAgent, IrmQueueAction::GRANT);
        $res = $provSvc->processBatch(10);
        $this->assertSame(1, $res['granted'], 'GRANT role:agent erfolgreich ausgeführt');
        $this->assertSame('agent', $userRepo->findById(4)?->roleSlug, 'max.mustermann hat jetzt Rolle agent');

        // 2. 1:1-Konfliktschutz: Zweite aktive IRM-Rolle (teamlead) überschreibt agent nicht still
        $this->enqueue($state, 302, 202, 4, $entLead, IrmQueueAction::GRANT, attempts: 2);
        $resConflict = $provSvc->processBatch(10);
        $this->assertSame(1, $resConflict['failed'], '1:1-Rollen-Konflikt schlägt fehl');
        $this->assertSame('agent', $userRepo->findById(4)?->roleSlug, 'Bestehende Rolle agent blieb bei Konflikt erhalten');
        $this->assertSame(IrmQueueStatus::FAILED, $state->queue[302]->status, 'Konflikt-Job nach 3 Versuchen auf failed');

        // 3. 4AP-Brücke & Kontenschutz: Zielrolle admin geht in awaiting_approval (kein direktes users.role_id-Update);
        //    regulärer GRANT auf bestehendes 4AP-Konto (#6) bleibt weiterhin fail-closed blockiert!
        $this->enqueue($state, 303, 203, 5, $entAdmin, IrmQueueAction::GRANT, attempts: 2);
        $this->enqueue($state, 304, 204, 6, $entAgent, IrmQueueAction::GRANT, attempts: 2);
        $res4Ap = $provSvc->processBatch(10);
        $this->assertSame(1, $res4Ap['awaiting_approval'], '4AP-Zielrolle admin wechselt in awaiting_approval statt direkt zuzuweisen');
        $this->assertSame(1, $res4Ap['failed'], 'Regulärer GRANT auf bestehendes 4AP-Konto bleibt fail-closed blockiert');
        $this->assertSame(IrmQueueStatus::AWAITING_APPROVAL, $state->queue[303]->status, 'Queue #303 wartet auf 4AP-Freigabe');
        $this->assertSame('requester', $userRepo->findById(5)?->roleSlug, 'ldap.user blieb vor 4AP-Freigabe requester');
        $this->assertSame('custom_4ap', $userRepo->findById(6)?->roleSlug, 'priv.user (4AP) blieb unverändert');

        // 4. LDAP-Konto (#5) erhält reguläre Rolle inkl. Audit-Hinweis
        $this->enqueue($state, 305, 205, 5, $entAgent, IrmQueueAction::GRANT);
        $resLdap = $provSvc->processBatch(10);
        $this->assertSame(1, $resLdap['granted'], 'LDAP-Konto darf nicht-privilegierte Rolle erhalten');
        $this->assertSame('agent', $userRepo->findById(5)?->roleSlug, 'ldap.user ist nun agent');
        $hasExternalWarn = false;
        foreach ($state->auditLogs as $log) {
            if ($log->action === 'irm_internal_role_granted' && $log->entityId === 5 && isset($log->newValues['external_auth_warning'])) {
                $hasExternalWarn = true;
            }
        }
        $this->assert($hasExternalWarn, 'Audit-Log dokumentiert LDAP/SCIM-Überschreibungshinweis');

        // 5. REVOKE role:agent -> Fallback auf requester + Deaktivierung aktiver Stellvertretungen (SA-M02)
        $this->enqueue($state, 306, 201, 4, $entAgent, IrmQueueAction::REVOKE);
        $resRevoke = $provSvc->processBatch(10);
        $this->assertSame(1, $resRevoke['revoked'], 'REVOKE role:agent erfolgreich');
        $this->assertSame('requester', $userRepo->findById(4)?->roleSlug, 'max.mustermann fällt auf requester zurück');
        $this->assert(in_array(4, $state->deactivatedDeputies, true), 'Stellvertretungen wurden bei Abstufung auf requester deaktiviert (SA-M02)');

        // 6. Demo-Modus schützt Seed-Konto 'requester' (#8) vor Rollenänderung
        putenv('APP_DEMO_MODE=true');
        $_ENV['APP_DEMO_MODE'] = 'true';
        try {
            $this->enqueue($state, 307, 206, 8, $entAgent, IrmQueueAction::GRANT, attempts: 2);
            $resDemo = $provSvc->processBatch(10);
            $this->assertSame(1, $resDemo['failed'], 'Demo-Modus blockiert Rollenänderung für geschütztes Seed-Konto');
            $this->assertSame('requester', $userRepo->findById(8)?->roleSlug, 'Demo-Konto requester blieb unverändert');
        } finally {
            putenv('APP_DEMO_MODE=false');
            $_ENV['APP_DEMO_MODE'] = 'false';
        }
    }

    private function testServiceCenterProvenanceHierarchyAndForeignProtection(): void
    {
        $env = $this->buildEnv();
        $state = $env['state'];
        $now = $this->clock->now();
        /** @var IrmProvisioningConnectorService $connSvc */
        $connSvc = $env['connectorService'];
        /** @var IrmProvisioningService $provSvc */
        $provSvc = $env['provisioningService'];
        /** @var ServiceCenterRepository $scRepo */
        $scRepo = $env['scRepo'];

        $connSvc->updateInternalConnector(new UpdateInternalServiceAnkerConnectorDto(1, 'ServiceAnker (Integriert)', 10, true), 1, true);

        $entHrAgent = new IrmEntitlement(110, 10, 'HR Bearbeiter', 'SA_SC_HR_AGENT', null, IrmRiskLevel::HIGH, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'service_center:hr:agent', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $entHrLead  = new IrmEntitlement(111, 10, 'HR Leitung', 'SA_SC_HR_LEAD', null, IrmRiskLevel::HIGH, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'service_center:hr:lead', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $entItLead  = new IrmEntitlement(113, 10, 'IT Leitung', 'SA_SC_IT_LEAD', null, IrmRiskLevel::HIGH, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'service_center:it:lead', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $state->entitlements = [110 => $entHrAgent, 111 => $entHrLead, 113 => $entItLead];

        // 1. GRANT vertrauliches HR agent -> source = 'irm'
        $this->enqueue($state, 310, 210, 4, $entHrAgent, IrmQueueAction::GRANT);
        $provSvc->processBatch(10);
        $hrRow = $scRepo->findUserCenterAssignment(2, 4);
        $this->assert($hrRow !== null, 'Vertrauliches HR-Service-Center wurde zugewiesen');
        $this->assertSame('agent', $hrRow['member_role'], 'member_role = agent');
        $this->assertSame('irm', $hrRow['source'], 'source = irm');

        // LDAP-Revoke lässt source='irm' unberührt
        $scRepo->revokeManagedMembershipsNotIn(4, 'ldap', []);
        $this->assert($scRepo->findUserCenterAssignment(2, 4) !== null, 'LDAP-Sync löscht keine source=irm-Zuweisung');

        // 2. GRANT HR lead -> Upgrade auf lead (source bleibt irm)
        $this->enqueue($state, 311, 211, 4, $entHrLead, IrmQueueAction::GRANT);
        $provSvc->processBatch(10);
        $hrRow2 = $scRepo->findUserCenterAssignment(2, 4);
        $this->assertSame('lead', $hrRow2['member_role'], 'Upgrade agent -> lead erfolgreich');
        $this->assertSame('irm', $hrRow2['source'], 'source bleibt irm');

        // 3. Erneuter GRANT agent stuft bestehendes lead NIEMALS herab
        $this->enqueue($state, 312, 210, 4, $entHrAgent, IrmQueueAction::GRANT);
        $provSvc->processBatch(10);
        $this->assertSame('lead', $scRepo->findUserCenterAssignment(2, 4)['member_role'], 'GRANT agent stuft lead nicht herab');

        // 4. REVOKE HR lead während aktives HR agent besteht -> Downgrade auf agent
        $this->enqueue($state, 313, 211, 4, $entHrLead, IrmQueueAction::REVOKE);
        $provSvc->processBatch(10);
        $hrRow3 = $scRepo->findUserCenterAssignment(2, 4);
        $this->assert($hrRow3 !== null, 'Zeile bleibt bei aktivem agent-Entitlement erhalten');
        $this->assertSame('agent', $hrRow3['member_role'], 'REVOKE lead stuft sauber auf agent zurück');

        // 5. REVOKE HR agent ohne weitere IRM-Rechte -> löscht source='irm'-Zeile
        $this->enqueue($state, 314, 210, 4, $entHrAgent, IrmQueueAction::REVOKE);
        $provSvc->processBatch(10);
        $this->assertSame(null, $scRepo->findUserCenterAssignment(2, 4), 'source=irm-Zeile wurde bei letztem REVOKE entfernt');

        // 6. Fremde manuelle Zuweisung in IT (source='manual', agent): Upgrade auf lead & Revoke behält manual agent
        $scRepo->assignUserToCenter(1, 5, ServiceCenterMemberRole::AGENT, false, 'manual');
        $this->enqueue($state, 315, 215, 5, $entItLead, IrmQueueAction::GRANT);
        $provSvc->processBatch(10);
        $itManual = $scRepo->findUserCenterAssignment(1, 5);
        $this->assertSame('lead', $itManual['member_role'], 'Bestehende manual-Zuweisung wurde auf lead angehoben');
        $this->assertSame('manual', $itManual['source'], 'Fremde Herkunft manual blieb erhalten');

        $this->enqueue($state, 316, 215, 5, $entItLead, IrmQueueAction::REVOKE);
        $provSvc->processBatch(10);
        $itManualAfter = $scRepo->findUserCenterAssignment(1, 5);
        $this->assert($itManualAfter !== null, 'Fremde manual-Zuweisung wird beim IRM-REVOKE nicht gelöscht');
        $this->assertSame('agent', $itManualAfter['member_role'], 'Fremde manual-Zuweisung wurde sauber auf agent zurückgestuft');
        $this->assertSame('manual', $itManualAfter['source'], 'Herkunft bleibt manual');
    }

    private function testCustomGroupProvisioningAndInactiveUserLeaver(): void
    {
        $env = $this->buildEnv();
        $state = $env['state'];
        $now = $this->clock->now();
        /** @var IrmProvisioningConnectorService $connSvc */
        $connSvc = $env['connectorService'];
        /** @var IrmProvisioningService $provSvc */
        $provSvc = $env['provisioningService'];
        /** @var CustomGroupRepository $groupRepo */
        $groupRepo = $env['groupRepo'];

        $connSvc->updateInternalConnector(new UpdateInternalServiceAnkerConnectorDto(1, 'ServiceAnker (Integriert)', 10, true), 1, true);
        $entGrp = new IrmEntitlement(120, 10, '1st-Level Gruppe', 'SA_GRP_L1', null, IrmRiskLevel::LOW, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'group:1st-level-support', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1);
        $state->entitlements = [120 => $entGrp];

        $this->enqueue($state, 320, 220, 4, $entGrp, IrmQueueAction::GRANT);
        $provSvc->processBatch(10);
        $this->assert($groupRepo->isMember(1, 4), 'Benutzer 4 wurde der Gruppe hinzugefügt');

        $this->enqueue($state, 321, 220, 4, $entGrp, IrmQueueAction::REVOKE);
        $provSvc->processBatch(10);
        $this->assert(!$groupRepo->isMember(1, 4), 'Benutzer 4 wurde aus der Gruppe entfernt');

        // Inaktiver Benutzer (#7): GRANT fail-closed, REVOKE Leaver-kompatibel
        $groupRepo->addMember(1, 7);
        $this->enqueue($state, 322, 221, 7, $entGrp, IrmQueueAction::GRANT, attempts: 2);
        $resInactiveGrant = $provSvc->processBatch(10);
        $this->assertSame(1, $resInactiveGrant['failed'], 'GRANT für inaktiven Benutzer schlägt fail-closed fehl');

        $this->enqueue($state, 323, 221, 7, $entGrp, IrmQueueAction::REVOKE);
        $resInactiveRevoke = $provSvc->processBatch(10);
        $this->assertSame(1, $resInactiveRevoke['revoked'], 'REVOKE für inaktiven Benutzer (Leaver) funktioniert sauber');
        $this->assert(!$groupRepo->isMember(1, 7), 'Inaktiver Benutzer wurde beim Leaver-REVOKE aus Gruppe entfernt');
    }

    private function testLiveSnapshotRbacScopesAndMatching(): void
    {
        $env = $this->buildEnv();
        $state = $env['state'];
        $now = $this->clock->now();
        /** @var IrmProvisioningConnectorService $connSvc */
        $connSvc = $env['connectorService'];
        /** @var IrmServiceAnkerConnectorService $internalSvc */
        $internalSvc = $env['internalService'];
        /** @var IrmTargetSystemRepository $targetRepo */
        $targetRepo = $env['targetRepo'];

        $nonAdminBlocked = false;
        try {
            $internalSvc->captureLiveSnapshot(new CreateServiceAnkerLiveSnapshotDto(name: 'Test'), 4, false);
        } catch (AuthorizationException) {
            $nonAdminBlocked = true;
        }
        $this->assert($nonAdminBlocked, 'Live-Snapshot ist strikt auf Systemadministratoren begrenzt');

        $unboundBlocked = false;
        try {
            $internalSvc->captureLiveSnapshot(new CreateServiceAnkerLiveSnapshotDto(name: 'Test'), 1, true);
        } catch (ValidationException) {
            $unboundBlocked = true;
        }
        $this->assert($unboundBlocked, 'Live-Snapshot erfordert gebundenes CI am System-Konnektor');

        $connSvc->updateInternalConnector(new UpdateInternalServiceAnkerConnectorDto(1, 'ServiceAnker (Integriert)', 10, false), 1, true);
        $emptyScopeBlocked = false;
        try {
            $internalSvc->captureLiveSnapshot(new CreateServiceAnkerLiveSnapshotDto(
                name: 'Leer', includeRoles: false, includeServiceCenters: false, includeCustomGroups: false
            ), 1, true);
        } catch (ValidationException) {
            $emptyScopeBlocked = true;
        }
        $this->assert($emptyScopeBlocked, 'Live-Snapshot ohne ausgewählte Berechtigungsart wird abgelehnt');

        $state->entitlements = [
            130 => new IrmEntitlement(130, 10, 'ServiceAnker System-Admin', 'role:admin', null, IrmRiskLevel::CRITICAL, false, IrmProvisioningType::MANUAL_TICKET, null, true, $now, $now, ciName: 'ServiceAnker ITSM Portal'),
            131 => new IrmEntitlement(131, 10, 'HR Teamleitung', 'SA_HR_LEAD', null, IrmRiskLevel::HIGH, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'service_center:hr:lead', true, $now, $now, ciName: 'ServiceAnker ITSM Portal', provisioningConnectorId: 1),
        ];
        $env['scRepo']->assignUserToCenter(2, 4, ServiceCenterMemberRole::LEAD, false, 'manual');
        $env['groupRepo']->addMember(2, 4);

        $snap = $internalSvc->captureLiveSnapshot(
            new CreateServiceAnkerLiveSnapshotDto(
                name: 'ServiceAnker Q4 Live', snapshotDate: '2026-12-29',
                includeRoles: true, includeServiceCenters: true, includeCustomGroups: true, includeInactiveUsers: false
            ),
            actorUserId: 1,
            actorIsSystemAdmin: true,
        );
        $this->assertSame(10, $snap->ciId, 'Live-Snapshot ist am ServiceAnker-CI 10 verknüpft');
        $this->assertSame(IrmServiceAnkerConnectorService::LIVE_SNAPSHOT_FILENAME, $snap->filename, 'Live-Snapshot trägt interne Kennung');

        $byPair = [];
        foreach ($targetRepo->findSnapshotItems($snap->id) as $it) {
            $byPair[$it['matched_user_id'] . '|' . $it['raw_entitlement_identifier']] = $it;
        }
        $this->assert(isset($byPair['1|role:admin']), 'Privilegierte Admin-Rolle wird für Wildwuchs-Erkennung erfasst');
        $this->assertSame(130, (int) $byPair['1|role:admin']['matched_entitlement_id'], 'Manuelles 4AP-Entitlement matcht über identifier');
        $this->assert(isset($byPair['4|service_center:hr:lead']), 'Vertrauliche manuelle HR-Zuweisung wird erfasst');
        $this->assertSame(131, (int) $byPair['4|service_center:hr:lead']['matched_entitlement_id'], 'Service-Center-Entitlement matcht über provisioning_target');
        $this->assert(isset($byPair['4|group:cab-board']), 'Custom-Group-Mitgliedschaft wird erfasst');
        $this->assert(!isset($byPair['7|role:agent']), 'Inaktiver Benutzer #7 ist standardmäßig ausgeschlossen');

        $env['scRepo']->assignUserToCenter(1, 7, ServiceCenterMemberRole::AGENT, false, 'manual');
        $snapScOnly = $internalSvc->captureLiveSnapshot(
            new CreateServiceAnkerLiveSnapshotDto(
                name: 'Nur Service-Center inkl. Inaktive', snapshotDate: '2026-12-29',
                includeRoles: false, includeServiceCenters: true, includeCustomGroups: false, includeInactiveUsers: true
            ),
            actorUserId: 1,
            actorIsSystemAdmin: true,
        );
        $this->assertSame(2, count($targetRepo->findSnapshotItems($snapScOnly->id)), 'Nur Service-Center-Einträge (inkl. inaktivem Benutzer #7) erfasst');
    }

    private function testEntitlementRbacAndCsvImportGuards(): void
    {
        $env = $this->buildEnv();
        /** @var IrmService $irmSvc */
        $irmSvc = $env['irmService'];
        /** @var IrmProvisioningConnectorService $connSvc */
        $connSvc = $env['connectorService'];

        $connSvc->updateInternalConnector(new UpdateInternalServiceAnkerConnectorDto(1, 'ServiceAnker (Integriert)', 10, true), 1, true);

        $createBlocked = false;
        try {
            $irmSvc->createEntitlement(new CreateIrmEntitlementDto(
                ciId: 10, name: 'Bearbeiter', identifier: 'SA_AGENT', riskLevel: IrmRiskLevel::MEDIUM,
                isAutoProvisionable: true, provisioningType: IrmProvisioningType::INTERNAL_SERVICEANKER, provisioningTarget: 'role:agent',
            ), actorUserId: 4, actorIsSystemAdmin: false);
        } catch (AuthorizationException) {
            $createBlocked = true;
        }
        $this->assert($createBlocked, 'Nicht-System-Admin darf kein internal_serviceanker-Entitlement anlegen');

        $wrongCiBlocked = false;
        try {
            $irmSvc->createEntitlement(new CreateIrmEntitlementDto(
                ciId: 20, name: 'Falsches CI', identifier: 'SAP_SA_AGENT', riskLevel: IrmRiskLevel::LOW,
                isAutoProvisionable: true, provisioningType: IrmProvisioningType::INTERNAL_SERVICEANKER, provisioningTarget: 'role:agent',
            ), actorUserId: 1, actorIsSystemAdmin: true);
        } catch (ValidationException) {
            $wrongCiBlocked = true;
        }
        $this->assert($wrongCiBlocked, 'internal_serviceanker-Entitlement auf fremdem CI wird abgelehnt');

        $created = $irmSvc->createEntitlement(new CreateIrmEntitlementDto(
            ciId: 10, name: 'ServiceAnker Bearbeiter', identifier: 'SA_AGENT', riskLevel: IrmRiskLevel::MEDIUM,
            isAutoProvisionable: false, provisioningType: IrmProvisioningType::INTERNAL_SERVICEANKER, provisioningTarget: 'ROLE:Agent',
        ), actorUserId: 1, actorIsSystemAdmin: true);
        $this->assertSame('role:agent', $created->provisioningTarget, 'Ziel wurde kanonisch normalisiert');
        $this->assertSame(1, $created->provisioningConnectorId, 'System-Konnektor wurde automatisch verknüpft');
        $this->assertSame(true, $created->isAutoProvisionable, 'isAutoProvisionable automatisch true');

        $updateBlocked = false;
        try {
            $irmSvc->updateEntitlement(new UpdateIrmEntitlementDto(
                id: $created->id, name: 'Manipuliert', identifier: 'SA_AGENT', riskLevel: IrmRiskLevel::LOW,
                isAutoProvisionable: false, provisioningType: IrmProvisioningType::MANUAL_TICKET, provisioningTarget: null,
            ), actorUserId: 4, actorIsSystemAdmin: false);
        } catch (AuthorizationException) {
            $updateBlocked = true;
        }
        $this->assert($updateBlocked, 'Nicht-System-Admin darf bestehendes internal_serviceanker-Entitlement nicht ändern');

        // CSV-Import-Handler Guard: Nicht-System-Admin wird blockiert
        $csvPdo = new class extends PDO {
            public function __construct() {}
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                return new class($query) extends PDOStatement {
                    /** @var list<array<string, mixed>> */
                    private array $rows = [];
                    private int $idx = 0;
                    public function __construct(private string $sql) {}
                    public function execute(?array $params = null): bool
                    {
                        $this->idx = 0;
                        if (str_contains($this->sql, 'FROM `configuration_items`')) {
                            $this->rows = [['id' => 10]];
                        } else {
                            $this->rows = [];
                        }
                        return true;
                    }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        return $this->rows[$this->idx++] ?? false;
                    }
                    public function fetchColumn(int $column = 0): mixed
                    {
                        $r = $this->rows[$this->idx++] ?? false;
                        return is_array($r) ? array_values($r)[$column] : false;
                    }
                };
            }
        };
        $handler = new IrmImportExportHandler($csvPdo, new AuditLogRepository($csvPdo), $this->clock);
        $handler->setCanManageTechnicalProvisioning(true);
        $handler->setCanManageInternalServiceAnker(false);

        $resNonAdminCsv = $handler->validateRow('irm_entitlement', [
            'ci_name'             => 'CI-SW-002',
            'identifier'          => 'SA_CSV_1',
            'name'                => 'CSV Agent',
            'risk_level'          => 'low',
            'provisioning_type'   => 'internal_serviceanker',
            'provisioning_target' => 'role:agent',
        ], 'identifier', ImportMode::UPSERT);
        $this->assert(!$resNonAdminCsv->isValid, 'CSV-Import blockiert internal_serviceanker für Nicht-System-Admin');
    }

    private function testStaticMigrationsRoutesViewsAndJsIntegrity(): void
    {
        $migrationFiles = [
            $this->rootDir . '/database/migrations/104_add_irm_internal_serviceanker_connector.sql',
            $this->rootDir . '/database/migrations/mysql/104_add_irm_internal_serviceanker_connector.sql',
            $this->rootDir . '/database/migrations/pgsql/104_add_irm_internal_serviceanker_connector.sql',
            $this->rootDir . '/database/migrations/sqlsrv/104_add_irm_internal_serviceanker_connector.sql',
        ];
        foreach ($migrationFiles as $mf) {
            $this->assert(is_file($mf), 'Migration 104 vorhanden: ' . basename(dirname($mf)) . '/' . basename($mf));
            $sql = (string) file_get_contents($mf);
            $this->assert(str_contains($sql, 'connector_type'), 'Migration 104 enthält connector_type');
            $this->assert(str_contains($sql, 'is_system'), 'Migration 104 enthält is_system');
            $this->assert(str_contains($sql, 'internal_serviceanker'), 'Migration 104 legt System-Konnektor internal_serviceanker an');
        }

        $routes = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $this->assert(str_contains($routes, '/irm/actual-entitlements/live-serviceanker'), 'Route für ServiceAnker-Live-Snapshot registriert');

        $connCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/Irm/ProvisioningConnectorController.php');
        $this->assert(str_contains($connCtrl, "role_slug', 'requester') === 'admin'"), 'ProvisioningConnectorController prüft strikt role_slug === admin');

        $targetCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/Irm/TargetSystemImportController.php');
        $this->assert(str_contains($targetCtrl, 'storeServiceAnkerLiveSnapshot'), 'TargetSystemImportController stellt Live-Snapshot-Endpunkt bereit');

        $connView = (string) file_get_contents($this->rootDir . '/views/irm/provisioning_connectors.php');
        $this->assert(str_contains($connView, 'modal-irm-internal-connector'), 'View enthält System-Konnektor-Modal');
        $this->assert(str_contains($connView, 'data-irm-internal-connector-edit'), 'View enthält Edit-Trigger für System-Konnektor');

        $entView = (string) file_get_contents($this->rootDir . '/views/irm/entitlements_index.php');
        $this->assert(str_contains($entView, 'internal_serviceanker_target'), 'Entitlement-View enthält strukturiertes Ziel-Dropdown');

        $actualView = (string) file_get_contents($this->rootDir . '/views/irm/actual_entitlements_index.php');
        $this->assert(str_contains($actualView, '/irm/actual-entitlements/live-serviceanker'), 'Ist-Stand-View enthält Live-Snapshot-Formular');

        $irmJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/irm.js');
        $this->assert(str_contains($irmJs, 'data-irm-internal-connector-edit'), 'irm.js verdrahtet System-Konnektor-Modal');
        $this->assert(str_contains($irmJs, 'internal_serviceanker'), 'irm.js schaltet ServiceAnker-Ziel-Dropdown um');
    }
}
