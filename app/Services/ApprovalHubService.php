<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Session;
use App\DTOs\Approval\ApprovalHubSummaryDto;
use App\Enums\ApprovalStatus;
use App\Enums\IrmCampaignStatus;
use App\Enums\SystemModule;
use App\Enums\WorkflowApproverSource;
use App\Repositories\AppProcurementRepository;
use App\Repositories\ChangeWorkflowRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\VulnerabilityExceptionRepository;
use PDO;
use Throwable;

/**
 * Modulübergreifender Aggregations-Service für den zentralen Approval-Hub
 * (`/orders?tab=approvals`) sowie das rollenadaptive Genehmiger-Dashboard (F-092).
 *
 * Architekturinvarianten:
 * - Respektiert strikt alle aktiven Systemmodule (`ModuleManagementService`),
 *   vertrauliche Service-Center-Grenzen (`allowedServiceCenterIds`),
 *   4-Augen-Selbstgenehmigungsausschlüsse (`requestedByUserId !== $userId`)
 *   und aktive Genehmigungs-Stellvertretungen (F-079).
 * - Fällt bei noch nicht initialisierten Teilmodulen fail-safe auf leere Listen zurück.
 */
final readonly class ApprovalHubService
{
    public function __construct(
        private ?PDO $pdo = null,
        private ?ModuleManagementService $moduleService = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?IrmRepository $irmRepository = null,
        private ?ChangeWorkflowRepository $changeWorkflowRepository = null,
        private ?TicketRepository $ticketRepository = null,
        private ?ApprovalWorkflowService $approvalWorkflowService = null,
        private ?AppProcurementRepository $procurementRepository = null,
        private ?AppProcurementAccessService $procurementAccessService = null,
        private ?VulnerabilityExceptionRepository $vulnerabilityExceptionRepository = null,
    ) {}

    public function getPendingApprovalsForUser(
        int $userId,
        string $roleSlug,
        bool $isReadOnlyRevisor = false,
        int $limitPerDomain = 50,
    ): ApprovalHubSummaryDto {
        if ($userId <= 0) {
            return new ApprovalHubSummaryDto();
        }

        $moduleService = $this->moduleService ?? new ModuleManagementService();
        $pdo = $this->resolvePdo();
        if ($pdo === null) {
            return new ApprovalHubSummaryDto();
        }

        $safeLimit = max(1, min(100, $limitPerDomain));
        $scRepo = $this->serviceCenterRepository ?? new ServiceCenterRepository($pdo);
        $allowedScIds = $this->resolveAllowedServiceCenterIds($scRepo, $userId, $roleSlug, $isReadOnlyRevisor);

        // 1. Offene Ticket- & Service-Anfrage-Genehmigungen (inkl. Stellvertretung & SA-AUD-H01 SC-Scoping)
        $ticketApprovals = [];
        if ($moduleService->isEnabled(SystemModule::TICKETING)) {
            try {
                $ticketRepo = $this->ticketRepository ?? new TicketRepository($pdo);
                $workflowService = $this->approvalWorkflowService ?? new ApprovalWorkflowService($pdo);
                $ticketIds = $workflowService->findTicketIdsWithPendingApprovalsForUser($userId, $roleSlug);
                foreach ($ticketIds as $tid) {
                    if (count($ticketApprovals) >= $safeLimit) {
                        break;
                    }
                    $ticket = $ticketRepo->findById((int) $tid);
                    if ($ticket === null) {
                        continue;
                    }
                    if (
                        $allowedScIds !== null
                        && $ticket->serviceCenterId > 0
                        && !in_array($ticket->serviceCenterId, $allowedScIds, true)
                    ) {
                        // Defense-in-Depth: Vertrauliche Tickets dürfen außerhalb des SC-Scopes nur bei
                        // expliziter direkter Zuweisung (Benutzer/Stellvertreter/Position/Gruppe), niemals
                        // über globale Rollenpools erscheinen (SA-AUD-H01).
                        $hasDirectAssignment = false;
                        foreach ($workflowService->getApprovalsForTicket($ticket->id) as $appr) {
                            if ($appr->status !== ApprovalStatus::PENDING) {
                                continue;
                            }
                            $src = $appr->approverSource ?? '';
                            $isRolePool = ($src === '' || $src === WorkflowApproverSource::ROLE->value)
                                && $appr->approverId === null;
                            if (!$isRolePool && $workflowService->canUserDecideApprovalRegular($appr, $userId, $roleSlug)) {
                                $hasDirectAssignment = true;
                                break;
                            }
                        }
                        if (!$hasDirectAssignment) {
                            continue;
                        }
                    }
                    $ticketApprovals[] = $ticket;
                }
            } catch (Throwable) {
                $ticketApprovals = [];
            }
        }

        // 2. Offene Change-Genehmigungen (CAB / ECAB)
        $changeApprovals = [];
        if (!$isReadOnlyRevisor && $moduleService->isEnabled(SystemModule::CHANGE_MANAGEMENT)) {
            try {
                $changeWfRepo = $this->changeWorkflowRepository ?? new ChangeWorkflowRepository($pdo);
                $allChangeApprovals = $changeWfRepo->findPendingApprovalsForUser(
                    $userId,
                    $roleSlug,
                    false,
                    $allowedScIds
                );
                $changeApprovals = array_slice($allChangeApprovals, 0, $safeLimit);
            } catch (Throwable) {
                $changeApprovals = [];
            }
        }

        // 3. Offene Prüf-Gates in der Anwendungsbeschaffung (inkl. Stellvertretungen & Positionen)
        $procurementRequests = [];
        if (!$isReadOnlyRevisor && $moduleService->isEnabled(SystemModule::APP_PROCUREMENT)) {
            try {
                $procAccess = $this->procurementAccessService ?? new AppProcurementAccessService($pdo);
                $procRepo = $this->procurementRepository ?? new AppProcurementRepository($pdo);
                $accessCtx = $procAccess->buildContextFromSession();
                if ($accessCtx->userId === $userId) {
                    $pendingProcs = $procRepo->findAllWithAccessContext(pendingForUser: $accessCtx);
                    $procurementRequests = array_slice($pendingProcs, 0, $safeLimit);
                }
            } catch (Throwable) {
                $procurementRequests = [];
            }
        }

        // 4. Offene 4-Augen-Ausnahmeanträge im Schwachstellenmanagement (strikter Selbstgenehmigungsausschluss)
        $vulnerabilityExceptions = [];
        if (
            !$isReadOnlyRevisor
            && $moduleService->isEnabled(SystemModule::VULNERABILITY_MANAGEMENT)
            && ($roleSlug === 'admin' || Session::hasPermission('vulnerability.exception.approve'))
        ) {
            try {
                $rawPerms = Session::get('permissions', []);
                $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
                $vulnAccess = new VulnerabilityAccessService($scRepo, new CmdbRepository($pdo));
                $vulnScScope = $vulnAccess->resolveAllowedServiceCenterIds($userId, $roleSlug, $perms);
                $excRepo = $this->vulnerabilityExceptionRepository ?? new VulnerabilityExceptionRepository($pdo);
                $pendingExc = $excRepo->findAllScoped('pending', $vulnScScope, $safeLimit);
                foreach ($pendingExc as $exc) {
                    if ($exc->requestedByUserId !== $userId) {
                        $vulnerabilityExceptions[] = $exc;
                    }
                }
            } catch (Throwable) {
                $vulnerabilityExceptions = [];
            }
        }

        // 5. Aktive IRM-Rezertifizierungskampagnen (streng auf Status ACTIVE gefiltert)
        $irmCampaigns = [];
        if (!$isReadOnlyRevisor && $moduleService->isEnabled(SystemModule::IRM)) {
            try {
                $irmRepo = $this->irmRepository ?? new IrmRepository($pdo);
                $reviewerCampaigns = $irmRepo->findCampaignsForReviewer($userId);
                foreach ($reviewerCampaigns as $camp) {
                    if ($camp->status === IrmCampaignStatus::ACTIVE) {
                        $irmCampaigns[] = $camp;
                    }
                }
                $irmCampaigns = array_slice($irmCampaigns, 0, $safeLimit);
            } catch (Throwable) {
                $irmCampaigns = [];
            }
        }

        return new ApprovalHubSummaryDto(
            ticketApprovals:         $ticketApprovals,
            changeApprovals:         $changeApprovals,
            procurementRequests:     $procurementRequests,
            vulnerabilityExceptions: $vulnerabilityExceptions,
            irmCampaigns:            $irmCampaigns,
        );
    }

    private function resolvePdo(): ?PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }
        try {
            return Database::getConnection();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<int>|null
     */
    private function resolveAllowedServiceCenterIds(
        ServiceCenterRepository $scRepo,
        int $userId,
        string $roleSlug,
        bool $isReadOnlyRevisor,
    ): ?array {
        if ($roleSlug === 'admin' || $isReadOnlyRevisor || Session::hasPermission('service_center.view_all')) {
            return null;
        }

        $visible = [];
        try {
            foreach ($scRepo->findAllActive() as $sc) {
                if (!$sc->isConfidential) {
                    $visible[(int) $sc->id] = true;
                }
            }
            foreach ($scRepo->findCentersForUser($userId) as $sc) {
                $visible[(int) $sc->id] = true;
            }
        } catch (Throwable) {
            return [];
        }

        return array_values(array_map('intval', array_keys($visible)));
    }
}
