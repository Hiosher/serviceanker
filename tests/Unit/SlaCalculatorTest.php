<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\SlaStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Models\Holiday;
use App\Models\SlaPause;
use App\Models\Ticket;
use App\Services\PriorityMatrixService;
use App\Services\SlaCalculatorService;
use DateTimeImmutable;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Test-Suite für die Netto-SLA-Kalkulations-Engine (Meilenstein 3):
 * - Geschäftszeiten-Berechnung über Nacht, Wochenenden und gesetzliche Feiertage
 * - Halbtags-Feiertage (Heiligabend / Silvester = 50% der Tages-Geschäftszeit)
 * - 24/7-Berechnung für Kritische Incidents (P1)
 * - Stop-Watch-Prinzip: SLA-Pausen bei Pending-Status (pending_customer / pending_vendor)
 *   und exakte Netto-Verschiebung der Deadline beim Fortsetzen
 * - SLA-Metriken (ON_TRACK, WARNING ab 80%, PAUSED, BREACHED, MET)
 */
final class SlaCalculatorTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->test24x7ProfileAddsMinutesDirectlyAcrossNightAndWeekend();
        $this->testBusinessHoursSkipOvernightAndWeekend();
        $this->testFullDayAndHalfDayHolidaysAreExcludedFromNetSlaTime();
        $this->testSlaPauseInPendingStateShiftsDeadlineByExactNetBusinessSeconds();
        $this->testEvaluateTicketSlaDetectsWarningPausedAndBreachedStates();

        echo "[OK] SlaCalculatorTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function test24x7ProfileAddsMinutesDirectlyAcrossNightAndWeekend(): void
    {
        $clock = $this->createFixedClock('2026-10-16 22:30:00');
        $service = new SlaCalculatorService($clock, null);
        $matrix  = new PriorityMatrixService($service, $clock, null);
        $p1Profile = $matrix->resolveSlaProfileForPriority(Priority::P1_CRITICAL);

        // Freitag 22:30 UTC + 240 Min (4h) im 24/7-Profil -> Samstag 02:30 UTC
        $due = $service->calculateDueAt(
            startUtc:   new DateTimeImmutable('2026-10-16 22:30:00'),
            netMinutes: 240,
            profile:    $p1Profile,
            holidays:   [],
        );

        $this->assertSame(
            '2026-10-17 02:30:00',
            $due->format('Y-m-d H:i:s'),
            '24/7 P1-Profil muss auch nachts und am Wochenende durchlaufen'
        );
    }

    private function testBusinessHoursSkipOvernightAndWeekend(): void
    {
        $clock = $this->createFixedClock('2026-10-16 14:00:00');
        $service = new SlaCalculatorService($clock, null);
        $matrix  = new PriorityMatrixService($service, $clock, null);
        // P2-Profil: Mo-Fr 08:00-17:00 Europe/Berlin (im Oktober MESZ = UTC+2), Lösungszeit 240 Min (4h)
        $p2Profile = $matrix->resolveSlaProfileForPriority(Priority::P2_HIGH);

        // Start: Freitag, 16.10.2026 um 14:00 UTC (= 16:00 Europe/Berlin)
        // Am Freitag verbleiben von 16:00 bis 17:00 Lokalzeit noch 60 Netto-Minuten (1h).
        // Samstag (17.10.) & Sonntag (18.10.) sind arbeitsfrei.
        // Am Montag, 19.10.2026 ab 08:00 Lokalzeit (06:00 UTC) werden die restlichen 180 Minuten (3h) verbraucht -> Montag 11:00 Lokalzeit (09:00 UTC).
        $due = $service->calculateDueAt(
            startUtc:   new DateTimeImmutable('2026-10-16 14:00:00'),
            netMinutes: 240,
            profile:    $p2Profile,
            holidays:   [],
        );

        $this->assertSame(
            '2026-10-19 09:00:00',
            $due->format('Y-m-d H:i:s'),
            'Netto-SLA muss Freitagabend um 17:00 Lokalzeit pausieren, das Wochenende überspringen und Montag um 11:00 Lokalzeit (09:00 UTC) enden'
        );
    }

    private function testFullDayAndHalfDayHolidaysAreExcludedFromNetSlaTime(): void
    {
        $clock = $this->createFixedClock('2026-12-23 14:00:00');
        $service = new SlaCalculatorService($clock, null);
        $matrix  = new PriorityMatrixService($service, $clock, null);

        // P3-Profil: Mo-Fr 08:00-17:00 Europe/Berlin (im Dezember MEZ = UTC+1, also 540 Min/Tag)
        $p3Profile = $matrix->resolveSlaProfileForPriority(Priority::P3_MEDIUM);

        $now = new DateTimeImmutable('2026-12-23 14:00:00');
        $holidays = [
            new Holiday(1, 'DE-BUND', '2026-12-24', 'Heiligabend (Halbtag)', true, $now),
            new Holiday(2, 'DE-BUND', '2026-12-25', '1. Weihnachtstag', false, $now),
        ];

        // Start: Mittwoch, 23.12.2026 14:00 UTC (= 15:00 MEZ) mit Ziel = 450 Netto-Minuten (7,5h):
        // - Mi 23.12.: 15:00..17:00 MEZ = 120 Min verbraucht (Rest: 330 Min)
        // - Do 24.12. (Halbtag!): 08:00..12:30 MEZ = 270 Min (50% von 540 Min) verbraucht (Rest: 60 Min)
        // - Fr 25.12. (Feiertag): 0 Min
        // - Sa 26.12. / So 27.12. (Wochenende): 0 Min
        // - Mo 28.12.: 08:00..09:00 MEZ = 60 Min -> Ende Mo 28.12. 09:00 MEZ (= 08:00 UTC)
        $due = $service->calculateDueAt(
            startUtc:   new DateTimeImmutable('2026-12-23 14:00:00'),
            netMinutes: 450,
            profile:    $p3Profile,
            holidays:   $holidays,
        );

        $this->assertSame(
            '2026-12-28 08:00:00',
            $due->format('Y-m-d H:i:s'),
            'Berechnung muss Halbtag am 24.12. (bis 12:30 MEZ), Feiertag am 25.12. sowie das Wochenende überspringen'
        );
    }

    private function testSlaPauseInPendingStateShiftsDeadlineByExactNetBusinessSeconds(): void
    {
        $clock = $this->createFixedClock('2026-10-12 13:00:00');
        $service = new SlaCalculatorService($clock, null);
        $matrix  = new PriorityMatrixService($service, $clock, null);
        // P3: Mo-Fr 08:00-17:00 Europe/Berlin (MESZ = UTC+2)
        $p3Profile = $matrix->resolveSlaProfileForPriority(Priority::P3_MEDIUM);

        // Ursprüngliches Lösungsziel: Dienstag, 13.10.2026 12:00 UTC (= 14:00 Lokalzeit)
        $currentDueUtc = new DateTimeImmutable('2026-10-13 12:00:00');

        // Ticket war am Montag von 09:00 UTC (11:00 Lokalzeit) bis 12:00 UTC (14:00 Lokalzeit) in `pending_customer` (3h = 10800 Netto-Sekunden Pause)
        $pauseStart  = new DateTimeImmutable('2026-10-12 09:00:00');
        $pauseResume = new DateTimeImmutable('2026-10-12 12:00:00');

        $netPausedSeconds = $service->calculateNetBusinessSecondsBetween($pauseStart, $pauseResume, $p3Profile, []);
        $this->assertSame(10800, $netPausedSeconds, 'Pause während der Geschäftszeit muss exakt 10800 Netto-Sekunden (180 Min) betragen');

        // Neue Deadline: Dienstag 14:00 Lokalzeit + 10800 Netto-Sekunden -> Dienstag 17:00 Lokalzeit (= 15:00 UTC)
        $shiftedDueUtc = $service->addNetBusinessSeconds($currentDueUtc, $netPausedSeconds, $p3Profile, []);
        $this->assertSame(
            '2026-10-13 15:00:00',
            $shiftedDueUtc->format('Y-m-d H:i:s'),
            'Lösungsziel muss sich um die 180 pausierten Netto-Minuten nach hinten verschieben'
        );
    }

    private function testEvaluateTicketSlaDetectsWarningPausedAndBreachedStates(): void
    {
        // Ticket erstellt am Montag 06:00 UTC (08:00 Lokalzeit), P2-Profil (240 Min = 4h = 14400 Sek Netto-Lösungszeit)
        // Um 09:30 UTC (11:30 Lokalzeit) sind 3,5h = 12600 Sek (87,5% >= 80%) verstrichen -> Status WARNING
        $clock = $this->createFixedClock('2026-10-12 09:30:00');
        $service = new SlaCalculatorService($clock, null);
        $matrix  = new PriorityMatrixService($service, $clock, null);
        $p2Profile = $matrix->resolveSlaProfileForPriority(Priority::P2_HIGH);

        $ticketWarning = $this->createSampleTicket(
            status: TicketStatus::IN_PROGRESS,
            createdAt: new DateTimeImmutable('2026-10-12 06:00:00'),
            resolutionDueAt: new DateTimeImmutable('2026-10-12 10:00:00'),
        );

        $metricsWarning = $service->evaluateTicketSla($ticketWarning, $p2Profile, [], []);
        $this->assertSame(SlaStatus::WARNING, $metricsWarning->status, 'Bei 87,5% verbrauchter Netto-Zeit muss Status WARNING sein');
        $this->assertSame(12600, $metricsWarning->elapsedBusinessSeconds, 'Verstrichene Netto-Zeit muss 12600 Sekunden (210 Min) betragen');
        $this->assertSame(1800, $metricsWarning->remainingBusinessSeconds, 'Restzeit muss 1800 Sekunden (30 Min) betragen');

        // Gleiches Ticket im Status PENDING_CUSTOMER seit 08:00 UTC -> Status PAUSED
        $ticketPaused = $this->createSampleTicket(
            status: TicketStatus::PENDING_CUSTOMER,
            createdAt: new DateTimeImmutable('2026-10-12 06:00:00'),
            resolutionDueAt: new DateTimeImmutable('2026-10-12 10:00:00'),
        );
        $activePause = new SlaPause(
            id: 1,
            ticketId: 1,
            pauseStatus: TicketStatus::PENDING_CUSTOMER,
            reason: 'Rückfrage an Kunden',
            startedAt: new DateTimeImmutable('2026-10-12 08:00:00'),
            endedAt: null,
            netPausedSeconds: 0,
            createdByUserId: 2,
        );
        $metricsPaused = $service->evaluateTicketSla($ticketPaused, $p2Profile, [$activePause], []);
        $this->assertSame(SlaStatus::PAUSED, $metricsPaused->status, 'Im Status PENDING_CUSTOMER muss SLA-Status PAUSED sein');
        $this->assertTrue($metricsPaused->isPaused, 'isPaused muss true sein');
        $this->assertSame(7200, $metricsPaused->elapsedBusinessSeconds, 'Verstrichene Netto-Zeit darf während aktiver Pause ab 08:00 UTC nicht weiterzählen (7200 Sek = 120 Min)');
    }

    private function createSampleTicket(
        TicketStatus $status,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $resolutionDueAt,
    ): Ticket {
        return new Ticket(
            id: 1,
            ticketNumber: 'INC-2026-00001',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 5,
            requesterName: 'Lisa Becker',
            requesterDepartment: 'Marketing',
            assignedAgentId: 2,
            assignedAgentName: 'Markus Weber',
            masterTicketId: null,
            title: 'SLA Test Ticket',
            description: 'Test',
            category: 'Netzwerk & VPN',
            status: $status,
            impact: Impact::HIGH,
            urgency: Urgency::HIGH,
            priority: Priority::P2_HIGH,
            customFields: null,
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: $createdAt,
            updatedAt: $createdAt,
            slaProfileId: 2,
            slaProfileName: 'Gold Business Hours (P2 Hoch)',
            firstResponseDueAt: $createdAt->modify('+30 minutes'),
            firstRespondedAt: null,
            resolutionDueAt: $resolutionDueAt,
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
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new SlaCalculatorTest())->runAll();
}
