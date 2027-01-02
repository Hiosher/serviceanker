<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Api\DemoApiController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\DemoMode;
use App\Core\LocaleContext;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\UrlSafetyValidator;
use App\DTOs\DemoLoginRequestDto;
use App\Exceptions\ValidationException;
use App\Middleware\CsrfMiddleware;
use App\Middleware\DemoModeRestrictionMiddleware;
use App\Middleware\MaintenanceModeMiddleware;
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
use PDOException;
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
        if ($mode === PDO::FETCH_NUM) {
            return array_values(array_map(
                static fn(array $r): array => array_values($r),
                $this->rows
            ));
        }
        if ($mode === PDO::FETCH_KEY_PAIR) {
            $map = [];
            foreach ($this->rows as $r) {
                $vals = array_values($r);
                if (count($vals) >= 2) {
                    $map[(string) $vals[0]] = $vals[1];
                }
            }
            return $map;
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

    public function columnCount(): int
    {
        if ($this->rows === []) {
            return 0;
        }
        return count($this->rows[0]);
    }

    public function nextRowset(): bool
    {
        return false;
    }

    public function closeCursor(): bool
    {
        return true;
    }
}

final class MockDemoResetPdo extends PDO
{
    private bool $inTx = false;
    private int $nextId = 1;
    private int $lastId = 0;
    public string $driver = 'mysql';
    public bool $emulatePrepares = false;

    /** @var list<bool> */
    public array $emulatePreparesHistory = [];

    public ?string $failOnQuerySubstring = null;

    /** @var list<string> */
    public array $execLog = [];

    /** @var list<string> */
    public array $queryLog = [];

    /** @var list<string> */
    public array $executedMigrations = [];

    /** @var array<string, array<string, mixed>> */
    public array $roles = [];

    /** @var array<string, array<string, mixed>> */
    public array $permissions = [];

    /** @var array<string, true> */
    public array $rolePermissions = [];

    /** @var array<string, array<string, mixed>> */
    public array $users = [];

    /** @var list<array<string, mixed>> */
    public array $auditLogs = [];

    /** @var list<string> */
    public array $normalizedUsernames = [];

    /** @var list<string> */
    public array $localeResetUsernames = [];

    /** @var list<string> */
    public array $revokedGrantSlugs = [];

    /** @var ?callable(): void */
    public $onTableDrop = null;

    public bool $maintenanceFlagWasActiveDuringDrop = false;

    /** @var list<string> */
    public array $sqliteTables = [
        'schema_migrations',
        'system_settings',
        'ai_task_configurations',
        'change_templates',
        'roles',
        'permissions',
        'role_permissions',
        'users',
        'tickets',
        'audit_logs',
    ];

    public function __construct(string $driver = 'mysql')
    {
        $this->driver = $driver;
    }

    public function beginTransaction(): bool { $this->inTx = true; return true; }
    public function commit(): bool { $this->inTx = false; return true; }
    public function rollBack(): bool { $this->inTx = false; return true; }
    public function inTransaction(): bool { return $this->inTx; }

    public function lastInsertId(?string $name = null): string
    {
        return (string) $this->lastId;
    }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_DRIVER_NAME) {
            return $this->driver;
        }
        if ($attribute === PDO::ATTR_EMULATE_PREPARES) {
            return $this->emulatePrepares;
        }
        return null;
    }

    public function setAttribute(int $attribute, mixed $value): bool
    {
        if ($attribute === PDO::ATTR_EMULATE_PREPARES) {
            $this->emulatePrepares = (bool) $value;
            $this->emulatePreparesHistory[] = $this->emulatePrepares;
            return true;
        }
        return true;
    }

    public function exec(string $statement): int|false
    {
        $this->execLog[] = trim($statement);
        if (str_starts_with(strtoupper(trim($statement)), 'DROP TABLE') && $this->onTableDrop !== null) {
            ($this->onTableDrop)();
        }
        return 0;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $trimmed = trim($query);
        $this->queryLog[] = $trimmed;
        $norm = strtolower(str_replace('`', '', preg_replace('/\s+/', ' ', $trimmed) ?? ''));

        if ($this->failOnQuerySubstring !== null && str_contains($norm, strtolower($this->failOnQuerySubstring))) {
            throw new PDOException("SQLSTATE[42000]: Simulated SQL error on '{$this->failOnQuerySubstring}'");
        }

        // Realistisches MySQL-Verhalten bei PDO::ATTR_EMULATE_PREPARES => false (COM_STMT_PREPARE):
        // Multi-Statement-SQL und PREPARE/EXECUTE/DEALLOCATE/SET NAMES werden von MySQL abgelehnt (1064 / 1295).
        if ($this->driver === 'mysql' && !$this->emulatePrepares) {
            if (count(Database::splitMysqlStatements($trimmed)) > 1) {
                throw new PDOException(
                    "SQLSTATE[42000]: Syntax error or access violation: 1064 Multi-statement query rejected in native COM_STMT_PREPARE mode"
                );
            }
            if (preg_match('/^(prepare|execute|deallocate\s+prepare|set\s+names)\b/i', $trimmed)) {
                throw new PDOException(
                    "SQLSTATE[HY000]: General error: 1295 This command is not supported in the prepared statement protocol yet"
                );
            }
        }

        if ($norm === 'show full tables') {
            return new MockDemoStmt([
                ['v_demo_view', 'VIEW'],
                ['users', 'BASE TABLE'],
                ['tickets', 'BASE TABLE'],
            ]);
        }

        if (str_contains($norm, 'from sqlite_master') && str_contains($norm, "name = 'sqlite_sequence'")) {
            return new MockDemoStmt([['cnt' => 1]]);
        }

        if (str_contains($norm, 'from sqlite_master')) {
            return new MockDemoStmt(array_map(static fn(string $t): array => ['name' => $t], $this->sqliteTables));
        }

        if (str_starts_with($norm, 'select 1 from ') && str_contains($norm, 'where 1 = 0')) {
            // Für kompakten Reset-Test nur Kerntabellen aktivieren (keine IRM-Seed-Tabellen erforderlich)
            if (preg_match('/from\s+([a-z0-9_]+)/', $norm, $m)) {
                $allowed = ['service_centers', 'service_center_users', 'service_catalog_items', 'tickets', 'ticket_comments', 'sla_profiles', 'sla_pauses', 'ticket_subtasks', 'configuration_items', 'ci_relationships', 'known_errors', 'kb_articles'];
                if (in_array($m[1], $allowed, true)) {
                    return new MockDemoStmt([['1' => 1]]);
                }
            }
            return false;
        }

        if (str_contains($norm, 'select slug, id from roles')) {
            $rows = [];
            foreach ($this->roles as $slug => $r) {
                $rows[] = [$slug, $r['id']];
            }
            return new MockDemoStmt($rows);
        }

        if (str_contains($norm, 'select slug, id from permissions')) {
            $rows = [];
            foreach ($this->permissions as $slug => $p) {
                $rows[] = [$slug, $p['id']];
            }
            return new MockDemoStmt($rows);
        }

        if (str_contains($norm, 'select username, id from users')) {
            $rows = [];
            foreach ($this->users as $u => $d) {
                $rows[] = [$u, $d['id']];
            }
            return new MockDemoStmt($rows);
        }

        if (str_contains($norm, 'select count(*)')) {
            return new MockDemoStmt([['c' => 0]]);
        }

        // Einzelstatement-Migration unter MySQL (inkl. simuliertem SELECT-1-Rowset bei EXECUTE/CREATE)
        if ($this->driver === 'mysql' && (str_contains($norm, 'create table') || str_starts_with($norm, 'execute '))) {
            return new MockDemoStmt([['1' => 1]]);
        }

        return new MockDemoStmt([]);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $self = $this;
        $norm = strtolower(str_replace('`', '', preg_replace('/\s+/', ' ', trim($query)) ?? ''));

        if (str_starts_with($norm, 'insert into schema_migrations')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $self->executedMigrations[] = (string) ($p[':version'] ?? $p['version'] ?? '');
                return [];
            });
        }

        if (str_starts_with($norm, 'delete from sqlite_sequence')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $self->execLog[] = 'DELETE_SEQ:' . (string) ($p[':name'] ?? '');
                return [];
            });
        }

        if (str_contains($norm, 'select id from roles where slug =')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $slug = (string) ($p[':slug'] ?? $p['slug'] ?? '');
                return isset($self->roles[$slug]) ? [['id' => $self->roles[$slug]['id']]] : [];
            });
        }

        if (str_starts_with($norm, 'insert into roles')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $slug = (string) ($p[':slug'] ?? $p['slug'] ?? '');
                $id = ++$self->nextId;
                $self->lastId = $id;
                $self->roles[$slug] = [
                    'id'          => $id,
                    'slug'        => $slug,
                    'name'        => (string) ($p[':name'] ?? $p['name'] ?? ''),
                    'description' => (string) ($p[':description'] ?? $p['description'] ?? ''),
                    'is_system'   => 0,
                    'base_role'   => 'requester',
                ];
                return [];
            });
        }

        if (str_starts_with($norm, 'update roles set is_system = 1')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $slug = (string) ($p[':slug'] ?? $p['slug'] ?? '');
                if (isset($self->roles[$slug])) {
                    $self->roles[$slug]['is_system'] = 1;
                    $self->roles[$slug]['base_role'] = (string) ($p[':base_role'] ?? $p['base_role'] ?? '');
                }
                return [];
            });
        }

        if (str_contains($norm, 'select id from permissions where slug =')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $slug = (string) ($p[':slug'] ?? $p['slug'] ?? '');
                return isset($self->permissions[$slug]) ? [['id' => $self->permissions[$slug]['id']]] : [];
            });
        }

        if (str_starts_with($norm, 'insert into permissions')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $slug = (string) ($p[':slug'] ?? $p['slug'] ?? '');
                $id = ++$self->nextId;
                $self->lastId = $id;
                $self->permissions[$slug] = [
                    'id'                    => $id,
                    'slug'                  => $slug,
                    'module'                => (string) ($p[':module'] ?? $p['module'] ?? ''),
                    'description'           => (string) ($p[':description'] ?? $p['description'] ?? ''),
                    'requires_dual_control' => 0,
                ];
                return [];
            });
        }

        if (str_starts_with($norm, 'update permissions set requires_dual_control = 1')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $slug = (string) ($p[':slug'] ?? $p['slug'] ?? '');
                if (isset($self->permissions[$slug])) {
                    $self->permissions[$slug]['requires_dual_control'] = 1;
                }
                return [];
            });
        }

        if (str_contains($norm, 'select 1 from role_permissions')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $k = ((string) ($p[':role_id'] ?? '')) . ':' . ((string) ($p[':permission_id'] ?? ''));
                return isset($self->rolePermissions[$k]) ? [['1' => 1]] : [];
            });
        }

        if (str_starts_with($norm, 'insert into role_permissions')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $k = ((string) ($p[':role_id'] ?? '')) . ':' . ((string) ($p[':permission_id'] ?? ''));
                $self->rolePermissions[$k] = true;
                return [];
            });
        }

        if (str_starts_with($norm, 'delete from role_permissions where permission_id =')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $targetPid = (string) ($p[':permission_id'] ?? '');
                foreach (array_keys($self->rolePermissions) as $k) {
                    if (str_ends_with($k, ':' . $targetPid)) {
                        unset($self->rolePermissions[$k]);
                    }
                }
                return [];
            });
        }

        if (str_starts_with($norm, 'delete from permission_grant_requests')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $self->revokedGrantSlugs[] = (string) ($p[':slug'] ?? '');
                return [];
            });
        }

        if (str_contains($norm, 'select id from users where username =')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $u = (string) ($p[':username'] ?? '');
                return isset($self->users[$u]) ? [['id' => $self->users[$u]['id']]] : [];
            });
        }

        if (str_starts_with($norm, 'insert into users')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $u = (string) ($p[':username'] ?? '');
                $id = ++$self->nextId;
                $self->lastId = $id;
                $self->users[$u] = [
                    'id'            => $id,
                    'username'      => $u,
                    'password_hash' => (string) ($p[':password_hash'] ?? ''),
                    'role_id'       => (int) ($p[':role_id'] ?? 0),
                ];
                return [];
            });
        }

        if (str_starts_with($norm, 'update users set must_change_password = 0')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $u = (string) ($p[':username'] ?? '');
                $self->normalizedUsernames[] = $u;
                if (isset($self->users[$u])) {
                    $self->users[$u]['must_change_password'] = 0;
                    $self->users[$u]['totp_enabled'] = 0;
                }
                return [];
            });
        }

        if (str_starts_with($norm, 'update users set locale = null')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $u = (string) ($p[':username'] ?? '');
                $self->localeResetUsernames[] = $u;
                return [];
            });
        }

        if (str_starts_with($norm, 'insert into audit_logs')) {
            return new MockDemoStmt([], static function (array $p) use ($self): array {
                $self->auditLogs[] = $p;
                return [];
            });
        }

        return new MockDemoStmt([]);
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
            $this->testDemoResetExecutionCleanupLockAndCredentials();
            $this->testMysqlMigrationSqlSplitterAndExecutor();
            $this->testDemoResetSqlitePreservesMigrationSeedTables();
            $this->testDemoApiControllerResponses();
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
        $this->setEnv('DEMO_RESET_SCHEDULE_LABEL', 'täglich ca. 03:00 Uhr MEZ/MESZ');

        $this->assertSame('https://serviceanker.org', DemoMode::homepageUrl(), 'APP_HOMEPAGE_URL korrekt gelesen');
        $this->assertSame('https://serviceanker.org/impressum/', DemoMode::imprintUrl(), 'APP_IMPRINT_URL korrekt gelesen');
        $this->assertSame('https://serviceanker.org/datenschutz/', DemoMode::privacyUrl(), 'APP_PRIVACY_URL korrekt gelesen');
        $this->assertSame('täglich ca. 03:00 Uhr MEZ/MESZ', DemoMode::resetScheduleLabel(), 'DEMO_RESET_SCHEDULE_LABEL korrekt gelesen');

        // Leeres DEMO_RESET_SCHEDULE_LABEL greift automatisch auf den lokalisierten DE/EN-Standard inkl. Zeitzone zurück
        $this->setEnv('DEMO_RESET_SCHEDULE_LABEL', '');
        $this->assertSame(
            'täglich ca. 03:00 Uhr MEZ/MESZ',
            LocaleContext::runWithLocale('de', static fn (): string => DemoMode::resetScheduleLabel()),
            'Leeres DEMO_RESET_SCHEDULE_LABEL liefert deutschen Zeitzonen-Standard'
        );
        $this->assertSame(
            'daily around 03:00 CET/CEST',
            LocaleContext::runWithLocale('en', static fn (): string => DemoMode::resetScheduleLabel()),
            'Leeres DEMO_RESET_SCHEDULE_LABEL liefert englischen Zeitzonen-Standard'
        );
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
        $savedServer = $_SERVER;
        $tmpFlagDir = sys_get_temp_dir() . '/sa_demo_mw_test_' . uniqid();
        @mkdir($tmpFlagDir . '/storage', 0775, true);
        $flagPath = $tmpFlagDir . '/storage/maintenance.flag';
        file_put_contents($flagPath, '{"reason":"test"}');

        try {
            // 1. CSRF-Befreiung für POST /api/demo/reset (echter POST-Request via $_SERVER!)
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI'] = '/api/demo/reset';
            $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer test';
            $csrf = new CsrfMiddleware();
            $req = new Request();
            $this->assertSame('POST', $req->method(), 'Test-Request für CSRF ist tatsächlich POST');
            $this->assertSame('/api/demo/reset', $req->path(), 'Test-Request für CSRF zeigt tatsächlich auf /api/demo/reset');

            $passedCsrf = false;
            $csrf->handle($req, static function () use (&$passedCsrf): bool {
                $passedCsrf = true;
                return true;
            });
            $this->assertTrue($passedCsrf, 'CsrfMiddleware lässt Bearer-geschützten Endpunkt POST /api/demo/reset passieren');

            // 2. MaintenanceModeMiddleware lässt /api/demo/reset im Demo-Modus trotz aktivem Wartungs-Flag passieren
            $maintMw = new MaintenanceModeMiddleware($flagPath);
            $this->setEnv('APP_DEMO_MODE', 'false');
            $this->assertFalse($maintMw->isAllowed($req), 'MaintenanceModeMiddleware blockiert /api/demo/reset bei APP_DEMO_MODE=false');

            $this->setEnv('APP_DEMO_MODE', 'true');
            $this->assertTrue($maintMw->isAllowed($req), 'MaintenanceModeMiddleware erlaubt /api/demo/reset bei APP_DEMO_MODE=true (Self-Healing)');

            // 3. RevisorReadOnlyMiddleware erlaubt POST /demo/switch-role und POST /api/demo/reset bei APP_DEMO_MODE=true
            Session::set('role_slug', 'revisor');
            Session::set('base_role', 'revisor');

            $revisorMw = new RevisorReadOnlyMiddleware();
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI'] = '/demo/switch-role';
            $switchReq = new Request();
            $this->assertSame('POST', $switchReq->method(), 'Test-Request für Rollenwechsel ist tatsächlich POST');
            $this->assertSame('/demo/switch-role', $switchReq->path(), 'Test-Request zeigt auf /demo/switch-role');

            $passedSwitch = false;
            $revisorMw->handle($switchReq, static function () use (&$passedSwitch): bool {
                $passedSwitch = true;
                return true;
            });
            $this->assertTrue($passedSwitch, 'RevisorReadOnlyMiddleware erlaubt POST /demo/switch-role im Demo-Modus');

            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI'] = '/api/demo/reset';
            $resetReq = new Request();
            $passedReset = false;
            $revisorMw->handle($resetReq, static function () use (&$passedReset): bool {
                $passedReset = true;
                return true;
            });
            $this->assertTrue($passedReset, 'RevisorReadOnlyMiddleware erlaubt POST /api/demo/reset im Demo-Modus');
        } finally {
            Session::remove('role_slug');
            Session::remove('base_role');
            $_SERVER = $savedServer;
            $this->removeDirectoryRecursive($tmpFlagDir);
        }
    }

    private function testIntegrationWebhookDirectoryRestrictions(): void
    {
        $savedServer = $_SERVER;
        try {
            // Im Normalbetrieb (APP_DEMO_MODE=false) blockiert nichts
            $this->setEnv('APP_DEMO_MODE', 'false');
            $this->assertFalse(DemoMode::isBlockedIntegrationRequest('POST', '/admin/webhooks'), 'Webhooks im Normalbetrieb nicht blockiert');
            $this->assertFalse(DemoMode::isBlockedIntegrationRequest('POST', '/admin/ldap'), 'LDAP im Normalbetrieb nicht blockiert');
            $this->assertFalse(DemoMode::isBlockedIntegrationRequest('POST', '/admin/settings/branding'), 'Markenidentität/White-Labeling im Normalbetrieb nicht blockiert');

            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI'] = '/admin/webhooks';
            $mw = new DemoModeRestrictionMiddleware();
            $normalReq = new Request();
            $passedNormal = false;
            $mw->handle($normalReq, static function () use (&$passedNormal): bool {
                $passedNormal = true;
                return true;
            });
            $this->assertTrue($passedNormal, 'DemoModeRestrictionMiddleware ist bei APP_DEMO_MODE=false ein No-Op');
        } finally {
            $_SERVER = $savedServer;
        }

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
            ['POST', '/admin/settings/branding'],
            ['POST', '/admin/settings/ssl'],
            ['POST', '/admin/settings/https'],
            ['POST', '/admin/settings/maintenance'],
            ['POST', '/admin/gdpr/run'],
            ['POST', '/api/admin/database/start-migration'],
        ];
        foreach ($blockedCases as [$method, $path]) {
            $this->assertTrue(DemoMode::isBlockedIntegrationRequest($method, $path), "{$method} {$path} wird im Demo-Modus gesperrt");
        }

        // Reguläre Fachfunktionen (Tickets, CMDB, Changes, Farbschema-Studio, Grant-Generator) bleiben im Demo-Modus schreibbar
        foreach ([
            ['POST', '/tickets'],
            ['POST', '/changes'],
            ['POST', '/cmdb'],
            ['GET',  '/admin/settings/platform'],
            ['POST', '/admin/settings/appearance'],
            ['POST', '/api/admin/database/generate-grants'],
        ] as [$method, $path]) {
            $this->assertFalse(DemoMode::isBlockedIntegrationRequest($method, $path), "{$method} {$path} bleibt im Demo-Modus testbar");
        }
    }

    private function testDemoResetExecutionCleanupLockAndCredentials(): void
    {
        $this->setEnv('APP_DEMO_MODE', 'true');
        $tmpDir = $this->createTemporaryDemoWorkspace();

        try {
            $pdo = new MockDemoResetPdo('mysql');
            $pdo->onTableDrop = static function () use ($pdo, $tmpDir): void {
                if (is_file($tmpDir . '/storage/maintenance.flag')) {
                    $pdo->maintenanceFlagWasActiveDuringDrop = true;
                }
            };

            $service = $this->createService($pdo, $tmpDir);
            $result = $service->resetDemoInstance('unit_test', '127.0.0.1', 'DemoModeTest');

            // 1. Storage-, Procurement-Attachments-, Maintenance-Flag- und custom-scheme.css-Bereinigung
            $this->assertFalse(is_file($tmpDir . '/storage/attachments/demo.txt'), 'Demo-Reset bereinigt storage/attachments/');
            $this->assertFalse(is_file($tmpDir . '/storage/uploads/changes/plan.pdf'), 'Demo-Reset bereinigt storage/uploads/');
            $this->assertFalse(is_file($tmpDir . '/storage/procurement_attachments/screenshot.png'), 'Demo-Reset bereinigt storage/procurement_attachments/');
            $this->assertTrue(is_file($tmpDir . '/storage/procurement_attachments/.gitkeep'), 'Demo-Reset bewahrt .gitkeep in storage/-Ordnern');
            $this->assertFalse(is_file($tmpDir . '/storage/appearance.json'), 'Demo-Reset bereinigt storage/appearance.json');
            $this->assertFalse(is_file($tmpDir . '/storage/maintenance.flag'), 'Demo-Reset entfernt temporäres storage/maintenance.flag nach Abschluss');
            $this->assertFalse(is_file($tmpDir . '/app/storage/maintenance.flag'), 'Demo-Reset entfernt alternatives app/storage/maintenance.flag');
            $this->assertTrue($pdo->maintenanceFlagWasActiveDuringDrop, 'Temporäres Wartungs-Flag war während des DB-Drops aktiv');

            $resetCss = (string) file_get_contents($tmpDir . '/storage/appearance/custom-scheme.css');
            $this->assertFalse(str_contains($resetCss, '#ff00aa'), 'custom-scheme.css enthält nach Reset keine Besucher-Farbe mehr');
            $this->assertTrue(str_contains($resetCss, '#2563eb'), 'custom-scheme.css wurde auf ServiceAnker-Standardblau zurückgesetzt');

            // 2. DDL-Drop (Views + Base Tables + FOREIGN_KEY_CHECKS) & Migrationen aus database/migrations/mysql/
            $this->assertTrue(in_array('SET FOREIGN_KEY_CHECKS = 0', $pdo->execLog, true), 'MySQL deaktiviert FOREIGN_KEY_CHECKS für Drop');
            $this->assertTrue(in_array('SET FOREIGN_KEY_CHECKS = 1', $pdo->execLog, true), 'MySQL reaktiviert FOREIGN_KEY_CHECKS zuverlässig');
            $this->assertTrue(in_array('DROP VIEW IF EXISTS `v_demo_view`', $pdo->execLog, true), 'MySQL droppt vorhandene Views sauber');
            $this->assertTrue(in_array('DROP TABLE IF EXISTS `users`', $pdo->execLog, true), 'MySQL droppt Basistabellen');
            $this->assertSame(['001_mysql_test.sql', '002_mysql_test.sql'], $pdo->executedMigrations, 'MySQL-Reset bevorzugt database/migrations/mysql/');
            $this->assertSame(2, $result->migrationsExecuted, 'DemoResetResultDto zählt ausgeführte Migrationen');
            $this->assertSame(2, $result->tablesCleared, 'DemoResetResultDto zählt bereinigte Basistabellen');
            $this->assertFalse($pdo->emulatePrepares, 'PDO::ATTR_EMULATE_PREPARES wird nach MySQL-Migrationen sauber auf false zurückgesetzt');
            $this->assertTrue(in_array(true, $pdo->emulatePreparesHistory, true), 'MySQL-Migrationen aktivieren ATTR_EMULATE_PREPARES temporär für Textprotokoll (COM_QUERY)');

            // 3. Rollen-Metadaten, vollständige Berechtigungen, 4AP-Flags & Datenschutz-Sperre (audit.view_ip)
            $this->assertSame(1, $pdo->roles['admin']['is_system'] ?? 0, 'Nach Demo-Reset ist admin is_system=1');
            $this->assertSame('admin', $pdo->roles['admin']['base_role'] ?? '', 'Nach Demo-Reset ist admin base_role=admin');
            $this->assertSame('approver', $pdo->roles['approver']['base_role'] ?? '', 'Nach Demo-Reset ist approver base_role=approver');
            $this->assertSame(165, count($pdo->permissions), 'Nach Demo-Reset sind alle 165 Berechtigungen vorhanden');
            $this->assertSame(1, $pdo->permissions['user.manage']['requires_dual_control'] ?? 0, 'Nach Demo-Reset hat user.manage requires_dual_control=1');
            $this->assertSame(1, $pdo->permissions['system.settings']['requires_dual_control'] ?? 0, 'Nach Demo-Reset hat system.settings requires_dual_control=1');
            $this->assertSame(1, $pdo->permissions['system.logs.view']['requires_dual_control'] ?? 0, 'Nach Demo-Reset hat system.logs.view requires_dual_control=1');
            $this->assertSame(1, $pdo->permissions['approval.override']['requires_dual_control'] ?? 0, 'Nach Demo-Reset hat approval.override requires_dual_control=1');

            $approverRoleId = (string) $pdo->roles['approver']['id'];
            $changeApprovePermId = (string) $pdo->permissions['change.approve']['id'];
            $this->assertTrue(isset($pdo->rolePermissions[$approverRoleId . ':' . $changeApprovePermId]), 'Nach Demo-Reset besitzt approver wieder change.approve');

            $teamleadRoleId = (string) $pdo->roles['teamlead']['id'];
            $majorIncPermId = (string) $pdo->permissions['major_incident.manage']['id'];
            $this->assertTrue(isset($pdo->rolePermissions[$teamleadRoleId . ':' . $majorIncPermId]), 'Nach Demo-Reset besitzt teamlead wieder major_incident.manage');

            $adminRoleId = (string) $pdo->roles['admin']['id'];
            $auditIpPermId = (string) $pdo->permissions['audit.view_ip']['id'];
            $this->assertFalse(isset($pdo->rolePermissions[$adminRoleId . ':' . $auditIpPermId]), 'Nach Demo-Reset besitzt admin niemals audit.view_ip');
            $this->assertTrue(in_array('audit.view_ip', $pdo->revokedGrantSlugs, true), 'audit.view_ip Freigabeanträge wurden bereinigt');

            // 4. Keine schwachen Standardpasswörter ('Password123!') auf allen 7 Demo-Konten
            $this->assertSame(7, count($pdo->users), 'Alle 7 Demo-Konten wurden neu geseedet');
            foreach (['admin', 'admin2', 'revisor', 'teamlead', 'agent', 'approver', 'requester'] as $u) {
                $hash = (string) ($pdo->users[$u]['password_hash'] ?? '');
                $this->assertFalse(password_verify('Password123!', $hash), "Demo-Konto '{$u}' verwendet nach Reset nicht mehr Password123!");
                $this->assertTrue(in_array($u, $pdo->normalizedUsernames, true), "Demo-Konto '{$u}' wurde normalisiert");
                $this->assertTrue(in_array($u, $pdo->localeResetUsernames, true), "Demo-Konto '{$u}' locale wurde zurückgesetzt");
            }

            // 5. Audit-Log dokumentiert demo.reset
            $actions = array_map(static fn(array $row): string => (string) ($row[':action'] ?? $row['action'] ?? ''), $pdo->auditLogs);
            $this->assertTrue(in_array('demo.reset', $actions, true), 'Audit-Log enthält Eintrag demo.reset');

            // 6. Exklusiver Datei-Lock verhindert parallelen zweiten Demo-Reset
            $lockHandle = fopen($tmpDir . '/storage/locks/demo_reset.lock', 'c+');
            $this->assertTrue(is_resource($lockHandle), 'Lock-Datei konnte geöffnet werden');
            $this->assertTrue(flock($lockHandle, LOCK_EX | LOCK_NB), 'Externer Test-Lock konnte erworben werden');

            $blockedByLock = false;
            try {
                $service->resetDemoInstance('concurrent_test');
            } catch (ValidationException $e) {
                $blockedByLock = str_contains($e->getMessage(), 'läuft bereits');
            } finally {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
            $this->assertTrue($blockedByLock, 'Paralleler Demo-Reset wird per flock mit ValidationException abgewiesen');
        } finally {
            $this->removeDirectoryRecursive($tmpDir);
        }
    }

    private function testMysqlMigrationSqlSplitterAndExecutor(): void
    {
        // 1. Lexer-Test: Kommentare, Strings mit Semikolons, Escapes (\', \\, ''), Backticks, BOM & ausführbare MySQL-Kommentare
        $complexSql = "\xEF\xBB\xBF-- Header-Kommentar; kein Statement\n"
            . "SET NAMES utf8mb4;\n"
            . "SET FOREIGN_KEY_CHECKS = 0;\n"
            . "# Hash-Kommentar mit ;\n"
            . "/* Block-Kommentar ; über\nmehrere Zeilen */\n"
            . "CREATE TABLE `t_demo` (\n"
            . "    `delimiter` VARCHAR(5) NOT NULL DEFAULT ';',\n"
            . "    `note` VARCHAR(255) DEFAULT 'it\\'s; fine''still;here',\n"
            . "    `trail` VARCHAR(32) DEFAULT 'path\\\\',\n"
            . "    `sig` TEXT COMMENT '--\\nKein Kommentar; in String'\n"
            . ");\n"
            . "SET @sql = IF(1 = 1, 'ALTER TABLE `t_demo` ADD COLUMN `x` INT;', 'SELECT 1;');\n"
            . "PREPARE stmt_x FROM @sql; EXECUTE stmt_x; DEALLOCATE PREPARE stmt_x;\n"
            . "/*!40101 SET @OLD_MODE = @@SQL_MODE */;\n"
            . "-- Abschließender Kommentar ohne Statement\n";

        $parts = Database::splitMysqlStatements($complexSql);
        $this->assertSame(8, count($parts), 'splitMysqlStatements zerlegt komplexe MySQL-Migration in exakt 8 Einzelstatements');
        $this->assertSame('SET NAMES utf8mb4', $parts[0], 'Erstes Statement (ohne BOM) korrekt erkannt');
        $this->assertSame('SET FOREIGN_KEY_CHECKS = 0', $parts[1], 'Zweites Statement korrekt erkannt');
        $this->assertTrue(str_starts_with($parts[2], 'CREATE TABLE `t_demo`') && str_contains($parts[2], "DEFAULT ';'"), 'Semikolons und Quotes innerhalb von CREATE TABLE bleiben intakt');
        $this->assertTrue(str_contains($parts[2], "'path\\\\'"), 'Escaped Backslash vor schließendem Quote wird korrekt verarbeitet');
        $this->assertTrue(str_contains($parts[2], "'--\\nKein Kommentar; in String'"), 'Bindestriche im String-Literal werden nicht als SQL-Kommentar abgeschnitten');
        $this->assertSame("SET @sql = IF(1 = 1, 'ALTER TABLE `t_demo` ADD COLUMN `x` INT;', 'SELECT 1;')", $parts[3], 'Dynamisches PREPARE-SQL bleibt unversehrt');
        $this->assertSame('PREPARE stmt_x FROM @sql', $parts[4], 'PREPARE-Statement separat extrahiert');
        $this->assertSame('EXECUTE stmt_x', $parts[5], 'EXECUTE-Statement separat extrahiert');
        $this->assertSame('DEALLOCATE PREPARE stmt_x', $parts[6], 'DEALLOCATE PREPARE separat extrahiert');
        $this->assertSame('/*!40101 SET @OLD_MODE = @@SQL_MODE */', $parts[7], 'Ausführbarer MySQL-Kommentar /*! ... */ bleibt erhalten');

        $this->assertSame([], Database::splitMysqlStatements("-- nur kommentar\n/* block */\n   "), 'Kommentar-only SQL liefert leeres Statement-Array');

        // 2. Produktions-Parität: Alle realen MySQL-Migrationsdateien sauber zerlegbar
        $mysqlMigrationFiles = glob(dirname(__DIR__, 2) . '/database/migrations/mysql/*.sql') ?: [];
        sort($mysqlMigrationFiles);
        $this->assertTrue(count($mysqlMigrationFiles) >= 70, 'Alle realen MySQL-Migrationsdateien sind vorhanden');
        $allowedKeywords = ['SET', 'CREATE', 'ALTER', 'INSERT', 'UPDATE', 'DELETE', 'DROP', 'PREPARE', 'EXECUTE', 'DEALLOCATE', 'REPLACE', 'TRUNCATE', 'RENAME', 'USE'];
        foreach ($mysqlMigrationFiles as $migFile) {
            $stmts = Database::splitMysqlStatements((string) file_get_contents($migFile));
            $this->assertTrue(count($stmts) >= 1, 'Reale Migration ' . basename($migFile) . ' liefert mindestens ein SQL-Statement');
            foreach ($stmts as $stmtSql) {
                $matched = preg_match('/^([A-Z]+)/i', $stmtSql, $m) === 1
                    && in_array(strtoupper($m[1]), $allowedKeywords, true);
                $this->assertTrue($matched, 'Gültiger SQL-Beginn in ' . basename($migFile) . ': ' . substr($stmtSql, 0, 60));
            }
        }

        // 3. Regressions-Test: PDO::ATTR_EMULATE_PREPARES => false (COM_STMT_PREPARE) wird temporär
        //    auf true umgeschaltet und sowohl nach Erfolg als auch nach Fehler zuverlässig restauriert.
        $pdo = new MockDemoResetPdo('mysql');
        $this->assertFalse($pdo->emulatePrepares, 'Ausgangszustand entspricht Database::buildDsnAndOptions() (ATTR_EMULATE_PREPARES=false)');
        Database::executeMigrationSql($pdo, 'mysql', $complexSql);
        $this->assertFalse($pdo->emulatePrepares, 'ATTR_EMULATE_PREPARES wird nach erfolgreicher Migration auf false zurückgesetzt');
        $this->assertSame(8, count($pdo->queryLog), 'Alle 8 Einzelstatements wurden über COM_QUERY ausgeführt');
        $this->assertSame([true, false], $pdo->emulatePreparesHistory, 'ATTR_EMULATE_PREPARES exakt einmal auf true und zurück auf false geschaltet');

        $pdoFail = new MockDemoResetPdo('mysql');
        $pdoFail->failOnQuerySubstring = 'execute stmt_x';
        $threwOnError = false;
        try {
            Database::executeMigrationSql($pdoFail, 'mysql', $complexSql);
        } catch (PDOException) {
            $threwOnError = true;
        }
        $this->assertTrue($threwOnError, 'SQL-Fehler in Einzelstatement wird nicht verschluckt');
        $this->assertFalse($pdoFail->emulatePrepares, 'ATTR_EMULATE_PREPARES wird auch bei Migrationsfehler im finally-Block auf false zurückgesetzt');

        // 4. DemoModeService reichert Migrationsfehler mit dem Dateinamen an und lässt maintenance.flag stehen
        $this->setEnv('APP_DEMO_MODE', 'true');
        $tmpDir = $this->createTemporaryDemoWorkspace();
        try {
            $pdoResetFail = new MockDemoResetPdo('mysql');
            $pdoResetFail->failOnQuerySubstring = 'create table t2';
            $service = $this->createService($pdoResetFail, $tmpDir);
            $errorMsg = '';
            try {
                $service->resetDemoInstance('fail_test');
            } catch (RuntimeException $e) {
                $errorMsg = $e->getMessage();
            }
            $this->assertTrue(str_contains($errorMsg, '002_mysql_test.sql'), 'Migrationsfehler benennt die betroffene Migrationsdatei');
            $this->assertTrue(is_file($tmpDir . '/storage/maintenance.flag'), 'Bei unterbrochenem Demo-Reset bleibt maintenance.flag zum Schutz aktiv');
        } finally {
            $this->removeDirectoryRecursive($tmpDir);
        }
    }

    private function testDemoResetSqlitePreservesMigrationSeedTables(): void
    {
        $this->setEnv('APP_DEMO_MODE', 'true');
        $tmpDir = $this->createTemporaryDemoWorkspace();

        try {
            $pdo = new MockDemoResetPdo('sqlite');
            $service = $this->createService($pdo, $tmpDir);
            $service->resetDemoInstance('sqlite_test');

            $execJoined = implode("\n", $pdo->execLog);
            $this->assertTrue(str_contains($execJoined, 'PRAGMA foreign_keys = OFF'), 'SQLite deaktiviert FK-Prüfung für Truncate');
            $this->assertTrue(str_contains($execJoined, 'PRAGMA foreign_keys = ON'), 'SQLite reaktiviert FK-Prüfung im finally-Block');
            $this->assertTrue(str_contains($execJoined, 'DELETE FROM "tickets"'), 'SQLite leert Bewegungsdaten (tickets)');
            $this->assertFalse(str_contains($execJoined, 'DELETE FROM "ai_task_configurations"'), 'SQLite bewahrt Migrations-Stammdaten (ai_task_configurations)');
            $this->assertFalse(str_contains($execJoined, 'DELETE FROM "change_templates"'), 'SQLite bewahrt Migrations-Stammdaten (change_templates)');
            $this->assertTrue(str_contains($execJoined, "DELETE FROM \"system_settings\" WHERE \"setting_key\" LIKE 'appearance.%'"), 'SQLite entfernt nur Demo-Overrides in system_settings');
        } finally {
            $this->removeDirectoryRecursive($tmpDir);
        }
    }

    private function testDemoApiControllerResponses(): void
    {
        $savedServer = $_SERVER;
        $tmpDir = $this->createTemporaryDemoWorkspace();
        $testIp = '198.51.100.42';
        \App\Core\RateLimiter::clear('api_demo_reset', $testIp);

        $captureJson = static function (callable $fn): array {
            $captured = ['status' => 0, 'payload' => []];
            Response::$jsonHandler = static function (array $data, int $status) use (&$captured): never {
                $captured = ['status' => $status, 'payload' => $data];
                throw new RuntimeException('__JSON_CAPTURED__');
            };
            try {
                $fn();
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== '__JSON_CAPTURED__') {
                    throw $e;
                }
            } finally {
                Response::$jsonHandler = null;
            }
            return $captured;
        };

        try {
            $strongToken = '0123456789abcdef0123456789abcdef01234567';
            $_SERVER['REMOTE_ADDR'] = $testIp;

            // 1. Deaktivierter Demo-Modus -> HTTP 404 (ohne DB-Zugriff)
            $this->setEnv('APP_DEMO_MODE', 'false');
            $this->setEnv('DEMO_RESET_TOKEN', $strongToken);
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI'] = '/api/demo/reset';
            $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $strongToken;
            unset($_SERVER['HTTP_X_DEMO_RESET_TOKEN']);

            $controllerNoDb = new DemoApiController();
            $res404 = $captureJson(static fn() => $controllerNoDb->reset(new Request()));
            $this->assertSame(404, $res404['status'], 'DemoApiController liefert 404 bei APP_DEMO_MODE=false');

            // 2. Falscher Token -> HTTP 403
            $this->setEnv('APP_DEMO_MODE', 'true');
            $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer wrong-token-value-12345678901234567890';
            $res403 = $captureJson(static fn() => $controllerNoDb->reset(new Request()));
            $this->assertSame(403, $res403['status'], 'DemoApiController liefert 403 bei ungültigem Token');

            // 3. Gültiger X-Demo-Reset-Token (Shared Hosting ohne Authorization-Header) -> HTTP 200
            unset($_SERVER['HTTP_AUTHORIZATION']);
            $_SERVER['HTTP_X_DEMO_RESET_TOKEN'] = $strongToken;
            $pdo = new MockDemoResetPdo('mysql');
            $service = $this->createService($pdo, $tmpDir);
            $controller = new DemoApiController($service);

            $res200 = $captureJson(static fn() => $controller->reset(new Request()));
            $this->assertSame(200, $res200['status'], 'DemoApiController liefert 200 bei gültigem X-Demo-Reset-Token');
            $this->assertSame('ok', $res200['payload']['status'] ?? '', 'DemoApiController liefert status=ok');

            // 4. Laufender Reset (Lock aktiv) -> HTTP 409 Conflict
            $lockHandle = fopen($tmpDir . '/storage/locks/demo_reset.lock', 'c+');
            $this->assertTrue(is_resource($lockHandle) && flock($lockHandle, LOCK_EX | LOCK_NB), 'Test-Lock aktiv');
            try {
                $res409 = $captureJson(static fn() => $controller->reset(new Request()));
                $this->assertSame(409, $res409['status'], 'DemoApiController liefert 409 Conflict bei parallelem Reset');
            } finally {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
        } finally {
            \App\Core\RateLimiter::clear('api_demo_reset', $testIp);
            Response::$jsonHandler = null;
            $_SERVER = $savedServer;
            $this->removeDirectoryRecursive($tmpDir);
        }
    }

    private function createTemporaryDemoWorkspace(): string
    {
        $tmpDir = sys_get_temp_dir() . '/sa_demo_reset_test_' . uniqid('', true);
        @mkdir($tmpDir . '/storage/appearance', 0775, true);
        @mkdir($tmpDir . '/storage/attachments', 0775, true);
        @mkdir($tmpDir . '/storage/uploads/changes', 0775, true);
        @mkdir($tmpDir . '/storage/procurement_attachments', 0775, true);
        @mkdir($tmpDir . '/storage/locks', 0775, true);
        @mkdir($tmpDir . '/app/storage', 0775, true);
        @mkdir($tmpDir . '/database/migrations/mysql', 0775, true);
        @mkdir($tmpDir . '/database/seeds', 0775, true);

        file_put_contents($tmpDir . '/storage/attachments/demo.txt', 'demo attachment');
        file_put_contents($tmpDir . '/storage/uploads/changes/plan.pdf', 'demo change upload');
        file_put_contents($tmpDir . '/storage/procurement_attachments/screenshot.png', 'png-bytes');
        file_put_contents($tmpDir . '/storage/procurement_attachments/.gitkeep', '');
        file_put_contents($tmpDir . '/storage/appearance.json', '{"color_scheme":"custom"}');
        file_put_contents($tmpDir . '/storage/maintenance.flag', '{"reason":"stale"}');
        file_put_contents($tmpDir . '/app/storage/maintenance.flag', '{"reason":"stale_alt"}');
        file_put_contents($tmpDir . '/storage/appearance/custom-scheme.css', ':root { --swatch-custom-primary: #ff00aa; }');
        file_put_contents(
            $tmpDir . '/database/migrations/mysql/001_mysql_test.sql',
            "-- Multi-Statement-Migration analog 001_init_core_rbac_audit.sql\n"
            . "SET NAMES utf8mb4;\n"
            . "SET FOREIGN_KEY_CHECKS = 0;\n"
            . "CREATE TABLE `t1` (`id` INT, `sep` VARCHAR(5) DEFAULT ';');\n"
            . "SET FOREIGN_KEY_CHECKS = 1;\n"
        );
        file_put_contents(
            $tmpDir . '/database/migrations/mysql/002_mysql_test.sql',
            "SET NAMES utf8mb4;\n"
            . "CREATE TABLE `t2` (`id` INT);\n"
            . "SET @sql_t2 = 'SELECT 1';\n"
            . "PREPARE stmt_t2 FROM @sql_t2;\n"
            . "EXECUTE stmt_t2;\n"
            . "DEALLOCATE PREPARE stmt_t2;\n"
        );
        $realSeeder = dirname(__DIR__, 2) . '/database/seeds/DatabaseSeeder.php';
        file_put_contents($tmpDir . '/database/seeds/DatabaseSeeder.php', "<?php\nrequire_once " . var_export($realSeeder, true) . ";\n");

        return $tmpDir;
    }

    private function removeDirectoryRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $entries = @scandir($dir);
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $path = $dir . '/' . $entry;
                if (is_dir($path) && !is_link($path)) {
                    $this->removeDirectoryRecursive($path);
                } else {
                    @unlink($path);
                }
            }
        }
        @rmdir($dir);
    }

    private function createService(PDO $pdo, ?string $baseDir = null): DemoModeService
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
            baseDir:            $baseDir,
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
