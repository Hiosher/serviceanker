<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class GlobalSearchResultItemDto
{
    public function __construct(
        public string $category,
        public string $title,
        public string $subtitle,
        public string $url,
        public string $badge = '',
        public string $icon = 'search',
    ) {}

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'category' => $this->category,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'url' => $this->url,
            'badge' => $this->badge,
            'icon' => $this->icon,
        ];
    }
}

