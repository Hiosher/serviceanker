<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\CreateRoleDto;
use App\DTOs\DeactivateUserDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\ResetFailedLoginAttemptsDto;
use App\DTOs\UpdateRoleDto;
use App\DTOs\UpdateRolePermissionsDto;
use App\DTOs\UpdateUserDto;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\RoleService;
use App\Services\UserService;
use DateTimeImmutable;
use PDO;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists(MockPdo::class)) {
    class MockPdo extends PDO
    {
        public function __construct() {}
        public function beginTransaction(): bool { return true; }
        public function commit(): bool { return true; }
        public function rollBack(): bool { return true; }
        public function inTransaction(): bool { return false; }
    }
}

/**
 * Unit-Test-Suite für Feature F-004:
 * Erweiterte Benutzer-, Rollen- & Berechtigungsverwaltung (RBAC-Administration)
 */
final class UserRoleManagementTest
{
    private int $assertions = 0;
    private MockPdo $pdo;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-17 12:00:00');
            }
        };
        $this->pdo = new MockPdo();
    }

    public function runAll(): void
    {
        $this->testStrictTypingAndDtoImmutability();
        $this->testRoleModelDeletability();
        $this->testUserModelExternalManagement();
        $this->testUserServiceUpdatesUserAndRecordsAuditLog();
        $this->testUserServicePreventsPasswordChangeOnLdapUser();
        $this->testUserServiceLockoutProtectionOnRoleDegrade();
        $this->testUserServiceAllowsAdminDegradeWhenMultipleAdminsExist();
        $this->testUserServiceLockoutProtectionOnDeactivation();
        $this->testUserServiceDeactivationReassignsOpenTickets();
        $this->testUserServiceDeactivationUnassignsTicketsWhenTargetIsNull();
        $this->testUserServiceReactivatesUser();
        $this->testUserServiceResetsFailedLoginAttemptsAndRecordsAuditLog();
        $this->testUserServiceResetFailedLoginAttemptsIsIdempotentWhenAlreadyZero();
        $this->testUserServiceResetFailedLoginAttemptsThrowsWhenUserNotFound();
        $this->testRoleServiceCreatesCustomRoleWithAuditLog();
        $this->testRoleServiceValidatesSlugFormatAndUniqueness();
        $this->testRoleServiceProtectsSystemRolesFromDeletion();
        $this->testRoleServiceProtectsCustomRoleWithAssignedUsersFromDeletion();
        $this->testRoleServiceDeletesUnassignedCustomRole();
        $this->testRoleServiceProtectsAdminCorePermissions();
        $this->testRoleServiceUpdatesPermissionsAndRecordsAuditLog();
        $this->testRoleServiceUpdatesCustomRoleAndBaseRoleWithAuditLog();
        $this->testRoleServiceRejectsEditingSystemRole();
        $this->testRoleServiceBlocksPrivilegedBaseRoleTransitionsWithAssignedUsers();
        $this->testRoleServiceAllowsMetadataEditOnPrivilegedRoleWithUsersWhenBaseUnchanged();
        $this->testRoleServiceAllowsPrivilegedBaseRoleTransitionWhenRoleHasNoUsers();
        $this->testRoleServiceBlocksNonAdminFromEditingPrivilegedRoleOrSettingPrivilegedBase();
        $this->testRoleRepositoryCountsServiceCenterAssignmentsForRole();
        $this->testRevisorReadOnlyMiddlewareSelfServicePaths();

        echo "[OK] UserRoleManagementTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testStrictTypingAndDtoImmutability(): void
    {
        $dtos = [
            UpdateUserDto::class,
            DeactivateUserDto::class,
            ResetFailedLoginAttemptsDto::class,
            CreateRoleDto::class,
            UpdateRoleDto::class,
            UpdateRolePermissionsDto::class,
            Role::class,
            Permission::class,
            User::class,
        ];

        foreach ($dtos as $className) {
            $ref = new ReflectionClass($className);
            $this->assertTrue($ref->isReadOnly(), "{$className} muss readonly sein.");
        }
    }

    private function testRoleModelDeletability(): void
    {
        $now = $this->clock->now();

        $systemRole = new Role(
            id: 1,
            slug: 'admin',
            name: 'Systemadministrator',
            description: 'Vollzugriff',
            isSystem: true,
            baseRole: UserRole::ADMIN,
            createdAt: $now
        );
        $this->assertFalse($systemRole->isDeletable(0), 'Systemrollen dürfen niemals löschbar sein.');

        $customRole = new Role(
            id: 10,
            slug: 'facility_manager',
            name: 'Facility Manager',
            description: 'Gebäudemanagement',
            isSystem: false,
            baseRole: UserRole::AGENT,
            createdAt: $now
        );
        $this->assertFalse($customRole->isDeletable(2), 'Custom-Rollen mit zugewiesenen Benutzern dürfen nicht gelöscht werden.');
        $this->assertTrue($customRole->isDeletable(0), 'Custom-Rollen ohne Benutzer dürfen gelöscht werden.');
    }

    private function testUserModelExternalManagement(): void
    {
        $now = $this->clock->now();

        $localUser = new User(
            id: 1,
            roleId: 1,
            role: UserRole::ADMIN,
            roleName: 'Systemadministrator',
            username: 'admin',
            email: 'admin@serviceanker.local',
            passwordHash: 'hash',
            firstName: 'Admin',
            lastName: 'User',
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
            authSource: 'local'
        );
        $this->assertFalse($localUser->isManagedExternally(), 'Lokaler Benutzer ist nicht extern verwaltet.');

        $ldapUser = new User(
            id: 2,
            roleId: 2,
            role: UserRole::AGENT,
            roleName: 'Service Desk Agent',
            username: 'ldap.agent',
            email: 'agent@ad.company.com',
            passwordHash: 'dummy',
            firstName: 'LDAP',
            lastName: 'Agent',
            department: 'Helpdesk',
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            authSource: 'ldap'
        );
        $this->assertTrue($ldapUser->isManagedExternally(), 'LDAP-Benutzer muss isManagedExternally() = true liefern.');
    }

    private function testUserServiceUpdatesUserAndRecordsAuditLog(): void
    {
        $now = $this->clock->now();
        $recordedAudits = [];
        $auditLogger = $this->createCapturingAuditLogger($recordedAudits);

        $targetUser = new User(
            id: 5,
            roleId: 2,
            role: UserRole::REQUESTER,
            roleName: 'Melder',
            username: 'johndoe',
            email: 'john@example.com',
            passwordHash: 'oldhash',
            firstName: 'John',
            lastName: 'Doe',
            department: 'HR',
            phone: '123',
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            authSource: 'local'
        );

        $userRepo = new class($this->pdo, $targetUser) extends UserRepository {
            public User $user;
            public function __construct(PDO $pdo, User $u) {
                parent::__construct($pdo);
                $this->user = $u;
            }
            public function findById(int $id): ?User {
                return $this->user;
            }
            public function existsByUsernameOrEmailExceptUser(string $username, string $email, int $excludeUserId): bool {
                return false;
            }
            public function countActiveAdmins(): int {
                return 2;
            }
            public function updateProfileAndRole(
                int $userId, string $username, string $email, string $firstName, string $lastName,
                int $roleId, ?string $department, ?string $phone, ?string $passwordHash,
                bool $mustChangePassword, DateTimeImmutable $nowUtc
            ): void {
                $this->user = new User(
                    id: $userId,
                    roleId: $roleId,
                    role: UserRole::AGENT,
                    roleName: 'Service Desk Agent',
                    username: $username,
                    email: $email,
                    passwordHash: $passwordHash ?? 'oldhash',
                    firstName: $firstName,
                    lastName: $lastName,
                    department: $department,
                    phone: $phone,
                    isActive: true,
                    isAnonymized: false,
                    anonymizedAt: null,
                    failedLoginAttempts: 0,
                    lockedUntil: null,
                    lastLoginAt: null,
                    createdAt: $nowUtc,
                    updatedAt: $nowUtc,
                    authSource: 'local',
                    mustChangePassword: $mustChangePassword
                );
            }
        };

        $roleRepo = new class($this->pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?Role {
                return new Role(
                    id: 3,
                    slug: 'agent',
                    name: 'Service Desk Agent',
                    description: 'IT-Support',
                    isSystem: true,
                    baseRole: UserRole::AGENT,
                    createdAt: $this->now
                );
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return ['ticket.view.own'];
            }
        };

        $service = new UserService($this->pdo, $userRepo, $roleRepo, $auditLogger, $this->clock);

        $dto = new UpdateUserDto(
            userId: 5,
            username: 'john.updated',
            email: 'john.new@example.com',
            firstName: 'Jonathan',
            lastName: 'Doe',
            roleId: 3,
            department: 'IT Service',
            phone: '456',
            newPassword: 'newsecurepassword123',
            mustChangePassword: true,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit',
            actorBaseRole: UserRole::ADMIN
        );

        $updated = $service->updateUser($dto);

        $this->assertSame('john.updated', $updated->username, 'Username muss aktualisiert sein.');
        $this->assertSame('john.new@example.com', $updated->email, 'E-Mail muss aktualisiert sein.');
        $this->assertSame('Jonathan', $updated->firstName, 'Vorname muss aktualisiert sein.');
        $this->assertTrue($updated->mustChangePassword, 'must_change_password muss true sein.');
        $this->assertSame(1, count($recordedAudits), 'Ein Audit-Log muss geschrieben worden sein.');
        $this->assertSame('user', $recordedAudits[0]->entityType, 'Audit entityType muss user sein.');
        $this->assertSame('updated', $recordedAudits[0]->action, 'Audit action muss updated sein.');
        $this->assertTrue($recordedAudits[0]->newValues['password_changed'] ?? false, 'password_changed muss protokolliert sein.');
    }

    private function testUserServicePreventsPasswordChangeOnLdapUser(): void
    {
        $now = $this->clock->now();
        $auditLogger = $this->createMockAuditLogger();

        $ldapUser = new User(
            id: 8,
            roleId: 2,
            role: UserRole::REQUESTER,
            roleName: 'Melder',
            username: 'ldap.user',
            email: 'ldap@company.local',
            passwordHash: 'dummy',
            firstName: 'Ldap',
            lastName: 'User',
            department: 'Finance',
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            authSource: 'ldap'
        );

        $userRepo = new class($this->pdo, $ldapUser) extends UserRepository {
            public function __construct(PDO $pdo, private User $user) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->user; }
            public function existsByUsernameOrEmailExceptUser(string $username, string $email, int $excludeUserId): bool { return false; }
        };

        $roleRepo = new class($this->pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(1, 'requester', 'Melder', null, true, UserRole::REQUESTER, $this->now);
            }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.create']; }
        };

        $service = new UserService($this->pdo, $userRepo, $roleRepo, $auditLogger, $this->clock);

        $dto = new UpdateUserDto(
            userId: 8,
            username: 'ldap.user',
            email: 'ldap@company.local',
            firstName: 'Ldap',
            lastName: 'User',
            roleId: 1,
            department: null,
            phone: null,
            newPassword: 'tryToChangeLocalPassword123',
            mustChangePassword: false,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN
        );

        $caught = false;
        try {
            $service->updateUser($dto);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'LDAP'), 'Fehlermeldung muss Hinweis auf LDAP enthalten.');
        }

        $this->assertTrue($caught, 'Passwortänderung bei LDAP-Benutzern muss Exception werfen.');
    }

    private function testUserServiceLockoutProtectionOnRoleDegrade(): void
    {
        $now = $this->clock->now();
        $auditLogger = $this->createMockAuditLogger();

        $adminUser = new User(
            id: 1,
            roleId: 1,
            role: UserRole::ADMIN,
            roleName: 'Systemadministrator',
            username: 'root.admin',
            email: 'admin@company.com',
            passwordHash: 'hash',
            firstName: 'Root',
            lastName: 'Admin',
            department: null,
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            authSource: 'local'
        );

        $userRepo = new class($this->pdo, $adminUser) extends UserRepository {
            public function __construct(PDO $pdo, private User $user) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->user; }
            public function existsByUsernameOrEmailExceptUser(string $username, string $email, int $excludeUserId): bool { return false; }
            public function countActiveAdmins(): int { return 2; /* Mindestanzahl für 4AP! */ }
        };

        $roleRepo = new class($this->pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(2, 'agent', 'Service Desk Agent', null, true, UserRole::AGENT, $this->now);
            }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.view.own']; }
        };

        $service = new UserService($this->pdo, $userRepo, $roleRepo, $auditLogger, $this->clock);

        $dto = new UpdateUserDto(
            userId: 1,
            username: 'root.admin',
            email: 'admin@company.com',
            firstName: 'Root',
            lastName: 'Admin',
            roleId: 2, // Degradierung auf Agent
            department: null,
            phone: null,
            newPassword: null,
            mustChangePassword: false,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN
        );

        $caught = false;
        try {
            $service->updateUser($dto);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Lockout'), 'Fehler muss Lockout-Schutz erwähnen.');
        }

        $this->assertTrue($caught, 'Degradierung des letzten aktiven Admins muss durch Exception verhindert werden.');
    }

    private function testUserServiceAllowsAdminDegradeWhenMultipleAdminsExist(): void
    {
        $now = $this->clock->now();
        $auditLogger = $this->createMockAuditLogger();

        $adminUser = new User(
            id: 2,
            roleId: 1,
            role: UserRole::ADMIN,
            roleName: 'Systemadministrator',
            username: 'second.admin',
            email: 'second@company.com',
            passwordHash: 'hash',
            firstName: 'Second',
            lastName: 'Admin',
            department: null,
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            authSource: 'local'
        );

        $userRepo = new class($this->pdo, $adminUser) extends UserRepository {
            public User $user;
            public function __construct(PDO $pdo, User $u) { parent::__construct($pdo); $this->user = $u; }
            public function findById(int $id): ?User { return $this->user; }
            public function existsByUsernameOrEmailExceptUser(string $username, string $email, int $excludeUserId): bool { return false; }
            public function countActiveAdmins(): int { return 3; /* Mehrere Admins vorhanden */ }
            public function updateProfileAndRole(
                int $userId, string $username, string $email, string $firstName, string $lastName,
                int $roleId, ?string $department, ?string $phone, ?string $passwordHash,
                bool $mustChangePassword, DateTimeImmutable $nowUtc
            ): void {
                $this->user = new User(
                    id: $userId, roleId: $roleId, role: UserRole::AGENT, roleName: 'Agent',
                    username: $username, email: $email, passwordHash: 'hash',
                    firstName: $firstName, lastName: $lastName, department: null, phone: null,
                    isActive: true, isAnonymized: false, anonymizedAt: null,
                    failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
                    createdAt: $nowUtc, updatedAt: $nowUtc, authSource: 'local'
                );
            }
        };

        $roleRepo = new class($this->pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(2, 'agent', 'Service Desk Agent', null, true, UserRole::AGENT, $this->now);
            }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.view.own']; }
        };

        $service = new UserService($this->pdo, $userRepo, $roleRepo, $auditLogger, $this->clock);

        $dto = new UpdateUserDto(
            userId: 2,
            username: 'second.admin',
            email: 'second@company.com',
            firstName: 'Second',
            lastName: 'Admin',
            roleId: 2,
            department: null,
            phone: null,
            newPassword: null,
            mustChangePassword: false,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN
        );

        $updated = $service->updateUser($dto);
        $this->assertSame(UserRole::AGENT, $updated->role, 'Rolle muss erfolgreich gewechselt worden sein.');
    }

    private function testUserServiceLockoutProtectionOnDeactivation(): void
    {
        $now = $this->clock->now();
        $auditLogger = $this->createMockAuditLogger();

        $adminUser = new User(
            id: 1,
            roleId: 1,
            role: UserRole::ADMIN,
            roleName: 'Systemadministrator',
            username: 'admin',
            email: 'admin@company.com',
            passwordHash: 'hash',
            firstName: 'Root',
            lastName: 'Admin',
            department: null,
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            authSource: 'local'
        );

        $userRepo = new class($this->pdo, $adminUser) extends UserRepository {
            public function __construct(PDO $pdo, private User $user) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->user; }
            public function countActiveAdmins(): int { return 2; /* Mindestanzahl für 4AP! */ }
        };

        $roleRepo = new class($this->pdo) extends RoleRepository {};
        $service = new UserService($this->pdo, $userRepo, $roleRepo, $auditLogger, $this->clock);

        $dto = new DeactivateUserDto(
            userId: 1,
            deactivate: true,
            reassignTicketsToUserId: null,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN
        );

        $caught = false;
        try {
            $service->toggleUserActive($dto);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Lockout'), 'Muss Lockout-Meldung enthalten.');
        }

        $this->assertTrue($caught, 'Letzter aktiver Admin darf nicht deaktiviert werden.');
    }

    private function testUserServiceDeactivationReassignsOpenTickets(): void
    {
        $now = $this->clock->now();
        $recordedAudits = [];
        $auditLogger = $this->createCapturingAuditLogger($recordedAudits);

        $agentUser = new User(
            id: 15,
            roleId: 2,
            role: UserRole::AGENT,
            roleName: 'Agent',
            username: 'agent.retiring',
            email: 'agent@company.com',
            passwordHash: 'hash',
            firstName: 'Old',
            lastName: 'Agent',
            department: null,
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            authSource: 'local'
        );

        $reassignCalledWith = [];
        $statusSet = [];

        $userRepo = new class($this->pdo, $agentUser, $reassignCalledWith, $statusSet) extends UserRepository {
            public function __construct(
                PDO $pdo,
                private User $user,
                public array &$reassignRef,
                public array &$statusRef
            ) { parent::__construct($pdo); }

            public function findById(int $id): ?User { return $this->user; }
            public function countActiveAdmins(): int { return 2; }
            public function reassignOpenTickets(int $fromUserId, ?int $toUserId): int {
                $this->reassignRef = ['from' => $fromUserId, 'to' => $toUserId];
                return 4; // 4 offene Tickets umgehängt
            }
            public function setUserActiveStatus(int $userId, bool $isActive, ?int $actorUserId, DateTimeImmutable $nowUtc): void {
                $this->statusRef = ['id' => $userId, 'active' => $isActive, 'actor' => $actorUserId];
            }
        };

        $roleRepo = new class($this->pdo) extends RoleRepository {};
        $service = new UserService($this->pdo, $userRepo, $roleRepo, $auditLogger, $this->clock);

        $dto = new DeactivateUserDto(
            userId: 15,
            deactivate: true,
            reassignTicketsToUserId: 99, // Neuer Agent
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN
        );

        $service->toggleUserActive($dto);

        $this->assertSame(15, $reassignCalledWith['from'] ?? null, 'Reassign from muss 15 sein.');
        $this->assertSame(99, $reassignCalledWith['to'] ?? null, 'Reassign to muss 99 sein.');
        $this->assertFalse($statusSet['active'] ?? true, 'Status muss auf inaktiv gesetzt sein.');
        $this->assertSame(1, count($recordedAudits), 'Audit log muss geschrieben sein.');
        $this->assertSame('deactivated', $recordedAudits[0]->action, 'Action muss deactivated sein.');
        $this->assertSame(4, $recordedAudits[0]->newValues['reassigned_tickets_count'] ?? 0, '4 übergebene Tickets protokolliert.');
    }

    private function testUserServiceDeactivationUnassignsTicketsWhenTargetIsNull(): void
    {
        $now = $this->clock->now();
        $auditLogger = $this->createMockAuditLogger();

        $agentUser = new User(
            id: 16,
            roleId: 2,
            role: UserRole::AGENT,
            roleName: 'Agent',
            username: 'agent.pool',
            email: 'pool@company.com',
            passwordHash: 'hash',
            firstName: 'Pool',
            lastName: 'Agent',
            department: null,
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            authSource: 'local'
        );

        $reassignCalledWith = [];
        $userRepo = new class($this->pdo, $agentUser, $reassignCalledWith) extends UserRepository {
            public function __construct(PDO $pdo, private User $user, public array &$reassignRef) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->user; }
            public function countActiveAdmins(): int { return 2; }
            public function reassignOpenTickets(int $fromUserId, ?int $toUserId): int {
                $this->reassignRef = ['from' => $fromUserId, 'to' => $toUserId];
                return 2;
            }
            public function setUserActiveStatus(int $userId, bool $isActive, ?int $actorUserId, DateTimeImmutable $nowUtc): void {}
        };

        $roleRepo = new class($this->pdo) extends RoleRepository {};
        $service = new UserService($this->pdo, $userRepo, $roleRepo, $auditLogger, $this->clock);

        $dto = new DeactivateUserDto(
            userId: 16,
            deactivate: true,
            reassignTicketsToUserId: null, // Freigeben in Pool
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN
        );

        $service->toggleUserActive($dto);
        $this->assertTrue(array_key_exists('to', $reassignCalledWith) && $reassignCalledWith['to'] === null, 'Reassign to muss null sein bei Freigabe in den Pool.');
    }

    private function testUserServiceReactivatesUser(): void
    {
        $now = $this->clock->now();
        $recordedAudits = [];
        $auditLogger = $this->createCapturingAuditLogger($recordedAudits);

        $inactiveUser = new User(
            id: 20,
            roleId: 2,
            role: UserRole::REQUESTER,
            roleName: 'Melder',
            username: 'inactive.user',
            email: 'inactive@company.com',
            passwordHash: 'hash',
            firstName: 'Inactive',
            lastName: 'User',
            department: null,
            phone: null,
            isActive: false,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            authSource: 'local'
        );

        $statusSet = [];
        $userRepo = new class($this->pdo, $inactiveUser, $statusSet) extends UserRepository {
            public function __construct(PDO $pdo, private User $user, public array &$statusRef) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->user; }
            public function setUserActiveStatus(int $userId, bool $isActive, ?int $actorUserId, DateTimeImmutable $nowUtc): void {
                $this->statusRef = ['active' => $isActive];
            }
        };

        $roleRepo = new class($this->pdo) extends RoleRepository {};
        $service = new UserService($this->pdo, $userRepo, $roleRepo, $auditLogger, $this->clock);

        $dto = new DeactivateUserDto(
            userId: 20,
            deactivate: false, // Reaktivieren
            reassignTicketsToUserId: null,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN
        );

        $service->toggleUserActive($dto);

        $this->assertTrue($statusSet['active'] ?? false, 'Benutzer muss wieder aktiv gesetzt sein.');
        $this->assertSame(1, count($recordedAudits), 'Reaktivierung muss auditiert werden.');
        $this->assertSame('reactivated', $recordedAudits[0]->action, 'Action muss reactivated sein.');
    }

    private function testUserServiceResetsFailedLoginAttemptsAndRecordsAuditLog(): void
    {
        $now = $this->clock->now();
        $lockedUntil = $now->modify('+15 minutes');
        $recordedAudits = [];
        $auditLogger = $this->createCapturingAuditLogger($recordedAudits);

        $lockedUser = new User(
            id: 21,
            roleId: 2,
            role: UserRole::AGENT,
            roleName: 'Agent',
            username: 'locked.agent',
            email: 'locked@company.com',
            passwordHash: 'hash',
            firstName: 'Locked',
            lastName: 'Agent',
            department: 'IT',
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 5,
            lockedUntil: $lockedUntil,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            authSource: 'local'
        );

        $resetCalled = false;
        $userRepo = new class($this->pdo, $lockedUser, $resetCalled) extends UserRepository {
            public User $user;
            public function __construct(PDO $pdo, User $u, public bool &$resetRef) {
                parent::__construct($pdo);
                $this->user = $u;
            }
            public function findById(int $id): ?User { return $this->user; }
            public function resetFailedLoginAttempts(int $userId, DateTimeImmutable $nowUtc): void {
                $this->resetRef = true;
                $this->user = new User(
                    id: $this->user->id,
                    roleId: $this->user->roleId,
                    role: $this->user->role,
                    roleName: $this->user->roleName,
                    username: $this->user->username,
                    email: $this->user->email,
                    passwordHash: $this->user->passwordHash,
                    firstName: $this->user->firstName,
                    lastName: $this->user->lastName,
                    department: $this->user->department,
                    phone: $this->user->phone,
                    isActive: $this->user->isActive,
                    isAnonymized: $this->user->isAnonymized,
                    anonymizedAt: $this->user->anonymizedAt,
                    failedLoginAttempts: 0,
                    lockedUntil: null,
                    lastLoginAt: $this->user->lastLoginAt,
                    createdAt: $this->user->createdAt,
                    updatedAt: $nowUtc,
                    authSource: $this->user->authSource
                );
            }
        };

        $roleRepo = new class($this->pdo) extends RoleRepository {};
        $service = new UserService($this->pdo, $userRepo, $roleRepo, $auditLogger, $this->clock);

        $dto = new ResetFailedLoginAttemptsDto(
            userId: 21,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN
        );

        $updated = $service->resetFailedLoginAttempts($dto);

        $this->assertTrue($resetCalled, 'resetFailedLoginAttempts muss am Repository aufgerufen worden sein.');
        $this->assertSame(0, $updated->failedLoginAttempts, 'failedLoginAttempts muss auf 0 zurückgesetzt sein.');
        $this->assertSame(null, $updated->lockedUntil, 'lockedUntil muss auf null zurückgesetzt sein.');
        $this->assertSame(1, count($recordedAudits), 'Audit-Log muss geschrieben worden sein.');
        $this->assertSame('user', $recordedAudits[0]->entityType, 'Audit entityType muss user sein.');
        $this->assertSame('failed_logins_reset', $recordedAudits[0]->action, 'Audit action muss failed_logins_reset sein.');
        $this->assertSame(5, $recordedAudits[0]->oldValues['failed_login_attempts'] ?? null, 'Alter Zählerstand muss protokolliert sein.');
        $this->assertSame(0, $recordedAudits[0]->newValues['failed_login_attempts'] ?? null, 'Neuer Zählerstand 0 muss protokolliert sein.');
    }

    private function testUserServiceResetFailedLoginAttemptsIsIdempotentWhenAlreadyZero(): void
    {
        $now = $this->clock->now();
        $recordedAudits = [];
        $auditLogger = $this->createCapturingAuditLogger($recordedAudits);

        $cleanUser = new User(
            id: 22,
            roleId: 2,
            role: UserRole::REQUESTER,
            roleName: 'Melder',
            username: 'clean.user',
            email: 'clean@company.com',
            passwordHash: 'hash',
            firstName: 'Clean',
            lastName: 'User',
            department: null,
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: $now,
            updatedAt: $now,
            authSource: 'local'
        );

        $resetCalled = false;
        $userRepo = new class($this->pdo, $cleanUser, $resetCalled) extends UserRepository {
            public function __construct(PDO $pdo, private User $user, public bool &$resetRef) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->user; }
            public function resetFailedLoginAttempts(int $userId, DateTimeImmutable $nowUtc): void {
                $this->resetRef = true;
            }
        };

        $roleRepo = new class($this->pdo) extends RoleRepository {};
        $service = new UserService($this->pdo, $userRepo, $roleRepo, $auditLogger, $this->clock);

        $dto = new ResetFailedLoginAttemptsDto(
            userId: 22,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN
        );

        $result = $service->resetFailedLoginAttempts($dto);

        $this->assertFalse($resetCalled, 'Bei 0 Fehlversuchen und ohne Sperre darf kein unnötiges Update erfolgen.');
        $this->assertSame(0, count($recordedAudits), 'Bei idempotentem Aufruf darf kein Audit-Log geschrieben werden.');
        $this->assertSame(22, $result->id, 'Bestehender Benutzer muss zurückgegeben werden.');
    }

    private function testUserServiceResetFailedLoginAttemptsThrowsWhenUserNotFound(): void
    {
        $auditLogger = $this->createMockAuditLogger();
        $userRepo = new class($this->pdo) extends UserRepository {
            public function findById(int $id): ?User { return null; }
        };
        $roleRepo = new class($this->pdo) extends RoleRepository {};
        $service = new UserService($this->pdo, $userRepo, $roleRepo, $auditLogger, $this->clock);

        $caught = false;
        try {
            $service->resetFailedLoginAttempts(new ResetFailedLoginAttemptsDto(
                userId: 9999,
                actorUserId: 1,
                ipAddress: '127.0.0.1',
                userAgent: 'Test'
            ));
        } catch (ValidationException) {
            $caught = true;
        }

        $this->assertTrue($caught, 'Nicht existierender Benutzer muss ValidationException werfen.');
    }

    private function testRoleServiceCreatesCustomRoleWithAuditLog(): void
    {
        $now = $this->clock->now();
        $recordedAudits = [];
        $auditLogger = $this->createCapturingAuditLogger($recordedAudits);
        $syncedPermissions = [];

        $roleRepo = new class($this->pdo, $now, $syncedPermissions) extends RoleRepository {
            public array $store = [];
            public function __construct(PDO $pdo, private DateTimeImmutable $now, public array &$syncRef) { parent::__construct($pdo); }
            public function findBySlug(string $slug): ?Role { return null; }
            public function insert(string $slug, string $name, ?string $description, UserRole $baseRole, bool $isSystem, DateTimeImmutable $nowUtc): int {
                $this->store = [
                    'id' => 42, 'slug' => $slug, 'name' => $name, 'desc' => $description,
                    'base_role' => $baseRole, 'is_system' => $isSystem
                ];
                return 42;
            }
            public function syncPermissions(int $roleId, array $permissionIds): void {
                $this->syncRef = $permissionIds;
            }
            public function findById(int $id): ?Role {
                return new Role(
                    id: 42,
                    slug: $this->store['slug'],
                    name: $this->store['name'],
                    description: $this->store['desc'],
                    isSystem: $this->store['is_system'],
                    baseRole: $this->store['base_role'],
                    createdAt: $this->now,
                    permissionSlugs: ['ticket.view.all', 'ticket.work']
                );
            }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findIdsBySlugs(array $slugs): array {
                return [101, 102];
            }
        };

        $service = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock);

        $dto = new CreateRoleDto(
            slug: 'facility_manager',
            name: 'Facility Manager',
            description: 'Gebäudemanagement & Raumverwaltung',
            baseRole: UserRole::AGENT,
            permissionSlugs: ['ticket.view.all', 'ticket.work'],
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN
        );

        $role = $service->createRole($dto);

        $this->assertSame(42, $role->id, 'Rollen-ID muss 42 sein.');
        $this->assertSame('facility_manager', $role->slug, 'Slug muss facility_manager sein.');
        $this->assertFalse($role->isSystem, 'Neue Rolle darf keine Systemrolle sein.');
        $this->assertSame(UserRole::AGENT, $role->baseRole, 'Basistyp muss AGENT sein.');
        $this->assertSame([101, 102], $syncedPermissions, 'Berechtigungs-IDs müssen synchronisiert worden sein.');
        $this->assertSame(1, count($recordedAudits), 'Rollen-Erstellung muss im Audit-Log stehen.');
        $this->assertSame('created', $recordedAudits[0]->action, 'Action muss created sein.');
        $this->assertSame('role', $recordedAudits[0]->entityType, 'EntityType muss role sein.');
    }

    private function testRoleServiceValidatesSlugFormatAndUniqueness(): void
    {
        $auditLogger = $this->createMockAuditLogger();
        $now = $this->clock->now();

        $roleRepo = new class($this->pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findBySlug(string $slug): ?Role {
                if ($slug === 'already_exists') {
                    return new Role(1, 'already_exists', 'Exists', null, false, UserRole::REQUESTER, $this->now);
                }
                return null;
            }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {};
        $service = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock);

        // 1. Ungültiger Slug mit Leerzeichen und Sonderzeichen
        $invalidDto = new CreateRoleDto(
            slug: 'Ungültiger Slug mit Umlauten & Leerzeichen!',
            name: 'Test',
            description: null,
            baseRole: UserRole::REQUESTER,
            permissionSlugs: [],
            actorUserId: 1,
            ipAddress: '',
            userAgent: ''
        );

        $caughtInvalid = false;
        try {
            $service->createRole($invalidDto);
        } catch (ValidationException $e) {
            $caughtInvalid = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Slug-Format'), 'Muss Formatfehler melden.');
        }
        $this->assertTrue($caughtInvalid, 'Ungültiger Slug muss abgelehnt werden.');

        // 2. Bereits vergebener Slug
        $duplicateDto = new CreateRoleDto(
            slug: 'already_exists',
            name: 'Duplikat',
            description: null,
            baseRole: UserRole::REQUESTER,
            permissionSlugs: [],
            actorUserId: 1,
            ipAddress: '',
            userAgent: ''
        );

        $caughtDuplicate = false;
        try {
            $service->createRole($duplicateDto);
        } catch (ValidationException $e) {
            $caughtDuplicate = true;
            $this->assertTrue(str_contains($e->getMessage(), 'existiert bereits'), 'Muss Duplikat melden.');
        }
        $this->assertTrue($caughtDuplicate, 'Duplizierter Slug muss abgelehnt werden.');
    }

    private function testRoleServiceProtectsSystemRolesFromDeletion(): void
    {
        $auditLogger = $this->createMockAuditLogger();
        $now = $this->clock->now();

        $roleRepo = new class($this->pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(1, 'admin', 'Admin', null, true, UserRole::ADMIN, $this->now);
            }
            public function countAssignedUsers(int $roleId): int { return 0; }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {};
        $service = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock);

        $caught = false;
        try {
            $service->deleteRole(1, 1, '127.0.0.1', 'Test');
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Systemrollen'), 'Fehlermeldung muss Systemrollen erwähnen.');
        }

        $this->assertTrue($caught, 'Löschen einer Systemrolle muss fehlschlagen.');
    }

    private function testRoleServiceProtectsCustomRoleWithAssignedUsersFromDeletion(): void
    {
        $auditLogger = $this->createMockAuditLogger();
        $now = $this->clock->now();

        $roleRepo = new class($this->pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(12, 'special_agent', 'Special Agent', null, false, UserRole::AGENT, $this->now);
            }
            public function countAssignedUsers(int $roleId): int { return 5; /* 5 Benutzer verknüpft! */ }
            public function findPermissionSlugsByRoleId(int $roleId): array { return []; }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findDualControlSlugs(): array { return []; }
        };
        $adminUserRepo = new class($this->pdo, $now) extends UserRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?User {
                return new User(
                    id: 1, roleId: 1, role: UserRole::ADMIN, roleName: 'Administrator', username: 'admin',
                    email: 'admin@local', passwordHash: 'hash', firstName: 'Sys', lastName: 'Admin',
                    department: null, phone: null, isActive: true, isAnonymized: false, anonymizedAt: null,
                    failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
                    createdAt: $this->now, updatedAt: $this->now, roleSlug: 'admin'
                );
            }
        };
        $service = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock, null, $adminUserRepo);

        $caught = false;
        try {
            $service->deleteRole(12, 1, '127.0.0.1', 'Test');
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Benutzer zugeordnet'), 'Muss auf zugeordnete Benutzer hinweisen.');
        }

        $this->assertTrue($caught, 'Rolle mit zugewiesenen Benutzern darf nicht gelöscht werden.');
    }

    private function testRoleServiceDeletesUnassignedCustomRole(): void
    {
        $now = $this->clock->now();
        $recordedAudits = [];
        $auditLogger = $this->createCapturingAuditLogger($recordedAudits);
        $deletedId = null;

        $roleRepo = new class($this->pdo, $now, $deletedId) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now, public ?int &$delRef) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(15, 'temp_role', 'Temp Role', null, false, UserRole::REQUESTER, $this->now);
            }
            public function countAssignedUsers(int $roleId): int { return 0; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return []; }
            public function delete(int $id): void {
                $this->delRef = $id;
            }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findDualControlSlugs(): array { return []; }
        };
        $adminUserRepo = new class($this->pdo, $now) extends UserRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?User {
                return new User(
                    id: 1, roleId: 1, role: UserRole::ADMIN, roleName: 'Administrator', username: 'admin',
                    email: 'admin@local', passwordHash: 'hash', firstName: 'Sys', lastName: 'Admin',
                    department: null, phone: null, isActive: true, isAnonymized: false, anonymizedAt: null,
                    failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
                    createdAt: $this->now, updatedAt: $this->now, roleSlug: 'admin'
                );
            }
        };
        $service = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock, null, $adminUserRepo);

        $service->deleteRole(15, 1, '127.0.0.1', 'Test');

        $this->assertSame(15, $deletedId, 'delete() muss mit Rollen-ID 15 aufgerufen worden sein.');
        $this->assertSame(1, count($recordedAudits), 'Audit-Log für Rollenlöschung muss geschrieben sein.');
        $this->assertSame('deleted', $recordedAudits[0]->action, 'Audit action muss deleted sein.');
    }

    private function testRoleServiceProtectsAdminCorePermissions(): void
    {
        $auditLogger = $this->createMockAuditLogger();
        $now = $this->clock->now();

        $roleRepo = new class($this->pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(1, 'admin', 'Systemadministrator', null, true, UserRole::ADMIN, $this->now);
            }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {};
        $service = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock);

        // Versuch, role.manage oder user.manage von admin zu entfernen
        $dto = new UpdateRolePermissionsDto(
            roleId: 1,
            permissionSlugs: ['ticket.create', 'ticket.view.all'], // Fehlen user.manage, role.manage, system.settings
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN
        );

        $caught = false;
        try {
            $service->updatePermissions($dto);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Kernberechtigung'), 'Muss Kernberechtigungs-Schutz erwähnen.');
        }

        $this->assertTrue($caught, 'Kernberechtigungen der Admin-Rolle dürfen nicht entfernt werden können.');
    }

    private function testRoleServiceUpdatesPermissionsAndRecordsAuditLog(): void
    {
        $now = $this->clock->now();
        $recordedAudits = [];
        $auditLogger = $this->createCapturingAuditLogger($recordedAudits);
        $syncedIds = [];

        $roleRepo = new class($this->pdo, $now, $syncedIds) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now, public array &$syncRef) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(2, 'agent', 'Service Desk Agent', null, true, UserRole::AGENT, $this->now);
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return ['ticket.create', 'ticket.view.own'];
            }
            public function syncPermissions(int $roleId, array $permissionIds): void {
                $this->syncRef = $permissionIds;
            }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findIdsBySlugs(array $slugs): array {
                return [1, 2, 3];
            }
        };

        $service = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock);

        $dto = new UpdateRolePermissionsDto(
            roleId: 2,
            permissionSlugs: ['ticket.create', 'ticket.view.own', 'ticket.work'],
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'Test',
            actorBaseRole: UserRole::ADMIN
        );

        $service->updatePermissions($dto);

        $this->assertSame([1, 2, 3], $syncedIds, 'Berechtigungs-IDs müssen synchronisiert worden sein.');
        $this->assertSame(1, count($recordedAudits), 'Audit log muss geschrieben sein.');
        $this->assertSame('permissions_updated', $recordedAudits[0]->action, 'Action muss permissions_updated sein.');
        $this->assertSame(['ticket.create', 'ticket.view.own'], $recordedAudits[0]->oldValues['permissions'] ?? [], 'Alte Permissions im Audit.');
        $this->assertSame(['ticket.create', 'ticket.view.own', 'ticket.work'], $recordedAudits[0]->newValues['permissions'] ?? [], 'Neue Permissions im Audit.');
    }

    private function testRoleServiceUpdatesCustomRoleAndBaseRoleWithAuditLog(): void
    {
        $now = $this->clock->now();
        $recordedAudits = [];
        $auditLogger = $this->createCapturingAuditLogger($recordedAudits);

        $roleRepo = new class($this->pdo, $now) extends RoleRepository {
            public string $name = 'Facility Koordination';
            public ?string $description = 'Bisherige Beschreibung';
            public UserRole $baseRole = UserRole::REQUESTER;
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(21, 'facility_coord', $this->name, $this->description, false, $this->baseRole, $this->now, ['ticket.view.own']);
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return ['ticket.view.own'];
            }
            public function countAssignedUsers(int $roleId): int {
                return 3;
            }
            public function update(int $id, string $name, ?string $description, UserRole $baseRole): void {
                $this->name = $name;
                $this->description = $description;
                $this->baseRole = $baseRole;
            }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findDualControlSlugs(): array {
                return ['audit.view_ip'];
            }
        };

        $service = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock);

        $updated = $service->updateRole(new UpdateRoleDto(
            roleId: 21,
            name: 'Facility Service Desk',
            description: '  Bearbeitet jetzt Service-Center-Tickets  ',
            baseRole: UserRole::AGENT,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'TestSuite',
            actorBaseRole: UserRole::ADMIN,
        ));

        $this->assertSame('Facility Service Desk', $updated->name, 'Rollenname muss aktualisiert sein.');
        $this->assertSame('Bearbeitet jetzt Service-Center-Tickets', $updated->description, 'Beschreibung muss getrimmt gespeichert werden.');
        $this->assertSame(UserRole::AGENT, $updated->baseRole, 'Basistyp muss auf AGENT gewechselt haben.');
        $this->assertSame(1, count($recordedAudits), 'Audit-Log für Rollen-Update muss erzeugt sein.');
        $this->assertSame('updated', $recordedAudits[0]->action, 'Audit-Action muss updated sein.');
        $this->assertSame('requester', $recordedAudits[0]->oldValues['base_role'] ?? null, 'Alter Basistyp im Audit.');
        $this->assertSame('agent', $recordedAudits[0]->newValues['base_role'] ?? null, 'Neuer Basistyp im Audit.');
        $this->assertSame(3, $recordedAudits[0]->newValues['assigned_users_affected'] ?? null, 'Betroffene Benutzerzahl im Audit.');
    }

    private function testRoleServiceRejectsEditingSystemRole(): void
    {
        $now = $this->clock->now();
        $auditLogger = $this->createMockAuditLogger();

        $roleRepo = new class($this->pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(2, 'agent', 'Bearbeiter', null, true, UserRole::AGENT, $this->now);
            }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {};
        $service = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock);

        $caught = false;
        try {
            $service->updateRole(new UpdateRoleDto(
                roleId: 2,
                name: 'Geänderter Agent',
                description: null,
                baseRole: UserRole::TEAMLEAD,
                actorUserId: 1,
                ipAddress: '127.0.0.1',
                userAgent: 'TestSuite',
                actorBaseRole: UserRole::ADMIN,
            ));
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Systemrollen'), 'Fehlermeldung muss Systemrollen nennen.');
        }

        $this->assertTrue($caught, 'Systemrollen dürfen nicht über updateRole() bearbeitet werden.');
    }

    private function testRoleServiceBlocksPrivilegedBaseRoleTransitionsWithAssignedUsers(): void
    {
        $now = $this->clock->now();
        $auditLogger = $this->createMockAuditLogger();
        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findDualControlSlugs(): array {
                return ['audit.view_ip'];
            }
        };

        $cases = [
            ['from' => UserRole::AGENT,   'to' => UserRole::ADMIN,   'label' => 'Hochstufung agent -> admin'],
            ['from' => UserRole::AGENT,   'to' => UserRole::REVISOR, 'label' => 'Hochstufung agent -> revisor'],
            ['from' => UserRole::REVISOR, 'to' => UserRole::AGENT,   'label' => 'Abstufung revisor -> agent'],
            ['from' => UserRole::ADMIN,   'to' => UserRole::AGENT,   'label' => 'Abstufung admin -> agent'],
        ];

        foreach ($cases as $case) {
            $from = $case['from'];
            $roleRepo = new class($this->pdo, $now, $from) extends RoleRepository {
                public function __construct(PDO $pdo, private DateTimeImmutable $now, private UserRole $base) { parent::__construct($pdo); }
                public function findById(int $id): ?Role {
                    return new Role(30, 'custom_priv', 'Custom Priv', null, false, $this->base, $this->now);
                }
                public function findPermissionSlugsByRoleId(int $roleId): array {
                    return [];
                }
                public function countAssignedUsers(int $roleId): int {
                    return 2;
                }
            };

            $service = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock);

            $caught = false;
            try {
                $service->updateRole(new UpdateRoleDto(
                    roleId: 30,
                    name: 'Custom Priv',
                    description: null,
                    baseRole: $case['to'],
                    actorUserId: 1,
                    ipAddress: '127.0.0.1',
                    userAgent: 'TestSuite',
                    actorBaseRole: UserRole::ADMIN,
                ));
            } catch (ValidationException) {
                $caught = true;
            }

            $this->assertTrue($caught, "Basistyp-Wechsel mit Benutzern muss blockiert werden: {$case['label']}");
        }
    }

    private function testRoleServiceAllowsMetadataEditOnPrivilegedRoleWithUsersWhenBaseUnchanged(): void
    {
        $now = $this->clock->now();
        $recordedAudits = [];
        $auditLogger = $this->createCapturingAuditLogger($recordedAudits);

        $roleRepo = new class($this->pdo, $now) extends RoleRepository {
            public string $name = 'Externer Prüfer';
            public ?string $description = 'Alt';
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(31, 'ext_auditor', $this->name, $this->description, false, UserRole::REVISOR, $this->now);
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return ['audit.view'];
            }
            public function countAssignedUsers(int $roleId): int {
                return 4;
            }
            public function update(int $id, string $name, ?string $description, UserRole $baseRole): void {
                $this->name = $name;
                $this->description = $description;
            }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findDualControlSlugs(): array {
                return ['audit.view_ip'];
            }
        };

        $service = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock);

        $updated = $service->updateRole(new UpdateRoleDto(
            roleId: 31,
            name: 'Externer Prüfer (ISO)',
            description: 'Aktualisierte Beschreibung',
            baseRole: UserRole::REVISOR,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'TestSuite',
            actorBaseRole: UserRole::ADMIN,
        ));

        $this->assertSame('Externer Prüfer (ISO)', $updated->name, 'Name privilegierter Rolle mit Benutzern bleibt editierbar.');
        $this->assertSame(UserRole::REVISOR, $updated->baseRole, 'Basistyp bleibt unverändert REVISOR.');
        $this->assertSame(1, count($recordedAudits), 'Audit-Log muss erstellt sein.');
    }

    private function testRoleServiceAllowsPrivilegedBaseRoleTransitionWhenRoleHasNoUsers(): void
    {
        $now = $this->clock->now();
        $auditLogger = $this->createMockAuditLogger();

        $roleRepo = new class($this->pdo, $now) extends RoleRepository {
            public UserRole $baseRole = UserRole::REQUESTER;
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(32, 'empty_custom', 'Leere Rolle', null, false, $this->baseRole, $this->now);
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return [];
            }
            public function countAssignedUsers(int $roleId): int {
                return 0;
            }
            public function update(int $id, string $name, ?string $description, UserRole $baseRole): void {
                $this->baseRole = $baseRole;
            }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findDualControlSlugs(): array {
                return ['audit.view_ip'];
            }
        };

        $service = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock);

        $toRevisor = $service->updateRole(new UpdateRoleDto(
            roleId: 32,
            name: 'Leere Rolle',
            description: null,
            baseRole: UserRole::REVISOR,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'TestSuite',
            actorBaseRole: UserRole::ADMIN,
        ));
        $this->assertSame(UserRole::REVISOR, $toRevisor->baseRole, 'Leere Rolle darf durch Admin auf REVISOR umgestellt werden.');

        $toAgent = $service->updateRole(new UpdateRoleDto(
            roleId: 32,
            name: 'Leere Rolle',
            description: null,
            baseRole: UserRole::AGENT,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'TestSuite',
            actorBaseRole: UserRole::ADMIN,
        ));
        $this->assertSame(UserRole::AGENT, $toAgent->baseRole, 'Leere REVISOR-Rolle darf durch Admin auf AGENT umgestellt werden.');
    }

    private function testRoleServiceBlocksNonAdminFromEditingPrivilegedRoleOrSettingPrivilegedBase(): void
    {
        $now = $this->clock->now();
        $auditLogger = $this->createMockAuditLogger();
        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findDualControlSlugs(): array {
                return ['audit.view_ip'];
            }
        };

        // Fall A: Nicht-Admin versucht, Rolle mit 4AP-Recht zu bearbeiten
        $repo4ap = new class($this->pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(33, 'dc_agent', '4AP Agent', null, false, UserRole::AGENT, $this->now, ['audit.view_ip']);
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return ['audit.view_ip'];
            }
        };
        $service4ap = new RoleService($this->pdo, $repo4ap, $permRepo, $auditLogger, $this->clock);

        $caught4ap = false;
        try {
            $service4ap->updateRole(new UpdateRoleDto(
                roleId: 33,
                name: 'Geändert',
                description: null,
                baseRole: UserRole::AGENT,
                actorUserId: 5,
                ipAddress: '127.0.0.1',
                userAgent: 'TestSuite',
                actorBaseRole: UserRole::AGENT,
            ));
        } catch (AuthorizationException) {
            $caught4ap = true;
        }
        $this->assertTrue($caught4ap, 'Nicht-Admin darf Rolle mit 4AP-Berechtigung nicht bearbeiten.');

        // Fall B: Nicht-Admin versucht, unprivilegierte leere Rolle auf REVISOR hochzustufen
        $repoNormal = new class($this->pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?Role {
                return new Role(34, 'normal_custom', 'Normal', null, false, UserRole::REQUESTER, $this->now);
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return ['ticket.create'];
            }
            public function countAssignedUsers(int $roleId): int {
                return 0;
            }
        };
        $serviceNormal = new RoleService($this->pdo, $repoNormal, $permRepo, $auditLogger, $this->clock);

        $caughtPrivTarget = false;
        try {
            $serviceNormal->updateRole(new UpdateRoleDto(
                roleId: 34,
                name: 'Normal',
                description: null,
                baseRole: UserRole::REVISOR,
                actorUserId: 5,
                ipAddress: '127.0.0.1',
                userAgent: 'TestSuite',
                actorBaseRole: UserRole::AGENT,
            ));
        } catch (AuthorizationException) {
            $caughtPrivTarget = true;
        }
        $this->assertTrue($caughtPrivTarget, 'Nicht-Admin darf Basistyp nicht auf REVISOR/ADMIN umstellen.');
    }

    private function testRoleRepositoryCountsServiceCenterAssignmentsForRole(): void
    {
        $capturedSql = '';
        $capturedParams = [];

        $mockPdo = new class($capturedSql, $capturedParams) extends PDO {
            public function __construct(private string &$sqlRef, private array &$paramsRef) {}

            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                $this->sqlRef = $query;
                $paramsRef = &$this->paramsRef;

                return new class($paramsRef) extends \PDOStatement {
                    private int $result = 0;

                    public function __construct(private array &$paramsRef) {}

                    public function execute(?array $params = null): bool
                    {
                        $this->paramsRef = $params ?? [];
                        $roleId = (int) ($this->paramsRef[':role_id'] ?? 0);
                        $this->result = match ($roleId) {
                            10 => 3,
                            11 => 1,
                            default => 0,
                        };
                        return true;
                    }

                    public function fetchColumn(int $column = 0): mixed
                    {
                        return $this->result;
                    }
                };
            }
        };

        $repo = new RoleRepository($mockPdo);

        $this->assertSame(3, $repo->countServiceCenterAssignmentsForRole(10), 'Rolle 10 muss 3 direkte SC-Zuweisungen liefern.');
        $this->assertTrue(str_contains($capturedSql, 'service_center_users'), 'SQL muss Tabelle service_center_users abfragen.');
        $this->assertTrue(str_contains($capturedSql, 'INNER JOIN `users`'), 'SQL muss gegen users joinen.');
        $this->assertSame([':role_id' => 10], $capturedParams, 'Parameter :role_id muss gebunden werden.');
        $this->assertSame(1, $repo->countServiceCenterAssignmentsForRole(11), 'Rolle 11 muss 1 direkte SC-Zuweisung liefern.');
        $this->assertSame(0, $repo->countServiceCenterAssignmentsForRole(99), 'Unbekannte Rolle muss 0 SC-Zuweisungen liefern.');
    }

    private function createMockAuditLogger(): AuditLoggerService
    {
        $repo = new class($this->pdo) extends AuditLogRepository {
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                return 1;
            }
        };

        return new AuditLoggerService($repo, $this->clock);
    }

    /**
     * @param array<int, RecordAuditLogDto> $recordedAudits
     */
    private function createCapturingAuditLogger(array &$recordedAudits): AuditLoggerService
    {
        $repo = new class($this->pdo, $recordedAudits) extends AuditLogRepository {
            public function __construct(PDO $pdo, private array &$ref) {
                parent::__construct($pdo);
            }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->ref[] = $dto;
                return count($this->ref);
            }
        };

        return new AuditLoggerService($repo, $this->clock);
    }

    private function testRevisorReadOnlyMiddlewareSelfServicePaths(): void
    {
        $middleware = new \App\Middleware\RevisorReadOnlyMiddleware();
        $_SESSION['role_slug'] = 'revisor';

        $allowedPaths = [
            '/logout',
            '/reports/export',
            '/profile/password',
            '/profile/mfa/enable',
            '/profile/mfa/disable',
            '/profile/mfa/recovery-codes',
            '/tickets/incident',
            '/tickets/request',
            '/irm/request',
            '/tickets/42/comments',
            '/tickets/99/approvals/decide',
            '/feedback/fb-token-123',
            '/data/export/download',
        ];

        foreach ($allowedPaths as $path) {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI']    = $path;
            $req = new \App\Core\Request();

            $result = $middleware->handle($req, function ($passedReq) use ($path) {
                return "ok:{$path}";
            });

            $this->assertSame("ok:{$path}", $result, "Revisor darf POST auf {$path} durchführen (Mitarbeiter-/Genehmigungs-Pfad)");
        }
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

    private function assertNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist nicht null)");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new UserRoleManagementTest())->runAll();
}
