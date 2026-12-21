<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\AuditLogFilterDto;
use App\DTOs\RecordAuditLogDto;
use App\Models\AuditLog;
use App\Repositories\AuditLogRepository;

/**
 * Zentrale Fassade für das revisionssichere Append-Only Audit-Log (Architekturregel 5).
 *
 * Versieht jeden neuen Revisions-Eintrag deterministisch mit dem aktuellen UTC-Zeitstempel
 * aus dem `ClockInterface` und delegiert an das `AuditLogRepository` (welches architektonisch
 * weder UPDATE- noch DELETE-Operationen zulässt).
 */
final readonly class AuditLoggerService
{
    public function __construct(
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock,
    ) {}

    public function record(RecordAuditLogDto $dto): int
    {
        return $this->auditLogRepository->insert($dto, $this->clock->now());
    }

    public function log(RecordAuditLogDto $dto): int
    {
        return $this->record($dto);
    }

    /**
     * @return list<AuditLog>
     */
    public function getLogs(AuditLogFilterDto $filter): array
    {
        return $this->auditLogRepository->findByFilter($filter);
    }

    /**
     * @return list<string>
     */
    public function getDistinctEntityTypes(): array
    {
        return $this->auditLogRepository->findDistinctEntityTypes();
    }

    /**
     * @return list<string>
     */
    public function getDistinctActions(): array
    {
        return $this->auditLogRepository->findDistinctActions();
    }

    public function countAll(): int
    {
        return $this->auditLogRepository->countAll();
    }

    public function countByFilter(AuditLogFilterDto $filter): int
    {
        return $this->auditLogRepository->countByFilter($filter);
    }

    /**
     * @return array{total: int, last_24h: int, unique_actors_30d: int, oldest_at: ?string}
     */
    public function getSummaryStats(): array
    {
        return $this->auditLogRepository->getSummaryStats($this->clock->now());
    }
}
