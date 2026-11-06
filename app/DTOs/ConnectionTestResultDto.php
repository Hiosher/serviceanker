<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class ConnectionTestResultDto
{
    /**
     * @param array<string, mixed>|null $details
     */
    public function __construct(
        public bool $success,
        public string $message,
        public ?int $responseTimeMs = null,
        public ?string $version = null,
        public ?array $details = null,
    ) {}
}

