<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Ergebnis der serverseitigen Service-Center-Routing-Auflösung bei der Störungserfassung (F-127).
 *
 * `routingSource`:
 * - `ci_first_level`: Direktes oder vom CI-Typ geerbtes 1st-Level-Service-Center des CIs
 * - `ci_second_level`: Direktes oder vom CI-Typ geerbtes 2nd-Level-Service-Center (wenn 1st-Level am CI leer)
 * - `template`: Standard-Service-Center der gewählten Störungsvorlage
 * - `manual`: Explizite Auswahl durch Melder (nur 1st-Level) oder Bearbeiter
 * - `intake_area_default`: Optionales Standard-Service-Center des gewählten Einstiegsbereichs
 * - `routing_rule`: Bestehende aktive Routing-Regel
 * - `fallback`: Standard-1st-Level-Service-Center (IT / erstes aktives 1st-Level-Center)
 */
final readonly class ResolvedIncidentRoutingDto
{
    public function __construct(
        public int $serviceCenterId,
        public string $routingSource,
        public ?int $ciId = null,
        public ?int $catalogItemId = null,
        public ?int $intakeAreaId = null,
        public ?int $secondLevelServiceCenterId = null,
        public ?string $serviceCenterName = null,
    ) {}
}
