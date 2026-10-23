<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class ChangePasswordDto
{
    public function __construct(
        public int $userId,
        public string $currentPassword,
        public string $newPassword,
        public string $newPasswordConfirmation,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}
