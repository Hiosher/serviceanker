<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\TicketType;
use App\Models\TicketNumberAlias;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Reine PDO-Persistenzschicht für historische Ticketnummern-Aliase (F-117).
 * Keine Geschäftslogik und keine Transaktionssteuerung in diesem Repository (Architekturregel 3).
 */
class TicketNumberAliasRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function insert(
        int $ticketId,
        string $aliasNumber,
        TicketType $previousType,
        string $replacedByNumber,
        ?int $actorUserId,
        string $reason,
        DateTimeImmutable $nowUtc,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_number_aliases` (
                `ticket_id`,
                `alias_number`,
                `previous_type`,
                `replaced_by_number`,
                `reclassified_by_user_id`,
                `reason`,
                `created_at`
            ) VALUES (
                :ticket_id,
                :alias_number,
                :previous_type,
                :replaced_by_number,
                :reclassified_by_user_id,
                :reason,
                :created_at
            )
        ");

        $stmt->execute([
            ':ticket_id'               => $ticketId,
            ':alias_number'            => strtoupper(trim($aliasNumber)),
            ':previous_type'           => $previousType->value,
            ':replaced_by_number'      => strtoupper(trim($replacedByNumber)),
            ':reclassified_by_user_id' => ($actorUserId !== null && $actorUserId > 0) ? $actorUserId : null,
            ':reason'                  => trim($reason),
            ':created_at'              => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<TicketNumberAlias>
     */
    public function findByTicketId(int $ticketId): array
    {
        if ($ticketId <= 0) {
            return [];
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT
                    tna.*,
                    CASE
                        WHEN u.`id` IS NOT NULL THEN TRIM(CONCAT(COALESCE(u.`first_name`, ''), ' ', COALESCE(u.`last_name`, '')))
                        ELSE NULL
                    END AS `reclassified_by_name`
                FROM `ticket_number_aliases` tna
                LEFT JOIN `users` u ON u.`id` = tna.`reclassified_by_user_id`
                WHERE tna.`ticket_id` = :ticket_id
                ORDER BY tna.`created_at` DESC, tna.`id` DESC
            ");
            $stmt->execute([':ticket_id' => $ticketId]);
        } catch (\Throwable) {
            return [];
        }

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (is_array($row)) {
                $items[] = $this->hydrate($row);
            }
        }

        return $items;
    }

    public function findLatestByTicketId(int $ticketId): ?TicketNumberAlias
    {
        $all = $this->findByTicketId($ticketId);
        return $all[0] ?? null;
    }

    public function findByAliasNumber(string $aliasNumber): ?TicketNumberAlias
    {
        $normalized = strtoupper(trim($aliasNumber));
        if ($normalized === '') {
            return null;
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT
                    tna.*,
                    CASE
                        WHEN u.`id` IS NOT NULL THEN TRIM(CONCAT(COALESCE(u.`first_name`, ''), ' ', COALESCE(u.`last_name`, '')))
                        ELSE NULL
                    END AS `reclassified_by_name`
                FROM `ticket_number_aliases` tna
                LEFT JOIN `users` u ON u.`id` = tna.`reclassified_by_user_id`
                WHERE UPPER(tna.`alias_number`) = :alias_number
                LIMIT 1
            ");
            $stmt->execute([':alias_number' => $normalized]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $this->hydrate($row) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function findTicketIdByAliasNumber(string $aliasNumber): ?int
    {
        $normalized = strtoupper(trim($aliasNumber));
        if ($normalized === '') {
            return null;
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT `ticket_id`
                FROM `ticket_number_aliases`
                WHERE UPPER(`alias_number`) = :alias_number
                LIMIT 1
            ");
            $stmt->execute([':alias_number' => $normalized]);
            $val = $stmt->fetchColumn();
            return ($val !== false && (int) $val > 0) ? (int) $val : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Ermittelt die höchste belegte laufende Nummer für ein Präfix und einen UTC-Tag
     * aus den archivierten Aliasen, um Kollisionen/Wiederverwendung auszuschließen.
     */
    public function findMaxSequenceForPrefixAndDay(string $prefix, string $dayStr): int
    {
        $cleanPrefix = strtoupper(trim($prefix));
        $escapedPrefix = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cleanPrefix);
        $escapedDay = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($dayStr));
        $pattern = $escapedPrefix . '#' . $escapedDay . '-%';

        $maxSeq = 0;
        try {
            $stmt = $this->pdo->prepare("
                SELECT `alias_number`
                FROM `ticket_number_aliases`
                WHERE `alias_number` LIKE :pattern ESCAPE '!'
            ");
            if ($stmt !== false && $stmt->execute([':pattern' => $pattern])) {
                $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
                if (is_array($rows)) {
                    foreach ($rows as $num) {
                        if (preg_match('/-(\d+)$/', (string) $num, $matches)) {
                            $val = (int) $matches[1];
                            if ($val > $maxSeq) {
                                $maxSeq = $val;
                            }
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // Tolerant gegenüber älteren Schemas in isolierten Legacy-Tests
        }

        return $maxSeq;
    }

    /**
     * Lädt alle historischen Alias-Nummern gruppiert nach Ticket-ID (Batch-Abfrage ohne N+1).
     *
     * @param list<int> $ticketIds
     * @return array<int, list<string>>
     */
    public function findAliasNumbersByTicketIds(array $ticketIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ticketIds), static fn(int $id): bool => $id > 0)));
        if ($cleanIds === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach ($cleanIds as $idx => $tid) {
            $key = ':tid_' . $idx;
            $placeholders[] = $key;
            $params[$key] = $tid;
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT `ticket_id`, `alias_number`
                FROM `ticket_number_aliases`
                WHERE `ticket_id` IN (" . implode(', ', $placeholders) . ")
                ORDER BY `created_at` DESC, `id` DESC
            ");
            $stmt->execute($params);
        } catch (\Throwable) {
            return [];
        }

        $map = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $tid = (int) $row['ticket_id'];
            $map[$tid][] = (string) $row['alias_number'];
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): TicketNumberAlias
    {
        $prevType = TicketType::tryFrom((string) ($row['previous_type'] ?? '')) ?? TicketType::SERVICE_REQUEST;
        $rawActorName = isset($row['reclassified_by_name']) && is_string($row['reclassified_by_name'])
            ? trim($row['reclassified_by_name'])
            : '';

        return new TicketNumberAlias(
            id:                   (int) $row['id'],
            ticketId:             (int) $row['ticket_id'],
            aliasNumber:          (string) $row['alias_number'],
            previousType:         $prevType,
            replacedByNumber:     (string) $row['replaced_by_number'],
            reclassifiedByUserId: isset($row['reclassified_by_user_id']) && $row['reclassified_by_user_id'] !== null
                ? (int) $row['reclassified_by_user_id']
                : null,
            reclassifiedByName:   $rawActorName !== '' ? $rawActorName : null,
            reason:               (string) ($row['reason'] ?? ''),
            createdAt:            new DateTimeImmutable((string) $row['created_at'], $this->utc),
        );
    }
}
