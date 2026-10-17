<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class GdprAnonymizationRequestDto
{
    public function __construct(
        public int $retentionDays = 365,
        public bool $dryRun = false,
        public int $triggeredByUserId = 0,
    ) {}
}
