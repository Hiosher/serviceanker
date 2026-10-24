<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ChangeOutcome;
use App\Enums\ChangePhase;
use DateTimeImmutable;

final readonly class AdvanceChangePhaseDto
{
    public function __construct(
        public int $ticketId,
        public int $actorUserId,
        public string $actorRoleSlug,
        public ChangePhase $targetPhase,
        public int $expectedVersion,
        public ?DateTimeImmutable $actualStartAt = null,
        public ?DateTimeImmutable $actualEndAt = null,
        public ?ChangeOutcome $outcome = null,
        public ?string $pirSummary = null,
        public bool $setCiMaintenanceStatus = true,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
