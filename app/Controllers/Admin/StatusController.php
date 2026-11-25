<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\LinkBroadcastTicketDto;
use App\DTOs\SaveBroadcastDto;
use App\DTOs\SaveMonitoredServiceDto;
use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use App\Enums\ServiceHealthStatus;
use App\Exceptions\ValidationException;
use App\Services\CmdbService;
use App\Services\ServiceCenterService;
use App\Services\StatusPageService;
use DateTimeImmutable;
use Throwable;

/**
 * Web-Controller zur Verwaltung von Status-Services, Wartungsfenstern und Broadcast-Bannern (F-009).
 * Zugriff für Administratoren und Teamleads (service_status.manage, service_status.view).
 */
final readonly class StatusController
{
    public function __construct(
        private StatusPageService $statusPageService,
        private ServiceCenterService $serviceCenterService,
        private CmdbService $cmdbService,
    ) {}

    public function index(Request $request): void
    {
        $services = $this->statusPageService->getAllServices();
        $broadcasts = $this->statusPageService->getAllBroadcasts();
        $serviceCenters = $this->serviceCenterService->listAllCenters();
        $cis = $this->cmdbService->getAllCis();

        $canManage = Session::hasPermission('service_status.manage')
            && Session::get('role_slug') !== 'revisor';

        View::render('admin/services/index', [
            'pageTitle'      => 'Service-Status & Wartungsfenster – ServiceAnker',
            'services'       => $services,
            'broadcasts'     => $broadcasts,
            'serviceCenters' => $serviceCenters,
            'cis'            => $cis,
            'canManage'      => $canManage,
        ]);
    }

    public function storeService(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $serviceCenterId = (int) $request->input('service_center_id', 1);
        $name = trim((string) $request->input('name', ''));
        $description = trim((string) $request->input('description', ''));
        $currentStatusRaw = (string) $request->input('current_status', 'operational');
        $ciIdRaw = $request->input('ci_id');
        $ciId = (is_numeric($ciIdRaw) && (int) $ciIdRaw > 0) ? (int) $ciIdRaw : null;
        $displayOrder = (int) $request->input('display_order', 10);
        $isVisiblePublic = (bool) $request->input('is_visible_public', 1);

        try {
            $statusEnum = ServiceHealthStatus::tryFrom($currentStatusRaw) ?? ServiceHealthStatus::OPERATIONAL;

            $dto = new SaveMonitoredServiceDto(
                id:                null,
                serviceCenterId:   $serviceCenterId,
                name:              $name,
                description:       $description !== '' ? $description : null,
                currentStatus:     $statusEnum,
                ciId:              $ciId,
                displayOrder:      $displayOrder,
                isVisiblePublic:   $isVisiblePublic,
            );

            $this->statusPageService->createService($dto, $actorUserId);
            Session::flash('success', "Service '{$name}' wurde erfolgreich angelegt.");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Anlegen des Services: ' . $e->getMessage());
        }

        Response::redirect('/admin/services');
    }

    public function updateService(Request $request): void
    {
        $id = (int) $request->param('id');
        $actorUserId = (int) Session::get('user_id', 0);
        $serviceCenterId = (int) $request->input('service_center_id', 1);
        $name = trim((string) $request->input('name', ''));
        $description = trim((string) $request->input('description', ''));
        $currentStatusRaw = (string) $request->input('current_status', 'operational');
        $ciIdRaw = $request->input('ci_id');
        $ciId = (is_numeric($ciIdRaw) && (int) $ciIdRaw > 0) ? (int) $ciIdRaw : null;
        $displayOrder = (int) $request->input('display_order', 10);
        $isVisiblePublic = (bool) $request->input('is_visible_public', 1);

        try {
            $statusEnum = ServiceHealthStatus::tryFrom($currentStatusRaw) ?? ServiceHealthStatus::OPERATIONAL;

            $dto = new SaveMonitoredServiceDto(
                id:                $id,
                serviceCenterId:   $serviceCenterId,
                name:              $name,
                description:       $description !== '' ? $description : null,
                currentStatus:     $statusEnum,
                ciId:              $ciId,
                displayOrder:      $displayOrder,
                isVisiblePublic:   $isVisiblePublic,
            );

            $this->statusPageService->updateService($id, $dto, $actorUserId);
            Session::flash('success', "Service '{$name}' wurde aktualisiert.");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Aktualisieren des Services: ' . $e->getMessage());
        }

        Response::redirect('/admin/services');
    }

    public function deleteService(Request $request): void
    {
        $id = (int) $request->param('id');
        $actorUserId = (int) Session::get('user_id', 0);

        try {
            $this->statusPageService->deleteService($id, $actorUserId);
            Session::flash('success', "Service #{$id} wurde erfolgreich gelöscht.");
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Löschen des Services: ' . $e->getMessage());
        }

        Response::redirect('/admin/services');
    }

    public function storeBroadcast(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $serviceIdRaw = $request->input('service_id');
        $serviceId = (is_numeric($serviceIdRaw) && (int) $serviceIdRaw > 0) ? (int) $serviceIdRaw : null;

        $title = trim((string) $request->input('title', ''));
        $message = trim((string) $request->input('message', ''));
        $severityRaw = (string) $request->input('severity', 'warning');
        $statusRaw = (string) $request->input('status', 'investigating');
        $startTimeRaw = trim((string) $request->input('start_time', ''));
        $endTimeRaw = trim((string) $request->input('end_time', ''));
        $pauseSla = (bool) $request->input('pause_sla', 0);
        $showBannerInPortal = (bool) $request->input('show_banner_in_portal', 1);

        try {
            $severity = BroadcastSeverity::tryFrom($severityRaw) ?? BroadcastSeverity::WARNING;
            $status = BroadcastStatus::tryFrom($statusRaw) ?? BroadcastStatus::INVESTIGATING;

            $displayTz = new \DateTimeZone((string) Env::get('APP_DISPLAY_TIMEZONE', 'Europe/Berlin'));
            $utcTz = new \DateTimeZone('UTC');

            $startTime = $startTimeRaw !== ''
                ? (new DateTimeImmutable($startTimeRaw, $displayTz))->setTimezone($utcTz)
                : new DateTimeImmutable('now', $utcTz);

            $endTime = $endTimeRaw !== ''
                ? (new DateTimeImmutable($endTimeRaw, $displayTz))->setTimezone($utcTz)
                : null;

            $dto = new SaveBroadcastDto(
                id:                 null,
                serviceId:          $serviceId,
                title:              $title,
                message:            $message,
                severity:           $severity,
                status:             $status,
                startTime:          $startTime,
                endTime:            $endTime,
                pauseSla:           $pauseSla,
                showBannerInPortal: $showBannerInPortal,
                userId:             $actorUserId,
            );

            $this->statusPageService->createBroadcast($dto, $actorUserId);
            Session::flash('success', "Meldung '{$title}' wurde erfolgreich geschaltet.");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Erstellen der Meldung: ' . $e->getMessage());
        }

        Response::redirect('/admin/services');
    }

    public function updateBroadcast(Request $request): void
    {
        $id = (int) $request->param('id');
        $actorUserId = (int) Session::get('user_id', 0);
        $serviceIdRaw = $request->input('service_id');
        $serviceId = (is_numeric($serviceIdRaw) && (int) $serviceIdRaw > 0) ? (int) $serviceIdRaw : null;

        $title = trim((string) $request->input('title', ''));
        $message = trim((string) $request->input('message', ''));
        $severityRaw = (string) $request->input('severity', 'warning');
        $statusRaw = (string) $request->input('status', 'investigating');
        $startTimeRaw = trim((string) $request->input('start_time', ''));
        $endTimeRaw = trim((string) $request->input('end_time', ''));
        $pauseSla = (bool) $request->input('pause_sla', 0);
        $showBannerInPortal = (bool) $request->input('show_banner_in_portal', 1);

        try {
            $severity = BroadcastSeverity::tryFrom($severityRaw) ?? BroadcastSeverity::WARNING;
            $status = BroadcastStatus::tryFrom($statusRaw) ?? BroadcastStatus::INVESTIGATING;

            $displayTz = new \DateTimeZone((string) Env::get('APP_DISPLAY_TIMEZONE', 'Europe/Berlin'));
            $utcTz = new \DateTimeZone('UTC');

            $startTime = $startTimeRaw !== ''
                ? (new DateTimeImmutable($startTimeRaw, $displayTz))->setTimezone($utcTz)
                : new DateTimeImmutable('now', $utcTz);

            $endTime = $endTimeRaw !== ''
                ? (new DateTimeImmutable($endTimeRaw, $displayTz))->setTimezone($utcTz)
                : null;

            $dto = new SaveBroadcastDto(
                id:                 $id,
                serviceId:          $serviceId,
                title:              $title,
                message:            $message,
                severity:           $severity,
                status:             $status,
                startTime:          $startTime,
                endTime:            $endTime,
                pauseSla:           $pauseSla,
                showBannerInPortal: $showBannerInPortal,
                userId:             $actorUserId,
            );

            $this->statusPageService->updateBroadcast($id, $dto, $actorUserId);
            Session::flash('success', "Meldung #{$id} wurde aktualisiert.");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Aktualisieren der Meldung: ' . $e->getMessage());
        }

        Response::redirect('/admin/services');
    }

    public function resolveBroadcast(Request $request): void
    {
        $id = (int) $request->param('id');
        $actorUserId = (int) Session::get('user_id', 0);

        try {
            $this->statusPageService->resolveBroadcast($id, $actorUserId);
            Session::flash('success', "Meldung #{$id} wurde auf 'Behoben' gesetzt und Abonnenten wurden benachrichtigt.");
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Beheben der Meldung: ' . $e->getMessage());
        }

        Response::redirect('/admin/services');
    }

    public function deleteBroadcast(Request $request): void
    {
        $id = (int) $request->param('id');
        $actorUserId = (int) Session::get('user_id', 0);

        try {
            $this->statusPageService->deleteBroadcast($id, $actorUserId);
            Session::flash('success', "Meldung #{$id} wurde gelöscht.");
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Löschen der Meldung: ' . $e->getMessage());
        }

        Response::redirect('/admin/services');
    }

    public function linkTicket(Request $request): void
    {
        $broadcastId = (int) $request->param('id');
        $ticketId = (int) $request->input('ticket_id', 0);
        $actorUserId = (int) Session::get('user_id', 0);

        try {
            $this->statusPageService->linkTicket(new LinkBroadcastTicketDto(
                broadcastId: $broadcastId,
                ticketId:    $ticketId,
                userId:      $actorUserId,
            ));
            Session::flash('success', "Ticket #{$ticketId} wurde erfolgreich mit der Meldung verknüpft.");
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Verknüpfen des Tickets: ' . $e->getMessage());
        }

        $redirectTo = trim((string) $request->input('redirect_to', '/admin/services'));
        if (!\App\Middleware\AuthMiddleware::isSafeRedirectUrl($redirectTo)) {
            $redirectTo = '/admin/services';
        }
        Response::redirect($redirectTo);
    }
}
