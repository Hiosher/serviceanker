<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Urgency;
use DateTimeImmutable;

/**
 * Eigenständige Change-Vorlage (Standard-Change / Normal-Change / Notfallpatch, F-071).
 */
final readonly class ChangeTemplate
{
    /**
     * @param list<array<string, mixed>> $formSchema
     * @param list<array<string, mixed>> $workflowDefinition
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public string $category,
        public ?string $description,
        public array $formSchema,
        public array $workflowDefinition,
        public bool $requiresApproval,
        public ChangeCategory $defaultChangeCategory,
        public ChangeTargetType $defaultTargetType,
        public ?int $defaultDeploymentTypeId,
        public ChangeRiskLevel $defaultRiskLevel,
        public Impact $defaultImpact,
        public Urgency $defaultUrgency,
        public ?string $defaultRollbackTemplate,
        public ?string $defaultTestPlanTemplate,
        public bool $isPublic,
        public bool $isActive,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $defaultDeploymentTypeName = null,
    ) {}
}
