<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ChangeRiskLevel;

final readonly class SaveDeploymentTypeDto
{
    public function __construct(
        public string $name,
        public string $slug,
        public ?string $description,
        public string $icon = 'layers',
        public ChangeRiskLevel $defaultRiskLevel = ChangeRiskLevel::MEDIUM,
        public bool $requiresCabByDefault = false,
        public int $sortOrder = 100,
        public bool $isActive = true,
    ) {}
}
