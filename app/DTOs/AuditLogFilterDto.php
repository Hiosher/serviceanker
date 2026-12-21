<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class AuditLogFilterDto
{
    public function __construct(
        public ?string $entityType = null,
        public ?int $entityId = null,
        public ?string $action = null,
        public ?int $actorUserId = null,
        public int $limit = 100,
        public int $offset = 0,
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
        public ?string $searchQuery = null,
    ) {}
}
