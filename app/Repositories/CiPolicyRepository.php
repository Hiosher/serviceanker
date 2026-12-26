<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveCiPolicyRuleDto;
use App\Models\CiPolicyRule;
use App\Models\CiPolicyViolation;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

class CiPolicyRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. REGEL-ABFRAGEN & CRUD (F-043 & F-113)
    // =========================================================================

    /**
     * @return list<CiPolicyRule>
     */
    public function getActiveRules(): array
    {
        $stmt = $this->pdo->query("
            SELECT r.*,
                   (SELECT COUNT(*) FROM `ci_policy_violations` v WHERE v.`rule_id` = r.`id` AND v.`resolved_at` IS NULL) AS `violation_count`
            FROM `ci_policy_rules` r
            WHERE r.`is_active` = 1
            ORDER BY CASE r.`severity` WHEN 'critical' THEN 3 WHEN 'warning' THEN 2 ELSE 1 END DESC, r.`name` ASC
        ");

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = CiPolicyRule::fromDatabaseRow($row);
        }
        return $results;
    }

    /**
     * @return list<CiPolicyRule>
     */
    public function getAllRules(): array
    {
        $stmt = $this->pdo->query("
            SELECT r.*,
                   (SELECT COUNT(*) FROM `ci_policy_violations` v WHERE v.`rule_id` = r.`id` AND v.`resolved_at` IS NULL) AS `violation_count`
            FROM `ci_policy_rules` r
            ORDER BY r.`is_active` DESC, CASE r.`severity` WHEN 'critical' THEN 3 WHEN 'warning' THEN 2 ELSE 1 END DESC, r.`id` ASC
        ");

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = CiPolicyRule::fromDatabaseRow($row);
        }
        return $results;
    }

    public function findRuleById(int $id): ?CiPolicyRule
    {
        $stmt = $this->pdo->prepare("
            SELECT r.*,
                   (SELECT COUNT(*) FROM `ci_policy_violations` v WHERE v.`rule_id` = r.`id` AND v.`resolved_at` IS NULL) AS `violation_count`
            FROM `ci_policy_rules` r
            WHERE r.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? CiPolicyRule::fromDatabaseRow($row) : null;
    }

    public function findRuleByCode(string $code): ?CiPolicyRule
    {
        $stmt = $this->pdo->prepare("
            SELECT r.*,
                   (SELECT COUNT(*) FROM `ci_policy_violations` v WHERE v.`rule_id` = r.`id` AND v.`resolved_at` IS NULL) AS `violation_count`
            FROM `ci_policy_rules` r
            WHERE r.`code` = :code
            LIMIT 1
        ");
        $stmt->execute([':code' => $code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? CiPolicyRule::fromDatabaseRow($row) : null;
    }

    public function insertRule(SaveCiPolicyRuleDto $dto, bool $isSystem = false): int
    {
        $nowStr = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $paramsJson = $dto->parameters !== null && $dto->parameters !== []
            ? json_encode($dto->parameters, JSON_UNESCAPED_UNICODE)
            : null;
        $filterTypesJson = CiPolicyRule::encodeFilterCiTypes($dto->filterCiTypes);

        $stmt = $this->pdo->prepare("
            INSERT INTO `ci_policy_rules` (
                `code`,
                `name`,
                `description`,
                `severity`,
                `filter_ci_type`,
                `filter_ci_status`,
                `rule_type`,
                `parameters`,
                `is_active`,
                `is_system`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :code,
                :name,
                :description,
                :severity,
                :filter_ci_type,
                :filter_ci_status,
                :rule_type,
                :parameters,
                :is_active,
                :is_system,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':code'             => $dto->code,
            ':name'             => $dto->name,
            ':description'      => $dto->description,
            ':severity'         => $dto->severity->value,
            ':filter_ci_type'   => $filterTypesJson,
            ':filter_ci_status' => $dto->filterCiStatus?->value,
            ':rule_type'        => $dto->ruleType->value,
            ':parameters'       => $paramsJson,
            ':is_active'        => $dto->isActive ? 1 : 0,
            ':is_system'        => $isSystem ? 1 : 0,
            ':created_at'       => $nowStr,
            ':updated_at'       => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateRule(SaveCiPolicyRuleDto $dto): bool
    {
        $nowStr = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $paramsJson = $dto->parameters !== null && $dto->parameters !== []
            ? json_encode($dto->parameters, JSON_UNESCAPED_UNICODE)
            : null;
        $filterTypesJson = CiPolicyRule::encodeFilterCiTypes($dto->filterCiTypes);

        $stmt = $this->pdo->prepare("
            UPDATE `ci_policy_rules`
            SET `name`             = :name,
                `description`      = :description,
                `severity`         = :severity,
                `filter_ci_type`   = :filter_ci_type,
                `filter_ci_status` = :filter_ci_status,
                `rule_type`        = :rule_type,
                `parameters`       = :parameters,
                `is_active`        = :is_active,
                `updated_at`       = :updated_at
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'               => $dto->id,
            ':name'             => $dto->name,
            ':description'      => $dto->description,
            ':severity'         => $dto->severity->value,
            ':filter_ci_type'   => $filterTypesJson,
            ':filter_ci_status' => $dto->filterCiStatus?->value,
            ':rule_type'        => $dto->ruleType->value,
            ':parameters'       => $paramsJson,
            ':is_active'        => $dto->isActive ? 1 : 0,
            ':updated_at'       => $nowStr,
        ]);
    }

    public function toggleRule(int $id, bool $isActive): bool
    {
        $nowStr = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ci_policy_rules`
            SET `is_active` = :is_active,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'         => $id,
            ':is_active'  => $isActive ? 1 : 0,
            ':updated_at' => $nowStr,
        ]);
    }

    /**
     * Aktualisiert ausschließlich CI-Typ-Filter und Aktiv-Status (z. B. nach Löschen eines Custom-Gerätetyps).
     *
     * @param list<string> $filterCiTypes
     */
    public function updateRuleFilterTypes(int $id, array $filterCiTypes, bool $isActive): bool
    {
        $nowStr = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ci_policy_rules`
            SET `filter_ci_type` = :filter_ci_type,
                `is_active`      = :is_active,
                `updated_at`     = :updated_at
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'             => $id,
            ':filter_ci_type' => CiPolicyRule::encodeFilterCiTypes($filterCiTypes),
            ':is_active'      => $isActive ? 1 : 0,
            ':updated_at'     => $nowStr,
        ]);
    }

    public function deleteRule(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `ci_policy_rules` WHERE `id` = :id AND `is_system` = 0");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    // =========================================================================
    // 2. VERSTOSS-PERSISTENZ & AUFLÖSUNG
    // =========================================================================

    /**
     * Erfasst oder reaktiviert einen Policy-Verstoß.
     * Gibt true zurück, wenn ein neuer oder wiedereröffneter Verstoß entstanden ist.
     */
    public function recordViolation(int $ruleId, int $ciId, string $message, ?DateTimeImmutable $now = null): bool
    {
        $nowStr = ($now ?? new DateTimeImmutable('now', $this->utc))
            ->setTimezone($this->utc)
            ->format('Y-m-d H:i:s');

        $checkStmt = $this->pdo->prepare("
            SELECT `id`, `resolved_at`
            FROM `ci_policy_violations`
            WHERE `rule_id` = :rule_id AND `ci_id` = :ci_id
            LIMIT 1
        ");
        $checkStmt->execute([
            ':rule_id' => $ruleId,
            ':ci_id'   => $ciId,
        ]);
        $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);

        if (is_array($existing)) {
            $wasResolved = $existing['resolved_at'] !== null;
            if ($wasResolved) {
                $stmt = $this->pdo->prepare("
                    UPDATE `ci_policy_violations`
                    SET `violation_message` = :message,
                        `detected_at` = :detected_at,
                        `resolved_at` = NULL
                    WHERE `id` = :id
                ");
                $stmt->execute([
                    ':message'     => $message,
                    ':detected_at' => $nowStr,
                    ':id'          => (int) $existing['id'],
                ]);
                return true;
            }

            $stmt = $this->pdo->prepare("
                UPDATE `ci_policy_violations`
                SET `violation_message` = :message
                WHERE `id` = :id
            ");
            $stmt->execute([
                ':message' => $message,
                ':id'      => (int) $existing['id'],
            ]);
            return false;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `ci_policy_violations` (`rule_id`, `ci_id`, `violation_message`, `detected_at`, `resolved_at`)
            VALUES (:rule_id, :ci_id, :message, :detected_at, NULL)
        ");
        $stmt->execute([
            ':rule_id'     => $ruleId,
            ':ci_id'       => $ciId,
            ':message'     => $message,
            ':detected_at' => $nowStr,
        ]);

        return true;
    }

    /**
     * Schließt einen offenen Policy-Verstoß. Gibt true zurück, wenn ein offener Verstoß bereinigt wurde.
     */
    public function resolveViolation(int $ruleId, int $ciId, ?DateTimeImmutable $now = null): bool
    {
        $nowStr = ($now ?? new DateTimeImmutable('now', $this->utc))
            ->setTimezone($this->utc)
            ->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `ci_policy_violations`
            SET `resolved_at` = :resolved_at
            WHERE `rule_id` = :rule_id AND `ci_id` = :ci_id AND `resolved_at` IS NULL
        ");
        $stmt->execute([
            ':resolved_at' => $nowStr,
            ':rule_id'     => $ruleId,
            ':ci_id'       => $ciId,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function resolveAllForCi(int $ciId, ?DateTimeImmutable $now = null): int
    {
        $nowStr = ($now ?? new DateTimeImmutable('now', $this->utc))
            ->setTimezone($this->utc)
            ->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `ci_policy_violations`
            SET `resolved_at` = :resolved_at
            WHERE `ci_id` = :ci_id AND `resolved_at` IS NULL
        ");
        $stmt->execute([
            ':resolved_at' => $nowStr,
            ':ci_id'       => $ciId,
        ]);

        return $stmt->rowCount();
    }

    public function resolveAllForRule(int $ruleId, ?DateTimeImmutable $now = null): int
    {
        $nowStr = ($now ?? new DateTimeImmutable('now', $this->utc))
            ->setTimezone($this->utc)
            ->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `ci_policy_violations`
            SET `resolved_at` = :resolved_at
            WHERE `rule_id` = :rule_id AND `resolved_at` IS NULL
        ");
        $stmt->execute([
            ':resolved_at' => $nowStr,
            ':rule_id'     => $ruleId,
        ]);

        return $stmt->rowCount();
    }

    public function resolveViolationsForInactiveRules(?DateTimeImmutable $now = null): int
    {
        $nowStr = ($now ?? new DateTimeImmutable('now', $this->utc))
            ->setTimezone($this->utc)
            ->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `ci_policy_violations`
            SET `resolved_at` = :resolved_at
            WHERE `resolved_at` IS NULL
              AND `rule_id` IN (SELECT `id` FROM `ci_policy_rules` WHERE `is_active` = 0)
        ");
        $stmt->execute([':resolved_at' => $nowStr]);

        return $stmt->rowCount();
    }

    public function clearResolvedViolationsOlderThan(int $days = 30): void
    {
        $days = max(1, $days);
        $cutoff = (new DateTimeImmutable('now', $this->utc))
            ->modify("-{$days} days")
            ->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            DELETE FROM `ci_policy_violations`
            WHERE `resolved_at` IS NOT NULL AND `resolved_at` < :cutoff
        ");
        $stmt->execute([':cutoff' => $cutoff]);
    }

    // =========================================================================
    // 3. DASHBOARD-ABFRAGEN & KPI-AGGREGATIONEN
    // =========================================================================

    /**
     * @return list<CiPolicyViolation>
     */
    public function getViolations(?string $severity = null, ?int $ruleId = null, ?string $ciType = null, ?int $ciId = null): array
    {
        $sql = "
            SELECT v.*,
                   r.`code` AS `rule_code`, r.`name` AS `rule_name`, r.`severity` AS `rule_severity`,
                   ci.`ci_number`, ci.`name` AS `ci_name`, ci.`type` AS `ci_type`
            FROM `ci_policy_violations` v
            INNER JOIN `ci_policy_rules` r ON v.`rule_id` = r.`id`
            INNER JOIN `configuration_items` ci ON v.`ci_id` = ci.`id`
            WHERE v.`resolved_at` IS NULL
              AND r.`is_active` = 1
        ";
        $params = [];
        if ($severity !== null && $severity !== '') {
            $sql .= " AND r.`severity` = :severity";
            $params[':severity'] = $severity;
        }
        if ($ruleId !== null && $ruleId > 0) {
            $sql .= " AND v.`rule_id` = :rule_id";
            $params[':rule_id'] = $ruleId;
        }
        if ($ciType !== null && $ciType !== '') {
            $sql .= " AND ci.`type` = :ci_type";
            $params[':ci_type'] = $ciType;
        }
        if ($ciId !== null && $ciId > 0) {
            $sql .= " AND v.`ci_id` = :ci_id";
            $params[':ci_id'] = $ciId;
        }
        $sql .= " ORDER BY CASE r.`severity` WHEN 'critical' THEN 3 WHEN 'warning' THEN 2 ELSE 1 END DESC, v.`detected_at` DESC, v.`id` DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = CiPolicyViolation::fromDatabaseRow($row);
        }
        return $results;
    }

    public function countOpenViolations(): int
    {
        $stmt = $this->pdo->query("
            SELECT COUNT(*)
            FROM `ci_policy_violations` v
            INNER JOIN `ci_policy_rules` r ON v.`rule_id` = r.`id`
            WHERE v.`resolved_at` IS NULL
              AND r.`is_active` = 1
        ");
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<string, int>
     */
    public function getViolationsGroupedBySeverity(): array
    {
        $stmt = $this->pdo->query("
            SELECT r.`severity`, COUNT(*) AS `cnt`
            FROM `ci_policy_violations` v
            INNER JOIN `ci_policy_rules` r ON v.`rule_id` = r.`id`
            WHERE v.`resolved_at` IS NULL
              AND r.`is_active` = 1
            GROUP BY r.`severity`
        ");

        $stats = ['critical' => 0, 'warning' => 0, 'info' => 0];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $sev = (string) $row['severity'];
            if (array_key_exists($sev, $stats)) {
                $stats[$sev] = (int) $row['cnt'];
            }
        }
        return $stats;
    }

    // =========================================================================
    // 4. SPEZIALISIERTE AUDIT-ABFRAGEN (VERTRÄGE, BASELINES, DRIFTS, OWNER/STELLEN)
    // =========================================================================

    /**
     * Prüft, ob für ein CI ein aktiver Vertrag verknüpft ist.
     * Gibt null zurück, falls die Vertrags-Tabellen in der Datenbank nicht vorhanden sind.
     */
    public function hasActiveContractForCi(int $ciId): ?bool
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM `contract_asset_links` cal
                INNER JOIN `contracts` c ON cal.`contract_id` = c.`id`
                WHERE cal.`ci_item_id` = :ci_id AND c.`status` = 'active'
            ");
            $stmt->execute([':ci_id' => $ciId]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Prüft, ob ein CI Teil mindestens einer genehmigten oder aktiven Configuration Baseline ist.
     */
    public function hasApprovedBaselineForCi(int $ciId): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM `ci_baseline_items` bi
                INNER JOIN `ci_baselines` b ON bi.`baseline_id` = b.`id`
                WHERE bi.`ci_id` = :ci_id
                  AND b.`status` IN ('approved', 'active')
            ");
            $stmt->execute([':ci_id' => $ciId]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Liefert Anzahl und ältesten Zeitstempel offener Drifts (`status = 'detected'`) eines CIs.
     *
     * @return array{count: int, oldest_detected_at: ?DateTimeImmutable}
     */
    public function getOpenDriftSummaryForCi(int $ciId, ?DateTimeImmutable $olderThanCutoff = null): array
    {
        try {
            $sql = "
                SELECT COUNT(*) AS `cnt`, MIN(`detected_at`) AS `oldest_detected_at`
                FROM `ci_drifts`
                WHERE `ci_id` = :ci_id
                  AND `status` = 'detected'
            ";
            $params = [':ci_id' => $ciId];
            if ($olderThanCutoff !== null) {
                $sql .= " AND `detected_at` <= :cutoff";
                $params[':cutoff'] = $olderThanCutoff->setTimezone($this->utc)->format('Y-m-d H:i:s');
            }

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($row)) {
                return ['count' => 0, 'oldest_detected_at' => null];
            }

            $count = (int) ($row['cnt'] ?? 0);
            $oldestRaw = $row['oldest_detected_at'] ?? null;
            $oldest = is_string($oldestRaw) && trim($oldestRaw) !== ''
                ? new DateTimeImmutable($oldestRaw, $this->utc)
                : null;

            return ['count' => $count, 'oldest_detected_at' => $oldest];
        } catch (Throwable) {
            return ['count' => 0, 'oldest_detected_at' => null];
        }
    }

    /**
     * Liefert Aktivstatus und Anzeigenamen eines Benutzerkontos für die Owner-Prüfung.
     *
     * @return array{exists: bool, is_active: bool, full_name: string}
     */
    public function findUserStatusById(int $userId): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT `first_name`, `last_name`, `username`, `is_active`
                FROM `users`
                WHERE `id` = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return ['exists' => false, 'is_active' => false, 'full_name' => '#' . $userId];
            }

            $fullName = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
            if ($fullName === '') {
                $fullName = (string) ($row['username'] ?? ('#' . $userId));
            }

            return [
                'exists'    => true,
                'is_active' => (bool) (int) ($row['is_active'] ?? 0),
                'full_name' => $fullName,
            ];
        } catch (Throwable) {
            return ['exists' => true, 'is_active' => true, 'full_name' => '#' . $userId];
        }
    }

    /**
     * Zählt aktuell aktive Stelleninhaber einer organisatorischen Stelle (portabel ohne CURRENT_DATE).
     */
    public function countActiveHoldersForPosition(int $positionId, string $todayYmd): int
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM `user_positions` up
                INNER JOIN `users` u ON up.`user_id` = u.`id`
                WHERE up.`position_id` = :position_id
                  AND u.`is_active` = 1
                  AND (up.`valid_until` IS NULL OR up.`valid_until` >= :today)
            ");
            $stmt->execute([
                ':position_id' => $positionId,
                ':today'       => $todayYmd,
            ]);
            return (int) $stmt->fetchColumn();
        } catch (Throwable) {
            return 1;
        }
    }
}
