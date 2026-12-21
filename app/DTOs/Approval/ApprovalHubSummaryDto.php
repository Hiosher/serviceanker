<?php
declare(strict_types=1);

namespace App\DTOs\Approval;

use App\Models\AppProcurementRequest;
use App\Models\ChangeApproval;
use App\Models\IrmCertificationCampaign;
use App\Models\Ticket;
use App\Models\VulnerabilityException;

/**
 * Modulübergreifende Bündelung aller offenen Genehmigungen und Prüfaufgaben eines Benutzers (F-092).
 */
final readonly class ApprovalHubSummaryDto
{
    /**
     * @param list<Ticket> $ticketApprovals
     * @param list<array{approval: ChangeApproval, change_number: string, change_title: string, change_phase: string, planned_start_at: string}> $changeApprovals
     * @param list<AppProcurementRequest> $procurementRequests
     * @param list<VulnerabilityException> $vulnerabilityExceptions
     * @param list<IrmCertificationCampaign> $irmCampaigns
     */
    public function __construct(
        public array $ticketApprovals = [],
        public array $changeApprovals = [],
        public array $procurementRequests = [],
        public array $vulnerabilityExceptions = [],
        public array $irmCampaigns = [],
    ) {}

    public function totalCount(): int
    {
        return count($this->ticketApprovals)
            + count($this->changeApprovals)
            + count($this->procurementRequests)
            + count($this->vulnerabilityExceptions)
            + count($this->irmCampaigns);
    }

    public function isEmpty(): bool
    {
        return $this->totalCount() === 0;
    }

    /**
     * @return array{tickets: int, changes: int, procurement: int, vulnerabilities: int, irm: int, total: int}
     */
    public function counts(): array
    {
        $tickets = count($this->ticketApprovals);
        $changes = count($this->changeApprovals);
        $procurement = count($this->procurementRequests);
        $vulnerabilities = count($this->vulnerabilityExceptions);
        $irm = count($this->irmCampaigns);

        return [
            'tickets'         => $tickets,
            'changes'         => $changes,
            'procurement'     => $procurement,
            'vulnerabilities' => $vulnerabilities,
            'irm'             => $irm,
            'total'           => $tickets + $changes + $procurement + $vulnerabilities + $irm,
        ];
    }
}
