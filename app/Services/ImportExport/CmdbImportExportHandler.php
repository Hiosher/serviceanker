<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\Enums\CiAccessControlStatus;
use App\Enums\CiNetworkExposure;
use App\Enums\CiRelationType;
use App\Enums\CiSecurityCriticality;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\ImportExportDomain;
use App\Enums\ImportMode;
use App\Models\CustomCiType;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use App\Repositories\LocationRepository;
use App\Services\CmdbNumberingService;
use PDO;
use Throwable;

/**
 * Domänen-Handler für den strukturierten Import und Export in der CMDB (F-017, F-134, F-135).
 *
 * Unterstützt zwei Entitätstypen:
 * - `configuration_item`: Vollständige CMDB-Stammdaten inkl. hierarchischem Standortpfad (`location_path`),
 *   persönlicher Zuweisung (`assigned_user_email` inkl. Ausgabehistorie `ci_user_assignments`),
 *   Verantwortlichkeiten (Person & Stelle), Schutzbedarf/Exposition/Access-Control, 1st/2nd-Level-Service-Center,
 *   Inline-Vertragsverknüpfungen (`contract_numbers`) sowie dynamischer Typ-Vorlagen-Felder (`attr:<key>`).
 * - `ci_relationship`: Topologie- und Abhängigkeitskanten zwischen CIs (`parent_ci`, `child_ci`, `relation_type`)
 *   inkl. Selbstreferenzschutz und Dubletten-Erkennung.
 */
final class CmdbImportExportHandler implements DomainImportExportHandlerInterface, DomainImportExportCapabilitiesInterface
{
    private CmdbNumberingService $numberingService;

    /** @var array<string, int>|null */
    private ?array $locationLookupCache = null;

    /** @var array<int, string>|null */
    private ?array $locationPathByIdCache = null;

    public function __construct(
        private PDO $pdo,
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock,
        ?CmdbNumberingService $numberingService = null,
    ) {
        $this->numberingService = $numberingService ?? new CmdbNumberingService($this->pdo, $this->clock);
    }

    // =========================================================================
    // 1. METADATEN, FELDSCHEMATA & IDENTIFIKATOR-AUFLÖSUNG
    // =========================================================================

    public function getDomain(): ImportExportDomain
    {
        return ImportExportDomain::CMDB;
    }

    public function getSupportedEntities(): array
    {
        return [
            'configuration_item' => 'Configuration Items (Inventar)',
            'ci_relationship'    => 'CI-Abhängigkeiten & Topologie',
        ];
    }

    public function getAvailableFields(string $entityType): array
    {
        if ($entityType === 'ci_relationship') {
            return [
                'parent_ci' => [
                    'label'         => 'Übergeordnetes CI (CI-Nummer oder Name)',
                    'type'          => 'string',
                    'required'      => true,
                    'is_identifier' => true,
                ],
                'child_ci' => [
                    'label'         => 'Untergeordnetes CI (CI-Nummer oder Name)',
                    'type'          => 'string',
                    'required'      => true,
                    'is_identifier' => false,
                ],
                'relation_type' => [
                    'label'         => 'Beziehungstyp (depends_on, connects_to, runs_on, installed_on, backup_of)',
                    'type'          => 'enum',
                    'required'      => true,
                    'is_identifier' => false,
                    'options'       => array_map(static fn(CiRelationType $r): string => $r->value, CiRelationType::cases()),
                ],
            ];
        }

        $fields = [
            'name' => [
                'label'         => 'CI-Name / Bezeichnung',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => false,
            ],
            'asset_tag' => [
                'label'         => 'Inventarnummer (Asset Tag)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => true,
            ],
            'ci_number' => [
                'label'         => 'CI-Nummer (z. B. CI-2026-0001)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => true,
            ],
            'type' => [
                'label'         => 'CI-Typ (Standard- und benutzerdefinierte Gerätetypen)',
                'type'          => 'enum',
                'required'      => true,
                'is_identifier' => false,
                'options'       => array_map(static fn(CiType|CustomCiType $t): string => $t->value, $this->getAvailableCiTypes()),
            ],
            'status' => [
                'label'         => 'Status (operational, degraded, maintenance, decommissioned)',
                'type'          => 'enum',
                'required'      => false,
                'is_identifier' => false,
                'options'       => array_map(static fn(CiStatus $s): string => $s->value, CiStatus::cases()),
            ],
            'serial_number' => [
                'label'         => 'Seriennummer (Hardware)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => true,
            ],
            'location' => [
                'label'         => 'Standort / Raum (Freitext)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'location_path' => [
                'label'         => 'Strukturierter Standortpfad oder Kürzel (z. B. Hauptstandort › Gebäude A › Raum 204)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'ip_address' => [
                'label'         => 'IP-Adresse',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'owner_email' => [
                'label'         => 'Zuständiger Benutzer / Asset Owner (E-Mail)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'assigned_user_email' => [
                'label'         => 'Persönlich zugewiesener Benutzer (E-Mail, F-126)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'business_owner_email' => [
                'label'         => 'Fachlicher Verantwortlicher – Benutzer (E-Mail)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'business_owner_position_code' => [
                'label'         => 'Fachlicher Verantwortlicher – Stelle (Stellenkürzel)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'technical_owner_position_code' => [
                'label'         => 'Technischer Verantwortlicher – Stelle (Stellenkürzel)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'access_manager_email' => [
                'label'         => 'Berechtigungsmanager – Benutzer (E-Mail)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'access_manager_position_code' => [
                'label'         => 'Berechtigungsmanager – Stelle (Stellenkürzel)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'access_control_status' => [
                'label'         => 'Zugriffsverwaltung / Berechtigungsrelevanz (unknown, yes, no)',
                'type'          => 'enum',
                'required'      => false,
                'is_identifier' => false,
                'options'       => array_map(static fn(CiAccessControlStatus $s): string => $s->value, CiAccessControlStatus::cases()),
            ],
            'security_criticality' => [
                'label'         => 'BSI-Schutzbedarf (normal, high, very_high)',
                'type'          => 'enum',
                'required'      => false,
                'is_identifier' => false,
                'options'       => array_map(static fn(CiSecurityCriticality $c): string => $c->value, CiSecurityCriticality::cases()),
            ],
            'network_exposure' => [
                'label'         => 'Netzwerk-Exposition (isolated, internal, dmz, internet_exposed)',
                'type'          => 'enum',
                'required'      => false,
                'is_identifier' => false,
                'options'       => array_map(static fn(CiNetworkExposure $e): string => $e->value, CiNetworkExposure::cases()),
            ],
            'first_level_service_center_slug' => [
                'label'         => '1st-Level Service-Center (Slug oder Name)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'second_level_service_center_slug' => [
                'label'         => '2nd-Level Service-Center (Slug oder Name)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'incident_selectable' => [
                'label'         => 'Für Melder bei Störung auswählbar (1 / 0 / leer = Typ-Standard)',
                'type'          => 'boolean',
                'required'      => false,
                'is_identifier' => false,
            ],
            'contract_numbers' => [
                'label'         => 'Verknüpfte Verträge (Vertragsnummern, mit Semikolon getrennt)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'discovery_source' => [
                'label'         => 'Erfassungsquelle (z. B. CSV-Import, Lansweeper, Intune)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
        ];

        // Dynamische Typ-Vorlagen-Felder aus cmdb_type_templates als attr:<key> anbieten (F-135)
        foreach ($this->getDynamicTemplateAttributeDefinitions() as $attrKey => $meta) {
            $fields['attr:' . $attrKey] = $meta;
        }

        return $fields;
    }

    public function findExistingIdentifier(string $entityType, string $matchingKey, mixed $value): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $cleanVal = trim((string) $value);

        if ($entityType === 'ci_relationship') {
            return null;
        }

        if ($matchingKey === 'asset_tag') {
            $stmt = $this->pdo->prepare("SELECT id FROM `configuration_items` WHERE `asset_tag` = :val LIMIT 1");
            $stmt->execute([':val' => $cleanVal]);
            $id = $stmt->fetchColumn();
            return $id !== false ? (int) $id : null;
        }
        if ($matchingKey === 'ci_number') {
            $stmt = $this->pdo->prepare("SELECT id FROM `configuration_items` WHERE `ci_number` = :val LIMIT 1");
            $stmt->execute([':val' => $cleanVal]);
            $id = $stmt->fetchColumn();
            return $id !== false ? (int) $id : null;
        }
        if ($matchingKey === 'name') {
            $stmt = $this->pdo->prepare("SELECT id FROM `configuration_items` WHERE `name` = :val LIMIT 1");
            $stmt->execute([':val' => $cleanVal]);
            $id = $stmt->fetchColumn();
            return $id !== false ? (int) $id : null;
        }
        if ($matchingKey === 'serial_number') {
            // Dialekt-agnostisch: ANSI-LIKE mit ESCAPE '!' Vorfilter + exakter PHP-JSON-Vergleich (kein JSON_EXTRACT)
            $escaped = strtr($cleanVal, ['!' => '!!', '%' => '!%', '_' => '!_']);
            $stmt = $this->pdo->prepare("SELECT id, `attributes` FROM `configuration_items` WHERE `attributes` LIKE :needle ESCAPE '!'");
            $stmt->execute([':needle' => '%' . $escaped . '%']);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $attrs = is_string($row['attributes'] ?? null) ? json_decode($row['attributes'], true) : null;
                if (is_array($attrs) && (string) ($attrs['serial_number'] ?? '') === $cleanVal) {
                    return (int) $row['id'];
                }
            }
            return null;
        }

        return null;
    }

    // =========================================================================
    // 2. ZEILEN-VALIDIERUNG (CONFIGURATION ITEMS & TOPOLOGIE-KANTEN)
    // =========================================================================

    public function validateRow(string $entityType, array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        if ($entityType === 'ci_relationship') {
            return $this->validateRelationshipRow($data, $mode);
        }

        return $this->validateConfigurationItemRow($data, $matchingKey, $mode);
    }

    private function validateRelationshipRow(array $data, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];

        $parentRef = trim((string) ($data['parent_ci'] ?? ''));
        $childRef = trim((string) ($data['child_ci'] ?? ''));
        $rawRelType = strtolower(trim((string) ($data['relation_type'] ?? '')));

        if ($parentRef === '') {
            $errors[] = "Pflichtfeld 'parent_ci' fehlt.";
        }
        if ($childRef === '') {
            $errors[] = "Pflichtfeld 'child_ci' fehlt.";
        }

        $relEnum = CiRelationType::tryFrom($rawRelType);
        if ($relEnum === null) {
            $errors[] = "Ungültiger Beziehungstyp '{$rawRelType}'. Erlaubt: " . implode(', ', array_map(static fn(CiRelationType $r): string => $r->value, CiRelationType::cases()));
        } else {
            $normalized['relation_type'] = $relEnum->value;
        }

        $parentId = $parentRef !== '' ? $this->resolveCiId($parentRef) : null;
        if ($parentRef !== '' && $parentId === null) {
            $errors[] = "Übergeordnetes CI '{$parentRef}' wurde nicht in der CMDB gefunden.";
        }

        $childId = $childRef !== '' ? $this->resolveCiId($childRef) : null;
        if ($childRef !== '' && $childId === null) {
            $errors[] = "Untergeordnetes CI '{$childRef}' wurde nicht in der CMDB gefunden.";
        }

        if ($parentId !== null && $childId !== null && $parentId === $childId) {
            $errors[] = 'Ein CI darf keine Topologie-Beziehung zu sich selbst besitzen.';
        }

        $existingId = null;
        if ($parentId !== null && $childId !== null && $relEnum !== null) {
            $normalized['parent_ci_id'] = $parentId;
            $normalized['child_ci_id'] = $childId;
            $stmt = $this->pdo->prepare("
                SELECT `id` FROM `ci_relationships`
                WHERE `parent_ci_id` = :pid AND `child_ci_id` = :cid AND `relation_type` = :rtype
                LIMIT 1
            ");
            $stmt->execute([
                ':pid'   => $parentId,
                ':cid'   => $childId,
                ':rtype' => $relEnum->value,
            ]);
            $found = $stmt->fetchColumn();
            if ($found !== false) {
                $existingId = (int) $found;
            }
        }

        if ($errors !== []) {
            return ValidationResultDto::error($errors, $normalized, $existingId);
        }

        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            return ValidationResultDto::error(
                ["Topologie-Beziehung '{$parentRef} -> {$childRef} ({$rawRelType})' existiert bereits (Modus: Nur Neu)."],
                $normalized,
                $existingId
            );
        }
        if ($mode === ImportMode::UPDATE_ONLY && $existingId === null) {
            return ValidationResultDto::error(
                ["Topologie-Beziehung '{$parentRef} -> {$childRef} ({$rawRelType})' wurde nicht gefunden (Modus: Nur Aktualisieren)."],
                $normalized,
                null
            );
        }

        $action = $existingId !== null ? 'skip' : 'insert';
        return ValidationResultDto::success($action, $normalized, $existingId);
    }

    private function validateConfigurationItemRow(array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];

        // 1. Identifikator prüfen (inkl. Fallback auf eindeutige ci_number / asset_tag für verlustfreie Re-Imports)
        $existingId = null;
        $identifierVal = null;
        $resolvedMatchingKey = $matchingKey;
        if ($matchingKey !== null && isset($data[$matchingKey]) && trim((string) $data[$matchingKey]) !== '') {
            $identifierVal = trim((string) $data[$matchingKey]);
            $existingId = $this->findExistingIdentifier('configuration_item', $matchingKey, $identifierVal);
        }
        if ($existingId === null && $matchingKey !== 'ci_number' && isset($data['ci_number']) && trim((string) $data['ci_number']) !== '') {
            $ciNumVal = trim((string) $data['ci_number']);
            $byCiNum = $this->findExistingIdentifier('configuration_item', 'ci_number', $ciNumVal);
            if ($byCiNum !== null) {
                $existingId = $byCiNum;
                $identifierVal = $ciNumVal;
                $resolvedMatchingKey = 'ci_number';
            }
        }
        if ($existingId === null && $matchingKey !== 'asset_tag' && isset($data['asset_tag']) && trim((string) $data['asset_tag']) !== '') {
            $assetTagVal = trim((string) $data['asset_tag']);
            $byAssetTag = $this->findExistingIdentifier('configuration_item', 'asset_tag', $assetTagVal);
            if ($byAssetTag !== null) {
                $existingId = $byAssetTag;
                $identifierVal = $assetTagVal;
                $resolvedMatchingKey = 'asset_tag';
            }
        }

        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            $errors[] = "Datensatz mit Identifikator '{$identifierVal}' ({$resolvedMatchingKey}) existiert bereits (Modus: Nur Neu).";
            return ValidationResultDto::error($errors, $data, $existingId);
        }

        if ($mode === ImportMode::UPDATE_ONLY && $existingId === null) {
            $errors[] = "Datensatz mit Identifikator '{$identifierVal}' ({$matchingKey}) wurde nicht gefunden (Modus: Nur Aktualisieren).";
            return ValidationResultDto::error($errors, $data, null);
        }

        // 2. Pflichtfelder
        $name = trim((string) ($data['name'] ?? ''));
        if ($existingId === null && $name === '') {
            $errors[] = "Das Pflichtfeld 'name' (Bezeichnung) fehlt.";
        }
        $normalized['name'] = $name;

        // 3. Typ-Validierung (Standard- und benutzerdefinierte Gerätetypen, F-109)
        $rawType = trim((string) ($data['type'] ?? ''));
        if ($rawType !== '') {
            $availableTypes = $this->getAvailableCiTypes();
            $allowedMap = [];
            foreach ($availableTypes as $t) {
                $allowedMap[$t->value] = $t;
            }
            $normalizedType = strtolower($rawType);
            if (!isset($allowedMap[$normalizedType])) {
                $errors[] = "Ungültiger CI-Typ '{$rawType}'. Erlaubt: " . implode(', ', array_keys($allowedMap));
            } else {
                $normalized['type'] = $allowedMap[$normalizedType]->value;
            }
        } elseif ($existingId === null) {
            $errors[] = "Das Pflichtfeld 'type' (CI-Typ) fehlt.";
        }

        // 4. Status-Validierung (CiStatus)
        if ($existingId === null || (array_key_exists('status', $data) && trim((string) $data['status']) !== '')) {
            $rawStatus = trim((string) ($data['status'] ?? ''));
            if ($rawStatus !== '') {
                $ciStatus = CiStatus::tryFrom(strtolower($rawStatus));
                if ($ciStatus === null) {
                    $errors[] = "Ungültiger CI-Status '{$rawStatus}'. Erlaubt: " . implode(', ', array_map(static fn(CiStatus $s): string => $s->value, CiStatus::cases()));
                } else {
                    $normalized['status'] = $ciStatus->value;
                }
            } else {
                $normalized['status'] = CiStatus::OPERATIONAL->value;
            }
        }

        // 5. IP-Adresse prüfen
        if (array_key_exists('ip_address', $data)) {
            $ip = trim((string) ($data['ip_address'] ?? ''));
            if ($ip !== '') {
                if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                    $errors[] = "Ungültiges IP-Adressformat: '{$ip}'.";
                } else {
                    $normalized['ip_address'] = $ip;
                }
            } else {
                $normalized['ip_address'] = null;
            }
        } elseif ($existingId === null) {
            $normalized['ip_address'] = null;
        }

        // 6. Benutzer-Referenzen (owner_email, assigned_user_email, business_owner_email, access_manager_email)
        $userFieldMap = [
            'owner_email'          => ['col' => 'owner_id', 'label' => 'Zuständiger Benutzer'],
            'assigned_user_email'  => ['col' => 'assigned_user_id', 'label' => 'Persönlich zugewiesener Benutzer'],
            'business_owner_email' => ['col' => 'business_owner_id', 'label' => 'Fachlicher Verantwortlicher'],
            'access_manager_email' => ['col' => 'access_manager_id', 'label' => 'Berechtigungsmanager'],
        ];
        foreach ($userFieldMap as $inputKey => $meta) {
            if (!array_key_exists($inputKey, $data)) {
                if ($existingId === null && $inputKey === 'owner_email') {
                    $normalized['owner_id'] = null;
                }
                continue;
            }
            $email = trim((string) ($data[$inputKey] ?? ''));
            if ($email === '') {
                $normalized[$meta['col']] = null;
                continue;
            }
            $userRow = $this->resolveUserByEmail($email);
            if ($userRow === null) {
                $errors[] = "{$meta['label']} mit E-Mail '{$email}' wurde nicht gefunden.";
            } else {
                $normalized[$meta['col']] = (int) $userRow['id'];
                if ($inputKey === 'assigned_user_email') {
                    $normalized['_assigned_user_display_name'] = trim(((string) ($userRow['first_name'] ?? '')) . ' ' . ((string) ($userRow['last_name'] ?? ''))) ?: $email;
                }
            }
        }

        // 7. Organisatorische Stellen-Referenzen (F-014 / F-031)
        $positionFieldMap = [
            'business_owner_position_code'  => ['col' => 'business_owner_position_id', 'label' => 'Fachlich verantwortliche Stelle'],
            'technical_owner_position_code' => ['col' => 'technical_owner_position_id', 'label' => 'Technisch verantwortliche Stelle'],
            'access_manager_position_code'  => ['col' => 'access_manager_position_id', 'label' => 'Berechtigungsmanager-Stelle'],
        ];
        foreach ($positionFieldMap as $inputKey => $meta) {
            if (!array_key_exists($inputKey, $data)) {
                continue;
            }
            $code = trim((string) ($data[$inputKey] ?? ''));
            if ($code === '') {
                $normalized[$meta['col']] = null;
                continue;
            }
            $posId = $this->resolvePositionIdByCode($code);
            if ($posId === null) {
                $errors[] = "{$meta['label']} mit Kürzel '{$code}' wurde nicht gefunden.";
            } else {
                $normalized[$meta['col']] = $posId;
            }
        }

        // 8. Hierarchischer Standortpfad / Kürzel (F-126)
        if (array_key_exists('location_path', $data)) {
            $locRef = trim((string) ($data['location_path'] ?? ''));
            if ($locRef === '') {
                $normalized['location_id'] = null;
            } else {
                $locId = $this->resolveLocationId($locRef);
                if ($locId === null) {
                    $errors[] = "Standort '{$locRef}' wurde nicht in der Standort-Hierarchie gefunden.";
                } else {
                    $normalized['location_id'] = $locId;
                    if (empty($data['location'])) {
                        $normalized['location'] = $this->getLocationPathById($locId) ?? $locRef;
                    }
                }
            }
        }

        // 9. Sicherheitsklassifizierung & Access-Control-Status (F-081, F-106)
        if (array_key_exists('access_control_status', $data) && trim((string) $data['access_control_status']) !== '') {
            $acs = CiAccessControlStatus::tryFrom(strtolower(trim((string) $data['access_control_status'])));
            if ($acs === null) {
                $errors[] = "Ungültiger Zugriffsverwaltungs-Status '{$data['access_control_status']}'. Erlaubt: unknown, yes, no.";
            } else {
                $normalized['access_control_status'] = $acs->value;
            }
        }
        if (array_key_exists('security_criticality', $data) && trim((string) $data['security_criticality']) !== '') {
            $crit = CiSecurityCriticality::tryFrom(strtolower(trim((string) $data['security_criticality'])));
            if ($crit === null) {
                $errors[] = "Ungültiger Schutzbedarf '{$data['security_criticality']}'. Erlaubt: normal, high, very_high.";
            } else {
                $normalized['security_criticality'] = $crit->value;
            }
        }
        if (array_key_exists('network_exposure', $data) && trim((string) $data['network_exposure']) !== '') {
            $exp = CiNetworkExposure::tryFrom(strtolower(trim((string) $data['network_exposure'])));
            if ($exp === null) {
                $errors[] = "Ungültige Netzwerk-Exposition '{$data['network_exposure']}'. Erlaubt: isolated, internal, dmz, internet_exposed.";
            } else {
                $normalized['network_exposure'] = $exp->value;
            }
        }

        // 10. 1st/2nd-Level Service-Center & Incident-Auswählbarkeit (F-127)
        $scMap = [
            'first_level_service_center_slug'  => ['col' => 'first_level_service_center_id', 'label' => '1st-Level Service-Center'],
            'second_level_service_center_slug' => ['col' => 'second_level_service_center_id', 'label' => '2nd-Level Service-Center'],
        ];
        foreach ($scMap as $inputKey => $meta) {
            if (!array_key_exists($inputKey, $data)) {
                continue;
            }
            $scRef = trim((string) ($data[$inputKey] ?? ''));
            if ($scRef === '') {
                $normalized[$meta['col']] = null;
                continue;
            }
            $scId = $this->resolveServiceCenterId($scRef);
            if ($scId === null) {
                $errors[] = "{$meta['label']} '{$scRef}' wurde nicht gefunden.";
            } else {
                $normalized[$meta['col']] = $scId;
            }
        }

        if (array_key_exists('incident_selectable', $data)) {
            $rawSel = strtolower(trim((string) ($data['incident_selectable'] ?? '')));
            if ($rawSel === '') {
                $normalized['incident_selectable'] = null;
            } elseif (in_array($rawSel, ['1', 'true', 'ja', 'yes'], true)) {
                $normalized['incident_selectable'] = 1;
            } elseif (in_array($rawSel, ['0', 'false', 'nein', 'no'], true)) {
                $normalized['incident_selectable'] = 0;
            } else {
                $errors[] = "Ungültiger Wert für 'incident_selectable': '{$data['incident_selectable']}'.";
            }
        }

        // 11. Inline-Referenz: Verknüpfte Verträge (`contract_numbers`, F-135)
        if (array_key_exists('contract_numbers', $data)) {
            $rawContracts = trim((string) ($data['contract_numbers'] ?? ''));
            if ($rawContracts === '') {
                $normalized['_contract_ids'] = [];
            } else {
                $tokens = $this->splitMultiValue($rawContracts);
                $contractIds = [];
                foreach ($tokens as $cNum) {
                    $cId = $this->resolveContractIdByNumber($cNum);
                    if ($cId === null) {
                        $errors[] = "Verknüpfter Vertrag mit Vertragsnummer '{$cNum}' wurde nicht gefunden.";
                    } else {
                        $contractIds[$cId] = $cId;
                    }
                }
                $normalized['_contract_ids'] = array_values($contractIds);
            }
        }

        // 12. Weitere Basis-Felder & dynamische Custom-Attribute (`attr:<key>`)
        if (array_key_exists('asset_tag', $data) || $existingId === null) {
            $assetTagNorm = !empty($data['asset_tag']) ? trim((string) $data['asset_tag']) : null;
            if ($assetTagNorm !== null) {
                $assetOwner = $this->findExistingIdentifier('configuration_item', 'asset_tag', $assetTagNorm);
                if ($assetOwner !== null && $assetOwner !== $existingId) {
                    $errors[] = "Inventarnummer (Asset-Tag) '{$assetTagNorm}' ist bereits einem anderen CI zugeordnet.";
                }
            }
            $normalized['asset_tag'] = $assetTagNorm;
        }
        if (array_key_exists('ci_number', $data) || $existingId === null) {
            $ciNumNorm = !empty($data['ci_number']) ? trim((string) $data['ci_number']) : null;
            if ($ciNumNorm !== null) {
                $ciNumOwner = $this->findExistingIdentifier('configuration_item', 'ci_number', $ciNumNorm);
                if ($ciNumOwner !== null && $ciNumOwner !== $existingId) {
                    $errors[] = "CI-Nummer '{$ciNumNorm}' ist bereits einem anderen CI zugeordnet.";
                }
            }
            $normalized['ci_number'] = $ciNumNorm;
        }
        if (array_key_exists('location', $data) && !isset($normalized['location'])) {
            $normalized['location'] = !empty($data['location']) ? trim((string) $data['location']) : null;
        } elseif ($existingId === null && !array_key_exists('location', $normalized)) {
            $normalized['location'] = null;
        }
        if (array_key_exists('discovery_source', $data) || $existingId === null) {
            $normalized['discovery_source'] = !empty($data['discovery_source']) ? trim((string) $data['discovery_source']) : 'import';
        }

        $serialNumber = !empty($data['serial_number']) ? trim((string) $data['serial_number']) : null;
        $normalized['serial_number'] = $serialNumber;

        $customAttrs = [];
        foreach ($data as $k => $v) {
            if (!is_string($k) || !str_starts_with($k, 'attr:')) {
                continue;
            }
            $attrKey = substr($k, 5);
            if ($attrKey === '' || !preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $attrKey)) {
                continue;
            }
            $valStr = is_scalar($v) ? trim((string) $v) : '';
            if ($valStr !== '') {
                $customAttrs[$attrKey] = $valStr;
            }
        }
        if ($customAttrs !== []) {
            $normalized['_custom_attributes'] = $customAttrs;
        }

        if ($errors !== []) {
            return ValidationResultDto::error($errors, $normalized, $existingId);
        }

        $action = $existingId !== null ? 'update' : 'insert';
        return ValidationResultDto::success($action, $normalized, $existingId);
    }

    // =========================================================================
    // 3. PERSISTENZ (INSERT / UPDATE) & INLINE-VERKNÜPFUNGEN
    // =========================================================================

    public function executeInsert(string $entityType, array $data, int $userId): int
    {
        if ($entityType === 'ci_relationship') {
            return $this->executeInsertRelationship($data, $userId);
        }

        $rawType = strtolower(trim((string) ($data['type'] ?? '')));
        $ciTypeObj = (new CmdbTypeTemplateRepository($this->pdo))->resolveType($rawType) ?? CiType::SERVER;
        $now = $this->clock->now();

        $providedCi = !empty($data['ci_number']) ? trim((string) $data['ci_number']) : null;
        $providedAssetTag = !empty($data['asset_tag']) ? trim((string) $data['asset_tag']) : null;

        $resolved = $this->numberingService->resolveForCreate(
            ciType:             $ciTypeObj,
            providedCiNumber:   $providedCi,
            providedAssetTag:   $providedAssetTag,
            isAutomatedChannel: true,
            now:                $now,
        );

        $ciNumber = $resolved['ci_number'];
        if (empty($ciNumber)) {
            $ciNumber = 'CI-' . $now->format('Y') . '-' . str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
        }
        $assetTag = $resolved['asset_tag'];

        $attributes = [];
        if (!empty($data['serial_number'])) {
            $attributes['serial_number'] = $data['serial_number'];
        }
        if (isset($data['_custom_attributes']) && is_array($data['_custom_attributes'])) {
            foreach ($data['_custom_attributes'] as $attrKey => $attrVal) {
                $attributes[$attrKey] = $attrVal;
            }
        }

        $nowStr = $now->format('Y-m-d H:i:s');
        $columns = [
            'ci_number', 'asset_tag', 'name', 'type', 'status',
            'owner_id', 'location', 'ip_address', 'attributes',
            'discovery_source', 'last_discovery_sync_at', 'created_at', 'updated_at',
        ];
        $params = [
            ':ci_number'              => $ciNumber,
            ':asset_tag'              => $assetTag,
            ':name'                   => $data['name'],
            ':type'                   => $data['type'],
            ':status'                 => $data['status'] ?? CiStatus::OPERATIONAL->value,
            ':owner_id'               => $data['owner_id'] ?? null,
            ':location'               => $data['location'] ?? null,
            ':ip_address'             => $data['ip_address'] ?? null,
            ':attributes'             => !empty($attributes) ? json_encode($attributes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
            ':discovery_source'       => $data['discovery_source'] ?? 'import',
            ':last_discovery_sync_at' => $nowStr,
            ':created_at'             => $nowStr,
            ':updated_at'             => $nowStr,
        ];

        $optionalCols = [
            'location_id',
            'assigned_user_id',
            'business_owner_id',
            'access_manager_id',
            'business_owner_position_id',
            'technical_owner_position_id',
            'access_manager_position_id',
            'access_control_status',
            'security_criticality',
            'network_exposure',
            'first_level_service_center_id',
            'second_level_service_center_id',
            'incident_selectable',
        ];
        foreach ($optionalCols as $col) {
            if (array_key_exists($col, $data) && $data[$col] !== null) {
                $columns[] = $col;
                $params[':' . $col] = $data[$col];
            }
        }

        $colSql = implode(', ', array_map(static fn(string $c): string => "`{$c}`", $columns));
        $valSql = implode(', ', array_map(static fn(string $c): string => ":{$c}", $columns));

        $stmt = $this->pdo->prepare("INSERT INTO `configuration_items` ({$colSql}) VALUES ({$valSql})");
        $stmt->execute($params);

        $newId = (int) $this->pdo->lastInsertId();

        // Persönliche Ausgabehistorie (F-126) anlegen, falls Benutzer zugewiesen
        if (!empty($data['assigned_user_id'])) {
            $this->recordPersonalAssignmentChange(
                ciId:        $newId,
                newUserId:   (int) $data['assigned_user_id'],
                displayName: (string) ($data['_assigned_user_display_name'] ?? ('User #' . (int) $data['assigned_user_id'])),
                actorUserId: $userId,
                nowStr:      $nowStr,
            );
        }

        // Inline-Vertragsverknüpfungen synchronisieren (F-135)
        if (array_key_exists('_contract_ids', $data) && is_array($data['_contract_ids'])) {
            $this->syncContractAssetLinks($newId, $data['_contract_ids'], $nowStr);
        }

        $this->auditLogRepository->insert(
            new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'configuration_item',
                entityId:    $newId,
                action:      'imported_insert',
                oldValues:   null,
                newValues:   [
                    'ci_number' => $ciNumber,
                    'name'      => $data['name'],
                    'type'      => $data['type'],
                    'asset_tag' => $assetTag,
                ]
            ),
            $now
        );

        return $newId;
    }

    private function executeInsertRelationship(array $data, int $userId): int
    {
        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `ci_relationships` (`parent_ci_id`, `child_ci_id`, `relation_type`, `created_at`)
            VALUES (:parent_ci_id, :child_ci_id, :relation_type, :created_at)
        ");
        $stmt->execute([
            ':parent_ci_id'  => (int) $data['parent_ci_id'],
            ':child_ci_id'   => (int) $data['child_ci_id'],
            ':relation_type' => (string) $data['relation_type'],
            ':created_at'    => $nowStr,
        ]);

        $newId = (int) $this->pdo->lastInsertId();

        $this->auditLogRepository->insert(
            new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'ci_relationship',
                entityId:    $newId,
                action:      'imported_insert',
                oldValues:   null,
                newValues:   [
                    'parent_ci_id'  => (int) $data['parent_ci_id'],
                    'child_ci_id'   => (int) $data['child_ci_id'],
                    'relation_type' => (string) $data['relation_type'],
                ]
            ),
            $now
        );

        return $newId;
    }

    public function executeUpdate(string $entityType, int $id, array $data, int $userId): void
    {
        if ($entityType === 'ci_relationship') {
            return;
        }

        $stmtOld = $this->pdo->prepare("SELECT * FROM `configuration_items` WHERE id = :id LIMIT 1");
        $stmtOld->execute([':id' => $id]);
        $oldRow = $stmtOld->fetch(PDO::FETCH_ASSOC);

        $fields = [];
        $params = [':id' => $id];

        if (array_key_exists('name', $data) && $data['name'] !== '') {
            $fields[] = "`name` = :name";
            $params[':name'] = $data['name'];
        }
        if (array_key_exists('type', $data) && $data['type'] !== '') {
            $fields[] = "`type` = :type";
            $params[':type'] = $data['type'];
        }
        if (array_key_exists('status', $data) && $data['status'] !== '') {
            $fields[] = "`status` = :status";
            $params[':status'] = $data['status'];
        }
        if (array_key_exists('asset_tag', $data) && $data['asset_tag'] !== null) {
            $fields[] = "`asset_tag` = :asset_tag";
            $params[':asset_tag'] = $data['asset_tag'];
        }

        $nullableCols = [
            'location',
            'location_id',
            'ip_address',
            'owner_id',
            'assigned_user_id',
            'business_owner_id',
            'access_manager_id',
            'business_owner_position_id',
            'technical_owner_position_id',
            'access_manager_position_id',
            'access_control_status',
            'security_criticality',
            'network_exposure',
            'first_level_service_center_id',
            'second_level_service_center_id',
            'incident_selectable',
        ];
        foreach ($nullableCols as $col) {
            if (array_key_exists($col, $data)) {
                $fields[] = "`{$col}` = :{$col}";
                $params[':' . $col] = $data[$col];
            }
        }

        // Seriennummer & dynamische Typ-Vorlagen-Felder in attributes mergen
        $hasSerial = !empty($data['serial_number']);
        $hasCustomAttrs = isset($data['_custom_attributes']) && is_array($data['_custom_attributes']) && $data['_custom_attributes'] !== [];
        if ($hasSerial || $hasCustomAttrs) {
            $existingAttrs = !empty($oldRow['attributes']) ? json_decode((string) $oldRow['attributes'], true) : [];
            if (!is_array($existingAttrs)) {
                $existingAttrs = [];
            }
            if ($hasSerial) {
                $existingAttrs['serial_number'] = $data['serial_number'];
            }
            if ($hasCustomAttrs) {
                foreach ($data['_custom_attributes'] as $attrKey => $attrVal) {
                    $existingAttrs[$attrKey] = $attrVal;
                }
            }
            $fields[] = "`attributes` = :attributes";
            $params[':attributes'] = json_encode($existingAttrs, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s');
        $fields[] = "`updated_at` = :updated_at";
        $params[':updated_at'] = $nowStr;

        $sql = "UPDATE `configuration_items` SET " . implode(', ', $fields) . " WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        // Ausgabehistorie aktualisieren, falls assigned_user_id geändert wurde (F-126)
        if (array_key_exists('assigned_user_id', $data)) {
            $oldAssigned = isset($oldRow['assigned_user_id']) && $oldRow['assigned_user_id'] !== null
                ? (int) $oldRow['assigned_user_id']
                : null;
            $newAssigned = $data['assigned_user_id'] !== null ? (int) $data['assigned_user_id'] : null;
            if ($oldAssigned !== $newAssigned) {
                $this->recordPersonalAssignmentChange(
                    ciId:        $id,
                    newUserId:   $newAssigned,
                    displayName: (string) ($data['_assigned_user_display_name'] ?? ($newAssigned !== null ? 'User #' . $newAssigned : '')),
                    actorUserId: $userId,
                    nowStr:      $nowStr,
                );
            }
        }

        // Inline-Vertragsverknüpfungen synchronisieren (F-135)
        if (array_key_exists('_contract_ids', $data) && is_array($data['_contract_ids'])) {
            $this->syncContractAssetLinks($id, $data['_contract_ids'], $nowStr);
        }

        $auditNew = array_filter($data, static fn(string $k): bool => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
        $this->auditLogRepository->insert(
            new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'configuration_item',
                entityId:    $id,
                action:      'imported_update',
                oldValues:   $oldRow ?: null,
                newValues:   $auditNew,
            ),
            $now
        );
    }

    // =========================================================================
    // 4. DATENEXPORT, FILTER, MUSTERDATEN & AUTO-MAPPING-ALIASE
    // =========================================================================

    public function getExportData(string $entityType, ?array $filters = null): array
    {
        if ($entityType === 'ci_relationship') {
            return $this->getExportRelationshipData($filters);
        }

        $params = [];
        $whereSql = ' WHERE 1=1';

        if (!empty($filters['type'])) {
            $whereSql .= " AND ci.type = :type";
            $params[':type'] = trim((string) $filters['type']);
        }
        if (!empty($filters['status'])) {
            $whereSql .= " AND ci.status = :status";
            $params[':status'] = trim((string) $filters['status']);
        }
        if (!empty($filters['security_criticality'])) {
            $whereSql .= " AND ci.security_criticality = :security_criticality";
            $params[':security_criticality'] = trim((string) $filters['security_criticality']);
        }
        if (!empty($filters['network_exposure'])) {
            $whereSql .= " AND ci.network_exposure = :network_exposure";
            $params[':network_exposure'] = trim((string) $filters['network_exposure']);
        }
        if (!empty($filters['access_control_status'])) {
            $whereSql .= " AND ci.access_control_status = :access_control_status";
            $params[':access_control_status'] = trim((string) $filters['access_control_status']);
        }
        if (!empty($filters['search'])) {
            $needle = '%' . strtr(trim((string) $filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $whereSql .= " AND (ci.name LIKE :q1 ESCAPE '!' OR ci.ci_number LIKE :q2 ESCAPE '!' OR ci.asset_tag LIKE :q3 ESCAPE '!' OR ci.ip_address LIKE :q4 ESCAPE '!' OR ci.location LIKE :q5 ESCAPE '!')";
            $params[':q1'] = $needle;
            $params[':q2'] = $needle;
            $params[':q3'] = $needle;
            $params[':q4'] = $needle;
            $params[':q5'] = $needle;
        }

        $richSql = "
            SELECT ci.id, ci.ci_number, ci.name, ci.type, ci.status, ci.asset_tag,
                   ci.attributes, ci.location, ci.location_id, ci.ip_address,
                   u.email AS owner_email,
                   au.email AS assigned_user_email,
                   bo.email AS business_owner_email,
                   am.email AS access_manager_email,
                   pbo.code AS business_owner_position_code,
                   pto.code AS technical_owner_position_code,
                   pam.code AS access_manager_position_code,
                   ci.access_control_status, ci.security_criticality, ci.network_exposure,
                   sc1.slug AS first_level_service_center_slug,
                   sc2.slug AS second_level_service_center_slug,
                   ci.incident_selectable,
                   ci.discovery_source, ci.created_at, ci.updated_at
            FROM `configuration_items` ci
            LEFT JOIN `users` u ON ci.owner_id = u.id
            LEFT JOIN `users` au ON ci.assigned_user_id = au.id
            LEFT JOIN `users` bo ON ci.business_owner_id = bo.id
            LEFT JOIN `users` am ON ci.access_manager_id = am.id
            LEFT JOIN `org_positions` pbo ON ci.business_owner_position_id = pbo.id
            LEFT JOIN `org_positions` pto ON ci.technical_owner_position_id = pto.id
            LEFT JOIN `org_positions` pam ON ci.access_manager_position_id = pam.id
            LEFT JOIN `service_centers` sc1 ON ci.first_level_service_center_id = sc1.id
            LEFT JOIN `service_centers` sc2 ON ci.second_level_service_center_id = sc2.id
            {$whereSql}
            ORDER BY ci.name ASC
        ";

        try {
            $stmt = $this->pdo->prepare($richSql);
            $stmt->execute($params);
            $rawRows = [];
            while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $rawRows[] = $r;
            }
        } catch (Throwable) {
            // Fallback für Minimal-/Mock-Schemas ohne F-126/F-127-Spalten
            $fallbackSql = "
                SELECT ci.ci_number, ci.name, ci.type, ci.status, ci.asset_tag,
                       ci.attributes, ci.location, ci.ip_address, u.email AS owner_email,
                       ci.discovery_source, ci.created_at, ci.updated_at
                FROM `configuration_items` ci
                LEFT JOIN `users` u ON ci.owner_id = u.id
                {$whereSql}
                ORDER BY ci.name ASC
            ";
            $stmt = $this->pdo->prepare($fallbackSql);
            $stmt->execute($params);
            $rawRows = [];
            while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $rawRows[] = $r;
            }
        }

        $contractsByCi = $this->fetchContractNumbersByCiId();
        $rows = [];
        foreach ($rawRows as $row) {
            $ciId = isset($row['id']) ? (int) $row['id'] : 0;
            $locId = isset($row['location_id']) && $row['location_id'] !== null ? (int) $row['location_id'] : null;
            $row['location_path'] = $locId !== null ? ($this->getLocationPathById($locId) ?? '') : '';
            $row['contract_numbers'] = ($ciId > 0 && isset($contractsByCi[$ciId]))
                ? implode('; ', $contractsByCi[$ciId])
                : '';

            $attrs = is_string($row['attributes'] ?? null) ? json_decode($row['attributes'], true) : null;
            $serialNumber = is_array($attrs) ? ($attrs['serial_number'] ?? null) : null;
            if (is_array($attrs)) {
                foreach ($attrs as $attrKey => $attrVal) {
                    if ($attrKey === 'serial_number' || !is_string($attrKey)) {
                        continue;
                    }
                    $row['attr:' . $attrKey] = is_scalar($attrVal) ? (string) $attrVal : json_encode($attrVal, JSON_UNESCAPED_UNICODE);
                }
            }
            unset($row['attributes'], $row['location_id'], $row['id']);
            $row['serial_number'] = $serialNumber;
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed>|null $filters
     * @return list<array<string, mixed>>
     */
    private function getExportRelationshipData(?array $filters): array
    {
        $sql = "
            SELECT p.ci_number AS parent_ci_number, p.name AS parent_ci_name,
                   c.ci_number AS child_ci_number, c.name AS child_ci_name,
                   r.relation_type, r.created_at
            FROM `ci_relationships` r
            INNER JOIN `configuration_items` p ON p.id = r.parent_ci_id
            INNER JOIN `configuration_items` c ON c.id = r.child_ci_id
            WHERE 1=1
        ";
        $params = [];

        if (!empty($filters['relation_type'])) {
            $sql .= " AND r.relation_type = :relation_type";
            $params[':relation_type'] = trim((string) $filters['relation_type']);
        }
        if (!empty($filters['search'])) {
            $needle = '%' . strtr(trim((string) $filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND (p.name LIKE :q1 ESCAPE '!' OR p.ci_number LIKE :q2 ESCAPE '!' OR c.name LIKE :q3 ESCAPE '!' OR c.ci_number LIKE :q4 ESCAPE '!')";
            $params[':q1'] = $needle;
            $params[':q2'] = $needle;
            $params[':q3'] = $needle;
            $params[':q4'] = $needle;
        }
        $sql .= " ORDER BY p.ci_number ASC, c.ci_number ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $rows[] = [
                'parent_ci'     => !empty($row['parent_ci_number']) ? (string) $row['parent_ci_number'] : (string) $row['parent_ci_name'],
                'child_ci'      => !empty($row['child_ci_number']) ? (string) $row['child_ci_number'] : (string) $row['child_ci_name'],
                'relation_type' => (string) $row['relation_type'],
                'created_at'    => (string) ($row['created_at'] ?? ''),
            ];
        }
        return $rows;
    }

    public function getExportFilterDefinitions(string $entityType): array
    {
        if ($entityType === 'ci_relationship') {
            $relOptions = [];
            foreach (CiRelationType::cases() as $r) {
                $relOptions[$r->value] = $r->label();
            }
            return [
                'relation_type' => [
                    'label'   => 'Beziehungstyp',
                    'type'    => 'select',
                    'options' => $relOptions,
                ],
                'search' => [
                    'label'       => 'Suchbegriff (Parent-/Child-CI Name oder Nummer)',
                    'type'        => 'text',
                    'placeholder' => 'z. B. CI-SRV- oder ERP',
                ],
            ];
        }

        $typeOptions = [];
        foreach ($this->getAvailableCiTypes() as $t) {
            $typeOptions[$t->value] = $t->label();
        }
        $statusOptions = [];
        foreach (CiStatus::cases() as $s) {
            $statusOptions[$s->value] = $s->label();
        }
        $critOptions = [];
        foreach (CiSecurityCriticality::cases() as $c) {
            $critOptions[$c->value] = $c->label();
        }
        $expOptions = [];
        foreach (CiNetworkExposure::cases() as $e) {
            $expOptions[$e->value] = $e->label();
        }
        $acsOptions = [];
        foreach (CiAccessControlStatus::cases() as $a) {
            $acsOptions[$a->value] = $a->label();
        }

        return [
            'type' => [
                'label'   => 'CI-Typ',
                'type'    => 'select',
                'options' => $typeOptions,
            ],
            'status' => [
                'label'   => 'Status',
                'type'    => 'select',
                'options' => $statusOptions,
            ],
            'security_criticality' => [
                'label'   => 'BSI-Schutzbedarf',
                'type'    => 'select',
                'options' => $critOptions,
            ],
            'network_exposure' => [
                'label'   => 'Netzwerk-Exposition',
                'type'    => 'select',
                'options' => $expOptions,
            ],
            'access_control_status' => [
                'label'   => 'Zugriffsverwaltung',
                'type'    => 'select',
                'options' => $acsOptions,
            ],
            'search' => [
                'label'       => 'Suchbegriff (Name, CI-Nr., Inventarnr., IP, Standort)',
                'type'        => 'text',
                'placeholder' => 'z. B. SRV-01 oder 10.0.',
            ],
        ];
    }

    public function getSampleRows(string $entityType): array
    {
        if ($entityType === 'ci_relationship') {
            return [
                [
                    'parent_ci'     => 'CI-SRV-260001',
                    'child_ci'      => 'CI-SW-260001',
                    'relation_type' => 'runs_on',
                ],
                [
                    'parent_ci'     => 'CI-SW-260001',
                    'child_ci'      => 'CI-DB-260001',
                    'relation_type' => 'depends_on',
                ],
            ];
        }

        return [
            [
                'name'                             => 'app-srv-01',
                'asset_tag'                        => 'INV-2026-0001',
                'ci_number'                        => 'CI-SRV-260001',
                'type'                             => 'server',
                'status'                           => 'operational',
                'serial_number'                    => 'SN-DL380-9001',
                'location'                         => 'Rechenzentrum 1 / Rack A2',
                'location_path'                    => '',
                'ip_address'                       => '10.10.20.11',
                'owner_email'                      => 'admin@serviceanker.local',
                'assigned_user_email'              => '',
                'business_owner_email'             => 'admin@serviceanker.local',
                'business_owner_position_code'     => '',
                'technical_owner_position_code'    => '',
                'access_manager_email'             => '',
                'access_manager_position_code'     => '',
                'access_control_status'            => 'no',
                'security_criticality'             => 'high',
                'network_exposure'                 => 'internal',
                'first_level_service_center_slug'  => 'it',
                'second_level_service_center_slug' => '',
                'incident_selectable'              => '0',
                'contract_numbers'                 => '',
                'discovery_source'                 => 'CSV-Import',
            ],
            [
                'name'                             => 'ERP-Kernsystem',
                'asset_tag'                        => 'INV-2026-0002',
                'ci_number'                        => 'CI-SW-260001',
                'type'                             => 'software',
                'status'                           => 'operational',
                'serial_number'                    => '',
                'location'                         => 'Rechenzentrum 1',
                'location_path'                    => '',
                'ip_address'                       => '',
                'owner_email'                      => 'admin@serviceanker.local',
                'assigned_user_email'              => '',
                'business_owner_email'             => 'admin@serviceanker.local',
                'business_owner_position_code'     => '',
                'technical_owner_position_code'    => '',
                'access_manager_email'             => '',
                'access_manager_position_code'     => '',
                'access_control_status'            => 'yes',
                'security_criticality'             => 'very_high',
                'network_exposure'                 => 'internal',
                'first_level_service_center_slug'  => 'it',
                'second_level_service_center_slug' => '',
                'incident_selectable'              => '1',
                'contract_numbers'                 => '',
                'discovery_source'                 => 'CSV-Import',
            ],
        ];
    }

    public function getFieldAliases(string $entityType): array
    {
        if ($entityType === 'ci_relationship') {
            return [
                'parent_ci'     => ['parent', 'quell_ci', 'source_ci', 'host', 'uebergeordnetes_ci'],
                'child_ci'      => ['child', 'ziel_ci', 'target_ci', 'dependent_ci', 'untergeordnetes_ci'],
                'relation_type' => ['beziehung', 'beziehungstyp', 'relation', 'type', 'kante'],
            ];
        }

        return [
            'name'                             => ['hostname', 'host', 'bezeichnung', 'ci_name', 'asset_name', 'device_name', 'geraetename', 'titel'],
            'asset_tag'                        => ['inventarnummer', 'inventarnr', 'inv_nr', 'assettag', 'asset_id', 'tag'],
            'ci_number'                        => ['ci_nr', 'cinummer', 'ci_id', 'nummer'],
            'type'                             => ['ci_type', 'ci_typ', 'geraetetyp', 'kategorie', 'typ', 'asset_type'],
            'status'                           => ['ci_status', 'betriebsstatus', 'zustand', 'state'],
            'serial_number'                    => ['seriennummer', 'seriennr', 'sn', 'serial', 'serialno'],
            'location'                         => ['standort', 'ort', 'raum', 'room', 'site', 'standort_raum'],
            'location_path'                    => ['standortpfad', 'standort_pfad', 'location_code', 'raum_pfad', 'hierarchy_path'],
            'ip_address'                       => ['ip', 'ipadresse', 'ipv4', 'ipv6', 'ip_addr'],
            'owner_email'                      => ['owner', 'besitzer', 'verantwortlicher', 'zustaendiger', 'owner_mail', 'email', 'e_mail'],
            'assigned_user_email'              => ['nutzer', 'benutzer', 'assigned_user', 'zugewiesener_benutzer', 'mitarbeiter_email'],
            'business_owner_email'             => ['fachverantwortlicher', 'business_owner', 'fachbereich_owner'],
            'business_owner_position_code'     => ['fachverantwortliche_stelle', 'bo_position', 'bo_stelle'],
            'technical_owner_position_code'    => ['technische_stelle', 'tech_owner_stelle', 'to_position'],
            'access_manager_email'             => ['berechtigungsmanager', 'access_manager'],
            'access_manager_position_code'     => ['berechtigungsmanager_stelle', 'am_position'],
            'access_control_status'            => ['zugriffsverwaltung', 'berechtigungsrelevant', 'access_control'],
            'security_criticality'             => ['schutzbedarf', 'kritikalitaet', 'criticality', 'bsi_schutzbedarf'],
            'network_exposure'                 => ['exposition', 'netzwerk_exposition', 'exposure'],
            'first_level_service_center_slug'  => ['first_level_sc', '1st_level_sc', 'service_center_1'],
            'second_level_service_center_slug' => ['second_level_sc', '2nd_level_sc', 'service_center_2'],
            'incident_selectable'              => ['stoerung_auswaehlbar', 'melder_auswaehlbar', 'selectable'],
            'contract_numbers'                 => ['vertraege', 'vertragsnummern', 'contracts', 'linked_contracts'],
            'discovery_source'                 => ['quelle', 'erfassungsquelle', 'source', 'herkunft'],
        ];
    }

    public function getDefaultMatchingKey(string $entityType): ?string
    {
        return $entityType === 'ci_relationship' ? 'parent_ci' : 'ci_number';
    }

    // =========================================================================
    // 5. HELFER FÜR AUFLÖSUNGEN, STANDORTPFADE & DYNAMISCHE TYP-ATTRIBUTE
    // =========================================================================

    /**
     * @return list<CiType|CustomCiType>
     */
    private function getAvailableCiTypes(): array
    {
        return (new CmdbTypeTemplateRepository($this->pdo))->getAvailableTypes();
    }

    /**
     * @return array<string, array{label: string, type: string, required: bool, is_identifier: bool}>
     */
    private function getDynamicTemplateAttributeDefinitions(): array
    {
        $defs = [];
        try {
            $repo = new CmdbTypeTemplateRepository($this->pdo);
            foreach ($repo->findAll() as $tpl) {
                foreach ($tpl->fields as $field) {
                    $key = trim($field->key);
                    if ($key === '' || $key === 'serial_number' || !preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $key)) {
                        continue;
                    }
                    if (!isset($defs[$key])) {
                        $defs[$key] = [
                            'label'         => 'Typ-Attribut: ' . $field->label . ' (' . $key . ')',
                            'type'          => 'string',
                            'required'      => false,
                            'is_identifier' => false,
                        ];
                    }
                }
            }
        } catch (Throwable) {
            return [];
        }
        return $defs;
    }

    private function resolveCiId(string $ref): ?int
    {
        $stmt = $this->pdo->prepare("SELECT `id` FROM `configuration_items` WHERE `ci_number` = :cnum OR `name` = :cname LIMIT 1");
        $stmt->execute([':cnum' => $ref, ':cname' => $ref]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveUserByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare("SELECT `id`, `first_name`, `last_name`, `email` FROM `users` WHERE `email` = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($row) && isset($row['id'])) {
            return $row;
        }
        $stmtId = $this->pdo->prepare("SELECT id FROM `users` WHERE `email` = :email LIMIT 1");
        $stmtId->execute([':email' => $email]);
        $id = $stmtId->fetchColumn();
        return $id !== false ? ['id' => (int) $id, 'first_name' => '', 'last_name' => '', 'email' => $email] : null;
    }

    private function resolvePositionIdByCode(string $code): ?int
    {
        $stmt = $this->pdo->prepare("SELECT `id` FROM `org_positions` WHERE `code` = :code LIMIT 1");
        $stmt->execute([':code' => $code]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    private function resolveServiceCenterId(string $ref): ?int
    {
        $stmt = $this->pdo->prepare("SELECT `id` FROM `service_centers` WHERE `slug` = :slug OR `name` = :name LIMIT 1");
        $stmt->execute([':slug' => $ref, ':name' => $ref]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    private function resolveContractIdByNumber(string $contractNumber): ?int
    {
        $stmt = $this->pdo->prepare("SELECT `id` FROM `contracts` WHERE `contract_number` = :num LIMIT 1");
        $stmt->execute([':num' => $contractNumber]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    private function loadLocationCaches(): void
    {
        if ($this->locationLookupCache !== null) {
            return;
        }
        $this->locationLookupCache = [];
        $this->locationPathByIdCache = [];
        try {
            $repo = new LocationRepository($this->pdo);
            foreach ($repo->findAllTree(false, false) as $loc) {
                $this->locationPathByIdCache[$loc->id] = $loc->fullPath;
                $normPath = self::normalizeLocationPathKey($loc->fullPath);
                if ($normPath !== '') {
                    $this->locationLookupCache['path:' . $normPath] = $loc->id;
                }
                if ($loc->code !== null && trim($loc->code) !== '') {
                    $this->locationLookupCache['code:' . strtolower(trim($loc->code))] = $loc->id;
                }
            }
        } catch (Throwable) {
            // Tabelle locations in Minimal-Mocks optional
        }
    }

    private function resolveLocationId(string $ref): ?int
    {
        $this->loadLocationCaches();
        $codeKey = 'code:' . strtolower(trim($ref));
        if (isset($this->locationLookupCache[$codeKey])) {
            return $this->locationLookupCache[$codeKey];
        }
        $pathKey = 'path:' . self::normalizeLocationPathKey($ref);
        return $this->locationLookupCache[$pathKey] ?? null;
    }

    private function getLocationPathById(int $locationId): ?string
    {
        $this->loadLocationCaches();
        return $this->locationPathByIdCache[$locationId] ?? null;
    }

    private static function normalizeLocationPathKey(string $raw): string
    {
        $parts = preg_split('/\s*(?:›|>|\/)\s*/u', trim($raw)) ?: [];
        $clean = [];
        foreach ($parts as $p) {
            $t = trim($p);
            if ($t !== '') {
                $clean[] = self::asciiLower($t);
            }
        }
        return implode('>', $clean);
    }

    private static function asciiLower(string $value): string
    {
        $lower = strtr($value, ['Ä' => 'ä', 'Ö' => 'ö', 'Ü' => 'ü']);
        return function_exists('mb_strtolower') ? mb_strtolower($lower, 'UTF-8') : strtolower($lower);
    }

    /**
     * @return list<string>
     */
    private function splitMultiValue(string $raw): array
    {
        $parts = preg_split('/[;,]+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $t = trim($p);
            if ($t !== '') {
                $out[] = $t;
            }
        }
        return array_values(array_unique($out));
    }

    private function recordPersonalAssignmentChange(
        int $ciId,
        ?int $newUserId,
        string $displayName,
        int $actorUserId,
        string $nowStr,
    ): void {
        try {
            $stmtClose = $this->pdo->prepare("
                UPDATE `ci_user_assignments`
                SET `unassigned_at` = :u_at, `unassigned_by_user_id` = :u_by, `updated_at` = :upd
                WHERE `ci_id` = :ci_id AND `unassigned_at` IS NULL
            ");
            $stmtClose->execute([
                ':u_at'  => $nowStr,
                ':u_by'  => $actorUserId > 0 ? $actorUserId : null,
                ':upd'   => $nowStr,
                ':ci_id' => $ciId,
            ]);

            if ($newUserId !== null && $newUserId > 0) {
                $stmtIns = $this->pdo->prepare("
                    INSERT INTO `ci_user_assignments` (
                        `ci_id`, `user_id`, `user_display_name_snapshot`,
                        `assigned_at`, `assigned_by_user_id`, `assign_note`, `created_at`, `updated_at`
                    ) VALUES (
                        :ci_id, :user_id, :snapshot,
                        :assigned_at, :assigned_by, :note, :created_at, :updated_at
                    )
                ");
                $stmtIns->execute([
                    ':ci_id'       => $ciId,
                    ':user_id'     => $newUserId,
                    ':snapshot'    => $displayName !== '' ? $displayName : ('User #' . $newUserId),
                    ':assigned_at' => $nowStr,
                    ':assigned_by' => $actorUserId > 0 ? $actorUserId : null,
                    ':note'        => 'Datenimport (F-135)',
                    ':created_at'  => $nowStr,
                    ':updated_at'  => $nowStr,
                ]);
            }
        } catch (Throwable) {
            // Minimal-Schemas ohne ci_user_assignments tolerieren
        }
    }

    /**
     * @param list<int> $contractIds
     */
    private function syncContractAssetLinks(int $ciId, array $contractIds, string $nowStr): void
    {
        try {
            $del = $this->pdo->prepare("DELETE FROM `contract_asset_links` WHERE `ci_item_id` = :ci_id");
            $del->execute([':ci_id' => $ciId]);

            if ($contractIds === []) {
                return;
            }
            $ins = $this->pdo->prepare("
                INSERT INTO `contract_asset_links` (`contract_id`, `ci_item_id`, `created_at`)
                VALUES (:cid, :ci_id, :created_at)
            ");
            foreach (array_unique($contractIds) as $cid) {
                $ins->execute([
                    ':cid'        => (int) $cid,
                    ':ci_id'      => $ciId,
                    ':created_at' => $nowStr,
                ]);
            }
        } catch (Throwable) {
            // Minimal-Schemas ohne contract_asset_links tolerieren
        }
    }

    /**
     * @return array<int, list<string>>
     */
    private function fetchContractNumbersByCiId(): array
    {
        $map = [];
        try {
            $stmt = $this->pdo->query("
                SELECT cal.ci_item_id, c.contract_number
                FROM `contract_asset_links` cal
                INNER JOIN `contracts` c ON c.id = cal.contract_id
                ORDER BY c.contract_number ASC
            ");
            if ($stmt !== false) {
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $map[(int) $row['ci_item_id']][] = (string) $row['contract_number'];
                }
            }
        } catch (Throwable) {
            return [];
        }
        return $map;
    }
}
