<?php
declare(strict_types=1);

namespace App\DTOs\Contract;

use App\Enums\ContractPolicyRuleType;
use App\Enums\ContractPolicySeverity;
use App\Enums\ContractType;

final readonly class SaveContractPolicyRuleDto
{
    /**
     * @param array<string, mixed>|null $parameters
     */
    public function __construct(
        public ?int $id,
        public string $code,
        public string $name,
        public string $description,
        public ContractPolicySeverity $severity,
        public ?ContractType $filterContractType,
        public ContractPolicyRuleType $ruleType,
        public ?array $parameters = null,
        public bool $isActive = true,
    ) {}
}
