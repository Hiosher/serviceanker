<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\PaginationDto;
use App\DTOs\RequestEntitlementDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\UserRepository;
use App\Services\IrmService;
use Throwable;

final readonly class AccessRequestController
{
    public function __construct(
        private IrmService $irmService,
        private IrmRepository $irmRepository,
        private CmdbRepository $cmdbRepository,
        private UserRepository $userRepository,
    ) {}

    public function index(Request $request): void
    {
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }
        $userPositions = $this->irmRepository->findUserPositions($currentUserId, onlyActive: true);
        $allowedPositionIds = $this->resolveAllowedPositionIds($currentUserId, $userPositions);
        $allowedUserIds = $this->resolveAllowedUserIds($currentUserId, $userPositions);

        $allPositions = array_values(array_filter(
            $this->irmRepository->findAllPositions(onlyActive: true),
            static fn(\App\Models\OrgPosition $pos): bool => $allowedPositionIds === null || in_array($pos->id, $allowedPositionIds, true)
        ));
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $hasGlobalCenterView = $roleSlug === 'admin' || Session::hasPermission('service_center.view_all');
        // SA-AUD-H03: Vertrauliche Service-Center-Entitlements im Self-Service-Katalog vor Nicht-Mitgliedern verbergen
        $allEntitlements = array_values(array_filter(
            $this->irmRepository->findAllEntitlements(onlyActive: true),
            fn(\App\Models\IrmEntitlement $ent): bool => $this->irmService->canUserAccessEntitlementInCatalog(
                $ent,
                $currentUserId,
                $roleSlug,
                $hasGlobalCenterView
            )
        ));

        // Nur CIs anbieten, denen mindestens eine aktive Berechtigung zugeordnet ist (F-100)
        $ciIdsWithEntitlements = [];
        foreach ($allEntitlements as $ent) {
            $ciIdsWithEntitlements[$ent->ciId] = true;
        }
        $cis = array_values(array_filter(
            $this->cmdbRepository->findAll(),
            static fn(\App\Models\ConfigurationItem $ci): bool => isset($ciIdsWithEntitlements[$ci->id])
        ));

        // SA-H05: Nur aktive, nicht anonymisierte Benutzer innerhalb des erlaubten Scopes laden
        $allUsers = array_values(array_filter(
            $this->userRepository->findAll(),
            static fn(\App\Models\User $u): bool => $u->isActive
                && !$u->isAnonymized
                && ($allowedUserIds === null || in_array($u->id, $allowedUserIds, true))
        ));
        $selectedCiId = (int) $request->input('ci_id', 0);
        if ($selectedCiId > 0 && !isset($ciIdsWithEntitlements[$selectedCiId])) {
            $selectedCiId = 0;
        }

        // F-133: Metadaten für Live-Hinweis bei Fachverantwortlichen-Selbstvergabe im Antragsformular
        $allowBusinessOwnerSelfGrant = $this->irmService->isBusinessOwnerSelfGrantAllowed();
        $selfPositionIds = array_values(array_unique(array_map(
            static fn(\App\Models\UserPosition $up): int => $up->positionId,
            $userPositions
        )));
        $businessOwnerCiMeta = [];
        foreach ($cis as $ciItem) {
            if ($this->irmService->isBusinessOwnerOfCi($ciItem, $currentUserId)) {
                $amStatus = $this->irmService->resolveAccessManagerStatusForSelfGrant($ciItem, $currentUserId);
                $businessOwnerCiMeta[(string) $ciItem->id] = [
                    'am_configured'    => $amStatus['configured'],
                    'am_distinct'      => $amStatus['distinct_user_id'] !== null,
                    'am_same_as_actor' => $amStatus['is_same_as_actor'],
                ];
            }
        }

        View::render('irm/request_index', [
            'userPositions'               => $userPositions,
            'allPositions'                => $allPositions,
            'cis'                         => $cis,
            'allEntitlements'             => $allEntitlements,
            'allUsers'                    => $allUsers,
            'currentUserId'               => $currentUserId,
            'selectedCiId'                => $selectedCiId,
            'allowBusinessOwnerSelfGrant' => $allowBusinessOwnerSelfGrant,
            'selfPositionIds'             => $selfPositionIds,
            'businessOwnerCiMeta'         => $businessOwnerCiMeta,
            'pageTitle'                   => Translator::trans('irm.page_titles.request_index'),
        ]);
    }

    /**
     * Liefert für den im Antragsformular gewählten Empfänger (Stelle oder Einzelperson)
     * die bereits vergebenen bzw. laufend beantragten Berechtigungen als JSON-Map (F-104).
     */
    public function recipientEntitlements(Request $request): void
    {
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::jsonError(Translator::trans('irm.messages.missing_login'), 403);
            return;
        }

        $recipientType = trim((string) $request->input('recipient_type', ''));
        $recipientId = (int) $request->input('recipient_id', 0);

        if (!in_array($recipientType, ['position', 'user'], true) || $recipientId <= 0) {
            Response::jsonError(Translator::trans('irm.messages.request_invalid_recipient'), 400);
            return;
        }

        // SA-H05: IDOR-Schutz — Empfänger muss innerhalb des autorisierten Scopes des aktuellen Benutzers liegen
        if (!$this->canAccessRecipient($currentUserId, $recipientType, $recipientId)) {
            Response::jsonError(Translator::trans('irm.messages.not_authenticated'), 403);
            return;
        }

        try {
            $statuses = $this->irmService->getRecipientEntitlementStatuses($recipientType, $recipientId);
        } catch (NotFoundException $e) {
            Response::jsonError($e->getMessage(), 404);
            return;
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 400);
            return;
        } catch (Throwable) {
            Response::jsonError(Translator::trans('irm.messages.request_recipient_load_error'), 500);
            return;
        }

        $statusMap = [];
        foreach ($statuses as $entId => $status) {
            $statusMap[(string) $entId] = $status;
        }

        Response::jsonSuccess([
            'recipient_type'       => $recipientType,
            'recipient_id'         => $recipientId,
            'entitlement_statuses' => (object) $statusMap,
        ]);
    }

    public function store(Request $request): void
    {
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }
        $recipientType = (string) $request->input('recipient_type', 'position');
        $ciId = (int) $request->input('ci_id', 0);
        $entitlementId = (int) $request->input('entitlement_id', 0);
        $validityType = (string) $request->input('validity_type', 'permanent');
        $validUntil = $request->input('valid_until') ? (string) $request->input('valid_until') : null;
        $justification = (string) $request->input('justification', '');

        $targetPositionId = null;
        $targetUserId = null;
        $exceptionJustification = null;

        if ($recipientType === 'user') {
            $targetUserId = (int) $request->input('target_user_id', 0);
            if ($targetUserId <= 0) {
                Session::flash('error', Translator::trans('irm.messages.request_select_user'));
                Response::redirect('/irm/request');
                return;
            }
            if (!$this->canAccessRecipient($currentUserId, 'user', $targetUserId)) {
                Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
                return;
            }
        } else {
            $recipientType = 'position';
            $targetPositionId = (int) $request->input('target_position_id', 0);
            if ($targetPositionId <= 0) {
                Session::flash('error', Translator::trans('irm.messages.request_select_position'));
                Response::redirect('/irm/request');
                return;
            }
            if (!$this->canAccessRecipient($currentUserId, 'position', $targetPositionId)) {
                Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
                return;
            }
        }

        if ($ciId <= 0) {
            Session::flash('error', Translator::trans('irm.messages.request_select_ci'));
            Response::redirect('/irm/request');
            return;
        }

        if ($entitlementId <= 0) {
            Session::flash('error', Translator::trans('irm.messages.request_select_entitlement'));
            Response::redirect('/irm/request');
            return;
        }

        if ($recipientType === 'user') {
            $exceptionJustification = trim((string) $request->input('exception_justification', ''));
            if (strlen($exceptionJustification) < 5) {
                Session::flash('error', Translator::trans('irm.messages.request_exception_justification_required'));
                Response::redirect('/irm/request');
                return;
            }
        }

        $dto = new RequestEntitlementDto(
            requesterId:            $currentUserId,
            targetUserId:           $targetUserId,
            ciId:                   $ciId,
            entitlementId:          $entitlementId,
            validityType:           $validityType,
            validUntil:             $validUntil,
            justification:          $justification,
            targetPositionId:       $targetPositionId,
            recipientType:          $recipientType,
            exceptionJustification: $exceptionJustification,
            ipAddress:              $request->ip(),
            userAgent:              $request->userAgent(),
        );

        try {
            $result = $this->irmService->requestEntitlement($dto);

            if (!empty($result['force_manual_ticket'])) {
                $msg = Translator::trans('irm.self_grant.flash_request_submitted_manual');
            } else {
                $msg = $result['is_exception']
                    ? Translator::trans('irm.messages.request_exception_submitted')
                    : Translator::trans('irm.messages.request_position_submitted');
            }

            Session::flash('success', $msg);
            Response::redirect('/tickets/' . $result['ticket_id']);
            return;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/request');
    }

    public function myAccess(Request $request): void
    {
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }
        $userPositions = $this->irmRepository->findUserPositions($currentUserId, onlyActive: false);
        $allUserEntitlements = $this->irmRepository->findUserEntitlements($currentUserId);
        $pagedEntitlements = PaginationDto::paginateArray(
            allItems:     $allUserEntitlements,
            request:      $request,
            basePath:     '/irm/my-access',
            pageParam:    'ent_page',
            perPageParam: 'ent_per_page',
            fragment:     'my-access-entitlements',
        );

        // Aktive Stellen des Benutzers ermitteln (für User -> Stelle -> CI Auflösung)
        $today = date('Y-m-d');
        $activePositionIds = [];
        foreach ($userPositions as $up) {
            $isNotExpired = ($up->validUntil === null || $up->validUntil === '' || $up->validUntil >= $today);
            $isStarted = ($up->validFrom === null || $up->validFrom === '' || $up->validFrom <= $today);
            if ($isNotExpired && $isStarted) {
                $activePositionIds[] = (int) $up->positionId;
            }
        }

        $responsibleCis = $this->cmdbRepository->findResponsibleCisForUser($currentUserId, $activePositionIds);

        View::render('irm/my_access', [
            'userPositions'          => $userPositions,
            'userEntitlements'       => $pagedEntitlements['items'],
            'entitlementsPagination' => $pagedEntitlements['pagination'],
            'responsibleCis'         => $responsibleCis,
            'pageTitle'              => Translator::trans('irm.page_titles.my_access'),
        ]);
    }

    public function teamAccess(Request $request): void
    {
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }
        // Ermitteln welche Stellen der aktuelle User führt
        $positions = $this->irmRepository->findAllPositions(onlyActive: true);
        $supervisedPositionIds = [];
        // User's own positions
        $myPositions = $this->irmRepository->findUserPositions($currentUserId, onlyActive: true);
        $myPosIds = array_map(static fn($p) => $p->positionId, $myPositions);

        foreach ($positions as $pos) {
            if ($pos->supervisorPositionId !== null && in_array($pos->supervisorPositionId, $myPosIds, true)) {
                $supervisedPositionIds[] = $pos->id;
            }
        }

        $teamMembers = [];
        foreach ($supervisedPositionIds as $posId) {
            $members = $this->irmRepository->findUsersByPosition($posId, onlyActive: true);
            foreach ($members as $m) {
                if (!isset($teamMembers[$m->userId])) {
                    $teamMembers[$m->userId] = [
                        'user_position' => $m,
                        'entitlements'  => $this->irmRepository->findUserEntitlements($m->userId),
                    ];
                }
            }
        }

        View::render('irm/team_access', [
            'teamMembers' => $teamMembers,
            'pageTitle'   => Translator::trans('irm.page_titles.team_access'),
        ]);
    }

    private function hasGlobalIrmRecipientScope(): bool
    {
        return (string) Session::get('role_slug', 'requester') === 'admin'
            || Session::hasPermission('irm.admin')
            || Session::hasPermission('irm.audit.view')
            || Session::hasPermission('irm.positions.manage');
    }

    private function hasSupervisorTeamScope(): bool
    {
        return Session::hasPermission('irm.team.view_rights')
            || Session::hasPermission('irm.requests.approve_supervisor');
    }

    /**
     * Ermittelt die erlaubten Stellen-IDs für die Antrags- und Empfängerabfrage (`null` = unbeschränkt, SA-H05).
     *
     * @param list<\App\Models\UserPosition> $userPositions
     * @return list<int>|null
     */
    private function resolveAllowedPositionIds(int $currentUserId, array $userPositions): ?array
    {
        if ($this->hasGlobalIrmRecipientScope()) {
            return null;
        }

        $allowed = [];
        foreach ($userPositions as $up) {
            if ($up->positionId > 0) {
                $allowed[$up->positionId] = true;
            }
        }

        if ($this->hasSupervisorTeamScope() && $allowed !== []) {
            foreach ($this->findTransitiveSubordinatePositionIds(array_keys($allowed)) as $subPosId) {
                $allowed[$subPosId] = true;
            }
        }

        return array_values(array_map('intval', array_keys($allowed)));
    }

    /**
     * Ermittelt die erlaubten Benutzer-IDs für die Antrags- und Empfängerabfrage (`null` = unbeschränkt, SA-H05).
     *
     * @param list<\App\Models\UserPosition> $userPositions
     * @return list<int>|null
     */
    private function resolveAllowedUserIds(int $currentUserId, array $userPositions): ?array
    {
        if ($this->hasGlobalIrmRecipientScope()) {
            return null;
        }

        $allowed = [$currentUserId => true];

        if ($this->hasSupervisorTeamScope()) {
            $myPosIds = array_values(array_filter(
                array_map(static fn($p): int => (int) $p->positionId, $userPositions),
                static fn(int $id): bool => $id > 0
            ));
            foreach ($this->findTransitiveSubordinatePositionIds($myPosIds) as $subPosId) {
                foreach ($this->irmRepository->findUsersByPosition($subPosId, onlyActive: true) as $member) {
                    if ($member->userId > 0) {
                        $allowed[$member->userId] = true;
                    }
                }
            }
        }

        return array_values(array_map('intval', array_keys($allowed)));
    }

    /**
     * @param list<int> $rootPositionIds
     * @return list<int>
     */
    private function findTransitiveSubordinatePositionIds(array $rootPositionIds): array
    {
        if ($rootPositionIds === []) {
            return [];
        }

        $positions = $this->irmRepository->findAllPositions(onlyActive: true);
        $childrenBySupervisor = [];
        foreach ($positions as $pos) {
            if ($pos->supervisorPositionId !== null && $pos->supervisorPositionId > 0) {
                $childrenBySupervisor[$pos->supervisorPositionId][] = $pos->id;
            }
        }

        $visited = array_fill_keys($rootPositionIds, true);
        $queue = $rootPositionIds;
        $subordinates = [];

        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($childrenBySupervisor[$current] ?? [] as $childId) {
                if (!isset($visited[$childId])) {
                    $visited[$childId] = true;
                    $subordinates[] = $childId;
                    $queue[] = $childId;
                }
            }
        }

        return $subordinates;
    }

    private function canAccessRecipient(int $currentUserId, string $recipientType, int $recipientId): bool
    {
        if ($this->hasGlobalIrmRecipientScope()) {
            return true;
        }

        $userPositions = $this->irmRepository->findUserPositions($currentUserId, onlyActive: true);
        if ($recipientType === 'user') {
            $allowedUsers = $this->resolveAllowedUserIds($currentUserId, $userPositions);
            return $allowedUsers === null || in_array($recipientId, $allowedUsers, true);
        }

        if ($recipientType === 'position') {
            $allowedPositions = $this->resolveAllowedPositionIds($currentUserId, $userPositions);
            return $allowedPositions === null || in_array($recipientId, $allowedPositions, true);
        }

        return false;
    }
}
