<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\TicketEmail;
use DateTimeImmutable;

final readonly class TicketEmailSentEvent
{
    public function __construct(
        public Ticket $ticket,
        public TicketEmail $email,
        public ?TicketComment $comment,
        public ?int $actorUserId,
        public DateTimeImmutable $occurredAt,
    ) {}
}
