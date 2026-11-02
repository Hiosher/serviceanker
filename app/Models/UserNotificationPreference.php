<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class UserNotificationPreference
{
    public function __construct(
        public int $id,
        public int $userId,
        public string $eventKey,
        public bool $emailEnabled,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'            => $this->id,
            'user_id'       => $this->userId,
            'event_key'     => $this->eventKey,
            'email_enabled' => $this->emailEnabled,
            'created_at'    => $this->createdAt->format(DateTimeImmutable::ATOM),
            'updated_at'    => $this->updatedAt->format(DateTimeImmutable::ATOM),
        ];
    }
}

