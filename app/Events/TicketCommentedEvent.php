<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use App\Models\TicketComment;
use DateTimeImmutable;

/**
 * Domain-Event: Ein öffentlicher Portal-Kommentar wurde an einem Ticket verfasst (F-114).
 */
final readonly class TicketCommentedEvent
{
    public function __construct(
        public Ticket $ticket,
        public TicketComment $comment,
        public ?int $authorUserId,
        public string $authorName,
        public bool $isStaffAuthor,
        public bool $isEmail,
        public DateTimeImmutable $occurredAt,
    ) {}
}
