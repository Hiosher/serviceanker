<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkflowStepStatus;
use App\Enums\WorkflowStepType;
use DateTimeImmutable;

final readonly class TicketWorkflowStep
{
    /**
     * @param list<string> $dependsOn
     * @param array<string, mixed> $config
     */
    public function __construct(
        public int $id,
        public int $ticketId,
        public string $stepKey,
        public string $name,
        public WorkflowStepType $stepType,
        public WorkflowStepStatus $status,
        public array $dependsOn = [],
        public bool $isVisibleToRequester = true,
        public array $config = [],
        public ?string $linkedEntityType = null,
        public ?int $linkedEntityId = null,
        public ?string $errorMessage = null,
        public ?DateTimeImmutable $completedAt = null,
        public ?DateTimeImmutable $createdAt = null,
        public ?DateTimeImmutable $updatedAt = null,
    ) {}

    public function isPending(): bool
    {
        return $this->status === WorkflowStepStatus::IN_PROGRESS;
    }

    public function isWaiting(): bool
    {
        return $this->status === WorkflowStepStatus::WAITING;
    }

    public function isCompleted(): bool
    {
        return $this->status === WorkflowStepStatus::COMPLETED;
    }

    public function isFailedOrAborted(): bool
    {
        return $this->status === WorkflowStepStatus::FAILED || $this->status === WorkflowStepStatus::ABORTED;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $rawDependsOn = $data['depends_on'] ?? [];
        if (is_string($rawDependsOn)) {
            $decoded = json_decode($rawDependsOn, true);
            $rawDependsOn = is_array($decoded) ? $decoded : [];
        }

        $rawConfig = $data['config'] ?? [];
        if (is_string($rawConfig)) {
            $decoded = json_decode($rawConfig, true);
            $rawConfig = is_array($decoded) ? $decoded : [];
        }

        $rawType = (string) ($data['step_type'] ?? 'approval');
        $stepType = WorkflowStepType::tryFrom($rawType) ?? WorkflowStepType::APPROVAL;

        $rawStatus = (string) ($data['status'] ?? 'waiting');
        $status = WorkflowStepStatus::tryFrom($rawStatus) ?? WorkflowStepStatus::WAITING;

        return new self(
            id:                     (int) $data['id'],
            ticketId:               (int) $data['ticket_id'],
            stepKey:                (string) $data['step_key'],
            name:                   (string) $data['name'],
            stepType:               $stepType,
            status:                 $status,
            dependsOn:              is_array($rawDependsOn) ? array_values($rawDependsOn) : [],
            isVisibleToRequester:   !empty($data['is_visible_to_requester']),
            config:                 is_array($rawConfig) ? $rawConfig : [],
            linkedEntityType:       isset($data['linked_entity_type']) && trim((string) $data['linked_entity_type']) !== '' ? (string) $data['linked_entity_type'] : null,
            linkedEntityId:         isset($data['linked_entity_id']) && is_numeric($data['linked_entity_id']) ? (int) $data['linked_entity_id'] : null,
            errorMessage:           isset($data['error_message']) && trim((string) $data['error_message']) !== '' ? (string) $data['error_message'] : null,
            completedAt:            !empty($data['completed_at']) ? new DateTimeImmutable((string) $data['completed_at']) : null,
            createdAt:              !empty($data['created_at']) ? new DateTimeImmutable((string) $data['created_at']) : null,
            updatedAt:              !empty($data['updated_at']) ? new DateTimeImmutable((string) $data['updated_at']) : null,
        );
    }
}
