<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\QuickLinkCreateDto;
use App\DTOs\QuickLinkUpdateDto;
use App\Models\UserQuickLink;
use PDO;
use Throwable;

class UserQuickLinkRepository
{
    public function __construct(
        protected PDO $pdo
    ) {}

    /**
     * @return list<UserQuickLink>
     */
    public function findByUserId(int $userId): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, user_id, title, url, icon, sort_order, created_at, updated_at
                FROM user_quick_links
                WHERE user_id = :user_id
                ORDER BY sort_order ASC, id ASC
            ");
            $stmt->execute([':user_id' => $userId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $result = [];
            foreach ($rows as $row) {
                $result[] = UserQuickLink::fromDatabaseRow($row);
            }

            return $result;
        } catch (Throwable) {
            $this->ensureTableExists();
            return [];
        }
    }

    public function findById(int $id): ?UserQuickLink
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, user_id, title, url, icon, sort_order, created_at, updated_at
                FROM user_quick_links
                WHERE id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return $row ? UserQuickLink::fromDatabaseRow($row) : null;
        } catch (Throwable) {
            $this->ensureTableExists();
            return null;
        }
    }

    public function findByUserAndUrl(int $userId, string $url): ?UserQuickLink
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, user_id, title, url, icon, sort_order, created_at, updated_at
                FROM user_quick_links
                WHERE user_id = :user_id AND url = :url
                LIMIT 1
            ");
            $stmt->execute([
                ':user_id' => $userId,
                ':url' => $url,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return $row ? UserQuickLink::fromDatabaseRow($row) : null;
        } catch (Throwable) {
            $this->ensureTableExists();
            return null;
        }
    }

    public function countByUserId(int $userId): int
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM user_quick_links WHERE user_id = :user_id
            ");
            $stmt->execute([':user_id' => $userId]);
            return (int) $stmt->fetchColumn();
        } catch (Throwable) {
            $this->ensureTableExists();
            return 0;
        }
    }

    public function create(QuickLinkCreateDto $dto): UserQuickLink
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO user_quick_links (user_id, title, url, icon, sort_order, created_at, updated_at)
            VALUES (:user_id, :title, :url, :icon, :sort_order, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':user_id' => $dto->userId,
            ':title' => $dto->title,
            ':url' => $dto->url,
            ':icon' => $dto->icon,
            ':sort_order' => $dto->sortOrder,
        ]);

        $id = (int) $this->pdo->lastInsertId();
        return $this->findById($id) ?? new UserQuickLink(
            id: $id,
            userId: $dto->userId,
            title: $dto->title,
            url: $dto->url,
            icon: $dto->icon,
            sortOrder: $dto->sortOrder
        );
    }

    public function update(QuickLinkUpdateDto $dto): ?UserQuickLink
    {
        $stmt = $this->pdo->prepare("
            UPDATE user_quick_links
            SET title = :title,
                url = :url,
                icon = :icon,
                sort_order = :sort_order,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id AND user_id = :user_id
        ");
        $stmt->execute([
            ':id' => $dto->id,
            ':user_id' => $dto->userId,
            ':title' => $dto->title,
            ':url' => $dto->url,
            ':icon' => $dto->icon,
            ':sort_order' => $dto->sortOrder,
        ]);

        return $this->findById($dto->id);
    }

    public function delete(int $id, int $userId): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM user_quick_links
                WHERE id = :id AND user_id = :user_id
            ");
            $stmt->execute([
                ':id' => $id,
                ':user_id' => $userId,
            ]);

            return $stmt->rowCount() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param int $userId
     * @param list<int> $orderedIds
     */
    public function updateSortOrders(int $userId, array $orderedIds): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE user_quick_links
            SET sort_order = :sort_order, updated_at = CURRENT_TIMESTAMP
            WHERE id = :id AND user_id = :user_id
        ");

        foreach ($orderedIds as $index => $id) {
            $stmt->execute([
                ':sort_order' => $index,
                ':id' => $id,
                ':user_id' => $userId,
            ]);
        }
    }

    private function ensureTableExists(): void
    {
        if ($this->pdo->inTransaction()) {
            return;
        }

        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS user_quick_links (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        user_id INTEGER NOT NULL,
                        title VARCHAR(60) NOT NULL,
                        url VARCHAR(255) NOT NULL,
                        icon VARCHAR(40) NOT NULL DEFAULT 'bookmark',
                        sort_order INTEGER NOT NULL DEFAULT 0,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                    )
                ");
            } elseif ($driver === 'pgsql') {
                $this->pdo->exec('
                    CREATE TABLE IF NOT EXISTS "user_quick_links" (
                        "id" SERIAL PRIMARY KEY,
                        "user_id" INTEGER NOT NULL,
                        "title" VARCHAR(60) NOT NULL,
                        "url" VARCHAR(255) NOT NULL,
                        "icon" VARCHAR(40) NOT NULL DEFAULT \'bookmark\',
                        "sort_order" INTEGER NOT NULL DEFAULT 0,
                        "created_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        "updated_at" TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                    )
                ');
            } elseif ($driver === 'sqlsrv') {
                $this->pdo->exec("
                    IF NOT EXISTS (SELECT * FROM sys.tables WHERE name = 'user_quick_links')
                    BEGIN
                        CREATE TABLE [user_quick_links] (
                            [id] INT IDENTITY(1,1) PRIMARY KEY,
                            [user_id] INT NOT NULL,
                            [title] NVARCHAR(60) NOT NULL,
                            [url] NVARCHAR(255) NOT NULL,
                            [icon] NVARCHAR(40) NOT NULL DEFAULT 'bookmark',
                            [sort_order] INT NOT NULL DEFAULT 0,
                            [created_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME(),
                            [updated_at] DATETIME2 NOT NULL DEFAULT SYSUTCDATETIME()
                        );
                    END
                ");
            } else {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS user_quick_links (
                        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        user_id INT UNSIGNED NOT NULL,
                        title VARCHAR(60) NOT NULL,
                        url VARCHAR(255) NOT NULL,
                        icon VARCHAR(40) NOT NULL DEFAULT 'bookmark',
                        sort_order INT NOT NULL DEFAULT 0,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        INDEX idx_uql_user_sort (user_id, sort_order)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
                ");
            }
        } catch (Throwable) {
            // Ignore if already exists or insufficient DDL privileges
        }
    }
}

