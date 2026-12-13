<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveServiceCenterDto;
use App\Models\CustomGroup;
use App\Models\ServiceCenter;
use App\Models\ServiceCenterGroup;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Kapselt alle Datenbankoperationen für Service-Center, Agent- und Gruppenzuweisungen (F-002 ESM).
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
            ORDER BY sc.`is_active` DESC, sc.`id` ASC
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
     * Liefert alle Service-Center, denen ein bestimmter Benutzer zugeordnet ist
     * (direkt über service_center_users, über custom_groups oder über LDAP-Gruppen).
     *
     * @return list<ServiceCenter>
     */
    public function findCentersForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT sc.*,
                   (SELECT COUNT(*) FROM `service_center_users` scu2 WHERE scu2.`service_center_id` = sc.`id`) AS `assigned_count`,
                   (SELECT COUNT(*) FROM `tickets` t WHERE t.`service_center_id` = sc.`id` AND t.`status` NOT IN ('resolved', 'closed')) AS `open_ticket_count`
            FROM `service_centers` sc
            LEFT JOIN `service_center_users` scu ON scu.`service_center_id` = sc.`id` AND scu.`user_id` = :uid1
            LEFT JOIN `service_center_groups` scg_c ON scg_c.`service_center_id` = sc.`id` AND scg_c.`group_type` = 'custom'
            LEFT JOIN `custom_group_members` cgm ON cgm.`group_id` = scg_c.`custom_group_id` AND cgm.`user_id` = :uid2
            LEFT JOIN `service_center_groups` scg_l ON scg_l.`service_center_id` = sc.`id` AND scg_l.`group_type` = 'ldap'
            LEFT JOIN `ldap_group_mappings` lgm ON (lgm.`target_service_center_id` = sc.`id` OR lgm.`group_name` = scg_l.`ldap_group_name`)
            LEFT JOIN `users` u ON u.`id` = :uid3 AND (u.`role_id` = lgm.`target_role_id` OR (u.`auth_source` = 'ldap' AND lgm.`id` IS NOT NULL))
            WHERE sc.`is_active` = 1
              AND (
                  scu.`user_id` IS NOT NULL
                  OR cgm.`user_id` IS NOT NULL
                  OR (u.`id` IS NOT NULL AND lgm.`target_service_center_id` = sc.`id`)
              )
            ORDER BY sc.`name` ASC
        ");
        $stmt->execute([
            ':uid1' => $userId,
            ':uid2' => $userId,
            ':uid3' => $userId,
        ]);

        $centers = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $centers[] = $this->hydrateServiceCenter($row);
        }

        return $centers;
    }

    /**
     * Prüft, ob ein Benutzer einem bestimmten Service-Center zugeordnet ist
     * (direkt, über benutzerdefinierte Gruppe oder über LDAP-Gruppe).
     */
    public function isUserAssignedToCenter(int $centerId, int $userId): bool
    {
        // 1. Direkte Zuweisung in service_center_users
        $stmt1 = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `service_center_users`
            WHERE `service_center_id` = :center_id
              AND `user_id` = :user_id
        ");
        $stmt1->execute([
            ':center_id' => $centerId,
            ':user_id'   => $userId,
        ]);
        if ((int) $stmt1->fetchColumn() > 0) {
            return true;
        }

        // 2. Mitgliedschaft in einer zugewiesenen benutzerdefinierten Gruppe
        $stmt2 = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `service_center_groups` scg
            INNER JOIN `custom_group_members` cgm ON cgm.`group_id` = scg.`custom_group_id`
            WHERE scg.`service_center_id` = :center_id
              AND scg.`group_type` = 'custom'
              AND cgm.`user_id` = :user_id
        ");
        $stmt2->execute([
            ':center_id' => $centerId,
            ':user_id'   => $userId,
        ]);
        if ((int) $stmt2->fetchColumn() > 0) {
            return true;
        }

        // 3. LDAP-Gruppen-Zuweisung über ldap_group_mappings oder service_center_groups
        $stmt3 = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `ldap_group_mappings` lgm
            INNER JOIN `users` u ON u.`id` = :user_id
            WHERE lgm.`target_service_center_id` = :center_id
              AND (u.`role_id` = lgm.`target_role_id` OR u.`auth_source` = 'ldap')
        ");
        $stmt3->execute([
            ':center_id' => $centerId,
            ':user_id'   => $userId,
        ]);

        return (int) $stmt3->fetchColumn() > 0;
    }

    /**
     * Liefert ausschließlich direkt zugewiesene Benutzer-IDs aus `service_center_users`
     * (ohne indirekte Mitgliedschaften über Gruppen, F-080).
     *
     * @return list<int>
     */
    public function findDirectAssignedUserIds(int $centerId): array
    {
        $stmtDirect = $this->pdo->prepare("
            SELECT `user_id`
            FROM `service_center_users`
            WHERE `service_center_id` = :center_id
            ORDER BY `is_primary` DESC, `user_id` ASC
        ");
        $stmtDirect->execute([':center_id' => $centerId]);

        return array_values(array_unique(array_map('intval', $stmtDirect->fetchAll(PDO::FETCH_COLUMN))));
    }

    /**
     * Liefert alle Benutzer-IDs, die einem bestimmten Service-Center zugeordnet sind
     * (sowohl direkt als auch über zugewiesene benutzerdefinierte Gruppen).
     *
     * @return list<int>
     */
    public function findAssignedUserIds(int $centerId): array
    {
        $directIds = $this->findDirectAssignedUserIds($centerId);

        // 2. Mitglieder aus zugewiesenen benutzerdefinierten Gruppen
        $stmtGroup = $this->pdo->prepare("
            SELECT DISTINCT cgm.`user_id`
            FROM `service_center_groups` scg
            INNER JOIN `custom_group_members` cgm ON cgm.`group_id` = scg.`custom_group_id`
            WHERE scg.`service_center_id` = :center_id
              AND scg.`group_type` = 'custom'
        ");
        $stmtGroup->execute([':center_id' => $centerId]);
        $groupIds = array_map('intval', $stmtGroup->fetchAll(PDO::FETCH_COLUMN));

        return array_values(array_unique(array_merge($directIds, $groupIds)));
    }

    /**
     * Liefert alle dem Service-Center zugewiesenen Gruppen (Custom & LDAP).
     *
     * @return list<ServiceCenterGroup>
     */
    public function findAssignedGroups(int $centerId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT scg.*,
                   cg.`name` AS `custom_group_name`,
                   (SELECT COUNT(*) FROM `custom_group_members` cgm WHERE cgm.`group_id` = scg.`custom_group_id`) AS `member_count`
            FROM `service_center_groups` scg
            LEFT JOIN `custom_groups` cg ON cg.`id` = scg.`custom_group_id`
            WHERE scg.`service_center_id` = :center_id
            ORDER BY scg.`group_type` ASC, scg.`id` ASC
        ");
        $stmt->execute([':center_id' => $centerId]);

        $groups = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $groups[] = new ServiceCenterGroup(
                id:                (int) $row['id'],
                serviceCenterId:   (int) $row['service_center_id'],
                groupType:         (string) $row['group_type'],
                customGroupId:     isset($row['custom_group_id']) ? (int) $row['custom_group_id'] : null,
                customGroupName:   isset($row['custom_group_name']) ? (string) $row['custom_group_name'] : null,
                ldapGroupName:     isset($row['ldap_group_name']) ? (string) $row['ldap_group_name'] : null,
                ldapGroupDn:       isset($row['ldap_group_dn']) ? (string) $row['ldap_group_dn'] : null,
                assignedAt:        isset($row['assigned_at']) ? new DateTimeImmutable((string) $row['assigned_at'], $this->utc) : null,
                memberCount:       isset($row['member_count']) ? (int) $row['member_count'] : 0,
            );
        }

        return $groups;
    }

    /**
     * Liefert alle dem Service-Center zugewiesenen benutzerdefinierten Gruppen als CustomGroup-Models.
     *
     * @return list<CustomGroup>
     */
    public function findAssignedCustomGroups(int $centerId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT cg.*,
                   (SELECT COUNT(*) FROM `custom_group_members` cgm WHERE cgm.`group_id` = cg.`id`) AS `member_count`
            FROM `custom_groups` cg
            INNER JOIN `service_center_groups` scg ON scg.`custom_group_id` = cg.`id`
            WHERE scg.`service_center_id` = :center_id
              AND scg.`group_type` = 'custom'
            ORDER BY cg.`name` ASC
        ");
        $stmt->execute([':center_id' => $centerId]);

        $groups = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $groups[] = new CustomGroup(
                id:          (int) $row['id'],
                slug:        (string) $row['slug'],
                name:        (string) $row['name'],
                description: isset($row['description']) && is_string($row['description']) ? $row['description'] : null,
                isActive:    (bool) ($row['is_active'] ?? true),
                createdAt:   new DateTimeImmutable((string) $row['created_at'], $this->utc),
                updatedAt:   new DateTimeImmutable((string) $row['updated_at'], $this->utc),
                memberCount: isset($row['member_count']) ? (int) $row['member_count'] : 0,
            );
        }

        return $groups;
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

        $uniqueIds = array_values(array_unique(array_map('intval', $userIds)));
        foreach ($uniqueIds as $uId) {
            $isPrimary = ($primaryUserId !== null && $uId === $primaryUserId) ? 1 : 0;
            $stmtIns->execute([
                ':center_id'  => $centerId,
                ':user_id'    => $uId,
                ':is_primary' => $isPrimary,
            ]);
        }
    }

    /**
     * Synchronisiert zugewiesene Gruppen (benutzerdefinierte Gruppen und LDAP-Gruppen) eines Service-Centers.
     *
     * @param list<int> $customGroupIds
     * @param list<string> $ldapGroupNames
     */
    public function syncGroupsForCenter(int $centerId, array $customGroupIds, array $ldapGroupNames): void
    {
        $stmtDel = $this->pdo->prepare("DELETE FROM `service_center_groups` WHERE `service_center_id` = :center_id");
        $stmtDel->execute([':center_id' => $centerId]);

        // 1. Benutzerdefinierte Gruppen einfügen
        if (!empty($customGroupIds)) {
            $stmtInsCustom = $this->pdo->prepare("
                INSERT INTO `service_center_groups` (`service_center_id`, `group_type`, `custom_group_id`, `ldap_group_name`)
                VALUES (:center_id, 'custom', :custom_group_id, NULL)
            ");
            $uniqueCustomIds = array_values(array_unique(array_map('intval', $customGroupIds)));
            foreach ($uniqueCustomIds as $cgId) {
                if ($cgId > 0) {
                    $stmtInsCustom->execute([
                        ':center_id'        => $centerId,
                        ':custom_group_id'  => $cgId,
                    ]);
                }
            }
        }

        // 2. LDAP-Gruppen einfügen
        if (!empty($ldapGroupNames)) {
            $stmtInsLdap = $this->pdo->prepare("
                INSERT INTO `service_center_groups` (`service_center_id`, `group_type`, `custom_group_id`, `ldap_group_name`)
                VALUES (:center_id, 'ldap', NULL, :ldap_group_name)
            ");
            $uniqueLdapNames = array_values(array_unique(array_filter(array_map('trim', $ldapGroupNames))));
            foreach ($uniqueLdapNames as $lgName) {
                if ($lgName !== '') {
                    $stmtInsLdap->execute([
                        ':center_id'        => $centerId,
                        ':ldap_group_name'  => $lgName,
                    ]);
                }
            }
        }
    }

    public function insert(SaveServiceCenterDto $dto, DateTimeImmutable $nowUtc): int
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `service_centers` (
                `slug`, `code_prefix`, `name`, `description`, `contact_email`,
                `default_sla_profile_id`, `is_confidential`, `is_active`, `is_csat_enabled`, `ai_enabled`, `created_at`, `updated_at`
            ) VALUES (
                :slug, :code_prefix, :name, :description, :contact_email,
                :default_sla_profile_id, :is_confidential, :is_active, :is_csat_enabled, :ai_enabled, :created_at, :updated_at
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
            ':ai_enabled'              => $dto->aiEnabled ? 1 : 0,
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
                `ai_enabled`             = :ai_enabled,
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
            ':ai_enabled'             => $dto->aiEnabled ? 1 : 0,
            ':updated_at'             => $nowStr,
        ]);
    }

    /**
     * Nimmt ein Service-Center außer Betrieb.
     */
    public function decommission(int $id, int $actorUserId, ?string $reason, DateTimeImmutable $nowUtc): void
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `service_centers`
            SET `is_active`                 = 0,
                `decommissioned_at`         = :decommissioned_at,
                `decommissioned_by_user_id` = :decommissioned_by,
                `decommission_reason`       = :reason,
                `updated_at`                = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'                 => $id,
            ':decommissioned_at'  => $nowStr,
            ':decommissioned_by'  => $actorUserId,
            ':reason'             => $reason,
            ':updated_at'         => $nowStr,
        ]);
    }

    /**
     * Reaktiviert ein außer Betrieb genommenes Service-Center.
     */
    public function reactivate(int $id, DateTimeImmutable $nowUtc): void
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `service_centers`
            SET `is_active`                 = 1,
                `decommissioned_at`         = NULL,
                `decommissioned_by_user_id` = NULL,
                `decommission_reason`       = NULL,
                `updated_at`                = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'         => $id,
            ':updated_at' => $nowStr,
        ]);
    }

    /**
     * Zählt die Anzahl aktiver Service-Center im System.
     */
    public function countActive(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM `service_centers` WHERE `is_active` = 1")->fetchColumn();
    }

    /**
     * Überträgt alle offenen Tickets eines Service-Centers an ein Ziel-Center.
     */
    public function reassignOpenTickets(int $sourceCenterId, int $targetCenterId): int
    {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `service_center_id` = :target_id
            WHERE `service_center_id` = :source_id
              AND `status` NOT IN ('resolved', 'closed')
        ");
        $stmt->execute([
            ':target_id' => $targetCenterId,
            ':source_id' => $sourceCenterId,
        ]);

        return $stmt->rowCount();
    }

    /**
     * Aktualisiert Vorlagen im Service-Katalog auf ein anderes Service-Center.
     */
    public function reassignCatalogItems(int $sourceCenterId, int $targetCenterId): int
    {
        $stmt = $this->pdo->prepare("
            UPDATE `service_catalog_items`
            SET `default_service_center_id` = :target_id
            WHERE `default_service_center_id` = :source_id
        ");
        $stmt->execute([
            ':target_id' => $targetCenterId,
            ':source_id' => $sourceCenterId,
        ]);

        return $stmt->rowCount();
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
            id:                     (int) $row['id'],
            slug:                   (string) $row['slug'],
            codePrefix:             (string) ($row['code_prefix'] ?? 'IT'),
            name:                   (string) $row['name'],
            description:            isset($row['description']) && is_string($row['description']) ? $row['description'] : null,
            contactEmail:           isset($row['contact_email']) && is_string($row['contact_email']) ? $row['contact_email'] : null,
            defaultSlaProfileId:    isset($row['default_sla_profile_id']) ? (int) $row['default_sla_profile_id'] : null,
            isConfidential:         (bool) ($row['is_confidential'] ?? false),
            isActive:               (bool) ($row['is_active'] ?? true),
            createdAt:              new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:              new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            assignedAgentCount:     isset($row['assigned_count']) ? (int) $row['assigned_count'] : 0,
            openTicketCount:        isset($row['open_ticket_count']) ? (int) $row['open_ticket_count'] : 0,
            isCsatEnabled:          (bool) ($row['is_csat_enabled'] ?? false),
            decommissionedAt:       !empty($row['decommissioned_at']) ? new DateTimeImmutable((string) $row['decommissioned_at'], $this->utc) : null,
            decommissionedByUserId: !empty($row['decommissioned_by_user_id']) ? (int) $row['decommissioned_by_user_id'] : null,
            decommissionReason:     isset($row['decommission_reason']) && is_string($row['decommission_reason']) ? $row['decommission_reason'] : null,
            aiEnabled:              isset($row['ai_enabled']) ? (bool) $row['ai_enabled'] : true,
        );
    }
}
