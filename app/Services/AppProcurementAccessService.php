<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Session;
use App\Core\SystemClock;
use App\DTOs\Procurement\ProcurementAccessContextDto;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Repositories\IrmRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Zentrale Autorisierungs- und Zugriffslogik für Beschaffungsakten und Prüf-Gates (F-046).
 *
 * Verantwortlichkeiten:
 * - Ermittelt den vollständigen Zugriffskontext eines Benutzers als Single Source of Truth:
 *   Benutzer-ID, aktive Stellvertretungen (`user_deputies`), echte Rollen-Slugs inkl. `base_role`
 *   (Custom-Role-Kompatibilität), Service-Center-Mitgliedschaften sowie aktive IRM-Stellen
 *   (inkl. Stellen vertretener Personen).
 * - Prüft Akten-Sichtbarkeit (`canViewProcurement`) und Gate-Zuständigkeit (`isAuthorizedForGate`)
 *   einheitlich für Controller, API, Listenabfragen, Globale Suche und Views.
 * - Erzeugt Multi-DBMS-portable SQL-Prädikate (`buildGateAccessSqlClause`) mit eindeutigen
 *   PDO-Parameternamen (`ATTR_EMULATE_PREPARES=false`-kompatibel).
 *
 * Invarianten:
 * - Entwürfe (`ProcurementStatus::DRAFT`) sind über Gate-Zuweisungen niemals einsehbar;
 *   sie bleiben Antragsteller, Admin und `procurement.manage` vorbehalten.
 * - Per Bedingung übersprungene Gates (`SKIPPED_BY_CONDITION`) begründen keinen Aktenzugriff.
 */
class AppProcurementAccessService
{
    private readonly UserRepository $userRepository;
    private readonly RoleRepository $roleRepository;
    private readonly ServiceCenterRepository $serviceCenterRepository;
    private readonly IrmRepository $irmRepository;
    private readonly UserDeputyRepository $userDeputyRepository;
    private readonly ClockInterface $clock;

    public function __construct(
        private readonly PDO $pdo,
        ?UserRepository $userRepository = null,
        ?RoleRepository $roleRepository = null,
        ?ServiceCenterRepository $serviceCenterRepository = null,
        ?IrmRepository $irmRepository = null,
        ?UserDeputyRepository $userDeputyRepository = null,
        ?ClockInterface $clock = null,
    ) {
        $this->userRepository          = $userRepository ?? new UserRepository($pdo);
        $this->roleRepository          = $roleRepository ?? new RoleRepository($pdo);
        $this->serviceCenterRepository = $serviceCenterRepository ?? new ServiceCenterRepository($pdo);
        $this->irmRepository           = $irmRepository ?? new IrmRepository($pdo);
        $this->userDeputyRepository    = $userDeputyRepository ?? new UserDeputyRepository($pdo);
        $this->clock                   = $clock ?? new SystemClock();
    }

    /**
     * Erstellt den Zugriffskontext direkt aus der aktiven Benutzersession.
     */
    public function buildContextFromSession(): ProcurementAccessContextDto
    {
        $userId      = (int) Session::get('user_id', 0);
        $roleSlug    = (string) Session::get('role_slug', 'requester');
        $rawPerms    = Session::get('permissions', []);
        $permissions = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];

        return $this->buildContext($userId, $roleSlug, $permissions);
    }

    /**
     * @param list<string> $permissions
     */
    public function buildContext(
        int $userId,
        string $sessionRoleSlug = 'requester',
        array $permissions = [],
        bool $includeDeputies = true,
    ): ProcurementAccessContextDto {
        $normalizedSessionRole = strtolower(trim($sessionRoleSlug));
        $matchedRoleSlugs = [];
        if ($normalizedSessionRole !== '') {
            $matchedRoleSlugs[$normalizedSessionRole] = true;
        }

        $effectiveUserIds = [];
        $serviceCenterIds = [];
        $leadServiceCenterIds = [];
        $positionIds      = [];
        $isSystemAdmin    = ($normalizedSessionRole === 'admin');
        $loadedUser       = null;

        if ($userId > 0) {
            $effectiveUserIds[$userId] = true;

            // Echten Rollen-Slug (roles.slug) direkt aus der DB laden; Basisrolle 'admin' darf
            // benutzerdefinierten Rollen niemals eine System-Admin-Wildcard verleihen.
            try {
                $user = $this->userRepository->findById($userId);
                $loadedUser = $user;
                if ($user !== null) {
                    $actualSlug = strtolower(trim($user->roleSlug));
                    $baseSlug   = strtolower(trim($user->role->value));
                    if ($actualSlug !== '') {
                        $matchedRoleSlugs[$actualSlug] = true;
                    }
                    if ($baseSlug !== '' && $baseSlug !== 'admin') {
                        $matchedRoleSlugs[$baseSlug] = true;
                    }
                    $isSystemAdmin = ($actualSlug === 'admin');

                    $role = $this->roleRepository->findById($user->roleId);
                    if ($role !== null) {
                        $customSlug = strtolower(trim($role->slug));
                        $roleBase   = strtolower(trim($role->baseRole->value));
                        if ($customSlug !== '') {
                            $matchedRoleSlugs[$customSlug] = true;
                        }
                        if ($roleBase !== '' && $roleBase !== 'admin') {
                            $matchedRoleSlugs[$roleBase] = true;
                        }
                        $isSystemAdmin = ($customSlug === 'admin');
                        if (!$isSystemAdmin) {
                            unset($matchedRoleSlugs['admin']);
                        }
                    }
                }
            } catch (Throwable) {
                // Fallback auf Session-Rolle bei unvollständigem Mock-/Test-Schema
            }

            // Aktive, zeitlich gültige Stellvertretungen (user_deputies) auflösen
            if ($includeDeputies) {
                try {
                    $now = $this->clock->now();
                    foreach ($this->userDeputyRepository->findPrincipalsForDeputy($userId, onlyActive: true) as $deputy) {
                        if ($deputy->userId > 0 && $deputy->isCurrentlyValid($now)) {
                            $effectiveUserIds[$deputy->userId] = true;
                        }
                    }
                } catch (Throwable) {
                    // Bei fehlender Tabelle ignorieren
                }
            }

            // Service-Center-Mitgliedschaften (direkt, Gruppe, LDAP)
            try {
                foreach ($this->serviceCenterRepository->findCentersForUser($userId) as $sc) {
                    if ((int) $sc->id > 0) {
                        $serviceCenterIds[(int) $sc->id] = true;
                    }
                }
            } catch (Throwable) {
                // Bei fehlender Tabelle ignorieren
            }

            // Service-Center-Teamleitungen (eigene + aktiv vertretene Personen, F-095)
            try {
                foreach (array_keys($effectiveUserIds) as $uid) {
                    foreach ($this->serviceCenterRepository->findLeadCentersForUser((int) $uid) as $leadSc) {
                        if ((int) $leadSc->id > 0) {
                            $leadServiceCenterIds[(int) $leadSc->id] = true;
                        }
                    }
                }
            } catch (Throwable) {
                // Bei fehlender Tabelle / Spalte ignorieren
            }

            // Aktive IRM-Stellen des Benutzers sowie aller aktiv vertretenen Personen
            try {
                foreach (array_keys($effectiveUserIds) as $uid) {
                    foreach ($this->irmRepository->findUserPositions((int) $uid, true) as $up) {
                        if ((int) $up->positionId > 0) {
                            $positionIds[(int) $up->positionId] = true;
                        }
                    }
                }
            } catch (Throwable) {
                // Bei fehlender IRM-Tabelle ignorieren
            }
        }

        $roleList = array_values(array_keys($matchedRoleSlugs));
        $isAdmin  = $isSystemAdmin;
        $isRevisor = in_array('revisor', $roleList, true);

        $permSet = array_flip($permissions);
        $hasManage = $isAdmin || isset($permSet['procurement.manage']);
        $hasViewAll = $hasManage
            || isset($permSet['procurement.view.all'])
            || isset($permSet['procurement.reporting']);
        // Kein pauschaler Gate-Entscheidungs-Override mehr über procurement.manage/procurement.gate.decide/admin (F-079)
        $hasGlobalDecide = false;
        $hasServiceCenterViewAll = $isAdmin
            || $isRevisor
            || isset($permSet['service_center.view_all']);

        // Sonderrecht `approval.override` (4AP / STRICT_PERMISSIONS): strikt explizit, niemals via Admin-Wildcard, niemals für Revisoren
        $hasApprovalOverride = false;
        if ($userId > 0 && !$isRevisor) {
            $dbPermsResolved = false;
            try {
                if ($loadedUser !== null) {
                    $dbPerms = $this->userRepository->findPermissionSlugsByRoleId($loadedUser->roleId);
                    $dbPermsResolved = true;
                    $hasApprovalOverride = $loadedUser->isActive
                        && !$loadedUser->isAnonymized
                        && $loadedUser->role !== \App\Enums\UserRole::REVISOR
                        && in_array('approval.override', $dbPerms, true);
                }
            } catch (Throwable) {
                $dbPermsResolved = false;
            }
            if (!$dbPermsResolved) {
                $hasApprovalOverride = isset($permSet['approval.override']);
            }
        }

        return new ProcurementAccessContextDto(
            userId:                        $userId,
            roleSlug:                      $normalizedSessionRole !== '' ? $normalizedSessionRole : 'requester',
            matchedRoleSlugs:              $roleList,
            effectiveUserIds:              array_values(array_map('intval', array_keys($effectiveUserIds))),
            serviceCenterIds:              array_values(array_map('intval', array_keys($serviceCenterIds))),
            positionIds:                   array_values(array_map('intval', array_keys($positionIds))),
            isAdmin:                       $isAdmin,
            hasViewAllPermission:          $hasViewAll,
            hasManagePermission:           $hasManage,
            hasGlobalGateDecidePermission: $hasGlobalDecide,
            hasServiceCenterViewAll:       $hasServiceCenterViewAll,
            hasApprovalOverridePermission: $hasApprovalOverride,
            leadServiceCenterIds:          array_values(array_map('intval', array_keys($leadServiceCenterIds))),
        );
    }

    /**
     * Prüft, ob ein Benutzer die Beschaffungsakte öffnen darf.
     *
     * @param list<AppProcurementGateInstance> $gates
     */
    public function canViewProcurement(
        AppProcurementRequest $proc,
        array $gates,
        ProcurementAccessContextDto $ctx,
    ): bool {
        if ($ctx->userId <= 0) {
            return false;
        }

        if ($ctx->isAdmin || $proc->requesterUserId === $ctx->userId) {
            return true;
        }

        // Vertrauliche Service-Center-Isolation: Globale Beschaffungsrechte umgehen niemals die Vertraulichkeitssperre;
        // ohne service_center.view_all ist nur Zugriff bei Center-Mitgliedschaft oder expliziter Gate-Zuweisung erlaubt.
        $isConfidentialRestricted = $this->isConfidentialCenterRestrictedForContext($proc->serviceCenterId, $ctx);
        if (!$isConfidentialRestricted && ($ctx->hasManagePermission || $ctx->hasViewAllPermission)) {
            return true;
        }
        if ($isConfidentialRestricted && in_array((int) $proc->serviceCenterId, $ctx->serviceCenterIds, true) && ($ctx->hasManagePermission || $ctx->hasViewAllPermission)) {
            return true;
        }

        // Entwürfe sind über Gate-Zuweisungen noch nicht freigegeben
        if ($proc->status === ProcurementStatus::DRAFT) {
            return false;
        }

        foreach ($gates as $gate) {
            if ($this->isAuthorizedForGate($gate, $proc, $ctx)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft, ob ein Benutzer dem konkreten Prüf-Gate regulär zugewiesen ist
     * (Benutzer, Antragsteller, Custom-/Basis-Rolle, Service-Center, IRM-Stelle sowie
     * aktive persönliche Stellvertretung für Einzelpersonen & IRM-Stellen – OHNE Admin-/Manager-Override, F-079).
     */
    public function isAuthorizedForGate(
        AppProcurementGateInstance $gate,
        AppProcurementRequest $proc,
        ProcurementAccessContextDto $ctx,
    ): bool {
        if ($ctx->userId <= 0) {
            return false;
        }

        if ($gate->status === ProcurementGateStatus::SKIPPED_BY_CONDITION) {
            return false;
        }

        $type  = strtolower(trim($gate->assigneeType));
        $value = trim($gate->assigneeValue);

        if ($type === 'user') {
            return is_numeric($value) && in_array((int) $value, $ctx->effectiveUserIds, true);
        }

        if ($type === 'requester') {
            $valueMatches = is_numeric($value) && in_array((int) $value, $ctx->effectiveUserIds, true);
            return $valueMatches || in_array($proc->requesterUserId, $ctx->effectiveUserIds, true);
        }

        if ($type === 'role') {
            $valLower = strtolower($value);
            if ($valLower === '' || !in_array($valLower, $ctx->matchedRoleSlugs, true)) {
                return false;
            }
            // SA-AUD-H02: Rollenbasierte Gate-Pools dürfen vertrauliche Service-Center niemals global öffnen
            if (
                $this->isConfidentialCenterRestrictedForContext($proc->serviceCenterId, $ctx)
                && !in_array((int) $proc->serviceCenterId, $ctx->serviceCenterIds, true)
            ) {
                return false;
            }
            return true;
        }

        if ($type === 'service_center') {
            return is_numeric($value) && in_array((int) $value, $ctx->serviceCenterIds, true);
        }

        if ($type === 'service_center_lead') {
            $targetScId = is_numeric($value) && (int) $value > 0 ? (int) $value : (int) ($proc->serviceCenterId ?? 0);
            if ($targetScId <= 0) {
                return false;
            }
            foreach ($ctx->effectiveUserIds as $effUid) {
                try {
                    if ($this->serviceCenterRepository->isUserLeadOfCenter($targetScId, (int) $effUid)) {
                        return true;
                    }
                } catch (Throwable) {
                }
            }
            return false;
        }

        if ($type === 'position') {
            return is_numeric($value) && in_array((int) $value, $ctx->positionIds, true);
        }

        return false;
    }

    /**
     * Prüft, ob der Benutzer die Teamleitungs-Hoheit für das federführende Service-Center der Beschaffung besitzt (F-095).
     */
    public function canLeadProcurementCenter(
        AppProcurementRequest $proc,
        ProcurementAccessContextDto $ctx,
    ): bool {
        if ($ctx->isAdmin) {
            return true;
        }
        if ($ctx->userId <= 0 || in_array('revisor', $ctx->matchedRoleSlugs, true)) {
            return false;
        }
        $scId = (int) ($proc->serviceCenterId ?? 0);
        if ($scId <= 0) {
            return false;
        }
        try {
            return $this->serviceCenterRepository->isUserLeadOfCenter($scId, $ctx->userId);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Prüft, ob ein Benutzer ein fremdes Prüf-Gate über das 4AP-Sonderrecht `approval.override`
     * entscheiden darf (unter Wahrung von Selbstfreigabesperre und Vertraulichkeits-Isolation, F-079).
     */
    public function canOverrideGate(
        AppProcurementGateInstance $gate,
        AppProcurementRequest $proc,
        ProcurementAccessContextDto $ctx,
    ): bool {
        if ($ctx->userId <= 0 || !$ctx->hasApprovalOverridePermission) {
            return false;
        }
        if (in_array('revisor', $ctx->matchedRoleSlugs, true)) {
            return false;
        }
        if ($gate->status === ProcurementGateStatus::SKIPPED_BY_CONDITION) {
            return false;
        }
        // Selbstfreigabesperre: Antragsteller darf fremde Prüf-Gates auch per Override nicht selbst entscheiden
        if ($proc->requesterUserId === $ctx->userId && strtolower(trim($gate->assigneeType)) !== 'requester') {
            return false;
        }

        // Isolation vertraulicher Service-Center (fail-closed)
        $isConfidentialRestricted = $this->isConfidentialCenterRestrictedForContext($proc->serviceCenterId, $ctx);
        if ($isConfidentialRestricted && !in_array((int) $proc->serviceCenterId, $ctx->serviceCenterIds, true)) {
            return false;
        }

        return true;
    }

    /**
     * Prüft, ob ein Benutzer eine Beschaffungsakte verwalten darf (ohne Vertraulichkeits-Umgehung, SA-C03).
     */
    public function canManageProcurement(
        AppProcurementRequest $proc,
        ProcurementAccessContextDto $ctx,
    ): bool {
        if ($ctx->userId <= 0 || in_array('revisor', $ctx->matchedRoleSlugs, true)) {
            return false;
        }
        if ($ctx->isAdmin) {
            return true;
        }
        if (!$ctx->hasManagePermission) {
            return false;
        }

        $isConfidentialRestricted = $this->isConfidentialCenterRestrictedForContext($proc->serviceCenterId, $ctx);
        if ($isConfidentialRestricted && !in_array((int) $proc->serviceCenterId, $ctx->serviceCenterIds, true)) {
            return false;
        }

        return true;
    }

    /**
     * Erzwingt Vertraulichkeits-Isolation sowie optional Teamleitungs-Hoheit für Verwaltungs- & Transitions-Aktionen (SA-C03).
     */
    public function canManageOrLeadProcurement(
        AppProcurementRequest $proc,
        ProcurementAccessContextDto $ctx,
        bool $requireLead = false,
    ): bool {
        if ($ctx->userId <= 0 || in_array('revisor', $ctx->matchedRoleSlugs, true)) {
            return false;
        }
        if ($ctx->isAdmin) {
            return true;
        }

        $isConfidentialRestricted = $this->isConfidentialCenterRestrictedForContext($proc->serviceCenterId, $ctx);
        if ($isConfidentialRestricted && !in_array((int) $proc->serviceCenterId, $ctx->serviceCenterIds, true)) {
            return false;
        }

        if ($requireLead) {
            return $this->canLeadProcurementCenter($proc, $ctx);
        }

        return $this->canManageProcurement($proc, $ctx);
    }

    public function isConfidentialCenterRestrictedForContext(?int $serviceCenterId, ProcurementAccessContextDto $ctx): bool
    {
        if ($serviceCenterId === null || $serviceCenterId <= 0) {
            return false;
        }
        if ($ctx->isAdmin || $ctx->hasServiceCenterViewAll) {
            return false;
        }
        try {
            $center = $this->serviceCenterRepository->findById($serviceCenterId);
            return $center !== null && $center->isConfidential;
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * Prüft, ob ein Benutzer ein bestimmtes Service-Center für einen Beschaffungsantrag
     * auswählen oder zuordnen darf (SA-AUD-H02: schützt vertrauliche Service-Center vor unberechtigter Auswahl).
     */
    public function canSelectServiceCenterForRequest(?int $serviceCenterId, ProcurementAccessContextDto $ctx): bool
    {
        if ($serviceCenterId === null || $serviceCenterId <= 0) {
            return true;
        }
        if (!$this->isConfidentialCenterRestrictedForContext($serviceCenterId, $ctx)) {
            return true;
        }
        return in_array($serviceCenterId, $ctx->serviceCenterIds, true);
    }

    /**
     * Prüft, ob ein Benutzer interne Kommentare, Anhänge, E-Mails und das vollständige Dossier
     * (`is_internal = 1`) einer Beschaffungsakte einsehen darf (SA-AUD-H02).
     *
     * Sicherheitsinvarianten:
     * - Reine Antragsteller-Gates (`assignee_type = 'requester'`) schalten NIEMALS interne Einträge frei.
     * - Globale Rechte (`procurement.manage` / `procurement.view.all`) umgehen bei vertraulichen SCs
     *   niemals die Center-Mitgliedschaft (außer für System-Admin, Revisor oder `service_center.view_all`).
     *
     * @param list<AppProcurementGateInstance> $gates
     */
    public function canSeeInternalEntries(
        AppProcurementRequest $proc,
        array $gates,
        ProcurementAccessContextDto $ctx,
    ): bool {
        if ($ctx->userId <= 0) {
            return false;
        }
        $isRevisor = $ctx->roleSlug === 'revisor' || in_array('revisor', $ctx->matchedRoleSlugs, true);
        if ($ctx->isAdmin || $isRevisor) {
            return true;
        }

        $isConfidentialRestricted = $this->isConfidentialCenterRestrictedForContext($proc->serviceCenterId, $ctx);
        $isMemberOfCenter = $proc->serviceCenterId !== null
            && $proc->serviceCenterId > 0
            && in_array((int) $proc->serviceCenterId, $ctx->serviceCenterIds, true);

        if ((!$isConfidentialRestricted || $isMemberOfCenter) && ($ctx->hasManagePermission || $ctx->hasViewAllPermission)) {
            return true;
        }

        if ($this->canLeadProcurementCenter($proc, $ctx)) {
            return true;
        }

        foreach ($gates as $gate) {
            if (strtolower(trim($gate->assigneeType)) === 'requester') {
                continue;
            }
            if ($this->isAuthorizedForGate($gate, $proc, $ctx)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Erzeugt ein Multi-DBMS-portables SQL-EXISTS-Prädikat mit eindeutigen benannten Parametern
     * für Listenabfragen (`AppProcurementRepository`) und die Globale Suche (`GlobalSearchService`).
     * Filtert auch für Administratoren und Inhaber von `approval.override` strikt auf echte Zuweisungen (F-079).
     *
     * @return array{sql: string, params: array<string, mixed>}
     */
    public function buildGateAccessSqlClause(
        ProcurementAccessContextDto $ctx,
        string $gateAlias = 'g',
        string $requestAlias = 'r',
        string $paramPrefix = 'pa',
        bool $onlyActionable = false,
    ): array {
        $params = [];
        $assigneeConditions = [];

        if ($ctx->effectiveUserIds !== []) {
            $userValPlaceholders = [];
            $reqValPlaceholders  = [];
            $reqUidPlaceholders  = [];
            foreach ($ctx->effectiveUserIds as $idx => $uid) {
                $pUser = ':' . $paramPrefix . '_u_' . $idx;
                $pReqV = ':' . $paramPrefix . '_rv_' . $idx;
                $pReqI = ':' . $paramPrefix . '_ri_' . $idx;
                $params[$pUser] = (string) $uid;
                $params[$pReqV] = (string) $uid;
                $params[$pReqI] = $uid;
                $userValPlaceholders[] = $pUser;
                $reqValPlaceholders[]  = $pReqV;
                $reqUidPlaceholders[]  = $pReqI;
            }
            $assigneeConditions[] = "({$gateAlias}.assignee_type = 'user' AND {$gateAlias}.assignee_value IN (" . implode(', ', $userValPlaceholders) . '))';
            $assigneeConditions[] = "({$gateAlias}.assignee_type = 'requester' AND ({$gateAlias}.assignee_value IN (" . implode(', ', $reqValPlaceholders) . ") OR {$requestAlias}.requester_user_id IN (" . implode(', ', $reqUidPlaceholders) . ')))';
        }

        if ($ctx->matchedRoleSlugs !== []) {
            $rolePlaceholders = [];
            foreach ($ctx->matchedRoleSlugs as $idx => $slug) {
                $pRole = ':' . $paramPrefix . '_role_' . $idx;
                $params[$pRole] = $slug;
                $rolePlaceholders[] = $pRole;
            }
            $roleCond = "({$gateAlias}.assignee_type = 'role' AND LOWER({$gateAlias}.assignee_value) IN (" . implode(', ', $rolePlaceholders) . ')';
            // SA-AUD-H02: Rollenbasierte Gate-Pools dürfen vertrauliche Service-Center nicht für Nicht-Mitglieder öffnen
            if (!$ctx->isAdmin && !$ctx->hasServiceCenterViewAll) {
                $scAlias = 'sc_conf_' . $paramPrefix;
                $confGuard = "({$requestAlias}.service_center_id IS NULL OR NOT EXISTS (SELECT 1 FROM service_centers {$scAlias} WHERE {$scAlias}.id = {$requestAlias}.service_center_id AND {$scAlias}.is_confidential = 1)";
                if ($ctx->serviceCenterIds !== []) {
                    $confScPlaceholders = [];
                    foreach ($ctx->serviceCenterIds as $idx => $scId) {
                        $pCSc = ':' . $paramPrefix . '_crsc_' . $idx;
                        $params[$pCSc] = $scId;
                        $confScPlaceholders[] = $pCSc;
                    }
                    $confGuard .= " OR {$requestAlias}.service_center_id IN (" . implode(', ', $confScPlaceholders) . ')';
                }
                $confGuard .= ')';
                $roleCond .= " AND {$confGuard}";
            }
            $roleCond .= ')';
            $assigneeConditions[] = $roleCond;
        }

        if ($ctx->serviceCenterIds !== []) {
            $scPlaceholders = [];
            foreach ($ctx->serviceCenterIds as $idx => $scId) {
                $pSc = ':' . $paramPrefix . '_sc_' . $idx;
                $params[$pSc] = (string) $scId;
                $scPlaceholders[] = $pSc;
            }
            $assigneeConditions[] = "({$gateAlias}.assignee_type = 'service_center' AND {$gateAlias}.assignee_value IN (" . implode(', ', $scPlaceholders) . '))';
        }

        if ($ctx->leadServiceCenterIds !== []) {
            $leadScPlaceholders = [];
            foreach ($ctx->leadServiceCenterIds as $idx => $scId) {
                $pLeadSc = ':' . $paramPrefix . '_lsc_' . $idx;
                $params[$pLeadSc] = (string) $scId;
                $leadScPlaceholders[] = $pLeadSc;
            }
            $assigneeConditions[] = "({$gateAlias}.assignee_type = 'service_center_lead' AND {$gateAlias}.assignee_value IN (" . implode(', ', $leadScPlaceholders) . '))';
        }

        if ($ctx->positionIds !== []) {
            $posPlaceholders = [];
            foreach ($ctx->positionIds as $idx => $posId) {
                $pPos = ':' . $paramPrefix . '_pos_' . $idx;
                $params[$pPos] = (string) $posId;
                $posPlaceholders[] = $pPos;
            }
            $assigneeConditions[] = "({$gateAlias}.assignee_type = 'position' AND {$gateAlias}.assignee_value IN (" . implode(', ', $posPlaceholders) . '))';
        }

        if ($assigneeConditions === []) {
            return ['sql' => '1 = 0', 'params' => []];
        }

        $statusFilter = $onlyActionable
            ? "{$gateAlias}.status IN ('pending', 'in_progress', 'clarification_requested')"
            : "{$gateAlias}.status <> 'skipped_by_condition'";

        $sql = "EXISTS (
            SELECT 1 FROM app_procurement_gate_instances {$gateAlias}
            WHERE {$gateAlias}.procurement_id = {$requestAlias}.id
              AND {$statusFilter}
              AND (" . implode(' OR ', $assigneeConditions) . ")
        )";

        return [
            'sql'    => $sql,
            'params' => $params,
        ];
    }
}
