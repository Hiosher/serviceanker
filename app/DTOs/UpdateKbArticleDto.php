<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class UpdateKbArticleDto
{
    public function __construct(
        public int $articleId,
        public string $title,
        public string $category,
        public string $content,
        public ?string $solution,
        public bool $isPublic,
        public int $actorUserId,
        public ?string $keywords = null,
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = 'Web',
    ) {}
}
