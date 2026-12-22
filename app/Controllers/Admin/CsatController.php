<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\Csat\CsatConfigurationDto;
use App\DTOs\Csat\CsatReportFilterDto;
use App\DTOs\PaginationDto;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use App\Services\CsatService;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Administrativer Controller für das CSAT-Dashboard und globale Systemeinstellungen (F-008).
 * Zugriff für Admins, Teamleads und Revisoren nach RBAC.
 */
final readonly class CsatController
{
    public function __construct(
        private CsatService $csatService,
        private ServiceCenterRepository $serviceCenterRepository,
        private ServiceCatalogRepository $serviceCatalogRepository,
        private UserRepository $userRepository,
        private ?\App\Services\ServiceCenterScopeService $scopeService = null,
    ) {}

    public function index(Request $request): void
    {
        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $userRole = UserRole::tryFrom($roleSlug) ?? UserRole::REQUESTER;

        $dateFromStr = trim((string) $request->input('date_from', ''));
        $dateToStr   = trim((string) $request->input('date_to', ''));
        $scIdRaw     = $request->input('service_center_id');
        $agentIdRaw  = $request->input('agent_id');
        $catItemIdRaw = $request->input('catalog_item_id');
        $ratingRaw   = $request->input('rating');

        $utc      = new DateTimeZone('UTC');
        $dateFrom = self::parseFilterDate($dateFromStr, '00:00:00', $utc);
        $dateTo   = self::parseFilterDate($dateToStr, '23:59:59', $utc);
        if ($dateFrom === null) {
            $dateFromStr = '';
        }
        if ($dateTo === null) {
            $dateToStr = '';
        }
        $scId     = $scIdRaw !== null && is_numeric($scIdRaw) && (int) $scIdRaw > 0 ? (int) $scIdRaw : null;
        $agentId  = $agentIdRaw !== null && is_numeric($agentIdRaw) && (int) $agentIdRaw > 0 ? (int) $agentIdRaw : null;
        $catItemId = $catItemIdRaw !== null && is_numeric($catItemIdRaw) && (int) $catItemIdRaw > 0 ? (int) $catItemIdRaw : null;
        $rating   = $ratingRaw !== null && is_numeric($ratingRaw) && (int) $ratingRaw >= 1 && (int) $ratingRaw <= 5 ? (int) $ratingRaw : null;

        $filter = new CsatReportFilterDto(
            dateFrom:        $dateFrom,
            dateTo:          $dateTo,
            serviceCenterId: $scId,
            agentId:         $agentId,
            catalogItemId:   $catItemId,
            rating:          $rating,
        );

        $metrics = $this->csatService->getMetrics($filter, $userId, $userRole);

        $totalFeedbacks = $this->csatService->getFeedbackCount($filter, $userId, $userRole);
        $pagination = PaginationDto::fromRequest(
            request:     $request,
            totalItems:  $totalFeedbacks,
            basePath:    '/admin/csat',
            queryParams: [
                'date_from'         => $dateFromStr,
                'date_to'           => $dateToStr,
                'service_center_id' => $scId,
                'agent_id'          => $agentId,
                'catalog_item_id'   => $catItemId,
                'rating'            => $rating,
            ],
        );
        $feedbacks = $this->csatService->getFeedbacks($filter, $pagination->limit(), $pagination->offset(), $userId, $userRole);
        $page = $pagination->page;
        $totalPages = $pagination->totalPages();

        // Auswahllisten für Filter aufbereiten (Mandantentrennung für SC-Teamleads, F-095)
        $hasGlobalCenterView = ($roleSlug === 'admin')
            || Session::isReadOnlyRevisor()
            || Session::hasPermission('service_center.view_all');
        if ($hasGlobalCenterView) {
            $serviceCenters = $this->serviceCenterRepository->findAllActive();
        } elseif ($this->scopeService !== null) {
            $serviceCenters = $this->scopeService->resolveLeadCenters($userId, $roleSlug, false);
        } else {
            $serviceCenters = $this->serviceCenterRepository->findLeadCentersForUser($userId);
        }

        $catalogItems = $this->serviceCatalogRepository->findAllActive();
        $agents = $this->userRepository->findAssignableStaff();
        $globalConfig = $this->csatService->getSettings();
        $canManageSettings = !Session::isReadOnlyRevisor() && Session::hasPermission('system.settings');
        $requestedTab = (string) $request->query('tab', 'overview');
        $activeTab = ($requestedTab === 'settings' && $canManageSettings) ? 'settings' : 'overview';

        View::render('admin/csat/index', [
            'pageTitle'         => Translator::trans('reports.csat.page_title'),
            'metrics'           => $metrics,
            'feedbacks'         => $feedbacks,
            'totalFeedbacks'    => $totalFeedbacks,
            'currentPage'       => $page,
            'totalPages'        => $totalPages,
            'pagination'        => $pagination,
            'filter'            => $filter,
            'dateFromStr'       => $dateFromStr,
            'dateToStr'         => $dateToStr,
            'serviceCenters'    => $serviceCenters,
            'catalogItems'      => $catalogItems,
            'agents'            => $agents,
            'globalConfig'      => $globalConfig,
            'canManage'         => Session::hasPermission('csat.manage'),
            'canManageSettings' => $canManageSettings,
            'activeTab'         => $activeTab,
        ]);
    }

    public function settings(Request $request): void
    {
        Response::redirect('/admin/csat?tab=settings');
    }

    public function saveSettings(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        $dto = new CsatConfigurationDto(
            enabled:           (bool) $request->input('csat_enabled', false),
            tokenValidityDays: (int) $request->input('token_validity_days', 7),
            cooldownDays:      (int) $request->input('cooldown_days', 14),
            defaultSampleRate: (int) $request->input('default_sample_rate', 100),
        );

        try {
            $this->csatService->saveSettings(
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', Translator::trans('reports.csat.messages.settings_saved'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('reports.csat.messages.settings_save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/csat?tab=settings');
    }

    private static function parseFilterDate(string $dateStr, string $timePart, DateTimeZone $utc): ?DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr) !== 1) {
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $dateStr . ' ' . $timePart, $utc);
        if ($parsed === false || $parsed->format('Y-m-d') !== $dateStr) {
            return null;
        }
        return $parsed;
    }
}
