<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\AccessGovernance\AccessGovernanceContextDto;
use App\DTOs\AccessGovernance\AccessGovernanceFindingDto;
use App\DTOs\AccessGovernance\AccessGovernanceSummaryDto;
use App\DTOs\AccessGovernance\EffectiveUserProfileDto;
use App\DTOs\AccessGovernance\EntityImpactReportDto;
use App\DTOs\AccessGovernance\InlineImpactSummaryDto;
use App\Enums\AccessGovernanceEntityType;
use App\Enums\AccessGovernanceFindingSeverity;
use App\Enums\ServiceCenterMemberRole;
use App\Enums\ServiceCenterSupportLevel;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Models\User;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Rein lesender Analyse-, Wirkungs- und Governance-Service für das Zusammenspiel von
 * Benutzern, Rollen (inkl. 4AP), Gruppen (Custom & LDAP), Service-Centern und
 * organisatorischen Stellen / IRM (F-132).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Rein lesend (keine Schreiboperationen) – uneingeschränkt Revisor-kompatibel.
 * - Strikte Fail-Closed-Isolation vertraulicher Service-Center gemäß `.agents/rules/security_guidelines.md`
 *   und `ServiceCenterScopeService` (`F-095`): Nur echter System-Admin (`role_slug === 'admin'`),
 *   Read-Only-Revisor oder Inhaber von `service_center.view_all` sehen fremde vertrauliche Center;
 *   alle anderen Akteure erhalten bei Direktabruf eines fremden vertraulichen Centers HTTP 403.
 * - Multi-DBMS-portabel (MySQL/MariaDB, PostgreSQL, MS SQL Server, SQLite): keine Dialekt-Funktionen
 *   (`JSON_EXTRACT`, `GROUP_CONCAT`, `NOW()`, `CURRENT_DATE`) und keine doppelt gebundenen PDO-Parameter.
 */
final class AccessGovernanceService
{
    private ClockInterface $clock;
    private ServiceCenterRepository $serviceCenterRepository;
    private ServiceCenterScopeService $scopeService;
    private UserRepository $userRepository;

    /** @var array<string, mixed>|null Request-lokaler Snapshot-Cache gegen Mehrfachabfragen */
    private ?array $snapshotCache = null;

    public function __construct(
        private readonly PDO $pdo,
        ?ClockInterface $clock = null,
        ?ServiceCenterRepository $serviceCenterRepository = null,
        ?UserRepository $userRepository = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
        $this->serviceCenterRepository = $serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
        $this->userRepository = $userRepository ?? new UserRepository($this->pdo);
        $this->scopeService = new ServiceCenterScopeService($this->serviceCenterRepository, $this->userRepository);
    }

    public function clearCache(): void
    {
        $this->snapshotCache = null;
    }

    // =========================================================================
    // 1. Öffentliche Analyse-Endpunkte (Summary, User-Inspektor, Impact-Report)
    // =========================================================================

    public function buildSummary(AccessGovernanceContextDto $ctx): AccessGovernanceSummaryDto
    {
        $snap = $this->loadSnapshot();
        [$visibleCenters, $hiddenConfCount] = $this->filterVisibleCenters($snap['centers'], $ctx);
        $visibleCenterIds = array_fill_keys(array_map('intval', array_keys($visibleCenters)), true);

        $findings = $this->evaluateAllFindings($snap, $visibleCenters, $visibleCenterIds, $ctx);
        $findingCounts = ['critical' => 0, 'warning' => 0, 'info' => 0, 'total' => count($findings)];
        $findingCountsByEntity = [
            AccessGovernanceEntityType::USER->value           => 0,
            AccessGovernanceEntityType::ROLE->value           => 0,
            AccessGovernanceEntityType::GROUP->value          => 0,
            AccessGovernanceEntityType::SERVICE_CENTER->value => 0,
            AccessGovernanceEntityType::POSITION->value       => 0,
        ];

        foreach ($findings as $f) {
            $findingCounts[$f->severity->value]++;
            $et = $f->entityType->value;
            $findingCountsByEntity[$et] = ($findingCountsByEntity[$et] ?? 0) + 1;
        }

        $usersTotal = count($snap['users']);
        $usersActive = 0;
        $usersExternal = 0;
        foreach ($snap['users'] as $u) {
            if ($u['is_active'] && !$u['is_anonymized']) {
                $usersActive++;
                if ($u['auth_source'] !== 'local') {
                    $usersExternal++;
                }
            }
        }

        $rolesTotal = count($snap['roles']);
        $rolesCustom = 0;
        $rolesPrivileged = 0;
        foreach ($snap['roles'] as $r) {
            if (!$r['is_system']) {
                $rolesCustom++;
            }
            if ($r['is_privileged_4ap']) {
                $rolesPrivileged++;
            }
        }

        $groupsTotal = count($snap['groups']);
        $groupsActive = 0;
        $groupsEmpty = 0;
        foreach ($snap['groups'] as $g) {
            if ($g['is_active']) {
                $groupsActive++;
                if ($g['active_member_count'] === 0) {
                    $groupsEmpty++;
                }
            }
        }

        $scTotal = count($visibleCenters);
        $scActive = 0;
        $scConf = 0;
        $scWithoutLead = 0;
        foreach ($visibleCenters as $cid => $sc) {
            if ($sc['is_active']) {
                $scActive++;
                if ($sc['is_confidential']) {
                    $scConf++;
                }
                if (count($snap['sc_effective_leads'][$cid] ?? []) === 0) {
                    $scWithoutLead++;
                }
            }
        }

        $posTotal = count($snap['positions']);
        $posActive = 0;
        $posVacant = 0;
        foreach ($snap['positions'] as $pid => $p) {
            if ($p['is_active']) {
                $posActive++;
                if (count($snap['position_active_holders'][$pid] ?? []) === 0) {
                    $posVacant++;
                }
            }
        }

        $deputiesActive = 0;
        foreach ($snap['deputies'] as $d) {
            if ($d['is_effective']) {
                $deputiesActive++;
            }
        }

        return new AccessGovernanceSummaryDto(
            stats: [
                'users_total'                  => $usersTotal,
                'users_active'                 => $usersActive,
                'users_external'               => $usersExternal,
                'roles_total'                  => $rolesTotal,
                'roles_custom'                 => $rolesCustom,
                'roles_privileged_4ap'         => $rolesPrivileged,
                'pending_dual_control'         => (int) $snap['pending_dual_control_total'],
                'groups_total'                 => $groupsTotal,
                'groups_active'                => $groupsActive,
                'groups_empty'                 => $groupsEmpty,
                'service_centers_total'        => $scTotal,
                'service_centers_active'       => $scActive,
                'service_centers_confidential' => $scConf,
                'service_centers_without_lead' => $scWithoutLead,
                'positions_total'              => $posTotal,
                'positions_active'             => $posActive,
                'positions_vacant'             => $posVacant,
                'ldap_mappings_total'          => count($snap['ldap_mappings']),
                'deputies_active'              => $deputiesActive,
                'internal_connector_active'    => (bool) $snap['internal_connector_active'],
            ],
            findings:                      $findings,
            findingCounts:                 $findingCounts,
            findingCountsByEntity:         $findingCountsByEntity,
            hiddenConfidentialCenterCount: $hiddenConfCount,
        );
    }

    public function inspectUser(AccessGovernanceContextDto $ctx, int $userId): EffectiveUserProfileDto
    {
        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            throw new NotFoundException(Translator::trans('admin.access_overview.errors.user_not_found', ['id' => $userId]));
        }

        $snap = $this->loadSnapshot();
        [$visibleCenters, $hiddenConfCount] = $this->filterVisibleCenters($snap['centers'], $ctx);
        $visibleCenterIds = array_fill_keys(array_map('intval', array_keys($visibleCenters)), true);

        $roleRow = $snap['roles'][$user->roleId] ?? null;
        $rolePerms = $snap['role_permissions'][$user->roleId] ?? [];
        $isSystemAdmin = $user->isSystemAdmin();
        $isRolePrivileged = $roleRow !== null ? (bool) $roleRow['is_privileged_4ap'] : $isSystemAdmin;
        $hasViewAllSc = $isSystemAdmin || $user->role === UserRole::REVISOR || in_array('service_center.view_all', $rolePerms, true);
        $hasApprovalOverride = !$user->role->isReadOnly() && in_array('approval.override', $rolePerms, true);

        $leadPerms = $isSystemAdmin
            ? ServiceCenterScopeService::LEAD_SCOPED_PERMISSIONS
            : array_values(array_intersect($rolePerms, ServiceCenterScopeService::LEAD_SCOPED_PERMISSIONS));
        $hasLeadPerms = $leadPerms !== [];

        // Custom Groups des Benutzers
        $customGroups = [];
        $userGroupIds = $snap['user_custom_groups'][$userId] ?? [];
        foreach ($userGroupIds as $gid) {
            $g = $snap['groups'][$gid] ?? null;
            if ($g === null) {
                continue;
            }
            $linkedCenters = [];
            foreach ($snap['group_service_centers'][$gid] ?? [] as $scLink) {
                $cid = (int) $scLink['service_center_id'];
                if (!isset($visibleCenterIds[$cid])) {
                    continue;
                }
                $linkedCenters[] = [
                    'id'          => $cid,
                    'name'        => (string) ($visibleCenters[$cid]['name'] ?? ('#' . $cid)),
                    'member_role' => (string) $scLink['member_role'],
                ];
            }
            $customGroups[] = [
                'id'              => $gid,
                'name'            => (string) $g['name'],
                'slug'            => (string) $g['slug'],
                'is_active'       => (bool) $g['is_active'],
                'service_centers' => $linkedCenters,
            ];
        }

        // Potenziell passende LDAP-Mappings (für externe Konten mit übereinstimmender Rolle)
        $ldapMappings = [];
        if ($user->authSource !== 'local') {
            foreach ($snap['ldap_mappings'] as $m) {
                if ((int) $m['target_role_id'] !== $user->roleId) {
                    continue;
                }
                $targetCid = $m['target_service_center_id'] !== null ? (int) $m['target_service_center_id'] : null;
                if ($targetCid !== null && !isset($visibleCenterIds[$targetCid])) {
                    continue;
                }
                $ldapMappings[] = [
                    'id'                 => (int) $m['id'],
                    'group_name'         => (string) $m['group_name'],
                    'target_role_name'   => $this->resolveRoleLabel($snap['roles'][(int) $m['target_role_id']] ?? null, (int) $m['target_role_id']),
                    'target_center_id'   => $targetCid,
                    'target_center_name' => $targetCid !== null ? (string) ($visibleCenters[$targetCid]['name'] ?? ('#' . $targetCid)) : null,
                    'target_member_role' => (string) $m['target_member_role'],
                    'priority'           => (int) $m['priority'],
                ];
            }
        }

        // Effektive Service-Center inkl. Herkunft (direkt manual/ldap/scim/irm + Custom-Gruppen)
        $serviceCenters = [];
        $hiddenUserConfCount = 0;
        foreach ($snap['centers'] as $cid => $sc) {
            $directEntry = $snap['sc_direct_users'][$cid][$userId] ?? null;
            $groupRoles = [];
            foreach ($snap['sc_custom_groups'][$cid] ?? [] as $scg) {
                $gid = (int) $scg['custom_group_id'];
                if (in_array($gid, $userGroupIds, true) && !empty($snap['groups'][$gid]['is_active'])) {
                    $groupRoles[] = [
                        'group_name'  => (string) ($snap['groups'][$gid]['name'] ?? ('#' . $gid)),
                        'member_role' => (string) $scg['member_role'],
                    ];
                }
            }

            if ($directEntry === null && $groupRoles === []) {
                continue;
            }

            if (!isset($visibleCenterIds[$cid])) {
                $hiddenUserConfCount++;
                continue;
            }

            $sources = [];
            $isLead = false;
            if ($directEntry !== null) {
                $src = (string) $directEntry['source'];
                $mr = (string) $directEntry['member_role'];
                if ($mr === ServiceCenterMemberRole::LEAD->value) {
                    $isLead = true;
                }
                $sources[] = Translator::trans('admin.access_overview.source_direct_' . $src, [
                    'role' => $mr === ServiceCenterMemberRole::LEAD->value
                        ? ServiceCenterMemberRole::LEAD->label()
                        : ServiceCenterMemberRole::AGENT->label(),
                ]);
            }
            foreach ($groupRoles as $gr) {
                if ($gr['member_role'] === ServiceCenterMemberRole::LEAD->value) {
                    $isLead = true;
                }
                $sources[] = Translator::trans('admin.access_overview.source_group', [
                    'group' => $gr['group_name'],
                    'role'  => $gr['member_role'] === ServiceCenterMemberRole::LEAD->value
                        ? ServiceCenterMemberRole::LEAD->label()
                        : ServiceCenterMemberRole::AGENT->label(),
                ]);
            }

            $effectiveRole = $isLead ? ServiceCenterMemberRole::LEAD->value : ServiceCenterMemberRole::AGENT->value;
            $serviceCenters[] = [
                'id'                     => $cid,
                'name'                   => (string) $sc['name'],
                'code_prefix'            => (string) $sc['code_prefix'],
                'support_level'          => (string) $sc['support_level'],
                'is_confidential'        => (bool) $sc['is_confidential'],
                'is_active'              => (bool) $sc['is_active'],
                'effective_role'         => $effectiveRole,
                'sources'                => $sources,
                'has_rbac_lead_mismatch' => $isLead && !$hasLeadPerms && !$isSystemAdmin,
            ];
        }

        // Organisatorische Stellen (IRM / Fallback)
        $positions = [];
        foreach ($snap['user_active_positions'][$userId] ?? [] as $up) {
            $pid = (int) $up['position_id'];
            $pos = $snap['positions'][$pid] ?? null;
            if ($pos === null) {
                continue;
            }
            $supPosId = $pos['supervisor_position_id'] !== null ? (int) $pos['supervisor_position_id'] : null;
            $supPos = $supPosId !== null ? ($snap['positions'][$supPosId] ?? null) : null;
            $supUserName = null;
            if ($supPosId !== null) {
                $supHolders = $snap['position_active_holders'][$supPosId] ?? [];
                if ($supHolders !== []) {
                    $supUid = (int) $supHolders[0]['user_id'];
                    $supUserName = $this->formatUserName($snap['users'][$supUid] ?? null, $supUid);
                }
            }
            $positions[] = [
                'id'                       => $pid,
                'name'                     => (string) $pos['name'],
                'code'                     => (string) $pos['code'],
                'department'               => $pos['department'] !== null ? (string) $pos['department'] : null,
                'is_primary'               => (bool) $up['is_primary'],
                'is_active'                => (bool) $pos['is_active'],
                'supervisor_position_id'   => $supPosId,
                'supervisor_position_name' => $supPos !== null ? (string) $supPos['name'] . ' (' . (string) $supPos['code'] . ')' : null,
                'supervisor_user_name'     => $supUserName,
                'valid_from'               => $up['valid_from'] !== null ? (string) $up['valid_from'] : null,
                'valid_until'              => $up['valid_until'] !== null ? (string) $up['valid_until'] : null,
                'entitlement_count'        => count($snap['position_entitlements'][$pid] ?? []),
            ];
        }

        // Stellvertreter (in beide Richtungen)
        $deputiesOfUser = [];
        $principalsRepresentedByUser = [];
        foreach ($snap['deputies'] as $d) {
            if ((int) $d['user_id'] === $userId) {
                $depUid = (int) $d['deputy_user_id'];
                $depU = $snap['users'][$depUid] ?? null;
                $deputiesOfUser[] = [
                    'user_id'      => $depUid,
                    'name'         => $this->formatUserName($depU, $depUid),
                    'email'        => (string) ($depU['email'] ?? ''),
                    'is_active'    => (bool) $d['is_active'],
                    'is_effective' => (bool) $d['is_effective'],
                    'valid_from'   => $d['valid_from'] !== null ? (string) $d['valid_from'] : null,
                    'valid_until'  => $d['valid_until'] !== null ? (string) $d['valid_until'] : null,
                    'reason'       => $d['reason'] !== null ? (string) $d['reason'] : null,
                ];
            }
            if ((int) $d['deputy_user_id'] === $userId) {
                $prinUid = (int) $d['user_id'];
                $prinU = $snap['users'][$prinUid] ?? null;
                $principalsRepresentedByUser[] = [
                    'user_id'      => $prinUid,
                    'name'         => $this->formatUserName($prinU, $prinUid),
                    'email'        => (string) ($prinU['email'] ?? ''),
                    'is_active'    => (bool) $d['is_active'],
                    'is_effective' => (bool) $d['is_effective'],
                    'valid_from'   => $d['valid_from'] !== null ? (string) $d['valid_from'] : null,
                    'valid_until'  => $d['valid_until'] !== null ? (string) $d['valid_until'] : null,
                    'reason'       => $d['reason'] !== null ? (string) $d['reason'] : null,
                ];
            }
        }

        // Verantwortlichkeiten (CMDB, Workflows, Beschaffung, IRM-Konnektor)
        $responsibilities = $this->buildUserResponsibilities($snap, $userId, $ctx);

        // Benutzerspezifische Befunde herausfiltern
        $allFindings = $this->evaluateAllFindings($snap, $visibleCenters, $visibleCenterIds, $ctx);
        $userFindings = array_values(array_filter(
            $allFindings,
            static fn(AccessGovernanceFindingDto $f): bool => $f->entityType === AccessGovernanceEntityType::USER && $f->entityId === $userId
        ));

        return new EffectiveUserProfileDto(
            user:                          $user,
            roleDisplayName:               $this->resolveRoleLabel($roleRow, $user->roleId, $user->roleName),
            isRoleSystem:                  $roleRow !== null ? (bool) $roleRow['is_system'] : false,
            isSystemAdmin:                 $isSystemAdmin,
            isRolePrivileged4ap:           $isRolePrivileged,
            hasViewAllServiceCenters:      $hasViewAllSc,
            hasApprovalOverride:           $hasApprovalOverride,
            hasLeadScopedPermissions:      $hasLeadPerms,
            allPermissionSlugs:            $rolePerms,
            leadScopedPermissions:         $leadPerms,
            pendingDualControlCount:       (int) ($snap['pending_dual_control_by_target_user'][$userId] ?? 0),
            customGroups:                  $customGroups,
            ldapMappings:                  $ldapMappings,
            serviceCenters:                $serviceCenters,
            positions:                     $positions,
            deputiesOfUser:                $deputiesOfUser,
            principalsRepresentedByUser:   $principalsRepresentedByUser,
            responsibilities:              $responsibilities,
            findings:                      $userFindings,
            hiddenConfidentialCenterCount: max($hiddenUserConfCount, $hiddenConfCount > 0 && $hiddenUserConfCount > 0 ? $hiddenUserConfCount : 0),
        );
    }

    public function buildEntityImpact(
        AccessGovernanceContextDto $ctx,
        AccessGovernanceEntityType $entityType,
        int $entityId,
    ): EntityImpactReportDto {
        $snap = $this->loadSnapshot();
        [$visibleCenters, ] = $this->filterVisibleCenters($snap['centers'], $ctx);
        $visibleCenterIds = array_fill_keys(array_map('intval', array_keys($visibleCenters)), true);

        return match ($entityType) {
            AccessGovernanceEntityType::ROLE           => $this->buildRoleImpact($snap, $visibleCenters, $visibleCenterIds, $ctx, $entityId),
            AccessGovernanceEntityType::GROUP          => $this->buildGroupImpact($snap, $visibleCenters, $visibleCenterIds, $ctx, $entityId),
            AccessGovernanceEntityType::SERVICE_CENTER => $this->buildServiceCenterImpact($snap, $visibleCenters, $visibleCenterIds, $ctx, $entityId),
            AccessGovernanceEntityType::POSITION       => $this->buildPositionImpact($snap, $visibleCenters, $visibleCenterIds, $ctx, $entityId),
            AccessGovernanceEntityType::USER           => $this->buildUserImpactSummary($ctx, $entityId),
        };
    }

    // =========================================================================
    // 2. Leichtgewichtige Helfer für Gruppen-Übersicht & Inline-Auswirkungshinweise
    // =========================================================================

    /**
     * Liefert die modulübergreifende Verwendung je benutzerdefinierter Gruppe (SC, Vorlagen, IRM-Konnektor, Kollaborationen)
     * für `/admin/groups` (F-132).
     *
     * @return array<int, array{
     *     service_centers: list<array{id: int, name: string, member_role: string}>,
     *     ticket_templates: list<array{id: int, name: string}>,
     *     change_templates: list<array{id: int, name: string}>,
     *     irm_entitlements: list<array{id: int, name: string, ci_name: string}>,
     *     active_collaborations: int,
     *     total_references: int,
     *     has_warning: bool
     * }>
     */
    public function getCustomGroupUsageSummary(AccessGovernanceContextDto $ctx): array
    {
        $snap = $this->loadSnapshot();
        [$visibleCenters, ] = $this->filterVisibleCenters($snap['centers'], $ctx);
        $visibleCenterIds = array_fill_keys(array_map('intval', array_keys($visibleCenters)), true);

        $result = [];
        foreach ($snap['groups'] as $gid => $g) {
            $scs = [];
            foreach ($snap['group_service_centers'][$gid] ?? [] as $link) {
                $cid = (int) $link['service_center_id'];
                if (!isset($visibleCenterIds[$cid])) {
                    continue;
                }
                $scs[] = [
                    'id'          => $cid,
                    'name'        => (string) $visibleCenters[$cid]['name'],
                    'member_role' => (string) $link['member_role'],
                ];
            }

            $tTemplates = $snap['workflow_refs_by_group'][$gid]['ticket_templates'] ?? [];
            $cTemplates = $snap['workflow_refs_by_group'][$gid]['change_templates'] ?? [];
            $irmEnts = $snap['irm_targets_by_group_slug'][strtolower((string) $g['slug'])] ?? [];
            $activeCollabs = (int) ($snap['active_collab_by_group'][$gid] ?? 0);

            $totalRefs = count($scs) + count($tTemplates) + count($cTemplates) + count($irmEnts) + $activeCollabs;
            $hasWarning = ($totalRefs > 0 && (!$g['is_active'] || (int) $g['active_member_count'] === 0));

            $result[$gid] = [
                'service_centers'       => $scs,
                'ticket_templates'      => $tTemplates,
                'change_templates'      => $cTemplates,
                'irm_entitlements'      => $irmEnts,
                'active_collaborations' => $activeCollabs,
                'total_references'      => $totalRefs,
                'has_warning'           => $hasWarning,
            ];
        }

        return $result;
    }

    /**
     * Liefert kompakte Inline-Impact-Hinweise für Listen- & Detailansichten bestehender Admin-Controller (F-132).
     *
     * @return array<int, InlineImpactSummaryDto>
     */
    public function getInlineImpactMap(AccessGovernanceContextDto $ctx, AccessGovernanceEntityType $entityType): array
    {
        $snap = $this->loadSnapshot();
        [$visibleCenters, ] = $this->filterVisibleCenters($snap['centers'], $ctx);
        $visibleCenterIds = array_fill_keys(array_map('intval', array_keys($visibleCenters)), true);
        $allFindings = $this->evaluateAllFindings($snap, $visibleCenters, $visibleCenterIds, $ctx);

        $warningCounts = [];
        foreach ($allFindings as $f) {
            if ($f->entityType === $entityType && $f->entityId !== null && $f->severity !== AccessGovernanceFindingSeverity::INFO) {
                $warningCounts[$f->entityId] = ($warningCounts[$f->entityId] ?? 0) + 1;
            }
        }

        $map = [];
        if ($entityType === AccessGovernanceEntityType::ROLE) {
            foreach ($snap['roles'] as $rid => $r) {
                $slug = strtolower((string) $r['slug']);
                $refs = count($snap['ldap_mappings_by_role'][$rid] ?? [])
                    + count($snap['workflow_refs_by_role'][$slug]['ticket_templates'] ?? [])
                    + count($snap['workflow_refs_by_role'][$slug]['change_templates'] ?? [])
                    + count($snap['procurement_refs_by_role'][$slug] ?? [])
                    + count($snap['irm_targets_by_role_slug'][$slug] ?? []);
                $warns = (int) ($warningCounts[$rid] ?? 0);
                $map[$rid] = new InlineImpactSummaryDto(
                    referenceCount: $refs,
                    warningCount:   $warns,
                    summaryText:    Translator::trans('admin.access_overview.inline.role_summary', ['refs' => $refs]),
                    impactUrl:      '/admin/access-overview?tab=impact&entity=role&id=' . $rid,
                );
            }
        } elseif ($entityType === AccessGovernanceEntityType::SERVICE_CENTER) {
            foreach ($visibleCenters as $cid => $sc) {
                $slug = strtolower((string) $sc['slug']);
                $refs = count($snap['sc_templates'][$cid] ?? [])
                    + count($snap['sc_routing_rules'][$cid] ?? [])
                    + count($snap['sc_procurement_blueprints'][$cid] ?? [])
                    + count($snap['sc_categories'][$cid] ?? [])
                    + count($snap['sc_ci_routing'][$cid] ?? [])
                    + count($snap['ldap_mappings_by_sc'][$cid] ?? [])
                    + count($snap['irm_targets_by_sc_slug'][$slug] ?? []);
                $warns = (int) ($warningCounts[$cid] ?? 0);
                $map[$cid] = new InlineImpactSummaryDto(
                    referenceCount: $refs,
                    warningCount:   $warns,
                    summaryText:    Translator::trans('admin.access_overview.inline.sc_summary', ['refs' => $refs]),
                    impactUrl:      '/admin/access-overview?tab=impact&entity=service_center&id=' . $cid,
                );
            }
        } elseif ($entityType === AccessGovernanceEntityType::POSITION) {
            foreach ($snap['positions'] as $pid => $p) {
                $refs = count($snap['workflow_refs_by_position'][$pid]['ticket_templates'] ?? [])
                    + count($snap['workflow_refs_by_position'][$pid]['change_templates'] ?? [])
                    + count($snap['procurement_refs_by_position'][$pid] ?? [])
                    + count($snap['cmdb_refs_by_position'][$pid] ?? [])
                    + count($snap['subordinate_positions'][$pid] ?? [])
                    + count($snap['position_entitlements'][$pid] ?? []);
                $warns = (int) ($warningCounts[$pid] ?? 0);
                $map[$pid] = new InlineImpactSummaryDto(
                    referenceCount: $refs,
                    warningCount:   $warns,
                    summaryText:    Translator::trans('admin.access_overview.inline.position_summary', ['refs' => $refs]),
                    impactUrl:      '/admin/access-overview?tab=impact&entity=position&id=' . $pid,
                );
            }
        } elseif ($entityType === AccessGovernanceEntityType::GROUP) {
            $usage = $this->getCustomGroupUsageSummary($ctx);
            foreach ($snap['groups'] as $gid => $g) {
                $refs = (int) ($usage[$gid]['total_references'] ?? 0);
                $warns = (int) ($warningCounts[$gid] ?? 0);
                $map[$gid] = new InlineImpactSummaryDto(
                    referenceCount: $refs,
                    warningCount:   $warns,
                    summaryText:    Translator::trans('admin.access_overview.inline.group_summary', ['refs' => $refs]),
                    impactUrl:      '/admin/access-overview?tab=impact&entity=group&id=' . $gid,
                );
            }
        }

        return $map;
    }

    /**
     * Liefert die Auswahllisten für Dropdowns im Inspektor und der Impact-Analyse (fail-closed gefiltert).
     *
     * @return array{
     *     users: list<array{id: int, label: string, is_active: bool}>,
     *     roles: list<array{id: int, label: string, is_active: bool}>,
     *     groups: list<array{id: int, label: string, is_active: bool}>,
     *     service_centers: list<array{id: int, label: string, is_active: bool}>,
     *     positions: list<array{id: int, label: string, is_active: bool}>
     * }
     */
    public function getSelectorOptions(AccessGovernanceContextDto $ctx): array
    {
        $snap = $this->loadSnapshot();
        [$visibleCenters, ] = $this->filterVisibleCenters($snap['centers'], $ctx);

        $users = [];
        foreach ($snap['users'] as $uid => $u) {
            if ($u['is_anonymized']) {
                continue;
            }
            $users[] = [
                'id'        => (int) $uid,
                'label'     => $this->formatUserName($u, (int) $uid) . ' (@' . (string) $u['username'] . ')',
                'is_active' => (bool) $u['is_active'],
            ];
        }

        $roles = [];
        foreach ($snap['roles'] as $rid => $r) {
            $roles[] = [
                'id'        => (int) $rid,
                'label'     => $this->resolveRoleLabel($r, (int) $rid) . ' (' . (string) $r['slug'] . ')',
                'is_active' => true,
            ];
        }

        $groups = [];
        foreach ($snap['groups'] as $gid => $g) {
            $groups[] = [
                'id'        => (int) $gid,
                'label'     => (string) $g['name'] . ' (' . (string) $g['slug'] . ')',
                'is_active' => (bool) $g['is_active'],
            ];
        }

        $centers = [];
        foreach ($visibleCenters as $cid => $sc) {
            $centers[] = [
                'id'        => (int) $cid,
                'label'     => (string) $sc['name'] . ($sc['code_prefix'] !== '' ? ' [' . (string) $sc['code_prefix'] . ']' : ''),
                'is_active' => (bool) $sc['is_active'],
            ];
        }

        $positions = [];
        foreach ($snap['positions'] as $pid => $p) {
            $positions[] = [
                'id'        => (int) $pid,
                'label'     => (string) $p['name'] . ' (' . (string) $p['code'] . ')',
                'is_active' => (bool) $p['is_active'],
            ];
        }

        return [
            'users'           => $users,
            'roles'           => $roles,
            'groups'          => $groups,
            'service_centers' => $centers,
            'positions'       => $positions,
        ];
    }

    // =========================================================================
    // 3. Fail-Closed Vertraulichkeits-Isolation
    // =========================================================================

    /**
     * Filtert vertrauliche Service-Center strikt fail-closed gemäß Akteur-Berechtigung.
     *
     * @param array<int, array<string, mixed>> $centers
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    private function filterVisibleCenters(array $centers, AccessGovernanceContextDto $ctx): array
    {
        $allowedCenterIds = $this->scopeService->resolveAccessibleCenterIds(
            userId:            $ctx->actorUserId,
            roleSlug:          $ctx->actorRoleSlug,
            permissions:       $ctx->actorPermissions,
            isReadOnlyRevisor: $ctx->actorIsRevisor,
        );

        if ($allowedCenterIds === null) {
            return [$centers, 0];
        }

        $allowedMap = array_fill_keys($allowedCenterIds, true);
        $visible = [];
        $hiddenCount = 0;

        foreach ($centers as $cid => $sc) {
            if (!empty($sc['is_confidential']) && !isset($allowedMap[(int) $cid])) {
                $hiddenCount++;
                continue;
            }
            $visible[$cid] = $sc;
        }

        return [$visible, $hiddenCount];
    }

    // =========================================================================
    // 4. 12 Automatische Governance- & Plausibilitäts-Checks
    // =========================================================================

    /**
     * @param array<string, mixed> $snap
     * @param array<int, array<string, mixed>> $visibleCenters
     * @param array<int, bool> $visibleCenterIds
     * @return list<AccessGovernanceFindingDto>
     */
    private function evaluateAllFindings(
        array $snap,
        array $visibleCenters,
        array $visibleCenterIds,
        AccessGovernanceContextDto $ctx,
    ): array {
        $findings = [];
        $posBaseUrl = $ctx->irmModuleEnabled ? '/irm/positions' : '/admin/settings/positions';

        // 1. & 3. & 4. Service-Center-Governance (ohne Lead, ohne Bearbeiter, Lead ohne Leitungsrechte, Non-Staff in SC)
        foreach ($visibleCenters as $cid => $sc) {
            if (!$sc['is_active']) {
                continue;
            }

            $effectiveLeads = $snap['sc_effective_leads'][$cid] ?? [];
            $effectiveAgents = $snap['sc_effective_users'][$cid] ?? [];

            if ($effectiveAgents === []) {
                $findings[] = new AccessGovernanceFindingDto(
                    code:        'sc_without_agents',
                    severity:    $sc['is_confidential'] ? AccessGovernanceFindingSeverity::CRITICAL : AccessGovernanceFindingSeverity::WARNING,
                    entityType:  AccessGovernanceEntityType::SERVICE_CENTER,
                    entityId:    $cid,
                    entityLabel: (string) $sc['name'],
                    title:       Translator::trans('admin.access_overview.findings.sc_without_agents_title'),
                    detail:      Translator::trans('admin.access_overview.findings.sc_without_agents_detail', ['name' => (string) $sc['name']]),
                    actionUrl:   '/admin/service-centers',
                    actionLabel: Translator::trans('admin.access_overview.actions.open_service_centers'),
                    impactUrl:   '/admin/access-overview?tab=impact&entity=service_center&id=' . $cid,
                );
            } elseif ($effectiveLeads === []) {
                $findings[] = new AccessGovernanceFindingDto(
                    code:        'sc_without_lead',
                    severity:    AccessGovernanceFindingSeverity::WARNING,
                    entityType:  AccessGovernanceEntityType::SERVICE_CENTER,
                    entityId:    $cid,
                    entityLabel: (string) $sc['name'],
                    title:       Translator::trans('admin.access_overview.findings.sc_without_lead_title'),
                    detail:      Translator::trans('admin.access_overview.findings.sc_without_lead_detail', ['name' => (string) $sc['name']]),
                    actionUrl:   '/admin/service-centers',
                    actionLabel: Translator::trans('admin.access_overview.actions.open_service_centers'),
                    impactUrl:   '/admin/access-overview?tab=impact&entity=service_center&id=' . $cid,
                );
            }

            // Fähigkeit × Mandat (F-095): Effektive Teamleitung ohne RBAC-Leitungsrechte
            foreach ($effectiveLeads as $uid) {
                $u = $snap['users'][$uid] ?? null;
                if ($u === null || !$u['is_active'] || $u['is_anonymized']) {
                    continue;
                }
                if ($u['role_slug'] === 'admin') {
                    continue;
                }
                $rolePerms = $snap['role_permissions'][(int) $u['role_id']] ?? [];
                $hasLeadPerms = array_intersect($rolePerms, ServiceCenterScopeService::LEAD_SCOPED_PERMISSIONS) !== [];
                if (!$hasLeadPerms) {
                    $findings[] = new AccessGovernanceFindingDto(
                        code:        'sc_lead_without_rbac_perms',
                        severity:    AccessGovernanceFindingSeverity::WARNING,
                        entityType:  AccessGovernanceEntityType::USER,
                        entityId:    $uid,
                        entityLabel: $this->formatUserName($u, $uid),
                        title:       Translator::trans('admin.access_overview.findings.sc_lead_without_rbac_title'),
                        detail:      Translator::trans('admin.access_overview.findings.sc_lead_without_rbac_detail', [
                            'user'   => $this->formatUserName($u, $uid),
                            'center' => (string) $sc['name'],
                            'role'   => $this->resolveRoleLabel($snap['roles'][(int) $u['role_id']] ?? null, (int) $u['role_id']),
                        ]),
                        actionUrl:   '/admin/roles/' . (int) $u['role_id'] . '/permissions',
                        actionLabel: Translator::trans('admin.access_overview.actions.open_role_permissions'),
                        impactUrl:   '/admin/access-overview?tab=user&user_id=' . $uid,
                    );
                }
            }

            // Nicht-Staff-Basistyp noch direkt in service_center_users hinterlegt
            foreach ($snap['sc_direct_users'][$cid] ?? [] as $uid => $entry) {
                $u = $snap['users'][$uid] ?? null;
                if ($u === null || !$u['is_active'] || $u['is_anonymized']) {
                    continue;
                }
                $baseRole = UserRole::tryFrom((string) $u['base_role']) ?? UserRole::REQUESTER;
                if (!in_array($baseRole, [UserRole::AGENT, UserRole::TEAMLEAD, UserRole::ADMIN], true)) {
                    $findings[] = new AccessGovernanceFindingDto(
                        code:        'sc_non_staff_member',
                        severity:    AccessGovernanceFindingSeverity::WARNING,
                        entityType:  AccessGovernanceEntityType::USER,
                        entityId:    $uid,
                        entityLabel: $this->formatUserName($u, $uid),
                        title:       Translator::trans('admin.access_overview.findings.sc_non_staff_title'),
                        detail:      Translator::trans('admin.access_overview.findings.sc_non_staff_detail', [
                            'user'      => $this->formatUserName($u, $uid),
                            'center'    => (string) $sc['name'],
                            'base_role' => $baseRole->label(),
                        ]),
                        actionUrl:   '/admin/users/' . $uid . '/edit',
                        actionLabel: Translator::trans('admin.access_overview.actions.edit_user'),
                        impactUrl:   '/admin/access-overview?tab=user&user_id=' . $uid,
                    );
                }

                // Multi-Source Hinweis (direkte Zuweisung + aktive Gruppenzuweisung im selben SC)
                $alsoViaGroup = false;
                foreach ($snap['sc_custom_groups'][$cid] ?? [] as $scg) {
                    $gid = (int) $scg['custom_group_id'];
                    if (!empty($snap['groups'][$gid]['is_active']) && in_array($gid, $snap['user_custom_groups'][$uid] ?? [], true)) {
                        $alsoViaGroup = true;
                        break;
                    }
                }
                if ($alsoViaGroup) {
                    $findings[] = new AccessGovernanceFindingDto(
                        code:        'sc_multi_source_membership',
                        severity:    AccessGovernanceFindingSeverity::INFO,
                        entityType:  AccessGovernanceEntityType::USER,
                        entityId:    $uid,
                        entityLabel: $this->formatUserName($u, $uid),
                        title:       Translator::trans('admin.access_overview.findings.sc_multi_source_title'),
                        detail:      Translator::trans('admin.access_overview.findings.sc_multi_source_detail', [
                            'user'   => $this->formatUserName($u, $uid),
                            'center' => (string) $sc['name'],
                            'source' => (string) $entry['source'],
                        ]),
                        actionUrl:   '/admin/service-centers',
                        actionLabel: Translator::trans('admin.access_overview.actions.open_service_centers'),
                        impactUrl:   '/admin/access-overview?tab=user&user_id=' . $uid,
                    );
                }
            }
        }

        // 2. Umgekehrter Fähigkeit-×-Mandat-Check: Aktiver Nicht-Admin mit Leitungsrechten, aber 0 SC-Lead-Mandaten
        $allLeadUserIds = [];
        foreach ($snap['sc_effective_leads'] as $cid => $leadUids) {
            if (!empty($snap['centers'][$cid]['is_active'])) {
                foreach ($leadUids as $lUid) {
                    $allLeadUserIds[$lUid] = true;
                }
            }
        }
        foreach ($snap['users'] as $uid => $u) {
            if (!$u['is_active'] || $u['is_anonymized'] || $u['role_slug'] === 'admin' || $u['base_role'] === 'revisor') {
                continue;
            }
            $rolePerms = $snap['role_permissions'][(int) $u['role_id']] ?? [];
            $hasLeadPerms = array_intersect($rolePerms, ServiceCenterScopeService::LEAD_SCOPED_PERMISSIONS) !== [];
            if ($hasLeadPerms && !isset($allLeadUserIds[$uid])) {
                $findings[] = new AccessGovernanceFindingDto(
                    code:        'role_lead_perms_without_sc_mandate',
                    severity:    AccessGovernanceFindingSeverity::INFO,
                    entityType:  AccessGovernanceEntityType::USER,
                    entityId:    $uid,
                    entityLabel: $this->formatUserName($u, $uid),
                    title:       Translator::trans('admin.access_overview.findings.lead_perms_no_mandate_title'),
                    detail:      Translator::trans('admin.access_overview.findings.lead_perms_no_mandate_detail', [
                        'user' => $this->formatUserName($u, $uid),
                        'role' => $this->resolveRoleLabel($snap['roles'][(int) $u['role_id']] ?? null, (int) $u['role_id']),
                    ]),
                    actionUrl:   '/admin/service-centers',
                    actionLabel: Translator::trans('admin.access_overview.actions.open_service_centers'),
                    impactUrl:   '/admin/access-overview?tab=user&user_id=' . $uid,
                );
            }
        }

        // 5. & 6. Organisatorische Stellen: Vakant oder inaktiv mit aktiven Referenzen
        foreach ($snap['positions'] as $pid => $p) {
            $holders = $snap['position_active_holders'][$pid] ?? [];
            $wfCount = count($snap['workflow_refs_by_position'][$pid]['ticket_templates'] ?? [])
                + count($snap['workflow_refs_by_position'][$pid]['change_templates'] ?? []);
            $bpCount = count($snap['procurement_refs_by_position'][$pid] ?? []);
            $ciCount = count($snap['cmdb_refs_by_position'][$pid] ?? []);
            $subCount = 0;
            foreach ($snap['subordinate_positions'][$pid] ?? [] as $subPid) {
                if (!empty($snap['positions'][$subPid]['is_active']) && count($snap['position_active_holders'][$subPid] ?? []) > 0) {
                    $subCount++;
                }
            }
            $activeRefCount = $wfCount + $bpCount + $ciCount + $subCount;

            if (!$p['is_active'] && ($activeRefCount > 0 || count($holders) > 0)) {
                $findings[] = new AccessGovernanceFindingDto(
                    code:        'position_inactive_referenced',
                    severity:    AccessGovernanceFindingSeverity::WARNING,
                    entityType:  AccessGovernanceEntityType::POSITION,
                    entityId:    $pid,
                    entityLabel: (string) $p['name'] . ' (' . (string) $p['code'] . ')',
                    title:       Translator::trans('admin.access_overview.findings.position_inactive_ref_title'),
                    detail:      Translator::trans('admin.access_overview.findings.position_inactive_ref_detail', [
                        'name'    => (string) $p['name'],
                        'refs'    => $activeRefCount,
                        'holders' => count($holders),
                    ]),
                    actionUrl:   $posBaseUrl . '/' . $pid,
                    actionLabel: Translator::trans('admin.access_overview.actions.open_position'),
                    impactUrl:   '/admin/access-overview?tab=impact&entity=position&id=' . $pid,
                );
            } elseif ($p['is_active'] && $holders === [] && $activeRefCount > 0) {
                $findings[] = new AccessGovernanceFindingDto(
                    code:        'position_vacant_referenced',
                    severity:    AccessGovernanceFindingSeverity::WARNING,
                    entityType:  AccessGovernanceEntityType::POSITION,
                    entityId:    $pid,
                    entityLabel: (string) $p['name'] . ' (' . (string) $p['code'] . ')',
                    title:       Translator::trans('admin.access_overview.findings.position_vacant_ref_title'),
                    detail:      Translator::trans('admin.access_overview.findings.position_vacant_ref_detail', [
                        'name' => (string) $p['name'],
                        'refs' => $activeRefCount,
                    ]),
                    actionUrl:   $posBaseUrl . '/' . $pid,
                    actionLabel: Translator::trans('admin.access_overview.actions.open_position'),
                    impactUrl:   '/admin/access-overview?tab=impact&entity=position&id=' . $pid,
                );
            }
        }

        // 7. & 8. Benutzerdefinierte Gruppen: Leer oder inaktiv mit aktiven Referenzen
        foreach ($snap['groups'] as $gid => $g) {
            $activeScRefs = 0;
            foreach ($snap['group_service_centers'][$gid] ?? [] as $link) {
                $cid = (int) $link['service_center_id'];
                if (isset($visibleCenterIds[$cid]) && !empty($visibleCenters[$cid]['is_active'])) {
                    $activeScRefs++;
                }
            }
            $wfRefs = count($snap['workflow_refs_by_group'][$gid]['ticket_templates'] ?? [])
                + count($snap['workflow_refs_by_group'][$gid]['change_templates'] ?? []);
            $irmRefs = count($snap['irm_targets_by_group_slug'][strtolower((string) $g['slug'])] ?? []);
            $totalActiveRefs = $activeScRefs + $wfRefs + $irmRefs;

            if (!$g['is_active'] && $totalActiveRefs > 0) {
                $findings[] = new AccessGovernanceFindingDto(
                    code:        'group_inactive_referenced',
                    severity:    AccessGovernanceFindingSeverity::WARNING,
                    entityType:  AccessGovernanceEntityType::GROUP,
                    entityId:    $gid,
                    entityLabel: (string) $g['name'],
                    title:       Translator::trans('admin.access_overview.findings.group_inactive_ref_title'),
                    detail:      Translator::trans('admin.access_overview.findings.group_inactive_ref_detail', [
                        'name' => (string) $g['name'],
                        'refs' => $totalActiveRefs,
                    ]),
                    actionUrl:   '/admin/groups',
                    actionLabel: Translator::trans('admin.access_overview.actions.open_groups'),
                    impactUrl:   '/admin/access-overview?tab=impact&entity=group&id=' . $gid,
                );
            } elseif ($g['is_active'] && (int) $g['active_member_count'] === 0 && $totalActiveRefs > 0) {
                $findings[] = new AccessGovernanceFindingDto(
                    code:        'group_empty_referenced',
                    severity:    AccessGovernanceFindingSeverity::WARNING,
                    entityType:  AccessGovernanceEntityType::GROUP,
                    entityId:    $gid,
                    entityLabel: (string) $g['name'],
                    title:       Translator::trans('admin.access_overview.findings.group_empty_ref_title'),
                    detail:      Translator::trans('admin.access_overview.findings.group_empty_ref_detail', [
                        'name' => (string) $g['name'],
                        'refs' => $totalActiveRefs,
                    ]),
                    actionUrl:   '/admin/groups',
                    actionLabel: Translator::trans('admin.access_overview.actions.open_groups'),
                    impactUrl:   '/admin/access-overview?tab=impact&entity=group&id=' . $gid,
                );
            }
        }

        // 9. & 10. LDAP-Gruppen-Mappings: 4AP-Rolle, inaktives SC oder vertrauliches SC
        foreach ($snap['ldap_mappings'] as $m) {
            $roleId = (int) $m['target_role_id'];
            $roleRow = $snap['roles'][$roleId] ?? null;
            if ($roleRow !== null && $roleRow['is_privileged_4ap']) {
                $findings[] = new AccessGovernanceFindingDto(
                    code:        'ldap_mapping_privileged_role',
                    severity:    AccessGovernanceFindingSeverity::CRITICAL,
                    entityType:  AccessGovernanceEntityType::ROLE,
                    entityId:    $roleId,
                    entityLabel: $this->resolveRoleLabel($roleRow, $roleId),
                    title:       Translator::trans('admin.access_overview.findings.ldap_privileged_role_title'),
                    detail:      Translator::trans('admin.access_overview.findings.ldap_privileged_role_detail', [
                        'ldap_group' => (string) $m['group_name'],
                        'role'       => $this->resolveRoleLabel($roleRow, $roleId),
                    ]),
                    actionUrl:   '/admin/ldap',
                    actionLabel: Translator::trans('admin.access_overview.actions.open_ldap'),
                    impactUrl:   '/admin/access-overview?tab=impact&entity=role&id=' . $roleId,
                );
            }

            $targetCid = $m['target_service_center_id'] !== null ? (int) $m['target_service_center_id'] : null;
            if ($targetCid !== null && isset($visibleCenterIds[$targetCid])) {
                $sc = $visibleCenters[$targetCid];
                if (!$sc['is_active'] || $sc['is_confidential']) {
                    $findings[] = new AccessGovernanceFindingDto(
                        code:        $sc['is_confidential'] ? 'ldap_mapping_confidential_sc' : 'ldap_mapping_inactive_sc',
                        severity:    $sc['is_confidential'] ? AccessGovernanceFindingSeverity::CRITICAL : AccessGovernanceFindingSeverity::WARNING,
                        entityType:  AccessGovernanceEntityType::SERVICE_CENTER,
                        entityId:    $targetCid,
                        entityLabel: (string) $sc['name'],
                        title:       Translator::trans($sc['is_confidential']
                            ? 'admin.access_overview.findings.ldap_confidential_sc_title'
                            : 'admin.access_overview.findings.ldap_inactive_sc_title'),
                        detail:      Translator::trans($sc['is_confidential']
                            ? 'admin.access_overview.findings.ldap_confidential_sc_detail'
                            : 'admin.access_overview.findings.ldap_inactive_sc_detail', [
                                'ldap_group' => (string) $m['group_name'],
                                'center'     => (string) $sc['name'],
                            ]),
                        actionUrl:   '/admin/ldap',
                        actionLabel: Translator::trans('admin.access_overview.actions.open_ldap'),
                        impactUrl:   '/admin/access-overview?tab=impact&entity=service_center&id=' . $targetCid,
                    );
                }
            }
        }

        // 12. Ungültige/wirkungslose aktive Stellvertreter-Regeln
        foreach ($snap['deputies'] as $d) {
            if ($d['is_active'] && !$d['is_effective']) {
                $prinUid = (int) $d['user_id'];
                $depUid = (int) $d['deputy_user_id'];
                $findings[] = new AccessGovernanceFindingDto(
                    code:        'deputy_inactive_or_ineligible',
                    severity:    AccessGovernanceFindingSeverity::WARNING,
                    entityType:  AccessGovernanceEntityType::USER,
                    entityId:    $prinUid,
                    entityLabel: $this->formatUserName($snap['users'][$prinUid] ?? null, $prinUid),
                    title:       Translator::trans('admin.access_overview.findings.deputy_ineligible_title'),
                    detail:      Translator::trans('admin.access_overview.findings.deputy_ineligible_detail', [
                        'principal' => $this->formatUserName($snap['users'][$prinUid] ?? null, $prinUid),
                        'deputy'    => $this->formatUserName($snap['users'][$depUid] ?? null, $depUid),
                    ]),
                    actionUrl:   '/admin/users/' . $prinUid . '/edit',
                    actionLabel: Translator::trans('admin.access_overview.actions.edit_user'),
                    impactUrl:   '/admin/access-overview?tab=user&user_id=' . $prinUid,
                );
            }
        }

        usort($findings, static function (AccessGovernanceFindingDto $a, AccessGovernanceFindingDto $b): int {
            $rankDiff = $a->severity->rank() <=> $b->severity->rank();
            if ($rankDiff !== 0) {
                return $rankDiff;
            }
            return strcasecmp($a->entityLabel, $b->entityLabel);
        });

        return $findings;
    }

    // =========================================================================
    // 5. Objekt-Impact-Analysen (Rolle, Gruppe, Service-Center, Stelle, Benutzer)
    // =========================================================================

    /**
     * @param array<string, mixed> $snap
     * @param array<int, array<string, mixed>> $visibleCenters
     * @param array<int, bool> $visibleCenterIds
     */
    private function buildRoleImpact(
        array $snap,
        array $visibleCenters,
        array $visibleCenterIds,
        AccessGovernanceContextDto $ctx,
        int $roleId,
    ): EntityImpactReportDto {
        $role = $snap['roles'][$roleId] ?? null;
        if ($role === null) {
            throw new NotFoundException(Translator::trans('admin.access_overview.errors.entity_not_found'));
        }

        $slug = strtolower((string) $role['slug']);
        $roleLabel = $this->resolveRoleLabel($role, $roleId);
        $baseRole = UserRole::tryFrom((string) $role['base_role']) ?? UserRole::REQUESTER;
        $perms = $snap['role_permissions'][$roleId] ?? [];
        $leadPerms = array_values(array_intersect($perms, ServiceCenterScopeService::LEAD_SCOPED_PERMISSIONS));

        $badges = [
            ['label' => $role['is_system'] ? Translator::trans('admin.access_overview.badge_system_role') : Translator::trans('admin.access_overview.badge_custom_role'), 'class' => 'badge-neutral'],
            ['label' => Translator::trans('admin.access_overview.badge_base_role', ['base' => $baseRole->label()]), 'class' => 'badge-primary'],
        ];
        if ($role['is_privileged_4ap']) {
            $badges[] = ['label' => Translator::trans('admin.access_overview.badge_4ap_privileged'), 'class' => 'badge-warning'];
        }
        if ($leadPerms !== [] || $slug === 'admin') {
            $badges[] = ['label' => Translator::trans('admin.access_overview.badge_has_lead_perms', ['count' => $slug === 'admin' ? count(ServiceCenterScopeService::LEAD_SCOPED_PERMISSIONS) : count($leadPerms)]), 'class' => 'badge-info'];
        }

        // 1. Zugewiesene Benutzer
        $userItems = [];
        $affectedScCount = 0;
        foreach ($snap['users'] as $uid => $u) {
            if ((int) $u['role_id'] !== $roleId || $u['is_anonymized']) {
                continue;
            }
            $uScs = 0;
            foreach ($visibleCenters as $cid => $sc) {
                if (isset($snap['sc_direct_users'][$cid][$uid])) {
                    $uScs++;
                }
            }
            $affectedScCount += $uScs;
            $userItems[] = [
                'label'       => $this->formatUserName($u, $uid),
                'meta'        => '@' . (string) $u['username'] . ' · ' . (string) $u['email'] . ($uScs > 0 ? ' · ' . Translator::trans('admin.access_overview.meta_sc_count', ['count' => $uScs]) : ''),
                'badge'       => $u['is_active'] ? Translator::trans('admin.common.active') : Translator::trans('admin.common.disabled'),
                'badge_class' => $u['is_active'] ? 'badge-success' : 'badge-neutral',
                'url'         => '/admin/access-overview?tab=user&user_id=' . $uid,
            ];
        }

        // 2. LDAP-Gruppen-Mappings
        $ldapItems = [];
        foreach ($snap['ldap_mappings_by_role'][$roleId] ?? [] as $m) {
            $targetCid = $m['target_service_center_id'] !== null ? (int) $m['target_service_center_id'] : null;
            $scMeta = null;
            if ($targetCid !== null && isset($visibleCenterIds[$targetCid])) {
                $scMeta = (string) $visibleCenters[$targetCid]['name'] . ' (' . (string) $m['target_member_role'] . ')';
            }
            $ldapItems[] = [
                'label'       => (string) $m['group_name'],
                'meta'        => $scMeta,
                'badge'       => $role['is_privileged_4ap'] ? Translator::trans('admin.access_overview.badge_4ap_blocked') : 'LDAP',
                'badge_class' => $role['is_privileged_4ap'] ? 'badge-danger' : 'badge-info',
                'url'         => '/admin/ldap',
            ];
        }

        // 3. Ticket-/Change-Vorlagen & Beschaffungs-Blueprints
        $workflowItems = [];
        foreach ($snap['workflow_refs_by_role'][$slug]['ticket_templates'] ?? [] as $tpl) {
            $workflowItems[] = [
                'label'       => (string) $tpl['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_ticket_template'),
                'badge'       => Translator::trans('admin.access_overview.badge_approval_step'),
                'badge_class' => 'badge-neutral',
                'url'         => '/admin/templates',
            ];
        }
        foreach ($snap['workflow_refs_by_role'][$slug]['change_templates'] ?? [] as $tpl) {
            $workflowItems[] = [
                'label'       => (string) $tpl['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_change_template'),
                'badge'       => Translator::trans('admin.access_overview.badge_approval_step'),
                'badge_class' => 'badge-neutral',
                'url'         => '/admin/change-templates',
            ];
        }
        foreach ($snap['procurement_refs_by_role'][$slug] ?? [] as $bp) {
            $workflowItems[] = [
                'label'       => (string) $bp['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_procurement_gate', ['gate' => (string) $bp['gate']]),
                'badge'       => Translator::trans('admin.access_overview.badge_procurement'),
                'badge_class' => 'badge-info',
                'url'         => '/admin/app-procurement/blueprints',
            ];
        }

        // 4. IRM ServiceAnker-Konnektor (`role:<slug>`)
        $irmItems = [];
        foreach ($snap['irm_targets_by_role_slug'][$slug] ?? [] as $ent) {
            $irmItems[] = [
                'label'       => (string) $ent['name'],
                'meta'        => (string) $ent['ci_name'] . ' · ' . (string) $ent['target'],
                'badge'       => 'IRM',
                'badge_class' => 'badge-info',
                'url'         => '/irm/entitlements',
            ];
        }

        $sections = [
            ['key' => 'users', 'title' => Translator::trans('admin.access_overview.sections.assigned_users'), 'icon' => 'users', 'count' => count($userItems), 'items' => $userItems],
            ['key' => 'workflows', 'title' => Translator::trans('admin.access_overview.sections.workflows_blueprints'), 'icon' => 'sliders', 'count' => count($workflowItems), 'items' => $workflowItems],
            ['key' => 'ldap', 'title' => Translator::trans('admin.access_overview.sections.ldap_mappings'), 'icon' => 'plug', 'count' => count($ldapItems), 'items' => $ldapItems],
            ['key' => 'irm', 'title' => Translator::trans('admin.access_overview.sections.irm_connector_targets'), 'icon' => 'shield', 'count' => count($irmItems), 'items' => $irmItems],
        ];

        $consequences = [
            Translator::trans('admin.access_overview.consequences.role_users', ['count' => count($userItems)]),
        ];
        if ($affectedScCount > 0) {
            $consequences[] = Translator::trans('admin.access_overview.consequences.role_base_role_sc', ['count' => $affectedScCount]);
        }
        if ($role['is_privileged_4ap']) {
            $consequences[] = Translator::trans('admin.access_overview.consequences.role_4ap_privileged');
        }
        if ($leadPerms !== []) {
            $consequences[] = Translator::trans('admin.access_overview.consequences.role_lead_capability_mandate');
        }
        if ($ldapItems !== []) {
            $consequences[] = Translator::trans('admin.access_overview.consequences.role_ldap_mappings', ['count' => count($ldapItems)]);
        }

        $allFindings = $this->evaluateAllFindings($snap, $visibleCenters, $visibleCenterIds, $ctx);
        $entityFindings = array_values(array_filter(
            $allFindings,
            static fn(AccessGovernanceFindingDto $f): bool => $f->entityType === AccessGovernanceEntityType::ROLE && $f->entityId === $roleId
        ));

        return new EntityImpactReportDto(
            entityType:          AccessGovernanceEntityType::ROLE,
            entityId:            $roleId,
            entityTitle:         $roleLabel,
            entitySubtitle:      (string) $role['slug'],
            isActive:            true,
            badges:              $badges,
            adminEditUrl:        '/admin/roles/' . $roleId . '/permissions',
            sections:            $sections,
            findings:            $entityFindings,
            changeConsequences:  $consequences,
            totalReferenceCount: count($userItems) + count($workflowItems) + count($ldapItems) + count($irmItems),
        );
    }

    /**
     * @param array<string, mixed> $snap
     * @param array<int, array<string, mixed>> $visibleCenters
     * @param array<int, bool> $visibleCenterIds
     */
    private function buildGroupImpact(
        array $snap,
        array $visibleCenters,
        array $visibleCenterIds,
        AccessGovernanceContextDto $ctx,
        int $groupId,
    ): EntityImpactReportDto {
        $group = $snap['groups'][$groupId] ?? null;
        if ($group === null) {
            throw new NotFoundException(Translator::trans('admin.access_overview.errors.entity_not_found'));
        }

        $slug = strtolower((string) $group['slug']);
        $badges = [
            [
                'label' => $group['is_active'] ? Translator::trans('admin.common.active') : Translator::trans('admin.common.disabled'),
                'class' => $group['is_active'] ? 'badge-success' : 'badge-neutral',
            ],
            [
                'label' => Translator::trans('admin.service_centers.members_count', ['count' => (int) $group['active_member_count']]),
                'class' => (int) $group['active_member_count'] > 0 ? 'badge-info' : 'badge-warning',
            ],
        ];

        $memberItems = [];
        foreach ($snap['group_members'][$groupId] ?? [] as $uid) {
            $u = $snap['users'][$uid] ?? null;
            if ($u === null || $u['is_anonymized']) {
                continue;
            }
            $memberItems[] = [
                'label'       => $this->formatUserName($u, $uid),
                'meta'        => $this->resolveRoleLabel($snap['roles'][(int) $u['role_id']] ?? null, (int) $u['role_id']) . ' · ' . (string) $u['email'],
                'badge'       => $u['is_active'] ? Translator::trans('admin.common.active') : Translator::trans('admin.common.disabled'),
                'badge_class' => $u['is_active'] ? 'badge-success' : 'badge-neutral',
                'url'         => '/admin/access-overview?tab=user&user_id=' . $uid,
            ];
        }

        $scItems = [];
        foreach ($snap['group_service_centers'][$groupId] ?? [] as $link) {
            $cid = (int) $link['service_center_id'];
            if (!isset($visibleCenterIds[$cid])) {
                continue;
            }
            $sc = $visibleCenters[$cid];
            $isLead = $link['member_role'] === ServiceCenterMemberRole::LEAD->value;
            $scItems[] = [
                'label'       => (string) $sc['name'],
                'meta'        => $sc['is_confidential'] ? Translator::trans('admin.service_centers.badge_confidential') : Translator::trans('admin.service_centers.badge_open'),
                'badge'       => $isLead ? ServiceCenterMemberRole::LEAD->label() : ServiceCenterMemberRole::AGENT->label(),
                'badge_class' => $isLead ? 'badge-primary' : 'badge-neutral',
                'url'         => '/admin/access-overview?tab=impact&entity=service_center&id=' . $cid,
            ];
        }

        $workflowItems = [];
        foreach ($snap['workflow_refs_by_group'][$groupId]['ticket_templates'] ?? [] as $tpl) {
            $workflowItems[] = [
                'label'       => (string) $tpl['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_ticket_template'),
                'badge'       => Translator::trans('admin.access_overview.badge_approval_step'),
                'badge_class' => 'badge-neutral',
                'url'         => '/admin/templates',
            ];
        }
        foreach ($snap['workflow_refs_by_group'][$groupId]['change_templates'] ?? [] as $tpl) {
            $workflowItems[] = [
                'label'       => (string) $tpl['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_change_template'),
                'badge'       => Translator::trans('admin.access_overview.badge_approval_step'),
                'badge_class' => 'badge-neutral',
                'url'         => '/admin/change-templates',
            ];
        }

        $irmItems = [];
        foreach ($snap['irm_targets_by_group_slug'][$slug] ?? [] as $ent) {
            $irmItems[] = [
                'label'       => (string) $ent['name'],
                'meta'        => (string) $ent['ci_name'] . ' · ' . (string) $ent['target'],
                'badge'       => 'IRM',
                'badge_class' => 'badge-info',
                'url'         => '/irm/entitlements',
            ];
        }

        $activeCollabCount = (int) ($snap['active_collab_by_group'][$groupId] ?? 0);
        if ($activeCollabCount > 0) {
            $workflowItems[] = [
                'label'       => Translator::trans('admin.access_overview.ref_active_collaborations', ['count' => $activeCollabCount]),
                'meta'        => Translator::trans('admin.access_overview.ref_ticket_collaborations_meta'),
                'badge'       => (string) $activeCollabCount,
                'badge_class' => 'badge-info',
                'url'         => '/tickets',
            ];
        }

        $sections = [
            ['key' => 'members', 'title' => Translator::trans('admin.access_overview.sections.group_members'), 'icon' => 'users', 'count' => count($memberItems), 'items' => $memberItems],
            ['key' => 'service_centers', 'title' => Translator::trans('admin.access_overview.sections.assigned_service_centers'), 'icon' => 'layers', 'count' => count($scItems), 'items' => $scItems],
            ['key' => 'workflows', 'title' => Translator::trans('admin.access_overview.sections.workflows_and_collabs'), 'icon' => 'sliders', 'count' => count($workflowItems), 'items' => $workflowItems],
            ['key' => 'irm', 'title' => Translator::trans('admin.access_overview.sections.irm_connector_targets'), 'icon' => 'shield', 'count' => count($irmItems), 'items' => $irmItems],
        ];

        $consequences = [
            Translator::trans('admin.access_overview.consequences.group_sc_inheritance', ['count' => count($scItems)]),
            Translator::trans('admin.access_overview.consequences.group_approvals', ['count' => count($workflowItems)]),
        ];
        if ($irmItems !== []) {
            $consequences[] = Translator::trans('admin.access_overview.consequences.group_irm_connector', ['count' => count($irmItems)]);
        }

        $allFindings = $this->evaluateAllFindings($snap, $visibleCenters, $visibleCenterIds, $ctx);
        $entityFindings = array_values(array_filter(
            $allFindings,
            static fn(AccessGovernanceFindingDto $f): bool => $f->entityType === AccessGovernanceEntityType::GROUP && $f->entityId === $groupId
        ));

        return new EntityImpactReportDto(
            entityType:          AccessGovernanceEntityType::GROUP,
            entityId:            $groupId,
            entityTitle:         (string) $group['name'],
            entitySubtitle:      (string) $group['slug'],
            isActive:            (bool) $group['is_active'],
            badges:              $badges,
            adminEditUrl:        '/admin/groups',
            sections:            $sections,
            findings:            $entityFindings,
            changeConsequences:  $consequences,
            totalReferenceCount: count($scItems) + count($workflowItems) + count($irmItems),
        );
    }

    /**
     * @param array<string, mixed> $snap
     * @param array<int, array<string, mixed>> $visibleCenters
     * @param array<int, bool> $visibleCenterIds
     */
    private function buildServiceCenterImpact(
        array $snap,
        array $visibleCenters,
        array $visibleCenterIds,
        AccessGovernanceContextDto $ctx,
        int $centerId,
    ): EntityImpactReportDto {
        $rawCenter = $snap['centers'][$centerId] ?? null;
        if ($rawCenter === null) {
            throw new NotFoundException(Translator::trans('admin.access_overview.errors.entity_not_found'));
        }

        // Fail-Closed Isolation vertraulicher Service-Center (SA-AUD / F-095)
        if (!isset($visibleCenterIds[$centerId])) {
            throw new AuthorizationException(Translator::trans('errors.http.403_message'), 403);
        }

        $sc = $visibleCenters[$centerId];
        $slug = strtolower((string) $sc['slug']);
        $lvl = ServiceCenterSupportLevel::tryFrom((string) $sc['support_level']) ?? ServiceCenterSupportLevel::FIRST_LEVEL;

        $badges = [
            ['label' => $lvl->shortLabel(), 'class' => $lvl->badgeClass()],
            [
                'label' => $sc['is_confidential'] ? Translator::trans('admin.service_centers.badge_confidential') : Translator::trans('admin.service_centers.badge_open'),
                'class' => $sc['is_confidential'] ? 'badge-danger' : 'badge-neutral',
            ],
            [
                'label' => $sc['is_active'] ? Translator::trans('admin.common.active') : Translator::trans('admin.service_centers.badge_decommissioned'),
                'class' => $sc['is_active'] ? 'badge-success' : 'badge-danger',
            ],
        ];

        // 1. Effektive Bearbeiter & Teamleitung (mit Provenienz)
        $memberItems = [];
        $effectiveUsers = $snap['sc_effective_users'][$centerId] ?? [];
        $effectiveLeadMap = array_fill_keys($snap['sc_effective_leads'][$centerId] ?? [], true);
        foreach ($effectiveUsers as $uid) {
            $u = $snap['users'][$uid] ?? null;
            if ($u === null || $u['is_anonymized']) {
                continue;
            }
            $directEntry = $snap['sc_direct_users'][$centerId][$uid] ?? null;
            $isLead = isset($effectiveLeadMap[$uid]);
            $viaParts = [];
            if ($directEntry !== null) {
                $viaParts[] = Translator::trans('admin.access_overview.provenance_' . (string) $directEntry['source']);
            }
            foreach ($snap['sc_custom_groups'][$centerId] ?? [] as $scg) {
                $gid = (int) $scg['custom_group_id'];
                if (!empty($snap['groups'][$gid]['is_active']) && in_array($gid, $snap['user_custom_groups'][$uid] ?? [], true)) {
                    $viaParts[] = Translator::trans('admin.access_overview.provenance_group', ['name' => (string) $snap['groups'][$gid]['name']]);
                }
            }
            $memberItems[] = [
                'label'       => $this->formatUserName($u, $uid),
                'meta'        => $this->resolveRoleLabel($snap['roles'][(int) $u['role_id']] ?? null, (int) $u['role_id']) . ' · ' . implode(', ', $viaParts),
                'badge'       => $isLead ? ServiceCenterMemberRole::LEAD->label() : ServiceCenterMemberRole::AGENT->label(),
                'badge_class' => $isLead ? 'badge-primary' : 'badge-neutral',
                'url'         => '/admin/access-overview?tab=user&user_id=' . $uid,
            ];
        }

        // 2. Zugewiesene Gruppen (Custom & LDAP) + LDAP-Mappings
        $groupItems = [];
        foreach ($snap['sc_custom_groups'][$centerId] ?? [] as $scg) {
            $gid = (int) $scg['custom_group_id'];
            $g = $snap['groups'][$gid] ?? null;
            if ($g === null) {
                continue;
            }
            $isLead = $scg['member_role'] === ServiceCenterMemberRole::LEAD->value;
            $groupItems[] = [
                'label'       => (string) $g['name'],
                'meta'        => Translator::trans('admin.service_centers.members_count', ['count' => (int) $g['active_member_count']]),
                'badge'       => $isLead ? ServiceCenterMemberRole::LEAD->label() : ServiceCenterMemberRole::AGENT->label(),
                'badge_class' => $isLead ? 'badge-primary' : 'badge-info',
                'url'         => '/admin/access-overview?tab=impact&entity=group&id=' . $gid,
            ];
        }
        foreach ($snap['sc_ldap_groups'][$centerId] ?? [] as $slg) {
            $isLead = $slg['member_role'] === ServiceCenterMemberRole::LEAD->value;
            $groupItems[] = [
                'label'       => (string) $slg['ldap_group_name'],
                'meta'        => 'LDAP',
                'badge'       => $isLead ? ServiceCenterMemberRole::LEAD->label() : ServiceCenterMemberRole::AGENT->label(),
                'badge_class' => $isLead ? 'badge-primary' : 'badge-neutral',
                'url'         => '/admin/ldap',
            ];
        }
        foreach ($snap['ldap_mappings_by_sc'][$centerId] ?? [] as $m) {
            $groupItems[] = [
                'label'       => (string) $m['group_name'],
                'meta'        => Translator::trans('admin.access_overview.ref_ldap_sync_mapping'),
                'badge'       => (string) $m['target_member_role'],
                'badge_class' => 'badge-info',
                'url'         => '/admin/ldap',
            ];
        }

        // 3. Vorlagen, Routing, Beschaffung & Kategorien
        $processItems = [];
        foreach ($snap['sc_templates'][$centerId] ?? [] as $tpl) {
            $processItems[] = [
                'label'       => (string) $tpl['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_ticket_template'),
                'badge'       => $tpl['is_active'] ? Translator::trans('admin.common.active') : Translator::trans('admin.common.disabled'),
                'badge_class' => $tpl['is_active'] ? 'badge-success' : 'badge-neutral',
                'url'         => '/admin/templates',
            ];
        }
        foreach ($snap['sc_routing_rules'][$centerId] ?? [] as $rr) {
            $processItems[] = [
                'label'       => (string) $rr['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_routing_rule'),
                'badge'       => $rr['is_active'] ? Translator::trans('admin.common.active') : Translator::trans('admin.common.disabled'),
                'badge_class' => $rr['is_active'] ? 'badge-success' : 'badge-neutral',
                'url'         => '/admin/routing',
            ];
        }
        foreach ($snap['sc_procurement_blueprints'][$centerId] ?? [] as $bp) {
            $processItems[] = [
                'label'       => (string) $bp['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_procurement_blueprint', ['role' => (string) $bp['role']]),
                'badge'       => Translator::trans('admin.access_overview.badge_procurement'),
                'badge_class' => 'badge-info',
                'url'         => '/admin/app-procurement/blueprints',
            ];
        }
        foreach ($snap['sc_categories'][$centerId] ?? [] as $cat) {
            $processItems[] = [
                'label'       => (string) $cat['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_category'),
                'badge'       => (string) $cat['scope'],
                'badge_class' => 'badge-neutral',
                'url'         => '/admin/categories',
            ];
        }

        // 4. CMDB-Routing, Mail-Profil & IRM-Konnektor
        $infraItems = [];
        if (isset($snap['sc_mail_profiles'][$centerId])) {
            $infraItems[] = [
                'label'       => Translator::trans('admin.access_overview.ref_mail_profile'),
                'meta'        => (string) ($snap['sc_mail_profiles'][$centerId]['transfer_notification_mode'] ?? 'agents'),
                'badge'       => 'Mail',
                'badge_class' => 'badge-info',
                'url'         => '/admin/mail/center-profiles/' . $centerId . '/edit',
            ];
        }
        foreach ($snap['sc_ci_routing'][$centerId] ?? [] as $ciRef) {
            $infraItems[] = [
                'label'       => (string) $ciRef['name'],
                'meta'        => (string) $ciRef['ci_number'] . ' · ' . (string) $ciRef['level_label'],
                'badge'       => 'CMDB',
                'badge_class' => 'badge-neutral',
                'url'         => '/cmdb/' . (int) $ciRef['id'],
            ];
        }
        foreach ($snap['irm_targets_by_sc_slug'][$slug] ?? [] as $ent) {
            $infraItems[] = [
                'label'       => (string) $ent['name'],
                'meta'        => (string) $ent['ci_name'] . ' · ' . (string) $ent['target'],
                'badge'       => 'IRM',
                'badge_class' => 'badge-info',
                'url'         => '/irm/entitlements',
            ];
        }

        $sections = [
            ['key' => 'members', 'title' => Translator::trans('admin.access_overview.sections.effective_staff'), 'icon' => 'users', 'count' => count($memberItems), 'items' => $memberItems],
            ['key' => 'groups', 'title' => Translator::trans('admin.access_overview.sections.groups_and_ldap'), 'icon' => 'plug', 'count' => count($groupItems), 'items' => $groupItems],
            ['key' => 'processes', 'title' => Translator::trans('admin.access_overview.sections.templates_routing_procurement'), 'icon' => 'sliders', 'count' => count($processItems), 'items' => $processItems],
            ['key' => 'infra', 'title' => Translator::trans('admin.access_overview.sections.cmdb_mail_irm'), 'icon' => 'server', 'count' => count($infraItems), 'items' => $infraItems],
        ];

        $consequences = [
            Translator::trans('admin.access_overview.consequences.sc_visibility', ['count' => count($memberItems)]),
            Translator::trans('admin.access_overview.consequences.sc_lead_governance'),
        ];
        if ($sc['is_confidential']) {
            $consequences[] = Translator::trans('admin.access_overview.consequences.sc_confidential');
        }
        if ($processItems !== [] || $infraItems !== []) {
            $consequences[] = Translator::trans('admin.access_overview.consequences.sc_downstream', ['count' => count($processItems) + count($infraItems)]);
        }

        $allFindings = $this->evaluateAllFindings($snap, $visibleCenters, $visibleCenterIds, $ctx);
        $entityFindings = array_values(array_filter(
            $allFindings,
            static fn(AccessGovernanceFindingDto $f): bool => $f->entityType === AccessGovernanceEntityType::SERVICE_CENTER && $f->entityId === $centerId
        ));

        return new EntityImpactReportDto(
            entityType:          AccessGovernanceEntityType::SERVICE_CENTER,
            entityId:            $centerId,
            entityTitle:         (string) $sc['name'],
            entitySubtitle:      (string) $sc['slug'] . ($sc['code_prefix'] !== '' ? ' · ' . (string) $sc['code_prefix'] : ''),
            isActive:            (bool) $sc['is_active'],
            badges:              $badges,
            adminEditUrl:        '/admin/service-centers',
            sections:            $sections,
            findings:            $entityFindings,
            changeConsequences:  $consequences,
            totalReferenceCount: count($groupItems) + count($processItems) + count($infraItems),
        );
    }

    /**
     * @param array<string, mixed> $snap
     * @param array<int, array<string, mixed>> $visibleCenters
     * @param array<int, bool> $visibleCenterIds
     */
    private function buildPositionImpact(
        array $snap,
        array $visibleCenters,
        array $visibleCenterIds,
        AccessGovernanceContextDto $ctx,
        int $positionId,
    ): EntityImpactReportDto {
        $pos = $snap['positions'][$positionId] ?? null;
        if ($pos === null) {
            throw new NotFoundException(Translator::trans('admin.access_overview.errors.entity_not_found'));
        }

        $posBaseUrl = $ctx->irmModuleEnabled ? '/irm/positions' : '/admin/settings/positions';
        $holders = $snap['position_active_holders'][$positionId] ?? [];

        $badges = [
            [
                'label' => $pos['is_active'] ? Translator::trans('admin.common.active') : Translator::trans('admin.common.disabled'),
                'class' => $pos['is_active'] ? 'badge-success' : 'badge-neutral',
            ],
            [
                'label' => count($holders) > 0
                    ? Translator::trans('admin.access_overview.badge_position_holders', ['count' => count($holders)])
                    : Translator::trans('admin.access_overview.badge_position_vacant'),
                'class' => count($holders) > 0 ? 'badge-info' : 'badge-warning',
            ],
        ];

        // 1. Stelleninhaber & Hierarchie
        $holderItems = [];
        foreach ($holders as $h) {
            $uid = (int) $h['user_id'];
            $u = $snap['users'][$uid] ?? null;
            $holderItems[] = [
                'label'       => $this->formatUserName($u, $uid),
                'meta'        => ($h['valid_from'] !== null ? (string) $h['valid_from'] : '–') . ' / ' . ($h['valid_until'] !== null ? (string) $h['valid_until'] : '∞'),
                'badge'       => $h['is_primary'] ? Translator::trans('admin.access_overview.badge_primary_position') : Translator::trans('admin.access_overview.badge_secondary_position'),
                'badge_class' => $h['is_primary'] ? 'badge-primary' : 'badge-neutral',
                'url'         => '/admin/access-overview?tab=user&user_id=' . $uid,
            ];
        }

        $hierarchyItems = [];
        if ($pos['supervisor_position_id'] !== null) {
            $supId = (int) $pos['supervisor_position_id'];
            $supPos = $snap['positions'][$supId] ?? null;
            if ($supPos !== null) {
                $hierarchyItems[] = [
                    'label'       => (string) $supPos['name'] . ' (' . (string) $supPos['code'] . ')',
                    'meta'        => Translator::trans('admin.access_overview.ref_supervisor_position'),
                    'badge'       => Translator::trans('admin.access_overview.badge_supervisor'),
                    'badge_class' => 'badge-primary',
                    'url'         => '/admin/access-overview?tab=impact&entity=position&id=' . $supId,
                ];
            }
        }
        foreach ($snap['subordinate_positions'][$positionId] ?? [] as $subId) {
            $subPos = $snap['positions'][$subId] ?? null;
            if ($subPos === null) {
                continue;
            }
            $subHolders = count($snap['position_active_holders'][$subId] ?? []);
            $hierarchyItems[] = [
                'label'       => (string) $subPos['name'] . ' (' . (string) $subPos['code'] . ')',
                'meta'        => Translator::trans('admin.access_overview.ref_subordinate_position', ['count' => $subHolders]),
                'badge'       => Translator::trans('admin.access_overview.badge_subordinate'),
                'badge_class' => 'badge-neutral',
                'url'         => '/admin/access-overview?tab=impact&entity=position&id=' . $subId,
            ];
        }

        // 2. Workflows & Beschaffungs-Blueprints
        $workflowItems = [];
        foreach ($snap['workflow_refs_by_position'][$positionId]['ticket_templates'] ?? [] as $tpl) {
            $workflowItems[] = [
                'label'       => (string) $tpl['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_ticket_template'),
                'badge'       => Translator::trans('admin.access_overview.badge_approval_step'),
                'badge_class' => 'badge-neutral',
                'url'         => '/admin/templates',
            ];
        }
        foreach ($snap['workflow_refs_by_position'][$positionId]['change_templates'] ?? [] as $tpl) {
            $workflowItems[] = [
                'label'       => (string) $tpl['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_change_template'),
                'badge'       => Translator::trans('admin.access_overview.badge_approval_step'),
                'badge_class' => 'badge-neutral',
                'url'         => '/admin/change-templates',
            ];
        }
        foreach ($snap['procurement_refs_by_position'][$positionId] ?? [] as $bp) {
            $workflowItems[] = [
                'label'       => (string) $bp['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_procurement_gate', ['gate' => (string) $bp['gate']]),
                'badge'       => Translator::trans('admin.access_overview.badge_procurement'),
                'badge_class' => 'badge-info',
                'url'         => '/admin/app-procurement/blueprints',
            ];
        }

        // 3. CMDB-Verantwortlichkeiten
        $cmdbItems = [];
        foreach ($snap['cmdb_refs_by_position'][$positionId] ?? [] as $ciRef) {
            $cmdbItems[] = [
                'label'       => (string) $ciRef['name'],
                'meta'        => (string) $ciRef['ci_number'] . ' · ' . (string) $ciRef['role_label'],
                'badge'       => 'CMDB',
                'badge_class' => 'badge-neutral',
                'url'         => '/cmdb/' . (int) $ciRef['id'],
            ];
        }

        // 4. IRM-Sollkonzept (inkl. Hervorhebung von ServiceAnker-Konnektor-Rückkopplung!)
        $sollItems = [];
        $hasInternalFeedback = false;
        foreach ($snap['position_entitlements'][$positionId] ?? [] as $entId) {
            $ent = $snap['irm_entitlements'][$entId] ?? null;
            if ($ent === null) {
                continue;
            }
            $isInternal = $ent['provisioning_type'] === 'internal_serviceanker';
            if ($isInternal) {
                $hasInternalFeedback = true;
            }
            $sollItems[] = [
                'label'       => (string) $ent['name'],
                'meta'        => (string) $ent['ci_name'] . ($isInternal ? ' · ' . (string) $ent['provisioning_target'] : ''),
                'badge'       => $isInternal ? Translator::trans('admin.access_overview.badge_sa_connector') : (string) $ent['provisioning_type'],
                'badge_class' => $isInternal ? 'badge-warning' : 'badge-neutral',
                'url'         => $posBaseUrl . '/' . $positionId,
            ];
        }

        $sections = [
            ['key' => 'holders', 'title' => Translator::trans('admin.access_overview.sections.position_holders'), 'icon' => 'users', 'count' => count($holderItems), 'items' => $holderItems],
            ['key' => 'hierarchy', 'title' => Translator::trans('admin.access_overview.sections.position_hierarchy'), 'icon' => 'layers', 'count' => count($hierarchyItems), 'items' => $hierarchyItems],
            ['key' => 'workflows', 'title' => Translator::trans('admin.access_overview.sections.workflows_blueprints'), 'icon' => 'sliders', 'count' => count($workflowItems), 'items' => $workflowItems],
            ['key' => 'cmdb', 'title' => Translator::trans('admin.access_overview.sections.cmdb_responsibilities'), 'icon' => 'server', 'count' => count($cmdbItems), 'items' => $cmdbItems],
            ['key' => 'irm_soll', 'title' => Translator::trans('admin.access_overview.sections.irm_soll_entitlements'), 'icon' => 'shield', 'count' => count($sollItems), 'items' => $sollItems],
        ];

        $consequences = [
            Translator::trans('admin.access_overview.consequences.position_approvals_cmdb', [
                'workflows' => count($workflowItems),
                'cmdb'      => count($cmdbItems),
            ]),
        ];
        if (!empty($snap['subordinate_positions'][$positionId])) {
            $consequences[] = Translator::trans('admin.access_overview.consequences.position_supervisor_chain', [
                'count' => count($snap['subordinate_positions'][$positionId]),
            ]);
        }
        if ($sollItems !== []) {
            $consequences[] = Translator::trans('admin.access_overview.consequences.position_jml_delta', ['count' => count($sollItems)]);
        }
        if ($hasInternalFeedback) {
            $consequences[] = Translator::trans('admin.access_overview.consequences.position_sa_feedback');
        }

        $allFindings = $this->evaluateAllFindings($snap, $visibleCenters, $visibleCenterIds, $ctx);
        $entityFindings = array_values(array_filter(
            $allFindings,
            static fn(AccessGovernanceFindingDto $f): bool => $f->entityType === AccessGovernanceEntityType::POSITION && $f->entityId === $positionId
        ));

        return new EntityImpactReportDto(
            entityType:          AccessGovernanceEntityType::POSITION,
            entityId:            $positionId,
            entityTitle:         (string) $pos['name'],
            entitySubtitle:      (string) $pos['code'] . ($pos['department'] !== null && $pos['department'] !== '' ? ' · ' . (string) $pos['department'] : ''),
            isActive:            (bool) $pos['is_active'],
            badges:              $badges,
            adminEditUrl:        $posBaseUrl . '/' . $positionId,
            sections:            $sections,
            findings:            $entityFindings,
            changeConsequences:  $consequences,
            totalReferenceCount: count($hierarchyItems) + count($workflowItems) + count($cmdbItems) + count($sollItems),
        );
    }

    private function buildUserImpactSummary(AccessGovernanceContextDto $ctx, int $userId): EntityImpactReportDto
    {
        $profile = $this->inspectUser($ctx, $userId);
        $badges = [
            ['label' => $profile->roleDisplayName, 'class' => 'badge-primary'],
            [
                'label' => $profile->user->isActive ? Translator::trans('admin.common.active') : Translator::trans('admin.common.disabled'),
                'class' => $profile->user->isActive ? 'badge-success' : 'badge-danger',
            ],
        ];
        if ($profile->isRolePrivileged4ap) {
            $badges[] = ['label' => Translator::trans('admin.access_overview.badge_4ap_privileged'), 'class' => 'badge-warning'];
        }

        $scItems = array_map(static fn(array $sc): array => [
            'label'       => $sc['name'],
            'meta'        => implode(' · ', $sc['sources']),
            'badge'       => $sc['effective_role'] === ServiceCenterMemberRole::LEAD->value ? ServiceCenterMemberRole::LEAD->label() : ServiceCenterMemberRole::AGENT->label(),
            'badge_class' => $sc['effective_role'] === ServiceCenterMemberRole::LEAD->value ? 'badge-primary' : 'badge-neutral',
            'url'         => '/admin/access-overview?tab=impact&entity=service_center&id=' . $sc['id'],
        ], $profile->serviceCenters);

        $groupItems = array_map(static fn(array $g): array => [
            'label'       => $g['name'],
            'meta'        => $g['slug'],
            'badge'       => $g['is_active'] ? Translator::trans('admin.common.active') : Translator::trans('admin.common.disabled'),
            'badge_class' => $g['is_active'] ? 'badge-info' : 'badge-neutral',
            'url'         => '/admin/access-overview?tab=impact&entity=group&id=' . $g['id'],
        ], $profile->customGroups);

        $posItems = array_map(static fn(array $p): array => [
            'label'       => $p['name'] . ' (' . $p['code'] . ')',
            'meta'        => $p['department'],
            'badge'       => $p['is_primary'] ? Translator::trans('admin.access_overview.badge_primary_position') : Translator::trans('admin.access_overview.badge_secondary_position'),
            'badge_class' => $p['is_primary'] ? 'badge-primary' : 'badge-neutral',
            'url'         => '/admin/access-overview?tab=impact&entity=position&id=' . $p['id'],
        ], $profile->positions);

        $sections = array_merge([
            ['key' => 'service_centers', 'title' => Translator::trans('admin.access_overview.sections.assigned_service_centers'), 'icon' => 'layers', 'count' => count($scItems), 'items' => $scItems],
            ['key' => 'groups', 'title' => Translator::trans('admin.access_overview.sections.custom_groups'), 'icon' => 'users', 'count' => count($groupItems), 'items' => $groupItems],
            ['key' => 'positions', 'title' => Translator::trans('admin.access_overview.sections.org_positions'), 'icon' => 'git-branch', 'count' => count($posItems), 'items' => $posItems],
        ], $profile->responsibilities);

        $totalRefs = count($scItems) + count($groupItems) + count($posItems);
        foreach ($profile->responsibilities as $r) {
            $totalRefs += $r['count'];
        }

        return new EntityImpactReportDto(
            entityType:          AccessGovernanceEntityType::USER,
            entityId:            $userId,
            entityTitle:         $profile->user->fullName(),
            entitySubtitle:      '@' . $profile->user->username . ' · ' . $profile->user->email,
            isActive:            $profile->user->isActive,
            badges:              $badges,
            adminEditUrl:        '/admin/users/' . $userId . '/edit',
            sections:            $sections,
            findings:            $profile->findings,
            changeConsequences:  [
                Translator::trans('admin.access_overview.consequences.user_deactivation', [
                    'scs'       => count($scItems),
                    'positions' => count($posItems),
                    'deputies'  => count($profile->principalsRepresentedByUser),
                ]),
            ],
            totalReferenceCount: $totalRefs,
        );
    }

    /**
     * @param array<string, mixed> $snap
     * @return list<array{
     *     key: string,
     *     title: string,
     *     icon: string,
     *     count: int,
     *     items: list<array{label: string, meta: ?string, badge: ?string, badge_class: ?string, url: ?string}>
     * }>
     */
    private function buildUserResponsibilities(array $snap, int $userId, AccessGovernanceContextDto $ctx): array
    {
        $cmdbItems = [];
        if ($ctx->cmdbModuleEnabled) {
            foreach ($snap['cmdb_refs_by_user'][$userId] ?? [] as $ciRef) {
                $cmdbItems[] = [
                    'label'       => (string) $ciRef['name'],
                    'meta'        => (string) $ciRef['ci_number'] . ' · ' . (string) $ciRef['role_label'],
                    'badge'       => 'CMDB',
                    'badge_class' => 'badge-neutral',
                    'url'         => '/cmdb/' . (int) $ciRef['id'],
                ];
            }
        }

        $workflowItems = [];
        foreach ($snap['workflow_refs_by_user'][$userId]['ticket_templates'] ?? [] as $tpl) {
            $workflowItems[] = [
                'label'       => (string) $tpl['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_ticket_template'),
                'badge'       => Translator::trans('admin.access_overview.badge_approval_step'),
                'badge_class' => 'badge-neutral',
                'url'         => '/admin/templates',
            ];
        }
        foreach ($snap['workflow_refs_by_user'][$userId]['change_templates'] ?? [] as $tpl) {
            $workflowItems[] = [
                'label'       => (string) $tpl['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_change_template'),
                'badge'       => Translator::trans('admin.access_overview.badge_approval_step'),
                'badge_class' => 'badge-neutral',
                'url'         => '/admin/change-templates',
            ];
        }
        foreach ($snap['procurement_refs_by_user'][$userId] ?? [] as $bp) {
            $workflowItems[] = [
                'label'       => (string) $bp['name'],
                'meta'        => Translator::trans('admin.access_overview.ref_procurement_gate', ['gate' => (string) $bp['gate']]),
                'badge'       => Translator::trans('admin.access_overview.badge_procurement'),
                'badge_class' => 'badge-info',
                'url'         => '/admin/app-procurement/blueprints',
            ];
        }

        $sections = [];
        if ($cmdbItems !== []) {
            $sections[] = [
                'key'   => 'cmdb',
                'title' => Translator::trans('admin.access_overview.sections.cmdb_responsibilities'),
                'icon'  => 'server',
                'count' => count($cmdbItems),
                'items' => $cmdbItems,
            ];
        }
        if ($workflowItems !== []) {
            $sections[] = [
                'key'   => 'workflows',
                'title' => Translator::trans('admin.access_overview.sections.direct_workflow_refs'),
                'icon'  => 'sliders',
                'count' => count($workflowItems),
                'items' => $workflowItems,
            ];
        }

        return $sections;
    }

    // =========================================================================
    // 6. Gebündeltes Multi-DBMS Snapshot-Loading (keine N+1-Queries)
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    private function loadSnapshot(): array
    {
        if ($this->snapshotCache !== null) {
            return $this->snapshotCache;
        }

        $now = $this->clock->now();
        $todayYmd = $now->format('Y-m-d');
        $nowUtcStr = $now->format('Y-m-d H:i:s');

        // 1. Rollen & 4AP-Berechtigungen
        $dualControlSlugs = [];
        foreach ($this->safeQuery("SELECT slug FROM permissions WHERE requires_dual_control = 1") as $row) {
            $dualControlSlugs[(string) $row['slug']] = true;
        }

        $rolePermissions = [];
        foreach ($this->safeQuery("SELECT rp.role_id, p.slug FROM role_permissions rp INNER JOIN permissions p ON p.id = rp.permission_id") as $row) {
            $rolePermissions[(int) $row['role_id']][] = (string) $row['slug'];
        }

        $roles = [];
        foreach ($this->safeQuery("SELECT id, slug, name, description, base_role, is_system FROM roles ORDER BY is_system DESC, name ASC") as $row) {
            $rid = (int) $row['id'];
            $slug = strtolower((string) $row['slug']);
            $base = strtolower((string) $row['base_role']);
            $perms = $rolePermissions[$rid] ?? [];
            $hasDcPerm = false;
            foreach ($perms as $ps) {
                if (isset($dualControlSlugs[$ps])) {
                    $hasDcPerm = true;
                    break;
                }
            }
            $isPriv = $slug === 'admin' || $slug === 'revisor' || $base === 'admin' || $base === 'revisor' || $hasDcPerm;
            $roles[$rid] = [
                'id'                => $rid,
                'slug'              => $slug,
                'name'              => (string) $row['name'],
                'description'       => $row['description'] !== null ? (string) $row['description'] : null,
                'base_role'         => $base,
                'is_system'         => !empty($row['is_system']),
                'is_privileged_4ap' => $isPriv,
            ];
        }

        // 2. Benutzer
        $users = [];
        $userRows = $this->safeQuery("
            SELECT u.id, u.username, u.email, u.first_name, u.last_name, u.department, u.role_id,
                   u.is_active, u.is_anonymized, u.auth_source,
                   r.slug AS role_slug, r.base_role AS base_role
            FROM users u
            LEFT JOIN roles r ON r.id = u.role_id
            ORDER BY u.last_name ASC, u.first_name ASC
        ");
        foreach ($userRows as $row) {
            $uid = (int) $row['id'];
            $users[$uid] = [
                'id'            => $uid,
                'username'      => (string) ($row['username'] ?? ''),
                'email'         => (string) ($row['email'] ?? ''),
                'first_name'    => (string) ($row['first_name'] ?? ''),
                'last_name'     => (string) ($row['last_name'] ?? ''),
                'department'    => $row['department'] !== null ? (string) $row['department'] : null,
                'role_id'       => (int) ($row['role_id'] ?? 0),
                'role_slug'     => strtolower((string) ($row['role_slug'] ?? 'requester')),
                'base_role'     => strtolower((string) ($row['base_role'] ?? 'requester')),
                'is_active'     => !empty($row['is_active']),
                'is_anonymized' => !empty($row['is_anonymized']),
                'auth_source'   => strtolower((string) ($row['auth_source'] ?? 'local')),
            ];
        }

        // 3. Offene 4AP-Anträge
        $pendingDcTotal = 0;
        $pendingDcByTargetUser = [];
        foreach ($this->safeQuery("SELECT target_user_id FROM permission_grant_requests WHERE status = 'pending'") as $row) {
            $pendingDcTotal++;
            if (isset($row['target_user_id']) && $row['target_user_id'] !== null) {
                $tUid = (int) $row['target_user_id'];
                $pendingDcByTargetUser[$tUid] = ($pendingDcByTargetUser[$tUid] ?? 0) + 1;
            }
        }

        // 4. Benutzerdefinierte Gruppen & Mitglieder
        $groups = [];
        foreach ($this->safeQuery("SELECT id, slug, name, description, is_active FROM custom_groups ORDER BY name ASC") as $row) {
            $gid = (int) $row['id'];
            $groups[$gid] = [
                'id'                  => $gid,
                'slug'                => (string) $row['slug'],
                'name'                => (string) $row['name'],
                'description'         => $row['description'] !== null ? (string) $row['description'] : null,
                'is_active'           => !empty($row['is_active']),
                'active_member_count' => 0,
            ];
        }

        $groupMembers = [];
        $userCustomGroups = [];
        foreach ($this->safeQuery("SELECT group_id, user_id FROM custom_group_members ORDER BY group_id ASC, user_id ASC") as $row) {
            $gid = (int) $row['group_id'];
            $uid = (int) $row['user_id'];
            $groupMembers[$gid][] = $uid;
            $userCustomGroups[$uid][] = $gid;
            if (isset($groups[$gid], $users[$uid]) && $users[$uid]['is_active'] && !$users[$uid]['is_anonymized']) {
                $groups[$gid]['active_member_count']++;
            }
        }

        // 5. Service-Center, direkte Mitgliedschaften (inkl. member_role & source) & Gruppenzuweisungen
        $centers = [];
        $centerRows = $this->safeQueryWithFallback(
            "SELECT id, slug, name, code_prefix, support_level, is_confidential, is_active FROM service_centers ORDER BY is_active DESC, id ASC",
            "SELECT id, slug, name, code_prefix, is_confidential, is_active FROM service_centers ORDER BY is_active DESC, id ASC"
        );
        foreach ($centerRows as $row) {
            $cid = (int) $row['id'];
            $centers[$cid] = [
                'id'              => $cid,
                'slug'            => (string) $row['slug'],
                'name'            => (string) $row['name'],
                'code_prefix'     => (string) ($row['code_prefix'] ?? ''),
                'support_level'   => (string) ($row['support_level'] ?? ServiceCenterSupportLevel::FIRST_LEVEL->value),
                'is_confidential' => !empty($row['is_confidential']),
                'is_active'       => !empty($row['is_active']),
            ];
        }

        $scDirectUsers = [];
        $scUserRows = $this->safeQueryWithFallback(
            "SELECT service_center_id, user_id, member_role, source FROM service_center_users",
            "SELECT service_center_id, user_id, member_role FROM service_center_users",
            "SELECT service_center_id, user_id FROM service_center_users"
        );
        foreach ($scUserRows as $row) {
            $cid = (int) $row['service_center_id'];
            $uid = (int) $row['user_id'];
            $scDirectUsers[$cid][$uid] = [
                'member_role' => strtolower((string) ($row['member_role'] ?? 'agent')),
                'source'      => strtolower((string) ($row['source'] ?? 'manual')),
            ];
        }

        $scCustomGroups = [];
        $scLdapGroups = [];
        $groupServiceCenters = [];
        $scGroupRows = $this->safeQueryWithFallback(
            "SELECT service_center_id, group_type, custom_group_id, ldap_group_name, member_role FROM service_center_groups",
            "SELECT service_center_id, group_type, custom_group_id, ldap_group_name FROM service_center_groups"
        );
        foreach ($scGroupRows as $row) {
            $cid = (int) $row['service_center_id'];
            $gType = strtolower((string) ($row['group_type'] ?? ''));
            $mRole = strtolower((string) ($row['member_role'] ?? 'agent'));
            if ($gType === 'custom' && isset($row['custom_group_id']) && $row['custom_group_id'] !== null) {
                $gid = (int) $row['custom_group_id'];
                $scCustomGroups[$cid][] = ['custom_group_id' => $gid, 'member_role' => $mRole];
                $groupServiceCenters[$gid][] = ['service_center_id' => $cid, 'member_role' => $mRole];
            } elseif ($gType === 'ldap' && !empty($row['ldap_group_name'])) {
                $scLdapGroups[$cid][] = ['ldap_group_name' => (string) $row['ldap_group_name'], 'member_role' => $mRole];
            }
        }

        // Effektive SC-Benutzer und SC-Teamleads berechnen (aktive Benutzer aus direct + active custom groups)
        $scEffectiveUsers = [];
        $scEffectiveLeads = [];
        foreach ($centers as $cid => $_sc) {
            $effSet = [];
            $leadSet = [];
            foreach ($scDirectUsers[$cid] ?? [] as $uid => $entry) {
                if (isset($users[$uid]) && $users[$uid]['is_active'] && !$users[$uid]['is_anonymized']) {
                    $effSet[$uid] = true;
                    if ($entry['member_role'] === ServiceCenterMemberRole::LEAD->value) {
                        $leadSet[$uid] = true;
                    }
                }
            }
            foreach ($scCustomGroups[$cid] ?? [] as $scg) {
                $gid = (int) $scg['custom_group_id'];
                if (empty($groups[$gid]['is_active'])) {
                    continue;
                }
                foreach ($groupMembers[$gid] ?? [] as $uid) {
                    if (isset($users[$uid]) && $users[$uid]['is_active'] && !$users[$uid]['is_anonymized']) {
                        $effSet[$uid] = true;
                        if ($scg['member_role'] === ServiceCenterMemberRole::LEAD->value) {
                            $leadSet[$uid] = true;
                        }
                    }
                }
            }
            $scEffectiveUsers[$cid] = array_keys($effSet);
            $scEffectiveLeads[$cid] = array_keys($leadSet);
        }

        // 6. LDAP-Gruppen-Mappings
        $ldapMappings = [];
        $ldapByRole = [];
        $ldapBySc = [];
        $ldapRows = $this->safeQueryWithFallback(
            "SELECT id, group_name, target_role_id, target_service_center_id, target_member_role, priority FROM ldap_group_mappings ORDER BY priority ASC, group_name ASC",
            "SELECT id, group_name, target_role_id, target_service_center_id, priority FROM ldap_group_mappings ORDER BY priority ASC, group_name ASC"
        );
        foreach ($ldapRows as $row) {
            $entry = [
                'id'                       => (int) $row['id'],
                'group_name'               => (string) $row['group_name'],
                'target_role_id'           => (int) $row['target_role_id'],
                'target_service_center_id' => isset($row['target_service_center_id']) && $row['target_service_center_id'] !== null ? (int) $row['target_service_center_id'] : null,
                'target_member_role'       => strtolower((string) ($row['target_member_role'] ?? 'agent')),
                'priority'                 => (int) ($row['priority'] ?? 100),
            ];
            $ldapMappings[] = $entry;
            $ldapByRole[$entry['target_role_id']][] = $entry;
            if ($entry['target_service_center_id'] !== null) {
                $ldapBySc[$entry['target_service_center_id']][] = $entry;
            }
        }

        // 7. Organisatorische Stellen, Besetzungen & IRM-Sollkonzepte
        $positions = [];
        $subordinatePositions = [];
        foreach ($this->safeQuery("SELECT id, name, code, department, supervisor_position_id, is_active FROM org_positions ORDER BY name ASC") as $row) {
            $pid = (int) $row['id'];
            $supId = isset($row['supervisor_position_id']) && $row['supervisor_position_id'] !== null ? (int) $row['supervisor_position_id'] : null;
            $positions[$pid] = [
                'id'                     => $pid,
                'name'                   => (string) $row['name'],
                'code'                   => (string) $row['code'],
                'department'             => $row['department'] !== null ? (string) $row['department'] : null,
                'supervisor_position_id' => $supId,
                'is_active'              => !empty($row['is_active']),
            ];
            if ($supId !== null && $supId > 0) {
                $subordinatePositions[$supId][] = $pid;
            }
        }

        $positionActiveHolders = [];
        $userActivePositions = [];
        foreach ($this->safeQuery("SELECT user_id, position_id, is_primary, valid_from, valid_until FROM user_positions ORDER BY is_primary DESC, id ASC") as $row) {
            $uid = (int) $row['user_id'];
            $pid = (int) $row['position_id'];
            $validFrom = isset($row['valid_from']) && $row['valid_from'] !== null && (string) $row['valid_from'] !== '' ? substr((string) $row['valid_from'], 0, 10) : null;
            $validUntil = isset($row['valid_until']) && $row['valid_until'] !== null && (string) $row['valid_until'] !== '' ? substr((string) $row['valid_until'], 0, 10) : null;
            if ($validFrom !== null && $validFrom > $todayYmd) {
                continue;
            }
            if ($validUntil !== null && $validUntil < $todayYmd) {
                continue;
            }
            if (!isset($users[$uid]) || !$users[$uid]['is_active'] || $users[$uid]['is_anonymized']) {
                continue;
            }
            $entry = [
                'user_id'     => $uid,
                'position_id' => $pid,
                'is_primary'  => !empty($row['is_primary']),
                'valid_from'  => $validFrom,
                'valid_until' => $validUntil,
            ];
            $positionActiveHolders[$pid][] = $entry;
            $userActivePositions[$uid][] = $entry;
        }

        // IRM Entitlements, Stellen-Sollkonzepte & interner ServiceAnker-Konnektor
        $irmEntitlements = [];
        $irmTargetsByRole = [];
        $irmTargetsBySc = [];
        $irmTargetsByGroup = [];
        $entRows = $this->safeQuery("
            SELECT e.id, e.ci_id, e.name, e.identifier, e.provisioning_type, e.provisioning_target, e.is_active,
                   ci.name AS ci_name
            FROM irm_entitlements e
            LEFT JOIN configuration_items ci ON ci.id = e.ci_id
        ");
        foreach ($entRows as $row) {
            $eid = (int) $row['id'];
            $pType = strtolower((string) ($row['provisioning_type'] ?? 'manual_ticket'));
            $pTarget = trim((string) ($row['provisioning_target'] ?? $row['identifier'] ?? ''));
            $ciName = (string) ($row['ci_name'] ?? ('CI #' . (int) ($row['ci_id'] ?? 0)));
            $irmEntitlements[$eid] = [
                'id'                  => $eid,
                'ci_id'               => (int) ($row['ci_id'] ?? 0),
                'ci_name'             => $ciName,
                'name'                => (string) $row['name'],
                'identifier'          => (string) ($row['identifier'] ?? ''),
                'provisioning_type'   => $pType,
                'provisioning_target' => $pTarget,
                'is_active'           => !empty($row['is_active']),
            ];

            if ($pType === 'internal_serviceanker' && !empty($row['is_active']) && $pTarget !== '') {
                $targetLower = strtolower($pTarget);
                if (str_starts_with($targetLower, 'role:')) {
                    $slug = substr($targetLower, 5);
                    $irmTargetsByRole[$slug][] = ['id' => $eid, 'name' => (string) $row['name'], 'ci_name' => $ciName, 'target' => $pTarget];
                } elseif (str_starts_with($targetLower, 'group:')) {
                    $slug = substr($targetLower, 6);
                    $irmTargetsByGroup[$slug][] = ['id' => $eid, 'name' => (string) $row['name'], 'ci_name' => $ciName, 'target' => $pTarget];
                } elseif (str_starts_with($targetLower, 'service_center:')) {
                    $parts = explode(':', substr($targetLower, 15));
                    $slug = $parts[0] ?? '';
                    if ($slug !== '') {
                        $irmTargetsBySc[$slug][] = ['id' => $eid, 'name' => (string) $row['name'], 'ci_name' => $ciName, 'target' => $pTarget];
                    }
                }
            }
        }

        $positionEntitlements = [];
        foreach ($this->safeQuery("SELECT position_id, entitlement_id FROM position_entitlements") as $row) {
            $positionEntitlements[(int) $row['position_id']][] = (int) $row['entitlement_id'];
        }

        $internalConnectorActive = false;
        foreach ($this->safeQuery("SELECT is_active FROM irm_provisioning_connectors WHERE connector_type = 'internal_serviceanker'") as $row) {
            if (!empty($row['is_active'])) {
                $internalConnectorActive = true;
            }
        }

        // 8. Stellvertreter (user_deputies)
        $deputies = [];
        foreach ($this->safeQuery("SELECT id, user_id, deputy_user_id, valid_from, valid_until, is_active, reason FROM user_deputies") as $row) {
            $prinUid = (int) $row['user_id'];
            $depUid = (int) $row['deputy_user_id'];
            $isActive = !empty($row['is_active']);
            $vf = isset($row['valid_from']) && $row['valid_from'] !== null && (string) $row['valid_from'] !== '' ? (string) $row['valid_from'] : null;
            $vu = isset($row['valid_until']) && $row['valid_until'] !== null && (string) $row['valid_until'] !== '' ? (string) $row['valid_until'] : null;

            $withinDate = ($vf === null || $vf <= $nowUtcStr) && ($vu === null || $vu >= $nowUtcStr);
            $prinU = $users[$prinUid] ?? null;
            $depU = $users[$depUid] ?? null;
            $usersValid = $prinU !== null && $depU !== null
                && $prinU['is_active'] && !$prinU['is_anonymized']
                && $depU['is_active'] && !$depU['is_anonymized']
                && $depU['base_role'] !== 'revisor' && $depU['role_slug'] !== 'revisor'
                && ($depU['base_role'] !== 'requester' || $prinU['base_role'] === 'requester');

            $deputies[] = [
                'id'             => (int) $row['id'],
                'user_id'        => $prinUid,
                'deputy_user_id' => $depUid,
                'valid_from'     => $vf,
                'valid_until'    => $vu,
                'is_active'      => $isActive,
                'is_effective'   => $isActive && $withinDate && $usersValid,
                'reason'         => $row['reason'] !== null ? (string) $row['reason'] : null,
            ];
        }

        // 9. Workflows (Ticket-Vorlagen & Change-Vorlagen) in PHP parsen (Multi-DBMS-portabel!)
        $wfByRole = [];
        $wfByGroup = [];
        $wfByPosition = [];
        $wfByUser = [];
        $scTemplates = [];

        foreach ($this->safeQuery("SELECT id, name, is_active, default_service_center_id, workflow_definition FROM service_catalog_items") as $row) {
            $tid = (int) $row['id'];
            $tName = (string) $row['name'];
            $tActive = !empty($row['is_active']);
            if (isset($row['default_service_center_id']) && $row['default_service_center_id'] !== null) {
                $scTemplates[(int) $row['default_service_center_id']][] = ['id' => $tid, 'name' => $tName, 'is_active' => $tActive];
            }
            if ($tActive && !empty($row['workflow_definition'])) {
                $this->indexWorkflowJson((string) $row['workflow_definition'], 'ticket_templates', $tid, $tName, $wfByRole, $wfByGroup, $wfByPosition, $wfByUser);
            }
        }

        foreach ($this->safeQuery("SELECT id, name, is_active, workflow_definition FROM change_templates") as $row) {
            $tid = (int) $row['id'];
            $tName = (string) $row['name'];
            if (!empty($row['is_active']) && !empty($row['workflow_definition'])) {
                $this->indexWorkflowJson((string) $row['workflow_definition'], 'change_templates', $tid, $tName, $wfByRole, $wfByGroup, $wfByPosition, $wfByUser);
            }
        }

        // 10. Beschaffungs-Blueprints (in PHP parsen)
        $procByRole = [];
        $procByPosition = [];
        $procByUser = [];
        $scBlueprints = [];
        $bpRows = $this->safeQueryWithFallback(
            "SELECT id, name, is_active, default_service_center_id, allowed_service_center_ids_json, stages_definition_json FROM app_procurement_blueprints",
            "SELECT id, name, is_active, default_service_center_id, stages_definition_json FROM app_procurement_blueprints"
        );
        foreach ($bpRows as $row) {
            if (empty($row['is_active'])) {
                continue;
            }
            $bpid = (int) $row['id'];
            $bpName = (string) $row['name'];
            if (isset($row['default_service_center_id']) && $row['default_service_center_id'] !== null) {
                $scBlueprints[(int) $row['default_service_center_id']][] = [
                    'id'   => $bpid,
                    'name' => $bpName,
                    'role' => Translator::trans('admin.access_overview.bp_role_lead'),
                ];
            }
            if (!empty($row['allowed_service_center_ids_json'])) {
                $allowedIds = json_decode((string) $row['allowed_service_center_ids_json'], true);
                if (is_array($allowedIds)) {
                    foreach ($allowedIds as $aCid) {
                        $aCidInt = (int) $aCid;
                        if ($aCidInt > 0 && $aCidInt !== (int) ($row['default_service_center_id'] ?? 0)) {
                            $scBlueprints[$aCidInt][] = [
                                'id'   => $bpid,
                                'name' => $bpName,
                                'role' => Translator::trans('admin.access_overview.bp_role_allowed'),
                            ];
                        }
                    }
                }
            }
            if (!empty($row['stages_definition_json'])) {
                $stages = json_decode((string) $row['stages_definition_json'], true);
                if (is_array($stages)) {
                    foreach ($stages as $stage) {
                        if (!is_array($stage) || !isset($stage['gates']) || !is_array($stage['gates'])) {
                            continue;
                        }
                        foreach ($stage['gates'] as $gate) {
                            if (!is_array($gate)) {
                                continue;
                            }
                            $gTitle = (string) ($gate['title'] ?? $gate['key'] ?? 'Gate');
                            $aType = strtolower((string) ($gate['assignee_type'] ?? ''));
                            $aVal = trim((string) ($gate['assignee_value'] ?? ''));
                            if ($aType === 'role' && $aVal !== '') {
                                $procByRole[strtolower($aVal)][] = ['id' => $bpid, 'name' => $bpName, 'gate' => $gTitle];
                            } elseif ($aType === 'position' && is_numeric($aVal) && (int) $aVal > 0) {
                                $procByPosition[(int) $aVal][] = ['id' => $bpid, 'name' => $bpName, 'gate' => $gTitle];
                            } elseif ($aType === 'user' && is_numeric($aVal) && (int) $aVal > 0) {
                                $procByUser[(int) $aVal][] = ['id' => $bpid, 'name' => $bpName, 'gate' => $gTitle];
                            } elseif (in_array($aType, ['service_center', 'service_center_lead'], true) && is_numeric($aVal) && (int) $aVal > 0) {
                                $scBlueprints[(int) $aVal][] = ['id' => $bpid, 'name' => $bpName, 'role' => $gTitle];
                            }
                        }
                    }
                }
            }
        }

        // 11. Routing-Regeln, Kategorien, Mail-Profile, aktive Kollaborationen
        $scRoutingRules = [];
        foreach ($this->safeQuery("SELECT id, name, target_service_center_id, is_active FROM routing_rules WHERE target_service_center_id IS NOT NULL") as $row) {
            $scRoutingRules[(int) $row['target_service_center_id']][] = [
                'id'        => (int) $row['id'],
                'name'      => (string) $row['name'],
                'is_active' => !empty($row['is_active']),
            ];
        }

        $scCategories = [];
        foreach ($this->safeQuery("SELECT csc.service_center_id, c.id, c.name, c.scope FROM category_service_centers csc INNER JOIN categories c ON c.id = csc.category_id WHERE c.is_active = 1") as $row) {
            $scCategories[(int) $row['service_center_id']][] = [
                'id'    => (int) $row['id'],
                'name'  => (string) $row['name'],
                'scope' => (string) ($row['scope'] ?? 'ticket'),
            ];
        }

        $scMailProfiles = [];
        foreach ($this->safeQueryWithFallback(
            "SELECT service_center_id, transfer_notification_mode FROM mail_center_profiles",
            "SELECT service_center_id FROM mail_center_profiles"
        ) as $row) {
            $scMailProfiles[(int) $row['service_center_id']] = [
                'transfer_notification_mode' => (string) ($row['transfer_notification_mode'] ?? 'agents'),
            ];
        }

        $activeCollabByGroup = [];
        foreach ($this->safeQuery("SELECT target_custom_group_id, COUNT(*) AS cnt FROM ticket_collaborations WHERE target_type = 'custom_group' AND target_custom_group_id IS NOT NULL AND status IN ('open', 'in_progress') GROUP BY target_custom_group_id") as $row) {
            $activeCollabByGroup[(int) $row['target_custom_group_id']] = (int) $row['cnt'];
        }

        // 12. CMDB-Verantwortlichkeiten (Stellen, Benutzer & SC 1st-/2nd-Level-Routing)
        $cmdbByPosition = [];
        $cmdbByUser = [];
        $scCiRouting = [];
        $ciRows = $this->safeQueryWithFallback(
            "SELECT id, ci_number, name, status, owner_id, business_owner_id, access_manager_id, business_owner_position_id, technical_owner_position_id, access_manager_position_id, first_level_service_center_id, second_level_service_center_id FROM configuration_items WHERE status <> 'decommissioned'",
            "SELECT id, ci_number, name, status, owner_id, business_owner_id, access_manager_id, business_owner_position_id, technical_owner_position_id, access_manager_position_id FROM configuration_items WHERE status <> 'decommissioned'",
            "SELECT id, ci_number, name, status, owner_id FROM configuration_items WHERE status <> 'decommissioned'"
        );
        foreach ($ciRows as $row) {
            $ciId = (int) $row['id'];
            $ciNum = (string) ($row['ci_number'] ?? ('#' . $ciId));
            $ciName = (string) ($row['name'] ?? $ciNum);

            $posCols = [
                'business_owner_position_id'  => Translator::trans('admin.access_overview.ci_role_business_owner'),
                'technical_owner_position_id' => Translator::trans('admin.access_overview.ci_role_technical_owner'),
                'access_manager_position_id'  => Translator::trans('admin.access_overview.ci_role_access_manager'),
            ];
            foreach ($posCols as $col => $rLabel) {
                if (isset($row[$col]) && $row[$col] !== null && (int) $row[$col] > 0) {
                    $cmdbByPosition[(int) $row[$col]][] = ['id' => $ciId, 'ci_number' => $ciNum, 'name' => $ciName, 'role_label' => $rLabel];
                }
            }

            $userCols = [
                'owner_id'          => Translator::trans('admin.access_overview.ci_role_owner'),
                'business_owner_id' => Translator::trans('admin.access_overview.ci_role_business_owner'),
                'access_manager_id' => Translator::trans('admin.access_overview.ci_role_access_manager'),
            ];
            foreach ($userCols as $col => $rLabel) {
                if (isset($row[$col]) && $row[$col] !== null && (int) $row[$col] > 0) {
                    $cmdbByUser[(int) $row[$col]][] = ['id' => $ciId, 'ci_number' => $ciNum, 'name' => $ciName, 'role_label' => $rLabel];
                }
            }

            if (isset($row['first_level_service_center_id']) && $row['first_level_service_center_id'] !== null && (int) $row['first_level_service_center_id'] > 0) {
                $scCiRouting[(int) $row['first_level_service_center_id']][] = [
                    'id'          => $ciId,
                    'ci_number'   => $ciNum,
                    'name'        => $ciName,
                    'level_label' => ServiceCenterSupportLevel::FIRST_LEVEL->shortLabel(),
                ];
            }
            if (isset($row['second_level_service_center_id']) && $row['second_level_service_center_id'] !== null && (int) $row['second_level_service_center_id'] > 0) {
                $scCiRouting[(int) $row['second_level_service_center_id']][] = [
                    'id'          => $ciId,
                    'ci_number'   => $ciNum,
                    'name'        => $ciName,
                    'level_label' => ServiceCenterSupportLevel::SECOND_LEVEL->shortLabel(),
                ];
            }
        }

        $this->snapshotCache = [
            'roles'                               => $roles,
            'role_permissions'                    => $rolePermissions,
            'users'                               => $users,
            'pending_dual_control_total'          => $pendingDcTotal,
            'pending_dual_control_by_target_user' => $pendingDcByTargetUser,
            'groups'                              => $groups,
            'group_members'                       => $groupMembers,
            'user_custom_groups'                  => $userCustomGroups,
            'centers'                             => $centers,
            'sc_direct_users'                     => $scDirectUsers,
            'sc_custom_groups'                    => $scCustomGroups,
            'sc_ldap_groups'                      => $scLdapGroups,
            'group_service_centers'               => $groupServiceCenters,
            'sc_effective_users'                  => $scEffectiveUsers,
            'sc_effective_leads'                  => $scEffectiveLeads,
            'ldap_mappings'                       => $ldapMappings,
            'ldap_mappings_by_role'               => $ldapByRole,
            'ldap_mappings_by_sc'                 => $ldapBySc,
            'positions'                           => $positions,
            'subordinate_positions'               => $subordinatePositions,
            'position_active_holders'             => $positionActiveHolders,
            'user_active_positions'               => $userActivePositions,
            'irm_entitlements'                    => $irmEntitlements,
            'position_entitlements'               => $positionEntitlements,
            'irm_targets_by_role_slug'            => $irmTargetsByRole,
            'irm_targets_by_sc_slug'              => $irmTargetsBySc,
            'irm_targets_by_group_slug'           => $irmTargetsByGroup,
            'internal_connector_active'           => $internalConnectorActive,
            'deputies'                            => $deputies,
            'workflow_refs_by_role'               => $wfByRole,
            'workflow_refs_by_group'              => $wfByGroup,
            'workflow_refs_by_position'           => $wfByPosition,
            'workflow_refs_by_user'               => $wfByUser,
            'procurement_refs_by_role'            => $procByRole,
            'procurement_refs_by_position'        => $procByPosition,
            'procurement_refs_by_user'            => $procByUser,
            'sc_templates'                        => $scTemplates,
            'sc_procurement_blueprints'           => $scBlueprints,
            'sc_routing_rules'                    => $scRoutingRules,
            'sc_categories'                       => $scCategories,
            'sc_mail_profiles'                    => $scMailProfiles,
            'sc_ci_routing'                       => $scCiRouting,
            'active_collab_by_group'              => $activeCollabByGroup,
            'cmdb_refs_by_position'               => $cmdbByPosition,
            'cmdb_refs_by_user'                   => $cmdbByUser,
        ];

        return $this->snapshotCache;
    }

    /**
     * Parst Workflow-Definitionen (`service_catalog_items` / `change_templates`) portabel in PHP.
     *
     * @param array<string, array<string, list<array{id: int, name: string}>>> $byRole
     * @param array<int, array<string, list<array{id: int, name: string}>>> $byGroup
     * @param array<int, array<string, list<array{id: int, name: string}>>> $byPosition
     * @param array<int, array<string, list<array{id: int, name: string}>>> $byUser
     */
    private function indexWorkflowJson(
        string $rawJson,
        string $bucket,
        int $templateId,
        string $templateName,
        array &$byRole,
        array &$byGroup,
        array &$byPosition,
        array &$byUser,
    ): void {
        $decoded = json_decode($rawJson, true);
        if (!is_array($decoded)) {
            return;
        }
        $steps = isset($decoded['steps']) && is_array($decoded['steps']) ? $decoded['steps'] : $decoded;
        if (!is_array($steps)) {
            return;
        }

        $seenRoles = [];
        $seenGroups = [];
        $seenPositions = [];
        $seenUsers = [];

        foreach ($steps as $step) {
            if (!is_array($step)) {
                continue;
            }
            $cfg = isset($step['config']) && is_array($step['config']) ? $step['config'] : $step;
            $source = strtolower((string) ($cfg['approver_source'] ?? $step['approver_source'] ?? ''));

            $roleSlug = strtolower(trim((string) ($cfg['role_slug'] ?? $step['role_slug'] ?? '')));
            if (($source === '' || $source === 'role') && $roleSlug !== '' && !isset($seenRoles[$roleSlug])) {
                $seenRoles[$roleSlug] = true;
                $byRole[$roleSlug][$bucket][] = ['id' => $templateId, 'name' => $templateName];
            }

            $gid = (int) ($cfg['custom_group_id'] ?? $step['custom_group_id'] ?? 0);
            if ($gid > 0 && !isset($seenGroups[$gid])) {
                $seenGroups[$gid] = true;
                $byGroup[$gid][$bucket][] = ['id' => $templateId, 'name' => $templateName];
            }

            $pid = (int) ($cfg['position_id'] ?? $step['position_id'] ?? 0);
            if ($pid > 0 && !isset($seenPositions[$pid])) {
                $seenPositions[$pid] = true;
                $byPosition[$pid][$bucket][] = ['id' => $templateId, 'name' => $templateName];
            }

            $uid = (int) ($cfg['user_id'] ?? $step['user_id'] ?? 0);
            if ($uid > 0 && !isset($seenUsers[$uid])) {
                $seenUsers[$uid] = true;
                $byUser[$uid][$bucket][] = ['id' => $templateId, 'name' => $templateName];
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function safeQuery(string $sql): array
    {
        try {
            $stmt = $this->pdo->query($sql);
            if ($stmt === false) {
                return [];
            }
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Führt portables SQL mit optionalen Fallback-Varianten für Minimal-Test-Schemas aus.
     *
     * @return list<array<string, mixed>>
     */
    private function safeQueryWithFallback(string ...$sqlVariants): array
    {
        foreach ($sqlVariants as $sql) {
            try {
                $stmt = $this->pdo->query($sql);
                if ($stmt !== false) {
                    return $stmt->fetchAll(PDO::FETCH_ASSOC);
                }
            } catch (Throwable) {
                continue;
            }
        }
        return [];
    }

    /**
     * @param array<string, mixed>|null $roleRow
     */
    private function resolveRoleLabel(?array $roleRow, int $roleId, ?string $fallbackName = null): string
    {
        if ($roleRow !== null) {
            $slug = (string) ($roleRow['slug'] ?? '');
            $key = 'roles_permissions.roles.' . $slug . '.name';
            if (!empty($roleRow['is_system']) && Translator::has($key)) {
                return Translator::trans($key);
            }
            return (string) ($roleRow['name'] ?? $fallbackName ?? ('#' . $roleId));
        }

        return $fallbackName !== null && $fallbackName !== ''
            ? $fallbackName
            : Translator::trans('admin.common.role_fallback', ['id' => $roleId]);
    }

    /**
     * @param array<string, mixed>|null $userRow
     */
    private function formatUserName(?array $userRow, int $userId): string
    {
        if ($userRow !== null) {
            $full = trim((string) ($userRow['first_name'] ?? '') . ' ' . (string) ($userRow['last_name'] ?? ''));
            if ($full !== '') {
                return $full;
            }
            if (!empty($userRow['username'])) {
                return (string) $userRow['username'];
            }
        }
        return Translator::trans('admin.common.user_fallback', ['id' => $userId]);
    }
}
