<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\DemoMode;
use App\Core\Request;
use App\Core\Session;
use App\Core\UrlSafetyValidator;
use App\DTOs\DemoLoginRequestDto;
use App\Exceptions\ValidationException;
use App\Middleware\CsrfMiddleware;
use App\Middleware\DemoModeRestrictionMiddleware;
use App\Middleware\RevisorReadOnlyMiddleware;
use App\Repositories\AuditLogRepository;
use App\Repositories\UserRepository;
use App\Services\DatabaseGrantGeneratorService;
use App\Services\DatabaseMigrationService;
use App\Services\DemoModeService;
use App\Services\MaintenanceModeService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class MockDemoStmt extends PDOStatement
{
    private int $index = 0;

    /**
     * @param list<array<string, mixed>> $rows
     * @param ?callable(array<mixed>): list<array<string, mixed>> $onExecute
     */
    public function __construct(
        private array $rows = [],
        private readonly mixed $onExecute = null,
    ) {}

    public function execute(?array $params = null): bool
    {
        $this->index = 0;
        if ($this->onExecute !== null) {
            $this->rows = ($this->onExecute)($params ?? []);
        }
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (!isset($this->rows[$this->index])) {
            return false;
        }
        return $this->rows[$this->index++];
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode === PDO::FETCH_COLUMN) {
            $colIdx = (int) ($args[0] ?? 0);
            return array_values(array_map(
                static fn(array $r): mixed => array_values($r)[$colIdx] ?? null,
                $this->rows
            ));
        }
        return $this->rows;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        $row = $this->fetch();
        if (!is_array($row)) {
            return false;
        }
        return array_values($row)[$column] ?? false;
    }

    public function rowCount(): int
    {
        return count($this->rows);
    }
}

final class MockDemoPdo extends PDO
{
    private bool $inTx = false;

    /** @var array<string, array<string, mixed>> */
    public array $users = [];

    /** @var array<int, list<string>> */
    public array $rolePermissions = [];

    /** @var list<array<string, mixed>> */
    public array $auditLogs = [];

    public function __construct() {}

    public function beginTransaction(): bool
    {
        $this->inTx = true;
        return true;
    }

    public function commit(): bool
    {
        $this->inTx = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->inTx = false;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->inTx;
    }

    public function lastInsertId(?string $name = null): string
    {
        return (string) count($this->auditLogs);
    }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_DRIVER_NAME) {
            return 'mysql';
        }
        return null;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $self = $this;
        $normalized = strtolower(str_replace('`', '', preg_replace('/\s+/', ' ', trim($query)) ?? ''));

        if (str_contains($normalized, 'from users u') && str_contains($normalized, 'u.username =')) {
            return new MockDemoStmt([], static function (array $params) use ($self): array {
                $username = (string) ($params[':username'] ?? $params['username'] ?? '');
                if (isset($self->users[$username])) {
                    return [$self->users[$username]];
                }
                return [];
            });
        }

        if (str_contains($normalized, 'from permissions p') && str_contains($normalized, 'role_permissions')) {
            return new MockDemoStmt([], static function (array $params) use ($self): array {
                $roleId = (int) ($params[':role_id'] ?? $params['role_id'] ?? 0);
                $slugs = $self->rolePermissions[$roleId] ?? [];
                return array_map(static fn(string $s): array => ['slug' => $s], $slugs);
            });
        }

        if (str_starts_with($normalized, 'insert into audit_logs')) {
            return new MockDemoStmt([], static function (array $params) use ($self): array {
                $self->auditLogs[] = $params;
                return [];
            });
        }

        return new MockDemoStmt([]);
    }
}

final class DemoModeTest
{
    private int $assertions = 0;

    /** @var array<string, string|false> */
    private array $savedEnv = [];

    private const MANAGED_ENV_KEYS = [
        'APP_ENV',
        'APP_DEMO_MODE',
        'DEMO_RESET_TOKEN',
        'DEMO_RESET_SCHEDULE_LABEL',
        'APP_HOMEPAGE_URL',
        'APP_IMPRINT_URL',
        'APP_PRIVACY_URL',
        'DB_HOST',
        'DB_DATABASE',
        'DB_USERNAME',
        'DB_MIGRATION_USERNAME',
        'DB_AUDIT_READONLY_USERNAME',
    ];

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-073 (Öffentlicher Demo-Modus, Schutzsperren & Footer-Links)...\n";

        $this->saveEnv();
        try {
            $this->testFailClosedWhenDisabled();
            $this->testResetTokenValidation();
            $this->testOutboundAndSystemGuardsInDemoMode();
            $this->testProtectedDemoAccounts();
            $this->testProtectedDemoRolesAndForbiddenAuditIpPermission();
            $this->testDatabaseMetadataRedactionInDemoMode();
            $this->testFooterAndPortalUrlHelpers();
            $this->testDemoRoleAuthenticationAndAuditTrail();
            $this->testMiddlewareDemoExceptions();
            $this->testIntegrationWebhookDirectoryRestrictions();
        } finally {
            $this->restoreEnv();
        }

        echo "✅ [OK] DemoModeTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function testFailClosedWhenDisabled(): void
    {
        $this->setEnv('APP_DEMO_MODE', 'false');
        $this->setEnv('DEMO_RESET_TOKEN', str_repeat('a', 40));

        $this->assertFalse(DemoMode::isEnabled(), 'DemoMode ist bei APP_DEMO_MODE=false deaktiviert');
        $this->assertFalse(DemoMode::verifyResetToken(str_repeat('a', 40)), 'Reset-Token wird bei deaktiviertem Demo-Modus strikt abgelehnt');

        $pdo = new MockDemoPdo();
        $service = $this->createService($pdo);

        $threwLogin = false;
        try {
            $service->authenticateDemoRole(new DemoLoginRequestDto('agent', null, '127.0.0.1', 'phpunit'));
        } catch (ValidationException) {
            $threwLogin = true;
        }
        $this->assertTrue($threwLogin, 'authenticateDemoRole lehnt Anfragen ab, wenn APP_DEMO_MODE=false');

        $threwReset = false;
        try {
            $service->resetDemoInstance('test');
        } catch (ValidationException) {
            $threwReset = true;
        }
        $this->assertTrue($threwReset, 'resetDemoInstance bricht fail-closed ab, wenn APP_DEMO_MODE=false');

        // Normaler Outbound-Check bleibt bei APP_DEMO_MODE=false funktionsfähig
        $validated = UrlSafetyValidator::assertSafeOutgoingUrl('https://example.org/webhook', resolveDns: false);
        $this->assertSame('example.org', $validated['host'], 'UrlSafetyValidator bleibt im Normalbetrieb aktiv');
    }

    private function testResetTokenValidation(): void
    {
        $this->setEnv('APP_DEMO_MODE', 'true');

        // Zu kurzes Token (< 32 Zeichen) wird abgelehnt
        $this->setEnv('DEMO_RESET_TOKEN', 'short-token-123');
        $this->assertFalse(DemoMode::isResetTokenConfigured(), 'Kurze Reset-Tokens (<32 Zeichen) gelten als nicht konfiguriert');
        $this->assertFalse(DemoMode::verifyResetToken('short-token-123'), 'Kurzes Reset-Token wird nicht akzeptiert');

        // Starkes Token (>= 32 Zeichen)
        $strongToken = '0123456789abcdef0123456789abcdef01234567';
        $this->setEnv('DEMO_RESET_TOKEN', $strongToken);
        $this->assertTrue(DemoMode::isResetTokenConfigured(), 'Starkes Reset-Token (>=32 Zeichen) wird erkannt');
        $this->assertTrue(DemoMode::verifyResetToken($strongToken), 'Passendes Reset-Token wird akzeptiert');
        $this->assertFalse(DemoMode::verifyResetToken('wrong-' . $strongToken), 'Falsches Reset-Token wird abgelehnt');
        $this->assertFalse(DemoMode::verifyResetToken(''), 'Leeres Reset-Token wird abgelehnt');
    }

    private function testOutboundAndSystemGuardsInDemoMode(): void
    {
        $this->setEnv('APP_DEMO_MODE', 'true');
        $this->assertTrue(DemoMode::isEnabled(), 'DemoMode ist bei APP_DEMO_MODE=true aktiv');

        // Outbound URL & Host Guards
        $urlBlocked = false;
        try {
            UrlSafetyValidator::assertSafeOutgoingUrl('https://example.org/hook', resolveDns: false);
        } catch (ValidationException) {
            $urlBlocked = true;
        }
        $this->assertTrue($urlBlocked, 'UrlSafetyValidator::assertSafeOutgoingUrl blockiert im Demo-Modus');

        $hostBlocked = false;
        try {
            UrlSafetyValidator::assertSafeHost('smtp.example.org');
        } catch (ValidationException) {
            $hostBlocked = true;
        }
        $this->assertTrue($hostBlocked, 'UrlSafetyValidator::assertSafeHost blockiert im Demo-Modus');

        // Wartungsmodus-Sperre
        $pdo = new MockDemoPdo();
        $maintService = new MaintenanceModeService($pdo, null, sys_get_temp_dir());

        $maintEnableBlocked = false;
        try {
            $maintService->enable(1, 'Admin', 'Test');
        } catch (ValidationException) {
            $maintEnableBlocked = true;
        }
        $this->assertTrue($maintEnableBlocked, 'MaintenanceModeService::enable ist im Demo-Modus gesperrt');

        $maintDisableBlocked = false;
        try {
            $maintService->disable(1);
        } catch (ValidationException) {
            $maintDisableBlocked = true;
        }
        $this->assertTrue($maintDisableBlocked, 'MaintenanceModeService::disable ist im Demo-Modus gesperrt');

        // Live-DB-Migration-Sperre
        $dbMigService = new DatabaseMigrationService(null, sys_get_temp_dir());
        $testConnRes = $dbMigService->testConnection(['driver' => 'mysql', 'host' => '127.0.0.1']);
        $this->assertFalse($testConnRes['success'], 'DatabaseMigrationService::testConnection gibt im Demo-Modus success=false zurück');

        $migSchemaBlocked = false;
        try {
            $dbMigService->migrateSchema(['driver' => 'mysql', 'host' => '127.0.0.1']);
        } catch (ValidationException) {
            $migSchemaBlocked = true;
        }
        $this->assertTrue($migSchemaBlocked, 'DatabaseMigrationService::migrateSchema ist im Demo-Modus gesperrt');

        $envWriteBlocked = false;
        try {
            $dbMigService->updateEnvFile(['driver' => 'mysql', 'host' => '127.0.0.1']);
        } catch (ValidationException) {
            $envWriteBlocked = true;
        }
        $this->assertTrue($envWriteBlocked, 'DatabaseMigrationService::updateEnvFile ist im Demo-Modus gesperrt');
    }

    private function testProtectedDemoAccounts(): void
    {
        $this->setEnv('APP_DEMO_MODE', 'true');

        $roles = DemoMode::demoRoleAccounts();
        $this->assertSame(6, count($roles), 'Genau 6 Demo-ITIL-Rollen verfügbar');

        foreach (['admin', 'admin2', 'teamlead', 'agent', 'approver', 'requester', 'revisor'] as $protected) {
            $this->assertTrue(DemoMode::isProtectedUsername($protected), "Konto '{$protected}' ist geschützt");
            $blocked = false;
            try {
                DemoMode::assertDemoAccountMutable($protected, 'die Kennwortänderung');
            } catch (ValidationException) {
                $blocked = true;
            }
            $this->assertTrue($blocked, "Änderungen am geschützten Demo-Konto '{$protected}' werden blockiert");
        }

        // Eigene Test-Benutzer innerhalb der Demo dürfen bearbeitet werden
        $this->assertFalse(DemoMode::isProtectedUsername('custom_tester'), 'Nicht-Seed-Konto ist nicht geschützt');
        DemoMode::assertDemoAccountMutable('custom_tester', 'die Bearbeitung');
        $this->assertions++;
    }

    private function testProtectedDemoRolesAndForbiddenAuditIpPermission(): void
    {
        // Im Normalbetrieb (APP_DEMO_MODE=false) sind Standard-Rollen und audit.view_ip nicht durch DemoMode blockiert
        $this->setEnv('APP_DEMO_MODE', 'false');
        $this->assertFalse(DemoMode::isPermissionForbiddenInDemo('audit.view_ip'), 'audit.view_ip ist außerhalb des Demo-Modus nicht verboten');
        $this->assertSame(['ticket.work', 'audit.view_ip'], DemoMode::filterRuntimePermissions(['ticket.work', 'audit.view_ip']), 'filterRuntimePermissions verändert Rechte außerhalb des Demo-Modus nicht');

        // Im Demo-Modus (APP_DEMO_MODE=true)
        $this->setEnv('APP_DEMO_MODE', 'true');

        // 1. Standard-/Systemrollen sind schreibgeschützt
        foreach (['admin', 'teamlead', 'agent', 'approver', 'requester', 'revisor'] as $sysSlug) {
            $this->assertTrue(DemoMode::isProtectedRole(true, $sysSlug), "Systemrolle '{$sysSlug}' ist geschützt");
            $blocked = false;
            try {
                DemoMode::assertDemoRoleMutable(true, $sysSlug, 'die Bearbeitung');
            } catch (ValidationException) {
                $blocked = true;
            }
            $this->assertTrue($blocked, "Änderungen an der Standard-Rolle '{$sysSlug}' werden im Demo-Modus blockiert");
        }

        // Eigene Custom-Rollen bleiben bearbeitbar
        $this->assertFalse(DemoMode::isProtectedRole(false, 'custom_facility'), 'Custom-Rolle ist nicht geschützt');
        DemoMode::assertDemoRoleMutable(false, 'custom_facility', 'die Bearbeitung');
        $this->assertions++;

        // 2. audit.view_ip ist im Demo-Modus strikt verboten
        $this->assertTrue(DemoMode::isPermissionForbiddenInDemo('audit.view_ip'), 'audit.view_ip ist im Demo-Modus verboten');
        $this->assertFalse(DemoMode::isPermissionForbiddenInDemo('audit.view'), 'audit.view bleibt im Demo-Modus erlaubt');

        $ipPermBlocked = false;
        try {
            DemoMode::assertPermissionAllowedInDemo('audit.view_ip');
        } catch (ValidationException) {
            $ipPermBlocked = true;
        }
        $this->assertTrue($ipPermBlocked, 'Vergabe von audit.view_ip wirft im Demo-Modus eine ValidationException');

        $filtered = DemoMode::filterRuntimePermissions(['audit.view', 'audit.view_ip', 'ticket.work']);
        $this->assertSame(['audit.view', 'ticket.work'], $filtered, 'filterRuntimePermissions entfernt audit.view_ip zuverlässig');

        // 3. Session::hasPermission('audit.view_ip') liefert im Demo-Modus selbst für Admin mit Recht in Session false
        Session::set('user_id', 1);
        Session::set('role_slug', 'admin');
        Session::set('permissions', ['audit.view', 'audit.view_ip']);
        $this->assertFalse(Session::hasPermission('audit.view_ip'), 'Session::hasPermission(audit.view_ip) ist im Demo-Modus immer false');
        $this->assertTrue(Session::hasPermission('audit.view'), 'Session::hasPermission(audit.view) bleibt für Admin true');
        Session::remove('user_id');
        Session::remove('role_slug');
        Session::remove('permissions');
    }

    private function testDatabaseMetadataRedactionInDemoMode(): void
    {
        $this->setEnv('APP_DEMO_MODE', 'true');
        $this->setEnv('DB_HOST', 'database-50123456.webspace-host.internal');
        $this->setEnv('DB_DATABASE', 'dbs99887766');
        $this->setEnv('DB_USERNAME', 'dbu11223344');
        $this->setEnv('DB_MIGRATION_USERNAME', 'dbu_mig_secret');
        $this->setEnv('DB_AUDIT_READONLY_USERNAME', 'dbu_aud_secret');

        $grantService = new DatabaseGrantGeneratorService();
        $hardening = $grantService->getHardeningStatus();
        $this->assertSame('serviceanker_demo', $hardening->database, 'Grant-Generator gibt im Demo-Modus neutralen DB-Namen zurück');
        $this->assertSame('serviceanker_demo_user', $hardening->runtimeUser, 'Grant-Generator gibt im Demo-Modus neutralen Runtime-User zurück');
        $this->assertSame('serviceanker_migrator', $hardening->migrationUser, 'Grant-Generator gibt im Demo-Modus neutralen Migrations-User zurück');
        $this->assertSame('serviceanker_auditor', $hardening->auditorUser, 'Grant-Generator gibt im Demo-Modus neutralen Auditor-User zurück');

        $verified = $grantService->verifyHardening();
        $this->assertSame('serviceanker_demo_user', $verified->runtimeUser, 'verifyHardening verbirgt echten DB-User im Demo-Modus');
        $this->assertSame(1, count($verified->checks), 'verifyHardening liefert im Demo-Modus nur den Demo-Hinweis statt Live-DDL-Proben');
        $this->assertSame('demo_mode_notice', $verified->checks[0]->key, 'verifyHardening meldet demo_mode_notice');

        $migService = new DatabaseMigrationService(null, sys_get_temp_dir());
        $dbInfo = $migService->getMaskedActiveDatabaseInfo();
        $this->assertSame('demo-db.internal', $dbInfo['host'], 'Aktive DB-Info verbirgt echten DB-Host im Demo-Modus');
        $this->assertSame('serviceanker_demo', $dbInfo['database'], 'Aktive DB-Info verbirgt echten DB-Namen im Demo-Modus');
        $this->assertSame('serviceanker_demo_user', $dbInfo['username'], 'Aktive DB-Info verbirgt echten DB-Benutzer im Demo-Modus');
        $this->assertFalse((bool) $dbInfo['env_writable'], 'Aktive DB-Info markiert .env im Demo-Modus als nicht beschreibbar');

        // MaintenanceModeService liest im Demo-Modus weder Host-Prozesse noch PROCESSLIST aus
        $maintService = new MaintenanceModeService(new MockDemoPdo(), null, sys_get_temp_dir());
        $this->assertSame(0, $maintService->checkCliProcesses()['active_count'], 'checkCliProcesses liefert im Demo-Modus keine Host-Prozesse');
        $this->assertSame(0, $maintService->checkDatabaseActivity()['active_count'], 'checkDatabaseActivity liest im Demo-Modus keine PROCESSLIST aus');
    }

    private function testFooterAndPortalUrlHelpers(): void
    {
        $this->setEnv('APP_HOMEPAGE_URL', 'https://serviceanker.org');
        $this->setEnv('APP_IMPRINT_URL', 'https://serviceanker.org/impressum/');
        $this->setEnv('APP_PRIVACY_URL', 'https://serviceanker.org/datenschutz/');
        $this->setEnv('DEMO_RESET_SCHEDULE_LABEL', 'täglich um 03:00 Uhr');

        $this->assertSame('https://serviceanker.org', DemoMode::homepageUrl(), 'APP_HOMEPAGE_URL korrekt gelesen');
        $this->assertSame('https://serviceanker.org/impressum/', DemoMode::imprintUrl(), 'APP_IMPRINT_URL korrekt gelesen');
        $this->assertSame('https://serviceanker.org/datenschutz/', DemoMode::privacyUrl(), 'APP_PRIVACY_URL korrekt gelesen');
        $this->assertSame('täglich um 03:00 Uhr', DemoMode::resetScheduleLabel(), 'DEMO_RESET_SCHEDULE_LABEL korrekt gelesen');
    }

    private function testDemoRoleAuthenticationAndAuditTrail(): void
    {
        $this->setEnv('APP_DEMO_MODE', 'true');
        $pdo = new MockDemoPdo();
        $hash = password_hash('DemoOnly!StrongPassword123', PASSWORD_BCRYPT);

        $pdo->users['agent'] = [
            'id'                    => 10,
            'role_id'               => 2,
            'role_slug'             => 'agent',
            'role_name'             => 'Service Desk Agent',
            'base_role'             => 'agent',
            'role_require_mfa'      => 0,
            'username'              => 'agent',
            'email'                 => 'agent@serviceanker.local',
            'password_hash'         => $hash,
            'first_name'            => 'Alex',
            'last_name'             => 'Agent',
            'department'            => 'IT Service Desk',
            'is_active'             => 1,
            'is_anonymized'         => 0,
            'must_change_password'  => 0,
            'auth_source'           => 'local',
            'ldap_dn'               => null,
            'external_id'           => null,
            'totp_enabled'             => 0,
            'totp_secret_encrypted'    => null,
            'totp_recovery_codes_hash' => null,
            'failed_login_attempts' => 0,
            'locked_until'          => null,
            'last_login_at'         => null,
            'deactivated_at'        => null,
            'deactivated_by'        => null,
            'created_at'            => '2026-12-06 08:00:00',
            'updated_at'            => '2026-12-06 08:00:00',
        ];
        $pdo->users['revisor'] = array_merge($pdo->users['agent'], [
            'id'         => 11,
            'role_id'    => 5,
            'role_slug'  => 'revisor',
            'role_name'  => 'IT-Revisor',
            'base_role'  => 'revisor',
            'username'   => 'revisor',
            'email'      => 'revisor@serviceanker.local',
            'first_name' => 'Rita',
            'last_name'  => 'Revisor',
        ]);
        $pdo->rolePermissions[2] = ['ticket.work', 'cmdb.view', 'audit.view_ip'];
        $pdo->rolePermissions[5] = ['audit.view', 'audit.view_ip'];

        $service = $this->createService($pdo);

        // 1-Klick-Login als Agent
        $loginRes = $service->authenticateDemoRole(new DemoLoginRequestDto(
            roleUsername: 'agent',
            actorUserId:  null,
            ipAddress:    '203.0.113.10',
            userAgent:    'DemoTestAgent',
            isRoleSwitch: false,
        ));
        $this->assertSame('agent', $loginRes['user']->username, '1-Klick-Login liefert Demo-Agent');
        $this->assertTrue(in_array('ticket.work', $loginRes['permissions'], true), 'Berechtigungen der Demo-Rolle geladen');
        $this->assertFalse(in_array('audit.view_ip', $loginRes['permissions'], true), 'audit.view_ip wird beim Demo-Login herausgefiltert');

        // Rollenwechsel zu Revisor
        $switchRes = $service->authenticateDemoRole(new DemoLoginRequestDto(
            roleUsername: 'revisor',
            actorUserId:  $loginRes['user']->id,
            ipAddress:    '203.0.113.10',
            userAgent:    'DemoTestAgent',
            isRoleSwitch: true,
        ));
        $this->assertSame('revisor', $switchRes['user']->username, 'Rollenwechsel liefert Demo-Revisor');

        // Audit-Log enthält beide Vorgänge
        $actions = array_map(
            static fn(array $entry): string => (string) ($entry[':action'] ?? $entry['action'] ?? ''),
            $pdo->auditLogs
        );
        $this->assertSame(['demo.login', 'demo.role_switch'], $actions, 'Audit-Log protokolliert demo.login und demo.role_switch');

        // Ungültige Rolle wird abgelehnt
        $invalidRoleRejected = false;
        try {
            $service->authenticateDemoRole(new DemoLoginRequestDto('superhacker', null, '127.0.0.1', 'test'));
        } catch (ValidationException) {
            $invalidRoleRejected = true;
        }
        $this->assertTrue($invalidRoleRejected, 'Unbekannte Demo-Rolle wird abgelehnt');
    }

    private function testMiddlewareDemoExceptions(): void
    {
        // CSRF-Befreiung für /api/demo/reset prüfen
        $csrf = new CsrfMiddleware();
        $req = new Request('POST', '/api/demo/reset', [], [], ['HTTP_AUTHORIZATION' => 'Bearer test'], '127.0.0.1', 'test');
        $passedCsrf = false;
        $csrf->handle($req, static function () use (&$passedCsrf): bool {
            $passedCsrf = true;
            return true;
        });
        $this->assertTrue($passedCsrf, 'CsrfMiddleware lässt Bearer-geschützten Endpunkt /api/demo/reset passieren');

        // RevisorReadOnlyMiddleware erlaubt /demo/switch-role bei APP_DEMO_MODE=true
        $this->setEnv('APP_DEMO_MODE', 'true');
        Session::set('role_slug', 'revisor');
        Session::set('base_role', 'revisor');

        $revisorMw = new RevisorReadOnlyMiddleware();
        $switchReq = new Request('POST', '/demo/switch-role', [], ['role' => 'agent'], [], '127.0.0.1', 'test');
        $passedSwitch = false;
        $revisorMw->handle($switchReq, static function () use (&$passedSwitch): bool {
            $passedSwitch = true;
            return true;
        });
        $this->assertTrue($passedSwitch, 'RevisorReadOnlyMiddleware erlaubt /demo/switch-role im Demo-Modus');
        Session::remove('role_slug');
        Session::remove('base_role');
    }

    private function testIntegrationWebhookDirectoryRestrictions(): void
    {
        // Im Normalbetrieb (APP_DEMO_MODE=false) blockiert nichts
        $this->setEnv('APP_DEMO_MODE', 'false');
        $this->assertFalse(DemoMode::isBlockedIntegrationRequest('POST', '/admin/webhooks'), 'Webhooks im Normalbetrieb nicht blockiert');
        $this->assertFalse(DemoMode::isBlockedIntegrationRequest('POST', '/admin/ldap'), 'LDAP im Normalbetrieb nicht blockiert');

        $mw = new DemoModeRestrictionMiddleware();
        $normalReq = new Request('POST', '/admin/webhooks', [], [], [], '127.0.0.1', 'test');
        $passedNormal = false;
        $mw->handle($normalReq, static function () use (&$passedNormal): bool {
            $passedNormal = true;
            return true;
        });
        $this->assertTrue($passedNormal, 'DemoModeRestrictionMiddleware ist bei APP_DEMO_MODE=false ein No-Op');

        // Im Demo-Modus (APP_DEMO_MODE=true): Leseansichten (GET) bleiben sichtbar, Schreib-/Trigger-Requests sind gesperrt
        $this->setEnv('APP_DEMO_MODE', 'true');

        foreach (['/admin/ldap', '/admin/webhooks', '/admin/security/sso', '/admin/scim', '/admin/cmdb/external', '/admin/cmdb/api-keys', '/admin/mail-accounts', '/admin/mail', '/admin/llm'] as $readPath) {
            $this->assertTrue(DemoMode::isReadOnlyIntegrationPath($readPath), "Pfad '{$readPath}' zeigt Demo-Leseansicht-Banner");
            $this->assertFalse(DemoMode::isBlockedIntegrationRequest('GET', $readPath), "GET '{$readPath}' bleibt im Demo-Modus als Leseansicht erreichbar");
            $this->assertTrue(DemoMode::isBlockedIntegrationRequest('POST', $readPath), "POST '{$readPath}' ist im Demo-Modus blockiert");
        }

        // Auch Subpfade, Webhook-/API-Endpunkte & Outbound-GETs sind blockiert
        $blockedCases = [
            ['POST', '/admin/webhooks/5/test'],
            ['POST', '/admin/webhooks/tokens'],
            ['POST', '/admin/ldap/mappings'],
            ['POST', '/api/ldap/test-connection'],
            ['GET',  '/api/ldap/browse-groups'],
            ['POST', '/admin/scim/tokens'],
            ['GET',  '/api/scim/v2/Users'],
            ['POST', '/api/scim/v2/Users'],
            ['GET',  '/auth/oidc/redirect'],
            ['POST', '/admin/cmdb/external/1/sync-now'],
            ['POST', '/api/v1/cmdb/ingest'],
            ['POST', '/api/v1/inbound/monitoring-alert'],
            ['POST', '/admin/mail-accounts/1/toggle'],
            ['POST', '/api/admin/mail-accounts/1/send-test'],
            ['POST', '/admin/llm'],
            ['GET',  '/api/admin/llm/models'],
            ['POST', '/admin/settings/ssl'],
            ['POST', '/admin/settings/https'],
            ['POST', '/admin/settings/maintenance'],
            ['POST', '/admin/gdpr/run'],
            ['POST', '/api/admin/database/start-migration'],
        ];
        foreach ($blockedCases as [$method, $path]) {
            $this->assertTrue(DemoMode::isBlockedIntegrationRequest($method, $path), "{$method} {$path} wird im Demo-Modus gesperrt");
        }

        // Reguläre Fachfunktionen (Tickets, CMDB, Changes, Grant-Generator) bleiben im Demo-Modus schreibbar
        foreach ([
            ['POST', '/tickets'],
            ['POST', '/changes'],
            ['POST', '/cmdb'],
            ['POST', '/api/admin/database/generate-grants'],
        ] as [$method, $path]) {
            $this->assertFalse(DemoMode::isBlockedIntegrationRequest($method, $path), "{$method} {$path} bleibt im Demo-Modus testbar");
        }
    }

    private function createService(PDO $pdo): DemoModeService
    {
        $fixedClock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-06 10:00:00', new DateTimeZone('UTC'));
            }

            public function nowUtc(): DateTimeImmutable
            {
                return $this->now();
            }
        };

        return new DemoModeService(
            pdo:                $pdo,
            userRepository:     new UserRepository($pdo),
            auditLogRepository: new AuditLogRepository($pdo),
            clock:              $fixedClock,
        );
    }

    private function saveEnv(): void
    {
        foreach (self::MANAGED_ENV_KEYS as $key) {
            $this->savedEnv[$key] = getenv($key);
        }
    }

    private function restoreEnv(): void
    {
        foreach ($this->savedEnv as $key => $val) {
            if ($val === false) {
                putenv($key);
                unset($_ENV[$key]);
            } else {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
            }
        }
    }

    private function setEnv(string $key, string $value): void
    {
        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed (assertTrue): {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion failed (assertFalse): {$message}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                "Assertion failed (assertSame): {$message}. Expected: " . var_export($expected, true)
                . ", Actual: " . var_export($actual, true)
            );
        }
    }
}

(new DemoModeTest())->runAll();
