<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ImportExportDomain;
use App\Enums\ImportMode;
use App\Enums\LocationType;
use App\Repositories\AuditLogRepository;
use App\Repositories\LocationRepository;
use PDO;

/**
 * Domänen-Handler für den Import und Export der hierarchischen Standortverwaltung (F-126, F-135).
 *
 * Unterstützt die 4-stufige Hierarchie (`site -> building -> floor -> room`), löst Elternknoten
 * über `parent_code`, `parent_path` oder implizit aus `full_path` auf, prüft Typ-Hierarchie
 * (`LocationType::isParentTypeAllowed()`) sowie Zyklenfreiheit und exportiert stets in
 * topologischer Baumreihenfolge für verlustfreien Round-Trip-Reimport.
 */
final class LocationImportExportHandler implements DomainImportExportHandlerInterface, DomainImportExportCapabilitiesInterface
{
    public function __construct(
        private PDO $pdo,
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock,
    ) {}

    // =========================================================================
    // 1. METADATEN, FELDSCHEMA & IDENTIFIKATOR-AUFLÖSUNG
    // =========================================================================

    public function getDomain(): ImportExportDomain
    {
        return ImportExportDomain::LOCATIONS;
    }

    public function getSupportedEntities(): array
    {
        return [
            'location' => 'Standorte, Gebäude, Etagen & Räume',
        ];
    }

    public function getAvailableFields(string $entityType): array
    {
        return [
            'full_path' => [
                'label'         => 'Vollständiger Standortpfad (z. B. Hauptstandort › Gebäude A › 2. OG › Raum 204)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => true,
            ],
            'code' => [
                'label'         => 'Standort-Kürzel (z. B. HQ-A-204)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => true,
            ],
            'name' => [
                'label'         => 'Bezeichnung (Name des Standorts / Gebäudes / Raums)',
                'type'          => 'string',
                'required'      => true,
                'is_identifier' => false,
            ],
            'type' => [
                'label'         => 'Ebene / Typ (site, building, floor, room)',
                'type'          => 'enum',
                'required'      => true,
                'is_identifier' => false,
                'options'       => array_map(static fn(LocationType $t): string => $t->value, LocationType::cases()),
            ],
            'parent_code' => [
                'label'         => 'Kürzel des übergeordneten Standorts',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'parent_path' => [
                'label'         => 'Pfad des übergeordneten Standorts (z. B. Hauptstandort › Gebäude A)',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'description' => [
                'label'         => 'Beschreibung / Adresse / Hinweise',
                'type'          => 'string',
                'required'      => false,
                'is_identifier' => false,
            ],
            'sort_order' => [
                'label'         => 'Sortierreihenfolge (Standard: 100)',
                'type'          => 'integer',
                'required'      => false,
                'is_identifier' => false,
            ],
            'is_active' => [
                'label'         => 'Aktiv (1 / Ja, 0 / Nein)',
                'type'          => 'boolean',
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
        $clean = trim((string) $value);
        $index = $this->buildTreeIndex();

        if ($matchingKey === 'code') {
            return $index['by_code'][self::asciiLower($clean)] ?? null;
        }
        if ($matchingKey === 'full_path') {
            return $index['by_path'][self::normalizePathKey($clean)] ?? null;
        }

        return null;
    }

    // =========================================================================
    // 2. ZEILEN-VALIDIERUNG (HIERARCHIE & ZYKLENPRÜFUNG)
    // =========================================================================

    public function validateRow(string $entityType, array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
    {
        $errors = [];
        $normalized = [];
        $index = $this->buildTreeIndex();

        $fullPathRaw = trim((string) ($data['full_path'] ?? ''));
        $code = trim((string) ($data['code'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));
        $parentCode = trim((string) ($data['parent_code'] ?? ''));
        $parentPath = trim((string) ($data['parent_path'] ?? ''));

        // Falls full_path gesetzt ist, fehlenden Namen / parent_path daraus ableiten
        if ($fullPathRaw !== '') {
            $segments = self::splitPath($fullPathRaw);
            if ($name === '' && $segments !== []) {
                $name = $segments[count($segments) - 1];
            }
            if ($parentPath === '' && $parentCode === '' && count($segments) > 1) {
                $parentPath = implode(LocationRepository::PATH_SEPARATOR, array_slice($segments, 0, -1));
            }
        }

        // Bestehenden Datensatz auflösen
        $existingId = null;
        if ($matchingKey === 'code' && $code !== '') {
            $existingId = $index['by_code'][self::asciiLower($code)] ?? null;
        } elseif ($matchingKey === 'full_path' && $fullPathRaw !== '') {
            $existingId = $index['by_path'][self::normalizePathKey($fullPathRaw)] ?? null;
        } elseif ($matchingKey !== null && isset($data[$matchingKey]) && trim((string) $data[$matchingKey]) !== '') {
            $existingId = $this->findExistingIdentifier('location', $matchingKey, trim((string) $data[$matchingKey]));
        }

        // Fallback-Lookup über komponierten Pfad (parent_path + name), falls full_path nicht separat angegeben
        if ($existingId === null && $name !== '') {
            $derivedPath = $parentPath !== '' ? ($parentPath . LocationRepository::PATH_SEPARATOR . $name) : $name;
            if ($parentCode !== '' && isset($index['by_code'][self::asciiLower($parentCode)])) {
                $pId = $index['by_code'][self::asciiLower($parentCode)];
                $pFull = $index['nodes'][$pId]['full_path'] ?? '';
                if ($pFull !== '') {
                    $derivedPath = $pFull . LocationRepository::PATH_SEPARATOR . $name;
                }
            }
            $existingId = $index['by_path'][self::normalizePathKey($derivedPath)] ?? null;
        }

        if ($mode === ImportMode::INSERT_ONLY && $existingId !== null) {
            return ValidationResultDto::error(["Standort '{$name}' existiert bereits (Modus: Nur Neu)."], $data, $existingId);
        }
        if ($mode === ImportMode::UPDATE_ONLY && $existingId === null) {
            return ValidationResultDto::error(["Standort '{$name}' wurde nicht gefunden (Modus: Nur Aktualisieren)."], $data, null);
        }

        if ($existingId === null && $name === '') {
            $errors[] = "Pflichtfeld 'name' fehlt.";
        }
        if ($name !== '' && strlen($name) > 150) {
            $errors[] = "Standortname überschreitet 150 Zeichen.";
        }
        if ($code !== '' && strlen($code) > 50) {
            $errors[] = "Standort-Kürzel überschreitet 50 Zeichen.";
        }

        // Code-Eindeutigkeit prüfen
        if ($code !== '') {
            $codeOwnerId = $index['by_code'][self::asciiLower($code)] ?? null;
            if ($codeOwnerId !== null && $codeOwnerId !== $existingId) {
                $errors[] = "Standort-Kürzel '{$code}' ist bereits vergeben.";
            }
        }

        // Typ prüfen
        $rawType = strtolower(trim((string) ($data['type'] ?? '')));
        $typeEnum = null;
        if ($rawType !== '') {
            $typeEnum = LocationType::tryFrom($rawType);
            if ($typeEnum === null) {
                $errors[] = "Ungültiger Standort-Typ '{$rawType}'. Erlaubt: site, building, floor, room.";
            }
        } elseif ($existingId !== null && isset($index['nodes'][$existingId])) {
            $typeEnum = $index['nodes'][$existingId]['type'];
        } else {
            $errors[] = "Pflichtfeld 'type' (site, building, floor, room) fehlt.";
        }

        // Elternknoten auflösen & Hierarchie prüfen
        $parentId = null;
        $parentType = null;
        $hasParentInput = $parentCode !== '' || $parentPath !== '' || array_key_exists('parent_code', $data) || array_key_exists('parent_path', $data) || $fullPathRaw !== '';

        if ($parentCode !== '') {
            $parentId = $index['by_code'][self::asciiLower($parentCode)] ?? null;
            if ($parentId === null) {
                $errors[] = "Übergeordneter Standort mit Kürzel '{$parentCode}' wurde nicht gefunden.";
            }
        } elseif ($parentPath !== '') {
            $parentId = $index['by_path'][self::normalizePathKey($parentPath)] ?? null;
            if ($parentId === null) {
                $errors[] = "Übergeordneter Standort mit Pfad '{$parentPath}' wurde nicht gefunden.";
            }
        } elseif ($existingId !== null && !$hasParentInput && isset($index['nodes'][$existingId])) {
            $parentId = $index['nodes'][$existingId]['parent_id'];
        }

        if ($parentId !== null && isset($index['nodes'][$parentId])) {
            $parentType = $index['nodes'][$parentId]['type'];
        }

        if ($existingId !== null && $parentId !== null) {
            if ($parentId === $existingId) {
                $errors[] = 'Ein Standort darf nicht sich selbst als Elternknoten referenzieren.';
            } elseif ($this->wouldCreateCycle($existingId, $parentId, $index['nodes'])) {
                $errors[] = 'Zyklische Standort-Hierarchie erkannt.';
            }
        }

        if ($typeEnum !== null && $errors === []) {
            if (!$typeEnum->isParentTypeAllowed($parentType)) {
                $expected = array_map(
                    static fn(?LocationType $t): string => $t === null ? 'Root (kein Elternknoten)' : $t->value,
                    $typeEnum->allowedParentTypes()
                );
                $actualDesc = $parentType === null ? 'Root (kein Elternknoten)' : $parentType->value;
                $errors[] = "Standort-Typ '{$typeEnum->value}' ist unter '{$actualDesc}' nicht zulässig. Erlaubt: " . implode(', ', $expected) . '.';
            }
        }

        // Sortierung & Beschreibung & Aktiv
        $sortOrder = 100;
        if (array_key_exists('sort_order', $data) && trim((string) $data['sort_order']) !== '') {
            if (!is_numeric($data['sort_order'])) {
                $errors[] = "Ungültige Sortierreihenfolge '{$data['sort_order']}'.";
            } else {
                $sortOrder = (int) $data['sort_order'];
            }
        } elseif ($existingId !== null && isset($index['nodes'][$existingId])) {
            $sortOrder = (int) $index['nodes'][$existingId]['sort_order'];
        }

        $description = null;
        if (array_key_exists('description', $data)) {
            $desc = trim((string) ($data['description'] ?? ''));
            if (strlen($desc) > 500) {
                $errors[] = 'Beschreibung überschreitet 500 Zeichen.';
            }
            $description = $desc !== '' ? $desc : null;
        }

        if ($existingId === null) {
            $rawActive = $data['is_active'] ?? '1';
            $isActive = in_array(strtolower(trim((string) $rawActive)), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
            $normalized = [
                'parent_id'   => $parentId,
                'type'        => $typeEnum?->value ?? LocationType::SITE->value,
                'name'        => $name,
                'code'        => $code !== '' ? $code : null,
                'description' => $description,
                'sort_order'  => $sortOrder,
                'is_active'   => $isActive,
            ];
        } else {
            if ($name !== '') {
                $normalized['name'] = $name;
            }
            if ($typeEnum !== null) {
                $normalized['type'] = $typeEnum->value;
            }
            if ($hasParentInput) {
                $normalized['parent_id'] = $parentId;
            }
            if (array_key_exists('code', $data)) {
                $normalized['code'] = $code !== '' ? $code : null;
            }
            if (array_key_exists('description', $data)) {
                $normalized['description'] = $description;
            }
            if (array_key_exists('sort_order', $data) && trim((string) $data['sort_order']) !== '') {
                $normalized['sort_order'] = $sortOrder;
            }
            if (array_key_exists('is_active', $data) && trim((string) $data['is_active']) !== '') {
                $normalized['is_active'] = in_array(strtolower(trim((string) $data['is_active'])), ['1', 'true', 'ja', 'yes'], true) ? 1 : 0;
            }
        }

        if ($errors !== []) {
            return ValidationResultDto::error($errors, $normalized, $existingId);
        }

        return ValidationResultDto::success($existingId !== null ? 'update' : 'insert', $normalized, $existingId);
    }

    // =========================================================================
    // 3. PERSISTENZ (INSERT / UPDATE) & BAUM-EXPORT
    // =========================================================================

    public function executeInsert(string $entityType, array $data, int $userId): int
    {
        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `locations` (
                `parent_id`, `type`, `name`, `code`, `description`,
                `sort_order`, `is_active`, `created_at`, `updated_at`
            ) VALUES (
                :parent_id, :type, :name, :code, :description,
                :sort_order, :is_active, :created_at, :updated_at
            )
        ");
        $stmt->execute([
            ':parent_id'   => $data['parent_id'] ?? null,
            ':type'        => (string) $data['type'],
            ':name'        => (string) $data['name'],
            ':code'        => $data['code'] ?? null,
            ':description' => $data['description'] ?? null,
            ':sort_order'  => (int) ($data['sort_order'] ?? 100),
            ':is_active'   => (int) ($data['is_active'] ?? 1),
            ':created_at'  => $nowStr,
            ':updated_at'  => $nowStr,
        ]);

        $newId = (int) $this->pdo->lastInsertId();
        $this->auditLogRepository->insert(
            new RecordAuditLogDto($userId, 'location', $newId, 'imported_insert', null, $data),
            $now
        );
        return $newId;
    }

    public function executeUpdate(string $entityType, int $id, array $data, int $userId): void
    {
        $now = $this->clock->now();
        $nowStr = $now->format('Y-m-d H:i:s');

        $stmtOld = $this->pdo->prepare("SELECT * FROM `locations` WHERE `id` = :id LIMIT 1");
        $stmtOld->execute([':id' => $id]);
        $oldRow = $stmtOld->fetch(PDO::FETCH_ASSOC);

        $fields = [];
        $params = [':id' => $id];
        foreach (['parent_id', 'type', 'name', 'code', 'description', 'sort_order', 'is_active'] as $col) {
            if (array_key_exists($col, $data)) {
                $fields[] = "`{$col}` = :{$col}";
                $params[':' . $col] = $data[$col];
            }
        }
        $fields[] = "`updated_at` = :updated_at";
        $params[':updated_at'] = $nowStr;

        $stmt = $this->pdo->prepare("UPDATE `locations` SET " . implode(', ', $fields) . " WHERE `id` = :id");
        $stmt->execute($params);

        $this->auditLogRepository->insert(
            new RecordAuditLogDto($userId, 'location', $id, 'imported_update', $oldRow ?: null, $data),
            $now
        );
    }

    public function getExportData(string $entityType, ?array $filters = null): array
    {
        $repo = new LocationRepository($this->pdo);
        $tree = $repo->findAllTree(false, false);

        $byId = [];
        foreach ($tree as $loc) {
            $byId[$loc->id] = $loc;
        }

        $filterType = !empty($filters['type']) ? strtolower(trim((string) $filters['type'])) : null;
        $filterActive = isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null
            ? in_array(strtolower((string) $filters['is_active']), ['1', 'true', 'ja', 'yes'], true)
            : null;
        $filterSearch = !empty($filters['search']) ? self::asciiLower(trim((string) $filters['search'])) : null;

        $rows = [];
        foreach ($tree as $loc) {
            if ($filterType !== null && $loc->type->value !== $filterType) {
                continue;
            }
            if ($filterActive !== null && $loc->isActive !== $filterActive) {
                continue;
            }
            $parent = $loc->parentId !== null ? ($byId[$loc->parentId] ?? null) : null;
            if ($filterSearch !== null) {
                $hay = self::asciiLower($loc->fullPath . ' ' . ($loc->code ?? '') . ' ' . ($loc->description ?? ''));
                if (!str_contains($hay, $filterSearch)) {
                    continue;
                }
            }

            $rows[] = [
                'full_path'   => $loc->fullPath,
                'code'        => $loc->code ?? '',
                'name'        => $loc->name,
                'type'        => $loc->type->value,
                'parent_code' => $parent?->code ?? '',
                'parent_path' => $parent?->fullPath ?? '',
                'description' => $loc->description ?? '',
                'sort_order'  => $loc->sortOrder,
                'is_active'   => $loc->isActive ? 1 : 0,
                'created_at'  => $loc->createdAt?->format('Y-m-d H:i:s') ?? '',
                'updated_at'  => $loc->updatedAt?->format('Y-m-d H:i:s') ?? '',
            ];
        }

        return $rows;
    }

    public function getExportFilterDefinitions(string $entityType): array
    {
        $typeOptions = [];
        foreach (LocationType::cases() as $t) {
            $typeOptions[$t->value] = $t->label();
        }
        return [
            'type' => [
                'label'   => 'Ebene / Typ',
                'type'    => 'select',
                'options' => $typeOptions,
            ],
            'is_active' => [
                'label'   => 'Aktiv-Status',
                'type'    => 'select',
                'options' => ['1' => 'Aktiv', '0' => 'Inaktiv'],
            ],
            'search' => [
                'label'       => 'Suchbegriff (Pfad, Name, Kürzel)',
                'type'        => 'text',
                'placeholder' => 'z. B. Gebäude A oder Raum 204',
            ],
        ];
    }

    public function getSampleRows(string $entityType): array
    {
        return [
            [
                'full_path'   => 'Hauptstandort',
                'code'        => 'HQ',
                'name'        => 'Hauptstandort',
                'type'        => 'site',
                'parent_code' => '',
                'parent_path' => '',
                'description' => 'Zentrale Unternehmensverwaltung',
                'sort_order'  => '10',
                'is_active'   => '1',
            ],
            [
                'full_path'   => 'Hauptstandort › Gebäude A',
                'code'        => 'HQ-A',
                'name'        => 'Gebäude A',
                'type'        => 'building',
                'parent_code' => 'HQ',
                'parent_path' => 'Hauptstandort',
                'description' => 'Verwaltungsgebäude Nord',
                'sort_order'  => '10',
                'is_active'   => '1',
            ],
            [
                'full_path'   => 'Hauptstandort › Gebäude A › 2. OG',
                'code'        => 'HQ-A-02',
                'name'        => '2. OG',
                'type'        => 'floor',
                'parent_code' => 'HQ-A',
                'parent_path' => 'Hauptstandort › Gebäude A',
                'description' => 'IT & Fachabteilungen',
                'sort_order'  => '20',
                'is_active'   => '1',
            ],
            [
                'full_path'   => 'Hauptstandort › Gebäude A › 2. OG › Raum 204',
                'code'        => 'HQ-A-02-204',
                'name'        => 'Raum 204',
                'type'        => 'room',
                'parent_code' => 'HQ-A-02',
                'parent_path' => 'Hauptstandort › Gebäude A › 2. OG',
                'description' => 'Server- & Technikraum',
                'sort_order'  => '10',
                'is_active'   => '1',
            ],
        ];
    }

    public function getFieldAliases(string $entityType): array
    {
        return [
            'full_path'   => ['pfad', 'standortpfad', 'path', 'hierarchy', 'vollpfad'],
            'code'        => ['kuerzel', 'standort_code', 'location_code', 'raumnummer'],
            'name'        => ['bezeichnung', 'standort', 'titel', 'label'],
            'type'        => ['ebene', 'typ', 'location_type', 'level'],
            'parent_code' => ['eltern_code', 'uebergeordnet_code', 'parent_kuerzel'],
            'parent_path' => ['eltern_pfad', 'uebergeordnet_pfad', 'parent'],
            'description' => ['beschreibung', 'adresse', 'hinweis', 'notiz'],
            'sort_order'  => ['sortierung', 'reihenfolge', 'order'],
            'is_active'   => ['aktiv', 'active', 'status'],
        ];
    }

    public function getDefaultMatchingKey(string $entityType): ?string
    {
        return 'full_path';
    }

    // =========================================================================
    // 4. INTERNE HELFER
    // =========================================================================

    /**
     * @return array{
     *     nodes: array<int, array{id: int, parent_id: ?int, type: LocationType, full_path: string, sort_order: int}>,
     *     by_code: array<string, int>,
     *     by_path: array<string, int>
     * }
     */
    private function buildTreeIndex(): array
    {
        $repo = new LocationRepository($this->pdo);
        $tree = $repo->findAllTree(false, false);

        $nodes = [];
        $byCode = [];
        $byPath = [];
        foreach ($tree as $loc) {
            $nodes[$loc->id] = [
                'id'         => $loc->id,
                'parent_id'  => $loc->parentId,
                'type'       => $loc->type,
                'full_path'  => $loc->fullPath,
                'sort_order' => $loc->sortOrder,
            ];
            if ($loc->code !== null && trim($loc->code) !== '') {
                $byCode[self::asciiLower(trim($loc->code))] = $loc->id;
            }
            $byPath[self::normalizePathKey($loc->fullPath)] = $loc->id;
        }

        return [
            'nodes'   => $nodes,
            'by_code' => $byCode,
            'by_path' => $byPath,
        ];
    }

    /**
     * @param array<int, array{id: int, parent_id: ?int, type: LocationType, full_path: string, sort_order: int}> $nodes
     */
    private function wouldCreateCycle(int $nodeId, int $proposedParentId, array $nodes): bool
    {
        $visited = [$nodeId => true];
        $current = $proposedParentId;
        for ($depth = 0; $depth < 50 && $current > 0; $depth++) {
            if (isset($visited[$current])) {
                return true;
            }
            $visited[$current] = true;
            $parentId = $nodes[$current]['parent_id'] ?? null;
            if ($parentId === null || $parentId <= 0) {
                return false;
            }
            $current = $parentId;
        }
        return false;
    }

    /**
     * @return list<string>
     */
    private static function splitPath(string $raw): array
    {
        $parts = preg_split('/\s*(?:›|>|\/)\s*/u', trim($raw)) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $t = trim($p);
            if ($t !== '') {
                $out[] = $t;
            }
        }
        return $out;
    }

    private static function normalizePathKey(string $raw): string
    {
        return implode('>', array_map(static fn(string $s): string => self::asciiLower($s), self::splitPath($raw)));
    }

    private static function asciiLower(string $value): string
    {
        $lower = strtr($value, ['Ä' => 'ä', 'Ö' => 'ö', 'Ü' => 'ü']);
        return function_exists('mb_strtolower') ? mb_strtolower($lower, 'UTF-8') : strtolower($lower);
    }
}
