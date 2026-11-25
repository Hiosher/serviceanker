<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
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
        $queryString = '';
        if (!empty($request->server['QUERY_STRING'])) {
            parse_str((string) $request->server['QUERY_STRING'], $params);
            $tab = $params['tab'] ?? 'queue';
            $params['subtab'] = ($tab === 'ingest') ? 'ingest' : ($params['subtab'] ?? 'queue');
            $params['tab'] = 'queue';
            $queryString = '?' . http_build_query($params);
        } else {
            $queryString = '?tab=queue';
        }

        Response::redirect('/admin/mail' . $queryString);
    }
}
