<?php
declare(strict_types=1);

namespace App\DTOs\AccessGovernance;

use App\Models\User;

/**
 * Effektive 360°-Rechte-, Organisations- und Wirkungsanalyse für einen einzelnen Benutzer (F-132).
 */
final readonly class EffectiveUserProfileDto
{
    /**
     * @param list<string> $allPermissionSlugs
     * @param list<string> $leadScopedPermissions
     * @param list<array{
     *     id: int,
     *     name: string,
     *     slug: string,
     *     is_active: bool,
     *     service_centers: list<array{id: int, name: string, member_role: string}>
     * }> $customGroups
     * @param list<array{
     *     id: int,
     *     group_name: string,
     *     target_role_name: string,
     *     target_center_id: ?int,
     *     target_center_name: ?string,
     *     target_member_role: string,
     *     priority: int
     * }> $ldapMappings
     * @param list<array{
     *     id: int,
     *     name: string,
     *     code_prefix: string,
     *     support_level: string,
     *     is_confidential: bool,
     *     is_active: bool,
     *     effective_role: string,
     *     sources: list<string>,
     *     has_rbac_lead_mismatch: bool
     * }> $serviceCenters
     * @param list<array{
     *     id: int,
     *     name: string,
     *     code: string,
     *     department: ?string,
     *     is_primary: bool,
     *     is_active: bool,
     *     supervisor_position_id: ?int,
     *     supervisor_position_name: ?string,
     *     supervisor_user_name: ?string,
     *     valid_from: ?string,
     *     valid_until: ?string,
     *     entitlement_count: int
     * }> $positions
     * @param list<array{
     *     user_id: int,
     *     name: string,
     *     email: string,
     *     is_active: bool,
     *     is_effective: bool,
     *     valid_from: ?string,
     *     valid_until: ?string,
     *     reason: ?string
     * }> $deputiesOfUser
     * @param list<array{
     *     user_id: int,
     *     name: string,
     *     email: string,
     *     is_active: bool,
     *     is_effective: bool,
     *     valid_from: ?string,
     *     valid_until: ?string,
     *     reason: ?string
     * }> $principalsRepresentedByUser
     * @param list<array{
     *     key: string,
     *     title: string,
     *     icon: string,
     *     count: int,
     *     items: list<array{label: string, meta: ?string, badge: ?string, badge_class: ?string, url: ?string}>
     * }> $responsibilities
     * @param list<AccessGovernanceFindingDto> $findings
     */
    public function __construct(
        public User $user,
        public string $roleDisplayName,
        public bool $isRoleSystem,
        public bool $isSystemAdmin,
        public bool $isRolePrivileged4ap,
        public bool $hasViewAllServiceCenters,
        public bool $hasApprovalOverride,
        public bool $hasLeadScopedPermissions,
        public array $allPermissionSlugs,
        public array $leadScopedPermissions,
        public int $pendingDualControlCount,
        public array $customGroups,
        public array $ldapMappings,
        public array $serviceCenters,
        public array $positions,
        public array $deputiesOfUser,
        public array $principalsRepresentedByUser,
        public array $responsibilities,
        public array $findings,
        public int $hiddenConfidentialCenterCount = 0,
    ) {}
}
