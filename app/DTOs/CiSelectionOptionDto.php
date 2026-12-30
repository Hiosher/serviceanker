<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Schlanke CI-Projektion für Auswahl-Dropdowns (z. B. Beziehungs-Modal in der CMDB-Detailansicht)
 * ohne Owner-/Stellen-/Standort-Joins oder JSON-Attribut-Hydrierung.
 */
final readonly class CiSelectionOptionDto
{
    public function __construct(
        public int $id,
        public string $ciNumber,
        public string $name,
        public string $typeValue,
        public string $typeLabel,
    ) {}
}
