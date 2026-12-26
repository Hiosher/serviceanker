<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\TicketCoRequester;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * PDO-Repository für zusätzliche Melder (Mitmelder / Co-Requester) an Tickets (F-114).
 * Multi-DBMS-kompatibel (MySQL/MariaDB, PostgreSQL, MS SQL Server, SQLite).
 */
class TicketCoRequesterRepository
{
    private DateTimeZone $utc;
    private ?bool $tableExistsCache = null;

    public function __construct(
        private PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * Prüft auf SQLite-Testdatenbanken ohne Fehler, ob die Tabelle existiert (in Produktion immer true).
     */
    private function tableExists(): bool
    {
        if ($this->tableExistsCache !== null) {
            return $this->tableExistsCache;
        }

        try {
            $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver !== 'sqlite') {
                return $this->tableExistsCache = true;
            }
            $stmt = $this->pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'ticket_co_requesters' LIMIT 1");
            return $this->tableExistsCache = ($stmt !== false && $stmt->fetchColumn() !== false);
        } catch (Throwable) {
            return $this->tableExistsCache = true;
        }
    }

    /**
     * @return list<TicketCoRequester>
     */
    public function findByTicketId(int $ticketId): array
    {
        if ($ticketId <= 0 || !$this->tableExists()) {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT
                tcr.*,
                TRIM(CONCAT(COALESCE(u.`first_name`, ''), ' ', COALESCE(u.`last_name`, ''))) AS `user_name`,
                u.`email` AS `user_email`,
                u.`department` AS `user_department`,
                CASE
                    WHEN ab.`id` IS NOT NULL THEN TRIM(CONCAT(COALESCE(ab.`first_name`, ''), ' ', COALESCE(ab.`last_name`, '')))
                    ELSE NULL
                END AS `added_by_name`
            FROM `ticket_co_requesters` tcr
            INNER JOIN `users` u ON u.`id` = tcr.`user_id`
            LEFT JOIN `users` ab ON ab.`id` = tcr.`added_by_user_id`
            WHERE tcr.`ticket_id` = :ticket_id
            ORDER BY tcr.`created_at` ASC, tcr.`id` ASC
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    /**
     * @return list<int>
     */
    public function findUserIdsByTicketId(int $ticketId): array
    {
        if ($ticketId <= 0 || !$this->tableExists()) {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT `user_id`
            FROM `ticket_co_requesters`
            WHERE `ticket_id` = :ticket_id
            ORDER BY `created_at` ASC, `id` ASC
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $ids = [];
        while ($val = $stmt->fetchColumn()) {
            $uid = (int) $val;
            if ($uid > 0) {
                $ids[] = $uid;
            }
        }

        return array_values(array_unique($ids));
    }

    public function isCoRequester(int $ticketId, int $userId): bool
    {
        if ($ticketId <= 0 || $userId <= 0 || !$this->tableExists()) {
            return false;
        }

        $stmt = $this->pdo->prepare("
            SELECT 1
            FROM `ticket_co_requesters`
            WHERE `ticket_id` = :ticket_id
              AND `user_id` = :user_id
            LIMIT 1
        ");
        $stmt->execute([
            ':ticket_id' => $ticketId,
            ':user_id'   => $userId,
        ]);

        return $stmt->fetchColumn() !== false;
    }

    public function isEmailCoRequesterOnTicket(int $ticketId, string $email): bool
    {
        $clean = strtolower(trim($email));
        if ($ticketId <= 0 || $clean === '' || !$this->tableExists()) {
            return false;
        }

        $stmt = $this->pdo->prepare("
            SELECT 1
            FROM `ticket_co_requesters` tcr
            INNER JOIN `users` u ON u.`id` = tcr.`user_id`
            WHERE tcr.`ticket_id` = :ticket_id
              AND u.`is_active` = 1
              AND LOWER(u.`email`) = :email
            LIMIT 1
        ");
        $stmt->execute([
            ':ticket_id' => $ticketId,
            ':email'     => $clean,
        ]);

        return $stmt->fetchColumn() !== false;
    }

    public function countByTicketId(int $ticketId): int
    {
        if ($ticketId <= 0 || !$this->tableExists()) {
            return 0;
        }

        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `ticket_co_requesters`
            WHERE `ticket_id` = :ticket_id
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return list<int>
     */
    public function findTicketIdsForCoRequesterUser(int $userId): array
    {
        if ($userId <= 0 || !$this->tableExists()) {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT `ticket_id`
            FROM `ticket_co_requesters`
            WHERE `user_id` = :user_id
        ");
        $stmt->execute([':user_id' => $userId]);

        $ids = [];
        while ($val = $stmt->fetchColumn()) {
            $tid = (int) $val;
            if ($tid > 0) {
                $ids[] = $tid;
            }
        }

        return array_values(array_unique($ids));
    }

    public function insert(
        int $ticketId,
        int $userId,
        ?int $addedByUserId,
        bool $confidentialAcknowledged,
        DateTimeImmutable $nowUtc,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_co_requesters` (
                `ticket_id`,
                `user_id`,
                `added_by_user_id`,
                `confidential_acknowledged`,
                `created_at`
            ) VALUES (
                :ticket_id,
                :user_id,
                :added_by_user_id,
                :confidential_acknowledged,
                :created_at
            )
        ");

        $stmt->execute([
            ':ticket_id'                 => $ticketId,
            ':user_id'                   => $userId,
            ':added_by_user_id'          => $addedByUserId,
            ':confidential_acknowledged' => $confidentialAcknowledged ? 1 : 0,
            ':created_at'                => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function deleteByTicketAndUser(int $ticketId, int $userId): bool
    {
        if ($ticketId <= 0 || $userId <= 0 || !$this->tableExists()) {
            return false;
        }

        $stmt = $this->pdo->prepare("
            DELETE FROM `ticket_co_requesters`
            WHERE `ticket_id` = :ticket_id
              AND `user_id` = :user_id
        ");
        $stmt->execute([
            ':ticket_id' => $ticketId,
            ':user_id'   => $userId,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function deleteAllByTicketId(int $ticketId): int
    {
        if ($ticketId <= 0 || !$this->tableExists()) {
            return 0;
        }

        $stmt = $this->pdo->prepare("
            DELETE FROM `ticket_co_requesters`
            WHERE `ticket_id` = :ticket_id
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        return $stmt->rowCount();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): TicketCoRequester
    {
        $rawName = trim((string) ($row['user_name'] ?? ''));
        $addedByName = isset($row['added_by_name']) && is_string($row['added_by_name']) && trim($row['added_by_name']) !== ''
            ? trim($row['added_by_name'])
            : null;

        return new TicketCoRequester(
            id:                       (int) $row['id'],
            ticketId:                 (int) $row['ticket_id'],
            userId:                   (int) $row['user_id'],
            userName:                 $rawName !== '' ? $rawName : (string) ($row['user_email'] ?? ('User #' . (int) $row['user_id'])),
            userEmail:                (string) ($row['user_email'] ?? ''),
            userDepartment:           isset($row['user_department']) && is_string($row['user_department']) && trim($row['user_department']) !== ''
                ? trim($row['user_department'])
                : null,
            addedByUserId:            isset($row['added_by_user_id']) && $row['added_by_user_id'] !== null
                ? (int) $row['added_by_user_id']
                : null,
            addedByName:              $addedByName,
            confidentialAcknowledged: !empty($row['confidential_acknowledged']),
            createdAt:                new DateTimeImmutable((string) $row['created_at'], $this->utc),
        );
    }
}
