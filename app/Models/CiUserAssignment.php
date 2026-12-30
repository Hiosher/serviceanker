<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Repräsentiert einen Eintrag in der Ausgabehistorie einer persönlichen CI-Zuordnung (F-126).
 */
final readonly class CiUserAssignment
{
    public function __construct(
        public int $id,
        public int $ciId,
        public ?int $userId,
        public string $userDisplayName,
        public DateTimeImmutable $assignedAt,
        public ?DateTimeImmutable $unassignedAt,
        public ?int $assignedByUserId,
        public ?string $assignedByUserName,
        public ?int $unassignedByUserId,
        public ?string $unassignedByUserName,
        public ?string $assignNote,
        public ?string $returnNote,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $userEmail = null,
        public ?string $userDepartment = null,
        public ?bool $userIsActive = null,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromDatabaseRow(array $row): self
    {
        $utc = new DateTimeZone('UTC');

        $isAnonymized = (bool) ((int) ($row['user_is_anonymized'] ?? 0));
        $liveUserName = $isAnonymized ? '' : trim((string) (($row['user_first_name'] ?? '') . ' ' . ($row['user_last_name'] ?? '')));
        $snapshotName = trim((string) ($row['user_display_name_snapshot'] ?? ''));
        $resolvedUserName = $liveUserName !== '' ? $liveUserName : ($snapshotName !== '' ? $snapshotName : '–');

        $assignedByName = trim((string) (($row['assigned_by_first_name'] ?? '') . ' ' . ($row['assigned_by_last_name'] ?? '')));
        $unassignedByName = trim((string) (($row['unassigned_by_first_name'] ?? '') . ' ' . ($row['unassigned_by_last_name'] ?? '')));

        $assignNote = isset($row['assign_note']) && trim((string) $row['assign_note']) !== ''
            ? trim((string) $row['assign_note'])
            : null;
        $returnNote = isset($row['return_note']) && trim((string) $row['return_note']) !== ''
            ? trim((string) $row['return_note'])
            : null;

        return new self(
            id:                   (int) ($row['id'] ?? 0),
            ciId:                 (int) ($row['ci_id'] ?? 0),
            userId:               isset($row['user_id']) && $row['user_id'] !== null && (int) $row['user_id'] > 0
                ? (int) $row['user_id']
                : null,
            userDisplayName:      $resolvedUserName,
            assignedAt:           new DateTimeImmutable((string) ($row['assigned_at'] ?? 'now'), $utc),
            unassignedAt:         !empty($row['unassigned_at'])
                ? new DateTimeImmutable((string) $row['unassigned_at'], $utc)
                : null,
            assignedByUserId:     isset($row['assigned_by_user_id']) && $row['assigned_by_user_id'] !== null && (int) $row['assigned_by_user_id'] > 0
                ? (int) $row['assigned_by_user_id']
                : null,
            assignedByUserName:   $assignedByName !== '' ? $assignedByName : null,
            unassignedByUserId:   isset($row['unassigned_by_user_id']) && $row['unassigned_by_user_id'] !== null && (int) $row['unassigned_by_user_id'] > 0
                ? (int) $row['unassigned_by_user_id']
                : null,
            unassignedByUserName: $unassignedByName !== '' ? $unassignedByName : null,
            assignNote:           $assignNote,
            returnNote:           $returnNote,
            createdAt:            new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $utc),
            updatedAt:            new DateTimeImmutable((string) ($row['updated_at'] ?? 'now'), $utc),
            userEmail:            !$isAnonymized && isset($row['user_email']) && trim((string) $row['user_email']) !== ''
                ? trim((string) $row['user_email'])
                : null,
            userDepartment:       isset($row['user_department']) && trim((string) $row['user_department']) !== ''
                ? trim((string) $row['user_department'])
                : null,
            userIsActive:         array_key_exists('user_is_active', $row) && $row['user_is_active'] !== null
                ? (bool) ((int) $row['user_is_active'])
                : null,
        );
    }

    public function isActive(): bool
    {
        return $this->unassignedAt === null;
    }
}
