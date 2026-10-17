<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Enums\MailQueueStatus;
use App\Repositories\ServiceCenterRepository;
use App\Services\MailMonitorService;

final readonly class MailMonitorController
{
    private const PER_PAGE = 25;

    public function __construct(
        private MailMonitorService $mailMonitorService,
        private ServiceCenterRepository $serviceCenterRepository,
    ) {}

    public function index(Request $request): void
    {
        $userId   = (int) (Session::get('user_id') ?? 1);
        $userRole = (string) (Session::get('role_slug') ?? 'agent');

        $tab              = (string) $request->input('tab', 'queue');
        $rawStatus        = (string) $request->input('status', '');
        $actionTaken      = (string) $request->input('action', '');
        $search           = trim((string) $request->input('search', '')) ?: null;
        $page             = max(1, (int) $request->input('page', 1));
        $serviceCenterIdRaw = $request->input('service_center_id');
        $serviceCenterId  = ($serviceCenterIdRaw !== null && $serviceCenterIdRaw !== '') ? (int) $serviceCenterIdRaw : null;

        // Service-Center-Rechteprüfung für Teamleads (ESM Scoping)
        $allowedCenters = $this->serviceCenterRepository->findAll();
        if ($userRole === 'teamlead') {
            $userCenters = $this->serviceCenterRepository->findCentersForUser($userId);
            if (!empty($userCenters)) {
                $allowedCenterIds = array_map(static fn($c) => $c->id, $userCenters);
                if ($serviceCenterId === null || !in_array($serviceCenterId, $allowedCenterIds, true)) {
                    $serviceCenterId = $userCenters[0]->id;
                }
                $allowedCenters = $userCenters;
            }
        }

        $statusEnum = null;
        if ($rawStatus !== '') {
            $statusEnum = MailQueueStatus::tryFrom($rawStatus);
        }

        $stats  = $this->mailMonitorService->getStats($serviceCenterId);
        $offset = ($page - 1) * self::PER_PAGE;

        $queueItems = [];
        $ingestLogs = [];
        $totalItems = 0;

        if ($tab === 'ingest') {
            $ingestLogs = $this->mailMonitorService->getIngestLogs(
                actionTaken:     $actionTaken !== '' ? $actionTaken : null,
                serviceCenterId: $serviceCenterId,
                search:          $search,
                limit:           self::PER_PAGE,
                offset:          $offset,
            );
            $totalItems = $this->mailMonitorService->countIngestLogs(
                actionTaken:     $actionTaken !== '' ? $actionTaken : null,
                serviceCenterId: $serviceCenterId,
                search:          $search,
            );
        } else {
            $tab = 'queue';
            $queueItems = $this->mailMonitorService->getQueueItems(
                status:          $statusEnum,
                serviceCenterId: $serviceCenterId,
                search:          $search,
                limit:           self::PER_PAGE,
                offset:          $offset,
            );
            $totalItems = $this->mailMonitorService->countQueueItems(
                status:          $statusEnum,
                serviceCenterId: $serviceCenterId,
                search:          $search,
            );
        }

        $totalPages = max(1, (int) ceil($totalItems / self::PER_PAGE));

        View::render('admin/mail/monitor', [
            'pageTitle'       => 'Mail-Monitor &amp; Queue-Manager – ServiceAnker',
            'tab'             => $tab,
            'stats'           => $stats,
            'queueItems'      => $queueItems,
            'ingestLogs'      => $ingestLogs,
            'allowedCenters'  => $allowedCenters,
            'serviceCenterId' => $serviceCenterId,
            'rawStatus'       => $rawStatus,
            'actionTaken'     => $actionTaken,
            'search'          => $search,
            'page'            => $page,
            'totalPages'      => $totalPages,
            'totalItems'      => $totalItems,
            'userRole'        => $userRole,
        ]);
    }
}
