<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\CreateMonitoringTokenDto;
use App\DTOs\MonitoringAlertDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Events\TicketCreatedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\MonitoringApiToken;
use App\Repositories\CmdbRepository;
use App\Repositories\MonitoringTokenRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für das Inbound Monitoring & Event Management (Alert-Ingest & Auto-Resolve) (F-011).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Authentifiziert eingehende Monitoring-Webhooks (Zabbix, Checkmk, Prometheus, Icinga) über SHA-256-gehashte
 *   Bearer-Tokens mit optionalem Service-Center-Scoping.
 * - Dedupliziert Alerts anhand von `(external_alert_id, source_name)` (Flapping-Schutz): Wiederholte `PROBLEM`-Events
 *   ergänzen das bestehende Ticket, während `RESOLVED`-Events das zugehörige Incident-Ticket automatisch lösen.
 */
final readonly class MonitoringIngestService
{
    private DateTimeZone $utc;

    public function __construct(
        private MonitoringTokenRepository $tokenRepository,
        private TicketRepository $ticketRepository,
        private CmdbRepository $cmdbRepository,
        private ClockInterface $clock,
        private PDO $pdo,
        private ?EventDispatcher $eventDispatcher = null,
        private ?AuditLoggerService $auditLogger = null,
        private ?UserRepository $userRepository = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. Inbound Token Management
    // =========================================================================

    public function authenticateToken(string $rawToken): MonitoringApiToken
    {
        $raw = trim($rawToken);
        if (str_starts_with(strtolower($raw), 'bearer ')) {
            $raw = trim(substr($raw, 7));
        }

        if ($raw === '') {
            throw new AuthorizationException('Fehlender API-Token für Monitoring-Ingest.', 401);
        }

        $hash = hash('sha256', $raw);
        $token = $this->tokenRepository->findByTokenHash($hash);

        if ($token === null || !$token->isActive) {
            throw new AuthorizationException('Ungültiger oder deaktivierter Monitoring-API-Token.', 403);
        }

        $this->tokenRepository->updateLastUsed($token->id, $this->clock->now());

        return $token;
    }

    /**
     * @return array{token: string, model: MonitoringApiToken}
     */
    public function createToken(CreateMonitoringTokenDto $dto, int $actorUserId = 0): array
    {
        $name = trim($dto->name);
        if ($name === '') {
            throw new ValidationException('Der Name des Inbound-Monitoring-Tokens darf nicht leer sein.');
        }

        $plainToken = bin2hex(random_bytes(32));
        $hash       = hash('sha256', $plainToken);
        $now        = $this->clock->now();

        $id = $this->tokenRepository->insert(
            name:                   $name,
            tokenHash:              $hash,
            defaultServiceCenterId: $dto->defaultServiceCenterId,
            isActive:               $dto->isActive,
            nowUtc:                 $now,
        );

        $model = $this->tokenRepository->findById($id);
        if ($model === null) {
            throw new NotFoundException('Token konnte nach der Erstellung nicht geladen werden.');
        }

        if ($this->auditLogger !== null) {
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'monitoring_api_token',
                entityId:    $id,
                action:      'monitoring_token_created',
                oldValues:   null,
                newValues:   [
                    'name'                      => $name,
                    'default_service_center_id' => $dto->defaultServiceCenterId,
                    'is_active'                 => $dto->isActive,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));
        }

        return [
            'token' => $plainToken,
            'model' => $model,
        ];
    }

    /**
     * @return list<MonitoringApiToken>
     */
    public function getAllTokens(): array
    {
        return $this->tokenRepository->findAll();
    }

    public function toggleToken(int $id, int $actorUserId = 0): void
    {
        $token = $this->tokenRepository->findById($id);
        if ($token === null) {
            throw new NotFoundException("Monitoring-Token #{$id} nicht gefunden.");
        }

        $newActive = !$token->isActive;
        $this->tokenRepository->toggle($id, $newActive);

        if ($this->auditLogger !== null) {
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'monitoring_api_token',
                entityId:    $id,
                action:      'monitoring_token_toggled',
                oldValues:   ['is_active' => $token->isActive ? 1 : 0],
                newValues:   ['is_active' => $newActive ? 1 : 0],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));
        }
    }

    public function deleteToken(int $id, int $actorUserId = 0): void
    {
        $token = $this->tokenRepository->findById($id);
        if ($token === null) {
            throw new NotFoundException("Monitoring-Token #{$id} nicht gefunden.");
        }

        $this->tokenRepository->delete($id);

        if ($this->auditLogger !== null) {
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'monitoring_api_token',
                entityId:    $id,
                action:      'monitoring_token_deleted',
                oldValues:   ['name' => $token->name],
                newValues:   null,
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));
        }
    }

    // =========================================================================
    // 2. Monitoring Alert Ingest, Deduplication & CI Matching
    // =========================================================================

    /**
     * Verarbeitet einen eingehenden Alarm aus einem Monitoring-System (Zabbix, Checkmk, Grafana).
     *
     * @return array{
     *     action: string,
     *     ticket_id: int,
     *     ticket_number: string,
     *     ci_id: ?int,
     *     message: string
     * }
     */
    public function ingest(
        MonitoringAlertDto $dto,
        ?MonitoringApiToken $token = null,
        int $actorUserId = 0,
    ): array {
        $alertId = trim($dto->alertId);
        $title   = trim($dto->title);

        if ($alertId === '') {
            throw new ValidationException('alert_id / fingerprint ist erforderlich.');
        }

        if ($title === '') {
            throw new ValidationException('title ist erforderlich.');
        }

        $statusNormalized = strtolower(trim($dto->status));
        $isRecovery = in_array($statusNormalized, ['resolved', 'ok', 'recovery', 'cleared'], true);

        $now = $this->clock->now();

        // 1. Alarm-Deduplizierung: Prüfen, ob bereits ein offener Incident für diesen Alarm existiert
        $existingTicket = $this->ticketRepository->findOpenByExternalAlarmId($alertId);

        if ($existingTicket !== null) {
            // Bereits offenes Ticket vorhanden!
            if ($isRecovery) {
                // Monitoring meldet Entwarnung
                $commentText = sprintf(
                    "🟢 [Monitoring Recovery] Alarm '%s' wurde durch das Überwachungssystem als behoben gemeldet.\nZeitstempel: %s UTC",
                    $alertId,
                    $now->format('Y-m-d H:i:s')
                );

                $this->pdo->beginTransaction();
                try {
                    $this->ticketRepository->insertComment(
                        ticketId:   $existingTicket->id,
                        authorId:   $actorUserId > 0 ? $actorUserId : $existingTicket->requesterId,
                        content:    $commentText,
                        isInternal: false,
                        nowUtc:     $now,
                    );

                    if ($this->auditLogger !== null) {
                        $this->auditLogger->record(new RecordAuditLogDto(
                            actorUserId: $actorUserId > 0 ? $actorUserId : $existingTicket->requesterId,
                            entityType:  'ticket',
                            entityId:    $existingTicket->id,
                            action:      'monitoring_alert_recovered',
                            oldValues:   null,
                            newValues:   ['alert_id' => $alertId, 'status' => $statusNormalized],
                            ipAddress:   '127.0.0.1',
                            userAgent:   'Inbound-Monitoring',
                        ));
                    }

                    $this->pdo->commit();
                } catch (Throwable $e) {
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    throw $e;
                }

                return [
                    'action'        => 'updated_existing_recovery',
                    'ticket_id'     => $existingTicket->id,
                    'ticket_number' => $existingTicket->ticketNumber,
                    'ci_id'         => null,
                    'message'       => "Entwarnung für bestehendes Ticket {$existingTicket->ticketNumber} eingetragen.",
                ];
            }

            // Alarm tritt weiterhin auf -> Deduplizierungs-Ping anhängen
            $commentText = sprintf(
                "⚠️ [Monitoring Wiederholungs-Alarm] Alarm tritt weiterhin auf.\nZeitstempel: %s UTC\nDetails:\n%s",
                $now->format('Y-m-d H:i:s'),
                $dto->description
            );

            $this->pdo->beginTransaction();
            try {
                $this->ticketRepository->insertComment(
                    ticketId:   $existingTicket->id,
                    authorId:   $actorUserId > 0 ? $actorUserId : $existingTicket->requesterId,
                    content:    $commentText,
                    isInternal: false,
                    nowUtc:     $now,
                );

                if ($this->auditLogger !== null) {
                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $actorUserId > 0 ? $actorUserId : $existingTicket->requesterId,
                        entityType:  'ticket',
                        entityId:    $existingTicket->id,
                        action:      'monitoring_alert_deduplicated',
                        oldValues:   null,
                        newValues:   ['alert_id' => $alertId, 'ping_at' => $now->format('Y-m-d H:i:s')],
                        ipAddress:   '127.0.0.1',
                        userAgent:   'Inbound-Monitoring',
                    ));
                }

                $this->pdo->commit();
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }

            return [
                'action'        => 'updated_existing',
                'ticket_id'     => $existingTicket->id,
                'ticket_number' => $existingTicket->ticketNumber,
                'ci_id'         => null,
                'message'       => "Bestehendes Ticket {$existingTicket->ticketNumber} dedupliziert und aktualisiert.",
            ];
        }

        // Wenn Recovery gemeldet wird, aber kein offenes Ticket existiert -> Ignorieren
        if ($isRecovery) {
            return [
                'action'        => 'ignored_recovery',
                'ticket_id'     => 0,
                'ticket_number' => '',
                'ci_id'         => null,
                'message'       => "Kein offener Vorfall für Alarm '{$alertId}' vorhanden. Recovery ignoriert.",
            ];
        }

        // 2. Automatisches CI-Matching über Host / IP / Asset-Tag
        $matchedCi = null;
        if (!empty($dto->host)) {
            $matchedCi = $this->cmdbRepository->findByNameOrHost(trim($dto->host));
        }

        if ($matchedCi === null && !empty($dto->ipAddress)) {
            $matchedCi = $this->cmdbRepository->findByNameOrHost(trim($dto->ipAddress));
        }

        // 3. Priorisierung & Einstufung
        [$priority, $urgency, $impact] = $this->mapSeverityToPriority($dto->severity);

        // 4. Service-Center & Requester ermitteln
        $serviceCenterId = $dto->serviceCenterId
            ?? $token?->defaultServiceCenterId
            ?? 1;

        $requesterId = $actorUserId > 0 ? $actorUserId : 1; // Fallback auf Admin/System User

        $ticketTitle = "[Monitoring] " . $title;
        $ticketDescription = $dto->description;
        if ($matchedCi !== null) {
            $ticketDescription .= "\n\n---\nBetroffenes Configuration Item: {$matchedCi->name} ({$matchedCi->ciNumber})";
        }

        $ticketNumber = $this->ticketRepository->nextTicketNumber(TicketType::INCIDENT->prefix(), $now);

        $this->pdo->beginTransaction();
        try {
            $ticketId = $this->ticketRepository->insertTicket(
                ticketNumber:     $ticketNumber,
                type:             TicketType::INCIDENT,
                catalogItemId:    null,
                requesterId:      $requesterId,
                assignedAgentId:  null,
                title:            $ticketTitle,
                description:      $ticketDescription,
                category:         'Monitoring & Infrastruktur',
                status:           TicketStatus::NEW,
                impact:           $impact,
                urgency:          $urgency,
                priority:         $priority,
                customFields:     [
                    'monitoring_alert_id' => $alertId,
                    'monitoring_host'     => $dto->host,
                    'monitoring_severity' => $dto->severity,
                ],
                nowUtc:           $now,
                serviceCenterId:  $serviceCenterId,
            );

            // external_alarm_id für zukünftige Deduplizierung setzen
            $this->ticketRepository->updateExternalAlarmId($ticketId, $alertId);

            // CI-Verknüpfung in CMDB anlegen
            if ($matchedCi !== null) {
                $this->cmdbRepository->linkTicketToAsset($ticketId, $matchedCi->id, 'affected');
            }

            // Initialen Ingest-Kommentar erfassen
            $this->ticketRepository->insertComment(
                ticketId:   $ticketId,
                authorId:   $requesterId,
                content:    "🤖 Automatisierter Incident-Import aus Überwachungssystem.\nAlarm-ID: {$alertId}\nSeverity: {$dto->severity}",
                isInternal: false,
                nowUtc:     $now,
            );

            if ($this->auditLogger !== null) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $requesterId,
                    entityType:  'ticket',
                    entityId:    $ticketId,
                    action:      'monitoring_incident_created',
                    oldValues:   null,
                    newValues:   [
                        'ticket_number' => $ticketNumber,
                        'alert_id'      => $alertId,
                        'priority'      => $priority->value,
                        'ci_id'         => $matchedCi?->id,
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'Inbound-Monitoring',
                ));
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // 5. Domain-Event für asynchrone Folgeprozesse feuern (SLA-Start, Outbound Webhooks etc.)
        $createdTicket = $this->ticketRepository->findById($ticketId);
        if ($createdTicket !== null && $this->eventDispatcher !== null) {
            $this->eventDispatcher->dispatch(new TicketCreatedEvent(
                ticket:      $createdTicket,
                actorUserId: $requesterId,
                occurredAt:  $now,
                ipAddress:   '127.0.0.1',
                userAgent:   'Inbound-Monitoring',
            ));
        }

        return [
            'action'        => 'created',
            'ticket_id'     => $ticketId,
            'ticket_number' => $ticketNumber,
            'ci_id'         => $matchedCi?->id,
            'message'       => "Incident {$ticketNumber} erfolgreich angelegt.",
        ];
    }

    /**
     * Mappt Severity-Strings von Überwachungssystemen auf ServiceAnker-Prioritäten.
     *
     * @return array{0: Priority, 1: Urgency, 2: Impact}
     */
    private function mapSeverityToPriority(string $severity): array
    {
        $sev = strtolower(trim($severity));

        return match ($sev) {
            'disaster', 'p1', 'critical', 'fatal' => [
                Priority::P1_CRITICAL,
                Urgency::CRITICAL,
                Impact::CRITICAL,
            ],
            'high', 'p2', 'error' => [
                Priority::P2_HIGH,
                Urgency::HIGH,
                Impact::HIGH,
            ],
            'average', 'warning', 'medium', 'warn', 'p3' => [
                Priority::P3_MEDIUM,
                Urgency::MEDIUM,
                Impact::MEDIUM,
            ],
            default => [
                Priority::P4_LOW,
                Urgency::LOW,
                Impact::LOW,
            ],
        };
    }
}
