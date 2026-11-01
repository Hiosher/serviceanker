<?php
declare(strict_types=1);

namespace App\DTOs\Scim;

final readonly class ScimPatchOperationDto
{
    public function __construct(
        public string $op,
        public ?string $path,
        public mixed $value,
    ) {}
}

