<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AuditLogFilterDto;
use App\Services\AuditLoggerService;

final readonly class AuditLogController
{
    public function __construct(
        private AuditLoggerService $auditLoggerService,
    ) {}

    public function index(Request $request): void
    {
        $entityType = trim((string) $request->input('entity_type', ''));
        $action     = trim((string) $request->input('action', ''));
        $limitRaw   = (int) $request->input('limit', 100);

        $filter = new AuditLogFilterDto(
            entityType: $entityType !== '' ? $entityType : null,
            action:     $action !== '' ? $action : null,
            limit:      $limitRaw > 0 ? $limitRaw : 100,
        );

        View::render('audit/index', [
            'pageTitle'   => Translator::trans('reports.audit.page_title'),
            'logs'        => $this->auditLoggerService->getLogs($filter),
            'entityTypes' => $this->auditLoggerService->getDistinctEntityTypes(),
            'actions'     => $this->auditLoggerService->getDistinctActions(),
            'totalCount'  => $this->auditLoggerService->countAll(),
            'filter'      => $filter,
        ]);
    }

    public function revisor(Request $request): void
    {
        $entityType = trim((string) $request->input('entity_type', ''));
        $action     = trim((string) $request->input('action', ''));
        $limitRaw   = (int) $request->input('limit', 100);

        $filter = new AuditLogFilterDto(
            entityType: $entityType !== '' ? $entityType : null,
            action:     $action !== '' ? $action : null,
            limit:      $limitRaw > 0 ? $limitRaw : 100,
        );

        View::render('revisor/index', [
            'pageTitle'   => Translator::trans('reports.audit.revisor_page_title'),
            'logs'        => $this->auditLoggerService->getLogs($filter),
            'entityTypes' => $this->auditLoggerService->getDistinctEntityTypes(),
            'actions'     => $this->auditLoggerService->getDistinctActions(),
            'totalCount'  => $this->auditLoggerService->countAll(),
            'filter'      => $filter,
        ]);
    }
}
