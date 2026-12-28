<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\TicketType;
use App\Models\Ticket;
use App\Models\TicketNumberAlias;

final readonly class ReclassifyTicketResultDto
{
    public function __construct(
        public Ticket $ticket,
        public string $oldTicketNumber,
        public string $newTicketNumber,
        public TicketType $oldType,
        public TicketType $newType,
        public TicketNumberAlias $alias,
        public bool $slaRecalculated = false,
        public bool $slaActivated = false,
    ) {}
}
