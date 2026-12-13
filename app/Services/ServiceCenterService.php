<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\DecommissionServiceCenterDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveServiceCenterDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\CustomGroup;
use App\Models\ServiceCenter;
use App\Models\ServiceCenterGroup;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Service für die Verwaltung von Service-Centern, Außerbetriebnahme und Agent-/Gruppen-Zuordnungen im ESM (F-002).
 * Architekturregel 3 & 5: Geschäftslogik, Transaktionshoheit und Audit-Trail-Zwang.
 */
final readonly class ServiceCenterService
{
    public function __construct(
        private PDO $pdo,
        private ServiceCenterRepository $serviceCenterRepository,
        private UserRepository $userRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
    ) {}

    // =========================================================================
    // 1. SERVICE-CENTER-ABFRAGEN & STAMMDATEN-VERWALTUNG (CRUD)
    // =========================================================================

    /**
     * @return list<ServiceCenter>
     */
    public function listAllCenters(): array
    {
        return $this->serviceCenterRepository->findAll();
    }

    /**
     * @return list<ServiceCenter>
     */
    public function listActiveCenters(): array
    {
        return $this->serviceCenterRepository->findAllActive();
    }

    public function getCenterById(int $id): ServiceCenter
    {
        $center = $this->serviceCenterRepository->findById($id);
        if ($center === null) {
            throw new NotFoundException("Service-Center #{$id} wurde nicht gefunden.");
        }

        return $center;
    }

    public function getCenterBySlug(string $slug): ?ServiceCenter
    {
        return $this->serviceCenterRepository->findBySlug($slug);
    }

    /**
     * @return list<ServiceCenter>
     */
    public function getCentersForUser(int $userId): array
    {
        return $this->serviceCenterRepository->findCentersForUser($userId);
    }

    public function isUserAssigned(int $centerId, int $userId): bool
    {
        return $this->serviceCenterRepository->isUserAssignedToCenter($centerId, $userId);
    }

    /**
     * Liefert ausschließlich direkt zugewiesene Bearbeiter-IDs (ohne Gruppenmitglieder, F-080).
     *
     * @return list<int>
     */
    public function getDirectAssignedUserIds(int $centerId): array
    {
        return $this->serviceCenterRepository->findDirectAssignedUserIds($centerId);
    }

    /**
     * @return list<int>
     */
    public function getAssignedUserIds(int $centerId): array
    {
        return $this->serviceCenterRepository->findAssignedUserIds($centerId);
    }

    /**
     * @return list<ServiceCenterGroup>
     */
    public function getAssignedGroups(int $centerId): array
    {
        return $this->serviceCenterRepository->findAssignedGroups($centerId);
    }

    /**
     * @return list<CustomGroup>
     */
    public function getAssignedCustomGroups(int $centerId): array
    {
        return $this->serviceCenterRepository->findAssignedCustomGroups($centerId);
    }

    public function createCenter(
        SaveServiceCenterDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): ServiceCenter {
        $this->validateSaveDto($dto, isCreate: true);

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $centerId = $this->serviceCenterRepository->insert($dto, $now);

            if (!empty($dto->agentUserIds)) {
                $this->serviceCenterRepository->syncAgentsForCenter($centerId, $dto->agentUserIds, $dto->primaryUserId);
            }

            if (!empty($dto->customGroupIds) || !empty($dto->ldapGroupNames)) {
                $this->serviceCenterRepository->syncGroupsForCenter($centerId, $dto->customGroupIds, $dto->ldapGroupNames);
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'service_center',
                entityId:    $centerId,
                action:      'service_center_created',
                oldValues:   null,
                newValues:   [
                    'slug'             => $dto->slug,
                    'code_prefix'      => $dto->codePrefix,
                    'name'             => $dto->name,
                    'description'      => $dto->description,
                    'contact_email'    => $dto->contactEmail,
                    'is_confidential'  => $dto->isConfidential,
                    'is_active'        => $dto->isActive,
                    'is_csat_enabled'  => $dto->isCsatEnabled,
                    'agent_user_ids'   => $dto->agentUserIds,
                    'custom_group_ids' => $dto->customGroupIds,
                    'ldap_group_names' => $dto->ldapGroupNames,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getCenterById($centerId);
    }

    public function updateCenter(
        SaveServiceCenterDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): ServiceCenter {
        if ($dto->id === null || $dto->id <= 0) {
            throw new ValidationException('Ungültige Service-Center-ID.');
        }

        $existing = $this->getCenterById($dto->id);
        $this->validateSaveDto($dto, isCreate: false);

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->serviceCenterRepository->update($dto, $now);

            if (!empty($dto->agentUserIds)) {
                $this->serviceCenterRepository->syncAgentsForCenter($dto->id, $dto->agentUserIds, $dto->primaryUserId);
            }

            if (!empty($dto->customGroupIds) || !empty($dto->ldapGroupNames)) {
                $this->serviceCenterRepository->syncGroupsForCenter($dto->id, $dto->customGroupIds, $dto->ldapGroupNames);
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'service_center',
                entityId:    $dto->id,
                action:      'service_center_updated',
                oldValues:   [
                    'slug'            => $existing->slug,
                    'code_prefix'     => $existing->codePrefix,
                    'name'            => $existing->name,
                    'description'     => $existing->description,
                    'contact_email'   => $existing->contactEmail,
                    'is_confidential' => $existing->isConfidential,
                    'is_active'       => $existing->isActive,
                    'is_csat_enabled' => $existing->isCsatEnabled,
                ],
                newValues:   [
                    'slug'             => $dto->slug,
                    'code_prefix'      => $dto->codePrefix,
                    'name'             => $dto->name,
                    'description'      => $dto->description,
                    'contact_email'    => $dto->contactEmail,
                    'is_confidential'  => $dto->isConfidential,
                    'is_active'        => $dto->isActive,
                    'is_csat_enabled'  => $dto->isCsatEnabled,
                    'custom_group_ids' => $dto->customGroupIds,
                    'ldap_group_names' => $dto->ldapGroupNames,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getCenterById($dto->id);
    }

    // =========================================================================
    // 2. BEARBEITER-/GRUPPEN-ZUORDNUNG & AUSSERBETRIEBNAHME (DECOMMISSIONING)
    // =========================================================================

    /**
     * Synchronisiert sowohl direkte Bearbeiter als auch Gruppen (Custom & LDAP) eines Service-Centers.
     *
     * @param list<int> $agentUserIds
     * @param list<int> $customGroupIds
     * @param list<string> $ldapGroupNames
     */
    public function syncHandlers(
        int $centerId,
        array $agentUserIds,
        array $customGroupIds,
        array $ldapGroupNames,
        int $actorUserId,
        ?int $primaryUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $center = $this->getCenterById($centerId);
        $oldUserIds = $this->serviceCenterRepository->findAssignedUserIds($centerId);

        $this->pdo->beginTransaction();
        try {
            $this->serviceCenterRepository->syncAgentsForCenter($centerId, $agentUserIds, $primaryUserId);
            $this->serviceCenterRepository->syncGroupsForCenter($centerId, $customGroupIds, $ldapGroupNames);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'service_center',
                entityId:    $centerId,
                action:      'service_center_handlers_synced',
                oldValues:   [
                    'center_name' => $center->name,
                    'user_ids'    => $oldUserIds,
                ],
                newValues:   [
                    'center_name'      => $center->name,
                    'user_ids'         => array_values(array_unique($agentUserIds)),
                    'custom_group_ids' => array_values(array_unique($customGroupIds)),
                    'ldap_group_names' => array_values(array_unique($ldapGroupNames)),
                    'primary_user_id'  => $primaryUserId,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param list<int> $userIds
     */
    public function syncAgents(
        int $centerId,
        array $userIds,
        int $actorUserId,
        ?int $primaryUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $center = $this->getCenterById($centerId);
        $oldUserIds = $this->serviceCenterRepository->findAssignedUserIds($centerId);

        $this->pdo->beginTransaction();
        try {
            $this->serviceCenterRepository->syncAgentsForCenter($centerId, $userIds, $primaryUserId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'service_center',
                entityId:    $centerId,
                action:      'service_center_agents_synced',
                oldValues:   [
                    'center_name' => $center->name,
                    'user_ids'    => $oldUserIds,
                ],
                newValues:   [
                    'center_name'     => $center->name,
                    'user_ids'        => array_values(array_unique($userIds)),
                    'primary_user_id' => $primaryUserId,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Führt die Außerbetriebnahme eines Service-Centers durch.
     */
    public function decommissionCenter(
        DecommissionServiceCenterDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): ServiceCenter {
        $center = $this->getCenterById($dto->serviceCenterId);

        if ($center->isDecommissioned()) {
            throw new ValidationException("Das Service-Center '{$center->name}' ist bereits außer Betrieb genommen.");
        }

        // Mindestens ein aktives Service-Center muss verbleiben
        if ($this->serviceCenterRepository->countActive() <= 1) {
            throw new ValidationException("Das Service-Center kann nicht außer Betrieb genommen werden, da es das letzte aktive Service-Center ist.");
        }

        $openTicketCount = $this->serviceCenterRepository->getOpenTicketCountForCenter($dto->serviceCenterId);
        $reassignedCount = 0;

        if ($openTicketCount > 0) {
            if ($dto->targetCenterId === null || $dto->targetCenterId <= 0) {
                throw new ValidationException(
                    "Das Service-Center '{$center->name}' besitzt noch {$openTicketCount} offene(s) Ticket(s). " .
                    "Bitte wähle ein aktives Ziel-Service-Center zur Übernahme der offenen Tickets aus."
                );
            }

            if ($dto->targetCenterId === $dto->serviceCenterId) {
                throw new ValidationException("Das Ziel-Service-Center muss sich vom Quell-Service-Center unterscheiden.");
            }

            $targetCenter = $this->serviceCenterRepository->findById($dto->targetCenterId);
            if ($targetCenter === null || !$targetCenter->isActive) {
                throw new ValidationException("Das ausgewählte Ziel-Service-Center ist ungültig oder inaktiv.");
            }
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            if ($openTicketCount > 0 && $dto->targetCenterId !== null) {
                $reassignedCount = $this->serviceCenterRepository->reassignOpenTickets($dto->serviceCenterId, $dto->targetCenterId);
                $this->serviceCenterRepository->reassignCatalogItems($dto->serviceCenterId, $dto->targetCenterId);
            }

            $this->serviceCenterRepository->decommission(
                id:          $dto->serviceCenterId,
                actorUserId: $actorUserId,
                reason:      $dto->reason,
                nowUtc:      $now,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'service_center',
                entityId:    $dto->serviceCenterId,
                action:      'service_center_decommissioned',
                oldValues:   [
                    'is_active'         => true,
                    'open_ticket_count' => $openTicketCount,
                ],
                newValues:   [
                    'is_active'              => false,
                    'decommission_reason'    => $dto->reason,
                    'target_center_id'       => $dto->targetCenterId,
                    'reassigned_ticket_count'=> $reassignedCount,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getCenterById($dto->serviceCenterId);
    }

    /**
     * Reaktiviert ein außer Betrieb genommenes Service-Center.
     */
    public function reactivateCenter(
        int $centerId,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): ServiceCenter {
        $center = $this->getCenterById($centerId);

        if ($center->isActive) {
            throw new ValidationException("Das Service-Center '{$center->name}' ist bereits aktiv.");
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->serviceCenterRepository->reactivate($centerId, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'service_center',
                entityId:    $centerId,
                action:      'service_center_reactivated',
                oldValues:   [
                    'is_active' => false,
                ],
                newValues:   [
                    'is_active' => true,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getCenterById($centerId);
    }

    private function validateSaveDto(SaveServiceCenterDto $dto, bool $isCreate): void
    {
        $errors = [];

        $name = trim($dto->name);
        if (strlen($name) < 2 || strlen($name) > 100) {
            $errors['name'] = 'Der Name des Service-Centers muss zwischen 2 und 100 Zeichen lang sein.';
        }

        $slug = trim(strtolower($dto->slug));
        if (!preg_match('/^[a-z0-9_-]{2,50}$/', $slug)) {
            $errors['slug'] = 'Der technische Schlüssel (Slug) darf nur Kleinbuchstaben, Ziffern, Bindestriche und Unterstriche enthalten (2 bis 50 Zeichen).';
        } else {
            $existing = $this->serviceCenterRepository->findBySlug($slug);
            if ($existing !== null && ($isCreate || $existing->id !== $dto->id)) {
                $errors['slug'] = "Ein Service-Center mit dem Schlüssel '{$slug}' existiert bereits.";
            }
        }

        $codePrefix = trim(strtoupper($dto->codePrefix));
        if ($codePrefix === '' || strlen($codePrefix) > 10) {
            $errors['code_prefix'] = 'Das Kürzel muss zwischen 1 und 10 Zeichen lang sein.';
        }

        if ($dto->contactEmail !== null && trim($dto->contactEmail) !== '') {
            $email = trim($dto->contactEmail);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['contact_email'] = 'Bitte eine gültige Kontakt-E-Mail-Adresse angeben.';
            }
        }

        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }
    }
}
