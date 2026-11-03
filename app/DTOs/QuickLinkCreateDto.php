<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class QuickLinkCreateDto
{
    public function __construct(
        public int $userId,
        public string $title,
        public string $url,
        public string $icon = 'bookmark',
        public int $sortOrder = 0,
    ) {}
}

