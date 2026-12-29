<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Globale Konfigurations-DTO für Ticket-Wiedervorlagen (F-122).
 */
final readonly class TicketFollowUpConfigDto
{
    public function __construct(
        public bool $enabled,
        public string $defaultTime,
        public bool $defaultAutoResume,
        public bool $defaultCancelOnReply,
        public bool $mandatoryOnPending,
    ) {}
}
