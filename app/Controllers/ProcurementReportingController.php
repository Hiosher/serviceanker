<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\Procurement\ProcurementReportingFilterDto;
use App\Exceptions\NotFoundException;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\AppProcurementReportingService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

final readonly class ProcurementReportingController
{
    private AppProcurementReportingService $reportingService;
    private AppProcurementBlueprintRepository $blueprintRepository;
    private ServiceCenterRepository $serviceCenterRepository;

    public function __construct(
        ?AppProcurementReportingService $reportingService = null,
        ?AppProcurementBlueprintRepository $blueprintRepository = null,
        ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {
        $pdo = null;
        try {
            $pdo = Database::getConnection();
        } catch (Throwable) {
            $pdo = new class extends PDO { public function __construct() {} };
        }

        $procRepo = new AppProcurementRepository($pdo);
        $gateRepo = new AppProcurementGateRepository($pdo);
        $this->blueprintRepository = $blueprintRepository ?? new AppProcurementBlueprintRepository($pdo);
        $this->serviceCenterRepository = $serviceCenterRepository ?? new ServiceCenterRepository($pdo);

        $this->reportingService = $reportingService ?? new AppProcurementReportingService(
            pdo: $pdo,
            procurementRepository: $procRepo,
            gateRepository: $gateRepo,
            blueprintRepository: $this->blueprintRepository,
            serviceCenterRepository: $this->serviceCenterRepository,
        );
    }

    public function index(Request $request): void
    {
        $filter = $this->buildFilterFromRequest($request);
        $summary = $this->reportingService->getSummary($filter);
        $blueprints = $this->blueprintRepository->findAll();
        $serviceCenters = $this->filterVisibleServiceCenters($this->serviceCenterRepository->findAllActive(), $filter->allowedServiceCenterIds);

        View::render('procurement/reporting', [
            'pageTitle'      => Translator::trans('procurement.titles.reporting'),
            'summary'        => $summary,
            'filter'         => $filter,
            'blueprints'     => $blueprints,
            'serviceCenters' => $serviceCenters,
        ]);
    }

    public function showBlueprint(Request $request, string $id): void
    {
        try {
            $blueprintId = (int) $id;
            $filter = $this->buildFilterFromRequest($request);
            $detail = $this->reportingService->getBlueprintDetailReport($blueprintId, $filter);
            $serviceCenters = $this->filterVisibleServiceCenters($this->serviceCenterRepository->findAllActive(), $filter->allowedServiceCenterIds);

            View::render('procurement/reporting_blueprint', [
                'pageTitle'      => Translator::trans('procurement.titles.reporting_blueprint', ['name' => $detail->blueprintName]),
                'detail'         => $detail,
                'filter'         => $filter,
                'serviceCenters' => $serviceCenters,
            ]);
        } catch (NotFoundException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app-procurement/reporting');
        }
    }

    public function exportCsv(Request $request): void
    {
        $filter = $this->buildFilterFromRequest($request);
        $csv = $this->reportingService->generateCsvExport($filter);

        $filename = 'procurement_sla_report_' . gmdate('Y-m-d_His') . '.csv';

        Response::sendSecurityHeaders();
        header('Content-Security-Policy: sandbox');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: private, no-transform, no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo $csv;
        exit;
    }

    private function buildFilterFromRequest(Request $request): ProcurementReportingFilterDto
    {
        $utc = new DateTimeZone('UTC');

        $fromStr = trim((string) $request->input('date_from', ''));
        $toStr   = trim((string) $request->input('date_to', ''));
        $scIdRaw = (int) $request->input('service_center_id', 0);
        $bpIdRaw = (int) $request->input('blueprint_id', 0);
        $status  = trim((string) $request->input('status', ''));

        $dateFrom = null;
        if ($fromStr !== '') {
            try {
                $dateFrom = new DateTimeImmutable($fromStr, $utc);
            } catch (Throwable) {}
        }

        $dateTo = null;
        if ($toStr !== '') {
            try {
                $dateTo = new DateTimeImmutable($toStr, $utc);
            } catch (Throwable) {}
        }

        $allowedScIds = $this->resolveAllowedServiceCenterIds();
        if ($scIdRaw > 0 && $allowedScIds !== null && !in_array($scIdRaw, $allowedScIds, true)) {
            Response::abort($request, 403, Translator::trans('procurement.messages.access_denied'));
        }

        return new ProcurementReportingFilterDto(
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            serviceCenterId: $scIdRaw > 0 ? $scIdRaw : null,
            blueprintId: $bpIdRaw > 0 ? $bpIdRaw : null,
            status: $status !== '' ? $status : null,
            allowedServiceCenterIds: $allowedScIds,
        );
    }

    /**
     * @return list<int>|null
     */
    private function resolveAllowedServiceCenterIds(): ?array
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('service_center.view_all')) {
            return null;
        }
        $userId = (int) Session::get('user_id', 0);
        $visible = [];
        foreach ($this->serviceCenterRepository->findAllActive() as $sc) {
            if (!$sc->isConfidential) {
                $visible[(int) $sc->id] = true;
            }
        }
        if ($userId > 0) {
            foreach ($this->serviceCenterRepository->findCentersForUser($userId) as $sc) {
                $visible[(int) $sc->id] = true;
            }
        }
        return array_values(array_map('intval', array_keys($visible)));
    }

    /**
     * @param list<\App\Models\ServiceCenter> $centers
     * @param list<int>|null $allowedScIds
     * @return list<\App\Models\ServiceCenter>
     */
    private function filterVisibleServiceCenters(array $centers, ?array $allowedScIds): array
    {
        if ($allowedScIds === null) {
            return $centers;
        }
        return array_values(array_filter(
            $centers,
            static fn($sc): bool => in_array((int) $sc->id, $allowedScIds, true)
        ));
    }
}
