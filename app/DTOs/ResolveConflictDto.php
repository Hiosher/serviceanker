<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CmdbConflictStatus;

final readonly class ResolveConflictDto
{
    public function __construct(
        public int $conflictId,
        public CmdbConflictStatus $resolution,
        public ?string $notes = null,
    ) {}
}

