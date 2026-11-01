<?php
declare(strict_types=1);

namespace App\DTOs\Scim;

final readonly class CreateScimGroupMappingDto
{
    public function __construct(
        public string $scimGroupName,
        public int $targetRoleId,
        public ?int $targetServiceCenterId = null,
    ) {}
}

