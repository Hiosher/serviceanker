<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

/**
 * Reines Domänenmodell (Aggregat) für ein 1-Klick-Aktions-Makro inklusive geordneter Aktionskette (F-032).
 */
final readonly class TicketMacro
{
    /**
     * @param list<TicketMacroAction> $actions
     */
    public function __construct(
        public int $id,
        public ?int $serviceCenterId,
        public string $name,
        public ?string $description,
        public bool $isActive,
        public int $createdByUserId,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public array $actions = [],
        public ?string $serviceCenterName = null,
        public ?string $createdByUserName = null,
    ) {}

    public function isGlobal(): bool
    {
        return $this->serviceCenterId === null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'                  => $this->id,
            'service_center_id'   => $this->serviceCenterId,
            'service_center_name' => $this->serviceCenterName ?? 'Global (Alle Center)',
            'is_global'           => $this->isGlobal(),
            'name'                => $this->name,
            'description'         => $this->description,
            'is_active'           => $this->isActive,
            'created_by_user_id'  => $this->createdByUserId,
            'created_by_name'     => $this->createdByUserName,
            'created_at'          => $this->createdAt->format('Y-m-d H:i:s'),
            'updated_at'          => $this->updatedAt->format('Y-m-d H:i:s'),
            'actions'             => array_map(static fn(TicketMacroAction $a): array => $a->toArray(), $this->actions),
        ];
    }
}

