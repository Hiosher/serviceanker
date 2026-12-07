<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Eingabe-DTO für die persönliche Sprachpräferenz eines Benutzers (F-074).
 */
final readonly class UpdateUserLocaleDto
{
    public function __construct(
        public int $userId,
        public ?string $locale,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}
