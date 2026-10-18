<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\Env;
use App\Core\Response;
use App\DTOs\CreateWebhookSubscriptionDto;
use App\DTOs\ReportExportRequestDto;
use App\Enums\ExportFormat;
use App\Enums\ReportType;
use App\Enums\WebhookPayloadFormat;
use App\Exceptions\ValidationException;
use App\Repositories\ReportingRepository;
use App\Repositories\WebhookRepository;
use App\Services\AuditLoggerService;
use App\Services\ReportingService;
use App\Services\WebhookQueueService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class SecurityHardeningTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        echo "⏳ Starte Tests für Security Hardening & Schutzmechanismen...\n";

        $this->testCryptoEnforcesAppKeyInProduction();
        $this->testCsvFormulaInjectionProtection();
        $this->testWebhookSsrfValidation();
        $this->testResponseSecurityHeadersMethodExists();

        echo "✅ [OK] SecurityHardeningTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function testCryptoEnforcesAppKeyInProduction(): void
    {
        $oldEnv = getenv('APP_ENV');
        $oldKey = getenv('APP_KEY');

        try {
            putenv('APP_ENV=production');
            putenv('APP_KEY=');
            unset($_ENV['APP_KEY']);
            $_ENV['APP_ENV'] = 'production';

            $threw = false;
            try {
                Crypto::encrypt('test-secret');
            } catch (RuntimeException $e) {
                $threw = true;
                $this->assertStringContains('Kritischer Sicherheitsfehler', $e->getMessage(), 'Fehlermeldung bei fehlendem APP_KEY');
            }
            $this->assertTrue($threw, 'Crypto wirft RuntimeException in Produktion wenn APP_KEY fehlt');

            // Mit gesetztem APP_KEY
            putenv('APP_KEY=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef');
            $_ENV['APP_KEY'] = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

            $encrypted = Crypto::encrypt('secret-data');
            $this->assertTrue(!empty($encrypted), 'Verschlüsselung mit gesetztem APP_KEY erfolgreich');
            $decrypted = Crypto::decrypt($encrypted);
            $this->assertSame('secret-data', $decrypted, 'Entschlüsselung liefert Originalwert');
        } finally {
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

    private function testCsvFormulaInjectionProtection(): void
    {
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-18 12:00:00', new \DateTimeZone('UTC'));
            }
        };

        $mockRepo = new class extends ReportingRepository {
            public function __construct() {}
            public function findAuditLogsForExport(?string $startDate = null, ?string $endDate = null): array {
                return [
                    [
                        'id'         => 1,
                        'created_at' => '2026-10-18 10:00:00',
                        'actor_name' => '=cmd|\' /C calc\'!A0', // Formel 1
                        'action'     => '+SUM(1+1)',             // Formel 2
                        'details'    => '@evil.site',            // Formel 3
                        'status'     => '-100',                  // Formel 4
                        'safe_text'  => 'Normaler Text',
                    ],
                ];
            }
        };

        $auditRepo = new class extends \App\Repositories\AuditLogRepository {
            public function __construct() {}
            public function insert(\App\DTOs\RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                return 1;
            }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $clock);

        $reportingService = new ReportingService($mockRepo, $auditLogger, $clock);
        $export = $reportingService->generateExport(new ReportExportRequestDto(
            reportType: ReportType::AUDIT_COMPLIANCE,
            format:     ExportFormat::CSV,
            userId:     1,
        ));

        // Formelzeichen müssen durch vorangestelltes ' entschärft sein
        $this->assertStringContains("'=cmd|", $export->content, 'Gleichheitszeichen mit Quote entschärft');
        $this->assertStringContains("'+SUM(1+1)", $export->content, 'Pluszeichen mit Quote entschärft');
        $this->assertStringContains("'@evil.site", $export->content, 'At-Zeichen mit Quote entschärft');
        $this->assertStringContains("'-100", $export->content, 'Minuszeichen mit Quote entschärft');
        $this->assertStringContains('Normaler Text', $export->content, 'Normaler Text bleibt unverändert');
    }

    private function testWebhookSsrfValidation(): void
    {
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-18 12:00:00', new \DateTimeZone('UTC'));
            }
        };

        $mockRepo = new class extends WebhookRepository {
            public function __construct() {}
        };

        $service = new WebhookQueueService($mockRepo, $clock);

        // 1. file:// Protokoll
        $threw = false;
        try {
            $service->createSubscription(new CreateWebhookSubscriptionDto(
                name:             'File Traversal Test',
                targetUrl:        'file:///etc/passwd',
                httpMethod:       'POST',
                secretToken:      null,
                subscribedEvents: ['*'],
                filterServiceCenterId: null,
                payloadFormat:    WebhookPayloadFormat::GENERIC_JSON,
                isActive:         true,
            ));
        } catch (ValidationException $e) {
            $threw = true;
            $this->assertStringContains('HTTP- oder HTTPS-Protokoll', $e->getMessage(), 'file:// wird abgelehnt');
        }
        $this->assertTrue($threw, 'file:// URLs werden validiert und abgelehnt');

        // 2. Cloud Metadata Endpoint
        $threw = false;
        try {
            $service->createSubscription(new CreateWebhookSubscriptionDto(
                name:             'Metadata SSRF Test',
                targetUrl:        'http://169.254.169.254/latest/meta-data/',
                httpMethod:       'POST',
                secretToken:      null,
                subscribedEvents: ['*'],
                filterServiceCenterId: null,
                payloadFormat:    WebhookPayloadFormat::GENERIC_JSON,
                isActive:         true,
            ));
        } catch (ValidationException $e) {
            $threw = true;
            $this->assertStringContains('Metadaten', $e->getMessage(), '169.254.169.254 wird blockiert');
        }
        $this->assertTrue($threw, 'Cloud-Metadaten-IPs werden blockiert');
    }

    private function testResponseSecurityHeadersMethodExists(): void
    {
        $this->assertTrue(method_exists(Response::class, 'sendSecurityHeaders'), 'Response::sendSecurityHeaders existiert');
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $expStr = var_export($expected, true);
            $actStr = var_export($actual, true);
            throw new RuntimeException("Assertion failed: {$message}\nExpected: {$expStr}\nActual: {$actStr}");
        }
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message} (expected true, got false)");
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion failed: {$message}\nNeedle '{$needle}' not found in:\n{$haystack}");
        }
    }
}

(new SecurityHardeningTest())->runAll();
