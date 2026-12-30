<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;

final readonly class CreateUserRequestDto
{
    /**
     * @param list<string>|null $actorPermissions
     */
    public function __construct(
        public string $username,
        public string $email,
        public string $plainPassword,
        public string $firstName,
        public string $lastName,
        public UserRole $role = UserRole::REQUESTER,
        public ?string $department = null,
        public ?string $phone = null,
        public int $actorUserId = 0,
        public string $ipAddress = '',
        public string $userAgent = '',
        public ?int $roleId = null,
        public ?UserRole $actorBaseRole = null,
        public ?array $actorPermissions = null,
        public ?int $locationId = null,
    ) {}
}
