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
use App\Services\ModuleManagementService;

final readonly class OrderController
{
    public function __construct(
        private ?IrmRepository $irmRepository = null,
        private ?ModuleManagementService $moduleService = null,
        private ?ChangeManagementRepository $changeRepository = null,
        private ?ChangeWorkflowRepository $changeWorkflowRepository = null,
    ) {}

    public function index(Request $request): void
    {
        $moduleService      = $this->moduleService ?? new ModuleManagementService();
        $isTicketingEnabled = $moduleService->isEnabled(SystemModule::TICKETING);
        $isIrmEnabled       = $moduleService->isEnabled(SystemModule::IRM);
        $isChangeEnabled    = $moduleService->isEnabled(SystemModule::CHANGE_MANAGEMENT);

        $userId    = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('portal.messages.unauthenticated'));
            return;
        }
        $roleSlug  = (string) Session::get('base_role', Session::get('role_slug', 'requester'));
        $activeTab = (string) $request->query('tab', 'my-orders');

        $userEntitlements      = [];
        $pendingQueueItems     = [];
        $campaigns             = [];
        $myChanges             = [];
        $pendingChangeApprovals = [];

        if ($isIrmEnabled && $this->irmRepository !== null) {
            $userEntitlements = $this->irmRepository->findUserEntitlements($userId);

            if ($roleSlug === 'admin' || Session::hasPermission('irm.fulfillment.process')) {
                $pendingQueueItems = $this->irmRepository->findPendingQueueItems(50);
            }

            if ($roleSlug === 'admin' || Session::hasPermission('irm.certification.review')) {
                $campaigns = $this->irmRepository->findCampaignsForReviewer($userId);
            }
        }

        if ($isChangeEnabled) {
            if ($this->changeRepository !== null) {
                $myChanges = $this->changeRepository->listChanges(requesterId: $userId, limit: 25);
            }
            if ($this->changeWorkflowRepository !== null && ($roleSlug === 'admin' || $roleSlug === 'teamlead' || Session::hasPermission('change.approve'))) {
                $pendingChangeApprovals = $this->changeWorkflowRepository->findPendingApprovalsForUser(
                    $userId,
                    $roleSlug,
                    in_array($roleSlug, ['admin', 'teamlead'], true)
                );
            }
        }

        View::render('orders/index', [
            'pageTitle'              => Translator::trans('portal.page_titles.orders'),
            'activeTab'              => $activeTab,
            'isTicketingEnabled'     => $isTicketingEnabled,
            'isIrmEnabled'           => $isIrmEnabled,
            'isChangeEnabled'        => $isChangeEnabled,
            'userEntitlements'       => $userEntitlements,
            'pendingQueueItems'      => $pendingQueueItems,
            'campaigns'              => $campaigns,
            'myChanges'              => $myChanges,
            'pendingChangeApprovals' => $pendingChangeApprovals,
            'userId'                 => $userId,
        ]);
    }
}
