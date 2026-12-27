<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ProcurementGateStatus;
use App\Exceptions\ConflictException;
use App\Models\AppProcurementClarification;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementGateVote;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class AppProcurementGateRepository
{
    private DateTimeZone $utc;

    public function __construct(private readonly PDO $pdo)
    {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<AppProcurementGateInstance>
     */
    public function findByProcurementId(int $procurementId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT g.*,
                    u_dec.first_name AS dec_fn, u_dec.last_name AS dec_ln,
                    u_dep.first_name AS dep_fn, u_dep.last_name AS dep_ln,
                    u_reo.first_name AS reo_fn, u_reo.last_name AS reo_ln
             FROM app_procurement_gate_instances g
             LEFT JOIN users u_dec ON u_dec.id = g.decided_by_user_id
             LEFT JOIN users u_dep ON u_dep.id = g.on_behalf_of_user_id
             LEFT JOIN users u_reo ON u_reo.id = g.reopened_by_user_id
             WHERE g.procurement_id = :pid
             ORDER BY g.stage_order ASC, g.gate_order ASC, g.id ASC'
        );
        $stmt->execute([':pid' => $procurementId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }
        return $items;
    }

    public function findById(int $id): ?AppProcurementGateInstance
    {
        $stmt = $this->pdo->prepare(
            'SELECT g.*,
                    u_dec.first_name AS dec_fn, u_dec.last_name AS dec_ln,
                    u_dep.first_name AS dep_fn, u_dep.last_name AS dep_ln,
                    u_reo.first_name AS reo_fn, u_reo.last_name AS reo_ln
             FROM app_procurement_gate_instances g
             LEFT JOIN users u_dec ON u_dec.id = g.decided_by_user_id
             LEFT JOIN users u_dep ON u_dep.id = g.on_behalf_of_user_id
             LEFT JOIN users u_reo ON u_reo.id = g.reopened_by_user_id
             WHERE g.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findByKey(int $procurementId, string $gateKey): ?AppProcurementGateInstance
    {
        $stmt = $this->pdo->prepare(
            'SELECT g.*,
                    u_dec.first_name AS dec_fn, u_dec.last_name AS dec_ln,
                    u_dep.first_name AS dep_fn, u_dep.last_name AS dep_ln,
                    u_reo.first_name AS reo_fn, u_reo.last_name AS reo_ln
             FROM app_procurement_gate_instances g
             LEFT JOIN users u_dec ON u_dec.id = g.decided_by_user_id
             LEFT JOIN users u_dep ON u_dep.id = g.on_behalf_of_user_id
             LEFT JOIN users u_reo ON u_reo.id = g.reopened_by_user_id
             WHERE g.procurement_id = :pid AND g.gate_key = :gkey LIMIT 1'
        );
        $stmt->execute([':pid' => $procurementId, ':gkey' => $gateKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO app_procurement_gate_instances
                (procurement_id, stage_key, stage_title, stage_order, gate_key, gate_title, gate_order,
                 depends_on_gate_keys_json, assignee_type, assignee_value, status, required_approvals_count,
                 approvals_received_count, sla_target_minutes, sla_due_at, is_adhoc, reopened_count,
                 form_schema_json, form_data_json, conditions_text, decision_comment, ai_assisted,
                 ai_source_attachment_ids_json, activated_at, decided_at, created_at, updated_at)
             VALUES
                (:procurement_id, :stage_key, :stage_title, :stage_order, :gate_key, :gate_title, :gate_order,
                 :depends_on_gate_keys_json, :assignee_type, :assignee_value, :status, :required_approvals_count,
                 :approvals_received_count, :sla_target_minutes, :sla_due_at, :is_adhoc, :reopened_count,
                 :form_schema_json, :form_data_json, :conditions_text, :decision_comment, :ai_assisted,
                 :ai_source_attachment_ids_json, :activated_at, :decided_at, :created_at, :updated_at)'
        );

        $params = [
            ':procurement_id'               => $data[':procurement_id'],
            ':stage_key'                    => $data[':stage_key'],
            ':stage_title'                  => $data[':stage_title'],
            ':stage_order'                  => $data[':stage_order'] ?? 1,
            ':gate_key'                     => $data[':gate_key'],
            ':gate_title'                   => $data[':gate_title'],
            ':gate_order'                   => $data[':gate_order'] ?? 1,
            ':depends_on_gate_keys_json'    => $data[':depends_on_gate_keys_json'] ?? '[]',
            ':assignee_type'                => $data[':assignee_type'],
            ':assignee_value'               => $data[':assignee_value'],
            ':status'                       => $data[':status'],
            ':required_approvals_count'     => $data[':required_approvals_count'] ?? 1,
            ':approvals_received_count'     => $data[':approvals_received_count'] ?? 0,
            ':sla_target_minutes'           => $data[':sla_target_minutes'] ?? null,
            ':sla_due_at'                   => $data[':sla_due_at'] ?? null,
            ':is_adhoc'                     => $data[':is_adhoc'] ?? 0,
            ':reopened_count'               => $data[':reopened_count'] ?? 0,
            ':form_schema_json'             => $data[':form_schema_json'] ?? '[]',
            ':form_data_json'               => $data[':form_data_json'] ?? '{}',
            ':conditions_text'              => $data[':conditions_text'] ?? null,
            ':decision_comment'             => $data[':decision_comment'] ?? null,
            ':ai_assisted'                  => $data[':ai_assisted'] ?? 0,
            ':ai_source_attachment_ids_json'=> $data[':ai_source_attachment_ids_json'] ?? '[]',
            ':activated_at'                 => $data[':activated_at'] ?? null,
            ':decided_at'                   => $data[':decided_at'] ?? null,
            ':created_at'                   => $data[':created_at'],
            ':updated_at'                   => $data[':updated_at'],
        ];

        try {
            $stmt->execute($params);
            return (int) $this->pdo->lastInsertId();
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '42S22' || str_contains($e->getMessage(), '1054') || str_contains($e->getMessage(), 'required_approvals_count')) {
                (new AppProcurementRepository($this->pdo))->ensureEnterpriseGovernanceSchema();
                $stmt = $this->pdo->prepare(
                    'INSERT INTO app_procurement_gate_instances
                        (procurement_id, stage_key, stage_title, stage_order, gate_key, gate_title, gate_order,
                         depends_on_gate_keys_json, assignee_type, assignee_value, status, required_approvals_count,
                         approvals_received_count, sla_target_minutes, sla_due_at, is_adhoc, reopened_count,
                         form_schema_json, form_data_json, conditions_text, decision_comment, ai_assisted,
                         ai_source_attachment_ids_json, activated_at, decided_at, created_at, updated_at)
                     VALUES
                        (:procurement_id, :stage_key, :stage_title, :stage_order, :gate_key, :gate_title, :gate_order,
                         :depends_on_gate_keys_json, :assignee_type, :assignee_value, :status, :required_approvals_count,
                         :approvals_received_count, :sla_target_minutes, :sla_due_at, :is_adhoc, :reopened_count,
                         :form_schema_json, :form_data_json, :conditions_text, :decision_comment, :ai_assisted,
                         :ai_source_attachment_ids_json, :activated_at, :decided_at, :created_at, :updated_at)'
                );
                $stmt->execute($params);
                return (int) $this->pdo->lastInsertId();
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $formData
     * @param list<int> $aiSourceAttachmentIds
     */
    public function updateDecision(
        int $id,
        ProcurementGateStatus $status,
        array $formData,
        ?string $conditionsText,
        ?string $decisionComment,
        bool $aiAssisted,
        array $aiSourceAttachmentIds,
        ?int $decidedByUserId,
        ?int $onBehalfOfUserId,
        ?string $decidedAt,
        string $updatedAt,
        int $approvalsReceivedCount = 1,
        bool $isOverride = false,
    ): void {
        $params = [
            ':id'              => $id,
            ':status'          => $status->value,
            ':form_data'       => json_encode($formData, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':conditions'      => $conditionsText,
            ':comment'         => $decisionComment,
            ':ai_assisted'     => $aiAssisted ? 1 : 0,
            ':ai_sources'      => json_encode(array_values($aiSourceAttachmentIds), JSON_THROW_ON_ERROR),
            ':decided_by'      => $decidedByUserId,
            ':on_behalf'       => $onBehalfOfUserId,
            ':decided_at'      => $decidedAt,
            ':approvals_count' => $approvalsReceivedCount,
            ':updated_at'      => $updatedAt,
        ];
        try {
            $stmt = $this->pdo->prepare(
                "UPDATE app_procurement_gate_instances
                 SET status = :status,
                     form_data_json = :form_data,
                     conditions_text = :conditions,
                     decision_comment = :comment,
                     ai_assisted = :ai_assisted,
                     ai_source_attachment_ids_json = :ai_sources,
                     decided_by_user_id = :decided_by,
                     on_behalf_of_user_id = :on_behalf,
                     is_override = :is_override,
                     decided_at = :decided_at,
                     approvals_received_count = :approvals_count,
                     updated_at = :updated_at
                 WHERE id = :id
                   AND status IN ('pending', 'in_review', 'clarification_requested', 'locked')"
            );
            $stmt->execute($params + [':is_override' => $isOverride ? 1 : 0]);
            if ($stmt->rowCount() === 0) {
                throw new ConflictException('Dieses Prüf-Gate wurde bereits parallel entschieden.');
            }
        } catch (ConflictException $e) {
            throw $e;
        } catch (\Throwable) {
            $stmt = $this->pdo->prepare(
                "UPDATE app_procurement_gate_instances
                 SET status = :status,
                     form_data_json = :form_data,
                     conditions_text = :conditions,
                     decision_comment = :comment,
                     ai_assisted = :ai_assisted,
                     ai_source_attachment_ids_json = :ai_sources,
                     decided_by_user_id = :decided_by,
                     on_behalf_of_user_id = :on_behalf,
                     decided_at = :decided_at,
                     approvals_received_count = :approvals_count,
                     updated_at = :updated_at
                 WHERE id = :id
                   AND status IN ('pending', 'in_review', 'clarification_requested', 'locked')"
            );
            $stmt->execute($params);
            if ($stmt->rowCount() === 0) {
                throw new ConflictException('Dieses Prüf-Gate wurde bereits parallel entschieden.');
            }
        }
    }

    public function updateStatus(int $id, ProcurementGateStatus $status, ?string $activatedAt, string $updatedAt): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_gate_instances
             SET status = :status,
                 activated_at = COALESCE(:activated_at, activated_at),
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'           => $id,
            ':status'       => $status->value,
            ':activated_at' => $activatedAt,
            ':updated_at'   => $updatedAt,
        ]);
    }

    public function updateAssignee(int $id, string $assigneeType, string $assigneeValue, string $updatedAt): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_gate_instances
             SET assignee_type = :atype,
                 assignee_value = :avalue,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'         => $id,
            ':atype'      => $assigneeType,
            ':avalue'     => $assigneeValue,
            ':updated_at' => $updatedAt,
        ]);
    }

    public function updateApprovalsCount(int $id, int $count, string $updatedAt, ?ProcurementGateStatus $status = null): void
    {
        $sql = 'UPDATE app_procurement_gate_instances
                SET approvals_received_count = :cnt,
                    updated_at = :updated_at';
        $params = [':id' => $id, ':cnt' => $count, ':updated_at' => $updatedAt];
        if ($status !== null) {
            $sql .= ', status = :status';
            $params[':status'] = $status->value;
        }
        $sql .= ' WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    public function reopenGate(int $id, int $reopenedByUserId, string $nowStr): void
    {
        // Alte Stimmen des abgeschlossenen Zyklus verwerfen (Historie bleibt im Audit-Log & Kommentarverlauf erhalten),
        // damit das Quorum nach Wiedereröffnung wieder bei 0 startet und uq_proc_gate_user_vote eine erneute Prüfung erlaubt.
        $clearVotesStmt = $this->pdo->prepare(
            'DELETE FROM app_procurement_gate_votes WHERE gate_instance_id = :gid'
        );
        $clearVotesStmt->execute([':gid' => $id]);

        try {
            $stmt = $this->pdo->prepare(
                'UPDATE app_procurement_gate_instances
                 SET status = :status,
                     reopened_count = reopened_count + 1,
                     reopened_at = :now_reo,
                     reopened_by_user_id = :reo_uid,
                     is_override = 0,
                     decided_at = NULL,
                     approvals_received_count = 0,
                     updated_at = :now_upd
                 WHERE id = :id'
            );
            $stmt->execute([
                ':id'      => $id,
                ':status'  => ProcurementGateStatus::PENDING->value,
                ':now_reo' => $nowStr,
                ':reo_uid' => $reopenedByUserId,
                ':now_upd' => $nowStr,
            ]);
        } catch (\Throwable) {
            $stmt = $this->pdo->prepare(
                'UPDATE app_procurement_gate_instances
                 SET status = :status,
                     reopened_count = reopened_count + 1,
                     reopened_at = :now_reo,
                     reopened_by_user_id = :reo_uid,
                     decided_at = NULL,
                     approvals_received_count = 0,
                     updated_at = :now_upd
                 WHERE id = :id'
            );
            $stmt->execute([
                ':id'      => $id,
                ':status'  => ProcurementGateStatus::PENDING->value,
                ':now_reo' => $nowStr,
                ':reo_uid' => $reopenedByUserId,
                ':now_upd' => $nowStr,
            ]);
        }
    }

    // =========================================================================
    // Gate Votes (Quorum / Vier-Augen-Prinzip)
    // =========================================================================

    /**
     * @param array<string, mixed> $formData
     * @param list<int> $aiSourceAttachmentIds
     */
    public function insertVote(
        int $procurementId,
        int $gateInstanceId,
        int $userId,
        ?int $onBehalfOfUserId,
        ProcurementGateStatus $voteStatus,
        ?string $conditionsText,
        ?string $decisionComment,
        array $formData,
        bool $aiAssisted,
        array $aiSourceAttachmentIds,
        string $createdAt,
        bool $isOverride = false,
    ): int {
        $baseParams = [
            ':pid'        => $procurementId,
            ':gid'        => $gateInstanceId,
            ':uid'        => $userId,
            ':ob_uid'     => $onBehalfOfUserId,
            ':vstatus'    => $voteStatus->value,
            ':cond'       => $conditionsText,
            ':comm'       => $decisionComment,
            ':form'       => json_encode($formData, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':ai'         => $aiAssisted ? 1 : 0,
            ':ai_src'     => json_encode(array_values($aiSourceAttachmentIds), JSON_THROW_ON_ERROR),
            ':created_at' => $createdAt,
        ];

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO app_procurement_gate_votes
                    (procurement_id, gate_instance_id, user_id, on_behalf_of_user_id, is_override, vote_status,
                     conditions_text, decision_comment, form_data_json, ai_assisted,
                     ai_source_attachment_ids_json, created_at)
                 VALUES
                    (:pid, :gid, :uid, :ob_uid, :is_override, :vstatus, :cond, :comm, :form, :ai, :ai_src, :created_at)'
            );
            $stmt->execute($baseParams + [':is_override' => $isOverride ? 1 : 0]);
            return (int) $this->pdo->lastInsertId();
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '42S02' || str_contains($e->getMessage(), 'app_procurement_gate_votes')) {
                (new AppProcurementRepository($this->pdo))->ensureEnterpriseGovernanceSchema();
            }
            $stmt = $this->pdo->prepare(
                'INSERT INTO app_procurement_gate_votes
                    (procurement_id, gate_instance_id, user_id, on_behalf_of_user_id, vote_status,
                     conditions_text, decision_comment, form_data_json, ai_assisted,
                     ai_source_attachment_ids_json, created_at)
                 VALUES
                    (:pid, :gid, :uid, :ob_uid, :vstatus, :cond, :comm, :form, :ai, :ai_src, :created_at)'
            );
            $stmt->execute($baseParams);
            return (int) $this->pdo->lastInsertId();
        }
    }

    /**
     * @return list<AppProcurementGateVote>
     */
    public function findVotesByGateId(int $gateInstanceId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT v.*,
                    u_voter.first_name AS v_fn, u_voter.last_name AS v_ln,
                    u_dep.first_name AS dep_fn, u_dep.last_name AS dep_ln
             FROM app_procurement_gate_votes v
             LEFT JOIN users u_voter ON u_voter.id = v.user_id
             LEFT JOIN users u_dep ON u_dep.id = v.on_behalf_of_user_id
             WHERE v.gate_instance_id = :gid
             ORDER BY v.created_at ASC, v.id ASC'
        );
        $stmt->execute([':gid' => $gateInstanceId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateVote($row);
        }
        return $items;
    }

    /**
     * @return list<AppProcurementGateVote>
     */
    public function findVotesByProcurementId(int $procurementId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT v.*,
                    u_voter.first_name AS v_fn, u_voter.last_name AS v_ln,
                    u_dep.first_name AS dep_fn, u_dep.last_name AS dep_ln
             FROM app_procurement_gate_votes v
             LEFT JOIN users u_voter ON u_voter.id = v.user_id
             LEFT JOIN users u_dep ON u_dep.id = v.on_behalf_of_user_id
             WHERE v.procurement_id = :pid
             ORDER BY v.created_at ASC, v.id ASC'
        );
        $stmt->execute([':pid' => $procurementId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateVote($row);
        }
        return $items;
    }

    public function countApprovalsForGate(int $gateInstanceId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM app_procurement_gate_votes v
             INNER JOIN app_procurement_gate_instances g ON g.id = v.gate_instance_id
             WHERE v.gate_instance_id = :gid
               AND v.vote_status IN (\'approved\', \'approved_with_conditions\')
               AND (g.reopened_at IS NULL OR v.created_at >= g.reopened_at)'
        );
        $stmt->execute([':gid' => $gateInstanceId]);
        return (int) $stmt->fetchColumn();
    }

    public function hasUserVotedOnGate(int $gateInstanceId, int $userId): bool
    {
        // Prüft sowohl direkte Stimmabgabe als auch Vertretungsstimmen (verhindert Doppelstimme durch Prinzipal + Vertreter)
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM app_procurement_gate_votes v
             INNER JOIN app_procurement_gate_instances g ON g.id = v.gate_instance_id
             WHERE v.gate_instance_id = :gid
               AND (v.user_id = :uid_voter OR v.on_behalf_of_user_id = :uid_behalf)
               AND (g.reopened_at IS NULL OR v.created_at >= g.reopened_at)'
        );
        $stmt->execute([
            ':gid'        => $gateInstanceId,
            ':uid_voter'  => $userId,
            ':uid_behalf' => $userId,
        ]);
        return ((int) $stmt->fetchColumn()) > 0;
    }

    // =========================================================================
    // Clarifications (Rückfrage-Schleife)
    // =========================================================================

    public function insertClarification(
        int $procurementId,
        int $gateInstanceId,
        int $requestedByUserId,
        ?int $targetUserId,
        string $question,
        ?string $dueAt,
        string $createdAt
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO app_procurement_clarifications
                (procurement_id, gate_instance_id, requested_by_user_id, target_user_id,
                 question, due_at, status, created_at, updated_at)
             VALUES
                (:pid, :gid, :req_uid, :tgt_uid, :q, :due, \'open\', :created_at, :updated_at)'
        );
        $params = [
            ':pid'        => $procurementId,
            ':gid'        => $gateInstanceId,
            ':req_uid'    => $requestedByUserId,
            ':tgt_uid'    => $targetUserId,
            ':q'          => $question,
            ':due'        => $dueAt,
            ':created_at' => $createdAt,
            ':updated_at' => $createdAt,
        ];

        try {
            $stmt->execute($params);
            return (int) $this->pdo->lastInsertId();
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '42S02' || str_contains($e->getMessage(), 'app_procurement_clarifications') || (string) $e->getCode() === '42S22') {
                (new AppProcurementRepository($this->pdo))->ensureEnterpriseGovernanceSchema();
                $stmt = $this->pdo->prepare(
                    'INSERT INTO app_procurement_clarifications
                        (procurement_id, gate_instance_id, requested_by_user_id, target_user_id,
                         question, due_at, status, created_at, updated_at)
                     VALUES
                        (:pid, :gid, :req_uid, :tgt_uid, :q, :due, \'open\', :created_at, :updated_at)'
                );
                $stmt->execute($params);
                return (int) $this->pdo->lastInsertId();
            }
            throw $e;
        }
    }

    public function findClarificationById(int $id): ?AppProcurementClarification
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.*,
                    u_req.first_name AS req_fn, u_req.last_name AS req_ln,
                    u_tgt.first_name AS tgt_fn, u_tgt.last_name AS tgt_ln,
                    u_ans.first_name AS ans_fn, u_ans.last_name AS ans_ln,
                    g.gate_title
             FROM app_procurement_clarifications c
             LEFT JOIN users u_req ON u_req.id = c.requested_by_user_id
             LEFT JOIN users u_tgt ON u_tgt.id = c.target_user_id
             LEFT JOIN users u_ans ON u_ans.id = c.answered_by_user_id
             LEFT JOIN app_procurement_gate_instances g ON g.id = c.gate_instance_id
             WHERE c.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateClarification($row) : null;
    }

    /**
     * @return list<AppProcurementClarification>
     */
    public function findClarificationsByProcurementId(int $procurementId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.*,
                    u_req.first_name AS req_fn, u_req.last_name AS req_ln,
                    u_tgt.first_name AS tgt_fn, u_tgt.last_name AS tgt_ln,
                    u_ans.first_name AS ans_fn, u_ans.last_name AS ans_ln,
                    g.gate_title
             FROM app_procurement_clarifications c
             LEFT JOIN users u_req ON u_req.id = c.requested_by_user_id
             LEFT JOIN users u_tgt ON u_tgt.id = c.target_user_id
             LEFT JOIN users u_ans ON u_ans.id = c.answered_by_user_id
             LEFT JOIN app_procurement_gate_instances g ON g.id = c.gate_instance_id
             WHERE c.procurement_id = :pid
             ORDER BY c.created_at ASC, c.id ASC'
        );
        $stmt->execute([':pid' => $procurementId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateClarification($row);
        }
        return $items;
    }

    public function answerClarification(
        int $id,
        int $answeredByUserId,
        string $answer,
        int $slaPauseMinutes,
        string $answeredAt
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_clarifications
             SET answer = :ans,
                 answered_by_user_id = :uid,
                 answered_at = :ans_at,
                 sla_pause_minutes = :pause_mins,
                 status = \'answered\',
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'         => $id,
            ':ans'        => $answer,
            ':uid'        => $answeredByUserId,
            ':ans_at'     => $answeredAt,
            ':pause_mins' => $slaPauseMinutes,
            ':updated_at' => $answeredAt,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): AppProcurementGateInstance
    {
        $depsDecoded   = json_decode((string) ($row['depends_on_gate_keys_json'] ?? '[]'), true);
        $schemaDecoded = json_decode((string) ($row['form_schema_json'] ?? '[]'), true);
        $dataDecoded   = json_decode((string) ($row['form_data_json'] ?? '{}'), true);
        $aiSrcDecoded  = json_decode((string) ($row['ai_source_attachment_ids_json'] ?? '[]'), true);

        $deciderName = trim(((string) ($row['dec_fn'] ?? '')) . ' ' . ((string) ($row['dec_ln'] ?? '')));
        $deputyName  = trim(((string) ($row['dep_fn'] ?? '')) . ' ' . ((string) ($row['dep_ln'] ?? '')));
        $reopenName  = trim(((string) ($row['reo_fn'] ?? '')) . ' ' . ((string) ($row['reo_ln'] ?? '')));

        $deps = [];
        if (is_array($depsDecoded)) {
            foreach ($depsDecoded as $d) {
                if (is_string($d) && $d !== '') {
                    $deps[] = $d;
                }
            }
        }

        $aiSources = [];
        if (is_array($aiSrcDecoded)) {
            foreach ($aiSrcDecoded as $s) {
                if (is_numeric($s)) {
                    $aiSources[] = (int) $s;
                }
            }
        }

        return new AppProcurementGateInstance(
            id:                     (int) $row['id'],
            procurementId:          (int) $row['procurement_id'],
            stageKey:               (string) $row['stage_key'],
            stageTitle:             (string) $row['stage_title'],
            stageOrder:             (int) ($row['stage_order'] ?? 1),
            gateKey:                (string) $row['gate_key'],
            gateTitle:              (string) $row['gate_title'],
            gateOrder:              (int) ($row['gate_order'] ?? 1),
            dependsOnGateKeys:      $deps,
            assigneeType:           (string) ($row['assignee_type'] ?? 'role'),
            assigneeValue:          (string) ($row['assignee_value'] ?? 'agent'),
            status:                 ProcurementGateStatus::tryFrom((string) ($row['status'] ?? 'pending')) ?? ProcurementGateStatus::PENDING,
            formSchema:             is_array($schemaDecoded) ? array_values($schemaDecoded) : [],
            formData:               is_array($dataDecoded) ? $dataDecoded : [],
            conditionsText:         isset($row['conditions_text']) && $row['conditions_text'] !== '' ? (string) $row['conditions_text'] : null,
            decisionComment:        isset($row['decision_comment']) && $row['decision_comment'] !== '' ? (string) $row['decision_comment'] : null,
            aiAssisted:             ((int) ($row['ai_assisted'] ?? 0)) === 1,
            aiSourceAttachmentIds:  $aiSources,
            decidedByUserId:        isset($row['decided_by_user_id']) ? (int) $row['decided_by_user_id'] : null,
            onBehalfOfUserId:       isset($row['on_behalf_of_user_id']) ? (int) $row['on_behalf_of_user_id'] : null,
            activatedAt:            !empty($row['activated_at']) ? new DateTimeImmutable((string) $row['activated_at'], $this->utc) : null,
            decidedAt:              !empty($row['decided_at']) ? new DateTimeImmutable((string) $row['decided_at'], $this->utc) : null,
            createdAt:              new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
            updatedAt:              new DateTimeImmutable((string) ($row['updated_at'] ?? 'now'), $this->utc),
            requiredApprovalsCount: (int) ($row['required_approvals_count'] ?? 1),
            approvalsReceivedCount: (int) ($row['approvals_received_count'] ?? 0),
            slaTargetMinutes:       isset($row['sla_target_minutes']) ? (int) $row['sla_target_minutes'] : null,
            slaDueAt:               !empty($row['sla_due_at']) ? new DateTimeImmutable((string) $row['sla_due_at'], $this->utc) : null,
            targetDurationDays:     isset($row['target_duration_days']) ? (int) $row['target_duration_days'] : null,
            netProcessingMinutes:   (int) ($row['net_processing_minutes'] ?? 0),
            slaPauseMinutes:        (int) ($row['sla_pause_minutes'] ?? 0),
            escalationLevel:        (int) ($row['escalation_level'] ?? 0),
            lastEscalatedAt:        !empty($row['last_escalated_at']) ? new DateTimeImmutable((string) $row['last_escalated_at'], $this->utc) : null,
            isAdhoc:                ((int) ($row['is_adhoc'] ?? 0)) === 1,
            reopenedCount:          (int) ($row['reopened_count'] ?? 0),
            reopenedAt:             !empty($row['reopened_at']) ? new DateTimeImmutable((string) $row['reopened_at'], $this->utc) : null,
            reopenedByUserId:       isset($row['reopened_by_user_id']) ? (int) $row['reopened_by_user_id'] : null,
            decidedByName:          $deciderName !== '' ? $deciderName : null,
            onBehalfOfName:         $deputyName !== '' ? $deputyName : null,
            reopenedByName:         $reopenName !== '' ? $reopenName : null,
            isOverride:             ((int) ($row['is_override'] ?? 0)) === 1,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateVote(array $row): AppProcurementGateVote
    {
        $formDecoded  = json_decode((string) ($row['form_data_json'] ?? '{}'), true);
        $aiSrcDecoded = json_decode((string) ($row['ai_source_attachment_ids_json'] ?? '[]'), true);

        $voterName = trim(((string) ($row['v_fn'] ?? '')) . ' ' . ((string) ($row['v_ln'] ?? '')));
        $depName   = trim(((string) ($row['dep_fn'] ?? '')) . ' ' . ((string) ($row['dep_ln'] ?? '')));

        $aiSources = [];
        if (is_array($aiSrcDecoded)) {
            foreach ($aiSrcDecoded as $s) {
                if (is_numeric($s)) {
                    $aiSources[] = (int) $s;
                }
            }
        }

        return new AppProcurementGateVote(
            id:                    (int) $row['id'],
            procurementId:         (int) $row['procurement_id'],
            gateInstanceId:        (int) $row['gate_instance_id'],
            userId:                (int) $row['user_id'],
            onBehalfOfUserId:      isset($row['on_behalf_of_user_id']) ? (int) $row['on_behalf_of_user_id'] : null,
            voteStatus:            ProcurementGateStatus::tryFrom((string) $row['vote_status']) ?? ProcurementGateStatus::APPROVED,
            conditionsText:        isset($row['conditions_text']) && $row['conditions_text'] !== '' ? (string) $row['conditions_text'] : null,
            decisionComment:       isset($row['decision_comment']) && $row['decision_comment'] !== '' ? (string) $row['decision_comment'] : null,
            formData:              is_array($formDecoded) ? $formDecoded : [],
            aiAssisted:            ((int) ($row['ai_assisted'] ?? 0)) === 1,
            aiSourceAttachmentIds: $aiSources,
            createdAt:             new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
            voterName:             $voterName !== '' ? $voterName : null,
            onBehalfOfName:        $depName !== '' ? $depName : null,
            isOverride:            ((int) ($row['is_override'] ?? 0)) === 1,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateClarification(array $row): AppProcurementClarification
    {
        $reqName = trim(((string) ($row['req_fn'] ?? '')) . ' ' . ((string) ($row['req_ln'] ?? '')));
        $tgtName = trim(((string) ($row['tgt_fn'] ?? '')) . ' ' . ((string) ($row['tgt_ln'] ?? '')));
        $ansName = trim(((string) ($row['ans_fn'] ?? '')) . ' ' . ((string) ($row['ans_ln'] ?? '')));

        return new AppProcurementClarification(
            id:                (int) $row['id'],
            procurementId:     (int) $row['procurement_id'],
            gateInstanceId:    (int) $row['gate_instance_id'],
            requestedByUserId: (int) $row['requested_by_user_id'],
            targetUserId:      isset($row['target_user_id']) ? (int) $row['target_user_id'] : null,
            question:          (string) $row['question'],
            dueAt:             !empty($row['due_at']) ? new DateTimeImmutable((string) $row['due_at'], $this->utc) : null,
            status:            (string) ($row['status'] ?? 'open'),
            answer:            isset($row['answer']) && $row['answer'] !== '' ? (string) $row['answer'] : null,
            answeredByUserId:  isset($row['answered_by_user_id']) ? (int) $row['answered_by_user_id'] : null,
            answeredAt:        !empty($row['answered_at']) ? new DateTimeImmutable((string) $row['answered_at'], $this->utc) : null,
            slaPauseMinutes:   (int) ($row['sla_pause_minutes'] ?? 0),
            createdAt:         new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
            updatedAt:         new DateTimeImmutable((string) ($row['updated_at'] ?? 'now'), $this->utc),
            requestedByName:   $reqName !== '' ? $reqName : null,
            targetName:        $tgtName !== '' ? $tgtName : null,
            answeredByName:    $ansName !== '' ? $ansName : null,
            gateTitle:         isset($row['gate_title']) ? (string) $row['gate_title'] : null,
        );
    }
}
