<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ContractPolicySeverity;
use App\Enums\ContractType;
use DateTimeImmutable;

final readonly class ContractPolicyViolation
{
    public function __construct(
        public int $id,
        public int $ruleId,
        public int $contractId,
        public string $violationMessage,
        public DateTimeImmutable $detectedAt,
        public ?DateTimeImmutable $resolvedAt,
        public string $ruleCode,
        public string $ruleName,
        public ContractPolicySeverity $ruleSeverity,
        public string $contractNumber,
        public string $contractTitle,
        public ?ContractType $contractType = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $typeRaw = isset($data['contract_type']) ? trim((string) $data['contract_type']) : '';
        $contractType = $typeRaw !== '' ? ContractType::tryFrom($typeRaw) : null;

        return new self(
            id:               (int) $data['id'],
            ruleId:           (int) $data['rule_id'],
            contractId:       (int) $data['contract_id'],
            violationMessage: (string) $data['violation_message'],
            detectedAt:       new DateTimeImmutable((string) ($data['detected_at'] ?? 'now')),
            resolvedAt:       !empty($data['resolved_at']) ? new DateTimeImmutable((string) $data['resolved_at']) : null,
            ruleCode:         (string) ($data['rule_code'] ?? ''),
            ruleName:         (string) ($data['rule_name'] ?? ''),
            ruleSeverity:     ContractPolicySeverity::tryFrom((string) ($data['rule_severity'] ?? 'warning')) ?? ContractPolicySeverity::WARNING,
            contractNumber:   (string) ($data['contract_number'] ?? ''),
            contractTitle:    (string) ($data['contract_title'] ?? ''),
            contractType:     $contractType,
        );
    }
}
