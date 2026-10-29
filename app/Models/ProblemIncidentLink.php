<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\Priority;
use App\Enums\TicketStatus;
use DateTimeImmutable;

final readonly class ProblemIncidentLink
{
    public function __construct(
        public int $id,
        public int $problemId,
        public int $incidentId,
        public int $linkedByUserId,
        public DateTimeImmutable $createdAt,
        public ?string $ticketNumber = null,
        public ?string $ticketTitle = null,
        public ?TicketStatus $ticketStatus = null,
        public ?Priority $ticketPriority = null,
        public ?string $requesterName = null,
        public ?string $linkedByName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $status = isset($data['ticket_status']) && is_string($data['ticket_status'])
            ? TicketStatus::tryFrom($data['ticket_status'])
            : null;

        $priority = null;
        if (isset($data['ticket_priority']) && is_string($data['ticket_priority'])) {
            $priority = Priority::tryFrom($data['ticket_priority']);
        }

        $requesterName = null;
        if (!empty($data['requester_first_name']) || !empty($data['requester_last_name'])) {
            $requesterName = trim(($data['requester_first_name'] ?? '') . ' ' . ($data['requester_last_name'] ?? ''));
        } elseif (!empty($data['requester_name'])) {
            $requesterName = (string) $data['requester_name'];
        }

        $linkedByName = null;
        if (!empty($data['linked_by_first_name']) || !empty($data['linked_by_last_name'])) {
            $linkedByName = trim(($data['linked_by_first_name'] ?? '') . ' ' . ($data['linked_by_last_name'] ?? ''));
        } elseif (!empty($data['linked_by_name'])) {
            $linkedByName = (string) $data['linked_by_name'];
        }

        return new self(
            id: (int) $data['id'],
            problemId: (int) $data['problem_id'],
            incidentId: (int) $data['incident_id'],
            linkedByUserId: (int) $data['linked_by_user_id'],
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            ticketNumber: isset($data['ticket_number']) ? (string) $data['ticket_number'] : null,
            ticketTitle: isset($data['ticket_title']) ? (string) $data['ticket_title'] : null,
            ticketStatus: $status,
            ticketPriority: $priority,
            requesterName: $requesterName,
            linkedByName: $linkedByName,
        );
    }
}
