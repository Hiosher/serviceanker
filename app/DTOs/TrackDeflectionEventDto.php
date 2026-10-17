<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\DeflectionAction;

final readonly class TrackDeflectionEventDto
{
    public function __construct(
        public string $searchQuery,
        public DeflectionAction $action,
        public ?int $userId = null,
        public ?int $matchedKbArticleId = null,
        public ?int $matchedCatalogItemId = null,
        public bool $llmBoosted = false,
    ) {}
}
