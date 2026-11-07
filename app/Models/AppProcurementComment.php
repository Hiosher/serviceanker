<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class AppProcurementComment
{
    public function __construct(
        public int $id,
        public int $procurementId,
        public ?int $gateInstanceId,
        public int $userId,
        public string $commentType,
        public bool $isInternal,
        public string $body,
        public DateTimeImmutable $createdAt,
        public ?string $authorName = null,
        public ?string $gateTitle = null,
    ) {}
}

