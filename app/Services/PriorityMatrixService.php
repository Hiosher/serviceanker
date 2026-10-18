<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\PriorityCalculationResultDto;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\Urgency;
use App\Models\Holiday;
use App\Models\SlaProfile;
use App\Repositories\SlaRepository;
use App\Services\AuditLoggerService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * ITIL v4 Prioritäts-Matrix & Automatische SLA-Profil-Zuweisung (Meilenstein 3).
 *
 * Berechnet deterministisch aus Auswirkung (Impact) und Dringlichkeit (Urgency)
 * die Ticket-Priorität (P1 bis P4), weist das korrespondierende SLA-Profil zu
 * und ermittelt über den SlaCalculatorService die initialen Netto-SLA-Fristen.
 */
final readonly class PriorityMatrixService
{
    public function __construct(
        private SlaCalculatorService $slaCalculator,
        private ClockInterface $clock,
        private ?SlaRepository $slaRepository = null,
        private ?AuditLoggerService $auditLogger = null,
    ) {}

    /**
     * Berechnet die ITIL-Priorität aus Auswirkung (Impact) und Dringlichkeit (Urgency).
     */
    public function calculatePriority(Impact $impact, Urgency $urgency): Priority
    {
        if (isset($this->slaRepository) && $this->slaRepository !== null) {
            $custom = $this->slaRepository->getPriorityMatrix();
            if ($custom !== null && isset($custom[$impact->value][$urgency->value])) {
                $val = $custom[$impact->value][$urgency->value];
                $priority = Priority::tryFrom((string) $val);
                if ($priority !== null) {
                    return $priority;
                }
            }
        }

        return Priority::fromImpactAndUrgency($impact, $urgency);
    }

    /**
     * @param array<string, array<string, string>> $matrix
     */
    public function saveCustomMatrix(array $matrix, ?int $userId = null): void
    {
        $sanitized = [];
        foreach (Impact::cases() as $impact) {
            foreach (Urgency::cases() as $urgency) {
                $val = $matrix[$impact->value][$urgency->value] ?? null;
                $priority = is_string($val) ? Priority::tryFrom($val) : null;
                if ($priority === null) {
                    throw new InvalidArgumentException("Ungültige Priorität für {$impact->value}/{$urgency->value}: {$val}");
                }
                $sanitized[$impact->value][$urgency->value] = $priority->value;
            }
        }

        if (isset($this->slaRepository) && $this->slaRepository !== null) {
            $this->slaRepository->savePriorityMatrix($sanitized, $this->clock->now());
        }

        if (isset($this->auditLogger) && $this->auditLogger !== null) {
            $this->auditLogger->log(
                action: 'sla.matrix.updated',
                entityType: 'system_settings',
                entityId: 'sla_priority_matrix',
                userId: $userId,
                details: ['matrix' => $sanitized],
            );
        }
    }

    public function resetToDefaultMatrix(?int $userId = null): void
    {
        if (isset($this->slaRepository) && $this->slaRepository !== null) {
            $this->slaRepository->resetPriorityMatrix($this->clock->now());
        }

        if (isset($this->auditLogger) && $this->auditLogger !== null) {
            $this->auditLogger->log(
                action: 'sla.matrix.reset',
                entityType: 'system_settings',
                entityId: 'sla_priority_matrix',
                userId: $userId,
            );
        }
    }

    /**
     * Gibt die vollständige 4x4 ITIL-Prioritäts-Matrix zurück.
     *
     * @return array<string, array<string, Priority>>
     */
    public function getFullMatrix(): array
    {
        $matrix = [];
        foreach (Impact::cases() as $impact) {
            foreach (Urgency::cases() as $urgency) {
                $matrix[$impact->value][$urgency->value] = $this->calculatePriority($impact, $urgency);
            }
        }

        return $matrix;
    }

    /**
     * Ermittelt das aktive SLA-Profil für eine gegebene Priorität (aus der Datenbank
     * oder über das definierte ITIL-Standardprofil als Fallback).
     */
    public function resolveSlaProfileForPriority(Priority $priority): SlaProfile
    {
        if ($this->slaRepository !== null) {
            $dbProfile = $this->slaRepository->findActiveProfileByPriority($priority);
            if ($dbProfile !== null) {
                return $dbProfile;
            }
        }

        return $this->buildDefaultProfileForPriority($priority);
    }

    /**
     * Berechnet Priorität, SLA-Profil sowie Netto-Reaktions- und Netto-Lösungsfrist
     * in einem einzigen typsicheren Aufruf.
     *
     * @param list<Holiday>|null $holidays
     */
    public function determinePriorityAndSla(
        Impact $impact,
        Urgency $urgency,
        ?DateTimeImmutable $referenceTimeUtc = null,
        ?array $holidays = null,
    ): PriorityCalculationResultDto {
        $priority   = $this->calculatePriority($impact, $urgency);
        $slaProfile = $this->resolveSlaProfileForPriority($priority);
        $startUtc   = ($referenceTimeUtc ?? $this->clock->now())->setTimezone(new DateTimeZone('UTC'));

        if ($holidays === null && $this->slaRepository !== null) {
            $holidays = $this->slaRepository->findHolidaysByCalendar($slaProfile->calendarCode);
        }
        $holidays ??= [];

        $firstResponseDueAt = $this->slaCalculator->calculateDueAt(
            startUtc:   $startUtc,
            netMinutes: $slaProfile->responseTimeMinutes,
            profile:    $slaProfile,
            holidays:   $holidays,
        );

        $resolutionDueAt = $this->slaCalculator->calculateDueAt(
            startUtc:   $startUtc,
            netMinutes: $slaProfile->resolutionTimeMinutes,
            profile:    $slaProfile,
            holidays:   $holidays,
        );

        return new PriorityCalculationResultDto(
            impact:             $impact,
            urgency:            $urgency,
            priority:           $priority,
            slaProfile:         $slaProfile,
            firstResponseDueAt: $firstResponseDueAt,
            resolutionDueAt:    $resolutionDueAt,
        );
    }

    private function buildDefaultProfileForPriority(Priority $priority): SlaProfile
    {
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));

        return match ($priority) {
            Priority::P1_CRITICAL => new SlaProfile(
                id:                      1,
                slug:                    'sla-p1-24x7',
                name:                    'Platin 24/7 Major Incident (P1 Kritisch)',
                priority:                Priority::P1_CRITICAL,
                responseTimeMinutes:     15,
                resolutionTimeMinutes:   240,
                warningThresholdPercent: 75,
                timezone:                'Europe/Berlin',
                calendarCode:            'DE-BUND',
                is24x7:                  true,
                businessDays:            [1, 2, 3, 4, 5, 6, 7],
                workStartTime:           '00:00:00',
                workEndTime:             '23:59:59',
                isActive:                true,
                createdAt:               $now,
                updatedAt:               $now,
            ),
            Priority::P2_HIGH => new SlaProfile(
                id:                      2,
                slug:                    'sla-p2-business',
                name:                    'Gold Business Hours (P2 Hoch)',
                priority:                Priority::P2_HIGH,
                responseTimeMinutes:     30,
                resolutionTimeMinutes:   240,
                warningThresholdPercent: 80,
                timezone:                'Europe/Berlin',
                calendarCode:            'DE-BUND',
                is24x7:                  false,
                businessDays:            [1, 2, 3, 4, 5],
                workStartTime:           '08:00:00',
                workEndTime:             '17:00:00',
                isActive:                true,
                createdAt:               $now,
                updatedAt:               $now,
            ),
            Priority::P3_MEDIUM => new SlaProfile(
                id:                      3,
                slug:                    'sla-p3-standard',
                name:                    'Silber Standard Service (P3 Mittel)',
                priority:                Priority::P3_MEDIUM,
                responseTimeMinutes:     120,
                resolutionTimeMinutes:   540,
                warningThresholdPercent: 80,
                timezone:                'Europe/Berlin',
                calendarCode:            'DE-BUND',
                is24x7:                  false,
                businessDays:            [1, 2, 3, 4, 5],
                workStartTime:           '08:00:00',
                workEndTime:             '17:00:00',
                isActive:                true,
                createdAt:               $now,
                updatedAt:               $now,
            ),
            Priority::P4_LOW => new SlaProfile(
                id:                      4,
                slug:                    'sla-p4-low',
                name:                    'Bronze Standard (P4 Niedrig)',
                priority:                Priority::P4_LOW,
                responseTimeMinutes:     240,
                resolutionTimeMinutes:   1620,
                warningThresholdPercent: 85,
                timezone:                'Europe/Berlin',
                calendarCode:            'DE-BUND',
                is24x7:                  false,
                businessDays:            [1, 2, 3, 4, 5],
                workStartTime:           '08:00:00',
                workEndTime:             '17:00:00',
                isActive:                true,
                createdAt:               $now,
                updatedAt:               $now,
            ),
        };
    }
}
