<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\CreateHolidayDto;
use App\DTOs\UpdateSlaProfileDto;
use App\Enums\Impact;
use App\Enums\Urgency;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Services\PriorityMatrixService;
use App\Services\SlaCalculatorService;

/**
 * Admin-Controller für SLA-Profile, Prioritäts-Matrix, Geschäftszeiten,
 * Feiertagskalender, Workflow-Routing-Regeln und Mail-Queue (Meilenstein 3 / Architekturregel 4).
 */
final readonly class SlaProfileController
{
    public function __construct(
        private SlaCalculatorService $slaService,
        private PriorityMatrixService $priorityMatrixService,
    ) {}

    public function index(Request $request): void
    {
        View::render('admin/sla_profiles', [
            'pageTitle'      => 'SLA-Management, Prioritäts-Matrix & Workflows – ServiceAnker',
            'profiles'       => $this->slaService->listAllProfiles(),
            'holidays'       => $this->slaService->listHolidays('DE-BUND'),
            'routingRules'   => $this->slaService->listActiveRoutingRules(),
            'mailQueueItems' => $this->slaService->listRecentMailQueue(15),
            'priorityMatrix' => $this->priorityMatrixService->getFullMatrix(),
            'impacts'        => Impact::cases(),
            'urgencies'      => Urgency::cases(),
        ]);
    }

    public function updateProfile(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);

        $dto = new UpdateSlaProfileDto(
            profileId:               (int) $request->input('profile_id', 0),
            responseTimeMinutes:     (int) $request->input('response_time_minutes', 30),
            resolutionTimeMinutes:   (int) $request->input('resolution_time_minutes', 240),
            warningThresholdPercent: (int) $request->input('warning_threshold_percent', 80),
            workStartTime:           trim((string) $request->input('work_start_time', '08:00:00')),
            workEndTime:             trim((string) $request->input('work_end_time', '17:00:00')),
            is24x7:                  (bool) $request->input('is_24x7', false),
            actorUserId:             $actorUserId,
            ipAddress:               $request->ip(),
            userAgent:               $request->userAgent(),
        );

        try {
            $updated = $this->slaService->updateSlaProfile($dto);
            Session::flash('success', "SLA-Profil '{$updated->name}' wurde erfolgreich aktualisiert und im Audit-Log dokumentiert.");
        } catch (ValidationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/sla');
    }

    public function storeHoliday(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);

        $dto = new CreateHolidayDto(
            calendarCode: (string) $request->input('calendar_code', 'DE-BUND'),
            holidayDate:  (string) $request->input('holiday_date', ''),
            name:         (string) $request->input('name', ''),
            isHalfDay:    (bool) $request->input('is_half_day', false),
            actorUserId:  $actorUserId,
            ipAddress:    $request->ip(),
            userAgent:    $request->userAgent(),
        );

        try {
            $this->slaService->createHoliday($dto);
            Session::flash('success', "Feiertag '{$dto->name}' ({$dto->holidayDate}) wurde im Kalender '{$dto->calendarCode}' gespeichert.");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/sla');
    }
}
