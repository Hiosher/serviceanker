<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementSlaStatus;
use App\Enums\ProcurementStatus;
use DateTimeImmutable;
use DateTimeZone;

final readonly class AppProcurementRequest
{
    /**
     * @param array<string, mixed> $intakeData
     * @param array<string, mixed> $blueprintSnapshot
     * @param list<string> $completionRecipients
     */
    public function __construct(
        public int $id,
        public string $requestNumber,
        public int $blueprintId,
        public string $title,
        public string $applicationName,
        public string $vendorName,
        public ?string $targetVersion,
        public ApplicationDeploymentModel $deploymentModel,
        public ProcurementStatus $status,
        public ?string $currentStageKey,
        public int $requesterUserId,
        public ?int $businessOwnerUserId,
        public ?int $technicalOwnerUserId,
        public ?int $serviceCenterId,
        public ?string $costCenter,
        public ?int $estimatedUsersCount,
        public ?float $estimatedOneTimeCost,
        public ?float $estimatedAnnualCost,
        public string $currency,
        public array $intakeData,
        public array $blueprintSnapshot,
        public ?string $finalDecisionSummary,
        public ?string $compiledConditionsText,
        public ?int $linkedCmdbCiId,
        public ?int $linkedContractId,
        public ?int $linkedLicenseId,
        public ?int $linkedChangeTicketId,
        public ?string $finalPdfStoragePath,
        public ?string $finalPdfSha256,
        public ?DateTimeImmutable $submittedAt,
        public ?DateTimeImmutable $completedAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public array $completionRecipients = [],
        public ?int $slaProfileId = null,
        public ?DateTimeImmutable $slaPausedAt = null,
        public int $totalSlaPauseMinutes = 0,
        public ?int $slaTargetDays = null,
        public ?DateTimeImmutable $slaDueAt = null,
        public int $totalApplicantWaitMinutes = 0,
        public int $slaEscalationLevel = 0,
        public ?DateTimeImmutable $lastSlaEscalatedAt = null,
        public string $businessOwnerType = 'role',
        public string $businessOwnerValue = '',
        public ?int $functionalAdminUserId = null,
        public string $functionalAdminType = 'role',
        public string $functionalAdminValue = '',
        public string $technicalOwnerType = 'role',
        public string $technicalOwnerValue = '',
        public string $targetCiType = 'software',
        public ?int $replacesProcurementId = null,
        public ?string $blueprintName = null,
        public ?string $requesterName = null,
        public ?string $businessOwnerName = null,
        public ?string $functionalAdminName = null,
        public ?string $technicalOwnerName = null,
        public ?string $serviceCenterName = null,
        public ?string $replacesRequestNumber = null,
        public ?string $vendorContactName = null,
        public ?string $vendorContactEmail = null,
    ) {}

    public function getTotalFirstYearCost(): float
    {
        return ($this->estimatedOneTimeCost ?? 0.0) + ($this->estimatedAnnualCost ?? 0.0);
    }

    public function calculateThreeYearTco(): float
    {
        return ($this->estimatedOneTimeCost ?? 0.0) + (($this->estimatedAnnualCost ?? 0.0) * 3.0);
    }

    public function hasLinkedTransitionArtifacts(): bool
    {
        return $this->linkedCmdbCiId !== null
            || $this->linkedContractId !== null
            || $this->linkedLicenseId !== null
            || $this->linkedChangeTicketId !== null;
    }

    public function isSlaPaused(): bool
    {
        return $this->slaPausedAt !== null;
    }

    /**
     * Ermittelt die Soll-Durchlaufzeit (SLA-Ziel) in Minuten.
     * Nutzt bevorzugt das konfigurierte SLA-Tagesziel (slaTargetDays) oder die Gate-Sollzeiten der Stages.
     */
    public function getSlaTargetMinutes(): int
    {
        if ($this->slaTargetDays !== null && $this->slaTargetDays > 0) {
            return $this->slaTargetDays * 1440;
        }

        $stages = $this->blueprintSnapshot['stages_definition'] ?? null;
        if (is_array($stages)) {
            $total = 0;
            foreach ($stages as $stage) {
                if (!is_array($stage)) {
                    continue;
                }
                foreach ($stage['gates'] ?? [] as $gate) {
                    if (is_array($gate) && !empty($gate['sla_target_minutes'])) {
                        $total += (int) $gate['sla_target_minutes'];
                    } elseif (is_array($gate) && !empty($gate['target_duration_days'])) {
                        $total += (int) $gate['target_duration_days'] * 1440;
                    }
                }
            }
            if ($total > 0) {
                return $total;
            }
        }

        // Standard-Durchlaufzeit: 14 Kalendertage
        return 14 * 1440;
    }

    /**
     * Berechnet die Netto-Bearbeitungszeit in Minuten (abzüglich dokumentierter SLA-Klärungs- und Zuarbeitspausen).
     */
    public function calculateNetBusinessMinutes(?DateTimeImmutable $now = null): int
    {
        $start = $this->submittedAt ?? $this->createdAt;
        $end   = $this->completedAt ?? ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')));
        $grossMinutes = max(0, (int) round(($end->getTimestamp() - $start->getTimestamp()) / 60));
        return max(0, $grossMinutes - $this->totalSlaPauseMinutes - $this->totalApplicantWaitMinutes);
    }

    /**
     * Berechnet die prozentuale SLA-Ausschöpfung bezogen auf das konfigurierte Zeitbudget.
     */
    public function getSlaConsumedPercentage(?DateTimeImmutable $now = null): int
    {
        $targetMinutes = $this->getSlaTargetMinutes();
        if ($targetMinutes <= 0) {
            return 0;
        }
        $netMinutes = $this->calculateNetBusinessMinutes($now);
        return (int) round(($netMinutes / $targetMinutes) * 100);
    }

    /**
     * Ermittelt die SLA-Einhaltung (Im Zeitplan, Pausiert, Warnstufe, Frist überschritten, Abgeschlossen).
     */
    public function getSlaStatus(?DateTimeImmutable $now = null): ProcurementSlaStatus
    {
        if ($this->status === ProcurementStatus::DRAFT) {
            return ProcurementSlaStatus::ON_TRACK;
        }

        if ($this->isSlaPaused() || $this->status === ProcurementStatus::CLARIFICATION_NEEDED) {
            return ProcurementSlaStatus::PAUSED;
        }

        $nowUtc = $now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));

        if ($this->status === ProcurementStatus::COMPLETED || $this->status === ProcurementStatus::APPROVED || $this->status === ProcurementStatus::APPROVED_WITH_CONDITIONS) {
            if ($this->slaDueAt !== null && $this->completedAt !== null) {
                return $this->completedAt <= $this->slaDueAt ? ProcurementSlaStatus::COMPLETED : ProcurementSlaStatus::BREACHED;
            }
            $netMinutes = $this->calculateNetBusinessMinutes($nowUtc);
            $targetMinutes = $this->getSlaTargetMinutes();
            return $netMinutes <= $targetMinutes ? ProcurementSlaStatus::COMPLETED : ProcurementSlaStatus::BREACHED;
        }

        if ($this->slaDueAt !== null) {
            if ($nowUtc > $this->slaDueAt) {
                return ProcurementSlaStatus::BREACHED;
            }
            $start = $this->submittedAt ?? $this->createdAt;
            $totalSpan = max(1, $this->slaDueAt->getTimestamp() - $start->getTimestamp());
            $elapsed = max(0, $nowUtc->getTimestamp() - $start->getTimestamp());
            if ($elapsed / $totalSpan >= 0.75) {
                return ProcurementSlaStatus::WARNING;
            }
            return ProcurementSlaStatus::ON_TRACK;
        }

        $netMinutes = $this->calculateNetBusinessMinutes($nowUtc);
        $targetMinutes = $this->getSlaTargetMinutes();

        if ($netMinutes > $targetMinutes) {
            return ProcurementSlaStatus::BREACHED;
        }

        if ($netMinutes >= (int) ($targetMinutes * 0.75)) {
            return ProcurementSlaStatus::WARNING;
        }

        return ProcurementSlaStatus::ON_TRACK;
    }
}
