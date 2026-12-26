<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CiPolicyRuleType;
use App\Enums\CiPolicySeverity;
use App\Enums\CiStatus;

final readonly class SaveCiPolicyRuleDto
{
    /**
     * @param list<string> $filterCiTypes
     * @param array<string, mixed>|null $parameters
     */
    public function __construct(
        public ?int $id,
        public string $code,
        public string $name,
        public string $description,
        public CiPolicySeverity $severity,
        public array $filterCiTypes,
        public ?CiStatus $filterCiStatus,
        public CiPolicyRuleType $ruleType,
        public ?array $parameters = null,
        public bool $isActive = true,
    ) {}
}
