<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * DTO für die Außerbetriebnahme eines Service-Centers inkl. optionaler Ticket-Übernahme.
 */
final readonly class DecommissionServiceCenterDto
{
    public function __construct(
        public int $serviceCenterId,
        public ?string $reason = null,
        public ?int $targetCenterId = null,
    ) {}
}
