<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\BareMetalSetupConfigDto;
use App\Services\BareMetalSetupService;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Tests für mehrsprachige Deployment- & Setup-Skripte (F-091):
 * - deploy.sh, deploy.ps1, deploy.bat, cli/setup_baremetal.php & BareMetalSetupService
 * - CLI-Parameter (--lang / --locale), frühe Sprachauswahl, System-Locale-Erkennung
 * - Vollständige DE/EN-Parität, informelle Du-Ansprache (DE), UTF-8-BOM für PowerShell 5.1
 * - Live-Ausführung von cli/setup_baremetal.php --check in beiden Sprachen
 */
final class BilingualDeploymentScriptsTest
{
    private int $assertions = 0;
    private string $rootDir;
    private string $tempDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
        $this->tempDir = sys_get_temp_dir() . '/sa_bilingual_deploy_test_' . bin2hex(random_bytes(4));
        @mkdir($this->tempDir, 0775, true);
    }

    public function __destruct()
    {
        $this->cleanupDir($this->tempDir);
    }

    public function runAll(): void
    {
        $this->testDeployShBilingualSupportAndInvariants();
        $this->testDeployPs1BilingualSupportEncodingAndInvariants();
        $this->testDeployBatBilingualAsciiSupport();
        $this->testSetupBareMetalCliBilingualExecution();
        $this->testBareMetalSetupServiceEnglishArtifactsAndMessages();

        echo "[OK] BilingualDeploymentScriptsTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testDeployShBilingualSupportAndInvariants(): void
    {
        $content = (string) file_get_contents($this->rootDir . '/deploy.sh');

        $this->assertFalse(str_starts_with($content, "\xEF\xBB\xBF"), 'deploy.sh darf keinen UTF-8-BOM haben (Shebang-Schutz).');
        $this->assertFalse(str_contains($content, "\r\n"), 'deploy.sh muss LF-Zeilenenden nutzen.');

        // Sprachauflösung, CLI-Flags & Hilfsfunktionen
        $this->assertStringContains('detect_default_locale()', $content, 'deploy.sh erkennt Default-Locale aus .env / System-Locale.');
        $this->assertStringContains('--lang=*|--locale=*', $content, 'deploy.sh unterstützt --lang= und --locale=.');
        $this->assertStringContains('--lang|--locale', $content, 'deploy.sh unterstützt --lang <val> und --locale <val>.');
        $this->assertStringContains('Sprache / Language:', $content, 'deploy.sh bietet zweisprachige Sprachauswahl am Start.');
        $this->assertStringContains('t_echo()', $content, 'deploy.sh definiert t_echo().');
        $this->assertStringContains('t_err()', $content, 'deploy.sh definiert t_err().');
        $this->assertStringContains('t_prompt()', $content, 'deploy.sh definiert t_prompt().');
        $this->assertStringContains('cli/setup_baremetal.php "--locale=${APP_LOCALE}"', $content, 'deploy.sh reicht gewählte Sprache an setup_baremetal.php weiter.');

        // Zweisprachige Schlüsseltexte über alle Phasen
        $this->assertStringContains('Ubuntu Snap Docker detected', $content, 'deploy.sh enthält englische Snap-Docker-Warnung.');
        $this->assertStringContains('Select deployment mode:', $content, 'deploy.sh enthält englische Einsatzmodus-Auswahl.');
        $this->assertStringContains('Select seeding scope for initial setup:', $content, 'deploy.sh enthält englische Seeding-Auswahl.');
        $this->assertStringContains('Checking host ports...', $content, 'deploy.sh enthält englische Port-Prüfung.');
        $this->assertStringContains('Database Configuration for ServiceAnker', $content, 'deploy.sh enthält englische DB-Konfiguration.');
        $this->assertStringContains('Accept Microsoft ODBC EULA', $content, 'deploy.sh enthält englische MS-SQL-EULA-Abfrage.');
        $this->assertStringContains('Provisioning least-privilege database users', $content, 'deploy.sh enthält englische Least-Privilege-Meldung.');
        $this->assertStringContains('ServiceAnker started successfully!', $content, 'deploy.sh enthält englische Erfolgszusammenfassung.');
        $this->assertStringContains('Installation report saved to:', $content, 'deploy.sh enthält englische Installationsbericht-Meldung.');

        // Keine formelle Sie-Ansprache mehr in deutschen Prompts
        $this->assertFalse(str_contains($content, 'Ihre Auswahl'), 'deploy.sh nutzt informelles Du statt "Ihre Auswahl".');
        $this->assertFalse(str_contains($content, 'Wählen Sie'), 'deploy.sh nutzt informelles Du statt "Wählen Sie".');
        $this->assertFalse(str_contains($content, 'Möchten Sie'), 'deploy.sh nutzt informelles Du statt "Möchten Sie".');

        // Bash-Syntaxprüfung (falls bash verfügbar)
        if ($this->isExecAvailable()) {
            $out = [];
            $code = 0;
            @exec('command -v bash >/dev/null 2>&1 && bash -n ' . escapeshellarg($this->rootDir . '/deploy.sh') . ' 2>&1', $out, $code);
            if ($code === 0 || !empty($out)) {
                $this->assertSame(0, $code, 'deploy.sh muss valide Bash-Syntax haben: ' . implode("\n", $out));
            }
        }
    }

    private function testDeployPs1BilingualSupportEncodingAndInvariants(): void
    {
        $content = (string) file_get_contents($this->rootDir . '/deploy.ps1');

        $this->assertTrue(str_starts_with($content, "\xEF\xBB\xBF"), 'deploy.ps1 startet mit UTF-8-BOM für Windows PowerShell 5.1.');
        $this->assertFalse(str_contains($content, "\r\n"), 'deploy.ps1 nutzt LF-Zeilenenden.');
        $this->assertFalse((bool) preg_match('/[\x{2013}\x{2014}\x{2018}\x{2019}\x{201C}\x{201D}\x{201E}]/u', $content), 'deploy.ps1 enthält keine PowerShell-5.1-kritischen typografischen Zeichen.');

        // Sprachauflösung & CLI-Parameter
        $this->assertStringContains('function T([string]$De, [string]$En)', $content, 'deploy.ps1 definiert T()-Übersetzungshelfer.');
        $this->assertStringContains('function Get-DefaultLocale', $content, 'deploy.ps1 erkennt Default-Locale aus .env / Windows CurrentUICulture.');
        $this->assertStringContains('CurrentUICulture', $content, 'deploy.ps1 wertet Windows-UI-Sprache als Default aus.');
        $this->assertStringContains('--lang=', $content, 'deploy.ps1 unterstützt --lang=.');
        $this->assertStringContains('--locale=', $content, 'deploy.ps1 unterstützt --locale=.');
        $this->assertStringContains('"-lang", "-locale"', $content, 'deploy.ps1 unterstützt PowerShell-Parameter -Lang / -Locale.');
        $this->assertStringContains('Sprache / Language:', $content, 'deploy.ps1 bietet zweisprachige Sprachauswahl am Start.');
        $this->assertStringContains('"--locale=$AppLocale"', $content, 'deploy.ps1 reicht gewählte Sprache an cli/setup_baremetal.php weiter.');

        // Zweisprachige Schlüsseltexte über alle Phasen
        $this->assertStringContains('Select deployment architecture:', $content, 'deploy.ps1 enthält englische Architektur-Auswahl.');
        $this->assertStringContains('Select deployment mode:', $content, 'deploy.ps1 enthält englische Einsatzmodus-Auswahl.');
        $this->assertStringContains('Select seeding scope for initial setup:', $content, 'deploy.ps1 enthält englische Seeding-Auswahl.');
        $this->assertStringContains('Checking host ports...', $content, 'deploy.ps1 enthält englische Port-Prüfung.');
        $this->assertStringContains('Database Configuration for ServiceAnker', $content, 'deploy.ps1 enthält englische DB-Konfiguration.');
        $this->assertStringContains('Docker daemon is not running!', $content, 'deploy.ps1 enthält englische Docker-Daemon-Fehlermeldung.');
        $this->assertStringContains('ServiceAnker started successfully!', $content, 'deploy.ps1 enthält englische Erfolgszusammenfassung.');
        $this->assertStringContains('Installation report saved to:', $content, 'deploy.ps1 enthält englische Installationsbericht-Meldung.');
    }

    private function testDeployBatBilingualAsciiSupport(): void
    {
        $content = (string) file_get_contents($this->rootDir . '/deploy.bat');

        $this->assertFalse((bool) preg_match('/[\x80-\xFF]/', $content), 'deploy.bat besteht ausschließlich aus reinem ASCII.');
        $this->assertStringContains('Deployment fehlgeschlagen oder abgebrochen.', $content, 'deploy.bat enthält deutsche Fehlermeldung.');
        $this->assertStringContains('Deployment failed or was aborted.', $content, 'deploy.bat enthält englische Fehlermeldung.');
    }

    private function testSetupBareMetalCliBilingualExecution(): void
    {
        $cliPath = $this->rootDir . '/cli/setup_baremetal.php';
        $content = (string) file_get_contents($cliPath);

        $this->assertStringContains('--lang=', $content, 'cli/setup_baremetal.php unterstützt --lang=.');
        $this->assertStringContains('--locale=', $content, 'cli/setup_baremetal.php unterstützt --locale=.');
        $this->assertStringContains('Sprache / Language:', $content, 'cli/setup_baremetal.php bietet zweisprachige Sprachauswahl.');
        $this->assertStringContains('1. Pre-Flight System Check:', $content, 'cli/setup_baremetal.php enthält englische Pre-Flight-Überschrift.');
        $this->assertStringContains('Next steps to go live:', $content, 'cli/setup_baremetal.php enthält englische Abschlussanleitung.');

        if ($this->isExecAvailable()) {
            $outDe = [];
            $codeDe = 0;
            exec(escapeshellcmd(PHP_BINARY) . ' ' . escapeshellarg($cliPath) . ' --locale=de --check 2>&1', $outDe, $codeDe);
            $textDe = implode("\n", $outDe);
            $this->assertStringContains('1. Pre-Flight Systemprüfung:', $textDe, 'setup_baremetal.php --locale=de --check gibt deutsche Überschrift aus.');
            $this->assertStringContains('PHP-Erweiterungen:', $textDe, 'setup_baremetal.php --locale=de --check gibt deutsche Erweiterungsliste aus.');

            $outEn = [];
            $codeEn = 0;
            exec(escapeshellcmd(PHP_BINARY) . ' ' . escapeshellarg($cliPath) . ' --lang=en --check 2>&1', $outEn, $codeEn);
            $textEn = implode("\n", $outEn);
            $this->assertStringContains('1. Pre-Flight System Check:', $textEn, 'setup_baremetal.php --lang=en --check gibt englische Überschrift aus.');
            $this->assertStringContains('PHP extensions:', $textEn, 'setup_baremetal.php --lang=en --check gibt englische Erweiterungsliste aus.');
            $this->assertStringContains('Filesystem write permissions:', $textEn, 'setup_baremetal.php --lang=en --check gibt englische Schreibrechte aus.');
        }
    }

    private function testBareMetalSetupServiceEnglishArtifactsAndMessages(): void
    {
        $service = new BareMetalSetupService($this->tempDir, 'en');
        $this->assertSame('en', $service->getAppLocale(), 'BareMetalSetupService übernimmt appLocale=en.');

        // 1. Pre-Flight auf Englisch
        $preflight = $service->runPreFlightCheck('mysql');
        $this->assertSame('Driver for MySQL / MariaDB', $preflight->extensions['pdo_mysql']['purpose'], 'Pre-Flight Extension-Zweck auf Englisch.');
        $this->assertSame('AES-256-GCM cryptography & TLS', $preflight->extensions['openssl']['purpose'], 'Pre-Flight OpenSSL-Zweck auf Englisch.');

        // 2. Generierte Windows-IIS- & Task-Scheduler-PowerShell-Skripte auf Englisch
        $cfg = new BareMetalSetupConfigDto(
            appUrl:            'https://serviceanker.example.com',
            appPort:           8080,
            dbDriver:          'sqlsrv',
            dbHost:            'sql01.example.com',
            dbPort:            1433,
            webServerType:     'iis',
            serverName:        'serviceanker.example.com',
            serviceUser:       'ApplicationPoolIdentity',
            basePath:          'C:\inetpub\serviceanker',
            phpCgiPath:        'C:\Program Files\PHP\v8.4\php-cgi.exe',
            iisSiteName:       'ServiceAnkerProd',
            iisCertThumbprint: 'A1B2C3D4E5F60718293A4B5C6D7E8F9012345678',
        );

        $files = $service->generateConfigurations($cfg);
        $this->assertStringContains('Hardened IIS 10+ & PHP-FastCGI Provisioning Script', $files->iisProvisioningScript, 'Englische IIS-PS1-Synopsis.');
        $this->assertStringContains('[1/6] Configuring Application Pool', $files->iisProvisioningScript, 'Englischer IIS-PS1-Fortschrittstext.');
        $this->assertStringContains('configured successfully!', $files->iisProvisioningScript, 'Englische IIS-PS1-Erfolgsmeldung.');
        $this->assertFalse((bool) preg_match('/[\x{2013}\x{2014}\x{2018}\x{2019}\x{201C}\x{201D}\x{201E}]/u', $files->iisProvisioningScript), 'Englisches IIS-PS1 frei von PowerShell-5.1-kritischen Zeichen.');

        $this->assertStringContains('ServiceAnker - Windows Task Scheduler Setup', $files->windowsWorkerTaskScript, 'Englisches Task-Scheduler-PS1-Banner.');
        $this->assertStringContains('Scheduled task', $files->windowsWorkerTaskScript, 'Englische Task-Scheduler-PS1-Erfolgsmeldung.');
        $this->assertFalse((bool) preg_match('/[\x{2013}\x{2014}\x{2018}\x{2019}\x{201C}\x{201D}\x{201E}]/u', $files->windowsWorkerTaskScript), 'Englisches Task-Scheduler-PS1 frei von PowerShell-5.1-kritischen Zeichen.');

        // 3. Schreiben auf Disk inkl. UTF-8-BOM
        $written = $service->writeConfigFiles($cfg, $files, $this->tempDir . '/install_en');
        $rawIis = (string) file_get_contents($written['serviceanker-iis-setup.ps1']);
        $rawTask = (string) file_get_contents($written['serviceanker-windows-worker-tasks.ps1']);
        $this->assertTrue(str_starts_with($rawIis, "\xEF\xBB\xBF"), 'Englisches IIS-PS1 wird mit UTF-8-BOM geschrieben.');
        $this->assertTrue(str_starts_with($rawTask, "\xEF\xBB\xBF"), 'Englisches Task-Scheduler-PS1 wird mit UTF-8-BOM geschrieben.');

        // 4. Installationsbericht Next-Steps auf Englisch
        $report = $service->createInstallationReport(
            config:         $cfg,
            deploymentType: 'windows-iis',
            preflight:      $preflight,
            dbTest:         ['success' => true, 'server_version' => 'Microsoft SQL Server 2022'],
            appKey:         '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef',
        );
        $joinedSteps = implode("\n", $report->nextSteps);
        $this->assertStringContains('Configure IIS 10+ & PHP-FastCGI via PowerShell', $joinedSteps, 'Installationsbericht enthält englische IIS-Next-Steps.');
        $this->assertStringContains('Register background workers in Windows Task Scheduler', $joinedSteps, 'Installationsbericht enthält englische Task-Scheduler-Next-Steps.');

        // 5. Fehlermeldung bei fehlendem Migrationsskript auf Englisch
        $initRes = $service->initializeDatabase(false, 'en');
        $this->assertFalse($initRes['success'], 'initializeDatabase schlägt ohne cli/migrate.php fehl.');
        $this->assertStringContains('Migration script not found:', $initRes['message'], 'initializeDatabase liefert englische Fehlermeldung.');
    }

    private function isExecAvailable(): bool
    {
        if (!function_exists('exec')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        return !in_array('exec', $disabled, true);
    }

    private function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->cleanupDir($path) : @unlink($path);
        }
        @rmdir($dir);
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
            throw new RuntimeException("Assertion failed: {$message}\nNeedle '{$needle}' not found.");
        }
    }
}

if (php_sapi_name() === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    (new BilingualDeploymentScriptsTest())->runAll();
}
