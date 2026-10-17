<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Events\Contracts\EventListenerInterface;
use App\Events\TicketCreatedEvent;
use App\Models\Ticket;
use App\Services\ImapIngestService;
use App\Services\PriorityMatrixService;
use App\Services\SlaCalculatorService;
use DateTimeImmutable;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Test-Suite für Meilenstein 3:
 * - ITIL v4 Prioritätsmatrix (Impact × Urgency -> Priority P1_CRITICAL..P4_LOW)
 * - Automatische SLA-Profil-Zuweisung und Fristenberechnung
 * - EventDispatcher (Observer-Pattern) Listener-Registrierung & Ausführung
 * - IMAP-E-Mail-Ingest: Loop-Protection (RFC 3834, Precedence, X-Loop, System-Mailer) & Thread-Matching
 */
final class PriorityMatrixTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testAllSixteenImpactUrgencyCombinations();
        $this->testAutomaticSlaProfileAssignmentAndDeadlines();
        $this->testEventDispatcherNotifiesRegisteredListenersInOrder();
        $this->testImapLoopProtectionDetectsAutomatedHeadersAndSystemSenders();
        $this->testImapSubjectThreadMatchingExtractsTicketNumber();

        echo "[OK] PriorityMatrixTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testAllSixteenImpactUrgencyCombinations(): void
    {
        $clock = $this->createFixedClock('2026-10-12 08:00:00');
        $slaCalculator = new SlaCalculatorService($clock, null);
        $matrixService = new PriorityMatrixService($slaCalculator, $clock, null);

        $expectedMatrix = [
            Impact::CRITICAL->value => [
                Urgency::CRITICAL->value => Priority::P1_CRITICAL,
                Urgency::HIGH->value     => Priority::P1_CRITICAL,
                Urgency::MEDIUM->value   => Priority::P2_HIGH,
                Urgency::LOW->value      => Priority::P2_HIGH,
            ],
            Impact::HIGH->value => [
                Urgency::CRITICAL->value => Priority::P1_CRITICAL,
                Urgency::HIGH->value     => Priority::P2_HIGH,
                Urgency::MEDIUM->value   => Priority::P2_HIGH,
                Urgency::LOW->value      => Priority::P3_MEDIUM,
            ],
            Impact::MEDIUM->value => [
                Urgency::CRITICAL->value => Priority::P2_HIGH,
                Urgency::HIGH->value     => Priority::P2_HIGH,
                Urgency::MEDIUM->value   => Priority::P3_MEDIUM,
                Urgency::LOW->value      => Priority::P3_MEDIUM,
            ],
            Impact::LOW->value => [
                Urgency::CRITICAL->value => Priority::P2_HIGH,
                Urgency::HIGH->value     => Priority::P3_MEDIUM,
                Urgency::MEDIUM->value   => Priority::P3_MEDIUM,
                Urgency::LOW->value      => Priority::P4_LOW,
            ],
        ];

        foreach (Impact::cases() as $impact) {
            foreach (Urgency::cases() as $urgency) {
                $expected = $expectedMatrix[$impact->value][$urgency->value];
                $actual   = $matrixService->calculatePriority($impact, $urgency);
                $this->assertSame(
                    $expected,
                    $actual,
                    "Matrix({$impact->value} x {$urgency->value}) muss {$expected->value} ergeben"
                );
            }
        }
    }

    private function testAutomaticSlaProfileAssignmentAndDeadlines(): void
    {
        // Montag, 12.10.2026 08:00 UTC (= 10:00 Europe/Berlin MESZ)
        $clock = $this->createFixedClock('2026-10-12 08:00:00');
        $slaCalculator = new SlaCalculatorService($clock, null);
        $matrixService = new PriorityMatrixService($slaCalculator, $clock, null);

        // 1. P1 (Critical x Critical) -> 24/7 SLA-Profil (15m Reaktion, 240m Lösung)
        $p1Result = $matrixService->determinePriorityAndSla(Impact::CRITICAL, Urgency::CRITICAL);
        $this->assertSame(Priority::P1_CRITICAL, $p1Result->priority, 'Critical x Critical muss P1_CRITICAL ergeben');
        $this->assertTrue($p1Result->slaProfile->is24x7, 'P1-Profil muss 24/7 aktiv sein');
        $this->assertSame(
            '2026-10-12 08:15:00',
            $p1Result->firstResponseDueAt->format('Y-m-d H:i:s'),
            'P1 Reaktionsziel muss +15 Minuten sein'
        );
        $this->assertSame(
            '2026-10-12 12:00:00',
            $p1Result->resolutionDueAt->format('Y-m-d H:i:s'),
            'P1 Lösungsziel muss +240 Minuten sein'
        );

        // 2. P3 (Low x Medium) -> 120m Reaktion (2h), 540m Lösung (9 Netto-Stunden = Mo 10:00..17:00 (7h) + Di 08:00..10:00 (2h) -> Di 08:00 UTC)
        $p3Result = $matrixService->determinePriorityAndSla(Impact::LOW, Urgency::MEDIUM);
        $this->assertSame(Priority::P3_MEDIUM, $p3Result->priority, 'Low x Medium muss P3_MEDIUM ergeben');
        $this->assertFalse($p3Result->slaProfile->is24x7, 'P3-Profil nutzt Geschäftszeiten');
        $this->assertSame(
            '2026-10-12 10:00:00',
            $p3Result->firstResponseDueAt->format('Y-m-d H:i:s'),
            'P3 Reaktionsziel (+2h ab 10:00 Lokalzeit) muss 12:00 Lokalzeit (10:00 UTC) sein'
        );
        $this->assertSame(
            '2026-10-13 08:00:00',
            $p3Result->resolutionDueAt->format('Y-m-d H:i:s'),
            'P3 Lösungsziel (+9 Netto-Stunden ab Mo 10:00 Lokalzeit) muss Di 10:00 Lokalzeit (08:00 UTC) sein'
        );
    }

    private function testEventDispatcherNotifiesRegisteredListenersInOrder(): void
    {
        $dispatcher = new EventDispatcher();
        $executionLog = [];

        $listenerA = new class($executionLog) implements EventListenerInterface {
            /** @param list<string> $log */
            public function __construct(private array &$log) {}
            public function handle(object $event): void
            {
                if ($event instanceof TicketCreatedEvent) {
                    $this->log[] = 'listener_a:' . $event->ticket->ticketNumber;
                }
            }
        };

        $listenerB = new class($executionLog) implements EventListenerInterface {
            /** @param list<string> $log */
            public function __construct(private array &$log) {}
            public function handle(object $event): void
            {
                if ($event instanceof TicketCreatedEvent) {
                    $this->log[] = 'listener_b:' . $event->ticket->priority->value;
                }
            }
        };

        $dispatcher->listen(TicketCreatedEvent::class, $listenerA);
        $dispatcher->listen(TicketCreatedEvent::class, $listenerB);

        $dummyTicket = new Ticket(
            id: 99,
            ticketNumber: 'INC-2026-00099',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 5,
            requesterName: 'Lisa Becker',
            requesterDepartment: 'Marketing',
            assignedAgentId: null,
            assignedAgentName: null,
            masterTicketId: null,
            title: 'Test-Incident für EventDispatcher',
            description: 'Testbeschreibung',
            category: 'Netzwerk & VPN',
            status: TicketStatus::NEW,
            impact: Impact::HIGH,
            urgency: Urgency::HIGH,
            priority: Priority::P2_HIGH,
            customFields: null,
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: new DateTimeImmutable('2026-10-12 08:00:00'),
            updatedAt: new DateTimeImmutable('2026-10-12 08:00:00'),
        );

        $dispatcher->dispatch(new TicketCreatedEvent(
            ticket: $dummyTicket,
            actorUserId: 5,
            occurredAt: new DateTimeImmutable('2026-10-12 08:00:00'),
        ));

        $this->assertSame(
            ['listener_a:INC-2026-00099', 'listener_b:p2_high'],
            $executionLog,
            'EventDispatcher muss alle registrierten Listener für TicketCreatedEvent in Registrierungsreihenfolge aufrufen'
        );
    }

    private function testImapLoopProtectionDetectsAutomatedHeadersAndSystemSenders(): void
    {
        $refClass = new \ReflectionClass(ImapIngestService::class);
        /** @var ImapIngestService $ingestService */
        $ingestService = $refClass->newInstanceWithoutConstructor();

        // 1. RFC 3834 Auto-Submitted Header
        $check1 = $ingestService->evaluateLoopProtectionHeaders(
            senderEmail: 'user@example.com',
            subject: 'Abwesenheitsnotiz: Out of Office',
            headers: ['Auto-Submitted' => 'auto-replied'],
        );
        $this->assertTrue($check1['suppressed'], 'Auto-Submitted: auto-replied muss von der Loop-Protection blockiert werden');

        // 2. Precedence: bulk / junk / auto_reply
        $check2 = $ingestService->evaluateLoopProtectionHeaders(
            senderEmail: 'newsletter@example.com',
            subject: 'Info',
            headers: ['Precedence' => 'bulk'],
        );
        $this->assertTrue($check2['suppressed'], 'Precedence: bulk muss von der Loop-Protection blockiert werden');

        // 3. System-Absender (MAILER-DAEMON / no-reply / eigene Systemadresse)
        $check3 = $ingestService->evaluateLoopProtectionHeaders(
            senderEmail: 'MAILER-DAEMON@mx.example.com',
            subject: 'Undelivered Mail Returned to Sender',
            headers: [],
        );
        $this->assertTrue($check3['suppressed'], 'MAILER-DAEMON muss von der Loop-Protection blockiert werden');

        // 4. Reguläre Benutzer-E-Mail darf NICHT blockiert werden
        $check4 = $ingestService->evaluateLoopProtectionHeaders(
            senderEmail: 'lisa.becker@serviceanker.local',
            subject: 'Re: [INC-2026-00001] VPN-Tunnel bricht ab',
            headers: ['Auto-Submitted' => 'no'],
        );
        $this->assertFalse($check4['suppressed'], 'Reguläre Kunden-E-Mail mit Auto-Submitted: no darf nicht blockiert werden');
    }

    private function testImapSubjectThreadMatchingExtractsTicketNumber(): void
    {
        $refClass = new \ReflectionClass(ImapIngestService::class);
        /** @var ImapIngestService $ingestService */
        $ingestService = $refClass->newInstanceWithoutConstructor();

        $this->assertSame(
            'INC-2026-00001',
            $ingestService->extractTicketNumberFromSubject('AW: [INC-2026-00001] VPN-Tunnel zur Zentrale bricht ab'),
            'Ticketnummer INC-2026-00001 muss aus Betreff mit Klammern extrahiert werden'
        );
        $this->assertSame(
            'SRQ-2026-00042',
            $ingestService->extractTicketNumberFromSubject('Rückfrage zu SRQ-2026-00042 (Onboarding)'),
            'Ticketnummer SRQ-2026-00042 muss auch ohne eckige Klammern erkannt werden'
        );
        $this->assertSame(
            null,
            $ingestService->extractTicketNumberFromSubject('Drucker im 2. OG streikt komplett'),
            'Betreff ohne Ticket-Referenz muss null liefern'
        );
    }

    private function createFixedClock(string $utcDateTime): ClockInterface
    {
        $fixed = new DateTimeImmutable($utcDateTime);
        return new class($fixed) implements ClockInterface {
            public function __construct(private readonly DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable
            {
                return $this->now;
            }
        };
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
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new PriorityMatrixTest())->runAll();
}
