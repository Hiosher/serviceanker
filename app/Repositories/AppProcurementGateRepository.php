<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ProcurementGateStatus;
use App\Models\AppProcurementGateInstance;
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
                    u_dep.first_name AS dep_fn, u_dep.last_name AS dep_ln
             FROM app_procurement_gate_instances g
             LEFT JOIN users u_dec ON u_dec.id = g.decided_by_user_id
             LEFT JOIN users u_dep ON u_dep.id = g.on_behalf_of_user_id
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
                    u_dep.first_name AS dep_fn, u_dep.last_name AS dep_ln
             FROM app_procurement_gate_instances g
             LEFT JOIN users u_dec ON u_dec.id = g.decided_by_user_id
             LEFT JOIN users u_dep ON u_dep.id = g.on_behalf_of_user_id
             WHERE g.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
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
                 depends_on_gate_keys_json, assignee_type, assignee_value, status, form_schema_json,
                 form_data_json, conditions_text, decision_comment, ai_assisted, ai_source_attachment_ids_json,
                 activated_at, decided_at, created_at, updated_at)
             VALUES
                (:procurement_id, :stage_key, :stage_title, :stage_order, :gate_key, :gate_title, :gate_order,
                 :depends_on_gate_keys_json, :assignee_type, :assignee_value, :status, :form_schema_json,
                 :form_data_json, :conditions_text, :decision_comment, :ai_assisted, :ai_source_attachment_ids_json,
                 :activated_at, :decided_at, :created_at, :updated_at)'
        );
        $stmt->execute($data);

        return (int) $this->pdo->lastInsertId();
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
        int $decidedByUserId,
        ?int $onBehalfOfUserId,
        ?string $decidedAt,
        string $updatedAt
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_gate_instances
             SET status = :status,
                 form_data_json = :form_data,
                 conditions_text = :conditions,
                 decision_comment = :comment,
                 ai_assisted = :ai_assisted,
                 ai_source_attachment_ids_json = :ai_sources,
                 decided_by_user_id = :decided_by,
                 on_behalf_of_user_id = :on_behalf,
                 decided_at = :decided_at,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'          => $id,
            ':status'      => $status->value,
            ':form_data'   => json_encode($formData, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':conditions'  => $conditionsText,
            ':comment'     => $decisionComment,
            ':ai_assisted' => $aiAssisted ? 1 : 0,
            ':ai_sources'  => json_encode(array_values($aiSourceAttachmentIds), JSON_THROW_ON_ERROR),
            ':decided_by'  => $decidedByUserId,
            ':on_behalf'   => $onBehalfOfUserId,
            ':decided_at'  => $decidedAt,
            ':updated_at'  => $updatedAt,
        ]);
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
            id:                    (int) $row['id'],
            procurementId:         (int) $row['procurement_id'],
            stageKey:              (string) $row['stage_key'],
            stageTitle:            (string) $row['stage_title'],
            stageOrder:            (int) ($row['stage_order'] ?? 1),
            gateKey:               (string) $row['gate_key'],
            gateTitle:             (string) $row['gate_title'],
            gateOrder:             (int) ($row['gate_order'] ?? 1),
            dependsOnGateKeys:     $deps,
            assigneeType:          (string) ($row['assignee_type'] ?? 'role'),
            assigneeValue:         (string) ($row['assignee_value'] ?? 'agent'),
            status:                ProcurementGateStatus::tryFrom((string) ($row['status'] ?? 'pending')) ?? ProcurementGateStatus::PENDING,
            formSchema:            is_array($schemaDecoded) ? array_values($schemaDecoded) : [],
            formData:              is_array($dataDecoded) ? $dataDecoded : [],
            conditionsText:        isset($row['conditions_text']) && $row['conditions_text'] !== '' ? (string) $row['conditions_text'] : null,
            decisionComment:       isset($row['decision_comment']) && $row['decision_comment'] !== '' ? (string) $row['decision_comment'] : null,
            aiAssisted:            ((int) ($row['ai_assisted'] ?? 0)) === 1,
            aiSourceAttachmentIds: $aiSources,
            decidedByUserId:       isset($row['decided_by_user_id']) ? (int) $row['decided_by_user_id'] : null,
            onBehalfOfUserId:      isset($row['on_behalf_of_user_id']) ? (int) $row['on_behalf_of_user_id'] : null,
            activatedAt:           !empty($row['activated_at']) ? new DateTimeImmutable((string) $row['activated_at'], $this->utc) : null,
            decidedAt:             !empty($row['decided_at']) ? new DateTimeImmutable((string) $row['decided_at'], $this->utc) : null,
            createdAt:             new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
            updatedAt:             new DateTimeImmutable((string) ($row['updated_at'] ?? 'now'), $this->utc),
            decidedByName:         $deciderName !== '' ? $deciderName : null,
            onBehalfOfName:        $deputyName !== '' ? $deputyName : null,
        );
    }
}

