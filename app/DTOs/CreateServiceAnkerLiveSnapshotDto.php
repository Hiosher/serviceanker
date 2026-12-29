<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class CreateServiceAnkerLiveSnapshotDto
{
    public function __construct(
        public string $name,
        public ?string $snapshotDate = null,
        public bool $includeRoles = true,
        public bool $includeServiceCenters = true,
        public bool $includeCustomGroups = true,
        public bool $includeInactiveUsers = false,
        public ?string $notes = null,
    ) {}
}
