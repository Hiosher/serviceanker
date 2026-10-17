<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\Permission;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class PermissionRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<Permission>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT *
            FROM `permissions`
            ORDER BY `module` ASC, `slug` ASC
        ");

        $permissions = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $permissions[] = $this->hydrate($row);
        }

        return $permissions;
    }

    /**
     * @return array<string, list<Permission>>
     */
    public function findAllGroupedByModule(): array
    {
        $all = $this->findAll();
        $grouped = [];

        foreach ($all as $permission) {
            $grouped[$permission->module][] = $permission;
        }

        return $grouped;
    }

    /**
     * @param list<string> $slugs
     * @return list<int>
     */
    public function findIdsBySlugs(array $slugs): array
    {
        if ($slugs === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($slugs), '?'));
        $stmt = $this->pdo->prepare("
            SELECT `id`
            FROM `permissions`
            WHERE `slug` IN ({$placeholders})
        ");
        $stmt->execute(array_values($slugs));

        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return array_map('intval', $ids);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Permission
    {
        return new Permission(
            id:          (int) $row['id'],
            slug:        (string) $row['slug'],
            module:      (string) $row['module'],
            description: (string) $row['description'],
            createdAt:   new DateTimeImmutable((string) $row['created_at'], $this->utc),
        );
    }
}
