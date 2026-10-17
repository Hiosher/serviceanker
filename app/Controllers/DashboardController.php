<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\DTOs\AuditLogFilterDto;
use App\Services\AuditLoggerService;
use App\Services\AuthService;
use App\Services\StatusPageService;
use App\Services\TicketService;

final readonly class DashboardController
{
    public function __construct(
        private AuthService $authService,
        private AuditLoggerService $auditLoggerService,
        private TicketService $ticketService,
        private ?StatusPageService $statusPageService = null,
    ) {}

    public function index(Request $request): void
    {
        $userId     = (int) Session::get('user_id', 0);
        $canViewAll = Session::hasPermission('ticket.view.all');

        $recentAuditLogs = Session::hasPermission('audit.view')
            ? $this->auditLoggerService->getLogs(new AuditLogFilterDto(limit: 8))
            : [];

        $activeBanners = $this->statusPageService !== null
            ? $this->statusPageService->getActivePortalBanners()
            : [];

        View::render('dashboard/index', [
            'pageTitle'       => 'Dashboard – ServiceAnker ITSM',
            'activeUserCount' => $this->authService->countActiveUsers(),
            'auditLogCount'   => $this->auditLoggerService->countAll(),
            'ticketStats'     => $this->ticketService->getSummaryStatsForUser($userId, $canViewAll),
            'recentAuditLogs' => $recentAuditLogs,
            'activeBanners'   => $activeBanners,
        ]);
    }
}
