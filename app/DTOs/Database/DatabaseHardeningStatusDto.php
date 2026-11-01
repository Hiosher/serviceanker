<?php
declare(strict_types=1);

namespace App\DTOs\Database;

/**
 * Statusbericht über das aktuell konfigurierte RDBMS-Rollenmodell und Härtungsstufe.
 */
final readonly class DatabaseHardeningStatusDto
{
    /**
     * @param string                                  $activeTier       Aktive Stufe ('a', 'b', 'c')
     * @param string                                  $activeTierLabel  Lesbare Bezeichnung der Stufe
     * @param string                                  $driver           Aktiver RDBMS-Treiber
     * @param string                                  $database         Name der Datenbank
     * @param string                                  $runtimeUser      Runtime-App-Benutzer
     * @param string|null                             $migrationUser    Migrations-User (falls konfiguriert)
     * @param string|null                             $auditorUser      Auditor-User (falls konfiguriert)
     * @param bool                                    $hasMigrationUser Ob ein separater Migrations-User definiert ist
     * @param bool                                    $hasAuditorUser   Ob ein separater Auditor-User definiert ist
     * @param bool                                    $isHardened       Ob mindestens Stufe B (Least-Privilege) erreicht ist
     * @param list<DatabaseHardeningCheckItemDto>     $checks           Optionale Liste von Live-Prüfergebnissen
     */
    public function __construct(
        public string $activeTier,
        public string $activeTierLabel,
        public string $driver,
        public string $database,
        public string $runtimeUser,
        public ?string $migrationUser = null,
        public ?string $auditorUser = null,
        public bool $hasMigrationUser = false,
        public bool $hasAuditorUser = false,
        public bool $isHardened = false,
        public array $checks = [],
    ) {}
}

