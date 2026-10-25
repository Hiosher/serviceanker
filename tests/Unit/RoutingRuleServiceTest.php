<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\SystemClock;
use App\DTOs\CreateRoutingRuleDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateRoutingRuleDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\RoutingRule;
use App\Repositories\AuditLogRepository;
use App\Repositories\SlaRepository;
use App\Services\AuditLoggerService;
use App\Services\RoutingRuleService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockRoutingPdo')) {
    final class MockRoutingPdo extends PDO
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

if (!class_exists('Tests\Unit\InMemoryRoutingSlaRepository')) {
    final class InMemoryRoutingSlaRepository extends SlaRepository
    {
        /** @var array<int, RoutingRule> */
        public array $routingRules = [];
        public int $ruleSeq = 1;

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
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
                id:                     $id,
                name:                   $name,
                matchCategory:          $matchCategory,
                matchCatalogSlug:       $matchCatalogSlug,
                targetServiceCenterId:  $targetServiceCenterId,
                targetServiceCenterName: $targetServiceCenterId !== null ? "Center {$targetServiceCenterId}" : null,
                targetAgentId:          $targetAgentId,
                targetAgentName:        $targetAgentId !== null ? "Agent {$targetAgentId}" : null,
                subtaskTemplates:       $subtaskTemplates,
                priorityOrder:          $priorityOrder,
                isActive:               $isActive,
                createdAt:              $nowUtc,
            );
            return $id;
        }

        public function findRoutingRuleById(int $id): ?RoutingRule
        {
            return $this->routingRules[$id] ?? null;
        }

        public function findAllRoutingRules(): array
        {
            $list = array_values($this->routingRules);
            usort($list, fn(RoutingRule $a, RoutingRule $b): int => $a->priorityOrder <=> $b->priorityOrder);
            return $list;
        }

        public function findActiveRoutingRules(): array
        {
            $active = array_filter($this->routingRules, fn(RoutingRule $r): bool => $r->isActive);
            usort($active, fn(RoutingRule $a, RoutingRule $b): int => $a->priorityOrder <=> $b->priorityOrder);
            return array_values($active);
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
            if (!isset($this->routingRules[$id])) {
                return false;
            }
            $existing = $this->routingRules[$id];
            $this->routingRules[$id] = new RoutingRule(
                id:                     $id,
                name:                   $name,
                matchCategory:          $matchCategory,
                matchCatalogSlug:       $matchCatalogSlug,
                targetServiceCenterId:  $targetServiceCenterId,
                targetServiceCenterName: $targetServiceCenterId !== null ? "Center {$targetServiceCenterId}" : null,
                targetAgentId:          $targetAgentId,
                targetAgentName:        $targetAgentId !== null ? "Agent {$targetAgentId}" : null,
                subtaskTemplates:       $subtaskTemplates,
                priorityOrder:          $priorityOrder,
                isActive:               $isActive,
                createdAt:              $existing->createdAt,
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
            if (!isset($this->routingRules[$id])) {
                return false;
            }
            $r = $this->routingRules[$id];
            $this->routingRules[$id] = new RoutingRule(
                id:                     $r->id,
                name:                   $r->name,
                matchCategory:          $r->matchCategory,
                matchCatalogSlug:       $r->matchCatalogSlug,
                targetServiceCenterId:  $r->targetServiceCenterId,
                targetServiceCenterName: $r->targetServiceCenterName,
                targetAgentId:          $r->targetAgentId,
                targetAgentName:        $r->targetAgentName,
                subtaskTemplates:       $r->subtaskTemplates,
                priorityOrder:          $r->priorityOrder,
                isActive:               $isActive,
                createdAt:              $r->createdAt,
            );
            return true;
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryRoutingAuditRepo')) {
    final class InMemoryRoutingAuditRepo extends AuditLogRepository
    {
        /** @var list<RecordAuditLogDto> */
        public array $logs = [];

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
        }

        public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $createdAtUtc = null): int
        {
            $this->logs[] = $dto;
            return count($this->logs);
        }
    }
}

final class RoutingRuleServiceTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $pdo = new MockRoutingPdo();
        $slaRepo = new InMemoryRoutingSlaRepository($pdo);
        $auditRepo = new InMemoryRoutingAuditRepo($pdo);
        $clock = new SystemClock();
        $auditLogger = new AuditLoggerService($auditRepo, $clock);

        $service = new RoutingRuleService($slaRepo, $auditLogger, $pdo, $clock);

        // 1. Initial empty
        $this->assertSame(0, count($service->listAllRoutingRules()), 'Initial rules list is empty');

        // 2. Create rule
        $createDto = new CreateRoutingRuleDto(
            name:                  'Netzwerk Routing',
            matchCategory:         'network',
            matchCatalogSlug:      null,
            targetServiceCenterId: 2,
            targetAgentId:         5,
            subtaskTemplates:      [
                ['title' => 'Port prüfen', 'assigned_group' => 'NetOps'],
            ],
            priorityOrder:         10,
            isActive:              true,
            actorUserId:           1,
            ipAddress:             '127.0.0.1',
            userAgent:             'PHPUnit',
        );

        $rule = $service->createRoutingRule($createDto);
        $this->assertSame('Netzwerk Routing', $rule->name, 'Rule name saved');
        $this->assertSame('network', $rule->matchCategory, 'Match category saved');
        $this->assertSame(2, $rule->targetServiceCenterId, 'Target SC saved');
        $this->assertSame(5, $rule->targetAgentId, 'Target Agent saved');
        $this->assertTrue($rule->isActive, 'Rule is active');
        $this->assertSame(1, count($rule->subtaskTemplates), 'Subtask templates count');
        $this->assertSame('Port prüfen', $rule->subtaskTemplates[0]['title'], 'Subtask title');
        $this->assertSame('NetOps', $rule->subtaskTemplates[0]['assigned_group'], 'Subtask group');

        // Verify audit log
        $this->assertSame(1, count($auditRepo->logs), 'Audit log entry created');
        $this->assertSame('routing_rule_created', $auditRepo->logs[0]->action, 'Audit action is routing_rule_created');

        // 3. Find and list
        $found = $service->findRoutingRuleById($rule->id);
        $this->assertNotNull($found, 'Found created rule by ID');
        $this->assertSame(1, count($service->listActiveRoutingRules()), '1 active rule listed');

        // 4. Toggle active
        $toggled = $service->toggleRoutingRule($rule->id, false, 1);
        $this->assertFalse($toggled->isActive, 'Rule is now inactive');
        $this->assertSame(0, count($service->listActiveRoutingRules()), '0 active rules listed');
        $this->assertSame(1, count($service->listAllRoutingRules()), '1 total rule listed');

        // 5. Update rule
        $updateDto = new UpdateRoutingRuleDto(
            ruleId:                $rule->id,
            name:                  'Netzwerk & VPN Routing',
            matchCategory:         'vpn',
            matchCatalogSlug:      'vpn-access',
            targetServiceCenterId: 3,
            targetAgentId:         null,
            subtaskTemplates:      [
                ['title' => 'Token zuweisen', 'assigned_group' => 'Security'],
            ],
            priorityOrder:         5,
            isActive:              true,
            actorUserId:           1,
        );

        $updated = $service->updateRoutingRule($updateDto);
        $this->assertSame('Netzwerk & VPN Routing', $updated->name, 'Updated rule name');
        $this->assertSame('vpn-access', $updated->matchCatalogSlug, 'Updated catalog slug');
        $this->assertSame(5, $updated->priorityOrder, 'Updated priority order');
        $this->assertTrue($updated->isActive, 'Updated is active');

        // 6. Delete rule
        $deleted = $service->deleteRoutingRule($rule->id, 1);
        $this->assertTrue($deleted, 'Rule deleted successfully');
        $this->assertNull($service->findRoutingRuleById($rule->id), 'Rule no longer found');
        $this->assertSame(0, count($service->listAllRoutingRules()), 'List empty after delete');

        // 7. Validation: empty name throws
        $invalidDto = new CreateRoutingRuleDto(
            name: '   ',
        );
        $exceptionThrown = false;
        try {
            $service->createRoutingRule($invalidDto);
        } catch (ValidationException) {
            $exceptionThrown = true;
        }
        $this->assertTrue($exceptionThrown, 'Empty rule name throws ValidationException');

        // 8. NotFoundException on update/delete nonexistent
        $notFoundThrown = false;
        try {
            $service->deleteRoutingRule(9999);
        } catch (NotFoundException) {
            $notFoundThrown = true;
        }
        $this->assertTrue($notFoundThrown, 'Deleting nonexistent rule throws NotFoundException');

        echo "[OK] RoutingRuleServiceTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                "Assertion fehlgeschlagen: %s (Erwartet: %s, Erhalten: %s)",
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist nicht null)");
        }
    }

    private function assertNotNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual === null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist null)");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new RoutingRuleServiceTest())->runAll();
}
