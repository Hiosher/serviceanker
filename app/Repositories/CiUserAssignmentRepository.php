<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\CiUserAssignment;
use DateTimeImmutable;
use PDO;

/**
 * Reine PDO-Persistenz für die persönliche Geräte-Ausgabehistorie (`ci_user_assignments`, F-126).
 */
class CiUserAssignmentRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    public function findActiveByCiId(int $ciId): ?CiUserAssignment
    {
        if ($ciId <= 0) {
            return null;
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT
                    a.*,
                    u.`first_name` AS `user_first_name`,
                    u.`last_name` AS `user_last_name`,
                    u.`email` AS `user_email`,
                    u.`department` AS `user_department`,
                    u.`is_active` AS `user_is_active`,
                    u.`is_anonymized` AS `user_is_anonymized`,
                    ab.`first_name` AS `assigned_by_first_name`,
                    ab.`last_name` AS `assigned_by_last_name`,
                    ub.`first_name` AS `unassigned_by_first_name`,
                    ub.`last_name` AS `unassigned_by_last_name`
                FROM `ci_user_assignments` a
                LEFT JOIN `users` u ON a.`user_id` = u.`id`
                LEFT JOIN `users` ab ON a.`assigned_by_user_id` = ab.`id`
                LEFT JOIN `users` ub ON a.`unassigned_by_user_id` = ub.`id`
                WHERE a.`ci_id` = :ci_id
                  AND a.`unassigned_at` IS NULL
                ORDER BY a.`assigned_at` DESC, a.`id` DESC
                LIMIT 1
            ");
            $stmt->execute([':ci_id' => $ciId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return is_array($row) ? CiUserAssignment::fromDatabaseRow($row) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Liefert die chronologische Ausgabehistorie eines CIs (neueste Einträge zuerst).
     *
     * @return list<CiUserAssignment>
     */
    public function findHistoryByCiId(int $ciId, int $limit = 10, int $offset = 0): array
    {
        if ($ciId <= 0) {
            return [];
        }

        $safeLimit = max(1, min(500, $limit));
        $safeOffset = max(0, $offset);

        try {
            $stmt = $this->pdo->prepare("
                SELECT
                    a.*,
                    u.`first_name` AS `user_first_name`,
                    u.`last_name` AS `user_last_name`,
                    u.`email` AS `user_email`,
                    u.`department` AS `user_department`,
                    u.`is_active` AS `user_is_active`,
                    u.`is_anonymized` AS `user_is_anonymized`,
                    ab.`first_name` AS `assigned_by_first_name`,
                    ab.`last_name` AS `assigned_by_last_name`,
                    ub.`first_name` AS `unassigned_by_first_name`,
                    ub.`last_name` AS `unassigned_by_last_name`
                FROM `ci_user_assignments` a
                LEFT JOIN `users` u ON a.`user_id` = u.`id`
                LEFT JOIN `users` ab ON a.`assigned_by_user_id` = ab.`id`
                LEFT JOIN `users` ub ON a.`unassigned_by_user_id` = ub.`id`
                WHERE a.`ci_id` = :ci_id
                ORDER BY a.`assigned_at` DESC, a.`id` DESC
                LIMIT {$safeLimit} OFFSET {$safeOffset}
            ");
            $stmt->execute([':ci_id' => $ciId]);

            $items = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $items[] = CiUserAssignment::fromDatabaseRow($row);
            }
            return $items;
        } catch (\Throwable) {
            return [];
        }
    }

    public function countHistoryByCiId(int $ciId): int
    {
        if ($ciId <= 0) {
            return 0;
        }
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `ci_user_assignments` WHERE `ci_id` = :ci_id");
            $stmt->execute([':ci_id' => $ciId]);
            return (int) $stmt->fetchColumn();
        } catch (\Throwable) {
            return 0;
        }
    }

    public function insertAssignment(
        int $ciId,
        int $userId,
        string $userDisplayNameSnapshot,
        ?int $assignedByUserId,
        ?string $assignNote,
        DateTimeImmutable $nowUtc,
    ): int {
        $ts = $nowUtc->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            INSERT INTO `ci_user_assignments`
                (`ci_id`, `user_id`, `user_display_name_snapshot`, `assigned_at`, `unassigned_at`, `assigned_by_user_id`, `unassigned_by_user_id`, `assign_note`, `return_note`, `created_at`, `updated_at`)
            VALUES
                (:ci_id, :user_id, :snapshot, :assigned_at, NULL, :assigned_by, NULL, :assign_note, NULL, :created_at, :updated_at)
        ");
        $stmt->execute([
            ':ci_id'       => $ciId,
            ':user_id'     => $userId,
            ':snapshot'    => self::truncate(trim($userDisplayNameSnapshot), 200),
            ':assigned_at' => $ts,
            ':assigned_by' => $assignedByUserId !== null && $assignedByUserId > 0 ? $assignedByUserId : null,
            ':assign_note' => $assignNote !== null && trim($assignNote) !== '' ? self::truncate(trim($assignNote), 500) : null,
            ':created_at'  => $ts,
            ':updated_at'  => $ts,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Schließt alle noch offenen Zuweisungen eines CIs atomar.
     */
    public function closeActiveByCiId(
        int $ciId,
        ?int $unassignedByUserId,
        ?string $returnNote,
        DateTimeImmutable $nowUtc,
    ): int {
        $ts = $nowUtc->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ci_user_assignments`
            SET `unassigned_at` = :unassigned_at,
                `unassigned_by_user_id` = :unassigned_by,
                `return_note` = :return_note,
                `updated_at` = :updated_at
            WHERE `ci_id` = :ci_id
              AND `unassigned_at` IS NULL
        ");
        $stmt->execute([
            ':unassigned_at' => $ts,
            ':unassigned_by' => $unassignedByUserId !== null && $unassignedByUserId > 0 ? $unassignedByUserId : null,
            ':return_note'   => $returnNote !== null && trim($returnNote) !== '' ? self::truncate(trim($returnNote), 500) : null,
            ':updated_at'    => $ts,
            ':ci_id'         => $ciId,
        ]);

        return $stmt->rowCount();
    }

    /**
     * Liefert die IDs aller aktiven (nicht ausgemusterten) CIs, die einem Benutzer aktuell persönlich zugewiesen sind,
     * zusammen mit dem zugehörigen Zuweisungszeitpunkt.
     *
     * @return array<int, DateTimeImmutable> Map `ci_id => assigned_at`
     */
    public function findActiveAssignedAtMapForUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT `ci_id`, `assigned_at`
                FROM `ci_user_assignments`
                WHERE `user_id` = :user_id
                  AND `unassigned_at` IS NULL
                ORDER BY `assigned_at` DESC
            ");
            $stmt->execute([':user_id' => $userId]);
            $map = [];
            $utc = new \DateTimeZone('UTC');
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $cid = (int) $row['ci_id'];
                if (!isset($map[$cid]) && !empty($row['assigned_at'])) {
                    $map[$cid] = new DateTimeImmutable((string) $row['assigned_at'], $utc);
                }
            }
            return $map;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Schließt alle noch offenen Zuweisungen eines Benutzers (z. B. bei DSGVO-Anonymisierung oder expliziter Sammel-Rücknahme).
     */
    public function closeAllActiveForUser(
        int $userId,
        ?int $unassignedByUserId,
        ?string $returnNote,
        DateTimeImmutable $nowUtc,
    ): int {
        if ($userId <= 0) {
            return 0;
        }
        try {
            $ts = $nowUtc->format('Y-m-d H:i:s');
            $stmt = $this->pdo->prepare("
                UPDATE `ci_user_assignments`
                SET `unassigned_at` = :unassigned_at,
                    `unassigned_by_user_id` = :unassigned_by,
                    `return_note` = :return_note,
                    `updated_at` = :updated_at
                WHERE `user_id` = :user_id
                  AND `unassigned_at` IS NULL
            ");
            $stmt->execute([
                ':unassigned_at' => $ts,
                ':unassigned_by' => $unassignedByUserId !== null && $unassignedByUserId > 0 ? $unassignedByUserId : null,
                ':return_note'   => $returnNote !== null && trim($returnNote) !== '' ? self::truncate(trim($returnNote), 500) : null,
                ':updated_at'    => $ts,
                ':user_id'       => $userId,
            ]);
            return $stmt->rowCount();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * DSGVO-Pseudonymisierung: Ersetzt Klarnamen-Snapshots für einen anonymisierten Benutzer.
     */
    public function anonymizeUserSnapshots(int $userId, string $pseudonym, DateTimeImmutable $nowUtc): void
    {
        if ($userId <= 0) {
            return;
        }
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `ci_user_assignments`
                SET `user_display_name_snapshot` = :pseudonym,
                    `updated_at` = :updated_at
                WHERE `user_id` = :user_id
            ");
            $stmt->execute([
                ':pseudonym'  => self::truncate($pseudonym, 200),
                ':updated_at' => $nowUtc->format('Y-m-d H:i:s'),
                ':user_id'    => $userId,
            ]);
        } catch (\Throwable) {
            // Tolerieren falls Minimal-Testschema ohne ci_user_assignments
        }
    }

    private static function truncate(string $value, int $maxLength): string
    {
        return function_exists('mb_substr') ? mb_substr($value, 0, $maxLength, 'UTF-8') : substr($value, 0, $maxLength);
    }
}
