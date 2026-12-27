<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Data Transfer Object zum Veröffentlichen eines Knowledge-Base-Artikels.
 */
final readonly class CreateKbArticleDto
{
    public function __construct(
        public string $title,
        public string $category,
        public string $content,
        public ?string $solution,
        public bool $isPublic,
        public int $authorId,
        public ?string $keywords = null,
        public bool $aiAssisted = false,
    ) {}
}
