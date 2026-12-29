<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;
use DateTimeImmutable;

/**
 * Eingabe-DTO zum Anlegen, Bearbeiten oder Verschieben einer Ticket-Wiedervorlage (F-122).
 */
final readonly class SetTicketFollowUpDto
{
    public function __construct(
        public int $ticketId,
        public DateTimeImmutable $dueAtUtc,
        public ?string $note,
        public bool $autoResumeOnDue,
        public bool $cancelOnReply,
        public int $actorUserId,
        public UserRole $actorRole,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
