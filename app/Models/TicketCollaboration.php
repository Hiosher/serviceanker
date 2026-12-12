<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Translator;
use App\Enums\TicketCollaborationStatus;
use App\Enums\TicketCollaborationTargetType;
use DateTimeImmutable;

/**
 * Repräsentiert eine direkte Beteiligung / Zuarbeit an einem Ticket (F-077).
 * Architekturregel 3: Reines Datenmodell ohne SQL oder Geschäftslogik.
 */
final readonly class TicketCollaboration
{
    public function __construct(
        public int $id,
        public int $ticketId,
        public TicketCollaborationTargetType $targetType,
        public ?int $targetUserId,
        public ?string $targetUserName,
        public ?int $targetCustomGroupId,
        public ?string $targetCustomGroupName,
        public ?string $targetLdapGroupName,
        public ?int $targetPositionId,
        public ?string $targetPositionName,
        public ?int $targetServiceCenterId,
        public ?string $targetServiceCenterName,
        public string $requestNote,
        public TicketCollaborationStatus $status,
        public int $requestedByUserId,
        public ?string $requestedByUserName,
        public ?int $completedByUserId,
        public ?string $completedByUserName,
        public ?string $completionNote,
        public ?DateTimeImmutable $completedAt,
        public ?int $removedByUserId,
        public ?string $removedByUserName,
        public ?string $removalReason,
        public ?DateTimeImmutable $removedAt,
        public bool $confidentialAcknowledged,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function targetDisplayName(?string $locale = null): string
    {
        return match ($this->targetType) {
            TicketCollaborationTargetType::USER => $this->targetUserName
                ?? ('#' . (string) ($this->targetUserId ?? 0)),
            TicketCollaborationTargetType::CUSTOM_GROUP => $this->targetCustomGroupName
                ?? ('#' . (string) ($this->targetCustomGroupId ?? 0)),
            TicketCollaborationTargetType::LDAP_GROUP => $this->targetLdapGroupName
                ?? Translator::trans('enums.ticket_collaboration_target_type.label.ldap_group', [], $locale),
            TicketCollaborationTargetType::IRM_POSITION => $this->targetPositionName
                ?? ('#' . (string) ($this->targetPositionId ?? 0)),
            TicketCollaborationTargetType::SERVICE_CENTER => $this->targetServiceCenterName
                ?? ('#' . (string) ($this->targetServiceCenterId ?? 0)),
        };
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromDatabaseRow(array $row): self
    {
        $buildName = static function (array $r, string $firstKey, string $lastKey, ?string $fallbackKey = null): ?string {
            $first = trim((string) ($r[$firstKey] ?? ''));
            $last  = trim((string) ($r[$lastKey] ?? ''));
            if ($first !== '' || $last !== '') {
                return trim($first . ' ' . $last);
            }
            if ($fallbackKey !== null && !empty($r[$fallbackKey])) {
                return (string) $r[$fallbackKey];
            }
            return null;
        };

        return new self(
            id:                      (int) $row['id'],
            ticketId:                (int) $row['ticket_id'],
            targetType:              TicketCollaborationTargetType::from((string) $row['target_type']),
            targetUserId:            isset($row['target_user_id']) && $row['target_user_id'] !== null ? (int) $row['target_user_id'] : null,
            targetUserName:          $buildName($row, 'target_first_name', 'target_last_name', 'target_user_name'),
            targetCustomGroupId:     isset($row['target_custom_group_id']) && $row['target_custom_group_id'] !== null ? (int) $row['target_custom_group_id'] : null,
            targetCustomGroupName:   isset($row['target_custom_group_name']) && $row['target_custom_group_name'] !== null ? (string) $row['target_custom_group_name'] : null,
            targetLdapGroupName:     isset($row['target_ldap_group_name']) && $row['target_ldap_group_name'] !== null ? (string) $row['target_ldap_group_name'] : null,
            targetPositionId:        isset($row['target_position_id']) && $row['target_position_id'] !== null ? (int) $row['target_position_id'] : null,
            targetPositionName:      isset($row['target_position_name']) && $row['target_position_name'] !== null ? (string) $row['target_position_name'] : null,
            targetServiceCenterId:   isset($row['target_service_center_id']) && $row['target_service_center_id'] !== null ? (int) $row['target_service_center_id'] : null,
            targetServiceCenterName: isset($row['target_service_center_name']) && $row['target_service_center_name'] !== null ? (string) $row['target_service_center_name'] : null,
            requestNote:             (string) ($row['request_note'] ?? ''),
            status:                  TicketCollaborationStatus::from((string) ($row['status'] ?? 'open')),
            requestedByUserId:       (int) $row['requested_by_user_id'],
            requestedByUserName:     $buildName($row, 'req_first_name', 'req_last_name', 'requested_by_name'),
            completedByUserId:       isset($row['completed_by_user_id']) && $row['completed_by_user_id'] !== null ? (int) $row['completed_by_user_id'] : null,
            completedByUserName:     $buildName($row, 'comp_first_name', 'comp_last_name', 'completed_by_name'),
            completionNote:          isset($row['completion_note']) && $row['completion_note'] !== null ? (string) $row['completion_note'] : null,
            completedAt:             !empty($row['completed_at']) ? new DateTimeImmutable((string) $row['completed_at']) : null,
            removedByUserId:         isset($row['removed_by_user_id']) && $row['removed_by_user_id'] !== null ? (int) $row['removed_by_user_id'] : null,
            removedByUserName:       $buildName($row, 'rem_first_name', 'rem_last_name', 'removed_by_name'),
            removalReason:           isset($row['removal_reason']) && $row['removal_reason'] !== null ? (string) $row['removal_reason'] : null,
            removedAt:               !empty($row['removed_at']) ? new DateTimeImmutable((string) $row['removed_at']) : null,
            confidentialAcknowledged: !empty($row['confidential_acknowledged']),
            createdAt:               new DateTimeImmutable((string) $row['created_at']),
            updatedAt:               new DateTimeImmutable((string) ($row['updated_at'] ?? $row['created_at'])),
        );
    }
}
