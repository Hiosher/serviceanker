<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\Procurement\ProcurementKpiSummaryDto;
use App\DTOs\Procurement\ProcurementReportingFilterDto;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\AppProcurementSlaPause;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class AppProcurementSlaRepository
{
    private DateTimeZone $utc;

    public function __construct(private PDO $pdo)
    {
        $this->utc = new DateTimeZone('UTC');
    }

    public function insertPause(
        int $procurementId,
        ?int $gateInstanceId,
        string $pauseReason,
        ?int $clarificationId,
        DateTimeImmutable $startedAt
    ): int {
        $nowStr = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $startedStr = $startedAt->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare(
            'INSERT INTO app_procurement_sla_pauses
                (procurement_id, gate_instance_id, pause_reason, clarification_id, started_at, net_paused_minutes, created_at, updated_at)
             VALUES
                (:proc_id, :gate_id, :reason, :clar_id, :started_at, 0, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':proc_id'    => $procurementId,
            ':gate_id'    => $gateInstanceId,
            ':reason'     => $pauseReason,
            ':clar_id'    => $clarificationId,
            ':started_at' => $startedStr,
            ':created_at' => $nowStr,
            ':updated_at' => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function closePause(int $pauseId, DateTimeImmutable $endedAt, int $netPausedMinutes): void
    {
        $nowStr   = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $endedStr = $endedAt->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_sla_pauses
             SET ended_at = :ended_at,
                 net_paused_minutes = :net_minutes,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'          => $pauseId,
            ':ended_at'    => $endedStr,
            ':net_minutes' => max(0, $netPausedMinutes),
            ':updated_at'  => $nowStr,
        ]);
    }

    public function findOpenClarificationPause(int $clarificationId): ?AppProcurementSlaPause
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM app_procurement_sla_pauses
             WHERE clarification_id = :clar_id AND ended_at IS NULL
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([':clar_id' => $clarificationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydratePause($row) : null;
    }

    public function findOpenPauseByGateId(int $gateInstanceId): ?AppProcurementSlaPause
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM app_procurement_sla_pauses
             WHERE gate_instance_id = :gate_id AND ended_at IS NULL
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([':gate_id' => $gateInstanceId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydratePause($row) : null;
    }

    /**
     * @return list<AppProcurementSlaPause>
     */
    public function findPausesByProcurementId(int $procurementId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM app_procurement_sla_pauses
             WHERE procurement_id = :proc_id
             ORDER BY started_at ASC'
        );
        $stmt->execute([':proc_id' => $procurementId]);
        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydratePause($row);
        }
        return $items;
    }

    /**
     * @return list<AppProcurementSlaPause>
     */
    public function findPausesByGateId(int $gateInstanceId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM app_procurement_sla_pauses
             WHERE gate_instance_id = :gate_id
             ORDER BY started_at ASC'
        );
        $stmt->execute([':gate_id' => $gateInstanceId]);
        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydratePause($row);
        }
        return $items;
    }

    public function updateGateSlaData(
        int $gateId,
        int $netMinutes,
        int $pauseMinutes,
        ?DateTimeImmutable $slaDueAt = null,
        ?int $escalationLevel = null,
        ?DateTimeImmutable $lastEscalatedAt = null
    ): void {
        $nowStr = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $dueStr = $slaDueAt?->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $escStr = $lastEscalatedAt?->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $extraSql = '';
        $baseParams = [
            ':gate_id' => $gateId,
            ':net_min' => max(0, $netMinutes),
            ':now'     => $nowStr,
        ];

        if ($slaDueAt !== null) {
            $extraSql .= ', sla_due_at = :sla_due_at';
            $baseParams[':sla_due_at'] = $dueStr;
        }
        if ($escalationLevel !== null) {
            $extraSql .= ', escalation_level = :esc_level';
            $baseParams[':esc_level'] = $escalationLevel;
        }
        if ($lastEscalatedAt !== null) {
            $extraSql .= ', last_escalated_at = :last_esc';
            $baseParams[':last_esc'] = $escStr;
        }

        try {
            $sql = 'UPDATE app_procurement_gate_instances
                    SET net_processing_minutes = :net_min,
                        sla_pause_minutes = :pause_min' . $extraSql . ', updated_at = :now WHERE id = :gate_id';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(array_merge($baseParams, [':pause_min' => max(0, $pauseMinutes)]));
        } catch (\Throwable) {
            $sql = 'UPDATE app_procurement_gate_instances
                    SET net_processing_minutes = :net_min' . $extraSql . ', updated_at = :now WHERE id = :gate_id';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($baseParams);
        }
    }

    public function updateRequestSlaData(
        int $requestId,
        ?DateTimeImmutable $slaDueAt,
        int $applicantWaitMinutes,
        ?int $escalationLevel = null,
        ?DateTimeImmutable $lastEscalatedAt = null
    ): void {
        $nowStr = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $dueStr = $slaDueAt?->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $escStr = $lastEscalatedAt?->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $sql = 'UPDATE app_procurement_requests
                SET total_applicant_wait_minutes = :wait_min';
        $params = [
            ':req_id'   => $requestId,
            ':wait_min' => max(0, $applicantWaitMinutes),
        ];

        if ($slaDueAt !== null) {
            $sql .= ', sla_due_at = :sla_due_at';
            $params[':sla_due_at'] = $dueStr;
        }
        if ($escalationLevel !== null) {
            $sql .= ', sla_escalation_level = :esc_level';
            $params[':esc_level'] = $escalationLevel;
        }
        if ($lastEscalatedAt !== null) {
            $sql .= ', last_sla_escalated_at = :last_esc';
            $params[':last_esc'] = $escStr;
        }

        $sql .= ', updated_at = :now WHERE id = :req_id';
        $params[':now'] = $nowStr;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    /**
     * @return list<AppProcurementSlaPause>
     */
    public function findOpenVendorPausesByProcurementId(int $procurementId, ?int $gateInstanceId = null): array
    {
        $sql = 'SELECT * FROM app_procurement_sla_pauses
                WHERE procurement_id = :proc_id
                  AND pause_reason = :reason
                  AND ended_at IS NULL';
        $params = [
            ':proc_id' => $procurementId,
            ':reason'  => 'waiting_for_vendor',
        ];

        if ($gateInstanceId !== null) {
            $sql .= ' AND (gate_instance_id = :gate_id OR gate_instance_id IS NULL)';
            $params[':gate_id'] = $gateInstanceId;
        }

        $sql .= ' ORDER BY started_at ASC, id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydratePause($row);
        }

        return $items;
    }

    public function hasOpenVendorPause(int $procurementId, ?int $gateInstanceId = null): bool
    {
        if ($gateInstanceId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM app_procurement_sla_pauses
                 WHERE procurement_id = :proc_id
                   AND gate_instance_id = :gate_id
                   AND pause_reason = :reason
                   AND ended_at IS NULL
                 LIMIT 1'
            );
            $stmt->execute([
                ':proc_id' => $procurementId,
                ':gate_id' => $gateInstanceId,
                ':reason'  => 'waiting_for_vendor',
            ]);
            return $stmt->fetchColumn() !== false;
        }

        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM app_procurement_sla_pauses
             WHERE procurement_id = :proc_id
               AND gate_instance_id IS NULL
               AND pause_reason = :reason
               AND ended_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([
            ':proc_id' => $procurementId,
            ':reason'  => 'waiting_for_vendor',
        ]);
        return $stmt->fetchColumn() !== false;
    }

    public function updateRequestVendorPauseState(
        int $requestId,
        ?DateTimeImmutable $slaPausedAt,
        int $totalSlaPauseMinutes,
        ?DateTimeImmutable $slaDueAt = null
    ): void {
        $nowStr    = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $pausedStr = $slaPausedAt?->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $sql = 'UPDATE app_procurement_requests
                SET sla_paused_at = :paused_at,
                    total_sla_pause_minutes = :total_pause';
        $params = [
            ':req_id'      => $requestId,
            ':paused_at'   => $pausedStr,
            ':total_pause' => max(0, $totalSlaPauseMinutes),
        ];

        if ($slaDueAt !== null) {
            $sql .= ', sla_due_at = :sla_due_at';
            $params[':sla_due_at'] = $slaDueAt->setTimezone($this->utc)->format('Y-m-d H:i:s');
        }

        $sql .= ', updated_at = :now WHERE id = :req_id';
        $params[':now'] = $nowStr;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydratePause(array $row): AppProcurementSlaPause
    {
        return new AppProcurementSlaPause(
            id:                (int) $row['id'],
            procurementId:     (int) $row['procurement_id'],
            gateInstanceId:    isset($row['gate_instance_id']) ? (int) $row['gate_instance_id'] : null,
            pauseReason:       (string) $row['pause_reason'],
            clarificationId:   isset($row['clarification_id']) ? (int) $row['clarification_id'] : null,
            startedAt:         new DateTimeImmutable((string) $row['started_at'], $this->utc),
            endedAt:           !empty($row['ended_at']) ? new DateTimeImmutable((string) $row['ended_at'], $this->utc) : null,
            netPausedMinutes:  (int) ($row['net_paused_minutes'] ?? 0),
            createdAt:         new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
            updatedAt:         new DateTimeImmutable((string) ($row['updated_at'] ?? 'now'), $this->utc),
        );
    }
}
