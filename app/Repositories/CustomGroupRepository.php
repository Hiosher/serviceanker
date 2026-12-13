<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveCustomGroupDto;
use App\Models\CustomGroup;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Kapselt alle Datenbankoperationen für benutzerdefinierte Gruppen (Custom Groups) und deren Mitglieder.
 * Architekturregel 3: Keine Transaktionssteuerung und keine Geschäftslogik.
 */
class CustomGroupRepository
{
    private DateTimeZone $utc;

    public function __construct(
        protected PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function findById(int $id): ?CustomGroup
    {
        $stmt = $this->pdo->prepare("
            SELECT cg.*,
                   (SELECT COUNT(*) FROM `custom_group_members` cgm WHERE cgm.`group_id` = cg.`id`) AS `member_count`
            FROM `custom_groups` cg
            WHERE cg.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        $memberIds = $this->findMemberUserIds($id);
        return $this->hydrateCustomGroup($row, $memberIds);
    }

    public function findBySlug(string $slug): ?CustomGroup
    {
        $stmt = $this->pdo->prepare("
            SELECT cg.*,
                   (SELECT COUNT(*) FROM `custom_group_members` cgm WHERE cgm.`group_id` = cg.`id`) AS `member_count`
            FROM `custom_groups` cg
            WHERE cg.`slug` = :slug
            LIMIT 1
        ");
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        $memberIds = $this->findMemberUserIds((int) $row['id']);
        return $this->hydrateCustomGroup($row, $memberIds);
    }

    /**
     * @return list<CustomGroup>
     */
    public function findAll(bool $onlyActive = false): array
    {
        $sql = "
            SELECT cg.*,
                   (SELECT COUNT(*) FROM `custom_group_members` cgm WHERE cgm.`group_id` = cg.`id`) AS `member_count`
            FROM `custom_groups` cg
        ";
        if ($onlyActive) {
            $sql .= " WHERE cg.`is_active` = 1";
        }
        $sql .= " ORDER BY cg.`name` ASC";

        $stmt = $this->pdo->query($sql);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return [];
        }

        // Batch-Laden aller Gruppenmitglieder (vermeidet N+1 und stellt sicher, dass Bearbeiten-Modals bestehende Zuweisungen zeigen, F-080)
        $membersByGroup = [];
        $memberStmt = $this->pdo->query("
            SELECT `group_id`, `user_id`
            FROM `custom_group_members`
            ORDER BY `group_id` ASC, `user_id` ASC
        ");
        while ($mRow = $memberStmt->fetch(PDO::FETCH_ASSOC)) {
            $gId = (int) $mRow['group_id'];
            $membersByGroup[$gId][] = (int) $mRow['user_id'];
        }

        $groups = [];
        foreach ($rows as $row) {
            $groupId = (int) $row['id'];
            $groups[] = $this->hydrateCustomGroup($row, $membersByGroup[$groupId] ?? []);
        }

        return $groups;
    }

    /**
     * Liefert alle Benutzer-IDs, die Mitglieder einer Gruppe sind.
     *
     * @return list<int>
     */
    public function findMemberUserIds(int $groupId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT `user_id`
            FROM `custom_group_members`
            WHERE `group_id` = :group_id
            ORDER BY `user_id` ASC
        ");
        $stmt->execute([':group_id' => $groupId]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Synchronisiert die Mitglieder einer Gruppe.
     *
     * @param list<int> $userIds
     */
    public function syncMembers(int $groupId, array $userIds): void
    {
        $stmtDel = $this->pdo->prepare("DELETE FROM `custom_group_members` WHERE `group_id` = :group_id");
        $stmtDel->execute([':group_id' => $groupId]);

        if (empty($userIds)) {
            return;
        }

        $stmtIns = $this->pdo->prepare("
            INSERT INTO `custom_group_members` (`group_id`, `user_id`)
            VALUES (:group_id, :user_id)
        ");

        $uniqueIds = array_values(array_unique(array_map('intval', $userIds)));
        foreach ($uniqueIds as $uId) {
            $stmtIns->execute([
                ':group_id' => $groupId,
                ':user_id'  => $uId,
            ]);
        }
    }

    public function insert(SaveCustomGroupDto $dto, DateTimeImmutable $nowUtc): int
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `custom_groups` (
                `slug`, `name`, `description`, `is_active`, `created_at`, `updated_at`
            ) VALUES (
                :slug, :name, :description, :is_active, :created_at, :updated_at
            )
        ");

        $stmt->execute([
            ':slug'        => $dto->slug,
            ':name'        => $dto->name,
            ':description' => $dto->description,
            ':is_active'   => $dto->isActive ? 1 : 0,
            ':created_at'  => $nowStr,
            ':updated_at'  => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(SaveCustomGroupDto $dto, DateTimeImmutable $nowUtc): void
    {
        if ($dto->id === null) {
            return;
        }

        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `custom_groups`
            SET `slug`        = :slug,
                `name`        = :name,
                `description` = :description,
                `is_active`   = :is_active,
                `updated_at`  = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'          => $dto->id,
            ':slug'        => $dto->slug,
            ':name'        => $dto->name,
            ':description' => $dto->description,
            ':is_active'   => $dto->isActive ? 1 : 0,
            ':updated_at'  => $nowStr,
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `custom_groups` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);
    }

    /**
     * Liefert alle benutzerdefinierten Gruppen, in denen ein Benutzer Mitglied ist.
     *
     * @return list<CustomGroup>
     */
    public function findGroupsForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT cg.*,
                   (SELECT COUNT(*) FROM `custom_group_members` cgm2 WHERE cgm2.`group_id` = cg.`id`) AS `member_count`
            FROM `custom_groups` cg
            INNER JOIN `custom_group_members` cgm ON cgm.`group_id` = cg.`id`
            WHERE cgm.`user_id` = :user_id
              AND cg.`is_active` = 1
            ORDER BY cg.`name` ASC
        ");
        $stmt->execute([':user_id' => $userId]);

        $groups = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $groups[] = $this->hydrateCustomGroup($row);
        }

        return $groups;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<int> $memberIds
     */
    protected function hydrateCustomGroup(array $row, array $memberIds = []): CustomGroup
    {
        return new CustomGroup(
            id:            (int) $row['id'],
            slug:          (string) $row['slug'],
            name:          (string) $row['name'],
            description:   isset($row['description']) && is_string($row['description']) ? $row['description'] : null,
            isActive:      (bool) ($row['is_active'] ?? true),
            createdAt:     new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:     new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            memberCount:   isset($row['member_count']) ? (int) $row['member_count'] : count($memberIds),
            memberUserIds: $memberIds,
        );
    }
}
