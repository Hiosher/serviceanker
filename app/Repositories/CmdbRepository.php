<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\CiSelectionOptionDto;
use App\DTOs\CreateConfigurationItemDto;
use App\DTOs\UpdateConfigurationItemDto;
use App\Enums\ApprovalStatus;
use App\Enums\CiRelationType;
use App\Enums\CiNetworkExposure;
use App\Enums\CiSecurityCriticality;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\KedbStatus;
use App\Exceptions\ConflictException;
use App\Models\CiRelationship;
use App\Models\ConfigurationItem;
use App\Models\CustomCiType;
use App\Models\KnownError;
use App\Models\OrgPosition;
use App\Models\TicketApproval;
use App\Models\TicketApprovalVote;
use App\Models\TicketAssetLink;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Kapselt alle Datenbankoperationen für CMDB, Beziehungen, Ticket-Asset-Links,
 * Genehmigungsworkflows und KEDB (Meilenstein 4).
 * Strikt ohne Transaktionssteuerung und Geschäftslogik gemäß Architekturregel 3.
 */
class CmdbRepository
{
    private ?DateTimeZone $utc = null;

    public function __construct(
        private PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. Configuration Items (CIs)
    // =========================================================================

    private const CI_SELECT_FIELDS = "
        ci.*,
        u.first_name, u.last_name, u.email as owner_email,
        bo_u.first_name AS bo_first_name, bo_u.last_name AS bo_last_name,
        am_u.first_name AS am_first_name, am_u.last_name AS am_last_name,
        pos_bo.name AS business_owner_position_name, pos_bo.code AS business_owner_position_code,
        pos_to.name AS technical_owner_position_name, pos_to.code AS technical_owner_position_code,
        pos_am.name AS access_manager_position_name, pos_am.code AS access_manager_position_code
    ";

    private const CI_JOINS = "
        LEFT JOIN `users` u ON ci.owner_id = u.id
        LEFT JOIN `users` bo_u ON ci.business_owner_id = bo_u.id
        LEFT JOIN `users` am_u ON ci.access_manager_id = am_u.id
        LEFT JOIN `org_positions` pos_bo ON ci.business_owner_position_id = pos_bo.id
        LEFT JOIN `org_positions` pos_to ON ci.technical_owner_position_id = pos_to.id
        LEFT JOIN `org_positions` pos_am ON ci.access_manager_position_id = pos_am.id
    ";

    public function findById(int $id): ?ConfigurationItem
    {
        $stmt = $this->pdo->prepare("
            SELECT " . self::CI_SELECT_FIELDS . "
            FROM `configuration_items` ci
            " . self::CI_JOINS . "
            WHERE ci.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateCiRow($row) : null;
    }

    public function updateSecurityClassification(
        int $ciId,
        CiSecurityCriticality $criticality,
        CiNetworkExposure $exposure,
        DateTimeImmutable $nowUtc
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `configuration_items`
            SET `security_criticality` = :crit, `network_exposure` = :exp, `updated_at` = :now
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':crit' => $criticality->value,
            ':exp'  => $exposure->value,
            ':now'  => $nowUtc->format('Y-m-d H:i:s'),
            ':id'   => $ciId,
        ]);
    }

    /**
     * Liefert alle CI-IDs, für die der Benutzer direkt oder über eine aktive organisatorische Stelle verantwortlich ist.
     *
     * @return list<int>
     */
    public function findOwnedCiIdsForUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        $ids = [];
        $stmt = $this->pdo->prepare("
            SELECT `id` FROM `configuration_items`
            WHERE `owner_id` = :u1 OR `business_owner_id` = :u2 OR `access_manager_id` = :u3
        ");
        $stmt->execute([':u1' => $userId, ':u2' => $userId, ':u3' => $userId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $val) {
            $ids[(int) $val] = true;
        }

        try {
            $posStmt = $this->pdo->prepare("
                SELECT DISTINCT ci.`id`
                FROM `configuration_items` ci
                INNER JOIN `user_positions` up ON up.`user_id` = :uid AND up.`is_active` = 1
                WHERE ci.`business_owner_position_id` = up.`position_id`
                   OR ci.`technical_owner_position_id` = up.`position_id`
                   OR ci.`access_manager_position_id` = up.`position_id`
            ");
            $posStmt->execute([':uid' => $userId]);
            foreach ($posStmt->fetchAll(PDO::FETCH_COLUMN) as $val) {
                $ids[(int) $val] = true;
            }
        } catch (\Throwable) {
            // Tolerieren falls Minimal-Testschema ohne user_positions
        }

        return array_keys($ids);
    }

    public function findCiById(int $id): ?ConfigurationItem
    {
        return $this->findById($id);
    }

    public function findByCiNumber(string $ciNumber): ?ConfigurationItem
    {
        $stmt = $this->pdo->prepare("
            SELECT " . self::CI_SELECT_FIELDS . "
            FROM `configuration_items` ci
            " . self::CI_JOINS . "
            WHERE ci.ci_number = :ci_number
            LIMIT 1
        ");
        $stmt->execute([':ci_number' => $ciNumber]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateCiRow($row) : null;
    }

    public function findByAssetTag(string $assetTag): ?ConfigurationItem
    {
        $stmt = $this->pdo->prepare("
            SELECT " . self::CI_SELECT_FIELDS . "
            FROM `configuration_items` ci
            " . self::CI_JOINS . "
            WHERE ci.asset_tag = :asset_tag
            LIMIT 1
        ");
        $stmt->execute([':asset_tag' => $assetTag]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateCiRow($row) : null;
    }

    public function findBySerialNumber(string $serialNumber): ?ConfigurationItem
    {
        $needle = '%' . strtr($serialNumber, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $stmt = $this->pdo->prepare("
            SELECT " . self::CI_SELECT_FIELDS . "
            FROM `configuration_items` ci
            " . self::CI_JOINS . "
            WHERE ci.attributes LIKE :serial_number_needle ESCAPE '!'
        ");
        $stmt->execute([':serial_number_needle' => $needle]);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $attrs = is_string($row['attributes'] ?? null) ? json_decode($row['attributes'], true) : null;
            if (is_array($attrs) && (($attrs['serial_number'] ?? null) === $serialNumber || ($attrs['serial'] ?? null) === $serialNumber)) {
                return $this->hydrateCiRow($row);
            }
        }

        return null;
    }

    public function findByMacAddress(string $macAddress): ?ConfigurationItem
    {
        $needle = '%' . strtr($macAddress, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $stmt = $this->pdo->prepare("
            SELECT " . self::CI_SELECT_FIELDS . "
            FROM `configuration_items` ci
            " . self::CI_JOINS . "
            WHERE ci.attributes LIKE :mac_address_needle ESCAPE '!'
        ");
        $stmt->execute([':mac_address_needle' => $needle]);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $attrs = is_string($row['attributes'] ?? null) ? json_decode($row['attributes'], true) : null;
            if (is_array($attrs) && (($attrs['mac_address'] ?? null) === $macAddress || ($attrs['mac'] ?? null) === $macAddress)) {
                return $this->hydrateCiRow($row);
            }
        }

        return null;
    }

    /**
     * Ermittelt alle aktiven (nicht stillgelegten) CIs zu einem Identifikator für Fail-Closed Flotten-Ingest (F-108).
     * Liefert alle Treffer (0 = nicht gefunden, 1 = eindeutig, >1 = mehrdeutig -> HTTP 409).
     *
     * @param 'ci_number'|'asset_tag'|'hostname'|'ip_address'|'serial_number'|'mac_address' $kind
     * @return list<ConfigurationItem>
     */
    public function findActiveByIdentifier(string $kind, string $rawValue): array
    {
        $val = trim($rawValue);
        if ($val === '') {
            return [];
        }

        $activeClause = "ci.`status` NOT IN ('decommissioned', 'retired')";

        if ($kind === 'ci_number') {
            $stmt = $this->pdo->prepare("
                SELECT " . self::CI_SELECT_FIELDS . "
                FROM `configuration_items` ci
                " . self::CI_JOINS . "
                WHERE {$activeClause} AND LOWER(ci.`ci_number`) = LOWER(:val)
                LIMIT 5
            ");
            $stmt->execute([':val' => $val]);
            return $this->hydrateCiRows($stmt->fetchAll(PDO::FETCH_ASSOC));
        }

        if ($kind === 'asset_tag') {
            $stmt = $this->pdo->prepare("
                SELECT " . self::CI_SELECT_FIELDS . "
                FROM `configuration_items` ci
                " . self::CI_JOINS . "
                WHERE {$activeClause} AND LOWER(ci.`asset_tag`) = LOWER(:val)
                LIMIT 5
            ");
            $stmt->execute([':val' => $val]);
            return $this->hydrateCiRows($stmt->fetchAll(PDO::FETCH_ASSOC));
        }

        if ($kind === 'ip_address') {
            $stmt = $this->pdo->prepare("
                SELECT " . self::CI_SELECT_FIELDS . "
                FROM `configuration_items` ci
                " . self::CI_JOINS . "
                WHERE {$activeClause} AND ci.`ip_address` = :val
                LIMIT 5
            ");
            $stmt->execute([':val' => $val]);
            return $this->hydrateCiRows($stmt->fetchAll(PDO::FETCH_ASSOC));
        }

        if ($kind === 'hostname') {
            $lower = strtolower($val);
            $short = str_contains($lower, '.') ? explode('.', $lower, 2)[0] : $lower;
            $needleFull = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $lower) . '%';
            $needleShort = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $short) . '%';

            $stmt = $this->pdo->prepare("
                SELECT " . self::CI_SELECT_FIELDS . "
                FROM `configuration_items` ci
                " . self::CI_JOINS . "
                WHERE {$activeClause}
                  AND (LOWER(ci.`name`) = :h1
                       OR LOWER(ci.`name`) = :h2
                       OR LOWER(COALESCE(ci.`attributes`, '')) LIKE :h3 ESCAPE '!'
                       OR LOWER(COALESCE(ci.`attributes`, '')) LIKE :h4 ESCAPE '!')
                LIMIT 25
            ");
            $stmt->execute([
                ':h1' => $lower,
                ':h2' => $short,
                ':h3' => $needleFull,
                ':h4' => $needleShort,
            ]);

            $exact = [];
            $shortMatches = [];
            foreach ($this->hydrateCiRows($stmt->fetchAll(PDO::FETCH_ASSOC)) as $ci) {
                $ciNameLower = strtolower(trim($ci->name));
                $attrs = $ci->attributes ?? [];
                $attrFqdn = strtolower(trim((string) ($attrs['fqdn'] ?? '')));
                $attrHost = strtolower(trim((string) ($attrs['hostname'] ?? '')));

                if ($ciNameLower === $lower || ($attrFqdn !== '' && $attrFqdn === $lower) || ($attrHost !== '' && $attrHost === $lower)) {
                    $exact[$ci->id] = $ci;
                    continue;
                }
                if ($short !== $lower && ($ciNameLower === $short || ($attrHost !== '' && $attrHost === $short))) {
                    $shortMatches[$ci->id] = $ci;
                }
            }

            return $exact !== [] ? array_values($exact) : array_values($shortMatches);
        }

        if ($kind === 'serial_number') {
            $needle = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], strtolower($val)) . '%';
            $stmt = $this->pdo->prepare("
                SELECT " . self::CI_SELECT_FIELDS . "
                FROM `configuration_items` ci
                " . self::CI_JOINS . "
                WHERE {$activeClause}
                  AND LOWER(COALESCE(ci.`attributes`, '')) LIKE :needle ESCAPE '!'
                LIMIT 25
            ");
            $stmt->execute([':needle' => $needle]);
            $matches = [];
            foreach ($this->hydrateCiRows($stmt->fetchAll(PDO::FETCH_ASSOC)) as $ci) {
                $attrs = $ci->attributes ?? [];
                $sn = trim((string) ($attrs['serial_number'] ?? $attrs['serial'] ?? ''));
                if ($sn !== '' && strcasecmp($sn, $val) === 0) {
                    $matches[$ci->id] = $ci;
                }
            }
            return array_values($matches);
        }

        if ($kind === 'mac_address') {
            $normTarget = strtolower(preg_replace('/[^0-9a-f]/i', '', $val) ?? '');
            if (strlen($normTarget) !== 12) {
                return [];
            }
            $colonMac = implode(':', str_split($normTarget, 2));
            $dashMac = implode('-', str_split($normTarget, 2));
            $stmt = $this->pdo->prepare("
                SELECT " . self::CI_SELECT_FIELDS . "
                FROM `configuration_items` ci
                " . self::CI_JOINS . "
                WHERE {$activeClause}
                  AND (LOWER(COALESCE(ci.`attributes`, '')) LIKE :m1 ESCAPE '!'
                       OR LOWER(COALESCE(ci.`attributes`, '')) LIKE :m2 ESCAPE '!'
                       OR LOWER(COALESCE(ci.`attributes`, '')) LIKE :m3 ESCAPE '!')
                LIMIT 25
            ");
            $stmt->execute([
                ':m1' => '%' . $colonMac . '%',
                ':m2' => '%' . $dashMac . '%',
                ':m3' => '%' . $normTarget . '%',
            ]);
            $matches = [];
            foreach ($this->hydrateCiRows($stmt->fetchAll(PDO::FETCH_ASSOC)) as $ci) {
                $attrs = $ci->attributes ?? [];
                $rawMac = (string) ($attrs['mac_address'] ?? $attrs['mac'] ?? '');
                $normMac = strtolower(preg_replace('/[^0-9a-f]/i', '', $rawMac) ?? '');
                if ($normMac === $normTarget) {
                    $matches[$ci->id] = $ci;
                }
            }
            return array_values($matches);
        }

        return [];
    }

    /**
     * Aktualisiert gezielt das JSON-Attributfeld eines CIs Multi-DBMS-portabel (ohne UTC_TIMESTAMP()).
     *
     * @param array<string, mixed> $attributes
     */
    public function updateAttributes(int $id, array $attributes, DateTimeImmutable $nowUtc): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `configuration_items`
            SET `attributes` = :attributes, `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':attributes' => json_encode($attributes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':updated_at' => $nowUtc->format('Y-m-d H:i:s'),
            ':id'         => $id,
        ]);
    }

    public function findByNameOrHost(string $host): ?ConfigurationItem
    {
        $stmt = $this->pdo->prepare("
            SELECT " . self::CI_SELECT_FIELDS . "
            FROM `configuration_items` ci
            " . self::CI_JOINS . "
            WHERE ci.name = :name
               OR ci.ci_number = :ci_number
               OR ci.asset_tag = :asset_tag
               OR ci.ip_address = :ip
            LIMIT 1
        ");
        $stmt->execute([
            ':name'      => $host,
            ':ci_number' => $host,
            ':asset_tag' => $host,
            ':ip'        => $host,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateCiRow($row) : null;
    }

    /**
     * @return list<ConfigurationItem>
     */
    public function findAll(CiType|CustomCiType|null $type = null, ?CiStatus $status = null, ?string $search = null): array
    {
        return $this->findPaged($type, $status, $search, 500, 0);
    }

    /**
     * Schlanke CI-Projektion ohne Owner-/Stellen-/Standort-Joins oder JSON-Attribut-Hydrierung
     * für Auswahl-Dropdowns (z. B. Beziehungs-Modal in der CMDB-Detailansicht).
     *
     * @return list<CiSelectionOptionDto>
     */
    public function findSelectionOptions(?int $excludeCiId = null, int $limit = 500): array
    {
        $safeLimit = max(1, min(1000, $limit));
        $where = '';
        $params = [];
        if ($excludeCiId !== null && $excludeCiId > 0) {
            $where = 'WHERE `id` <> :exclude_id';
            $params[':exclude_id'] = $excludeCiId;
        }

        $stmt = $this->pdo->prepare("
            SELECT `id`, `ci_number`, `name`, `type`
            FROM `configuration_items`
            {$where}
            ORDER BY `name` ASC, `id` ASC
            LIMIT {$safeLimit}
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return [];
        }

        $this->enrichCustomTypeMetadata($rows);

        $options = [];
        foreach ($rows as $row) {
            $rawType = strtolower(trim((string) ($row['type'] ?? '')));
            $builtIn = CiType::tryFrom($rawType);
            if ($builtIn !== null) {
                $typeLabel = $builtIn->label();
            } else {
                $customLabel = isset($row['_custom_type_label']) && is_string($row['_custom_type_label']) && trim($row['_custom_type_label']) !== ''
                    ? trim($row['_custom_type_label'])
                    : null;
                $typeLabel = $customLabel ?? CustomCiType::fromKey($rawType)->label();
            }

            $options[] = new CiSelectionOptionDto(
                id:        (int) $row['id'],
                ciNumber:  (string) ($row['ci_number'] ?? ''),
                name:      (string) ($row['name'] ?? ''),
                typeValue: $rawType,
                typeLabel: $typeLabel,
            );
        }

        return $options;
    }

    /**
     * @return list<ConfigurationItem>
     */
    public function findAllCis(CiType|CustomCiType|null $type = null, ?CiStatus $status = null, ?string $search = null): array
    {
        return $this->findAll($type, $status, $search);
    }

    /**
     * @param list<int>|null $locationIds
     * @return list<ConfigurationItem>
     */
    public function findPaged(
        CiType|CustomCiType|null $type = null,
        ?CiStatus $status = null,
        ?string $search = null,
        int $limit = 500,
        int $offset = 0,
        ?array $locationIds = null,
        ?int $assignedUserId = null,
        ?string $assignmentStatus = null,
    ): array {
        $sql = "
            SELECT " . self::CI_SELECT_FIELDS . "
            FROM `configuration_items` ci
            " . self::CI_JOINS . "
            WHERE 1=1
        ";
        $params = [];
        $this->appendCiListFilters($sql, $params, $type, $status, $search, $locationIds, $assignedUserId, $assignmentStatus);

        $safeLimit  = max(1, min(1000, $limit));
        $safeOffset = max(0, $offset);
        $sql .= " ORDER BY ci.name ASC, ci.id ASC LIMIT {$safeLimit} OFFSET {$safeOffset}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $rows[] = $row;
        }
        return $this->hydrateCiRows($rows);
    }

    /**
     * Zählt Configuration Items mit identischen Filterbedingungen für serverseitige Paginierung (F-101, F-126).
     *
     * @param list<int>|null $locationIds
     */
    public function countAll(
        CiType|CustomCiType|null $type = null,
        ?CiStatus $status = null,
        ?string $search = null,
        ?array $locationIds = null,
        ?int $assignedUserId = null,
        ?string $assignmentStatus = null,
    ): int {
        $sql = "SELECT COUNT(*) FROM `configuration_items` ci WHERE 1=1";
        $params = [];
        $this->appendCiListFilters($sql, $params, $type, $status, $search, $locationIds, $assignedUserId, $assignmentStatus);

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function countByTypeKey(string $typeKey): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `configuration_items` WHERE `type` = :type");
        $stmt->execute([':type' => strtolower(trim($typeKey))]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<string, int>
     */
    public function countAllGroupedByType(): array
    {
        try {
            $stmt = $this->pdo->query("SELECT `type`, COUNT(*) AS `cnt` FROM `configuration_items` GROUP BY `type`");
            if ($stmt === false) {
                return [];
            }
            $counts = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $key = strtolower(trim((string) ($row['type'] ?? '')));
                if ($key !== '') {
                    $counts[$key] = (int) ($row['cnt'] ?? 0);
                }
            }
            return $counts;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param array<string, mixed> $params
     * @param list<int>|null $locationIds
     */
    private function appendCiListFilters(
        string &$sql,
        array &$params,
        CiType|CustomCiType|null $type,
        ?CiStatus $status,
        ?string $search,
        ?array $locationIds = null,
        ?int $assignedUserId = null,
        ?string $assignmentStatus = null,
    ): void {
        if ($type !== null) {
            $sql .= " AND ci.type = :type";
            $params[':type'] = $type->value;
        }

        if ($status !== null) {
            $sql .= " AND ci.status = :status";
            $params[':status'] = $status->value;
        }

        if ($locationIds !== null) {
            if ($locationIds === []) {
                $sql .= " AND 1=0";
            } else {
                $locPlaceholders = [];
                foreach (array_values($locationIds) as $idx => $locId) {
                    $ph = ':ci_loc_f_' . $idx;
                    $locPlaceholders[] = $ph;
                    $params[$ph] = (int) $locId;
                }
                $sql .= " AND ci.location_id IN (" . implode(', ', $locPlaceholders) . ")";
            }
        }

        if ($assignedUserId !== null && $assignedUserId > 0) {
            $sql .= " AND ci.assigned_user_id = :ci_assigned_user_id";
            $params[':ci_assigned_user_id'] = $assignedUserId;
        } elseif ($assignmentStatus === 'assigned') {
            $sql .= " AND ci.assigned_user_id IS NOT NULL";
        } elseif ($assignmentStatus === 'unassigned') {
            $sql .= " AND ci.assigned_user_id IS NULL";
        }

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $searchTerm = '%' . $escaped . '%';
            $sql .= " AND (ci.name LIKE :search1 ESCAPE '!' OR ci.ci_number LIKE :search2 ESCAPE '!' OR ci.ip_address LIKE :search3 ESCAPE '!' OR ci.location LIKE :search4 ESCAPE '!' OR ci.asset_tag LIKE :search5 ESCAPE '!')";
            $params[':search1'] = $searchTerm;
            $params[':search2'] = $searchTerm;
            $params[':search3'] = $searchTerm;
            $params[':search4'] = $searchTerm;
            $params[':search5'] = $searchTerm;
        }
    }

    public function updateLocationLink(int $ciId, ?int $locationId, ?string $locationText, DateTimeImmutable $nowUtc): void
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `configuration_items`
                SET `location_id` = :location_id,
                    `location` = :location,
                    `updated_at` = :updated_at
                WHERE `id` = :id
            ");
            $stmt->execute([
                ':location_id' => $locationId !== null && $locationId > 0 ? $locationId : null,
                ':location'    => $locationText !== null && trim($locationText) !== '' ? mb_substr(trim($locationText), 0, 255, 'UTF-8') : null,
                ':updated_at'  => $nowUtc->format('Y-m-d H:i:s'),
                ':id'          => $ciId,
            ]);
        } catch (\PDOException $e) {
            $msg = strtolower($e->getMessage());
            if (!str_contains($msg, 'location_id') && !str_contains($msg, 'no such column') && !str_contains($msg, 'unknown column')) {
                throw $e;
            }
        }
    }

    public function updateAssignedUserId(int $ciId, ?int $assignedUserId, DateTimeImmutable $nowUtc): void
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `configuration_items`
                SET `assigned_user_id` = :assigned_user_id,
                    `updated_at` = :updated_at
                WHERE `id` = :id
            ");
            $stmt->execute([
                ':assigned_user_id' => $assignedUserId !== null && $assignedUserId > 0 ? $assignedUserId : null,
                ':updated_at'       => $nowUtc->format('Y-m-d H:i:s'),
                ':id'               => $ciId,
            ]);
        } catch (\PDOException $e) {
            $msg = strtolower($e->getMessage());
            if (!str_contains($msg, 'assigned_user_id') && !str_contains($msg, 'no such column') && !str_contains($msg, 'unknown column')) {
                throw $e;
            }
        }
    }

    /**
     * Liefert alle persönlich einem Benutzer zugewiesenen CIs (F-126).
     *
     * @return list<ConfigurationItem>
     */
    public function findAssignedToUser(int $userId, bool $excludeDecommissioned = true): array
    {
        if ($userId <= 0) {
            return [];
        }

        try {
            $sql = "
                SELECT " . self::CI_SELECT_FIELDS . "
                FROM `configuration_items` ci
                " . self::CI_JOINS . "
                WHERE ci.`assigned_user_id` = :user_id
            ";
            if ($excludeDecommissioned) {
                $sql .= " AND ci.`status` <> 'decommissioned'";
            }
            $sql .= " ORDER BY ci.`name` ASC, ci.`id` ASC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':user_id' => $userId]);
            return $this->hydrateCiRows($stmt->fetchAll(PDO::FETCH_ASSOC));
        } catch (\Throwable) {
            return [];
        }
    }

    public function clearAssignedUserForUser(int $userId, DateTimeImmutable $nowUtc): void
    {
        if ($userId <= 0) {
            return;
        }
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `configuration_items`
                SET `assigned_user_id` = NULL,
                    `updated_at` = :updated_at
                WHERE `assigned_user_id` = :user_id
            ");
            $stmt->execute([
                ':updated_at' => $nowUtc->format('Y-m-d H:i:s'),
                ':user_id'    => $userId,
            ]);
        } catch (\Throwable) {
            // Tolerieren falls Minimal-Testschema ohne assigned_user_id
        }
    }

    /**
     * Aktualisiert das CI-1st-/2nd-Level-Service-Center-Routing sowie die optionale
     * Melder-Auswählbarkeit (`incident_selectable`) fehlertolerant (F-127).
     */
    public function updateIncidentRoutingFields(
        int $ciId,
        ?int $firstLevelServiceCenterId,
        ?int $secondLevelServiceCenterId,
        ?bool $incidentSelectable,
        DateTimeImmutable $nowUtc,
    ): void {
        if ($ciId <= 0) {
            return;
        }
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `configuration_items`
                SET `first_level_service_center_id` = :first_sc_id,
                    `second_level_service_center_id` = :second_sc_id,
                    `incident_selectable` = :incident_selectable,
                    `updated_at` = :updated_at
                WHERE `id` = :id
            ");
            $stmt->execute([
                ':first_sc_id'         => $firstLevelServiceCenterId !== null && $firstLevelServiceCenterId > 0 ? $firstLevelServiceCenterId : null,
                ':second_sc_id'        => $secondLevelServiceCenterId !== null && $secondLevelServiceCenterId > 0 ? $secondLevelServiceCenterId : null,
                ':incident_selectable' => $incidentSelectable === null ? null : ($incidentSelectable ? 1 : 0),
                ':updated_at'          => $nowUtc->format('Y-m-d H:i:s'),
                ':id'                  => $ciId,
            ]);
        } catch (\Throwable) {
            // Tolerieren falls Minimal-Testschema ohne F-127-Routing-Spalten
        }
    }

    /**
     * Liefert alle nicht-ausgemusterten CIs für die Störungserfassung (F-127).
     *
     * @return list<ConfigurationItem>
     */
    public function findActiveForIncidentIntake(int $limit = 1000): array
    {
        $safeLimit = max(1, min(2000, $limit));
        try {
            $stmt = $this->pdo->query("
                SELECT " . self::CI_SELECT_FIELDS . "
                FROM `configuration_items` ci
                " . self::CI_JOINS . "
                WHERE ci.`status` <> 'decommissioned'
                ORDER BY ci.`name` ASC, ci.`id` ASC
                LIMIT {$safeLimit}
            ");
            if ($stmt === false) {
                return [];
            }
            return $this->hydrateCiRows($stmt->fetchAll(PDO::FETCH_ASSOC));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param array<string, mixed>|null $attributes
     */
    public function insertCi(
        string $ciNumber,
        string $name,
        CiType|CustomCiType $type,
        CiStatus $status,
        ?int $ownerId,
        ?string $location,
        ?string $ipAddress,
        ?array $attributes,
        ?string $assetTag = null,
        ?string $barcodeData = null,
        ?string $discoverySource = null,
        ?DateTimeImmutable $lastDiscoverySyncAt = null
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `configuration_items`
                (`ci_number`, `asset_tag`, `barcode_data`, `name`, `type`, `status`, `owner_id`, `location`, `ip_address`, `attributes`, `discovery_source`, `last_discovery_sync_at`, `created_at`, `updated_at`)
            VALUES
                (:ci_number, :asset_tag, :barcode_data, :name, :type, :status, :owner_id, :location, :ip_address, :attributes, :discovery_source, :last_discovery_sync_at, UTC_TIMESTAMP(), UTC_TIMESTAMP())
        ");

        $stmt->execute([
            ':ci_number'              => $ciNumber,
            ':asset_tag'              => $assetTag,
            ':barcode_data'           => $barcodeData,
            ':name'                   => $name,
            ':type'                   => $type->value,
            ':status'                 => $status->value,
            ':owner_id'               => $ownerId,
            ':location'               => $location,
            ':ip_address'             => $ipAddress,
            ':attributes'             => $attributes !== null ? json_encode($attributes, JSON_THROW_ON_ERROR) : null,
            ':discovery_source'       => $discoverySource,
            ':last_discovery_sync_at' => $lastDiscoverySyncAt?->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function insertCiWithPositions(
        CreateConfigurationItemDto $dto,
        ?int $resolvedOwnerId = null,
        ?int $resolvedBusinessOwnerId = null,
        ?int $resolvedAccessManagerId = null
    ): int {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO `configuration_items`
                    (`ci_number`, `asset_tag`, `barcode_data`, `name`, `type`, `status`, `owner_id`, `location`, `ip_address`, `attributes`, `discovery_source`, `last_discovery_sync_at`, `business_owner_position_id`, `technical_owner_position_id`, `access_manager_position_id`, `business_owner_id`, `access_manager_id`, `access_control_status`, `created_at`, `updated_at`)
                VALUES
                    (:ci_number, :asset_tag, :barcode_data, :name, :type, :status, :owner_id, :location, :ip_address, :attributes, NULL, NULL, :business_owner_position_id, :technical_owner_position_id, :access_manager_position_id, :business_owner_id, :access_manager_id, :access_control_status, UTC_TIMESTAMP(), UTC_TIMESTAMP())
            ");

            $stmt->execute([
                ':ci_number'                   => $dto->ciNumber,
                ':asset_tag'                   => $dto->assetTag !== null && trim($dto->assetTag) !== '' ? trim($dto->assetTag) : null,
                ':barcode_data'                => $dto->barcodeData !== null && trim($dto->barcodeData) !== '' ? trim($dto->barcodeData) : null,
                ':name'                        => $dto->name,
                ':type'                        => $dto->type->value,
                ':status'                      => $dto->status->value,
                ':owner_id'                    => $resolvedOwnerId ?? $dto->ownerId,
                ':location'                    => $dto->location,
                ':ip_address'                  => $dto->ipAddress,
                ':attributes'                  => $dto->attributes !== null ? json_encode($dto->attributes, JSON_THROW_ON_ERROR) : null,
                ':business_owner_position_id'  => $dto->businessOwnerPositionId,
                ':technical_owner_position_id' => $dto->technicalOwnerPositionId,
                ':access_manager_position_id'  => $dto->accessManagerPositionId,
                ':business_owner_id'           => $resolvedBusinessOwnerId,
                ':access_manager_id'           => $resolvedAccessManagerId,
                ':access_control_status'       => $dto->accessControlStatus->value,
            ]);

            return (int) $this->pdo->lastInsertId();
        } catch (\PDOException $e) {
            $msg = strtolower($e->getMessage());
            if (!str_contains($msg, 'access_control_status') && !str_contains($msg, 'no such column') && !str_contains($msg, 'unknown column')) {
                throw $e;
            }
            $stmt = $this->pdo->prepare("
                INSERT INTO `configuration_items`
                    (`ci_number`, `asset_tag`, `barcode_data`, `name`, `type`, `status`, `owner_id`, `location`, `ip_address`, `attributes`, `discovery_source`, `last_discovery_sync_at`, `business_owner_position_id`, `technical_owner_position_id`, `access_manager_position_id`, `business_owner_id`, `access_manager_id`, `created_at`, `updated_at`)
                VALUES
                    (:ci_number, :asset_tag, :barcode_data, :name, :type, :status, :owner_id, :location, :ip_address, :attributes, NULL, NULL, :business_owner_position_id, :technical_owner_position_id, :access_manager_position_id, :business_owner_id, :access_manager_id, UTC_TIMESTAMP(), UTC_TIMESTAMP())
            ");

            $stmt->execute([
                ':ci_number'                   => $dto->ciNumber,
                ':asset_tag'                   => $dto->assetTag !== null && trim($dto->assetTag) !== '' ? trim($dto->assetTag) : null,
                ':barcode_data'                => $dto->barcodeData !== null && trim($dto->barcodeData) !== '' ? trim($dto->barcodeData) : null,
                ':name'                        => $dto->name,
                ':type'                        => $dto->type->value,
                ':status'                      => $dto->status->value,
                ':owner_id'                    => $resolvedOwnerId ?? $dto->ownerId,
                ':location'                    => $dto->location,
                ':ip_address'                  => $dto->ipAddress,
                ':attributes'                  => $dto->attributes !== null ? json_encode($dto->attributes, JSON_THROW_ON_ERROR) : null,
                ':business_owner_position_id'  => $dto->businessOwnerPositionId,
                ':technical_owner_position_id' => $dto->technicalOwnerPositionId,
                ':access_manager_position_id'  => $dto->accessManagerPositionId,
                ':business_owner_id'           => $resolvedBusinessOwnerId,
                ':access_manager_id'           => $resolvedAccessManagerId,
            ]);

            return (int) $this->pdo->lastInsertId();
        }
    }

    public function updateAccessControlStatus(int $ciId, \App\Enums\CiAccessControlStatus $status): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `configuration_items`
            SET `access_control_status` = :status,
                `updated_at` = UTC_TIMESTAMP()
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'     => $ciId,
            ':status' => $status->value,
        ]);
    }

    public function updateCi(UpdateConfigurationItemDto $dto): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `configuration_items` SET
                `ci_number`                   = :ci_number,
                `name`                        = :name,
                `type`                        = :type,
                `status`                      = :status,
                `location`                    = :location,
                `ip_address`                  = :ip_address,
                `attributes`                  = :attributes,
                `asset_tag`                   = :asset_tag,
                `barcode_data`                = :barcode_data,
                `business_owner_position_id`  = :business_owner_position_id,
                `technical_owner_position_id` = :technical_owner_position_id,
                `access_manager_position_id`  = :access_manager_position_id,
                `owner_id`                    = :owner_id,
                `business_owner_id`           = :business_owner_id,
                `access_manager_id`           = :access_manager_id,
                `updated_at`                  = UTC_TIMESTAMP()
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'                          => $dto->id,
            ':ci_number'                   => $dto->ciNumber,
            ':name'                        => $dto->name,
            ':type'                        => $dto->type->value,
            ':status'                      => $dto->status->value,
            ':location'                    => $dto->location,
            ':ip_address'                  => $dto->ipAddress,
            ':attributes'                  => $dto->attributes !== null ? json_encode($dto->attributes, JSON_THROW_ON_ERROR) : null,
            ':asset_tag'                   => $dto->assetTag,
            ':barcode_data'                => $dto->barcodeData,
            ':business_owner_position_id'  => $dto->businessOwnerPositionId,
            ':technical_owner_position_id' => $dto->technicalOwnerPositionId,
            ':access_manager_position_id'  => $dto->accessManagerPositionId,
            ':owner_id'                    => $dto->ownerId,
            ':business_owner_id'           => $dto->businessOwnerId,
            ':access_manager_id'           => $dto->accessManagerId,
        ]);
    }

    /**
     * @return list<OrgPosition>
     */
    public function findAllPositions(): array
    {
        try {
            $stmt = $this->pdo->query("
                SELECT p.*,
                       sup.name AS supervisor_position_name
                FROM `org_positions` p
                LEFT JOIN `org_positions` sup ON p.supervisor_position_id = sup.id
                WHERE p.is_active = 1
                ORDER BY p.department ASC, p.name ASC
            ");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return array_map(static fn(array $r) => OrgPosition::fromDatabaseRow($r), $rows);
        } catch (\Throwable) {
            return [];
        }
    }

    public function findPrimaryUserIdForPosition(int $positionId): ?int
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT user_id 
                FROM `user_positions` 
                WHERE position_id = :pos_id 
                  AND (valid_until IS NULL OR valid_until >= CURRENT_DATE()) 
                ORDER BY is_primary DESC, id ASC 
                LIMIT 1
            ");
            $stmt->execute([':pos_id' => $positionId]);
            $val = $stmt->fetchColumn();

            return $val !== false ? (int) $val : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Ermittelt alle Configuration Items, für die der angegebene Benutzer
     * fachlich, technisch oder als Berechtigungsmanager zuständig ist
     * (entweder direkt als Benutzer oder über eine seiner aktuell aktiven Stellen).
     *
     * @param int $userId
     * @param list<int>|null $positionIds Optional bereits ermittelte aktive Stellen-IDs des Benutzers
     * @return array{
     *     business_owner: list<array{ci: ConfigurationItem, assignment: string, is_direct: bool, is_position: bool}>,
     *     technical_owner: list<array{ci: ConfigurationItem, assignment: string, is_direct: bool, is_position: bool}>,
     *     access_manager: list<array{ci: ConfigurationItem, assignment: string, is_direct: bool, is_position: bool}>,
     *     total_count: int,
     *     unique_ci_count: int
     * }
     */
    public function findResponsibleCisForUser(int $userId, ?array $positionIds = null): array
    {
        $intPositionIds = [];
        if ($positionIds !== null) {
            $intPositionIds = array_values(array_unique(array_map('intval', $positionIds)));
        } else {
            $today = date('Y-m-d');
            try {
                $posStmt = $this->pdo->prepare("
                    SELECT DISTINCT up.position_id 
                    FROM `user_positions` up
                    WHERE up.user_id = :user_id 
                      AND (up.valid_until IS NULL OR up.valid_until = '' OR up.valid_until >= :today_until)
                      AND (up.valid_from IS NULL OR up.valid_from = '' OR up.valid_from <= :today_from)
                ");
                $posStmt->execute([
                    ':user_id'     => $userId,
                    ':today_until' => $today,
                    ':today_from'  => $today,
                ]);
                $intPositionIds = array_values(array_unique(array_map('intval', $posStmt->fetchAll(PDO::FETCH_COLUMN))));
            } catch (\Throwable $e) {
                error_log('[CmdbRepository::findResponsibleCisForUser] Error fetching user positions: ' . $e->getMessage());
                $intPositionIds = [];
            }
        }

        $where = [
            '(ci.business_owner_id = :uid_bo OR ci.owner_id = :uid_to OR ci.access_manager_id = :uid_am)'
        ];
        $params = [
            ':uid_bo' => $userId,
            ':uid_to' => $userId,
            ':uid_am' => $userId,
        ];

        if (!empty($intPositionIds)) {
            $boPlaceholders = [];
            $toPlaceholders = [];
            $amPlaceholders = [];
            foreach ($intPositionIds as $idx => $posId) {
                $boKey = ":bo_pos_{$idx}";
                $toKey = ":to_pos_{$idx}";
                $amKey = ":am_pos_{$idx}";
                $boPlaceholders[] = $boKey;
                $toPlaceholders[] = $toKey;
                $amPlaceholders[] = $amKey;
                $params[$boKey] = (int) $posId;
                $params[$toKey] = (int) $posId;
                $params[$amKey] = (int) $posId;
            }
            $where[] = 'ci.business_owner_position_id IN (' . implode(', ', $boPlaceholders) . ')';
            $where[] = 'ci.technical_owner_position_id IN (' . implode(', ', $toPlaceholders) . ')';
            $where[] = 'ci.access_manager_position_id IN (' . implode(', ', $amPlaceholders) . ')';
        }

        $sql = "
            SELECT " . self::CI_SELECT_FIELDS . "
            FROM `configuration_items` ci
            " . self::CI_JOINS . "
            WHERE (" . implode(' OR ', $where) . ")
            ORDER BY ci.name ASC
        ";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('[CmdbRepository::findResponsibleCisForUser] Query failed: ' . $e->getMessage() . ' | SQL: ' . $sql);
            return [
                'business_owner'  => [],
                'technical_owner' => [],
                'access_manager'  => [],
                'total_count'     => 0,
                'unique_ci_count' => 0,
            ];
        }

        $businessOwnerList = [];
        $technicalOwnerList = [];
        $accessManagerList = [];
        $uniqueCiIds = [];

        foreach ($this->hydrateCiRows($rows) as $ci) {

            $isBoDirect = ($ci->businessOwnerId !== null && (int) $ci->businessOwnerId === (int) $userId);
            $isBoPos = ($ci->businessOwnerPositionId !== null && in_array((int) $ci->businessOwnerPositionId, $intPositionIds, true));
            if ($isBoDirect || $isBoPos) {
                $posLabel = $ci->businessOwnerPositionName ?? ('Stelle #' . $ci->businessOwnerPositionId);
                if (!empty($ci->businessOwnerPositionCode)) {
                    $posLabel .= " ({$ci->businessOwnerPositionCode})";
                }
                $assignment = ($isBoDirect && $isBoPos)
                    ? 'Direkt & über Stelle: ' . $posLabel
                    : ($isBoDirect ? 'Direkt zugewiesen' : 'Über Stelle: ' . $posLabel);
                $businessOwnerList[] = [
                    'ci'          => $ci,
                    'assignment'  => $assignment,
                    'is_direct'   => $isBoDirect,
                    'is_position' => $isBoPos,
                ];
                $uniqueCiIds[$ci->id] = true;
            }

            $isToDirect = ($ci->ownerId !== null && (int) $ci->ownerId === (int) $userId);
            $isToPos = ($ci->technicalOwnerPositionId !== null && in_array((int) $ci->technicalOwnerPositionId, $intPositionIds, true));
            if ($isToDirect || $isToPos) {
                $posLabel = $ci->technicalOwnerPositionName ?? ('Stelle #' . $ci->technicalOwnerPositionId);
                if (!empty($ci->technicalOwnerPositionCode)) {
                    $posLabel .= " ({$ci->technicalOwnerPositionCode})";
                }
                $assignment = ($isToDirect && $isToPos)
                    ? 'Direkt & über Stelle: ' . $posLabel
                    : ($isToDirect ? 'Direkt zugewiesen' : 'Über Stelle: ' . $posLabel);
                $technicalOwnerList[] = [
                    'ci'          => $ci,
                    'assignment'  => $assignment,
                    'is_direct'   => $isToDirect,
                    'is_position' => $isToPos,
                ];
                $uniqueCiIds[$ci->id] = true;
            }

            $isAmDirect = ($ci->accessManagerId !== null && (int) $ci->accessManagerId === (int) $userId);
            $isAmPos = ($ci->accessManagerPositionId !== null && in_array((int) $ci->accessManagerPositionId, $intPositionIds, true));
            if ($isAmDirect || $isAmPos) {
                $posLabel = $ci->accessManagerPositionName ?? ('Stelle #' . $ci->accessManagerPositionId);
                if (!empty($ci->accessManagerPositionCode)) {
                    $posLabel .= " ({$ci->accessManagerPositionCode})";
                }
                $assignment = ($isAmDirect && $isAmPos)
                    ? 'Direkt & über Stelle: ' . $posLabel
                    : ($isAmDirect ? 'Direkt zugewiesen' : 'Über Stelle: ' . $posLabel);
                $accessManagerList[] = [
                    'ci'          => $ci,
                    'assignment'  => $assignment,
                    'is_direct'   => $isAmDirect,
                    'is_position' => $isAmPos,
                ];
                $uniqueCiIds[$ci->id] = true;
            }
        }

        return [
            'business_owner'  => $businessOwnerList,
            'technical_owner' => $technicalOwnerList,
            'access_manager'  => $accessManagerList,
            'total_count'     => count($businessOwnerList) + count($technicalOwnerList) + count($accessManagerList),
            'unique_ci_count' => count($uniqueCiIds),
        ];
    }

    /**
     * Aktualisiert CI-Felder aus Discovery-Ingest (IP, Attribute, Location, Sync-Zeitstempel).
     * @param array<string, mixed> $data
     */
    public function updateCiDiscovery(int $id, array $data): void
    {
        $fields = [];
        $params = [':id' => $id];

        if (array_key_exists('name', $data) && $data['name'] !== null) {
            $fields[] = "`name` = :name";
            $params[':name'] = (string) $data['name'];
        }
        if (array_key_exists('type', $data) && ($data['type'] instanceof CiType || $data['type'] instanceof CustomCiType)) {
            $fields[] = "`type` = :type";
            $params[':type'] = $data['type']->value;
        }
        if (array_key_exists('location', $data)) {
            $fields[] = "`location` = :location";
            $params[':location'] = $data['location'];
        }
        if (array_key_exists('ip_address', $data)) {
            $fields[] = "`ip_address` = :ip_address";
            $params[':ip_address'] = $data['ip_address'];
        }
        if (array_key_exists('attributes', $data)) {
            $fields[] = "`attributes` = :attributes";
            $params[':attributes'] = is_array($data['attributes']) ? json_encode($data['attributes'], JSON_THROW_ON_ERROR) : $data['attributes'];
        }
        if (array_key_exists('asset_tag', $data) && $data['asset_tag'] !== null) {
            $fields[] = "`asset_tag` = :asset_tag";
            $params[':asset_tag'] = $data['asset_tag'];
        }
        if (array_key_exists('owner_id', $data) && $data['owner_id'] !== null) {
            $fields[] = "`owner_id` = :owner_id";
            $params[':owner_id'] = (int) $data['owner_id'];
        }
        if (array_key_exists('discovery_source', $data)) {
            $fields[] = "`discovery_source` = :discovery_source";
            $params[':discovery_source'] = (string) $data['discovery_source'];
        }
        if (array_key_exists('last_discovery_sync_at', $data)) {
            $fields[] = "`last_discovery_sync_at` = :last_discovery_sync_at";
            $val = $data['last_discovery_sync_at'];
            $params[':last_discovery_sync_at'] = $val instanceof DateTimeImmutable ? $val->format('Y-m-d H:i:s') : (string) $val;
        }

        $fields[] = "`updated_at` = UTC_TIMESTAMP()";

        $sql = "UPDATE `configuration_items` SET " . implode(', ', $fields) . " WHERE `id` = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<array<string, mixed>>
     */
    public function findRecentTicketsForCi(
        int $ciId,
        int $limit = 5,
        int $offset = 0,
        ?array $allowedServiceCenterIds = null,
        ?int $onlyRequesterId = null,
        ?int $viewerUserId = null,
    ): array {
        $safeLimit  = max(1, $limit);
        $safeOffset = max(0, $offset);
        $where = ['tal.ci_id = :ci_id'];
        $params = [':ci_id' => $ciId];

        if ($onlyRequesterId !== null) {
            $where[] = 't.requester_id = :only_req_id';
            $params[':only_req_id'] = $onlyRequesterId;
        } elseif ($allowedServiceCenterIds !== null) {
            $scClauses = ['t.service_center_id IS NULL'];
            if ($allowedServiceCenterIds !== []) {
                $placeholders = [];
                foreach (array_values($allowedServiceCenterIds) as $idx => $scId) {
                    $key = ':ci_t_sc_' . $idx;
                    $placeholders[] = $key;
                    $params[$key] = (int) $scId;
                }
                $scClauses[] = 't.service_center_id IN (' . implode(', ', $placeholders) . ')';
            }
            if ($viewerUserId !== null && $viewerUserId > 0) {
                $scClauses[] = 't.requester_id = :viewer_req_id';
                $params[':viewer_req_id'] = $viewerUserId;
            }
            $where[] = '(' . implode(' OR ', $scClauses) . ')';
        }

        $whereSql = implode(' AND ', $where);
        $stmt = $this->pdo->prepare("
            SELECT t.id, t.ticket_number, t.title, t.type, t.status, t.priority, t.created_at, tal.impact_type
            FROM `ticket_asset_links` tal
            INNER JOIN `tickets` t ON tal.ticket_id = t.id
            WHERE {$whereSql}
            ORDER BY t.created_at DESC
            OFFSET {$safeOffset} ROWS FETCH NEXT {$safeLimit} ROWS ONLY
        ");
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Zählt sichtbare verknüpfte Tickets eines CIs mit identischer Mandanten-/Vertraulichkeits-Logik (F-126).
     *
     * @param list<int>|null $allowedServiceCenterIds
     */
    public function countRecentTicketsForCi(
        int $ciId,
        ?array $allowedServiceCenterIds = null,
        ?int $onlyRequesterId = null,
        ?int $viewerUserId = null,
    ): int {
        $where = ['tal.ci_id = :ci_id'];
        $params = [':ci_id' => $ciId];

        if ($onlyRequesterId !== null) {
            $where[] = 't.requester_id = :only_req_id';
            $params[':only_req_id'] = $onlyRequesterId;
        } elseif ($allowedServiceCenterIds !== null) {
            $scClauses = ['t.service_center_id IS NULL'];
            if ($allowedServiceCenterIds !== []) {
                $placeholders = [];
                foreach (array_values($allowedServiceCenterIds) as $idx => $scId) {
                    $key = ':ci_tc_sc_' . $idx;
                    $placeholders[] = $key;
                    $params[$key] = (int) $scId;
                }
                $scClauses[] = 't.service_center_id IN (' . implode(', ', $placeholders) . ')';
            }
            if ($viewerUserId !== null && $viewerUserId > 0) {
                $scClauses[] = 't.requester_id = :viewer_req_id';
                $params[':viewer_req_id'] = $viewerUserId;
            }
            $where[] = '(' . implode(' OR ', $scClauses) . ')';
        }

        $whereSql = implode(' AND ', $where);
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `ticket_asset_links` tal
            INNER JOIN `tickets` t ON tal.ticket_id = t.id
            WHERE {$whereSql}
        ");
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function updateStatus(int $ciId, CiStatus $status): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `configuration_items`
            SET `status` = :status, `updated_at` = UTC_TIMESTAMP()
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':status' => $status->value,
            ':id'     => $ciId,
        ]);
    }

    // =========================================================================
    // 2. CI Beziehungen (Topology / Dependencies)
    // =========================================================================

    public function insertRelationship(int $parentCiId, int $childCiId, CiRelationType $relationType): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ci_relationships`
                (`parent_ci_id`, `child_ci_id`, `relation_type`, `created_at`)
            VALUES
                (:parent_id, :child_id, :relation_type, UTC_TIMESTAMP())
        ");
        $stmt->execute([
            ':parent_id'     => $parentCiId,
            ':child_id'      => $childCiId,
            ':relation_type' => $relationType->value,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<CiRelationship>
     */
    public function findRelationshipsForCi(int $ciId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT r.*,
                   p.ci_number as parent_ci_number, p.name as parent_ci_name,
                   c.ci_number as child_ci_number, c.name as child_ci_name
            FROM `ci_relationships` r
            INNER JOIN `configuration_items` p ON r.parent_ci_id = p.id
            INNER JOIN `configuration_items` c ON r.child_ci_id = c.id
            WHERE r.parent_ci_id = :parent_ci_id OR r.child_ci_id = :child_ci_id
            ORDER BY r.created_at ASC
        ");
        $stmt->execute([
            ':parent_ci_id' => $ciId,
            ':child_ci_id'  => $ciId,
        ]);

        $relationships = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $relationships[] = CiRelationship::fromDatabaseRow($row);
        }

        return $relationships;
    }

    // =========================================================================
    // 3. Ticket Asset Links
    // =========================================================================

    public function linkTicketToAsset(int $ticketId, int $ciId, string $impactType = 'affected'): int
    {
        $nowStr = (new DateTimeImmutable('now', $this->utc ?? new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $checkStmt = $this->pdo->prepare("
            SELECT `id` FROM `ticket_asset_links`
            WHERE `ticket_id` = :ticket_id AND `ci_id` = :ci_id
        ");
        $checkStmt->execute([
            ':ticket_id' => $ticketId,
            ':ci_id'     => $ciId,
        ]);
        $existingId = $checkStmt->fetchColumn();

        if ($existingId !== false) {
            $updStmt = $this->pdo->prepare("
                UPDATE `ticket_asset_links`
                SET `impact_type` = :impact_type
                WHERE `id` = :id
            ");
            $updStmt->execute([
                ':impact_type' => $impactType,
                ':id'          => (int) $existingId,
            ]);
            return (int) $existingId;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_asset_links`
                (`ticket_id`, `ci_id`, `impact_type`, `created_at`)
            VALUES
                (:ticket_id, :ci_id, :impact_type, :created_at)
        ");
        $stmt->execute([
            ':ticket_id'   => $ticketId,
            ':ci_id'       => $ciId,
            ':impact_type' => $impactType,
            ':created_at'  => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function unlinkTicketAsset(int $ticketId, int $ciId): void
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM `ticket_asset_links`
            WHERE `ticket_id` = :ticket_id AND `ci_id` = :ci_id
        ");
        $stmt->execute([
            ':ticket_id' => $ticketId,
            ':ci_id'     => $ciId,
        ]);
    }

    /**
     * @return list<TicketAssetLink>
     */
    public function findAssetsByTicketId(int $ticketId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT tal.*, ci.ci_number, ci.name, ci.type, ci.status
            FROM `ticket_asset_links` tal
            INNER JOIN `configuration_items` ci ON tal.ci_id = ci.id
            WHERE tal.ticket_id = :ticket_id
            ORDER BY ci.name ASC
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $links = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $links[] = TicketAssetLink::fromDatabaseRow($row);
        }

        return $links;
    }

    // =========================================================================
    // 4. Ticket Approvals
    // =========================================================================

    public function insertApproval(
        int $ticketId,
        int $stepNumber,
        ?int $approverId,
        string $roleSlug,
        ApprovalStatus $status = ApprovalStatus::PENDING,
        string $approverSource = 'role',
        ?int $deputyUserId = null,
        ?int $positionId = null,
        ?int $customGroupId = null,
        ?string $ldapGroupName = null,
    ): int {
        return $this->insertApprovalInternal(
            ticketId:                 $ticketId,
            stepNumber:               $stepNumber,
            approverId:               $approverId,
            roleSlug:                 $roleSlug,
            status:                   $status,
            approverSource:           $approverSource,
            deputyUserId:             $deputyUserId,
            positionId:               $positionId,
            customGroupId:            $customGroupId,
            ldapGroupName:            $ldapGroupName,
        );
    }

    /**
     * Legt eine Ad-hoc-Genehmigung inkl. Titel, Begründung, Quorum und Vertraulichkeits-Bestätigung an (F-077).
     */
    public function insertAdhocApproval(
        int $ticketId,
        int $stepNumber,
        ?int $approverId,
        string $roleSlug,
        ApprovalStatus $status,
        string $approverSource,
        ?int $deputyUserId,
        ?int $positionId,
        ?int $customGroupId,
        ?string $ldapGroupName,
        string $title,
        string $requestReason,
        int $requestedByUserId,
        int $requiredApprovalsCount = 1,
        bool $confidentialAcknowledged = false,
        ?DateTimeImmutable $createdAtUtc = null,
    ): int {
        return $this->insertApprovalInternal(
            ticketId:                 $ticketId,
            stepNumber:               $stepNumber,
            approverId:               $approverId,
            roleSlug:                 $roleSlug,
            status:                   $status,
            approverSource:           $approverSource,
            deputyUserId:             $deputyUserId,
            positionId:               $positionId,
            customGroupId:            $customGroupId,
            ldapGroupName:            $ldapGroupName,
            isAdhoc:                  true,
            title:                    $title,
            requestReason:            $requestReason,
            requestedByUserId:        $requestedByUserId,
            requiredApprovalsCount:   $requiredApprovalsCount,
            confidentialAcknowledged: $confidentialAcknowledged,
            createdAtUtc:             $createdAtUtc,
        );
    }

    private function insertApprovalInternal(
        int $ticketId,
        int $stepNumber,
        ?int $approverId,
        string $roleSlug,
        ApprovalStatus $status = ApprovalStatus::PENDING,
        string $approverSource = 'role',
        ?int $deputyUserId = null,
        ?int $positionId = null,
        ?int $customGroupId = null,
        ?string $ldapGroupName = null,
        bool $isAdhoc = false,
        ?string $title = null,
        ?string $requestReason = null,
        ?int $requestedByUserId = null,
        int $requiredApprovalsCount = 1,
        bool $confidentialAcknowledged = false,
        ?DateTimeImmutable $createdAtUtc = null,
    ): int {
        $createdAt = ($createdAtUtc ?? new DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO `ticket_approvals`
                    (`ticket_id`, `step_number`, `is_adhoc`, `title`, `request_reason`, `requested_by_user_id`, `approver_id`, `role_slug`, `status`, `approver_source`, `deputy_user_id`, `position_id`, `custom_group_id`, `ldap_group_name`, `required_approvals_count`, `confidential_acknowledged`, `created_at`)
                VALUES
                    (:ticket_id, :step_number, :is_adhoc, :title, :request_reason, :requested_by_user_id, :approver_id, :role_slug, :status, :approver_source, :deputy_user_id, :position_id, :custom_group_id, :ldap_group_name, :required_approvals_count, :confidential_acknowledged, :created_at)
            ");
            $stmt->execute([
                ':ticket_id'                 => $ticketId,
                ':step_number'               => $stepNumber,
                ':is_adhoc'                  => $isAdhoc ? 1 : 0,
                ':title'                     => $title,
                ':request_reason'            => $requestReason,
                ':requested_by_user_id'      => $requestedByUserId,
                ':approver_id'               => $approverId,
                ':role_slug'                 => $roleSlug,
                ':status'                    => $status->value,
                ':approver_source'           => $approverSource,
                ':deputy_user_id'            => $deputyUserId,
                ':position_id'               => $positionId,
                ':custom_group_id'           => $customGroupId,
                ':ldap_group_name'           => $ldapGroupName,
                ':required_approvals_count'  => max(1, $requiredApprovalsCount),
                ':confidential_acknowledged' => $confidentialAcknowledged ? 1 : 0,
                ':created_at'                => $createdAt,
            ]);

            return (int) $this->pdo->lastInsertId();
        } catch (\Throwable) {
            try {
                $stmt = $this->pdo->prepare("
                    INSERT INTO `ticket_approvals`
                        (`ticket_id`, `step_number`, `approver_id`, `role_slug`, `status`, `approver_source`, `deputy_user_id`, `position_id`, `custom_group_id`, `ldap_group_name`, `created_at`)
                    VALUES
                        (:ticket_id, :step_number, :approver_id, :role_slug, :status, :approver_source, :deputy_user_id, :position_id, :custom_group_id, :ldap_group_name, :created_at)
                ");
                $stmt->execute([
                    ':ticket_id'       => $ticketId,
                    ':step_number'     => $stepNumber,
                    ':approver_id'     => $approverId,
                    ':role_slug'       => $roleSlug,
                    ':status'          => $status->value,
                    ':approver_source' => $approverSource,
                    ':deputy_user_id'  => $deputyUserId,
                    ':position_id'     => $positionId,
                    ':custom_group_id' => $customGroupId,
                    ':ldap_group_name' => $ldapGroupName,
                    ':created_at'      => $createdAt,
                ]);

                return (int) $this->pdo->lastInsertId();
            } catch (\Throwable) {
                $stmt = $this->pdo->prepare("
                    INSERT INTO `ticket_approvals`
                        (`ticket_id`, `step_number`, `approver_id`, `role_slug`, `status`, `created_at`)
                    VALUES
                        (:ticket_id, :step_number, :approver_id, :role_slug, :status, :created_at)
                ");
                $stmt->execute([
                    ':ticket_id'   => $ticketId,
                    ':step_number' => $stepNumber,
                    ':approver_id' => $approverId,
                    ':role_slug'   => $roleSlug,
                    ':status'      => $status->value,
                    ':created_at'  => $createdAt,
                ]);

                return (int) $this->pdo->lastInsertId();
            }
        }
    }

    public function nextApprovalStepNumber(int $ticketId): int
    {
        $stmt = $this->pdo->prepare("SELECT MAX(`step_number`) FROM `ticket_approvals` WHERE `ticket_id` = :ticket_id");
        $stmt->execute([':ticket_id' => $ticketId]);
        $max = (int) $stmt->fetchColumn();

        return $max + 1;
    }

    public function findApprovalById(int $id): ?TicketApproval
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT ta.*,
                       u.first_name, u.last_name,
                       dep.first_name AS deputy_first_name, dep.last_name AS deputy_last_name,
                       decider.first_name AS decider_first_name, decider.last_name AS decider_last_name,
                       req.first_name AS requester_first_name, req.last_name AS requester_last_name,
                       canc.first_name AS canceller_first_name, canc.last_name AS canceller_last_name,
                       pos.name AS position_name,
                       cg.name AS custom_group_name
                FROM `ticket_approvals` ta
                LEFT JOIN `users` u ON ta.approver_id = u.id
                LEFT JOIN `users` dep ON ta.deputy_user_id = dep.id
                LEFT JOIN `users` decider ON ta.decided_by_user_id = decider.id
                LEFT JOIN `users` req ON ta.requested_by_user_id = req.id
                LEFT JOIN `users` canc ON ta.cancelled_by_user_id = canc.id
                LEFT JOIN `org_positions` pos ON ta.position_id = pos.id
                LEFT JOIN `custom_groups` cg ON ta.custom_group_id = cg.id
                WHERE ta.id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                return null;
            }

            $approval = TicketApproval::fromDatabaseRow($row);
            $votesByAppr = $this->findVotesByApprovalIds([$approval->id]);
            return $approval->withVotes($votesByAppr[$approval->id] ?? []);
        } catch (\Throwable) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT ta.*,
                           u.first_name, u.last_name,
                           dep.first_name AS deputy_first_name, dep.last_name AS deputy_last_name,
                           decider.first_name AS decider_first_name, decider.last_name AS decider_last_name,
                           pos.name AS position_name,
                           cg.name AS custom_group_name
                    FROM `ticket_approvals` ta
                    LEFT JOIN `users` u ON ta.approver_id = u.id
                    LEFT JOIN `users` dep ON ta.deputy_user_id = dep.id
                    LEFT JOIN `users` decider ON ta.decided_by_user_id = decider.id
                    LEFT JOIN `org_positions` pos ON ta.position_id = pos.id
                    LEFT JOIN `custom_groups` cg ON ta.custom_group_id = cg.id
                    WHERE ta.id = :id
                    LIMIT 1
                ");
                $stmt->execute([':id' => $id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                return $row ? TicketApproval::fromDatabaseRow($row) : null;
            } catch (\Throwable) {
                $stmt = $this->pdo->prepare("
                    SELECT ta.*, u.first_name, u.last_name
                    FROM `ticket_approvals` ta
                    LEFT JOIN `users` u ON ta.approver_id = u.id
                    WHERE ta.id = :id
                    LIMIT 1
                ");
                $stmt->execute([':id' => $id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                return $row ? TicketApproval::fromDatabaseRow($row) : null;
            }
        }
    }

    /**
     * @return list<TicketApproval>
     */
    public function findApprovalsByTicketId(int $ticketId): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT ta.*,
                       u.first_name, u.last_name,
                       dep.first_name AS deputy_first_name, dep.last_name AS deputy_last_name,
                       decider.first_name AS decider_first_name, decider.last_name AS decider_last_name,
                       req.first_name AS requester_first_name, req.last_name AS requester_last_name,
                       canc.first_name AS canceller_first_name, canc.last_name AS canceller_last_name,
                       pos.name AS position_name,
                       cg.name AS custom_group_name
                FROM `ticket_approvals` ta
                LEFT JOIN `users` u ON ta.approver_id = u.id
                LEFT JOIN `users` dep ON ta.deputy_user_id = dep.id
                LEFT JOIN `users` decider ON ta.decided_by_user_id = decider.id
                LEFT JOIN `users` req ON ta.requested_by_user_id = req.id
                LEFT JOIN `users` canc ON ta.cancelled_by_user_id = canc.id
                LEFT JOIN `org_positions` pos ON ta.position_id = pos.id
                LEFT JOIN `custom_groups` cg ON ta.custom_group_id = cg.id
                WHERE ta.ticket_id = :ticket_id
                ORDER BY ta.step_number ASC, ta.id ASC
            ");
            $stmt->execute([':ticket_id' => $ticketId]);

            $approvals = [];
            $approvalIds = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $appr = TicketApproval::fromDatabaseRow($row);
                $approvals[] = $appr;
                $approvalIds[] = $appr->id;
            }

            if ($approvalIds !== []) {
                $votesByAppr = $this->findVotesByApprovalIds($approvalIds);
                $approvals = array_map(
                    static fn(TicketApproval $a): TicketApproval => $a->withVotes($votesByAppr[$a->id] ?? []),
                    $approvals
                );
            }

            return $approvals;
        } catch (\Throwable) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT ta.*,
                           u.first_name, u.last_name,
                           dep.first_name AS deputy_first_name, dep.last_name AS deputy_last_name,
                           decider.first_name AS decider_first_name, decider.last_name AS decider_last_name,
                           pos.name AS position_name,
                           cg.name AS custom_group_name
                    FROM `ticket_approvals` ta
                    LEFT JOIN `users` u ON ta.approver_id = u.id
                    LEFT JOIN `users` dep ON ta.deputy_user_id = dep.id
                    LEFT JOIN `users` decider ON ta.decided_by_user_id = decider.id
                    LEFT JOIN `org_positions` pos ON ta.position_id = pos.id
                    LEFT JOIN `custom_groups` cg ON ta.custom_group_id = cg.id
                    WHERE ta.ticket_id = :ticket_id
                    ORDER BY ta.step_number ASC, ta.id ASC
                ");
                $stmt->execute([':ticket_id' => $ticketId]);

                $approvals = [];
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $approvals[] = TicketApproval::fromDatabaseRow($row);
                }

                return $approvals;
            } catch (\Throwable) {
                $stmt = $this->pdo->prepare("
                    SELECT ta.*, u.first_name, u.last_name
                    FROM `ticket_approvals` ta
                    LEFT JOIN `users` u ON ta.approver_id = u.id
                    WHERE ta.ticket_id = :ticket_id
                    ORDER BY ta.step_number ASC, ta.id ASC
                ");
                $stmt->execute([':ticket_id' => $ticketId]);

                $approvals = [];
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $approvals[] = TicketApproval::fromDatabaseRow($row);
                }

                return $approvals;
            }
        }
    }

    /**
     * Liefert alle offenen (pending) Genehmigungen zu nicht geschlossenen Tickets
     * inkl. bereits abgegebener Einzelstimmen (für Schnellfilter & Dashboard-Kachel, F-077).
     *
     * @return list<TicketApproval>
     */
    public function findAllPendingApprovals(): array
    {
        try {
            $stmt = $this->pdo->query("
                SELECT ta.*,
                       u.first_name, u.last_name,
                       dep.first_name AS deputy_first_name, dep.last_name AS deputy_last_name,
                       decider.first_name AS decider_first_name, decider.last_name AS decider_last_name,
                       req.first_name AS requester_first_name, req.last_name AS requester_last_name,
                       canc.first_name AS canceller_first_name, canc.last_name AS canceller_last_name,
                       pos.name AS position_name,
                       cg.name AS custom_group_name
                FROM `ticket_approvals` ta
                INNER JOIN `tickets` t ON t.id = ta.ticket_id AND t.status NOT IN ('closed')
                LEFT JOIN `users` u ON ta.approver_id = u.id
                LEFT JOIN `users` dep ON ta.deputy_user_id = dep.id
                LEFT JOIN `users` decider ON ta.decided_by_user_id = decider.id
                LEFT JOIN `users` req ON ta.requested_by_user_id = req.id
                LEFT JOIN `users` canc ON ta.cancelled_by_user_id = canc.id
                LEFT JOIN `org_positions` pos ON ta.position_id = pos.id
                LEFT JOIN `custom_groups` cg ON ta.custom_group_id = cg.id
                WHERE ta.status = 'pending'
                ORDER BY ta.created_at DESC, ta.id DESC
            ");
            if ($stmt === false) {
                return [];
            }

            $approvals = [];
            $approvalIds = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $appr = TicketApproval::fromDatabaseRow($row);
                $approvals[] = $appr;
                $approvalIds[] = $appr->id;
            }

            if ($approvalIds !== []) {
                $votesByAppr = $this->findVotesByApprovalIds($approvalIds);
                $approvals = array_map(
                    static fn(TicketApproval $a): TicketApproval => $a->withVotes($votesByAppr[$a->id] ?? []),
                    $approvals
                );
            }

            return $approvals;
        } catch (\Throwable) {
            return [];
        }
    }

    public function hasPendingApprovalsForTicket(int $ticketId): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM `ticket_approvals`
                WHERE `ticket_id` = :ticket_id
                  AND `status` = :status
            ");
            $stmt->execute([
                ':ticket_id' => $ticketId,
                ':status'    => ApprovalStatus::PENDING->value,
            ]);

            return (int) $stmt->fetchColumn() > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    public function cancelApproval(
        int $approvalId,
        int $cancelledByUserId,
        string $reason,
        DateTimeImmutable $cancelledAtUtc,
    ): void {
        $ts = $cancelledAtUtc->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_approvals`
            SET `status` = :status,
                `cancelled_by_user_id` = :cancelled_by_user_id,
                `cancellation_reason` = :cancellation_reason,
                `cancelled_at` = :cancelled_at
            WHERE `id` = :id
              AND `status` = :expected_status
        ");
        $stmt->execute([
            ':status'               => ApprovalStatus::CANCELLED->value,
            ':cancelled_by_user_id' => $cancelledByUserId,
            ':cancellation_reason'  => $reason,
            ':cancelled_at'         => $ts,
            ':id'                   => $approvalId,
            ':expected_status'      => ApprovalStatus::PENDING->value,
        ]);
        if ($stmt->rowCount() === 0) {
            throw new ConflictException('Die Genehmigungsanfrage wurde bereits entschieden oder zurückgezogen.');
        }
    }

    public function insertApprovalVote(
        int $approvalId,
        int $voterUserId,
        ApprovalStatus $decision,
        ?string $comment,
        bool $isDeputyDecision,
        ?string $deputyType,
        DateTimeImmutable $decidedAtUtc,
        bool $isOverride = false,
    ): int {
        $ts = $decidedAtUtc->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO `ticket_approval_votes`
                    (`approval_id`, `voter_user_id`, `decision`, `comment`, `is_deputy_decision`, `deputy_type`, `is_override`, `decided_at`)
                VALUES
                    (:approval_id, :voter_user_id, :decision, :comment, :is_deputy_decision, :deputy_type, :is_override, :decided_at)
            ");
            $stmt->execute([
                ':approval_id'        => $approvalId,
                ':voter_user_id'      => $voterUserId,
                ':decision'           => $decision->value,
                ':comment'            => $comment,
                ':is_deputy_decision' => $isDeputyDecision ? 1 : 0,
                ':deputy_type'        => $deputyType,
                ':is_override'        => $isOverride ? 1 : 0,
                ':decided_at'         => $ts,
            ]);
        } catch (\Throwable) {
            $stmt = $this->pdo->prepare("
                INSERT INTO `ticket_approval_votes`
                    (`approval_id`, `voter_user_id`, `decision`, `comment`, `is_deputy_decision`, `deputy_type`, `decided_at`)
                VALUES
                    (:approval_id, :voter_user_id, :decision, :comment, :is_deputy_decision, :deputy_type, :decided_at)
            ");
            $stmt->execute([
                ':approval_id'        => $approvalId,
                ':voter_user_id'      => $voterUserId,
                ':decision'           => $decision->value,
                ':comment'            => $comment,
                ':is_deputy_decision' => $isDeputyDecision ? 1 : 0,
                ':deputy_type'        => $deputyType,
                ':decided_at'         => $ts,
            ]);
        }

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param list<int> $approvalIds
     * @return array<int, list<TicketApprovalVote>>
     */
    public function findVotesByApprovalIds(array $approvalIds): array
    {
        if ($approvalIds === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach (array_values($approvalIds) as $idx => $aid) {
            $key = ':aid_' . $idx;
            $placeholders[] = $key;
            $params[$key] = (int) $aid;
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT v.*,
                       u.first_name AS voter_first_name,
                       u.last_name AS voter_last_name
                FROM `ticket_approval_votes` v
                LEFT JOIN `users` u ON v.voter_user_id = u.id
                WHERE v.approval_id IN (" . implode(', ', $placeholders) . ")
                ORDER BY v.decided_at ASC, v.id ASC
            ");
            $stmt->execute($params);

            $grouped = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $vote = TicketApprovalVote::fromDatabaseRow($row);
                $grouped[$vote->approvalId][] = $vote;
            }

            return $grouped;
        } catch (\Throwable) {
            return [];
        }
    }

    public function hasUserVotedOnApproval(int $approvalId, int $userId): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM `ticket_approval_votes`
                WHERE `approval_id` = :approval_id
                  AND `voter_user_id` = :voter_user_id
            ");
            $stmt->execute([
                ':approval_id'   => $approvalId,
                ':voter_user_id' => $userId,
            ]);

            return (int) $stmt->fetchColumn() > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Zählt bereits abgegebene APPROVED-Stimmen innerhalb der laufenden Transaktion (SA-M03).
     * Gibt `null` zurück, falls `ticket_approval_votes` in älteren Mock-Schemas fehlt.
     */
    public function countApprovedVotes(int $approvalId): ?int
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM `ticket_approval_votes`
                WHERE `approval_id` = :approval_id
                  AND `decision` = :decision
            ");
            $stmt->execute([
                ':approval_id' => $approvalId,
                ':decision'    => ApprovalStatus::APPROVED->value,
            ]);

            $val = $stmt->fetchColumn();
            return $val === false ? null : (int) $val;
        } catch (\Throwable) {
            return null;
        }
    }

    public function updateApprovalDecision(
        int $approvalId,
        ApprovalStatus $status,
        ?string $comment,
        ?int $approverId,
        DateTimeImmutable $decidedAtUtc,
        ?int $decidedByUserId = null,
        bool $isOverride = false,
    ): void {
        $decidedBy = $decidedByUserId ?? $approverId;
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `ticket_approvals`
                SET `status` = :status,
                    `comment` = :comment,
                    `approver_id` = :approver_id,
                    `decided_by_user_id` = :decided_by_user_id,
                    `is_override` = :is_override,
                    `decided_at` = :decided_at
                WHERE `id` = :id
                  AND `status` = :expected_status
            ");
            $stmt->execute([
                ':status'             => $status->value,
                ':comment'            => $comment,
                ':approver_id'        => $approverId,
                ':decided_by_user_id' => $decidedBy,
                ':is_override'        => $isOverride ? 1 : 0,
                ':decided_at'         => $decidedAtUtc->format('Y-m-d H:i:s'),
                ':id'                 => $approvalId,
                ':expected_status'    => ApprovalStatus::PENDING->value,
            ]);
            if ($stmt->rowCount() === 0) {
                throw new ConflictException('Die Genehmigungsanfrage wurde bereits parallel bearbeitet.');
            }
        } catch (ConflictException $e) {
            throw $e;
        } catch (\Throwable) {
            try {
                $stmt = $this->pdo->prepare("
                    UPDATE `ticket_approvals`
                    SET `status` = :status,
                        `comment` = :comment,
                        `approver_id` = :approver_id,
                        `decided_by_user_id` = :decided_by_user_id,
                        `decided_at` = :decided_at
                    WHERE `id` = :id
                      AND `status` = :expected_status
                ");
                $stmt->execute([
                    ':status'             => $status->value,
                    ':comment'            => $comment,
                    ':approver_id'        => $approverId,
                    ':decided_by_user_id' => $decidedBy,
                    ':decided_at'         => $decidedAtUtc->format('Y-m-d H:i:s'),
                    ':id'                 => $approvalId,
                    ':expected_status'    => ApprovalStatus::PENDING->value,
                ]);
                if ($stmt->rowCount() === 0) {
                    throw new ConflictException('Die Genehmigungsanfrage wurde bereits parallel bearbeitet.');
                }
            } catch (ConflictException $e) {
                throw $e;
            } catch (\Throwable) {
                $stmt = $this->pdo->prepare("
                    UPDATE `ticket_approvals`
                    SET `status` = :status,
                        `comment` = :comment,
                        `approver_id` = :approver_id,
                        `decided_at` = :decided_at
                    WHERE `id` = :id
                      AND `status` = :expected_status
                ");
                $stmt->execute([
                    ':status'          => $status->value,
                    ':comment'         => $comment,
                    ':approver_id'     => $approverId,
                    ':decided_at'      => $decidedAtUtc->format('Y-m-d H:i:s'),
                    ':id'              => $approvalId,
                    ':expected_status' => ApprovalStatus::PENDING->value,
                ]);
                if ($stmt->rowCount() === 0) {
                    throw new ConflictException('Die Genehmigungsanfrage wurde bereits parallel bearbeitet.');
                }
            }
        }
    }

    // =========================================================================
    // 5. Known Error Database (KEDB)
    // =========================================================================

    public function insertKnownError(
        string $kedbNumber,
        ?int $problemTicketId,
        string $title,
        string $rootCause,
        string $workaround,
        KedbStatus $status,
        int $createdBy,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `known_errors`
                (`kedb_number`, `problem_ticket_id`, `title`, `root_cause`, `workaround`, `status`, `created_by`, `created_at`, `updated_at`)
            VALUES
                (:kedb_number, :problem_ticket_id, :title, :root_cause, :workaround, :status, :created_by, UTC_TIMESTAMP(), UTC_TIMESTAMP())
        ");
        $stmt->execute([
            ':kedb_number'        => $kedbNumber,
            ':problem_ticket_id'  => $problemTicketId,
            ':title'              => $title,
            ':root_cause'         => $rootCause,
            ':workaround'         => $workaround,
            ':status'             => $status->value,
            ':created_by'         => $createdBy,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findKnownErrorById(int $id): ?KnownError
    {
        $stmt = $this->pdo->prepare("
            SELECT ke.*, t.ticket_number as problem_ticket_number, u.first_name, u.last_name
            FROM `known_errors` ke
            LEFT JOIN `tickets` t ON ke.problem_ticket_id = t.id
            LEFT JOIN `users` u ON ke.created_by = u.id
            WHERE ke.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? KnownError::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<KnownError>
     */
    public function findAllKnownErrors(?KedbStatus $status = null): array
    {
        $sql = "
            SELECT ke.*, t.ticket_number as problem_ticket_number, u.first_name, u.last_name
            FROM `known_errors` ke
            LEFT JOIN `tickets` t ON ke.problem_ticket_id = t.id
            LEFT JOIN `users` u ON ke.created_by = u.id
        ";
        $params = [];

        if ($status !== null) {
            $sql .= " WHERE ke.status = :status";
            $params[':status'] = $status->value;
        }

        $sql .= " ORDER BY ke.created_at DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $list = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $list[] = KnownError::fromDatabaseRow($row);
        }

        return $list;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateCiRow(array $row): ConfigurationItem
    {
        $rows = [$row];
        $this->enrichCustomTypeMetadata($rows);
        $this->enrichLocationsAndAssignedUsers($rows);
        return ConfigurationItem::fromDatabaseRow($rows[0]);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<ConfigurationItem>
     */
    private function hydrateCiRows(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $this->enrichCustomTypeMetadata($rows);
        $this->enrichLocationsAndAssignedUsers($rows);
        return array_map(
            static fn(array $r): ConfigurationItem => ConfigurationItem::fromDatabaseRow($r),
            $rows,
        );
    }

    /**
     * Löst strukturierte Standortpfade (`location_id`) und persönlich zugewiesene Benutzer (`assigned_user_id`)
     * gebündelt ohne N+1-Queries und fehlertolerant für Minimal-Test-Schemata auf (F-126).
     *
     * @param list<array<string, mixed>> $rows
     */
    private function enrichLocationsAndAssignedUsers(array &$rows): void
    {
        $locationIds = [];
        $assignedUserIds = [];

        foreach ($rows as $row) {
            if (isset($row['location_id']) && $row['location_id'] !== null && (int) $row['location_id'] > 0) {
                $locationIds[(int) $row['location_id']] = true;
            }
            if (isset($row['assigned_user_id']) && $row['assigned_user_id'] !== null && (int) $row['assigned_user_id'] > 0) {
                $assignedUserIds[(int) $row['assigned_user_id']] = true;
            }
        }

        $locationPaths = [];
        if ($locationIds !== []) {
            try {
                $locRepo = new LocationRepository($this->pdo);
                $locationPaths = $locRepo->resolveFullPathsByIds(array_keys($locationIds));
            } catch (\Throwable) {
                $locationPaths = [];
            }
        }

        $assignedUsers = [];
        if ($assignedUserIds !== []) {
            try {
                $placeholders = [];
                $params = [];
                foreach (array_keys($assignedUserIds) as $idx => $uid) {
                    $ph = ':au_' . $idx;
                    $placeholders[] = $ph;
                    $params[$ph] = $uid;
                }
                $stmt = $this->pdo->prepare(
                    "SELECT `id`, `first_name`, `last_name`, `email` FROM `users` WHERE `id` IN (" . implode(', ', $placeholders) . ")"
                );
                if ($stmt !== false) {
                    $stmt->execute($params);
                    while ($uRow = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $assignedUsers[(int) $uRow['id']] = [
                            'name'  => trim(((string) ($uRow['first_name'] ?? '')) . ' ' . ((string) ($uRow['last_name'] ?? ''))),
                            'email' => (string) ($uRow['email'] ?? ''),
                        ];
                    }
                }
            } catch (\Throwable) {
                $assignedUsers = [];
            }
        }

        foreach ($rows as &$row) {
            $locId = isset($row['location_id']) && $row['location_id'] !== null ? (int) $row['location_id'] : 0;
            if ($locId > 0 && isset($locationPaths[$locId])) {
                $row['location_path'] = $locationPaths[$locId];
            }
            $auId = isset($row['assigned_user_id']) && $row['assigned_user_id'] !== null ? (int) $row['assigned_user_id'] : 0;
            if ($auId > 0 && isset($assignedUsers[$auId])) {
                $row['assigned_user_name'] = $assignedUsers[$auId]['name'];
                $row['assigned_user_email'] = $assignedUsers[$auId]['email'];
            }
        }
        unset($row);

        // Batch-Auflösung der 1st-/2nd-Level-Service-Center-Namen (F-127, kein N+1)
        $scIds = [];
        foreach ($rows as $row) {
            foreach (['first_level_service_center_id', 'second_level_service_center_id'] as $col) {
                $scId = isset($row[$col]) && $row[$col] !== null ? (int) $row[$col] : 0;
                if ($scId > 0) {
                    $scIds[$scId] = true;
                }
            }
        }
        if ($scIds !== []) {
            $scNames = [];
            try {
                $placeholders = [];
                $params = [];
                foreach (array_keys($scIds) as $idx => $sid) {
                    $ph = ':ci_sc_' . $idx;
                    $placeholders[] = $ph;
                    $params[$ph] = $sid;
                }
                $stmt = $this->pdo->prepare(
                    "SELECT `id`, `name` FROM `service_centers` WHERE `id` IN (" . implode(', ', $placeholders) . ")"
                );
                $stmt->execute($params);
                while ($scRow = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $scNames[(int) $scRow['id']] = (string) ($scRow['name'] ?? '');
                }
            } catch (\Throwable) {
                $scNames = [];
            }
            if ($scNames !== []) {
                foreach ($rows as &$row) {
                    $firstId = isset($row['first_level_service_center_id']) && $row['first_level_service_center_id'] !== null
                        ? (int) $row['first_level_service_center_id']
                        : 0;
                    if ($firstId > 0 && isset($scNames[$firstId])) {
                        $row['first_level_service_center_name'] = $scNames[$firstId];
                    }
                    $secondId = isset($row['second_level_service_center_id']) && $row['second_level_service_center_id'] !== null
                        ? (int) $row['second_level_service_center_id']
                        : 0;
                    if ($secondId > 0 && isset($scNames[$secondId])) {
                        $row['second_level_service_center_name'] = $scNames[$secondId];
                    }
                }
                unset($row);
            }
        }
    }

    /**
     * Lädt Anzeigenamen und Symbole für benutzerdefinierte Gerätetypen gebündelt in einem Query
     * (vermeidet N+1-Queries und bleibt fehlertolerant für Minimal-Test-Schemata ohne `cmdb_type_templates`).
     *
     * @param list<array<string, mixed>> $rows
     */
    private function enrichCustomTypeMetadata(array &$rows): void
    {
        $missingKeys = [];
        foreach ($rows as $row) {
            $rawType = strtolower(trim((string) ($row['type'] ?? '')));
            if ($rawType === '' || CiType::tryFrom($rawType) !== null) {
                continue;
            }
            if (CustomCiType::lookupMetadata($rawType) === null) {
                $missingKeys[$rawType] = true;
            }
        }

        if ($missingKeys !== []) {
            $keys = array_keys($missingKeys);
            $placeholders = [];
            $params = [];
            foreach ($keys as $idx => $key) {
                $ph = ':ctype_' . $idx;
                $placeholders[] = $ph;
                $params[$ph] = $key;
            }

            try {
                $stmt = $this->pdo->prepare(
                    "SELECT `ci_type`, `label`, `icon` FROM `cmdb_type_templates` WHERE `ci_type` IN (" . implode(', ', $placeholders) . ")"
                );
                if ($stmt !== false) {
                    $stmt->execute($params);
                    while ($meta = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $typeKey = strtolower(trim((string) ($meta['ci_type'] ?? '')));
                        if ($typeKey !== '') {
                            CustomCiType::registerMetadata(
                                $typeKey,
                                isset($meta['label']) ? (string) $meta['label'] : null,
                                isset($meta['icon']) ? (string) $meta['icon'] : null,
                            );
                        }
                    }
                }
            } catch (\Throwable) {
                // Altdatenbanken / isolierte Test-Schemata ohne label/icon-Spalten tolerieren
            }
        }

        foreach ($rows as &$row) {
            $rawType = strtolower(trim((string) ($row['type'] ?? '')));
            if ($rawType === '' || CiType::tryFrom($rawType) !== null) {
                continue;
            }
            $meta = CustomCiType::lookupMetadata($rawType);
            if ($meta !== null) {
                if (!isset($row['type_label']) && $meta['label'] !== null) {
                    $row['type_label'] = $meta['label'];
                }
                if (!isset($row['type_icon']) && $meta['icon'] !== null) {
                    $row['type_icon'] = $meta['icon'];
                }
            }
        }
        unset($row);
    }
}
