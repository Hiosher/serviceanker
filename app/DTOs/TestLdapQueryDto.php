<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\LdapEncryption;

final readonly class TestLdapQueryDto
{
    /**
     * @param string[] $attributes
     * @param array<string, string> $attributeMapping
     */
    public function __construct(
        public string $host,
        public int $port,
        public LdapEncryption $encryption,
        public bool $verifyCert,
        public ?string $caCertPath,
        public ?string $bindDn,
        public ?string $bindPassword,
        public string $baseDn,
        public string $filter,
        public array $attributes = [],
        public array $attributeMapping = [],
    ) {}
}
