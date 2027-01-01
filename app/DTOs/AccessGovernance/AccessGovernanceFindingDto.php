<?php
declare(strict_types=1);

namespace App\DTOs\AccessGovernance;

use App\Enums\AccessGovernanceEntityType;
use App\Enums\AccessGovernanceFindingSeverity;

/**
 * Einzelner automatischer Plausibilitäts- oder Konfliktbefund aus der Governance-Diagnose (F-132).
 */
final readonly class AccessGovernanceFindingDto
{
    public function __construct(
        public string $code,
        public AccessGovernanceFindingSeverity $severity,
        public AccessGovernanceEntityType $entityType,
        public ?int $entityId,
        public string $entityLabel,
        public string $title,
        public string $detail,
        public string $actionUrl,
        public string $actionLabel,
        public string $impactUrl,
    ) {}
}
