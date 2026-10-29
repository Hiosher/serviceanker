<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\MajorIncidentEventType;
use DateTimeImmutable;

final readonly class MajorIncidentTimelineEntry
{
    public function __construct(
        public int $id,
        public int $majorIncidentId,
        public int $userId,
        public MajorIncidentEventType $eventType,
        public string $message,
        public bool $isPinned,
        public DateTimeImmutable $createdAt,
        public ?string $userName = null,
        public ?string $userEmail = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $typeStr = (string) ($data['event_type'] ?? MajorIncidentEventType::STATUS_UPDATE->value);
        $eventType = MajorIncidentEventType::tryFrom($typeStr) ?? MajorIncidentEventType::STATUS_UPDATE;

        return new self(
            id: (int) $data['id'],
            majorIncidentId: (int) $data['major_incident_id'],
            userId: (int) $data['user_id'],
            eventType: $eventType,
            message: (string) ($data['message'] ?? ''),
            isPinned: !empty($data['is_pinned']),
            createdAt: new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            userName: isset($data['user_name']) ? (string) $data['user_name'] : null,
            userEmail: isset($data['user_email']) ? (string) $data['user_email'] : null,
        );
    }
}
