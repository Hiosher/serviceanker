<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\PaginationDto;
use App\Enums\IrmQueueStatus;
use App\Enums\SystemModule;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\ChangeWorkflowRepository;
use App\Repositories\IrmRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\ApprovalHubService;
use App\Services\ModuleManagementService;

final readonly class OrderController
{
    public function __construct(
        private ?IrmRepository $irmRepository = null,
        private ?ModuleManagementService $moduleService = null,
        private ?ChangeManagementRepository $changeRepository = null,
        private ?ChangeWorkflowRepository $changeWorkflowRepository = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?ApprovalHubService $approvalHubService = null,
    ) {}

    public function index(Request $request): void
    {
        $moduleService        = $this->moduleService ?? new ModuleManagementService();
        $isTicketingEnabled   = $moduleService->isEnabled(SystemModule::TICKETING);
        $isIrmEnabled         = $moduleService->isEnabled(SystemModule::IRM);
        $isChangeEnabled      = $moduleService->isEnabled(SystemModule::CHANGE_MANAGEMENT);
        $isProcurementEnabled = $moduleService->isEnabled(SystemModule::APP_PROCUREMENT);
        $isVulnEnabled        = $moduleService->isEnabled(SystemModule::VULNERABILITY_MANAGEMENT);

        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('portal.messages.unauthenticated'));
            return;
        }
        $roleSlug          = (string) Session::get('role_slug', 'requester');
        $isReadOnlyRevisor = Session::isReadOnlyRevisor();
        $requestedTab      = (string) $request->query('tab', 'my-orders');

        $userEntitlements      = [];
        $userEntitlementsTotal = 0;
        $entitlementsPagination = null;
        $pendingQueueItems     = [];
        $pendingQueueTotal     = 0;
        $queuePagination       = null;
        $myChanges             = [];
        $myChangesTotal        = 0;
        $myChangesPagination   = null;

        $canFulfill = !$isReadOnlyRevisor
            && ($roleSlug === 'admin' || Session::hasPermission('irm.fulfillment.process'));

        $approvalHub = $this->approvalHubService ?? new ApprovalHubService(
            moduleService:            $moduleService,
            serviceCenterRepository:  $this->serviceCenterRepository,
            irmRepository:            $this->irmRepository,
            changeWorkflowRepository: $this->changeWorkflowRepository,
        );
        $approvalSummary = $approvalHub->getPendingApprovalsForUser($userId, $roleSlug, $isReadOnlyRevisor);

        $canReview = !$approvalSummary->isEmpty()
            || (!$isReadOnlyRevisor && (
                $roleSlug === 'admin'
                || Session::hasPermission('approval.decide')
                || Session::hasPermission('change.approve')
                || Session::hasPermission('irm.certification.review')
                || Session::hasPermission('procurement.gate.decide')
                || Session::hasPermission('vulnerability.exception.approve')
            ));

        $allowedTabs = ['my-orders'];
        if ($canReview) {
            $allowedTabs[] = 'approvals';
        }
        if ($canFulfill) {
            $allowedTabs[] = 'queue';
        }
        $activeTab = in_array($requestedTab, $allowedTabs, true) ? $requestedTab : 'my-orders';

        if ($isChangeEnabled && $this->changeRepository !== null) {
            $myChangesTotal = $this->changeRepository->countChanges(requesterId: $userId);
            if ($activeTab === 'my-orders' && $myChangesTotal > 0) {
                $myChangesPagination = PaginationDto::fromRequest(
                    request:         $request,
                    totalItems:      $myChangesTotal,
                    basePath:        '/orders',
                    queryParams:     ['tab' => 'my-orders'],
                    pageParam:       'changes_page',
                    perPageParam:    'changes_per_page',
                    fragment:        'orders-my-changes',
                );
                $myChanges = $this->changeRepository->listChanges(
                    requesterId: $userId,
                    limit:       $myChangesPagination->limit(),
                    offset:      $myChangesPagination->offset(),
                );
            }
        }

        if ($isIrmEnabled && $this->irmRepository !== null) {
            $allUserEntitlements = $this->irmRepository->findUserEntitlements($userId);
            $userEntitlementsTotal = count($allUserEntitlements);
            if ($activeTab === 'my-orders') {
                $pagedEntitlements = PaginationDto::paginateArray(
                    allItems:        $allUserEntitlements,
                    request:         $request,
                    basePath:        '/orders',
                    queryParams:     ['tab' => 'my-orders'],
                    autoModeEnabled: $myChangesTotal === 0,
                    viewportKey:     'orders_my_entitlements',
                );
                $userEntitlements = $pagedEntitlements['items'];
                $entitlementsPagination = $pagedEntitlements['pagination'];
            } else {
                $userEntitlements = $allUserEntitlements;
            }

            if ($canFulfill) {
                $pendingQueueTotal = $this->irmRepository->countQueueItems(IrmQueueStatus::PENDING);
                if ($activeTab === 'queue') {
                    $queuePagination = PaginationDto::fromRequest(
                        request:         $request,
                        totalItems:      $pendingQueueTotal,
                        basePath:        '/orders',
                        queryParams:     ['tab' => 'queue'],
                        autoModeEnabled: true,
                        viewportKey:     'orders_queue',
                    );
                    $pendingQueueItems = $this->irmRepository->findAllQueueItems(
                        status: IrmQueueStatus::PENDING,
                        limit:  $queuePagination->limit(),
                        offset: $queuePagination->offset(),
                    );
                }
            }
        }

        View::render('orders/index', [
            'pageTitle'                  => $activeTab === 'approvals'
                ? Translator::trans('navigation.items.my_approvals')
                : Translator::trans('portal.page_titles.orders'),
            'activeTab'                  => $activeTab,
            'isTicketingEnabled'         => $isTicketingEnabled,
            'isIrmEnabled'               => $isIrmEnabled,
            'isChangeEnabled'            => $isChangeEnabled,
            'isProcurementEnabled'       => $isProcurementEnabled,
            'isVulnEnabled'              => $isVulnEnabled,
            'canReview'                  => $canReview,
            'canFulfill'                 => $canFulfill,
            'userEntitlements'           => $userEntitlements,
            'userEntitlementsTotal'      => $userEntitlementsTotal,
            'entitlementsPagination'     => $entitlementsPagination,
            'pendingQueueItems'          => $pendingQueueItems,
            'pendingQueueTotal'          => $pendingQueueTotal,
            'queuePagination'            => $queuePagination,
            'campaigns'                  => $approvalSummary->irmCampaigns,
            'myChanges'                  => $myChanges,
            'myChangesTotal'             => $myChangesTotal,
            'myChangesPagination'        => $myChangesPagination,
            'pendingTicketApprovals'     => $approvalSummary->ticketApprovals,
            'pendingChangeApprovals'     => $approvalSummary->changeApprovals,
            'pendingProcurementRequests' => $approvalSummary->procurementRequests,
            'pendingVulnExceptions'      => $approvalSummary->vulnerabilityExceptions,
            'approvalSummary'            => $approvalSummary,
            'userId'                     => $userId,
        ]);
    }
}
