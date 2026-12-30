<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceCenterSupportLevel;
use DateTimeImmutable;

/**
 * Repräsentiert ein Service-Center / eine Organisationseinheit (IT, Orga, HR etc.) im ESM (F-002).
 */
final readonly class ServiceCenter
{
    public function __construct(
        public int $id,
        public string $slug,
        public string $codePrefix,
        public string $name,
        public ?string $description = null,
        public ?string $contactEmail = null,
        public ?int $defaultSlaProfileId = null,
        public bool $isConfidential = false,
        public bool $isActive = true,
        public ?DateTimeImmutable $createdAt = null,
        public ?DateTimeImmutable $updatedAt = null,
        public int $assignedAgentCount = 0,
        public int $openTicketCount = 0,
        public bool $isCsatEnabled = false,
        public ?DateTimeImmutable $decommissionedAt = null,
        public ?int $decommissionedByUserId = null,
        public ?string $decommissionReason = null,
        public bool $aiEnabled = true,
        public int $leadCount = 0,
        public bool $allowRequesterCoRequesters = true,
        public ServiceCenterSupportLevel $supportLevel = ServiceCenterSupportLevel::FIRST_LEVEL,
    ) {}

    public function isFirstLevel(): bool
    {
        return $this->supportLevel->isFirstLevel();
    }

    public function isSecondLevel(): bool
    {
        return $this->supportLevel->isSecondLevel();
    }

    public function isDecommissioned(): bool
    {
        return !$this->isActive || $this->decommissionedAt !== null;
    }
}
