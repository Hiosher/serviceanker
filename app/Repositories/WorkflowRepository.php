<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\WorkflowStepStatus;
use App\Enums\WorkflowStepType;
use App\Models\TicketWorkflowStep;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class WorkflowRepository
{
    private DateTimeZone $utc;

    public function __construct(private readonly ?PDO $pdo = null)
    {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @param list<string> $dependsOn
     * @param array<string, mixed> $config
     */
    public function insertStep(
        int $ticketId,
        string $stepKey,
        string $name,
        WorkflowStepType $stepType,
        WorkflowStepStatus $status,
        array $dependsOn,
        bool $isVisibleToRequester,
        array $config = [],
        ?string $linkedEntityType = null,
        ?int $linkedEntityId = null,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_workflow_steps` (
                `ticket_id`,
                `step_key`,
                `name`,
                `step_type`,
                `status`,
                `depends_on`,
                `is_visible_to_requester`,
                `config`,
                `linked_entity_type`,
                `linked_entity_id`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :ticket_id,
                :step_key,
                :name,
                :step_type,
                :status,
                :depends_on,
                :is_visible_to_requester,
                :config,
                :linked_entity_type,
                :linked_entity_id,
                UTC_TIMESTAMP(),
                UTC_TIMESTAMP()
            )
        ");

        $stmt->execute([
            ':ticket_id'               => $ticketId,
            ':step_key'                => $stepKey,
            ':name'                    => $name,
            ':step_type'               => $stepType->value,
            ':status'                  => $status->value,
            ':depends_on'              => json_encode($dependsOn, JSON_UNESCAPED_UNICODE),
            ':is_visible_to_requester' => $isVisibleToRequester ? 1 : 0,
            ':config'                  => json_encode($config, JSON_UNESCAPED_UNICODE),
            ':linked_entity_type'      => $linkedEntityType,
            ':linked_entity_id'        => $linkedEntityId,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<TicketWorkflowStep>
     */
    public function findStepsByTicketId(int $ticketId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `ticket_workflow_steps`
            WHERE `ticket_id` = :ticket_id
            ORDER BY `id` ASC
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $steps = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $steps[] = TicketWorkflowStep::fromArray($row);
        }

        return $steps;
    }

    public function findStepById(int $stepId): ?TicketWorkflowStep
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `ticket_workflow_steps`
            WHERE `id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $stepId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? TicketWorkflowStep::fromArray($row) : null;
    }

    public function findStepByTicketAndKey(int $ticketId, string $stepKey): ?TicketWorkflowStep
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `ticket_workflow_steps`
            WHERE `ticket_id` = :ticket_id AND `step_key` = :step_key
            LIMIT 1
        ");
        $stmt->execute([
            ':ticket_id' => $ticketId,
            ':step_key'  => $stepKey,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? TicketWorkflowStep::fromArray($row) : null;
    }

    public function findStepByLinkedEntity(string $entityType, int $entityId): ?TicketWorkflowStep
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `ticket_workflow_steps`
            WHERE `linked_entity_type` = :entity_type AND `linked_entity_id` = :entity_id
            LIMIT 1
        ");
        $stmt->execute([
            ':entity_type' => $entityType,
            ':entity_id'   => $entityId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? TicketWorkflowStep::fromArray($row) : null;
    }

    public function updateStepStatus(
        int $stepId,
        WorkflowStepStatus $status,
        ?DateTimeImmutable $completedAt = null,
        ?string $errorMessage = null,
    ): void {
        $completedAtStr = $completedAt?->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `ticket_workflow_steps`
            SET `status` = :status,
                `completed_at` = :completed_at,
                `error_message` = :error_message,
                `updated_at` = UTC_TIMESTAMP()
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'            => $stepId,
            ':status'        => $status->value,
            ':completed_at'  => $completedAtStr,
            ':error_message' => $errorMessage,
        ]);
    }

    public function updateStepLinkedEntity(int $stepId, string $entityType, int $entityId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_workflow_steps`
            SET `linked_entity_type` = :entity_type,
                `linked_entity_id`   = :entity_id,
                `updated_at`         = UTC_TIMESTAMP()
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'          => $stepId,
            ':entity_type' => $entityType,
            ':entity_id'   => $entityId,
        ]);
    }
}
