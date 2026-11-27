<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkflowStepStatus;
use App\Enums\WorkflowStepType;
use DateTimeImmutable;

final readonly class ChangeWorkflowStep
{
    /**
     * @param list<string> $dependsOn
     * @param array<string, mixed> $config
     */
    public function __construct(
        public int $id,
        public int $changeId,
        public string $stepKey,
        public string $name,
        public WorkflowStepType $stepType,
        public WorkflowStepStatus $status,
        public array $dependsOn = [],
        public bool $isVisibleToRequester = true,
        public array $config = [],
        public ?string $linkedEntityType = null,
        public ?int $linkedEntityId = null,
        public ?DateTimeImmutable $startedAt = null,
        public ?DateTimeImmutable $completedAt = null,
        public ?DateTimeImmutable $createdAt = null,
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
}
