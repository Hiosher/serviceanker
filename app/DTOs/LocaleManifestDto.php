<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Unveränderliche Metadaten eines installierten Sprachpakets aus `lang/{locale}/manifest.php` (F-074).
 */
final readonly class LocaleManifestDto
{
    /**
     * @param list<string> $fallbackChain
     */
    public function __construct(
        public string $code,
        public string $nativeName,
        public string $englishName,
        public string $direction,
        public string $intlLocale,
        public string $dateFormat,
        public string $datetimeFormat,
        public string $datetimeSecondsFormat,
        public string $timeFormat,
        public array $fallbackChain = [],
        public bool $strict = false,
    ) {}
}
