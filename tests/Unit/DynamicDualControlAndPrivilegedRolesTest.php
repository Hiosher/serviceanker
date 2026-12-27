<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\DecidePermissionGrantDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RequestDualControlRemovalDto;
use App\DTOs\RequestRoleAssignmentGrantDto;
use App\DTOs\UpdateDualControlPermissionsDto;
use App\DTOs\UpdateRolePermissionsDto;
use App\DTOs\UpdateUserDto;
use App\Enums\PermissionGrantStatus;
use App\Enums\PermissionGrantType;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Models\Permission;
use App\Models\PermissionGrantRequest;
use App\Models\Role;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\RoleService;
use App\Services\UserService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists(DynamicDualControlMockPdo::class)) {
    class DynamicDualControlMockPdo extends PDO
    {
        public function __construct() {}
        public function beginTransaction(): bool { return true; }
        public function commit(): bool { return true; }
        public function rollBack(): bool { return true; }
        public function inTransaction(): bool { return false; }
        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            return new class extends \PDOStatement {
                public function __construct() {}
                public function execute(?array $params = null): bool { return true; }
                public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
                public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
                public function rowCount(): int { return 0; }
            };
        }
    }
}

/**
 * Test-Suite für F-042: Dynamische 4-Augen-Prinzip-Verwaltung & Privilegierte Rollen
 */
final class DynamicDualControlAndPrivilegedRolesTest
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private DynamicDualControlMockPdo $pdo;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-11-05 10:00:00');
            }
        };
        $this->pdo = new DynamicDualControlMockPdo();
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-042: Dynamische 4-Augen-Prinzip-Verwaltung & Privilegierte Rollen..." . PHP_EOL;

        $this->testDynamicDualControlPermissionsUpdate();
        $this->testRemovingDualControlRequiresFourEyes();
        $this->testSelfApprovalPreventionOnDualControlRemoval();
        $this->testSecondAdminApprovesDualControlRemoval();
        $this->testSecondAdminRejectsDualControlRemoval();
        $this->testRoleIsPrivilegedEvaluation();
        $this->testPrivilegedRolePermissionUpdateDualControl();
        $this->testPrivilegedRoleAssignmentRequiresDualControl();
        $this->testSelfApprovalPreventionOnRoleAssignment();
        $this->testSecondAdminApprovalAppliesRoleAssignment();

        echo "✅ [OK] DynamicDualControlAndPrivilegedRolesTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    public function testDynamicDualControlPermissionsUpdate(): void
    {
        $dualControlSlugs = ['audit.view_ip'];

        $permRepo = new class($this->pdo, $dualControlSlugs) extends PermissionRepository {
            public function __construct(PDO $pdo, public array &$slugs) {
                parent::__construct($pdo);
            }
            public function findAll(): array {
                return [
                    new Permission(1, 'audit.view_ip', 'audit', 'IPs sehen', new DateTimeImmutable(), true),
                    new Permission(2, 'system.settings', 'admin', 'Einstellungen', new DateTimeImmutable(), false),
                    new Permission(3, 'role.manage', 'admin', 'Rollen verwalten', new DateTimeImmutable(), false),
                ];
            }
            public function findDualControlSlugs(): array {
                return $this->slugs;
            }
            public function updateDualControlSettings(array $activeSlugs): void {
                $this->slugs = $activeSlugs;
            }
        };

        $auditRecords = [];
        $auditLogger = $this->createAuditLogger($auditRecords);
        $roleRepo = new class($this->pdo) extends RoleRepository {
            public function findById(int $id): ?Role {
                return new Role($id, 'auditor', 'Auditor', null, false, UserRole::REVISOR, new DateTimeImmutable());
            }
        };

        $roleService = new RoleService(
            pdo: $this->pdo,
            roleRepository: $roleRepo,
            permissionRepository: $permRepo,
            auditLogger: $auditLogger,
            clock: $this->clock,
        );

        $dto = new UpdateDualControlPermissionsDto(
            actorUserId: 1,
            dualControlSlugs: ['audit.view_ip', 'role.manage'],
            ipAddress: '127.0.0.1',
            userAgent: 'CLI-Test',
        );

        $roleService->updateDualControlPermissions($dto);

        $this->assertSame(
            ['audit.view_ip', 'role.manage'],
            $roleService->getDualControlPermissionSlugs(),
            'Dual Control Slugs müssen dynamisch aktualisiert werden'
        );

        $this->assertSame(1, count($auditRecords), 'Audit-Log für 4AP-Konfigurationsänderung muss erfasst werden');
        $this->assertSame('dual_control_permissions_updated', $auditRecords[0]->action, 'Aktionsname im Audit-Log muss stimmen');
    }

    public function testRemovingDualControlRequiresFourEyes(): void
    {
        $dualControlSlugs = ['audit.view_ip', 'role.manage', 'system.settings'];

        $permRepo = new class($this->pdo, $dualControlSlugs) extends PermissionRepository {
            public function __construct(PDO $pdo, public array &$slugs) {
                parent::__construct($pdo);
            }
            public function findAll(): array {
                return [
                    new Permission(1, 'audit.view_ip', 'audit', 'IPs sehen', new DateTimeImmutable(), true),
                    new Permission(2, 'system.settings', 'admin', 'Einstellungen', new DateTimeImmutable(), true),
                    new Permission(3, 'role.manage', 'admin', 'Rollen verwalten', new DateTimeImmutable(), true),
                    new Permission(4, 'user.manage', 'admin', 'Benutzer verwalten', new DateTimeImmutable(), false),
                ];
            }
            public function findDualControlSlugs(): array {
                return $this->slugs;
            }
            public function updateDualControlSettings(array $activeSlugs): void {
                $this->slugs = $activeSlugs;
            }
        };

        $insertedRemovals = [];
        $grantRepo = new class($this->pdo, $insertedRemovals) extends PermissionGrantRequestRepository {
            public function __construct(PDO $pdo, public array &$removals) {
                parent::__construct($pdo);
            }
            public function findPendingDualControlRemovalByPermission(string $permissionSlug): ?PermissionGrantRequest {
                return null;
            }
            public function insertDualControlRemoval(RequestDualControlRemovalDto $dto, DateTimeImmutable $nowUtc): int {
                $this->removals[] = $dto;
                return count($this->removals);
            }
        };

        $auditRecords = [];
        $auditLogger = $this->createAuditLogger($auditRecords);
        $roleRepo = new class($this->pdo) extends RoleRepository {
            public function findById(int $id): ?Role {
                return new Role($id, 'auditor', 'Auditor', null, false, UserRole::REVISOR, new DateTimeImmutable());
            }
        };

        $roleService = new RoleService(
            pdo: $this->pdo,
            roleRepository: $roleRepo,
            permissionRepository: $permRepo,
            auditLogger: $auditLogger,
            clock: $this->clock,
            permissionGrantRepository: $grantRepo,
        );

        // Admin #1 entfernt role.manage und fügt gleichzeitig user.manage hinzu
        $result = $roleService->updateDualControlPermissions(new UpdateDualControlPermissionsDto(
            actorUserId: 1,
            dualControlSlugs: ['audit.view_ip', 'system.settings', 'user.manage'],
            ipAddress: '127.0.0.1',
            userAgent: 'CLI-Test',
        ));

        $this->assertTrue($result['dual_control_removal_requested'], 'Entfernen von 4AP muss Zweitprüfung anfordern');
        $this->assertSame(['role.manage'], $result['requested_removals'], 'role.manage muss als ausstehende Aufhebung gemeldet werden');
        $this->assertSame(['user.manage'], $result['added_permissions'], 'user.manage muss sofort neu aktiviert werden');
        $this->assertTrue(in_array('role.manage', $dualControlSlugs, true), 'role.manage muss bis zur Zweitfreigabe 4AP-geschützt bleiben');
        $this->assertTrue(in_array('user.manage', $dualControlSlugs, true), 'user.manage muss sofort 4AP-geschützt sein');
        $this->assertSame(1, count($insertedRemovals), 'Es muss genau ein Aufhebungsantrag angelegt werden');
        $this->assertSame('role.manage', $insertedRemovals[0]->permissionSlug, 'Aufhebungsantrag muss role.manage betreffen');
        $this->assertSame(2, count($auditRecords), 'Audit-Logs für Antrag und Konfigurationsänderung müssen erfasst sein');
        $this->assertSame('dual_control_removal_requested', $auditRecords[0]->action, 'Erster Audit-Eintrag muss dual_control_removal_requested sein');
    }

    public function testSelfApprovalPreventionOnDualControlRemoval(): void
    {
        $pendingGrant = new PermissionGrantRequest(
            id: 201,
            permissionSlug: 'role.manage',
            roleId: null,
            requestedByUserId: 1,
            status: PermissionGrantStatus::PENDING,
            reason: 'Aufhebung beantragt',
            reviewedByUserId: null,
            reviewedAt: null,
            reviewComment: null,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
            grantType: PermissionGrantType::DUAL_CONTROL_REMOVAL,
        );

        $grantRepo = new class($this->pdo, $pendingGrant) extends PermissionGrantRequestRepository {
            public function __construct(PDO $pdo, private PermissionGrantRequest $grant) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?PermissionGrantRequest {
                return $id === 201 ? $this->grant : null;
            }
        };

        $auditRecords = [];
        $roleService = new RoleService(
            pdo: $this->pdo,
            roleRepository: new class($this->pdo) extends RoleRepository {},
            permissionRepository: new class($this->pdo) extends PermissionRepository {},
            auditLogger: $this->createAuditLogger($auditRecords),
            clock: $this->clock,
            permissionGrantRepository: $grantRepo,
        );

        $threw = false;
        try {
            $roleService->decidePermissionGrant(new DecidePermissionGrantDto(
                requestId: 201,
                reviewerUserId: 1,
                decision: PermissionGrantStatus::APPROVED,
                comment: 'Selbstfreigabeversuch',
            ));
        } catch (ValidationException $e) {
            $threw = str_contains($e->getMessage(), 'Vier-Augen-Prinzip verletzt');
        }

        $this->assertTrue($threw, 'Selbstfreigabe einer 4AP-Aufhebung muss strikt verhindert werden');
    }

    public function testSecondAdminApprovesDualControlRemoval(): void
    {
        $disabledSlugs = [];
        $permRepo = new class($this->pdo, $disabledSlugs) extends PermissionRepository {
            public function __construct(PDO $pdo, public array &$disabled) {
                parent::__construct($pdo);
            }
            public function setDualControlForSlug(string $slug, bool $requiresDualControl): void {
                if (!$requiresDualControl) {
                    $this->disabled[] = $slug;
                }
            }
        };

        $grant = new PermissionGrantRequest(
            id: 202,
            permissionSlug: 'role.manage',
            roleId: null,
            requestedByUserId: 1,
            status: PermissionGrantStatus::PENDING,
            reason: 'Aufhebung beantragt',
            reviewedByUserId: null,
            reviewedAt: null,
            reviewComment: null,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
            grantType: PermissionGrantType::DUAL_CONTROL_REMOVAL,
        );

        $grantRepo = new class($this->pdo, $grant) extends PermissionGrantRequestRepository {
            public function __construct(PDO $pdo, public PermissionGrantRequest $current) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?PermissionGrantRequest {
                return $id === 202 ? $this->current : null;
            }
            public function updateDecision(int $id, PermissionGrantStatus $status, int $reviewerUserId, ?string $comment, DateTimeImmutable $nowUtc): void {
                $this->current = new PermissionGrantRequest(
                    id: 202, permissionSlug: 'role.manage', roleId: null, requestedByUserId: 1,
                    status: $status, reason: 'Aufhebung beantragt', reviewedByUserId: $reviewerUserId,
                    reviewedAt: $nowUtc, reviewComment: $comment, createdAt: new DateTimeImmutable(),
                    updatedAt: $nowUtc, grantType: PermissionGrantType::DUAL_CONTROL_REMOVAL
                );
            }
        };

        $auditRecords = [];
        $roleService = new RoleService(
            pdo: $this->pdo,
            roleRepository: new class($this->pdo) extends RoleRepository {},
            permissionRepository: $permRepo,
            auditLogger: $this->createAuditLogger($auditRecords),
            clock: $this->clock,
            permissionGrantRepository: $grantRepo,
            userRepository: $this->createAdminReviewerRepo(2),
        );

        $result = $roleService->decidePermissionGrant(new DecidePermissionGrantDto(
            requestId: 202,
            reviewerUserId: 2,
            decision: PermissionGrantStatus::APPROVED,
            comment: 'Geprüft und freigegeben',
        ));

        $this->assertSame(PermissionGrantStatus::APPROVED, $result->status, 'Aufhebungsantrag muss auf approved stehen');
        $this->assertSame(['role.manage'], $disabledSlugs, 'role.manage muss nach Zweitfreigabe aus 4AP entfernt werden');
        $this->assertSame(1, count($auditRecords), 'Audit-Log für dual_control_removal_approved muss geschrieben sein');
        $this->assertSame('dual_control_removal_approved', $auditRecords[0]->action, 'Aktionsname muss dual_control_removal_approved sein');
    }

    public function testSecondAdminRejectsDualControlRemoval(): void
    {
        $disabledSlugs = [];
        $permRepo = new class($this->pdo, $disabledSlugs) extends PermissionRepository {
            public function __construct(PDO $pdo, public array &$disabled) {
                parent::__construct($pdo);
            }
            public function setDualControlForSlug(string $slug, bool $requiresDualControl): void {
                $this->disabled[] = $slug;
            }
        };

        $grant = new PermissionGrantRequest(
            id: 203,
            permissionSlug: 'system.settings',
            roleId: null,
            requestedByUserId: 1,
            status: PermissionGrantStatus::PENDING,
            reason: 'Aufhebung beantragt',
            reviewedByUserId: null,
            reviewedAt: null,
            reviewComment: null,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
            grantType: PermissionGrantType::DUAL_CONTROL_REMOVAL,
        );

        $grantRepo = new class($this->pdo, $grant) extends PermissionGrantRequestRepository {
            public function __construct(PDO $pdo, public PermissionGrantRequest $current) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?PermissionGrantRequest {
                return $id === 203 ? $this->current : null;
            }
            public function updateDecision(int $id, PermissionGrantStatus $status, int $reviewerUserId, ?string $comment, DateTimeImmutable $nowUtc): void {
                $this->current = new PermissionGrantRequest(
                    id: 203, permissionSlug: 'system.settings', roleId: null, requestedByUserId: 1,
                    status: $status, reason: 'Aufhebung beantragt', reviewedByUserId: $reviewerUserId,
                    reviewedAt: $nowUtc, reviewComment: $comment, createdAt: new DateTimeImmutable(),
                    updatedAt: $nowUtc, grantType: PermissionGrantType::DUAL_CONTROL_REMOVAL
                );
            }
        };

        $auditRecords = [];
        $roleService = new RoleService(
            pdo: $this->pdo,
            roleRepository: new class($this->pdo) extends RoleRepository {},
            permissionRepository: $permRepo,
            auditLogger: $this->createAuditLogger($auditRecords),
            clock: $this->clock,
            permissionGrantRepository: $grantRepo,
            userRepository: $this->createAdminReviewerRepo(2),
        );

        $result = $roleService->decidePermissionGrant(new DecidePermissionGrantDto(
            requestId: 203,
            reviewerUserId: 2,
            decision: PermissionGrantStatus::REJECTED,
            comment: 'Zu kritisch für 2AP',
        ));

        $this->assertSame(PermissionGrantStatus::REJECTED, $result->status, 'Aufhebungsantrag muss auf rejected stehen');
        $this->assertSame([], $disabledSlugs, 'Bei Ablehnung darf 4AP nicht deaktiviert werden');
        $this->assertSame(1, count($auditRecords), 'Audit-Log für dual_control_removal_rejected muss geschrieben sein');
        $this->assertSame('dual_control_removal_rejected', $auditRecords[0]->action, 'Aktionsname muss dual_control_removal_rejected sein');
    }

    public function testRoleIsPrivilegedEvaluation(): void
    {
        $dualControlSlugs = ['audit.view_ip', 'system.settings'];

        $normalRole = new Role(
            id: 1,
            slug: 'agent',
            name: 'Agent',
            description: null,
            isSystem: true,
            baseRole: UserRole::AGENT,
            createdAt: new DateTimeImmutable(),
            permissionSlugs: ['ticket.create', 'ticket.view'],
        );

        $privilegedRole = new Role(
            id: 2,
            slug: 'security_auditor',
            name: 'Sicherheitsprüfer',
            description: null,
            isSystem: false,
            baseRole: UserRole::REVISOR,
            createdAt: new DateTimeImmutable(),
            permissionSlugs: ['ticket.view', 'audit.view_ip'],
        );

        $this->assertFalse($normalRole->isPrivileged($dualControlSlugs), 'Normale Rolle ohne 4AP-Rechte ist nicht privilegiert');
        $this->assertTrue($privilegedRole->isPrivileged($dualControlSlugs), 'Rolle mit audit.view_ip muss als privilegiert erkannt werden');
    }

    public function testPrivilegedRolePermissionUpdateDualControl(): void
    {
        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findDualControlSlugs(): array {
                return ['audit.view_ip'];
            }
            public function findIdsBySlugs(array $slugs): array {
                $map = ['ticket.view' => 1, 'audit.view_ip' => 2];
                return array_values(array_intersect_key($map, array_flip($slugs)));
            }
        };

        $roleRepo = new class($this->pdo) extends RoleRepository {
            public function findById(int $id): ?Role {
                return new Role(
                    id: 10,
                    slug: 'custom_role',
                    name: 'Custom',
                    description: null,
                    isSystem: false,
                    baseRole: UserRole::AGENT,
                    createdAt: new DateTimeImmutable(),
                    permissionSlugs: ['ticket.view'],
                );
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return ['ticket.view'];
            }
            public function syncPermissions(int $roleId, array $permissionIds): void {}
        };

        $insertedGrants = [];
        $grantRepo = new class($this->pdo, $insertedGrants) extends PermissionGrantRequestRepository {
            public function __construct(PDO $pdo, public array &$grants) {
                parent::__construct($pdo);
            }
            public function findPendingByRoleAndPermission(int $roleId, string $perm): ?PermissionGrantRequest {
                return null;
            }
            public function insert(\App\DTOs\RequestPermissionGrantDto $dto, DateTimeImmutable $now): int {
                $this->grants[] = $dto;
                return count($this->grants);
            }
            public function revokeForRoleAndPermission(int $roleId, string $perm, DateTimeImmutable $now): void {}
        };

        $auditRecords = [];
        $auditLogger = $this->createAuditLogger($auditRecords);

        $roleService = new RoleService(
            pdo: $this->pdo,
            roleRepository: $roleRepo,
            permissionRepository: $permRepo,
            auditLogger: $auditLogger,
            clock: $this->clock,
            permissionGrantRepository: $grantRepo,
        );

        $result = $roleService->updatePermissions(new UpdateRolePermissionsDto(
            roleId: 10,
            permissionSlugs: ['ticket.view', 'audit.view_ip'],
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN,
        ));

        $this->assertTrue($result['dual_control_requested'], '4-Augen-Freigabe muss angefordert werden');
        $this->assertSame(['audit.view_ip'], $result['requested_permissions'], 'audit.view_ip muss angefordert sein');
        $this->assertSame(1, count($insertedGrants), 'Freigabeantrag muss in Repository hinterlegt werden');
    }

    public function testPrivilegedRoleAssignmentRequiresDualControl(): void
    {
        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findDualControlSlugs(): array {
                return ['audit.view_ip'];
            }
        };

        $roleRepo = new class($this->pdo) extends RoleRepository {
            public function findById(int $id): ?Role {
                return new Role(
                    id: $id,
                    slug: $id === 5 ? 'auditor_role' : 'agent',
                    name: $id === 5 ? 'Auditor' : 'Agent',
                    description: null,
                    isSystem: false,
                    baseRole: UserRole::AGENT,
                    createdAt: new DateTimeImmutable(),
                    permissionSlugs: $id === 5 ? ['audit.view_ip'] : ['ticket.view'],
                );
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return $roleId === 5 ? ['audit.view_ip'] : ['ticket.view'];
            }
        };

        $targetUser = $this->createUserMock(42, 2, 'Agent', 'max.mustermann', 'max@example.com', 'Max', 'Mustermann');

        $userRepo = new class($this->pdo, $targetUser) extends UserRepository {
            public function __construct(PDO $pdo, public User $user) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?User {
                return $this->user;
            }
            public function existsByUsernameOrEmailExceptUser(string $u, string $e, int $id): bool {
                return false;
            }
            public function updateProfileAndRole(
                int $userId, string $username, string $email, string $firstName, string $lastName,
                int $roleId, ?string $department, ?string $phone, ?string $passwordHash,
                bool $mustChangePassword, DateTimeImmutable $nowUtc
            ): void {
                $this->user = new User(
                    id:                  $userId,
                    roleId:              $roleId,
                    role:                UserRole::AGENT,
                    roleName:            'Role ' . $roleId,
                    username:            $username,
                    email:               $email,
                    passwordHash:        'hash',
                    firstName:           $firstName,
                    lastName:            $lastName,
                    department:          $department,
                    phone:               $phone,
                    isActive:            true,
                    isAnonymized:        false,
                    anonymizedAt:        null,
                    failedLoginAttempts: 0,
                    lockedUntil:         null,
                    lastLoginAt:         null,
                    createdAt:           new DateTimeImmutable(),
                    updatedAt:           new DateTimeImmutable(),
                );
            }
        };

        $insertedAssignmentGrants = [];
        $grantRepo = new class($this->pdo, $insertedAssignmentGrants) extends PermissionGrantRequestRepository {
            public function __construct(PDO $pdo, public array &$grants) {
                parent::__construct($pdo);
            }
            public function findPendingRoleAssignmentByRoleAndUser(int $roleId, int $targetUserId): ?PermissionGrantRequest {
                return null;
            }
            public function insertRoleAssignment(RequestRoleAssignmentGrantDto $dto, DateTimeImmutable $now): int {
                $this->grants[] = $dto;
                return count($this->grants);
            }
        };

        $auditRecords = [];
        $auditLogger = $this->createAuditLogger($auditRecords);

        $userService = new UserService(
            pdo: $this->pdo,
            userRepository: $userRepo,
            roleRepository: $roleRepo,
            auditLogger: $auditLogger,
            clock: $this->clock,
            permissionRepository: $permRepo,
            permissionGrantRepository: $grantRepo,
        );

        $updatedUser = $userService->updateUser(new UpdateUserDto(
            userId: 42,
            username: 'max.mustermann',
            email: 'max@example.com',
            firstName: 'Max',
            lastName: 'Mustermann',
            roleId: 5, // Rolle 5 ist die privilegierte 4AP-Rolle!
            department: 'Support',
            phone: '',
            newPassword: null,
            mustChangePassword: false,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN,
        ));

        // Der Benutzer darf NICHT sofort die Rolle 5 erhalten
        $this->assertSame(2, $updatedUser->roleId, 'Benutzer darf Rolle 5 nicht sofort ohne 4AP erhalten');
        $this->assertSame(1, count($insertedAssignmentGrants), '4AP-Antrag für Rollenzuweisung muss gestellt werden');
        $this->assertSame(42, $insertedAssignmentGrants[0]->targetUserId, 'Target-User im Freigabeantrag muss stimmen');
        $this->assertSame(5, $insertedAssignmentGrants[0]->roleId, 'Zielrolle im Freigabeantrag muss stimmen');
    }

    public function testSelfApprovalPreventionOnRoleAssignment(): void
    {
        $grant = new PermissionGrantRequest(
            id: 99,
            permissionSlug: null,
            roleId: 5,
            requestedByUserId: 1, // Antragsteller ist Admin #1
            status: PermissionGrantStatus::PENDING,
            reason: 'Zuweisung',
            reviewedByUserId: null,
            reviewedAt: null,
            reviewComment: null,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
            grantType: PermissionGrantType::ROLE_ASSIGNMENT,
            targetUserId: 42,
            targetUserName: 'Max Mustermann',
        );

        $grantRepo = new class($this->pdo, $grant) extends PermissionGrantRequestRepository {
            public function __construct(PDO $pdo, public PermissionGrantRequest $grant) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?PermissionGrantRequest {
                return $this->grant;
            }
        };

        $roleRepo = new class($this->pdo) extends RoleRepository {
            public function findById(int $id): ?Role {
                return new Role($id, 'auditor', 'Auditor', null, false, UserRole::REVISOR, new DateTimeImmutable());
            }
        };
        $permRepo = new class($this->pdo) extends PermissionRepository {};
        $records = [];
        $auditLogger = $this->createAuditLogger($records);

        $roleService = new RoleService(
            pdo: $this->pdo,
            roleRepository: $roleRepo,
            permissionRepository: $permRepo,
            auditLogger: $auditLogger,
            clock: $this->clock,
            permissionGrantRepository: $grantRepo,
        );

        $threw = false;
        try {
            // Admin #1 versucht, seinen eigenen Antrag freizugeben
            $roleService->decidePermissionGrant(new DecidePermissionGrantDto(
                requestId: 99,
                reviewerUserId: 1, // Gleicher Benutzer wie requestedByUserId!
                decision: PermissionGrantStatus::APPROVED,
                comment: 'Selbstfreigabe Versuch',
            ));
        } catch (ValidationException $e) {
            $threw = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Vier-Augen-Prinzip verletzt'), 'Fehlermeldung muss Vier-Augen-Prinzip erwähnen');
        }

        $this->assertTrue($threw, 'Selbstfreigabe durch Antragsteller muss mit ValidationException blockiert werden');
    }

    public function testSecondAdminApprovalAppliesRoleAssignment(): void
    {
        $grant = new PermissionGrantRequest(
            id: 100,
            permissionSlug: null,
            roleId: 5,
            requestedByUserId: 1, // Antragsteller: Admin #1
            status: PermissionGrantStatus::PENDING,
            reason: 'Beförderung',
            reviewedByUserId: null,
            reviewedAt: null,
            reviewComment: null,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
            grantType: PermissionGrantType::ROLE_ASSIGNMENT,
            targetUserId: 42,
        );

        $userRoleAssigned = 0;
        $targetUser = $this->createUserMock(42, 2, 'Agent', 'max.mustermann', 'max@example.com', 'Max', 'Mustermann');
        $reviewerAdmin = new User(
            id: 2, roleId: 1, role: UserRole::ADMIN, roleName: 'Administrator', username: 'admin2',
            email: 'admin2@example.com', passwordHash: 'hash', firstName: 'Admin', lastName: 'Zwei',
            department: 'IT', phone: null, isActive: true, isAnonymized: false, anonymizedAt: null,
            failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
            createdAt: new DateTimeImmutable(), updatedAt: new DateTimeImmutable(), roleSlug: 'admin',
        );
        $userRepo = new class($this->pdo, $userRoleAssigned, $targetUser, $reviewerAdmin) extends UserRepository {
            public function __construct(PDO $pdo, public int &$assignedRoleId, private User $user, private User $admin) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?User {
                if ($id === 42) {
                    return $this->user;
                }
                if ($id === 2) {
                    return $this->admin;
                }
                return null;
            }
            public function countActiveAdmins(): int {
                return 2;
            }
            public function updateUserRole(int $userId, int $roleId, DateTimeImmutable $now): void {
                $this->assignedRoleId = $roleId;
            }
        };

        $grantRepo = new class($this->pdo, $grant) extends PermissionGrantRequestRepository {
            public function __construct(PDO $pdo, public PermissionGrantRequest $g) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?PermissionGrantRequest {
                return $this->g;
            }
            public function updateDecision(int $id, PermissionGrantStatus $status, int $reviewerUserId, ?string $comment, DateTimeImmutable $nowUtc): void {
                $this->g = new PermissionGrantRequest(
                    id: $id, permissionSlug: null, roleId: 5, requestedByUserId: 1,
                    status: $status, reason: 'Beförderung', reviewedByUserId: $reviewerUserId,
                    reviewedAt: $nowUtc, reviewComment: $comment, createdAt: new DateTimeImmutable(),
                    updatedAt: $nowUtc, grantType: PermissionGrantType::ROLE_ASSIGNMENT, targetUserId: 42
                );
            }
        };

        $roleRepo = new class($this->pdo) extends RoleRepository {
            public function findById(int $id): ?Role {
                return new Role($id, 'auditor', 'Auditor', null, false, UserRole::REVISOR, new DateTimeImmutable());
            }
        };
        $permRepo = new class($this->pdo) extends PermissionRepository {};
        $auditRecords = [];
        $auditLogger = $this->createAuditLogger($auditRecords);

        $roleService = new RoleService(
            pdo: $this->pdo,
            roleRepository: $roleRepo,
            permissionRepository: $permRepo,
            auditLogger: $auditLogger,
            clock: $this->clock,
            permissionGrantRepository: $grantRepo,
            userRepository: $userRepo,
        );

        // Zweiter Admin (Admin #2) genehmigt den Antrag
        $result = $roleService->decidePermissionGrant(new DecidePermissionGrantDto(
            requestId: 100,
            reviewerUserId: 2,
            decision: PermissionGrantStatus::APPROVED,
            comment: 'Zweitprüfung bestanden',
        ));

        $this->assertSame(PermissionGrantStatus::APPROVED, $result->status, 'Antrag muss auf approved stehen');
        $this->assertSame(5, $userRoleAssigned, 'Ziel-Benutzer muss Rolle 5 erhalten haben');

        $this->assertSame(1, count($auditRecords), 'Audit-Log für role_assignment_approved muss erfasst sein');
        $this->assertSame('role_assignment_approved', $auditRecords[0]->action, 'Aktionsname im Audit-Log muss stimmen');
    }

    private function createAdminReviewerRepo(int $adminUserId): UserRepository
    {
        $adminUser = new User(
            id:                  $adminUserId,
            roleId:              1,
            role:                UserRole::ADMIN,
            roleName:            'Administrator',
            username:            'admin' . $adminUserId,
            email:               "admin{$adminUserId}@example.com",
            passwordHash:        'hash',
            firstName:           'Admin',
            lastName:            'Zwei',
            department:          'IT',
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           new DateTimeImmutable(),
            updatedAt:           new DateTimeImmutable(),
            roleSlug:            'admin',
        );

        return new class($this->pdo, $adminUser) extends UserRepository {
            public function __construct(PDO $pdo, private User $adminUser) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?User {
                return $id === $this->adminUser->id ? $this->adminUser : null;
            }
        };
    }

    private function createUserMock(
        int $id,
        int $roleId,
        string $roleName,
        string $username,
        string $email,
        string $firstName,
        string $lastName,
    ): User {
        return new User(
            id:                  $id,
            roleId:              $roleId,
            role:                UserRole::AGENT,
            roleName:            $roleName,
            username:            $username,
            email:               $email,
            passwordHash:        'hash',
            firstName:           $firstName,
            lastName:            $lastName,
            department:          'Support',
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           new DateTimeImmutable(),
            updatedAt:           new DateTimeImmutable(),
        );
    }

    private function createAuditLogger(array &$records): AuditLoggerService
    {
        $repo = new class($this->pdo, $records) extends AuditLogRepository {
            public function __construct(PDO $pdo, private array &$storage) {
                parent::__construct($pdo);
            }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int {
                $this->storage[] = $dto;
                return count($this->storage);
            }
        };

        return new AuditLoggerService($repo, $this->clock);
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertTrue(!$condition, $message);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $expStr = is_scalar($expected) ? (string)$expected : json_encode($expected);
            $actStr = is_scalar($actual) ? (string)$actual : json_encode($actual);
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$expStr}, Erhalten: {$actStr})");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new DynamicDualControlAndPrivilegedRolesTest())->runAll();
}
