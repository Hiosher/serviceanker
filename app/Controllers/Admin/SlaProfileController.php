<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateHolidayDto;
use App\DTOs\CreateRoutingRuleDto;
use App\DTOs\UpdateHolidayDto;
use App\DTOs\UpdateRoutingRuleDto;
use App\DTOs\UpdateSlaProfileDto;
use App\Enums\Impact;
use App\Enums\Urgency;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\PriorityMatrixService;
use App\Services\SlaCalculatorService;
use Throwable;

/**
 * Admin-Controller für SLA-Profile, Prioritäts-Matrix, Geschäftszeiten,
 * Feiertagskalender, Workflow-Routing-Regeln und Mail-Queue (Meilenstein 3 / Architekturregel 4).
 */
final readonly class SlaProfileController
{
    public function __construct(
        private SlaCalculatorService $slaService,
        private PriorityMatrixService $priorityMatrixService,
        private ?ServiceCenterRepository $serviceCenterRepo = null,
        private ?UserRepository $userRepo = null,
        private ?TicketRepository $ticketRepo = null,
    ) {}

    public function index(Request $request): void
    {
        $serviceCenters = $this->serviceCenterRepo !== null ? $this->serviceCenterRepo->findAllActive() : [];
        $agents = $this->userRepo !== null ? $this->userRepo->findAssignableStaff() : [];
        $catalogItems = $this->ticketRepo !== null ? $this->ticketRepo->findAllActiveCatalogItems(false) : [];

        View::render('admin/sla_profiles', [
            'pageTitle'      => Translator::trans('admin.sla.page_title'),
            'profiles'       => $this->slaService->listAllProfiles(),
            'holidays'       => $this->slaService->listHolidays('DE-BUND'),
            'routingRules'   => $this->slaService->listAllRoutingRules(),
            'mailQueueItems' => $this->slaService->listRecentMailQueue(15),
            'priorityMatrix' => $this->priorityMatrixService->getFullMatrix(),
            'impacts'        => Impact::cases(),
            'urgencies'      => Urgency::cases(),
            'serviceCenters' => $serviceCenters,
            'agents'         => $agents,
            'catalogItems'   => $catalogItems,
        ]);
    }

    public function updatePriorityMatrix(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $matrix = (array) $request->input('matrix', []);

        try {
            $this->priorityMatrixService->saveCustomMatrix($matrix, $actorUserId);
            Session::flash('success', Translator::trans('admin.sla.flash.matrix_updated'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.sla.flash.matrix_update_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/sla');
    }

    public function resetPriorityMatrix(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);

        try {
            $this->priorityMatrixService->resetToDefaultMatrix($actorUserId);
            Session::flash('success', Translator::trans('admin.sla.flash.matrix_reset'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.sla.flash.matrix_reset_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/sla');
    }

    public function updateProfile(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);

        $rawBusinessDays = $request->input('business_days');
        $businessDays = null;
        if (is_array($rawBusinessDays)) {
            $businessDays = array_map('intval', $rawBusinessDays);
        }

        $dto = new UpdateSlaProfileDto(
            profileId:               (int) $request->input('profile_id', 0),
            responseTimeMinutes:     (int) $request->input('response_time_minutes', 30),
            resolutionTimeMinutes:   (int) $request->input('resolution_time_minutes', 240),
            warningThresholdPercent: (int) $request->input('warning_threshold_percent', 80),
            workStartTime:           trim((string) $request->input('work_start_time', '08:00:00')),
            workEndTime:             trim((string) $request->input('work_end_time', '17:00:00')),
            is24x7:                  (bool) $request->input('is_24x7', false),
            actorUserId:             $actorUserId,
            name:                    $request->input('name') !== null ? trim((string) $request->input('name')) : null,
            businessDays:            $businessDays,
            timezone:                $request->input('timezone') !== null ? trim((string) $request->input('timezone')) : null,
            calendarCode:            $request->input('calendar_code') !== null ? trim((string) $request->input('calendar_code')) : null,
            ipAddress:               $request->ip(),
            userAgent:               $request->userAgent(),
        );

        try {
            $updated = $this->slaService->updateSlaProfile($dto);
            Session::flash('success', Translator::trans('admin.sla.flash.profile_updated', ['name' => $updated->name]));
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
            Session::flash('success', Translator::trans('admin.sla.flash.holiday_created', [
                'name'     => $dto->name,
                'date'     => $dto->holidayDate,
                'calendar' => $dto->calendarCode,
            ]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/sla');
    }

    public function updateHoliday(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);

        $dto = new UpdateHolidayDto(
            holidayId:    (int) $request->input('holiday_id', 0),
            calendarCode: (string) $request->input('calendar_code', 'DE-BUND'),
            holidayDate:  (string) $request->input('holiday_date', ''),
            name:         (string) $request->input('name', ''),
            isHalfDay:    (bool) $request->input('is_half_day', false),
            actorUserId:  $actorUserId,
            ipAddress:    $request->ip(),
            userAgent:    $request->userAgent(),
        );

        try {
            $this->slaService->updateHoliday($dto);
            Session::flash('success', Translator::trans('admin.sla.flash.holiday_updated', ['name' => $dto->name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/sla');
    }

    public function deleteHoliday(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $holidayId = (int) $request->input('holiday_id', 0);

        try {
            $this->slaService->deleteHoliday($holidayId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('admin.sla.flash.holiday_deleted'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/sla');
    }

    public function storeRoutingRule(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);

        $subtaskTitles = (array) $request->input('subtask_title', []);
        $subtaskGroups = (array) $request->input('subtask_group', []);
        $subtaskTemplates = [];
        foreach ($subtaskTitles as $idx => $title) {
            $title = trim((string) $title);
            $group = trim((string) ($subtaskGroups[$idx] ?? ''));
            if ($title !== '') {
                $subtaskTemplates[] = [
                    'title' => $title,
                    'assigned_group' => $group !== '' ? $group : '1st-Level Support',
                ];
            }
        }

        $dto = new CreateRoutingRuleDto(
            name:                  trim((string) $request->input('name', '')),
            matchCategory:         $request->input('match_category') !== null && trim((string) $request->input('match_category')) !== '' ? trim((string) $request->input('match_category')) : null,
            matchCatalogSlug:      $request->input('match_catalog_slug') !== null && trim((string) $request->input('match_catalog_slug')) !== '' ? trim((string) $request->input('match_catalog_slug')) : null,
            targetServiceCenterId: $request->input('target_service_center_id') !== null && (int) $request->input('target_service_center_id') > 0 ? (int) $request->input('target_service_center_id') : null,
            targetAgentId:         $request->input('target_agent_id') !== null && (int) $request->input('target_agent_id') > 0 ? (int) $request->input('target_agent_id') : null,
            subtaskTemplates:      $subtaskTemplates,
            priorityOrder:         (int) $request->input('priority_order', 10),
            isActive:              (bool) $request->input('is_active', true),
            actorUserId:           $actorUserId,
            ipAddress:             $request->ip(),
            userAgent:             $request->userAgent(),
        );

        try {
            $rule = $this->slaService->createRoutingRule($dto);
            Session::flash('success', Translator::trans('admin.sla.flash.routing_rule_created', ['name' => $rule->name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/sla');
    }

    public function updateRoutingRule(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $ruleId = (int) $request->input('rule_id', 0);

        $subtaskTitles = (array) $request->input('subtask_title', []);
        $subtaskGroups = (array) $request->input('subtask_group', []);
        $subtaskTemplates = [];
        foreach ($subtaskTitles as $idx => $title) {
            $title = trim((string) $title);
            $group = trim((string) ($subtaskGroups[$idx] ?? ''));
            if ($title !== '') {
                $subtaskTemplates[] = [
                    'title' => $title,
                    'assigned_group' => $group !== '' ? $group : '1st-Level Support',
                ];
            }
        }

        $dto = new UpdateRoutingRuleDto(
            ruleId:                $ruleId,
            name:                  trim((string) $request->input('name', '')),
            matchCategory:         $request->input('match_category') !== null && trim((string) $request->input('match_category')) !== '' ? trim((string) $request->input('match_category')) : null,
            matchCatalogSlug:      $request->input('match_catalog_slug') !== null && trim((string) $request->input('match_catalog_slug')) !== '' ? trim((string) $request->input('match_catalog_slug')) : null,
            targetServiceCenterId: $request->input('target_service_center_id') !== null && (int) $request->input('target_service_center_id') > 0 ? (int) $request->input('target_service_center_id') : null,
            targetAgentId:         $request->input('target_agent_id') !== null && (int) $request->input('target_agent_id') > 0 ? (int) $request->input('target_agent_id') : null,
            subtaskTemplates:      $subtaskTemplates,
            priorityOrder:         (int) $request->input('priority_order', 10),
            isActive:              (bool) $request->input('is_active', true),
            actorUserId:           $actorUserId,
            ipAddress:             $request->ip(),
            userAgent:             $request->userAgent(),
        );

        try {
            $rule = $this->slaService->updateRoutingRule($dto);
            Session::flash('success', Translator::trans('admin.sla.flash.routing_rule_updated', ['name' => $rule->name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/sla');
    }

    public function deleteRoutingRule(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $ruleId = (int) $request->input('rule_id', 0);

        try {
            $this->slaService->deleteRoutingRule($ruleId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('admin.sla.flash.routing_rule_deleted'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/sla');
    }

    public function toggleRoutingRule(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $ruleId = (int) $request->input('rule_id', 0);
        $isActive = (bool) $request->input('is_active', false);

        try {
            $rule = $this->slaService->toggleRoutingRule($ruleId, $isActive, $actorUserId, $request->ip(), $request->userAgent());
            $flashKey = $rule->isActive
                ? 'admin.sla.flash.routing_rule_activated'
                : 'admin.sla.flash.routing_rule_deactivated';
            Session::flash('success', Translator::trans($flashKey, ['name' => $rule->name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/sla');
    }
}
