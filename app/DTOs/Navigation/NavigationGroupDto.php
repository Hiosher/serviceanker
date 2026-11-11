<?php
declare(strict_types=1);

namespace App\DTOs\Navigation;

/**
 * Sidebar-Gruppe mit Titel, Icon und den für den Benutzer sichtbaren Navigationspunkten (F-054).
 */
final readonly class NavigationGroupDto
{
    /**
     * @param list<NavigationItemDto> $items
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $icon,
        public array $items,
        public bool $isOpen = false,
    ) {}

    public function hasActiveItem(): bool
    {
        foreach ($this->items as $item) {
            if ($item->isActive) {
                return true;
            }
        }
        return false;
    }

    /**
     * Liefert eine Kopie der Gruppe ohne die Navigationspunkte mit den angegebenen Zielen.
     *
     * @param list<string> $hrefs
     */
    public function withoutHrefs(array $hrefs): self
    {
        $items = array_values(array_filter(
            $this->items,
            static fn (NavigationItemDto $item): bool => !in_array($item->href, $hrefs, true)
        ));

        return new self($this->id, $this->title, $this->icon, $items, $this->isOpen);
    }
}
