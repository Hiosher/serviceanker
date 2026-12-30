<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\LocationType;

final readonly class UpdateLocationDto
{
    public function __construct(
        public int $id,
        public ?int $parentId,
        public LocationType $type,
        public string $name,
        public ?string $code = null,
        public ?string $description = null,
        public int $sortOrder = 100,
        public bool $isActive = true,
        public int $actorUserId = 0,
        public string $ipAddress = '',
        public string $userAgent = '',
    ) {}
}
