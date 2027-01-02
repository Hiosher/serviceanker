<?php
declare(strict_types=1);

namespace App\Core;

use App\Enums\CiAccessControlStatus;
use App\Enums\CiNetworkExposure;
use App\Enums\CiRelationType;
use App\Enums\CiSecurityCriticality;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\ImportExportDomain;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmRiskLevel;
use App\Enums\LicenseModel;
use App\Enums\LocationType;
use App\Enums\ServiceCenterSupportLevel;
use App\Enums\SystemModule;
use App\Repositories\AuditLogRepository;
use App\Services\DataPackageService;
use App\Services\ImportExport\DomainImportExportCapabilitiesInterface;
use App\Services\ImportExport\DomainImportExportHandlerInterface;
use BackedEnum;
use PDO;
use PDOStatement;

/**
 * Automatisierter Drift- & Vollständigkeits-Wächter für das Import-/Export-Modul (Check #16, F-136).
 *
 * Erkennt automatisch, wenn fachliche Änderungen in Domänen-Tabellen, Enums, Systemmodulen
 * oder Handlern Anpassungen am Import-/Export- bzw. Datenpaket-Modul erfordern:
 * 1. Registry-, Domain- & Paket-Topologie-Sync: Jeder `*ImportExportHandler` in `public/index.php`,
 *    jede `ImportExportDomain` und jedes Zielobjekt in `DataPackageService::TOPOLOGICAL_ORDER` +
 *    `PRESET_DEFINITIONS['full_system_snapshot']` sowie `ENTITY_TABLE_MAP` müssen deckungsgleich sein.
 * 2. SQL-Schema-Drift über alle 16 Zielobjekt-Tabellen (`database/migrations/*.sql`): Jede Spalte
 *    muss entweder direkt als Feld in `getAvailableFields()`, über `COLUMN_TO_FIELD_MAP` oder als
 *    begründete Ausnahme in `EXCLUDED_COLUMNS` erfasst sein (inkl. Erkennung veralteter Einträge).
 * 3. Domänen-Enum-Parität: Alle 15 fachlichen Backed Enums müssen vollständig in den jeweiligen
 *    Handler-`options` abgebildet sein.
 * 4. SystemModule-Abdeckung: Jedes neue `SystemModule` löst eine bewusste Prüfpflicht aus.
 * 5. Handler-Vertrags- & Secret-Schutz-Invarianten (`getDefaultMatchingKey`, `getSampleRows`,
 *    `getFieldAliases`, striktes Export-Verbot für Passwort-/MFA-Spalten).
 */
final class ImportExportSchemaSyncValidator
{
    /**
     * Kanonische Zuordnung aller Import-/Export-Zielobjekte zu ihrer primären SQL-Tabelle.
     *
     * @var array<string, string> `<domain>:<entity_type>` => `<sql_table>`
     */
    public const ENTITY_TABLE_MAP = [
        'locations:location'            => 'locations',
        'users:user'                    => 'users',
        'users:custom_group'            => 'custom_groups',
        'service_desk:service_center'   => 'service_centers',
        'service_desk:ticket_category'  => 'ticket_categories',
        'service_desk:canned_response'  => 'canned_responses',
        'irm:org_position'              => 'org_positions',
        'irm:user_position'             => 'user_positions',
        'cmdb:configuration_item'       => 'configuration_items',
        'cmdb:ci_relationship'          => 'ci_relationships',
        'contracts:contract'            => 'contracts',
        'contracts:software_license'    => 'software_licenses',
        'irm:irm_entitlement'           => 'irm_entitlements',
        'irm:position_entitlement'      => 'irm_position_entitlements',
        'irm:irm_user_entitlement'      => 'irm_user_entitlements',
        'knowledge:kb_article'          => 'kb_articles',
    ];

    /**
     * Explizite Zuordnung von Fremdschlüssel-/Struktur-Spalten zu ihren fachlichen Import-/Export-Feldern.
     *
     * @var array<string, array<string, list<string>>> `<table>` => `<sql_column>` => list of handler field keys
     */
    public const COLUMN_TO_FIELD_MAP = [
        'locations' => [
            'parent_id' => ['parent_code', 'parent_path'],
        ],
        'users' => [
            'role_id'     => ['role_slug'],
            'location_id' => ['location_path'],
        ],
        'canned_responses' => [
            'service_center_id' => ['service_center_slug'],
        ],
        'org_positions' => [
            'supervisor_position_id' => ['supervisor_position_code'],
        ],
        'user_positions' => [
            'user_id'     => ['user_email'],
            'position_id' => ['position_code'],
        ],
        'configuration_items' => [
            'owner_id'                        => ['owner_email'],
            'assigned_user_id'                => ['assigned_user_email'],
            'business_owner_id'               => ['business_owner_email'],
            'access_manager_id'               => ['access_manager_email'],
            'business_owner_position_id'      => ['business_owner_position_code'],
            'technical_owner_position_id'     => ['technical_owner_position_code'],
            'access_manager_position_id'      => ['access_manager_position_code'],
            'location_id'                     => ['location_path'],
            'first_level_service_center_id'   => ['first_level_service_center_slug'],
            'second_level_service_center_id'  => ['second_level_service_center_slug'],
            'attributes'                      => ['serial_number'],
        ],
        'ci_relationships' => [
            'parent_ci_id' => ['parent_ci'],
            'child_ci_id'  => ['child_ci'],
        ],
        'contracts' => [
            'responsible_user_id' => ['responsible_user_email'],
        ],
        'software_licenses' => [
            'contract_id' => ['contract_number'],
        ],
        'irm_entitlements' => [
            'ci_id' => ['ci_name'],
        ],
        'irm_position_entitlements' => [
            'position_id'    => ['position_code'],
            'entitlement_id' => ['entitlement_identifier'],
        ],
        'irm_user_entitlements' => [
            'user_id'            => ['user_email'],
            'entitlement_id'     => ['entitlement_identifier'],
            'source_position_id' => ['source_position_code'],
        ],
        'kb_articles' => [
            'author_id' => ['author_email'],
        ],
    ];

    /**
     * Bewusst und begründet vom Import/Export ausgeschlossene Spalten (Primärschlüssel, Zeitstempel,
     * Geheimnisse/Credentials, IdP-/Sync-Metadaten, Laufzeit-Zähler oder abgeleitete Felder).
     *
     * Jede neue fachliche Spalte, die weder im Handler noch hier steht, lässt Check #16 sofort fehlschlagen.
     *
     * @var array<string, array<string, string>>
     */
    public const EXCLUDED_COLUMNS = [
        'locations' => [
            'id'         => 'Technischer Primärschlüssel',
            'created_at' => 'Automatischer Zeitstempel',
            'updated_at' => 'Automatischer Zeitstempel',
        ],
        'users' => [
            'id'                       => 'Technischer Primärschlüssel',
            'password_hash'            => 'Sicherheitskritisch: Passwort-Hash darf niemals exportiert/importiert werden',
            'totp_secret_encrypted'    => 'Sicherheitskritisch: MFA-Secret darf niemals exportiert/importiert werden',
            'totp_recovery_codes_hash' => 'Sicherheitskritisch: MFA-Recovery-Hashes dürfen niemals exportiert/importiert werden',
            'totp_enabled'             => 'Sicherheits-/MFA-Laufzeitstatus',
            'last_totp_time_step'      => 'MFA-Replay-Schutz-Laufzeitwert',
            'failed_login_attempts'    => 'Sicherheits-/Lockout-Laufzeitwert',
            'locked_until'             => 'Sicherheits-/Lockout-Laufzeitwert',
            'last_login_at'            => 'Laufzeit-Audit-Zeitstempel',
            'must_change_password'     => 'Sicherheitsflag (bei Neuanlage per Import automatisch 1)',
            'auth_source'              => 'Nur im Export sichtbar; Identitätsquelle wird durch Authentifizierungs-Backend gesteuert',
            'ldap_guid'                => 'Externer Verzeichnisdienst-Sync-Schlüssel (LDAP)',
            'ldap_dn'                  => 'Externer Verzeichnisdienst-Sync-Schlüssel (LDAP)',
            'ldap_synced_at'           => 'Externer Verzeichnisdienst-Sync-Zeitstempel',
            'oidc_sub'                 => 'Externer IdP-Subject-Schlüssel (OIDC)',
            'scim_external_id'         => 'Externer IdP-Sync-Schlüssel (SCIM 2.0)',
            'is_anonymized'            => 'DSGVO-Sperrflag (anonymisierte Konten werden strikt ausgeschlossen)',
            'anonymized_at'            => 'DSGVO-Protokollzeitstempel',
            'deactivated_at'           => 'Deaktivierungs-Audit-Zeitstempel',
            'deactivated_by_user_id'   => 'Deaktivierungs-Audit-Akteur',
            'ui_preferences'           => 'Benutzerlokale UI-Präferenzen (JSON)',
            'created_at'               => 'Automatischer Zeitstempel',
            'updated_at'               => 'Automatischer Zeitstempel',
        ],
        'custom_groups' => [
            'id'         => 'Technischer Primärschlüssel',
            'created_at' => 'Automatischer Zeitstempel',
            'updated_at' => 'Automatischer Zeitstempel',
        ],
        'service_centers' => [
            'id'                        => 'Technischer Primärschlüssel',
            'default_sla_profile_id'    => 'Instanzspezifische SLA-Profil-Verknüpfung (separate SLA-Konfiguration)',
            'decommissioned_at'         => 'Lebenszyklus-Audit-Zeitstempel (Außerbetriebnahme)',
            'decommissioned_by_user_id' => 'Lebenszyklus-Audit-Akteur (Außerbetriebnahme)',
            'decommission_reason'       => 'Lebenszyklus-Audit-Begründung',
            'created_at'                => 'Automatischer Zeitstempel',
            'updated_at'                => 'Automatischer Zeitstempel',
        ],
        'ticket_categories' => [
            'id'         => 'Technischer Primärschlüssel',
            'created_at' => 'Automatischer Zeitstempel',
            'updated_at' => 'Automatischer Zeitstempel',
        ],
        'canned_responses' => [
            'id'                 => 'Technischer Primärschlüssel',
            'created_by_user_id' => 'Ersteller-Audit-Referenz (beim Import ausführender Benutzer)',
            'created_at'         => 'Automatischer Zeitstempel',
            'updated_at'         => 'Automatischer Zeitstempel',
        ],
        'org_positions' => [
            'id'         => 'Technischer Primärschlüssel',
            'created_at' => 'Automatischer Zeitstempel',
            'updated_at' => 'Automatischer Zeitstempel',
        ],
        'user_positions' => [
            'id'         => 'Technischer Primärschlüssel',
            'created_at' => 'Automatischer Zeitstempel',
        ],
        'configuration_items' => [
            'id'                     => 'Technischer Primärschlüssel',
            'barcode_data'           => 'Automatisch abgeleitete QR-/Barcode-Nutzlast',
            'last_discovery_sync_at' => 'Technischer Discovery-Zeitstempel',
            'external_source'        => 'Federated External-CMDB-Connector-Status (F-045)',
            'external_id'            => 'Federated External-CMDB-Connector-Fremdschlüssel (F-045)',
            'external_url'           => 'Federated External-CMDB-Connector-Deep-Link (F-045)',
            'sync_status'            => 'Federated External-CMDB-Connector-Sync-Status (F-045)',
            'last_synced_at'         => 'Federated External-CMDB-Connector-Sync-Zeitstempel (F-045)',
            'external_sync_hash'     => 'Federated External-CMDB-Connector-Hash (F-045)',
            'created_at'             => 'Automatischer Zeitstempel',
            'updated_at'             => 'Automatischer Zeitstempel',
        ],
        'ci_relationships' => [
            'id'         => 'Technischer Primärschlüssel',
            'created_at' => 'Automatischer Zeitstempel',
        ],
        'contracts' => [
            'id'         => 'Technischer Primärschlüssel',
            'created_at' => 'Automatischer Zeitstempel',
            'updated_at' => 'Automatischer Zeitstempel',
        ],
        'software_licenses' => [
            'id'         => 'Technischer Primärschlüssel',
            'created_at' => 'Automatischer Zeitstempel',
            'updated_at' => 'Automatischer Zeitstempel',
        ],
        'irm_entitlements' => [
            'id'                        => 'Technischer Primärschlüssel',
            'is_auto_provisionable'     => 'Legacy-Flag (durch provisioning_type abgelöst)',
            'provisioning_connector_id' => 'Instanzspezifische Konnektor-FK (für internal_serviceanker automatisch aufgelöst)',
            'created_at'                => 'Automatischer Zeitstempel',
            'updated_at'                => 'Automatischer Zeitstempel',
        ],
        'irm_position_entitlements' => [
            'id'         => 'Technischer Primärschlüssel',
            'created_at' => 'Automatischer Zeitstempel',
        ],
        'irm_user_entitlements' => [
            'id'                => 'Technischer Primärschlüssel',
            'ticket_id'         => 'Transaktionale Provisionierungs-Ticket-Referenz',
            'last_certified_at' => 'Rezertifizierungs-Audit-Zeitstempel',
            'last_certified_by' => 'Rezertifizierungs-Audit-Prüfer',
            'created_at'        => 'Automatischer Zeitstempel',
            'updated_at'        => 'Automatischer Zeitstempel',
        ],
        'kb_articles' => [
            'id'            => 'Technischer Primärschlüssel',
            'view_count'    => 'Laufzeit-Aufrufzähler',
            'helpful_count' => 'Laufzeit-Bewertungszähler',
            'created_at'    => 'Automatischer Zeitstempel',
            'updated_at'    => 'Automatischer Zeitstempel',
        ],
    ];

    /**
     * Fachliche Backed Enums, deren Werte 1:1 in den jeweiligen Handler-`options` gepflegt sein müssen.
     *
     * @var list<array{target: string, field: string, enum: class-string<BackedEnum>}>
     */
    public const ENUM_FIELD_BINDINGS = [
        ['target' => 'locations:location',          'field' => 'type',                  'enum' => LocationType::class],
        ['target' => 'cmdb:configuration_item',     'field' => 'type',                  'enum' => CiType::class],
        ['target' => 'cmdb:configuration_item',     'field' => 'status',                'enum' => CiStatus::class],
        ['target' => 'cmdb:configuration_item',     'field' => 'access_control_status', 'enum' => CiAccessControlStatus::class],
        ['target' => 'cmdb:configuration_item',     'field' => 'security_criticality',  'enum' => CiSecurityCriticality::class],
        ['target' => 'cmdb:configuration_item',     'field' => 'network_exposure',      'enum' => CiNetworkExposure::class],
        ['target' => 'cmdb:ci_relationship',        'field' => 'relation_type',         'enum' => CiRelationType::class],
        ['target' => 'contracts:contract',          'field' => 'contract_type',         'enum' => ContractType::class],
        ['target' => 'contracts:contract',          'field' => 'status',                'enum' => ContractStatus::class],
        ['target' => 'contracts:software_license',  'field' => 'license_model',         'enum' => LicenseModel::class],
        ['target' => 'irm:irm_entitlement',         'field' => 'risk_level',            'enum' => IrmRiskLevel::class],
        ['target' => 'irm:irm_entitlement',         'field' => 'provisioning_type',     'enum' => IrmProvisioningType::class],
        ['target' => 'irm:irm_user_entitlement',    'field' => 'assignment_type',       'enum' => IrmAssignmentType::class],
        ['target' => 'irm:irm_user_entitlement',    'field' => 'status',                'enum' => IrmEntitlementStatus::class],
        ['target' => 'service_desk:service_center', 'field' => 'support_level',         'enum' => ServiceCenterSupportLevel::class],
    ];

    /**
     * Bewusste Klassifikation aller SystemModule (Stammdaten-Domäne vs. transaktional/nicht für Massen-Import).
     * Jedes neue `SystemModule` muss hier explizit bewertet werden.
     *
     * @var array<string, array{domain: ?string, reason: string}>
     */
    public const SYSTEM_MODULE_COVERAGE = [
        'cmdb'                            => ['domain' => 'cmdb',         'reason' => 'Abgedeckt über CmdbImportExportHandler (configuration_item, ci_relationship)'],
        'irm'                             => ['domain' => 'irm',          'reason' => 'Abgedeckt über IrmImportExportHandler (5 IRM-Zielobjekte)'],
        'knowledge_base'                  => ['domain' => 'knowledge',    'reason' => 'Abgedeckt über KnowledgeImportExportHandler (kb_article)'],
        'contract_and_license_management' => ['domain' => 'contracts',    'reason' => 'Abgedeckt über ContractImportExportHandler (contract, software_license)'],
        'canned_responses_macros'         => ['domain' => 'service_desk', 'reason' => 'Textbausteine abgedeckt über ServiceDeskImportExportHandler (canned_response)'],
        'ticketing'                       => ['domain' => null,           'reason' => 'Transaktionale Vorgänge/Tickets (Stammdaten wie Kategorien & Service-Center laufen über service_desk)'],
        'change_management'               => ['domain' => null,           'reason' => 'Transaktionale CAB-Workflows/Changes (kein Stammdaten-Massenimport)'],
        'problem_management'              => ['domain' => null,           'reason' => 'Transaktionale RCA-/Problem-Vorgänge (kein Stammdaten-Massenimport)'],
        'major_incidents'                 => ['domain' => null,           'reason' => 'Transaktionale Krisen-/War-Room-Vorgänge'],
        'app_procurement'                 => ['domain' => null,           'reason' => 'Mehrstufige Beschaffungs-Workflows/Blueprints (eigener JSON-Blueprint-Export vorhanden)'],
        'status_page'                     => ['domain' => null,           'reason' => 'Transaktionale Wartungsfenster & Statusmeldungen'],
        'reporting_csat'                  => ['domain' => null,           'reason' => 'Auswertungs-/KPI-Modul mit eigenen Revisions-Exporten'],
        'ai_assistant'                    => ['domain' => null,           'reason' => 'KI-Assistenz-Konfiguration (keine fachlichen Massen-Stammdaten)'],
        'scim'                            => ['domain' => null,           'reason' => 'Echtzeit-IdP-Provisioning-API (Benutzer-Stammdaten laufen über users)'],
        'self_service_orders'             => ['domain' => null,           'reason' => 'Self-Service-Ansicht über transaktionale Vorgänge'],
        'vulnerability_management'        => ['domain' => null,           'reason' => 'Eigene Scanner-/SBOM-/CSAF-Ingest-Pipelines statt generischem CSV-Stammdaten-Import'],
    ];

    /**
     * Spalten, die aus Sicherheitsgründen niemals als Benutzer-Import-/Export-Feld erscheinen dürfen.
     *
     * @var list<string>
     */
    public const FORBIDDEN_USER_FIELDS = [
        'password_hash',
        'password',
        'totp_secret_encrypted',
        'totp_recovery_codes_hash',
        'failed_login_attempts',
        'locked_until',
        'remember_token',
    ];

    /**
     * Führt die vollständige Drift- und Synchronisationsprüfung gegen das Arbeitsverzeichnis aus.
     *
     * @return array{
     *     ok: bool,
     *     violations: list<string>,
     *     stats: array{
     *         domains: int,
     *         entities: int,
     *         tables: int,
     *         columns_checked: int,
     *         enums_checked: int,
     *         modules_checked: int
     *     }
     * }
     */
    public static function validate(string $rootDir): array
    {
        $violations = [];
        $handlers = self::instantiateDiscoveredHandlers($rootDir, $violations);

        // 1. Registry-, Domain- & DataPackageService-Topologie-Sync
        $entityHandlers = self::validateRegistryDomainsAndPackageOrder($rootDir, $handlers, $violations);

        // 2. SQL-Schema-Drift über alle Zielobjekt-Tabellen
        $schemaColumns = self::extractTableColumnsFromMigrations($rootDir . '/database/migrations');
        $columnsChecked = self::validateSchemaCoverage($schemaColumns, $entityHandlers, $violations);

        // 3. Domänen-Enum-Optionen-Sync
        $enumsChecked = self::validateEnumBindings($entityHandlers, $violations);

        // 4. SystemModule-Abdeckung
        $modulesChecked = self::validateSystemModuleCoverage(SystemModule::cases(), self::SYSTEM_MODULE_COVERAGE, $violations);

        // 5. Handler-Vertrags- & Secret-Schutz-Invarianten
        self::validateHandlerContractsAndSecrets($entityHandlers, $violations);

        return [
            'ok'         => $violations === [],
            'violations' => $violations,
            'stats'      => [
                'domains'         => count($handlers),
                'entities'        => count($entityHandlers),
                'tables'          => count(self::ENTITY_TABLE_MAP),
                'columns_checked' => $columnsChecked,
                'enums_checked'   => $enumsChecked,
                'modules_checked' => $modulesChecked,
            ],
        ];
    }

    /**
     * Rekonstruiert alle aktiven Spalten jeder überwachten Tabelle aus `database/migrations/*.sql`.
     *
     * @param list<string>|null $tables
     * @return array<string, list<string>>
     */
    public static function extractTableColumnsFromMigrations(string $migrationsDir, ?array $tables = null): array
    {
        $targetTables = $tables ?? array_values(array_unique(array_values(self::ENTITY_TABLE_MAP)));
        $colsByTable = array_fill_keys($targetTables, []);

        $files = glob(rtrim($migrationsDir, '/\\') . '/*.sql') ?: [];
        sort($files);

        foreach ($files as $file) {
            $sql = (string) file_get_contents($file);
            // SQL-Kommentare entfernen
            $sql = (string) preg_replace('/--[^\r\n]*/', '', $sql);
            $sql = (string) preg_replace('/\/\*.*?\*\//s', '', $sql);
            // Escaped Quotes aus bedingten MySQL-PREPARE-Migrationen (z. B. 091, 106) auflösen
            $sqlNorm = str_replace("''", "'", $sql);

            foreach ($targetTables as $table) {
                $qTable = preg_quote($table, '/');

                if (preg_match_all('/CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?\s+`?' . $qTable . '`?\s*\((.*?)\)\s*ENGINE/is', $sql, $cm)) {
                    foreach ($cm[1] as $body) {
                        foreach (explode("\n", $body) as $line) {
                            $trimmed = trim($line);
                            if ($trimmed === '' || preg_match('/^(PRIMARY|UNIQUE|KEY|INDEX|CONSTRAINT|FOREIGN|FULLTEXT|\))/i', $trimmed)) {
                                continue;
                            }
                            if (preg_match('/^`([a-zA-Z0-9_]+)`\s+/i', $trimmed, $lm)) {
                                $colsByTable[$table][$lm[1]] = true;
                            }
                        }
                    }
                }

                if (preg_match_all('/ALTER\s+TABLE\s+`?' . $qTable . '`?\s+([^;]+)/is', $sqlNorm, $am)) {
                    foreach ($am[1] as $clause) {
                        if (preg_match_all('/ADD\s+(?:COLUMN\s+)?(?:IF\s+NOT\s+EXISTS\s+)?`([a-zA-Z0-9_]+)`\s+(?!INDEX|KEY|UNIQUE|CONSTRAINT|FOREIGN)/i', $clause, $acm)) {
                            foreach ($acm[1] as $colName) {
                                $colsByTable[$table][$colName] = true;
                            }
                        }
                        if (preg_match_all('/DROP\s+(?:COLUMN\s+)?(?:IF\s+EXISTS\s+)?`([a-zA-Z0-9_]+)`/i', $clause, $dcm)) {
                            foreach ($dcm[1] as $colName) {
                                unset($colsByTable[$table][$colName]);
                            }
                        }
                    }
                }
            }
        }

        $result = [];
        foreach ($colsByTable as $table => $colMap) {
            $result[$table] = array_keys($colMap);
        }
        return $result;
    }

    /**
     * Prüft eine einzelne Tabelle gegen die verfügbaren Handler-Felder, Spalten-Mappings und Ausnahmen.
     *
     * @param list<string> $sqlColumns
     * @param array<string, mixed> $availableFields
     * @param array<string, list<string>> $columnToFieldMap
     * @param array<string, string> $excludedColumns
     * @return list<string>
     */
    public static function validateTableColumns(
        string $table,
        string $targetKey,
        array $sqlColumns,
        array $availableFields,
        array $columnToFieldMap,
        array $excludedColumns,
    ): array {
        $violations = [];
        if ($sqlColumns === []) {
            $violations[] = "Import/Export-Drift ({$targetKey}): Für Tabelle '{$table}' wurden keine SQL-Spalten in database/migrations/*.sql gefunden.";
            return $violations;
        }

        foreach ($sqlColumns as $col) {
            if (array_key_exists($col, $availableFields)) {
                continue;
            }
            if (isset($columnToFieldMap[$col])) {
                foreach ($columnToFieldMap[$col] as $mappedField) {
                    if (!array_key_exists($mappedField, $availableFields)) {
                        $violations[] = "Import/Export-Drift ({$targetKey}): Spalte '{$table}.{$col}' verweist auf nicht existierendes Handler-Feld '{$mappedField}'.";
                    }
                }
                continue;
            }
            if (isset($excludedColumns[$col]) && trim($excludedColumns[$col]) !== '') {
                continue;
            }

            $violations[] = sprintf(
                "Import/Export-Drift (%s): Neue oder unabgedeckte Spalte '%s.%s' ist weder in getAvailableFields() noch in COLUMN_TO_FIELD_MAP/EXCLUDED_COLUMNS erfasst – bitte prüfen, ob der Import-/Export-Handler (und ggf. DataPackageService) angepasst werden muss!",
                $targetKey,
                $table,
                $col
            );
        }

        // Veraltete Mappings / Ausschlüsse erkennen, falls eine Spalte gelöscht wurde
        $sqlColSet = array_flip($sqlColumns);
        foreach ($columnToFieldMap as $mappedCol => $_fields) {
            if (!isset($sqlColSet[$mappedCol])) {
                $violations[] = "Import/Export-Drift ({$targetKey}): Veraltetes Spalten-Mapping für nicht mehr existierende Spalte '{$table}.{$mappedCol}' in COLUMN_TO_FIELD_MAP.";
            }
        }
        foreach ($excludedColumns as $exclCol => $_reason) {
            if (!isset($sqlColSet[$exclCol])) {
                $violations[] = "Import/Export-Drift ({$targetKey}): Veralteter Ausschluss für nicht mehr existierende Spalte '{$table}.{$exclCol}' in EXCLUDED_COLUMNS.";
            }
        }

        return $violations;
    }

    /**
     * Prüft, ob alle Cases eines Fachbereichs-Enums in den `options` des Handler-Feldes akzeptiert werden.
     *
     * @param class-string<BackedEnum> $enumClass
     * @param array<string, mixed> $availableFields
     * @return list<string>
     */
    public static function validateEnumFieldOptions(
        string $targetKey,
        string $fieldKey,
        string $enumClass,
        array $availableFields,
    ): array {
        $violations = [];
        if (!isset($availableFields[$fieldKey]) || !is_array($availableFields[$fieldKey])) {
            $violations[] = "Import/Export-Drift ({$targetKey}): Gebundenes Enum-Feld '{$fieldKey}' ({$enumClass}) fehlt in getAvailableFields().";
            return $violations;
        }
        $options = $availableFields[$fieldKey]['options'] ?? null;
        if (!is_array($options)) {
            $violations[] = "Import/Export-Drift ({$targetKey}): Feld '{$fieldKey}' ({$enumClass}) definiert kein 'options'-Array.";
            return $violations;
        }

        $optionValues = array_map(static fn(mixed $v): string => (string) $v, $options);
        foreach ($enumClass::cases() as $case) {
            $val = (string) $case->value;
            if (!in_array($val, $optionValues, true)) {
                $violations[] = sprintf(
                    "Import/Export-Drift (%s): Enum-Wert %s::%s ('%s') fehlt in den akzeptierten Optionen von Feld '%s' – bitte Handler-Validierung und Musterdaten aktualisieren!",
                    $targetKey,
                    $enumClass,
                    $case->name,
                    $val,
                    $fieldKey
                );
            }
        }

        return $violations;
    }

    /**
     * Prüft, dass jedes `SystemModule` explizit hinsichtlich Import/Export klassifiziert wurde.
     *
     * @param list<SystemModule> $modules
     * @param array<string, array{domain: ?string, reason: string}> $coverageMap
     * @param list<string> $violations
     */
    public static function validateSystemModuleCoverage(array $modules, array $coverageMap, array &$violations): int
    {
        $moduleValues = [];
        foreach ($modules as $module) {
            $val = $module->value;
            $moduleValues[$val] = true;
            if (!isset($coverageMap[$val]) || trim((string) ($coverageMap[$val]['reason'] ?? '')) === '') {
                $violations[] = sprintf(
                    "Import/Export-Drift (SystemModule::%s): Neues Fachmodul '%s' ist nicht in ImportExportSchemaSyncValidator::SYSTEM_MODULE_COVERAGE bewertet – bitte prüfen, ob ein Import-/Export-Handler erforderlich ist oder den Ausschluss begründen!",
                    $module->name,
                    $val
                );
                continue;
            }
            $mappedDomain = $coverageMap[$val]['domain'];
            if ($mappedDomain !== null && ImportExportDomain::tryFrom($mappedDomain) === null) {
                $violations[] = "Import/Export-Drift (SystemModule::{$module->name}): Zugeordnete ImportExportDomain '{$mappedDomain}' existiert nicht.";
            }
        }

        foreach (array_keys($coverageMap) as $definedKey) {
            if (!isset($moduleValues[$definedKey])) {
                $violations[] = "Import/Export-Drift: Veralteter Eintrag '{$definedKey}' in SYSTEM_MODULE_COVERAGE (SystemModule existiert nicht mehr).";
            }
        }

        return count($modules);
    }

    /**
     * @param list<string> $violations
     * @return array<string, DomainImportExportHandlerInterface>
     */
    private static function instantiateDiscoveredHandlers(string $rootDir, array &$violations): array
    {
        $pdo = self::createOfflineStubPdo();
        $clock = new SystemClock();
        $audit = new AuditLogRepository($pdo, $clock);

        $handlersByDomain = [];
        $handlerFiles = glob(rtrim($rootDir, '/\\') . '/app/Services/ImportExport/*ImportExportHandler.php') ?: [];
        sort($handlerFiles);

        $indexPath = rtrim($rootDir, '/\\') . '/public/index.php';
        $indexSrc = is_file($indexPath) ? (string) file_get_contents($indexPath) : '';

        foreach ($handlerFiles as $file) {
            $classShort = basename($file, '.php');
            $fqcn = 'App\\Services\\ImportExport\\' . $classShort;

            if (!class_exists($fqcn)) {
                $violations[] = "Import/Export-Drift: Handler-Klasse {$fqcn} konnte nicht geladen werden.";
                continue;
            }
            if (!str_contains($indexSrc, $classShort . '::class')) {
                $violations[] = "Import/Export-Drift: Handler {$classShort} ist nicht in public/index.php (ImportExportRegistry) registriert.";
            }

            $instance = new $fqcn($pdo, $audit, $clock);
            if (!$instance instanceof DomainImportExportHandlerInterface) {
                $violations[] = "Import/Export-Drift: {$fqcn} implementiert nicht DomainImportExportHandlerInterface.";
                continue;
            }
            $handlersByDomain[$instance->getDomain()->value] = $instance;
        }

        return $handlersByDomain;
    }

    /**
     * @param array<string, DomainImportExportHandlerInterface> $handlersByDomain
     * @param list<string> $violations
     * @return array<string, array{handler: DomainImportExportHandlerInterface, domain: ImportExportDomain, entity_type: string}>
     */
    private static function validateRegistryDomainsAndPackageOrder(string $rootDir, array $handlersByDomain, array &$violations): array
    {
        $entityHandlers = [];

        // Jede ImportExportDomain muss einen registrierten Handler besitzen
        foreach (ImportExportDomain::cases() as $domain) {
            if (!isset($handlersByDomain[$domain->value])) {
                $violations[] = "Import/Export-Drift: Fachbereich ImportExportDomain::{$domain->name} ('{$domain->value}') besitzt keinen registrierten *ImportExportHandler.";
                continue;
            }
            $handler = $handlersByDomain[$domain->value];
            foreach (array_keys($handler->getSupportedEntities()) as $entityType) {
                $targetKey = $domain->value . ':' . $entityType;
                $entityHandlers[$targetKey] = [
                    'handler'     => $handler,
                    'domain'      => $domain,
                    'entity_type' => (string) $entityType,
                ];
            }
        }

        // DataPackageService::TOPOLOGICAL_ORDER & full_system_snapshot müssen exakt alle Zielobjekte enthalten
        $topo = DataPackageService::TOPOLOGICAL_ORDER;
        $fullPreset = DataPackageService::PRESET_DEFINITIONS['full_system_snapshot'] ?? [];

        foreach (array_keys($entityHandlers) as $targetKey) {
            if (!in_array($targetKey, $topo, true)) {
                $violations[] = "Import/Export-Drift: Zielobjekt '{$targetKey}' fehlt in DataPackageService::TOPOLOGICAL_ORDER – bitte topologische Abhängigkeitsreihenfolge ergänzen!";
            }
            if (!in_array($targetKey, $fullPreset, true)) {
                $violations[] = "Import/Export-Drift: Zielobjekt '{$targetKey}' fehlt im Preset DataPackageService::PRESET_DEFINITIONS['full_system_snapshot'].";
            }
            if (!isset(self::ENTITY_TABLE_MAP[$targetKey])) {
                $violations[] = "Import/Export-Drift: Zielobjekt '{$targetKey}' fehlt in ImportExportSchemaSyncValidator::ENTITY_TABLE_MAP – bitte Primärtabelle zur Schema-Überwachung hinterlegen!";
            }
        }

        foreach ($topo as $topoKey) {
            if (!isset($entityHandlers[$topoKey])) {
                $violations[] = "Import/Export-Drift: DataPackageService::TOPOLOGICAL_ORDER enthält unbekanntes Zielobjekt '{$topoKey}'.";
            }
        }
        foreach (array_keys(self::ENTITY_TABLE_MAP) as $mappedKey) {
            if (!isset($entityHandlers[$mappedKey])) {
                $violations[] = "Import/Export-Drift: ImportExportSchemaSyncValidator::ENTITY_TABLE_MAP enthält nicht mehr existierendes Zielobjekt '{$mappedKey}'.";
            }
        }

        // Sicherstellen, dass alle Preset-Keys nur gültige Zielobjekte referenzieren
        foreach (DataPackageService::PRESET_DEFINITIONS as $presetName => $keys) {
            foreach ($keys as $k) {
                if (!isset($entityHandlers[$k])) {
                    $violations[] = "Import/Export-Drift: DataPackageService::PRESET_DEFINITIONS['{$presetName}'] referenziert ungültiges Zielobjekt '{$k}'.";
                }
            }
        }

        // Prüfen, dass jede ImportExportDomain ihre data.<domain>.{import,export}-Berechtigungen im Seeder/Migrationen hat
        $permDocPath = rtrim($rootDir, '/\\') . '/docs/PERMISSIONS.md';
        if (is_file($permDocPath)) {
            $permDoc = (string) file_get_contents($permDocPath);
            foreach (ImportExportDomain::cases() as $domain) {
                foreach (['import', 'export'] as $act) {
                    $slug = "data.{$domain->value}.{$act}";
                    if (!str_contains($permDoc, $slug)) {
                        $violations[] = "Import/Export-Drift: Berechtigung '{$slug}' für Fachbereich '{$domain->value}' fehlt in docs/PERMISSIONS.md.";
                    }
                }
            }
        }

        return $entityHandlers;
    }

    /**
     * @param array<string, list<string>> $schemaColumns
     * @param array<string, array{handler: DomainImportExportHandlerInterface, domain: ImportExportDomain, entity_type: string}> $entityHandlers
     * @param list<string> $violations
     */
    private static function validateSchemaCoverage(array $schemaColumns, array $entityHandlers, array &$violations): int
    {
        $checked = 0;
        foreach (self::ENTITY_TABLE_MAP as $targetKey => $table) {
            if (!isset($entityHandlers[$targetKey])) {
                continue;
            }
            $entry = $entityHandlers[$targetKey];
            $fields = $entry['handler']->getAvailableFields($entry['entity_type']);
            $cols = $schemaColumns[$table] ?? [];
            $checked += count($cols);

            $tableViolations = self::validateTableColumns(
                table:            $table,
                targetKey:        $targetKey,
                sqlColumns:       $cols,
                availableFields:  $fields,
                columnToFieldMap: self::COLUMN_TO_FIELD_MAP[$table] ?? [],
                excludedColumns:  self::EXCLUDED_COLUMNS[$table] ?? [],
            );
            foreach ($tableViolations as $v) {
                $violations[] = $v;
            }
        }
        return $checked;
    }

    /**
     * @param array<string, array{handler: DomainImportExportHandlerInterface, domain: ImportExportDomain, entity_type: string}> $entityHandlers
     * @param list<string> $violations
     */
    private static function validateEnumBindings(array $entityHandlers, array &$violations): int
    {
        $checked = 0;
        foreach (self::ENUM_FIELD_BINDINGS as $binding) {
            $targetKey = $binding['target'];
            if (!isset($entityHandlers[$targetKey])) {
                $violations[] = "Import/Export-Drift: ENUM_FIELD_BINDINGS referenziert unbekanntes Zielobjekt '{$targetKey}'.";
                continue;
            }
            $entry = $entityHandlers[$targetKey];
            $fields = $entry['handler']->getAvailableFields($entry['entity_type']);
            foreach (self::validateEnumFieldOptions($targetKey, $binding['field'], $binding['enum'], $fields) as $v) {
                $violations[] = $v;
            }
            $checked++;
        }
        return $checked;
    }

    /**
     * @param array<string, array{handler: DomainImportExportHandlerInterface, domain: ImportExportDomain, entity_type: string}> $entityHandlers
     * @param list<string> $violations
     */
    private static function validateHandlerContractsAndSecrets(array $entityHandlers, array &$violations): void
    {
        foreach ($entityHandlers as $targetKey => $entry) {
            $handler = $entry['handler'];
            $entityType = $entry['entity_type'];
            $fields = $handler->getAvailableFields($entityType);

            if (!$handler instanceof DomainImportExportCapabilitiesInterface) {
                $violations[] = "Import/Export-Drift ({$targetKey}): Handler muss DomainImportExportCapabilitiesInterface (Filter, Musterdaten, Aliase, Matching-Key) implementieren.";
                continue;
            }

            $defaultKey = $handler->getDefaultMatchingKey($entityType);
            if ($defaultKey !== null) {
                if (!isset($fields[$defaultKey])) {
                    $violations[] = "Import/Export-Drift ({$targetKey}): Default-Matching-Key '{$defaultKey}' existiert nicht in getAvailableFields().";
                } elseif (empty($fields[$defaultKey]['is_identifier'])) {
                    $violations[] = "Import/Export-Drift ({$targetKey}): Default-Matching-Key '{$defaultKey}' muss 'is_identifier' => true tragen.";
                }
            }

            $samples = $handler->getSampleRows($entityType);
            if ($samples === []) {
                $violations[] = "Import/Export-Drift ({$targetKey}): getSampleRows() liefert keine Musterzeilen.";
            } else {
                foreach ($samples as $idx => $sampleRow) {
                    foreach (array_keys($sampleRow) as $sKey) {
                        if (!isset($fields[$sKey])) {
                            $violations[] = "Import/Export-Drift ({$targetKey}): Musterzeile #{$idx} enthält unbekanntes Feld '{$sKey}'.";
                        }
                    }
                }
            }

            foreach (array_keys($handler->getFieldAliases($entityType)) as $aliasTarget) {
                if (!isset($fields[$aliasTarget])) {
                    $violations[] = "Import/Export-Drift ({$targetKey}): Feld-Alias verweist auf nicht existierendes Zielfeld '{$aliasTarget}'.";
                }
            }

            // Security-Guard: Benutzer-Handler darf niemals Passwort-/MFA-Spalten anbieten
            if ($targetKey === 'users:user') {
                foreach (self::FORBIDDEN_USER_FIELDS as $forbidden) {
                    if (array_key_exists($forbidden, $fields)) {
                        $violations[] = "Import/Export-Sicherheit ({$targetKey}): Verbotenes Zugangsdaten-/Secret-Feld '{$forbidden}' darf niemals in getAvailableFields() enthalten sein!";
                    }
                }
            }
        }
    }

    private static function createOfflineStubPdo(): PDO
    {
        return new class extends PDO {
            public function __construct() {}

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                return new class extends PDOStatement {
                    public function execute(?array $params = null): bool { return true; }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
                    public function fetchColumn(?int $column = 0): mixed { return false; }
                };
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                return $this->prepare($query);
            }
        };
    }
}
