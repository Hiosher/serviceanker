<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\DeflectionResultType;

final readonly class DeflectionSuggestionDto
{
    /**
     * @param list<string> $matchedKeywords
     */
    public function __construct(
        public DeflectionResultType $type,
        public int $id,
        public string $title,
        public string $snippet,
        public ?string $category,
        public ?string $icon,
        public string $actionUrl,
        public float $score,
        public array $matchedKeywords = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type'             => $this->type->value,
            'id'               => $this->id,
            'title'            => $this->title,
            'snippet'          => $this->snippet,
            'category'         => $this->category,
            'icon'             => $this->icon ?? $this->type->icon(),
            'action_url'       => $this->actionUrl,
            'score'            => $this->score,
            'matched_keywords' => $this->matchedKeywords,
        ];
    }
}
