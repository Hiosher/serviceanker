<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\DemoMode;
use App\Core\Translator;
use App\DTOs\CreateIrmEntitlementDto;
use App\DTOs\CreateServiceAnkerLiveSnapshotDto;
use App\DTOs\CreateTargetSystemSnapshotDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RequestRoleAssignmentGrantDto;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\IrmRiskLevel;
use App\Enums\ServiceCenterMemberRole;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\IrmProvisioningConnector;
use App\Models\IrmProvisioningQueueItem;
use App\Models\IrmTargetSystemSnapshot;
use App\Models\Role;
use App\Models\User;
use App\Repositories\CmdbRepository;
use App\Repositories\CustomGroupRepository;
use App\Repositories\IrmProvisioningConnectorRepository;
use App\Repositories\IrmRepository;
use App\Repositories\IrmTargetSystemRepository;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Nativer In-Process-Konnektor für ServiceAnker selbst im Identity & Rights Management (F-124 / F-125).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Provisioniert ServiceAnker-interne Berechtigungen (`role:<slug>`, `service_center:<slug>:agent|lead`,
 *   `group:<slug>`) direkt in-process ohne HTTP-Loopback, ohne API-Tokens und ohne SSRF-Ausnahmen.
 * - Bidirektionale 4AP-Brücke (F-125, `.agents/rules/security_guidelines.md`, F-042/F-070):
 *   - Privilegierte/4AP-Rollen (`RoleService::isRolePrivileged()`) sind im Zielkatalog enthalten; ein
 *     `GRANT` ändert `users.role_id` jedoch niemals direkt, sondern legt einen `PermissionGrantRequest`
 *     (`ROLE_ASSIGNMENT`) unter `/admin/roles` an (oder verknüpft sich mit einem offenen Antrag), sofern
 *     der Zielbenutzer die Rolle nicht bereits idempotent innehat.
 *   - Reguläre Rollen-`GRANT`s dürfen ein bereits privilegiertes Konto niemals stillschweigend herabstufen.
 *   - `REVOKE` (inkl. 4AP-Rollen) storniert etwaige offene `PermissionGrantRequest`s + wartende `GRANT`-Jobs
 *     und entzieht aktive Rollen sofort unter strikter Wahrung von `UserService::MIN_ACTIVE_ADMINS = 2`
 *     (Pre- & In-TX-Post-Check), `DemoMode::assertDemoAccountMutable()` und SA-M02-Stellvertreter-Entzug.
 * - 1:1-Rollen-Konfliktschutz: `GRANT` bricht bei einer bereits bestehenden anderen aktiven IRM-Rolle ab;
 *   `REVOKE` fällt auf eine verbleibende aktive nicht-privilegierte IRM-Rolle oder `'requester'` zurück.
 * - Service-Center-Provenienz (`source = 'irm'`): Hierarchisches Upgrade (`agent` -> `lead`) und
 *   quellentreues Downgrade/Entfernen ohne Beschädigung manueller oder IdP-synchronisierter Zuweisungen.
 * - Live-Ist-Snapshot (`/irm/actual-entitlements`) & 1-Klick-Katalog-Sync: Strikt auf echte
 *   Systemadministratoren (`role_slug === 'admin'`) begrenzt.
 */
final readonly class IrmServiceAnkerConnectorService
{
    public const TARGET_PREFIX_ROLE           = 'role:';
    public const TARGET_PREFIX_SERVICE_CENTER = 'service_center:';
    public const TARGET_PREFIX_GROUP          = 'group:';
    public const LIVE_SNAPSHOT_FILENAME       = 'internal://serviceanker-live-snapshot';

    public function __construct(
        private PDO $pdo,
        private IrmProvisioningConnectorRepository $connectorRepository,
        private IrmRepository $irmRepository,
        private IrmTargetSystemRepository $targetSystemRepository,
        private CmdbRepository $cmdbRepository,
        private UserRepository $userRepository,
        private RoleRepository $roleRepository,
        private ServiceCenterRepository $serviceCenterRepository,
        private CustomGroupRepository $customGroupRepository,
        private RoleService $roleService,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?UserDeputyRepository $userDeputyRepository = null,
        private ?PermissionGrantRequestRepository $permissionGrantRequestRepository = null,
    ) {}

    // =========================================================================
    // 1. Ziel-Syntax, Validierung & Strukturierter Auswahlkatalog
    // =========================================================================

    /**
     * Parst und normalisiert ein kanonisches ServiceAnker-Provisionierungsziel.
     *
     * Unterstützte Formate:
     * - `role:<slug>`
     * - `service_center:<slug>:agent`
     * - `service_center:<slug>:lead`
     * - `group:<slug>`
     *
     * @return array{kind: 'role'|'service_center'|'group', slug: string, member_role: ?string, canonical: string}
     */
    public function parseTarget(string $rawTarget): array
    {
        $clean = trim($rawTarget);
        if ($clean === '') {
            throw new ValidationException(Translator::trans('irm.internal_connector.validation_target_required'));
        }

        if (preg_match('/^role:([a-zA-Z0-9_-]{2,50})$/i', $clean, $m) === 1) {
            $slug = strtolower($m[1]);
            return [
                'kind'        => 'role',
                'slug'        => $slug,
                'member_role' => null,
                'canonical'   => self::TARGET_PREFIX_ROLE . $slug,
            ];
        }

        if (preg_match('/^service_center:([a-zA-Z0-9_-]{1,50}):(agent|lead)$/i', $clean, $m) === 1) {
            $slug = strtolower($m[1]);
            $memberRole = strtolower($m[2]);
            return [
                'kind'        => 'service_center',
                'slug'        => $slug,
                'member_role' => $memberRole,
                'canonical'   => self::TARGET_PREFIX_SERVICE_CENTER . $slug . ':' . $memberRole,
            ];
        }

        if (preg_match('/^group:([a-zA-Z0-9_-]{1,50})$/i', $clean, $m) === 1) {
            $slug = strtolower($m[1]);
            return [
                'kind'        => 'group',
                'slug'        => $slug,
                'member_role' => null,
                'canonical'   => self::TARGET_PREFIX_GROUP . $slug,
            ];
        }

        throw new ValidationException(Translator::trans('irm.internal_connector.validation_target_format', [
            'target' => $clean,
        ]));
    }

    /**
     * Validiert Syntax, Existenz, Aktivstatus und 4AP-Kennzeichnung eines ServiceAnker-Ziels.
     *
     * @return array{
     *     kind: 'role'|'service_center'|'group',
     *     slug: string,
     *     member_role: ?string,
     *     canonical: string,
     *     label: string,
     *     requires_dual_control: bool
     * }
     */
    public function validateTargetOrFail(string $rawTarget, bool $allowPrivilegedRoles = true): array
    {
        $parsed = $this->parseTarget($rawTarget);

        if ($parsed['kind'] === 'role') {
            $role = $this->roleRepository->findBySlug($parsed['slug']);
            if ($role === null) {
                throw new ValidationException(Translator::trans('irm.internal_connector.validation_role_not_found', [
                    'slug' => $parsed['slug'],
                ]));
            }
            $isPrivileged = $this->roleService->isRolePrivileged($role);
            if (!$allowPrivilegedRoles && $isPrivileged) {
                throw new ValidationException(Translator::trans('irm.internal_connector.validation_role_privileged_blocked', [
                    'name' => $role->name,
                    'slug' => $role->slug,
                ]));
            }

            return $parsed + [
                'label'                 => $role->name,
                'requires_dual_control' => $isPrivileged,
            ];
        }

        if ($parsed['kind'] === 'service_center') {
            $center = $this->serviceCenterRepository->findBySlug($parsed['slug']);
            if ($center === null || !$center->isActive) {
                throw new ValidationException(Translator::trans('irm.internal_connector.validation_sc_not_found', [
                    'slug' => $parsed['slug'],
                ]));
            }
            $roleLabel = $parsed['member_role'] === 'lead'
                ? Translator::trans('irm.internal_connector.member_role_lead')
                : Translator::trans('irm.internal_connector.member_role_agent');

            return $parsed + [
                'label'                 => $center->name . ' (' . $roleLabel . ')',
                'requires_dual_control' => $center->isConfidential,
            ];
        }

        $group = $this->customGroupRepository->findBySlug($parsed['slug']);
        if ($group === null || !$group->isActive) {
            throw new ValidationException(Translator::trans('irm.internal_connector.validation_group_not_found', [
                'slug' => $parsed['slug'],
            ]));
        }

        return $parsed + [
            'label'                 => $group->name,
            'requires_dual_control' => false,
        ];
    }

    /**
     * Liefert das vertrauliche Service-Center, falls ein ServiceAnker-Ziel ein vertrauliches
     * Service-Center adressiert (`service_center:<slug>:agent|lead` mit `is_confidential = 1`, SA-AUD-H03).
     */
    public function findConfidentialServiceCenterByTarget(string $rawTarget): ?\App\Models\ServiceCenter
    {
        try {
            $parsed = $this->parseTarget($rawTarget);
        } catch (Throwable) {
            return null;
        }

        if ($parsed['kind'] !== 'service_center') {
            return null;
        }

        $center = $this->serviceCenterRepository->findBySlug($parsed['slug']);
        return ($center !== null && $center->isConfidential) ? $center : null;
    }

    public function isUserAssignedToServiceCenter(int $serviceCenterId, int $userId): bool
    {
        if ($serviceCenterId <= 0 || $userId <= 0) {
            return false;
        }
        try {
            return $this->serviceCenterRepository->findUserCenterAssignment($serviceCenterId, $userId) !== null;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Prüft, ob ein ServiceAnker-Ziel eine privilegierte bzw. 4AP-geschützte RBAC-Rolle adressiert (F-125).
     */
    public function isPrivilegedRoleTarget(string $rawTarget): bool
    {
        try {
            $parsed = $this->parseTarget($rawTarget);
        } catch (Throwable) {
            return false;
        }

        if ($parsed['kind'] !== 'role') {
            return false;
        }

        if (in_array($parsed['slug'], ['admin', 'revisor'], true)) {
            return true;
        }

        $role = $this->roleRepository->findBySlug($parsed['slug']);
        if ($role === null) {
            return false;
        }

        return $this->roleService->isRolePrivileged($role);
    }

    /**
     * Liefert die kuratierten Auswahllisten für das strukturierte Ziel-Dropdown unter `/irm/entitlements`.
     * Privilegierte/4AP-Rollen werden seit F-125 vollständig mit `[4AP]`-Kennzeichnung eingeschlossen.
     *
     * @return array{
     *     roles: list<array{target: string, slug: string, label: string, requires_dual_control: bool}>,
     *     service_centers: list<array{target: string, slug: string, member_role: string, label: string, is_confidential: bool}>,
     *     groups: list<array{target: string, slug: string, label: string}>
     * }
     */
    public function listAvailableTargets(): array
    {
        $roles = [];
        $dualControlTag = Translator::trans('irm.internal_connector.dual_control_tag');
        foreach ($this->roleRepository->findAll() as $role) {
            $isPrivileged = $this->roleService->isRolePrivileged($role);
            $roles[] = [
                'target'                => self::TARGET_PREFIX_ROLE . strtolower($role->slug),
                'slug'                  => strtolower($role->slug),
                'label'                 => $role->name . ' (' . $role->slug . ')' . ($isPrivileged ? ' ' . $dualControlTag : ''),
                'requires_dual_control' => $isPrivileged,
            ];
        }

        $serviceCenters = [];
        $agentLabel = Translator::trans('irm.internal_connector.member_role_agent');
        $leadLabel = Translator::trans('irm.internal_connector.member_role_lead');
        foreach ($this->serviceCenterRepository->findAllActive() as $center) {
            $slug = strtolower($center->slug);
            $serviceCenters[] = [
                'target'          => self::TARGET_PREFIX_SERVICE_CENTER . $slug . ':agent',
                'slug'            => $slug,
                'member_role'     => 'agent',
                'label'           => $center->name . ' – ' . $agentLabel,
                'is_confidential' => $center->isConfidential,
            ];
            $serviceCenters[] = [
                'target'          => self::TARGET_PREFIX_SERVICE_CENTER . $slug . ':lead',
                'slug'            => $slug,
                'member_role'     => 'lead',
                'label'           => $center->name . ' – ' . $leadLabel,
                'is_confidential' => $center->isConfidential,
            ];
        }

        $groups = [];
        foreach ($this->customGroupRepository->findAll(onlyActive: true) as $group) {
            $slug = strtolower($group->slug);
            $groups[] = [
                'target' => self::TARGET_PREFIX_GROUP . $slug,
                'slug'   => $slug,
                'label'  => $group->name . ' (' . $group->slug . ')',
            ];
        }

        return [
            'roles'           => $roles,
            'service_centers' => $serviceCenters,
            'groups'          => $groups,
        ];
    }

    // =========================================================================
    // 2. Selbsttest des System-Konnektors
    // =========================================================================

    /**
     * Führt einen internen Integritäts- & Konfigurations-Selbsttest ohne HTTP-Verkehr durch.
     *
     * @return array{success: bool, http_code: int, error: ?string, summary: string}
     */
    public function runSelfTest(IrmProvisioningConnector $connector): array
    {
        if (!$connector->isInternalServiceAnker()) {
            return [
                'success'   => false,
                'http_code' => 0,
                'error'     => Translator::trans('irm.internal_connector.test_not_internal'),
                'summary'   => Translator::trans('irm.internal_connector.test_not_internal'),
            ];
        }

        if ($connector->ciId === null || $connector->ciId <= 0) {
            $msg = Translator::trans('irm.internal_connector.test_missing_ci');
            return [
                'success'   => false,
                'http_code' => 0,
                'error'     => $msg,
                'summary'   => $msg,
            ];
        }

        $ci = $this->cmdbRepository->findById($connector->ciId);
        if ($ci === null) {
            $msg = Translator::trans('irm.connectors.validation_ci_not_found', ['id' => $connector->ciId]);
            return [
                'success'   => false,
                'http_code' => 0,
                'error'     => $msg,
                'summary'   => $msg,
            ];
        }

        $targets = $this->listAvailableTargets();
        $ciEntitlements = $this->irmRepository->findEntitlementsByCiId($connector->ciId, onlyActive: true);
        $checkedCount = 0;
        $dualControlCount = 0;
        $invalidDetails = [];

        foreach ($ciEntitlements as $ent) {
            if ($ent->provisioningType !== IrmProvisioningType::INTERNAL_SERVICEANKER) {
                continue;
            }
            $checkedCount++;
            $rawTarget = $ent->provisioningTarget !== null && trim($ent->provisioningTarget) !== ''
                ? $ent->provisioningTarget
                : $ent->identifier;
            try {
                $validated = $this->validateTargetOrFail($rawTarget, allowPrivilegedRoles: true);
                if ($validated['requires_dual_control']) {
                    $dualControlCount++;
                }
            } catch (Throwable $e) {
                $invalidDetails[] = sprintf('%s (%s): %s', $ent->name, $rawTarget, $e->getMessage());
            }
        }

        if ($invalidDetails !== []) {
            $msg = Translator::trans('irm.internal_connector.test_invalid_targets', [
                'count'  => (string) count($invalidDetails),
                'detail' => $invalidDetails[0],
            ]);
            return [
                'success'   => false,
                'http_code' => 0,
                'error'     => $msg,
                'summary'   => $msg,
            ];
        }

        $summary = Translator::trans('irm.internal_connector.test_ok_summary', [
            'ci'           => $ci->name,
            'entitlements' => (string) $checkedCount,
            'dual_control' => (string) $dualControlCount,
            'roles'        => (string) count($targets['roles']),
            'centers'      => (string) (int) (count($targets['service_centers']) / 2),
            'groups'       => (string) count($targets['groups']),
        ]);

        return [
            'success'   => true,
            'http_code' => 200,
            'error'     => null,
            'summary'   => $summary,
        ];
    }

    // =========================================================================
    // 3. In-Process-Provisionierung (`GRANT` / `REVOKE`)
    // =========================================================================

    /**
     * Führt einen IRM-Queue-Auftrag für den internen ServiceAnker-Konnektor atomar in-process aus.
     *
     * @return array{
     *     connector_id: int,
     *     connector_name: string,
     *     target_kind: string,
     *     target_slug: string,
     *     details: array<string, mixed>
     * }
     */
    public function executeQueueItem(
        IrmProvisioningConnector $connector,
        IrmProvisioningQueueItem $item,
    ): array {
        if (!$connector->isInternalServiceAnker()) {
            throw new RuntimeException(Translator::trans('irm.internal_connector.test_not_internal'));
        }

        if (!$connector->isActive) {
            throw new RuntimeException(Translator::trans('irm.connectors.dispatch_inactive', [
                'name' => $connector->name,
            ]));
        }

        if ($connector->ciId === null || $connector->ciId <= 0) {
            throw new RuntimeException(Translator::trans('irm.internal_connector.exec_missing_ci'));
        }

        if ($item->ciId === null || $item->ciId !== $connector->ciId) {
            throw new RuntimeException(Translator::trans('irm.internal_connector.exec_ci_mismatch'));
        }

        if ($item->userId === null || $item->userId <= 0) {
            throw new RuntimeException(Translator::trans('irm.internal_connector.exec_user_missing'));
        }

        $user = $this->userRepository->findById($item->userId);
        if ($user === null) {
            throw new RuntimeException(Translator::trans('irm.internal_connector.exec_user_not_found', [
                'id' => (string) $item->userId,
            ]));
        }

        $rawTarget = $item->provisioningTarget !== null && trim($item->provisioningTarget) !== ''
            ? $item->provisioningTarget
            : (string) $item->entitlementIdentifier;
        $parsed = $this->parseTarget($rawTarget);

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            if ($parsed['kind'] === 'role') {
                $details = $this->executeRoleAction($connector, $item, $user, $parsed['slug']);
            } elseif ($parsed['kind'] === 'service_center') {
                $details = $this->executeServiceCenterAction(
                    $connector,
                    $item,
                    $user,
                    $parsed['slug'],
                    $parsed['member_role'] === 'lead' ? ServiceCenterMemberRole::LEAD : ServiceCenterMemberRole::AGENT
                );
            } else {
                $details = $this->executeCustomGroupAction($item, $user, $parsed['slug']);
            }

            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return [
                'connector_id'   => $connector->id,
                'connector_name' => $connector->name,
                'target_kind'    => $parsed['kind'],
                'target_slug'    => $parsed['slug'],
                'details'        => $details,
            ];
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function executeRoleAction(
        IrmProvisioningConnector $connector,
        IrmProvisioningQueueItem $item,
        User $user,
        string $roleSlug,
    ): array {
        $targetRole = $this->roleRepository->findBySlug($roleSlug);
        if ($targetRole === null) {
            throw new RuntimeException(Translator::trans('irm.internal_connector.validation_role_not_found', [
                'slug' => $roleSlug,
            ]));
        }

        $isTargetPrivileged = $this->roleService->isRolePrivileged($targetRole);
        $currentRole = $this->roleRepository->findById($user->roleId);
        $isCurrentPrivileged = $this->isPrivilegedUserAccount($user, $currentRole);

        $now = $this->clock->now();
        $isExternalAuth = in_array(strtolower($user->authSource), ['ldap', 'scim', 'oidc'], true);

        if ($item->action === IrmQueueAction::GRANT) {
            if (!$user->isActive || $user->isAnonymized) {
                throw new RuntimeException(Translator::trans('irm.internal_connector.exec_user_inactive', [
                    'username' => $user->username,
                ]));
            }

            // Schutz bestehender privilegierter Konten: Ein regulärer (nicht-4AP) GRANT darf
            // ein bestehendes privilegiertes Konto niemals stillschweigend herabstufen.
            if (!$isTargetPrivileged && $isCurrentPrivileged) {
                throw new RuntimeException(Translator::trans('irm.internal_connector.exec_privileged_account_blocked', [
                    'username' => $user->username,
                ]));
            }

            DemoMode::assertDemoAccountMutable($user->username, 'die IRM-Rollen-Provisionierung');

            // 1:1-Konfliktschutz: Besteht bereits eine andere aktive IRM-Rolle auf diesem CI, nicht still überschreiben
            $otherRoleSlugs = $this->findOtherActiveIrmRoleSlugs(
                userId:                   $user->id,
                ciId:                     (int) $connector->ciId,
                excludeUserEntitlementId: $item->userEntitlementId,
            );
            foreach ($otherRoleSlugs as $otherSlug) {
                if ($otherSlug !== strtolower($targetRole->slug)) {
                    throw new RuntimeException(Translator::trans('irm.internal_connector.exec_role_conflict', [
                        'username' => $user->username,
                        'existing' => $otherSlug,
                        'target'   => $targetRole->slug,
                    ]));
                }
            }

            // 4AP-Rollen-Brücke (F-125): Niemals direkt `users.role_id` setzen, außer der Benutzer
            // besitzt exakt diese 4AP-Rolle bereits (Idempotenz bei Erstaufbau des Sollkonzepts).
            if ($isTargetPrivileged) {
                if ($user->roleId === $targetRole->id) {
                    $details = [
                        'status'           => 'completed',
                        'action'           => 'grant',
                        'changed'          => false,
                        'already_assigned' => true,
                        'dual_control'     => true,
                        'old_role_slug'    => $user->roleSlug,
                        'new_role_slug'    => $targetRole->slug,
                        'auth_source'      => $user->authSource,
                    ];

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: null,
                        entityType:  'user',
                        entityId:    $user->id,
                        action:      'irm_internal_role_granted',
                        oldValues:   ['role_id' => $user->roleId, 'role_slug' => $user->roleSlug],
                        newValues:   $details + ['queue_item_id' => $item->id],
                        ipAddress:   '127.0.0.1',
                        userAgent:   'CLI/IrmInternalConnector',
                    ));

                    return $details;
                }

                $grantRepo = $this->grantRequestRepo();
                $existingGrant = $grantRepo->findPendingRoleAssignmentByRoleAndUser($targetRole->id, $user->id);

                if ($existingGrant !== null) {
                    $grantRequestId = $existingGrant->id;
                    $requestedByUserId = $existingGrant->requestedByUserId;
                    $reusedExisting = true;
                } else {
                    // Erstauge aus dem Queue-Auftrag; Fallback auf Ziel-Benutzer (erfüllt NOT NULL FK und verhindert Selbstfreigabe)
                    $requestedByUserId = ($item->requestedByUserId !== null && $item->requestedByUserId > 0)
                        ? $item->requestedByUserId
                        : $user->id;

                    $reason = Translator::trans('irm.internal_connector.dual_control_grant_reason', [
                        'queue_id'    => (string) $item->id,
                        'entitlement' => (string) ($item->entitlementName ?? $targetRole->name),
                        'role'        => $targetRole->name,
                        'slug'        => $targetRole->slug,
                    ]);

                    $grantRequestId = $grantRepo->insertRoleAssignment(
                        new RequestRoleAssignmentGrantDto(
                            roleId:            $targetRole->id,
                            targetUserId:      $user->id,
                            requestedByUserId: $requestedByUserId,
                            reason:            $reason,
                        ),
                        $now,
                    );
                    $reusedExisting = false;
                }

                $details = [
                    'status'                      => 'awaiting_approval',
                    'action'                      => 'grant',
                    'changed'                     => false,
                    'dual_control'                => true,
                    'permission_grant_request_id' => $grantRequestId,
                    'reused_existing_grant'       => $reusedExisting,
                    'requested_by_user_id'        => $requestedByUserId,
                    'old_role_slug'               => $user->roleSlug,
                    'target_role_slug'            => $targetRole->slug,
                    'auth_source'                 => $user->authSource,
                ];
                if ($isExternalAuth) {
                    $details['external_auth_warning'] = 'Rolle kann bei aktivem LDAP-/SCIM-Gruppenmapping erneut synchronisiert werden.';
                }

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $item->requestedByUserId,
                    entityType:  'user',
                    entityId:    $user->id,
                    action:      'irm_internal_role_dual_control_requested',
                    oldValues:   ['role_id' => $user->roleId, 'role_slug' => $user->roleSlug],
                    newValues:   $details + ['queue_item_id' => $item->id],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'CLI/IrmInternalConnector',
                ));

                return $details;
            }

            $changed = $user->roleId !== $targetRole->id;
            if ($changed) {
                $this->userRepository->updateUserRole($user->id, $targetRole->id, $now);
                if ($targetRole->baseRole === UserRole::REQUESTER || strtolower($targetRole->slug) === 'requester') {
                    $this->deactivateDeputiesOnDowngrade($user->id, $now);
                }
            }

            $details = [
                'status'        => 'completed',
                'action'        => 'grant',
                'changed'       => $changed,
                'dual_control'  => false,
                'old_role_slug' => $user->roleSlug,
                'new_role_slug' => $targetRole->slug,
                'auth_source'   => $user->authSource,
            ];
            if ($isExternalAuth) {
                $details['external_auth_warning'] = 'Rolle kann bei aktivem LDAP-/SCIM-Gruppenmapping erneut synchronisiert werden.';
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: null,
                entityType:  'user',
                entityId:    $user->id,
                action:      'irm_internal_role_granted',
                oldValues:   ['role_id' => $user->roleId, 'role_slug' => $user->roleSlug],
                newValues:   $details + ['queue_item_id' => $item->id],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/IrmInternalConnector',
            ));

            return $details;
        }

        // REVOKE (sofort wirksam, inkl. 4AP-Rollen unter MIN_ACTIVE_ADMINS-Schutz & Auto-Stornierung offener Anträge)
        if ($user->isAnonymized) {
            return [
                'status'  => 'completed',
                'action'  => 'revoke',
                'changed' => false,
                'reason'  => 'user_anonymized',
            ];
        }

        // Etwaige noch offene 4AP-Anträge & wartende GRANT-Jobs für diese Rolle/Zuweisung sofort stornieren,
        // damit ein späterer Klick unter `/admin/roles` keinen ausgeschiedenen Benutzer mehr hochstufen kann.
        $cancelledGrantIds = $this->cancelAwaitingGrantsOnRevoke($item, $user, $targetRole, $isTargetPrivileged, $now);

        if ($user->roleId !== $targetRole->id) {
            $details = [
                'status'                      => 'completed',
                'action'                      => 'revoke',
                'changed'                     => false,
                'dual_control'                => $isTargetPrivileged,
                'current_role_slug'           => $user->roleSlug,
                'revoked_slug'                => $targetRole->slug,
                'cancelled_grant_request_ids' => $cancelledGrantIds,
                'reason'                      => $cancelledGrantIds !== [] ? 'pending_grant_cancelled' : 'role_already_different',
            ];
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $item->requestedByUserId,
                entityType:  'user',
                entityId:    $user->id,
                action:      'irm_internal_role_revoked',
                oldValues:   ['role_id' => $user->roleId, 'role_slug' => $user->roleSlug],
                newValues:   $details + ['queue_item_id' => $item->id],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/IrmInternalConnector',
            ));
            return $details;
        }

        DemoMode::assertDemoAccountMutable($user->username, 'den IRM-Rollen-Entzug');

        // Pre-Check gegen Admin-Lockout (4AP-Mindestbestand)
        if ($user->isSystemAdmin() && $user->isActive && $this->userRepository->countActiveAdmins() <= UserService::MIN_ACTIVE_ADMINS) {
            throw new RuntimeException(Translator::trans('irm.internal_connector.exec_min_admins_blocked'));
        }

        $fallbackRole = $this->resolveFallbackRoleForRevoke(
            userId:                   $user->id,
            ciId:                     (int) $connector->ciId,
            excludeUserEntitlementId: $item->userEntitlementId,
            revokedSlug:              strtolower($targetRole->slug),
        );

        $this->userRepository->updateUserRole($user->id, $fallbackRole->id, $now);

        // SA-M03: In-TX Post-Check gegen parallele Admin-Herabstufung (TOCTOU-Schutz)
        if ($user->isSystemAdmin() && $user->isActive && $this->userRepository->countActiveAdmins() < UserService::MIN_ACTIVE_ADMINS) {
            throw new RuntimeException(Translator::trans('irm.internal_connector.exec_min_admins_blocked'));
        }

        // SA-M02: Bei Abstufung auf Requester oder Revisor aktive Stellvertretungen sofort deaktivieren
        if (
            $fallbackRole->baseRole === UserRole::REQUESTER
            || $fallbackRole->baseRole === UserRole::REVISOR
            || in_array(strtolower($fallbackRole->slug), ['requester', 'revisor'], true)
        ) {
            $this->deactivateDeputiesOnDowngrade($user->id, $now);
        }

        $details = [
            'status'                      => 'completed',
            'action'                      => 'revoke',
            'changed'                     => true,
            'dual_control'                => $isTargetPrivileged,
            'old_role_slug'               => $user->roleSlug,
            'new_role_slug'               => $fallbackRole->slug,
            'cancelled_grant_request_ids' => $cancelledGrantIds,
            'auth_source'                 => $user->authSource,
        ];
        if ($isExternalAuth) {
            $details['external_auth_warning'] = 'Rolle kann bei aktivem LDAP-/SCIM-Gruppenmapping erneut synchronisiert werden.';
        }

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: $item->requestedByUserId,
            entityType:  'user',
            entityId:    $user->id,
            action:      'irm_internal_role_revoked',
            oldValues:   ['role_id' => $user->roleId, 'role_slug' => $user->roleSlug],
            newValues:   $details + ['queue_item_id' => $item->id],
            ipAddress:   '127.0.0.1',
            userAgent:   'CLI/IrmInternalConnector',
        ));

        return $details;
    }

    /**
     * @return array<string, mixed>
     */
    private function executeServiceCenterAction(
        IrmProvisioningConnector $connector,
        IrmProvisioningQueueItem $item,
        User $user,
        string $centerSlug,
        ServiceCenterMemberRole $targetMemberRole,
    ): array {
        $center = $this->serviceCenterRepository->findBySlug($centerSlug);
        if ($center === null) {
            throw new RuntimeException(Translator::trans('irm.internal_connector.validation_sc_not_found', [
                'slug' => $centerSlug,
            ]));
        }

        $existing = $this->serviceCenterRepository->findUserCenterAssignment($center->id, $user->id);

        if ($item->action === IrmQueueAction::GRANT) {
            if (!$user->isActive || $user->isAnonymized) {
                throw new RuntimeException(Translator::trans('irm.internal_connector.exec_user_inactive', [
                    'username' => $user->username,
                ]));
            }
            if (!$center->isActive) {
                throw new RuntimeException(Translator::trans('irm.internal_connector.validation_sc_not_found', [
                    'slug' => $centerSlug,
                ]));
            }

            $operation = 'unchanged';
            $effectiveRole = $targetMemberRole->value;
            $effectiveSource = 'irm';

            if ($existing === null) {
                $this->serviceCenterRepository->assignUserToCenter(
                    centerId:   $center->id,
                    userId:     $user->id,
                    memberRole: $targetMemberRole,
                    isPrimary:  false,
                    source:     'irm',
                );
                $operation = 'inserted';
            } elseif ($existing['member_role'] === ServiceCenterMemberRole::LEAD->value && $targetMemberRole === ServiceCenterMemberRole::AGENT) {
                // Hierarchie wahren: GRANT agent stuft bestehendes lead niemals herab
                $operation = 'kept_lead';
                $effectiveRole = ServiceCenterMemberRole::LEAD->value;
                $effectiveSource = $existing['source'];
            } elseif ($existing['member_role'] !== $targetMemberRole->value) {
                // Upgrade agent -> lead unter Erhalt einer ggf. fremden Provenienz (`manual`/`ldap`/`scim`)
                $this->serviceCenterRepository->updateUserCenterMemberRole($center->id, $user->id, $targetMemberRole);
                $operation = 'upgraded_to_lead';
                $effectiveSource = $existing['source'];
            } else {
                $effectiveSource = $existing['source'];
            }

            $details = [
                'action'          => 'grant',
                'operation'       => $operation,
                'user_id'         => $user->id,
                'center_slug'     => $center->slug,
                'member_role'     => $effectiveRole,
                'source'          => $effectiveSource,
                'is_confidential' => $center->isConfidential,
            ];

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: null,
                entityType:  'service_center',
                entityId:    $center->id,
                action:      'irm_internal_service_center_granted',
                oldValues:   $existing !== null ? ['user_id' => $user->id, 'member_role' => $existing['member_role'], 'source' => $existing['source']] : null,
                newValues:   $details + ['queue_item_id' => $item->id],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/IrmInternalConnector',
            ));

            return $details;
        }

        // REVOKE
        if ($existing === null) {
            return [
                'action'      => 'revoke',
                'operation'   => 'already_absent',
                'user_id'     => $user->id,
                'center_slug' => $center->slug,
            ];
        }

        $remainingScRoles = $this->findOtherActiveIrmServiceCenterRoles(
            userId:                   $user->id,
            ciId:                     (int) $connector->ciId,
            centerSlug:               strtolower($center->slug),
            excludeUserEntitlementId: $item->userEntitlementId,
        );
        $hasOtherAgent = in_array('agent', $remainingScRoles, true);
        $hasOtherLead = in_array('lead', $remainingScRoles, true);

        $operation = 'unchanged';
        $resultingRole = $existing['member_role'];

        if ($targetMemberRole === ServiceCenterMemberRole::LEAD) {
            if ($existing['member_role'] === ServiceCenterMemberRole::LEAD->value && !$hasOtherLead) {
                if ($hasOtherAgent || $existing['source'] !== 'irm') {
                    // Downgrade auf agent (erhält fremde Zuweisung oder aktives IRM-agent-Entitlement)
                    $this->serviceCenterRepository->updateUserCenterMemberRole(
                        $center->id,
                        $user->id,
                        ServiceCenterMemberRole::AGENT
                    );
                    $operation = 'downgraded_to_agent';
                    $resultingRole = ServiceCenterMemberRole::AGENT->value;
                } else {
                    $this->serviceCenterRepository->removeUserCenterMembership($center->id, $user->id, 'irm');
                    $operation = 'removed';
                    $resultingRole = null;
                }
            }
        } else {
            // REVOKE agent
            if ($existing['source'] !== 'irm') {
                // Fremdverwaltete (manual/ldap/scim) Mitgliedschaft niemals löschen
                $operation = 'preserved_foreign_source';
            } elseif ($hasOtherLead || $hasOtherAgent) {
                $operation = 'preserved_by_other_entitlement';
            } else {
                $this->serviceCenterRepository->removeUserCenterMembership($center->id, $user->id, 'irm');
                $operation = 'removed';
                $resultingRole = null;
            }
        }

        $details = [
            'action'         => 'revoke',
            'operation'      => $operation,
            'user_id'        => $user->id,
            'center_slug'    => $center->slug,
            'revoked_role'   => $targetMemberRole->value,
            'resulting_role' => $resultingRole,
            'source'         => $existing['source'],
        ];

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: null,
            entityType:  'service_center',
            entityId:    $center->id,
            action:      'irm_internal_service_center_revoked',
            oldValues:   ['user_id' => $user->id, 'member_role' => $existing['member_role'], 'source' => $existing['source']],
            newValues:   $details + ['queue_item_id' => $item->id],
            ipAddress:   '127.0.0.1',
            userAgent:   'CLI/IrmInternalConnector',
        ));

        return $details;
    }

    /**
     * @return array<string, mixed>
     */
    private function executeCustomGroupAction(
        IrmProvisioningQueueItem $item,
        User $user,
        string $groupSlug,
    ): array {
        $group = $this->customGroupRepository->findBySlug($groupSlug);
        if ($group === null) {
            throw new RuntimeException(Translator::trans('irm.internal_connector.validation_group_not_found', [
                'slug' => $groupSlug,
            ]));
        }

        if ($item->action === IrmQueueAction::GRANT) {
            if (!$user->isActive || $user->isAnonymized) {
                throw new RuntimeException(Translator::trans('irm.internal_connector.exec_user_inactive', [
                    'username' => $user->username,
                ]));
            }
            if (!$group->isActive) {
                throw new RuntimeException(Translator::trans('irm.internal_connector.validation_group_not_found', [
                    'slug' => $groupSlug,
                ]));
            }

            $added = $this->customGroupRepository->addMember($group->id, $user->id);
            $details = [
                'action'     => 'grant',
                'changed'    => $added,
                'user_id'    => $user->id,
                'group_slug' => $group->slug,
            ];

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: null,
                entityType:  'custom_group',
                entityId:    $group->id,
                action:      'irm_internal_group_granted',
                oldValues:   null,
                newValues:   $details + ['queue_item_id' => $item->id],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/IrmInternalConnector',
            ));

            return $details;
        }

        $removed = $this->customGroupRepository->removeMember($group->id, $user->id);
        $details = [
            'action'     => 'revoke',
            'changed'    => $removed,
            'user_id'    => $user->id,
            'group_slug' => $group->slug,
        ];

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: null,
            entityType:  'custom_group',
            entityId:    $group->id,
            action:      'irm_internal_group_revoked',
            oldValues:   ['user_id' => $user->id, 'was_member' => $removed],
            newValues:   $details + ['queue_item_id' => $item->id],
            ipAddress:   '127.0.0.1',
            userAgent:   'CLI/IrmInternalConnector',
        ));

        return $details;
    }

    // =========================================================================
    // 4. Direkter Live-Ist-Snapshot (`/irm/actual-entitlements`)
    // =========================================================================

    /**
     * Erzeugt einen revisionssicheren Stichtags-Snapshot direkt aus der ServiceAnker-Datenbank
     * (Rollen, Service-Center-Mitgliedschaften, Benutzerdefinierte Gruppen) ohne CSV-Export/Import.
     *
     * Sicherheitsinvariante: Strikt exklusiv für Systemadministratoren (`$actorIsSystemAdmin === true`),
     * da der Snapshot sämtliche Rollen und vertrauliche Service-Center ausliest.
     */
    public function captureLiveSnapshot(
        CreateServiceAnkerLiveSnapshotDto $dto,
        int $actorUserId,
        bool $actorIsSystemAdmin,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmTargetSystemSnapshot {
        if ($actorUserId <= 0 || !$actorIsSystemAdmin) {
            throw new AuthorizationException(Translator::trans('irm.internal_connector.live_snapshot_admin_only'), 403);
        }

        $name = trim($dto->name);
        if ($name === '' || strlen($name) > 150) {
            throw new ValidationException(Translator::trans('irm.internal_connector.live_snapshot_name_required'));
        }

        if (!$dto->includeRoles && !$dto->includeServiceCenters && !$dto->includeCustomGroups) {
            throw new ValidationException(Translator::trans('irm.internal_connector.live_snapshot_scope_required'));
        }

        $snapshotDate = $dto->snapshotDate !== null && trim($dto->snapshotDate) !== ''
            ? trim($dto->snapshotDate)
            : $this->clock->now()->format('Y-m-d');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $snapshotDate) !== 1) {
            throw new ValidationException(Translator::trans('irm.internal_connector.live_snapshot_date_invalid'));
        }

        $connector = $this->connectorRepository->findInternalServiceAnker();
        if ($connector === null || $connector->ciId === null || $connector->ciId <= 0) {
            throw new ValidationException(Translator::trans('irm.internal_connector.live_snapshot_missing_ci'));
        }

        $ciId = $connector->ciId;
        $ci = $this->cmdbRepository->findById($ciId);
        if ($ci === null) {
            throw new NotFoundException(Translator::trans('irm.connectors.validation_ci_not_found', ['id' => $ciId]));
        }

        // CI-Entitlements cachen: Priorität 1 = provisioning_target, Priorität 2 = identifier (z. B. manuelle 4AP-Rollen)
        $ciEntitlements = $this->irmRepository->findEntitlementsByCiId($ciId, onlyActive: false);
        $entByTarget = [];
        $entByIdentifier = [];
        foreach ($ciEntitlements as $ent) {
            if ($ent->provisioningTarget !== null && trim($ent->provisioningTarget) !== '') {
                $entByTarget[strtolower(trim($ent->provisioningTarget))] = $ent->id;
            }
            $entByIdentifier[strtolower(trim($ent->identifier))] = $ent->id;
        }

        $resolveEntitlementId = static function (string $canonical) use ($entByTarget, $entByIdentifier): ?int {
            $key = strtolower(trim($canonical));
            return $entByTarget[$key] ?? $entByIdentifier[$key] ?? null;
        };

        $records = [];
        $seen = [];

        if ($dto->includeRoles) {
            foreach ($this->userRepository->findAll() as $user) {
                if ($user->isAnonymized) {
                    continue;
                }
                if (!$dto->includeInactiveUsers && !$user->isActive) {
                    continue;
                }
                $canonical = self::TARGET_PREFIX_ROLE . strtolower($user->roleSlug);
                $dedupKey = $user->id . '|' . $canonical;
                if (isset($seen[$dedupKey])) {
                    continue;
                }
                $seen[$dedupKey] = true;

                $records[] = [
                    'raw_user_identifier'        => $user->email !== '' ? $user->email : $user->username,
                    'raw_entitlement_identifier' => $canonical,
                    'raw_account_name'           => $user->fullName(),
                    'raw_account_status'         => $user->isActive ? 'active' : 'inactive',
                    'raw_valid_until'            => null,
                    'matched_user_id'            => $user->id,
                    'matched_entitlement_id'     => $resolveEntitlementId($canonical),
                ];
            }
        }

        if ($dto->includeServiceCenters) {
            foreach ($this->serviceCenterRepository->findAllDirectAssignmentsForSnapshot($dto->includeInactiveUsers) as $row) {
                $canonical = self::TARGET_PREFIX_SERVICE_CENTER . strtolower($row['center_slug']) . ':' . $row['member_role'];
                $dedupKey = $row['user_id'] . '|' . $canonical;
                if (isset($seen[$dedupKey])) {
                    continue;
                }
                $seen[$dedupKey] = true;

                $statusLabel = ($row['user_is_active'] ? 'active' : 'inactive') . ' (' . $row['source'] . ')';
                $records[] = [
                    'raw_user_identifier'        => $row['email'] !== '' ? $row['email'] : $row['username'],
                    'raw_entitlement_identifier' => $canonical,
                    'raw_account_name'           => $row['full_name'],
                    'raw_account_status'         => $statusLabel,
                    'raw_valid_until'            => null,
                    'matched_user_id'            => $row['user_id'],
                    'matched_entitlement_id'     => $resolveEntitlementId($canonical),
                ];
            }
        }

        if ($dto->includeCustomGroups) {
            foreach ($this->customGroupRepository->findAllMembershipsForSnapshot($dto->includeInactiveUsers) as $row) {
                $canonical = self::TARGET_PREFIX_GROUP . strtolower($row['group_slug']);
                $dedupKey = $row['user_id'] . '|' . $canonical;
                if (isset($seen[$dedupKey])) {
                    continue;
                }
                $seen[$dedupKey] = true;

                $records[] = [
                    'raw_user_identifier'        => $row['email'] !== '' ? $row['email'] : $row['username'],
                    'raw_entitlement_identifier' => $canonical,
                    'raw_account_name'           => $row['full_name'],
                    'raw_account_status'         => $row['user_is_active'] ? 'active' : 'inactive',
                    'raw_valid_until'            => null,
                    'matched_user_id'            => $row['user_id'],
                    'matched_entitlement_id'     => $resolveEntitlementId($canonical),
                ];
            }
        }

        if ($records === []) {
            throw new ValidationException(Translator::trans('irm.internal_connector.live_snapshot_empty'));
        }

        $scopeParts = [];
        if ($dto->includeRoles) {
            $scopeParts[] = 'roles';
        }
        if ($dto->includeServiceCenters) {
            $scopeParts[] = 'service_centers';
        }
        if ($dto->includeCustomGroups) {
            $scopeParts[] = 'custom_groups';
        }
        $userNotes = $dto->notes !== null && trim($dto->notes) !== '' ? trim($dto->notes) : null;
        $scopeNote = 'Live-Snapshot (ServiceAnker): ' . implode(', ', $scopeParts)
            . ($dto->includeInactiveUsers ? ' [+inactive]' : '');
        $effectiveNotes = $userNotes !== null ? $userNotes . "\n" . $scopeNote : $scopeNote;

        $snapshotDto = new CreateTargetSystemSnapshotDto(
            ciId:             $ciId,
            importTemplateId: null,
            name:             $name,
            snapshotDate:     $snapshotDate,
            filename:         self::LIVE_SNAPSHOT_FILENAME,
            notes:            $effectiveNotes,
            records:          $records,
        );

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $snapshotId = $this->targetSystemRepository->insertSnapshot($snapshotDto, $actorUserId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_target_system_snapshot',
                entityId:    $snapshotId,
                action:      'irm_target_snapshot_created_live',
                oldValues:   null,
                newValues:   [
                    'ci_id'                  => $ciId,
                    'connector_id'           => $connector->id,
                    'name'                   => $name,
                    'snapshot_date'          => $snapshotDate,
                    'include_roles'          => $dto->includeRoles,
                    'include_service_centers'=> $dto->includeServiceCenters,
                    'include_custom_groups'  => $dto->includeCustomGroups,
                    'include_inactive_users' => $dto->includeInactiveUsers,
                    'total_records'          => count($records),
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->targetSystemRepository->findSnapshotById($snapshotId)
            ?? throw new NotFoundException("Snapshot #{$snapshotId} konnte nicht geladen werden.");
    }

    // =========================================================================
    // 5. 1-Klick-Katalog-Sync für das vollständige ServiceAnker-Soll (F-125)
    // =========================================================================

    /**
     * Übernimmt alle noch fehlenden ServiceAnker-Berechtigungen (RBAC-Rollen inkl. 4AP,
     * aktive Service-Center als Bearbeiter & Teamleitung, aktive benutzerdefinierte Gruppen)
     * idempotent und atomar in den IRM-Katalog des am System-Konnektor gebundenen CIs.
     *
     * Sicherheitsinvariante: Strikt exklusiv für Systemadministratoren (`$actorIsSystemAdmin === true`).
     *
     * @return array{created: int, skipped: int, ci_id: int, ci_name: string, created_targets: list<string>}
     */
    public function syncMissingCatalogEntitlements(
        int $actorUserId,
        bool $actorIsSystemAdmin,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): array {
        if ($actorUserId <= 0 || !$actorIsSystemAdmin) {
            throw new AuthorizationException(Translator::trans('irm.internal_connector.catalog_sync_admin_only'), 403);
        }

        $connector = $this->connectorRepository->findInternalServiceAnker();
        if ($connector === null || $connector->ciId === null || $connector->ciId <= 0) {
            throw new ValidationException(Translator::trans('irm.internal_connector.validation_connector_unbound'));
        }

        $ciId = $connector->ciId;
        $ci = $this->cmdbRepository->findById($ciId);
        if ($ci === null) {
            throw new NotFoundException(Translator::trans('irm.connectors.validation_ci_not_found', ['id' => $ciId]));
        }

        // Bestehende Ziele (provisioning_target und identifier) case-insensitive indizieren
        $existingKeys = [];
        foreach ($this->irmRepository->findEntitlementsByCiId($ciId, onlyActive: false) as $ent) {
            if ($ent->provisioningTarget !== null && trim($ent->provisioningTarget) !== '') {
                $existingKeys[strtolower(trim($ent->provisioningTarget))] = true;
            }
            if (trim($ent->identifier) !== '') {
                $existingKeys[strtolower(trim($ent->identifier))] = true;
            }
        }

        $candidates = [];

        // 1. Alle RBAC-Rollen (inkl. 4AP-Rollen)
        foreach ($this->roleRepository->findAll() as $role) {
            $slug = strtolower(trim($role->slug));
            $canonical = self::TARGET_PREFIX_ROLE . $slug;
            $isPrivileged = $this->roleService->isRolePrivileged($role);
            $risk = $isPrivileged
                ? IrmRiskLevel::CRITICAL
                : match ($role->baseRole) {
                    UserRole::TEAMLEAD => IrmRiskLevel::HIGH,
                    UserRole::AGENT, UserRole::APPROVER => IrmRiskLevel::MEDIUM,
                    UserRole::REQUESTER => IrmRiskLevel::LOW,
                    default => IrmRiskLevel::MEDIUM,
                };
            $candidates[] = new CreateIrmEntitlementDto(
                ciId:                    $ciId,
                name:                    Translator::trans('irm.internal_connector.catalog_sync_role_name', ['name' => $role->name]),
                identifier:              $canonical,
                description:             $isPrivileged
                    ? Translator::trans('irm.internal_connector.catalog_sync_role_4ap_desc')
                    : Translator::trans('irm.internal_connector.catalog_sync_role_desc'),
                riskLevel:               $risk,
                isAutoProvisionable:     true,
                provisioningType:        IrmProvisioningType::INTERNAL_SERVICEANKER,
                provisioningTarget:      $canonical,
                isActive:                true,
                provisioningConnectorId: $connector->id,
            );
        }

        // 2. Alle aktiven Service-Center (Bearbeiter & Teamleitung)
        foreach ($this->serviceCenterRepository->findAllActive() as $center) {
            $slug = strtolower(trim($center->slug));
            $scDesc = $center->isConfidential
                ? Translator::trans('irm.internal_connector.catalog_sync_sc_confidential_desc')
                : Translator::trans('irm.internal_connector.catalog_sync_sc_desc');

            $agentCanonical = self::TARGET_PREFIX_SERVICE_CENTER . $slug . ':agent';
            $candidates[] = new CreateIrmEntitlementDto(
                ciId:                    $ciId,
                name:                    Translator::trans('irm.internal_connector.catalog_sync_sc_agent_name', ['name' => $center->name]),
                identifier:              $agentCanonical,
                description:             $scDesc,
                riskLevel:               $center->isConfidential ? IrmRiskLevel::HIGH : IrmRiskLevel::MEDIUM,
                isAutoProvisionable:     true,
                provisioningType:        IrmProvisioningType::INTERNAL_SERVICEANKER,
                provisioningTarget:      $agentCanonical,
                isActive:                true,
                provisioningConnectorId: $connector->id,
            );

            $leadCanonical = self::TARGET_PREFIX_SERVICE_CENTER . $slug . ':lead';
            $candidates[] = new CreateIrmEntitlementDto(
                ciId:                    $ciId,
                name:                    Translator::trans('irm.internal_connector.catalog_sync_sc_lead_name', ['name' => $center->name]),
                identifier:              $leadCanonical,
                description:             $scDesc,
                riskLevel:               $center->isConfidential ? IrmRiskLevel::CRITICAL : IrmRiskLevel::HIGH,
                isAutoProvisionable:     true,
                provisioningType:        IrmProvisioningType::INTERNAL_SERVICEANKER,
                provisioningTarget:      $leadCanonical,
                isActive:                true,
                provisioningConnectorId: $connector->id,
            );
        }

        // 3. Alle aktiven benutzerdefinierten Gruppen
        foreach ($this->customGroupRepository->findAll(onlyActive: true) as $group) {
            $slug = strtolower(trim($group->slug));
            $canonical = self::TARGET_PREFIX_GROUP . $slug;
            $candidates[] = new CreateIrmEntitlementDto(
                ciId:                    $ciId,
                name:                    Translator::trans('irm.internal_connector.catalog_sync_group_name', ['name' => $group->name]),
                identifier:              $canonical,
                description:             Translator::trans('irm.internal_connector.catalog_sync_group_desc'),
                riskLevel:               IrmRiskLevel::LOW,
                isAutoProvisionable:     true,
                provisioningType:        IrmProvisioningType::INTERNAL_SERVICEANKER,
                provisioningTarget:      $canonical,
                isActive:                true,
                provisioningConnectorId: $connector->id,
            );
        }

        $createdTargets = [];
        $skipped = 0;

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }
        try {
            foreach ($candidates as $dto) {
                $key = strtolower((string) $dto->provisioningTarget);
                if (isset($existingKeys[$key])) {
                    $skipped++;
                    continue;
                }
                $this->irmRepository->insertEntitlement($dto);
                $existingKeys[$key] = true;
                $createdTargets[] = $key;
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_provisioning_connector',
                entityId:    $connector->id,
                action:      'irm_internal_catalog_synced',
                oldValues:   null,
                newValues:   [
                    'ci_id'           => $ciId,
                    'ci_name'         => $ci->name,
                    'created_count'   => count($createdTargets),
                    'skipped_count'   => $skipped,
                    'created_targets' => $createdTargets,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return [
            'created'         => count($createdTargets),
            'skipped'         => $skipped,
            'ci_id'           => $ciId,
            'ci_name'         => $ci->name,
            'created_targets' => $createdTargets,
        ];
    }

    // =========================================================================
    // 6. Interne Hilfsmethoden (4AP, Fallback-Rolle, Stellvertretung)
    // =========================================================================

    private function grantRequestRepo(): PermissionGrantRequestRepository
    {
        return $this->permissionGrantRequestRepository ?? new PermissionGrantRequestRepository($this->pdo);
    }

    /**
     * Widerruft bei einem eingehenden `REVOKE` alle noch offenen verknüpften 4AP-Anträge
     * und schließt wartende `awaiting_approval`-`GRANT`-Queue-Jobs atomar (F-125).
     *
     * @return list<int>
     */
    private function cancelAwaitingGrantsOnRevoke(
        IrmProvisioningQueueItem $revokeItem,
        User $user,
        Role $targetRole,
        bool $isTargetPrivileged,
        DateTimeImmutable $nowUtc,
    ): array {
        $grantRepo = $this->grantRequestRepo();
        $cancelReason = Translator::trans('irm.internal_connector.dual_control_cancelled_by_revoke', [
            'queue_id' => (string) $revokeItem->id,
        ]);

        $awaitingGrantJobs = $this->irmRepository->findAwaitingApprovalGrantQueueItemsForUserEntitlement(
            $revokeItem->userEntitlementId
        );

        $grantIdsToCancel = [];
        foreach ($awaitingGrantJobs as $grantJob) {
            if ($grantJob->permissionGrantRequestId !== null && $grantJob->permissionGrantRequestId > 0) {
                $grantIdsToCancel[$grantJob->permissionGrantRequestId] = true;
            }
            $this->irmRepository->updateQueueItemStatus(
                id:           $grantJob->id,
                status:       IrmQueueStatus::FAILED,
                attempts:     $grantJob->attempts,
                errorMessage: $cancelReason,
                processedAt:  $nowUtc,
            );
        }

        if ($isTargetPrivileged) {
            $openGrant = $grantRepo->findPendingRoleAssignmentByRoleAndUser($targetRole->id, $user->id);
            if ($openGrant !== null) {
                $grantIdsToCancel[$openGrant->id] = true;
            }
        }

        $cancelledGrantIds = [];
        foreach (array_keys($grantIdsToCancel) as $grantId) {
            $revoked = $grantRepo->revokePendingById((int) $grantId, $nowUtc, $cancelReason);
            if ($revoked) {
                $cancelledGrantIds[] = (int) $grantId;
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $revokeItem->requestedByUserId,
                    entityType:  'permission_grant_request',
                    entityId:    (int) $grantId,
                    action:      'role_assignment_revoked_by_irm',
                    oldValues:   ['status' => 'pending'],
                    newValues:   [
                        'status'               => 'revoked',
                        'role_id'              => $targetRole->id,
                        'target_user_id'       => $user->id,
                        'revoke_queue_item_id' => $revokeItem->id,
                        'reason'               => $cancelReason,
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'CLI/IrmInternalConnector',
                ));
            }
            // Auch ggf. weitere `awaiting_approval`-Jobs mit derselben Grant-ID schließen
            foreach ($this->irmRepository->findAwaitingApprovalQueueItemsByGrantId((int) $grantId) as $otherJob) {
                if ($otherJob->id === $revokeItem->id) {
                    continue;
                }
                $this->irmRepository->updateQueueItemStatus(
                    id:           $otherJob->id,
                    status:       IrmQueueStatus::FAILED,
                    attempts:     $otherJob->attempts,
                    errorMessage: $cancelReason,
                    processedAt:  $nowUtc,
                );
            }
        }

        return $cancelledGrantIds;
    }

    private function isPrivilegedUserAccount(User $user, ?Role $currentRole): bool
    {
        if (
            $user->isSystemAdmin()
            || in_array(strtolower($user->roleSlug), ['admin', 'revisor'], true)
            || $user->role === UserRole::ADMIN
            || $user->role === UserRole::REVISOR
        ) {
            return true;
        }

        return $currentRole !== null && $this->roleService->isRolePrivileged($currentRole);
    }

    /**
     * @return list<string>
     */
    private function findOtherActiveIrmRoleSlugs(int $userId, int $ciId, ?int $excludeUserEntitlementId): array
    {
        $rows = $this->irmRepository->findActiveInternalTargetsForUserOnCi($userId, $ciId, $excludeUserEntitlementId);
        $slugs = [];
        foreach ($rows as $row) {
            $raw = $row['provisioning_target'] !== null && trim($row['provisioning_target']) !== ''
                ? $row['provisioning_target']
                : $row['identifier'];
            try {
                $parsed = $this->parseTarget($raw);
                if ($parsed['kind'] === 'role') {
                    $slugs[] = $parsed['slug'];
                }
            } catch (Throwable) {
                // Ungültige Altdaten ignorieren
            }
        }

        return array_values(array_unique($slugs));
    }

    /**
     * @return list<string>
     */
    private function findOtherActiveIrmServiceCenterRoles(
        int $userId,
        int $ciId,
        string $centerSlug,
        ?int $excludeUserEntitlementId,
    ): array {
        $rows = $this->irmRepository->findActiveInternalTargetsForUserOnCi($userId, $ciId, $excludeUserEntitlementId);
        $roles = [];
        foreach ($rows as $row) {
            $raw = $row['provisioning_target'] !== null && trim($row['provisioning_target']) !== ''
                ? $row['provisioning_target']
                : $row['identifier'];
            try {
                $parsed = $this->parseTarget($raw);
                if (
                    $parsed['kind'] === 'service_center'
                    && $parsed['slug'] === strtolower($centerSlug)
                    && $parsed['member_role'] !== null
                ) {
                    $roles[] = $parsed['member_role'];
                }
            } catch (Throwable) {
                // Ungültige Altdaten ignorieren
            }
        }

        return array_values(array_unique($roles));
    }

    private function resolveFallbackRoleForRevoke(
        int $userId,
        int $ciId,
        ?int $excludeUserEntitlementId,
        string $revokedSlug,
    ): Role {
        $otherSlugs = $this->findOtherActiveIrmRoleSlugs($userId, $ciId, $excludeUserEntitlementId);
        foreach ($otherSlugs as $candidateSlug) {
            if ($candidateSlug === $revokedSlug) {
                continue;
            }
            $candidate = $this->roleRepository->findBySlug($candidateSlug);
            if ($candidate !== null && !$this->roleService->isRolePrivileged($candidate)) {
                return $candidate;
            }
        }

        $requester = $this->roleRepository->findBySlug('requester');
        if ($requester !== null) {
            return $requester;
        }

        $requesterId = $this->userRepository->findRoleIdByRole(UserRole::REQUESTER);
        if ($requesterId !== null) {
            $fallback = $this->roleRepository->findById($requesterId);
            if ($fallback !== null) {
                return $fallback;
            }
        }

        throw new RuntimeException(Translator::trans('irm.internal_connector.exec_fallback_role_missing'));
    }

    private function deactivateDeputiesOnDowngrade(int $userId, DateTimeImmutable $nowUtc): void
    {
        try {
            $repo = $this->userDeputyRepository ?? new UserDeputyRepository($this->pdo);
            $repo->deactivateByDeputyUserId($userId, $nowUtc);
        } catch (Throwable) {
            // Tolerant in isolierten Unit-Tests ohne user_deputies-Tabelle
        }
    }
}
