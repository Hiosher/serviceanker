<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\LicenseModel;
use DateTimeImmutable;

final readonly class SoftwareLicense
{
    public function __construct(
        public int $id,
        public string $name,
        public string $publisher,
        public LicenseModel $licenseModel,
        public int $totalQuantity,
        public ?int $contractId,
        public ?DateTimeImmutable $expiryDate,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public int $assignedCount = 0,
        public ?string $contractTitle = null,
        public ?string $contractNumber = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id:             (int) $data['id'],
            name:           (string) $data['name'],
            publisher:      (string) $data['publisher'],
            licenseModel:   LicenseModel::from((string) $data['license_model']),
            totalQuantity:  (int) ($data['total_quantity'] ?? 1),
            contractId:     isset($data['contract_id']) && $data['contract_id'] !== null ? (int) $data['contract_id'] : null,
            expiryDate:     !empty($data['expiry_date']) ? new DateTimeImmutable((string) $data['expiry_date']) : null,
            createdAt:      new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            updatedAt:      new DateTimeImmutable((string) ($data['updated_at'] ?? 'now')),
            assignedCount:  (int) ($data['assigned_count'] ?? 0),
            contractTitle:  isset($data['contract_title']) ? (string) $data['contract_title'] : null,
            contractNumber: isset($data['contract_number']) ? (string) $data['contract_number'] : null,
        );
    }

    public function getAvailableQuantity(): int
    {
        return $this->totalQuantity - $this->assignedCount;
    }

    public function isOverbooked(): bool
    {
        return $this->assignedCount > $this->totalQuantity;
    }

    public function getUtilizationPercentage(): float
    {
        if ($this->totalQuantity <= 0) {
            return 0.0;
        }

        return round(($this->assignedCount / $this->totalQuantity) * 100, 1);
    }

    public function getComplianceStatus(): string
    {
        if ($this->isOverbooked()) {
            return 'underlicensed'; // Unterlizenzierung (Kritisch)
        }

        if ($this->assignedCount === $this->totalQuantity) {
            return 'exhausted'; // Vollständig ausgeschöpft (100%)
        }

        if ($this->getUtilizationPercentage() >= 90.0) {
            return 'warning'; // Nahe an der Grenze
        }

        return 'compliant'; // Im grünen Bereich
    }
}

