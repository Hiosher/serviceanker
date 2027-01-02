<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

/**
 * Optionales Sicherheits-Interface für Import-/Export-Handler, die Daten nach Akteur-Kontext
 * und vertraulichen Service-Centern isolieren (F-135).
 *
 * Wird von `ImportService` und `ExportService` automatisch vor jeder Validierung, Ausführung
 * oder Datenabfrage befüllt, sofern der Handler dieses Interface implementiert.
 */
interface ActorScopedImportExportHandlerInterface
{
    public function setActorContext(
        int $actorUserId,
        bool $isSystemAdmin,
        bool $canViewAllServiceCenters,
    ): void;
}
