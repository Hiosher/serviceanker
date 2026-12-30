<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Models\IncidentIntakeArea;

/**
 * DTO für das Anlegen und Bearbeiten eines Störungs-Einstiegsbereichs (Admin-only, F-127).
 */
final readonly class SaveIncidentIntakeAreaDto
{
    /**
     * @param list<string> $ciTypes
     */
    public function __construct(
        public ?int $id,
        public string $name,
        public string $slug = '',
        public ?string $description = null,
        public string $icon = IncidentIntakeArea::DEFAULT_ICON,
        public array $ciTypes = [],
        public ?int $defaultServiceCenterId = null,
        public int $sortOrder = 100,
        public bool $isActive = true,
        public int $actorUserId = 0,
        public string $ipAddress = '',
        public string $userAgent = '',
    ) {}
}
