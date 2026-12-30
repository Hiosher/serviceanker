<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\TicketType;
use App\Enums\Urgency;

final readonly class SaveTicketTemplateDto
{
    /**
     * @param list<CustomFieldDefinitionDto> $fields
     * @param array<string, mixed>|null $workflowDefinition
     */
    public function __construct(
        public string $name,
        public string $slug,
        public TicketType $templateType,
        public string $category,
        public string $description,
        public ?string $defaultTitlePrefix = null,
        public ?string $defaultDescriptionTemplate = null,
        public array $fields = [],
        public Impact $defaultImpact = Impact::LOW,
        public Urgency $defaultUrgency = Urgency::MEDIUM,
        public bool $requiresApproval = false,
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
        /** @var list<array{title: string, assigned_group: string}> */
        public array $subtaskTemplates = [],
        public bool $isSlaEnabled = true,
        public bool $allowCoRequesters = true,
        public bool $allowOnBehalfOf = true,
        public ?int $intakeAreaId = null,
    ) {}
}
