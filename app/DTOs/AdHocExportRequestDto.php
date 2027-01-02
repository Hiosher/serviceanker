<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ExportFormat;
use App\Enums\ImportExportDomain;

final readonly class AdHocExportRequestDto
{
    /**
     * @param list<string> $selectedFields
     * @param array<string, mixed>|null $filters
     */
    public function __construct(
        public ImportExportDomain $domain,
        public string $entityType,
        public ExportFormat $format,
        public array $selectedFields,
        public ?array $filters,
        public int $userId,
        public bool $saveAsTemplate = false,
        public ?string $templateName = null,
        public ?string $templateDescription = null,
    ) {}
}
