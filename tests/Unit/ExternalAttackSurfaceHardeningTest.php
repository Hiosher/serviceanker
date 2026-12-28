<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once __DIR__ . '/../../app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));

use App\Controllers\Api\ExternalCmdbApiController;
use App\Controllers\Api\ScimApiController;
use App\Controllers\LocaleController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\DTOs\Csat\SubmitFeedbackDto;
use App\DTOs\MonitoringAlertDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\CmdbProviderType;
use App\Enums\CmdbSyncMode;
use App\Enums\LdapEncryption;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\ScimException;
use App\Exceptions\ValidationException;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Models\CmdbApiKey;
use App\Models\CmdbExternalConnector;
use App\Models\ConfigurationItem;
use App\Models\LdapConfig;
use App\Models\LdapUserRecord;
use App\Models\MonitoringApiToken;
use App\Models\Role;
use App\Models\TicketFeedback;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbApiKeyRepository;
use App\Repositories\CmdbExternalConnectorRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CsatRepository;
use App\Repositories\LdapConfigRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\MonitoringTokenRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\CmdbDiscoveryService;
use App\Services\CsatService;
use App\Services\ExternalCmdbSyncService;
use App\Services\ImapIngestService;
use App\Services\LdapAuthService;
use App\Services\LdapClientService;
use App\Services\ModuleManagementService;
use App\Services\MonitoringIngestService;
use App\Services\MsGraphClientService;
use App\Services\ScimProvisioningService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * Zero-Dependency Mock-PDO für isolierte Unit-Tests ohne PDO-Treiber (F-119).
 */
final class F119MockStmt extends PDOStatement
{
    public function __construct(
        private readonly int $affectedRows = 1,
        private readonly array $rows = [],
    ) {}

    public function execute(?array $params = null): bool { return true; }
    public function rowCount(): int { return $this->affectedRows; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if (!isset($this->rows[0]) || !is_array($this->rows[0])) {
            return false;
        }
        $vals = array_values($this->rows[0]);
        return $vals[$column] ?? false;
    }
}

final class F119Clock implements ClockInterface
{
    public function __construct(private readonly DateTimeImmutable $now) {}
    public function now(): DateTimeImmutable { return $this->now; }
}

final class F119MockPdo extends PDO
{
    private bool $inTx = false;
    /** @var list<string> */
    public array $queries = [];
    /** @var list<int> */
    public array $rowCountQueue = [];

    public function __construct() {}
    public function beginTransaction(): bool { $this->inTx = true; return true; }
    public function commit(): bool { $this->inTx = false; return true; }
    public function rollBack(): bool { $this->inTx = false; return true; }
    public function inTransaction(): bool { return $this->inTx; }
    public function lastInsertId(?string $name = null): string|false { return '1'; }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        $rc = $this->rowCountQueue !== [] ? array_shift($this->rowCountQueue) : 1;
        return new F119MockStmt($rc);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->queries[] = $query;
        return new F119MockStmt(0);
    }
}

/**
 * Sicherheits- & Regressionstests für F-119 (Härtung der äußeren Angriffsfläche:
 * H-02, H-03, M-01, M-02, M-03, L-01, L-02, L-03, L-04).
 */
final class ExternalAttackSurfaceHardeningTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
        Autoloader::register($this->rootDir);
    }

    public function runAll(): void
    {
        $this->testH02LazySessionsStatelessGuestCsrfAndIntendedUrl();
        $this->testH03MailIngestPoisonPillIsolationAndMimePreFetchLimits();
        $this->testM01RateLimiterFailClosedScimOidcLoginPairAndLocale();
        $this->testM02IisWebConfigConditionalCsp();
        $this->testM03WebhookReplayCacheAndMachineApiScopes();
        $this->testL01RequestHostTrustedHostsFailClosed();
        $this->testL02LocaleCookieHttpsFallbackAndEnvExample();
        $this->testL03CsatAtomicSingleSubmitRaceProtection();
        $this->testL04LdapGenericErrorMessagesAndInternalAuditLog();

        echo "[OK] ExternalAttackSurfaceHardeningTest: Alle {$this->assertions} Assertions bestanden." . PHP_EOL;
    }

    private function assertTrue(bool $cond, string $msg): void
    {
        if (!$cond) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$msg}");
        }
        $this->assertions++;
    }

    private function assertSame(mixed $expected, mixed $actual, string $msg): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(
                "Assertion fehlgeschlagen ({$msg}): erwartet " . var_export($expected, true) . ', erhalten ' . var_export($actual, true)
            );
        }
        $this->assertions++;
    }

    private function createTempDir(string $prefix): string
    {
        $dir = sys_get_temp_dir() . '/' . $prefix . '_' . bin2hex(random_bytes(5));
        mkdir($dir, 0750, true);
        return $dir;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '/*') ?: [] as $item) {
            if (is_dir($item)) {
                $this->removeDir($item);
            } else {
                @unlink($item);
            }
        }
        @rmdir($dir);
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withEnv(array $overrides, callable $callback): mixed
    {
        $previous = [];
        foreach ($overrides as $k => $v) {
            $previous[$k] = [
                'getenv' => getenv($k),
                'hasEnv' => array_key_exists($k, $_ENV),
                'envVal' => $_ENV[$k] ?? null,
            ];
            if ($v === null) {
                putenv($k);
                unset($_ENV[$k]);
            } else {
                putenv("{$k}={$v}");
                $_ENV[$k] = $v;
            }
        }

        try {
            return $callback();
        } finally {
            foreach ($previous as $k => $state) {
                if ($state['getenv'] !== false) {
                    putenv("{$k}={$state['getenv']}");
                } else {
                    putenv($k);
                }
                if ($state['hasEnv']) {
                    $_ENV[$k] = $state['envVal'];
                } else {
                    unset($_ENV[$k]);
                }
            }
        }
    }

    // =========================================================================
    // H-02: Lazy Session Start & signiertes zustandsloses Gast-CSRF-/Intended-Cookie
    // =========================================================================

    private function testH02LazySessionsStatelessGuestCsrfAndIntendedUrl(): void
    {
        $indexSrc = (string) file_get_contents($this->rootDir . '/public/index.php');
        $this->assertTrue(str_contains($indexSrc, 'isStatelessPublicAsset'), 'H-02: index.php klassifiziert statische Public-Assets');
        $this->assertTrue(str_contains($indexSrc, 'Session::hasResumableSessionCookie('), 'H-02: index.php startet Session nur bei wiederaufnehmbarem Session-Cookie');
        $this->assertTrue(!str_contains($indexSrc, "=== '/api/broadcasts/active'"), 'H-02: /api/broadcasts/active bleibt fuer bestehende Sessions auswertbar');

        $oldCookie = $_COOKIE;
        $oldSession = $_SESSION ?? [];
        $tmpSaveDir = $this->createTempDir('sa_sess_dir');
        $oldSavePath = (string) session_save_path();
        try {
            session_save_path($tmpSaveDir);
            $this->assertTrue(!Session::hasResumableSessionCookie(''), 'H-02: Leerer SID-Wert gilt nicht als wiederaufnehmbar');
            $this->assertTrue(!Session::hasResumableSessionCookie('../etc/passwd'), 'H-02: Path-Traversal im SID-Cookie wird abgewiesen');
            $this->assertTrue(!Session::hasResumableSessionCookie('short123'), 'H-02: Zu kurzer SID-Cookie wird abgewiesen');
            $this->assertTrue(!Session::hasResumableSessionCookie('a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6'), 'H-02: Nicht existierende Session-Datei wird vor Session::start() abgewiesen');

            $realSid = 'a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6';
            file_put_contents($tmpSaveDir . '/sess_' . $realSid, '');
            $this->assertTrue(Session::hasResumableSessionCookie($realSid), 'H-02: Existierende Session-Datei wird als wiederaufnehmbar erkannt');

            // Sharded session.save_path ("N;/path" & "N;MODE;/path", z. B. STRATO/Shared-Hosting "2;/var/tmp")
            $shardedBase = $this->createTempDir('sa_sess_sharded');
            try {
                $shardedSid = '2da1ece88160120a5b49e9402ee2f832';
                $shardSubDir = $shardedBase . DIRECTORY_SEPARATOR . '2' . DIRECTORY_SEPARATOR . 'd';
                mkdir($shardSubDir, 0750, true);

                $targetN2 = Session::resolveSessionFileTarget($shardedSid, '2;' . $shardedBase);
                $this->assertSame(2, $targetN2['dir_depth'] ?? null, 'H-02: N;/path erkennt Verzeichnistiefe N=2');
                $this->assertSame(
                    $shardSubDir . DIRECTORY_SEPARATOR . 'sess_' . $shardedSid,
                    $targetN2['file_path'] ?? null,
                    'H-02: N;/path löst Zielpfad über erste N Zeichen der SID auf'
                );

                $targetN2Mode = Session::resolveSessionFileTarget($shardedSid, '2;0600;' . $shardedBase . '/');
                $this->assertSame(2, $targetN2Mode['dir_depth'] ?? null, 'H-02: N;MODE;/path erkennt Verzeichnistiefe N=2');
                $this->assertSame(
                    $shardSubDir . DIRECTORY_SEPARATOR . 'sess_' . $shardedSid,
                    $targetN2Mode['file_path'] ?? null,
                    'H-02: N;MODE;/path löst Zielpfad korrekt auf'
                );

                $targetN0Mode = Session::resolveSessionFileTarget($shardedSid, '0;0600;' . $shardedBase);
                $this->assertSame(0, $targetN0Mode['dir_depth'] ?? null, 'H-02: 0;MODE;/path nutzt flaches Basisverzeichnis');
                $this->assertSame(
                    $shardedBase . DIRECTORY_SEPARATOR . 'sess_' . $shardedSid,
                    $targetN0Mode['file_path'] ?? null,
                    'H-02: 0;MODE;/path sucht sess_<sid> direkt im Basisverzeichnis'
                );

                $targetEmptyPathN2 = Session::resolveSessionFileTarget($shardedSid, '2;0600;');
                $this->assertSame(
                    rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . '2' . DIRECTORY_SEPARATOR . 'd' . DIRECTORY_SEPARATOR . 'sess_' . $shardedSid,
                    $targetEmptyPathN2['file_path'] ?? null,
                    'H-02: N;MODE; ohne Pfad nutzt sys_get_temp_dir() inkl. Sharding-Unterordnern'
                );

                // Nicht existierende Datei im vorhandenen Shard-Ordner sowie nicht vorhandener Shard-Ordner abweisen
                session_save_path('2;' . $shardedBase);
                $this->assertTrue(!Session::hasResumableSessionCookie($shardedSid), 'H-02: Fehlende Session-Datei im Shard-Ordner wird abgewiesen');
                $this->assertTrue(!Session::hasResumableSessionCookie('ff00112233445566778899aabbccddee'), 'H-02: Nicht existierender Shard-Ordner wird abgewiesen');

                // Existierende Session-Datei unter N;/path und N;MODE;/path wird erkannt
                file_put_contents($shardSubDir . DIRECTORY_SEPARATOR . 'sess_' . $shardedSid, 'user_id|i:1;');
                $this->assertTrue(Session::hasResumableSessionCookie($shardedSid), 'H-02: Existierende Session-Datei unter 2;/path wird erkannt');
                session_save_path('2;0600;' . $shardedBase);
                $this->assertTrue(Session::hasResumableSessionCookie($shardedSid), 'H-02: Existierende Session-Datei unter 2;0600;/path wird erkannt');

                // End-to-End PHP-Session-Roundtrip mit 1-Level-Sharding (session_start + session_regenerate_id)
                $liveShardBase = $this->createTempDir('sa_sess_live_n1');
                $oldSessionName = (string) session_name();
                try {
                    foreach (str_split('0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ,-') as $shardChar) {
                        @mkdir($liveShardBase . DIRECTORY_SEPARATOR . $shardChar, 0750, true);
                    }
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_write_close();
                    }
                    session_save_path('1;0600;' . $liveShardBase);
                    session_name('SERVICEANKER_SID');
                    $started = @session_start([
                        'use_cookies'   => false,
                        'cache_limiter' => '',
                    ]);
                    $this->assertTrue($started, 'H-02: Live-Session startet im 1-Level-Shard-Verzeichnis');
                    @session_regenerate_id(true);
                    $_SESSION['user_id'] = 7;
                    $liveSid = (string) session_id();
                    session_write_close();

                    $this->assertTrue($liveSid !== '', 'H-02: Live-Session im 1-Level-Shard-Verzeichnis erzeugt eine SID');
                    $this->assertTrue(
                        Session::hasResumableSessionCookie($liveSid),
                        'H-02: Reale PHP-Session nach session_start/regenerate_id unter 1;0600;/path ist wiederaufnehmbar'
                    );
                } finally {
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_write_close();
                    }
                    if ($oldSessionName !== '') {
                        @session_name($oldSessionName);
                    }
                    $this->removeDir($liveShardBase);
                }
            } finally {
                $this->removeDir($shardedBase);
            }

            $this->withEnv(['APP_ENV' => 'testing', 'APP_KEY' => str_repeat('a', 64)], function (): void {
                // Zustandsloses Gast-CSRF-Cookie (Double-Submit mit HMAC)
                $_SESSION = [];
                $_COOKIE = [];
                Session::resetGuestCsrfCacheForTests();

                $guestToken = Session::getCsrfToken();
                $this->assertTrue($guestToken !== '', 'H-02: Gast-CSRF-Token wird ohne PHP-Session erzeugt');
                $this->assertSame($guestToken, $_COOKIE[Session::GUEST_CSRF_COOKIE_NAME] ?? null, 'H-02: Gast-CSRF-Token wird als Double-Submit-Cookie gesetzt');
                $this->assertTrue(!isset($_SESSION['csrf_token']), 'H-02: Gast-CSRF schreibt keine PHP-Session');

                $this->assertTrue(Session::verifyCsrfToken($guestToken), 'H-02: Gültiges signiertes Gast-CSRF-Cookie besteht Verifikation');
                $this->assertTrue(!Session::verifyCsrfToken(bin2hex(random_bytes(32))), 'H-02: Abweichendes Formular-Token wird abgewiesen');
                $this->assertTrue(!Session::verifyCsrfToken(''), 'H-02: Leeres Token wird abgewiesen');

                // Cross-Site-Einstieg mit aktiver SameSite=Strict-Session + gültigem SERVICEANKER_GCSRF
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $this->assertTrue(
                    !Session::verifyCsrfToken($guestToken, null, false),
                    'H-02: Geschützte Routen lehnen Gast-CSRF-Cookie bei aktiver Session strikt ab'
                );
                $this->assertTrue(
                    Session::verifyCsrfToken($guestToken, null, true),
                    'H-02: Öffentliche Einstiegsformulare akzeptieren gültiges Gast-CSRF-Cookie als Fallback bei aktiver Session'
                );
                $this->assertTrue(
                    Session::verifyCsrfToken((string) $_SESSION['csrf_token'], null, true),
                    'H-02: Reguläres Session-CSRF-Token bleibt bei aktiviertem Fallback weiterhin gültig'
                );
                $this->assertTrue(CsrfMiddleware::allowsGuestCsrfFallback('/demo/login'), 'H-02: /demo/login erlaubt Gast-CSRF-Fallback');
                $this->assertTrue(CsrfMiddleware::allowsGuestCsrfFallback('/login'), 'H-02: /login erlaubt Gast-CSRF-Fallback');
                $this->assertTrue(CsrfMiddleware::allowsGuestCsrfFallback('/locale'), 'H-02: /locale erlaubt Gast-CSRF-Fallback');
                $this->assertTrue(CsrfMiddleware::allowsGuestCsrfFallback('/password-reset/token123'), 'H-02: /password-reset/{token} erlaubt Gast-CSRF-Fallback');
                $this->assertTrue(CsrfMiddleware::allowsGuestCsrfFallback('/feedback/abc123'), 'H-02: /feedback/{token} erlaubt Gast-CSRF-Fallback');
                $this->assertTrue(!CsrfMiddleware::allowsGuestCsrfFallback('/demo/switch-role'), 'H-02: /demo/switch-role erlaubt keinen Gast-CSRF-Fallback');
                $this->assertTrue(!CsrfMiddleware::allowsGuestCsrfFallback('/tickets/1'), 'H-02: Authentifizierte Ticket-Routen erlauben keinen Gast-CSRF-Fallback');
                $this->assertTrue(!CsrfMiddleware::allowsGuestCsrfFallback('/admin/users'), 'H-02: Admin-Routen erlauben keinen Gast-CSRF-Fallback');
                $_SESSION = [];

                // Manipulierte Signatur
                $parts = explode('.', $guestToken, 2);
                $tampered = $parts[0] . '.' . str_repeat('0', 64);
                $_COOKIE[Session::GUEST_CSRF_COOKIE_NAME] = $tampered;
                $this->assertTrue(!Session::verifyCsrfToken($tampered), 'H-02: Manipulierte Gast-CSRF-Signatur wird abgewiesen');

                // Abgelaufenes Gast-CSRF-Cookie (Prüfung mit zukünftigem Zeitstempel > 7200 s)
                $_COOKIE[Session::GUEST_CSRF_COOKIE_NAME] = $guestToken;
                $this->assertTrue(!Session::verifyCsrfToken($guestToken, time() + 8000), 'H-02: Abgelaufenes Gast-CSRF-Cookie wird abgewiesen');

                // Signiertes Intended-URL-Cookie gegen Session-DoS & Open-Redirects
                $signedIntended = AuthMiddleware::buildSignedIntendedUrlCookieValue('/tickets/42?tab=comments');
                $this->assertSame(
                    '/tickets/42?tab=comments',
                    AuthMiddleware::verifySignedIntendedUrlCookieValue($signedIntended),
                    'H-02: Signierte relative Intended-URL wird korrekt verifiziert'
                );
                $this->assertSame(
                    null,
                    AuthMiddleware::verifySignedIntendedUrlCookieValue($signedIntended . 'tampered'),
                    'H-02: Manipuliertes Intended-URL-Cookie wird abgewiesen'
                );
                $this->assertSame(
                    null,
                    AuthMiddleware::verifySignedIntendedUrlCookieValue(
                        AuthMiddleware::buildSignedIntendedUrlCookieValue('/tickets/42', time() - 600)
                    ),
                    'H-02: Abgelaufenes Intended-URL-Cookie wird abgewiesen'
                );
                $this->assertSame(
                    null,
                    AuthMiddleware::verifySignedIntendedUrlCookieValue(
                        AuthMiddleware::buildSignedIntendedUrlCookieValue('https://evil.example/phish')
                    ),
                    'H-02: Externe URL im Intended-URL-Cookie wird abgewiesen (Open-Redirect-Schutz)'
                );
                $this->assertSame(
                    null,
                    AuthMiddleware::verifySignedIntendedUrlCookieValue(
                        AuthMiddleware::buildSignedIntendedUrlCookieValue('//evil.example/phish')
                    ),
                    'H-02: Protocol-relative URL im Intended-URL-Cookie wird abgewiesen'
                );
            });
        } finally {
            session_save_path($oldSavePath);
            $this->removeDir($tmpSaveDir);
            $_COOKIE = $oldCookie;
            $_SESSION = $oldSession;
            Session::resetGuestCsrfCacheForTests();
        }
    }

    // =========================================================================
    // H-03: Poison-Pill-Isolation & MIME-Vorab-Limits im E-Mail-Polling
    // =========================================================================

    private function testH03MailIngestPoisonPillIsolationAndMimePreFetchLimits(): void
    {
        $this->assertSame(3, ImapIngestService::MAX_POISON_PILL_RETRIES, 'H-03: Poison-Pill-Limit liegt bei 3 Versuchen');
        $this->assertSame(20, ImapIngestService::MAX_ATTACHMENTS_PER_EMAIL, 'H-03: Max. 20 Anhänge pro E-Mail');
        $this->assertSame(26_214_400, ImapIngestService::MAX_TOTAL_ATTACHMENTS_BYTES_PER_EMAIL, 'H-03: Summenlimit 25 MiB pro E-Mail');
        $this->assertSame(2_097_152, ImapIngestService::MAX_TEXT_BODY_PART_BYTES, 'H-03: Text-Body-Part-Limit 2 MiB');

        $this->assertSame(20, MsGraphClientService::MAX_ATTACHMENTS_PER_EMAIL, 'H-03: Graph max. 20 Anhänge');
        $this->assertSame(26_214_400, MsGraphClientService::MAX_SINGLE_ATTACHMENT_BYTES, 'H-03: Graph Einzellimit 25 MiB');
        $this->assertSame(26_214_400, MsGraphClientService::MAX_TOTAL_ATTACHMENTS_BYTES, 'H-03: Graph Summenlimit 25 MiB');
        $this->assertSame(2_097_152, MsGraphClientService::MAX_TEXT_BODY_BYTES, 'H-03: Graph Body-Limit 2 MiB');

        // Pre-Fetch-Prüfung in ImapIngestService::isImapPartWithinSizeLimit & Retry-Zähler prüfen
        $retryDir = $this->createTempDir('sa_mail_retry');
        try {
            $pdo = new F119MockPdo();
            $loggedIngest = [];
            $quarantineMeta = [];
            $slaRepo = new class($pdo, $loggedIngest, $quarantineMeta) extends SlaRepository {
                public function __construct(PDO $pdo, public array &$logged, public array &$meta) { parent::__construct($pdo); }
                public function insertIngestLog(
                    string $messageId,
                    ?string $inReplyTo,
                    string $senderEmail,
                    string $subject,
                    ?int $ticketId,
                    string $actionTaken,
                    ?string $suppressionReason,
                    DateTimeImmutable $processedAtUtc,
                    ?int $mailAccountId = null,
                    ?int $serviceCenterId = null,
                    ?string $rawHeaders = null,
                ): int {
                    $this->logged[] = [
                        'mail_account_id' => $mailAccountId,
                        'message_id'      => $messageId,
                        'status'          => $actionTaken,
                        'error_message'   => $suppressionReason,
                    ];
                    return count($this->logged);
                }
                public function updateIngestSecurityMetadata(
                    int $ingestLogId,
                    ?string $quarantineStatus = null,
                    ?string $quarantineReason = null,
                    ?string $matchedEntityType = null,
                    ?int $matchedEntityId = null,
                    ?string $matchedVia = null,
                    ?string $authVerificationStatus = null,
                    ?string $quarantineBodyText = null,
                    ?string $quarantineFromName = null,
                    ?string $quarantineCcEmails = null,
                    ?DateTimeImmutable $quarantineExpiresAtUtc = null,
                ): void {
                    $this->meta[] = [
                        'id'                => $ingestLogId,
                        'quarantine_status' => $quarantineStatus,
                        'quarantine_reason' => $quarantineReason,
                        'matched_via'       => $matchedVia,
                    ];
                }
            };

            $service = new ImapIngestService(
                ticketService:    $this->createStubObject(\App\Services\TicketService::class),
                ticketRepository: new TicketRepository($pdo),
                slaRepository:    $slaRepo,
                userRepository:   new UserRepository($pdo),
                clock:            new F119Clock(new DateTimeImmutable('2026-12-28 10:00:00', new DateTimeZone('UTC'))),
                retryCacheDir:    $retryDir,
            );

            $smallPart = (object) ['bytes' => 1024, 'encoding' => 0];
            $hugeBase64Part = (object) ['bytes' => 20_000_000, 'encoding' => 3]; // ~15 MB dekodiert > 10 MB Limit
            $this->assertTrue(
                $service->isImapPartWithinSizeLimit($smallPart, 10_485_760),
                'H-03: Kleiner MIME-Part passiert Vorab-Größenprüfung'
            );
            $this->assertTrue(
                !$service->isImapPartWithinSizeLimit($hugeBase64Part, 10_485_760),
                'H-03: Übergroßer Base64-MIME-Part wird vor imap_fetchbody() abgelehnt'
            );
            $this->assertTrue(
                $service->shouldSkipImapAttachmentPart($smallPart, ImapIngestService::MAX_ATTACHMENTS_PER_EMAIL, 0, 10_485_760) !== null,
                'H-03: Anhang ab Erreichen des 20-Anhänge-Limits wird vor Abruf übersprungen'
            );
            $this->assertTrue(
                $service->shouldSkipImapAttachmentPart((object) ['bytes' => 2_000_000, 'encoding' => 0], 1, ImapIngestService::MAX_TOTAL_ATTACHMENTS_BYTES_PER_EMAIL - 1000, 10_485_760) !== null,
                'H-03: Anhang über dem 25-MiB-Summenlimit wird vor Abruf übersprungen'
            );
            $this->assertSame(
                null,
                $service->shouldSkipImapAttachmentPart($smallPart, 1, 0, 10_485_760),
                'H-03: Regulärer kleiner Anhang innerhalb der Limits wird akzeptiert'
            );

            // Poison-Pill-Retry-Zähler: Versuch 1 & 2 -> kein Mark-as-Read; Versuch 3 -> Quarantäne + Mark-as-Read
            $recordMethod = new ReflectionMethod(ImapIngestService::class, 'recordPoisonPillFailure');
            $recordMethod->setAccessible(true);
            $poisonDto = new \App\DTOs\InboundEmailDto(
                messageId:     '<poison@example.com>',
                inReplyTo:     null,
                references:    null,
                fromEmail:     'bad@example.com',
                fromName:      'Bad Sender',
                subject:       'Broken MIME',
                bodyText:      'Corrupt payload',
                mailAccountId: 7,
            );

            $quarantined1 = $recordMethod->invoke($service, 7, 'graph-msg-poison-1', $poisonDto, new RuntimeException('Corrupt body'));
            $quarantined2 = $recordMethod->invoke($service, 7, 'graph-msg-poison-1', $poisonDto, new RuntimeException('Corrupt body'));
            $quarantined3 = $recordMethod->invoke($service, 7, 'graph-msg-poison-1', $poisonDto, new RuntimeException('Corrupt body'));

            $this->assertSame(false, $quarantined1, 'H-03: Versuch 1 quarantiniert Poison-Pill noch nicht');
            $this->assertSame(false, $quarantined2, 'H-03: Versuch 2 quarantiniert Poison-Pill noch nicht');
            $this->assertSame(true, $quarantined3, 'H-03: Versuch 3 quarantiniert Poison-Pill und gibt Mark-as-Read frei');

            $this->assertSame(1, count($loggedIngest), 'H-03: Poison-Pill wird genau einmal in mail_ingest_logs eingetragen');
            $this->assertSame('quarantined', $loggedIngest[0]['status'] ?? null, 'H-03: Poison-Pill wird als quarantined protokolliert');
            $this->assertSame('ingest_error', $quarantineMeta[0]['quarantine_reason'] ?? null, 'H-03: Poison-Pill-Grund ist ingest_error');
            $this->assertSame('poison_pill_guard', $quarantineMeta[0]['matched_via'] ?? null, 'H-03: Poison-Pill-Quelle ist poison_pill_guard');

            // MsGraphClientService prüft Anhangsgrößen vor base64_decode()
            $graphSrc = (string) file_get_contents($this->rootDir . '/app/Services/MsGraphClientService.php');
            $this->assertTrue(str_contains($graphSrc, 'MAX_TOTAL_ATTACHMENTS_BYTES'), 'H-03: MsGraphClientService begrenzt Anhangs-Gesamtgröße');
            $this->assertTrue(str_contains($graphSrc, 'MAX_TEXT_BODY_BYTES'), 'H-03: MsGraphClientService begrenzt Text-Body-Größe');
        } finally {
            $this->removeDir($retryDir);
        }
    }

    // =========================================================================
    // M-01: Fail-Closed RateLimiter, SCIM 2.0 Limits & Body-Cap, OIDC, Login-Pair
    // =========================================================================

    private function testM01RateLimiterFailClosedScimOidcLoginPairAndLocale(): void
    {
        // 1. RateLimiter failClosed bei nicht-schreibbarem Pfad (reguläre Datei als Storage-Dir)
        $blockingFile = tempnam(sys_get_temp_dir(), 'sa_rl_block_');
        if ($blockingFile === false) {
            throw new RuntimeException('tempnam() fehlgeschlagen.');
        }
        try {
            $openResult = RateLimiter::attempt('test_bucket', '1.2.3.4', 5, 60, time(), $blockingFile, failClosed: false);
            $this->assertSame(true, $openResult['allowed'], 'M-01: Default failClosed=false bleibt abwärtskompatibel');

            $closedResult = RateLimiter::attempt('test_bucket', '1.2.3.4', 5, 60, time(), $blockingFile, failClosed: true);
            $this->assertSame(false, $closedResult['allowed'], 'M-01: failClosed=true blockiert bei I/O-Fehler');
            $this->assertSame(0, $closedResult['remaining'], 'M-01: failClosed=true setzt remaining=0');
            $this->assertSame(60, $closedResult['retry_after'], 'M-01: failClosed=true setzt retry_after=60');
        } finally {
            @unlink($blockingFile);
        }

        // 2. ScimApiController: Discovery-Rate-Limit (60/60s), Auth-Fail-Limit (20/300s) & 2-MiB-Body-Limit (413)
        $scimSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Api/ScimApiController.php');
        $this->assertTrue(!str_contains($scimSrc, "file_get_contents('php://input')"), 'M-01: ScimApiController nutzt kein unbegrenztes file_get_contents(php://input)');
        $this->assertSame(2_097_152, ScimApiController::MAX_BODY_BYTES, 'M-01: SCIM Body-Cap beträgt exakt 2 MiB');

        $rlDir = $this->createTempDir('sa_scim_rl');
        $oldScimHandler = Response::$scimHandler;
        $oldServer = $_SERVER;
        try {
            $lastStatus = 0;
            $lastHeaders = [];
            Response::$scimHandler = static function (array $data, int $status, array $headers) use (&$lastStatus, &$lastHeaders): never {
                $lastStatus = $status;
                $lastHeaders = $headers;
                throw new RuntimeException('SCIM_RESPONSE_EMITTED');
            };

            $pdo = new F119MockPdo();
            $modService = new class($pdo) extends ModuleManagementService {
                public function isEnabled(SystemModule|string $module): bool { return true; }
            };
            $scimSvc = new ScimProvisioningService(
                pdo:           $pdo,
                moduleService: $modService,
                clock:         new F119Clock(new DateTimeImmutable('2026-12-28 10:00:00', new DateTimeZone('UTC'))),
            );
            $scimCtrl = new ScimApiController($scimSvc, $rlDir);

            // 2a. Discovery-Limit: 60 erlaubt, 61. liefert 429 + Retry-After
            $_SERVER = ['REMOTE_ADDR' => '198.51.100.10', 'HTTPS' => 'on', 'HTTP_HOST' => 'itsm.example.org'];
            for ($i = 1; $i <= 60; $i++) {
                try {
                    $scimCtrl->serviceProviderConfig(new Request());
                } catch (RuntimeException) {}
                $this->assertSame(200, $lastStatus, "M-01: SCIM Discovery Anfrage #{$i} erlaubt");
            }
            try {
                $scimCtrl->serviceProviderConfig(new Request());
            } catch (RuntimeException) {}
            $this->assertSame(429, $lastStatus, 'M-01: 61. SCIM Discovery Anfrage liefert HTTP 429');
            $this->assertTrue(isset($lastHeaders['Retry-After']), 'M-01: SCIM 429 setzt Retry-After Header');

            // 2b. Auth-Fail-Bucket: 20 x 401, 21. liefert 429
            $_SERVER = ['REMOTE_ADDR' => '198.51.100.20', 'HTTPS' => 'on', 'HTTP_HOST' => 'itsm.example.org'];
            for ($i = 1; $i <= 20; $i++) {
                try {
                    $scimCtrl->listUsers(new Request());
                } catch (RuntimeException) {}
                $this->assertSame(401, $lastStatus, "M-01: Unauthentifizierte SCIM Anfrage #{$i} liefert 401");
            }
            try {
                $scimCtrl->listUsers(new Request());
            } catch (RuntimeException) {}
            $this->assertSame(429, $lastStatus, 'M-01: 21. fehlgeschlagene SCIM Auth-Anfrage liefert HTTP 429');

            // 2c. Body > 2 MiB liefert ScimException(413)
            $oversizedReq = new Request();
            $rawProp = new ReflectionProperty(Request::class, 'rawBodyCache');
            $rawProp->setAccessible(true);
            $rawProp->setValue($oversizedReq, str_repeat('a', ScimApiController::MAX_BODY_BYTES + 10));
            $payloadMethod = new ReflectionMethod(ScimApiController::class, 'getRequestPayload');
            $payloadMethod->setAccessible(true);
            $got413 = false;
            try {
                $payloadMethod->invoke($scimCtrl, $oversizedReq);
            } catch (ScimException $e) {
                $got413 = ($e->getCode() === 413);
            }
            $this->assertTrue($got413, 'M-01: SCIM-Payload > 2 MiB wirft ScimException mit HTTP 413');
        } finally {
            Response::$scimHandler = $oldScimHandler;
            $_SERVER = $oldServer;
            $this->removeDir($rlDir);
        }

        // 3. AuthController & LocaleController Rate-Limiting verifizieren
        $authSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/AuthController.php');
        $this->assertTrue(str_contains($authSrc, "'auth_login_pair'"), 'M-01: AuthController erzwingt (IP + Identifier)-Vordrosselung');
        $this->assertTrue(str_contains($authSrc, "'auth_oidc_redirect'"), 'M-01: AuthController drosselt oidcRedirect()');
        $this->assertTrue(str_contains($authSrc, "'auth_oidc_callback'"), 'M-01: AuthController drosselt oidcCallback()');
        $this->assertTrue(substr_count($authSrc, 'failClosed: true') >= 5, 'M-01: AuthController nutzt failClosed: true auf allen Auth-/MFA-/OIDC-Limits');

        $localeSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/LocaleController.php');
        $this->assertTrue(str_contains($localeSrc, "RateLimiter::attempt('locale_switch'"), 'M-01: LocaleController drosselt POST /locale');
    }

    // =========================================================================
    // M-02: IIS public/web.config & BareMetalSetupService bedingte CSP (outboundRules)
    // =========================================================================

    private function testM02IisWebConfigConditionalCsp(): void
    {
        $webConfig = (string) file_get_contents($this->rootDir . '/public/web.config');
        if (function_exists('simplexml_load_string')) {
            $xml = @simplexml_load_string($webConfig);
            $this->assertTrue($xml !== false, 'M-02: public/web.config ist wohlgeformtes XML');
        } else {
            $this->assertTrue(
                str_contains($webConfig, '<configuration>') && str_contains($webConfig, '</configuration>')
                && str_contains($webConfig, '<outboundRules>') && str_contains($webConfig, '</outboundRules>'),
                'M-02: public/web.config enthält vollständige XML-Struktur inklusive <outboundRules>'
            );
        }
        $this->assertTrue(
            preg_match('/<(?:remove|add)\s+name="Content-Security-Policy"/i', $webConfig) === 0,
            'M-02: public/web.config setzt/entfernt CSP nicht statisch in customHeaders'
        );
        $this->assertTrue(
            str_contains($webConfig, 'RESPONSE_Content_Security_Policy') && str_contains($webConfig, 'pattern="^$"'),
            'M-02: public/web.config setzt Default-CSP bedingt per IIS outboundRules nur bei leerem Header'
        );
        $this->assertTrue(str_contains($webConfig, "script-src 'self'") && str_contains($webConfig, "frame-ancestors 'none'"), 'M-02: IIS outboundRules nutzt strikte CSP');

        $bareMetalSrc = (string) file_get_contents($this->rootDir . '/app/Services/BareMetalSetupService.php');
        $this->assertTrue(
            preg_match('/<(?:remove|add)\s+name="Content-Security-Policy"/i', $bareMetalSrc) === 0,
            'M-02: BareMetalSetupService Fallback-web.config nutzt keine statische customHeaders-CSP'
        );
        $this->assertTrue(
            str_contains($bareMetalSrc, 'RESPONSE_Content_Security_Policy'),
            'M-02: BareMetalSetupService Fallback-web.config nutzt RESPONSE_Content_Security_Policy outboundRule'
        );
    }

    // =========================================================================
    // M-03: Webhook Replay-Schutz & Granulare Maschinen-API-Scopes (Migration 100)
    // =========================================================================

    private function testM03WebhookReplayCacheAndMachineApiScopes(): void
    {
        // 1. Multi-DBMS Migration 100 existiert synchron in allen 4 Pfaden
        $migRoot   = $this->rootDir . '/database/migrations/100_harden_machine_api_scopes.sql';
        $migMysql  = $this->rootDir . '/database/migrations/mysql/100_harden_machine_api_scopes.sql';
        $migPgsql  = $this->rootDir . '/database/migrations/pgsql/100_harden_machine_api_scopes.sql';
        $migSqlsrv = $this->rootDir . '/database/migrations/sqlsrv/100_harden_machine_api_scopes.sql';

        foreach ([$migRoot, $migMysql, $migPgsql, $migSqlsrv] as $path) {
            $this->assertTrue(is_file($path), "M-03: Migration 100 existiert unter {$path}");
            $sql = (string) file_get_contents($path);
            foreach (['allowed_endpoints', 'allowed_locations', 'allowed_ci_number_prefixes', 'allow_cmdb_auto_link', 'allowed_ci_types'] as $col) {
                $this->assertTrue(str_contains($sql, $col), "M-03: Migration {$path} enthält Spalte {$col}");
            }
        }
        $this->assertSame(
            file_get_contents($migRoot),
            file_get_contents($migMysql),
            'M-03: MySQL-Migration 100 ist byte-identisch zur Root-Migration'
        );

        // 2. ExternalCmdbApiController: strikter Timestamp + HMAC("<ts>.<body>") + Replay-Cache
        $replayDir = $this->createTempDir('sa_m03_replay');
        $rlDir     = $this->createTempDir('sa_m03_rl');
        $oldJsonHandler = Response::$jsonHandler;
        $oldPost = $_POST;
        $oldServer = $_SERVER;

        try {
            $this->withEnv(['APP_ENV' => 'testing', 'APP_KEY' => str_repeat('b', 64)], function () use ($replayDir, $rlDir): void {
                $secret = 'm03-webhook-secret-value';
                $encSecret = Crypto::encrypt($secret);

                $syncCalls = 0;
                $syncMock = new class($syncCalls) extends ExternalCmdbSyncService {
                    public function __construct(public int &$calls) {}
                    public function syncConnector(int $connectorId, ?int $actorUserId = null): array
                    {
                        $this->calls++;
                        return ['created' => 0, 'updated' => 1];
                    }
                };
                $connector = new CmdbExternalConnector(
                    id: 1, name: 'i-doit', provider: CmdbProviderType::IDOIT,
                    apiUrl: 'https://idoit.example.org/src/jsonrpc.php',
                    apiKeyEncrypted: 'enc', tenantId: null, isActive: true,
                    syncMode: CmdbSyncMode::BIDIRECTIONAL, syncIntervalMinutes: 30,
                    attributeMapping: null, filterCriteria: null,
                    lastSyncRunAt: null, lastSyncStatus: null, lastErrorMessage: null,
                    createdAt: new DateTimeImmutable(), updatedAt: new DateTimeImmutable(),
                    webhookSecretEncrypted: $encSecret,
                );
                $connRepo = new class($connector) extends CmdbExternalConnectorRepository {
                    public function __construct(private CmdbExternalConnector $c) {}
                    public function findById(int $id): ?CmdbExternalConnector { return $id === 1 ? $this->c : null; }
                };

                $ctrl = new ExternalCmdbApiController($syncMock, $connRepo, $replayDir, $rlDir);
                $status = 0;
                Response::$jsonHandler = static function (array $d, int $s) use (&$status): never {
                    $status = $s;
                    throw new RuntimeException('CAPTURED');
                };

                $_POST = ['connector_id' => 1];

                // 2a. X-Webhook-Secret abgewiesen
                $_SERVER = ['REMOTE_ADDR' => '198.51.100.30', 'HTTP_X_WEBHOOK_SECRET' => $secret];
                try { $ctrl->webhook(new Request()); } catch (RuntimeException) {}
                $this->assertSame(401, $status, 'M-03: X-Webhook-Secret ohne HMAC wird abgewiesen');

                // 2b. Abgelaufener Timestamp (> 300 s) abgewiesen
                $staleTs = (string) (time() - 400);
                $staleSig = hash_hmac('sha256', $staleTs . '.', $secret);
                $_SERVER = ['REMOTE_ADDR' => '198.51.100.30', 'HTTP_X_WEBHOOK_TIMESTAMP' => $staleTs, 'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $staleSig];
                try { $ctrl->webhook(new Request()); } catch (RuntimeException) {}
                $this->assertSame(401, $status, 'M-03: Veralteter Webhook-Timestamp (> 300 s) wird abgewiesen');

                // 2c. Zukünftiger Timestamp (> 300 s) abgewiesen
                $futureTs = (string) (time() + 400);
                $futureSig = hash_hmac('sha256', $futureTs . '.', $secret);
                $_SERVER = ['REMOTE_ADDR' => '198.51.100.30', 'HTTP_X_WEBHOOK_TIMESTAMP' => $futureTs, 'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $futureSig];
                try { $ctrl->webhook(new Request()); } catch (RuntimeException) {}
                $this->assertSame(401, $status, 'M-03: Zukünftiger Webhook-Timestamp (> 300 s) wird abgewiesen');

                // 2d. Gültiger zeitgestempelter HMAC akzeptiert (200)
                $ts1 = (string) time();
                $sig1 = hash_hmac('sha256', $ts1 . '.', $secret);
                $_SERVER = ['REMOTE_ADDR' => '198.51.100.30', 'HTTP_X_WEBHOOK_TIMESTAMP' => $ts1, 'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $sig1];
                try { $ctrl->webhook(new Request()); } catch (RuntimeException) {}
                $this->assertSame(200, $status, 'M-03: Frischer zeitgestempelter HMAC wird akzeptiert');
                $this->assertSame(1, $syncCalls, 'M-03: Sync wurde genau einmal ausgeführt');

                // 2e. Replay mit identischem Timestamp + Signatur abgewiesen (401)
                try { $ctrl->webhook(new Request()); } catch (RuntimeException) {}
                $this->assertSame(401, $status, 'M-03: Replay derselben Signatur wird vom Replay-Cache blockiert');
                $this->assertSame(1, $syncCalls, 'M-03: Replay triggert keinen erneuten Sync');

                // 2f. Zweiter eindeutiger Timestamp + Signatur akzeptiert (200)
                $ts2 = (string) (time() - 1);
                $sig2 = hash_hmac('sha256', $ts2 . '.', $secret);
                $_SERVER = ['REMOTE_ADDR' => '198.51.100.30', 'HTTP_X_WEBHOOK_TIMESTAMP' => $ts2, 'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256=' . $sig2];
                try { $ctrl->webhook(new Request()); } catch (RuntimeException) {}
                $this->assertSame(200, $status, 'M-03: Neuer eindeutiger Timestamp + Signatur wird akzeptiert');
                $this->assertSame(2, $syncCalls, 'M-03: Zweiter gültiger Webhook führt Sync aus');
            });
        } finally {
            Response::$jsonHandler = $oldJsonHandler;
            $_POST = $oldPost;
            $_SERVER = $oldServer;
            $this->removeDir($replayDir);
            $this->removeDir($rlDir);
        }

        // 3. CmdbApiKey Granulare Scopes (Endpoint, CI-Typ, Standort, CI-Nummernpräfix)
        $now = new DateTimeImmutable('2026-12-28 10:00:00', new DateTimeZone('UTC'));
        $scopedKey = new CmdbApiKey(
            id:                      1,
            name:                    'DC1 Linux SBOM Agent',
            apiKeyHash:              hash('sha256', 'secret'),
            allowedCiTypes:          ['server'],
            isActive:                true,
            lastUsedAt:              null,
            createdAt:               $now,
            allowedEndpoints:        ['sbom'],
            allowedLocations:        ['RZ-Nord'],
            allowedCiNumberPrefixes: ['SRV-DC1-'],
        );

        $inScopeCi = new ConfigurationItem(
            id: 10, ciNumber: 'SRV-DC1-042', name: 'app-dc1-01', type: CiType::SERVER,
            status: CiStatus::OPERATIONAL, ownerId: null, ownerName: null, location: 'rz-nord',
            ipAddress: '10.1.0.10', attributes: [], createdAt: $now, updatedAt: $now,
        );
        $wrongLocCi = new ConfigurationItem(
            id: 11, ciNumber: 'SRV-DC1-043', name: 'app-dc2-01', type: CiType::SERVER,
            status: CiStatus::OPERATIONAL, ownerId: null, ownerName: null, location: 'RZ-Sued',
            ipAddress: '10.2.0.10', attributes: [], createdAt: $now, updatedAt: $now,
        );
        $wrongPrefixCi = new ConfigurationItem(
            id: 12, ciNumber: 'SRV-DC2-001', name: 'db-dc2-01', type: CiType::SERVER,
            status: CiStatus::OPERATIONAL, ownerId: null, ownerName: null, location: 'RZ-Nord',
            ipAddress: '10.1.0.20', attributes: [], createdAt: $now, updatedAt: $now,
        );

        $pdo = new F119MockPdo();
        $discoveryService = new CmdbDiscoveryService(
            pdo:              $pdo,
            cmdbRepository:   new CmdbRepository($pdo),
            apiKeyRepository: new CmdbApiKeyRepository($pdo),
            auditLogger:      new AuditLoggerService(new AuditLogRepository($pdo), new F119Clock($now)),
            clock:            new F119Clock($now),
        );

        // In-Scope SBOM erlaubt
        $discoveryService->assertApiKeyScope($scopedKey, CmdbApiKey::ENDPOINT_SBOM, $inScopeCi);
        $this->assertions++;

        // Falscher Endpunkt ('discovery' bei SBOM-only-Key) -> 403
        $blockedEndpoint = false;
        try {
            $discoveryService->assertApiKeyScope($scopedKey, CmdbApiKey::ENDPOINT_DISCOVERY, $inScopeCi);
        } catch (AuthorizationException $e) {
            $blockedEndpoint = ($e->getCode() === 403);
        }
        $this->assertTrue($blockedEndpoint, 'M-03: SBOM-only API-Key wird auf discovery-Endpunkt mit 403 blockiert');

        // Falscher Standort -> 403
        $blockedLoc = false;
        try {
            $discoveryService->assertApiKeyScope($scopedKey, CmdbApiKey::ENDPOINT_SBOM, $wrongLocCi);
        } catch (AuthorizationException $e) {
            $blockedLoc = ($e->getCode() === 403);
        }
        $this->assertTrue($blockedLoc, 'M-03: CI außerhalb allowedLocations wird mit 403 blockiert');

        // Falsches CI-Nummernpräfix -> 403
        $blockedPrefix = false;
        try {
            $discoveryService->assertApiKeyScope($scopedKey, CmdbApiKey::ENDPOINT_SBOM, $wrongPrefixCi);
        } catch (AuthorizationException $e) {
            $blockedPrefix = ($e->getCode() === 403);
        }
        $this->assertTrue($blockedPrefix, 'M-03: CI außerhalb allowedCiNumberPrefixes wird mit 403 blockiert');

        // 4. MonitoringApiToken CMDB-Auto-Link & Scope-Filterung (verhindert CMDB-Asset-Oracle)
        $noAutoLinkToken = MonitoringApiToken::fromDatabaseRow([
            'id'                        => 1,
            'name'                      => 'External Monitor',
            'token_hash'                => hash('sha256', 'tok1'),
            'default_service_center_id' => 1,
            'allow_cmdb_auto_link'      => 0,
            'is_active'                 => 1,
            'created_at'                => '2026-12-28 10:00:00',
        ]);
        $scopedMonToken = MonitoringApiToken::fromDatabaseRow([
            'id'                         => 2,
            'name'                       => 'DC1 Zabbix',
            'token_hash'                 => hash('sha256', 'tok2'),
            'default_service_center_id'  => 1,
            'allow_cmdb_auto_link'       => 1,
            'allowed_ci_types'           => json_encode(['server']),
            'allowed_locations'          => json_encode(['RZ-Nord']),
            'allowed_ci_number_prefixes' => json_encode(['SRV-DC1-']),
            'is_active'                  => 1,
            'created_at'                 => '2026-12-28 10:00:00',
        ]);

        $this->assertTrue(!$noAutoLinkToken->allowsCiAutoLink($inScopeCi), 'M-03: Token mit allowCmdbAutoLink=false verweigert CI-Verknüpfung');
        $this->assertTrue($scopedMonToken->allowsCiAutoLink($inScopeCi), 'M-03: Scoped Monitoring-Token erlaubt In-Scope-CI');
        $this->assertTrue(!$scopedMonToken->allowsCiAutoLink($wrongLocCi), 'M-03: Scoped Monitoring-Token blockiert CI mit falschem Standort');
        $this->assertTrue(!$scopedMonToken->allowsCiAutoLink($wrongPrefixCi), 'M-03: Scoped Monitoring-Token blockiert CI mit falschem Präfix');

        // Integration in MonitoringIngestService::ingest(): bei allowCmdbAutoLink=false wird findByNameOrHost nicht aufgerufen
        $cmdbLookups = 0;
        $linkedCiIds = [];
        $mockCmdbRepo = new class($pdo, $cmdbLookups, $linkedCiIds, $inScopeCi, $wrongLocCi) extends CmdbRepository {
            public function __construct(PDO $pdo, public int &$lookups, public array &$linked, private ConfigurationItem $ci1, private ConfigurationItem $ci2) {
                parent::__construct($pdo);
            }
            public function findByNameOrHost(string $query): ?ConfigurationItem
            {
                $this->lookups++;
                return $query === 'app-dc1-01' ? $this->ci1 : ($query === 'app-dc2-01' ? $this->ci2 : null);
            }
            public function linkTicketToAsset(int $ticketId, int $ciId, string $impactType = 'affected'): int
            {
                $this->linked[] = $ciId;
                return count($this->linked);
            }
        };
        $mockTicketRepo = new class($pdo) extends TicketRepository {
            private int $seq = 100;
            public function findOpenByExternalAlarmId(string $alarmId, ?int $serviceCenterId = null): ?\App\Models\Ticket { return null; }
            public function nextTicketNumber(string $prefix, DateTimeImmutable $nowUtc): string { return $prefix . '#2026-12-28-' . (++$this->seq); }
            public function insertTicket(
                string $ticketNumber, \App\Enums\TicketType $type, ?int $catalogItemId, int $requesterId,
                ?int $assignedAgentId, string $title, string $description, ?string $category, \App\Enums\TicketStatus $status,
                \App\Enums\Impact $impact, \App\Enums\Urgency $urgency, \App\Enums\Priority $priority, ?array $customFields,
                DateTimeImmutable $nowUtc, int $serviceCenterId = 1, ?int $createdByUserId = null,
            ): int { return $this->seq; }
            public function updateExternalAlarmId(int $ticketId, ?string $externalAlarmId): void {}
            public function insertComment(int $ticketId, ?int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int { return 1; }
            public function findById(int $id): ?\App\Models\Ticket { return null; }
        };

        $monService = new MonitoringIngestService(
            tokenRepository:  new MonitoringTokenRepository($pdo),
            ticketRepository: $mockTicketRepo,
            cmdbRepository:   $mockCmdbRepo,
            clock:            new F119Clock($now),
            pdo:              $pdo,
        );

        // A) allowCmdbAutoLink=false -> 0 CMDB-Lookups, ci_id = null
        $resNoLink = $monService->ingest(
            new MonitoringAlertDto('AL-1', 'Disk full', 'Disk 99%', 'critical', 'app-dc1-01', null, 1, 'problem'),
            $noAutoLinkToken,
            actorUserId: 5,
        );
        $this->assertSame(null, $resNoLink['ci_id'], 'M-03: Monitoring-Ingest mit allowCmdbAutoLink=false verknüpft kein CI');
        $this->assertSame(0, $cmdbLookups, 'M-03: Monitoring-Ingest mit allowCmdbAutoLink=false führt keinen CMDB-Lookup aus');

        // B) Out-of-Scope CI -> wird herausgefiltert (ci_id = null)
        $resOutOfScope = $monService->ingest(
            new MonitoringAlertDto('AL-2', 'CPU high', 'CPU 99%', 'critical', 'app-dc2-01', null, 1, 'problem'),
            $scopedMonToken,
            actorUserId: 5,
        );
        $this->assertSame(null, $resOutOfScope['ci_id'], 'M-03: Out-of-Scope CI wird im Monitoring-Ingest verworfen');

        // C) In-Scope CI -> wird korrekt verknüpft
        $resInScope = $monService->ingest(
            new MonitoringAlertDto('AL-3', 'CPU high', 'CPU 99%', 'critical', 'app-dc1-01', null, 1, 'problem'),
            $scopedMonToken,
            actorUserId: 5,
        );
        $this->assertSame(10, $resInScope['ci_id'], 'M-03: In-Scope CI wird im Monitoring-Ingest verknüpft');
        $this->assertSame([10], $linkedCiIds, 'M-03: Nur In-Scope CI wurde in ticket_assets verknüpft');
    }

    // =========================================================================
    // L-01: Request::host() TRUSTED_HOSTS & Fail-Closed außerhalb Dev/Test
    // =========================================================================

    private function testL01RequestHostTrustedHostsFailClosed(): void
    {
        $oldServer = $_SERVER;
        try {
            // Production ohne TRUSTED_HOSTS -> fail-closed auf APP_URL-Host
            $this->withEnv(['APP_ENV' => 'production', 'TRUSTED_HOSTS' => '', 'APP_URL' => 'https://itsm.company.de:8443'], function (): void {
                $_SERVER = ['HTTP_HOST' => 'evil.attacker.tld'];
                $this->assertSame('itsm.company.de:8443', (new Request())->host(), 'L-01: Production ohne TRUSTED_HOSTS nutzt APP_URL-Host statt HTTP_HOST');
            });

            // Production ohne TRUSTED_HOSTS und ohne APP_URL -> fail-closed auf localhost
            $this->withEnv(['APP_ENV' => 'production', 'TRUSTED_HOSTS' => '', 'APP_URL' => ''], function (): void {
                $_SERVER = ['HTTP_HOST' => 'evil.attacker.tld'];
                $this->assertSame('localhost', (new Request())->host(), 'L-01: Production ohne TRUSTED_HOSTS/APP_URL fällt fail-closed auf localhost');
            });

            // TRUSTED_HOSTS gesetzt -> erlaubt gelisteten Host, blockiert fremden Host
            $this->withEnv(['APP_ENV' => 'production', 'TRUSTED_HOSTS' => 'itsm.company.de, helpdesk.company.de', 'APP_URL' => 'https://itsm.company.de'], function (): void {
                $_SERVER = ['HTTP_HOST' => 'helpdesk.company.de:443'];
                $this->assertSame('helpdesk.company.de:443', (new Request())->host(), 'L-01: Gelisteter Host in TRUSTED_HOSTS wird akzeptiert');

                $_SERVER = ['HTTP_HOST' => 'evil.attacker.tld'];
                $this->assertSame('itsm.company.de', (new Request())->host(), 'L-01: Nicht gelisteter Host wird gegen TRUSTED_HOSTS abgewiesen');

                $_SERVER = ['HTTP_HOST' => "itsm.company.de\r\nX-Injected: 1"];
                $this->assertSame('itsm.company.de', (new Request())->host(), 'L-01: CRLF-Injection im HTTP_HOST wird abgewiesen');
            });

            // Dev/Testing ohne TRUSTED_HOSTS -> weiterhin flexibel für lokale Tests
            $this->withEnv(['APP_ENV' => 'testing', 'TRUSTED_HOSTS' => '', 'APP_URL' => 'http://localhost:8080'], function (): void {
                $_SERVER = ['HTTP_HOST' => 'helpdesk.local:8080'];
                $this->assertSame('helpdesk.local:8080', (new Request())->host(), 'L-01: Testing ohne TRUSTED_HOSTS erlaubt syntaktisch gültigen Host');
            });
        } finally {
            $_SERVER = $oldServer;
        }
    }

    // =========================================================================
    // L-02: LocaleController HTTPS-Fallback über APP_URL & .env.example
    // =========================================================================

    private function testL02LocaleCookieHttpsFallbackAndEnvExample(): void
    {
        $oldServer = $_SERVER;
        try {
            $ctrl = new LocaleController();
            $method = new ReflectionMethod(LocaleController::class, 'isCookieSecure');
            $method->setAccessible(true);

            $_SERVER = [];
            $this->withEnv(['APP_URL' => 'https://itsm.example.org'], function () use ($ctrl, $method): void {
                $this->assertSame(true, $method->invoke($ctrl, new Request()), 'L-02: APP_URL=https:// setzt Secure-Flag auch ohne direkten HTTPS-Server-Header');
            });

            $this->withEnv(['APP_URL' => 'http://localhost:8080'], function () use ($ctrl, $method): void {
                $this->assertSame(false, $method->invoke($ctrl, new Request()), 'L-02: Lokales HTTP belässt Secure-Flag auf false');
            });

            $envExample = (string) file_get_contents($this->rootDir . '/.env.example');
            $this->assertTrue(str_contains($envExample, 'TRUSTED_HOSTS=') && str_contains($envExample, 'APP_URL='), 'L-02: .env.example dokumentiert APP_URL und TRUSTED_HOSTS');
        } finally {
            $_SERVER = $oldServer;
        }
    }

    // =========================================================================
    // L-03: Atomarer CSAT-Submit gegen parallele TOCTOU-Mehrfachabgabe
    // =========================================================================

    private function testL03CsatAtomicSingleSubmitRaceProtection(): void
    {
        $pdo = new F119MockPdo();
        $pdo->rowCountQueue = [1, 0];

        $now = new DateTimeImmutable('2026-12-28 10:00:00', new DateTimeZone('UTC'));
        $repo = new CsatRepository($pdo);
        $token = bin2hex(random_bytes(16));

        // 1. Repository-Ebene: SQL erzwingt WHERE submitted_at IS NULL; erstes Update (rowCount=1) -> true, zweites (rowCount=0) -> false
        $first = $repo->submitFeedback(42, 5, 'Super!', '192.0.2.0', $now);
        $second = $repo->submitFeedback(42, 1, 'Race-Überschreibung', '192.0.2.0', $now->modify('+1 second'));

        $this->assertSame(true, $first, 'L-03: Erstes atomares CSAT-Update liefert true');
        $this->assertSame(false, $second, 'L-03: Zweites paralleles CSAT-Update liefert false (rowCount === 0)');
        $this->assertTrue(
            str_contains($pdo->queries[0] ?? '', 'AND `submitted_at` IS NULL'),
            'L-03: CsatRepository::submitFeedback() sichert Einmalabgabe atomar über AND submitted_at IS NULL'
        );

        // 2. Service-Ebene: Simuliertes TOCTOU-Race (findFeedbackByTokenHash meldet offen, submitFeedback liefert false -> ConflictException & kein Audit-Log)
        $auditCount = 0;
        $auditRepo = new class($pdo, $auditCount) extends AuditLogRepository {
            public function __construct(PDO $pdo, public int &$count) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return ++$this->count; }
        };
        $raceCsatRepo = new class($pdo, $now, $token) extends CsatRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $n, private string $t) { parent::__construct($pdo); }
            public function findFeedbackByTokenHash(string $tokenHash): ?TicketFeedback
            {
                return new TicketFeedback(
                    id: 99, ticketId: 1, serviceCenterId: 1, catalogItemId: null, agentId: null,
                    rating: null, comment: null, tokenHash: hash('sha256', $this->t),
                    tokenExpiresAt: $this->n->modify('+7 days'), submittedAt: null,
                    ipAddressPseudonymized: null, createdAt: $this->n,
                );
            }
            public function submitFeedback(int $feedbackId, int $rating, ?string $comment, ?string $pseudonymizedIp, DateTimeImmutable $submittedAt): bool
            {
                return false; // Anderer Worker hat zwischenzeitlich committet
            }
        };

        $csatService = new CsatService(
            pdo:                     $pdo,
            csatRepository:          $raceCsatRepo,
            serviceCenterRepository: new ServiceCenterRepository($pdo),
            serviceCatalogRepository: new ServiceCatalogRepository($pdo),
            userRepository:          new UserRepository($pdo),
            slaRepository:           new SlaRepository($pdo),
            auditLogger:             new AuditLoggerService($auditRepo, new F119Clock($now)),
            clock:                   new F119Clock($now),
        );

        $threwConflict = false;
        try {
            $csatService->submitFeedback(new SubmitFeedbackDto($token, 4, 'Test', '192.0.2.10', 'UA'), $now);
        } catch (ConflictException) {
            $threwConflict = true;
        }
        $this->assertTrue($threwConflict, 'L-03: CsatService wirft ConflictException bei verlorenem atomarem Update-Race');
        $this->assertSame(0, $auditCount, 'L-03: Kein doppelter Audit-Log-Eintrag bei verlorenem CSAT-Race');
        $this->assertTrue(!$pdo->inTransaction(), 'L-03: Transaktion wurde nach ConflictException sauber zurückgerollt');
    }

    // =========================================================================
    // L-04: Generische LDAP-Fehlermeldungen & internes Audit-Logging
    // =========================================================================

    private function testL04LdapGenericErrorMessagesAndInternalAuditLog(): void
    {
        $pdo = new F119MockPdo();
        $now = new DateTimeImmutable('2026-12-28 10:00:00', new DateTimeZone('UTC'));
        $auditActions = [];
        $auditRepo = new class($pdo, $auditActions) extends AuditLogRepository {
            public function __construct(PDO $pdo, public array &$actions) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
            {
                $this->actions[] = $dto->action;
                return count($this->actions);
            }
        };

        $makeConfig = static fn(bool $jit): LdapConfig => new LdapConfig(
            id: 1, isEnabled: true, serverName: 'AD', host: 'dc.local', port: 636,
            encryption: LdapEncryption::LDAPS, verifyCert: true, caCertPath: null,
            bindDn: 'CN=bind', bindPasswordEncrypted: 'enc', baseDn: 'DC=local',
            userSearchFilter: '(sAMAccountName={username})', userSyncFilter: '(objectClass=user)',
            groupBaseDn: 'OU=Groups', groupSearchFilter: '(objectClass=group)',
            groupMemberAttribute: 'member', attributeMapping: [], defaultRoleId: 4,
            jitProvisioning: $jit, syncOnLogin: true, deactivateMissingUsers: false,
            lastSyncAt: null, lastSyncStatus: null, lastSyncMessage: null,
            createdAt: $now, updatedAt: $now,
        );

        $mapRepo = new class($pdo) extends LdapGroupMappingRepository {
            public function findAllByConfigId(int $configId): array { return []; }
        };
        $roleRepo = new class($pdo, $now) extends RoleRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $n) { parent::__construct($pdo); }
            public function findById(int $id): ?Role { return new Role(4, 'requester', 'Melder', null, true, UserRole::REQUESTER, $this->n, ['ticket.create']); }
            public function findPermissionSlugsByRoleId(int $roleId): array { return ['ticket.create']; }
        };

        $cases = [
            'directory_inactive' => [
                'jit'            => true,
                'ldapActive'     => false,
                'existingUser'   => null,
                'expectedAction' => 'ldap_login_blocked_directory_inactive',
            ],
            'source_mismatch' => [
                'jit'            => true,
                'ldapActive'     => true,
                'existingUser'   => new User(10, 4, UserRole::REQUESTER, 'Melder', 'alice', 'alice@example.org', 'hash', 'Alice', 'Local', null, null, true, false, null, 0, null, null, $now, $now, authSource: 'local'),
                'expectedAction' => 'ldap_login_blocked_source_mismatch',
            ],
            'locked' => [
                'jit'            => true,
                'ldapActive'     => true,
                'existingUser'   => new User(11, 4, UserRole::REQUESTER, 'Melder', 'bob', 'bob@example.org', 'hash', 'Bob', 'Locked', null, null, true, false, null, 5, $now->modify('+10 minutes'), null, $now, $now, authSource: 'ldap', ldapGuid: 'guid-bob'),
                'expectedAction' => 'ldap_login_blocked_locked',
            ],
            'local_inactive' => [
                'jit'            => true,
                'ldapActive'     => true,
                'existingUser'   => new User(12, 4, UserRole::REQUESTER, 'Melder', 'carol', 'carol@example.org', 'hash', 'Carol', 'Off', null, null, false, false, null, 0, null, null, $now, $now, authSource: 'ldap', ldapGuid: 'guid-carol'),
                'expectedAction' => 'ldap_login_blocked_inactive',
            ],
            'jit_disabled' => [
                'jit'            => false,
                'ldapActive'     => true,
                'existingUser'   => null,
                'expectedAction' => 'ldap_login_blocked_jit_disabled',
            ],
        ];

        $client = new LdapClientService();
        try {
            foreach ($cases as $label => $spec) {
                $auditActions = [];
                $cfg = $makeConfig($spec['jit']);
                $cfgRepo = new class($pdo, $cfg) extends LdapConfigRepository {
                    public function __construct(PDO $pdo, private LdapConfig $c) { parent::__construct($pdo); }
                    public function findConfig(): ?LdapConfig { return $this->c; }
                };
                $existingUser = $spec['existingUser'];
                $userRepo = new class($pdo, $existingUser) extends UserRepository {
                    public function __construct(PDO $pdo, private ?User $u) { parent::__construct($pdo); }
                    public function findByLdapGuid(string $guid): ?User { return $this->u; }
                    public function findByUsername(string $username): ?User { return $this->u; }
                    public function findByEmail(string $email): ?User { return $this->u; }
                };
                $ldapActive = $spec['ldapActive'];
                LdapClientService::setMockHandler(static function (string $method) use ($ldapActive): mixed {
                    if ($method === 'authenticate') { return true; }
                    if ($method === 'findUserByUsername') {
                        return new LdapUserRecord('guid-x', 'cn=x', 'user.x', 'user.x@example.org', 'Test', 'User', null, null, [], $ldapActive);
                    }
                    return null;
                });

                $svc = new LdapAuthService(
                    pdo:                    $pdo,
                    configRepository:       $cfgRepo,
                    groupMappingRepository: $mapRepo,
                    userRepository:         $userRepo,
                    auditLogger:            new AuditLoggerService($auditRepo, new F119Clock($now)),
                    ldapClient:             $client,
                    clock:                  new F119Clock($now),
                    roleRepository:         $roleRepo,
                );

                $caughtMsg = null;
                try {
                    $svc->attemptLdapLogin('user.x', 'ValidPass123!', '198.51.100.50', 'TestUA');
                } catch (ValidationException $e) {
                    $caughtMsg = $e->getMessage();
                }

                $this->assertSame('Ungültige Zugangsdaten.', $caughtMsg, "L-04 ({$label}): Externe Fehlermeldung ist streng generisch");
                $this->assertTrue(in_array($spec['expectedAction'], $auditActions, true), "L-04 ({$label}): Internes Audit-Log protokolliert {$spec['expectedAction']}");
            }
        } finally {
            LdapClientService::setMockHandler(null);
        }
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function createStubObject(string $class): object
    {
        return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }
}
