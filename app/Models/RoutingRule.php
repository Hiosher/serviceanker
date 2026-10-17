<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class RoutingRule
{
    /**
     * @param list<array{title: string, assigned_group: string}> $subtaskTemplates
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $matchCategory,
        public ?string $matchCatalogSlug,
        public ?int $targetAgentId,
        public ?string $targetAgentName,
        public array $subtaskTemplates,
        public int $priorityOrder,
        public bool $isActive,
        public DateTimeImmutable $createdAt,
        public ?int $targetServiceCenterId = null,
        public ?string $targetServiceCenterName = null,
    ) {}
}
