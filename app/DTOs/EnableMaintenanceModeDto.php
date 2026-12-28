<?php
declare(strict_types=1);

namespace App\DTOs;

use DateTimeImmutable;

/**
 * Typisierte Parameter für die Aktivierung des globalen Wartungsmodus (F-120).
 */
final readonly class EnableMaintenanceModeDto
{
    public function __construct(
        public ?int $actorUserId = null,
        public ?string $actorName = null,
        public ?string $reason = null,
        public ?DateTimeImmutable $expectedEndAt = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
