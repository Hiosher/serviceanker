<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\BareMetalPreFlightResultDto;
use App\DTOs\BareMetalSetupConfigDto;
use App\DTOs\GeneratedConfigFilesDto;
use App\Services\BareMetalSetupService;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class BareMetalSetupServiceTest
{
    private int $assertions = 0;
    private string $tempDir;

    public function __construct()
    {
        $this->tempDir = sys_get_temp_dir() . '/sa_baremetal_test_' . bin2hex(random_bytes(4));
        @mkdir($this->tempDir, 0775, true);
    }

    public function __destruct()
    {
        $this->cleanupDir($this->tempDir);
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-020: Nativer Bare-Metal- & On-Premises-Setup-Assistent...\n";

        $this->testPreFlightCheckReturnsValidDto();
        $this->testPreFlightDriverDependencies();
        $this->testGenerateConfigurationsStructure();
        $this->testWriteConfigFilesWritesToDisk();
        $this->testWriteEnvFileAtomicCreation();
        $this->testPreFlightDirectoryCreation();
        $this->testCreateAndWriteInstallationReport();

        echo "✅ [OK] BareMetalSetupServiceTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function testPreFlightCheckReturnsValidDto(): void
    {
        $service = new BareMetalSetupService($this->tempDir);
        $result = $service->runPreFlightCheck('mysql');

        $this->assertTrue($result instanceof BareMetalPreFlightResultDto, 'Instanz von BareMetalPreFlightResultDto');
        $this->assertTrue(is_string($result->phpVersion), 'phpVersion ist String');
        $this->assertTrue(is_bool($result->phpVersionOk), 'phpVersionOk ist bool');
        $this->assertTrue(is_array($result->extensions), 'extensions ist Array');
        $this->assertTrue(is_array($result->writableDirectories), 'writableDirectories ist Array');
        $this->assertTrue(isset($result->extensions['pdo']), 'PDO in Extensions enthalten');
        $this->assertTrue(isset($result->extensions['openssl']), 'OpenSSL in Extensions enthalten');
        $this->assertTrue(isset($result->extensions['fileinfo']), 'FileInfo in Extensions enthalten');
    }

    private function testPreFlightDriverDependencies(): void
    {
        $service = new BareMetalSetupService($this->tempDir);

        // 1. MySQL gewählt
        $myRes = $service->runPreFlightCheck('mysql');
        $this->assertTrue($myRes->extensions['pdo_mysql']['required'], 'pdo_mysql erforderlich bei mysql');
        $this->assertFalse($myRes->extensions['pdo_pgsql']['required'], 'pdo_pgsql optional bei mysql');
        $this->assertFalse($myRes->extensions['pdo_sqlsrv']['required'], 'pdo_sqlsrv optional bei mysql');

        // 2. PostgreSQL gewählt
        $pgRes = $service->runPreFlightCheck('pgsql');
        $this->assertFalse($pgRes->extensions['pdo_mysql']['required'], 'pdo_mysql optional bei pgsql');
        $this->assertTrue($pgRes->extensions['pdo_pgsql']['required'], 'pdo_pgsql erforderlich bei pgsql');
        $this->assertFalse($pgRes->extensions['pdo_sqlsrv']['required'], 'pdo_sqlsrv optional bei pgsql');

        // 3. SQL Server gewählt
        $msRes = $service->runPreFlightCheck('sqlsrv');
        $this->assertFalse($msRes->extensions['pdo_mysql']['required'], 'pdo_mysql optional bei sqlsrv');
        $this->assertFalse($msRes->extensions['pdo_pgsql']['required'], 'pdo_pgsql optional bei sqlsrv');
        $this->assertTrue($msRes->extensions['pdo_sqlsrv']['required'], 'pdo_sqlsrv erforderlich bei sqlsrv');
    }

    private function testGenerateConfigurationsStructure(): void
    {
        $service = new BareMetalSetupService($this->tempDir);
        $cfg = new BareMetalSetupConfigDto(
            appUrl:       'https://serviceanker.example.org',
            appPort:      8443,
            dbDriver:     'pgsql',
            dbHost:       'pg-host.internal',
            serverName:   'serviceanker.example.org',
            phpFpmSocket: '/run/php/php8.4-fpm.sock',
            serviceUser:  'www-data',
            basePath:     $this->tempDir,
        );

        $files = $service->generateConfigurations($cfg);
        $this->assertTrue($files instanceof GeneratedConfigFilesDto, 'Instanz von GeneratedConfigFilesDto');

        // Apache
        $this->assertStringContains('<VirtualHost *:8443>', $files->apacheVhost, 'Apache Port 8443');
        $this->assertStringContains('ServerName serviceanker.example.org', $files->apacheVhost, 'Apache ServerName');
        $this->assertStringContains($this->tempDir . '/public', $files->apacheVhost, 'Apache Public Path');
        $this->assertStringContains('AllowOverride All', $files->apacheVhost, 'Apache AllowOverride All');
        $this->assertStringContains('X-Content-Type-Options "nosniff"', $files->apacheVhost, 'Apache Security Header');
        $this->assertStringContains('Require all denied', $files->apacheVhost, 'Apache Storage Deny');

        // Nginx
        $this->assertStringContains('listen 8443;', $files->nginxVhost, 'Nginx Listen Port 8443');
        $this->assertStringContains('server_name serviceanker.example.org;', $files->nginxVhost, 'Nginx ServerName');
        $this->assertStringContains('root ' . $this->tempDir . '/public;', $files->nginxVhost, 'Nginx Root');
        $this->assertStringContains('unix:/run/php/php8.4-fpm.sock', $files->nginxVhost, 'Nginx FastCGI Socket');
        $this->assertStringContains('location ^~ /storage/ {', $files->nginxVhost, 'Nginx Storage Deny');

        // Systemd
        $this->assertStringContains('Description=ServiceAnker Background Worker', $files->systemdWorkerService, 'Systemd Description');
        $this->assertStringContains('User=www-data', $files->systemdWorkerService, 'Systemd User');
        $this->assertStringContains('ExecStart=/usr/bin/php ' . $this->tempDir . '/bin/worker.php', $files->systemdWorkerService, 'Systemd ExecStart');
        $this->assertStringContains('Restart=always', $files->systemdWorkerService, 'Systemd Restart');
        $this->assertStringContains('ProtectSystem=full', $files->systemdWorkerService, 'Systemd Hardening');

        // Cron & Logrotate
        $this->assertStringContains('www-data /usr/bin/php ' . $this->tempDir . '/bin/worker.php', $files->cronConfig, 'Cron Worker');
        $this->assertStringContains($this->tempDir . '/storage/logs/*.log', $files->logrotateConfig, 'Logrotate Path');
    }

    private function testWriteConfigFilesWritesToDisk(): void
    {
        $service = new BareMetalSetupService($this->tempDir);
        $cfg = new BareMetalSetupConfigDto(basePath: $this->tempDir);

        $files = $service->generateConfigurations($cfg);
        $targetDir = $this->tempDir . '/custom_install';

        $written = $service->writeConfigFiles($cfg, $files, $targetDir);

        $this->assertSame(5, count($written), '5 Dateien geschrieben');
        foreach ($written as $name => $path) {
            $this->assertTrue(file_exists($path), "Datei existiert: {$name}");
            $this->assertTrue(filesize($path) > 50, "Datei hat Inhalt: {$name}");
        }
    }

    private function testWriteEnvFileAtomicCreation(): void
    {
        $service = new BareMetalSetupService($this->tempDir);
        $cfg = new BareMetalSetupConfigDto(
            appUrl:     'https://itsm.local',
            appPort:    8080,
            dbDriver:   'pgsql',
            dbHost:     '10.0.0.5',
            dbPort:     5432,
            dbDatabase: 'serviceanker_prod',
            dbUsername: 'sa_user',
            dbPassword: 'secure_password_123',
            basePath:   $this->tempDir,
        );

        $key = $service->writeEnvFile($cfg);
        $this->assertTrue(is_string($key), 'APP_KEY generiert');
        $this->assertSame(64, strlen($key), 'APP_KEY 64 Hex-Zeichen (32 Bytes)');

        $envFile = $this->tempDir . '/.env';
        $this->assertTrue(file_exists($envFile), '.env existiert');

        $content = (string) file_get_contents($envFile);
        $this->assertStringContains('APP_KEY=' . $key, $content, '.env enthält generierten Key');
        $this->assertStringContains('DB_DRIVER=pgsql', $content, '.env enthält DB_DRIVER=pgsql');
        $this->assertStringContains('DB_HOST=10.0.0.5', $content, '.env enthält DB_HOST');
        $this->assertStringContains('DB_DATABASE=serviceanker_prod', $content, '.env enthält DB_DATABASE');
        $this->assertStringContains('DB_USERNAME=sa_user', $content, '.env enthält DB_USERNAME');
        $this->assertStringContains('DB_PASSWORD=secure_password_123', $content, '.env enthält DB_PASSWORD');

        // Erneuter Aufruf behält den existierenden Key bei
        $cfg2 = new BareMetalSetupConfigDto(
            appUrl:     'https://itsm.local',
            basePath:   $this->tempDir,
        );
        $key2 = $service->writeEnvFile($cfg2);
        $this->assertSame($key, $key2, 'Bestehender APP_KEY bleibt bei Re-Setup erhalten');
    }

    private function testPreFlightDirectoryCreation(): void
    {
        $service = new BareMetalSetupService($this->tempDir);
        $preflight = $service->runPreFlightCheck();

        $this->assertTrue(is_dir($this->tempDir . '/storage/logs'), 'storage/logs wurde automatisch erzeugt');
        $this->assertTrue(is_dir($this->tempDir . '/storage/install'), 'storage/install wurde automatisch erzeugt');
        $this->assertTrue(is_dir($this->tempDir . '/var/run'), 'var/run wurde automatisch erzeugt');
    }

    private function testCreateAndWriteInstallationReport(): void
    {
        $service = new BareMetalSetupService($this->tempDir);
        $cfg = new BareMetalSetupConfigDto(
            appUrl:     'https://itsm-serviceanker.org',
            appEnv:     'production',
            dbDriver:   'pgsql',
            dbHost:     'pg.cluster.local',
            dbPort:     5432,
            dbDatabase: 'serviceanker_db',
            dbUsername: 'sa_admin',
            basePath:   $this->tempDir,
        );

        $mockPreflight = new BareMetalPreFlightResultDto(
            phpVersion:                  '8.4.1',
            phpVersionOk:                true,
            extensions:                  ['pdo_pgsql' => ['loaded' => true, 'required' => true, 'purpose' => 'PostgreSQL', 'version' => '8.4.1']],
            allRequiredExtensionsLoaded: true,
            writableDirectories:         ['storage/logs' => true],
            allDirectoriesWritable:      true,
            isReady:                     true,
            warnings:                    [],
            errors:                      [],
        );

        $report = $service->createInstallationReport(
            config:         $cfg,
            deploymentType: 'bare-metal',
            preflight:      $mockPreflight,
            dbTest:         ['success' => true, 'server_version' => 'PostgreSQL 16.1'],
            generatedFiles: ['Apache' => $this->tempDir . '/storage/install/serviceanker-apache.conf'],
            appKey:         '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef',
        );

        $this->assertTrue($report instanceof \App\DTOs\InstallationReportDto, 'Instanz von InstallationReportDto');
        $this->assertSame('bare-metal', $report->deploymentType, 'Deployment Typ bare-metal');
        $this->assertSame('https://itsm-serviceanker.org', $report->appUrl, 'App URL');
        $this->assertSame('success', $report->status, 'Report Status');

        // Markdown-Ausgabe prüfen
        $md = $report->toMarkdown();
        $this->assertStringContains('# ServiceAnker – Installationsbericht', $md, 'Markdown Titel');
        $this->assertStringContains('BARE-METAL', $md, 'Markdown Deployment Type');
        $this->assertStringContains('PostgreSQL 16.1', $md, 'Markdown DB Version');
        $this->assertStringContains('012345...cdef', $md, 'Markdown APP_KEY maskiert');

        // Dateiausgabe prüfen
        $written = $service->writeInstallationReport($report);
        $this->assertTrue(file_exists($written['json_path']), 'JSON Report existiert');
        $this->assertTrue(file_exists($written['markdown_path']), 'Markdown Report existiert');
        $this->assertTrue(file_exists($written['archive_json_path']), 'Archiv JSON existiert');
        $this->assertTrue(file_exists($written['archive_markdown_path']), 'Archiv Markdown existiert');

        $jsonRaw = (string) file_get_contents($written['json_path']);
        $jsonDecoded = json_decode($jsonRaw, true);
        $this->assertTrue(is_array($jsonDecoded), 'JSON valide');
        $this->assertSame('https://itsm-serviceanker.org', $jsonDecoded['app_url'], 'JSON app_url stimmt');
    }

    private function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $files = scandir($dir) ?: [];
        foreach ($files as $f) {
            if ($f === '.' || $f === '..') continue;
            $path = $dir . '/' . $f;
            if (is_dir($path)) {
                $this->cleanupDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $exp = var_export($expected, true);
            $act = var_export($actual, true);
            throw new RuntimeException("Assertion failed: {$message}\nExpected: {$exp}\nActual: {$act}");
        }
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message} (expected true, got false)");
        }
    }

    private function assertFalse(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion failed: {$message} (expected false, got true)");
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

if (php_sapi_name() === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    (new BareMetalSetupServiceTest())->runAll();
}
