<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Services\SystemHealthService;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class SystemHealthServiceTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testEvaluatePhpLifecycle();
        $this->testEvaluateDatabaseLifecycle();
        $this->testExtensionsInfoStructure();
        $this->testStorageInfoStructure();
        $this->testWorkersInfoStructure();
        $this->testGetSystemHealthAggregatesCorrectly();
        $this->testBuildActionItemsGeneratesRemediationSteps();

        echo "[OK] SystemHealthServiceTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testEvaluatePhpLifecycle(): void
    {
        $service = new SystemHealthService(null, dirname(__DIR__, 2));

        // Test PHP 8.2 (EOL / Danger)
        $res82 = $service->evaluatePhpLifecycle('8.2.20');
        $this->assertSame('8.2', $res82['branch']);
        $this->assertSame('danger', $res82['status']);
        $this->assertStringContains('End of Life', $res82['status_label']);
        $this->assertNotNull($res82['recommendation']);

        // Test PHP 8.3 (Warning)
        $res83 = $service->evaluatePhpLifecycle('8.3.10');
        $this->assertSame('8.3', $res83['branch']);
        $this->assertSame('warning', $res83['status']);
        $this->assertNotNull($res83['recommendation']);

        // Test PHP 8.4 (Active / Ok)
        $res84 = $service->evaluatePhpLifecycle('8.4.1');
        $this->assertSame('8.4', $res84['branch']);
        $this->assertSame('ok', $res84['status']);
        $this->assertNull($res84['recommendation']);

        // Test PHP 8.5 (Active / Ok)
        $res85 = $service->evaluatePhpLifecycle('8.5.0');
        $this->assertSame('8.5', $res85['branch']);
        $this->assertSame('ok', $res85['status']);

        // Test PHP 7.4 (Veraltet / Danger)
        $res74 = $service->evaluatePhpLifecycle('7.4.33');
        $this->assertSame('danger', $res74['status']);
    }

    private function testEvaluateDatabaseLifecycle(): void
    {
        $service = new SystemHealthService(null, dirname(__DIR__, 2));

        // MySQL 5.7 (EOL)
        $my57 = $service->evaluateDatabaseLifecycle('5.7.44');
        $this->assertFalse($my57['is_mariadb']);
        $this->assertSame('danger', $my57['status']);
        $this->assertNotNull($my57['recommendation']);

        // MySQL 8.0 (Warning)
        $my80 = $service->evaluateDatabaseLifecycle('8.0.35');
        $this->assertFalse($my80['is_mariadb']);
        $this->assertSame('warning', $my80['status']);
        $this->assertNotNull($my80['recommendation']);

        // MySQL 8.4 (OK / LTS)
        $my84 = $service->evaluateDatabaseLifecycle('8.4.0');
        $this->assertFalse($my84['is_mariadb']);
        $this->assertSame('ok', $my84['status']);
        $this->assertNull($my84['recommendation']);

        // MariaDB 10.5 (EOL)
        $maria105 = $service->evaluateDatabaseLifecycle('10.5.21-MariaDB-1:10.5.21+maria~ubu2004');
        $this->assertTrue($maria105['is_mariadb']);
        $this->assertSame('danger', $maria105['status']);

        // MariaDB 10.11 (LTS)
        $maria1011 = $service->evaluateDatabaseLifecycle('10.11.6-MariaDB-1');
        $this->assertTrue($maria1011['is_mariadb']);
        $this->assertSame('ok', $maria1011['status']);
    }

    private function testExtensionsInfoStructure(): void
    {
        $service = new SystemHealthService(null, dirname(__DIR__, 2));
        $ext = $service->getExtensionsInfo();

        $this->assertTrue(is_array($ext));
        $this->assertTrue(isset($ext['all_required_loaded']));
        $this->assertTrue(is_array($ext['items']));
        $this->assertTrue(count($ext['items']) >= 7);

        $names = array_column($ext['items'], 'name');
        $this->assertTrue(in_array('pdo_mysql', $names, true));
        $this->assertTrue(in_array('imap', $names, true));
        $this->assertTrue(in_array('intl', $names, true));
    }

    private function testStorageInfoStructure(): void
    {
        $service = new SystemHealthService(null, dirname(__DIR__, 2));
        $storage = $service->getStorageInfo();

        $this->assertTrue(isset($storage['status']));
        $this->assertTrue(in_array($storage['status'], ['ok', 'warning', 'danger'], true));
        $this->assertTrue(isset($storage['paths']) && is_array($storage['paths']));
        $this->assertTrue(count($storage['paths']) >= 4);
    }

    private function testWorkersInfoStructure(): void
    {
        $service = new SystemHealthService(null, dirname(__DIR__, 2));
        $workers = $service->getWorkersInfo();

        $this->assertTrue(isset($workers['items']) && is_array($workers['items']));
        $this->assertSame(4, count($workers['items']));
    }

    private function testGetSystemHealthAggregatesCorrectly(): void
    {
        $service = new SystemHealthService(null, dirname(__DIR__, 2));
        $health = $service->getSystemHealth();

        $this->assertTrue(isset($health['overall_status']));
        $this->assertTrue(in_array($health['overall_status'], ['ok', 'warning', 'danger'], true));
        $this->assertTrue(isset($health['php']));
        $this->assertTrue(isset($health['database']));
        $this->assertTrue(isset($health['storage']));
        $this->assertTrue(isset($health['extensions']));
        $this->assertTrue(isset($health['workers']));
        $this->assertTrue(isset($health['checked_at']));
        $this->assertTrue(isset($health['action_items']) && is_array($health['action_items']));
    }

    private function testBuildActionItemsGeneratesRemediationSteps(): void
    {
        $service = new SystemHealthService(null, dirname(__DIR__, 2));

        // 1. Alles OK -> keine Handlungsschritte
        $emptyActions = $service->buildActionItems(
            ['status' => 'ok', 'branch' => '8.4', 'recommendation' => null],
            ['all_required_loaded' => true, 'items' => []],
            ['connected' => true, 'status' => 'ok', 'pending_migrations' => 0, 'recommendation' => null],
            ['status' => 'ok', 'disk_status' => 'ok', 'unwritable_paths' => [], 'paths' => []]
        );
        $this->assertSame(0, count($emptyActions), 'Ohne Probleme werden keine Handlungsschritte generiert');

        // 2. Schreibgeschütztes storage/ + fehlende Extension + ausstehende Migrationen
        $actions = $service->buildActionItems(
            ['status' => 'warning', 'branch' => '8.3', 'recommendation' => 'Upgrade auf PHP 8.4 empfohlen.'],
            ['all_required_loaded' => false, 'items' => [['name' => 'intl', 'required' => true, 'loaded' => false]]],
            ['connected' => true, 'status' => 'warning', 'pending_migrations' => 2, 'recommendation' => 'Migrationen offen'],
            ['status' => 'danger', 'disk_status' => 'ok', 'unwritable_paths' => ['storage', 'storage/logs'], 'paths' => []]
        );

        $this->assertSame(4, count($actions), 'Alle 4 Problemkategorien erzeugen Handlungsschritte');
        $this->assertSame('danger', $actions[0]['severity']);
        $this->assertStringContains('storage/', $actions[0]['summary']);
        $this->assertTrue(count($actions[0]['steps']) === 3, 'Storage-Handlungsschritte enthalten Docker, Linux und Windows');
        $this->assertStringContains('chown -R 33:33 storage', (string) $actions[0]['steps'][0]['command']);
        $this->assertStringContains('icacls storage', (string) $actions[0]['steps'][2]['command']);

        // 3. View enthält den Bereich für empfohlene Handlungsschritte
        $viewHtml = (string) file_get_contents(dirname(__DIR__, 2) . '/views/admin/settings/index.php');
        $this->assertStringContains('id="system-health-remediation-card"', $viewHtml);
        $this->assertStringContains('admin_settings.system.remediation_heading', $viewHtml);
        $this->assertStringContains(
            'Empfohlene Handlungsschritte',
            \App\Core\Translator::trans('admin_settings.system.remediation_heading', [], 'de')
        );
        $this->assertStringContains('data-copy-text=', $viewHtml);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                ($message !== '' ? $message . ' - ' : '') .
                'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
            );
        }
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException('Assertion failed: ' . ($message !== '' ? $message : 'Condition is false'));
        }
    }

    private function assertFalse(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException('Assertion failed: ' . ($message !== '' ? $message : 'Condition is true'));
        }
    }

    private function assertNotNull(mixed $val, string $message = ''): void
    {
        $this->assertions++;
        if ($val === null) {
            throw new RuntimeException('Assertion failed: ' . ($message !== '' ? $message : 'Value is null'));
        }
    }

    private function assertNull(mixed $val, string $message = ''): void
    {
        $this->assertions++;
        if ($val !== null) {
            throw new RuntimeException('Assertion failed: ' . ($message !== '' ? $message : 'Value is not null'));
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion failed: string does not contain '{$needle}'");
        }
    }
}

if (php_sapi_name() === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    (new SystemHealthServiceTest())->runAll();
}
