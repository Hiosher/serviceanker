<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ContractPolicyRuleType;
use App\Enums\ContractPolicySeverity;
use App\Enums\ContractType;
use DateTimeImmutable;

final readonly class ContractPolicyRule
{
    /**
     * @param array<string, mixed>|null $parameters
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public string $description,
        public ContractPolicySeverity $severity,
        public ?ContractType $filterContractType,
        public ContractPolicyRuleType $ruleType,
        public ?array $parameters,
        public bool $isActive,
        public bool $isSystem,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public int $violationCount = 0,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $rawParams = $data['parameters'] ?? null;
        $params = null;
        if (is_string($rawParams) && trim($rawParams) !== '') {
            $decoded = json_decode($rawParams, true);
            if (is_array($decoded)) {
                $params = $decoded;
            }
        } elseif (is_array($rawParams)) {
            $params = $rawParams;
        }

        $filterRaw = isset($data['filter_contract_type']) ? trim((string) $data['filter_contract_type']) : '';
        $filterType = $filterRaw !== '' ? ContractType::tryFrom($filterRaw) : null;

        return new self(
            id:                 (int) $data['id'],
            code:               (string) $data['code'],
            name:               (string) $data['name'],
            description:        (string) ($data['description'] ?? ''),
            severity:           ContractPolicySeverity::tryFrom((string) ($data['severity'] ?? 'warning')) ?? ContractPolicySeverity::WARNING,
            filterContractType: $filterType,
            ruleType:           ContractPolicyRuleType::from((string) $data['rule_type']),
            parameters:         $params,
            isActive:           (bool) (int) ($data['is_active'] ?? 1),
            isSystem:           (bool) (int) ($data['is_system'] ?? 0),
            createdAt:          new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            updatedAt:          new DateTimeImmutable((string) ($data['updated_at'] ?? $data['created_at'] ?? 'now')),
            violationCount:     (int) ($data['violation_count'] ?? 0),
        );
    }

    public function getParameterInt(string $key, int $default): int
    {
        if (!is_array($this->parameters) || !isset($this->parameters[$key])) {
            return $default;
        }
        return (int) $this->parameters[$key];
    }

    public function getParameterString(string $key, string $default = ''): string
    {
        if (!is_array($this->parameters) || !isset($this->parameters[$key])) {
            return $default;
        }
        return trim((string) $this->parameters[$key]);
    }
}
