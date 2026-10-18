<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\CreateHolidayDto;
use App\DTOs\CreateRoutingRuleDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateHolidayDto;
use App\DTOs\UpdateRoutingRuleDto;
use App\DTOs\UpdateSlaProfileDto;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\Urgency;
use App\Exceptions\ValidationException;
use App\Models\Holiday;
use App\Models\RoutingRule;
use App\Models\SlaProfile;
use App\Repositories\AuditLogRepository;
use App\Repositories\SlaRepository;
use App\Services\AuditLoggerService;
use App\Services\PriorityMatrixService;
use App\Services\SlaCalculatorService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockSlaRulesPdo')) {
    final class MockSlaRulesPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginTransactionCalls++; $this->inTx = true; return true; }
        public function commit(): bool { $this->commitCalls++; $this->inTx = false; return true; }
        public function rollBack(): bool { $this->rollBackCalls++; $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
    }
}

if (!class_exists('Tests\Unit\InMemorySlaRepository')) {
    final class InMemorySlaRepository extends SlaRepository
    {
        public ?array $customMatrix = null;
        /** @var array<int, SlaProfile> */
        public array $profiles = [];
        /** @var array<int, Holiday> */
        public array $holidays = [];
        public int $holidaySeq = 1;
        /** @var array<int, RoutingRule> */
        public array $routingRules = [];
        public int $ruleSeq = 1;

        public function __construct()
        {
            $now = new DateTimeImmutable('2026-10-18 10:00:00', new DateTimeZone('UTC'));
            $this->profiles[1] = new SlaProfile(
                id: 1,
                slug: 'sla-p1-24x7',
                name: 'Platin 24/7',
                priority: Priority::P1_CRITICAL,
                responseTimeMinutes: 15,
                resolutionTimeMinutes: 240,
                warningThresholdPercent: 75,
                timezone: 'Europe/Berlin',
                calendarCode: 'DE-BUND',
                is24x7: true,
                businessDays: [1, 2, 3, 4, 5, 6, 7],
                workStartTime: '00:00:00',
                workEndTime: '23:59:59',
                isActive: true,
                createdAt: $now,
                updatedAt: $now,
            );
            $this->profiles[2] = new SlaProfile(
                id: 2,
                slug: 'sla-p2-business',
                name: 'Gold Business',
                priority: Priority::P2_HIGH,
                responseTimeMinutes: 30,
                resolutionTimeMinutes: 240,
                warningThresholdPercent: 80,
                timezone: 'Europe/Berlin',
                calendarCode: 'DE-BUND',
                is24x7: false,
                businessDays: [1, 2, 3, 4, 5],
                workStartTime: '08:00:00',
                workEndTime: '17:00:00',
                isActive: true,
                createdAt: $now,
                updatedAt: $now,
            );
        }

        public function getPriorityMatrix(): ?array
        {
            return $this->customMatrix;
        }

        public function savePriorityMatrix(array $matrix, DateTimeImmutable $nowUtc): void
        {
            $this->customMatrix = $matrix;
        }

        public function resetPriorityMatrix(DateTimeImmutable $nowUtc): void
        {
            $this->customMatrix = null;
        }

        public function findProfileById(int $id): ?SlaProfile
        {
            return $this->profiles[$id] ?? null;
        }

        public function updateProfile(
            int $id,
            int $responseTimeMinutes,
            int $resolutionTimeMinutes,
            int $warningThresholdPercent,
            string $workStartTime,
            string $workEndTime,
            bool $is24x7,
            DateTimeImmutable $nowUtc,
            ?string $name = null,
            ?array $businessDays = null,
            ?string $timezone = null,
            ?string $calendarCode = null,
        ): bool {
            $p = $this->profiles[$id] ?? null;
            if ($p === null) return false;

            $this->profiles[$id] = new SlaProfile(
                id: $id,
                slug: $p->slug,
                name: $name ?? $p->name,
                priority: $p->priority,
                responseTimeMinutes: $responseTimeMinutes,
                resolutionTimeMinutes: $resolutionTimeMinutes,
                warningThresholdPercent: $warningThresholdPercent,
                timezone: $timezone ?? $p->timezone,
                calendarCode: $calendarCode ?? $p->calendarCode,
                is24x7: $is24x7,
                businessDays: $businessDays ?? $p->businessDays,
                workStartTime: $workStartTime,
                workEndTime: $workEndTime,
                isActive: $p->isActive,
                createdAt: $p->createdAt,
                updatedAt: $nowUtc,
            );
            return true;
        }

        public function insertHoliday(
            string $calendarCode,
            string $holidayDate,
            string $name,
            bool $isHalfDay,
            DateTimeImmutable $nowUtc,
        ): int {
            $id = $this->holidaySeq++;
            $this->holidays[$id] = new Holiday(
                id: $id,
                calendarCode: $calendarCode,
                holidayDate: $holidayDate,
                name: $name,
                isHalfDay: $isHalfDay,
                createdAt: $nowUtc,
            );
            return $id;
        }

        public function findHolidayById(int $id): ?Holiday
        {
            return $this->holidays[$id] ?? null;
        }

        public function updateHoliday(
            int $id,
            string $calendarCode,
            string $holidayDate,
            string $name,
            bool $isHalfDay,
        ): bool {
            if (!isset($this->holidays[$id])) return false;
            $this->holidays[$id] = new Holiday(
                id: $id,
                calendarCode: $calendarCode,
                holidayDate: $holidayDate,
                name: $name,
                isHalfDay: $isHalfDay,
                createdAt: $this->holidays[$id]->createdAt,
            );
            return true;
        }

        public function deleteHoliday(int $id): bool
        {
            if (isset($this->holidays[$id])) {
                unset($this->holidays[$id]);
                return true;
            }
            return false;
        }

        public function insertRoutingRule(
            string $name,
            ?string $matchCategory,
            ?string $matchCatalogSlug,
            ?int $targetServiceCenterId,
            ?int $targetAgentId,
            array $subtaskTemplates,
            int $priorityOrder,
            bool $isActive,
            DateTimeImmutable $nowUtc,
        ): int {
            $id = $this->ruleSeq++;
            $this->routingRules[$id] = new RoutingRule(
                id: $id,
                name: $name,
                matchCategory: $matchCategory,
                matchCatalogSlug: $matchCatalogSlug,
                targetAgentId: $targetAgentId,
                targetAgentName: null,
                subtaskTemplates: $subtaskTemplates,
                priorityOrder: $priorityOrder,
                isActive: $isActive,
                createdAt: $nowUtc,
                targetServiceCenterId: $targetServiceCenterId,
                targetServiceCenterName: null,
            );
            return $id;
        }

        public function findRoutingRuleById(int $id): ?RoutingRule
        {
            return $this->routingRules[$id] ?? null;
        }

        public function findAllRoutingRules(): array
        {
            return array_values($this->routingRules);
        }

        public function updateRoutingRule(
            int $id,
            string $name,
            ?string $matchCategory,
            ?string $matchCatalogSlug,
            ?int $targetServiceCenterId,
            ?int $targetAgentId,
            array $subtaskTemplates,
            int $priorityOrder,
            bool $isActive,
        ): bool {
            if (!isset($this->routingRules[$id])) return false;
            $existing = $this->routingRules[$id];
            $this->routingRules[$id] = new RoutingRule(
                id: $id,
                name: $name,
                matchCategory: $matchCategory,
                matchCatalogSlug: $matchCatalogSlug,
                targetAgentId: $targetAgentId,
                targetAgentName: null,
                subtaskTemplates: $subtaskTemplates,
                priorityOrder: $priorityOrder,
                isActive: $isActive,
                createdAt: $existing->createdAt,
                targetServiceCenterId: $targetServiceCenterId,
                targetServiceCenterName: null,
            );
            return true;
        }

        public function deleteRoutingRule(int $id): bool
        {
            if (isset($this->routingRules[$id])) {
                unset($this->routingRules[$id]);
                return true;
            }
            return false;
        }

        public function toggleRoutingRuleActive(int $id, bool $isActive): bool
        {
            if (!isset($this->routingRules[$id])) return false;
            $existing = $this->routingRules[$id];
            $this->routingRules[$id] = new RoutingRule(
                id: $id,
                name: $existing->name,
                matchCategory: $existing->matchCategory,
                matchCatalogSlug: $existing->matchCatalogSlug,
                targetAgentId: $existing->targetAgentId,
                targetAgentName: null,
                subtaskTemplates: $existing->subtaskTemplates,
                priorityOrder: $existing->priorityOrder,
                isActive: $isActive,
                createdAt: $existing->createdAt,
                targetServiceCenterId: $existing->targetServiceCenterId,
                targetServiceCenterName: null,
            );
            return true;
        }
    }
}

if (!class_exists('Tests\Unit\InMemorySlaAuditLogRepository')) {
    final class InMemorySlaAuditLogRepository extends AuditLogRepository
    {
        public array $logs = [];
        public function __construct() {}
        public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $createdAtUtc = null): int
        {
            $this->logs[] = $dto;
            return count($this->logs);
        }
    }
}

/**
 * Unit-Test-Suite für die erweiterten SLA-Regeln, konfigurierbare Prioritätsmatrix,
 * Feiertagsverwaltung (CRUD) und Weiterleitungsregeln (Routing Rules & Subtasks).
 */
final class SlaRulesAndCustomMatrixTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testDefaultPriorityMatrixCalculatesItilStandard();
        $this->testCustomPriorityMatrixPersistenceAndReset();
        $this->testCustomPriorityMatrixValidationThrowsOnInvalidValues();
        $this->testSlaProfileUpdateValidations();
        $this->testSlaProfileUpdatePersistenceWithBusinessDays();
        $this->testHolidayCrudOperationsAndValidations();
        $this->testRoutingRulesCrudAndSubtaskTemplates();

        echo "[OK] SlaRulesAndCustomMatrixTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testDefaultPriorityMatrixCalculatesItilStandard(): void
    {
        $clock = $this->createFixedClock('2026-10-18 10:00:00');
        $slaCalculator = new SlaCalculatorService($clock);
        $matrixService = new PriorityMatrixService($slaCalculator, $clock, null);

        // ITIL-Standard: Impact Critical + Urgency Critical => P1
        $this->assertSame(Priority::P1_CRITICAL, $matrixService->calculatePriority(Impact::CRITICAL, Urgency::CRITICAL));
        // Impact Low + Urgency Low => P4
        $this->assertSame(Priority::P4_LOW, $matrixService->calculatePriority(Impact::LOW, Urgency::LOW));
        // Impact Medium + Urgency High => P2
        $this->assertSame(Priority::P2_HIGH, $matrixService->calculatePriority(Impact::MEDIUM, Urgency::HIGH));

        $fullMatrix = $matrixService->getFullMatrix();
        $this->assertCount(4, $fullMatrix);
        $this->assertCount(4, $fullMatrix[Impact::CRITICAL->value]);
    }

    private function testCustomPriorityMatrixPersistenceAndReset(): void
    {
        $clock = $this->createFixedClock('2026-10-18 10:00:00');
        $slaRepo = new InMemorySlaRepository();
        $slaCalculator = new SlaCalculatorService($clock, $slaRepo);
        $matrixService = new PriorityMatrixService($slaCalculator, $clock, $slaRepo);

        // Vor Änderung: Low x Low = P4
        $this->assertSame(Priority::P4_LOW, $matrixService->calculatePriority(Impact::LOW, Urgency::LOW));

        // Benutzerdefinierte Matrix: Setze Low x Low auf P3_MEDIUM und Low x Medium auf P2_HIGH
        $custom = [];
        foreach (Impact::cases() as $imp) {
            foreach (Urgency::cases() as $urg) {
                $custom[$imp->value][$urg->value] = Priority::fromImpactAndUrgency($imp, $urg)->value;
            }
        }
        $custom[Impact::LOW->value][Urgency::LOW->value] = Priority::P3_MEDIUM->value;
        $custom[Impact::LOW->value][Urgency::MEDIUM->value] = Priority::P2_HIGH->value;

        $matrixService->saveCustomMatrix($custom, 1);

        // Nach Änderung:
        $this->assertSame(Priority::P3_MEDIUM, $matrixService->calculatePriority(Impact::LOW, Urgency::LOW));
        $this->assertSame(Priority::P2_HIGH, $matrixService->calculatePriority(Impact::LOW, Urgency::MEDIUM));

        // Reset auf ITIL-Standard:
        $matrixService->resetToDefaultMatrix(1);

        // Nach Reset: Wieder P4
        $this->assertSame(Priority::P4_LOW, $matrixService->calculatePriority(Impact::LOW, Urgency::LOW));
    }

    private function testCustomPriorityMatrixValidationThrowsOnInvalidValues(): void
    {
        $clock = $this->createFixedClock('2026-10-18 10:00:00');
        $slaRepo = new InMemorySlaRepository();
        $slaCalculator = new SlaCalculatorService($clock, $slaRepo);
        $matrixService = new PriorityMatrixService($slaCalculator, $clock, $slaRepo);

        $custom = [];
        foreach (Impact::cases() as $imp) {
            foreach (Urgency::cases() as $urg) {
                $custom[$imp->value][$urg->value] = 'invalid_priority';
            }
        }

        $threw = false;
        try {
            $matrixService->saveCustomMatrix($custom);
        } catch (InvalidArgumentException) {
            $threw = true;
        }

        $this->assertTrue($threw);
    }

    private function testSlaProfileUpdateValidations(): void
    {
        $clock = $this->createFixedClock('2026-10-18 10:00:00');
        $slaRepo = new InMemorySlaRepository();
        $auditLogger = new AuditLoggerService(new InMemorySlaAuditLogRepository(), $clock);
        $mockPdo = new MockSlaRulesPdo();
        $slaCalculator = new SlaCalculatorService(
            clock: $clock,
            slaRepository: $slaRepo,
            auditLogger: $auditLogger,
            pdo: $mockPdo,
        );

        // 1. Resolution time < Response time -> ValidationException
        $threw = false;
        try {
            $slaCalculator->updateSlaProfile(new UpdateSlaProfileDto(
                profileId: 1,
                responseTimeMinutes: 60,
                resolutionTimeMinutes: 30,
                warningThresholdPercent: 80,
                workStartTime: '08:00:00',
                workEndTime: '17:00:00',
                is24x7: false,
                actorUserId: 1,
            ));
        } catch (ValidationException) {
            $threw = true;
        }
        $this->assertTrue($threw);

        // 2. Startzeit >= Endzeit bei nicht-24/7 -> ValidationException
        $threw = false;
        try {
            $slaCalculator->updateSlaProfile(new UpdateSlaProfileDto(
                profileId: 1,
                responseTimeMinutes: 30,
                resolutionTimeMinutes: 120,
                warningThresholdPercent: 80,
                workStartTime: '18:00:00',
                workEndTime: '08:00:00',
                is24x7: false,
                actorUserId: 1,
            ));
        } catch (ValidationException) {
            $threw = true;
        }
        $this->assertTrue($threw);

        // 3. Ungültiger Wochentag (> 7) -> ValidationException
        $threw = false;
        try {
            $slaCalculator->updateSlaProfile(new UpdateSlaProfileDto(
                profileId: 1,
                responseTimeMinutes: 30,
                resolutionTimeMinutes: 120,
                warningThresholdPercent: 80,
                workStartTime: '08:00:00',
                workEndTime: '17:00:00',
                is24x7: false,
                actorUserId: 1,
                businessDays: [1, 2, 8],
            ));
        } catch (ValidationException) {
            $threw = true;
        }
        $this->assertTrue($threw);
    }

    private function testSlaProfileUpdatePersistenceWithBusinessDays(): void
    {
        $clock = $this->createFixedClock('2026-10-18 10:00:00');
        $slaRepo = new InMemorySlaRepository();
        $auditLogger = new AuditLoggerService(new InMemorySlaAuditLogRepository(), $clock);
        $mockPdo = new MockSlaRulesPdo();
        $slaCalculator = new SlaCalculatorService(
            clock: $clock,
            slaRepository: $slaRepo,
            auditLogger: $auditLogger,
            pdo: $mockPdo,
        );

        $updated = $slaCalculator->updateSlaProfile(new UpdateSlaProfileDto(
            profileId: 2,
            responseTimeMinutes: 45,
            resolutionTimeMinutes: 300,
            warningThresholdPercent: 70,
            workStartTime: '07:30:00',
            workEndTime: '16:30:00',
            is24x7: false,
            actorUserId: 1,
            name: 'Gold Extended Business Hours',
            businessDays: [1, 2, 3, 4, 5, 6],
            timezone: 'Europe/Berlin',
            calendarCode: 'DE-BY',
        ));

        $this->assertSame('Gold Extended Business Hours', $updated->name);
        $this->assertSame(45, $updated->responseTimeMinutes);
        $this->assertSame(300, $updated->resolutionTimeMinutes);
        $this->assertSame(70, $updated->warningThresholdPercent);
        $this->assertSame('07:30:00', $updated->workStartTime);
        $this->assertSame('16:30:00', $updated->workEndTime);
        $this->assertSame([1, 2, 3, 4, 5, 6], $updated->businessDays);
        $this->assertSame('DE-BY', $updated->calendarCode);
    }

    private function testHolidayCrudOperationsAndValidations(): void
    {
        $clock = $this->createFixedClock('2026-10-18 10:00:00');
        $slaRepo = new InMemorySlaRepository();
        $auditLogger = new AuditLoggerService(new InMemorySlaAuditLogRepository(), $clock);
        $mockPdo = new MockSlaRulesPdo();
        $slaCalculator = new SlaCalculatorService(
            clock: $clock,
            slaRepository: $slaRepo,
            auditLogger: $auditLogger,
            pdo: $mockPdo,
        );

        // 1. Create Holiday
        $id = $slaCalculator->createHoliday(new CreateHolidayDto(
            calendarCode: 'DE-BUND',
            holidayDate: '2026-12-24',
            name: 'Heiligabend',
            isHalfDay: true,
            actorUserId: 1,
        ));
        $this->assertGreaterThan(0, $id);

        // 2. Read Holiday
        $holiday = $slaCalculator->findHolidayById($id);
        $this->assertNotNull($holiday);
        $this->assertSame('Heiligabend', $holiday->name);
        $this->assertTrue($holiday->isHalfDay);

        // 3. Update Holiday
        $updated = $slaCalculator->updateHoliday(new UpdateHolidayDto(
            holidayId: $id,
            calendarCode: 'DE-BUND',
            holidayDate: '2026-12-24',
            name: 'Heiligabend (Halbtags)',
            isHalfDay: true,
            actorUserId: 1,
        ));
        $this->assertSame('Heiligabend (Halbtags)', $updated->name);

        // 4. Delete Holiday
        $deleted = $slaCalculator->deleteHoliday($id, 1);
        $this->assertTrue($deleted);
        $this->assertNull($slaCalculator->findHolidayById($id));

        // 5. Invalid date format throws ValidationException
        $threw = false;
        try {
            $slaCalculator->createHoliday(new CreateHolidayDto(
                calendarCode: 'DE-BUND',
                holidayDate: 'invalid-date',
                name: 'Test',
                isHalfDay: false,
                actorUserId: 1,
            ));
        } catch (ValidationException) {
            $threw = true;
        }
        $this->assertTrue($threw);
    }

    private function testRoutingRulesCrudAndSubtaskTemplates(): void
    {
        $clock = $this->createFixedClock('2026-10-18 10:00:00');
        $slaRepo = new InMemorySlaRepository();
        $auditLogger = new AuditLoggerService(new InMemorySlaAuditLogRepository(), $clock);
        $mockPdo = new MockSlaRulesPdo();
        $slaCalculator = new SlaCalculatorService(
            clock: $clock,
            slaRepository: $slaRepo,
            auditLogger: $auditLogger,
            pdo: $mockPdo,
        );

        // 1. Create Routing Rule with Subtask Templates
        $rule = $slaCalculator->createRoutingRule(new CreateRoutingRuleDto(
            name: 'Hardware-Ausfall Express',
            matchCategory: 'hardware',
            matchCatalogSlug: 'notebook-austausch',
            targetServiceCenterId: 1,
            targetAgentId: null,
            subtaskTemplates: [
                ['title' => 'Ersatzgerät aus Asset-Lager bereitstellen', 'assigned_group' => 'Workplace'],
                ['title' => 'Altgerät DSGVO-konform löschen', 'assigned_group' => 'SecOps'],
            ],
            priorityOrder: 5,
            isActive: true,
            actorUserId: 1,
        ));

        $this->assertSame('Hardware-Ausfall Express', $rule->name);
        $this->assertSame(5, $rule->priorityOrder);
        $this->assertTrue($rule->isActive);
        $this->assertCount(2, $rule->subtaskTemplates);
        $this->assertSame('Workplace', $rule->subtaskTemplates[0]['assigned_group']);

        // 2. Toggle Active
        $toggled = $slaCalculator->toggleRoutingRule($rule->id, false, 1);
        $this->assertFalse($toggled->isActive);

        // 3. Update Rule
        $updated = $slaCalculator->updateRoutingRule(new UpdateRoutingRuleDto(
            ruleId: $rule->id,
            name: 'Hardware-Ausfall Express V2',
            matchCategory: 'hardware',
            matchCatalogSlug: null,
            targetServiceCenterId: 1,
            targetAgentId: null,
            subtaskTemplates: [
                ['title' => 'Express-Versand vorbereiten', 'assigned_group' => 'Logistik'],
            ],
            priorityOrder: 2,
            isActive: true,
            actorUserId: 1,
        ));

        $this->assertSame('Hardware-Ausfall Express V2', $updated->name);
        $this->assertSame(2, $updated->priorityOrder);
        $this->assertTrue($updated->isActive);
        $this->assertCount(1, $updated->subtaskTemplates);

        // 4. Delete Rule
        $deleted = $slaCalculator->deleteRoutingRule($rule->id, 1);
        $this->assertTrue($deleted);
        $this->assertNull($slaCalculator->findRoutingRuleById($rule->id));
    }

    private function createFixedClock(string $timeString): ClockInterface
    {
        $fixed = new DateTimeImmutable($timeString, new DateTimeZone('UTC'));
        return new class($fixed) implements ClockInterface {
            public function __construct(private DateTimeImmutable $time) {}
            public function now(): DateTimeImmutable { return $this->time; }
        };
    }

    private function assertTrue(bool $condition, string $msg = 'Expected condition to be true'): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException($msg);
        }
    }

    private function assertFalse(bool $condition, string $msg = 'Expected condition to be false'): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException($msg);
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                ($msg !== '' ? $msg . ' - ' : '') . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
            );
        }
    }

    private function assertNotNull(mixed $actual, string $msg = 'Expected value not to be null'): void
    {
        $this->assertions++;
        if ($actual === null) {
            throw new RuntimeException($msg);
        }
    }

    private function assertNull(mixed $actual, string $msg = 'Expected value to be null'): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException($msg . ' - Got ' . var_export($actual, true));
        }
    }

    private function assertGreaterThan(int|float $expected, int|float $actual, string $msg = ''): void
    {
        $this->assertions++;
        if ($actual <= $expected) {
            throw new RuntimeException(
                ($msg !== '' ? $msg . ' - ' : '') . "Expected {$actual} > {$expected}"
            );
        }
    }

    private function assertCount(int $expectedCount, array $array, string $msg = ''): void
    {
        $this->assertions++;
        if (count($array) !== $expectedCount) {
            throw new RuntimeException(
                ($msg !== '' ? $msg . ' - ' : '') . 'Expected count ' . $expectedCount . ', got ' . count($array)
            );
        }
    }
}
