<?php
declare(strict_types=1);

namespace App\DTOs\Macro;

use App\Enums\UserRole;

/**
 * Typisiertes DTO zum Erstellen eines neuen Textbausteins (Canned Response, F-032).
 */
final readonly class CreateCannedResponseDto
{
    public function __construct(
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

