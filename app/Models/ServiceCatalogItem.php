<?php
declare(strict_types=1);

namespace App\Models;

use App\DTOs\WorkflowStepDefinitionDto;
use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use DateTimeImmutable;

final readonly class ServiceCatalogItem
{
    /**
     * @param list<array{
     *     name: string,
     *     key?: string,
     *     label: string,
     *     type: string,
     *     required: bool,
     *     options?: list<string>,
     *     placeholder?: string,
     *     maxLength?: int
     * }> $formSchema
     * @param array<string, mixed>|null $workflowDefinition
     */
    public function __construct(
        public int $id,
        public string $slug,
        public string $name,
        public string $category,
        public string $description,
        public array $formSchema,
        public Impact $defaultImpact,
        public Urgency $defaultUrgency,
        public Priority $defaultPriority,
        public bool $requiresApproval,
        public bool $isActive,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public TicketType $templateType = TicketType::SERVICE_REQUEST,
        public ?string $defaultTitlePrefix = null,
        public ?string $defaultDescriptionTemplate = null,
        public bool $isPublic = true,
        public int $sortOrder = 100,
        public ?int $defaultServiceCenterId = null,
        public ?string $keywords = null,
        public bool $isCsatEnabled = false,
        public ?array $workflowDefinition = null,
        public ?ChangeCategory $defaultChangeCategory = null,
        public ?ChangeTargetType $defaultTargetType = null,
        public ?int $defaultDeploymentTypeId = null,
        public ?ChangeRiskLevel $defaultRiskLevel = null,
        public ?string $defaultRollbackTemplate = null,
        public ?string $defaultTestPlanTemplate = null,
        public array $subtaskTemplates = [],
        public bool $isSlaEnabled = true,
        public bool $allowCoRequesters = true,
        public bool $allowOnBehalfOf = true,
        public ?int $intakeAreaId = null,
        public ?string $intakeAreaName = null,
    ) {}

    /**
     * @return list<WorkflowStepDefinitionDto>
     */
    public function getWorkflowSteps(): array
    {
        if ($this->workflowDefinition === null) {
            return [];
        }

        $rawSteps = $this->workflowDefinition['steps'] ?? $this->workflowDefinition;
        if (!is_array($rawSteps)) {
            return [];
        }

        $steps = [];
        foreach ($rawSteps as $step) {
            if (is_array($step)) {
                $steps[] = WorkflowStepDefinitionDto::fromArray($step);
            }
        }

        usort($steps, fn(WorkflowStepDefinitionDto $a, WorkflowStepDefinitionDto $b): int => $a->stepNumber <=> $b->stepNumber);

        return $steps;
    }
}
