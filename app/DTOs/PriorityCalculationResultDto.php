<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\Urgency;
use App\Models\SlaProfile;
use DateTimeImmutable;

final readonly class PriorityCalculationResultDto
{
    public function __construct(
        public Impact $impact,
        public Urgency $urgency,
        public Priority $priority,
        public ?SlaProfile $slaProfile,
        public ?DateTimeImmutable $firstResponseDueAt,
        public ?DateTimeImmutable $resolutionDueAt,
    ) {}
}
