<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\TablePreferencesDto;
use App\Exceptions\ValidationException;
use App\Repositories\UserRepository;

/**
 * Verwaltet benutzerbezogene UI-Ansichtspräferenzen (z. B. Spaltenauswahl & -reihenfolge
 * für Tabellenansichten) mit strikter Whitelist-Validierung und Pflichtspalten-Schutz (F-076).
 *
 * Invarianten:
 * - Unbekannte Table-Keys oder Spalten-Keys werden verworfen bzw. mit ValidationException abgewiesen.
 * - Als `required` markierte Spalten bleiben immer sichtbar, dürfen aber in der Reihenfolge verschoben werden.
 * - Neu hinzukommende Spalten künftiger Releases werden automatisch an ihrer Standardposition ergänzt.
 */
final readonly class UserUiPreferenceService
{
    public const TABLE_TICKETS = 'tickets';

    private ClockInterface $clock;

    public function __construct(
        private UserRepository $userRepository,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
    }

    /**
     * Liefert die Spalten-Metadaten für eine unterstützte Tabellenansicht.
     *
     * @param array<string, mixed> $context Kontextabhängige Standardwerte (z. B. has_multiple_centers)
     * @return array<string, array{
     *     key: string,
     *     label_key: string,
     *     required: bool,
     *     default_visible: bool
     * }>
     */
    public function getColumnDefinitions(string $tableKey, array $context = []): array
    {
        if ($tableKey !== self::TABLE_TICKETS) {
            throw new ValidationException('Unbekannte Tabellen-Konfiguration: ' . $tableKey);
        }

        $hasMultipleCenters = (bool) ($context['has_multiple_centers'] ?? false);
        $isRequesterView    = (bool) ($context['is_requester_view'] ?? false);

        return [
            'number' => [
                'key'             => 'number',
                'label_key'       => 'tickets.index.col_number',
                'required'        => true,
                'default_visible' => true,
            ],
            'service_center' => [
                'key'             => 'service_center',
                'label_key'       => 'tickets.index.col_service_center',
                'required'        => false,
                'default_visible' => $hasMultipleCenters,
            ],
            'type' => [
                'key'             => 'type',
                'label_key'       => 'tickets.index.th_type',
                'required'        => false,
                'default_visible' => true,
            ],
            'subject' => [
                'key'             => 'subject',
                'label_key'       => 'tickets.index.th_subject_category',
                'required'        => true,
                'default_visible' => true,
            ],
            'priority' => [
                'key'             => 'priority',
                'label_key'       => 'tickets.index.th_priority',
                'required'        => false,
                'default_visible' => true,
            ],
            'status' => [
                'key'             => 'status',
                'label_key'       => 'tickets.index.th_status_activity',
                'required'        => false,
                'default_visible' => true,
            ],
            'due_date' => [
                'key'             => 'due_date',
                'label_key'       => 'tickets.index.th_due',
                'required'        => false,
                'default_visible' => true,
            ],
            'requester' => [
                'key'             => 'requester',
                'label_key'       => 'tickets.index.th_requester',
                'required'        => false,
                'default_visible' => !$isRequesterView,
            ],
            'assignee' => [
                'key'             => 'assignee',
                'label_key'       => 'tickets.index.th_assignee',
                'required'        => false,
                'default_visible' => true,
            ],
            'created_at' => [
                'key'             => 'created_at',
                'label_key'       => 'tickets.index.col_created_at',
                'required'        => false,
                'default_visible' => false,
            ],
            'updated_at' => [
                'key'             => 'updated_at',
                'label_key'       => 'tickets.index.th_updated',
                'required'        => false,
                'default_visible' => true,
            ],
            'actions' => [
                'key'             => 'actions',
                'label_key'       => 'tickets.index.th_action',
                'required'        => false,
                'default_visible' => true,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function getDefaultTablePreferences(string $tableKey, array $context = []): TablePreferencesDto
    {
        $definitions = $this->getColumnDefinitions($tableKey, $context);
        $order = array_keys($definitions);
        $visible = [];
        foreach ($definitions as $key => $meta) {
            if ($meta['required'] || $meta['default_visible']) {
                $visible[] = $key;
            }
        }

        return new TablePreferencesDto(
            tableKey: $tableKey,
            order:    $order,
            visible:  $visible,
        );
    }

    /**
     * Lädt die normalisierte Tabellen-Konfiguration eines Benutzers (mit Fallback auf Defaults).
     *
     * @param array<string, mixed> $context
     */
    public function getTablePreferences(int $userId, string $tableKey, array $context = []): TablePreferencesDto
    {
        $defaults = $this->getDefaultTablePreferences($tableKey, $context);
        if ($userId <= 0) {
            return $defaults;
        }

        $allPrefs = $this->userRepository->findUiPreferencesById($userId);
        $tables = $allPrefs['tables'] ?? null;
        if (!is_array($tables) || !isset($tables[$tableKey]) || !is_array($tables[$tableKey])) {
            return $defaults;
        }

        $saved = $tables[$tableKey];
        $savedOrder = is_array($saved['order'] ?? null) ? $saved['order'] : [];
        $savedVisible = is_array($saved['visible'] ?? null) ? $saved['visible'] : $defaults->visible;

        return $this->normalize($tableKey, $savedOrder, $savedVisible, $context);
    }

    /**
     * Validiert und speichert die Tabellen-Konfiguration strikt für das eigene Benutzerkonto.
     *
     * @param array<string, mixed> $context
     */
    public function saveTablePreferences(int $userId, TablePreferencesDto $dto, array $context = []): TablePreferencesDto
    {
        if ($userId <= 0) {
            throw new ValidationException('Ungültige Benutzer-ID.');
        }

        $normalized = $this->normalize($dto->tableKey, $dto->order, $dto->visible, $context);

        $allPrefs = $this->userRepository->findUiPreferencesById($userId);
        if (!isset($allPrefs['tables']) || !is_array($allPrefs['tables'])) {
            $allPrefs['tables'] = [];
        }

        $allPrefs['tables'][$normalized->tableKey] = [
            'order'   => $normalized->order,
            'visible' => $normalized->visible,
        ];

        $this->userRepository->updateUiPreferences($userId, $allPrefs, $this->clock->now());

        return $normalized;
    }

    /**
     * Entfernt benutzerdefinierte Tabellen-Einstellungen und liefert die Standardwerte zurück.
     *
     * @param array<string, mixed> $context
     */
    public function resetTablePreferences(int $userId, string $tableKey, array $context = []): TablePreferencesDto
    {
        if ($userId <= 0) {
            throw new ValidationException('Ungültige Benutzer-ID.');
        }

        $defaults = $this->getDefaultTablePreferences($tableKey, $context);
        $allPrefs = $this->userRepository->findUiPreferencesById($userId);

        if (isset($allPrefs['tables']) && is_array($allPrefs['tables']) && array_key_exists($tableKey, $allPrefs['tables'])) {
            unset($allPrefs['tables'][$tableKey]);
            if ($allPrefs['tables'] === []) {
                unset($allPrefs['tables']);
            }
            $this->userRepository->updateUiPreferences($userId, $allPrefs, $this->clock->now());
        }

        return $defaults;
    }

    /**
     * @param array<int|string, mixed> $rawOrder
     * @param array<int|string, mixed> $rawVisible
     * @param array<string, mixed> $context
     */
    private function normalize(string $tableKey, array $rawOrder, array $rawVisible, array $context = []): TablePreferencesDto
    {
        $definitions = $this->getColumnDefinitions($tableKey, $context);
        $allowedKeys = array_keys($definitions);
        $allowedLookup = array_flip($allowedKeys);

        // 1. Reihenfolge gegen Whitelist bereinigen, Duplikate entfernen und fehlende Spalten ergänzen
        $order = [];
        $seenOrder = [];
        foreach ($rawOrder as $entry) {
            if (!is_string($entry) || !isset($allowedLookup[$entry]) || isset($seenOrder[$entry])) {
                continue;
            }
            $order[] = $entry;
            $seenOrder[$entry] = true;
        }
        foreach ($allowedKeys as $defaultKey) {
            if (!isset($seenOrder[$defaultKey])) {
                $order[] = $defaultKey;
                $seenOrder[$defaultKey] = true;
            }
        }

        // 2. Sichtbarkeit gegen Whitelist bereinigen und Pflichtspalten zwingend aktiv halten
        $visibleSet = [];
        foreach ($rawVisible as $entry) {
            if (is_string($entry) && isset($allowedLookup[$entry])) {
                $visibleSet[$entry] = true;
            }
        }
        foreach ($definitions as $key => $meta) {
            if ($meta['required']) {
                $visibleSet[$key] = true;
            }
        }

        // Sichtbare Spalten in konsistenter Anzeigereihenfolge ausgeben
        $visible = [];
        foreach ($order as $col) {
            if (isset($visibleSet[$col])) {
                $visible[] = $col;
            }
        }

        return new TablePreferencesDto(
            tableKey: $tableKey,
            order:    $order,
            visible:  $visible,
        );
    }
}
