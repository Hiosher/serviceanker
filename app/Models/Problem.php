<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\Priority;
use App\Enums\ProblemStatus;
use DateTimeImmutable;

final readonly class Problem
{
    /**
     * @param list<string>|null $fiveWhys
     */
    public function __construct(
        public int $id,
        public string $problemNumber,
        public int $serviceCenterId,
        public string $title,
        public string $description,
        public ProblemStatus $status,
        public Priority $priority,
        public ?int $assignedUserId,
        public ?string $rootCause,
        public ?array $fiveWhys,
        public ?string $workaround,
        public ?DateTimeImmutable $workaroundPublishedAt,
        public ?string $resolution,
        public ?DateTimeImmutable $resolvedAt,
        public ?DateTimeImmutable $closedAt,
        public ?int $kedbArticleId,
        public ?int $changeTicketId,
        public int $createdByUserId,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $serviceCenterName = null,
        public ?string $assignedUserName = null,
        public ?string $createdByUserName = null,
        public ?string $kedbNumber = null,
        public ?string $changeTicketNumber = null,
        public int $linkedIncidentsCount = 0,
        public int $linkedAssetsCount = 0,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $statusStr = (string) ($data['status'] ?? ProblemStatus::DRAFT->value);
        $status = ProblemStatus::tryFrom($statusStr) ?? ProblemStatus::DRAFT;

        $prioStr = (string) ($data['priority'] ?? Priority::P3_MEDIUM->value);
        $priority = Priority::tryFrom($prioStr);
        if ($priority === null) {
            $priority = match ($prioStr) {
                'critical', 'p1' => Priority::P1_CRITICAL,
                'high', 'p2'     => Priority::P2_HIGH,
                'low', 'p4'      => Priority::P4_LOW,
                default          => Priority::P3_MEDIUM,
            };
        }

        $fiveWhys = null;
        if (isset($data['five_whys']) && $data['five_whys'] !== null) {
            if (is_array($data['five_whys'])) {
                $fiveWhys = $data['five_whys'];
            } elseif (is_string($data['five_whys'])) {
                $decoded = json_decode($data['five_whys'], true);
                if (is_array($decoded)) {
                    $fiveWhys = $decoded;
                }
            }
        }

        $assignedUserName = null;
        if (!empty($data['assigned_user_name'])) {
            $assignedUserName = (string) $data['assigned_user_name'];
        } elseif (!empty($data['assignee_first_name']) || !empty($data['assignee_last_name'])) {
            $assignedUserName = trim(($data['assignee_first_name'] ?? '') . ' ' . ($data['assignee_last_name'] ?? ''));
        }

        $createdByUserName = null;
        if (!empty($data['created_by_user_name'])) {
            $createdByUserName = (string) $data['created_by_user_name'];
        } elseif (!empty($data['creator_first_name']) || !empty($data['creator_last_name'])) {
            $createdByUserName = trim(($data['creator_first_name'] ?? '') . ' ' . ($data['creator_last_name'] ?? ''));
        }

        return new self(
            id: (int) $data['id'],
            problemNumber: (string) $data['problem_number'],
            serviceCenterId: (int) $data['service_center_id'],
            title: (string) $data['title'],
            description: (string) $data['description'],
            status: $status,
            priority: $priority,
            assignedUserId: isset($data['assigned_user_id']) && $data['assigned_user_id'] !== null ? (int) $data['assigned_user_id'] : null,
            rootCause: isset($data['root_cause']) && $data['root_cause'] !== null ? (string) $data['root_cause'] : null,
            fiveWhys: $fiveWhys,
            workaround: isset($data['workaround']) && $data['workaround'] !== null ? (string) $data['workaround'] : null,
            workaroundPublishedAt: isset($data['workaround_published_at']) && $data['workaround_published_at'] !== null ? new DateTimeImmutable((string) $data['workaround_published_at']) : null,
            resolution: isset($data['resolution']) && $data['resolution'] !== null ? (string) $data['resolution'] : null,
            resolvedAt: isset($data['resolved_at']) && $data['resolved_at'] !== null ? new DateTimeImmutable((string) $data['resolved_at']) : null,
            closedAt: isset($data['closed_at']) && $data['closed_at'] !== null ? new DateTimeImmutable((string) $data['closed_at']) : null,
            kedbArticleId: isset($data['kedb_article_id']) && $data['kedb_article_id'] !== null ? (int) $data['kedb_article_id'] : null,
            changeTicketId: isset($data['change_id']) && $data['change_id'] !== null ? (int) $data['change_id'] : (isset($data['change_ticket_id']) && $data['change_ticket_id'] !== null ? (int) $data['change_ticket_id'] : null),
            createdByUserId: (int) $data['created_by_user_id'],
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            updatedAt: new DateTimeImmutable((string) ($data['updated_at'] ?? $data['created_at'])),
            serviceCenterName: isset($data['service_center_name']) ? (string) $data['service_center_name'] : null,
            assignedUserName: $assignedUserName,
            createdByUserName: $createdByUserName,
            kedbNumber: isset($data['kedb_number']) ? (string) $data['kedb_number'] : null,
            changeTicketNumber: isset($data['change_ticket_number']) ? (string) $data['change_ticket_number'] : null,
            linkedIncidentsCount: isset($data['linked_incidents_count']) ? (int) $data['linked_incidents_count'] : 0,
            linkedAssetsCount: isset($data['linked_assets_count']) ? (int) $data['linked_assets_count'] : 0,
        );
    }
}
