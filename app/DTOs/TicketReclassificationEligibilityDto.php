<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\TicketType;

final readonly class TicketReclassificationEligibilityDto
{
    /**
     * @param list<string> $blockingReasons
     */
    public function __construct(
        public bool $canReclassify,
        public ?TicketType $targetType,
        public array $blockingReasons = [],
    ) {}
}
