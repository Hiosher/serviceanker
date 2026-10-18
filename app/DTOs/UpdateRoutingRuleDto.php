<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class UpdateRoutingRuleDto
{
    /**
     * @param list<array{title: string, assigned_group: string}> $subtaskTemplates
     */
    public function __construct(
        public int $ruleId,
        public string $name,
        public ?string $matchCategory = null,
        public ?string $matchCatalogSlug = null,
        public ?int $targetServiceCenterId = null,
        public ?int $targetAgentId = null,
        public array $subtaskTemplates = [],
        public int $priorityOrder = 10,
        public bool $isActive = true,
        public ?int $actorUserId = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
