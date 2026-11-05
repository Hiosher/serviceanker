<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class UpdateDualControlPermissionsDto
{
    /**
     * @param list<string> $dualControlSlugs
     */
    public function __construct(
        public int $actorUserId,
        public array $dualControlSlugs,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}

