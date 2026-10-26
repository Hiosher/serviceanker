<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class InstallationReportDto
{
    /**
     * @param array<string, mixed> $systemInfo
     * @param array<string, mixed> $databaseInfo
     * @param array<string, bool> $storagePermissions
     * @param array<string, string> $generatedFiles
     * @param array<string, mixed> $securityCheck
     * @param list<string> $nextSteps
     */
    public function __construct(
        public string $generatedAtUtc,
        public string $deploymentType,
        public string $appUrl,
        public string $appEnv,
        public array $systemInfo,
        public array $databaseInfo,
        public array $storagePermissions,
        public array $generatedFiles,
        public array $securityCheck,
        public array $nextSteps,
        public string $status = 'success',
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'generated_at_utc'     => $this->generatedAtUtc,
            'deployment_type'      => $this->deploymentType,
            'status'               => $this->status,
            'app_url'              => $this->appUrl,
            'app_env'              => $this->appEnv,
            'system_info'          => $this->systemInfo,
            'database_info'        => $this->databaseInfo,
            'storage_permissions'  => $this->storagePermissions,
            'generated_files'      => $this->generatedFiles,
            'security_check'       => $this->securityCheck,
            'next_steps'           => $this->nextSteps,
        ];
    }

    public function toMarkdown(): string
    {
        $md = "# ServiceAnker – Installationsbericht\n\n";
        $md .= "* **Erstellt am:** {$this->generatedAtUtc} UTC\n";
        $md .= "* **Deployment-Modus:** " . strtoupper($this->deploymentType) . "\n";
        $md .= "* **Status:** " . ($this->status === 'success' ? '✅ Erfolgreich' : '⚠️ Warnungen / Hinweise') . "\n";
        $md .= "* **Anwendungs-URL:** {$this->appUrl}\n";
        $md .= "* **Umgebung (`APP_ENV`):** {$this->appEnv}\n\n";
        $md .= "---\n\n";

        // System
        $md .= "## 1. Systemumgebung & PHP\n\n";
        $md .= "| Eigenschaft | Wert |\n";
        $md .= "| :--- | :--- |\n";
        $md .= "| **PHP-Version** | " . ($this->systemInfo['php_version'] ?? 'N/A') . " |\n";
        $md .= "| **PHP-SAPI** | " . ($this->systemInfo['php_sapi'] ?? 'N/A') . " |\n";
        $md .= "| **Betriebssystem** | " . ($this->systemInfo['os'] ?? 'N/A') . " |\n";
        $md .= "| **Webserver-Typ** | " . ($this->systemInfo['webserver_type'] ?? 'N/A') . " |\n";
        $md .= "| **Zeitzone (Backend)** | " . ($this->systemInfo['timezone'] ?? 'UTC') . " |\n\n";

        if (!empty($this->systemInfo['extensions'])) {
            $md .= "### Geladene PHP-Erweiterungen\n\n";
            $md .= "| Erweiterung | Status | Version |\n";
            $md .= "| :--- | :--- | :--- |\n";
            foreach ($this->systemInfo['extensions'] as $ext => $meta) {
                $st = ($meta['loaded'] ?? false) ? '✅ Geladen' : (($meta['required'] ?? false) ? '❌ Fehlt' : '⚪ Optional');
                $ver = $meta['version'] ?? '-';
                $md .= "| `{$ext}` | {$st} | {$ver} |\n";
            }
            $md .= "\n";
        }

        // Datenbank
        $md .= "## 2. Datenbank-Konfiguration\n\n";
        $md .= "| Parameter | Wert |\n";
        $md .= "| :--- | :--- |\n";
        $md .= "| **Treiber (`DB_DRIVER`)** | `" . ($this->databaseInfo['driver'] ?? 'mysql') . "` |\n";
        $md .= "| **Host & Port** | " . ($this->databaseInfo['host'] ?? '127.0.0.1') . ":" . ($this->databaseInfo['port'] ?? 3306) . " |\n";
        $md .= "| **Datenbankname** | `" . ($this->databaseInfo['database'] ?? 'serviceanker') . "` |\n";
        $md .= "| **Benutzerkonto** | `" . ($this->databaseInfo['username'] ?? 'serviceanker_user') . "` |\n";
        $md .= "| **Verbindungsstatus** | " . (($this->databaseInfo['connected'] ?? false) ? '✅ Verbunden' : '❌ Nicht verbunden') . " |\n";
        if (!empty($this->databaseInfo['server_version'])) {
            $md .= "| **Server-Version** | " . $this->databaseInfo['server_version'] . " |\n";
        }
        if (isset($this->databaseInfo['migrations_count'])) {
            $md .= "| **Ausgeführte Migrationen** | " . $this->databaseInfo['migrations_count'] . " Migrationen |\n";
        }
        $md .= "\n";

        // Speicherrechte
        $md .= "## 3. Dateisystem- & Speicherberechtigungen\n\n";
        $md .= "| Verzeichnis | Status |\n";
        $md .= "| :--- | :--- |\n";
        foreach ($this->storagePermissions as $dir => $writable) {
            $st = $writable ? '✅ Beschreibbar' : '❌ Keine Schreibrechte';
            $md .= "| `{$dir}` | {$st} |\n";
        }
        $md .= "\n";

        // Sicherheit
        $md .= "## 4. Sicherheits-Status\n\n";
        $md .= "| Sicherheitsprüfung | Status |\n";
        $md .= "| :--- | :--- |\n";
        $appKeyOk = $this->securityCheck['app_key_set'] ?? false;
        $md .= "| **Master-Schlüssel (`APP_KEY`)** | " . ($appKeyOk ? '✅ Gesetzt (' . ($this->securityCheck['app_key_masked'] ?? '***') . ')' : '❌ Nicht gesetzt') . " |\n";
        $debugOk = !($this->securityCheck['debug_enabled'] ?? false);
        $md .= "| **Debug-Modus deaktiviert** | " . ($debugOk ? '✅ Aus (Produktionssicher)' : '⚠️ Aktiv (Nur für Entwicklung)') . " |\n";
        $md .= "\n";

        // Generierte Dateien
        if (!empty($this->generatedFiles)) {
            $md .= "## 5. Generierte Konfigurationsdateien\n\n";
            foreach ($this->generatedFiles as $type => $filePath) {
                $md .= "* **{$type}:** `{$filePath}`\n";
            }
            $md .= "\n";
        }

        // Nächste Schritte
        if (!empty($this->nextSteps)) {
            $md .= "## 6. Nächste Schritte / Betriebsbereitschaft\n\n";
            foreach ($this->nextSteps as $step) {
                $md .= "{$step}\n\n";
            }
        }

        return $md;
    }
}
