<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\MIMResponderRole;
use DateTimeImmutable;

final readonly class MajorIncidentResponder
{
    public function __construct(
        public int $id,
        public int $majorIncidentId,
        public int $userId,
        public MIMResponderRole $roleInIncident,
        public DateTimeImmutable $joinedAt,
        public ?string $userName = null,
        public ?string $userEmail = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $roleStr = (string) ($data['role_in_incident'] ?? MIMResponderRole::TECH_LEAD->value);
        $role = MIMResponderRole::tryFrom($roleStr) ?? MIMResponderRole::TECH_LEAD;

        return new self(
            id: (int) $data['id'],
            majorIncidentId: (int) $data['major_incident_id'],
            userId: (int) $data['user_id'],
            roleInIncident: $role,
            joinedAt: new DateTimeImmutable((string) ($data['joined_at'] ?? 'now')),
            userName: isset($data['user_name']) ? (string) $data['user_name'] : null,
            userEmail: isset($data['user_email']) ? (string) $data['user_email'] : null,
        );
    }
}
