<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\AssignCiUserDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UnassignCiUserDto;
use App\Enums\CiStatus;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\CiUserAssignment;
use App\Models\ConfigurationItem;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiPolicyRepository;
use App\Repositories\CiUserAssignmentRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für persönliche Geräte-Zuordnungen und deren sichtbare Ausgabehistorie (F-126).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Trennt die persönliche Geräte-Ausgabe (`configuration_items.assigned_user_id`) strikt von den
 *   organisatorischen Governance-Stellen (*Fach-/Techn.-Verantwortlicher*, *Berechtigungsmanager*).
 * - Erzwingt genau einen aktiven Datensatz pro CI in `ci_user_assignments` (atomare Transaktion bei
 *   Neuzuweisung, Umzuweisung, Rücknahme und Ausmusterung) samt revisionssicherem Audit-Log.
 */
class CiAssignmentService
{
    private CmdbRepository $cmdbRepository;
    private CiUserAssignmentRepository $assignmentRepository;
    private UserRepository $userRepository;
    private AuditLogRepository $auditLogRepository;
    private ClockInterface $clock;

    public function __construct(
        private PDO $pdo,
        ?CmdbRepository $cmdbRepository = null,
        ?CiUserAssignmentRepository $assignmentRepository = null,
        ?UserRepository $userRepository = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?ClockInterface $clock = null,
    ) {
        $this->cmdbRepository       = $cmdbRepository ?? new CmdbRepository($this->pdo);
        $this->assignmentRepository = $assignmentRepository ?? new CiUserAssignmentRepository($this->pdo);
        $this->userRepository       = $userRepository ?? new UserRepository($this->pdo);
        $this->auditLogRepository   = $auditLogRepository ?? new AuditLogRepository($this->pdo);
        $this->clock                = $clock ?? new SystemClock();
    }

    public function getActiveAssignment(int $ciId): ?CiUserAssignment
    {
        return $this->assignmentRepository->findActiveByCiId($ciId);
    }

    /**
     * @return list<CiUserAssignment>
     */
    public function getHistory(int $ciId, int $limit = 10, int $offset = 0): array
    {
        return $this->assignmentRepository->findHistoryByCiId($ciId, $limit, $offset);
    }

    public function countHistory(int $ciId): int
    {
        return $this->assignmentRepository->countHistoryByCiId($ciId);
    }

    /**
     * Liefert die aktiv persönlich zugewiesenen CIs eines Benutzers inkl. Ausgabedatum (für Profil & Leaver).
     *
     * @return list<array{ci: ConfigurationItem, assigned_at: ?\DateTimeImmutable}>
     */
    public function getActiveAssignedCisForUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        $cis = $this->cmdbRepository->findAssignedToUser($userId, excludeDecommissioned: true);
        if ($cis === []) {
            return [];
        }
        $assignedAtMap = $this->assignmentRepository->findActiveAssignedAtMapForUser($userId);

        $rows = [];
        foreach ($cis as $ci) {
            $rows[] = [
                'ci'          => $ci,
                'assigned_at' => $assignedAtMap[$ci->id] ?? null,
            ];
        }
        return $rows;
    }

    /**
     * Weist ein CI persönlich einem aktiven Benutzer zu (oder weist es atomar um).
     */
    public function assignCiToUser(AssignCiUserDto $dto): CiUserAssignment
    {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if ($ci === null) {
            throw new NotFoundException(Translator::trans('cmdb.messages.ci_not_found'));
        }
        if ($ci->status === CiStatus::DECOMMISSIONED) {
            throw new ValidationException(Translator::trans('cmdb.assignments.errors.ci_decommissioned'));
        }

        $targetUser = $this->userRepository->findById($dto->userId);
        if ($targetUser === null || !$targetUser->isActive || $targetUser->isAnonymized) {
            throw new ValidationException(Translator::trans('cmdb.assignments.errors.invalid_user'), [
                'assigned_user_id' => Translator::trans('cmdb.assignments.errors.invalid_user'),
            ]);
        }

        $note = $dto->note !== null && trim($dto->note) !== '' ? trim($dto->note) : null;
        if ($note !== null && (function_exists('mb_strlen') ? mb_strlen($note, 'UTF-8') : strlen($note)) > 500) {
            throw new ValidationException(Translator::trans('cmdb.assignments.errors.note_too_long'), [
                'assignment_note' => Translator::trans('cmdb.assignments.errors.note_too_long'),
            ]);
        }

        $existingActive = $this->assignmentRepository->findActiveByCiId($dto->ciId);
        if ($ci->assignedUserId === $targetUser->id && $existingActive !== null && $existingActive->userId === $targetUser->id) {
            return $existingActive;
        }

        $nowUtc = $this->clock->now();
        $actorId = $dto->actorUserId > 0 ? $dto->actorUserId : null;
        $isReassignment = $ci->assignedUserId !== null || $existingActive !== null;

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            if ($existingActive !== null) {
                $autoReturnNote = Translator::trans('cmdb.assignments.reassigned_auto_note', [
                    'user' => $targetUser->fullName(),
                ]);
                $this->assignmentRepository->closeActiveByCiId(
                    ciId:               $dto->ciId,
                    unassignedByUserId: $actorId,
                    returnNote:         $autoReturnNote,
                    nowUtc:             $nowUtc,
                );
            }

            $newId = $this->assignmentRepository->insertAssignment(
                ciId:                    $dto->ciId,
                userId:                  $targetUser->id,
                userDisplayNameSnapshot: $targetUser->fullName(),
                assignedByUserId:        $actorId,
                assignNote:              $note,
                nowUtc:                  $nowUtc,
            );

            $this->cmdbRepository->updateAssignedUserId($dto->ciId, $targetUser->id, $nowUtc);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorId,
                entityType:  'configuration_item',
                entityId:    $dto->ciId,
                action:      $isReassignment ? 'ci_user_reassigned' : 'ci_user_assigned',
                oldValues:   [
                    'assigned_user_id'   => $ci->assignedUserId,
                    'assigned_user_name' => $ci->assignedUserName,
                ],
                newValues:   [
                    'assigned_user_id'   => $targetUser->id,
                    'assigned_user_name' => $targetUser->fullName(),
                    'assignment_id'      => $newId,
                    'note'               => $note,
                ],
                ipAddress:   $dto->ipAddress !== '' ? $dto->ipAddress : null,
                userAgent:   $dto->userAgent !== '' ? $dto->userAgent : null,
            ));

            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        if ($startedTx) {
            $this->reEvaluatePoliciesSafely($dto->ciId);
        }

        $active = $this->assignmentRepository->findActiveByCiId($dto->ciId);
        if ($active === null) {
            throw new \RuntimeException(Translator::trans('cmdb.assignments.errors.load_failed'));
        }
        return $active;
    }

    /**
     * Erfasst die Rücknahme einer persönlichen CI-Zuordnung.
     */
    public function unassignCiUser(UnassignCiUserDto $dto): void
    {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if ($ci === null) {
            throw new NotFoundException(Translator::trans('cmdb.messages.ci_not_found'));
        }

        $note = $dto->note !== null && trim($dto->note) !== '' ? trim($dto->note) : null;
        if ($note !== null && (function_exists('mb_strlen') ? mb_strlen($note, 'UTF-8') : strlen($note)) > 500) {
            throw new ValidationException(Translator::trans('cmdb.assignments.errors.note_too_long'), [
                'return_note' => Translator::trans('cmdb.assignments.errors.note_too_long'),
            ]);
        }

        $existingActive = $this->assignmentRepository->findActiveByCiId($dto->ciId);
        if ($ci->assignedUserId === null && $existingActive === null) {
            return;
        }

        $nowUtc = $this->clock->now();
        $actorId = $dto->actorUserId > 0 ? $dto->actorUserId : null;

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->assignmentRepository->closeActiveByCiId(
                ciId:               $dto->ciId,
                unassignedByUserId: $actorId,
                returnNote:         $note,
                nowUtc:             $nowUtc,
            );
            $this->cmdbRepository->updateAssignedUserId($dto->ciId, null, $nowUtc);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorId,
                entityType:  'configuration_item',
                entityId:    $dto->ciId,
                action:      'ci_user_unassigned',
                oldValues:   [
                    'assigned_user_id'   => $ci->assignedUserId,
                    'assigned_user_name' => $ci->assignedUserName ?? $existingActive?->userDisplayName,
                ],
                newValues:   [
                    'assigned_user_id' => null,
                    'return_note'      => $note,
                ],
                ipAddress:   $dto->ipAddress !== '' ? $dto->ipAddress : null,
                userAgent:   $dto->userAgent !== '' ? $dto->userAgent : null,
            ));

            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        if ($startedTx) {
            $this->reEvaluatePoliciesSafely($dto->ciId);
        }
    }

    /**
     * Hilfsmethode für Ausmusterung / Statuswechsel auf `decommissioned` innerhalb bestehender Transaktionen.
     */
    public function closeActiveAssignmentForDecommissioning(
        int $ciId,
        ?int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $existingActive = $this->assignmentRepository->findActiveByCiId($ciId);
        $ci = $this->cmdbRepository->findById($ciId);
        if ($existingActive === null && ($ci === null || $ci->assignedUserId === null)) {
            return;
        }

        $nowUtc = $this->clock->now();
        $returnNote = Translator::trans('cmdb.assignments.decommissioned_auto_note');

        $this->assignmentRepository->closeActiveByCiId($ciId, $actorUserId, $returnNote, $nowUtc);
        $this->cmdbRepository->updateAssignedUserId($ciId, null, $nowUtc);

        $this->auditLogRepository->record(new RecordAuditLogDto(
            actorUserId: $actorUserId !== null && $actorUserId > 0 ? $actorUserId : null,
            entityType:  'configuration_item',
            entityId:    $ciId,
            action:      'ci_user_unassigned',
            oldValues:   [
                'assigned_user_id'   => $ci?->assignedUserId ?? $existingActive?->userId,
                'assigned_user_name' => $ci?->assignedUserName ?? $existingActive?->userDisplayName,
            ],
            newValues:   [
                'assigned_user_id' => null,
                'return_note'      => $returnNote,
            ],
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        ));
    }

    /**
     * Nimmt alle noch aktiv persönlich zugewiesenen CIs eines Benutzers gebündelt zurück (z. B. beim Leaver/Offboarding).
     */
    public function unassignAllForUser(
        int $userId,
        ?string $returnNote = null,
        int $actorUserId = 0,
        string $ipAddress = '',
        string $userAgent = '',
    ): int {
        $cis = $this->cmdbRepository->findAssignedToUser($userId, excludeDecommissioned: false);
        if ($cis === []) {
            return 0;
        }

        $note = $returnNote !== null && trim($returnNote) !== ''
            ? trim($returnNote)
            : Translator::trans('cmdb.assignments.leaver_auto_note');

        $count = 0;
        foreach ($cis as $ci) {
            $this->unassignCiUser(new UnassignCiUserDto(
                ciId:        $ci->id,
                note:        $note,
                actorUserId: $actorUserId,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));
            $count++;
        }

        return $count;
    }

    private function reEvaluatePoliciesSafely(int $ciId): void
    {
        try {
            $policyService = new CiPolicyEvaluationService(
                $this->pdo,
                new CiPolicyRepository($this->pdo),
                $this->cmdbRepository,
                $this->auditLogRepository,
                $this->clock,
            );
            $policyService->evaluateForSingleCi($ciId);
        } catch (Throwable) {
            // Policy-Neubewertung darf Kernoperation niemals blockieren
        }
    }
}
