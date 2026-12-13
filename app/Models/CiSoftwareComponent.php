<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\SoftwareComponentSource;
use DateTimeImmutable;

final readonly class CiSoftwareComponent
{
    public function __construct(
        public int $id,
        public int $ciId,
        public ?string $vendor,
        public string $product,
        public ?string $version,
        public ?string $cpe23,
        public ?string $purl,
        public ?string $ecosystem,
        public SoftwareComponentSource $sourceType,
        public ?string $sbomDocumentName,
        public ?string $sbomDocumentHash,
        public DateTimeImmutable $firstSeenAt,
        public DateTimeImmutable $lastSeenAt,
        public ?string $ciName = null,
        public ?string $ciNumber = null,
    ) {}

    /** @param array<string, mixed> $row */
    public static function fromDatabaseRow(array $row): self
    {
        return new self(
            id:               (int) $row['id'],
            ciId:             (int) $row['ci_id'],
            vendor:           isset($row['vendor']) && $row['vendor'] !== '' ? (string) $row['vendor'] : null,
            product:          (string) $row['product'],
            version:          isset($row['version']) && $row['version'] !== '' ? (string) $row['version'] : null,
            cpe23:            isset($row['cpe23']) && $row['cpe23'] !== '' ? (string) $row['cpe23'] : null,
            purl:             isset($row['purl']) && $row['purl'] !== '' ? (string) $row['purl'] : null,
            ecosystem:        isset($row['ecosystem']) && $row['ecosystem'] !== '' ? (string) $row['ecosystem'] : null,
            sourceType:       SoftwareComponentSource::tryFrom((string) ($row['source_type'] ?? 'manual')) ?? SoftwareComponentSource::MANUAL,
            sbomDocumentName: isset($row['sbom_document_name']) && $row['sbom_document_name'] !== '' ? (string) $row['sbom_document_name'] : null,
            sbomDocumentHash: isset($row['sbom_document_hash']) && $row['sbom_document_hash'] !== '' ? (string) $row['sbom_document_hash'] : null,
            firstSeenAt:      new DateTimeImmutable((string) ($row['first_seen_at'] ?? $row['created_at'] ?? 'now')),
            lastSeenAt:       new DateTimeImmutable((string) ($row['last_seen_at'] ?? $row['updated_at'] ?? 'now')),
            ciName:           isset($row['ci_name']) ? (string) $row['ci_name'] : null,
            ciNumber:         isset($row['ci_number']) ? (string) $row['ci_number'] : null,
        );
    }
}
