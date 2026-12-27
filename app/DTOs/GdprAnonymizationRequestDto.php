<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class GdprAnonymizationRequestDto
{
    public function __construct(
        public int $retentionDays = 365,
        public bool $dryRun = false,
        public int $triggeredByUserId = 0,
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = 'CLI/Cron',
    ) {}
}
