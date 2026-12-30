<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

/**
 * Hierarchie-Ebene eines strukturierten Standorts (F-126).
 *
 * Reihenfolge: Standort (Site) -> Gebäude (Building) -> Etage (Floor) -> Raum (Room).
 */
enum LocationType: string
{
    case SITE     = 'site';
    case BUILDING = 'building';
    case FLOOR    = 'floor';
    case ROOM     = 'room';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.location_type.label.' . $this->value, [], $locale);
    }

    public function iconKey(): string
    {
        return match ($this) {
            self::SITE     => 'globe',
            self::BUILDING => 'building',
            self::FLOOR    => 'layers',
            self::ROOM     => 'home',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::SITE     => 'badge-primary',
            self::BUILDING => 'badge-info',
            self::FLOOR    => 'badge-neutral',
            self::ROOM     => 'badge-success',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::SITE     => 1,
            self::BUILDING => 2,
            self::FLOOR    => 3,
            self::ROOM     => 4,
        };
    }

    /**
     * Gibt die zulässigen Eltern-Typen zurück (`null` steht für Root-Ebene ohne Elternknoten).
     *
     * @return list<self|null>
     */
    public function allowedParentTypes(): array
    {
        return match ($this) {
            self::SITE     => [null],
            self::BUILDING => [self::SITE],
            self::FLOOR    => [self::BUILDING],
            // Praxisgerecht: Räume liegen primär auf einer Etage, dürfen aber bei kleinen Objekten
            // auch direkt unter einem Gebäude oder Standort hängen.
            self::ROOM     => [self::FLOOR, self::BUILDING, self::SITE],
        };
    }

    public function isParentTypeAllowed(?self $parentType): bool
    {
        return in_array($parentType, $this->allowedParentTypes(), true);
    }

    /**
     * Sinnvoller Standard-Folgetyp beim Klick auf „Unterebene hinzufügen“.
     */
    public function defaultChildType(): ?self
    {
        return match ($this) {
            self::SITE     => self::BUILDING,
            self::BUILDING => self::FLOOR,
            self::FLOOR    => self::ROOM,
            self::ROOM     => null,
        };
    }

    public function canHaveChildren(): bool
    {
        return $this !== self::ROOM;
    }
}
