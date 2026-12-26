<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ContractStatus;
use App\Enums\ContractType;
use DateTimeImmutable;

final readonly class Contract
{
    public function __construct(
        public int $id,
        public string $contractNumber,
        public string $title,
        public ContractType $contractType,
        public string $vendorName,
        public ?string $costCenter,
        public ?float $costAmount,
        public string $costInterval,
        public DateTimeImmutable $startDate,
        public ?DateTimeImmutable $endDate,
        public int $cancellationPeriodDays,
        public int $autoRenewalMonths,
        public ContractStatus $status,
        public int $responsibleUserId,
        public ?string $notes,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $responsibleUserName = null,
        public int $linkedAssetCount = 0,
        public int $linkedLicenseCount = 0,
        public bool $hasCosts = true,
        public int $attachmentCount = 0,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id:                     (int) $data['id'],
            contractNumber:         (string) $data['contract_number'],
            title:                  (string) $data['title'],
            contractType:           ContractType::from((string) $data['contract_type']),
            vendorName:             (string) $data['vendor_name'],
            costCenter:             isset($data['cost_center']) && $data['cost_center'] !== null ? (string) $data['cost_center'] : null,
            costAmount:             isset($data['cost_amount']) && $data['cost_amount'] !== null ? (float) $data['cost_amount'] : null,
            costInterval:           (string) ($data['cost_interval'] ?? 'yearly'),
            startDate:              new DateTimeImmutable((string) $data['start_date']),
            endDate:                !empty($data['end_date']) ? new DateTimeImmutable((string) $data['end_date']) : null,
            cancellationPeriodDays: (int) ($data['cancellation_period_days'] ?? 90),
            autoRenewalMonths:      (int) ($data['auto_renewal_months'] ?? 12),
            status:                 ContractStatus::from((string) ($data['status'] ?? 'active')),
            responsibleUserId:      (int) $data['responsible_user_id'],
            notes:                  isset($data['notes']) && $data['notes'] !== null ? (string) $data['notes'] : null,
            createdAt:              new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            updatedAt:              new DateTimeImmutable((string) ($data['updated_at'] ?? 'now')),
            responsibleUserName:    isset($data['responsible_user_name']) ? (string) $data['responsible_user_name'] : null,
            linkedAssetCount:       (int) ($data['linked_asset_count'] ?? 0),
            linkedLicenseCount:     (int) ($data['linked_license_count'] ?? 0),
            hasCosts:               array_key_exists('has_costs', $data) && $data['has_costs'] !== null ? (bool) (int) $data['has_costs'] : true,
            attachmentCount:        (int) ($data['attachment_count'] ?? 0),
        );
    }

    /**
     * Berechnet den Kündigungsstichtag (Enddatum minus Kündigungsfrist in Tagen).
     */
    public function getCancellationDeadline(): ?DateTimeImmutable
    {
        if ($this->endDate === null) {
            return null;
        }

        return $this->endDate->modify(sprintf('-%d days', $this->cancellationPeriodDays));
    }

    /**
     * Verbleibende Tage bis zum Kündigungsstichtag.
     * Positiver Wert: Tage bis zum Kündigungsstichtag.
     * Negativer Wert: Kündigungsstichtag bereits überschritten.
     */
    public function getDaysUntilCancellationDeadline(?DateTimeImmutable $ref = null): ?int
    {
        $deadline = $this->getCancellationDeadline();
        if ($deadline === null) {
            return null;
        }

        $now = ($ref ?? new DateTimeImmutable('now'))->setTime(0, 0, 0);
        $target = $deadline->setTime(0, 0, 0);

        $diff = $now->diff($target);
        return $diff->invert === 1 ? -$diff->days : $diff->days;
    }

    /**
     * Liefert die Ampel-Kategorie ('green', 'yellow', 'red', 'gray')
     */
    public function getTrafficLightStatus(?DateTimeImmutable $ref = null): string
    {
        if ($this->status === ContractStatus::EXPIRED || $this->status === ContractStatus::CANCELLED) {
            return 'gray';
        }

        $days = $this->getDaysUntilCancellationDeadline($ref);
        if ($days === null) {
            return 'green';
        }

        if ($days <= 30) {
            return 'red';
        }

        if ($days <= 90) {
            return 'yellow';
        }

        return 'green';
    }
}

