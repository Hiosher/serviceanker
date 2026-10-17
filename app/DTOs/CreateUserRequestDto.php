<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;

final readonly class CreateUserRequestDto
{
    public function __construct(
        public string $username,
        public string $email,
        public string $plainPassword,
        public string $firstName,
        public string $lastName,
        public UserRole $role,
        public ?string $department,
        public ?string $phone,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}
