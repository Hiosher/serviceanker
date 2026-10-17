<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\DTOs\AuditLogFilterDto;
use App\Services\AuditLoggerService;
use App\Services\AuthService;

final readonly class DashboardController
{
    public function __construct(
        private AuthService $authService,
        private AuditLoggerService $auditLoggerService,
    ) {}

    public function index(Request $request): void
    {
        $recentAuditLogs = Session::hasPermission('audit.view')
            ? $this->auditLoggerService->getLogs(new AuditLogFilterDto(limit: 8))
            : [];

        View::render('dashboard/index', [
            'pageTitle'       => 'Dashboard – ServiceAnker ITSM',
            'activeUserCount' => $this->authService->countActiveUsers(),
            'auditLogCount'   => $this->auditLoggerService->countAll(),
            'recentAuditLogs' => $recentAuditLogs,
        ]);
    }
}
