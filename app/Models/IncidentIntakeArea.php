<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Repräsentiert einen administrativ gepflegten Einstiegsbereich (Stufe 1)
 * für die geführte Störungserfassung (`incident_intake_areas`, F-127).
 */
final readonly class IncidentIntakeArea
{
    /** Zulässige Icons aus App\Core\IconHelper für Einstiegsbereichs-Karten. */
    public const ALLOWED_ICONS = [
        'monitor',
        'workstation',
        'layers',
        'help-circle',
        'building',
        'tool',
        'shield',
        'key',
        'globe',
        'cpu',
        'phone',
        'wifi',
        'server',
        'printer',
        'smartphone',
        'mail',
        'cloud',
        'package',
        'users',
    ];

    public const DEFAULT_ICON = 'help-circle';

    /**
     * @param list<string> $ciTypes Optionale CI-Typ-Schlüssel, die diesem Einstiegsbereich zugeordnet sind
     */
    public function __construct(
        public int $id,
        public string $slug,
        public string $name,
        public ?string $description = null,
        public string $icon = self::DEFAULT_ICON,
        public array $ciTypes = [],
        public ?int $defaultServiceCenterId = null,
        public ?string $defaultServiceCenterName = null,
        public int $sortOrder = 100,
        public bool $isActive = true,
        public int $templateCount = 0,
        public ?DateTimeImmutable $createdAt = null,
        public ?DateTimeImmutable $updatedAt = null,
    ) {}

    public static function isAllowedIcon(string $icon): bool
    {
        return in_array($icon, self::ALLOWED_ICONS, true);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromDatabaseRow(array $row): self
    {
        $utc = new DateTimeZone('UTC');
        $rawIcon = trim((string) ($row['icon'] ?? self::DEFAULT_ICON));
        $icon = self::isAllowedIcon($rawIcon) ? $rawIcon : self::DEFAULT_ICON;

        $ciTypes = [];
        $rawTypes = $row['ci_types_json'] ?? null;
        if (is_string($rawTypes) && trim($rawTypes) !== '') {
            $decoded = json_decode($rawTypes, true);
            if (is_array($decoded)) {
                foreach ($decoded as $t) {
                    $clean = strtolower(trim((string) $t));
                    if ($clean !== '' && !in_array($clean, $ciTypes, true)) {
                        $ciTypes[] = $clean;
                    }
                }
            }
        } elseif (is_array($rawTypes)) {
            foreach ($rawTypes as $t) {
                $clean = strtolower(trim((string) $t));
                if ($clean !== '' && !in_array($clean, $ciTypes, true)) {
                    $ciTypes[] = $clean;
                }
            }
        }

        $desc = isset($row['description']) && trim((string) $row['description']) !== ''
            ? trim((string) $row['description'])
            : null;
        $scId = isset($row['default_service_center_id']) && $row['default_service_center_id'] !== null && (int) $row['default_service_center_id'] > 0
            ? (int) $row['default_service_center_id']
            : null;
        $scName = isset($row['default_service_center_name']) && trim((string) $row['default_service_center_name']) !== ''
            ? trim((string) $row['default_service_center_name'])
            : null;

        return new self(
            id:                       (int) ($row['id'] ?? 0),
            slug:                     (string) ($row['slug'] ?? ''),
            name:                     (string) ($row['name'] ?? ''),
            description:              $desc,
            icon:                     $icon,
            ciTypes:                  $ciTypes,
            defaultServiceCenterId:   $scId,
            defaultServiceCenterName: $scName,
            sortOrder:                (int) ($row['sort_order'] ?? 100),
            isActive:                 (bool) ((int) ($row['is_active'] ?? 1)),
            templateCount:            (int) ($row['template_count'] ?? 0),
            createdAt:                !empty($row['created_at']) ? new DateTimeImmutable((string) $row['created_at'], $utc) : null,
            updatedAt:                !empty($row['updated_at']) ? new DateTimeImmutable((string) $row['updated_at'], $utc) : null,
        );
    }
}
