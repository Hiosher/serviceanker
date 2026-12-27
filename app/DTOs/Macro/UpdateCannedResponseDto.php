<?php
declare(strict_types=1);

namespace App\DTOs\Macro;

use App\Enums\UserRole;

/**
 * Typisiertes DTO zum Aktualisieren eines bestehenden Textbausteins (F-032).
 */
final readonly class UpdateCannedResponseDto
{
    public function __construct(
        public int $id,
        public ?int $serviceCenterId,
        public string $category,
        public string $title,
        public ?string $shortcut,
        public string $content,
        public int $actorUserId,
        public UserRole $actorRole = UserRole::REQUESTER,
        public bool $isActive = true,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}

