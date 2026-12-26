<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Ergebnis-DTO eines zyklischen Auto-Close-Durchlaufs (cli/cron_ticket_auto_close.php, F-112).
 */
final readonly class TicketAutoCloseRunResultDto
{
    public function __construct(
        public int $checked,
        public int $warningsSent,
        public int $closed,
        public int $skippedExempt,
        public int $skippedBlocked,
        public int $conflicts,
    ) {}
}
