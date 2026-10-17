<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class AuditLog
{
    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    public function __construct(
        public int $id,
        public ?int $actorUserId,
        public ?string $actorUsername,
        public ?string $actorFullName,
        public string $entityType,
        public int $entityId,
        public string $action,
        public ?array $oldValues,
        public ?array $newValues,
        public ?string $ipAddress,
        public ?string $userAgent,
        public DateTimeImmutable $createdAt,
    ) {}
}
