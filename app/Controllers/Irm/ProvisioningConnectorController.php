<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateIrmProvisioningConnectorDto;
use App\DTOs\PaginationDto;
use App\DTOs\UpdateInternalServiceAnkerConnectorDto;
use App\DTOs\UpdateIrmProvisioningConnectorDto;
use App\Enums\IrmConnectorAuthType;
use App\Exceptions\AuthorizationException;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Services\IrmProvisioningConnectorService;
use App\Services\IrmServiceAnkerConnectorService;
use Throwable;

final readonly class ProvisioningConnectorController
{
    public function __construct(
        private IrmProvisioningConnectorService $connectorService,
        private CmdbRepository $cmdbRepository,
        private IrmRepository $irmRepository,
        private ?IrmServiceAnkerConnectorService $internalConnectorService = null,
    ) {}

    public function index(Request $request): void
    {
        $ciIdRaw = $request->input('ci_id');
        $ciId = ($ciIdRaw !== null && $ciIdRaw !== '' && (int) $ciIdRaw > 0) ? (int) $ciIdRaw : null;

        $allConnectors = $this->connectorService->listConnectors($ciId);
        $pagedConnectors = PaginationDto::paginateArray(
            allItems:        $allConnectors,
            request:         $request,
            basePath:        '/irm/entitlements/connectors',
            queryParams:     ['ci_id' => $ciId !== null ? (string) $ciId : ''],
            autoModeEnabled: true,
            viewportKey:     'irm_connectors',
        );
        $cis = $this->cmdbRepository->findAll();
        $entitlementsCount = count($this->irmRepository->findAllEntitlements());

        $isSystemAdmin = !Session::isReadOnlyRevisor()
            && (string) Session::get('role_slug', 'requester') === 'admin';
        $canManage = !Session::isReadOnlyRevisor() && (
            Session::hasPermission('irm.admin')
            || Session::hasPermission('webhook.manage')
        );

        View::render('irm/provisioning_connectors', [
            'connectors'        => $pagedConnectors['items'],
            'pagination'        => $pagedConnectors['pagination'],
            'cis'               => $cis,
            'selectedCiId'      => $ciId,
            'authTypes'         => IrmConnectorAuthType::cases(),
            'canManage'         => $canManage,
            'isSystemAdmin'     => $isSystemAdmin,
            'entitlementsCount' => $entitlementsCount,
            'pageTitle'         => Translator::trans('irm.page_titles.provisioning_connectors'),
        ]);
    }

    public function store(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0 || Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        $ciIdRaw = $request->input('ci_id');
        $ciId = ($ciIdRaw !== null && $ciIdRaw !== '' && (int) $ciIdRaw > 0) ? (int) $ciIdRaw : null;
        $authType = IrmConnectorAuthType::tryFrom((string) $request->input('auth_type', 'none'))
            ?? IrmConnectorAuthType::NONE;

        $dto = new CreateIrmProvisioningConnectorDto(
            name:           trim((string) $request->input('name', '')),
            ciId:           $ciId,
            targetUrl:      trim((string) $request->input('target_url', '')),
            httpMethod:     strtoupper(trim((string) $request->input('http_method', 'POST'))),
            authType:       $authType,
            authHeaderName: $request->input('auth_header_name') ? trim((string) $request->input('auth_header_name')) : null,
            authSecret:     $request->input('auth_secret') ? (string) $request->input('auth_secret') : null,
            timeoutSeconds: (int) $request->input('timeout_seconds', 10),
            isActive:       filter_var($request->input('is_active', '1'), FILTER_VALIDATE_BOOL),
        );

        try {
            $created = $this->connectorService->createConnector(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.messages.connector_created', ['name' => $created->name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/entitlements/connectors' . ($ciId !== null ? '?ci_id=' . $ciId : ''));
    }

    public function update(Request $request, string $id): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0 || Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        $connectorId = (int) $id;
        $isSystemAdmin = (string) Session::get('role_slug', 'requester') === 'admin';
        $ciIdRaw = $request->input('ci_id');
        $ciId = ($ciIdRaw !== null && $ciIdRaw !== '' && (int) $ciIdRaw > 0) ? (int) $ciIdRaw : null;

        $existing = $this->connectorService->getConnectorById($connectorId);
        if ($existing !== null && ($existing->isInternalServiceAnker() || $existing->isSystem)) {
            if (!$isSystemAdmin) {
                Response::abort($request, 403, Translator::trans('irm.internal_connector.admin_only'));
                return;
            }

            $internalDto = new UpdateInternalServiceAnkerConnectorDto(
                id:       $connectorId,
                name:     trim((string) $request->input('name', $existing->name)),
                ciId:     $ciId,
                isActive: filter_var($request->input('is_active', '0'), FILTER_VALIDATE_BOOL),
            );

            try {
                $updated = $this->connectorService->updateInternalConnector(
                    dto:                $internalDto,
                    actorUserId:        $actorUserId,
                    actorIsSystemAdmin: $isSystemAdmin,
                    ipAddress:          $request->ip(),
                    userAgent:          $request->userAgent(),
                );
                Session::flash('success', Translator::trans('irm.messages.connector_updated', ['name' => $updated->name]));
            } catch (AuthorizationException $e) {
                Response::abort($request, 403, $e->getMessage());
                return;
            } catch (Throwable $e) {
                Session::flash('error', $e->getMessage());
            }

            Response::redirect('/irm/entitlements/connectors');
            return;
        }

        $authType = IrmConnectorAuthType::tryFrom((string) $request->input('auth_type', 'none'))
            ?? IrmConnectorAuthType::NONE;

        $dto = new UpdateIrmProvisioningConnectorDto(
            id:             $connectorId,
            name:           trim((string) $request->input('name', '')),
            ciId:           $ciId,
            targetUrl:      trim((string) $request->input('target_url', '')),
            httpMethod:     strtoupper(trim((string) $request->input('http_method', 'POST'))),
            authType:       $authType,
            authHeaderName: $request->input('auth_header_name') ? trim((string) $request->input('auth_header_name')) : null,
            authSecret:     $request->input('auth_secret') ? (string) $request->input('auth_secret') : null,
            clearSecret:    filter_var($request->input('clear_secret', '0'), FILTER_VALIDATE_BOOL),
            timeoutSeconds: (int) $request->input('timeout_seconds', 10),
            isActive:       filter_var($request->input('is_active', '0'), FILTER_VALIDATE_BOOL),
        );

        try {
            $updated = $this->connectorService->updateConnector(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.messages.connector_updated', ['name' => $updated->name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/entitlements/connectors');
    }

    public function toggle(Request $request, string $id): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0 || Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        $isSystemAdmin = (string) Session::get('role_slug', 'requester') === 'admin';

        try {
            $updated = $this->connectorService->toggleConnector(
                id:                 (int) $id,
                actorUserId:        $actorUserId,
                ipAddress:          $request->ip(),
                userAgent:          $request->userAgent(),
                actorIsSystemAdmin: $isSystemAdmin,
            );
            Session::flash('success', Translator::trans('irm.messages.connector_toggled', ['name' => $updated->name]));
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/entitlements/connectors');
    }

    public function test(Request $request, string $id): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0 || Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        $isSystemAdmin = (string) Session::get('role_slug', 'requester') === 'admin';

        try {
            $result = $this->connectorService->testConnector(
                id:                 (int) $id,
                actorUserId:        $actorUserId,
                ipAddress:          $request->ip(),
                userAgent:          $request->userAgent(),
                actorIsSystemAdmin: $isSystemAdmin,
            );
            if ($result['success']) {
                if (!empty($result['summary'])) {
                    Session::flash('success', (string) $result['summary']);
                } else {
                    Session::flash('success', Translator::trans('irm.messages.connector_test_success', [
                        'code' => (string) $result['http_code'],
                    ]));
                }
            } else {
                Session::flash('error', Translator::trans('irm.messages.connector_test_failed', [
                    'error' => (string) ($result['error'] ?? ('HTTP ' . $result['http_code'])),
                ]));
            }
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/entitlements/connectors');
    }

    public function delete(Request $request, string $id): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0 || Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        try {
            $this->connectorService->deleteConnector(
                id:          (int) $id,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.messages.connector_deleted'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/entitlements/connectors');
    }

    /**
     * Übernimmt alle noch fehlenden ServiceAnker-Berechtigungen (Rollen inkl. 4AP, Service-Center,
     * Gruppen) idempotent in den IRM-Katalog des gebundenen ServiceAnker-CIs (F-125).
     */
    public function syncServiceAnkerCatalog(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $isSystemAdmin = !Session::isReadOnlyRevisor()
            && (string) Session::get('role_slug', 'requester') === 'admin';
        if ($actorUserId <= 0 || !$isSystemAdmin) {
            Response::abort($request, 403, Translator::trans('irm.internal_connector.catalog_sync_admin_only'));
            return;
        }

        $returnTo = trim((string) $request->input('return_to', 'connectors'));
        $redirectBase = $returnTo === 'entitlements' ? '/irm/entitlements' : '/irm/entitlements/connectors';

        if ($this->internalConnectorService === null) {
            Session::flash('error', Translator::trans('irm.internal_connector.service_unavailable'));
            Response::redirect($redirectBase);
            return;
        }

        try {
            $result = $this->internalConnectorService->syncMissingCatalogEntitlements(
                actorUserId:        $actorUserId,
                actorIsSystemAdmin: $isSystemAdmin,
                ipAddress:          $request->ip(),
                userAgent:          $request->userAgent(),
            );

            if ($result['created'] > 0) {
                Session::flash('success', Translator::trans('irm.messages.catalog_sync_success', [
                    'created' => $result['created'],
                    'skipped' => $result['skipped'],
                    'ci'      => $result['ci_name'],
                ]));
            } else {
                Session::flash('info', Translator::trans('irm.messages.catalog_sync_noop', [
                    'skipped' => $result['skipped'],
                    'ci'      => $result['ci_name'],
                ]));
            }

            if ($returnTo === 'entitlements' && $result['ci_id'] > 0) {
                Response::redirect('/irm/entitlements?ci_id=' . (int) $result['ci_id']);
                return;
            }
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
            return;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect($redirectBase);
    }
}
