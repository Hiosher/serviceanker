<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\PasswordReset;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class PasswordResetRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private readonly PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function create(
        int $userId,
        string $tokenHash,
        DateTimeImmutable $expiresAt,
        ?int $createdByUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?DateTimeImmutable $createdAt = null
    ): int {
        $createdAtStr = ($createdAt ?? new DateTimeImmutable('now', $this->utc))
            ->setTimezone($this->utc)
            ->format('Y-m-d H:i:s');
        $expiresAtStr = $expiresAt->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `password_resets` (
                `user_id`,
                `token_hash`,
                `expires_at`,
                `created_by_user_id`,
                `ip_address`,
                `user_agent`,
                `created_at`
            ) VALUES (
                :user_id,
                :token_hash,
                :expires_at,
                :created_by_user_id,
                :ip_address,
                :user_agent,
                :created_at
            )
        ");

        $stmt->execute([
            ':user_id'            => $userId,
            ':token_hash'         => $tokenHash,
            ':expires_at'         => $expiresAtStr,
            ':created_by_user_id' => $createdByUserId,
            ':ip_address'         => $ipAddress,
            ':user_agent'         => $userAgent,
            ':created_at'         => $createdAtStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findByTokenHash(string $tokenHash): ?PasswordReset
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `password_resets`
            WHERE `token_hash` = :token_hash
            ORDER BY `id` DESC
            LIMIT 1
        ");
        $stmt->execute([':token_hash' => $tokenHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        return $this->mapRowToModel($row);
    }

    public function findValidByTokenHash(string $tokenHash, DateTimeImmutable $nowUtc): ?PasswordReset
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `password_resets`
            WHERE `token_hash` = :token_hash
              AND `used_at` IS NULL
              AND `expires_at` > :now
            ORDER BY `id` DESC
            LIMIT 1
        ");
        $stmt->execute([
            ':token_hash' => $tokenHash,
            ':now'        => $nowStr,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        return $this->mapRowToModel($row);
    }

    public function markAsUsed(int $id, DateTimeImmutable $nowUtc): void
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `password_resets`
            SET `used_at` = :used_at
            WHERE `id` = :id
              AND `used_at` IS NULL
        ");
        $stmt->execute([
            ':used_at' => $nowStr,
            ':id'      => $id,
        ]);

        if ($stmt->rowCount() === 0) {
            throw new \App\Exceptions\ValidationException(
                'Dieser Link zum Zurücksetzen des Kennworts wurde bereits verwendet oder ist ungültig.'
            );
        }
    }

    public function hasRecentPendingForUser(int $userId, DateTimeImmutable $sinceUtc): bool
    {
        $sinceStr = $sinceUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            SELECT 1
            FROM `password_resets`
            WHERE `user_id` = :user_id
              AND `used_at` IS NULL
              AND `created_at` > :since
            LIMIT 1
        ");
        $stmt->execute([
            ':user_id' => $userId,
            ':since'   => $sinceStr,
        ]);

        return $stmt->fetchColumn() !== false;
    }

    public function invalidatePendingForUser(int $userId, DateTimeImmutable $nowUtc): void
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `password_resets`
            SET `used_at` = :now
            WHERE `user_id` = :user_id
              AND `used_at` IS NULL
        ");
        $stmt->execute([
            ':now'     => $nowStr,
            ':user_id' => $userId,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mapRowToModel(array $row): PasswordReset
    {
        return new PasswordReset(
            id:              (int) $row['id'],
            userId:          (int) $row['user_id'],
            tokenHash:       (string) $row['token_hash'],
            expiresAt:       new DateTimeImmutable((string) $row['expires_at'], $this->utc),
            usedAt:          isset($row['used_at']) && $row['used_at'] !== null
                                ? new DateTimeImmutable((string) $row['used_at'], $this->utc)
                                : null,
            createdByUserId: isset($row['created_by_user_id']) && $row['created_by_user_id'] !== null
                                ? (int) $row['created_by_user_id']
                                : null,
            ipAddress:       isset($row['ip_address']) ? (string) $row['ip_address'] : null,
            userAgent:       isset($row['user_agent']) ? (string) $row['user_agent'] : null,
            createdAt:       new DateTimeImmutable((string) $row['created_at'], $this->utc),
        );
    }
}
