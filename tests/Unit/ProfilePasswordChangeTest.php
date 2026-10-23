<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\ProfileController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Request;
use App\Core\Session;
use App\DTOs\ChangePasswordDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\UserService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class ProfilePasswordChangeTest
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private PDO $mockPdo;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-23 15:00:00');
            }
        };

        $this->mockPdo = new class extends PDO {
            public function __construct() {}
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function rollBack(): bool { return true; }
            public function inTransaction(): bool { return false; }
        };
    }

    public function runAll(): void
    {
        $this->testRejectsWrongCurrentPassword();
        $this->testRejectsShortNewPassword();
        $this->testRejectsMismatchingConfirmation();
        $this->testRejectsIdenticalPassword();
        $this->testRejectsLdapUserPasswordChange();
        $this->testSuccessfullyChangesPasswordAndRecordsAudit();

        echo "[OK] ProfilePasswordChangeTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testRejectsWrongCurrentPassword(): void
    {
        $user = $this->createTestUser(id: 1, passwordHash: password_hash('OldPassword123!', PASSWORD_BCRYPT));
        $service = $this->buildUserService($user);

        $dto = new ChangePasswordDto(
            userId: 1,
            currentPassword: 'WrongPassword!',
            newPassword: 'NewSecurePassword123!',
            newPasswordConfirmation: 'NewSecurePassword123!',
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit',
        );

        try {
            $service->changePassword($dto);
            throw new RuntimeException('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->assertStringContains('Das aktuelle Kennwort ist nicht korrekt', $e->getMessage());
        }
    }

    private function testRejectsShortNewPassword(): void
    {
        $user = $this->createTestUser(id: 1, passwordHash: password_hash('OldPassword123!', PASSWORD_BCRYPT));
        $service = $this->buildUserService($user);

        $dto = new ChangePasswordDto(
            userId: 1,
            currentPassword: 'OldPassword123!',
            newPassword: 'short',
            newPasswordConfirmation: 'short',
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit',
        );

        try {
            $service->changePassword($dto);
            throw new RuntimeException('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->assertStringContains('mindestens 8 Zeichen', $e->getMessage());
        }
    }

    private function testRejectsMismatchingConfirmation(): void
    {
        $user = $this->createTestUser(id: 1, passwordHash: password_hash('OldPassword123!', PASSWORD_BCRYPT));
        $service = $this->buildUserService($user);

        $dto = new ChangePasswordDto(
            userId: 1,
            currentPassword: 'OldPassword123!',
            newPassword: 'NewSecurePassword123!',
            newPasswordConfirmation: 'DifferentConfirmation123!',
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit',
        );

        try {
            $service->changePassword($dto);
            throw new RuntimeException('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->assertStringContains('stimmt nicht', $e->getMessage());
        }
    }

    private function testRejectsIdenticalPassword(): void
    {
        $user = $this->createTestUser(id: 1, passwordHash: password_hash('SamePassword123!', PASSWORD_BCRYPT));
        $service = $this->buildUserService($user);

        $dto = new ChangePasswordDto(
            userId: 1,
            currentPassword: 'SamePassword123!',
            newPassword: 'SamePassword123!',
            newPasswordConfirmation: 'SamePassword123!',
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit',
        );

        try {
            $service->changePassword($dto);
            throw new RuntimeException('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->assertStringContains('darf nicht mit dem aktuellen Kennwort identisch sein', $e->getMessage());
        }
    }

    private function testRejectsLdapUserPasswordChange(): void
    {
        $user = $this->createTestUser(id: 2, passwordHash: '', authSource: 'ldap');
        $service = $this->buildUserService($user);

        $dto = new ChangePasswordDto(
            userId: 2,
            currentPassword: 'AnyPassword',
            newPassword: 'NewSecurePassword123!',
            newPasswordConfirmation: 'NewSecurePassword123!',
            actorUserId: 2,
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit',
        );

        try {
            $service->changePassword($dto);
            throw new RuntimeException('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->assertStringContains('LDAP', $e->getMessage());
        }
    }

    private function testSuccessfullyChangesPasswordAndRecordsAudit(): void
    {
        $user = $this->createTestUser(id: 1, passwordHash: password_hash('OldPassword123!', PASSWORD_BCRYPT));
        $updatedPasswordHash = null;
        $mustChangeFlag = null;
        $auditLogs = [];

        $userRepo = new class($this->mockPdo, $user, $updatedPasswordHash, $mustChangeFlag) extends UserRepository {
            public function __construct(
                PDO $pdo,
                private User $u,
                private ?string &$capturedHash,
                private ?bool &$capturedMustChange
            ) {
                parent::__construct($pdo);
            }

            public function findById(int $id): ?User {
                return $this->u->id === $id ? $this->u : null;
            }

            public function updatePassword(int $userId, string $passwordHash, DateTimeImmutable $nowUtc, bool $mustChangePassword = false): void {
                $this->capturedHash = $passwordHash;
                $this->capturedMustChange = $mustChangePassword;
            }
        };

        $auditRepo = new class($this->mockPdo, $auditLogs) extends AuditLogRepository {
            public function __construct(PDO $pdo, private array &$logs) {
                parent::__construct($pdo);
            }

            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int {
                $this->logs[] = $dto;
                return 1;
            }
        };

        $roleRepo = new class($this->mockPdo) extends RoleRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
        };

        $auditService = new AuditLoggerService($auditRepo, $this->clock);
        $service = new UserService($this->mockPdo, $userRepo, $roleRepo, $auditService, $this->clock);

        $dto = new ChangePasswordDto(
            userId: 1,
            currentPassword: 'OldPassword123!',
            newPassword: 'BrandNewSecurePassword456!',
            newPasswordConfirmation: 'BrandNewSecurePassword456!',
            actorUserId: 1,
            ipAddress: '10.0.0.1',
            userAgent: 'Browser/1.0',
        );

        $service->changePassword($dto);

        $this->assertNotNull($updatedPasswordHash, 'Password hash must be updated');
        $this->assertTrue(password_verify('BrandNewSecurePassword456!', $updatedPasswordHash), 'Hash must match new password');
        $this->assertFalse($mustChangeFlag, 'mustChangePassword must be false');
        $this->assertSame(1, count($auditLogs), 'One audit log must be recorded');
        $this->assertSame('password_changed', $auditLogs[0]->action);
        $this->assertSame('user', $auditLogs[0]->entityType);
    }

    private function createTestUser(
        int $id,
        string $passwordHash,
        string $authSource = 'local'
    ): User {
        return new User(
            id: $id,
            roleId: 1,
            role: UserRole::REQUESTER,
            roleName: 'Requester',
            username: 'test.user',
            email: 'test@example.com',
            passwordHash: $passwordHash,
            firstName: 'Test',
            lastName: 'User',
            department: 'IT',
            phone: '12345',
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: new DateTimeImmutable('2026-01-01 00:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 00:00:00'),
            authSource: $authSource,
            mustChangePassword: true,
        );
    }

    private function buildUserService(User $user): UserService
    {
        $userRepo = new class($this->mockPdo, $user) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?User {
                return $this->u->id === $id ? $this->u : null;
            }
        };

        $auditRepo = new class($this->mockPdo) extends AuditLogRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int { return 1; }
        };

        $roleRepo = new class($this->mockPdo) extends RoleRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
        };

        $auditService = new AuditLoggerService($auditRepo, $this->clock);
        return new UserService($this->mockPdo, $userRepo, $roleRepo, $auditService, $this->clock);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $eStr = var_export($expected, true);
            $aStr = var_export($actual, true);
            throw new RuntimeException("Assertion failed: {$message}. Expected: {$eStr}, got: {$aStr}");
        }
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertSame(true, $condition, $message);
    }

    private function assertFalse(bool $condition, string $message = ''): void
    {
        $this->assertSame(false, $condition, $message);
    }

    private function assertNotNull(mixed $value, string $message = ''): void
    {
        $this->assertions++;
        if ($value === null) {
            throw new RuntimeException("Assertion failed: {$message}. Value is null");
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion failed: '{$haystack}' does not contain '{$needle}'");
        }
    }
}
