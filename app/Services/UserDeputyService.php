<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveUserDeputyDto;
use App\Exceptions\ValidationException;
use App\Models\UserDeputy;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Domänen-Service für zeitgesteuerte Stellvertreter-Regelungen (Abwesenheits- und Genehmigungsvertretung) (F-018).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Verhindert Selbst-Vertretungen (`principalUserId === deputyUserId`), prüft Datumsintervalle (`valid_from <= valid_until`)
 *   und protokolliert jede Anlage oder Löschung einer Vertretung im Append-Only Audit-Trail (Architekturregel 5 & 7).
 */
final readonly class UserDeputyService
{
    public function __construct(
        private UserDeputyRepository $deputyRepository,
        private UserRepository $userRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private PDO $pdo,
    ) {}

    /**
     * @return list<UserDeputy>
     */
    public function getDeputiesForUser(int $userId): array
    {
        return $this->deputyRepository->findDeputiesForUser($userId, onlyActive: false);
    }

    /**
     * @return list<UserDeputy>
     */
    public function getPrincipalsForDeputy(int $deputyUserId): array
    {
        return $this->deputyRepository->findPrincipalsForDeputy($deputyUserId, onlyActive: false);
    }

    public function isDeputyFor(int $principalUserId, int $deputyUserId, ?DateTimeImmutable $date = null): bool
    {
        return $this->deputyRepository->isDeputyFor($principalUserId, $deputyUserId, $date ?? $this->clock->now());
    }

    public function addDeputy(
        SaveUserDeputyDto $dto,
        int $actorUserId,
        ?string $ipAddress = '127.0.0.1',
        ?string $userAgent = 'CLI/App',
    ): UserDeputy {
        if ($dto->userId <= 0 || $dto->deputyUserId <= 0) {
            throw new ValidationException('Ungültige Benutzerangaben für die Stellvertretung.');
        }

        if ($dto->userId === $dto->deputyUserId) {
            throw new ValidationException('Ein Benutzer kann sich nicht selbst als Stellvertreter hinterlegen.');
        }

        $principal = $this->userRepository->findById($dto->userId);
        if ($principal === null) {
            throw new ValidationException("Der zu vertretende Benutzer #{$dto->userId} existiert nicht.");
        }

        $deputy = $this->userRepository->findById($dto->deputyUserId);
        if ($deputy === null) {
            throw new ValidationException("Der gewählte Stellvertreter #{$dto->deputyUserId} existiert nicht.");
        }

        if (!$deputy->isActive) {
            throw new ValidationException('Ein inaktiver Benutzer kann nicht als Stellvertreter hinterlegt werden.');
        }

        // Datumsvalidierung falls angegeben
        if ($dto->validFrom !== null && $dto->validUntil !== null && $dto->validFrom !== '' && $dto->validUntil !== '') {
            if ($dto->validFrom > $dto->validUntil) {
                throw new ValidationException('Das Gültigkeitsende darf nicht vor dem Beginn liegen.');
            }
        }

        $existing = $this->deputyRepository->findByUserAndDeputy($dto->userId, $dto->deputyUserId);
        if ($existing !== null) {
            throw new ValidationException("Dieser Stellvertreter ist bereits für Benutzer {$principal->fullName()} hinterlegt.");
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $id = $this->deputyRepository->insert($dto, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user_deputy',
                entityId:    $id,
                action:      'user_deputy_created',
                oldValues:   null,
                newValues:   [
                    'user_id'        => $dto->userId,
                    'principal_name' => $principal->fullName(),
                    'deputy_user_id' => $dto->deputyUserId,
                    'deputy_name'    => $deputy->fullName(),
                    'valid_from'     => $dto->validFrom,
                    'valid_until'    => $dto->validUntil,
                    'is_active'      => $dto->isActive,
                ],
                ipAddress:   $ipAddress ?? '127.0.0.1',
                userAgent:   $userAgent ?? 'CLI/App',
            ));

            $this->pdo->commit();

            return $this->deputyRepository->findById($id) ?? throw new ValidationException('Stellvertreter konnte nicht geladen werden.');
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function toggleDeputy(
        int $id,
        int $userId,
        int $actorUserId,
        ?string $ipAddress = '127.0.0.1',
        ?string $userAgent = 'CLI/App',
    ): bool {
        $deputy = $this->deputyRepository->findById($id);
        if ($deputy === null || $deputy->userId !== $userId) {
            throw new ValidationException('Stellvertretung nicht gefunden.');
        }

        $now = $this->clock->now();
        $newActive = !$deputy->isActive;

        $this->pdo->beginTransaction();
        try {
            $this->deputyRepository->setActive($id, $userId, $newActive, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user_deputy',
                entityId:    $id,
                action:      'user_deputy_toggled',
                oldValues:   ['is_active' => $deputy->isActive],
                newValues:   ['is_active' => $newActive],
                ipAddress:   $ipAddress ?? '127.0.0.1',
                userAgent:   $userAgent ?? 'CLI/App',
            ));

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteDeputy(
        int $id,
        int $userId,
        int $actorUserId,
        ?string $ipAddress = '127.0.0.1',
        ?string $userAgent = 'CLI/App',
    ): bool {
        $deputy = $this->deputyRepository->findById($id);
        if ($deputy === null || $deputy->userId !== $userId) {
            throw new ValidationException('Stellvertretung nicht gefunden.');
        }

        $this->pdo->beginTransaction();
        try {
            $this->deputyRepository->delete($id, $userId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user_deputy',
                entityId:    $id,
                action:      'user_deputy_deleted',
                oldValues:   [
                    'user_id'        => $deputy->userId,
                    'deputy_user_id' => $deputy->deputyUserId,
                ],
                newValues:   null,
                ipAddress:   $ipAddress ?? '127.0.0.1',
                userAgent:   $userAgent ?? 'CLI/App',
            ));

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}

