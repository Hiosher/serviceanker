<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\NotificationPreset;

final readonly class UserNotificationPreferencesDto
{
    /**
     * @param array<string, NotificationPreferenceItemDto> $items
     * @param array<string, array{label: string, items: list<NotificationPreferenceItemDto>}> $groupedByCategory
     */
    public function __construct(
        public int $userId,
        public NotificationPreset $preset,
        public array $items,
        public array $groupedByCategory,
    ) {}
}

