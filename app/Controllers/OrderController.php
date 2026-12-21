<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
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

        $userEntitlements  = [];
        $pendingQueueItems = [];
        $myChanges         = [];

        $canFulfill = !$isReadOnlyRevisor
            && ($roleSlug === 'admin' || Session::hasPermission('irm.fulfillment.process'));

        if ($isIrmEnabled && $this->irmRepository !== null) {
            $userEntitlements = $this->irmRepository->findUserEntitlements($userId);

            if ($canFulfill) {
                $pendingQueueItems = $this->irmRepository->findPendingQueueItems(50);
            }
        }

        if ($isChangeEnabled && $this->changeRepository !== null) {
            $myChanges = $this->changeRepository->listChanges(requesterId: $userId, limit: 25);
        }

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
            'pendingQueueItems'          => $pendingQueueItems,
            'campaigns'                  => $approvalSummary->irmCampaigns,
            'myChanges'                  => $myChanges,
            'pendingTicketApprovals'     => $approvalSummary->ticketApprovals,
            'pendingChangeApprovals'     => $approvalSummary->changeApprovals,
            'pendingProcurementRequests' => $approvalSummary->procurementRequests,
            'pendingVulnExceptions'      => $approvalSummary->vulnerabilityExceptions,
            'approvalSummary'            => $approvalSummary,
            'userId'                     => $userId,
        ]);
    }
}
