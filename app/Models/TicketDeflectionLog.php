<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\DeflectionAction;
use DateTimeImmutable;
use DateTimeZone;

final readonly class TicketDeflectionLog
{
    public function __construct(
        public int $id,
        public ?int $userId,
        public string $searchQuery,
        public ?int $matchedKbArticleId,
        public ?int $matchedCatalogItemId,
        public DeflectionAction $resultAction,
        public bool $llmBoosted,
        public DateTimeImmutable $createdAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $utc = new DateTimeZone('UTC');

        $action = is_string($data['result_action'] ?? null)
            ? DeflectionAction::tryFrom($data['result_action']) ?? DeflectionAction::ABANDONED
            : DeflectionAction::ABANDONED;

        return new self(
            id:                   (int) ($data['id'] ?? 0),
            userId:               isset($data['user_id']) && $data['user_id'] !== null ? (int) $data['user_id'] : null,
            searchQuery:          (string) ($data['search_query'] ?? ''),
            matchedKbArticleId:   isset($data['matched_kb_article_id']) && $data['matched_kb_article_id'] !== null ? (int) $data['matched_kb_article_id'] : null,
            matchedCatalogItemId: isset($data['matched_catalog_item_id']) && $data['matched_catalog_item_id'] !== null ? (int) $data['matched_catalog_item_id'] : null,
            resultAction:         $action,
            llmBoosted:           (bool) ($data['llm_boosted'] ?? false),
            createdAt:            new DateTimeImmutable((string) ($data['created_at'] ?? 'now'), $utc),
        );
    }
}
