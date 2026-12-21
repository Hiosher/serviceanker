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

    public function isExpired(?DateTimeImmutable $now = null): bool
    {
        if ($this->expiryDate === null) {
            return false;
        }
        $today = ($now ?? new DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d');
        return $this->expiryDate->format('Y-m-d') < $today;
    }

    public function isExpiringSoon(int $days = 30, ?DateTimeImmutable $now = null): bool
    {
        if ($this->expiryDate === null || $this->isExpired($now)) {
            return false;
        }
        $ref = $now ?? new DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $limit = $ref->modify("+{$days} days")->format('Y-m-d');
        return $this->expiryDate->format('Y-m-d') <= $limit;
    }

    public function getComplianceStatus(?DateTimeImmutable $now = null): string
    {
        if ($this->isExpired($now)) {
            return 'expired'; // Abgelaufen (Kritisch)
        }

        if ($this->isOverbooked()) {
            return 'underlicensed'; // Unterlizenzierung (Kritisch)
        }

        if ($this->assignedCount === $this->totalQuantity) {
            return 'exhausted'; // Vollständig ausgeschöpft (100%)
        }

        if ($this->getUtilizationPercentage() >= 90.0 || $this->isExpiringSoon(30, $now)) {
            return 'warning'; // Nahe an der Grenze oder läuft bald ab
        }

        return 'compliant'; // Im grünen Bereich
    }
}

