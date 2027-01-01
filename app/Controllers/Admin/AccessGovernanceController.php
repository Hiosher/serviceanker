<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AccessGovernance\AccessGovernanceContextDto;
use App\Enums\AccessGovernanceEntityType;
use App\Enums\AccessGovernanceFindingSeverity;
use App\Enums\SystemModule;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Services\AccessGovernanceService;
use App\Services\ModuleManagementService;

/**
 * Rein lesender Analyse-Controller für die Zugriffs- & Organisations-Governance-Übersicht (F-132).
 *
 * Bündelt Wirkungskette + Konflikt-Diagnose, effektiven 360°-Benutzer-Inspektor sowie
 * die Verwendungs- & Impact-Analyse für Rollen, Gruppen, Service-Center und organisatorische Stellen.
 */
final readonly class AccessGovernanceController
{
    public function __construct(
        private AccessGovernanceService $governanceService,
        private ModuleManagementService $moduleService,
    ) {}

    public function index(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

        $ctx = $this->buildContext($actorUserId);

        $tab = strtolower(trim((string) $request->input('tab', 'overview')));
        if (!in_array($tab, ['overview', 'user', 'impact'], true)) {
            $tab = 'overview';
        }

        $severityFilter = strtolower(trim((string) $request->input('severity', '')));
        if ($severityFilter !== '' && AccessGovernanceFindingSeverity::tryFrom($severityFilter) === null) {
            $severityFilter = '';
        }

        $entityFilter = strtolower(trim((string) $request->input('entity_filter', '')));
        if ($entityFilter !== '' && AccessGovernanceEntityType::tryFrom($entityFilter) === null) {
            $entityFilter = '';
        }

        $selectors = $this->governanceService->getSelectorOptions($ctx);
        $summary = $this->governanceService->buildSummary($ctx);

        $filteredFindings = $summary->findings;
        if ($severityFilter !== '') {
            $filteredFindings = array_values(array_filter(
                $filteredFindings,
                static fn($f): bool => $f->severity->value === $severityFilter
            ));
        }
        if ($entityFilter !== '') {
            $filteredFindings = array_values(array_filter(
                $filteredFindings,
                static fn($f): bool => $f->entityType->value === $entityFilter
            ));
        }

        // Tab 2: Effektiver Benutzer-Inspektor
        $selectedUserIdRaw = $request->input('user_id');
        $selectedUserId = ($selectedUserIdRaw !== null && is_numeric($selectedUserIdRaw) && (int) $selectedUserIdRaw > 0)
            ? (int) $selectedUserIdRaw
            : null;
        if ($tab === 'user' && $selectedUserId === null && $selectors['users'] !== []) {
            $selectedUserId = $selectors['users'][0]['id'];
        }

        $userProfile = null;
        $inspectorError = null;
        if ($tab === 'user' && $selectedUserId !== null) {
            try {
                $userProfile = $this->governanceService->inspectUser($ctx, $selectedUserId);
            } catch (NotFoundException $e) {
                $inspectorError = $e->getMessage();
            }
        }

        // Tab 3: Objekt-Impact-Analyse
        $entityTypeRaw = strtolower(trim((string) $request->input('entity', 'role')));
        $selectedEntityType = AccessGovernanceEntityType::tryFrom($entityTypeRaw) ?? AccessGovernanceEntityType::ROLE;
        if ($selectedEntityType === AccessGovernanceEntityType::USER) {
            // Bei ?tab=impact&entity=user&id=X direkt konsistent auf den Benutzer-Inspektor leiten
            $uidParam = (int) $request->input('id', 0);
            if ($uidParam > 0) {
                Response::redirect('/admin/access-overview?tab=user&user_id=' . $uidParam);
            }
            $selectedEntityType = AccessGovernanceEntityType::ROLE;
        }

        $selectedEntityIdRaw = $request->input('id');
        $selectedEntityId = ($selectedEntityIdRaw !== null && is_numeric($selectedEntityIdRaw) && (int) $selectedEntityIdRaw > 0)
            ? (int) $selectedEntityIdRaw
            : null;

        $entityOptionList = match ($selectedEntityType) {
            AccessGovernanceEntityType::ROLE           => $selectors['roles'],
            AccessGovernanceEntityType::GROUP          => $selectors['groups'],
            AccessGovernanceEntityType::SERVICE_CENTER => $selectors['service_centers'],
            AccessGovernanceEntityType::POSITION       => $selectors['positions'],
            default                                    => [],
        };

        if ($tab === 'impact' && $selectedEntityId === null && $entityOptionList !== []) {
            $selectedEntityId = $entityOptionList[0]['id'];
        }

        $impactReport = null;
        $impactError = null;
        if ($tab === 'impact' && $selectedEntityId !== null) {
            try {
                $impactReport = $this->governanceService->buildEntityImpact($ctx, $selectedEntityType, $selectedEntityId);
            } catch (AuthorizationException $e) {
                Response::abort($request, 403, $e->getMessage());
            } catch (NotFoundException $e) {
                $impactError = $e->getMessage();
            }
        }

        View::render('admin/access_overview/index', [
            'pageTitle'          => Translator::trans('admin.access_overview.page_title'),
            'activeTab'          => $tab,
            'ctx'                => $ctx,
            'summary'            => $summary,
            'filteredFindings'   => $filteredFindings,
            'severityFilter'     => $severityFilter,
            'entityFilter'       => $entityFilter,
            'selectors'          => $selectors,
            'selectedUserId'     => $selectedUserId,
            'userProfile'        => $userProfile,
            'inspectorError'     => $inspectorError,
            'selectedEntityType' => $selectedEntityType,
            'selectedEntityId'   => $selectedEntityId,
            'entityOptionList'   => $entityOptionList,
            'impactReport'       => $impactReport,
            'impactError'        => $impactError,
            'irmEnabled'         => $ctx->irmModuleEnabled,
            'positionsBaseUrl'   => $ctx->irmModuleEnabled ? '/irm/positions' : '/admin/settings/positions',
        ]);
    }

    private function buildContext(int $actorUserId): AccessGovernanceContextDto
    {
        $rawPerms = Session::get('permissions', []);
        $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];

        return new AccessGovernanceContextDto(
            actorUserId:              $actorUserId,
            actorRoleSlug:            (string) Session::get('role_slug', 'requester'),
            actorPermissions:         $perms,
            actorIsRevisor:           Session::isReadOnlyRevisor(),
            irmModuleEnabled:         $this->moduleService->isEnabled(SystemModule::IRM),
            procurementModuleEnabled: $this->moduleService->isEnabled(SystemModule::APP_PROCUREMENT),
            changeModuleEnabled:      $this->moduleService->isEnabled(SystemModule::CHANGE_MANAGEMENT),
            cmdbModuleEnabled:        $this->moduleService->isEnabled(SystemModule::CMDB),
            ticketingModuleEnabled:   $this->moduleService->isEnabled(SystemModule::TICKETING),
            scimModuleEnabled:        $this->moduleService->isEnabled(SystemModule::SCIM),
        );
    }
}
