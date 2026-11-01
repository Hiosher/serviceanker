<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\AdvanceChangePhaseDto;
use App\DTOs\CreateChangeRequestDto;
use App\DTOs\TicketFilterDto;
use App\Enums\ChangeCategory;
use App\Enums\ChangeOutcome;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\CmdbRepository;
use App\Repositories\ProblemLinkRepository;
use App\Repositories\ProblemRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\StatusPageRepository;
use App\Repositories\TicketRepository;
use App\Services\ChangeManagementService;
use App\Services\ProblemService;
use App\Services\TemplateManagementService;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Web-Controller für das Enterprise Change Management (F-018):
 * - Change-Übersicht & KPIs (/changes)
 * - Change-Kalender & Konflikterkennung (/changes/calendar)
 * - Change-Erfassung (/changes/create & /tickets/create-change)
 * - Phasenübergang & Post-Implementation Review (POST /tickets/{id}/change-phase)
 */
final readonly class ChangeController
{
    public function __construct(
        private ChangeManagementService $changeService,
        private CmdbRepository $cmdbRepository,
        private TemplateManagementService $templateService,
        private TicketRepository $ticketRepository,
        private ?StatusPageRepository $statusPageRepository = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?ProblemRepository $problemRepository = null,
        private ?ProblemLinkRepository $problemLinkRepository = null,
        private ?ProblemService $problemService = null,
    ) {}

    public function index(Request $request): void
    {
        $catRaw    = trim((string) $request->input('category', ''));
        $phaseRaw  = trim((string) $request->input('phase', ''));
        $riskRaw   = trim((string) $request->input('risk', ''));
        $targetRaw = trim((string) $request->input('target', ''));
        $search    = trim((string) $request->input('q', ''));

        $selectedCategory   = $catRaw !== '' ? ChangeCategory::tryFrom($catRaw) : null;
        $selectedPhase      = $phaseRaw !== '' ? ChangePhase::tryFrom($phaseRaw) : null;
        $selectedRisk       = $riskRaw !== '' ? ChangeRiskLevel::tryFrom($riskRaw) : null;
        $selectedTargetType = $targetRaw !== '' ? ChangeTargetType::tryFrom($targetRaw) : null;

        $changes = $this->changeService->listChanges(
            category:    $selectedCategory,
            phase:       $selectedPhase,
            riskLevel:   $selectedRisk,
            targetType:  $selectedTargetType,
            searchQuery: $search !== '' ? $search : null,
            limit:       150,
        );

        View::render('changes/index', [
            'pageTitle'          => 'Änderungen (Change Management) – ServiceAnker ITSM',
            'changes'            => $changes,
            'kpis'               => $this->changeService->getKpis(),
            'selectedCategory'   => $selectedCategory,
            'selectedPhase'      => $selectedPhase,
            'selectedRisk'       => $selectedRisk,
            'selectedTargetType' => $selectedTargetType,
            'searchQuery'        => $search,
        ]);
    }

    public function calendar(Request $request): void
    {
        $utc = new DateTimeZone('UTC');
        $monthParam = trim((string) $request->input('month', ''));
        if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
            $monthParam = (new DateTimeImmutable('now', $utc))->format('Y-m');
        }

        $firstOfMonth = new DateTimeImmutable($monthParam . '-01 00:00:00', $utc);
        $lastOfMonth  = $firstOfMonth->modify('last day of this month')->setTime(23, 59, 59);
        $prevMonth    = $firstOfMonth->modify('-1 month')->format('Y-m');
        $nextMonth    = $firstOfMonth->modify('+1 month')->format('Y-m');

        $catRaw   = trim((string) $request->input('category', ''));
        $phaseRaw = trim((string) $request->input('phase', ''));

        $selectedCategory = $catRaw !== '' ? ChangeCategory::tryFrom($catRaw) : null;
        $selectedPhase    = $phaseRaw !== '' ? ChangePhase::tryFrom($phaseRaw) : null;

        $entries = $this->changeService->getCalendarEntries(
            fromUtc:  $firstOfMonth->modify('-7 days'),
            toUtc:    $lastOfMonth->modify('+7 days'),
            category: $selectedCategory,
            phase:    $selectedPhase,
        );

        View::render('changes/calendar', [
            'pageTitle'        => 'Change-Kalender & Wartungsfenster – ServiceAnker ITSM',
            'entries'          => $entries,
            'currentMonth'     => $monthParam,
            'firstOfMonth'     => $firstOfMonth,
            'lastOfMonth'      => $lastOfMonth,
            'prevMonth'        => $prevMonth,
            'nextMonth'        => $nextMonth,
            'selectedCategory' => $selectedCategory,
            'selectedPhase'    => $selectedPhase,
        ]);
    }

    public function create(Request $request): void
    {
        $selectedTemplateId = (int) $request->input('template_id', 0);
        $changeTemplates    = $this->templateService->listActiveTemplates(TicketType::CHANGE, onlyPublic: false);
        $selectedTemplate   = null;

        foreach ($changeTemplates as $tpl) {
            if ($tpl->id === $selectedTemplateId) {
                $selectedTemplate = $tpl;
                break;
            }
        }

        $problems = $this->problemRepository?->findAll([], 100) ?? [];
        $prefilledProblemId = (int) $request->input('problem_id', 0);
        $prefilledProblem = $prefilledProblemId > 0 && $this->problemRepository !== null
            ? $this->problemRepository->findById($prefilledProblemId)
            : null;

        $prefilledAssetIds = [];
        if ($prefilledProblem !== null && $this->problemLinkRepository !== null) {
            $linkedAssets = $this->problemLinkRepository->getLinkedAssets($prefilledProblem->id);
            foreach ($linkedAssets as $asset) {
                $prefilledAssetIds[] = $asset->id;
            }
        }

        View::render('tickets/create_change', [
            'pageTitle'          => 'Neue Änderung (Change Request) planen – ServiceAnker ITSM',
            'changeTemplates'    => $changeTemplates,
            'selectedTemplate'   => $selectedTemplate,
            'deploymentTypes'    => $this->changeService->listDeploymentTypes(onlyActive: true),
            'assets'             => $this->cmdbRepository->findAll(),
            'services'           => $this->statusPageRepository?->findAllServices(publicOnly: false) ?? [],
            'problems'           => $problems,
            'problemTickets'     => $problems,
            'prefilledProblemId' => $prefilledProblemId,
            'prefilledProblem'   => $prefilledProblem,
            'prefilledAssetIds'  => $prefilledAssetIds,
            'knownErrors'        => $this->cmdbRepository->findAllKnownErrors(),
            'serviceCenters'     => $this->serviceCenterRepository?->findAllActive() ?? [],
            'impacts'            => Impact::cases(),
            'urgencies'          => Urgency::cases(),
        ]);
    }

    public function store(Request $request): void
    {
        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'agent');

        try {
            $utc = new DateTimeZone('UTC');
            $startRaw = trim((string) $request->input('planned_start_at', ''));
            $endRaw   = trim((string) $request->input('planned_end_at', ''));

            $plannedStart = $startRaw !== ''
                ? (new DateTimeImmutable($startRaw))->setTimezone($utc)
                : (new DateTimeImmutable('+1 hour', $utc));
            $plannedEnd = $endRaw !== ''
                ? (new DateTimeImmutable($endRaw))->setTimezone($utc)
                : $plannedStart->modify('+2 hours');

            $rawCiIds = $request->input('affected_ci_ids', []);
            $ciIds = [];
            if (is_array($rawCiIds)) {
                $ciIds = array_values(array_filter(array_map('intval', $rawCiIds), static fn(int $id): bool => $id > 0));
            } elseif (is_numeric($rawCiIds) && (int) $rawCiIds > 0) {
                $ciIds = [(int) $rawCiIds];
            }

            // Fallback für Legacy-Feld ci_id
            $legacyCiId = (int) $request->input('ci_id', 0);
            if ($legacyCiId > 0 && !in_array($legacyCiId, $ciIds, true)) {
                $ciIds[] = $legacyCiId;
            }

            $changeCatRaw  = (string) $request->input('change_category', ChangeCategory::UPDATE->value);
            $targetTypeRaw = (string) $request->input('target_type', ChangeTargetType::CMDB_ASSETS->value);
            $riskRaw       = (string) $request->input('risk_level', ChangeRiskLevel::MEDIUM->value);
            $impactRaw     = (string) $request->input('impact', Impact::MEDIUM->value);
            $urgencyRaw    = (string) $request->input('urgency', Urgency::MEDIUM->value);

            $depTypeId       = (int) $request->input('deployment_type_id', 0);
            $catalogItemId   = (int) $request->input('catalog_item_id', 0);
            $monitoredSvcId  = (int) $request->input('monitored_service_id', 0);
            $problemTicketId = (int) $request->input('related_problem_ticket_id', 0);
            $knownErrorId    = (int) $request->input('related_known_error_id', 0);
            $serviceCenterId = (int) $request->input('service_center_id', 1);

            $customFields = $request->input('custom_fields');
            $uploadedFile = isset($_FILES['attachment']) && is_array($_FILES['attachment']) ? $_FILES['attachment'] : null;

            $dto = new CreateChangeRequestDto(
                requesterId:              $userId,
                requesterRoleSlug:        $roleSlug,
                title:                    (string) $request->input('title', ''),
                description:              (string) $request->input('description', ''),
                category:                 (string) $request->input('category', 'Change Enablement'),
                changeCategory:           ChangeCategory::tryFrom($changeCatRaw) ?? ChangeCategory::UPDATE,
                targetType:               ChangeTargetType::tryFrom($targetTypeRaw) ?? ChangeTargetType::CMDB_ASSETS,
                affectedCiIds:            $ciIds,
                deploymentTypeId:         $depTypeId > 0 ? $depTypeId : null,
                riskLevel:                ChangeRiskLevel::tryFrom($riskRaw) ?? ChangeRiskLevel::MEDIUM,
                impact:                   Impact::tryFrom($impactRaw) ?? Impact::MEDIUM,
                urgency:                  Urgency::tryFrom($urgencyRaw) ?? Urgency::MEDIUM,
                plannedStartAt:           $plannedStart,
                plannedEndAt:             $plannedEnd,
                requiresDowntime:         !empty($request->input('requires_downtime')),
                estimatedDowntimeMinutes: (int) $request->input('estimated_downtime_minutes', 0),
                implementationPlan:       (string) $request->input('implementation_plan', $request->input('description', '')),
                rollbackPlan:             (string) $request->input('rollback_plan', ''),
                testPlan:                 $request->input('test_plan') !== null ? (string) $request->input('test_plan') : null,
                communicationPlan:        $request->input('communication_plan') !== null ? (string) $request->input('communication_plan') : null,
                isEmergencyFastTrack:     !empty($request->input('is_emergency_fast_track')),
                emergencyJustification:   $request->input('emergency_justification') !== null ? (string) $request->input('emergency_justification') : null,
                publishMaintenanceWindow: !empty($request->input('publish_maintenance_window')),
                monitoredServiceId:       $monitoredSvcId > 0 ? $monitoredSvcId : null,
                relatedProblemTicketId:   $problemTicketId > 0 ? $problemTicketId : null,
                relatedKnownErrorId:      $knownErrorId > 0 ? $knownErrorId : null,
                catalogItemId:            $catalogItemId > 0 ? $catalogItemId : null,
                customFields:             is_array($customFields) ? $customFields : null,
                uploadedFile:             $uploadedFile,
                ipAddress:                $request->ip(),
                userAgent:                $request->userAgent(),
                serviceCenterId:          $serviceCenterId > 0 ? $serviceCenterId : 1,
            );

            $result = $this->changeService->createChangeRequest($dto);
            $ticket = $result['ticket'];
            $detail = $result['detail'];
            $conflictCount = count($result['conflicts']);

            if ($problemTicketId > 0) {
                try {
                    if ($this->problemService !== null) {
                        $this->problemService->linkChangeTicket($problemTicketId, $ticket->id, $userId, $request->ip(), $request->userAgent());
                    } else {
                        $db = \App\Core\Database::getConnection();
                        $st = $db->prepare("UPDATE `problems` SET `change_ticket_id` = :cid WHERE `id` = :pid");
                        $st->execute([':cid' => $ticket->id, ':pid' => $problemTicketId]);
                    }
                } catch (\Throwable) {}
            }

            $msg = sprintf(
                'Change Request %s (%s – Phase: %s) wurde erfolgreich angelegt.',
                $ticket->ticketNumber,
                $detail->changeCategory->label(),
                $detail->changePhase->label()
            );
            if ($conflictCount > 0) {
                $msg .= " Hinweis: Es wurden {$conflictCount} zeitliche/fachliche Überschneidung(en) im Change-Kalender erkannt.";
            }

            Session::flash('success', $msg);
            Response::redirect('/tickets/' . $ticket->id);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/changes/create');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Anlegen des Change Requests: ' . $e->getMessage());
            Response::redirect('/changes/create');
        }
    }

    public function advancePhase(Request $request, string|int $id): void
    {
        $ticketId = (int) $id;
        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'agent');

        try {
            $utc       = new DateTimeZone('UTC');
            $phaseRaw  = (string) $request->input('target_phase', '');
            $phase     = ChangePhase::tryFrom($phaseRaw);
            if ($phase === null) {
                throw new ValidationException('Ungültige Zielphase ausgewählt.');
            }

            $outcomeRaw = (string) $request->input('outcome', '');
            $outcome    = $outcomeRaw !== '' ? ChangeOutcome::tryFrom($outcomeRaw) : null;

            $actualStartRaw = trim((string) $request->input('actual_start_at', ''));
            $actualEndRaw   = trim((string) $request->input('actual_end_at', ''));

            $dto = new AdvanceChangePhaseDto(
                ticketId:               $ticketId,
                actorUserId:            $userId,
                actorRoleSlug:          $roleSlug,
                targetPhase:            $phase,
                expectedVersion:        (int) $request->input('expected_version', 1),
                actualStartAt:          $actualStartRaw !== '' ? (new DateTimeImmutable($actualStartRaw))->setTimezone($utc) : null,
                actualEndAt:            $actualEndRaw !== '' ? (new DateTimeImmutable($actualEndRaw))->setTimezone($utc) : null,
                outcome:                $outcome,
                pirSummary:             $request->input('pir_summary') !== null ? (string) $request->input('pir_summary') : null,
                setCiMaintenanceStatus: $request->input('set_ci_maintenance_status') !== null
                    ? !empty($request->input('set_ci_maintenance_status'))
                    : true,
                ipAddress:              $request->ip(),
                userAgent:              $request->userAgent(),
            );

            $updatedDetail = $this->changeService->advanceChangePhase($dto);
            Session::flash('success', sprintf('Change-Phase erfolgreich auf „%s“ aktualisiert.', $updatedDetail->changePhase->label()));
        } catch (ValidationException | ConflictException | NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Phasenwechsel: ' . $e->getMessage());
        }

        Response::redirect('/tickets/' . $ticketId);
    }
}
