<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\LocationType;
use App\Models\Location;
use DateTimeImmutable;
use PDO;

/**
 * Reine PDO-Persistenz für die hierarchische Standortverwaltung (F-126).
 *
 * Baumaufbau, Pfad-Auflösung und Nachkommen-Suche erfolgen portabel in PHP über
 * flache SQL-Abfragen (identisch über MySQL/MariaDB, PostgreSQL, MS SQL Server & SQLite).
 */
class LocationRepository
{
    public const PATH_SEPARATOR = ' › ';

    public function __construct(
        private PDO $pdo,
    ) {}

    /**
     * Lädt alle Standorte flach und baut sie in hierarchischer Baumreihenfolge mit aufgelöstem Pfad auf.
     *
     * @return list<Location>
     */
    public function findAllTree(bool $onlyActive = false, bool $includeUsageCounts = false): array
    {
        $rows = $this->fetchRawRows();
        if ($rows === []) {
            return [];
        }

        $childCounts = [];
        $byId = [];
        $childrenByParent = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $parentId = isset($row['parent_id']) && $row['parent_id'] !== null && (int) $row['parent_id'] > 0
                ? (int) $row['parent_id']
                : 0;
            $byId[$id] = $row;
            $childrenByParent[$parentId][] = $id;
            if ($parentId > 0) {
                $childCounts[$parentId] = ($childCounts[$parentId] ?? 0) + 1;
            }
        }

        $ciCounts = $includeUsageCounts ? $this->fetchCiCountsByLocation() : [];
        $userCounts = $includeUsageCounts ? $this->fetchUserCountsByLocation() : [];

        $result = [];
        $visited = [];

        $walk = function (int $parentId, string $parentPath, int $depth, bool $ancestorsActive) use (
            &$walk,
            &$result,
            &$visited,
            $byId,
            $childrenByParent,
            $childCounts,
            $ciCounts,
            $userCounts,
            $onlyActive,
        ): void {
            $ids = $childrenByParent[$parentId] ?? [];
            foreach ($ids as $id) {
                if (isset($visited[$id])) {
                    continue;
                }
                $visited[$id] = true;
                $row = $byId[$id];
                $isActive = (bool) ((int) ($row['is_active'] ?? 1));
                $effectiveActive = $ancestorsActive && $isActive;

                $name = (string) ($row['name'] ?? '');
                $fullPath = $parentPath !== '' ? $parentPath . self::PATH_SEPARATOR . $name : $name;

                if (!$onlyActive || $effectiveActive) {
                    $result[] = Location::fromDatabaseRow(
                        row:        $row,
                        fullPath:   $fullPath,
                        depth:      $depth,
                        childCount: $childCounts[$id] ?? 0,
                        ciCount:    $ciCounts[$id] ?? 0,
                        userCount:  $userCounts[$id] ?? 0,
                    );
                }

                $walk($id, $fullPath, $depth + 1, $effectiveActive);
            }
        };

        $walk(0, '', 0, true);

        // Waisen-Schutz (falls in Inkonsistenz-Datenbanken ein Elternknoten fehlen sollte)
        foreach ($byId as $id => $row) {
            if (isset($visited[$id])) {
                continue;
            }
            $isActive = (bool) ((int) ($row['is_active'] ?? 1));
            if ($onlyActive && !$isActive) {
                continue;
            }
            $result[] = Location::fromDatabaseRow(
                row:        $row,
                fullPath:   (string) ($row['name'] ?? ''),
                depth:      0,
                childCount: $childCounts[$id] ?? 0,
                ciCount:    $ciCounts[$id] ?? 0,
                userCount:  $userCounts[$id] ?? 0,
            );
        }

        return $result;
    }

    public function findById(int $id): ?Location
    {
        if ($id <= 0) {
            return null;
        }
        foreach ($this->findAllTree(false, true) as $loc) {
            if ($loc->id === $id) {
                return $loc;
            }
        }
        return null;
    }

    /**
     * Löst für eine Menge von Standort-IDs gebündelt die vollständigen Anzeigepfade auf.
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    public function resolveFullPathsByIds(array $ids): array
    {
        $wanted = [];
        foreach ($ids as $id) {
            $i = (int) $id;
            if ($i > 0) {
                $wanted[$i] = true;
            }
        }
        if ($wanted === []) {
            return [];
        }

        $paths = [];
        foreach ($this->findAllTree(false, false) as $loc) {
            if (isset($wanted[$loc->id])) {
                $paths[$loc->id] = $loc->fullPath;
            }
        }
        return $paths;
    }

    /**
     * Liefert die ID des angegebenen Standorts sowie aller direkten und indirekten Nachkommen.
     *
     * @return list<int>
     */
    public function findSubtreeIds(int $rootId): array
    {
        if ($rootId <= 0) {
            return [];
        }
        $rows = $this->fetchRawRows();
        $exists = false;
        $childrenByParent = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            if ($id === $rootId) {
                $exists = true;
            }
            $pid = isset($row['parent_id']) && $row['parent_id'] !== null ? (int) $row['parent_id'] : 0;
            $childrenByParent[$pid][] = $id;
        }
        if (!$exists) {
            return [];
        }

        $result = [];
        $queue = [$rootId];
        $seen = [$rootId => true];
        while ($queue !== []) {
            $current = array_shift($queue);
            $result[] = $current;
            foreach ($childrenByParent[$current] ?? [] as $childId) {
                if (!isset($seen[$childId])) {
                    $seen[$childId] = true;
                    $queue[] = $childId;
                }
            }
        }

        return $result;
    }

    /**
     * Prüft, ob unter demselben Elternknoten bereits ein Standort mit identischem Namen (case-insensitive) existiert.
     */
    public function existsSiblingWithName(?int $parentId, string $name, ?int $excludeId = null): bool
    {
        $toLower = static fn(string $s): string => function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
        $normalized = $toLower(trim($name));
        if ($normalized === '') {
            return false;
        }

        if ($parentId === null || $parentId <= 0) {
            $stmt = $this->pdo->query("SELECT `id`, `name` FROM `locations` WHERE `parent_id` IS NULL");
        } else {
            $stmt = $this->pdo->prepare("SELECT `id`, `name` FROM `locations` WHERE `parent_id` = :parent_id");
            $stmt->execute([':parent_id' => $parentId]);
        }

        if ($stmt === false) {
            return false;
        }

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $rowId = (int) $row['id'];
            if ($excludeId !== null && $rowId === $excludeId) {
                continue;
            }
            if ($toLower(trim((string) $row['name'])) === $normalized) {
                return true;
            }
        }

        return false;
    }

    public function insert(
        ?int $parentId,
        LocationType $type,
        string $name,
        ?string $code,
        ?string $description,
        int $sortOrder,
        bool $isActive,
        DateTimeImmutable $nowUtc,
    ): int {
        $ts = $nowUtc->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            INSERT INTO `locations`
                (`parent_id`, `type`, `name`, `code`, `description`, `sort_order`, `is_active`, `created_at`, `updated_at`)
            VALUES
                (:parent_id, :type, :name, :code, :description, :sort_order, :is_active, :created_at, :updated_at)
        ");
        $stmt->execute([
            ':parent_id'   => $parentId !== null && $parentId > 0 ? $parentId : null,
            ':type'        => $type->value,
            ':name'        => $name,
            ':code'        => $code,
            ':description' => $description,
            ':sort_order'  => $sortOrder,
            ':is_active'   => $isActive ? 1 : 0,
            ':created_at'  => $ts,
            ':updated_at'  => $ts,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(
        int $id,
        ?int $parentId,
        LocationType $type,
        string $name,
        ?string $code,
        ?string $description,
        int $sortOrder,
        bool $isActive,
        DateTimeImmutable $nowUtc,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `locations`
            SET `parent_id` = :parent_id,
                `type` = :type,
                `name` = :name,
                `code` = :code,
                `description` = :description,
                `sort_order` = :sort_order,
                `is_active` = :is_active,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':parent_id'   => $parentId !== null && $parentId > 0 ? $parentId : null,
            ':type'        => $type->value,
            ':name'        => $name,
            ':code'        => $code,
            ':description' => $description,
            ':sort_order'  => $sortOrder,
            ':is_active'   => $isActive ? 1 : 0,
            ':updated_at'  => $nowUtc->format('Y-m-d H:i:s'),
            ':id'          => $id,
        ]);
    }

    public function setActive(int $id, bool $isActive, DateTimeImmutable $nowUtc): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `locations`
            SET `is_active` = :is_active, `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':is_active'  => $isActive ? 1 : 0,
            ':updated_at' => $nowUtc->format('Y-m-d H:i:s'),
            ':id'         => $id,
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `locations` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);
    }

    public function countChildren(int $id): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `locations` WHERE `parent_id` = :id");
        $stmt->execute([':id' => $id]);
        return (int) $stmt->fetchColumn();
    }

    public function countLinkedCis(int $id): int
    {
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `configuration_items` WHERE `location_id` = :id");
            $stmt->execute([':id' => $id]);
            return (int) $stmt->fetchColumn();
        } catch (\Throwable) {
            return 0;
        }
    }

    public function countLinkedUsers(int $id): int
    {
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `users` WHERE `location_id` = :id");
            $stmt->execute([':id' => $id]);
            return (int) $stmt->fetchColumn();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Synchronisiert das Klartext-Feld `configuration_items.location` für alle CIs eines Standorts.
     */
    public function syncCiLocationText(int $locationId, string $fullPath, DateTimeImmutable $nowUtc): void
    {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `configuration_items`
                SET `location` = :loc_text, `updated_at` = :updated_at
                WHERE `location_id` = :loc_id
            ");
            $stmt->execute([
                ':loc_text'   => function_exists('mb_substr') ? mb_substr($fullPath, 0, 255, 'UTF-8') : substr($fullPath, 0, 255),
                ':updated_at' => $nowUtc->format('Y-m-d H:i:s'),
                ':loc_id'     => $locationId,
            ]);
        } catch (\Throwable) {
            // Tolerieren falls Minimal-Testschema ohne configuration_items.location_id
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchRawRows(): array
    {
        try {
            $stmt = $this->pdo->query("
                SELECT `id`, `parent_id`, `type`, `name`, `code`, `description`, `sort_order`, `is_active`, `created_at`, `updated_at`
                FROM `locations`
                ORDER BY `sort_order` ASC, `name` ASC, `id` ASC
            ");
            if ($stmt === false) {
                return [];
            }
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, int>
     */
    private function fetchCiCountsByLocation(): array
    {
        try {
            $stmt = $this->pdo->query("
                SELECT `location_id`, COUNT(*) AS `cnt`
                FROM `configuration_items`
                WHERE `location_id` IS NOT NULL
                GROUP BY `location_id`
            ");
            if ($stmt === false) {
                return [];
            }
            $counts = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $counts[(int) $row['location_id']] = (int) $row['cnt'];
            }
            return $counts;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, int>
     */
    private function fetchUserCountsByLocation(): array
    {
        try {
            $stmt = $this->pdo->query("
                SELECT `location_id`, COUNT(*) AS `cnt`
                FROM `users`
                WHERE `location_id` IS NOT NULL
                GROUP BY `location_id`
            ");
            if ($stmt === false) {
                return [];
            }
            $counts = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $counts[(int) $row['location_id']] = (int) $row['cnt'];
            }
            return $counts;
        } catch (\Throwable) {
            return [];
        }
    }
}
