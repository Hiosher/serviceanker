<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class TicketSubtask
{
    public function __construct(
        public int $id,
        public int $ticketId,
        public string $title,
        public string $assignedGroup,
        public bool $isCompleted,
        public ?int $completedByUserId,
        public ?string $completedByUserName,
        public ?DateTimeImmutable $completedAt,
        public DateTimeImmutable $createdAt,
    ) {}
}
