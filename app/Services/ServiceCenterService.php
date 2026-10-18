<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveServiceCenterDto;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ServiceCenter;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Service für die Verwaltung von Service-Centern und Agent-Zuordnungen im ESM (F-002).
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
     * @return list<int>
     */
    public function getAssignedUserIds(int $centerId): array
    {
        return $this->serviceCenterRepository->findAssignedUserIds($centerId);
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

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'service_center',
                entityId:    $centerId,
                action:      'service_center_created',
                oldValues:   null,
                newValues:   [
                    'slug'            => $dto->slug,
                    'code_prefix'     => $dto->codePrefix,
                    'name'            => $dto->name,
                    'description'     => $dto->description,
                    'contact_email'   => $dto->contactEmail,
                    'is_confidential' => $dto->isConfidential,
                    'is_active'       => $dto->isActive,
                    'is_csat_enabled' => $dto->isCsatEnabled,
                    'agent_user_ids'  => $dto->agentUserIds,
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
                    'slug'            => $dto->slug,
                    'code_prefix'     => $dto->codePrefix,
                    'name'            => $dto->name,
                    'description'     => $dto->description,
                    'contact_email'   => $dto->contactEmail,
                    'is_confidential' => $dto->isConfidential,
                    'is_active'       => $dto->isActive,
                    'is_csat_enabled' => $dto->isCsatEnabled,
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
