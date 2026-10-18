<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

/**
 * Repräsentiert eine CSAT-Kundenfeedback-Einladung oder -Bewertung (F-008).
 * Entspricht der Tabelle `ticket_feedback`.
 */
final readonly class TicketFeedback
{
    public function __construct(
        public int $id,
        public int $ticketId,
        public int $serviceCenterId,
        public ?int $catalogItemId,
        public ?int $agentId,
        public ?int $rating,
        public ?string $comment,
        public string $tokenHash,
        public DateTimeImmutable $tokenExpiresAt,
        public ?DateTimeImmutable $submittedAt,
        public ?string $ipAddressPseudonymized,
        public DateTimeImmutable $createdAt,
        public ?string $ticketNumber = null,
        public ?string $ticketTitle = null,
        public ?string $serviceCenterName = null,
        public ?string $catalogItemName = null,
        public ?string $agentName = null,
    ) {}

    public function isSubmitted(): bool
    {
        return $this->submittedAt !== null;
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $now > $this->tokenExpiresAt;
    }

    public function isValidForSubmission(DateTimeImmutable $now): bool
    {
        return !$this->isSubmitted() && !$this->isExpired($now);
    }
}
