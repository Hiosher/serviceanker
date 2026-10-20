<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\RequestEntitlementDto;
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
        $currentUserId = (int) Session::get('user_id', 1);
        $userPositions = $this->irmRepository->findUserPositions($currentUserId, onlyActive: true);
        $cis = $this->cmdbRepository->findAll();
        $allEntitlements = $this->irmRepository->findAllEntitlements(onlyActive: true);
        $allUsers = $this->userRepository->findAll();

        View::render('irm/request_index', [
            'userPositions'   => $userPositions,
            'cis'             => $cis,
            'allEntitlements' => $allEntitlements,
            'allUsers'        => $allUsers,
            'currentUserId'   => $currentUserId,
            'pageTitle'       => 'Berechtigung anfordern – Service-Katalog',
        ]);
    }

    public function store(Request $request): void
    {
        $currentUserId = (int) Session::get('user_id', 1);
        $targetUserId = (int) $request->input('target_user_id', $currentUserId);
        $ciId = (int) $request->input('ci_id', 0);
        $entitlementId = (int) $request->input('entitlement_id', 0);
        $validityType = (string) $request->input('validity_type', 'permanent');
        $validUntil = $request->input('valid_until') ? (string) $request->input('valid_until') : null;
        $justification = (string) $request->input('justification', '');

        $dto = new RequestEntitlementDto(
            requesterId:   $currentUserId,
            targetUserId:  $targetUserId,
            ciId:          $ciId,
            entitlementId: $entitlementId,
            validityType:  $validityType,
            validUntil:    $validUntil,
            justification: $justification,
            ipAddress:     $request->ip(),
            userAgent:     $request->userAgent(),
        );

        try {
            $result = $this->irmService->requestEntitlement($dto);

            $msg = $result['is_exception']
                ? 'Sonderberechtigung beantragt. 4-Augen-Freigabe (Vorgesetzter + Fachverantwortlicher) wurde gestartet.'
                : 'Sollberechtigung beantragt. Freigabeworkflow wurde an die Führungskraft übermittelt.';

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
        $currentUserId = (int) Session::get('user_id', 1);
        $userPositions = $this->irmRepository->findUserPositions($currentUserId, onlyActive: false);
        $userEntitlements = $this->irmRepository->findUserEntitlements($currentUserId);

        View::render('irm/my_access', [
            'userPositions'    => $userPositions,
            'userEntitlements' => $userEntitlements,
            'pageTitle'        => 'Meine Berechtigungen & Stellen – IRM',
        ]);
    }

    public function teamAccess(Request $request): void
    {
        $currentUserId = (int) Session::get('user_id', 1);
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
            'pageTitle'   => 'Team-Berechtigungen (Führungskräfte-Einsicht) – IRM',
        ]);
    }
}
