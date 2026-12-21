<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AuthorizationException;
use App\Models\ServiceCenter;
use App\Models\User;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use Throwable;

/**
 * Zentraler Fail-Closed-Governance-Service für Service-Center-Sichtbarkeit und Teamlead-Mandate (F-095 / F-002).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Hybrid-Modell „Fähigkeit × Mandat“: Globales RBAC definiert die Fähigkeits-Obergrenze; das explizite
 *   Service-Center-Mandat (`member_role = 'lead'`) steuert, für welche Center Leitungsrechte wirksam sind.
 * - Trennt strikt den echten System-Administrator (`role_slug === 'admin'`) von `base_role = 'admin'`.
 * - Fail-Closed bei fehlendem Mandat, ungültiger `userId`, Read-Only-Revisor oder Datenbankfehlern (`[]`/`false`).
 * - Verhindert RBAC-Bypass: Ein SC-Lead ohne passende RBAC-Berechtigung erhält niemals implizite Rechte.
 */
final readonly class ServiceCenterScopeService
{
    /**
     * SC-bezogene Leitungsberechtigungen, anhand derer in der SC-Administration signalisiert wird,
     * ob ein als Teamleitung ausgewählter Benutzer globale Leitungsrechte besitzt.
     *
     * @var list<string>
     */
    public const LEAD_SCOPED_PERMISSIONS = [
        'sla.override',
        'canned_response.manage',
        'macro.manage',
        'template.manage',
        'service_status.manage',
        'csat.view',
        'mail_monitor.view',
        'mail_queue.manage',
        'report.view',
        'report.export',
        'major_incident.declare',
        'major_incident.manage',
        'major_incident.broadcast',
        'major_incident.close',
        'problem.close',
        'change.manage',
        'change.approve_emergency',
        'procurement.manage',
        'procurement.gate.assign',
        'procurement.gate.adhoc',
        'procurement.gate.reopen',
        'procurement.reporting',
        'vulnerability.report',
    ];

    public function __construct(
        private ServiceCenterRepository $serviceCenterRepository,
        private ?UserRepository $userRepository = null,
    ) {}

    /**
     * Liefert die für den Benutzer zugänglichen Service-Center-IDs (`agent` + `lead`).
     * Rückgabe `null` = uneingeschränkte Sicht (System-Admin, Revisor oder `service_center.view_all`).
     * Fail-Closed (`[]`) bei Fehler oder fehlender Zuordnung.
     *
     * @param list<string> $permissions
     * @return list<int>|null
     */
    public function resolveAccessibleCenterIds(
        int $userId,
        string $roleSlug,
        array $permissions = [],
        bool $isReadOnlyRevisor = false,
    ): ?array {
        if ($userId <= 0) {
            return [];
        }

        if (
            $roleSlug === 'admin'
            || $roleSlug === 'revisor'
            || $isReadOnlyRevisor
            || in_array('service_center.view_all', $permissions, true)
        ) {
            return null;
        }

        try {
            $centers = $this->serviceCenterRepository->findCentersForUser($userId);
            return array_values(array_unique(array_map(static fn(ServiceCenter $c): int => $c->id, $centers)));
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Liefert ausschließlich die Service-Center-IDs, in denen der Benutzer als Teamleitung (`lead`)
     * geführt ist. Rückgabe `null` ausschließlich für echten System-Admin (`role_slug === 'admin'`).
     * Fail-Closed (`[]`) für Revisoren, fehlendes Mandat oder Datenbankfehler.
     *
     * @return list<int>|null
     */
    public function resolveLeadCenterIds(
        int $userId,
        string $roleSlug,
        bool $isReadOnlyRevisor = false,
    ): ?array {
        if ($userId <= 0 || $isReadOnlyRevisor || $roleSlug === 'revisor') {
            return [];
        }

        // Nur echter System-Admin (`role_slug === 'admin'`, nicht `base_role`) hat globale Leitungs-Hoheit
        if ($roleSlug === 'admin') {
            return null;
        }

        try {
            $centers = $this->serviceCenterRepository->findLeadCentersForUser($userId);
            return array_values(array_unique(array_map(static fn(ServiceCenter $c): int => $c->id, $centers)));
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Liefert die aktiven ServiceCenter-Objekte, in denen der Benutzer Teamleitung ist
     * (für System-Admin alle aktiven Center; für Revisoren oder Fehlerfall leer).
     *
     * @return list<ServiceCenter>
     */
    public function resolveLeadCenters(
        int $userId,
        string $roleSlug,
        bool $isReadOnlyRevisor = false,
    ): array {
        if ($userId <= 0 || $isReadOnlyRevisor || $roleSlug === 'revisor') {
            return [];
        }

        try {
            if ($roleSlug === 'admin') {
                return $this->serviceCenterRepository->findAllActive();
            }

            return $this->serviceCenterRepository->findLeadCentersForUser($userId);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Prüft fail-closed, ob der Benutzer das Service-Center `$serviceCenterId` leiten darf.
     */
    public function canLeadCenter(
        int $userId,
        string $roleSlug,
        int $serviceCenterId,
        bool $isReadOnlyRevisor = false,
    ): bool {
        if ($userId <= 0 || $serviceCenterId <= 0 || $isReadOnlyRevisor || $roleSlug === 'revisor') {
            return false;
        }

        if ($roleSlug === 'admin') {
            return true;
        }

        try {
            return $this->serviceCenterRepository->isUserLeadOfCenter($serviceCenterId, $userId);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Erzwingt kumulativ RBAC-Berechtigung, Nicht-Revisor-Status und SC-Lead-Mandat (F-095).
     * Globale Objekte (`$serviceCenterId === null`) bleiben dem System-Admin vorbehalten.
     *
     * @param list<string>|null $permissions Optional vorab geladene Permission-Slugs; bei null Nachladen über UserRepository
     * @throws AuthorizationException
     */
    public function assertCanLeadCenter(
        int $userId,
        string $roleSlug,
        ?int $serviceCenterId,
        string $requiredPermission,
        ?array $permissions = null,
        bool $isReadOnlyRevisor = false,
    ): void {
        if ($isReadOnlyRevisor || $roleSlug === 'revisor') {
            throw new AuthorizationException('Schreibschutz aktiv: Prüfer dürfen keine Leitungsaktionen ausführen.');
        }

        if ($userId <= 0) {
            throw new AuthorizationException('Zugriff verweigert: Keine gültige Benutzersitzung vorhanden.');
        }

        if ($roleSlug === 'admin') {
            return;
        }

        $effectivePermissions = $this->resolveEffectivePermissions($userId, $permissions);
        if (!in_array($requiredPermission, $effectivePermissions, true)) {
            throw new AuthorizationException(
                "Dir fehlt die erforderliche Berechtigung '{$requiredPermission}' für diese Leitungsaktion."
            );
        }

        if ($serviceCenterId === null || $serviceCenterId <= 0) {
            throw new AuthorizationException(
                'Globale Einträge ohne Service-Center-Zuordnung sind Administratoren vorbehalten.'
            );
        }

        if (!$this->canLeadCenter($userId, $roleSlug, $serviceCenterId, $isReadOnlyRevisor)) {
            throw new AuthorizationException(
                'Du bist in diesem Service-Center nicht als Teamleitung eingetragen und darfst diese Leitungsaktion hier nicht ausführen.'
            );
        }
    }

    /**
     * Prüft ohne Exception, ob ein Benutzer sowohl die RBAC-Berechtigung als auch das SC-Lead-Mandat besitzt.
     *
     * @param list<string>|null $permissions
     */
    public function canPerformLeadAction(
        int $userId,
        string $roleSlug,
        ?int $serviceCenterId,
        string $requiredPermission,
        ?array $permissions = null,
        bool $isReadOnlyRevisor = false,
    ): bool {
        try {
            $this->assertCanLeadCenter(
                userId:            $userId,
                roleSlug:          $roleSlug,
                serviceCenterId:   $serviceCenterId,
                requiredPermission:$requiredPermission,
                permissions:       $permissions,
                isReadOnlyRevisor: $isReadOnlyRevisor,
            );
            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    /**
     * Löst alle aktiven, nicht-anonymisierten, nicht-schreibgeschützten SC-Teamlead-Benutzer
     * für Eskalationen, Genehmigungen und Ansprechpartner-Anzeigen auf (F-095).
     *
     * @return list<User>
     */
    public function resolveActiveCenterLeadUsers(int $serviceCenterId): array
    {
        if ($serviceCenterId <= 0 || $this->userRepository === null) {
            return [];
        }

        try {
            $leadIds = $this->serviceCenterRepository->findLeadUserIds($serviceCenterId);
        } catch (Throwable) {
            return [];
        }

        $users = [];
        $seen  = [];
        foreach ($leadIds as $uid) {
            if ($uid <= 0 || isset($seen[$uid])) {
                continue;
            }
            $seen[$uid] = true;
            try {
                $user = $this->userRepository->findById($uid);
            } catch (Throwable) {
                continue;
            }
            if ($user !== null && $this->isUserEligibleAsCenterLead($user)) {
                $users[] = $user;
            }
        }

        return $users;
    }

    /**
     * Prüft, ob ein Benutzer grundsätzlich als SC-Teamlead zugelassen ist
     * (aktiv, nicht anonymisiert, Staff-Basistyp, nicht schreibgeschützter Revisor).
     */
    public function isUserEligibleAsCenterLead(User $user): bool
    {
        return $user->isActive
            && !$user->isAnonymized
            && $user->role->isStaff()
            && !$user->role->isReadOnly();
    }

    /**
     * Prüft, ob eine Berechtigungsliste mindestens eine SC-gebundene Leitungsberechtigung enthält.
     *
     * @param list<string> $permissions
     */
    public function hasAnyLeadPermission(array $permissions): bool
    {
        return array_intersect($permissions, self::LEAD_SCOPED_PERMISSIONS) !== [];
    }

    /**
     * @param list<string>|null $permissions
     * @return list<string>
     */
    private function resolveEffectivePermissions(int $userId, ?array $permissions): array
    {
        if ($permissions !== null) {
            return $permissions;
        }

        if ($this->userRepository === null) {
            return [];
        }

        try {
            $user = $this->userRepository->findById($userId);
            if ($user === null || !$user->isActive || $user->isAnonymized || $user->role->isReadOnly()) {
                return [];
            }

            return $this->userRepository->findPermissionSlugsByRoleId($user->roleId);
        } catch (Throwable) {
            return [];
        }
    }
}
