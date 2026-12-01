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
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, 'Fehlende Anmeldung.');
            return;
        }
        $userPositions = $this->irmRepository->findUserPositions($currentUserId, onlyActive: true);
        $allPositions = $this->irmRepository->findAllPositions(onlyActive: true);
        $cis = $this->cmdbRepository->findAll();
        $allEntitlements = $this->irmRepository->findAllEntitlements(onlyActive: true);
        $allUsers = $this->userRepository->findAll();
        $selectedCiId = (int) $request->input('ci_id', 0);

        View::render('irm/request_index', [
            'userPositions'   => $userPositions,
            'allPositions'    => $allPositions,
            'cis'             => $cis,
            'allEntitlements' => $allEntitlements,
            'allUsers'        => $allUsers,
            'currentUserId'   => $currentUserId,
            'selectedCiId'    => $selectedCiId,
            'pageTitle'       => 'Berechtigung anfordern – Service-Katalog',
        ]);
    }

    public function store(Request $request): void
    {
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, 'Fehlende Anmeldung.');
            return;
        }
        $recipientType = (string) $request->input('recipient_type', 'position');
        $ciId = (int) $request->input('ci_id', 0);
        $entitlementId = (int) $request->input('entitlement_id', 0);
        $validityType = (string) $request->input('validity_type', 'permanent');
        $validUntil = $request->input('valid_until') ? (string) $request->input('valid_until') : null;
        $justification = (string) $request->input('justification', '');

        if ($ciId <= 0) {
            Session::flash('error', 'Bitte wähle eine Anwendung / ein System (CI) aus.');
            Response::redirect('/irm/request');
            return;
        }

        if ($entitlementId <= 0) {
            Session::flash('error', 'Bitte wähle eine gültige Berechtigung oder Rolle aus.');
            Response::redirect('/irm/request');
            return;
        }

        $targetPositionId = null;
        $targetUserId = null;
        $exceptionJustification = null;

        if ($recipientType === 'user') {
            $targetUserId = (int) $request->input('target_user_id', 0);
            if ($targetUserId <= 0) {
                Session::flash('error', 'Bitte wähle eine Person als Berechtigungsempfänger aus.');
                Response::redirect('/irm/request');
                return;
            }
            $exceptionJustification = trim((string) $request->input('exception_justification', ''));
            if (strlen($exceptionJustification) < 5) {
                Session::flash('error', 'Für personengebundene Sonderrechte ist eine gesonderte Ausnahmebegründung erforderlich (mind. 5 Zeichen).');
                Response::redirect('/irm/request');
                return;
            }
        } else {
            $recipientType = 'position';
            $targetPositionId = (int) $request->input('target_position_id', 0);
            if ($targetPositionId <= 0) {
                Session::flash('error', 'Bitte wähle eine organisatorische Stelle als Berechtigungsempfänger aus.');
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

            $msg = $result['is_exception']
                ? 'Sonderberechtigung beantragt. 4-Augen-Freigabe (Vorgesetzter + Fachverantwortlicher) wurde gestartet.'
                : 'Berechtigungsantrag für organisatorische Stelle eingereicht. Genehmigungsworkflow wurde gestartet.';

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
            Response::abort($request, 403, 'Fehlende Anmeldung.');
            return;
        }
        $userPositions = $this->irmRepository->findUserPositions($currentUserId, onlyActive: false);
        $userEntitlements = $this->irmRepository->findUserEntitlements($currentUserId);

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
            'userPositions'    => $userPositions,
            'userEntitlements' => $userEntitlements,
            'responsibleCis'   => $responsibleCis,
            'pageTitle'        => 'Meine Berechtigungen, Stellen & CI-Verantwortungen – IRM',
        ]);
    }

    public function teamAccess(Request $request): void
    {
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, 'Fehlende Anmeldung.');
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
            'pageTitle'   => 'Team-Berechtigungen (Führungskräfte-Einsicht) – IRM',
        ]);
    }
}
