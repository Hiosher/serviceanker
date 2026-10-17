<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class LoginRequestDto
{
    public function __construct(
        public string $identifier,
        public string $password,
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = 'CLI',
    ) {}
}
