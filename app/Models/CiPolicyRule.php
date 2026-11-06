<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\CiPolicyRuleType;
use App\Enums\CiPolicySeverity;
use DateTimeImmutable;

final readonly class CiPolicyRule
{
    /**
     * @param array<string, mixed>|null $parameters
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public string $description,
        public CiPolicySeverity $severity,
        public ?string $filterCiType,
        public CiPolicyRuleType $ruleType,
        public ?array $parameters,
        public bool $isActive,
        public DateTimeImmutable $createdAt,
        public int $violationCount = 0,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $params = null;
        if (!empty($data['parameters'])) {
            $params = is_string($data['parameters'])
                ? json_decode($data['parameters'], true)
                : (array) $data['parameters'];
        }

        return new self(
            id:             (int) $data['id'],
            code:           (string) $data['code'],
            name:           (string) $data['name'],
            description:    (string) $data['description'],
            severity:       CiPolicySeverity::from((string) $data['severity']),
            filterCiType:   isset($data['filter_ci_type']) ? (string) $data['filter_ci_type'] : null,
            ruleType:       CiPolicyRuleType::from((string) $data['rule_type']),
            parameters:     $params,
            isActive:       (bool) ($data['is_active'] ?? true),
            createdAt:      new DateTimeImmutable((string) $data['created_at']),
            violationCount: isset($data['violation_count']) ? (int) $data['violation_count'] : 0,
        );
    }
}

