<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\DTOs\BareMetalPreFlightResultDto;
use App\DTOs\BareMetalSetupConfigDto;
use App\DTOs\GeneratedConfigFilesDto;
use RuntimeException;

/**
 * Provisionierungs- und Konfigurations-Generator für Bare-Metal-Installationen unter Linux und Windows Server (F-032).
 *
 * Kapselt:
 * - Pre-Flight-Prüfung der PHP-Laufzeitumgebung, Pflicht-Extensions und Verzeichnisberechtigungen
 * - Generierung gehärteter Webserver- und Worker-Konfigurationen (Apache 2.4, Nginx, Systemd, Cron, Logrotate,
 *   Windows IIS 10+ `web.config`, PowerShell FastCGI-Provisioning, Windows Task Scheduler & `php.ini`-Härtungsprofil)
 * - Atomares Schreiben der `.env`-Konfiguration (inkl. kryptografischem 256-Bit `APP_KEY`)
 * - Initiale Datenbank-Migration und selektives Seeding (`--core-only` vs. `--with-test-data`)
 */
final class BareMetalSetupService
{
    private string $basePath;
    private string $appLocale;

    public function __construct(?string $basePath = null, string $appLocale = 'de')
    {
        $this->basePath  = $basePath ?? dirname(__DIR__, 2);
        $this->appLocale = self::normalizeLocale($appLocale);
    }

    public function setAppLocale(string $locale): void
    {
        $this->appLocale = self::normalizeLocale($locale);
    }

    public function getAppLocale(): string
    {
        return $this->appLocale;
    }

    /**
     * Validiert und normalisiert den Sprachcode für Setup & Seeding (Whitelist: 'de', 'en'; Fallback: 'de').
     */
    public static function normalizeLocale(string $locale): string
    {
        $candidate = strtolower(trim($locale));
        $isValid = class_exists(\App\Core\LocaleRegistry::class)
            ? \App\Core\LocaleRegistry::isValidCode($candidate)
            : (preg_match('/^[a-z]{2}(?:-[A-Z]{2})?$/', $candidate) === 1);

        return ($isValid && in_array($candidate, ['de', 'en'], true)) ? $candidate : 'de';
    }

    // =========================================================================
    // 1. Umgebungs-Erkennung & Pre-Flight-Prüfung
    // =========================================================================

    /**
     * Erkennt automatisch den Pfad zu php-cgi.exe für Windows Server / IIS FastCGI.
     */
    public function detectPhpCgiPath(?string $phpBinary = null): string
    {
        $bin = $phpBinary ?? (defined('PHP_BINARY') ? PHP_BINARY : '');
        $candidates = [];

        if ($bin !== '') {
            $binDir = dirname($bin);
            $candidates[] = $binDir . DIRECTORY_SEPARATOR . 'php-cgi.exe';
            $candidates[] = $binDir . '/php-cgi.exe';
        }

        $candidates[] = 'C:\Program Files\PHP\v8.4\php-cgi.exe';
        $candidates[] = 'C:\Program Files\PHP\v8.3\php-cgi.exe';
        $candidates[] = 'C:\Program Files\PHP\v8.2\php-cgi.exe';
        $candidates[] = 'C:\PHP\php-cgi.exe';
        $candidates[] = 'C:\tools\php84\php-cgi.exe';

        foreach ($candidates as $candidate) {
            if (@is_file($candidate)) {
                return $candidate;
            }
        }

        return 'C:\Program Files\PHP\v8.4\php-cgi.exe';
    }

    /**
     * Führt eine Pre-Flight-Prüfung der Systemumgebung durch.
     */
    public function runPreFlightCheck(string $selectedDriver = 'mysql'): BareMetalPreFlightResultDto
    {
        $phpVersion = PHP_VERSION;
        $phpVersionOk = version_compare($phpVersion, '8.2.0', '>=');

        $isEn = ($this->appLocale === 'en');
        $warnings = [];
        $errors   = [];

        if (!$phpVersionOk) {
            $errors[] = $isEn
                ? "PHP version {$phpVersion} is not compatible. ServiceAnker requires at least PHP 8.2.0 (recommended: PHP 8.4 LTS)."
                : "PHP Version {$phpVersion} ist nicht kompatibel. ServiceAnker benötigt mindestens PHP 8.2.0 (empfohlen: PHP 8.4 LTS).";
        } elseif (version_compare($phpVersion, '8.4.0', '<')) {
            $warnings[] = $isEn
                ? "You are running PHP {$phpVersion}. PHP 8.4 LTS is recommended for maximum security and performance."
                : "Du verwendest PHP {$phpVersion}. Für maximale Sicherheit und Performance wird PHP 8.4 LTS empfohlen.";
        }

        $definitions = [
            'pdo'        => ['required' => true,                         'purpose' => $isEn ? 'PHP Data Objects abstraction layer' : 'PHP Data Objects Abstraktionsschicht'],
            'pdo_mysql'  => ['required' => ($selectedDriver === 'mysql'),  'purpose' => $isEn ? 'Driver for MySQL / MariaDB' : 'Treiber für MySQL / MariaDB'],
            'pdo_pgsql'  => ['required' => ($selectedDriver === 'pgsql'),  'purpose' => $isEn ? 'Driver for PostgreSQL' : 'Treiber für PostgreSQL'],
            'pdo_sqlsrv' => ['required' => ($selectedDriver === 'sqlsrv'), 'purpose' => $isEn ? 'Driver for Microsoft SQL Server' : 'Treiber für Microsoft SQL Server'],
            'intl'       => ['required' => true,                         'purpose' => $isEn ? 'Internationalization & date formatting' : 'Internationalisierung & Datumsformatierung'],
            'zip'        => ['required' => true,                         'purpose' => $isEn ? 'Archiving & file exports' : 'Archivierung & Datei-Exporte'],
            'imap'       => ['required' => true,                         'purpose' => $isEn ? 'Email mailbox ingest (inbound tickets)' : 'E-Mail-Postfach-Import (Inbound Tickets)'],
            'curl'       => ['required' => true,                         'purpose' => $isEn ? 'HTTP client for webhooks & integrations' : 'HTTP-Client für Webhooks & LDAP'],
            'openssl'    => ['required' => true,                         'purpose' => $isEn ? 'AES-256-GCM cryptography & TLS' : 'AES-256-GCM Kryptografie & TLS'],
            'mbstring'   => ['required' => true,                         'purpose' => $isEn ? 'Multibyte character sets (UTF-8)' : 'Multibyte-Zeichensätze (UTF-8)'],
            'json'       => ['required' => true,                         'purpose' => $isEn ? 'JSON serialization for API & DB' : 'JSON-Serialisierung für API & DB'],
            'fileinfo'   => ['required' => true,                         'purpose' => $isEn ? 'MIME-type magic-byte validation' : 'MIME-Type Magic-Byte Validierung'],
            'opcache'    => ['required' => false,                        'purpose' => $isEn ? 'Zend bytecode cache (performance)' : 'Zend Bytecode-Cache (Performance)'],
        ];

        $extensions = [];
        $allRequiredExtensionsLoaded = true;

        foreach ($definitions as $name => $meta) {
            $loaded = extension_loaded($name);
            if ($meta['required'] && !$loaded) {
                $allRequiredExtensionsLoaded = false;
                $errors[] = $isEn
                    ? "Required PHP extension missing: '{$name}' ({$meta['purpose']})."
                    : "Erforderliche PHP-Erweiterung fehlt: '{$name}' ({$meta['purpose']}).";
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

        // Zu prüfende Speicherverzeichnisse (synchron zu SystemHealthService & Dockerfile, F-098)
        $directoriesToCheck = [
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
            'storage/templates',
            'storage/uploads',
            'var/run',
        ];

        $writableDirectories = [];
        $allDirectoriesWritable = true;

        foreach ($directoriesToCheck as $relDir) {
            $absDir = $this->basePath . '/' . $relDir;
            if (!is_dir($absDir)) {
                $dirMode = ($relDir === 'storage/ssl') ? 0700 : 0750;
                @mkdir($absDir, $dirMode, true);
            }

            $isWritable = is_dir($absDir) && is_writable($absDir);
            $writableDirectories[$relDir] = $isWritable;

            if (!$isWritable) {
                $allDirectoriesWritable = false;
                $errors[] = $isEn
                    ? "Directory is not writable: '{$relDir}' ({$absDir})."
                    : "Verzeichnis ist nicht beschreibbar: '{$relDir}' ({$absDir}).";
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

    // =========================================================================
    // 2. Generierung gehärteter Webserver-, Worker- & OS-Konfigurationen
    // =========================================================================

    /**
     * Generiert gehärtete Produktionskonfigurationen für Apache, Nginx, Systemd, Cron sowie Windows Server (IIS + FastCGI & Task Scheduler).
     */
    public function generateConfigurations(BareMetalSetupConfigDto $config): GeneratedConfigFilesDto
    {
        $basePath     = $this->sanitizePathScalar(rtrim($config->basePath !== '' ? $config->basePath : $this->basePath, '/\\'));
        $unixBasePath = $this->sanitizeUnixPathScalar(rtrim($config->basePath !== '' ? $config->basePath : $this->basePath, '/\\'));
        $publicDir    = $unixBasePath . '/public';
        $serverName   = $this->sanitizeHostScalar($config->serverName !== '' ? $config->serverName : 'localhost');
        $appPort      = $config->appPort > 0 && $config->appPort <= 65535 ? $config->appPort : 80;
        $user         = $this->sanitizeAccountScalar($config->serviceUser !== '' ? $config->serviceUser : 'www-data');
        $unixUser     = $this->sanitizeUnixAccountScalar($config->serviceUser !== '' ? $config->serviceUser : 'www-data');
        $fpmSocket    = $this->sanitizeUnixPathScalar($config->phpFpmSocket !== '' ? $config->phpFpmSocket : '/run/php/php8.4-fpm.sock');

        $phpCgiPath = $this->sanitizePathScalar($config->phpCgiPath !== '' ? $config->phpCgiPath : $this->detectPhpCgiPath());
        $phpCliPath = str_ireplace('php-cgi.exe', 'php.exe', $phpCgiPath);
        $siteName   = $this->sanitizeIdentifierScalar($config->iisSiteName !== '' ? $config->iisSiteName : 'ServiceAnker');
        $certThumb  = $this->sanitizeHexScalar(trim($config->iisCertThumbprint));
        $winBase    = str_replace('/', '\\', $basePath);
        $winPublic  = $winBase . '\\public';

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
    <Directory "{$unixBasePath}/storage">
        Require all denied
    </Directory>
    <Directory "{$unixBasePath}/app">
        Require all denied
    </Directory>
    <Directory "{$unixBasePath}/database">
        Require all denied
    </Directory>
    <Directory "{$unixBasePath}/cli">
        Require all denied
    </Directory>

    <FilesMatch "(?i)^\.(?!well-known(?:/|$))|\.(env|sql|bak|old|orig|swp|log|lock|md|dist|ini|yml|yaml|sh|ps1|bat|key|pem|crt|p12|pfx|sqlite|db)$">
        Require all denied
    </FilesMatch>

    # Gehärtete Security-Header (harmonisiert mit Response.php; setifempty schützt PHP-CSP: sandbox, SA-M20)
    Header always unset X-Powered-By
    Header always setifempty X-Content-Type-Options "nosniff"
    Header always setifempty X-Frame-Options "DENY"
    Header always setifempty Referrer-Policy "strict-origin-when-cross-origin"
    Header always setifempty Permissions-Policy "geolocation=(), microphone=(), camera=(), payment=(), usb=()"
    Header always setifempty Cross-Origin-Opener-Policy "same-origin"
    Header always setifempty Cross-Origin-Resource-Policy "same-origin"
    Header setifempty Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'"
    Header always setifempty Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'" "expr=%{REQUEST_STATUS} >= 400"

    ErrorLog "{$unixBasePath}/storage/logs/apache_error.log"
    CustomLog "{$unixBasePath}/storage/logs/apache_access.log" combined
</VirtualHost>
APACHE;

        // 2. Nginx Server Block mit FastCGI (inkl. try_files $uri =404, server_tokens off, CSP/COOP/CORP & Extension-Denylist, MED-16)
        $nginx = <<<NGINX
# ServiceAnker Nginx Server Block
# Automatisch generiert durch Bare-Metal-Setup-Assistent
server {
    listen {$appPort};
    server_name {$serverName};
    root {$publicDir};
    index index.php index.html;

    server_tokens off;
    client_max_body_size 25M;

    # Gehärtete Security-Header (harmonisiert mit Response.php)
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "DENY" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Permissions-Policy "geolocation=(), microphone=(), camera=(), payment=(), usb=()" always;
    add_header Cross-Origin-Opener-Policy "same-origin" always;
    add_header Cross-Origin-Resource-Policy "same-origin" always;
    add_header Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'" always;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php$ {
        try_files \$uri =404;
        include fastcgi_params;
        fastcgi_pass unix:{$fpmSocket};
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_param HTTP_PROXY "";
        fastcgi_buffers 16 16k;
        fastcgi_buffer_size 32k;
    }

    # Zugriff auf versteckte und sensible Dateien verweigern (SA-M20: Segment-Endanker)
    location ~ /\.(?!well-known(?:/|$)) {
        deny all;
        access_log off;
        log_not_found off;
    }

    location ~* \.(?:env|sql|bak|old|orig|swp|log|lock|md|dist|ini|yml|yaml|sh|ps1|bat|key|pem|crt|p12|pfx|sqlite|db)$ {
        deny all;
        access_log off;
        log_not_found off;
    }

    location ^~ /storage/ {
        deny all;
    }

    access_log {$unixBasePath}/storage/logs/nginx_access.log;
    error_log {$unixBasePath}/storage/logs/nginx_error.log warn;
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
User={$unixUser}
Group={$unixUser}
WorkingDirectory={$unixBasePath}
ExecStartPre=/usr/bin/php {$unixBasePath}/bin/worker.php locks:check --prune
ExecStart=/usr/bin/php {$unixBasePath}/bin/worker.php daemon
Restart=always
RestartSec=10
TimeoutStopSec=30
KillMode=mixed
StandardOutput=append:{$unixBasePath}/storage/logs/worker.log
StandardError=append:{$unixBasePath}/storage/logs/worker-error.log

# Sicherheits-Härtung (Systemd Sandboxing; Locks liegen strikt unter storage/locks/ statt /tmp)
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
* * * * * {$unixUser} /usr/bin/php {$unixBasePath}/bin/worker.php run-all >> {$unixBasePath}/storage/logs/cron.log 2>&1
30 2 * * * {$unixUser} /usr/bin/php {$unixBasePath}/bin/worker.php gdpr:cleanup >> {$unixBasePath}/storage/logs/cron.log 2>&1
CRON;

        // 5. Logrotate Konfiguration (mit maxsize & copytruncate gegen Überlauf bei laufenden File-Handles, F-096, SA-L07)
        $logrotate = <<<LOGROTATE
{$unixBasePath}/storage/logs/*.log {
    weekly
    maxsize 25M
    missingok
    rotate 12
    compress
    delaycompress
    notifempty
    copytruncate
    create 0640 {$unixUser} {$unixUser}
}
LOGROTATE;

        // 6. IIS 10+ web.config (für public/web.config)
        $repoWebConfig = dirname(__DIR__, 2) . '/public/web.config';
        if (is_file($repoWebConfig)) {
            $iisWebConfig = (string) file_get_contents($repoWebConfig);
        } else {
            $iisWebConfig = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<configuration>
    <system.webServer>
        <directoryBrowse enabled="false" />
        <defaultDocument enabled="true">
            <files>
                <clear />
                <add value="index.php" />
            </files>
        </defaultDocument>
        <security>
            <requestFiltering removeServerHeader="true" allowDoubleEscaping="false">
                <requestLimits maxAllowedContentLength="26214400" maxUrl="8190" maxQueryString="4096" />
                <verbs allowUnlisted="false">
                    <add verb="GET" allowed="true" />
                    <add verb="POST" allowed="true" />
                    <add verb="HEAD" allowed="true" />
                    <add verb="OPTIONS" allowed="true" />
                    <add verb="PUT" allowed="true" />
                    <add verb="PATCH" allowed="true" />
                    <add verb="DELETE" allowed="true" />
                </verbs>
            </requestFiltering>
        </security>
        <rewrite>
            <rules>
                <clear />
                <rule name="ServiceAnker Block Dotfiles" stopProcessing="true">
                    <match url="(^|/)\\.(?!well-known(/|\$))" ignoreCase="true" />
                    <action type="CustomResponse" statusCode="403" />
                </rule>
                <rule name="ServiceAnker Front Controller" stopProcessing="true">
                    <match url="^(.*)$" ignoreCase="false" />
                    <conditions logicalGrouping="MatchAll">
                        <add input="{REQUEST_FILENAME}" matchType="IsFile" negate="true" />
                        <add input="{REQUEST_FILENAME}" matchType="IsDirectory" negate="true" />
                    </conditions>
                    <action type="Rewrite" url="index.php" appendQueryString="true" />
                </rule>
            </rules>
            <outboundRules>
                <clear />
                <!-- Content-Security-Policy nur setzen, wenn PHP (z. B. Content-Security-Policy: sandbox) keinen eigenen Header gesetzt hat -->
                <rule name="ServiceAnker Default CSP If Empty">
                    <match serverVariable="RESPONSE_Content_Security_Policy" pattern="^\$" />
                    <action type="Rewrite" value="default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'" />
                </rule>
            </outboundRules>
        </rewrite>
        <httpProtocol>
            <customHeaders>
                <remove name="X-Powered-By" />
                <add name="X-Frame-Options" value="DENY" />
                <add name="X-Content-Type-Options" value="nosniff" />
                <add name="Referrer-Policy" value="strict-origin-when-cross-origin" />
                <add name="Permissions-Policy" value="geolocation=(), microphone=(), camera=(), payment=(), usb=()" />
                <add name="Cross-Origin-Opener-Policy" value="same-origin" />
                <add name="Cross-Origin-Resource-Policy" value="same-origin" />
            </customHeaders>
        </httpProtocol>
    </system.webServer>
</configuration>
XML;
        }

        // 7. PowerShell Provisioning-Skript für IIS 10+ & FastCGI (serviceanker-iis-setup.ps1)
        $customIdentity = ($user !== '' && $user !== 'www-data' && $user !== 'ApplicationPoolIdentity') ? $user : '';
        $aclPrincipal = $customIdentity !== '' ? $customIdentity : "IIS AppPool\\{$siteName}";

        $psSiteName     = $this->escapePowerShellDoubleQuoted($siteName);
        $psWinBase      = $this->escapePowerShellDoubleQuoted($winBase);
        $psWinPublic    = $this->escapePowerShellDoubleQuoted($winPublic);
        $psPhpCgiPath   = $this->escapePowerShellDoubleQuoted($phpCgiPath);
        $psServerName   = $this->escapePowerShellDoubleQuoted($serverName);
        $psCertThumb    = $this->escapePowerShellDoubleQuoted($certThumb);
        $psAclPrincipal = $this->escapePowerShellDoubleQuoted($aclPrincipal);

        $isEnPs = ($this->appLocale === 'en');
        $iisSynopsis = $isEnPs
            ? 'ServiceAnker - Hardened IIS 10+ & PHP-FastCGI Provisioning Script (Windows Server)'
            : 'ServiceAnker - Gehärtetes IIS 10+ & PHP-FastCGI Provisioning-Skript (Windows Server)';
        $iisWarnCgi = $isEnPs
            ? "php-cgi.exe was not found at '\$PhpCgiPath'! Please check the PHP installation path (Non-Thread-Safe x64)."
            : "php-cgi.exe wurde unter '\$PhpCgiPath' nicht gefunden! Bitte prüfe den PHP-Installationspfad (Non-Thread-Safe x64).";
        $iisStep1 = $isEnPs
            ? "[1/6] Configuring Application Pool '\$AppPoolName'..."
            : "[1/6] Konfiguriere Application Pool '\$AppPoolName'...";
        $iisStep2 = $isEnPs
            ? "[2/6] Registering PHP-FastCGI pool (\$PhpCgiPath)..."
            : "[2/6] Registriere PHP-FastCGI-Pool (\$PhpCgiPath)...";
        $iisStep3 = $isEnPs
            ? "[3/6] Configuring IIS website '\$SiteName' -> \$PublicPath..."
            : "[3/6] Konfiguriere IIS-Website '\$SiteName' -> \$PublicPath...";
        $iisStep3Tls = $isEnPs
            ? "      Configuring HTTPS binding (Port 443, Thumbprint: \$CertThumbprint)..."
            : "      Richte HTTPS-Binding (Port 443, Thumbprint: \$CertThumbprint) ein...";
        $iisStep4 = $isEnPs
            ? "[4/6] Configuring PHP_via_FastCGI handler mapping..."
            : "[4/6] Konfiguriere PHP_via_FastCGI Handler-Mapping...";
        $iisStep5 = $isEnPs
            ? "[5/6] Enabling Anonymous Auth & URL Rewrite server variables..."
            : "[5/6] Aktiviere Anonymous Auth & URL-Rewrite Servervariablen...";
        $iisStep6 = $isEnPs
            ? "[6/6] Applying restrictive NTFS permissions for '\$AclIdentity'..."
            : "[6/6] Setze restriktive NTFS-Berechtigungen für '\$AclIdentity'...";
        $iisDone = $isEnPs
            ? "[OK] IIS website '\$SiteName' and FastCGI configured successfully!"
            : "[OK] IIS-Website '\$SiteName' und FastCGI erfolgreich eingerichtet!";

        $iisProvisioning = <<<PS1
#Requires -RunAsAdministrator
<#
.SYNOPSIS
    {$iisSynopsis}
.DESCRIPTION
    Richtet den isolierten IIS Application Pool, das PHP-FastCGI-Prozess-Pool-Mapping,
    die Website (DocumentRoot = public\\), die URL-Rewrite-Servervariablen (HTTP_AUTHORIZATION)
    sowie die restriktiven NTFS-Berechtigungen (icacls) für ServiceAnker ein.
#>
\$ErrorActionPreference = "Stop"

\$SiteName       = "{$psSiteName}"
\$AppPoolName    = "{$psSiteName}"
\$BasePath       = "{$psWinBase}"
\$PublicPath     = "{$psWinPublic}"
\$PhpCgiPath     = "{$psPhpCgiPath}"
\$AppPort        = {$appPort}
\$HostHeader     = "{$psServerName}"
\$CertThumbprint = "{$psCertThumb}"
\$AclIdentity    = "{$psAclPrincipal}"

Write-Host "=========================================================" -ForegroundColor Cyan
Write-Host "  ServiceAnker - IIS 10+ & FastCGI Provisioning          " -ForegroundColor Cyan
Write-Host "=========================================================" -ForegroundColor Cyan

if (-not (Test-Path \$PhpCgiPath)) {
    Write-Warning "{$iisWarnCgi}"
}

Import-Module WebAdministration -ErrorAction Stop

# 1. Application Pool anlegen und härten (No Managed Code, isolierte ApplicationPoolIdentity)
Write-Host "{$iisStep1}" -ForegroundColor Cyan
if (-not (Test-Path "IIS:\\AppPools\\\$AppPoolName")) {
    New-WebAppPool -Name \$AppPoolName | Out-Null
}
Set-ItemProperty "IIS:\\AppPools\\\$AppPoolName" -Name "managedRuntimeVersion" -Value ""
Set-ItemProperty "IIS:\\AppPools\\\$AppPoolName" -Name "startMode" -Value "AlwaysRunning"
Set-ItemProperty "IIS:\\AppPools\\\$AppPoolName" -Name "processModel.idleTimeout" -Value ([TimeSpan]::FromMinutes(0))
Set-ItemProperty "IIS:\\AppPools\\\$AppPoolName" -Name "processModel.identityType" -Value "ApplicationPoolIdentity"

# 2. PHP-FastCGI Prozesspool im IIS registrieren & tunen
Write-Host "{$iisStep2}" -ForegroundColor Cyan
\$fastCgiFilter = "system.webServer/fastCgi/application[@fullPath='\$PhpCgiPath']"
\$existingFastCgi = Get-WebConfiguration -Filter \$fastCgiFilter -PSPath "MACHINE/WEBROOT/APPHOST"
if (-not \$existingFastCgi) {
    Add-WebConfigurationProperty -PSPath "MACHINE/WEBROOT/APPHOST" -Filter "system.webServer/fastCgi" -Name "." -Value @{
        fullPath            = \$PhpCgiPath
        maxInstances        = 0
        instanceMaxRequests = 10000
        activityTimeout     = 60
        requestTimeout      = 90
        monitorChangesTo    = (Join-Path (Split-Path \$PhpCgiPath -Parent) "php.ini")
    }
    Add-WebConfigurationProperty -PSPath "MACHINE/WEBROOT/APPHOST" -Filter "\$fastCgiFilter/environmentVariables" -Name "." -Value @{
        name  = "PHP_FCGI_MAX_REQUESTS"
        value = "10000"
    }
}

# 3. IIS-Website anlegen (PhysicalPath zeigt strikt auf public\\)
Write-Host "{$iisStep3}" -ForegroundColor Cyan
\$bindHost = if (\$HostHeader -eq "localhost" -or [string]::IsNullOrWhiteSpace(\$HostHeader)) { "" } else { \$HostHeader }
if (Test-Path "IIS:\\Sites\\\$SiteName") {
    Set-ItemProperty "IIS:\\Sites\\\$SiteName" -Name "physicalPath" -Value \$PublicPath
    Set-ItemProperty "IIS:\\Sites\\\$SiteName" -Name "applicationPool" -Value \$AppPoolName
} else {
    New-Website -Name \$SiteName -PhysicalPath \$PublicPath -ApplicationPool \$AppPoolName -Port \$AppPort -HostHeader \$bindHost | Out-Null
}

# Optionales HTTPS-Binding mit Zertifikat aus Cert:\LocalMachine\My
if (-not [string]::IsNullOrWhiteSpace(\$CertThumbprint)) {
    Write-Host "{$iisStep3Tls}" -ForegroundColor Cyan
    \$httpsBinding = Get-WebBinding -Name \$SiteName -Protocol "https" -Port 443 -ErrorAction SilentlyContinue
    if (-not \$httpsBinding) {
        New-WebBinding -Name \$SiteName -Protocol "https" -Port 443 -HostHeader \$bindHost -SslFlags ($(if (\$bindHost) { 1 } else { 0 })) | Out-Null
        \$httpsBinding = Get-WebBinding -Name \$SiteName -Protocol "https" -Port 443
    }
    \$httpsBinding.AddSslCertificate(\$CertThumbprint, "my")
}

# 4. PHP Handler-Mapping auf Website-Ebene sicherstellen
Write-Host "{$iisStep4}" -ForegroundColor Cyan
Remove-WebHandler -Name "PHP_via_FastCGI" -PSPath "IIS:\\Sites\\\$SiteName" -ErrorAction SilentlyContinue
New-WebHandler -Name "PHP_via_FastCGI" -Path "*.php" -Verb "GET,HEAD,POST,OPTIONS,PUT,PATCH,DELETE" -Modules "FastCgiModule" -ScriptProcessor \$PhpCgiPath -ResourceType "Either" -PSPath "IIS:\\Sites\\\$SiteName" | Out-Null

# 5. Anonymous Authentication aktivieren & HTTP_AUTHORIZATION für SCIM 2.0 / API freigeben
Write-Host "{$iisStep5}" -ForegroundColor Cyan
Set-WebConfigurationProperty -Filter "/system.webServer/security/authentication/anonymousAuthentication" -Name "enabled" -Value "True" -PSPath "IIS:\\Sites\\\$SiteName"
\$allowedVar = Get-WebConfiguration -Filter "system.webServer/rewrite/allowedServerVariables/add[@name='HTTP_AUTHORIZATION']" -PSPath "MACHINE/WEBROOT/APPHOST" -ErrorAction SilentlyContinue
if (-not \$allowedVar) {
    Add-WebConfigurationProperty -PSPath "MACHINE/WEBROOT/APPHOST" -Filter "system.webServer/rewrite/allowedServerVariables" -Name "." -Value @{ name = "HTTP_AUTHORIZATION" } -ErrorAction SilentlyContinue
}

# 6. Strikte NTFS-Berechtigungen (Least Privilege via icacls, inkl. Entzug geerbter Leserechte auf .env & storage\ssl, MED-16)
Write-Host "{$iisStep6}" -ForegroundColor Cyan
New-Item -ItemType Directory -Path (Join-Path \$BasePath "storage\\locks") -Force | Out-Null
New-Item -ItemType Directory -Path (Join-Path \$BasePath "storage\\logs") -Force | Out-Null
# Lese- und Ausführungsrechte auf den Anwendungscode
& icacls.exe "\$BasePath" /grant "\${AclIdentity}:(OI)(CI)RX" /T /C /Q | Out-Null
# Schreib-/Änderungsrechte ausschließlich auf storage\\ und var\\run\\ (inkl. storage\\locks\\ fuer Web- & Worker-Locks)
& icacls.exe "\$BasePath\\storage" /grant "\${AclIdentity}:(OI)(CI)M" /T /C /Q | Out-Null
if (Test-Path "\$BasePath\\.env") {
    # Locale-unabhängige Windows-Well-Known-SIDs (*S-1-5-18 = SYSTEM, *S-1-5-32-544 = Administrators, SA-H21)
    & icacls.exe "\$BasePath\\.env" /inheritance:r /grant:r "*S-1-5-18:(F)" "*S-1-5-32-544:(F)" "\${AclIdentity}:(R)" /C /Q | Out-Null
    if (\$LASTEXITCODE -ne 0) {
        Write-Warning "icacls.exe konnte ACL auf .env nicht vollständig setzen (Exit-Code: \$LASTEXITCODE)."
    }
}
if (Test-Path "\$BasePath\\storage\\ssl") {
    & icacls.exe "\$BasePath\\storage\\ssl" /inheritance:r /grant:r "*S-1-5-18:(OI)(CI)F" "*S-1-5-32-544:(OI)(CI)F" "\${AclIdentity}:(OI)(CI)M" /T /C /Q | Out-Null
    if (\$LASTEXITCODE -ne 0) {
        Write-Warning "icacls.exe konnte ACL auf storage\\ssl nicht vollständig setzen (Exit-Code: \$LASTEXITCODE)."
    }
}
if (Test-Path "\$BasePath\\var\\run") {
    & icacls.exe "\$BasePath\\var\\run" /grant "\${AclIdentity}:(OI)(CI)M" /T /C /Q | Out-Null
}

Restart-WebAppPool -Name \$AppPoolName -ErrorAction SilentlyContinue
Start-Website -Name \$SiteName -ErrorAction SilentlyContinue

Write-Host ""
Write-Host "{$iisDone}" -ForegroundColor Green
PS1;

        // 8. PowerShell-Skript für Windows Aufgabenplanung (serviceanker-windows-worker-tasks.ps1)
        $taskUser = ($customIdentity !== '') ? $customIdentity : 'NT AUTHORITY\NETWORK SERVICE';
        $psPhpCliPath = $this->escapePowerShellDoubleQuoted($phpCliPath);
        $psTaskUser   = $this->escapePowerShellDoubleQuoted($taskUser);

        $taskSynopsis = $isEnPs
            ? 'ServiceAnker - Register Background Workers in Windows Task Scheduler'
            : 'ServiceAnker - Registrierung der Hintergrund-Worker in der Windows-Aufgabenplanung (Task Scheduler)';
        $taskBanner = $isEnPs
            ? '  ServiceAnker - Windows Task Scheduler Setup            '
            : '  ServiceAnker - Windows Task Scheduler Einrichtung      ';
        $taskCycleDesc = $isEnPs
            ? 'ServiceAnker ITIL Background Worker (SLA, Mail, Webhooks, IRM, CMDB, SACM)'
            : 'ServiceAnker ITIL Hintergrund-Worker (SLA, Mail, Webhooks, IRM, CMDB, SACM)';
        $taskCycleOk = $isEnPs
            ? "[OK] Scheduled task '\$CycleTaskName' (1-minute interval) registered."
            : "[OK] Geplante Aufgabe '\$CycleTaskName' (1-Minuten-Intervall) registriert.";
        $taskGdprDesc = $isEnPs
            ? 'ServiceAnker Daily GDPR Pseudonymization & Retention Cleanup'
            : 'ServiceAnker Tägliche DSGVO-Pseudonymisierung & Aufbewahrungsbereinigung';
        $taskGdprOk = $isEnPs
            ? "[OK] Scheduled task '\$GdprTaskName' (daily at 02:30) registered."
            : "[OK] Geplante Aufgabe '\$GdprTaskName' (täglich 02:30 Uhr) registriert.";

        $windowsWorkerTasks = <<<PS1
#Requires -RunAsAdministrator
<#
.SYNOPSIS
    {$taskSynopsis}
.DESCRIPTION
    Erstellt zwei geplante Aufgaben (Scheduled Tasks):
    1. ServiceAnker-Worker-Cycle (jede Minute: SLA-Check, Mail-Ingest, Mail-Queue, Webhooks, IRM, CMDB, Verträge, SACM)
    2. ServiceAnker-GDPR-Cleanup (täglich um 02:30 Uhr: DSGVO-Bereinigung & Pseudonymisierung)

    Alternativ für den Betrieb als dauerhafter Windows-Dienst (z. B. via NSSM / WinSW):
    "{$psPhpCliPath}" "{$psWinBase}\\bin\\worker.php" daemon
#>
\$ErrorActionPreference = "Stop"

\$BasePath    = "{$psWinBase}"
\$PhpCliPath  = "{$psPhpCliPath}"
\$WorkerPath  = Join-Path \$BasePath "bin\\worker.php"
\$ServiceUser = "{$psTaskUser}"

Write-Host "=========================================================" -ForegroundColor Cyan
Write-Host "{$taskBanner}" -ForegroundColor Cyan
Write-Host "=========================================================" -ForegroundColor Cyan

# Schreibrechte für den Worker-Account auf storage\\ (inkl. storage\\locks\\ & storage\\logs\\) sicherstellen
New-Item -ItemType Directory -Path (Join-Path \$BasePath "storage\\locks") -Force | Out-Null
New-Item -ItemType Directory -Path (Join-Path \$BasePath "storage\\logs") -Force | Out-Null
& icacls.exe "\$BasePath" /grant "\${ServiceUser}:(OI)(CI)RX" /T /C /Q | Out-Null
& icacls.exe "\$BasePath\\storage" /grant "\${ServiceUser}:(OI)(CI)M" /T /C /Q | Out-Null

# 1. Minütlicher Worker-Zyklus (run-all)
\$CycleTaskName = "ServiceAnker-Worker-Cycle"
\$CycleAction   = New-ScheduledTaskAction -Execute \$PhpCliPath -Argument "`"\$WorkerPath`" run-all" -WorkingDirectory \$BasePath
\$CycleTrigger  = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 1) -RepetitionDuration ([TimeSpan]::MaxValue)
\$CycleSettings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 10)
\$Principal     = New-ScheduledTaskPrincipal -UserId \$ServiceUser -LogonType ServiceAccount -RunLevel Limited

Register-ScheduledTask -TaskName \$CycleTaskName -Action \$CycleAction -Trigger \$CycleTrigger -Settings \$CycleSettings -Principal \$Principal -Description "{$taskCycleDesc}" -Force | Out-Null
Write-Host "{$taskCycleOk}" -ForegroundColor Green

# 2. Nächtlicher DSGVO-Cleanup (gdpr:cleanup)
\$GdprTaskName = "ServiceAnker-GDPR-Cleanup"
\$GdprAction   = New-ScheduledTaskAction -Execute \$PhpCliPath -Argument "`"\$WorkerPath`" gdpr:cleanup" -WorkingDirectory \$BasePath
\$GdprTrigger  = New-ScheduledTaskTrigger -Daily -At "02:30"
Register-ScheduledTask -TaskName \$GdprTaskName -Action \$GdprAction -Trigger \$GdprTrigger -Settings \$CycleSettings -Principal \$Principal -Description "{$taskGdprDesc}" -Force | Out-Null
Write-Host "{$taskGdprOk}" -ForegroundColor Green
PS1;

        // 9. Gehärtete PHP-INI-Vorlage für Windows Server & IIS FastCGI (serviceanker-php-iis.ini)
        $phpWindowsIni = <<<INI
; ServiceAnker – Gehärtetes PHP-Profil für Windows Server & IIS FastCGI
; Kopiere diese Einstellungen in deine produktive php.ini oder binde sie im PHP-Verzeichnis ein.

date.timezone = UTC
expose_php = Off
display_errors = Off
html_errors = Off
log_errors = On
error_log = "{$winBase}\storage\logs\php_error.log"

; IIS FastCGI Pflicht- und Performance-Direktiven
cgi.force_redirect = 0
cgi.fix_pathinfo = 1
fastcgi.impersonate = 1
fastcgi.logging = 0

; Keine Remote-Includes / Remote-Dateizugriffe über PHP-Wrapper (cURL übernimmt Outbound-Calls)
allow_url_include = Off
allow_url_fopen = Off

; Shell-/Prozessfunktionen deaktivieren (Hinweis: für den CLI-Worker ggf. separate php-cli.ini ohne disable_functions=exec nutzen)
disable_functions = exec,passthru,shell_exec,system,proc_open,popen,show_source,highlight_file,dl

; Dateizugriffe auf Anwendung und Windows-Temp beschränken
open_basedir = "{$winBase};C:\Windows\Temp"

; Strikte Session-Sicherheit (secure-Flag setzt Session.php dynamisch bei HTTPS / Reverse Proxy)
session.use_strict_mode = 1
session.use_only_cookies = 1
session.use_trans_sid = 0
session.cookie_httponly = 1
session.cookie_samesite = Strict

; Ressourcen- und Upload-Limits (passend zu maxAllowedContentLength=26214400 in public/web.config)
max_execution_time = 30
max_input_time = 30
max_input_vars = 2000
memory_limit = 256M
file_uploads = On
upload_max_filesize = 20M
post_max_size = 25M
max_file_uploads = 10

; OPcache für Windows FastCGI
opcache.enable = 1
opcache.enable_cli = 0
opcache.memory_consumption = 128
opcache.interned_strings_buffer = 16
opcache.max_accelerated_files = 10000
opcache.validate_timestamps = 0

zend.assertions = -1
zend.exception_ignore_args = On
imap.enable_insecure_rsh = Off
INI;

        return new GeneratedConfigFilesDto(
            apacheVhost:             trim($apache) . PHP_EOL,
            nginxVhost:              trim($nginx) . PHP_EOL,
            systemdWorkerService:    trim($systemd) . PHP_EOL,
            cronConfig:              trim($cron) . PHP_EOL,
            logrotateConfig:         trim($logrotate) . PHP_EOL,
            iisWebConfig:            trim($iisWebConfig) . PHP_EOL,
            iisProvisioningScript:   trim($iisProvisioning) . PHP_EOL,
            windowsWorkerTaskScript: trim($windowsWorkerTasks) . PHP_EOL,
            phpWindowsIni:           trim($phpWindowsIni) . PHP_EOL,
        );
    }

    // =========================================================================
    // 3. Persistenz (.env, Konfigurationsdateien), DB-Initialisierung & Setup-Report
    // =========================================================================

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
            'serviceanker-apache.conf'               => $files->apacheVhost,
            'serviceanker-nginx.conf'                => $files->nginxVhost,
            'serviceanker-worker.service'            => $files->systemdWorkerService,
            'serviceanker-crontab.txt'               => $files->cronConfig,
            'serviceanker-logrotate.conf'            => $files->logrotateConfig,
            'serviceanker-web.config'                => $files->iisWebConfig,
            'serviceanker-iis-setup.ps1'             => $files->iisProvisioningScript,
            'serviceanker-windows-worker-tasks.ps1'  => $files->windowsWorkerTaskScript,
            'serviceanker-php-iis.ini'               => $files->phpWindowsIni,
        ];

        $writtenPaths = [];
        foreach ($outputs as $filename => $content) {
            if ($content === '') {
                continue;
            }
            $dest = $dir . '/' . $filename;
            if (is_dir($dir) && is_writable($dir)) {
                // Windows PowerShell 5.1 dekodiert .ps1-Dateien ohne UTF-8-BOM als ANSI (CP1252)
                $payload = (str_ends_with($filename, '.ps1') && !str_starts_with($content, "\xEF\xBB\xBF"))
                    ? "\xEF\xBB\xBF" . $content
                    : $content;
                @file_put_contents($dest, $payload);
            }
            $writtenPaths[$filename] = $dest;
        }

        return $writtenPaths;
    }

    /**
     * Schreibt oder aktualisiert die .env Datei atomar.
     *
     * @param BareMetalSetupConfigDto $config
     * @param string|null $appKey Optionaler fester APP_KEY (sonst Beibehaltung/Neugenerierung)
     * @param string|null $appLocale Optionale Initialsprache ('de' oder 'en'; Standard: $this->appLocale)
     * @return string Der generierte oder beibehaltene APP_KEY
     */
    public function writeEnvFile(BareMetalSetupConfigDto $config, ?string $appKey = null, ?string $appLocale = null): string
    {
        $envPath = $this->basePath . '/.env';
        $finalAppKey = $appKey;

        $rawLocale = $appLocale;
        if (($rawLocale === null || trim($rawLocale) === '') && property_exists($config, 'appLocale')) {
            $dtoLocale = $config->appLocale;
            if (is_string($dtoLocale) && trim($dtoLocale) !== '') {
                $rawLocale = $dtoLocale;
            }
        }
        $effectiveLocale = self::normalizeLocale($rawLocale ?? $this->appLocale);
        $this->appLocale = $effectiveLocale;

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
            'APP_ENV=' . $this->formatEnvValue($config->appEnv),
            'APP_URL=' . $this->formatEnvValue($config->appUrl),
            "APP_PORT={$config->appPort}",
            'APP_TIMEZONE=' . $this->formatEnvValue($config->appTimezone),
            'APP_DISPLAY_TIMEZONE=' . $this->formatEnvValue($config->appDisplayTimezone),
            'APP_LOCALE=' . $this->formatEnvValue($effectiveLocale),
            'APP_FALLBACK_LOCALE=de',
            'APP_KEY=' . $this->formatEnvValue($finalAppKey),
            '',
            '# Datenbank-Konfiguration',
            'DB_DRIVER=' . $this->formatEnvValue($config->dbDriver),
            'DB_HOST=' . $this->formatEnvValue($config->dbHost),
            "DB_PORT={$config->dbPort}",
            'DB_DATABASE=' . $this->formatEnvValue($config->dbDatabase),
            'DB_USERNAME=' . $this->formatEnvValue($config->dbUsername),
            'DB_PASSWORD=' . $this->formatEnvValue($config->dbPassword),
            'DB_TRUST_SERVER_CERTIFICATE=' . ($config->dbTrustServerCertificate ? 'true' : 'false'),
            'DB_ENCRYPT=' . ($config->dbEncrypt ? 'true' : 'false'),
            'DB_SSL_MODE=' . $this->formatEnvValue($config->dbSslMode),
            '',
            '# Worker & Hintergrund-Intervalle',
            'WORKER_INTERVAL_SECONDS=60',
            'AUTO_MIGRATE=false',
            'AUTO_SEED=false',
            'GDPR_RETENTION_DAYS=365',
        ];

        $content = implode(PHP_EOL, $lines) . PHP_EOL;

        $tmpFile = $envPath . '.tmp.' . bin2hex(random_bytes(6));
        // TOCTOU-Schutz (MED-16): Temp-Datei vor dem Schreiben von Secrets restriktiv mit 0600 anlegen
        $oldUmask = umask(0077);
        try {
            $fp = @fopen($tmpFile, 'xb');
            if ($fp === false) {
                throw new RuntimeException("Konnte temporäre .env-Datei nicht anlegen: {$tmpFile}");
            }
            @chmod($tmpFile, 0600);
            $written = fwrite($fp, $content);
            fflush($fp);
            fclose($fp);
            if ($written === false) {
                @unlink($tmpFile);
                throw new RuntimeException("Konnte .env-Inhalt nicht schreiben: {$tmpFile}");
            }
        } finally {
            umask($oldUmask);
        }
        if (!rename($tmpFile, $envPath)) {
            @unlink($tmpFile);
            throw new RuntimeException("Konnte .env-Datei nicht atomar schreiben: {$envPath}");
        }
        @chmod($envPath, 0600);

        return $finalAppKey;
    }

    /**
     * Initialisiert das Datenbankschema über cli/migrate.php und cli/seed.php.
     *
     * @param bool $withTestData Ob zusätzliche Testdaten (Test-User, Demo-Tickets, CMDB, IRM) eingespielt werden sollen
     * @param string|null $locale Optionale Zielsprache für das Seeding ('de' oder 'en'; Fallback: APP_LOCALE / $this->appLocale)
     * @return array{success: bool, message: string, output: string}
     */
    public function initializeDatabase(bool $withTestData = false, ?string $locale = null): array
    {
        $migrateScript = $this->basePath . '/cli/migrate.php';
        $seedScript    = $this->basePath . '/cli/seed.php';
        if (!file_exists($seedScript)) {
            $seedScript = $this->basePath . '/database/seeds/seed.php';
        }

        $resolvedLocale = $locale;
        if ($resolvedLocale === null || trim($resolvedLocale) === '') {
            $envLocale = \App\Core\Env::get('APP_LOCALE');
            $resolvedLocale = ($envLocale !== null && trim((string) $envLocale) !== '')
                ? (string) $envLocale
                : $this->appLocale;
        }
        $effectiveLocale = self::normalizeLocale($resolvedLocale);
        $isEn = ($effectiveLocale === 'en');

        if (!file_exists($migrateScript)) {
            return [
                'success' => false,
                'message' => $isEn
                    ? "Migration script not found: {$migrateScript}"
                    : "Migrations-Skript nicht gefunden: {$migrateScript}",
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
                'message' => $isEn
                    ? "Schema migration failed (Exit code {$exitCode})."
                    : "Fehler bei der Schema-Migration (Exit-Code {$exitCode}).",
                'output'  => $output,
            ];
        }

        // 2. Seeding ausführen (selektiv: Core vs. Testdaten + Initialsprache)
        if (file_exists($seedScript)) {
            $flag = $withTestData ? '--with-test-data' : '--core-only';
            $cmdSeed = escapeshellcmd($phpBin) . ' ' . escapeshellarg($seedScript)
                . ' ' . escapeshellarg($flag)
                . ' ' . escapeshellarg('--locale=' . $effectiveLocale)
                . ' 2>&1';
            $seedOutput = [];
            $seedExit = 0;
            exec($cmdSeed, $seedOutput, $seedExit);
            $output .= implode(PHP_EOL, $seedOutput) . PHP_EOL;

            if ($seedExit !== 0) {
                return [
                    'success' => false,
                    'message' => $isEn
                        ? "Failed to initialize standard roles/seeds (Exit code {$seedExit})."
                        : "Fehler beim Initialisieren der Standardrollen/Seeds (Exit-Code {$seedExit}).",
                    'output'  => $output,
                ];
            }
        }

        return [
            'success' => true,
            'message' => $isEn
                ? "Database initialized and migrated successfully (" . ($withTestData ? 'including demo/test data' : 'core only') . ", language: {$effectiveLocale})."
                : "Datenbank erfolgreich initialisiert und migriert (" . ($withTestData ? 'inkl. Testdaten' : 'nur Basis/Core') . ", Sprache: {$effectiveLocale}).",
            'output'  => $output,
        ];
    }

    /**
     * Erstellt einen strukturierten Installationsbericht für die Bereitstellung.
     *
     * @param array<string, string> $generatedFiles
     * @param array{success?: bool, message?: string, server_version?: ?string} $dbTest
     */
    public function createInstallationReport(
        BareMetalSetupConfigDto $config,
        string $deploymentType = 'bare-metal',
        ?BareMetalPreFlightResultDto $preflight = null,
        array $dbTest = [],
        array $generatedFiles = [],
        ?string $appKey = null
    ): \App\DTOs\InstallationReportDto {
        if ($preflight === null) {
            $preflight = $this->runPreFlightCheck($config->dbDriver);
        }

        $nowUtc = gmdate('Y-m-d H:i:s');

        // Migrationsdateien zählen
        $migrationDir = $this->basePath . '/database/migrations/' . $config->dbDriver;
        if (!is_dir($migrationDir)) {
            $migrationDir = $this->basePath . '/database/migrations';
        }
        $migrationsCount = count(glob($migrationDir . '/*.sql') ?: []);

        // System-Info
        $systemInfo = [
            'php_version'    => PHP_VERSION,
            'php_sapi'       => PHP_SAPI,
            'os'             => php_uname('s') . ' ' . php_uname('r') . ' (' . php_uname('m') . ')',
            'webserver_type' => $config->webServerType,
            'timezone'       => $config->appTimezone,
            'display_tz'     => $config->appDisplayTimezone,
            'locale'         => $this->appLocale,
            'extensions'     => $preflight->extensions,
        ];

        // DB-Info
        $dbInfo = [
            'driver'           => $config->dbDriver,
            'host'             => $config->dbHost,
            'port'             => $config->dbPort,
            'database'         => $config->dbDatabase,
            'username'         => $config->dbUsername,
            'connected'        => $dbTest['success'] ?? false,
            'server_version'   => $dbTest['server_version'] ?? null,
            'migrations_count' => $migrationsCount,
        ];

        // Sicherheitsprüfung
        $keyToMask = $appKey;
        if (empty($keyToMask) && is_file($this->basePath . '/.env') && is_readable($this->basePath . '/.env')) {
            $envContent = (string) (@file_get_contents($this->basePath . '/.env') ?: '');
            if (preg_match('/^APP_KEY=([a-f0-9]{32,128})$/m', $envContent, $m)) {
                $keyToMask = $m[1];
            }
        }

        $appKeySet = !empty($keyToMask);
        // SA-M21: Keine Klartext-Hex-Fragmente des APP_KEY im Installationsbericht preisgeben
        $maskedKey = $appKeySet ? '[configured]' : null;

        $securityCheck = [
            'app_key_set'    => $appKeySet,
            'app_key_masked' => $maskedKey,
            'debug_enabled'  => $config->appEnv !== 'production',
        ];

        // Nächste Schritte
        $isEnReport = ($this->appLocale === 'en');
        $nextSteps = [];
        if ($config->webServerType === 'iis' || $deploymentType === 'windows-iis') {
            $winBase = str_replace('/', '\\', $this->basePath);
            $nextSteps[] = $isEnReport
                ? "1. Configure IIS 10+ & PHP-FastCGI via PowerShell (as Administrator):"
                : "1. IIS 10+ & PHP-FastCGI per PowerShell (als Administrator) einrichten:";
            $nextSteps[] = "   powershell.exe -ExecutionPolicy Bypass -File \"{$winBase}\\storage\\install\\serviceanker-iis-setup.ps1\"";
            $nextSteps[] = $isEnReport
                ? "2. Register background workers in Windows Task Scheduler:"
                : "2. Hintergrund-Worker in der Windows-Aufgabenplanung registrieren:";
            $nextSteps[] = "   powershell.exe -ExecutionPolicy Bypass -File \"{$winBase}\\storage\\install\\serviceanker-windows-worker-tasks.ps1\"";
            $nextSteps[] = $isEnReport
                ? "3. Review hardened PHP profile and apply to php.ini:"
                : "3. PHP-Härtungsprofil prüfen und in php.ini übernehmen:";
            $nextSteps[] = "   {$winBase}\\storage\\install\\serviceanker-php-iis.ini";
        } elseif ($deploymentType === 'bare-metal') {
            $nextSteps[] = $isEnReport ? "1. Configure web server (VirtualHost):" : "1. Webserver konfigurieren (VirtualHost):";
            $nextSteps[] = "   Apache: sudo cp {$this->basePath}/storage/install/serviceanker-apache.conf /etc/apache2/sites-available/serviceanker.conf && sudo a2ensite serviceanker.conf && sudo systemctl reload apache2";
            $nextSteps[] = "   Nginx:  sudo cp {$this->basePath}/storage/install/serviceanker-nginx.conf /etc/nginx/sites-available/serviceanker.conf && sudo ln -s /etc/nginx/sites-available/serviceanker.conf /etc/nginx/sites-enabled/ && sudo systemctl reload nginx";
            $nextSteps[] = "   IIS:    powershell.exe -ExecutionPolicy Bypass -File \"{$this->basePath}/storage/install/serviceanker-iis-setup.ps1\"";
            $nextSteps[] = $isEnReport ? "2. Enable background workers:" : "2. Hintergrund-Worker aktivieren:";
            $nextSteps[] = "   Linux (Systemd): sudo cp {$this->basePath}/storage/install/serviceanker-worker.service /etc/systemd/system/ && sudo systemctl daemon-reload && sudo systemctl enable --now serviceanker-worker.service";
            $nextSteps[] = "   Windows (Tasks): powershell.exe -ExecutionPolicy Bypass -File \"{$this->basePath}/storage/install/serviceanker-windows-worker-tasks.ps1\"";
        } else {
            $nextSteps[] = $isEnReport ? "1. Verify container status via `docker compose ps`." : "1. Container-Status prüfen via `docker compose ps`.";
            $nextSteps[] = $isEnReport ? "2. Inspect logs via `docker compose logs -f app worker`." : "2. Logs einsehen via `docker compose logs -f app worker`.";
        }

        $status = ($preflight->isReady && ($dbTest['success'] ?? true)) ? 'success' : 'warning';

        return new \App\DTOs\InstallationReportDto(
            generatedAtUtc:     $nowUtc,
            deploymentType:     $deploymentType,
            appUrl:             $config->appUrl,
            appEnv:             $config->appEnv,
            systemInfo:         $systemInfo,
            databaseInfo:       $dbInfo,
            storagePermissions: $preflight->writableDirectories,
            generatedFiles:     $generatedFiles,
            securityCheck:      $securityCheck,
            nextSteps:          $nextSteps,
            status:             $status,
        );
    }

    /**
     * Schreibt den Installationsbericht als JSON und Markdown.
     *
     * @return array{json_path: string, markdown_path: string, archive_json_path: string, archive_markdown_path: string}
     */
    public function writeInstallationReport(
        \App\DTOs\InstallationReportDto $report,
        ?string $targetDir = null
    ): array {
        $installDir = $targetDir ?? ($this->basePath . '/storage/install');
        $logsDir    = $this->basePath . '/storage/logs';

        if (!is_dir($installDir)) {
            @mkdir($installDir, 0750, true);
        }
        if (!is_dir($logsDir)) {
            @mkdir($logsDir, 0750, true);
        }

        $jsonContent = json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        $mdContent   = $report->toMarkdown();

        // 1. Primäre Ausgabedateien in storage/install/ (SA-M21: restriktive 0640-Rechte)
        $jsonPath = $installDir . '/installation_report.json';
        $mdPath   = $installDir . '/installation_report.md';
        $oldUmask = umask(0027);
        try {
            if (is_dir($installDir) && is_writable($installDir)) {
                @file_put_contents($jsonPath, $jsonContent);
                @chmod($jsonPath, 0640);
                @file_put_contents($mdPath, $mdContent);
                @chmod($mdPath, 0640);
            }

            // 2. Historisiertes Archiv in storage/logs/
            $ts = gmdate('Ymd_His');
            $archJsonPath = $logsDir . "/installation_report_{$ts}.json";
            $archMdPath   = $logsDir . "/installation_report_{$ts}.md";
            if (is_dir($logsDir) && is_writable($logsDir)) {
                @file_put_contents($archJsonPath, $jsonContent);
                @chmod($archJsonPath, 0640);
                @file_put_contents($archMdPath, $mdContent);
                @chmod($archMdPath, 0640);
            }
        } finally {
            umask($oldUmask);
        }

        return [
            'json_path'             => $jsonPath,
            'markdown_path'         => $mdPath,
            'archive_json_path'     => $archJsonPath,
            'archive_markdown_path' => $archMdPath,
        ];
    }

    /**
     * Bereinigt einzeilige Konfigurationswerte von Zeilenumbrüchen und Steuerzeichen
     * zur Absicherung generierter Webserver-/Systemd-/PowerShell-Templates.
     */
    private function sanitizeConfigScalar(string $value): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', $value));
    }

    /**
     * Bereinigt Dateisystempfade gegen Nginx-/Apache-/Shell-/Cron-Direktiven-Injection (MED-16).
     */
    private function sanitizePathScalar(string $value): string
    {
        $clean = $this->sanitizeConfigScalar($value);
        return trim((string) preg_replace('/[;{}\'"`$<>|&*?!]/', '', $clean));
    }

    /**
     * Bereinigt Linux-/Unix-Pfade strikt (ohne Leerzeichen oder Shell-/Nginx-Trennzeichen, MED-16).
     */
    private function sanitizeUnixPathScalar(string $value): string
    {
        $clean = $this->sanitizePathScalar($value);
        return (string) preg_replace('/\s+/', '', $clean);
    }

    /**
     * Bereinigt Linux-Systembenutzernamen für Systemd/Cron/Logrotate (MED-16).
     */
    private function sanitizeUnixAccountScalar(string $value): string
    {
        $clean = $this->sanitizeConfigScalar($value);
        $filtered = (string) preg_replace('/[^a-zA-Z0-9._\-]/', '', $clean);
        return $filtered !== '' ? $filtered : 'www-data';
    }

    /**
     * Bereinigt Hostnamen/ServerName-Werte für Webserver-Konfigurationen (MED-16).
     */
    private function sanitizeHostScalar(string $value): string
    {
        $clean = $this->sanitizeConfigScalar($value);
        $filtered = (string) preg_replace('/[^a-zA-Z0-9._:\-\[\]]/', '', $clean);
        return $filtered !== '' ? $filtered : 'localhost';
    }

    /**
     * Bereinigt Dienstkonto-Namen (Linux-User oder Windows-Identität wie "NT AUTHORITY\NETWORK SERVICE", MED-16).
     */
    private function sanitizeAccountScalar(string $value): string
    {
        $clean = $this->sanitizeConfigScalar($value);
        $filtered = trim((string) preg_replace('/[^a-zA-Z0-9._\-\\\\ ]/', '', $clean));
        return $filtered !== '' ? $filtered : 'www-data';
    }

    /**
     * Bereinigt Site-Bezeichner (z. B. IIS-Site-Name, MED-16).
     */
    private function sanitizeIdentifierScalar(string $value): string
    {
        $clean = $this->sanitizeConfigScalar($value);
        $filtered = trim((string) preg_replace('/[^a-zA-Z0-9._\- ]/', '', $clean));
        return $filtered !== '' ? $filtered : 'ServiceAnker';
    }

    /**
     * Bereinigt Zertifikat-Thumbprints (ausschließlich Hex-Zeichen, MED-16).
     */
    private function sanitizeHexScalar(string $value): string
    {
        return strtoupper((string) preg_replace('/[^a-fA-F0-9]/', '', $value));
    }

    /**
     * Escapet PowerShell-Steuerzeichen für doppelt zitierte Variablenzuweisungen ("...").
     */
    private function escapePowerShellDoubleQuoted(string $value): string
    {
        $clean = $this->sanitizeConfigScalar($value);
        return str_replace(['`', '$', '"'], ['``', '`$', '`"'], $clean);
    }

    /**
     * Formatiert einen .env-Wert ohne Steuerzeichen und mit sicherem Quoting bei Sonderzeichen.
     */
    private function formatEnvValue(string $value): string
    {
        $clean = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\r\n]/', '', $value);
        if ($clean === '') {
            return '';
        }
        if (preg_match('/[\s#"\'=$\\\\]/', $clean) === 1) {
            if (!str_contains($clean, "'")) {
                return "'" . $clean . "'";
            }
            return '"' . str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $clean) . '"';
        }
        return $clean;
    }
}
