<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\CiPolicySeverity;
use DateTimeImmutable;

final readonly class CiPolicyViolation
{
    public function __construct(
        public int $id,
        public int $ruleId,
        public string $ruleCode,
        public string $ruleName,
        public CiPolicySeverity $ruleSeverity,
        public int $ciId,
        public string $ciNumber,
        public string $ciName,
        public string $ciType,
        public string $violationMessage,
        public DateTimeImmutable $detectedAt,
        public ?DateTimeImmutable $resolvedAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id:               (int) $data['id'],
            ruleId:           (int) $data['rule_id'],
            ruleCode:         (string) ($data['rule_code'] ?? ''),
            ruleName:         (string) ($data['rule_name'] ?? ''),
            ruleSeverity:     CiPolicySeverity::from((string) ($data['rule_severity'] ?? 'warning')),
            ciId:             (int) $data['ci_id'],
            ciNumber:         (string) ($data['ci_number'] ?? ''),
            ciName:           (string) ($data['ci_name'] ?? ''),
            ciType:           (string) ($data['ci_type'] ?? ''),
            violationMessage: (string) $data['violation_message'],
            detectedAt:       new DateTimeImmutable((string) $data['detected_at']),
            resolvedAt:       !empty($data['resolved_at']) ? new DateTimeImmutable((string) $data['resolved_at']) : null,
        );
    }
}

