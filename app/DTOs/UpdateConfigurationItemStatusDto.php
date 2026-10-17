<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CiStatus;

final readonly class UpdateConfigurationItemStatusDto
{
    public function __construct(
        public int $ciId,
        public CiStatus $status,
        public ?string $reason,
        public int $userId,
    ) {}
}
