<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\SaveServiceCenterDto;
use App\Exceptions\ValidationException;
use App\Repositories\UserRepository;
use App\Services\ServiceCenterService;
use Throwable;

/**
 * Web-Controller zur Verwaltung von Service-Centern und Agent-Zuweisungen im ESM (F-002).
 * Zugriff für Administratoren (service_center.manage).
 */
final readonly class ServiceCenterController
{
    public function __construct(
        private ServiceCenterService $serviceCenterService,
        private UserRepository $userRepository,
        private \App\Repositories\CsatRepository $csatRepository,
    ) {}

    public function index(Request $request): void
    {
        $centers = $this->serviceCenterService->listAllCenters();
        $staffUsers = $this->userRepository->findAssignableStaff();

        // Mappings für Agent-Zuweisungen pro Center vorladen
        $assignedMap = [];
        foreach ($centers as $center) {
            $assignedMap[$center->id] = $this->serviceCenterService->getAssignedUserIds($center->id);
        }

        $isGlobalCsatEnabled = $this->csatRepository->getCsatSettings()->enabled;

        View::render('admin/service_centers/index', [
            'pageTitle'           => 'Service-Center verwalten (ESM) – ServiceAnker',
            'centers'             => $centers,
            'staffUsers'          => $staffUsers,
            'assignedMap'         => $assignedMap,
            'isGlobalCsatEnabled' => $isGlobalCsatEnabled,
        ]);
    }

    public function store(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $agentIdsRaw = (array) $request->input('agent_user_ids', []);
        $agentUserIds = array_map('intval', array_filter($agentIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0));

        $primaryUserId = $request->input('primary_user_id') !== null && is_numeric($request->input('primary_user_id'))
            ? (int) $request->input('primary_user_id')
            : null;

        $dto = new SaveServiceCenterDto(
            id:                  null,
            slug:                trim((string) $request->input('slug', '')),
            codePrefix:          trim((string) $request->input('code_prefix', 'IT')),
            name:                trim((string) $request->input('name', '')),
            description:         trim((string) $request->input('description', '')) ?: null,
            contactEmail:        trim((string) $request->input('contact_email', '')) ?: null,
            defaultSlaProfileId: null,
            isConfidential:      (bool) $request->input('is_confidential', false),
            isActive:            (bool) $request->input('is_active', true),
            isCsatEnabled:       (bool) $request->input('is_csat_enabled', false),
            agentUserIds:        $agentUserIds,
            primaryUserId:       $primaryUserId,
        );

        try {
            $center = $this->serviceCenterService->createCenter(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', "Service-Center '{$center->name}' wurde erfolgreich angelegt.");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Anlegen des Service-Centers: ' . $e->getMessage());
        }

        Response::redirect('/admin/service-centers');
    }

    public function update(Request $request, string|int $id): void
    {
        $centerId    = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);

        $dto = new SaveServiceCenterDto(
            id:                  $centerId,
            slug:                trim((string) $request->input('slug', '')),
            codePrefix:          trim((string) $request->input('code_prefix', 'IT')),
            name:                trim((string) $request->input('name', '')),
            description:         trim((string) $request->input('description', '')) ?: null,
            contactEmail:        trim((string) $request->input('contact_email', '')) ?: null,
            defaultSlaProfileId: null,
            isConfidential:      (bool) $request->input('is_confidential', false),
            isActive:            (bool) $request->input('is_active', true),
            isCsatEnabled:       (bool) $request->input('is_csat_enabled', false),
        );

        try {
            $center = $this->serviceCenterService->updateCenter(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', "Service-Center '{$center->name}' wurde erfolgreich aktualisiert.");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Aktualisieren des Service-Centers: ' . $e->getMessage());
        }

        Response::redirect('/admin/service-centers');
    }

    public function assignAgents(Request $request, string|int $id): void
    {
        $centerId     = (int) $id;
        $actorUserId  = (int) Session::get('user_id', 0);
        $agentIdsRaw  = (array) $request->input('agent_user_ids', []);
        $agentUserIds = array_map('intval', array_filter($agentIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0));

        $primaryUserId = $request->input('primary_user_id') !== null && is_numeric($request->input('primary_user_id'))
            ? (int) $request->input('primary_user_id')
            : null;

        try {
            $this->serviceCenterService->syncAgents(
                centerId:      $centerId,
                userIds:       $agentUserIds,
                actorUserId:   $actorUserId,
                primaryUserId: $primaryUserId,
                ipAddress:     $request->ip(),
                userAgent:     $request->userAgent(),
            );

            Session::flash('success', 'Die Agent-Zuweisungen wurden erfolgreich gespeichert.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Zuweisen der Agents: ' . $e->getMessage());
        }

        Response::redirect('/admin/service-centers');
    }
}
