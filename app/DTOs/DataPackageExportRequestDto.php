<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\DataPackageFormat;

final readonly class DataPackageExportRequestDto
{
    /**
     * @param list<string> $targetKeys Geordnete oder ungeordnete Liste von `<domain>:<entity_type>`-Schlüsseln
     */
    public function __construct(
        public DataPackageFormat $format,
        public array $targetKeys,
        public ?string $presetKey,
        public int $userId,
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = 'Web',
    ) {}
}
