<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class QuickLinkUpdateDto
{
    public function __construct(
        public int $id,
        public int $userId,
        public string $title,
        public string $url,
        public string $icon = 'bookmark',
        public int $sortOrder = 0,
    ) {}
}

