<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class EvaluateCiPolicyResultDto
{
    /**
     * @param array<string, int> $violationsBySeverity
     */
    public function __construct(
        public int $evaluatedCisCount,
        public int $activeRulesCount,
        public int $newViolationsCount,
        public int $resolvedViolationsCount,
        public int $totalViolationsCount,
        public array $violationsBySeverity = [],
    ) {}
}

