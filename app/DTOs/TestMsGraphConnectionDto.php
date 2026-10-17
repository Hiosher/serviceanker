<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class TestMsGraphConnectionDto
{
    public function __construct(
        public string $tenantId,
        public string $clientId,
        public ?string $clientSecret = null,
        public ?string $mailboxUpn = null,
        public string $folder = 'Inbox',
        public ?int $accountId = null,
    ) {}
}
