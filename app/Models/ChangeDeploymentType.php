<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ChangeRiskLevel;
use DateTimeImmutable;

/**
 * Verwaltbarer Ausbringungstyp für Changes (z. B. Intune/SCCM, GPO, Cloud/M365, CI/CD).
 */
final readonly class ChangeDeploymentType
{
    public function __construct(
        public int $id,
        public string $slug,
        public string $name,
        public ?string $description,
        public string $icon,
        public ChangeRiskLevel $defaultRiskLevel,
        public bool $requiresCabByDefault,
        public int $sortOrder,
        public bool $isActive,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}
