<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateIrmEntitlementDto;
use App\DTOs\PaginationDto;
use App\DTOs\UpdateIrmEntitlementDto;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmRiskLevel;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmProvisioningConnectorRepository;
use App\Repositories\IrmRepository;
use App\Services\IrmService;
use Throwable;

final readonly class EntitlementController
{
    public function __construct(
        private IrmService $irmService,
        private IrmRepository $irmRepository,
        private CmdbRepository $cmdbRepository,
        private ?IrmProvisioningConnectorRepository $connectorRepository = null,
    ) {}

    public function index(Request $request): void
    {
        $ciIdRaw = $request->input('ci_id');
        $ciId = $ciIdRaw !== null && $ciIdRaw !== '' ? (int) $ciIdRaw : null;

        if ($ciId !== null) {
            $totalEntitlements = $this->irmRepository->countEntitlementsByCiId($ciId);
        } else {
            $totalEntitlements = $this->irmRepository->countAllEntitlements();
        }

        $pagination = PaginationDto::fromRequest(
            request:         $request,
            totalItems:      $totalEntitlements,
            basePath:        '/irm/entitlements',
            queryParams:     ['ci_id' => $ciId !== null ? (string) $ciId : ''],
            autoModeEnabled: true,
            viewportKey:     'irm_entitlements',
        );

        if ($ciId !== null) {
            $entitlements = $this->irmRepository->findEntitlementsByCiId($ciId, false, $pagination->limit(), $pagination->offset());
        } else {
            $entitlements = $this->irmRepository->findAllEntitlements(false, $pagination->limit(), $pagination->offset());
        }

        $cis = $this->cmdbRepository->findAll();
        $connectors = $this->connectorRepository !== null
            ? $this->connectorRepository->findAll()
            : [];
        $canViewConnectors = Session::hasPermission('irm.admin')
            || Session::hasPermission('irm.entitlements.manage')
            || Session::hasPermission('irm.ci.manage_entitlements')
            || Session::hasPermission('webhook.manage')
            || Session::hasPermission('irm.audit.view');

        View::render('irm/entitlements_index', [
            'entitlements'      => $entitlements,
            'totalEntitlements' => $totalEntitlements,
            'pagination'        => $pagination,
            'cis'               => $cis,
            'connectors'        => $connectors,
            'canViewConnectors' => $canViewConnectors,
            'selectedCiId'      => $ciId,
            'riskLevels'        => IrmRiskLevel::cases(),
            'provTypes'         => IrmProvisioningType::cases(),
            'pageTitle'         => Translator::trans('irm.page_titles.entitlements_index'),
        ]);
    }

    public function store(Request $request): void
    {
        $riskLevel = IrmRiskLevel::tryFrom((string) $request->input('risk_level', 'low')) ?? IrmRiskLevel::LOW;
        $provType = IrmProvisioningType::tryFrom((string) $request->input('provisioning_type', 'manual_ticket'))
            ?? IrmProvisioningType::MANUAL_TICKET;
        $connectorIdRaw = $request->input('provisioning_connector_id');
        $connectorId = ($provType === IrmProvisioningType::WEBHOOK && $connectorIdRaw !== null && $connectorIdRaw !== '' && (int) $connectorIdRaw > 0)
            ? (int) $connectorIdRaw
            : null;
        $isAutoRaw = $request->input('is_auto_provisionable');
        $isAutoProvisionable = $isAutoRaw !== null
            ? filter_var($isAutoRaw, FILTER_VALIDATE_BOOL)
            : ($provType !== IrmProvisioningType::MANUAL_TICKET);

        $dto = new CreateIrmEntitlementDto(
            ciId:                    (int) $request->input('ci_id', 0),
            name:                    (string) $request->input('name', ''),
            identifier:              (string) $request->input('identifier', ''),
            description:             $request->input('description') ? (string) $request->input('description') : null,
            riskLevel:               $riskLevel,
            isAutoProvisionable:     $isAutoProvisionable,
            provisioningType:        $provType,
            provisioningTarget:      $request->input('provisioning_target') ? (string) $request->input('provisioning_target') : null,
            isActive:                (bool) $request->input('is_active', true),
            provisioningConnectorId: $connectorId,
        );

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        try {
            $created = $this->irmService->createEntitlement(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.messages.entitlement_created', ['name' => $created->name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/entitlements' . ($dto->ciId > 0 ? '?ci_id=' . $dto->ciId : ''));
    }

    public function update(Request $request, string $id): void
    {
        $entitlementId = (int) $id;
        $riskLevel = IrmRiskLevel::tryFrom((string) $request->input('risk_level', 'low')) ?? IrmRiskLevel::LOW;
        $provType = IrmProvisioningType::tryFrom((string) $request->input('provisioning_type', 'manual_ticket'))
            ?? IrmProvisioningType::MANUAL_TICKET;
        $connectorIdRaw = $request->input('provisioning_connector_id');
        $connectorId = ($provType === IrmProvisioningType::WEBHOOK && $connectorIdRaw !== null && $connectorIdRaw !== '' && (int) $connectorIdRaw > 0)
            ? (int) $connectorIdRaw
            : null;
        $isAutoRaw = $request->input('is_auto_provisionable');
        $isAutoProvisionable = $isAutoRaw !== null
            ? filter_var($isAutoRaw, FILTER_VALIDATE_BOOL)
            : ($provType !== IrmProvisioningType::MANUAL_TICKET);

        $dto = new UpdateIrmEntitlementDto(
            id:                      $entitlementId,
            name:                    (string) $request->input('name', ''),
            identifier:              (string) $request->input('identifier', ''),
            description:             $request->input('description') ? (string) $request->input('description') : null,
            riskLevel:               $riskLevel,
            isAutoProvisionable:     $isAutoProvisionable,
            provisioningType:        $provType,
            provisioningTarget:      $request->input('provisioning_target') ? (string) $request->input('provisioning_target') : null,
            isActive:                filter_var($request->input('is_active', '1'), FILTER_VALIDATE_BOOL),
            provisioningConnectorId: $connectorId,
        );

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        try {
            $updated = $this->irmService->updateEntitlement(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.messages.entitlement_updated', ['name' => $updated->name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/entitlements');
    }
}
