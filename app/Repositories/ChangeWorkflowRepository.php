<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ApprovalStatus;
use App\Enums\WorkflowStepStatus;
use App\Enums\WorkflowStepType;
use App\Models\ChangeApproval;
use App\Models\ChangeWorkflowStep;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Persistenz-Repository für CAB-Genehmigungen (`change_approvals`) und DAG-Workflows (`change_workflow_steps`, F-071).
 */
class ChangeWorkflowRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. Genehmigungen (change_approvals)
    // =========================================================================

    public function insertApproval(
        int $changeId,
        int $stepOrder,
        string $stepName,
        ?string $approverRole,
        ?int $approverId,
        ?string $approverSource,
        ?string $approverSourceRef,
        ?int $deputyUserId,
        ApprovalStatus $status,
        DateTimeImmutable $now
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `change_approvals` (
                `change_id`, `step_order`, `step_name`, `approver_role`, `approver_id`,
                `approver_source`, `approver_source_ref`, `deputy_user_id`, `status`, `created_at`
            ) VALUES (
                :cid, :step_order, :step_name, :role, :approver_id,
                :source, :source_ref, :deputy_id, :status, :created_at
            )
        ");
        $stmt->execute([
            ':cid'         => $changeId,
            ':step_order'  => $stepOrder,
            ':step_name'   => $stepName,
            ':role'        => $approverRole,
            ':approver_id' => $approverId,
            ':source'      => $approverSource,
            ':source_ref'  => $approverSourceRef,
            ':deputy_id'   => $deputyUserId,
            ':status'      => $status->value,
            ':created_at'  => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findApprovalById(int $approvalId): ?ChangeApproval
    {
        $stmt = $this->pdo->prepare($this->approvalSelectSql() . " WHERE ca.`id` = :id LIMIT 1");
        $stmt->execute([':id' => $approvalId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateApproval($row) : null;
    }

    /**
     * @return list<ChangeApproval>
     */
    public function findApprovalsByChangeId(int $changeId): array
    {
        $stmt = $this->pdo->prepare($this->approvalSelectSql() . " WHERE ca.`change_id` = :cid ORDER BY ca.`step_order` ASC, ca.`id` ASC");
        $stmt->execute([':cid' => $changeId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateApproval($row);
        }

        return $items;
    }

    /**
     * Liefert offene Change-Genehmigungen für einen Benutzer (direkt, als Schritt- oder
     * persönlicher Stellvertreter `user_deputies` sowie über zugewiesene Rolle – ohne Admin-Override, F-079).
     *
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<array{approval: ChangeApproval, change_number: string, change_title: string, change_phase: string, planned_start_at: string}>
     */
    public function findPendingApprovalsForUser(
        int $userId,
        string $roleSlug,
        bool $canApproveAny = false,
        ?array $allowedServiceCenterIds = null,
        ?DateTimeImmutable $nowUtc = null,
    ): array {
        if ($userId <= 0) {
            return [];
        }

        // Aktive, zeitlich gültige persönliche Vertretungen (`user_deputies`) portabel auflösen
        $principalIds = [];
        if (!$canApproveAny) {
            try {
                $deputyRepo = new UserDeputyRepository($this->pdo);
                $refNow = $nowUtc ?? new DateTimeImmutable('now', $this->utc);
                foreach ($deputyRepo->findPrincipalsForDeputy($userId, onlyActive: true) as $dep) {
                    if ($dep->userId > 0 && $dep->isCurrentlyValid($refNow)) {
                        $principalIds[$dep->userId] = true;
                    }
                }
            } catch (\Throwable) {
                $principalIds = [];
            }
        }
        $principalIdList = array_values(array_map('intval', array_keys($principalIds)));

        $sql = "
            SELECT ca.*,
                   ua.`first_name` AS app_first, ua.`last_name` AS app_last,
                   ud.`first_name` AS dep_first, ud.`last_name` AS dep_last,
                   uc.`first_name` AS dec_first, uc.`last_name` AS dec_last,
                   c.`change_number`, c.`title` AS change_title, c.`change_phase`, c.`planned_start_at`
            FROM `change_approvals` ca
            INNER JOIN `changes` c ON c.`id` = ca.`change_id`
            LEFT JOIN `users` ua ON ua.`id` = ca.`approver_id`
            LEFT JOIN `users` ud ON ud.`id` = ca.`deputy_user_id`
            LEFT JOIN `users` uc ON uc.`id` = ca.`decided_by_user_id`
            WHERE ca.`status` = 'pending'
              AND c.`change_phase` IN ('submitted', 'cab_review')
              AND c.`requester_id` <> :excl_req_uid
        ";
        $params = [
            ':excl_req_uid' => $userId,
        ];

        if (!$canApproveAny) {
            // F-095: Service-Center ermitteln, in denen der Benutzer (oder ein vertretener Prinzipal) SC-Teamlead ist
            $leadCenterIds = [];
            try {
                $scRepo = new ServiceCenterRepository($this->pdo);
                foreach (array_merge([$userId], $principalIdList) as $effUid) {
                    foreach ($scRepo->findLeadCentersForUser((int) $effUid) as $leadSc) {
                        $leadCenterIds[$leadSc->id] = true;
                    }
                }
            } catch (\Throwable) {
                $leadCenterIds = [];
            }
            $leadCenterIdList = array_values(array_map('intval', array_keys($leadCenterIds)));

            $matchClauses = [
                'ca.`approver_id` = :uid1',
                'ca.`deputy_user_id` = :uid2',
                "(ca.`approver_id` IS NULL AND (ca.`approver_source` IS NULL OR ca.`approver_source` <> 'service_center_lead') AND ca.`approver_role` = :role_slug)",
            ];
            $params[':uid1'] = $userId;
            $params[':uid2'] = $userId;
            $params[':role_slug'] = $roleSlug;

            if ($leadCenterIdList !== []) {
                $leadPlaceholders = [];
                foreach ($leadCenterIdList as $idx => $lScId) {
                    $lKey = ':lead_sc_' . $idx;
                    $leadPlaceholders[] = $lKey;
                    $params[$lKey] = $lScId;
                }
                $matchClauses[] = "(ca.`approver_id` IS NULL AND ca.`approver_source` = 'service_center_lead' AND c.`service_center_id` IN (" . implode(', ', $leadPlaceholders) . '))';
            }

            if ($principalIdList !== []) {
                $depPlaceholders = [];
                foreach ($principalIdList as $idx => $pid) {
                    $pKey = ':dep_princ_' . $idx;
                    $depPlaceholders[] = $pKey;
                    $params[$pKey] = $pid;
                }
                $matchClauses[] = 'ca.`approver_id` IN (' . implode(', ', $depPlaceholders) . ')';
            }

            $sql .= ' AND (' . implode(' OR ', $matchClauses) . ')';
        }

        if ($allowedServiceCenterIds !== null) {
            $scClauses = [
                'c.`service_center_id` IS NULL',
                'ca.`approver_id` = :sc_appr_uid',
                'ca.`deputy_user_id` = :sc_dep_uid',
            ];
            $params[':sc_appr_uid'] = $userId;
            $params[':sc_dep_uid'] = $userId;
            if ($principalIdList !== []) {
                $scDepPlaceholders = [];
                foreach ($principalIdList as $idx => $pid) {
                    $pKey = ':sc_dep_princ_' . $idx;
                    $scDepPlaceholders[] = $pKey;
                    $params[$pKey] = $pid;
                }
                $scClauses[] = 'ca.`approver_id` IN (' . implode(', ', $scDepPlaceholders) . ')';
            }
            if ($allowedServiceCenterIds !== []) {
                $placeholders = [];
                foreach (array_values($allowedServiceCenterIds) as $idx => $scId) {
                    $key = ':appr_sc_' . $idx;
                    $placeholders[] = $key;
                    $params[$key] = (int) $scId;
                }
                $scClauses[] = 'c.`service_center_id` IN (' . implode(', ', $placeholders) . ')';
            }
            $sql .= ' AND (' . implode(' OR ', $scClauses) . ')';
        }

        $sql .= " ORDER BY c.`planned_start_at` ASC, ca.`step_order` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = [
                'approval'         => $this->hydrateApproval($row),
                'change_number'    => (string) $row['change_number'],
                'change_title'     => (string) $row['change_title'],
                'change_phase'     => (string) $row['change_phase'],
                'planned_start_at' => (string) $row['planned_start_at'],
            ];
        }

        return $items;
    }

    public function decideApproval(
        int $approvalId,
        ApprovalStatus $decision,
        ?string $comment,
        int $decidedByUserId,
        DateTimeImmutable $now,
        bool $isOverride = false,
    ): void {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `change_approvals`
                SET `status` = :status,
                    `decision_comment` = :comment,
                    `decided_by_user_id` = :decider,
                    `is_override` = :is_override,
                    `decided_at` = :decided_at
                WHERE `id` = :id
                  AND `status` = 'pending'
            ");
            $stmt->execute([
                ':id'          => $approvalId,
                ':status'      => $decision->value,
                ':comment'     => $comment,
                ':decider'     => $decidedByUserId,
                ':is_override' => $isOverride ? 1 : 0,
                ':decided_at'  => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
            $stmt = $this->pdo->prepare("
                UPDATE `change_approvals`
                SET `status` = :status,
                    `decision_comment` = :comment,
                    `decided_by_user_id` = :decider,
                    `decided_at` = :decided_at
                WHERE `id` = :id
                  AND `status` = 'pending'
            ");
            $stmt->execute([
                ':id'         => $approvalId,
                ':status'     => $decision->value,
                ':comment'    => $comment,
                ':decider'    => $decidedByUserId,
                ':decided_at' => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ]);
        }
        if ($stmt->rowCount() === 0) {
            throw new \App\Exceptions\ValidationException('Diese Genehmigung wurde bereits entschieden.');
        }
    }

    public function abortPendingApprovals(int $changeId, string $reason, int $actorUserId, DateTimeImmutable $now): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `change_approvals`
            SET `status` = 'rejected',
                `decision_comment` = :reason,
                `decided_by_user_id` = :uid,
                `decided_at` = :now
            WHERE `change_id` = :cid AND `status` = 'pending'
        ");
        $stmt->execute([
            ':cid'    => $changeId,
            ':reason' => $reason,
            ':uid'    => $actorUserId,
            ':now'    => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    // =========================================================================
    // 2. DAG-Workflow-Schritte (change_workflow_steps)
    // =========================================================================

    /**
     * @param list<string> $dependsOn
     * @param array<string, mixed> $config
     */
    public function insertWorkflowStep(
        int $changeId,
        string $stepKey,
        string $name,
        WorkflowStepType $stepType,
        array $dependsOn,
        WorkflowStepStatus $status,
        bool $isVisibleToRequester,
        array $config,
        DateTimeImmutable $now
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `change_workflow_steps` (
                `change_id`, `step_key`, `name`, `step_type`, `depends_on`,
                `status`, `is_visible_to_requester`, `config`, `created_at`
            ) VALUES (
                :cid, :step_key, :name, :step_type, :depends_on,
                :status, :visible, :config, :created_at
            )
        ");
        $stmt->execute([
            ':cid'        => $changeId,
            ':step_key'   => $stepKey,
            ':name'       => $name,
            ':step_type'  => $stepType->value,
            ':depends_on' => json_encode(array_values($dependsOn), JSON_UNESCAPED_UNICODE),
            ':status'     => $status->value,
            ':visible'    => $isVisibleToRequester ? 1 : 0,
            ':config'     => json_encode($config, JSON_UNESCAPED_UNICODE),
            ':created_at' => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<ChangeWorkflowStep>
     */
    public function findWorkflowStepsByChangeId(int $changeId, bool $onlyVisibleToRequester = false): array
    {
        $sql = "SELECT * FROM `change_workflow_steps` WHERE `change_id` = :cid";
        if ($onlyVisibleToRequester) {
            $sql .= " AND `is_visible_to_requester` = 1";
        }
        $sql .= " ORDER BY `id` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':cid' => $changeId]);

        $steps = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $steps[] = $this->hydrateWorkflowStep($row);
        }

        return $steps;
    }

    public function updateWorkflowStepState(
        int $stepId,
        WorkflowStepStatus $status,
        ?string $linkedEntityType = null,
        ?int $linkedEntityId = null,
        ?DateTimeImmutable $startedAt = null,
        ?DateTimeImmutable $completedAt = null
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `change_workflow_steps`
            SET `status` = :status,
                `linked_entity_type` = COALESCE(:entity_type, `linked_entity_type`),
                `linked_entity_id` = COALESCE(:entity_id, `linked_entity_id`),
                `started_at` = COALESCE(:started_at, `started_at`),
                `completed_at` = COALESCE(:completed_at, `completed_at`)
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'           => $stepId,
            ':status'       => $status->value,
            ':entity_type'  => $linkedEntityType,
            ':entity_id'    => $linkedEntityId,
            ':started_at'   => $startedAt?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':completed_at' => $completedAt?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function findWorkflowStepByLinkedApproval(int $approvalId): ?ChangeWorkflowStep
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `change_workflow_steps`
            WHERE `linked_entity_type` = 'change_approval'
              AND `linked_entity_id` = :aid
            LIMIT 1
        ");
        $stmt->execute([':aid' => $approvalId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateWorkflowStep($row) : null;
    }

    public function abortWaitingWorkflowSteps(int $changeId, DateTimeImmutable $now): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `change_workflow_steps`
            SET `status` = 'aborted', `completed_at` = :now
            WHERE `change_id` = :cid AND `status` IN ('waiting', 'in_progress')
        ");
        $stmt->execute([
            ':cid' => $changeId,
            ':now' => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    // =========================================================================
    // Helper
    // =========================================================================

    private function approvalSelectSql(): string
    {
        return "
            SELECT ca.*,
                   ua.`first_name` AS app_first, ua.`last_name` AS app_last,
                   ud.`first_name` AS dep_first, ud.`last_name` AS dep_last,
                   uc.`first_name` AS dec_first, uc.`last_name` AS dec_last
            FROM `change_approvals` ca
            LEFT JOIN `users` ua ON ua.`id` = ca.`approver_id`
            LEFT JOIN `users` ud ON ud.`id` = ca.`deputy_user_id`
            LEFT JOIN `users` uc ON uc.`id` = ca.`decided_by_user_id`
        ";
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateApproval(array $row): ChangeApproval
    {
        $appName = trim((string) ($row['app_first'] ?? '') . ' ' . (string) ($row['app_last'] ?? ''));
        $depName = trim((string) ($row['dep_first'] ?? '') . ' ' . (string) ($row['dep_last'] ?? ''));
        $decName = trim((string) ($row['dec_first'] ?? '') . ' ' . (string) ($row['dec_last'] ?? ''));

        return new ChangeApproval(
            id:                (int) $row['id'],
            changeId:          (int) $row['change_id'],
            stepOrder:         (int) ($row['step_order'] ?? 1),
            stepName:          (string) ($row['step_name'] ?? 'Freigabe'),
            approverRole:      isset($row['approver_role']) && $row['approver_role'] !== '' ? (string) $row['approver_role'] : null,
            approverId:        isset($row['approver_id']) && $row['approver_id'] !== null ? (int) $row['approver_id'] : null,
            approverName:      $appName !== '' ? $appName : null,
            approverSource:    isset($row['approver_source']) && $row['approver_source'] !== '' ? (string) $row['approver_source'] : null,
            approverSourceRef: isset($row['approver_source_ref']) && $row['approver_source_ref'] !== '' ? (string) $row['approver_source_ref'] : null,
            deputyUserId:      isset($row['deputy_user_id']) && $row['deputy_user_id'] !== null ? (int) $row['deputy_user_id'] : null,
            deputyName:        $depName !== '' ? $depName : null,
            status:            ApprovalStatus::tryFrom((string) ($row['status'] ?? 'pending')) ?? ApprovalStatus::PENDING,
            decisionComment:   isset($row['decision_comment']) && $row['decision_comment'] !== '' ? (string) $row['decision_comment'] : null,
            decidedByUserId:   isset($row['decided_by_user_id']) && $row['decided_by_user_id'] !== null ? (int) $row['decided_by_user_id'] : null,
            decidedByName:     $decName !== '' ? $decName : null,
            decidedAt:         !empty($row['decided_at']) ? new DateTimeImmutable((string) $row['decided_at'], $this->utc) : null,
            createdAt:         new DateTimeImmutable((string) $row['created_at'], $this->utc),
            isOverride:        !empty($row['is_override']),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateWorkflowStep(array $row): ChangeWorkflowStep
    {
        $dependsOn = [];
        if (!empty($row['depends_on'])) {
            $decoded = is_string($row['depends_on']) ? json_decode($row['depends_on'], true) : $row['depends_on'];
            if (is_array($decoded)) {
                $dependsOn = array_values(array_map('strval', $decoded));
            }
        }

        $config = [];
        if (!empty($row['config'])) {
            $decoded = is_string($row['config']) ? json_decode($row['config'], true) : $row['config'];
            if (is_array($decoded)) {
                $config = $decoded;
            }
        }

        return new ChangeWorkflowStep(
            id:                   (int) $row['id'],
            changeId:             (int) $row['change_id'],
            stepKey:              (string) $row['step_key'],
            name:                 (string) $row['name'],
            stepType:             WorkflowStepType::tryFrom((string) ($row['step_type'] ?? 'approval')) ?? WorkflowStepType::APPROVAL,
            status:               WorkflowStepStatus::tryFrom((string) ($row['status'] ?? 'waiting')) ?? WorkflowStepStatus::WAITING,
            dependsOn:            $dependsOn,
            isVisibleToRequester: !empty($row['is_visible_to_requester']),
            config:               $config,
            linkedEntityType:     isset($row['linked_entity_type']) && $row['linked_entity_type'] !== '' ? (string) $row['linked_entity_type'] : null,
            linkedEntityId:       isset($row['linked_entity_id']) && $row['linked_entity_id'] !== null ? (int) $row['linked_entity_id'] : null,
            startedAt:            !empty($row['started_at']) ? new DateTimeImmutable((string) $row['started_at'], $this->utc) : null,
            completedAt:          !empty($row['completed_at']) ? new DateTimeImmutable((string) $row['completed_at'], $this->utc) : null,
            createdAt:            !empty($row['created_at']) ? new DateTimeImmutable((string) $row['created_at'], $this->utc) : null,
        );
    }
}
