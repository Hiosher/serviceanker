<?php
declare(strict_types=1);

namespace App\DTOs\Scim;

final readonly class ScimUserDto
{
    /**
     * @param list<string> $groups
     */
    public function __construct(
        public string $userName,
        public ?string $externalId,
        public string $email,
        public string $firstName,
        public string $lastName,
        public ?string $department = null,
        public ?string $phone = null,
        public bool $active = true,
        public array $groups = [],
    ) {}
}

