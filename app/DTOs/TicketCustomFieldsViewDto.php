<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Aufbereiteter Darstellungsblock für validierte Vorlagen- und IRM-Zusatzfelder in der Ticket-Detailansicht.
 */
final readonly class TicketCustomFieldsViewDto
{
    /**
     * @param list<FormattedCustomFieldDto> $fields
     */
    public function __construct(
        public ?string $contextLabel,
        public array $fields,
    ) {}

    public function isEmpty(): bool
    {
        return $this->fields === [];
    }
}
