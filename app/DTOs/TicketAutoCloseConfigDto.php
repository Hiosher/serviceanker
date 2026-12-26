<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\TicketType;

/**
 * Konfigurations-DTO für das automatische Schließen gelöster Tickets (F-112).
 */
final readonly class TicketAutoCloseConfigDto
{
    /**
     * @param list<string> $enabledTypes Liste aktiver TicketType-Werte (z. B. ['incident', 'service_request'])
     */
    public function __construct(
        public bool $enabled,
        public int $closeAfterDays,
        public array $enabledTypes,
        public bool $warningEnabled,
        public int $warningDaysBefore,
        public bool $sendClosureEmail,
        public string $closureComment = '',
    ) {}

    public function appliesToType(TicketType $type): bool
    {
        return in_array($type->value, $this->enabledTypes, true);
    }

    public function hasActiveWarning(): bool
    {
        return $this->warningEnabled && $this->warningDaysBefore > 0 && $this->warningDaysBefore < $this->closeAfterDays;
    }
}
