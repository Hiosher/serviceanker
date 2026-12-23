<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Typisierte Darstellungszeile für ein aufgelöstes und lokalisiertes Ticket-Zusatzfeld.
 */
final readonly class FormattedCustomFieldDto
{
    public function __construct(
        public string $key,
        public string $label,
        public string $value,
        public bool $isMultiline = false,
    ) {}
}
