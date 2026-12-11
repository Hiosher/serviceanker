<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Typisierte Benutzer-Konfiguration für Spaltenreihenfolge und -sichtbarkeit einer Tabellenansicht (F-076).
 */
final readonly class TablePreferencesDto
{
    /**
     * @param list<string> $order   Geordnete Liste aller Spalten-Keys
     * @param list<string> $visible Liste der eingeblendeten Spalten-Keys
     */
    public function __construct(
        public string $tableKey,
        public array $order,
        public array $visible,
    ) {}

    public function isVisible(string $columnKey): bool
    {
        return in_array($columnKey, $this->visible, true);
    }

    /**
     * @return list<string>
     */
    public function visibleOrderedColumns(): array
    {
        $visibleLookup = array_flip($this->visible);
        $result = [];
        foreach ($this->order as $col) {
            if (isset($visibleLookup[$col])) {
                $result[] = $col;
            }
        }
        return $result;
    }

    /**
     * @return array{table_key: string, order: list<string>, visible: list<string>}
     */
    public function toArray(): array
    {
        return [
            'table_key' => $this->tableKey,
            'order'     => $this->order,
            'visible'   => $this->visible,
        ];
    }
}
