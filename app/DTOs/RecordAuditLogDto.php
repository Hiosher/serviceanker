<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class RecordAuditLogDto
{
    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    public function __construct(
        public ?int $actorUserId,
        public string $entityType,
        public int $entityId,
        public string $action,
        public ?array $oldValues = null,
        public ?array $newValues = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
