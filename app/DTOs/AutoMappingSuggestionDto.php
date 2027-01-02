<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class AutoMappingSuggestionDto
{
    /**
     * @param list<string> $sampleValues
     */
    public function __construct(
        public string $sourceColumn,
        public ?string $targetField,
        public string $confidence,
        public array $sampleValues = [],
    ) {}
}
