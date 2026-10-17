<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\LdapSyncStatus;
use DateTimeImmutable;

final readonly class LdapSyncResultDto
{
    /**
     * @param string[] $errors
     * @param string[] $warnings
     */
    public function __construct(
        public LdapSyncStatus $status,
        public int $usersImported,
        public int $usersUpdated,
        public int $usersDeactivated,
        public int $usersSkipped,
        public float $durationSeconds,
        public array $errors = [],
        public array $warnings = [],
        public ?DateTimeImmutable $syncedAt = null,
    ) {}

    public function isSuccess(): bool
    {
        return $this->status === LdapSyncStatus::SUCCESS;
    }
}
