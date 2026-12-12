<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use Throwable;

class NotificationPreferenceRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    /**
     * Lädt alle gespeicherten Benachrichtigungs-Präferenzen eines Benutzers als Key-Value-Map.
     *
     * @return array<string, bool> Map von event_key => email_enabled
     */
    public function findByUserId(int $userId): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT `event_key`, `email_enabled`
                FROM `user_notification_preferences`
                WHERE `user_id` = :user_id
            ");
            $stmt->execute([':user_id' => $userId]);

            $results = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $results[(string) $row['event_key']] = (int) $row['email_enabled'] === 1;
            }

            return $results;
        } catch (Throwable) {
            $this->ensureTableExists();
            return [];
        }
    }

    /**
     * Prüft, ob ein spezifischer Eintrag für einen Benutzer und Event-Key existiert.
     * Gibt null zurück, wenn der Benutzer noch keine individuelle Einstellung hinterlegt hat.
     */
    public function isEmailEnabled(int $userId, string $eventKey): ?bool
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT `email_enabled`
                FROM `user_notification_preferences`
                WHERE `user_id` = :user_id AND `event_key` = :event_key
                LIMIT 1
            ");
            $stmt->execute([
                ':user_id'   => $userId,
                ':event_key' => $eventKey,
            ]);

            $val = $stmt->fetchColumn();
            if ($val === false) {
                return null;
            }

            return (int) $val === 1;
        } catch (Throwable) {
            $this->ensureTableExists();
            return null;
        }
    }

    /**
     * Speichert oder aktualisiert eine Liste von Benachrichtigungs-Präferenzen für einen Benutzer.
     *
     * @param array<string, bool> $preferences Map von event_key => email_enabled
     */
    public function savePreferences(int $userId, array $preferences): void
    {
        try {
            $this->executeSave($userId, $preferences);
        } catch (Throwable $e) {
            $inTransaction = false;
            try {
                $inTransaction = $this->pdo->inTransaction();
            } catch (Throwable) {
                // Uninitialisiertes Mock-PDO in Tests ignorieren
            }
            if ($inTransaction) {
                throw $e;
            }
            $this->ensureTableExists();
            $this->executeSave($userId, $preferences);
        }
    }

    private function executeSave(int $userId, array $preferences): void
    {
        $nowStr = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `user_notification_preferences`
            WHERE `user_id` = :user_id AND `event_key` = :event_key
        ");
        $updateStmt = $this->pdo->prepare("
            UPDATE `user_notification_preferences`
            SET `email_enabled` = :email_enabled,
                `updated_at`    = :updated_at
            WHERE `user_id` = :user_id AND `event_key` = :event_key
        ");
        $insertStmt = $this->pdo->prepare("
            INSERT INTO `user_notification_preferences` (`user_id`, `event_key`, `email_enabled`, `created_at`, `updated_at`)
            VALUES (:user_id, :event_key, :email_enabled, :created_at, :updated_at)
        ");

        foreach ($preferences as $eventKey => $enabled) {
            $checkStmt->execute([
                ':user_id'   => $userId,
                ':event_key' => $eventKey,
            ]);
            if ((int) $checkStmt->fetchColumn() > 0) {
                $updateStmt->execute([
                    ':email_enabled' => $enabled ? 1 : 0,
                    ':updated_at'    => $nowStr,
                    ':user_id'       => $userId,
                    ':event_key'     => $eventKey,
                ]);
            } else {
                $insertStmt->execute([
                    ':user_id'       => $userId,
                    ':event_key'     => $eventKey,
                    ':email_enabled' => $enabled ? 1 : 0,
                    ':created_at'    => $nowStr,
                    ':updated_at'    => $nowStr,
                ]);
            }
        }
    }

    /**
     * Entfernt alle individuellen Einstellungen eines Benutzers (Setzt auf System-Defaults zurück).
     */
    public function deleteForUser(int $userId): void
    {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM `user_notification_preferences` WHERE `user_id` = :user_id");
            $stmt->execute([':user_id' => $userId]);
        } catch (Throwable) {
            $this->ensureTableExists();
        }
    }

    /**
     * Stellt sicher, dass die Tabelle existiert, falls noch keine Migration ausgeführt wurde.
     */
    private function ensureTableExists(): void
    {
        try {
            // DDL (`CREATE TABLE IF NOT EXISTS`) erzwingt in MySQL/MariaDB ein implizites COMMIT
            // und darf niemals innerhalb einer laufenden Transaktion ausgeführt werden.
            if ($this->pdo->inTransaction()) {
                return;
            }
            $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS user_notification_preferences (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        user_id INTEGER NOT NULL,
                        event_key VARCHAR(64) NOT NULL,
                        email_enabled SMALLINT NOT NULL DEFAULT 1,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        UNIQUE (user_id, event_key)
                    )
                ");
            } elseif ($driver === 'pgsql') {
                $this->pdo->exec('
                    CREATE TABLE IF NOT EXISTS "user_notification_preferences" (
                        "id" SERIAL PRIMARY KEY,
                        "user_id" INTEGER NOT NULL,
                        "event_key" VARCHAR(64) NOT NULL,
                        "email_enabled" SMALLINT NOT NULL DEFAULT 1,
                        "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        CONSTRAINT "uniq_user_event" UNIQUE ("user_id", "event_key")
                    )
                ');
            } elseif ($driver === 'sqlsrv') {
                $this->pdo->exec("
                    IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'user_notification_preferences')
                    BEGIN
                        CREATE TABLE [user_notification_preferences] (
                            [id] INT IDENTITY(1,1) PRIMARY KEY,
                            [user_id] INT NOT NULL,
                            [event_key] NVARCHAR(64) NOT NULL,
                            [email_enabled] TINYINT NOT NULL DEFAULT 1,
                            [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
                            [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
                            CONSTRAINT [uniq_user_event] UNIQUE ([user_id], [event_key])
                        );
                    END
                ");
            } else {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS `user_notification_preferences` (
                        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `user_id` INT UNSIGNED NOT NULL,
                        `event_key` VARCHAR(64) NOT NULL COMMENT 'z. B. ticket.assigned, approval.requested, sla.warning',
                        `email_enabled` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = E-Mail aktiv, 0 = E-Mail stummgeschaltet',
                        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        UNIQUE KEY `uniq_user_event` (`user_id`, `event_key`),
                        INDEX `idx_unp_user` (`user_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }
        } catch (Throwable) {
            // Ignorieren falls keine DDL-Rechte vorhanden
        }
    }
}
