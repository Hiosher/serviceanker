<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CiAccessControlStatus;

final readonly class UpdateCiAccessControlDto
{
    public function __construct(
        public int $ciId,
        public CiAccessControlStatus $status,
        public ?string $reason = null,
    ) {}
}
