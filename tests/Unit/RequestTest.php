<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\Request;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class RequestTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testQueryMethod();
        $this->testPostMethod();
        $this->testServerPropertyAndMethod();
        $this->testInputAndHasMethods();
        $this->testIpAndUserAgent();
        $this->testIsSecure();
        $this->testScheme();
        $this->testHostAndUri();
        $this->testIisFastCgiFallbacks();

        echo "[OK] RequestTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testQueryMethod(): void
    {
        $_GET = ['title' => 'Server offline', 'category' => 'Hardware'];
        $request = new Request();

        $this->assertSame('Server offline', $request->query('title'), 'query(title) matches');
        $this->assertSame('Hardware', $request->query('category'), 'query(category) matches');
        $this->assertSame('fallback', $request->query('non_existent', 'fallback'), 'query default fallback');
        $this->assertNull($request->query('missing'), 'query missing returns null');

        $allQuery = $request->query();
        $this->assertSame($_GET, $allQuery, 'query() returns full $_GET array');

        $_GET = [];
    }

    private function testPostMethod(): void
    {
        $_POST = ['comment' => 'Working on it', 'status' => 'in_progress'];
        $request = new Request();

        $this->assertSame('Working on it', $request->post('comment'), 'post(comment) matches');
        $this->assertSame('default_val', $request->post('unknown', 'default_val'), 'post default fallback');
        $this->assertNull($request->post('missing'), 'post missing returns null');

        $allPost = $request->post();
        $this->assertSame($_POST, $allPost, 'post() returns full $_POST array');

        $_POST = [];
    }

    private function testServerPropertyAndMethod(): void
    {
        $_SERVER['REMOTE_ADDR'] = '192.168.1.100';
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 TestAgent';
        $request = new Request();

        // Property access
        $this->assertSame('192.168.1.100', $request->server['REMOTE_ADDR'] ?? null, 'server property access');
        // Method access
        $this->assertSame('192.168.1.100', $request->server('REMOTE_ADDR'), 'server method access');
        $this->assertSame('Mozilla/5.0 TestAgent', $request->server('HTTP_USER_AGENT'), 'server user agent');
        $this->assertSame('fallback', $request->server('UNKNOWN_VAR', 'fallback'), 'server fallback');
    }

    private function testInputAndHasMethods(): void
    {
        $_GET = ['from_get' => 'value1'];
        $_POST = ['from_post' => 'value2'];
        $request = new Request();

        $this->assertTrue($request->has('from_get'), 'has from_get');
        $this->assertTrue($request->has('from_post'), 'has from_post');
        $this->assertFalse($request->has('from_neither'), 'has from_neither is false');

        $this->assertSame('value1', $request->input('from_get'), 'input from_get');
        $this->assertSame('value2', $request->input('from_post'), 'input from_post');
        $this->assertSame('fallback', $request->input('missing', 'fallback'), 'input missing fallback');

        $_GET = [];
        $_POST = [];
    }

    private function testIpAndUserAgent(): void
    {
        $_SERVER['REMOTE_ADDR'] = '10.0.0.42';
        $_SERVER['HTTP_USER_AGENT'] = 'ServiceAnkerClient/1.0';
        $request = new Request();

        $this->assertSame('10.0.0.42', $request->ip(), 'ip() returns REMOTE_ADDR');
        $this->assertSame('ServiceAnkerClient/1.0', $request->userAgent(), 'userAgent() returns HTTP_USER_AGENT');
    }

    private function testIsSecure(): void
    {
        $oldTrusted = getenv('TRUSTED_PROXIES');
        putenv('TRUSTED_PROXIES');
        unset($_ENV['TRUSTED_PROXIES']);

        try {
            $_SERVER = [];
            $request = new Request();
            $this->assertFalse($request->isSecure(), 'isSecure() false by default');

            $_SERVER['HTTPS'] = 'on';
            $this->assertTrue($request->isSecure(), 'isSecure() true when HTTPS=on');

            $_SERVER['HTTPS'] = 'off';
            $this->assertFalse($request->isSecure(), 'isSecure() false when HTTPS=off');

            unset($_SERVER['HTTPS']);
            $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
            $this->assertFalse($request->isSecure(), 'isSecure() rejects untrusted X-Forwarded-Proto=https without TRUSTED_PROXIES');

            $_SERVER['REMOTE_ADDR'] = '10.0.0.5';
            putenv('TRUSTED_PROXIES=10.0.0.0/8');
            $_ENV['TRUSTED_PROXIES'] = '10.0.0.0/8';
            $this->assertTrue($request->isSecure(), 'isSecure() true when X-Forwarded-Proto=https from trusted proxy');

            $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
            $this->assertFalse($request->isSecure(), 'isSecure() false when X-Forwarded-Proto=http');

            unset($_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['REMOTE_ADDR']);
            putenv('TRUSTED_PROXIES');
            unset($_ENV['TRUSTED_PROXIES']);
            $_SERVER['SERVER_PORT'] = '443';
            $this->assertTrue($request->isSecure(), 'isSecure() true when SERVER_PORT=443');

            $_SERVER = [];
        } finally {
            $_SERVER = [];
            if ($oldTrusted !== false) {
                putenv("TRUSTED_PROXIES={$oldTrusted}");
                $_ENV['TRUSTED_PROXIES'] = $oldTrusted;
            } else {
                putenv('TRUSTED_PROXIES');
                unset($_ENV['TRUSTED_PROXIES']);
            }
        }
    }

    private function testScheme(): void
    {
        $_SERVER['HTTPS'] = 'on';
        $reqSecure = new Request();
        $this->assertSame('https', $reqSecure->scheme(), 'scheme() returns https when HTTPS is on');

        $_SERVER['HTTPS'] = 'off';
        $reqInsecure = new Request();
        $this->assertSame('http', $reqInsecure->scheme(), 'scheme() returns http when HTTPS is off');

        $_SERVER = [];
    }

    private function testHostAndUri(): void
    {
        $_SERVER['HTTP_HOST'] = 'helpdesk.example.com';
        $_SERVER['REQUEST_URI'] = '/admin/settings?tab=ssl';
        $request = new Request();

        $this->assertSame('helpdesk.example.com', $request->host(), 'host() returns HTTP_HOST');
        $this->assertSame('/admin/settings?tab=ssl', $request->uri(), 'uri() returns REQUEST_URI');

        $_SERVER = [];
    }

    private function testIisFastCgiFallbacks(): void
    {
        $_SERVER = [];
        $_SERVER['HTTP_X_ORIGINAL_URL'] = '/api/scim/v2/Users?count=10';
        $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'Bearer scim_token_12345';
        $request = new Request();

        $this->assertSame('/api/scim/v2/Users', $request->path(), 'path() resolves IIS HTTP_X_ORIGINAL_URL');
        $this->assertSame('/api/scim/v2/Users?count=10', $request->uri(), 'uri() resolves IIS HTTP_X_ORIGINAL_URL');
        $this->assertSame('Bearer scim_token_12345', $request->header('Authorization'), 'header(Authorization) resolves REDIRECT_HTTP_AUTHORIZATION');

        $_SERVER = [];
        $_SERVER['UNENCODED_URL'] = '/tickets/42/';
        $request2 = new Request();
        $this->assertSame('/tickets/42', $request2->path(), 'path() resolves IIS UNENCODED_URL');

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

    private function assertNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: null)");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new RequestTest())->runAll();
}
