<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\CiPolicyRule;
use App\Models\CiPolicyViolation;
use PDO;

class CiPolicyRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    /**
     * @return list<CiPolicyRule>
     */
    public function getActiveRules(): array
    {
        $stmt = $this->pdo->query("
            SELECT r.*,
                   (SELECT COUNT(*) FROM `ci_policy_violations` v WHERE v.rule_id = r.id AND v.resolved_at IS NULL) AS violation_count
            FROM `ci_policy_rules` r
            WHERE r.is_active = 1
            ORDER BY r.severity DESC, r.name ASC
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
                   (SELECT COUNT(*) FROM `ci_policy_violations` v WHERE v.rule_id = r.id AND v.resolved_at IS NULL) AS violation_count
            FROM `ci_policy_rules` r
            ORDER BY r.id ASC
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
                   (SELECT COUNT(*) FROM `ci_policy_violations` v WHERE v.rule_id = r.id AND v.resolved_at IS NULL) AS violation_count
            FROM `ci_policy_rules` r
            WHERE r.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? CiPolicyRule::fromDatabaseRow($row) : null;
    }

    public function recordViolation(int $ruleId, int $ciId, string $message): void
    {
        $nowStr = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `ci_policy_violations`
            WHERE rule_id = :rule_id AND ci_id = :ci_id
        ");
        $checkStmt->execute([
            'rule_id' => $ruleId,
            'ci_id'   => $ciId,
        ]);

        if ((int) $checkStmt->fetchColumn() > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE `ci_policy_violations`
                SET violation_message = :message,
                    resolved_at = NULL
                WHERE rule_id = :rule_id AND ci_id = :ci_id
            ");
            $stmt->execute([
                'message' => $message,
                'rule_id' => $ruleId,
                'ci_id'   => $ciId,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `ci_policy_violations` (rule_id, ci_id, violation_message, detected_at, resolved_at)
            VALUES (:rule_id, :ci_id, :message, :detected_at, NULL)
        ");
        $stmt->execute([
            'rule_id'     => $ruleId,
            'ci_id'       => $ciId,
            'message'     => $message,
            'detected_at' => $nowStr,
        ]);
    }

    public function resolveViolation(int $ruleId, int $ciId): void
    {
        $nowStr = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ci_policy_violations`
            SET resolved_at = :resolved_at
            WHERE rule_id = :rule_id AND ci_id = :ci_id AND resolved_at IS NULL
        ");
        $stmt->execute([
            'resolved_at' => $nowStr,
            'rule_id'     => $ruleId,
            'ci_id'       => $ciId,
        ]);
    }

    public function resolveAllForCi(int $ciId): void
    {
        $nowStr = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ci_policy_violations`
            SET resolved_at = :resolved_at
            WHERE ci_id = :ci_id AND resolved_at IS NULL
        ");
        $stmt->execute([
            'resolved_at' => $nowStr,
            'ci_id'       => $ciId,
        ]);
    }

    public function clearResolvedViolationsOlderThan(int $days = 30): void
    {
        $days = max(1, $days);
        $cutoff = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->modify("-{$days} days")
            ->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            DELETE FROM `ci_policy_violations`
            WHERE resolved_at IS NOT NULL AND resolved_at < :cutoff
        ");
        $stmt->execute(['cutoff' => $cutoff]);
    }

    /**
     * @return list<CiPolicyViolation>
     */
    public function getViolations(?string $severity = null, ?int $ruleId = null): array
    {
        $sql = "
            SELECT v.*,
                   r.code AS rule_code, r.name AS rule_name, r.severity AS rule_severity,
                   ci.ci_number, ci.name AS ci_name, ci.type AS ci_type
            FROM `ci_policy_violations` v
            INNER JOIN `ci_policy_rules` r ON v.rule_id = r.id
            INNER JOIN `configuration_items` ci ON v.ci_id = ci.id
            WHERE v.resolved_at IS NULL
        ";
        $params = [];
        if ($severity !== null) {
            $sql .= " AND r.severity = :severity ";
            $params['severity'] = $severity;
        }
        if ($ruleId !== null) {
            $sql .= " AND v.rule_id = :rule_id ";
            $params['rule_id'] = $ruleId;
        }
        $sql .= " ORDER BY r.severity DESC, v.detected_at DESC";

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
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM `ci_policy_violations` WHERE resolved_at IS NULL");
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<string, int>
     */
    public function getViolationsGroupedBySeverity(): array
    {
        $stmt = $this->pdo->query("
            SELECT r.severity, COUNT(*) as cnt
            FROM `ci_policy_violations` v
            INNER JOIN `ci_policy_rules` r ON v.rule_id = r.id
            WHERE v.resolved_at IS NULL
            GROUP BY r.severity
        ");

        $stats = ['critical' => 0, 'warning' => 0, 'info' => 0];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $stats[(string) $row['severity']] = (int) $row['cnt'];
        }
        return $stats;
    }
}

