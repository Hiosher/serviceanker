<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class CreateChangeSubtaskDto
{
    public function __construct(
        public int $changeId,
        public string $title,
        public ?int $assignedUserId = null,
        public int $sortOrder = 100,
    ) {}
}
