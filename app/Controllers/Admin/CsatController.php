<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\Csat\CsatConfigurationDto;
use App\DTOs\Csat\CsatReportFilterDto;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use App\Services\CsatService;
use DateTimeImmutable;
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

        $dateFrom = $dateFromStr !== '' ? new DateTimeImmutable($dateFromStr . ' 00:00:00') : null;
        $dateTo   = $dateToStr !== '' ? new DateTimeImmutable($dateToStr . ' 23:59:59') : null;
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

        $page = max(1, (int) $request->input('page', 1));
        $limit = 25;
        $offset = ($page - 1) * $limit;

        $feedbacks = $this->csatService->getFeedbacks($filter, $limit, $offset, $userId, $userRole);
        $totalFeedbacks = $this->csatService->getFeedbackCount($filter, $userId, $userRole);
        $totalPages = max(1, (int) ceil($totalFeedbacks / $limit));

        // Auswahllisten für Filter aufbereiten (Mandantentrennung für Teamleads)
        if ($userRole === UserRole::TEAMLEAD) {
            $serviceCenters = $this->serviceCenterRepository->findCentersForUser($userId);
        } else {
            $serviceCenters = $this->serviceCenterRepository->findAllActive();
        }

        $catalogItems = $this->serviceCatalogRepository->findAllActive();
        $agents = $this->userRepository->findAssignableStaff();
        $globalConfig = $this->csatService->getSettings();

        View::render('admin/csat/index', [
            'pageTitle'       => 'CSAT & Kundenzufriedenheit – ServiceAnker ITSM',
            'metrics'         => $metrics,
            'feedbacks'       => $feedbacks,
            'totalFeedbacks'  => $totalFeedbacks,
            'currentPage'     => $page,
            'totalPages'      => $totalPages,
            'filter'          => $filter,
            'dateFromStr'     => $dateFromStr,
            'dateToStr'       => $dateToStr,
            'serviceCenters'  => $serviceCenters,
            'catalogItems'    => $catalogItems,
            'agents'          => $agents,
            'globalConfig'    => $globalConfig,
            'canManage'       => Session::hasPermission('csat.manage'),
        ]);
    }

    public function settings(Request $request): void
    {
        $config = $this->csatService->getSettings();

        View::render('admin/settings/index', [
            'pageTitle' => 'Systemeinstellungen & CSAT-Steuerung – ServiceAnker',
            'config'    => $config,
        ]);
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

            Session::flash('success', 'Die globalen Systemeinstellungen wurden erfolgreich gespeichert.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Speichern der Einstellungen: ' . $e->getMessage());
        }

        Response::redirect('/admin/settings');
    }
}
