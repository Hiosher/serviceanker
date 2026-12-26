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
        $this->testStorageOnDemandAndUnwritableSubdirectories();
        $this->testReadOnlyHardeningProductionDevAndDemoModes();
        $this->testWorkersInfoStructure();
        $this->testGetSystemHealthAggregatesCorrectly();
        $this->testBuildActionItemsGeneratesRemediationSteps();
        $this->testFilesystemHardeningUiAndInfrastructureSync();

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
        $service = new SystemHealthService(null, dirname(__DIR__, 2), 'local', false);
        $storage = $service->getStorageInfo();

        $this->assertTrue(isset($storage['status']));
        $this->assertTrue(in_array($storage['status'], ['ok', 'warning', 'danger'], true));
        $this->assertTrue(isset($storage['paths']) && is_array($storage['paths']));
        $this->assertSame(13, count($storage['paths']), 'Alle 13 produktiven storage/-Pfade werden geprüft');

        $storageNames = array_column($storage['paths'], 'name');
        foreach ([
            'storage',
            'storage/appearance',
            'storage/attachments',
            'storage/cache/rate_limits',
            'storage/contract_attachments',
            'storage/exports',
            'storage/imports',
            'storage/install',
            'storage/locks',
            'storage/logs',
            'storage/procurement_attachments',
            'storage/ssl',
            'storage/uploads',
        ] as $expectedStorageDir) {
            $this->assertTrue(
                in_array($expectedStorageDir, $storageNames, true),
                "Storage-Pfad '{$expectedStorageDir}' fehlt in getStorageInfo()"
            );
        }

        $this->assertTrue(isset($storage['protected_paths']) && is_array($storage['protected_paths']));
        $protectedNames = array_column($storage['protected_paths'], 'name');
        foreach (['.', 'public', 'public/index.php', 'app', 'views', 'cli', 'bin', 'database', 'lang', '.env'] as $expectedProtected) {
            $this->assertTrue(
                in_array($expectedProtected, $protectedNames, true),
                "Geschützter Pfad '{$expectedProtected}' fehlt in getStorageInfo()"
            );
        }
    }

    private function testStorageOnDemandAndUnwritableSubdirectories(): void
    {
        $tmpDir = sys_get_temp_dir() . '/sa_health_storage_' . bin2hex(random_bytes(5));
        mkdir($tmpDir, 0755, true);

        try {
            // Nur die 6 verpflichtend vorhandenen Kern-Verzeichnisse anlegen; On-Demand-Ordner bleiben abwesend
            foreach ([
                'storage',
                'storage/attachments',
                'storage/exports',
                'storage/locks',
                'storage/logs',
                'storage/ssl',
            ] as $dir) {
                mkdir($tmpDir . '/' . $dir, 0755, true);
            }

            $service = new SystemHealthService(null, $tmpDir, 'local', false);
            $storage = $service->getStorageInfo();

            $this->assertSame([], $storage['unwritable_paths'], 'Fehlende On-Demand-Unterverzeichnisse erzeugen bei beschreibbarem storage/ keinen Fehler');
            $this->assertFalse(is_dir($tmpDir . '/storage/cache/rate_limits'), 'GET-Diagnose legt fehlende On-Demand-Ordner nicht ungefragt an');
            $this->assertFalse(is_dir($tmpDir . '/storage/procurement_attachments'), 'GET-Diagnose bleibt seiteneffektfrei');

            $byName = [];
            foreach ($storage['paths'] as $entry) {
                $byName[$entry['name']] = $entry;
            }
            $this->assertSame('writable', $byName['storage/logs']['state']);
            $this->assertSame('on_demand', $byName['storage/cache/rate_limits']['state']);
            $this->assertTrue($byName['storage/cache/rate_limits']['writable']);
            $this->assertFalse($byName['storage/cache/rate_limits']['exists']);
            $this->assertSame('on_demand', $byName['storage/procurement_attachments']['state']);
            $this->assertSame('on_demand', $byName['storage/uploads']['state']);

            // Schreibgeschütztes Zwischenverzeichnis (storage/cache) und schreibgeschützter existierender Ordner (storage/uploads)
            // POSIX-Berechtigungstests nur ausführen, wenn nicht als root (UID 0 ignoriert DAC-Schreibschutz)
            if (PHP_OS_FAMILY !== 'Windows' && (!function_exists('posix_geteuid') || posix_geteuid() !== 0)) {
                mkdir($tmpDir . '/storage/cache', 0555, true);
                mkdir($tmpDir . '/storage/uploads', 0555, true);
                clearstatcache(true);

                $lockedStorage = $service->getStorageInfo();
                $this->assertSame('danger', $lockedStorage['status'], 'Schreibgeschützte Storage-Pfade ergeben Status danger');
                $this->assertTrue(
                    in_array('storage/cache/rate_limits', $lockedStorage['unwritable_paths'], true),
                    'Schreibgeschützter Elternordner storage/cache markiert storage/cache/rate_limits als unwritable'
                );
                $this->assertTrue(
                    in_array('storage/uploads', $lockedStorage['unwritable_paths'], true),
                    'Schreibgeschützter bestehender Ordner storage/uploads wird als unwritable erkannt'
                );
            }
        } finally {
            $this->removeDirectoryRecursive($tmpDir);
        }
    }

    private function testReadOnlyHardeningProductionDevAndDemoModes(): void
    {
        $tmpDir = sys_get_temp_dir() . '/sa_health_hardening_' . bin2hex(random_bytes(5));
        mkdir($tmpDir, 0755, true);

        try {
            foreach ([
                'app',
                'bin',
                'cli',
                'database',
                'lang',
                'public',
                'views',
                'storage',
                'storage/attachments',
                'storage/exports',
                'storage/locks',
                'storage/logs',
                'storage/ssl',
            ] as $dir) {
                mkdir($tmpDir . '/' . $dir, 0755, true);
            }
            file_put_contents($tmpDir . '/public/index.php', "<?php\n");
            file_put_contents($tmpDir . '/public/.htaccess', "Options -Indexes\n");
            file_put_contents($tmpDir . '/public/web.config', "<configuration />\n");

            $isNonRootPosix = PHP_OS_FAMILY !== 'Windows' && (!function_exists('posix_geteuid') || posix_geteuid() !== 0);

            if ($isNonRootPosix) {
                // Fall A: Gehärtete Produktion ohne .env (alles read-only außer storage/)
                chmod($tmpDir . '/public/index.php', 0444);
                chmod($tmpDir . '/public/.htaccess', 0444);
                chmod($tmpDir . '/public/web.config', 0444);
                foreach (['app', 'bin', 'cli', 'database', 'lang', 'public', 'views'] as $roDir) {
                    chmod($tmpDir . '/' . $roDir, 0555);
                }
                chmod($tmpDir, 0555);
                clearstatcache(true);

                $prodSvc = new SystemHealthService(null, $tmpDir, 'production', false);
                $prodInfo = $prodSvc->getStorageInfo();

                $this->assertSame('ok', $prodInfo['hardening_status'], 'Vollständig schreibgeschützte Code-Pfade liefern hardening_status=ok');
                $this->assertSame('ok', $prodInfo['status']);
                $this->assertSame([], $prodInfo['writable_protected_paths']);

                $protectedMap = [];
                foreach ($prodInfo['protected_paths'] as $entry) {
                    $protectedMap[$entry['name']] = $entry;
                }
                $this->assertSame('readonly', $protectedMap['.']['state']);
                $this->assertSame('readonly', $protectedMap['app']['state']);
                $this->assertSame('readonly', $protectedMap['public']['state']);
                $this->assertSame('readonly', $protectedMap['public/index.php']['state']);
                $this->assertSame('readonly', $protectedMap['public/.htaccess']['state']);
                $this->assertSame('readonly', $protectedMap['public/web.config']['state']);
                $this->assertSame('readonly', $protectedMap['lang']['state']);
                $this->assertSame('absent_protected', $protectedMap['.env']['state'], 'Fehlende .env im Container gilt als absent_protected');

                // Fall B: .env vorhanden und komplett gesperrt (chmod 0000 -> restricted_protected)
                chmod($tmpDir, 0755);
                file_put_contents($tmpDir . '/.env', "APP_ENV=production\n");
                chmod($tmpDir . '/.env', 0000);
                chmod($tmpDir, 0555);
                clearstatcache(true);

                $restrictedInfo = $prodSvc->getStorageInfo();
                $restrictedEnv = null;
                foreach ($restrictedInfo['protected_paths'] as $entry) {
                    if ($entry['name'] === '.env') {
                        $restrictedEnv = $entry;
                    }
                }
                $this->assertNotNull($restrictedEnv);
                $this->assertSame('restricted_protected', $restrictedEnv['state'], 'Unlesbare und schreibgeschützte .env gilt als restricted_protected');
                $this->assertSame('ok', $restrictedInfo['hardening_status']);

                // Fall C: Beschreibbare Code-/Konfigurationspfade in Produktion -> warning + Action-Item
                chmod($tmpDir, 0755);
                chmod($tmpDir . '/public', 0755);
                chmod($tmpDir . '/.env', 0600);
                clearstatcache(true);

                $riskInfo = $prodSvc->getStorageInfo();
                $this->assertSame('warning', $riskInfo['hardening_status'], 'Beschreibbare Code-Pfade in Produktion ergeben warning');
                $this->assertSame('warning', $riskInfo['status']);
                $this->assertTrue(in_array('public', $riskInfo['writable_protected_paths'], true));
                $this->assertTrue(in_array('.env', $riskInfo['writable_protected_paths'], true));

                $riskActions = $prodSvc->buildActionItems(
                    ['status' => 'ok'],
                    ['items' => []],
                    ['connected' => true, 'status' => 'ok', 'pending_migrations' => 0],
                    $riskInfo
                );
                $this->assertSame(1, count($riskActions), 'Beschreibbare Code-Pfade in Produktion erzeugen einen Härtungs-Handlungsschritt');
                $this->assertSame('warning', $riskActions[0]['severity']);
                $this->assertStringContains('docker-compose.prod.yml', (string) $riskActions[0]['steps'][0]['command']);
                $this->assertStringContains('chown -R root:www-data', (string) $riskActions[0]['steps'][1]['command']);
                $this->assertStringContains('icacls', (string) $riskActions[0]['steps'][2]['command']);
            }

            // Fall D: Entwicklungsmodus (local) -> beschreibbare Code-Pfade bleiben neutral (kein warning, kein Action-Item)
            chmod($tmpDir, 0755);
            chmod($tmpDir . '/public', 0755);
            clearstatcache(true);

            $devSvc = new SystemHealthService(null, $tmpDir, 'local', false);
            $devInfo = $devSvc->getStorageInfo();
            $this->assertTrue($devInfo['is_dev_environment']);
            $this->assertSame('ok', $devInfo['hardening_status'], 'Im Entwicklungsmodus erzeugen beschreibbare Code-Pfade keine Warnung');
            $devPublic = null;
            foreach ($devInfo['protected_paths'] as $entry) {
                if ($entry['name'] === 'public') {
                    $devPublic = $entry;
                }
            }
            $this->assertNotNull($devPublic);
            $this->assertSame('writable_dev', $devPublic['state']);

            $devActions = $devSvc->buildActionItems(
                ['status' => 'ok'],
                ['items' => []],
                ['connected' => true, 'status' => 'ok', 'pending_migrations' => 0],
                $devInfo
            );
            $this->assertSame(0, count($devActions), 'Im Entwicklungsmodus wird kein Hardening-Action-Item erzeugt');

            // Fall E: Öffentlicher Demo-Modus -> Host-Code-Berechtigungen bleiben serverseitig verborgen
            $demoSvc = new SystemHealthService(null, $tmpDir, 'production', true);
            $demoInfo = $demoSvc->getStorageInfo();
            $this->assertTrue($demoInfo['hardening_hidden_in_demo']);
            $this->assertSame('ok', $demoInfo['hardening_status']);
            $this->assertSame([], $demoInfo['protected_paths']);
            $this->assertSame([], $demoInfo['writable_protected_paths']);
        } finally {
            $this->removeDirectoryRecursive($tmpDir);
        }
    }

    private function testFilesystemHardeningUiAndInfrastructureSync(): void
    {
        $rootDir = dirname(__DIR__, 2);

        $viewHtml = (string) file_get_contents($rootDir . '/views/admin/settings/system.php');
        $this->assertStringContains('id="system-health-filesystem-card"', $viewHtml);
        $this->assertStringContains('id="system-health-storage-writable-panel"', $viewHtml);
        $this->assertStringContains('id="system-health-filesystem-hardening-panel"', $viewHtml);
        $this->assertStringContains('admin_settings.system.storage_hardening_section', $viewHtml);
        $this->assertStringContains('admin_settings.system.storage_on_demand', $viewHtml);

        $this->assertSame(
            'Code- & Konfigurationsschutz',
            \App\Core\Translator::trans('admin_settings.system.storage_hardening_section', [], 'de')
        );
        $this->assertSame(
            'Code & configuration protection',
            \App\Core\Translator::trans('admin_settings.system.storage_hardening_section', [], 'en')
        );

        $dockerfile = (string) file_get_contents($rootDir . '/Dockerfile');
        $this->assertStringContains('/var/www/html/storage/imports', $dockerfile);
        $this->assertStringContains('storage/cache/rate_limits', $dockerfile);
        $this->assertStringContains('storage/procurement_attachments', $dockerfile);
        $this->assertStringContains('storage/contract_attachments', $dockerfile);
    }

    private function removeDirectoryRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        @chmod($dir, 0755);
        $items = @scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectoryRecursive($path);
            } else {
                @chmod($path, 0644);
                @unlink($path);
            }
        }
        @rmdir($dir);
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
        $viewHtml = (string) file_get_contents(dirname(__DIR__, 2) . '/views/admin/settings/system.php');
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
