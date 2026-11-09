<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class SaveProcurementPdfSettingsDto
{
    public function __construct(
        public string $documentTitle,
        public string $documentSubtitle,
        public string $footerText,
    ) {}
}
