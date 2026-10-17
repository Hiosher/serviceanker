<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class CancelMailQueueItemDto
{
    public function __construct(
        public int $queueId,
        public ?string $reason = null,
    ) {}
}
