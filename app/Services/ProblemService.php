<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\DatabaseConnection;
use App\Core\SystemClock;
use App\DTOs\CreateKnownErrorDto;
use App\DTOs\Problem\CreateProblemDto;
use App\DTOs\Problem\LinkIncidentDto;
use App\DTOs\Problem\PublishWorkaroundDto;
use App\DTOs\Problem\ResolveProblemDto;
use App\DTOs\Problem\UnlinkIncidentDto;
use App\DTOs\Problem\UpdateProblemRcaDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\KedbStatus;
use App\Enums\ProblemStatus;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Problem;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ProblemLinkRepository;
use App\Repositories\ProblemRepository;
use App\Repositories\TicketRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für das ITIL Problem Management, die Root-Cause-Analyse (5-Why) und die Known Error Database (KEDB) (F-027).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Steuert den Lebenszyklus von Problem-Tickets, das atomare Broadcasten von Workarounds in verknüpfte Incidents,
 *   das kaskadierende Lösen verknüpfter Incidents bei Problemlösung sowie die Veröffentlichung in die KEDB.
 * - Transaktionshoheit (Architekturregel 5) und lückenloser Append-Only Audit-Trail (Architekturregel 7).
 */
class ProblemService
{
    private PDO $pdo;
    private ProblemRepository $problemRepository;
    private ProblemLinkRepository $problemLinkRepository;
    private AuditLogRepository $auditLogRepository;
    private ?TicketRepository $ticketRepository;
    private ?CmdbRepository $cmdbRepository;
    private ?CmdbService $cmdbService;
    private ?ServiceCenterScopeService $scopeService;
    private ?\App\Repositories\UserRepository $userRepository;
    private ClockInterface $clock;
    private DateTimeZone $utc;

    public function __construct(
        ?PDO $pdo = null,
        ?ProblemRepository $problemRepository = null,
        ?ProblemLinkRepository $problemLinkRepository = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?TicketRepository $ticketRepository = null,
        ?CmdbRepository $cmdbRepository = null,
        ?CmdbService $cmdbService = null,
        ?ClockInterface $clock = null,
        ?ServiceCenterScopeService $scopeService = null,
        ?\App\Repositories\UserRepository $userRepository = null,
    ) {
        $resolvedPdo = $pdo;
        if ($resolvedPdo === null) {
            try {
                $resolvedPdo = Database::getConnection();
            } catch (Throwable) {
                $resolvedPdo = null;
            }
        }
        $this->pdo                   = $resolvedPdo ?? new PDO('sqlite::memory:');
        $this->problemRepository     = $problemRepository ?? new ProblemRepository($this->pdo);
        $this->problemLinkRepository = $problemLinkRepository ?? new ProblemLinkRepository($this->pdo);
        $this->auditLogRepository    = $auditLogRepository ?? new AuditLogRepository($this->pdo);
        $this->ticketRepository     = $ticketRepository ?? new TicketRepository($this->pdo);
        $this->cmdbRepository       = $cmdbRepository ?? new CmdbRepository($this->pdo);
        $this->cmdbService          = $cmdbService;
        $this->scopeService         = $scopeService;
        $this->userRepository       = $userRepository;
        $this->clock                 = $clock ?? new SystemClock();
        $this->utc                   = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. PROBLEM-ANLAGE, ROOT-CAUSE-ANALYSE (RCA) & LEBENSZYKLUS
    // =========================================================================

    public function createProblem(CreateProblemDto $dto, ?string $ip = null, ?string $ua = null): Problem
    {
        $title = trim($dto->title);
        if ($title === '' || strlen($title) < 3) {
            throw new ValidationException('Der Titel des Problems muss mindestens 3 Zeichen lang sein.', ['title' => 'Titel zu kurz']);
        }

        $description = trim($dto->description);
        if ($description === '' || strlen($description) < 5) {
            throw new ValidationException('Die Problembeschreibung muss mindestens 5 Zeichen lang sein.', ['description' => 'Beschreibung zu kurz']);
        }

        if ($dto->serviceCenterId <= 0) {
            throw new ValidationException('Bitte wähle ein gültiges Service-Center aus.', ['service_center_id' => 'Ungültiges Service-Center']);
        }

        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $inserted = $this->problemRepository->insertWithUniqueNumber($dto, $now);
            $problemId = $inserted['id'];
            $problemNumber = $inserted['problem_number'];

            // Verknüpfte Incidents verarbeiten
            foreach ($dto->incidentIds as $incId) {
                if ($incId > 0) {
                    $this->problemLinkRepository->linkIncident($problemId, $incId, $dto->createdByUserId, $now);
                }
            }

            // Verknüpfte CMDB-Assets verarbeiten
            foreach ($dto->ciItemIds as $ciId) {
                if ($ciId > 0) {
                    $this->problemLinkRepository->linkAsset($problemId, $ciId, $now);
                }
            }

            // Audit-Log schreiben
            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->createdByUserId,
                entityType:  'problem',
                entityId:    $problemId,
                action:      'problem_created',
                oldValues:   null,
                newValues:   [
                    'problem_number'    => $problemNumber,
                    'service_center_id' => $dto->serviceCenterId,
                    'title'             => $title,
                    'priority'          => $dto->priority->value,
                    'assigned_user_id'  => $dto->assignedUserId,
                    'linked_incidents'  => count($dto->incidentIds),
                    'linked_assets'     => count($dto->ciItemIds),
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ), $now);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->problemRepository->findById($problemId)
            ?? throw new NotFoundException("Problem #{$problemId} konnte nach der Anlage nicht gefunden werden.");
    }

    public function updateRca(UpdateProblemRcaDto $dto, int $actorUserId, ?string $ip = null, ?string $ua = null): Problem
    {
        $problem = $this->problemRepository->findById($dto->problemId);
        if ($problem === null) {
            throw new NotFoundException("Problem-Ticket #{$dto->problemId} nicht gefunden.");
        }

        $fields = [];
        $oldValues = [];
        $newValues = [];

        if ($dto->title !== null) {
            $t = trim($dto->title);
            if ($t !== '' && $t !== $problem->title) {
                $fields['title'] = $t;
                $oldValues['title'] = $problem->title;
                $newValues['title'] = $t;
            }
        }

        if ($dto->description !== null) {
            $d = trim($dto->description);
            if ($d !== '' && $d !== $problem->description) {
                $fields['description'] = $d;
                $oldValues['description'] = $problem->description;
                $newValues['description'] = $d;
            }
        }

        if ($dto->priority !== null && $dto->priority !== $problem->priority) {
            $fields['priority'] = $dto->priority->value;
            $oldValues['priority'] = $problem->priority->value;
            $newValues['priority'] = $dto->priority->value;
        }

        if ($dto->assignedUserId !== null) {
            $resolvedAssignee = $dto->assignedUserId > 0 ? $dto->assignedUserId : null;
            if ($resolvedAssignee !== $problem->assignedUserId) {
                $fields['assigned_user_id'] = $resolvedAssignee;
                $oldValues['assigned_user_id'] = $problem->assignedUserId;
                $newValues['assigned_user_id'] = $resolvedAssignee;
            }
        }

        if ($dto->status !== null && $dto->status !== $problem->status) {
            $fields['status'] = $dto->status->value;
            $oldValues['status'] = $problem->status->value;
            $newValues['status'] = $dto->status->value;
        }

        if ($dto->rootCause !== null && $dto->rootCause !== $problem->rootCause) {
            $fields['root_cause'] = $dto->rootCause;
            $oldValues['root_cause'] = $problem->rootCause;
            $newValues['root_cause'] = $dto->rootCause;
        }

        if ($dto->fiveWhys !== null) {
            $json = json_encode($dto->fiveWhys, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $fields['five_whys'] = $json;
            $oldValues['five_whys'] = $problem->fiveWhys;
            $newValues['five_whys'] = $dto->fiveWhys;
        }

        if ($dto->workaround !== null && $dto->workaround !== $problem->workaround) {
            $fields['workaround'] = $dto->workaround;
            $oldValues['workaround'] = $problem->workaround;
            $newValues['workaround'] = $dto->workaround;
        }

        if ($dto->resolution !== null && $dto->resolution !== $problem->resolution) {
            $fields['resolution'] = $dto->resolution;
            $oldValues['resolution'] = $problem->resolution;
            $newValues['resolution'] = $dto->resolution;
        }

        if (empty($fields)) {
            return $problem;
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $this->pdo->beginTransaction();
        try {
            $this->problemRepository->update($problem->id, $fields, $now);

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'problem',
                entityId:    $problem->id,
                action:      'problem_rca_updated',
                oldValues:   $oldValues,
                newValues:   $newValues,
                ipAddress:   $ip,
                userAgent:   $ua,
            ), $now);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->problemRepository->findById($problem->id)
            ?? throw new NotFoundException("Problem #{$problem->id} nicht mehr gefunden.");
    }

    public function changeStatus(
        int $problemId,
        ProblemStatus $newStatus,
        int $actorUserId,
        ?string $comment = null,
        ?string $ip = null,
        ?string $ua = null
    ): Problem {
        $problem = $this->problemRepository->findById($problemId);
        if ($problem === null) {
            throw new NotFoundException("Problem-Ticket #{$problemId} nicht gefunden.");
        }

        if ($problem->status === $newStatus) {
            return $problem;
        }

        if (in_array($newStatus, [ProblemStatus::RESOLVED, ProblemStatus::CLOSED], true)) {
            $this->assertCanLeadProblemCenter($actorUserId, $problem->serviceCenterId);
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $fields = ['status' => $newStatus->value];

        if ($newStatus === ProblemStatus::RESOLVED && $problem->resolvedAt === null) {
            $fields['resolved_at'] = $now->format('Y-m-d H:i:s');
        } elseif ($newStatus === ProblemStatus::CLOSED) {
            $fields['closed_at'] = $now->format('Y-m-d H:i:s');
            if ($problem->resolvedAt === null) {
                $fields['resolved_at'] = $now->format('Y-m-d H:i:s');
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->problemRepository->update($problemId, $fields, $now);

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'problem',
                entityId:    $problemId,
                action:      'problem_status_changed',
                oldValues:   ['status' => $problem->status->value],
                newValues:   ['status' => $newStatus->value, 'comment' => $comment],
                ipAddress:   $ip,
                userAgent:   $ua,
            ), $now);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->problemRepository->findById($problemId)
            ?? throw new NotFoundException("Problem #{$problemId} nicht gefunden.");
    }

    public function publishWorkaround(PublishWorkaroundDto $dto): Problem
    {
        $problem = $this->problemRepository->findById($dto->problemId);
        if ($problem === null) {
            throw new NotFoundException("Problem-Ticket #{$dto->problemId} nicht gefunden.");
        }

        $workaround = trim($dto->workaround);
        if ($workaround === '' || strlen($workaround) < 5) {
            throw new ValidationException('Bitte gib einen aussagekräftigen Workaround (mindestens 5 Zeichen) an.', ['workaround' => 'Workaround zu kurz']);
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $nowStr = $now->format('Y-m-d H:i:s');

        $fields = [
            'workaround'              => $workaround,
            'workaround_published_at' => $nowStr,
        ];

        // Automatischer Statuswechsel auf WORKAROUND_FOUND, wenn zuvor in draft/under_investigation
        if (in_array($problem->status, [ProblemStatus::DRAFT, ProblemStatus::UNDER_INVESTIGATION], true)) {
            $fields['status'] = ProblemStatus::WORKAROUND_FOUND->value;
        }

        $this->pdo->beginTransaction();
        try {
            $this->problemRepository->update($problem->id, $fields, $now);

            $broadcastCount = 0;
            if ($dto->notifyIncidents) {
                $linkedIncidents = $this->problemLinkRepository->getLinkedIncidents($problem->id);
                $commentBody = sprintf(
                    "🔧 **Workaround zu Problem %s:**\n%s",
                    $problem->problemNumber,
                    $workaround
                );

                foreach ($linkedIncidents as $link) {
                    if ($this->ticketRepository !== null) {
                        // SA-AUD-M12: Vertrauliche verknüpfte Incidents ohne SC-Berechtigung vor Cross-SC-Kommentarinjektion schützen
                        if (!$this->canBulkResolveLinkedIncident($link->incidentId, $dto->actorUserId, $problem->serviceCenterId)) {
                            continue;
                        }
                        $this->ticketRepository->insertComment(
                            ticketId:   $link->incidentId,
                            authorId:   $dto->actorUserId,
                            body:       $commentBody,
                            isInternal: false,
                            nowUtc:     $now
                        );

                        $this->auditLogRepository->insert(new RecordAuditLogDto(
                            actorUserId: $dto->actorUserId,
                            entityType:  'ticket',
                            entityId:    $link->incidentId,
                            action:      'problem_workaround_broadcasted',
                            oldValues:   null,
                            newValues:   [
                                'problem_id'     => $problem->id,
                                'problem_number' => $problem->problemNumber,
                                'workaround'     => $workaround,
                            ],
                            ipAddress:   $dto->ipAddress,
                            userAgent:   $dto->userAgent,
                        ), $now);

                        $broadcastCount++;
                    }
                }
            }

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'problem',
                entityId:    $problem->id,
                action:      'problem_workaround_published',
                oldValues:   ['workaround' => $problem->workaround],
                newValues:   [
                    'workaround'       => $workaround,
                    'broadcast_count'  => $broadcastCount,
                    'notify_incidents' => $dto->notifyIncidents,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ), $now);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->problemRepository->findById($problem->id)
            ?? throw new NotFoundException("Problem #{$problem->id} nicht gefunden.");
    }

    public function resolveProblem(ResolveProblemDto $dto): Problem
    {
        $problem = $this->problemRepository->findById($dto->problemId);
        if ($problem === null) {
            throw new NotFoundException("Problem-Ticket #{$dto->problemId} nicht gefunden.");
        }

        $this->assertCanLeadProblemCenter($dto->actorUserId, $problem->serviceCenterId);

        $resolution = trim($dto->resolution);
        if ($resolution === '' || strlen($resolution) < 5) {
            throw new ValidationException('Bitte dokumentiere die endgültige Lösung (mindestens 5 Zeichen).', ['resolution' => 'Lösung zu kurz']);
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $nowStr = $now->format('Y-m-d H:i:s');

        $fields = [
            'resolution'  => $resolution,
            'resolved_at' => $nowStr,
            'status'      => ProblemStatus::RESOLVED->value,
        ];

        $this->pdo->beginTransaction();
        try {
            $this->problemRepository->update($problem->id, $fields, $now);

            $closedCount = 0;
            if ($dto->closeLinkedIncidents) {
                $linkedIncidents = $this->problemLinkRepository->getLinkedIncidents($problem->id);
                $resText = sprintf("✅ **Behoben durch Problem %s:**\n%s", $problem->problemNumber, $resolution);

                // SA-M14: Verknüpfte Tickets vor Bulk-Resolve gegen Vertraulichkeit und offene Genehmigungen prüfen
                $eligibleLinks = [];
                foreach ($linkedIncidents as $link) {
                    if ($link->ticketStatus === null || $link->ticketStatus->isTerminal()) {
                        continue;
                    }
                    if (!$this->canBulkResolveLinkedIncident($link->incidentId, $dto->actorUserId, $problem->serviceCenterId)) {
                        continue;
                    }
                    if ($this->hasPendingTicketApprovals($link->incidentId)) {
                        continue;
                    }
                    $eligibleLinks[] = $link;
                }

                $eligibleTicketIds = array_map(static fn($l): int => $l->incidentId, $eligibleLinks);
                if ($eligibleTicketIds !== []) {
                    $this->problemLinkRepository->resolveLinkedIncidents($problem->id, $resText, $now, $eligibleTicketIds);
                }

                foreach ($eligibleLinks as $link) {
                    if ($this->ticketRepository !== null) {
                        $this->ticketRepository->insertComment(
                            ticketId:   $link->incidentId,
                            authorId:   $dto->actorUserId,
                            body:       $resText,
                            isInternal: false,
                            nowUtc:     $now
                        );
                    }

                    $this->auditLogRepository->insert(new RecordAuditLogDto(
                        actorUserId: $dto->actorUserId,
                        entityType:  'ticket',
                        entityId:    $link->incidentId,
                        action:      'ticket_resolved_by_problem',
                        oldValues:   ['status' => $link->ticketStatus->value],
                        newValues:   [
                            'status'         => 'resolved',
                            'problem_id'     => $problem->id,
                            'problem_number' => $problem->problemNumber,
                            'resolution'     => $resolution,
                        ],
                        ipAddress:   $dto->ipAddress,
                        userAgent:   $dto->userAgent,
                    ), $now);

                    $closedCount++;
                }
            }

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'problem',
                entityId:    $problem->id,
                action:      'problem_resolved',
                oldValues:   ['status' => $problem->status->value],
                newValues:   [
                    'status'                 => ProblemStatus::RESOLVED->value,
                    'resolution'             => $resolution,
                    'closed_incidents_count' => $closedCount,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ), $now);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->problemRepository->findById($problem->id)
            ?? throw new NotFoundException("Problem #{$problem->id} nicht gefunden.");
    }

    public function closeProblem(
        int $problemId,
        int $actorUserId,
        ?string $comment = null,
        ?string $ip = null,
        ?string $ua = null
    ): Problem {
        return $this->changeStatus($problemId, ProblemStatus::CLOSED, $actorUserId, $comment, $ip, $ua);
    }

    /**
     * Erzwingt das SC-Lead-Mandat für das Auflösen/Schließen von Problem-Tickets (`problem.close`, F-095).
     */
    private function assertCanLeadProblemCenter(int $actorUserId, int $serviceCenterId): void
    {
        if ($this->scopeService === null) {
            return;
        }
        $uRepo = $this->userRepository ?? new \App\Repositories\UserRepository($this->pdo);
        $actor = $actorUserId > 0 ? $uRepo->findById($actorUserId) : null;
        if ($actor === null || !$actor->isActive || $actor->isAnonymized) {
            throw new \App\Exceptions\AuthorizationException('Zugriff verweigert: Kein aktives Benutzerkonto für diese Problem-Aktion.');
        }
        $perms = $actor->isSystemAdmin() ? [] : $uRepo->findPermissionSlugsByRoleId($actor->roleId);
        $this->scopeService->assertCanLeadCenter(
            userId:             $actor->id,
            roleSlug:           $actor->roleSlug,
            serviceCenterId:    $serviceCenterId,
            requiredPermission: 'problem.close',
            permissions:        $perms,
            isReadOnlyRevisor:  $actor->role->isReadOnly(),
        );
    }

    // =========================================================================
    // 2. VERKNÜPFUNGEN (INCIDENTS, CMDB-ASSETS, KEDB & CHANGES) & ABFRAGEN
    // =========================================================================

    public function linkIncident(
        LinkIncidentDto $dto,
        ?string $ip = null,
        ?string $ua = null,
        bool $inExternalTransaction = false,
    ): void {
        $problem = $this->problemRepository->findById($dto->problemId);
        if ($problem === null) {
            throw new NotFoundException("Problem #{$dto->problemId} nicht gefunden.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $ownTx = !$inExternalTransaction && !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->problemLinkRepository->linkIncident($dto->problemId, $dto->incidentId, $dto->actorUserId, $now);

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'problem',
                entityId:    $dto->problemId,
                action:      'problem_incident_linked',
                oldValues:   null,
                newValues:   ['incident_id' => $dto->incidentId],
                ipAddress:   $ip,
                userAgent:   $ua,
            ), $now);

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'ticket',
                entityId:    $dto->incidentId,
                action:      'ticket_linked_to_problem',
                oldValues:   null,
                newValues:   [
                    'problem_id'     => $problem->id,
                    'problem_number' => $problem->problemNumber,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ), $now);

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function unlinkIncident(UnlinkIncidentDto $dto, ?string $ip = null, ?string $ua = null): void
    {
        $now = $this->clock->now()->setTimezone($this->utc);
        $this->pdo->beginTransaction();
        try {
            $this->problemLinkRepository->unlinkIncident($dto->problemId, $dto->incidentId);

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'problem',
                entityId:    $dto->problemId,
                action:      'problem_incident_unlinked',
                oldValues:   ['incident_id' => $dto->incidentId],
                newValues:   null,
                ipAddress:   $ip,
                userAgent:   $ua,
            ), $now);

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'ticket',
                entityId:    $dto->incidentId,
                action:      'ticket_unlinked_from_problem',
                oldValues:   ['problem_id' => $dto->problemId],
                newValues:   null,
                ipAddress:   $ip,
                userAgent:   $ua,
            ), $now);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function linkAsset(int $problemId, int $ciItemId, int $actorUserId, ?string $ip = null, ?string $ua = null): void
    {
        $problem = $this->problemRepository->findById($problemId);
        if ($problem === null) {
            throw new NotFoundException("Problem #{$problemId} nicht gefunden.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $this->pdo->beginTransaction();
        try {
            $this->problemLinkRepository->linkAsset($problemId, $ciItemId, $now);

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'problem',
                entityId:    $problemId,
                action:      'problem_asset_linked',
                oldValues:   null,
                newValues:   ['ci_item_id' => $ciItemId],
                ipAddress:   $ip,
                userAgent:   $ua,
            ), $now);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function unlinkAsset(int $problemId, int $ciItemId, int $actorUserId, ?string $ip = null, ?string $ua = null): void
    {
        $now = $this->clock->now()->setTimezone($this->utc);
        $this->pdo->beginTransaction();
        try {
            $this->problemLinkRepository->unlinkAsset($problemId, $ciItemId);

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'problem',
                entityId:    $problemId,
                action:      'problem_asset_unlinked',
                oldValues:   ['ci_item_id' => $ciItemId],
                newValues:   null,
                ipAddress:   $ip,
                userAgent:   $ua,
            ), $now);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function publishToKedb(int $problemId, int $actorUserId, ?string $ip = null, ?string $ua = null): int
    {
        $problem = $this->problemRepository->findById($problemId);
        if ($problem === null) {
            throw new NotFoundException("Problem #{$problemId} nicht gefunden.");
        }

        if ($problem->kedbArticleId !== null && $problem->kedbArticleId > 0) {
            return $problem->kedbArticleId;
        }

        $rootCause = trim((string) $problem->rootCause);
        $workaround = trim((string) $problem->workaround);

        if ($rootCause === '' && $workaround === '') {
            throw new ValidationException('Um einen KEDB-Eintrag zu erstellen, muss mindestens eine Grundursache oder ein Workaround im Problem dokumentiert sein.', ['root_cause' => 'Keine Ursache oder Workaround vorhanden']);
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $kedbId = 0;
            if ($this->cmdbService !== null) {
                $dto = new CreateKnownErrorDto(
                    title:            $problem->title,
                    rootCause:        $rootCause !== '' ? $rootCause : 'Siehe Problemdetails ' . $problem->problemNumber,
                    workaround:       $workaround !== '' ? $workaround : 'Kein Workaround dokumentiert.',
                    problemTicketId:  null,
                    status:           $workaround !== '' ? KedbStatus::WORKAROUND_AVAILABLE : KedbStatus::OPEN,
                    createdBy:        $actorUserId,
                );
                $ke = $this->cmdbService->createKnownError($dto);
                $kedbId = $ke->id;
            } elseif ($this->cmdbRepository !== null) {
                $allKe = $this->cmdbRepository->findAllKnownErrors();
                $count = count($allKe) + 1;
                $kedbNumber = sprintf('KEDB-%s-%04d', $now->format('Y'), $count);

                $kedbId = $this->cmdbRepository->insertKnownError(
                    kedbNumber:       $kedbNumber,
                    problemTicketId:  null,
                    title:            $problem->title,
                    rootCause:        $rootCause !== '' ? $rootCause : 'Siehe Problemdetails ' . $problem->problemNumber,
                    workaround:       $workaround !== '' ? $workaround : 'Kein Workaround dokumentiert.',
                    status:           $workaround !== '' ? KedbStatus::WORKAROUND_AVAILABLE : KedbStatus::OPEN,
                    createdBy:        $actorUserId
                );
            }

            $fields = ['kedb_article_id' => $kedbId];
            if ($problem->status === ProblemStatus::DRAFT || $problem->status === ProblemStatus::UNDER_INVESTIGATION || $problem->status === ProblemStatus::WORKAROUND_FOUND) {
                $fields['status'] = ProblemStatus::KNOWN_ERROR->value;
            }

            $this->problemRepository->update($problem->id, $fields, $now);

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'problem',
                entityId:    $problem->id,
                action:      'problem_published_to_kedb',
                oldValues:   ['kedb_article_id' => null],
                newValues:   ['kedb_article_id' => $kedbId],
                ipAddress:   $ip,
                userAgent:   $ua,
            ), $now);

            if ($ownTx) {
                $this->pdo->commit();
            }
            return $kedbId;
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function linkChangeTicket(int $problemId, int $changeTicketId, int $actorUserId, ?string $ip = null, ?string $ua = null): void
    {
        $problem = $this->problemRepository->findById($problemId);
        if ($problem === null) {
            throw new NotFoundException("Problem #{$problemId} nicht gefunden.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $this->pdo->beginTransaction();
        try {
            $this->problemRepository->update($problemId, ['change_id' => $changeTicketId], $now);

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'problem',
                entityId:    $problemId,
                action:      'problem_change_ticket_linked',
                oldValues:   ['change_id' => $problem->changeTicketId],
                newValues:   ['change_id' => $changeTicketId],
                ipAddress:   $ip,
                userAgent:   $ua,
            ), $now);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteProblem(int $problemId, int $actorUserId, ?string $ip = null, ?string $ua = null): void
    {
        $problem = $this->problemRepository->findById($problemId);
        if ($problem === null) {
            throw new NotFoundException("Problem-Ticket #{$problemId} nicht gefunden.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $this->pdo->beginTransaction();
        try {
            $this->problemRepository->delete($problemId);

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'problem',
                entityId:    $problemId,
                action:      'problem_deleted',
                oldValues:   [
                    'problem_number' => $problem->problemNumber,
                    'title'          => $problem->title,
                    'status'         => $problem->status->value,
                ],
                newValues:   null,
                ipAddress:   $ip,
                userAgent:   $ua,
            ), $now);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getProblemById(int $id): ?Problem
    {
        return $this->problemRepository->findById($id);
    }

    public function getProblemByNumber(string $number): ?Problem
    {
        return $this->problemRepository->findByNumber($number);
    }

    public function getLinkedProblemForIncident(int $incidentId): ?Problem
    {
        return $this->problemLinkRepository->getLinkedProblemForIncident($incidentId);
    }

    /**
     * @return list<Problem>
     */
    public function listProblems(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        return $this->problemRepository->findAll($filters, $limit, $offset);
    }

    /**
     * Liefert nicht gelöste Probleme (Status != resolved/closed) für Verknüpfungs-Dropdowns
     * unter Wahrung der vertraulichen Service-Center-Isolation (`allowedServiceCenterIds`).
     *
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<Problem>
     */
    public function listOpenProblemsForLinking(
        ?int $preferredServiceCenterId = null,
        ?array $allowedServiceCenterIds = null,
        int $limit = 200,
    ): array {
        return $this->problemRepository->findOpenProblemsForLinking(
            preferredServiceCenterId: $preferredServiceCenterId,
            allowedServiceCenterIds:  $allowedServiceCenterIds,
            limit:                    $limit,
        );
    }

    public function countProblems(array $filters = []): int
    {
        return $this->problemRepository->count($filters);
    }

    /**
     * @return array<string, int>
     */
    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return array<string, int>
     */
    public function getStatusCounts(?array $allowedServiceCenterIds = null): array
    {
        return $this->problemRepository->getStatusCounts($allowedServiceCenterIds);
    }

    private function canBulkResolveLinkedIncident(int $ticketId, int $actorUserId, int $problemServiceCenterId): bool
    {
        if ($this->ticketRepository === null) {
            return true;
        }
        try {
            $ticket = $this->ticketRepository->findById($ticketId);
            if ($ticket === null || $ticket->serviceCenterId === null || $ticket->serviceCenterId <= 0 || $ticket->serviceCenterId === $problemServiceCenterId) {
                return true;
            }
            $scRepo = new \App\Repositories\ServiceCenterRepository($this->pdo);
            $center = $scRepo->findById($ticket->serviceCenterId);
            if ($center === null || !$center->isConfidential) {
                return true;
            }
            if ($this->userRepository !== null && $actorUserId > 0) {
                $actor = $this->userRepository->findById($actorUserId);
                if ($actor !== null && $actor->isActive) {
                    if ($actor->isSystemAdmin()) {
                        return true;
                    }
                    $perms = $this->userRepository->findPermissionSlugsByRoleId($actor->roleId);
                    if (in_array('service_center.view_all', $perms, true)) {
                        return true;
                    }
                }
            }
            return $actorUserId > 0 && $scRepo->isUserAssignedToCenter($ticket->serviceCenterId, $actorUserId);
        } catch (Throwable) {
            return !DatabaseConnection::isRealConnection($this->pdo);
        }
    }

    private function hasPendingTicketApprovals(int $ticketId): bool
    {
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `ticket_approvals` WHERE `ticket_id` = :tid AND `status` = 'pending'");
            if ($stmt === false) {
                return DatabaseConnection::isRealConnection($this->pdo);
            }
            $stmt->execute([':tid' => $ticketId]);
            return (int) $stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return DatabaseConnection::isRealConnection($this->pdo);
        }
    }
}
