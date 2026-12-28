<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\SystemClock;
use App\DTOs\LinkBroadcastTicketDto;
use App\DTOs\MajorIncident\AddTimelineEntryDto;
use App\DTOs\MajorIncident\AssignResponderDto;
use App\DTOs\MajorIncident\BroadcastStatusUpdateDto;
use App\DTOs\MajorIncident\CloseMajorIncidentDto;
use App\DTOs\MajorIncident\DeclareMajorIncidentDto;
use App\DTOs\MajorIncident\UpdateMajorIncidentStatusDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveBroadcastDto;
use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use App\Enums\Impact;
use App\Enums\MajorIncidentEventType;
use App\Enums\MajorIncidentStatus;
use App\Enums\MIMResponderRole;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\Urgency;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\MajorIncident;
use App\Models\MajorIncidentResponder;
use App\Models\MajorIncidentTimelineEntry;
use App\Repositories\AuditLogRepository;
use App\Repositories\MajorIncidentRepository;
use App\Repositories\MajorIncidentTimelineRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für das Major Incident Management (MIM), den Live-War-Room und Stakeholder-Broadcasts (F-028).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Steuert die Ausrufung von Großstörungen, das Swarm-Team (inkl. Schutz vor Entfernung des Incident Commanders),
 *   die chronologische War-Room-Timeline und das Post-Incident Review (PIR).
 * - Externe Synchronisationen (Status-Page-Broadcasts, Webhooks) erfolgen resilient außerhalb der DB-Transaktion,
 *   damit Drittsystem-Störungen niemals die operative Krisenbewältigung blockieren.
 */
class MajorIncidentService
{
    private PDO $pdo;
    private MajorIncidentRepository $majorIncidentRepository;
    private MajorIncidentTimelineRepository $timelineRepository;
    private AuditLogRepository $auditLogRepository;
    private TicketRepository $ticketRepository;
    private ?ServiceCenterRepository $serviceCenterRepository;
    private ?StatusPageService $statusPageService;
    private ?WebhookQueueService $webhookQueueService;
    private ?ServiceCenterScopeService $scopeService;
    private ?\App\Repositories\UserRepository $userRepository;
    private ClockInterface $clock;
    private DateTimeZone $utc;

    public function __construct(
        ?PDO $pdo = null,
        ?MajorIncidentRepository $majorIncidentRepository = null,
        ?MajorIncidentTimelineRepository $timelineRepository = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?TicketRepository $ticketRepository = null,
        ?StatusPageService $statusPageService = null,
        ?WebhookQueueService $webhookQueueService = null,
        ?ClockInterface $clock = null,
        ?ServiceCenterRepository $serviceCenterRepository = null,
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
        $this->pdo                     = $resolvedPdo ?? new PDO('sqlite::memory:');
        $this->majorIncidentRepository = $majorIncidentRepository ?? new MajorIncidentRepository($this->pdo);
        $this->timelineRepository      = $timelineRepository ?? new MajorIncidentTimelineRepository($this->pdo);
        $this->auditLogRepository      = $auditLogRepository ?? new AuditLogRepository($this->pdo);
        $this->ticketRepository        = $ticketRepository ?? new TicketRepository($this->pdo);
        $this->serviceCenterRepository = $serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
        $this->statusPageService       = $statusPageService;
        $this->webhookQueueService     = $webhookQueueService;
        $this->scopeService            = $scopeService;
        $this->userRepository          = $userRepository;
        $this->clock                   = $clock ?? new SystemClock();
        $this->utc                     = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. ABFRAGEN, KENNZAHLEN (MTTR) & SWARM-MITGLIEDSCHAFT
    // =========================================================================

    public function getMajorIncident(int $id): ?MajorIncident
    {
        return $this->majorIncidentRepository->findById($id);
    }

    public function findByTicketId(int $ticketId): ?MajorIncident
    {
        return $this->majorIncidentRepository->findByTicketId($ticketId);
    }

    /**
     * @return list<MajorIncident>
     */
    public function listMajorIncidents(?string $status = null, int $limit = 25, int $offset = 0): array
    {
        return $this->majorIncidentRepository->findAll($status, $limit, $offset);
    }

    public function countMajorIncidents(?string $status = null): int
    {
        return $this->majorIncidentRepository->countAll($status);
    }

    /**
     * @return list<MajorIncident>
     */
    public function getActiveIncidents(): array
    {
        return $this->majorIncidentRepository->findActiveIncidents();
    }

    /**
     * @return array<string, int>
     */
    public function getStatusCounts(): array
    {
        return $this->majorIncidentRepository->getStatusCounts();
    }

    public function getAverageMttrMinutes(): ?float
    {
        return $this->majorIncidentRepository->getAverageMttrMinutes();
    }

    /**
     * @return list<MajorIncidentTimelineEntry>
     */
    public function getTimeline(int $majorIncidentId, bool $pinnedOnly = false, string $sort = 'pinned_first'): array
    {
        return $this->timelineRepository->findByIncidentId($majorIncidentId, $pinnedOnly, $sort);
    }

    /**
     * @return list<MajorIncidentResponder>
     */
    public function getResponders(int $majorIncidentId): array
    {
        return $this->majorIncidentRepository->findResponders($majorIncidentId);
    }

    public function isUserResponderInIncident(int $majorIncidentId, int $userId): bool
    {
        return $this->majorIncidentRepository->findResponder($majorIncidentId, $userId) !== null;
    }

    public function isUserResponderInAnyMajorIncident(int $userId): bool
    {
        return $this->majorIncidentRepository->isUserResponderInAnyMajorIncident($userId);
    }

    // =========================================================================
    // 2. DEKLARATION, WAR-ROOM-TIMELINE & STAKEHOLDER-BROADCASTS
    // =========================================================================

    public function declareMajorIncident(
        DeclareMajorIncidentDto $dto,
        int $actorUserId,
        ?string $ip = null,
        ?string $ua = null,
        bool $inExternalTransaction = false,
    ): MajorIncident {
        $impact = trim($dto->businessImpact);
        $impactLen = function_exists('mb_strlen') ? mb_strlen($impact) : strlen($impact);
        if ($impactLen < 5) {
            throw new ValidationException('Die Beschreibung der geschäftlichen Auswirkung (Business Impact) muss mindestens 5 Zeichen enthalten.');
        }

        $safeBridgeUrl = \App\Core\UrlSafetyValidator::assertSafeHttpUrl($dto->bridgeUrl, 'Konferenz-Bridge-URL');

        $ticket = $this->ticketRepository->findById($dto->ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Das Ticket #{$dto->ticketId} wurde nicht gefunden.");
        }

        $this->assertCanLeadMajorIncidentCenter($actorUserId, $ticket->serviceCenterId, 'major_incident.declare');

        $existing = $this->majorIncidentRepository->findByTicketId($dto->ticketId);
        if ($existing !== null) {
            throw new ValidationException("Das Ticket {$ticket->ticketNumber} ist bereits als Major Incident #{$existing->id} deklariert.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $nextDue = ($dto->nextBroadcastMinutes !== null && $dto->nextBroadcastMinutes > 0)
            ? $now->modify("+{$dto->nextBroadcastMinutes} minutes")
            : null;

        $ownTx = !$inExternalTransaction && !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }
        try {
            // Optionales Hochstufen des Basis-Tickets auf P1 Critical
            if ($dto->autoSetP1) {
                try {
                    $this->ticketRepository->updatePriorityAndSlaWithOptimisticLock(
                        ticketId: $ticket->id,
                        impact: Impact::CRITICAL,
                        urgency: Urgency::CRITICAL,
                        priority: Priority::P1_CRITICAL,
                        slaProfileId: $ticket->slaProfileId,
                        firstResponseDueAtUtc: $ticket->firstResponseDueAt,
                        resolutionDueAtUtc: $ticket->resolutionDueAt,
                        expectedVersion: $ticket->version,
                        nowUtc: $now,
                        isSlaExempt: false,
                    );
                } catch (Throwable) {
                    // Fallback falls Lock oder keine Änderung
                }
            }

            // Major Incident Record anlegen
            $miId = $this->majorIncidentRepository->insert(
                ticketId: $ticket->id,
                commanderUserId: $dto->commanderUserId,
                businessImpact: $impact,
                bridgeUrl: $safeBridgeUrl,
                nextBroadcastDueAt: $nextDue,
                now: $now
            );

            // Commander als Swarm Responder registrieren
            $this->majorIncidentRepository->addResponder(
                majorIncidentId: $miId,
                userId: $dto->commanderUserId,
                role: MIMResponderRole::COMMANDER,
                now: $now
            );

            // Initialen Timeline-Eintrag erfassen
            $commanderName = $this->getUserFullName($dto->commanderUserId);
            $initialMsg = $dto->initialMessage
                ? trim($dto->initialMessage)
                : "🚨 Großstörung (Major Incident) ausgerufen. Operative Leitung: {$commanderName}. Auswirkung: {$impact}";

            $this->timelineRepository->insertEntry(
                majorIncidentId: $miId,
                userId: $actorUserId,
                eventType: MajorIncidentEventType::STATUS_UPDATE,
                message: $initialMsg,
                isPinned: true,
                now: $now
            );

            // Internen Kommentar im Basis-Ticket hinterlegen
            $commentMsg = "🚨 Dieses Ticket wurde zum MAJOR INCIDENT deklariert. Ein Live-War-Room wurde eröffnet.";
            if ($safeBridgeUrl !== null) {
                $commentMsg .= "\nKonferenz-Bridge: " . $safeBridgeUrl;
            }
            $this->ticketRepository->insertComment($ticket->id, $actorUserId, $commentMsg, true, $now);

            // Revisionssicheres Audit-Log
            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'major_incident',
                entityId:    $miId,
                action:      'major_incident_declared',
                oldValues:   null,
                newValues:   [
                    'ticket_id'          => $ticket->id,
                    'ticket_number'      => $ticket->ticketNumber,
                    'commander_user_id'  => $dto->commanderUserId,
                    'business_impact'    => $impact,
                    'bridge_url'         => $safeBridgeUrl,
                    'next_broadcast_due' => $nextDue?->format('Y-m-d H:i:s'),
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

        $majorIncident = $this->majorIncidentRepository->findById($miId)
            ?? throw new NotFoundException("Major Incident #{$miId} konnte nach der Erstellung nicht gefunden werden.");

        // Externe Benachrichtigungen strikt erst nach erfolgreichem Commit ausführen
        if ($ownTx) {
            $this->dispatchPostDeclareSideEffects($majorIncident, $ticket, $dto, $actorUserId, $now);
        }

        return $majorIncident;
    }

    /**
     * Führt externe Side-Effects nach erfolgreichem Commit einer Major-Incident-Deklaration aus
     * (Status-Page-Sync nur für nicht-vertrauliche Center sowie Webhook-Queueing).
     */
    public function dispatchPostDeclareSideEffects(
        MajorIncident $majorIncident,
        \App\Models\Ticket $ticket,
        DeclareMajorIncidentDto $dto,
        int $actorUserId,
        DateTimeImmutable $now,
    ): void {
        $impact = trim($dto->businessImpact);
        $isConfidential = $this->isTicketInConfidentialCenter($ticket->serviceCenterId);
        if ($dto->syncStatusPage && !$isConfidential && $this->statusPageService !== null) {
            try {
                $broadcast = $this->statusPageService->createBroadcast(new SaveBroadcastDto(
                    id: null,
                    serviceId: null,
                    title: 'Großstörung: ' . $ticket->title,
                    message: $impact,
                    severity: BroadcastSeverity::CRITICAL,
                    status: BroadcastStatus::INVESTIGATING,
                    startTime: $now,
                    endTime: null,
                    pauseSla: false,
                    showBannerInPortal: true,
                    userId: $actorUserId,
                ), $actorUserId);

                $this->statusPageService->linkTicket(new LinkBroadcastTicketDto(
                    broadcastId: $broadcast->id,
                    ticketId:    $ticket->id,
                    userId:      $actorUserId,
                ));
            } catch (Throwable) {
                // Status-Page Ausfall blockiert den MIM-Prozess nicht
            }
        }

        if ($dto->broadcastWebhook && $this->webhookQueueService !== null) {
            try {
                $this->webhookQueueService->enqueueEvent('major_incident.declared', [
                    'major_incident_id' => $majorIncident->id,
                    'ticket_id'         => $ticket->id,
                    'ticket_number'     => $ticket->ticketNumber,
                    'title'             => $ticket->title,
                    'commander_user_id' => $dto->commanderUserId,
                    'business_impact'   => $impact,
                    'bridge_url'        => $dto->bridgeUrl,
                    'started_at'        => $now->format('Y-m-d H:i:s'),
                ], $ticket->serviceCenterId);
            } catch (Throwable) {
                // Webhook-Fehler tolerieren
            }
        }
    }

    public function addTimelineEntry(
        AddTimelineEntryDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): MajorIncidentTimelineEntry {
        $mi = $this->majorIncidentRepository->findById($dto->majorIncidentId);
        if ($mi === null) {
            throw new NotFoundException("Major Incident #{$dto->majorIncidentId} nicht gefunden.");
        }

        $this->assertCanLeadMajorIncidentByTicketId($dto->userId, $mi->ticketId, 'major_incident.broadcast');

        $msg = trim($dto->message);
        if ($msg === '') {
            throw new ValidationException('Die Nachricht des Timeline-Eintrags darf nicht leer sein.');
        }

        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $entryId = $this->timelineRepository->insertEntry(
                majorIncidentId: $dto->majorIncidentId,
                userId: $dto->userId,
                eventType: $dto->eventType,
                message: $msg,
                isPinned: $dto->isPinned,
                now: $now
            );

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'major_incident',
                entityId:    $dto->majorIncidentId,
                action:      'timeline_entry_added',
                oldValues:   null,
                newValues:   [
                    'entry_id'   => $entryId,
                    'event_type' => $dto->eventType->value,
                    'is_pinned'  => $dto->isPinned,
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

        return $this->timelineRepository->findEntryById($entryId)
            ?? throw new NotFoundException("Timeline-Eintrag #{$entryId} nicht gefunden.");
    }

    public function togglePinEntry(
        int $majorIncidentId,
        int $entryId,
        bool $isPinned,
        int $actorUserId,
        ?string $ip = null,
        ?string $ua = null
    ): void {
        $mi = $this->majorIncidentRepository->findById($majorIncidentId);
        if ($mi === null) {
            throw new NotFoundException("Major Incident #{$majorIncidentId} nicht gefunden.");
        }

        // SA-M14: SC-Lead-Mandat auch beim Anpinnen/Entpinnen von War-Room-Einträgen erzwingen
        $this->assertCanLeadMajorIncidentByTicketId($actorUserId, $mi->ticketId, 'major_incident.update');

        $entry = $this->timelineRepository->findEntryById($entryId);
        if ($entry === null || $entry->majorIncidentId !== $majorIncidentId) {
            throw new NotFoundException("Timeline-Eintrag #{$entryId} nicht gefunden.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $this->timelineRepository->togglePin($entryId, $isPinned);

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'major_incident',
                entityId:    $majorIncidentId,
                action:      'timeline_entry_pin_toggled',
                oldValues:   ['entry_id' => $entryId, 'is_pinned' => $entry->isPinned],
                newValues:   ['entry_id' => $entryId, 'is_pinned' => $isPinned],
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

    public function broadcastStatus(
        BroadcastStatusUpdateDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): MajorIncidentTimelineEntry {
        $mi = $this->majorIncidentRepository->findById($dto->majorIncidentId);
        if ($mi === null) {
            throw new NotFoundException("Major Incident #{$dto->majorIncidentId} nicht gefunden.");
        }

        $this->assertCanLeadMajorIncidentByTicketId($dto->userId, $mi->ticketId, 'major_incident.broadcast');

        $msg = trim($dto->message);
        if ($msg === '') {
            throw new ValidationException('Die Broadcast-Nachricht darf nicht leer sein.');
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $nextDue = ($dto->nextBroadcastMinutes !== null && $dto->nextBroadcastMinutes > 0)
            ? $now->modify("+{$dto->nextBroadcastMinutes} minutes")
            : null;

        $this->pdo->beginTransaction();
        try {
            // Nächsten Fälligkeitstermin anpassen
            $this->majorIncidentRepository->updateNextBroadcastDue($dto->majorIncidentId, $nextDue, $now);

            // Optionaler Statuswechsel
            if ($dto->statusUpdate !== null && $dto->statusUpdate !== $mi->currentStatus) {
                $mitigatedAt = ($dto->statusUpdate === MajorIncidentStatus::MITIGATED && $mi->mitigatedAt === null) ? $now : $mi->mitigatedAt;
                $resolvedAt = ($dto->statusUpdate === MajorIncidentStatus::RESOLVED && $mi->resolvedAt === null) ? $now : $mi->resolvedAt;
                $this->majorIncidentRepository->updateStatus($dto->majorIncidentId, $dto->statusUpdate, $mitigatedAt, $resolvedAt, $nextDue, $now);
            }

            // Timeline-Eintrag für den Broadcast erstellen
            $entryId = $this->timelineRepository->insertEntry(
                majorIncidentId: $dto->majorIncidentId,
                userId: $dto->userId,
                eventType: MajorIncidentEventType::BROADCAST_SENT,
                message: "📢 [Stakeholder-Broadcast] " . $msg,
                isPinned: true,
                now: $now
            );

            // Auch als öffentlichen Ticket-Kommentar erfassen
            $this->ticketRepository->insertComment(
                $mi->ticketId,
                $dto->userId,
                "📢 Stakeholder-Broadcast:\n" . $msg,
                false,
                $now
            );

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'major_incident',
                entityId:    $dto->majorIncidentId,
                action:      'stakeholder_broadcast_sent',
                oldValues:   ['next_broadcast_due' => $mi->nextBroadcastDueAt?->format('Y-m-d H:i:s')],
                newValues:   [
                    'message'            => $msg,
                    'status_update'      => $dto->statusUpdate?->value,
                    'next_broadcast_due' => $nextDue?->format('Y-m-d H:i:s'),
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

        // Status-Page Broadcast synchronisieren (vertrauliche Center niemals öffentlich publizieren)
        $baseTicket = $this->ticketRepository->findById($mi->ticketId);
        $isConfidential = $baseTicket !== null && $this->isTicketInConfidentialCenter($baseTicket->serviceCenterId);
        if ($dto->syncStatusPage && !$isConfidential && $this->statusPageService !== null) {
            try {
                $statusPageStatus = match ($dto->statusUpdate ?? $mi->currentStatus) {
                    MajorIncidentStatus::ACTIVE     => BroadcastStatus::INVESTIGATING,
                    MajorIncidentStatus::MONITORING => BroadcastStatus::MONITORING,
                    MajorIncidentStatus::MITIGATED  => BroadcastStatus::IDENTIFIED,
                    MajorIncidentStatus::RESOLVED,
                    MajorIncidentStatus::CLOSED     => BroadcastStatus::RESOLVED,
                };

                $broadcast = $this->statusPageService->createBroadcast(new SaveBroadcastDto(
                    id: null,
                    serviceId: null,
                    title: 'Update Großstörung: ' . ($mi->ticketTitle ?? 'Störung'),
                    message: $msg,
                    severity: ($statusPageStatus === BroadcastStatus::RESOLVED) ? BroadcastSeverity::INFO : BroadcastSeverity::CRITICAL,
                    status: $statusPageStatus,
                    startTime: $now,
                    endTime: ($statusPageStatus === BroadcastStatus::RESOLVED) ? $now : null,
                    pauseSla: false,
                    showBannerInPortal: ($statusPageStatus !== BroadcastStatus::RESOLVED),
                    userId: $dto->userId,
                ), $dto->userId);

                $this->statusPageService->linkTicket(new LinkBroadcastTicketDto(
                    broadcastId: $broadcast->id,
                    ticketId:    $mi->ticketId,
                    userId:      $dto->userId,
                ));
            } catch (Throwable) {
                // Resilient
            }
        }

        // Webhook Alarm (strikt mit Service-Center-Kontext des Major-Incident-Tickets, SA-H10)
        if ($dto->broadcastWebhook && $this->webhookQueueService !== null) {
            try {
                $ticketForWebhook = $this->ticketRepository->findById($mi->ticketId);
                $this->webhookQueueService->enqueueEvent('major_incident.broadcast', [
                    'major_incident_id' => $dto->majorIncidentId,
                    'ticket_id'         => $mi->ticketId,
                    'ticket_number'     => $mi->ticketNumber,
                    'status'            => ($dto->statusUpdate ?? $mi->currentStatus)->value,
                    'message'           => $msg,
                    'broadcast_at'      => $now->format('Y-m-d H:i:s'),
                    'next_broadcast_at' => $nextDue?->format('Y-m-d H:i:s'),
                ], $ticketForWebhook?->serviceCenterId);
            } catch (Throwable) {
                // Resilient
            }
        }

        return $this->timelineRepository->findEntryById($entryId)
            ?? throw new NotFoundException("Timeline-Eintrag #{$entryId} nicht gefunden.");
    }

    // =========================================================================
    // 3. STATUSWECHSEL, SWARM-TEAM-STEUERUNG & ABSCHLUSS (PIR)
    // =========================================================================

    public function updateStatus(
        UpdateMajorIncidentStatusDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): MajorIncident {
        $mi = $this->majorIncidentRepository->findById($dto->majorIncidentId);
        if ($mi === null) {
            throw new NotFoundException("Major Incident #{$dto->majorIncidentId} nicht gefunden.");
        }

        $this->assertCanLeadMajorIncidentByTicketId($dto->userId, $mi->ticketId, 'major_incident.manage');

        if ($mi->currentStatus === $dto->newStatus) {
            return $mi;
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $mitigatedAt = ($dto->newStatus === MajorIncidentStatus::MITIGATED && $mi->mitigatedAt === null) ? $now : $mi->mitigatedAt;
        $resolvedAt = ($dto->newStatus === MajorIncidentStatus::RESOLVED && $mi->resolvedAt === null) ? $now : $mi->resolvedAt;

        $this->pdo->beginTransaction();
        try {
            $this->majorIncidentRepository->updateStatus(
                id: $dto->majorIncidentId,
                status: $dto->newStatus,
                mitigatedAt: $mitigatedAt,
                resolvedAt: $resolvedAt,
                nextBroadcastDue: $dto->newStatus->isTerminal() ? null : $mi->nextBroadcastDueAt,
                now: $now
            );

            $noteStr = $dto->note ? ': ' . trim($dto->note) : '';
            $this->timelineRepository->insertEntry(
                majorIncidentId: $dto->majorIncidentId,
                userId: $dto->userId,
                eventType: MajorIncidentEventType::STATUS_UPDATE,
                message: "🔄 Status geändert auf: " . $dto->newStatus->label() . $noteStr,
                isPinned: true,
                now: $now
            );

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'major_incident',
                entityId:    $dto->majorIncidentId,
                action:      'major_incident_status_changed',
                oldValues:   ['status' => $mi->currentStatus->value],
                newValues:   [
                    'status'       => $dto->newStatus->value,
                    'note'         => $dto->note,
                    'mitigated_at' => $mitigatedAt?->format('Y-m-d H:i:s'),
                    'resolved_at'  => $resolvedAt?->format('Y-m-d H:i:s'),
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

        if (in_array($dto->newStatus, [MajorIncidentStatus::RESOLVED, MajorIncidentStatus::CLOSED], true) && $this->statusPageService !== null) {
            try {
                $this->statusPageService->resolveBroadcastsForTicket($mi->ticketId, $dto->userId);
            } catch (Throwable) {
                // Resilient
            }
        }

        if ($this->webhookQueueService !== null) {
            try {
                $ticketForWebhook = $this->ticketRepository->findById($mi->ticketId);
                $this->webhookQueueService->enqueueEvent('major_incident.status_changed', [
                    'major_incident_id' => $dto->majorIncidentId,
                    'ticket_id'         => $mi->ticketId,
                    'ticket_number'     => $mi->ticketNumber,
                    'old_status'        => $mi->currentStatus->value,
                    'new_status'        => $dto->newStatus->value,
                    'changed_at'        => $now->format('Y-m-d H:i:s'),
                ], $ticketForWebhook?->serviceCenterId);
            } catch (Throwable) {
                // Resilient
            }
        }

        return $this->majorIncidentRepository->findById($dto->majorIncidentId)
            ?? throw new NotFoundException("Major Incident #{$dto->majorIncidentId} nicht gefunden.");
    }

    public function addResponder(
        AssignResponderDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): MajorIncidentResponder {
        $mi = $this->majorIncidentRepository->findById($dto->majorIncidentId);
        if ($mi === null) {
            throw new NotFoundException("Major Incident #{$dto->majorIncidentId} nicht gefunden.");
        }

        $this->assertCanLeadMajorIncidentByTicketId($dto->assignedByUserId, $mi->ticketId, 'major_incident.manage');

        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $this->majorIncidentRepository->addResponder(
                majorIncidentId: $dto->majorIncidentId,
                userId: $dto->userId,
                role: $dto->role,
                now: $now
            );

            $userName = $this->getUserFullName($dto->userId);
            $this->timelineRepository->insertEntry(
                majorIncidentId: $dto->majorIncidentId,
                userId: $dto->assignedByUserId,
                eventType: MajorIncidentEventType::ACTION_TAKEN,
                message: "👥 Swarm-Mitglied {$userName} als {$dto->role->label()} zugewiesen.",
                isPinned: false,
                now: $now
            );

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->assignedByUserId,
                entityType:  'major_incident',
                entityId:    $dto->majorIncidentId,
                action:      'responder_assigned',
                oldValues:   null,
                newValues:   [
                    'assigned_user_id' => $dto->userId,
                    'role'             => $dto->role->value,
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

        return $this->majorIncidentRepository->findResponder($dto->majorIncidentId, $dto->userId)
            ?? throw new NotFoundException("Responder für User #{$dto->userId} nicht gefunden.");
    }

    public function removeResponder(
        int $majorIncidentId,
        int $userId,
        int $actorUserId,
        ?string $ip = null,
        ?string $ua = null
    ): void {
        $mi = $this->majorIncidentRepository->findById($majorIncidentId);
        if ($mi === null) {
            throw new NotFoundException("Major Incident #{$majorIncidentId} nicht gefunden.");
        }

        $this->assertCanLeadMajorIncidentByTicketId($actorUserId, $mi->ticketId, 'major_incident.manage');

        if ($userId === $mi->commanderUserId) {
            throw new ValidationException("Der Incident Commander kann nicht aus dem Swarm-Team entfernt werden.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $this->majorIncidentRepository->removeResponder($majorIncidentId, $userId);

            $userName = $this->getUserFullName($userId);
            $this->timelineRepository->insertEntry(
                majorIncidentId: $majorIncidentId,
                userId: $actorUserId,
                eventType: MajorIncidentEventType::ACTION_TAKEN,
                message: "👥 Swarm-Mitglied {$userName} aus dem Team entlassen.",
                isPinned: false,
                now: $now
            );

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'major_incident',
                entityId:    $majorIncidentId,
                action:      'responder_removed',
                oldValues:   ['removed_user_id' => $userId],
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

    public function closeMajorIncident(
        CloseMajorIncidentDto $dto,
        ?string $ip = null,
        ?string $ua = null
    ): MajorIncident {
        $mi = $this->majorIncidentRepository->findById($dto->majorIncidentId);
        if ($mi === null) {
            throw new NotFoundException("Major Incident #{$dto->majorIncidentId} nicht gefunden.");
        }

        $this->assertCanLeadMajorIncidentByTicketId($dto->userId, $mi->ticketId, 'major_incident.close');

        $pir = trim($dto->pirSummary);
        $pirLen = function_exists('mb_strlen') ? mb_strlen($pir) : strlen($pir);
        if ($pirLen < 10) {
            throw new ValidationException("Die Post-Incident Review Zusammenfassung muss mindestens 10 Zeichen lang sein.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $resolvedAt = $mi->resolvedAt ?? $now;

        $this->pdo->beginTransaction();
        try {
            $this->majorIncidentRepository->updatePir($dto->majorIncidentId, $pir, $now);
            $this->majorIncidentRepository->updateStatus(
                id: $dto->majorIncidentId,
                status: MajorIncidentStatus::CLOSED,
                mitigatedAt: $mi->mitigatedAt ?? $now,
                resolvedAt: $resolvedAt,
                nextBroadcastDue: null,
                now: $now
            );

            $this->timelineRepository->insertEntry(
                majorIncidentId: $dto->majorIncidentId,
                userId: $dto->userId,
                eventType: MajorIncidentEventType::DECISION,
                message: "🏁 Major Incident offiziell geschlossen und PIR freigegeben.",
                isPinned: true,
                now: $now
            );

            // Optional Basis-Ticket schließen
            if ($dto->closeBasisTicket) {
                try {
                    $ticket = $this->ticketRepository->findById($mi->ticketId);
                    if ($ticket !== null && $ticket->status !== TicketStatus::CLOSED && $ticket->status !== TicketStatus::RESOLVED) {
                        $this->ticketRepository->updateStatusWithOptimisticLock(
                            ticketId: $ticket->id,
                            newStatus: TicketStatus::RESOLVED,
                            resolutionSummary: 'Gelöst im Rahmen des Major Incident #' . $dto->majorIncidentId . ': ' . $pir,
                            resolvedAtUtc: $resolvedAt,
                            closedAtUtc: null,
                            expectedVersion: $ticket->version,
                            nowUtc: $now
                        );
                    }
                } catch (Throwable) {
                    // Tolerant
                }
            }

            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'major_incident',
                entityId:    $dto->majorIncidentId,
                action:      'major_incident_closed',
                oldValues:   ['status' => $mi->currentStatus->value],
                newValues:   [
                    'status'             => MajorIncidentStatus::CLOSED->value,
                    'pir_summary'        => $pir,
                    'close_basis_ticket' => $dto->closeBasisTicket,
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

        if ($this->statusPageService !== null) {
            try {
                $this->statusPageService->resolveBroadcastsForTicket($mi->ticketId, $dto->userId);
            } catch (Throwable) {
                // Resilient
            }
        }

        if ($this->webhookQueueService !== null) {
            try {
                $ticketForWebhook = $this->ticketRepository->findById($mi->ticketId);
                $this->webhookQueueService->enqueueEvent('major_incident.closed', [
                    'major_incident_id' => $dto->majorIncidentId,
                    'ticket_id'         => $mi->ticketId,
                    'ticket_number'     => $mi->ticketNumber,
                    'closed_at'         => $now->format('Y-m-d H:i:s'),
                    'mttr_minutes'      => $mi->getMttrMinutes() ?? 0,
                ], $ticketForWebhook?->serviceCenterId);
            } catch (Throwable) {
                // Resilient
            }
        }

        return $this->majorIncidentRepository->findById($dto->majorIncidentId)
            ?? throw new NotFoundException("Major Incident #{$dto->majorIncidentId} nicht gefunden.");
    }

    private function isTicketInConfidentialCenter(int $serviceCenterId): bool
    {
        if ($serviceCenterId <= 0 || $this->serviceCenterRepository === null) {
            return false;
        }
        try {
            $center = $this->serviceCenterRepository->findById($serviceCenterId);
            return $center !== null && $center->isConfidential;
        } catch (Throwable) {
            // Fail-Closed bei fehlgeschlagener Vertraulichkeitsprüfung (SA-H10)
            return true;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function generatePirReport(int $majorIncidentId): array
    {
        $mi = $this->majorIncidentRepository->findById($majorIncidentId);
        if ($mi === null) {
            throw new NotFoundException("Major Incident #{$majorIncidentId} nicht gefunden.");
        }

        $ticket = $this->ticketRepository->findById($mi->ticketId);
        $timeline = $this->timelineRepository->findByIncidentId($majorIncidentId);
        $pinnedEntries = array_filter($timeline, static fn(MajorIncidentTimelineEntry $e) => $e->isPinned);
        $responders = $this->majorIncidentRepository->findResponders($majorIncidentId);

        return [
            'majorIncident'  => $mi,
            'ticket'         => $ticket,
            'timeline'       => array_reverse($timeline), // chronologisch von alt nach neu
            'pinnedEntries'  => array_values($pinnedEntries),
            'responders'     => $responders,
            'durationMinutes'=> $mi->getDurationMinutes(),
            'mttrMinutes'    => $mi->getMttrMinutes(),
            'mitigationMins' => $mi->getMitigationMinutes(),
        ];
    }

    private function getUserFullName(int $userId): string
    {
        try {
            $stmt = $this->pdo->prepare("SELECT CONCAT(first_name, ' ', last_name) AS full_name FROM users WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $userId]);
            $name = (string) $stmt->fetchColumn();
            $name = trim($name);
            return $name !== '' ? $name : "User #{$userId}";
        } catch (Throwable) {
            return "User #{$userId}";
        }
    }

    /**
     * Erzwingt das SC-Lead-Mandat für Major-Incident-Führungsaktionen (F-095).
     */
    private function assertCanLeadMajorIncidentByTicketId(int $actorUserId, int $ticketId, string $permission): void
    {
        if ($this->scopeService === null) {
            return;
        }
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            return;
        }
        $this->assertCanLeadMajorIncidentCenter($actorUserId, $ticket->serviceCenterId, $permission);
    }

    private function assertCanLeadMajorIncidentCenter(int $actorUserId, int $serviceCenterId, string $permission): void
    {
        if ($this->scopeService === null) {
            return;
        }
        $uRepo = $this->userRepository ?? new \App\Repositories\UserRepository($this->pdo);
        $actor = $actorUserId > 0 ? $uRepo->findById($actorUserId) : null;
        if ($actor === null || !$actor->isActive || $actor->isAnonymized) {
            throw new \App\Exceptions\AuthorizationException('Zugriff verweigert: Kein aktives Benutzerkonto für diese Major-Incident-Aktion.');
        }
        $perms = $actor->isSystemAdmin() ? [] : $uRepo->findPermissionSlugsByRoleId($actor->roleId);
        $this->scopeService->assertCanLeadCenter(
            userId:             $actor->id,
            roleSlug:           $actor->roleSlug,
            serviceCenterId:    $serviceCenterId,
            requiredPermission: $permission,
            permissions:        $perms,
            isReadOnlyRevisor:  $actor->role->isReadOnly(),
        );
    }
}
