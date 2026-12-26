<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\Contract\SaveContractPolicyRuleDto;
use App\Models\ContractPolicyRule;
use App\Models\ContractPolicyViolation;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class ContractPolicyRepository
{
    private DateTimeZone $utc;

    public function __construct(
        protected PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<ContractPolicyRule>
     */
    public function getActiveRules(): array
    {
        $stmt = $this->pdo->query("
            SELECT r.*,
                   (SELECT COUNT(*) FROM `contract_policy_violations` v WHERE v.`rule_id` = r.`id` AND v.`resolved_at` IS NULL) AS `violation_count`
            FROM `contract_policy_rules` r
            WHERE r.`is_active` = 1
            ORDER BY CASE r.`severity` WHEN 'critical' THEN 3 WHEN 'warning' THEN 2 ELSE 1 END DESC, r.`name` ASC
        ");

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = ContractPolicyRule::fromDatabaseRow($row);
        }
        return $results;
    }

    /**
     * @return list<ContractPolicyRule>
     */
    public function getAllRules(): array
    {
        $stmt = $this->pdo->query("
            SELECT r.*,
                   (SELECT COUNT(*) FROM `contract_policy_violations` v WHERE v.`rule_id` = r.`id` AND v.`resolved_at` IS NULL) AS `violation_count`
            FROM `contract_policy_rules` r
            ORDER BY r.`is_active` DESC, CASE r.`severity` WHEN 'critical' THEN 3 WHEN 'warning' THEN 2 ELSE 1 END DESC, r.`id` ASC
        ");

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = ContractPolicyRule::fromDatabaseRow($row);
        }
        return $results;
    }

    public function findRuleById(int $id): ?ContractPolicyRule
    {
        $stmt = $this->pdo->prepare("
            SELECT r.*,
                   (SELECT COUNT(*) FROM `contract_policy_violations` v WHERE v.`rule_id` = r.`id` AND v.`resolved_at` IS NULL) AS `violation_count`
            FROM `contract_policy_rules` r
            WHERE r.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? ContractPolicyRule::fromDatabaseRow($row) : null;
    }

    public function findRuleByCode(string $code): ?ContractPolicyRule
    {
        $stmt = $this->pdo->prepare("
            SELECT r.*,
                   (SELECT COUNT(*) FROM `contract_policy_violations` v WHERE v.`rule_id` = r.`id` AND v.`resolved_at` IS NULL) AS `violation_count`
            FROM `contract_policy_rules` r
            WHERE r.`code` = :code
            LIMIT 1
        ");
        $stmt->execute([':code' => $code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? ContractPolicyRule::fromDatabaseRow($row) : null;
    }

    public function insertRule(SaveContractPolicyRuleDto $dto, bool $isSystem = false): int
    {
        $nowStr = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $paramsJson = $dto->parameters !== null && $dto->parameters !== []
            ? json_encode($dto->parameters, JSON_UNESCAPED_UNICODE)
            : null;

        $stmt = $this->pdo->prepare("
            INSERT INTO `contract_policy_rules` (
                `code`,
                `name`,
                `description`,
                `severity`,
                `filter_contract_type`,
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
                :filter_contract_type,
                :rule_type,
                :parameters,
                :is_active,
                :is_system,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':code'                 => $dto->code,
            ':name'                 => $dto->name,
            ':description'          => $dto->description,
            ':severity'             => $dto->severity->value,
            ':filter_contract_type' => $dto->filterContractType?->value,
            ':rule_type'            => $dto->ruleType->value,
            ':parameters'           => $paramsJson,
            ':is_active'            => $dto->isActive ? 1 : 0,
            ':is_system'            => $isSystem ? 1 : 0,
            ':created_at'           => $nowStr,
            ':updated_at'           => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateRule(SaveContractPolicyRuleDto $dto): bool
    {
        $nowStr = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $paramsJson = $dto->parameters !== null && $dto->parameters !== []
            ? json_encode($dto->parameters, JSON_UNESCAPED_UNICODE)
            : null;

        $stmt = $this->pdo->prepare("
            UPDATE `contract_policy_rules`
            SET `name`                 = :name,
                `description`          = :description,
                `severity`             = :severity,
                `filter_contract_type` = :filter_contract_type,
                `rule_type`            = :rule_type,
                `parameters`           = :parameters,
                `is_active`            = :is_active,
                `updated_at`           = :updated_at
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'                   => $dto->id,
            ':name'                 => $dto->name,
            ':description'          => $dto->description,
            ':severity'             => $dto->severity->value,
            ':filter_contract_type' => $dto->filterContractType?->value,
            ':rule_type'            => $dto->ruleType->value,
            ':parameters'           => $paramsJson,
            ':is_active'            => $dto->isActive ? 1 : 0,
            ':updated_at'           => $nowStr,
        ]);
    }

    public function toggleRule(int $id, bool $isActive): bool
    {
        $nowStr = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `contract_policy_rules`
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

    public function deleteRule(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `contract_policy_rules` WHERE `id` = :id AND `is_system` = 0");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Erfasst oder reaktiviert einen Policy-Verstoß.
     * Gibt true zurück, wenn ein neuer oder wiedereröffneter Verstoß entstanden ist.
     */
    public function recordViolation(int $ruleId, int $contractId, string $message, ?DateTimeImmutable $now = null): bool
    {
        $nowStr = ($now ?? new DateTimeImmutable('now', $this->utc))
            ->setTimezone($this->utc)
            ->format('Y-m-d H:i:s');

        $checkStmt = $this->pdo->prepare("
            SELECT `id`, `resolved_at`
            FROM `contract_policy_violations`
            WHERE `rule_id` = :rule_id AND `contract_id` = :contract_id
            LIMIT 1
        ");
        $checkStmt->execute([
            ':rule_id'     => $ruleId,
            ':contract_id' => $contractId,
        ]);
        $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);

        if (is_array($existing)) {
            $wasResolved = $existing['resolved_at'] !== null;
            if ($wasResolved) {
                $stmt = $this->pdo->prepare("
                    UPDATE `contract_policy_violations`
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
                UPDATE `contract_policy_violations`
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
            INSERT INTO `contract_policy_violations` (`rule_id`, `contract_id`, `violation_message`, `detected_at`, `resolved_at`)
            VALUES (:rule_id, :contract_id, :message, :detected_at, NULL)
        ");
        $stmt->execute([
            ':rule_id'     => $ruleId,
            ':contract_id' => $contractId,
            ':message'     => $message,
            ':detected_at' => $nowStr,
        ]);

        return true;
    }

    /**
     * Schließt einen offenen Policy-Verstoß. Gibt true zurück, wenn ein offener Verstoß bereinigt wurde.
     */
    public function resolveViolation(int $ruleId, int $contractId, ?DateTimeImmutable $now = null): bool
    {
        $nowStr = ($now ?? new DateTimeImmutable('now', $this->utc))
            ->setTimezone($this->utc)
            ->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `contract_policy_violations`
            SET `resolved_at` = :resolved_at
            WHERE `rule_id` = :rule_id AND `contract_id` = :contract_id AND `resolved_at` IS NULL
        ");
        $stmt->execute([
            ':resolved_at' => $nowStr,
            ':rule_id'     => $ruleId,
            ':contract_id' => $contractId,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function resolveAllForContract(int $contractId, ?DateTimeImmutable $now = null): int
    {
        $nowStr = ($now ?? new DateTimeImmutable('now', $this->utc))
            ->setTimezone($this->utc)
            ->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `contract_policy_violations`
            SET `resolved_at` = :resolved_at
            WHERE `contract_id` = :contract_id AND `resolved_at` IS NULL
        ");
        $stmt->execute([
            ':resolved_at' => $nowStr,
            ':contract_id' => $contractId,
        ]);

        return $stmt->rowCount();
    }

    public function resolveAllForRule(int $ruleId, ?DateTimeImmutable $now = null): int
    {
        $nowStr = ($now ?? new DateTimeImmutable('now', $this->utc))
            ->setTimezone($this->utc)
            ->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `contract_policy_violations`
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
            UPDATE `contract_policy_violations`
            SET `resolved_at` = :resolved_at
            WHERE `resolved_at` IS NULL
              AND `rule_id` IN (SELECT `id` FROM `contract_policy_rules` WHERE `is_active` = 0)
        ");
        $stmt->execute([':resolved_at' => $nowStr]);

        return $stmt->rowCount();
    }

    /**
     * @return list<ContractPolicyViolation>
     */
    public function getViolations(?string $severity = null, ?int $ruleId = null, ?int $contractId = null): array
    {
        $sql = "
            SELECT v.*,
                   r.`code` AS `rule_code`,
                   r.`name` AS `rule_name`,
                   r.`severity` AS `rule_severity`,
                   c.`contract_number`,
                   c.`title` AS `contract_title`,
                   c.`contract_type`
            FROM `contract_policy_violations` v
            INNER JOIN `contract_policy_rules` r ON v.`rule_id` = r.`id`
            INNER JOIN `contracts` c ON v.`contract_id` = c.`id`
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
        if ($contractId !== null && $contractId > 0) {
            $sql .= " AND v.`contract_id` = :contract_id";
            $params[':contract_id'] = $contractId;
        }

        $sql .= " ORDER BY CASE r.`severity` WHEN 'critical' THEN 3 WHEN 'warning' THEN 2 ELSE 1 END DESC, v.`detected_at` DESC, v.`id` DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = ContractPolicyViolation::fromDatabaseRow($row);
        }

        return $results;
    }

    /**
     * @return list<ContractPolicyViolation>
     */
    public function getOpenViolationsForContract(int $contractId): array
    {
        return $this->getViolations(contractId: $contractId);
    }

    public function countOpenViolations(): int
    {
        $stmt = $this->pdo->query("
            SELECT COUNT(*)
            FROM `contract_policy_violations` v
            INNER JOIN `contract_policy_rules` r ON v.`rule_id` = r.`id`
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
            FROM `contract_policy_violations` v
            INNER JOIN `contract_policy_rules` r ON v.`rule_id` = r.`id`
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

    /**
     * Liefert die mit einem Vertrag verknüpften ausgemusterten/stillgelegten CMDB-Assets.
     *
     * @return list<array{ci_number: string, name: string, status: string}>
     */
    public function findDecommissionedAssetsForContract(int $contractId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT ci.`ci_number`, ci.`name`, ci.`status`
            FROM `contract_asset_links` cal
            INNER JOIN `configuration_items` ci ON cal.`ci_item_id` = ci.`id`
            WHERE cal.`contract_id` = :contract_id
              AND ci.`status` IN ('decommissioned', 'retired')
            ORDER BY ci.`ci_number` ASC
        ");
        $stmt->execute([':contract_id' => $contractId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = [
                'ci_number' => (string) $row['ci_number'],
                'name'      => (string) $row['name'],
                'status'    => (string) $row['status'],
            ];
        }
        return $results;
    }

    /**
     * Liefert überbuchte oder abgelaufene Software-Lizenzpools für einen Vertrag.
     *
     * @return list<array{id: int, name: string, total_quantity: int, assigned_count: int, expiry_date: ?string}>
     */
    public function findLicensesForContractAudit(int $contractId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                sl.`id`,
                sl.`name`,
                sl.`total_quantity`,
                sl.`expiry_date`,
                (SELECT COUNT(*) FROM `license_assignments` la WHERE la.`license_id` = sl.`id`) AS `assigned_count`
            FROM `software_licenses` sl
            WHERE sl.`contract_id` = :contract_id
            ORDER BY sl.`name` ASC
        ");
        $stmt->execute([':contract_id' => $contractId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = [
                'id'             => (int) $row['id'],
                'name'           => (string) $row['name'],
                'total_quantity' => (int) $row['total_quantity'],
                'assigned_count' => (int) $row['assigned_count'],
                'expiry_date'    => !empty($row['expiry_date']) ? (string) $row['expiry_date'] : null,
            ];
        }
        return $results;
    }
}
