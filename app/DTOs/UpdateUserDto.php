<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;

final readonly class UpdateUserDto
{
    /**
     * @param list<string>|null $actorPermissions
     */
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
        public ?UserRole $actorBaseRole = null,
        public ?array $actorPermissions = null,
        public ?int $locationId = null,
        public bool $locationIdProvided = false,
    ) {}
}
