<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveServiceCenterDto;
use App\Enums\ServiceCenterMemberRole;
use App\Enums\ServiceCenterSupportLevel;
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
                   (SELECT COUNT(*) FROM `service_center_users` scu_l WHERE scu_l.`service_center_id` = sc.`id` AND scu_l.`member_role` = 'lead') AS `lead_count`,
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
                   (SELECT COUNT(*) FROM `service_center_users` scu_l WHERE scu_l.`service_center_id` = sc.`id` AND scu_l.`member_role` = 'lead') AS `lead_count`,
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
                   (SELECT COUNT(*) FROM `service_center_users` scu_l WHERE scu_l.`service_center_id` = sc.`id` AND scu_l.`member_role` = 'lead') AS `lead_count`,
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
                   (SELECT COUNT(*) FROM `service_center_users` scu_l WHERE scu_l.`service_center_id` = sc.`id` AND scu_l.`member_role` = 'lead') AS `lead_count`,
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
     * Liefert alle aktiven Service-Center einer bestimmten Support-Ebene (F-127: 1st-Level vs. 2nd-Level).
     *
     * @return list<ServiceCenter>
     */
    public function findAllActiveBySupportLevel(ServiceCenterSupportLevel $level): array
    {
        return array_values(array_filter(
            $this->findAllActive(),
            static fn(ServiceCenter $sc): bool => $sc->supportLevel === $level
        ));
    }

    /**
     * Aktualisiert das Support-Level (`first_level` | `second_level`) eines Service-Centers fehlertolerant (F-127).
     */
    public function updateSupportLevel(int $centerId, ServiceCenterSupportLevel $supportLevel, DateTimeImmutable $nowUtc): void
    {
        if ($centerId <= 0) {
            return;
        }
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `service_centers`
                SET `support_level` = :support_level,
                    `updated_at` = :updated_at
                WHERE `id` = :id
            ");
            $stmt->execute([
                ':support_level' => $supportLevel->value,
                ':updated_at'    => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
                ':id'            => $centerId,
            ]);
        } catch (\Throwable) {
            // Tolerieren falls Minimal-Testschema ohne support_level-Spalte
        }
    }

    /**
     * Liefert alle Service-Center, denen ein bestimmter Benutzer zugeordnet ist
     * (direkt über service_center_users, über custom_groups oder über LDAP-Gruppen).
     *
     * @return list<ServiceCenter>
     */
    public function findCentersForUser(int $userId): array
    {
        // SA-C01: Mitgliedschaften ausschließlich aus expliziten service_center_users-Einträgen
        // (inkl. synchronisierter LDAP-/SCIM-Zuweisungen) und custom_group_members ableiten.
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT sc.*,
                   (SELECT COUNT(*) FROM `service_center_users` scu2 WHERE scu2.`service_center_id` = sc.`id`) AS `assigned_count`,
                   (SELECT COUNT(*) FROM `tickets` t WHERE t.`service_center_id` = sc.`id` AND t.`status` NOT IN ('resolved', 'closed')) AS `open_ticket_count`
            FROM `service_centers` sc
            LEFT JOIN `service_center_users` scu ON scu.`service_center_id` = sc.`id` AND scu.`user_id` = :uid1
            LEFT JOIN `service_center_groups` scg_c ON scg_c.`service_center_id` = sc.`id` AND scg_c.`group_type` = 'custom'
            LEFT JOIN `custom_group_members` cgm ON cgm.`group_id` = scg_c.`custom_group_id` AND cgm.`user_id` = :uid2
            WHERE sc.`is_active` = 1
              AND (
                  scu.`user_id` IS NOT NULL
                  OR cgm.`user_id` IS NOT NULL
              )
            ORDER BY sc.`name` ASC
        ");
        $stmt->execute([
            ':uid1' => $userId,
            ':uid2' => $userId,
        ]);

        $centers = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $centers[] = $this->hydrateServiceCenter($row);
        }

        return $centers;
    }

    /**
     * Prüft, ob ein Benutzer einem bestimmten Service-Center zugeordnet ist
     * (direkt/IdP-synchronisiert über service_center_users oder über benutzerdefinierte Gruppe).
     */
    public function isUserAssignedToCenter(int $centerId, int $userId): bool
    {
        // 1. Direkte (inkl. LDAP-/SCIM-synchronisierte) Zuweisung in service_center_users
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

        return (int) $stmt2->fetchColumn() > 0;
    }

    /**
     * Liefert alle aktiven Service-Center, in denen der Benutzer explizit als Teamleitung (`lead`)
     * geführt ist (direkt/IdP-synchronisiert oder über eine Lead-Custom-Gruppe, F-095 / SA-C01).
     *
     * @return list<ServiceCenter>
     */
    public function findLeadCentersForUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT DISTINCT sc.*,
                   (SELECT COUNT(*) FROM `service_center_users` scu2 WHERE scu2.`service_center_id` = sc.`id`) AS `assigned_count`,
                   (SELECT COUNT(*) FROM `service_center_users` scu_l WHERE scu_l.`service_center_id` = sc.`id` AND scu_l.`member_role` = 'lead') AS `lead_count`,
                   (SELECT COUNT(*) FROM `tickets` t WHERE t.`service_center_id` = sc.`id` AND t.`status` NOT IN ('resolved', 'closed')) AS `open_ticket_count`
            FROM `service_centers` sc
            LEFT JOIN `service_center_users` scu
                ON scu.`service_center_id` = sc.`id`
               AND scu.`user_id` = :uid1
               AND scu.`member_role` = 'lead'
            LEFT JOIN `service_center_groups` scg_c
                ON scg_c.`service_center_id` = sc.`id`
               AND scg_c.`group_type` = 'custom'
               AND scg_c.`member_role` = 'lead'
            LEFT JOIN `custom_group_members` cgm
                ON cgm.`group_id` = scg_c.`custom_group_id`
               AND cgm.`user_id` = :uid2
            WHERE sc.`is_active` = 1
              AND (
                  scu.`user_id` IS NOT NULL
                  OR cgm.`user_id` IS NOT NULL
              )
            ORDER BY sc.`name` ASC
        ");
        $stmt->execute([
            ':uid1' => $userId,
            ':uid2' => $userId,
        ]);

        $centers = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $centers[] = $this->hydrateServiceCenter($row);
        }

        return $centers;
    }

    /**
     * Prüft, ob ein Benutzer in einem konkreten Service-Center als Teamleitung (`lead`)
     * eingetragen ist (direkt/IdP-synchronisiert oder über eine Lead-Custom-Gruppe, F-095 / SA-C01).
     */
    public function isUserLeadOfCenter(int $centerId, int $userId): bool
    {
        if ($centerId <= 0 || $userId <= 0) {
            return false;
        }

        // 1. Direkte (inkl. IdP-synchronisierte) Lead-Zuweisung in service_center_users
        $stmt1 = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `service_center_users`
            WHERE `service_center_id` = :center_id
              AND `user_id` = :user_id
              AND `member_role` = 'lead'
        ");
        $stmt1->execute([
            ':center_id' => $centerId,
            ':user_id'   => $userId,
        ]);
        if ((int) $stmt1->fetchColumn() > 0) {
            return true;
        }

        // 2. Mitgliedschaft in einer als Teamleitung zugewiesenen Custom-Gruppe
        $stmt2 = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `service_center_groups` scg
            INNER JOIN `custom_group_members` cgm ON cgm.`group_id` = scg.`custom_group_id`
            WHERE scg.`service_center_id` = :center_id
              AND scg.`group_type` = 'custom'
              AND scg.`member_role` = 'lead'
              AND cgm.`user_id` = :user_id
        ");
        $stmt2->execute([
            ':center_id' => $centerId,
            ':user_id'   => $userId,
        ]);

        return (int) $stmt2->fetchColumn() > 0;
    }

    /**
     * Liefert direkt als Teamleitung (`member_role = 'lead'`) zugewiesene Benutzer-IDs (F-095).
     *
     * @return list<int>
     */
    public function findDirectLeadUserIds(int $centerId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT `user_id`
            FROM `service_center_users`
            WHERE `service_center_id` = :center_id
              AND `member_role` = 'lead'
            ORDER BY `is_primary` DESC, `user_id` ASC
        ");
        $stmt->execute([':center_id' => $centerId]);

        return array_values(array_unique(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN))));
    }

    /**
     * Liefert direkt als reguläre Bearbeiter (`member_role = 'agent'`) zugewiesene Benutzer-IDs (F-095).
     *
     * @return list<int>
     */
    public function findDirectAgentOnlyUserIds(int $centerId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT `user_id`
            FROM `service_center_users`
            WHERE `service_center_id` = :center_id
              AND `member_role` = 'agent'
            ORDER BY `is_primary` DESC, `user_id` ASC
        ");
        $stmt->execute([':center_id' => $centerId]);

        return array_values(array_unique(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN))));
    }

    /**
     * Liefert alle effektiven Teamlead-Benutzer-IDs eines Service-Centers
     * (direkt als `lead`, über Lead-Custom-Gruppen sowie über Lead-LDAP-Mappings, F-095).
     *
     * @return list<int>
     */
    public function findLeadUserIds(int $centerId): array
    {
        if ($centerId <= 0) {
            return [];
        }

        $directIds = $this->findDirectLeadUserIds($centerId);

        $stmtGroup = $this->pdo->prepare("
            SELECT DISTINCT cgm.`user_id`
            FROM `service_center_groups` scg
            INNER JOIN `custom_group_members` cgm ON cgm.`group_id` = scg.`custom_group_id`
            WHERE scg.`service_center_id` = :center_id
              AND scg.`group_type` = 'custom'
              AND scg.`member_role` = 'lead'
        ");
        $stmtGroup->execute([':center_id' => $centerId]);
        $groupIds = array_map('intval', $stmtGroup->fetchAll(PDO::FETCH_COLUMN));

        return array_values(array_unique(array_merge($directIds, $groupIds)));
    }

    /**
     * Legt eine Benutzer-Mitgliedschaft im Service-Center an oder aktualisiert ihre `member_role` (F-095 / SA-C01).
     * Manuelle Zuweisungen (`source = 'manual'`) behalten ihre Herkunft auch bei späteren IdP-Syncs.
     */
    public function upsertUserMembership(
        int $centerId,
        int $userId,
        ServiceCenterMemberRole $memberRole,
        bool $isPrimary = false,
        string $source = 'manual',
    ): void {
        if ($centerId <= 0 || $userId <= 0) {
            return;
        }
        $cleanSource = in_array($source, ['manual', 'ldap', 'scim', 'irm'], true) ? $source : 'manual';

        $existingRole = false;
        $existingSource = null;
        try {
            $check = $this->pdo->prepare("
                SELECT `member_role`, `source`
                FROM `service_center_users`
                WHERE `service_center_id` = :center_id
                  AND `user_id` = :user_id
            ");
            $check->execute([
                ':center_id' => $centerId,
                ':user_id'   => $userId,
            ]);
            $row = $check->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $existingRole = (string) ($row['member_role'] ?? '');
                $existingSource = isset($row['source']) ? strtolower((string) $row['source']) : null;
            }
        } catch (\Throwable) {
            $check = $this->pdo->prepare("
                SELECT `member_role`
                FROM `service_center_users`
                WHERE `service_center_id` = :center_id
                  AND `user_id` = :user_id
            ");
            $check->execute([
                ':center_id' => $centerId,
                ':user_id'   => $userId,
            ]);
            $existingRole = $check->fetchColumn();
        }

        if ($existingRole !== false) {
            // SA-AUD-M12: Verzeichnis-Sync (ldap/scim) darf manuelle Mitgliedschaften (source='manual') nicht überschreiben
            if ($existingSource === 'manual' && in_array($cleanSource, ['ldap', 'scim'], true)) {
                return;
            }
            if ((string) $existingRole !== $memberRole->value) {
                $upd = $this->pdo->prepare("
                    UPDATE `service_center_users`
                    SET `member_role` = :member_role
                    WHERE `service_center_id` = :center_id
                      AND `user_id` = :user_id
                ");
                $upd->execute([
                    ':member_role' => $memberRole->value,
                    ':center_id'   => $centerId,
                    ':user_id'     => $userId,
                ]);
            }
            return;
        }

        try {
            $ins = $this->pdo->prepare("
                INSERT INTO `service_center_users` (`service_center_id`, `user_id`, `is_primary`, `member_role`, `source`)
                VALUES (:center_id, :user_id, :is_primary, :member_role, :source)
            ");
            $ins->execute([
                ':center_id'   => $centerId,
                ':user_id'     => $userId,
                ':is_primary'  => $isPrimary ? 1 : 0,
                ':member_role' => $memberRole->value,
                ':source'      => $cleanSource,
            ]);
        } catch (\Throwable) {
            // Abwärtskompatibler Fallback für isolierte Test-Schemas ohne Migration 098 (`source`)
            $ins = $this->pdo->prepare("
                INSERT INTO `service_center_users` (`service_center_id`, `user_id`, `is_primary`, `member_role`)
                VALUES (:center_id, :user_id, :is_primary, :member_role)
            ");
            $ins->execute([
                ':center_id'   => $centerId,
                ':user_id'     => $userId,
                ':is_primary'  => $isPrimary ? 1 : 0,
                ':member_role' => $memberRole->value,
            ]);
        }
    }

    /**
     * Entzieht IdP-verwaltete (`ldap` / `scim`) Service-Center-Mitgliedschaften für einen Benutzer,
     * sobald dieser nicht mehr Mitglied der zugehörigen Verzeichnisgruppe ist (SA-C01).
     * Manuelle Zuweisungen (`source = 'manual'`) bleiben unberührt.
     *
     * @param list<int> $keepCenterIds Aktuell weiterhin gültige Service-Center-IDs
     * @param list<int> $managedCenterIds Optionaler Filter auf konfigurierte Ziel-Center des IdP (leer = alle dieser Quelle)
     */
    public function revokeManagedMembershipsNotIn(
        int $userId,
        string $source,
        array $keepCenterIds,
        array $managedCenterIds = [],
    ): int {
        if ($userId <= 0 || !in_array($source, ['ldap', 'scim'], true)) {
            return 0;
        }

        $cleanKeep = array_values(array_unique(array_filter(array_map('intval', $keepCenterIds), static fn(int $id): bool => $id > 0)));
        $cleanManaged = array_values(array_unique(array_filter(array_map('intval', $managedCenterIds), static fn(int $id): bool => $id > 0)));

        $sql = "DELETE FROM `service_center_users` WHERE `user_id` = :user_id AND `source` = :source";
        $params = [
            ':user_id' => $userId,
            ':source'  => $source,
        ];

        if ($cleanManaged !== []) {
            $mPh = [];
            foreach ($cleanManaged as $idx => $scId) {
                $k = ':m_sc_' . $idx;
                $mPh[] = $k;
                $params[$k] = $scId;
            }
            $sql .= ' AND `service_center_id` IN (' . implode(', ', $mPh) . ')';
        }

        if ($cleanKeep !== []) {
            $kPh = [];
            foreach ($cleanKeep as $idx => $scId) {
                $k = ':k_sc_' . $idx;
                $kPh[] = $k;
                $params[$k] = $scId;
            }
            $sql .= ' AND `service_center_id` NOT IN (' . implode(', ', $kPh) . ')';
        }

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount();
        } catch (\Throwable) {
            // In älteren/isolierten Test-Schemas ohne Spalte `source` nicht fehlschlagen
            return 0;
        }
    }

    /**
     * Liefert die direkte Zuordnung aller Service-Center-Rollen für eine Menge von Benutzer-IDs
     * (für kompakte Anzeige in der Benutzerverwaltung, F-095).
     *
     * @param list<int> $userIds
     * @return array<int, list<array{center_id: int, center_name: string, code_prefix: string, member_role: string}>>
     */
    public function findCenterMembershipsForUsers(array $userIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $id): bool => $id > 0)));
        if ($cleanIds === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach ($cleanIds as $idx => $uid) {
            $ph = ':u' . $idx;
            $placeholders[] = $ph;
            $params[$ph] = $uid;
        }

        $inSql = implode(', ', $placeholders);
        $stmt = $this->pdo->prepare("
            SELECT scu.`user_id`, sc.`id` AS `center_id`, sc.`name` AS `center_name`, sc.`code_prefix`, scu.`member_role`
            FROM `service_center_users` scu
            INNER JOIN `service_centers` sc ON sc.`id` = scu.`service_center_id`
            WHERE sc.`is_active` = 1
              AND scu.`user_id` IN ({$inSql})
            ORDER BY sc.`name` ASC
        ");
        $stmt->execute($params);

        $map = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $uid = (int) $row['user_id'];
            $map[$uid][] = [
                'center_id'   => (int) $row['center_id'],
                'center_name' => (string) $row['center_name'],
                'code_prefix' => (string) ($row['code_prefix'] ?? ''),
                'member_role' => (string) ($row['member_role'] ?? 'agent'),
            ];
        }

        return $map;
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
                memberRole:        ServiceCenterMemberRole::tryFrom((string) ($row['member_role'] ?? 'agent')) ?? ServiceCenterMemberRole::AGENT,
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
     * Synchronisiert die zugewiesenen Agents und Teamleads eines Service-Centers (F-095).
     * Vorrangregel: Jeder Eintrag in $leadUserIds wird genau einmal mit member_role = 'lead' gespeichert.
     *
     * @param list<int> $userIds
     * @param list<int> $leadUserIds
     */
    public function syncAgentsForCenter(
        int $centerId,
        array $userIds,
        ?int $primaryUserId = null,
        array $leadUserIds = [],
    ): void {
        $stmtDel = $this->pdo->prepare("DELETE FROM `service_center_users` WHERE `service_center_id` = :center_id");
        $stmtDel->execute([':center_id' => $centerId]);

        $cleanLeads  = array_values(array_unique(array_filter(array_map('intval', $leadUserIds), static fn(int $id): bool => $id > 0)));
        $leadLookup  = array_flip($cleanLeads);
        $cleanAgents = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $id): bool => $id > 0)));
        $allIds      = array_values(array_unique(array_merge($cleanLeads, $cleanAgents)));

        if ($allIds === []) {
            return;
        }

        $stmtIns = $this->pdo->prepare("
            INSERT INTO `service_center_users` (`service_center_id`, `user_id`, `is_primary`, `member_role`)
            VALUES (:center_id, :user_id, :is_primary, :member_role)
        ");

        foreach ($allIds as $uId) {
            $isPrimary  = ($primaryUserId !== null && $uId === $primaryUserId) ? 1 : 0;
            $memberRole = isset($leadLookup[$uId])
                ? ServiceCenterMemberRole::LEAD->value
                : ServiceCenterMemberRole::AGENT->value;
            $stmtIns->execute([
                ':center_id'   => $centerId,
                ':user_id'     => $uId,
                ':is_primary'  => $isPrimary,
                ':member_role' => $memberRole,
            ]);
        }
    }

    /**
     * Synchronisiert zugewiesene Gruppen (benutzerdefinierte Gruppen und LDAP-Gruppen) eines Service-Centers
     * inklusive der SC-Funktion (`agent` | `lead`, F-095).
     *
     * @param list<int> $customGroupIds
     * @param list<string> $ldapGroupNames
     * @param list<int> $leadCustomGroupIds
     * @param list<string> $leadLdapGroupNames
     */
    public function syncGroupsForCenter(
        int $centerId,
        array $customGroupIds,
        array $ldapGroupNames,
        array $leadCustomGroupIds = [],
        array $leadLdapGroupNames = [],
    ): void {
        $stmtDel = $this->pdo->prepare("DELETE FROM `service_center_groups` WHERE `service_center_id` = :center_id");
        $stmtDel->execute([':center_id' => $centerId]);

        $cleanLeadCustomIds = array_values(array_unique(array_filter(array_map('intval', $leadCustomGroupIds), static fn(int $id): bool => $id > 0)));
        $leadCustomLookup   = array_flip($cleanLeadCustomIds);
        $allCustomIds       = array_values(array_unique(array_filter(
            array_map('intval', array_merge($customGroupIds, $cleanLeadCustomIds)),
            static fn(int $id): bool => $id > 0
        )));

        // 1. Benutzerdefinierte Gruppen einfügen
        if ($allCustomIds !== []) {
            $stmtInsCustom = $this->pdo->prepare("
                INSERT INTO `service_center_groups` (`service_center_id`, `group_type`, `custom_group_id`, `ldap_group_name`, `member_role`)
                VALUES (:center_id, 'custom', :custom_group_id, NULL, :member_role)
            ");
            foreach ($allCustomIds as $cgId) {
                $role = isset($leadCustomLookup[$cgId])
                    ? ServiceCenterMemberRole::LEAD->value
                    : ServiceCenterMemberRole::AGENT->value;
                $stmtInsCustom->execute([
                    ':center_id'       => $centerId,
                    ':custom_group_id' => $cgId,
                    ':member_role'     => $role,
                ]);
            }
        }

        // 2. LDAP-Gruppen einfügen
        $cleanLeadLdap = array_values(array_unique(array_filter(array_map('trim', $leadLdapGroupNames))));
        $leadLdapLookup = array_flip(array_map('strtolower', $cleanLeadLdap));
        $allLdapNames   = array_values(array_unique(array_filter(array_map('trim', array_merge($ldapGroupNames, $cleanLeadLdap)))));

        if ($allLdapNames !== []) {
            $stmtInsLdap = $this->pdo->prepare("
                INSERT INTO `service_center_groups` (`service_center_id`, `group_type`, `custom_group_id`, `ldap_group_name`, `member_role`)
                VALUES (:center_id, 'ldap', NULL, :ldap_group_name, :member_role)
            ");
            foreach ($allLdapNames as $lgName) {
                $role = isset($leadLdapLookup[strtolower($lgName)])
                    ? ServiceCenterMemberRole::LEAD->value
                    : ServiceCenterMemberRole::AGENT->value;
                $stmtInsLdap->execute([
                    ':center_id'       => $centerId,
                    ':ldap_group_name' => $lgName,
                    ':member_role'     => $role,
                ]);
            }
        }
    }

    private ?bool $hasAllowCoReqColCache = null;

    private function hasAllowRequesterCoRequestersColumn(): bool
    {
        if ($this->hasAllowCoReqColCache !== null) {
            return $this->hasAllowCoReqColCache;
        }
        try {
            if (strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'sqlite') {
                return $this->hasAllowCoReqColCache = true;
            }
            $stmt = $this->pdo->query("PRAGMA table_info(`service_centers`)");
            if ($stmt === false) {
                return $this->hasAllowCoReqColCache = false;
            }
            while ($col = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if (($col['name'] ?? '') === 'allow_requester_co_requesters') {
                    return $this->hasAllowCoReqColCache = true;
                }
            }
            return $this->hasAllowCoReqColCache = false;
        } catch (\Throwable) {
            return $this->hasAllowCoReqColCache = true;
        }
    }

    public function insert(SaveServiceCenterDto $dto, DateTimeImmutable $nowUtc): int
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        if ($this->hasAllowRequesterCoRequestersColumn()) {
            $stmt = $this->pdo->prepare("
                INSERT INTO `service_centers` (
                    `slug`, `code_prefix`, `name`, `description`, `contact_email`,
                    `default_sla_profile_id`, `is_confidential`, `allow_requester_co_requesters`, `is_active`, `is_csat_enabled`, `ai_enabled`, `created_at`, `updated_at`
                ) VALUES (
                    :slug, :code_prefix, :name, :description, :contact_email,
                    :default_sla_profile_id, :is_confidential, :allow_requester_co_requesters, :is_active, :is_csat_enabled, :ai_enabled, :created_at, :updated_at
                )
            ");

            $stmt->execute([
                ':slug'                          => $dto->slug,
                ':code_prefix'                   => $dto->codePrefix,
                ':name'                          => $dto->name,
                ':description'                   => $dto->description,
                ':contact_email'                 => $dto->contactEmail,
                ':default_sla_profile_id'        => $dto->defaultSlaProfileId,
                ':is_confidential'               => $dto->isConfidential ? 1 : 0,
                ':allow_requester_co_requesters' => $dto->allowRequesterCoRequesters ? 1 : 0,
                ':is_active'                     => $dto->isActive ? 1 : 0,
                ':is_csat_enabled'               => $dto->isCsatEnabled ? 1 : 0,
                ':ai_enabled'                    => $dto->aiEnabled ? 1 : 0,
                ':created_at'                    => $nowStr,
                ':updated_at'                    => $nowStr,
            ]);
        } else {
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
                ':ai_enabled'             => $dto->aiEnabled ? 1 : 0,
                ':created_at'             => $nowStr,
                ':updated_at'             => $nowStr,
            ]);
        }

        $newId = (int) $this->pdo->lastInsertId();
        if ($newId > 0) {
            $this->updateSupportLevel($newId, $dto->supportLevel, $nowUtc);
        }

        return $newId;
    }

    public function update(SaveServiceCenterDto $dto, DateTimeImmutable $nowUtc): void
    {
        if ($dto->id === null) {
            return;
        }

        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        if ($this->hasAllowRequesterCoRequestersColumn()) {
            $stmt = $this->pdo->prepare("
                UPDATE `service_centers`
                SET `slug`                          = :slug,
                    `code_prefix`                   = :code_prefix,
                    `name`                          = :name,
                    `description`                   = :description,
                    `contact_email`                 = :contact_email,
                    `default_sla_profile_id`        = :default_sla_profile_id,
                    `is_confidential`               = :is_confidential,
                    `allow_requester_co_requesters` = :allow_requester_co_requesters,
                    `is_active`                     = :is_active,
                    `is_csat_enabled`               = :is_csat_enabled,
                    `ai_enabled`                    = :ai_enabled,
                    `updated_at`                    = :updated_at
                WHERE `id` = :id
            ");

            $stmt->execute([
                ':id'                            => $dto->id,
                ':slug'                          => $dto->slug,
                ':code_prefix'                   => $dto->codePrefix,
                ':name'                          => $dto->name,
                ':description'                   => $dto->description,
                ':contact_email'                 => $dto->contactEmail,
                ':default_sla_profile_id'        => $dto->defaultSlaProfileId,
                ':is_confidential'               => $dto->isConfidential ? 1 : 0,
                ':allow_requester_co_requesters' => $dto->allowRequesterCoRequesters ? 1 : 0,
                ':is_active'                     => $dto->isActive ? 1 : 0,
                ':is_csat_enabled'               => $dto->isCsatEnabled ? 1 : 0,
                ':ai_enabled'                    => $dto->aiEnabled ? 1 : 0,
                ':updated_at'                    => $nowStr,
            ]);
        } else {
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

        $this->updateSupportLevel($dto->id, $dto->supportLevel, $nowUtc);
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
     * Liefert die direkte Zuweisung eines Benutzers zu einem Service-Center inkl. Rolle und Herkunft (`source`) (F-124).
     *
     * @return ?array{member_role: string, source: string, is_primary: bool}
     */
    public function findUserCenterAssignment(int $centerId, int $userId): ?array
    {
        if ($centerId <= 0 || $userId <= 0) {
            return null;
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT `member_role`, `source`, `is_primary`
                FROM `service_center_users`
                WHERE `service_center_id` = :center_id
                  AND `user_id` = :user_id
                LIMIT 1
            ");
            $stmt->execute([
                ':center_id' => $centerId,
                ':user_id'   => $userId,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            $stmt = $this->pdo->prepare("
                SELECT `member_role`, `is_primary`
                FROM `service_center_users`
                WHERE `service_center_id` = :center_id
                  AND `user_id` = :user_id
                LIMIT 1
            ");
            $stmt->execute([
                ':center_id' => $centerId,
                ':user_id'   => $userId,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        if (!is_array($row)) {
            return null;
        }

        return [
            'member_role' => (string) ($row['member_role'] ?? 'agent'),
            'source'      => (string) ($row['source'] ?? 'manual'),
            'is_primary'  => (bool) ($row['is_primary'] ?? false),
        ];
    }

    /**
     * Aktualisiert ausschließlich die `member_role` einer bestehenden direkten Service-Center-Zuweisung
     * unter Erhalt der ursprünglichen Herkunft (`source`) (F-124).
     */
    public function updateUserCenterMemberRole(int $centerId, int $userId, ServiceCenterMemberRole $memberRole): void
    {
        if ($centerId <= 0 || $userId <= 0) {
            return;
        }

        $stmt = $this->pdo->prepare("
            UPDATE `service_center_users`
            SET `member_role` = :member_role
            WHERE `service_center_id` = :center_id
              AND `user_id` = :user_id
        ");
        $stmt->execute([
            ':member_role' => $memberRole->value,
            ':center_id'   => $centerId,
            ':user_id'     => $userId,
        ]);
    }

    /**
     * Entfernt eine direkte Service-Center-Zuweisung eines Benutzers (optional gefiltert nach Herkunft `source`, F-124).
     */
    public function removeUserCenterMembership(int $centerId, int $userId, ?string $onlySource = null): int
    {
        if ($centerId <= 0 || $userId <= 0) {
            return 0;
        }

        $sql = "DELETE FROM `service_center_users` WHERE `service_center_id` = :center_id AND `user_id` = :user_id";
        $params = [
            ':center_id' => $centerId,
            ':user_id'   => $userId,
        ];

        if ($onlySource !== null && $onlySource !== '') {
            $sql .= " AND `source` = :source";
            $params[':source'] = $onlySource;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount();
    }

    /**
     * Liefert alle direkten Service-Center-Zuweisungen (unabhängig von `source`) für den IRM-Live-Ist-Snapshot (F-124).
     *
     * @return list<array{
     *     user_id: int,
     *     username: string,
     *     email: string,
     *     full_name: string,
     *     user_is_active: bool,
     *     center_id: int,
     *     center_slug: string,
     *     center_name: string,
     *     member_role: string,
     *     source: string
     * }>
     */
    public function findAllDirectAssignmentsForSnapshot(bool $includeInactiveUsers = false): array
    {
        $activeClause = $includeInactiveUsers ? '' : ' AND u.`is_active` = 1';
        try {
            $stmt = $this->pdo->query("
                SELECT scu.`user_id`, u.`username`, u.`email`, u.`first_name`, u.`last_name`, u.`is_active` AS `user_is_active`,
                       sc.`id` AS `center_id`, sc.`slug` AS `center_slug`, sc.`name` AS `center_name`,
                       scu.`member_role`, scu.`source`
                FROM `service_center_users` scu
                INNER JOIN `users` u ON u.`id` = scu.`user_id`
                INNER JOIN `service_centers` sc ON sc.`id` = scu.`service_center_id`
                WHERE u.`is_anonymized` = 0{$activeClause}
                ORDER BY u.`username` ASC, sc.`slug` ASC
            ");
        } catch (\Throwable) {
            $stmt = $this->pdo->query("
                SELECT scu.`user_id`, u.`username`, u.`email`, u.`first_name`, u.`last_name`, u.`is_active` AS `user_is_active`,
                       sc.`id` AS `center_id`, sc.`slug` AS `center_slug`, sc.`name` AS `center_name`,
                       scu.`member_role`
                FROM `service_center_users` scu
                INNER JOIN `users` u ON u.`id` = scu.`user_id`
                INNER JOIN `service_centers` sc ON sc.`id` = scu.`service_center_id`
                WHERE u.`is_anonymized` = 0{$activeClause}
                ORDER BY u.`username` ASC, sc.`slug` ASC
            ");
        }

        $result = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $firstName = trim((string) ($row['first_name'] ?? ''));
            $lastName = trim((string) ($row['last_name'] ?? ''));
            $fullName = trim($firstName . ' ' . $lastName);
            $result[] = [
                'user_id'        => (int) $row['user_id'],
                'username'       => (string) $row['username'],
                'email'          => (string) $row['email'],
                'full_name'      => $fullName !== '' ? $fullName : (string) $row['username'],
                'user_is_active' => (bool) ($row['user_is_active'] ?? true),
                'center_id'      => (int) $row['center_id'],
                'center_slug'    => (string) $row['center_slug'],
                'center_name'    => (string) $row['center_name'],
                'member_role'    => strtolower((string) ($row['member_role'] ?? 'agent')) === 'lead' ? 'lead' : 'agent',
                'source'         => (string) ($row['source'] ?? 'manual'),
            ];
        }

        return $result;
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
            aiEnabled:                   isset($row['ai_enabled']) ? (bool) $row['ai_enabled'] : true,
            leadCount:                   isset($row['lead_count']) ? (int) $row['lead_count'] : 0,
            allowRequesterCoRequesters:  isset($row['allow_requester_co_requesters'])
                ? (bool) $row['allow_requester_co_requesters']
                : !(bool) ($row['is_confidential'] ?? false),
            supportLevel:                isset($row['support_level']) && is_string($row['support_level'])
                ? (ServiceCenterSupportLevel::tryFrom($row['support_level']) ?? ServiceCenterSupportLevel::FIRST_LEVEL)
                : ServiceCenterSupportLevel::FIRST_LEVEL,
        );
    }
}
