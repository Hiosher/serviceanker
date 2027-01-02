<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AppVersion;
use App\Core\Database;
use App\Core\DemoMode;
use App\Core\Env;
use PDO;
use Throwable;

/**
 * Service für Diagnose, Komponenten-Übersicht und Lifecycle-Monitoring (F-096, F-098).
 *
 * Analysiert PHP-Runtime, Datenbank, vollständige `storage/`-Schreibrechte (inkl. On-Demand-Pfade
 * ohne GET-Seiteneffekte), Read-Only-Code-/Konfigurationsschutz (`docs/hardening.md`),
 * Log-Volumen, Hintergrund-Worker und EOL-Stände.
 *
 * Sicherheits-Invarianten:
 * - Fail-Closed-Umgebungserkennung: Nur explizite Dev-/Test-Modi (`local`, `dev`, `development`, `testing`)
 *   dämpfen beschreibbare Code-Pfade als Entwicklungshinweis; alle anderen Umgebungen warnen produktiv.
 * - Im öffentlichen Demo-Modus (`DemoMode::isEnabled()`) wird die Host-Code-Berechtigungsprüfung
 *   serverseitig maskiert, um Infrastruktur-Fingerprinting auf Shared-Hosting-Instanzen zu vermeiden.
 */
final class SystemHealthService
{
    /** @var list<string> Explizite Dev-/Test-Positivliste analog zu Crypto, Database & Dockerfile */
    private const DEV_ENVIRONMENTS = ['local', 'dev', 'development', 'testing'];

    private string $basePath;

    public function __construct(
        private ?PDO $pdo = null,
        ?string $basePath = null,
        private ?string $appEnvOverride = null,
        private ?bool $demoModeOverride = null,
        private ?SystemUpdateCheckService $updateCheckService = null,
    ) {
        $this->basePath = $basePath ?? dirname(__DIR__, 2);
    }

    // =========================================================================
    // 1. GESAMTSTATUS, PHP-RUNTIME & EXTENSION-PRÜFUNG
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    public function getSystemHealth(?string $serverSoftware = null): array
    {
        $phpInfo        = $this->getPhpRuntimeInfo();
        $extensionsInfo = $this->getExtensionsInfo();
        $opcacheInfo    = $this->getOpcacheInfo();
        $databaseInfo   = $this->getDatabaseInfo();
        $storageInfo    = $this->getStorageInfo();
        $workersInfo    = $this->getWorkersInfo();
        $queuesInfo     = $this->getQueuesInfo();
        $updatesInfo    = $this->resolveUpdateCheckService()->getStatusSnapshot($databaseInfo)->toArray();

        $warningsCount = 0;
        $dangerCount   = 0;

        $checkStatus = function (string $status) use (&$warningsCount, &$dangerCount): void {
            if ($status === 'danger') {
                $dangerCount++;
            } elseif ($status === 'warning') {
                $warningsCount++;
            }
        };

        $checkStatus($phpInfo['status']);
        $checkStatus($databaseInfo['status']);
        $checkStatus($storageInfo['status']);
        $warningsCount += (int) ($updatesInfo['rebuild_required_count'] ?? 0);
        foreach ($extensionsInfo['items'] as $ext) {
            if ($ext['required'] && !$ext['loaded']) {
                $dangerCount++;
            }
        }

        $overallStatus = 'ok';
        $overallLabel  = 'Alle Komponenten aktuell & betriebsbereit';

        if ($dangerCount > 0) {
            $overallStatus = 'danger';
            $overallLabel  = "Kritischer Handlungsbedarf ({$dangerCount} Problem" . ($dangerCount > 1 ? 'e' : '') . ' erkannt)';
        } elseif ($warningsCount > 0) {
            $overallStatus = 'warning';
            $overallLabel  = "Hinweise oder Updates empfohlen ({$warningsCount} Meldung" . ($warningsCount > 1 ? 'en' : '') . ')';
        }

        $actionItems = $this->buildActionItems($phpInfo, $extensionsInfo, $databaseInfo, $storageInfo, $updatesInfo);

        return [
            'app_version'    => AppVersion::current($this->basePath),
            'overall_status' => $overallStatus,
            'overall_label'  => $overallLabel,
            'warnings_count' => $warningsCount,
            'danger_count'   => $dangerCount,
            'action_items'   => $actionItems,
            'php'            => $phpInfo,
            'extensions'     => $extensionsInfo,
            'opcache'        => $opcacheInfo,
            'database'       => $databaseInfo,
            'storage'        => $storageInfo,
            'workers'        => $workersInfo,
            'queues'         => $queuesInfo,
            'updates'        => $updatesInfo,
            'webserver'      => $this->isDemoModeEnabled()
                ? 'Demo-Webserver (verborgen)'
                : (($serverSoftware !== null && trim($serverSoftware) !== '')
                    ? trim($serverSoftware)
                    : 'Apache / PHP SAPI (' . PHP_SAPI . ')'),
            'checked_at'     => gmdate('d.m.Y H:i:s') . ' UTC',
        ];
    }

    /**
     * Erzeugt konkrete, umgebungsspezifische Handlungsschritte für erkannte Diagnose-Probleme.
     *
     * @param array<string, mixed> $phpInfo
     * @param array<string, mixed> $extensionsInfo
     * @param array<string, mixed> $databaseInfo
     * @param array<string, mixed> $storageInfo
     * @return list<array{
     *     severity: 'danger'|'warning',
     *     category: string,
     *     title: string,
     *     summary: string,
     *     steps: list<array{label: string, command: ?string, note: string}>
     * }>
     */
    public function buildActionItems(
        array $phpInfo,
        array $extensionsInfo,
        array $databaseInfo,
        array $storageInfo,
        ?array $updatesInfo = null
    ): array {
        $items = [];

        // 1. Dateisystem-Schreibrechte (storage/)
        $unwritablePaths = is_array($storageInfo['unwritable_paths'] ?? null) ? $storageInfo['unwritable_paths'] : [];
        if ($unwritablePaths !== []) {
            $pathList = implode(', ', array_map(static fn(string $p): string => $p . '/', $unwritablePaths));
            $items[] = [
                'severity' => 'danger',
                'category' => 'Dateisystem & Speicherplatz',
                'title'    => 'Fehlende Schreibrechte im Verzeichnis storage/',
                'summary'  => "Betroffene Pfade: {$pathList}. Ohne Schreibrechte schlagen u. a. der Wartungsmodus (/storage/maintenance.flag), Datei-Uploads, Logs, Exporte und Worker-Locks fehl.",
                'steps'    => [
                    [
                        'label'   => 'Docker mit Host-Bind-Mount (Linux-Host)',
                        'command' => 'sudo chown -R 33:33 storage && sudo chmod -R 775 storage',
                        'note'    => 'UID/GID 33 entspricht dem Benutzer www-data im ServiceAnker-Container. Anschließend die Seite neu laden.',
                    ],
                    [
                        'label'   => 'Linux Bare-Metal (Apache / PHP-FPM)',
                        'command' => 'sudo chown -R www-data:www-data storage && sudo chmod -R 775 storage',
                        'note'    => 'Falls der Webserver unter einem anderen Benutzer läuft (z. B. apache oder nginx), diesen entsprechend einsetzen.',
                    ],
                    [
                        'label'   => 'Windows Server (IIS / PowerShell als Administrator)',
                        'command' => 'icacls storage /grant "IIS_IUSRS:(OI)(CI)M" /T',
                        'note'    => 'Gewährt dem IIS-Anwendungspool Änderungs- und Schreibrechte für storage und alle Unterverzeichnisse.',
                    ],
                ],
            ];
        }

        // 1b. Dateisystem-Härtung: schreibbare Code- oder Konfigurationspfade im Produktivbetrieb (F-098)
        $writableProtectedPaths = is_array($storageInfo['writable_protected_paths'] ?? null)
            ? $storageInfo['writable_protected_paths']
            : [];
        $hardeningStatus = (string) ($storageInfo['hardening_status'] ?? 'ok');
        if ($hardeningStatus === 'warning' && $writableProtectedPaths !== []) {
            $protectedList = implode(', ', array_map(
                static fn(string $p): string => $p === '.' ? './' : $p,
                $writableProtectedPaths
            ));
            $items[] = [
                'severity' => 'warning',
                'category' => 'Dateisystem & Speicherplatz',
                'title'    => 'Code- oder Konfigurationspfade sind für den Webserver beschreibbar',
                'summary'  => "Betroffene Pfade: {$protectedList}. Im Produktivbetrieb darf der Webserver-Prozess ausschließlich unter storage/ schreiben; Schreibrechte auf Anwendungs-Code, CLI-Skripten, Sprachpaketen oder .env erhöhen das Risiko von Webshell-Persistenz und Rechteausweitungen.",
                'steps'    => [
                    [
                        'label'   => 'Docker-Produktivbetrieb (unveränderbares Image & read_only)',
                        'command' => 'docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build',
                        'note'    => 'Betreibt den Container ohne Host-Bind-Mount mit read_only: true und beschreibbarem app_storage-Volume (statt ./:/var/www/html).',
                    ],
                    [
                        'label'   => 'Linux Bare-Metal (Apache / Nginx / PHP-FPM)',
                        'command' => 'sudo chown -R root:www-data . && sudo chmod -R u=rwX,g=rX,o= . && sudo chown -R www-data:www-data storage && sudo chmod -R 770 storage && sudo chmod 700 storage/ssl',
                        'note'    => 'Entzieht dem Webserver-Benutzer Schreibrechte auf Code und Konfiguration; .env zusätzlich mit chmod 600 schützen (Änderungen erfolgen dann ausschließlich über den Host-Admin).',
                    ],
                    [
                        'label'   => 'Windows Server (IIS / PowerShell als Administrator)',
                        'command' => 'icacls . /grant "IIS_IUSRS:(OI)(CI)RX" /T && icacls storage /grant "IIS_IUSRS:(OI)(CI)M" /T',
                        'note'    => 'Gewährt dem IIS-Anwendungspool (bzw. IIS AppPool\\<SiteName>) nur Lese-/Ausführrechte (RX) auf Code-Verzeichnisse und Änderungsrechte (M) ausschließlich auf storage\\.',
                    ],
                ],
            ];
        }

        // 2. Knapper Speicherplatz
        $diskStatus = (string) ($storageInfo['disk_status'] ?? 'ok');
        if ($diskStatus === 'danger' || $diskStatus === 'warning') {
            $freeHuman = (string) ($storageInfo['disk_free_human'] ?? '–');
            $usedPct   = (string) ($storageInfo['disk_used_percent'] ?? '0');
            $items[] = [
                'severity' => $diskStatus,
                'category' => 'Dateisystem & Speicherplatz',
                'title'    => $diskStatus === 'danger' ? 'Kritisch wenig freier Speicherplatz' : 'Speicherplatz wird knapp',
                'summary'  => "Aktuell sind {$usedPct}% belegt (nur noch {$freeHuman} frei). Bei vollem Datenträger brechen Datenbank-Schreibvorgänge, Uploads und Protokolle ab.",
                'steps'    => [
                    [
                        'label'   => 'Speicherbelegung unter storage/ analysieren',
                        'command' => 'du -sh storage/*',
                        'note'    => 'Prüfe insbesondere alte Exporte (storage/exports/) und große Logdateien (storage/logs/) und erweitere bei Bedarf das Volume.',
                    ],
                ],
            ];
        }

        // 2b. Stark angewachsene Logdateien unter storage/logs/ (F-096 / F-128)
        $logsStatus = (string) ($storageInfo['logs_status'] ?? 'ok');
        if ($logsStatus === 'danger' || $logsStatus === 'warning') {
            $logsHuman   = (string) ($storageInfo['logs_total_human'] ?? '–');
            $largestFile = (string) ($storageInfo['logs_largest_file'] ?? 'php_error.log');
            $largestSize = (string) ($storageInfo['logs_largest_human'] ?? '–');
            $logSteps = [];
            if (!$this->isDemoModeEnabled()) {
                $logSteps[] = [
                    'label'        => 'System-Logs direkt in der Web-GUI prüfen & rotieren',
                    'command'      => null,
                    'note'         => 'Öffne den Tab „System-Logs“, um wiederkehrende Fehler direkt im Browser zu analysieren oder die Log-Rotation per Klick anzustoßen.',
                    'action_url'   => '/admin/settings/system?tab=logs&file=' . rawurlencode($largestFile),
                    'action_label' => 'System-Logs öffnen',
                ];
            }
            $logSteps[] = [
                'label'   => 'Log-Rotation sofort manuell via CLI anstoßen',
                'command' => 'php bin/worker.php logs:rotate --force',
                'note'    => 'Rotiert und komprimiert aktive *.log-Dateien unter storage/logs/ ohne Neustart von Apache/PHP (copytruncate).',
            ];
            $logSteps[] = [
                'label'   => 'Docker-Worker-Status & Grenzwerte prüfen',
                'command' => 'docker compose ps worker && docker compose logs --tail=50 worker',
                'note'    => 'Stelle sicher, dass der Worker-Dienst läuft und LOG_MAX_SIZE_MB / LOG_MAX_FILES in .env passend konfiguriert sind.',
            ];
            $items[] = [
                'severity' => $logsStatus,
                'category' => 'Dateisystem & Speicherplatz',
                'title'    => $logsStatus === 'danger'
                    ? 'Protokollverzeichnis storage/logs/ kritisch groß'
                    : 'Ungewöhnlich große Protokolldateien unter storage/logs/',
                'summary'  => "Aktuelle Log-Belegung: {$logsHuman} (größte aktive Datei: {$largestFile} mit {$largestSize}). Prüfe wiederkehrende Fehlermeldungen sowie den Hintergrund-Worker für die automatische Log-Rotation.",
                'steps'    => $logSteps,
            ];
        }

        // 3. Fehlende Pflicht-PHP-Erweiterungen
        $missingExtensions = [];
        foreach ($extensionsInfo['items'] ?? [] as $ext) {
            if (!empty($ext['required']) && empty($ext['loaded'])) {
                $missingExtensions[] = (string) $ext['name'];
            }
        }
        if ($missingExtensions !== []) {
            $extList = implode(', ', $missingExtensions);
            $items[] = [
                'severity' => 'danger',
                'category' => 'PHP-Erweiterungen',
                'title'    => 'Erforderliche PHP-Erweiterungen fehlen',
                'summary'  => "Folgende Pflicht-Module sind nicht geladen: {$extList}.",
                'steps'    => [
                    [
                        'label'   => 'Docker-Betrieb',
                        'command' => 'docker compose build --no-cache app worker && docker compose up -d',
                        'note'    => 'Stellt sicher, dass das offizielle ServiceAnker-Image mit allen vorkonfigurierten PHP-Erweiterungen aktiv ist.',
                    ],
                    [
                        'label'   => 'Linux / Windows (Bare-Metal)',
                        'command' => null,
                        'note'    => "Installiere bzw. aktiviere die fehlenden Module ({$extList}) in der php.ini und starte anschließend Apache, PHP-FPM oder IIS neu.",
                    ],
                ],
            ];
        }

        // 4. Datenbank-Verbindung oder ausstehende Migrationen
        if (array_key_exists('connected', $databaseInfo) && empty($databaseInfo['connected'])) {
            $items[] = [
                'severity' => 'danger',
                'category' => 'Datenbank',
                'title'    => 'Keine Datenbankverbindung möglich',
                'summary'  => (string) ($databaseInfo['recommendation'] ?? 'Die konfigurierte Datenbank ist derzeit nicht erreichbar.'),
                'steps'    => [
                    [
                        'label'   => 'Konfiguration & Dienststatus prüfen',
                        'command' => 'docker compose ps',
                        'note'    => 'Prüfe DB_DRIVER, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME und DB_PASSWORD in der .env sowie die Netzwerk-/Firewall-Erreichbarkeit.',
                    ],
                ],
            ];
        } else {
            $pendingMigrations = (int) ($databaseInfo['pending_migrations'] ?? 0);
            if ($pendingMigrations > 0) {
                $items[] = [
                    'severity' => 'warning',
                    'category' => 'Datenbank',
                    'title'    => "{$pendingMigrations} Datenbank-Migration" . ($pendingMigrations > 1 ? 'en' : '') . ' ausstehend',
                    'summary'  => 'Das Datenbankschema ist nicht auf dem neuesten Stand. Fehlende Tabellen oder Spalten können zu Laufzeitfehlern führen.',
                    'steps'    => [
                        [
                            'label'   => 'Docker-Betrieb',
                            'command' => 'docker compose exec app php cli/migrate.php',
                            'note'    => 'Führt alle ausstehenden SQL-Migrationen idempotent im laufenden App-Container aus.',
                        ],
                        [
                            'label'   => 'Bare-Metal / Direkte CLI',
                            'command' => 'php cli/migrate.php',
                            'note'    => 'Vorab empfiehlt sich ein Datenbank-Backup sowie die Aktivierung des Wartungsmodus.',
                        ],
                    ],
                ];
            }

            $dbStatus = (string) ($databaseInfo['status'] ?? 'ok');
            if (($dbStatus === 'danger' || $dbStatus === 'warning') && $pendingMigrations === 0 && !empty($databaseInfo['recommendation'])) {
                $items[] = [
                    'severity' => $dbStatus,
                    'category' => 'Datenbank',
                    'title'    => 'Datenbank-Version prüfen (' . (string) ($databaseInfo['status_label'] ?? 'Lifecycle') . ')',
                    'summary'  => (string) $databaseInfo['recommendation'],
                    'steps'    => [
                        [
                            'label'   => 'Upgrade vorbereiten',
                            'command' => null,
                            'note'    => 'Erstelle ein vollständiges Backup, aktiviere den Wartungsmodus im Tab „Wartungsmodus“ und plane ein Upgrade auf eine unterstützte LTS-Version.',
                        ],
                    ],
                ];
            }
        }

        // 5. PHP-Lifecycle (EOL / Supportende)
        $phpStatus = (string) ($phpInfo['status'] ?? 'ok');
        if (($phpStatus === 'danger' || $phpStatus === 'warning') && !empty($phpInfo['recommendation'])) {
            $items[] = [
                'severity' => $phpStatus,
                'category' => 'PHP Runtime',
                'title'    => 'PHP-Version aktualisieren (' . (string) ($phpInfo['branch'] ?? PHP_VERSION) . ')',
                'summary'  => (string) $phpInfo['recommendation'],
                'steps'    => [
                    [
                        'label'   => 'Runtime-Upgrade durchführen',
                        'command' => null,
                        'note'    => 'Aktualisiere das Basis-Image (php:8.4-apache-bookworm) bzw. die lokale PHP-Installation auf PHP 8.4 oder neuer.',
                    ],
                ],
            ];
        }

        // 6. Lokaler Docker-Container-Drift (laufender Container veraltet gegenüber Dockerfile / docker-compose.yml, F-137)
        if (is_array($updatesInfo) && !empty($updatesInfo['is_docker'])) {
            $driftComponents = array_values(array_filter(
                is_array($updatesInfo['components'] ?? null) ? $updatesInfo['components'] : [],
                static fn($c): bool => is_array($c) && ($c['status'] ?? '') === 'rebuild_required'
            ));

            if ($driftComponents !== []) {
                $driftLabels = [];
                $driftSteps = [];
                $seenCmds = [];
                foreach ($driftComponents as $comp) {
                    $label = (string) ($comp['label'] ?? '');
                    $runVer = (string) ($comp['running_version'] ?? '–');
                    $pinVer = (string) ($comp['pinned_version'] ?? '–');
                    $driftLabels[] = "{$label} ({$runVer} -> {$pinVer})";

                    $cmd = is_string($comp['update_command'] ?? null) ? $comp['update_command'] : null;
                    if ($cmd !== null && $cmd !== '' && !isset($seenCmds[$cmd])) {
                        $seenCmds[$cmd] = true;
                        $driftSteps[] = [
                            'label'   => $label,
                            'command' => $cmd,
                            'note'    => (string) ($comp['note'] ?? ''),
                        ];
                    }
                }

                $items[] = [
                    'severity' => 'warning',
                    'category' => 'Container & Updates',
                    'title'    => 'Docker-Container läuft auf einer älteren Image-Version als konfiguriert',
                    'summary'  => 'Betroffene Komponenten: ' . implode(', ', $driftLabels) . '. Das lokale Dockerfile bzw. die docker-compose.yml sieht bereits neuere gepinnte Basis-Images vor – ein Container-Neubau bzw. Image-Pull ist erforderlich.',
                    'steps'    => $driftSteps,
                ];
            }
        }

        return $items;
    }

    /**
     * @return array{
     *     version: string,
     *     branch: string,
     *     sapi: string,
     *     memory_limit: string,
     *     max_execution_time: string,
     *     timezone: string,
     *     status: 'ok'|'warning'|'danger',
     *     status_label: string,
     *     active_support_until: ?string,
     *     security_support_until: ?string,
     *     recommendation: ?string
     * }
     */
    public function getPhpRuntimeInfo(): array
    {
        $version = PHP_VERSION;
        $lifecycle = $this->evaluatePhpLifecycle($version);

        return array_merge([
            'version'            => $version,
            'branch'             => $lifecycle['branch'],
            'sapi'               => PHP_SAPI,
            'memory_limit'       => ini_get('memory_limit') ?: 'N/A',
            'max_execution_time' => (ini_get('max_execution_time') ?: '0') . 's',
            'timezone'           => date_default_timezone_get(),
        ], $lifecycle);
    }

    /**
     * @return array{
     *     branch: string,
     *     status: 'ok'|'warning'|'danger',
     *     status_label: string,
     *     active_support_until: ?string,
     *     security_support_until: ?string,
     *     recommendation: ?string
     * }
     */
    public function evaluatePhpLifecycle(string $version): array
    {
        preg_match('/^(\d+\.\d+)/', $version, $matches);
        $branch = $matches[1] ?? $version;

        $matrix = [
            '8.0' => ['active' => '26.11.2022', 'security' => '26.11.2023', 'status' => 'danger',  'label' => 'End of Life (Sicherheitsrisiko)'],
            '8.1' => ['active' => '25.11.2023', 'security' => '31.12.2024', 'status' => 'danger',  'label' => 'End of Life (Sicherheitsrisiko)'],
            '8.2' => ['active' => '08.12.2024', 'security' => '31.12.2025', 'status' => 'danger',  'label' => 'End of Life (Sicherheitsrisiko)'],
            '8.3' => ['active' => '23.11.2025', 'security' => '31.12.2026', 'status' => 'warning', 'label' => 'Nur Sicherheitsupdates (Upgrade empfohlen)'],
            '8.4' => ['active' => '31.12.2026', 'security' => '31.12.2027', 'status' => 'ok',      'label' => 'Aktiv unterstützt (Aktueller Standard)'],
            '8.5' => ['active' => '31.12.2027', 'security' => '31.12.2028', 'status' => 'ok',      'label' => 'Aktiv unterstützt'],
        ];

        if (isset($matrix[$branch])) {
            $info = $matrix[$branch];
            $recommendation = null;
            if ($info['status'] === 'danger') {
                $recommendation = "PHP {$branch} wird vom PHP-Projekt nicht mehr mit Sicherheitsupdates versorgt. Ein Upgrade auf PHP 8.4 oder neuer ist dringend angeraten.";
            } elseif ($info['status'] === 'warning') {
                $recommendation = "PHP {$branch} erhält nur noch Sicherheitskorrekturen. Ein Upgrade auf PHP 8.4 wird empfohlen.";
            }

            return [
                'branch'                 => $branch,
                'status'                 => $info['status'],
                'status_label'           => $info['label'],
                'active_support_until'   => $info['active'],
                'security_support_until' => $info['security'],
                'recommendation'         => $recommendation,
            ];
        }

        if (version_compare($branch, '8.4', '>=')) {
            return [
                'branch'                 => $branch,
                'status'                 => 'ok',
                'status_label'           => 'Aktuelle Version',
                'active_support_until'   => null,
                'security_support_until' => null,
                'recommendation'         => null,
            ];
        }

        return [
            'branch'                 => $branch,
            'status'                 => 'danger',
            'status_label'           => 'Veraltete Version (End of Life)',
            'active_support_until'   => null,
            'security_support_until' => null,
            'recommendation'         => "PHP {$branch} ist veraltet und unsicher. Ein Update auf mindestens PHP 8.4 ist dringend erforderlich.",
        ];
    }

    /**
     * @return array{
     *     all_required_loaded: bool,
     *     items: list<array{name: string, loaded: bool, required: bool, purpose: string, version: ?string}>
     * }
     */
    public function getExtensionsInfo(): array
    {
        $driver = Database::getDriver();

        $definitions = [
            'pdo_mysql'  => [
                'required' => ($driver === 'mysql'),
                'purpose'  => 'Datenbanktreiber für MySQL & MariaDB',
            ],
            'pdo_pgsql'  => [
                'required' => ($driver === 'pgsql'),
                'purpose'  => 'Datenbanktreiber für PostgreSQL & Live-Migration',
            ],
            'pdo_sqlsrv' => [
                'required' => ($driver === 'sqlsrv'),
                'purpose'  => 'Datenbanktreiber für Microsoft SQL Server & Live-Migration',
            ],
            'intl'       => ['required' => true,  'purpose' => 'Internationalisierung & Datumsformatierung'],
            'zip'        => ['required' => true,  'purpose' => 'Komprimierte Dateiexporte & Archivierung'],
            'imap'       => ['required' => true,  'purpose' => 'E-Mail-Postfach-Import (Inbound Tickets & Antworten)'],
            'opcache'    => ['required' => false, 'purpose' => 'Zend Bytecode-Cache zur Beschleunigung'],
            'curl'       => ['required' => true,  'purpose' => 'HTTP-Client für Webhooks, LDAP & LLM-APIs'],
            'openssl'    => ['required' => true,  'purpose' => 'Kryptografie, Secrets-Verschlüsselung & HTTPS'],
            'mbstring'   => ['required' => true,  'purpose' => 'Multibyte-Zeichensätze (UTF-8 Parsing)'],
            'json'       => ['required' => true,  'purpose' => 'JSON-Verarbeitung für API & DB-Felder'],
        ];

        $items = [];
        $allRequired = true;

        foreach ($definitions as $ext => $meta) {
            $isLoaded = extension_loaded($ext);
            if ($meta['required'] && !$isLoaded) {
                $allRequired = false;
            }

            $ver = null;
            if ($isLoaded) {
                $extVer = phpversion($ext);
                $ver = is_string($extVer) && $extVer !== '' ? $extVer : null;
            }

            $items[] = [
                'name'     => $ext,
                'loaded'   => $isLoaded,
                'required' => $meta['required'],
                'purpose'  => $meta['purpose'],
                'version'  => $ver,
            ];
        }

        return [
            'all_required_loaded' => $allRequired,
            'items'               => $items,
        ];
    }

    /**
     * @return array{
     *     enabled: bool,
     *     used_memory_mb: ?float,
     *     free_memory_mb: ?float,
     *     cached_scripts: ?int,
     *     hit_rate: ?float
     * }
     */
    public function getOpcacheInfo(): array
    {
        if (!function_exists('opcache_get_status')) {
            return [
                'enabled'        => false,
                'used_memory_mb' => null,
                'free_memory_mb' => null,
                'cached_scripts' => null,
                'hit_rate'       => null,
            ];
        }

        $status = @opcache_get_status(false);
        if (!is_array($status) || empty($status['opcache_enabled'])) {
            return [
                'enabled'        => false,
                'used_memory_mb' => null,
                'free_memory_mb' => null,
                'cached_scripts' => null,
                'hit_rate'       => null,
            ];
        }

        $mem = $status['memory_usage'] ?? [];
        $stats = $status['opcache_statistics'] ?? [];

        return [
            'enabled'        => true,
            'used_memory_mb' => isset($mem['used_memory']) ? round($mem['used_memory'] / 1024 / 1024, 2) : null,
            'free_memory_mb' => isset($mem['free_memory']) ? round($mem['free_memory'] / 1024 / 1024, 2) : null,
            'cached_scripts' => $stats['num_cached_scripts'] ?? null,
            'hit_rate'       => isset($stats['opcache_hit_rate']) ? round($stats['opcache_hit_rate'], 1) : null,
        ];
    }

    // =========================================================================
    // 2. DATENBANK-LIFECYCLE, DATEISYSTEM-RECHTE & HINTERGRUND-WORKER
    // =========================================================================

    /**
     * @return array{
     *     connected: bool,
     *     raw_version: ?string,
     *     version: ?string,
     *     branch: ?string,
     *     is_mariadb: bool,
     *     status: 'ok'|'warning'|'danger',
     *     status_label: string,
     *     recommendation: ?string,
     *     charset: ?string,
     *     collation: ?string,
     *     total_migrations: int,
     *     executed_migrations: int,
     *     pending_migrations: int,
     *     error: ?string
     * }
     */
    public function getDatabaseInfo(): array
    {
        try {
            $pdo = $this->getPdo();
            if ($pdo === null) {
                return [
                    'connected'           => false,
                    'raw_version'         => null,
                    'version'             => null,
                    'branch'              => null,
                    'is_mariadb'          => false,
                    'status'              => 'danger',
                    'status_label'        => 'Nicht verbunden',
                    'recommendation'      => 'Keine Datenbankverbindung möglich.',
                    'charset'             => null,
                    'collation'           => null,
                    'total_migrations'    => 0,
                    'executed_migrations' => 0,
                    'pending_migrations'  => 0,
                    'error'               => 'PDO-Instanz nicht verfügbar',
                ];
            }

            $driver = Database::getDriver();

            if ($driver === 'sqlsrv') {
                $rawVersion = (string) $pdo->query('SELECT @@VERSION')->fetchColumn();
                $charset = 'Unicode';
                $collationRow = $pdo->query("SELECT CAST(SERVERPROPERTY('Collation') AS VARCHAR(100)) AS col")->fetch(PDO::FETCH_ASSOC) ?: [];
                $collation = $collationRow['col'] ?? 'Latin1_General_CI_AS';
            } elseif ($driver === 'pgsql') {
                $rawVersion = (string) $pdo->query('SELECT version()')->fetchColumn();
                $charsetRow = $pdo->query("SELECT current_setting('server_encoding') AS cs")->fetch(PDO::FETCH_ASSOC) ?: [];
                $charset = $charsetRow['cs'] ?? 'UTF8';
                $collation = 'default';
            } else {
                $rawVersion = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
                $charsetRow = $pdo->query('SELECT @@character_set_database AS cs, @@collation_database AS col')->fetch(PDO::FETCH_ASSOC) ?: [];
                $charset   = $charsetRow['cs'] ?? 'utf8mb4';
                $collation = $charsetRow['col'] ?? 'utf8mb4_unicode_ci';
            }

            $lifecycle = $this->evaluateDatabaseLifecycle($rawVersion, $driver);

            // Migrations-Status prüfen
            $migrationDir = $this->basePath . '/database/migrations/' . $driver;
            if (!is_dir($migrationDir)) {
                $migrationDir = $this->basePath . '/database/migrations';
            }
            $files = glob($migrationDir . '/*.sql') ?: [];
            $totalMigrations = count($files);

            $executedMigrations = 0;
            $tableExists = false;
            try {
                if ($driver === 'sqlsrv') {
                    $tableExists = (bool) $pdo->query("SELECT 1 FROM sys.tables WHERE name = 'schema_migrations'")->fetchColumn();
                } elseif ($driver === 'pgsql') {
                    $tableExists = (bool) $pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'schema_migrations'")->fetchColumn();
                } elseif ($driver === 'sqlite') {
                    $tableExists = (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'schema_migrations'")->fetchColumn();
                } else {
                    $tableExists = (bool) $pdo->query("SHOW TABLES LIKE 'schema_migrations'")->fetchColumn();
                }
            } catch (Throwable) {}

            if ($tableExists) {
                $executedMigrations = (int) $pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn();
            }

            $pendingMigrations = max(0, $totalMigrations - $executedMigrations);

            $status = $lifecycle['status'];
            $label  = $lifecycle['status_label'];
            $rec    = $lifecycle['recommendation'];

            if ($pendingMigrations > 0) {
                if ($status === 'ok') {
                    $status = 'warning';
                }
                $label .= " ({$pendingMigrations} Migration" . ($pendingMigrations > 1 ? 'en' : '') . ' ausstehend)';
                $rec    = ($rec ? $rec . ' ' : '') . "Es stehen noch {$pendingMigrations} unmigrierte Schema-Dateien an. Bitte 'php cli/migrate.php' ausführen.";
            }

            return [
                'connected'           => true,
                'driver'              => $driver,
                'raw_version'         => $rawVersion,
                'version'             => $lifecycle['version'],
                'branch'              => $lifecycle['branch'],
                'is_mariadb'          => $lifecycle['is_mariadb'],
                'status'              => $status,
                'status_label'        => $label,
                'recommendation'      => $rec,
                'charset'             => $charset,
                'collation'           => $collation,
                'total_migrations'    => $totalMigrations,
                'executed_migrations' => $executedMigrations,
                'pending_migrations'  => $pendingMigrations,
                'error'               => null,
            ];
        } catch (Throwable $e) {
            return [
                'connected'           => false,
                'raw_version'         => null,
                'version'             => null,
                'branch'              => null,
                'is_mariadb'          => false,
                'status'              => 'danger',
                'status_label'        => 'Fehler bei Verbindungsaufbau',
                'recommendation'      => 'Prüfe DB_HOST, DB_PORT und Zugangsdaten in der .env-Datei.',
                'charset'             => null,
                'collation'           => null,
                'total_migrations'    => 0,
                'executed_migrations' => 0,
                'pending_migrations'  => 0,
                'error'               => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array{
     *     is_mariadb: bool,
     *     version: string,
     *     branch: string,
     *     status: 'ok'|'warning'|'danger',
     *     status_label: string,
     *     recommendation: ?string
     * }
     */
    public function evaluateDatabaseLifecycle(string $rawVersion, ?string $driver = null): array
    {
        $driver = strtolower($driver ?? Database::getDriver());

        if ($driver === 'sqlsrv' || stripos($rawVersion, 'Microsoft SQL Server') !== false) {
            return [
                'is_mariadb'     => false,
                'version'        => 'MS-SQL',
                'branch'         => 'Microsoft SQL Server',
                'status'         => 'ok',
                'status_label'   => 'Microsoft SQL Server (Unternehmens-RDBMS)',
                'recommendation' => null,
            ];
        }

        if ($driver === 'pgsql' || stripos($rawVersion, 'PostgreSQL') !== false) {
            preg_match('/PostgreSQL\s+(\d+(\.\d+)?)/i', $rawVersion, $pgMatches);
            $pgVer = $pgMatches[1] ?? '16';
            return [
                'is_mariadb'     => false,
                'version'        => $pgVer,
                'branch'         => "PostgreSQL {$pgVer}",
                'status'         => 'ok',
                'status_label'   => "PostgreSQL {$pgVer} (Unternehmens-RDBMS)",
                'recommendation' => null,
            ];
        }

        $isMariaDb = stripos($rawVersion, 'mariadb') !== false;
        preg_match('/^(\d+\.\d+(\.\d+)?)/', $rawVersion, $matches);
        $cleanVer = $matches[1] ?? $rawVersion;
        preg_match('/^(\d+\.\d+)/', $cleanVer, $branchMatches);
        $branch = $branchMatches[1] ?? $cleanVer;

        if ($isMariaDb) {
            $status = 'ok';
            $label = "MariaDB {$branch} (Aktiv)";
            $rec = null;
            if (version_compare($branch, '10.5', '<=')) {
                $status = 'danger';
                $label  = "MariaDB {$branch} (End of Life)";
                $rec    = "MariaDB {$branch} erhält keine Sicherheitsupdates mehr. Upgrade auf MariaDB 10.11 LTS oder 11.4 LTS empfohlen.";
            } elseif ($branch === '10.6') {
                $status = 'warning';
                $label  = "MariaDB {$branch} (Supportende 2026)";
                $rec    = "MariaDB 10.6 nähert sich dem Supportende. Upgrade auf 10.11 LTS empfohlen.";
            }

            return [
                'is_mariadb'     => true,
                'version'        => $cleanVer,
                'branch'         => $branch,
                'status'         => $status,
                'status_label'   => $label,
                'recommendation' => $rec,
            ];
        }

        // MySQL
        $status = 'ok';
        $label  = "MySQL {$branch} (Aktiv unterstützt)";
        $rec    = null;

        if (version_compare($branch, '5.7', '<=')) {
            $status = 'danger';
            $label  = "MySQL {$branch} (End of Life)";
            $rec    = "MySQL {$branch} ist seit Oktober 2023 EOL. Bitte dringend auf MySQL 8.4 LTS aktualisieren.";
        } elseif ($branch === '8.0') {
            $status = 'warning';
            $label  = "MySQL {$branch} (Supportende April 2026)";
            $rec    = "MySQL 8.0 nähert sich dem Supportende (EOL April 2026). Ein Upgrade auf MySQL 8.4 LTS wird empfohlen.";
        } elseif (version_compare($branch, '8.4', '>=')) {
            $status = 'ok';
            $label  = "MySQL {$branch} (LTS Langzeit-Support)";
        }

        return [
            'is_mariadb'     => false,
            'version'        => $cleanVer,
            'branch'         => $branch,
            'status'         => $status,
            'status_label'   => $label,
            'recommendation' => $rec,
        ];
    }

    /**
     * @return array{
     *     status: 'ok'|'warning'|'danger',
     *     disk_status: 'ok'|'warning'|'danger',
     *     disk_free_human: string,
     *     disk_total_human: string,
     *     disk_used_percent: float,
     *     logs_status: 'ok'|'warning'|'danger',
     *     logs_total_bytes: int,
     *     logs_total_human: string,
     *     logs_largest_file: ?string,
     *     logs_largest_bytes: int,
     *     logs_largest_human: string,
     *     unwritable_paths: list<string>,
     *     paths: list<array{name: string, path: string, exists: bool, writable: bool, state: 'writable'|'on_demand'|'unwritable'}>,
     *     hardening_status: 'ok'|'warning',
     *     hardening_hidden_in_demo: bool,
     *     is_dev_environment: bool,
     *     is_windows: bool,
     *     writable_protected_paths: list<string>,
     *     protected_paths: list<array{
     *         name: string,
     *         type: 'dir'|'file',
     *         exists: bool,
     *         readable: bool,
     *         writable: bool,
     *         state: 'readonly'|'restricted_protected'|'absent_protected'|'writable_dev'|'writable_risk'
     *     }>
     * }
     */
    public function getStorageInfo(): array
    {
        // Vollständige Liste produktiver storage/-Laufzeitverzeichnisse (F-098):
        // Optionale On-Demand-Ordner werden bei fehlender Existenz anhand des nächstgelegenen
        // vorhandenen Elternverzeichnisses unter storage/ bewertet, um GET-Seiteneffekte und
        // Fehlalarme bei frischen Checkouts/Upgrades zu vermeiden.
        $storageDefinitions = [
            'storage'                         => ['required_existing' => true],
            'storage/appearance'              => ['required_existing' => false],
            'storage/attachments'             => ['required_existing' => true],
            'storage/cache/rate_limits'       => ['required_existing' => false],
            'storage/contract_attachments'    => ['required_existing' => false],
            'storage/exports'                 => ['required_existing' => true],
            'storage/imports'                 => ['required_existing' => false],
            'storage/install'                 => ['required_existing' => false],
            'storage/locks'                   => ['required_existing' => true],
            'storage/logs'                    => ['required_existing' => true],
            'storage/procurement_attachments' => ['required_existing' => false],
            'storage/ssl'                     => ['required_existing' => true],
            'storage/uploads'                 => ['required_existing' => false],
        ];

        $paths = [];
        $unwritablePaths = [];
        $allWritable = true;

        foreach ($storageDefinitions as $name => $meta) {
            $fullPath = $this->basePath . '/' . $name;
            $exists   = is_dir($fullPath);

            if ($exists) {
                $writable = is_writable($fullPath);
                $state    = $writable ? 'writable' : 'unwritable';
            } elseif (!$meta['required_existing'] && $this->isNearestStorageAncestorWritable($fullPath)) {
                $writable = true;
                $state    = 'on_demand';
            } else {
                $writable = false;
                $state    = 'unwritable';
            }

            if (!$writable) {
                $allWritable = false;
                $unwritablePaths[] = $name;
            }

            $paths[] = [
                'name'     => $name,
                'path'     => $fullPath,
                'exists'   => $exists,
                'writable' => $writable,
                'state'    => $state,
            ];
        }

        $isDemo    = $this->isDemoModeEnabled();
        $isDevEnv  = $this->isDevelopmentEnvironment();
        $isWindows = PHP_OS_FAMILY === 'Windows';

        $protectedPaths         = [];
        $writableProtectedPaths = [];
        $hardeningHiddenInDemo  = false;
        $hardeningStatus        = 'ok';

        if ($isDemo) {
            // Öffentliche Demo-Instanzen laufen teils auf Shared Webhosting; die Host-Berechtigungslage
            // wird gegenüber anonymen Demo-Besuchern bewusst nicht offengelegt (F-073 / F-098).
            $hardeningHiddenInDemo = true;
        } else {
            $protectedDefinitions = [
                '.'                 => ['rel' => '',                  'type' => 'dir',  'show_if_absent' => true],
                'public'            => ['rel' => 'public',            'type' => 'dir',  'show_if_absent' => true],
                'public/index.php'  => ['rel' => 'public/index.php',  'type' => 'file', 'show_if_absent' => true],
                'public/.htaccess'  => ['rel' => 'public/.htaccess',  'type' => 'file', 'show_if_absent' => false],
                'public/web.config' => ['rel' => 'public/web.config', 'type' => 'file', 'show_if_absent' => false],
                'app'               => ['rel' => 'app',               'type' => 'dir',  'show_if_absent' => true],
                'views'             => ['rel' => 'views',             'type' => 'dir',  'show_if_absent' => true],
                'cli'               => ['rel' => 'cli',               'type' => 'dir',  'show_if_absent' => true],
                'bin'               => ['rel' => 'bin',               'type' => 'dir',  'show_if_absent' => true],
                'database'          => ['rel' => 'database',          'type' => 'dir',  'show_if_absent' => true],
                'lang'              => ['rel' => 'lang',              'type' => 'dir',  'show_if_absent' => true],
                '.env'              => ['rel' => '.env',              'type' => 'file', 'show_if_absent' => true],
            ];

            foreach ($protectedDefinitions as $name => $meta) {
                $fullPath = $meta['rel'] === ''
                    ? $this->basePath
                    : ($this->basePath . '/' . $meta['rel']);

                $exists = $meta['type'] === 'dir' ? is_dir($fullPath) : is_file($fullPath);
                if (!$exists && !$meta['show_if_absent']) {
                    continue;
                }

                if (!$exists) {
                    $readable = false;
                    $writable = false;
                    $state    = 'absent_protected';
                } else {
                    $readable = is_readable($fullPath);
                    $writable = is_writable($fullPath);

                    if ($writable) {
                        $state = $isDevEnv ? 'writable_dev' : 'writable_risk';
                        $writableProtectedPaths[] = $name;
                    } elseif (!$readable) {
                        $state = 'restricted_protected';
                    } else {
                        $state = 'readonly';
                    }
                }

                $protectedPaths[] = [
                    'name'     => $name,
                    'type'     => $meta['type'],
                    'exists'   => $exists,
                    'readable' => $readable,
                    'writable' => $writable,
                    'state'    => $state,
                ];
            }

            if ($writableProtectedPaths !== [] && !$isDevEnv) {
                $hardeningStatus = 'warning';
            }
        }

        $freeBytes  = @disk_free_space($this->basePath . '/storage') ?: 0;
        $totalBytes = @disk_total_space($this->basePath . '/storage') ?: 0;
        $usedBytes  = max(0, $totalBytes - $freeBytes);

        $usedPercent = $totalBytes > 0 ? round(($usedBytes / $totalBytes) * 100, 1) : 0.0;

        $diskStatus = 'ok';
        if ($totalBytes > 0 && ($freeBytes / $totalBytes) < 0.05) {
            $diskStatus = 'danger';
        } elseif ($totalBytes > 0 && ($freeBytes / $totalBytes) < 0.15) {
            $diskStatus = 'warning';
        }

        $logSummary = (new LogRotationService($this->basePath . '/storage/logs'))->getLogDirectorySummary();
        $logsStatus = $logSummary['status'];

        if (!$allWritable || $diskStatus === 'danger' || $logsStatus === 'danger') {
            $status = 'danger';
        } elseif ($diskStatus === 'warning' || $logsStatus === 'warning' || $hardeningStatus === 'warning') {
            $status = 'warning';
        } else {
            $status = 'ok';
        }

        return [
            'status'                   => $status,
            'disk_status'              => $diskStatus,
            'disk_free_human'          => $this->formatBytes((float) $freeBytes),
            'disk_total_human'         => $this->formatBytes((float) $totalBytes),
            'disk_used_percent'        => $usedPercent,
            'logs_status'              => $logsStatus,
            'logs_total_bytes'         => $logSummary['total_bytes'],
            'logs_total_human'         => $this->formatBytes((float) $logSummary['total_bytes']),
            'logs_largest_file'        => $logSummary['largest_file'],
            'logs_largest_bytes'       => $logSummary['largest_bytes'],
            'logs_largest_human'       => $this->formatBytes((float) $logSummary['largest_bytes']),
            'unwritable_paths'         => $unwritablePaths,
            'paths'                    => $paths,
            'hardening_status'         => $hardeningStatus,
            'hardening_hidden_in_demo' => $hardeningHiddenInDemo,
            'is_dev_environment'       => $isDevEnv,
            'is_windows'               => $isWindows,
            'writable_protected_paths' => $writableProtectedPaths,
            'protected_paths'          => $protectedPaths,
        ];
    }

    /**
     * Prüft ohne Dateisystem-Schreibzugriff, ob das nächstgelegene bestehende Elternverzeichnis
     * unterhalb von `storage/` beschreibbar ist (für on-demand angelegte Unterverzeichnisse).
     */
    private function isNearestStorageAncestorWritable(string $targetPath): bool
    {
        $storageRoot = rtrim($this->basePath, '/\\') . '/storage';
        $normalizedRoot = str_replace('\\', '/', $storageRoot);
        $candidate = dirname($targetPath);

        while (true) {
            $normalizedCandidate = str_replace('\\', '/', $candidate);
            if (
                $normalizedCandidate !== $normalizedRoot
                && !str_starts_with($normalizedCandidate, $normalizedRoot . '/')
            ) {
                return false;
            }

            if (is_dir($candidate)) {
                return is_writable($candidate);
            }

            $parent = dirname($candidate);
            if ($parent === $candidate) {
                return false;
            }
            $candidate = $parent;
        }
    }

    private function isDevelopmentEnvironment(): bool
    {
        $rawEnv = $this->appEnvOverride ?? (string) Env::get('APP_ENV', 'production');
        $normalized = strtolower(trim($rawEnv));

        return in_array($normalized, self::DEV_ENVIRONMENTS, true);
    }

    private function isDemoModeEnabled(): bool
    {
        return $this->demoModeOverride ?? DemoMode::isEnabled();
    }

    /**
     * @return array{
     *     items: list<array{name: string, description: string, last_run: ?string, minutes_ago: ?int, status: 'ok'|'warning'|'idle'}>
     * }
     */
    public function getWorkersInfo(): array
    {
        $workers = [
            'cron_sla_check' => [
                'name'        => 'SLA-Überwachung & Vorwarnung',
                'description' => 'Prüft zyklisch Reaktions- & Lösungsfristen nach ITIL v4',
                'file'        => $this->basePath . '/storage/locks/cron_sla_check.lock',
                'legacy_file' => $this->basePath . '/storage/logs/cron_sla_check.lock',
            ],
            'cron_mail_ingest' => [
                'name'        => 'E-Mail Ingest (IMAP)',
                'description' => 'Holt neue Tickets und Antworten aus Postfächern ab',
                'file'        => $this->basePath . '/storage/locks/cron_mail_ingest.lock',
                'legacy_file' => $this->basePath . '/storage/logs/cron_mail_ingest.lock',
            ],
            'cron_mail_queue' => [
                'name'        => 'E-Mail Ausgangs-Queue (SMTP)',
                'description' => 'Versendet asynchrone System- & Ticket-Benachrichtigungen',
                'file'        => $this->basePath . '/storage/locks/cron_mail_queue.lock',
                'legacy_file' => $this->basePath . '/storage/logs/cron_mail_queue.lock',
            ],
            'cron_gdpr_cleanup' => [
                'name'        => 'DSGVO-Bereinigung & Retention',
                'description' => 'Tägliche Lösch- & Anonymisierungsroutine für Altdaten',
                'file'        => $this->basePath . '/storage/locks/cron_gdpr_cleanup.lock',
                'legacy_file' => $this->basePath . '/storage/logs/cron_gdpr_cleanup.lock',
            ],
        ];

        $items = [];
        $now = time();

        foreach ($workers as $key => $meta) {
            $file = file_exists($meta['file']) ? $meta['file'] : $meta['legacy_file'];
            $lastRun = null;
            $minutesAgo = null;
            $status = 'idle';

            if (file_exists($file)) {
                $mtime = (int) filemtime($file);
                if ($mtime > 0) {
                    $diffSec = max(0, $now - $mtime);
                    $minutesAgo = (int) round($diffSec / 60);
                    $lastRun = gmdate('d.m.Y H:i:s', $mtime) . ' UTC';

                    if ($key === 'cron_gdpr_cleanup') {
                        // Tägliche Routine
                        $status = $diffSec <= 90000 ? 'ok' : 'warning';
                    } else {
                        // Reguläre 1-Minuten-Worker
                        if ($diffSec <= 900) {
                            $status = 'ok';
                        } elseif ($diffSec <= 3600) {
                            $status = 'warning';
                        } else {
                            $status = 'idle';
                        }
                    }
                }
            }

            $items[] = [
                'name'        => $meta['name'],
                'description' => $meta['description'],
                'last_run'    => $lastRun,
                'minutes_ago' => $minutesAgo,
                'status'      => $status,
            ];
        }

        return ['items' => $items];
    }

    /**
     * @return array{
     *     mail_queued: int,
     *     mail_failed: int,
     *     webhook_queued: int,
     *     webhook_failed: int
     * }
     */
    public function getQueuesInfo(): array
    {
        $info = [
            'mail_queued'    => 0,
            'mail_failed'    => 0,
            'webhook_queued' => 0,
            'webhook_failed' => 0,
        ];

        try {
            $pdo = $this->getPdo();
            if ($pdo === null) {
                return $info;
            }

            $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $tables = match ($driver) {
                'sqlsrv' => $pdo->query("SELECT name FROM sys.tables")->fetchAll(PDO::FETCH_COLUMN) ?: [],
                'pgsql'  => $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public'")->fetchAll(PDO::FETCH_COLUMN) ?: [],
                'sqlite' => $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN) ?: [],
                default  => $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) ?: [],
            };

            if (in_array('mail_queue', $tables, true)) {
                $stmt = $pdo->query("SELECT status, COUNT(*) AS cnt FROM mail_queue WHERE status IN ('queued', 'failed') GROUP BY status");
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    if ($row['status'] === 'queued') {
                        $info['mail_queued'] = (int) $row['cnt'];
                    } elseif ($row['status'] === 'failed') {
                        $info['mail_failed'] = (int) $row['cnt'];
                    }
                }
            }

            if (in_array('webhook_queue', $tables, true)) {
                $stmt = $pdo->query("SELECT status, COUNT(*) AS cnt FROM webhook_queue WHERE status IN ('queued', 'failed') GROUP BY status");
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    if ($row['status'] === 'queued') {
                        $info['webhook_queued'] = (int) $row['cnt'];
                    } elseif ($row['status'] === 'failed') {
                        $info['webhook_failed'] = (int) $row['cnt'];
                    }
                }
            }
        } catch (Throwable) {
            // Queue-Abfrage ist optional
        }

        return $info;
    }

    private function resolveUpdateCheckService(): SystemUpdateCheckService
    {
        if ($this->updateCheckService !== null) {
            return $this->updateCheckService;
        }

        return new SystemUpdateCheckService(
            basePath:         $this->basePath,
            appEnvOverride:   $this->appEnvOverride,
            demoModeOverride: $this->demoModeOverride,
        );
    }

    private function getPdo(): ?PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        try {
            return Database::getConnection();
        } catch (Throwable) {
            return null;
        }
    }

    private function formatBytes(float $bytes, int $precision = 1): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
        $value = $bytes / (1024 ** $power);

        return round($value, $precision) . ' ' . $units[$power];
    }
}
