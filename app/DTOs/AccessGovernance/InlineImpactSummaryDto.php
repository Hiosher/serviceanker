<?php
declare(strict_types=1);

namespace App\DTOs\AccessGovernance;

/**
 * Kompakte Kennzahl für Inline-Auswirkungshinweise in bestehenden Admin-Masken (F-132).
 */
final readonly class InlineImpactSummaryDto
{
    public function __construct(
        public int $referenceCount,
        public int $warningCount,
        public string $summaryText,
        public string $impactUrl,
    ) {}
}
