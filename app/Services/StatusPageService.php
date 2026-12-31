<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\DatabaseConnection;
use App\Core\Env;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\DTOs\EnqueueMailDto;
use App\DTOs\LinkBroadcastTicketDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveBroadcastDto;
use App\DTOs\SaveMonitoredServiceDto;
use App\DTOs\SubscribeBroadcastDto;
use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use App\Enums\ServiceHealthStatus;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\MonitoredService;
use App\Models\ServiceIncidentBroadcast;
use App\Enums\SystemEmailTemplate;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\StatusPageRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Service für Service-Status-Page, Wartungsfenster, Incident-Broadcast-Banner und Deflection (F-009).
 */
final readonly class StatusPageService
{
    public function __construct(
        private StatusPageRepository $repository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private PDO $pdo,
        private ?SmtpQueueService $smtpQueueService = null,
        private ?SlaRepository $slaRepository = null,
        private ?EmailTemplateService $emailTemplateService = null,
        private ?UserRepository $userRepository = null,
        private ?LocaleService $localeService = null,
        private ?TicketRepository $ticketRepository = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?ServiceCenterScopeService $scopeService = null,
    ) {}

    // =========================================================================
    // 1. STATUS-ÜBERSICHT & MONITORED SERVICES (CRUD)
    // =========================================================================

    /**
     * Löst die für einen Benutzer zugänglichen Service-Center-IDs für Status-Page, Banner & Broadcasts auf (SA-AUD-H04).
     * Rückgabe `null` = uneingeschränkte Sicht (System-Admin, Revisor, `service_center.view_all`),
     * `[]` = anonym oder keine SC-Mitgliedschaft (zeigt globale + nicht-vertrauliche Services, blendet vertrauliche aus).
     *
     * @param list<string> $permissions
     * @return list<int>|null
     */
    public function resolveAllowedServiceCenterIdsForUser(
        int $userId,
        string $roleSlug = 'requester',
        array $permissions = [],
        bool $isReadOnlyRevisor = false,
    ): ?array {
        if ($userId <= 0) {
            return [];
        }

        if (
            $roleSlug === 'admin'
            || $roleSlug === 'revisor'
            || $isReadOnlyRevisor
            || in_array('service_center.view_all', $permissions, true)
        ) {
            return null;
        }

        try {
            $scope = $this->scopeService
                ?? new ServiceCenterScopeService(
                    $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo),
                    $this->userRepository
                );
            return $scope->resolveAccessibleCenterIds($userId, $roleSlug, $permissions, $isReadOnlyRevisor);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Aggregiert den Gesamtstatus aller Services und aktiven Meldungen.
     *
     * @param list<int>|null $allowedServiceCenterIds
     * @return array{
     *     services: list<MonitoredService>,
     *     activeBroadcasts: list<ServiceIncidentBroadcast>,
     *     activeBanners: list<ServiceIncidentBroadcast>,
     *     systemHealth: ServiceHealthStatus,
     *     lastUpdated: DateTimeImmutable
     * }
     */
    public function getStatusOverview(bool $publicOnly = false, ?array $allowedServiceCenterIds = null): array
    {
        $effectiveScIds = $publicOnly ? [] : $allowedServiceCenterIds;
        $services = $this->repository->findAllServices($publicOnly, $effectiveScIds);
        $activeBroadcasts = $this->repository->findAllBroadcasts(activeOnly: true, allowedServiceCenterIds: $effectiveScIds);
        $activeBanners = $this->repository->findActivePortalBanners($publicOnly, $effectiveScIds);

        if ($publicOnly) {
            $activeBroadcasts = array_values(array_filter(
                $activeBroadcasts,
                static fn (ServiceIncidentBroadcast $b): bool => $b->isPublic
            ));
            $activeBanners = array_values(array_filter(
                $activeBanners,
                static fn (ServiceIncidentBroadcast $b): bool => $b->isPublic
            ));
        }

        $systemHealth = ServiceHealthStatus::OPERATIONAL;

        foreach ($services as $service) {
            if ($service->currentStatus === ServiceHealthStatus::MAJOR_OUTAGE) {
                $systemHealth = ServiceHealthStatus::MAJOR_OUTAGE;
                break;
            }
            if ($service->currentStatus === ServiceHealthStatus::PARTIAL_OUTAGE) {
                $systemHealth = ServiceHealthStatus::PARTIAL_OUTAGE;
            } elseif ($service->currentStatus === ServiceHealthStatus::DEGRADED && $systemHealth !== ServiceHealthStatus::PARTIAL_OUTAGE) {
                $systemHealth = ServiceHealthStatus::DEGRADED;
            } elseif ($service->currentStatus === ServiceHealthStatus::MAINTENANCE && $systemHealth === ServiceHealthStatus::OPERATIONAL) {
                $systemHealth = ServiceHealthStatus::MAINTENANCE;
            }
        }

        return [
            'services'         => $services,
            'activeBroadcasts' => $activeBroadcasts,
            'activeBanners'    => $activeBanners,
            'systemHealth'     => $systemHealth,
            'lastUpdated'      => $this->clock->now(),
        ];
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<ServiceIncidentBroadcast>
     */
    public function getActivePortalBanners(bool $publicOnly = false, ?array $allowedServiceCenterIds = null): array
    {
        $effectiveScIds = $publicOnly ? [] : $allowedServiceCenterIds;
        return $this->repository->findActivePortalBanners($publicOnly, $effectiveScIds);
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<MonitoredService>
     */
    public function getAllServices(?array $allowedServiceCenterIds = null): array
    {
        return $this->repository->findAllServices(publicOnly: false, allowedServiceCenterIds: $allowedServiceCenterIds);
    }

    public function getService(int $id): ?MonitoredService
    {
        return $this->repository->findServiceById($id);
    }

    public function createService(SaveMonitoredServiceDto $dto, int $actorUserId): MonitoredService
    {
        $this->assertActorCanManageStatusCenter($actorUserId, $dto->serviceCenterId);

        $name = trim($dto->name);
        if ($name === '' || strlen($name) < 2) {
            throw new ValidationException('Der Name des Services muss mindestens 2 Zeichen lang sein.');
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $serviceId = $this->repository->insertService($dto, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'monitored_service',
                entityId:    $serviceId,
                action:      'create',
                oldValues:   null,
                newValues:   [
                    'name'              => $name,
                    'service_center_id' => $dto->serviceCenterId,
                    'current_status'    => $dto->currentStatus->value,
                    'ci_id'             => $dto->ciId,
                    'is_visible_public' => $dto->isVisiblePublic,
                ],
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $service = $this->repository->findServiceById($serviceId);
        if ($service === null) {
            throw new NotFoundException('Erstellter Service konnte nicht geladen werden.');
        }

        return $service;
    }

    public function updateService(int $id, SaveMonitoredServiceDto $dto, int $actorUserId): MonitoredService
    {
        $existing = $this->repository->findServiceById($id);
        if ($existing === null) {
            throw new NotFoundException("Der Service mit der ID #{$id} existiert nicht.");
        }

        $this->assertActorCanManageStatusCenter($actorUserId, $existing->serviceCenterId);
        if ($dto->serviceCenterId !== $existing->serviceCenterId) {
            $this->assertActorCanManageStatusCenter($actorUserId, $dto->serviceCenterId);
        }

        $name = trim($dto->name);
        if ($name === '' || strlen($name) < 2) {
            throw new ValidationException('Der Name des Services muss mindestens 2 Zeichen lang sein.');
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->repository->updateService($id, $dto, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'monitored_service',
                entityId:    $id,
                action:      'update',
                oldValues:   [
                    'name'           => $existing->name,
                    'current_status' => $existing->currentStatus->value,
                    'ci_id'          => $existing->ciId,
                ],
                newValues:   [
                    'name'           => $name,
                    'current_status' => $dto->currentStatus->value,
                    'ci_id'          => $dto->ciId,
                ],
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $updated = $this->repository->findServiceById($id);
        if ($updated === null) {
            throw new NotFoundException('Aktualisierter Service konnte nicht geladen werden.');
        }

        return $updated;
    }

    public function deleteService(int $id, int $actorUserId): void
    {
        $existing = $this->repository->findServiceById($id);
        if ($existing === null) {
            throw new NotFoundException("Der Service mit der ID #{$id} existiert nicht.");
        }

        $this->assertActorCanManageStatusCenter($actorUserId, $existing->serviceCenterId);

        $this->pdo->beginTransaction();
        try {
            $this->repository->deleteService($id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'monitored_service',
                entityId:    $id,
                action:      'delete',
                oldValues:   ['name' => $existing->name],
                newValues:   null,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    // =========================================================================
    // 2. INCIDENT-BROADCASTS, WARTUNGSFENSTER & ABONNENTEN-BENACHRICHTIGUNG
    // =========================================================================

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<ServiceIncidentBroadcast>
     */
    public function getAllBroadcasts(?bool $activeOnly = null, ?array $allowedServiceCenterIds = null): array
    {
        return $this->repository->findAllBroadcasts($activeOnly, $allowedServiceCenterIds);
    }

    public function getBroadcast(int $id): ?ServiceIncidentBroadcast
    {
        return $this->repository->findBroadcastById($id);
    }

    public function createBroadcast(SaveBroadcastDto $dto, int $actorUserId): ServiceIncidentBroadcast
    {
        $this->assertActorCanManageBroadcastService($actorUserId, $dto->serviceId);

        $title = trim($dto->title);
        $message = trim($dto->message);

        if ($title === '' || strlen($title) < 5) {
            throw new ValidationException('Der Titel der Meldung muss mindestens 5 Zeichen lang sein.');
        }
        if ($message === '' || strlen($message) < 5) {
            throw new ValidationException('Die Beschreibung muss mindestens 5 Zeichen lang sein.');
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $broadcastId = $this->repository->insertBroadcast($dto, $now);

            // Ggf. verknüpften Service-Status automatisch anpassen
            if ($dto->serviceId !== null && $dto->status->isActive()) {
                $serviceStatus = match ($dto->severity) {
                    BroadcastSeverity::CRITICAL => ServiceHealthStatus::MAJOR_OUTAGE,
                    BroadcastSeverity::WARNING  => ServiceHealthStatus::DEGRADED,
                    BroadcastSeverity::INFO     => $dto->status === BroadcastStatus::SCHEDULED
                        ? ServiceHealthStatus::MAINTENANCE
                        : ServiceHealthStatus::DEGRADED,
                };
                $this->repository->updateServiceStatus($dto->serviceId, $serviceStatus, $now);
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'service_broadcast',
                entityId:    $broadcastId,
                action:      'create',
                oldValues:   null,
                newValues:   [
                    'title'      => $title,
                    'service_id' => $dto->serviceId,
                    'severity'   => $dto->severity->value,
                    'status'     => $dto->status->value,
                    'pause_sla'  => $dto->pauseSla,
                    'banner'     => $dto->showBannerInPortal,
                ],
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $broadcast = $this->repository->findBroadcastById($broadcastId);
        if ($broadcast === null) {
            throw new NotFoundException('Erstellte Störungsmeldung konnte nicht geladen werden.');
        }

        return $broadcast;
    }

    public function updateBroadcast(int $id, SaveBroadcastDto $dto, int $actorUserId): ServiceIncidentBroadcast
    {
        $existing = $this->repository->findBroadcastById($id);
        if ($existing === null) {
            throw new NotFoundException("Die Störungsmeldung mit der ID #{$id} existiert nicht.");
        }

        $this->assertActorCanManageBroadcastService($actorUserId, $existing->serviceId);
        if ($dto->serviceId !== $existing->serviceId) {
            $this->assertActorCanManageBroadcastService($actorUserId, $dto->serviceId);
        }

        $title = trim($dto->title);
        $message = trim($dto->message);

        if ($title === '' || strlen($title) < 5) {
            throw new ValidationException('Der Titel der Meldung muss mindestens 5 Zeichen lang sein.');
        }
        if ($message === '' || strlen($message) < 5) {
            throw new ValidationException('Die Beschreibung muss mindestens 5 Zeichen lang sein.');
        }

        $now = $this->clock->now();
        $isResolving = ($existing->status->isActive() && $dto->status === BroadcastStatus::RESOLVED);

        $this->pdo->beginTransaction();
        try {
            $effectiveEndTime = $isResolving ? ($dto->endTime ?? $now) : $dto->endTime;

            $saveDto = new SaveBroadcastDto(
                id:                 $id,
                serviceId:          $dto->serviceId,
                title:              $title,
                message:            $message,
                severity:           $dto->severity,
                status:             $dto->status,
                startTime:          $dto->startTime,
                endTime:            $effectiveEndTime,
                pauseSla:           $dto->pauseSla,
                showBannerInPortal: $dto->showBannerInPortal,
                userId:             $dto->userId,
            );

            $this->repository->updateBroadcast($id, $saveDto, $now);

            // Wenn auf RESOLVED gesetzt und Service vorhanden, prüfe ob Service wieder OPERATIONAL ist
            if ($isResolving && $dto->serviceId !== null) {
                $otherActive = $this->repository->findBroadcastsByService($dto->serviceId);
                $stillActive = false;
                foreach ($otherActive as $other) {
                    if ($other->id !== $id && $other->status->isActive()) {
                        $stillActive = true;
                        break;
                    }
                }
                if (!$stillActive) {
                    $this->repository->updateServiceStatus($dto->serviceId, ServiceHealthStatus::OPERATIONAL, $now);
                }
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'service_broadcast',
                entityId:    $id,
                action:      $isResolving ? 'resolve' : 'update',
                oldValues:   [
                    'status'   => $existing->status->value,
                    'severity' => $existing->severity->value,
                ],
                newValues:   [
                    'status'   => $dto->status->value,
                    'severity' => $dto->severity->value,
                ],
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        if ($isResolving) {
            $this->notifySubscribersOfResolution($id, $title);
        }

        $updated = $this->repository->findBroadcastById($id);
        if ($updated === null) {
            throw new NotFoundException('Aktualisierte Störungsmeldung konnte nicht geladen werden.');
        }

        return $updated;
    }

    public function resolveBroadcast(int $id, int $actorUserId, bool $enforceScope = true): ServiceIncidentBroadcast
    {
        $existing = $this->repository->findBroadcastById($id);
        if ($existing === null) {
            throw new NotFoundException("Die Störungsmeldung mit der ID #{$id} existiert nicht.");
        }
        if ($enforceScope) {
            $this->assertActorCanManageBroadcastService($actorUserId, $existing->serviceId);
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->repository->updateBroadcastStatus($id, BroadcastStatus::RESOLVED, $now, $now);

            if ($existing->serviceId !== null) {
                $otherActive = $this->repository->findBroadcastsByService($existing->serviceId);
                $stillActive = false;
                foreach ($otherActive as $other) {
                    if ($other->id !== $id && $other->status->isActive()) {
                        $stillActive = true;
                        break;
                    }
                }
                if (!$stillActive) {
                    $this->repository->updateServiceStatus($existing->serviceId, ServiceHealthStatus::OPERATIONAL, $now);
                }
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'service_broadcast',
                entityId:    $id,
                action:      'resolve',
                oldValues:   ['status' => $existing->status->value],
                newValues:   ['status' => BroadcastStatus::RESOLVED->value, 'resolved_at' => $now->format('Y-m-d H:i:s')],
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $this->notifySubscribersOfResolution($id, $existing->title);

        $resolved = $this->repository->findBroadcastById($id);
        if ($resolved === null) {
            throw new NotFoundException('Behobene Störungsmeldung konnte nicht geladen werden.');
        }

        return $resolved;
    }

    public function resolveBroadcastsForTicket(int $ticketId, int $actorUserId): void
    {
        // SA-M17: Auto-Resolve ausschließlich über explizite Ticket-Broadcast-Verknüpfungen (kein unscharfes LIKE '%title%')
        $broadcasts = $this->repository->findBroadcastsForTicket($ticketId);
        foreach ($broadcasts as $broadcast) {
            if ($broadcast->status->isActive()) {
                try {
                    $this->resolveBroadcast($broadcast->id, $actorUserId, enforceScope: false);
                } catch (Throwable) {
                    // Resilient
                }
            }
        }
    }

    public function deleteBroadcast(int $id, int $actorUserId): void
    {
        $existing = $this->repository->findBroadcastById($id);
        if ($existing === null) {
            throw new NotFoundException("Die Störungsmeldung mit der ID #{$id} existiert nicht.");
        }

        $this->assertActorCanManageBroadcastService($actorUserId, $existing->serviceId);

        $this->pdo->beginTransaction();
        try {
            $this->repository->deleteBroadcast($id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'service_broadcast',
                entityId:    $id,
                action:      'delete',
                oldValues:   ['title' => $existing->title],
                newValues:   null,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function subscribe(SubscribeBroadcastDto $dto): bool
    {
        $email = strtolower(trim($dto->email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationException('Bitte gib eine gültige E-Mail-Adresse für Benachrichtigungen ein.');
        }

        $unavailableMsg = 'Die ausgewählte Statusmeldung steht für Benachrichtigungen nicht zur Verfügung.';
        $broadcast = $this->repository->findBroadcastById($dto->broadcastId);
        // SA-M17 / SA-AUD-H04: Einheitliche Fehlermeldung verhindert Enumeration interner & vertraulicher Broadcast-IDs
        if ($broadcast === null || ($dto->userId === null && !$broadcast->isPublic)) {
            throw new ValidationException($unavailableMsg);
        }

        // SA-AUD-H04: Vertraulichkeitsprüfung des Ziel-Service-Centers sowohl für anonyme als auch angemeldete Abonnenten
        if ($broadcast->serviceId !== null) {
            $svc = $this->repository->findServiceById($broadcast->serviceId);
            if ($svc !== null && $svc->serviceCenterId > 0) {
                try {
                    if ($dto->userId === null || $dto->userId <= 0) {
                        $scRepo = $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
                        $center = $scRepo->findById($svc->serviceCenterId);
                        if ($center !== null && $center->isConfidential) {
                            throw new ValidationException($unavailableMsg);
                        }
                    } else {
                        $this->assertActorCanAccessCenterForBroadcast($svc->serviceCenterId, $dto->userId);
                    }
                } catch (AuthorizationException) {
                    throw new ValidationException($unavailableMsg);
                } catch (ValidationException $e) {
                    throw $e;
                } catch (Throwable) {
                    if (DatabaseConnection::isRealConnection($this->pdo)) {
                        throw new ValidationException($unavailableMsg);
                    }
                }
            }
        }

        $now = $this->clock->now();
        $this->repository->addSubscriber($dto->broadcastId, $dto->userId, $email, $now);

        return true;
    }

    public function linkTicket(LinkBroadcastTicketDto $dto): void
    {
        $broadcast = $this->repository->findBroadcastById($dto->broadcastId);
        if ($broadcast === null) {
            throw new NotFoundException("Die Störungsmeldung mit der ID #{$dto->broadcastId} existiert nicht.");
        }

        $this->assertActorCanAccessTicketForBroadcast($dto->ticketId, $dto->userId);
        // SA-M17: Vertraulichkeit des Ziel-Broadcasts (über dessen Service-Center) ebenfalls prüfen
        if ($broadcast->serviceId !== null) {
            $svc = $this->repository->findServiceById($broadcast->serviceId);
            if ($svc !== null && $svc->serviceCenterId > 0) {
                $this->assertActorCanAccessCenterForBroadcast($svc->serviceCenterId, $dto->userId);
            }
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->repository->linkTicket($dto->broadcastId, $dto->ticketId, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'ticket',
                entityId:    $dto->ticketId,
                action:      'link_broadcast',
                oldValues:   null,
                newValues:   [
                    'broadcast_id'    => $dto->broadcastId,
                    'broadcast_title' => $broadcast->title,
                ],
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function unlinkTicket(int $broadcastId, int $ticketId, int $actorUserId): void
    {
        $this->assertActorCanAccessTicketForBroadcast($ticketId, $actorUserId);

        $this->pdo->beginTransaction();
        try {
            $this->repository->unlinkTicket($broadcastId, $ticketId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ticket',
                entityId:    $ticketId,
                action:      'unlink_broadcast',
                oldValues:   ['broadcast_id' => $broadcastId],
                newValues:   null,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Stellt sicher, dass Tickets aus vertraulichen Service-Centern nicht ohne Berechtigung
     * mit (ggf. öffentlichen) Status-Broadcasts verknüpft oder entknüpft werden können.
     */
    private function assertActorCanAccessTicketForBroadcast(int $ticketId, int $actorUserId): void
    {
        if ($actorUserId <= 0) {
            throw new AuthorizationException('Authentifizierung erforderlich, um Tickets mit Störungsmeldungen zu verknüpfen.');
        }

        $serviceCenterId = 0;
        if ($this->ticketRepository !== null) {
            $ticket = $this->ticketRepository->findById($ticketId);
            if ($ticket !== null) {
                $serviceCenterId = $ticket->serviceCenterId;
            }
        } else {
            try {
                $stmt = $this->pdo->prepare('SELECT `service_center_id` FROM `tickets` WHERE `id` = :id LIMIT 1');
                if ($stmt !== false && $stmt->execute([':id' => $ticketId])) {
                    $serviceCenterId = (int) ($stmt->fetchColumn() ?: 0);
                }
            } catch (Throwable) {
                // SA-M17 / SA-AUD-H05: Fail-Closed bei realem DB-Fehler in Produktion (inkl. DatabaseConnection-Subklasse)
                if (DatabaseConnection::isRealConnection($this->pdo)) {
                    throw new AuthorizationException('Vertraulichkeitsprüfung für das Ticket fehlgeschlagen.');
                }
                return;
            }
        }

        if ($serviceCenterId <= 0) {
            return;
        }

        $this->assertActorCanAccessCenterForBroadcast($serviceCenterId, $actorUserId);
    }

    private function assertActorCanAccessCenterForBroadcast(int $serviceCenterId, int $actorUserId): void
    {
        if ($serviceCenterId <= 0) {
            return;
        }

        $scRepo = $this->serviceCenterRepository;
        if ($scRepo === null) {
            try {
                $scRepo = new ServiceCenterRepository($this->pdo);
            } catch (Throwable) {
                if (DatabaseConnection::isRealConnection($this->pdo)) {
                    throw new AuthorizationException('Vertraulichkeitsprüfung für das Service-Center fehlgeschlagen.');
                }
                return;
            }
        }

        try {
            $center = $scRepo->findById($serviceCenterId);
        } catch (Throwable) {
            if (DatabaseConnection::isRealConnection($this->pdo)) {
                throw new AuthorizationException('Vertraulichkeitsprüfung für das Service-Center fehlgeschlagen.');
            }
            return;
        }

        if ($center === null || !$center->isConfidential) {
            return;
        }

        $hasGlobalView = false;
        $uRepo = $this->userRepository ?? new UserRepository($this->pdo);
        try {
            $actor = $uRepo->findById($actorUserId);
            if ($actor !== null && $actor->isActive) {
                if ($actor->isSystemAdmin() || $actor->roleSlug === 'revisor') {
                    $hasGlobalView = true;
                } else {
                    $perms = $uRepo->findPermissionSlugsByRoleId($actor->roleId);
                    $hasGlobalView = in_array('service_center.view_all', $perms, true);
                }
            }
        } catch (Throwable) {
            $hasGlobalView = false;
        }

        if (!$hasGlobalView && !$scRepo->isUserAssignedToCenter($serviceCenterId, $actorUserId)) {
            throw new AuthorizationException('Du besitzt keine Berechtigung, Tickets aus diesem vertraulichen Service-Center mit Störungsmeldungen zu verknüpfen.');
        }
    }

    /**
     * Erzwingt das SC-Lead-Mandat für Status-Services (`service_status.manage`, F-095).
     * Globale Einträge ohne SC bleiben System-Administratoren vorbehalten.
     */
    private function assertActorCanManageStatusCenter(int $actorUserId, ?int $serviceCenterId): void
    {
        if ($this->scopeService === null) {
            return;
        }
        $uRepo = $this->userRepository ?? new UserRepository($this->pdo);
        $actor = $actorUserId > 0 ? $uRepo->findById($actorUserId) : null;
        if ($actor === null || !$actor->isActive || $actor->isAnonymized) {
            throw new AuthorizationException('Zugriff verweigert: Kein aktives Benutzerkonto für diese Status-Aktion.');
        }
        $perms = $actor->isSystemAdmin() ? [] : $uRepo->findPermissionSlugsByRoleId($actor->roleId);
        $this->scopeService->assertCanLeadCenter(
            userId:             $actor->id,
            roleSlug:           $actor->roleSlug,
            serviceCenterId:    $serviceCenterId,
            requiredPermission: 'service_status.manage',
            permissions:        $perms,
            isReadOnlyRevisor:  $actor->role->isReadOnly(),
        );
    }

    private function assertActorCanManageBroadcastService(int $actorUserId, ?int $serviceId): void
    {
        if ($this->scopeService === null) {
            return;
        }
        $serviceCenterId = null;
        if ($serviceId !== null && $serviceId > 0) {
            $service = $this->repository->findServiceById($serviceId);
            if ($service === null) {
                throw new ValidationException("Der ausgewählte Status-Service #{$serviceId} existiert nicht.");
            }
            $serviceCenterId = $service->serviceCenterId;
        }
        $this->assertActorCanManageStatusCenter($actorUserId, $serviceCenterId);
    }

    /**
     * @return list<ServiceIncidentBroadcast>
     */
    public function getBroadcastsForTicket(int $ticketId): array
    {
        return $this->repository->findBroadcastsForTicket($ticketId);
    }

    private function notifySubscribersOfResolution(int $broadcastId, string $title): void
    {
        $subscribers = $this->repository->findSubscribersByBroadcast($broadcastId);
        if ($subscribers === []) {
            return;
        }

        $now              = $this->clock->now();
        $defaultLocale    = $this->resolveInstanceDefaultLocale();
        $renderedByLocale = [];

        foreach ($subscribers as $sub) {
            $userLocale = null;
            if ($sub->userId !== null && $this->userRepository !== null) {
                try {
                    $userLocale = $this->userRepository->findById($sub->userId)?->locale;
                } catch (Throwable) {
                    $userLocale = null;
                }
            }

            $targetLocale = $this->resolveRecipientLocale($userLocale, $defaultLocale);

            if (!isset($renderedByLocale[$targetLocale])) {
                $renderedByLocale[$targetLocale] = LocaleContext::runWithLocale($targetLocale, function () use ($title, $targetLocale): array {
                    $vars = ['broadcast_title' => $title];
                    if ($this->emailTemplateService !== null) {
                        $dto = $this->emailTemplateService->renderTemplate(SystemEmailTemplate::BROADCAST_RESOLVED, $vars, null, $targetLocale);
                        return [
                            'shouldSend' => $dto->shouldSend,
                            'subject'    => $dto->subject,
                            'body'       => $dto->bodyText,
                        ];
                    }

                    $vars['signature'] = SystemEmailTemplate::BROADCAST_RESOLVED->defaultSignatureFallback($targetLocale);
                    return [
                        'shouldSend' => true,
                        'subject'    => trim(EmailTemplateService::interpolate(SystemEmailTemplate::BROADCAST_RESOLVED->defaultSubject($targetLocale), $vars)),
                        'body'       => trim(EmailTemplateService::interpolate(SystemEmailTemplate::BROADCAST_RESOLVED->defaultBody($targetLocale), $vars)),
                    ];
                });
            }

            $rendered = $renderedByLocale[$targetLocale];
            if (!$rendered['shouldSend']) {
                continue;
            }

            $mailDto = new EnqueueMailDto(
                ticketId:          null,
                recipientEmail:    $sub->email,
                recipientName:     $sub->userName ?? null,
                subject:           $rendered['subject'],
                bodyText:          $rendered['body'],
                eventName:         'broadcast.resolved',
                messageIdHeader:   '<broadcast-' . $broadcastId . '-' . bin2hex(random_bytes(6)) . '@serviceanker.local>',
                inReplyToHeader:   null,
                mailAccountId:     null,
                serviceCenterId:   null,
            );

            if ($this->smtpQueueService !== null) {
                $this->smtpQueueService->enqueue($mailDto);
            } elseif ($this->slaRepository !== null) {
                $this->slaRepository->enqueueMail($mailDto, $now);
            }
        }
    }

    private function resolveRecipientLocale(?string $userLocale, string $defaultLocale): string
    {
        if ($userLocale !== null) {
            $clean = trim($userLocale);
            if (LocaleRegistry::isValidCode($clean) && LocaleRegistry::has($clean)) {
                return $clean;
            }
        }

        return $defaultLocale;
    }

    private function resolveInstanceDefaultLocale(): string
    {
        if ($this->localeService !== null) {
            try {
                return $this->localeService->getSettings()->defaultLocale;
            } catch (Throwable) {
                // Fallback auf APP_LOCALE / de
            }
        }

        $envLocale = trim((string) Env::get('APP_LOCALE', LocaleRegistry::DEFAULT_FALLBACK_LOCALE));
        if (LocaleRegistry::isValidCode($envLocale) && LocaleRegistry::has($envLocale)) {
            return $envLocale;
        }

        return LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
    }
}
