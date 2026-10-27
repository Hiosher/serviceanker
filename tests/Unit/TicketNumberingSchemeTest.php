<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Enums\TicketType;
use App\Repositories\TicketRepository;
use App\Services\ImapIngestService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockTicketNumberStatement')) {
    final class MockTicketNumberStatement extends PDOStatement
    {
        private array $results = [];
        private int $cursor = 0;

        public function __construct(private MockTicketNumberPdo $pdo, private string $query) {}

        public function execute(?array $params = null): bool
        {
            $params = $params ?? [];
            if (str_contains($this->query, 'SELECT `ticket_number`') && str_contains($this->query, '`tickets`')) {
                $pattern = (string) ($params[':pattern'] ?? '');
                $prefixPattern = rtrim($pattern, '%');

                $this->results = [];
                // Sortierte Rückgabe (id DESC)
                $reversed = array_reverse($this->pdo->tickets);
                foreach ($reversed as $row) {
                    $num = (string) ($row['ticket_number'] ?? '');
                    if ($prefixPattern === '' || str_starts_with($num, $prefixPattern)) {
                        $this->results[] = $num;
                    }
                }
            }
            return true;
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            return $this->results;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            return $this->results[$this->cursor++] ?? false;
        }
    }
}

if (!class_exists('Tests\Unit\MockTicketNumberPdo')) {
    final class MockTicketNumberPdo extends PDO
    {
        public array $tickets = [];
        public int $nextId = 1;

        public function __construct() {}

        public function prepare(string $query, array $options = []): PDOStatement
        {
            return new MockTicketNumberStatement($this, $query);
        }

        public function addTicket(string $ticketNumber): void
        {
            $id = $this->nextId++;
            $this->tickets[] = [
                'id'            => $id,
                'ticket_number' => $ticketNumber,
            ];
        }
    }
}

final class TicketNumberingSchemeTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testTicketRepositoryNextTicketNumber();
        $this->testSequenceIncrementsPerDayAndPrefix();
        $this->testImapSubjectExtractionSupport();

        echo "[OK] TicketNumberingSchemeTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException("Assertion failed: Expected " . var_export($expected, true) . ", got " . var_export($actual, true) . " - {$message}");
        }
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: Expected true, got false - {$message}");
        }
    }

    private function testTicketRepositoryNextTicketNumber(): void
    {
        $pdo = new MockTicketNumberPdo();
        $repo = new TicketRepository($pdo);
        $date = new DateTimeImmutable('2026-10-27 10:00:00', new DateTimeZone('UTC'));

        // 1. Initial nextTicketNumber für alle 4 geforderten Typen
        $srq1 = $repo->nextTicketNumber(TicketType::SERVICE_REQUEST->prefix(), $date);
        $this->assertSame('SRQ#2026-10-27-0001', $srq1, 'First Service Request format');

        $inc1 = $repo->nextTicketNumber(TicketType::INCIDENT->prefix(), $date);
        $this->assertSame('INC#2026-10-27-0001', $inc1, 'First Incident format');

        $chg1 = $repo->nextTicketNumber(TicketType::CHANGE->prefix(), $date);
        $this->assertSame('CHG#2026-10-27-0001', $chg1, 'First Change format');

        $irm1 = $repo->nextTicketNumber('IRM', $date);
        $this->assertSame('IRM#2026-10-27-0001', $irm1, 'First IRM-Auftrag format');

        $prb1 = $repo->nextTicketNumber(TicketType::PROBLEM->prefix(), $date);
        $this->assertSame('PRB#2026-10-27-0001', $prb1, 'First Problem format');
    }

    private function testSequenceIncrementsPerDayAndPrefix(): void
    {
        $pdo = new MockTicketNumberPdo();
        $repo = new TicketRepository($pdo);
        $day1 = new DateTimeImmutable('2026-10-27 08:00:00', new DateTimeZone('UTC'));
        $day2 = new DateTimeImmutable('2026-10-28 08:00:00', new DateTimeZone('UTC'));

        // Simuliere vorhandene Tickets am Tag 1
        $pdo->addTicket('INC#2026-10-27-0001');
        $pdo->addTicket('INC#2026-10-27-0002');
        $pdo->addTicket('SRQ#2026-10-27-0001');
        $pdo->addTicket('IRM#2026-10-27-0001');

        // Nächste Ticketnummern an Tag 1
        $nextIncDay1 = $repo->nextTicketNumber('INC', $day1);
        $this->assertSame('INC#2026-10-27-0003', $nextIncDay1, 'INC counts up to 0003 on day 1');

        $nextSrqDay1 = $repo->nextTicketNumber('SRQ', $day1);
        $this->assertSame('SRQ#2026-10-27-0002', $nextSrqDay1, 'SRQ counts up to 0002 on day 1');

        $nextIrmDay1 = $repo->nextTicketNumber('IRM', $day1);
        $this->assertSame('IRM#2026-10-27-0002', $nextIrmDay1, 'IRM counts up to 0002 on day 1');

        $nextChgDay1 = $repo->nextTicketNumber('CHG', $day1);
        $this->assertSame('CHG#2026-10-27-0001', $nextChgDay1, 'CHG starts at 0001 on day 1');

        // An Tag 2 beginnt die laufende Nummerierung wieder bei 0001
        $nextIncDay2 = $repo->nextTicketNumber('INC', $day2);
        $this->assertSame('INC#2026-10-28-0001', $nextIncDay2, 'INC resets to 0001 on day 2');

        $nextSrqDay2 = $repo->nextTicketNumber('SRQ', $day2);
        $this->assertSame('SRQ#2026-10-28-0001', $nextSrqDay2, 'SRQ resets to 0001 on day 2');
    }

    private function testImapSubjectExtractionSupport(): void
    {
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-27 12:00:00', new DateTimeZone('UTC'));
            }
        };

        $dummyPdo = new MockTicketNumberPdo();
        $dummyTicketRepo = new TicketRepository($dummyPdo);
        $dummyUserRepo = new class($dummyPdo) extends \App\Repositories\UserRepository {
            public function __construct(PDO $pdo) {}
        };
        $dummySlaRepo = new class($dummyPdo) extends \App\Repositories\SlaRepository {
            public function __construct(PDO $pdo) {}
        };
        $dummyAuditRepo = new class($dummyPdo) extends \App\Repositories\AuditLogRepository {
            public function __construct(PDO $pdo) {}
            public function insert(\App\DTOs\RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        };
        $dummyAuditLogger = new \App\Services\AuditLoggerService($dummyAuditRepo, $clock);
        $dummyDispatcher = new \App\Core\EventDispatcher();
        $dummyStateMachine = new \App\Services\TicketStateMachine();
        $dummyCatalogValidator = new \App\Services\ServiceCatalogValidator();
        $dummySlaCalc = new \App\Services\SlaCalculatorService($clock, $dummySlaRepo);
        $dummyPriorityMatrix = new \App\Services\PriorityMatrixService($dummySlaCalc, $clock);
        $dummyAttach = (new \ReflectionClass(\App\Services\AttachmentService::class))->newInstanceWithoutConstructor();

        $ticketService = new \App\Services\TicketService(
            pdo: $dummyPdo,
            ticketRepository: $dummyTicketRepo,
            userRepository: $dummyUserRepo,
            slaRepository: $dummySlaRepo,
            stateMachine: $dummyStateMachine,
            catalogValidator: $dummyCatalogValidator,
            priorityMatrix: $dummyPriorityMatrix,
            slaCalculator: $dummySlaCalc,
            attachmentService: $dummyAttach,
            auditLogger: $dummyAuditLogger,
            eventDispatcher: $dummyDispatcher,
            clock: $clock,
        );

        $ingestService = new ImapIngestService(
            ticketService: $ticketService,
            ticketRepository: $dummyTicketRepo,
            slaRepository: $dummySlaRepo,
            userRepository: $dummyUserRepo,
            clock: $clock,
        );

        // Test extractions mit neuem Format
        $this->assertSame('SRQ#2026-10-27-0042', $ingestService->extractTicketNumberFromSubject('Re: [SRQ#2026-10-27-0042] Neuer Laptop bestellt'));
        $this->assertSame('INC#2026-10-27-0001', $ingestService->extractTicketNumberFromSubject('WG: Störung [INC#2026-10-27-0001] Mailserver offline'));
        $this->assertSame('CHG#2026-10-27-0010', $ingestService->extractTicketNumberFromSubject('[CHG#2026-10-27-0010] Patchday Freigabe'));
        $this->assertSame('IRM#2026-10-27-0005', $ingestService->extractTicketNumberFromSubject('Statusmeldung zu [IRM#2026-10-27-0005] SAP-Rechte'));
        
        // Abwärtskompatibilität
        $this->assertSame('INC-2026-00001', $ingestService->extractTicketNumberFromSubject('[INC-2026-00001] Historisches Ticket'));
        $this->assertSame('REQ-2026-0002', $ingestService->extractTicketNumberFromSubject('[REQ-2026-0002] Altes IRM Ticket'));
    }
}
