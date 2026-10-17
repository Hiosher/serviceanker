<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Data Transfer Object für generierte Exportdokumente (CSV, HTML/Druck-PDF).
 */
final readonly class ExportDocumentDto
{
    public function __construct(
        public string $filename,
        public string $mimeType,
        public string $content,
        public int $sizeBytes,
    ) {}
}
