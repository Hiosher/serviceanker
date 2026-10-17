<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class ReprocessIngestLogDto
{
    public function __construct(
        public int $logId,
        public ?int $targetServiceCenterId = null,
        public ?string $customComment = null,
    ) {}
}
