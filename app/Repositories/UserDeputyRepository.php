<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveUserDeputyDto;
use App\Models\UserDeputy;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

class UserDeputyRepository
{
    private DateTimeZone $utc;

    public function __construct(
        protected PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function findById(int $id): ?UserDeputy
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT ud.*,
                       u.first_name AS user_first_name, u.last_name AS user_last_name, u.email AS user_email,
                       dep.first_name AS deputy_first_name, dep.last_name AS deputy_last_name, dep.email AS deputy_email
                FROM user_deputies ud
                LEFT JOIN users u ON u.id = ud.user_id
                LEFT JOIN users dep ON dep.id = ud.deputy_user_id
                WHERE ud.id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return $row ? UserDeputy::fromDatabaseRow($row) : null;
        } catch (Throwable) {
            $this->ensureTableExists();
            return null;
        }
    }

    public function findByUserAndDeputy(int $userId, int $deputyUserId): ?UserDeputy
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT ud.*,
                       u.first_name AS user_first_name, u.last_name AS user_last_name, u.email AS user_email,
                       dep.first_name AS deputy_first_name, dep.last_name AS deputy_last_name, dep.email AS deputy_email
                FROM user_deputies ud
                LEFT JOIN users u ON u.id = ud.user_id
                LEFT JOIN users dep ON dep.id = ud.deputy_user_id
                WHERE ud.user_id = :user_id AND ud.deputy_user_id = :deputy_user_id
                LIMIT 1
            ");
            $stmt->execute([
                ':user_id'        => $userId,
                ':deputy_user_id' => $deputyUserId,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return $row ? UserDeputy::fromDatabaseRow($row) : null;
        } catch (Throwable) {
            $this->ensureTableExists();
            return null;
        }
    }

    /**
     * Liefert alle Stellvertreter, die für den angegebenen Benutzer hinterlegt sind.
     *
     * @return list<UserDeputy>
     */
    public function findDeputiesForUser(int $userId, bool $onlyActive = false): array
    {
        try {
            $sql = "
                SELECT ud.*,
                       u.first_name AS user_first_name, u.last_name AS user_last_name, u.email AS user_email,
                       dep.first_name AS deputy_first_name, dep.last_name AS deputy_last_name, dep.email AS deputy_email
                FROM user_deputies ud
                LEFT JOIN users u ON u.id = ud.user_id
                LEFT JOIN users dep ON dep.id = ud.deputy_user_id
                LEFT JOIN roles r_prin ON r_prin.id = u.role_id
                LEFT JOIN roles r_dep ON r_dep.id = dep.role_id
                WHERE ud.user_id = :user_id
            ";
            if ($onlyActive) {
                $sql .= " AND ud.is_active = 1
                          AND u.is_active = 1
                          AND u.is_anonymized = 0
                          AND dep.is_active = 1
                          AND dep.is_anonymized = 0
                          AND r_dep.base_role <> 'revisor'
                          AND r_dep.slug <> 'revisor'
                          AND (r_dep.base_role <> 'requester' OR r_prin.base_role = 'requester')";
            }
            $sql .= " ORDER BY ud.is_active DESC, dep.last_name ASC, dep.first_name ASC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':user_id' => $userId]);

            $results = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $results[] = UserDeputy::fromDatabaseRow($row);
            }

            return $results;
        } catch (Throwable) {
            $this->ensureTableExists();
            return [];
        }
    }

    /**
     * Liefert alle Vertretungsverhältnisse, bei denen der angegebene Benutzer als Stellvertreter agiert.
     *
     * @return list<UserDeputy>
     */
    public function findPrincipalsForDeputy(int $deputyUserId, bool $onlyActive = false): array
    {
        try {
            $sql = "
                SELECT ud.*,
                       u.first_name AS user_first_name, u.last_name AS user_last_name, u.email AS user_email,
                       dep.first_name AS deputy_first_name, dep.last_name AS deputy_last_name, dep.email AS deputy_email
                FROM user_deputies ud
                LEFT JOIN users u ON u.id = ud.user_id
                LEFT JOIN users dep ON dep.id = ud.deputy_user_id
                LEFT JOIN roles r_prin ON r_prin.id = u.role_id
                LEFT JOIN roles r_dep ON r_dep.id = dep.role_id
                WHERE ud.deputy_user_id = :deputy_user_id
            ";
            if ($onlyActive) {
                $sql .= " AND ud.is_active = 1
                          AND u.is_active = 1
                          AND u.is_anonymized = 0
                          AND dep.is_active = 1
                          AND dep.is_anonymized = 0
                          AND r_dep.base_role <> 'revisor'
                          AND r_dep.slug <> 'revisor'
                          AND (r_dep.base_role <> 'requester' OR r_prin.base_role = 'requester')";
            }
            $sql .= " ORDER BY ud.is_active DESC, u.last_name ASC, u.first_name ASC";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':deputy_user_id' => $deputyUserId]);

            $results = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $results[] = UserDeputy::fromDatabaseRow($row);
            }

            return $results;
        } catch (Throwable) {
            $this->ensureTableExists();
            return [];
        }
    }

    /**
     * Prüft, ob $deputyUserId zum Referenzzeitpunkt ein aktiver und zeitlich gültiger
     * Stellvertreter für $principalUserId ist.
     */
    public function isDeputyFor(int $principalUserId, int $deputyUserId, ?DateTimeImmutable $date = null): bool
    {
        if ($principalUserId === $deputyUserId || $principalUserId <= 0 || $deputyUserId <= 0) {
            return false;
        }

        try {
            $deputies = $this->findDeputiesForUser($principalUserId, onlyActive: true);
            foreach ($deputies as $deputy) {
                if ($deputy->deputyUserId === $deputyUserId && $deputy->isCurrentlyValid($date)) {
                    return true;
                }
            }
            return false;
        } catch (Throwable) {
            $this->ensureTableExists();
            return false;
        }
    }

    public function insert(SaveUserDeputyDto $dto, DateTimeImmutable $nowUtc): int
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO user_deputies (user_id, deputy_user_id, valid_from, valid_until, is_active, created_at, updated_at)
            VALUES (:user_id, :deputy_user_id, :valid_from, :valid_until, :is_active, :created_at, :updated_at)
        ");
        $stmt->execute([
            ':user_id'        => $dto->userId,
            ':deputy_user_id' => $dto->deputyUserId,
            ':valid_from'     => ($dto->validFrom !== null && $dto->validFrom !== '') ? $dto->validFrom : null,
            ':valid_until'    => ($dto->validUntil !== null && $dto->validUntil !== '') ? $dto->validUntil : null,
            ':is_active'      => $dto->isActive ? 1 : 0,
            ':created_at'     => $nowStr,
            ':updated_at'     => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, SaveUserDeputyDto $dto, DateTimeImmutable $nowUtc): bool
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE user_deputies
            SET deputy_user_id = :deputy_user_id,
                valid_from     = :valid_from,
                valid_until    = :valid_until,
                is_active      = :is_active,
                updated_at     = :updated_at
            WHERE id = :id AND user_id = :user_id
        ");
        $stmt->execute([
            ':id'             => $id,
            ':user_id'        => $dto->userId,
            ':deputy_user_id' => $dto->deputyUserId,
            ':valid_from'     => ($dto->validFrom !== null && $dto->validFrom !== '') ? $dto->validFrom : null,
            ':valid_until'    => ($dto->validUntil !== null && $dto->validUntil !== '') ? $dto->validUntil : null,
            ':is_active'      => $dto->isActive ? 1 : 0,
            ':updated_at'     => $nowStr,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function setActive(int $id, int $userId, bool $isActive, DateTimeImmutable $nowUtc): bool
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE user_deputies
            SET is_active = :is_active,
                updated_at = :updated_at
            WHERE id = :id AND user_id = :user_id
        ");
        $stmt->execute([
            ':id'         => $id,
            ':user_id'    => $userId,
            ':is_active'  => $isActive ? 1 : 0,
            ':updated_at' => $nowStr,
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Deaktiviert alle aktiven Stellvertretungen, bei denen der angegebene Benutzer als Stellvertreter
     * eingetragen ist (SA-M02: bei Konto-Deaktivierung oder Abstufung auf Revisor/Requester).
     */
    public function deactivateByDeputyUserId(int $deputyUserId, DateTimeImmutable $nowUtc): int
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE user_deputies
            SET is_active = 0,
                updated_at = :updated_at
            WHERE deputy_user_id = :deputy_user_id
              AND is_active = 1
        ");
        $stmt->execute([
            ':deputy_user_id' => $deputyUserId,
            ':updated_at'     => $nowStr,
        ]);

        return $stmt->rowCount();
    }

    /**
     * Deaktiviert alle aktiven Stellvertretungen, bei denen der angegebene Benutzer als
     * vertretener Prinzipal eingetragen ist (SA-AUD-M10: bei Konto-Deaktivierung oder Austritt).
     */
    public function deactivateByPrincipalUserId(int $principalUserId, DateTimeImmutable $nowUtc): int
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE user_deputies
            SET is_active = 0,
                updated_at = :updated_at
            WHERE user_id = :user_id
              AND is_active = 1
        ");
        $stmt->execute([
            ':user_id'    => $principalUserId,
            ':updated_at' => $nowStr,
        ]);

        return $stmt->rowCount();
    }

    public function delete(int $id, ?int $userId = null): bool
    {
        $sql = "DELETE FROM user_deputies WHERE id = :id";
        $params = [':id' => $id];
        if ($userId !== null && $userId > 0) {
            $sql .= " AND user_id = :user_id";
            $params[':user_id'] = $userId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount() > 0;
    }

    public function ensureTableExists(): void
    {
        try {
            // DDL (`CREATE TABLE IF NOT EXISTS`) erzwingt in MySQL/MariaDB ein implizites COMMIT
            // und würde eine laufende Service-Transaktion abbrechen (`There is no active transaction`).
            if ($this->pdo->inTransaction()) {
                return;
            }
            $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS user_deputies (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        user_id INTEGER NOT NULL,
                        deputy_user_id INTEGER NOT NULL,
                        valid_from TEXT NULL,
                        valid_until TEXT NULL,
                        is_active INTEGER NOT NULL DEFAULT 1,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        UNIQUE (user_id, deputy_user_id)
                    )
                ");
            } elseif ($driver === 'pgsql') {
                $this->pdo->exec('
                    CREATE TABLE IF NOT EXISTS "user_deputies" (
                        "id" SERIAL PRIMARY KEY,
                        "user_id" INTEGER NOT NULL,
                        "deputy_user_id" INTEGER NOT NULL,
                        "valid_from" DATE NULL,
                        "valid_until" DATE NULL,
                        "is_active" SMALLINT NOT NULL DEFAULT 1,
                        "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        CONSTRAINT "uniq_user_deputy" UNIQUE ("user_id", "deputy_user_id")
                    )
                ');
            } elseif ($driver === 'sqlsrv') {
                $this->pdo->exec("
                    IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'user_deputies')
                    BEGIN
                        CREATE TABLE [user_deputies] (
                            [id] INT IDENTITY(1,1) PRIMARY KEY,
                            [user_id] INT NOT NULL,
                            [deputy_user_id] INT NOT NULL,
                            [valid_from] DATE NULL,
                            [valid_until] DATE NULL,
                            [is_active] TINYINT NOT NULL DEFAULT 1,
                            [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
                            [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
                            CONSTRAINT [uniq_user_deputy] UNIQUE ([user_id], [deputy_user_id])
                        );
                    END
                ");
            } else {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS `user_deputies` (
                        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `user_id` INT UNSIGNED NOT NULL,
                        `deputy_user_id` INT UNSIGNED NOT NULL,
                        `valid_from` DATE NULL,
                        `valid_until` DATE NULL,
                        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        UNIQUE KEY `uniq_user_deputy` (`user_id`, `deputy_user_id`),
                        INDEX `idx_deputy_user` (`deputy_user_id`),
                        INDEX `idx_user_deputy_active` (`user_id`, `is_active`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }
        } catch (Throwable) {
            // Ignorieren falls keine DDL-Rechte vorhanden
        }
    }
}

