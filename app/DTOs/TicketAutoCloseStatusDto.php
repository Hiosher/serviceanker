<?php
declare(strict_types=1);

namespace App\DTOs;

use DateTimeImmutable;

/**
 * Aufbereiteter Auto-Close-Status eines einzelnen Tickets für die Ticket-Detailansicht (F-112).
 */
final readonly class TicketAutoCloseStatusDto
{
    /**
     * @param list<string> $blockingReasons Schlüssel aktiver Sperrgründe:
     *                                      pending_approvals | open_collaborations | open_subtasks | open_child_tickets
     */
    public function __construct(
        public bool $globallyEnabled,
        public bool $typeEnabled,
        public bool $isApplicable,
        public bool $isExempt,
        public array $blockingReasons,
        public ?DateTimeImmutable $scheduledCloseAt,
        public ?DateTimeImmutable $warningSentAt,
        public bool $warningEnabled,
        public int $closeAfterDays,
        public int $warningDaysBefore,
    ) {}

    public function isBlocked(): bool
    {
        return $this->blockingReasons !== [];
    }
}
