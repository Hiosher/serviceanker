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
use App\Exceptions\AuthorizationException;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmProvisioningConnectorRepository;
use App\Repositories\IrmRepository;
use App\Services\IrmService;
use App\Services\IrmServiceAnkerConnectorService;
use Throwable;

final readonly class EntitlementController
{
    public function __construct(
        private IrmService $irmService,
        private IrmRepository $irmRepository,
        private CmdbRepository $cmdbRepository,
        private ?IrmProvisioningConnectorRepository $connectorRepository = null,
        private ?IrmServiceAnkerConnectorService $internalConnectorService = null,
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
        $webhookConnectors = array_values(array_filter(
            $connectors,
            static fn($c) => !$c->isInternalServiceAnker()
        ));
        $internalConnector = $this->connectorRepository !== null
            ? $this->connectorRepository->findInternalServiceAnker()
            : null;
        $isSystemAdmin = !Session::isReadOnlyRevisor()
            && (string) Session::get('role_slug', 'requester') === 'admin';
        $serviceAnkerTargets = ($isSystemAdmin && $this->internalConnectorService !== null)
            ? $this->internalConnectorService->listAvailableTargets()
            : ['roles' => [], 'service_centers' => [], 'groups' => []];
        $canViewConnectors = Session::hasPermission('irm.admin')
            || Session::hasPermission('irm.entitlements.manage')
            || Session::hasPermission('irm.ci.manage_entitlements')
            || Session::hasPermission('webhook.manage')
            || Session::hasPermission('irm.audit.view');

        $provTypes = array_values(array_filter(
            IrmProvisioningType::cases(),
            static fn(IrmProvisioningType $pt): bool => $pt !== IrmProvisioningType::INTERNAL_SERVICEANKER || $isSystemAdmin
        ));

        View::render('irm/entitlements_index', [
            'entitlements'        => $entitlements,
            'totalEntitlements'   => $totalEntitlements,
            'pagination'          => $pagination,
            'cis'                 => $cis,
            'connectors'          => $connectors,
            'webhookConnectors'   => $webhookConnectors,
            'internalConnector'   => $internalConnector,
            'serviceAnkerTargets' => $serviceAnkerTargets,
            'isSystemAdmin'       => $isSystemAdmin,
            'canViewConnectors'   => $canViewConnectors,
            'selectedCiId'        => $ciId,
            'riskLevels'          => IrmRiskLevel::cases(),
            'provTypes'           => $provTypes,
            'pageTitle'           => Translator::trans('irm.page_titles.entitlements_index'),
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

        $rawTarget = $provType === IrmProvisioningType::INTERNAL_SERVICEANKER
            ? trim((string) ($request->input('internal_serviceanker_target') ?: $request->input('provisioning_target', '')))
            : trim((string) $request->input('provisioning_target', ''));

        $dto = new CreateIrmEntitlementDto(
            ciId:                    (int) $request->input('ci_id', 0),
            name:                    (string) $request->input('name', ''),
            identifier:              (string) $request->input('identifier', ''),
            description:             $request->input('description') ? (string) $request->input('description') : null,
            riskLevel:               $riskLevel,
            isAutoProvisionable:     $isAutoProvisionable,
            provisioningType:        $provType,
            provisioningTarget:      $rawTarget !== '' ? $rawTarget : null,
            isActive:                (bool) $request->input('is_active', true),
            provisioningConnectorId: $connectorId,
        );

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0 || Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }
        $isSystemAdmin = (string) Session::get('role_slug', 'requester') === 'admin';

        try {
            $created = $this->irmService->createEntitlement(
                dto:                $dto,
                actorUserId:        $actorUserId,
                ipAddress:          $request->ip(),
                userAgent:          $request->userAgent(),
                actorIsSystemAdmin: $isSystemAdmin,
            );
            Session::flash('success', Translator::trans('irm.messages.entitlement_created', ['name' => $created->name]));
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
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

        $rawTarget = $provType === IrmProvisioningType::INTERNAL_SERVICEANKER
            ? trim((string) ($request->input('internal_serviceanker_target') ?: $request->input('provisioning_target', '')))
            : trim((string) $request->input('provisioning_target', ''));

        $dto = new UpdateIrmEntitlementDto(
            id:                      $entitlementId,
            name:                    (string) $request->input('name', ''),
            identifier:              (string) $request->input('identifier', ''),
            description:             $request->input('description') ? (string) $request->input('description') : null,
            riskLevel:               $riskLevel,
            isAutoProvisionable:     $isAutoProvisionable,
            provisioningType:        $provType,
            provisioningTarget:      $rawTarget !== '' ? $rawTarget : null,
            isActive:                filter_var($request->input('is_active', '1'), FILTER_VALIDATE_BOOL),
            provisioningConnectorId: $connectorId,
        );

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0 || Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }
        $isSystemAdmin = (string) Session::get('role_slug', 'requester') === 'admin';

        try {
            $updated = $this->irmService->updateEntitlement(
                dto:                $dto,
                actorUserId:        $actorUserId,
                ipAddress:          $request->ip(),
                userAgent:          $request->userAgent(),
                actorIsSystemAdmin: $isSystemAdmin,
            );
            Session::flash('success', Translator::trans('irm.messages.entitlement_updated', ['name' => $updated->name]));
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/entitlements');
    }
}
