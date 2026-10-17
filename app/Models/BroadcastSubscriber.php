<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class BroadcastSubscriber
{
    public function __construct(
        public int $id,
        public int $broadcastId,
        public ?int $userId,
        public string $email,
        public DateTimeImmutable $createdAt,
        public ?string $userName = null,
    ) {}
}
