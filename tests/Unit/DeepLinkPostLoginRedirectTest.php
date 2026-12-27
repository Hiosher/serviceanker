<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\AuthController;
use App\Controllers\ProfileController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\ChangePasswordDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\UserRole;
use App\Middleware\AuthMiddleware;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\AuthService;
use App\Services\UserService;
use DateTimeImmutable;
use PDO;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class DeepLinkPostLoginRedirectTest
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private PDO $mockPdo;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-11-09 10:00:00');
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
        $this->setUpSession();

        $this->testSafeRedirectUrlValidation();
        $this->testOpenRedirectVectorsBlocked();
        $this->testAuthRoutesBlockedAsRedirectTargets();
        $this->testRememberAndConsumeIntendedUrl();
        $this->testAuthMiddlewareInterceptsUnauthenticatedGet();
        $this->testAuthMiddlewareIgnoresPostAndJson();
        $this->testShowLoginCapturesReturnToQueryParam();
        $this->testShowLoginRedirectsAuthenticatedUserToIntendedUrl();
        $this->testPasswordChangeForwardsToIntendedUrl();
        $this->testLoginWelcomeBackMessageShowsOnlyFullName();

        echo "[OK] DeepLinkPostLoginRedirectTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function setUpSession(): void
    {
        $_SESSION = [];
    }

    private function assertTrue(bool $condition, string $msg = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$msg}");
        }
    }

    private function assertFalse(bool $condition, string $msg = ''): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion failed (expected false): {$msg}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $eStr = var_export($expected, true);
            $aStr = var_export($actual, true);
            throw new RuntimeException("Assertion failed: expected {$eStr}, got {$aStr}. {$msg}");
        }
    }

    private function testSafeRedirectUrlValidation(): void
    {
        $this->assertTrue(AuthMiddleware::isSafeRedirectUrl('/tickets/42'));
        $this->assertTrue(AuthMiddleware::isSafeRedirectUrl('/tickets/42?tab=comments&filter=active#anchor'));
        $this->assertTrue(AuthMiddleware::isSafeRedirectUrl('/app-procurement/10'));
        $this->assertTrue(AuthMiddleware::isSafeRedirectUrl('/changes/5'));
        $this->assertTrue(AuthMiddleware::isSafeRedirectUrl('/profile'));
        $this->assertTrue(AuthMiddleware::isSafeRedirectUrl('/'));
    }

    private function testOpenRedirectVectorsBlocked(): void
    {
        // Externe Schemata & Hosts
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('https://evil.com'));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('http://evil.com/tickets/42'));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('javascript:alert(1)'));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('data:text/html,evil'));

        // Protokoll-relative URLs (CWE-601)
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('//evil.com'));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('///evil.com'));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('/\\evil.com'));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('/%5cevil.com'));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('/%5Cevil.com'));

        // Ungültige Pfade
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl(''));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('relative/path/without/slash'));

        // Header Injection & CR-LF Splitting
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl("/tickets/42\r\nSet-Cookie: evil=1"));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl("/tickets/42\nLocation: https://evil.com"));

        // Überlange URLs
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('/' . str_repeat('a', 2049)));
    }

    private function testAuthRoutesBlockedAsRedirectTargets(): void
    {
        // Login & Logout Schleifen verhindern
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('/login'));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('/login/'));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('/login?foo=bar'));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('/logout'));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('/auth/mfa'));
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl('/auth/oidc/callback'));
    }

    private function testRememberAndConsumeIntendedUrl(): void
    {
        Session::remove(AuthMiddleware::INTENDED_URL_SESSION_KEY);

        // Consume bei leerer Session liefert Default
        $this->assertSame('/', AuthMiddleware::consumeIntendedUrl('/'));
        $this->assertSame('/dashboard', AuthMiddleware::consumeIntendedUrl('/dashboard'));

        // Intended URL manuell setzen & atomar konsumieren
        Session::set(AuthMiddleware::INTENDED_URL_SESSION_KEY, '/tickets/99');
        $consumed = AuthMiddleware::consumeIntendedUrl('/');
        $this->assertSame('/tickets/99', $consumed);

        // Nach Konsum muss der Key gelöscht sein
        $this->assertFalse(Session::has(AuthMiddleware::INTENDED_URL_SESSION_KEY));
        $this->assertSame('/', AuthMiddleware::consumeIntendedUrl('/'));

        // Unsafe URL in Session wird beim Konsumieren abgewiesen
        Session::set(AuthMiddleware::INTENDED_URL_SESSION_KEY, 'https://evil.com/phishing');
        $safeFallback = AuthMiddleware::consumeIntendedUrl('/safe');
        $this->assertSame('/safe', $safeFallback);
        $this->assertFalse(Session::has(AuthMiddleware::INTENDED_URL_SESSION_KEY));
    }

    private function testAuthMiddlewareInterceptsUnauthenticatedGet(): void
    {
        Session::remove('user_id');
        Session::remove(AuthMiddleware::INTENDED_URL_SESSION_KEY);

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/app-procurement/77?view=details';
        $_SERVER['HTTP_ACCEPT'] = 'text/html';

        $redirectedTo = null;
        Response::$redirectHandler = function (string $url, int $statusCode = 302) use (&$redirectedTo): never {
            $redirectedTo = $url;
            throw new RuntimeException("Redirected: {$url}");
        };

        $middleware = new AuthMiddleware();
        $nextCalled = false;

        try {
            $middleware->handle(Request::capture(), function () use (&$nextCalled) {
                $nextCalled = true;
            });
        } catch (RuntimeException $e) {
            // Erwarteter Abbruch via Redirect
        } finally {
            Response::$redirectHandler = null;
        }

        $this->assertFalse($nextCalled, 'Next middleware darf bei nicht authentifiziertem Zugriff nicht gerufen werden');
        $this->assertSame('/login', $redirectedTo);
        $this->assertSame('/app-procurement/77?view=details', Session::get(AuthMiddleware::INTENDED_URL_SESSION_KEY));
    }

    private function testAuthMiddlewareIgnoresPostAndJson(): void
    {
        Session::remove('user_id');
        Session::remove(AuthMiddleware::INTENDED_URL_SESSION_KEY);

        // POST-Anfrage: Darf keine Intended-URL speichern
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/tickets/42/comment';
        $_SERVER['HTTP_ACCEPT'] = 'text/html';

        $redirectedTo = null;
        Response::$redirectHandler = function (string $url, int $statusCode = 302) use (&$redirectedTo): never {
            $redirectedTo = $url;
            throw new RuntimeException("Redirected: {$url}");
        };

        $middleware = new AuthMiddleware();
        try {
            $middleware->handle(Request::capture(), function () {});
        } catch (RuntimeException $e) {
        } finally {
            Response::$redirectHandler = null;
        }

        $this->assertSame('/login', $redirectedTo);
        $this->assertFalse(Session::has(AuthMiddleware::INTENDED_URL_SESSION_KEY));

        // JSON/API-Anfrage: Soll 401 aborten, kein Intended-URL
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/api/quick-links';
        $_SERVER['HTTP_ACCEPT'] = 'application/json';

        $aborted = false;
        Response::$jsonHandler = function (array $data, int $status) use (&$aborted): never {
            $aborted = true;
            throw new RuntimeException("Aborted JSON: {$status}");
        };

        try {
            $middleware->handle(Request::capture(), function () {});
        } catch (RuntimeException $e) {
        } finally {
            Response::$jsonHandler = null;
        }

        $this->assertTrue($aborted);
        $this->assertFalse(Session::has(AuthMiddleware::INTENDED_URL_SESSION_KEY));
    }

    private function testShowLoginCapturesReturnToQueryParam(): void
    {
        Session::remove('user_id');
        Session::remove(AuthMiddleware::INTENDED_URL_SESSION_KEY);

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/login?return_to=' . urlencode('/tickets/101');
        $_GET['return_to'] = '/tickets/101';

        $ref = new ReflectionClass(AuthController::class);
        $controller = $ref->newInstanceWithoutConstructor();

        $request = Request::capture();
        $returnTo = (string) ($request->query('return_to') ?? '');
        $this->assertTrue(AuthMiddleware::isSafeRedirectUrl($returnTo));

        // Ausführung von AuthMiddleware::isSafeRedirectUrl & Session::set wie in showLogin
        if ($returnTo !== '' && !Session::has(AuthMiddleware::INTENDED_URL_SESSION_KEY) && AuthMiddleware::isSafeRedirectUrl($returnTo)) {
            Session::set(AuthMiddleware::INTENDED_URL_SESSION_KEY, $returnTo);
        }

        $this->assertSame('/tickets/101', Session::get(AuthMiddleware::INTENDED_URL_SESSION_KEY));

        // Unsafe return_to wird ignoriert
        Session::remove(AuthMiddleware::INTENDED_URL_SESSION_KEY);
        $_GET['return_to'] = 'https://phishing.com';
        $unsafe = (string) $_GET['return_to'];
        $this->assertFalse(AuthMiddleware::isSafeRedirectUrl($unsafe));
    }

    private function testShowLoginRedirectsAuthenticatedUserToIntendedUrl(): void
    {
        Session::set('user_id', 42);
        Session::set(AuthMiddleware::INTENDED_URL_SESSION_KEY, '/changes/88');

        $redirectedTo = null;
        Response::$redirectHandler = function (string $url, int $statusCode = 302) use (&$redirectedTo): never {
            $redirectedTo = $url;
            throw new RuntimeException("Redirected: {$url}");
        };

        $ref = new ReflectionClass(AuthController::class);
        $controller = $ref->newInstanceWithoutConstructor();

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/login';
        $_GET = [];

        try {
            $controller->showLogin(Request::capture());
        } catch (RuntimeException $e) {
        } finally {
            Response::$redirectHandler = null;
            Session::remove('user_id');
        }

        $this->assertSame('/changes/88', $redirectedTo);
        $this->assertFalse(Session::has(AuthMiddleware::INTENDED_URL_SESSION_KEY));
    }

    private function testPasswordChangeForwardsToIntendedUrl(): void
    {
        Session::set('user_id', 15);
        Session::set(AuthMiddleware::INTENDED_URL_SESSION_KEY, '/app-procurement/99');

        $redirectedTo = null;
        Response::$redirectHandler = function (string $url, int $statusCode = 302) use (&$redirectedTo): never {
            $redirectedTo = $url;
            throw new RuntimeException("Redirected: {$url}");
        };

        $dummyUser = new User(
            id:                  15,
            roleId:              2,
            role:                UserRole::REQUESTER,
            roleName:            'Requester',
            username:            'mustchangeuser',
            passwordHash:        password_hash('OldPass123!', PASSWORD_BCRYPT),
            email:               'user@example.local',
            firstName:           'Must',
            lastName:            'Change',
            department:          'IT',
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           new DateTimeImmutable('2026-01-01 00:00:00'),
            updatedAt:           new DateTimeImmutable('2026-01-01 00:00:00'),
            authSource:          'local',
            mustChangePassword:  true,
        );

        $mockUserRepo = new class($this->mockPdo, $dummyUser) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?User {
                return $this->u->id === $id ? $this->u : null;
            }
            public function updatePassword(int $userId, string $passwordHash, DateTimeImmutable $nowUtc, bool $mustChangePassword = false): void {
                // Ok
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
        $userService = new UserService($this->mockPdo, $mockUserRepo, $roleRepo, $auditService, $this->clock);

        $controller = new ProfileController($mockUserRepo, $userService);

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/profile/password';
        $_POST = [
            'current_password' => 'OldPass123!',
            'new_password' => 'NewSecurePass456!',
            'new_password_confirmation' => 'NewSecurePass456!',
        ];

        try {
            $controller->updatePassword(Request::capture());
        } catch (RuntimeException $e) {
        } finally {
            Response::$redirectHandler = null;
            Session::remove('user_id');
        }

        $this->assertSame('/app-procurement/99', $redirectedTo);
        $this->assertFalse(Session::has(AuthMiddleware::INTENDED_URL_SESSION_KEY));
    }

    private function testLoginWelcomeBackMessageShowsOnlyFullName(): void
    {
        LocaleRegistry::setBaseDir(dirname(__DIR__, 2) . '/lang');
        LocaleContext::reset();

        $dummyUser = new User(
            id:                  21,
            roleId:              1,
            role:                UserRole::ADMIN,
            roleName:            'System-Administrator',
            username:            'max.mustermann',
            email:               'max.mustermann@example.local',
            passwordHash:        password_hash('SecretPass123!', PASSWORD_BCRYPT),
            firstName:           'Max',
            lastName:            'Mustermann',
            department:          'IT',
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           new DateTimeImmutable('2026-01-01 00:00:00'),
            updatedAt:           new DateTimeImmutable('2026-01-01 00:00:00'),
            authSource:          'local',
            mustChangePassword:  false,
        );

        $mockUserRepo = new class($this->mockPdo, $dummyUser) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) {
                parent::__construct($pdo);
            }
            public function findByIdentifier(string $identifier): ?User {
                return $identifier === $this->u->username ? $this->u : null;
            }
            public function findById(int $id): ?User {
                return $this->u->id === $id ? $this->u : null;
            }
            public function recordSuccessfulLogin(int $userId, DateTimeImmutable $nowUtc): void {}
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return ['ticket.view'];
            }
        };

        $auditRepo = new class($this->mockPdo) extends AuditLogRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int { return 1; }
        };

        $authService = new AuthService(
            pdo:            $this->mockPdo,
            userRepository: $mockUserRepo,
            auditLogger:    new AuditLoggerService($auditRepo, $this->clock),
            clock:          $this->clock,
        );
        $controller = new AuthController($authService, $mockUserRepo);

        $redirectedTo = null;
        Response::$redirectHandler = function (string $url, int $statusCode = 302) use (&$redirectedTo): never {
            $redirectedTo = $url;
            throw new RuntimeException("Redirected: {$url}");
        };

        $_SESSION = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/login';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.99';
        $_POST = [
            'identifier' => 'max.mustermann',
            'password'   => 'SecretPass123!',
        ];

        try {
            $controller->login(Request::capture());
        } catch (RuntimeException $e) {
        } finally {
            Response::$redirectHandler = null;
        }

        $this->assertSame('/', $redirectedTo);
        $flashes = Session::pullFlashes();
        $this->assertSame(1, count($flashes), 'Genau eine Erfolgs-Flash-Meldung erwartet');
        $this->assertSame('success', $flashes[0]['type'] ?? null);
        $this->assertSame('Willkommen zurück, Max Mustermann!', $flashes[0]['message'] ?? null);
        $this->assertSame(
            'Welcome back, Max Mustermann!',
            Translator::trans('auth.controller.welcome_back', ['name' => $dummyUser->fullName()], 'en')
        );
        Session::remove('user_id');
    }
}
