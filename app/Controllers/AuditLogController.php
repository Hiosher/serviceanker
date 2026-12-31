<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\CsvSafetyHelper;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AuditLogFilterDto;
use App\DTOs\PaginationDto;
use App\DTOs\RecordAuditLogDto;
use App\Models\AuditLog;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use Throwable;

final readonly class AuditLogController
{
    public function __construct(
        private AuditLoggerService $auditLoggerService,
        private ?UserRepository $userRepository = null,
    ) {}

    public function index(Request $request): void
    {
        $this->renderAuditView($request, 'audit/index', Translator::trans('reports.audit.page_title'));
    }

    public function revisor(Request $request): void
    {
        $this->renderAuditView($request, 'revisor/index', Translator::trans('reports.audit.revisor_page_title'));
    }

    /**
     * Gefilterter, modulunabhängiger CSV-Export des Audit-Logs für /revisor/export & /audit/export (F-094).
     */
    public function exportCsv(Request $request): void
    {
        $this->assertGlobalAuditClearance($request);
        $parsed = $this->buildFilterFromRequest($request, ignorePagination: true);
        $baseFilter = $parsed['filter'];
        $canViewIp = Session::hasPermission('audit.view_ip');

        $actorUserId = (int) Session::get('user_id', 0);
        try {
            $this->auditLoggerService->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'audit_log',
                entityId:    0,
                action:      'audit_csv_exported',
                oldValues:   null,
                newValues:   [
                    'entity_type'   => $baseFilter->entityType,
                    'action'        => $baseFilter->action,
                    'actor_user_id' => $baseFilter->actorUserId,
                    'entity_id'     => $baseFilter->entityId,
                    'date_from'     => $baseFilter->dateFrom,
                    'date_to'       => $baseFilter->dateTo,
                    'has_query'     => $baseFilter->searchQuery !== null && $baseFilter->searchQuery !== '',
                ],
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            ));
        } catch (Throwable) {
            // Export nicht blockieren, falls Audit-Write in Read-Only-Snapshot fehlschlägt
        }

        $filename = 'serviceanker_audit_log_' . gmdate('Y-m-d_His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'none'");
        header('Cache-Control: no-store, no-cache, must-revalidate, private');

        $out = fopen('php://output', 'wb');
        if ($out === false) {
            return;
        }
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, CsvSafetyHelper::sanitizeRow([
            'ID',
            Translator::trans('reports.audit.table.col_timestamp'),
            Translator::trans('reports.audit.table.col_actor'),
            Translator::trans('reports.audit.table.col_entity'),
            Translator::trans('reports.audit.table.col_id'),
            Translator::trans('reports.audit.table.col_action'),
            Translator::trans('reports.audit.table.col_old_value'),
            Translator::trans('reports.audit.table.col_new_value'),
            Translator::trans('reports.audit.table.col_ip_address'),
        ]), ';', '"', '');

        $maxExportRows = 5000;
        $chunkSize = 500;
        for ($offset = 0; $offset < $maxExportRows; $offset += $chunkSize) {
            $chunkFilter = new AuditLogFilterDto(
                entityType:  $baseFilter->entityType,
                entityId:    $baseFilter->entityId,
                action:      $baseFilter->action,
                actorUserId: $baseFilter->actorUserId,
                limit:       $chunkSize,
                offset:      $offset,
                dateFrom:    $baseFilter->dateFrom,
                dateTo:      $baseFilter->dateTo,
                searchQuery: $baseFilter->searchQuery,
            );
            $rows = $this->auditLoggerService->getLogs($chunkFilter);
            if ($rows === []) {
                break;
            }
            foreach ($rows as $log) {
                $actorName = $log->actorFullName
                    ?? $log->actorUsername
                    ?? ($log->actorUserId !== null
                        ? Translator::trans('reports.audit.table.user_fallback', ['id' => (string) $log->actorUserId])
                        : Translator::trans('reports.audit.table.system_cron'));
                $oldJson = $log->oldValues !== null ? (json_encode($log->oldValues, JSON_UNESCAPED_UNICODE) ?: '') : '';
                $newJson = $log->newValues !== null ? (json_encode($log->newValues, JSON_UNESCAPED_UNICODE) ?: '') : '';
                $ipText = $canViewIp
                    ? (string) ($log->ipAddress ?? '')
                    : Translator::trans('reports.audit.table.ip_hidden_badge');

                fputcsv($out, CsvSafetyHelper::sanitizeRow([
                    (string) $log->id,
                    $log->createdAt->format('Y-m-d H:i:s') . ' UTC',
                    $actorName,
                    $log->entityType,
                    (string) $log->entityId,
                    $log->action,
                    $oldJson,
                    $newJson,
                    $ipText,
                ]), ';', '"', '');
            }
            if (count($rows) < $chunkSize) {
                break;
            }
        }

        fclose($out);
        exit;
    }

    /**
     * Löst einen klickbaren internen Drilldown-Pfad für geprüfte Audit-Entitäten auf (F-094).
     */
    public static function resolveEntityUrl(string $entityType, int $entityId): ?string
    {
        if ($entityId <= 0) {
            return null;
        }

        return match (strtolower(trim($entityType))) {
            'ticket', 'ticket_approval', 'ticket_comment' => '/tickets/' . $entityId,
            'change', 'change_request', 'change_approval' => '/changes/' . $entityId,
            'problem'                                     => '/problems/' . $entityId,
            'major_incident'                              => '/major-incidents/' . $entityId . '/war-room',
            'configuration_item', 'cmdb_ci', 'ci'         => '/cmdb/' . $entityId,
            'ci_baseline'                                 => '/cmdb/baselines/' . $entityId,
            'app_procurement', 'procurement'              => '/app-procurement/' . $entityId,
            'contract', 'it_contract'                     => '/contracts/' . $entityId,
            'license', 'software_license'                 => '/licenses/' . $entityId,
            'kb_article', 'knowledge_base'                => '/kb/' . $entityId,
            'vulnerability_finding'                       => '/vulnerabilities/findings/' . $entityId,
            'vulnerability_advisory'                      => '/vulnerabilities/advisories/' . $entityId,
            'vulnerability_campaign'                      => '/vulnerabilities/campaigns/' . $entityId,
            'irm_certification_campaign'                  => '/irm/certification/' . $entityId,
            'role'                                        => '/admin/roles/' . $entityId . '/permissions',
            default                                       => null,
        };
    }

    private function renderAuditView(Request $request, string $template, string $pageTitle): void
    {
        $this->assertGlobalAuditClearance($request);
        $parsed = $this->buildFilterFromRequest($request, ignorePagination: false);
        $baseFilter = $parsed['filter'];

        $filteredCount = $this->auditLoggerService->countByFilter($baseFilter);
        $basePath = $template === 'revisor/index' ? '/revisor' : '/audit';
        $viewportKey = $template === 'revisor/index' ? 'revisor' : 'audit';
        $limitSelection = PaginationDto::resolvePerPageSelection(
            request:         $request,
            defaultPerPage:  100,
            allowedPerPages: [50, 100, 250, 500],
            param:           'limit',
            autoModeEnabled: true,
            viewportKey:     $viewportKey,
            autoMinPerPage:  10,
            autoMaxPerPage:  250,
        );
        $pagination = PaginationDto::create(
            requestedPage:   $parsed['page'],
            perPage:         $limitSelection['perPage'],
            totalItems:      $filteredCount,
            basePath:        $basePath,
            queryParams:     [
                'entity_type'   => $baseFilter->entityType,
                'action'        => $baseFilter->action,
                'actor_user_id' => $baseFilter->actorUserId,
                'entity_id'     => $baseFilter->entityId,
                'date_from'     => $baseFilter->dateFrom,
                'date_to'       => $baseFilter->dateTo,
                'q'             => $baseFilter->searchQuery,
            ],
            defaultPerPage:  100,
            allowedPerPages: [50, 100, 250, 500],
            perPageParam:    'limit',
            autoModeEnabled: true,
            isAutoActive:    $limitSelection['isAutoActive'],
            viewportKey:     $viewportKey,
            autoMinPerPage:  10,
            autoMaxPerPage:  250,
        );

        $filter = new AuditLogFilterDto(
            entityType:  $baseFilter->entityType,
            entityId:    $baseFilter->entityId,
            action:      $baseFilter->action,
            actorUserId: $baseFilter->actorUserId,
            limit:       $pagination->limit(),
            offset:      $pagination->offset(),
            dateFrom:    $baseFilter->dateFrom,
            dateTo:      $baseFilter->dateTo,
            searchQuery: $baseFilter->searchQuery,
        );

        $logs = $this->auditLoggerService->getLogs($filter);
        $summaryStats = $this->auditLoggerService->getSummaryStats();

        $entityLinks = [];
        foreach ($logs as $log) {
            $url = self::resolveEntityUrl($log->entityType, $log->entityId);
            if ($url !== null) {
                $entityLinks[$log->id] = $url;
            }
        }

        $actors = [];
        if ($this->userRepository !== null) {
            try {
                $actors = $this->userRepository->findAll();
            } catch (Throwable) {
                $actors = [];
            }
        }

        View::render($template, [
            'pageTitle'     => $pageTitle,
            'logs'          => $logs,
            'entityTypes'   => $this->auditLoggerService->getDistinctEntityTypes(),
            'actions'       => $this->auditLoggerService->getDistinctActions(),
            'actors'        => $actors,
            'totalCount'    => $summaryStats['total'],
            'filteredCount' => $filteredCount,
            'summaryStats'  => $summaryStats,
            'filter'        => $filter,
            'currentPage'   => $pagination->page,
            'totalPages'    => $pagination->totalPages(),
            'pagination'    => $pagination,
            'entityLinks'   => $entityLinks,
        ]);
    }

    /**
     * SA-AUD-M08: Globale Audit-Logs enthalten old_values/new_values aller Service-Center (inkl. vertraulicher Center).
     * Benutzerdefinierte Rollen mit `audit.view` ohne `service_center.view_all` (außer System-Admin/Revisor) werden fail-closed abgewiesen.
     */
    private function assertGlobalAuditClearance(Request $request): void
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $hasGlobalClearance = $roleSlug === 'admin'
            || Session::isReadOnlyRevisor()
            || Session::hasPermission('service_center.view_all');
        if (!$hasGlobalClearance) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }
    }

    /**
     * @return array{filter: AuditLogFilterDto, page: int, limit: int}
     */
    private function buildFilterFromRequest(Request $request, bool $ignorePagination): array
    {
        $entityType = trim((string) $request->input('entity_type', ''));
        $action     = trim((string) $request->input('action', ''));
        $actorRaw   = (int) $request->input('actor_user_id', 0);
        $entityId   = (int) $request->input('entity_id', 0);
        $dateFrom   = trim((string) $request->input('date_from', ''));
        $dateTo     = trim((string) $request->input('date_to', ''));
        $searchQ    = trim((string) $request->input('q', ''));
        $limitRaw   = (int) $request->input('limit', 100);
        $limit      = in_array($limitRaw, [50, 100, 250, 500], true) ? $limitRaw : 100;
        $page       = $ignorePagination ? 1 : max(1, (int) $request->input('page', 1));
        $offset     = $ignorePagination ? 0 : (($page - 1) * $limit);

        $validDateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) === 1 ? $dateFrom : null;
        $validDateTo   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) === 1 ? $dateTo : null;

        return [
            'filter' => new AuditLogFilterDto(
                entityType:  $entityType !== '' ? $entityType : null,
                entityId:    $entityId > 0 ? $entityId : null,
                action:      $action !== '' ? $action : null,
                actorUserId: $actorRaw > 0 ? $actorRaw : null,
                limit:       $limit,
                offset:      $offset,
                dateFrom:    $validDateFrom,
                dateTo:      $validDateTo,
                searchQuery: $searchQ !== '' ? $searchQ : null,
            ),
            'page'  => $page,
            'limit' => $limit,
        ];
    }
}
