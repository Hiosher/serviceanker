<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Globale Sprach- und Lokalisierungskonfiguration der ServiceAnker-Instanz (F-074).
 */
final readonly class LocalizationSettingsDto
{
    /**
     * @param list<string> $enabledLocales
     */
    public function __construct(
        public string $defaultLocale,
        public array $enabledLocales,
        public bool $detectBrowserLocale,
        public bool $isEnabledLocalesEnvLocked = false,
    ) {}
}
