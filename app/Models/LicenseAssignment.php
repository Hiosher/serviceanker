<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class LicenseAssignment
{
    public function __construct(
        public int $id,
        public int $licenseId,
        public ?int $userId,
        public ?int $ciItemId,
        public DateTimeImmutable $assignedAt,
        public ?string $userName = null,
        public ?string $userEmail = null,
        public ?string $ciName = null,
        public ?string $ciNumber = null,
        public ?string $licenseName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id:          (int) $data['id'],
            licenseId:   (int) $data['license_id'],
            userId:      isset($data['user_id']) && $data['user_id'] !== null ? (int) $data['user_id'] : null,
            ciItemId:    isset($data['ci_item_id']) && $data['ci_item_id'] !== null ? (int) $data['ci_item_id'] : null,
            assignedAt:  new DateTimeImmutable((string) ($data['assigned_at'] ?? 'now')),
            userName:    isset($data['user_name']) ? (string) $data['user_name'] : null,
            userEmail:   isset($data['user_email']) ? (string) $data['user_email'] : null,
            ciName:      isset($data['ci_name']) ? (string) $data['ci_name'] : null,
            ciNumber:    isset($data['ci_number']) ? (string) $data['ci_number'] : null,
            licenseName: isset($data['license_name']) ? (string) $data['license_name'] : null,
        );
    }

    public function isUserAssignment(): bool
    {
        return $this->userId !== null;
    }

    public function isAssetAssignment(): bool
    {
        return $this->ciItemId !== null;
    }

    public function getTargetLabel(): string
    {
        if ($this->isUserAssignment()) {
            return $this->userName ?? ('Benutzer #' . $this->userId);
        }

        if ($this->isAssetAssignment()) {
            return ($this->ciNumber ? $this->ciNumber . ' – ' : '') . ($this->ciName ?? ('CI #' . $this->ciItemId));
        }

        return '—';
    }
}

