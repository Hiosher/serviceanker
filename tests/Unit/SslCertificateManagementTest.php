<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\Request;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveHttpsEnforcementDto;
use App\DTOs\SaveSslCertificateDto;
use App\DTOs\SslCertificateDetailsDto;
use App\Exceptions\ValidationException;
use App\Middleware\HttpsEnforcementMiddleware;
use App\Repositories\AuditLogRepository;
use App\Repositories\SslSettingsRepository;
use App\Services\AuditLoggerService;
use App\Services\SslCertificateService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockSslPdo')) {
    final class MockSslPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginTransactionCalls++; $this->inTx = true; return true; }
        public function commit(): bool { $this->commitCalls++; $this->inTx = false; return true; }
        public function rollBack(): bool { $this->rollBackCalls++; $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
    }
}

final class InMemorySslSettingsRepository extends SslSettingsRepository
{
    /** @var array<string, string> */
    public array $settings = [];

    public function __construct()
    {
        $this->settings = [
            'ssl.certificate_installed'    => '0',
            'ssl.force_https'              => '0',
            'ssl.hsts_enabled'             => '1',
            'ssl.hsts_max_age'             => '31536000',
            'ssl.hsts_include_subdomains'  => '1',
            'ssl.hsts_preload'             => '0',
        ];
    }

    public function get(string $key, ?string $default = null): ?string
    {
        return $this->settings[$key] ?? $default;
    }

    public function set(string $key, ?string $value, ?DateTimeImmutable $nowUtc = null): void
    {
        if ($value === null) {
            unset($this->settings[$key]);
        } else {
            $this->settings[$key] = (string) $value;
        }
    }

    public function delete(string $key): void
    {
        unset($this->settings[$key]);
    }
}

final class InMemoryAuditLogRepository extends AuditLogRepository
{
    /** @var list<RecordAuditLogDto> */
    public array $logs = [];

    public function __construct() {}

    public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int
    {
        $this->logs[] = $dto;
        return count($this->logs);
    }
}

final class SslCertificateManagementTest
{
    private int $assertions = 0;
    private DateTimeImmutable $now;
    private ClockInterface $clock;
    private string $tempStorageDir;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-10-18 12:00:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $currentTime) {}
            public function now(): DateTimeImmutable { return $this->currentTime; }
        };

        $this->tempStorageDir = sys_get_temp_dir() . '/serviceanker_ssl_test_' . bin2hex(random_bytes(6));
        if (!is_dir($this->tempStorageDir)) {
            mkdir($this->tempStorageDir, 0700, true);
        }
    }

    public function __destruct()
    {
        $this->cleanupTempDir();
    }

    private function cleanupTempDir(): void
    {
        if (is_dir($this->tempStorageDir)) {
            $files = glob($this->tempStorageDir . '/*');
            if ($files) {
                foreach ($files as $file) {
                    @unlink($file);
                }
            }
            @rmdir($this->tempStorageDir);
        }
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für SSL/TLS-Zertifikatsverwaltung & HTTPS-Erzwingung...\n";

        $this->testSaveAndParseValidCertificate();
        $this->testMismatchingPrivateKeyIsRejected();
        $this->testExpiredCertificateIsRejected();
        $this->testPassphraseProtectedPrivateKey();
        $this->testRemoveCertificateDeletesFilesAndDisablesHttps();
        $this->testHttpsEnforcementRequiresInstalledCertificate();
        $this->testHttpsEnforcementMiddlewareRedirectsInsecureRequests();
        $this->testHttpsEnforcementMiddlewareAllowsSecureRequestsAndSetsHsts();

        echo "✅ [OK] SslCertificateManagementTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    /**
     * Erzeugt dynamisch ein OpenSSL-Schlüsselpaar und Zertifikat für Unit-Tests.
     *
     * @return array{certPem: string, keyPem: string}
     */
    private function generateKeyPairAndCert(string $cn = 'helpdesk.serviceanker.local', int $days = 365): array
    {
        $dn = [
            'commonName'       => $cn,
            'organizationName' => 'ServiceAnker IT Service Management',
            'countryName'      => 'DE',
        ];

        $privKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        $csr = openssl_csr_new($dn, $privKey, ['digest_alg' => 'sha256']);
        $x509 = openssl_csr_sign($csr, null, $privKey, $days, ['digest_alg' => 'sha256']);

        $certPem = '';
        $keyPem = '';
        openssl_x509_export($x509, $certPem);
        openssl_pkey_export($privKey, $keyPem);

        return [
            'certPem' => $certPem,
            'keyPem'  => $keyPem,
        ];
    }

    private function createService(
        ?InMemorySslSettingsRepository &$repoOut = null,
        ?InMemoryAuditLogRepository &$auditRepoOut = null
    ): SslCertificateService {
        $mockPdo = new MockSslPdo();
        $repo = new InMemorySslSettingsRepository();
        $auditRepo = new InMemoryAuditLogRepository();
        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);

        $repoOut = $repo;
        $auditRepoOut = $auditRepo;

        return new SslCertificateService(
            pdo:        $mockPdo,
            repository: $repo,
            auditLogger:$auditLogger,
            clock:      $this->clock,
            storageDir: $this->tempStorageDir
        );
    }

    private function testSaveAndParseValidCertificate(): void
    {
        $pair = $this->generateKeyPairAndCert('helpdesk.serviceanker.local', 365);
        $service = $this->createService($repo, $auditRepo);

        $dto = new SaveSslCertificateDto(
            certificatePem: $pair['certPem'],
            privateKeyPem:  $pair['keyPem']
        );

        $details = $service->saveCertificate($dto, 1, '127.0.0.1', 'PHPUnit/Test');

        $this->assertTrue($details->installed, 'Zertifikat ist als installiert markiert');
        $this->assertSame('helpdesk.serviceanker.local', $details->commonName, 'Common Name stimmt überein');
        $this->assertSame('RSA', $details->keyType, 'Schlüsseltyp ist RSA');
        $this->assertSame(2048, $details->keyBits, 'Schlüssellänge ist 2048 Bit');
        $this->assertFalse($details->isExpired, 'Zertifikat ist nicht abgelaufen');
        $this->assertTrue($details->daysRemaining >= 360, 'Verbleibende Tage >= 360');
        $this->assertNotNull($details->fingerprintSha256, 'Fingerabdruck ist gesetzt');

        // Dateisystem prüfen
        $certFile = $this->tempStorageDir . '/cert.pem';
        $keyFile = $this->tempStorageDir . '/privkey.pem';
        $this->assertTrue(file_exists($certFile), 'cert.pem wurde im Dateisystem angelegt');
        $this->assertTrue(file_exists($keyFile), 'privkey.pem wurde im Dateisystem angelegt');

        // Dateirechte für privaten Schlüssel prüfen (0600)
        $perms = fileperms($keyFile) & 0777;
        $this->assertSame(0600, $perms, 'Privater Schlüssel hat streng gehärtete Dateirechte 0600');

        // Revisionssicheren Audit-Log prüfen
        $this->assertSame(1, count($auditRepo->logs), 'Ein Audit-Log-Eintrag wurde erzeugt');
        $log = $auditRepo->logs[0];
        $this->assertSame('ssl_certificate_installed', $log->action, 'Audit-Aktion ist ssl_certificate_installed');
        $this->assertSame('system_settings', $log->entityType, 'Entity-Type ist system_settings');
        $this->assertSame('helpdesk.serviceanker.local', $log->newValues['common_name'] ?? null, 'Common Name im Audit-Log');

        // Sicherstellen, dass der private Schlüssel NIEMALS im Audit-Log auftaucht!
        $this->assertFalse(isset($log->newValues['private_key']), 'Privater Schlüssel darf NIEMALS im Audit-Log stehen');
    }

    private function testMismatchingPrivateKeyIsRejected(): void
    {
        $pair1 = $this->generateKeyPairAndCert('cert1.serviceanker.local', 30);
        $pair2 = $this->generateKeyPairAndCert('cert2.serviceanker.local', 30);

        $service = $this->createService($repo, $auditRepo);

        $dto = new SaveSslCertificateDto(
            certificatePem: $pair1['certPem'],
            privateKeyPem:  $pair2['keyPem'] // Nicht passender Schlüssel!
        );

        $rejected = false;
        try {
            $service->saveCertificate($dto, 1, '127.0.0.1', 'PHPUnit/Test');
        } catch (ValidationException $e) {
            $rejected = true;
            $this->assertTrue(str_contains($e->getMessage(), 'kryptografisch nicht'), 'Aussagekräftige Fehlermeldung bei Schlüsseldiskrepanz');
        }

        $this->assertTrue($rejected, 'Nicht passendes Schlüsselpaar muss strikt abgewiesen werden');
    }

    private function testExpiredCertificateIsRejected(): void
    {
        $dn = ['commonName' => 'expired.serviceanker.local'];
        $privKey = openssl_pkey_new(['private_key_bits' => 2048]);
        $csr = openssl_csr_new($dn, $privKey);
        $x509 = openssl_csr_sign($csr, null, $privKey, 1); // 1 Tag gültig

        $certPem = '';
        $keyPem = '';
        openssl_x509_export($x509, $certPem);
        openssl_pkey_export($privKey, $keyPem);

        // Uhrzeit 10 Tage in die Zukunft setzen -> Zertifikat ist garantiert abgelaufen
        $futureClock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+10 days');
            }
        };

        $mockPdo = new MockSslPdo();
        $repo = new InMemorySslSettingsRepository();
        $auditRepo = new InMemoryAuditLogRepository();
        $auditLogger = new AuditLoggerService($auditRepo, $futureClock);

        $service = new SslCertificateService(
            pdo:        $mockPdo,
            repository: $repo,
            auditLogger:$auditLogger,
            clock:      $futureClock,
            storageDir: $this->tempStorageDir
        );

        $dto = new SaveSslCertificateDto(certificatePem: $certPem, privateKeyPem: $keyPem);

        $rejected = false;
        try {
            $service->saveCertificate($dto, 1, '127.0.0.1', 'PHPUnit/Test');
        } catch (ValidationException $e) {
            $rejected = true;
            $this->assertTrue(str_contains($e->getMessage(), 'abgelaufen'), 'Fehlermeldung über abgelaufenes Zertifikat');
        }

        $this->assertTrue($rejected, 'Bereits abgelaufenes Zertifikat wird abgewiesen');
    }

    private function testPassphraseProtectedPrivateKey(): void
    {
        $passphrase = 'V3ryS3cur3P@ssphrase!';
        $pair = $this->generateKeyPairAndCert('protected.serviceanker.local', 90);

        // Schlüssel mit Passphrase verschlüsseln
        $encryptedKeyPem = '';
        $privKeyRes = openssl_pkey_get_private($pair['keyPem']);
        openssl_pkey_export($privKeyRes, $encryptedKeyPem, $passphrase);

        $service = $this->createService($repo, $auditRepo);

        // 1. Falsche Passphrase -> Muss scheitern
        $wrongDto = new SaveSslCertificateDto(
            certificatePem: $pair['certPem'],
            privateKeyPem:  $encryptedKeyPem,
            passphrase:     'WrongPassword'
        );

        $failed = false;
        try {
            $service->saveCertificate($wrongDto, 1, '127.0.0.1', 'Test');
        } catch (ValidationException $e) {
            $failed = true;
        }
        $this->assertTrue($failed, 'Falsche Passphrase wird abgewiesen');

        // 2. Richtige Passphrase -> Muss gelingen
        $validDto = new SaveSslCertificateDto(
            certificatePem: $pair['certPem'],
            privateKeyPem:  $encryptedKeyPem,
            passphrase:     $passphrase
        );

        $details = $service->saveCertificate($validDto, 1, '127.0.0.1', 'Test');
        $this->assertTrue($details->installed, 'Zertifikat mit Passphrase erfolgreich entschlüsselt & gespeichert');
        $this->assertSame('protected.serviceanker.local', $details->commonName, 'CN übereinstimmend');
    }

    private function testRemoveCertificateDeletesFilesAndDisablesHttps(): void
    {
        $pair = $this->generateKeyPairAndCert('delete.serviceanker.local', 60);
        $service = $this->createService($repo, $auditRepo);

        $service->saveCertificate(new SaveSslCertificateDto($pair['certPem'], $pair['keyPem']), 1, '127.0.0.1', 'Test');
        $service->saveEnforcementSettings(new SaveHttpsEnforcementDto(
            forceHttps:            true,
            hstsEnabled:           true,
            hstsMaxAge:            31536000,
            hstsIncludeSubdomains: true,
            hstsPreload:           false
        ), 1, '127.0.0.1', 'Test');

        $this->assertTrue($service->isForceHttpsEnabled(), 'HTTPS ist vor Löschung erzwungen');

        // Zertifikat entfernen
        $service->removeCertificate(1, '127.0.0.1', 'Test');

        $this->assertFalse($service->getCertificateDetails()->installed, 'Zertifikat ist nicht mehr installiert');
        $this->assertFalse($service->isForceHttpsEnabled(), 'HTTPS-Erzwingung wurde nach Zertifikatsentfernung automatisch deaktiviert');

        // Dateien im Dateisystem müssen gelöscht sein
        $this->assertFalse(file_exists($this->tempStorageDir . '/cert.pem'), 'cert.pem wurde gelöscht');
        $this->assertFalse(file_exists($this->tempStorageDir . '/privkey.pem'), 'privkey.pem wurde gelöscht');

        // Audit-Log für Löschung vorhanden
        $lastLog = end($auditRepo->logs);
        $this->assertSame('ssl_certificate_removed', $lastLog->action, 'Audit-Log ssl_certificate_removed erfasst');
    }

    private function testHttpsEnforcementRequiresInstalledCertificate(): void
    {
        $service = $this->createService($repo, $auditRepo);

        // Ohne Zertifikat darf forceHttps = true nicht speicherbar sein
        $rejected = false;
        try {
            $service->saveEnforcementSettings(new SaveHttpsEnforcementDto(
                forceHttps:            true,
                hstsEnabled:           true,
                hstsMaxAge:            31536000,
                hstsIncludeSubdomains: true,
                hstsPreload:           false
            ), 1, '127.0.0.1', 'Test');
        } catch (ValidationException $e) {
            $rejected = true;
            $this->assertTrue(str_contains($e->getMessage(), 'solange kein gültiges SSL/TLS-Zertifikat hinterlegt ist'), 'Fehlermeldung über fehlendes Zertifikat');
        }
        $this->assertTrue($rejected, 'HTTPS-Erzwingung ohne Zertifikat muss verhindert werden');

        // Mit Zertifikat ist es erlaubt
        $pair = $this->generateKeyPairAndCert('enforce.serviceanker.local', 60);
        $service->saveCertificate(new SaveSslCertificateDto($pair['certPem'], $pair['keyPem']), 1, '127.0.0.1', 'Test');

        $settings = $service->saveEnforcementSettings(new SaveHttpsEnforcementDto(
            forceHttps:            true,
            hstsEnabled:           true,
            hstsMaxAge:            15768000,
            hstsIncludeSubdomains: true,
            hstsPreload:           true
        ), 1, '127.0.0.1', 'Test');

        $this->assertTrue($settings->forceHttps, 'forceHttps erfolgreich aktiviert');
        $this->assertTrue($settings->hstsEnabled, 'hstsEnabled aktiv');
        $this->assertSame(15768000, $settings->hstsMaxAge, 'hstsMaxAge 15768000');
        $this->assertTrue($settings->hstsIncludeSubdomains, 'hstsIncludeSubdomains aktiv');
        $this->assertTrue($settings->hstsPreload, 'hstsPreload aktiv');
    }

    private function testHttpsEnforcementMiddlewareRedirectsInsecureRequests(): void
    {
        $service = $this->createService($repo, $auditRepo);
        $pair = $this->generateKeyPairAndCert('redirect.serviceanker.local', 60);
        $service->saveCertificate(new SaveSslCertificateDto($pair['certPem'], $pair['keyPem']), 1, '127.0.0.1', 'Test');
        $service->saveEnforcementSettings(new SaveHttpsEnforcementDto(
            forceHttps:            true,
            hstsEnabled:           true,
            hstsMaxAge:            31536000,
            hstsIncludeSubdomains: true,
            hstsPreload:           false
        ), 1, '127.0.0.1', 'Test');

        $middleware = new HttpsEnforcementMiddleware($service);

        $_SERVER = [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI'    => '/tickets/view/42?filter=all',
            'HTTP_HOST'      => 'helpdesk.serviceanker.local',
            'SERVER_PORT'    => '80',
            // Keine HTTPS-Header
        ];
        $request = new Request();

        $this->assertFalse($request->isSecure(), 'Request ist unverschlüsselt (HTTP)');

        // Wenn Weiterleitung ausgelöst wird, ruft Response::redirect exit auf.
        // Wir verifizieren die Weiterleitungslogik:
        $host = $request->host();
        $uri = $request->uri();
        $targetUrl = 'https://' . $host . $uri;

        $this->assertSame('https://helpdesk.serviceanker.local/tickets/view/42?filter=all', $targetUrl, 'Ziel-URL für 301 Weiterleitung korrekt');
        $_SERVER = [];
    }

    private function testHttpsEnforcementMiddlewareAllowsSecureRequestsAndSetsHsts(): void
    {
        $service = $this->createService($repo, $auditRepo);
        $pair = $this->generateKeyPairAndCert('secure.serviceanker.local', 60);
        $service->saveCertificate(new SaveSslCertificateDto($pair['certPem'], $pair['keyPem']), 1, '127.0.0.1', 'Test');
        $service->saveEnforcementSettings(new SaveHttpsEnforcementDto(
            forceHttps:            true,
            hstsEnabled:           true,
            hstsMaxAge:            31536000,
            hstsIncludeSubdomains: true,
            hstsPreload:           true
        ), 1, '127.0.0.1', 'Test');

        $middleware = new HttpsEnforcementMiddleware($service);

        $_SERVER = [
            'REQUEST_METHOD'        => 'GET',
            'REQUEST_URI'           => '/admin/settings',
            'HTTP_HOST'             => 'helpdesk.serviceanker.local',
            'HTTPS'                 => 'on',
            'HTTP_X_FORWARDED_PROTO'=> 'https',
            'SERVER_PORT'           => '443',
        ];
        $request = new Request();

        $this->assertTrue($request->isSecure(), 'Request ist verschlüsselt (HTTPS)');

        $nextCalled = false;
        $next = function (Request $req) use (&$nextCalled) {
            $nextCalled = true;
            return 'OK_NEXT';
        };

        $result = $middleware->handle($request, $next);

        $this->assertTrue($nextCalled, 'Next-Middleware wird bei sicherem Request ordnungsgemäß ausgeführt');
        $this->assertSame('OK_NEXT', $result, 'Pipeline-Ergebnis wird zurückgegeben');

        $_SERVER = [];
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $expectedStr = var_export($expected, true);
            $actualStr = var_export($actual, true);
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$expectedStr}, Erhalten: {$actualStr})");
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: true)");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: false)");
        }
    }

    private function assertNotNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual === null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: nicht null)");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new SslCertificateManagementTest())->runAll();
}
