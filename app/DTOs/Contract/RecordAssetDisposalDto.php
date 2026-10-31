<?php
declare(strict_types=1);

namespace App\DTOs\Contract;

use DateTimeImmutable;

final readonly class RecordAssetDisposalDto
{
    public function __construct(
        public int $ciItemId,
        public DateTimeImmutable $disposalDate,
        public string $disposalCompany,
        public string $securityLevel,
        public string $certificateNumber,
        public int $disposedByUserId,
    ) {}
}

