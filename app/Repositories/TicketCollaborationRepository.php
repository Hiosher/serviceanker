<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\TicketCollaborationStatus;
use App\Enums\TicketCollaborationTargetType;
use App\Models\TicketCollaboration;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Kapselt alle Datenbankoperationen für direkte Ticket-Beteiligungen / Zuarbeiten (F-077).
 * Architekturregel 3: Keine Geschäftslogik, keine Transaktionssteuerung; Multi-DBMS-kompatibel.
 */
class TicketCollaborationRepository
{
    private DateTimeZone $utc;

    public function __construct(
        protected PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function insert(
        int $ticketId,
        TicketCollaborationTargetType $targetType,
        ?int $targetUserId,
        ?int $targetCustomGroupId,
        ?string $targetLdapGroupName,
        ?int $targetPositionId,
        ?int $targetServiceCenterId,
        string $requestNote,
        int $requestedByUserId,
        bool $confidentialAcknowledged,
        DateTimeImmutable $nowUtc,
    ): int {
        $ts = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_collaborations` (
                `ticket_id`,
                `target_type`,
                `target_user_id`,
                `target_custom_group_id`,
                `target_ldap_group_name`,
                `target_position_id`,
                `target_service_center_id`,
                `request_note`,
                `status`,
                `requested_by_user_id`,
                `confidential_acknowledged`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :ticket_id,
                :target_type,
                :target_user_id,
                :target_custom_group_id,
                :target_ldap_group_name,
                :target_position_id,
                :target_service_center_id,
                :request_note,
                :status,
                :requested_by_user_id,
                :confidential_acknowledged,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':ticket_id'                 => $ticketId,
            ':target_type'               => $targetType->value,
            ':target_user_id'            => $targetUserId,
            ':target_custom_group_id'    => $targetCustomGroupId,
            ':target_ldap_group_name'    => $targetLdapGroupName,
            ':target_position_id'        => $targetPositionId,
            ':target_service_center_id'  => $targetServiceCenterId,
            ':request_note'              => $requestNote,
            ':status'                    => TicketCollaborationStatus::OPEN->value,
            ':requested_by_user_id'      => $requestedByUserId,
            ':confidential_acknowledged' => $confidentialAcknowledged ? 1 : 0,
            ':created_at'                => $ts,
            ':updated_at'                => $ts,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findById(int $id): ?TicketCollaboration
    {
        $stmt = $this->pdo->prepare($this->baseSelectSql() . " WHERE tc.`id` = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? TicketCollaboration::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<TicketCollaboration>
     */
    public function findByTicketId(int $ticketId, bool $includeRemoved = true): array
    {
        $sql = $this->baseSelectSql() . " WHERE tc.`ticket_id` = :ticket_id";
        if (!$includeRemoved) {
            $sql .= " AND tc.`status` IN ('open', 'completed')";
        }
        $sql .= " ORDER BY tc.`created_at` ASC, tc.`id` ASC";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':ticket_id' => $ticketId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            $result[] = TicketCollaboration::fromDatabaseRow($row);
        }

        return $result;
    }

    public function hasOpenDuplicate(
        int $ticketId,
        TicketCollaborationTargetType $targetType,
        ?int $targetUserId,
        ?int $targetCustomGroupId,
        ?string $targetLdapGroupName,
        ?int $targetPositionId,
        ?int $targetServiceCenterId,
    ): bool {
        $sql = "SELECT COUNT(*) FROM `ticket_collaborations` WHERE `ticket_id` = :ticket_id AND `status` = :status AND `target_type` = :target_type";
        $params = [
            ':ticket_id'   => $ticketId,
            ':status'      => TicketCollaborationStatus::OPEN->value,
            ':target_type' => $targetType->value,
        ];

        switch ($targetType) {
            case TicketCollaborationTargetType::USER:
                $sql .= " AND `target_user_id` = :target_val";
                $params[':target_val'] = $targetUserId;
                break;
            case TicketCollaborationTargetType::CUSTOM_GROUP:
                $sql .= " AND `target_custom_group_id` = :target_val";
                $params[':target_val'] = $targetCustomGroupId;
                break;
            case TicketCollaborationTargetType::LDAP_GROUP:
                $sql .= " AND `target_ldap_group_name` = :target_val";
                $params[':target_val'] = $targetLdapGroupName;
                break;
            case TicketCollaborationTargetType::IRM_POSITION:
                $sql .= " AND `target_position_id` = :target_val";
                $params[':target_val'] = $targetPositionId;
                break;
            case TicketCollaborationTargetType::SERVICE_CENTER:
                $sql .= " AND `target_service_center_id` = :target_val";
                $params[':target_val'] = $targetServiceCenterId;
                break;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function markCompleted(
        int $id,
        int $completedByUserId,
        ?string $completionNote,
        DateTimeImmutable $nowUtc,
    ): void {
        $ts = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_collaborations`
            SET `status` = :status,
                `completed_by_user_id` = :completed_by_user_id,
                `completion_note` = :completion_note,
                `completed_at` = :completed_at,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':status'               => TicketCollaborationStatus::COMPLETED->value,
            ':completed_by_user_id' => $completedByUserId,
            ':completion_note'      => $completionNote,
            ':completed_at'         => $ts,
            ':updated_at'           => $ts,
            ':id'                   => $id,
        ]);
    }

    public function markRemoved(
        int $id,
        int $removedByUserId,
        ?string $removalReason,
        DateTimeImmutable $nowUtc,
    ): void {
        $ts = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_collaborations`
            SET `status` = :status,
                `removed_by_user_id` = :removed_by_user_id,
                `removal_reason` = :removal_reason,
                `removed_at` = :removed_at,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':status'             => TicketCollaborationStatus::REMOVED->value,
            ':removed_by_user_id' => $removedByUserId,
            ':removal_reason'     => $removalReason,
            ':removed_at'         => $ts,
            ':updated_at'         => $ts,
            ':id'                 => $id,
        ]);
    }

    /**
     * Liefert alle eindeutigen Ticket-IDs, zu denen ein Benutzer direkt oder über Gruppe,
     * LDAP-Gruppe, IRM-Stelle oder Service-Center als Zuarbeiter hinzugezogen wurde.
     *
     * @return list<int>
     */
    public function findTicketIdsForUser(int $userId, bool $onlyOpen = false): array
    {
        if ($userId <= 0) {
            return [];
        }

        $statusClause = $onlyOpen
            ? "tc.`status` = 'open'"
            : "tc.`status` IN ('open', 'completed')";

        $ticketIds = [];

        // 1. Direkte Benutzer-Zuweisung
        try {
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT tc.`ticket_id`
                FROM `ticket_collaborations` tc
                WHERE {$statusClause}
                  AND tc.`target_type` = 'user'
                  AND tc.`target_user_id` = :user_id
            ");
            $stmt->execute([':user_id' => $userId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $tid) {
                $ticketIds[(int) $tid] = true;
            }
        } catch (Throwable) {
            // Tabelle noch nicht migriert
            return [];
        }

        // 2. ServiceAnker-Berechtigungsgruppe (custom_groups)
        try {
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT tc.`ticket_id`
                FROM `ticket_collaborations` tc
                INNER JOIN `custom_group_members` cgm ON cgm.`group_id` = tc.`target_custom_group_id`
                WHERE {$statusClause}
                  AND tc.`target_type` = 'custom_group'
                  AND cgm.`user_id` = :user_id
            ");
            $stmt->execute([':user_id' => $userId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $tid) {
                $ticketIds[(int) $tid] = true;
            }
        } catch (Throwable) {
        }

        // 3. LDAP-Gruppe (strikt über gemappte Rollen-ID, analog F-039)
        try {
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT tc.`ticket_id`
                FROM `ticket_collaborations` tc
                INNER JOIN `ldap_group_mappings` lgm ON lgm.`group_name` = tc.`target_ldap_group_name`
                INNER JOIN `users` u ON u.`id` = :user_id AND u.`role_id` = lgm.`target_role_id`
                WHERE {$statusClause}
                  AND tc.`target_type` = 'ldap_group'
            ");
            $stmt->execute([':user_id' => $userId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $tid) {
                $ticketIds[(int) $tid] = true;
            }
        } catch (Throwable) {
        }

        // 4. Organisatorische Stelle / IRM-Stelle (aktive Besetzung)
        try {
            $today = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d');
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT tc.`ticket_id`
                FROM `ticket_collaborations` tc
                INNER JOIN `user_positions` up ON up.`position_id` = tc.`target_position_id`
                WHERE {$statusClause}
                  AND tc.`target_type` = 'irm_position'
                  AND up.`user_id` = :user_id
                  AND (up.`valid_from` IS NULL OR up.`valid_from` <= :today1)
                  AND (up.`valid_until` IS NULL OR up.`valid_until` >= :today2)
            ");
            $stmt->execute([
                ':user_id' => $userId,
                ':today1'  => $today,
                ':today2'  => $today,
            ]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $tid) {
                $ticketIds[(int) $tid] = true;
            }
        } catch (Throwable) {
        }

        // 5. Service-Center (direkte SC-Mitglieder & SC-Custom-Gruppen & SC-LDAP-Mappings)
        try {
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT tc.`ticket_id`
                FROM `ticket_collaborations` tc
                INNER JOIN `service_center_users` scu ON scu.`service_center_id` = tc.`target_service_center_id`
                WHERE {$statusClause}
                  AND tc.`target_type` = 'service_center'
                  AND scu.`user_id` = :user_id
            ");
            $stmt->execute([':user_id' => $userId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $tid) {
                $ticketIds[(int) $tid] = true;
            }
        } catch (Throwable) {
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT tc.`ticket_id`
                FROM `ticket_collaborations` tc
                INNER JOIN `service_center_groups` scg ON scg.`service_center_id` = tc.`target_service_center_id` AND scg.`group_type` = 'custom'
                INNER JOIN `custom_group_members` cgm ON cgm.`group_id` = scg.`custom_group_id`
                WHERE {$statusClause}
                  AND tc.`target_type` = 'service_center'
                  AND cgm.`user_id` = :user_id
            ");
            $stmt->execute([':user_id' => $userId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $tid) {
                $ticketIds[(int) $tid] = true;
            }
        } catch (Throwable) {
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT tc.`ticket_id`
                FROM `ticket_collaborations` tc
                INNER JOIN `ldap_group_mappings` lgm ON lgm.`target_service_center_id` = tc.`target_service_center_id`
                INNER JOIN `users` u ON u.`id` = :user_id AND u.`role_id` = lgm.`target_role_id`
                WHERE {$statusClause}
                  AND tc.`target_type` = 'service_center'
            ");
            $stmt->execute([':user_id' => $userId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $tid) {
                $ticketIds[(int) $tid] = true;
            }
        } catch (Throwable) {
        }

        return array_map('intval', array_keys($ticketIds));
    }

    private function baseSelectSql(): string
    {
        return "
            SELECT tc.*,
                   tu.`first_name` AS `target_first_name`,
                   tu.`last_name` AS `target_last_name`,
                   cg.`name` AS `target_custom_group_name`,
                   pos.`name` AS `target_position_name`,
                   sc.`name` AS `target_service_center_name`,
                   ru.`first_name` AS `req_first_name`,
                   ru.`last_name` AS `req_last_name`,
                   cu.`first_name` AS `comp_first_name`,
                   cu.`last_name` AS `comp_last_name`,
                   rmu.`first_name` AS `rem_first_name`,
                   rmu.`last_name` AS `rem_last_name`
            FROM `ticket_collaborations` tc
            LEFT JOIN `users` tu ON tc.`target_user_id` = tu.`id`
            LEFT JOIN `custom_groups` cg ON tc.`target_custom_group_id` = cg.`id`
            LEFT JOIN `org_positions` pos ON tc.`target_position_id` = pos.`id`
            LEFT JOIN `service_centers` sc ON tc.`target_service_center_id` = sc.`id`
            LEFT JOIN `users` ru ON tc.`requested_by_user_id` = ru.`id`
            LEFT JOIN `users` cu ON tc.`completed_by_user_id` = cu.`id`
            LEFT JOIN `users` rmu ON tc.`removed_by_user_id` = rmu.`id`
        ";
    }
}
