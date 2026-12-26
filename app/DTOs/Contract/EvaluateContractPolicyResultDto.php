<?php
declare(strict_types=1);

namespace App\DTOs\Contract;

final readonly class EvaluateContractPolicyResultDto
{
    /**
     * @param array<string, int> $violationsBySeverity
     */
    public function __construct(
        public int $evaluatedContractsCount,
        public int $activeRulesCount,
        public int $newViolationsCount,
        public int $resolvedViolationsCount,
        public int $totalViolationsCount,
        public array $violationsBySeverity,
    ) {}
}
