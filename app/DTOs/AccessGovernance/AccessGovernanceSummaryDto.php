<?php
declare(strict_types=1);

namespace App\DTOs\AccessGovernance;

/**
 * Aggregierte Gesamtübersicht für den Tab „Wirkungskette & Diagnose“ (F-132).
 */
final readonly class AccessGovernanceSummaryDto
{
    /**
     * @param array{
     *     users_total: int,
     *     users_active: int,
     *     users_external: int,
     *     roles_total: int,
     *     roles_custom: int,
     *     roles_privileged_4ap: int,
     *     pending_dual_control: int,
     *     groups_total: int,
     *     groups_active: int,
     *     groups_empty: int,
     *     service_centers_total: int,
     *     service_centers_active: int,
     *     service_centers_confidential: int,
     *     service_centers_without_lead: int,
     *     positions_total: int,
     *     positions_active: int,
     *     positions_vacant: int,
     *     ldap_mappings_total: int,
     *     deputies_active: int,
     *     internal_connector_active: bool
     * } $stats
     * @param list<AccessGovernanceFindingDto> $findings
     * @param array{critical: int, warning: int, info: int, total: int} $findingCounts
     * @param array<string, int> $findingCountsByEntity
     */
    public function __construct(
        public array $stats,
        public array $findings,
        public array $findingCounts,
        public array $findingCountsByEntity,
        public int $hiddenConfidentialCenterCount = 0,
    ) {}
}
