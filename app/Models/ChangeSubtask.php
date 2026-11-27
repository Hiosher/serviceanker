<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class ChangeSubtask
{
    public function __construct(
        public int $id,
        public int $changeId,
        public string $title,
        public ?int $assignedUserId,
        public ?string $assignedUserName,
        public bool $isCompleted,
        public ?int $completedByUserId,
        public ?string $completedByUserName,
        public ?DateTimeImmutable $completedAt,
        public int $sortOrder,
        public DateTimeImmutable $createdAt,
    ) {}
}
