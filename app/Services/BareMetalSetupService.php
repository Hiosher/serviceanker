<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\DTOs\BareMetalPreFlightResultDto;
use App\DTOs\BareMetalSetupConfigDto;
use App\DTOs\GeneratedConfigFilesDto;
use RuntimeException;
use Throwable;

final class BareMetalSetupService
{
    private string $basePath;

    public function __construct(?string $basePath = null)
    {
        $this->basePath = $basePath ?? dirname(__DIR__, 2);
    }

    /**
     * Führt eine Pre-Flight-Prüfung der Systemumgebung durch.
     */
    public function runPreFlightCheck(string $selectedDriver = 'mysql'): BareMetalPreFlightResultDto
    {
        $phpVersion = PHP_VERSION;
        $phpVersionOk = version_compare($phpVersion, '8.2.0', '>=');

        $warnings = [];
        $errors   = [];

        if (!$phpVersionOk) {
            $errors[] = "PHP Version {$phpVersion} ist nicht kompatibel. ServiceAnker benötigt mindestens PHP 8.2.0 (empfohlen: PHP 8.4 LTS).";
        } elseif (version_compare($phpVersion, '8.4.0', '<')) {
            $warnings[] = "Sie verwenden PHP {$phpVersion}. Für maximale Sicherheit und Performance wird PHP 8.4 LTS empfohlen.";
        }

        $definitions = [
            'pdo'        => ['required' => true,                       'purpose' => 'PHP Data Objects Abstraktionsschicht'],
            'pdo_mysql'  => ['required' => ($selectedDriver === 'mysql'),  'purpose' => 'Treiber für MySQL / MariaDB'],
            'pdo_pgsql'  => ['required' => ($selectedDriver === 'pgsql'),  'purpose' => 'Treiber für PostgreSQL'],
            'pdo_sqlsrv' => ['required' => ($selectedDriver === 'sqlsrv'), 'purpose' => 'Treiber für Microsoft SQL Server'],
            'intl'       => ['required' => true,                       'purpose' => 'Internationalisierung & Datumsformatierung'],
            'zip'        => ['required' => true,                       'purpose' => 'Archivierung & Datei-Exporte'],
            'imap'       => ['required' => true,                       'purpose' => 'E-Mail-Postfach-Import (Inbound Tickets)'],
            'curl'       => ['required' => true,                       'purpose' => 'HTTP-Client für Webhooks & LDAP'],
            'openssl'    => ['required' => true,                       'purpose' => 'AES-256-GCM Kryptografie & TLS'],
            'mbstring'   => ['required' => true,                       'purpose' => 'Multibyte-Zeichensätze (UTF-8)'],
            'json'       => ['required' => true,                       'purpose' => 'JSON-Serialisierung für API & DB'],
            'fileinfo'   => ['required' => true,                       'purpose' => 'MIME-Type Magic-Byte Validierung'],
            'opcache'    => ['required' => false,                      'purpose' => 'Zend Bytecode-Cache (Performance)'],
        ];

        $extensions = [];
        $allRequiredExtensionsLoaded = true;

        foreach ($definitions as $name => $meta) {
            $loaded = extension_loaded($name);
            if ($meta['required'] && !$loaded) {
                $allRequiredExtensionsLoaded = false;
                $errors[] = "Erforderliche PHP-Erweiterung fehlt: '{$name}' ({$meta['purpose']}).";
            }

            $ver = null;
            if ($loaded) {
                $extVer = phpversion($name);
                $ver = is_string($extVer) && $extVer !== '' ? $extVer : null;
            }

            $extensions[$name] = [
                'loaded'   => $loaded,
                'required' => $meta['required'],
                'purpose'  => $meta['purpose'],
                'version'  => $ver,
            ];
        }

        // Zu prüfende Speicherverzeichnisse
        $directoriesToCheck = [
            'storage/logs',
            'storage/attachments',
            'storage/exports',
            'storage/imports',
            'storage/templates',
            'storage/install',
            'var/run',
        ];

        $writableDirectories = [];
        $allDirectoriesWritable = true;

        foreach ($directoriesToCheck as $relDir) {
            $absDir = $this->basePath . '/' . $relDir;
            if (!is_dir($absDir)) {
                @mkdir($absDir, 0775, true);
            }

            $isWritable = is_dir($absDir) && is_writable($absDir);
            $writableDirectories[$relDir] = $isWritable;

            if (!$isWritable) {
                $allDirectoriesWritable = false;
                $errors[] = "Verzeichnis ist nicht beschreibbar: '{$relDir}' ({$absDir}).";
            }
        }

        $isReady = $phpVersionOk && $allRequiredExtensionsLoaded && $allDirectoriesWritable && empty($errors);

        return new BareMetalPreFlightResultDto(
            phpVersion:                  $phpVersion,
            phpVersionOk:                $phpVersionOk,
            extensions:                  $extensions,
            allRequiredExtensionsLoaded: $allRequiredExtensionsLoaded,
            writableDirectories:         $writableDirectories,
            allDirectoriesWritable:      $allDirectoriesWritable,
            isReady:                     $isReady,
            warnings:                    $warnings,
            errors:                      $errors,
        );
    }

    /**
     * Testet die Datenbankverbindung anhand der übergebenen Konfiguration.
     *
     * @return array{success: bool, message: string, server_version: ?string}
     */
    public function testDatabaseConnection(BareMetalSetupConfigDto $config): array
    {
        return Database::testConnection([
            'driver'                   => $config->dbDriver,
            'host'                     => $config->dbHost,
            'port'                     => $config->dbPort,
            'database'                 => $config->dbDatabase,
            'username'                 => $config->dbUsername,
            'password'                 => $config->dbPassword,
            'trust_server_certificate' => $config->dbTrustServerCertificate,
            'encrypt'                  => $config->dbEncrypt,
            'ssl_mode'                 => $config->dbSslMode,
        ]);
    }

    /**
     * Generiert gehärtete Produktionskonfigurationen für Apache, Nginx, Systemd und Cron.
     */
    public function generateConfigurations(BareMetalSetupConfigDto $config): GeneratedConfigFilesDto
    {
        $basePath   = rtrim($config->basePath !== '' ? $config->basePath : $this->basePath, '/');
        $publicDir  = $basePath . '/public';
        $serverName = $config->serverName !== '' ? $config->serverName : 'localhost';
        $appPort    = $config->appPort > 0 ? $config->appPort : 80;
        $user       = $config->serviceUser !== '' ? $config->serviceUser : 'www-data';
        $fpmSocket  = $config->phpFpmSocket !== '' ? $config->phpFpmSocket : '/run/php/php8.4-fpm.sock';

        // 1. Apache 2.4 VirtualHost
        $apache = <<<APACHE
# ServiceAnker Apache 2.4 VirtualHost
# Automatisch generiert durch Bare-Metal-Setup-Assistent
<VirtualHost *:{$appPort}>
    ServerName {$serverName}
    DocumentRoot "{$publicDir}"

    <Directory "{$publicDir}">
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    # Schutz sensibler Systempfade & verdeckter Dateien
    <Directory "{$basePath}/storage">
        Require all denied
    </Directory>
    <Directory "{$basePath}/app">
        Require all denied
    </Directory>
    <Directory "{$basePath}/database">
        Require all denied
    </Directory>
    <Directory "{$basePath}/cli">
        Require all denied
    </Directory>

    <FilesMatch "^\.">
        Require all denied
    </FilesMatch>

    # Gehärtete Security-Header
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "SAMEORIGIN"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
    Header always set Permissions-Policy "geolocation=(), microphone=(), camera=()"

    ErrorLog "{$basePath}/storage/logs/apache_error.log"
    CustomLog "{$basePath}/storage/logs/apache_access.log" combined
</VirtualHost>
APACHE;

        // 2. Nginx Server Block mit FastCGI
        $nginx = <<<NGINX
# ServiceAnker Nginx Server Block
# Automatisch generiert durch Bare-Metal-Setup-Assistent
server {
    listen {$appPort};
    server_name {$serverName};
    root {$publicDir};
    index index.php index.html;

    client_max_body_size 25M;

    # Gehärtete Security-Header
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Permissions-Policy "geolocation=(), microphone=(), camera=()" always;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:{$fpmSocket};
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_param HTTP_PROXY "";
        fastcgi_buffers 16 16k;
        fastcgi_buffer_size 32k;
    }

    # Zugriff auf sensible Dateien verweigern
    location ~ /\. {
        deny all;
        access_log off;
        log_not_found off;
    }

    location ^~ /storage/ {
        deny all;
    }

    access_log {$basePath}/storage/logs/nginx_access.log;
    error_log {$basePath}/storage/logs/nginx_error.log warn;
}
NGINX;

        // 3. Systemd Worker Service
        $systemd = <<<SYSTEMD
[Unit]
Description=ServiceAnker Background Worker & SLA Monitor
After=network.target remote-fs.target
Documentation=https://github.com/serviceanker/serviceanker

[Service]
Type=simple
User={$user}
Group={$user}
WorkingDirectory={$basePath}
ExecStart=/usr/bin/php {$basePath}/bin/worker.php
Restart=always
RestartSec=10
TimeoutStopSec=30
KillMode=mixed
StandardOutput=append:{$basePath}/storage/logs/worker.log
StandardError=append:{$basePath}/storage/logs/worker-error.log

# Sicherheits-Härtung (Systemd Sandboxing)
ProtectSystem=full
ProtectHome=true
PrivateTmp=true
NoNewPrivileges=true

[Install]
WantedBy=multi-user.target
SYSTEMD;

        // 4. Cronjob Vorlage
        $cron = <<<CRON
# ServiceAnker Cronjobs (Alternative zu Systemd-Worker)
# Zeitzone: UTC
* * * * * {$user} /usr/bin/php {$basePath}/bin/worker.php >> {$basePath}/storage/logs/cron.log 2>&1
CRON;

        // 5. Logrotate Konfiguration
        $logrotate = <<<LOGROTATE
{$basePath}/storage/logs/*.log {
    weekly
    missingok
    rotate 12
    compress
    delaycompress
    notifempty
    create 0640 {$user} {$user}
}
LOGROTATE;

        return new GeneratedConfigFilesDto(
            apacheVhost:           trim($apache) . PHP_EOL,
            nginxVhost:            trim($nginx) . PHP_EOL,
            systemdWorkerService:  trim($systemd) . PHP_EOL,
            cronConfig:            trim($cron) . PHP_EOL,
            logrotateConfig:       trim($logrotate) . PHP_EOL,
        );
    }

    /**
     * Schreibt die generierten Konfigurationsdateien in das Zielverzeichnis (Standard: storage/install/).
     *
     * @return array<string, string> Dateiname => Absoluter Pfad
     */
    public function writeConfigFiles(
        BareMetalSetupConfigDto $config,
        GeneratedConfigFilesDto $files,
        ?string $targetDir = null
    ): array {
        $dir = $targetDir ?? ($this->basePath . '/storage/install');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $outputs = [
            'serviceanker-apache.conf'     => $files->apacheVhost,
            'serviceanker-nginx.conf'      => $files->nginxVhost,
            'serviceanker-worker.service'  => $files->systemdWorkerService,
            'serviceanker-crontab.txt'     => $files->cronConfig,
            'serviceanker-logrotate.conf'  => $files->logrotateConfig,
        ];

        $writtenPaths = [];
        foreach ($outputs as $filename => $content) {
            $dest = $dir . '/' . $filename;
            file_put_contents($dest, $content);
            $writtenPaths[$filename] = $dest;
        }

        return $writtenPaths;
    }

    /**
     * Schreibt oder aktualisiert die .env Datei atomar.
     *
     * @return string Der generierte oder beibehaltene APP_KEY
     */
    public function writeEnvFile(BareMetalSetupConfigDto $config, ?string $appKey = null): string
    {
        $envPath = $this->basePath . '/.env';
        $finalAppKey = $appKey;

        if (empty($finalAppKey)) {
            if (file_exists($envPath)) {
                $existing = (string) file_get_contents($envPath);
                if (preg_match('/^APP_KEY=([a-f0-9]{32,128})$/m', $existing, $matches)) {
                    $finalAppKey = $matches[1];
                }
            }
        }

        if (empty($finalAppKey)) {
            $finalAppKey = bin2hex(random_bytes(32));
        }

        $lines = [
            '# ServiceAnker Environment Configuration',
            '# Erstellt durch Bare-Metal-Setup-Assistent: ' . gmdate('Y-m-d H:i:s') . ' UTC',
            '',
            '# App-Grundeinstellungen',
            "APP_ENV={$config->appEnv}",
            "APP_URL={$config->appUrl}",
            "APP_PORT={$config->appPort}",
            "APP_TIMEZONE={$config->appTimezone}",
            "APP_DISPLAY_TIMEZONE={$config->appDisplayTimezone}",
            "APP_KEY={$finalAppKey}",
            '',
            '# Datenbank-Konfiguration',
            "DB_DRIVER={$config->dbDriver}",
            "DB_HOST={$config->dbHost}",
            "DB_PORT={$config->dbPort}",
            "DB_DATABASE={$config->dbDatabase}",
            "DB_USERNAME={$config->dbUsername}",
            "DB_PASSWORD={$config->dbPassword}",
            "DB_TRUST_SERVER_CERTIFICATE=" . ($config->dbTrustServerCertificate ? 'true' : 'false'),
            "DB_ENCRYPT=" . ($config->dbEncrypt ? 'true' : 'false'),
            "DB_SSL_MODE={$config->dbSslMode}",
            '',
            '# Worker & Hintergrund-Intervalle',
            'WORKER_INTERVAL_SECONDS=60',
            'AUTO_MIGRATE=false',
            'AUTO_SEED=false',
            'GDPR_RETENTION_DAYS=365',
        ];

        $content = implode(PHP_EOL, $lines) . PHP_EOL;

        $tmpFile = $envPath . '.tmp.' . bin2hex(random_bytes(4));
        file_put_contents($tmpFile, $content);
        if (!rename($tmpFile, $envPath)) {
            throw new RuntimeException("Konnte .env-Datei nicht atomar schreiben: {$envPath}");
        }

        return $finalAppKey;
    }

    /**
     * Initialisiert das Datenbankschema über cli/migrate.php und cli/seed.php.
     *
     * @return array{success: bool, message: string, output: string}
     */
    public function initializeDatabase(): array
    {
        $migrateScript = $this->basePath . '/cli/migrate.php';
        $seedScript    = $this->basePath . '/cli/seed.php';

        if (!file_exists($migrateScript)) {
            return [
                'success' => false,
                'message' => "Migrations-Skript nicht gefunden: {$migrateScript}",
                'output'  => '',
            ];
        }

        $output = '';

        // 1. Migrationen ausführen
        $phpBin = PHP_BINARY;
        $cmdMigrate = escapeshellcmd($phpBin) . ' ' . escapeshellarg($migrateScript) . ' 2>&1';
        $migrateOutput = [];
        $exitCode = 0;
        exec($cmdMigrate, $migrateOutput, $exitCode);
        $output .= implode(PHP_EOL, $migrateOutput) . PHP_EOL;

        if ($exitCode !== 0) {
            return [
                'success' => false,
                'message' => "Fehler bei der Schema-Migration (Exit-Code {$exitCode}).",
                'output'  => $output,
            ];
        }

        // 2. Seeding ausführen
        if (file_exists($seedScript)) {
            $cmdSeed = escapeshellcmd($phpBin) . ' ' . escapeshellarg($seedScript) . ' 2>&1';
            $seedOutput = [];
            $seedExit = 0;
            exec($cmdSeed, $seedOutput, $seedExit);
            $output .= implode(PHP_EOL, $seedOutput) . PHP_EOL;

            if ($seedExit !== 0) {
                return [
                    'success' => false,
                    'message' => "Fehler beim Initialisieren der Standardrollen/Seeds (Exit-Code {$seedExit}).",
                    'output'  => $output,
                ];
            }
        }

        return [
            'success' => true,
            'message' => "Datenbank erfolgreich initialisiert und migriert.",
            'output'  => $output,
        ];
    }
}
