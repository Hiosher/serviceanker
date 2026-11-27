<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class AddChangeCommentDto
{
    public function __construct(
        public int $changeId,
        public int $authorId,
        public string $body,
        public bool $isInternal = false,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
