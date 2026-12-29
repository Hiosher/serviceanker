<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Ergebnis-DTO eines zyklischen Wiedervorlage-Worker-Durchlaufs (cli/cron_ticket_follow_up.php, F-122).
 */
final readonly class TicketFollowUpRunResultDto
{
    public function __construct(
        public int $checked = 0,
        public int $triggered = 0,
        public int $autoResumed = 0,
        public int $emailsQueued = 0,
        public int $cleanedClosed = 0,
        public int $skippedDisabled = 0,
        public int $conflicts = 0,
    ) {}
}
