<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ImportExportDomain;

final readonly class DataAccessPolicyEntryDto
{
    public function __construct(
        public ImportExportDomain $domain,
        public string $entityType,
        public bool $canImport,
        public bool $canExport,
        public bool $canManageTemplates,
    ) {}
}
