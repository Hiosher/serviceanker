<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\DatabaseConnection;
use App\Core\Env;
use App\DTOs\RecordAuditLogDto;
use App\Enums\DeploymentEnvironment;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Service für Verbindungsdiagnose, Schema-Erstellung, ETL-Datentransfer
 * und Umschaltung zwischen lokalen und externen Unternehmens-Datenbanken (F-016).
 */
final class DatabaseMigrationService
{
    private string $flagFile;
    private string $basePath;

    /**
     * Topologische Reihenfolge der Tabellen zur Einhaltung aller Fremdschlüssel-Abhängigkeiten.
     *
     * @var list<string>
     */
    private const TRANSFER_ORDER = [
        'roles',
        'permissions',
        'role_permissions',
        'sla_profiles',
        'holidays',
        'service_centers',
        'incident_intake_areas',
        'locations',
        'users',
        'service_center_users',
        'permission_grant_requests',
        'audit_logs',
        'change_deployment_types',
        'change_templates',
        'service_catalog_items',
        'tickets',
        'ticket_number_aliases',
        'ticket_co_requesters',
        'ticket_emails',
        'ticket_comments',
        'ticket_attachments',
        'ticket_locks',
        'sla_pauses',
        'routing_rules',
        'ticket_subtasks',
        'ticket_follow_ups',
        'org_positions',
        'user_positions',
        'configuration_items',
        'ci_user_assignments',
        'ci_relationships',
        'ticket_asset_links',
        'ticket_approvals',
        'ticket_approval_votes',
        'known_errors',
        'kb_articles',
        'gdpr_cleanup_logs',
        'ldap_configs',
        'ldap_group_mappings',
        'mail_accounts',
        'mail_center_profiles',
        'email_notification_templates',
        'system_settings',
        'monitored_services',
        'service_incidents_broadcasts',
        'service_broadcast_subscribers',
        'service_broadcast_tickets',
        'cmdb_api_keys',
        'webhook_subscriptions',
        'webhook_queue',
        'monitoring_api_tokens',
        'llm_configurations',
        'ticket_deflection_logs',
        'mail_queue',
        'mail_ingest_logs',
        'mail_quarantine_attachments',
        'ticket_feedback',
        'custom_groups',
        'custom_group_members',
        'service_center_groups',
        'password_resets',
        'irm_provisioning_connectors',
        'irm_entitlements',
        'irm_position_entitlements',
        'irm_user_entitlements',
        'irm_provisioning_queue',
        'irm_target_import_templates',
        'irm_target_system_snapshots',
        'irm_target_system_snapshot_items',
        'irm_certification_campaigns',
        'irm_certification_schedules',
        'irm_certification_items',
        'ticket_workflow_steps',
        'ticket_collaborations',
        'cmdb_type_templates',
        'cmdb_number_sequences',
        'ticket_user_reads',
        'ai_task_configurations',
        'changes',
        'problems',
        'change_asset_links',
        'change_ticket_links',
        'change_comments',
        'change_attachments',
        'change_subtasks',
        'change_approvals',
        'change_workflow_steps',
        'change_emails',
        'problem_incident_links',
        'problem_asset_links',
        'major_incidents',
        'major_incident_responders',
        'major_incident_timeline',
        'canned_responses',
        'ticket_macros',
        'ticket_macro_actions',
        'user_notification_preferences',
        'user_deputies',
        'user_quick_links',
        'module_activation_requests',
        'oidc_configs',
        'scim_api_tokens',
        'scim_group_mappings',
        'ticket_categories',
        'category_service_centers',
        'import_export_templates',
        'import_jobs',
        'data_access_policies',
        'contracts',
        'contract_asset_links',
        'contract_attachments',
        'contract_policy_rules',
        'contract_policy_violations',
        'software_licenses',
        'license_assignments',
        'asset_disposals',
        'ci_baselines',
        'ci_baseline_items',
        'ci_drifts',
        'ci_change_attributes',
        'ci_policy_rules',
        'ci_policy_violations',
        'cmdb_external_connectors',
        'cmdb_sync_queue',
        'cmdb_sync_conflicts',
        'app_procurement_blueprints',
        'app_procurement_requests',
        'app_procurement_gate_instances',
        'app_procurement_gate_votes',
        'app_procurement_clarifications',
        'app_procurement_comments',
        'app_procurement_emails',
        'app_procurement_test_cases',
        'app_procurement_attachments',
        'app_procurement_sla_pauses',
        'ci_software_components',
        'vulnerability_exclusion_rules',
        'vulnerability_advisories',
        'vulnerability_sla_policies',
        'vulnerability_findings',
        'vulnerability_finding_sources',
        'vulnerability_exceptions',
        'vulnerability_comments',
        'vulnerability_feed_sources',
        'vulnerability_feed_sync_runs',
        'vulnerability_advisory_products',
        'vulnerability_watchlists',
        'vulnerability_advisory_matches',
        'vulnerability_correlation_runs',
        'vulnerability_scanner_connectors',
        'vulnerability_scan_runs',
        'vulnerability_unmatched_hosts',
        'ci_scanner_host_mappings',
        'vulnerability_campaigns',
        'vulnerability_campaign_findings',
        'vulnerability_itsm_links',
        'vulnerability_automation_rules',
        'vulnerability_mitigation_templates',
        'vulnerability_metric_snapshots',
    ];

    public function __construct(
        private ?AuditLoggerService $auditLogger = null,
        ?string $basePath = null,
        ?string $flagFile = null
    ) {
        $this->basePath = $basePath ?? dirname(__DIR__, 2);
        $this->flagFile = $flagFile ?? ($this->basePath . '/storage/maintenance.flag');
    }

    // =========================================================================
    // 1. VERBINDUNGSDIAGNOSE, MASKIERUNG & WARTUNGSMODUS
    // =========================================================================

    /**
     * Prüft DSN-Konnektivität, Authentifizierung und DDL-Rechte (CREATE/DROP TABLE).
     *
     * @param array<string, mixed> $config
     * @return array{success: bool, message: string, server_version: ?string, driver: string}
     */
    public function testConnection(array $config): array
    {
        if (\App\Core\DemoMode::isEnabled()) {
            return [
                'success'        => false,
                'message'        => 'Im öffentlichen Demo-Modus ist die Live-Datenbank-Migration deaktiviert.',
                'server_version' => null,
                'driver'         => strtolower(trim((string) ($config['driver'] ?? ''))),
            ];
        }

        $driver = strtolower(trim((string) ($config['driver'] ?? '')));
        if (!in_array($driver, ['mysql', 'pgsql', 'sqlsrv'], true)) {
            return [
                'success'        => false,
                'message'        => 'Ungültiger oder blockierter Datenbank-Treiber. Erlaubt sind ausschließlich mysql, pgsql und sqlsrv.',
                'server_version' => null,
                'driver'         => $driver,
            ];
        }
        $host = trim((string) ($config['host'] ?? ''));
        if ($host !== '') {
            try {
                \App\Core\UrlSafetyValidator::assertSafeHost($host, allowPrivate: true, contextLabel: 'Datenbank-Host');
            } catch (\Throwable $e) {
                return [
                    'success'        => false,
                    'message'        => $e->getMessage(),
                    'server_version' => null,
                    'driver'         => $driver,
                ];
            }
        }
        return Database::testConnection($config);
    }

    /**
     * Maskiert einen Hostnamen oder eine IP-Adresse teilweise zur sicheren Darstellung.
     *
     * Beispiele:
     * - database.com             -> dat***.com
     * - database.example.com     -> dat***.com
     * - data.com                 -> dat***.com
     * - db.hosting.de            -> db***.de
     * - 127.0.0.1                -> 127.***.1
     * - 192.168.1.100            -> 192.***.100
     * - localhost                -> loc***st
     * - db                       -> d***b
     */
    public static function maskHost(string $host): string
    {
        $trimmed = trim($host);
        if ($trimmed === '') {
            return '***';
        }

        // IPv4-Adresse (z. B. 127.0.0.1 -> 127.***.1)
        if (filter_var($trimmed, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $trimmed);
            return $parts[0] . '.***.' . $parts[3];
        }

        // IPv6-Adresse (z. B. 2001:db8::1 -> 2001:***:1)
        if (filter_var($trimmed, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $parts = explode(':', $trimmed);
            $first = $parts[0] !== '' ? $parts[0] : '::';
            $last = end($parts) !== '' ? end($parts) : '::';
            return $first . ':***:' . $last;
        }

        // Hostname / FQDN mit Domain-Endung (z. B. database.example.com -> dat***.com)
        $lastDot = strrpos($trimmed, '.');
        if ($lastDot !== false) {
            $firstDot = strpos($trimmed, '.');
            $prefixLen = min(3, $firstDot > 0 ? $firstDot : 3);
            $prefix = substr($trimmed, 0, $prefixLen);
            $suffix = substr($trimmed, $lastDot);
            return $prefix . '***' . $suffix;
        }

        // Host ohne Punkte (z. B. localhost, db, mariadb)
        $len = strlen($trimmed);
        if ($len >= 5) {
            return substr($trimmed, 0, 3) . '***' . substr($trimmed, -2);
        }
        if ($len >= 2) {
            return substr($trimmed, 0, 1) . '***' . substr($trimmed, -1);
        }

        return $trimmed . '***';
    }

    /**
     * Maskiert einen Datenbanknamen oder Benutzernamen teilweise zur sicheren Darstellung.
     *
     * Beispiele:
     * - db12345612        -> db***12
     * - db_customer_12    -> db***12
     * - db12              -> db***12
     * - serviceanker      -> se***er
     * - serviceanker_user -> se***er
     * - root              -> ro***ot
     * - sa                -> s***
     */
    public static function maskIdentifier(string $value): string
    {
        $trimmed = trim($value);
        $len = strlen($trimmed);
        if ($len === 0) {
            return '***';
        }

        if ($len >= 4) {
            return substr($trimmed, 0, 2) . '***' . substr($trimmed, -2);
        }

        if ($len === 3) {
            return substr($trimmed, 0, 1) . '***' . substr($trimmed, -1);
        }

        if ($len === 2) {
            return substr($trimmed, 0, 1) . '***';
        }

        return $trimmed . '***';
    }

    /**
     * Liefert die aktive Datenbankkonfiguration mit teilweise maskierten Verbindungsdaten
     * für eine sichere, datenschutz- und revisionskonforme Anzeige im Administrationsbereich.
     *
     * @return array<string, mixed>
     */
    public function getMaskedActiveDatabaseInfo(): array
    {
        $driver = Database::getDriver();
        $env    = DeploymentEnvironment::detectCurrent(
            driver:          $driver,
            dbHost:          (string) Env::get('DB_HOST', '127.0.0.1'),
            composeProfiles: (string) Env::get('COMPOSE_PROFILES', ''),
        );

        $isDemo = \App\Core\DemoMode::isEnabled();

        return [
            'driver'            => $driver,
            'host'              => $isDemo ? 'demo-db.internal' : self::maskHost((string) Env::get('DB_HOST', '127.0.0.1')),
            'port'              => (string) Env::get('DB_PORT', '3306'),
            'database'          => $isDemo ? 'serviceanker_demo' : self::maskIdentifier((string) Env::get('DB_DATABASE', 'serviceanker')),
            'username'          => $isDemo ? 'serviceanker_demo_user' : self::maskIdentifier((string) Env::get('DB_USERNAME', 'serviceanker_user')),
            'maintenance_mode'  => $this->isMaintenanceMode(),
            'tables'            => $this->getTableTransferOrder(),
            'environment'       => $env->value,
            'environment_label' => $env->shortLabel(),
            'is_docker'         => $env->isDocker(),
            'env_writable'      => $isDemo ? false : $this->isEnvFileWritable(),
        ];
    }

    public function isEnvFileWritable(): bool
    {
        $envPath = $this->basePath . '/.env';
        if (!file_exists($envPath) && file_exists($this->basePath . '/.env.serviceanker')) {
            $envPath = $this->basePath . '/.env.serviceanker';
        }

        if (file_exists($envPath)) {
            return is_writable($envPath);
        }

        return is_dir($this->basePath) && is_writable($this->basePath);
    }

    /**
     * Prüft, ob der globale Wartungsmodus aktiv ist.
     */
    public function isMaintenanceMode(): bool
    {
        return file_exists($this->flagFile) || file_exists($this->basePath . '/app/storage/maintenance.flag');
    }

    /**
     * Liest Details zum aktiven Wartungsmodus aus.
     *
     * @return array<string, mixed>|null
     */
    public function getMaintenanceDetails(): ?array
    {
        if (!$this->isMaintenanceMode()) {
            return null;
        }

        $targetFile = file_exists($this->flagFile) ? $this->flagFile : ($this->basePath . '/app/storage/maintenance.flag');
        $content = @file_get_contents($targetFile);
        if ($content === false || trim($content) === '') {
            return [
                'active'    => true,
                'reason'    => 'Datenbank-Wartung aktiv',
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            ];
        }

        $data = json_decode($content, true);
        return is_array($data) ? $data : ['active' => true, 'raw' => $content];
    }

    /**
     * Aktiviert oder deaktiviert den Wartungsmodus.
     */
    public function setMaintenanceMode(bool $active, ?string $reason = null, ?int $actorUserId = null): void
    {
        \App\Core\DemoMode::assertNotDemoMode('Wartungsmodus über die Datenbank-Migration umschalten');

        if ($active) {
            $storageDir = dirname($this->flagFile);
            if (!is_dir($storageDir)) {
                @mkdir($storageDir, 0775, true);
            }
            $payload = json_encode([
                'active'        => true,
                'reason'        => $reason ?? 'Datenbank-Migration auf externes Zielsystem',
                'actor_user_id' => $actorUserId,
                'created_at'    => gmdate('Y-m-d\TH:i:s\Z'),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

            file_put_contents($this->flagFile, $payload);
            // Auch im optionalen Pfad app/storage/ ablegen falls vorhanden
            $altDir = $this->basePath . '/app/storage';
            if (is_dir($altDir)) {
                @file_put_contents($altDir . '/maintenance.flag', $payload);
            }
        } else {
            if (file_exists($this->flagFile)) {
                @unlink($this->flagFile);
            }
            $altFile = $this->basePath . '/app/storage/maintenance.flag';
            if (file_exists($altFile)) {
                @unlink($altFile);
            }
        }
    }

    /**
     * Gibt die geordnete Liste aller zu migrierenden Tabellen zurück.
     *
     * @return list<string>
     */
    public function getTableTransferOrder(): array
    {
        return self::TRANSFER_ORDER;
    }

    /**
     * Zentrale Zielkonfigurations-Prüfung (Demo-Sperre, Treiber-Allowlist, Host-SSRF-Schutz)
     * für alle Live-Migrationsschritte (Schema, Datentransfer, Finalisierung).
     *
     * @param array<string, mixed> $targetConfig
     */
    private function validateTargetConfig(array $targetConfig, string $contextLabel): void
    {
        \App\Core\DemoMode::assertNotDemoMode($contextLabel);

        $driver = strtolower(trim((string) ($targetConfig['driver'] ?? '')));
        if ($driver === 'mariadb') {
            $driver = 'mysql';
        }
        if (!in_array($driver, ['mysql', 'pgsql', 'sqlsrv'], true)) {
            throw new RuntimeException('Ungültiger oder blockierter Ziel-Datenbanktreiber. Erlaubt sind ausschließlich mysql, pgsql und sqlsrv.');
        }

        $host = trim((string) ($targetConfig['host'] ?? ''));
        if ($host !== '') {
            \App\Core\UrlSafetyValidator::assertSafeHost($host, allowPrivate: true, contextLabel: 'Datenbank-Host');
        }
    }

    // =========================================================================
    // 2. SCHEMA-MIGRATION & CHUNK-BASIERTER ETL-DATENTRANSFER
    // =========================================================================

    /**
     * Führt native DDL-Migrationsdateien des Ziel-Treibers auf der Zieldatenbank aus.
     *
     * @param array<string, mixed> $targetConfig
     * @return array{success: bool, executed: list<string>, message: string}
     */
    public function migrateSchema(array $targetConfig): array
    {
        $this->validateTargetConfig($targetConfig, 'Live-Datenbank-Migration (Schema-Migration)');

        $driver = strtolower((string) ($targetConfig['driver'] ?? 'mysql'));
        if ($driver === 'mariadb') {
            $driver = 'mysql';
        }

        $targetPdo = Database::createConnection($targetConfig);

        // 1. Dialektspezifische schema_migrations Tabelle anlegen
        switch ($driver) {
            case 'sqlsrv':
                $targetPdo->exec("
                    IF OBJECT_ID(N'schema_migrations', N'U') IS NULL
                    BEGIN
                        CREATE TABLE schema_migrations (
                            version NVARCHAR(191) PRIMARY KEY,
                            executed_at DATETIME2 DEFAULT CURRENT_TIMESTAMP
                        );
                    END
                ");
                break;

            case 'pgsql':
                $targetPdo->exec("
                    CREATE TABLE IF NOT EXISTS schema_migrations (
                        version VARCHAR(191) PRIMARY KEY,
                        executed_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
                    );
                ");
                break;

            case 'mysql':
            default:
                $targetPdo->exec("
                    CREATE TABLE IF NOT EXISTS schema_migrations (
                        version VARCHAR(191) PRIMARY KEY,
                        executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
                ");
                break;
        }

        // 2. Bereits ausgeführte Versionen abrufen
        $executed = $targetPdo->query("SELECT version FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN) ?: [];

        // 3. Native Migrations-Dateien des Zieltreibers ermitteln
        $migrationDir = $this->basePath . '/database/migrations/' . $driver;
        if (!is_dir($migrationDir)) {
            $migrationDir = $this->basePath . '/database/migrations';
        }

        $files = glob($migrationDir . '/*.sql') ?: [];
        sort($files);

        $executedNow = [];
        foreach ($files as $file) {
            $fn = basename($file);
            if (in_array($fn, $executed, true)) {
                continue;
            }

            $rawSql = (string) file_get_contents($file);
            Database::executeMigrationSql($targetPdo, $driver, $rawSql);

            $stmt = $targetPdo->prepare("INSERT INTO schema_migrations (version) VALUES (:version)");
            $stmt->execute(['version' => $fn]);
            $executedNow[] = $fn;
        }

        return [
            'success'  => true,
            'executed' => $executedNow,
            'message'  => count($executedNow) . " Schema-Migration(en) für Zieltreiber '{$driver}' erfolgreich ausgeführt.",
        ];
    }

    /**
     * Überträgt einen Daten-Chunk einer Tabelle von der Quelldatenbank in die Zieldatenbank.
     *
     * @param array<string, mixed> $targetConfig
     * @return array{table: string, offset: int, limit: int, transferred: int, total: int, is_finished: bool}
     */
    public function transferChunk(
        array $targetConfig,
        string $table,
        int $offset = 0,
        int $limit = 500,
        ?PDO $sourcePdo = null,
        ?PDO $targetPdo = null
    ): array {
        if (!in_array($table, self::TRANSFER_ORDER, true)) {
            throw new RuntimeException("Ungültige Tabelle für Datentransfer: {$table}");
        }

        if ($targetPdo === null) {
            $this->validateTargetConfig($targetConfig, 'Live-Datenbank-Migration (Datentransfer)');
        }

        $source = $sourcePdo ?? Database::getConnection();
        $target = $targetPdo ?? Database::createConnection($targetConfig);
        $targetDriver = strtolower((string) ($targetConfig['driver'] ?? 'mysql'));
        if ($targetDriver === 'mariadb') {
            $targetDriver = 'mysql';
        }

        $sourceDriver = strtolower((string) $source->getAttribute(PDO::ATTR_DRIVER_NAME));
        $sourceTableQuoted = match ($sourceDriver) {
            'sqlsrv' => "[{$table}]",
            'pgsql', 'sqlite' => "\"{$table}\"",
            default  => "`{$table}`",
        };

        // Gesamtzahl in Quell-Tabelle ermitteln
        $countStmt = $source->query("SELECT COUNT(*) FROM {$sourceTableQuoted}");
        $total = (int) $countStmt->fetchColumn();

        if ($total === 0 || $offset >= $total) {
            return [
                'table'       => $table,
                'offset'      => $offset,
                'limit'       => $limit,
                'transferred' => 0,
                'total'       => $total,
                'is_finished' => true,
            ];
        }

        // Chunk aus Quelltabelle abrufen (geordnet)
        $limit = max(1, min(5000, $limit));
        $offset = max(0, $offset);
        $fetchStmt = $source->prepare("SELECT * FROM {$sourceTableQuoted} ORDER BY 1 ASC LIMIT :limit OFFSET :offset");
        $fetchStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $fetchStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $fetchStmt->execute();

        $rows = $fetchStmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            return [
                'table'       => $table,
                'offset'      => $offset,
                'limit'       => $limit,
                'transferred' => 0,
                'total'       => $total,
                'is_finished' => true,
            ];
        }

        $firstRow = $rows[0];
        $columns = array_keys($firstRow);

        // Dialekt-spezifisches Spalten-Quoting für INSERT
        $quotedColumns = array_map(function (string $col) use ($targetDriver): string {
            return match ($targetDriver) {
                'sqlsrv' => "[{$col}]",
                'pgsql'  => "\"{$col}\"",
                default  => "`{$col}`",
            };
        }, $columns);

        $placeholders = array_map(fn($col) => ':' . $col, $columns);
        $tableNameQuoted = match ($targetDriver) {
            'sqlsrv' => "[{$table}]",
            'pgsql'  => "\"{$table}\"",
            default  => "`{$table}`",
        };

        // Vorbereitung Zieldatenbank für Fremdschlüssel/Identity-Einfügungen
        if ($targetDriver === 'sqlsrv') {
            try {
                // Ermöglicht zirkuläre Fremdschlüssel (z. B. service_centers <-> users) beim Chunk-Transfer (ARCH-07)
                $target->exec("ALTER TABLE [{$table}] NOCHECK CONSTRAINT ALL;");
            } catch (Throwable) {
            }
            try {
                $target->exec("SET IDENTITY_INSERT [{$table}] ON;");
            } catch (Throwable) {
                // Keine Identity-Spalte vorhanden, ignorieren
            }
        } elseif ($targetDriver === 'pgsql') {
            try {
                $target->exec("SET session_replication_role = 'replica';");
            } catch (Throwable) {
                // Fallback falls keine Superuser-Rechte vorhanden
            }
        } elseif ($targetDriver === 'mysql') {
            $target->exec("SET FOREIGN_KEY_CHECKS = 0;");
        }

        $transferred = 0;
        try {
            $insertSql = "INSERT INTO {$tableNameQuoted} (" . implode(', ', $quotedColumns) . ") VALUES (" . implode(', ', $placeholders) . ")";
            $insertStmt = $target->prepare($insertSql);

            foreach ($rows as $row) {
                $params = [];
                foreach ($row as $k => $v) {
                    $params[':' . $k] = $v;
                }
                $insertStmt->execute($params);
                $transferred++;
            }
        } finally {
            // Bereinigung nach Einfügung garantiert ausführen
            if ($targetDriver === 'sqlsrv') {
                try {
                    $target->exec("SET IDENTITY_INSERT [{$table}] OFF;");
                } catch (Throwable) {
                }
                try {
                    $target->exec("ALTER TABLE [{$table}] WITH NOCHECK CHECK CONSTRAINT ALL;");
                } catch (Throwable) {
                }
            } elseif ($targetDriver === 'pgsql') {
                try {
                    $target->exec("SET session_replication_role = 'origin';");
                    if (in_array('id', $columns, true)) {
                        $target->exec("SELECT setval(pg_get_serial_sequence('\"{$table}\"', 'id'), coalesce(max(\"id\"), 1)) FROM \"{$table}\";");
                    }
                } catch (Throwable) {
                }
            } elseif ($targetDriver === 'mysql') {
                try {
                    $target->exec("SET FOREIGN_KEY_CHECKS = 1;");
                } catch (Throwable) {
                }
            }
        }

        $isFinished = ($offset + $transferred) >= $total;

        return [
            'table'       => $table,
            'offset'      => $offset,
            'limit'       => $limit,
            'transferred' => $transferred,
            'total'       => $total,
            'is_finished' => $isFinished,
        ];
    }

    // =========================================================================
    // 3. ABSCHLUSS-VALIDIERUNG & ATOMARE .ENV-UMSCHALTUNG
    // =========================================================================

    /**
     * Schritt 5: Validiert Zeilenzahlen, schreibt .env um, beendet Wartungsmodus und loggt Audit-Trail.
     *
     * @param array<string, mixed> $targetConfig
     * @return array{success: bool, discrepancies: array<string, array{source: int, target: int}>, message: string}
     */
    public function validateAndFinalize(
        array $targetConfig,
        int $actorUserId,
        string $ip,
        string $userAgent,
        ?PDO $sourcePdo = null,
        ?PDO $targetPdo = null
    ): array {
        if ($targetPdo === null) {
            $this->validateTargetConfig($targetConfig, 'Live-Datenbank-Migration (Finalisierung)');
        }

        $source = $sourcePdo ?? Database::getConnection();
        $target = $targetPdo ?? Database::createConnection($targetConfig);
        $targetDriver = strtolower((string) ($targetConfig['driver'] ?? 'mysql'));

        $fetchCount = function (PDO $pdo, string $sql): int {
            $stmt = $pdo->prepare($sql);
            if ($stmt !== false && $stmt->execute()) {
                return (int) $stmt->fetchColumn();
            }
            $queryStmt = $pdo->query($sql);
            return $queryStmt !== false ? (int) $queryStmt->fetchColumn() : 0;
        };

        // 1. Zähl-Validierung aller Tabellen
        $discrepancies = [];
        foreach (self::TRANSFER_ORDER as $table) {
            $sourceQ = ($source instanceof DatabaseConnection && $source->getDriverName() !== 'mysql')
                ? "SELECT COUNT(*) FROM \"{$table}\""
                : "SELECT COUNT(*) FROM `{$table}`";
            $targetQ = match ($targetDriver) {
                'sqlsrv' => "SELECT COUNT(*) FROM [{$table}]",
                'pgsql'  => "SELECT COUNT(*) FROM \"{$table}\"",
                default  => "SELECT COUNT(*) FROM `{$table}`",
            };

            $sourceCount = $fetchCount($source, $sourceQ);
            $targetCount = $fetchCount($target, $targetQ);

            if ($sourceCount !== $targetCount) {
                $discrepancies[$table] = [
                    'source' => $sourceCount,
                    'target' => $targetCount,
                ];
            }
        }

        if (!empty($discrepancies)) {
            return [
                'success'       => false,
                'discrepancies' => $discrepancies,
                'message'       => 'Validierungsfehler: Es wurden Abweichungen in den Zeilenzahlen zwischen Quell- und Zieldatenbank festgestellt.',
            ];
        }

        // 2. .env Datei umschreiben
        $envWritten = $this->updateEnvFile($targetConfig);
        $env = DeploymentEnvironment::detectCurrent(
            driver:          $targetDriver,
            dbHost:          (string) ($targetConfig['host'] ?? ''),
            composeProfiles: (string) Env::get('COMPOSE_PROFILES', ''),
        );

        // 3. Wartungsmodus deaktivieren
        $this->setMaintenanceMode(false);

        // 4. Audit-Log dokumentieren
        if ($this->auditLogger !== null) {
            try {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'system_database',
                    entityId:    1,
                    action:      'database.migrated',
                    oldValues:   [
                        'driver' => Database::getDriver(),
                        'host'   => (string) Env::get('DB_HOST', '127.0.0.1'),
                    ],
                    newValues:   [
                        'driver'   => $targetDriver,
                        'host'     => (string) ($targetConfig['host'] ?? ''),
                        'database' => (string) ($targetConfig['database'] ?? ''),
                        'port'     => (string) ($targetConfig['port'] ?? ''),
                    ],
                    ipAddress:   $ip,
                    userAgent:   $userAgent,
                ));
            } catch (Throwable $e) {
                error_log('Audit-Log für Datenbankmigration konnte nicht geschrieben werden: ' . $e->getMessage());
            }
        }

        $message = "Live-Migration erfolgreich abgeschlossen! Die Anwendung wurde auf {$targetDriver} umgestellt.";
        $nextAction = null;
        if ($env->isDocker()) {
            if (!$envWritten) {
                $message = "Datenbank-Transfer erfolgreich abgeschlossen ({$targetDriver}), aber .env ist im Container schreibgeschützt. Bitte DB_* auf dem Host aktualisieren und Container neu erzeugen.";
                $nextAction = 'Host-.env aktualisieren und `docker compose up -d --force-recreate app worker` ausführen.';
            } else {
                $message = "Live-Migration abgeschlossen ({$targetDriver}) und .env aktualisiert. Erzeuge die Docker-Container neu, damit app & worker die neuen Umgebungsvariablen laden.";
                $nextAction = 'docker compose up -d --force-recreate app worker';
            }
        } elseif (!$envWritten) {
            $message = "Datenbank-Transfer erfolgreich abgeschlossen ({$targetDriver}), aber .env konnte nicht automatisch geschrieben werden. Bitte DB_* manuell in .env aktualisieren.";
            $nextAction = '.env manuell anpassen und Webserver/Worker neu laden.';
        }

        return [
            'success'     => true,
            'discrepancies' => [],
            'env_written' => $envWritten,
            'is_docker'   => $env->isDocker(),
            'environment' => $env->value,
            'next_action' => $nextAction,
            'message'     => $message,
        ];
    }

    /**
     * Schreibt die .env-Datei atomar mit den neuen Datenbankparametern um.
     *
     * @param array<string, mixed> $newConfig
     */
    public function updateEnvFile(array $newConfig): bool
    {
        \App\Core\DemoMode::assertNotDemoMode('Live-Datenbank-Migration (.env-Umschaltung)');

        $envPath = $this->basePath . '/.env';
        if (!file_exists($envPath) && file_exists($this->basePath . '/.env.serviceanker')) {
            $envPath = $this->basePath . '/.env.serviceanker';
        }

        if ((file_exists($envPath) && !is_writable($envPath)) || (!file_exists($envPath) && !is_writable($this->basePath))) {
            return false;
        }

        $driver   = strtolower(trim((string) ($newConfig['driver'] ?? 'mysql')));
        if (!in_array($driver, ['mysql', 'pgsql', 'sqlsrv'], true)) {
            return false;
        }
        $host     = (string) ($newConfig['host'] ?? '127.0.0.1');
        $port     = (string) ($newConfig['port'] ?? ($driver === 'sqlsrv' ? '1433' : ($driver === 'pgsql' ? '5432' : '3306')));
        $database = (string) ($newConfig['database'] ?? 'serviceanker');
        $username = (string) ($newConfig['username'] ?? '');
        $password = (string) ($newConfig['password'] ?? '');

        foreach ([$host, $port, $database, $username, $password] as $val) {
            if (preg_match('/[\r\n\0]/', $val) === 1) {
                return false;
            }
        }

        // Compose-Profile anpassen: Externe DB schaltet 'local-db' ab
        $isExternal = ($driver !== 'mysql') || ($host !== 'db' && $host !== '127.0.0.1' && $host !== 'localhost');

        $updates = [
            'DB_DRIVER'   => $driver,
            'DB_HOST'     => $host,
            'DB_PORT'     => (string) max(1, min(65535, (int) $port)),
            'DB_DATABASE' => $database,
            'DB_USERNAME' => $username,
            'DB_PASSWORD' => $password,
        ];

        if (isset($newConfig['trust_server_certificate'])) {
            $updates['DB_TRUST_SERVER_CERTIFICATE'] = ($newConfig['trust_server_certificate'] === true || $newConfig['trust_server_certificate'] === 'true') ? 'true' : 'false';
        }
        if (isset($newConfig['encrypt'])) {
            $updates['DB_ENCRYPT'] = ($newConfig['encrypt'] === true || $newConfig['encrypt'] === 'true') ? 'true' : 'false';
        }
        if (isset($newConfig['ssl_mode'])) {
            $sslMode = strtolower(trim((string) $newConfig['ssl_mode']));
            $allowedSslModes = ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'];
            $updates['DB_SSL_MODE'] = in_array($sslMode, $allowedSslModes, true) ? $sslMode : 'require';
        }

        $lines = file_exists($envPath) ? (file($envPath, FILE_IGNORE_NEW_LINES) ?: []) : [];
        $appliedKeys = [];

        $newLines = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                $newLines[] = $line;
                continue;
            }

            [$key] = explode('=', $trimmed, 2);
            $key = trim($key);

            if (array_key_exists($key, $updates)) {
                $val = $this->formatEnvValue($updates[$key]);
                $newLines[] = "{$key}={$val}";
                $appliedKeys[] = $key;
            } elseif ($key === 'COMPOSE_PROFILES' && $isExternal) {
                // Bei externer Datenbank lokales Profil entfernen
                $currentProfiles = (string) Env::get('COMPOSE_PROFILES', '');
                $cleaned = str_replace(['local-db', ',,'], '', $currentProfiles);
                $cleaned = trim($cleaned, ',');
                $newLines[] = "COMPOSE_PROFILES={$cleaned}";
            } else {
                $newLines[] = $line;
            }
        }

        // Fehlende Schlüssel am Ende anhängen
        foreach ($updates as $key => $val) {
            if (!in_array($key, $appliedKeys, true)) {
                $formattedVal = $this->formatEnvValue($val);
                $newLines[] = "{$key}={$formattedVal}";
            }
        }

        $envContent = implode("\n", $newLines) . "\n";
        $tmpEnvPath = $envPath . '.tmp.' . bin2hex(random_bytes(6));
        // TOCTOU-Schutz (MED-16): Temp-Datei vor dem Schreiben von Secrets restriktiv mit 0600 anlegen
        $oldUmask = umask(0077);
        try {
            $fp = @fopen($tmpEnvPath, 'xb');
            if ($fp === false) {
                return false;
            }
            @chmod($tmpEnvPath, 0600);
            $written = fwrite($fp, $envContent);
            fflush($fp);
            fclose($fp);
            if ($written === false) {
                @unlink($tmpEnvPath);
                return false;
            }
        } finally {
            umask($oldUmask);
        }
        if (!@rename($tmpEnvPath, $envPath)) {
            @unlink($tmpEnvPath);
            @chmod($envPath, 0600);
            $written = @file_put_contents($envPath, $envContent);
            if ($written === false) {
                return false;
            }
        }
        @chmod($envPath, 0600);

        // Umgebung im aktuellen Laufzeit-Prozess aktualisieren
        foreach ($updates as $k => $v) {
            putenv("{$k}={$v}");
            $_ENV[$k] = $v;
        }

        Database::resetInstance();
        return true;
    }

    /**
     * Formatiert einen .env-Wert sicher mit Quoting bei Sonderzeichen (SA-L01).
     */
    private function formatEnvValue(string $value): string
    {
        $sanitized = str_replace(["\0", "\r", "\n"], '', $value);
        if ($sanitized !== '' && preg_match('/[\s#"\'$=\\\\]/', $sanitized) !== 1) {
            return $sanitized;
        }
        return '"' . strtr($sanitized, ['\\' => '\\\\', '"' => '\\"', '$' => '\\$']) . '"';
    }
}
