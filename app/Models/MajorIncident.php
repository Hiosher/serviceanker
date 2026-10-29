<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\MajorIncidentStatus;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use DateTimeImmutable;

final readonly class MajorIncident
{
    public function __construct(
        public int $id,
        public int $ticketId,
        public int $commanderUserId,
        public ?string $bridgeUrl,
        public string $businessImpact,
        public MajorIncidentStatus $currentStatus,
        public DateTimeImmutable $startedAt,
        public ?DateTimeImmutable $mitigatedAt,
        public ?DateTimeImmutable $resolvedAt,
        public ?DateTimeImmutable $nextBroadcastDueAt,
        public ?string $pirSummary,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $ticketNumber = null,
        public ?string $ticketTitle = null,
        public ?Priority $ticketPriority = null,
        public ?TicketStatus $ticketStatus = null,
        public ?string $commanderName = null,
        public ?string $commanderEmail = null,
        public int $respondersCount = 0,
        public int $timelineCount = 0,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $statusStr = (string) ($data['current_status'] ?? MajorIncidentStatus::ACTIVE->value);
        $currentStatus = MajorIncidentStatus::tryFrom($statusStr) ?? MajorIncidentStatus::ACTIVE;

        $ticketPriority = null;
        if (isset($data['ticket_priority'])) {
            $prioStr = (string) $data['ticket_priority'];
            $ticketPriority = Priority::tryFrom($prioStr);
            if ($ticketPriority === null) {
                $ticketPriority = match ($prioStr) {
                    'critical', 'p1' => Priority::P1_CRITICAL,
                    'high', 'p2'     => Priority::P2_HIGH,
                    'low', 'p4'      => Priority::P4_LOW,
                    default          => Priority::P3_MEDIUM,
                };
            }
        }

        $ticketStatus = null;
        if (isset($data['ticket_status'])) {
            $ticketStatus = TicketStatus::tryFrom((string) $data['ticket_status']);
        }

        $startedAt = new DateTimeImmutable((string) ($data['started_at'] ?? 'now'));
        $mitigatedAt = !empty($data['mitigated_at']) ? new DateTimeImmutable((string) $data['mitigated_at']) : null;
        $resolvedAt = !empty($data['resolved_at']) ? new DateTimeImmutable((string) $data['resolved_at']) : null;
        $nextDue = !empty($data['next_broadcast_due_at']) ? new DateTimeImmutable((string) $data['next_broadcast_due_at']) : null;
        $createdAt = new DateTimeImmutable((string) ($data['created_at'] ?? 'now'));
        $updatedAt = new DateTimeImmutable((string) ($data['updated_at'] ?? 'now'));

        return new self(
            id: (int) $data['id'],
            ticketId: (int) $data['ticket_id'],
            commanderUserId: (int) $data['commander_user_id'],
            bridgeUrl: !empty($data['bridge_url']) ? (string) $data['bridge_url'] : null,
            businessImpact: (string) ($data['business_impact'] ?? ''),
            currentStatus: $currentStatus,
            startedAt: $startedAt,
            mitigatedAt: $mitigatedAt,
            resolvedAt: $resolvedAt,
            nextBroadcastDueAt: $nextDue,
            pirSummary: !empty($data['pir_summary']) ? (string) $data['pir_summary'] : null,
            createdAt: $createdAt,
            updatedAt: $updatedAt,
            ticketNumber: isset($data['ticket_number']) ? (string) $data['ticket_number'] : null,
            ticketTitle: isset($data['ticket_title']) ? (string) $data['ticket_title'] : null,
            ticketPriority: $ticketPriority,
            ticketStatus: $ticketStatus,
            commanderName: isset($data['commander_name']) ? (string) $data['commander_name'] : null,
            commanderEmail: isset($data['commander_email']) ? (string) $data['commander_email'] : null,
            respondersCount: (int) ($data['responders_count'] ?? 0),
            timelineCount: (int) ($data['timeline_count'] ?? 0),
        );
    }

    public function isActive(): bool
    {
        return $this->currentStatus === MajorIncidentStatus::ACTIVE;
    }

    public function isMonitoring(): bool
    {
        return $this->currentStatus === MajorIncidentStatus::MONITORING;
    }

    public function isMitigated(): bool
    {
        return $this->currentStatus === MajorIncidentStatus::MITIGATED;
    }

    public function isResolved(): bool
    {
        return $this->currentStatus === MajorIncidentStatus::RESOLVED;
    }

    public function isClosed(): bool
    {
        return $this->currentStatus === MajorIncidentStatus::CLOSED;
    }

    /**
     * Dauer der Krise in vollen Minuten (bis zur Wiederherstellung oder bis jetzt)
     */
    public function getDurationMinutes(?DateTimeImmutable $until = null): int
    {
        $end = $this->resolvedAt ?? $until ?? new DateTimeImmutable('now');
        $diff = $end->getTimestamp() - $this->startedAt->getTimestamp();
        return max(0, (int) round($diff / 60));
    }

    /**
     * MTTR (Mean Time to Resolution) in Minuten
     */
    public function getMttrMinutes(): ?int
    {
        if ($this->resolvedAt === null) {
            return null;
        }
        $diff = $this->resolvedAt->getTimestamp() - $this->startedAt->getTimestamp();
        return max(0, (int) round($diff / 60));
    }

    /**
     * Dauer bis zur Eindämmung (Workaround / Mitigation) in Minuten
     */
    public function getMitigationMinutes(): ?int
    {
        if ($this->mitigatedAt === null) {
            return null;
        }
        $diff = $this->mitigatedAt->getTimestamp() - $this->startedAt->getTimestamp();
        return max(0, (int) round($diff / 60));
    }

    /**
     * Prüft, ob der nächste Stakeholder-Broadcast überfällig ist
     */
    public function isBroadcastOverdue(DateTimeImmutable $now): bool
    {
        if ($this->nextBroadcastDueAt === null) {
            return false;
        }
        if ($this->isClosed()) {
            return false;
        }
        return $now > $this->nextBroadcastDueAt;
    }
}
