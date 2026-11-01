<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class OidcCallbackDto
{
    public function __construct(
        public string $code,
        public string $state,
        public ?string $sessionState = null,
        public string $ipAddress = '',
        public string $userAgent = '',
    ) {}
}

