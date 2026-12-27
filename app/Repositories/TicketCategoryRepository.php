<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveCategoryDto;
use App\Models\TicketCategory;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Reine PDO-Persistenzschicht für Ticket- & Wissenskategorien (F-044).
 * Beinhaltet n:m Verknüpfung zu Service-Centern.
 */
class TicketCategoryRepository
{
    private static bool $schemaChecked = false;
    private DateTimeZone $utc;

    public function __construct(
        protected PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
        $this->ensureSchemaIfNeeded();
    }

    public static function ensureSchemaOnPdo(PDO $pdo): void
    {
        if (self::$schemaChecked) {
            return;
        }
        // DDL (`CREATE TABLE`) erzwingt in MySQL/MariaDB ein implizites COMMIT und darf nicht in einer Transaktion laufen.
        try {
            if ($pdo->inTransaction()) {
                return;
            }
        } catch (\Throwable) {
            // Bei uninitialisiertem Mock-PDO ignorieren
        }
        self::$schemaChecked = true;

        try {
            $pdo->query('SELECT 1 FROM `ticket_categories` LIMIT 1');
        } catch (\Throwable) {
            $migrationFile = dirname(__DIR__, 2) . '/database/migrations/051_create_category_management_and_service_center_mapping.sql';
            if (is_file($migrationFile)) {
                $sql = (string) file_get_contents($migrationFile);
                foreach (explode(';', $sql) as $statement) {
                    $trimmed = trim($statement);
                    if ($trimmed === '') {
                        continue;
                    }
                    try {
                        $pdo->exec($trimmed);
                    } catch (\Throwable) {
                        // Tolerant fortfahren
                    }
                }
            }
        }
    }

    private function ensureSchemaIfNeeded(): void
    {
        self::ensureSchemaOnPdo($this->pdo);
    }

    public function findById(int $id): ?TicketCategory
    {
        $stmt = $this->pdo->prepare("
            SELECT tc.*
            FROM `ticket_categories` tc
            WHERE tc.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $categories = [$id => $row];
        $this->attachServiceCenters($categories);

        return $this->hydrate($categories[$id]);
    }

    public function findBySlug(string $slug, ?int $excludeId = null): ?TicketCategory
    {
        $sql = "
            SELECT tc.*
            FROM `ticket_categories` tc
            WHERE tc.`slug` = :slug
        ";
        $params = [':slug' => $slug];

        if ($excludeId !== null) {
            $sql .= " AND tc.`id` != :exclude_id";
            $params[':exclude_id'] = $excludeId;
        }

        $sql .= " LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $id = (int) $row['id'];
        $categories = [$id => $row];
        $this->attachServiceCenters($categories);

        return $this->hydrate($categories[$id]);
    }

    /**
     * @return list<TicketCategory>
     */
    public function findAll(
        ?int $serviceCenterId = null,
        ?string $scope = null,
        ?string $searchQuery = null,
        bool $onlyActive = false,
    ): array {
        $sql = "
            SELECT DISTINCT tc.*
            FROM `ticket_categories` tc
        ";

        if ($serviceCenterId !== null) {
            $sql .= " LEFT JOIN `category_service_centers` csc ON csc.`category_id` = tc.`id` ";
        }

        $where = [];
        $params = [];

        if ($serviceCenterId !== null) {
            $where[] = "(tc.`is_global` = 1 OR csc.`service_center_id` = :sc_id)";
            $params[':sc_id'] = $serviceCenterId;
        }

        if ($scope === 'tickets') {
            $where[] = "tc.`applies_to_tickets` = 1";
        } elseif ($scope === 'kb') {
            $where[] = "tc.`applies_to_kb` = 1";
        }

        if ($onlyActive) {
            $where[] = "tc.`is_active` = 1";
        }

        if ($searchQuery !== null && trim($searchQuery) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($searchQuery));
            $like = '%' . $escaped . '%';
            $where[] = "(tc.`name` LIKE :q1 ESCAPE '!' OR tc.`slug` LIKE :q2 ESCAPE '!' OR tc.`description` LIKE :q3 ESCAPE '!')";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        if (!empty($where)) {
            $sql .= " WHERE " . implode(' AND ', $where);
        }

        $sql .= " ORDER BY tc.`sort_order` ASC, tc.`name` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rows)) {
            return [];
        }

        $indexed = [];
        foreach ($rows as $row) {
            $indexed[(int) $row['id']] = $row;
        }

        $this->attachServiceCenters($indexed);

        $result = [];
        foreach ($indexed as $item) {
            $result[] = $this->hydrate($item);
        }

        return $result;
    }

    /**
     * Liefert Kategorien, die für ein bestimmtes Service-Center zulässig sind
     * (inklusive globaler Kategorien).
     *
     * @return list<TicketCategory>
     */
    public function findForServiceCenter(
        ?int $serviceCenterId,
        ?string $scope = null,
        bool $onlyActive = true
    ): array {
        return $this->findAll(
            serviceCenterId: $serviceCenterId,
            scope: $scope,
            searchQuery: null,
            onlyActive: $onlyActive
        );
    }

    public function insert(SaveCategoryDto $dto): int
    {
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_categories` (
                `name`, `slug`, `description`, `icon`, `color`,
                `is_global`, `applies_to_tickets`, `applies_to_kb`,
                `is_active`, `sort_order`, `created_at`, `updated_at`
            ) VALUES (
                :name, :slug, :description, :icon, :color,
                :is_global, :applies_to_tickets, :applies_to_kb,
                :is_active, :sort_order, :created_at, :updated_at
            )
        ");

        $stmt->execute([
            ':name'               => $dto->name,
            ':slug'               => $dto->slug,
            ':description'        => $dto->description,
            ':icon'               => $dto->icon,
            ':color'              => $dto->color,
            ':is_global'          => $dto->isGlobal ? 1 : 0,
            ':applies_to_tickets' => $dto->appliesToTickets ? 1 : 0,
            ':applies_to_kb'      => $dto->appliesToKb ? 1 : 0,
            ':is_active'          => $dto->isActive ? 1 : 0,
            ':sort_order'         => $dto->sortOrder,
            ':created_at'         => $nowUtc,
            ':updated_at'         => $nowUtc,
        ]);

        $id = (int) $this->pdo->lastInsertId();

        if (!$dto->isGlobal && !empty($dto->serviceCenterIds)) {
            $this->syncServiceCenters($id, $dto->serviceCenterIds);
        }

        return $id;
    }

    public function update(int $id, SaveCategoryDto $dto): bool
    {
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_categories`
            SET `name` = :name,
                `slug` = :slug,
                `description` = :description,
                `icon` = :icon,
                `color` = :color,
                `is_global` = :is_global,
                `applies_to_tickets` = :applies_to_tickets,
                `applies_to_kb` = :applies_to_kb,
                `is_active` = :is_active,
                `sort_order` = :sort_order,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        $updated = $stmt->execute([
            ':id'                 => $id,
            ':name'               => $dto->name,
            ':slug'               => $dto->slug,
            ':description'        => $dto->description,
            ':icon'               => $dto->icon,
            ':color'              => $dto->color,
            ':is_global'          => $dto->isGlobal ? 1 : 0,
            ':applies_to_tickets' => $dto->appliesToTickets ? 1 : 0,
            ':applies_to_kb'      => $dto->appliesToKb ? 1 : 0,
            ':is_active'          => $dto->isActive ? 1 : 0,
            ':sort_order'         => $dto->sortOrder,
            ':updated_at'         => $nowUtc,
        ]);

        if ($updated) {
            $this->syncServiceCenters($id, $dto->isGlobal ? [] : $dto->serviceCenterIds);
        }

        return $updated;
    }

    public function toggleActive(int $id): bool
    {
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_categories`
            SET `is_active` = CASE WHEN `is_active` = 1 THEN 0 ELSE 1 END,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        return $stmt->execute([':updated_at' => $nowUtc, ':id' => $id]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `ticket_categories` WHERE `id` = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * @param int[] $serviceCenterIds
     */
    public function syncServiceCenters(int $categoryId, array $serviceCenterIds): void
    {
        $del = $this->pdo->prepare("DELETE FROM `category_service_centers` WHERE `category_id` = :cat_id");
        $del->execute([':cat_id' => $categoryId]);

        if (empty($serviceCenterIds)) {
            return;
        }

        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `category_service_centers`
            WHERE `category_id` = :cat_id AND `service_center_id` = :sc_id
        ");
        $ins = $this->pdo->prepare("
            INSERT INTO `category_service_centers` (`category_id`, `service_center_id`)
            VALUES (:cat_id, :sc_id)
        ");

        $seen = [];
        foreach ($serviceCenterIds as $scId) {
            $scId = (int) $scId;
            if ($scId > 0 && !isset($seen[$scId])) {
                $seen[$scId] = true;
                $checkStmt->execute([':cat_id' => $categoryId, ':sc_id' => $scId]);
                if ((int) $checkStmt->fetchColumn() === 0) {
                    $ins->execute([':cat_id' => $categoryId, ':sc_id' => $scId]);
                }
            }
        }
    }

    /**
     * Ergänzt ein assoziatives Array von Kategorien-Zeilen um verknüpfte Service-Center.
     *
     * @param array<int, array<string, mixed>> $categoriesById
     */
    private function attachServiceCenters(array &$categoriesById): void
    {
        if (empty($categoriesById)) {
            return;
        }

        $ids = array_keys($categoriesById);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $this->pdo->prepare("
            SELECT csc.`category_id`, csc.`service_center_id`, sc.`name` AS service_center_name
            FROM `category_service_centers` csc
            JOIN `service_centers` sc ON sc.`id` = csc.`service_center_id`
            WHERE csc.`category_id` IN ({$placeholders})
            ORDER BY sc.`name` ASC
        ");
        $stmt->execute($ids);
        $relations = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($categoriesById as $id => &$cat) {
            $cat['service_center_ids'] = [];
            $cat['service_center_names'] = [];
        }
        unset($cat);

        foreach ($relations as $rel) {
            $catId = (int) $rel['category_id'];
            if (isset($categoriesById[$catId])) {
                $categoriesById[$catId]['service_center_ids'][] = (int) $rel['service_center_id'];
                $categoriesById[$catId]['service_center_names'][] = (string) $rel['service_center_name'];
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function hydrate(array $data): TicketCategory
    {
        return new TicketCategory(
            id: (int) $data['id'],
            name: (string) $data['name'],
            slug: (string) $data['slug'],
            description: isset($data['description']) && $data['description'] !== null ? (string) $data['description'] : null,
            icon: (string) ($data['icon'] ?? 'folder'),
            color: (string) ($data['color'] ?? 'slate'),
            isGlobal: (bool) ($data['is_global'] ?? false),
            appliesToTickets: (bool) ($data['applies_to_tickets'] ?? true),
            appliesToKb: (bool) ($data['applies_to_kb'] ?? true),
            isActive: (bool) ($data['is_active'] ?? true),
            sortOrder: (int) ($data['sort_order'] ?? 0),
            createdAt: new DateTimeImmutable((string) ($data['created_at'] ?? 'now'), $this->utc),
            updatedAt: new DateTimeImmutable((string) ($data['updated_at'] ?? 'now'), $this->utc),
            serviceCenterIds: $data['service_center_ids'] ?? [],
            serviceCenterNames: $data['service_center_names'] ?? [],
        );
    }
}

