<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\LdapEncryption;

final readonly class TestLdapBindDto
{
    public function __construct(
        public string $host,
        public int $port,
        public LdapEncryption $encryption,
        public bool $verifyCert,
        public ?string $caCertPath,
        public string $bindDn,
        public string $bindPassword,
        public int $timeout = 5,
    ) {}
}
