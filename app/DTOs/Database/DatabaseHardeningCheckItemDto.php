<?php
declare(strict_types=1);

namespace App\DTOs\Database;

/**
 * Repräsentiert ein einzelnes Testergebnis der RDBMS-Härtungsprüfung.
 */
final readonly class DatabaseHardeningCheckItemDto
{
    /**
     * @param string      $key     Technischer Schlüssel
     * @param string      $title   Titel der Prüfung
     * @param string      $status  Status ('pass', 'warning', 'info', 'fail')
     * @param string      $message Aussagekräftige Zusammenfassung
     * @param string|null $details Optionale technische Details oder SQL-Fehlermeldung
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $status,
        public string $message,
        public ?string $details = null,
    ) {}
}

