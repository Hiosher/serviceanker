<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CiDriftStatus;

final readonly class ResolveCiDriftDto
{
    public function __construct(
        public int $driftId,
        public CiDriftStatus $status,
        public ?string $resolutionNotes = null,
    ) {}
}

