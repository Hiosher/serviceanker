<?php
declare(strict_types=1);

namespace App\DTOs;

use DateTimeImmutable;

/**
 * Typisierte Parameter zum nachträglichen Aktualisieren oder Entfernen
 * des voraussichtlichen Wartungsendes bei aktivem Wartungsmodus (F-120).
 */
final readonly class UpdateMaintenanceScheduleDto
{
    public function __construct(
        public ?int $actorUserId = null,
        public ?DateTimeImmutable $expectedEndAt = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
