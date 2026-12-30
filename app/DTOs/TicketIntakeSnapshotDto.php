<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Core\Translator;
use App\Enums\Impact;
use App\Enums\Urgency;

/**
 * Unveränderlicher Erfassungs-Snapshot der Melder-Angaben aus der geführten Störungserfassung (F-127).
 *
 * Friert die ursprüngliche objektive Einschätzung (`impact`/`urgency`), den gewählten Einstiegsbereich,
 * die Störungsvorlage, das gewählte CI sowie den Melder-Standort zum Meldezeitpunkt ein, sodass diese
 * Angaben auch nach späteren Prioritätsanpassungen oder Standortwechseln unverändert nachvollziehbar bleiben.
 */
final readonly class TicketIntakeSnapshotDto
{
    public const SCHEMA_VERSION = 1;

    public function __construct(
        public Impact $impact,
        public Urgency $urgency,
        public ?int $intakeAreaId = null,
        public ?string $intakeAreaName = null,
        public ?int $catalogItemId = null,
        public ?string $catalogItemName = null,
        public ?int $ciId = null,
        public ?string $ciNumber = null,
        public ?string $ciName = null,
        public ?string $ciLocation = null,
        public ?string $requesterLocation = null,
        public int $schemaVersion = self::SCHEMA_VERSION,
    ) {}

    public static function fromJson(?string $json): ?self
    {
        if ($json === null || trim($json) === '') {
            return null;
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return null;
        }
        return self::fromArray($decoded);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $impact = isset($data['impact']) && is_string($data['impact'])
            ? Impact::tryFrom(trim($data['impact']))
            : null;
        $urgency = isset($data['urgency']) && is_string($data['urgency'])
            ? Urgency::tryFrom(trim($data['urgency']))
            : null;

        if ($impact === null || $urgency === null) {
            return null;
        }

        $optInt = static fn(string $key): ?int => isset($data[$key]) && is_numeric($data[$key]) && (int) $data[$key] > 0
            ? (int) $data[$key]
            : null;
        $optStr = static fn(string $key): ?string => isset($data[$key]) && is_string($data[$key]) && trim($data[$key]) !== ''
            ? trim($data[$key])
            : null;

        return new self(
            impact:            $impact,
            urgency:           $urgency,
            intakeAreaId:      $optInt('intake_area_id'),
            intakeAreaName:    $optStr('intake_area_name'),
            catalogItemId:     $optInt('catalog_item_id'),
            catalogItemName:   $optStr('catalog_item_name'),
            ciId:              $optInt('ci_id'),
            ciNumber:          $optStr('ci_number'),
            ciName:            $optStr('ci_name'),
            ciLocation:        $optStr('ci_location'),
            requesterLocation: $optStr('requester_location'),
            schemaVersion:     isset($data['v']) && is_numeric($data['v']) ? max(1, (int) $data['v']) : self::SCHEMA_VERSION,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'v'                  => $this->schemaVersion,
            'impact'             => $this->impact->value,
            'urgency'            => $this->urgency->value,
            'intake_area_id'     => $this->intakeAreaId,
            'intake_area_name'   => $this->intakeAreaName,
            'catalog_item_id'    => $this->catalogItemId,
            'catalog_item_name'  => $this->catalogItemName,
            'ci_id'              => $this->ciId,
            'ci_number'          => $this->ciNumber,
            'ci_name'            => $this->ciName,
            'ci_location'        => $this->ciLocation,
            'requester_location' => $this->requesterLocation,
        ];
    }

    public function toJson(): string
    {
        return (string) json_encode($this->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function impactAnswerLabel(?string $locale = null): string
    {
        return Translator::trans('tickets.create_incident.objective_impact_' . $this->impact->value, [], $locale);
    }

    public function urgencyAnswerLabel(?string $locale = null): string
    {
        return Translator::trans('tickets.create_incident.objective_urgency_' . $this->urgency->value, [], $locale);
    }

    /**
     * Erzeugt eine DSGVO-bereinigte Kopie ohne personenbezogenen Melder-Standort.
     */
    public function withoutRequesterLocation(): self
    {
        return new self(
            impact:            $this->impact,
            urgency:           $this->urgency,
            intakeAreaId:      $this->intakeAreaId,
            intakeAreaName:    $this->intakeAreaName,
            catalogItemId:     $this->catalogItemId,
            catalogItemName:   $this->catalogItemName,
            ciId:              $this->ciId,
            ciNumber:          $this->ciNumber,
            ciName:            $this->ciName,
            ciLocation:        $this->ciLocation,
            requesterLocation: null,
            schemaVersion:     $this->schemaVersion,
        );
    }
}
