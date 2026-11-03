<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class UserQuickLink
{
    public function __construct(
        public int $id,
        public int $userId,
        public string $title,
        public string $url,
        public string $icon = 'bookmark',
        public int $sortOrder = 0,
        public ?DateTimeImmutable $createdAt = null,
        public ?DateTimeImmutable $updatedAt = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id: (int) ($data['id'] ?? 0),
            userId: (int) ($data['user_id'] ?? 0),
            title: (string) ($data['title'] ?? ''),
            url: (string) ($data['url'] ?? ''),
            icon: !empty($data['icon']) ? (string) $data['icon'] : 'bookmark',
            sortOrder: (int) ($data['sort_order'] ?? 0),
            createdAt: !empty($data['created_at']) ? new DateTimeImmutable((string) $data['created_at']) : null,
            updatedAt: !empty($data['updated_at']) ? new DateTimeImmutable((string) $data['updated_at']) : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->userId,
            'title' => $this->title,
            'url' => $this->url,
            'icon' => $this->icon,
            'sort_order' => $this->sortOrder,
            'created_at' => $this->createdAt?->format('Y-m-d H:i:s'),
            'updated_at' => $this->updatedAt?->format('Y-m-d H:i:s'),
        ];
    }
}

