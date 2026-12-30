<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\RequestDualControlRemovalDto;
use App\DTOs\RequestPermissionGrantDto;
use App\DTOs\RequestRoleAssignmentGrantDto;
use App\Enums\PermissionGrantStatus;
use App\Enums\PermissionGrantType;
use App\Models\PermissionGrantRequest;
use DateTimeImmutable;
use PDO;

class PermissionGrantRequestRepository
{
    public function __construct(
        protected PDO $pdo,
    ) {}

    public function insert(RequestPermissionGrantDto $dto, DateTimeImmutable $nowUtc): int
    {
        $sql = "INSERT INTO `permission_grant_requests`
                (`grant_type`, `permission_slug`, `role_id`, `requested_by_user_id`, `status`, `reason`, `created_at`, `updated_at`)
                VALUES (:grant_type, :permission_slug, :role_id, :requested_by_user_id, :status, :reason, :created_at, :updated_at)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':grant_type'            => PermissionGrantType::PERMISSION->value,
            ':permission_slug'       => $dto->permissionSlug,
            ':role_id'               => $dto->roleId,
            ':requested_by_user_id'  => $dto->requestedByUserId,
            ':status'                => PermissionGrantStatus::PENDING->value,
            ':reason'                => $dto->reason,
            ':created_at'            => $nowUtc->format('Y-m-d H:i:s'),
            ':updated_at'            => $nowUtc->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function insertRoleAssignment(RequestRoleAssignmentGrantDto $dto, DateTimeImmutable $nowUtc): int
    {
        $sql = "INSERT INTO `permission_grant_requests`
                (`grant_type`, `permission_slug`, `role_id`, `target_user_id`, `requested_by_user_id`, `status`, `reason`, `created_at`, `updated_at`)
                VALUES (:grant_type, NULL, :role_id, :target_user_id, :requested_by_user_id, :status, :reason, :created_at, :updated_at)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':grant_type'           => PermissionGrantType::ROLE_ASSIGNMENT->value,
            ':role_id'              => $dto->roleId,
            ':target_user_id'       => $dto->targetUserId,
            ':requested_by_user_id' => $dto->requestedByUserId,
            ':status'               => PermissionGrantStatus::PENDING->value,
            ':reason'               => $dto->reason,
            ':created_at'           => $nowUtc->format('Y-m-d H:i:s'),
            ':updated_at'           => $nowUtc->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function insertDualControlRemoval(RequestDualControlRemovalDto $dto, DateTimeImmutable $nowUtc): int
    {
        $sql = "INSERT INTO `permission_grant_requests`
                (`grant_type`, `permission_slug`, `role_id`, `target_user_id`, `requested_by_user_id`, `status`, `reason`, `created_at`, `updated_at`)
                VALUES (:grant_type, :permission_slug, NULL, NULL, :requested_by_user_id, :status, :reason, :created_at, :updated_at)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':grant_type'           => PermissionGrantType::DUAL_CONTROL_REMOVAL->value,
            ':permission_slug'      => $dto->permissionSlug,
            ':requested_by_user_id' => $dto->requestedByUserId,
            ':status'               => PermissionGrantStatus::PENDING->value,
            ':reason'               => $dto->reason,
            ':created_at'           => $nowUtc->format('Y-m-d H:i:s'),
            ':updated_at'           => $nowUtc->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findPendingDualControlRemovalByPermission(string $permissionSlug): ?PermissionGrantRequest
    {
        $sql = $this->baseSelect() . " WHERE pgr.`permission_slug` = :perm
                                       AND pgr.`grant_type` = :grant_type
                                       AND pgr.`status` = :status
                                       ORDER BY pgr.`id` DESC LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':perm'       => $permissionSlug,
            ':grant_type' => PermissionGrantType::DUAL_CONTROL_REMOVAL->value,
            ':status'     => PermissionGrantStatus::PENDING->value,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $this->hydrate($row) : null;
    }

    /**
     * @return list<PermissionGrantRequest>
     */
    public function findPendingDualControlRemovals(): array
    {
        $sql = $this->baseSelect() . " WHERE pgr.`grant_type` = :grant_type
                                       AND pgr.`status` = :status
                                       ORDER BY pgr.`created_at` ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':grant_type' => PermissionGrantType::DUAL_CONTROL_REMOVAL->value,
            ':status'     => PermissionGrantStatus::PENDING->value,
        ]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = $this->hydrate($row);
        }

        return $results;
    }

    public function revokeDualControlRemoval(string $permissionSlug, DateTimeImmutable $nowUtc): void
    {
        $sql = "UPDATE `permission_grant_requests`
                SET `status` = :revoked,
                    `updated_at` = :updated_at
                WHERE `permission_slug` = :perm
                  AND `grant_type` = :grant_type
                  AND `status` = :pending";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':revoked'    => PermissionGrantStatus::REVOKED->value,
            ':updated_at' => $nowUtc->format('Y-m-d H:i:s'),
            ':perm'       => $permissionSlug,
            ':grant_type' => PermissionGrantType::DUAL_CONTROL_REMOVAL->value,
            ':pending'    => PermissionGrantStatus::PENDING->value,
        ]);
    }

    public function findPendingRoleAssignmentByRoleAndUser(int $roleId, int $userId): ?PermissionGrantRequest
    {
        $sql = $this->baseSelect() . " WHERE pgr.`role_id` = :role_id
                                       AND pgr.`target_user_id` = :user_id
                                       AND pgr.`grant_type` = :grant_type
                                       AND pgr.`status` = :status
                                       ORDER BY pgr.`id` DESC LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':role_id'    => $roleId,
            ':user_id'    => $userId,
            ':grant_type' => PermissionGrantType::ROLE_ASSIGNMENT->value,
            ':status'     => PermissionGrantStatus::PENDING->value,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $this->hydrate($row) : null;
    }

    public function findById(int $id): ?PermissionGrantRequest
    {
        $sql = $this->baseSelect() . " WHERE pgr.`id` = :id LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $this->hydrate($row) : null;
    }

    public function findPendingByRoleAndPermission(int $roleId, string $permissionSlug): ?PermissionGrantRequest
    {
        $sql = $this->baseSelect() . " WHERE pgr.`role_id` = :role_id
                                       AND pgr.`permission_slug` = :perm
                                       AND pgr.`status` = :status
                                       ORDER BY pgr.`id` DESC LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':role_id' => $roleId,
            ':perm'    => $permissionSlug,
            ':status'  => PermissionGrantStatus::PENDING->value,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $this->hydrate($row) : null;
    }

    /**
     * @return list<PermissionGrantRequest>
     */
    public function findPending(): array
    {
        $sql = $this->baseSelect() . " WHERE pgr.`status` = :status ORDER BY pgr.`created_at` ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':status' => PermissionGrantStatus::PENDING->value]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = $this->hydrate($row);
        }

        return $results;
    }

    /**
     * @return list<PermissionGrantRequest>
     */
    public function findByRoleId(int $roleId): array
    {
        $sql = $this->baseSelect() . " WHERE pgr.`role_id` = :role_id ORDER BY pgr.`id` DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':role_id' => $roleId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = $this->hydrate($row);
        }

        return $results;
    }

    public function countPending(): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `permission_grant_requests` WHERE `status` = :status");
        $stmt->execute([':status' => PermissionGrantStatus::PENDING->value]);

        return (int) $stmt->fetchColumn();
    }

    public function updateDecision(
        int $id,
        PermissionGrantStatus $status,
        int $reviewerUserId,
        ?string $comment,
        DateTimeImmutable $nowUtc,
    ): void {
        $sql = "UPDATE `permission_grant_requests`
                SET `status` = :status,
                    `reviewed_by_user_id` = :reviewer_id,
                    `reviewed_at` = :reviewed_at,
                    `review_comment` = :comment,
                    `updated_at` = :updated_at
                WHERE `id` = :id
                  AND `status` = :pending_status";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':id'             => $id,
            ':status'         => $status->value,
            ':reviewer_id'    => $reviewerUserId,
            ':reviewed_at'    => $nowUtc->format('Y-m-d H:i:s'),
            ':comment'        => $comment,
            ':updated_at'     => $nowUtc->format('Y-m-d H:i:s'),
            ':pending_status' => PermissionGrantStatus::PENDING->value,
        ]);

        if ($stmt->rowCount() === 0) {
            throw new \App\Exceptions\ValidationException('Der Freigabeantrag wurde bereits parallel entschieden oder existiert nicht mehr.');
        }
    }

    public function revokeForRoleAndPermission(int $roleId, string $permissionSlug, DateTimeImmutable $nowUtc): void
    {
        $sql = "UPDATE `permission_grant_requests`
                SET `status` = :revoked,
                    `updated_at` = :updated_at
                WHERE `role_id` = :role_id
                  AND `permission_slug` = :perm
                  AND `status` = :pending";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':revoked'    => PermissionGrantStatus::REVOKED->value,
            ':updated_at' => $nowUtc->format('Y-m-d H:i:s'),
            ':role_id'    => $roleId,
            ':perm'       => $permissionSlug,
            ':pending'    => PermissionGrantStatus::PENDING->value,
        ]);
    }

    /**
     * Widerruft einen einzelnen noch offenen 4AP-Antrag atomar (`WHERE status = 'pending'`, F-125).
     */
    public function revokePendingById(int $id, DateTimeImmutable $nowUtc, ?string $comment = null): bool
    {
        $sql = "UPDATE `permission_grant_requests`
                SET `status` = :revoked,
                    `review_comment` = :comment,
                    `updated_at` = :updated_at
                WHERE `id` = :id
                  AND `status` = :pending";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':revoked'    => PermissionGrantStatus::REVOKED->value,
            ':comment'    => $comment,
            ':updated_at' => $nowUtc->format('Y-m-d H:i:s'),
            ':id'         => $id,
            ':pending'    => PermissionGrantStatus::PENDING->value,
        ]);

        return $stmt->rowCount() > 0;
    }

    private function baseSelect(): string
    {
        return "SELECT pgr.*,
                       r.`name` AS role_name,
                       r.`slug` AS role_slug,
                       CONCAT(u_req.`first_name`, ' ', u_req.`last_name`) AS requester_name,
                       CONCAT(u_rev.`first_name`, ' ', u_rev.`last_name`) AS reviewer_name,
                       CONCAT(u_tgt.`first_name`, ' ', u_tgt.`last_name`) AS target_user_name,
                       p.`description` AS permission_description
                FROM `permission_grant_requests` pgr
                LEFT JOIN `roles` r ON r.`id` = pgr.`role_id`
                INNER JOIN `users` u_req ON u_req.`id` = pgr.`requested_by_user_id`
                LEFT JOIN `users` u_rev ON u_rev.`id` = pgr.`reviewed_by_user_id`
                LEFT JOIN `users` u_tgt ON u_tgt.`id` = pgr.`target_user_id`
                LEFT JOIN `permissions` p ON p.`slug` = pgr.`permission_slug`";
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function hydrate(array $row): PermissionGrantRequest
    {
        $grantTypeValue = isset($row['grant_type']) && is_string($row['grant_type']) && $row['grant_type'] !== ''
            ? $row['grant_type']
            : PermissionGrantType::PERMISSION->value;

        return new PermissionGrantRequest(
            id:                    (int) $row['id'],
            permissionSlug:        isset($row['permission_slug']) && $row['permission_slug'] !== null ? (string) $row['permission_slug'] : null,
            roleId:                isset($row['role_id']) && $row['role_id'] !== null ? (int) $row['role_id'] : null,
            requestedByUserId:     (int) $row['requested_by_user_id'],
            status:                PermissionGrantStatus::from((string) $row['status']),
            reason:                isset($row['reason']) && $row['reason'] !== null ? (string) $row['reason'] : null,
            reviewedByUserId:      isset($row['reviewed_by_user_id']) && $row['reviewed_by_user_id'] !== null ? (int) $row['reviewed_by_user_id'] : null,
            reviewedAt:            isset($row['reviewed_at']) && $row['reviewed_at'] !== null ? new DateTimeImmutable((string) $row['reviewed_at']) : null,
            reviewComment:         isset($row['review_comment']) && $row['review_comment'] !== null ? (string) $row['review_comment'] : null,
            createdAt:             new DateTimeImmutable((string) $row['created_at']),
            updatedAt:             new DateTimeImmutable((string) $row['updated_at']),
            grantType:             PermissionGrantType::tryFrom($grantTypeValue) ?? PermissionGrantType::PERMISSION,
            targetUserId:          isset($row['target_user_id']) && $row['target_user_id'] !== null ? (int) $row['target_user_id'] : null,
            targetUserName:        isset($row['target_user_name']) ? (string) $row['target_user_name'] : null,
            roleName:              isset($row['role_name']) ? (string) $row['role_name'] : null,
            roleSlug:              isset($row['role_slug']) ? (string) $row['role_slug'] : null,
            requesterName:         isset($row['requester_name']) ? (string) $row['requester_name'] : null,
            reviewerName:          isset($row['reviewer_name']) ? (string) $row['reviewer_name'] : null,
            permissionDescription: isset($row['permission_description']) ? (string) $row['permission_description'] : null,
        );
    }
}
