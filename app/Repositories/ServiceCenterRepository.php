<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveServiceCenterDto;
use App\Models\ServiceCenter;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Kapselt alle Datenbankoperationen für Service-Center und Agent-Zuweisungen (F-002).
 * Architekturregel 3: Enthält keine Geschäftslogik und keine Transaktionssteuerung.
 */
class ServiceCenterRepository
{
    private DateTimeZone $utc;

    public function __construct(
        protected PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function findById(int $id): ?ServiceCenter
    {
        $stmt = $this->pdo->prepare("
            SELECT sc.*,
                   (SELECT COUNT(*) FROM `service_center_users` scu WHERE scu.`service_center_id` = sc.`id`) AS `assigned_count`,
                   (SELECT COUNT(*) FROM `tickets` t WHERE t.`service_center_id` = sc.`id` AND t.`status` NOT IN ('resolved', 'closed')) AS `open_ticket_count`
            FROM `service_centers` sc
            WHERE sc.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->hydrateServiceCenter($row) : null;
    }

    public function findBySlug(string $slug): ?ServiceCenter
    {
        $stmt = $this->pdo->prepare("
            SELECT sc.*,
                   (SELECT COUNT(*) FROM `service_center_users` scu WHERE scu.`service_center_id` = sc.`id`) AS `assigned_count`,
                   (SELECT COUNT(*) FROM `tickets` t WHERE t.`service_center_id` = sc.`id` AND t.`status` NOT IN ('resolved', 'closed')) AS `open_ticket_count`
            FROM `service_centers` sc
            WHERE sc.`slug` = :slug
            LIMIT 1
        ");
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->hydrateServiceCenter($row) : null;
    }

    /**
     * @return list<ServiceCenter>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT sc.*,
                   (SELECT COUNT(*) FROM `service_center_users` scu WHERE scu.`service_center_id` = sc.`id`) AS `assigned_count`,
                   (SELECT COUNT(*) FROM `tickets` t WHERE t.`service_center_id` = sc.`id` AND t.`status` NOT IN ('resolved', 'closed')) AS `open_ticket_count`
            FROM `service_centers` sc
            ORDER BY sc.`id` ASC
        ");

        $centers = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $centers[] = $this->hydrateServiceCenter($row);
        }

        return $centers;
    }

    /**
     * @return list<ServiceCenter>
     */
    public function findAllActive(): array
    {
        $stmt = $this->pdo->query("
            SELECT sc.*,
                   (SELECT COUNT(*) FROM `service_center_users` scu WHERE scu.`service_center_id` = sc.`id`) AS `assigned_count`,
                   (SELECT COUNT(*) FROM `tickets` t WHERE t.`service_center_id` = sc.`id` AND t.`status` NOT IN ('resolved', 'closed')) AS `open_ticket_count`
            FROM `service_centers` sc
            WHERE sc.`is_active` = 1
            ORDER BY sc.`id` ASC
        ");

        $centers = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $centers[] = $this->hydrateServiceCenter($row);
        }

        return $centers;
    }

    /**
     * Liefert alle Service-Center, denen ein bestimmter Benutzer zugeordnet ist.
     *
     * @return list<ServiceCenter>
     */
    public function findCentersForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT sc.*,
                   (SELECT COUNT(*) FROM `service_center_users` scu2 WHERE scu2.`service_center_id` = sc.`id`) AS `assigned_count`,
                   (SELECT COUNT(*) FROM `tickets` t WHERE t.`service_center_id` = sc.`id` AND t.`status` NOT IN ('resolved', 'closed')) AS `open_ticket_count`
            FROM `service_centers` sc
            INNER JOIN `service_center_users` scu ON scu.`service_center_id` = sc.`id`
            WHERE scu.`user_id` = :user_id
              AND sc.`is_active` = 1
            ORDER BY scu.`is_primary` DESC, sc.`name` ASC
        ");
        $stmt->execute([':user_id' => $userId]);

        $centers = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $centers[] = $this->hydrateServiceCenter($row);
        }

        return $centers;
    }

    /**
     * Prüft, ob ein Benutzer einem bestimmten Service-Center zugeordnet ist.
     */
    public function isUserAssignedToCenter(int $centerId, int $userId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `service_center_users`
            WHERE `service_center_id` = :center_id
              AND `user_id` = :user_id
        ");
        $stmt->execute([
            ':center_id' => $centerId,
            ':user_id'   => $userId,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Liefert alle Benutzer-IDs, die einem bestimmten Service-Center zugeordnet sind.
     *
     * @return list<int>
     */
    public function findAssignedUserIds(int $centerId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT `user_id`
            FROM `service_center_users`
            WHERE `service_center_id` = :center_id
            ORDER BY `is_primary` DESC, `user_id` ASC
        ");
        $stmt->execute([':center_id' => $centerId]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Synchronisiert die zugewiesenen Agents eines Service-Centers.
     *
     * @param list<int> $userIds
     */
    public function syncAgentsForCenter(int $centerId, array $userIds, ?int $primaryUserId = null): void
    {
        $stmtDel = $this->pdo->prepare("DELETE FROM `service_center_users` WHERE `service_center_id` = :center_id");
        $stmtDel->execute([':center_id' => $centerId]);

        if (empty($userIds)) {
            return;
        }

        $stmtIns = $this->pdo->prepare("
            INSERT INTO `service_center_users` (`service_center_id`, `user_id`, `is_primary`)
            VALUES (:center_id, :user_id, :is_primary)
        ");

        $uniqueIds = array_values(array_unique($userIds));
        foreach ($uniqueIds as $uId) {
            $isPrimary = ($primaryUserId !== null && $uId === $primaryUserId) ? 1 : 0;
            $stmtIns->execute([
                ':center_id'  => $centerId,
                ':user_id'    => $uId,
                ':is_primary' => $isPrimary,
            ]);
        }
    }

    public function insert(SaveServiceCenterDto $dto, DateTimeImmutable $nowUtc): int
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `service_centers` (
                `slug`, `code_prefix`, `name`, `description`, `contact_email`,
                `default_sla_profile_id`, `is_confidential`, `is_active`, `is_csat_enabled`, `created_at`, `updated_at`
            ) VALUES (
                :slug, :code_prefix, :name, :description, :contact_email,
                :default_sla_profile_id, :is_confidential, :is_active, :is_csat_enabled, :created_at, :updated_at
            )
        ");

        $stmt->execute([
            ':slug'                   => $dto->slug,
            ':code_prefix'            => $dto->codePrefix,
            ':name'                   => $dto->name,
            ':description'            => $dto->description,
            ':contact_email'          => $dto->contactEmail,
            ':default_sla_profile_id' => $dto->defaultSlaProfileId,
            ':is_confidential'        => $dto->isConfidential ? 1 : 0,
            ':is_active'              => $dto->isActive ? 1 : 0,
            ':is_csat_enabled'        => $dto->isCsatEnabled ? 1 : 0,
            ':created_at'             => $nowStr,
            ':updated_at'             => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(SaveServiceCenterDto $dto, DateTimeImmutable $nowUtc): void
    {
        if ($dto->id === null) {
            return;
        }

        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `service_centers`
            SET `slug`                   = :slug,
                `code_prefix`            = :code_prefix,
                `name`                   = :name,
                `description`            = :description,
                `contact_email`          = :contact_email,
                `default_sla_profile_id` = :default_sla_profile_id,
                `is_confidential`        = :is_confidential,
                `is_active`              = :is_active,
                `is_csat_enabled`        = :is_csat_enabled,
                `updated_at`             = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'                     => $dto->id,
            ':slug'                   => $dto->slug,
            ':code_prefix'            => $dto->codePrefix,
            ':name'                   => $dto->name,
            ':description'            => $dto->description,
            ':contact_email'          => $dto->contactEmail,
            ':default_sla_profile_id' => $dto->defaultSlaProfileId,
            ':is_confidential'        => $dto->isConfidential ? 1 : 0,
            ':is_active'              => $dto->isActive ? 1 : 0,
            ':is_csat_enabled'        => $dto->isCsatEnabled ? 1 : 0,
            ':updated_at'             => $nowStr,
        ]);
    }

    public function getTicketCountForCenter(int $centerId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `tickets` WHERE `service_center_id` = :id");
        $stmt->execute([':id' => $centerId]);

        return (int) $stmt->fetchColumn();
    }

    public function getOpenTicketCountForCenter(int $centerId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `tickets`
            WHERE `service_center_id` = :id
              AND `status` NOT IN ('resolved', 'closed')
        ");
        $stmt->execute([':id' => $centerId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function hydrateServiceCenter(array $row): ServiceCenter
    {
        return new ServiceCenter(
            id:                  (int) $row['id'],
            slug:                (string) $row['slug'],
            codePrefix:          (string) ($row['code_prefix'] ?? 'IT'),
            name:                (string) $row['name'],
            description:         isset($row['description']) && is_string($row['description']) ? $row['description'] : null,
            contactEmail:        isset($row['contact_email']) && is_string($row['contact_email']) ? $row['contact_email'] : null,
            defaultSlaProfileId: isset($row['default_sla_profile_id']) ? (int) $row['default_sla_profile_id'] : null,
            isConfidential:      (bool) ($row['is_confidential'] ?? false),
            isActive:            (bool) ($row['is_active'] ?? true),
            createdAt:           new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:           new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            assignedAgentCount:  isset($row['assigned_count']) ? (int) $row['assigned_count'] : 0,
            openTicketCount:     isset($row['open_ticket_count']) ? (int) $row['open_ticket_count'] : 0,
            isCsatEnabled:       (bool) ($row['is_csat_enabled'] ?? false),
        );
    }
}
