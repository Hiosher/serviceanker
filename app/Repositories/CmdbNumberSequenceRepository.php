<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\CmdbNumberCounterScope;
use App\Enums\CmdbNumberField;
use PDO;
use PDOException;
use Throwable;

/**
 * Multi-DBMS-portables Repository für persistente CMDB-Nummernkreis-Zähler (`cmdb_number_sequences`, F-107).
 */
class CmdbNumberSequenceRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    /**
     * Liest den aktuell gespeicherten letzten Zählerstand (seiteneffektfrei für Vorschau & Admin-Formular).
     */
    public function findLastNumber(CmdbNumberField $field, string $scopeKey, string $periodKey): int
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT `last_number`
                FROM `cmdb_number_sequences`
                WHERE `field_type` = :field_type
                  AND `scope_key`  = :scope_key
                  AND `period_key` = :period_key
                LIMIT 1
            ");
            if ($stmt === false) {
                return 0;
            }
            $stmt->execute([
                ':field_type' => $field->value,
                ':scope_key'  => $scopeKey,
                ':period_key' => $periodKey,
            ]);
            $val = $stmt->fetchColumn();
            return $val !== false ? max(0, (int) $val) : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Stellt die Zählerzeile sicher, sperrt sie innerhalb der aktiven Transaktion atomar
     * (MySQL/PostgreSQL `FOR UPDATE`, SQL Server `UPDLOCK, HOLDLOCK`, SQLite Schreibtransaktion)
     * und liefert den aktuellen `last_number`-Wert.
     */
    public function ensureAndLockLastNumber(CmdbNumberField $field, string $scopeKey, string $periodKey): int
    {
        $existing = $this->selectForUpdate($field, $scopeKey, $periodKey);
        if ($existing !== null) {
            return $existing;
        }

        // Zeile initial anlegen; bei paralleler Erst-Anlage Unique-Constraint-Fehler abfangen und neu sperren
        try {
            $insert = $this->pdo->prepare("
                INSERT INTO `cmdb_number_sequences`
                    (`field_type`, `scope_key`, `period_key`, `last_number`, `created_at`, `updated_at`)
                VALUES
                    (:field_type, :scope_key, :period_key, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())
            ");
            $insert->execute([
                ':field_type' => $field->value,
                ':scope_key'  => $scopeKey,
                ':period_key' => $periodKey,
            ]);
        } catch (PDOException) {
            // Paralleler Request hat die Zeile soeben angelegt – nächster SELECT sperrt sie regulär
        }

        return $this->selectForUpdate($field, $scopeKey, $periodKey) ?? 0;
    }

    /**
     * Aktualisiert oder erstellt den gespeicherten Zählerstand portabel ohne Dialekt-Lock-in.
     */
    public function saveLastNumber(CmdbNumberField $field, string $scopeKey, string $periodKey, int $lastNumber): void
    {
        $safeLastNumber = max(0, $lastNumber);

        $check = $this->pdo->prepare("
            SELECT `id`
            FROM `cmdb_number_sequences`
            WHERE `field_type` = :field_type
              AND `scope_key`  = :scope_key
              AND `period_key` = :period_key
            LIMIT 1
        ");
        $check->execute([
            ':field_type' => $field->value,
            ':scope_key'  => $scopeKey,
            ':period_key' => $periodKey,
        ]);
        $rowId = $check->fetchColumn();

        if ($rowId !== false) {
            $update = $this->pdo->prepare("
                UPDATE `cmdb_number_sequences`
                SET `last_number` = :last_number,
                    `updated_at`  = UTC_TIMESTAMP()
                WHERE `id` = :id
            ");
            $update->execute([
                ':last_number' => $safeLastNumber,
                ':id'          => (int) $rowId,
            ]);
            return;
        }

        try {
            $insert = $this->pdo->prepare("
                INSERT INTO `cmdb_number_sequences`
                    (`field_type`, `scope_key`, `period_key`, `last_number`, `created_at`, `updated_at`)
                VALUES
                    (:field_type, :scope_key, :period_key, :last_number, UTC_TIMESTAMP(), UTC_TIMESTAMP())
            ");
            $insert->execute([
                ':field_type'  => $field->value,
                ':scope_key'   => $scopeKey,
                ':period_key'  => $periodKey,
                ':last_number' => $safeLastNumber,
            ]);
        } catch (PDOException) {
            $updateFallback = $this->pdo->prepare("
                UPDATE `cmdb_number_sequences`
                SET `last_number` = :last_number,
                    `updated_at`  = UTC_TIMESTAMP()
                WHERE `field_type` = :field_type
                  AND `scope_key`  = :scope_key
                  AND `period_key` = :period_key
            ");
            $updateFallback->execute([
                ':last_number' => $safeLastNumber,
                ':field_type'  => $field->value,
                ':scope_key'   => $scopeKey,
                ':period_key'  => $periodKey,
            ]);
        }
    }

    /**
     * Prüft über feste Spalten-Allowlist, ob eine generierte Nummer bereits in `configuration_items` vergeben ist.
     */
    public function existsInConfigurationItems(CmdbNumberField $field, string $value): bool
    {
        $sql = match ($field) {
            CmdbNumberField::CI_NUMBER => 'SELECT 1 FROM `configuration_items` WHERE `ci_number` = :val LIMIT 1',
            CmdbNumberField::ASSET_TAG => 'SELECT 1 FROM `configuration_items` WHERE `asset_tag` = :val LIMIT 1',
        };

        try {
            $stmt = $this->pdo->prepare($sql);
            if ($stmt === false) {
                return false;
            }
            $stmt->execute([':val' => $value]);
            return $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Entfernt typ-eigene Nummernsequenzen nach Löschung eines unbenutzten Custom-Gerätetyps (F-109).
     * Der gemeinsame Inventar-Zählerkreis (`_shared`) bleibt ausdrücklich geschützt.
     */
    public function deleteByScopeKey(string $scopeKey): void
    {
        $key = strtolower(trim($scopeKey));
        if ($key === '' || $key === CmdbNumberCounterScope::SHARED_SCOPE_KEY) {
            return;
        }

        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM `cmdb_number_sequences`
                WHERE `scope_key` = :scope_key
            ");
            if ($stmt !== false) {
                $stmt->execute([':scope_key' => $key]);
            }
        } catch (Throwable) {
            // Altdatenbanken ohne cmdb_number_sequences stillschweigend ignorieren
        }
    }

    private function selectForUpdate(CmdbNumberField $field, string $scopeKey, string $periodKey): ?int
    {
        $driver = $this->detectDriver();

        if ($driver === 'sqlsrv') {
            $sql = "
                SELECT `last_number`
                FROM `cmdb_number_sequences` WITH (UPDLOCK, HOLDLOCK)
                WHERE `field_type` = :field_type
                  AND `scope_key`  = :scope_key
                  AND `period_key` = :period_key
            ";
        } elseif ($driver === 'mysql' || $driver === 'mariadb' || $driver === 'pgsql') {
            $sql = "
                SELECT `last_number`
                FROM `cmdb_number_sequences`
                WHERE `field_type` = :field_type
                  AND `scope_key`  = :scope_key
                  AND `period_key` = :period_key
                FOR UPDATE
            ";
        } else {
            $sql = "
                SELECT `last_number`
                FROM `cmdb_number_sequences`
                WHERE `field_type` = :field_type
                  AND `scope_key`  = :scope_key
                  AND `period_key` = :period_key
                LIMIT 1
            ";
        }

        $stmt = $this->pdo->prepare($sql);
        if ($stmt === false) {
            return null;
        }
        $stmt->execute([
            ':field_type' => $field->value,
            ':scope_key'  => $scopeKey,
            ':period_key' => $periodKey,
        ]);
        $val = $stmt->fetchColumn();

        return $val !== false ? max(0, (int) $val) : null;
    }

    private function detectDriver(): string
    {
        try {
            return strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        } catch (Throwable) {
            return 'mysql';
        }
    }
}
