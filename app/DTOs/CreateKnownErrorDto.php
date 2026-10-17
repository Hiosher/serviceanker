<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\KedbStatus;

/**
 * Data Transfer Object zum Anlegen eines Eintrags in der Known Error Database (KEDB).
 */
final readonly class CreateKnownErrorDto
{
    public function __construct(
        public string $title,
        public string $rootCause,
        public string $workaround,
        public ?int $problemTicketId,
        public KedbStatus $status,
        public int $createdBy,
    ) {}
}
