<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

/**
 * Reines Domänenmodell für eine Ticket- & Wissenskategorie (F-044).
 * Frei von SQL- und Persistenzlogik gemäß Architekturregel 2.
 */
final readonly class TicketCategory
{
    /**
     * @param int[] $serviceCenterIds
     * @param string[] $serviceCenterNames
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public ?string $description,
        public string $icon,
        public string $color,
        public bool $isGlobal,
        public bool $appliesToTickets,
        public bool $appliesToKb,
        public bool $isActive,
        public int $sortOrder,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public array $serviceCenterIds = [],
        public array $serviceCenterNames = [],
    ) {}

    /**
     * Prüft, ob die Kategorie für ein bestimmtes Service-Center gültig ist.
     */
    public function isAvailableForServiceCenter(?int $serviceCenterId): bool
    {
        if ($this->isGlobal) {
            return true;
        }

        if ($serviceCenterId === null) {
            return false;
        }

        return in_array($serviceCenterId, $this->serviceCenterIds, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'                   => $this->id,
            'name'                 => $this->name,
            'slug'                 => $this->slug,
            'description'          => $this->description,
            'icon'                 => $this->icon,
            'color'                => $this->color,
            'is_global'            => $this->isGlobal,
            'applies_to_tickets'   => $this->appliesToTickets,
            'applies_to_kb'        => $this->appliesToKb,
            'is_active'            => $this->isActive,
            'sort_order'           => $this->sortOrder,
            'service_center_ids'   => $this->serviceCenterIds,
            'service_center_names' => $this->serviceCenterNames,
            'created_at'           => $this->createdAt->format('Y-m-d H:i:s'),
            'updated_at'           => $this->updatedAt->format('Y-m-d H:i:s'),
        ];
    }
}

