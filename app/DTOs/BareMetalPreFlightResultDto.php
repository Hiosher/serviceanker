<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class BareMetalPreFlightResultDto
{
    /**
     * @param array<string, array{loaded: bool, required: bool, purpose: string, version: ?string}> $extensions
     * @param array<string, bool> $writableDirectories
     * @param list<string> $warnings
     * @param list<string> $errors
     */
    public function __construct(
        public string $phpVersion,
        public bool $phpVersionOk,
        public array $extensions,
        public bool $allRequiredExtensionsLoaded,
        public array $writableDirectories,
        public bool $allDirectoriesWritable,
        public bool $isReady,
        public array $warnings = [],
        public array $errors = [],
    ) {}
}
