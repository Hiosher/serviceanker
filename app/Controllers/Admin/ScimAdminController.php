<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\Scim\CreateScimGroupMappingDto;
use App\DTOs\Scim\CreateScimTokenDto;
use App\Enums\SystemModule;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\ModuleManagementService;
use App\Services\ScimProvisioningService;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

final readonly class ScimAdminController
{
    public function __construct(
        private ScimProvisioningService $scimService,
        private RoleRepository $roleRepository,
        private ServiceCenterRepository $serviceCenterRepository,
        private ModuleManagementService $moduleService,
    ) {}

    public function index(Request $request): void
    {
        $tokens   = $this->scimService->getAllTokens();
        $mappings = $this->scimService->getAllGroupMappings();
        $roles    = $this->roleRepository->findAll();
        $centers  = $this->serviceCenterRepository->findAllActive();
        $status   = $this->moduleService->getModuleStatus(SystemModule::SCIM);

        $scheme = $request->server('HTTPS') === 'on' || $request->server('HTTP_X_FORWARDED_PROTO') === 'https'
            ? 'https'
            : 'http';
        $host = (string) ($request->server('HTTP_HOST') ?? 'localhost');
        $scimBaseUrl = "{$scheme}://{$host}/api/scim/v2";

        View::render('admin/scim/index', [
            'pageTitle'   => 'SCIM 2.0 Identity Provisioning – ServiceAnker',
            'tokens'      => $tokens,
            'mappings'    => $mappings,
            'roles'       => $roles,
            'centers'     => $centers,
            'status'      => $status,
            'scimBaseUrl' => $scimBaseUrl,
        ]);
    }

    public function createToken(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $name = trim((string) $request->input('name', ''));
        $days = (int) $request->input('expires_days', 90);

        $expiresAt = null;
        if ($days > 0) {
            $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify("+{$days} days");
        }

        try {
            $result = $this->scimService->createToken(new CreateScimTokenDto(
                name:        $name,
                expiresAt:   $expiresAt,
                actorUserId: $actorUserId
            ));

            Session::flash('success', "SCIM-Token '{$name}' wurde erfolgreich generiert.");
            Session::flash('new_scim_token', $result['plainTextToken']);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Erstellen des SCIM-Tokens: ' . $e->getMessage());
        }

        Response::redirect('/admin/scim');
    }

    public function revokeToken(Request $request, string|int $id): void
    {
        $actorUserId = (int) Session::get('user_id', 0);

        try {
            $this->scimService->revokeToken((int) $id, $actorUserId);
            Session::flash('success', 'SCIM-Token wurde erfolgreich widerrufen.');
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Widerrufen des Tokens: ' . $e->getMessage());
        }

        Response::redirect('/admin/scim');
    }

    public function saveMapping(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $groupName   = trim((string) $request->input('scim_group_name', ''));
        $roleId      = (int) $request->input('target_role_id', 0);
        $scRaw       = $request->input('target_service_center_id', '');
        $scId        = is_numeric($scRaw) && (int) $scRaw > 0 ? (int) $scRaw : null;

        try {
            $this->scimService->createGroupMapping(new CreateScimGroupMappingDto(
                scimGroupName:         $groupName,
                targetRoleId:          $roleId,
                targetServiceCenterId: $scId
            ), $actorUserId);

            Session::flash('success', "Gruppen-Mapping für '{$groupName}' erfolgreich angelegt.");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Speichern des Mappings: ' . $e->getMessage());
        }

        Response::redirect('/admin/scim');
    }

    public function deleteMapping(Request $request, string|int $id): void
    {
        $actorUserId = (int) Session::get('user_id', 0);

        try {
            $this->scimService->deleteGroupMapping((int) $id, $actorUserId);
            Session::flash('success', 'Gruppen-Mapping erfolgreich gelöscht.');
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Löschen des Mappings: ' . $e->getMessage());
        }

        Response::redirect('/admin/scim');
    }
}

