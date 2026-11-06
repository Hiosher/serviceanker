<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\UserController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Request;
use App\DTOs\EnqueueMailDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Models\PasswordReset;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\PasswordResetRepository;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\PasswordResetService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class PasswordResetTest
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private DateTimeImmutable $currentTime;
    private PDO $mockPdo;

    public function __construct()
    {
        $this->currentTime = new DateTimeImmutable('2026-10-18 12:00:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->currentTime) implements ClockInterface {
            public function __construct(private DateTimeImmutable &$time) {}
            public function now(): DateTimeImmutable {
                return $this->time;
            }
        };

        $this->mockPdo = new class extends PDO {
            public function __construct() {}
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function rollBack(): bool { return true; }
            public function inTransaction(): bool { return false; }
            public function lastInsertId(?string $name = null): string|false { return '1'; }
        };
    }

    public function runAll(): void
    {
        $this->testSendResetMailGeneratesTokenAndQueuesMailAndAuditLog();
        $this->testSendResetMailRejectsLdapUser();
        $this->testSendResetMailRejectsInactiveUser();
        $this->testSendResetMailRejectsUserWithoutEmail();
        $this->testSendResetMailInvalidatesPreviousUnusedTokens();
        $this->testVerifyTokenSucceedsForValidToken();
        $this->testVerifyTokenRejectsExpiredToken();
        $this->testVerifyTokenRejectsUsedToken();
        $this->testVerifyTokenRejectsMalformedToken();
        $this->testResetPasswordValidatesPasswordLengthAndConfirmation();
        $this->testResetPasswordSuccessfullyUpdatesPasswordAndClearsLockout();
        $this->testSelfServiceResetTriggersResetSilentlyForLocalUser();
        $this->testSelfServiceResetFailsSilentlyForUnknownOrLdapUser();
        $this->testAdminControllerTriggersPasswordReset();

        echo "[OK] PasswordResetTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testSendResetMailGeneratesTokenAndQueuesMailAndAuditLog(): void
    {
        $user = $this->createTestUser(id: 10, username: 'max.mustermann', email: 'max@example.com', authSource: 'local');
        $enqueuedMails = [];
        $recordedAudits = [];
        $storedTokens = [];

        $service = $this->buildService(
            user: $user,
            enqueuedMails: $enqueuedMails,
            recordedAudits: $recordedAudits,
            storedTokens: $storedTokens
        );

        $rawToken = $service->sendResetMail(
            userId:      10,
            actorUserId: 1, // Admin
            ipAddress:   '192.168.1.50',
            userAgent:   'PHPUnit'
        );

        $this->assertSame(64, strlen($rawToken), 'Token muss 64 Zeichen Hexadezimal sein');
        $this->assertTrue((bool) ctype_xdigit($rawToken), 'Token muss rein hexadezimal sein');

        // Prüfen, dass Hash gespeichert wurde
        $tokenHash = hash('sha256', $rawToken);
        $this->assertCount(1, $storedTokens, 'Genau ein Reset-Token muss angelegt worden sein');
        $this->assertSame($tokenHash, $storedTokens[0]['token_hash'], 'Gespeichertes Token muss SHA-256 Hash sein');
        $this->assertSame(10, $storedTokens[0]['user_id'], 'Token muss Benutzer 10 zugeordnet sein');
        $this->assertSame(1, $storedTokens[0]['created_by_user_id'], 'Ersteller muss Admin 1 sein');

        // Prüfen, dass Mail enqueued wurde
        $this->assertCount(1, $enqueuedMails, 'Genau eine E-Mail muss in der Queue sein');
        $mail = $enqueuedMails[0];
        $this->assertSame('max@example.com', $mail->recipientEmail, 'Empfänger-E-Mail muss stimmen');
        $this->assertSame('Max Mustermann', $mail->recipientName, 'Empfänger-Name muss stimmen');
        $this->assertSame('[ServiceAnker] Zurücksetzen deines Kennworts', $mail->subject, 'Betreff muss stimmen');
        $this->assertSame('auth.password_reset', $mail->eventName, 'Event-Name muss auth.password_reset sein');
        $this->assertStringContains('/password-reset/' . $rawToken, $mail->bodyText, 'E-Mail-Text muss Reset-Link enthalten');

        // Prüfen, dass Audit-Log erfasst wurde
        $this->assertCount(1, $recordedAudits, 'Genau ein Audit-Log muss erfasst worden sein');
        $audit = $recordedAudits[0];
        $this->assertSame('user', $audit->entityType, 'Entity-Typ muss user sein');
        $this->assertSame(10, $audit->entityId, 'Entity-ID muss 10 sein');
        $this->assertSame('password_reset_mail_sent', $audit->action, 'Aktion muss password_reset_mail_sent sein');
        $this->assertSame(1, $audit->actorUserId, 'Actor-ID muss 1 sein');
    }

    private function testSendResetMailRejectsLdapUser(): void
    {
        $ldapUser = $this->createTestUser(id: 11, username: 'ldap.user', email: 'ldap@company.com', authSource: 'ldap');
        $service = $this->buildService(user: $ldapUser);

        $threw = false;
        try {
            $service->sendResetMail(11, 1);
        } catch (ValidationException $e) {
            $threw = true;
            $this->assertStringContains('LDAP', $e->getMessage(), 'Fehlermeldung muss LDAP erwähnen');
        }

        $this->assertTrue($threw, 'sendResetMail muss bei LDAP-Benutzern eine ValidationException werfen');
    }

    private function testSendResetMailRejectsInactiveUser(): void
    {
        $inactiveUser = $this->createTestUser(id: 12, username: 'inactive.user', email: 'inactive@example.com', isActive: false);
        $service = $this->buildService(user: $inactiveUser);

        $threw = false;
        try {
            $service->sendResetMail(12, 1);
        } catch (ValidationException $e) {
            $threw = true;
            $this->assertStringContains('deaktiviert', $e->getMessage(), 'Fehlermeldung muss Deaktivierung erwähnen');
        }

        $this->assertTrue($threw, 'sendResetMail muss bei inaktiven Benutzern eine ValidationException werfen');
    }

    private function testSendResetMailRejectsUserWithoutEmail(): void
    {
        $noEmailUser = $this->createTestUser(id: 13, username: 'no.email', email: '', authSource: 'local');
        $service = $this->buildService(user: $noEmailUser);

        $threw = false;
        try {
            $service->sendResetMail(13, 1);
        } catch (ValidationException $e) {
            $threw = true;
            $this->assertStringContains('E-Mail', $e->getMessage(), 'Fehlermeldung muss ungültige E-Mail erwähnen');
        }

        $this->assertTrue($threw, 'sendResetMail muss bei fehlender E-Mail eine ValidationException werfen');
    }

    private function testSendResetMailInvalidatesPreviousUnusedTokens(): void
    {
        $user = $this->createTestUser(id: 10, username: 'max.mustermann', email: 'max@example.com');
        $storedTokens = [];
        $service = $this->buildService(user: $user, storedTokens: $storedTokens);

        $rawToken1 = $service->sendResetMail(10, 1);
        $this->assertNull($storedTokens[0]['used_at'], 'Erstes Token muss zunächst unbenutzt sein');

        $rawToken2 = $service->sendResetMail(10, 1);
        $this->assertNotNull($storedTokens[0]['used_at'], 'Vorheriges Token muss durch neuen Request invalidiert worden sein');
        $this->assertNull($storedTokens[1]['used_at'], 'Zweites Token muss aktiv sein');
    }

    private function testVerifyTokenSucceedsForValidToken(): void
    {
        $user = $this->createTestUser(id: 10, username: 'max.mustermann', email: 'max@example.com');
        $storedTokens = [];
        $service = $this->buildService(user: $user, storedTokens: $storedTokens);

        $rawToken = $service->sendResetMail(10, 1);
        $verified = $service->verifyToken($rawToken);

        $this->assertSame(10, $verified['user']->id, 'Benutzer muss mit ID 10 zurückgegeben werden');
        $this->assertSame('max.mustermann', $verified['user']->username, 'Benutzername muss übereinstimmen');
        $this->assertSame(hash('sha256', $rawToken), $verified['reset']->tokenHash, 'TokenHash muss übereinstimmen');
    }

    private function testVerifyTokenRejectsExpiredToken(): void
    {
        $user = $this->createTestUser(id: 10, username: 'max.mustermann', email: 'max@example.com');
        $storedTokens = [];
        $service = $this->buildService(user: $user, storedTokens: $storedTokens);

        $rawToken = $service->sendResetMail(10, 1);

        // Zeit um 25 Stunden in die Zukunft vorstellen
        $this->currentTime = $this->currentTime->modify('+25 hours');

        $threw = false;
        try {
            $service->verifyToken($rawToken);
        } catch (ValidationException $e) {
            $threw = true;
            $this->assertStringContains('abgelaufen', $e->getMessage(), 'Fehlermeldung muss Ablauf erwähnen');
        }

        $this->assertTrue($threw, 'verifyToken muss bei abgelaufenem Token eine ValidationException werfen');
        // Zeit zurücksetzen
        $this->currentTime = $this->currentTime->modify('-25 hours');
    }

    private function testVerifyTokenRejectsUsedToken(): void
    {
        $user = $this->createTestUser(id: 10, username: 'max.mustermann', email: 'max@example.com');
        $storedTokens = [];
        $service = $this->buildService(user: $user, storedTokens: $storedTokens);

        $rawToken = $service->sendResetMail(10, 1);
        $storedTokens[0]['used_at'] = $this->currentTime->format('Y-m-d H:i:s');

        $threw = false;
        try {
            $service->verifyToken($rawToken);
        } catch (ValidationException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'verifyToken muss bei bereits benutztem Token fehlschlagen');
    }

    private function testVerifyTokenRejectsMalformedToken(): void
    {
        $user = $this->createTestUser(id: 10, username: 'max.mustermann', email: 'max@example.com');
        $service = $this->buildService(user: $user);

        $threw = false;
        try {
            $service->verifyToken('not-a-valid-token');
        } catch (ValidationException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'verifyToken muss bei nicht-hexadezimalem String abbrechen');
    }

    private function testResetPasswordValidatesPasswordLengthAndConfirmation(): void
    {
        $user = $this->createTestUser(id: 10, username: 'max.mustermann', email: 'max@example.com');
        $service = $this->buildService(user: $user);
        $rawToken = $service->sendResetMail(10, 1);

        // 1. Zu kurz
        $threwShort = false;
        try {
            $service->resetPassword($rawToken, 'short', 'short');
        } catch (ValidationException $e) {
            $threwShort = true;
            $this->assertStringContains('8 Zeichen', $e->getMessage());
        }
        $this->assertTrue($threwShort, 'Passwort unter 8 Zeichen muss abgelehnt werden');

        // 2. Ungleiche Wiederholung
        $threwMismatch = false;
        try {
            $service->resetPassword($rawToken, 'Password123!', 'PasswordDifferent!');
        } catch (ValidationException $e) {
            $threwMismatch = true;
            $this->assertStringContains('stimmen nicht überein', $e->getMessage());
        }
        $this->assertTrue($threwMismatch, 'Nicht übereinstimmende Kennwörter müssen abgelehnt werden');
    }

    private function testResetPasswordSuccessfullyUpdatesPasswordAndClearsLockout(): void
    {
        $user = $this->createTestUser(
            id: 10,
            username: 'max.mustermann',
            email: 'max@example.com',
            failedAttempts: 4,
            lockedUntil: $this->currentTime->modify('+10 minutes'),
            mustChangePassword: true
        );

        $storedTokens = [];
        $recordedAudits = [];
        $updatedPassword = null;
        $clearedFailedAttempts = null;

        $service = $this->buildService(
            user: $user,
            storedTokens: $storedTokens,
            recordedAudits: $recordedAudits,
            updatedPasswordRef: $updatedPassword,
            clearedFailedAttemptsRef: $clearedFailedAttempts
        );

        $rawToken = $service->sendResetMail(10, 1);
        $updatedUser = $service->resetPassword(
            rawToken:             $rawToken,
            newPassword:          'BrandNewSecurePass2026!',
            passwordConfirmation: 'BrandNewSecurePass2026!',
            ipAddress:            '10.0.0.1',
            userAgent:            'Mozilla/5.0'
        );

        $this->assertNotNull($updatedPassword, 'Passwort muss im Repository aktualisiert worden sein');
        $this->assertTrue(password_verify('BrandNewSecurePass2026!', $updatedPassword), 'Passworthash muss validieren');
        $this->assertSame(0, $clearedFailedAttempts, 'Fehlversuche müssen auf 0 gesetzt worden sein');
        $this->assertNotNull($storedTokens[0]['used_at'], 'Token muss als verwendet markiert worden sein');

        // Prüfen, dass Audit-Log "password_reset_completed" erfasst wurde
        $lastAudit = end($recordedAudits);
        $this->assertSame('password_reset_completed', $lastAudit->action, 'Audit-Aktion muss password_reset_completed sein');
        $this->assertSame(10, $lastAudit->entityId, 'Audit muss Benutzer-ID 10 betreffen');
    }

    private function testSelfServiceResetTriggersResetSilentlyForLocalUser(): void
    {
        $user = $this->createTestUser(id: 15, username: 'selfservice.user', email: 'self@example.com');
        $enqueuedMails = [];
        $service = $this->buildService(user: $user, enqueuedMails: $enqueuedMails);

        $service->requestSelfServiceReset('selfservice.user', '10.0.0.2', 'Browser');
        $this->assertCount(1, $enqueuedMails, 'E-Mail muss bei gültigem Self-Service-User verschickt werden');
        $this->assertSame('self@example.com', $enqueuedMails[0]->recipientEmail);
    }

    private function testSelfServiceResetFailsSilentlyForUnknownOrLdapUser(): void
    {
        $ldapUser = $this->createTestUser(id: 16, username: 'ldap.silent', email: 'ldap@silent.com', authSource: 'ldap');
        $enqueuedMails = [];
        $service = $this->buildService(user: $ldapUser, enqueuedMails: $enqueuedMails);

        // 1. Unbekannter Benutzer
        $service->requestSelfServiceReset('unknown.user', '10.0.0.2', 'Browser');
        $this->assertCount(0, $enqueuedMails, 'Keine E-Mail bei unbekanntem Benutzer');

        // 2. LDAP-Benutzer (muss still ignoriert werden im Self-Service)
        $service->requestSelfServiceReset('ldap.silent', '10.0.0.2', 'Browser');
        $this->assertCount(0, $enqueuedMails, 'Keine E-Mail bei LDAP-Benutzer im Self-Service');
    }

    private function testAdminControllerTriggersPasswordReset(): void
    {
        $userRef = new \ReflectionClass(UserController::class);
        $this->assertTrue($userRef->hasMethod('sendPasswordResetMail'), 'UserController muss sendPasswordResetMail besitzen');

        $method = $userRef->getMethod('sendPasswordResetMail');
        $params = $method->getParameters();
        $this->assertCount(2, $params, 'sendPasswordResetMail muss 2 Parameter haben');
        $this->assertSame(Request::class, $params[0]->getType()?->getName());
        $this->assertSame('string', $params[1]->getType()?->getName());

        $resetCtrlRef = new \ReflectionClass(\App\Controllers\PasswordResetController::class);
        $this->assertTrue($resetCtrlRef->hasMethod('showForgotPassword'), 'PasswordResetController muss showForgotPassword besitzen');
        $this->assertTrue($resetCtrlRef->hasMethod('sendForgotPassword'), 'PasswordResetController muss sendForgotPassword besitzen');
        $this->assertTrue($resetCtrlRef->hasMethod('showResetPassword'), 'PasswordResetController muss showResetPassword besitzen');
        $this->assertTrue($resetCtrlRef->hasMethod('submitResetPassword'), 'PasswordResetController muss submitResetPassword besitzen');

        // Container-Auflösbarkeit testen
        $container = \App\Core\Container::getInstance();
        $container->instance(PDO::class, $this->mockPdo);
        $container->instance(ClockInterface::class, $this->clock);

        $service = $container->get(PasswordResetService::class);
        $this->assertTrue($service instanceof PasswordResetService, 'Container muss PasswordResetService auflösen');

        $controller = $container->get(\App\Controllers\PasswordResetController::class);
        $this->assertTrue($controller instanceof \App\Controllers\PasswordResetController, 'Container muss PasswordResetController auflösen');
    }

    // --- Hilfsmethoden für Mocks & Assertions ---

    private function buildService(
        ?User $user = null,
        array &$enqueuedMails = [],
        array &$recordedAudits = [],
        array &$storedTokens = [],
        ?string &$updatedPasswordRef = null,
        ?int &$clearedFailedAttemptsRef = null
    ): PasswordResetService {
        $userRepo = new class(
            $this->mockPdo,
            $user,
            $updatedPasswordRef,
            $clearedFailedAttemptsRef
        ) extends UserRepository {
            public function __construct(
                PDO $pdo,
                private ?User $user,
                private ?string &$updatedPasswordRef,
                private ?int &$clearedFailedAttemptsRef
            ) {
                parent::__construct($pdo);
            }

            public function findById(int $id): ?User {
                return ($this->user !== null && $this->user->id === $id) ? $this->user : null;
            }

            public function findByIdentifier(string $identifier): ?User {
                if ($this->user === null) return null;
                if ($this->user->username === $identifier || $this->user->email === $identifier) {
                    return $this->user;
                }
                return null;
            }

            public function updatePassword(
                int $userId,
                string $passwordHash,
                DateTimeImmutable $nowUtc,
                bool $mustChangePassword = false
            ): void {
                $this->updatedPasswordRef = $passwordHash;
                $this->clearedFailedAttemptsRef = 0;
            }
        };

        $tokenRepo = new class($this->mockPdo, $storedTokens) extends PasswordResetRepository {
            public function __construct(PDO $pdo, private array &$stored) {
                parent::__construct($pdo);
            }

            public function create(
                int $userId,
                string $tokenHash,
                DateTimeImmutable $expiresAt,
                ?int $createdByUserId = null,
                ?string $ipAddress = null,
                ?string $userAgent = null,
                ?DateTimeImmutable $createdAt = null
            ): int {
                $id = count($this->stored) + 1;
                $this->stored[] = [
                    'id'                 => $id,
                    'user_id'            => $userId,
                    'token_hash'         => $tokenHash,
                    'expires_at'         => $expiresAt,
                    'used_at'            => null,
                    'created_by_user_id' => $createdByUserId,
                    'ip_address'         => $ipAddress,
                    'user_agent'         => $userAgent,
                    'created_at'         => $createdAt ?? new DateTimeImmutable('now'),
                ];
                return $id;
            }

            public function findValidByTokenHash(string $tokenHash, DateTimeImmutable $nowUtc): ?PasswordReset {
                foreach ($this->stored as $item) {
                    if ($item['token_hash'] === $tokenHash) {
                        if ($item['used_at'] !== null) return null;
                        if ($item['expires_at'] <= $nowUtc) return null;
                        return new PasswordReset(
                            id:              $item['id'],
                            userId:          $item['user_id'],
                            tokenHash:       $item['token_hash'],
                            expiresAt:       $item['expires_at'],
                            usedAt:          $item['used_at'] !== null ? new DateTimeImmutable($item['used_at']) : null,
                            createdByUserId: $item['created_by_user_id'],
                            ipAddress:       $item['ip_address'],
                            userAgent:       $item['user_agent'],
                            createdAt:       $item['created_at'],
                        );
                    }
                }
                return null;
            }

            public function markAsUsed(int $id, DateTimeImmutable $nowUtc): void {
                foreach ($this->stored as &$item) {
                    if ($item['id'] === $id) {
                        $item['used_at'] = $nowUtc->format('Y-m-d H:i:s');
                        return;
                    }
                }
            }

            public function invalidatePendingForUser(int $userId, DateTimeImmutable $nowUtc): void {
                foreach ($this->stored as &$item) {
                    if ($item['user_id'] === $userId && $item['used_at'] === null) {
                        $item['used_at'] = $nowUtc->format('Y-m-d H:i:s');
                    }
                }
            }
        };

        $slaRepo = new class($this->mockPdo, $enqueuedMails) extends SlaRepository {
            public function __construct(PDO $pdo, private array &$enqueued) {
                parent::__construct($pdo);
            }

            public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int {
                $this->enqueued[] = $dto;
                return count($this->enqueued);
            }
        };

        $auditLogRepo = new class($this->mockPdo, $recordedAudits) extends AuditLogRepository {
            public function __construct(PDO $pdo, private array &$audits) {
                parent::__construct($pdo);
            }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int {
                $this->audits[] = $dto;
                return count($this->audits);
            }
        };

        $auditLogger = new AuditLoggerService($auditLogRepo, $this->clock);

        return new PasswordResetService(
            pdo:                     $this->mockPdo,
            userRepository:          $userRepo,
            passwordResetRepository: $tokenRepo,
            slaRepository:           $slaRepo,
            auditLogger:             $auditLogger,
            clock:                   $this->clock
        );
    }

    private function createTestUser(
        int $id,
        string $username,
        string $email,
        bool $isActive = true,
        string $authSource = 'local',
        int $failedAttempts = 0,
        ?DateTimeImmutable $lockedUntil = null,
        bool $mustChangePassword = false
    ): User {
        return new User(
            id:                  $id,
            roleId:              1,
            role:                UserRole::REQUESTER,
            roleName:            'Requester',
            username:            $username,
            email:               $email,
            passwordHash:        password_hash('OldPassword123!', PASSWORD_BCRYPT),
            firstName:           'Max',
            lastName:            'Mustermann',
            department:          'IT',
            phone:               '12345',
            isActive:            $isActive,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: $failedAttempts,
            lockedUntil:         $lockedUntil,
            lastLoginAt:         null,
            createdAt:           $this->currentTime,
            updatedAt:           $this->currentTime,
            authSource:          $authSource,
            mustChangePassword:  $mustChangePassword
        );
    }

    private function createMockUserRepo(User $user): UserRepository
    {
        return new class($this->mockPdo, $user) extends UserRepository {
            public function __construct(PDO $pdo, private User $targetUser) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?User {
                return $this->targetUser->id === $id ? $this->targetUser : null;
            }
        };
    }

    private function createMockRoleRepo(): RoleRepository
    {
        return new class($this->mockPdo) extends RoleRepository {
            public function __construct(PDO $pdo) {
                parent::__construct($pdo);
            }
        };
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new \RuntimeException(
                "Assertion failed: {$message}. Expected: " . var_export($expected, true) . ", got: " . var_export($actual, true)
            );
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

    private function assertNull(mixed $value, string $message = ''): void
    {
        $this->assertSame(null, $value, $message);
    }

    private function assertNotNull(mixed $value, string $message = ''): void
    {
        $this->assertions++;
        if ($value === null) {
            throw new \RuntimeException("Assertion failed: {$message}. Expected not null, got null");
        }
    }

    private function assertCount(int $expectedCount, array $array, string $message = ''): void
    {
        $this->assertSame($expectedCount, count($array), $message);
    }

    private function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new \RuntimeException(
                "Assertion failed: {$message}. String '{$haystack}' does not contain '{$needle}'."
            );
        }
    }
}
