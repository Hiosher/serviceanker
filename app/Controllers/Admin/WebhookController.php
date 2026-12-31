<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateMonitoringTokenDto;
use App\DTOs\CreateWebhookSubscriptionDto;
use App\DTOs\PaginationDto;
use App\DTOs\UpdateWebhookSubscriptionDto;
use App\Enums\CiType;
use App\Enums\SystemModule;
use App\Enums\WebhookPayloadFormat;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\ServiceCenterRepository;
use App\Services\ModuleManagementService;
use App\Services\MonitoringIngestService;
use App\Services\WebhookQueueService;
use Throwable;

final readonly class WebhookController
{
    public function __construct(
        private WebhookQueueService $webhookService,
        private MonitoringIngestService $monitoringService,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?ModuleManagementService $moduleService = null,
    ) {}

    public function index(Request $request): void
    {
        $statusFilter = trim((string) $request->input('queue_status', ''));
        $allowedStatusFilters = ['queued', 'sending', 'success', 'failed'];
        if ($statusFilter !== '' && !in_array($statusFilter, $allowedStatusFilters, true)) {
            $statusFilter = '';
        }
        $normalizedStatus = $statusFilter !== '' ? $statusFilter : null;
        $requestedTab = trim((string) $request->query('tab', ''));
        $isQueueTabRequested = $requestedTab === 'queue'
            || $request->has('queue_status')
            || $request->has('queue_page')
            || $request->has('queue_per_page');
        $allowedScIds = $this->resolveAllowedServiceCenterIds();
        $allServiceCenters = $this->serviceCenterRepository?->findAllActive() ?? [];
        $serviceCenters = $allowedScIds === null
            ? $allServiceCenters
            : array_values(array_filter(
                $allServiceCenters,
                static fn($sc): bool => in_array($sc->id, $allowedScIds, true)
            ));
        $allTokens = $this->monitoringService->getAllTokens();
        $tokens = $allowedScIds === null
            ? $allTokens
            : array_values(array_filter(
                $allTokens,
                static fn($tok): bool => $tok->defaultServiceCenterId === null || in_array($tok->defaultServiceCenterId, $allowedScIds, true)
            ));
        $modService = $this->moduleService ?? new ModuleManagementService();
        $isIrmModuleActive = $modService->isEnabled(SystemModule::IRM);
        $canViewIrmConnectors = $isIrmModuleActive && (
            Session::hasPermission('irm.admin')
            || Session::hasPermission('irm.entitlements.manage')
            || Session::hasPermission('irm.ci.manage_entitlements')
            || Session::hasPermission('webhook.manage')
            || Session::hasPermission('irm.audit.view')
        );

        $queueTotal = $this->webhookService->countQueueItems($normalizedStatus, $allowedScIds);
        $queuePagination = PaginationDto::fromRequest(
            request:      $request,
            totalItems:   $queueTotal,
            basePath:     '/admin/webhooks',
            queryParams:  [
                'tab'          => 'queue',
                'queue_status' => $statusFilter,
            ],
            pageParam:    'queue_page',
            perPageParam: 'queue_per_page',
            fragment:     'queue-tab',
        );
        $queueItems = $this->webhookService->getRecentQueueItems(
            limit:                   $queuePagination->limit(),
            statusFilter:            $normalizedStatus,
            allowedServiceCenterIds: $allowedScIds,
            offset:                  $queuePagination->offset(),
        );

        View::render('admin/webhooks', [
            'pageTitle'            => Translator::trans('admin_settings.webhooks.page_title'),
            'subscriptions'        => $this->webhookService->getAllSubscriptions(null, $allowedScIds),
            'tokens'               => $tokens,
            'queueItems'           => $queueItems,
            'queuePagination'      => $queuePagination,
            'initialActiveTab'     => $isQueueTabRequested ? 'queue-tab' : 'sub-tab',
            'serviceCenters'       => $serviceCenters,
            'queueFilter'          => $statusFilter,
            'canViewIrmConnectors' => $canViewIrmConnectors,
            'ciTypes'              => CiType::cases(),
        ]);
    }

    public function store(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        $name = trim((string) $request->input('name', ''));
        $targetUrl = trim((string) $request->input('target_url', ''));
        $httpMethod = trim((string) $request->input('http_method', 'POST'));
        $secretToken = trim((string) $request->input('secret_token', ''));
        $formatRaw = (string) $request->input('payload_format', 'generic_json');
        $format = WebhookPayloadFormat::tryFrom($formatRaw) ?? WebhookPayloadFormat::GENERIC_JSON;
        $centerIdRaw = $request->input('filter_service_center_id');
        $centerId = !empty($centerIdRaw) ? (int) $centerIdRaw : null;
        $eventsRaw = $request->input('subscribed_events', []);
        $events = is_array($eventsRaw) && !empty($eventsRaw) ? array_map('strval', $eventsRaw) : ['*'];

        $this->assertCanManageServiceCenter($request, $centerId);

        try {
            $this->webhookService->createSubscription(
                new CreateWebhookSubscriptionDto(
                    name:                  $name,
                    targetUrl:             $targetUrl,
                    httpMethod:            $httpMethod,
                    secretToken:           $secretToken !== '' ? $secretToken : null,
                    subscribedEvents:      $events,
                    filterServiceCenterId: $centerId,
                    payloadFormat:         $format,
                    isActive:              true,
                ),
                actorUserId: $userId
            );

            Session::flash('success', Translator::trans('admin_settings.webhooks.flash.sub_created', ['name' => $name]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.webhooks.flash.create_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/webhooks');
    }

    public function update(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        $name = trim((string) $request->input('name', ''));
        $targetUrl = trim((string) $request->input('target_url', ''));
        $httpMethod = trim((string) $request->input('http_method', 'POST'));
        $secretToken = trim((string) $request->input('secret_token', ''));
        $formatRaw = (string) $request->input('payload_format', 'generic_json');
        $format = WebhookPayloadFormat::tryFrom($formatRaw) ?? WebhookPayloadFormat::GENERIC_JSON;
        $centerIdRaw = $request->input('filter_service_center_id');
        $centerId = !empty($centerIdRaw) ? (int) $centerIdRaw : null;
        $eventsRaw = $request->input('subscribed_events', []);
        $events = is_array($eventsRaw) && !empty($eventsRaw) ? array_map('strval', $eventsRaw) : ['*'];

        $existingSub = $this->webhookService->getSubscriptionById($id);
        if ($existingSub !== null) {
            $this->assertCanManageServiceCenter($request, $existingSub->filterServiceCenterId);
        }
        $this->assertCanManageServiceCenter($request, $centerId);

        try {
            $this->webhookService->updateSubscription(
                new UpdateWebhookSubscriptionDto(
                    id:                    $id,
                    name:                  $name,
                    targetUrl:             $targetUrl,
                    httpMethod:            $httpMethod,
                    secretToken:           $secretToken !== '' ? $secretToken : null,
                    subscribedEvents:      $events,
                    filterServiceCenterId: $centerId,
                    payloadFormat:         $format,
                    isActive:              filter_var($request->input('is_active', '0'), FILTER_VALIDATE_BOOL),
                ),
                actorUserId: $userId
            );

            Session::flash('success', Translator::trans('admin_settings.webhooks.flash.sub_updated', ['name' => $name]));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.webhooks.flash.update_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/webhooks');
    }

    public function toggle(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);
        $existingSub = $this->webhookService->getSubscriptionById($id);
        if ($existingSub !== null) {
            $this->assertCanManageServiceCenter($request, $existingSub->filterServiceCenterId);
        }

        try {
            $this->webhookService->toggleSubscription($id, $userId);
            Session::flash('success', Translator::trans('admin_settings.webhooks.flash.sub_toggled'));
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/webhooks');
    }

    public function delete(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);
        $existingSub = $this->webhookService->getSubscriptionById($id);
        if ($existingSub !== null) {
            $this->assertCanManageServiceCenter($request, $existingSub->filterServiceCenterId);
        }

        try {
            $this->webhookService->deleteSubscription($id, $userId);
            Session::flash('success', Translator::trans('admin_settings.webhooks.flash.sub_deleted'));
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/webhooks');
    }

    public function test(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);
        $existingSub = $this->webhookService->getSubscriptionById($id);
        if ($existingSub !== null) {
            $this->assertCanManageServiceCenter($request, $existingSub->filterServiceCenterId);
        }

        try {
            $result = $this->webhookService->testSubscription($id, actorUserId: $userId);

            if ($request->wantsJson()) {
                Response::jsonSuccess($result);
                return;
            }

            if ($result['success']) {
                Session::flash('success', Translator::trans('admin_settings.webhooks.flash.test_success', ['code' => (string) $result['http_code']]));
            } else {
                $errorMsg = (string) ($result['error'] ?? Translator::trans('admin_settings.webhooks.flash.unknown_error'));
                if (!empty($result['http_code'])) {
                    Session::flash('error', Translator::trans('admin_settings.webhooks.flash.test_failed_http', ['error' => $errorMsg, 'code' => (string) $result['http_code']]));
                } else {
                    Session::flash('error', Translator::trans('admin_settings.webhooks.flash.test_failed', ['error' => $errorMsg]));
                }
            }
        } catch (NotFoundException $e) {
            if ($request->wantsJson()) {
                Response::jsonError($e->getMessage(), 404);
                return;
            }
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('[WebhookController::test] ' . $e->getMessage());
            if ($request->wantsJson()) {
                Response::jsonError(Translator::trans('errors.http.500_message'), 500);
                return;
            }
            Session::flash('error', Translator::trans('errors.http.500_message'));
        }

        Response::redirect('/admin/webhooks');
    }

    public function storeToken(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $name = trim((string) $request->input('name', ''));
        $centerIdRaw = $request->input('default_service_center_id');
        $centerId = !empty($centerIdRaw) ? (int) $centerIdRaw : null;
        $allowAutoLink = filter_var($request->input('allow_cmdb_auto_link', '1'), FILTER_VALIDATE_BOOL);

        $allowedTypesRaw = $request->input('allowed_ci_types', []);
        $validTypeKeys = [];
        foreach (CiType::cases() as $ct) {
            $validTypeKeys[$ct->value] = true;
        }
        $allowedCiTypes = null;
        if (is_array($allowedTypesRaw) && $allowedTypesRaw !== []) {
            $filtered = array_values(array_filter(
                array_map(static fn(mixed $t): string => strtolower(trim((string) $t)), $allowedTypesRaw),
                static fn(string $t): bool => isset($validTypeKeys[$t])
            ));
            $allowedCiTypes = $filtered !== [] ? $filtered : null;
        }

        $parseCsv = static function (string $raw): ?array {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                return null;
            }
            $items = array_values(array_unique(array_filter(
                array_map('trim', explode(',', $trimmed)),
                static fn(string $v): bool => $v !== ''
            )));
            return $items !== [] ? $items : null;
        };
        $allowedLocations = $parseCsv((string) $request->input('allowed_locations', ''));
        $allowedPrefixes  = $parseCsv((string) $request->input('allowed_ci_number_prefixes', ''));

        $this->assertCanManageServiceCenter($request, $centerId);

        try {
            $result = $this->monitoringService->createToken(
                new CreateMonitoringTokenDto(
                    name:                    $name,
                    defaultServiceCenterId:  $centerId,
                    isActive:                true,
                    allowCmdbAutoLink:       $allowAutoLink,
                    allowedCiTypes:          $allowedCiTypes,
                    allowedLocations:        $allowedLocations,
                    allowedCiNumberPrefixes: $allowedPrefixes,
                ),
                actorUserId: $userId
            );

            Session::flash('success', Translator::trans('admin_settings.webhooks.flash.token_created', ['name' => $name]));
            Session::flash('new_monitoring_token', $result['token']);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.webhooks.flash.token_create_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/webhooks');
    }

    public function toggleToken(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);
        $existingToken = $this->monitoringService->getTokenById($id);
        if ($existingToken !== null) {
            $this->assertCanManageServiceCenter($request, $existingToken->defaultServiceCenterId);
        }

        try {
            $this->monitoringService->toggleToken($id, $userId);
            Session::flash('success', Translator::trans('admin_settings.webhooks.flash.token_toggled'));
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/webhooks');
    }

    public function deleteToken(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);
        $existingToken = $this->monitoringService->getTokenById($id);
        if ($existingToken !== null) {
            $this->assertCanManageServiceCenter($request, $existingToken->defaultServiceCenterId);
        }

        try {
            $this->monitoringService->deleteToken($id, $userId);
            Session::flash('success', Translator::trans('admin_settings.webhooks.flash.token_deleted'));
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/webhooks');
    }

    public function retryQueue(Request $request, string $id): void
    {
        $id = (int) $id;
        $userId = (int) Session::get('user_id', 0);
        $queueItem = $this->webhookService->getQueueItemById($id);
        if ($queueItem !== null) {
            $sub = $this->webhookService->getSubscriptionById($queueItem->subscriptionId);
            if ($sub !== null) {
                $this->assertCanManageServiceCenter($request, $sub->filterServiceCenterId);
            }
        }

        try {
            $this->webhookService->retryQueueItem($id, $userId);
            Session::flash('success', Translator::trans('admin_settings.webhooks.flash.queue_retried', ['id' => $id]));
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/webhooks?queue_status=queued');
    }

    /**
     * Ermittelt die erlaubten Service-Center-IDs für Webhook- und Token-Verwaltung (SA-H10).
     *
     * @return list<int>|null `null` = alle Center erlaubt (System-Admin / service_center.view_all)
     */
    private function resolveAllowedServiceCenterIds(): ?array
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin' || Session::hasPermission('service_center.view_all')) {
            return null;
        }

        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0 || $this->serviceCenterRepository === null) {
            return [];
        }

        try {
            $scopeService = \App\Core\Container::getInstance()->get(\App\Services\ServiceCenterScopeService::class);
            if ($scopeService instanceof \App\Services\ServiceCenterScopeService) {
                return $scopeService->resolveAccessibleCenterIds(
                    userId:            $userId,
                    roleSlug:          $roleSlug,
                    permissions:       array_values(array_map('strval', (array) Session::get('permissions', []))),
                    isReadOnlyRevisor: Session::isReadOnlyRevisor(),
                );
            }
        } catch (Throwable) {
        }

        // Fallback: alle nicht-vertraulichen sowie direkt zugewiesene Service-Center
        $allowed = [];
        foreach ($this->serviceCenterRepository->findAllActive() as $sc) {
            if (!$sc->isConfidential || $this->serviceCenterRepository->isUserAssignedToCenter($sc->id, $userId)) {
                $allowed[] = $sc->id;
            }
        }
        return $allowed;
    }

    private function assertCanManageServiceCenter(Request $request, ?int $serviceCenterId): void
    {
        if ($serviceCenterId === null || $serviceCenterId <= 0) {
            return;
        }
        $allowed = $this->resolveAllowedServiceCenterIds();
        if ($allowed !== null && !in_array($serviceCenterId, $allowed, true)) {
            Response::abort($request, 403, 'Du besitzt keine Berechtigung, Webhooks oder Monitoring-Tokens für dieses vertrauliche Service-Center zu verwalten.');
        }
    }
}
