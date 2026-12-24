<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CmdbNumberCounterScope;
use App\Enums\CmdbNumberResetPeriod;

final readonly class CmdbNumberingRuleDto
{
    public function __construct(
        public ?string $pattern = null,
        public CmdbNumberResetPeriod $resetPeriod = CmdbNumberResetPeriod::NEVER,
        public bool $allowManual = true,
        public CmdbNumberCounterScope $counterScope = CmdbNumberCounterScope::PER_TYPE,
        public bool $autoOnAutomatedChannels = false,
        public ?int $nextCounter = null,
    ) {}

    public function hasPattern(): bool
    {
        return $this->pattern !== null && trim($this->pattern) !== '';
    }
}
