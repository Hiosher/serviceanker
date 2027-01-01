<?php
declare(strict_types=1);

namespace App\DTOs\AccessGovernance;

use App\Enums\AccessGovernanceEntityType;

/**
 * Vollständiger Verwendungs- & Auswirkungsbericht für eine Rolle, Gruppe, ein Service-Center oder eine Stelle (F-132).
 */
final readonly class EntityImpactReportDto
{
    /**
     * @param list<array{label: string, class: string}> $badges
     * @param list<array{
     *     key: string,
     *     title: string,
     *     icon: string,
     *     count: int,
     *     items: list<array{label: string, meta: ?string, badge: ?string, badge_class: ?string, url: ?string}>
     * }> $sections
     * @param list<AccessGovernanceFindingDto> $findings
     * @param list<string> $changeConsequences
     */
    public function __construct(
        public AccessGovernanceEntityType $entityType,
        public int $entityId,
        public string $entityTitle,
        public ?string $entitySubtitle,
        public bool $isActive,
        public array $badges,
        public string $adminEditUrl,
        public array $sections,
        public array $findings,
        public array $changeConsequences,
        public int $totalReferenceCount,
    ) {}
}
