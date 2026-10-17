<?php

declare(strict_types=1);

namespace App\Models;

final readonly class LdapUserRecord
{
    /**
     * @param string[] $groups
     * @param array<string, mixed> $rawAttributes
     */
    public function __construct(
        public string $guid,
        public string $dn,
        public string $username,
        public string $email,
        public string $firstName,
        public string $lastName,
        public ?string $department = null,
        public ?string $phone = null,
        public array $groups = [],
        public bool $isActive = true,
        public array $rawAttributes = [],
    ) {}

    public function fullName(): string
    {
        return trim($this->firstName . ' ' . $this->lastName);
    }
}
