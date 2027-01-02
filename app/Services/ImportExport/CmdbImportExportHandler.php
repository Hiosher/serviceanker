<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\ImportExportDomain;
use App\Enums\ImportMode;
use App\Models\CustomCiType;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use App\Services\CmdbNumberingService;
use PDO;

/**
 * Domänen-Handler für den strukturierten Import und Export von Configuration Items (CMDB, F-019).
 *
 * Unterstützt die Dubletten-Erkennung über `asset_tag`, `ci_number`, `name` oder `serial_number`
 * (JSON-Pfad `$.serial_number`), löst Benutzerreferenzen über `owner_email` auf und protokolliert
 * jede eingefügte oder aktualisierte Zeile im Audit-Trail.
 */
final class CmdbImportExportHandler implements DomainImportExportHandlerInterface, DomainImportExportCapabilitiesInterface
{
    private CmdbNumberingService $numberingService;

    public function __construct(
        private PDO $pdo,
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock,
        ?CmdbNumberingService $numberingService = null,
    ) {
        $this->numberingService = $numberingService ?? new CmdbNumberingService($this->pdo, $this->clock);
    }

    public function getDomain(): ImportExportDomain
    {
        return ImportExportDomain::CMDB;
    }

    public function getSupportedEntities(): array
    {
        return [
            'configuration_item' => 'Configuration Items (Inventar)',
        ];
    }

    public function getAvailableFields(string $entityType): array
    {
        return [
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
                'options'       => array_map(static fn(CiStatus $s) => $s->value, CiStatus::cases()),
            ],
            'serial_number' => [
                'label'         => 'Seriennummer (Hardware)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => true,
            ],
            'location' => [
                'label'         => 'Standort / Raum',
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
                'label'         => 'Zuständiger Benutzer (E-Mail)',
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
    }

    public function findExistingIdentifier(string $entityType, string $matchingKey, mixed $value): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $cleanVal = trim((string) $value);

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

    public function validateRow(string $entityType, array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];

        // 1. Identifikator prüfen
        $existingId = null;
        $identifierVal = null;
        if ($matchingKey !== null && isset($data[$matchingKey]) && trim((string) $data[$matchingKey]) !== '') {
            $identifierVal = trim((string) $data[$matchingKey]);
            $existingId = $this->findExistingIdentifier($entityType, $matchingKey, $identifierVal);
        }

        // Modus-Validierung (Insert Only vs Update Only)
        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            $errors[] = "Datensatz mit Identifikator '{$identifierVal}' ({$matchingKey}) existiert bereits (Modus: Nur Neu).";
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
        $rawStatus = trim((string) ($data['status'] ?? ''));
        if ($rawStatus !== '') {
            $ciStatus = CiStatus::tryFrom(strtolower($rawStatus));
            if ($ciStatus === null) {
                $errors[] = "Ungültiger CI-Status '{$rawStatus}'. Erlaubt: " . implode(', ', array_map(static fn(CiStatus $s) => $s->value, CiStatus::cases()));
            } else {
                $normalized['status'] = $ciStatus->value;
            }
        } else {
            $normalized['status'] = CiStatus::OPERATIONAL->value;
        }

        // 5. IP-Adresse prüfen (falls angegeben)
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

        // 6. Owner-Auflösung via E-Mail (falls angegeben)
        $ownerEmail = trim((string) ($data['owner_email'] ?? ''));
        if ($ownerEmail !== '') {
            $stmt = $this->pdo->prepare("SELECT id FROM `users` WHERE `email` = :email LIMIT 1");
            $stmt->execute([':email' => $ownerEmail]);
            $ownerId = $stmt->fetchColumn();
            if ($ownerId === false) {
                $errors[] = "Zuständiger Benutzer mit E-Mail '{$ownerEmail}' wurde nicht gefunden.";
            } else {
                $normalized['owner_id'] = (int) $ownerId;
            }
        } else {
            $normalized['owner_id'] = null;
        }

        // 7. Weitere Felder
        $normalized['asset_tag'] = !empty($data['asset_tag']) ? trim((string) $data['asset_tag']) : null;
        $normalized['ci_number'] = !empty($data['ci_number']) ? trim((string) $data['ci_number']) : null;
        $normalized['location'] = !empty($data['location']) ? trim((string) $data['location']) : null;
        $normalized['discovery_source'] = !empty($data['discovery_source']) ? trim((string) $data['discovery_source']) : 'import';

        // Seriennummer in attributes ablegen
        $serialNumber = !empty($data['serial_number']) ? trim((string) $data['serial_number']) : null;
        $normalized['serial_number'] = $serialNumber;

        if (!empty($errors)) {
            return ValidationResultDto::error($errors, $normalized, $existingId);
        }

        $action = $existingId !== null ? 'update' : 'insert';
        return ValidationResultDto::success($action, $normalized, $existingId);
    }

    public function executeInsert(string $entityType, array $data, int $userId): int
    {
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

        $stmt = $this->pdo->prepare("
            INSERT INTO `configuration_items` (
                `ci_number`, `asset_tag`, `name`, `type`, `status`,
                `owner_id`, `location`, `ip_address`, `attributes`,
                `discovery_source`, `last_discovery_sync_at`, `created_at`, `updated_at`
            ) VALUES (
                :ci_number, :asset_tag, :name, :type, :status,
                :owner_id, :location, :ip_address, :attributes,
                :discovery_source, :sync_at, :created_at, :updated_at
            )
        ");

        $nowStr = $now->format('Y-m-d H:i:s');
        $stmt->execute([
            ':ci_number'        => $ciNumber,
            ':asset_tag'        => $assetTag,
            ':name'             => $data['name'],
            ':type'             => $data['type'],
            ':status'           => $data['status'] ?? CiStatus::OPERATIONAL->value,
            ':owner_id'         => $data['owner_id'] ?? null,
            ':location'         => $data['location'] ?? null,
            ':ip_address'       => $data['ip_address'] ?? null,
            ':attributes'       => !empty($attributes) ? json_encode($attributes, JSON_THROW_ON_ERROR) : null,
            ':discovery_source' => $data['discovery_source'] ?? 'import',
            ':sync_at'          => $nowStr,
            ':created_at'       => $nowStr,
            ':updated_at'       => $nowStr,
        ]);

        $newId = (int) $this->pdo->lastInsertId();

        // Revisionssicheres Audit-Log für die erstellte CI
        $this->auditLogRepository->insert(
            new RecordAuditLogDto(
                actorUserId: $userId,
                entityType: 'configuration_item',
                entityId: $newId,
                action: 'imported_insert',
                oldValues: null,
                newValues: [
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

    public function executeUpdate(string $entityType, int $id, array $data, int $userId): void
    {
        // Altzustand für Audit-Log laden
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
        if (array_key_exists('location', $data)) {
            $fields[] = "`location` = :location";
            $params[':location'] = $data['location'];
        }
        if (array_key_exists('ip_address', $data)) {
            $fields[] = "`ip_address` = :ip_address";
            $params[':ip_address'] = $data['ip_address'];
        }
        if (array_key_exists('owner_id', $data)) {
            $fields[] = "`owner_id` = :owner_id";
            $params[':owner_id'] = $data['owner_id'];
        }

        // Seriennummer in attributes mergen
        if (!empty($data['serial_number'])) {
            $existingAttrs = !empty($oldRow['attributes']) ? json_decode((string) $oldRow['attributes'], true) : [];
            $existingAttrs['serial_number'] = $data['serial_number'];
            $fields[] = "`attributes` = :attributes";
            $params[':attributes'] = json_encode($existingAttrs, JSON_THROW_ON_ERROR);
        }

        $nowStr = $this->clock->now()->format('Y-m-d H:i:s');
        $fields[] = "`updated_at` = :updated_at";
        $params[':updated_at'] = $nowStr;

        $sql = "UPDATE `configuration_items` SET " . implode(', ', $fields) . " WHERE id = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        // Revisionssicheres Audit-Log für das Update
        $this->auditLogRepository->insert(
            new RecordAuditLogDto(
                actorUserId: $userId,
                entityType: 'configuration_item',
                entityId: $id,
                action: 'imported_update',
                oldValues: $oldRow ?: null,
                newValues: $data
            ),
            $this->clock->now()
        );
    }

    public function getExportData(string $entityType, ?array $filters = null): array
    {
        $sql = "
            SELECT ci.ci_number, ci.name, ci.type, ci.status, ci.asset_tag,
                   ci.attributes,
                   ci.location, ci.ip_address, u.email as owner_email,
                   ci.discovery_source, ci.created_at, ci.updated_at
            FROM `configuration_items` ci
            LEFT JOIN `users` u ON ci.owner_id = u.id
            WHERE 1=1
        ";
        $params = [];

        if (!empty($filters['type'])) {
            $sql .= " AND ci.type = :type";
            $params[':type'] = trim((string) $filters['type']);
        }
        if (!empty($filters['status'])) {
            $sql .= " AND ci.status = :status";
            $params[':status'] = trim((string) $filters['status']);
        }
        if (!empty($filters['search'])) {
            $needle = '%' . strtr(trim((string) $filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND (ci.name LIKE :q1 ESCAPE '!' OR ci.ci_number LIKE :q2 ESCAPE '!' OR ci.asset_tag LIKE :q3 ESCAPE '!' OR ci.ip_address LIKE :q4 ESCAPE '!' OR ci.location LIKE :q5 ESCAPE '!')";
            $params[':q1'] = $needle;
            $params[':q2'] = $needle;
            $params[':q3'] = $needle;
            $params[':q4'] = $needle;
            $params[':q5'] = $needle;
        }

        $sql .= " ORDER BY ci.name ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $attrs = is_string($row['attributes'] ?? null) ? json_decode($row['attributes'], true) : null;
            $serialNumber = is_array($attrs) ? ($attrs['serial_number'] ?? null) : null;
            unset($row['attributes']);
            $row['serial_number'] = $serialNumber;
            $rows[] = $row;
        }
        return $rows;
    }

    public function getExportFilterDefinitions(string $entityType): array
    {
        $typeOptions = [];
        foreach ($this->getAvailableCiTypes() as $t) {
            $typeOptions[$t->value] = $t->label();
        }
        $statusOptions = [];
        foreach (CiStatus::cases() as $s) {
            $statusOptions[$s->value] = $s->label();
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
            'search' => [
                'label'       => 'Suchbegriff (Name, CI-Nr., Inventarnr., IP, Standort)',
                'type'        => 'text',
                'placeholder' => 'z. B. SRV-01 oder 10.0.',
            ],
        ];
    }

    public function getSampleRows(string $entityType): array
    {
        return [
            [
                'name'             => 'app-srv-01',
                'asset_tag'        => 'INV-2026-0001',
                'ci_number'        => 'CI-SRV-260001',
                'type'             => 'server',
                'status'           => 'operational',
                'serial_number'    => 'SN-DL380-9001',
                'location'         => 'Rechenzentrum 1 / Rack A2',
                'ip_address'       => '10.10.20.11',
                'owner_email'      => 'admin@serviceanker.local',
                'discovery_source' => 'CSV-Import',
            ],
            [
                'name'             => 'ERP-Kernsystem',
                'asset_tag'        => 'INV-2026-0002',
                'ci_number'        => 'CI-SW-260001',
                'type'             => 'software',
                'status'           => 'operational',
                'serial_number'    => '',
                'location'         => 'Rechenzentrum 1',
                'ip_address'       => '',
                'owner_email'      => 'admin@serviceanker.local',
                'discovery_source' => 'CSV-Import',
            ],
        ];
    }

    public function getFieldAliases(string $entityType): array
    {
        return [
            'name'             => ['hostname', 'host', 'bezeichnung', 'ci_name', 'asset_name', 'device_name', 'geraetename', 'titel'],
            'asset_tag'        => ['inventarnummer', 'inventarnr', 'inv_nr', 'assettag', 'asset_id', 'tag'],
            'ci_number'        => ['ci_nr', 'cinummer', 'ci_id', 'nummer'],
            'type'             => ['ci_type', 'ci_typ', 'geraetetyp', 'kategorie', 'typ', 'asset_type'],
            'status'           => ['ci_status', 'betriebsstatus', 'zustand', 'state'],
            'serial_number'    => ['seriennummer', 'seriennr', 'sn', 'serial', 'serialno'],
            'location'         => ['standort', 'ort', 'raum', 'room', 'site', 'standort_raum'],
            'ip_address'       => ['ip', 'ipadresse', 'ipv4', 'ipv6', 'ip_addr'],
            'owner_email'      => ['owner', 'besitzer', 'verantwortlicher', 'zustaendiger', 'owner_mail', 'email', 'e_mail'],
            'discovery_source' => ['quelle', 'erfassungsquelle', 'source', 'herkunft'],
        ];
    }

    public function getDefaultMatchingKey(string $entityType): ?string
    {
        return 'asset_tag';
    }

    /**
     * @return list<CiType|CustomCiType>
     */
    private function getAvailableCiTypes(): array
    {
        return (new CmdbTypeTemplateRepository($this->pdo))->getAvailableTypes();
    }
}
