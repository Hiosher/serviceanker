<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateRoutingRuleDto;
use App\DTOs\UpdateRoutingRuleDto;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\RoutingRuleService;
use Throwable;

final readonly class RoutingRuleController
{
    public function __construct(
        private RoutingRuleService $routingService,
        private ?ServiceCenterRepository $serviceCenterRepo = null,
        private ?UserRepository $userRepo = null,
        private ?TicketRepository $ticketRepo = null,
    ) {}

    public function index(Request $request): void
    {
        $serviceCenters = $this->serviceCenterRepo !== null ? $this->serviceCenterRepo->findAllActive() : [];
        $agents = $this->userRepo !== null ? $this->userRepo->findAssignableStaff() : [];
        $catalogItems = $this->ticketRepo !== null ? $this->ticketRepo->findAllActiveCatalogItems(false) : [];

        View::render('admin/routing_rules', [
            'pageTitle'      => Translator::trans('admin.routing.page_title'),
            'routingRules'   => $this->routingService->listAllRoutingRules(),
            'serviceCenters' => $serviceCenters,
            'agents'         => $agents,
            'catalogItems'   => $catalogItems,
        ]);
    }

    public function store(Request $request): void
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
                    'title'          => $title,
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
            $rule = $this->routingService->createRoutingRule($dto);
            Session::flash('success', Translator::trans('admin.routing.flash.created', ['name' => $rule->name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/routing');
    }

    public function update(Request $request): void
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
                    'title'          => $title,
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
            $rule = $this->routingService->updateRoutingRule($dto);
            Session::flash('success', Translator::trans('admin.routing.flash.updated', ['name' => $rule->name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/routing');
    }

    public function delete(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $ruleId = (int) $request->input('rule_id', 0);

        try {
            $this->routingService->deleteRoutingRule($ruleId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('admin.routing.flash.deleted'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/routing');
    }

    public function toggle(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $ruleId = (int) $request->input('rule_id', 0);
        $isActive = (bool) $request->input('is_active', false);

        try {
            $rule = $this->routingService->toggleRoutingRule($ruleId, $isActive, $actorUserId, $request->ip(), $request->userAgent());
            $flashKey = $rule->isActive
                ? 'admin.routing.flash.activated'
                : 'admin.routing.flash.deactivated';
            Session::flash('success', Translator::trans($flashKey, ['name' => $rule->name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/routing');
    }
}
