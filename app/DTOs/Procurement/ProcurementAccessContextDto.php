<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class ProcurementAccessContextDto
{
    /**
     * @param list<string> $matchedRoleSlugs
     * @param list<int> $effectiveUserIds
     * @param list<int> $serviceCenterIds
     * @param list<int> $positionIds
     * @param list<int> $leadServiceCenterIds
     */
    public function __construct(
        public int $userId,
        public string $roleSlug,
        public array $matchedRoleSlugs,
        public array $effectiveUserIds,
        public array $serviceCenterIds,
        public array $positionIds,
        public bool $isAdmin = false,
        public bool $hasViewAllPermission = false,
        public bool $hasManagePermission = false,
        public bool $hasGlobalGateDecidePermission = false,
        public bool $hasServiceCenterViewAll = false,
        public bool $hasApprovalOverridePermission = false,
        public array $leadServiceCenterIds = [],
    ) {}
}
