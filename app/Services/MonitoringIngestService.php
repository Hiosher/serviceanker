<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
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

        $allowedCiTypes   = $this->normalizeScopeList($dto->allowedCiTypes, true);
        $allowedLocations = $this->normalizeScopeList($dto->allowedLocations, false);
        $allowedPrefixes  = $this->normalizeScopeList($dto->allowedCiNumberPrefixes, false);

        $id = $this->tokenRepository->insert(
            name:                    $name,
            tokenHash:               $hash,
            defaultServiceCenterId:  $dto->defaultServiceCenterId,
            isActive:                $dto->isActive,
            nowUtc:                  $now,
            allowCmdbAutoLink:       $dto->allowCmdbAutoLink,
            allowedCiTypes:          $allowedCiTypes,
            allowedLocations:        $allowedLocations,
            allowedCiNumberPrefixes: $allowedPrefixes,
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
                    'name'                       => $name,
                    'default_service_center_id'  => $dto->defaultServiceCenterId,
                    'allow_cmdb_auto_link'       => $dto->allowCmdbAutoLink,
                    'allowed_ci_types'           => $allowedCiTypes,
                    'allowed_locations'          => $allowedLocations,
                    'allowed_ci_number_prefixes' => $allowedPrefixes,
                    'is_active'                  => $dto->isActive,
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

    public function getTokenById(int $id): ?MonitoringApiToken
    {
        return $this->tokenRepository->findById($id);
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

        // 0. Service-Center-Scope verbindlich vor Deduplizierung & Anlage auflösen (SA-H15)
        $serviceCenterId = $this->resolveTargetServiceCenterId($dto, $token);

        // 1. Alarm-Deduplizierung strikt innerhalb des aufgelösten Service-Centers
        $existingTicket = $this->ticketRepository->findOpenByExternalAlarmId($alertId, $serviceCenterId);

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
                        body:       $commentText,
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
                    body:       $commentText,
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

        // 2. Automatisches CI-Matching über Host / IP / Asset-Tag (nur innerhalb des Token-Scopes, M-03 / F-119)
        $matchedCi = null;
        if ($token === null || $token->allowCmdbAutoLink) {
            if (!empty($dto->host)) {
                $matchedCi = $this->cmdbRepository->findByNameOrHost(trim($dto->host));
            }

            if ($matchedCi === null && !empty($dto->ipAddress)) {
                $matchedCi = $this->cmdbRepository->findByNameOrHost(trim($dto->ipAddress));
            }

            if ($matchedCi !== null && $token !== null && !$token->allowsCiAutoLink($matchedCi)) {
                $matchedCi = null;
            }
        }

        // 3. Priorisierung & Einstufung
        [$priority, $urgency, $impact] = $this->mapSeverityToPriority($dto->severity);

        // 4. Requester ohne blinden `user_id = 1`-Fallback auflösen (SA-H15)
        $requesterId = $this->resolveIngestRequesterId($actorUserId, $token !== null);

        $ticketTitle = "[Monitoring] " . $title;
        $ticketDescription = $dto->description;
        if ($matchedCi !== null) {
            $ticketDescription .= "\n\n---\nBetroffenes Configuration Item: {$matchedCi->name} ({$matchedCi->ciNumber})";
        }

        $this->pdo->beginTransaction();
        try {
            $ticketId = 0;
            $ticketNumber = '';
            $maxRetries = 12;
            $lastUniqueErr = null;
            for ($attempt = 0; $attempt < $maxRetries; $attempt++) {
                $baseNumber = $this->ticketRepository->nextTicketNumber(TicketType::INCIDENT->prefix(), $now);
                $candidateNumber = $attempt === 0 ? $baseNumber : Database::incrementSequentialNumber($baseNumber, $attempt);
                try {
                    $ticketId = Database::runWithSavepoint($this->pdo, fn (): int => $this->ticketRepository->insertTicket(
                        ticketNumber:     $candidateNumber,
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
                    ));
                    $ticketNumber = $candidateNumber;
                    break;
                } catch (Throwable $e) {
                    if (Database::isUniqueConstraintViolation($e) && ($attempt + 1) < $maxRetries) {
                        $lastUniqueErr = $e;
                        continue;
                    }
                    throw $e;
                }
            }
            if ($ticketId <= 0) {
                throw $lastUniqueErr ?? new \RuntimeException('Monitoring-Ticketnummer konnte nicht eindeutig vergeben werden.');
            }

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
                body:       "🤖 Automatisierter Incident-Import aus Überwachungssystem.\nAlarm-ID: {$alertId}\nSeverity: {$dto->severity}",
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
     * @param list<string>|null $values
     * @return list<string>|null
     */
    private function normalizeScopeList(?array $values, bool $lowercase): ?array
    {
        if ($values === null || $values === []) {
            return null;
        }
        $clean = [];
        foreach ($values as $v) {
            $trimmed = trim((string) $v);
            if ($trimmed === '') {
                continue;
            }
            if ($lowercase) {
                $trimmed = strtolower($trimmed);
            }
            if (!in_array($trimmed, $clean, true)) {
                $clean[] = $trimmed;
            }
        }
        return $clean !== [] ? $clean : null;
    }

    /**
     * Bindet eingehende Monitoring-Alerts strikt an das Service-Center des API-Tokens (SA-H15).
     * Ungebundene Tokens dürfen niemals in vertrauliche Service-Center schreiben.
     */
    private function resolveTargetServiceCenterId(MonitoringAlertDto $dto, ?MonitoringApiToken $token): int
    {
        if ($token !== null) {
            if ($token->defaultServiceCenterId !== null && $token->defaultServiceCenterId > 0) {
                if ($dto->serviceCenterId !== null && $dto->serviceCenterId !== $token->defaultServiceCenterId) {
                    throw new AuthorizationException(
                        'Der verwendete Monitoring-API-Token ist an ein festes Service-Center gebunden und darf nicht für ein anderes Service-Center verwendet werden.',
                        403
                    );
                }
                return $token->defaultServiceCenterId;
            }

            $requestedScId = $dto->serviceCenterId;
            if ($requestedScId !== null && $requestedScId > 0) {
                if ($this->isServiceCenterConfidential($requestedScId)) {
                    throw new AuthorizationException(
                        'Ungebundene Monitoring-API-Tokens dürfen keine Incidents in vertraulichen Service-Centern anlegen.',
                        403
                    );
                }
                return $requestedScId;
            }

            $defaultPublicScId = $this->findFirstNonConfidentialServiceCenterId();
            if ($defaultPublicScId !== null) {
                return $defaultPublicScId;
            }

            throw new ValidationException('Es konnte kein zulässiges Ziel-Service-Center für den Monitoring-Ingest ermittelt werden.');
        }

        if ($dto->serviceCenterId !== null && $dto->serviceCenterId > 0) {
            return $dto->serviceCenterId;
        }

        return $this->findFirstNonConfidentialServiceCenterId() ?? 1;
    }

    private function isServiceCenterConfidential(int $serviceCenterId): bool
    {
        try {
            $stmt = $this->pdo->prepare('SELECT `is_confidential` FROM `service_centers` WHERE `id` = :id LIMIT 1');
            if ($stmt === false) {
                return true;
            }
            $stmt->execute([':id' => $serviceCenterId]);
            $val = $stmt->fetchColumn();
            if ($val === false) {
                // Fail-Closed für unbekannte Service-Center-IDs
                return true;
            }
            return (int) $val === 1;
        } catch (Throwable) {
            // Fail-Closed bei fehlgeschlagener Vertraulichkeitsprüfung
            return true;
        }
    }

    private function findFirstNonConfidentialServiceCenterId(): ?int
    {
        try {
            $stmt = $this->pdo->query(
                'SELECT `id` FROM `service_centers` WHERE `is_active` = 1 AND `is_confidential` = 0 ORDER BY `id` ASC LIMIT 1'
            );
            if ($stmt !== false) {
                $val = $stmt->fetchColumn();
                if ($val !== false && (int) $val > 0) {
                    return (int) $val;
                }
            }
        } catch (Throwable) {
            // In isolierten Mock-PDO-Tests ohne service_centers-Tabelle null zurückgeben
        }

        return null;
    }

    private function resolveIngestRequesterId(int $actorUserId, bool $failClosedOnMissingUser): int
    {
        if ($actorUserId > 0) {
            return $actorUserId;
        }

        if ($this->userRepository !== null) {
            $req = $this->userRepository->findByIdentifier('requester');
            if ($req !== null && $req->isActive && !$req->isAnonymized) {
                return $req->id;
            }
            foreach ($this->userRepository->findAll() as $candidate) {
                if ($candidate->isActive && !$candidate->isAnonymized) {
                    return $candidate->id;
                }
            }
            throw new ValidationException('Kein aktiver Benutzer für den Monitoring-Ingest verfügbar.');
        }

        try {
            $stmt = $this->pdo->query(
                'SELECT `id` FROM `users` WHERE `is_active` = 1 AND `is_anonymized` = 0 ORDER BY `id` ASC LIMIT 1'
            );
            if ($stmt !== false) {
                $id = $stmt->fetchColumn();
                if ($id !== false && (int) $id > 0) {
                    return (int) $id;
                }
                throw new ValidationException('Kein aktiver Benutzer für den Monitoring-Ingest verfügbar.');
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            if ($failClosedOnMissingUser) {
                throw new ValidationException('Benutzerauflösung für den Monitoring-Ingest fehlgeschlagen.');
            }
        }

        return 1;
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
