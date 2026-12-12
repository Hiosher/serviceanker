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
     * @return list<string>
     */
    public function findDualControlSlugs(): array
    {
        try {
            $stmt = $this->pdo->query("
                SELECT `slug`
                FROM `permissions`
                WHERE `requires_dual_control` = 1
                ORDER BY `slug` ASC
            ");

            return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        } catch (\Throwable) {
            // Fallback für Umgebungen vor der Migration
            return \App\Services\RoleService::DUAL_CONTROL_PERMISSIONS;
        }
    }

    /**
     * @param list<string> $activeSlugs
     */
    public function updateDualControlSettings(array $activeSlugs): void
    {
        $this->pdo->exec("UPDATE `permissions` SET `requires_dual_control` = 0");

        if ($activeSlugs !== []) {
            $placeholders = implode(',', array_fill(0, count($activeSlugs), '?'));
            $stmt = $this->pdo->prepare("
                UPDATE `permissions`
                SET `requires_dual_control` = 1
                WHERE `slug` IN ({$placeholders})
            ");
            $stmt->execute(array_values($activeSlugs));
        }
    }

    public function setDualControlForSlug(string $slug, bool $requiresDualControl): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `permissions`
            SET `requires_dual_control` = :requires_dual_control
            WHERE `slug` = :slug
        ");
        $stmt->execute([
            ':requires_dual_control' => $requiresDualControl ? 1 : 0,
            ':slug'                  => $slug,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): Permission
    {
        return new Permission(
            id:                  (int) $row['id'],
            slug:                (string) $row['slug'],
            module:              (string) $row['module'],
            description:         (string) $row['description'],
            createdAt:           new DateTimeImmutable((string) $row['created_at'], $this->utc),
            requiresDualControl: !empty($row['requires_dual_control']),
        );
    }
}
