<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Enums\SystemModule;
use App\Repositories\IrmRepository;
use App\Services\ModuleManagementService;

final readonly class OrderController
{
    public function __construct(
        private ?IrmRepository $irmRepository = null,
        private ?ModuleManagementService $moduleService = null,
    ) {}

    public function index(Request $request): void
    {
        $moduleService      = $this->moduleService ?? new ModuleManagementService();
        $isTicketingEnabled = $moduleService->isEnabled(SystemModule::TICKETING);
        $isIrmEnabled       = $moduleService->isEnabled(SystemModule::IRM);

        $userId    = (int) Session::get('user_id', 1);
        $activeTab = (string) $request->query('tab', 'my-orders');

        $userEntitlements  = [];
        $pendingQueueItems = [];
        $campaigns         = [];

        if ($isIrmEnabled && $this->irmRepository !== null) {
            $userEntitlements = $this->irmRepository->findUserEntitlements($userId);

            $roleSlug = (string) Session::get('role_slug', 'requester');
            if ($roleSlug === 'admin' || Session::hasPermission('irm.fulfillment.process')) {
                $pendingQueueItems = $this->irmRepository->findPendingQueueItems(50);
            }

            if ($roleSlug === 'admin' || Session::hasPermission('irm.certification.review')) {
                $campaigns = $this->irmRepository->findCampaignsForReviewer($userId);
            }
        }

        View::render('orders/index', [
            'pageTitle'          => 'Aufträge & Anträge – ServiceAnker',
            'activeTab'          => $activeTab,
            'isTicketingEnabled' => $isTicketingEnabled,
            'isIrmEnabled'       => $isIrmEnabled,
            'userEntitlements'   => $userEntitlements,
            'pendingQueueItems'  => $pendingQueueItems,
            'campaigns'          => $campaigns,
            'userId'             => $userId,
        ]);
    }
}
