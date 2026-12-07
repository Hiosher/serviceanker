<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Eingabe-DTO zum Speichern der globalen Sprach- und Lokalisierungskonfiguration (F-074).
 */
final readonly class UpdateLocalizationSettingsDto
{
    /**
     * @param list<string> $enabledLocales
     */
    public function __construct(
        public string $defaultLocale,
        public array $enabledLocales,
        public bool $detectBrowserLocale,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}
