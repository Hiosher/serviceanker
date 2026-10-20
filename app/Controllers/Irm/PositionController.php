<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\AssignUserPositionDto;
use App\DTOs\CreateOrgPositionDto;
use App\DTOs\UpdateOrgPositionDto;
use App\Exceptions\ValidationException;
use App\Repositories\IrmRepository;
use App\Repositories\UserRepository;
use App\Services\IrmService;
use Throwable;

final readonly class PositionController
{
    public function __construct(
        private IrmService $irmService,
        private IrmRepository $irmRepository,
        private UserRepository $userRepository,
    ) {}

    public function index(Request $request): void
    {
        $positions = $this->irmRepository->findAllPositions();

        View::render('irm/positions_index', [
            'positions' => $positions,
            'pageTitle' => 'Organisatorische Stellen – Identity & Rights Management',
        ]);
    }

    public function show(Request $request, string $id): void
    {
        $positionId = (int) $id;
        $position = $this->irmRepository->findPositionById($positionId);
        if ($position === null) {
            Session::flash('error', "Stelle #{$positionId} nicht gefunden.");
            Response::redirect('/irm/positions');
            return;
        }

        $allPositions = $this->irmRepository->findAllPositions();
        $assignedUsers = $this->irmRepository->findUsersByPosition($positionId, onlyActive: false);
        $sollEntitlements = $this->irmRepository->findEntitlementsForPosition($positionId);
        $allEntitlements = $this->irmRepository->findAllEntitlements(onlyActive: true);
        $allUsers = $this->userRepository->findAll();
        $supervisor = $this->irmRepository->findSupervisorUserForPosition($positionId);

        View::render('irm/positions_show', [
            'position'         => $position,
            'allPositions'     => $allPositions,
            'assignedUsers'    => $assignedUsers,
            'sollEntitlements' => $sollEntitlements,
            'allEntitlements'  => $allEntitlements,
            'allUsers'         => $allUsers,
            'supervisor'       => $supervisor,
            'pageTitle'        => "Stelle: {$position->name} ({$position->code})",
        ]);
    }

    public function store(Request $request): void
    {
        $supervisorIdRaw = trim((string) $request->input('supervisor_position_id', ''));
        $supervisorId = $supervisorIdRaw !== '' ? (int) $supervisorIdRaw : null;

        $dto = new CreateOrgPositionDto(
            name:                 (string) $request->input('name', ''),
            code:                 (string) $request->input('code', ''),
            description:          $request->input('description') ? (string) $request->input('description') : null,
            department:           $request->input('department') ? (string) $request->input('department') : null,
            supervisorPositionId: $supervisorId,
            isActive:             (bool) $request->input('is_active', true),
        );

        $actorUserId = (int) Session::get('user_id', 1);

        try {
            $created = $this->irmService->createPosition(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', "Stelle '{$created->name}' erfolgreich angelegt.");
            Response::redirect('/irm/positions/' . $created->id);
            return;
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Erstellen der Stelle: ' . $e->getMessage());
        }

        Response::redirect('/irm/positions');
    }

    public function update(Request $request, string $id): void
    {
        $positionId = (int) $id;
        $supervisorIdRaw = trim((string) $request->input('supervisor_position_id', ''));
        $supervisorId = $supervisorIdRaw !== '' ? (int) $supervisorIdRaw : null;

        $dto = new UpdateOrgPositionDto(
            id:                   $positionId,
            name:                 (string) $request->input('name', ''),
            code:                 (string) $request->input('code', ''),
            description:          $request->input('description') ? (string) $request->input('description') : null,
            department:           $request->input('department') ? (string) $request->input('department') : null,
            supervisorPositionId: $supervisorId,
            isActive:             (bool) $request->input('is_active', 0),
        );

        $actorUserId = (int) Session::get('user_id', 1);

        try {
            $updated = $this->irmService->updatePosition(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', "Stelle '{$updated->name}' erfolgreich aktualisiert.");
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/positions/' . $positionId);
    }

    public function delete(Request $request, string $id): void
    {
        $positionId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 1);

        try {
            $this->irmService->deletePosition($positionId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', 'Stelle erfolgreich gelöscht.');
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/irm/positions/' . $positionId);
            return;
        }

        Response::redirect('/irm/positions');
    }

    public function assignUser(Request $request, string $id): void
    {
        $positionId = (int) $id;
        $userId = (int) $request->input('user_id', 0);
        $isPrimary = (bool) $request->input('is_primary', 1);
        $validFrom = (string) $request->input('valid_from', '');
        $validUntil = $request->input('valid_until') ? (string) $request->input('valid_until') : null;

        $actorUserId = (int) Session::get('user_id', 1);

        $dto = new AssignUserPositionDto(
            userId:     $userId,
            positionId: $positionId,
            isPrimary:  $isPrimary,
            validFrom:  $validFrom,
            validUntil: $validUntil,
        );

        try {
            $delta = $this->irmService->assignUserToPosition(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', sprintf(
                'Mitarbeiter der Stelle zugewiesen. Sollkonzept ausgewertet: %d Berechtigungen zur Provisionierung eingereiht.',
                count($delta->addedEntitlementIds)
            ));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/positions/' . $positionId);
    }

    public function syncEntitlements(Request $request, string $id): void
    {
        $positionId = (int) $id;
        $entitlementIdsRaw = (array) $request->input('entitlement_ids', []);
        $entitlementIds = array_map('intval', $entitlementIdsRaw);
        $actorUserId = (int) Session::get('user_id', 1);

        try {
            $this->irmService->syncPositionEntitlements(
                positionId:     $positionId,
                entitlementIds: $entitlementIds,
                actorUserId:    $actorUserId,
                ipAddress:      $request->ip(),
                userAgent:      $request->userAgent(),
            );
            Session::flash('success', 'Sollkonzept der Stelle erfolgreich aktualisiert.');
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/positions/' . $positionId);
    }
}
