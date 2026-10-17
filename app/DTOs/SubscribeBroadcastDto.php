<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class SubscribeBroadcastDto
{
    public function __construct(
        public int $broadcastId,
        public ?int $userId,
        public string $email,
    ) {}
}
