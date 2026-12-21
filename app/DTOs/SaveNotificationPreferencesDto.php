<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\NotificationPreset;

final readonly class SaveNotificationPreferencesDto
{
    /**
     * @param array<string, bool> $preferences Map of event_key => email_enabled
     * @param list<string> $userPermissions Optionale Session-Berechtigungen zur rollenabhängigen Event-Filterung
     */
    public function __construct(
        public int $userId,
        public array $preferences,
        public ?NotificationPreset $preset,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
        public array $userPermissions = [],
    ) {}
}

