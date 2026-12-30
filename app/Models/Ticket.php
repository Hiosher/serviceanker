<?php
declare(strict_types=1);

namespace App\Models;

use App\DTOs\TicketIntakeSnapshotDto;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketFollowUpStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use DateTimeImmutable;

final readonly class Ticket
{
    /**
     * @param array<string, mixed>|null $customFields
     */
    public function __construct(
        public int $id,
        public string $ticketNumber,
        public TicketType $type,
        public ?int $catalogItemId,
        public ?string $catalogItemName,
        public int $requesterId,
        public string $requesterName,
        public ?string $requesterDepartment,
        public ?int $assignedAgentId,
        public ?string $assignedAgentName,
        public ?int $masterTicketId,
        public string $title,
        public string $description,
        public string $category,
        public TicketStatus $status,
        public Impact $impact,
        public Urgency $urgency,
        public Priority $priority,
        public ?array $customFields,
        public ?string $resolutionSummary,
        public int $version,
        public ?DateTimeImmutable $resolvedAt,
        public ?DateTimeImmutable $closedAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?int $slaProfileId = null,
        public ?string $slaProfileName = null,
        public ?DateTimeImmutable $firstResponseDueAt = null,
        public ?DateTimeImmutable $firstRespondedAt = null,
        public ?DateTimeImmutable $resolutionDueAt = null,
        public int $slaPausedSeconds = 0,
        public ?DateTimeImmutable $slaWarningSentAt = null,
        public ?DateTimeImmutable $slaBreachedAt = null,
        public bool $isSlaExempt = false,
        public ?string $externalMessageId = null,
        public int $serviceCenterId = 1,
        public ?string $serviceCenterName = null,
        public ?string $externalAlarmId = null,
        public ?string $requesterEmail = null,
        public ?DateTimeImmutable $lastActivityAt = null,
        public ?string $lastActivityAuthorName = null,
        public bool $lastActivityIsRequester = false,
        public bool $hasUnreadUpdate = false,
        public ?string $aiSummary = null,
        public ?DateTimeImmutable $aiSummaryGeneratedAt = null,
        public ?DateTimeImmutable $autoCloseWarningSentAt = null,
        public bool $autoCloseExempt = false,
        public ?int $createdByUserId = null,
        public ?string $createdByName = null,
        public int $coRequesterCount = 0,
        public ?int $commentCount = null,
        public ?DateTimeImmutable $followUpAt = null,
        public ?TicketFollowUpStatus $followUpStatus = null,
        public ?DateTimeImmutable $followUpSetAt = null,
        public ?int $intakeAreaId = null,
        public ?string $intakeAreaName = null,
        public ?TicketIntakeSnapshotDto $intakeSnapshot = null,
    ) {}

    public function isCreatedOnBehalf(): bool
    {
        return $this->createdByUserId !== null
            && $this->createdByUserId > 0
            && $this->createdByUserId !== $this->requesterId;
    }

    public function effectiveLastActivityAt(): DateTimeImmutable
    {
        return $this->lastActivityAt ?? $this->updatedAt;
    }

    public function hasCustomerResponse(): bool
    {
        if (!$this->lastActivityIsRequester || !$this->status->isOpen()) {
            return false;
        }

        // Ein neu angelegtes Ticket ohne Verlauf (0 Kommentare) in Version 1 bzw. im
        // Neu-/Zugewiesen-Initialzustand enthält noch keine Kundenantwort.
        if (
            $this->commentCount !== null
            && $this->commentCount <= 0
            && ($this->version <= 1 || $this->status === TicketStatus::NEW || $this->status === TicketStatus::ASSIGNED)
        ) {
            return false;
        }

        return true;
    }

    public function hasRecordedFollowUpActivity(): bool
    {
        if ($this->lastActivityAuthorName === null || trim($this->lastActivityAuthorName) === '') {
            return false;
        }

        if (
            $this->lastActivityIsRequester
            && $this->commentCount !== null
            && $this->commentCount <= 0
            && ($this->version <= 1 || $this->status === TicketStatus::NEW || $this->status === TicketStatus::ASSIGNED)
        ) {
            return false;
        }

        return true;
    }

    public function isWaitingForResponse(): bool
    {
        return $this->isSlaPaused() && !$this->lastActivityIsRequester;
    }

    public function isIncident(): bool
    {
        return $this->type === TicketType::INCIDENT;
    }

    public function isServiceRequest(): bool
    {
        return $this->type === TicketType::SERVICE_REQUEST;
    }

    public function isSlaPaused(): bool
    {
        return $this->status->pausesSla();
    }

    public function isSlaExempt(): bool
    {
        return $this->isSlaExempt || $this->slaProfileId === null;
    }

    public function hasActiveFollowUp(): bool
    {
        return $this->followUpStatus !== null && $this->followUpStatus->isActive() && $this->followUpAt !== null;
    }

    public function isFollowUpDue(): bool
    {
        return $this->followUpStatus === TicketFollowUpStatus::DUE && $this->followUpAt !== null;
    }

    public function isFollowUpScheduled(): bool
    {
        return $this->followUpStatus === TicketFollowUpStatus::SCHEDULED && $this->followUpAt !== null;
    }
}
