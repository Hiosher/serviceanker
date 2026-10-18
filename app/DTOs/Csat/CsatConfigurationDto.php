<?php
declare(strict_types=1);

namespace App\DTOs\Csat;

/**
 * Kapselt die globalen CSAT-Systemeinstellungen (F-008).
 */
final readonly class CsatConfigurationDto
{
    public function __construct(
        public bool $enabled = false,
        public int $tokenValidityDays = 7,
        public int $cooldownDays = 14,
        public int $defaultSampleRate = 100,
    ) {}

    public function toArray(): array
    {
        return [
            'enabled'             => $this->enabled,
            'token_validity_days' => $this->tokenValidityDays,
            'cooldown_days'       => $this->cooldownDays,
            'default_sample_rate' => $this->defaultSampleRate,
        ];
    }
}
