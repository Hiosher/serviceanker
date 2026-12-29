<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\IrmConnectorAuthType;
use App\Enums\IrmConnectorType;
use DateTimeImmutable;

final readonly class IrmProvisioningConnector
{
    public function __construct(
        public int $id,
        public string $name,
        public ?int $ciId,
        public string $targetUrl,
        public string $httpMethod,
        public IrmConnectorAuthType $authType,
        public ?string $authHeaderName,
        public ?string $authSecretEncrypted,
        public int $timeoutSeconds,
        public bool $isActive,
        public ?DateTimeImmutable $lastTestedAt,
        public ?string $lastTestStatus,
        public ?string $lastTestMessage,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $ciName = null,
        public ?string $ciNumber = null,
        public int $entitlementsCount = 0,
        public IrmConnectorType $connectorType = IrmConnectorType::WEBHOOK,
        public bool $isSystem = false,
    ) {}

    public function hasSecret(): bool
    {
        return $this->authSecretEncrypted !== null && $this->authSecretEncrypted !== '';
    }

    public function isInternalServiceAnker(): bool
    {
        return $this->connectorType === IrmConnectorType::INTERNAL_SERVICEANKER;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $connectorType = IrmConnectorType::tryFrom((string) ($data['connector_type'] ?? 'webhook'))
            ?? IrmConnectorType::WEBHOOK;

        return new self(
            id: (int) $data['id'],
            name: (string) $data['name'],
            ciId: isset($data['ci_id']) && $data['ci_id'] !== null && (int) $data['ci_id'] > 0
                ? (int) $data['ci_id']
                : null,
            targetUrl: (string) $data['target_url'],
            httpMethod: strtoupper((string) ($data['http_method'] ?? 'POST')),
            authType: IrmConnectorAuthType::tryFrom((string) ($data['auth_type'] ?? 'none')) ?? IrmConnectorAuthType::NONE,
            authHeaderName: isset($data['auth_header_name']) && $data['auth_header_name'] !== null && $data['auth_header_name'] !== ''
                ? (string) $data['auth_header_name']
                : null,
            authSecretEncrypted: isset($data['auth_secret_encrypted']) && $data['auth_secret_encrypted'] !== null && $data['auth_secret_encrypted'] !== ''
                ? (string) $data['auth_secret_encrypted']
                : null,
            timeoutSeconds: max(2, min(30, (int) ($data['timeout_seconds'] ?? 10))),
            isActive: (bool) ($data['is_active'] ?? true),
            lastTestedAt: !empty($data['last_tested_at']) ? new DateTimeImmutable((string) $data['last_tested_at']) : null,
            lastTestStatus: isset($data['last_test_status']) && $data['last_test_status'] !== null ? (string) $data['last_test_status'] : null,
            lastTestMessage: isset($data['last_test_message']) && $data['last_test_message'] !== null ? (string) $data['last_test_message'] : null,
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            updatedAt: new DateTimeImmutable((string) $data['updated_at']),
            ciName: isset($data['ci_name']) && $data['ci_name'] !== null ? (string) $data['ci_name'] : null,
            ciNumber: isset($data['ci_number']) && $data['ci_number'] !== null ? (string) $data['ci_number'] : null,
            entitlementsCount: isset($data['entitlements_count']) ? (int) $data['entitlements_count'] : 0,
            connectorType: $connectorType,
            isSystem: (bool) ($data['is_system'] ?? ($connectorType === IrmConnectorType::INTERNAL_SERVICEANKER)),
        );
    }
}
