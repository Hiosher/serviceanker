<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class GlobalSearchResponseDto
{
    /**
     * @param string $query
     * @param int $totalCount
     * @param array<string, list<GlobalSearchResultItemDto>> $resultsByCategory
     */
    public function __construct(
        public string $query,
        public int $totalCount,
        public array $resultsByCategory = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $serializedCategories = [];
        foreach ($this->resultsByCategory as $category => $items) {
            $serializedCategories[$category] = array_map(
                static fn(GlobalSearchResultItemDto $item): array => $item->toArray(),
                $items
            );
        }

        return [
            'query' => $this->query,
            'total_count' => $this->totalCount,
            'categories' => $serializedCategories,
        ];
    }
}

