<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class SmartSearchResponseDto
{
    /**
     * @param list<DeflectionSuggestionDto> $kbArticles
     * @param list<DeflectionSuggestionDto> $services
     * @param list<string> $extractedKeywords
     */
    public function __construct(
        public string $originalQuery,
        public array $kbArticles,
        public array $services,
        public bool $llmEnhanced,
        public ?string $detectedIntent = null,
        public array $extractedKeywords = [],
        public ?string $fallbackIncidentUrl = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'original_query'        => $this->originalQuery,
            'llm_enhanced'          => $this->llmEnhanced,
            'detected_intent'       => $this->detectedIntent,
            'extracted_keywords'    => $this->extractedKeywords,
            'kb_articles'           => array_map(
                static fn(mixed $item) => $item instanceof DeflectionSuggestionDto ? $item->toArray() : $item,
                $this->kbArticles
            ),
            'services'              => array_map(
                static fn(mixed $item) => $item instanceof DeflectionSuggestionDto ? $item->toArray() : $item,
                $this->services
            ),
            'fallback_incident_url' => $this->fallbackIncidentUrl ?? ('/tickets/create-incident?title=' . rawurlencode($this->originalQuery)),
        ];
    }
}
