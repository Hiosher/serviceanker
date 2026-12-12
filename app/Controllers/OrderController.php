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
use App\Services\ModuleManagementService;

final readonly class OrderController
{
    public function __construct(
        private ?IrmRepository $irmRepository = null,
        private ?ModuleManagementService $moduleService = null,
        private ?ChangeManagementRepository $changeRepository = null,
        private ?ChangeWorkflowRepository $changeWorkflowRepository = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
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
        $roleSlug  = (string) Session::get('role_slug', 'requester');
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
                $allowedScIds = $this->resolveAllowedServiceCenterIds($userId, $roleSlug);
                $pendingChangeApprovals = $this->changeWorkflowRepository->findPendingApprovalsForUser(
                    $userId,
                    $roleSlug,
                    in_array($roleSlug, ['admin', 'teamlead'], true),
                    $allowedScIds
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

    /**
     * @return list<int>|null
     */
    private function resolveAllowedServiceCenterIds(int $userId, string $roleSlug): ?array
    {
        if (in_array($roleSlug, ['admin', 'revisor'], true) || Session::hasPermission('service_center.view_all')) {
            return null;
        }
        if ($this->serviceCenterRepository === null) {
            return [];
        }
        $visible = [];
        foreach ($this->serviceCenterRepository->findAllActive() as $sc) {
            if (!$sc->isConfidential) {
                $visible[(int) $sc->id] = true;
            }
        }
        foreach ($this->serviceCenterRepository->findCentersForUser($userId) as $sc) {
            $visible[(int) $sc->id] = true;
        }
        return array_values(array_map('intval', array_keys($visible)));
    }
}
