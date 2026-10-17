<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class RetryMailQueueBatchDto
{
    /**
     * @param list<int> $queueIds
     */
    public function __construct(
        public array $queueIds,
    ) {}
}
