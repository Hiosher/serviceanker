<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\DatabaseConnection;
use App\Models\CannedResponse;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Reine PDO-Persistenzschicht für Textbausteine (Canned Responses, F-032).
 * Keine Geschäftslogik gemäß Architekturregel 2.
 */
class CannedResponseRepository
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
        if (self::$schemaChecked || !DatabaseConnection::isRealConnection($pdo)) {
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
            $pdo->query('SELECT 1 FROM `canned_responses` LIMIT 1');
        } catch (\Throwable) {
            $migrationFile = dirname(__DIR__, 2) . '/database/migrations/042_create_canned_responses_and_macros.sql';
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
                        // Einzelne Anweisungen tolerant überspringen
                    }
                }
            }
        }
    }

    private function ensureSchemaIfNeeded(): void
    {
        self::ensureSchemaOnPdo($this->pdo);
    }

    public function findById(int $id): ?CannedResponse
    {
        $stmt = $this->pdo->prepare("
            SELECT cr.*,
                   sc.name AS service_center_name,
                   u.first_name AS creator_first_name,
                   u.last_name AS creator_last_name
            FROM `canned_responses` cr
            LEFT JOIN `service_centers` sc ON sc.id = cr.service_center_id
            LEFT JOIN `users` u ON u.id = cr.created_by_user_id
            WHERE cr.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $this->hydrate($row) : null;
    }

    public function findByShortcut(string $shortcut, ?int $excludeId = null): ?CannedResponse
    {
        $sql = "
            SELECT cr.*,
                   sc.name AS service_center_name,
                   u.first_name AS creator_first_name,
                   u.last_name AS creator_last_name
            FROM `canned_responses` cr
            LEFT JOIN `service_centers` sc ON sc.id = cr.service_center_id
            LEFT JOIN `users` u ON u.id = cr.created_by_user_id
            WHERE cr.`shortcut` = :shortcut
        ";
        $params = [':shortcut' => $shortcut];

        if ($excludeId !== null) {
            $sql .= " AND cr.`id` != :exclude_id";
            $params[':exclude_id'] = $excludeId;
        }

        $sql .= " LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $this->hydrate($row) : null;
    }

    /**
     * Liefert alle Textbausteine (für die Administration), optional gefiltert nach Service-Center, Kategorie oder Suchbegriff.
     *
     * @return list<CannedResponse>
     */
    public function findAll(
        ?int $serviceCenterId = null,
        ?string $category = null,
        ?string $searchQuery = null,
        bool $onlyActive = false,
        bool $includeGlobalWhenFiltered = true,
        ?array $allowedServiceCenterIds = null,
    ): array {
        $sql = "
            SELECT cr.*,
                   sc.name AS service_center_name,
                   u.first_name AS creator_first_name,
                   u.last_name AS creator_last_name
            FROM `canned_responses` cr
            LEFT JOIN `service_centers` sc ON sc.id = cr.service_center_id
            LEFT JOIN `users` u ON u.id = cr.created_by_user_id
            WHERE 1=1
        ";
        $params = [];

        if ($onlyActive) {
            $sql .= " AND cr.`is_active` = 1";
        }

        if ($serviceCenterId !== null) {
            if ($includeGlobalWhenFiltered) {
                $sql .= " AND (cr.`service_center_id` IS NULL OR cr.`service_center_id` = :sc_id)";
            } else {
                $sql .= " AND cr.`service_center_id` = :sc_id";
            }
            $params[':sc_id'] = $serviceCenterId;
        } elseif ($allowedServiceCenterIds !== null) {
            if ($allowedServiceCenterIds === []) {
                $sql .= " AND cr.`service_center_id` IS NULL";
            } else {
                $ph = [];
                foreach (array_values(array_unique($allowedServiceCenterIds)) as $idx => $ascId) {
                    $k = ':cr_asc_' . $idx;
                    $ph[] = $k;
                    $params[$k] = $ascId;
                }
                $sql .= " AND (cr.`service_center_id` IS NULL OR cr.`service_center_id` IN (" . implode(', ', $ph) . "))";
            }
        }

        if ($category !== null && trim($category) !== '') {
            $sql .= " AND cr.`category` = :category";
            $params[':category'] = trim($category);
        }

        if ($searchQuery !== null && trim($searchQuery) !== '') {
            $sql .= " AND (cr.`title` LIKE :q_title ESCAPE '!' OR cr.`shortcut` LIKE :q_shortcut ESCAPE '!' OR cr.`content` LIKE :q_content ESCAPE '!' OR cr.`category` LIKE :q_cat ESCAPE '!')";
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($searchQuery));
            $like = '%' . $escaped . '%';
            $params[':q_title']    = $like;
            $params[':q_shortcut'] = $like;
            $params[':q_content']  = $like;
            $params[':q_cat']      = $like;
        }

        $sql .= " ORDER BY cr.`category` ASC, cr.`title` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    /**
     * Liefert alle aktiven Textbausteine, die für ein konkretes Service-Center (inkl. globaler Vorlagen) verfügbar sind.
     *
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<CannedResponse>
     */
    public function findActiveForServiceCenter(?int $serviceCenterId = null, ?string $searchQuery = null, ?array $allowedServiceCenterIds = null): array
    {
        return $this->findAll(
            serviceCenterId:           $serviceCenterId,
            category:                  null,
            searchQuery:               $searchQuery,
            onlyActive:                true,
            includeGlobalWhenFiltered: true,
            allowedServiceCenterIds:   $allowedServiceCenterIds,
        );
    }

    /**
     * @return list<string>
     */
    public function findDistinctCategories(): array
    {
        $stmt = $this->pdo->query("SELECT DISTINCT `category` FROM `canned_responses` ORDER BY `category` ASC");
        if ($stmt === false) {
            return ['Allgemein'];
        }

        $categories = [];
        while ($val = $stmt->fetchColumn()) {
            $cat = trim((string) $val);
            if ($cat !== '') {
                $categories[] = $cat;
            }
        }

        return $categories !== [] ? $categories : ['Allgemein'];
    }

    public function insert(
        ?int $serviceCenterId,
        string $category,
        string $title,
        ?string $shortcut,
        string $content,
        bool $isActive,
        int $createdByUserId,
        DateTimeImmutable $nowUtc,
    ): int {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `canned_responses` (
                `service_center_id`,
                `category`,
                `title`,
                `shortcut`,
                `content`,
                `is_active`,
                `created_by_user_id`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :service_center_id,
                :category,
                :title,
                :shortcut,
                :content,
                :is_active,
                :created_by_user_id,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':service_center_id'  => $serviceCenterId,
            ':category'           => $category,
            ':title'              => $title,
            ':shortcut'           => $shortcut,
            ':content'            => $content,
            ':is_active'          => $isActive ? 1 : 0,
            ':created_by_user_id' => $createdByUserId,
            ':created_at'         => $nowStr,
            ':updated_at'         => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(
        int $id,
        ?int $serviceCenterId,
        string $category,
        string $title,
        ?string $shortcut,
        string $content,
        bool $isActive,
        DateTimeImmutable $nowUtc,
    ): bool {
        $stmt = $this->pdo->prepare("
            UPDATE `canned_responses`
            SET `service_center_id` = :service_center_id,
                `category`          = :category,
                `title`             = :title,
                `shortcut`          = :shortcut,
                `content`           = :content,
                `is_active`         = :is_active,
                `updated_at`        = :updated_at
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'                => $id,
            ':service_center_id' => $serviceCenterId,
            ':category'          => $category,
            ':title'             => $title,
            ':shortcut'          => $shortcut,
            ':content'           => $content,
            ':is_active'         => $isActive ? 1 : 0,
            ':updated_at'        => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function updateActiveState(int $id, bool $isActive, DateTimeImmutable $nowUtc): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `canned_responses`
            SET `is_active`  = :is_active,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'         => $id,
            ':is_active'  => $isActive ? 1 : 0,
            ':updated_at' => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `canned_responses` WHERE `id` = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): CannedResponse
    {
        $firstName = trim((string) ($row['creator_first_name'] ?? ''));
        $lastName  = trim((string) ($row['creator_last_name'] ?? ''));
        $creatorName = trim($firstName . ' ' . $lastName);

        return new CannedResponse(
            id:                (int) $row['id'],
            serviceCenterId:   isset($row['service_center_id']) && $row['service_center_id'] !== null ? (int) $row['service_center_id'] : null,
            category:          (string) ($row['category'] ?? 'Allgemein'),
            title:             (string) $row['title'],
            shortcut:          isset($row['shortcut']) && $row['shortcut'] !== null && $row['shortcut'] !== '' ? (string) $row['shortcut'] : null,
            content:           (string) $row['content'],
            isActive:          (bool) $row['is_active'],
            createdByUserId:   (int) $row['created_by_user_id'],
            createdAt:         new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:         new DateTimeImmutable((string) ($row['updated_at'] ?? $row['created_at']), $this->utc),
            serviceCenterName: isset($row['service_center_name']) && $row['service_center_name'] !== null ? (string) $row['service_center_name'] : null,
            createdByUserName: $creatorName !== '' ? $creatorName : null,
        );
    }
}

