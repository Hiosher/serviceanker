<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\CliGuard;
use App\Core\Crypto;
use App\Core\CsvSafetyHelper;
use App\Core\MarkdownHelper;
use App\Core\UrlSafetyValidator;
use App\Core\View;
use App\Exceptions\ValidationException;
use App\Middleware\AuthMiddleware;
use App\Services\DatabaseGrantGeneratorService;
use App\Services\DatabaseMigrationService;
use App\Services\ProcurementDocumentExtractorService;
use App\Services\TotpService;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class SecurityAuditRemediationTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        echo "⏳ Starte Tests für Security Audit Remediation...\n";

        $this->testUrlSafetyValidatorSsrfBypasses();
        $this->testCryptoFailClosedAndPurposeSeparation();
        $this->testCsvSafetyNullByteAndUnicodeWhitespace();
        $this->testAuthMiddlewareSafeRedirectUrl();
        $this->testMarkdownAndViewXssHardening();
        $this->testTotpRecoveryCodesEntropyAndHmac();
        $this->testDatabaseMigrationBlocksSqliteAndGrantGeneratorHardening();
        $this->testPdfExtractorSafeStreamHandling();
        $this->testCliGuardAllowsNativeAndShellCgiBlocksWebSapis();
        $this->testStrictCspAndControllerHardeningStaticAssertions();
        $this->testFrontendDomXssHardeningStaticAssertions();

        echo "✅ [OK] SecurityAuditRemediationTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function testUrlSafetyValidatorSsrfBypasses(): void
    {
        $blockedUrls = [
            ['http://localhost./api', false, 'Trailing-Dot localhost'],
            ['http://0x000000007f000001/', false, 'Hex/IP-Obfuskation 127.0.0.1'],
            ['http://[fd00:ec2::254]/latest/meta-data/', true, 'AWS IPv6 Metadata even with allowPrivate=true'],
            ['http://[::ffff:127.0.0.1]/', false, 'IPv4-mapped IPv6 Loopback'],
            ['http://[64:ff9b::169.254.169.254]/latest/meta-data/', true, 'NAT64 Cloud Metadata'],
            ['http://[fec0::1]/', false, 'Deprecated IPv6 Site-Local'],
            ['http://240.0.0.1/', false, 'IPv4 Reserved Class E'],
        ];

        foreach ($blockedUrls as [$url, $allowPrivate, $label]) {
            $threw = false;
            try {
                UrlSafetyValidator::assertSafeOutgoingUrl($url, $allowPrivate);
            } catch (ValidationException) {
                $threw = true;
            }
            $this->assertTrue($threw, "SSRF URL blockiert: {$label} ({$url})");
        }

        foreach (['127.0.0.1', '::ffff:127.0.0.1', 'localhost.'] as $host) {
            $threw = false;
            try {
                UrlSafetyValidator::assertSafeHost($host, false, 'TestHost');
            } catch (ValidationException) {
                $threw = true;
            }
            $this->assertTrue($threw, "SSRF Host blockiert: {$host}");
        }
    }

    private function testCryptoFailClosedAndPurposeSeparation(): void
    {
        $oldEnv = getenv('APP_ENV');
        $oldKey = getenv('APP_KEY');

        try {
            foreach (['', 'staging'] as $strictEnv) {
                putenv("APP_ENV={$strictEnv}");
                $_ENV['APP_ENV'] = $strictEnv;
                putenv('APP_KEY=');
                unset($_ENV['APP_KEY']);

                $threw = false;
                try {
                    Crypto::encrypt('sensitive-payload');
                } catch (RuntimeException) {
                    $threw = true;
                }
                $this->assertTrue($threw, "Crypto fail-closed bei APP_ENV='{$strictEnv}' ohne APP_KEY");
            }

            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = 'testing';
            putenv('APP_KEY=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef');
            $_ENV['APP_KEY'] = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

            $webhookKey = Crypto::derivePurposeKey('webhook');
            $totpKey = Crypto::derivePurposeKey('totp');
            $this->assertSame(32, strlen($webhookKey), 'Purpose-Key hat 32 Bytes');
            $this->assertTrue($webhookKey !== $totpKey, 'Domain Separation zwischen Purpose-Keys');

            $cipher = Crypto::encrypt('api-secret-xyz');
            $this->assertTrue($cipher !== null && $cipher !== 'api-secret-xyz', 'Encrypt liefert Chiffretext');
            $this->assertSame('api-secret-xyz', Crypto::decrypt($cipher), 'Decrypt Roundtrip stimmt');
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

    private function testCsvSafetyNullByteAndUnicodeWhitespace(): void
    {
        $nullFormula = CsvSafetyHelper::sanitizeCell("\0=cmd|'/C calc'!A0");
        $this->assertTrue(str_starts_with($nullFormula, "'"), 'NUL-Byte vor Formel wird geescaped');

        $nbspFormula = CsvSafetyHelper::sanitizeCell("\u{00A0}+1+1");
        $this->assertTrue(str_starts_with($nbspFormula, "'"), 'NBSP vor Formel wird geescaped');

        $benign = CsvSafetyHelper::sanitizeCell('Normales Ticket');
        $this->assertSame('Normales Ticket', $benign, 'Harmloser Text bleibt unverändert');
    }

    private function testAuthMiddlewareSafeRedirectUrl(): void
    {
        $this->assertTrue(!AuthMiddleware::isSafeRedirectUrl("/admin\t/users"), 'Tab im Redirect-Pfad wird blockiert');
        $this->assertTrue(!AuthMiddleware::isSafeRedirectUrl("/\n/evil"), 'Newline im Redirect-Pfad wird blockiert');
        $this->assertTrue(!AuthMiddleware::isSafeRedirectUrl('//evil.example/phish'), 'Protocol-relative Redirect wird blockiert');
        $this->assertTrue(AuthMiddleware::isSafeRedirectUrl('/tickets/42?tab=comments'), 'Sicherer relativer Pfad wird akzeptiert');
    }

    private function testMarkdownAndViewXssHardening(): void
    {
        $rendered = MarkdownHelper::render(
            "Hallo <script>alert(1)</script><img/src=x/onerror=alert(1)><img/src=\"x\"/onerror=alert(1)><a/href=x/onclick=alert(1)>X</a> [klick](javascript:alert(1))",
            '/admin',
            'README.md'
        );
        $this->assertTrue(!str_contains(strtolower($rendered), '<script'), 'Script-Tag wird aus Markdown entfernt');
        $this->assertTrue(!str_contains(strtolower($rendered), 'onerror'), 'Slash-getrennter Event-Handler wird entfernt');
        $this->assertTrue(!str_contains(strtolower($rendered), 'onclick'), 'Slash-getrennter onclick-Handler in href wird entfernt');
        $this->assertTrue(!str_contains(strtolower($rendered), 'javascript:'), 'javascript:-Schema wird auch bei /admin docBasePath entfernt');

        $this->assertSame('#', View::safeHref('javascript:alert(1)'), 'View::safeHref blockiert javascript:');
        $this->assertSame('#', View::safeHref('data:text/html,<script>alert(1)</script>'), 'View::safeHref blockiert data:');
        $this->assertSame('#', View::safeHref('vbscript:msgbox(1)'), 'View::safeHref blockiert vbscript:');
        $this->assertSame('#', View::safeHref('//evil.example/steal'), 'View::safeHref blockiert //');
        $this->assertSame('https://example.org/app?a=1&amp;b=2', View::safeHref('https://example.org/app?a=1&b=2'), 'View::safeHref erlaubt https und escaped einmalig');
        $this->assertSame('/tickets/10?tab=logs', View::safeHref('/tickets/10?tab=logs'), 'View::safeHref erlaubt relative App-Links');
    }

    private function testTotpRecoveryCodesEntropyAndHmac(): void
    {
        $ref = new ReflectionClass(TotpService::class);
        /** @var TotpService $totp */
        $totp = $ref->newInstanceWithoutConstructor();

        $codes = $totp->generateRecoveryCodes(4);
        $this->assertSame(4, count($codes), 'Anzahl generierter Recovery-Codes stimmt');
        foreach ($codes as $code) {
            $this->assertTrue(
                preg_match('/^[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}$/', $code) === 1,
                "Recovery-Code hat 64-Bit-Hex-Format ({$code})"
            );
        }

        $oldKey = getenv('APP_KEY');
        try {
            putenv('APP_KEY=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef');
            $_ENV['APP_KEY'] = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

            $hash1 = $totp->hashRecoveryCode($codes[0]);
            $hash2 = $totp->hashRecoveryCode(str_replace('-', '', strtoupper($codes[0])));
            $this->assertSame($hash1, $hash2, 'Normalisierung vor Recovery-HMAC konsistent');
            $this->assertTrue(
                $hash1 !== hash('sha256', strtoupper(str_replace('-', '', $codes[0]))),
                'Recovery-Code wird per HMAC mit Server-Secret statt ungesalzenem SHA-256 gehasht'
            );
        } finally {
            if ($oldKey !== false) {
                putenv("APP_KEY={$oldKey}");
                $_ENV['APP_KEY'] = $oldKey;
            } else {
                putenv('APP_KEY');
                unset($_ENV['APP_KEY']);
            }
        }
    }

    private function testDatabaseMigrationBlocksSqliteAndGrantGeneratorHardening(): void
    {
        $migrationService = new DatabaseMigrationService();
        $res = $migrationService->testConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->assertTrue(($res['success'] ?? true) === false, 'DatabaseMigrationService::testConnection blockiert sqlite');

        $grants = new DatabaseGrantGeneratorService();
        $pgSql = $grants->generatePgsql(
            database: 'serviceanker',
            appUser: 'app_user',
            appPassword: 'pw$$break;SELECT 1;$sa_grant$evil',
            migratorUser: 'mig_user',
            migratorPassword: 'mig$$pw'
        );
        $this->assertTrue(
            preg_match('/DO\s+\$\$|\bAS\s+\$\$/i', $pgSql) !== 1,
            'PostgreSQL Grant-Script nutzt keine statischen $$ Dollar-Quotes'
        );
        $this->assertTrue(str_contains($pgSql, '$sa_grant_'), 'PostgreSQL Grant-Script nutzt dynamisch kollisionsfreien Tag bei $sa_grant$ im Passwort');

        $mssql = $grants->generateSqlsrv(
            database: 'serviceanker',
            appUser: "app]\r\nGO\r\n--evil",
            appPassword: "pw'\nGO",
            migratorUser: 'mig_user',
            migratorPassword: 'mig_pw'
        );
        $this->assertTrue(!str_contains($mssql, "\r\nGO\r\n--evil"), 'MSSQL Grant-Script entfernt Newlines/GO/Kommentare aus Identifiern');
    }

    private function testPdfExtractorSafeStreamHandling(): void
    {
        $extractor = new ProcurementDocumentExtractorService();
        $out = $extractor->extractFromPdfBytes("%PDF-1.4\nstream\nnot-compressed-data\nendstream");
        $this->assertSame('', $out, 'Ungültiger PDF-Stream wird sicher verworfen');
    }

    private function testCliGuardAllowsNativeAndShellCgiBlocksWebSapis(): void
    {
        $this->assertTrue(CliGuard::isCliExecution('cli', []), 'CliGuard erlaubt cli-SAPI');
        $this->assertTrue(CliGuard::isCliExecution('phpdbg', []), 'CliGuard erlaubt phpdbg-SAPI');

        $this->assertTrue(CliGuard::isCliExecution('cgi-fcgi', []), 'CliGuard erlaubt Shared-Hosting cgi-fcgi ohne HTTP-Kontext');
        $this->assertTrue(CliGuard::isCliExecution('cgi', []), 'CliGuard erlaubt Shared-Hosting cgi ohne HTTP-Kontext');

        foreach ([
            'REMOTE_ADDR' => '203.0.113.10',
            'REQUEST_METHOD' => 'GET',
            'HTTP_HOST' => 'example.org',
            'SERVER_PROTOCOL' => 'HTTP/1.1',
            'REQUEST_URI' => '/cli/migrate.php',
            'GATEWAY_INTERFACE' => 'CGI/1.1',
            'SERVER_SOFTWARE' => 'Apache/2.4',
        ] as $key => $val) {
            $this->assertTrue(
                !CliGuard::isCliExecution('cgi-fcgi', [$key => $val]),
                "CliGuard blockiert cgi-fcgi bei gesetztem Web-Indikator {$key}"
            );
            $this->assertTrue(
                !CliGuard::isCliExecution('cgi', [$key => $val]),
                "CliGuard blockiert cgi bei gesetztem Web-Indikator {$key}"
            );
        }

        foreach (['apache2handler', 'fpm-fcgi', 'litespeed', 'cli-server', 'embed'] as $webSapi) {
            $this->assertTrue(
                !CliGuard::isCliExecution($webSapi, []),
                "CliGuard blockiert Web-/Embed-SAPI {$webSapi} auch ohne \$_SERVER"
            );
        }
    }

    private function testStrictCspAndControllerHardeningStaticAssertions(): void
    {
        $root = dirname(__DIR__, 2);

        $apacheConf = (string) file_get_contents($root . '/docker/apache-security.conf');
        $htaccess = (string) file_get_contents($root . '/public/.htaccess');
        $webConfig = (string) file_get_contents($root . '/public/web.config');
        $responsePhp = (string) file_get_contents($root . '/app/Core/Response.php');
        $bareMetal = (string) file_get_contents($root . '/app/Services/BareMetalSetupService.php');

        foreach ([
            'docker/apache-security.conf' => $apacheConf,
            'public/.htaccess' => $htaccess,
            'public/web.config' => $webConfig,
            'app/Core/Response.php' => $responsePhp,
            'app/Services/BareMetalSetupService.php' => $bareMetal,
        ] as $name => $content) {
            $this->assertTrue(
                !preg_match("/script-src[^;\n]*unsafe-inline/", $content),
                "{$name}: Keine 'unsafe-inline' Direktive in script-src"
            );
        }

        $this->assertTrue(str_contains($htaccess, 'Content-Security-Policy'), 'public/.htaccess setzt Content-Security-Policy');
        $this->assertTrue(str_contains($htaccess, 'Cross-Origin-Opener-Policy'), 'public/.htaccess setzt Cross-Origin-Opener-Policy');
        $this->assertTrue(str_contains($htaccess, 'Cross-Origin-Resource-Policy'), 'public/.htaccess setzt Cross-Origin-Resource-Policy');

        $cannedCtrl = (string) file_get_contents($root . '/app/Controllers/Admin/CannedResponseAdminController.php');
        $macroCtrl = (string) file_get_contents($root . '/app/Controllers/Admin/MacroAdminController.php');
        $this->assertTrue(
            !str_contains($cannedCtrl, 'UserRole::ADMIN'),
            'CannedResponseAdminController enthält keinen fail-open UserRole::ADMIN-Fallback'
        );
        $this->assertTrue(
            !str_contains($macroCtrl, 'UserRole::ADMIN'),
            'MacroAdminController enthält keinen fail-open UserRole::ADMIN-Fallback'
        );
    }

    private function testFrontendDomXssHardeningStaticAssertions(): void
    {
        $root = dirname(__DIR__, 2);

        $formsJs = (string) file_get_contents($root . '/public/assets/js/modules/forms.js');
        $adminIntJs = (string) file_get_contents($root . '/public/assets/js/modules/admin_integrations.js');
        $cmdbAssetsJs = (string) file_get_contents($root . '/public/assets/js/modules/cmdb_assets.js');
        $procJs = (string) file_get_contents($root . '/public/assets/js/modules/procurement.js');
        $bpDesignerJs = (string) file_get_contents($root . '/public/assets/js/modules/procurement_blueprint_designer.js');

        $this->assertTrue(
            str_contains($formsJs, 'export function buildSafeInternalUrl('),
            'forms.js exportiert zentralen Same-Origin-URL-Sanitizer buildSafeInternalUrl()'
        );
        $this->assertTrue(
            !str_contains($formsJs, 'window.location.href = closeUrl'),
            'forms.js weist data-modal-close-url nicht ungeprüft an window.location.href zu'
        );
        $this->assertTrue(
            str_contains($adminIntJs, 'buildSafeInternalUrl(') && !str_contains($adminIntJs, 'window.location.href = baseUrl'),
            'admin_integrations.js validiert Weiterleitungs-URLs über buildSafeInternalUrl()'
        );
        $this->assertTrue(
            str_contains($cmdbAssetsJs, 'buildSafeInternalUrl(') && !str_contains($cmdbAssetsJs, 'window.location.href = baseUrl'),
            'cmdb_assets.js validiert Domain-Weiterleitungs-URLs über buildSafeInternalUrl()'
        );
        $this->assertTrue(
            !str_contains($procJs, "form.action = '/app-procurement/' + procId + '/gates/' + gateId + '/reassign'"),
            'procurement.js setzt form.action nicht mit rohen data-Attributen zusammen'
        );
        $this->assertTrue(
            str_contains($procJs, 'Number.isInteger(procId)') && str_contains($procJs, 'encodeURIComponent(String(procId))'),
            'procurement.js prüft procId/gateId strikt numerisch und URI-kodiert sie für form.action'
        );
        $this->assertTrue(
            !str_contains($bpDesignerJs, 'valCont.innerHTML = renderValueInputHtml('),
            'procurement_blueprint_designer.js rendert Bedingungs-Eingabefelder ohne innerHTML-Sink'
        );
        $this->assertTrue(
            str_contains($bpDesignerJs, 'buildValueInputElement(') && str_contains($bpDesignerJs, 'valCont.replaceChildren('),
            'procurement_blueprint_designer.js nutzt sichere DOM-API (buildValueInputElement + replaceChildren)'
        );
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException("Assertion failed: {$message}\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true));
        }
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }
}

(new SecurityAuditRemediationTest())->runAll();
