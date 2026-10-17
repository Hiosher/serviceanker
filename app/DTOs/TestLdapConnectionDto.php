<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\LdapEncryption;

final readonly class TestLdapConnectionDto
{
    public function __construct(
        public string $host,
        public int $port,
        public LdapEncryption $encryption,
        public bool $verifyCert = true,
        public ?string $caCertPath = null,
        public int $timeout = 5,
    ) {}
}
