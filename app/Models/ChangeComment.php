<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class ChangeComment
{
    public function __construct(
        public int $id,
        public int $changeId,
        public int $authorId,
        public string $authorName,
        public string $authorRoleSlug,
        public string $body,
        public bool $isInternal,
        public DateTimeImmutable $createdAt,
    ) {}
}
