<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateIrmEntitlementDto;
use App\DTOs\UpdateIrmEntitlementDto;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmRiskLevel;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Services\IrmService;
use Throwable;

final readonly class EntitlementController
{
    public function __construct(
        private IrmService $irmService,
        private IrmRepository $irmRepository,
        private CmdbRepository $cmdbRepository,
    ) {}

    public function index(Request $request): void
    {
        $ciIdRaw = $request->input('ci_id');
        $ciId = $ciIdRaw !== null && $ciIdRaw !== '' ? (int) $ciIdRaw : null;

        if ($ciId !== null) {
            $entitlements = $this->irmRepository->findEntitlementsByCiId($ciId);
        } else {
            $entitlements = $this->irmRepository->findAllEntitlements();
        }

        $cis = $this->cmdbRepository->findAll();

        View::render('irm/entitlements_index', [
            'entitlements'  => $entitlements,
            'cis'           => $cis,
            'selectedCiId'  => $ciId,
            'riskLevels'    => IrmRiskLevel::cases(),
            'provTypes'     => IrmProvisioningType::cases(),
            'pageTitle'     => Translator::trans('irm.page_titles.entitlements_index'),
        ]);
    }

    public function store(Request $request): void
    {
        $riskLevel = IrmRiskLevel::tryFrom((string) $request->input('risk_level', 'low')) ?? IrmRiskLevel::LOW;
        $provType = IrmProvisioningType::tryFrom((string) $request->input('provisioning_type', 'manual_ticket'))
            ?? IrmProvisioningType::MANUAL_TICKET;

        $dto = new CreateIrmEntitlementDto(
            ciId:                (int) $request->input('ci_id', 0),
            name:                (string) $request->input('name', ''),
            identifier:          (string) $request->input('identifier', ''),
            description:         $request->input('description') ? (string) $request->input('description') : null,
            riskLevel:           $riskLevel,
            isAutoProvisionable: (bool) $request->input('is_auto_provisionable', false),
            provisioningType:    $provType,
            provisioningTarget:  $request->input('provisioning_target') ? (string) $request->input('provisioning_target') : null,
            isActive:            (bool) $request->input('is_active', true),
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

        $dto = new UpdateIrmEntitlementDto(
            id:                  $entitlementId,
            name:                (string) $request->input('name', ''),
            identifier:          (string) $request->input('identifier', ''),
            description:         $request->input('description') ? (string) $request->input('description') : null,
            riskLevel:           $riskLevel,
            isAutoProvisionable: (bool) $request->input('is_auto_provisionable', false),
            provisioningType:    $provType,
            provisioningTarget:  $request->input('provisioning_target') ? (string) $request->input('provisioning_target') : null,
            isActive:            (bool) $request->input('is_active', 0),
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
