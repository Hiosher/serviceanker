<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Api\ExternalCmdbApiController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\CsvSafetyHelper;
use App\Core\Database;
use App\Core\Env;
use App\Core\QueryNormalizer;
use App\Core\Request;
use App\Core\Response;
use App\Core\UrlSafetyValidator;
use App\DTOs\OidcDiscoveryDto;
use App\Enums\CmdbProviderType;
use App\Enums\CmdbSyncMode;
use App\Exceptions\ValidationException;
use App\Models\CmdbExternalConnector;
use App\Models\OidcConfig;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbExternalConnectorRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ImportJobRepository;
use App\Repositories\IrmRepository;
use App\Repositories\OidcConfigRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\DatabaseGrantGeneratorService;
use App\Services\ExternalCmdbSyncService;
use App\Services\OidcAuthService;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Regressions-Suite für Sicherheits-, Multi-DBMS- und Konfigurations-Fixes.
 */
final class SecurityAndPortabilityRegressionTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        echo "Starte Regressions-Tests für Security & Multi-DBMS-Portabilität..." . PHP_EOL;

        $this->testUrlSafetyValidatorPoliciesAndAllowlist();
        $this->testCsvSafetyHelperFormulaNeutralization();
        $this->testQueryNormalizerDialects();
        $this->testDatabaseProductionCredentialGuard();
        $this->testGrantGeneratorEscapingAndRandomEnvPasswords();
        $this->testImportJobRepositoryColumnAllowlist();
        $this->testExternalCmdbWebhookAuthentication();
        $this->testOidcIdTokenSignatureAndClaimsValidation();
        $this->testEnvLoadUnreadableAndRepositoryUtcWarnings();

        echo "[OK] SecurityAndPortabilityRegressionTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertTrue(bool $cond, string $message): void
    {
        $this->assertions++;
        if (!$cond) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertFalse(bool $cond, string $message): void
    {
        $this->assertTrue(!$cond, $message);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                "Assertion fehlgeschlagen: {$message} (Erwartet: " . var_export($expected, true)
                . ', Erhalten: ' . var_export($actual, true) . ')'
            );
        }
    }

    private function testUrlSafetyValidatorPoliciesAndAllowlist(): void
    {
        $oldAllow = getenv('ALLOW_PRIVATE_NETWORK_URLS');
        $oldList  = getenv('PRIVATE_NETWORK_ALLOWLIST');

        try {
            putenv('ALLOW_PRIVATE_NETWORK_URLS=false');
            $_ENV['ALLOW_PRIVATE_NETWORK_URLS'] = 'false';
            putenv('PRIVATE_NETWORK_ALLOWLIST=');
            $_ENV['PRIVATE_NETWORK_ALLOWLIST'] = '';

            foreach ([
                'file:///etc/passwd',
                'ftp://files.example.com/archive.zip',
                'https://user:pass@example.com/webhook',
                'http://127.0.0.1/admin',
                'http://0x7f000001/admin',
                'http://0177.0.0.1/admin',
                'http://2130706433/admin',
                'http://10.20.30.40/api',
                'http://169.254.169.254/latest/meta-data/',
                'http://metadata.google.internal/computeMetadata/v1/',
            ] as $blockedUrl) {
                $threw = false;
                try {
                    UrlSafetyValidator::assertSafeOutgoingUrl($blockedUrl, false, false);
                } catch (ValidationException) {
                    $threw = true;
                }
                $this->assertTrue($threw, "URL muss blockiert werden: {$blockedUrl}");
            }

            // Metadaten-Endpunkte bleiben selbst mit ALLOW_PRIVATE_NETWORK_URLS=true blockiert
            putenv('ALLOW_PRIVATE_NETWORK_URLS=true');
            $_ENV['ALLOW_PRIVATE_NETWORK_URLS'] = 'true';
            $metaBlocked = false;
            try {
                UrlSafetyValidator::assertSafeOutgoingUrl('http://169.254.169.254/latest/meta-data/', true, false);
            } catch (ValidationException) {
                $metaBlocked = true;
            }
            $this->assertTrue($metaBlocked, 'Cloud-Metadaten bleiben trotz privater Freigabe gesperrt');

            // Gezielte On-Premise-Freigabe über CIDR-Allowlist
            putenv('ALLOW_PRIVATE_NETWORK_URLS=false');
            $_ENV['ALLOW_PRIVATE_NETWORK_URLS'] = 'false';
            putenv('PRIVATE_NETWORK_ALLOWLIST=10.50.0.0/16');
            $_ENV['PRIVATE_NETWORK_ALLOWLIST'] = '10.50.0.0/16';

            $allowed = UrlSafetyValidator::assertSafeOutgoingUrl('https://10.50.1.25/idoit/src/jsonrpc.php', false, false);
            $this->assertSame(['10.50.1.25'], $allowed['resolved_ips'], 'Allowlist-IP wird freigegeben');

            $otherPrivateBlocked = false;
            try {
                UrlSafetyValidator::assertSafeOutgoingUrl('https://192.168.1.10/webhook', false, false);
            } catch (ValidationException) {
                $otherPrivateBlocked = true;
            }
            $this->assertTrue($otherPrivateBlocked, 'Nicht gelistetes privates Subnetz bleibt gesperrt');

            // UI-URL-Validierung & Trusted-Proxy CIDR-Abgleich
            $jsBlocked = false;
            try {
                UrlSafetyValidator::assertSafeHttpUrl('javascript:alert(1)', 'Bridge-URL');
            } catch (ValidationException) {
                $jsBlocked = true;
            }
            $this->assertTrue($jsBlocked, 'javascript:-URI wird durch assertSafeHttpUrl abgelehnt');
            $this->assertSame('https://meet.example.com/room', UrlSafetyValidator::assertSafeHttpUrl(' https://meet.example.com/room '), 'HTTPS-URL akzeptiert');
            $this->assertTrue(UrlSafetyValidator::ipMatchesAllowlist('172.18.0.5', '172.16.0.0/12,10.0.0.1'), 'CIDR-Match funktioniert');
            $this->assertFalse(UrlSafetyValidator::ipMatchesAllowlist('8.8.8.8', '172.16.0.0/12,10.0.0.1'), 'Fremde IP matcht nicht');
        } finally {
            if ($oldAllow !== false) {
                putenv("ALLOW_PRIVATE_NETWORK_URLS={$oldAllow}");
                $_ENV['ALLOW_PRIVATE_NETWORK_URLS'] = $oldAllow;
            } else {
                putenv('ALLOW_PRIVATE_NETWORK_URLS');
                unset($_ENV['ALLOW_PRIVATE_NETWORK_URLS']);
            }
            if ($oldList !== false) {
                putenv("PRIVATE_NETWORK_ALLOWLIST={$oldList}");
                $_ENV['PRIVATE_NETWORK_ALLOWLIST'] = $oldList;
            } else {
                putenv('PRIVATE_NETWORK_ALLOWLIST');
                unset($_ENV['PRIVATE_NETWORK_ALLOWLIST']);
            }
        }
    }

    private function testCsvSafetyHelperFormulaNeutralization(): void
    {
        $this->assertSame("'=CMD|' /C calc'!A0", CsvSafetyHelper::sanitizeCell("=CMD|' /C calc'!A0"), 'Gleichheitszeichen wird neutralisiert');
        $this->assertSame("'+SUM(1,2)", CsvSafetyHelper::sanitizeCell('+SUM(1,2)'), 'Plus wird neutralisiert');
        $this->assertSame("'-2+3", CsvSafetyHelper::sanitizeCell('-2+3'), 'Minus wird neutralisiert');
        $this->assertSame("'@SUM(A1:A2)", CsvSafetyHelper::sanitizeCell('@SUM(A1:A2)'), 'At-Zeichen wird neutralisiert');
        $this->assertSame("' =cmd()", CsvSafetyHelper::sanitizeCell(' =cmd()'), 'Führendes Leerzeichen vor Formel wird neutralisiert');
        $this->assertSame('Normaler Ticket-Titel', CsvSafetyHelper::sanitizeCell('Normaler Ticket-Titel'), 'Harmloser Text bleibt unverändert');
        $this->assertSame('', CsvSafetyHelper::sanitizeCell(null), 'null liefert leeren String');
    }

    private function testQueryNormalizerDialects(): void
    {
        $sql = 'SELECT `id`, CAST(`prio` AS UNSIGNED) AS p FROM `tickets` WHERE `d` >= CURRENT_DATE() LIMIT 10 OFFSET 20';

        $sqlsrv = QueryNormalizer::normalize($sql, 'sqlsrv');
        $this->assertTrue(str_contains($sqlsrv, 'TRY_CAST("prio" AS BIGINT)'), 'SQLSRV CAST UNSIGNED normalisiert');
        $this->assertTrue(str_contains($sqlsrv, 'CAST(GETUTCDATE() AS DATE)'), 'SQLSRV CURRENT_DATE() normalisiert');
        $this->assertTrue(str_contains($sqlsrv, 'OFFSET 20 ROWS FETCH NEXT 10 ROWS ONLY'), 'SQLSRV LIMIT/OFFSET normalisiert');

        $pgsql = QueryNormalizer::normalize($sql, 'pgsql');
        $this->assertTrue(str_contains($pgsql, 'CAST("prio" AS BIGINT)'), 'PGSQL CAST UNSIGNED normalisiert');
        $this->assertTrue(str_contains($pgsql, 'CURRENT_DATE'), 'PGSQL CURRENT_DATE() normalisiert');

        $sqlite = QueryNormalizer::normalize($sql, 'sqlite');
        $this->assertTrue(str_contains($sqlite, 'CAST(`prio` AS INTEGER)'), 'SQLite CAST UNSIGNED normalisiert');
        $this->assertTrue(str_contains($sqlite, "DATE('now')"), 'SQLite CURRENT_DATE() normalisiert');
    }

    private function testDatabaseProductionCredentialGuard(): void
    {
        $oldEnv = getenv('APP_ENV');
        try {
            putenv('APP_ENV=production');
            $_ENV['APP_ENV'] = 'production';

            foreach (['secret_password', 'root_secret', ''] as $weakPass) {
                $threw = false;
                try {
                    Database::createConnection([
                        'driver'   => 'mysql',
                        'host'     => '127.0.0.1',
                        'port'     => 3306,
                        'database' => 'serviceanker',
                        'username' => 'serviceanker_user',
                        'password' => $weakPass,
                    ]);
                } catch (RuntimeException) {
                    $threw = true;
                }
                $this->assertTrue($threw, 'Produktivmodus lehnt Standard-/leeres DB-Passwort ab');
            }
        } finally {
            if ($oldEnv !== false) {
                putenv("APP_ENV={$oldEnv}");
                $_ENV['APP_ENV'] = $oldEnv;
            } else {
                putenv('APP_ENV');
                unset($_ENV['APP_ENV']);
            }
        }
    }

    private function testGrantGeneratorEscapingAndRandomEnvPasswords(): void
    {
        $svc = new DatabaseGrantGeneratorService();
        $sql = $svc->generate(
            driver:           'mysql',
            database:         'sa_db',
            appUser:          'sa_app',
            appPassword:      "Pass\\With'Quote\\",
            migratorUser:     'sa_mig',
            migratorPassword: 'Mig\\Secret\'1!',
            auditorUser:      null,
            auditorPassword:  null,
        );

        $this->assertTrue(
            str_contains($sql, "IDENTIFIED BY 'Pass\\\\With''Quote\\\\'"),
            'MySQL Grant-Generator escapet Backslashes und Hochkommata per Standard-SQL-Verdopplung (\'\') sicher (SA-L01)'
        );

        $envSnippet = $svc->generateEnvSnippet('c', 'sa_app', null, 'sa_mig', null, 'sa_aud', null);
        $this->assertFalse(str_contains($envSnippet, 'secret_password'), 'Env-Snippet enthält kein statisches secret_password');
        $this->assertFalse(str_contains($envSnippet, 'secret_migrator_password'), 'Env-Snippet enthält kein statisches secret_migrator_password');
        $this->assertFalse(str_contains($envSnippet, 'secret_auditor_password'), 'Env-Snippet enthält kein statisches secret_auditor_password');
    }

    private function testImportJobRepositoryColumnAllowlist(): void
    {
        $mockPdo = new class extends PDO {
            public function __construct() {}
        };
        $repo = new ImportJobRepository($mockPdo);

        $threw = false;
        try {
            $repo->update(1, ['status = "failed"; DROP TABLE users; --' => 'x']);
        } catch (InvalidArgumentException) {
            $threw = true;
        }
        $this->assertTrue($threw, 'ImportJobRepository::update lehnt nicht erlaubte Spaltennamen ab');
    }

    private function testExternalCmdbWebhookAuthentication(): void
    {
        $oldJsonHandler = Response::$jsonHandler;
        $oldPost = $_POST;
        $oldGet = $_GET;
        $oldServer = $_SERVER;
        $oldEnv = getenv('APP_ENV');
        $oldKey = getenv('APP_KEY');

        try {
            putenv('APP_ENV=local');
            putenv('APP_KEY=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef');
            $_ENV['APP_ENV'] = 'local';
            $_ENV['APP_KEY'] = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

            $syncCalls = 0;
            $syncMock = new class($syncCalls) extends ExternalCmdbSyncService {
                public function __construct(public int &$calls) {}
                public function syncConnector(int $connectorId, ?int $actorUserId = null): array {
                    $this->calls++;
                    return ['created' => 1, 'updated' => 0, 'conflicts' => 0, 'total' => 1];
                }
            };

            $encSecret = Crypto::encrypt('super-webhook-secret-2026') ?? '';
            $connectorWithSecret = new CmdbExternalConnector(
                id: 1, name: 'i-doit', provider: CmdbProviderType::IDOIT,
                apiUrl: 'https://idoit.example.com/src/jsonrpc.php',
                apiKeyEncrypted: 'enc', tenantId: null, isActive: true,
                syncMode: CmdbSyncMode::BIDIRECTIONAL, syncIntervalMinutes: 60,
                attributeMapping: null, filterCriteria: null,
                lastSyncRunAt: null, lastSyncStatus: null, lastErrorMessage: null,
                createdAt: new DateTimeImmutable(), updatedAt: new DateTimeImmutable(),
                webhookSecretEncrypted: $encSecret,
            );
            $connectorWithoutSecret = new CmdbExternalConnector(
                id: 2, name: 'i-doit-nosecret', provider: CmdbProviderType::IDOIT,
                apiUrl: 'https://idoit.example.com/src/jsonrpc.php',
                apiKeyEncrypted: 'enc', tenantId: null, isActive: true,
                syncMode: CmdbSyncMode::BIDIRECTIONAL, syncIntervalMinutes: 60,
                attributeMapping: null, filterCriteria: null,
                lastSyncRunAt: null, lastSyncStatus: null, lastErrorMessage: null,
                createdAt: new DateTimeImmutable(), updatedAt: new DateTimeImmutable(),
                webhookSecretEncrypted: null,
            );

            $connectorRepo = new class($connectorWithSecret, $connectorWithoutSecret) extends CmdbExternalConnectorRepository {
                public function __construct(
                    private CmdbExternalConnector $withSecret,
                    private CmdbExternalConnector $withoutSecret,
                ) {}
                public function findById(int $id): ?CmdbExternalConnector {
                    return match ($id) {
                        1 => $this->withSecret,
                        2 => $this->withoutSecret,
                        default => null,
                    };
                }
            };

            $replayDir = sys_get_temp_dir() . '/sa_webhook_replay_reg_' . bin2hex(random_bytes(4));
            $rlDir = sys_get_temp_dir() . '/sa_webhook_rl_reg_' . bin2hex(random_bytes(4));
            $controller = new ExternalCmdbApiController($syncMock, $connectorRepo, $replayDir, $rlDir);

            $capturedStatus = 0;
            $capturedPayload = [];
            Response::$jsonHandler = static function (array $data, int $status) use (&$capturedStatus, &$capturedPayload): never {
                $capturedStatus = $status;
                $capturedPayload = $data;
                throw new RuntimeException('JSON_CAPTURED');
            };

            // 1. Connector ohne Webhook-Secret wird einheitlich mit HTTP 401 abgewiesen (kein Connector-Enumeration-Leak, LOW-07)
            $_POST = ['connector_id' => 2];
            $_GET = [];
            $_SERVER = [];
            try {
                $controller->webhook(new Request());
            } catch (RuntimeException) {}
            $this->assertSame(401, $capturedStatus, 'Connector ohne Webhook-Secret liefert einheitliches HTTP 401');

            // 2. Unsigniertes Bearer-Token wird strikt abgewiesen (401, M-03 / F-119)
            $_POST = ['connector_id' => 1];
            $_SERVER = ['HTTP_AUTHORIZATION' => 'Bearer super-webhook-secret-2026'];
            try {
                $controller->webhook(new Request());
            } catch (RuntimeException) {}
            $this->assertSame(401, $capturedStatus, 'Unsigniertes Webhook-Bearer-Token liefert HTTP 401');

            // 3. HMAC ohne X-Webhook-Timestamp wird abgewiesen (401, M-03 / F-119)
            $plainHmac = hash_hmac('sha256', '', 'super-webhook-secret-2026');
            $_SERVER = ['HTTP_X_HUB_SIGNATURE_256' => 'sha256=' . $plainHmac];
            $capturedStatus = 0;
            try {
                $controller->webhook(new Request());
            } catch (RuntimeException) {}
            $this->assertSame(401, $capturedStatus, 'HMAC ohne X-Webhook-Timestamp liefert HTTP 401');

            // 4. Gültige HMAC-SHA256-Signatur über "<timestamp>.<body>" mit aktuellem X-Webhook-Timestamp wird akzeptiert (200)
            $ts = (string) time();
            $stampedHmac = hash_hmac('sha256', $ts . '.', 'super-webhook-secret-2026');
            $_SERVER = [
                'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
                'HTTP_X_HUB_SIGNATURE_256' => 'sha256=' . $stampedHmac,
            ];
            $capturedStatus = 0;
            try {
                $controller->webhook(new Request());
            } catch (RuntimeException) {}
            $this->assertSame(200, $capturedStatus, 'Gültige zeitgestempelte HMAC-Signatur liefert HTTP 200');
            $this->assertSame(1, $syncCalls, 'Sync wurde genau einmal ausgeführt');

            // 5. Unmittelbarer Replay derselben Signatur wird abgewiesen (401, M-03 / F-119)
            $capturedStatus = 0;
            try {
                $controller->webhook(new Request());
            } catch (RuntimeException) {}
            $this->assertSame(401, $capturedStatus, 'Replay derselben Webhook-Signatur wird abgewiesen (401)');
            $this->assertSame(1, $syncCalls, 'Sync wurde bei Replay nicht erneut ausgeführt');

            foreach (glob($replayDir . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($replayDir);
            foreach (glob($rlDir . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($rlDir);
        } finally {
            Response::$jsonHandler = $oldJsonHandler;
            $_POST = $oldPost;
            $_GET = $oldGet;
            $_SERVER = $oldServer;
            if ($oldEnv !== false) {
                putenv("APP_ENV={$oldEnv}");
                $_ENV['APP_ENV'] = $oldEnv;
            } else {
                putenv('APP_ENV');
                unset($_ENV['APP_ENV']);
            }
            if ($oldKey !== false) {
                putenv("APP_KEY={$oldKey}");
                $_ENV['APP_KEY'] = $oldKey;
            } else {
                putenv('APP_KEY');
                unset($_ENV['APP_KEY']);
            }
        }
    }

    private function testOidcIdTokenSignatureAndClaimsValidation(): void
    {
        $mockPdo = new class extends PDO {
            public function __construct() {}
        };
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return (new DateTimeImmutable())->setTimestamp(1700000000);
            }
        };
        $userRepo = new class($mockPdo) extends UserRepository {
            public function __construct(PDO $pdo) {}
        };
        $oidcRepo = new class($mockPdo) extends OidcConfigRepository {
            public function __construct(PDO $pdo) {}
        };
        $roleRepo = new class($mockPdo) extends RoleRepository {
            public function __construct(PDO $pdo) {}
        };
        $auditRepo = new class($mockPdo) extends AuditLogRepository {
            public function __construct(PDO $pdo) {}
        };
        $auditLogger = new AuditLoggerService($auditRepo, $clock);

        $svc = new OidcAuthService(
            pdo:                  $mockPdo,
            userRepository:       $userRepo,
            oidcConfigRepository: $oidcRepo,
            roleRepository:       $roleRepo,
            auditLogger:          $auditLogger,
            clock:                $clock,
            httpTransport:        static fn(string $u, string $m, array $h, ?string $b): array => ['status' => 404, 'body' => '', 'headers' => []],
        );

        $disc = new OidcDiscoveryDto(
            issuer:                'https://idp.example.com',
            authorizationEndpoint: 'https://idp.example.com/auth',
            tokenEndpoint:         'https://idp.example.com/token',
            jwksUri:               'https://idp.example.com/keys',
        );
        $config = new OidcConfig(
            id: 1, providerName: 'IdP', isEnabled: true,
            discoveryUrl: 'https://idp.example.com/.well-known/openid-configuration',
            clientId: 'sa-client', clientSecretEncrypted: 'enc',
            scopes: 'openid email', claimMapping: [], defaultRoleId: 1,
            defaultRoleName: 'Requester', enforceMfaRoles: [],
            createdAt: new DateTimeImmutable(), updatedAt: new DateTimeImmutable(),
        );

        $b64u = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $noneToken = $b64u('{"alg":"none","typ":"JWT"}') . '.' . $b64u('{"sub":"admin","iss":"https://idp.example.com","aud":"sa-client","exp":1700003600}') . '.sig';

        $rejectedAlgNone = false;
        try {
            $svc->verifyAndDecodeIdToken($noneToken, $config, $disc);
        } catch (ValidationException) {
            $rejectedAlgNone = true;
        }
        $this->assertTrue($rejectedAlgNone, 'Unsicheres ID-Token mit alg=none wird abgelehnt');

        $noJwksDisc = new OidcDiscoveryDto(
            issuer:                'https://idp.example.com',
            authorizationEndpoint: 'https://idp.example.com/auth',
            tokenEndpoint:         'https://idp.example.com/token',
            jwksUri:               null,
        );
        $rs256Token = $b64u('{"alg":"RS256","typ":"JWT"}') . '.' . $b64u('{"sub":"123","exp":1700003600}') . '.fakesig';
        $rejectedNoJwks = false;
        try {
            $svc->verifyAndDecodeIdToken($rs256Token, $config, $noJwksDisc);
        } catch (ValidationException) {
            $rejectedNoJwks = true;
        }
        $this->assertTrue($rejectedNoJwks, 'ID-Token ohne jwks_uri im Discovery-Dokument wird abgelehnt');
    }

    private function testEnvLoadUnreadableAndRepositoryUtcWarnings(): void
    {
        $warnings = [];
        set_error_handler(static function (int $severity, string $message, string $file, int $line) use (&$warnings): bool {
            if ((error_reporting() & $severity) !== 0) {
                $warnings[] = "{$message} ({$file}:{$line})";
            }
            return true;
        });

        $tmpDir = sys_get_temp_dir() . '/sa_env_perm_' . bin2hex(random_bytes(4));
        @mkdir($tmpDir, 0700, true);
        $envFile = $tmpDir . '/.env';
        $fallbackFile = $tmpDir . '/.env.serviceanker';
        $testKey = 'SA_ENV_FALLBACK_TEST_' . strtoupper(bin2hex(random_bytes(4)));

        try {
            // 1. Nicht lesbare .env darf keine PHP-Warning auslösen (chmod 0600 Host-User vs. www-data)
            file_put_contents($envFile, "{$testKey}=from_unreadable\n");
            @chmod($envFile, 0000);
            if (!is_readable($envFile)) {
                Env::load($envFile);
                $this->assertSame([], $warnings, 'Env::load() erzeugt bei nicht lesbarer .env keine PHP-Warnung');
                $this->assertSame(null, Env::get($testKey), 'Nicht lesbare .env wird still übersprungen');

                // Fallback auf lesbare .env.serviceanker greift weiterhin
                file_put_contents($fallbackFile, "{$testKey}=from_fallback\n");
                Env::load($envFile);
                $this->assertSame([], $warnings, 'Env::load()-Fallback auf .env.serviceanker erzeugt keine PHP-Warnung');
                $this->assertSame('from_fallback', Env::get($testKey), 'Lesbare .env.serviceanker wird als Fallback geladen');
            }

            // 2. IrmRepository::findCampaignsForReviewer() ohne $nowUtc erzeugt kein Undefined property $utc
            $mockPdo = new class extends PDO {
                public function __construct() {}
                public function prepare(string $query, array $options = []): \PDOStatement|false
                {
                    return new class extends \PDOStatement {
                        public function execute(?array $params = null): bool { return true; }
                        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
                        public function fetchColumn(int $column = 0): mixed { return false; }
                    };
                }
                public function lastInsertId(?string $name = null): string { return '77'; }
            };

            $irmRepo = new IrmRepository($mockPdo);
            $campaigns = $irmRepo->findCampaignsForReviewer(5);
            $this->assertSame([], $campaigns, 'IrmRepository::findCampaignsForReviewer() läuft ohne $nowUtc fehlerfrei');

            // 3. CmdbRepository::linkTicketToAsset() erzeugt kein Undefined property $utc
            $cmdbRepo = new CmdbRepository($mockPdo);
            $linkId = $cmdbRepo->linkTicketToAsset(10, 20);
            $this->assertSame(77, $linkId, 'CmdbRepository::linkTicketToAsset() läuft fehlerfrei');

            $this->assertSame([], $warnings, 'Weder Env::load() noch IrmRepository/CmdbRepository erzeugen PHP-Warnungen');
        } finally {
            restore_error_handler();
            putenv($testKey);
            unset($_ENV[$testKey]);
            @chmod($envFile, 0600);
            @unlink($envFile);
            @unlink($fallbackFile);
            @rmdir($tmpDir);
        }
    }
}
