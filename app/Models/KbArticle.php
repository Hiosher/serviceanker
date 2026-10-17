<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class KbArticle
{
    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        public string $category,
        public string $content,
        public ?string $solution,
        public bool $isPublic,
        public int $authorId,
        public ?string $authorName,
        public int $viewCount,
        public int $helpfulCount,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $keywords = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $authorName = null;
        if (!empty($data['first_name']) || !empty($data['last_name'])) {
            $authorName = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
        } elseif (!empty($data['author_name'])) {
            $authorName = (string) $data['author_name'];
        }

        return new self(
            id: (int) $data['id'],
            title: (string) $data['title'],
            slug: (string) $data['slug'],
            category: (string) $data['category'],
            content: (string) $data['content'],
            solution: isset($data['solution']) && $data['solution'] !== null ? (string) $data['solution'] : null,
            isPublic: (bool) $data['is_public'],
            authorId: (int) $data['author_id'],
            authorName: $authorName,
            viewCount: (int) ($data['view_count'] ?? 0),
            helpfulCount: (int) ($data['helpful_count'] ?? 0),
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            updatedAt: new DateTimeImmutable((string) $data['updated_at']),
            keywords: isset($data['keywords']) && $data['keywords'] !== null ? (string) $data['keywords'] : null,
        );
    }
}
