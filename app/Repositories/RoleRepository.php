<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\UserRole;
use App\Models\Role;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class RoleRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<Role>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT r.*
            FROM `roles` r
            ORDER BY r.`is_system` DESC, r.`name` ASC
        ");

        $roles = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $permissionSlugs = $this->findPermissionSlugsByRoleId((int) $row['id']);
            $roles[] = $this->hydrate($row, $permissionSlugs);
        }

        return $roles;
    }

    public function findById(int $id): ?Role
    {
        $stmt = $this->pdo->prepare("
            SELECT r.*
            FROM `roles` r
            WHERE r.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $permissionSlugs = $this->findPermissionSlugsByRoleId($id);
        return $this->hydrate($row, $permissionSlugs);
    }

    public function findBySlug(string $slug): ?Role
    {
        $stmt = $this->pdo->prepare("
            SELECT r.*
            FROM `roles` r
            WHERE r.`slug` = :slug
            LIMIT 1
        ");
        $stmt->execute([':slug' => $slug]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $permissionSlugs = $this->findPermissionSlugsByRoleId((int) $row['id']);
        return $this->hydrate($row, $permissionSlugs);
    }

    public function countAssignedUsers(int $roleId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `users`
            WHERE `role_id` = :role_id
        ");
        $stmt->execute([':role_id' => $roleId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Zählt direkte Service-Center-Zuordnungen aller Benutzer dieser Rolle (F-097).
     */
    public function countServiceCenterAssignmentsForRole(int $roleId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `service_center_users` scu
            INNER JOIN `users` u ON u.`id` = scu.`user_id`
            WHERE u.`role_id` = :role_id
        ");
        $stmt->execute([':role_id' => $roleId]);

        return (int) $stmt->fetchColumn();
    }

    public function insert(
        string $slug,
        string $name,
        ?string $description,
        UserRole $baseRole,
        bool $isSystem,
        DateTimeImmutable $nowUtc
    ): int {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `roles` (
                `slug`,
                `name`,
                `description`,
                `is_system`,
                `base_role`,
                `created_at`
            ) VALUES (
                :slug,
                :name,
                :description,
                :is_system,
                :base_role,
                :created_at
            )
        ");

        $stmt->execute([
            ':slug'        => $slug,
            ':name'        => $name,
            ':description' => $description,
            ':is_system'   => $isSystem ? 1 : 0,
            ':base_role'   => $baseRole->value,
            ':created_at'  => $timestamp,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $name, ?string $description, UserRole $baseRole): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `roles`
            SET `name` = :name,
                `description` = :description,
                `base_role` = :base_role
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':name'        => $name,
            ':description' => $description,
            ':base_role'   => $baseRole->value,
            ':id'          => $id,
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `roles` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);
    }

    /**
     * @param list<int> $permissionIds
     */
    public function syncPermissions(int $roleId, array $permissionIds): void
    {
        $del = $this->pdo->prepare("DELETE FROM `role_permissions` WHERE `role_id` = :role_id");
        $del->execute([':role_id' => $roleId]);

        if ($permissionIds === []) {
            return;
        }

        $ins = $this->pdo->prepare("
            INSERT INTO `role_permissions` (`role_id`, `permission_id`)
            VALUES (:role_id, :permission_id)
        ");

        foreach ($permissionIds as $permId) {
            $ins->execute([
                ':role_id'       => $roleId,
                ':permission_id' => $permId,
            ]);
        }
    }

    public function assignPermission(int $roleId, int $permissionId): void
    {
        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `role_permissions`
            WHERE `role_id` = :role_id AND `permission_id` = :permission_id
        ");
        $checkStmt->execute([
            ':role_id'       => $roleId,
            ':permission_id' => $permissionId,
        ]);
        if ((int) $checkStmt->fetchColumn() > 0) {
            return;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `role_permissions` (`role_id`, `permission_id`)
            VALUES (:role_id, :permission_id)
        ");
        $stmt->execute([
            ':role_id'       => $roleId,
            ':permission_id' => $permissionId,
        ]);
    }

    public function revokePermission(int $roleId, int $permissionId): void
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM `role_permissions`
            WHERE `role_id` = :role_id AND `permission_id` = :permission_id
        ");
        $stmt->execute([
            ':role_id'       => $roleId,
            ':permission_id' => $permissionId,
        ]);
    }

    /**
     * @return list<string>
     */
    public function findPermissionSlugsByRoleId(int $roleId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT p.`slug`
            FROM `permissions` p
            INNER JOIN `role_permissions` rp ON rp.`permission_id` = p.`id`
            WHERE rp.`role_id` = :role_id
            ORDER BY p.`slug` ASC
        ");
        $stmt->execute([':role_id' => $roleId]);

        /** @var list<string> */
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $permissionSlugs
     */
    private function hydrate(array $row, array $permissionSlugs = []): Role
    {
        $baseRoleString = (string) ($row['base_role'] ?? 'requester');
        $baseRole = UserRole::tryFrom($baseRoleString) ?? UserRole::REQUESTER;

        return new Role(
            id:              (int) $row['id'],
            slug:            (string) $row['slug'],
            name:            (string) $row['name'],
            description:     isset($row['description']) && $row['description'] !== '' ? (string) $row['description'] : null,
            isSystem:        (bool) ($row['is_system'] ?? 0),
            baseRole:        $baseRole,
            createdAt:       new DateTimeImmutable((string) $row['created_at'], $this->utc),
            permissionSlugs: $permissionSlugs,
        );
    }
}
