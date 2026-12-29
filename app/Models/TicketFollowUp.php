<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketFollowUpStatus;
use DateTimeImmutable;

/**
 * Domänenmodell für eine Ticket-Wiedervorlage (F-122).
 * Reines Datenmodell ohne SQL- oder Persistence-Logik (Architekturregel 3).
 */
final readonly class TicketFollowUp
{
    /**
     * @param list<array<string, mixed>> $history Kompakte chronologische Änderungs-Timeline dieser Wiedervorlage
     */
    public function __construct(
        public int $id,
        public int $ticketId,
        public TicketFollowUpStatus $status,
        public DateTimeImmutable $dueAt,
        public ?string $note,
        public bool $autoResumeOnDue,
        public bool $cancelOnReply,
        public ?int $createdByUserId,
        public ?string $createdByName,
        public ?int $updatedByUserId,
        public ?string $updatedByName,
        public ?DateTimeImmutable $triggeredAt,
        public ?DateTimeImmutable $notifiedAt,
        public ?DateTimeImmutable $resolvedAt,
        public ?int $resolvedByUserId,
        public ?string $resolvedByName,
        public ?string $resolutionReason,
        public int $rescheduleCount,
        public array $history,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function isDue(): bool
    {
        return $this->status->isDue();
    }

    public function isScheduled(): bool
    {
        return $this->status->isScheduled();
    }

    public function isOverdueAt(DateTimeImmutable $nowUtc): bool
    {
        return $this->isActive() && $this->dueAt <= $nowUtc;
    }
}
