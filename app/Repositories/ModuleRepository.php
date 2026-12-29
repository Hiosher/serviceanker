<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\DTOs\Module\RequestModuleStateChangeDto;
use App\Enums\ModuleRequestStatus;
use App\Enums\SystemModule;
use App\Models\ModuleActivationRequest;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

class ModuleRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private ?PDO $pdo = null
    ) {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->utc = new DateTimeZone('UTC');
    }

    public function getModuleSetting(string $moduleKey): ?string
    {
        try {
            $settingKey = str_contains($moduleKey, '.')
                ? $moduleKey
                : 'module.' . $moduleKey . '.enabled';
            $stmt = $this->pdo->prepare("SELECT `setting_value` FROM `system_settings` WHERE `setting_key` = :key LIMIT 1");
            $stmt->execute([':key' => $settingKey]);

            $val = $stmt->fetchColumn();
            if ($val !== false && $val !== null) {
                return (string) $val;
            }

            // Fallback für Legacy-Format module.dashboard.<key>.enabled
            if (str_starts_with($moduleKey, 'dashboard.')) {
                $legacyKey = 'module.' . $moduleKey . '.enabled';
                $stmtLegacy = $this->pdo->prepare("SELECT `setting_value` FROM `system_settings` WHERE `setting_key` = :key LIMIT 1");
                $stmtLegacy->execute([':key' => $legacyKey]);
                $valLegacy = $stmtLegacy->fetchColumn();
                if ($valLegacy !== false && $valLegacy !== null) {
                    return (string) $valLegacy;
                }
            }

            return null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, string>
     */
    public function getAllModuleSettings(): array
    {
        try {
            $stmt = $this->pdo->prepare("SELECT `setting_key`, `setting_value` FROM `system_settings` WHERE `setting_key` LIKE 'module.%.enabled'");
            $stmt->execute();

            $results = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $key = (string) $row['setting_key'];
                // Key hat das Format module.<module_key>.enabled
                if (preg_match('/^module\.(.+)\.enabled$/', $key, $m)) {
                    $results[$m[1]] = (string) ($row['setting_value'] ?? '');
                }
            }
            return $results;
        } catch (Throwable) {
            return [];
        }
    }

    public function setModuleSetting(string $moduleKey, bool $enabled, DateTimeImmutable $nowUtc): void
    {
        $settingKey = str_contains($moduleKey, '.')
            ? $moduleKey
            : 'module.' . $moduleKey . '.enabled';
        $timestamp  = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $valStr     = $enabled ? '1' : '0';

        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `system_settings`
            WHERE `setting_key` = :key
        ");
        $checkStmt->execute([':key' => $settingKey]);

        if ((int) $checkStmt->fetchColumn() > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE `system_settings`
                SET `setting_value` = :value,
                    `updated_at` = :updated_at
                WHERE `setting_key` = :key
            ");
            $stmt->execute([
                ':value'      => $valStr,
                ':updated_at' => $timestamp,
                ':key'        => $settingKey,
            ]);
        } else {
            $stmt = $this->pdo->prepare("
                INSERT INTO `system_settings` (`setting_key`, `setting_value`, `created_at`, `updated_at`)
                VALUES (:key, :value, :created_at, :updated_at)
            ");
            $stmt->execute([
                ':key'        => $settingKey,
                ':value'      => $valStr,
                ':created_at' => $timestamp,
                ':updated_at' => $timestamp,
            ]);
        }

        // Legacy-Key bereinigen falls vorhanden
        if (str_starts_with($moduleKey, 'dashboard.')) {
            try {
                $legacyKey = 'module.' . $moduleKey . '.enabled';
                $delStmt = $this->pdo->prepare("DELETE FROM `system_settings` WHERE `setting_key` = :key");
                $delStmt->execute([':key' => $legacyKey]);
            } catch (Throwable) {
                // Ignore cleanup errors
            }
        }
    }

    public function getRawSetting(string $settingKey): ?string
    {
        try {
            $stmt = $this->pdo->prepare("SELECT `setting_value` FROM `system_settings` WHERE `setting_key` = :key LIMIT 1");
            $stmt->execute([':key' => $settingKey]);

            $val = $stmt->fetchColumn();
            if ($val !== false && $val !== null) {
                return (string) $val;
            }

            return null;
        } catch (Throwable) {
            return null;
        }
    }

    public function setRawSetting(string $settingKey, string $value, DateTimeImmutable $nowUtc): void
    {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `system_settings`
            WHERE `setting_key` = :key
        ");
        $checkStmt->execute([':key' => $settingKey]);

        if ((int) $checkStmt->fetchColumn() > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE `system_settings`
                SET `setting_value` = :value,
                    `updated_at` = :updated_at
                WHERE `setting_key` = :key
            ");
            $stmt->execute([
                ':value'      => $value,
                ':updated_at' => $timestamp,
                ':key'        => $settingKey,
            ]);
        } else {
            $stmt = $this->pdo->prepare("
                INSERT INTO `system_settings` (`setting_key`, `setting_value`, `created_at`, `updated_at`)
                VALUES (:key, :value, :created_at, :updated_at)
            ");
            $stmt->execute([
                ':key'        => $settingKey,
                ':value'      => $value,
                ':created_at' => $timestamp,
                ':updated_at' => $timestamp,
            ]);
        }
    }

    public function insertRequest(RequestModuleStateChangeDto $dto, DateTimeImmutable $nowUtc): int
    {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `module_activation_requests`
                (`module_key`, `requested_state`, `reason`, `requested_by_user_id`, `status`, `created_at`, `updated_at`)
            VALUES
                (:module_key, :requested_state, :reason, :requested_by_user_id, :status, :created_at, :updated_at)
        ");

        $stmt->execute([
            ':module_key'           => $dto->module->value,
            ':requested_state'      => $dto->requestedState ? 1 : 0,
            ':reason'               => $dto->reason,
            ':requested_by_user_id' => $dto->requestedByUserId,
            ':status'               => ModuleRequestStatus::PENDING->value,
            ':created_at'           => $timestamp,
            ':updated_at'           => $timestamp,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findRequestById(int $id): ?ModuleActivationRequest
    {
        try {
            $stmt = $this->pdo->prepare($this->baseSelect() . " WHERE mar.`id` = :id LIMIT 1");
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return $row ? $this->hydrate($row) : null;
        } catch (Throwable $e) {
            error_log('ModuleRepository::findRequestById error: ' . $e->getMessage());
            return null;
        }
    }

    public function findPendingRequestForModule(string $moduleKey): ?ModuleActivationRequest
    {
        try {
            $stmt = $this->pdo->prepare(
                $this->baseSelect() . " WHERE mar.`module_key` = :module_key AND mar.`status` = :status ORDER BY mar.`id` DESC LIMIT 1"
            );
            $stmt->execute([
                ':module_key' => $moduleKey,
                ':status'     => ModuleRequestStatus::PENDING->value,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return $row ? $this->hydrate($row) : null;
        } catch (Throwable $e) {
            error_log('ModuleRepository::findPendingRequestForModule error: ' . $e->getMessage());
            return null;
        }
    }

    public function countPendingRequests(): int
    {
        try {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) FROM `module_activation_requests` WHERE `status` = :status"
            );
            $stmt->execute([':status' => ModuleRequestStatus::PENDING->value]);

            return (int) $stmt->fetchColumn();
        } catch (Throwable $e) {
            error_log('ModuleRepository::countPendingRequests error: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * @return array<ModuleActivationRequest>
     */
    public function getPendingRequests(): array
    {
        try {
            $stmt = $this->pdo->prepare(
                $this->baseSelect() . " WHERE mar.`status` = :status ORDER BY mar.`created_at` ASC"
            );
            $stmt->execute([':status' => ModuleRequestStatus::PENDING->value]);

            $results = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $results[] = $this->hydrate($row);
            }
            return $results;
        } catch (Throwable $e) {
            error_log('ModuleRepository::getPendingRequests error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * @return array<ModuleActivationRequest>
     */
    public function getAllRequests(int $limit = 50): array
    {
        try {
            $stmt = $this->pdo->prepare(
                $this->baseSelect() . " ORDER BY mar.`id` DESC LIMIT :limit"
            );
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();

            $results = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $results[] = $this->hydrate($row);
            }
            return $results;
        } catch (Throwable $e) {
            error_log('ModuleRepository::getAllRequests error: ' . $e->getMessage());
            return [];
        }
    }

    public function updateRequestDecision(
        int $requestId,
        ModuleRequestStatus $decision,
        int $reviewerUserId,
        ?string $comment,
        DateTimeImmutable $nowUtc
    ): void {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `module_activation_requests`
            SET
                `status` = :status,
                `reviewed_by_user_id` = :reviewed_by_user_id,
                `reviewed_at` = :reviewed_at,
                `review_comment` = :review_comment,
                `updated_at` = :updated_at
            WHERE `id` = :id
              AND `status` = 'pending'
        ");

        $stmt->execute([
            ':id'                  => $requestId,
            ':status'              => $decision->value,
            ':reviewed_by_user_id' => $reviewerUserId,
            ':reviewed_at'         => $timestamp,
            ':review_comment'      => $comment,
            ':updated_at'          => $timestamp,
        ]);

        if ($stmt->rowCount() === 0) {
            throw new \DomainException("Der Freigabeantrag ID #{$requestId} wurde bereits bearbeitet.");
        }
    }

    private function baseSelect(): string
    {
        return "SELECT
                    mar.*,
                    CASE WHEN u_req.`id` IS NOT NULL THEN CONCAT(u_req.`first_name`, ' ', u_req.`last_name`) ELSE NULL END AS requester_name,
                    CASE WHEN u_rev.`id` IS NOT NULL THEN CONCAT(u_rev.`first_name`, ' ', u_rev.`last_name`) ELSE NULL END AS reviewer_name
                FROM `module_activation_requests` mar
                LEFT JOIN `users` u_req ON u_req.`id` = mar.`requested_by_user_id`
                LEFT JOIN `users` u_rev ON u_rev.`id` = mar.`reviewed_by_user_id`";
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): ModuleActivationRequest
    {
        $module = SystemModule::tryFrom((string) $row['module_key']) ?? SystemModule::TICKETING;
        $status = ModuleRequestStatus::tryFrom((string) $row['status']) ?? ModuleRequestStatus::PENDING;

        return new ModuleActivationRequest(
            id: (int) $row['id'],
            module: $module,
            requestedState: (bool) $row['requested_state'],
            reason: (string) ($row['reason'] ?? ''),
            requestedByUserId: (int) $row['requested_by_user_id'],
            status: $status,
            reviewedByUserId: isset($row['reviewed_by_user_id']) ? (int) $row['reviewed_by_user_id'] : null,
            reviewedAt: !empty($row['reviewed_at']) ? new DateTimeImmutable((string) $row['reviewed_at'], $this->utc) : null,
            reviewComment: isset($row['review_comment']) ? (string) $row['review_comment'] : null,
            createdAt: new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt: new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            requesterName: isset($row['requester_name']) ? (string) $row['requester_name'] : null,
            reviewerName: isset($row['reviewer_name']) ? (string) $row['reviewer_name'] : null,
        );
    }
}
