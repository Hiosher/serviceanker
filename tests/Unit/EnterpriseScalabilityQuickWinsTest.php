<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\Database;
use App\Core\RequestCache;
use App\DTOs\Problem\CreateProblemDto;
use App\DTOs\UpdateLocalizationSettingsDto;
use App\Enums\ChangeCategory;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\SystemModule;
use App\Enums\Urgency;
use App\Models\ChangeRequest;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ContractRepository;
use App\Repositories\ModuleRepository;
use App\Repositories\ProblemRepository;
use App\Repositories\SoftwareLicenseRepository;
use App\Repositories\TicketRepository;
use App\Services\LocaleService;
use App\Services\ModuleManagementService;
use App\Services\TicketService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\ScalabilityMockStatement')) {
    final class ScalabilityMockStatement extends PDOStatement
    {
        /** @var list<array<string|int, mixed>> */
        private array $rows = [];
        private int $cursor = 0;
        private mixed $scalar = null;
        private bool $hasScalar = false;

        /**
         * @param callable(string, array<string|int, mixed>): array{rows?: list<array<string|int, mixed>>, scalar?: mixed, has_scalar?: bool} $executor
         */
        public function __construct(
            private string $sql,
            private $executor,
        ) {}

        public function execute(?array $params = null): bool
        {
            $result = ($this->executor)($this->sql, $params ?? []);
            $this->rows = $result['rows'] ?? [];
            $this->cursor = 0;
            $this->hasScalar = (bool) ($result['has_scalar'] ?? false);
            $this->scalar = $result['scalar'] ?? null;
            return true;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            if (!isset($this->rows[$this->cursor])) {
                return false;
            }
            $row = $this->rows[$this->cursor++];
            if ($mode === PDO::FETCH_NUM) {
                return array_values($row);
            }
            return $row;
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            if ($mode === PDO::FETCH_COLUMN) {
                return array_map(static fn (array $r): mixed => array_values($r)[0] ?? null, $this->rows);
            }
            return $this->rows;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            if ($this->hasScalar) {
                return $this->scalar;
            }
            if (!isset($this->rows[$this->cursor])) {
                return false;
            }
            $row = array_values($this->rows[$this->cursor++]);
            return $row[$column] ?? false;
        }
    }
}

if (!class_exists('Tests\Unit\ScalabilityMockPdo')) {
    final class ScalabilityMockPdo extends PDO
    {
        public int $queryCount = 0;
        /** @var list<string> */
        public array $execLog = [];
        /** @var list<string> */
        public array $sqlLog = [];
        public bool $txActive = false;
        public int $lastId = 10;

        /** @var array<string, string> */
        public array $systemSettings = [];
        /** @var array<int, string> */
        public array $tickets = [];
        /** @var list<string> */
        public array $problems = [];
        /** @var list<string> */
        public array $changes = [];
        public int $ciCount = 0;
        /** @var list<array{end_date: string, cancellation_period_days: int}> */
        public array $activeContracts = [];
        public int $licenseAlertCount = 0;
        public int $pendingModuleRequests = 0;
        public ?string $lastLicenseExpiryLimitParam = null;

        public function __construct(
            private string $driverName = 'mysql',
        ) {}

        public function resetCounters(): void
        {
            $this->queryCount = 0;
            $this->execLog = [];
            $this->sqlLog = [];
        }

        public function getAttribute(int $attribute): mixed
        {
            if ($attribute === PDO::ATTR_DRIVER_NAME) {
                return $this->driverName;
            }
            return null;
        }

        public function inTransaction(): bool
        {
            return $this->txActive;
        }

        public function beginTransaction(): bool
        {
            $this->txActive = true;
            return true;
        }

        public function commit(): bool
        {
            $this->txActive = false;
            return true;
        }

        public function rollBack(): bool
        {
            $this->txActive = false;
            return true;
        }

        public function lastInsertId(?string $name = null): string|false
        {
            return (string) $this->lastId;
        }

        public function exec(string $statement): int|false
        {
            $this->execLog[] = $statement;
            return 0;
        }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            $stmt = $this->prepare($query);
            $stmt->execute([]);
            return $stmt;
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            $this->queryCount++;
            $this->sqlLog[] = $query;

            return new ScalabilityMockStatement($query, function (string $sql, array $params): array {
                // 1. system_settings (Module / Locale)
                if (str_contains($sql, '`system_settings`')) {
                    if (str_contains($sql, "LIKE 'module.%.enabled'")) {
                        $rows = [];
                        foreach ($this->systemSettings as $k => $v) {
                            if (str_starts_with($k, 'module.') && str_ends_with($k, '.enabled')) {
                                $rows[] = ['setting_key' => $k, 'setting_value' => $v];
                            }
                        }
                        return ['rows' => $rows];
                    }
                    if (str_contains($sql, "'app.default_locale'")) {
                        $rows = [];
                        foreach (['app.default_locale', 'app.enabled_locales', 'app.detect_browser_locale'] as $k) {
                            if (array_key_exists($k, $this->systemSettings)) {
                                $rows[] = ['setting_key' => $k, 'setting_value' => $this->systemSettings[$k]];
                            }
                        }
                        return ['rows' => $rows];
                    }
                    if (str_contains($sql, 'SELECT COUNT(*)')) {
                        $k = (string) ($params[':key'] ?? '');
                        return ['has_scalar' => true, 'scalar' => array_key_exists($k, $this->systemSettings) ? 1 : 0];
                    }
                    if (str_contains($sql, 'UPDATE `system_settings`') || str_contains($sql, 'INSERT INTO `system_settings`')) {
                        $k = (string) ($params[':key'] ?? '');
                        $v = (string) ($params[':val'] ?? $params[':value'] ?? '');
                        if ($k !== '') {
                            $this->systemSettings[$k] = $v;
                        }
                        return [];
                    }
                }

                // 2. audit_logs
                if (str_contains($sql, 'INSERT INTO `audit_logs`')) {
                    return [];
                }

                // 3. Dashboard-Aggregatabfragen
                if (str_contains($sql, 'SELECT COUNT(*) FROM `configuration_items`')) {
                    return ['has_scalar' => true, 'scalar' => $this->ciCount];
                }
                if (str_contains($sql, 'SELECT `end_date`, `cancellation_period_days`') && str_contains($sql, '`contracts`')) {
                    return ['rows' => $this->activeContracts];
                }
                if (str_contains($sql, 'FROM `software_licenses`') && str_contains($sql, 'SELECT COUNT(*)')) {
                    $this->lastLicenseExpiryLimitParam = isset($params[':expiring_limit']) ? (string) $params[':expiring_limit'] : null;
                    return ['has_scalar' => true, 'scalar' => $this->licenseAlertCount];
                }
                if (str_contains($sql, 'FROM `module_activation_requests`') && str_contains($sql, 'SELECT COUNT(*)')) {
                    return ['has_scalar' => true, 'scalar' => $this->pendingModuleRequests];
                }

                // 4. Ticketnummer-Update mit echter UNIQUE-Prüfung
                if (str_contains($sql, 'UPDATE `tickets`') && str_contains($sql, '`ticket_number` = :ticket_number')) {
                    $num = (string) ($params[':ticket_number'] ?? '');
                    $id = (int) ($params[':id'] ?? 0);
                    foreach ($this->tickets as $existingId => $existingNum) {
                        if ($existingId !== $id && $existingNum === $num) {
                            $e = new PDOException("SQLSTATE[23505]: Unique violation: duplicate key value '{$num}'");
                            $e->errorInfo = ['23505', 7, "duplicate key value '{$num}'"];
                            throw $e;
                        }
                    }
                    $this->tickets[$id] = $num;
                    return [];
                }

                // 5. Problem-Insert mit UNIQUE-Prüfung
                if (str_contains($sql, 'INSERT INTO `problems`')) {
                    $num = (string) ($params[':problem_number'] ?? '');
                    if (in_array($num, $this->problems, true)) {
                        $e = new PDOException("Duplicate entry '{$num}' for key 'problem_number'");
                        $e->errorInfo = ['23000', 1062, "Duplicate entry '{$num}'"];
                        throw $e;
                    }
                    $this->problems[] = $num;
                    $this->lastId++;
                    return [];
                }

                // 6. Change-Insert mit UNIQUE-Prüfung
                if (str_contains($sql, 'INSERT INTO `changes`')) {
                    $num = (string) ($params[':change_number'] ?? '');
                    if (in_array($num, $this->changes, true)) {
                        $e = new PDOException("Violation of UNIQUE KEY constraint '{$num}'");
                        $e->errorInfo = ['23000', 2627, "Violation of UNIQUE KEY constraint"];
                        throw $e;
                    }
                    $this->changes[] = $num;
                    $this->lastId++;
                    return [];
                }

                return [];
            });
        }
    }
}

/**
 * Unit- und Integrationstests für F-123: Enterprise-Skalierung Quick-Wins
 */
final class EnterpriseScalabilityQuickWinsTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testRequestCacheWeakMapIsolation();
        $this->testModuleManagementBulkPreloadQueryCount();
        $this->testLocaleServiceRequestCacheAndInvalidation();
        $this->testDashboardSqlAggregatesAccuracy();
        $this->testUniqueConstraintDetectionAcrossDialects();
        $this->testSavepointSyntaxForPgsqlAndSqlsrv();
        $this->testTicketNumberCollisionSavepointRetry();
        $this->testChangeAndProblemNumberCollisionRetry();
        $this->testHeartbeatTtlAndProbabilisticCleanup();
        $this->testEarlySessionReleaseAndFrontendVisibilityHooks();
        $this->testDockerOpcacheMailBatchSizeAndWorkerProfiles();

        RequestCache::clear();
        ModuleManagementService::clearCache();

        echo "[OK] EnterpriseScalabilityQuickWinsTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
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
                "Assertion failed ({$message}): expected " . var_export($expected, true)
                . ", got " . var_export($actual, true)
            );
        }
    }

    private function testRequestCacheWeakMapIsolation(): void
    {
        RequestCache::clear();

        $pdoA = new ScalabilityMockPdo('mysql');
        $pdoB = new ScalabilityMockPdo('pgsql');

        $calls = 0;
        $valA1 = RequestCache::remember($pdoA, 'k1', static function () use (&$calls): string {
            $calls++;
            return 'alpha';
        });
        $valA2 = RequestCache::remember($pdoA, 'k1', static function () use (&$calls): string {
            $calls++;
            return 'alpha-second';
        });
        $valB1 = RequestCache::remember($pdoB, 'k1', static function () use (&$calls): string {
            $calls++;
            return 'beta';
        });

        $this->assertSame('alpha', $valA1, 'RequestCache speichert Wert für PDO A');
        $this->assertSame('alpha', $valA2, 'RequestCache liefert gecachten Wert für PDO A');
        $this->assertSame('beta', $valB1, 'RequestCache isoliert strikt nach PDO-Instanz');
        $this->assertSame(2, $calls, 'Resolver wurde je PDO-Instanz genau einmal ausgeführt');

        RequestCache::set($pdoA, 'nav.count', 5);
        RequestCache::set($pdoA, 'nav.other', 9);
        RequestCache::forgetPrefix($pdoA, 'nav.');
        $this->assert(!RequestCache::has($pdoA, 'nav.count'), 'forgetPrefix entfernt passende Schlüssel');
        $this->assert(RequestCache::has($pdoA, 'k1'), 'forgetPrefix lässt fremde Schlüssel unberührt');

        RequestCache::forget($pdoA, 'k1');
        $this->assert(!RequestCache::has($pdoA, 'k1'), 'forget entfernt einzelnen Schlüssel');
        $this->assert(RequestCache::has($pdoB, 'k1'), 'forget auf PDO A beeinflusst PDO B nicht');
    }

    private function testModuleManagementBulkPreloadQueryCount(): void
    {
        RequestCache::clear();
        ModuleManagementService::clearCache();

        $pdo = new ScalabilityMockPdo('mysql');
        $pdo->systemSettings = [
            'module.ticketing.enabled'         => '1',
            'module.change_management.enabled' => '0',
            'module.scim.enabled'              => '1',
            'module.cmdb.enabled'              => '1',
        ];

        $savedEnv = [];
        foreach (SystemModule::cases() as $m) {
            $envKey = 'MODULE_' . strtoupper($m->value) . '_ENABLED';
            $savedEnv[$envKey] = [
                'getenv' => getenv($envKey),
                'hasEnv' => array_key_exists($envKey, $_ENV),
                'envVal' => $_ENV[$envKey] ?? null,
            ];
            putenv($envKey);
            unset($_ENV[$envKey]);
        }

        try {
            $service = new ModuleManagementService($pdo);
            $pdo->resetCounters();

            foreach (SystemModule::cases() as $module) {
                $service->isEnabled($module);
            }

            $this->assertSame(1, $pdo->queryCount, 'Alle Modul-Toggles werden in genau 1 gebündelten DB-Query geladen');
            $this->assertSame(true, $service->isEnabled(SystemModule::TICKETING), 'Ticketing ist aktiv');
            $this->assertSame(false, $service->isEnabled(SystemModule::CHANGE_MANAGEMENT), 'Change Management ist inaktiv');
            $this->assertSame(true, $service->isEnabled(SystemModule::SCIM), 'SCIM ist laut DB aktiv');

            $service2 = new ModuleManagementService($pdo);
            $this->assertSame(false, $service2->isEnabled(SystemModule::CHANGE_MANAGEMENT), 'Zweite Service-Instanz teilt Cache');
            $this->assertSame(1, $pdo->queryCount, 'Keine erneute DB-Abfrage durch zweite Service-Instanz');
        } finally {
            foreach ($savedEnv as $envKey => $state) {
                if ($state['getenv'] !== false) {
                    putenv($envKey . '=' . $state['getenv']);
                }
                if ($state['hasEnv']) {
                    $_ENV[$envKey] = $state['envVal'];
                }
            }
            ModuleManagementService::clearCache();
        }
    }

    private function testLocaleServiceRequestCacheAndInvalidation(): void
    {
        RequestCache::clear();

        $pdo = new ScalabilityMockPdo('mysql');
        $pdo->systemSettings = [
            'app.default_locale'        => 'de',
            'app.enabled_locales'       => '["de","en"]',
            'app.detect_browser_locale' => '0',
        ];

        $service1 = new LocaleService($pdo);
        $service2 = new LocaleService($pdo);
        $pdo->resetCounters();

        $s1 = $service1->getSettings();
        $s2 = $service2->getSettings();
        $s3 = $service2->getEnabledManifests();

        $this->assertSame('de', $s1->defaultLocale, 'Default-Locale geladen');
        $this->assertSame('de', $s2->defaultLocale, 'Zweite LocaleService-Instanz nutzt RequestCache');
        $this->assert(isset($s3['de'], $s3['en']), 'Aktivierte Manifeste enthalten de & en');
        $this->assertSame(1, $pdo->queryCount, 'LocaleService::getSettings() fragt system_settings pro Request genau einmal ab');

        $updated = $service1->updateSettings(new UpdateLocalizationSettingsDto(
            defaultLocale:       'en',
            enabledLocales:      ['en', 'de'],
            detectBrowserLocale: true,
            actorUserId:         1,
            ipAddress:           '127.0.0.1',
            userAgent:           'PHPUnit',
        ));
        $this->assertSame('en', $updated->defaultLocale, 'updateSettings invalidiert RequestCache und liefert neuen Wert');
        $this->assertSame('en', $service2->getSettings()->defaultLocale, 'Folgeabruf sieht aktualisierte Locale');
    }

    private function testDashboardSqlAggregatesAccuracy(): void
    {
        $pdo = new ScalabilityMockPdo('mysql');
        $pdo->ciCount = 1250;
        // Stichtag 2026-06-01:
        // 1) end 2026-09-01, Frist 30T -> Stichtag 2026-08-02 -> 62T <= 90 -> ZÄHLT
        // 2) end 2026-07-01, Frist 15T -> Stichtag 2026-06-16 -> 15T <= 30 -> ZÄHLT
        // 3) end 2027-06-01, Frist 30T -> Stichtag 2027-05-02 -> > 90T -> zählt NICHT
        $pdo->activeContracts = [
            ['end_date' => '2026-09-01', 'cancellation_period_days' => 30],
            ['end_date' => '2026-07-01', 'cancellation_period_days' => 15],
            ['end_date' => '2027-06-01', 'cancellation_period_days' => 30],
        ];
        $pdo->licenseAlertCount = 7;
        $pdo->pendingModuleRequests = 3;

        $refNow = new DateTimeImmutable('2026-06-01 12:00:00', new DateTimeZone('UTC'));
        $pdo->resetCounters();

        $ciCount = (new CmdbRepository($pdo))->countAll();
        $expiringContracts = (new ContractRepository($pdo))->countExpiringActiveContracts($refNow);
        $licenseAlerts = (new SoftwareLicenseRepository($pdo))->countAlertLicenses(30, $refNow);
        $pendingModules = (new ModuleRepository($pdo))->countPendingRequests();

        $this->assertSame(1250, $ciCount, 'CmdbRepository::countAll() liefert exakten Count > 500 ohne Objekt-Hydration');
        $this->assertSame(2, $expiringContracts, 'ContractRepository::countExpiringActiveContracts() zählt exakt gelbe & rote Verträge');
        $this->assertSame(7, $licenseAlerts, 'SoftwareLicenseRepository::countAlertLicenses() liefert Aggregatwert');
        $this->assertSame('2026-07-01', $pdo->lastLicenseExpiryLimitParam, 'Lizenz-Ablaufgrenze (+30 Tage) korrekt als UTC-Datum übergeben');
        $this->assertSame(3, $pendingModules, 'ModuleRepository::countPendingRequests() zählt nur pending-Anträge');
        $this->assertSame(4, $pdo->queryCount, 'Alle 4 Dashboard-Kennzahlen benötigen zusammen exakt 4 Queries');

        // DashboardController nutzt Aggregatmethoden statt count(findAll())
        $dashCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/DashboardController.php');
        $this->assert(!str_contains($dashCtrl, 'CmdbRepository($pdo))->findAll()'), 'DashboardController ruft kein CmdbRepository::findAll() mehr auf');
        $this->assert(str_contains($dashCtrl, '->countAll()'), 'DashboardController nutzt CmdbRepository::countAll()');
        $this->assert(str_contains($dashCtrl, '->countExpiringActiveContracts()'), 'DashboardController nutzt ContractRepository::countExpiringActiveContracts()');
        $this->assert(str_contains($dashCtrl, '->countAlertLicenses()'), 'DashboardController nutzt SoftwareLicenseRepository::countAlertLicenses()');
        $this->assert(str_contains($dashCtrl, '->countPendingRequests()'), 'DashboardController nutzt ModuleRepository::countPendingRequests()');
    }

    private function testUniqueConstraintDetectionAcrossDialects(): void
    {
        $pgDup = new PDOException('SQLSTATE[23505]: Unique violation');
        $pgDup->errorInfo = ['23505', 7, 'duplicate key value violates unique constraint'];
        $this->assert(Database::isUniqueConstraintViolation($pgDup), 'PostgreSQL 23505 erkannt');

        $mysqlDup = new PDOException('Duplicate entry');
        $mysqlDup->errorInfo = ['23000', 1062, "Duplicate entry 'INC#2026-12-29-0001' for key 'ticket_number'"];
        $this->assert(Database::isUniqueConstraintViolation($mysqlDup), 'MySQL 1062 erkannt');

        $mssqlDup1 = new PDOException('Violation of UNIQUE KEY constraint');
        $mssqlDup1->errorInfo = ['23000', 2627, 'Violation of UNIQUE KEY constraint'];
        $this->assert(Database::isUniqueConstraintViolation($mssqlDup1), 'MS SQL 2627 erkannt');

        $mssqlDup2 = new PDOException('Cannot insert duplicate key row');
        $mssqlDup2->errorInfo = ['23000', 2601, 'Cannot insert duplicate key row'];
        $this->assert(Database::isUniqueConstraintViolation($mssqlDup2), 'MS SQL 2601 erkannt');

        $sqliteDup = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: tickets.ticket_number');
        $sqliteDup->errorInfo = ['23000', 19, 'UNIQUE constraint failed: tickets.ticket_number'];
        $this->assert(Database::isUniqueConstraintViolation($sqliteDup), 'SQLite UNIQUE constraint failed erkannt');

        $sqliteNotNull = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 NOT NULL constraint failed: tickets.title');
        $sqliteNotNull->errorInfo = ['23000', 19, 'NOT NULL constraint failed: tickets.title'];
        $this->assert(!Database::isUniqueConstraintViolation($sqliteNotNull), 'NOT NULL Fehler wird NICHT fälschlich als UNIQUE erkannt');

        $mysqlFk = new PDOException('Cannot add or update a child row: a foreign key constraint fails');
        $mysqlFk->errorInfo = ['23000', 1452, 'Cannot add or update a child row'];
        $this->assert(!Database::isUniqueConstraintViolation($mysqlFk), 'Foreign-Key-Fehler (1452) wird NICHT als UNIQUE erkannt');
    }

    private function testSavepointSyntaxForPgsqlAndSqlsrv(): void
    {
        // PostgreSQL: SAVEPOINT / ROLLBACK TO SAVEPOINT / RELEASE SAVEPOINT
        $pg = new ScalabilityMockPdo('pgsql');
        $pg->beginTransaction();
        try {
            Database::runWithSavepoint($pg, static function (): void {
                throw new RuntimeException('boom');
            });
        } catch (RuntimeException) {
            // erwartet
        }
        $this->assert(count($pg->execLog) === 3, 'PostgreSQL Savepoint führt SAVEPOINT, ROLLBACK TO SAVEPOINT, RELEASE SAVEPOINT aus');
        $this->assert(str_starts_with($pg->execLog[0], 'SAVEPOINT sp_sa_'), 'PG nutzt SAVEPOINT');
        $this->assert(str_starts_with($pg->execLog[1], 'ROLLBACK TO SAVEPOINT sp_sa_'), 'PG nutzt ROLLBACK TO SAVEPOINT');
        $this->assert(str_starts_with($pg->execLog[2], 'RELEASE SAVEPOINT sp_sa_'), 'PG nutzt RELEASE SAVEPOINT');

        // MS SQL Server: SAVE TRANSACTION / ROLLBACK TRANSACTION (ohne RELEASE)
        $mssql = new ScalabilityMockPdo('sqlsrv');
        $mssql->beginTransaction();
        try {
            Database::runWithSavepoint($mssql, static function (): void {
                throw new RuntimeException('boom');
            });
        } catch (RuntimeException) {
            // erwartet
        }
        $this->assert(count($mssql->execLog) === 2, 'MS SQL Savepoint führt SAVE TRANSACTION und ROLLBACK TRANSACTION aus');
        $this->assert(str_starts_with($mssql->execLog[0], 'SAVE TRANSACTION sp_sa_'), 'MS SQL nutzt SAVE TRANSACTION');
        $this->assert(str_starts_with($mssql->execLog[1], 'ROLLBACK TRANSACTION sp_sa_'), 'MS SQL nutzt ROLLBACK TRANSACTION');
    }

    private function testTicketNumberCollisionSavepointRetry(): void
    {
        $pdo = new ScalabilityMockPdo('pgsql');
        $pdo->tickets = [
            1 => 'INC#2026-12-29-0001',
            2 => 'INC#2026-12-29-0002',
            3 => 'TEMP-3',
        ];

        $repo = new class($pdo) extends TicketRepository {
            public int $updateAttempts = 0;

            public function nextTicketNumber(string $prefix, DateTimeImmutable $date): string
            {
                // Simuliert veralteten REPEATABLE-READ-Snapshot: liefert immer noch 0001
                $dayStr = $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
                return sprintf('%s#%s-0001', strtoupper(trim($prefix)), $dayStr);
            }

            public function updateTicketNumber(int $ticketId, string $ticketNumber): void
            {
                $this->updateAttempts++;
                parent::updateTicketNumber($ticketId, $ticketNumber);
            }
        };

        $now = new DateTimeImmutable('2026-12-29 12:00:00', new DateTimeZone('UTC'));
        $pdo->beginTransaction();
        $assigned = $repo->assignUniqueTicketNumber(3, 'INC', $now, 10);
        $this->assert($pdo->inTransaction(), 'Offene Transaktion bleibt nach Savepoint-Retry intakt');
        $pdo->commit();

        $this->assertSame('INC#2026-12-29-0003', $assigned, 'Kollisions-Retry überspringt belegte Nummern 0001 & 0002');
        $this->assertSame(3, $repo->updateAttempts, 'Genau 3 Versuche (0001 Konflikt, 0002 Konflikt, 0003 Erfolg)');
        $this->assertSame('INC#2026-12-29-0003', $pdo->tickets[3], 'Vergebene Nummer dauerhaft im Store gesetzt');
    }

    private function testChangeAndProblemNumberCollisionRetry(): void
    {
        $now = new DateTimeImmutable('2026-12-29 12:00:00', new DateTimeZone('UTC'));

        // Problem-Kollision (MySQL 1062)
        $pdoPrb = new ScalabilityMockPdo('mysql');
        $pdoPrb->problems = ['PRB#2026-12-29-0001'];
        $problemRepo = new class($pdoPrb) extends ProblemRepository {
            public function nextProblemNumber(DateTimeImmutable $date): string
            {
                return sprintf('PRB#%s-0001', $date->format('Y-m-d'));
            }
        };

        $pdoPrb->beginTransaction();
        $prbRes = $problemRepo->insertWithUniqueNumber(
            new CreateProblemDto(
                serviceCenterId: 1,
                title:           'Race Condition Test Problem',
                description:     'Testbeschreibung für Savepoint-Retry',
                priority:        Priority::P3_MEDIUM,
                assignedUserId:  null,
                createdByUserId: 1,
            ),
            $now,
        );
        $pdoPrb->commit();
        $this->assertSame('PRB#2026-12-29-0002', $prbRes['problem_number'], 'ProblemRepository springt bei Konflikt auf PRB#...-0002');
        $this->assert($prbRes['id'] > 10, 'Problem erfolgreich eingefügt');

        // Change-Kollision (MS SQL 2627)
        $pdoChg = new ScalabilityMockPdo('sqlsrv');
        $changeRepo = new class($pdoChg) extends ChangeManagementRepository {
            public function nextChangeNumber(DateTimeImmutable $now): string
            {
                return sprintf('CHG#%s-0001', $now->format('Y-m-d'));
            }
        };

        $makeChange = static fn (string $num): ChangeRequest => new ChangeRequest(
            id:                       0,
            changeNumber:             $num,
            templateId:               null,
            serviceCenterId:          1,
            requesterId:              1,
            assignedUserId:           null,
            title:                    'Change Race Test',
            description:              'Change Beschreibung',
            changeCategory:           ChangeCategory::UPDATE,
            targetType:               ChangeTargetType::CMDB_ASSETS,
            deploymentTypeId:         null,
            riskLevel:                ChangeRiskLevel::LOW,
            impact:                   Impact::LOW,
            urgency:                  Urgency::LOW,
            priority:                 Priority::P4_LOW,
            changePhase:              ChangePhase::DRAFT,
            isEmergencyFastTrack:     false,
            emergencyJustification:   null,
            plannedStartAt:           $now,
            plannedEndAt:             $now->modify('+1 hour'),
            actualStartAt:            null,
            actualEndAt:              null,
            requiresDowntime:         false,
            estimatedDowntimeMinutes: 0,
            implementationPlan:       'Plan',
            rollbackPlan:             'Rollback',
            testPlan:                 null,
            communicationPlan:        null,
            customFields:             null,
            publishMaintenanceWindow: false,
            monitoredServiceId:       null,
            broadcastId:              null,
            relatedProblemId:         null,
            relatedKnownErrorId:      null,
            pirSummary:               null,
            outcome:                  null,
            pirCompletedByUserId:     null,
            pirCompletedAt:           null,
            createdAt:                $now,
            updatedAt:                $now,
        );

        $pdoChg->beginTransaction();
        $chg1 = $changeRepo->insertChangeWithUniqueNumber($makeChange, $now);
        $chg2 = $changeRepo->insertChangeWithUniqueNumber($makeChange, $now);
        $pdoChg->commit();

        $this->assertSame('CHG#2026-12-29-0001', $chg1['change_number'], 'Erster Change erhält 0001');
        $this->assertSame('CHG#2026-12-29-0002', $chg2['change_number'], 'Zweiter Change weicht bei Konflikt per Savepoint auf 0002 aus');
    }

    private function testHeartbeatTtlAndProbabilisticCleanup(): void
    {
        $this->assertSame(60, TicketService::HEARTBEAT_TTL_SECONDS, 'Heartbeat-TTL auf 60 s harmonisiert (passend zu 20-s-Intervall & MaintenanceModeService)');
        $this->assert(TicketService::HEARTBEAT_CLEANUP_PROBABILITY_DIVISOR >= 10, 'Globales ticket_locks-Cleanup läuft probabilistisch gedrosselt');

        $slaCron = (string) file_get_contents($this->rootDir . '/cli/cron_sla_check.php');
        $this->assert(
            str_contains($slaCron, 'deleteExpiredHeartbeats'),
            'cli/cron_sla_check.php räumt abgelaufene ticket_locks periodisch auf'
        );
    }

    private function testEarlySessionReleaseAndFrontendVisibilityHooks(): void
    {
        $controllers = [
            'app/Controllers/Api/CollisionController.php',
            'app/Controllers/GlobalSearchController.php',
            'app/Controllers/Api/SmartSearchApiController.php',
            'app/Controllers/Api/TicketAiApiController.php',
            'app/Controllers/Api/AppProcurementApiController.php',
            'app/Controllers/Api/VulnerabilityApiController.php',
            'app/Controllers/Api/MajorIncidentApiController.php',
        ];

        foreach ($controllers as $relPath) {
            $content = (string) file_get_contents($this->rootDir . '/' . $relPath);
            $this->assert(
                str_contains($content, 'Session::releaseLock()'),
                "{$relPath} gibt das PHP-Session-Dateilock frühzeitig frei"
            );
        }

        $collisionJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/collision.js');
        $this->assert(str_contains($collisionJs, 'HEARTBEAT_INTERVAL_MS = 20000'), 'collision.js nutzt 20-s-Heartbeat-Intervall');
        $this->assert(str_contains($collisionJs, 'document.hidden') && str_contains($collisionJs, 'visibilitychange'), 'collision.js pausiert in verborgenen Tabs');

        $miJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/major_incidents.js');
        $this->assert(str_contains($miJs, 'WAR_ROOM_POLL_INTERVAL_MS = 15000'), 'major_incidents.js nutzt 15-s-War-Room-Intervall');
        $this->assert(str_contains($miJs, 'document.hidden') && str_contains($miJs, 'visibilitychange'), 'major_incidents.js pausiert in verborgenen Tabs');
    }

    private function testDockerOpcacheMailBatchSizeAndWorkerProfiles(): void
    {
        $opcacheIni = (string) file_get_contents($this->rootDir . '/docker/php-opcache.ini');
        $this->assert(str_contains($opcacheIni, 'opcache.enable = 1'), 'docker/php-opcache.ini aktiviert OPcache');
        $this->assert(str_contains($opcacheIni, 'opcache.validate_timestamps = ${OPCACHE_VALIDATE_TIMESTAMPS}'), 'OPcache nutzt ENV-gesteuertes validate_timestamps');

        $dockerfile = (string) file_get_contents($this->rootDir . '/Dockerfile');
        $this->assert(str_contains($dockerfile, 'COPY docker/php-opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini'), 'Dockerfile bindet php-opcache.ini ein');
        $this->assert(str_contains($dockerfile, 'export OPCACHE_VALIDATE_TIMESTAMPS='), 'Entrypoint setzt OPCACHE_VALIDATE_TIMESTAMPS automatisch je Umgebung');

        $mailCron = (string) file_get_contents($this->rootDir . '/cli/cron_mail_queue.php');
        $this->assert(str_contains($mailCron, 'MAIL_QUEUE_BATCH_SIZE'), 'cron_mail_queue.php liest MAIL_QUEUE_BATCH_SIZE');

        $envExample = (string) file_get_contents($this->rootDir . '/.env.example');
        $this->assert(str_contains($envExample, 'OPCACHE_VALIDATE_TIMESTAMPS='), '.env.example dokumentiert OPCACHE_VALIDATE_TIMESTAMPS');
        $this->assert(str_contains($envExample, 'WORKER_PROFILE='), '.env.example dokumentiert WORKER_PROFILE');
        $this->assert(str_contains($envExample, 'MAIL_QUEUE_BATCH_SIZE='), '.env.example dokumentiert MAIL_QUEUE_BATCH_SIZE');

        $workerScript = escapeshellarg($this->rootDir . '/bin/worker.php');
        $phpBin = escapeshellarg(PHP_BINARY);

        $allOut = [];
        $fastOut = [];
        $slowOut = [];
        exec("{$phpBin} {$workerScript} list-periodic --profile=all", $allOut, $exitAll);
        exec("{$phpBin} {$workerScript} list-fast", $fastOut, $exitFast);
        exec("{$phpBin} {$workerScript} list-slow", $slowOut, $exitSlow);

        $this->assertSame(0, $exitAll, 'bin/worker.php list-periodic --profile=all Exit 0');
        $this->assertSame(0, $exitFast, 'bin/worker.php list-fast Exit 0');
        $this->assertSame(0, $exitSlow, 'bin/worker.php list-slow Exit 0');
        $this->assertSame(count($allOut), count($fastOut) + count($slowOut), 'fast + slow bilden eine vollständige Partition aller periodischen Jobs');
        $this->assertSame([], array_values(array_intersect($fastOut, $slowOut)), 'fast und slow sind disjunkt');
        $this->assert(in_array('cron_mail_queue.php', $fastOut, true), 'cron_mail_queue.php gehört zum fast-Profil');
        $this->assert(in_array('cron_sla_check.php', $fastOut, true), 'cron_sla_check.php gehört zum fast-Profil');
        $this->assert(in_array('cron_vulnerability_feed_sync.php', $slowOut, true), 'cron_vulnerability_feed_sync.php gehört zum slow-Profil');
        $this->assert(in_array('cron_vulnerability_recorrelate.php', $slowOut, true), 'cron_vulnerability_recorrelate.php gehört zum slow-Profil');
    }
}

(new EnterpriseScalabilityQuickWinsTest())->runAll();
