<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class UpdateUserDto
{
    public function __construct(
        public int $userId,
        public string $username,
        public string $email,
        public string $firstName,
        public string $lastName,
        public int $roleId,
        public ?string $department,
        public ?string $phone,
        public ?string $newPassword,
        public bool $mustChangePassword,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}
