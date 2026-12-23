<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmQueueAction;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmCertificationScheduleRepository;
use App\Repositories\IrmRepository;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Täglicher Lifecycle-Worker für befristete IRM-Direktzuweisungen und periodische
 * Rezertifizierungs-Turnusse (F-014 / F-037 / F-041 / F-105).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Prüft abgelaufene `valid_until`-Fristen aktiver Einzelberechtigungen, setzt diese
 *   atomar auf `PENDING_REVOCATION` und stellt einen `REVOKE`-Job in die Provisioning-Queue ein.
 * - Orchestriert über `IrmCertificationScheduleService` den täglichen Hybrid-Rezertifizierungslauf
 *   (Soll-Soll Auto-Start, Soll-Ist Snapshot-Erinnerung/Auto-Start, Deadline-Eskalationen).
 * - Revisionssichere Historisierung jedes Fristablaufs im Append-Only `audit_logs` (Architekturregel 5 & 7).
 */
final readonly class IrmLifecycleService
{
    public function __construct(
        private PDO $pdo,
        private IrmRepository $irmRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?IrmCertificationScheduleService $scheduleService = null,
    ) {}

    /**
     * Führt den täglichen Rezertifizierungs-Turnuslauf (Auto-Start, Erinnerungen, Eskalationen) aus (F-105).
     *
     * @return array{checked: int, started: int, awaiting_snapshot: int, blocked: int, emails_queued: int}
     */
    public function processScheduledCertifications(
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/IrmLifecycleWorker',
    ): array {
        $service = $this->scheduleService ?? new IrmCertificationScheduleService(
            pdo:                $this->pdo,
            scheduleRepository: new IrmCertificationScheduleRepository($this->pdo),
            irmRepository:      $this->irmRepository,
            cmdbRepository:     new CmdbRepository($this->pdo),
            userRepository:     new UserRepository($this->pdo),
            auditLogger:        $this->auditLogger,
            clock:              $this->clock,
        );

        return $service->processScheduledCertifications($ipAddress, $userAgent);
    }

    /**
     * Prüft abgelaufene Fristen von befristeten Direktzuweisungen und stößt das Deprovisioning an.
     *
     * @return array{expired: int, entitlement_ids: list<int>}
     */
    public function expireTemporaryEntitlements(
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/IrmLifecycleWorker',
    ): array {
        $today = $this->clock->now()->format('Y-m-d');
        $expiredList = $this->irmRepository->findExpiredActiveUserEntitlements($today);

        $expiredCount = 0;
        $entitlementIds = [];

        foreach ($expiredList as $ue) {
            $this->pdo->beginTransaction();
            try {
                $this->irmRepository->updateUserEntitlementStatus($ue->id, IrmEntitlementStatus::PENDING_REVOCATION);
                $this->irmRepository->insertQueueItem($ue->id, IrmQueueAction::REVOKE);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: null,
                    entityType:  'irm_user_entitlement',
                    entityId:    $ue->id,
                    action:      'irm_entitlement_expired',
                    oldValues:   ['status' => $ue->status->value, 'valid_until' => $ue->validUntil],
                    newValues:   [
                        'status'       => IrmEntitlementStatus::PENDING_REVOCATION->value,
                        'queue_action' => 'revoke',
                        'expired_at'   => $today,
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));

                $this->pdo->commit();
                $expiredCount++;
                $entitlementIds[] = $ue->id;
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                // Fehler protokollieren und mit nächstem Datensatz fortfahren
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: null,
                    entityType:  'irm_user_entitlement',
                    entityId:    $ue->id,
                    action:      'irm_entitlement_expiration_failed',
                    oldValues:   null,
                    newValues:   ['error' => $e->getMessage()],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));
            }
        }

        return [
            'expired'         => $expiredCount,
            'entitlement_ids' => $entitlementIds,
        ];
    }
}
