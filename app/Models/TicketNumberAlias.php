<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketType;
use DateTimeImmutable;

/**
 * Repräsentiert eine archivierte historische Ticketnummer (Nummern-Alias) nach einer
 * Ticket-Umklassifizierung (F-117).
 */
final readonly class TicketNumberAlias
{
    public function __construct(
        public int $id,
        public int $ticketId,
        public string $aliasNumber,
        public TicketType $previousType,
        public string $replacedByNumber,
        public ?int $reclassifiedByUserId,
        public ?string $reclassifiedByName,
        public string $reason,
        public DateTimeImmutable $createdAt,
    ) {}
}
