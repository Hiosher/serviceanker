<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveCertificationScheduleDto;
use App\Models\ConfigurationItem;
use App\Models\IrmCertificationSchedule;
use App\Models\IrmTargetSystemSnapshot;
use DateTimeImmutable;
use PDO;
use Throwable;

class IrmCertificationScheduleRepository
{
    public function __construct(
        private readonly PDO $pdo,
    ) {}

    public function findByCiId(int $ciId): ?IrmCertificationSchedule
    {
        if ($ciId <= 0) {
            return null;
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT s.*,
                       rev.first_name AS reviewer_first_name, rev.last_name AS reviewer_last_name,
                       upd.first_name AS updated_by_first_name, upd.last_name AS updated_by_last_name
                FROM irm_certification_schedules s
                LEFT JOIN users rev ON s.default_reviewer_id = rev.id
                LEFT JOIN users upd ON s.updated_by = upd.id
                WHERE s.ci_id = :ci_id
                LIMIT 1
            ");
            if ($stmt === false) {
                return null;
            }
            $stmt->execute([':ci_id' => $ciId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return is_array($row) ? IrmCertificationSchedule::fromDatabaseRow($row) : null;
        } catch (\PDOException $e) {
            if ($this->isMissingTableException($e)) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * @return array<int, IrmCertificationSchedule> Indexed by ci_id
     */
    public function findAllIndexedByCiId(): array
    {
        try {
            $stmt = $this->pdo->query("
                SELECT s.*,
                       rev.first_name AS reviewer_first_name, rev.last_name AS reviewer_last_name,
                       upd.first_name AS updated_by_first_name, upd.last_name AS updated_by_last_name
                FROM irm_certification_schedules s
                LEFT JOIN users rev ON s.default_reviewer_id = rev.id
                LEFT JOIN users upd ON s.updated_by = upd.id
                ORDER BY s.ci_id ASC
            ");
            if ($stmt === false) {
                return [];
            }

            $result = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $schedule = IrmCertificationSchedule::fromDatabaseRow($row);
                $result[$schedule->ciId] = $schedule;
            }

            return $result;
        } catch (\PDOException $e) {
            if ($this->isMissingTableException($e)) {
                return [];
            }
            throw $e;
        }
    }

    /**
     * Liefert alle aktiv geplanten Turnusse (`interval_type <> 'none'`).
     *
     * @return list<IrmCertificationSchedule>
     */
    public function findActiveScheduled(): array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT s.*,
                       rev.first_name AS reviewer_first_name, rev.last_name AS reviewer_last_name,
                       upd.first_name AS updated_by_first_name, upd.last_name AS updated_by_last_name
                FROM irm_certification_schedules s
                LEFT JOIN users rev ON s.default_reviewer_id = rev.id
                LEFT JOIN users upd ON s.updated_by = upd.id
                WHERE s.interval_type <> :none_interval
                ORDER BY s.next_due_date ASC, s.ci_id ASC
            ");
            if ($stmt === false) {
                return [];
            }
            $stmt->execute([':none_interval' => 'none']);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return array_map(static fn(array $r): IrmCertificationSchedule => IrmCertificationSchedule::fromDatabaseRow($r), $rows);
        } catch (\PDOException $e) {
            if ($this->isMissingTableException($e)) {
                return [];
            }
            throw $e;
        }
    }

    private function isMissingTableException(\PDOException $e): bool
    {
        $msg = strtolower($e->getMessage());
        return str_contains($msg, 'no such table')
            || str_contains($msg, "doesn't exist")
            || str_contains($msg, 'does not exist')
            || str_contains($msg, 'invalid object name')
            || str_contains($msg, 'base table or view not found');
    }

    /**
     * Multi-DBMS-portables Upsert ohne dialektspezifisches `ON DUPLICATE KEY UPDATE`.
     */
    public function upsert(
        SaveCertificationScheduleDto $dto,
        int $actorUserId,
        DateTimeImmutable $nowUtc,
        ?DateTimeImmutable $lastCompletedAt = null,
        ?int $lastCompletedCampaignId = null,
    ): int {
        $nowStr = $nowUtc->format('Y-m-d H:i:s');
        $existingStmt = $this->pdo->prepare("
            SELECT id FROM irm_certification_schedules WHERE ci_id = :ci_id LIMIT 1
        ");
        $existingStmt->execute([':ci_id' => $dto->ciId]);
        $existingId = $existingStmt->fetchColumn();

        if ($existingId !== false && (int) $existingId > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE irm_certification_schedules
                SET interval_type                = :interval_type,
                    campaign_type                = :campaign_type,
                    next_due_date                = :next_due_date,
                    default_reviewer_id          = :default_reviewer_id,
                    deadline_days_override       = :deadline_days_override,
                    auto_start_on_fresh_snapshot = :auto_start_on_fresh_snapshot,
                    last_blocker_code            = NULL,
                    last_blocker_message         = NULL,
                    updated_by                   = :updated_by,
                    updated_at                   = :updated_at
                WHERE id = :id
            ");
            $stmt->execute([
                ':id'                           => (int) $existingId,
                ':interval_type'                => $dto->intervalType->value,
                ':campaign_type'                => $dto->campaignType->value,
                ':next_due_date'                => $dto->nextDueDate,
                ':default_reviewer_id'          => $dto->defaultReviewerId,
                ':deadline_days_override'       => $dto->deadlineDaysOverride,
                ':auto_start_on_fresh_snapshot' => $dto->autoStartOnFreshSnapshot ? 1 : 0,
                ':updated_by'                   => $actorUserId > 0 ? $actorUserId : null,
                ':updated_at'                   => $nowStr,
            ]);

            return (int) $existingId;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO irm_certification_schedules
                (ci_id, interval_type, campaign_type, next_due_date, default_reviewer_id,
                 deadline_days_override, auto_start_on_fresh_snapshot,
                 last_completed_at, last_completed_campaign_id,
                 last_blocker_code, last_blocker_message, updated_by, created_at, updated_at)
            VALUES
                (:ci_id, :interval_type, :campaign_type, :next_due_date, :default_reviewer_id,
                 :deadline_days_override, :auto_start_on_fresh_snapshot,
                 :last_completed_at, :last_completed_campaign_id,
                 NULL, NULL, :updated_by, :created_at, :updated_at)
        ");
        $stmt->execute([
            ':ci_id'                        => $dto->ciId,
            ':interval_type'                => $dto->intervalType->value,
            ':campaign_type'                => $dto->campaignType->value,
            ':next_due_date'                => $dto->nextDueDate,
            ':default_reviewer_id'          => $dto->defaultReviewerId,
            ':deadline_days_override'       => $dto->deadlineDaysOverride,
            ':auto_start_on_fresh_snapshot' => $dto->autoStartOnFreshSnapshot ? 1 : 0,
            ':last_completed_at'            => $lastCompletedAt?->format('Y-m-d H:i:s'),
            ':last_completed_campaign_id'   => $lastCompletedCampaignId,
            ':updated_by'                   => $actorUserId > 0 ? $actorUserId : null,
            ':created_at'                   => $nowStr,
            ':updated_at'                   => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateCompletionAndNextDue(
        int $scheduleId,
        ?string $nextDueDate,
        DateTimeImmutable $completedAtUtc,
        int $campaignId,
        DateTimeImmutable $nowUtc,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE irm_certification_schedules
            SET next_due_date              = :next_due_date,
                last_completed_at          = :last_completed_at,
                last_completed_campaign_id = :last_completed_campaign_id,
                last_blocker_code          = NULL,
                last_blocker_message       = NULL,
                updated_at                 = :updated_at
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'                         => $scheduleId,
            ':next_due_date'              => $nextDueDate,
            ':last_completed_at'          => $completedAtUtc->format('Y-m-d H:i:s'),
            ':last_completed_campaign_id' => $campaignId,
            ':updated_at'                 => $nowUtc->format('Y-m-d H:i:s'),
        ]);
    }

    public function updateBlocker(
        int $scheduleId,
        ?string $blockerCode,
        ?string $blockerMessage,
        DateTimeImmutable $nowUtc,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE irm_certification_schedules
            SET last_blocker_code    = :code,
                last_blocker_message = :message,
                updated_at           = :updated_at
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'         => $scheduleId,
            ':code'       => $blockerCode,
            ':message'    => $blockerMessage,
            ':updated_at' => $nowUtc->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Liefert aktive, nicht anonymisierte Stelleninhaber einer Position deterministisch
     * (primäre Stellenbesetzung zuerst, dann älteste Zuweisung, dann kleinste User-ID).
     *
     * @return list<array{id: int, name: string, email: string, locale: ?string}>
     */
    public function findActiveHoldersForPosition(int $positionId, string $todayYmd): array
    {
        if ($positionId <= 0) {
            return [];
        }

        $stmt = $this->pdo->prepare("
            SELECT u.id, u.first_name, u.last_name, u.email, u.locale, up.is_primary, up.valid_from
            FROM user_positions up
            INNER JOIN users u ON up.user_id = u.id
            WHERE up.position_id = :pos_id
              AND up.valid_from <= :today_from
              AND (up.valid_until IS NULL OR up.valid_until >= :today_until)
              AND u.is_active = 1
              AND (u.is_anonymized IS NULL OR u.is_anonymized = 0)
            ORDER BY up.is_primary DESC, up.valid_from ASC, u.id ASC
        ");
        $stmt->execute([
            ':pos_id'      => $positionId,
            ':today_from'  => $todayYmd,
            ':today_until' => $todayYmd,
        ]);

        $holders = [];
        $seen = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $uid = (int) $row['id'];
            if (isset($seen[$uid])) {
                continue;
            }
            $seen[$uid] = true;
            $holders[] = [
                'id'     => $uid,
                'name'   => trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? ''))),
                'email'  => (string) ($row['email'] ?? ''),
                'locale' => isset($row['locale']) && $row['locale'] !== '' ? (string) $row['locale'] : null,
            ];
        }

        return $holders;
    }

    /**
     * Prüft, ob ein Benutzer für das gegebene CI als Fachverantwortlicher oder Berechtigungsmanager
     * (direkt oder über aktive Stellenbesetzung) zuständig ist (`irm.ci.manage_entitlements`).
     */
    public function isUserResponsibleForCi(int $userId, ConfigurationItem $ci, string $todayYmd): bool
    {
        if ($userId <= 0) {
            return false;
        }

        if ($ci->businessOwnerId === $userId || $ci->accessManagerId === $userId) {
            return true;
        }

        $posIds = array_values(array_unique(array_filter([
            $ci->businessOwnerPositionId,
            $ci->accessManagerPositionId,
        ], static fn(?int $v): bool => $v !== null && $v > 0)));

        if ($posIds === []) {
            return false;
        }

        $placeholders = [];
        $params = [
            ':user_id'     => $userId,
            ':today_from'  => $todayYmd,
            ':today_until' => $todayYmd,
        ];
        foreach ($posIds as $idx => $pid) {
            $key = ':pid_' . $idx;
            $placeholders[] = $key;
            $params[$key] = $pid;
        }

        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM user_positions
            WHERE user_id = :user_id
              AND position_id IN (" . implode(', ', $placeholders) . ")
              AND valid_from <= :today_from
              AND (valid_until IS NULL OR valid_until >= :today_until)
        ");
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Liefert die Anzahl aktiver Benutzerberechtigungen pro CI-ID.
     *
     * @return array<int, int>
     */
    public function countActiveEntitlementsIndexedByCiId(): array
    {
        $stmt = $this->pdo->query("
            SELECT e.ci_id, COUNT(ue.id) AS active_count
            FROM irm_user_entitlements ue
            INNER JOIN irm_entitlements e ON ue.entitlement_id = e.id
            WHERE ue.status = 'active'
            GROUP BY e.ci_id
        ");

        $counts = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $counts[(int) $row['ci_id']] = (int) $row['active_count'];
        }

        return $counts;
    }

    /**
     * Liefert den jeweils neuesten Zielsystem-Snapshot pro CI-ID.
     *
     * @return array<int, IrmTargetSystemSnapshot>
     */
    public function findLatestSnapshotsIndexedByCiId(): array
    {
        try {
            $stmt = $this->pdo->query("
                SELECT s.*, ci.name AS ci_name,
                       u.first_name AS imported_by_first_name, u.last_name AS imported_by_last_name
                FROM irm_target_system_snapshots s
                INNER JOIN configuration_items ci ON s.ci_id = ci.id
                LEFT JOIN users u ON s.imported_by = u.id
                ORDER BY s.snapshot_date DESC, s.id DESC
            ");

            $latest = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $ciId = (int) $row['ci_id'];
                if (!isset($latest[$ciId])) {
                    $latest[$ciId] = IrmTargetSystemSnapshot::fromDatabaseRow($row);
                }
            }

            return $latest;
        } catch (Throwable) {
            return [];
        }
    }
}
