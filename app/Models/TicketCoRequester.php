<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

/**
 * Repräsentiert einen aktiven Mitmelder (Co-Requester) an einem Incident oder Service Request (F-114).
 */
final readonly class TicketCoRequester
{
    public function __construct(
        public int $id,
        public int $ticketId,
        public int $userId,
        public string $userName,
        public string $userEmail,
        public ?string $userDepartment,
        public ?int $addedByUserId,
        public ?string $addedByName,
        public bool $confidentialAcknowledged,
        public DateTimeImmutable $createdAt,
    ) {}
}
